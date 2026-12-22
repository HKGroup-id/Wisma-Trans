<?php

namespace App\Livewire\Staf\Housekeeping;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\HousekeepingTask;
use App\Models\StaffAvailability;
use App\Services\SmartCleaning\BatasBebanStaf;
use App\Services\SmartCleaning\PembagianTugasService;
use App\Support\StatusKehadiran;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Ketersediaan staf Housekeeping sebagai jadwal mingguan (Senin–Minggu, ?minggu=Y-m-d): tabel staf × 7 hari, sel diklik
 * untuk memilih status (StatusKehadiran: hadir, izin, sakit, libur, cuti) dan catatan. Terapkan hanya mengubah state;
 * Simpan menulis semua perubahan minggu itu (staff_availabilities: is_available + note berawalan status). Hari yang sudah
 * lewat hanya dilihat. Batas beban hanya tampilan: selalu otomatis (BatasBebanStaf). Staf tanpa baris dianggap hadir.
 */
class KetersediaanStaf extends Component
{
    use DengarDenyut;

    /** Senin minggu yang ditampilkan (Y-m-d) */
    #[Url(except: '')]
    public string $minggu = '';

    /** id staf => tanggal => [status, catatan] (state yang ditampilkan, termasuk perubahan yang belum disimpan) */
    public array $jadwal = [];

    /** Salinan jadwal dari basis data, pembanding jumlah perubahan */
    public array $awal = [];

    public function mount(): void
    {
        Gate::authorize('manage-housekeeping');
        $this->minggu = $this->senin($this->minggu)->toDateString();
        $this->muat();
    }

    public function updatedMinggu(): void
    {
        $this->minggu = $this->senin($this->minggu)->toDateString();
        $this->resetValidation();
        $this->muat();
    }

    public function gantiMinggu(int $arah): void
    {
        $this->minggu = Carbon::parse($this->minggu)->addWeeks($arah > 0 ? 1 : -1)->toDateString();
        $this->updatedMinggu();
    }

    /** Senin dari minggu yang memuat tanggal itu; bawaan minggu ini (zona waktu aplikasi, WITA). */
    private function senin(string $t): Carbon
    {
        $hari = rescue(fn () => Carbon::createFromFormat('!Y-m-d', $t), today(), false);

        return $hari->copy()->startOfWeek(Carbon::MONDAY);
    }

    /** @return list<string> tanggal Senin–Minggu */
    private function hari(): array
    {
        $senin = Carbon::parse($this->minggu);

        return array_map(fn ($i) => $senin->copy()->addDays($i)->toDateString(), range(0, 6));
    }

    /** Tanggal sebelum hari ini: hanya bisa dilihat, tidak bisa diubah atau disimpan. */
    private function sudahLewat(string $tanggal): bool
    {
        return Carbon::parse($tanggal)->lt(today());
    }

    private function muat(): void
    {
        $hari = $this->hari();
        $ada = StaffAvailability::whereBetween('work_date', [$hari[0], $hari[6]])->get()
            ->groupBy('user_id')->map(fn ($g) => $g->keyBy(fn ($k) => Carbon::parse($k->work_date)->toDateString()));
        $this->jadwal = PembagianTugasService::stafHousekeeping()->mapWithKeys(fn ($u) => [$u->id => collect($hari)->mapWithKeys(function ($t) use ($ada, $u) {
            $k = $ada->get($u->id)?->get($t);

            return [$t => StatusKehadiran::baca($k ? (bool) $k->is_available : null, $k?->note)];
        })->all()])->all();
        $this->awal = $this->jadwal;
    }

    /** Sel yang berubah dari basis data (hanya hari yang belum lewat). @return list<array{0: int, 1: string}> */
    private function perubahan(): array
    {
        $ubah = [];
        foreach ($this->jadwal as $id => $hari) {
            foreach ($hari as $t => $sel) {
                $lama = $this->awal[$id][$t] ?? null;
                if (! $this->sudahLewat($t) && ($lama === null || $lama['status'] !== $sel['status'] || trim($lama['catatan']) !== trim($sel['catatan']))) {
                    $ubah[] = [(int) $id, (string) $t];
                }
            }
        }

        return $ubah;
    }

    /**
     * Terapkan status ke satu sel (atau sampai tanggal $sampai dalam minggu yang sama); belum disimpan ke basis data.
     */
    public function terapkan(int $stafId, string $tanggal, string $status, ?string $catatan = null, ?string $sampai = null): void
    {
        Gate::authorize('manage-housekeeping');
        $this->resetValidation('sel');
        $hari = $this->hari();
        if (! isset($this->jadwal[$stafId]) || ! in_array($tanggal, $hari, true) || ! isset(StatusKehadiran::STATUS[$status])) {
            return;
        }
        if ($this->sudahLewat($tanggal)) {
            $this->dispatch('toast', teks: 'Tanggal sudah lewat, ketersediaan hanya bisa dilihat.', peringatan: true);

            return;
        }
        $catatan = trim((string) $catatan);
        if (mb_strlen((string) StatusKehadiran::susun($status, $catatan)) > StatusKehadiran::MAKS_NOTE) {
            $this->addError('sel', 'Catatan terlalu panjang. Maksimal '.StatusKehadiran::MAKS_NOTE.' karakter termasuk status.');

            return;
        }
        $akhir = $sampai !== null && in_array($sampai, $hari, true) && $sampai > $tanggal ? $sampai : $tanggal;
        foreach ($hari as $t) {
            if ($t >= $tanggal && $t <= $akhir) {
                $this->jadwal[$stafId][$t] = ['status' => $status, 'catatan' => $catatan];
            }
        }
    }

