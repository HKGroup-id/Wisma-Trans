<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DaftarKamar;
use App\Models\RoomType;
use App\Models\Service;
use App\Services\Reservasi\TambahanKamar;
use App\Support\PencarianInap;
use App\Support\PilihanKamar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Keputusan pemilik: daya tampung dihitung dari TOTAL orang per kamar. Slot dewasa boleh diisi anak, slot anak tidak boleh
 * diisi dewasa, minimal 1 dewasa per kamar (anak maks = total - 1). Sarapan termasuk = dewasa maks jenis kasur.
 */
class KapasitasTotalOrangTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
    }

    private function extraBed(): void
    {
        Service::create(['code' => Service::EXTRA_BED, 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
    }

    private function cari(string $tamu)
    {
        return Livewire::test(DaftarKamar::class)->call('cek', '2026-10-10', '2026-10-12', $tamu);
    }

    public function test_KT01_tabel_kapasitas_dan_sarapan_per_jenis_kasur(): void
    {
        foreach (['STD' => ['twin_single', 'double', 'queen'], 'DLX' => ['twin_double', 'king'], 'VIP' => ['king']] as $kode => $kasur) {
            foreach ($kasur as $k) {
                $this->assertSame(['dewasa' => 2, 'anak' => 2, 'total' => 3], $this->tipe($kode)->kapasitasKasur($k), "{$kode} {$k}");
                $this->assertSame(2, $this->tipe($kode)->sarapan($k));
            }
        }
        $fam = $this->tipe('FAM');
        $this->assertSame(['dewasa' => 2, 'anak' => 2, 'total' => 3], $fam->kapasitasKasur('king'));
        $this->assertSame(['dewasa' => 3, 'anak' => 2, 'total' => 3], $fam->kapasitasKasur('triple_single'));
        $this->assertSame(['dewasa' => 4, 'anak' => 5, 'total' => 6], $fam->kapasitasKasur('twin_queen'));
        $this->assertSame([2, 3, 4], [$fam->sarapan('king'), $fam->sarapan('triple_single'), $fam->sarapan('twin_queen')]);

        $this->assertSame('3 orang (dewasa maks. 2)', $this->tipe('STD')->teksKapasitas('double'));
        $this->assertSame('Maks. 6 orang (dewasa maks. 4)', PilihanKamar::teksMaks($fam, 'twin_queen'));
        $this->assertSame(['dewasa' => 4, 'anak' => 2], RoomType::batasPencarian());
    }

    public function test_KT02_standard_semua_kasur_aturan_total_orang(): void
    {
        $std = $this->tipe('STD');
        foreach (['twin_single', 'double', 'queen'] as $k) {
            foreach ([[2, 1], [1, 2], [2, 0], [1, 1]] as [$d, $a]) {
                $this->assertTrue($std->muatKasur($k, $d, $a), "{$k} {$d}D+{$a}A");
                $this->assertSame(0, $std->extraPerlu($k, $d, $a));
            }
            $this->assertFalse($std->muatKasur($k, 3, 0));
            $this->assertTrue($std->muatKasur($k, 3, 0, 1));
            foreach ([[2, 2], [1, 3]] as [$d, $a]) {
                $this->assertFalse($std->muatKasur($k, $d, $a), "{$k} {$d}D+{$a}A tanpa extra");
                $this->assertTrue($std->muatKasur($k, $d, $a, 1), "{$k} {$d}D+{$a}A dengan extra");
                $this->assertSame(1, $std->extraPerlu($k, $d, $a));
            }
            $this->assertFalse($std->muatKasur($k, 3, 2, 1));
            $this->assertSame(2, $std->extraPerlu($k, 3, 2));
            // Tanpa dewasa ditolak, extra bed tidak menolong
            $this->assertFalse($std->muatKasur($k, 0, 2, 1));
            $this->assertNull($std->extraPerlu($k, 0, 2));
            $this->assertSame(RoomType::TIDAK_MUAT, $std->kecocokan($k, 0, 2, 1));
        }
        $this->assertSame(RoomType::MUAT_EXTRA, $std->kecocokan('double', 2, 2, 1));
        $this->assertSame(RoomType::TIDAK_MUAT, $std->kecocokan('double', 2, 2, 0));
    }

    public function test_KT03_family_triple_single_king_dan_twin_queen(): void
    {
        $fam = $this->tipe('FAM');
        foreach ([[3, 0], [2, 1], [1, 2]] as [$d, $a]) {
            $this->assertTrue($fam->muatKasur('triple_single', $d, $a), "Triple {$d}D+{$a}A");
        }
        $this->assertSame(3, TambahanKamar::hitungSarapan($fam, 'triple_single', 3, 0, 0)['termasuk']);

        $this->assertTrue($fam->muatKasur('king', 1, 2));
        $this->assertFalse($fam->muatKasur('king', 2, 2));
        $this->assertSame(2, TambahanKamar::hitungSarapan($fam, 'king', 1, 2, 0)['termasuk']);
        $this->assertSame(2, TambahanKamar::jumlahSarapan($fam, 0, 0, 'king'));

        foreach ([[4, 2], [2, 4], [1, 5]] as [$d, $a]) {
            $this->assertTrue($fam->muatKasur('twin_queen', $d, $a), "Twin Queen {$d}D+{$a}A");
        }
        $this->assertFalse($fam->muatKasur('twin_queen', 5, 0));
        $this->assertTrue($fam->muatKasur('twin_queen', 5, 0, 1));
        $this->assertSame(4, TambahanKamar::hitungSarapan($fam, 'twin_queen', 4, 2, 0)['termasuk']);
    }

    public function test_KT04_sarapan_tambahan_maks_mengikuti_total_orang(): void
    {
        // Standard 1 dewasa + 2 anak tanpa extra bed: 3 orang, 2 sudah termasuk sarapan, sarapan tambahan maks 1
        $h = TambahanKamar::hitungSarapan($this->tipe('STD'), 'double', 1, 2, 0);
        $this->assertSame([3, 2, 1, false], [$h['orang'], $h['termasuk'], $h['maks'], $h['wajib']]);
        // 2 dewasa + 2 anak: extra bed wajib (melebihi total 3); dengan extra bed semua 4 orang termasuk sarapan
        $this->assertTrue(TambahanKamar::hitungSarapan($this->tipe('STD'), 'double', 2, 2, 0)['wajib']);
        $this->assertSame(1, TambahanKamar::hitungSarapan($this->tipe('STD'), 'double', 2, 2, 1)['maks']);
        // Family King 1 dewasa + 2 anak: 2 termasuk, tambahan maks 1 (bukan 0 seperti saat sarapan Family 4)
        $this->assertSame(1, TambahanKamar::hitungSarapan($this->tipe('FAM'), 'king', 1, 2, 0)['maks']);
    }

    public function test_KT05_pencarian_satu_kamar_empat_dewasa_dua_anak_hanya_family_twin_queen(): void
    {
        $lw = $this->cari('4-2')->assertSee('✓ Cocok untuk 4 dewasa, 2 anak dalam 1 kamar');
        $this->assertSame($this->tipe('FAM')->id, $lw->viewData('penanda')['id']);
        $fam = $lw->viewData('tipe')->firstWhere('code', 'FAM');
        $cocok = collect($fam->barisKasur)->pluck('cocok', 'kode')->all();
        $this->assertSame(RoomType::MUAT, $cocok['twin_queen']);
        $this->assertSame(RoomType::TIDAK_MUAT, $cocok['king']);
        $this->assertSame(RoomType::TIDAK_MUAT, $cocok['triple_single']);
        foreach (['STD', 'DLX', 'VIP'] as $kode) {
            $this->assertSame(RoomType::TIDAK_MUAT, $lw->viewData('tipe')->firstWhere('code', $kode)->cocok);
        }

        // Twin Queen (211, 214) habis pada tanggal itu: tanpa penanda, Isi otomatis termurah memberi beberapa kamar
        $pelanggan = DB::table('customers')->insertGetId(['full_name' => 'Tamu Penuh', 'phone' => '081200000777']);
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-TQ1', 'customer_id' => $pelanggan, 'booking_channel' => 'online', 'status' => 'confirmed']);
        foreach (['211', '214'] as $no) {
            DB::table('reservation_rooms')->insert(['reservation_id' => $rsv, 'room_type_id' => $this->tipe('FAM')->id, 'room_id' => $this->kamar($no)->id,
                'check_in_date' => '2026-10-10', 'check_out_date' => '2026-10-12', 'price_per_night' => 550000, 'status' => 'booked']);
        }
        $lw = $this->cari('4-2')->assertViewHas('penanda', null)->assertDontSee('data-penanda-cocok', false)->call('isiOtomatis');
        $kamar = collect(PilihanKamar::baca($lw->get('pilih')));
        $this->assertGreaterThan(1, $kamar->sum('jumlah'));
        $this->assertFalse($kamar->contains('kasur', 'twin_queen'));
    }

    public function test_KT06_penanda_cocok_untuk_susunan_dengan_anak(): void
    {
        $lw = $this->cari('1-2')->assertSee('✓ Cocok untuk 1 dewasa, 2 anak dalam 1 kamar');
        $this->assertSame($this->tipe('STD')->id, $lw->viewData('penanda')['id']);
        $this->assertFalse($lw->viewData('penanda')['extra']);

        $this->extraBed();
        $lw = $this->cari('3-2')->assertSee('✓ Cocok untuk 3 dewasa, 2 anak dalam 1 kamar');
        $this->assertSame($this->tipe('FAM')->id, $lw->viewData('penanda')['id']);

        $lw = $this->cari('2-2')->assertSee('✓ Cocok untuk 2 dewasa, 2 anak dalam 1 kamar (dengan extra bed)');
        $this->assertSame($this->tipe('STD')->id, $lw->viewData('penanda')['id']);
    }

    public function test_KT07_panel_pencarian_dewasa_sampai_empat_anak_sampai_dua(): void
    {
        Livewire::test(DaftarKamar::class)->assertViewHas('batasTamu', ['dewasa' => 4, 'anak' => 2]);
        $this->assertSame([['dewasa' => 1, 'anak' => 2]], PencarianInap::susunan('1-2'));
        // Cek Ketersediaan memangkas per kamar (tangkapan layar pemilik: ?tamu=1-3_2-3_3-3_4-3)
        $this->assertSame([['dewasa' => 1, 'anak' => 2], ['dewasa' => 4, 'anak' => 2]], PencarianInap::susunan('1-5_6-3', RoomType::batasPencarian()));
        Livewire::test(DaftarKamar::class)->call('cek', '2026-10-10', '2026-10-12', '1-3_2-3_3-3_4-3')->assertSet('tamu', '1-2_2-2_3-2_4-2');
        // Halaman pemesan tidak dipangkas: pembagian otomatis bisa 2 dewasa + 4 anak di Family Twin Queen
        $this->assertSame([['dewasa' => 2, 'anak' => 4]], PencarianInap::susunan('2-4'));
        // Skrip Alpine panel beranda memakai batas yang sama
        $this->get('/')->assertOk()->assertSee((string) Js::from(['dewasa' => 4, 'anak' => 2]), false);
    }
}
