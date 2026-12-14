<?php

namespace App\Support;

use App\Models\Institution;
use App\Models\Reservation;
use App\Services\Layanan\AulaService;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonInterface;

/**
 * Satu sumber teks aturan reservasi dalam bahasa sehari-hari: halaman /ketentuan, ringkasan di formulir pengajuan
 * instansi, halaman reservasi PIC, pesan persetujuan dan perubahan, serta peringatan untuk staf. Angka selalu dibaca dari
 * pengaturan (dp_min_percent, cancellation_*, jam check-in/out, dp_instansi_nights, dp_instansi_due_hours,
 * instansi_free_cancel_days, instansi_baru_max_nights) lewat fungsi ReservasiService/Institution, jadi teks ikut berubah
 * bila Manager mengubah pengaturan.
 */
class KetentuanReservasi
{
    /** Tanggal masuk baru yang bergeser lebih dari sekian hari dari tanggal lama memunculkan peringatan "mundur jauh". */
    public const HARI_MUNDUR_JAUH = 7;

    public const TEKS_HANYA_MANAGER = 'Perubahan reservasi instansi hanya bisa dilakukan Manager.';

    public const LABEL_ALASAN = 'Alasan perubahan (wajib)';

    public const CONTOH_ALASAN = 'Kegiatan diundur panitia';

    public const JUDUL_PERORANGAN = 'Tamu perorangan';

    public const JUDUL_INSTANSI = 'Instansi / rombongan';

    public const JUDUL_AULA = 'Sewa aula';

    /* ======================== Halaman /ketentuan ======================== */

    /** @return list<array{judul: string, teks: string}> */
    public static function perorangan(): array
    {
        $persenBatal = ReservasiService::persenPengembalian();
        $hari = ReservasiService::hariMinimalBatal() + 1;

        return [
            ['judul' => 'Uang muka', 'teks' => 'Setelah memesan, bayar uang muka '.ReservasiService::persenUangMuka().'% dari total. Sisanya dibayar saat check-out.'],
            ['judul' => 'Batal', 'teks' => "Batal paling lambat H-{$hari} sebelum pukul ".ReservasiService::jamCheckIn().': uang muka kembali '
                .($persenBatal >= 100 ? 'penuh' : $persenBatal.'%').'. Lewat dari itu, uang muka tidak kembali.'],
            ['judul' => 'Terlambat', 'teks' => 'Datang terlambat? Kabari kami, kamar tetap kami simpan sampai tanggal check-out. Malam yang terlewat tetap dihitung.'],
            ['judul' => 'Tidak datang', 'teks' => 'Tanpa kabar, kamar kami simpan sampai pukul '.ReservasiService::jamCheckOut().' keesokan harinya. Setelah itu kamar dilepas dan uang muka tidak kembali.'],
        ];
    }

    /** @return list<array{kunci: string, judul: string, teks: string}> */
    public static function instansi(): array
    {
        $n = ReservasiService::malamUangMukaInstansi();
        $hariBatal = ReservasiService::hariBatalGratisInstansi();

        return [
            ['kunci' => 'pengajuan', 'judul' => 'Pengajuan', 'teks' => 'Kirim pengajuan dulu. Kamar belum kami simpan sampai pengajuan disetujui, paling lambat '.ReservasiService::teksJamProses().'.'],
            ['kunci' => 'uang-muka', 'judul' => 'Uang muka', 'teks' => "Setelah disetujui, bayar uang muka sebesar biaya {$n} malam pertama. Menginap kurang dari {$n} malam? Bayar seluruhnya di depan. "
                .'Bayar paling lambat '.self::teksBatasBayarInstansi().' setelah disetujui.'],
            ['kunci' => 'batal', 'judul' => 'Batal', 'teks' => "Batal paling lambat {$hariBatal} hari sebelum datang: uang muka kembali penuh. Batal kurang dari {$hariBatal} hari atau tidak datang: uang muka tidak kembali."],
            ['kunci' => 'perubahan', 'judul' => 'Perubahan', 'teks' => 'Ingin menambah atau mengurangi kamar, ganti tipe, atau ganti tanggal? Hubungi kami. Kalau jadi lebih banyak, bayar tambahannya sebelum check-in. '
                .'Kalau jadi lebih sedikit, kelebihan uang Anda kami simpan untuk tagihan, dan sisanya kami kembalikan saat check-out.'],
            ['kunci' => 'terlambat', 'judul' => 'Terlambat', 'teks' => 'Kabari kami kalau rombongan datang terlambat. Kamar tetap kami simpan sampai tanggal check-out. Tanpa kabar, kamar kami simpan selama malam yang sudah dibayar.'],
            ['kunci' => 'peserta-batal', 'judul' => 'Peserta tidak jadi datang', 'teks' => 'Ada peserta yang batal? Beri tahu petugas kami. Kamarnya akan dilepas, dan uang untuk kamar itu tidak kembali.'],
            ['kunci' => 'menginap-lama', 'judul' => 'Menginap lama', 'teks' => 'Instansi yang belum kami verifikasi bisa memesan paling lama '.Institution::batasMalamBaru().' malam dan melunasinya di depan. '
                .'Menginap lebih lama atau ingin tagihan dikirim ke kantor setelah check-out perlu verifikasi instansi dan penanggung jawab terlebih dahulu.'],
            ['kunci' => 'bayar-belakang', 'judul' => 'Bayar setelah check-out', 'teks' => 'Tagihan dikirim ke kantor setelah check-out hanya untuk instansi yang sudah kami verifikasi, penanggung jawabnya sudah kami konfirmasi sebagai pegawai, dan melampirkan surat resmi.'],
        ];
    }

