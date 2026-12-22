<?php

namespace App\Services\SmartCleaning;

use App\Enums\RoomStatus;
use App\Models\CleaningPriorityBatch;
use App\Models\CleaningPriorityItem;
use App\Models\HousekeepingTask;
use App\Models\HousekeepingTaskAssignee;
use App\Models\Room;
use App\Models\StaffAvailability;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Modul 6 Workload Balancing: kamar dari batch prioritas terbaru dibagi ke staf Housekeeping yang hadir
 * dengan Greedy (GreedyService), lalu disimpan sebagai housekeeping_tasks. Manager bisa membagi ulang
 * tugas yang belum dimulai, memindahkan tugas, dan memverifikasi tugas yang selesai.
 */
class PembagianTugasService
{
    public function __construct(private GreedyService $greedy) {}

    /** Poin beban kamar menurut status kotornya (config/housekeeping.php). */
    public static function poin(RoomStatus $status): float
    {
        return (float) (config('housekeeping.poin')[$status->value] ?? 1.0);
    }

    /** 4.0 → "4", 4.5 → "4,5". */
    public static function angka(float|string|null $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    }

    /** Akun aktif berperan Housekeeping, dalam urutan urutkanStaf(). */
    public static function stafHousekeeping(): Collection
    {
        return self::urutkanStaf(User::with('roles:id,code')->where('is_active', true)->whereHas('roles', fn ($q) => $q->where('code', 'housekeeping'))->get());
    }

    /**
     * Satu-satunya urutan staf Housekeeping: HK murni dulu, lalu multi-role (BatasBebanStaf::peranLain), di dalam tiap
     * kelompok urut nama. Dipakai halaman Ketersediaan Staf, Pembagian Tugas, dan pemecah seri Greedy (kunci "urutan"),
     * sehingga tampilan dan perhitungan tidak bisa berbeda. Staf tidak hadir tetap di posisinya.
     *
     * @param  Collection<int, User>  $staf
     * @return Collection<int, User>
     */
    public static function urutkanStaf(Collection $staf): Collection
    {
        return $staf->sortBy(fn (User $u) => [BatasBebanStaf::peranLain($u) === [] ? 0 : 1, mb_strtolower($u->name), $u->id])->values();
    }

    /**
     * Staf Housekeeping pada tanggal itu: kehadiran, batas, beban, dan jumlah tugas yang sudah ada.
     * Beban = jumlah workload_share tugas tanggal itu yang tidak dibatalkan, termasuk yang sudah selesai,
     * supaya pembagian adil sepanjang hari.
     *
     * @param  list<int>  $lepas  id tugas yang sedang dilepas (bagi ulang); tidak ikut dihitung sebagai beban
     * @return Collection<int, array{id: int, nama: string, hadir: bool, batas: float, jenisBatas: string, sumberBatas: string, sumberSingkat: string, beban: float, jumlah: int, rangkap: ?string, catatan: ?string, ketersediaan: ?StaffAvailability}>
     */
    public function staf(Carbon $tanggal, array $lepas = []): Collection
    {
        $hari = $tanggal->toDateString();
        $ketersediaan = StaffAvailability::whereDate('work_date', $hari)->get()->keyBy('user_id');
        $beban = HousekeepingTaskAssignee::query()
            ->join('housekeeping_tasks as t', 't.id', '=', 'housekeeping_task_assignees.housekeeping_task_id')
            ->whereDate('t.task_date', $hari)->where('t.status', '!=', 'cancelled')->whereNotIn('t.id', $lepas)
            ->groupBy('housekeeping_task_assignees.user_id')
            ->selectRaw('housekeeping_task_assignees.user_id, SUM(workload_share) beban, COUNT(*) jumlah')
            ->get()->keyBy('user_id');

        $staf = self::stafHousekeeping();
        // Batas efektif: isian manager, multi-role, atau HK murni (BatasBebanStaf)
        $batas = BatasBebanStaf::untukBanyak($staf, $ketersediaan);

        return $staf->map(function (User $u, int $urutan) use ($ketersediaan, $beban, $batas) {
            $k = $ketersediaan[$u->id] ?? null;

            return [
                'id' => $u->id,
                'nama' => $u->name,
                // Posisi dalam urutkanStaf(); pemecah seri Greedy
                'urutan' => $urutan,
                'hadir' => $k ? (bool) $k->is_available : true,
                'batas' => $batas[$u->id]['batas'],
                'jenisBatas' => $batas[$u->id]['jenis'],
                'sumberBatas' => $batas[$u->id]['sumber'],
                'sumberSingkat' => $batas[$u->id]['singkat'],
                'beban' => (float) ($beban[$u->id]->beban ?? 0),
                'jumlah' => (int) ($beban[$u->id]->jumlah ?? 0),
                // Tugas rangkap = peran operasional lain dari user_roles, misalnya "F&B"
                'rangkap' => implode(', ', BatasBebanStaf::peranLain($u)) ?: null,
                'catatan' => $k?->note,
                'ketersediaan' => $k,
            ];
        })->values();
    }

