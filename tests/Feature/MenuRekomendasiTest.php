<?php

namespace Tests\Feature;

use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Rekomendasi chef: penanda services.is_recommended (bukan kelompok menu) yang diatur Admin di tab Menu Rekomendasi,
 * tampil di bagian Rekomendasi Chef halaman Resto (dan tetap di kelompok aslinya), didahulukan di beranda.
 * Kelompok "Non Kafein" kini "Non Kopi".
 */
class MenuRekomendasiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private Service $esKopi;

    private Service $kopiHitam;

    private Service $matcha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        $menu = fn (string $kode, string $nama, string $grup, bool $rekomendasi = false) => Service::create(['code' => $kode, 'name' => $nama,
            'category' => 'fnb', 'menu_group' => $grup, 'department' => 'fnb', 'unit' => 'gelas', 'price' => 25000, 'is_active' => true, 'is_recommended' => $rekomendasi]);
        // Urutan id seperti data lama: menu rekomendasi dulu berada di baris teratas
        $this->esKopi = $menu('REK01', 'Es Kopi Regal', 'Kopi', true);
        $this->matcha = $menu('REK03', 'Matcha Ice', 'Non Kopi', true);
        $menu('JUS01', 'Jus Alpukat', 'Jus Buah');
        $this->kopiHitam = $menu('KOP01', 'Kopi Hitam', 'Kopi');
        $menu('NCF01', 'Lemonade Ice', 'Non Kopi');
        $menu('MKN01', 'Nasi Goreng', 'Makanan Utama');
        // Semua menu bukan menu baru (lebih dari 30 hari)
        Service::query()->update(['created_at' => now()->subMonths(2)]);
    }

    /** Isi satu bagian kelompok di halaman Resto. */
    private function bagian(string $html, string $slug): string
    {
        return Str::before(Str::after($html, 'id="grup-'.$slug.'"'), '<section id="grup-');
    }

    /** Baris menu (article) yang memuat nama itu di sebuah bagian. */
    private function baris(string $bagian, string $nama): string
    {
        return collect(explode('<article', $bagian))->first(fn ($a) => str_contains($a, $nama)) ?? '';
    }

    public function test_R01_resto_bagian_rekomendasi_chef_dan_lencana_di_kelompok_asli(): void
    {
        $html = $this->get(route('menu'))->assertOk()
            ->assertSee('Rekomendasi Chef')->assertSee('Pilihan dapur kami')->assertSee('data-judul-chef', false)
            // Rekomendasi Chef paling atas, lalu kelompok mengikuti menu cetak (bukan ikut naik karena menu rekomendasi)
            ->assertSeeInOrder(['id="grup-rekomendasi-chef"', 'id="grup-jus-buah"', 'id="grup-kopi"', 'id="grup-non-kopi"', 'id="grup-makanan-utama"'], false)
            ->assertSee('Non Kopi')->assertDontSee('Non Kafein')
            ->getContent();

        $chef = $this->bagian($html, 'rekomendasi-chef');
        $this->assertStringContainsString('Es Kopi Regal', $chef);
        $this->assertStringContainsString('Matcha Ice', $chef);
        foreach (['Kopi Hitam', 'Lemonade Ice', 'Nasi Goreng', 'Jus Alpukat'] as $bukan) {
            $this->assertStringNotContainsString($bukan, $chef);
        }

        // Tetap di kelompok aslinya dengan lencana topi chef; menu tanpa tanda tidak berlencana
        $kopi = $this->bagian($html, 'kopi');
        $this->assertStringContainsString('data-lencana-chef', $this->baris($kopi, 'Es Kopi Regal'));
        $this->assertStringContainsString('Rekomendasi Chef', $this->baris($kopi, 'Es Kopi Regal'));
        $this->assertStringNotContainsString('data-lencana-chef', $this->baris($kopi, 'Kopi Hitam'));
        $this->assertStringContainsString('data-lencana-chef', $this->baris($this->bagian($html, 'non-kopi'), 'Matcha Ice'));
        // Kopi masuk daftar minuman (ikon dan label kelompok)
        $this->assertStringContainsString('Minuman', $kopi);
    }

    public function test_R02_tanpa_menu_rekomendasi_bagian_dan_tab_disembunyikan(): void
    {
        Service::query()->update(['is_recommended' => false]);
        $this->get(route('menu'))->assertOk()->assertDontSee('id="grup-rekomendasi-chef"', false)
            ->assertDontSee('Rekomendasi Chef')->assertDontSee('data-lencana-chef', false)->assertSee('id="grup-kopi"', false);
    }

    public function test_R03_tab_menu_rekomendasi_admin_menyimpan_sakelar(): void
    {
        $sarapan = Service::create(['code' => Service::SARAPAN_TAMBAHAN, 'name' => 'Sarapan Tambahan', 'category' => 'fnb', 'menu_group' => 'Tambahan',
            'department' => 'fnb', 'unit' => 'orang', 'price' => 80000, 'is_active' => true]);
        $cuci = Service::create(['code' => 'LDR01', 'name' => 'Cuci Kiloan', 'category' => 'laundry', 'department' => 'housekeeping', 'unit' => 'kg', 'price' => 10000, 'is_active' => true]);
        $admin = $this->akun('admin');

        $html = $this->actingAs($admin)->get(route('staf.layanan.index', ['tab' => 'rekomendasi']))->assertOk()
            ->assertSee('Menu Rekomendasi')->assertSee('2</span> menu direkomendasikan', false)->assertSee('Pilih 3–6 menu')
            ->assertSee('placeholder="Cari menu atau kelompok"', false)
            ->assertSee('data-sakelar-rekomendasi="'.$this->kopiHitam->id.'"', false)
            // Hanya menu F&B aktif (bukan laundry, bukan tambahan pemesanan kamar)
            ->assertDontSee('data-sakelar-rekomendasi="'.$cuci->id.'"', false)->assertDontSee('data-sakelar-rekomendasi="'.$sarapan->id.'"', false)
            // Daftar menu biasa: ikon topi chef di samping nama
            ->assertSee('data-ikon-rekomendasi', false)
            ->assertDontSee('Non Kafein')->assertDontSee('Contoh: Rekomendasi')
            ->getContent();
        // Halaman formulir ubah menu: kotak centang rekomendasi chef dan kelompok menu yang ada
        $this->get(route('staf.layanan.edit', $this->kopiHitam))->assertOk()
            ->assertSee('Rekomendasi chef')->assertSee('Tampilkan sebagai rekomendasi')->assertSee('Non Kopi')->assertSee('data-isian-rekomendasi', false);
        $this->assertSame(2, substr_count($html, 'data-ikon-rekomendasi'));
        $this->assertStringContainsString('aria-checked="true"', Str::before(Str::after($html, 'data-menu-rekomendasi="'.$this->esKopi->id.'"'), '</li>'));
        $this->assertStringContainsString('aria-checked="false"', Str::before(Str::after($html, 'data-menu-rekomendasi="'.$this->kopiHitam->id.'"'), '</li>'));

        // Sakelar langsung tersimpan
        $this->actingAs($admin)->patchJson(route('staf.layanan.rekomendasi', $this->kopiHitam), ['rekomendasi' => true])
            ->assertOk()->assertExactJson(['rekomendasi' => true, 'jumlah' => 3, 'pesan' => 'Disimpan']);
        $this->assertTrue($this->kopiHitam->fresh()->is_recommended);
        $this->actingAs($admin)->patchJson(route('staf.layanan.rekomendasi', $this->esKopi), ['rekomendasi' => false])
            ->assertOk()->assertJsonPath('jumlah', 2);
        $this->assertFalse($this->esKopi->fresh()->is_recommended);
        $this->get(route('menu'))->assertSee('Kopi Hitam');
        $this->assertSame(['Matcha Ice', 'Kopi Hitam'], Service::menuKafe()->rekomendasi()->orderBy('id')->pluck('name')->all());

        // Bukan menu F&B aktif ditolak
        $this->actingAs($admin)->patchJson(route('staf.layanan.rekomendasi', $cuci), ['rekomendasi' => true])->assertStatus(422);
        $this->actingAs($admin)->patchJson(route('staf.layanan.rekomendasi', $sarapan), ['rekomendasi' => true])->assertStatus(422);
        $this->assertFalse($cuci->fresh()->is_recommended);
    }

    public function test_R04_formulir_menu_menyimpan_kotak_centang_dan_menolak_kelompok_rekomendasi(): void
    {
        $admin = $this->akun('admin');
        $isi = ['code' => 'KOP02', 'name' => 'Kopi Tubruk', 'category' => 'fnb', 'menu_group' => 'Kopi', 'department' => 'fnb', 'unit' => 'gelas', 'price' => 15000];

        $this->actingAs($admin)->postJson(route('staf.layanan.store'), $isi + ['is_recommended' => '1'])->assertOk();
        $this->assertTrue(Service::where('code', 'KOP02')->sole()->is_recommended);

        // Tanpa centang: bukan rekomendasi lagi; kategori selain F&B tidak bisa direkomendasikan
        $this->actingAs($admin)->putJson(route('staf.layanan.update', Service::where('code', 'KOP02')->sole()), $isi)->assertOk();
        $this->assertFalse(Service::where('code', 'KOP02')->sole()->is_recommended);
        $this->actingAs($admin)->postJson(route('staf.layanan.store'), ['code' => 'LDR02', 'name' => 'Setrika', 'category' => 'laundry', 'department' => 'housekeeping',
            'unit' => 'kg', 'price' => 5000, 'is_recommended' => '1'])->assertOk();
        $this->assertFalse(Service::where('code', 'LDR02')->sole()->is_recommended);

        // "Rekomendasi" bukan kelompok menu lagi
        $this->actingAs($admin)->postJson(route('staf.layanan.store'), ['menu_group' => 'Rekomendasi', 'code' => 'KOP03'] + $isi)
            ->assertUnprocessable()->assertJsonValidationErrors(['menu_group']);
    }

    public function test_R05_selain_admin_ditolak(): void
    {
        foreach (['manager', 'fnb', 'fo'] as $peran) {
            $this->actingAs($this->akun($peran))->patchJson(route('staf.layanan.rekomendasi', $this->kopiHitam), ['rekomendasi' => true])->assertForbidden();
            $this->actingAs($this->akun($peran))->get(route('staf.layanan.index', ['tab' => 'rekomendasi']))->assertForbidden();
        }
        $this->assertFalse($this->kopiHitam->fresh()->is_recommended);
        auth()->logout();
        $this->patchJson(route('staf.layanan.rekomendasi', $this->kopiHitam), ['rekomendasi' => true])->assertRedirect();
    }

    public function test_R06_beranda_mendahulukan_menu_rekomendasi_lalu_menu_baru(): void
    {
        // Menu baru (id lebih kecil dari menu rekomendasi berikutnya) tetap di belakang menu rekomendasi
        $baru = Service::create(['code' => 'TEH09', 'name' => 'Teh Serai', 'category' => 'fnb', 'menu_group' => 'Teh', 'department' => 'fnb', 'unit' => 'gelas', 'price' => 12000, 'is_active' => true]);
        $this->kopiHitam->update(['is_recommended' => true]);

        $halaman = $this->get(route('home'))->assertOk();
        $this->assertSame(['Es Kopi Regal', 'Matcha Ice', 'Kopi Hitam', 'Teh Serai'], $halaman->viewData('menus')->pluck('name')->all());
        $this->assertSame(3, substr_count($halaman->getContent(), 'data-lencana-chef'));
        $this->assertTrue($baru->isNew());
    }
}
