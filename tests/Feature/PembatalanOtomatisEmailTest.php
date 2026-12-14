<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Reservation;
use App\Notifications\PesanReservasi;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Pembatalan otomatis reservasi yang uang mukanya tidak dibayar: WhatsApp bergaya PesanWa ke pemesan, ditambah email
 * bila pemesan punya email. Token tidak dicantumkan karena reservasi tidak pernah terkonfirmasi. Sapaan email tamu
 * berbentuk "Halo {nama},". Waktu acuan: Selasa, 6 Okt 2026 pukul 10.00 WITA.
 */
class PembatalanOtomatisEmailTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reservasiKedaluwarsa(?string $email): Reservation
    {
        $c = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => $email, 'is_active' => true]);
        $r = app(ReservasiService::class)->buatOnline($c, CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-12'), [$this->tipe('FAM')->id => 2]);
        Carbon::setTestNow(now()->addDay());
        Notification::fake();
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);

        return $r;
    }

    public function test_PO01_pembatalan_otomatis_mengirim_whatsapp_dan_email_tanpa_token(): void
    {
        $r = $this->reservasiKedaluwarsa('rizky@contoh.id');
        $token = $r->token();

        $this->artisan('reservasi:batalkan-kedaluwarsa')->assertSuccessful();
        $this->assertSame('cancelled', $r->fresh()->status);

        Http::assertSent(function (Request $q) use ($r, $token) {
            $teks = (string) $q['message'];

            return $q['target'] === '081299110022'
                && str_starts_with($teks, "*RESERVASI DIBATALKAN · {$r->reservation_code}*\nHalo Rizky, reservasi Anda dibatalkan secara otomatis karena uang muka belum kami terima hingga batas waktu pembayaran.")
                && str_contains($teks, "*RINCIAN*\nTanggal: ")
                && str_contains($teks, 'Kamar: 2 Family Room')
                && str_contains($teks, "Bila masih ingin menginap, silakan melakukan pemesanan ulang:\n".route('kamar'))
                && ! str_contains($teks, $token);
        });

        Notification::assertSentOnDemandTimes(PesanReservasi::class, 1);
        Notification::assertSentOnDemand(PesanReservasi::class, function (PesanReservasi $n, array $kanal, $tujuan) use ($r, $token) {
            $isi = implode("\n", $n->baris);

            return $tujuan->routes['mail'] === 'rizky@contoh.id'
                && $n->subjek === "Reservasi {$r->reservation_code} dibatalkan otomatis"
                && $n->sapaan === 'Halo Rizky,'
                && $n->tombol === 'Lihat reservasi'
                && str_contains($isi, 'dibatalkan secara otomatis')
                && str_contains($isi, route('kamar'))
                && ! str_contains($isi, $token)
                && ! str_contains($n->sapaan.$n->subjek, $token);
        });
    }

    public function test_PO02_pemesan_tanpa_email_hanya_menerima_whatsapp(): void
    {
        $r = $this->reservasiKedaluwarsa(null);

        $this->artisan('reservasi:batalkan-kedaluwarsa')->assertSuccessful();

        Http::assertSent(fn (Request $q) => str_starts_with((string) $q['message'], "*RESERVASI DIBATALKAN · {$r->reservation_code}*"));
        Notification::assertNothingSent();
    }

    public function test_PO03_sapaan_email_tamu_tanpa_koma_setelah_halo(): void
    {
        $r = $this->reservasiKedaluwarsa('rizky@contoh.id');
        app(NotifikasiReservasi::class)->reservasiDiubah($r->fresh(), ['jumlah tamu 2 → 3 dewasa']);

        Notification::assertSentOnDemand(PesanReservasi::class, fn (PesanReservasi $n) => $n->sapaan === 'Halo Rizky,'
            && ! str_starts_with($n->sapaan, 'Halo,'));
    }
}
