<?php

namespace Tests\Feature;

use App\Contracts\BayarOnline;
use App\Livewire\Staf\Layanan\Kasir;
use App\Livewire\Staf\Layanan\PapanPesanan;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\ReservationRoom;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Notifications\PesanReservasi;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Layanan\JadwalResto;
use App\Services\Layanan\PesananMakananService;
use App\Services\Notifikasi\NotifikasiLayanan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Pemesanan makanan: bukti lunas online (sekali), kabar siap tamu menginap, metode kasir seperti meja check-out,
 * nomor meja, perkiraan jam siap, serta cetak struk dan tiket dapur.
 */
class PesananMakananLengkapTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private Service $nasi;

    private ReservationRoom $kamar205;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte', 'services.midtrans.server_key' => 'uji-server-key', 'services.midtrans.client_key' => 'uji-client-key']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        // Tidak pernah memanggil Midtrans sungguhan
        $this->app->instance(PembayaranMidtrans::class, new class extends PembayaranMidtrans
        {
            public function buatTagihan(BayarOnline $order, string $metode): array
            {
                $t = ['metode' => $metode, 'order_id' => 'WT-UJI', 'jumlah' => $order->jumlahBayar(), 'nomor' => '8277000012345678', 'kode_perusahaan' => null, 'qr' => null];
                Cache::put(PembayaranMidtrans::kunci($order, 'tagihan'), $t);

                return $t;
            }

            public function sinkronkan(BayarOnline $order): void {}

            public function akhiriTagihan(BayarOnline $x): void
            {
                Cache::forget(PembayaranMidtrans::kunci($x, 'tagihan'));
            }
        });
        DB::table('settings')->insert(['setting_key' => 'fnb_max_wait_minutes', 'value' => '20', 'type' => 'integer']);
        $this->nasi = Service::create(['code' => 'F-NG', 'name' => 'Nasi Goreng', 'category' => 'fnb', 'menu_group' => 'Makanan Utama',
            'department' => 'fnb', 'unit' => 'porsi', 'price' => 35000, 'is_active' => true]);
        $tamu = Customer::create(['full_name' => 'Budi Santoso', 'phone' => '081311112222']);
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-0012', 'customer_id' => $tamu->id, 'booking_channel' => 'walk_in', 'status' => 'checked_in']);
        $this->kamar205 = ReservationRoom::create(['reservation_id' => $rsv, 'room_type_id' => $this->kamar('205')->room_type_id, 'room_id' => $this->kamar('205')->id,
            'check_in_date' => '2026-10-05', 'check_out_date' => '2026-10-08', 'price_per_night' => 460000, 'status' => 'checked_in']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pesanOnline(array $tambahan = []): ServiceOrder
    {
        $this->pastikanTamuMasuk();
        $this->postJson(route('resto.pesan'), [
            'items' => [['id' => $this->nasi->id, 'qty' => 2, 'note' => 'tidak pedas']],
            'name' => 'Dian Permata', 'phone' => '081234567890', 'email' => 'dian@contoh.id', 'serving_type' => 'take_away', 'metode' => 'bca_va',
            ...$tambahan,
        ])->assertOk();

        return ServiceOrder::latest('id')->firstOrFail();
    }

    private function lunasMidtrans(ServiceOrder $o): void
    {
        (new PembayaranMidtrans)->terapkan(['order_id' => $o->awalanMidtrans().'-UJI1', 'transaction_status' => 'settlement',
            'gross_amount' => number_format($o->jumlahBayar(), 2, '.', ''), 'payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bca']]]);
    }

    /** Pesan WhatsApp terkirim yang memuat $teks. */
    private function waBerisi(string $teks): int
    {
        return collect(Http::recorded())->filter(fn ($p) => str_contains((string) ($p[0]['message'] ?? ''), $teks))->count();
    }

    /* ---------------- 1. Bukti lunas online ---------------- */

    public function test_PM01_lunas_midtrans_mengirim_bukti_tepat_sekali(): void
    {
        $o = $this->pesanOnline();
        $this->assertSame(0, $this->waBerisi('PEMBAYARAN DITERIMA'));

        // Webhook lalu pemeriksaan status memproses status yang sama
        $this->lunasMidtrans($o);
        $this->lunasMidtrans($o);
        (new PembayaranMidtrans)->terapkan(['order_id' => $o->awalanMidtrans().'-UJI1', 'transaction_status' => 'settlement',
            'gross_amount' => number_format($o->jumlahBayar(), 2, '.', ''), 'payment_type' => 'bank_transfer']);

        $this->assertSame('paid', $o->fresh()->invoice->status);
        $this->assertSame(1, $this->waBerisi('PEMBAYARAN DITERIMA'));
        Notification::assertSentOnDemandTimes(PesanReservasi::class, 1);

        $teks = app(NotifikasiLayanan::class)->teksLunas($o->fresh());
        foreach ([$o->order_code, 'Nasi Goreng ×2', 'Rp70.000', 'Ambil di tempat', 'Perkiraan siap', 'Pantau pesanan', 'Nota '.$o->invoice->invoice_number.' (PDF)', '/nota/'] as $isi) {
            $this->assertStringContainsString($isi, $teks);
        }
    }

    public function test_PM02_pesan_nanti_lunas_cukup_singkat(): void
    {
        $jadwal = now()->addDay()->setTime(8, 0);
        $o = $this->pesanOnline(['jadwal' => $jadwal->format('Y-m-d H:i')]);
        $this->assertTrue(JadwalResto::terjadwal($o));
        $this->lunasMidtrans($o);

        $teks = app(NotifikasiLayanan::class)->teksLunas($o->fresh());
        $this->assertStringContainsString('pembayaran diterima, pesanan disiapkan pukul 08.00.', $teks);
        $this->assertStringNotContainsString('Perkiraan siap', $teks);
        $this->assertSame(1, $this->waBerisi('pesanan disiapkan pukul 08.00'));
    }

    /* ---------------- 2. Kabar siap tamu menginap ---------------- */

    public function test_PM03_kabar_siap_tamu_menginap_ambil_sendiri_tetapi_bukan_antar_kamar(): void
    {
        $buat = fn (string $saji) => app(PesananMakananService::class)->buatDariKasir([['id' => $this->nasi->id, 'qty' => 1]],
            $this->kamar205->load('reservation.customer'), null, $saji, true, null, null, $this->akun('fnb'));
        $notif = app(NotifikasiLayanan::class);

        $ambil = $buat('take_away');
        $ambil->update(['status' => 'ready']);
        $notif->makanan($ambil->fresh());
        $this->assertSame(1, $this->waBerisi('Silakan ambil di restoran'));

        $antar = $buat('room_service');
        $antar->update(['status' => 'ready']);
        $notif->makanan($antar->fresh());
        $this->assertSame(0, $this->waBerisi('Segera kami antar ke kamar'));

        // Tanpa nomor HP: dilewati tanpa galat
        $this->kamar205->reservation->customer->update(['phone' => '']);
        $notif->makanan($buat('dine_in')->fresh()->setAttribute('status', 'ready'));
        $this->assertSame(1, collect(Http::recorded())->count());
    }

    /* ---------------- 3. Metode kasir ---------------- */

    public function test_PM04_kasir_tunai_menyimpan_kembalian_dan_kartu_hanya_empat_digit(): void
    {
        $this->assertSame(['cash' => 'Tunai', 'qris' => 'QRIS', 'debit_card' => 'Kartu debit', 'credit_card' => 'Kartu kredit', 'bank_transfer' => 'Transfer bank'],
            PesananMakananService::METODE_KASIR);
        $kasir = fn () => Livewire::actingAs($this->akun('fnb'))->test(Kasir::class)
            ->set('jenis', 'luar')->set('nama', 'Yudi Kurniawan')->set('hp', '082199887766')->call('tambah', $this->nasi->id);

        // Tunai: uang diterima wajib dan tidak boleh kurang dari total; kembalian di catatan
        $kasir()->set('metode', 'cash')->call('simpan')->assertHasErrors('diterima');
        $kasir()->set('metode', 'cash')->set('diterima', '30.000')->call('simpan')->assertHasErrors('diterima');
        $kasir()->set('metode', 'cash')->set('diterima', '50.000')->call('simpan')->assertHasNoErrors()->assertSee('Cetak struk');
        $tunai = Payment::where('method', 'cash')->sole();
        $this->assertSame(35000.0, (float) $tunai->amount);
        $this->assertStringStartsWith('Tunai · Diterima Rp50.000 · Kembali Rp15.000 · Pesanan ORD/', $tunai->note);

        // Kartu kredit: 4 digit bukan angka ditolak, nomor lengkap ditolak, hanya 4 digit tersimpan
        $kartu = fn () => $kasir()->set('metode', 'credit_card')->set('mesinEdc', 'BCA')->set('approval', '567890');
        $kartu()->set('digitKartu', '12ab')->call('simpan')->assertHasErrors(['digitKartu' => 'digits']);
        $kartu()->set('digitKartu', '4111111111111234')->call('simpan')->assertHasErrors(['digitKartu' => 'digits']);
        $kartu()->set('digitKartu', '1234')->call('simpan')->assertHasNoErrors();
        $kredit = Payment::where('method', 'credit_card')->sole();
        $this->assertStringStartsWith('EDC BCA · Kredit · **** 1234 · Appr 567890 · Pesanan ORD/', $kredit->note);
        $this->assertSame(0, Payment::where('note', 'like', '%4111%')->count());
        $this->assertSame(2, ServiceOrder::count());
    }

    /* ---------------- 4. Nomor meja ---------------- */

    public function test_PM05_nomor_meja_dari_awal_catatan(): void
    {
        $this->assertSame('5', (new ServiceOrder(['note' => 'Meja 5 · tanpa sambal']))->nomorMeja());
        $this->assertSame('tanpa sambal', (new ServiceOrder(['note' => 'Meja 5 · tanpa sambal']))->catatanTanpaMeja());
        $this->assertSame('A12', (new ServiceOrder(['note' => 'Meja A12']))->nomorMeja());
        $this->assertNull((new ServiceOrder(['note' => 'tanpa sambal']))->nomorMeja());
        $this->assertNull((new ServiceOrder(['note' => null]))->nomorMeja());
        $this->assertSame('Meja 5 · tanpa sambal', ServiceOrder::catatanDenganMeja(' 5 ', 'tanpa sambal', 'dine_in'));
        $this->assertSame('tanpa sambal', ServiceOrder::catatanDenganMeja('5', 'tanpa sambal', 'take_away'));

        // Resto tamu: makan di tempat dengan nomor meja; kabar siap menyebut mejanya; papan menonjolkan nomor meja
        $o = $this->pesanOnline(['serving_type' => 'dine_in', 'meja' => '7', 'note' => 'kursi bayi']);
        $this->assertSame(['Meja 7 · kursi bayi', '7'], [$o->note, $o->nomorMeja()]);
        $this->pastikanTamuMasuk();
        $this->postJson(route('resto.pesan'), ['items' => [['id' => $this->nasi->id, 'qty' => 1]], 'name' => 'Dian Permata', 'phone' => '081234567890',
            'serving_type' => 'dine_in', 'meja' => '12345678901', 'metode' => 'bca_va'])->assertStatus(422)->assertJsonValidationErrors('meja');
        $this->lunasMidtrans($o);
        $o->update(['status' => 'ready']);
        $this->assertStringContainsString('Segera kami sajikan di meja 7.', app(NotifikasiLayanan::class)->teksMakanan($o->fresh()));
        Livewire::actingAs($this->akun('fnb'))->test(PapanPesanan::class)->assertSee('data-nomor-meja', false)->assertSee('Meja 7')
            ->call('open', $o->id)->assertSee('Cetak struk')->assertSee('Cetak tiket dapur')->assertSee('kursi bayi');

        // Kasir: isian nomor meja saat makan di tempat
        Livewire::actingAs($this->akun('fnb'))->test(Kasir::class)->set('kamar', (string) $this->kamar205->id)->call('tambah', $this->nasi->id)
            ->set('penyajian', 'dine_in')->assertSee('data-isian-meja', false)->set('meja', '3')->call('simpan')->assertHasNoErrors();
        $this->assertSame('3', ServiceOrder::latest('id')->first()->nomorMeja());
    }

    /* ---------------- 5. Perkiraan jam siap ---------------- */

    public function test_PM06_perkiraan_jam_siap_di_halaman_status(): void
    {
        Carbon::setTestNow('2026-10-06 12:00:00');
        $o = $this->pesanOnline();
        $this->assertSame('Diproses setelah pembayaran berhasil', PesananMakananService::teksWaktuTamu($o));

        Carbon::setTestNow('2026-10-06 12:05:00');
        $this->lunasMidtrans($o);
        $o = $o->fresh();
        $this->assertSame('Perkiraan siap sekitar 12.35 WITA', PesananMakananService::teksWaktuTamu($o));
        $this->get($o->urlStatus())->assertOk()->assertSee('Perkiraan siap sekitar 12.35 WITA');

        Carbon::setTestNow('2026-10-06 12:40:00');
        $this->assertSame('Menunggu dapur mulai menyiapkan', PesananMakananService::teksWaktuTamu($o->fresh()));
        $o->update(['status' => 'in_progress']);
        $this->assertSame('Sedang disiapkan, mohon tunggu sebentar', PesananMakananService::teksWaktuTamu($o->fresh()));
        $o->update(['status' => 'ready']);
        $this->assertNull(PesananMakananService::teksWaktuTamu($o->fresh()));

        $nanti = $this->pesanOnline(['jadwal' => '2026-10-06 18:00']);
        $this->lunasMidtrans($nanti);
        $this->assertSame('Disiapkan pukul 18.00 WITA', PesananMakananService::teksWaktuTamu($nanti->fresh()));
    }

    /* ---------------- 6. Cetak struk dan tiket dapur ---------------- */

    public function test_PM07_cetak_struk_dan_tiket_dapur_hanya_view_fnb(): void
    {
        Livewire::actingAs($this->akun('fnb'))->test(Kasir::class)->set('jenis', 'luar')->set('nama', 'Yudi Kurniawan')->set('hp', '082199887766')
            ->call('tambah', $this->nasi->id)->set('keranjang.'.$this->nasi->id.'.catatan', 'tanpa sambal')
            ->set('penyajian', 'dine_in')->set('meja', '5')->set('metode', 'cash')->set('diterima', '50.000')->call('simpan')->assertHasNoErrors();
        $o = ServiceOrder::latest('id')->first();
        $struk = route('staf.fnb.cetak', ['pesanan' => $o->id, 'jenis' => 'struk']);
        $dapur = route('staf.fnb.cetak', ['pesanan' => $o->id, 'jenis' => 'dapur']);

        $this->actingAs($this->akun('fnb'))->get($struk)->assertOk()
            ->assertSee('size: 58mm 297mm', false)->assertSee('document.fonts', false)->assertSee('monospace', false)->assertSee('window.print()', false)
            ->assertSeeInOrder([mb_strtoupper(config('wisma.nama')), $o->order_code, 'Nasi Goreng', '1 × Rp35.000', 'TOTAL', 'Rp35.000', 'Tunai', 'Kembali', 'Rp15.000', 'Terima kasih'])
            ->assertSeeInOrder(['Makan di tempat', 'Meja 5']);
        $this->actingAs($this->akun('manager'))->get($dapur)->assertOk()
            ->assertSee('TIKET DAPUR')->assertSee('MEJA 5')->assertSeeInOrder(['1 ×', 'Nasi Goreng'])->assertSee('data-catatan-menu', false)->assertSee('tanpa sambal')
            ->assertDontSee('Rp35.000');

        // Tanpa gate view-fnb (FO, Housekeeping) ditolak; jenis lain tidak dikenal
        foreach (['fo', 'hk'] as $akun) {
            $this->actingAs($this->akun($akun))->get($struk)->assertForbidden();
        }
        $this->actingAs($this->akun('fnb'))->get(str_replace('/struk', '/lain', $struk))->assertNotFound();
    }
}
