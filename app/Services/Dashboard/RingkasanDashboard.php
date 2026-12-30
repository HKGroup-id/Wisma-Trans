<?php

namespace App\Services\Dashboard;

use App\Enums\RoomStatus;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\User;
use App\Services\Keuangan\PiutangService;
use App\Services\Keuangan\RekapKas;
use App\Services\Laporan\Format;
use App\Services\Laporan\LaporanHunian;
use App\Services\Laporan\LaporanPendapatan;
use App\Services\Laporan\Periode;
use App\Services\Reservasi\FolioService;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Kartu Dashboard Manager dan arus tamu hari ini (dipakai juga oleh DaftarKerja untuk butir Front Office). Tidak ada perhitungan baru: okupansi, ADR, dan pendapatan diambil dari
 * LaporanHunian dan LaporanPendapatan (preset Periode yang sama dengan halaman Laporan), piutang dari PiutangService,
 * kedatangan dari daftar Check-in (Reservation::menungguCheckIn), dan batas terlambat dari FolioService::batasKeluar,
 * sama dengan halaman Check-out.
 *
 * Kartu: label, nilai (teks siap tampil), ket, url, awas, dan opsional sebelum/format untuk ▲/▼ (Format::perubahan).
 */
class RingkasanDashboard
{
    /** Bagian "Bulan ini" di-cache, karena Dashboard memuat ulang tiap 60 detik. */
    public const MENIT_CACHE_BULAN = 5;

    public function __construct(private LaporanHunian $hunian, private LaporanPendapatan $pendapatan) {}

    public static function kunciBulan(?CarbonInterface $hari = null): string
    {
        return 'dashboard-bulan:'.($hari ?? today())->toDateString();
    }

    /** Dipanggil saat check-out dan saat pembayaran dicatat, supaya pendapatan bulan ini langsung berubah. */
    public static function lupakanBulan(): void
    {
        Cache::forget(self::kunciBulan());
    }

    /* ---------- Arus tamu hari ini (bersama untuk Manager dan FO) ---------- */

    /**
     * @return array{menunggu: Collection<int, Reservation>, dariKemarin: int, akanDatang: int,
     *     keberangkatan: Collection<int, ReservationRoom>, terlambat: Collection<int, ReservationRoom>, sudahMasuk: int, sudahKeluar: int}
     */
    public function arusHariIni(): array
    {
        $hari = today()->toDateString();
        $menunggu = Reservation::menungguCheckIn()->with(['rooms' => fn ($q) => $q->where('status', 'booked')])->get(['id', 'status']);
        $malamIni = fn (ReservationRoom $b) => $b->check_in_date->toDateString() <= $hari && $b->check_out_date->toDateString() > $hari;

        $menginap = ReservationRoom::where('status', 'checked_in')->whereDate('check_out_date', '<=', $hari)->get(['id', 'reservation_id', 'check_out_date']);
        $lewat = fn (ReservationRoom $b) => now()->gt(FolioService::batasKeluar($b));

        return [
            'menunggu' => $menunggu,
            // Dijadwalkan masuk hari sebelumnya dan belum datang: calon no_show yang perlu dihubungi
            'dariKemarin' => $menunggu->filter(fn ($r) => $r->rooms->filter($malamIni)->min(fn ($b) => $b->check_in_date->toDateString()) < $hari)->count(),
            'akanDatang' => $menunggu->sum(fn ($r) => $r->rooms->filter($malamIni)->count()),
            'keberangkatan' => $menginap->reject($lewat)->filter(fn ($b) => $b->check_out_date->toDateString() === $hari)->values(),
            'terlambat' => $menginap->filter($lewat)->values(),
            'sudahMasuk' => ReservationRoom::whereNull('moved_from_id')->whereDate('actual_check_in_at', $hari)->distinct()->count('reservation_id'),
            'sudahKeluar' => ReservationRoom::where('status', 'checked_out')->whereDate('actual_check_out_at', $hari)->count(),
        ];
    }

    /** "3 kamar (2 reservasi)": kartu menghitung kamar, halaman Check-out mengelompokkan per reservasi. */
    public static function kamarReservasi(Collection $baris): string
    {
        return $baris->count().' kamar ('.$baris->pluck('reservation_id')->unique()->count().' reservasi)';
    }

    /* ---------- Manager ---------- */

    /** @return array{hariIni: list<array>, bulanIni: list<array>} */
    /** $user: penyaring transaksi seperti Rekap Kas; null untuk semua transaksi (Dashboard Admin, baca saja). */
    public function manager(?User $user = null): array
    {
        return [
            'hariIni' => [...$this->hariIni(), $this->transaksiHariIni($user)],
            'bulanIni' => Cache::remember(self::kunciBulan(), now()->addMinutes(self::MENIT_CACHE_BULAN), fn () => $this->bulanIni()),
        ];
    }

