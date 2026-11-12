<?php

namespace App\Livewire\Staf\Dashboard;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Services\Dashboard\DaftarKerja;
use App\Services\Dashboard\DashboardPeran;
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
            default => ['kerja'],
        };
    }

    public function render(DaftarKerja $kerja, DashboardPeran $peran): View
    {
        return view('livewire.staf.dashboard.kartu-ringkas', ['kartu' => match ($this->mode) {
            'fo' => $peran->kartuFrontOffice(Auth::user()),
            'hk' => $peran->kartuHousekeeping(Auth::user()),
            'fnb' => $peran->kartuFnb(),
            default => $kerja->kartu(Auth::user()),
        }]);
    }
}
