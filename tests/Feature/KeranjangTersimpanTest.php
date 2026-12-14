<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DaftarKamar;
use App\Livewire\Tamu\DetailKamar;
use App\Livewire\Tamu\PesanKamar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Keranjang kamar (?pilih=) tidak hilang saat /kamar atau detail tipe dibuka tanpa parameter (menu KAMAR), atau dengan
 * pencarian yang sama tetapi tanpa ?pilih= (tombol Back browser): pilihan terakhir dipulihkan dari session, dan dilupakan
 * setelah reservasi dibuat.
 */
class KeranjangTersimpanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const CARI = ['masuk' => '2026-10-26', 'keluar' => '2026-10-27', 'tamu' => '2-1'];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-06 10:00');
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    private function isiKeranjang(): void
    {
        // Halaman dibuka dengan keranjang di URL (alur klik stepper diperiksa di browser: simpanan session terjadi tiap permintaan)
        Livewire::withQueryParams(self::CARI + ['pilih' => 'STD.twin_single:1'])->test(DaftarKamar::class)
            ->assertSet('pilih', 'STD.twin_single:1')->assertSee('data-bar-pilihan', false);
    }

    public function test_KT01_menu_kamar_tanpa_parameter_memulihkan_keranjang(): void
    {
        $this->isiKeranjang();

        $daftar = Livewire::withQueryParams([])->test(DaftarKamar::class)
            ->assertSet('masuk', '2026-10-26')->assertSet('keluar', '2026-10-27')->assertSet('tamu', '2-1')->assertSet('pilih', 'STD.twin_single:1')
            ->assertSee('data-bar-pilihan', false);
        $this->assertSame(1, $daftar->viewData('ringkasan')['jumlah']);

        // Detail tipe lain tanpa parameter juga membawa keranjang
        Livewire::withQueryParams([])->test(DetailKamar::class, ['kode' => 'dlx'])->assertSet('pilih', 'STD.twin_single:1')->assertSee('data-bar-pilihan', false);

        // Keranjang dikosongkan lewat stepper: berikutnya tidak ada yang dipulihkan selain pencarian
        Livewire::withQueryParams(self::CARI + ['pilih' => 'STD.twin_single:1'])->test(DaftarKamar::class)
            ->call('aturKamar', 'STD', 'twin_single', 0)->assertSet('pilih', '');
        Livewire::withQueryParams(self::CARI)->test(DaftarKamar::class)->assertSet('pilih', '');
        Livewire::withQueryParams([])->test(DaftarKamar::class)->assertSet('pilih', '')->assertSet('masuk', '2026-10-26')->assertDontSee('data-bar-pilihan', false);
    }

    public function test_KT02_parameter_di_url_tidak_ditimpa_session(): void
    {
        $this->isiKeranjang();
        Livewire::withQueryParams(['masuk' => '2026-10-28', 'keluar' => '2026-10-29'])->test(DaftarKamar::class)
            ->assertSet('masuk', '2026-10-28')->assertSet('pilih', '')->assertDontSee('data-bar-pilihan', false);
    }

    public function test_KT03_tanggal_lewat_dibuang_keranjang_tetap(): void
    {
        $this->isiKeranjang();
        Carbon::setTestNow('2026-10-27 09:00');
        Livewire::withQueryParams([])->test(DaftarKamar::class)->assertSet('masuk', '')->assertSet('keluar', '')->assertSet('tamu', '2-1')
            ->assertSet('pilih', 'STD.twin_single:1');
    }

    public function test_KT05_kembali_dengan_pencarian_sama_tanpa_pilih_keranjang_tetap(): void
    {
        // Kamar dipilih di halaman detail, lalu tombol Back browser ke /kamar?masuk=&keluar=&tamu= (tanpa ?pilih=)
        Livewire::withQueryParams(self::CARI)->test(DetailKamar::class, ['kode' => 'std'])->call('pilihKasur', 'STD', 'twin_single')
            ->assertSet('pilih', 'STD.twin_single:1');
        $this->get('/kamar?'.http_build_query(self::CARI))->assertOk()->assertSee('data-bar-pilihan', false);
        // Kunjungan itu tidak menimpa session dengan keranjang kosong: menu KAMAR polos tetap membawa keranjang
        $this->get('/kamar')->assertOk()->assertSee('data-bar-pilihan', false);
        $this->assertSame('STD.twin_single:1', session(DaftarKamar::SESI_TERAKHIR)['pilih']);
        // Detail tipe lain dengan pencarian yang sama juga membawa keranjang
        Livewire::withQueryParams(self::CARI)->test(DetailKamar::class, ['kode' => 'dlx'])->assertSet('pilih', 'STD.twin_single:1');
    }

    public function test_KT04_setelah_reservasi_dibuat_keranjang_dilupakan(): void
    {
        $this->isiKeranjang();
        $this->assertNotNull(session(DaftarKamar::SESI_TERAKHIR));

        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(self::CARI + ['pilihan' => 'STD', 'kasur' => 'twin_single'])->test(PesanKamar::class, ['kode' => 'std'])
            ->set('nama', 'Rina Wulandari')->set('hp', '081234567001')->set('metode', 'bca_va')->call('pesan')->assertHasNoErrors();
        $this->assertNull(session(DaftarKamar::SESI_TERAKHIR));
        Livewire::withQueryParams([])->test(DaftarKamar::class)->assertSet('pilih', '')->assertSet('masuk', '');
    }
}
