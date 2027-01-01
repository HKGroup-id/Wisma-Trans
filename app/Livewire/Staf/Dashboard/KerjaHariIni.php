<?php

namespace App\Livewire\Staf\Dashboard;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Services\Dashboard\DaftarKerja;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Kartu "Daftar kerja hari ini" di Dashboard (App\Services\Dashboard\DaftarKerja). Render ulang saat denyut global
 * melaporkan area "kerja" berubah, yaitu bila salah satu angka atau tingkat butir pengguna ini berubah.
 */
class KerjaHariIni extends Component
{
    use DengarDenyut;

    /** Dashboard Admin ringkas: baris rapat, peringatan sistem di atas daftar, butir beres bisa disembunyikan. */
    public bool $ringkas = false;

    /** Peringatan sistem dari DashboardController::sistem() (id, judul, ket, kode). */
    public array $peringatan = [];

    /**
     * Dashboard per peran: rapat = daftar kerja satu baris per butir (yang mendesak di atas, beres disembunyikan);
     * lainnya = kartu kecil "Lainnya hari ini" berisi butir yang belum beres selain $kecuali.
     */
    public string $gaya = '';

    /** Kunci butir yang sudah tampil di kartu lain Dashboard (tidak diulang di sini). */
    public array $kecuali = [];

    /**
     * Tampilan saja, kartu "Lainnya hari ini" bergaya Dashboard Manager versi 4: 'manager' = ubin tautan dengan kotak ikon
     * (HK); 'manager-titik' = ubin dengan titik warna (F&B); kosong = tampilan lama.
     */
    public string $bentuk = '';

    /** Gaya lainnya: teks bila tidak ada butir; null = kartu tidak tampil. */
    public ?string $kosong = null;

    protected function areaDenyut(): array
    {
        return ['kerja'];
    }

    public function render(DaftarKerja $kerja): View
    {
        $kelompok = $kerja->kelompok(Auth::user());

        return view('livewire.staf.dashboard.kerja-hari-ini', [
            'kelompok' => $kelompok,
            'kemajuan' => DaftarKerja::kemajuan($kelompok),
        ]);
    }
}
