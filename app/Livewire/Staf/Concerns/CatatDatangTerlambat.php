<?php

namespace App\Livewire\Staf\Concerns;

use App\Models\Reservation;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Isian "Tamu datang terlambat" (Check-in, Daftar Reservasi): perkiraan tiba (tanggal + jam) dan catatan opsional.
 * Tampilannya ada di partial livewire.staf.partials.form-datang-terlambat; galat tanggal dan jam di kunci 'tiba'.
 */
trait CatatDatangTerlambat
{
    public string $tibaTanggal = '';

    public string $tibaJam = '';

    public string $catatanTerlambat = '';

    /** Isi awal: perkiraan yang sudah dicatat, atau hari ini (paling awal tanggal masuk). */
    protected function isiTerlambat(Reservation $r): void
    {
        $lama = $r->datangTerlambat();
        $masuk = $r->masuk();
        $this->tibaTanggal = $lama ? $lama['tiba']->toDateString() : ($masuk && $masuk->gt(today()) ? $masuk : today())->toDateString();
        $this->tibaJam = $lama ? $lama['tiba']->format('H:i') : '';
        $this->catatanTerlambat = (string) ($lama['catatan'] ?? '');
        $this->resetValidation(['tiba', 'catatanTerlambat']);
    }

    protected function simpanTerlambatUntuk(Reservation $r, ReservasiService $layanan): void
    {
        $this->validate(['catatanTerlambat' => 'nullable|string|max:150'], ['catatanTerlambat.max' => 'Maksimal 150 karakter.']);
        $tiba = preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->tibaTanggal) && preg_match('/^\d{2}:\d{2}$/', $this->tibaJam)
            ? CarbonImmutable::createFromFormat('!Y-m-d H:i', $this->tibaTanggal.' '.$this->tibaJam) : false;
        if (! $tiba || $tiba->format('Y-m-d H:i') !== $this->tibaTanggal.' '.$this->tibaJam) {
            throw ValidationException::withMessages(['tiba' => 'Isi tanggal dan jam perkiraan tiba.']);
        }
        $layanan->catatTerlambat($r, $tiba, $this->catatanTerlambat, Auth::user());
        $this->reset('tibaTanggal', 'tibaJam', 'catatanTerlambat');
    }
}
