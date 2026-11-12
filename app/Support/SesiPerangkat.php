<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * "Keluarkan akun ini dari perangkat lain" tanpa tabel sessions (session disimpan di berkas): setiap akun punya nomor
 * versi sesi di cache. Sesi mencatat versi saat masuk; saat kata sandi diganti dengan pilihan itu, versinya dinaikkan dan
 * hanya sesi yang sedang dipakai yang ikut naik. Sesi lain yang versinya tertinggal dikeluarkan oleh middleware
 * PeriksaSesiPerangkat pada permintaan berikutnya.
 */
final class SesiPerangkat
{
    public const SESSION = 'sesi_versi';

    public static function versi(User|int $user): int
    {
        return (int) Cache::get(self::kunci($user), 0);
    }

    /** Dipanggil saat masuk (event Login): sesi ini sah untuk versi sekarang. */
    public static function tandai(User|int $user): void
    {
        session()->put(self::SESSION, self::versi($user));
    }

    /** Keluarkan sesi lain: versi naik, sesi ini ikut versi baru. */
    public static function keluarkanLain(User|int $user): void
    {
        $baru = self::versi($user) + 1;
        Cache::forever(self::kunci($user), $baru);
        session()->put(self::SESSION, $baru);
    }

    public static function kedaluwarsa(User|int $user): bool
    {
        return (int) session(self::SESSION, 0) < self::versi($user);
    }

    private static function kunci(User|int $user): string
    {
        return 'sesi-versi:'.($user instanceof User ? $user->id : $user);
    }
}
