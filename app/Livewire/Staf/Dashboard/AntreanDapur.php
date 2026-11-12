<?php

namespace App\Livewire\Staf\Dashboard;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Services\Dashboard\DashboardPeran;
use App\Services\Layanan\PesananMakananService;
use App\Services\Notifikasi\NotifikasiLayanan;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Kartu "Antrean dapur" Dashboard F&B: pesanan baru dan diproses yang sudah boleh dikerjakan, paling lama menunggu di
 * atas. Proses dan Siap memakai aksi yang sama dengan Papan Pesanan.
 */
class AntreanDapur extends Component
{
    use DengarDenyut;

    public function mulai(int $id, PesananMakananService $layanan): void
    {
        Gate::authorize('manage-fnb');
        $o = PesananMakananService::query()->findOrFail($id);
        $layanan->mulai($o);
        $this->dispatch('toast', teks: "{$o->order_code} mulai dimasak.");
    }

    public function siap(int $id, PesananMakananService $layanan, NotifikasiLayanan $notifikasi): void
    {
        Gate::authorize('manage-fnb');
        $o = PesananMakananService::query()->findOrFail($id);
        $layanan->siap($o);
        $notifikasi->makanan($o->fresh());
        $this->dispatch('toast', teks: "{$o->order_code} siap.");
    }

    protected function areaDenyut(): array
    {
        return ['layanan'];
    }

    public function render(DashboardPeran $peran): View
    {
        return view('livewire.staf.dashboard.antrean-dapur', [...$peran->antrean(), 'bolehKelola' => Gate::allows('manage-fnb')]);
    }
}
