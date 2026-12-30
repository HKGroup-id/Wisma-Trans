<?php

namespace Tests\Feature;

use App\Livewire\Tamu\Profil;
use App\Notifications\KataSandiDiubah;
use App\Support\FotoProfil;
use App\Support\SesiPerangkat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Halaman Profil: ubah data diri (ikut ke data pelanggan) dan kata sandi, untuk tamu maupun staf. */
class ProfilTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $pelanggan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $akun = $this->akun('customer');
        $akun->forceFill(['phone' => '081277770001'])->save();
        $this->pelanggan = DB::table('customers')->insertGetId([
            'user_id' => $akun->id, 'full_name' => $akun->name, 'phone' => '081277770001', 'email' => $akun->email, 'is_active' => 1,
        ]);
    }

    public function test_PR01_halaman_profil_butuh_login_dan_tampil_untuk_tamu_dan_staf(): void
    {
        $this->get(route('profil'))->assertRedirect(route('login'));
        $this->actingAs($this->akun('customer'))->get(route('profil'))->assertOk()->assertSee('Data diri')->assertSee('Lihat pesanan saya');
        // Staf membuka profil di panel staf, tanpa ringkasan pesanan
        $this->actingAs($this->akun('fo'))->get(route('profil'))->assertOk()->assertSee('Panel Staf')->assertDontSee('Lihat pesanan saya');
    }

    public function test_PR02_ubah_data_diri_ikut_memperbarui_data_pelanggan(): void
    {
        Livewire::actingAs($this->akun('customer'))->test(Profil::class)
            ->set('name', 'Citra  Lestari  D’Silva')->set('phone', '+62 812-7777-0099')->set('email', 'CITRA.BARU@contoh.id')
            ->set('gender', 'P')->set('lahirTahun', '1995')->set('lahirBulan', '4')->set('lahirTanggal', '12')
            ->call('simpanData')->assertHasNoErrors()->assertDispatched('toast');

        $this->assertDatabaseHas('users', ['id' => $this->akun('customer')->id, 'name' => "Citra Lestari D'Silva", 'phone' => '081277770099', 'email' => 'citra.baru@contoh.id']);
        $this->assertDatabaseHas('customers', ['id' => $this->pelanggan, 'full_name' => "Citra Lestari D'Silva", 'phone' => '081277770099', 'email' => 'citra.baru@contoh.id',
            'gender' => 'P', 'date_of_birth' => '1995-04-12']);
    }

    public function test_PR03_email_dan_nomor_milik_akun_lain_ditolak(): void
    {
        $lain = $this->akun('fo');
        $lain->forceFill(['phone' => '081355550001'])->save();

        Livewire::actingAs($this->akun('customer'))->test(Profil::class)
            ->set('email', $lain->email)->set('phone', '081355550001')->set('name', 'C1tra')
            ->call('simpanData')
            ->assertHasErrors(['email' => 'unique', 'phone' => 'unique', 'name' => 'regex']);
    }

    public function test_PR04_ganti_kata_sandi_butuh_sandi_lama_yang_benar(): void
    {
        $akun = $this->akun('customer');
        Livewire::actingAs($akun)->test(Profil::class)
            ->set('sandiLama', 'salah123')->set('sandiBaru', 'sandibaru123')->set('sandiBaru_confirmation', 'sandibaru123')
            ->call('simpanSandi')->assertHasErrors(['sandiLama'])
            ->set('sandiLama', 'password')->set('sandiBaru', 'password')->set('sandiBaru_confirmation', 'password')
            ->call('simpanSandi')->assertHasErrors(['sandiBaru'])
            ->set('sandiLama', 'password')->set('sandiBaru', 'sandibaru123')->set('sandiBaru_confirmation', 'beda')
            ->call('simpanSandi')->assertHasErrors(['sandiBaru' => 'Kata sandi belum sama.'])
            ->set('sandiLama', 'password')->set('sandiBaru', 'sandibaru123')->set('sandiBaru_confirmation', 'sandibaru123')
            ->call('simpanSandi')->assertHasNoErrors()->assertSet('sandiLama', '');

        $this->assertTrue(Hash::check('sandibaru123', $akun->fresh()->password));
    }

    public function test_PR05_akun_google_tanpa_sandi_bisa_membuat_kata_sandi(): void
    {
        $akun = $this->akun('customer');
        $akun->forceFill(['password' => null])->save();
        DB::table('social_accounts')->insert(['user_id' => $akun->id, 'provider' => 'google', 'provider_user_id' => 'g-123', 'provider_email' => $akun->email]);

        $this->actingAs($akun)->get(route('profil'))->assertSee('Belum diatur. Anda masuk dengan Google.')->assertSee('Atur kata sandi')
            ->assertDontSee('id="sandi-lama"', false)->assertSee('Terhubung');
        Livewire::actingAs($akun)->test(Profil::class)
            ->set('sandiBaru', 'sandibaru123')->set('sandiBaru_confirmation', 'sandibaru123')
            ->call('simpanSandi')->assertHasNoErrors();

        $this->assertTrue(Hash::check('sandibaru123', $akun->fresh()->password));
    }

    public function test_PR05_menu_akun_staf_sesuai_peran(): void
    {
        // Semua staf: Profil saya dan Keluar; Admin dan Manager juga Lihat situs
        foreach (['admin' => true, 'manager' => true, 'fo' => false, 'fnb' => false, 'hk' => false] as $peran => $situs) {
            $r = $this->actingAs($this->akun($peran))->get(route('staf.dashboard'))->assertOk()
                ->assertSee('Keluar')->assertSee('href="'.route('profil').'"', false)->assertSee('Profil saya');
            $situs ? $r->assertSee('data-menu-situs', false) : $r->assertDontSee('data-menu-situs', false);
        }
    }

    public function test_PR06_bawah_sidebar_staf_lihat_situs_dan_keluar(): void
    {
        // Ciut/lebar sidebar hanya lewat tombol menu di kepala; bawah sidebar: Lihat situs tamu (Admin, Manager) dan Keluar (dengan konfirmasi)
        foreach (['admin' => true, 'manager' => true, 'fo' => false, 'fnb' => false, 'hk' => false] as $peran => $situs) {
            $r = $this->actingAs($this->akun($peran))->get(route('staf.dashboard'))->assertOk()
                ->assertDontSee('Ciutkan</span>', false)->assertSee('data-tombol-menu', false)
                ->assertSee('data-sidebar-keluar', false)->assertSee('Apakah Anda yakin ingin keluar dari akun Anda?');
            $situs ? $r->assertSee('data-sidebar-situs', false)->assertSee('Lihat situs tamu')->assertSee('target="_blank" rel="noopener"', false)
                : $r->assertDontSee('data-sidebar-situs', false)->assertDontSee('Lihat situs tamu');
        }
    }

    public function test_PR07_tanggal_lahir_dari_tiga_pilihan(): void
    {
        Carbon::setTestNow('2026-11-01 10:00:00');
        $akun = $this->akun('customer');
        $lw = Livewire::actingAs($akun)->test(Profil::class)
            // Pilihan tahun 17-100 tahun lalu, terbaru dulu; singkatan bulan bahasa Indonesia
            // Dropdown kisi (bukan <select> atau kalender peramban): Tgl, Bulan, Tahun
            ->assertSeeHtmlInOrder(['data-pilih-lahir="tgl"', 'data-pilih-lahir="bln"', 'data-pilih-lahir="thn"'])
            ->assertSeeHtml('data-pilihan-tahun="2009,2008,')->assertSeeHtml(',1927,1926"')
            ->assertSeeHtml('u0022Apr')->assertSeeHtml('u0022April')
            ->assertDontSee('type="date"', false)->assertDontSee('<select', false);

        // Sebagian diisi: ditolak dengan pesan di bawah baris
        $lw->set('lahirTanggal', '12')->set('lahirBulan', '4')->call('simpanData')->assertHasErrors(['lahir' => Profil::PESAN_LAHIR]);
        // 31 April tidak ada
        $lw->set('lahirTahun', '1995')->set('lahirTanggal', '31')->call('simpanData')->assertHasErrors(['lahir' => 'Tanggal lahir tidak valid.']);
        // Masa depan
        $lw->set('lahirTahun', '2026')->set('lahirBulan', '12')->set('lahirTanggal', '1')->call('simpanData')->assertHasErrors(['lahir' => 'Tanggal lahir tidak boleh di masa depan.']);
        $this->assertDatabaseHas('customers', ['id' => $this->pelanggan, 'date_of_birth' => null]);

        // Ganti bulan: tanggal yang tidak ada dipotong ke tanggal terakhir; Februari kabisat 29 hari
        $lw->set('lahirTahun', '1996')->set('lahirBulan', '1')->set('lahirTanggal', '31')->set('lahirBulan', '2')->assertSet('lahirTanggal', '29')
            ->set('lahirTahun', '1995')->assertSet('lahirTanggal', '28')->assertViewHas('jumlahHari', 28);

        $lw->set('lahirBulan', '4')->set('lahirTanggal', '12')->call('simpanData')->assertHasNoErrors();
        $this->assertDatabaseHas('customers', ['id' => $this->pelanggan, 'date_of_birth' => '1995-04-12']);

        // Dibuka lagi: tiga pilihan terisi; dikosongkan semua: tanggal lahir dihapus
        Livewire::actingAs($akun)->test(Profil::class)->assertSet('lahirTanggal', '12')->assertSet('lahirBulan', '4')->assertSet('lahirTahun', '1995')
            ->set('lahirTanggal', '')->set('lahirBulan', '')->set('lahirTahun', '')->call('simpanData')->assertHasNoErrors();
        $this->assertDatabaseHas('customers', ['id' => $this->pelanggan, 'date_of_birth' => null]);
    }

    public function test_PR08_keamanan_akun_modal_dan_syarat_kata_sandi(): void
    {
        Notification::fake();
        $akun = $this->akun('customer');

        $this->actingAs($akun)->get(route('profil'))->assertOk()
            ->assertSeeInOrder(['Keamanan akun', 'Kata sandi', '••••••••••', 'Ubah kata sandi', 'Google'])
            ->assertSee('autocomplete="current-password"', false)->assertSee('autocomplete="new-password"', false)
            ->assertSee('aria-label="Tampilkan kata sandi"', false)->assertDontSee('Tampilkan kata sandi</label>', false)
            ->assertSee('Keluarkan akun ini dari perangkat lain')->assertSee('data-syarat-sandi', false)->assertDontSee('Ganti kata sandi');

        // Syarat diperiksa di server: tanpa angka, sama dengan yang sekarang
        Livewire::actingAs($akun)->test(Profil::class)
            ->set('sandiLama', 'password')->set('sandiBaru', 'sandibaru')->set('sandiBaru_confirmation', 'sandibaru')
            ->call('simpanSandi')->assertHasErrors(['sandiBaru' => 'Kata sandi harus memuat huruf dan angka.']);
        $akun->forceFill(['password' => 'lama12345'])->save();
        Livewire::actingAs($akun)->test(Profil::class)
            ->set('sandiLama', 'lama12345')->set('sandiBaru', 'lama12345')->set('sandiBaru_confirmation', 'lama12345')
            ->call('simpanSandi')->assertHasErrors(['sandiBaru' => 'Kata sandi baru harus berbeda dari kata sandi saat ini.']);

        // Berhasil: modal ditutup, pesan di kartu, email pemberitahuan, perangkat lain dikeluarkan
        $versi = SesiPerangkat::versi($akun);
        Livewire::actingAs($akun)->test(Profil::class)
            ->set('sandiLama', 'lama12345')->set('sandiBaru', 'baru12345')->set('sandiBaru_confirmation', 'baru12345')
            ->call('simpanSandi')->assertHasNoErrors()->assertDispatched('tutup-modal', id: 'modal-sandi')
            ->assertSet('sandiBerhasil', true)->assertSee('Kata sandi berhasil diubah.');
        $this->assertTrue(Hash::check('baru12345', $akun->fresh()->password));
        $this->assertSame($versi + 1, SesiPerangkat::versi($akun));
        Notification::assertSentTo($akun, KataSandiDiubah::class, fn ($n) => str_contains(implode(' ', $n->toMail($akun)->introLines),
            'Kata sandi akun Wisma Trans Anda baru saja diubah. Bila ini bukan Anda, segera hubungi resepsionis.'));

        // Tanpa centang: perangkat lain tetap masuk
        Livewire::actingAs($akun)->test(Profil::class)->set('keluarkanLain', false)
            ->set('sandiLama', 'baru12345')->set('sandiBaru', 'lagi12345')->set('sandiBaru_confirmation', 'lagi12345')
            ->call('simpanSandi')->assertHasNoErrors();
        $this->assertSame($versi + 1, SesiPerangkat::versi($akun));

        // Sesi lama (versi tertinggal) dikeluarkan pada permintaan berikutnya
        $this->actingAs($akun)->withSession([SesiPerangkat::SESSION => $versi])->get(route('profil'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_PR09_kata_sandi_saat_ini_salah_dibatasi_lima_kali(): void
    {
        $akun = $this->akun('customer');
        $lw = Livewire::actingAs($akun)->test(Profil::class)->set('sandiBaru', 'baru12345')->set('sandiBaru_confirmation', 'baru12345');
        for ($i = 0; $i < Profil::MAKS_SALAH; $i++) {
            $lw->set('sandiLama', 'salah'.$i)->call('simpanSandi')->assertHasErrors(['sandiLama' => 'Kata sandi saat ini salah.']);
        }
        // Percobaan berikutnya, walau benar, ditolak sampai 15 menit
        $lw->set('sandiLama', 'password')->call('simpanSandi')->assertHasErrors(['sandiLama' => 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.']);
        $this->assertTrue(Hash::check('password', $akun->fresh()->password));
    }

    public function test_PR10_unggah_foto_profil_diproses_400_persegi(): void
    {
        Storage::fake('public');
        $akun = $this->akun('customer');

        // Kartu profil: tombol kamera, pemilih berkas, modal pratinjau; belum ada foto = inisial tanpa "Hapus foto"
        $this->actingAs($akun)->get(route('profil'))->assertOk()
            ->assertSee('aria-label="Ganti foto profil"', false)->assertSee('accept="image/jpeg,image/png,image/webp"', false)
            ->assertSee('data-modal-foto', false)->assertSee('Simpan foto')->assertSee('data-avatar="inisial"', false)->assertDontSee('Hapus foto');

        // Foto lanskap 900x500: dipotong tengah dan diperkecil ke 400x400
        Livewire::actingAs($akun)->test(Profil::class)
            ->set('foto', UploadedFile::fake()->image('liburan saya.jpg', 900, 500))->assertHasNoErrors()->assertSet('fotoSiap', true)
            ->call('simpanFoto')->assertHasNoErrors()->assertDispatched('tutup-modal', id: 'modal-foto')->assertSet('foto', null)->assertSet('fotoSiap', false);

        $berkas = $akun->fresh()->photo;
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.(webp|jpg)$/', $berkas, 'nama acak, bukan nama asli, tanpa folder atau URL');
        Storage::disk('public')->assertExists('avatars/'.$berkas);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get('avatars/'.$berkas));
        $this->assertSame([400, 400], [$w, $h]);
        $this->assertSame(asset('storage/avatars/'.$berkas), $akun->fresh()->urlFoto());

        $this->actingAs($akun->fresh())->get(route('profil'))->assertSee('data-avatar="foto"', false)->assertSee('Hapus foto');
    }

    public function test_PR11_foto_bukan_gambar_terlalu_besar_atau_kecil_ditolak(): void
    {
        Storage::fake('public');
        $lw = Livewire::actingAs($this->akun('customer'))->test(Profil::class);

        $lw->set('foto', UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf'))->assertHasErrors(['foto' => FotoProfil::PESAN]);
        $lw->set('foto', UploadedFile::fake()->image('besar.jpg', 800, 800)->size(2100))->assertHasErrors(['foto' => FotoProfil::PESAN]);
        $lw->set('foto', UploadedFile::fake()->image('kecil.png', 150, 150))->assertHasErrors(['foto' => 'Foto minimal 200×200 piksel.'])->assertSet('fotoSiap', false);
        $lw->call('simpanFoto')->assertHasErrors('foto');

        $this->assertNull($this->akun('customer')->fresh()->photo);
        $this->assertSame([], Storage::disk('public')->allFiles('avatars'));
    }

    public function test_PR12_ganti_dan_hapus_foto_membuang_berkas_lama(): void
    {
        Storage::fake('public');
        $akun = $this->akun('customer');
        $lw = Livewire::actingAs($akun)->test(Profil::class);

        $lw->set('foto', UploadedFile::fake()->image('a.png', 300, 300))->call('simpanFoto')->assertHasNoErrors();
        $lama = $akun->fresh()->photo;
        $lw->set('foto', UploadedFile::fake()->image('b.png', 500, 500))->call('simpanFoto')->assertHasNoErrors();
        $baru = $akun->fresh()->photo;

        $this->assertNotSame($lama, $baru);
        Storage::disk('public')->assertMissing('avatars/'.$lama);
        Storage::disk('public')->assertExists('avatars/'.$baru);

        $lw->call('hapusFoto')->assertDispatched('toast')->assertDispatched('avatar-diubah', url: null);
        $this->assertNull($akun->fresh()->photo);
        Storage::disk('public')->assertMissing('avatars/'.$baru);
        $this->assertNull($akun->fresh()->urlFoto());
    }

    public function test_PR13_komponen_avatar_inisial_atau_foto(): void
    {
        Storage::fake('public');
        $akun = $this->akun('customer');
        $akun->forceFill(['name' => 'Citra Lestari'])->save();

        $html = Blade::render('<x-avatar :user="$u" :ukuran="28" />', ['u' => $akun]);
        $this->assertStringContainsString('data-avatar="inisial"', $html);
        $this->assertStringContainsString('CL', $html);
        $this->assertStringContainsString('width: 28px', $html);
        $this->assertStringNotContainsString('<img', $html);

        // Kolom berisi nama berkas yang tidak ada di disk: tetap inisial
        $akun->forceFill(['photo' => 'hilang.webp'])->save();
        $this->assertStringContainsString('data-avatar="inisial"', Blade::render('<x-avatar :user="$u" />', ['u' => $akun]));

        Storage::disk('public')->put('avatars/ada.webp', 'x');
        $akun->forceFill(['photo' => 'ada.webp'])->save();
        $html = Blade::render('<x-avatar :user="$u" />', ['u' => $akun]);
        $this->assertStringContainsString('data-avatar="foto"', $html);
        $this->assertStringContainsString('storage/avatars/ada.webp', $html);

        // Navbar tamu (28px), header panel staf (32px, Model F2), dan daftar pengguna Admin
        $this->actingAs($akun)->get(route('profil'))->assertSee('width: 28px', false);
        $this->actingAs($this->akun('admin'))->get(route('staf.pengguna.index'))->assertOk()->assertSee('width: 32px', false)->assertSee('width: 34px', false);
    }

    public function test_PR14_susunan_data_diri_dan_jenis_kelamin_segmen(): void
    {
        $akun = $this->akun('customer');
        $this->actingAs($akun)->get(route('profil'))->assertOk()
            // Alamat tamu sudah tidak ada (kolom customers.address dihapus)
            ->assertSeeInOrder(['Nama lengkap', 'Nomor WhatsApp', 'Email', 'data-baris-identitas', 'Jenis kelamin', 'Tanggal lahir'], false)
            ->assertDontSee('Alamat untuk nota')
            ->assertSee('data-segmen-gender', false)->assertSee('role="radiogroup"', false)
            ->assertSeeInOrder(['Tidak diisi', 'Laki-laki', 'Perempuan'])
            ->assertSeeInOrder(['>Tgl<', '>Bulan<', '>Tahun<'], false)->assertSee('role="listbox"', false);

        Livewire::actingAs($akun)->test(Profil::class)->set('gender', 'L')->call('simpanData')->assertHasNoErrors();
        $this->assertDatabaseHas('customers', ['id' => $this->pelanggan, 'gender' => 'L']);
        Livewire::actingAs($akun)->test(Profil::class)->assertSet('gender', 'L')->set('gender', '')->call('simpanData')->assertHasNoErrors();
        $this->assertDatabaseHas('customers', ['id' => $this->pelanggan, 'gender' => null]);
    }
}
