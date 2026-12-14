<?php

namespace App\Services\Laporan;

use App\Services\Keuangan\PiutangService;
use App\Services\Pelanggan\HitunganPelanggan;
use App\Services\Reservasi\ReservasiService;
use App\Support\SegmenPelanggan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pelanggan: tamu baru vs berulang (berulang = pernah menginap sebelum periode), B2B vs B2C (SegmenPelanggan),
 * peringkat pelanggan dan instansi (PeringkatPelanggan; aturan hitung HitunganPelanggan, sama dengan Daftar Pelanggan), asal pemesanan, status piutang instansi, dan daftar kunjungan
 * selesai dalam periode (pengganti halaman Riwayat Tamu, query sama: kunjunganSelesai()).
 */
class LaporanPelanggan
{
    use MenyusunDokumen;

    public function __construct(private LaporanPendapatan $pendapatan, private LaporanHunian $hunian, private PeringkatPelanggan $peringkat, private PiutangService $piutang) {}

    /**
     * Tamu yang menginap dalam periode, dihitung per pemilik (HitunganPelanggan): orang untuk reservasi pribadi, instansi
     * untuk reservasi atas nama instansi.
     *
     * @return array{tamu: int, baru: int, berulang: int}
     */
    public function tamu(Periode $p, ?Collection $malam = null): array
    {
        $pemilik = ($malam ?? $this->hunian->malamTerisi($p))->map(fn ($x) => PeringkatPelanggan::pemilik($x))->unique()->values();
        $berulang = self::jumlahBerulang($pemilik, $p->mulai);

        return ['tamu' => $pemilik->count(), 'baru' => $pemilik->count() - $berulang, 'berulang' => $berulang];
    }

    /**
     * Definisi tunggal tamu berulang: pemilik ("c:<id>" orang atau "i:<id>" instansi, HitunganPelanggan::sqlPemilikReservasi)
     * yang punya kamar menginap (checked_in, checked_out, moved) dengan tanggal masuk sebelum $mulai.
     */
    public static function jumlahBerulang(Collection $pemilik, CarbonInterface $mulai): int
    {
        return $pemilik->isEmpty() ? 0 : DB::table('reservations as r')->join('reservation_rooms as rr', 'rr.reservation_id', '=', 'r.id')
            ->whereIn('rr.status', ['checked_in', 'checked_out', 'moved'])->where('rr.check_in_date', '<', $mulai->toDateString())
            ->whereIn(DB::raw(HitunganPelanggan::sqlPemilikReservasi('r')), $pemilik->all())
            ->distinct()->count(DB::raw(HitunganPelanggan::sqlPemilikReservasi('r')));
    }

    /**
     * Kunjungan selesai (reservasi checked_out) yang tanggal masuknya dalam rentang, terbaru dulu: segmen per kunjungan
     * (SegmenPelanggan), kamar terakhir, malam (termasuk kamar lama yang dipindah), total nota yang tidak batal, dan layanan
     * tambahan (makanan, laundry, aula). Query sama dengan halaman Riwayat Tamu yang dihapus, jadi angkanya tidak berubah.
     */
    public static function kunjunganSelesai(CarbonInterface $dari, CarbonInterface $sampai): Collection
    {
        $kamar = DB::table('reservation_rooms')->whereIn('status', ['checked_out', 'moved'])->groupBy('reservation_id')
            ->selectRaw('reservation_id, MIN(check_in_date) AS masuk, MAX(check_out_date) AS keluar, SUM(DATEDIFF(check_out_date, check_in_date)) AS malam');
        $layanan = fn (string $kategori) => 'EXISTS (SELECT 1 FROM service_orders so JOIN reservation_rooms x ON x.id = so.reservation_room_id'
            .' JOIN service_order_items soi ON soi.service_order_id = so.id JOIN services s ON s.id = soi.service_id'
            ." WHERE x.reservation_id = r.id AND so.status <> 'cancelled' AND s.category = '{$kategori}')";

        return DB::table('reservations as r')->joinSub($kamar, 'k', 'k.reservation_id', '=', 'r.id')
            ->join('customers as c', 'c.id', '=', 'r.customer_id')
            ->leftJoin('institutions as i', 'i.id', '=', 'r.institution_id')
            ->where('r.status', 'checked_out')
            ->whereBetween('k.masuk', [$dari->toDateString(), $sampai->toDateString()])
            ->selectRaw('r.id, r.reservation_code, r.customer_id, c.full_name, i.name AS instansi, k.masuk, k.keluar, k.malam, '
                .SegmenPelanggan::ekspresiReservasi('r').' AS b2b, '
                ."(SELECT GROUP_CONCAT(DISTINCT rm.room_number ORDER BY rm.room_number SEPARATOR ', ') FROM reservation_rooms x JOIN rooms rm ON rm.id = x.room_id WHERE x.reservation_id = r.id AND x.status = 'checked_out') AS kamar, "
                ."(SELECT COALESCE(SUM(iv.total_amount), 0) FROM invoices iv WHERE iv.reservation_id = r.id AND iv.status <> 'cancelled') AS total_nota, "
                .$layanan('fnb').' AS makanan, '.$layanan('laundry').' AS laundry, '
                ."EXISTS (SELECT 1 FROM hall_bookings hb WHERE hb.reservation_id = r.id AND hb.status IN ('confirmed', 'completed')) AS aula")
            ->orderByDesc('k.masuk')->orderByDesc('r.id')->get();
    }

