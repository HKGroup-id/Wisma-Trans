<?php

namespace Tests\Feature;

use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Halaman berganti cepat setelah uang muka dibayar: WhatsApp/email dikirim setelah respons (defer), dan endpoint cek
 * tidak menanyakan Midtrans untuk reservasi yang sudah lunas atau lebih dari sekali per 2 detik per order_id.
 */
class PercepatPembayaranTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private PembayaranMidtrans $midtrans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        Mail::fake();
        config(['services.midtrans.server_key' => 'uji-server', 'services.midtrans.client_key' => 'uji-client', 'services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->midtrans = new class extends PembayaranMidtrans
        {
            public array $cek = [];

            public string $status = 'pending';

            protected function statusDiMidtrans(string $idMidtrans): array
            {
                $this->cek[] = $idMidtrans;

                return ['order_id' => $idMidtrans, 'transaction_status' => $this->status, 'payment_type' => 'qris', 'gross_amount' => '360000.00'];
            }

            protected function akhiriDiMidtrans(string $idMidtrans): void {}
        };
        $this->app->instance(PembayaranMidtrans::class, $this->midtrans);
    }

    private function reservasi(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
    }

    private function settlement(Reservation $r): array
    {
        return ['order_id' => $r->awalanMidtrans().'-AAAA', 'transaction_status' => 'settlement', 'payment_type' => 'qris',
            'gross_amount' => (string) $r->dp_amount_required, 'status_code' => '200'];
    }

    private function waKePemesan(): int
    {
        return Http::recorded(fn (Request $q) => ($q['target'] ?? null) === '081299110022')->count();
    }

    public function test_PC01_notifikasi_uang_muka_dijalankan_setelah_respons(): void
    {
        $this->withDefer();
        $r = $this->reservasi();
        $this->assertSame(0, $this->waKePemesan()); // pesan "reservasi dibuat" juga tertunda

        $this->midtrans->terapkan($this->settlement($r));
        // Status sudah berubah, tetapi belum ada WhatsApp atau email yang dikirim
        $this->assertSame('confirmed', $r->fresh()->status);
        Mail::assertNothingSent();
        $this->assertSame(0, $this->waKePemesan());

        // Notifikasi yang sama datang lagi (misalnya webhook dan cek status bersamaan): tetap satu kiriman
        $this->midtrans->terapkan($this->settlement($r));

        app(DeferredCallbackCollection::class)->invoke();
        Mail::assertSent(RingkasanReservasi::class, fn ($m) => $m->hasTo('rizky@contoh.id') && str_contains($m->subjek, 'terkonfirmasi'));
        Mail::assertSentCount(1);
        Http::assertSent(fn (Request $q) => $q['target'] === '081299110022' && str_contains($q['message'], 'uang muka *Rp360.000* sudah kami terima'));
        $this->assertSame(1, Http::recorded(fn (Request $q) => str_contains((string) $q['message'], 'sudah kami terima'))->count());
    }

    public function test_PC02_webhook_midtrans_mengirim_notifikasi_setelah_respons(): void
    {
        $this->withDefer();
        $r = $this->reservasi();
        app(DeferredCallbackCollection::class)->invoke(); // pesan "reservasi dibuat"
        $st = $this->settlement($r);
        $st['signature_key'] = hash('sha512', $st['order_id'].$st['status_code'].$st['gross_amount'].'uji-server');

        // Request HTTP: callback tertunda dijalankan Laravel setelah respons dikirim (terminate)
        $this->postJson(route('midtrans.notifikasi'), $st)->assertOk();
        $this->assertSame('confirmed', $r->fresh()->status);
        Mail::assertSent(RingkasanReservasi::class);
        Http::assertSent(fn (Request $q) => str_contains((string) $q['message'], 'sudah kami terima'));
    }

    public function test_PC03_endpoint_cek_tidak_menanyakan_midtrans_untuk_reservasi_lunas(): void
    {
        $r = $this->reservasi();
        $this->midtrans->terapkan($this->settlement($r));
        $this->midtrans->cek = [];

        $this->getJson(route('reservasi.cek', ['kode' => $r->reservation_code, 't' => $r->access_token]))
            ->assertOk()->assertExactJson(['dibayar' => true, 'batal' => false]);
        $this->assertSame([], $this->midtrans->cek);
    }

    public function test_PC04_satu_panggilan_midtrans_per_order_per_dua_detik(): void
    {
        $r = $this->reservasi();
        app(PembayaranMidtrans::class)->catatPercobaan($r, $r->awalanMidtrans().'-AAAA', $r->jumlahBayar(), 'qris');
        $cek = fn () => $this->getJson(route('reservasi.cek', ['kode' => $r->reservation_code, 't' => $r->access_token]))->assertOk();

        $cek()->assertExactJson(['dibayar' => false, 'batal' => false]);
        $cek();
        $cek();
        $this->assertCount(1, $this->midtrans->cek);

        $this->travel(3)->seconds();
        $this->midtrans->status = 'settlement';
        $cek()->assertExactJson(['dibayar' => true, 'batal' => false]);
        $this->assertCount(2, $this->midtrans->cek);
        // Sudah lunas: cek berikutnya tanpa Midtrans
        $this->travel(3)->seconds();
        $cek();
        $this->assertCount(2, $this->midtrans->cek);
    }

    public function test_PC05_halaman_bayar_memuat_tampilan_lunas_dan_polling_bertahap(): void
    {
        $this->withoutVite();
        $r = $this->reservasi();
        $this->get($r->urlStatus())->assertOk()
            ->assertSee('data-bayar-lunas', false)->assertSee('Pembayaran diterima. Reservasi terkonfirmasi.')->assertSee('Memeriksa…')
            ->assertSee('jedaCek() { const l = Date.now() - this.tampilSejak; return l < 120000 ? 2000 : (l < 600000 ? 5000 : 15000); }', false)
            ->assertSee('location.reload();', false)->assertDontSee('data.dibayar ? 300', false);
    }

    public function test_PC06_settlement_dari_status_api_mengonfirmasi_tepat_satu_kali_walau_dicek_dua_kali(): void
    {
        $this->withDefer();
        $r = $this->reservasi();
        app(DeferredCallbackCollection::class)->invoke(); // pesan "reservasi dibuat"
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        app(PembayaranMidtrans::class)->catatPercobaan($r, $r->awalanMidtrans().'-AAAA', $r->jumlahBayar(), 'qris');
        $this->midtrans->status = 'settlement';
        $cek = fn () => $this->getJson(route('reservasi.cek', ['kode' => $r->reservation_code, 't' => $r->access_token]))->assertOk();

        $cek()->assertExactJson(['dibayar' => true, 'batal' => false]);
        // Pemeriksaan kedua tepat sesudahnya (tab kembali aktif + interval): tidak ada proses ganda
        $this->travel(3)->seconds();
        $cek()->assertExactJson(['dibayar' => true, 'batal' => false]);
        app(DeferredCallbackCollection::class)->invoke();

        $this->assertSame('confirmed', $r->fresh()->status);
        $this->assertSame(1, Payment::where('midtrans_order_id', $r->awalanMidtrans().'-AAAA')->where('status', 'success')->count());
        $this->assertSame(1, $r->logs()->where('status', 'confirmed')->count());
        Mail::assertSentCount(1);
        $this->assertSame(1, Http::recorded(fn (Request $q) => str_contains((string) $q['message'], 'sudah kami terima'))->count());
    }
}
