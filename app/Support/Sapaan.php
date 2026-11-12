<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Sapaan Dashboard menurut jam WITA (zona waktu aplikasi): 04.00–10.59 pagi, 11.00–14.59 siang, 15.00–17.59 sore,
 * 18.00–03.59 malam. Tanpa titik di akhir.
 */
final class Sapaan
{
    public static function untuk(?CarbonInterface $waktu = null): string
    {
        $jam = (int) ($waktu ?? now())->copy()->setTimezone(config('app.timezone'))->format('G');

        return match (true) {
            $jam >= 4 && $jam < 11 => 'Selamat pagi',
            $jam >= 11 && $jam < 15 => 'Selamat siang',
            $jam >= 15 && $jam < 18 => 'Selamat sore',
            default => 'Selamat malam',
        };
    }
}
