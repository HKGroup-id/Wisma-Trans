<?php

namespace App\Services\Laporan;

use App\Enums\RoomStatus;
use App\Livewire\Staf\Kamar\RiwayatStatus;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceRequest;
use App\Models\ReservationRoom;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\SmartCleaning\BatasBebanStaf;
use App\Services\SmartCleaning\PembagianTugasService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Operasional per hari (atau per bulan bila rentang panjang): kamar terisi, check-in/out, F&B (pesanan, batal,
 * menu terlaris, jenis penyajian), laundry (pesanan dan kg), maintenance corrective (baru, selesai, rata-rata waktu
 * perbaikan, jalur cepat; perawatan rutin terpisah), dan housekeeping (tugas selesai per staf, durasi rata-rata).
 */
class LaporanOperasional
{
    use MenyusunDokumen;

    public function __construct(private LaporanHunian $hunian) {}

    private static function rentang(Periode $p): array
    {
        return [$p->mulai->startOfDay(), $p->akhir->endOfDay()];
    }

    /** Pesanan berdasarkan kategori layanan (fnb atau laundry). */
    private function pesanan(Periode $p, string $kategori): Collection
    {
        return ServiceOrder::with('items.service')->whereBetween('order_date', self::rentang($p))
            ->whereHas('items.service', fn ($q) => $q->where('category', $kategori))
            ->get(['id', 'order_date', 'status', 'serving_type']);
    }

    /**
     * Rata-rata rasio beban harian staf HK dalam persen: per hari tugas (task_date), jumlah workload_share tugas selesai
     * dibagi batas beban staf hari itu (BatasBebanStaf: HK murni atau multi-role), lalu dirata-rata antarhari.
     * Null bila staf tidak ditemukan atau pengaturan batas belum ada.
     *
     * @param  Collection<int, array{tugas: HousekeepingTask, poin: float}>  $g
     */
    private static function rasioBeban(?User $staf, Collection $g): ?float
    {
        if (! $staf) {
            return null;
        }
        try {
            return round((float) $g->groupBy(fn ($x) => ($x['tugas']->task_date ?? $x['tugas']->completed_at)->toDateString())
                ->map(fn (Collection $hari, string $tanggal) => self::bagi((float) $hari->sum('poin'), BatasBebanStaf::untuk($staf, Carbon::parse($tanggal))[0]))
                ->avg() * 100, 1);
        } catch (RuntimeException) {
            return null;
        }
    }