    /**
     * Ketentuan sewa aula (halaman /aula, /ketentuan, nota aula). Angka dari AulaService.
     *
     * @return list<array{judul: string, teks: string}>
     */
    public static function aula(): array
    {
        $jamBatas = str_replace(':', '.', AulaService::JAM_BATAS);
        $hariBatal = AulaService::HARI_BATAL_GRATIS;

        return [
            ['judul' => 'Lama sewa', 'teks' => 'Aula disewa per hari penuh, paling lama '.AulaService::MAKS_HARI.' hari.'],
            ['judul' => 'Pengajuan', 'teks' => 'Pengajuan diproses Manager paling lambat 3×24 jam. Bila belum diproses, pengajuan dibatalkan otomatis.'],
            ['judul' => 'Uang muka', 'teks' => 'Setelah disetujui, bayar uang muka '.AulaService::PERSEN_UANG_MUKA.'% paling lambat '.AulaService::HARI_UANG_MUKA
                ." hari kemudian pukul {$jamBatas}. Sisanya dilunasi paling lambat sehari sebelum acara pukul {$jamBatas}."],
            ['judul' => 'Pemesanan mendadak', 'teks' => 'Pemesanan mendadak dilunasi sekaligus sesuai batas yang tertera di WhatsApp.'],
            ['judul' => 'Lewat batas bayar', 'teks' => 'Bila uang muka atau pelunasan tidak dibayar sampai batas, pemesanan dibatalkan otomatis.'],
            ['judul' => 'Pembatalan', 'teks' => "Pembatalan {$hariBatal} hari atau lebih sebelum acara: uang muka dikembalikan. Kurang dari {$hariBatal} hari: uang muka tidak dikembalikan."],
            ['judul' => 'Cara bayar', 'teks' => 'Pembayaran lewat online (perlu masuk akun) atau langsung di resepsionis.'],
        ];
    }

    /** Poin instansi tertentu menurut kunci (pengajuan, uang-muka, batal, perubahan, ...). @param list<string> $kunci */
    public static function poinInstansi(array $kunci): array
    {
        return array_values(array_filter(self::instansi(), fn ($p) => in_array($p['kunci'], $kunci, true)));
    }

    /** "3 hari" dari dp_instansi_due_hours (72), atau "36 jam" bila bukan kelipatan 24. */
    public static function teksBatasBayarInstansi(): string
    {
        $jam = ReservasiService::jamBatasBayarInstansi();

        return $jam % 24 === 0 ? ($jam / 24).' hari' : $jam.' jam';
    }

    public static function url(): string
    {
        return route('ketentuan');
    }

    public static function kontak(): string
    {
        return KontakWisma::telepon();
    }

    /* ======================== Halaman reservasi PIC ======================== */

    /** "Batal gratis sampai Selasa, 13 Okt 2026 pukul 14.00. Setelah itu uang muka tidak kembali." */
    public static function batalGratisPic(Reservation $r): ?string
    {
        $batas = ReservasiService::batasBatalGratisInstansi($r);
        if (! $batas || ReservasiService::tanpaBatalGratis($r) || now()->gt($batas)) {
            return null;
        }

        return 'Batal gratis sampai '.$batas->translatedFormat('l, j M Y').' pukul '.$batas->format('H.i').'. Setelah itu uang muka tidak kembali.';
    }

