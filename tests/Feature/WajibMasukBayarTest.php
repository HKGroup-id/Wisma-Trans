<?php

namespace Tests\Feature;

use App\Contracts\BayarOnline;
use App\Livewire\Tamu\PesanKamar;
use App\Livewire\Tamu\PesanLaundry;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\ReservationLog;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\ReservasiService;
use App\Support\WajibMasukBayar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Keputusan bimbingan: tamu wajib masuk sebelum membayar online (WajibMasukBayar). Memilih kamar, menu, dan laundry tetap
 * tanpa akun; tagihan Midtrans hanya dibuat untuk akun tamu, dan pesanan milik akun lain ditolak. Midtrans dipalsukan.
 */
class WajibMasukBayarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private object $midtrans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => 'uji-server', 'services.midtrans.client_key' => 'uji-client', 'services.fonnte.token' => null]);
        $this->midtrans = new class extends PembayaranMidtrans
        {
            public array $dibuat = [];

            public function buatTagihan(BayarOnline $x, string $metode): array
            {
                $this->dibuat[] = [$x::class, $metode];
                $tagihan = ['metode' => $metode, 'order_id' => 'WT-UJI-'.count($this->dibuat), 'jumlah' => $x->jumlahBayar(), 'nomor' => '8277000012345678',
                    'kode_perusahaan' => null, 'qr' => null, 'snap_token' => null, 'deeplink' => null];
                Cache::put(PembayaranMidtrans::kunci($x, 'tagihan'), $tagihan);

                return $tagihan;
            }

            public function sinkronkan(BayarOnline $x): void {}
        };
        $this->app->instance(PembayaranMidtrans::class, $this->midtrans);
    }

    private function reservasi(?int $userId = null): Reservation
    {
        $tamu = Customer::create(['phone' => '0812991'.random_int(10000, 99999), 'full_name' => 'Rizky Pratama', 'user_id' => $userId]);

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
    }

    private function bayarReservasi(Reservation $r)
    {
        return $this->postJson(route('reservasi.bayar', ['kode' => $r->reservation_code, 't' => $r->access_token]), ['metode' => 'bca_va']);
    }

    private function menu(): Service
    {
        return Service::create(['code' => 'F-UJI', 'name' => 'Nasi Goreng Uji', 'category' => 'fnb', 'menu_group' => 'Makanan Utama',
            'department' => 'fnb', 'unit' => 'porsi', 'price' => 30000, 'is_active' => true]);
    }

    private function pesanMakanan(Service $menu)
    {
        return $this->postJson(route('resto.pesan'), [
            'items' => [['id' => $menu->id, 'qty' => 1]], 'name' => 'Dian Permata', 'phone' => '081234567890',
            'serving_type' => 'take_away', 'metode' => 'bca_va',
        ]);
    }

    public function test_W01_belum_masuk_mendapat_401_di_semua_titik_bayar_tanpa_tagihan(): void
    {
        $r = $this->reservasi();
        $masuk = $this->bayarReservasi($r)->assertUnauthorized()->assertJson(['pesan' => WajibMasukBayar::PESAN_MASUK])->json('masuk');
        $this->assertSame(route('login', ['kembali' => $r->urlStatus()]), $masuk);

        $menu = $this->menu();
        $this->pesanMakanan($menu)->assertUnauthorized()->assertJson(['pesan' => WajibMasukBayar::PESAN_MASUK, 'masuk' => route('login', ['kembali' => route('menu', ['lanjut' => 1])])]);
        $this->assertSame(0, ServiceOrder::count());

        // Pesanan dibuat saat masuk, lalu dibayar ulang setelah keluar
        $this->tamuMasuk();
        $kode = basename(parse_url($this->pesanMakanan($menu)->assertOk()->json('status_url'), PHP_URL_PATH));
        $order = ServiceOrder::sole();
        $this->sebagaiTamu();
        $jumlah = count($this->midtrans->dibuat);
        $this->postJson(route('pesanan.bayar', ['kode' => $order->kodeUrl(), 't' => $order->access_token]), ['metode' => 'bca_va'])
            ->assertUnauthorized()->assertJsonPath('masuk', route('login', ['kembali' => $order->urlStatus()]));
        $this->assertSame($jumlah, count($this->midtrans->dibuat));
        $this->assertNotSame('', $kode);

        // Halaman status tetap terbuka tanpa masuk; tombol bayar diganti kotak masuk
        $this->get($r->urlStatus())->assertOk()->assertSee('data-masuk-bayar', false)->assertSee('Masuk untuk membayar.')
            ->assertSee('Masuk dengan Google')->assertSee('data-perlu-masuk="1"', false);
        $this->actingAs($this->akun('customer'))->get($r->urlStatus())->assertOk()->assertSee('data-perlu-masuk="0"', false);
    }

    public function test_W02_pesan_kamar_tanpa_masuk_tidak_membuat_reservasi_lalu_isian_pulih_setelah_masuk(): void
    {
        $q = ['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'];
        Livewire::withQueryParams($q)->test(PesanKamar::class, ['kode' => 'std'])
            ->assertDontSee('Masuk untuk lanjut ke pembayaran')->assertSee('Bayar uang muka')->assertSee('wire:click="masukDulu"', false)
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('permintaan', 'Kamar dekat tangga')->set('metode', 'bca_va')
            ->call('pesan')->assertDispatched('buka-akun', mode: 'masuk', konteks: 'pesan');
        $this->assertSame(0, Reservation::count());
        $this->assertSame([], $this->midtrans->dibuat);
        // Isian tersimpan sementara di session sampai tamu masuk
        $draf = collect(session('pesan-kamar-draf'))->first();
        $this->assertSame(['Kamar dekat tangga', 'bca_va'], [$draf['permintaan'] ?? null, $draf['metode'] ?? null]);

        // Setelah masuk: kembali ke halaman yang sama, isian pulih dan data pemesan dari akun
        $user = $this->akun('customer');
        $lw = Livewire::withQueryParams($q)->actingAs($user)->test(PesanKamar::class, ['kode' => 'std'])
            ->assertSet('permintaan', 'Kamar dekat tangga')->assertSet('metode', 'bca_va')
            ->assertSet('nama', $user->customer?->full_name ?? $user->name)->assertSee('data-tombol-bayar', false)->assertSee('Bayar uang muka')
            ->assertDontSee('data-buka-masuk-otomatis', false)->assertDontSee('wire:click="masukDulu"', false)
            ->set('hp', $user->customer?->phone ?? '081377889900')
            ->call('pesan')->assertHasNoErrors();
        $r = Reservation::with('customer')->sole();
        $this->assertSame($user->id, (int) $r->customer->user_id);
        $this->assertSame('Kamar dekat tangga', $r->special_request);
        $this->assertSame([[Reservation::class, 'bca_va']], $this->midtrans->dibuat);
        $lw->assertRedirect($r->urlStatus());
    }

    public function test_W03_pesanan_akun_lain_403_dan_pesanan_tanpa_akun_dibayar_tanpa_dihubungkan(): void
    {
        $milikCitra = $this->reservasi(11);
        $this->actingAs($this->akun('customer'));
        $this->bayarReservasi($milikCitra)->assertOk();

        $this->actingAs(User::findOrFail(12));
        $this->bayarReservasi($milikCitra)->assertForbidden()->assertJson(['pesan' => WajibMasukBayar::PESAN_AKUN_LAIN]);
        $this->assertCount(1, $this->midtrans->dibuat);

        // Tanpa akun (pesanan lama atau dibuat staf): boleh dibayar, tidak dihubungkan, pembayarnya dicatat di log
        $tanpaAkun = $this->reservasi();
        $this->bayarReservasi($tanpaAkun)->assertOk();
        $this->assertNull($tanpaAkun->customer->fresh()->user_id);
        $this->assertTrue(ReservationLog::where('reservation_id', $tanpaAkun->id)->where('changed_by', 12)->whereNull('status')
            ->where('note', 'like', 'Tagihan online bca_va dibuat oleh akun Budi Santoso%')->exists());
    }

    public function test_W04_akun_staf_ditolak_di_titik_bayar_tamu(): void
    {
        $r = $this->reservasi();
        $this->actingAs($this->akun('fo'));
        $this->bayarReservasi($r)->assertForbidden()->assertJson(['pesan' => WajibMasukBayar::PESAN_STAF]);
        $this->pesanMakanan($this->menu())->assertForbidden()->assertJson(['pesan' => WajibMasukBayar::PESAN_STAF]);
        Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->actingAs($this->akun('fo'))
            ->test(PesanKamar::class, ['kode' => 'std'])
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va')->call('pesan')
            ->assertHasErrors('aksi')->assertSee(WajibMasukBayar::PESAN_STAF);
        $this->assertSame(1, Reservation::count());
        $this->assertSame([], $this->midtrans->dibuat);
    }

    public function test_W05_laundry_tamu_luar_wajib_masuk_saat_dipesan(): void
    {
        Service::create(['code' => 'L-KG', 'name' => 'Laundry kiloan', 'category' => 'laundry', 'department' => 'housekeeping', 'unit' => 'kg', 'price' => 8000, 'is_active' => true]);
        Livewire::withQueryParams(['jenis' => 'luar'])->test(PesanLaundry::class)
            ->assertSee('data-masuk-bayar', false)
            ->set('nama', 'Dian Permata')->set('hp', '081234567890')->set('email', 'dian.permata@contoh.id')->call('kirim')
            ->assertHasErrors('aksi')->assertDispatched('buka-akun');
        $this->assertSame(0, ServiceOrder::count());

        $user = $this->tamuMasuk();
        Livewire::withQueryParams(['jenis' => 'luar'])->actingAs($user)->test(PesanLaundry::class)
            ->set('nama', 'Dian Permata')->set('hp', '081234567890')->call('kirim')->assertHasNoErrors();
        $this->assertSame($user->id, (int) ServiceOrder::with('customer')->sole()->customer->user_id);
    }
}
