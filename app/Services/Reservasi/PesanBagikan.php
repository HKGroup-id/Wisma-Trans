<?php

namespace App\Services\Reservasi;

use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\Service;
use App\Models\Setting;
use App\Support\KontakWisma;
use Illuminate\Support\Str;

/**
 * Isi ringkasan reservasi, disusun di satu tempat untuk menu Bagikan (WhatsApp, "Bagikan…", "Salin pesan", email Bagikan)
 * dan pesan otomatis untuk pemesan (uang muka diterima, pengajuan instansi disetujui). Versi WhatsApp memakai *tebal*,
 * judul bagian huruf besar (*MENGINAP*, *KAMAR (2)*, …) dan daftar "- "; versi teks biasa tanpa tanda bintang; email
 * memakai data terstruktur (data()) untuk panel dan tabel. Tanpa emoji supaya tampil sama di semua aplikasi.
 * Ringkasan yang dibagikan tidak memuat token atau tautan layanan: pesan makanan dan laundry hanya lewat tautan bertoken
 * milik pemesan (AksesReservasi).
 */
class PesanBagikan
{
    /** Bila lebih dari ini, ditampilkan 5 kamar lalu "dan n kamar lainnya". */
    public const MAKS_BARIS_KAMAR = 6;

    /**
     * subjek, wa (WhatsApp, Bagikan…, Salin pesan), biasa (teks biasa), bolehEmail (menu Bagikan › Email).
     *
     * @return array{subjek: string, wa: string, biasa: string, bolehEmail: bool}
     */
    public static function susun(Reservation $r, string $urlLihat): array
    {
        self::muat($r);

        return [
            'subjek' => self::subjek($r),
            'wa' => self::teks($r, $urlLihat, true),
            'biasa' => self::teks($r, $urlLihat, false),
            'bolehEmail' => self::bolehEmail($r),
        ];
    }

    /** "Reservasi Wisma Trans RSV-0016 · 4 Nov 2026 – 6 Nov 2026" */
    public static function subjek(Reservation $r): string
    {
        return 'Reservasi '.config('wisma.nama').' '.$r->reservation_code.' · '.self::tanggalSingkat($r);
    }

    /** "4 Nov 2026 – 6 Nov 2026" */
    public static function tanggalSingkat(Reservation $r): string
    {
        return $r->masuk()?->translatedFormat('j M Y').' – '.$r->keluar()?->translatedFormat('j M Y');
    }

    /** Ringkasan boleh dikirim lewat menu Bagikan › Email: selama terkonfirmasi atau sedang menginap. */
    public static function bolehEmail(Reservation $r): bool
    {
        return in_array($r->status, ['confirmed', 'checked_in'], true) && filled($r->access_token);
    }

    /** "RESERVASI TERKONFIRMASI", "MENUNGGU PEMBAYARAN", … */
    public static function judul(Reservation $r): string
    {
        return match ($r->status) {
            'pending_payment' => 'MENUNGGU PEMBAYARAN',
            'waiting_approval' => 'PENGAJUAN SEDANG DIPERIKSA',
            'confirmed' => 'RESERVASI TERKONFIRMASI',
            'checked_in' => 'SEDANG MENGINAP',
            'checked_out' => 'SELESAI MENGINAP',
            default => 'RESERVASI DIBATALKAN',
        };
    }

    /** Status singkat, misalnya "Terkonfirmasi, uang muka sudah diterima". */
    public static function statusSingkat(Reservation $r): string
    {
        return match ($r->status) {
            'pending_payment' => 'Menunggu uang muka'.($r->dp_due_at ? ', bayar sebelum '.$r->dp_due_at->translatedFormat('j M Y, H.i').' WITA' : ''),
            'waiting_approval' => 'Pengajuan instansi sedang diperiksa',
            'confirmed' => match (true) {
                $r->request !== null => 'Terkonfirmasi, tagihan dikirim ke instansi',
                $r->dpDibayar() > 0 => 'Terkonfirmasi, uang muka sudah diterima',
                default => 'Terkonfirmasi',
            },
            'checked_in' => 'Sedang menginap',
            'checked_out' => 'Sudah check-out',
            'rejected' => 'Pengajuan ditolak',
            default => 'Dibatalkan',
        };
    }

