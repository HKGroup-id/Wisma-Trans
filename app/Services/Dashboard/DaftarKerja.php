<?php

namespace App\Services\Dashboard;

use App\Enums\RoomStatus;
use App\Http\Controllers\Staf\Admin\MasterController;
use App\Models\BillingReminder;
use App\Models\BillingStatement;
use App\Models\CleaningPriorityBatch;
use App\Models\FacilityUnit;
use App\Models\Hall;
use App\Models\HallBooking;
use App\Models\HousekeepingTask;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceSchedule;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Role;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\StaffAvailability;
use App\Models\User;
use App\Services\Kamar\SaranKamar;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PiutangService;
use App\Services\Laporan\Format;
use App\Services\Laporan\LaporanHunian;
use App\Services\Laporan\Periode;
use App\Services\Layanan\AulaService;
use App\Services\Layanan\PesananMakananService;
use App\Services\Realtime\Denyut;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Services\SmartCleaning\PembagianOtomatis;
use App\Services\SmartCleaning\PembagianTugasService;
use App\Services\SmartCleaning\PrioritasPembersihanService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Daftar kerja hari ini di Dashboard: butir tugas per peran (pengguna multi-peran melihat gabungan, dikelompokkan per
 * peran), masing-masing dengan angka, satu baris keterangan, tautan "Buka", dan tingkat: merah = terlambat atau lewat
 * batas, kuning = harus hari ini, abu = informasi. Butir berangka 0 berarti beres.
 *
 * Kueri sengaja ringan (count) dan memakai kueri halaman tujuannya (Check-in/Check-out lewat RingkasanDashboard,
 * lencana menu lewat Denyut, piutang lewat PiutangService), supaya angkanya sama dengan yang dilihat staf di sana.
 * versi() dipakai denyut global (area "kerja") sehingga angka ikut berubah tanpa memuat ulang halaman, termasuk
 * perubahan karena waktu (misalnya lewat jam check-out).
 *
 * Butir: kunci, ikon [set, nama] (x-staf.ikon / x-tamu.ikon), judul, angka, ket, url, tingkat, beres.
 */
class DaftarKerja
{
    public const PERAN = [
        'front_office' => 'Front Office',
        'manager' => 'Manager',
        'housekeeping' => 'Housekeeping',
        'fnb' => 'F&B',
        'admin' => 'Admin',
    ];

    public const DETIK_CACHE_VERSI = 3;

    public function __construct(private RingkasanDashboard $ringkasan, private LaporanHunian $hunian) {}

    /**
     * Kartu angka kepala halaman sesuai izin.
     *
     * @return list<array{kunci: string, label: string, nilai: string, ket: string, url: string}>
     */
    public function kartu(User $user): array
    {
        $kartu = [];
        if ($user->can('view-rooms')) {
            $h = $this->hunian->ringkas(Periode::buat('hari-ini'));
            $kartu[] = ['kunci' => 'terisi', 'label' => 'Kamar terisi', 'nilai' => $h['terisi'].' / '.$h['tersedia'],
                'ket' => 'Okupansi '.Format::tampil($h['okupansi'], 'persen'), 'url' => route('staf.papan-status')];
        }
        if ($user->can('view-reservations')) {
            $hari = today()->toDateString();
            $datang = Reservation::whereNotIn('status', ['cancelled', 'rejected', 'no_show', 'pending_payment', 'waiting_approval'])
                ->whereHas('rooms', fn ($q) => $q->whereIn('status', ['booked', 'checked_in', 'checked_out'])->whereDate('check_in_date', $hari));
            $sudah = (clone $datang)->whereHas('rooms', fn ($q) => $q->whereDate('actual_check_in_at', $hari))->count();
            $berangkat = ReservationRoom::whereIn('status', ['checked_in', 'checked_out'])->whereDate('check_out_date', $hari);
            $keluar = (clone $berangkat)->where('status', 'checked_out')->count();
            // 'sudah': bilangan dari ket, untuk ubin Dashboard Manager ("0 kamar keluar")
            $kartu[] = ['kunci' => 'kedatangan', 'label' => 'Kedatangan hari ini', 'nilai' => (string) $datang->count(),
                'ket' => $sudah.' sudah check-in', 'url' => route('staf.check-in'), 'sudah' => $sudah];
            $kartu[] = ['kunci' => 'keberangkatan', 'label' => 'Keberangkatan hari ini', 'nilai' => (string) (clone $berangkat)->count(),
                'ket' => $keluar.' kamar sudah keluar', 'url' => route('staf.check-out'), 'sudah' => $keluar];
        }
        if ($user->can('view-rooms') || $user->can('view-cleaning-priority')) {
            $kotor = Room::active()->whereIn('status', [RoomStatus::VacantDirty->value, RoomStatus::OccupiedDirty->value])->count();
            $kartu[] = ['kunci' => 'kotor', 'label' => 'Kamar kotor', 'nilai' => (string) $kotor,
                'ket' => Room::active()->where('status', RoomStatus::Cleaning->value)->count().' sedang dibersihkan',
                'url' => $user->can('view-cleaning-priority') ? route('staf.housekeeping.prioritas') : route('staf.papan-status')];
        }
        if ($user->hasRole(Role::ADMIN)) {
            $kartu[] = ['kunci' => 'staf-aktif', 'label' => 'Staf aktif', 'nilai' => (string) self::stafAktif()->count(),
                'ket' => 'akun staf yang bisa masuk', 'url' => route('staf.pengguna.index')];
            $kartu[] = ['kunci' => 'kamar-aktif', 'label' => 'Kamar aktif', 'nilai' => Room::where('is_active', true)->count().' / '.Room::count(),
                'ket' => RoomType::count().' tipe kamar', 'url' => route('staf.kamar.index')];
            $kartu[] = ['kunci' => 'layanan-aktif', 'label' => 'Layanan dan menu aktif', 'nilai' => (string) Service::where('is_active', true)->count(),
                'ket' => 'tampil di Resto dan Laundry', 'url' => route('staf.layanan.index')];
        }

        return $kartu;
    }

