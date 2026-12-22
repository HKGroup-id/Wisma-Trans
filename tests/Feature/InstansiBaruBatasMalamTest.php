<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Services\Pelanggan\VerifikasiInstansi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Instansi Baru (belum diverifikasi) hanya sampai instansi_baru_max_nights malam (bawaan 7, sama dengan uang muka,
 * database/sql/struktur-dan-data-tetap.sql). Lebih dari itu, Setujui/Reservasi instansi langsung/ubah tanggal
 * sebelum check-in ditolak sampai instansi diverifikasi. Perpanjangan saat menginap tidak diblok (peringatan untuk Manager).
 * Waktu acuan: Selasa, 6 Okt 2026 pukul 10.00 WITA.
 */
class InstansiBaruBatasMalamTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const PESAN = 'Menginap lebih dari 7 malam hanya untuk instansi terverifikasi. Verifikasi instansi dulu (telepon kantor resmi).';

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

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function baru(string $nama = 'Dinas PU Luwu Timur'): Institution
    {
        return Institution::create(['name' => $nama, 'address' => 'Jl. Sudirman, Malili', 'default_billing_scheme' => 'upfront']);
    }

    private function pengajuan(Institution $i, string $masuk, string $keluar, string $hp = '081455500006'): Reservation
    {
        $pic = Customer::firstOrCreate(['phone' => $hp], ['full_name' => 'Fajar Nugroho', 'email' => $hp.'@contoh.id']);

        return app(ReservasiService::class)->ajukanInstansi($pic, $i, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), 1, 'Proyek jalan', null);
    }

    private function setujui(Reservation $r, Institution $i, string $kamar = '106'): void
    {
        app(ReservasiService::class)->setujui($r, $i, [['room_id' => $this->kamar($kamar)->id, 'price' => 360000]], 'upfront', 'tamu_bayar', null, $this->akun('manager'));
    }

    private function ditolak(callable $f, string $pesan = self::PESAN): void
    {
        try {
            $f();
            $this->fail('Seharusnya ditolak: '.$pesan);
        } catch (ValidationException $e) {
            $this->assertContains($pesan, collect($e->errors())->flatten()->all());
        }
    }

    public function test_IB01_tanpa_hak_penuh_7_malam_disetujui_8_malam_ditolak_dengan_hak_penuh_8_malam_boleh(): void
    {
        $i = $this->baru();
        $tujuh = $this->pengajuan($i, '2026-10-20', '2026-10-27');
        $this->setujui($tujuh, $i, '106');
        $this->assertSame('pending_payment', $tujuh->fresh()->status);
        // 7 malam = sama dengan uang muka 7 malam: lunas di depan, tidak ada piutang
        $this->assertEquals((float) $tujuh->fresh()->stayInvoice->total_amount, (float) $tujuh->fresh()->dp_amount_required);

        $delapan = $this->pengajuan($i, '2026-10-20', '2026-10-28', '081455500007');
        $this->ditolak(fn () => $this->setujui($delapan, $i, '107'));
        $this->assertSame('waiting_approval', $delapan->fresh()->status);
        $this->assertCount(0, $delapan->fresh()->rooms);

        // Hak penuh (instansi terverifikasi dan PIC dikonfirmasi): 8 malam bisa disetujui
        app(VerifikasiInstansi::class)->verifikasi($i, 'Telepon 0474-321456 (nomor dari situs resmi), dijawab bagian umum', $this->akun('manager'));
        app(VerifikasiInstansi::class)->konfirmasiPic($delapan->customer, $i->fresh(), 'telepon', 'Telepon 0474-321456, bagian umum membenarkan', $this->akun('manager'));
        $this->setujui($delapan->fresh(), $i->fresh(), '107');
        $this->assertSame('pending_payment', $delapan->fresh()->status);
    }

    public function test_IB02_panel_setujui_terkunci_lalu_verifikasi_membuka_45_malam(): void
    {
        $i = $this->baru();
        $r = $this->pengajuan($i, '2026-10-20', '2026-12-04');
        // Lebih dari 30 malam hanya tagihan bulanan (kredit): pengajuan bersurat
        $this->lampirkanSurat($r);

        // Kartu pengajuan: lencana perlu verifikasi
        $lw = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->assertSee('Perlu verifikasi (lebih dari 7 malam)');
        $lw->call('open', $r->id, 'setuju')->set('pilihan', 'terdaftar')->set('instansi', (string) $i->id)
            ->set('kamar', [(string) $this->kamar('106')->id])
            ->assertSee('Menginap 45 malam. Instansi Baru maksimal 7 malam. Verifikasi instansi dulu.')
            ->assertSee('data-tombol-verifikasi-instansi', false);
        $this->assertMatchesRegularExpression('/<button type="submit"[^>]*disabled[^>]*data-tombol-setujui/', $lw->html());

        // Dikirim juga (tombol dilewati): ditolak server
        $lw->call('setujui')->assertHasErrors('verifikasi');
        $this->assertSame('waiting_approval', $r->fresh()->status);

        // Verifikasi dari kotak itu (PIC pengajuan ikut dikonfirmasi, centang bawaan), lalu Setujui terbuka
        $lw->call('mulaiVerifikasi', $i->id, $r->id)->assertSee('data-form-verifikasi-batas', false)->assertSee('Pastikan juga Fajar Nugroho pegawai instansi ini')
            ->set('catatanVerifikasi', 'Telepon 0474-321456 (nomor dari situs resmi), dijawab bagian umum')->call('simpanVerifikasi')->assertHasNoErrors()
            ->assertDontSee('data-batas-instansi-baru', false)
            // Kredit terbuka: hanya tagihan bulanan untuk 45 malam, tanggal tagih diisi
            ->assertSet('skema', 'monthly_fixed_date')->set('tanggalTagih', '25');
        $this->assertTrue($i->fresh()->terverifikasi());
        $lw->call('setujui')->assertHasNoErrors();
        $this->assertSame('pending_payment', $r->fresh()->status);
        $this->assertSame(45, $r->fresh()->malamTerpanjang());
    }

    public function test_IB03_reservasi_instansi_langsung_20_malam_ditolak_kecuali_ditandai_terverifikasi(): void
    {
        $lw = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('bukaLangsung')->set('masukLangsung', '2026-10-06')->set('keluarLangsung', '2026-10-26')
            ->set('jumlahKamarLangsung', '1')->set('namaPj', 'Bagus Wicaksono')->set('hpPj', '081455500077')
            ->set('pilihan', 'baru')->set('namaBaru', 'Dinas PU Palopo')->set('alamatBaru', 'Jl. Sudirman, Palopo')->set('skema', 'upfront')
            ->set('kamar', [(string) $this->kamar('108')->id])->set('uangMukaLangsung', 'nanti')
            ->assertSee('Menginap 20 malam. Instansi Baru maksimal 7 malam. Verifikasi instansi dulu.')
            ->assertSee('Centang "Tandai instansi terverifikasi" dan "PIC dikonfirmasi di tempat", lalu isi catatannya', false);

        $lw->call('simpanLangsung')->assertHasErrors('verifikasi');
        $this->assertSame(0, Reservation::whereHas('customer', fn ($q) => $q->where('phone', '081455500077'))->whereNotNull('institution_id')->count());

        // Verifikasi dua tingkat: instansi ditandai terverifikasi saja belum cukup; PIC juga dikonfirmasi di tempat
        $lw->set('verifikasiDiTempat', true)->assertSee('data-batas-instansi-baru', false)
            ->set('picDiTempat', true)->assertDontSee('data-batas-instansi-baru', false)
            ->set('catatanDiTempat', 'Surat tugas dilihat langsung, PIC datang ke wisma')
            ->set('catatanPicDiTempat', 'Surat tugas no. 7/2026 mencantumkan nama Bagus')->call('simpanLangsung')->assertHasNoErrors();
        $r = Reservation::whereHas('customer', fn ($q) => $q->where('phone', '081455500077'))->whereNotNull('institution_id')->sole();
        $this->assertSame(20, $r->malamTerpanjang());
        $this->assertTrue($r->institution->terverifikasi());
    }

    public function test_IB04_ubah_tanggal_dan_perpanjang_5_menjadi_8_malam_ditolak_yang_sudah_disetujui_tetap_bisa_dipendekkan(): void
    {
        $i = $this->baru();
        $r = $this->pengajuan($i, '2026-10-20', '2026-10-25');
        $this->setujui($r, $i);
        $r = $this->bayarUangMukaInstansi($r);
        $this->assertSame('confirmed', $r->status);

        $layanan = app(ReservasiService::class);
        $this->ditolak(fn () => $layanan->ubahReservasi($r->fresh(), CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-28'), [], $this->akun('manager'), olehStaf: true));
        $this->ditolak(fn () => $layanan->perpanjang($r->fresh()->rooms->first(), CarbonImmutable::parse('2026-10-28'), $this->akun('fo')));
        // Masih di dalam batas: boleh
        $layanan->ubahReservasi($r->fresh(), CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-27'), [], $this->akun('manager'), olehStaf: true);
        $this->assertSame(7, $r->fresh()->malamTerpanjang());

        // Disetujui saat batas masih 10 malam, lalu batas turun ke 7: tetap bisa dipendekkan atau digeser tanpa menambah malam
        $this->batas('10');
        $lama = $this->pengajuan($i, '2026-10-20', '2026-10-30', '081455500007');
        $this->setujui($lama, $i, '107');
        $lama = $this->bayarUangMukaInstansi($lama);
        $this->batas('7');
        $layanan->ubahReservasi($lama->fresh(), CarbonImmutable::parse('2026-10-21'), CarbonImmutable::parse('2026-10-31'), [], $this->akun('manager'), olehStaf: true);
        $this->assertSame(10, $lama->fresh()->malamTerpanjang());
        $layanan->ubahReservasi($lama->fresh(), CarbonImmutable::parse('2026-10-21'), CarbonImmutable::parse('2026-10-30'), [], $this->akun('manager'), olehStaf: true);
        $this->assertSame(9, $lama->fresh()->malamTerpanjang());
        $this->ditolak(fn () => $layanan->ubahReservasi($lama->fresh(), CarbonImmutable::parse('2026-10-21'), CarbonImmutable::parse('2026-11-01'), [], $this->akun('manager'), olehStaf: true));
    }

    private function batas(string $nilai): void
    {
        DB::table('settings')->updateOrInsert(['setting_key' => 'instansi_baru_max_nights'], ['value' => $nilai, 'type' => 'integer']);
        Cache::forget('settings.all');
    }

    public function test_IB05_perpanjang_saat_menginap_tidak_diblok_tetapi_ada_peringatan(): void
    {
        $i = $this->baru();
        $r = $this->pengajuan($i, '2026-10-06', '2026-10-11');
        $this->setujui($r, $i);
        $r = $this->bayarUangMukaInstansi($r);
        Carbon::setTestNow('2026-10-06 14:30');
        app(ReservasiService::class)->checkIn($r->fresh(), [], false, null, $this->akun('fo'), $r->kodeBuktiMentah());

        app(ReservasiService::class)->perpanjang($r->fresh()->rooms->first(), CarbonImmutable::parse('2026-10-16'), $this->akun('fo'));
        $r = $r->fresh(['rooms', 'institution']);
        $this->assertSame(10, $r->malamTerpanjang());
        $this->assertSame('Instansi Baru menginap 10 malam, lebih dari 7 malam. Verifikasi instansi (telepon kantor resmi).', ReservasiService::peringatanInstansiBaru($r));
        $this->actingAs($this->akun('manager'))->get(route('staf.reservasi.detail', $r->reservation_code))->assertOk()
            ->assertSee('Instansi Baru, lebih dari 7 malam');
    }

    public function test_IB06_pengaturan_10_mengubah_batas(): void
    {
        $this->batas('10');
        $i = $this->baru();

        $r = $this->pengajuan($i, '2026-10-20', '2026-10-31');
        $this->ditolak(fn () => $this->setujui($r, $i), 'Menginap lebih dari 10 malam hanya untuk instansi terverifikasi. Verifikasi instansi dulu (telepon kantor resmi).');
        $sepuluh = $this->pengajuan($i, '2026-10-20', '2026-10-30', '081455500007');
        $this->setujui($sepuluh, $i, '107');
        $this->assertSame('pending_payment', $sepuluh->fresh()->status);
    }

    public function test_IB07_instansi_terverifikasi_dan_tamu_umum_tidak_terpengaruh(): void
    {
        $i = $this->baru();
        app(VerifikasiInstansi::class)->verifikasi($i, 'Telepon 0474-321456 (nomor dari situs resmi), dijawab bagian umum', $this->akun('manager'));
        $r = $this->pengajuan($i, '2026-10-20', '2026-11-19');
        // Verifikasi dua tingkat: PIC juga dikonfirmasi sebagai pegawai instansi ini
        app(VerifikasiInstansi::class)->konfirmasiPic($r->customer, $i->fresh(), 'telepon', 'Telepon 0474-321456, bagian umum membenarkan', $this->akun('manager'));
        $this->setujui($r, $i->fresh());
        $this->assertSame(30, $r->fresh()->malamTerpanjang());

        $tamu = Customer::create(['full_name' => 'Rina Amalia', 'phone' => '081277700001', 'email' => 'rina@contoh.id']);
        $online = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-11-14'), [$this->tipe('STD')->id => 1]);
        $this->assertSame(25, $online->malamTerpanjang());
        $this->assertNull(ReservasiService::peringatanInstansiBaru($online));
    }

    public function test_IB08_formulir_pengajuan_tamu_menampilkan_keterangan_bukan_penolakan(): void
    {
        $this->tamuMasuk();
        $this->get(route('instansi', ['masuk' => '2026-10-20', 'keluar' => '2026-11-10']))->assertOk()
            ->assertSee('data-keterangan-verifikasi-malam', false)
            ->assertSee('Menginap lebih dari 7 malam memerlukan verifikasi instansi oleh pengelola sebelum disetujui.')
            ->assertSee('x-show="malam > 7"', false);
    }
}
