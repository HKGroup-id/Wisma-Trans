<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Reservation;
use App\Services\Reservasi\ReservasiService;
use App\Support\KartuQrReservasi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Unduh kartu reservasi (PNG berisi QR, kode, token, dan rincian) dari halaman reservasi tamu. Akses sama dengan halaman
 * reservasi dan hanya selama QR boleh tampil. Waktu acuan: Selasa, 6 Okt 2026 pukul 10.00 WITA.
 */
class KartuQrReservasiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        config(['services.fonnte.token' => 'uji-token', 'services.midtrans.server_key' => null]);
        Http::fake();
        Mail::fake();
        Notification::fake();
        Carbon::setTestNow('2026-10-06 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pelanggan(string $hp = '081299110022'): Customer
    {
        return Customer::firstOrCreate(['phone' => $hp], ['full_name' => 'Rizky Pratama', 'email' => 'rizky@contoh.id']);
    }

    private function terkonfirmasi(): Reservation
    {
        return app(ReservasiService::class)->buatLangsung($this->pelanggan(), CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-08'),
            [$this->kamar('209')->id], $this->akun('fo'))->fresh();
    }

    private function urlKartu(Reservation $r, ?string $token = null): string
    {
        return route('reservasi.kartu-qr', ['kode' => $r->reservation_code, 't' => $token ?? $r->access_token]);
    }

    public function test_KQ01_reservasi_terkonfirmasi_mengunduh_kartu_png_1080_x_1600(): void
    {
        $r = $this->terkonfirmasi();

        $respons = $this->get($this->urlKartu($r))->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Content-Disposition', 'attachment; filename="Kartu-Reservasi-'.$r->reservation_code.'.png"');
        $this->assertStringContainsString('no-store', (string) $respons->headers->get('Cache-Control'));

        $png = $respons->getContent();
        $ukuran = getimagesizefromstring($png);
        $this->assertSame([KartuQrReservasi::LEBAR, KartuQrReservasi::TINGGI, IMAGETYPE_PNG], [$ukuran[0], $ukuran[1], $ukuran[2]]);
        $this->assertSame('Kamar 209 · '.$this->kamar('209')->roomType->name, KartuQrReservasi::kamar($r));
    }

    public function test_KQ02_token_salah_ditolak(): void
    {
        $r = $this->terkonfirmasi();

        $this->get($this->urlKartu($r, 'SALAH123'))->assertNotFound();
        $this->get(route('reservasi.kartu-qr', ['kode' => $r->reservation_code]))->assertNotFound();
    }

    public function test_KQ03_belum_terkonfirmasi_tidak_bisa_mengunduh(): void
    {
        $r = app(ReservasiService::class)->buatOnline($this->pelanggan(), CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-12'),
            [$this->tipe('STD')->id => 1]);
        $this->assertSame('pending_payment', $r->status);

        $this->get($this->urlKartu($r))->assertNotFound();
    }

    public function test_KQ04_tombol_unduh_tampil_setelah_terkonfirmasi_saja(): void
    {
        $r = $this->terkonfirmasi();
        $this->sebagaiTamu()->get($r->urlStatus())->assertOk()
            ->assertSee('data-unduh-kartu-qr', false)->assertSee('Unduh kartu QR')
            ->assertSee(e($this->urlKartu($r)), false);

        $menunggu = app(ReservasiService::class)->buatOnline($this->pelanggan('081388220033'), CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-12'),
            [$this->tipe('STD')->id => 1]);
        $this->get($menunggu->urlStatus())->assertOk()->assertDontSee('data-unduh-kartu-qr', false)->assertDontSee('Unduh kartu QR');
    }
}
