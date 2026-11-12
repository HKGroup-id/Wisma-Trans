<?php

namespace App\Support;

use Closure;

use function Illuminate\Support\defer;

/**
 * Kirim WhatsApp/email setelah respons dikirim ke browser, supaya halaman tamu dan staf tidak menunggu Fonnte, server
 * email, atau pembuatan PDF. $nama mencegah kiriman dobel dalam satu request: callback bernama sama hanya dijalankan sekali.
 *
 * - Server dengan fastcgi_finish_request (PHP-FPM): defer() Laravel, dijalankan setelah koneksi ditutup.
 * - php artisan serve / Apache mod_php (XAMPP): proses PHP terpisah (KirimLatar), karena di sana defer() tetap ditunggu browser.
 * - Perintah artisan (midtrans:sinkron, penjadwal, kirim:latar): callback dijalankan di akhir perintah.
 *
 * Callback yang ditambahkan dari dalam callback tertunda tidak akan dijalankan Laravel, jadi di dalamnya pengiriman
 * langsung dijalankan. Kegagalan kirim tetap dicatat di log oleh pemanggil.
 */
class KirimNanti
{
    private static bool $sedang = false;

    public static function jalankan(callable $kirim, ?string $nama = null): void
    {
        if (self::$sedang) {
            $kirim();

            return;
        }
        if ($kirim instanceof Closure && KirimLatar::aktif()) {
            KirimLatar::tambah($kirim, $nama);

            return;
        }
        // always: tetap dikirim walau respons berstatus galat (misalnya pembayaran diterima lalu halaman lain gagal)
        defer(fn () => self::sekarang($kirim), $nama, always: true);
    }

    /** Jalankan sekarang; KirimNanti di dalamnya ikut langsung dijalankan. */
    public static function sekarang(callable $kirim): void
    {
        $sebelum = self::$sedang;
        self::$sedang = true;
        try {
            $kirim();
        } finally {
            self::$sedang = $sebelum;
        }
    }
}
