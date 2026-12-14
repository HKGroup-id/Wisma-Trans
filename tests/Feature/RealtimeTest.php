<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Realtime ringan tanpa WebSocket: denyut panel staf (/staf/denyut), listener data-berubah di komponen staf, dan
 * versi ringan halaman status tamu.
 */
class RealtimeTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    private function ajukan(string $instansi = 'PT Sinar Palopo', string $hp = '081455500006'): Reservation
    {
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => $instansi, 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Rachel Simanjuntak', 'phone' => $hp,
            'masuk' => '2026-10-20', 'keluar' => '2026-10-23', 'jumlah' => 2, 'peserta' => 4,
        ])->assertRedirect();

        return Reservation::latest('id')->firstOrFail();
    }

    /** Lewati cache denyut 3 detik. */
    private function lewatiCache(): void
    {
        $this->travel(4)->seconds();
    }

    public function test_R01_denyut_hanya_untuk_staf_dan_area_sesuai_peran(): void
    {
        // Belum masuk: dialihkan ke login (denyut.js berhenti karena balasan bukan JSON)
        $this->getJson(route('staf.denyut'))->assertRedirect(route('login'));
        $this->actingAs($this->akun('customer'))->getJson(route('staf.denyut'))->assertForbidden();

        $area = fn (string $peran) => array_keys($this->actingAs($this->akun($peran))->getJson(route('staf.denyut'))->assertOk()->json('versi'));
        $this->assertEqualsCanonicalizing(['pengajuan', 'reservasi', 'pembayaran', 'kamar', 'housekeeping', 'layanan', 'menu', 'aula', 'maintenance', 'tagihan'], $area('manager'));
        $this->assertEqualsCanonicalizing(['reservasi', 'kamar', 'housekeeping', 'layanan', 'maintenance'], $area('hk'));
        $this->assertEqualsCanonicalizing(['pembayaran', 'layanan', 'menu', 'aula', 'maintenance', 'tagihan'], $area('fnb'));

        // Lencana menu juga sesuai peran
        $fnb = $this->actingAs($this->akun('fnb'))->getJson(route('staf.denyut'))->json();
        // Lencana pengembalian dana hanya untuk Manager (process-refund)
        $this->assertEqualsCanonicalizing(['fnb'], array_keys($fnb['lencana']));
        $this->assertArrayHasKey('refund', $this->actingAs($this->akun('manager'))->getJson(route('staf.denyut'))->json('lencana'));
        $this->assertSame(['fnb', 'bayar-terlambat'], array_keys($fnb['baru']));
    }

    public function test_R02_versi_pengajuan_berubah_setelah_pengajuan_baru(): void
    {
        $manager = $this->akun('manager');
        $awal = $this->actingAs($manager)->getJson(route('staf.denyut'))->json();
        $this->assertSame(0, $awal['lencana']['pengajuan']);
        auth()->logout();

        $r = $this->ajukan('Universitas Surabaya');
        $this->lewatiCache();
        $kini = $this->actingAs($manager)->getJson(route('staf.denyut'))->json();

        $this->assertNotSame($awal['versi']['pengajuan'], $kini['versi']['pengajuan']);
        $this->assertSame($awal['versi']['aula'], $kini['versi']['aula']);
        $this->assertSame(1, $kini['lencana']['pengajuan']);
        $this->assertSame([[
            'id' => $r->id,
            'teks' => "Pengajuan instansi baru: {$r->reservation_code} · Universitas Surabaya",
            'url' => route('staf.pengajuan-instansi', ['buka' => $r->reservation_code]),
        ]], $kini['baru']['pengajuan']);

        // Layout staf membawa denyut dan lencana awal; halaman publik dan login tidak
        $this->get(route('staf.reservasi'))->assertOk()->assertSee('data-denyut="'.route('staf.denyut').'"', false)
            ->assertSee('id="denyut-awal"', false)->assertSee('data-lencana="pengajuan"', false);
        auth()->logout();
        $this->get(route('home'))->assertDontSee('data-denyut=', false);
        $this->get(route('login'))->assertDontSee('data-denyut=', false);
    }

    public function test_R03_pengajuan_instansi_tampil_setelah_event_data_berubah(): void
    {
        $this->ajukan();
        $komponen = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->assertSee('RSV-0001')->assertDontSee('RSV-0002');
        auth()->logout();
        $this->ajukan('PT Baru Datang', '081455500007');

        $komponen->dispatch('data-berubah', area: 'pengajuan')->assertSee('RSV-0002')->assertSee('PT Baru Datang')->assertSet('perluSegar', false);

        // Satu denyut bisa membawa beberapa area dalam satu permintaan: event area lain (reservasi) yang ikut terkirim
        // tidak boleh membatalkan render karena area pengajuan ada di daftar semua
        auth()->logout();
        $this->ajukan('PT Ketiga', '081455500008');
        $komponen->call('dataBerubah', 'reservasi', ['pengajuan', 'reservasi'])->assertSee('PT Ketiga');
    }

    public function test_R03b_area_lain_tidak_merender_ulang(): void
    {
        $komponen = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class);
        auth()->logout();
        $this->ajukan('PT Tidak Terkait');
        $komponen->dispatch('data-berubah', area: 'aula', semua: ['aula'])->assertDontSee('PT Tidak Terkait');
    }

    public function test_R04_tidak_render_ulang_saat_modal_terbuka_lalu_segar_setelah_ditutup(): void
    {
        $r = $this->ajukan();
        $komponen = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('open', $r->id, 'tolak')->set('alasan', 'Sedang saya ketik');
        auth()->logout();
        $this->ajukan('PT Baru Datang', '081455500007');

        // Modal Tolak terbuka: tidak di-render ulang, ditandai perlu disegarkan, ketikan tetap
        $komponen->dispatch('data-berubah', area: 'pengajuan')
            ->assertSet('perluSegar', true)->assertSet('alasan', 'Sedang saya ketik')->assertDontSee('PT Baru Datang');
        // Setelah modal ditutup, data terbaru tampil
        $komponen->call('close')->assertSee('PT Baru Datang')->assertSet('perluSegar', false);
    }

    public function test_R05_versi_halaman_status_tamu(): void
    {
        $r = $this->ajukan();
        // Tamu tanpa akun (tautan bertoken), bukan akun PIC yang mengajukan
        $this->app['auth']->forgetGuards();
        $url = route('reservasi.versi', ['kode' => $r->reservation_code, 't' => $r->access_token]);
        $awal = $this->getJson($url)->assertOk()->json();
        $this->assertSame(['status' => 'Pengajuan Anda sedang kami periksa.'], $awal['butir']);
        // Tanpa token yang benar tidak bisa dibaca
        $this->getJson(route('reservasi.versi', ['kode' => $r->reservation_code, 't' => 'salah']))->assertNotFound();

        // Halaman status membawa pemantau dengan versi yang sama
        $this->get($r->urlStatus())->assertOk()->assertSee('data-pantau-status="'.e($url).'"', false)->assertSee('data-versi="'.$awal['versi'].'"', false);

        // Staf menolak: versi berubah dan kalimat status untuk toast ikut berubah
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('open', $r->id, 'tolak')->set('alasan', 'Kamar penuh pada tanggal tersebut')->call('tolak')->assertHasNoErrors();
        auth()->logout();
        $this->travel(2)->seconds();
        $kini = $this->getJson($url)->json();
        $this->assertNotSame($awal['versi'], $kini['versi']);
        $this->assertSame('Pengajuan belum dapat kami terima.', $kini['butir']['status']);

        // Pesanan saya: wajib masuk
        $this->getJson(route('pesanan.versi-akun'))->assertUnauthorized();
        $akun = User::create(['name' => 'Rachel Simanjuntak', 'email' => 'rachel@contoh.id', 'phone' => '081455500006', 'password' => 'rahasia123', 'is_active' => true]);
        $akun->roles()->attach(Role::where('code', 'customer')->value('id'));
        Customer::where('phone', '081455500006')->update(['user_id' => $akun->id]);
        $this->actingAs($akun)->getJson(route('pesanan.versi-akun'))->assertOk()->assertJsonPath('butir.'.$r->reservation_code, fn ($t) => str_starts_with($t, 'Kamar '.$r->reservation_code));
    }
}
