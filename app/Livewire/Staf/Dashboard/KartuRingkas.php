<?php

namespace App\Livewire\Staf\Dashboard;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Services\Dashboard\DaftarKerja;
use App\Services\Dashboard\DashboardPeran;
use App\Services\Dashboard\RingkasanDashboard;
use App\Services\Laporan\Periode;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

/** Baris kartu angka di kepala Dashboard sesuai izin (DaftarKerja::kartu), ikut denyut area "kerja". */
class KartuRingkas extends Component
{
    use DengarDenyut;

    /** Dashboard Admin ringkas: label huruf biasa, kartu Kesehatan sistem, dan rincian staf per peran. */
    public bool $ringkas = false;

    /** Lencana layanan dari DashboardController::sistem() (nama, status hijau/merah/abu, keterangan, id peringatan). */
    public array $sistem = [];

    /** Staf aktif per peran: list<array{kode, nama, jumlah}> (tautan ke Pengguna tersaring). */
    public array $perPeran = [];

    /** Dashboard per peran (DashboardPeran): fo | hk | fnb; kosong = kartu umum DaftarKerja::kartu. */
    public string $mode = '';

    protected function areaDenyut(): array
    {
        return match ($this->mode) {
            'fo' => ['kerja', 'kamar', 'reservasi'],
            'hk' => ['kerja', 'kamar', 'housekeeping'],
            'fnb' => ['kerja', 'layanan'],
            // Kartu "Kamar hari ini" Dashboard Manager ikut berubah saat status kamar atau reservasi berubah
            default => $this->ringkas ? ['kerja'] : ['kerja', 'kamar', 'reservasi'],
        };
    }

    public function render(DaftarKerja $kerja, DashboardPeran $peran, RingkasanDashboard $ringkasan): View
    {
        $user = Auth::user();
        $kartu = match ($this->mode) {
            'fo' => $peran->kartuFrontOffice($user),
            'hk' => $peran->kartuHousekeeping($user),
            'fnb' => $peran->kartuFnb(),
            default => $kerja->kartu($user),
        };
        $umum = ! $this->ringkas && $this->mode === '';

        return view('livewire.staf.dashboard.kartu-ringkas', [
            'kartu' => $kartu,
            // Kartu "Kamar hari ini" (Dashboard Manager): batang, legenda, proyeksi, dan ubin Tamu menginap
            // Front Office memakai kartu yang sama (tanpa ubin Tamu menginap: $tamuUrl tetap hanya untuk kartu umum)
            'kamar' => ($umum || (! $this->ringkas && $this->mode === 'fo')) && collect($kartu)->contains('kunci', 'terisi') ? $ringkasan->kamarHariIni() : null,
            'tamuUrl' => $umum && $user?->can('view-reports') ? route('staf.laporan.hunian', Periode::buat('hari-ini')->query()) : null,
        ]);
    }
}
