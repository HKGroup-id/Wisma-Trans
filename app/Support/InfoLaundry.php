<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Teks informasi halaman /laundry (tamu.laundry): dua jalur pesan (menginap/luar), jenis cucian, jam layanan, dan tanya jawab.
 * Harga per kg dan berat minimal TIDAK di sini: dibaca dari layanan laundry (tabel services) dan LaundryService::MIN_KG.
 *
 * DATA SEMENTARA — konfirmasi ke pihak wisma.
 */
class InfoLaundry
{
    /**
     * DATA SEMENTARA — konfirmasi ke pihak wisma. Dua jalur pesan di bagian "Cara pesan".
     * Kunci 'jenis' = parameter jenis di halaman pesan (PesanLaundry::$jenis, menginap | luar).
     *
     * @var array{jenis: string, judul: string, sub: string, langkah: list<array{0: string, 1: string}>, kaki: string, tombol: string}
     */
    public const JALUR_MENGINAP = [
        'jenis' => 'menginap',
        'judul' => 'Sedang menginap',
        'sub' => 'Pesan dari kamar, tanpa repot',
        'langkah' => [
            ['Pesan dan pilih kamar', 'Isi formulir laundry, pilih kamar Anda.'],
            ['Cucian diambil ke kamar', 'Petugas kami mengambil cucian ke kamar Anda, lalu menimbangnya.'],
            ['Diantar kembali', 'Cucian bersih diantar ke kamar, selesai dalam 24 jam.'],
        ],
        'kaki' => 'Tagihkan ke kamar, atau bayar setelah ditimbang sebelum cucian dikerjakan.',
        'tombol' => 'Pesan dari kamar',
    ];

    /** DATA SEMENTARA — konfirmasi ke pihak wisma. Bentuk sama dengan JALUR_MENGINAP. */
    public const JALUR_LUAR = [
        'jenis' => 'luar',
        'judul' => 'Tamu dari luar',
        'sub' => 'Antar sendiri ke resepsionis',
        'langkah' => [
            ['Pesan dengan nama dan WhatsApp', 'Isi formulir, lalu bawa cucian ke resepsionis.'],
            ['Ditimbang, lalu dibayar', 'Tagihan dan tautan pembayaran kami kirim ke WhatsApp Anda.'],
            ['Dikerjakan setelah dibayar', 'Cucian selesai dalam 24 jam setelah tagihan dibayar.'],
            ['Ambil di resepsionis', 'Kami kabari lewat WhatsApp saat cucian siap diambil.'],
        ],
        'kaki' => 'Bayar online lewat tautan, atau tunai/QRIS di resepsionis.',
        'tombol' => 'Pesan tamu luar',
    ];

    // DATA SEMENTARA — konfirmasi ke pihak wisma
    public const DITERIMA = [
        'Kaos dan kemeja',
        'Celana dan rok',
        'Pakaian dalam dan kaus kaki',
        'Handuk dan sarung pribadi',
    ];

    // DATA SEMENTARA — konfirmasi ke pihak wisma
    public const TIDAK_DITERIMA = [
        'Jas, blazer, dan dry clean',
        'Bahan kulit dan bulu',
        'Sepatu dan tas',
        'Selimut atau bed cover tebal',
    ];

    public const CATATAN_JENIS = 'Ragu dengan pakaian Anda? Tanyakan dulu ke resepsionis.';

    /**
     * DATA SEMENTARA — konfirmasi ke pihak wisma. [layanan, hari, jam]. Satu-satunya sumber jam laundry: baris pertama
     * (penerimaan cucian) dibaca jamTerima()/diLuarJam() untuk WhatsApp, formulir tamu, dan label staf.
     */
    public const JAM_LAYANAN = [
        ['Penerimaan cucian', 'Setiap hari', '07.00–18.00'],
        ['Pengantaran ke kamar', 'Setiap hari', '08.00–21.00'],
    ];

    public const CATATAN_JAM = 'Semua jam dalam WITA.';

    /** Kalimat batas simpan cucian yang sudah selesai, dipakai persis sama di tanya jawab dan WhatsApp. */
    public const BATAS_SIMPAN = 'Cucian kami simpan paling lama 30 hari setelah selesai. Mohon diambil sebelum batas tersebut.';

    /**
     * Jam penerimaan cucian ['07.00', '18.00'] dari JAM_LAYANAN baris pertama.
     *
     * @return array{0: string, 1: string}
     */
    public static function jamTerima(): array
    {
        [$buka, $tutup] = explode('–', self::JAM_LAYANAN[0][2]);

        return [trim($buka), trim($tutup)];
    }

    /**
     * Dipesan di luar jam penerimaan cucian (sebelum jam buka atau setelah jam tutup, zona waktu aplikasi). Pesanan tetap
     * diterima; hanya kabar penjemputan/pengantaran yang berbeda (teksLuarJam).
     */
    public static function diLuarJam(?CarbonInterface $saat = null): bool
    {
        $jam = Carbon::instance($saat ?? now())->setTimezone(config('app.timezone'))->format('H.i');
        [$buka, $tutup] = self::jamTerima();

        return $jam < $buka || $jam > $tutup;
    }

    /**
     * Kabar untuk pesanan di luar jam: tamu menginap "Petugas kami menjemput cucian ke kamar 205 mulai pukul 07.00.",
     * tamu luar "Silakan antar cucian ke resepsionis pukul 07.00–18.00." $kamar null pada tamu menginap: "kamar Anda".
     */
    public static function teksLuarJam(bool $menginap, ?string $kamar = null): string
    {
        [$buka, $tutup] = self::jamTerima();

        return $menginap
            ? 'Petugas kami menjemput cucian ke '.($kamar ? "kamar {$kamar}" : 'kamar Anda')." mulai pukul {$buka}."
            : "Silakan antar cucian ke resepsionis pukul {$buka}–{$tutup}.";
    }

    /** Label staf untuk pesanan tamu menginap yang masuk di luar jam: "Jemput mulai 07.00". */
    public static function labelJemput(): string
    {
        return 'Jemput mulai '.self::jamTerima()[0];
    }

    /**
     * DATA SEMENTARA — konfirmasi ke pihak wisma. [pertanyaan, jawaban]
     * Jawaban pembayaran mengikuti LaundryService: bayar sekarang dibayar setelah ditimbang dan cucian baru dikerjakan
     * setelah lunas (LaundryService::siap); tamu menginap boleh menagihkan ke kamar.
     */
    public const TANYA_JAWAB = [
        ['Berapa lama cucian selesai?', 'Selesai dalam 24 jam setelah tagihan dibayar. Bila ditagihkan ke kamar, 24 jam setelah cucian ditimbang.'],
        ['Kapan saya membayar?', 'Setelah cucian ditimbang. Cucian kami kerjakan setelah tagihan dibayar, kecuali Anda menginap dan memilih menagihkannya ke kamar.'],
        ['Berapa lama cucian disimpan?', self::BATAS_SIMPAN],
        ['Bagaimana dengan noda atau pakaian yang mudah luntur?', 'Beri tahu kami di catatan pesanan. Pakaian yang mudah luntur sebaiknya dipisahkan.'],
        ['Apakah bisa layanan kilat?', 'Silakan tanyakan ke resepsionis untuk ketersediaannya.'],
    ];
}
