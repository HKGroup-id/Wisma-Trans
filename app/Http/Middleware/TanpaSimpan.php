<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Halaman yang memuat status pesanan atau pembayaran (dan halaman pemesanan): peramban tidak menyimpannya, jadi saat
 * dibuka lagi lewat tombol kembali atau tab lama selalu membaca status terbaru dari server. Halaman pemesanan yang dibuka
 * lagi setelah reservasi dibuat menampilkan banner "sudah dibuat", bukan formulir siap kirim dari cache.
 */
class TanpaSimpan
{
    public function handle(Request $request, Closure $next): Response
    {
        $respons = $next($request);
        $respons->headers->set('Cache-Control', 'no-store, private, max-age=0');
        $respons->headers->set('Pragma', 'no-cache');

        return $respons;
    }
}
