<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\EmailRingkasan;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Teks token (XXXX-XXXX) hanya ditampilkan setelah reservasi terkonfirmasi (Reservation::tokenBolehTampil): online setelah
 * uang muka lunas, instansi setelah disetujui, reservasi langsung setelah tersimpan. Tautan bertoken (?t=) tetap berfungsi.
 * Waktu acuan Selasa, 6 Okt 2026 10.00 WITA.
 */
class TokenTampilTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Carbon::setTestNow('2026-10-06 10:00:00');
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

    private static function teksEmail(RingkasanReservasi $m): string
    {
        return html_entity_decode(strip_tags($m->render()));
    }

    public function test_TT01_helper_hanya_terkonfirmasi_check_in_dan_selesai(): void
    {
        $r = new Reservation;
        foreach (['pending_payment' => false, 'waiting_approval' => false, 'rejected' => false, 'cancelled' => false, 'no_show' => false,
            'confirmed' => true, 'checked_in' => true, 'checked_out' => true] as $status => $boleh) {
            $r->status = $status;
            $this->assertSame($boleh, $r->tokenBolehTampil(), $status);
        }
    }

    public function test_TT02_menunggu_uang_muka_tanpa_token_lalu_bukti_setelah_lunas_memuat_token(): void
    {
        $r = $this->dibuat();
        $token = $r->token();

        // Email dan WhatsApp "Selesaikan pembayaran uang muka": kode reservasi dan tautan bayar, tanpa token
        $email = self::teksEmail(RingkasanReservasi::menungguBayar($r));
        $this->assertStringContainsString('Akses cek pesanan', $email);
        $this->assertStringContainsString($r->reservation_code, $email);
        $this->assertStringContainsString(EmailRingkasan::TEKS_AKSES_NANTI, $email);
        $this->assertStringNotContainsString($token, $email);
        $this->assertStringNotContainsString('Token:', $email);
        $wa = app(NotifikasiReservasi::class)->teksDibuat($r);
        $this->assertStringContainsString('SELESAIKAN PEMBAYARAN UANG MUKA', $wa);
        $this->assertStringContainsString($r->urlStatus(), $wa); // tautan bayar tetap berisi ?t=
        $this->assertStringContainsString(EmailRingkasan::TEKS_AKSES_NANTI, $wa);
        $this->assertStringNotContainsString($token, $wa);
        $this->assertStringNotContainsString('Token *', $wa);

        // Halaman reservasi: tautan bertoken tetap terbuka, tetapi token dan kartu Layanan tamu tidak tampil
        $html = $this->get($r->urlStatus())->assertOk()->assertDontSee('data-layanan-tamu', false)->assertDontSee('data-kode-akses', false)->getContent();
        $this->assertStringNotContainsString($token, strip_tags($html));

        // Setelah uang muka lunas: email dan WhatsApp bukti memuat kode dan token beserta keterangannya
        $r = $this->bayar($r);
        $email = self::teksEmail(RingkasanReservasi::uangMuka($r));
        $this->assertStringContainsString($token, $email);
        $this->assertStringContainsString(EmailRingkasan::TEKS_AKSES, $email);
        $wa = app(NotifikasiReservasi::class)->teksUangMukaDiterima($r);
        $this->assertStringContainsString("Kode *{$r->reservation_code}* · Token *{$token}*\n".EmailRingkasan::TEKS_AKSES, $wa);
        // Halaman: token di kartu Layanan tamu
        $this->get($r->urlStatus())->assertOk()->assertSee('data-layanan-tamu', false)->assertSee($token);
    }

    public function test_TT03_pengajuan_instansi_tanpa_token_lalu_bukti_persetujuan_memuat_token(): void
    {
        $this->instansiTerverifikasi('PT PLN UP3 Palopo');
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006', 'email' => 'fajar@pln.test',
            'masuk' => '2026-10-12', 'keluar' => '2026-10-14', 'jumlah' => 1, 'peserta' => 2,
        ])->assertRedirect()->assertSessionMissing('status.token');
        $r = Reservation::sole();
        // Skema kredit: instansi terverifikasi dan surat terlampir
        $this->instansiTerverifikasi('PT PLN UP3 Palopo');
        $this->lampirkanSurat($r);
        $token = $r->token();

        $this->assertStringNotContainsString($token, (string) session('status'));
        $email = self::teksEmail(RingkasanReservasi::pengajuanDiterima($r));
        $this->assertStringContainsString(EmailRingkasan::TEKS_AKSES_NANTI, $email);
        $this->assertStringNotContainsString($token, $email);
        $wa = app(NotifikasiReservasi::class)->teksDibuat($r);
        $this->assertStringNotContainsString($token, $wa);
        $this->assertStringContainsString(EmailRingkasan::TEKS_AKSES_NANTI, $wa);
        $html = $this->get($r->urlStatus())->assertOk()->assertDontSee('data-layanan-tamu', false)->assertDontSee('Kode akses')->getContent();
        $this->assertStringNotContainsString($token, strip_tags($html));

        // Disetujui Manager: WhatsApp dan email bukti ke PIC memuat token
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->set('instansi', (string) Institution::where('name', 'PT PLN UP3 Palopo')->value('id'))
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('106')->id])->call('setujui')->assertHasNoErrors();
        // Disetujui, menunggu uang muka: token belum tampil di pesan persetujuan
        $this->assertStringNotContainsString($token, app(NotifikasiReservasi::class)->teksDibuat($r->fresh()));
        $r = $this->bayarUangMukaInstansi($r);
        $this->assertStringContainsString("Kode *{$r->reservation_code}* · Token *{$token}*", app(NotifikasiReservasi::class)->teksDisetujui($r));
        $email = self::teksEmail(RingkasanReservasi::disetujui($r));
        $this->assertStringContainsString($token, $email);
        $this->assertStringContainsString(EmailRingkasan::TEKS_AKSES, $email);
        $this->assertStringContainsString("*AKSES CEK PESANAN*\nKode: {$r->reservation_code}\nToken: *{$token}*", app(NotifikasiReservasi::class)->teksBukti($r));
    }

    public function test_TT04_reservasi_langsung_menampilkan_token_setelah_tersimpan(): void
    {
        $r = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Hasan Basri', 'phone' => '081322006677']),
            CarbonImmutable::parse('2026-10-09'), CarbonImmutable::parse('2026-10-11'), [$this->kamar('104')->id], $this->akun('fo'));
        $this->assertSame('confirmed', $r->status);
        $wa = app(NotifikasiReservasi::class)->teksReservasiLangsung($r);
        $this->assertStringContainsString("*AKSES CEK PESANAN*\nKode: {$r->reservation_code}\nToken: *{$r->token()}*", $wa);
        $this->assertStringContainsString(EmailRingkasan::TEKS_AKSES, $wa);
    }

    public function test_TT05_selesai_tanpa_kartu_layanan_tetapi_token_tetap_di_rincian(): void
    {
        $r = $this->bayar($this->dibuat());
        $r->forceFill(['status' => 'checked_out'])->save();
        $this->get($r->urlStatus())->assertOk()->assertDontSee('data-layanan-tamu', false)
            ->assertSee('data-kode-akses', false)->assertSee($r->token());
    }
}
