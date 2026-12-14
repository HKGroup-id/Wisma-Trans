<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Service;
use App\Services\Pelanggan\RekomendasiMenu;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * "Rekomendasi untuk Anda" di halaman Resto (RekomendasiMenu): maks. 3 menu dari riwayat (per pesanan, seri: terbaru),
 * sisanya menu sejenis paling laris, lalu terlaris umum; menu habis/tidak aktif/tanpa harga dilewati; hanya untuk tamu
 * yang dikenali dan pernah memesan, sedangkan Menu Terlaris selalu tampil.
 */
class RekomendasiMenuTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $n = 0;

    /** @var array<string, Service> */
    private array $m = [];

    private Customer $lain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-10-12 10:00:00');
        $this->withoutVite();
        // Menu contoh sendiri: menu F&B lain dinonaktifkan supaya urutan laris pasti
        DB::table('services')->where('category', 'fnb')->update(['is_active' => false]);
        foreach ([
            'NG' => ['Nasi Goreng', 'Makanan Utama'], 'MG' => ['Mie Goreng', 'Makanan Utama'], 'AY' => ['Ayam Bakar', 'Makanan Utama'],
            'KS' => ['Kopi Susu', 'Kopi'], 'KG' => ['Kopi Gula Aren', 'Kopi'], 'TM' => ['Teh Manis', 'Teh'], 'ET' => ['Es Teh Lemon', 'Teh'],
            'JM' => ['Jus Mangga', 'Jus Buah'],
        ] as $kode => [$nama, $grup]) {
            $this->m[$kode] = Service::create(['code' => 'RK'.$kode, 'name' => $nama, 'category' => 'fnb', 'menu_group' => $grup, 'department' => 'fnb',
                'unit' => 'porsi', 'price' => 20000, 'is_active' => true]);
        }
        // Laris umum (tamu lain): Jus Mangga 9, Mie Goreng 6, Teh Manis 5, Ayam Bakar 3, Kopi Gula Aren 2
        $this->lain = $this->pelanggan('Tamu Lain');
        foreach (['JM' => 9, 'MG' => 6, 'TM' => 5, 'AY' => 3, 'KG' => 2] as $kode => $porsi) {
            $this->pesan($this->lain, [$kode => $porsi], '2026-09-01 12:00:00');
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pelanggan(string $nama): Customer
    {
        return Customer::create(['full_name' => $nama, 'phone' => '081355'.str_pad((string) ++$this->n, 2, '0', STR_PAD_LEFT).'4321']);
    }

    /** Satu pesanan berisi beberapa menu [kode => porsi]. */
    private function pesan(Customer $c, array $isi, string $waktu, string $status = 'delivered'): void
    {
        $o = DB::table('service_orders')->insertGetId(['order_code' => 'ORD-RK'.(++$this->n), 'order_type' => 'outside_guest', 'customer_id' => $c->id,
            'serving_type' => 'take_away', 'payment_mode' => 'pay_now', 'order_date' => $waktu, 'status' => $status]);
        foreach ($isi as $kode => $porsi) {
            DB::table('service_order_items')->insert(['service_order_id' => $o, 'service_id' => $this->m[$kode]->id, 'quantity' => $porsi,
                'unit_price' => 20000, 'subtotal' => $porsi * 20000]);
        }
    }

    /** @return list<string> nama menu rekomendasi */
    private function rekomendasi(Customer $c): array
    {
        Cache::flush();

        return app(RekomendasiMenu::class)->untuk($c)->pluck('name')->all();
    }

    public function test_RM01_satu_pesanan_satu_menu_satu_dari_riwayat_lalu_sejenis_dan_terlaris(): void
    {
        $budi = $this->pelanggan('Budi');
        $this->pesan($budi, ['NG' => 1], '2026-10-01 12:00:00');

        // Nasi Goreng (riwayat) + sejenis Makanan Utama paling laris (Mie Goreng, Ayam Bakar) + terlaris umum (Jus Mangga, Teh Manis)
        $this->assertSame(['Nasi Goreng', 'Mie Goreng', 'Ayam Bakar', 'Jus Mangga', 'Teh Manis'], $this->rekomendasi($budi));
    }

    public function test_RM02_lima_jenis_menu_tiga_dari_riwayat_dan_dua_sejenis(): void
    {
        $sari = $this->pelanggan('Sari');
        $this->pesan($sari, ['NG' => 1, 'KS' => 1], '2026-09-10 12:00:00');
        $this->pesan($sari, ['NG' => 1, 'KS' => 1, 'TM' => 1], '2026-09-20 12:00:00');
        $this->pesan($sari, ['NG' => 1, 'TM' => 1, 'MG' => 1], '2026-10-01 12:00:00');
        $this->pesan($sari, ['KG' => 1], '2026-10-02 12:00:00');

        // Riwayat: Nasi Goreng 3 pesanan; Teh Manis dan Kopi Susu seri 2 (Teh Manis lebih baru); sejenis yang belum pernah
        // dipesan: Ayam Bakar (Makanan Utama, laris 3) lalu Es Teh Lemon (Teh, belum terjual)
        $this->assertSame(['Nasi Goreng', 'Teh Manis', 'Kopi Susu', 'Ayam Bakar', 'Es Teh Lemon'], $this->rekomendasi($sari));
    }

    public function test_RM03_enam_menu_seri_tiga_yang_terbaru(): void
    {
        $dodi = $this->pelanggan('Dodi');
        foreach (['NG', 'MG', 'AY', 'KS', 'KG', 'TM'] as $i => $kode) {
            $this->pesan($dodi, [$kode => 1], '2026-09-0'.($i + 1).' 12:00:00');
        }

        $this->assertSame(['Teh Manis', 'Kopi Gula Aren', 'Kopi Susu'], array_slice($this->rekomendasi($dodi), 0, 3));
    }

    public function test_RM04_menu_habis_tidak_aktif_dan_tanpa_harga_dilewati(): void
    {
        $eka = $this->pelanggan('Eka');
        $this->pesan($eka, ['NG' => 1], '2026-09-01 12:00:00');
        $this->pesan($eka, ['NG' => 1], '2026-09-02 12:00:00');
        $this->pesan($eka, ['KS' => 1], '2026-09-03 12:00:00');
        // Pesanan batal tidak dihitung
        $this->pesan($eka, ['JM' => 1], '2026-09-04 12:00:00', 'cancelled');
        $this->m['NG']->update(['is_sold_out' => true]);
        $this->m['MG']->update(['is_active' => false]);
        $this->m['AY']->update(['price' => null]);

        $hasil = $this->rekomendasi($eka);
        $this->assertSame(['Kopi Susu', 'Kopi Gula Aren'], array_slice($hasil, 0, 2));
        $this->assertCount(5, $hasil);
        foreach (['Nasi Goreng', 'Mie Goreng', 'Ayam Bakar'] as $dilewati) {
            $this->assertNotContains($dilewati, $hasil);
        }
    }

    public function test_RM05_hitungan_per_pesanan_bukan_per_porsi(): void
    {
        $fani = $this->pelanggan('Fani');
        $this->pesan($fani, ['NG' => 10], '2026-10-01 12:00:00');
        $this->pesan($fani, ['KS' => 1], '2026-09-01 12:00:00');
        $this->pesan($fani, ['KS' => 1], '2026-09-02 12:00:00');

        $this->assertSame(['Kopi Susu', 'Nasi Goreng'], array_slice($this->rekomendasi($fani), 0, 2));
        $this->assertSame([], $this->rekomendasi($this->pelanggan('Belum Pernah Memesan')));
    }

    public function test_RM06_halaman_resto_rekomendasi_hanya_untuk_tamu_dikenali_dan_menu_terlaris_selalu_tampil(): void
    {
        // Pengunjung tidak login: tanpa Rekomendasi, Menu Terlaris tetap ada
        $this->sebagaiTamu();
        $html = $this->get(route('menu'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-bagian-menu="rekomendasi"', $html);
        $this->assertStringNotContainsString('Rekomendasi untuk Anda', $html);
        $this->assertStringContainsString('data-bagian-menu="terlaris"', $html);

        // Tamu login tanpa riwayat pesanan: tanpa Rekomendasi
        $akun = $this->tamuMasuk();
        $gita = $this->pelanggan('Gita');
        DB::table('customers')->where('id', $gita->id)->update(['user_id' => $akun->id]);
        $html = $this->actingAs($akun)->get(route('menu'))->assertOk()->getContent();
        $this->assertStringNotContainsString('data-bagian-menu="rekomendasi"', $html);
        $this->assertStringContainsString('data-bagian-menu="terlaris"', $html);

        // Setelah memesan: Rekomendasi di atas Menu Terlaris, kartu tanpa peringkat dan tanpa label
        $this->pesan($gita, ['KS' => 1], '2026-10-01 12:00:00');
        Cache::flush();
        $html = $this->actingAs($akun)->get(route('menu'))->assertOk()->getContent();
        $this->assertStringContainsString('Pilihan untuk Anda', $html);
        $this->assertStringContainsString('Menu favorit Anda dan pilihan serupa yang mungkin Anda suka.', $html);
        $rek = Str::between($html, 'data-bagian-menu="rekomendasi"', 'data-bagian-menu="terlaris"');
        $this->assertStringContainsString('Rekomendasi untuk Anda', $rek);
        $this->assertStringContainsString('Kopi Susu', $rek);
        $this->assertSame(5, substr_count($rek, '<article'));
        $this->assertStringNotContainsString('#1', $rek);
        $this->assertStringNotContainsString('Dipesan', $rek);
        $this->assertStringNotContainsString('Mirip', $rek);
        $this->assertStringContainsString('#1', Str::after($html, 'data-bagian-menu="terlaris"'));
    }
}
