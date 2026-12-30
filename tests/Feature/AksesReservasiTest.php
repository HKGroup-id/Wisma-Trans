<?php

namespace Tests\Feature;

use App\Contracts\BayarOnline;
use App\Livewire\Staf\Layanan\PapanPesanan;
use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Tamu\PesanKamar;
use App\Livewire\Tamu\PesanLaundry;
use App\Livewire\Tamu\SewaAula;
use App\Models\Customer;
use App\Models\Hall;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Layanan\PesananMakananService;
use App\Services\Reservasi\AksesReservasi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Akses layanan tamu lewat TOKEN RESERVASI (AksesReservasi): tautan /resto?reservasi=&t= dan /laundry/pesan?reservasi=&t=,
 * session bersama Resto ↔ Laundry, aturan per status reservasi, batas token salah, saran masuk dan ajakan akun.
 * RSV-0101 (Budi Santoso, akun budi@contoh.id) menginap di kamar 205 dan 206 (token LK7Q2M9X); RSV-0102 (tamu tanpa
 * akun) di kamar 210 (token CCCC4444). Waktu acuan Selasa, 6 Okt 2026 10.00 WITA.
 */
class AksesReservasiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const BUDI = 12;

    private const SARAN = 'Sudah punya akun?';

    /** Judul pop-up x-tawaran-akun (Resto, Laundry, Aula). */
    private const POPUP = 'Pesan lebih praktis dengan akun Anda';

    private const AJAKAN = 'Ingin memantau pesanan ini dari akun?';

    private Service $nasi;

    private Reservation $budi;

    private Reservation $lain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Carbon::setTestNow('2026-10-06 10:00:00');
        config(['services.fonnte.token' => 'uji-fonnte', 'services.midtrans.server_key' => 'uji-server-key', 'services.midtrans.client_key' => 'uji-client-key']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->app->instance(PembayaranMidtrans::class, new class extends PembayaranMidtrans
        {
            public array $dibuat = [];

            public function buatTagihan(BayarOnline $order, string $metode): array
            {
                $this->dibuat[] = $metode;
                $tagihan = ['metode' => $metode, 'order_id' => 'WT-UJI', 'jumlah' => $order->jumlahBayar(), 'nomor' => '8277000012345678', 'kode_perusahaan' => null, 'qr' => null];
                Cache::put(PembayaranMidtrans::kunci($order, 'tagihan'), $tagihan);

                return $tagihan;
            }

            public function sinkronkan(BayarOnline $order): void {}

            public function akhiriTagihan(BayarOnline $x): void {}
        });

        $this->nasi = Service::create(['code' => 'F-NG', 'name' => 'Nasi Goreng', 'category' => 'fnb', 'menu_group' => 'Makanan Utama',
            'department' => 'fnb', 'unit' => 'porsi', 'price' => 35000, 'is_active' => true]);
        Service::create(['code' => 'L-KG', 'name' => 'Laundry Kiloan', 'category' => 'laundry', 'menu_group' => 'Laundry',
            'department' => 'housekeeping', 'unit' => 'kg', 'price' => 15000, 'is_active' => true]);
        $this->budi = $this->reservasi('RSV-0101', 'LK7Q2M9X', 'checked_in', ['205' => 'checked_in', '206' => 'checked_in', '207' => 'moved'], self::BUDI);
        $this->lain = $this->reservasi('RSV-0102', 'CCCC4444', 'checked_in', ['210' => 'checked_in']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reservasi(string $kode, string $token, string $status, array $kamar, ?int $akun = null, string $masuk = '2026-10-05', string $keluar = '2026-10-14'): Reservation
    {
        $tamu = $akun
            ? Customer::firstOrCreate(['user_id' => $akun], ['full_name' => 'Budi Santoso', 'phone' => '081355501010'])
            : Customer::create(['full_name' => 'Tamu '.$kode, 'phone' => '0813'.random_int(10000000, 99999999)]);
        $id = DB::table('reservations')->insertGetId([
            'reservation_code' => $kode, 'customer_id' => $tamu->id, 'booking_channel' => 'walk_in', 'status' => $status, 'access_token' => $token,
        ]);
        foreach ($kamar as $nomor => $st) {
            ReservationRoom::create([
                'reservation_id' => $id, 'room_type_id' => $this->kamar((string) $nomor)->room_type_id, 'room_id' => $this->kamar((string) $nomor)->id,
                'check_in_date' => $masuk, 'check_out_date' => $keluar, 'price_per_night' => 460000, 'status' => $st,
            ]);
        }

        return Reservation::with('rooms', 'customer')->find($id);
    }

    private function baris(Reservation $r, string $nomor): ReservationRoom
    {
        return $r->rooms->firstWhere('room_id', $this->kamar($nomor)->id);
    }

    /** Buka Resto lewat tautan bertoken reservasi (menyimpan reservasi di session). */
    private function bukaResto(Reservation $r, ?string $token = null)
    {
        $hasil = $this->get(route('menu', ['reservasi' => $r->reservation_code, 't' => $token ?? $r->access_token]));
        // Nomor WhatsApp pemesan dianggap sudah dikonfirmasi (diuji tersendiri di VerifikasiHpTest)
        if (session(AksesReservasi::SESI)) {
            $this->konfirmasiHp((int) session(AksesReservasi::SESI));
        }

        return $hasil;
    }

    private function pesan(array $isi)
    {
        return $this->postJson(route('resto.pesan'), $isi + ['items' => [['id' => $this->nasi->id, 'qty' => 2, 'note' => 'tidak pedas']], 'note' => null]);
    }

    private function pesanKamar(ReservationRoom $baris, string $tagih = 'kamar', array $tambahan = [])
    {
        return $this->pesan($tambahan + ['reservation_room_id' => $baris->id, 'tagih' => $tagih,
            'serving_type' => 'room_service', 'metode' => $tagih === 'sekarang' ? 'bca_va' : null]);
    }

    private function budiUser(): User
    {
        return User::find(self::BUDI);
    }

    /** Isian "Token reservasi" di tab Tamu menginap (Resto). */
    private function cekToken(string $token)
    {
        $hasil = $this->postJson(route('resto.token'), ['token' => $token]);
        if ($hasil->isOk()) {
            $this->konfirmasiHp((int) session(AksesReservasi::SESI));
        }

        return $hasil;
    }

    /* ---------- 1. Aturan akses per status reservasi ---------- */

    public function test_01_menunggu_uang_muka_tanpa_pilihan_menginap_dan_pesanan_ke_kamar_ditolak(): void
    {
        $r = $this->reservasi('RSV-0110', 'GGGG8888', 'pending_payment', ['208' => 'booked'], null, '2026-10-08', '2026-10-10');

        $this->bukaResto($r)->assertOk()->assertViewHas('jenisAwal', 'luar')->assertViewHas('reservasi', fn ($d) => $d->isEmpty())
            ->assertSee(AksesReservasi::BELUM)->assertDontSee('data-banner-prapesan', false)->assertDontSee('data-banner-menginap', false);
        // Tautan tersimpan di session, tetapi pesanan dengan reservation_room_id ditolak
        $this->assertSame($r->id, session(AksesReservasi::SESI));
        $this->pesanKamar($this->baris($r, '208'), 'kamar', ['jadwal' => '2026-10-08 18:00'])
            ->assertUnprocessable()->assertJsonPath('pesan', AksesReservasi::TIDAK_BOLEH);
        $this->pesanKamar($this->baris($r, '208'), 'kamar', ['reservasi' => $r->reservation_code, 't' => $r->access_token])->assertUnprocessable();
        // Isian token: token reservasi yang belum terkonfirmasi tidak bisa dipakai
        $this->cekToken('gggg-8888')->assertUnprocessable()->assertJsonPath('pesan', AksesReservasi::TOKEN_TIDAK_BISA);
        Livewire::test(PesanLaundry::class)->set('token', 'GGGG8888')->call('cekToken')
            ->assertHasErrors('token')->assertSee(AksesReservasi::TOKEN_TIDAK_BISA)->assertDontSee('data-ringkasan-reservasi', false);
        $this->assertSame(0, ServiceOrder::count());

        // Tetap bisa memesan sebagai tamu luar (bayar online: wajib masuk, WajibMasukBayar)
        $this->pastikanTamuMasuk();
        $this->pesan(['name' => 'Dian Permata', 'phone' => '081234567890', 'serving_type' => 'take_away', 'metode' => 'bca_va'])->assertOk();
        $this->assertSame('outside_guest', ServiceOrder::sole()->order_type);
    }

    public function test_02_token_terkonfirmasi_daftar_kamar_dan_hanya_pra_pesan(): void
    {
        $r = $this->reservasi('RSV-0111', 'HHHH9999', 'confirmed', ['208' => 'booked', '209' => 'booked'], null, '2026-10-08', '2026-10-10');
        // Satu kamar belum ditetapkan nomornya: tampil nama tipe
        $tanpaNomor = ReservationRoom::create(['reservation_id' => $r->id, 'room_type_id' => $this->kamar('208')->room_type_id, 'room_id' => null,
            'check_in_date' => '2026-10-08', 'check_out_date' => '2026-10-10', 'price_per_night' => 460000, 'status' => 'booked']);
        $r->customer->update(['full_name' => 'Rachel Amanda Putri']);
        $tipe = $this->kamar('208')->roomType->name;

        // Token dengan huruf kecil dan tanda hubung tetap cocok
        $res = $this->cekToken(' hhhh-9999 ')->assertOk()->assertJsonPath('kode', 'RSV-0111')->json('reservasi.0');
        $this->assertSame($r->id, session(AksesReservasi::SESI));
        $this->assertSame(['RSV-0111', 'Rachel A.', 'prapesan', 'Belum check-in · pra-pesan', true],
            [$res['kode'], $res['nama'], $res['tahap'], $res['status'], $res['sesi']]);
        $this->assertSame(['Kamar 208 · '.$tipe, 'Kamar 209 · '.$this->kamar('209')->roomType->name, $tipe], collect($res['kamar'])->pluck('label')->all());
        $this->assertSame($tanpaNomor->id, $res['kamar'][2]['id']);
        // Pra-pesan: jadwal hanya di rentang jam check-in hari kedatangan sampai jam check-out
        $this->assertSame('2026-10-08', $res['jadwal'][0]['tanggal']);
        $this->assertSame('2026-10-10', end($res['jadwal'])['tanggal']);
        $this->assertStringStartsWith('Pra-pesan untuk kedatangan', $res['keterangan']);

        // Halaman Resto setelah token cocok: tab Tamu menginap, ringkasan, keterangan Antar ke kamar
        $this->get(route('menu'))->assertOk()->assertViewHas('jenisAwal', 'menginap')->assertViewHas('reservasiAwal', 'RSV-0111')
            ->assertSee('Tamu menginap')->assertDontSee('Sedang menginap</button>', false)->assertSee('Diantar setelah Anda check-in');

        // Pra-pesan terjadwal ke kamar yang dipilih; pesan sekarang dan jadwal sebelum jam check-in ditolak
        $this->pesanKamar($this->baris($r, '209'), 'kamar', ['jadwal' => '2026-10-08 18:00'])->assertOk();
        $o = ServiceOrder::sole();
        $this->assertSame(['in_house', 'charge_to_room', $this->baris($r, '209')->id, '2026-10-08 18:00'],
            [$o->order_type, $o->payment_mode, $o->reservation_room_id, $o->order_date->format('Y-m-d H:i')]);
        $this->pesanKamar($this->baris($r, '209'))->assertUnprocessable()->assertJsonValidationErrors('jadwal');
        $this->pesanKamar($this->baris($r, '209'), 'kamar', ['jadwal' => '2026-10-07 18:00'])->assertUnprocessable()->assertJsonValidationErrors('jadwal');
        $this->pesan(['reservation_room_id' => $tanpaNomor->id, 'tagih' => 'kamar', 'serving_type' => 'room_service', 'jadwal' => '2026-10-09 07:00'])->assertOk();
        $this->assertSame(2, ServiceOrder::count());
    }

    public function test_02b_laundry_dengan_token_terkonfirmasi_tidak_bisa_dikirim(): void
    {
        $r = $this->reservasi('RSV-0111', 'HHHH9999', 'confirmed', ['208' => 'booked'], null, '2026-10-08', '2026-10-10');

        Livewire::test(PesanLaundry::class)->assertSee('Tamu menginap')->assertSee('Token reservasi')->assertSee('Lupa token?')
            ->set('token', 'hhhh9999')->call('cekToken')->assertHasNoErrors()
            ->assertSee('data-ringkasan-reservasi', false)->assertSee('RSV-0111')->assertSee('Belum check-in · pra-pesan')
            ->assertSee(AksesReservasi::LAUNDRY_NANTI)->assertSee('data-laundry-nanti', false)
            ->assertSeeHtml('disabled data-kirim-laundry')
            ->set('kamar', (string) $this->baris($r, '208')->id)->call('kirim')->assertHasErrors('kamar');
        $this->assertSame(0, ServiceOrder::count());
    }

    public function test_03_token_check_in_pesan_sekarang_dan_tagih_ke_kamar(): void
    {
        $res = $this->cekToken('lk7q2m9x')->assertOk()->json('reservasi.0');
        $this->assertSame(['menginap', 'Sedang menginap'], [$res['tahap'], $res['status']]);
        $this->assertSame(['Kamar 205', 'Kamar 206'], collect($res['kamar'])->pluck('label')->map(fn ($l) => explode(' · ', $l)[0])->all());
        $this->get(route('menu'))->assertOk()->assertViewHas('jenisAwal', 'menginap')->assertDontSee('Budi Santoso');

        // Pesan sekarang (tanpa jadwal) dan masuk tagihan kamar
        $this->pesanKamar($this->baris($this->budi, '205'))->assertOk()->assertJsonStructure(['status_url']);
        $o = ServiceOrder::sole();
        $this->assertSame(['in_house', 'charge_to_room', null, $this->baris($this->budi, '205')->id, $this->budi->customer_id, 'room_service'],
            [$o->order_type, $o->payment_mode, $o->invoice_id, $o->reservation_room_id, $o->customer_id, $o->serving_type]);
        $this->assertSame([], app(PembayaranMidtrans::class)->dibuat);
        $this->assertTrue(PesananMakananService::diDapur()->whereKey($o->id)->exists());
        Livewire::actingAs($this->akun('fnb'))->test(PapanPesanan::class)->assertSee('Kamar 205 · Antar ke kamar')->assertSee('Tagihan kamar');
        auth()->logout();

        // Laundry ke kamar lewat tautan bertoken (langsung ringkasan dan pilihan kamar, tanpa isian token)
        $this->flushSession();
        $this->konfirmasiHp($this->lain);
        Livewire::withQueryParams(['reservasi' => $this->lain->reservation_code, 't' => strtolower($this->lain->access_token)])->test(PesanLaundry::class)
            ->assertDontSee('id="token-laundry"', false)->assertSee('Sedang menginap')
            ->assertSee('Kamar 210')->assertSet('kamar', (string) $this->baris($this->lain, '210')->id)
            ->set('tagih', 'kamar')->call('kirim')->assertHasNoErrors();
        $laundry = ServiceOrder::latest('id')->first();
        $this->assertSame(['in_house', 'charge_to_room', $this->baris($this->lain, '210')->id],
            [$laundry->order_type, $laundry->payment_mode, $laundry->reservation_room_id]);
    }

    public function test_03b_bayar_sekarang_menunggu_lunas(): void
    {
        $this->bukaResto($this->budi)->assertOk();
        // Bayar sekarang wajib masuk dengan akun pemesan reservasi (WajibMasukBayar)
        $this->actingAs($this->budiUser());
        $this->pesanKamar($this->baris($this->budi, '206'), 'sekarang', ['serving_type' => 'dine_in'])->assertOk();

        $o = ServiceOrder::with('invoice')->sole();
        $this->assertSame(['in_house', 'pay_now', 'issued', 70000.0], [$o->order_type, $o->payment_mode, $o->invoice->status, (float) $o->invoice->total_amount]);
        $this->assertSame(['bca_va'], app(PembayaranMidtrans::class)->dibuat);
        $this->assertFalse(PesananMakananService::diDapur()->whereKey($o->id)->exists());
    }

    public function test_04_selesai_ditolak(): void
    {
        $selesai = $this->reservasi('RSV-0112', 'JJJJ2222', 'checked_out', ['211' => 'checked_out']);

        $this->cekToken('JJJJ-2222')->assertUnprocessable()->assertJsonPath('pesan', AksesReservasi::TOKEN_TIDAK_BISA);
        $this->bukaResto($selesai)->assertOk()->assertViewHas('jenisAwal', 'luar')->assertSee('Masa menginap sudah selesai.');
        $this->pesanKamar($this->baris($selesai, '211'))->assertUnprocessable()->assertJsonPath('pesan', AksesReservasi::TIDAK_BOLEH);
        Livewire::test(PesanLaundry::class)->assertSee('Masa menginap sudah selesai.')->assertDontSee('Kamar 211');

        // Reservasi yang check-out setelah token cocok: session tidak bisa dipakai lagi
        $this->cekToken('CCCC4444')->assertOk();
        $halaman = Livewire::test(PesanLaundry::class)->assertSee('Kamar 210');
        $this->lain->update(['status' => 'checked_out']);
        $this->pesanKamar($this->baris($this->lain, '210'))->assertUnprocessable();
        $halaman->set('tagih', 'kamar')->call('kirim')->assertHasErrors('kamar');
        $this->assertSame(0, ServiceOrder::count());
    }

    public function test_05_kamar_reservasi_lain_dan_kamar_pindah_ditolak(): void
    {
        $tolak = fn ($respon) => $respon->assertUnprocessable()->assertJsonPath('pesan', AksesReservasi::TIDAK_BOLEH);

        // Tanpa token di session
        $tolak($this->pesanKamar($this->baris($this->budi, '205')));
        // Token RSV-0101, tetapi reservation_room_id milik RSV-0102
        $this->cekToken('LK7Q-2M9X')->assertOk();
        $tolak($this->pesanKamar($this->baris($this->lain, '210')));
        // Kamar yang sudah pindah
        $tolak($this->pesanKamar($this->baris($this->budi, '207')));
        $this->assertSame(0, ServiceOrder::count());
    }

    public function test_06_akun_pemilik_beberapa_reservasi_dan_akun_lain_ditolak(): void
    {
        $this->actingAs($this->budiUser())->get(route('menu'))->assertOk()->assertViewHas('jenisAwal', 'menginap')
            ->assertViewHas('reservasi', fn ($d) => $d->pluck('kode')->all() === ['RSV-0101'])->assertViewHas('reservasiAwal', 'RSV-0101');
        $this->actingAs($this->budiUser())->pesanKamar($this->baris($this->budi, '205'))->assertOk();
        $this->assertSame('in_house', ServiceOrder::sole()->order_type);

        // Dua reservasi aktif milik akun: pilih reservasi dulu
        $this->reservasi('RSV-0105', 'DDDD5555', 'confirmed', ['208' => 'booked'], self::BUDI, '2026-10-20', '2026-10-22');
        $this->actingAs($this->budiUser())->get(route('menu'))->assertOk()
            ->assertViewHas('reservasi', fn ($d) => $d->pluck('kode')->all() === ['RSV-0101', 'RSV-0105'])->assertViewHas('reservasiAwal', null)
            ->assertSee('Pilih reservasi');
        Livewire::actingAs($this->budiUser())->test(PesanLaundry::class)->assertSee('Pilih reservasi')->assertSet('reservasiKode', '')
            ->call('pilihReservasi', 'RSV-0101')->assertSee('Kamar 205')->assertSee('Kamar 206');

        $this->actingAs($this->akun('customer'))->get(route('menu'))->assertViewHas('reservasi', fn ($d) => $d->isEmpty());
        $this->actingAs($this->akun('customer'))->pesanKamar($this->baris($this->budi, '205'))->assertUnprocessable();

        // Tamu luar: antar ke kamar tetap tidak tersedia
        $this->pesan(['name' => 'Dian Permata', 'phone' => '081234567890', 'serving_type' => 'room_service', 'metode' => 'bca_va'])
            ->assertUnprocessable()->assertJsonValidationErrors(['serving_type' => 'Antar ke kamar hanya untuk tamu yang sedang menginap.']);
        $this->assertSame(1, ServiceOrder::count());
    }

    /* ---------- 2. Token salah dan batas percobaan ---------- */

    public function test_07_token_salah_ditolak_dan_percobaan_kesebelas_429(): void
    {
        $this->cekToken('ZZZZ-9999')->assertUnprocessable()->assertJsonPath('pesan', AksesReservasi::TOKEN_TIDAK_COCOK);
        $this->cekToken('ABC')->assertUnprocessable()->assertJsonPath('pesan', AksesReservasi::TOKEN_TIDAK_COCOK);
        for ($i = 0; $i < 8; $i++) {
            $this->cekToken('ZZZZ9999')->assertUnprocessable();
        }
        $this->assertNull(session(AksesReservasi::SESI));
        // Percobaan ke-11 dalam satu menit: 429 dengan sisa detik, walaupun tokennya benar
        $this->assertMatchesRegularExpression('/^Terlalu banyak percobaan\. Coba lagi dalam \d+ detik\.$/',
            $this->cekToken('LK7Q2M9X')->assertTooManyRequests()->json('pesan'));
        Livewire::test(PesanLaundry::class)->set('token', 'LK7Q2M9X')->call('cekToken')->assertHasErrors('token')->assertSee('Terlalu banyak percobaan.');
        $this->bukaResto($this->budi)->assertTooManyRequests();
        $this->pesanKamar($this->baris($this->budi, '205'), 'kamar', ['reservasi' => 'RSV-0101', 't' => 'SALAH123'])->assertTooManyRequests();

        // Semenit kemudian bisa lagi; tautan dengan token salah juga ditolak
        Carbon::setTestNow('2026-10-06 10:01:30');
        $this->cekToken('LK7Q2M9X')->assertOk();
        $this->get(route('menu', ['reservasi' => 'RSV-0101', 't' => 'SALAH123']))->assertOk()->assertSee(AksesReservasi::TOKEN_SALAH);
    }

    /* ---------- 3. Session bersama Resto dan Laundry ---------- */

    public function test_08_laundry_mengenali_reservasi_dari_resto_lewat_session_dan_ganti_token(): void
    {
        // Tanpa token dan tanpa akun: isian token dan tautan ke Cek Pesanan
        Livewire::test(PesanLaundry::class)->assertSee('Token reservasi')->assertSee(route('cek'))->assertDontSee('Kamar 205');
        $this->get(route('menu'))->assertOk()->assertSee('data-isian-token', false)->assertSee('Lupa token?');

        $this->cekToken('lk7q-2m9x')->assertOk();
        Livewire::test(PesanLaundry::class)->assertSee('Kamar 205')->assertSee('Kamar 206')->assertSee('Ganti token')->assertDontSee('id="token-laundry"', false)
            ->set('kamar', (string) $this->baris($this->budi, '206')->id)->set('tagih', 'kamar')->call('kirim')->assertHasNoErrors();
        $this->assertSame([$this->baris($this->budi, '206')->id, 'charge_to_room'], [ServiceOrder::sole()->reservation_room_id, ServiceOrder::sole()->payment_mode]);

        // Ganti token menghapus session
        Livewire::test(PesanLaundry::class)->call('gantiToken')->assertSee('id="token-laundry"', false)->assertDontSee('Kamar 205');
        $this->assertNull(session(AksesReservasi::SESI));
        $this->cekToken('LK7Q2M9X')->assertOk();
        $this->postJson(route('resto.token.lupakan'))->assertOk()->assertJsonPath('reservasi', []);
        $this->assertNull(session(AksesReservasi::SESI));

        // Dibuka di Laundry lewat tautan, Resto mengenali reservasi yang sama
        $this->konfirmasiHp($this->lain);
        Livewire::withQueryParams(['reservasi' => $this->lain->reservation_code, 't' => $this->lain->access_token])->test(PesanLaundry::class)->assertSee('Kamar 210');
        $this->get(route('menu'))->assertOk()->assertViewHas('jenisAwal', 'menginap')->assertViewHas('reservasiAwal', 'RSV-0102');
    }

    /* ---------- 4. Aula, saran masuk, dan ajakan akun ---------- */

    public function test_09_aula_tanpa_tagih_ke_kamar_dan_tetap_bisa_diajukan_tanpa_login(): void
    {
        Hall::create(['name' => 'Aula Utama', 'capacity' => 150, 'description' => 'Aula serbaguna', 'is_active' => true]);
        $this->get(route('aula.ajukan'))->assertOk()->assertDontSee('Tagihkan ke kamar')->assertDontSee('Nomor kamar');

        // Pengajuan aula wajib masuk akun (Aula tahap 1): tamu belum masuk diminta masuk dulu
        $this->get(route('aula.ajukan'))->assertSee('data-buka-masuk-otomatis', false);
        Livewire::actingAs($this->akun('customer'))->test(SewaAula::class)->set('tanggal', '2026-10-17')->set('jamMulai', '08:00')->set('jamSelesai', '12:00')
            ->set('peserta', '80')->set('keperluan', 'Syukuran keluarga')->set('nama', 'Abdul Rahman')->set('hp', '081244556677')->set('email', 'abdul.rahman@contoh.id')
            ->call('kirim')->assertHasNoErrors()->assertSee('terkirim')->assertSee('081244556677');
    }

    public function test_10_saran_masuk_di_setiap_formulir_pemesanan(): void
    {
        Hall::create(['name' => 'Aula Utama', 'capacity' => 150, 'description' => 'Aula serbaguna', 'is_active' => true]);
        $kamar = fn () => Livewire::withQueryParams(['masuk' => '2026-10-10', 'keluar' => '2026-10-13', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'dlx']);

        // Pesan kamar tidak lagi menawarkan masuk di kartu Data pemesan: tamu diminta masuk saat Lanjutkan pemesanan
        $kamar()->assertDontSee(self::SARAN);
        $this->get(route('menu'))->assertOk()->assertSee(self::POPUP)->assertSee('Data pemesan terisi otomatis')
            ->assertSee('Masuk dengan akun yang dipakai saat memesan kamar, tanpa tautan reservasi.');
        Livewire::test(PesanLaundry::class)->assertSee(self::POPUP)->assertSee('Kamar Anda tampil otomatis, tanpa perlu membuka tautan reservasi.')
            ->set('jenis', 'luar')->assertSee(self::POPUP)->assertSee('Status laundry terpantau');
        // Aula wajib masuk akun: tanpa pop-up tawaran, jendela masuk dibuka otomatis
        $this->get(route('aula.ajukan'))->assertOk()->assertDontSee(self::POPUP)->assertSee('data-buka-masuk-otomatis', false);
        $this->get(route('instansi'))->assertOk()->assertSee(self::SARAN);

        $this->actingAs($this->akun('customer'));
        $kamar()->assertDontSee(self::SARAN);
        $this->get(route('menu'))->assertOk()->assertDontSee(self::POPUP);
        Livewire::test(PesanLaundry::class)->assertDontSee(self::POPUP)->set('jenis', 'luar')->assertDontSee(self::POPUP);
    }

    public function test_11_ajakan_akun_setelah_memesan(): void
    {
        // Pesanan dibayar online sekarang wajib masuk (WajibMasukBayar), jadi ajakan akun hanya untuk pesanan tanpa akun:
        // pesanan tamu menginap yang ditagihkan ke kamar, nomor dari pemesan reservasi
        $this->bukaResto($this->lain)->assertOk();
        $this->pesanKamar($this->baris($this->lain, '210'))->assertOk();
        $this->get(ServiceOrder::latest('id')->first()->urlStatus())->assertOk()->assertSee(self::AJAKAN)->assertSee($this->lain->customer->phone);
    }

    /* ---------- 5. Pesanan saya dan halaman reservasi ---------- */

    public function test_12_tombol_layanan_di_pesanan_saya_dan_halaman_reservasi(): void
    {
        $akan = $this->reservasi('RSV-0105', 'DDDD5555', 'confirmed', ['208' => 'booked'], self::BUDI, '2026-10-08', '2026-10-10');
        $this->reservasi('RSV-0106', 'EEEE6666', 'checked_out', ['209' => 'checked_out'], self::BUDI);

        $this->actingAs($this->budiUser())->get(route('pesanan'))->assertOk()
            ->assertSeeInOrder(['RSV-0101 · Kamar 205, 206', 'Pesan makanan', 'Pesan laundry'])
            ->assertSee(e($this->budi->urlPesanMakanan()), false)->assertSee(e($this->budi->urlPesanLaundry()), false)
            ->assertDontSee('RSV-0105 · Kamar');

        // Halaman reservasi sedang menginap: teks, Pesan makanan dan Pesan laundry, token dengan tombol Salin
        auth()->logout();
        $this->get($this->budi->urlStatus())->assertOk()->assertSee('data-layanan-tamu', false)
            ->assertSee('Pesan makanan dan laundry ke kamar selama menginap.')
            ->assertSee(e($this->budi->urlPesanMakanan()), false)->assertSee(e($this->budi->urlPesanLaundry()), false)->assertSee('Pesan laundry')
            ->assertSee('data-token-layanan', false)->assertSee('LK7Q-2M9X')->assertSee('Salin')
            ->assertSee('Gunakan token ini untuk memesan di halaman Resto atau Laundry. Bisa juga menggunakan QR untuk memesan Resto dan Laundry.');
        // Terkonfirmasi: hanya Pesan makanan; tanpa Pesan laundry dan tanpa keterangan laundry
        $this->get($akan->urlStatus())->assertOk()->assertSee('Pesan makanan untuk disiapkan saat Anda tiba.')->assertSee(e($akan->urlPesanMakanan()), false)
            ->assertSee('DDDD-5555')->assertDontSee('Pesan laundry')->assertDontSee('Laundry tersedia setelah check-in')
            ->assertDontSee('Laundry bisa dipesan setelah check-in')->assertDontSee(e($akan->urlPesanLaundry()), false);
        // Selesai: tanpa tombol layanan
        $this->get(Reservation::where('reservation_code', 'RSV-0106')->first()->urlStatus())->assertOk()->assertDontSee('data-layanan-tamu', false);
    }

    /* ---------- 6. WhatsApp saat check-in ---------- */

    public function test_13_check_in_mengirim_tautan_layanan(): void
    {
        $fo = $this->akun('fo');
        $r = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Hasan Basri', 'phone' => '081322006677']),
            CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-08'), [$this->kamar('104')->id], $fo);
        Carbon::setTestNow('2026-10-06 15:00:00');

        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        Livewire::actingAs($fo)->test(CheckIn::class)->call('open', $r->id)->set('ktpDitahan', false)->call('simpan')->assertHasNoErrors();
        $r->refresh();
        Http::assertSent(fn (Request $q) => (string) $q['message'] === "*SELAMAT DATANG · {$r->reservation_code}*\n"
            ."Halo Hasan, selamat datang di Wisma Trans. Selamat beristirahat.\n\n"
            ."*MENGINAP*\nKamar: 104\nCheck-out: Kam, 8 Okt 2026, paling lambat pukul 12.00 WITA\n\n"
            ."Pesan makanan dan laundry ke kamar lewat tautan ini selama menginap. Bagikan hanya kepada tamu yang menginap bersama Anda.\n\n"
            ."Halaman reservasi:\n".$r->urlStatus()."\n\n"
            ."Pesan makanan:\n".route('menu', ['reservasi' => $r->reservation_code, 't' => $r->access_token])."\n\n"
            ."Pesan laundry:\n".route('laundry.pesan', ['reservasi' => $r->reservation_code, 't' => $r->access_token])."\n\n"
            ."*AKSES CEK PESANAN*\nKode: {$r->reservation_code}\nToken: *{$r->token()}*\n\n"
            .'Pakai kode dan token ini di menu Cek pesanan, serta untuk memesan makanan dan laundry. Jangan bagikan token kepada orang lain.'."\n\n"
            .'Ada pertanyaan? Hubungi resepsionis 0822-9222-4111.');
    }

    public function test_13b_gagal_kirim_whatsapp_tidak_membatalkan_check_in(): void
    {
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => false], 500)]);
        $fo = $this->akun('fo');
        $r = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Hasan Basri', 'phone' => '081322006677']),
            CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-08'), [$this->kamar('104')->id], $fo);
        Carbon::setTestNow('2026-10-06 15:00:00');

        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        Livewire::actingAs($fo)->test(CheckIn::class)->call('open', $r->id)->set('ktpDitahan', false)->call('simpan')->assertHasNoErrors();
        $this->assertSame('checked_in', $r->fresh()->status);
    }
}
