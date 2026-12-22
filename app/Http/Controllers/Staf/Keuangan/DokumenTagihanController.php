<?php

namespace App\Http\Controllers\Staf\Keuangan;

use App\Http\Controllers\Controller;
use App\Models\BillingStatement;
use App\Models\Invoice;
use App\Models\User;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\PengingatPenagihan;
use App\Services\Keuangan\TagihanBulananService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Dokumen penagihan instansi: PDF nota dan tagihan bulanan (Manager, dan tautan bertanda tangan untuk narahubung instansi
 * tanpa akun), serta surat tagihan resmi untuk tagihan di atas ambang (khusus Manager, dicetak dan dikirim manual).
 */
class DokumenTagihanController extends Controller
{
    public function tagihanBulanan(BillingStatement $tagihan, TagihanBulananService $bulanan): Response
    {
        return $this->pdf($bulanan->pdf($tagihan), $bulanan->namaBerkas($tagihan));
    }

    /** Nota yang sama dengan lampiran email (NotaPdf::isi), ditampilkan inline untuk Manager. */
    public function nota(Invoice $nota, NotaPdf $pdf): Response
    {
        return $this->pdf($pdf->isi($nota), $pdf->namaBerkas($nota));
    }

    /** Dari WhatsApp/email narahubung; draft dan tagihan batal tidak bisa dibuka. */
    public function unduhPublik(BillingStatement $tagihan, TagihanBulananService $bulanan): Response
    {
        abort_if(in_array($tagihan->status, ['draft', 'cancelled'], true), 404);

        return $this->pdf($bulanan->pdf($tagihan), $bulanan->namaBerkas($tagihan));
    }

    public function surat(Request $request, string $jenis, int $id): Response
    {
        $t = $jenis === 'nota' ? Invoice::with('institution.primaryContact', 'items')->findOrFail($id)
            : BillingStatement::with('institution.primaryContact')->findOrFail($id);
        abort_unless($t->institution, 404);
        $nomor = PengingatPenagihan::nomor($t);

        $isi = Pdf::setOption(['isFontSubsettingEnabled' => true])->loadView('pdf.surat-tagihan', [
            't' => $t,
            'nomor' => $nomor,
            'sisa' => PengingatPenagihan::sisa($t),
            'rekening' => TagihanBulananService::rekening(),
            'penerima' => TagihanBulananService::penerima($t->institution),
            // Nama di tempat tanda tangan: Manager yang mencetak, atau Manager aktif pertama
            'penandatangan' => $request->user()?->hasRole('manager') ? $request->user()->name
                : User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('code', 'manager'))->orderBy('id')->value('name'),
        ])->setPaper('a4')->output();

        return $this->pdf($isi, 'Surat-tagihan-'.str_replace('/', '-', $nomor).'.pdf');
    }

    private function pdf(string $isi, string $nama): Response
    {
        return response($isi, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$nama.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
