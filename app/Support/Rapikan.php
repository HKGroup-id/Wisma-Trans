<?php

namespace App\Support;

/**
 * Rapikan teks bebas dari pengguna sebelum divalidasi: spasi/tab berderet menjadi satu spasi, spasi di awal dan akhir
 * tiap baris dibuang, lebih dari satu baris kosong menjadi satu, lalu di-trim. Baris baru tetap (catatan, permintaan).
 * Nama memakai PersonName, nomor HP memakai Phone, email huruf kecil.
 */
final class Rapikan
{
    public static function teks(?string $teks): string
    {
        $teks = str_replace(["\r\n", "\r"], "\n", (string) $teks);
        $teks = preg_replace('/[^\S\n]+/u', ' ', $teks);
        $teks = preg_replace('/ *\n */u', "\n", $teks);
        $teks = preg_replace('/\n{3,}/u', "\n\n", $teks);

        return trim($teks);
    }
}
