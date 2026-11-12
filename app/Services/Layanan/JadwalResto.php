<?php

namespace App\Services\Layanan;

use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\Setting;
use App\Services\Reservasi\DetailMenginap;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Pesanan makanan terjadwal (pesan nanti) dan pra-pesan sebelum check-in. Tanpa kolom baru: service_orders.order_date
 * adalah waktu pesanan disiapkan (pesan sekarang = waktu memesan), created_at tetap waktu tamu memesan.
 *
 * - Slot 30 menit di jam operasional Resto (pengaturan resto_open_time / resto_close_time bila ada, bawaan 07.00–22.00;
 *   slot terakhir 30 menit sebelum tutup), paling cepat 60 menit dari sekarang dan paling lambat 7 hari ke depan.
 * - Tamu menginap: tidak melewati jam check-out reservasinya. Pra-pesan: antara jam check-in hari kedatangan dan jam
 *   check-out.
 * - Papan pesanan: pesanan masuk kolom Baru 30 menit sebelum waktunya (dihitung saat dibaca, tanpa job).
 */
final class JadwalResto
{
    public const JAM_BUKA = '07:00';

    public const JAM_TUTUP = '22:00';

    /** Bagian hari di pemilih jam: kunci => [label, mulai, sebelum]. */
    public const BAGIAN = [
        'pagi' => ['Pagi', '00:00', '11:00'],
        'siang' => ['Siang', '11:00', '15:00'],
        'sore' => ['Sore', '15:00', '18:00'],
        'malam' => ['Malam', '18:00', '24:00'],
    ];

    /** Perkiraan lama menyiapkan pesanan "Sekarang"; harus siap sebelum Resto tutup. */
    public const MENIT_SEKARANG = 30;

    public const MENIT_SLOT = 30;

    /** Paling cepat sekian menit dari sekarang. */
    public const MENIT_MINIMAL = 60;

    public const HARI_MAKS = 7;

    /** Pesanan terjadwal tampil di kolom Baru sekian menit sebelum waktunya. */
    public const MENIT_SIAPKAN = 30;

    /** Pesanan terjadwal yang ditagihkan ke kamar boleh dibatalkan tamu sampai sekian menit sebelum waktunya. */
    public const MENIT_BATAL = 60;

    /** Batas bayar online "bayar sekarang": pesan sekarang, sekian menit sejak dibuat (pengaturan fnb_pay_now_minutes). */
    public const MENIT_BAYAR_SEKARANG = 15;

    /** Pesan nanti/pra-pesan: paling lama sekian menit sejak dibuat, dan paling lambat MENIT_SIAPKAN sebelum jam siap (fnb_pay_later_minutes). */
    public const MENIT_BAYAR_NANTI = 60;

    /** Kunci tabel settings untuk dua batas di atas (Admin › Pengaturan › Restoran); bawaan konstanta bila baris belum ada. */
    public const KUNCI_BAYAR_SEKARANG = 'fnb_pay_now_minutes';

    public const KUNCI_BAYAR_NANTI = 'fnb_pay_later_minutes';

    /** Penanda di akhir catatan pesanan yang dibatalkan tamu sendiri: "Dibatalkan tamu 2026-10-06 15:20". */
    public const PENANDA_BATAL_TAMU = 'Dibatalkan tamu';

    public static function jamBuka(): string
    {
        return substr((string) (Setting::get('resto_open_time') ?: self::JAM_BUKA), 0, 5);
    }

    public static function jamTutup(): string
    {
        return substr((string) (Setting::get('resto_close_time') ?: self::JAM_TUTUP), 0, 5);
    }

    /** "Buka setiap hari 07.00–22.00 WITA" */
    public static function teksJamBuka(): string
    {
        return 'Buka setiap hari '.self::rentangJam().' WITA';
    }

    /** "07.00–22.00" (jam operasional dari Pengaturan) */
    public static function rentangJam(): string
    {
        return self::titik(self::jamBuka()).'–'.self::titik(self::jamTutup());
    }

