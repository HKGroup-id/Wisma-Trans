<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Tamu datang terlambat: FO mencatat perkiraan tiba; tamu umum ditahan sampai jam check-out tanggal keluar (perkiraan tiba
 * hanya catatan, ReservasiService::batasTidakDatang). Reservasi acuan: walk-in kamar 104, 30 Okt – 1 Nov 2026 (2 malam).
 */
class DatangTerlambatTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private ReservasiService $reservasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        $this->reservasi = app(ReservasiService::class);
    }

    private function pesan(): Reservation
    {
        Carbon::setTestNow('2026-10-30 10:00:00');
        $tamu = Customer::firstOrCreate(['phone' => '081277003355'], ['full_name' => 'Rudi Hartono', 'is_active' => true]);

        return $this->reservasi->buatLangsung($tamu, CarbonImmutable::parse('2026-10-30'), CarbonImmutable::parse('2026-11-01'),
            [$this->kamar('104')->id], $this->akun('fo'));
    }

    private function terlambat(Reservation $r, string $tiba, ?string $catatan = null): void
    {
        $this->reservasi->catatTerlambat($r, CarbonImmutable::parse($tiba), $catatan, $this->akun('fo'));
    }

    private function galat(callable $f, string $pesan): void
    {
        try {
            $f();
            $this->fail('Seharusnya ditolak: '.$pesan);
        } catch (ValidationException $e) {
            $this->assertContains($pesan, collect($e->errors())->flatten()->all());
        }
    }

    public function test_T01_tanpa_catatan_tidak_datang_setelah_hari_kedatangan(): void
    {
        $r = $this->pesan();

        Carbon::setTestNow('2026-10-31 12:01:00');
        $this->assertSame(1, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('no_show', $r->fresh()->status);
    }

    public function test_T02_dengan_catatan_ditunggu_lalu_check_in_tagihan_tetap_2_malam(): void
    {
        $r = $this->pesan();
        $total = (float) $r->stayInvoice->total_amount;
        Carbon::setTestNow('2026-10-30 18:00:00');
        $this->terlambat($r, '2026-10-31 20:00', 'Pesawat ditunda, tiba besok malam');

        $this->assertDatabaseHas('reservation_logs', ['reservation_id' => $r->id, 'event_type' => 'status_change', 'status' => 'confirmed',
            'note' => 'Datang terlambat: 2026-10-31 20:00 · Pesawat ditunda, tiba besok malam']);
        $this->assertSame('2026-11-01 12:00', ReservasiService::batasTidakDatang($r->fresh())->format('Y-m-d H:i'));

        Carbon::setTestNow('2026-10-31 12:01:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('confirmed', $r->fresh()->status);

        Carbon::setTestNow('2026-10-31 20:00:00');
        $this->assertSame('Malam 30 Okt tetap ditagihkan karena kamar ditahan untuk tamu (ditahan sampai Minggu, 1 Nov 2026 pukul 12.00 WITA).', ReservasiService::teksMalamDitahan($r->fresh()));
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        $this->reservasi->checkIn($r->fresh(), [], false, null, $this->akun('fo'));

        $r->refresh()->load('rooms');
        $this->assertSame('checked_in', $r->status);
        // Tanggal menginap tidak berubah, malam 30 Okt tetap ditagihkan
        $this->assertSame('2026-10-30', $r->masuk()->toDateString());
        $this->assertSame('2026-11-01', $r->keluar()->toDateString());
        $this->assertSame(2, $r->rooms->first()->malam());
        $this->assertSame($total, (float) $r->stayInvoice->fresh()->total_amount);
        $this->assertStringContainsString('2 malam', $r->stayInvoice->items()->first()->description);
    }

    public function test_T03_perkiraan_tiba_pada_atau_setelah_tanggal_keluar_ditolak(): void
    {
        $r = $this->pesan();
        $pesan = 'Perkiraan tiba harus sebelum tanggal keluar (1 November 2026), minimal 1 malam tersisa.';

        $this->galat(fn () => $this->terlambat($r, '2026-11-02 09:00'), $pesan);
        $this->galat(fn () => $this->terlambat($r, '2026-11-01 08:00'), $pesan);
        $this->galat(fn () => $this->terlambat($r, '2026-10-29 20:00'), 'Perkiraan tiba tidak boleh sebelum tanggal masuk, 30 Oktober 2026.');
        $this->assertNull($r->fresh()->datangTerlambat());
    }

    public function test_T04_log_terbaru_dipakai_dan_batas_tidak_melewati_tanggal_keluar(): void
    {
        $r = $this->pesan();
        $this->terlambat($r, '2026-10-30 22:00');
        Carbon::setTestNow('2026-10-30 21:00:00');
        $this->terlambat($r, '2026-10-31 23:30', 'Bus mogok');

        $t = $r->fresh()->datangTerlambat();
        $this->assertSame('2026-10-31 23:30', $t['tiba']->format('Y-m-d H:i'));
        $this->assertSame('Bus mogok', $t['catatan']);
        // Tamu umum dengan kabar: jam check-out tanggal keluar (1 Nov 12.00)
        $this->assertSame('2026-11-01 12:00', ReservasiService::batasTidakDatang($r->fresh())->format('Y-m-d H:i'));

        Carbon::setTestNow('2026-11-01 12:00:00');
        $this->assertSame(1, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('no_show', $r->fresh()->status);
    }

    public function test_T05_kamar_ditahan_tidak_dijual_selama_masa_tunggu(): void
    {
        $r = $this->pesan();
        $this->terlambat($r, '2026-10-31 20:00');

        Carbon::setTestNow('2026-10-31 13:00:00');
        $bebas = app(KetersediaanKamar::class)->kamarBebas(CarbonImmutable::parse('2026-10-31'), CarbonImmutable::parse('2026-11-01'));
        $this->assertNotContains($this->kamar('104')->id, $bebas->pluck('id')->all());
    }

    public function test_T06_halaman_check_in_daftar_dan_status_tamu(): void
    {
        $r = $this->pesan();
        $this->actingAs($this->akun('fo'));

        Livewire::test(CheckIn::class)
            ->call('mulaiTerlambat', $r->id)
            ->set('tibaTanggal', '2026-10-31')->set('tibaJam', '20:00')->set('catatanTerlambat', 'Pesawat ditunda')
            ->call('simpanTerlambat')
            ->assertHasNoErrors()
            ->assertSee('Datang terlambat · perkiraan Sabtu 20.00')
            ->assertSee('Tamu datang terlambat');

        $this->assertSame('2026-10-31 20:00', $r->fresh()->datangTerlambat()['tiba']->format('Y-m-d H:i'));

        // Daftar Reservasi: perkiraan baru menggantikan yang lama; tanggal setelah keluar ditolak
        Livewire::test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->assertSee('Tamu datang terlambat')
            ->call('mulai', 'terlambat')
            ->assertSet('tibaTanggal', '2026-10-31')->assertSet('tibaJam', '20:00')
            ->set('tibaTanggal', '2026-11-01')->set('tibaJam', '09:00')
            ->call('simpanTerlambat')
            ->assertHasErrors('tiba')
            ->set('tibaTanggal', '2026-10-31')->set('tibaJam', '21:30')
            ->call('simpanTerlambat')
            ->assertHasNoErrors();
        $this->assertSame('2026-10-31 21:30', $r->fresh()->datangTerlambat()['tiba']->format('Y-m-d H:i'));

        $this->sebagaiTamu()->get($r->fresh()->urlStatus())->assertOk()
            ->assertSee('Kami mencatat Anda akan tiba Sabtu, 31 Okt sekitar pukul 21.30. Kamar tetap kami tahan sampai Minggu, 1 Nov 2026 pukul 12.00 WITA.');
    }
}
