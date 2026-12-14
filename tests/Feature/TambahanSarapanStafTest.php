<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Livewire\Staf\Reservasi\ReservasiLangsung;
use App\Livewire\Staf\Reservasi\UbahReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Service;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Formulir staf (Reservasi Langsung, Pengajuan Instansi, Ubah Reservasi): Extra bed dan Sarapan tambahan mengikuti aturan
 * halaman tamu (TambahanKamar::hitungSarapan satu-satunya sumber angka). Keterangan singkat di bawah sarapan tambahan,
 * catatan "dikurangi" di baris kamar saat extra bed memotong sarapan, dan pemeriksaan di server.
 * Kamar 104 = Standard Twin Single (2 dewasa + 1 anak, sarapan termasuk 2 orang).
 */
class TambahanSarapanStafTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const DIKURANGI = 'Sarapan tambahan dikurangi karena extra bed termasuk sarapan 1 orang.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-10-06 15:00:00');
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
        Service::create(['code' => Service::EXTRA_BED, 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        Service::create(['code' => Service::SARAPAN_TAMBAHAN, 'name' => 'Sarapan Tambahan', 'category' => 'fnb', 'menu_group' => 'Paket', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 80000, 'is_active' => true]);
    }

    private function langsung(?int $dewasa = 2, ?int $anak = 1)
    {
        $id = $this->kamar('104')->id;
        $lw = Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)->set('kamar', [(string) $id])->set('langsungCheckIn', false);
        if ($dewasa !== null) {
            $lw->set("tamuKamar.{$id}.dewasa", $dewasa)->set("tamuKamar.{$id}.anak", $anak);
        }

        return [$lw, $id];
    }

    public function test_TS01_reservasi_langsung_kurang_lalu_extra_bed_memotong_sarapan(): void
    {
        [$lw, $id] = $this->langsung();
        $lw->assertSee('Kurang 1 orang · atau pilih extra bed (termasuk sarapan)')->assertSee('data-maks-sarapan="1"', false)
            ->assertDontSee('dengan extra bed)')->assertDontSee('data-sarapan-dikurangi', false)
            ->call('aturTambahan', $id, 'sarapan', 1)->assertSet("tambahan.{$id}", ['extra' => 0, 'sarapan' => 1])
            ->assertSee('Sudah termasuk semua (2 kamar + 1 tambahan)')
            ->call('aturTambahan', $id, 'extra', 1)->assertSet("tambahan.{$id}", ['extra' => 1, 'sarapan' => 0])
            ->assertSee(self::DIKURANGI)->assertSee('Sudah termasuk semua (2 kamar + 1 extra bed)')
            ->assertSee('data-maks-sarapan="0"', false)->assertSee('data-sarapan-nonaktif', false)
            // Ringkasan setelah pemotongan: extra bed saja
            ->assertSeeHtml('data-rincian-kamar>Twin Single · 2 dewasa, 1 anak · extra bed 1<')
            // Mengurangi extra bed: sarapan tidak ditambah otomatis, catatan hilang
            ->call('aturTambahan', $id, 'extra', 0)->assertSet("tambahan.{$id}", ['extra' => 0, 'sarapan' => 0])
            ->assertDontSee(self::DIKURANGI)->assertSee('Kurang 1 orang · atau pilih extra bed (termasuk sarapan)');
    }

    public function test_TS02_reservasi_langsung_tanpa_jumlah_tamu(): void
    {
        [$lw] = $this->langsung(null);
        $lw->assertSee('Paling banyak 1 orang · isi jumlah tamu untuk hitungan tepat')->assertSee('data-maks-sarapan="1"', false);
    }

    public function test_TS03_pengajuan_instansi_batas_dan_keterangan_sama(): void
    {
        $id = $this->kamar('104')->id;
        // Formulir instansi tidak punya jumlah tamu per kamar: batas atas kamar penuh (sama: 1 orang), tanpa ajakan mengisi tamu
        Carbon::setTestNow('2026-10-06 10:00:00');
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('bukaLangsung')->set('masukLangsung', '2026-10-06')->set('keluarLangsung', '2026-10-08')->set('jumlahKamarLangsung', '1')
            ->set('kamar', [(string) $id])
            ->assertSee('data-maks-sarapan="1"', false)->assertSee('Paling banyak 1 orang')->assertDontSee('isi jumlah tamu')
            ->call('aturTambahan', $id, 'sarapan', 5)->assertSet("tambahan.{$id}", ['extra' => 0, 'sarapan' => 1])
            ->call('aturTambahan', $id, 'extra', 1)->assertSet("tambahan.{$id}", ['extra' => 1, 'sarapan' => 1])
            ->assertDontSee(self::DIKURANGI);
    }

    public function test_TS04_ubah_reservasi_fo_batas_keterangan_dan_catatan_sama(): void
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'is_active' => true]);
        $std = $this->tipe('STD');
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-06'),
            [$std->id => 1], null, [], [], [$std->id => [['dewasa' => 2, 'anak' => 0]]]);
        $baris = $r->rooms()->first()->id;

        $lw = Livewire::actingAs($this->akun('fo'))->test(UbahReservasi::class, ['reservasi' => $r])
            ->set("kamar.{$baris}.pilihan", $std->id.'|twin_single')->set("kamar.{$baris}.dewasa", 2)->set("kamar.{$baris}.anak", 1)
            ->assertSee('Kurang 1 orang · atau pilih extra bed (termasuk sarapan)')->assertSee('data-sarapan-ubah="1"', false)
            ->set("kamar.{$baris}.sarapan", 1)
            ->set("kamar.{$baris}.extra", 1)->assertSet("kamar.{$baris}.sarapan", 0)
            ->assertSee(self::DIKURANGI)->assertSee('Sudah termasuk semua (2 kamar + 1 extra bed)')->assertSee('data-sarapan-ubah="0"', false);
        $this->assertMatchesRegularExpression('/<select[^>]*disabled[^>]*data-sarapan-ubah="0"/', $lw->html());

        // Pilihan berubah lagi: catatan hilang, sarapan tidak dipilih ulang
        $lw->set("kamar.{$baris}.extra", 0)->assertSet("kamar.{$baris}.sarapan", 0)->assertDontSee(self::DIKURANGI);
    }

    public function test_TS05_server_memotong_atau_menolak_sarapan_di_atas_batas(): void
    {
        // Di atas batas (2 dewasa + 1 anak tanpa extra bed: maks 1) lewat set() langsung: ditolak server
        [$lw, $id] = $this->langsung();
        $lw->set("tambahan.{$id}", ['extra' => 0, 'sarapan' => 3])->set('nama', 'Agus Salim')->set('hp', '081277003344')->set('diterima', '1.000.000')
            ->call('simpan')->assertHasErrors('tambahan');
        $this->assertSame(0, Reservation::count());

        // Dengan extra bed semua sudah termasuk sarapan (maks 0): sarapan dipotong ke 0, nota hanya kamar + extra bed
        [$lw, $id] = $this->langsung();
        $lw->set("tambahan.{$id}", ['extra' => 1, 'sarapan' => 2])->set('nama', 'Agus Salim')->set('hp', '081277003344')->set('diterima', '1.000.000')
            ->call('simpan')->assertHasNoErrors();
        $r = Reservation::sole();
        $this->assertSame(460000.0, (float) $r->stayInvoice->total_amount); // 360.000 + extra bed 100.000
        $this->assertSame(0, $r->stayInvoice->items()->where('item_type', 'fnb')->count());
    }
}
