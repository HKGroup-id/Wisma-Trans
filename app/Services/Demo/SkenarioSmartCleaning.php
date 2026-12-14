<?php

namespace App\Services\Demo;

use App\Enums\RoomStatus;
use App\Models\CleaningPriorityBatch;
use App\Models\Customer;
use App\Models\HousekeepingTask;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\ServiceOrder;
use App\Models\StaffAvailability;
use App\Models\User;
use App\Services\Kamar\RoomStatusService;
use App\Services\Reservasi\ReservasiService;
use App\Services\SmartCleaning\PembagianTugasService;
use App\Services\SmartCleaning\PrioritasPembersihanService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Perintah demo:smart-cleaning: skenario AHP–SAW dan Greedy yang selalu sama untuk demo sidang, pada hari ini.
 * Lima kamar tetap disusun lewat RoomStatusService dan ReservasiService, staf Housekeeping diatur hadir/libur, lalu
 * nilai kriteria dan perkiraan urutan dihitung PrioritasPembersihanService::pratinjau tanpa menyimpan batch.
 *
 * Data skenario dikenali dari pelanggan demo (konstanta DEMO, nomor 0800000000x) dan catatan "Skenario demo".
 */
class SkenarioSmartCleaning
{
    public const CATATAN = 'Skenario demo';

    /**
     * Kamar tetap lantai 1–2 (Siap dan tanpa reservasi hari ini di ta_3 setelah demo:rapikan-menginap).
     * a kosong-kotor baru check-out, tamu berikutnya 14.00; b kosong-kotor sejak kemarin, tanpa tamu;
     * c kosong-kotor 3 jam, tamu berikutnya minta early check-in; d dan e terisi-kotor (tamu minta dibersihkan).
     */
    public const KAMAR = ['a' => '115', 'b' => '201', 'c' => '215', 'd' => '104', 'e' => '108'];

    /** Pelanggan demo per skenario yang punya reservasi: [nama, nomor]. */
    public const DEMO = [
        'a' => ['Tamu Demo 1', '08000000001'],
        'c' => ['Tamu Demo 2', '08000000002'],
        'd' => ['Tamu Demo 3', '08000000003'],
        'e' => ['Tamu Demo 4', '08000000004'],
    ];

    /** Menit sejak kamar kotor per skenario. */
    public const KOTOR_SEJAK = ['a' => 30, 'b' => 1440, 'c' => 180, 'd' => 120, 'e' => 20];

    public const KETERANGAN = [
        'a' => 'Kosong-kotor, baru check-out 30 menit lalu, tamu berikutnya check-in 14.00',
        'b' => 'Kosong-kotor sejak 1 hari lalu, tidak ada tamu hari ini',
        'c' => 'Kosong-kotor sejak 3 jam lalu, tamu berikutnya minta early check-in',
        'd' => 'Terisi-kotor sejak 2 jam lalu (tamu minta dibersihkan)',
        'e' => 'Terisi-kotor sejak 20 menit lalu',
    ];

    public function __construct(
        private RoomStatusService $statusKamar,
        private ReservasiService $reservasi,
        private PrioritasPembersihanService $prioritas,
    ) {}

