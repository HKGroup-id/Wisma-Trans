<?php

namespace Tests\Feature;

use App\Contracts\BayarOnline;
use App\Enums\RoomStatus;
use App\Livewire\Staf\Dashboard\AntreanDapur;
use App\Livewire\Staf\Dashboard\KartuRingkas;
use App\Livewire\Staf\Dashboard\SampingFnb;
use App\Livewire\Staf\Dashboard\TugasKamarSaya;
use App\Models\HousekeepingTask;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\SmartCleaning\PembagianTugasService;
use App\Services\SmartCleaning\PrioritasPembersihanService;
use App\Support\Sapaan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Dashboard per peran: Front Office, Housekeeping, F&B, dan sapaan menurut jam WITA. */
class DashboardPeranTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const RAHMAT = 6;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->siapkanKriteriaAhp();
        Carbon::setTestNow('2026-10-06 10:00:00');
        $this->withoutVite();
        config(['services.midtrans.server_key' => 'uji-server-key', 'services.midtrans.client_key' => 'uji-client-key', 'services.fonnte.token' => null]);
        // Tagihan tidak meminta ke Midtrans sungguhan
        $this->app->instance(PembayaranMidtrans::class, new class extends PembayaranMidtrans
        {
            public function buatTagihan(BayarOnline $order, string $metode): array
            {
                $tagihan = ['metode' => $metode, 'order_id' => 'WT-UJI', 'jumlah' => $order->jumlahBayar(), 'nomor' => '8277000012345678', 'kode_perusahaan' => null, 'qr' => null];
                Cache::put(PembayaranMidtrans::kunci($order, 'tagihan'), $tagihan);

                return $tagihan;
            }

            public function sinkronkan(BayarOnline $order): void {}
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ---------------- Sapaan ---------------- */

    public function test_DP01_sapaan_menurut_jam_wita_tanpa_titik(): void
    {
        $jam = ['00:11' => 'Selamat malam', '03:59' => 'Selamat malam', '04:00' => 'Selamat pagi', '10:59' => 'Selamat pagi', '11:00' => 'Selamat siang',
            '14:59' => 'Selamat siang', '15:00' => 'Selamat sore', '17:59' => 'Selamat sore', '18:00' => 'Selamat malam'];
        foreach ($jam as $j => $harap) {
            $this->assertSame($harap, Sapaan::untuk(Carbon::parse("2026-10-06 {$j}:00", 'Asia/Makassar')), $j);
        }

        Carbon::setTestNow('2026-10-06 00:11:00');
        foreach (['hk', 'fnb', 'fo', 'manager'] as $akun) {
            $html = $this->actingAs($this->akun($akun))->get(route('staf.dashboard'))->assertOk()->assertSee('Selamat malam')->getContent();
            $this->assertDoesNotMatchRegularExpression('/Selamat malam, \w+\./u', $html, $akun);
        }
    }

    /* ---------------- Front Office ---------------- */

    public function test_DP02_front_office_kepala_kartu_dan_tamu_hari_ini(): void
    {
        $this->actingAs($this->akun('fo'))->get(route('staf.dashboard'))->assertOk()
            ->assertSee('data-dashboard-peran="fo"', false)
            ->assertSeeInOrder(['data-tombol-cepat', '+ Reservasi langsung', 'Check-in', 'Check-out'], false)
            ->assertSee('data-kartu-ringkas-butir="siap-jual"', false)->assertSee('Kamar siap dijual malam ini')
            // Daftar kerja memakai tampilan bawaan (gaya Manager), bukan baris rapat
            ->assertSee('data-daftar-kerja', false)->assertDontSee('data-rapat', false)
            ->assertSee('data-tamu-hari-ini', false)->assertSee('data-tab-tamu="pulang"', false)
            ->assertDontSee('data-jadwal-hari-ini', false)->assertDontSee('Menu Anda');
    }

    /* ---------------- Housekeeping ---------------- */

    public function test_DP03_housekeeping_tanpa_pembagian_tugas_bukan_beres(): void
    {
        $this->actingAs($this->akun('hk'))->get(route('staf.dashboard'))->assertOk()
            ->assertSee('data-dashboard-peran="hk"', false)
            ->assertSeeInOrder(['data-tombol-cepat', 'Tugas saya', 'Prioritas pembersihan', 'Lapor kerusakan'], false)
            ->assertSee('Belum ada pembagian tugas hari ini. Tunggu Manager membagi tugas, atau lihat')
            ->assertSee('data-kedatangan-hk', false)
            ->assertDontSee('Semua pekerjaan hari ini beres')->assertDontSee('data-jadwal-hari-ini', false)->assertDontSee('Menu Anda');
    }

    public function test_DP04_mulai_dan_selesai_dari_dashboard_mengubah_status_kamar(): void
    {
        // Hanya Rahmat dan Rina yang hadir, lalu Manager menghitung prioritas dan membagi tugas
        foreach ([8, 9, 13] as $id) {
            DB::table('staff_availabilities')->insert(['user_id' => $id, 'work_date' => '2026-10-06', 'is_available' => 0]);
        }
        app(PrioritasPembersihanService::class)->hitungBatch($this->akun('manager'));
        app(PembagianTugasService::class)->simpan($this->akun('manager'), today());

        $t = HousekeepingTask::with('room')->where('status', 'assigned')
            ->whereHas('assignees', fn ($q) => $q->where('user_id', self::RAHMAT))->orderBy('id')->firstOrFail();
        $layar = Livewire::actingAs($this->akun('hk'))->test(TugasKamarSaya::class)
            ->assertSee($t->room->room_number)->assertSee('data-tombol-mulai', false)->assertDontSee('Belum ada pembagian tugas');

        $layar->call('mulai', $t->id)->assertDispatched('toast', teks: "Kamar {$t->room->room_number} mulai dibersihkan.");
        $this->assertSame(['in_progress', RoomStatus::Cleaning], [$t->fresh()->status, $t->room->fresh()->status]);
        $layar->assertSee('data-tombol-selesai', false);

        $layar->call('selesai', $t->id);
        $this->assertSame('completed', $t->fresh()->status);
        $this->assertNotContains($t->room->fresh()->status, [RoomStatus::Cleaning, RoomStatus::VacantDirty, RoomStatus::OccupiedDirty]);
        $layar->assertSee('Selesai ✓');

        // Tugas milik staf lain tidak bisa diubah dari dashboard
        $lain = HousekeepingTask::whereDoesntHave('assignees', fn ($q) => $q->where('user_id', self::RAHMAT))->where('status', 'assigned')->first();
        if ($lain) {
            Livewire::actingAs($this->akun('hk'))->test(TugasKamarSaya::class)->call('mulai', $lain->id)->assertNotFound();
        }
    }

    /* ---------------- F&B ---------------- */

    private function pesanan(): ServiceOrder
    {
        $nasi = Service::create(['code' => 'F-NGK', 'name' => 'Nasi Goreng Kampung', 'category' => 'fnb', 'menu_group' => 'Makanan Utama',
            'department' => 'fnb', 'unit' => 'porsi', 'price' => 35000, 'is_active' => true]);
        $this->pastikanTamuMasuk();
        $this->postJson(route('resto.pesan'), ['items' => [['id' => $nasi->id, 'qty' => 1]], 'name' => 'Dian Permata', 'phone' => '081234567890',
            'serving_type' => 'dine_in', 'metode' => 'bca_va'])->assertOk();

        return ServiceOrder::sole();
    }

    public function test_DP05_belum_lunas_tidak_di_antrean_dapur_tetapi_dihitung_menunggu_pembayaran(): void
    {
        $o = $this->pesanan();
        Livewire::actingAs($this->akun('fnb'))->test(AntreanDapur::class)
            ->assertViewHas('daftar', [])->assertDontSee($o->order_code)->assertSee('Tidak ada pesanan di antrean.');
        $kartu = Livewire::actingAs($this->akun('fnb'))->test(KartuRingkas::class, ['ringkas' => true, 'mode' => 'fnb'])->viewData('kartu');
        $this->assertSame(['1', '0'], [collect($kartu)->firstWhere('kunci', 'menunggu-bayar')['nilai'], collect($kartu)->firstWhere('kunci', 'antrean')['nilai']]);

        // Lunas: masuk antrean, tombol Proses memakai aksi Papan Pesanan
        $o->invoice->update(['status' => 'paid']);
        Livewire::actingAs($this->akun('fnb'))->test(AntreanDapur::class)
            ->assertSee($o->order_code)->assertSee('Nasi Goreng Kampung ×1')->assertSee('data-tombol-proses', false)
            ->call('mulai', $o->id)->assertSee('data-tombol-siap', false);
        $this->assertSame('in_progress', $o->fresh()->status);
    }

    public function test_DP06_bilah_resto_tutup_di_luar_jam_buka(): void
    {
        Carbon::setTestNow('2026-10-06 23:00:00');
        $this->actingAs($this->akun('fnb'))->get(route('staf.dashboard'))->assertOk()
            ->assertSee('data-dashboard-peran="fnb"', false)->assertSee('data-resto-tutup', false)->assertSee('Resto tutup')
            // Jam ditebalkan; kalimat kedua hanya di lg
            ->assertSeeInOrder(['Buka lagi', '07.00 WITA', 'Pesanan terjadwal untuk pagi ini tetap tampil di bawah.'])
            ->assertSeeInOrder(['data-tombol-cepat', 'Papan pesanan', 'Kasir', 'Ketersediaan menu'], false);

        Carbon::setTestNow('2026-10-06 10:00:00');
        $this->actingAs($this->akun('fnb'))->get(route('staf.dashboard'))->assertOk()
            ->assertDontSee('data-resto-tutup', false)->assertSee('Buka sampai 21.00')
            ->assertDontSee('data-jadwal-hari-ini', false)->assertDontSee('Menu Anda');
    }

    public function test_DP07_sakelar_menu_habis_menandai_tersedia_lagi(): void
    {
        $teh = Service::create(['code' => 'F-TEH', 'name' => 'Teh Manis', 'category' => 'fnb', 'menu_group' => 'Minuman',
            'department' => 'fnb', 'unit' => 'gelas', 'price' => 8000, 'is_active' => true, 'is_sold_out' => true]);
        Livewire::actingAs($this->akun('fnb'))->test(SampingFnb::class)
            ->assertSee('Teh Manis')->assertSee('data-sakelar-tersedia="'.$teh->id.'"', false)
            ->call('tersediaLagi', $teh->id)->assertDispatched('toast', teks: 'Teh Manis tersedia lagi.')
            ->assertSee('Semua menu tersedia.');
        $this->assertFalse((bool) $teh->fresh()->is_sold_out);
    }
}
