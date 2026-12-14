<?php

namespace Tests\Feature;

use App\Livewire\Tamu\PesanLaundry;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Services\Layanan\LaundryService;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Perkiraan biaya laundry di formulir tamu dan halaman status: rumus sama dengan tagihan hasil timbang staf. */
class PerkiraanLaundryTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte', 'services.midtrans.server_key' => null, 'services.midtrans.client_key' => null]);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        Service::create(['code' => 'LDR01', 'name' => 'Laundry Kiloan', 'category' => 'laundry', 'menu_group' => 'Laundry',
            'department' => 'housekeeping', 'unit' => 'kg', 'price' => 7000, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pesananLuar(?float $perkiraan): ServiceOrder
    {
        $tamu = Customer::create(['full_name' => 'Lukas Wibowo', 'phone' => '085211008899']);

        return app(LaundryService::class)->terima($tamu, null, false, $perkiraan, null);
    }

    public function test_PL01_perkiraan_2_koma_5_kg_sama_dengan_tagihan_hasil_timbang_staf(): void
    {
        $berat = PesanLaundry::bacaBerat('2,5');
        $this->assertSame(2.5, $berat);
        $perkiraan = LaundryService::perkiraan($berat);
        $this->assertSame(['berat' => 2.5, 'ditagih' => 2.5, 'harga' => 7000.0, 'subtotal' => 17500.0, 'minimum' => false], $perkiraan);

        // Perkiraan yang tersimpan saat memesan dan tagihan setelah ditimbang 2,5 kg memakai angka yang sama
        $o = $this->pesananLuar(2.5);
        $this->assertSame([2.5, $perkiraan['subtotal']], [(float) $o->items()->sole()->quantity, (float) $o->items()->sole()->subtotal]);
        $o = app(LaundryService::class)->timbang($o, 2.5, $this->akun('hk'));
        $item = $o->items()->sole();
        $this->assertSame([$perkiraan['ditagih'], $perkiraan['subtotal']], [(float) $item->quantity, (float) $item->subtotal]);
        $this->assertSame($perkiraan['subtotal'], (float) $o->invoice->total_amount);
    }

    public function test_PL02_minimum_berat_berlaku_pada_perkiraan_dan_tagihan(): void
    {
        $perkiraan = LaundryService::perkiraan(1.2);
        $this->assertSame([1.2, 2.0, 14000.0, true], [$perkiraan['berat'], $perkiraan['ditagih'], $perkiraan['subtotal'], $perkiraan['minimum']]);

        $o = app(LaundryService::class)->timbang($this->pesananLuar(1.2), 1.2, $this->akun('hk'));
        $this->assertSame($perkiraan['subtotal'], (float) $o->items()->sole()->subtotal);
        $this->assertSame('Berat 1,2 kg (dihitung minimal 2 kg)', $o->items()->sole()->note);

        // Pembulatan 0,1 kg sama di kedua sisi
        $this->assertSame(LaundryService::hitung(3.04, 7000), LaundryService::hitung(3.0, 7000));
        $this->assertSame(['harga' => 7000.0, 'min' => 2.0, 'maks' => 50.0], LaundryService::ketentuan());
    }

    public function test_PL03_formulir_menampilkan_kotak_perkiraan_sesuai_tab(): void
    {
        // Dua baris tetap (tinggi kotak tetap); keterangan "hanya perkiraan" di tooltip ikon info, tanpa keterangan pembayaran dobel
        $layar = Livewire::test(PesanLaundry::class)
            ->assertSee('data-perkiraan-biaya', false)->assertSee('h-[60px]', false)->assertSee('Harga Rp7.000/kg · minimal 2 kg')
            ->assertSeeInOrder(['Perkiraan biaya', '–'])->assertSee('data-info-perkiraan', false)
            ->assertSee('Ini hanya perkiraan. Tagihan akhir mengikuti hasil timbang.')->assertSee('harga: 7000, min: 2, maks: 50', false)
            ->assertDontSee('Dibayar setelah ditimbang melalui tautan WhatsApp')->assertDontSee('Ditagihkan ke kamar')
            ->assertDontSee('x-collapse', false);

        $layar->set('perkiraan', '3')->assertSee('3 kg × Rp7.000/kg')->assertSeeInOrder(['Perkiraan biaya', 'Rp21.000']);
        $layar->set('perkiraan', '1,5')->assertSee('Dihitung minimal 2 kg × Rp7.000/kg')->assertSee('Rp14.000');
        $layar->set('perkiraan', '2,5')->assertSee('2,5 kg × Rp7.000/kg')->assertSee('Rp17.500');
        $layar->set('jenis', 'luar')->assertSee('data-perkiraan-biaya', false)->assertSee('2,5 kg × Rp7.000/kg')
            ->assertDontSee('Dibayar setelah ditimbang melalui tautan WhatsApp');
    }

    public function test_PL04_validasi_berat_dan_perkiraan_di_halaman_status_sampai_ditimbang(): void
    {
        $this->pastikanTamuMasuk();
        $isi = fn ($berat) => Livewire::test(PesanLaundry::class)->set('jenis', 'luar')->set('nama', 'Lukas Wibowo')->set('hp', '085211008899')->set('perkiraan', $berat);

        $isi('60')->call('kirim')->assertHasErrors('perkiraan')->assertSee(PesanLaundry::GALAT_BERAT);
        $isi('0,05')->call('kirim')->assertHasErrors('perkiraan');
        $isi('abc')->call('kirim')->assertHasErrors('perkiraan');
        $this->assertSame(0, ServiceOrder::count());

        // Berat 0 sama dengan tidak diisi: pesanan dibuat dengan perkiraan minimal
        $isi('0')->call('kirim')->assertHasNoErrors()->assertRedirect();
        $this->assertSame(2.0, (float) ServiceOrder::sole()->items()->sole()->quantity);
        ServiceOrder::query()->each(fn ($o) => $o->items()->delete() || true);
        ServiceOrder::query()->delete();

        $isi('3,5')->call('kirim')->assertHasNoErrors()->assertRedirect();
        $o = ServiceOrder::sole();
        // Perkiraan tidak menjadi tagihan: belum ada nota sampai ditimbang
        $this->assertNull($o->invoice_id);
        $this->get($o->urlStatus())->assertOk()->assertSee('data-perkiraan-laundry', false)
            ->assertSee('Perkiraan 3,5 kg × Rp7.000/kg')->assertSee('Rp24.500')->assertSee('menunggu ditimbang');

        app(LaundryService::class)->timbang($o, 4, $this->akun('hk'));
        $this->get($o->urlStatus())->assertOk()->assertDontSee('data-perkiraan-laundry', false)->assertDontSee('Perkiraan 3,5 kg');
    }

    public function test_PL05_tamu_menginap_tagih_kamar_status_menampilkan_perkiraan(): void
    {
        $fo = $this->akun('fo');
        $r = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Hasan Basri', 'phone' => '081322006677']),
            CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-08'), [$this->kamar('104')->id], $fo);
        Carbon::setTestNow('2026-10-06 15:00:00');
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        app(ReservasiService::class)->checkIn($r, [], false, null, $fo);
        $o = app(LaundryService::class)->terima($r->customer, $r->fresh()->rooms->first(), true, 2.5, null);

        $this->get($o->urlStatus())->assertOk()->assertSee('Perkiraan 2,5 kg × Rp7.000/kg')->assertSee('Rp17.500')->assertSee('Digabung ke tagihan kamar');
    }
}