    /**
     * Kamar skenario yang sedang dipakai tamu nyata (menginap, atau dipesan antara kemarin dan besok), atau tidak bisa
     * dipakai. Kosong berarti aman.
     *
     * @return list<string>
     */
    public function hambatan(): array
    {
        $demo = $this->reservasiDemo()->pluck('id');
        $kemarin = today()->subDay()->toDateString();
        $besok = today()->addDay()->toDateString();
        $hambatan = [];
        foreach (self::KAMAR as $kunci => $nomor) {
            $room = Room::where('room_number', $nomor)->first();
            if (! $room || ! $room->is_active) {
                $hambatan[] = "Kamar {$nomor} (skenario {$kunci}) ".($room ? 'nonaktif' : 'tidak ada').'.';

                continue;
            }
            $dipakai = ReservationRoom::with('reservation')->where('room_id', $room->id)->whereIn('status', ['booked', 'checked_in'])
                ->whereNotIn('reservation_id', $demo)
                ->whereHas('reservation', fn ($q) => $q->whereNotIn('status', ['cancelled', 'rejected', 'no_show', 'checked_out']))
                ->where(fn ($q) => $q->where('status', 'checked_in')
                    ->orWhere(fn ($q) => $q->whereDate('check_in_date', '<', $besok)->whereDate('check_out_date', '>', $kemarin)))
                ->get();
            foreach ($dipakai as $b) {
                $hambatan[] = "Kamar {$nomor} (skenario {$kunci}) dipakai tamu nyata {$b->reservation->reservation_code} "
                    .($b->status === 'checked_in' ? 'yang sedang menginap' : '('.$b->check_in_date->translatedFormat('j M').'–'.$b->check_out_date->translatedFormat('j M').')').'.';
            }
        }

        return $hambatan;
    }

    /**
     * Hapus semua data skenario sebelumnya: reservasi demo beserta nota dan pembayarannya, pelanggan demo, tugas
     * Housekeeping dan batch prioritas hari ini, ketersediaan staf hari ini; lima kamar kembali Siap.
     *
     * @return array{reservasi: int, tugas: int, batch: int, ketersediaan: int}
     */
    public function reset(): array
    {
        $this->pastikanAman();
        [$hk, $fo] = [PembagianTugasService::stafHousekeeping()->first(), RapikanMenginap::stafFrontOffice()];
        $hari = today()->toDateString();

        return DB::transaction(function () use ($hk, $fo, $hari) {
            $reservasi = $this->reservasiDemo();
            foreach ($reservasi as $r) {
                $nota = Invoice::where('reservation_id', $r->id)->pluck('id');
                Payment::whereIn('invoice_id', $nota)->delete();
                ServiceOrder::whereIn('reservation_room_id', $r->rooms()->select('id'))->orWhereIn('invoice_id', $nota)->delete();
                Invoice::whereIn('id', $nota)->delete();
                $r->delete();
            }
            $jumlah = [
                'reservasi' => $reservasi->count(),
                'tugas' => HousekeepingTask::whereDate('task_date', $hari)->delete(),
                'batch' => CleaningPriorityBatch::whereDate('batch_date', $hari)->delete(),
                'ketersediaan' => StaffAvailability::whereDate('work_date', $hari)->delete(),
            ];
            Customer::withTrashed()->whereIn('phone', array_column(self::DEMO, 1))->forceDelete();

            foreach (self::KAMAR as $nomor) {
                $this->keSiap(Room::where('room_number', $nomor)->firstOrFail(), $hk, $fo);
            }

            return $jumlah;
        });
    }

