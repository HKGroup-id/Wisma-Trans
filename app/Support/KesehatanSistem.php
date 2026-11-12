<?php

namespace App\Support;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Kesehatan sistem untuk Dashboard Admin, dari cache yang diisi saat sesuatu terjadi (tanpa tabel baru):
 * - penjadwal: denyut tiap menit dari schedule:work (routes/console.php) dan hasil terakhir tiap perintah terjadwal
 *   (event ScheduledTaskFinished/Failed, lihat AppServiceProvider);
 * - WhatsApp: hasil kiriman Fonnte terakhir (WhatsAppService::kirim);
 * - email: waktu email terakhir terkirim (event MessageSent);
 * - jumlah baris ERROR di log Laravel hari ini.
 */
final class KesehatanSistem
{
    public const KUNCI_DENYUT = 'kesehatan:penjadwal';

    public const KUNCI_PERINTAH = 'kesehatan:perintah';

    public const KUNCI_WHATSAPP = 'kesehatan:whatsapp';

    public const KUNCI_EMAIL = 'kesehatan:email';

    /** Penjadwal dianggap mati bila denyutnya lebih lama dari ini. */
    public const MENIT_PENJADWAL = 30;

    public const PERINGATAN_PENJADWAL = 'Penjadwal tidak berjalan. Jalankan php artisan schedule:work.';

    public static function denyutPenjadwal(): void
    {
        Cache::forever(self::KUNCI_DENYUT, now()->toIso8601String());
    }

    /** Hasil perintah terjadwal terakhir: nama, berhasil, waktu. */
    public static function catatPerintah(Event $tugas, bool $berhasil): void
    {
        $nama = preg_match("/artisan'?\\s+'?([\\w:-]+)/", (string) $tugas->command, $m) ? $m[1] : ($tugas->description ?: 'tugas terjadwal');
        if ($nama === 'denyut-penjadwal') {
            return;
        }
        Cache::forever(self::KUNCI_PERINTAH, ['nama' => $nama, 'berhasil' => $berhasil, 'waktu' => now()->toIso8601String()]);
    }

    public static function catatWhatsApp(bool $berhasil, string $keterangan): void
    {
        Cache::forever(self::KUNCI_WHATSAPP, ['berhasil' => $berhasil, 'keterangan' => mb_substr($keterangan, 0, 120), 'waktu' => now()->toIso8601String()]);
    }

    public static function catatEmail(): void
    {
        Cache::forever(self::KUNCI_EMAIL, now()->toIso8601String());
    }

    /** Waktu denyut penjadwal terakhir, atau null bila belum pernah berjalan. */
    public static function penjadwalTerakhir(): ?Carbon
    {
        $w = Cache::get(self::KUNCI_DENYUT);

        return $w ? Carbon::parse($w) : null;
    }

    public static function penjadwalMati(): bool
    {
        $w = self::penjadwalTerakhir();

        return ! $w || $w->lt(now()->subMinutes(self::MENIT_PENJADWAL));
    }

    /**
     * @return array{penjadwal: array{waktu: ?Carbon, mati: bool}, perintah: ?array{nama: string, berhasil: bool, waktu: Carbon},
     *     whatsapp: array{siap: bool, terakhir: ?array{berhasil: bool, keterangan: string, waktu: Carbon}}, email: ?Carbon, error: ?int}
     */
    public static function ringkasan(): array
    {
        $waktu = fn (?array $x) => $x ? [...$x, 'waktu' => Carbon::parse($x['waktu'])] : null;
        $email = Cache::get(self::KUNCI_EMAIL);

        return [
            'penjadwal' => ['waktu' => self::penjadwalTerakhir(), 'mati' => self::penjadwalMati()],
            'perintah' => $waktu(Cache::get(self::KUNCI_PERINTAH)),
            'whatsapp' => ['siap' => filled(config('services.fonnte.token')), 'terakhir' => $waktu(Cache::get(self::KUNCI_WHATSAPP))],
            'email' => $email ? Carbon::parse($email) : null,
            'error' => self::errorHariIni(),
        ];
    }

    /** Baris ERROR log hari ini (laravel-YYYY-MM-DD.log bila kanal daily, selain itu laravel.log); null bila tidak terbaca. Di-cache 1 menit. */
    public static function errorHariIni(): ?int
    {
        return Cache::remember('kesehatan:error:'.today()->toDateString(), 60, function () {
            $hari = today()->toDateString();
            $berkas = collect([storage_path("logs/laravel-{$hari}.log"), storage_path('logs/laravel.log')])->first(fn ($f) => is_file($f));
            if (! $berkas) {
                return 0;
            }
            try {
                $f = fopen($berkas, 'r');
                $n = 0;
                $awal = '['.$hari;
                while (($baris = fgets($f)) !== false) {
                    if (str_starts_with($baris, $awal) && preg_match('/^\[[^\]]+\] \w+\.ERROR:/', $baris)) {
                        $n++;
                    }
                }
                fclose($f);

                return $n;
            } catch (Throwable) {
                return null;
            }
        });
    }
}
