<?php

namespace App\Console\Commands;

use App\Services\Demo\SkenarioSmartCleaning;
use App\Services\Demo\WaktuDemo;
use App\Services\SmartCleaning\NilaiKriteria;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Skenario AHP–SAW dan Greedy yang selalu sama untuk demo sidang, pada hari ini (lihat App\Services\Demo\SkenarioSmartCleaning).
 * Selalu dimulai dengan reset, jadi menjalankannya berulang kali memberi hasil yang sama. Bukan migration atau seeder.
 *
 *   php artisan demo:smart-cleaning           susun skenario dan tampilkan nilai C1–C3 serta perkiraan urutan
 *   php artisan demo:smart-cleaning --csv     juga simpan storage/app/demo/smart-cleaning-YYYYMMDD.csv
 *   php artisan demo:smart-cleaning --reset   hanya hapus data skenario sebelumnya
 */
class DemoSmartCleaning extends Command
{
    protected $signature = 'demo:smart-cleaning {--reset : hanya hapus data skenario sebelumnya} {--csv : simpan nilai ke CSV untuk dicocokkan di Excel}';

    protected $description = 'Siapkan skenario demo Smart Cleaning (AHP–SAW dan Greedy) untuk hari ini';

    public function handle(SkenarioSmartCleaning $skenario): int
    {
        WaktuDemo::tanpaPesanKeluar();
        try {
            if ($this->option('reset')) {
                $n = $skenario->reset();
                $this->info("Data skenario dihapus: {$n['reservasi']} reservasi demo, {$n['tugas']} tugas Housekeeping, {$n['batch']} batch prioritas, "
                    ."{$n['ketersediaan']} ketersediaan staf hari ini. Kamar ".implode(', ', SkenarioSmartCleaning::KAMAR).' kembali Siap.');

                return self::SUCCESS;
            }
            $siap = $skenario->siapkan();
        } catch (RuntimeException|ValidationException $e) {
            foreach (explode("\n", $e instanceof ValidationException ? collect($e->errors())->flatten()->join(' ') : $e->getMessage()) as $baris) {
                $this->error($baris);
            }

            return self::FAILURE;
        }

        $sekarang = $siap['sekarang'];
        $this->info('Skenario disiapkan pada '.$sekarang->translatedFormat('l, j M Y H.i').' WITA.');
        $this->table(['', 'Kamar', 'Keadaan'], collect(SkenarioSmartCleaning::KAMAR)->map(fn ($nomor, $k) => [$k, $nomor, SkenarioSmartCleaning::KETERANGAN[$k]])->values()->all());
        $this->line('Staf hadir: '.($siap['hadir'] ? implode(', ', $siap['hadir']) : '-').'; libur: '.($siap['libur'] ?? '-'));
        foreach ($siap['peringatan'] as $p) {
            $this->warn($p);
        }

        try {
            $p = $skenario->pratinjau($sekarang);
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->join(' '));

            return self::FAILURE;
        }
        $kode = array_keys($p['bobot']);
        $this->newLine();
        $this->line("Bobot AHP ({$p['sesi']}): ".collect($p['bobot'])->map(fn ($w, $k) => "{$k} ".round($w, 6))->join(', '));
        $this->table(['Urutan', 'Kamar', 'Skenario', ...$kode, 'V', 'Keterangan C1'], array_map(fn ($b) => [
            $b['peringkat'], $b['kamar'], $b['skenario'] ?? 'data lain',
            ...array_map(fn ($k) => $k === 'C3' ? NilaiKriteria::durasi((int) $b['mentah'][$k]).' ('.(int) $b['mentah'][$k].')' : (string) (int) $b['mentah'][$k], $kode),
            number_format($b['v'], 6, ',', '.'), $b['keterangan'],
        ], $p['baris']));
        $this->line('Perkiraan saja: halaman Prioritas Pembersihan menghitung ulang dengan waktu saat tombol ditekan.');

        if ($this->option('csv')) {
            $this->info('CSV: '.$skenario->simpanCsv($p, $sekarang));
        }

        return self::SUCCESS;
    }
}
