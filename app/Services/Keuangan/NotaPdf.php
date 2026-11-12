<?php

namespace App\Services\Keuangan;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\URL;

/**
 * Nota dalam bentuk PDF: dilampirkan di email, dan diunduh lewat tautan bertanda tangan (signed URL)
 * yang dikirim ke WhatsApp, sehingga tamu tidak perlu masuk akun untuk membukanya.
 */
class NotaPdf
{
    /** Tautan unduh berlaku 90 hari; setelah itu tamu tetap bisa mengunduh dari halaman reservasinya. */
    public const MASA_BERLAKU_HARI = 90;

    public function isi(Invoice $nota): string
    {
        // Hanya huruf yang dipakai yang disematkan, supaya lampiran email tetap kecil
        return Pdf::setOption(['isFontSubsettingEnabled' => true])
            ->loadView('pdf.nota', ['nota' => $this->muat($nota)])->setPaper('a4')->output();
    }

    /** HTML nota sebelum diubah menjadi PDF (pratinjau dan pengujian). */
    public function html(Invoice $nota): string
    {
        return view('pdf.nota', ['nota' => $this->muat($nota)])->render();
    }

    private function muat(Invoice $nota): Invoice
    {
        return $nota->loadMissing(['items', 'customer', 'institution.primaryContact', 'hallBooking.hall', 'serviceOrders',
            'reservation.rooms.room', 'reservation.rooms.roomType', 'reservation.institution.primaryContact',
            'payments' => fn ($q) => $q->where('status', 'success')->orderBy('paid_at')]);
    }

    /** INV/2026/10/0010 menjadi Nota-INV-2026-10-0010.pdf (bukti pembatalan: Pembatalan-INV-2026-10-0010.pdf) */
    public function namaBerkas(Invoice $nota): string
    {
        return ($nota->status === 'cancelled' ? 'Pembatalan-' : 'Nota-').str_replace('/', '-', $nota->invoice_number).'.pdf';
    }

    public function tautan(Invoice $nota): string
    {
        return URL::temporarySignedRoute('nota.unduh', now()->addDays(self::MASA_BERLAKU_HARI), ['nota' => $nota->id]);
    }
}
