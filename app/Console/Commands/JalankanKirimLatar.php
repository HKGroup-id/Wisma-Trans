<?php

namespace App\Console\Commands;

use App\Support\KirimLatar;
use App\Support\KirimNanti;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Dijalankan oleh App\Support\KirimLatar di latar: kirim WhatsApp/email/PDF yang ditunda dari satu request web. */
class JalankanKirimLatar extends Command
{
    protected $signature = 'kirim:latar {berkas : nama berkas di storage/framework/kirim-latar}';

    protected $description = 'Kirim notifikasi yang ditunda dari request web (dipanggil otomatis, bukan untuk dijalankan manual)';

    protected $hidden = true;

    public function handle(): int
    {
        foreach (KirimLatar::ambil((string) $this->argument('berkas')) as $kirim) {
            try {
                KirimNanti::sekarang($kirim);
            } catch (Throwable $e) {
                Log::warning('Kirim latar gagal', ['pesan' => $e->getMessage()]);
            }
        }
        // Sisa berkas lama (proses latar pernah mati sebelum sempat membaca): dibuang setelah sehari
        foreach (glob(KirimLatar::jalur('*.bin')) ?: [] as $lama) {
            if (filemtime($lama) < time() - 86400) {
                @unlink($lama);
            }
        }

        return self::SUCCESS;
    }
}
