<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\Reservation;
use App\Notifications\PesanReservasi;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PembayaranService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\CheckOutService;
use App\Services\Reservasi\ReservasiService;
use App\Support\RingkasanPembayaran;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Keputusan bimbingan: semua reservasi instansi (termasuk skema kredit) membayar uang muka setelah disetujui Manager.
 * Disetujui = pending_payment dengan dp_amount_required (biaya N malam pertama; di sini disetel 1 malam dari 2) dan dp_due_at (72 jam, aturan batas tamu
 * online). Token akses dan kode bukti baru dikirim setelah uang muka dibayar. Tidak dibayar sampai batas: batal otomatis,
 * kamar dilepas. Waktu acuan: Selasa, 6 Okt 2026 pukul 10.00 WITA.
 */
class UangMukaInstansiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        // Uang muka 1 malam pertama (bawaan 7 malam = lunas di muka untuk 2 malam) supaya ada sisa setelah uang muka
        DB::table('settings')->insert(['setting_key' => 'dp_instansi_nights', 'value' => '1', 'type' => 'integer']);
        Cache::forget('settings.all');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pengajuan(?Institution $i = null): Reservation
    {
        $pic = Customer::create(['full_name' => 'Fajar Nugroho', 'phone' => '081455500006', 'email' => 'fajar@pln.test']);

        return app(ReservasiService::class)->ajukanInstansi($pic, $i, CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-14'), 2, 'Pemeliharaan jaringan', null);
    }

    /** Disetujui lewat panel Manager (instansi terdaftar, dua kamar, skema dari isian). */
    private function setujuiPanel(Reservation $r, Institution $i, string $skema = 'upfront'): Reservation
    {
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('open', $r->id, 'setuju')->set('pilihan', 'terdaftar')->set('instansi', (string) $i->id)
            ->set('skema', $skema)->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('106')->id, (string) $this->kamar('107')->id])
            ->call('setujui')->assertHasNoErrors();

        return $r->fresh(['rooms', 'stayInvoice', 'customer']);
    }

    private function terkirimWa(callable $cek): void
    {
        Http::assertSent(fn (Request $q) => str_contains($q->url(), 'fonnte') && $cek((string) $q['message'], (string) $q['target']));
    }

    public function test_UM01_setujui_menunggu_uang_muka_nominal_dan_batas_benar_tanpa_token(): void
    {
        $i = Institution::create(['name' => 'PT PLN UP3 Palopo', 'address' => 'Jl. Andi Djemma', 'default_billing_scheme' => 'upfront']);
        $r = $this->setujuiPanel($this->pengajuan($i), $i);

        $nota = $r->stayInvoice;
        $this->assertSame('pending_payment', $r->status);
        $this->assertNotNull($nota);
        $this->assertGreaterThan(0, (float) $nota->total_amount);
        $this->assertEquals((float) $nota->total_amount / 2, (float) $r->dp_amount_required);
        $this->assertEquals(ReservasiService::batasBayarUangMukaInstansi(CarbonImmutable::parse('2026-10-12')), $r->dp_due_at);
        $this->assertSame('2026-10-09 10:00', $r->dp_due_at->format('Y-m-d H:i'));
        // Kamar ditahan selama menunggu uang muka
        $this->assertFalse(app(KetersediaanKamar::class)->bebas($this->kamar('106')->id, CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-14')));

        // Pesan ke PIC: disetujui, rincian, uang muka dan batasnya, tautan bayar; tanpa token akses dan kode bukti
        $rp = 'Rp'.number_format((float) $r->dp_amount_required, 0, ',', '.');
        $this->terkirimWa(fn (string $t, string $hp) => $hp === '081455500006'
            && str_starts_with($t, "*PENGAJUAN DISETUJUI · {$r->reservation_code}*")
            && str_contains($t, "*Bayar uang muka {$rp} paling lambat Jumat, 9 Okt 2026 pukul 10.00 WITA.*")
            && str_contains($t, 'Kamar 106') && str_contains($t, $r->urlStatus())
            && str_contains($t, NotifikasiReservasi::TEKS_BUKTI_NANTI)
            && ! str_contains($t, $r->token()) && ! str_contains($t, $r->kodeBukti()) && ! str_contains($t, 'KODE BUKTI'));

        // Halaman reservasi PIC: tahap Uang muka aktif dan kotak bayar dengan batas waktu
        $this->get($r->urlStatus())->assertOk()
            ->assertSee('data-tahap-aktif="Uang muka"', false)
            ->assertSee('Bayar uang muka')->assertSee('Kode bukti check-in dikirim setelah uang muka diterima. Sisanya dibayar saat check-out.')
            ->assertDontSee('data-bukti-instansi', false);

        // Panel tab Sudah terkonfirmasi: lencana Menunggu uang muka dan sisa waktu bayar
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->set('tab', 'diputuskan')
            ->assertSee('Menunggu uang muka')->assertSee('data-menunggu-uang-muka', false)->assertSee('sisa 3 hari');

        // Check-in ditolak selama uang muka belum dibayar
        Carbon::setTestNow('2026-10-12 14:30');
        $this->assertThrows(fn () => app(ReservasiService::class)->checkIn($r->fresh(), [], false, null, $this->akun('fo'), $r->kodeBuktiMentah()),
            ValidationException::class, ReservasiService::UANG_MUKA_BELUM);
    }

    public function test_UM02_uang_muka_midtrans_mengonfirmasi_dan_mengirim_token_serta_kode_bukti(): void
    {
        $i = Institution::create(['name' => 'PT PLN UP3 Palopo', 'address' => 'Jl. Andi Djemma', 'default_billing_scheme' => 'upfront']);
        $r = $this->setujuiPanel($this->pengajuan($i), $i);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);

        (new PembayaranMidtrans)->terapkan(['order_id' => $r->awalanMidtrans().'-AAAA', 'transaction_status' => 'settlement',
            'gross_amount' => (string) $r->dp_amount_required, 'payment_type' => 'qris']);

        $r = $r->fresh(['stayInvoice']);
        $this->assertSame('confirmed', $r->status);
        $bayar = Payment::where('invoice_id', $r->stayInvoice->id)->sole();
        $this->assertSame(['down_payment', 'success'], [$bayar->payment_purpose, $bayar->status]);
        $this->assertEquals((float) $r->dp_amount_required, $r->dpDibayar());
        $this->assertTrue($r->logs()->where('status', 'confirmed')->where('note', 'like', 'Uang muka diterima lewat Midtrans%')->exists());

        $this->terkirimWa(fn (string $t) => str_contains($t, 'sudah kami terima') && str_contains($t, "*KODE BUKTI: {$r->kodeBukti()}*")
            && str_contains($t, $r->token()) && str_contains($t, 'Sisa di resepsionis'));

        // Ringkasan pembayaran Check-in menampilkan uang muka instansi
        $ringkas = RingkasanPembayaran::dariReservasi($r->load('stayInvoice.payments', 'request'));
        $this->assertSame(RingkasanPembayaran::UANG_MUKA, $ringkas['status']);
        $this->assertEquals((float) $r->dp_amount_required, $ringkas['uangMuka']);
        $this->assertStringContainsString('dilunasi instansi saat check-out', $ringkas['kapanLunas']);
    }

    public function test_UM03_lewat_batas_dibatalkan_kamar_dilepas_dan_pic_serta_manager_diberi_tahu(): void
    {
        $i = Institution::create(['name' => 'PT PLN UP3 Palopo', 'address' => 'Jl. Andi Djemma', 'default_billing_scheme' => 'upfront']);
        $r = $this->setujuiPanel($this->pengajuan($i), $i);
        Carbon::setTestNow('2026-10-09 10:01');
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        Notification::fake();

        $this->artisan('reservasi:batalkan-kedaluwarsa')->assertSuccessful();

        $r = $r->fresh(['rooms', 'invoices']);
        $this->assertSame('cancelled', $r->status);
        $this->assertSame(['cancelled'], $r->rooms->pluck('status')->unique()->values()->all());
        $this->assertSame(['cancelled'], $r->invoices->pluck('status')->unique()->values()->all());
        $this->assertTrue(app(KetersediaanKamar::class)->bebas($this->kamar('106')->id, CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-14')));

        $kalimat = 'uang muka tidak dibayar sampai Jumat, 9 Okt 2026 pukul 10.00 WITA, reservasi dibatalkan dan kamar dilepas.';
        $this->terkirimWa(fn (string $t, string $hp) => $hp === '081455500006' && str_contains($t, 'Halo Fajar, '.$kalimat) && str_contains($t, route('instansi')));
        Notification::assertSentTo($this->akun('manager'), PesanReservasi::class,
            fn (PesanReservasi $n) => str_contains($n->subjek, "Reservasi instansi {$r->reservation_code} batal") && str_contains(implode(' ', $n->baris), 'Uang muka tidak dibayar sampai'));
    }

    public function test_UM04_reservasi_instansi_langsung_dibayar_sekarang_atau_nanti(): void
    {
        $isi = fn (string $hp) => Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('bukaLangsung')->set('masukLangsung', '2026-10-06')->set('keluarLangsung', '2026-10-07')
            ->set('jumlahKamarLangsung', '1')->set('namaPj', 'Bagus Wicaksono')->set('hpPj', $hp)
            ->set('pilihan', 'baru')->set('namaBaru', 'Dinas PU '.$hp)->set('alamatBaru', 'Jl. Sudirman, Palopo')->set('skema', 'upfront');

        // Dibayar sekarang (tunai): isian bayar wajib, lalu langsung terkonfirmasi
        $isi('081455500077')->set('kamar', [(string) $this->kamar('106')->id])->assertSee('data-uang-muka-instansi', false)
            ->set('uangMukaLangsung', 'sekarang')->set('metode', 'cash')->call('simpanLangsung')->assertHasErrors('diterima')
            ->set('diterima', '5000000')->call('simpanLangsung')->assertHasNoErrors();
        $r = Reservation::whereHas('customer', fn ($q) => $q->where('phone', '081455500077'))->sole();
        $this->assertSame('confirmed', $r->status);
        $this->assertSame(['down_payment', 'cash'], [Payment::where('invoice_id', $r->stayInvoice->id)->sole()->payment_purpose, Payment::where('invoice_id', $r->stayInvoice->id)->sole()->method]);
        $this->assertEquals((float) $r->dp_amount_required, $r->dpDibayar());

        // Bayar nanti: menunggu uang muka dengan batas seperti online, tautan bayar ke penanggung jawab
        $isi('081455500088')->set('kamar', [(string) $this->kamar('107')->id])->set('uangMukaLangsung', 'nanti')
            ->call('simpanLangsung')->assertHasNoErrors();
        $n = Reservation::whereHas('customer', fn ($q) => $q->where('phone', '081455500088'))->sole();
        $this->assertSame('pending_payment', $n->status);
        $this->assertNotNull($n->dp_due_at);
        $this->assertSame(0.0, $n->dpDibayar());
        $this->terkirimWa(fn (string $t, string $hp) => $hp === '081455500088' && str_contains($t, '*PENGAJUAN DISETUJUI · '.$n->reservation_code.'*') && str_contains($t, $n->urlStatus()));
    }

    public function test_UM05_skema_kredit_tetap_wajib_uang_muka_dan_sisanya_ditagihkan_ke_instansi(): void
    {
        $i = $this->instansiTerverifikasi('PT PLN UP3 Palopo');
        $r = $this->pengajuan($i);
        $this->lampirkanSurat($r);
        $r = $this->setujuiPanel($r, $i, 'due_after_checkout');
        $this->assertSame('pending_payment', $r->status);
        $this->assertGreaterThan(0, (float) $r->dp_amount_required);

        // Uang muka ditransfer ke rekening wisma, dicatat Manager lewat Catat pembayaran; sebagian dulu, lalu sisanya
        $kurang = round((float) $r->dp_amount_required / 2);
        app(PembayaranService::class)->catatManual($r->stayInvoice, $kurang, 'bank_transfer', 'settlement', $this->akun('manager'), 'Transfer BRI');
        $this->assertSame('pending_payment', $r->fresh()->status);
        $r = $this->bayarUangMukaInstansi($r);
        $this->assertSame('confirmed', $r->status);
        $this->assertEquals((float) $r->dp_amount_required, $r->dpDibayar());
        $this->assertTrue($r->logs()->where('changed_by', $this->akun('manager')->id)->where('status', 'confirmed')->where('note', 'like', 'Uang muka Rp% diterima (Transfer bank, dicatat%')->exists());

        // Saat check-out nota menginap menjadi kredit; sisanya (total − uang muka) piutang instansi
        $nota = app(CheckOutService::class)->siapkanNota($r->fresh(), 'stay', $this->akun('fo'));
        $this->assertSame(['credit', $i->id], [$nota->payment_term, (int) $nota->institution_id]);
        $this->assertEquals((float) $nota->total_amount - (float) $r->dp_amount_required, $nota->sisa());
        $this->assertStringContainsString('ditagihkan ke instansi', RingkasanPembayaran::dariReservasi($r->fresh()->load('stayInvoice.payments', 'request'))['kapanLunas']);
    }
}