    /**
     * Butir per peran pengguna, butir berangka 0 (beres) di bawah tiap kelompok. Butir yang sama (mis. pengembalian
     * dana) hanya tampil di kelompok peran pertama pengguna multi-peran.
     *
     * @return list<array{peran: string, label: string, butir: list<array>}>
     */
    public function kelompok(User $user): array
    {
        $kelompok = [];
        $sudah = [];
        foreach (self::PERAN as $kode => $label) {
            if (! $user->hasRole($kode)) {
                continue;
            }
            $butir = array_values(array_filter(match ($kode) {
                'front_office' => $this->frontOffice($user),
                'manager' => $this->manager($user),
                'housekeeping' => $this->housekeeping($user),
                'fnb' => $this->fnb($user),
                'admin' => $this->admin(),
            }, fn ($b) => $b && ! isset($sudah[$b['kunci']])));
            foreach ($butir as $b) {
                $sudah[$b['kunci']] = true;
            }
            if ($butir) {
                usort($butir, fn ($a, $b) => $a['beres'] <=> $b['beres']);
                $kelompok[] = ['peran' => $kode, 'label' => $label, 'butir' => $butir];
            }
        }

        return $kelompok;
    }

    /** @return array{beres: int, total: int} */
    public static function kemajuan(array $kelompok): array
    {
        $semua = collect($kelompok)->flatMap(fn ($k) => $k['butir']);

        return ['beres' => $semua->where('beres', true)->count(), 'total' => $semua->count()];
    }

    /**
     * Versi angka Dashboard pengguna ini (kartu dan butir) untuk denyut global; berubah bila salah satu angka atau
     * tingkatnya berubah. Di-cache sebentar per pengguna.
     */
    public function versi(User $user): string
    {
        return Cache::remember('denyut-kerja:'.$user->id, self::DETIK_CACHE_VERSI, fn () => substr(md5(json_encode([
            collect($this->kartu($user))->map(fn ($k) => [$k['nilai'], $k['ket']])->all(),
            collect($this->kelompok($user))->flatMap(fn ($k) => $k['butir'])->map(fn ($b) => [$b['kunci'], $b['angka'], $b['tingkat'], $b['ket']])->all(),
        ])), 0, 12));
    }

    /* ---------------- Per peran ---------------- */

