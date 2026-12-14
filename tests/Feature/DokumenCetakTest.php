<?php

namespace Tests\Feature;

use App\Models\BillingStatement;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\TagihanBulananService;
use App\Services\Laporan\LaporanPendapatan;
use App\Services\Laporan\Periode;
use App\Services\Reservasi\ReservasiService;
use App\Support\Nomor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Dokumen PDF dan halaman cetak bergaya nota (pdf/partials gaya, kepala, kaki): tagihan bulanan, surat tagihan,
 * laporan, dan rekap kas. Kartu kode kamar sudah dihapus (diganti tautan layanan tamu).
 */
class DokumenCetakTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->siapkanSettingTagihan();
        Carbon::setTestNow('2026-11-06 15:00:00');
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ---------------- Bantuan ---------------- */

    protected function instansi(): Institution
    {
        $i = Institution::create(['name' => 'Dinas PU Luwu Timur', 'address' => 'Jl. Poros Malili No. 1', 'email' => 'kantor@instansi.test',
            'default_billing_scheme' => 'monthly_fixed_date', 'billing_day' => 25, 'due_days' => 14]);
        $pic = Customer::create(['full_name' => 'Andi Pratama', 'phone' => '081345000001', 'email' => 'pic@instansi.test', 'institution_id' => $i->id]);
        $i->update(['primary_contact_id' => $pic->id]);

        return $i->fresh('primaryContact');
    }

    protected function notaKredit(Institution $i, float $total, string $terbit, ?string $jatuhTempo = null): Invoice
    {
        $n = Invoice::create(['invoice_number' => Nomor::nota(), 'invoice_type' => 'service', 'customer_id' => $i->primary_contact_id,
            'institution_id' => $i->id, 'payment_term' => 'credit', 'issue_date' => $terbit, 'due_date' => $jatuhTempo, 'status' => 'issued', 'note' => 'Konsumsi rapat']);
        $n->items()->create(['item_type' => 'fnb', 'description' => 'Konsumsi rapat', 'service_date' => $terbit, 'quantity' => 1, 'unit_price' => $total, 'subtotal' => $total]);

        return app(NotaService::class)->hitungUlang($n);
    }

    /** Tagihan bulanan terbit berisi dua nota (Rp1.250.000), sudah dibayar Rp250.000. */
    protected function tagihanBulanan(?Institution $i = null): BillingStatement
    {
        $i ??= $this->instansi();
        $s = BillingStatement::create(['statement_number' => Nomor::tagihanBulanan(), 'institution_id' => $i->id, 'period_start' => '2026-09-26',
            'period_end' => '2026-10-25', 'issue_date' => '2026-10-26', 'due_date' => '2026-11-09', 'total_amount' => 1250000, 'paid_amount' => 250000, 'status' => 'partially_paid']);
        foreach ([[500000, '2026-10-02'], [750000, '2026-10-20']] as [$total, $terbit]) {
            $this->notaKredit($i, $total, $terbit)->update(['billing_statement_id' => $s->id]);
        }

        return $s->fresh();
    }

    /** Reservasi instansi yang sudah check-in di kamar 107. */
    protected function menginap(?Institution $i = null): Reservation
    {
        $i ??= $this->instansi();
        $layanan = app(ReservasiService::class);
        $r = $layanan->ajukanInstansi($i->primaryContact, $i, CarbonImmutable::parse('2026-11-06'), CarbonImmutable::parse('2026-11-08'), 1, 'Rapat kerja', null);
        // Skema kredit: instansi terverifikasi dan pengajuan bersurat (Institution::bolehKredit)
        $i->update(['verified_at' => now()]);
        $this->picOtomatisDikonfirmasi($i);
        $this->lampirkanSurat($r);
        $r->load('request');
        $layanan->setujui($r, $i, [['room_id' => $this->kamar('107')->id, 'price' => 300000]], null, 'satu_nota', null, $this->akun('manager'));
        // Semua reservasi instansi membayar uang muka setelah disetujui
        $this->bayarUangMukaInstansi($r);
        $layanan->checkIn($r->fresh(), [], false, null, $this->akun('fo'), $r->fresh()->kodeBuktiMentah());

        return $r->fresh();
    }

    private function assertPdf(TestResponse $respon, string $berkas): void
    {
        $respon->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $respon->getContent());
        $this->assertStringContainsString('filename="'.$berkas.'"', (string) $respon->headers->get('Content-Disposition'));
    }

    /** Kepala dan kaki bersama: logo cokelat dari public_path, jenis dokumen, nomor, garis tembaga, kaki WITA. */
    private function assertGayaNota(string $html, string $jenis, string $nomor): void
    {
        $this->assertStringContainsString(public_path('ds/logo/wismatrans-nota-gelap.png'), $html);
        $this->assertStringContainsString('<div class="jenis">'.$jenis.'</div>', $html);
        $this->assertStringContainsString('<div class="nomor">'.e($nomor).'</div>', $html);
        $this->assertStringContainsString('class="garis-tembaga"', $html);
        $this->assertStringContainsString('Dicetak Jum, 6 Nov 2026, 15.00 WITA', $html);
        $this->assertStringContainsString('Wisma Trans', $html);
        $this->assertStringNotContainsString('kaki-pita', $html);
    }

    /* ---------------- Dokumen ---------------- */

    public function test_DC01_tagihan_bulanan(): void
    {
        $s = $this->tagihanBulanan();
        $this->assertPdf($this->actingAs($this->akun('manager'))->get(route('staf.keuangan.tagihan-bulanan.pdf', $s)),
            app(TagihanBulananService::class)->namaBerkas($s));

        $s->load(['institution.primaryContact', 'invoices.customer']);
        $html = view('pdf.tagihan-bulanan', ['s' => $s, 'rekening' => TagihanBulananService::rekening()])->render();
        $this->assertGayaNota($html, 'Tagihan Bulanan', $s->statement_number);
        $teks = preg_replace('/\s+/', ' ', strip_tags($html));
        foreach (['Ditagihkan kepada', 'Dinas PU Luwu Timur', 'u.p. Andi Pratama', 'Periode', '26 Sep – 25 Okt 2026', 'Jatuh tempo',
            'Total tagihan', 'Rp1.000.000', 'Dibayar paling lambat Sen, 9 Nov 2026', 'Rincian nota', $s->invoices[0]->invoice_number, 'Rp500.000',
            'Rp750.000', 'Total 2 nota', 'Rp1.250.000', 'Sudah dibayar', '-Rp250.000', 'Sisa yang harus dibayar', 'Pembayaran',
            'Bank BRI 0123-01-000456-30-1', 'a.n. Wisma Trans Malili', 'Terbit Sen, 26 Okt 2026'] as $harap) {
            $this->assertStringContainsString($harap, $teks, $harap);
        }
    }

    public function test_DC02_surat_tagihan_dengan_tanda_tangan_manager(): void
    {
        $i = $this->instansi();
        $n = $this->notaKredit($i, 12400000, '2026-10-01', '2026-10-31');
        $this->assertPdf($this->actingAs($this->akun('manager'))->get(route('staf.keuangan.surat-tagihan', ['jenis' => 'nota', 'id' => $n->id])),
            'Surat-tagihan-'.str_replace('/', '-', $n->invoice_number).'.pdf');

        $html = view('pdf.surat-tagihan', ['t' => $n, 'nomor' => $n->invoice_number, 'sisa' => 12400000.0, 'rekening' => TagihanBulananService::rekening(),
            'penerima' => TagihanBulananService::penerima($i), 'penandatangan' => $this->akun('manager')->name])->render();
        $nomorSurat = 'ST/'.str_replace('INV/', '', $n->invoice_number);
        $this->assertGayaNota($html, 'Surat Tagihan', $nomorSurat);
        $teks = preg_replace('/\s+/', ' ', strip_tags($html));
        foreach (['Kepada Yth.', 'Pimpinan Dinas PU Luwu Timur', 'Jl. Poros Malili No. 1', 'Perihal', 'Tagihan yang telah jatuh tempo', 'Dengan hormat,',
            'telah melewati jatuh tempo pada Sab, 31 Okt 2026', $n->invoice_number, 'Rp12.400.000', 'Bank BRI 0123-01-000456-30-1', 'Hormat kami,',
            $this->akun('manager')->name, 'Manager Wisma Trans'] as $harap) {
            $this->assertStringContainsString($harap, $teks, $harap);
        }
    }

    public function test_DC03_laporan_landscape_tidak_terpotong(): void
    {
        $q = ['periode' => 'rentang', 'dari' => '2026-10-01', 'sampai' => '2026-10-31'];
        $this->assertPdf($this->actingAs($this->akun('manager'))->get(route('staf.laporan.pendapatan', [...$q, 'format' => 'pdf'])),
            'Laporan-Pendapatan-20261001-20261031.pdf');

        $p = Periode::buat('rentang', '2026-10-01', '2026-10-31');
        $d = app(LaporanPendapatan::class)->dokumen($p);
        $html = view('pdf.laporan', ['d' => $d, 'p' => $p])->render();
        $this->assertGayaNota($html, $d['judul'], $p->label());
        $this->assertStringContainsString('Dibanding '.$p->sebelumnya()->label(), $html);
        // Kartu ringkasan dalam satu baris; baris, kartu, dan grafik tidak terpotong antarhalaman
        $this->assertSame(1, preg_match_all('/<table class="kartu-angka[^"]*"[^>]*>\s*<tr>/', $html));
        $this->assertSame(count($d['ringkasan']), substr_count($html, '<td class="k"'));
        $this->assertStringContainsString('tr { page-break-inside: avoid; }', $html);
        $this->assertStringContainsString('.utuh { page-break-inside: avoid; }', $html);
        $this->assertStringContainsString('class="rincian"', $html);
    }

    public function test_DC04_rekap_kas_cetak(): void
    {
        $n = $this->notaKredit($this->instansi(), 150000, '2026-11-06');
        Payment::create(['payment_code' => 'PAY-DC1', 'invoice_id' => $n->id, 'transaction_type' => 'payment', 'payment_purpose' => 'service',
            'amount' => 150000, 'method' => 'cash', 'channel' => 'manual', 'status' => 'success', 'paid_at' => '2026-11-06 10:15:00']);

        $html = $this->actingAs($this->akun('fo'))->get(route('staf.keuangan.pembayaran.cetak', ['tanggal' => '2026-11-06']))->assertOk()
            ->assertSee('<title>Rekap Kas Jum, 6 Nov 2026 · Wisma Trans</title>', false)
            ->assertSee('<div class="jenis">Rekap Kas</div>', false)
            ->assertSee('<div class="nomor">Jum, 6 Nov 2026</div>', false)
            ->assertSee(asset('ds/logo/wismatrans-nota-gelap.png'))
            ->assertSee('Rekap kas Wisma Trans')
            ->assertSeeInOrder(['Per metode pembayaran', 'Tunai', 'Rp150.000', 'Daftar pembayaran', '10.15', 'PAY-DC1', 'Total bersih', 'Rp150.000'])
            ->assertSee('@media print', false)->assertSee('size: A4', false)
            ->getContent();
        $this->assertStringNotContainsString(public_path('ds'), $html);
    }

    public function test_DC05_kartu_kode_kamar_sudah_dihapus(): void
    {
        $r = $this->menginap();
        $this->assertFalse(Route::has('staf.check-in.kartu'));
        $this->actingAs($this->akun('fo'))->get('/staf/check-in/'.$r->reservation_code.'/kartu')->assertNotFound();
    }
}
