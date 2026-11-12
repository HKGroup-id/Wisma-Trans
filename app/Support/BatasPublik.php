<?php

namespace App\Support;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Batas percobaan formulir publik (pesan kamar, pengajuan instansi, sewa aula, laundry, pesan makanan tamu luar, daftar):
 * per nomor WhatsApp (bawaan 5 per 10 menit) dan per IP (bawaan 20 per jam). Bila terlampaui, galat validasi di $kolom
 * (ditampilkan di dekat tombol kirim, bukan halaman error): "Terlalu banyak percobaan. Coba lagi dalam 5 menit."
 * Dipanggil setelah isian lolos validasi, jadi salah ketik tidak menghabiskan jatah.
 */
final class BatasPublik
{
    public const PER_HP = 5;

    public const DETIK_HP = 600;

    public const PER_IP = 20;

    public const DETIK_IP = 3600;

    public static function pesan(int $detik): string
    {
        return 'Terlalu banyak percobaan. Coba lagi dalam '.max(1, (int) ceil($detik / 60)).' menit.';
    }

    public static function periksa(string $jenis, ?string $hp, string $kolom = 'aksi'): void
    {
        $kunci = ["batas-publik:{$jenis}:ip:".request()->ip() => [self::PER_IP, self::DETIK_IP]];
        $hp = Phone::normalize((string) $hp);
        if ($hp !== '') {
            $kunci["batas-publik:{$jenis}:hp:{$hp}"] = [self::PER_HP, self::DETIK_HP];
        }
        foreach ($kunci as $k => [$maks]) {
            if (RateLimiter::tooManyAttempts($k, $maks)) {
                throw ValidationException::withMessages([$kolom => self::pesan(RateLimiter::availableIn($k))]);
            }
        }
        foreach ($kunci as $k => [, $detik]) {
            RateLimiter::hit($k, $detik);
        }
    }
}
