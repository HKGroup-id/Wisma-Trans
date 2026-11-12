<?php

namespace App\Livewire\Staf\Dashboard;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\Service;
use App\Services\Dashboard\DashboardPeran;
use App\Services\Layanan\PesananMakananService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Kolom kanan Dashboard F&B: "Terjadwal hari ini" (pesanan terjadwal dan konsumsi acara aula) dan "Menu habis" dengan
 * sakelar tersedia lagi (aksi yang sama dengan Ketersediaan Menu).
 */
class SampingFnb extends Component
{
    use DengarDenyut;

    public function tersediaLagi(int $id, PesananMakananService $layanan): void
    {
        Gate::authorize('manage-fnb');
        $menu = Service::findOrFail($id);
        $layanan->aturKetersediaan($menu, false);
        $this->dispatch('toast', teks: "{$menu->name} tersedia lagi.");
    }

    protected function areaDenyut(): array
    {
        return ['layanan', 'aula'];
    }

    public function render(DashboardPeran $peran): View
    {
        return view('livewire.staf.dashboard.samping-fnb', [
            'terjadwal' => $peran->terjadwal(Auth::user()),
            'menuHabis' => DashboardPeran::menuHabis(),
            'bolehKelola' => Gate::allows('manage-fnb'),
        ]);
    }
}
