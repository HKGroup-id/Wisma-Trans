<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\ReservationLog;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\AksesReservasi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Kapan tautan layanan tamu (token reservasi) diberikan: halaman reservasi, panel sukses Check-in (Tautan layanan tamu,
 * pra-pesan, kirim ke WhatsApp, salin; tanpa kode kamar dan tanpa cetak kartu), reservasi langsung, persetujuan instansi,
 * serta kode bukti instansi yang terpisah dari token. Waktu acuan Selasa, 6 Okt 2026 15.00 WITA.
 */
class TautanLayananBuktiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-10-06 15:00:00');
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Reservasi online terkonfirmasi untuk hari ini (6–8 Okt), kamar sudah ditetapkan. */
    private function terkonfirmasi(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-08'), [$this->tipe('STD')->id => 1]);
        $r->update(['status' => 'confirmed']);

        return $r->fresh(['rooms.room']);
    }

    /** Pengajuan instansi dari situs, disetujui Manager dengan dua kamar untuk hari ini. */
    private function instansi(): Reservation
    {
        $this->instansiTerverifikasi('PT PLN UP3 Palopo');
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006', 'email' => 'fajar@pln.test',
            'masuk' => '2026-10-06', 'keluar' => '2026-10-08', 'jumlah' => 2, 'peserta' => 4,
        ])->assertRedirect();
        $r = Reservation::latest('id')->first();
        $this->lampirkanSurat($r);
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('106')->id, (string) $this->kamar('107')->id])->call('setujui')->assertHasNoErrors();
        auth()->logout();

        return $this->bayarUangMukaInstansi($r);
    }

    private function checkIn(Reservation $r, ?string $kodeBukti = null)
    {
        $c = Livewire::actingAs($this->akun('fo'))->test(CheckIn::class);
        if ($kodeBukti) {
            $c->call('mulaiVerifikasi', $r->id)->set('kodeBukti', $kodeBukti)->call('verifikasi');
        }

        return $c->call('open', $r->id)->call('simpan')->assertHasNoErrors();
    }

    public function test_KB01_halaman_reservasi_pra_pesan_sebelum_check_in_laundry_setelahnya(): void
    {
        $r = $this->terkonfirmasi();
        $this->get($r->urlStatus())->assertOk()->assertSee('data-layanan-tamu', false)
            ->assertSee(e($r->urlPesanMakanan()), false)->assertDontSee('Pesan laundry')->assertDontSee('Laundry tersedia setelah check-in')
            ->assertSee($r->token())->assertDontSee('Kode kamar');

        $this->checkIn($r);
        auth()->logout();
        $this->get($r->urlStatus())->assertOk()->assertSee(e($r->urlPesanLaundry()), false)->assertDontSee('data-pesan-laundry-nonaktif', false)
            ->assertDontSee('Kode kamar');
        // Pesan selamat datang saat check-in membawa tautan halaman reservasi, Resto, dan Laundry
        Http::assertSent(fn (Request $q) => str_contains((string) $q['message'], 'selamat datang di Wisma Trans.')
            && str_contains((string) $q['message'], $r->urlStatus()) && str_contains((string) $q['message'], $r->urlPesanMakanan())
            && str_contains((string) $q['message'], $r->urlPesanLaundry()) && ! str_contains((string) $q['message'], 'KODE KAMAR'));
    }

    public function test_KB02_panel_sukses_check_in_tautan_layanan_ringkasan_pra_pesan_dan_kirim_whatsapp(): void
    {
        $r = $this->terkonfirmasi();
        // Dua pra-pesan terjadwal (hari ini 18.30, besok 07.00) dibuat lewat token reservasi
        $menu = Service::create(['code' => 'NSG01', 'name' => 'Nasi Goreng', 'category' => 'fnb', 'menu_group' => 'Makanan Utama',
            'department' => 'fnb', 'unit' => 'porsi', 'price' => 35000, 'is_active' => true]);
        $this->konfirmasiHp($r);
        foreach (['2026-10-06 18:30', '2026-10-07 07:00'] as $jadwal) {
            $this->postJson(route('resto.pesan'), ['items' => [['id' => $menu->id, 'qty' => 1]], 'serving_type' => 'room_service', 'tagih' => 'kamar',
                'reservasi' => $r->reservation_code, 't' => $r->access_token, 'reservation_room_id' => $r->kamarBerlaku()->first()->id, 'jadwal' => $jadwal])->assertOk();
        }
        $this->assertSame(2, ServiceOrder::count());

        $c = $this->checkIn($r);
        $kamar = $r->fresh(['rooms.room'])->kamarBerlaku()->first()->room->room_number;
        $c->assertSee('data-sukses-checkin', false)->assertSee("Check-in berhasil · {$r->reservation_code}")->assertSee("Kamar {$kamar}")
            ->assertSee('Tautan layanan tamu')->assertSee('data-tautan-layanan', false)
            ->assertSee('Pesan makanan dan laundry ke kamar lewat tautan ini selama menginap.')
            ->assertSee('Salin tautan')->assertSee('data-salin-tautan', false)->assertSee(e($r->urlPesanMakanan()), false)
            ->assertDontSee('Kode kamar')->assertDontSee('Cetak kartu')->assertDontSee('data-cetak-kartu', false)
            ->assertSee('2 pra-pesan makanan: hari ini 18.30, besok 07.00')
            ->assertSet('hpKode', '081299110022')->assertSee('Kirim ke WhatsApp tamu')->assertSee('Selesai');

        // Kirim ke nomor yang diisi FO; dicatat di log dengan nomor tersamar; data pelanggan tidak berubah
        $c->set('hpKode', '0813 4455 6677')->call('kirimTautanLayanan')->assertHasNoErrors();
        Http::assertSent(fn (Request $q) => $q['target'] === '081344556677'
            && str_starts_with($q['message'], "*SELAMAT DATANG · {$r->reservation_code}*\nSelamat datang di Wisma Trans. Selamat beristirahat.\n\n"
                ."*MENGINAP*\nKamar: {$kamar}\n")
            && str_contains($q['message'], "Bagikan hanya kepada tamu yang menginap bersama Anda.\n\nHalaman reservasi:\n{$r->urlStatus()}\n\n"
                ."Pesan makanan:\n{$r->urlPesanMakanan()}\n\nPesan laundry:\n{$r->urlPesanLaundry()}\n\n*AKSES CEK PESANAN*\nKode: {$r->reservation_code}\nToken: *{$r->token()}*\n\n")
            && str_contains($q['message'], "Jangan bagikan token kepada orang lain.\n\nAda pertanyaan?")
            // Nomor yang diisi FO bisa milik tamu lain: tanpa nama pemesan
            && ! str_contains($q['message'], 'Halo') && ! str_contains($q['message'], 'KODE KAMAR'));
        $this->assertTrue(ReservationLog::where('reservation_id', $r->id)->where('note', 'Tautan layanan tamu dikirim ke WhatsApp 0813****6677')->exists());
        $this->assertSame('081299110022', $r->customer->fresh()->phone);

        // Kartu kode kamar sudah dihapus beserta route-nya
        $this->assertFalse(Route::has('staf.check-in.kartu'));
    }

    public function test_KB03_instansi_nomor_kosong_wajib_diisi(): void
    {
        $r = $this->instansi();
        $c = $this->checkIn($r, $r->kodeBukti())->assertSet('hpKode', '');
        $c->call('kirimTautanLayanan')->assertHasErrors(['hpKode' => 'required']);
        $c->set('hpKode', '081277788899')->call('kirimTautanLayanan')->assertHasNoErrors();
        Http::assertSent(fn (Request $q) => $q['target'] === '081277788899' && str_contains((string) $q['message'], $r->fresh()->urlPesanLaundry()));
        // Narahubung tidak berubah
        $this->assertSame('081455500006', $r->customer->fresh()->phone);
    }

    public function test_KB04_kode_bukti_terpisah_diterima_di_check_in_dan_ditolak_di_tempat_lain(): void
    {
        $r = $this->instansi();
        $kode = $r->kodeBukti();
        $this->assertNotSame($r->token(), $kode);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $kode);

        // Token ditolak sebagai kode bukti; kode bukti diterima
        Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('mulaiVerifikasi', $r->id)->set('kodeBukti', $r->token())->call('verifikasi')
            ->assertSee("Kode bukti tidak cocok untuk {$r->reservation_code}. Sisa percobaan: 9.")->assertSet('buktiUntuk', null);
        Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('mulaiVerifikasi', $r->id)->set('kodeBukti', $kode)->call('verifikasi')
            ->assertSet('buktiUntuk', $r->id)->assertSee('data-bukti-terverifikasi', false);
        // Check-in tanpa bukti yang benar ditolak di layanan; token juga ditolak
        $this->expectsTokenDitolak($r);
        auth()->logout();

        // Kode bukti ditolak di Cek pesanan, halaman status, Resto, Laundry, dan pra-pesan
        $this->post(route('cek.cari'), ['kode' => $r->reservation_code, 'kunci' => $kode])->assertSessionHasErrors('kode');
        $this->get(route('reservasi.status', ['kode' => $r->reservation_code, 't' => $kode]))->assertNotFound();
        $this->get(route('menu', ['reservasi' => $r->reservation_code, 't' => $kode]))->assertOk()->assertDontSee('data-banner-prapesan', false)
            ->assertSee(AksesReservasi::TOKEN_SALAH);
        $this->postJson(route('resto.pesan'), ['items' => [], 'reservasi' => $r->reservation_code, 't' => $kode, 'reservation_room_id' => $r->kamarBerlaku()->first()->id,
            'serving_type' => 'room_service', 'jadwal' => '2026-10-06 18:30'])->assertStatus(422);
        $this->get(route('laundry.pesan', ['reservasi' => $r->reservation_code, 't' => str_replace('-', '', $kode)]))->assertOk()
            ->assertSee(AksesReservasi::TOKEN_SALAH)->assertDontSee('Kamar 106');

        // Halaman status menampilkan kode bukti baru tanpa kalimat Cek pesanan; token (setelah disetujui) hanya di kartu Layanan tamu
        $halaman = $this->get($r->urlStatus())->assertOk()->assertSee($kode)
            ->assertSee('Teruskan kode ini kepada staf yang ditugaskan menginap. Tunjukkan di resepsionis bersama KTP saat kedatangan.')
            ->assertDontSee('Kode bukti juga membuka Cek pesanan')->getContent();
        $this->assertSame(1, substr_count(strip_tags($halaman), $r->token()));
        $this->assertStringContainsString('data-token-layanan', $halaman);
    }

    public function test_KB05_persetujuan_instansi_dan_reservasi_langsung_memuat_tautan_pesan_makanan(): void
    {
        $r = $this->instansi();
        // WhatsApp persetujuan ke PIC: tautan reservasi, Pesan makanan, dan keterangan laundry
        Http::assertSent(fn (Request $q) => $q['target'] === '081455500006' && str_contains((string) $q['message'], $r->urlStatus())
            && str_contains((string) $q['message'], "Pesan makanan:\n") && str_contains((string) $q['message'], $r->urlPesanMakanan())
            && str_contains((string) $q['message'], 'Laundry dapat dipesan setelah check-in.'));
        // Kirim ulang bukti dari staf juga memuat tautan reservasi dan Pesan makanan
        $bukti = app(NotifikasiReservasi::class)->teksBukti($r);
        $this->assertStringContainsString("Lihat reservasi:\n".$r->urlStatus(), $bukti);
        $this->assertStringContainsString("Pesan makanan:\n".$r->urlPesanMakanan(), $bukti);

        // Reservasi langsung yang belum check-in: tautan halaman reservasi dan Pesan makanan ke WhatsApp tamu
        $langsung = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Hasan Basri', 'phone' => '081322006677']),
            CarbonImmutable::parse('2026-10-09'), CarbonImmutable::parse('2026-10-11'), [$this->kamar('104')->id], $this->akun('fo'));
        $this->assertSame('confirmed', $langsung->status);
        app(NotifikasiReservasi::class)->reservasiLangsung($langsung);
        Http::assertSent(fn (Request $q) => $q['target'] === '081322006677'
            && str_starts_with((string) $q['message'], "*RESERVASI TERKONFIRMASI · {$langsung->reservation_code}*")
            && str_contains((string) $q['message'], "Halaman reservasi:\n".$langsung->urlStatus())
            && str_contains((string) $q['message'], "Pesan makanan:\n".$langsung->urlPesanMakanan())
            && str_contains((string) $q['message'], 'Laundry dapat dipesan setelah check-in.'));
    }

    /** Layanan check-in menolak token akses sebagai bukti instansi. */
    private function expectsTokenDitolak(Reservation $r): void
    {
        try {
            app(ReservasiService::class)->checkIn($r->fresh(), [], false, null, $this->akun('fo'), $r->access_token);
            $this->fail('Token akses seharusnya ditolak sebagai kode bukti.');
        } catch (ValidationException $e) {
            $this->assertSame('Reservasi instansi hanya bisa check-in setelah bukti pemesanan diverifikasi.', $e->errors()['status'][0]);
        }
        $this->assertSame('confirmed', $r->fresh()->status);
    }
}
