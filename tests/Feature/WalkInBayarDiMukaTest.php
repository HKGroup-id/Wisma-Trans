<?php

namespace Tests\Feature;

use App\Contracts\BayarOnline;
use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Livewire\Staf\Reservasi\ReservasiLangsung;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Services\Keuangan\DetailBayar;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PembayaranService;
use App\Services\Layanan\PesananMakananService;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Support\Pelanggan;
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
 * Walk-in perorangan (Reservasi Langsung FO, tanpa instansi): biaya kamar (nota menginap utama: kamar semua malam, extra
 * bed, sarapan tambahan) wajib lunas sebelum check-in (Reservation::wajibLunasSebelumCheckIn). Layanan selama menginap
 * dan perpanjangan tidak ditahan; instansi langsung mengikuti skema tagihnya. Kamar 104 = Standard Twin Single Rp360.000.
 */
class WalkInBayarDiMukaTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const PESAN = 'Tamu langsung harus melunasi biaya kamar sebelum check-in. Sisa Rp360.000.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-10-06 15:00:00');
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte', 'services.midtrans.server_key' => 'uji', 'services.midtrans.client_key' => 'uji']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        // QRIS meja tanpa memanggil Midtrans sungguhan
        $this->app->instance(PembayaranMidtrans::class, new class extends PembayaranMidtrans
        {
            public function buatTagihan(BayarOnline $x, string $metode): array
            {
                $t = ['metode' => $metode, 'order_id' => $x->awalanMidtrans().'-UJI'.count(Cache::get(self::kunci($x, 'percobaan'), [])),
                    'jumlah' => $x->jumlahBayar(), 'nomor' => null, 'kode_perusahaan' => null, 'qr' => 'https://contoh.test/qr.png'];
                Cache::put(self::kunci($x, 'tagihan'), $t);
                $this->catatPercobaan($x, $t['order_id'], $t['jumlah']);

                return $t;
            }

            public function sinkronkan(BayarOnline $x): void {}

            public function akhiriTagihan(BayarOnline $x): void
            {
                Cache::forget(self::kunci($x, 'tagihan'));
            }
        });
        DB::table('rooms')->where('room_number', '104')->update(['status' => 'available']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function walkIn(array $tambahan = []): Reservation
    {
        $tamu = Pelanggan::dariIsian(['name' => 'Agus Salim', 'phone' => '081277003344'], null, 'hp');
        $id = $this->kamar('104')->id;

        return app(ReservasiService::class)->buatLangsung($tamu, CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-07'), [$id],
            $this->akun('fo'), null, $tambahan ? [$id => $tambahan] : []);
    }

    private function galat(callable $f, string $pesan): void
    {
        try {
            $f();
            $this->fail('Seharusnya ditolak: '.$pesan);
        } catch (ValidationException $e) {
            $this->assertStringContainsString($pesan, collect($e->errors())->flatten()->join(' | '));
        }
    }

    /** Reservasi Langsung FO untuk kamar 104 malam ini dengan "Check-in sekarang". */
    private function formulir()
    {
        return Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)
            ->set('masuk', '2026-10-06')->set('keluar', '2026-10-07')
            ->set('kamar', [(string) $this->kamar('104')->id])->set('langsungCheckIn', true)
            ->set('nama', 'Agus Salim')->set('hp', '081277003344');
    }

    public function test_W01_belum_bayar_check_in_ditolak_lalu_lunas_di_halaman_check_in(): void
    {
        $r = $this->walkIn();
        $this->assertTrue($r->wajibLunasSebelumCheckIn());
        $this->galat(fn () => app(ReservasiService::class)->checkIn($r, [], false, null, $this->akun('fo')), self::PESAN);
        $this->assertSame('confirmed', $r->fresh()->status);

        // Halaman Check-in: "Belum lunas", tombol Check-in nonaktif sampai lunas
        $lw = Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('open', $r->id)
            ->assertSee('Belum lunas:')->assertSeeHtml('data-jumlah-belum-lunas>Rp360.000<')->assertSet('tahanBayar', true)
            ->assertSee('Terima bayar');
        $this->assertMatchesRegularExpression('/<button type="submit" disabled[^>]*data-tombol-simpan/', $lw->html());
        $lw->call('simpan')->assertHasErrors('status');
        $this->assertSame('confirmed', $r->fresh()->status);

        // Terima bayar tunai lalu check-in tanpa muat ulang
        $lw->call('bukaBayar')->set('metode', 'cash')->set('diterima', '400.000')->call('terimaBayar')->assertHasNoErrors()
            ->assertSet('tahanBayar', false)->assertDontSee('Belum lunas:');
        $bayar = Payment::where('invoice_id', $r->stayInvoice->id)->sole();
        $this->assertSame([360000.0, 'cash', 'settlement', 'manual'], [(float) $bayar->amount, $bayar->method, $bayar->payment_purpose, $bayar->channel]);
        $this->assertSame(40000.0, DetailBayar::kembalian($bayar->note));
        $lw->call('simpan')->assertHasNoErrors();
        $this->assertSame('checked_in', $r->fresh()->status);
    }

    public function test_W02_simpan_check_in_sekarang_dengan_tunai(): void
    {
        // Uang diterima kurang: galat di formulir, reservasi belum dibuat
        $this->formulir()->set('metode', 'cash')->set('diterima', '100.000')->call('simpan')->assertHasErrors('diterima');
        $this->assertSame(0, Reservation::count());

        $this->formulir()->assertSee('Total dibayar sekarang')->assertSee('Simpan, bayar, dan check-in')
            ->set('metode', 'cash')->set('diterima', '500.000')->call('simpan')->assertHasNoErrors()->assertRedirect();

        $r = Reservation::sole();
        $bayar = Payment::where('invoice_id', $r->stayInvoice->id)->sole();
        $this->assertSame([360000.0, 'cash'], [(float) $bayar->amount, $bayar->method]);
        $this->assertSame(140000.0, DetailBayar::kembalian($bayar->note));
        $this->assertSame(['checked_in', 'paid'], [$r->status, $r->stayInvoice->fresh()->status]);
    }

    public function test_W03_extra_bed_dan_sarapan_tambahan_ikut_wajib_dibayar(): void
    {
        Service::create(['code' => Service::EXTRA_BED, 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        Service::create(['code' => Service::SARAPAN_TAMBAHAN, 'name' => 'Sarapan Tambahan', 'category' => 'fnb', 'menu_group' => 'Paket', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 80000, 'is_active' => true]);
        $r = $this->walkIn(['extra' => 1, 'sarapan' => 1]);
        // 360.000 + extra bed 100.000 + sarapan tambahan 80.000
        $this->assertSame(540000.0, app(FolioService::class)->belumLunasCheckIn($r));
        $this->galat(fn () => app(ReservasiService::class)->checkIn($r, [], false, null, $this->akun('fo')), 'Sisa Rp540.000.');

        // Lewat formulir: jumlah yang dicatat termasuk tambahan
        app(ReservasiService::class)->batalkan($r->fresh(), null, $this->akun('fo'));
        $id = $this->kamar('104')->id;
        $this->formulir()->call('aturTambahan', $id, 'extra', 1)->call('aturTambahan', $id, 'sarapan', 1)
            ->assertSeeHtml('data-total>Rp540.000<')
            ->set('metode', 'debit_card')->set('mesinEdc', DetailBayar::mesinEdc()[0])->set('digitKartu', '1234')->set('approval', '778899')
            ->call('simpan')->assertHasNoErrors();
        $r = Reservation::where('status', 'checked_in')->sole();
        $this->assertSame([540000.0, 'debit_card', 'checked_in'], [(float) Payment::where('invoice_id', $r->stayInvoice->id)->sole()->amount,
            Payment::where('invoice_id', $r->stayInvoice->id)->sole()->method, $r->status]);
    }

    public function test_W04_qris_meja_lalu_check_in_setelah_settlement(): void
    {
        $this->formulir()->set('metode', 'qris_meja')->assertSee('Simpan dan tampilkan QRIS')->call('simpan')->assertHasNoErrors();
        $r = Reservation::sole();
        $this->assertSame('confirmed', $r->status);

        // Halaman Check-in dengan panel QRIS terbuka (?proses=…&bayar=qris)
        $lw = Livewire::withQueryParams(['proses' => $r->reservation_code, 'bayar' => 'qris'])->actingAs($this->akun('fo'))->test(CheckIn::class)
            ->assertSet('selectedId', $r->id)->assertSet('bayarTerbuka', true)->assertSee('data-qris', false);
        $qris = $lw->get('qris');
        $this->assertSame(360000, (int) $qris['jumlah']);

        (new PembayaranMidtrans)->terapkan(['order_id' => $qris['order_id'], 'transaction_status' => 'settlement', 'gross_amount' => '360000.00', 'payment_type' => 'qris', 'transaction_id' => 'trx-w04']);
        $lw->call('cekQris')->assertSet('qris', null)->assertSet('tahanBayar', false)->call('simpan')->assertHasNoErrors();
        $this->assertSame('checked_in', $r->fresh()->status);
        $this->assertSame('online', Payment::where('midtrans_order_id', $qris['order_id'])->sole()->channel);
    }

    public function test_W05_instansi_langsung_tetap_check_in_tanpa_pelunasan(): void
    {
        Carbon::setTestNow('2026-10-06 15:00:00');
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('bukaLangsung')->set('masukLangsung', '2026-10-06')->set('keluarLangsung', '2026-10-08')
            ->set('jumlahKamarLangsung', '1')->set('kegiatanLangsung', 'Pemeliharaan jaringan')
            ->set('namaPj', 'Bagus Wicaksono')->set('hpPj', '081455500077')->set('emailPj', 'bagus@pln.test')
            ->set('pilihan', 'baru')->set('namaBaru', 'PT PLN UP3 Palopo')->set('alamatBaru', 'Jl. Andi Djemma No. 1, Palopo')
            ->set('suratDilihat', true)->set('verifikasiDiTempat', true)->set('catatanDiTempat', 'Surat tugas dilihat langsung, PIC datang ke wisma')->set('picDiTempat', true)->set('catatanPicDiTempat', 'Surat tugas no. 12/2026 mencantumkan nama PIC')
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('104')->id])
            // Uang muka instansi dibayar sekarang (tunai); sisanya ditagihkan ke instansi, bukan dilunasi sebelum check-in
            ->set('metode', 'cash')->set('diterima', '10000000')->call('simpanLangsung')->assertHasNoErrors();

        $r = Reservation::sole();
        $this->assertSame(['walk_in', true], [$r->booking_channel, $r->institution_id !== null]);
        $this->assertFalse($r->wajibLunasSebelumCheckIn());
        $this->assertSame(0.0, app(FolioService::class)->belumLunasCheckIn($r));
        app(ReservasiService::class)->checkIn($r, [], false, null, $this->akun('fo'));
        $this->assertSame('checked_in', $r->fresh()->status);
    }

    public function test_W06_layanan_ditagih_ke_kamar_dan_perpanjangan_tidak_ditahan(): void
    {
        $r = $this->walkIn();
        $layanan = app(ReservasiService::class);
        $layanan->lunasiBiayaKamar($r, 'cash', $this->akun('fo'));
        $layanan->checkIn($r->fresh(), [], true, 'Agus Salim', $this->akun('fo'));

        // Pesanan makanan ditagihkan ke kamar setelah check-in: boleh, dibayar saat check-out
        $nasi = Service::create(['code' => 'NG01', 'name' => 'Nasi Goreng', 'category' => 'fnb', 'menu_group' => 'Makanan Utama', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 35000, 'is_active' => true]);
        $baris = $r->fresh()->rooms()->where('status', 'checked_in')->first();
        $o = app(PesananMakananService::class)->buatDariKasir([['id' => $nasi->id, 'qty' => 2]], $baris, null, 'room_service', true, null, null, $this->akun('fnb'));
        $this->assertSame('charge_to_room', $o->payment_mode);
        $folio = app(FolioService::class)->rincian($r->fresh());
        $this->assertSame(70000.0, (float) collect($folio['layanan'])->sum('subtotal'));

        // Perpanjang satu malam: tidak ditahan; malam tambahan dibayar saat diperpanjang atau check-out
        $layanan->perpanjang($baris->fresh(), CarbonImmutable::parse('2026-10-08'), $this->akun('fo'));
        $this->assertSame('2026-10-08', $baris->fresh()->check_out_date->toDateString());
        $this->assertSame('checked_in', $r->fresh()->status);
        // Malam tambahan masuk nota menginap dan dibayar saat check-out (atau saat diperpanjang)
        $nota = app(FolioService::class)->notaMenginap($r->fresh());
        $this->assertSame(360000.0, (float) $nota->total_amount - (float) $nota->paid_amount);
        $this->assertSame(0, ServiceOrder::where('id', $o->id)->where('status', 'cancelled')->count());
    }

    public function test_W07_batal_setelah_dibayar_mengikuti_aturan_pembatalan_yang_ada(): void
    {
        $r = $this->walkIn();
        app(ReservasiService::class)->lunasiBiayaKamar($r, 'cash', $this->akun('fo'));
        $nota = $r->fresh()->stayInvoice;
        $this->assertSame('paid', $nota->status);

        // Aturan yang berlaku: yang dikembalikan otomatis hanya uang muka (payment_purpose down_payment). Pelunasan walk-in
        // dicatat sebagai settlement, jadi pengembalian otomatis Rp0 dan tidak masuk antrean PengembalianDana; notanya
        // dibatalkan dan seluruh pembayaran menjadi kelebihan bayar di nota batal (diproses manual di Keuangan).
        $kembali = app(ReservasiService::class)->batalkan($r->fresh(), 'Tamu tidak jadi menginap', $this->akun('fo'));
        $this->assertSame(0.0, $kembali);
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertSame('cancelled', $nota->fresh()->status);
        $this->assertSame(0, Payment::where('invoice_id', $nota->id)->where('transaction_type', 'refund')->count());
        $this->assertSame(360000.0, app(PembayaranService::class)->lebihBayar($nota->fresh()));
    }
}
