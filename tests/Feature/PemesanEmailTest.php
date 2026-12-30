<?php

namespace Tests\Feature;

use App\Livewire\Tamu\PesanKamar;
use App\Livewire\Tamu\PesanLaundry;
use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Services\Keuangan\PembayaranMidtrans;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Mockery;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Email (dan nama) yang diisi tamu saat memesan dengan nomor WhatsApp yang sudah terdaftar. */
class PemesanEmailTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        Http::fake();
        config(['services.fonnte.token' => null, 'services.midtrans.server_key' => null, 'services.midtrans.client_key' => null]);
    }

    private function pesan(array $isian): Reservation
    {
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'std'])
            ->set('nama', $isian['nama'] ?? 'Rizky Pratama')->set('hp', $isian['hp'] ?? '081299110022')->set('email', $isian['email'] ?? 'lama@contoh.id')
            ->set('metode', 'qris')->call('pesan')->assertHasNoErrors();

        return Reservation::latest('id')->first();
    }

    private function bayar(Reservation $r): void
    {
        (new PembayaranMidtrans)->terapkan(['order_id' => $r->awalanMidtrans().'-AAAA', 'transaction_status' => 'settlement', 'payment_type' => 'qris',
            'gross_amount' => (string) $r->dp_amount_required]);
    }

    public function test_PE01_nomor_terdaftar_email_baru_menggantikan_email_lama_dan_dipakai_notifikasi(): void
    {
        $lama = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'lama@contoh.id']);
        Log::spy();

        $r = $this->pesan(['email' => 'baru.rizky@gmail.com']);
        $this->assertSame($lama->id, $r->customer_id);
        $this->assertSame(1, Customer::where('phone', '081299110022')->count());
        $this->assertSame('baru.rizky@gmail.com', $lama->fresh()->email);
        $this->assertTrue($r->logs()->where('note', 'Email pemesan diperbarui dari la***@contoh.id ke ba***@gmail.com')->exists());

        $this->bayar($r);
        Mail::assertSent(RingkasanReservasi::class, fn ($m) => $m->hasTo('baru.rizky@gmail.com'));
        Mail::assertNotSent(RingkasanReservasi::class, fn ($m) => $m->hasTo('lama@contoh.id'));
        Log::shouldHaveReceived('info')->with('Email uang muka diterima terkirim', Mockery::on(fn ($k) => $k['reservasi'] === $r->reservation_code && $k['email'] === 'ba***@gmail.com'));
        Log::shouldHaveReceived('info')->with('Email konfirmasi reservasi terkirim', Mockery::on(fn ($k) => $k['email'] === 'ba***@gmail.com'));
    }

    public function test_PE02_nomor_baru_membuat_pelanggan_dengan_email_yang_diisi(): void
    {
        $r = $this->pesan(['hp' => '081377700012', 'nama' => 'Dian Permata', 'email' => 'dian@contoh.id']);

        $c = Customer::where('phone', '081377700012')->sole();
        $this->assertSame(['Dian Permata', 'dian@contoh.id', $c->id], [$c->full_name, $c->email, $r->customer_id]);
        $this->assertFalse($r->logs()->where('note', 'like', 'Email pemesan diperbarui%')->exists());
    }

    public function test_PE03_email_kosong_email_lama_tetap(): void
    {
        $lama = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'lama@contoh.id']);
        // Email wajib diisi (sama dengan form Daftar): kiriman tanpa email ditolak dan email lama tetap
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'std'])
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('email', '')->set('metode', 'qris')
            ->call('pesan')->assertHasErrors(['email'])->assertSee('Wajib diisi.');
        $this->assertSame('lama@contoh.id', $lama->fresh()->email);
        // Sama persis (beda huruf besar saja) tidak dianggap perubahan
        $r = $this->pesan(['email' => 'LAMA@contoh.id']);
        $this->assertSame('lama@contoh.id', $lama->fresh()->email);
        $this->assertFalse($r->logs()->where('note', 'like', 'Email pemesan%')->exists());
    }

    public function test_PE04_nama_berbeda_tidak_menimpa_data_pelanggan_tetapi_dicatat(): void
    {
        $lama = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'lama@contoh.id']);
        $r = $this->pesan(['nama' => 'Rizki Pratama Putra']);

        $this->assertSame('Rizky Pratama', $lama->fresh()->full_name);
        $this->assertTrue($r->logs()->where('note', 'Nama pemesan diisi: Rizki Pratama Putra')->exists());
    }

    public function test_PE05_tamu_login_email_akun_tidak_berubah(): void
    {
        $akun = $this->akun('customer');
        $milik = Customer::create(['full_name' => 'Pelanggan Akun', 'phone' => '081355500011', 'email' => 'akun@contoh.id', 'user_id' => $akun->id]);

        $this->pastikanTamuMasuk();
        Livewire::actingAs($akun)->withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'std'])
            ->assertSet('email', 'akun@contoh.id')
            ->set('email', 'lain@contoh.id')->set('metode', 'qris')->call('pesan')->assertHasNoErrors();

        $this->assertSame('akun@contoh.id', $milik->fresh()->email);
        $this->assertSame($milik->id, Reservation::latest('id')->value('customer_id'));
    }

    public function test_PE06_formulir_tidak_menampilkan_email_lama_dan_ada_teks_bantuan(): void
    {
        Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'lama@contoh.id']);
        Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'std'])
            ->set('hp', '081299110022')
            ->assertSet('email', '')->assertDontSee('lama@contoh.id')
            ->assertSee('Bukti pemesanan dan nota dikirim ke email ini.');
        foreach ([route('instansi'), route('menu')] as $url) {
            $this->get($url)->assertOk()->assertSee('Bukti pemesanan dan nota dikirim ke email ini.');
        }
        // Halaman Laundry dan Aula memakai istilah "tagihan" (gaya bahasa halaman tamu Laundry dan Aula)
        $this->get(route('aula.ajukan'))->assertOk()->assertSee('Bukti pemesanan dan tagihan kami kirim ke email ini.');
        Livewire::test(PesanLaundry::class)->set('jenis', 'luar')->assertSee('Bukti pemesanan dan tagihan kami kirim ke email ini.');
    }
}
