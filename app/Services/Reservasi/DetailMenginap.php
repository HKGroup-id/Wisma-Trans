<?php

namespace App\Services\Reservasi;

use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomType;
use App\Support\KontakWisma;
use App\Support\PilihanKamar;
use Carbon\CarbonInterface;

/**
 * Data kartu "Detail menginap" (x-detail-menginap) dan modal "Kebijakan Pembatalan dan Ubah Tanggal" (x-modal-kebijakan),
 * dipakai halaman pesan kamar, halaman status reservasi, dan layar Check-in Front Office.
 *
 * Kamar dikelompokkan per tipe kamar (jenis kasur digabung di dalamnya). Per kelompok: jumlah tamu (bila tercatat), jenis
 * kasur dan extra bed dalam satu baris, sarapan = jumlah sarapan termasuk per jenis kasur tiap kamar (RoomType::sarapan($kasur))
 * + 1 orang per extra bed + sarapan tambahan, dan rincian per kamar (bila lebih dari satu kamar).
 */
class DetailMenginap
{
    /**
     * @param  iterable<array{no: int, tipe: RoomType, kasur: ?string, tamu: ?array{dewasa: int, anak: int}, extra: int, sarapan: int}>  $kamar
     * @return list<array{judul: string, tamu: ?string, kasur: string, sarapan: string, jumlahSarapan: int, sarapanPerKamar: ?int, rinci: list<string>}>
     */
    public static function kelompok(iterable $kamar): array
    {
        return collect($kamar)->groupBy(fn ($k) => $k['tipe']->id)->map(function ($g) {
            $tipe = $g->first()['tipe'];
            $n = $g->count();
            $tercatat = $g->every(fn ($k) => $k['tamu'] !== null);
            $extra = (int) $g->sum('extra');
            $tambahan = (int) $g->sum('sarapan');
            // Sarapan termasuk per jenis kasur (Family King 2, Triple Single 3, Twin Queen 4); tanpa kasur memakai aturan tipe
            $perKamar = $g->map(fn ($k) => $tipe->sarapan($k['kasur']));
            $sarapan = (int) $perKamar->sum() + $extra + $tambahan;
            // "(termasuk 1 dari extra bed dan 2 sarapan tambahan)"
            $asal = collect([$extra > 0 ? "{$extra} dari extra bed" : null, $tambahan > 0 ? "{$tambahan} sarapan tambahan" : null])->filter()->join(' dan ');

            return [
                'judul' => "({$n}x) {$tipe->name}",
                'tamu' => $tercatat ? PilihanKamar::teksTamu((int) $g->sum('tamu.dewasa'), (int) $g->sum('tamu.anak'), ', ') : null,
                'kasur' => self::teksKasurKelompok($g->pluck('kasur')->all()).($extra > 0 ? " · {$extra} extra bed" : ''),
                'sarapan' => "Sarapan untuk {$sarapan} orang".($asal !== '' ? " (termasuk {$asal})" : ''),
                'jumlahSarapan' => $sarapan,
                // Sama untuk semua kamar kelompok ini; null bila jenis kasurnya campuran dengan sarapan berbeda
                'sarapanPerKamar' => $perKamar->unique()->count() === 1 ? (int) $perKamar->first() : null,
                // "Kamar 1 · Twin Single · 3 dewasa · extra bed"
                'rinci' => $n > 1 ? $g->map(fn ($k) => collect([
                    "Kamar {$k['no']}",
                    $k['kasur'] ? self::labelPendek($k['kasur']) : 'kasur menyesuaikan',
                    $k['tamu'] ? PilihanKamar::teksTamu($k['tamu']['dewasa'], $k['tamu']['anak'], ', ') : null,
                    $k['extra'] > 0 ? ($k['extra'] > 1 ? "{$k['extra']} extra bed" : 'extra bed') : null,
                    $k['sarapan'] > 0 ? "sarapan tambahan {$k['sarapan']} orang" : null,
                ])->filter()->join(' · '))->values()->all() : [],
            ];
        })->values()->all();
    }

    /**
     * Jenis kasur satu tipe: satu kamar "1 King Bed" (teksKasur); beberapa kamar digabung "3 Twin Single, 2 Double".
     * Tanpa pilihan kasur: "Jenis kasur menyesuaikan ketersediaan".
     *
     * @param  list<?string>  $kasur
     */
    public static function teksKasurKelompok(array $kasur): string
    {
        if (count(array_filter($kasur)) === 0) {
            return 'Jenis kasur menyesuaikan ketersediaan';
        }
        if (count($kasur) === 1) {
            return self::teksKasur($kasur[0]);
        }

        return collect($kasur)->countBy(fn ($k) => $k ?? '')
            ->map(fn ($n, $k) => $n.' '.($k !== '' ? self::labelPendek($k) : 'menyesuaikan ketersediaan'))->join(', ');
    }

    /** Label kasur tanpa kata "Bed": "King", "Double", "Twin Single". */
    public static function labelPendek(string $kasur): string
    {
        return preg_replace('/ Bed$/', '', Room::labelKasur($kasur));
    }

