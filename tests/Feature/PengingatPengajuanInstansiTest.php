<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Notifications\PesanReservasi;
use App\Services\Notifikasi\NotifikasiReservasi;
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
 * Pengajuan instansi belum menahan kamar: info untuk PIC, lama menunggu dan lencana "Pengajuan ini sudah menunggu lebih dari 1 hari" untuk Manager, baris
 * dasbor, dan pengingat sekali per pengajuan (reservasi:ingatkan-pengajuan, ditandai di reservation_logs).
 * Batas: ReservasiService::JAM_PROSES_PENGAJUAN. Waktu acuan: 6 Okt 2026 pukul 10.00 WITA.
 */
class PengingatPengajuanInstansiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pengajuan(string $hp = '081455500006', string $nama = 'Dinas PU Luwu Timur'): Reservation
    {
        $i = Institution::firstOrCreate(['name' => $nama], ['address' => 'Jl. Sudirman, Malili', 'default_billing_scheme' => 'upfront']);
        $pic = Customer::firstOrCreate(['phone' => $hp], ['full_name' => 'Fajar Nugroho', 'email' => $hp.'@contoh.id']);

        return app(ReservasiService::class)->ajukanInstansi($pic, $i, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), 1, 'Rapat kerja', null);
    }

    private function pengingatTerkirim(Reservation $r): int
    {
        return Notification::sent($this->akun('manager'), PesanReservasi::class)
            ->filter(fn (PesanReservasi $n) => str_contains($n->subjek, "Pengajuan instansi {$r->reservation_code} belum diproses lewat 24 jam"))->count();
    }

    public function test_PP01_formulir_dan_halaman_status_memberi_tahu_kamar_belum_ditahan(): void
    {
        $this->tamuMasuk();
        $this->get(route('instansi'))->assertOk()->assertSee('data-info-belum-ditahan', false)
            ->assertSee('Pengajuan belum menahan kamar. Kamar baru ditahan setelah disetujui pengelola, paling lambat 1 × 24 jam. Setelah disetujui, Anda membayar uang muka untuk mengamankan kamar.');

        $r = $this->pengajuan();
        $this->get($r->urlStatus())->assertOk()->assertSee('data-kamar-belum-ditahan', false)
            ->assertSee('Kamar belum ditahan. Pengelola memproses pengajuan paling lambat 1 × 24 jam sejak dikirim (Selasa, 6 Okt 2026 pukul 10.00 WITA).');

        // Pesan "pengajuan diterima" ke PIC memuat kalimat yang sama
        $this->assertStringContainsString(ReservasiService::teksBelumMenahanKamar(), app(NotifikasiReservasi::class)->teksDibuat($r));
        $this->assertStringContainsString(ReservasiService::teksBelumMenahanKamar(), RingkasanReservasi::pengajuanDiterima($r)->render());
    }

    public function test_PP02_kartu_lama_menunggu_lalu_lewat_24_jam_dan_baris_dasbor(): void
    {
        $lama = $this->pengajuan('081455500006');
        Carbon::setTestNow('2026-10-06 15:00:00');
        $baru = $this->pengajuan('081455500007', 'Dinas Kesehatan Luwu Timur');

        $lw = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->assertSee('Menunggu 5 jam')->assertDontSee('data-lewat-batas-proses', false);
        // Paling lama menunggu di atas
        $this->assertSame([$lama->id, $baru->id], $lw->viewData('daftar')->pluck('id')->all());
        $this->actingAs($this->akun('manager'))->get(route('staf.dashboard'))->assertOk()->assertDontSee($lama->reservation_code.' · Dinas PU Luwu Timur · masuk');

        Carbon::setTestNow('2026-10-07 11:00:00');
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->assertSee('Menunggu 1 hari 1 jam')->assertSee('Pengajuan ini sudah menunggu lebih dari 1 hari. Segera proses supaya kamar tidak keburu penuh.')->assertSee('data-lewat-batas-proses', false);
        $this->actingAs($this->akun('manager'))->get(route('staf.dashboard'))->assertOk()
            ->assertSee('Pengajuan instansi lewat 24 jam')->assertSee($lama->reservation_code.' · Dinas PU Luwu Timur · masuk 20 Okt · menunggu 1 hari 1 jam')
            ->assertDontSee($baru->reservation_code.' · Dinas Kesehatan');
    }

    public function test_PP03_pengingat_sekali_dan_tidak_untuk_pengajuan_yang_sudah_diputuskan(): void
    {
        $r = $this->pengajuan('081455500006');
        $setuju = $this->pengajuan('081455500007', 'Dinas Kesehatan Luwu Timur');
        $tolak = $this->pengajuan('081455500008', 'Dinas Pendidikan Luwu Timur');
        $layanan = app(ReservasiService::class);
        $layanan->setujui($setuju, $setuju->institution, [['room_id' => $this->kamar('106')->id, 'price' => 360000]], 'upfront', 'tamu_bayar', null, $this->akun('manager'));
        $layanan->tolak($tolak, 'Kamar penuh', $this->akun('manager'));

        // Belum 24 jam: belum ada pengingat
        Carbon::setTestNow('2026-10-07 09:00:00');
        $this->artisan('reservasi:ingatkan-pengajuan')->assertSuccessful();
        $this->assertSame(0, $this->pengingatTerkirim($r));

        Carbon::setTestNow('2026-10-07 10:05:00');
        $this->artisan('reservasi:ingatkan-pengajuan')->expectsOutputToContain('1 pengingat')->assertSuccessful();
        $this->assertSame(1, $this->pengingatTerkirim($r));
        $this->assertTrue($r->logs()->where('note', ReservasiService::LOG_PENGINGAT_PENGAJUAN)->exists());
        $this->assertSame(0, $this->pengingatTerkirim($setuju) + $this->pengingatTerkirim($tolak));

        // Jam berikutnya: tidak dikirim lagi
        Carbon::setTestNow('2026-10-07 11:05:00');
        $this->artisan('reservasi:ingatkan-pengajuan')->expectsOutputToContain('0 pengingat')->assertSuccessful();
        $this->assertSame(1, $this->pengingatTerkirim($r));
        $this->assertSame(1, $r->logs()->where('note', ReservasiService::LOG_PENGINGAT_PENGAJUAN)->count());
        $this->assertSame('waiting_approval', $r->fresh()->status);
    }
}
