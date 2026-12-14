<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DaftarKamar;
use App\Livewire\Tamu\DetailKamar;
use App\Livewire\Tamu\PesanKamar;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Luas kamar per kamar (rooms.area_m2, database/sql/struktur.sql): rentang per tipe dan per jenis kasur
 * dari kamar aktif, tampil di katalog dan detail (tidak di halaman pesan); diisi Admin di Data Master > Kamar.
 */
class LuasKamarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
    }

    /** Luas mengikuti tabel pemilik (kode tipe + jenis kasur), seperti file SQL. */
    private function isiLuas(): void
    {
        $luas = ['STD' => ['twin_single' => 18, 'double' => 18, 'queen' => 20], 'VIP' => ['king' => 36]];
        foreach ($luas as $kode => $perKasur) {
            foreach ($perKasur as $kasur => $m2) {
                DB::table('rooms')->where('room_type_id', $this->tipe($kode)->id)->where('bed_type', $kasur)->update(['area_m2' => $m2]);
            }
        }
    }

    public function test_LK01_luas_teks_rentang_satu_angka_dan_kosong(): void
    {
        $this->assertNull($this->tipe('STD')->luasTeks());
        $this->isiLuas();

        $this->assertSame('18–20 m²', $this->tipe('STD')->luasTeks());
        $this->assertSame('36 m²', $this->tipe('VIP')->luasTeks());
        $this->assertNull($this->tipe('DLX')->luasTeks());
        $this->assertSame('20 m²', $this->tipe('STD')->luasKasur('queen'));
        $this->assertNull($this->tipe('STD')->luasKasur('king'));

        // Kamar nonaktif tidak dihitung; desimal tetap koma, tanpa ",0"
        $queen = Room::where('room_type_id', $this->tipe('STD')->id)->where('bed_type', 'queen')->pluck('id');
        DB::table('rooms')->whereIn('id', $queen)->update(['is_active' => 0]);
        $this->assertSame('18 m²', RoomType::find($this->tipe('STD')->id)->luasTeks());
        DB::table('rooms')->where('room_type_id', $this->tipe('VIP')->id)->limit(1)->update(['area_m2' => 22.5]);
        $this->assertSame('22,5–36 m²', RoomType::find($this->tipe('VIP')->id)->luasTeks());
        $this->assertSame('18', Room::formatLuas('18.0'));
    }

    public function test_LK02_katalog_dan_detail_menampilkan_luas_hanya_bila_ada(): void
    {
        $cari = ['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'];
        Livewire::withQueryParams($cari)->test(DaftarKamar::class)->assertDontSee('data-luas-kamar', false)->assertDontSee(' m²');
        Livewire::test(DetailKamar::class, ['kode' => 'std'])->assertDontSee('data-luas-kasur', false)->assertDontSee(' m²');

        $this->isiLuas();
        Livewire::withQueryParams($cari)->test(DaftarKamar::class)->assertSee('data-luas-kamar', false)->assertSee('18–20 m²')->assertSee('36 m²');
        Livewire::test(DetailKamar::class, ['kode' => 'std'])->assertSee('18–20 m²')
            ->assertSeeHtml('data-luas-kasur>20 m²');
    }

    public function test_LK04_halaman_pesan_tidak_menampilkan_luas_di_tambahan_per_kamar(): void
    {
        $this->isiLuas();
        $this->pastikanTamuMasuk();
        // Bagian "Tambahan per kamar" tampil bila ada layanan extra bed
        Service::create(['code' => 'EXB01', 'name' => 'Extra Bed', 'description' => 'Kasur tambahan.', 'category' => 'amenity', 'department' => 'housekeeping',
            'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        $q = ['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0', 'kasur' => 'double'];
        Livewire::withQueryParams($q)->test(PesanKamar::class, ['kode' => 'std'])
            ->assertSee('Standard Room · Double Bed')->assertDontSee('Double Bed · 18 m²')->assertDontSee(' m²');
    }

    public function test_LK03_admin_menyimpan_mengosongkan_dan_menolak_luas_di_luar_batas(): void
    {
        $this->actingAs($this->akun('admin'));
        $kamar = $this->kamar('101');
        $isi = ['room_number' => '101', 'room_type_id' => $kamar->room_type_id, 'floor' => 1, 'bed_type' => $kamar->bed_type];

        $this->putJson(route('staf.kamar.update', $kamar), $isi + ['area_m2' => '22,5'])->assertOk();
        $this->assertSame('22.5', $kamar->fresh()->area_m2);
        $this->get(route('staf.kamar.index'))->assertOk()->assertSee('22,5 m²');
        $this->get(route('staf.kamar.edit', $kamar))->assertOk()->assertSee('Luas (m²)')->assertSee('Termasuk kamar mandi');

        $this->putJson(route('staf.kamar.update', $kamar), $isi + ['area_m2' => ''])->assertOk();
        $this->assertNull($kamar->fresh()->area_m2);

        foreach (['0,5', '201', '22,3', 'luas'] as $salah) {
            $this->putJson(route('staf.kamar.update', $kamar), $isi + ['area_m2' => $salah])->assertUnprocessable()->assertJsonValidationErrors('area_m2');
        }
        $this->assertNull($kamar->fresh()->area_m2);
    }
}
