<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DaftarKamar;
use App\Livewire\Tamu\DetailKamar;
use App\Livewire\Tamu\PesanKamar;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Halaman kamar tanpa tanda "tidak muat": tamu bisa memesan beberapa kamar, jadi semua tipe tampil normal dan bisa dipilih.
 * Kecukupan kamar untuk semua tamu diperiksa di bar pilihan (tombol lanjut) dan di halaman pemesan.
 */
class KamarTidakMuatTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const CARI = ['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '4-2'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    public function test_TMU01_empat_dewasa_dua_anak_standard_tampil_normal_dan_stepper_aktif(): void
    {
        $daftar = Livewire::withQueryParams(self::CARI)->test(DaftarKamar::class)
            ->assertDontSee('Tidak muat')->assertDontSee('data-tampilkan-tipe-lain', false)
            ->assertSee('Atau pesan lebih dari 1 kamar.');
        $this->assertSame(1, preg_match('/<article[^>]*data-tipe-kamar="STD".*?<\/article>/s', $daftar->html(), $std));
        $this->assertStringContainsString('data-pilih-kamar', $std[0]);
        $this->assertStringNotContainsString('disabled', $std[0]);
        // Family (penanda Cocok) tetap pertama; sisanya termurah, jadi Standard tepat sesudahnya
        $this->assertSame(['FAM', 'STD', 'DLX', 'VIP'], $daftar->viewData('tipe')->pluck('code')->all());

        // Detail Standard: tombol Pilih, lalu stepper dengan + aktif selama masih ada sisa kamar
        $detail = Livewire::withQueryParams(self::CARI)->test(DetailKamar::class, ['kode' => 'std'])->assertDontSee('Tidak muat')
            ->assertSee('data-tombol-pilih', false)
            ->call('pilihKasur', 'STD', 'twin_single')->assertSet('pilih', 'STD.twin_single:1')
            ->assertDispatched('toast', teks: 'Standard · Twin Single ditambahkan');
        $this->assertSame(1, preg_match('/data-kartu-kasur="twin_single".*?<\/article>/s', $detail->html(), $kartu));
        $this->assertStringContainsString('data-stepper', $kartu[0]);
        $this->assertMatchesRegularExpression('/aria-label="Tambah Twin Single"/', $kartu[0]);
        // Atribut disabled berdiri sendiri (bukan wire:loading.attr="disabled" atau kelas disabled:…)
        $this->assertDoesNotMatchRegularExpression('/\sdisabled[\s>][^>]*aria-label="Tambah Twin Single"/', $kartu[0]);
    }

    public function test_TMU02_satu_standard_untuk_empat_dewasa_dua_anak_ditolak_dengan_pesan_jelas(): void
    {
        // Bar pilihan: belum bisa lanjut, kekurangan disebut
        $lw = Livewire::withQueryParams(self::CARI)->test(DaftarKamar::class)->call('aturKamar', 'STD', 'twin_single', 1)
            ->assertSee('Kamar yang dipilih belum cukup untuk 4 dewasa + 2 anak. Tambah 1 kamar lagi.');
        $this->assertNull($lw->viewData('ringkasan')['urlLanjut']);

        // Halaman pemesan dibuka langsung dengan 1 Standard: ditolak dengan pesan yang sama, tanpa reservasi
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '4-2', 'pilihan' => 'STD', 'kasur' => 'twin_single'])
            ->test(PesanKamar::class, ['kode' => 'std'])
            ->assertSee('Kamar yang dipilih belum cukup untuk 4 dewasa + 2 anak. Tambah 1 kamar lagi.')
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va')->call('pesan');
        $this->assertSame(0, Reservation::count());
    }

    public function test_TMU03_dua_standard_untuk_empat_dewasa_dua_anak_diterima(): void
    {
        $r = Livewire::withQueryParams(self::CARI)->test(DaftarKamar::class)->call('aturKamar', 'STD', 'twin_single', 2)
            ->assertDontSee('belum cukup')->viewData('ringkasan');
        $this->assertTrue($r['status']['lengkap']);
        parse_str((string) parse_url($r['urlLanjut'], PHP_URL_QUERY), $q);
        $this->assertSame(['2-1_2-1', 'STD,STD'], [$q['tamu'], $q['pilihan']]);

        $this->pastikanTamuMasuk();
        Livewire::withQueryParams($q)->test(PesanKamar::class, ['kode' => 'std'])->assertDontSee('belum cukup')
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va')->call('pesan')->assertHasNoErrors();
        $this->assertSame(2, Reservation::sole()->rooms()->count());
    }
}
