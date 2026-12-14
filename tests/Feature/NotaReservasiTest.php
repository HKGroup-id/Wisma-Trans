<?php

namespace Tests\Feature;

use App\Livewire\Staf\Keuangan\Nota;
use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Notifications\PesanReservasi;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Nota reservasi: setelah uang muka dibayar, tautan nota dikirim ke WhatsApp dan PDF-nya ke email. */
class NotaReservasiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    private function reservasi(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-12'), [$this->tipe('DLX')->id => 1]);
    }

    private function bayar(Reservation $r): Reservation
    {
        (new PembayaranMidtrans)->terapkan(['order_id' => 'WT-RSV0001-DP-AAAA', 'transaction_status' => 'settlement',
            'gross_amount' => (string) $r->dp_amount_required, 'payment_type' => 'bank_transfer', 'settlement_time' => '2026-10-06 10:05:00']);

        return $r->fresh();
    }

    public function test_N01_uang_muka_dibayar_mengirim_ringkasan_lengkap_ke_whatsapp_dan_email_dengan_nota_pdf(): void
    {
        $r = $this->bayar($this->reservasi());
        $nota = $r->stayInvoice;
        $this->assertSame('INV/2026/10/0001', $nota->invoice_number);
        $emoji = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}]/u';
        $batas = 'Ubah tanggal paling lambat Jumat, 9 Okt 2026 pukul 14.00 WITA. Batal paling lambat Jumat, 9 Okt 2026 pukul 14.00 WITA: uang muka dikembalikan penuh.';

        // WhatsApp: tanpa tautan nota PDF (bertanda tangan); nota diunduh dari Kelola reservasi dan terlampir di email
        Http::assertSent(fn (Request $req) => $req['target'] === '081299110022'
            && str_starts_with($req['message'], 'Halo Rizky, uang muka *Rp460.000* sudah kami terima. Reservasi *RSV-0001* *terkonfirmasi*.')
            // Tanpa kode kamar; tautan Pesan makanan dan keterangan laundry setelah check-in
            && ! str_contains($req['message'], 'KODE KAMAR') && str_contains($req['message'], $r->urlPesanMakanan())
            && str_contains($req['message'], 'Laundry dapat dipesan setelah check-in.')
            && str_contains($req['message'], "*KAMAR (1)*\n- Kamar ")
            && str_contains($req['message'], 'Uang muka (')
            && str_contains($req['message'], ', 6 Okt 10.05 WITA): -Rp460.000')
            && str_contains($req['message'], '*Sisa di resepsionis: Rp'.number_format($nota->sisa(), 0, ',', '.').'*')
            && str_contains($req['message'], "*UBAH ATAU BATAL*\nUbah tanggal atau batalkan gratis sampai Jumat, 9 Okt 2026 pukul 14.00 WITA (uang muka dikembalikan 100%).")
            && str_contains($req['message'], "Kelola reservasi dan unduh nota:\n".$r->urlStatus()."\nBuka tautan ini untuk menampilkan QR reservasi Anda.\nNota tersedia di halaman Kelola reservasi dan terlampir di email.")
            && ! str_contains($req['message'], '(PDF)') && ! str_contains($req['message'], 'signature=')
            && ! preg_match($emoji, $req['message']));

        Mail::assertSent(RingkasanReservasi::class, function (RingkasanReservasi $m) use ($batas, $emoji) {
            $html = $m->render();

            return $m->hasTo('rizky@contoh.id')
                && $m->subjek === 'Reservasi RSV-0001 terkonfirmasi · 10 Okt 2026 – 12 Okt 2026'
                && str_contains($html, 'Halo Rizky, uang muka Rp460.000 sudah kami terima.')
                && ! str_contains($html, 'Kode kamar') && str_contains($html, 'Deluxe')
                && str_contains($html, 'Kamar Anda sudah kami siapkan') && str_contains($html, 'Reservasi terkonfirmasi')
                && str_contains($html, 'Simpan email ini sebagai bukti pemesanan.')
                && str_contains($html, 'Sisa dibayar di resepsionis') && str_contains($html, '−Rp460.000')
                && str_contains($html, 'Nota INV/2026/10/0001 terlampir dalam bentuk PDF.')
                && str_contains($html, e($batas)) && str_contains($html, 'Kelola reservasi')
                && str_contains($html, 'Petunjuk arah') && str_contains($html, 'https://maps.app.goo.gl/')
                && $m->lampiran[1] === 'Nota-INV-2026-10-0001.pdf' && str_starts_with($m->lampiran[0], '%PDF')
                && ! preg_match($emoji, $html);
        });
        Mail::assertSentCount(1);
    }

    public function test_N02_tautan_nota_harus_bertanda_tangan(): void
    {
        $r = $this->bayar($this->reservasi());
        $tautan = app(NotaPdf::class)->tautan($r->stayInvoice);

        $jawab = $this->get($tautan)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $jawab->getContent());
        $this->assertStringContainsString('Nota-INV-2026-10-0001.pdf', $jawab->headers->get('Content-Disposition'));

        // Tanpa tanda tangan atau nomor nota diganti: ditolak
        $this->get(route('nota.unduh', ['nota' => $r->stayInvoice->id]))->assertForbidden();
        $this->assertContains($this->get(str_replace('/nota/'.$r->stayInvoice->id, '/nota/999', $tautan))->status(), [403, 404]);
    }

    public function test_N03_tombol_unduh_nota_muncul_setelah_ada_pembayaran(): void
    {
        $r = $this->reservasi();
        $this->get($r->urlStatus())->assertOk()->assertDontSee('Unduh nota (PDF)');

        $r = $this->bayar($r);
        $this->get($r->urlStatus())->assertOk()->assertSee('Unduh nota (PDF)');
    }

    public function test_N04_kirim_ulang_nota_pribadi_ke_pelanggan(): void
    {
        $nota = $this->bayar($this->reservasi())->stayInvoice;
        Notification::fake();
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);

        Livewire::actingAs($this->akun('fo'))->test(Nota::class)->call('open', $nota->id)->call('kirimUlang')
            ->assertDispatched('toast', teks: 'Nota dikirim ke Rizky Pratama (WhatsApp dan email).');
        Http::assertSent(fn (Request $q) => $q['target'] === '081299110022' && str_starts_with($q['message'], "*NOTA · INV/2026/10/0001*\nHalo Rizky, berikut nota Wisma Trans senilai")
            && str_contains($q['message'], "Unduh nota:\n"));
        Notification::assertSentOnDemand(PesanReservasi::class, fn (PesanReservasi $n, $k, $tujuan) => $tujuan->routes['mail'] === 'rizky@contoh.id' && $n->cc === []);
        Notification::assertSentOnDemandTimes(PesanReservasi::class, 1);
    }

    public function test_N05_kirim_ulang_nota_instansi_ke_email_kantor_tembusan_narahubung_dan_pemohon(): void
    {
        $nota = $this->bayar($this->reservasi())->stayInvoice;
        $siti = Customer::create(['full_name' => 'Siti Rahma', 'phone' => '081377700001', 'email' => 'siti@vale.test']);
        $vale = Institution::create(['name' => 'PT Vale Indonesia Tbk', 'address' => 'Jl. Sumantri Brojonegoro, Sorowako', 'email' => 'kantor@vale.test',
            'primary_contact_id' => $siti->id, 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $siti->update(['institution_id' => $vale->id]);
        $nota->update(['institution_id' => $vale->id]);
        Notification::fake();
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);

        // Email kantor, tembusan narahubung utama dan pemohon reservasi; WhatsApp ke narahubung utama, bukan pemohon
        Livewire::actingAs($this->akun('fo'))->test(Nota::class)->call('open', $nota->id)->call('kirimUlang')
            ->assertDispatched('toast', teks: 'Nota dikirim ke PT Vale Indonesia Tbk (email kantor, tembusan Siti Rahma dan Rizky Pratama; WhatsApp Siti Rahma).');
        Notification::assertSentOnDemand(PesanReservasi::class, fn (PesanReservasi $n, $k, $tujuan) => $tujuan->routes['mail'] === 'kantor@vale.test'
            && $n->cc === ['siti@vale.test', 'rizky@contoh.id'] && $n->sapaan === 'Yth. PT Vale Indonesia Tbk,'
            && str_contains($n->baris[0], 'atas nama PT Vale Indonesia Tbk') && $n->toMail($tujuan)->cc === [['siti@vale.test', null], ['rizky@contoh.id', null]]);
        Http::assertSent(fn (Request $q) => $q['target'] === '081377700001' && str_contains($q['message'], 'Halo Siti, berikut nota Wisma Trans atas nama PT Vale Indonesia Tbk'));
        Http::assertNotSent(fn (Request $q) => $q['target'] === '081299110022');

        // Klik ganda: nota yang sama tidak dikirim lagi dalam 10 detik
        Livewire::actingAs($this->akun('fo'))->test(Nota::class)->call('open', $nota->id)->call('kirimUlang')
            ->assertDispatched('toast', teks: 'Nota ini baru saja dikirim.');

        // Email kantor kosong: langsung ke narahubung utama, pemohon tetap ditembuskan
        $this->travel(11)->seconds();
        $vale->update(['email' => null]);
        Notification::fake();
        Livewire::actingAs($this->akun('fo'))->test(Nota::class)->call('open', $nota->id)->call('kirimUlang')
            ->assertDispatched('toast', teks: 'Nota dikirim ke PT Vale Indonesia Tbk (email Siti Rahma, tembusan Rizky Pratama; WhatsApp Siti Rahma).');
        Notification::assertSentOnDemand(PesanReservasi::class, fn (PesanReservasi $n, $k, $tujuan) => $tujuan->routes['mail'] === 'siti@vale.test' && $n->cc === ['rizky@contoh.id']);

        // Pemohon = narahubung utama: tidak ditembuskan dua kali
        $this->travel(11)->seconds();
        $vale->update(['email' => 'kantor@vale.test']);
        $nota->update(['customer_id' => $siti->id]);
        Notification::fake();
        Livewire::actingAs($this->akun('fo'))->test(Nota::class)->call('open', $nota->id)->call('kirimUlang')
            ->assertDispatched('toast', teks: 'Nota dikirim ke PT Vale Indonesia Tbk (email kantor, tembusan Siti Rahma; WhatsApp Siti Rahma).');
        Notification::assertSentOnDemand(PesanReservasi::class, fn (PesanReservasi $n, $k, $tujuan) => $tujuan->routes['mail'] === 'kantor@vale.test' && $n->cc === ['siti@vale.test']);
    }
}
