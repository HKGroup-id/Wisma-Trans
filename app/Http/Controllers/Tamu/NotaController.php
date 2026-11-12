<?php

namespace App\Http\Controllers\Tamu;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Keuangan\NotaPdf;
use App\Services\Reservasi\RincianPembatalan;
use Illuminate\Http\Response;

/** Unduh nota PDF lewat tautan bertanda tangan (dari WhatsApp, halaman reservasi, atau panel staf). */
class NotaController extends Controller
{
    public function unduh(Invoice $nota, NotaPdf $pdf): Response
    {
        // Nota batal hanya bisa diunduh sebagai bukti pembatalan reservasi yang uang mukanya pernah dibayar
        abort_if($nota->status === 'cancelled' && ! RincianPembatalan::adaBukti($nota), 404);

        return response($pdf->isi($nota), 200, [
            'Content-Type' => 'application/pdf',
            // inline: langsung terbuka di ponsel; nama berkas dipakai saat disimpan
            'Content-Disposition' => 'inline; filename="'.$pdf->namaBerkas($nota).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