    /**
     * Peringkat setiap kamar di batch prioritas TERBARU hari itu (cleaning_priority_batches + items). Dipakai urutan Tugas
     * Saya dan Pembagian Tugas, supaya tugas dari batch pagi, batch siang, dan Papan Status diurutkan dengan peringkat yang
     * sama (bukan peringkat dari batch saat tugas dibuat).
     *
     * @return array<int, int> id kamar => peringkat
     */
    public function peringkatTerbaru(Carbon $tanggal): array
    {
        $batch = CleaningPriorityBatch::terbaru($tanggal);

        return $batch ? CleaningPriorityItem::where('cleaning_priority_batch_id', $batch->id)->pluck('priority_rank', 'room_id')
            ->map(fn ($r) => (int) $r)->all() : [];
    }

    /**
     * Urutan tugas yang sama untuk staf (Tugas Saya) dan Manager (Pembagian Tugas): 1) sedang dikerjakan, 2) terbuka menurut
     * peringkat terbaru kamarnya, 3) terbuka tanpa peringkat di batch terbaru (urut waktu dibuat), 4) selesai.
     *
     * @param  Collection<int, HousekeepingTask>  $tugas
     * @param  array<int, int>  $peringkat  peringkatTerbaru()
     * @return Collection<int, HousekeepingTask>
     */
    public static function urutkan(Collection $tugas, array $peringkat): Collection
    {
        return $tugas->sortBy(function (HousekeepingTask $t) use ($peringkat) {
            $rank = $peringkat[$t->room_id] ?? null;
            $kelompok = match (true) {
                $t->status === 'in_progress' => 0,
                in_array($t->status, ['completed', 'verified'], true) => 3,
                $rank !== null => 1,
                default => 2,
            };

            return [$kelompok, $kelompok === 1 ? $rank : 0, $t->created_at?->getTimestamp() ?? 0, $t->id];
        })->values();
    }

    /**
     * Pratinjau pembagian (belum disimpan): kamar dari batch terbaru yang masih kotor dan belum punya tugas terbuka.
     *
     * @return array{batch: ?CleaningPriorityBatch, penugasan: array<int, list<array>>, beban: array<int, float>, belum: list<array>, staf: Collection}
     */
    public function usulan(Carbon $tanggal): array
    {
        return $this->susun($tanggal);
    }

    /**
     * @param  list<int>  $lepas  tugas assigned yang dilepas untuk dibagi ulang
     */
    private function susun(Carbon $tanggal, array $lepas = []): array
    {
        $batch = CleaningPriorityBatch::terbaru($tanggal);
        $staf = $this->staf($tanggal, $lepas);
        if (! $batch) {
            return ['batch' => null, 'penugasan' => [], 'beban' => [], 'belum' => [], 'staf' => $staf];
        }

        $hari = $tanggal->toDateString();
        $terbuka = HousekeepingTask::whereDate('task_date', $hari)->whereIn('status', HousekeepingTask::TERBUKA)
            ->whereNotIn('id', $lepas)->pluck('room_id')->all();
        $items = CleaningPriorityItem::with('room.roomType')->where('cleaning_priority_batch_id', $batch->id)->orderBy('priority_rank')->get()
            ->filter(fn ($i) => $i->room?->is_active && $i->room->status->isDirty() && ! in_array($i->room_id, $terbuka, true));

        $tugas = $items->map(fn ($i) => $this->tugas($i->room, $i))->values();

        // Tugas yang dilepas untuk kamar yang tidak ada di batch terbaru tetap ikut, di urutan paling belakang
        if ($lepas) {
            $sudah = $items->pluck('room_id')->all();
            HousekeepingTask::with('room.roomType', 'item')->whereIn('id', $lepas)->orderBy('id')->get()
                ->filter(fn ($t) => $t->room?->status->isDirty() && ! in_array($t->room_id, $sudah, true))
                ->each(fn ($t) => $tugas->push($this->tugas($t->room, $t->item)));
        }

        // Aturan B (rasio beban) menunggu konfirmasi dosen; saklarnya di config/housekeeping.php
        $hasil = $this->greedy->bagi($tugas->all(), $staf->all(), (bool) config('housekeeping.greedy_rasio'));

        return $hasil + ['batch' => $batch, 'staf' => $staf];
    }

