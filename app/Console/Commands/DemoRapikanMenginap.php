<?php

namespace App\Console\Commands;

use App\Services\Demo\RapikanMenginap;
use App\Services\Demo\WaktuDemo;
use App\Services\Reservasi\FolioService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Merapikan data demo: reservasi yang masih menginap padahal tanggal keluarnya sudah lewat di-check-out pada tanggal
 * semestinya (lihat App\Services\Demo\RapikanMenginap). Bukan migration atau seeder; struktur tabel tidak berubah.
 *
 *   php artisan demo:rapikan-menginap --dry-run   hanya menampilkan rencana
 *   php artisan demo:rapikan-menginap             minta konfirmasi, lalu jalankan per reservasi
 */
class DemoRapikanMenginap extends Command
{
    protected $signature = 'demo:rapikan-menginap {--dry-run : hanya tampilkan rencana tanpa mengubah data}';

    protected $description = 'Check-out reservasi demo yang tanggal keluarnya sudah lewat, lunasi atau jadikan piutang, kamar kembali Siap';

    public function handle(RapikanMenginap $rapikan): int
    {
        WaktuDemo::tanpaPesanKeluar();
        $sasaran = $rapikan->sasaran();
        if ($sasaran->isEmpty()) {
            $this->info('Tidak ada reservasi menginap yang tanggal keluarnya sudah lewat.');

            return self::SUCCESS;
        }

        $rencana = $sasaran->map(fn ($r) => $rapikan->rencana($r));
        $this->table(['Kode', 'Kamar', 'Total nota', 'Sisa', 'Tindakan'], $rencana->map(fn ($p) => [
            $p['kode'], implode(', ', $p['kamar']), FolioService::rp($p['total']), FolioService::rp($p['sisa']), $p['tindakan'],
        ])->all());

        if ($this->option('dry-run')) {
            $this->info('Dry run: tidak ada data yang diubah.');

            return self::SUCCESS;
        }
        if (! $this->confirm("Rapikan {$sasaran->count()} reservasi di atas?")) {
            $this->warn('Dibatalkan, tidak ada data yang diubah.');

            return self::SUCCESS;
        }

        $dirapikan = 0;
        $siap = [];
        $piutang = 0.0;
        foreach ($sasaran as $r) {
            try {
                $hasil = $rapikan->jalankan($r);
            } catch (Throwable $e) {
                $alasan = $e instanceof ValidationException ? collect($e->errors())->flatten()->join(' ') : $e->getMessage();
                $this->error("{$r->reservation_code} gagal: {$alasan}");

                continue;
            }
            $dirapikan++;
            $siap = [...$siap, ...$hasil['kamarSiap']];
            $piutang += $hasil['piutang'];
            $this->line("{$r->reservation_code} dirapikan".($hasil['kamarSiap'] ? '; Siap: Kamar '.implode(', ', $hasil['kamarSiap']) : ''));
            foreach ($hasil['catatan'] as $c) {
                $this->warn("  {$c}");
            }
        }

        $this->newLine();
        $this->info("Reservasi dirapikan: {$dirapikan} dari {$sasaran->count()}");
        $this->info('Kamar kembali Siap: '.($siap ? count($siap).' (Kamar '.implode(', ', $siap).')' : '0'));
        $this->info('Piutang terbentuk: '.FolioService::rp($piutang));

        return $dirapikan === $sasaran->count() ? self::SUCCESS : self::FAILURE;
    }
}
