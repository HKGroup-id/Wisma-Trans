<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DetailKamar;
use App\Models\Facility;
use App\Models\RoomType;
use App\Models\Service;
use App\Services\Reservasi\TambahanKamar;
use App\Support\FasilitasKamar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Bagian "Fasilitas kamar" di halaman detail tipe kamar: satu kartu dengan kolom Di dalam kamar, Kamar mandi, dan
 * Sarapan & tambahan (FasilitasKamar::kolom), semua dari data fasilitas, keunggulan, luas, sarapan, dan layanan tambahan.
 */
class FasilitasKamarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        // Luas kamar Deluxe (rooms.area_m2); tipe lain tanpa luas, jadi tanpa baris Luas
        DB::table('rooms')->where('room_type_id', RoomType::where('code', 'DLX')->value('id'))->update(['area_m2' => 24]);
    }

    private function siapkanLayanan(bool $aktif = true): void
    {
        Service::create(['code' => Service::EXTRA_BED, 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping',
            'unit' => 'malam', 'price' => 100000, 'is_active' => $aktif]);
        Service::create(['code' => Service::SARAPAN_TAMBAHAN, 'name' => 'Sarapan Tambahan', 'category' => 'fnb', 'menu_group' => 'Paket',
            'department' => 'fnb', 'unit' => 'porsi', 'price' => 80000, 'is_active' => $aktif]);
    }

    /** @return array<string, list<string>> judul kolom => teks baris (beserta keterangan, dipisah " | ") */
    private function kolom(string $kode): array
    {
        $tipe = RoomType::with('facilities')->where('code', $kode)->first();

        return collect(FasilitasKamar::kolom($tipe, app(TambahanKamar::class)->layanan()))
            ->mapWithKeys(fn ($k) => [$k['judul'] => array_map(fn ($b) => implode(' | ', [$b['teks'], ...$b['ket']]), $k['baris'])])->all();
    }

    public function test_FK01_kamar_mandi_dan_keunggulan_benda_dipilah_di_satu_tempat(): void
    {
        foreach (['Kloset', 'Water Heater', 'air panas', 'Shower', 'WASTAFEL', 'Bathtub', 'Perlengkapan mandi', 'Handuk'] as $n) {
            $this->assertTrue(FasilitasKamar::kamarMandi($n), $n);
        }
        foreach (['AC', 'TV', 'WiFi', 'Kulkas mini', 'Ketel, kopi dan teh', 'Meja kerja'] as $n) {
            $this->assertFalse(FasilitasKamar::kamarMandi($n), $n);
        }
        // Sarapan, pilihan kasur, ukuran ruang, dan fasilitas kamar mandi bukan "benda" untuk kolom Di dalam kamar
        foreach (['Sarapan 2 orang', 'Sarapan hingga 4 orang', '3 pilihan kasur', 'Ruang lebih lega', 'Ruangan paling luas', 'Air panas'] as $k) {
            $this->assertFalse(FasilitasKamar::keunggulanBenda($k), $k);
        }
        $this->assertTrue(FasilitasKamar::keunggulanBenda('Kulkas mini'));
        $this->assertTrue(FasilitasKamar::keunggulanBenda('Ruang duduk'));
    }

    public function test_FK02_isi_dan_urutan_kolom_dari_data_fasilitas_keunggulan_luas_sarapan_dan_layanan(): void
    {
        $this->siapkanLayanan();

        // Fasilitas lengkap semua tipe (berkas SQL 2026-12-07): urutan tetap, Kulkas mini tidak dobel dengan keunggulan,
        // Water Heater menjadi "Air panas", Perlengkapan mandi berketerangan, luas terakhir
        $dlx = $this->kolom('DLX');
        $this->assertSame(['Di dalam kamar', 'Kamar mandi', 'Sarapan & tambahan'], array_keys($dlx));
        $this->assertSame(['AC', 'TV', 'WiFi gratis', 'Kulkas mini', 'Ketel, kopi dan teh', 'Meja kerja', 'Luas 24 m²'], $dlx['Di dalam kamar']);
        $this->assertSame(['Kloset', 'Air panas | Water heater', 'Shower', 'Perlengkapan mandi | Sabun, sampo, sikat dan pasta gigi', 'Handuk'], $dlx['Kamar mandi']);
        $this->assertSame(['Sarapan 2 orang | Setiap pagi di restoran', 'Extra bed bisa ditambah | +Rp100.000/malam | Sudah termasuk sarapan 1 orang',
            'Sarapan tambahan | +Rp80.000/orang'], $dlx['Sarapan & tambahan']);

        // Standard kini punya Water Heater; tipe tanpa luas tanpa baris Luas
        $std = $this->kolom('STD');
        $this->assertContains('Air panas | Water heater', $std['Kamar mandi']);
        $this->assertSame('Meja kerja', end($std['Di dalam kamar']));

        // VIP: Ruang duduk dari keunggulan menyusul setelah fasilitas berurutan, "Ruangan paling luas" tidak; Family: sarapan 4 orang
        $this->assertSame(['AC', 'TV', 'WiFi gratis', 'Kulkas mini', 'Ketel, kopi dan teh', 'Meja kerja', 'Ruang duduk'], $this->kolom('VIP')['Di dalam kamar']);
        $fam = $this->kolom('FAM');
        $this->assertSame('Sarapan 4 orang | Setiap pagi di restoran', $fam['Sarapan & tambahan'][0]);
        $this->assertNotContains('3 pilihan kasur', $fam['Di dalam kamar']);

        // Urutan tidak bergantung urutan data: fasilitas yang dipasang terbalik tetap tampil berurutan
        $tipe = RoomType::where('code', 'DLX')->first();
        $tipe->facilities()->detach();
        foreach (Facility::orderByDesc('id')->pluck('id') as $id) {
            $tipe->facilities()->attach($id);
        }
        $this->assertSame(['AC', 'TV', 'WiFi gratis', 'Kulkas mini', 'Ketel, kopi dan teh', 'Meja kerja', 'Luas 24 m²'], $this->kolom('DLX')['Di dalam kamar']);
        $this->assertSame('Kloset', $this->kolom('DLX')['Kamar mandi'][0]);
    }

    public function test_FK03_tanpa_kamar_mandi_dua_kolom_tanpa_layanan_hanya_sarapan_dan_tidak_dobel(): void
    {
        $this->siapkanLayanan(aktif: false);
        // Fasilitas bernama sama dengan keunggulan (beda huruf) tidak dobel; tanpa fasilitas kamar mandi kolomnya tidak tampil
        Facility::where('name', 'Kulkas mini')->update(['name' => 'KULKAS MINI']);
        $std = RoomType::where('code', 'STD')->first();
        $std->facilities()->sync(Facility::whereIn('name', ['AC', 'TV', 'KULKAS MINI'])->pluck('id'));

        $k = $this->kolom('STD');
        $this->assertSame(['Di dalam kamar', 'Sarapan & tambahan'], array_keys($k));
        $this->assertSame(1, count(array_filter($k['Di dalam kamar'], fn ($t) => Str::lower($t) === 'kulkas mini')));
        $this->assertSame(['Sarapan 2 orang | Setiap pagi di restoran'], $k['Sarapan & tambahan']);

        // Halaman: kartu dua kolom (tanpa lg:grid-cols-3)
        $html = Livewire::test(DetailKamar::class, ['kode' => 'std'])->html();
        $kartu = Str::before(Str::after($html, 'data-tentang-kamar'), '</section>');
        $this->assertSame(2, substr_count($kartu, 'data-kolom-fasilitas'));
        $this->assertStringNotContainsString('lg:grid-cols-3', $kartu);
        $this->assertStringNotContainsString('Kamar mandi', $kartu);
    }

    public function test_FK04_halaman_detail_menampilkan_kartu_fasilitas(): void
    {
        $this->siapkanLayanan();

        Livewire::test(DetailKamar::class, ['kode' => 'dlx'])
            ->assertSeeInOrder(['Fasilitas kamar', 'Yang tersedia di Deluxe Room, termasuk sarapan dan tambahan yang bisa dipesan.',
                'Di dalam kamar', 'AC', 'WiFi gratis', 'Kulkas mini', 'Luas 24 m²', 'Kamar mandi', 'Kloset', 'Air panas', 'Water heater',
                'Sarapan &amp; tambahan', 'Sarapan 2 orang', 'Setiap pagi di restoran', 'Extra bed bisa ditambah', '+Rp100.000/malam',
                'Sudah termasuk sarapan 1 orang', 'Sarapan tambahan', '+Rp80.000/orang', 'Yang perlu diketahui'], false)
            ->assertSeeHtml('data-fasilitas-kamar')->assertSeeHtml('lg:grid-cols-3')->assertDontSee('Water Heater')
            // Bagian lain tetap
            ->assertSee('data-info-kamar', false)->assertSee('Selama menginap')->assertSee('Lokasi');
    }
}
