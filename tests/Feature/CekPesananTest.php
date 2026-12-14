<?php

namespace Tests\Feature;

use App\Models\HallBooking;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Keputusan bimbingan: Cek Pesanan seperti cek pesanan tiket pesawat. Tamu tanpa akun hanya melihat satu pesanan dengan
 * kode + nomor WhatsApp pemesan (lihat saja); tidak ada riwayat "Pesanan terakhir" di peramban (cookie wt_pesanan dihapus);
 * riwayat hanya di akun (Pesanan saya). Tautan bertoken dari WhatsApp/email tetap membuka halaman penuh.
 */
class CekPesananTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const COOKIE_LAMA = 'wt_pesanan';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-06 10:00:00');
        $this->siapkanDataContoh();
        $this->withoutVite();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function reservasi(string $kode, string $token, string $hp = '081234567890'): Reservation
    {
        $pelanggan = DB::table('customers')->insertGetId(['full_name' => 'Dian Permata', 'phone' => $hp]);
        $id = DB::table('reservations')->insertGetId(['reservation_code' => $kode, 'customer_id' => $pelanggan, 'booking_channel' => 'online',
            'status' => 'confirmed', 'access_token' => $token, 'created_at' => '2026-10-05 09:00:00']);
        DB::table('reservation_rooms')->insert(['reservation_id' => $id, 'room_type_id' => $this->kamar('201')->room_type_id, 'room_id' => $this->kamar('201')->id,
            'check_in_date' => '2026-10-10', 'check_out_date' => '2026-10-12', 'price_per_night' => 460000, 'status' => 'booked']);

        return Reservation::findOrFail($id);
    }

    public function test_CP01_halaman_hanya_formulir_tanpa_pesanan_terakhir(): void
    {
        $html = $this->get(route('cek'))->assertOk()
            ->assertSee('data-formulir-cek', false)->assertSee('Cek pesanan')
            ->assertSee('Kode pesanan')->assertSee('Nomor WhatsApp pemesan')->assertSee('Cari pesanan')
            ->assertSee('Kode ada di pesan WhatsApp atau email konfirmasi (contoh: RSV-0273, ORD/2026/11/0142, HB-0012)')
            ->assertSee('Pengajuan instansi memakai kode RSV')
            ->assertSee('Punya akun?')->assertSee('untuk melihat semua pesanan Anda.')
            ->assertSee(route('login', ['kembali' => route('pesanan')]), false)
            ->assertDontSee('Pesanan terakhir')->assertDontSee('data-panel-perangkat', false)->assertDontSee('data-dua-panel', false)
            ->assertDontSee('data-tab-cek', false)->assertDontSee('perangkat ini')
            ->getContent();
        // Formulir Cek Pesanan: dua isian wajib (modal masuk/daftar di layout punya isian wajib sendiri)
        $formulir = strstr(strstr($html, 'data-formulir-cek'), '</form>', true);
        $this->assertSame(2, substr_count($formulir, 'aria-required="true"'));
        $this->assertSame(2, substr_count($formulir, 'wt-field-label'));
        // Rute daftar perangkat sudah tidak ada
        $this->assertFalse(Route::has('cek.perangkat.buka'));
        $this->assertFalse(Route::has('cek.lupakan'));
    }

    public function test_CP02_halaman_status_tidak_menyetel_cookie_dan_cookie_lama_dihapus(): void
    {
        $r = $this->reservasi('RSV-0901', 'LK7Q2M9X');

        // Tautan bertoken dari WhatsApp/email: halaman penuh, tanpa mencatat pesanan di peramban
        $this->get($r->urlStatus())->assertOk()->assertSee('RSV-0901')->assertDontSee('Mode lihat saja')->assertCookieMissing(self::COOKIE_LAMA);

        // Cookie wt_pesanan lama yang masih terbawa dihapus di respons (kedaluwarsa)
        $lama = json_encode(['kamar|RSV-0901|LK7Q2M9X']);
        foreach ([route('cek'), route('home'), $r->urlStatus()] as $url) {
            $this->defaultCookies = [];
            $respons = $this->withCookie(self::COOKIE_LAMA, $lama)->get($url)->assertOk();
            $cookie = $respons->getCookie(self::COOKIE_LAMA, false);
            $this->assertNotNull($cookie, $url);
            $this->assertTrue($cookie->isCleared(), $url);
        }
        // Halaman Cek Pesanan dengan cookie lama tetap hanya formulir
        $this->defaultCookies = [];
        $this->withCookie(self::COOKIE_LAMA, $lama)->get(route('cek'))->assertDontSee('RSV-0901')->assertDontSee('Pesanan terakhir');
    }

    public function test_CP03_kode_dan_whatsapp_benar_lihat_saja_salah_ditolak_tanpa_jalan_ke_halaman_penuh(): void
    {
        $r = $this->reservasi('RSV-0902', 'AB12CD34');
        $lihat = route('cek.lihat', ['jenis' => 'reservasi', 'kode' => 'RSV-0902']);

        // Peramban yang sama baru saja membuka tautan bertoken: Cek Pesanan tetap lihat saja
        $this->get($r->urlStatus())->assertOk();
        $this->from(route('cek'))->post(route('cek.cari'), ['kode' => 'RSV-0902', 'kunci' => '0812-3456-7890'])->assertRedirect($lihat);
        $this->get($lihat)->assertOk()->assertSee('Mode lihat saja')->assertDontSee('AB12CD34')->assertDontSee('AB12-CD34')->assertDontSee('Ya, batalkan');
        // Halaman penuh tanpa token di URL tetap tidak bisa dibuka
        $this->get(route('reservasi.status', ['kode' => 'RSV-0902']))->assertNotFound();

        // Nomor WhatsApp salah: ditolak, tanpa izin lihat
        session()->flush();
        $this->from(route('cek'))->post(route('cek.cari'), ['kode' => 'RSV-0902', 'kunci' => '089999999999'])
            ->assertRedirect(route('cek'))->assertSessionHasErrors(['kode' => 'Kode pesanan atau nomor WhatsApp tidak cocok. Periksa lagi pesan konfirmasi Anda.']);
        $this->get($lihat)->assertRedirect(route('cek'));
    }

    public function test_CP04_pengguna_masuk_diarahkan_ke_pesanan_saya_dan_pemilik_ke_halaman_penuh(): void
    {
        $r = $this->reservasi('RSV-0903', 'EF56GH78');
        $akun = $this->akun('customer');
        $this->actingAs($akun)->get(route('cek'))->assertRedirect(route('pesanan'));

        // Akun pemilik yang mencari pesanannya sendiri: halaman penuh lewat akunnya
        $r->customer->update(['user_id' => $akun->id]);
        $this->actingAs($akun)->from(route('cek'))->post(route('cek.cari'), ['kode' => 'RSV-0903', 'kunci' => '081234567890'])->assertRedirect($r->urlStatus());
    }

    public function test_CP05_cari_semua_jenis_pesanan_dengan_kode_dan_nomor_whatsapp(): void
    {
        // Banyak percobaan dalam satu tes; batas 10 per menit diuji terpisah
        $this->withoutMiddleware(ThrottleRequests::class);
        $r = $this->reservasi('RSV-0908', 'FFFF6666');
        ServiceOrder::create(['order_code' => 'ORD/2026/10/0084', 'customer_id' => $r->customer_id, 'order_type' => 'outside_guest',
            'serving_type' => 'take_away', 'payment_mode' => 'pay_now', 'order_date' => '2026-10-06 09:00:00', 'status' => 'pending', 'access_token' => str_repeat('a', 40)]);
        DB::table('halls')->insertOrIgnore(['id' => 1, 'name' => 'Aula Utama', 'capacity' => 100, 'is_active' => 1]);
        HallBooking::create(['booking_code' => 'HB-0007', 'hall_id' => 1, 'customer_id' => $r->customer_id, 'start_at' => '2026-10-20 08:00:00',
            'end_at' => '2026-10-20 12:00:00', 'rental_price' => 0, 'purpose' => 'Rapat kerja', 'status' => 'pending']);
        $cari = fn (string $kode, string $kunci) => $this->from(route('cek'))->post(route('cek.cari'), ['kode' => $kode, 'kunci' => $kunci]);

        // Reservasi: nomor WhatsApp (format apa pun) atau token 8 karakter, hasilnya lihat saja
        $cari('rsv0908', '+62 812-3456-7890')->assertRedirect(route('cek.lihat', ['jenis' => 'reservasi', 'kode' => 'RSV-0908']));
        $cari('RSV-0908', 'ffff-6666')->assertRedirect(route('cek.lihat', ['jenis' => 'reservasi', 'kode' => 'RSV-0908']));
        // Makanan/laundry: ORD dengan garis miring, tanda hubung, atau tanpa pemisah
        foreach (['ORD/2026/10/0084', 'ord-2026-10-0084', 'ORD2026100084'] as $kode) {
            $cari($kode, '081234567890')->assertRedirect(route('cek.lihat', ['jenis' => 'makanan', 'kode' => 'ORD-2026-10-0084']));
        }
        // Aula: kartu lihat saja sekali di halaman Cek Pesanan
        $cari('hb-0007', '6281234567890')->assertRedirect(route('cek'))->assertCookieMissing(self::COOKIE_LAMA);
        $this->get(route('cek'))->assertSee('data-hasil-aula', false)->assertSee('HB-0007');

        // Nomor salah, token untuk pesanan non-kamar, atau kode tak dikenal: pesan yang sama tanpa membocorkan mana yang salah
        foreach ([['RSV-0908', '089999999999'], ['ORD/2026/10/0084', 'FFFF6666'], ['HB-0007', '0812'], ['XYZ-1', '081234567890']] as [$kode, $kunci]) {
            $cari($kode, $kunci)->assertRedirect(route('cek'))->assertSessionHasErrors(['kode' => 'Kode pesanan atau nomor WhatsApp tidak cocok. Periksa lagi pesan konfirmasi Anda.']);
        }
        $this->from(route('cek'))->post(route('cek.cari'), [])->assertSessionHasErrors(['kode' => 'Isi kode pesanan.', 'kunci' => 'Isi nomor WhatsApp pemesan.']);
    }

    public function test_CP06_pencarian_dibatasi_sepuluh_kali_per_menit(): void
    {
        foreach (range(1, 10) as $n) {
            $this->from(route('cek'))->post(route('cek.cari'), ['kode' => 'RSV-0999', 'kunci' => '081234567890'])->assertRedirect(route('cek'));
        }
        $this->from(route('cek'))->post(route('cek.cari'), ['kode' => 'RSV-0999', 'kunci' => '081234567890'])->assertStatus(429);
    }
}