    private function tugas(Room $room, ?CleaningPriorityItem $item): array
    {
        return [
            'kunci' => $room->id,
            'room_id' => $room->id,
            'nomor' => $room->room_number,
            'tipe' => $room->roomType?->name,
            'status' => $room->status->label(),
            'poin' => self::poin($room->status),
            'peringkat' => $item?->priority_rank,
            'item_id' => $item?->id,
        ];
    }

    /**
     * Simpan pembagian: usulan dihitung ulang di dalam transaksi (kamar dikunci), jadi kamar yang sejak pratinjau
     * sudah tidak kotor atau sudah dapat tugas dilewati.
     *
     * @param  string|null  $catatan  catatan tugas baru; pembagian otomatis menandainya "Dibuat otomatis: ..."
     * @return array{dibuat: int, belum: list<array>}
     */
    public function simpan(User $oleh, Carbon $tanggal, ?string $catatan = null): array
    {
        return DB::transaction(function () use ($oleh, $tanggal, $catatan) {
            $this->kunciKamar();
            $u = $this->susun($tanggal);
            if (! $u['batch']) {
                throw ValidationException::withMessages(['pembagian' => 'Hitung prioritas dulu.']);
            }

            $dibuat = 0;
            foreach ($u['penugasan'] as $userId => $daftar) {
                foreach ($daftar as $t) {
                    $tugas = HousekeepingTask::create([
                        'room_id' => $t['room_id'],
                        'task_date' => $tanggal->toDateString(),
                        'cleaning_priority_item_id' => $t['item_id'],
                        'workload_point' => $t['poin'],
                        'assignment_method' => 'greedy',
                        'status' => 'assigned',
                        'assigned_by' => $oleh->id,
                        'note' => $catatan,
                    ]);
                    $tugas->assignees()->create(['user_id' => $userId, 'workload_share' => $t['poin']]);
                    $dibuat++;
                }
            }

            return ['dibuat' => $dibuat, 'belum' => $u['belum']];
        });
    }

    /**
     * Satu kamar yang baru kotor dari Papan Status (tamu minta dibersihkan, atau kamar Siap perlu dibersihkan ulang):
     * langsung ditugaskan ke staf Housekeeping hadir dengan beban paling ringan (Greedy yang sama dengan pembagian harian).
     * Null bila kamar sudah punya tugas terbuka hari itu atau belum ada staf yang bisa menerima; kamar tetap masuk
     * Prioritas Pembersihan untuk dibagi Manager.
     */
    public function tugaskanSatu(Room $room, User $oleh, ?Carbon $tanggal = null): ?HousekeepingTask
    {
        $tanggal ??= today();

        return DB::transaction(function () use ($room, $oleh, $tanggal) {
            $hari = $tanggal->toDateString();
            $ada = HousekeepingTask::where('room_id', $room->id)->whereDate('task_date', $hari)->whereIn('status', HousekeepingTask::TERBUKA)->exists();
            if ($ada || ! $room->status->isDirty()) {
                return null;
            }
            $t = $this->tugas($room->loadMissing('roomType'), null);
            $hasil = $this->greedy->bagi([$t], $this->staf($tanggal)->all(), (bool) config('housekeeping.greedy_rasio'));
            foreach ($hasil['penugasan'] as $userId => $daftar) {
                if ($daftar !== []) {
                    $tugas = HousekeepingTask::create([
                        'room_id' => $room->id, 'task_date' => $hari, 'cleaning_priority_item_id' => null, 'workload_point' => $t['poin'],
                        'assignment_method' => 'greedy', 'status' => 'assigned', 'assigned_by' => $oleh->id,
                    ]);
                    $tugas->assignees()->create(['user_id' => $userId, 'workload_share' => $t['poin']]);

                    return $tugas;
                }
            }

            return null;
        });
    }

