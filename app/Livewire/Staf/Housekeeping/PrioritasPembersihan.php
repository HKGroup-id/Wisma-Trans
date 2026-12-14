<?php

namespace App\Livewire\Staf\Housekeeping;

use App\Enums\RoomStatus;
use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\CleaningPriorityBatch;
use App\Models\HousekeepingTask;
use App\Services\SmartCleaning\AhpService;
use App\Services\SmartCleaning\NilaiKriteria;
use App\Services\SmartCleaning\PembagianOtomatis;
use App\Services\SmartCleaning\PrioritasPembersihanService;
use App\Support\KesehatanSistem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Prioritas Pembersihan: peringkat kamar kotor AHP-SAW dihitung otomatis (jadwal 06.00 dan kamar baru kotor, PembagianOtomatis);
 * Manager bisa menghitung ulang manual. Manager dan Housekeeping melihat hasil dan perhitungannya (Housekeeping baca saja).
 * Nilai dan keterangan C1/C2 pada tabel diambil dari batch tersimpan; keadaan sekarang hanya dipakai untuk alasan rinci (bila
 * menitnya masih sama) dan penanda "Keadaan berubah sejak dihitung".
 */
class PrioritasPembersihan extends Component
{
    use DengarDenyut;

    public bool $lihatPerhitungan = false;

    public function mount(): void
    {
        Gate::authorize('view-cleaning-priority');
        PembagianOtomatis::susulkanSetelahRespons();
    }

    public function hitung(PrioritasPembersihanService $layanan): void
    {
        Gate::authorize('manage-cleaning-priority');
        $batch = $layanan->hitungBatch(Auth::user());
        $this->dispatch('toast', teks: 'Prioritas dihitung: '.$batch->note.'.');
    }

    protected function areaDenyut(): array
    {
        return ['housekeeping', 'kamar'];
    }

    public function render(PrioritasPembersihanService $layanan, NilaiKriteria $nilai, AhpService $ahp): View
    {
        $batch = CleaningPriorityBatch::terbaru(today());
        $items = $batch
            ? $batch->items()->with(['room.roomType', 'scores'])->get()
            : collect();

        $kriteria = $layanan->kriteria();
        $keterangan = $batch ? $this->keterangan($batch, $items, $kriteria, $nilai) : [];
        $bobot = $this->bobot($ahp, $kriteria);

        $tugas = HousekeepingTask::with('assignees.user')->whereDate('task_date', today()->toDateString())
            ->whereIn('room_id', $items->pluck('room_id'))->where('status', '!=', 'cancelled')
            ->orderByDesc('id')->get()->unique('room_id')->keyBy('room_id');

        return view('livewire.staf.housekeeping.prioritas-pembersihan', [
            'batch' => $batch?->loadMissing('generatedBy'),
            'sumber' => PembagianOtomatis::sumber($batch),
            'ringkasan' => PembagianOtomatis::ringkasan($batch),
            'otomatis' => PembagianOtomatis::aktif(),
            'items' => $items,
            'kriteria' => $kriteria,
            'keterangan' => $keterangan,
            'bobot' => $bobot,
            'penjadwalMati' => Gate::allows('manage-cleaning-priority') && KesehatanSistem::penjadwalMati(),
            'tugas' => $tugas,
            'kotorBaru' => $layanan->kotorBaru($batch),
            'bolehKelola' => Gate::allows('manage-cleaning-priority'),
        ])->layout('components.layouts.staf', ['title' => 'Prioritas Pembersihan']);
    }

    /**
     * Keterangan C1/C2 tiap baris dari nilai tersimpan dan generated_at batch. Keadaan sekarang dihitung ulang pada waktu batch
     * (data tamu dan status kamar terbaru, jam acuan generated_at), sehingga menit hanya berbeda bila keadaannya berubah,
     * bukan karena waktu berjalan.
     *
     * @return array<int, array{c1: string, c2: string, rinci: ?string, berubah: ?string}> kunci id item
     */
    private function keterangan(CleaningPriorityBatch $batch, Collection $items, Collection $kriteria, NilaiKriteria $nilai): array
    {
        $id = $kriteria->pluck('id', 'code');
        $kotor = $items->pluck('room')->filter(fn ($r) => in_array($r->status, [RoomStatus::VacantDirty, RoomStatus::OccupiedDirty], true))->unique('id')->values();
        $kini = $kotor->isNotEmpty() ? $nilai->hitung($batch->generated_at->copy(), $kotor) : [];

        $hasil = [];
        foreach ($items as $item) {
            $skor = $item->scores->keyBy('criteria_id');
            $menit = (int) round((float) ($skor[$id['C1'] ?? 0]?->raw_value ?? NilaiKriteria::C1_MAKS));
            $c2 = (int) round((float) ($skor[$id['C2'] ?? 0]?->raw_value ?? 0));
            $statusSimpan = array_search($c2, NilaiKriteria::C2, true);

            $c1 = match (true) {
                $menit >= NilaiKriteria::C1_MAKS && $c2 === NilaiKriteria::C2['occupied_dirty'] => 'Tamu masih menginap',
                $menit >= NilaiKriteria::C1_MAKS => 'Tidak dibutuhkan tamu dalam 24 jam',
                default => 'Dibutuhkan untuk check-in pukul '.$batch->generated_at->copy()->addMinutes($menit)->format('H.i'),
            };

            $baris = $kini[$item->room_id] ?? null;
            $menitKini = $baris ? (int) round($baris['nilai']['C1']) : null;
            $statusBeda = $item->room->status->value !== $statusSimpan;
            $menitBeda = $menitKini !== null && $menitKini !== $menit;
            $berubah = null;
            if ($statusBeda || $menitBeda) {
                $berubah = $item->room->status->label().($menitBeda && ! $statusBeda ? ' · '.$baris['keterangan']['C1'] : '');
            }

            $hasil[$item->id] = [
                'c1' => $c1,
                'c2' => match ($c2) {
                    NilaiKriteria::C2['vacant_dirty'] => 'Kosong, kotor',
                    NilaiKriteria::C2['occupied_dirty'] => 'Terisi, kotor',
                    default => (string) $c2,
                },
                // Alasan rinci (kode reservasi, tipe kurang kamar) hanya bila keadaannya masih sama dengan saat dihitung
                // Termasuk kamar 1440 yang tidak dibutuhkan karena kekurangan tipenya sudah ditutup kamar lain (C1 sebanyak kekurangan)
                'rinci' => $baris && ! $statusBeda && ! $menitBeda
                    && ($menit < NilaiKriteria::C1_MAKS || str_starts_with($baris['keterangan']['C1'], 'Tidak dibutuhkan hari ini (kekurangan'))
                    ? $baris['keterangan']['C1'] : null,
                'berubah' => $berubah,
            ];
        }

        return $hasil;
    }

    /** @return array<string, float> kode kriteria => bobot sesi AHP aktif */
    private function bobot(AhpService $ahp, Collection $kriteria): array
    {
        $sesi = $ahp->sesiAktif();
        $bobot = $sesi ? $ahp->bobot((int) $sesi->id) : [];

        return $kriteria->mapWithKeys(fn ($k) => [$k->code => (float) ($bobot[$k->id] ?? 0)])->all();
    }
}
