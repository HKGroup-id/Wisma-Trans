<?php

namespace Tests\Feature;

use App\Livewire\Staf\Keuangan\Nota;
use App\Livewire\Staf\Keuangan\Pembayaran;
use App\Livewire\Staf\Reservasi\ProsesCheckOut;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PembayaranService;
use App\Services\Realtime\Denyut;
use App\Services\Reservasi\ReservasiService;
use App\Support\Nomor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Hak akses pengembalian dana (gate process-refund): catat transfer/tunai, kirim ulang refund Midtrans yang gagal,
 * dana tidak dikembalikan, dan pengembalian kelebihan bayar di Check-out hanya Manager. FO melihat antrean (baca saja),
 * F&B tidak melihat tabnya. Menerima pembayaran tetap FO/F&B. Midtrans tidak pernah dipanggil sungguhan.
 */
class HakPengembalianDanaTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private PembayaranMidtrans $midtrans;

    private int $hp = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        Carbon::setTestNow('2026-10-06 10:00:00');
        config(['services.midtrans.server_key' => 'uji-server', 'services.midtrans.client_key' => 'uji-client']);
        $this->midtrans = new class extends PembayaranMidtrans
        {
            public array $refund = [];

            public bool $gagal = true;

            protected function refundDiMidtrans(string $idMidtrans, array $parameter): array
            {
                $this->refund[] = ['order_id' => $idMidtrans] + $parameter;
                if ($this->gagal) {
                    throw new RuntimeException('Midtrans API is returning API error. HTTP status code: 412');
                }

                return ['status_code' => '200', 'status_message' => 'Success, refund request is approved', 'order_id' => $idMidtrans,
                    'refund_amount' => (string) $parameter['amount'], 'refund_key' => $parameter['refund_key']];
            }

            protected function akhiriDiMidtrans(string $idMidtrans): void {}
        };
        $this->app->instance(PembayaranMidtrans::class, $this->midtrans);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Nota layanan makanan (terlihat oleh FO, F&B, dan Manager) lunas tunai, lalu refund manual menunggu. */
    private function refundManual(float $jumlah = 30000): Payment
    {
        $tamu = Customer::create(['full_name' => 'Maria Goreti', 'phone' => '0812770011'.str_pad((string) ++$this->hp, 2, '0', STR_PAD_LEFT)]);
        $n = Invoice::create(['invoice_number' => Nomor::nota(), 'invoice_type' => 'service', 'customer_id' => $tamu->id,
            'payment_term' => 'immediate', 'issue_date' => today()->toDateString(), 'status' => 'issued']);
        $n->items()->create(['item_type' => 'fnb', 'description' => 'Nasi Goreng', 'service_date' => today()->toDateString(), 'quantity' => 1, 'unit_price' => 100000, 'subtotal' => 100000]);
        $n = app(NotaService::class)->hitungUlang($n);
        app(PembayaranService::class)->catatManual($n, 100000, 'cash', 'service', $this->akun('fo'));

        return app(PembayaranService::class)->ajukanRefund($n->fresh(), $jumlah, 'Uji pengembalian');
    }

    /** Uang muka GoPay; pembatalan memanggil refund Midtrans palsu yang gagal sehingga masuk antrean "Coba refund lagi". */
    private function refundMidtransGagal(): Payment
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
        $this->midtrans->terapkan(['order_id' => $r->awalanMidtrans().'-AAAA', 'transaction_status' => 'settlement', 'payment_type' => 'gopay',
            'gross_amount' => (string) $r->dp_amount_required, 'settlement_time' => '2026-10-06 10:05:00']);
        $this->konfirmasiHp($r);
        $this->post(route('reservasi.batal', ['kode' => $r->reservation_code]), ['t' => $r->fresh()->access_token, 'alasan' => 'Jadwal berubah']);

        return Payment::where('transaction_type', 'refund')->where('status', 'pending')->latest('id')->firstOrFail();
    }

    /** Walk-in Kamar 107 6–7 Okt, lunas di muka, sudah check-in, lalu dibayar lagi Rp50.000 (lebih bayar). */
    private function lebihBayar(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Yohanes Lado', 'phone' => '081355001122']);
        $r = app(ReservasiService::class)->buatLangsung($tamu, CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-07'),
            [$this->kamar('107')->id], $this->akun('fo'));
        $r = $this->lunasiWalkIn($r);
        app(ReservasiService::class)->checkIn($r, [], false, null, $this->akun('fo'));
        $nota = $r->fresh()->stayInvoice;
        Payment::create(['payment_code' => 'PAY-LEBIH', 'invoice_id' => $nota->id, 'transaction_type' => 'payment', 'payment_purpose' => 'settlement',
            'amount' => 50000, 'method' => 'cash', 'channel' => 'manual', 'status' => 'success', 'paid_at' => now()]);
        $nota->paid_amount = (float) $nota->paid_amount + 50000;
        app(NotaService::class)->hitungUlang($nota);

        return $r->fresh();
    }

    /** Setiap aksi pengembalian dipanggil langsung (layar baru per panggilan karena 403 menghentikan komponen). */
    private function semuaAksiDitolak(string $akun, Payment $manual, Payment $gagal): void
    {
        $layar = fn () => Livewire::actingAs($this->akun($akun))->test(Pembayaran::class);
        $layar()->call('mulai', $manual->id, 'selesai')->assertForbidden();
        $layar()->call('mulai', $manual->id, 'hangus')->assertForbidden();
        $layar()->set('metodeRefund', 'cash')->set('tanggalTransfer', '2026-10-06')->call('selesaikan')->assertForbidden();
        $layar()->set('catatan', 'Tidak diambil')->call('hanguskan')->assertForbidden();
        $layar()->call('cobaLagi', $gagal->id)->assertForbidden();
    }

    public function test_HR01_manager_mencatat_transfer_dan_menandai_tidak_diambil(): void
    {
        $transfer = $this->refundManual();
        $hangus = $this->refundManual(20000);

        $layar = Livewire::actingAs($this->akun('manager'))->test(Pembayaran::class)->set('tab', 'refund')
            ->assertSeeHtml('data-tandai-ditransfer')->assertSeeHtml('data-tandai-tidak-diambil')->assertDontSeeHtml('data-diproses-manager')
            ->assertDontSee('Transfer dicatat FO');
        $layar->call('mulai', $transfer->id, 'selesai')->set('metodeRefund', 'bank_transfer')->set('catatan', 'REF77')->call('selesaikan')->assertHasNoErrors();
        $this->assertSame(['success', $this->akun('manager')->id], [$transfer->fresh()->status, (int) $transfer->fresh()->received_by]);

        $layar->call('mulai', $hangus->id, 'hangus')->set('catatan', 'Tamu tidak bisa dihubungi')->call('hanguskan')->assertHasNoErrors()
            ->assertSee('Tidak ada dana yang perlu dikembalikan.');
        $this->assertSame('expired', $hangus->fresh()->status);
    }

    public function test_HR02_manager_mengirim_ulang_refund_midtrans_yang_gagal(): void
    {
        $refund = $this->refundMidtransGagal();
        $this->assertCount(1, $this->midtrans->refund);

        $this->midtrans->gagal = false;
        Livewire::actingAs($this->akun('manager'))->test(Pembayaran::class)->set('tab', 'refund')
            ->assertSeeHtml('data-coba-refund')->call('cobaLagi', $refund->id)->assertHasNoErrors();
        $this->assertSame('success', $refund->fresh()->status);
        $this->assertCount(2, $this->midtrans->refund);
    }

    public function test_HR03_fo_hanya_melihat_antrean_dan_semua_aksi_ditolak(): void
    {
        $manual = $this->refundManual();
        $gagal = $this->refundMidtransGagal();
        $jumlahPanggil = count($this->midtrans->refund);

        $layar = Livewire::actingAs($this->akun('fo'))->test(Pembayaran::class)->set('tab', 'refund')->assertSet('tab', 'refund')
            ->assertSee($manual->invoice->invoice_number)->assertSee('Diproses Manager')
            ->assertDontSeeHtml('data-tandai-ditransfer')->assertDontSeeHtml('data-tandai-tidak-diambil')->assertDontSeeHtml('data-coba-refund')
            ->assertDontSee('Transfer dicatat FO');
        // Lencana jumlah di tab hanya untuk yang memproses
        $this->assertStringNotContainsString('bg-status-dirty px-1.5', $layar->html());

        $this->semuaAksiDitolak('fo', $manual, $gagal);

        $this->assertSame(['pending', 'pending'], [$manual->fresh()->status, $gagal->fresh()->status]);
        $this->assertCount($jumlahPanggil, $this->midtrans->refund);
    }

    public function test_HR04_fnb_tidak_melihat_tab_dan_semua_aksi_ditolak(): void
    {
        $manual = $this->refundManual();
        $gagal = $this->refundMidtransGagal();

        $layar = Livewire::actingAs($this->akun('fnb'))->test(Pembayaran::class)
            ->assertDontSee('Perlu pengembalian dana')
            ->set('tab', 'refund')->assertSet('tab', 'transaksi')->assertDontSee('Diproses Manager');
        $this->actingAs($this->akun('fnb'))->get(route('staf.keuangan.pembayaran', ['tab' => 'refund']))->assertOk()
            ->assertDontSee('Perlu pengembalian dana')->assertDontSee('Diproses Manager');

        $this->semuaAksiDitolak('fnb', $manual, $gagal);
        $this->assertSame(['pending', 'pending'], [$manual->fresh()->status, $gagal->fresh()->status]);
    }

    public function test_HR05_lencana_kartu_dan_dashboard_hanya_untuk_manager(): void
    {
        $this->refundManual();

        foreach (['manager' => true, 'fo' => false, 'fnb' => false] as $akun => $boleh) {
            $denyut = Denyut::untuk($this->akun($akun));
            $this->assertSame($boleh, array_key_exists('refund', $denyut['lencana']), "Lencana menu untuk {$akun}");
            $nota = Livewire::actingAs($this->akun($akun))->test(Nota::class);
            $boleh ? $nota->assertSeeHtml('data-kartu="refund"') : $nota->assertDontSeeHtml('data-kartu="refund"');
            $dashboard = $this->actingAs($this->akun($akun))->get(route('staf.dashboard'))->assertOk();
            $boleh ? $dashboard->assertSee('Perlu pengembalian dana') : $dashboard->assertDontSee('Perlu pengembalian dana');
        }
        $this->assertSame(1, Denyut::untuk($this->akun('manager'))['lencana']['refund']);
    }

    public function test_HR06_kelebihan_bayar_di_check_out_hanya_dikembalikan_manager(): void
    {
        $r = $this->lebihBayar();

        $fo = Livewire::actingAs($this->akun('fo'))->test(ProsesCheckOut::class, ['kode' => $r->reservation_code])
            ->assertSee('Kelebihan bayar Rp50.000')->assertSeeHtml('data-lebih-diproses-manager')->assertDontSee('Catat pengembalian');
        $fo->set('metode', 'cash')->call('kembalikan', 'stay')->assertForbidden();
        $this->assertSame(0, Payment::where('transaction_type', 'refund')->count());

        Livewire::actingAs($this->akun('manager'))->test(ProsesCheckOut::class, ['kode' => $r->reservation_code])
            ->assertSee('Kembalikan Rp50.000 ke tamu')->assertSee('Catat pengembalian')
            ->set('metode', 'cash')->call('kembalikan', 'stay')->assertHasNoErrors();
        $refund = Payment::where('transaction_type', 'refund')->sole();
        $this->assertSame(['success', 50000.0, $this->akun('manager')->id], [$refund->status, (float) $refund->amount, (int) $refund->received_by]);
    }

    public function test_HR07_fo_check_out_dengan_lebih_bayar_masuk_antrean_manager(): void
    {
        $r = $this->lebihBayar();
        Carbon::setTestNow('2026-10-07 10:00:00');

        Livewire::actingAs($this->akun('fo'))->test(ProsesCheckOut::class, ['kode' => $r->reservation_code])
            ->call('checkOut')->assertHasNoErrors()->assertRedirect(route('staf.check-out'));
        $this->assertSame('checked_out', $r->fresh()->status);
        $this->assertStringContainsString('Kelebihan bayar Rp50.000 masuk antrean pengembalian dana, diproses Manager.', session('status'));
        $this->assertSame([50000.0, 'pending'], [(float) Payment::where('transaction_type', 'refund')->sole()->amount, Payment::where('transaction_type', 'refund')->sole()->status]);
    }

    public function test_HR08_terima_bayar_fo_dan_fnb_tetap_berjalan(): void
    {
        foreach (['fo', 'fnb'] as $i => $akun) {
            $tamu = Customer::create(['full_name' => 'Tamu '.$akun, 'phone' => '08127700330'.$i]);
            $n = Invoice::create(['invoice_number' => Nomor::nota(), 'invoice_type' => 'service', 'customer_id' => $tamu->id,
                'payment_term' => 'immediate', 'issue_date' => today()->toDateString(), 'status' => 'issued']);
            $n->items()->create(['item_type' => 'fnb', 'description' => 'Es Teh', 'service_date' => today()->toDateString(), 'quantity' => 1, 'unit_price' => 50000, 'subtotal' => 50000]);
            $n = app(NotaService::class)->hitungUlang($n);

            Livewire::actingAs($this->akun($akun))->test(Nota::class)->call('terimaBayar', $n->id)
                ->set('jumlah', '50000')->set('metode', 'cash')->set('diterima', '50000')->call('bayar')->assertHasNoErrors();
            $this->assertSame('paid', $n->fresh()->status, "Terima bayar oleh {$akun}");
        }
        // Manager tetap tidak mencatat pembayaran masuk (kecuali nota aula, gate record-hall-payment)
        Livewire::actingAs($this->akun('manager'))->test(Nota::class)->call('terimaBayar', $n->id)->assertForbidden();
    }
}
