<?php

namespace App\Http\Controllers\Staf;

use App\Http\Controllers\Controller;
use App\Models\ReservationRequest;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Surat permohonan/surat tugas pengajuan instansi dari disk privat, hanya untuk staf yang boleh melihat reservasi
 * (gate view-reservations di route). PDF dan gambar dibuka langsung di peramban (inline).
 */
class SuratInstansiController extends Controller
{
    public function __invoke(ReservationRequest $pengajuan): StreamedResponse
    {
        $disk = Storage::disk(ReservationRequest::DISK_SURAT);
        abort_unless($pengajuan->letter_path && $disk->exists($pengajuan->letter_path), 404);

        return $disk->response($pengajuan->letter_path, $pengajuan->letter_original_name ?: basename($pengajuan->letter_path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], 'inline');
    }
}
