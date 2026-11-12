<?php

namespace App\Http\Controllers\Staf\Layanan;

use App\Http\Controllers\Controller;
use App\Services\Layanan\PesananMakananService;
use Illuminate\View\View;

/**
 * Cetak struk (lebar 58 mm, untuk tamu) dan tiket dapur (tanpa harga, catatan per menu tebal) satu pesanan makanan.
 * Dibuka dari Kasir setelah pesanan tersimpan dan dari detail pesanan (Papan, Riwayat); dialog cetak langsung terbuka.
 * Hanya staf dengan gate view-fnb (middleware route).
 */
class CetakPesananController extends Controller
{
    public function __invoke(int $pesanan, string $jenis): View
    {
        $o = PesananMakananService::query()->with(['items.service', 'customer', 'reservationRoom.room', 'invoice.payments.receivedBy'])->findOrFail($pesanan);

        return view('staf.layanan.cetak-pesanan', [
            'o' => $o,
            'jenis' => $jenis,
            'bayar' => $o->invoice?->payments->where('transaction_type', 'payment')->where('status', 'success')->sortBy('paid_at')->values() ?? collect(),
        ]);
    }
}
