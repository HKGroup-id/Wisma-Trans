<?php

namespace App\Services\Laporan;

use App\Models\Room;
use App\Services\Pelanggan\HitunganPelanggan;
use App\Support\SegmenPelanggan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Grafik pertumbuhan halaman Laporan untuk periode terpilih, satu grafik paling berdampak per laporan (Pelanggan dua):
 * Pendapatan per kategori, Okupansi, Tamu baru dan berulang + Malam kamar B2B/B2C, Pesanan F&B dan laundry. Angka
 * lain lewat kartu ringkasan dan tabel. Semua angka dihitung dengan query agregat
 * per bucket waktu (Periode::ekspresiBucket: harian ≤ 31 hari, mingguan ≤ 92 hari, bulanan di atasnya); tidak ada baris
 * mentah yang dimuat. Setiap grafik membawa angka total periode dan perubahannya terhadap periode sebelumnya dengan
 * panjang yang sama (Periode::pembandingSamaPanjang).
 *
 * Bentuk satu grafik (dipakai komponen x-grafik-pertumbuhan):
 *   kunci, judul, jenis (garis|batang|tumpuk), format (angka|rp|persen|desimal), label[], seri[{nama, warna, nilai[]}],
 *   total{label, nilai, sebelum, format}, pembanding (label periode), granularitas, keterangan, berjalan (jumlah titik yang
 *   sudah berjalan; sesudahnya nilai null), sebagian (indeks bucket mingguan/bulanan yang memuat hari ini, atau null).
 */
class GrafikPertumbuhan
{
    /**
     * Warna seri kategorikal, urutan tetap (lolos pemeriksa palet dataviz: CVD, normal-vision, lightness, chroma).
     * Kontras sebagian di bawah 3:1 terhadap latar, jadi setiap grafik punya tabel data.
     */
    public const WARNA = ['#B5714A', '#2a78d6', '#1baf7a', '#eda100', '#e87ba4', '#6250d6'];

    /** Kategori pendapatan kas (urutan warna tetap). */
    public const KATEGORI = ['kamar' => 'Kamar', 'fnb' => 'F&B', 'laundry' => 'Laundry', 'aula' => 'Aula', 'lainnya' => 'Lainnya'];

    public const TAB = ['pelanggan' => 'pelanggan', 'pendapatan' => 'keuangan', 'keuangan' => 'keuangan', 'hunian' => 'hunian', 'operasional' => 'layanan', 'layanan' => 'layanan'];

    private const STATUS_MENGINAP = "'checked_in','checked_out','moved'";

    /** @return list<array> grafik untuk satu tab Laporan (nama rute laporan atau nama tab) */
    public function untuk(string $tab, Periode $p): array
    {
        return match (self::TAB[$tab] ?? '') {
            'pelanggan' => $this->pelanggan($p),
            'keuangan' => $this->keuangan($p),
            'hunian' => $this->hunian($p),
            'layanan' => $this->layanan($p),
            default => [],
        };
    }

    /* ---------- Pelanggan ---------- */

