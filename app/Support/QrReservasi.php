<?php

namespace App\Support;

use App\Models\Reservation;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * QR reservasi (satu QR untuk semua keperluan): isinya hanya URL halaman reservasi bertoken (Reservation::urlStatus,
 * /reservasi/{kode}?t={token}). Tidak ada data yang disimpan; QR dibuat saat ditampilkan (chillerlan/php-qrcode, SVG untuk
 * halaman, PNG lewat GD untuk email). Hanya tampil bila Reservation::tokenBolehTampil().
 *
 * Saat URL dibuka: staf yang boleh check-in diarahkan ke Check-in (terkonfirmasi) atau detail reservasi (menginap);
 * tamu melihat halaman reservasinya (ReservasiTamuController::show). Di Check-in, URL ini juga diterima kolom cari.
 */
class QrReservasi
{
    public const KETERANGAN = 'Tunjukkan QR ini ke resepsionis saat check-in, dan pindai untuk memesan makanan atau laundry selama menginap.';

    public const TEKS_WA = 'Buka tautan ini untuk menampilkan QR reservasi Anda.';

    public static function boleh(Reservation $r): bool
    {
        return filled($r->access_token) && $r->tokenBolehTampil();
    }

    public static function url(Reservation $r): string
    {
        return $r->urlStatus();
    }

    public static function svg(Reservation $r): string
    {
        return (new QRCode(new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'svgAddXmlHeader' => false,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ])))->render(self::url($r));
    }

    /** PNG biner untuk email (disematkan sebagai lampiran inline/CID, bukan data URI yang diblokir Gmail). */
    public static function png(Reservation $r, int $skala = 6): string
    {
        return (new QRCode(new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => false,
            'scale' => $skala,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
        ])))->render(self::url($r));
    }

    /**
     * Kode dan token dari URL QR yang dipindai atau ditempel ("https://…/reservasi/RSV-0287?t=H3ET867W"); null bila teks
     * bukan URL reservasi bertoken.
     *
     * @return array{kode: string, token: string}|null
     */
    public static function dariUrl(string $teks): ?array
    {
        $teks = trim($teks);
        if (! preg_match('#^https?://#i', $teks)) {
            return null;
        }
        $jalur = (string) parse_url($teks, PHP_URL_PATH);
        parse_str((string) parse_url($teks, PHP_URL_QUERY), $q);
        if (! preg_match('#/reservasi/([A-Za-z0-9\-]{3,20})/?$#', $jalur, $m) || ! is_string($q['t'] ?? null)) {
            return null;
        }
        $token = TokenAkses::rapikan($q['t']);

        return $token !== '' ? ['kode' => strtoupper($m[1]), 'token' => $token] : null;
    }

    /** Reservasi dari URL QR bila tokennya cocok (hash_equals); null bila bukan URL QR atau token salah. */
    public static function cocokkan(string $teks): ?Reservation
    {
        $u = self::dariUrl($teks);
        $r = $u ? Reservation::where('reservation_code', $u['kode'])->first() : null;

        return $r && filled($r->access_token) && hash_equals((string) $r->access_token, $u['token']) ? $r : null;
    }
}
