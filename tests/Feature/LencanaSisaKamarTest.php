<?php

namespace Tests\Feature;

use App\Livewire\Tamu\DaftarKamar;
use App\Livewire\Tamu\DetailKamar;
use App\Services\Reservasi\ReservasiService;
use App\Support\Pelanggan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Penanda kamar hampir habis di halaman tamu ("Tinggal 1 kamar!" / "Tinggal 2 kamar!", "Penuh"), dari sisa nyata
 * KetersediaanKamar untuk tanggal yang dipilih. Standard: Twin Single 101/104/107/110, Double Bed 102/105/108,
 * Queen Bed 106/109 (103 perbaikan).
 */
class LencanaSisaKamarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const CARI = ['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    /** Kamar fisik dipakai tamu langsung (walk-in) pada rentang pencarian. */
    private function pakai(array $nomor): void
    {
        $tamu = Pelanggan::dariIsian(['name' => 'Tamu Lain', 'phone' => '0812'.random_int(10000000, 99999999)], null, 'hp');
        app(ReservasiService::class)->buatLangsung($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'),
            array_map(fn ($n) => $this->kamar($n)->id, $nomor), $this->akun('fo'));
    }

    private function detail(array $cari = self::CARI)
    {
        return Livewire::test(DetailKamar::class, ['kode' => 'std'] + $cari);
    }

    /** Lencana di kartu jenis kasur: kode kasur => teks lencana (null bila tidak ada). */
    private function lencanaKasur($detail): array
    {
        $html = $detail->html();
        $hasil = [];
        foreach ($detail->viewData('kartuKasur') as $k) {
            $awal = strpos($html, 'data-kartu-kasur="'.$k['kode'].'"');
            $akhir = strpos($html, '</article>', $awal);
            $kartu = substr($html, $awal, $akhir - $awal);
            $hasil[$k['kode']] = preg_match('/data-lencana-sisa="\d+">([^<]+)</', $kartu, $m) ? $m[1] : null;
        }

        return $hasil;
    }

    public function test_LS01_detail_kamar_lencana_per_jenis_kasur(): void
    {
        $detail = $this->detail();
        $sisa = collect($detail->viewData('kartuKasur'))->mapWithKeys(fn ($k) => [$k['kode'] => $k['sisa']])->all();
        $lencana = $this->lencanaKasur($detail);
        // Sisa nyata: Twin Single 4 dan Double 3 (tanpa lencana), Queen 2
        foreach ($sisa as $kode => $n) {
            $this->assertSame($n <= 2 ? "Tinggal {$n} kamar!" : null, $lencana[$kode], $kode);
        }
        $this->assertContains(2, $sisa);
        $this->assertContains(3, $sisa);

        // Satu Queen terpakai: tinggal 1; Double tinggal 2 setelah satu terpakai
        $this->pakai(['106', '102']);
        $lencana = $this->lencanaKasur($detail = $this->detail());
        $sisa = collect($detail->viewData('kartuKasur'))->mapWithKeys(fn ($k) => [$k['kode'] => $k['sisa']])->all();
        $queen = array_search(1, $sisa, true);
        $double = array_search(2, $sisa, true);
        $this->assertSame('Tinggal 1 kamar!', $lencana[$queen]);
        $this->assertSame('Tinggal 2 kamar!', $lencana[$double]);

        // Queen habis: lencana abu-abu Penuh, tombol nonaktif
        $this->pakai(['109']);
        $detail = $this->detail();
        $this->assertSame('Penuh', $this->lencanaKasur($detail)[$queen]);
        $detail->assertSeeHtml('disabled class="wt-btn-outline h-10 cursor-not-allowed px-4 text-xs tracking-[.06em] opacity-60 max-md:hidden" data-sisa-kasur>Penuh</button>');
    }

    public function test_LS02_stepper_mencapai_sisa_menampilkan_maksimal(): void
    {
        $detail = $this->detail();
        $queen = collect($detail->viewData('kartuKasur'))->firstWhere('sisa', 2)['kode'];
        $detail->call('pilihKasur', 'std', $queen)->assertDontSee('data-maks-kamar', false)
            ->call('pilihKasur', 'std', $queen)->assertSee('Maksimal 2 kamar')->assertSeeHtml('data-maks-kamar');
    }

    public function test_LS03_daftar_kamar_lencana_sisa_tipe(): void
    {
        $daftar = fn () => Livewire::withQueryParams(self::CARI)->test(DaftarKamar::class);
        $kartuStd = function ($c) {
            $html = $c->html();
            $t = $c->viewData('tipe')->firstWhere('code', 'STD') ?? $c->viewData('tipe')->first(fn ($t) => strtolower($t->code) === 'std');

            // Hanya kartu tipe Standard (tipe lain bisa sah menampilkan lencananya sendiri)
            $awal = strpos($html, 'data-tipe-kamar="'.$t->code.'"');
            $kartu = substr($html, $awal, strpos($html, '</article>', $awal) - $awal);

            return [$t->sisaTipe, $kartu];
        };

        // Sisa tipe Standard 9: tidak ada lencana tipe di dekat harga
        [$n, $html] = $kartuStd($daftar());
        $this->assertSame(9, $n);
        $this->assertStringNotContainsString('data-lencana-sisa', $html);

        // Tinggal 2 dan 1 kamar Standard: peringatan hanya di baris jenis kasur, tanpa lencana tipe merah di bawah harga
        $this->pakai(['101', '104', '107', '110', '102', '105', '108']);
        [$n, $html] = $kartuStd($daftar());
        $this->assertSame(2, $n);
        $this->assertStringNotContainsString('data-lencana-sisa', $html);
        $this->assertMatchesRegularExpression('/data-sisa-kasur="[12]">Tinggal [12] kamar!/', $html);
        $this->pakai(['106']);
        [$n, $html] = $kartuStd($daftar());
        $this->assertSame(1, $n);
        $this->assertStringNotContainsString('data-lencana-sisa', $html);
        $this->assertStringContainsString('data-sisa-kasur="1">Tinggal 1 kamar!', $html);
        // Habis: tampilan Penuh yang sudah ada, tanpa lencana tipe
        $this->pakai(['109']);
        [$n, $html] = $kartuStd($daftar());
        $this->assertSame(0, $n);
        $this->assertStringContainsString('data-tipe-penuh', $html);
        $this->assertStringNotContainsString('data-lencana-sisa="0"', $html);
    }

    public function test_LS04_tanpa_tanggal_lencana_tidak_tampil(): void
    {
        $this->pakai(['106']);
        $this->assertStringNotContainsString('data-lencana-sisa', $this->detail(['tamu' => '2-0'])->html());
        $this->assertStringNotContainsString('data-lencana-sisa', Livewire::test(DaftarKamar::class)->html());
    }
}
