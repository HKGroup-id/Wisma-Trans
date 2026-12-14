<?php

namespace Tests\Feature;

use App\Livewire\Tamu\PesanKamar;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Setting;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Pilihan metode bayar berbentuk accordion (x-pilih-metode-bayar): kelompok mengikuti halaman metode Midtrans,
 * metode yang dihapus ditolak, kelompok tanpa metode aktif tidak dirender. Midtrans tidak dipanggil sungguhan.
 */
class PilihMetodeBayarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Http::fake();
        config(['services.midtrans.server_key' => 'uji-server', 'services.midtrans.client_key' => 'uji-client', 'services.fonnte.token' => null]);
        $this->app->instance(PembayaranMidtrans::class, new class extends PembayaranMidtrans
        {
            protected function chargeDiMidtrans(array $parameter): array
            {
                return ['order_id' => $parameter['transaction_details']['order_id'], 'va_numbers' => [['bank' => 'bca', 'va_number' => '8277000011112222']]];
            }

            protected function tokenDiMidtrans(array $parameter): string
            {
                return 'token-snap';
            }

            protected function statusDiMidtrans(string $idMidtrans): array
            {
                return [];
            }

            protected function akhiriDiMidtrans(string $idMidtrans): void {}
        });
    }

    private function reservasi(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022']);

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
    }

    private function bayar(Reservation $r, string $metode)
    {
        $this->pastikanTamuMasuk();

        return $this->postJson(route('reservasi.bayar', ['kode' => $r->reservation_code, 't' => $r->access_token]), ['metode' => $metode]);
    }

    public function test_PM01_metode_yang_dihapus_ditolak_walau_tercatat_aktif_di_pengaturan(): void
    {
        Setting::set(PembayaranMidtrans::KUNCI_AKTIF, 'qris,bca_va,semua,ovo,seabank_va,other_va');
        $this->assertSame(['qris', 'bca_va'], PembayaranMidtrans::aktif());
        $r = $this->reservasi();

        foreach (['semua', 'ovo', 'seabank_va', 'other_va'] as $m) {
            $this->assertArrayNotHasKey($m, PembayaranMidtrans::METODE);
            $this->assertArrayNotHasKey($m, PembayaranMidtrans::SNAP);
            $this->bayar($r, $m)->assertUnprocessable()->assertJsonValidationErrors(['metode' => PembayaranMidtrans::PESAN_NONAKTIF]);
        }
        $this->assertSame(0, Payment::count());
        $this->bayar($r, 'bca_va')->assertOk()->assertJsonPath('tagihan.nomor', '8277000011112222');
    }

    public function test_PM02_urutan_kelompok_dan_bawaan_aktif(): void
    {
        $this->assertSame(['dompet', 'kartu', 'va', 'gerai'], array_column(PembayaranMidtrans::kelompokTampil(), 'kunci'));
        $this->assertSame(['dompet', 'kartu', 'va', 'gerai', 'debit', 'cicilan'], array_column(PembayaranMidtrans::kelompokTampil(semuaMetode: true), 'kunci'));
        $this->assertSame(['qris', 'gopay', 'shopeepay', 'credit_card', 'debit_card', 'bca_va', 'bni_va', 'bri_va', 'echannel', 'permata_va', 'indomaret', 'alfamart'],
            PembayaranMidtrans::aktif());

        $dompet = PembayaranMidtrans::kelompokTampil(semuaMetode: true)[0];
        $this->assertSame(['E-wallet & QRIS', 'QRIS, GoPay, ShopeePay, DANA, Google Pay'], [$dompet['judul'], $dompet['ket']]);
        $this->assertSame(['QRIS, GoPay, ShopeePay', 'Visa, Mastercard, JCB, Amex', 'Transfer dari BCA, BNI, BRI, Mandiri, dan bank lain', 'Tunai di Indomaret atau Alfamart'],
            array_column(PembayaranMidtrans::kelompokTampil(), 'ket'));
        $this->assertSame(['E-wallet & QRIS', 'Kartu kredit / debit', 'Virtual account', 'Bayar di gerai'], array_column(PembayaranMidtrans::kelompokTampil(), 'judul'));
        $this->assertSame(['qris', 'gopay', 'shopeepay', 'dana', 'google_pay'], array_column($dompet['metode'], 'kunci'));
        $this->assertSame('Paling cepat', $dompet['metode'][0]['lencana']);
        // Logo lokal tersedia untuk semua metode, jaringan kartu, dan logo kecil gerai
        foreach (PembayaranMidtrans::kelompokTampil(semuaMetode: true) as $g) {
            foreach ([...$g['logo'], ...collect($g['metode'])->flatMap(fn ($m) => [...$m['logo'], ...$m['logoKecil']])] as $url) {
                $this->assertFileExists(public_path(parse_url($url, PHP_URL_PATH)), $url);
            }
        }
    }

    public function test_PM03_kelompok_tanpa_metode_aktif_tidak_dirender(): void
    {
        Setting::set(PembayaranMidtrans::KUNCI_AKTIF, 'gopay,bca_va,kredivo');
        $r = $this->reservasi();

        $html = $this->get($r->urlStatus())->assertOk()
            ->assertSee('data-kelompok-metode="dompet"', false)->assertSee('data-kelompok-metode="va"', false)->assertSee('data-kelompok-metode="cicilan"', false)
            ->assertDontSee('data-kelompok-metode="kartu"', false)->assertDontSee('data-kelompok-metode="gerai"', false)->assertDontSee('data-kelompok-metode="debit"', false)
            ->assertDontSee('data-metode="qris"', false)->assertDontSee('Semua metode Midtrans')
            ->assertSee('Pembayaran diproses aman oleh Midtrans.')
            ->getContent();
        // Kepala kelompok: tombol dengan aria-expanded dan aria-controls; ubin role radio
        $this->assertMatchesRegularExpression('/<button type="button" id="metode-bayar-online-kepala-va" aria-controls="metode-bayar-online-isi-va" aria-expanded="false"/', $html);
        $this->assertStringContainsString('role="radio" data-metode="bca_va"', $html);
        // Konfigurasi Alpine hanya memuat metode aktif, jadi pilihan tersimpan yang dinonaktifkan tidak bisa dipilih otomatis
        // (@js menulis JSON.parse('...') dengan tanda kutip ")
        preg_match("/x-data=\"pilihMetodeBayar\\(JSON\\.parse\\('(.*?)'\\)\\)\" data-pilih-metode/s", $html, $m);
        $cfg = json_decode(json_decode('"'.html_entity_decode($m[1]).'"'), true);
        $this->assertSame(['gopay', 'bca_va', 'kredivo'], $cfg['aktif']);
        $this->assertSame('dompet', $cfg['kelompokAwal']);
        // QRIS bawaan, tetapi tidak aktif di sini: JavaScript tidak memilihnya (tests/js/pilih-metode-bayar.test.mjs)
        $this->assertSame('qris', $cfg['bawaan']);
    }

    public function test_PM04_halaman_pesan_kamar_memakai_accordion_dan_tombol_bayar(): void
    {
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'std'])
            ->assertSee('Metode pembayaran uang muka')->assertSee('data-pilih-metode', false)
            ->assertSee('E-wallet & QRIS')->assertSee('Kartu kredit / debit')->assertSee('Virtual account')->assertSee('Bayar di gerai')
            ->assertSee('Visa, Mastercard, JCB, Amex')->assertSee('Transfer dari BCA, BNI, BRI, Mandiri, dan bank lain')
            ->assertDontSee('Direct debit')->assertDontSee('Cicilan tanpa kartu')
            ->assertSee('Bayar paling lambat Rabu, 7 Okt 2026 pukul 10.00 WITA', false)
            ->assertSee('Belum memilih metode pembayaran')
            // Metode terpilih lewat $wire.metode (accordion) lalu dipesan seperti biasa
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'gopay')->call('pesan')->assertHasNoErrors();
        $this->assertSame('pending', Payment::where('midtrans_order_id', 'like', 'WT-RSV0001-DP-%')->value('status'));
    }

    public function test_PM05_logika_pilihan_awal_di_javascript(): void
    {
        $node = Process::run(['node', '--version']);
        if (! $node->successful()) {
            $this->markTestSkipped('Node.js tidak tersedia.');
        }
        // Semua tes JavaScript murni: accordion metode bayar dan pilihan bank
        $berkas = array_map(fn ($f) => 'tests/js/'.basename($f), glob(base_path('tests/js/*.test.mjs')));
        $this->assertContains('tests/js/pilih-bank.test.mjs', $berkas);
        $hasil = Process::path(base_path())->run(['node', '--test', ...$berkas]);

        $this->assertTrue($hasil->successful(), $hasil->output().$hasil->errorOutput());
        $this->assertStringContainsString('fail 0', $hasil->output());
    }
}