    /**
     * Kelompok kamar dari reservasi yang sudah dibuat (halaman status, Check-in). Jumlah tamu dari catatan pembagian tamu;
     * bila tidak tercatat atau jumlahnya tidak cocok dengan baris kamar, tamu = null.
     *
     * @param  ?array<int, array{extra: int, sarapan: int}>  $tambahan  id baris => tambahan (misalnya saat dibatalkan); kosong = pesanan tambahan yang berlaku
     */
    public static function dariReservasi(Reservation $r, ?iterable $baris = null, ?array $tambahan = null): array
    {
        $r->loadMissing('rooms.room', 'rooms.roomType', 'logs');
        $baris = collect($baris ?? $r->kamarBerlaku())->values();
        $tamu = $r->pembagianTamuAngka();
        $tamu = count($tamu) === $baris->count() ? array_values($tamu) : [];
        $layanan = app(TambahanKamar::class);

        return self::kelompok($baris->map(fn (ReservationRoom $k, $i) => [
            'no' => $i + 1,
            'tipe' => $k->roomType,
            'kasur' => $k->room?->bed_type,
            'tamu' => $tamu[$i] ?? null,
        ] + ($tambahan[$k->id] ?? $layanan->pilihan($k))));
    }

    /** "1 King Bed", "1 Double Bed", "2 Single Bed" (Twin Single), "3 Single Bed" (Triple Single). */
    public static function teksKasur(string $kasur): string
    {
        $label = Room::labelKasur($kasur);
        foreach (['Twin ' => 2, 'Triple ' => 3] as $awalan => $n) {
            if (str_starts_with($label, $awalan)) {
                return $n.' '.substr($label, strlen($awalan)).' Bed';
            }
        }

        return '1 '.$label;
    }

    /** "Sen, 09 Nov" */
    public static function tanggalPendek(CarbonInterface $t): string
    {
        return $t->translatedFormat('D, d M');
    }

    /** "Sab, 07 Nov 2026 pukul 14.00 WITA" */
    public static function waktu(CarbonInterface $t): string
    {
        return $t->translatedFormat('D, d M Y').' pukul '.$t->format('H.i').' WITA';
    }

    /** "12.00": jam check-out dari FolioService::jamKeluar ("12:00"). */
    public static function jamKeluar(): string
    {
        return str_replace(':', '.', FolioService::jamKeluar());
    }

    /**
     * Isi baris kebijakan dan modal untuk tanggal masuk tertentu. Batas batal dan ubah tanggal dari ReservasiService
     * (cancellation_min_days, reschedule_min_days, jam check-in), persen pengembalian dari cancellation_refund_percent,
     * dan lama ubah tanggal dari reschedule_max_days.
     *
     * $uangMuka null: nominal belum diketahui (daftar kamar sebelum kamar dipilih), kalimat modal tanpa nominal.
     *
     * @return array{umum: bool, uangMuka: ?string, batal: array{lewat: bool, waktu: string, persen: int, gratis: bool}, ubah: array{sudah: bool, lewat: bool, waktu: string, maksHari: int}, barisUbah: string, telepon: string}
     */
    public static function kebijakan(CarbonInterface $masuk, ?float $uangMuka, bool $sudahDiubah = false, ?CarbonInterface $kini = null): array
    {
        $kini ??= now();
        $batasBatal = ReservasiService::batasBatalDari($masuk);
        $batasUbah = ReservasiService::batasUbahDari($masuk);
        $persen = ReservasiService::persenPengembalian();
        $ubahLewat = $kini->gt($batasUbah);

        return [
            'umum' => false,
            'uangMuka' => $uangMuka !== null ? 'Rp'.number_format($uangMuka, 0, ',', '.') : null,
            'batal' => ['lewat' => $kini->gt($batasBatal), 'waktu' => self::waktu($batasBatal), 'persen' => $persen, 'gratis' => $persen >= 100],
            'ubah' => ['sudah' => $sudahDiubah, 'lewat' => $ubahLewat, 'waktu' => self::waktu($batasUbah), 'maksHari' => ReservasiService::hariMaksUbah()],
            'barisUbah' => match (true) {
                $sudahDiubah => 'Tanggal sudah diubah satu kali',
                $ubahLewat => 'Batas ubah tanggal sudah lewat',
                default => 'Bisa ubah tanggal satu kali',
            },
            'telepon' => KontakWisma::telepon(),
        ];
    }

    /**
     * Aturan umum tanpa tanggal (halaman daftar kamar sebelum tanggal dipilih): batas ditulis relatif, "H-1 pukul 14.00
     * WITA", dan tanpa nominal uang muka. Bentuk datanya sama dengan kebijakan() agar x-modal-kebijakan tetap dipakai.
     */
    public static function kebijakanUmum(): array
    {
        $jam = ReservasiService::jamCheckIn();
        $relatif = fn (int $hari) => ($hari > 0 ? "H-{$hari}" : 'hari kedatangan').' pukul '.$jam.' WITA';
        $persen = ReservasiService::persenPengembalian();

        return [
            'umum' => true,
            'uangMuka' => null,
            'batal' => ['lewat' => false, 'waktu' => $relatif(ReservasiService::hariMinimalBatal() + 1), 'persen' => $persen, 'gratis' => $persen >= 100],
            'ubah' => ['sudah' => false, 'lewat' => false, 'waktu' => $relatif(ReservasiService::hariMinimalUbah()), 'maksHari' => ReservasiService::hariMaksUbah()],
            'barisUbah' => 'Bisa ubah tanggal satu kali',
            'telepon' => KontakWisma::telepon(),
        ];
    }
}
