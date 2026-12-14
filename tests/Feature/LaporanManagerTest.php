<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\ServiceOrder;
use App\Services\Keuangan\NotaService;
use App\Services\Laporan\LaporanHunian;
use App\Services\Laporan\LaporanOperasional;
use App\Services\Laporan\LaporanPelanggan;
use App\Services\Laporan\LaporanPendapatan;
use App\Services\Laporan\Periode;
use App\Support\Nomor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Laporan Manager: pendapatan diakui dan kas masuk, hunian (okupansi, ADR, RevPAR), pelanggan, operasional, ekspor. */
class LaporanManagerTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $hp = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-10-12 10:00:00');
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ---------------- Bantuan ---------------- */

    private function pelanggan(string $nama = 'Lukas Wibowo', ?int $instansi = null): Customer
    {
        return Customer::create(['full_name' => $nama, 'phone' => '0852110077'.str_pad((string) ++$this->hp, 2, '0', STR_PAD_LEFT), 'institution_id' => $instansi]);
    }

    /** @param  list<array{0: string, 1: string, 2: float, 3: float, 4?: string}>  $baris  jenis, tanggal, jumlah, harga, deskripsi */
    private function nota(string $jenis, array $baris, ?float $diskon = null, string $status = 'issued', ?int $instansi = null): Invoice
    {
        $n = Invoice::create(['invoice_number' => Nomor::nota(), 'invoice_type' => $jenis, 'customer_id' => $this->pelanggan()->id, 'institution_id' => $instansi,
            'payment_term' => 'immediate', 'issue_date' => '2026-10-09', 'status' => 'issued', 'discount_type' => $diskon ? 'amount' : null, 'discount_value' => $diskon]);
        foreach ($baris as $b) {
            $n->items()->create(['item_type' => $b[0], 'description' => $b[4] ?? $b[0], 'service_date' => $b[1], 'quantity' => $b[2], 'unit_price' => $b[3], 'subtotal' => $b[2] * $b[3]]);
        }
        $n = app(NotaService::class)->hitungUlang($n);
        if ($status === 'cancelled') {
            $n->update(['status' => 'cancelled']);
        }

        return $n;
    }

    /** Data contoh 3 hari (9–11 Okt). */
    private function dataPendapatan(): array
    {
        return [
            'layanan' => $this->nota('service', [['fnb', '2026-10-09', 2, 50000], ['laundry', '2026-10-10', 2, 15000]], diskon: 13000),
            'menginap' => $this->nota('stay', [['room', '2026-10-10', 3, 300000, 'Kamar 106, 3 malam'], ['late_checkout', '2026-10-11', 1, 250000]]),
            'aula' => $this->nota('hall', [['hall', '2026-10-11', 1, 2000000]]),
            'batal' => $this->nota('service', [['fnb', '2026-10-10', 10, 50000]], status: 'cancelled'),
            'luar' => $this->nota('service', [['fnb', '2026-10-08', 2, 35000]]),
        ];
    }

    private function menginap(string $kamar, string $masuk, string $keluar, string $status, float $harga, ?Customer $tamu = null, ?int $instansi = null, ?array $diskon = null): int
    {
        $tamu ??= $this->pelanggan();
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-T'.(++$this->hp), 'customer_id' => $tamu->id, 'institution_id' => $instansi,
            'booking_channel' => $instansi ? 'online' : 'walk_in', 'status' => $status === 'booked' ? 'confirmed' : ($status === 'checked_out' ? 'checked_out' : 'checked_in')]);
        $room = $this->kamar($kamar);
        DB::table('reservation_rooms')->insert(['reservation_id' => $rsv, 'room_type_id' => $room->room_type_id, 'room_id' => $room->id,
            'check_in_date' => $masuk, 'check_out_date' => $keluar, 'price_per_night' => $harga, 'status' => $status,
            'discount_type' => $diskon[0] ?? null, 'discount_value' => $diskon[1] ?? null, 'actual_check_in_at' => $status === 'booked' ? null : $masuk.' 14:30:00']);

        return $rsv;
    }

    /* ---------------- 1. Pendapatan diakui ---------------- */

    public function test_LP01_pendapatan_per_kategori_nota_batal_dan_alokasi_diskon(): void
    {
        $n = $this->dataPendapatan();
        $d = app(LaporanPendapatan::class)->diakui(Periode::buat('rentang', '2026-10-09', '2026-10-11'));
        // F&B dan laundry setelah diskon nota 10%; kamar 2 dari 3 malam (malam 12 Okt di luar periode)
        $this->assertEqualsWithDelta(['kamar' => 600000.0, 'fnb' => 90000.0, 'laundry' => 27000.0, 'aula' => 2000000.0, 'terlambat' => 250000.0, 'lainnya' => 0.0],
            $d['kategori'], 0.01);
        $this->assertEqualsWithDelta(2967000.0, $d['total'], 0.01);
        $this->assertEqualsWithDelta(90000.0, $d['kelompok']['2026-10-09']['fnb'], 0.01);
        $this->assertEqualsWithDelta(300000.0, $d['kelompok']['2026-10-11']['kamar'], 0.01);

        // Alokasi diskon tidak mengubah total nota
        $semua = app(LaporanPendapatan::class)->potongan(Periode::buat('rentang', '2026-10-01', '2026-10-31'));
        $this->assertEqualsWithDelta((float) $n['layanan']->total_amount, $semua->where('nota', $n['layanan']->id)->sum('nilai'), 0.01);
        $this->assertEqualsWithDelta((float) $n['menginap']->total_amount, $semua->where('nota', $n['menginap']->id)->sum('nilai'), 0.01);
        $this->assertSame(0, $semua->where('nota', $n['batal']->id)->count());

        // Baris kamar 3 malam (10–12 Okt) dengan periode 11–12 Okt: 2/3 subtotal
        $sebagian = app(LaporanPendapatan::class)->diakui(Periode::buat('rentang', '2026-10-11', '2026-10-12'));
        $this->assertEqualsWithDelta(600000.0, $sebagian['kategori']['kamar'], 0.01);
    }

    /* ---------------- 2. Kas masuk ---------------- */

    public function test_LP02_kas_masuk_mengurangi_refund_dan_menghitung_tagihan_bulanan(): void
    {
        $n = $this->nota('service', [['fnb', '2026-10-10', 2, 50000]]);
        $i = Institution::create(['name' => 'Dinas PU', 'default_billing_scheme' => 'monthly_fixed_date', 'billing_day' => 25]);
        $bs = DB::table('billing_statements')->insertGetId(['statement_number' => 'BS/2026/10/0001', 'institution_id' => $i->id, 'period_start' => '2026-09-26',
            'period_end' => '2026-10-25', 'due_date' => '2026-11-08', 'total_amount' => 300000, 'paid_amount' => 300000, 'status' => 'paid']);
        $bayar = fn (array $x) => DB::table('payments')->insert([...['payment_code' => 'PAY-'.(++$this->hp), 'transaction_type' => 'payment', 'payment_purpose' => 'service',
            'method' => 'cash', 'channel' => 'manual', 'status' => 'success', 'paid_at' => '2026-10-10 09:00:00', 'invoice_id' => $n->id], ...$x]);
        $bayar(['amount' => 100000]);
        $bayar(['amount' => 20000, 'transaction_type' => 'refund']);
        $bayar(['amount' => 30000, 'transaction_type' => 'refund', 'status' => 'pending', 'paid_at' => null]);
        $bayar(['amount' => 300000, 'invoice_id' => null, 'billing_statement_id' => $bs, 'method' => 'bank_transfer', 'payment_purpose' => 'settlement', 'paid_at' => '2026-10-11 10:00:00']);
        $bayar(['amount' => 999000, 'paid_at' => '2026-10-05 10:00:00']);

        $k = app(LaporanPendapatan::class)->kasMasuk(Periode::buat('rentang', '2026-10-09', '2026-10-11'));
        $this->assertSame([400000.0, 20000.0, 380000.0, 300000.0], [$k['masuk'], $k['refund'], $k['bersih'], $k['bulanan']]);
        $this->assertSame(['bank_transfer' => 300000.0, 'cash' => 80000.0], $k['metode']);
    }

    /* ---------------- 3. Hunian ---------------- */

    public function test_LP03_okupansi_adr_revpar_dan_tamu_instansi_yang_masih_menginap(): void
    {
        // 10 kamar aktif
        DB::table('rooms')->where('id', '>', 10)->update(['is_active' => 0]);
        $p = Periode::buat('rentang', '2026-10-10', '2026-10-11');
        $this->menginap('101', '2026-10-10', '2026-10-12', 'checked_out', 300000);
        // Rombongan instansi masih menginap, belum bernota (diskon 10%: Rp360.000 per malam)
        $i = Institution::create(['name' => 'PT Vale', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $this->menginap('102', '2026-10-10', '2026-10-14', 'checked_in', 400000, instansi: $i->id, diskon: ['percent', 10]);
        $this->menginap('104', '2026-10-11', '2026-10-12', 'moved', 200000);
        $this->menginap('106', '2026-10-10', '2026-10-12', 'booked', 999000);

        $h = app(LaporanHunian::class)->ringkas($p);
        $this->assertSame([20, 5], [$h['tersedia'], $h['terisi']]);
        $this->assertEqualsWithDelta(25.0, $h['okupansi'], 0.001);
        $this->assertEqualsWithDelta(1520000.0, $h['nilai'], 0.01);
        $this->assertEqualsWithDelta(304000.0, $h['adr'], 0.01);
        $this->assertEqualsWithDelta(76000.0, $h['revpar'], 0.01);
        // Laporan Pendapatan belum memuat kamar yang belum bernota
        $this->assertSame(0.0, app(LaporanPendapatan::class)->diakui($p)['kategori']['kamar']);
        // Kamar 103 Perbaikan sejak 5 Okt (log sebelum periode): 2 malam hilang
        $this->assertSame(2, app(LaporanHunian::class)->hilangPerbaikan($p));
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.hunian', $p->query()))->assertOk()
            ->assertSee('25,0%')->assertSee('Rp304.000')->assertSee('Hunian memakai nilai kamar terjual');
    }

    /* ---------------- 4. Pelanggan ---------------- */

    public function test_LP04_tamu_berulang_dari_kunjungan_sebelum_periode(): void
    {
        $lama = $this->pelanggan('Hasan Basri');
        $baru = $this->pelanggan('Dian Permata');
        $this->menginap('101', '2026-09-01', '2026-09-03', 'checked_out', 300000, $lama);
        $this->menginap('102', '2026-10-10', '2026-10-11', 'checked_out', 300000, $lama);
        $this->menginap('104', '2026-10-10', '2026-10-12', 'checked_in', 300000, $baru);

        $t = app(LaporanPelanggan::class)->tamu(Periode::buat('rentang', '2026-10-09', '2026-10-11'));
        $this->assertSame(['tamu' => 2, 'baru' => 1, 'berulang' => 1], $t);
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.pelanggan', ['periode' => 'rentang', 'dari' => '2026-10-09', 'sampai' => '2026-10-11']))
            ->assertOk()->assertSee('10 pelanggan teratas')->assertSee('Hasan Basri');
    }

    /* ---------------- 5. Periode, ekspor, dan operasional ---------------- */

    public function test_LP05_periode_pembanding(): void
    {
        $label = fn (Periode $p) => [$p->mulai->toDateString(), $p->akhir->toDateString()];
        $this->assertSame(['2026-09-01', '2026-09-12'], $label(Periode::buat('bulan-ini')->sebelumnya()));
        $this->assertSame(['2026-10-11', '2026-10-11'], $label(Periode::buat('hari-ini')->sebelumnya()));
        $this->assertSame(['2026-09-29', '2026-10-05'], $label(Periode::buat('7-hari')->sebelumnya()));
        $this->assertSame(['2026-08-01', '2026-08-31'], $label(Periode::buat('bulan-lalu')->sebelumnya()));
        $this->assertSame(['2026-10-06', '2026-10-08'], $label(Periode::buat('rentang', '2026-10-09', '2026-10-11')->sebelumnya()));
        $this->assertTrue(Periode::buat('rentang', '2026-01-01', '2026-10-11')->bulanan());
    }

    public function test_LP06_csv_dan_pdf_mengikuti_penyaring(): void
    {
        $this->dataPendapatan();
        $q = ['periode' => 'rentang', 'dari' => '2026-10-09', 'sampai' => '2026-10-11'];

        $csv = $this->actingAs($this->akun('manager'))->get(route('staf.laporan.pendapatan', [...$q, 'format' => 'csv']));
        $csv->assertOk();
        $isi = $csv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $isi);
        $this->assertStringContainsString('Periode;"9 Okt – 11 Okt 2026";Pembanding;"6 Okt – 8 Okt 2026"', $isi);
        $this->assertStringContainsString('"Pendapatan diakui";2967000;', $isi);
        // Aula tidak lagi kartu sendiri: masuk kartu Pendapatan layanan (keterangan di kolom terakhir) dan tabel per kategori
        $this->assertStringContainsString('"Pendapatan layanan";2117000;70000;2924,3;"F&B Rp90.000 · Laundry Rp27.000 · Aula Rp2.000.000"', $isi);
        $this->assertStringContainsString('Total;600000;90000;27000;2000000;250000;0;2967000', $isi);
        $this->assertStringContainsString('attachment; filename=Laporan-Pendapatan-20261009-20261011.csv', (string) $csv->headers->get('Content-Disposition'));

        $pdf = $this->actingAs($this->akun('manager'))->get(route('staf.laporan.pendapatan', [...$q, 'format' => 'pdf']));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('Laporan-Pendapatan-20261009-20261011.pdf', (string) $pdf->headers->get('Content-Disposition'));

        // Halaman memuat tautan ekspor dengan penyaring yang sama
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.pendapatan', $q))->assertOk()
            ->assertSee(e(route('staf.laporan.pendapatan', [...$q, 'format' => 'csv'])), false)
            ->assertSee('Rp2.967.000')->assertSee('Pesanan yang ditagihkan ke kamar masuk laporan setelah tamu check-out');
    }

    public function test_LP07_perawatan_rutin_tidak_memengaruhi_rata_rata_perbaikan(): void
    {
        $mnt = fn (array $x) => DB::table('maintenance_requests')->insert([...['request_code' => 'MNT-'.str_pad((string) ++$this->hp, 4, '0', STR_PAD_LEFT),
            'room_id' => $this->kamar('101')->id, 'damage_description' => 'Uji', 'priority' => 'medium', 'blocks_room' => 0], ...$x]);
        $mnt(['maintenance_type' => 'corrective', 'reported_at' => '2026-10-10 08:00:00', 'completed_at' => '2026-10-10 12:00:00', 'status' => 'completed']);
        $mnt(['maintenance_type' => 'corrective', 'reported_at' => '2026-10-10 09:00:00', 'completed_at' => '2026-10-10 11:00:00', 'status' => 'completed', 'resolution_note' => 'Jalur cepat: AC normal']);
        $mnt(['maintenance_type' => 'preventive', 'reported_at' => '2026-10-10 10:00:00', 'completed_at' => '2026-10-10 10:00:00', 'status' => 'completed']);

        $o = app(LaporanOperasional::class)->hitung(Periode::buat('rentang', '2026-10-09', '2026-10-11'));
        $this->assertSame([2, 2, 1, 1], [$o['mntBaru'], $o['mntSelesai'], $o['jalurCepat'], $o['rutin']]);
        $this->assertEqualsWithDelta(3 * 3600, $o['mntRata'], 0.01);
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.operasional', ['periode' => 'rentang', 'dari' => '2026-10-09', 'sampai' => '2026-10-11']))
            ->assertOk()->assertSee('3 jam')->assertSee('5 menu terlaris')
            // Satu tugas satu staf: judul tanpa catatan "dikerjakan dua orang"
            ->assertSee('Housekeeping per staf (0 tugas selesai)')->assertDontSee('dua orang');
    }

    public function test_LP09_grafik_pesanan_fnb_dan_laundry_per_bulan_berisi_angka(): void
    {
        $tamu = $this->pelanggan()->id;
        $layanan = fn (string $kategori) => DB::table('services')->insertGetId(['code' => strtoupper($kategori).(++$this->hp), 'name' => 'Uji '.$kategori, 'category' => $kategori,
            'department' => $kategori === 'fnb' ? 'fnb' : 'housekeeping', 'unit' => $kategori === 'fnb' ? 'porsi' : 'kg', 'price' => 10000, 'is_active' => 1]);
        $menu = $layanan('fnb');
        $cuci = $layanan('laundry');
        $pesan = function (int $layanan, string $tanggal, string $status = 'delivered') use ($tamu) {
            $id = DB::table('service_orders')->insertGetId(['order_code' => 'ORD-T'.(++$this->hp), 'customer_id' => $tamu, 'order_type' => 'outside_guest', 'serving_type' => 'take_away',
                'payment_mode' => 'pay_now', 'order_date' => $tanggal.' 10:00:00', 'status' => $status, 'access_token' => ServiceOrder::tokenBaru()]);
            DB::table('service_order_items')->insert(['service_order_id' => $id, 'service_id' => $layanan, 'quantity' => 2, 'unit_price' => 10000, 'subtotal' => 20000]);
        };
        $pesan($menu, '2026-09-05');
        $pesan($menu, '2026-10-03');
        $pesan($menu, '2026-10-08');
        $pesan($menu, '2026-10-09', 'cancelled');
        $pesan($cuci, '2026-10-04');

        // Lebih dari 31 hari: dikelompokkan per bulan (kunci Y-m)
        $p = Periode::buat('rentang', '2026-08-01', '2026-10-12');
        $this->assertTrue($p->bulanan());
        $g = app(LaporanOperasional::class)->dokumen($p)['grafik'][0];
        $this->assertSame(['F&B', 'Laundry'], array_column($g['seri'], 'nama'));
        $this->assertSame([0, 1, 2], $g['seri'][0]['nilai'], 'Pesanan F&B batal tidak dihitung');
        $this->assertSame([0, 0, 1], $g['seri'][1]['nilai']);

        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.operasional', ['periode' => 'rentang', 'dari' => '2026-08-01', 'sampai' => '2026-10-12']))
            // Grafik batang ini hanya untuk PDF; halaman web memakai grafik pertumbuhan layanan-pesanan
            ->assertOk()->assertDontSee('Pesanan F&amp;B dan laundry per bulan', false)->assertSee('data-grafik="layanan-pesanan"', false);
    }

    public function test_LP10_biaya_maintenance_kartu_dan_per_fasilitas_ikut_pdf_dan_csv(): void
    {
        $unit = fn (int $fasilitas, string $label) => DB::table('facility_units')->insertGetId(['facility_id' => $fasilitas, 'room_id' => $this->kamar('101')->id,
            'area_label' => 'Lantai 1', 'unit_label' => $label]);
        $jadwal = DB::table('maintenance_schedules')->insertGetId(['facility_id' => 5, 'area_label' => 'Lantai 1', 'interval_months' => 6, 'next_due_date' => '2027-04-10']);
        $mnt = fn (array $x) => DB::table('maintenance_requests')->insert([...['request_code' => 'MNT-'.str_pad((string) ++$this->hp, 4, '0', STR_PAD_LEFT),
            'maintenance_type' => 'corrective', 'damage_description' => 'Uji', 'priority' => 'medium', 'blocks_room' => 0, 'reported_at' => '2026-10-08 08:00:00',
            'status' => 'completed'], ...$x]);
        $ac1 = $unit(1, 'AC 101');
        $ac2 = $unit(1, 'AC 101 B');
        $mnt(['facility_unit_id' => $ac1, 'completed_at' => '2026-10-10 12:00:00', 'cost' => 350000]);
        $mnt(['facility_unit_id' => $ac2, 'completed_at' => '2026-10-11 09:00:00', 'cost' => 150000]);
        // Rutin: fasilitas dari jadwal
        $mnt(['maintenance_type' => 'preventive', 'maintenance_schedule_id' => $jadwal, 'completed_at' => '2026-10-10 10:00:00', 'cost' => 200000]);
        // Tanpa unit dan jadwal: Lainnya; biaya kosong tetap dihitung sebagai pekerjaan
        $mnt(['room_id' => $this->kamar('102')->id, 'completed_at' => '2026-10-09 15:00:00', 'cost' => 25000]);
        $mnt(['room_id' => $this->kamar('102')->id, 'completed_at' => '2026-10-09 16:00:00', 'cost' => null]);
        // Di luar periode atau belum selesai: tidak ikut; periode sebelumnya jadi pembanding
        $mnt(['facility_unit_id' => $ac1, 'completed_at' => '2026-10-12 09:00:00', 'cost' => 999000]);
        $mnt(['facility_unit_id' => $ac1, 'status' => 'in_progress', 'completed_at' => null, 'cost' => 777000]);
        $mnt(['facility_unit_id' => $ac1, 'completed_at' => '2026-10-07 09:00:00', 'cost' => 100000]);

        $q = ['periode' => 'rentang', 'dari' => '2026-10-09', 'sampai' => '2026-10-11'];
        $d = app(LaporanOperasional::class)->dokumen(Periode::buat('rentang', '2026-10-09', '2026-10-11'));
        $kartu = collect($d['ringkasan'])->firstWhere('label', 'Biaya maintenance');
        $this->assertSame([725000.0, 100000.0, 'rp', 'kerusakan Rp525.000 · rutin Rp200.000 (1 perawatan rutin selesai)'], [$kartu['nilai'], $kartu['sebelum'], $kartu['format'], $kartu['ket']]);
        $tabel = collect($d['tabel'])->firstWhere('judul', 'Biaya maintenance per fasilitas');
        $this->assertSame([['AC', 2, 500000.0], ['Water Heater', 1, 200000.0], ['Lainnya', 2, 25000.0]], $tabel['baris']);

        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.operasional', $q))->assertOk()
            ->assertSee('Biaya maintenance per fasilitas')->assertSee('kerusakan Rp525.000 · rutin Rp200.000')->assertSee('Rp725.000');
        $csv = $this->actingAs($this->akun('manager'))->get(route('staf.laporan.operasional', [...$q, 'format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Biaya maintenance";725000;100000;', $csv);
        $this->assertStringContainsString("\"Biaya maintenance per fasilitas\"\nFasilitas;Pekerjaan;\"Total biaya\"\nAC;2;500000\n\"Water Heater\";1;200000\nLainnya;2;25000", $csv);
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.operasional', [...$q, 'format' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('Biaya maintenance per fasilitas', view('pdf.laporan', ['d' => $d, 'p' => Periode::buat('rentang', '2026-10-09', '2026-10-11')])->render());
    }

    public function test_LP11_housekeeping_per_staf_total_poin_dan_rasio_beban_termasuk_multi_role(): void
    {
        // Rahmat (id 6) HK murni, batas 10; Anto (id 9) F&B + HK, batas multi-role 5
        $tugas = function (int $staf, string $tanggal, float $poin, string $kamar, string $status = 'completed', ?string $selesai = null) {
            $id = DB::table('housekeeping_tasks')->insertGetId(['room_id' => $this->kamar($kamar)->id, 'task_date' => $tanggal, 'workload_point' => $poin,
                'status' => $status, 'started_at' => $tanggal.' 09:00:00', 'completed_at' => $status === 'cancelled' ? null : ($selesai ?? $tanggal.' 09:30:00')]);
            DB::table('housekeeping_task_assignees')->insert(['housekeeping_task_id' => $id, 'user_id' => $staf, 'workload_share' => $poin]);
        };
        $tugas(6, '2026-10-09', 2, '101');
        $tugas(6, '2026-10-09', 1, '102');
        $tugas(6, '2026-10-10', 2, '103');
        $tugas(9, '2026-10-09', 1, '104');
        $tugas(9, '2026-10-10', 2, '105', 'verified');
        // Tidak ikut: dibatalkan, dan selesai di luar periode
        $tugas(9, '2026-10-10', 2, '106', 'cancelled');
        $tugas(6, '2026-10-12', 2, '101', 'completed', '2026-10-12 09:30:00');

        $d = app(LaporanOperasional::class)->dokumen(Periode::buat('rentang', '2026-10-09', '2026-10-11'));
        $t = collect($d['tabel'])->firstWhere('judul', 'Housekeeping per staf (5 tugas selesai)');
        $this->assertNotNull($t);
        $this->assertSame(['Staf', 'Tugas selesai', 'Rata-rata durasi', 'Total poin', 'Rata-rata rasio'], array_column($t['kolom'], 0));
        // Rahmat: (3/10 + 2/10) / 2 = 25%; Anto: (1/5 + 2/5) / 2 = 30%
        $this->assertSame([['Rahmat Hidayat', 3, 1800.0, 5.0, 25.0], ['Anto Saputra', 2, 1800.0, 3.0, 30.0]], $t['baris']);
        $this->assertSame('Rasio = beban terhadap batas harian staf; makin mirip antarstaf, makin merata.', $t['catatan']);

        $q = ['periode' => 'rentang', 'dari' => '2026-10-09', 'sampai' => '2026-10-11'];
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.operasional', $q))->assertOk()
            ->assertSee('Housekeeping per staf (5 tugas selesai)')->assertDontSee('dua orang')
            ->assertSeeInOrder(['Rahmat Hidayat', '25,0%', 'Anto Saputra', '30,0%', 'Rasio = beban terhadap batas harian staf']);
        $csv = $this->actingAs($this->akun('manager'))->get(route('staf.laporan.operasional', [...$q, 'format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString("\"Rahmat Hidayat\";3;30;5;25\n\"Anto Saputra\";2;30;3;30\n\"Rasio = beban terhadap batas harian staf; makin mirip antarstaf, makin merata.\"", $csv);
    }

    /* ---------------- 6. Hak akses ---------------- */

    public function test_LP08_hanya_manager(): void
    {
        foreach (['pendapatan', 'hunian', 'pelanggan', 'operasional'] as $laporan) {
            foreach (['fo', 'fnb', 'hk', 'admin'] as $akun) {
                $this->actingAs($this->akun($akun))->get(route('staf.laporan.'.$laporan))->assertForbidden();
            }
            $this->actingAs($this->akun('manager'))->get(route('staf.laporan.'.$laporan))->assertOk()->assertSee('dibanding');
        }
    }

    public function test_LP12_kalimat_tujuan_tampil_di_bawah_judul_grafik_tabel_dan_kartu(): void
    {
        $q = ['periode' => 'rentang', 'dari' => '2026-10-01', 'sampai' => '2026-10-12'];
        $harap = [
            'pendapatan' => ['Menunjukkan sumber pendapatan terbesar: kamar, makanan, laundry, atau aula.',
                'Membandingkan pembayaran tunai dan non-tunai untuk mencocokkan kas harian.',
                'Membandingkan pendapatan yang dihasilkan dengan uang yang benar-benar sudah diterima; selisihnya masih berupa piutang.'],
            'hunian' => ['Melihat seberapa penuh wisma dan hari ramai atau sepi untuk mengatur harga dan jadwal staf.',
                'Harga rata-rata kamar yang berhasil dijual, termasuk dampak potongan harga instansi.',
                'Pendapatan kamar dibagi semua kamar tersedia; menggabungkan tingkat hunian dan harga dalam satu angka.',
                'Menunjukkan tipe kamar yang paling dan paling kurang laku.', 'Menunjukkan penjualan yang hilang dan penyebabnya.'],
            'pelanggan' => ['Melihat apakah wisma berhasil menarik tamu baru dan membuat tamu kembali.',
                'Melihat seberapa besar ketergantungan wisma pada instansi, diukur dari kamar yang benar-benar terpakai.',
                'Pelanggan dengan nilai transaksi terbesar untuk prioritas pelayanan.',
                'Tagihan instansi yang belum dibayar, dikelompokkan menurut lamanya.'],
            'operasional' => ['Melihat volume kerja dapur dan laundry untuk mengatur jadwal staf.', 'Menu yang paling banyak dipesan untuk persiapan bahan.',
                'Melihat apakah pembagian tugas otomatis (Greedy) membuat beban petugas merata.',
                'Jumlah kerusakan, lama penanganan, dan biayanya.',
                'Memeriksa apakah tugas pembersihan terbagi merata (hasil pembagian Greedy).'],
        ];
        foreach ($harap as $jenis => $kalimat) {
            $res = $this->actingAs($this->akun('manager'))->get(route('staf.laporan.'.$jenis, $q))->assertOk()->assertSee('data-tujuan', false);
            foreach ($kalimat as $k) {
                $res->assertSee($k);
            }
        }
    }
}