    /** Pesan sekarang tersedia: Resto sudah buka dan pesanan masih sempat siap sebelum tutup. */
    public static function sekarangBisa(?CarbonInterface $kini = null): bool
    {
        $kini = CarbonImmutable::instance($kini ?? now());
        $buka = CarbonImmutable::parse($kini->toDateString().' '.self::jamBuka());
        $tutup = CarbonImmutable::parse($kini->toDateString().' '.self::jamTutup());

        return $kini->gte($buka) && $kini->addMinutes(self::MENIT_SEKARANG)->lte($tutup);
    }

    /** "Buka lagi pukul 07.00" untuk pilihan Sekarang yang nonaktif. */
    public static function teksBukaLagi(): string
    {
        return 'Buka lagi pukul '.self::titik(self::jamBuka());
    }

    /** "Pra-pesan untuk kedatangan Sab, 7 Nov · mulai 14.00 WITA" */
    public static function teksPraPesan(Reservation $r): string
    {
        [$awal] = self::batasReservasi($r);

        return 'Pra-pesan untuk kedatangan '.$r->masuk()->translatedFormat('D, j M')
            .($awal ? ' · mulai '.$awal->format('H.i').' WITA' : '');
    }

    /** Batas waktu terjadwal untuk tamu menginap atau pra-pesan: [paling awal, paling akhir], null bila tamu luar. */
    public static function batasReservasi(?Reservation $r): array
    {
        if (! $r || ! $r->masuk() || ! $r->keluar()) {
            return [null, null];
        }
        $keluar = CarbonImmutable::parse($r->keluar()->toDateString().' '.str_replace('.', ':', DetailMenginap::jamKeluar()));
        $awal = $r->status === 'checked_in'
            ? null
            : CarbonImmutable::parse($r->masuk()->toDateString().' '.str_replace('.', ':', ReservasiService::jamCheckIn()));

        return [$awal, $keluar];
    }

    /**
     * Pilihan tanggal dan jam untuk kontrol "Jadwalkan" di Resto: hari ini sampai 7 hari ke depan (pra-pesan: hari
     * kedatangan sampai hari check-out). Hanya slot yang boleh dipakai yang dikirim, dikelompokkan per bagian hari
     * (Pagi, Siang, Sore, Malam); rentang bagian mengikuti jam operasional, bagian tanpa slot tersedia berisi slot kosong.
     * Tanggal tanpa slot tersedia tidak ikut.
     *
     * @return list<array{tanggal: string, label: string, teks: string, bagian: list<array{kunci: string, label: string, rentang: string, slot: list<string>}>}>
     */
    public static function pilihan(?Reservation $r = null, ?CarbonInterface $kini = null): array
    {
        $kini = CarbonImmutable::instance($kini ?? now());
        [$awal, $akhir] = self::batasReservasi($r);
        $dari = $awal ? $awal->startOfDay()->max($kini->startOfDay()) : $kini->startOfDay();
        $sampai = $awal ? $akhir->startOfDay() : $kini->startOfDay()->addDays(self::HARI_MAKS);
        $hasil = [];
        for ($hari = $dari; $hari->lte($sampai); $hari = $hari->addDay()) {
            $bagian = [];
            foreach (self::BAGIAN as $kunci => [$label, $mulai, $sebelum]) {
                $semua = array_values(array_filter(self::slotHari($hari), fn ($w) => $w->format('H:i') >= $mulai && $w->format('H:i') < $sebelum));
                if (! $semua) {
                    continue;
                }
                $bagian[] = [
                    'kunci' => $kunci, 'label' => $label,
                    'rentang' => $semua[0]->format('H.i').'–'.end($semua)->format('H.i'),
                    'slot' => array_values(array_map(fn ($w) => $w->format('H:i'), array_filter($semua, fn ($w) => self::galat($w, $r, $kini) === null))),
                ];
            }
            if (! collect($bagian)->contains(fn ($b) => $b['slot'] !== [])) {
                continue;
            }
            $hasil[] = ['tanggal' => $hari->toDateString(), 'label' => self::labelHari($hari, $kini), 'teks' => $hari->translatedFormat('D, j M'), 'bagian' => $bagian];
        }

        return $hasil;
    }

