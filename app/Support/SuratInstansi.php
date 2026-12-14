<?php

namespace App\Support;

use App\Models\ReservationRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Surat permohonan/surat tugas pengajuan instansi di disk privat (storage/app/private/surat-instansi/tahun/bulan),
 * tidak pernah lewat disk public. Dibuka staf lewat route staf.instansi.surat (gate view-reservations).
 */
class SuratInstansi
{
    public const ATURAN = ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'];

    public static function simpan(ReservationRequest $pengajuan, UploadedFile $berkas): ReservationRequest
    {
        $ekstensi = Str::lower($berkas->guessExtension() ?: $berkas->getClientOriginalExtension());
        $path = $berkas->storeAs('surat-instansi/'.now()->format('Y/m'), Str::uuid().'.'.$ekstensi, ReservationRequest::DISK_SURAT);
        $lama = $pengajuan->letter_path;
        $pengajuan->update([
            'letter_path' => $path,
            'letter_original_name' => mb_substr($berkas->getClientOriginalName() ?: 'surat.'.$ekstensi, 0, 150),
        ]);
        if ($lama && $lama !== $path) {
            Storage::disk(ReservationRequest::DISK_SURAT)->delete($lama);
        }

        return $pengajuan;
    }
}
