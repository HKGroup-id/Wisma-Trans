<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DaftarKamar;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Revisi dosen katalog kamar: badge tipe ("Paling hemat", "Terbaik kami", ...) dihapus, diganti satu penanda hijau
 * "Cocok untuk susunan tamu" yang hanya muncul setelah pencarian, untuk tipe TERMURAH yang memuat semua tamu dalam 1 kamar
 * dan masih tersedia; kartunya naik ke urutan pertama. Data contoh: STD 10 kamar, DLX 15, FAM 5, VIP 2; hari ini 6 Okt 2026.
 */
class PenandaCocokKamarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
    }

    /** Satu reservasi terkonfirmasi berisi $jumlah baris kamar tipe tertentu (menahan kamar). */
    private function pesanan(string $tipe, int $jumlah): void
    {
        $pelanggan = DB::table('customers')->insertGetId(['full_name' => 'Tamu Penuh', 'phone' => '081200000'.random_int(100, 999)]);
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-P'.random_int(100, 999), 'customer_id' => $pelanggan, 'booking_channel' => 'online', 'status' => 'confirmed']);
        for ($i = 0; $i < $jumlah; $i++) {
            DB::table('reservation_rooms')->insert(['reservation_id' => $rsv, 'room_type_id' => $this->tipe($tipe)->id, 'check_in_date' => '2026-10-10',
                'check_out_date' => '2026-10-12', 'price_per_night' => $this->tipe($tipe)->base_price, 'status' => 'booked']);
        }
    }

    private function cari(string $tamu)
    {
        return Livewire::test(DaftarKamar::class)->call('cek', '2026-10-10', '2026-10-12', $tamu);
    }

    public function test_PC01_tanpa_pencarian_tidak_ada_penanda_dan_badge_tipe_lama(): void
    {
        Livewire::test(DaftarKamar::class)
            ->assertViewHas('penanda', null)
            ->assertViewHas('tipe', fn ($t) => $t->pluck('code')->all() === ['STD', 'DLX', 'FAM', 'VIP'])
            ->assertDontSee('data-penanda-cocok', false)->assertDontSee('data-cocok-susunan', false)->assertDontSee('✓ Cocok untuk')
            ->assertDontSee('data-badge-tipe', false)
            ->assertDontSee('Paling hemat')->assertDontSee('Lebih lega')->assertDontSee('Pilihan keluarga')->assertDontSee('Terbaik kami');
    }

    public function test_PC02_empat_dewasa_penanda_di_family_kartunya_pertama(): void
    {
        $lw = $this->cari('4-0')
            ->assertViewHas('tipe', fn ($t) => $t->first()->code === 'FAM')
            ->assertSee('✓ Cocok untuk 4 dewasa dalam 1 kamar')
            ->assertSeeHtmlInOrder(['data-tipe-kamar="FAM"', 'data-cocok-susunan', 'data-penanda-cocok'])
            ->assertSee('bg-[#1F9D36]', false)->assertSee('border-2 border-[#1F9D36]', false);
        $this->assertSame($this->tipe('FAM')->id, $lw->viewData('penanda')['id']);
        // Hanya satu kartu yang diberi penanda
        $this->assertSame(1, substr_count($lw->html(), 'data-penanda-cocok'));

        // Dengan anak: angka mengikuti pencarian
        $this->cari('4-2')->assertSee('✓ Cocok untuk 4 dewasa, 2 anak dalam 1 kamar');
    }

    public function test_PC03_dua_dewasa_semua_cocok_penanda_hanya_di_tipe_termurah(): void
    {
        $lw = $this->cari('2-0')->assertSee('✓ Cocok untuk 2 dewasa dalam 1 kamar');
        $this->assertSame($this->tipe('STD')->id, $lw->viewData('penanda')['id']);
        $this->assertSame(['STD', 'DLX', 'FAM', 'VIP'], $lw->viewData('tipe')->pluck('code')->all());
        $this->assertSame(1, substr_count($lw->html(), 'data-penanda-cocok'));
    }

    public function test_PC04_tipe_cocok_tetapi_penuh_tidak_diberi_penanda(): void
    {
        // Semua Standard penuh di tanggal itu: penanda pindah ke tipe termurah berikutnya yang masih tersedia
        $this->pesanan('STD', 10);
        $lw = $this->cari('2-0');
        $this->assertSame($this->tipe('DLX')->id, $lw->viewData('penanda')['id']);
        $this->assertSame('DLX', $lw->viewData('tipe')->first()->code);

        // Family penuh: 4 dewasa tidak muat di tipe lain yang tersedia, jadi tidak ada penanda
        $this->pesanan('FAM', 5);
        $this->cari('4-0')->assertViewHas('penanda', null)->assertDontSee('data-penanda-cocok', false);
    }

    public function test_PC05_rombongan_tidak_muat_satu_kamar_tanpa_penanda(): void
    {
        $this->cari('4-0_4-0_2-0')->assertViewHas('penanda', null)->assertDontSee('data-penanda-cocok', false)->assertDontSee('✓ Cocok untuk');
    }

    public function test_PC06_perlu_extra_bed_ditulis_di_penanda(): void
    {
        Service::create(['code' => Service::EXTRA_BED, 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        // Standard (termurah) memuat 3 dewasa hanya dengan extra bed
        $lw = $this->cari('3-0');
        $penanda = $lw->viewData('penanda');
        $this->assertSame($this->tipe('STD')->id, $penanda['id']);
        $this->assertTrue($penanda['extra']);
        $lw->assertSee('✓ Cocok untuk 3 dewasa dalam 1 kamar (dengan extra bed)');
    }
}