    public static function perubahanOlehPengelola(): string
    {
        return 'Perubahan reservasi instansi dilakukan oleh pengelola. Hubungi kami di '.self::kontak().'.';
    }

    public static function kekuranganPic(float $kurang): string
    {
        return 'Ada tambahan pembayaran '.self::rp($kurang).' karena pesanan bertambah. Mohon dilunasi sebelum check-in.';
    }

    public static function saldoPic(float $saldo): string
    {
        return 'Kami menyimpan kelebihan uang Anda '.self::rp($saldo).'. Uang ini otomatis mengurangi tagihan saat check-out.';
    }

    /* ======================== Staf ======================== */

    public static function peringatanMendadak(int $hari): string
    {
        return "Rombongan dijadwalkan datang {$hari} hari lagi. Kamar di tanggal lama mungkin sulit disewakan lagi.";
    }

    public static function peringatanMundurJauh(int $hari): string
    {
        return "Tanggal baru mundur {$hari} hari dari rencana awal. Kalau rombongan sebenarnya batal, lebih tepat diproses sebagai pembatalan.";
    }

    /**
     * Peringatan saat Manager mengubah tanggal reservasi instansi (bukan blokir; alasan wajib bila ada): "mendadak" bila
     * diubah kurang dari instansi_free_cancel_days hari sebelum tanggal masuk lama, "mundur jauh" bila tanggal masuk baru
     * lebih dari HARI_MUNDUR_JAUH hari setelah tanggal masuk lama.
     *
     * @return list<string>
     */
    public static function peringatanUbahTanggal(CarbonInterface $masukLama, CarbonInterface $masukBaru, ?CarbonInterface $kini = null): array
    {
        if ($masukLama->toDateString() === $masukBaru->toDateString()) {
            return [];
        }
        $kini ??= now();
        $hasil = [];
        $sisaHari = (int) $kini->copy()->startOfDay()->diffInDays($masukLama->copy()->startOfDay(), false);
        if ($sisaHari < ReservasiService::hariBatalGratisInstansi()) {
            $hasil[] = self::peringatanMendadak(max(0, $sisaHari));
        }
        $geser = (int) $masukLama->copy()->startOfDay()->diffInDays($masukBaru->copy()->startOfDay(), false);
        if ($geser > self::HARI_MUNDUR_JAUH) {
            $hasil[] = self::peringatanMundurJauh($geser);
        }

        return $hasil;
    }

    public static function checkInKurangBayar(float $kurang): string
    {
        return 'Uang muka masih kurang '.self::rp($kurang).'. Minta tamu melunasi dulu, setelah itu check-in bisa dilanjutkan.';
    }

    public static function saldoStaf(float $saldo): string
    {
        return 'Ada kelebihan uang '.self::rp($saldo).' dari perubahan pesanan. Uang ini disimpan dan otomatis mengurangi tagihan saat check-out.';
    }

    public static function kekuranganStaf(float $kurang): string
    {
        return 'Pesanan bertambah. Tamu perlu membayar tambahan '.self::rp($kurang).' sebelum check-in.';
    }

    public static function lencanaDatangSebagian(int $n): string
    {
        return "{$n} kamar belum ada tamunya. Tanyakan ke penanggung jawab rombongan: menyusul atau tidak jadi datang?";
    }

    public static function judulLepas(string $nomor): string
    {
        return "Lepas kamar {$nomor}?";
    }

    public const ISI_LEPAS = 'Kamar ini akan bisa disewakan lagi. Uang untuk kamar ini tidak dikembalikan.';

    public const TOMBOL_LEPAS = 'Ya, lepas kamar';

    public static function tamuTidakDatang(CarbonInterface $batas): string
    {
        return 'Tamu belum datang dan tidak ada kabar. Kamar dilepas otomatis pukul '.$batas->format('H.i').' hari ini.';
    }

    /** "Pengajuan ini sudah menunggu lebih dari 1 hari. ..." (JAM_PROSES_PENGAJUAN). */
    public static function pengajuanLewat(): string
    {
        $jam = ReservasiService::JAM_PROSES_PENGAJUAN;

        return 'Pengajuan ini sudah menunggu lebih dari '.($jam % 24 === 0 ? ($jam / 24).' hari' : $jam.' jam').'. Segera proses supaya kamar tidak keburu penuh.';
    }

    private static function rp(float $n): string
    {
        return 'Rp'.number_format($n, 0, ',', '.');
    }
}
