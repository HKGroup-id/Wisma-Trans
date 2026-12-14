<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DaftarKamar;
use App\Livewire\Tamu\DetailKamar;
use App\Livewire\Tamu\PesanKamar;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Peringatan "Masih ada … tanpa kamar" di bar Pilihan Anda: dua jalan keluar tanpa "lanjutkan tanpa kamar".
 * Tambah kamar yang cocok (tambahKamarSisa) atau pesan hanya untuk tamu yang sudah tertampung (sesuaikanTamu, bisa dibatalkan).
 * Pencarian 6 dewasa + 2 anak (4-1_2-1) dengan 1 Standard Twin Single terpilih (2 dewasa + 1 anak).
 */
class TamuTanpaKamarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const CARI = ['masuk' => '2026-10-26', 'keluar' => '2026-10-27', 'tamu' => '4-1_2-1'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    private function daftar()
    {
        return Livewire::withQueryParams(self::CARI)->test(DaftarKamar::class)->call('aturKamar', 'STD', 'twin_single', 1);
    }

    private function detail()
    {
        return Livewire::test(DetailKamar::class, ['kode' => 'std'] + self::CARI)->call('aturKamar', 'STD', 'twin_single', 1);
    }

    /** Total dewasa dan anak yang tertampung kamar terpilih. */
    private static function tertampung(array $r): array
    {
        $bagi = array_column($r['kamar'], 'bagi');

        return [array_sum(array_column($bagi, 'dewasa')), array_sum(array_column($bagi, 'anak'))];
    }

    public function test_TK01_peringatan_dua_tombol_dan_lanjutkan_mati(): void
    {
        foreach ([$this->daftar(), $this->detail()] as $lw) {
            $r = $lw->viewData('ringkasan');
            $this->assertFalse($r['status']['lengkap']);
            $this->assertNull($r['urlLanjut']);
            $lw->assertSeeHtml('Masih ada <strong class="font-bold">4 dewasa dan 1 anak</strong> tanpa kamar.')
                ->assertSee('Tambahkan kamar untuk mereka, atau pesan hanya untuk tamu yang sudah mendapat kamar.')
                ->assertSee('+ Tambah kamar yang cocok')->assertSee('Pesan untuk 2 dewasa · 1 anak saja')
                ->assertSeeHtml('disabled class="wt-btn-primary h-12 w-full cursor-not-allowed')
                ->assertDontSee('lanjutkan tanpa kamar');
        }
    }

    public function test_TK02_tambah_kamar_sisa_mempertahankan_pilihan_dan_menampung_semua(): void
    {
        foreach ([$this->daftar(), $this->detail()] as $lw) {
            $lw->call('tambahKamarSisa');
            $r = $lw->viewData('ringkasan');
            // Kamar terpilih semula tetap ada; kamar tambahan menampung 4 dewasa + 1 anak
            $this->assertStringContainsString('STD.twin_single', $r['pilih']);
            $this->assertTrue($r['status']['lengkap']);
            $this->assertSame([6, 2], self::tertampung($r));
            $this->assertSame([2, 1], [$r['kamar'][0]['bagi']['dewasa'], $r['kamar'][0]['bagi']['anak']]);
            $this->assertSame([4, 1], [array_sum(array_column(array_column(array_slice($r['kamar'], 1), 'bagi'), 'dewasa')),
                array_sum(array_column(array_column(array_slice($r['kamar'], 1), 'bagi'), 'anak'))]);
            $this->assertNotNull($r['urlLanjut']);
            $lw->assertDontSee('data-tamu-tanpa-kamar', false)->assertSee('sudah mendapat kamar.')->assertSeeHtml('data-status-bagi="lengkap"');
        }
    }

    public function test_TK03_tambah_kamar_sisa_saat_ketersediaan_tidak_cukup(): void
    {
        // Hanya satu kamar yang bisa dijual: Standard 101 (Twin Single), yang sudah dipilih
        DB::table('rooms')->where('room_number', '!=', '101')->update(['is_active' => false]);
        $lw = $this->daftar();
        $sebelum = $lw->get('pilih');
        $this->assertSame('STD.twin_single:1', $sebelum);
        $lw->call('tambahKamarSisa')->assertSet('pilih', $sebelum)
            ->assertDispatched('toast', teks: 'Kamar yang tersedia belum cukup untuk 4 dewasa · 1 anak. Coba tanggal lain atau ajukan pemesanan rombongan.', peringatan: true)
            ->assertSee('data-tamu-tanpa-kamar', false);
    }

    public function test_TK04_sesuaikan_tamu_lalu_batalkan(): void
    {
        foreach ([$this->daftar(), $this->detail()] as $lw) {
            $lw->call('sesuaikanTamu')->assertSet('tamu', '2-1')->assertSet('tamuSebelum', '4-1_2-1')
                ->assertDispatched('tamu-diubah', kamar: [['dewasa' => 2, 'anak' => 1]]);
            $r = $lw->viewData('ringkasan');
            $this->assertTrue($r['status']['lengkap']);
            $this->assertNotNull($r['urlLanjut']);
            $lw->assertDontSee('data-tamu-tanpa-kamar', false)->assertSee('data-tamu-disesuaikan', false)
                ->assertSeeHtml('Jumlah tamu diubah menjadi <strong class="font-bold">2 dewasa · 1 anak</strong> (sebelumnya 6 dewasa · 2 anak).')
                ->assertSee('Batalkan');

            // Batalkan: susunan semula, peringatan muncul lagi
            $lw->call('batalkanSesuaikanTamu')->assertSet('tamu', '4-1_2-1')->assertSet('tamuSebelum', '')
                ->assertDispatched('tamu-diubah', kamar: [['dewasa' => 4, 'anak' => 1], ['dewasa' => 2, 'anak' => 1]])
                ->assertSee('data-tamu-tanpa-kamar', false)->assertDontSee('data-tamu-disesuaikan', false);
            $this->assertNull($lw->viewData('ringkasan')['urlLanjut']);
        }

        // Halaman detail: kotak Tamu di kartu pesan ikut susunan baru
        $this->detail()->call('sesuaikanTamu')->assertSeeHtml('data-ringkas-tamu>2 dewasa · 1 anak · 1 kamar</span>');
    }

    public function test_TK05_menghapus_kamar_setelah_disesuaikan_memunculkan_peringatan_lagi(): void
    {
        $lw = $this->daftar()->call('tambahKamarSisa');
        $this->assertTrue($lw->viewData('ringkasan')['status']['lengkap']);
        $lw->call('kurangiKamar', 1)->assertSee('data-tamu-tanpa-kamar', false);
        $this->assertNull($lw->viewData('ringkasan')['urlLanjut']);
    }

    public function test_TK06_lanjut_ke_halaman_pesan_memakai_jumlah_tamu_baru(): void
    {
        $r = $this->daftar()->call('sesuaikanTamu')->viewData('ringkasan');
        parse_str((string) parse_url($r['urlLanjut'], PHP_URL_QUERY), $q);
        $this->assertSame(['masuk' => '2026-10-26', 'keluar' => '2026-10-27', 'tamu' => '2-1', 'pilihan' => 'STD', 'kasur' => 'twin_single'], $q);
        $this->pastikanTamuMasuk();
        $pesan = Livewire::withQueryParams($q)->test(PesanKamar::class, ['kode' => 'std']);
        $this->assertNull($pesan->viewData('galat'));
        $pesan->set('nama', 'Rina Wulandari')->set('hp', '081234567001')->set('metode', 'bca_va')->call('pesan')->assertHasNoErrors();
        $this->assertSame(['2 dewasa · 1 anak'], Reservation::sole()->pembagianTamu());
    }
}
