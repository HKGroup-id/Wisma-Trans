<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Halaman Kontak (docs/mockup/kontak-final.png): bagian atas dengan jendela chat topik WhatsApp, peta dengan kartu
 * Datang langsung, dan pita Pintasan. Semua data dari $wisma dan pengaturan.
 */
class KontakBagianAtasTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
    }

    /** HTML konten halaman (tanpa header dan footer situs). */
    private function isi(): string
    {
        return Str::before(Str::after($this->get(route('kontak'))->assertOk()->getContent(), '<main'), '<footer');
    }

    private function wa(string $teks): string
    {
        return 'https://wa.me/'.config('wisma.whatsapp').'?text='.rawurlencode($teks);
    }

    public function test_KA01_telepon_alamat_dan_jam_dari_pengaturan(): void
    {
        Setting::set('check_in_time', '13:30');
        Setting::set('check_out_time', '11:00');
        $html = $this->isi();

        $tel = preg_replace('/\D/', '', (string) config('wisma.telepon'));
        $this->assertMatchesRegularExpression('#<a href="tel:'.$tel.'" data-aksi-telepon data-nomor-telepon[^>]*>'.preg_quote(e(config('wisma.telepon')), '#').'</a>#', $html);
        $this->assertStringContainsString('Lebih suka telepon?', $html);
        $this->assertStringContainsString(e(implode(', ', config('wisma.alamat'))), $html);
        $this->assertMatchesRegularExpression('#data-jam="Resepsionis">24 jam<#', $html);
        $this->assertMatchesRegularExpression('#data-jam="Check-in">13\.30<#', $html);
        $this->assertMatchesRegularExpression('#data-jam="Check-out">11\.00<#', $html);
        $this->assertStringContainsString('Butuh bantuan?', $html);
        $this->assertStringContainsString('Chat saja kami.', $html);
    }

    public function test_KA02_peta_dan_kartu_datang_langsung(): void
    {
        $html = $this->isi();
        $maps = 'https://maps.app.goo.gl/1zgjjPLge9yRiE4Y6';
        $this->assertSame(1, substr_count($html, '<a href="'.$maps.'" target="_blank" rel="noopener" data-petunjuk-arah'));
        $this->assertStringContainsString('title="Lokasi Wisma Trans di peta"', $html);
        $this->assertStringContainsString('loading="lazy"', $html);
        $this->assertStringContainsString('data-kartu-peta', $html);
        $this->assertStringContainsString('Datang langsung', $html);
        $this->assertStringContainsString('data-salin-alamat', $html);
        $this->assertStringContainsString('navigator.clipboard', $html);
        $this->assertStringContainsString("'Alamat disalin'", $html);

        // Tanpa tautan peta: tombol Petunjuk arah tidak tampil
        view()->composer('tamu.kontak', function ($view) {
            $view->with('wisma', ['maps' => ''] + $view->getData()['wisma']);
        });
        $this->assertStringNotContainsString('data-petunjuk-arah', $this->isi());
    }

    public function test_KA03_media_sosial_hanya_yang_terisi_tanpa_href_pagar(): void
    {
        $html = $this->isi();
        $this->assertStringNotContainsString('href="#"', $html);
        $this->assertStringContainsString('data-sosial="Instagram"', $html);
        $this->assertStringContainsString('@wisma.trans', $html);
        $this->assertStringContainsString('data-sosial="Facebook"', $html);

        view()->composer('tamu.kontak', function ($view) {
            $view->with('wisma', ['facebook' => ''] + $view->getData()['wisma']);
        });
        $html = $this->isi();
        $this->assertStringContainsString('data-sosial="Instagram"', $html);
        $this->assertStringNotContainsString('data-sosial="Facebook"', $html);
    }

    public function test_KA04_pintasan_mengikuti_status_masuk(): void
    {
        $html = $this->isi();
        $this->assertStringContainsString('Mau langsung urus sendiri?', $html);
        foreach ([['Cek pesanan', route('cek')], ['Pesan kamar', route('kamar')], ['Sewa aula', route('aula')], ['Pengajuan instansi', route('instansi')]] as [$l, $u]) {
            $this->assertStringContainsString('<a href="'.$u.'" data-pintasan="'.$l.'"', $html, $l);
        }
        $this->assertStringNotContainsString('data-pintasan="Pesanan saya"', $html);
        // Urutan: Pesan kamar, Pengajuan instansi, Sewa aula, Cek pesanan
        preg_match_all('/data-pintasan="([^"]+)"/', $html, $m);
        $this->assertSame(['Pesan kamar', 'Pengajuan instansi', 'Sewa aula', 'Cek pesanan'], $m[1]);

        $this->actingAs($this->akun('customer'));
        $html = $this->isi();
        $this->assertStringContainsString('<a href="'.route('pesanan').'" data-pintasan="Pesanan saya"', $html);
        $this->assertStringNotContainsString('data-pintasan="Cek pesanan"', $html);
        preg_match_all('/data-pintasan="([^"]+)"/', $html, $m);
        $this->assertSame(['Pesan kamar', 'Pengajuan instansi', 'Sewa aula', 'Pesanan saya'], $m[1]);
    }

    public function test_KA05_enam_topik_whatsapp_dan_buka_whatsapp_bawaan_topik_pertama(): void
    {
        $html = $this->isi();
        $topik = [['Reservasi kamar', 'reservasi kamar'], ['Sewa aula', 'sewa aula'], ['Restoran', 'menu restoran'], ['Laundry', 'layanan laundry'],
            ['Instansi / rombongan', 'reservasi untuk instansi'], ['Lainnya', null]];
        foreach ($topik as [$judul, $isi]) {
            $teks = 'Halo Wisma Trans, saya ingin bertanya'.($isi ? ' tentang '.$isi : '').'.';
            $this->assertStringContainsString('href="'.e($this->wa($teks)).'" target="_blank" rel="noopener" data-topik-wa="'.e($judul).'"', $html, $judul);
        }
        $this->assertSame(6, substr_count($html, 'data-topik-wa="'));
        // Klik topik hanya memilih (Alpine); tanpa JavaScript tautan tetap membuka WhatsApp
        $this->assertSame(6, substr_count($html, '@click.prevent="pilih = '));

        // Tombol Buka WhatsApp dan pratinjau bawaannya topik pertama
        $pertama = 'Halo Wisma Trans, saya ingin bertanya tentang reservasi kamar.';
        $this->assertMatchesRegularExpression('#<a href="'.preg_quote(e($this->wa($pertama)), '#').'" :href="topik\[pilih\]\[1\]" target="_blank" rel="noopener" data-aksi-whatsapp#', $html);
        $this->assertStringContainsString('Buka WhatsApp', $html);
        $this->assertStringContainsString('Pesan yang akan terkirim', $html);
        $this->assertStringContainsString('“'.$pertama.'”', $html);
        // Pratinjau bukan isian
        $pratinjau = Str::before(Str::after($html, 'data-pratinjau-pesan'), 'data-aksi-whatsapp');
        $this->assertStringNotContainsString('<input', $pratinjau);
        $this->assertStringNotContainsString('<textarea', $pratinjau);
    }

    public function test_KA06_kartu_info_lama_dan_banner_tidak_tampil(): void
    {
        $html = $this->get(route('kontak'))->assertOk()->getContent();
        foreach (['data-kartu-info', 'data-kartu="telepon"', 'data-kartu="alamat"', 'data-kartu="jam"', 'data-kartu="sosial"', 'id="judul-topik"', 'data-ikon-wa-judul', 'Media sosial</h2>'] as $lama) {
            $this->assertStringNotContainsString($lama, $html, $lama);
        }
        // Banner kepala halaman (gradasi foto) tidak dipakai lagi
        $this->assertStringNotContainsString('rgba(40,27,18,.55)', $html);
        $this->assertStringNotContainsString('di samping, pesan pembukanya', strip_tags($html));
        $this->assertStringContainsString('<span class="hidden lg:inline">samping</span><span class="lg:hidden">bawah</span>', $html);
    }
}
