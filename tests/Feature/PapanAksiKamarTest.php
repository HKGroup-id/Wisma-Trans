<?php

namespace Tests\Feature;

use App\Enums\RoomStatus;
use App\Livewire\Staf\Kamar\RoomStatusBoard;
use App\Models\Customer;
use App\Models\HousekeepingTask;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Papan Status Kamar sebagai pemantauan: tanpa pengubahan status bebas. Aksi yang tersisa hanya "Minta dibersihkan"
 * (Terisi → Terisi perlu dibersihkan) dan "Tandai perlu dibersihkan ulang" (HK, alasan wajib), keduanya membuat tugas.
 */
class PapanAksiKamarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Http::fake();
        config(['services.fonnte.token' => null]);
    }

    private function papan(string $akun)
    {
        return Livewire::actingAs($this->akun($akun))->test(RoomStatusBoard::class);
    }

    public function test_PA01_fo_tidak_bisa_mengubah_siap_menjadi_terisi_atau_terisi_menjadi_kosong_kotor(): void
    {
        $papan = $this->papan('fo')->call('open', $this->kamar('101')->id)->assertDontSeeHtml('wire:submit="save"');
        $this->assertFalse(method_exists(RoomStatusBoard::class, 'save'));
        $this->assertSame([], RoomStatus::Available->allowedTransitions()['occupied_clean']);
        $this->assertSame([], RoomStatus::OccupiedClean->allowedTransitions()['vacant_dirty']);
        $this->assertNotContains(RoomStatus::OccupiedClean, RoomStatus::Available->transitionsFor(['front_office', 'housekeeping']));
        $this->assertNotContains(RoomStatus::VacantDirty, RoomStatus::OccupiedClean->transitionsFor(['front_office', 'housekeeping']));
        // Proses sistem tetap memakai tabel
        $this->assertTrue(RoomStatus::Available->canTransitionTo(RoomStatus::OccupiedClean));
        $this->assertTrue(RoomStatus::OccupiedDirty->canTransitionTo(RoomStatus::VacantDirty));

        // Terisi: tombol Buka check-out (FO) dan Minta dibersihkan; tidak ada pilihan status
        $papan->call('open', $this->kamar('204')->id)->assertSee('data-aksi="minta-dibersihkan"', false);
    }

    public function test_PA02_check_in_tetap_mengubah_status_kamar(): void
    {
        $r = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Andi Wijaya', 'phone' => '081322003344']),
            CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-07'), [$this->kamar('101')->id], $this->akun('fo'));
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        app(ReservasiService::class)->checkIn($r, [], false, null, $this->akun('fo'));
        $this->assertSame(RoomStatus::OccupiedClean, $this->kamar('101')->status);
        $this->assertStringStartsWith('Check-in', $this->kamar('101')->statusLogs()->latest('id')->first()->note);

        // Detail kamar terisi: tamu, tanggal keluar, dan tombol Buka check-out
        $this->papan('fo')->call('open', $this->kamar('101')->id)
            ->assertSee('Andi Wijaya')->assertSee('data-aksi="check-out"', false)
            ->assertSee('href="'.e(route('staf.check-out.proses', ['kode' => $r->reservation_code])).'"', false);
    }

    public function test_PA03_minta_dibersihkan_membuat_tugas_housekeeping(): void
    {
        $this->papan('fo')->call('open', $this->kamar('204')->id)->call('mintaDibersihkan')->assertHasNoErrors()->assertDispatched('toast');
        $kamar = $this->kamar('204');
        $this->assertSame(RoomStatus::OccupiedDirty, $kamar->status);
        $this->assertSame('Tamu minta kamar dibersihkan', $kamar->statusLogs()->latest('id')->first()->note);
        $tugas = HousekeepingTask::with('assignees')->where('room_id', $kamar->id)->whereDate('task_date', today())->first();
        $this->assertNotNull($tugas);
        $this->assertSame(['assigned', 1], [$tugas->status, $tugas->assignees->count()]);

        // Bukan kamar Terisi: ditolak
        $this->papan('fo')->call('open', $this->kamar('101')->id)->call('mintaDibersihkan')->assertHasErrors('aksi');
    }

    public function test_PA04_tandai_dibersihkan_ulang_wajib_alasan_dan_tercatat(): void
    {
        $papan = $this->papan('hk')->call('open', $this->kamar('101')->id)->assertSee('data-aksi="bersihkan-ulang"', false)->assertSee('data-aksi="lapor"', false)
            ->set('bukaUlang', true)->call('bersihkanUlang')->assertHasErrors(['alasanUlang' => 'required']);
        $this->assertSame(RoomStatus::Available, $this->kamar('101')->status);

        $papan->set('alasanUlang', 'Kamar lama tidak dipakai, berdebu')->call('bersihkanUlang')->assertHasNoErrors();
        $kamar = $this->kamar('101');
        $this->assertSame(RoomStatus::VacantDirty, $kamar->status);
        $this->assertSame('Perlu dibersihkan ulang: Kamar lama tidak dipakai, berdebu', $kamar->statusLogs()->latest('id')->first()->note);
        $this->assertTrue(HousekeepingTask::where('room_id', $kamar->id)->whereDate('task_date', today())->exists());

        // FO tidak punya aksi ini
        $this->papan('fo')->call('open', $this->kamar('102')->id)->assertDontSee('data-aksi="bersihkan-ulang"', false)
            ->set('alasanUlang', 'Coba')->call('bersihkanUlang')->assertForbidden();
        // Lapor kerusakan membuka formulir dengan kamar terisi
        $this->actingAs($this->akun('hk'))->get(route('staf.maintenance.lapor', ['kamar' => $this->kamar('101')->id]))->assertOk()
            ->assertSee('room_id: \''.$this->kamar('101')->id.'\'', false);
    }
}
