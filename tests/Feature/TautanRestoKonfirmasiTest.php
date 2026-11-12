<?php

namespace Tests\Feature;

use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Tautan pesan makanan (Resto bertoken, Reservation::urlResto) di email dan WhatsApp konfirmasi reservasi:
 * hanya untuk pemesan/PIC yang terkonfirmasi dan belum check-out.
 */
class TautanRestoKonfirmasiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        Http::fake();
        config(['services.fonnte.token' => null]);
    }

    private function dibuat(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
    }

    private function bayar(Reservation $r): Reservation
    {
        (new PembayaranMidtrans)->terapkan(['order_id' => $r->awalanMidtrans().'-AAAA', 'transaction_status' => 'settlement', 'payment_type' => 'qris',
            'gross_amount' => (string) $r->dp_amount_required, 'settlement_time' => '2026-10-06 10:05:00']);

        return $r->fresh();
    }

    public function test_TR01_email_dan_wa_konfirmasi_berisi_tautan_resto_bertoken(): void
    {
        $r = $this->bayar($this->dibuat());
        $url = route('menu', ['reservasi' => $r->reservation_code, 't' => $r->access_token]);
        $this->assertSame($url, $r->urlResto());
        $this->assertStringStartsWith(config('app.url').'/resto?reservasi='.$r->reservation_code.'&t=', $url);

        $mail = RingkasanReservasi::uangMuka($r);
        $html = $mail->render();
        $this->assertStringContainsString('data-pesan-makanan', $html);
        $this->assertStringContainsString('Pesan makanan</p>', $html);
        $this->assertStringContainsString('Pesan sarapan tambahan atau makanan dari Resto Wisma Trans sebelum tiba atau selama menginap. Pesanan dapat dijadwalkan untuk jam kedatangan Anda.', $html);
        $this->assertStringContainsString('>Lihat menu dan pesan</a>', $html);
        $this->assertStringContainsString('Resto buka 07.00–22.00 WITA', $html);
        // Tombol dan tautan teks biasa menuju alamat yang sama
        $this->assertSame(3, substr_count($html, e($url)));
        $teks = view('mail.ringkasan-reservasi-teks', $mail->content()->with)->render();
        $this->assertStringContainsString("PESAN MAKANAN\n", $teks);
        $this->assertStringContainsString('Lihat menu dan pesan: '.$url, $teks);

        // WhatsApp: bagian singkat sebelum penutup kontak
        $wa = app(NotifikasiReservasi::class)->teksUangMukaDiterima($r);
        $this->assertStringContainsString("\n\nPesan makanan:\nPesan dari Resto Wisma Trans sebelum tiba atau selama menginap (buka 07.00–22.00 WITA).\n{$url}\n\nLaundry dapat dipesan setelah check-in.\n\nAda pertanyaan?", $wa);
    }

    public function test_TR02_menunggu_bayar_batal_dan_bagikan_tanpa_tautan(): void
    {
        $r = $this->dibuat();
        $this->assertNull($r->urlResto());
        $this->assertStringNotContainsString('data-pesan-makanan', RingkasanReservasi::menungguBayar($r)->render());
        $this->assertStringNotContainsString('/resto?reservasi=', RingkasanReservasi::menungguBayar($r)->render());

        $r = $this->bayar($r);
        // Bagikan (ke orang lain, bukan pemegang token): tanpa kartu
        $this->assertStringNotContainsString('data-pesan-makanan', RingkasanReservasi::bagikan($r, $r->urlStatus())->render());

        foreach (['cancelled', 'no_show', 'checked_out'] as $status) {
            $r->forceFill(['status' => $status])->save();
            $this->assertNull($r->urlResto(), $status);
            $this->assertStringNotContainsString('data-pesan-makanan', RingkasanReservasi::uangMuka($r->fresh())->render(), $status);
            $this->assertStringNotContainsString('Pesan makanan:', app(NotifikasiReservasi::class)->teksUangMukaDiterima($r->fresh()), $status);
        }
    }

    public function test_TR03_tautan_membuka_resto_dengan_reservasi_terpilih(): void
    {
        $r = $this->bayar($this->dibuat());
        $this->get($r->urlResto())->assertOk()
            ->assertViewHas('jenisAwal', 'menginap')->assertViewHas('reservasiAwal', $r->reservation_code)
            ->assertViewHas('reservasi', fn ($d) => $d->first()['tahap'] === 'prapesan')
            ->assertViewHas('aksesGalat', null);
    }
}