    /**
     * Bagi ulang: tugas assigned (belum dimulai) hari itu dilepas lalu dibagi lagi bersama kamar yang belum terbagi.
     * Baris tugas dipakai ulang; tugas yang dilepas tetapi tidak muat atau kamarnya sudah tidak kotor dibatalkan.
     * Tugas yang sudah dimulai atau selesai tidak disentuh.
     *
     * @return array{dibagi: int, belum: list<array>}
     */
    public function bagiUlang(User $oleh, Carbon $tanggal): array
    {
        return DB::transaction(function () use ($oleh, $tanggal) {
            $this->kunciKamar();
            $lepas = HousekeepingTask::whereDate('task_date', $tanggal->toDateString())->where('status', 'assigned')
                ->lockForUpdate()->get()->keyBy('room_id');
            $u = $this->susun($tanggal, $lepas->pluck('id')->all());
            if (! $u['batch']) {
                throw ValidationException::withMessages(['pembagian' => 'Hitung prioritas dulu.']);
            }

            $dibagi = 0;
            $dipakai = [];
            foreach ($u['penugasan'] as $userId => $daftar) {
                foreach ($daftar as $t) {
                    $data = [
                        'cleaning_priority_item_id' => $t['item_id'] ?? ($lepas[$t['room_id']] ?? null)?->cleaning_priority_item_id,
                        'workload_point' => $t['poin'],
                        'assignment_method' => 'greedy',
                        'status' => 'assigned',
                        'assigned_by' => $oleh->id,
                        'note' => null,
                    ];
                    if ($lama = $lepas[$t['room_id']] ?? null) {
                        $lama->update($data);
                        $lama->assignees()->delete();
                        $tugas = $lama;
                        $dipakai[] = $lama->id;
                    } else {
                        $tugas = HousekeepingTask::create($data + ['room_id' => $t['room_id'], 'task_date' => $tanggal->toDateString()]);
                    }
                    $tugas->assignees()->create(['user_id' => $userId, 'workload_share' => $t['poin']]);
                    $dibagi++;
                }
            }

            // Dilepas tetapi tidak dibagi lagi: tidak muat di staf mana pun, atau kamarnya sudah tidak kotor
            foreach ($lepas->whereNotIn('id', $dipakai) as $sisa) {
                $sisa->assignees()->delete();
                $sisa->update(['status' => 'cancelled', 'note' => 'Dibatalkan saat bagi ulang: '
                    .($sisa->room->fresh()->status->isDirty() ? 'tidak muat di beban staf mana pun' : 'kamar sudah tidak kotor')]);
            }

            return ['dibagi' => $dibagi, 'belum' => $u['belum']];
        });
    }

    /**
     * Pindahkan tugas yang belum dimulai ke staf lain. Boleh melebihi batas; peringatan dikembalikan.
     *
     * @return ?string peringatan bila beban staf tujuan melebihi batasnya
     */
    public function pindahkan(HousekeepingTask $t, User $ke, User $oleh): ?string
    {
        if (! $ke->is_active || ! $ke->loadMissing('roles')->hasRole('housekeeping')) {
            throw ValidationException::withMessages(['ke' => 'Pilih staf Housekeeping yang aktif.']);
        }

        return DB::transaction(function () use ($t, $ke, $oleh) {
            $t = HousekeepingTask::with('assignees.user')->lockForUpdate()->findOrFail($t->id);
            if ($t->status !== 'assigned') {
                throw ValidationException::withMessages(['ke' => 'Hanya tugas yang belum dimulai yang bisa dipindahkan.']);
            }
            if ($t->assignees->pluck('user_id')->all() === [$ke->id]) {
                throw ValidationException::withMessages(['ke' => "Tugas ini sudah milik {$ke->name}."]);
            }

            $dari = $t->namaStaf() ?: 'belum ada';
            $t->assignees()->delete();
            $t->assignees()->create(['user_id' => $ke->id, 'workload_share' => $t->workload_point]);
            $t->update(['assignment_method' => 'manual', 'note' => "Dipindah dari {$dari} ke {$ke->name} oleh {$oleh->name}"]);

            $s = $this->staf($t->task_date)->firstWhere('id', $ke->id);

            return $s && $s['beban'] > $s['batas'] + 1e-9
                ? "Beban {$ke->name} menjadi ".self::angka($s['beban']).' dari batas '.self::angka($s['batas']).'.'
                : null;
        });
    }