    /**
     * Reset, lalu susun skenario pada waktu $sekarang (bawaan sekarang, dibulatkan ke menit).
     *
     * @return array{sekarang: Carbon, hadir: list<string>, libur: ?string, peringatan: list<string>}
     */
    public function siapkan(?Carbon $sekarang = null): array
    {
        $t0 = ($sekarang ?? now())->copy()->startOfMinute();
        $this->reset();
        $fo = RapikanMenginap::stafFrontOffice();
        $kamar = collect(self::KAMAR)->map(fn ($n) => Room::where('room_number', $n)->firstOrFail());
        $hari = $t0->copy()->startOfDay();
        $kemarin = $hari->copy()->subDay();
        $besok = $hari->copy()->addDay();
        $jamMasuk = str_replace('.', ':', ReservasiService::jamCheckIn());

        DB::transaction(function () use ($t0, $fo, $kamar, $hari, $kemarin, $besok, $jamMasuk) {
            // a dan c: tamu berikutnya datang hari ini (reservasi terkonfirmasi dengan nomor kamar ditetapkan)
            $early = $hari->copy()->setTime(10, 0);
            $early = $t0->gte($early) ? $t0->copy()->addHour() : $early;
            WaktuDemo::pada($t0, function () use ($fo, $kamar, $hari, $besok, $early) {
                $this->reservasi->buatLangsung($this->pelanggan('a'), $hari, $besok, [$kamar['a']->id], $fo, self::CATATAN.': tamu berikutnya check-in '.ReservasiService::jamCheckIn());
                $this->reservasi->buatLangsung($this->pelanggan('c'), $hari, $besok, [$kamar['c']->id], $fo, self::CATATAN.': tamu minta early check-in pukul '.$early->format('H.i'));
            });
            // d dan e: tamu menginap sejak kemarin (check-in kemarin pukul jam check-in)
            WaktuDemo::pada(Carbon::parse($kemarin->toDateString().' '.$jamMasuk), function () use ($fo, $kamar, $kemarin, $besok) {
                foreach (['d', 'e'] as $k) {
                    $r = $this->reservasi->buatLangsung($this->pelanggan($k), $kemarin, $besok, [$kamar[$k]->id], $fo, self::CATATAN.': tamu menginap');
                    // Walk-in perorangan: biaya kamar lunas sebelum check-in
                    $this->reservasi->lunasiBiayaKamar($r, 'cash', $fo);
                    $this->reservasi->checkIn($r->fresh(), [], false, null, $fo);
                }
            });
            // Kamar menjadi kotor pada waktunya masing-masing (dirty_since = waktu itu, sumber kriteria C3)
            foreach (self::KOTOR_SEJAK as $k => $menit) {
                $status = in_array($k, ['d', 'e'], true) ? RoomStatus::OccupiedDirty : RoomStatus::VacantDirty;
                $catatan = self::CATATAN.': '.($status === RoomStatus::OccupiedDirty ? 'tamu minta kamar dibersihkan' : ($k === 'b' ? 'kotor sejak kemarin' : 'tamu sebelumnya check-out'));
                WaktuDemo::pada($t0->copy()->subMinutes($menit), fn () => $this->statusKamar->change($kamar[$k]->fresh(), $status, $catatan, $fo));
            }
        });

        return ['sekarang' => $t0, ...$this->aturStaf($hari)];
    }

    /**
     * Nilai mentah C1–C3, normalisasi, skor V, dan perkiraan urutan semua kamar kotor (skenario dan kamar lain) pada
     * $sekarang, tanpa menyimpan batch.
     *
     * @return array{bobot: array<string, float>, sesi: string, baris: list<array{peringkat: int, kamar: string, skenario: ?string, mentah: array<string, float>, normal: array<string, float>, v: float, keterangan: string}>}
     */
    public function pratinjau(Carbon $sekarang): array
    {
        ['sesi' => $sesi, 'kriteria' => $kriteria, 'bobot' => $bobot, 'mentah' => $mentah, 'hasil' => $hasil] = $this->prioritas->pratinjau($sekarang);
        $kode = $kriteria->pluck('code', 'id');
        $skenario = array_flip(self::KAMAR);

        return [
            'sesi' => (string) $sesi->session_name,
            'bobot' => $kriteria->mapWithKeys(fn ($k) => [$k->code => (float) $bobot[$k->id]])->all(),
            'baris' => collect($hasil)->map(fn ($h) => [
                'peringkat' => $h['peringkat'],
                'kamar' => $h['nomor'],
                'skenario' => $skenario[$h['nomor']] ?? null,
                'mentah' => collect($h['nilai'])->mapWithKeys(fn ($n, $id) => [$kode[$id] => (float) $n])->all(),
                'normal' => collect($h['normal'])->mapWithKeys(fn ($n, $id) => [$kode[$id] => (float) $n])->all(),
                'v' => (float) $h['v'],
                'keterangan' => $mentah[$h['kunci']]['keterangan']['C1'],
            ])->all(),
        ];
    }

