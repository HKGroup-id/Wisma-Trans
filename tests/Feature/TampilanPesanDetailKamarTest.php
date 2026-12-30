<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DaftarKamar;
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
 * Susunan halaman detail kamar (docs/mockup/detail-kamar-final.png: galeri, judul + kotak info, pilih kasur, tentang, kotak pesan
 * dengan ringkasan pilihan) dan kolom kanan halaman pesan kamar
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

    public function test_TP01_urutan_galeri_judul_pilih_kasur_tentang_tanpa_strip_fakta(): void
    {
        $this->foto('FAM', 13);
        $html = $this->get(route('kamar.tipe', ['kode' => 'fam']))->assertOk()
            // Urutan: galeri, judul + kotak info, pilih kasur, tentang kamar, yang perlu diketahui, layanan + lokasi, lalu tipe lain
            ->assertSeeInOrder(['data-bagian="galeri"', 'data-galeri-detail', 'Lihat semua foto (13)', 'data-bagian="judul"', 'Tipe kamar · FAM', '<h1', 'Family Room',
                'data-info-kamar', 'Kapasitas', '6 orang', 'Pilihan kasur', '3 jenis', 'Sarapan', '4 orang',
                'data-bagian="pilih-kasur"', 'Pilih jenis kasur', 'data-bagian="tentang"', 'Fasilitas kamar',
                'Yang perlu diketahui', 'Selama menginap', 'Lokasi', 'data-kotak-pesan', 'Masih menimbang?', 'Tipe kamar lain'], false)
            // Desktop 5 petak (grid 2fr 1fr 1fr) setinggi 460px, HP satu foto bergeser dengan titik dan pil "13 foto"
            ->assertSee('lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]', false)->assertSee('lg:h-[460px]', false)->assertSee('13 foto')
            // Strip fakta, baris "Check-in 14.00 – 12.00", deretan keunggulan, dan bagian Fasilitas/Selama menginap/Lokasi lama tidak ada
            ->assertDontSee('data-fakta-kamar', false)->assertDontSee('14.00 – 12.00')->assertDontSee('data-keunggulan', false)
            ->assertDontSee('id="judul-fasilitas"', false)->assertDontSee('Ketentuan menginap')
            ->getContent();
        // Tombol "Lihat semua foto" di foto kecil terakhir tablet (petak 3) dan desktop (petak 5)
        $this->assertSame(2, substr_count($html, 'data-lihat-semua-foto'));
        // Nama tipe tidak kapital semua di md ke atas (HP memakai max-md:uppercase sesuai rancangan lembar isi)
        $this->assertDoesNotMatchRegularExpression('/<h1 class="(?:[^"]*\s)?uppercase[\s"]/', $html);
        $this->assertMatchesRegularExpression('/<h1 class="[^"]*max-md:uppercase/', $html);
    }

    public function test_TP02_galeri_menyesuaikan_jumlah_foto_dan_tanpa_foto_memakai_foto_bangunan(): void
    {
        // 3 foto: 1 besar + 2 kecil, tanpa grid lima petak
        $this->foto('FAM', 3);
        $this->get(route('kamar.tipe', ['kode' => 'fam']))->assertOk()
            ->assertSee('Lihat semua foto (3)')->assertSee('sm:grid-rows-2', false)
            ->assertDontSee('lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]', false);

        // Tanpa foto: foto bangunan setinggi galeri, bagian lain tetap ada
        RoomType::where('code', 'FAM')->update(['photos' => null]);
        $this->get(route('kamar.tipe', ['kode' => 'fam']))->assertOk()
            ->assertDontSee('data-galeri-detail', false)->assertSee('Foto kamar segera kami tambahkan')
            ->assertSee('sm:h-[340px]', false)->assertSee('lg:h-[460px]', false)
            ->assertSee('Fasilitas kamar')->assertDontSee('Tentang kamar')->assertSee('data-info-kamar', false);
    }

    public function test_TP03_kartu_kasur_dan_ketersediaan_di_kotak_pemesanan(): void
    {
        $this->foto('STD', 2);

        Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->test(DetailKamar::class, ['kode' => 'std'])
            ->assertSee('2 kasur single')->assertSee('Maks. 3 orang · dewasa 2')->assertSee('Sarapan 2 orang')
            // Kartu kasur tanpa foto kasur memakai foto pertama tipe
            ->assertSee('alt="Foto Standard Room"', false)
            ->assertSee('Untuk 20–22 Okt · 2 dewasa.')->assertSee('Kasur yang Anda pilih dijamin sesuai saat menginap.')
            ->assertDontSee('kamar untuk tanggal ini')->assertSee('data-tombol-pilih-kasur', false);
    }

    public function test_TP05_yang_perlu_diketahui_dari_pengaturan_dan_nomor_kamar_saat_check_in(): void
    {
        Livewire::test(DetailKamar::class, ['kode' => 'dlx'])
            ->assertSeeInOrder(['Yang perlu diketahui', 'Check-in 14.00 · Check-out 12.00', 'Terlambat keluar dikenai biaya Rp250.000.',
                'Uang muka 50%', 'paling lambat 24 jam setelah memesan', 'Ubah tanggal atau batal', 'Kasur dijamin sesuai',
                'Jenis kasur yang Anda pilih dijamin. Nomor kamar diberikan saat check-in.'])
            ->assertDontSee('dikirim bersama konfirmasi');
    }

    public function test_TP06_lencana_sisa_dan_label_kecocokan_sesuai_data(): void
    {
        $cari = ['masuk' => '2026-10-20', 'keluar' => '2026-10-22'];
        $lw = Livewire::withQueryParams($cari + ['tamu' => '2-0'])->test(DetailKamar::class, ['kode' => 'std']);
        $html = $lw->html();
        $kartu = collect($lw->viewData('kartuKasur'));
        $this->assertSame($kartu->where('sisa', '>=', 3)->count(), substr_count($html, 'data-lencana-tersedia>Tersedia'));
        foreach ($kartu->whereBetween('sisa', [1, 2]) as $k) {
            $this->assertStringContainsString('data-lencana-sisa="'.$k['sisa'].'">Tinggal '.$k['sisa'].' kamar!', $html);
            // Di atas foto berlatar putih supaya teks merah terbaca
            $this->assertMatchesRegularExpression('/class="[^"]*text-status-dirty[^"]*bg-white![^"]*" data-lencana-sisa="'.$k['sisa'].'"/', $html);
        }
        // 2 dewasa: semua kasur Standard muat
        $this->assertSame($kartu->count(), substr_count($html, 'data-cocok-kasur="muat"'));
        $this->assertStringContainsString('Cocok untuk 2 dewasa', $html);

        // 3 dewasa dengan extra bed tersedia: semua kasur Standard perlu extra bed
        Service::create(['code' => 'EXB01', 'name' => 'Extra Bed', 'description' => 'Kasur tambahan.', 'category' => 'amenity', 'department' => 'housekeeping',
            'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        $html = Livewire::withQueryParams($cari + ['tamu' => '3-0'])->test(DetailKamar::class, ['kode' => 'std'])->html();
        $this->assertSame($kartu->count(), substr_count($html, 'data-cocok-kasur="muat-extra">Perlu extra bed'));
        // 4 dewasa + 2 anak di Family: King tidak muat dalam 1 kamar tetapi tampil normal dan bisa dipilih (beberapa kamar)
        $html = Livewire::withQueryParams($cari + ['tamu' => '4-2'])->test(DetailKamar::class, ['kode' => 'fam'])->assertDontSee('Tidak muat')->html();
        $this->assertSame(1, preg_match('/data-kartu-kasur="king".*?<\/article>/s', $html, $king));
        $this->assertStringContainsString('data-tombol-pilih', $king[0]);
        $this->assertStringNotContainsString('data-cocok-kasur', $king[0]);

        // Tanpa tanggal: lencana tidak tampil, tombol Pilih tanggal dulu
        session()->forget(DaftarKamar::SESI_TERAKHIR);
        $html = Livewire::withQueryParams([])->test(DetailKamar::class, ['kode' => 'std'])->assertSee('Pilih tanggal dulu')->html();
        $this->assertStringNotContainsString('data-lencana-tersedia', $html);
        $this->assertStringNotContainsString('data-lencana-sisa', $html);
        $this->assertStringNotContainsString('data-tombol-pilih>', $html);
    }

    public function test_TP07_setelah_memilih_kotak_menampilkan_total_uang_muka_dan_tautan_yang_sama_dengan_bar(): void
    {
        // Tamu sudah masuk: tombol berupa tautan biasa (tamu belum masuk: lihat MasukSaatLanjutkanTest)
        $this->pastikanTamuMasuk();
        $lw = Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->test(DetailKamar::class, ['kode' => 'dlx'])
            ->assertDontSee('data-ringkasan-kotak', false)
            ->call('pilihKasur', 'DLX', 'twin_double');
        $r = $lw->viewData('ringkasan');
        $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');
        $this->assertNotNull($r['urlLanjut']);
        $this->assertSame(920000.0, (float) $r['total']);

        $lw->assertSeeHtmlInOrder(['data-ringkasan-kotak', 'Deluxe Room · Twin Double × 1 kamar', $rp(920000), '2 malam', 'Total', $rp(920000),
            'Bayar sekarang cukup uang muka 50%: '.$rp(460000), 'Lanjutkan pesanan', 'Belum ada biaya sampai Anda membayar uang muka.', 'Ubah rincian']);
        $html = $lw->html();
        // Tombol kotak dan tombol bar menuju URL yang sama
        $this->assertStringContainsString('<a href="'.e($r['urlLanjut']).'" class="wt-btn-primary mt-4 h-12 w-full text-xs tracking-[.14em]" data-lanjutkan-kotak>', $html);
        $this->assertStringContainsString('<a href="'.e($r['urlLanjut']).'" class="wt-btn-primary h-12 w-full px-6 text-xs tracking-[.12em] max-md:col-start-2 max-md:row-span-2 max-md:row-start-1 max-md:w-auto max-md:px-5 md:w-auto" data-lanjutkan>', $html);
        // Bar disembunyikan di lg (ringkasan sudah di kotak); panel rincian dibuka dari "Ubah rincian"
        $this->assertMatchesRegularExpression('/class="[^"]*lg:hidden[^"]*" data-bar-ringkasan/', $html);
        $this->assertStringContainsString('@buka-rincian.window="rincian = true"', $html);
        $this->assertStringContainsString("\$dispatch('buka-rincian')", $html);
    }

    public function test_TP04_pesan_kamar_kartu_pesanan_dan_kartu_pembayaran(): void
    {
        Service::create(['code' => 'EXB01', 'name' => 'Extra Bed', 'description' => 'Kasur tambahan.', 'category' => 'amenity', 'department' => 'housekeeping',
            'unit' => 'malam', 'price' => 100000, 'is_active' => true]);

        // Deluxe 2 kamar 10–12 Okt (460.000/malam): kamar 1 diberi extra bed
        $this->pastikanTamuMasuk();
        $lw = Livewire::withQueryParams(['masuk' => '2026-10-10', 'keluar' => '2026-10-12', 'tamu' => '2-1_2-0', 'pilihan' => 'DLX,DLX', 'kasur' => 'king,king'])
            ->test(PesanKamar::class, ['kode' => 'dlx'])
            ->call('aturTambahan', 1, 'extra', 1);
        $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');
        $uangMuka = (float) $lw->viewData('uangMuka');

        $lw->assertSeeHtmlInOrder(['Pesanan Anda', 'Sab, 10 Okt', 'Sen, 12 Okt', '2 malam', '2 kamar', '4 dewasa, 1 anak', 'check-in 14.00 WITA',
            // Satu baris per tipe; sarapan 2 × 2 + 1 dari extra bed; subtotal termasuk extra bed (2 × 460.000 × 2 + 100.000 × 2)
            'Deluxe Room × 2', '2 King · 1 extra bed · sarapan 5 orang', $rp(2040000),
            'Lihat detail menginap', 'Batal gratis sampai Jum, 09 Okt 2026 pukul 14.00 WITA', 'Kebijakan',
            // Kartu pembayaran
            'Total menginap', 'Sisa dibayar saat check-out', 'Bayar sekarang', 'Belum memilih metode pembayaran', 'Pilih', 'Bayar uang muka'])
            // Halaman selesaikan pesanan tanpa catatan Midtrans dan tanpa legenda "* wajib diisi"
            ->assertDontSee('Pembayaran diproses aman oleh Midtrans')->assertDontSeeHtml('*</span> wajib diisi')
            ->assertSee('data-kartu-pesanan', false)->assertSee('data-tombol-bayar', false)->assertSee('data-lihat-detail', false)
            // Modal Detail menginap: kartu lengkap dan rincian harga
            ->assertSee('data-modal-detail', false)->assertSee('(2x) Deluxe Room')->assertSee('Deluxe Room × 2 · 2 malam')->assertSee('Extra bed × 1 · 2 malam')
            // Metode terpilih: nama metode di kotaknya, bukan di tombol
            ->set('metode', 'bca_va')->assertSee('BCA Virtual Account')->assertSee('Ubah')->assertDontSee('Bayar '.$rp($uangMuka).' · ');
        $this->assertSame(2040000.0, $lw->viewData('kelompok')[0]['subtotal']);
        $this->assertSame((float) $lw->viewData('total'), collect($lw->viewData('kelompok'))->sum('subtotal'));
    }
}
