<?php

namespace Tests\Feature;

use App\Contracts\BayarOnline;
use App\Livewire\Staf\Layanan\PapanPesanan;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Notifikasi\NotifikasiLayanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Pesanan makanan "bayar sekarang" baru diproses dapur setelah pembayaran berhasil (halaman tamu dan Papan Pesanan). */
class FnbBayarDuluTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        config(['services.midtrans.server_key' => 'uji-server-key', 'services.midtrans.client_key' => 'uji-client-key', 'services.fonnte.token' => null]);
        // Tagihan tidak meminta ke Midtrans sungguhan
        $this->app->instance(PembayaranMidtrans::class, new class extends PembayaranMidtrans
        {
            public function buatTagihan(BayarOnline $order, string $metode): array
            {
                $tagihan = ['metode' => $metode, 'order_id' => 'WT-UJI', 'jumlah' => $order->jumlahBayar(), 'nomor' => '8277000012345678', 'kode_perusahaan' => null, 'qr' => null];
                Cache::put(PembayaranMidtrans::kunci($order, 'tagihan'), $tagihan);

                return $tagihan;
            }

            public function sinkronkan(BayarOnline $order): void {}
        });
    }

    private function pesanan(): ServiceOrder
    {
        $nasi = Service::create(['code' => 'F-NGK', 'name' => 'Nasi Goreng Kampung', 'category' => 'fnb', 'menu_group' => 'Makanan Utama',
            'department' => 'fnb', 'unit' => 'porsi', 'price' => 35000, 'is_active' => true]);
        $this->postJson(route('resto.pesan'), ['items' => [['id' => $nasi->id, 'qty' => 1]], 'name' => 'Dian Permata', 'phone' => '081234567890',
            'serving_type' => 'dine_in', 'metode' => 'bca_va'])->assertOk();

        return ServiceOrder::sole();
    }

    public function test_FB01_belum_lunas_tidak_di_antre_tetapi_di_menunggu_pembayaran(): void
    {
        $o = $this->pesanan();
        $papan = Livewire::actingAs($this->akun('fnb'))->test(PapanPesanan::class)
            ->assertViewHas('kolom', fn ($k) => $k['pending']->isEmpty())
            ->assertViewHas('menungguBayar', fn ($m) => $m->pluck('id')->all() === [$o->id])
            ->assertSee('data-menunggu-bayar-papan', false)->assertSee('Belum dibayar · jangan diproses')
            ->assertDontSeeHtml('wire:click="mulai('.$o->id.')"');

        // Detail: label Menunggu pembayaran, tanpa tombol dapur
        $papan->call('open', $o->id)->assertSee('data-lencana-menunggu-bayar', false)->assertDontSee('Mulai masak');

        // Lunas (webhook Midtrans): pindah ke kolom Antre, bagian menunggu hilang
        $o->invoice->update(['status' => 'paid']);
        Livewire::actingAs($this->akun('fnb'))->test(PapanPesanan::class)
            ->assertViewHas('kolom', fn ($k) => $k['pending']->pluck('id')->all() === [$o->id])
            ->assertViewHas('menungguBayar', fn ($m) => $m->isEmpty())
            ->assertDontSee('data-menunggu-bayar-papan', false);
    }

    public function test_FB02_halaman_tamu_belum_diproses_lalu_pembayaran_diterima(): void
    {
        $o = $this->pesanan();
        $this->get($o->urlStatus())->assertOk()
            ->assertSee('data-pemberitahuan-bayar', false)->assertSee('Pesanan belum diproses.')
            ->assertSee('Dapur mulai menyiapkan setelah pembayaran berhasil. Bila belum dibayar sampai '.$o->batasBayar()->format('H.i').' WITA, pesanan dibatalkan otomatis.');
        // WA status pesanan yang belum dibayar
        $this->assertStringContainsString('Pesanan diproses setelah pembayaran berhasil.', app(NotifikasiLayanan::class)->teksMakanan($o));

        $o->invoice->update(['status' => 'paid']);
        $this->get($o->fresh()->urlStatus())->assertOk()
            ->assertSee('Pembayaran diterima. Pesanan sedang disiapkan dapur.')->assertDontSee('Pesanan belum diproses.');
        $this->assertStringNotContainsString('Pesanan diproses setelah pembayaran berhasil.', app(NotifikasiLayanan::class)->teksMakanan($o->fresh()));

        // Panel pembayaran resto: catatan di atas tombol bayar
        $this->get(route('menu'))->assertSee('data-catatan-proses', false);
    }
}