    /** @return list<CarbonImmutable> slot satu hari di jam operasional */
    private static function slotHari(CarbonImmutable $hari): array
    {
        $buka = CarbonImmutable::parse($hari->toDateString().' '.self::jamBuka());
        $tutup = CarbonImmutable::parse($hari->toDateString().' '.self::jamTutup());
        $slot = [];
        for ($w = $buka; $w->lt($tutup); $w = $w->addMinutes(self::MENIT_SLOT)) {
            $slot[] = $w;
        }

        return $slot;
    }

    /** Pesan galat bila waktu terjadwal tidak boleh dipakai, atau null bila boleh. */
    public static function galat(CarbonInterface $waktu, ?Reservation $r = null, ?CarbonInterface $kini = null): ?string
    {
        $kini = CarbonImmutable::instance($kini ?? now());
        $waktu = CarbonImmutable::instance($waktu);
        [$awal, $akhir] = self::batasReservasi($r);

        return match (true) {
            $waktu->second !== 0 || $waktu->minute % self::MENIT_SLOT !== 0 => 'Pilih jam dalam kelipatan 30 menit.',
            $waktu->format('H:i') < self::jamBuka() || $waktu->format('H:i') >= self::jamTutup() => 'Resto melayani pukul '.self::titik(self::jamBuka()).'–'.self::titik(self::jamTutup()).' WITA.',
            $waktu->lt($kini->addMinutes(self::MENIT_MINIMAL)) => 'Pilih waktu paling cepat '.self::MENIT_MINIMAL.' menit dari sekarang.',
            // Pra-pesan memakai rentang menginapnya sendiri (jam check-in hari kedatangan sampai check-out)
            $awal === null && $waktu->gt($kini->startOfDay()->addDays(self::HARI_MAKS)->endOfDay()) => 'Pesanan bisa dijadwalkan paling lama '.self::HARI_MAKS.' hari ke depan.',
            $awal !== null && $waktu->lt($awal) => 'Pra-pesan paling cepat pukul '.$awal->format('H.i').' WITA pada hari kedatangan.',
            $akhir !== null && $waktu->gt($akhir) => 'Waktu melewati jam check-out ('.self::teks($akhir).').',
            default => null,
        };
    }

    /** "Rab, 4 Nov pukul 18.30 WITA" */
    public static function teks(CarbonInterface $waktu): string
    {
        return $waktu->translatedFormat('D, j M').' pukul '.$waktu->format('H.i').' WITA';
    }

    /** "Hari ini 18.30", "Besok 07.00", "Rab, 4 Nov 18.30" untuk papan pesanan. */
    public static function label(CarbonInterface $waktu, ?CarbonInterface $kini = null): string
    {
        return self::labelHari($waktu, CarbonImmutable::instance($kini ?? now())).' '.$waktu->format('H.i');
    }

    private static function labelHari(CarbonInterface $hari, CarbonImmutable $kini): string
    {
        return match (true) {
            $hari->isSameDay($kini) => 'Hari ini',
            $hari->isSameDay($kini->addDay()) => 'Besok',
            default => $hari->translatedFormat('D, j M'),
        };
    }

    private static function titik(string $jam): string
    {
        return str_replace(':', '.', $jam);
    }

    public static function menitBayarSekarang(): int
    {
        $n = (int) Setting::get(self::KUNCI_BAYAR_SEKARANG, self::MENIT_BAYAR_SEKARANG);

        return $n > 0 ? $n : self::MENIT_BAYAR_SEKARANG;
    }

    public static function menitBayarNanti(): int
    {
        $n = (int) Setting::get(self::KUNCI_BAYAR_NANTI, self::MENIT_BAYAR_NANTI);

        return $n > 0 ? $n : self::MENIT_BAYAR_NANTI;
    }

