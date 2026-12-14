<?php

namespace Tests\Feature;

use App\Livewire\Tamu\PesanKamar;
use App\Models\Reservation;
use App\Models\ReservationLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Refresh, tombol kembali, dan halaman yang dibuka lagi: POST-redirect-GET tanpa data ganda, halaman status tidak disimpan
 * peramban (no-store), halaman pemesanan yang dibuka lagi setelah reservasi dibuat menampilkan banner, dan halaman error
 * berbahasa Indonesia dengan jalan keluar (beranda, Cek Pesanan, muat ulang).
 */
class RefreshKembaliTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const CARI = ['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0', 'pilihan' => 'DLX', 'kasur' => 'king'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    private function pesan(): Reservation
    {
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(self::CARI)->test(PesanKamar::class, ['kode' => 'dlx'])
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va')->call('pesan')->assertHasNoErrors();

        return Reservation::latest('id')->first();
    }

    public function test_RK01_refresh_setelah_post_tidak_membuat_data_ganda(): void
    {
        // Pengajuan instansi: POST lalu redirect; refresh mengirim ulang isian yang sama (termasuk token sekali pakai)
        preg_match('/name="_sekali" value="([^"]+)"/', $this->get(route('instansi'))->getContent(), $m);
        $isi = ['_sekali' => $m[1], 'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081277001122',
            'masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'jumlah' => 1, 'peserta' => 2];
        $this->masukSebagaiPic();
        $tujuan = $this->post(route('instansi.store'), $isi)->assertRedirect()->headers->get('Location');
        $this->get($tujuan)->assertOk();
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), $isi)->assertRedirect($tujuan);
        $this->assertSame(1, Reservation::count());

        // Pembatalan: refresh setelah batal tidak mencatat pembatalan kedua
        $r = $this->pesan();
        $batal = ['t' => $r->access_token, 'alasan' => 'Rencana berubah'];
        $this->post(route('reservasi.batal', ['kode' => $r->reservation_code]), $batal)->assertRedirect($r->urlStatus());
        $this->post(route('reservasi.batal', ['kode' => $r->reservation_code]), $batal)->assertRedirect();
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertSame(1, ReservationLog::where('reservation_id', $r->id)->where('status', 'cancelled')->count());
    }

    public function test_RK02_halaman_status_dan_pemesanan_tidak_disimpan_peramban(): void
    {
        $r = $this->pesan();
        foreach ([$r->urlStatus(), route('kamar.pesan', ['kode' => 'dlx'] + self::CARI)] as $url) {
            $cache = (string) $this->get($url)->assertOk()->headers->get('Cache-Control');
            $this->assertStringContainsString('no-store', $cache, $url);
        }
    }

    public function test_RK03_kembali_ke_halaman_pemesanan_setelah_reservasi_dibuat_menampilkan_banner(): void
    {
        $r = $this->pesan();

        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(self::CARI)->test(PesanKamar::class, ['kode' => 'dlx'])
            ->assertSee('Reservasi '.$r->reservation_code.' sudah dibuat.')->assertSee('Lihat status pesanan')
            ->assertSeeHtml('href="'.e($r->urlStatus()).'"')->assertDontSee('data-tombol-bayar', false)
            // Pesan lagi dengan pilihan yang sama: formulir tampil lagi dengan token baru
            ->call('pesanLagi')->assertDontSee('sudah dibuat.')->assertSee('data-tombol-bayar', false);

        // Pilihan lain (tanggal berbeda) tetap formulir biasa
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['masuk' => '2026-10-23'] + self::CARI)->test(PesanKamar::class, ['kode' => 'dlx'])->assertDontSee('sudah dibuat.');
    }

    public function test_RK04_halaman_error_berbahasa_indonesia_dengan_jalan_keluar(): void
    {
        $this->get('/halaman-yang-tidak-ada')->assertNotFound()->assertSee('Halaman tidak ditemukan')->assertSee('Cek Pesanan');
    }
}
