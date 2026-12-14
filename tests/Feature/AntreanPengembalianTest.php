<?php

namespace Tests\Feature;

use App\Livewire\Staf\Keuangan\Pembayaran;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\PengembalianDana;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Antrean Keuangan › Pembayaran › Pengembalian dana: cara pengembalian per baris (PengembalianDana::cara), tujuan transfer
 * lengkap untuk Manager dan tersamar untuk Front Office, bawaan formulir, rekening diisi Manager, dan label riwayat.
 */
class AntreanPengembalianTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $nomor = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        Http::fake();
        config(['services.fonnte.token' => null, 'services.midtrans.server_key' => null, 'services.midtrans.client_key' => null]);
    }

    /** Reservasi dengan uang muka $metode, lalu pengembalian Rp460.000 masuk antrean. */
    private function refund(string $metode, string $kanal, ?string $pilihan, string $alasan = 'Pembatalan oleh tamu'): Payment
    {
        $n = ++$this->nomor;
        $r = app(ReservasiService::class)->buatOnline(Customer::create(['full_name' => 'Abdul Rahman '.chr(64 + $n), 'phone' => '08129911002'.$n]),
            CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
        $nota = $r->stayInvoice;
        $asal = Payment::create(['payment_code' => 'PAY-09'.$n.'0', 'invoice_id' => $nota->id, 'transaction_type' => 'payment', 'payment_purpose' => 'down_payment',
            'amount' => 460000, 'method' => $metode, 'channel' => $kanal, 'status' => 'success', 'paid_at' => now(),
            'gateway_response' => $pilihan ? json_encode(['pilihan' => $pilihan]) : null]);
        $nota->update(['paid_amount' => 460000]);

        return app(PembayaranService::class)->ajukanRefund($nota, 460000, $alasan, $asal);
    }

    private function layar(string $akun = 'manager')
    {
        return Livewire::actingAs($this->akun($akun))->test(Pembayaran::class)->set('tab', 'refund');
    }

    public function test_AP01_lencana_cara_pengembalian_dan_tujuan_transfer(): void
    {
        $gagal = $this->refund('qris', 'online', 'qris', 'Pembatalan · '.PengembalianDana::CATATAN_GAGAL);
        $transfer = $this->refund('virtual_account', 'online', 'bca_va');
        app(PengembalianDana::class)->simpanRekening($transfer->invoice->reservation, 'BCA', '1234567890', 'Abdul Rahman');
        $tunggu = $this->refund('virtual_account', 'online', 'bni_va');
        $tunai = $this->refund('cash', 'manual', null);

        $kode = fn (Payment $p) => PengembalianDana::cara($p->fresh())['kode'];
        $this->assertSame(['midtrans', 'transfer', 'rekening', 'tunai'], [$kode($gagal), $kode($transfer), $kode($tunggu), $kode($tunai)]);

        $manager = $this->layar()
            ->assertSeeInOrder(['Midtrans gagal', 'Transfer manual', 'Menunggu rekening tamu', 'Tunai di resepsionis'])
            ->assertSee('Kembali ke QRIS pemesan (Midtrans)')->assertSee('Coba refund lagi')
            // Manager: rekening lengkap dan tombol salin nomor dan nominal (tanpa titik)
            ->assertSee('1234567890')->assertSee('a.n. Abdul Rahman')->assertSeeHtml('data-salin-rekening')->assertSeeHtml('data-salin-nominal')
            ->assertSee('460000')
            ->assertSee('Tamu belum mengisi rekening')->assertSeeHtml('data-salin-tautan-rekening')
            ->assertSee(e($tunggu->invoice->reservation->urlStatus()), false)
            ->assertSee('Diambil tunai di resepsionis')
            // Kode pembayaran asal pindah ke bawah nota; alasan tanpa rekening dan penanda Midtrans
            ->assertSee('asal PAY-0910');
        $this->assertStringNotContainsString('Rekening tujuan:', str($manager->html())->after('data-catatan-refund')->before('</td>')->toString());

        // Front Office: hanya 4 angka terakhir
        $this->layar('fo')->assertSee('BCA ****7890 a.n. Abdul Rahman')->assertDontSee('1234567890')->assertSee('Diproses Manager');
    }

    public function test_AP02_bawaan_formulir_dan_manager_mengisi_rekening_lalu_menyelesaikan(): void
    {
        $transfer = $this->refund('virtual_account', 'online', 'bca_va');
        app(PengembalianDana::class)->simpanRekening($transfer->invoice->reservation, 'BCA', '1234567890', 'Abdul Rahman');
        $tunai = $this->refund('cash', 'manual', null);
        $tunggu = $this->refund('virtual_account', 'online', 'bni_va');

        $this->layar()->call('mulai', $transfer->id, 'selesai')->assertSet('metodeRefund', 'bank_transfer')
            ->assertSeeText('Transfer Rp460.000 ke BCA 1234567890 a.n. Abdul Rahman')->assertSeeHtml('data-salin-nominal-form');
        $this->layar()->call('mulai', $tunai->id, 'selesai')->assertSet('metodeRefund', 'cash');

        // Menunggu rekening: tidak otomatis Tunai, metode wajib dipilih
        $lw = $this->layar()->call('mulai', $tunggu->id, 'selesai')->assertSet('metodeRefund', '')
            ->call('selesaikan')->assertHasErrors('metodeRefund');
        // Transfer bank: isian rekening untuk Manager, divalidasi seperti formulir tamu
        $lw->set('metodeRefund', 'bank_transfer')->assertSeeHtml('data-isian-rekening-manager')
            ->set('bank', 'Bank Antah')->set('nomorRekening', '12a')->set('namaRekening', 'A1')
            ->call('selesaikan')->assertHasErrors(['bank', 'nomorRekening', 'namaRekening']);
        $this->assertSame('pending', $tunggu->fresh()->status);
        $lw->set('bank', 'BRI')->set('nomorRekening', '0021-0100-5566')->set('namaRekening', 'Abdul Rahman')->call('selesaikan')->assertHasNoErrors();

        $selesai = $tunggu->fresh();
        $this->assertSame(['success', 'bank_transfer'], [$selesai->status, $selesai->method]);
        $this->assertSame(['bank' => 'BRI', 'nomor' => '002101005566', 'nama' => 'Abdul Rahman'], array_intersect_key(PengembalianDana::rekening($selesai), array_flip(['bank', 'nomor', 'nama'])));
    }

    public function test_AP03_refund_midtrans_otomatis_berhasil_tidak_masuk_antrean_dan_berlabel_di_riwayat(): void
    {
        $r = Reservation::find($this->refund('cash', 'manual', null)->invoice->reservation_id);
        $nota = $r->stayInvoice;
        Payment::create(['payment_code' => 'PAY-0999', 'invoice_id' => $nota->id, 'transaction_type' => 'refund', 'payment_purpose' => 'down_payment',
            'amount' => 100000, 'method' => 'qris', 'channel' => 'online', 'status' => 'success', 'paid_at' => now(),
            'gateway_response' => json_encode(['pilihan' => 'qris']), 'note' => 'Pembatalan · asal PAY-0910 · '.PengembalianDana::CATATAN_OTOMATIS]);

        $antrean = $this->layar();
        $this->assertSame(1, substr_count($antrean->html(), 'data-baris-refund='));
        $antrean->assertDontSee('PAY-0999');

        // Riwayat transaksi: otomatis dan manual dibedakan
        $tunai = Payment::where('transaction_type', 'refund')->where('status', 'pending')->sole();
        app(PembayaranService::class)->selesaikanRefund($tunai, 'cash', $this->akun('manager'));
        Livewire::actingAs($this->akun('manager'))->test(Pembayaran::class)
            ->assertSeeInOrder(['data-cara-refund', 'Manual · Tunai'], false)->assertSee('Midtrans otomatis');
    }
}
