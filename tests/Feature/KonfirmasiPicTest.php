<?php

namespace Tests\Feature;

use App\Livewire\Staf\Pelanggan\Instansi as InstansiPelanggan;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Services\Pelanggan\VerifikasiInstansi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Verifikasi dua tingkat (database/sql/struktur.sql): instansi diverifikasi sekali, setiap PIC dikonfirmasi
 * sekali sebagai pegawai instansi itu. Hak instansi terverifikasi (kredit, lebih dari instansi_baru_max_nights malam) hanya
 * bila keduanya terpenuhi (Institution::hakPenuh). Waktu acuan: Selasa, 6 Okt 2026 pukul 10.00 WITA.
 */
class KonfirmasiPicTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private ReservasiService $layanan;

    private VerifikasiInstansi $verifikasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->layanan = app(ReservasiService::class);
        $this->verifikasi = app(VerifikasiInstansi::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function instansi(string $nama = 'PT PLN UP3 Palopo'): Institution
    {
        return Institution::create(['name' => $nama, 'address' => 'Jl. Andi Djemma No. 1, Palopo', 'phone' => '0474321456', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 7]);
    }

    private function pic(string $nama, string $hp): Customer
    {
        return Customer::create(['full_name' => $nama, 'phone' => $hp]);
    }

    /** Pengajuan bersurat untuk instansi $i oleh $pic. */
    private function ajukan(Institution $i, Customer $pic, string $masuk, string $keluar): Reservation
    {
        $r = $this->layanan->ajukanInstansi($pic, $i, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), 1, 'Kunjungan kerja', null);
        $r->request->update(['letter_path' => 'surat-instansi/uji-'.$r->id.'.pdf']);

        return $r->fresh('request', 'customer');
    }

    private function setujui(Reservation $r, Institution $i, string $kamar, string $skema): void
    {
        $this->layanan->setujui($r->fresh('request'), $i->fresh(), [['room_id' => $this->kamar($kamar)->id, 'price' => 360000]], $skema, 'satu_nota', null, $this->akun('manager'));
    }

    private function galat(callable $aksi): string
    {
        try {
            $aksi();
        } catch (ValidationException $e) {
            return (string) collect($e->errors())->flatten()->first();
        }
        $this->fail('Seharusnya ditolak');
    }

    public function test_KP01_verifikasi_instansi_dari_pengajuan_ikut_mengonfirmasi_pic_lalu_kredit_dan_20_malam_boleh(): void
    {
        $i = $this->instansi();
        $a = $this->pic('Andi Pratama', '081355500011');
        $r1 = $this->ajukan($i, $a, '2026-10-20', '2026-10-22');

        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->assertSee('PIC belum dikonfirmasi')->assertSee('data-status-instansi="baru"', false)
            ->call('mulaiVerifikasi', $i->id, $r1->id)->assertSet('ikutKonfirmasiPic', true)
            ->assertSee('Pastikan juga Andi Pratama pegawai instansi ini')
            ->set('catatanVerifikasi', 'Telepon 0474321456 (situs resmi), Bu Sari bagian umum')->call('simpanVerifikasi')->assertHasNoErrors();

        $this->assertTrue($i->fresh()->terverifikasi());
        $a->refresh();
        $this->assertTrue($a->picDikonfirmasiUntuk($i));
        $this->assertSame($this->akun('manager')->id, $a->pic_confirmed_by);
        $this->assertSame('Telepon ke kantor resmi: Telepon 0474321456 (situs resmi), Bu Sari bagian umum', $a->pic_confirmation_note);
        $this->assertTrue($r1->logs()->where('note', 'like', 'PIC Andi Pratama dikonfirmasi sebagai pegawai PT PLN UP3 Palopo.%')->exists());

        // Reservasi 2 oleh A: hak penuh, kredit dan 20 malam bisa disetujui
        $r2 = $this->ajukan($i, $a, '2026-10-20', '2026-11-09');
        $this->assertTrue($i->fresh()->hakPenuh($a->fresh()));
        $this->setujui($r2, $i, '104', 'due_after_checkout');
        $this->assertSame('pending_payment', $r2->fresh()->status);
        $this->assertSame('due_after_checkout', $r2->fresh()->billing_scheme ?? $i->default_billing_scheme);
    }

    public function test_KP02_pic_lain_belum_dikonfirmasi_hanya_bayar_langsung_dan_paling_lama_batas_malam(): void
    {
        $i = $this->instansi();
        $i->update(['verified_at' => now(), 'verified_by' => $this->akun('manager')->id, 'verification_note' => 'Telepon kantor resmi']);
        $b = $this->pic('Budi Santoso', '081355500022');
        $r3 = $this->ajukan($i, $b, '2026-10-20', '2026-11-09');
        $pesan = 'Penanggung jawab ini belum dikonfirmasi sebagai pegawai PT PLN UP3 Palopo. Tanpa konfirmasi, pesanan hanya bisa bayar langsung dan paling lama 7 malam.';

        // Lencana dan kotak kuning di panel Setujui; kredit nonaktif dengan alasan
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->assertSee('data-status-instansi="terverifikasi"', false)->assertSee('PIC belum dikonfirmasi')->assertDontSee('PIC baru')
            ->call('open', $r3->id, 'setuju')->assertSet('skema', 'upfront')
            ->assertSee('Budi Santoso belum dipastikan sebagai pegawai PT PLN UP3 Palopo. Telepon kantornya atau minta surat tugas yang mencantumkan namanya. Tanpa konfirmasi, pesanan ini hanya bisa bayar langsung dan paling lama 7 malam.')
            ->assertSee('Konfirmasi PIC')->assertSee('Perlu konfirmasi PIC');

        // Server: kredit dan 20 malam ditolak dengan pesan baru
        $this->assertSame($pesan, $this->galat(fn () => $this->setujui($r3, $i, '104', 'due_after_checkout')));
        $this->assertSame($pesan, $this->galat(fn () => $this->setujui($r3, $i, '104', 'upfront')));
        // Bayar langsung paling lama 7 malam (batas tanpa hak penuh) bisa disetujui
        $r10 = $this->ajukan($i, $b, '2026-10-20', '2026-10-27');
        $this->setujui($r10, $i, '106', 'upfront');
        $this->assertSame('pending_payment', $r10->fresh()->status);

        // Konfirmasi PIC lewat panel (Manager), lalu kredit bisa
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r3->id, 'setuju')
            ->call('mulaiKonfirmasiPic', $r3->id)->set('caraKonfirmasi', 'surat')->set('catatanKonfirmasi', 'pendek')->call('simpanKonfirmasiPic')->assertHasErrors('catatanKonfirmasi')
            ->set('catatanKonfirmasi', 'Surat tugas no. 45/2026 mencantumkan nama Budi')->call('simpanKonfirmasiPic')->assertHasNoErrors();
        $this->assertTrue($b->fresh()->picDikonfirmasiUntuk($i));
        $this->assertSame('Surat tugas mencantumkan nama: Surat tugas no. 45/2026 mencantumkan nama Budi', $b->fresh()->pic_confirmation_note);
        $this->setujui($r3, $i, '104', 'due_after_checkout');
        $this->assertSame('pending_payment', $r3->fresh()->status);
    }

    public function test_KP03_hanya_manager_catatan_wajib_log_dan_batalkan_mengembalikan_pembatasan(): void
    {
        $i = $this->instansi();
        $i->update(['verified_at' => now()]);
        $b = $this->pic('Budi Santoso', '081355500022');
        $r = $this->ajukan($i, $b, '2026-10-20', '2026-11-09');

        $this->expectsAuthorization(fn () => $this->verifikasi->konfirmasiPic($b, $i, 'telepon', 'Telepon kantor resmi membenarkan', $this->akun('fo')));
        $this->assertSame('Isi keterangan konfirmasi minimal 10 karakter, misalnya nomor kantor yang ditelepon dan siapa yang membenarkan.',
            $this->galat(fn () => $this->verifikasi->konfirmasiPic($b, $i, 'telepon', 'singkat', $this->akun('manager'))));
        $this->assertNull($b->fresh()->pic_confirmed_at);

        $this->verifikasi->konfirmasiPic($b, $i, 'telepon', 'Telepon 0474321456, Pak Rudi HRD membenarkan', $this->akun('manager'));
        $this->assertTrue($i->fresh()->hakPenuh($b->fresh()));
        $this->assertTrue($r->logs()->where('note', 'like', 'PIC Budi Santoso dikonfirmasi%Pak Rudi HRD membenarkan')->exists());

        // Batalkan: alasan wajib, hanya Manager, pembatasan kembali
        $this->expectsAuthorization(fn () => $this->verifikasi->batalkanKonfirmasiPic($b->fresh(), 'Sudah pindah kerja ke kantor lain', $this->akun('fo')));
        $this->assertNotSame('', $this->galat(fn () => $this->verifikasi->batalkanKonfirmasiPic($b->fresh(), '', $this->akun('manager'))));
        $this->verifikasi->batalkanKonfirmasiPic($b->fresh(), 'Sudah pindah kerja ke kantor lain', $this->akun('manager'));
        $b->refresh();
        $this->assertFalse($i->fresh()->hakPenuh($b));
        $this->assertTrue($i->fresh()->perluVerifikasiUntuk(20, $b));
        $this->assertTrue($r->logs()->where('note', 'like', 'Konfirmasi PIC Budi Santoso (PT PLN UP3 Palopo) dibatalkan: Sudah pindah kerja%')->exists());

        // Pelanggan > Instansi: daftar PIC dengan status, tombol hanya Manager
        Livewire::actingAs($this->akun('manager'))->test(InstansiPelanggan::class)->call('open', $i->id)
            ->assertSee('Budi Santoso')->assertSee('data-status-pic="belum"', false)->assertSee('data-tombol-konfirmasi-pic', false)
            ->call('mulaiKonfirmasiPic', $b->id, 'konfirmasi')->set('catatanPic', 'Telepon 0474321456, Pak Rudi HRD membenarkan lagi')->call('simpanKonfirmasiPic')->assertHasNoErrors()
            ->assertSee('data-status-pic="dikonfirmasi"', false)->assertSee('Dikonfirmasi '.$this->akun('manager')->name);
        $this->assertTrue($b->fresh()->picDikonfirmasiUntuk($i));
    }

    public function test_KP04_konfirmasi_untuk_instansi_x_tidak_berlaku_untuk_instansi_y(): void
    {
        $x = $this->instansi('PT PLN UP3 Palopo');
        $y = $this->instansi('Dinas PU Luwu Timur');
        $x->update(['verified_at' => now()]);
        $y->update(['verified_at' => now()]);
        $a = $this->pic('Andi Pratama', '081355500011');
        $this->verifikasi->konfirmasiPic($a, $x, 'telepon', 'Telepon kantor PLN, bagian umum membenarkan', $this->akun('manager'));

        $a->refresh();
        $this->assertTrue($x->hakPenuh($a));
        $this->assertFalse($y->hakPenuh($a));
        // PIC pindah ke instansi lain: konfirmasi lama tidak ikut berlaku
        $a->update(['institution_id' => $y->id]);
        $this->assertFalse($y->fresh()->hakPenuh($a->fresh()));
        $r = $this->ajukan($y, $a->fresh(), '2026-10-20', '2026-10-22');
        $this->assertSame($y->pesanPicBelumDikonfirmasi(), $this->galat(fn () => $this->setujui($r, $y, '104', 'due_after_checkout')));
    }

    public function test_KP05_reservasi_yang_sudah_disetujui_tidak_berubah_dan_tamu_umum_tidak_terpengaruh(): void
    {
        $i = $this->instansi();
        $i->update(['verified_at' => now()]);
        $a = $this->pic('Andi Pratama', '081355500011');
        $this->verifikasi->konfirmasiPic($a, $i, 'telepon', 'Telepon kantor PLN, bagian umum membenarkan', $this->akun('manager'));
        $r = $this->ajukan($i, $a->fresh(), '2026-10-20', '2026-11-09');
        $this->setujui($r, $i, '104', 'due_after_checkout');
        $sebelum = $r->fresh()->only('status', 'billing_scheme', 'dp_amount_required');

        $this->verifikasi->batalkanKonfirmasiPic($a->fresh(), 'Uji pembatalan konfirmasi PIC', $this->akun('manager'));
        $this->assertSame($sebelum, $r->fresh()->only('status', 'billing_scheme', 'dp_amount_required'));
        $this->assertSame(20, $r->fresh()->malamTerpanjang());

        // Tamu umum (tanpa instansi) tidak dibatasi apa pun oleh aturan ini
        $this->assertNull(ReservasiService::peringatanInstansiBaru(new Reservation));
    }

    private function expectsAuthorization(callable $aksi): void
    {
        try {
            $aksi();
            $this->fail('Seharusnya hanya Manager');
        } catch (AuthorizationException) {
            $this->assertTrue(true);
        }
    }
}