    private function frontOffice(User $user): array
    {
        if (! $user->can('manage-reservations')) {
            return [];
        }
        $a = $this->ringkasan->arusHariIni();
        $datangHariIni = $a['menunggu']->count() - $a['dariKemarin'];
        $jamKeluar = str_replace(':', '.', FolioService::jamKeluar());
        $uangMuka = Reservation::where('status', 'pending_payment')->whereBetween('dp_due_at', [now(), now()->addHours(2)]);

        return [
            self::butir('kedatangan', ['tamu', 'kalender-panah'], 'Kedatangan hari ini belum check-in', $datangHariIni,
                'Siapkan kamar dan kunci sebelum tamu tiba', route('staf.check-in'), 'kuning'),
            self::butir('datang-terlambat', ['tamu', 'jam'], 'Tamu datang terlambat', $a['dariKemarin'],
                'Tanggal masuk sudah lewat, belum check-in. Hubungi tamu', route('staf.check-in'), 'merah'),
            self::butirBelumCheckIn(route('staf.check-in')),
            self::butir('keberangkatan', ['tamu', 'tas'], 'Keberangkatan hari ini belum check-out', $a['keberangkatan']->count(),
                RingkasanDashboard::kamarReservasi($a['keberangkatan']).', sebelum pukul '.$jamKeluar, route('staf.check-out'), 'kuning'),
            self::butir('lewat-check-out', ['tamu', 'jam'], 'Tamu melewati jam check-out', $a['terlambat']->count(),
                RingkasanDashboard::kamarReservasi($a['terlambat']).', lewat pukul '.$jamKeluar, route('staf.check-out').'#terlambat', 'merah'),
            self::butir('uang-muka', ['tamu', 'dompet'], 'Uang muka hampir lewat batas', $n = (clone $uangMuka)->count(),
                $n ? 'Batas bayar terdekat pukul '.Carbon::parse((clone $uangMuka)->min('dp_due_at'))->format('H.i') : 'Batas bayar kurang dari 2 jam lagi',
                route('staf.reservasi', ['status' => 'pending_payment']), 'kuning'),
            self::refund($user),
            $user->can('manage-laundry') ? self::butir('laundry-baru', ['tamu', 'laundry'], 'Laundry baru belum diproses', Denyut::laundryBaru()->count(),
                'Timbang cucian dan mulai proses', route('staf.laundry'), 'kuning') : null,
        ];
    }

