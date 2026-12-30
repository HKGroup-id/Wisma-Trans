<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DaftarKamar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Katalog kamar tamu: semua kartu tipe tampil sama (tanpa gaya khusus VIP, tanpa bingkai di dalam foto), satu-satunya
 * penanda visual kartu "Cocok untuk …". Kartu tidak muat/habis tidak diredupkan; penandanya teks (lencana, tombol, kasur tercoret).
 */
class KartuKatalogSeragamTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
    }

    private function kartu(string $html, string $kode): string
    {
        $this->assertSame(1, preg_match('/<article[^>]*data-tipe-kamar="'.$kode.'".*?<\/article>/s', $html, $m), "Kartu {$kode}");

        return $m[0];
    }

    private function cari(string $tamu): string
    {
        return Livewire::test(DaftarKamar::class)->call('cek', '2026-10-10', '2026-10-12', $tamu)->html();
    }

    public function test_KS01_kartu_vip_tanpa_gaya_khusus_dan_penanda_cocok_tetap(): void
    {
        $html = Livewire::test(DaftarKamar::class)->html();
        $vip = $this->kartu($html, 'VIP');
        $this->assertStringNotContainsString('bg-sand-300', $vip);
        $this->assertStringNotContainsString('border-sand-300', $vip);
        $this->assertStringContainsString('border border-cream-300', $vip);
        // Bingkai hiasan di dalam foto galeri sudah tidak ada
        $this->assertStringNotContainsString('inset-2.5 border', $vip);

        // Kartu penanda cocok tetap bergaris biru tebal
        $html = $this->cari('2-0');
        $this->assertStringContainsString('border-2 border-[#1F9D36]', $this->kartu($html, 'STD'));
        $this->assertStringNotContainsString('border-2 border-[#1F9D36]', $this->kartu($html, 'VIP'));
    }

    public function test_KS02_kartu_tidak_muat_satu_kamar_tampil_normal_dan_habis_bertanda_teks(): void
    {
        // 4 dewasa + 2 anak: hanya Family Twin Queen muat dalam 1 kamar, tetapi Standard tampil normal (bisa beberapa kamar)
        $html = $this->cari('4-2');
        $std = $this->kartu($html, 'STD');
        $this->assertStringNotContainsString('grayscale', $std);
        // Kelas titik foto HP di x-data galeri (x-tamu.galeri) bukan peredup kartu
        $this->assertStringNotContainsString('opacity-60', preg_replace('/x-data="[^"]*"/', '', $std));
        $this->assertStringNotContainsString('Tidak muat', $std);
        $this->assertStringNotContainsString('data-lencana-tidak-tersedia', $std);
        $this->assertStringNotContainsString('line-through', $std);
        $this->assertStringContainsString('data-pilih-kamar', $std);
        $this->assertStringNotContainsString('data-lencana-tidak-tersedia', $this->kartu($html, 'FAM'));

        // Semua kamar VIP terisi pada tanggal itu: kartu habis tanpa redup, lencana "Habis di tanggal ini"
        $pelanggan = DB::table('customers')->insertGetId(['full_name' => 'Tamu Penuh', 'phone' => '081200000778']);
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-VP1', 'customer_id' => $pelanggan, 'booking_channel' => 'online', 'status' => 'confirmed']);
        $vip = $this->tipe('VIP');
        foreach (DB::table('rooms')->where('room_type_id', $vip->id)->pluck('id') as $kamar) {
            DB::table('reservation_rooms')->insert(['reservation_id' => $rsv, 'room_type_id' => $vip->id, 'room_id' => $kamar,
                'check_in_date' => '2026-10-10', 'check_out_date' => '2026-10-12', 'price_per_night' => 800000, 'status' => 'booked']);
        }
        $kartu = $this->kartu($this->cari('1-0'), 'VIP');
        $this->assertStringNotContainsString('grayscale', $kartu);
        $this->assertStringNotContainsString('opacity-60', preg_replace(['/<li.*?<\/li>/s', '/x-data="[^"]*"/'], '', $kartu));
        $this->assertMatchesRegularExpression('/data-lencana-tidak-tersedia>\s*Habis di tanggal ini/', $kartu);
        $this->assertStringContainsString('data-tipe-penuh', $kartu);
    }
}
