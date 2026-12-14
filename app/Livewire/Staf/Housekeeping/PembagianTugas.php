<?php

namespace App\Livewire\Staf\Housekeeping;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\User;
use App\Services\SmartCleaning\PembagianOtomatis;
use App\Services\SmartCleaning\PembagianTugasService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Pembagian Tugas (Manager): tugas dibagi otomatis (PembagianOtomatis: jadwal 06.00 dan kamar baru kotor). Manual tetap ada:
 * usulan Greedy dari batch prioritas terbaru hari ini, simpan, bagi ulang,
 * pindahkan tugas yang belum dimulai lewat drag and drop, tugaskan manual kamar "Belum terbagi" ke staf yang hadir (boleh
 * melebihi batas), dan verifikasi tugas yang selesai. Tugas yang sudah dimulai pada hari
 * sebelumnya tetapi belum selesai ditampilkan sebagai "Belum selesai kemarin".
 */
class PembagianTugas extends Component
{
    use DengarDenyut;

    /** Usulan Greedy sedang ditampilkan (belum disimpan). */
    public bool $pratinjau = false;

    /** Peringatan terakhir dari Tugaskan manual (beban melebihi batas), tampil di bagian Belum terbagi. */
    public ?string $peringatanManual = null;

    public function mount(): void
    {
        Gate::authorize('manage-housekeeping');
        PembagianOtomatis::susulkanSetelahRespons();
    }

    public function buatUsulan(): void
    {
        Gate::authorize('manage-housekeeping');
        $this->pratinjau = true;
    }

    public function batalUsulan(): void
    {
        $this->pratinjau = false;
    }

    public function simpan(PembagianTugasService $layanan): void
    {
        Gate::authorize('manage-housekeeping');
        $hasil = $layanan->simpan(Auth::user(), today());
        $this->pratinjau = false;
        $this->dispatch('toast', teks: "{$hasil['dibuat']} tugas dibagikan.".($hasil['belum'] ? ' '.count($hasil['belum']).' kamar belum terbagi.' : ''),
            peringatan: (bool) $hasil['belum']);
    }

    public function bagiUlang(PembagianTugasService $layanan): void
    {
        Gate::authorize('manage-housekeeping');
        $hasil = $layanan->bagiUlang(Auth::user(), today());
        $this->pratinjau = false;
        $this->dispatch('toast', teks: "Tugas yang belum dimulai dibagi ulang: {$hasil['dibagi']} tugas.".($hasil['belum'] ? ' '.count($hasil['belum']).' kamar belum terbagi.' : ''),
            peringatan: (bool) $hasil['belum']);
    }

    public function pindahkan(int $tugasId, int $keUserId, PembagianTugasService $layanan): void
    {
        Gate::authorize('manage-housekeeping');
        $t = HousekeepingTask::with('room')->findOrFail($tugasId);
        $ke = User::findOrFail($keUserId);
        $peringatan = $layanan->pindahkan($t, $ke, Auth::user());
        $this->dispatch('toast', teks: "Kamar {$t->room->room_number} dipindahkan ke {$ke->name}.".($peringatan ? ' '.$peringatan : ''), peringatan: (bool) $peringatan);
    }

    /** Tugaskan manual satu kamar "Belum terbagi" ke staf Housekeeping yang hadir. */
    public function tugaskanManual(int $roomId, int $keUserId, PembagianTugasService $layanan): void
    {
        Gate::authorize('manage-housekeeping');
        $this->resetValidation('manual');
        $this->peringatanManual = null;
        if ($keUserId <= 0) {
            $this->addError('manual', 'Pilih staf yang ditugaskan.');

            return;
        }
        $room = Room::findOrFail($roomId);
        $ke = User::findOrFail($keUserId);
        $this->peringatanManual = $layanan->tugaskanManual($room, $ke, Auth::user(), today());
        $this->dispatch('toast', teks: "Kamar {$room->room_number} ditugaskan ke {$ke->name}.".($this->peringatanManual ? ' '.$this->peringatanManual : ''),
            peringatan: (bool) $this->peringatanManual);
    }

    public function verifikasi(int $id, PembagianTugasService $layanan): void
    {
        Gate::authorize('manage-housekeeping');
        $t = HousekeepingTask::with('room')->findOrFail($id);
        $layanan->verifikasi($t, Auth::user());
        $this->dispatch('toast', teks: "Kamar {$t->room->room_number} terverifikasi.");
    }

    protected function areaDenyut(): array
    {
        return ['housekeeping', 'kamar'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->pratinjau;
    }

    public function render(PembagianTugasService $layanan): View
    {
        $usulan = $layanan->usulan(today());
        $tugas = HousekeepingTask::with(['room.roomType', 'assignees.user', 'item'])
            ->whereDate('task_date', today()->toDateString())->where('status', '!=', 'cancelled')
            ->get();
        // Urutan sama dengan Tugas Saya: peringkat batch prioritas terbaru hari ini
        $tugas = PembagianTugasService::urutkan($tugas, $layanan->peringkatTerbaru(today()));

        return view('livewire.staf.housekeeping.pembagian-tugas', [
            'usulan' => $usulan,
            'sumber' => PembagianOtomatis::sumber($usulan['batch']),
            'staf' => $usulan['staf'],
            'tugasPerStaf' => $tugas->flatMap(fn ($t) => $t->assignees->map(fn ($a) => ['user_id' => $a->user_id, 'tugas' => $t]))
                ->groupBy('user_id')->map(fn ($g) => $g->pluck('tugas')),
            'tidakMuat' => collect($usulan['belum'] ?? [])->pluck('room_id')->all(),
            'bolehManual' => Gate::allows('manage-housekeeping'),
            'menunggu' => collect($usulan['penugasan'] ?? [])->flatten(1)->concat($usulan['belum'] ?? [])->sortBy('peringkat')->values(),
            'belumSelesaiKemarin' => HousekeepingTask::with(['room', 'assignees.user'])->where('status', 'in_progress')
                ->whereDate('task_date', '<', today()->toDateString())->orderBy('task_date')->orderBy('id')->get(),
        ])->layout('components.layouts.staf', ['title' => 'Pembagian Tugas']);
    }
}
