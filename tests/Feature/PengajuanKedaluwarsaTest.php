<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Pengajuan instansi yang belum diputuskan sampai tanggal masuknya lewat: ditolak otomatis oleh
 * reservasi:tolak-pengajuan-kedaluwarsa (narahubung diberi tahu), dan Setujui ditolak di server. WhatsApp dan email palsu.
 */
class PengajuanKedaluwarsaTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $hp = 0;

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

    /** Pengajuan 2 kamar diajukan 6 Okt untuk $masuk (2 malam). */
    private function ajukan(string $masuk): Reservation
    {
        $n = ++$this->hp;
        $pic = Customer::create(['full_name' => 'Andi Pratama '.$n, 'phone' => '08134455660'.$n, 'email' => "andi{$n}@vale.co.id"]);
        $m = CarbonImmutable::parse($masuk);

        return app(ReservasiService::class)->ajukanInstansi($pic, null, $m, $m->addDays(2), 2, 'Rapat koordinasi', null);
    }

    public function test_PK01_perintah_menolak_yang_lewat_tanggal_saja_dan_memberi_tahu_narahubung(): void
    {
        $lewat = $this->ajukan('2026-10-08');
        $hariIni = $this->ajukan('2026-10-09');
        $nanti = $this->ajukan('2026-10-12');
        $this->assertSame('waiting_approval', $lewat->status);

        Carbon::setTestNow('2026-10-09 00:15:00');
        $this->artisan('reservasi:tolak-pengajuan-kedaluwarsa')->expectsOutput('1 pengajuan instansi kedaluwarsa ditolak.')->assertSuccessful();

        $this->assertSame(['rejected', 'waiting_approval', 'waiting_approval'], [$lewat->fresh()->status, $hariIni->fresh()->status, $nanti->fresh()->status]);
        $log = $lewat->fresh()->logs()->latest('id')->first();
        $this->assertSame(['rejected', ReservasiService::ALASAN_KEDALUWARSA, null], [$log->status, $log->note, $log->changed_by]);

        // Pemberitahuan penolakan yang sama dengan penolakan Manager, dengan alasan kedaluwarsa
        Http::assertSent(fn (Request $q) => $q['target'] === $lewat->customer->phone
            && str_contains((string) $q['message'], "pengajuan *{$lewat->reservation_code}*")
            && str_contains((string) $q['message'], "*ALASAN*\nKedaluwarsa: belum diputuskan sampai tanggal masuk"));
        Http::assertNotSent(fn (Request $q) => in_array($q['target'], [$hariIni->customer->phone, $nanti->customer->phone], true));
        Mail::assertSent(RingkasanReservasi::class, fn ($m) => $m->hasTo($lewat->customer->email));
        Mail::assertNotSent(RingkasanReservasi::class, fn ($m) => $m->hasTo($hariIni->customer->email));

        // Dijalankan lagi: tidak ada yang ditolak dua kali
        $this->artisan('reservasi:tolak-pengajuan-kedaluwarsa')->expectsOutput('0 pengajuan instansi kedaluwarsa ditolak.')->assertSuccessful();
    }

    public function test_PK02_setujui_ditolak_bila_tanggal_masuk_lewat_tetapi_bisa_ditolak_manual(): void
    {
        $r = $this->ajukan('2026-10-08');
        Carbon::setTestNow('2026-10-09 09:00:00');
        $pesan = 'Tanggal masuk pengajuan ini (8 Okt 2026) sudah lewat, jadi tidak bisa disetujui.';

        $layar = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->assertSeeHtml('data-lewat-tanggal')->assertSee($pesan)
            ->set('kamar', [(string) $this->kamar('101')->id, (string) $this->kamar('102')->id])
            ->call('setujui')->assertHasErrors('status');
        $this->assertSame('waiting_approval', $r->fresh()->status);

        // Server (service) juga menolak, walau pemeriksaan komponen dilewati
        try {
            app(ReservasiService::class)->setujui($r->fresh(), Institution::create(['name' => 'PT Uji', 'default_billing_scheme' => 'upfront']),
                [['room_id' => $this->kamar('101')->id, 'price' => 360000]], 'upfront', 'satu_nota', null, $this->akun('manager'));
            $this->fail('Setujui pengajuan lewat tanggal seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($pesan, $e->errors()['status'][0]);
        }
        $this->assertSame(0, $r->fresh()->rooms()->count());

        // Manager masih bisa menolak manual
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'tolak')
            ->set('alasan', 'Tanggal kegiatan sudah lewat, silakan ajukan ulang.')->call('tolak')->assertHasNoErrors();
        $this->assertSame('rejected', $r->fresh()->status);
    }

    public function test_PK03_pengajuan_yang_belum_lewat_tetap_bisa_disetujui_dan_terjadwal(): void
    {
        $r = $this->ajukan('2026-10-09');
        Carbon::setTestNow('2026-10-09 09:00:00');
        $this->assertFalse(ReservasiService::pengajuanLewatTanggal($r->fresh()));
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')->assertDontSeeHtml('data-lewat-tanggal');

        $jadwal = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'reservasi:tolak-pengajuan-kedaluwarsa'));
        $this->assertNotNull($jadwal);
        $this->assertSame('15 0 * * *', $jadwal->expression);
        $this->assertTrue($jadwal->withoutOverlapping);
    }
}
