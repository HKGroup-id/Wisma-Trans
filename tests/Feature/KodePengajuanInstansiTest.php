<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Kode untuk memantau pengajuan instansi: kode RSV dan tautan yang sudah ada, diperjelas di halaman status (kotak Kode
 * pengajuan dan tahapan), di Cek Pesanan, dan di pesan setelah kirim. Tidak ada format kode baru.
 */
class KodePengajuanInstansiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const PIC = '081455500006';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    private function ajukan(): Reservation
    {
        $this->masukSebagaiPic();
        $res = $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => self::PIC, 'email' => 'fajar@pln.test',
            'masuk' => '2026-10-12', 'keluar' => '2026-10-14', 'jumlah' => 1, 'peserta' => 2, 'kegiatan' => 'Pemeliharaan jaringan',
        ])->assertRedirect();
        $r = Reservation::latest('id')->first();
        $res->assertSessionHas('status', 'Pengajuan terkirim dengan kode '.$r->reservation_code.'. Kode juga dikirim ke WhatsApp penanggung jawab.');

        return $r;
    }

    public function test_KP01_pengajuan_menunggu_ditemukan_di_cek_pesanan_dengan_kode_dan_nomor_pic(): void
    {
        $r = $this->ajukan();
        $this->assertSame('waiting_approval', $r->status);

        // Cek Pesanan untuk yang belum masuk (PIC keluar dulu)
        $this->app['auth']->forgetGuards();
        $this->get(route('cek'))->assertOk()->assertSee('placeholder="RSV-0273"', false)
            ->assertSee('Kode ada di pesan WhatsApp atau email konfirmasi (contoh: RSV-0273, ORD/2026/11/0142, HB-0012)')
            ->assertSee('Pengajuan instansi memakai kode RSV yang dikirim lewat WhatsApp saat pengajuan dikirim.');

        // Nomor salah ditolak
        $this->from(route('cek'))->post(route('cek.cari'), ['kode' => $r->reservation_code, 'kunci' => '081299990000'])
            ->assertRedirect(route('cek'))->assertSessionHasErrors();

        $lihat = route('cek.lihat', ['jenis' => 'reservasi', 'kode' => $r->reservation_code]);
        $this->from(route('cek'))->post(route('cek.cari'), ['kode' => strtolower($r->reservation_code), 'kunci' => self::PIC])->assertRedirect($lihat);
        $this->get($lihat)->assertOk()->assertSee('Pengajuan sedang diperiksa')
            ->assertSee('data-kode-pengajuan', false)->assertSee('Kode pengajuan')
            ->assertSee('Simpan kode ini. Cek status kapan saja di menu Cek Pesanan dengan kode ini dan nomor WhatsApp penanggung jawab.')
            ->assertSee('data-tahap-aktif="Diperiksa Manager"', false);
    }

    public function test_KP02_tahapan_mengikuti_status_disetujui_ditolak_dan_batal(): void
    {
        $this->instansiTerverifikasi('PT PLN UP3 Palopo');
        $r = $this->ajukan();
        $this->lampirkanSurat($r);
        $halaman = fn () => $this->sebagaiTamu()->get($r->fresh()->urlStatus())->assertOk();
        $halaman()->assertSeeInOrder(['Diajukan', 'Diperiksa Manager', 'Disetujui', 'Uang muka', 'Check-in'])
            ->assertSee('data-tahap-aktif="Diperiksa Manager"', false);

        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('106')->id])->call('setujui')->assertHasNoErrors();
        // Disetujui: tahap Uang muka aktif (Disetujui sudah lewat); setelah uang muka dibayar tinggal Check-in
        $halaman()->assertSee('data-tahap-aktif="Uang muka"', false)->assertDontSee('data-kode-pengajuan', false);
        $this->bayarUangMukaInstansi($r);
        $halaman()->assertSee('data-tahap-aktif="Check-in"', false);

        Reservation::whereKey($r->id)->update(['status' => 'rejected']);
        $halaman()->assertSee('data-tahap-aktif="Ditolak"', false);

        Reservation::whereKey($r->id)->update(['status' => 'cancelled']);
        $halaman()->assertDontSee('data-tahap-pengajuan', false);
    }
}