    /**
     * Batas bayar online pesanan makanan "bayar sekarang" (satu sumber untuk halaman tamu, Kasir, Papan Pesanan,
     * pembatalan otomatis, dan kedaluwarsa transaksi Midtrans). Dihitung dari kolom yang sudah ada: $dibuat = created_at
     * (waktu memesan), $siap = order_date (waktu disiapkan), jadi "Ganti metode" tidak pernah memperpanjang waktu.
     *
     * - Pesan sekarang: dibuat + 15 menit.
     * - Pesan nanti/pra-pesan: yang lebih awal antara dibuat + 60 menit dan jam siap − MENIT_SIAPKAN (saat pesanan
     *   masuk dapur), tetapi tidak kurang dari dibuat + 15 menit.
     */
    public static function batasBayar(CarbonInterface $dibuat, CarbonInterface $siap): CarbonImmutable
    {
        $dibuat = CarbonImmutable::instance($dibuat);
        $minimal = $dibuat->addMinutes(self::menitBayarSekarang());
        if (CarbonImmutable::instance($siap)->lte($dibuat->addMinutes(5))) {
            return $minimal;
        }

        return $dibuat->addMinutes(self::menitBayarNanti())->min(CarbonImmutable::instance($siap)->subMinutes(self::MENIT_SIAPKAN))->max($minimal);
    }

    /** Lama waktu bayar (menit, dibulatkan) untuk teks "Selesaikan pembayaran dalam n menit setelah pesanan dibuat." */
    public static function menitBayar(CarbonInterface $dibuat, CarbonInterface $siap): int
    {
        return (int) round(CarbonImmutable::instance($dibuat)->diffInSeconds(self::batasBayar($dibuat, $siap)) / 60);
    }

    /** Pesanan dijadwalkan: waktu disiapkan lebih dari 5 menit setelah dibuat. */
    public static function terjadwal(ServiceOrder $o): bool
    {
        return $o->order_date && $o->created_at && $o->order_date->gt($o->created_at->copy()->addMinutes(5));
    }

    /**
     * Tamu boleh membatalkan sendiri: pesanan terjadwal yang ditagihkan ke kamar, belum disiapkan, sampai 60 menit
     * sebelum waktunya. Yang dibayar online tidak bisa dibatalkan sendiri (aturan pesanan saat ini).
     */
    public static function bolehBatalTamu(ServiceOrder $o, ?CarbonInterface $kini = null): bool
    {
        return $o->status === 'pending' && $o->payment_mode === 'charge_to_room' && self::terjadwal($o)
            && CarbonImmutable::instance($kini ?? now())->lte($o->order_date->copy()->subMinutes(self::MENIT_BATAL));
    }

    /** Catatan pesanan setelah tamu membatalkan sendiri; catatan lama dipotong supaya penanda tetap utuh dalam 255 karakter. */
    public static function catatanBatalTamu(?string $catatan, ?CarbonInterface $kini = null): string
    {
        $penanda = self::PENANDA_BATAL_TAMU.' '.CarbonImmutable::instance($kini ?? now())->format('Y-m-d H:i');
        $awal = trim(mb_substr((string) $catatan, 0, 255 - mb_strlen($penanda) - 3));

        return $awal !== '' ? $awal.' · '.$penanda : $penanda;
    }

    /**
     * Waktu tamu membatalkan pesanan sendiri, atau null bila dibatalkan staf atau sistem. Catatan lama yang hanya
     * berisi "Dibatalkan tamu" tanpa waktu memakai updated_at.
     */
    public static function waktuBatalTamu(ServiceOrder $o): ?CarbonImmutable
    {
        $pola = '/(?:^| · )'.preg_quote(self::PENANDA_BATAL_TAMU, '/').'(?: (\d{4}-\d{2}-\d{2} \d{2}:\d{2}))?$/u';
        if ($o->status !== 'cancelled' || ! preg_match($pola, (string) $o->note, $m)) {
            return null;
        }

        return isset($m[1]) ? CarbonImmutable::createFromFormat('Y-m-d H:i', $m[1]) : CarbonImmutable::instance($o->updated_at);
    }

    /** Masih menunggu waktunya (belum masuk kolom Baru). */
    public static function menunggu(ServiceOrder $o, ?CarbonInterface $kini = null): bool
    {
        return $o->order_date->gt(CarbonImmutable::instance($kini ?? now())->addMinutes(self::MENIT_SIAPKAN));
    }
}
