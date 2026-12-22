<?php

namespace Tests\Feature;

use App\Models\BillingStatement;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Reservasi\CheckOutService;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Uang muka instansi pada menginap panjang: nota periode (periode tanggal tagih untuk tagihan bulanan) terbit selama
 * menginap. Uang muka dikurangkan dari nota periode pertama (dan berikutnya bila masih bersisa), sehingga instansi tidak
 * membayar dua kali dan tidak ada kelebihan bayar saat check-out. Jatuh tempo setelah check-out tidak lagi ditagih per
 * 30 malam: satu nota saat check-out, dikurangi seluruh uang muka.
 * Kamar 107 Rp300.000/malam, uang muka biaya 7 malam pertama (UP01 menyetel 36 malam supaya uang muka melewati nota periode pertama).
 */
class UangMukaPeriodeTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        Mail::fake();
        Http::fake();
        config(['services.fonnte.token' => null]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Disetujui (kredit), uang muka dibayar lewat Catat pembayaran, lalu check-in dengan kode bukti. */
    private function menginap(array $instansi, string $masuk, string $keluar): Reservation
    {
        Carbon::setTestNow($masuk.' 15:00:00');
        $i = $this->instansiTerverifikasi('PT PLN UP3 Palopo', $instansi);
        $pic = Customer::create(['full_name' => 'Fajar Nugroho', 'phone' => '081455500006', 'institution_id' => $i->id]);
        $layanan = app(ReservasiService::class);
        $r = $layanan->ajukanInstansi($pic, $i, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), 1, 'Proyek jaringan', null);
        $this->lampirkanSurat($r);
        $this->setujuiInstansi($r->load('request'), $i, [['room_id' => $this->kamar('107')->id, 'price' => 300000]]);
        $r = $this->bayarUangMukaInstansi($r);
        $layanan->checkIn($r, [], false, null, $this->akun('fo'), $r->kodeBuktiMentah());

        return $r->fresh();
    }

    private function utama(Reservation $r): Invoice
    {
        return app(FolioService::class)->notaMenginap($r->fresh());
    }

    public function test_UP01_jatuh_tempo_menginap_panjang_tanpa_nota_per_30_malam_uang_muka_dikurangkan_saat_check_out(): void
    {
        // 1 Jan – 15 Mar 2027: 73 malam = Rp21.900.000, uang muka 36 malam pertama = Rp10.800.000
        DB::table('settings')->insert(['setting_key' => 'dp_instansi_nights', 'value' => '36', 'type' => 'integer']);
        cache()->forget('settings.all');
        $r = $this->menginap(['default_billing_scheme' => 'due_after_checkout', 'due_days' => 14], '2027-01-01', '2027-03-15');
        $malam = 31 + 28 + 14;
        $this->assertSame(10800000.0, (float) $r->dp_amount_required);
        $this->assertSame(10800000.0, (float) $this->utama($r)->paid_amount);

        // Selama menginap tidak ada nota periode; uang muka tetap di nota utama
        foreach (['2027-01-31 00:00:00', '2027-03-05 00:00:00'] as $saat) {
            Carbon::setTestNow($saat);
            Artisan::call('penagihan:harian');
        }
        $this->assertCount(0, app(FolioService::class)->notaPeriode($r));
        $this->assertSame(10800000.0, (float) $this->utama($r)->paid_amount);

        // Check-out: satu nota semua malam dikurangi uang muka; tidak ada kelebihan bayar maupun pengembalian dana
        Carbon::setTestNow('2027-03-15 10:00:00');
        app(CheckOutService::class)->proses($r->fresh(), [$r->rooms->first()->id], [], $this->akun('fo'));
        $semua = Invoice::where('reservation_id', $r->id)->where('invoice_type', 'stay')->where('status', '!=', 'cancelled')->get();
        $this->assertCount(1, $semua);
        $this->assertSame(10800000.0, $r->fresh()->dpDibayar());
        $this->assertSame(0, Payment::whereIn('invoice_id', $semua->pluck('id'))->where('transaction_type', 'refund')->count());
        $this->assertSame([$malam * 300000.0, 10800000.0, $malam * 300000.0 - 10800000.0, 'credit', 'open'],
            [(float) $this->utama($r)->total_amount, (float) $this->utama($r)->paid_amount, $this->utama($r)->sisa(), $this->utama($r)->payment_term, $this->utama($r)->status]);
    }

    public function test_UP02_tagihan_bulanan_uang_muka_dipecah_ke_nota_periode_pertama_dan_ikut_tagihan_bulanan(): void
    {
        // 6–20 Okt 2026: 14 malam = Rp4.200.000, uang muka Rp2.100.000. Tanggal tagih 10: periode pertama 6–10 Okt (5 malam)
        $r = $this->menginap(['default_billing_scheme' => 'monthly_fixed_date', 'billing_day' => 10], '2026-10-06', '2026-10-20');
        $asal = Payment::where('invoice_id', $this->utama($r)->id)->where('payment_purpose', 'down_payment')->sole();
        $this->assertSame(2100000.0, (float) $asal->amount);

        Carbon::setTestNow('2026-10-11 00:10:00');
        Artisan::call('penagihan:harian');
        $n1 = app(FolioService::class)->notaPeriode($r)->sole();
        // Nota periode Rp1.500.000 lunas dari uang muka; pembayaran dipecah: Rp600.000 tetap di nota utama
        $this->assertSame([1500000.0, 1500000.0, 'paid'], [(float) $n1->total_amount, (float) $n1->paid_amount, $n1->status]);
        $bagian = Payment::where('invoice_id', $n1->id)->sole();
        $this->assertSame(['down_payment', 1500000.0, 'bank_transfer', 'success'], [$bagian->payment_purpose, (float) $bagian->amount, $bagian->method, $bagian->status]);
        $this->assertNotSame($asal->payment_code, $bagian->payment_code);
        $this->assertStringContainsString('bagian dari '.$asal->payment_code, $bagian->note);
        $this->assertSame(600000.0, (float) $asal->fresh()->amount);
        $this->assertSame(600000.0, (float) $this->utama($r)->paid_amount);
        $this->assertSame(2100000.0, $r->fresh()->dpDibayar());

        // Draf tagihan bulanan periode itu (disusun penagihan:harian) memuat uang muka: tidak ada yang harus dibayar lagi untuk 6–10 Okt
        $s = BillingStatement::where('institution_id', Institution::sole()->id)->sole();
        $this->assertSame($s->id, $n1->fresh()->billing_statement_id);
        $this->assertSame([1500000.0, 1500000.0], [(float) $s->total_amount, (float) $s->paid_amount]);

        // Check-out: sisa uang muka Rp600.000 mengurangi nota utama (9 malam, Rp2.700.000); total dibayar tetap Rp2.100.000
        Carbon::setTestNow('2026-10-20 10:00:00');
        app(CheckOutService::class)->proses($r->fresh(), [$r->rooms->first()->id], [], $this->akun('fo'));
        $utama = $this->utama($r);
        $this->assertSame([2700000.0, 600000.0, 2100000.0], [(float) $utama->total_amount, (float) $utama->paid_amount, (float) $utama->sisa()]);
        $this->assertSame(2100000.0, (float) Invoice::where('reservation_id', $r->id)->where('invoice_type', 'stay')->sum('paid_amount'));
    }
}