    /**
     * Kembalikan tugas yang belum dimulai ke "Belum terbagi" (Manager): staf dilepas dan tugas dibatalkan seperti tugas
     * yang dilepas saat bagi ulang, jadi kamarnya kembali muncul di usulan dan bisa ditugaskan lagi.
     */
    public function kembalikan(HousekeepingTask $t, User $oleh): void
    {
        DB::transaction(function () use ($t, $oleh) {
            $t = HousekeepingTask::with('assignees.user')->lockForUpdate()->findOrFail($t->id);
            if ($t->status !== 'assigned') {
                throw ValidationException::withMessages(['ke' => 'Hanya tugas yang belum dimulai yang bisa dikembalikan.']);
            }
            $dari = $t->namaStaf() ?: 'belum ada';
            $t->assignees()->delete();
            $t->update(['status' => 'cancelled', 'note' => "Dikembalikan ke Belum terbagi dari {$dari} oleh {$oleh->name}"]);
        });
    }

    /**
     * Tugaskan manual satu kamar "Belum terbagi" ke staf Housekeeping yang hadir (Manager). Kamar dikunci seperti simpan();
     * ditolak bila kamar sudah tidak kotor atau sudah punya tugas terbuka hari itu. Boleh melebihi batas beban.
     *
     * @return ?string peringatan bila beban staf tujuan melebihi batasnya (sama dengan pindahkan())
     */
    public function tugaskanManual(Room $room, User $ke, User $oleh, Carbon $tanggal): ?string
    {
        if (! $ke->is_active || ! $ke->loadMissing('roles')->hasRole('housekeeping')) {
            throw ValidationException::withMessages(['manual' => 'Pilih staf Housekeeping yang aktif.']);
        }

        return DB::transaction(function () use ($room, $ke, $oleh, $tanggal) {
            $this->kunciKamar();
            $room = Room::with('roomType')->whereKey($room->id)->lockForUpdate()->firstOrFail();
            $hari = $tanggal->toDateString();
            if (! $room->is_active || ! $room->status->isDirty()) {
                throw ValidationException::withMessages(['manual' => "Kamar {$room->room_number} sudah tidak kotor."]);
            }
            if (HousekeepingTask::where('room_id', $room->id)->whereDate('task_date', $hari)->whereIn('status', HousekeepingTask::TERBUKA)->exists()) {
                throw ValidationException::withMessages(['manual' => "Kamar {$room->room_number} sudah punya tugas."]);
            }
            $s = $this->staf($tanggal)->firstWhere('id', $ke->id);
            if (! $s || ! $s['hadir']) {
                throw ValidationException::withMessages(['manual' => "{$ke->name} tidak hadir hari ini."]);
            }

            $batch = CleaningPriorityBatch::terbaru($tanggal);
            $itemId = $batch ? CleaningPriorityItem::where('cleaning_priority_batch_id', $batch->id)->where('room_id', $room->id)->value('id') : null;
            $poin = self::poin($room->status);
            $tugas = HousekeepingTask::create([
                'room_id' => $room->id,
                'task_date' => $hari,
                'cleaning_priority_item_id' => $itemId,
                'workload_point' => $poin,
                'assignment_method' => 'manual',
                'status' => 'assigned',
                'assigned_by' => $oleh->id,
                'note' => "Ditugaskan manual oleh {$oleh->name}",
            ]);
            $tugas->assignees()->create(['user_id' => $ke->id, 'workload_share' => $poin]);

            $beban = $s['beban'] + $poin;

            return $beban > $s['batas'] + 1e-9
                ? "Beban {$ke->name} menjadi ".self::angka($beban).' dari batas '.self::angka($s['batas']).'.'
                : null;
        });
    }

    public function verifikasi(HousekeepingTask $t, User $oleh): void
    {
        $t = HousekeepingTask::lockForUpdate()->findOrFail($t->id);
        if ($t->status !== 'completed') {
            throw ValidationException::withMessages(['status' => 'Hanya tugas yang sudah selesai yang bisa diverifikasi.']);
        }
        $t->update(['status' => 'verified', 'verified_by' => $oleh->id]);
    }

    /** Kunci baris kamar kotor supaya dua Manager yang menyimpan bersamaan tidak membuat tugas ganda. */
    private function kunciKamar(): void
    {
        Room::active()->whereIn('status', [RoomStatus::VacantDirty->value, RoomStatus::OccupiedDirty->value])->lockForUpdate()->get(['id']);
    }
}
