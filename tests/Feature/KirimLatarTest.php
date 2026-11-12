<?php

namespace Tests\Feature;

use App\Livewire\Staf\Layanan\KetersediaanMenu;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Service;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Realtime\Denyut;
use App\Services\Reservasi\ReservasiService;
use App\Support\KirimLatar;
use App\Support\KirimNanti;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Pengiriman WhatsApp/email/PDF di proses latar (php artisan serve / Apache XAMPP tidak punya fastcgi_finish_request,
 * sehingga defer() tetap ditunggu browser), dan area denyut "menu".
 */
class KirimLatarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    /** @var list<string> berkas yang diluncurkan */
    private array $diluncurkan = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withDefer();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte', 'services.midtrans.server_key' => null]);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        KirimLatar::$paksa = true;
        KirimLatar::$peluncur = function (string $berkas) {
            $this->diluncurkan[] = $berkas;

            return true;
        };
    }

    protected function tearDown(): void
    {
        KirimLatar::$paksa = null;
        KirimLatar::$peluncur = null;
        parent::tearDown();
    }

    private function reservasi(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
        $this->akhiriRequest(); // pesan "reservasi dibuat"
        $this->diluncurkan = [];
        foreach ($this->berkasTersisa() as $b) {
            $this->artisan('kirim:latar', ['berkas' => $b])->assertExitCode(0);
        }

        return $r;
    }

    private function akhiriRequest(): void
    {
        app(DeferredCallbackCollection::class)->invoke();
    }

    /** @return list<string> */
    private function berkasTersisa(): array
    {
        return array_map('basename', glob(KirimLatar::jalur('*.bin')) ?: []);
    }

    private function waTerkirim(string $teks): int
    {
        return Http::recorded(fn (Request $q) => str_contains((string) ($q['message'] ?? ''), $teks))->count();
    }

    public function test_KL01_uang_muka_diterima_dikirim_dari_proses_latar_bukan_dari_request(): void
    {
        $r = $this->reservasi();
        app(PembayaranMidtrans::class)->terapkan(['order_id' => $r->awalanMidtrans().'-AAAA', 'transaction_status' => 'settlement',
            'payment_type' => 'qris', 'gross_amount' => (string) $r->dp_amount_required]);
        $this->assertSame('confirmed', $r->fresh()->status);

        // Akhir request: satu berkas untuk satu proses latar; request ini sendiri tidak mengirim apa pun
        $this->akhiriRequest();
        $this->assertCount(1, $this->diluncurkan);
        $this->assertSame($this->diluncurkan, $this->berkasTersisa());
        $this->assertSame(0, $this->waTerkirim('sudah kami terima'));
        Mail::assertNothingSent();

        // Proses latar: WhatsApp dan email (dengan PDF nota) terkirim, berkas dihapus
        $this->artisan('kirim:latar', ['berkas' => $this->diluncurkan[0]])->assertExitCode(0);
        $this->assertSame(1, $this->waTerkirim('uang muka *Rp360.000* sudah kami terima'));
        Mail::assertSentCount(1);
        $this->assertSame([], $this->berkasTersisa());

        // Dijalankan lagi dengan nama berkas yang sama: tidak ada kiriman ganda
        $this->artisan('kirim:latar', ['berkas' => $this->diluncurkan[0]])->assertExitCode(0);
        $this->assertSame(1, $this->waTerkirim('sudah kami terima'));
    }

    public function test_KL02_proses_latar_gagal_diluncurkan_tetap_dikirim_di_request_ini(): void
    {
        KirimLatar::$peluncur = fn () => false;
        KirimNanti::jalankan(static fn () => Http::post('https://api.fonnte.com/send', ['target' => '0812', 'message' => 'uji cadangan']));
        $this->akhiriRequest();

        $this->assertSame(1, $this->waTerkirim('uji cadangan'));
        $this->assertSame([], $this->berkasTersisa());
    }

    public function test_KL03_berkas_yang_diubah_ditolak_dan_nama_berkas_aneh_diabaikan(): void
    {
        KirimNanti::jalankan(static fn () => Http::post('https://api.fonnte.com/send', ['target' => '0812', 'message' => 'uji tanda tangan']));
        $this->akhiriRequest();
        $berkas = $this->diluncurkan[0];
        $jalur = KirimLatar::jalur($berkas);
        file_put_contents($jalur, 'tanda-palsu'."\n".explode("\n", file_get_contents($jalur), 2)[1]);

        $this->artisan('kirim:latar', ['berkas' => $berkas])->assertExitCode(0);
        $this->assertSame(0, $this->waTerkirim('uji tanda tangan'));
        $this->assertFileDoesNotExist($jalur);

        $this->artisan('kirim:latar', ['berkas' => '../../.env'])->assertExitCode(0);
    }

    public function test_KL04_callback_bernama_sama_dikirim_sekali_dan_tanpa_proses_latar_memakai_defer(): void
    {
        KirimNanti::jalankan(static fn () => Http::post('https://api.fonnte.com/send', ['message' => 'uji nama']), 'sama');
        KirimNanti::jalankan(static fn () => Http::post('https://api.fonnte.com/send', ['message' => 'uji nama']), 'sama');
        $this->akhiriRequest();
        $this->artisan('kirim:latar', ['berkas' => $this->diluncurkan[0]])->assertExitCode(0);
        $this->assertSame(1, $this->waTerkirim('uji nama'));

        // Lingkungan dengan fastcgi_finish_request (atau tes): defer() biasa, tanpa berkas
        KirimLatar::$paksa = null;
        $this->assertFalse(KirimLatar::aktif());
        KirimNanti::jalankan(static fn () => Http::post('https://api.fonnte.com/send', ['message' => 'uji defer']));
        $this->assertSame(0, $this->waTerkirim('uji defer'));
        $this->akhiriRequest();
        $this->assertSame(1, $this->waTerkirim('uji defer'));
        $this->assertCount(1, $this->diluncurkan);
    }

    public function test_KL05_area_denyut_menu_berubah_saat_menu_ditandai_habis(): void
    {
        $menu = Service::create(['code' => 'F-TM', 'name' => 'Teh Manis', 'category' => 'fnb', 'menu_group' => 'Minuman', 'department' => 'fnb',
            'unit' => 'gelas', 'price' => 8000, 'is_active' => true]);
        $awal = Denyut::versi('menu');
        $this->travel(2)->seconds();
        Livewire::actingAs($this->akun('fnb'))->test(KetersediaanMenu::class)->call('tandaiHabis', $menu->id);
        $this->assertNotSame($awal, Denyut::versi('menu'));

        // Ketersediaan Menu ikut render ulang saat area menu berubah dari perangkat lain
        $layar = Livewire::actingAs($this->akun('fnb'))->test(KetersediaanMenu::class)->assertSee('Teh Manis');
        $menu->forceFill(['name' => 'Teh Manis Dingin'])->save();
        $layar->dispatch('data-berubah', area: 'menu', semua: ['menu'])->assertSee('Teh Manis Dingin');
    }
}
