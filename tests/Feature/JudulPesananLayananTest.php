<?php

namespace Tests\Feature;

use App\Models\ServiceOrder;
use App\Support\PesananAkun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Judul dan status pesanan makanan/laundry untuk tamu (PesananAkun, dipakai kartu pesanan dan Pesanan saya):
 * judul = cara layanan + tujuan atau berat laundry, baris kecil "4 item · tanggal · jam", dan pesanan terjadwal yang
 * berhenti di "Dibayar" sampai dapur benar-benar memproses (ServiceOrder::terjadwalBelumMulai).
 */
class JudulPesananLayananTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $pelanggan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-11-10 09:00:00');
        $this->pelanggan = DB::table('customers')->insertGetId(['full_name' => 'Rina Wulandari', 'phone' => '081234567001']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Pesanan makanan 4 porsi (Es Kopi ×2, Ayam Goreng ×2), dibayar, untuk Kam 12 Nov 2026 15.30. */
    private function makanan(string $kode, string $saji, ?string $catatan = null, bool $kamar106 = false): ServiceOrder
    {
        $baris = null;
        if ($kamar106) {
            $r = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-0'.random_int(100, 999), 'customer_id' => $this->pelanggan, 'booking_channel' => 'online', 'status' => 'confirmed']);
            $baris = DB::table('reservation_rooms')->insertGetId(['reservation_id' => $r, 'room_type_id' => $this->kamar('106')->room_type_id, 'room_id' => $this->kamar('106')->id,
                'check_in_date' => '2026-11-11', 'check_out_date' => '2026-11-13', 'price_per_night' => 360000, 'status' => 'booked']);
        }
        $nota = DB::table('invoices')->insertGetId(['invoice_number' => 'INV-'.random_int(1000, 9999), 'invoice_type' => 'service', 'customer_id' => $this->pelanggan,
            'payment_term' => 'immediate', 'status' => 'paid', 'total_amount' => 130000, 'paid_amount' => 130000]);
        $o = ServiceOrder::create(['order_code' => $kode, 'customer_id' => $this->pelanggan, 'order_type' => $kamar106 ? 'in_house' : 'outside_guest',
            'serving_type' => $saji, 'payment_mode' => 'pay_now', 'invoice_id' => $nota, 'reservation_room_id' => $baris, 'note' => $catatan,
            'order_date' => '2026-11-12 15:30:00', 'status' => 'pending', 'access_token' => ServiceOrder::tokenBaru()]);
        foreach ([['Es Kopi Regal', 25000], ['Ayam Goreng Lalapan', 40000]] as $n => [$nama, $harga]) {
            $menu = DB::table('services')->insertGetId(['code' => 'MN'.$n.random_int(100, 999), 'name' => $nama, 'category' => 'fnb', 'menu_group' => 'Menu',
                'department' => 'fnb', 'unit' => 'porsi', 'price' => $harga, 'is_active' => 1]);
            DB::table('service_order_items')->insert(['service_order_id' => $o->id, 'service_id' => $menu, 'quantity' => 2, 'unit_price' => $harga, 'subtotal' => $harga * 2]);
        }

        return $o->fresh();
    }

    private function laundry(string $kode, string $status, ?string $catatan): void
    {
        $o = ServiceOrder::create(['order_code' => $kode, 'customer_id' => $this->pelanggan, 'order_type' => 'outside_guest', 'serving_type' => 'take_away',
            'payment_mode' => 'charge_to_room', 'order_date' => '2026-11-10 08:00:00', 'status' => $status, 'access_token' => ServiceOrder::tokenBaru()]);
        $cuci = DB::table('services')->insertGetId(['code' => 'LDR'.random_int(100, 999), 'name' => 'Cuci setrika', 'category' => 'laundry', 'department' => 'housekeeping',
            'unit' => 'kg', 'price' => 12000, 'is_active' => 1]);
        DB::table('service_order_items')->insert(['service_order_id' => $o->id, 'service_id' => $cuci, 'quantity' => 3.5, 'unit_price' => 12000, 'subtotal' => 42000, 'note' => $catatan]);
    }

    private function satu(string $kode): array
    {
        return PesananAkun::dariKode([], [$kode], [])->sole();
    }

    public function test_JP01_antar_ke_kamar_judul_ringkas_dan_baris_kecil(): void
    {
        $this->makanan('ORD/2026/11/0008', 'room_service', null, true);
        $p = $this->satu('ORD/2026/11/0008');

        $this->assertSame('Antar ke Kamar 106', $p['judul']);
        $this->assertSame('Antar ke kamar · 4 item', $p['judulRingkas']);
        $this->assertSame('4 item · Kam, 12 Nov 2026 · 15.30 WITA', $p['waktu']);
        $this->assertStringNotContainsString('Terjadwal', $p['waktu']);
        $this->assertStringNotContainsString('Antar ke kamar', $p['waktu']);
    }

    public function test_JP02_makan_di_tempat_dan_ambil_sendiri(): void
    {
        $this->makanan('ORD/2026/11/0011', 'dine_in', 'Meja 5');
        $this->makanan('ORD/2026/11/0012', 'take_away');

        $this->assertSame('Makan di tempat · Meja 5', $this->satu('ORD/2026/11/0011')['judul']);
        $this->assertSame('Makan di tempat · 4 item', $this->satu('ORD/2026/11/0011')['judulRingkas']);
        $this->assertSame('Ambil di resto', $this->satu('ORD/2026/11/0012')['judul']);
    }

    public function test_JP03_laundry_ditimbang_dan_belum(): void
    {
        $this->laundry('ORD/2026/11/0021', 'in_progress', 'Berat 3,5 kg');
        $this->laundry('ORD/2026/11/0022', 'pending', null);

        $this->assertSame('Laundry kiloan · 3,5 kg', $this->satu('ORD/2026/11/0021')['judul']);
        $this->assertSame('Laundry kiloan · menunggu ditimbang', $this->satu('ORD/2026/11/0022')['judul']);
    }

    public function test_JP04_terjadwal_berhenti_di_dibayar_sampai_dapur_memproses(): void
    {
        $o = $this->makanan('ORD/2026/11/0031', 'room_service', null, true);
        $this->assertSame('Terjadwal', $this->satu('ORD/2026/11/0031')['label']);

        // Waktunya tiba dan dapur memproses (Papan Pesanan): "Sedang disiapkan"
        Carbon::setTestNow('2026-11-12 15:50:00');
        $o->update(['status' => 'in_progress']);
        $this->assertSame('Sedang disiapkan', $this->satu('ORD/2026/11/0031')['label']);

        // Lewat waktunya tetapi dapur belum mulai: bukan "Terjadwal" dan bukan "Sedang disiapkan"
        $o->update(['status' => 'pending']);
        $label = $this->satu('ORD/2026/11/0031')['label'];
        $this->assertNotSame('Terjadwal', $label);
        $this->assertNotSame('Sedang disiapkan', $label);
    }
}
