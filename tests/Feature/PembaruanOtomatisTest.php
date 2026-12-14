<?php

namespace Tests\Feature;

use App\Livewire\Staf\Housekeeping\PembagianTugas;
use App\Livewire\Staf\Housekeeping\TugasSaya;
use App\Livewire\Staf\Kamar\RoomStatusBoard;
use App\Livewire\Staf\Keuangan\Nota;
use App\Livewire\Staf\Layanan\PapanPesanan;
use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\DaftarReservasi;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Livewire\Staf\Reservasi\ReservasiLangsung;
use App\Models\Customer;
use App\Models\User;
use App\Support\IntervalPantau;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Pembaruan otomatis seragam: config app.poll_interval (bawaan 10 detik) untuk wire:poll staf, denyut, dan Pesanan saya. */
class PembaruanOtomatisTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Carbon::setTestNow('2026-10-06 10:00:00');
    }

    public function test_interval_bersama_dan_nilai_tidak_sah(): void
    {
        $this->assertSame(['10s', 10000], [IntervalPantau::teks(), IntervalPantau::ms()]);
        config(['app.poll_interval' => '15s']);
        $this->assertSame(['15s', 15000], [IntervalPantau::teks(), IntervalPantau::ms()]);
        config(['app.poll_interval' => '2500ms']);
        $this->assertSame(2500, IntervalPantau::ms());
        foreach (['abc', '0s', '500ms', ''] as $salah) {
            config(['app.poll_interval' => $salah]);
            $this->assertSame('10s', IntervalPantau::teks());
        }
    }

    public function test_halaman_staf_pantauan_memakai_interval_bersama(): void
    {
        $halaman = [
            [RoomStatusBoard::class, 'fo'], [CheckIn::class, 'fo'], [TugasSaya::class, 'hk'], [PembagianTugas::class, 'manager'],
            [PapanPesanan::class, 'fnb'], [PengajuanInstansi::class, 'manager'], [DaftarReservasi::class, 'fo'], [Nota::class, 'manager'],
        ];
        foreach ($halaman as [$kelas, $akun]) {
            $html = Livewire::actingAs($this->akun($akun))->test($kelas)->html();
            $this->assertStringContainsString('wire:poll.10s', $html, $kelas);
            $this->assertStringContainsString('data-pantau-staf="10s"', $html, $kelas);
            $this->assertDoesNotMatchRegularExpression('/wire:poll\.(15|30|60)s/', $html, $kelas);
        }

        // Dashboard dan jeda denyut di layout ikut nilai yang sama
        $this->actingAs($this->akun('manager'))->get(route('staf.dashboard'))->assertOk()
            ->assertSee('wire:poll.10s', false)->assertSee('data-denyut-jeda="10000"', false);

        // Nilai diubah dari konfigurasi
        config(['app.poll_interval' => '20s']);
        $this->assertStringContainsString('wire:poll.20s', Livewire::actingAs($this->akun('fo'))->test(DaftarReservasi::class)->html());
    }

    public function test_polling_berhenti_saat_panel_terbuka_dan_tidak_ada_di_formulir(): void
    {
        // Papan Status: detail kamar terbuka, elemen polling dilepas
        $papan = Livewire::actingAs($this->akun('fo'))->test(RoomStatusBoard::class)->assertSeeHtml('data-pantau-staf="10s"');
        $papan->call('open', $this->kamar('101')->id)->assertDontSeeHtml('wire:poll.10s')->assertSeeHtml('data-pantau-staf="jeda"');
        $papan->call('close')->assertSeeHtml('wire:poll.10s');

        // Pembagian Tugas: usulan sedang ditinjau
        DB::table('rooms')->where('room_number', '105')->update(['status' => 'vacant_dirty']);
        Livewire::actingAs($this->akun('manager'))->test(PembagianTugas::class)->set('pratinjau', true)->assertDontSeeHtml('wire:poll.10s');

        // Halaman formulir tanpa polling
        Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)->assertDontSeeHtml('wire:poll');
    }

    public function test_pesanan_saya_dipantau_10_detik_hanya_bila_ada_pesanan_aktif(): void
    {
        $tamu = User::find(11);
        $c = Customer::firstOrCreate(['user_id' => $tamu->id], ['full_name' => $tamu->name, 'phone' => '081277003399', 'email' => $tamu->email]);

        // Tanpa pesanan aktif: pemantau tidak dipasang
        $this->actingAs($tamu)->get(route('pesanan'))->assertOk()->assertDontSee('data-pantau-status', false);
        $this->actingAs($tamu)->getJson(route('pesanan.versi-akun'))->assertOk()->assertJsonPath('aktif', false);

        // Reservasi terkonfirmasi (aktif): dipantau tiap 10 detik
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-PA1', 'customer_id' => $c->id, 'booking_channel' => 'online', 'status' => 'confirmed']);
        DB::table('reservation_rooms')->insert(['reservation_id' => $rsv, 'room_type_id' => 1, 'room_id' => $this->kamar('101')->id,
            'check_in_date' => '2026-10-10', 'check_out_date' => '2026-10-11', 'price_per_night' => 360000, 'status' => 'booked']);
        $this->actingAs($tamu)->get(route('pesanan'))->assertOk()
            ->assertSee('data-pantau-status', false)->assertSee('data-jeda="10000"', false);
        $this->actingAs($tamu)->getJson(route('pesanan.versi-akun'))->assertOk()->assertJsonPath('aktif', true);

        // Selesai menginap: tidak aktif lagi, pemantauan berhenti
        DB::table('reservations')->where('id', $rsv)->update(['status' => 'checked_out']);
        DB::table('reservation_rooms')->where('reservation_id', $rsv)->update(['status' => 'checked_out']);
        $this->actingAs($tamu)->get(route('pesanan'))->assertOk()->assertDontSee('data-pantau-status', false);
        $this->actingAs($tamu)->getJson(route('pesanan.versi-akun'))->assertOk()->assertJsonPath('aktif', false);
    }
}
