<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Reservation;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Batas kedatangan (no-show) ditampilkan ke tamu dari satu sumber: Reservation::batasNoShow(). */
class BatasKedatanganTamuTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Http::fake();
        Carbon::setTestNow('2026-11-01 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reservasi(string $masuk = '2026-11-11', string $keluar = '2026-11-13'): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => null]);

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), [$this->tipe('STD')->id => 1]);
    }

    public function test_BK01_batas_no_show_kedatangan_11_nov_adalah_12_nov_pukul_12(): void
    {
        $r = $this->reservasi();
        $this->assertSame('2026-11-12 12:00', $r->batasNoShow()->format('Y-m-d H:i'));
        $this->assertSame('Kamis, 12 November 2026 · 12.00 WITA', $r->teksBatasNoShow());
        // Satu sumber dengan penjadwal
        $this->assertEquals(ReservasiService::batasTidakDatang($r), $r->batasNoShow());
    }

    public function test_BK02_halaman_tamu_tampil_untuk_menunggu_uang_muka_dan_terkonfirmasi_tidak_untuk_batal(): void
    {
        $r = $this->reservasi();
        $url = $r->urlStatus();

        $this->get($url)->assertOk()->assertSee('Batas kedatangan')->assertSee('Kamis, 12 November 2026 · 12.00 WITA')
            ->assertSee('Reservasi otomatis batal bila belum check-in sampai waktu ini. Uang muka tidak dikembalikan.');

        $r->update(['status' => 'confirmed']);
        $this->get($url)->assertOk()->assertSee('Batas kedatangan');

        foreach (['checked_in', 'checked_out', 'cancelled', 'no_show'] as $status) {
            $r->update(['status' => $status]);
            $this->get($url)->assertOk()->assertDontSee('Batas kedatangan');
        }
    }

    public function test_BK03_pesan_whatsapp_memuat_batas_kedatangan(): void
    {
        $r = $this->reservasi();
        $teks = app(NotifikasiReservasi::class)->teksDibuat($r);
        $this->assertStringContainsString('Batas kedatangan: Kamis, 12 November 2026 pukul 12.00 WITA. Reservasi otomatis batal bila belum check-in sampai waktu tersebut.', $teks);

        $r->update(['status' => 'cancelled']);
        $this->assertStringNotContainsString('Batas kedatangan', app(NotifikasiReservasi::class)->teksDibuat($r->fresh()));
    }
}