    /** Baris tabel Kunjungan selesai: tanggal, pelanggan, segmen, instansi, kamar, malam, total nota, layanan. */
    public static function barisKunjungan(object $k): array
    {
        $layanan = collect(['makanan' => 'Makanan', 'laundry' => 'Laundry', 'aula' => 'Aula'])->filter(fn ($l, $kolom) => (bool) $k->{$kolom})->join(', ');

        return [ReservasiService::rentang(CarbonImmutable::parse($k->masuk), CarbonImmutable::parse($k->keluar)), $k->full_name, $k->b2b ? 'B2B' : 'B2C', $k->instansi ?? '', $k->kamar ?? '',
            (int) $k->malam, (float) $k->total_nota, $layanan];
    }

    /** @return array{b2b: array{malam: int, pendapatan: float}, b2c: array{malam: int, pendapatan: float}} */
    public function segmen(Collection $potongan, Collection $malam): array
    {
        return collect(['b2b' => true, 'b2c' => false])->map(fn ($b2b) => [
            'malam' => $malam->where('b2b', $b2b)->count(),
            'pendapatan' => (float) $potongan->where('b2b', $b2b)->sum('nilai'),
        ])->all();
    }

    /** Tamu berulang / tamu menginap × 100 (0 bila tidak ada tamu). */
    public static function persenBerulang(array $tamu): float
    {
        return self::bagi($tamu['berulang'], $tamu['tamu']) * 100;
    }

    /** Pendapatan B2B / (B2B + B2C) × 100 (0 bila tidak ada pendapatan). */
    public static function porsiB2b(array $seg): float
    {
        return self::bagi((float) $seg['b2b']['pendapatan'], (float) $seg['b2b']['pendapatan'] + (float) $seg['b2c']['pendapatan']) * 100;
    }

