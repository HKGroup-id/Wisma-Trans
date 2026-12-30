<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DetailKamar;
use App\Livewire\Tamu\PesanKamar;
use App\Models\Reservation;
use App\Support\RingkasanMasukPesan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Kewajiban masuk tamu dipindah ke tombol "Lanjutkan pemesanan" (bar-pilihan dan kotak pesan detail kamar): tamu belum
 * masuk membuka jendela masuk (konteks 'pesan', kembali ke urlLanjut); halaman Selesaikan pemesanan tidak punya tombol
 * masuk lagi. Aturan WajibMasukBayar tidak berubah: reservasi hanya dibuat setelah masuk dengan akun tamu.
 */
class MasukSaatLanjutkanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const CARI = ['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-06 10:00:00');
        $this->siapkanDataContoh();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Detail Deluxe dengan satu kamar Twin Double dipilih (urlLanjut siap). */
    private function detailDipilih()
    {
        return Livewire::withQueryParams(self::CARI)->test(DetailKamar::class, ['kode' => 'dlx'])->call('pilihKasur', 'DLX', 'twin_double');
    }

    public function test_MS01_tamu_belum_masuk_lanjutkan_membuka_jendela_masuk_dengan_kembali_ke_url_lanjut(): void
    {
        $lw = $this->detailDipilih();
        $r = $lw->viewData('ringkasan');
        $html = $lw->html();

        // Bar dan kotak: tombol sama (href tetap urlLanjut untuk tanpa JavaScript), klik membuka jendela masuk
        $this->assertSame(2, substr_count($html, 'data-lanjutkan-masuk'));
        $this->assertStringContainsString('<a href="'.e($r['urlLanjut']).'" @click.prevent="', $html);
        // Ringkasan dari data bar (tanpa hitung ulang): nama tipe · kasur × jumlah, rentang · malam · tamu, total
        $ringkasan = ['kamar' => 'Deluxe Room · Twin Double × 1', 'rincian' => $r['rentang'].' · 2 malam · 2 dewasa', 'total' => 'Rp920.000'];
        $harap = "\$dispatch('buka-akun', ".Js::from(['mode' => 'masuk', 'kembali' => $r['urlLanjut'], 'konteks' => 'pesan', 'ringkasan' => $ringkasan]).')';
        $this->assertSame($harap, RingkasanMasukPesan::klikLanjut($r));
        $this->assertSame(2, substr_count($html, '@click.prevent="'.e($harap).'"'));
    }

    public function test_MS02_tamu_sudah_masuk_lanjutkan_berupa_tautan_biasa(): void
    {
        $this->pastikanTamuMasuk();
        $lw = $this->detailDipilih();
        $r = $lw->viewData('ringkasan');
        $html = $lw->html();

        $this->assertNull(RingkasanMasukPesan::klikLanjut($r));
        $this->assertStringNotContainsString('data-lanjutkan-masuk', $html);
        $this->assertStringContainsString('<a href="'.e($r['urlLanjut']).'" class="wt-btn-primary h-12 w-full px-6 text-xs tracking-[.12em] max-md:col-start-2 max-md:row-span-2 max-md:row-start-1 max-md:w-auto max-md:px-5 md:w-auto" data-lanjutkan>', $html);
    }

    public function test_MS03_halaman_pesan_tanpa_tombol_masuk_dan_tombol_bayar_uang_muka_untuk_semua(): void
    {
        $q = self::CARI + ['pilihan' => 'DLX', 'kasur' => 'twin_double'];
        foreach ([false, true] as $masuk) {
            if ($masuk) {
                $this->pastikanTamuMasuk();
            }
            $lw = Livewire::withQueryParams($q)->test(PesanKamar::class, ['kode' => 'dlx'])
                ->assertDontSee('Sudah punya akun?')->assertDontSee('Masuk untuk lanjut ke pembayaran')->assertDontSee('Tidak perlu membuat akun')
                ->assertSee('Konfirmasi dan tautan cek pesanan dikirim ke WhatsApp Anda.')
                ->assertSeeHtml('data-tombol-bayar')->assertSeeHtml('data-tombol-bayar-hp');
            $this->assertSame(2, substr_count($lw->html(), '>Bayar uang muka</span>'), $masuk ? 'masuk' : 'belum masuk');
            // Jebakan bot tetap ada
            $lw->assertSeeHtml('wire:model="situsWeb"');
            if ($masuk) {
                $lw->assertDontSeeHtml('data-buka-masuk-otomatis')->assertDontSeeHtml('wire:click="masukDulu"');
            } else {
                // Jendela masuk dibuka sekali saat halaman dimuat (konteks pesan, kembali ke halaman ini)
                $lw->assertSeeHtml('data-buka-masuk-otomatis')->assertSeeHtml('wire:click="masukDulu"');
                $buka = $lw->viewData('bukaMasuk');
                $this->assertSame(['masuk', 'pesan'], [$buka['mode'], $buka['konteks']]);
                $this->assertSame($lw->get('urlHalaman'), $buka['kembali']);
                $this->assertSame('Deluxe Room · Twin Double × 1', $buka['ringkasan']['kamar']);
                $this->assertSame('Rp920.000', $buka['ringkasan']['total']);
            }
        }
    }

    public function test_MS04_bayar_tanpa_masuk_tidak_membuat_reservasi_isian_tersimpan_lalu_pulih_dengan_data_akun(): void
    {
        $q = self::CARI + ['pilihan' => 'DLX', 'kasur' => 'twin_double'];
        Livewire::withQueryParams($q)->test(PesanKamar::class, ['kode' => 'dlx'])
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('permintaan', 'Lantai bawah')->set('metode', 'bca_va')
            ->call('pesan')->assertDispatched('buka-akun', mode: 'masuk', konteks: 'pesan');
        $this->assertSame(0, Reservation::count());
        $this->assertSame('Lantai bawah', collect(session('pesan-kamar-draf'))->first()['permintaan'] ?? null);

        $user = $this->akun('customer');
        Livewire::withQueryParams($q)->actingAs($user)->test(PesanKamar::class, ['kode' => 'dlx'])
            ->assertSet('permintaan', 'Lantai bawah')->assertSet('metode', 'bca_va')
            ->assertSet('nama', $user->customer?->full_name ?? $user->name)
            ->assertSet('email', $user->customer?->email ?? $user->email);
    }

    public function test_MS05_jendela_masuk_konteks_pesan(): void
    {
        $html = $this->get(route('home'))->assertOk()->getContent();
        $this->assertStringContainsString("x-text=\"pesan ? 'Masuk untuk memesan' : (instansi ? (kirimInstansi ? 'Masuk untuk mengirim pengajuan' : 'Masuk untuk mengajukan pesanan instansi') : 'Selamat datang kembali')\" data-judul-masuk>Selamat datang kembali<", $html);
        $this->assertStringContainsString("'Masuk dulu untuk melanjutkan pemesanan. Pilihan kamar Anda tetap tersimpan.'", $html);
        $this->assertStringContainsString("x-text=\"pesan ? 'Daftar untuk memesan' : (instansi ? (kirimInstansi ? 'Daftar untuk mengirim pengajuan' : 'Daftar untuk mengajukan pesanan instansi') : 'Buat akun')\"", $html);
        $this->assertSame(2, substr_count($html, 'data-ringkasan-masuk>'));
        $this->assertStringContainsString('buka($event.detail.mode, $event.detail.kembali, $event.detail.hp, $event.detail.konteks, $event.detail.ringkasan)', $html);
        // Pindah panel masuk/daftar tidak mengubah alamat kembali
        $this->assertStringContainsString("@click=\"ganti('daftar')\"", $html);
        $this->assertStringNotContainsString("@click=\"buka('daftar')\"", $html);
    }

    public function test_MS06_atribut_x_data_jendela_masuk_utuh_tanpa_tanda_kutip_ganda(): void
    {
        // Tanda kutip ganda di dalam x-data memotong atribut: Alpine gagal dan jendela masuk tampil rusak saat halaman dibuka
        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertSame(1, preg_match('/x-data="(\{\s*open:[^"]*)"/', $html, $m));
        $this->assertStringContainsString('toast(teks, warna)', $m[1]);
        $this->assertStringEndsWith('}', rtrim($m[1]));
    }
}