    /** @return list<array> */
    public function pelanggan(Periode $p): array
    {
        $lalu = $p->pembandingSamaPanjang();
        [$tamu, $total, $totalLalu] = [$this->tamu($p), $this->jumlahTamu($p), $this->jumlahTamu($lalu)];
        [$malam, $malamLalu] = [$this->malamSegmen($p), $this->malamSegmen($lalu)];
        [$b2b, $b2bLalu, $semuaMalam] = [self::jumlah($malam, 'b2b'), self::jumlah($malamLalu, 'b2b'), self::jumlahSemua($malam)];
        $persen = fn (float $bagian, float $semua) => ($semua > 0 ? number_format($bagian / $semua * 100, 0, ',', '.') : '0').'%';

        return [
            $this->grafik('pelanggan-kunjungan', 'Tamu baru dan tamu berulang', 'tumpuk', 'angka', $p, $lalu,
                [['Tamu baru', 'baru'], ['Tamu berulang', 'berulang']], $tamu,
                ['Tamu', $total['tamu'], $totalLalu['tamu'], 'angka', $persen($total['berulang'], $total['tamu']).' tamu berulang'],
                'Tamu = pelanggan yang menginap, dihitung sekali per periode. Reservasi pribadi dihitung ke orangnya, reservasi instansi ke instansinya. Tamu baru = belum pernah menginap sebelumnya; berulang = pernah.'),
            $this->grafik('pelanggan-segmen', 'Malam kamar B2B dan B2C', 'tumpuk', 'angka', $p, $lalu,
                [['B2B (instansi)', 'b2b'], ['B2C (perorangan)', 'b2c']], $malam,
                ['Malam kamar B2B', $b2b, $b2bLalu, 'angka', $persen($b2b, $semuaMalam).' dari semua malam kamar'],
                'Malam kamar = jumlah kamar × jumlah malam menginap. B2B = reservasi instansi atau dari pengajuan instansi; selain itu B2C.'),
        ];
    }

    /**
     * Kunjungan: satu reservasi yang punya kamar menginap (checked_in, checked_out, moved) dengan tanggal masuk (check-in
     * paling awal reservasi itu) di periode.
     */
    private function kunjunganDalam(Periode $p): Builder
    {
        return DB::table('reservations as r')->join('reservation_rooms as rr', 'rr.reservation_id', '=', 'r.id')
            ->whereRaw('rr.status IN ('.self::STATUS_MENGINAP.')')
            ->groupBy('r.id', 'r.customer_id')
            ->havingRaw('MIN(rr.check_in_date) BETWEEN ? AND ?', [$p->mulai->toDateString(), $p->akhir->toDateString()])
            ->selectRaw('r.id, r.customer_id, MAX('.HitunganPelanggan::sqlPemilikReservasi('r').') AS pemilik, MIN(rr.check_in_date) AS masuk');
    }