    public function dokumen(Periode $p): array
    {
        $potongan = $this->pendapatan->potongan($p);
        $malam = $this->hunian->malamTerisi($p);
        $lalu = $p->sebelumnya();
        $potonganLalu = $this->pendapatan->potongan($lalu);
        $malamLalu = $this->hunian->malamTerisi($lalu);

        $tamu = $this->tamu($p, $malam);
        $tamuLalu = $this->tamu($lalu, $malamLalu);
        $seg = $this->segmen($potongan, $malam);
        $segLalu = $this->segmen($potonganLalu, $malamLalu);
        $asal = collect(SegmenPelanggan::ASAL)->map(fn ($label, $k) => [$label, $malam->where('asal', $k)->pluck('reservasi')->unique()->count(), $malam->where('asal', $k)->count()]);
        $terbuka = $this->piutang->tagihanTerbuka();
        $piutang = $this->piutang->ringkasan();

        return [
            'judul' => 'Laporan Pelanggan',
            'ringkasan' => [
                $this->kartu('Tamu menginap', $tamu['tamu'], $tamuLalu['tamu'], 'angka'),
                // Persen tamu yang pernah menginap sebelum periode ini; 0 bila tidak ada tamu
                $this->kartu('Tamu berulang', self::persenBerulang($tamu), self::persenBerulang($tamuLalu), 'persen',
                    $tamu['baru'].' baru · '.$tamu['berulang'].' berulang'),
                $this->kartu('Porsi instansi (B2B)', self::porsiB2b($seg), self::porsiB2b($segLalu), 'persen',
                    'B2B '.$this->rp($seg['b2b']['pendapatan']).' · B2C '.$this->rp($seg['b2c']['pendapatan'])),
                $this->kartu('Piutang instansi', $piutang['total'], null, 'rp', 'Lewat jatuh tempo '.$this->rp($piutang['lewat'])),
            ],
            'grafik' => [[
                'judul' => 'Malam kamar B2B dan B2C',
                'format' => 'angka',
                'label' => ['B2B (instansi)', 'B2C (perorangan)'],
                'seri' => [['nama' => 'Malam kamar', 'warna' => '#4E3423', 'nilai' => [$seg['b2b']['malam'], $seg['b2c']['malam']]]],
            ]],
            'tabel' => [
                [
                    // Orang (urusan pribadinya) dan instansi (sebagai satu pelanggan) dalam satu peringkat
                    'judul' => '10 pelanggan teratas',
                    'kolom' => [['Pelanggan', 'teks'], ['Segmen', 'teks'], ['Pendapatan', 'rp'], ['Reservasi menginap', 'angka'], ['Malam', 'angka']],
                    'baris' => $this->peringkat->gabungan($p, 10, $potongan, $malam)->map(fn ($x) => array_values($x))->all(),
                ],
                [
                    'judul' => '10 instansi teratas',
                    'kolom' => [['Instansi', 'teks'], ['Pendapatan', 'rp'], ['Reservasi menginap', 'angka'], ['Malam', 'angka']],
                    'baris' => $this->peringkat->instansi($p, 10, $potongan, $malam)->map(fn ($x) => array_values(Arr::except($x, 'id')))->all(),
                ],
                [
                    'judul' => 'Asal pemesanan',
                    'kolom' => [['Asal', 'teks'], ['Reservasi', 'angka'], ['Malam kamar', 'angka']],
                    'baris' => $asal->values()->all(),
                ],
                [
                    'judul' => 'Umur piutang instansi (saat ini)',
                    'kolom' => [['Umur', 'teks'], ['Tagihan', 'angka'], ['Sisa', 'rp']],
                    'baris' => collect(PiutangService::UMUR)->map(fn ($label, $k) => [$label, $terbuka->where('kelompok', $k)->count(), (float) $terbuka->where('kelompok', $k)->sum('sisa')])->values()->all(),
                    'total' => ['Total', $terbuka->count(), $piutang['total']],
                ],
                [
                    'judul' => 'Kunjungan selesai',
                    'kolom' => [['Tanggal', 'teks'], ['Pelanggan', 'teks'], ['Segmen', 'teks'], ['Instansi', 'teks'], ['Kamar', 'teks'],
                        ['Malam', 'angka'], ['Total nota', 'rp'], ['Layanan', 'teks']],
                    'baris' => ($kunjungan = self::kunjunganSelesai($p->mulai, $p->akhir))->map(fn ($k) => self::barisKunjungan($k))->all(),
                    'total' => ['Total ('.$kunjungan->count().' kunjungan)', '', '', '', '', (int) $kunjungan->sum('malam'), (float) $kunjungan->sum('total_nota'), ''],
                ],
            ],
            'catatan' => [
                'Pendapatan pelanggan memakai pendapatan diakui (baris nota dalam periode), sama dengan halaman Pendapatan.',
                'B2B = nota atau reservasi instansi; selain itu B2C. Piutang instansi menunjukkan keadaan saat ini, bukan periode.',
                'Reservasi dan nota pribadi dihitung ke orangnya, yang atas nama instansi dihitung ke instansinya (sama dengan Daftar Pelanggan); setiap reservasi dihitung satu kali.',
                'Kunjungan selesai = reservasi yang sudah check-out dengan tanggal masuk dalam periode; layanan = makanan, laundry, atau aula yang dipakai.',
            ],
        ];
    }
}
