<?php

namespace App\Support;

/**
 * Satu interval pembaruan otomatis (config app.poll_interval, bawaan "10s"): wire:poll halaman staf pantauan
 * (komponen x-staf.pantau), denyut staf (resources/js/denyut.js, data-denyut-jeda), dan Pesanan saya tamu.
 * Nilai tidak sah (bukan angka diikuti "s" atau "ms") kembali ke 10 detik.
 */
final class IntervalPantau
{
    public const BAWAAN = '10s';

    /** Modifier wire:poll, misalnya "10s". */
    public static function teks(): string
    {
        $nilai = strtolower(trim((string) config('app.poll_interval', self::BAWAAN)));

        return preg_match('/^\d+(ms|s)$/', $nilai) && self::keMs($nilai) >= 1000 ? $nilai : self::BAWAAN;
    }

    /** Interval dalam milidetik untuk JavaScript. */
    public static function ms(): int
    {
        return self::keMs(self::teks());
    }

    private static function keMs(string $nilai): int
    {
        return str_ends_with($nilai, 'ms') ? (int) $nilai : (int) $nilai * 1000;
    }
}
