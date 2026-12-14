<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Konfirmasi keluar bersama (x-konfirmasi-keluar): tombol Keluar di sidebar dan menu profil staf (serta menu akun tamu)
 * membuka modal yang sama lewat event; hanya "Keluar" yang mengirim POST logout.
 */
class KonfirmasiKeluarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
    }

    public function test_KK01_sidebar_dan_menu_profil_membuka_modal_yang_sama(): void
    {
        $html = $this->actingAs($this->akun('fo'))->get(route('staf.dashboard'))->assertOk()->getContent();

        // Kedua tombol hanya membuka modal (tidak lagi mengirim form sendiri); menu profil ditutup saat modal dibuka
        $sidebar = Str::before(Str::after($html, 'data-sidebar-keluar'), '</button>');
        $this->assertStringContainsString('type="button"', $sidebar);
        $this->assertStringContainsString("\$dispatch('konfirmasi-keluar')", $sidebar);
        $this->assertMatchesRegularExpression("/@click=\"akun = false; \\\$dispatch\('konfirmasi-keluar', \{ kembali: \\\$refs.tombolAkun \}\)\" data-menu-keluar/", $html);

        // Satu modal saja, dengan form logout yang sudah ada (CSRF) di dalamnya
        $this->assertSame(1, substr_count($html, 'data-konfirmasi-keluar="staf"'));
        $this->assertSame(1, substr_count($html, 'action="'.route('logout').'"'));
        $modal = Str::after($html, 'data-konfirmasi-keluar="staf"');
        $this->assertStringContainsString('role="dialog" aria-modal="true" aria-labelledby="judul-konfirmasi-keluar"', $modal);
        $this->assertStringContainsString('id="judul-konfirmasi-keluar"', $modal);
        // Gaya ringkas rata tengah: ikon keluar, judul "Keluar dari akun", satu kalimat; lebar maksimal 340px
        $this->assertStringContainsString('data-ikon-keluar', $modal);
        $this->assertStringContainsString('>Keluar dari akun</h2>', $modal);
        $this->assertStringContainsString('>Apakah Anda yakin ingin keluar dari akun Anda?</p>', $modal);
        $this->assertStringContainsString('max-w-[340px]', $modal);
        $this->assertStringContainsString('grid grid-cols-2', $modal);
        $this->assertMatchesRegularExpression('/<form x-ref="form" method="POST" action="'.preg_quote(route('logout'), '/').'"[^>]*>\s*<input type="hidden" name="_token"/', $modal);
        $this->assertStringContainsString('x-ref="batal"', $modal);
        $this->assertStringContainsString("proses ? 'Keluar...' : 'Keluar'", $modal);
    }

    public function test_KK02_menu_akun_tamu_memakai_teks_versi_tamu(): void
    {
        $tamu = User::where('email', 'citra@contoh.id')->firstOrFail();
        $html = $this->actingAs($tamu)->get(route('home'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-konfirmasi-keluar="tamu"'));
        // Teks sama dengan panel staf
        $this->assertStringContainsString('>Keluar dari akun</h2>', $html);
        $this->assertStringContainsString('>Apakah Anda yakin ingin keluar dari akun Anda?</p>', $html);
        $this->assertStringContainsString('data-menu-keluar', $html);
        $this->assertStringContainsString('data-laci-keluar', $html);

        // Pengunjung tanpa akun: tidak ada modal keluar
        auth()->logout();
        $this->get(route('home'))->assertOk()->assertDontSee('data-konfirmasi-keluar', false);
    }

    public function test_KK03_membuka_halaman_tidak_keluar_ya_keluar_mengakhiri_sesi(): void
    {
        // Membuka (dan membatalkan) modal tidak mengirim apa pun: sesi tetap ada
        $this->actingAs($this->akun('fo'))->get(route('staf.dashboard'))->assertOk();
        $this->assertAuthenticated();

        // Keluar = POST logout: staf kembali ke halaman masuk
        $this->post(route('logout'))->assertRedirect(route('login'))->assertSessionHas('status', 'Anda sudah keluar.');
        $this->assertGuest();
        $this->get(route('staf.dashboard'))->assertRedirect();

        // Tamu kembali ke beranda seperti sebelumnya
        $this->actingAs(User::where('email', 'citra@contoh.id')->firstOrFail())->post(route('logout'))->assertRedirect(route('home'));
        $this->assertGuest();
    }
}