    /** "Senin, 4 Nov 2026 – Rabu, 6 Nov 2026 (2 malam)" */
    public static function menginap(Reservation $r): string
    {
        $masuk = $r->masuk();
        $keluar = $r->keluar();
        $malam = $masuk && $keluar ? (int) $masuk->diffInDays($keluar) : 0;

        return $masuk?->translatedFormat('l, j M Y').' – '.$keluar?->translatedFormat('l, j M Y')." ({$malam} malam)";
    }

    public static function jamKeluar(): string
    {
        return str_replace(':', '.', mb_substr((string) Setting::get('check_out_time', '12:00'), 0, 5));
    }

    /**
     * Data terstruktur untuk email (panel ringkasan, tabel kamar).
     *
     * @return array{kode: string, instansi: ?string, status: string, menginap: string, checkIn: string, checkOut: string,
     *     kamar: list<array{kamar: string, tamu: string, tambahan: string}>}
     */
    public static function data(Reservation $r): array
    {
        self::muat($r);
        $kamar = self::daftarKamar($r);
        $tamu = $r->pembagianTamuAngka();
        $tamu = count($tamu) === $kamar->count() ? $tamu : [];

        return [
            'kode' => $r->reservation_code,
            'instansi' => $r->institution?->name ?? ($r->request !== null ? $r->instansiTulis() : null),
            'status' => self::statusSingkat($r),
            'menginap' => self::menginap($r),
            'checkIn' => ReservasiService::jamCheckIn(),
            'checkOut' => self::jamKeluar(),
            'kamar' => $kamar->values()->map(fn (ReservationRoom $k, $n) => [
                'kamar' => $k->roomType->name.($k->room ? ' · '.Room::labelKasur($k->room->bed_type) : ''),
                'tamu' => isset($tamu[$n]) ? self::teksTamu($tamu[$n]['dewasa'], $tamu[$n]['anak']) : '—',
                'tambahan' => ($t = self::tambahan($k)) ? Str::ucfirst($t) : '—',
            ])->all(),
        ];
    }

    /**
     * Teks ringkasan. $opsi:
     * - pembuka: kalimat pembuka (pesan untuk pemesan), menggantikan judul "WISMA TRANS · …" dan baris kode reservasi;
     * - pembayaran: baris di bawah *PEMBAYARAN*; batas: kalimat di bawah *UBAH ATAU BATAL*;
     * - labelUrl: label tautan (bawaan "Lihat detail reservasi:"); setelahUrl: baris tepat di bawah tautan;
     * - akses: baris kode reservasi dan token (pemesan, setelah terkonfirmasi), sebelum sebelumKontak;
     * - akhir: baris paling akhir (misalnya kode bukti instansi).
     */
    public static function teks(Reservation $r, string $url, bool $wa, array $opsi = []): string
    {
        self::muat($r);
        $b = fn (string $t) => $wa ? "*{$t}*" : $t;

        $baris = ($opsi['pembuka'] ?? null)
            ? [$opsi['pembuka']]
            : [$b(Str::upper(config('wisma.nama')).' · '.self::judul($r)), 'Kode reservasi: '.$b($r->reservation_code)];
        if ($instansi = $r->institution?->name ?? ($r->request !== null ? $r->instansiTulis() : null)) {
            $baris[] = 'Instansi: '.$instansi;
        }

        array_push($baris, '', ...self::bagianMenginap($r, $b));
        array_push($baris, '', ...self::bagianKamar($r, $b));

        if (! empty($opsi['pembayaran'])) {
            array_push($baris, '', $b('PEMBAYARAN'), ...$opsi['pembayaran']);
        }
        if (! empty($opsi['batas'])) {
            array_push($baris, '', $b('UBAH ATAU BATAL'), $opsi['batas']);
        }

        array_push($baris, '', $opsi['labelUrl'] ?? 'Lihat detail reservasi:', $url, ...($opsi['setelahUrl'] ?? []));
        if (! empty($opsi['akses'])) {
            array_push($baris, '', ...$opsi['akses']);
        }
        if (! empty($opsi['sebelumKontak'])) {
            array_push($baris, '', ...$opsi['sebelumKontak']);
        }
        array_push($baris, '', self::teksKontak());
        if (! empty($opsi['akhir'])) {
            array_push($baris, '', ...$opsi['akhir']);
        }

        return implode("\n", $baris);
    }

    /** "Ada pertanyaan? Hubungi resepsionis 0822-9222-4111." */
    public static function teksKontak(): string
    {
        return 'Ada pertanyaan? Hubungi resepsionis '.KontakWisma::telepon().'.';
    }

