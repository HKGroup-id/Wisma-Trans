<?php

namespace Tests\Feature;

use App\Livewire\Staf\Pelanggan\DaftarPelanggan;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Services\Laporan\GrafikPertumbuhan;
use App\Services\Laporan\LaporanHunian;
use App\Services\Laporan\Periode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Grafik pertumbuhan Laporan dan Daftar Pelanggan: bucket waktu (harian ≤ 31 hari, mingguan ≤ 92, bulanan), perubahan
 * terhadap periode sebelumnya yang sama panjang, pendapatan kas per kategori, dan hunian dari kalender SQL.
 * Waktu dibekukan 30 Okt 2026: 30 hari = 1–30 Okt, pembanding 1–30 Sep.
 */
class GrafikPertumbuhanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Carbon::setTestNow('2026-10-30 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pelanggan(string $nama): Customer
    {
        return Customer::create(['full_name' => $nama, 'phone' => '0812'.str_pad((string) ++$this->nomor, 8, '0', STR_PAD_LEFT)]);
    }

    /** Satu reservasi satu kamar. */
    private function menginap(Customer $c, string $masuk, string $keluar, string $status = 'checked_out', float $harga = 400000, ?int $instansi = null, string $kamar = '101'): int
    {
        $r = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-G'.(++$this->nomor), 'customer_id' => $c->id, 'institution_id' => $instansi,
            'booking_channel' => 'walk_in', 'status' => $status === 'cancelled' ? 'cancelled' : 'checked_out']);
        DB::table('reservation_rooms')->insert(['reservation_id' => $r, 'room_type_id' => $this->kamar($kamar)->room_type_id, 'room_id' => $this->kamar($kamar)->id,
            'check_in_date' => $masuk, 'check_out_date' => $keluar, 'price_per_night' => $harga, 'status' => $status]);

        return $r;
    }

    private function nota(string $jenis, array $baris, ?int $instansi = null, string $termin = 'immediate', ?int $tagihan = null, string $terbit = '2026-10-05'): Invoice
    {
        $n = Invoice::create(['invoice_number' => 'INV-G'.(++$this->nomor), 'invoice_type' => $jenis, 'customer_id' => $this->pelanggan('Pemesan '.$this->nomor)->id,
            'institution_id' => $instansi, 'billing_statement_id' => $tagihan, 'payment_term' => $termin, 'issue_date' => $terbit, 'status' => 'issued',
            'subtotal' => array_sum(array_column($baris, 1)), 'total_amount' => array_sum(array_column($baris, 1))]);
        foreach ($baris as [$jenisBaris, $nilai]) {
            $n->items()->create(['item_type' => $jenisBaris, 'description' => $jenisBaris, 'service_date' => $terbit, 'quantity' => 1, 'unit_price' => $nilai, 'subtotal' => $nilai]);
        }

        return $n;
    }

    private function bayar(array $x): void
    {
        DB::table('payments')->insert([...['payment_code' => 'PAY-G'.(++$this->nomor), 'transaction_type' => 'payment', 'payment_purpose' => 'settlement',
            'method' => 'cash', 'channel' => 'manual', 'status' => 'success', 'paid_at' => '2026-10-10 09:00:00'], ...$x]);
    }

    public function test_granularitas_dan_pembanding_sama_panjang(): void
    {
        $g = fn (string $dari, string $sampai) => Periode::buat('rentang', $dari, $sampai)->granularitas();
        $this->assertSame(['hari', 'minggu', 'minggu', 'bulan'], [$g('2026-10-01', '2026-10-31'), $g('2026-10-01', '2026-11-01'), $g('2026-08-01', '2026-10-31'), $g('2026-08-01', '2026-11-01')]);

        $label = fn (Periode $p) => [$p->mulai->toDateString(), $p->akhir->toDateString(), $p->granularitas()];
        $this->assertSame(['2026-10-01', '2026-10-30', 'hari'], $label(Periode::buat('30-hari')));
        $this->assertSame(['2026-07-31', '2026-10-30', 'minggu'], $label(Periode::buat('3-bulan')));
        $this->assertSame(['2026-05-01', '2026-10-30', 'bulan'], $label(Periode::buat('6-bulan')));
        $this->assertSame(['2025-10-31', '2026-10-30', 'bulan'], $label(Periode::buat('12-bulan')));
        $this->assertSame(['2026-01-01', '2026-10-30', 'bulan'], $label(Periode::buat('tahun-ini')));
        // Bulan lalu = September (30 hari): dibanding 30 hari tepat sebelumnya, bukan Agustus penuh (31 hari)
        $this->assertSame(['2026-08-02', '2026-08-31', 'hari'], $label(Periode::buat('bulan-lalu')->pembandingSamaPanjang()));

        // Bucket mingguan mulai Senin; bucket pertama terpotong awal periode
        $b = Periode::buat('rentang', '2026-10-01', '2026-11-15')->bucket();
        $this->assertSame(['2026-09-28', 4], [array_key_first($b), $b['2026-09-28']['hari']]);
        $this->assertSame(7, $b['2026-10-05']['hari']);
    }

    public function test_grafik_pelanggan_30_hari_bucket_harian_dan_perubahan_terhadap_30_hari_sebelumnya(): void
    {
        $instansi = Institution::create(['name' => 'Dinas PU', 'default_billing_scheme' => 'upfront']);
        [$a, $b, $c, $d, $e] = [$this->pelanggan('Ani'), $this->pelanggan('Budi'), $this->pelanggan('Citra'), $this->pelanggan('Dodi'), $this->pelanggan('Eka')];
        // Periode pembanding 1–30 Sep: 2 kunjungan
        $this->menginap($a, '2026-09-10', '2026-09-12');
        $this->menginap($d, '2026-09-20', '2026-09-21', kamar: '102');
        // Periode 1–30 Okt: Ani kembali (berulang), Budi instansi (baru), Citra (baru); Eka batal tidak dihitung
        $this->menginap($a, '2026-10-05', '2026-10-07');
        $this->menginap($b, '2026-10-05', '2026-10-06', instansi: $instansi->id, kamar: '102');
        $this->menginap($c, '2026-10-20', '2026-10-22', status: 'checked_in');
        $this->menginap($e, '2026-10-10', '2026-10-11', status: 'cancelled', kamar: '103');

        $p = Periode::buat('30-hari');
        [$kunjungan, $segmen] = app(GrafikPertumbuhan::class)->pelanggan($p);

        $this->assertSame('harian', $kunjungan['granularitas']);
        $this->assertCount(30, $kunjungan['label']);
        $this->assertSame(['1 Okt', '5 Okt', '30 Okt'], [$kunjungan['label'][0], $kunjungan['label'][4], $kunjungan['label'][29]]);
        $seri = collect($kunjungan['seri'])->keyBy('nama');
        // Tamu (pelanggan berbeda), tumpuk baru + berulang; tidak ada lagi seri Total kunjungan
        $this->assertSame(['Tamu baru', 'Tamu berulang'], $seri->keys()->all());
        $this->assertSame('tumpuk', $kunjungan['jenis']);
        $this->assertSame([1.0, 1.0], [$seri['Tamu baru']['nilai'][4], $seri['Tamu berulang']['nilai'][4]]);
        $this->assertSame([1.0, 0.0], [$seri['Tamu baru']['nilai'][19], $seri['Tamu berulang']['nilai'][19]]);
        $this->assertSame(0.0, $seri['Tamu baru']['nilai'][9]);
        // 3 tamu dibanding 2 pada 1–30 Sep: naik 50%; 1 dari 3 berulang
        $this->assertSame(['Tamu', 3.0, 2.0, '33% tamu berulang'], [$kunjungan['total']['label'], $kunjungan['total']['nilai'], $kunjungan['total']['sebelum'], $kunjungan['total']['catatan']]);
        $this->assertSame('1 Sep – 30 Sep 2026', $kunjungan['pembanding']);

        $s = collect($segmen['seri'])->keyBy('nama');
        $this->assertSame([1.0, 1.0], [$s['B2B (instansi)']['nilai'][4], $s['B2C (perorangan)']['nilai'][4]]);
        // Malam kamar: Budi (instansi) 1 malam B2B; Ani 2 malam dan Citra 2 malam B2C
        $this->assertSame(['tumpuk', 'Malam kamar B2B', 1.0, 0.0, '20% dari semua malam kamar'], [$segmen['jenis'], $segmen['total']['label'], $segmen['total']['nilai'], $segmen['total']['sebelum'], $segmen['total']['catatan']]);

        // Halaman Laporan Pelanggan: periode di query string, grafik dengan perubahan, PDF memakai periode yang sama
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.pelanggan', ['periode' => '30-hari']))->assertOk()
            ->assertSee('data-grafik="pelanggan-kunjungan"', false)->assertSee('Tamu baru dan tamu berulang')->assertSee('Malam kamar B2B dan B2C')->assertDontSee('Total kunjungan')->assertDontSee('Kunjungan B2B')
            ->assertSee('▲ 50,0%')->assertSee('data-perubahan="naik"', false)->assertSee('30 hari terakhir')
            ->assertSee(e(route('staf.laporan.pelanggan', ['periode' => '30-hari', 'format' => 'pdf'])), false);
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.pelanggan', ['periode' => '30-hari', 'format' => 'pdf']))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Daftar Pelanggan tanpa grafik; Manager tetap mendapat tautan ke Laporan Pelanggan
        Livewire::actingAs($this->akun('manager'))->test(DaftarPelanggan::class)
            ->assertDontSee('data-grafik-pelanggan', false)->assertDontSee('data-grafik=', false)
            ->assertSee('Laporan pelanggan lengkap')->assertSee(route('staf.laporan.pelanggan'), false);
        Livewire::actingAs($this->akun('fo'))->test(DaftarPelanggan::class)->assertDontSee('data-grafik-pelanggan', false)->assertDontSee('Laporan pelanggan lengkap');
    }

    public function test_tamu_dihitung_per_pelanggan_dan_malam_kamar_b2b_b2c_sama_dengan_hunian(): void
    {
        $instansi = Institution::create(['name' => 'PT PLN UP3 Palopo', 'default_billing_scheme' => 'upfront']);
        [$ani, $budi, $citra, $dodi] = [$this->pelanggan('Ani'), $this->pelanggan('Budi'), $this->pelanggan('Citra'), $this->pelanggan('Dodi')];
        // Ani pernah menginap sebelum periode: berulang. Budi dua kali di periode (bucket berbeda): satu tamu, baru
        $this->menginap($ani, '2026-08-01', '2026-08-02');
        $this->menginap($ani, '2026-10-03', '2026-10-06', kamar: '101');
        $this->menginap($budi, '2026-10-02', '2026-10-03', kamar: '102');
        $this->menginap($budi, '2026-10-15', '2026-10-16', kamar: '102');
        // Narahubung instansi: 10 kamar × 2 malam = 20 malam kamar B2B (satu reservasi, satu tamu)
        $r = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-G900', 'customer_id' => $citra->id, 'institution_id' => $instansi->id,
            'booking_channel' => 'walk_in', 'status' => 'checked_out']);
        foreach (['103', '104', '105', '106', '107', '108', '109', '110', '111', '112'] as $k) {
            DB::table('reservation_rooms')->insert(['reservation_id' => $r, 'room_type_id' => $this->kamar($k)->room_type_id, 'room_id' => $this->kamar($k)->id,
                'check_in_date' => '2026-10-10', 'check_out_date' => '2026-10-12', 'price_per_night' => 300000, 'status' => 'checked_out']);
        }
        // Menginap melewati batas periode: hanya malam di dalam periode (29 dan 30 Okt) yang dihitung
        $this->menginap($dodi, '2026-10-29', '2026-11-02', kamar: '201');
        // Batal, tidak datang, dan belum check-in tidak dihitung
        $this->menginap($this->pelanggan('Eka'), '2026-10-08', '2026-10-09', status: 'cancelled', kamar: '202');
        $this->menginap($this->pelanggan('Fajar'), '2026-10-08', '2026-10-09', status: 'booked', kamar: '203');
        $gita = $this->menginap($this->pelanggan('Gita'), '2026-10-08', '2026-10-09', status: 'cancelled', kamar: '204');
        DB::table('reservations')->where('id', $gita)->update(['status' => 'no_show']);

        $p = Periode::buat('30-hari');
        $layanan = app(GrafikPertumbuhan::class);
        // Ani (berulang), Budi, Citra, Dodi (baru): Budi tidak dobel walau di dua bucket
        $this->assertSame(['tamu' => 4, 'berulang' => 1], $layanan->jumlahTamu($p));
        $tamu = $layanan->tamu($p);
        $this->assertSame(['tamu' => 1, 'berulang' => 0, 'baru' => 1], $tamu['2026-10-02']);
        $this->assertSame(['tamu' => 1, 'berulang' => 1, 'baru' => 0], $tamu['2026-10-03']);
        // Kedatangan kedua Budi di bucket lain dihitung berulang di bucket itu (sudah pernah menginap 2 Okt)
        $this->assertSame(['tamu' => 1, 'berulang' => 1, 'baru' => 0], $tamu['2026-10-15']);
        [$grafikTamu] = $layanan->pelanggan($p);
        $this->assertSame([4.0, '25% tamu berulang'], [$grafikTamu['total']['nilai'], $grafikTamu['total']['catatan']]);

        $malam = $layanan->malamSegmen($p);
        $this->assertSame(['b2b' => 10, 'b2c' => 0], $malam['2026-10-10']);
        $b2b = array_sum(array_column($malam, 'b2b'));
        $b2c = array_sum(array_column($malam, 'b2c'));
        // B2B 20; B2C: Ani 3 + Budi 1 + 1 + Dodi 2 (29–30 Okt) = 7
        $this->assertSame([20, 7], [$b2b, $b2c]);
        // Sama dengan malam terjual di Laporan Hunian dan grafik Malam terjual untuk periode yang sama
        $this->assertSame($b2b + $b2c, app(LaporanHunian::class)->malamTerisi($p)->count());
        $this->assertSame($b2b + $b2c, array_sum(array_column(app(GrafikPertumbuhan::class)->malam($p), 'malam')));
    }

    public function test_pendapatan_per_kategori_sama_dengan_pembayaran_sukses_per_kategori(): void
    {
        $instansi = Institution::create(['name' => 'PT Vale', 'default_billing_scheme' => 'monthly_fixed_date', 'billing_day' => 25]);
        $menginap = $this->nota('stay', [['room', 900000], ['fnb', 100000]]);
        $laundry = $this->nota('service', [['laundry', 60000]]);
        $aula = $this->nota('hall', [['hall', 2000000]]);
        $bs = DB::table('billing_statements')->insertGetId(['statement_number' => 'BS/2026/10/0001', 'institution_id' => $instansi->id, 'period_start' => '2026-09-26',
            'period_end' => '2026-10-25', 'due_date' => '2026-11-08', 'total_amount' => 400000, 'paid_amount' => 400000, 'status' => 'paid']);
        $this->nota('stay', [['room', 300000]], $instansi->id, 'credit', $bs);
        $this->nota('service', [['fnb', 100000]], $instansi->id, 'credit', $bs);

        // Nota menginap dibayar sebagian (500.000 dari 1.000.000 → 90% kamar, 10% F&B)
        $this->bayar(['invoice_id' => $menginap->id, 'amount' => 500000, 'paid_at' => '2026-10-10 09:00:00']);
        $this->bayar(['invoice_id' => $laundry->id, 'amount' => 60000, 'method' => 'qris', 'channel' => 'online', 'paid_at' => '2026-10-12 11:00:00']);
        $this->bayar(['invoice_id' => $aula->id, 'amount' => 2000000, 'method' => 'bank_transfer', 'paid_at' => '2026-10-15 13:00:00']);
        $this->bayar(['billing_statement_id' => $bs, 'amount' => 400000, 'method' => 'bank_transfer', 'paid_at' => '2026-10-20 10:00:00']);
        // Tidak dihitung: menunggu, gagal, di luar periode
        $this->bayar(['invoice_id' => $menginap->id, 'amount' => 200000, 'status' => 'pending', 'paid_at' => null]);
        $this->bayar(['invoice_id' => $menginap->id, 'amount' => 300000, 'status' => 'failed', 'paid_at' => '2026-10-11 09:00:00']);
        $this->bayar(['invoice_id' => $menginap->id, 'amount' => 100000, 'paid_at' => '2026-09-28 09:00:00']);

        $p = Periode::buat('rentang', '2026-10-01', '2026-10-31');
        $grafik = app(GrafikPertumbuhan::class);
        $kategori = $grafik->pendapatanKasPerKategori($p);
        $this->assertSame(['kamar' => 750000.0, 'fnb' => 150000.0, 'laundry' => 60000.0, 'aula' => 2000000.0, 'lainnya' => 0.0], $kategori);

        // Sama dengan jumlah pembayaran sukses dalam periode
        $sukses = (float) DB::table('payments')->where('status', 'success')->whereBetween('paid_at', ['2026-10-01 00:00:00', '2026-10-31 23:59:59'])->sum('amount');
        $this->assertSame($sukses, array_sum($kategori));

        $this->assertSame(['keuangan-kategori'], array_column($grafik->keuangan($p), 'kunci'));
        [$perKategori] = $grafik->keuangan($p);
        $this->assertSame([$sukses, 100000.0], [$perKategori['total']['nilai'], $perKategori['total']['sebelum']]);
        $seri = collect($perKategori['seri'])->mapWithKeys(fn ($s) => [$s['nama'] => array_sum($s['nilai'])]);
        $this->assertEqualsWithDelta(['Kamar' => 750000, 'F&B' => 150000, 'Laundry' => 60000, 'Aula' => 2000000, 'Lainnya' => 0], $seri->all(), 0.01);
        $this->assertSame([450000.0, 50000.0], [$perKategori['seri'][0]['nilai'][9], $perKategori['seri'][1]['nilai'][9]]);
        $this->assertStringContainsString('Cash basis', $perKategori['keterangan']);

        // Refund mengurangi kategori nota asalnya
        $this->bayar(['invoice_id' => $laundry->id, 'amount' => 10000, 'transaction_type' => 'refund', 'paid_at' => '2026-10-13 09:00:00']);
        $this->assertSame(50000.0, $grafik->pendapatanKasPerKategori($p)['laundry']);

        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.pendapatan', $p->query()))->assertOk()
            ->assertSee('Pendapatan per kategori')->assertDontSee('Pembayaran diterima per metode')->assertDontSee('Piutang instansi terbit dan dilunasi');
    }

    public function test_hunian_dan_layanan_sama_dengan_laporan_yang_ada(): void
    {
        $c = $this->pelanggan('Ani');
        $this->menginap($c, '2026-10-03', '2026-10-06', harga: 400000);
        $this->menginap($c, '2026-10-05', '2026-10-07', 'moved', 300000, kamar: '102');
        $this->menginap($c, '2026-10-04', '2026-10-05', 'booked', 999000, kamar: '103');
        DB::table('reservation_rooms')->where('price_per_night', 300000)->update(['discount_type' => 'percent', 'discount_value' => 10]);

        $p = Periode::buat('rentang', '2026-10-01', '2026-10-10');
        $grafik = app(GrafikPertumbuhan::class);
        [$okupansi] = $grafik->hunian($p);
        $malam = $grafik->malam($p);
        $h = app(LaporanHunian::class)->ringkas($p);
        $this->assertSame($h['terisi'], array_sum(array_column($malam, 'malam')));
        $this->assertEqualsWithDelta($h['okupansi'], $okupansi['total']['nilai'], 0.01);
        // 5 Okt: dua kamar terisi
        $this->assertSame(2, $malam['2026-10-05']['malam']);

        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.hunian', $p->query()))->assertOk()->assertDontSee('Rata-rata tarif per malam');
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.operasional', $p->query()))->assertOk()
            ->assertSee('data-grafik="layanan-pesanan"', false)->assertDontSee('Jumlah pesanan F&amp;B', false)->assertDontSee('Laundry (kg)');
        $this->actingAs($this->akun('fo'))->get(route('staf.laporan.hunian'))->assertForbidden();
    }
}
