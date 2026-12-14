<?php

namespace Tests\Feature;

use App\Livewire\Staf\Keuangan\Nota;
use App\Livewire\Staf\Keuangan\PiutangInstansi;
use App\Livewire\Staf\Keuangan\TagihanBulanan;
use App\Models\BillingStatement;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\PembayaranService;
use App\Support\Nomor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Tampilan halaman Nota: kartu ringkasan, tab status, filter periode, kolom tabel, dan daftar kartu di layar sempit. */
class NotaTampilanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $hp = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-10-06 15:00:00');
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function nota(float $total, array $isi = []): Invoice
    {
        $c = Customer::create(['full_name' => 'Pelanggan '.(++$this->hp), 'phone' => '0852110077'.str_pad((string) $this->hp, 2, '0', STR_PAD_LEFT)]);
        $n = Invoice::create($isi + ['invoice_number' => Nomor::nota(), 'invoice_type' => 'service', 'customer_id' => $c->id,
            'payment_term' => 'immediate', 'issue_date' => today()->toDateString(), 'status' => 'issued']);
        $n->items()->create(['item_type' => 'fnb', 'description' => 'Nasi Goreng', 'service_date' => today()->toDateString(), 'quantity' => 1, 'unit_price' => $total, 'subtotal' => $total]);

        return app(NotaService::class)->hitungUlang($n);
    }

    private function layar(string $akun = 'fo')
    {
        return Livewire::actingAs($this->akun($akun))->test(Nota::class);
    }

    public function test_NT01_kepala_kartu_dan_tab_bawaan_belum_lunas(): void
    {
        $belum = $this->nota(100000);
        $sebagian = $this->nota(300000);
        app(PembayaranService::class)->catatManual($sebagian, 100000, 'cash', 'service', $this->akun('fo'));
        $lunas = $this->nota(50000);
        app(PembayaranService::class)->catatManual($lunas, 50000, 'cash', 'service', $this->akun('fo'));
        $batal = $this->nota(70000);
        $batal->update(['status' => 'cancelled']);
        $instansi = Institution::create(['name' => 'PT Vale Indonesia', 'default_billing_scheme' => 'monthly_fixed_date']);
        $lewat = $this->nota(400000, ['institution_id' => $instansi->id, 'payment_term' => 'credit', 'due_date' => '2026-10-01']);

        $layar = $this->layar()
            ->assertSee('Tagihan menginap, layanan, dan instansi')->assertDontSee('Semua status')
            // Kartu: belum lunas dengan sisa, lewat jatuh tempo dengan total sisanya, lunas hari ini dengan total diterima
            ->assertViewHas('kartu', fn ($k) => $k['belum'][1] === 3 && $k['belum'][2] === 'sisa Rp700.000' && $k['lewat'][1] === 1
                && $k['lewat'][2] === 'Rp400.000' && $k['lunas'][1] === 1 && $k['lunas'][2] === 'Rp50.000')
            // Kartu antrean pengembalian dana hanya untuk Manager (yang memprosesnya)
            ->assertSeeHtml('aria-pressed="true" data-kartu="belum"')->assertDontSee('buka antrean')->assertDontSeeHtml('data-kartu="refund"')
            // Tab bawaan Belum lunas: belum dibayar dan dibayar sebagian, tanpa lunas dan dibatalkan
            ->assertViewHas('tab', 'belum')
            ->assertViewHas('jumlahTab', fn ($j) => $j->all() === ['belum' => 3, 'lewat' => 1, 'lunas' => 1, 'batal' => 1, 'semua' => 5])
            ->assertSee($belum->invoice_number)->assertSee($sebagian->invoice_number)->assertSee($lewat->invoice_number)
            ->assertDontSee($lunas->invoice_number)->assertDontSee($batal->invoice_number)
            ->assertSeeInOrder(['Dibayar sebagian', 'Belum dibayar'])
            // Instansi: segmen bulanan, jatuh tempo lewat 5 hari, lencana merah
            ->assertSee('Instansi · bulanan')->assertSeeInOrder(['data-jatuh-tempo', '1 Okt', 'lewat 5 hari'], false)->assertSee('Lewat jatuh tempo');

        // Kartu Lewat jatuh tempo memilih tabnya (disimpan di query string) dan diberi garis tepi gelap
        $layar->call('pilihTab', 'lewat')->assertSet('status', 'lewat')
            ->assertSee($lewat->invoice_number)->assertDontSee($belum->invoice_number)
            ->assertSeeHtml('aria-pressed="true" data-kartu="lewat"');
        $this->actingAs($this->akun('fo'))->get(route('staf.keuangan.nota', ['status' => 'batal']))->assertOk()
            ->assertSee($batal->invoice_number)->assertDontSee($belum->invoice_number);
        $this->layar('manager')->assertSeeHtml('data-kartu="refund"')->assertSee('buka antrean');
    }

    public function test_NT02_periode_cepat_reset_filter_dan_terima_bayar(): void
    {
        $hariIni = $this->nota(100000);
        $lama = $this->nota(200000, ['issue_date' => '2026-09-10']);

        $layar = $this->layar()->assertDontSee('data-reset-filter', false)->assertSee('Semua tanggal')
            ->call('pilihPeriode', 'hari-ini')->assertSet('dari', '2026-10-06')->assertSet('sampai', '2026-10-06')
            ->assertSee($hariIni->invoice_number)->assertDontSee($lama->invoice_number)
            ->assertViewHas('labelPeriode', 'Hari ini')->assertSee('data-reset-filter', false);
        $layar->call('pilihPeriode', 'bulan-lalu')->assertSet('dari', '2026-09-01')->assertSet('sampai', '2026-09-30')
            ->assertSee($lama->invoice_number)->assertDontSee($hariIni->invoice_number);
        // Rentang sendiri: label dd/mm/yyyy
        $layar->set('dari', '2026-09-05')->set('sampai', '2026-10-06')->assertViewHas('labelPeriode', '05/09/2026 – 06/10/2026');
        // Reset filter: tab tetap
        $layar->call('pilihTab', 'semua')->call('resetSaringan')->assertSet('dari', '')->assertSet('status', 'semua')->assertDontSee('data-reset-filter', false);

        // Terima bayar dari baris: detail terbuka dengan isian pembayaran
        $layar->call('pilihTab', 'belum')->assertSee('data-terima-bayar', false)
            ->call('terimaBayar', $hariIni->id)->assertSet('selectedId', $hariIni->id)->assertSet('aksi', 'bayar')->assertSee('Kosongkan untuk melunasi');
        // Manager tidak mencatat pembayaran (record-payment): hanya tombol Lihat
        $this->layar('manager')->assertDontSee('data-terima-bayar', false)->assertSee('Lihat');
    }

    public function test_NT03_nota_batal_yang_pernah_dibayar_dan_daftar_kartu(): void
    {
        $n = $this->nota(270000);
        app(PembayaranService::class)->catatManual($n, 270000, 'cash', 'service', $this->akun('fo'));
        $n->fresh()->update(['status' => 'cancelled']);
        app(PembayaranService::class)->ajukanKelebihan($n->fresh(), 'Nota dibatalkan');

        $this->layar()->call('pilihTab', 'batal')
            ->assertSee('Dana Rp270.000 · menunggu pengembalian')
            // Tabel (layar lebar) dan daftar kartu (di bawah 1024px) sama-sama dirender
            ->assertSee('data-tabel-nota', false)->assertSee('data-kartu-nota', false)
            ->assertSeeHtml('opacity-55');

        $refund = Payment::where('transaction_type', 'refund')->sole();
        app(PembayaranService::class)->selesaikanRefund($refund, 'cash', $this->akun('fo'));
        $this->layar()->call('pilihTab', 'batal')->assertSee('Dana Rp270.000 · dikembalikan');
    }

    public function test_NT04_paginasi_menyebut_jumlah_nota(): void
    {
        foreach (range(1, 21) as $i) {
            $this->nota(10000);
        }
        $this->layar()->assertSee('Menampilkan 1–20 dari 21 nota belum lunas');
        // Jumlah per halaman 20/50
        $this->layar()->set('perHalaman', 50)->assertSee('Menampilkan 1–21 dari 21 nota belum lunas')->assertViewHas('perHalamanAktif', 50);
        $this->layar()->set('perHalaman', 37)->assertViewHas('perHalamanAktif', 20);
    }

    public function test_NT05_urutan_bawaan_belum_lunas_dan_urut_dari_kepala_kolom(): void
    {
        $vale = Institution::create(['name' => 'PT Vale Indonesia', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $kredit = fn (string $tempo, float $total) => $this->nota($total, ['institution_id' => $vale->id, 'payment_term' => 'credit', 'due_date' => $tempo]);
        $dekat = $kredit('2026-10-16', 300000);
        $lewat2 = $kredit('2026-10-04', 100000);
        $lewat8 = $kredit('2026-09-28', 500000);
        $baru = $this->nota(50000);
        $kemarin = $this->nota(80000, ['issue_date' => '2026-10-05']);

        // Lewat jatuh tempo terlama dulu, lalu jatuh tempo terdekat, lalu sisanya terbit terbaru
        $urutan = fn ($l) => $l->viewData('daftar')->pluck('id')->all();
        $layar = $this->layar();
        $this->assertSame([$lewat8->id, $lewat2->id, $dekat->id, $baru->id, $kemarin->id], $urutan($layar));
        $layar->assertSee('lewat 8 hari')->assertSeeInOrder(['16 Okt', '10 hari lagi'])->assertSee('aria-sort="none"', false);

        // Kepala kolom: Total (terbesar dulu, klik lagi terkecil dulu), Jatuh tempo (terdekat dulu, tanpa tanggal di bawah)
        $layar->call('urutkan', 'total')->assertSet('urut', 'total')->assertSet('arah', 'desc')->assertSee('aria-sort="descending"', false);
        $this->assertSame([$lewat8->id, $dekat->id, $lewat2->id, $kemarin->id, $baru->id], $urutan($layar));
        $layar->call('urutkan', 'total')->assertSet('arah', 'asc');
        $this->assertSame([$baru->id, $kemarin->id, $lewat2->id, $dekat->id, $lewat8->id], $urutan($layar));
        $layar->call('urutkan', 'tempo')->assertSet('arah', 'asc');
        $this->assertSame([$lewat8->id, $lewat2->id, $dekat->id], array_slice($urutan($layar), 0, 3));
        $layar->call('urutkan', 'sisa');
        $this->assertSame($lewat8->id, $urutan($layar)[0]);
        $layar->call('urutkan', 'terbit')->assertSet('arah', 'desc');
        $this->assertSame($kemarin->id, $urutan($layar)[4]);

        // Tab lain: terbit terbaru
        $layar->set('urut', '')->call('pilihTab', 'semua');
        $this->assertSame($kemarin->id, last($urutan($layar)));
    }

    public function test_NT06_jatuh_tempo_tagihan_bulanan_perkiraan_dan_tanpa_jatuh_tempo(): void
    {
        $vale = Institution::create(['name' => 'PT Vale Indonesia', 'default_billing_scheme' => 'monthly_fixed_date', 'billing_day' => 25, 'due_days' => 14]);
        $tagihan = BillingStatement::create(['statement_number' => 'TB/2026/09/0001', 'institution_id' => $vale->id, 'period_start' => '2026-08-26',
            'period_end' => '2026-09-25', 'issue_date' => '2026-09-25', 'due_date' => '2026-10-02', 'total_amount' => 400000, 'status' => 'issued']);
        $gabung = $this->nota(400000, ['institution_id' => $vale->id, 'payment_term' => 'credit', 'billing_statement_id' => $tagihan->id]);
        $belumGabung = $this->nota(250000, ['institution_id' => $vale->id, 'payment_term' => 'credit']);
        $luar = $this->nota(30000);

        $baris = fn ($l, $n) => str($l->html())->after('data-baris-nota="'.$n->id.'"')->before('</tr>')->toString();
        $layar = $this->layar('manager');
        // Nota di tagihan bulanan: jatuh tempo tagihan bulanannya, merah bila lewat, ikut tab dan kartu Lewat jatuh tempo
        $this->assertMatchesRegularExpression('#2 Okt</div>\s*(<!--.*?-->)?<div class="text-xs font-semibold text-status-dirty">lewat 4 hari#', $baris($layar, $gabung));
        $this->assertStringContainsString('title="Jatuh tempo tagihan bulanan TB/2026/09/0001"', $baris($layar, $gabung));
        $this->assertStringContainsString('Tagihan bulanan', $baris($layar, $gabung));
        $layar->assertViewHas('jumlahTab', fn ($j) => $j['lewat'] === 1)->assertViewHas('kartu', fn ($k) => $k['lewat'][1] === 1);
        // Belum masuk tagihan bulanan: perkiraan dari tanggal tagih 25 Okt + 14 hari
        $this->assertMatchesRegularExpression('#≈ 8 Nov</div>\s*(<!--.*?-->)?<div class="text-xs text-ink-500">33 hari lagi#u', $baris($layar, $belumGabung));
        $this->assertStringContainsString('Perkiraan: masuk tagihan bulanan 25 Okt 2026, jatuh tempo 14 hari setelahnya', $baris($layar, $belumGabung));
        // Layanan tamu luar tanpa jatuh tempo
        $this->assertStringContainsString('>—<', str_replace(["\n", ' '], '', $baris($layar, $luar)));
    }

    public function test_NT07_terima_bayar_seragam_dan_kirim_pengingat(): void
    {
        $vale = Institution::create(['name' => 'PT Vale Indonesia', 'default_billing_scheme' => 'monthly_fixed_date', 'billing_day' => 25, 'due_days' => 14]);
        $tagihan = BillingStatement::create(['statement_number' => 'TB/2026/09/0001', 'institution_id' => $vale->id, 'period_start' => '2026-08-26',
            'period_end' => '2026-09-25', 'issue_date' => '2026-09-25', 'due_date' => '2026-10-20', 'total_amount' => 400000, 'status' => 'issued']);
        $gabung = $this->nota(400000, ['institution_id' => $vale->id, 'payment_term' => 'credit', 'billing_statement_id' => $tagihan->id]);
        $kredit = $this->nota(250000, ['institution_id' => $vale->id, 'payment_term' => 'credit', 'due_date' => '2026-10-01']);
        $biasa = $this->nota(30000);
        $baris = fn ($l, $n) => str($l->html())->after('data-baris-nota="'.$n->id.'"')->before('</tr>')->toString();

        // Manager (piutang): tagihan bulanan dan nota instansi membuka pencatatan pembayaran yang sudah ada; lewat jatuh tempo + Kirim pengingat
        $m = $this->layar('manager');
        $this->assertStringContainsString(e(route('staf.keuangan.tagihan-bulanan', ['lihat' => $tagihan->id, 'bayar' => 1])), $baris($m, $gabung));
        $this->assertStringContainsString(e(route('staf.keuangan.piutang', ['lihat' => $vale->id, 'bayar' => 'nota-'.$kredit->id])), $baris($m, $kredit));
        $this->assertStringContainsString('data-kirim-pengingat', $baris($m, $kredit));
        $this->assertStringNotContainsString('data-kirim-pengingat', $baris($m, $gabung));
        $this->assertStringNotContainsString('data-terima-bayar', $baris($m, $biasa));
        // Tombol bergaris tipis; latar gelap hanya saat diarahkan kursor
        $this->assertStringContainsString('group-hover:bg-brown-800', $baris($m, $kredit));
        $this->assertStringContainsString('onclick="event.stopPropagation()"', $baris($m, $kredit));

        // Halaman tujuan langsung membuka isian pembayaran
        Livewire::actingAs($this->akun('manager'))->withQueryParams(['lihat' => $vale->id, 'bayar' => 'nota-'.$kredit->id])
            ->test(PiutangInstansi::class)->assertSet('bayarJenis', 'nota')->assertSet('bayarId', $kredit->id)->assertSet('jumlah', '250.000');
        Livewire::actingAs($this->akun('manager'))->withQueryParams(['lihat' => $tagihan->id, 'bayar' => '1'])
            ->test(TagihanBulanan::class)->assertSet('selectedId', $tagihan->id)->assertSet('formBayar', true);

        // FO (catat pembayaran, tanpa piutang): nota instansi dan biasa lewat isian Nota; tagihan bulanan tidak
        $f = Livewire::withQueryParams([])->actingAs($this->akun('fo'))->test(Nota::class);
        $this->assertStringContainsString('wire:click.stop="terimaBayar('.$kredit->id.')"', $baris($f, $kredit));
        $this->assertStringContainsString('wire:click.stop="terimaBayar('.$biasa->id.')"', $baris($f, $biasa));
        $this->assertStringNotContainsString('data-terima-bayar', $baris($f, $gabung));
        $this->assertStringNotContainsString('data-kirim-pengingat', $baris($f, $kredit));
    }

    public function test_NT08_filter_aktif_bertanda_dan_bisa_dihapus_satu_per_satu_serta_kartu_nol_abu(): void
    {
        $this->nota(100000);
        $layar = $this->layar()->assertSee('placeholder="Cari nota, kode, nama, atau HP"', false)->assertDontSee('data-hapus-filter', false)
            // Lunas hari ini 0: abu-abu, tidak tebal
            ->assertSeeHtml('<span class="text-2xl leading-none tabular-nums font-medium text-ink-500" data-angka-kartu>0</span>');
        $layar->set('jenis', 'stay')->set('cari', 'INV')->call('pilihPeriode', 'bulan-ini')
            ->assertSee('data-hapus-filter="jenis"', false)->assertSee('data-hapus-filter="cari"', false)->assertSee('data-hapus-filter="periode"', false)
            ->assertSee('data-reset-filter', false)->assertSeeHtml('!border-brown-800');
        $layar->call('hapusSaringan', 'jenis')->assertSet('jenis', '')->assertSet('cari', 'INV')->assertDontSee('data-hapus-filter="jenis"', false);
        $layar->call('hapusSaringan', 'periode')->assertSet('dari', '')->assertSet('sampai', '');
        $layar->call('hapusSaringan', 'cari')->assertSet('cari', '')->assertDontSee('data-reset-filter', false);
    }
}