    private static function muat(Reservation $r): void
    {
        $r->loadMissing('rooms.roomType', 'rooms.room', 'rooms.tambahan.items.service', 'request', 'institution');
    }

    /**
     * *MENGINAP*, tanggal (jumlah malam), dan jam check-in/check-out.
     *
     * @return list<string>
     */
    public static function bagianMenginap(Reservation $r, callable $b, bool $denganBatasNoShow = false): array
    {
        return [$b('MENGINAP'), self::menginap($r), 'Check-in '.ReservasiService::jamCheckIn().' · Check-out '.self::jamKeluar().' WITA',
            ...($denganBatasNoShow && $r->menampilkanBatasNoShow()
                ? ['Batas kedatangan: '.$r->teksBatasNoShow(' pukul ').'. Reservasi otomatis batal bila belum check-in sampai waktu tersebut.']
                : [])];
    }

    /**
     * *KAMAR (n)* lalu dua baris per kamar: "- Kamar 101 · Standard Room · Twin Single" dan, berindentasi dua spasi,
     * "3 dewasa · extra bed · sarapan untuk 3 orang" (sarapan termasuk kasur kamar + 1 per extra bed + sarapan tambahan kamar itu).
     *
     * @return list<string>
     */
    public static function bagianKamar(Reservation $r, callable $b): array
    {
        self::muat($r);
        // Pengajuan instansi yang belum disetujui belum punya kamar: cukup jumlah kamar dan tamu
        if ($r->status === 'waiting_approval' && $r->request) {
            $peserta = $r->pesertaInstansi();

            return [$b('KAMAR ('.$r->request->room_count.')'), ...($peserta ? ["{$peserta} tamu"] : [])];
        }
        $kamar = self::daftarKamar($r);
        $tamu = $r->pembagianTamuAngka();
        $tamu = count($tamu) === $kamar->count() ? $tamu : [];

        $baris = [$b('KAMAR ('.$kamar->count().')')];
        $tampil = $kamar->count() > self::MAKS_BARIS_KAMAR ? 5 : $kamar->count();
        foreach ($kamar->take($tampil)->values() as $n => $k) {
            $items = $k->tambahan?->items ?? collect();
            $sarapan = (int) $items->filter(fn ($x) => $x->service?->code === Service::SARAPAN_TAMBAHAN)->sum('quantity');
            $extra = (int) $items->sum('quantity') - $sarapan;
            $baris[] = '- '.collect([$k->room ? 'Kamar '.$k->room->room_number : null, $k->roomType->name, $k->room ? Room::labelKasur($k->room->bed_type) : null])
                ->filter()->join(' · ');
            $baris[] = '  '.collect([
                isset($tamu[$n]) ? self::teksTamu($tamu[$n]['dewasa'], $tamu[$n]['anak']) : null,
                $extra > 0 ? ($extra > 1 ? "{$extra} extra bed" : 'extra bed') : null,
                'sarapan untuk '.TambahanKamar::jumlahSarapan($k->roomType, $extra, $sarapan, $k->room?->bed_type).' orang',
            ])->filter()->join(' · ');
        }
        if ($kamar->count() > $tampil) {
            $baris[] = '- dan '.($kamar->count() - $tampil).' kamar lainnya';
        }

        return $baris;
    }

    public static function daftarKamar(Reservation $r)
    {
        return $r->kamarBerlaku()->isNotEmpty() ? $r->kamarBerlaku() : $r->rooms->where('status', '!=', 'moved')->values();
    }

    /** "2 dewasa" atau "2 dewasa, 1 anak". */
    public static function teksTamu(int $dewasa, int $anak): string
    {
        return "{$dewasa} dewasa".($anak > 0 ? ", {$anak} anak" : '');
    }

    /** "extra bed, sarapan tambahan 2 orang", atau null bila tidak ada. */
    public static function tambahan(ReservationRoom $k): ?string
    {
        $o = $k->tambahan;
        if (! $o) {
            return null;
        }

        return $o->items->map(fn ($i) => $i->service?->code === Service::SARAPAN_TAMBAHAN
            ? 'sarapan tambahan '.(int) $i->quantity.' orang'
            : 'extra bed'.((int) $i->quantity > 1 ? ' × '.(int) $i->quantity : ''))->join(', ') ?: null;
    }
}
