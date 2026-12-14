<?php

namespace Tests\Feature;

use App\Livewire\Tamu\UbahReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\AksesReservasi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Tautan/QR reservasi bisa terlihat orang lain (kartu QR dicetak, layar ditunjukkan di resepsionis), jadi batal, ubah
 * tanggal, dan rekening pengembalian lewat token menunggu konfirmasi nomor WhatsApp pemesan (AksesReservasi::verifikasiHp,
 * sekali per session). Akun pemilik dan perangkat yang baru memesan tidak ditanya.
 */
class KonfirmasiHpKelolaTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const HP = '081299110022';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    /** Standard 4–6 Nov, uang muka lewat virtual account lunas (pengembalian lewat rekening tujuan, tanpa refund Midtrans). */
    private function dibayar(?int $userId = null): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => self::HP, 'email' => 'rizky@contoh.id', 'is_active' => true, 'user_id' => $userId]);
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-06'), [$this->tipe('STD')->id => 1]);
        (new PembayaranMidtrans)->terapkan(['order_id' => 'WT-'.str_replace('-', '', $r->reservation_code).'-DP-AAAA', 'transaction_status' => 'settlement',
            'gross_amount' => (string) $r->dp_amount_required, 'payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bca', 'va_number' => '1']]]);

        return $r->fresh();
    }

    private function batal(Reservation $r)
    {
        return $this->post(route('reservasi.batal', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'alasan' => 'Rencana berubah']);
    }

    private function konfirmasi(Reservation $r, string $hp)
    {
        return $this->post(route('reservasi.konfirmasi-hp', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'hp' => $hp]);
    }

    public function test_KH01_lewat_token_aksi_kelola_menunggu_konfirmasi_nomor(): void
    {
        $r = $this->dibayar();

        // Halaman: formulir konfirmasi tampil, tombol aksi hanya menuju formulir itu; modal batal dan kalender belum dipasang
        $this->get($r->urlStatus())->assertOk()
            ->assertSee('data-konfirmasi-hp', false)->assertSee('Masukkan nomor WhatsApp pemesan')->assertSee('0812•••••022')
            ->assertSee('Langkah ini menjaga reservasi Anda bila tautan atau QR terlihat orang lain.')
            ->assertSee('data-perlu-hp="ubah"', false)->assertSee('data-perlu-hp="batal"', false)
            ->assertDontSee('Ya, batalkan')->assertDontSee('data-modal-ubah', false);

        // Server menolak walau formulirnya dikirim langsung
        $this->batal($r)->assertRedirect($r->urlStatus().'#konfirmasi-hp')->assertSessionHas('error', AksesReservasi::PERLU_HP_KELOLA);
        $this->post(route('reservasi.ubah', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'masuk' => '2026-11-05', 'keluar' => '2026-11-07'])
            ->assertRedirect($r->urlStatus().'#konfirmasi-hp');
        $this->post(route('reservasi.rekening', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'bank' => 'BCA', 'nomor_rekening' => '1234567890', 'nama_rekening' => 'Rizky'])
            ->assertRedirect($r->urlStatus().'#konfirmasi-hp');
        $this->assertSame(['confirmed', '2026-11-04'], [$r->fresh()->status, $r->fresh()->masuk()->toDateString()]);

        // Komponen ubah tanggal juga memeriksa sendiri
        Livewire::test(UbahReservasi::class, ['reservasi' => $r])
            ->call('pilihTanggal', '2026-11-05', '2026-11-07')->call('simpan')->call('simpan')
            ->assertHasErrors(['masuk' => AksesReservasi::PERLU_HP_KELOLA])->assertNoRedirect();
        $this->assertSame('2026-11-04', $r->fresh()->masuk()->toDateString());
    }

    public function test_KH02_nomor_salah_ditolak_nomor_benar_membuka_aksi(): void
    {
        $r = $this->dibayar();
        $this->konfirmasi($r, '081200000000')->assertSessionHasErrors(['hp' => AksesReservasi::HP_SALAH]);
        $this->get($r->urlStatus())->assertSee('data-konfirmasi-hp', false);

        // Format apa pun (spasi, +62) dinormalkan
        $this->konfirmasi($r, '+62 812-9911-0022')->assertRedirect($r->urlStatus())->assertSessionHasNoErrors();
        $this->get($r->urlStatus())->assertOk()->assertDontSee('data-konfirmasi-hp', false)->assertDontSee('data-perlu-hp', false)
            ->assertSee('Ya, batalkan')->assertSee('data-modal-ubah', false);

        $this->batal($r)->assertRedirect($r->urlStatus());
        $this->assertSame('cancelled', $r->fresh()->status);
    }

    public function test_KH03_batas_lima_kali_salah(): void
    {
        $r = $this->dibayar();
        foreach (range(1, AksesReservasi::BATAS_HP) as $_) {
            $this->konfirmasi($r, '081200000000')->assertSessionHasErrors(['hp' => AksesReservasi::HP_SALAH]);
        }
        // Nomor benar pun ditolak sampai batasnya lewat
        $this->konfirmasi($r, self::HP)->assertSessionHasErrors('hp');
        $this->assertStringStartsWith('Terlalu banyak percobaan.', session('errors')->first('hp'));
        $this->batal($r)->assertSessionHas('error', AksesReservasi::PERLU_HP_KELOLA);
    }

    public function test_KH04_akun_pemilik_dan_token_salah(): void
    {
        $pemilik = $this->akun('customer');
        $r = $this->dibayar($pemilik->id);
        // Akun pemilik tidak ditanya nomor
        $this->actingAs($pemilik)->get($r->urlStatus())->assertOk()->assertDontSee('data-konfirmasi-hp', false)->assertSee('Ya, batalkan');

        // Token salah: 404, nomor tidak bisa ditebak lewat formulir ini
        auth()->logout();
        $this->post(route('reservasi.konfirmasi-hp', ['kode' => $r->reservation_code]), ['t' => 'SALAH123', 'hp' => self::HP])->assertNotFound();

        $this->actingAs($pemilik)->post(route('reservasi.batal', ['kode' => $r->reservation_code]), ['alasan' => 'Rencana berubah'])->assertRedirect($r->urlStatus());
        $this->assertSame('cancelled', $r->fresh()->status);
    }

    public function test_KH05_rekening_pengembalian_setelah_batal_dari_perangkat_lain(): void
    {
        $r = $this->dibayar();
        $this->konfirmasiHp($r);
        $this->batal($r);
        $this->assertSame('cancelled', $r->fresh()->status);

        // Perangkat lain (session baru): kartu Kelola tidak tampil, formulir konfirmasi ada di kartu pengembalian
        $this->flushSession();
        $this->get($r->urlStatus())->assertOk()->assertSee('data-rekening-perlu-hp', false)
            ->assertSee('Untuk mengisi atau mengubah rekening pengembalian, konfirmasi dulu nomor WhatsApp pemesan.')
            ->assertDontSee('data-form-rekening', false);
        $this->konfirmasi($r, self::HP)->assertSessionHasNoErrors();
        $this->get($r->urlStatus())->assertSee('data-form-rekening', false)->assertDontSee('data-rekening-perlu-hp', false);
    }
}
