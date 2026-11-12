<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Reservation;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\SisaTagihanTamu;
use App\Support\Pelanggan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Kartu "Sisa tagihan" di halaman reservasi tamu hanya informasi: pelunasan saat check-out di resepsionis, tanpa pelunasan online. */
class SisaTagihanTamuTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private PembayaranMidtrans $midtrans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Carbon::setTestNow('2026-10-06 10:00:00');
        config(['services.midtrans.server_key' => 'uji-server', 'services.midtrans.client_key' => 'uji-client', 'services.fonnte.token' => 'uji-token']);
        Http::fake();
        $this->midtrans = new class extends PembayaranMidtrans
        {
            protected function akhiriDiMidtrans(string $idMidtrans): void {}

            protected function statusDiMidtrans(string $idMidtrans): array
            {
                return ['order_id' => $idMidtrans, 'transaction_status' => 'pending'];
            }
        };
        $this->app->instance(PembayaranMidtrans::class, $this->midtrans);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Reservasi online perorangan Standard 1 kamar; $dp: uang muka dibayar lewat Midtrans. */
    private function reservasi(string $masuk = '2026-10-10', string $keluar = '2026-10-12', bool $dp = true): Reservation
    {
        $tamu = Pelanggan::dariIsian(['name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id'], null, 'hp');
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), [$this->tipe('STD')->id => 1]);
        if ($dp) {
            $this->midtrans->terapkan(['order_id' => $r->awalanMidtrans().'-UJI1', 'transaction_status' => 'settlement', 'gross_amount' => $r->jumlahBayar(),
                'payment_type' => 'qris', 'transaction_id' => 'dp-1']);
        }

        return $r->fresh();
    }

    public function test_TS01_check_in_menampilkan_sisa_dibayar_saat_check_out_tanpa_lunasi_sekarang(): void
    {
        $r = $this->reservasi('2026-10-06', '2026-10-08');
        Carbon::setTestNow('2026-10-06 14:30:00');
        app(ReservasiService::class)->checkIn($r->fresh(), [$r->rooms()->sole()->id => $this->kamar('101')->id], false, null, $this->akun('fo'));
        $r = $r->fresh();
        $this->assertSame('checked_in', $r->status);
        $sisa = (float) $r->stayInvoice->total_amount - $r->dpDibayar();

        $this->get($r->urlStatus())->assertOk()
            ->assertSee('data-sisa-tagihan', false)->assertSee('Sisa tagihan')->assertSee('Sudah dibayar')
            ->assertSee('Rp'.number_format($sisa, 0, ',', '.'))
            ->assertSee('Dibayar saat check-out di resepsionis')
            ->assertSee(SisaTagihanTamu::KETERANGAN)
            ->assertDontSee('Lunasi sekarang')->assertDontSee('data-tombol-lunasi', false)->assertDontSee('data-panel-lunasi', false)
            ->assertDontSee('Lunasi tagihan');
    }

    public function test_TS02_endpoint_pelunasan_online_tamu_sudah_tidak_ada(): void
    {
        $r = $this->reservasi();
        $this->assertFalse(Route::has('reservasi.lunasi'));
        $this->assertFalse(Route::has('reservasi.cek-lunas'));

        // POST ke URL yang tidak dikenal: 405 karena Route::fallback hanya untuk GET (sama seperti URL tak dikenal lainnya)
        $this->assertContains($this->postJson('/reservasi/'.$r->reservation_code.'/lunasi?t='.$r->access_token, ['metode' => 'bca_va'])->status(), [404, 405]);
        $this->assertContains($this->postJson('/reservasi/'.$r->reservation_code.'/rute-yang-tidak-ada')->status(), [404, 405]);
        $this->getJson('/reservasi/'.$r->reservation_code.'/cek-lunas?t='.$r->access_token)->assertNotFound();
        // Tidak ada transaksi Midtrans baru untuk nota menginap selain uang muka
        $this->assertSame(0, $r->stayInvoice->payments()->where('channel', 'online')->where('payment_purpose', '!=', 'down_payment')->count());
    }

    public function test_TS03_kartu_hanya_untuk_perorangan_yang_uang_mukanya_dibayar(): void
    {
        $r = $this->reservasi();
        $this->get($r->urlStatus())->assertOk()->assertSee('data-sisa-tagihan', false)->assertSee(SisaTagihanTamu::KETERANGAN);

        // Belum bayar uang muka: panel bayar uang muka, tanpa kartu sisa tagihan
        $belum = $this->reservasi('2026-10-14', '2026-10-15', dp: false);
        $this->get($belum->urlStatus())->assertOk()->assertSee('Bayar uang muka')->assertDontSee('data-sisa-tagihan', false);

        // Tautan bagikan menyembunyikan pembayaran
        $this->get(URL::signedRoute('reservasi.lihat', ['kode' => $r->reservation_code]))->assertOk()->assertDontSee('data-sisa-tagihan', false);

        // Reservasi instansi kredit: kartu tetap tampil, keterangannya mengikuti skema penagihan instansi
        $vale = Institution::create(['name' => 'PT Vale Indonesia', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $r->update(['institution_id' => $vale->id]);
        $r->stayInvoice->update(['institution_id' => $vale->id, 'payment_term' => 'credit']);
        $this->get($r->urlStatus())->assertOk()->assertSee('data-sisa-tagihan', false)
            ->assertSee('Ditagihkan ke instansi, jatuh tempo 14 hari setelah check-out.')->assertDontSee(SisaTagihanTamu::KETERANGAN);
    }
}
