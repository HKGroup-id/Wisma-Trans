<?php

namespace Tests\Feature;

use App\Livewire\Staf\Keuangan\Pembayaran;
use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Livewire\Staf\Reservasi\ProsesCheckOut;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Keuangan\DetailBayar;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PiutangService;
use App\Services\Keuangan\RekapKas;
use App\Services\Reservasi\CheckOutService;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\SisaTagihanTamu;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Pelunasan di meja resepsionis (tanpa pelunasan online oleh tamu), penagihan instansi saat check-out, nota periode per
 * 30 malam untuk instansi jatuh tempo setelah check-out, rincian pembayaran di nota, dan rekap per metode.
 */
class PelunasanResepsionisTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->siapkanSettingTagihan();
        Carbon::setTestNow('2026-10-06 15:00:00');
        $this->withoutVite();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte', 'services.midtrans.server_key' => 'uji', 'services.midtrans.client_key' => 'uji']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        // Tidak pernah memanggil Midtrans sandbox sungguhan
        $this->app->instance(PembayaranMidtrans::class, new class extends PembayaranMidtrans
        {
            protected function akhiriDiMidtrans(string $idMidtrans): void {}

            protected function statusDiMidtrans(string $idMidtrans): array
            {
                return ['order_id' => $idMidtrans, 'transaction_status' => 'pending'];
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ---------------- Bantuan ---------------- */

    /** Online Standard 6–9 Okt (3 × 360.000 = 1.080.000), uang muka 540.000 online, check-in kamar 106. Sisa 540.000. */
    private function perorangan(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Hasan Basri', 'phone' => '081322006677']);
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-09'), [$this->tipe('STD')->id => 1]);
        $nota = $r->stayInvoice;
        Payment::create(['payment_code' => 'PAY-UJI'.$r->id, 'invoice_id' => $nota->id, 'transaction_type' => 'payment', 'payment_purpose' => 'down_payment',
            'amount' => $r->dp_amount_required, 'method' => 'qris', 'channel' => 'online', 'status' => 'success', 'paid_at' => now()]);
        $nota->paid_amount = $r->dp_amount_required;
        app(NotaService::class)->hitungUlang($nota);
        app(ReservasiService::class)->uangMukaDiterima($r, 'Uji');
        app(ReservasiService::class)->checkIn($r->fresh(), [$r->rooms->first()->id => $this->kamar('106')->id], false, null, $this->akun('fo'));

        return $r->fresh();
    }

    private function lembaga(array $data): Institution
    {
        $i = Institution::create(['name' => 'PT PLN UP3 Palopo', 'email' => 'kantor@pln.test', ...$data]);
        $pic = Customer::create(['full_name' => 'Fajar Nugroho', 'phone' => '081455500006', 'email' => 'fajar@pln.test', 'institution_id' => $i->id]);
        $i->update(['primary_contact_id' => $pic->id]);

        return $i->fresh('primaryContact');
    }

    /** Reservasi instansi Kamar 107 Rp300.000/malam, disetujui lalu check-in dengan bukti (waktu uji sudah lewat 14.00 tanggal masuk). */
    private function instansi(Institution $i, string $masuk = '2026-10-06', string $keluar = '2026-10-08', int $malamDp = 1): Reservation
    {
        // Uang muka 1 malam (bawaan instansi 7 malam = lunas di muka untuk menginap singkat) supaya skenario sisa tagihan tetap ada
        DB::table('settings')->updateOrInsert(['setting_key' => 'dp_instansi_nights'], ['value' => (string) $malamDp, 'type' => 'integer']);
        cache()->forget('settings.all');
        $layanan = app(ReservasiService::class);
        $r = $layanan->ajukanInstansi($i->primaryContact, $i, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), 1, 'Pemeliharaan jaringan', null);
        // Skema kredit: instansi terverifikasi dan pengajuan bersurat (Institution::bolehKredit)
        $i->update(['verified_at' => now()]);
        $this->picOtomatisDikonfirmasi($i);
        $this->lampirkanSurat($r);
        $r->load('request');
        $layanan->setujui($r, $i, [['room_id' => $this->kamar('107')->id, 'price' => 300000]], null, 'satu_nota', null, $this->akun('manager'));
        // Semua reservasi instansi membayar uang muka setelah disetujui
        $this->bayarUangMukaInstansi($r);
        $r = $r->fresh();
        $layanan->checkIn($r, [], false, null, $this->akun('fo'), $r->kodeBuktiMentah());

        return $r->fresh();
    }

    private function layar(Reservation $r)
    {
        return Livewire::actingAs($this->akun('fo'))->test(ProsesCheckOut::class, ['kode' => $r->reservation_code]);
    }

    /* ---------------- A. Tanpa pelunasan online ---------------- */

    public function test_PR01_halaman_tamu_perorangan_dibayar_di_resepsionis_tanpa_lunasi_sekarang(): void
    {
        $r = $this->perorangan();

        $this->get($r->urlStatus())->assertOk()->assertSee('data-sisa-tagihan', false)
            ->assertSee('Dibayar saat check-out di resepsionis melalui tunai, transfer bank, QRIS, atau kartu debit/kredit.')
            ->assertSee('Rp540.000')->assertDontSee('Lunasi sekarang')->assertDontSee('data-tombol-lunasi', false);
        $this->assertFalse(Route::has('reservasi.lunasi'));
        $this->assertContains($this->post('/reservasi/'.$r->reservation_code.'/lunasi?t='.$r->access_token, ['metode' => 'qris'])->status(), [404, 405]);
    }

    /* ---------------- B. Pencatatan di meja check-out ---------------- */

    public function test_PR02_tunai_uang_diterima_lebih_besar_menyimpan_sisa_dan_kembalian(): void
    {
        $r = $this->perorangan();
        Carbon::setTestNow('2026-10-09 10:00:00');
        $layar = $this->layar($r)->assertSee('data-isian-bayar', false)->assertSee('Sisa yang harus dibayar')
            ->assertSet('jumlah', '540.000')->assertSet('metode', 'cash');

        // Uang diterima kurang dari nominal: ditolak
        $layar->set('diterima', '500.000')->call('bayar')->assertHasErrors('diterima');
        $this->assertSame(0, Payment::where('channel', 'manual')->count());

        $layar->set('diterima', '600.000')->call('bayar')->assertHasNoErrors();
        $p = Payment::where('channel', 'manual')->sole();
        $this->assertSame([540000.0, 'cash', 'settlement', $this->akun('fo')->id], [(float) $p->amount, $p->method, $p->payment_purpose, $p->received_by]);
        $this->assertStringStartsWith('Tunai · Diterima Rp600.000 · Kembali Rp60.000 · Pelunasan check-out '.$r->reservation_code, $p->note);
        $this->assertSame(60000.0, DetailBayar::kembalian($p->note));
        $this->assertSame('paid', $r->stayInvoice->fresh()->status);
        // Daftar pembayaran tercatat di bawah form: metode dan petugas
        $layar->assertViewHas('bolehCheckOut', true)->assertSee('Tunai')->assertSee($this->akun('fo')->name);
    }

    public function test_PR03_bayar_sebagian_tunai_lalu_kartu_debit_dua_baris_dan_tombol_aktif_setelah_lunas(): void
    {
        $r = $this->perorangan();
        Carbon::setTestNow('2026-10-09 10:00:00');
        $layar = $this->layar($r)->assertViewHas('bolehCheckOut', false);

        $layar->set('jumlah', '200.000')->set('metode', 'cash')->set('diterima', '200.000')->call('bayar')->assertHasNoErrors()
            ->assertViewHas('bolehCheckOut', false)->assertSet('jumlah', '340.000');
        $layar->call('checkOut')->assertHasErrors('status');
        $this->assertSame('checked_in', $r->fresh()->status);

        $layar->set('metode', 'debit_card')->set('mesinEdc', 'BCA')->set('digitKartu', '1234')->set('approval', '567890')
            ->call('bayar')->assertHasNoErrors()->assertViewHas('bolehCheckOut', true);
        $bayar = Payment::where('channel', 'manual')->orderBy('id')->get();
        $this->assertSame([['cash', 200000.0], ['debit_card', 340000.0]], $bayar->map(fn ($p) => [$p->method, (float) $p->amount])->all());
        $this->assertStringStartsWith('EDC BCA · Debit · **** 1234 · Appr 567890', $bayar[1]->note);

        $layar->call('checkOut')->assertHasNoErrors();
        $this->assertSame('checked_out', $r->fresh()->status);
    }

    public function test_PR04_kartu_menolak_digit_bukan_angka_dan_tidak_menyimpan_nomor_lengkap(): void
    {
        $r = $this->perorangan();
        Carbon::setTestNow('2026-10-09 10:00:00');
        $layar = $this->layar($r)->set('metode', 'credit_card')->set('mesinEdc', 'Mandiri')->set('approval', '123456');

        $layar->set('digitKartu', '12a4')->call('bayar')->assertHasErrors(['digitKartu' => 'digits']);
        $layar->set('digitKartu', '4111111111111111')->call('bayar')->assertHasErrors(['digitKartu' => 'digits']);
        $layar->set('digitKartu', '9876')->set('approval', 'AB12')->call('bayar')->assertHasErrors('approval');
        $this->assertSame(0, Payment::where('channel', 'manual')->count());

        // Mesin EDC di luar daftar config ditolak
        $layar->set('approval', '123456')->set('mesinEdc', 'Bank Lain')->call('bayar')->assertHasErrors('mesinEdc');

        $layar->set('mesinEdc', 'Mandiri')->call('bayar')->assertHasNoErrors();
        $p = Payment::where('channel', 'manual')->sole();
        $this->assertSame('credit_card', $p->method);
        $this->assertStringStartsWith('EDC Mandiri · Kredit · **** 9876 · Appr 123456', $p->note);
        $this->assertSame(0, Payment::where('note', 'like', '%4111%')->orWhere('gateway_response', 'like', '%4111%')->count());
    }

    public function test_PR05_isian_wajib_transfer_dan_qris(): void
    {
        $r = $this->perorangan();
        Carbon::setTestNow('2026-10-09 10:00:00');
        $layar = $this->layar($r)->set('jumlah', '100.000');

        $layar->set('metode', 'bank_transfer')->call('bayar')->assertHasErrors(['bankPengirim', 'namaPengirim'])->assertHasNoErrors('referensi');
        $layar->set('bankPengirim', 'BRI')->set('namaPengirim', 'Hasan Basri')->call('bayar')->assertHasNoErrors();
        $this->assertStringStartsWith('Transfer BRI · a.n. Hasan Basri · Pelunasan', Payment::where('method', 'bank_transfer')->sole()->note);

        $layar->set('jumlah', '100.000')->set('metode', 'qris')->call('bayar')->assertHasErrors('referensi');
        $layar->set('referensi', '401234567890')->call('bayar')->assertHasNoErrors();
        $this->assertStringStartsWith('QRIS · RRN 401234567890', Payment::where('method', 'qris')->where('channel', 'manual')->sole()->note);

        // Nominal melebihi sisa ditolak
        $layar->set('jumlah', '999.000')->set('metode', 'cash')->set('diterima', '999.000')->call('bayar')->assertHasErrors('jumlah');
        $this->assertSame(2, Payment::where('channel', 'manual')->count());
    }

    /* ---------------- C. Instansi saat check-out ---------------- */

    public function test_PR06_instansi_jatuh_tempo_tanpa_form_dan_jatuh_tempo_ditambah_due_days(): void
    {
        $i = $this->lembaga(['default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $r = $this->instansi($i);
        Carbon::setTestNow('2026-10-08 10:00:00');

        $this->layar($r)->assertDontSee('data-isian-bayar', false)->assertSee('data-kartu-kredit', false)
            ->assertSee('PT PLN UP3 Palopo')->assertSee('Ditagihkan ke PT PLN UP3 Palopo, jatuh tempo 22 Okt 2026')
            ->assertViewHas('bolehCheckOut', true)->call('checkOut')->assertHasNoErrors();

        $nota = $r->fresh()->stayInvoice;
        $this->assertSame('checked_out', $r->fresh()->status);
        // Uang muka instansi (1 malam) dibayar setelah disetujui; sisanya piutang
        $this->assertSame(['credit', today()->addDays(14)->toDateString(), 600000.0, 300000.0],
            [$nota->payment_term, $nota->due_date->toDateString(), (float) $nota->total_amount, (float) $nota->paid_amount]);

        // Nota PDF kredit: keterangan penagihan dan jatuh tempo, bukan ajakan membayar di resepsionis
        $html = app(NotaPdf::class)->html($nota);
        $this->assertStringContainsString('Ditagihkan ke instansi, dibayar paling lambat 22 Oktober 2026.', $html);
        $this->assertStringNotContainsString('Dilunasi di resepsionis', $html);
    }

    public function test_PR07_instansi_bayar_di_muka_tetap_ada_form_dan_wajib_lunas(): void
    {
        $i = $this->lembaga(['default_billing_scheme' => 'upfront']);
        $r = $this->instansi($i);
        Carbon::setTestNow('2026-10-08 10:00:00');

        // Halaman tamu: dibayar di resepsionis seperti perorangan
        $this->get($r->urlStatus())->assertOk()->assertSee(SisaTagihanTamu::KETERANGAN);

        $layar = $this->layar($r)->assertSee('data-isian-bayar', false)->assertDontSee('data-kartu-kredit', false)
            ->assertViewHas('bolehCheckOut', false);
        $layar->call('checkOut')->assertHasErrors('status');
        $this->assertSame('checked_in', $r->fresh()->status);

        $layar->set('jumlah', '')->set('metode', 'bank_transfer')->set('bankPengirim', 'Mandiri')->set('namaPengirim', 'PT PLN UP3 Palopo')
            ->set('referensi', 'TRF-889')->call('bayar')->assertHasNoErrors()->assertViewHas('bolehCheckOut', true)
            ->call('checkOut')->assertHasNoErrors();
        $nota = $r->fresh()->stayInvoice;
        $this->assertSame(['immediate', 'paid', 600000.0], [$nota->payment_term, $nota->status, (float) $nota->paid_amount]);
    }

    public function test_PR08_keterangan_halaman_tamu_menurut_skema_instansi(): void
    {
        $jatuh = $this->instansi($this->lembaga(['default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]));
        $this->get($jatuh->urlStatus())->assertOk()->assertSee('data-sisa-tagihan', false)
            ->assertSee('Ditagihkan ke instansi, jatuh tempo 14 hari setelah check-out.')
            ->assertDontSee('Ditagih setiap 30 malam selama menginap.')->assertDontSee(SisaTagihanTamu::KETERANGAN);

        $bulanan = new Reservation(['institution_id' => 1]);
        $bulanan->setRelation('institution', new Institution(['default_billing_scheme' => 'monthly_fixed_date', 'billing_day' => 25]));
        $this->assertSame('Ditagihkan ke instansi melalui tagihan bulanan setiap tanggal 25.', SisaTagihanTamu::keterangan($bulanan));

        $panjang = new Institution(['default_billing_scheme' => 'due_after_checkout', 'due_days' => 30]);
        $this->assertSame('Ditagihkan ke instansi, jatuh tempo 30 hari setelah check-out. Ditagih setiap 30 malam selama menginap.',
            $panjang->deskripsiSkema(null, true));
        $this->assertNull((new Institution(['default_billing_scheme' => 'upfront']))->deskripsiSkema());
    }

    /* ---------------- D. Nota per 30 malam ---------------- */

    public function test_PR09_jatuh_tempo_menginap_panjang_ditagih_per_30_malam_tanpa_tagih_dobel(): void
    {
        Carbon::setTestNow('2027-01-01 15:00:00');
        $i = $this->lembaga(['default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        // Uang muka 36 malam pertama supaya uang muka menutup penuh nota periode pertama
        $r = $this->instansi($i, '2027-01-01', '2027-03-15', 36);
        $malam = 31 + 28 + 14;
        $this->assertTrue(PiutangService::ditagihPerPeriode($r));
        $this->get($r->urlStatus())->assertOk()->assertSee('Ditagihkan ke instansi, jatuh tempo 14 hari setelah check-out. Ditagih setiap 30 malam selama menginap.');

        // Malam ke-30 belum berakhir: belum ada nota periode
        Carbon::setTestNow('2027-01-30 00:10:00');
        Artisan::call('penagihan:harian');
        $this->assertCount(0, app(FolioService::class)->notaPeriode($r));

        // Malam ke-1–30 selesai: satu nota, dijalankan dua kali tetap satu
        Carbon::setTestNow('2027-01-31 00:10:00');
        Artisan::call('penagihan:harian');
        Artisan::call('penagihan:harian');
        $periode = app(FolioService::class)->notaPeriode($r);
        $this->assertCount(1, $periode);
        $n1 = $periode->first();
        // Uang muka (36 malam = Rp10.800.000) menutup nota periode pertama: lunas (UangMukaPeriodeTest)
        $this->assertSame(['credit', '2027-01-01', '2027-01-30', '2027-01-31', '2027-02-14', 9000000.0, 30.0, 'paid'],
            [$n1->payment_term, $n1->period_start->toDateString(), $n1->period_end->toDateString(), $n1->issue_date->toDateString(),
                $n1->due_date->toDateString(), (float) $n1->total_amount, (float) $n1->items()->sole()->quantity, $n1->status]);
        $this->assertSame('Menginap '.$r->reservation_code.' malam ke-1–30 (1 Jan – 30 Jan 2027)', $n1->note);
        $this->assertSame($i->id, $n1->institution_id);
        // Dikirim ke narahubung instansi (WhatsApp lewat Fonnte palsu)
        Http::assertSent(fn ($req) => str_contains((string) ($req['message'] ?? ''), $n1->invoice_number));

        // Tagihan sementara tidak lagi memuat malam yang sudah ditagih
        $this->assertSame(($malam - 30) * 300000.0, (float) app(FolioService::class)->rincian($r->fresh())['kamar']->sum('subtotal'));

        // Penjadwal sempat mati: malam ke-31–60 menyusul
        Carbon::setTestNow('2027-03-05 00:10:00');
        Artisan::call('penagihan:harian');
        Artisan::call('penagihan:harian');
        $periode = app(FolioService::class)->notaPeriode($r);
        $this->assertSame([['2027-01-01', '2027-01-30'], ['2027-01-31', '2027-03-01']],
            $periode->map(fn ($n) => [$n->period_start->toDateString(), $n->period_end->toDateString()])->all());
        $n2 = $periode[1];
        $this->assertSame(['2027-03-19', 9000000.0], [$n2->due_date->toDateString(), (float) $n2->total_amount]);
        $this->assertStringContainsString('malam ke-31–60', $n2->note);

        // Detail reservasi staf dan halaman tamu menampilkan daftar nota periode
        Livewire::actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            // Nota periode pertama lunas dari uang muka (tanpa jatuh tempo); yang kedua bersisa dengan jatuh temponya
            ->assertSee('data-nota-periode', false)->assertSee($n1->invoice_number)->assertSee($n2->invoice_number)->assertDontSee('jatuh tempo 14 Feb 2027')->assertSee('jatuh tempo 19 Mar 2027');
        $this->sebagaiTamu()->get($r->urlStatus())->assertOk()->assertSee('data-nota-periode', false)->assertSee($n2->invoice_number)->assertSee('Lunas')->assertSee('Dibayar sebagian');

        // Check-out: nota utama hanya malam ke-61 sampai terakhir, jatuh tempo + due_days, tanpa form pembayaran
        Carbon::setTestNow('2027-03-15 10:00:00');
        $this->layar($r->fresh())->assertDontSee('data-isian-bayar', false)->assertViewHas('bolehCheckOut', true);
        app(CheckOutService::class)->proses($r->fresh(), [$r->rooms->first()->id], [], $this->akun('fo'));
        $akhir = app(FolioService::class)->notaMenginap($r->fresh());
        $kamar = $akhir->items()->where('item_type', 'room')->get();
        $this->assertSame([(float) ($malam - 60)], $kamar->map(fn ($k) => (float) $k->quantity)->all());
        $this->assertStringContainsString('(2–15 Mar 2027)', $kamar->first()->description);
        $this->assertSame(['credit', '2027-03-29', ($malam - 60) * 300000.0], [$akhir->payment_term, $akhir->due_date->toDateString(), (float) $akhir->total_amount]);

        // Total semua nota = total malam; tidak ada malam tertagih dua kali
        $semua = Invoice::where('reservation_id', $r->id)->where('invoice_type', 'stay')->where('status', '!=', 'cancelled')->get();
        $this->assertCount(3, $semua);
        $this->assertSame($malam * 300000.0, (float) $semua->sum('total_amount'));
        $this->assertSame((float) $malam, (float) $semua->sum(fn ($n) => $n->items()->where('item_type', 'room')->sum('quantity')));

        // Setelah check-out penjadwal tidak membuat nota periode lagi
        Carbon::setTestNow('2027-04-01 00:10:00');
        Artisan::call('penagihan:harian');
        $this->assertSame(3, Invoice::where('reservation_id', $r->id)->where('invoice_type', 'stay')->count());
    }

    public function test_PR10_jatuh_tempo_30_malam_atau_kurang_dan_tagihan_bulanan_tidak_berubah(): void
    {
        // Tepat 30 malam: tidak ditagih per periode, semua malam di nota check-out
        Carbon::setTestNow('2027-01-01 15:00:00');
        $r = $this->instansi($this->lembaga(['default_billing_scheme' => 'due_after_checkout', 'due_days' => 7]), '2027-01-01', '2027-01-31');
        $this->assertFalse(PiutangService::ditagihPerPeriode($r));
        Carbon::setTestNow('2027-01-31 00:10:00');
        Artisan::call('penagihan:harian');
        $this->assertCount(0, app(FolioService::class)->notaPeriode($r));

        // Tagihan bulanan: periode tanggal tagih, tanpa jatuh tempo, catatan "periode"
        $periode = PiutangService::periodeMenginap(tap(new Reservation(['institution_id' => 1]), fn ($x) => $x->setRelation('institution',
            new Institution(['default_billing_scheme' => 'monthly_fixed_date', 'billing_day' => 10]))), CarbonImmutable::parse('2026-10-11'));
        $this->assertSame(['2026-10-11', '2026-11-10'], [$periode['mulai']->toDateString(), $periode['akhir']->toDateString()]);

        // Blok 30 malam dari tanggal masuk
        $b = PiutangService::blokMalam(CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-02-15'));
        $this->assertSame(['2027-01-31', '2027-03-01', '2027-03-02'], [$b['mulai']->toDateString(), $b['akhir']->toDateString(), $b['terbit']->toDateString()]);
        $this->assertSame(30, PiutangService::MALAM_PER_PERIODE);
    }

    public function test_PR11_tagihan_bulanan_nota_periode_tetap_tanpa_jatuh_tempo(): void
    {
        $i = $this->lembaga(['default_billing_scheme' => 'monthly_fixed_date', 'billing_day' => 10]);
        $r = $this->instansi($i, '2026-10-06', '2026-10-20');
        Carbon::setTestNow('2026-10-11 00:10:00');
        Artisan::call('penagihan:harian');
        $n = app(FolioService::class)->notaPeriode($r)->sole();
        $this->assertSame(['2026-09-11', '2026-10-10', null, 'Menginap '.$r->reservation_code.' periode 11 Sep – 10 Okt 2026'],
            [$n->period_start->toDateString(), $n->period_end->toDateString(), $n->due_date, $n->note]);
        // Nota periode bulanan tidak dikirim terpisah (masuk tagihan bulanan)
        Http::assertNotSent(fn ($req) => str_contains((string) ($req['message'] ?? ''), $n->invoice_number));
    }

    /* ---------------- E. Nota dan rekap ---------------- */

    public function test_PR12_nota_pdf_menampilkan_detail_pembayaran_dan_rekap_per_metode(): void
    {
        $r = $this->perorangan();
        Carbon::setTestNow('2026-10-09 10:00:00');
        $this->layar($r)->set('jumlah', '200.000')->set('diterima', '250.000')->call('bayar')->assertHasNoErrors()
            ->set('metode', 'debit_card')->set('mesinEdc', 'BRI')->set('digitKartu', '4321')->set('approval', '778899')->call('bayar')->assertHasNoErrors();

        $html = app(NotaPdf::class)->html($r->stayInvoice->fresh());
        $teks = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', preg_replace('#<style.*?</style>#s', '', $html))))));
        $this->assertStringContainsString('Pelunasan · Tunai', $teks);
        $this->assertStringContainsString('Diterima Rp250.000 · Kembali Rp50.000', $teks);
        $this->assertStringContainsString('Pelunasan · Kartu debit', $teks);
        $this->assertStringContainsString('Pelunasan · Kartu debit 9 Okt 2026, 10.00 WITA · PAY-0002 EDC BRI · **** 4321 · Appr 778899 Rp340.000', $teks);

        // Rekap per metode: tunai, kartu debit, dan Midtrans online (uang muka) terpisah
        $rekap = RekapKas::untuk(today(), $this->akun('manager'))['kelompok'];
        $this->assertSame(['Tunai', 200000.0, 1], [$rekap['cash']['label'], $rekap['cash']['bersih'], $rekap['cash']['jumlah']]);
        $this->assertSame(340000.0, $rekap['debit_card']['bersih']);
        $this->assertSame(0.0, $rekap['qris']['bersih']);
        $this->assertSame(array_keys(DetailBayar::KELOMPOK), array_keys($rekap));

        Payment::whereKey(Payment::where('channel', 'online')->value('id'))->update(['paid_at' => now()]);
        $this->assertSame(540000.0, RekapKas::untuk(today(), $this->akun('manager'))['kelompok']['midtrans']['bersih']);

        // Saringan metode di halaman Pembayaran
        $layar = Livewire::actingAs($this->akun('fo'))->test(Pembayaran::class)
            ->assertSee('data-rekap-metode="midtrans"', false)->assertSee('Midtrans online')->assertSee('Kartu kredit');
        $layar->set('metode', 'debit_card')->assertSee('Rp340.000')->assertSee('EDC BRI')->assertDontSee('Diterima Rp250.000');
        $layar->set('metode', 'midtrans')->assertSee('PAY-UJI'.$r->id)->assertDontSee('EDC BRI');
        $layar->set('metode', 'cash')->assertSee('Diterima Rp250.000')->assertDontSee('PAY-UJI'.$r->id);
    }
}
