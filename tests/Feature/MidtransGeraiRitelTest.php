<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\ReservasiService;
use App\Support\Pelanggan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Bayar di gerai ritel (Indomaret, Alfamart) lewat Midtrans Core API (payment_type cstore). Midtrans tidak pernah
 * dipanggil sungguhan: charge dan status diganti di subkelas.
 */
class MidtransGeraiRitelTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private PembayaranMidtrans $midtrans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Http::fake();
        config(['services.midtrans.server_key' => 'uji-server', 'services.midtrans.client_key' => 'uji-client', 'services.fonnte.token' => null]);
        $this->midtrans = new class extends PembayaranMidtrans
        {
            public array $dikirim = [];

            public array $status = [];

            protected function chargeDiMidtrans(array $parameter): array
            {
                $this->dikirim[] = $parameter;

                return ['order_id' => $parameter['transaction_details']['order_id'], 'payment_type' => 'cstore', 'transaction_status' => 'pending',
                    'store' => $parameter['cstore']['store'], 'payment_code' => $parameter['cstore']['store'] === 'indomaret' ? '25112345678901' : 'ALF0123456789'];
            }

            protected function statusDiMidtrans(string $idMidtrans): array
            {
                return $this->status[$idMidtrans] ?? throw new RuntimeException('404 Transaction does not exist');
            }

            protected function akhiriDiMidtrans(string $idMidtrans): void {}
        };
        $this->app->instance(PembayaranMidtrans::class, $this->midtrans);
    }

    private function reservasi(): Reservation
    {
        $tamu = Pelanggan::dariIsian(['name' => 'Rizky Pratama', 'phone' => '081299110022'], null, 'hp');

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
    }

    public function test_G01_charge_indomaret_dan_alfamart_menghasilkan_kode_bayar(): void
    {
        $r = $this->reservasi();

        $indo = $this->midtrans->buatTagihan($r, 'indomaret');
        $this->assertSame(['indomaret', '25112345678901'], [$indo['metode'], $indo['nomor']]);
        $this->assertSame(['payment_type' => 'cstore', 'cstore' => ['store' => 'indomaret', 'message' => 'Wisma Trans']],
            array_intersect_key($this->midtrans->dikirim[0], array_flip(['payment_type', 'cstore'])));
        $this->assertLessThanOrEqual(20, mb_strlen($this->midtrans->dikirim[0]['cstore']['message']));
        $this->assertArrayHasKey('custom_expiry', $this->midtrans->dikirim[0]);

        $alfa = $this->midtrans->buatTagihan($r->fresh(), 'alfamart');
        $this->assertSame(['alfamart', 'ALF0123456789'], [$alfa['metode'], $alfa['nomor']]);
        $this->assertSame(['store' => 'alfamart', 'alfamart_free_text_1' => 'Wisma Trans '.$r->reservation_code], $this->midtrans->dikirim[1]['cstore']);

        // Tercatat sebagai gerai ritel, labelnya nama gerai
        $p = Payment::where('midtrans_order_id', $alfa['order_id'])->sole();
        $this->assertSame(['retail_outlet', 'Alfamart'], [$p->method, $p->labelMetode()]);
        $this->assertSame('Indomaret', Payment::where('midtrans_order_id', $indo['order_id'])->sole()->labelMetode());

        // Halaman tamu menampilkan kelompok Gerai ritel dan instruksinya
        $this->get($r->fresh()->urlStatus())->assertOk()->assertSee('Bayar di gerai')->assertSee('Indomaret')->assertSee('Alfamart')
            ->assertSee('Sebutkan ingin membayar Plasamall.')->assertSee('Sebutkan ingin membayar Midtrans.')->assertSee('Simpan struk sebagai bukti.');
    }

    public function test_G02_settlement_mengubah_pembayaran_menjadi_berhasil_dan_label_tampil(): void
    {
        $r = $this->reservasi();
        $t = $this->midtrans->buatTagihan($r, 'indomaret');
        $this->midtrans->status[$t['order_id']] = ['order_id' => $t['order_id'], 'transaction_status' => 'settlement', 'status_code' => '200',
            'gross_amount' => $t['jumlah'].'.00', 'payment_type' => 'cstore', 'store' => 'indomaret', 'payment_code' => '25112345678901',
            'transaction_id' => 'trx-1', 'transaction_time' => '2026-10-06 10:05:00', 'settlement_time' => '2026-10-06 10:30:00'];

        $this->midtrans->sinkronkan($r->fresh());

        $p = Payment::where('midtrans_order_id', $t['order_id'])->sole();
        $this->assertSame(['success', 'retail_outlet', 'Indomaret'], [$p->status, $p->method, $p->labelMetode()]);
        $this->assertSame('confirmed', $r->fresh()->status);
        $this->assertStringContainsString('Uang muka diterima lewat Midtrans (Indomaret)', $r->logs()->where('status', 'confirmed')->value('note'));

        // Label metode di halaman reservasi, Keuangan › Pembayaran, dan nota
        $this->get($r->fresh()->urlStatus())->assertSee('Indomaret ·');
        $this->actingAs($this->akun('manager'))->get(route('staf.keuangan.pembayaran', ['tanggal' => '2026-10-06']))->assertOk()->assertSee('Indomaret');
        $this->assertStringContainsString('Indomaret', app(NotaPdf::class)->html($r->stayInvoice->fresh()));
    }
}
