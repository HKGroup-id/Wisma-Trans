<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DetailKamar;
use App\Livewire\Tamu\PesanKamar;
use App\Models\RoomType;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Susunan halaman detail kamar (judul, galeri grid, Tentang kamar dengan strip fakta) dan kolom kanan halaman pesan kamar
 * (kartu Pesanan Anda dan kartu pembayaran).
 */
class TampilanPesanDetailKamarTest extends TestCase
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

    /** Beri tipe kamar sejumlah foto yang berkasnya ada. */
    private function foto(string $kode, int $n): void
    {
        Storage::fake('public');
        $path = [];
        for ($i = 1; $i <= $n; $i++) {
            Storage::disk('public')->put($path[] = "kamar-tipe/{$kode}-{$i}.jpg", 'isi');
        }
        RoomType::where('code', $kode)->update(['photos' => json_encode($path)]);
    }

    public function test_TP01_detail_kamar_judul_galeri_lalu_tentang_kamar_dengan_strip_fakta(): void
    {
        $this->foto('FAM', 13);

        $this->get(route('kamar.tipe', ['kode' => 'fam']))->assertOk()
            // Urutan: judul (dengan harga mulai), galeri, lalu isi dua kolom
            ->assertSeeInOrder(['Tipe kamar · FAM', '<h1', 'Family Room', 'Hingga 4 dewasa + 2 anak', 'Mulai dari', '/ kamar / malam',
                'data-galeri-detail', 'Lihat semua foto (13)', 'Tentang kamar', 'data-fakta-kamar', 'Fasilitas kamar', 'Pilih jenis kasur', 'Selama menginap',
                'Ketentuan menginap', 'Lokasi', 'data-kotak-pesan', 'Tipe kamar lain'], false)
            // Desktop 5 petak (grid 2fr 1fr 1fr), HP satu foto bergeser dengan penanda 1/13
            ->assertSee('lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]', false)->assertSee('1/13')
            // Strip fakta menggantikan empat kartu sorotan
            ->assertSeeInOrder(['Kapasitas', '4 dewasa + 2 anak', 'Kasur', '3 pilihan', 'Sarapan', '4 orang', 'Check-in', '14.00 – 12.00'])
            ->assertDontSee('Tipe ini')
            // Kotak pemesanan tanpa kepala cokelat
            ->assertSee('Pesan kamar')->assertDontSee('rounded-t-lg bg-brown-900', false);
        // Lapisan "Lihat semua foto" di foto kecil terakhir tablet (petak 3) dan desktop (petak 5)
        $this->assertSame(2, substr_count($this->get(route('kamar.tipe', ['kode' => 'fam']))->getContent(), 'data-lihat-semua-foto'));
    }

    public function test_TP02_galeri_menyesuaikan_jumlah_foto_dan_tanpa_foto_memakai_foto_bangunan(): void
    {
        // 3 foto: 1 besar + 2 kecil, tanpa grid lima petak
        $this->foto('FAM', 3);
        $this->get(route('kamar.tipe', ['kode' => 'fam']))->assertOk()
            ->assertSee('Lihat semua foto (3)')->assertSee('sm:grid-rows-2', false)
            ->assertDontSee('lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]', false);

        // Tanpa foto: foto bangunan setinggi galeri, bagian Tentang kamar dan strip fakta tetap ada
        RoomType::where('code', 'FAM')->update(['photos' => null]);
        $this->get(route('kamar.tipe', ['kode' => 'fam']))->assertOk()
            ->assertDontSee('data-galeri-detail', false)->assertSee('Foto kamar segera kami tambahkan')
            ->assertSee('sm:h-[320px]', false)->assertSee('lg:h-[400px]', false)
            ->assertSee('Tentang kamar')->assertSee('data-fakta-kamar', false);
    }

    public function test_TP03_kasur_dan_ketersediaan_di_kotak_pemesanan(): void
    {
        $this->foto('STD', 2);

        Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->test(DetailKamar::class, ['kode' => 'std'])
            ->assertSee('2 kasur single')->assertSee('hingga 2 dewasa + 1 anak')
            // Kartu kasur tanpa foto kasur memakai foto pertama tipe
            ->assertSee('alt="Foto Standard Room"', false)
            ->assertDontSee('kamar untuk tanggal ini')->assertSee('data-tombol-pilih-kasur', false);
    }

    public function test_TP04_pesan_kamar_kartu_pesanan_dan_kartu_pembayaran(): void
    {
        Service::create(['code' => 'EXB01', 'name' => 'Extra Bed', 'description' => 'Kasur tambahan.', 'category' => 'amenity', 'department' => 'housekeeping',
            'unit' => 'malam', 'price' => 100000, 'is_active' => true]);

        // Deluxe 2 kamar 10–12 Okt (460.000/malam): kamar 1 diberi extra bed
        $lw = Livewire::withQueryParams(['masuk' => '2026-10-10', 'keluar' => '2026-10-12', 'tamu' => '2-1_2-0', 'pilihan' => 'DLX,DLX', 'kasur' => 'king,king'])
            ->test(PesanKamar::class, ['kode' => 'dlx'])
            ->call('aturTambahan', 1, 'extra', 1);
        $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');
        $uangMuka = (float) $lw->viewData('uangMuka');

        $lw->assertSeeHtmlInOrder(['Pesanan Anda', 'Sab, 10 Okt', 'Sen, 12 Okt', '2 malam', '2 kamar', '4 dewasa, 1 anak', 'check-in 14.00 WITA',
            // Satu baris per tipe; subtotal termasuk extra bed (2 × 460.000 × 2 + 100.000 × 2)
            'Deluxe Room × 2', '2 King · 1 extra bed · sarapan 4 orang', $rp(2040000),
            'Lihat detail menginap', 'Batal gratis sampai Jum, 09 Okt 2026 pukul 14.00 WITA', 'Kebijakan',
            // Kartu pembayaran
            'Total menginap', 'Sisa dibayar saat check-out', 'Bayar sekarang', 'Belum memilih metode pembayaran', 'Pilih', 'Bayar '.$rp($uangMuka),
            'Pembayaran diproses aman oleh Midtrans'])
            ->assertSee('data-kartu-pesanan', false)->assertSee('data-tombol-bayar', false)->assertSee('data-lihat-detail', false)
            // Modal Detail menginap: kartu lengkap dan rincian harga
            ->assertSee('data-modal-detail', false)->assertSee('(2x) Deluxe Room')->assertSee('Deluxe Room × 2 · 2 malam')->assertSee('Extra bed × 1 · 2 malam')
            // Metode terpilih: nama metode di kotaknya, bukan di tombol
            ->set('metode', 'bca_va')->assertSee('BCA Virtual Account')->assertSee('Ubah')->assertDontSee('Bayar '.$rp($uangMuka).' · ');
        $this->assertSame(2040000.0, $lw->viewData('kelompok')[0]['subtotal']);
        $this->assertSame((float) $lw->viewData('total'), collect($lw->viewData('kelompok'))->sum('subtotal'));
    }
}