    public function simpan(): void
    {
        Gate::authorize('manage-housekeeping');
        $ubah = $this->perubahan();
        if ($ubah === []) {
            $this->dispatch('toast', teks: 'Tidak ada perubahan untuk disimpan.');

            return;
        }
        $staf = PembagianTugasService::stafHousekeeping()->keyBy('id');

        DB::transaction(function () use ($ubah, $staf) {
            foreach ($ubah as [$id, $t]) {
                if (! $staf->has($id)) {
                    continue;
                }
                $sel = $this->jadwal[$id][$t];
                StaffAvailability::updateOrCreate(['user_id' => $id, 'work_date' => $t], [
                    'is_available' => StatusKehadiran::hadir($sel['status']),
                    'note' => StatusKehadiran::susun($sel['status'], $sel['catatan']),
                ]);
            }
        });

        $hariIni = collect($ubah)->contains(fn ($u) => $u[1] === today()->toDateString());
        $this->muat();
        $this->dispatch('toast', teks: $hariIni ? 'Ketersediaan hari ini berubah. Tekan Bagi ulang di Pembagian Tugas agar tugas menyesuaikan.'
            : count($ubah).' perubahan ketersediaan disimpan.', peringatan: $hariIni);
    }

    protected function areaDenyut(): array
    {
        return ['housekeeping'];
    }

    /** Pembaruan berkala tidak menimpa perubahan yang belum disimpan. */
    protected function sedangSibuk(): bool
    {
        return $this->perubahan() !== [];
    }

    public function render(): View
    {
        $staf = PembagianTugasService::stafHousekeeping();
        $hari = $this->hari();
        $hariIni = today()->toDateString();
        $batas = $staf->mapWithKeys(fn ($u) => [$u->id => BatasBebanStaf::otomatisUntuk($u)]);
        $penuh = (float) $batas->sum('batas');
        // Kapasitas harian = jumlah batas staf yang hadir (state sekarang, termasuk yang belum disimpan)
        $kapasitas = collect($hari)->mapWithKeys(fn ($t) => [$t => (float) $staf->sum(
            fn ($u) => StatusKehadiran::hadir($this->jadwal[$u->id][$t]['status'] ?? 'hadir') ? $batas[$u->id]['batas'] : 0)]);
        $rendah = $kapasitas->filter(fn ($k, $t) => $k < $penuh && ! $this->sudahLewat($t));

        // Staf yang tidak hadir hari ini (tersimpan) padahal masih punya tugas yang belum dimulai
        $tidakHadir = StaffAvailability::whereDate('work_date', $hariIni)->where('is_available', false)->pluck('user_id');
        $tertinggal = HousekeepingTask::whereDate('task_date', $hariIni)->where('status', 'assigned')
            ->join('housekeeping_task_assignees as a', 'a.housekeeping_task_id', '=', 'housekeeping_tasks.id')
            ->whereIn('a.user_id', $tidakHadir)->selectRaw('a.user_id, COUNT(*) n')->groupBy('a.user_id')->pluck('n', 'user_id');

        return view('livewire.staf.housekeeping.ketersediaan-staf', [
            'staf' => $staf,
            'hari' => $hari,
            'hariIni' => $hariIni,
            'lewat' => collect($hari)->mapWithKeys(fn ($t) => [$t => $this->sudahLewat($t)]),
            // Batas otomatis untuk tooltip (angkanya dari settings)
            'otomatis' => collect(BatasBebanStaf::SETTING)->map(fn ($k, $jenis) => PembagianTugasService::angka(BatasBebanStaf::otomatis($jenis))),
            'batasStaf' => $batas,
            'rangkap' => $staf->mapWithKeys(fn ($u) => [$u->id => implode(', ', BatasBebanStaf::peranLain($u)) ?: null]),
            'poin' => collect(config('housekeeping.poin'))->map(fn ($p) => PembagianTugasService::angka($p)),
            'kapasitas' => $kapasitas,
            'penuh' => $penuh,
            'rendah' => $rendah,
            'jumlahUbah' => count($this->perubahan()),
            'peringatan' => $tertinggal->map(fn ($n, $id) => Str::before((string) $staf->firstWhere('id', $id)?->name, ' ')
                ." masih punya {$n} tugas hari ini. Bagi ulang tugas?")->values(),
            // Pembagian tugas hari ini sudah ada: perubahan ketersediaan hari ini baru berlaku bila dibagi ulang
            'sudahDibagi' => in_array($hariIni, $hari, true)
                && HousekeepingTask::whereDate('task_date', $hariIni)->where('status', '!=', 'cancelled')->exists(),
        ])->layout('components.layouts.staf', ['title' => 'Ketersediaan Staf']);
    }
}
