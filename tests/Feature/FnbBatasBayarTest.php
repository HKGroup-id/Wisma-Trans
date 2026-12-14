<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\Setting;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Layanan\JadwalResto;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Realtime\Denyut;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Batas bayar pesanan makanan "bayar sekarang": 15 menit untuk pesan sekarang, pesan nanti paling lama 60 menit dan paling
 * lambat 30 menit sebelum jam siap. Kedaluwarsa transaksi Midtrans sama dengan batas itu. Midtrans tidak dipanggil sungguhan.
 */
class FnbBatasBayarTest extends TestCase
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
        // Senin pukul 10.00 WITA: Resto buka, pesan sekarang dan pesan nanti tersedia
        $this->travelTo(CarbonImmutable::parse('2026-11-09 10:00:00'));
        config(['services.midtrans.server_key' => 'uji-server', 'services.midtrans.client_key' => 'uji-client', 'services.fonnte.token' => null]);
        $this->midtrans = new class extends PembayaranMidtrans
        {
            public array $dikirim = [];

            public array $refund = [];

            protected function chargeDiMidtrans(array $parameter): array
            {
                $this->dikirim[] = $parameter;

                return ['order_id' => $parameter['transaction_details']['order_id'], 'transaction_status' => 'pending', 'va_numbers' => [['va_number' => '8277000012345678']]];
            }

            protected function statusDiMidtrans(string $idMidtrans): array
            {
                throw new RuntimeException('404 Transaction does not exist');
            }

            protected function akhiriDiMidtrans(string $idMidtrans): void {}

            protected function refundDiMidtrans(string $idMidtrans, array $parameter): array
            {
                $this->refund[] = [$idMidtrans, $parameter];

                return ['status_code' => '200', 'status_message' => 'Success'];
            }
        };
        $this->app->instance(PembayaranMidtrans::class, $this->midtrans);
    }

    private function pesan(string $metode = 'bca_va', ?string $jadwal = null, string $hp = '081234567890')
    {
        Service::firstOrCreate(['code' => 'F-NGK'], ['name' => 'Nasi Goreng Kampung', 'category' => 'fnb', 'menu_group' => 'Makanan Utama',
            'department' => 'fnb', 'unit' => 'porsi', 'price' => 35000, 'is_active' => true]);

        $this->pastikanTamuMasuk();

        return $this->postJson(route('resto.pesan'), array_filter([
            'items' => [['id' => Service::where('code', 'F-NGK')->value('id'), 'qty' => 1]],
            'name' => 'Dian Permata', 'phone' => $hp, 'serving_type' => 'dine_in', 'metode' => $metode, 'jadwal' => $jadwal,
        ]));
    }

    private function tautan(ServiceOrder $o): array
    {
        return ['kode' => $o->kodeUrl(), 't' => $o->access_token];
    }

    public function test_BB01_pesan_sekarang_batas_15_menit_dan_dibatalkan_otomatis(): void
    {
        $this->pesan()->assertOk();
        $o = ServiceOrder::sole();
        $this->assertSame('2026-11-09 10:15:00', $o->batasBayar()->format('Y-m-d H:i:s'));

        // Midtrans menerima kedaluwarsa yang sama: 15 menit sejak transaksi dibuat (termasuk virtual account)
        $this->assertSame(['order_time' => '2026-11-09 10:00:00 +0800', 'expiry_duration' => 15, 'unit' => 'minute'], $this->midtrans->dikirim[0]['custom_expiry']);

        // Halaman tamu: bar batas bayar "Bayar sebelum 10.15 WITA" dengan keterangan batal otomatis
        $this->get($o->urlStatus())->assertOk()->assertSee('data-bar-batas', false)
            ->assertSee('Bayar sebelum 10.15 WITA')
            ->assertSee('Pesanan baru disiapkan setelah dibayar. Lewat batas, pesanan batal otomatis.');

        // Ganti metode 10 menit kemudian: transaksi baru tetap berakhir pukul 10.15 (tidak diperpanjang)
        $this->travelTo(CarbonImmutable::parse('2026-11-09 10:10:00'));
        $this->pastikanTamuMasuk();
        $this->postJson(route('pesanan.bayar', $this->tautan($o)), ['metode' => 'bri_va'])->assertOk();
        $this->assertSame(5, end($this->midtrans->dikirim)['custom_expiry']['expiry_duration']);
        $this->assertSame('2026-11-09 10:15:00', $o->fresh()->batasBayar()->format('Y-m-d H:i:s'));

        // Lewat batas (dalam tenggang): tidak bisa membuat transaksi baru, belum dibatalkan
        $this->travelTo(CarbonImmutable::parse('2026-11-09 10:16:00'));
        $this->pastikanTamuMasuk();
        $this->postJson(route('pesanan.bayar', $this->tautan($o)), ['metode' => 'bca_va'])->assertStatus(409);
        $this->assertSame('pending', $o->fresh()->status);

        // Penjadwal membatalkan pesanan yang lewat batas walau halamannya tidak dibuka
        $this->travelTo(CarbonImmutable::parse('2026-11-09 10:18:00'));
        $this->artisan('pesanan:batalkan-kedaluwarsa')->expectsOutput('1 pesanan makanan dibatalkan.')->assertSuccessful();
        $this->assertSame(['cancelled', 'cancelled'], [$o->fresh()->status, $o->fresh()->invoice->status]);
    }

    public function test_BB02_pesan_nanti_batas_60_menit_atau_30_menit_sebelum_jam_siap(): void
    {
        // Pesan nanti untuk 3 jam lagi: 60 menit sejak dibuat
        $this->pesan('bca_va', '2026-11-09 13:00')->assertOk();
        $o = ServiceOrder::sole();
        $this->assertSame('2026-11-09 11:00:00', $o->batasBayar()->format('Y-m-d H:i:s'));
        $this->assertSame(60, $this->midtrans->dikirim[0]['custom_expiry']['expiry_duration']);

        // Pesan nanti untuk 50 menit lagi: jam siap - 30 menit; 40 menit lagi: tetap minimal 15 menit
        $kini = CarbonImmutable::parse('2026-11-09 10:00:00');
        $this->assertSame('10:20', JadwalResto::batasBayar($kini, $kini->addMinutes(50))->format('H:i'));
        $this->assertSame('10:15', JadwalResto::batasBayar($kini, $kini->addMinutes(40))->format('H:i'));
        $this->assertSame(20, JadwalResto::menitBayar($kini, $kini->addMinutes(50)));
        // Pesan sekarang selalu 15 menit
        $this->assertSame('10:15', JadwalResto::batasBayar($kini, $kini)->format('H:i'));

        // Jam siap kurang dari 60 menit lagi ditolak dengan pesan jarak minimal yang sudah ada
        $this->pesan('bca_va', '2026-11-09 10:30', '081234567891')->assertStatus(422)->assertJsonPath('errors.jadwal.0', 'Pilih waktu paling cepat 60 menit dari sekarang.');

        // Nilai dari Pengaturan › Restoran dipakai bila barisnya ada
        Setting::set(JadwalResto::KUNCI_BAYAR_SEKARANG, '20', null, 'integer');
        $this->assertSame('10:20', JadwalResto::batasBayar($kini, $kini)->format('H:i'));

        // Panel pembayaran Resto: teks lama waktu bayar sebelum tombol Bayar
        $this->get(route('menu'))->assertSee('data-batas-bayar-resto', false)->assertSee('Selesaikan pembayaran dalam');
    }

    public function test_BB03_bayar_di_gerai_tidak_tersedia_untuk_makanan(): void
    {
        $this->pesan('indomaret')->assertStatus(422)->assertJsonValidationErrors('metode');
        $this->pesan('alfamart')->assertStatus(422)->assertJsonValidationErrors('metode');
        $this->assertSame(0, ServiceOrder::count());

        $kelompok = collect(PembayaranMidtrans::kelompokTampil(kecuali: PembayaranMidtrans::kecualiMakanan()))->pluck('kunci');
        $this->assertNotContains('gerai', $kelompok);
        $this->assertContains('gerai', collect(PembayaranMidtrans::kelompokTampil())->pluck('kunci'));
        $this->get(route('menu'))->assertOk()->assertDontSee('Indomaret')->assertDontSee('Alfamart');

        // Ganti metode di halaman pesanan juga menolak gerai; metode lain tetap
        $this->pesan()->assertOk();
        $o = ServiceOrder::sole();
        $this->pastikanTamuMasuk();
        $this->postJson(route('pesanan.bayar', $this->tautan($o)), ['metode' => 'indomaret'])->assertStatus(422);
        $this->get($o->urlStatus())->assertOk()->assertDontSee('Indomaret');
        $this->pastikanTamuMasuk();
        $this->postJson(route('pesanan.bayar', $this->tautan($o)), ['metode' => 'qris'])->assertOk();
    }

    /** Pesanan dibuat pukul 10.00, dibatalkan penjadwal pukul 10.18, lalu notifikasi settlement datang. */
    private function batalLaluLunas(string $metode, string $jenis): ServiceOrder
    {
        $this->pesan($metode)->assertOk();
        $o = ServiceOrder::sole();
        $this->travelTo(CarbonImmutable::parse('2026-11-09 10:18:00'));
        $this->artisan('pesanan:batalkan-kedaluwarsa')->assertSuccessful();
        $idMidtrans = Payment::where('invoice_id', $o->invoice_id)->where('channel', 'online')->value('midtrans_order_id');

        app(PembayaranMidtrans::class)->terapkan(['order_id' => $idMidtrans, 'transaction_status' => 'settlement',
            'gross_amount' => '35000.00', 'payment_type' => $jenis, 'transaction_id' => 'TRX-UJI']);

        return $o->fresh(['invoice']);
    }

    public function test_BB04_settlement_setelah_dibatalkan_dikembalikan_otomatis(): void
    {
        $o = $this->batalLaluLunas('qris', 'qris');

        // Pesanan tidak aktif lagi dan tidak masuk dapur
        $this->assertSame(['cancelled', 'cancelled'], [$o->status, $o->invoice->status]);
        $bayar = Payment::where('invoice_id', $o->invoice_id)->where('transaction_type', 'payment')->sole();
        $this->assertSame(['success', Payment::CATATAN_BAYAR_TERLAMBAT], [$bayar->status, $bayar->note]);
        $this->assertTrue($o->batalKedaluwarsa());

        // Pengembalian otomatis lewat Midtrans: refund success, paid_amount kembali 0
        $this->assertCount(1, $this->midtrans->refund);
        $this->assertSame(35000, $this->midtrans->refund[0][1]['amount']);
        $refund = Payment::where('invoice_id', $o->invoice_id)->where('transaction_type', 'refund')->sole();
        $this->assertSame(['success', 35000.0], [$refund->status, (float) $refund->amount]);
        $this->assertSame(0.0, (float) $o->invoice->fresh()->paid_amount);

        // Kasir/F&B: toast denyut; tamu: halaman pesanan dan WA
        $toast = Denyut::baru('bayar-terlambat');
        $this->assertSame([$bayar->id], array_column($toast, 'id'));
        $this->assertStringContainsString($o->order_code.' sudah dibatalkan, dana dikembalikan', $toast[0]['teks']);
        $this->assertArrayHasKey('bayar-terlambat', $this->actingAs($this->akun('fnb'))->getJson(route('staf.denyut'))->json('baru'));
        $this->get($o->urlStatus())->assertOk()->assertSee(NotifikasiLayanan::TEKS_BAYAR_TERLAMBAT);
        $this->assertStringContainsString('pembayaran diterima setelah batas waktu, pesanan sudah dibatalkan; dana akan dikembalikan.',
            app(NotifikasiLayanan::class)->teksBayarTerlambat($o, 35000));

        // Notifikasi yang sama datang lagi: tidak dikembalikan dua kali
        app(PembayaranMidtrans::class)->terapkan(['order_id' => $bayar->midtrans_order_id, 'transaction_status' => 'settlement',
            'gross_amount' => '35000.00', 'payment_type' => 'qris']);
        $this->assertCount(1, $this->midtrans->refund);
        $this->assertSame('cancelled', $o->fresh()->status);
    }

    public function test_BB05_settlement_va_setelah_dibatalkan_masuk_antrean_pengembalian(): void
    {
        $o = $this->batalLaluLunas('bca_va', 'bank_transfer');

        $this->assertSame('cancelled', $o->status);
        $this->assertSame([], $this->midtrans->refund);
        $refund = Payment::where('invoice_id', $o->invoice_id)->where('transaction_type', 'refund')->sole();
        $this->assertSame(['pending', 35000.0], [$refund->status, (float) $refund->amount]);
        $this->assertSame(1, PembayaranMidtrans::jumlahPerluRefund());
        $this->assertSame(35000.0, (float) $o->invoice->paid_amount);
    }
}
