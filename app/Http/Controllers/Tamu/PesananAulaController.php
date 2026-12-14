<?php

namespace App\Http\Controllers\Tamu;

use App\Http\Controllers\Controller;
use App\Models\HallBooking;
use App\Models\Invoice;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Layanan\AulaService;
use App\Support\WajibMasukBayar;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;
use Throwable;

/**
 * Halaman pemesanan aula untuk penyewa (/aula/pesanan/{kode}, tautan bertanda tangan di setiap WA aula): status, jadwal,
 * harga, jadwal bayar, dan bayar online lewat Midtrans (wajib masuk akun tamu, WajibMasukBayar). Tamu yang masuk
 * dihubungkan ke pemesanan (AulaService::hubungkanAkun). Bayar di resepsionis dicatat staf di Nota.
 */
class PesananAulaController extends Controller
{
    public function __construct(private PembayaranMidtrans $midtrans) {}

    public function show(Request $request, string $kode): View
    {
        $b = $this->pemesanan($kode);
        if ($user = Auth::user()) {
            AulaService::hubungkanAkun($b, $user);
            $b->refresh();
        }
        $b->load('hall', 'customer', 'invoice', 'reservation');
        $j = AulaService::jadwalBayar($b);
        $lunas = $request->boolean('lunas') || $j['tahap'] !== 'dp';
        $nota = AulaService::perluDibayar($b) && $j['nominal'] > 0 ? $this->notaBayar($b, $lunas) : null;

        return view('tamu.aula-pesanan', [
            'title' => 'Sewa aula '.$b->booking_code,
            'b' => $b,
            'j' => $j,
            'nota' => $nota,
            'lunas' => $lunas,
            // Langkah bayar berikutnya (status) dan langkah yang sedang dipilih (uang muka atau lunas)
            'langkah' => AulaService::langkahBayar($b),
            'langkahPilih' => AulaService::langkahBayar($b, $lunas),
            'riwayat' => $b->invoice && ! $b->reservation_id
                ? $b->invoice->payments()->where('status', 'success')->orderBy('paid_at')->orderBy('id')->get() : collect(),
            'bolehBayar' => $nota && WajibMasukBayar::boleh($b->customer) && PembayaranMidtrans::siap(),
            'alasanBayar' => $nota ? WajibMasukBayar::alasan($b->customer) : null,
            'tagihan' => $nota ? $this->midtrans->tagihanAktif($nota) : null,
            'urlBayar' => URL::signedRoute('aula.pesanan.bayar', ['kode' => $b->booking_code, 'lunas' => $lunas ? 1 : 0]),
            'urlCek' => URL::signedRoute('aula.pesanan.cek', ['kode' => $b->booking_code, 'awal' => (int) round($j['dibayar'])]),
            'urlPilih' => fn (bool $l) => URL::signedRoute('aula.pesanan', ['kode' => $b->booking_code, 'lunas' => $l ? 1 : 0]),
        ]);
    }

    public function bayar(Request $request, string $kode): JsonResponse
    {
        $b = $this->pemesanan($kode)->load('customer', 'invoice');
        if ($tolak = WajibMasukBayar::tolakJson($b->customer, $b->urlPesanan())) {
            return $tolak;
        }
        $metode = $request->validate(['metode' => PembayaranMidtrans::aturan()], [
            'metode.required' => 'Pilih metode pembayaran.',
            'metode.in' => PembayaranMidtrans::PESAN_NONAKTIF,
        ])['metode'];
        $j = AulaService::jadwalBayar($b);
        if (! AulaService::perluDibayar($b) || $j['nominal'] <= 0) {
            return response()->json(['pesan' => $b->status === 'cancelled' ? 'Pemesanan aula ini sudah dibatalkan.' : 'Tidak ada tagihan yang perlu dibayar.'], 409);
        }
        if ($j['batas'] && $j['batas']->isPast()) {
            return response()->json(['pesan' => 'Batas bayar sudah lewat. Hubungi resepsionis kami.'], 409);
        }
        if (! PembayaranMidtrans::siap()) {
            return response()->json(['pesan' => 'Pembayaran online belum tersedia. Hubungi resepsionis.'], 503);
        }
        $nota = $this->notaBayar($b, $request->boolean('lunas') || $j['tahap'] !== 'dp');
        try {
            return response()->json(['tagihan' => $this->midtrans->buatTagihan($nota, $metode)]);
        } catch (Throwable $e) {
            Log::error('Tagihan aula Midtrans gagal dibuat', ['aula' => $b->booking_code, 'metode' => $metode, 'pesan' => $e->getMessage()]);

            return response()->json(['pesan' => PembayaranMidtrans::nama($metode).' sedang tidak dapat dipakai. Coba lagi atau pilih metode lain.'], 502);
        }
    }

    /** Dipanggil berkala selama penyewa menyelesaikan pembayaran: dibayar bila paid_amount bertambah dari ?awal. */
    public function cek(Request $request, string $kode): JsonResponse
    {
        $b = $this->pemesanan($kode)->load('invoice');
        if ($b->invoice && $b->status === 'confirmed' && $b->invoice->status !== 'paid') {
            $this->midtrans->sinkronkan($b->invoice);
            $b->invoice->refresh();
        }

        return response()->json([
            'dibayar' => (float) $b->invoice?->paid_amount > (float) $request->query('awal', 0),
            'batal' => in_array($b->status, ['cancelled', 'rejected'], true),
        ]);
    }

    private function pemesanan(string $kode): HallBooking
    {
        return HallBooking::where('booking_code', $kode)->firstOrFail();
    }

    /** Nota aula dengan jumlah tagihan sekarang: uang muka, atau seluruh sisa bila $lunas. */
    private function notaBayar(HallBooking $b, bool $lunas): Invoice
    {
        $j = AulaService::jadwalBayar($b);
        $nota = $b->invoice;
        $nota->jumlahTetap = (int) round($lunas ? $j['sisa'] : $j['nominal']);

        return $nota;
    }
}
