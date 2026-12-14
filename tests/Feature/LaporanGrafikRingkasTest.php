<?php

namespace Tests\Feature;

use App\Livewire\Staf\Pelanggan\DaftarPelanggan;
use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Services\Laporan\GrafikPertumbuhan;
use App\Services\Laporan\LaporanHunian;
use App\Services\Laporan\LaporanOperasional;
use App\Services\Laporan\LaporanPelanggan;
use App\Services\Laporan\LaporanPendapatan;
use App\Services\Laporan\Periode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Keputusan pemilik: grafik Laporan dikurangi menjadi yang paling berdampak (Pendapatan per kategori, Okupansi, Tamu baru
 * dan berulang + Malam kamar B2B/B2C, Pesanan F&B dan laundry + Beban housekeeping per staf). Kartu dan tabel tetap.
 */
class LaporanGrafikRingkasTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const Q = ['periode' => 'rentang', 'dari' => '2026-10-01', 'sampai' => '2026-10-12'];

    private int $no = 0;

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

    private function halaman(string $jenis)
    {
        return $this->actingAs($this->akun('manager'))->get(route('staf.laporan.'.$jenis, self::Q))->assertOk();
    }

    /** @return list<string> kunci data-grafik di halaman */
    private function kunciGrafik(string $html): array
    {
        preg_match_all('/data-grafik="([^"]+)"/', $html, $m);

        return $m[1];
    }

    private function pdf(object $laporan): string
    {
        $p = Periode::buat('rentang', self::Q['dari'], self::Q['sampai']);

        return view('pdf.laporan', ['d' => $laporan->dokumen($p), 'p' => $p])->render();
    }

    /** Tugas housekeeping selesai 10 Okt untuk satu staf. */
    private function tugas(int $staf, float $poin, string $kamar): void
    {
        $id = DB::table('housekeeping_tasks')->insertGetId(['room_id' => $this->kamar($kamar)->id, 'task_date' => '2026-10-10', 'workload_point' => $poin,
            'status' => 'completed', 'started_at' => '2026-10-10 09:00:00', 'completed_at' => '2026-10-10 09:30:00']);
        DB::table('housekeeping_task_assignees')->insert(['housekeeping_task_id' => $id, 'user_id' => $staf, 'workload_share' => $poin]);
    }

    public function test_GR01_pendapatan_hanya_grafik_per_kategori_tanpa_grafik_batang_css(): void
    {
        $html = $this->halaman('pendapatan')->assertSee('Pendapatan per kategori')->assertDontSee('data-grafik-batang', false)->getContent();
        $this->assertSame(['keuangan-kategori'], $this->kunciGrafik($html));
        $this->assertStringNotContainsString('keuangan-metode', $html);
        $this->assertStringNotContainsString('keuangan-piutang', $html);
        // Tabel tetap
        $this->assertStringContainsString('Kas masuk per metode', $html);
    }

    public function test_GR02_hunian_hanya_okupansi_dan_pelanggan_dua_grafik(): void
    {
        $this->assertSame(['hunian-okupansi'], $this->kunciGrafik($this->halaman('hunian')->assertDontSee('data-grafik-batang', false)->getContent()));
        $this->assertSame(['pelanggan-kunjungan', 'pelanggan-segmen'], $this->kunciGrafik($this->halaman('pelanggan')->assertDontSee('data-grafik-batang', false)->getContent()));
    }

    public function test_GR03_operasional_pesanan_dua_seri_dan_beban_housekeeping_per_staf(): void
    {
        $tamu = Customer::create(['full_name' => 'Tamu Resto', 'phone' => '085211007701'])->id;
        $layanan = fn (string $k) => DB::table('services')->insertGetId(['code' => strtoupper($k).(++$this->no), 'name' => 'Uji '.$k, 'category' => $k,
            'department' => $k === 'fnb' ? 'fnb' : 'housekeeping', 'unit' => $k === 'fnb' ? 'porsi' : 'kg', 'price' => 10000, 'is_active' => 1]);
        [$menu, $cuci] = [$layanan('fnb'), $layanan('laundry')];
        $pesan = function (int $layanan, string $tanggal, string $status = 'delivered') use ($tamu) {
            $id = DB::table('service_orders')->insertGetId(['order_code' => 'ORD-G'.(++$this->no), 'customer_id' => $tamu, 'order_type' => 'outside_guest', 'serving_type' => 'take_away',
                'payment_mode' => 'pay_now', 'order_date' => $tanggal.' 10:00:00', 'status' => $status, 'access_token' => ServiceOrder::tokenBaru()]);
            DB::table('service_order_items')->insert(['service_order_id' => $id, 'service_id' => $layanan, 'quantity' => 1, 'unit_price' => 10000, 'subtotal' => 10000]);
        };
        $pesan($menu, '2026-10-03');
        $pesan($menu, '2026-10-05');
        $pesan($menu, '2026-10-05', 'cancelled');
        $pesan($cuci, '2026-10-05');

        // Rahmat (id 6): 2 kosong kotor (poin 1) + 2 terisi kotor (poin 0,5) = 3 poin; Anto (id 9): 1 kosong kotor = 1 poin
        $this->tugas(6, 1, '101');
        $this->tugas(6, 1, '102');
        $this->tugas(6, 0.5, '103');
        $this->tugas(6, 0.5, '104');
        $this->tugas(9, 1, '105');

        $res = $this->halaman('operasional');
        $this->assertSame(['layanan-pesanan'], $this->kunciGrafik($res->getContent()));
        $res->assertSee('Pesanan F&amp;B dan laundry', false)->assertDontSee('Pesanan F&amp;B dan laundry per hari', false)
            ->assertSee('data-grafik-batang="Beban housekeeping per staf"', false)
            ->assertSee('Melihat apakah pembagian tugas otomatis (Greedy) membuat beban petugas merata.')
            ->assertSee('Rata-rata 2 poin per staf · selisih terbesar dan terkecil 2 poin.')
            ->assertSee('Housekeeping per staf (5 tugas selesai)');

        $p = Periode::buat('rentang', self::Q['dari'], self::Q['sampai']);
        $g = collect(app(GrafikPertumbuhan::class)->layanan($p))->sole();
        $this->assertSame(['batang', ['Pesanan F&B', 'Pesanan laundry']], [$g['jenis'], array_column($g['seri'], 'nama')]);
        $this->assertSame([2.0, 1.0], [array_sum($g['seri'][0]['nilai']), array_sum($g['seri'][1]['nilai'])]);
        $this->assertSame(['Pesanan', 3.0], [$g['total']['label'], $g['total']['nilai']]);

        $hk = collect(app(LaporanOperasional::class)->dokumen($p)['grafik'])->firstWhere('judul', 'Beban housekeeping per staf');
        $this->assertTrue($hk['web']);
        $this->assertSame(['Anto Saputra', 'Rahmat Hidayat'], $hk['label']);
        $this->assertSame(['Kosong kotor (poin 1)', 'Terisi kotor (poin 0,5)'], array_column($hk['seri'], 'nama'));
        $this->assertSame([[1.0, 2.0], [0.0, 1.0]], array_column($hk['seri'], 'nilai'));
    }

    public function test_GR04_daftar_pelanggan_tanpa_grafik_tautan_laporan_untuk_manager(): void
    {
        Livewire::actingAs($this->akun('manager'))->test(DaftarPelanggan::class)
            ->assertDontSee('data-grafik-pelanggan', false)->assertDontSee('data-grafik=', false)
            ->assertSee('data-tautan-laporan-pelanggan', false)->assertSee('Laporan pelanggan lengkap');
        Livewire::actingAs($this->akun('fo'))->test(DaftarPelanggan::class)->assertDontSee('Laporan pelanggan lengkap');
    }

    public function test_GR05_pdf_tiap_laporan_berisi_grafik_yang_dipertahankan(): void
    {
        $this->tugas(6, 1, '101');

        $pendapatan = $this->pdf(app(LaporanPendapatan::class));
        $this->assertStringContainsString('Pendapatan per kategori per hari', $pendapatan);
        $this->assertStringContainsString('Okupansi per hari', $this->pdf(app(LaporanHunian::class)));
        $this->assertStringContainsString('Malam kamar B2B dan B2C', $this->pdf(app(LaporanPelanggan::class)));
        $operasional = $this->pdf(app(LaporanOperasional::class));
        $this->assertStringContainsString('Pesanan F&amp;B dan laundry per hari', $operasional);
        $this->assertStringContainsString('Beban housekeeping per staf', $operasional);
        $this->assertStringContainsString('Rata-rata 1 poin per staf', $operasional);

        foreach (['pendapatan', 'hunian', 'pelanggan', 'operasional'] as $jenis) {
            $this->actingAs($this->akun('manager'))->get(route('staf.laporan.'.$jenis, [...self::Q, 'format' => 'pdf']))
                ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
    }
}
