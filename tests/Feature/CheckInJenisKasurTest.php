<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Services\Reservasi\ReservasiService;
use App\Support\Pelanggan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Pemilih kamar Check-in perorangan: jenis kasur pesanan = kasur kamar yang disisihkan saat memesan. Kamar Siap berkasur
 * sama di kelompok "Sesuai pesanan", kasur lain di "Jenis kasur berbeda" (boleh tanpa alasan, dicatat otomatis).
 */
class CheckInJenisKasurTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    /** Pesan Standard Twin Single untuk 2 dewasa, kamar disisihkan 105 (dijadikan Twin Single), Twin lain sedang terisi. */
    private function pesanTwin(string $status105): ReservationRoom
    {
        DB::table('rooms')->where('room_number', '105')->update(['bed_type' => 'twin_single', 'status' => $status105]);
        DB::table('rooms')->whereIn('room_number', ['101', '104', '110'])->update(['status' => 'occupied_clean']);
        $std = $this->tipe('STD')->id;
        $r = app(ReservasiService::class)->buatOnline(Pelanggan::dariIsian(['name' => 'Tamu Kasur', 'phone' => '081200000021'], null, 'hp'),
            CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-08'), [$std => 1], null, [], [$std => ['twin_single']],
            [$std => [['dewasa' => 2, 'anak' => 0]]]);
        $r->update(['status' => 'confirmed', 'dp_due_at' => null]);
        $baris = $r->rooms()->sole();
        $baris->update(['room_id' => $this->kamar('105')->id]);
        Carbon::setTestNow('2026-10-06 14:10:00');

        return $baris->fresh();
    }

    private function buka(ReservationRoom $baris)
    {
        return Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('open', $baris->reservation_id);
    }

    private function catatanKasur(Reservation $r)
    {
        return $r->logs()->where('note', 'like', '%berbeda dari pesanan%')->pluck('note');
    }

    public function test_K1_kamar_disisihkan_siap_terpilih_bawaan_tanpa_catatan_kasur_berbeda(): void
    {
        $baris = $this->pesanTwin('available');
        $this->buka($baris)
            ->assertSet('penempatan.'.$baris->id, (string) $this->kamar('105')->id)
            ->assertSee('Kamar 105 · Twin Single')
            ->assertSee('data-peringatan-kasur="sama"', false)
            ->call('simpan')->assertHasNoErrors();

        $this->assertSame('checked_in', $baris->fresh()->status);
        $this->assertCount(0, $this->catatanKasur($baris->reservation));
    }

    public function test_K2_kamar_disisihkan_kotor_dua_kelompok_sesuai_pesanan_dan_kasur_berbeda(): void
    {
        $baris = $this->pesanTwin('vacant_dirty');
        $t = $this->buka($baris);
        $pilihan = $t->viewData('pilihanKamar')[$baris->id];

        $this->assertSame('Sesuai pesanan (Twin Single)', $pilihan[$this->kamar('107')->id]['grup']);
        $this->assertSame('Jenis kasur berbeda', $pilihan[$this->kamar('108')->id]['grup']);
        $this->assertSame('peringatan', $pilihan[$this->kamar('108')->id]['nada']);
        $this->assertSame('Kamar 108 · Double Bed', $pilihan[$this->kamar('108')->id]['label']);
        // Kamar yang belum Siap tidak ditawarkan; kamar yang disisihkan tidak lagi terpilih, diganti usulan Twin yang Siap
        $this->assertArrayNotHasKey($this->kamar('105')->id, $pilihan);
        $t->assertSet('penempatan.'.$baris->id, (string) $this->kamar('107')->id)
            ->assertSee('Kamar 107 · Twin Single')->assertSee('Kamar 108 · Double Bed');
        // Kelompok "Sesuai pesanan" di atas
        $urutan = array_column(array_values($pilihan), 'grup');
        $this->assertSame('Sesuai pesanan (Twin Single)', $urutan[0]);
        $this->assertSame('Jenis kasur berbeda', end($urutan));
    }

    public function test_K3_pilih_kasur_berbeda_berhasil_tanpa_alasan_dan_dicatat(): void
    {
        $baris = $this->pesanTwin('vacant_dirty');
        $this->buka($baris)
            ->set('penempatan.'.$baris->id, (string) $this->kamar('108')->id)
            ->assertSee('data-peringatan-kasur="beda"', false)
            ->assertSee('Berbeda dari pesanan: Twin Single → <span', false)
            ->call('simpan')->assertHasNoErrors();

        $baris->refresh();
        $this->assertSame('checked_in', $baris->status);
        $this->assertSame('108', $baris->room->room_number);
        $this->assertSame(['Kamar 108 · Double Bed, berbeda dari pesanan (Twin Single)'], $this->catatanKasur($baris->reservation)->all());
    }

    public function test_K4_semua_twin_belum_siap_kelompok_atas_kosong_kasur_berbeda_tetap_bisa(): void
    {
        $baris = $this->pesanTwin('vacant_dirty');
        DB::table('rooms')->where('room_number', '107')->update(['status' => 'vacant_dirty']);
        $t = $this->buka($baris);
        $pilihan = $t->viewData('pilihanKamar')[$baris->id];

        $this->assertNotEmpty($pilihan);
        $this->assertSame(['Jenis kasur berbeda'], array_values(array_unique(array_column($pilihan, 'grup'))));
        $this->assertArrayHasKey($this->kamar('108')->id, $pilihan);
        $t->set('penempatan.'.$baris->id, (string) $this->kamar('108')->id)->call('simpan')->assertHasNoErrors();
        $this->assertSame('108', $baris->fresh()->room->room_number);
    }

    public function test_K5_kasur_berbeda_yang_tidak_muat_jumlah_tamu_ditolak(): void
    {
        $fam = $this->tipe('FAM')->id;
        $r = app(ReservasiService::class)->buatOnline(Pelanggan::dariIsian(['name' => 'Tamu Keluarga', 'phone' => '081200000022'], null, 'hp'),
            CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-08'), [$fam => 1], null, [], [$fam => ['twin_queen']],
            [$fam => [['dewasa' => 4, 'anak' => 0]]]);
        $r->update(['status' => 'confirmed', 'dp_due_at' => null]);
        $baris = $r->rooms()->sole();
        Carbon::setTestNow('2026-10-06 14:10:00');

        $this->buka($baris)
            ->set('penempatan.'.$baris->id, (string) $this->kamar('210')->id)
            ->call('simpan')
            ->assertHasErrors(['kamar.'.$baris->id])
            ->assertSee('Kamar 210 · King Bed hanya muat 3 orang (dewasa maks. 2), sedangkan kamar ini untuk 4 dewasa.');
        $this->assertSame('booked', $baris->fresh()->status);
        $this->assertCount(0, $this->catatanKasur($r));
    }
}
