<?php

namespace App\Livewire\Staf\Dashboard;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\HousekeepingTask;
use App\Services\Dashboard\DashboardPeran;
use App\Services\SmartCleaning\TugasHousekeepingService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Kartu "Tugas saya hari ini" Dashboard Housekeeping: kamar yang ditugaskan ke pengguna ini, urutan dan aturan sama
 * dengan halaman Tugas Saya. Mulai dan Selesai memakai TugasHousekeepingService (alur yang sama); catatan selesai
 * diisi lewat halaman Tugas Saya bila perlu.
 */
class TugasKamarSaya extends Component
{
    use DengarDenyut;

    private function milikSaya(int $id): HousekeepingTask
    {
        return HousekeepingTask::with('room')->whereKey($id)
            ->whereHas('assignees', fn ($q) => $q->where('user_id', Auth::id()))->first() ?? abort(404);
    }

    public function mulai(int $id, TugasHousekeepingService $layanan): void
    {
        Gate::authorize('do-housekeeping-task');
        $t = $this->milikSaya($id);
        $layanan->mulai($t, Auth::user());
        $this->dispatch('toast', teks: "Kamar {$t->room->room_number} mulai dibersihkan.");
    }

    public function selesai(int $id, TugasHousekeepingService $layanan): void
    {
        Gate::authorize('do-housekeeping-task');
        $t = $this->milikSaya($id);
        $peringatan = $layanan->selesai($t, Auth::user(), '');
        $peringatan
            ? $this->dispatch('toast', teks: $peringatan, peringatan: true)
            : $this->dispatch('toast', teks: "Kamar {$t->room->fresh()->room_number} selesai dibersihkan ({$t->room->fresh()->status->label()}).");
    }

    protected function areaDenyut(): array
    {
        return ['housekeeping', 'kamar'];
    }

    public function render(DashboardPeran $peran): View
    {
        $tugas = Gate::allows('do-housekeeping-task') ? $peran->tugasHariIni(Auth::user()) : collect();
        $hariIni = $tugas->filter(fn ($t) => $t->task_date->isToday());

        return view('livewire.staf.dashboard.tugas-kamar-saya', [
            'tugas' => $tugas,
            'alasan' => DashboardPeran::alasanPrioritas($tugas->reject(fn ($t) => in_array($t->status, ['completed', 'verified'], true))->pluck('room')),
            'selesai' => $hariIni->whereIn('status', ['completed', 'verified'])->count(),
            'total' => $hariIni->count(),
            'dibagi' => DashboardPeran::sudahDibagi(),
        ]);
    }
}
