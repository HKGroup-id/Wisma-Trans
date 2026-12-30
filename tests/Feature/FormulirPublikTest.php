<?php

namespace Tests\Feature;

use App\Livewire\Tamu\PesanKamar;
use App\Models\Customer;
use App\Models\Reservation;
use App\Support\BatasPublik;
use App\Support\Jebakan;
use App\Support\Rapikan;
use App\Support\TeksWa;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Formulir publik: batas percobaan per nomor WhatsApp dan per IP, isian jebakan bot dan waktu isi minimal, perapian
 * isian sebelum validasi, batas panjang catatan, dan teks pengguna yang aman di halaman dan pesan WhatsApp.
 */
class FormulirPublikTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const CARI = ['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0', 'pilihan' => 'STD', 'kasur' => 'double'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    private function formulir()
    {
        $this->pastikanTamuMasuk();

        return Livewire::withQueryParams(self::CARI)->test(PesanKamar::class, ['kode' => 'std'])
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va');
    }

    private function instansi(array $isi = [])
    {
        $this->masukSebagaiPic();

        return $this->from(route('instansi'))->post(route('instansi.store'), $isi + ['instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho',
            'phone' => '081277001122', 'masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'jumlah' => 1, 'peserta' => 2]);
    }

    public function test_FP01_batas_percobaan_per_nomor_whatsapp_aktif_setelah_melewati_limit(): void
    {
        for ($i = 0; $i < BatasPublik::PER_HP; $i++) {
            $this->instansi()->assertSessionHasNoErrors();
        }
        $this->instansi()->assertRedirect(route('instansi'))
            ->assertSessionHasErrors(['aksi' => 'Terlalu banyak percobaan. Coba lagi dalam 10 menit.']);
        $this->assertSame(BatasPublik::PER_HP, Reservation::count());

        // Nomor lain dari IP yang sama masih boleh (batas IP lebih longgar)
        $this->instansi(['phone' => '081277003344'])->assertSessionHasNoErrors();

        // Halaman pemesanan kamar: pesan tampil di dekat tombol Bayar (galat aksi), bukan halaman error
        for ($i = 0; $i < BatasPublik::PER_HP; $i++) {
            RateLimiter::hit('batas-publik:pesan-kamar:hp:081299110022', BatasPublik::DETIK_HP);
        }
        $this->formulir()->call('pesan')->assertHasErrors(['aksi' => 'Terlalu banyak percobaan. Coba lagi dalam 10 menit.'])
            ->assertSeeHtml('data-error="aksi"');
    }

    public function test_FP02_isian_jebakan_terisi_dan_kiriman_terlalu_cepat_ditolak(): void
    {
        // Honeypot terisi: ditolak dengan pesan umum, tanpa reservasi
        $this->formulir()->set('situsWeb', 'http://promo.test')->call('pesan')->assertHasErrors(['aksi' => Jebakan::PESAN]);
        $this->instansi([Jebakan::ISIAN => 'http://promo.test'])->assertSessionHasErrors(['aksi' => Jebakan::PESAN]);
        $this->assertSame(0, Reservation::count());

        // Dikirim kurang dari 3 detik sejak halaman dibuka: dianggap bot; setelah itu boleh
        config(['wisma.isi_minimal_detik' => 3]);
        $lw = $this->formulir();
        $lw->call('pesan')->assertHasErrors(['aksi' => Jebakan::PESAN]);
        $this->travel(4)->seconds();
        $lw->call('pesan')->assertHasNoErrors();
        $this->assertSame(1, Reservation::count());

        // Formulir biasa tanpa penanda waktu yang sah juga ditolak
        $this->instansi(['_mulai' => 'palsu'])->assertSessionHasErrors(['aksi' => Jebakan::PESAN]);
        $this->instansi(['_mulai' => Jebakan::penandaMulai()])->assertSessionHasErrors(['aksi' => Jebakan::PESAN]);
        $mulai = Jebakan::penandaMulai();
        $this->travel(4)->seconds();
        $this->instansi(['_mulai' => $mulai])->assertSessionHasNoErrors();

        // Halaman memuat isian jebakan yang tersembunyi dari manusia
        $this->get(route('instansi'))->assertSee('name="situs_web"', false)->assertSee('name="_mulai"', false)->assertSee('tabindex="-1"', false);
    }

    public function test_FP03_isian_dirapikan_sebelum_validasi(): void
    {
        $this->instansi(['name' => '  Fajar   Nugroho ', 'phone' => '+62 852-9816-8090', 'email' => ' Fajar@PLN.Test ',
            'kegiatan' => '  Rapat    kerja  ', 'catatan' => "Butuh   proyektor  \n\n\n\nKursi   teater"])->assertSessionHasNoErrors();
        $c = Customer::where('phone', '085298168090')->sole();
        $this->assertSame(['Fajar Nugroho', 'fajar@pln.test'], [$c->full_name, $c->email]);
        $this->assertStringContainsString("Butuh proyektor\n\nKursi teater", Reservation::sole()->special_request ?? Reservation::sole()->request?->notes ?? '');

        $this->formulir()->set('hp', '+62 852-9816-8090')->set('permintaan', "Kamar   dekat  lift\n\n\n\nTiba malam")->call('pesan')->assertHasNoErrors();
        $r = Reservation::latest('id')->first();
        $this->assertSame('085298168090', $r->customer->phone);
        $this->assertSame("Kamar dekat lift\n\nTiba malam", $r->special_request);
        $this->assertSame('a b', Rapikan::teks("  a \t  b  "));
    }

    public function test_FP04_catatan_lebih_dari_batas_ditolak_dengan_pesan_jelas_dan_ada_penghitung(): void
    {
        $this->formulir()->set('permintaan', str_repeat('a', 501))->call('pesan')->assertHasErrors(['permintaan' => 'Maksimal 500 karakter.']);
        $this->instansi(['catatan' => str_repeat('a', 501)])->assertSessionHasErrors('catatan');
        $this->assertSame(0, Reservation::count());

        $this->formulir()->assertSeeHtml('data-hitung-karakter="isian-permintaan"')->assertSee('/500');
        $this->get(route('instansi'))->assertSee('data-hitung-karakter="catatan"', false);
    }

    public function test_FP06_form_pesan_kamar_membedakan_isian_wajib_dan_opsional(): void
    {
        $html = $this->formulir()->html();

        // Nama, nomor WhatsApp, dan email wajib (sama dengan form Daftar)
        $this->assertSame(3, substr_count($html, 'class="ml-0.5 text-status-dirty" aria-hidden="true">*</span>'));
        $this->assertMatchesRegularExpression('/Nama lengkap(?:\s|<!--.*?-->)*<span class="ml-0\.5 text-status-dirty" aria-hidden="true">\*<\/span><span class="sr-only">\(wajib\)<\/span>/s', $html);
        $this->assertMatchesRegularExpression('/Nomor WhatsApp(?:\s|<!--.*?-->)*<span class="ml-0\.5 text-status-dirty" aria-hidden="true">\*<\/span><span class="sr-only">\(wajib\)<\/span>/s', $html);
        $this->assertMatchesRegularExpression('/Email(?:\s|<!--.*?-->)*<span class="ml-0\.5 text-status-dirty" aria-hidden="true">\*<\/span><span class="sr-only">\(wajib\)<\/span>/s', $html);
        $this->assertStringNotContainsString('Email (opsional)', $html);
        $this->assertStringContainsString('aria-required="true"', $html);
    }

    public function test_FP05_teks_pengguna_aman_di_halaman_dan_whatsapp(): void
    {
        // Tanda format WhatsApp dari teks pengguna tidak menebalkan/memiringkan bagian lain pesan
        $this->assertSame("\u{2217}Promo\u{2217} jam\u{02CD}10 \u{223C}coret\u{223C}", TeksWa::aman('*Promo* jam_10 ~coret~'));

        // Teks berisi HTML ditampilkan apa adanya (di-escape), bukan dijalankan
        $this->instansi(['kegiatan' => '<script>alert(1)</script> Rapat'])->assertSessionHasNoErrors();
        $r = Reservation::sole();
        $this->get($r->urlStatus())->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }
}
