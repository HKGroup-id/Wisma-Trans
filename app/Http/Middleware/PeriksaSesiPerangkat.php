<?php

namespace App\Http\Middleware;

use App\Support\SesiPerangkat;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Sesi yang dikeluarkan dari perangkat lain (App\Support\SesiPerangkat) diakhiri pada permintaan berikutnya. */
class PeriksaSesiPerangkat
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if ($user && SesiPerangkat::kedaluwarsa($user)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Anda keluar karena kata sandi akun diubah dari perangkat lain. Silakan masuk lagi.');
        }

        return $next($request);
    }
}