    /** @return list<array> */
    public function hariIni(): array
    {
        $p = Periode::buat('hari-ini');
        $h = $this->hunian->ringkas($p);
        $a = $this->arusHariIni();
        $proyeksi = $h['tersedia'] > 0 ? ($h['terisi'] + $a['akanDatang']) / $h['tersedia'] * 100 : 0.0;
        $hunian = route('staf.laporan.hunian', $p->query());
        $operasional = route('staf.laporan.operasional', $p->query());
        $menginap = ReservationRoom::where('status', 'checked_in');
        $reservasi = Reservation::where('status', 'checked_in')->count();
        $kamar = (clone $menginap)->count();

        // 'angka': bilangan yang sama dengan teks nilai/ket, untuk tampilan ringkas (kartu Operasional Admin)
        return [
            ['label' => 'Tamu menginap', 'nilai' => $reservasi.' reservasi',
                'ket' => $kamar.' kamar', 'url' => $hunian, 'awas' => false, 'kunci' => 'tamu', 'angka' => ['reservasi' => $reservasi, 'kamar' => $kamar]],
            ['label' => 'Kamar terisi malam ini', 'nilai' => $h['terisi'].' / '.$h['tersedia'],
                'ket' => $h['terisi'].' terisi · +'.$a['akanDatang'].' akan datang', 'url' => $hunian, 'awas' => false, 'kunci' => 'terisi',
                'angka' => ['terisi' => $h['terisi'], 'tersedia' => $h['tersedia'], 'akanDatang' => $a['akanDatang']]],
            ['label' => 'Okupansi malam ini', 'nilai' => self::persen($h['okupansi']),
                'ket' => self::persen($h['okupansi']).' · '.self::persen($proyeksi).' bila semua datang', 'url' => $hunian, 'awas' => false, 'kunci' => 'okupansi',
                'angka' => ['proyeksi' => self::persen($proyeksi)]],
            ['label' => 'Kedatangan hari ini', 'nilai' => $a['sudahMasuk'].' sudah check-in',
                'ket' => $a['menunggu']->count().' reservasi belum check-in', 'url' => $operasional, 'awas' => false, 'kunci' => 'kedatangan',
                'angka' => ['sudah' => $a['sudahMasuk'], 'belum' => $a['menunggu']->count()]],
            ['label' => 'Keberangkatan hari ini', 'nilai' => $a['sudahKeluar'].' kamar sudah keluar',
                'ket' => $a['keberangkatan']->count().' kamar lagi · '.$a['terlambat']->count().' terlambat', 'url' => $operasional, 'awas' => false, 'kunci' => 'keberangkatan',
                'angka' => ['sudah' => $a['sudahKeluar'], 'lagi' => $a['keberangkatan']->count(), 'terlambat' => $a['terlambat']->count()]],
        ];
    }

    /**
     * Kartu "Uang masuk hari ini": jumlah dan total pembayaran berhasil hari ini. Angkanya dari RekapKas, sama dengan
     * Keuangan › Pembayaran. 'rincian' = teks per metode (Tunai, VA, QRIS, lalu metode lain; kartu Operasional Admin);
     * 'kelompok' = tiga kelompok Dashboard Manager menurut DetailBayar::kelompok: Tunai (cash), Midtrans online (kanal
     * online), dan Langsung (semua pembayaran manual selain tunai), masing-masing nominal masuk, jumlah pembayaran
     * masuk, dan porsi; Langsung dengan rincian Transfer, QRIS meja, EDC (debit + kredit), dan Lainnya bila ada metode
     * manual lain. Ketiga nominal berjumlah sama dengan total masuk.
     */
    public function transaksiHariIni(?User $user): array
    {
        $rekap = RekapKas::untuk(today(), $user);
        $singkat = ['cash' => 'Tunai', 'virtual_account' => 'VA', 'qris' => 'QRIS'];
        $masuk = collect($rekap['metode'])->map(fn ($m) => $m['masuk']);
        $rincian = collect($singkat)->map(fn ($label, $k) => $label.' '.FolioService::rp($masuk[$k] ?? 0))
            ->merge($masuk->except(array_keys($singkat))->filter()->map(fn ($n, $k) => (Payment::METHODS[$k] ?? $k).' '.FolioService::rp($n)))
            ->values()->all();

        $k = $rekap['kelompok'];
        $isi = fn (array $kunci) => ['nominal' => (float) collect($kunci)->sum(fn ($x) => $k[$x]['masuk'] ?? 0),
            'jumlah' => (int) collect($kunci)->sum(fn ($x) => $k[$x]['jumlahMasuk'] ?? 0)];
        $sub = [
            'Transfer' => $isi(['bank_transfer']),
            'QRIS meja' => $isi(['qris']),
            'EDC' => $isi(['debit_card', 'credit_card']),
        ];
        // Metode manual di luar DetailBayar::KELOMPOK (mis. virtual account dicatat manual) ikut Langsung
        $tercatat = collect($k)->sum('masuk');
        $lain = ['nominal' => max(0.0, $rekap['masuk'] - $tercatat), 'jumlah' => max(0, $rekap['jumlahMasuk'] - (int) collect($k)->sum('jumlahMasuk'))];
        if ($lain['nominal'] > 0 || $lain['jumlah'] > 0) {
            $sub['Lainnya'] = $lain;
        }
        $porsi = fn (float $n) => $rekap['masuk'] > 0 ? (int) round($n / $rekap['masuk'] * 100) : 0;
        $kelompok = [
            'tunai' => ['label' => 'Tunai', 'ket' => 'Diterima di kasir', ...$isi(['cash'])],
            'midtrans' => ['label' => 'Midtrans online', 'ket' => 'VA, QRIS, kartu online', ...$isi(['midtrans'])],
            'langsung' => ['label' => 'Langsung', 'ket' => 'Transfer, QRIS meja, EDC',
                'nominal' => (float) collect($sub)->sum('nominal'), 'jumlah' => (int) collect($sub)->sum('jumlah'), 'rincian' => $sub],
        ];
        foreach ($kelompok as $kunci => $g) {
            $kelompok[$kunci]['porsi'] = $porsi($g['nominal']);
        }

        return ['label' => 'Uang masuk hari ini', 'nilai' => FolioService::rp($rekap['masuk']), 'ket' => $rekap['jumlahMasuk'].' pembayaran berhasil',
            'rincian' => $rincian, 'kelompok' => $kelompok, 'total' => $rekap['masuk'], 'jumlah' => $rekap['jumlahMasuk'], 'refund' => $rekap['refund'],
            'bersih' => $rekap['bersih'], 'url' => route('staf.keuangan.pembayaran', ['tanggal' => today()->toDateString()]), 'awas' => false, 'kunci' => 'transaksi'];
    }

