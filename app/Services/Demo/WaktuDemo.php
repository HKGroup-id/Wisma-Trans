<?php

namespace App\Services\Demo;

use Illuminate\Support\Carbon;

/**
 * Bantuan perintah demo: membekukan waktu (supaya log, nota, dan pembayaran tercatat pada tanggal semestinya) dan
 * mematikan pesan keluar (WhatsApp, email, Midtrans) selama data demo disusun.
 */
final class WaktuDemo
{
    /**
     * Jalankan $f dengan waktu dibekukan ke $waktu, lalu kembalikan waktu seperti sebelumnya (waktu nyata, atau waktu
     * beku tes yang sedang berlaku).
     *
     * @template T
     *
     * @param  callable(): T  $f
     * @return T
     */
    public static function pada(Carbon $waktu, callable $f): mixed
    {
        $semula = Carbon::getTestNow();
        Carbon::setTestNow($waktu);
        try {
            return $f();
        } finally {
            Carbon::setTestNow($semula);
        }
    }

    /** Pelanggan data demo tidak boleh menerima pesan terima kasih, tautan layanan, atau tagihan Midtrans. */
    public static function tanpaPesanKeluar(): void
    {
        config([
            'services.fonnte.token' => null,
            'mail.default' => 'array',
            'services.midtrans.server_key' => null,
            'services.midtrans.client_key' => null,
        ]);
    }
}
