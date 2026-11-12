<?php

namespace App\Support;

/**
 * Teks dari pengguna (nama, keperluan, catatan) yang disisipkan ke pesan WhatsApp: tanda format WhatsApp (* _ ~ `)
 * diganti karakter yang tampak serupa, supaya "*Budi*" atau "jam_10" tidak menebalkan/memiringkan bagian pesan lain.
 */
final class TeksWa
{
    private const GANTI = ['*' => "\u{2217}", '_' => "\u{02CD}", '~' => "\u{223C}", '`' => "\u{02CB}"];

    public static function aman(?string $teks): string
    {
        return strtr((string) $teks, self::GANTI);
    }
}