    /**
     * Kartu "Kamar hari ini" Dashboard Manager: terisi malam ini dan okupansi (LaporanHunian, sama dengan kartu
     * "Kamar terisi"), jumlah kamar aktif per status (RoomStatus) untuk batang dan legenda, proyeksi bila semua tamu
     * hari ini datang, kamar lewat jam check-out, dan tamu menginap (reservasi dan kamar).
     *
     * @return array{terisi: int, tersedia: int, okupansi: float, kotor: int, kotorKosong: int, dibersihkan: int, siap: int,
     *     akanDatang: int, proyeksi: string, terlambat: int, tamu: array{reservasi: int, kamar: int}}
     */
    public function kamarHariIni(): array
    {
        $h = $this->hunian->ringkas(Periode::buat('hari-ini'));
        $a = $this->arusHariIni();
        $status = Room::active()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);
        $n = fn (RoomStatus ...$s) => collect($s)->sum(fn (RoomStatus $x) => $status[$x->value] ?? 0);

        return [
            'terisi' => $h['terisi'],
            'tersedia' => $h['tersedia'],
            'okupansi' => $h['okupansi'],
            'kotor' => $n(RoomStatus::VacantDirty, RoomStatus::OccupiedDirty),
            'kotorKosong' => $n(RoomStatus::VacantDirty),
            'dibersihkan' => $n(RoomStatus::Cleaning),
            'siap' => $n(RoomStatus::Available),
            'akanDatang' => $a['akanDatang'],
            'proyeksi' => self::persen($h['tersedia'] > 0 ? ($h['terisi'] + $a['akanDatang']) / $h['tersedia'] * 100 : 0.0),
            'terlambat' => $a['terlambat']->count(),
            'tamu' => ['reservasi' => Reservation::where('status', 'checked_in')->count(), 'kamar' => ReservationRoom::where('status', 'checked_in')->count()],
        ];
    }

    /** Dari tanggal 1 sampai hari ini, dibanding tanggal yang sama bulan lalu (Periode::sebelumnya). @return list<array> */
    public function bulanIni(): array
    {
        $p = Periode::buat('bulan-ini');
        $lalu = $p->sebelumnya();
        $uang = $this->pendapatan->diakui($p)['kategori'];
        $uangLalu = $this->pendapatan->diakui($lalu)['kategori'];
        $h = $this->hunian->ringkas($p);
        $hLalu = $this->hunian->ringkas($lalu);
        $kePendapatan = route('staf.laporan.pendapatan', $p->query());
        $keHunian = route('staf.laporan.hunian', $p->query());
        $kartu = fn (string $label, float $nilai, float $sebelum, string $format, string $url) => [
            'label' => $label, 'nilai' => $nilai, 'sebelum' => $sebelum, 'format' => $format, 'url' => $url, 'awas' => false];

        return [
            $kartu('Pendapatan kamar', $uang['kamar'], $uangLalu['kamar'], 'rp', $kePendapatan),
            $kartu('Pendapatan F&B', $uang['fnb'], $uangLalu['fnb'], 'rp', $kePendapatan),
            $kartu('Pendapatan laundry', $uang['laundry'], $uangLalu['laundry'], 'rp', $kePendapatan),
            $kartu('Okupansi rata-rata', $h['okupansi'], $hLalu['okupansi'], 'persen', $keHunian),
            $kartu('ADR', $h['adr'], $hLalu['adr'], 'rp', $keHunian),
        ];
    }

    /** Format persen yang sama dengan halaman Laporan (satu desimal). */
    private static function persen(float $n): string
    {
        return Format::tampil($n, 'persen');
    }
}