    public function hitung(Periode $p): array
    {
        $rentang = self::rentang($p);
        $fnb = $this->pesanan($p, 'fnb');
        $laundry = $this->pesanan($p, 'laundry');
        $fnbAktif = $fnb->where('status', '!=', 'cancelled');
        // Berat laundry dihitung setelah ditimbang (perkiraan sebelum timbang tidak ikut)
        $kg = fn (Collection $g) => (float) $g->whereIn('status', ['in_progress', 'ready', 'delivered'])->sum(fn ($o) => (float) $o->items->sum('quantity'));

        $mntBaru = MaintenanceRequest::where('maintenance_type', 'corrective')->whereBetween('reported_at', $rentang)->get(['id', 'reported_at']);
        $mntSelesai = MaintenanceRequest::where('maintenance_type', 'corrective')->where('status', 'completed')->whereBetween('completed_at', $rentang)
            ->get(['id', 'reported_at', 'completed_at', 'resolution_note', 'status']);
        $rutin = MaintenanceRequest::where('maintenance_type', 'preventive')->where('status', 'completed')->whereBetween('completed_at', $rentang)->count();

        // Biaya maintenance: pekerjaan selesai dalam periode (completed_at), kerusakan dan rutin; fasilitas dari unit
        // (kerusakan) atau jadwal (rutin), tanpa keduanya "Lainnya"
        $selesaiSemua = MaintenanceRequest::with(['unit.facility:id,name', 'schedule.facility:id,name'])->where('status', 'completed')
            ->whereBetween('completed_at', $rentang)->get(['id', 'maintenance_type', 'facility_unit_id', 'maintenance_schedule_id', 'cost']);
        $biayaFasilitas = $selesaiSemua->groupBy(fn (MaintenanceRequest $m) => $m->unit?->facility?->name ?? $m->schedule?->facility?->name ?? 'Lainnya')
            ->map(fn (Collection $g, string $fasilitas) => [$fasilitas, $g->count(), (float) $g->sum(fn ($m) => (float) $m->cost)])
            ->sortBy([[2, 'desc'], [1, 'desc'], [0, 'asc']])->values();

        $tugas = HousekeepingTask::with('assignees:id,housekeeping_task_id,user_id,workload_share')->whereIn('status', ['completed', 'verified'])
            ->whereBetween('completed_at', $rentang)->get(['id', 'task_date', 'workload_point', 'started_at', 'completed_at']);
        // Jenis kamar dari poin tugas (config housekeeping.poin): poin terisi kotor = Terisi kotor, selain itu Kosong kotor
        $poinTerisi = PembagianTugasService::poin(RoomStatus::OccupiedDirty);
        $terisi = fn (HousekeepingTask $t) => abs((float) $t->workload_point - $poinTerisi) < 1e-9;
        $durasi = fn (Collection $g) => self::bagi($g->filter(fn ($t) => $t->started_at)->sum(fn ($t) => $t->started_at->diffInSeconds($t->completed_at)), $g->filter(fn ($t) => $t->started_at)->count());
        $staf = User::with('roles')->whereIn('id', $tugas->flatMap(fn ($t) => $t->assignees->pluck('user_id'))->unique())->get(['id', 'name'])->keyBy('id');
        $perStaf = $tugas->flatMap(fn ($t) => $t->assignees->map(fn ($a) => ['user' => $a->user_id, 'tugas' => $t, 'poin' => (float) $a->workload_share]))->groupBy('user')
            ->map(fn (Collection $g, $id) => [
                'nama' => $staf[$id]?->name ?? '—',
                'tugas' => $g->count(),
                'durasi' => $durasi($g->pluck('tugas')),
                'poin' => round((float) $g->sum('poin'), 2),
                'kosong' => round((float) $g->reject(fn ($x) => $terisi($x['tugas']))->sum('poin'), 2),
                'terisi' => round((float) $g->filter(fn ($x) => $terisi($x['tugas']))->sum('poin'), 2),
                'rasio' => self::rasioBeban($staf[$id] ?? null, $g),
            ])
            ->sortByDesc('tugas')->values();

        $terlaris = DB::table('service_order_items as soi')->join('service_orders as so', 'so.id', '=', 'soi.service_order_id')
            ->join('services as s', 's.id', '=', 'soi.service_id')
            // Tambahan pemesanan kamar (Sarapan tambahan) bukan menu kafe
            ->where('s.category', 'fnb')->whereNull('so.service_start_date')->where('so.status', '!=', 'cancelled')->whereBetween('so.order_date', $rentang)
            ->groupBy('s.id', 's.name')->selectRaw('s.name, SUM(soi.quantity) AS porsi, SUM(soi.subtotal) AS nilai')
            ->orderByDesc('porsi')->orderByDesc('nilai')->limit(5)->get();

        $huni = $this->hunian->ringkas($p);
        $masuk = ReservationRoom::whereNull('moved_from_id')->whereBetween('actual_check_in_at', $rentang)->pluck('actual_check_in_at');
        $keluar = ReservationRoom::where('status', 'checked_out')->whereBetween('actual_check_out_at', $rentang)->pluck('actual_check_out_at');

        // Rekap per kelompok (hari atau bulan)
        $hitungPer = fn (Collection $tanggal) => $tanggal->countBy(fn ($t) => $p->kunci(substr((string) $t, 0, 10)));
        $kolom = [
            'terisi' => collect($huni['perHari'])->groupBy(fn ($n, $t) => $p->kunci($t), true)->map->sum(),
            'checkIn' => $hitungPer($masuk),
            'checkOut' => $hitungPer($keluar),
            'fnb' => $hitungPer($fnbAktif->pluck('order_date')),
            'fnbBatal' => $hitungPer($fnb->where('status', 'cancelled')->pluck('order_date')),
            'laundry' => $hitungPer($laundry->where('status', '!=', 'cancelled')->pluck('order_date')),
            'kg' => $laundry->groupBy(fn ($o) => $p->kunci($o->order_date->toDateString()))->map($kg),
            'mntBaru' => $hitungPer($mntBaru->pluck('reported_at')),
            'mntSelesai' => $hitungPer($mntSelesai->pluck('completed_at')),
            'hk' => $hitungPer($tugas->pluck('completed_at')),
        ];

        return [
            // array_values: spread array berkunci teks mempertahankan kuncinya, padahal grafik dan format tabel membaca indeks angka
            'harian' => collect($p->kelompok())->map(fn ($label, $k) => [$label, ...array_values(array_map(fn ($c) => $c[$k] ?? 0, $kolom))])->values()->all(),
            'fnb' => $fnbAktif->count(),
            'fnbBatal' => $fnb->where('status', 'cancelled')->count(),
            'penyajian' => collect(ServiceOrder::SERVING)->map(fn ($l, $k) => $fnbAktif->where('serving_type', $k)->count())->all(),
            'terlaris' => $terlaris,
            'laundry' => $laundry->where('status', '!=', 'cancelled')->count(),
            'kg' => $kg($laundry),
            'mntBaru' => $mntBaru->count(),
            'mntSelesai' => $mntSelesai->count(),
            // Hanya corrective; perawatan rutin dicatat langsung selesai sehingga akan menurunkan rata-rata
            'mntRata' => self::bagi($mntSelesai->sum(fn ($m) => $m->reported_at->diffInSeconds($m->completed_at)), $mntSelesai->count()),
            'jalurCepat' => $mntSelesai->filter(fn ($m) => str_starts_with((string) $m->resolution_note, MaintenanceRequest::CATATAN_JALUR_CEPAT))->count(),
            'rutin' => $rutin,
            'biaya' => (float) $selesaiSemua->sum(fn ($m) => (float) $m->cost),
            'biayaKerusakan' => (float) $selesaiSemua->where('maintenance_type', 'corrective')->sum(fn ($m) => (float) $m->cost),
            'biayaRutin' => (float) $selesaiSemua->where('maintenance_type', 'preventive')->sum(fn ($m) => (float) $m->cost),
            'biayaFasilitas' => $biayaFasilitas,
            'hkTotal' => $tugas->count(),
            'hkDurasi' => $durasi($tugas),
            'hkStaf' => $perStaf,
        ];
    }

