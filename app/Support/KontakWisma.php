<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Alamat, telepon resepsionis, dan tautan peta wisma dari Pengaturan (database/sql/2026-11-01-kontak-wisma.sql),
 * dengan config/wisma.php sebagai bawaan bila barisnya belum ada. Tautan peta yang dikosongkan berarti tidak ada
 * tombol Petunjuk arah.
 */
final class KontakWisma
{
    public static function alamat(): string
    {
        return trim((string) (Setting::get('hotel_address') ?: implode(', ', (array) config('wisma.alamat'))));
    }

    public static function telepon(): string
    {
        return trim((string) (Setting::get('hotel_phone') ?: config('wisma.telepon')));
    }

    /** Nomor WhatsApp untuk wa.me (62…), dari telepon resepsionis di Pengaturan. */
    public static function whatsapp(): string
    {
        $angka = (string) preg_replace('/\D/', '', self::telepon());

        return str_starts_with($angka, '0') ? '62'.substr($angka, 1) : $angka;
    }

    /** Tautan chat WhatsApp resepsionis dengan pesan awal. */
    public static function urlWhatsApp(string $pesan): string
    {
        return 'https://wa.me/'.self::whatsapp().'?text='.rawurlencode($pesan);
    }

    public static function peta(): ?string
    {
        $url = Setting::get('maps_url');
        $url = $url === null ? config('wisma.maps') : trim((string) $url);

        return filled($url) ? $url : null;
    }
}
