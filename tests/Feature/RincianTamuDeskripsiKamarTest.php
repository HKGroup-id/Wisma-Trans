<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DaftarKamar;
use App\Livewire\Tamu\DetailKamar;
use App\Livewire\Tamu\PesanKamar;
use App\Models\RoomType;
use App\Support\PilihanKamar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Kotak Tamu di kartu "Pesan kamar" (baris utama dan rincian per kamar dari ?tamu=), rincian yang sama di kartu Pesanan Anda,
 * dan deskripsi tipe kamar: paragraf pertama di kartu, semua paragraf di bawah judul halaman detail (bagian Fasilitas kamar tanpa teks deskripsi).
 */
class RincianTamuDeskripsiKamarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    /** Isi kotak Tamu (dari tombol sampai akhir tombol) di halaman detail. */
    private function kotakTamu(string $tamu): string
    {
        $html = $this->get(route('kamar.tipe', ['kode' => 'std', 'masuk' => '2026-10-10', 'keluar' => '2026-10-12', 'tamu' => $tamu]))->assertOk()->getContent();

        return Str::before(Str::after(Str::after($html, 'data-kotak-pesan'), '<span class="wt-micro-label block">Tamu</span>'), '</button>');
    }

    public function test_RT01_tamu_beberapa_kamar_baris_utama_dan_rincian_per_kamar(): void
    {
        $kotak = $this->kotakTamu('2-0_4-0');
        $this->assertStringContainsString('data-ringkas-tamu>6 dewasa · 2 kamar</span>', $kotak);
        $rincian = Str::after($kotak, 'data-rincian-tamu');
        $this->assertStringContainsString('Kamar 1 · 2 dewasa</span>', $rincian);
        $this->assertStringContainsString('Kamar 2 · 4 dewasa</span>', $rincian);
        // Rincian dari server disembunyikan Alpine lalu diganti daftar dari susunan di panel (ikut berubah saat tamu diubah)
        $this->assertStringContainsString('x-for="(baris, i) in rincianTamu"', $rincian);

        $kotak = $this->kotakTamu('2-1_4-0');
        $this->assertStringContainsString('6 dewasa · 1 anak · 2 kamar', $kotak);
        $this->assertStringContainsString('Kamar 1 · 2 dewasa, 1 anak', $kotak);
        $this->assertStringContainsString('Kamar 2 · 4 dewasa</span>', $kotak);
    }

    public function test_RT02_satu_kamar_cukup_baris_utama_dan_ikon_panah_tidak_pudar(): void
    {
        $kotak = $this->kotakTamu('2-1');
        $this->assertStringContainsString('2 dewasa · 1 anak · 1 kamar', $kotak);
        $this->assertStringNotContainsString('Kamar 1 ·', $kotak);
        $this->assertMatchesRegularExpression('/data-rincian-tamu\s+style="display: none"/', $kotak);
        // Panah memakai ikon garis berwarna clay seperti ikon lain, bukan gambar dengan opacity
        $this->assertStringNotContainsString('opacity-60', $kotak);
        $this->assertStringContainsString('text-clay-600 transition-transform', $kotak);

        $this->assertSame([], PilihanKamar::rincianSusunan([['dewasa' => 2, 'anak' => 0]]));
        $this->assertSame(['Kamar 1 · 1 dewasa', 'Kamar 2 · 3 dewasa, 2 anak'], PilihanKamar::rincianSusunan([['dewasa' => 1, 'anak' => 0], ['dewasa' => 3, 'anak' => 2]]));
        $this->assertSame('4 dewasa · 2 anak · 2 kamar', PilihanKamar::ringkasSusunan([['dewasa' => 1, 'anak' => 0], ['dewasa' => 3, 'anak' => 2]]));
    }

    public function test_RT03_halaman_pemesanan_kartu_pesanan_anda_memuat_rincian_per_kamar(): void
    {
        $lw = Livewire::withQueryParams(['masuk' => '2026-10-10', 'keluar' => '2026-10-12', 'tamu' => '2-1_2-0', 'pilihan' => 'DLX,DLX', 'kasur' => 'king,king'])
            ->test(PesanKamar::class, ['kode' => 'dlx']);
        $lw->assertSeeHtmlInOrder(['Pesanan Anda', '2 kamar · 4 dewasa, 1 anak', 'data-rincian-tamu', 'Kamar 1 · 2 dewasa, 1 anak', 'Kamar 2 · 2 dewasa', 'Deluxe Room × 2']);

        // Satu kamar: tanpa rincian
        Livewire::withQueryParams(['masuk' => '2026-10-10', 'keluar' => '2026-10-12', 'tamu' => '2-0', 'pilihan' => 'DLX', 'kasur' => 'king'])
            ->test(PesanKamar::class, ['kode' => 'dlx'])->assertSee('1 kamar · 2 dewasa')->assertDontSee('data-rincian-tamu', false);
    }

    public function test_RT04_deskripsi_paragraf_pertama_di_kartu_semua_paragraf_di_bawah_judul_tentang_hanya_fasilitas(): void
    {
        $pertama = 'Kamar nyaman dan bersih untuk istirahat setelah perjalanan dinas atau liburan singkat. Pilihan tepat dengan harga terbaik.';
        RoomType::where('code', 'STD')->update(['description' => $pertama."\r\n\r\nParagraf kedua tentang kasur & <b>kapasitas</b>.\n\n\n  Paragraf ketiga tentang lokasi.  "]);

        $std = RoomType::where('code', 'STD')->first();
        $this->assertSame($pertama, $std->deskripsiSingkat());
        $this->assertSame([$pertama, 'Paragraf kedua tentang kasur & <b>kapasitas</b>.', 'Paragraf ketiga tentang lokasi.'], $std->paragrafDeskripsi());
        $this->assertSame([], (new RoomType)->paragrafDeskripsi());

        // Kartu di daftar kamar: hanya paragraf pertama
        Livewire::test(DaftarKamar::class)->assertSee($pertama)->assertDontSee('Paragraf kedua')->assertDontSee('Paragraf ketiga');

        // Detail: semua paragraf berurutan di bawah judul (HTML di-escape); bagian Fasilitas kamar hanya ubin fasilitas, tanpa teks diulang
        $html = Livewire::test(DetailKamar::class, ['kode' => 'std'])->html();
        $pembuka = Str::before(Str::after($html, 'data-pembuka-kamar>'), '</div>');
        $this->assertSame(3, substr_count($pembuka, '<p '));
        $this->assertTrue(strpos($pembuka, $pertama) < strpos($pembuka, 'Paragraf kedua tentang kasur &amp; &lt;b&gt;kapasitas&lt;/b&gt;.'));
        $this->assertTrue(strpos($pembuka, 'Paragraf kedua') < strpos($pembuka, 'Paragraf ketiga tentang lokasi.'));
        $this->assertSame(1, substr_count($html, $pertama));
        $this->assertStringNotContainsString('<b>kapasitas</b>', $html);
        $this->assertStringNotContainsString('data-deskripsi-kamar', $html);
        $this->assertStringNotContainsString('data-baca-selengkapnya', $html);
        $tentang = Str::before(Str::after($html, 'data-tentang-kamar'), '</section>');
        $this->assertStringContainsString('data-fasilitas-kamar', $tentang);
        $this->assertStringNotContainsString('Paragraf', $tentang);
    }
}
