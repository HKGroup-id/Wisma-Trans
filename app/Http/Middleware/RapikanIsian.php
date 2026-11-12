<?php

namespace App\Http\Middleware;

use App\Support\Rapikan;
use Closure;
use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * Formulir biasa (bukan JSON, bukan Livewire): setiap teks dirapikan sebelum validasi (App\Support\Rapikan: spasi ganda
 * dihapus, baris kosong berlebih dibuang). Melengkapi TrimStrings bawaan Laravel. Sandi dan token tidak diubah.
 * Permintaan Livewire dilewati karena payload-nya memuat snapshot bertanda tangan; komponen merapikan isiannya sendiri.
 */
class RapikanIsian extends TransformsRequest
{
    private const LEWATI = ['password', 'password_confirmation', 'current_password', '_token', '_sekali', '_mulai'];

    public function handle($request, Closure $next)
    {
        if ($request->isJson() || $request->hasHeader('X-Livewire')) {
            return $next($request);
        }

        return parent::handle($request, $next);
    }

    protected function transform($key, $value)
    {
        if (! is_string($value) || in_array($key, self::LEWATI, true)) {
            return $value;
        }

        return Rapikan::teks($value);
    }
}
