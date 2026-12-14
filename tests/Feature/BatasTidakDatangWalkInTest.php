<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\ReservasiLangsung;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\ReservationLog;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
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
 * Batas tamu tidak datang (jam check-out esok hari setelah tanggal masuk; dengan kabar terlambat sampai jam check-out tanggal keluar), walk-in yang langsung check-in (pesan
 * selamat datang dan panel sukses Check-in), dan walk-in dini hari (tanggal masuk boleh kemarin sebelum jam early check-in).
 */
class BatasTidakDatangWalkInTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private ReservasiService $reservasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->reservasi = app(ReservasiService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Reservasi online terkonfirmasi, dibuat 1 Nov 2026. */
    private function terkonfirmasi(string $masuk, string $keluar, string $hp = '081299110022'): Reservation
    {
        Carbon::setTestNow('2026-11-01 10:00:00');
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => $hp, 'email' => null]);
        $r = $this->reservasi->buatOnline($tamu, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), [$this->tipe('STD')->id => 1]);
        $r->update(['status' => 'confirmed']);

        return $r->fresh();
    }

    private function catatanNoShow(Reservation $r): ?string
    {
        return ReservationLog::where('reservation_id', $r->id)->where('status', 'no_show')->value('note');
    }

    public function test_BT01_tanpa_catatan_ditandai_tidak_datang_pukul_jam_check_out_esok_hari(): void
    {
        $r = $this->terkonfirmasi('2026-11-02', '2026-11-04');
        $this->assertSame('2026-11-03 12:00', ReservasiService::batasTidakDatang($r)->format('Y-m-d H:i'));

        // 3 Nov 11.59: belum ditandai, tetap tampil di Check-in dengan lencana tanggal datang
        Carbon::setTestNow('2026-11-03 11:59:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('confirmed', $r->fresh()->status);
        Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->set('saring', 'terlambat')->assertSee($r->reservation_code)->assertSee('Datang 2 Nov');

        // 3 Nov 12.00: tidak datang, uang muka hangus; log memakai tanggal dan jam batas sebenarnya
        Carbon::setTestNow('2026-11-03 12:00:00');
        $this->assertSame(1, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('no_show', $r->fresh()->status);
        $this->assertSame('Tamu tidak datang sampai 3 Nov 2026 pukul 12.00 WITA, uang muka hangus', $this->catatanNoShow($r));
        $this->get($r->fresh()->urlStatus())->assertOk()->assertSee('Tamu tidak datang sampai Selasa, 3 Nov 2026 pukul 12.00 WITA');
    }

    public function test_BT02_sebelum_batas_tetap_bisa_check_in_dan_malam_terlewat_ditagihkan(): void
    {
        $r = $this->terkonfirmasi('2026-11-02', '2026-11-04');
        $total = (float) $r->stayInvoice->total_amount;

        Carbon::setTestNow('2026-11-03 11:00:00');
        $this->reservasi->checkIn($r->fresh(), [], false, null, $this->akun('fo'));

        $r->refresh()->load('rooms');
        $this->assertSame('checked_in', $r->status);
        $this->assertSame('2026-11-02', $r->masuk()->toDateString());
        $this->assertSame(2, $r->rooms->first()->malam());
        $this->assertSame($total, (float) $r->stayInvoice->fresh()->total_amount);
    }

    public function test_BT03_batas_dengan_catatan_terlambat_tidak_berubah(): void
    {
        $r = $this->terkonfirmasi('2026-11-02', '2026-11-05');
        Carbon::setTestNow('2026-11-02 18:00:00');
        $this->reservasi->catatTerlambat($r, CarbonImmutable::parse('2026-11-03 20:00'), 'Pesawat ditunda', $this->akun('fo'));
        // Tamu umum dengan kabar: perkiraan tiba hanya catatan, ditahan sampai jam check-out tanggal keluar
        $this->assertSame('2026-11-05 12:00', ReservasiService::batasTidakDatang($r->fresh())->format('Y-m-d H:i'));

        Carbon::setTestNow('2026-11-04 12:00:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        Carbon::setTestNow('2026-11-05 11:59:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        Carbon::setTestNow('2026-11-05 12:00:00');
        $this->assertSame(1, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('Tamu datang terlambat tidak datang sampai 5 Nov 2026 pukul 12.00 WITA, uang muka hangus', $this->catatanNoShow($r));

        // Paling lambat jam check-out tanggal keluar
        $b = $this->terkonfirmasi('2026-11-02', '2026-11-04', '081299110033');
        Carbon::setTestNow('2026-11-02 18:00:00');
        $this->reservasi->catatTerlambat($b, CarbonImmutable::parse('2026-11-03 23:00'), null, $this->akun('fo'));
        $this->assertSame('2026-11-04 12:00', ReservasiService::batasTidakDatang($b->fresh())->format('Y-m-d H:i'));
    }

    public function test_BT04_walk_in_langsung_check_in_mengirim_selamat_datang_dan_membuka_panel_sukses(): void
    {
        Carbon::setTestNow('2026-11-06 15:00:00');
        Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)
            ->set('kamar', [(string) $this->kamar('104')->id])->set('nama', 'Agus Salim')->set('hp', '081277003344')
            ->set('diterima', '1.000.000')->call('simpan')->assertHasNoErrors()->assertRedirect(route('staf.check-in', ['sukses' => 'RSV-0001']));

        $r = Reservation::sole();
        $this->assertSame(['RSV-0001', 'checked_in'], [$r->reservation_code, $r->status]);
        Http::assertSent(fn (Request $q) => $q['target'] === '081277003344' && str_contains((string) $q['message'], 'selamat datang di Wisma Trans.')
            && str_contains((string) $q['message'], $r->urlPesanLaundry()));

        // Panel sukses yang sama dengan check-in biasa: tautan layanan tamu, kirim ke WhatsApp tamu, salin tautan
        Livewire::withQueryParams(['sukses' => 'RSV-0001'])->actingAs($this->akun('fo'))->test(CheckIn::class)
            ->assertSet('suksesId', $r->id)->assertSet('hpKode', '081277003344')
            ->assertSee('data-sukses-checkin', false)->assertSee('Check-in berhasil · RSV-0001')->assertSee('Kamar 104')
            ->assertSee('Tautan layanan tamu')->assertSee('Kirim ke WhatsApp tamu')->assertSee('Salin tautan')->assertDontSee('Cetak kartu')->assertSee('Selesai');
    }

    public function test_BT05_walk_in_tanpa_check_in_atau_gagal_tetap_ke_daftar_reservasi(): void
    {
        Carbon::setTestNow('2026-11-06 15:00:00');
        Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)
            ->set('kamar', [(string) $this->kamar('104')->id])->set('nama', 'Agus Salim')->set('hp', '081277003344')->set('langsungCheckIn', false)
            ->set('diterima', '1.000.000')->call('simpan')->assertHasNoErrors()->assertRedirect(route('staf.reservasi.detail', ['kode' => 'RSV-0001']));
        // Belum check-in: uang muka dibayar di kasir, lalu tautan halaman reservasi dan Pesan makanan dikirim ke WhatsApp tamu
        $r = Reservation::sole();
        $this->assertGreaterThan(0, $r->dpDibayar());
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $q) => $q['target'] === '081277003344'
            && str_contains((string) $q['message'], $r->urlStatus()) && str_contains((string) $q['message'], $r->urlPesanMakanan())
            && str_contains((string) $q['message'], 'Laundry dapat dipesan setelah check-in.'));

        // Reservasi yang belum check-in tidak membuka panel sukses
        Livewire::withQueryParams(['sukses' => 'RSV-0001'])->actingAs($this->akun('fo'))->test(CheckIn::class)
            ->assertSet('suksesId', null)->assertDontSee('data-sukses-checkin', false);
    }

    public function test_BT06_walk_in_dini_hari_boleh_tanggal_masuk_kemarin(): void
    {
        // Pukul 01.00: tanggal masuk bawaan kemarin, keterangan tampil, dan tamu bisa langsung check-in
        Carbon::setTestNow('2026-11-06 01:00:00');
        $this->assertSame('2026-11-05', ReservasiService::masukPalingAwalLangsung()->toDateString());
        Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)
            ->assertSet('masuk', '2026-11-05')->assertSet('keluar', '2026-11-06')
            ->assertSee('Kedatangan sebelum pukul 06.00 dihitung menginap mulai malam sebelumnya.')
            ->set('kamar', [(string) $this->kamar('104')->id])->set('nama', 'Agus Salim')->set('hp', '081277003344')
            ->set('diterima', '1.000.000')->call('simpan')->assertHasNoErrors()->assertRedirect(route('staf.check-in', ['sukses' => 'RSV-0001']));
        $r = Reservation::sole();
        $this->assertSame(['checked_in', '2026-11-05', '2026-11-06'], [$r->status, $r->masuk()->toDateString(), $r->keluar()->toDateString()]);

        // Dua hari lalu tetap ditolak
        Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)
            ->set('masuk', '2026-11-04')->set('keluar', '2026-11-06')->set('kamar', [(string) $this->kamar('105')->id])
            ->set('nama', 'Budi Santoso')->set('hp', '081277003355')
            ->call('simpan')->assertHasErrors(['masuk']);
    }

    public function test_BT07_walk_in_pukul_tujuh_tanggal_masuk_paling_cepat_hari_ini(): void
    {
        Carbon::setTestNow('2026-11-06 07:00:00');
        $this->assertSame('2026-11-06', ReservasiService::masukPalingAwalLangsung()->toDateString());
        Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)
            ->assertSet('masuk', '2026-11-06')->assertDontSee('data-masuk-dini-hari', false)
            ->set('masuk', '2026-11-05')->set('keluar', '2026-11-06')->set('kamar', [(string) $this->kamar('104')->id])
            ->set('nama', 'Agus Salim')->set('hp', '081277003344')
            ->call('simpan')->assertHasErrors(['masuk']);
        $this->assertSame(0, Reservation::count());

        // Layanan juga menolak
        try {
            $this->reservasi->buatLangsung(Customer::create(['full_name' => 'Agus Salim', 'phone' => '081277003344']), CarbonImmutable::parse('2026-11-05'),
                CarbonImmutable::parse('2026-11-06'), [$this->kamar('104')->id], $this->akun('fo'));
            $this->fail('Tanggal masuk kemarin seharusnya ditolak pukul 07.00.');
        } catch (ValidationException $e) {
            $this->assertSame('Tanggal check-in tidak boleh sebelum hari ini.', $e->errors()['tanggal'][0]);
        }
    }
}
