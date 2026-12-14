<?php

namespace Tests\Feature;

use App\Http\Controllers\Tamu\PengajuanInstansiController;
use App\Livewire\Staf\Pelanggan\Instansi as InstansiPelanggan;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Models\ReservationLog;
use App\Services\Pelanggan\VerifikasiInstansi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Keputusan bimbingan reservasi instansi: PIC wajib masuk untuk mengajukan, instansi Baru/Terverifikasi (verifikasi sekali
 * oleh Manager lewat telepon), surat permohonan opsional di disk privat, dan skema kredit hanya untuk instansi
 * terverifikasi dengan surat (Institution::bolehKredit), diperiksa juga di server.
 */
class VerifikasiInstansiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const ISI = [
        'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456',
        'name' => 'Fajar Nugroho', 'phone' => '081455500006', 'email' => 'fajar@pln.test',
        'masuk' => '2026-10-12', 'keluar' => '2026-10-14', 'jumlah' => 1, 'peserta' => 2, 'kegiatan' => 'Pemeliharaan jaringan',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        Http::fake();
        config(['services.fonnte.token' => null]);
        Storage::fake('local');
    }

    public function test_VI01_belum_masuk_tidak_bisa_mengirim_isian_pulih_setelah_masuk_dan_staf_ditolak(): void
    {
        // Halaman terbuka tanpa akun: jendela masuk dibuka otomatis, satu tombol Kirim pengajuan dengan keterangan diminta masuk
        $this->get(route('instansi'))->assertOk()->assertSee('data-buka-masuk-otomatis', false)->assertSee('Anda akan diminta masuk. Isian Anda tetap tersimpan.')
            ->assertSee('data-kirim-instansi', false)->assertSee('Opsional. Wajib bila instansi ingin membayar setelah check-out (kredit).');

        // Tombol Masuk: isian disimpan di session lalu ke halaman masuk dengan alamat kembali ke /instansi
        $this->post(route('instansi.draf'), self::ISI + ['lanjut' => 'masuk'])->assertRedirect(route('login', ['kembali' => route('instansi')]));
        // Kirim langsung tanpa akun juga tidak membuat pengajuan
        $this->post(route('instansi.store'), self::ISI)->assertRedirect(route('login', ['kembali' => route('instansi')]));
        $this->assertSame(0, Reservation::count());

        // Setelah masuk: isian pulih sekali
        $this->tamuMasuk();
        $this->get(route('instansi'))->assertOk()->assertSee('value="Jl. Andi Djemma No. 1, Palopo"', false)->assertSee('value="0474321456"', false)
            ->assertSee('data-kirim-instansi', false)->assertSee('Isian Anda sudah dipulihkan.')->assertDontSee('data-buka-masuk-otomatis', false);
        $this->assertNull(session(PengajuanInstansiController::SESI_DRAF));

        // Akun staf ditolak
        $this->actingAs($this->akun('fo'))->from(route('instansi'))->post(route('instansi.store'), self::ISI)
            ->assertRedirect(route('instansi'))->assertSessionHasErrors(['aksi' => 'Gunakan akun tamu untuk mengajukan. Staf mencatat lewat Reservasi instansi langsung.']);
        $this->assertSame(0, Reservation::count());
    }

    public function test_VI02_surat_di_disk_privat_berkas_tidak_sah_ditolak_dan_hanya_staf_berhak_membuka(): void
    {
        $user = $this->tamuMasuk();
        $this->post(route('instansi.store'), self::ISI + ['surat' => UploadedFile::fake()->create('surat.exe', 10, 'application/x-msdownload')])
            ->assertSessionHasErrors(['surat' => 'Surat harus berupa PDF, JPG, atau PNG.']);
        $this->post(route('instansi.store'), self::ISI + ['surat' => UploadedFile::fake()->create('besar.pdf', 6000, 'application/pdf')])
            ->assertSessionHasErrors(['surat' => 'Ukuran surat maksimal 5 MB.']);
        $this->assertSame(0, Reservation::count());

        $this->post(route('instansi.store'), self::ISI + ['surat' => UploadedFile::fake()->create('Surat Tugas.pdf', 200, 'application/pdf')])->assertRedirect();
        $r = Reservation::with('request', 'customer')->sole();
        $this->assertStringStartsWith('surat-instansi/', $r->request->letter_path);
        $this->assertSame('Surat Tugas.pdf', $r->request->letter_original_name);
        Storage::disk('local')->assertExists($r->request->letter_path);
        // PIC = pelanggan milik akun; data kantor dicatat untuk verifikasi
        $this->assertSame($user->id, (int) $r->customer->user_id);
        $this->assertSame(['Jl. Andi Djemma No. 1, Palopo', '0474321456'], [$r->dataKantor('alamat'), $r->dataKantor('telepon')]);

        $url = route('staf.instansi.surat', $r->request->id);
        $this->get($url)->assertForbidden();
        $this->actingAs($this->akun('hk'))->get($url)->assertForbidden();
        $this->actingAs($this->akun('fo'))->get($url)->assertOk();
        $this->actingAs($this->akun('manager'))->get($url)->assertOk()->assertHeader('Content-Disposition');
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->assertSee('data-lihat-surat', false)->assertSee(e($url), false)->assertSee('data-status-instansi="baru"', false);
    }

    public function test_VI03_verifikasi_hanya_manager_catatan_wajib_dan_tercatat_di_log(): void
    {
        $this->tamuMasuk();
        $pln = Institution::create(['name' => 'PT PLN UP3 Palopo', 'address' => 'Jl. Andi Djemma No. 1', 'default_billing_scheme' => 'upfront']);
        $this->post(route('instansi.store'), self::ISI)->assertRedirect();
        $r = Reservation::sole();
        $this->assertSame($pln->id, $r->institution_id);
        $layanan = app(VerifikasiInstansi::class);

        $this->assertThrows(fn () => $layanan->verifikasi($pln, 'Telepon kantor resmi, dijawab bagian umum', $this->akun('fo')), AuthorizationException::class);
        $this->assertThrows(fn () => $layanan->verifikasi($pln, 'singkat', $this->akun('manager')), ValidationException::class);
        $this->assertFalse($pln->fresh()->terverifikasi());

        // Dari kartu pengajuan: tombol Verifikasi instansi, petunjuk nomor kantor, catatan wajib
        $lw = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->assertSee('Verifikasi instansi')->call('mulaiVerifikasi', $pln->id)
            ->assertSee('Telepon nomor kantor yang Anda cari sendiri (situs resmi/Google Maps), bukan nomor PIC.')
            ->call('simpanVerifikasi')->assertHasErrors('catatanVerifikasi')
            ->set('catatanVerifikasi', 'Telepon 0474-321xxx (nomor dari situs resmi), dijawab Bu Sari bagian umum')->call('simpanVerifikasi')->assertHasNoErrors()
            ->assertSee('data-status-instansi="terverifikasi"', false);
        $pln->refresh();
        $this->assertTrue($pln->terverifikasi());
        $this->assertSame([$this->akun('manager')->id, 'Terverifikasi'], [(int) $pln->verified_by, $pln->labelStatus()]);
        $this->assertTrue(ReservationLog::where('reservation_id', $r->id)->where('note', 'like', 'Instansi PT PLN UP3 Palopo diverifikasi: Telepon 0474-321xxx%')->exists());
        Livewire::actingAs($this->akun('fo'))->test(PengajuanInstansi::class)->call('mulaiVerifikasi', $pln->id)->assertForbidden();

        // Pelanggan › Instansi: kolom dan saring status, siapa dan kapan, batalkan verifikasi dengan alasan
        $daftar = Livewire::actingAs($this->akun('manager'))->test(InstansiPelanggan::class)->assertSee('data-status-instansi="terverifikasi"', false);
        $daftar->set('status', 'baru')->assertDontSee('PT PLN UP3 Palopo');
        $daftar->set('status', '')->call('open', $pln->id)->assertSee('Diverifikasi Lina Hartono')->assertSee('dijawab Bu Sari bagian umum')
            ->call('mulaiVerifikasi', 'batal')->set('catatanVerifikasi', 'Nomor kantor ternyata milik instansi lain')->call('simpanVerifikasi')->assertHasNoErrors();
        $this->assertFalse($pln->fresh()->terverifikasi());
        $this->assertTrue(ReservationLog::where('reservation_id', $r->id)->where('note', 'like', 'Verifikasi instansi PT PLN UP3 Palopo dibatalkan:%')->exists());
    }

    public function test_VI04_skema_kredit_ditolak_di_server_tanpa_verifikasi_atau_surat_dan_diterima_bila_lengkap(): void
    {
        $pln = Institution::create(['name' => 'PT PLN UP3 Palopo', 'address' => 'Jl. Andi Djemma No. 1', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 7]);
        $pic = Customer::create(['full_name' => 'Fajar Nugroho', 'phone' => '081455500006']);
        $layanan = app(ReservasiService::class);
        $ajukan = fn () => $layanan->ajukanInstansi($pic, $pln, CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-13'), 1, null, null);
        $setujui = fn (Reservation $r, string $kamar) => $layanan->setujui($r, $pln->fresh(), [['room_id' => $this->kamar($kamar)->id, 'price' => 360000]], 'due_after_checkout', 'satu_nota', null, $this->akun('manager'));

        // Baru (belum terverifikasi) walau bersurat
        $r = $ajukan();
        $this->lampirkanSurat($r);
        $this->assertThrows(fn () => $setujui($r->fresh('request'), '106'), ValidationException::class, Institution::PESAN_KREDIT);
        // Terverifikasi, tetapi PIC belum dikonfirmasi sebagai pegawai (verifikasi dua tingkat): ditolak walau bersurat
        $pln->update(['verified_at' => now()]);
        $this->assertThrows(fn () => $setujui($r->fresh('request'), '106'), ValidationException::class, $pln->fresh()->pesanPicBelumDikonfirmasi());
        app(VerifikasiInstansi::class)->konfirmasiPic($pic, $pln->fresh(), 'telepon', 'Telepon 0474321456, bagian umum membenarkan', $this->akun('manager'));
        // Terverifikasi dan PIC dikonfirmasi, tanpa surat
        $tanpa = $ajukan();
        $this->assertThrows(fn () => $setujui($tanpa->fresh('request'), '107'), ValidationException::class, Institution::PESAN_KREDIT);
        // Panel: opsi kredit tidak ditawarkan, alasannya tampil
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $tanpa->id, 'setuju')
            ->assertSet('skema', 'upfront')->assertSee('perlu instansi terverifikasi, PIC dikonfirmasi, dan surat');

        // Terverifikasi, PIC dikonfirmasi, dan bersurat: diterima
        $setujui($r->fresh('request'), '106');
        // Disetujui: kredit tetap membayar uang muka dulu
        $this->assertSame('pending_payment', $r->fresh()->status);
        $this->assertTrue($pln->fresh()->bolehKredit($r->fresh()->request));
    }

    public function test_VI05_reservasi_instansi_langsung_menandai_terverifikasi_di_tempat(): void
    {
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('bukaLangsung')->set('masukLangsung', '2026-10-06')->set('keluarLangsung', '2026-10-07')
            ->set('jumlahKamarLangsung', '1')->set('namaPj', 'Bagus Wicaksono')->set('hpPj', '081455500077')
            ->set('pilihan', 'baru')->set('namaBaru', 'Dinas PU Palopo')->set('alamatBaru', 'Jl. Sudirman, Palopo')
            ->set('kamar', [(string) $this->kamar('106')->id])
            // Kredit tanpa surat dan verifikasi ditolak
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')->call('simpanLangsung')->assertHasErrors('skema')
            ->set('suratDilihat', true)->set('verifikasiDiTempat', true)->call('simpanLangsung')->assertHasErrors('catatanDiTempat')
            ->set('catatanDiTempat', 'Surat tugas dilihat langsung, PIC datang ke wisma')
            // Verifikasi dua tingkat: tanpa konfirmasi PIC di tempat kredit masih ditolak
            ->call('simpanLangsung')->assertHasErrors('skema')
            ->set('picDiTempat', true)->call('simpanLangsung')->assertHasErrors('catatanPicDiTempat')
            ->set('catatanPicDiTempat', 'Surat tugas no. 12/2026 mencantumkan nama Bagus Wicaksono')
            ->set('suratLangsung', UploadedFile::fake()->image('surat.jpg'))
            // Uang muka dibayar sekarang lewat transfer
            ->set('metode', 'bank_transfer')->set('bankPengirim', 'BRI')->set('namaPengirim', 'Dinas PU Palopo')
            ->call('simpanLangsung')->assertHasNoErrors();

        $dinas = Institution::where('name', 'Dinas PU Palopo')->sole();
        $this->assertTrue($dinas->terverifikasi());
        $this->assertSame('Surat tugas dilihat langsung, PIC datang ke wisma', $dinas->verification_note);
        $this->assertTrue(Customer::where('phone', '081455500077')->sole()->picDikonfirmasiUntuk($dinas));
        $r = Reservation::with('request')->latest('id')->first();
        $this->assertSame(['confirmed', 'due_after_checkout'], [$r->status, $r->billing_scheme ?? $dinas->default_billing_scheme]);
        Storage::disk('local')->assertExists($r->request->letter_path);
    }
}
