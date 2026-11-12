<?php

namespace App\Http\Controllers\Tamu;

use App\Http\Controllers\Controller;
use App\Services\Realtime\StatusTamu;
use App\Support\PesananAkun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Semua pesanan milik akun yang sedang masuk: kamar, makanan, laundry, dan aula, termasuk yang belum dibayar
 * dan yang dibatalkan. Penyaring bekerja di peramban, jadi alamat halaman tetap /pesanan-saya.
 */
class PesananSayaController extends Controller
{
    public function __invoke(Request $request): View
    {
        $semua = PesananAkun::untuk($request->user());

        return view('tamu.pesanan-saya', [
            'title' => 'Pesanan saya',
            'pesanan' => $semua,
            'jumlah' => $semua->countBy('keadaan')->put('semua', $semua->count()),
            'menginap' => PesananAkun::sedangMenginap($request->user()),
            'pantau' => StatusTamu::akun($request->user()),
        ]);
    }

    /** Versi ringan Pesanan saya untuk pemantau status. */
    public function versi(Request $request): JsonResponse
    {
        return response()->json(StatusTamu::akun($request->user()))->header('Cache-Control', 'no-store');
    }
}