    /** CSV untuk Excel berbahasa Indonesia (BOM, titik koma, koma desimal), di storage/app/demo. */
    public function simpanCsv(array $p, Carbon $sekarang): string
    {
        $path = storage_path('app/demo/smart-cleaning-'.$sekarang->format('Ymd').'.csv');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        $angka = fn (float $n) => str_replace('.', ',', (string) $n);
        $kode = array_keys($p['bobot']);
        $f = fopen($path, 'w');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, ['Peringkat', 'Kamar', 'Skenario', ...$kode, ...array_map(fn ($k) => "Bobot {$k}", $kode),
            ...array_map(fn ($k) => "Normal {$k}", $kode), 'V'], ';', '"', '');
        foreach ($p['baris'] as $b) {
            fputcsv($f, [$b['peringkat'], $b['kamar'], $b['skenario'] ?? '',
                ...array_map(fn ($k) => $angka($b['mentah'][$k]), $kode),
                ...array_map(fn ($k) => $angka($p['bobot'][$k]), $kode),
                ...array_map(fn ($k) => $angka($b['normal'][$k]), $kode),
                $angka($b['v'])], ';', '"', '');
        }
        fclose($f);

        return $path;
    }

    /** @return Collection<int, Reservation> */
    private function reservasiDemo(): Collection
    {
        $pelanggan = Customer::withTrashed()->whereIn('phone', array_column(self::DEMO, 1))->pluck('id');

        return Reservation::whereIn('customer_id', $pelanggan)->orWhere('special_request', 'like', self::CATATAN.'%')->orderBy('id')->get();
    }

    private function pastikanAman(): void
    {
        if ($hambatan = $this->hambatan()) {
            throw new RuntimeException(implode("\n", [...$hambatan,
                'Skenario dibatalkan, tidak ada data yang diubah. Jalankan demo:rapikan-menginap atau ganti '.self::class.'::KAMAR.']));
        }
    }

    private function pelanggan(string $k): Customer
    {
        [$nama, $hp] = self::DEMO[$k];

        return Customer::create(['full_name' => $nama, 'phone' => $hp, 'is_active' => true]);
    }

    /** Kembalikan kamar ke Siap lewat jalur status yang diizinkan (Housekeeping membersihkan; Perbaikan dibuka FO). */
    private function keSiap(Room $room, ?User $hk, User $fo): void
    {
        $jalur = match ($room->status) {
            RoomStatus::Available => [],
            RoomStatus::OccupiedClean => [RoomStatus::OccupiedDirty, RoomStatus::Cleaning, RoomStatus::Available],
            RoomStatus::OccupiedDirty, RoomStatus::VacantDirty => [RoomStatus::Cleaning, RoomStatus::Available],
            RoomStatus::Cleaning => [RoomStatus::Available],
            RoomStatus::Maintenance => [RoomStatus::Available],
        };
        foreach ($jalur as $status) {
            $oleh = $room->status === RoomStatus::Maintenance ? $fo : $hk;
            if ($pesan = $this->statusKamar->change($room, $status, self::CATATAN.': kembali Siap', $oleh)) {
                throw new RuntimeException($pesan);
            }
        }
    }

    /**
     * Tiga staf Housekeeping pertama (urutan PembagianTugasService) hadir, staf keempat libur.
     *
     * @return array{hadir: list<string>, libur: ?string, peringatan: list<string>}
     */
    private function aturStaf(Carbon $hari): array
    {
        $staf = PembagianTugasService::stafHousekeeping()->take(4)->values();
        $peringatan = $staf->count() < 4 ? ["Hanya ada {$staf->count()} staf Housekeeping aktif; skenario butuh 4 (3 hadir, 1 libur)."] : [];
        foreach ($staf as $i => $u) {
            StaffAvailability::create(['user_id' => $u->id, 'work_date' => $hari->toDateString(), 'is_available' => $i < 3,
                'note' => self::CATATAN.($i < 3 ? ': hadir' : ': libur')]);
        }

        return [
            'hadir' => $staf->take(3)->pluck('name')->all(),
            'libur' => $staf->get(3)?->name,
            'peringatan' => $peringatan,
        ];
    }
}
