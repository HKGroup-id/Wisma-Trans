<?php

namespace App\Livewire\Staf\Dashboard;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Services\Dashboard\DashboardPeran;
use Illuminate\View\View;
use Livewire\Component;

/** Kartu "Kedatangan hari ini" Dashboard Housekeeping: kamar mana yang harus siap lebih dulu. */
class KedatanganKamar extends Component
{
    use DengarDenyut;

    protected function areaDenyut(): array
    {
        return ['kamar', 'reservasi', 'housekeeping'];
    }

    public function render(DashboardPeran $peran): View
    {
        return view('livewire.staf.dashboard.kedatangan-kamar', ['datang' => $peran->kedatangan()]);
    }
}
