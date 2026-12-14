<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Daftar "Pesanan terakhir" di peramban (cookie wt_pesanan) sudah dihapus: di perangkat bersama orang lain bisa membuka,
 * bahkan membatalkan, pesanan tamu sebelumnya tanpa nomor WhatsApp. Cookie lama yang masih terbawa dihapus di respons.
 *
 * Sementara: middleware ini boleh dihapus (beserta pendaftarannya di bootstrap/app.php) setelah beberapa bulan, saat
 * cookie lama (masa berlaku 180 hari, dibuat sampai Desember 2026) sudah tidak beredar.
 */
class HapusCookiePesananLama
{
    public const COOKIE = 'wt_pesanan';

    public function handle(Request $request, Closure $next): Response
    {
        $respons = $next($request);
        if ($request->cookies->has(self::COOKIE)) {
            $respons->headers->setCookie(Cookie::forget(self::COOKIE));
        }

        return $respons;
    }
}
