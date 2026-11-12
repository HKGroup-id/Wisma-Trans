<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\SerializableClosure\SerializableClosure;
use Symfony\Component\Process\PhpExecutableFinder;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Pengiriman WhatsApp/email/PDF di proses PHP terpisah, untuk server tanpa fastcgi_finish_request (php artisan serve dan
 * Apache mod_php XAMPP). Di server itu defer() Laravel tetap ditunggu browser: koneksi baru ditutup setelah callback
 * tertunda selesai, dan php artisan serve di Windows hanya punya satu worker sehingga permintaan berikutnya (cek status,
 * muat ulang halaman) ikut antre. Hasil uji: jawaban turun dari ±3 detik menjadi ±0,01 detik.
 *
 * Callback dikumpulkan selama request, lalu di akhir request (defer) diserialisasi bertanda tangan APP_KEY
 * (SerializableClosure) ke storage/framework/kirim-latar dan dijalankan `php artisan kirim:latar {berkas}` di latar.
 * Callback yang gagal diserialisasi, atau bila proses latar gagal dijalankan, dijalankan di proses ini seperti biasa.
 */
class KirimLatar
{
    public const FOLDER = 'framework/kirim-latar';

    /** @var array<string, Closure> */
    private static array $antre = [];

    /** Paksa aktif/nonaktif (tes); null = menurut lingkungan. */
    public static ?bool $paksa = null;

    /** Pengganti peluncur proses (tes): fn (string $berkas): bool. */
    public static ?Closure $peluncur = null;

    public static function aktif(): bool
    {
        if (self::$paksa !== null) {
            return self::$paksa;
        }

        return config('wisma.kirim_latar', true)
            && ! app()->runningInConsole() && ! app()->runningUnitTests()
            && ! function_exists('fastcgi_finish_request') && ! function_exists('litespeed_finish_request')
            && self::php() !== null;
    }

    /** Callback bernama sama dalam satu request: yang terakhir yang dijalankan (sama dengan defer() Laravel). */
    public static function tambah(Closure $kirim, ?string $nama = null): void
    {
        if (! self::$antre) {
            defer(fn () => self::lepas(), 'kirim-latar', always: true);
        }
        self::$antre[$nama ?? (string) Str::uuid()] = $kirim;
    }

    /** Akhir request: serialisasi semua callback ke satu berkas, lalu jalankan satu proses latar. */
    public static function lepas(): void
    {
        $antre = self::$antre;
        self::$antre = [];
        $paket = [];
        foreach ($antre as $nama => $kirim) {
            try {
                $paket[$nama] = serialize(new SerializableClosure($kirim));
            } catch (Throwable $e) {
                // Tidak bisa dibawa ke proses lain (misalnya objek anonim): kirim di sini
                KirimNanti::sekarang($kirim);
            }
        }
        if (! $paket) {
            return;
        }

        $berkas = Str::uuid().'.bin';
        $jalur = self::jalur($berkas);
        try {
            @mkdir(dirname($jalur), 0775, true);
            $isi = serialize($paket);
            file_put_contents($jalur, hash_hmac('sha256', $isi, (string) config('app.key'))."\n".$isi);
            if ((self::$peluncur ?? fn (string $b) => self::luncurkan($b))($berkas)) {
                return;
            }
        } catch (Throwable $e) {
            Log::warning('Proses kirim latar gagal disiapkan', ['pesan' => $e->getMessage()]);
        }
        // Gagal meluncurkan: jalankan di proses ini supaya tidak ada pesan yang hilang
        @unlink($jalur);
        foreach (array_keys($paket) as $nama) {
            KirimNanti::sekarang($antre[$nama]);
        }
    }

    /**
     * Isi berkas (dipanggil perintah kirim:latar): callback yang tanda tangannya cocok. Berkas langsung dihapus supaya
     * tidak dijalankan dua kali.
     *
     * @return list<Closure>
     */
    public static function ambil(string $berkas): array
    {
        if (! preg_match('/^[0-9a-f-]{36}\.bin$/', $berkas) || ! is_file($jalur = self::jalur($berkas))) {
            return [];
        }
        $isi = (string) file_get_contents($jalur);
        @unlink($jalur);
        [$tanda, $data] = array_pad(explode("\n", $isi, 2), 2, '');
        if (! hash_equals(hash_hmac('sha256', $data, (string) config('app.key')), $tanda)) {
            Log::warning('Berkas kirim latar ditolak: tanda tangan tidak cocok', ['berkas' => $berkas]);

            return [];
        }

        return array_values(array_map(fn (string $s) => unserialize($s)->getClosure(), unserialize($data)));
    }

    public static function jalur(string $berkas): string
    {
        return storage_path(self::FOLDER.DIRECTORY_SEPARATOR.$berkas);
    }

    /** Jalankan `php artisan kirim:latar {berkas}` tanpa menunggu dan tanpa menahan koneksi browser. */
    private static function luncurkan(string $berkas): bool
    {
        $php = self::php();
        if ($php === null) {
            return false;
        }
        $perintah = escapeshellarg($php).' '.escapeshellarg(base_path('artisan')).' kirim:latar '.$berkas;
        if (PHP_OS_FAMILY === 'Windows') {
            // start /B: proses berdiri sendiri di konsol yang sama, tanpa jendela baru
            $pipa = popen('start "" /B '.$perintah.' > NUL 2>&1', 'r');
            if ($pipa === false) {
                return false;
            }
            pclose($pipa);

            return true;
        }
        exec($perintah.' > /dev/null 2>&1 &', $keluaran, $kode);

        return $kode === 0;
    }

    private static function php(): ?string
    {
        static $php = false;
        if ($php === false) {
            $temuan = in_array(PHP_SAPI, ['cli', 'cli-server'], true) ? PHP_BINARY : (new PhpExecutableFinder)->find(false);
            $php = $temuan && is_file($temuan) ? $temuan : null;
        }

        return $php;
    }
}