    /** 1 bila pemilik v.pemilik (orang atau instansi, HitunganPelanggan) pernah menginap sebelum v.masuk, selain itu 0 (ekspresi SQL). */
    private static function pernahMenginap(): string
    {
        return 'CASE WHEN EXISTS (SELECT 1 FROM reservations r2 JOIN reservation_rooms rr2 ON rr2.reservation_id = r2.id
            WHERE ('.HitunganPelanggan::sqlPemilikReservasi('r2').') = v.pemilik AND rr2.status IN ('.self::STATUS_MENGINAP.') AND rr2.check_in_date < v.masuk) THEN 1 ELSE 0 END';
    }

    /**
     * Tamu per bucket: pelanggan berbeda yang masuk menginap di bucket itu (datang dua kali di bucket yang sama dihitung
     * satu). Baru = belum pernah menginap sebelum kedatangan pertamanya di bucket itu; berulang = pernah.
     *
     * @return array<string, array{tamu: int, baru: int, berulang: int}>
     */
    public function tamu(Periode $p): array
    {
        $perTamu = DB::query()->fromSub($this->kunjunganDalam($p), 'k')
            ->selectRaw('k.pemilik, '.$p->ekspresiBucket('k.masuk').' AS b, MIN(k.masuk) AS masuk')
            ->groupBy('k.pemilik', 'b');
        $baris = DB::query()->fromSub($perTamu, 'v')
            ->selectRaw('v.b, COUNT(*) AS tamu, SUM('.self::pernahMenginap().') AS berulang')
            ->groupBy('v.b')->get();

        return $baris->mapWithKeys(fn ($x) => [$x->b => [
            'tamu' => (int) $x->tamu, 'berulang' => (int) $x->berulang, 'baru' => (int) $x->tamu - (int) $x->berulang,
        ]])->all();
    }

    /**
     * Tamu selama seluruh periode: COUNT DISTINCT pelanggan (bukan menjumlahkan bucket, supaya tidak dobel).
     * Berulang = pernah menginap sebelum kedatangan pertamanya di periode.
     *
     * @return array{tamu: int, berulang: int}
     */
    public function jumlahTamu(Periode $p): array
    {
        $perTamu = DB::query()->fromSub($this->kunjunganDalam($p), 'k')->selectRaw('k.pemilik, MIN(k.masuk) AS masuk')->groupBy('k.pemilik');
        $x = DB::query()->fromSub($perTamu, 'v')
            ->selectRaw('COUNT(DISTINCT v.pemilik) AS tamu, COALESCE(SUM('.self::pernahMenginap().'), 0) AS berulang')->first();

        return ['tamu' => (int) $x->tamu, 'berulang' => (int) $x->berulang];
    }

    /**
     * Malam kamar per bucket dipisah segmen (SegmenPelanggan::ekspresiReservasi), dari kalender malam yang sama dengan
     * malam() (Laporan Hunian), jadi B2B + B2C = malam terjual pada periode yang sama.
     *
     * @return array<string, array{b2b: int, b2c: int}>
     */
    public function malamSegmen(Periode $p): array
    {
        $hasil = [];
        foreach ($this->kalenderMalam($p, true) as $x) {
            $hasil[$x->b] = ($hasil[$x->b] ?? ['b2b' => 0, 'b2c' => 0]);
            $hasil[$x->b][(int) $x->b2b ? 'b2b' : 'b2c'] += (int) $x->malam;
        }

        return $hasil;
    }

    /* ---------- Keuangan ---------- */

    /** @return list<array> */
    public function keuangan(Periode $p): array
    {
        $lalu = $p->pembandingSamaPanjang();
        [$kas, $kasLalu] = [$this->pendapatanKas($p), $this->pendapatanKas($lalu)];

        return [
            $this->grafik('keuangan-kategori', 'Pendapatan per kategori', 'tumpuk', 'rp', $p, $lalu,
                collect(self::KATEGORI)->map(fn ($l, $k) => [$l, $k])->values()->all(), $kas,
                ['Pendapatan (kas)', self::jumlahSemua($kas), self::jumlahSemua($kasLalu), 'rp'],
                'Cash basis: pembayaran berhasil menurut tanggal bayar, dikurangi pengembalian dana. Pembayaran satu nota dibagi ke kategori sesuai porsi baris notanya; pembayaran tagihan bulanan sesuai porsi nota-nota di dalamnya.'),
        ];
    }

    /**
     * Pendapatan kas per kategori per bucket.
     *
     * @return array<string, array<string, float>> bucket => kategori => rupiah
     */
    public function pendapatanKas(Periode $p): array
    {
        [$dari, $sampai] = [$p->mulai->startOfDay()->toDateTimeString(), $p->akhir->endOfDay()->toDateTimeString()];
        $kat = "CASE it.item_type WHEN 'room' THEN 'kamar' WHEN 'fnb' THEN 'fnb' WHEN 'laundry' THEN 'laundry' WHEN 'hall' THEN 'aula' ELSE 'lainnya' END";
        $bertanda = "CASE WHEN p.transaction_type = 'refund' THEN -p.amount ELSE p.amount END";
        $bayar = "SELECT %s FROM payments WHERE status = 'success' AND paid_at BETWEEN ? AND ? AND %s IS NOT NULL";

        // Porsi kategori setiap nota yang dibayar dalam periode
        $porsiNota = "SELECT it.invoice_id AS ref, {$kat} AS kat, SUM(it.subtotal) / t.total AS porsi
            FROM invoice_items it JOIN (SELECT invoice_id, SUM(subtotal) AS total FROM invoice_items
                WHERE invoice_id IN (".sprintf($bayar, 'invoice_id', 'invoice_id').') GROUP BY invoice_id HAVING SUM(subtotal) <> 0) t ON t.invoice_id = it.invoice_id
            GROUP BY it.invoice_id, kat, t.total';
        $nota = DB::select('SELECT x.b, x.kat, SUM(x.nilai) AS nilai FROM (SELECT '.$p->ekspresiBucket('p.paid_at')." AS b,
                COALESCE(por.kat, CASE i.invoice_type WHEN 'stay' THEN 'kamar' WHEN 'hall' THEN 'aula' ELSE 'lainnya' END) AS kat,
                ({$bertanda}) * COALESCE(por.porsi, 1) AS nilai
            FROM payments p JOIN invoices i ON i.id = p.invoice_id LEFT JOIN ({$porsiNota}) por ON por.ref = p.invoice_id
            WHERE p.status = 'success' AND p.paid_at BETWEEN ? AND ? AND p.billing_statement_id IS NULL) x
            GROUP BY x.b, x.kat", [$dari, $sampai, $dari, $sampai]);

        // Porsi kategori setiap tagihan bulanan: gabungan baris nota-nota di dalamnya
        $porsiTagihan = "SELECT i.billing_statement_id AS ref, {$kat} AS kat, SUM(it.subtotal) / t.total AS porsi
            FROM invoice_items it JOIN invoices i ON i.id = it.invoice_id
            JOIN (SELECT i2.billing_statement_id, SUM(it2.subtotal) AS total FROM invoice_items it2 JOIN invoices i2 ON i2.id = it2.invoice_id
                WHERE i2.billing_statement_id IN (".sprintf($bayar, 'billing_statement_id', 'billing_statement_id').') GROUP BY i2.billing_statement_id HAVING SUM(it2.subtotal) <> 0) t
                ON t.billing_statement_id = i.billing_statement_id
            GROUP BY i.billing_statement_id, kat, t.total';
        $tagihan = DB::select('SELECT x.b, x.kat, SUM(x.nilai) AS nilai FROM (SELECT '.$p->ekspresiBucket('p.paid_at')." AS b,
                COALESCE(por.kat, 'lainnya') AS kat, ({$bertanda}) * COALESCE(por.porsi, 1) AS nilai
            FROM payments p LEFT JOIN ({$porsiTagihan}) por ON por.ref = p.billing_statement_id
            WHERE p.status = 'success' AND p.paid_at BETWEEN ? AND ? AND p.billing_statement_id IS NOT NULL) x
            GROUP BY x.b, x.kat", [$dari, $sampai, $dari, $sampai]);

        $hasil = [];
        foreach ([...$nota, ...$tagihan] as $x) {
            $hasil[$x->b][$x->kat] = ($hasil[$x->b][$x->kat] ?? 0.0) + (float) $x->nilai;
        }

        return $hasil;
    }

    /** @return array<string, float> kategori => total periode */
    public function pendapatanKasPerKategori(Periode $p): array
    {
        $data = $this->pendapatanKas($p);

        return collect(self::KATEGORI)->map(fn ($l, $k) => round(array_sum(array_column($data, $k)), 2))->all();
    }

    /* ---------- Hunian ---------- */

    /** @return list<array> */
    public function hunian(Periode $p): array
    {
        $lalu = $p->pembandingSamaPanjang();
        [$ini, $sebelum] = [$this->malam($p), $this->malam($lalu)];
        $tot = fn (array $d) => ['malam' => self::jumlah($d, 'malam'), 'tersedia' => self::jumlah($d, 'tersedia')];
        [$a, $b] = [$tot($ini), $tot($sebelum)];
        $okupansi = fn ($t) => $t['tersedia'] > 0 ? $t['malam'] / $t['tersedia'] * 100 : 0.0;

        return [
            $this->grafik('hunian-okupansi', 'Okupansi', 'garis', 'persen', $p, $lalu, [['Okupansi', 'okupansi']], $ini,
                ['Okupansi rata-rata', $okupansi($a), $okupansi($b), 'persen'],
                'Malam kamar terisi (check-in, check-out, pindah) dibagi malam kamar aktif.'),
        ];
    }

    /**
     * Malam terisi per bucket lewat kalender rekursif di SQL (satu baris per tanggal), tanpa memuat baris reservasi.
     *
     * @return array<string, array{malam: int, nilai: float, tersedia: int, okupansi: float, adr: float}>
     */
    public function malam(Periode $p): array
    {
        $kamar = Room::active()->count();
        $ada = collect($this->kalenderMalam($p))->keyBy('b');

        $hasil = [];
        foreach ($p->bucket() as $k => $b) {
            $m = (int) ($ada[$k]->malam ?? 0);
            $n = (float) ($ada[$k]->nilai ?? 0);
            $sedia = $kamar * $b['hari'];
            $hasil[$k] = ['malam' => $m, 'nilai' => $n, 'tersedia' => $sedia, 'okupansi' => $sedia > 0 ? $m / $sedia * 100 : 0.0, 'adr' => $m > 0 ? $n / $m : 0.0];
        }

        return $hasil;
    }

    /**
     * Satu-satunya rumus malam kamar terisi: kalender rekursif di SQL (satu baris per tanggal) digabung ke baris kamar
     * menginap yang malamnya jatuh di tanggal itu. Dipakai malam() (Hunian) dan malamSegmen() (Pelanggan, $perSegmen).
     *
     * @return list<object>
     */
    private function kalenderMalam(Periode $p, bool $perSegmen = false): array
    {
        $malam = 'DATEDIFF(rr.check_out_date, rr.check_in_date)';
        $kotor = "rr.price_per_night * {$malam}";
        $perMalam = "(({$kotor}) - CASE rr.discount_type WHEN 'percent' THEN ROUND(({$kotor}) * rr.discount_value / 100)
            WHEN 'amount' THEN LEAST({$kotor}, rr.discount_value) ELSE 0 END) / {$malam}";
        $segmen = $perSegmen ? ', '.SegmenPelanggan::ekspresiReservasi('r').' AS b2b' : '';
        $gabung = $perSegmen ? 'JOIN reservations r ON r.id = rr.reservation_id' : '';

        return DB::select('WITH RECURSIVE kal (d) AS (SELECT CAST(? AS DATE) UNION ALL SELECT d + INTERVAL 1 DAY FROM kal WHERE d < ?)
            SELECT '.$p->ekspresiBucket('kal.d')." AS b{$segmen}, COUNT(*) AS malam, SUM({$perMalam}) AS nilai
            FROM kal JOIN reservation_rooms rr ON rr.check_in_date <= kal.d AND rr.check_out_date > kal.d AND rr.status IN (".self::STATUS_MENGINAP.")
            {$gabung}
            GROUP BY b".($perSegmen ? ', b2b' : ''), [$p->mulai->toDateString(), $p->akhir->toDateString()]);
    }

    /* ---------- Layanan ---------- */

    /** @return list<array> */
    public function layanan(Periode $p): array
    {
        $lalu = $p->pembandingSamaPanjang();
        [$ini, $sebelum] = [$this->pesanan($p), $this->pesanan($lalu)];

        return [
            $this->grafik('layanan-pesanan', 'Pesanan F&B dan laundry', 'batang', 'angka', $p, $lalu,
                [['Pesanan F&B', 'fnb'], ['Pesanan laundry', 'laundry']], $ini,
                ['Pesanan', self::jumlahSemua($ini), self::jumlahSemua($sebelum), 'angka'],
                'Pesanan F&B dan laundry yang tidak dibatalkan, menurut tanggal pesan.'),
        ];
    }

    /** @return array<string, array{fnb: int, laundry: int}> pesanan yang tidak dibatalkan per bucket */
    public function pesanan(Periode $p): array
    {
        $baris = DB::table('service_orders as so')->join('service_order_items as soi', 'soi.service_order_id', '=', 'so.id')
            ->join('services as s', 's.id', '=', 'soi.service_id')
            ->whereIn('s.category', ['fnb', 'laundry'])->where('so.status', '!=', 'cancelled')
            ->whereBetween('so.order_date', [$p->mulai->startOfDay(), $p->akhir->endOfDay()])
            ->selectRaw($p->ekspresiBucket('so.order_date')." AS b,
                COUNT(DISTINCT CASE WHEN s.category = 'fnb' THEN so.id END) AS fnb,
                COUNT(DISTINCT CASE WHEN s.category = 'laundry' THEN so.id END) AS laundry")
            ->groupBy('b')->get();

        return $baris->mapWithKeys(fn ($x) => [$x->b => ['fnb' => (int) $x->fnb, 'laundry' => (int) $x->laundry]])->all();
    }

    /* ---------- Penyusun ---------- */

    /**
     * @param  list<array{0: string, 1: string}>  $seri  [nama, kolom data]; warna mengikuti urutan (tetap per entitas)
     * @param  array<string, array<string, float|int>>  $data  bucket => kolom => nilai
     * @param  array{0: string, 1: float|int, 2: float|int, 3: string, 4?: string}  $total  [label, nilai, sebelum, format, catatan]
     */
    private function grafik(string $kunci, string $judul, string $jenis, string $format, Periode $p, Periode $lalu, array $seri, array $data, array $total, string $keterangan): array
    {
        $bucket = $p->bucket();
        // Titik yang belum berjalan (bucket mulai sesudah hari ini, zona waktu aplikasi) dikirim null, supaya grafik
        // membedakannya dari 0 sungguhan. Total, rata-rata, dan perubahan tetap dari $data dan $total seperti biasa.
        $hariIni = CarbonImmutable::today();
        $berjalan = count(array_filter(array_keys($bucket), fn ($k) => $k <= $hariIni->toDateString()));
        // Bucket mingguan/bulanan yang memuat hari ini belum lengkap (batang ditampilkan pudar, tooltip "(berjalan)")
        $kunciHariIni = $p->kunciBucket($hariIni);
        $akhirKalender = match ($p->granularitas()) {
            'minggu' => CarbonImmutable::parse($kunciHariIni)->addDays(6),
            'bulan' => CarbonImmutable::parse($kunciHariIni)->endOfMonth()->startOfDay(),
            default => $hariIni,
        };
        $sebagian = $hariIni->betweenIncluded($p->mulai, $p->akhir) && $akhirKalender->gt($hariIni)
            ? array_search($kunciHariIni, array_keys($bucket), true) : false;

        return [
            'kunci' => $kunci,
            'judul' => $judul,
            'jenis' => $jenis,
            'format' => $format,
            'label' => array_values(array_column($bucket, 'label')),
            'seri' => collect($seri)->values()->map(fn ($s, $i) => [
                'nama' => $s[0],
                'warna' => self::WARNA[$i % count(self::WARNA)],
                'nilai' => array_map(fn ($k, $i) => $i < $berjalan ? round((float) ($data[$k][$s[1]] ?? 0), 2) : null, array_keys($bucket), range(0, count($bucket) - 1)),
            ])->all(),
            'berjalan' => $berjalan,
            'sebagian' => $sebagian === false ? null : $sebagian,
            'total' => ['label' => $total[0], 'nilai' => round((float) $total[1], 2), 'sebelum' => round((float) $total[2], 2), 'format' => $total[3],
                'catatan' => $total[4] ?? null],
            'pembanding' => $lalu->label(),
            'granularitas' => ['hari' => 'harian', 'minggu' => 'mingguan', 'bulan' => 'bulanan'][$p->granularitas()],
            'keterangan' => $keterangan,
        ];
    }

    private static function jumlah(array $data, string $kolom): float
    {
        return (float) array_sum(array_map(fn ($b) => (float) ($b[$kolom] ?? 0), $data));
    }

    private static function jumlahSemua(array $data): float
    {
        return (float) array_sum(array_map(fn ($b) => array_sum($b), $data));
    }
}
