<?php

namespace App\Livewire\Staf\Dashboard;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Services\Dashboard\DashboardPeran;
use Illuminate\View\View;
use Livewire\Component;

/** Kartu "Tamu hari ini" Dashboard Front Office: tab Datang, Pulang, Menginap, dan tamu yang terlambat check-out. */
class TamuHariIni extends Component
{
    use DengarDenyut;

    protected function areaDenyut(): array
    {
        return ['reservasi', 'kamar', 'pembayaran', 'kerja'];
    }

    public function render(DashboardPeran $peran): View
    {
        return view('livewire.staf.dashboard.tamu-hari-ini', $peran->tamuHariIni());
    }
}
