<?php

namespace Tests\Feature;

use App\Livewire\Staf\Dashboard\KartuRingkas;
use App\Livewire\Staf\Dashboard\Operasional;
use App\Livewire\Staf\Reservasi\CheckIn;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Role;
use App\Services\Dashboard\DaftarKerja;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\RekapKas;
use App\Services\Laporan\Format;
use App\Services\Laporan\LaporanHunian;
use App\Services\Laporan\LaporanPendapatan;
use App\Services\Laporan\Periode;
use App\Services\Reservasi\CheckOutService;
use App\Services\Reservasi\ReservasiService;
use App\Support\Nomor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Dashboard Manager (Hari ini, Bulan ini) dan butir Front Office di daftar kerja: angka sama dengan Laporan dan halaman Check-in/Check-out. */
class DashboardTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-10-12 10:00:00');
        $this->withoutVite();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ---------------- Bantuan ---------------- */

    private function pelanggan(string $nama = 'Lukas Wibowo'): Customer
    {
        return Customer::create(['full_name' => $nama, 'phone' => '081377'.str_pad((string) ++$this->n, 2, '0', STR_PAD_LEFT).'2468']);
    }

    /** @param  list<array{0: ?string, 1: string, 2: string, 3: string}>  $baris  kamar, masuk, keluar, status baris */
    private function reservasi(string $status, array $baris, array $tambahan = []): int
    {
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-D'.(++$this->n), 'customer_id' => $this->pelanggan()->id,
            'booking_channel' => 'walk_in', 'status' => $status, ...$tambahan]);
        foreach ($baris as [$kamar, $masuk, $keluar, $st]) {
            $room = $kamar ? $this->kamar($kamar) : null;
            DB::table('reservation_rooms')->insert(['reservation_id' => $rsv, 'room_type_id' => $room?->room_type_id ?? $this->tipe('STD')->id,
                'room_id' => $room?->id, 'check_in_date' => $masuk, 'check_out_date' => $keluar, 'price_per_night' => 400000, 'status' => $st,
                'actual_check_in_at' => $st === 'booked' ? null : $masuk.' 14:30:00']);
        }

        return $rsv;
    }

    private function nota(string $jenis, string $tanggal, float $jumlah, float $harga): Invoice
    {
        $n = Invoice::create(['invoice_number' => Nomor::nota(), 'invoice_type' => $jenis === 'room' ? 'stay' : 'service', 'customer_id' => $this->pelanggan()->id,
            'payment_term' => 'immediate', 'issue_date' => $tanggal, 'status' => 'issued']);
        $n->items()->create(['item_type' => $jenis, 'description' => $jenis, 'service_date' => $tanggal, 'quantity' => $jumlah, 'unit_price' => $harga, 'subtotal' => $jumlah * $harga]);

        return app(NotaService::class)->hitungUlang($n);
    }

    private function kartu($t, string $bagian): Collection
    {
        return collect($t->viewData('manager')[$bagian])->keyBy(fn ($k) => $k['kunci'] ?? $k['label']);
    }

    /** Butir daftar kerja Dashboard satu akun uji, menurut kunci. */
    private function butir(string $akun): Collection
    {
        return collect(app(DaftarKerja::class)->kelompok($this->akun($akun)))->flatMap(fn ($k) => $k['butir'])->keyBy('kunci');
    }

    /* ---------------- 1. Manager sama dengan Laporan ---------------- */

    public function test_D01_manager_okupansi_dan_pendapatan_bulan_ini_sama_dengan_laporan(): void
    {
        $this->reservasi('checked_out', [['101', '2026-10-02', '2026-10-05', 'checked_out']]);
        $this->reservasi('checked_in', [['102', '2026-10-10', '2026-10-14', 'checked_in']]);
        $this->reservasi('checked_out', [['104', '2026-09-03', '2026-09-06', 'checked_out']]);
        $this->nota('room', '2026-10-02', 3, 400000);
        $this->nota('fnb', '2026-10-05', 4, 35000);
        $this->nota('laundry', '2026-10-08', 3, 15000);
        $this->nota('room', '2026-09-03', 3, 380000);
        $this->nota('fnb', '2026-09-20', 2, 35000);

        $t = Livewire::actingAs($this->akun('manager'))->test(Operasional::class);
        $bulan = $this->kartu($t, 'bulanIni');
        $p = Periode::buat('bulan-ini');
        $uang = app(LaporanPendapatan::class)->diakui($p)['kategori'];
        $uangLalu = app(LaporanPendapatan::class)->diakui($p->sebelumnya())['kategori'];
        $h = app(LaporanHunian::class)->ringkas($p);

        $this->assertSame([$uang['kamar'], $uang['fnb'], $uang['laundry']],
            [$bulan['Pendapatan kamar']['nilai'], $bulan['Pendapatan F&B']['nilai'], $bulan['Pendapatan laundry']['nilai']]);
        $this->assertSame([1200000.0, 140000.0, 45000.0], [$uang['kamar'], $uang['fnb'], $uang['laundry']]);
        $this->assertSame([$uangLalu['kamar'], $uangLalu['fnb']], [$bulan['Pendapatan kamar']['sebelum'], $bulan['Pendapatan F&B']['sebelum']]);
        $this->assertSame([$h['okupansi'], $h['adr']], [$bulan['Okupansi rata-rata']['nilai'], $bulan['ADR']['nilai']]);

        // Teks yang tampil sama dengan halaman Laporan untuk preset "bulan ini"
        $t->assertSee(Format::tampil($uang['kamar'], 'rp'))->assertSee(Format::tampil($h['okupansi'], 'persen'))->assertSee(Format::tampil($h['adr'], 'rp'))
            ->assertSee(route('staf.laporan.pendapatan', ['periode' => 'bulan-ini']), false);
        // Ubin Tamu menginap di kartu Kamar hari ini (KartuRingkas) menaut ke Laporan Hunian hari ini
        Livewire::actingAs($this->akun('manager'))->test(KartuRingkas::class)->assertSee(route('staf.laporan.hunian', ['periode' => 'hari-ini']), false);
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.hunian', ['periode' => 'bulan-ini']))->assertSee(Format::tampil($h['okupansi'], 'persen'));
        $this->actingAs($this->akun('manager'))->get(route('staf.dashboard'))->assertOk()->assertSee('Bulan ini')->assertSee('Piutang instansi')->assertSee('wire:poll.10s', false);
    }

    /* ---------------- 2. Front Office ---------------- */

    public function test_D02_front_office_kedatangan_keberangkatan_dan_terlambat(): void
    {
        $this->reservasi('confirmed', [[null, '2026-10-12', '2026-10-14', 'booked']]);
        $this->reservasi('confirmed', [[null, '2026-10-11', '2026-10-13', 'booked']]); // belum datang sejak kemarin
        $this->reservasi('checked_in', [['101', '2026-10-10', '2026-10-12', 'checked_in'], ['102', '2026-10-10', '2026-10-12', 'checked_in']]);
        $this->reservasi('checked_in', [['104', '2026-10-11', '2026-10-12', 'checked_in']]);
        $this->reservasi('checked_in', [['106', '2026-10-09', '2026-10-11', 'checked_in']]); // terlambat sejak kemarin
        $this->reservasi('checked_in', [['107', '2026-10-11', '2026-10-14', 'checked_in']]);
        $this->reservasi('pending_payment', [[null, '2026-10-20', '2026-10-21', 'booked']], ['dp_due_at' => '2026-10-12 18:00:00']);
        $this->reservasi('pending_payment', [[null, '2026-10-20', '2026-10-21', 'booked']], ['dp_due_at' => '2026-10-12 08:00:00']);
        $this->reservasi('pending_payment', [[null, '2026-10-20', '2026-10-21', 'booked']], ['dp_due_at' => '2026-10-12 11:30:00']);

        $fo = $this->butir('fo');
        $this->assertSame([1, 'kuning'], [$fo['kedatangan']['angka'], $fo['kedatangan']['tingkat']]);
        $this->assertSame([1, 'merah'], [$fo['datang-terlambat']['angka'], $fo['datang-terlambat']['tingkat']]);
        $this->assertSame([3, '3 kamar (2 reservasi), sebelum pukul 12.00'], [$fo['keberangkatan']['angka'], $fo['keberangkatan']['ket']]);
        $this->assertSame([1, 'merah', route('staf.check-out').'#terlambat'], [$fo['lewat-check-out']['angka'], $fo['lewat-check-out']['tingkat'], $fo['lewat-check-out']['url']]);
        // Uang muka: hanya yang batas bayarnya kurang dari 2 jam lagi
        $this->assertSame([1, 'Batas bayar terdekat pukul 11.30'], [$fo['uang-muka']['angka'], $fo['uang-muka']['ket']]);

        // Kedatangan dan tamu datang terlambat bersama-sama sama dengan isi daftar Check-in
        $this->assertSame(2, Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->set('saring', 'semua')->viewData('daftar')->count());

        // Setelah pukul 12.00 kamar yang keluar hari ini pindah ke Terlambat, tidak dihitung dua kali
        Carbon::setTestNow('2026-10-12 13:00:00');
        $fo = $this->butir('fo');
        $this->assertSame([0, true, 4], [$fo['keberangkatan']['angka'], $fo['keberangkatan']['beres'], $fo['lewat-check-out']['angka']]);
    }

    public function test_D03_refund_menunggu_dan_kedatangan_hari_ini_saja(): void
    {
        $this->reservasi('confirmed', [[null, '2026-10-12', '2026-10-13', 'booked']]);
        $n = $this->nota('fnb', '2026-10-05', 2, 35000);
        Payment::create(['payment_code' => 'PAY-D1', 'invoice_id' => $n->id, 'transaction_type' => 'refund', 'payment_purpose' => 'service',
            'amount' => 35000, 'method' => 'cash', 'channel' => 'manual', 'status' => 'pending']);

        // Pengembalian dana diproses Manager saja: butirnya di dashboard Manager, FO dan F&B tidak mendapat penanda kerja
        $mgr = $this->butir('manager');
        $this->assertSame([1, route('staf.keuangan.pembayaran', ['tab' => 'refund'])], [$mgr['refund']['angka'], $mgr['refund']['url']]);
        $this->assertArrayNotHasKey('refund', $this->butir('fnb'));
        $fo = $this->butir('fo');
        $this->assertArrayNotHasKey('refund', $fo);
        $this->assertSame([1, 0, true], [$fo['kedatangan']['angka'], $fo['datang-terlambat']['angka'], $fo['datang-terlambat']['beres']]);
    }

    public function test_D07_transaksi_hari_ini_hanya_pembayaran_berhasil_hari_ini(): void
    {
        $n = $this->nota('fnb', '2026-10-12', 10, 35000);
        $bayar = fn (string $kode, float $jumlah, string $metode, string $status, string $waktu = '2026-10-12 09:00:00') => Payment::create([
            'payment_code' => $kode, 'invoice_id' => $n->id, 'transaction_type' => 'payment', 'payment_purpose' => 'service', 'amount' => $jumlah,
            'method' => $metode, 'channel' => $metode === 'cash' ? 'manual' : 'online', 'status' => $status, 'paid_at' => $status === 'success' ? $waktu : null]);
        $bayar('PAY-T1', 100000, 'cash', 'success');
        $bayar('PAY-T2', 50000, 'qris', 'success');
        $bayar('PAY-T3', 70000, 'virtual_account', 'pending');
        $bayar('PAY-T4', 40000, 'cash', 'success', '2026-10-11 09:00:00');

        $kartu = fn () => $this->kartu(Livewire::actingAs($this->akun('manager'))->test(Operasional::class), 'hariIni')['transaksi'];
        $k = $kartu();
        $this->assertSame(['Uang masuk hari ini', 'Rp150.000', '2 pembayaran berhasil'], [$k['label'], $k['nilai'], $k['ket']]);
        $this->assertSame(['Tunai Rp100.000', 'VA Rp0', 'QRIS Rp50.000'], $k['rincian']);
        $this->assertSame(route('staf.keuangan.pembayaran', ['tanggal' => '2026-10-12']), $k['url']);
        // Sama dengan Rekap Kas di Keuangan › Pembayaran
        $this->assertSame(150000.0, RekapKas::untuk(today(), $this->akun('manager'))['masuk']);

        // Pembayaran berhasil hari ini menambah kartu; yang pending tidak
        $bayar('PAY-T5', 25000, 'virtual_account', 'success');
        $k = $kartu();
        $this->assertSame(['Rp175.000', '3 pembayaran berhasil', 'VA Rp25.000'], [$k['nilai'], $k['ket'], $k['rincian'][1]]);

        $this->actingAs($this->akun('manager'))->get(route('staf.dashboard'))->assertOk()
            ->assertSee('Uang masuk hari ini')->assertSeeInOrder(['data-kelompok-uang="tunai"', 'Rp100.000'], false);
    }

    public function test_D08_admin_melihat_kartu_manager_baca_saja_dan_admin_manager_sekali(): void
    {
        $t = Livewire::actingAs($this->akun('admin'))->test(Operasional::class);
        $this->assertTrue($t->viewData('bacaSaja'));
        $this->assertNotNull($t->viewData('piutang'));
        $this->assertArrayHasKey('transaksi', $this->kartu($t, 'hariIni')->all());
        $t->assertSee('Tampilan baca saja')->assertSee('Bulan ini')->assertSee('Piutang instansi')
            ->assertDontSee('href="'.route('staf.keuangan.piutang').'"', false)->assertDontSee('href="'.route('staf.keuangan.pembayaran', ['tanggal' => '2026-10-12']).'"', false);
        $this->actingAs($this->akun('admin'))->get(route('staf.dashboard'))->assertOk()->assertSee('Staf aktif')->assertSee('Transaksi hari ini');

        // Admin sekaligus Manager: kartu Manager tampil sekali, dengan tautan
        $admin = $this->akun('admin');
        $admin->roles()->attach(Role::where('code', 'manager')->value('id'));
        $html = $this->actingAs($admin->fresh())->get(route('staf.dashboard'))->assertOk()->assertSee('Staf aktif')->getContent();
        $this->assertSame(1, substr_count($html, 'id="judul-hari-ini"'));
        $this->assertStringNotContainsString('Tampilan baca saja', $html);
        $this->assertStringContainsString('href="'.route('staf.keuangan.piutang').'"', $html);
    }

    /* ---------------- 3. Hak akses ---------------- */

    public function test_D04_housekeeping_dan_fnb_tidak_melihat_kartu_pendapatan_maupun_butir_fo(): void
    {
        foreach (['hk', 'fnb'] as $peran) {
            $this->actingAs($this->akun($peran))->get(route('staf.dashboard'))->assertOk()
                ->assertDontSee('Bulan ini')->assertDontSee('Pendapatan kamar')->assertDontSee('Kedatangan hari ini belum check-in')
                ->assertDontSee('Piutang instansi');
            $t = Livewire::actingAs($this->akun($peran))->test(Operasional::class);
            $this->assertSame([null, null], [$t->viewData('manager'), $t->viewData('piutang')]);
        }
        // FO melihat butir FO, tetapi tidak melihat pendapatan
        $this->actingAs($this->akun('fo'))->get(route('staf.dashboard'))->assertSee('Kedatangan hari ini belum check-in')->assertDontSee('Pendapatan kamar');
    }

    /* ---------------- Tambahan: proyeksi dan cache ---------------- */

    public function test_D05_proyeksi_okupansi_menghitung_kedatangan_hari_ini(): void
    {
        $this->reservasi('checked_in', [['101', '2026-10-11', '2026-10-14', 'checked_in'], ['102', '2026-10-11', '2026-10-14', 'checked_in']]);
        $this->reservasi('confirmed', [[null, '2026-10-12', '2026-10-13', 'booked'], [null, '2026-10-12', '2026-10-13', 'booked']]);

        $hari = $this->kartu(Livewire::actingAs($this->akun('manager'))->test(Operasional::class), 'hariIni');
        $h = app(LaporanHunian::class)->ringkas(Periode::buat('hari-ini'));
        $this->assertSame([2, 32], [$h['terisi'], $h['tersedia']]);
        $this->assertSame(['2 / 32', '2 terisi · +2 akan datang'], [$hari['terisi']['nilai'], $hari['terisi']['ket']]);
        $this->assertSame(['6,3%', '6,3% · 12,5% bila semua datang'], [$hari['okupansi']['nilai'], $hari['okupansi']['ket']]);
        $this->assertSame('Kamar terisi malam ini', $hari['terisi']['label']);
    }

    public function test_D06_bulan_ini_di_cache_dan_dihapus_setelah_pembayaran_dan_check_out(): void
    {
        $this->nota('fnb', '2026-10-05', 2, 35000);
        $nilai = fn () => $this->kartu(Livewire::actingAs($this->akun('manager'))->test(Operasional::class), 'bulanIni');
        $this->assertSame(70000.0, $nilai()['Pendapatan F&B']['nilai']);

        // Nota baru tanpa pembayaran: masih angka cache
        $n = $this->nota('fnb', '2026-10-06', 1, 35000);
        $this->assertSame(70000.0, $nilai()['Pendapatan F&B']['nilai']);

        // Pembayaran dicatat: cache terhapus, angka langsung berubah
        Payment::create(['payment_code' => 'PAY-D2', 'invoice_id' => $n->id, 'transaction_type' => 'payment', 'payment_purpose' => 'service',
            'amount' => 35000, 'method' => 'cash', 'channel' => 'manual', 'status' => 'success', 'paid_at' => now()]);
        $this->assertSame(105000.0, $nilai()['Pendapatan F&B']['nilai']);

        // Check-out instansi (nota kredit tanpa pembayaran): pendapatan kamar langsung masuk
        Carbon::setTestNow('2026-10-08 15:00:00');
        $i = Institution::create(['name' => 'PT PLN UP3 Palopo', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $pic = Customer::create(['full_name' => 'Fajar Nugroho', 'phone' => '081455500006', 'institution_id' => $i->id]);
        $layanan = app(ReservasiService::class);
        $r = $layanan->ajukanInstansi($pic, $i, CarbonImmutable::parse('2026-10-08'), CarbonImmutable::parse('2026-10-10'), 1, 'Pemeliharaan jaringan', null);
        // Skema kredit: instansi terverifikasi dan pengajuan bersurat (Institution::bolehKredit)
        $i->update(['verified_at' => now()]);
        $this->picOtomatisDikonfirmasi($i);
        $this->lampirkanSurat($r);
        $r->load('request');
        $layanan->setujui($r, $i, [['room_id' => $this->kamar('107')->id, 'price' => 300000]], null, 'satu_nota', null, $this->akun('manager'));
        // Semua reservasi instansi membayar uang muka setelah disetujui
        $this->bayarUangMukaInstansi($r);
        $layanan->checkIn($r->fresh(), [], false, null, $this->akun('fo'), $r->fresh()->kodeBuktiMentah());

        Carbon::setTestNow('2026-10-12 10:00:00');
        $this->assertSame(0.0, $nilai()['Pendapatan kamar']['nilai']);
        app(CheckOutService::class)->proses($r->fresh(), $r->rooms()->pluck('id')->all(), [], $this->akun('fo'));
        $this->assertSame(600000.0, $nilai()['Pendapatan kamar']['nilai']);
    }
}
