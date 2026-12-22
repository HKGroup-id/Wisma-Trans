<?php

namespace App\Http\Middleware;

use App\Support\SesiPerangkat;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sesi yang tidak sah diakhiri pada permintaan berikutnya, di semua halaman (tamu dan staf):
 * - dikeluarkan dari perangkat lain (App\Support\SesiPerangkat), atau
 * - akun dinonaktifkan admin (users.is_active = false), walaupun sesinya masih ada.
 */
class PeriksaSesiPerangkat
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('home')->with('error', 'Akun Anda dinonaktifkan. Hubungi admin.');
        }

        if ($user && SesiPerangkat::kedaluwarsa($user)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'Anda keluar karena kata sandi akun diubah dari perangkat lain. Silakan masuk lagi.');
        }

        return $next($request);
    }
}