    private function manager(User $user): array
    {
        if (! $user->can('view-reports')) {
            return [];
        }
        $hari = today()->toDateString();
        $terbuka = $user->can('manage-receivables') ? app(PiutangService::class)->tagihanTerbuka() : collect();
        $lewat = $terbuka->where('umur', '>', 0);
        $segera = $terbuka->filter(fn ($t) => $t['umur'] === 0 && $t['jatuh_tempo'] && $t['jatuh_tempo']->lte(today()->addDays(7)));
        $perawatan = MaintenanceSchedule::where('is_active', true);
        $kotor = Room::active()->whereIn('status', [RoomStatus::VacantDirty->value, RoomStatus::OccupiedDirty->value]);
        $batch = CleaningPriorityBatch::whereDate('batch_date', $hari)->latest('generated_at')->latest('id')->first();
        $hitungUlang = $batch ? count(app(PrioritasPembersihanService::class)->kotorBaru($batch)) : (clone $kotor)->count();
        $hk = PembagianTugasService::stafHousekeeping()->pluck('id');
        $belumIsi = $hk->count() - StaffAvailability::whereDate('work_date', $hari)->whereIn('user_id', $hk)->count();
        $belumTerbagi = (clone $kotor)->whereDoesntHave('housekeepingTasks', fn ($q) => $q->whereDate('task_date', $hari)
            ->whereIn('status', HousekeepingTask::TERBUKA))->count();
        $kerusakan = Denyut::kerusakanBaru();
        // Instansi yang sudah disetujui dan belum membayar uang muka: kode, instansi, nominal, dan batas (paling dekat dulu)
        $dpInstansi = Reservation::with('institution:id,name')->where('status', 'pending_payment')->whereHas('request')->orderBy('dp_due_at')->get();
        $lewatProses = Reservation::with('institution:id,name', 'request')->where('status', 'waiting_approval')->whereHas('request')
            ->where('created_at', '<=', now()->subHours(ReservasiService::JAM_PROSES_PENGAJUAN))->orderBy('created_at')->get();

        return [
            self::refund($user),
            self::butir('pengajuan-instansi', ['tamu', 'formulir'], 'Pengajuan instansi menunggu persetujuan', Denyut::pengajuanMenunggu()->count(),
                'Periksa ketersediaan kamar, lalu setujui atau tolak', route('staf.pengajuan-instansi'), 'kuning'),
            // Pengajuan belum diputuskan lewat ReservasiService::JAM_PROSES_PENGAJUAN jam sejak dikirim (kamar belum ditahan)
            self::butir('pengajuan-lewat', ['tamu', 'jam'], 'Pengajuan instansi lewat '.ReservasiService::JAM_PROSES_PENGAJUAN.' jam', $lewatProses->count(),
                $lewatProses->isEmpty() ? 'Semua pengajuan diproses tepat waktu'
                    : $lewatProses->take(3)->map(fn (Reservation $r) => $r->reservation_code.' · '.($r->institution?->name ?? $r->instansiTulis() ?? 'Instansi').' · masuk '
                        .$r->request?->check_in_date?->translatedFormat('j M').' · '.Str::lcfirst(ReservasiService::teksLamaMenunggu($r)))->join('; ')
                    .($lewatProses->count() > 3 ? '; dan '.($lewatProses->count() - 3).' lainnya' : ''),
                route('staf.pengajuan-instansi'), 'merah'),
            self::butirBelumCheckIn(route('staf.reservasi', ['status' => 'checked_in'])),
            self::butir('instansi-uang-muka', ['tamu', 'dompet'], 'Instansi menunggu uang muka', $dpInstansi->count(),
                $dpInstansi->isEmpty() ? 'Tidak ada uang muka instansi yang ditunggu'
                    : $dpInstansi->take(3)->map(fn (Reservation $r) => $r->reservation_code.' · '.($r->institution?->name ?? 'Instansi').' · '
                        .FolioService::rp($r->dp_amount_required).' · batas '.$r->dp_due_at?->translatedFormat('j M H.i'))->join('; ')
                    .($dpInstansi->count() > 3 ? '; dan '.($dpInstansi->count() - 3).' lainnya' : ''),
                route('staf.pengajuan-instansi', ['tab' => 'diputuskan']), 'kuning'),
            // Kamar instansi yang ditetapkan saat persetujuan lalu masuk perbaikan (SaranKamar::barisPerluPengganti)
            $user->can('approve-reservations') ? self::butir('kamar-pengganti', ['tamu', 'kasur'], 'Kamar instansi perlu pengganti', ($pengganti = SaranKamar::barisPerluPengganti())->count(),
                $pengganti->isEmpty() ? 'Tidak ada kamar instansi yang sedang diperbaiki'
                    : $pengganti->take(3)->map(fn ($b) => 'Kamar '.$b->room?->room_number.' · '.$b->reservation->reservation_code.' ('
                        .SaranKamar::rentangPendek($b->check_in_date, $b->check_out_date).')')->join('; ')
                    .($pengganti->count() > 3 ? '; dan '.($pengganti->count() - 3).' lainnya' : ''),
                $pengganti->isEmpty() ? route('staf.pengajuan-instansi', ['tab' => 'diputuskan'])
                    : route('staf.reservasi.detail', ['kode' => $pengganti->first()->reservation->reservation_code, 'ganti' => $pengganti->first()->id]), 'merah') : null,
            $user->can('approve-halls') ? self::butir('pengajuan-aula', ['tamu', 'gedung'], 'Pengajuan aula menunggu persetujuan', $n = HallBooking::where('status', 'pending')->count(),
                $n ? HallBooking::where('status', 'pending')->where('created_at', '<=', now()->subHours(AulaService::JAM_PENGINGAT))->count().' menunggu lebih dari 24 jam (batas keputusan 3×24 jam)' : 'Tidak ada pengajuan aula',
                route('staf.aula-pemesanan'), 'kuning') : null,
            // Draft tagihan bulanan + nota jatuh tempo setelah check-out yang belum diterbitkan; hilang setelah diterbitkan/dibatalkan
            $user->can('manage-receivables') ? self::butirMenungguTerbit() : null,
            $user->can('manage-receivables') ? self::butir('pengingat', ['staf', 'keuangan'], 'Pengingat penagihan menunggu diperiksa',
                BillingReminder::where('reminder_stage', 'to_institution')->where('status', 'pending')->whereDate('scheduled_date', '<=', today())->count(),
                'Periksa isi pengingat sebelum dikirim ke instansi', route('staf.keuangan.pengingat'), 'kuning') : null,
            $user->can('manage-receivables') ? self::butir('piutang-lewat', ['staf', 'keuangan'], 'Piutang lewat jatuh tempo', $lewat->count(),
                $lewat->isNotEmpty() ? FolioService::rp($lewat->sum('sisa')).' belum dibayar' : 'Tidak ada tagihan yang lewat jatuh tempo',
                route('staf.keuangan.piutang'), 'merah') : null,
            $user->can('manage-receivables') ? self::butir('piutang-segera', ['staf', 'keuangan'], 'Piutang jatuh tempo 7 hari lagi', $segera->count(),
                $segera->isNotEmpty() ? FolioService::rp($segera->sum('sisa')).', terdekat '.$segera->min('jatuh_tempo')->translatedFormat('j M') : 'Tidak ada yang jatuh tempo minggu ini',
                route('staf.keuangan.piutang'), 'abu') : null,
            $user->can('manage-maintenance') ? self::butir('kerusakan', ['staf', 'maintenance'], 'Kerusakan belum dikerjakan', $n = (clone $kerusakan)->count(),
                $n ? (clone $kerusakan)->where('blocks_room', true)->count().' menahan kamar' : 'Tidak ada laporan baru', route('staf.maintenance.index'), 'kuning') : null,
            // Perbaikan jalur cepat oleh Front Office: biaya dan rincian dilengkapi Manager
            $user->can('manage-maintenance') ? self::butir('jalur-cepat', ['staf', 'maintenance'], 'Jalur cepat belum dilengkapi', MaintenanceRequest::jalurCepat()->whereNull('cost')->count(),
                'Lengkapi biaya dan rincian perbaikan', route('staf.maintenance.index', ['tab' => 'completed', 'jalur' => 'belum']), 'kuning') : null,
            // Istilah perawatan: "terlambat" dan "hari ini" ("jatuh tempo" hanya untuk tagihan)
            $user->can('manage-maintenance') ? self::butir('perawatan-lewat', ['staf', 'maintenance'], 'Perawatan terlambat', (clone $perawatan)->whereDate('next_due_date', '<', $hari)->count(),
                'Jadwal perawatan rutin sudah lewat', route('staf.maintenance.jadwal'), 'merah') : null,
            $user->can('manage-maintenance') ? self::butir('perawatan', ['staf', 'maintenance'], 'Perawatan rutin hari ini', (clone $perawatan)->whereDate('next_due_date', $hari)->count(),
                'Catat setelah unit dirawat', route('staf.maintenance.jadwal'), 'kuning') : null,
            $user->can('manage-cleaning-priority') ? self::butir('prioritas', ['staf', 'housekeeping'], 'Prioritas pembersihan perlu dihitung ulang', $hitungUlang,
                $batch ? 'Ada kamar kotor baru sejak perhitungan '.$batch->generated_at->format('H.i') : 'Belum dihitung hari ini',
                route('staf.housekeeping.prioritas'), 'kuning') : null,
            $user->can('manage-housekeeping') ? self::butir('ketersediaan', ['staf', 'pelanggan'], 'Ketersediaan staf Housekeeping belum diisi', max(0, $belumIsi),
                'Tandai yang libur atau berhalangan hari ini', route('staf.housekeeping.ketersediaan'), 'kuning') : null,
            // Pembagian otomatis tidak muat di beban staf mana pun: notifikasi merah untuk Manager
            $user->can('manage-housekeeping') ? (($penuh = PembagianOtomatis::belumTerbagi()) && $belumTerbagi
                ? self::butir('pembagian', ['staf', 'housekeeping'], 'Semua staf Housekeeping penuh', $belumTerbagi,
                    'Belum terbagi: kamar '.implode(', ', array_slice($penuh['kamar'], 0, 6)).' (pembagian otomatis '.$penuh['waktu'].'). Tugaskan manual di Pembagian Tugas',
                    route('staf.housekeeping.pembagian'), 'merah')
                : self::butir('pembagian', ['staf', 'housekeeping'], 'Kamar kotor belum dibagi ke staf', $belumTerbagi,
                    'Dibagi otomatis pukul 06.00 WITA dan saat ada kamar kotor baru', route('staf.housekeeping.pembagian'), 'kuning')) : null,
        ];
    }