    /**
     * Grafik "Beban housekeeping per staf" (juga tampil di halaman web, 'web' => true): poin tugas selesai di periode
     * per staf (sumber sama dengan tabel Housekeeping per staf), bertumpuk Kosong kotor dan Terisi kotor, urut nama.
     *
     * @param  Collection<int, array{nama: string, poin: float, kosong: float, terisi: float}>  $hkStaf
     */
    private static function grafikBebanHk(Collection $hkStaf): array
    {
        $staf = $hkStaf->sortBy('nama', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $poin = $staf->pluck('poin');
        $angka = fn ($n) => PembagianTugasService::angka($n);

        return [
            'judul' => 'Beban housekeeping per staf',
            'format' => 'desimal',
            'web' => true,
            'label' => $staf->pluck('nama')->all(),
            'seri' => [
                ['nama' => 'Kosong kotor (poin '.$angka(PembagianTugasService::poin(RoomStatus::VacantDirty)).')', 'warna' => '#B5714A', 'nilai' => $staf->pluck('kosong')->all()],
                ['nama' => 'Terisi kotor (poin '.$angka(PembagianTugasService::poin(RoomStatus::OccupiedDirty)).')', 'warna' => '#5B86B8', 'nilai' => $staf->pluck('terisi')->all()],
            ],
            'keterangan' => $staf->isEmpty() ? 'Belum ada tugas housekeeping selesai pada periode ini.'
                : 'Rata-rata '.$angka($poin->avg()).' poin per staf · selisih terbesar dan terkecil '.$angka($poin->max() - $poin->min()).' poin.',
        ];
    }

    public function dokumen(Periode $p): array
    {
        $ini = $this->hitung($p);
        $lalu = $this->hitung($p->sebelumnya());

        return [
            'judul' => 'Laporan Operasional',
            'ringkasan' => [
                $this->kartu('Pesanan layanan', $ini['fnb'] + $ini['laundry'], $lalu['fnb'] + $lalu['laundry'], 'angka',
                    'F&B '.$ini['fnb'].' ('.$ini['fnbBatal'].' batal) · Laundry '.$ini['laundry'].' ('.Format::tampil($ini['kg'], 'desimal').' kg)'),
                $this->kartu('Kerusakan selesai', $ini['mntSelesai'], $lalu['mntSelesai'], 'angka',
                    'dari '.$ini['mntBaru'].' laporan baru · rata-rata '.Format::tampil($ini['mntRata'], 'durasi').' · '.$ini['jalurCepat'].' lewat jalur cepat'),
                $this->kartu('Biaya maintenance', $ini['biaya'], $lalu['biaya'], 'rp',
                    'kerusakan '.$this->rp($ini['biayaKerusakan']).' · rutin '.$this->rp($ini['biayaRutin']).' ('.$ini['rutin'].' perawatan rutin selesai)'),
                $this->kartu('Tugas housekeeping selesai', $ini['hkTotal'], $lalu['hkTotal'], 'angka', 'Rata-rata '.RiwayatStatus::lama((int) round($ini['hkDurasi'])).' per kamar'),
            ],
            'grafik' => [
                [
                    'judul' => 'Pesanan F&B dan laundry per '.($p->bulanan() ? 'bulan' : 'hari'),
                    'format' => 'angka',
                    'label' => array_values($p->kelompok()),
                    'seri' => [
                        ['nama' => 'F&B', 'warna' => '#B5714A', 'nilai' => array_column($ini['harian'], 4)],
                        ['nama' => 'Laundry', 'warna' => '#5B86B8', 'nilai' => array_column($ini['harian'], 6)],
                    ],
                ],
                self::grafikBebanHk($ini['hkStaf']),
            ],
            'tabel' => [
                [
                    'judul' => 'Rekap per '.($p->bulanan() ? 'bulan' : 'hari'),
                    'kolom' => [['Tanggal', 'teks'], ['Kamar terisi', 'angka'], ['Check-in', 'angka'], ['Check-out', 'angka'], ['F&B', 'angka'], ['F&B batal', 'angka'],
                        ['Laundry', 'angka'], ['Laundry kg', 'desimal'], ['Kerusakan baru', 'angka'], ['Kerusakan selesai', 'angka'], ['Tugas HK selesai', 'angka']],
                    'baris' => $ini['harian'],
                ],
                [
                    'judul' => '5 menu terlaris',
                    'kolom' => [['Menu', 'teks'], ['Porsi', 'angka'], ['Nilai', 'rp']],
                    'baris' => $ini['terlaris']->map(fn ($m) => [$m->name, (int) $m->porsi, (float) $m->nilai])->all(),
                ],
                [
                    'judul' => 'Pesanan F&B per jenis penyajian',
                    'kolom' => [['Penyajian', 'teks'], ['Pesanan', 'angka']],
                    'baris' => collect(ServiceOrder::SERVING)->map(fn ($l, $k) => [$l, $ini['penyajian'][$k]])->values()->all(),
                ],
                [
                    'judul' => 'Housekeeping per staf ('.$ini['hkTotal'].' tugas selesai)',
                    'kolom' => [['Staf', 'teks'], ['Tugas selesai', 'angka'], ['Rata-rata durasi', 'durasi'], ['Total poin', 'desimal'], ['Rata-rata rasio', 'persen']],
                    'baris' => $ini['hkStaf']->map(fn ($s) => [$s['nama'], $s['tugas'], $s['durasi'], $s['poin'], $s['rasio']])->all(),
                    'catatan' => 'Rasio = beban terhadap batas harian staf; makin mirip antarstaf, makin merata.',
                ],
                [
                    'judul' => 'Biaya maintenance per fasilitas',
                    'kolom' => [['Fasilitas', 'teks'], ['Pekerjaan', 'angka'], ['Total biaya', 'rp']],
                    'baris' => $ini['biayaFasilitas']->all(),
                ],
            ],
            'catatan' => ['Waktu perbaikan = laporan dibuat sampai selesai, hanya laporan kerusakan; perawatan rutin dihitung terpisah.'],
        ];
    }
}
