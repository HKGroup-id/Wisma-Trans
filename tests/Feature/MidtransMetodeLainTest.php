<?php

namespace Tests\Feature;

use App\Livewire\Tamu\PesanKamar;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Setting;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Semua metode Midtrans per kelompok: GoPay/ShopeePay lewat Core API, metode lain lewat Snap, metode aktif dari
 * Pengaturan, batas bayar uang muka, dan teks batas pembatalan. Midtrans tidak pernah dipanggil sungguhan: charge,
 * token Snap, status, dan expire diganti di subkelas.
 */
class MidtransMetodeLainTest extends TestCase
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
            public array $charge = [];

            public array $snap = [];

            public array $diakhiri = [];

            public array $status = [];

            protected function chargeDiMidtrans(array $parameter): array
            {
                $this->charge[] = $parameter;
                $id = $parameter['transaction_details']['order_id'];

                return ['order_id' => $id, 'payment_type' => $parameter['payment_type'], 'transaction_status' => 'pending', 'actions' => array_values(array_filter([
                    $parameter['payment_type'] === 'gopay' ? ['name' => 'generate-qr-code', 'method' => 'GET', 'url' => "https://api.sandbox.midtrans.com/v2/gopay/{$id}/qr-code"] : null,
                    ['name' => 'deeplink-redirect', 'method' => 'GET', 'url' => "https://simulator.sandbox.midtrans.com/{$parameter['payment_type']}/ui/{$id}"],
                ]))];
            }

            protected function tokenDiMidtrans(array $parameter): string
            {
                $this->snap[] = $parameter;

                return 'token-snap-'.count($this->snap);
            }

            protected function statusDiMidtrans(string $idMidtrans): array
            {
                return $this->status[$idMidtrans] ?? throw new RuntimeException('404 Transaction does not exist');
            }

            protected function akhiriDiMidtrans(string $idMidtrans): void
            {
                $this->diakhiri[] = $idMidtrans;
            }
        };
        $this->app->instance(PembayaranMidtrans::class, $this->midtrans);
    }

    private function reservasi(string $masuk = '2026-10-20', string $keluar = '2026-10-22'): Reservation
    {
        $tamu = Customer::firstOrCreate(['phone' => '081299110022'], ['full_name' => 'Rizky Pratama', 'email' => 'rizky@contoh.id']);

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), [$this->tipe('STD')->id => 1]);
    }

    private function bayar(Reservation $r, string $metode)
    {
        $this->pastikanTamuMasuk();

        return $this->postJson(route('reservasi.bayar', ['kode' => $r->reservation_code, 't' => $r->access_token]), ['metode' => $metode]);
    }

    public function test_M01_gopay_dan_shopeepay_lewat_core_api_dengan_deeplink_dan_qr(): void
    {
        $r = $this->reservasi();

        $gopay = $this->bayar($r, 'gopay')->assertOk()->json('tagihan');
        $p = $this->midtrans->charge[0];
        $this->assertSame('gopay', $p['payment_type']);
        $this->assertSame(['enable_callback' => true, 'callback_url' => $r->urlStatus()], $p['gopay']);
        $this->assertSame(['order_id' => $gopay['order_id'], 'gross_amount' => $r->jumlahBayar()], $p['transaction_details']);
        $this->assertArrayHasKey('custom_expiry', $p);
        $this->assertStringContainsString('/gopay/'.$gopay['order_id'].'/qr-code', $gopay['qr']);
        $this->assertStringContainsString('/gopay/ui/', $gopay['deeplink']);
        $this->assertNull($gopay['snap_token']);

        $bayar = Payment::where('midtrans_order_id', $gopay['order_id'])->sole();
        $this->assertSame(['pending', 'qris', 'GoPay'], [$bayar->status, $bayar->method, $bayar->labelMetode()]);

        $shopee = $this->bayar($r->fresh(), 'shopeepay')->assertOk()->json('tagihan');
        $p = $this->midtrans->charge[1];
        $this->assertSame('shopeepay', $p['payment_type']);
        $this->assertSame(['callback_url' => $r->urlStatus()], $p['shopeepay']);
        $this->assertNull($shopee['qr']);
        $this->assertStringContainsString('/shopeepay/ui/', $shopee['deeplink']);
        $this->assertSame('ShopeePay', Payment::where('midtrans_order_id', $shopee['order_id'])->sole()->labelMetode());

        // Halaman instruksi: tombol buka aplikasi dan teks scan QR disiapkan
        $this->get($r->urlStatus())->assertOk()->assertSee('data-bayar-dompet', false)
            ->assertSee("'Buka ' + info(tagihan.metode).nama", false)->assertSee("'Scan dengan aplikasi ' + info(tagihan.metode).nama", false);
    }

    public function test_M02_token_snap_memakai_enabled_payments_yang_benar(): void
    {
        // Semua metode Snap diaktifkan agar bisa diuji satu per satu
        Setting::set(PembayaranMidtrans::KUNCI_AKTIF, implode(',', array_keys(PembayaranMidtrans::METODE)));
        $r = $this->reservasi();

        // Kode enabled_payments yang diharapkan, ditulis terpisah dari PembayaranMidtrans::SNAP
        $harapan = [
            'dana' => 'dana', 'google_pay' => 'google_pay', 'credit_card' => 'credit_card', 'debit_card' => 'credit_card',
            'cimb_va' => 'cimb_va', 'danamon_va' => 'danamon_va', 'bsi_va' => 'bsi_va',
            'bca_klikpay' => 'bca_klikpay', 'bri_epay' => 'bri_epay', 'cimb_clicks' => 'cimb_clicks', 'danamon_online' => 'danamon_online', 'uob_ezpay' => 'uob_ezpay',
            'akulaku' => 'akulaku', 'kredivo' => 'kredivo',
        ];
        $this->assertEqualsCanonicalizing(array_keys($harapan), array_keys(PembayaranMidtrans::SNAP));
        foreach ($harapan as $metode => $kode) {
            $t = $this->midtrans->buatTagihan($r->fresh(), $metode);
            $p = end($this->midtrans->snap);
            $this->assertSame($metode, $t['metode']);
            $this->assertSame('token-snap-'.count($this->midtrans->snap), $t['snap_token']);
            $this->assertSame([$kode], $p['enabled_payments'], $metode);
            $this->assertSame(['secure' => true], $p['credit_card']);
            $this->assertSame(['order_id' => $t['order_id'], 'gross_amount' => $r->jumlahBayar()], $p['transaction_details']);
            $this->assertSame('Rizky Pratama', $p['customer_details']['first_name']);
            $this->assertSame($r->rincianBayar(), $p['item_details']);
            $this->assertSame('pending', Payment::where('midtrans_order_id', $t['order_id'])->value('status'));
        }
        // Setiap token Snap memakai enabled_payments (tidak ada lagi Snap tanpa batasan metode)
        $this->assertCount(count($harapan), array_filter($this->midtrans->snap, fn ($p) => isset($p['enabled_payments'])));
        $this->assertSame('Google Pay', Payment::where('note', 'Dipilih tamu: Google Pay')->sole()->labelMetode());
        $this->assertCount(0, $this->midtrans->charge);
    }

    public function test_M03_pilihan_tamu_tersimpan_dan_label_mengikuti_status_midtrans(): void
    {
        $r = $this->reservasi();
        $debit = $this->midtrans->buatTagihan($r, 'debit_card');
        $bayar = Payment::where('midtrans_order_id', $debit['order_id'])->sole();
        $this->assertSame(['debit_card', 'Kartu debit', 'Dipilih tamu: Kartu debit'], [$bayar->method, $bayar->labelMetode(), $bayar->note]);

        // Kartu: challenge tetap menunggu; capture + accept berhasil. Pilihan tamu tetap tersimpan untuk label.
        $st = ['order_id' => $debit['order_id'], 'gross_amount' => (string) $r->jumlahBayar(), 'payment_type' => 'credit_card', 'card_type' => 'debit'];
        $this->midtrans->terapkan($st + ['transaction_status' => 'capture', 'fraud_status' => 'challenge']);
        $this->assertSame(['pending', 'pending_payment'], [$bayar->fresh()->status, $r->fresh()->status]);
        $this->midtrans->terapkan($st + ['transaction_status' => 'capture', 'fraud_status' => 'accept', 'transaction_time' => '2026-10-06 10:05:00']);
        $bayar->refresh();
        $this->assertSame(['success', 'debit_card', 'Kartu debit'], [$bayar->status, $bayar->method, $bayar->labelMetode()]);
        $this->assertSame('confirmed', $r->fresh()->status);
        $this->assertStringContainsString('Uang muka (Kartu debit, ', app(NotifikasiReservasi::class)->teksUangMukaDiterima($r->fresh()));
        $this->assertStringContainsString('): -Rp'.number_format($r->jumlahBayar(), 0, ',', '.'), app(NotifikasiReservasi::class)->teksUangMukaDiterima($r->fresh()));

        // Pembayaran lama dengan "Semua metode Midtrans" (sudah dihapus): label akhir dari payment_type Midtrans;
        // metode yang sudah tidak ditawarkan tetap berlabel nama lamanya
        $this->assertSame('OVO', (new Payment(['method' => 'qris', 'gateway_response' => json_encode(['pilihan' => 'ovo'])]))->labelMetode());
        $this->assertSame('SeaBank Virtual Account', (new Payment(['method' => 'virtual_account', 'gateway_response' => json_encode(['payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'seabank']]])]))->labelMetode());
        foreach ([
            [['payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bsi', 'va_number' => '1']]], 'BSI Virtual Account'],
            [['payment_type' => 'credit_card', 'card_type' => 'debit'], 'Kartu debit'],
            [['payment_type' => 'bri_epay'], 'BRImo'],
            [['payment_type' => 'echannel'], 'Mandiri Bill Payment'],
            [['payment_type' => 'cstore', 'store' => 'alfamart'], 'Alfamart'],
        ] as [$g, $label]) {
            $this->assertSame($label, (new Payment(['method' => 'bank_transfer', 'gateway_response' => json_encode($g + ['pilihan' => 'semua'])]))->labelMetode());
        }
    }

    public function test_M04_metode_nonaktif_ditolak_di_server_dan_tidak_tampil(): void
    {
        $r = $this->reservasi();
        // Bawaan: DANA, Kredivo, BSI nonaktif
        foreach (['dana', 'kredivo', 'bsi_va', 'tidak-ada'] as $m) {
            $this->bayar($r, $m)->assertUnprocessable()->assertJsonValidationErrors(['metode' => PembayaranMidtrans::PESAN_NONAKTIF]);
        }
        $this->assertSame(0, Payment::count());
        $this->get($r->urlStatus())->assertOk()->assertSee('Kartu debit')->assertDontSee('"kunci":"dana"', false)
            ->assertDontSee('Internet banking')->assertDontSee('Paylater');

        // QRIS dimatikan, DANA diaktifkan
        Setting::set(PembayaranMidtrans::KUNCI_AKTIF, 'dana,bca_va');
        $this->bayar($r, 'qris')->assertUnprocessable();
        $this->bayar($r, 'dana')->assertOk()->assertJsonPath('tagihan.snap_token', 'token-snap-1');
        $this->assertSame(['dana'], $this->midtrans->snap[0]['enabled_payments']);
        $this->assertSame(['E-wallet & QRIS', 'Virtual account'], array_column(PembayaranMidtrans::kelompokTampil(), 'judul'));
        $this->assertSame(['DANA', 'Transfer dari BCA'], array_column(PembayaranMidtrans::kelompokTampil(), 'ket'));

        // Halaman pesan kamar juga menolak
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'std'])
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'qris')->call('pesan')
            ->assertHasErrors(['metode'])->assertSee(PembayaranMidtrans::PESAN_NONAKTIF);
    }

    public function test_M05_ganti_metode_mengakhiri_transaksi_lama(): void
    {
        $r = $this->reservasi();
        $gopay = $this->midtrans->buatTagihan($r, 'gopay');
        $kartu = $this->midtrans->buatTagihan($r->fresh(), 'credit_card');
        $va = $this->midtrans->buatTagihan($r->fresh(), 'bca_va');

        $this->assertSame([$gopay['order_id'], $kartu['order_id']], $this->midtrans->diakhiri);
        $this->assertSame('expired', Payment::where('midtrans_order_id', $gopay['order_id'])->value('status'));
        $this->assertSame('expired', Payment::where('midtrans_order_id', $kartu['order_id'])->value('status'));
        $this->assertSame('pending', Payment::where('midtrans_order_id', $va['order_id'])->value('status'));
        $this->assertSame('bca', $this->midtrans->charge[1]['bank_transfer']['bank']);
        $this->assertSame($va, $this->midtrans->tagihanAktif($r));
    }

    public function test_M06_batas_bayar_uang_muka_tidak_melewati_jam_check_in(): void
    {
        // Sekarang Selasa, 6 Okt 2026 pukul 10.00; jam check-in 14.00
        $this->assertSame('2026-10-06 14:00', $this->reservasi('2026-10-06', '2026-10-07')->dp_due_at->format('Y-m-d H:i'));
        $this->assertSame('2026-10-07 10:00', $this->reservasi('2026-10-07', '2026-10-08')->dp_due_at->format('Y-m-d H:i'));

        // Memesan untuk hari ini setelah jam check-in: 1 jam setelah memesan
        Carbon::setTestNow('2026-10-06 15:20:00');
        $this->assertSame('2026-10-06 16:20', ReservasiService::batasBayarUangMuka(CarbonImmutable::parse('2026-10-06'))->format('Y-m-d H:i'));
        // Besok, dipesan sore: 24 jam terpotong jam check-in besok
        $this->assertSame('2026-10-07 14:00', ReservasiService::batasBayarUangMuka(CarbonImmutable::parse('2026-10-07'))->format('Y-m-d H:i'));

        Carbon::setTestNow('2026-10-06 10:00:00');
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['masuk' => '2026-10-06', 'keluar' => '2026-10-07', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'std'])
            ->assertSee('Bayar paling lambat Selasa, 6 Okt 2026 pukul 14.00 WITA; lewat dari itu reservasi dibatalkan otomatis.')
            ->assertDontSee('Pembayaran diproses aman oleh Midtrans')
            ->assertSee('Belum memilih metode pembayaran')
            ->set('metode', 'bca_va')->assertSee('BCA Virtual Account')->assertSee('Bayar uang muka');
    }

    public function test_M07_teks_batas_pembatalan_yang_sudah_lewat(): void
    {
        $lewat = 'Pemesanan ini sudah melewati batas pembatalan. Uang muka tidak dikembalikan bila dibatalkan atau tidak datang.';
        // Tiba hari ini: batas (kemarin pukul 14.00) sudah lewat
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['masuk' => '2026-10-06', 'keluar' => '2026-10-07', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'std'])
            ->assertSee('Uang muka tidak dapat dikembalikan bila dibatalkan');
        // Tiba besok sebelum pukul 14.00 hari ini: batas belum lewat
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['masuk' => '2026-10-07', 'keluar' => '2026-10-08', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'std'])
            ->assertDontSee('Uang muka tidak dapat dikembalikan bila dibatalkan')->assertSee('Batal gratis sampai Sel, 06 Okt 2026 pukul 14.00 WITA');
        Carbon::setTestNow('2026-10-06 14:01:00');
        $this->assertSame($lewat, ReservasiService::teksBatas(CarbonImmutable::parse('2026-10-07')));
        $this->assertSame('0', (string) Setting::get('cancellation_min_days', '0'));
    }

    public function test_M08_pengaturan_tanpa_bagian_pembayaran_online(): void
    {
        // Bagian Pembayaran online dihapus dari Admin › Pengaturan; metode aktif tetap dari settings payment_methods_enabled atau bawaan
        $this->actingAs($this->akun('admin'))->get(route('staf.pengaturan'))->assertOk()
            ->assertDontSee('Pembayaran online')->assertDontSee('Aktifkan hanya metode yang sudah aktif di dashboard Midtrans.')
            ->assertDontSee('name="payment_methods_enabled[]"', false);
        $aktif = PembayaranMidtrans::aktif();

        // Kiriman lama berisi daftar metode diabaikan
        $isi = Setting::all()->pluck('value', 'setting_key')->all();
        $this->actingAs($this->akun('admin'))->putJson(route('staf.pengaturan.update'), $isi + ['metode_bayar_diatur' => '1', 'payment_methods_enabled' => ['dana']])
            ->assertOk();
        $this->assertSame($aktif, PembayaranMidtrans::aktif());
    }
}