    private function housekeeping(User $user): array
    {
        $hari = today()->toDateString();
        $tugas = $user->can('do-housekeeping-task') ? HousekeepingTask::with('room:id,room_number', 'item:id,priority_rank')
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereDate('task_date', $hari)->whereIn('status', HousekeepingTask::TERBUKA))
                ->orWhere(fn ($q) => $q->whereDate('task_date', '<', $hari)->where('status', 'in_progress')))
            ->whereHas('assignees', fn ($q) => $q->where('user_id', $user->id))->get()
            ->sortBy(fn ($t) => [$t->status === 'in_progress' ? 0 : 1, $t->item?->priority_rank ?? 999, $t->id])->values() : null;
        $berikut = $tugas?->first();
        $laundry = ServiceOrder::where('status', 'in_progress')->whereHas('items.service', fn ($q) => $q->where('category', 'laundry'));

        return [
            $tugas ? self::butir('tugas-saya', ['staf', 'housekeeping'], 'Tugas saya hari ini', $tugas->count(),
                $berikut ? ($berikut->status === 'in_progress' ? 'Sedang dikerjakan: ' : 'Berikutnya: ').'Kamar '.$berikut->room?->room_number : 'Belum ada tugas untuk Anda',
                route('staf.housekeeping.tugas-saya'), 'kuning') : null,
            $user->can('view-laundry') ? self::butir('laundry-proses', ['tamu', 'laundry'], 'Laundry sedang diproses', $laundry->count(),
                'Serahkan ke tamu setelah selesai', route('staf.laundry'), 'abu') : null,
        ];
    }

    private function fnb(User $user): array
    {
        if (! $user->can('view-fnb')) {
            return [];
        }
        $antre = PesananMakananService::diDapur()->whereIn('status', ['pending', 'in_progress'])->get();
        $terlambat = $antre->filter(fn ($o) => PesananMakananService::terlambat($o))->count();
        $terjadwal = PesananMakananService::terjadwal()->whereDate('order_date', today()->toDateString());
        $terdekat = (clone $terjadwal)->value('order_date');
        $acara = HallBooking::with('hall:id,name')->where('status', 'confirmed')
            ->where('start_at', '<', today()->addDay())->where('end_at', '>', today())->orderBy('start_at');
        $acaraPertama = (clone $acara)->first();

        return [
            self::butir('antrean', ['tamu', 'makanan'], 'Pesanan di antrean dapur', $antre->count(),
                $terlambat ? $terlambat.' pesanan terlambat' : 'Siapkan sesuai urutan masuk', route('staf.fnb.papan'), $terlambat ? 'merah' : 'kuning'),
            self::butir('terjadwal', ['tamu', 'jam'], 'Pesanan terjadwal hari ini', (clone $terjadwal)->count(),
                $terdekat ? 'Terdekat pukul '.Carbon::parse($terdekat)->format('H.i') : 'Tidak ada pesanan terjadwal lagi hari ini', route('staf.fnb.papan'), 'abu'),
            self::butir('menu-habis', ['tamu', 'makanan'], 'Menu ditandai habis', Service::menuKafe()->where('is_sold_out', true)->count(),
                'Buka lagi bila bahan sudah tersedia', route('staf.fnb.ketersediaan', ['saring' => 'habis']), 'abu'),
            $user->can('view-halls') ? self::butir('acara-aula', ['tamu', 'gedung'], 'Acara aula hari ini', (clone $acara)->count(),
                $acaraPertama ? 'Siapkan konsumsi: '.$acaraPertama->start_at->format('H.i').' · '.$acaraPertama->hall?->name.($acaraPertama->participant_count ? ', '.$acaraPertama->participant_count.' peserta' : '') : 'Tidak ada acara hari ini',
                route('staf.aula-pemesanan'), 'kuning') : null,
        ];
    }

    private function admin(): array
    {
        $tanpaFoto = fn ($daftar) => $daftar->filter(fn ($x) => ! collect(MasterController::daftarFoto($x->photos))->contains(fn ($f) => $f['url']))->count();

        return [
            self::butir('foto-tipe', ['staf', 'kamar'], 'Tipe kamar belum punya foto', $tanpaFoto(RoomType::all()),
                'Foto tampil di halaman Kamar tamu', route('staf.tipe-kamar.index'), 'abu'),
            self::butir('foto-aula', ['tamu', 'gedung'], 'Aula belum punya foto', $tanpaFoto(Hall::where('is_active', true)->get()),
                'Foto tampil di halaman Aula tamu', route('staf.aula.index'), 'abu'),
            self::butir('foto-menu', ['tamu', 'makanan'], 'Menu aktif belum punya foto', Service::menuKafe()->whereNull('photo')->count(),
                'Foto tampil di halaman Resto', route('staf.layanan.index'), 'abu'),
            self::butir('unit-pasang', ['staf', 'maintenance'], 'Unit fasilitas belum punya tanggal pasang', FacilityUnit::where('is_active', true)->whereNull('installed_at')->count(),
                'Dipakai untuk jadwal perawatan rutin', route('staf.unit-fasilitas.index'), 'abu'),
            self::butir('tanpa-peran', ['staf', 'akses'], 'Pengguna aktif tanpa peran', User::where('is_active', true)->whereDoesntHave('roles')->count(),
                'Akun ini tidak bisa membuka menu apa pun', route('staf.pengguna.index'), 'abu'),
            self::butir('tipe-kosong', ['staf', 'kamar'], 'Tipe kamar tanpa kamar aktif', RoomType::whereDoesntHave('rooms', fn ($q) => $q->where('is_active', true))->count(),
                'Tipe ini tidak bisa dipesan tamu', route('staf.tipe-kamar.index'), 'abu'),
        ];
    }

    /** Pengembalian dana yang menunggu (antrean Keuangan > Pembayaran); hanya untuk yang bisa memprosesnya (Manager). */
    private static function refund(User $user): ?array
    {
        if (! $user->can('process-refund')) {
            return null;
        }

        return self::butir('refund', ['tamu', 'dompet'], 'Perlu pengembalian dana', PembayaranMidtrans::jumlahPerluRefund($user),
            'Kembalikan dana tamu secara manual, lalu catat', route('staf.keuangan.pembayaran', ['tab' => 'refund']), 'kuning');
    }

    /** Tagihan instansi yang belum dikirim ke instansi karena menunggu Manager menekan Terbitkan. */
    private static function butirMenungguTerbit(): array
    {
        $draft = BillingStatement::where('status', 'draft')->count();
        $nota = PiutangService::notaMenungguTerbit()->count();
        $ket = collect([$draft ? $draft.' draft tagihan bulanan' : null, $nota ? $nota.' nota jatuh tempo setelah check-out' : null])->filter();

        return self::butir('tagihan-terbit', ['staf', 'keuangan'], 'Tagihan instansi menunggu diterbitkan', $draft + $nota,
            $ket->isEmpty() ? 'Semua tagihan instansi sudah diterbitkan' : $ket->join(' · ').'. Periksa, lalu Terbitkan dan kirim',
            route('staf.keuangan.tagihan-bulanan', $draft ? ['status' => 'draft'] : []), 'kuning');
    }

    /**
     * Datang sebagian: rombongan menginap yang kamarnya belum check-in sejak jam check-out H+1 (ReservasiService::
     * kamarBelumCheckIn). Pengingat saja; kamar tidak dilepas otomatis.
     */
    private static function butirBelumCheckIn(string $url): array
    {
        $daftar = ReservasiService::rombonganBelumLengkap();
        $kamar = $daftar->sum(fn (Reservation $r) => ReservasiService::kamarBelumCheckIn($r)->count());

        return self::butir('belum-check-in', ['tamu', 'kasur'], 'Kamar rombongan belum check-in', $kamar,
            $daftar->isEmpty() ? 'Semua kamar rombongan sudah check-in'
                : $daftar->take(3)->map(fn (Reservation $r) => $r->reservation_code.' · '.($b = ReservasiService::kamarBelumCheckIn($r))->count().' kamar belum ada tamunya ('
                    .$b->map(fn ($x) => ReservasiService::namaBaris($x))->join(', ').')')->join('; ')
                .($daftar->count() > 3 ? '; dan '.($daftar->count() - 3).' lainnya' : '').'. Tanyakan ke penanggung jawab: menyusul atau tidak jadi datang',
            $url, 'kuning');
    }

    /** Staf aktif: akun aktif dengan salah satu peran staf. */
    public static function stafAktif()
    {
        return User::where('is_active', true)->whereHas('roles', fn ($q) => $q->whereIn('code', Role::STAFF));
    }

    private static function butir(string $kunci, array $ikon, string $judul, int $angka, string $ket, string $url, string $tingkat): array
    {
        return ['kunci' => $kunci, 'ikon' => $ikon, 'judul' => $judul, 'angka' => $angka, 'ket' => $ket, 'url' => $url,
            'tingkat' => $tingkat, 'beres' => $angka === 0];
    }
}
