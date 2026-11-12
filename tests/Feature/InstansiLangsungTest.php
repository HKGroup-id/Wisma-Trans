<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Service;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Reservasi instansi langsung (Manager): rombongan datang tanpa pengajuan; pengajuan dan persetujuan sekaligus dengan
 * isian Setujui yang sama, booking_channel walk_in, check-in tanpa kode bukti. Waktu acuan 6 Okt 2026 15.00 WITA.
 */
class InstansiLangsungTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const HP_PJ = '081455500077';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-10-06 15:00:00');
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function formulir(array $kamar = ['106', '107'], string $instansi = 'PT PLN UP3 Palopo')
    {
        return Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('bukaLangsung')->assertSet('mode', 'langsung')
            ->set('masukLangsung', '2026-10-06')->set('keluarLangsung', '2026-10-08')
            ->set('jumlahKamarLangsung', (string) count($kamar))->set('kegiatanLangsung', 'Pemeliharaan jaringan')
            ->set('namaPj', 'Bagus Wicaksono')->set('hpPj', self::HP_PJ)->set('emailPj', 'bagus@pln.test')
            ->set('pilihan', 'baru')->set('namaBaru', $instansi)->set('alamatBaru', 'Jl. Andi Djemma No. 1, Palopo')
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', array_map(fn ($n) => (string) $this->kamar($n)->id, $kamar));
    }

    public function test_IL1_manager_membuat_reservasi_instansi_langsung_terkonfirmasi_dan_bukti_terkirim(): void
    {
        $lw = $this->formulir()->assertSee('Reservasi instansi langsung')->assertSee('Data kedatangan')->assertSee('Penanggung jawab rombongan')
            ->assertSee('2 dari 2 dibutuhkan')->assertSee('Simpan dan konfirmasi');
        $lw->call('simpanLangsung')->assertHasNoErrors();

        $r = Reservation::with('rooms', 'request', 'institution', 'customer', 'logs')->latest('id')->first();
        $lw->assertRedirect(route('staf.check-in', ['kode' => $r->reservation_code]));
        $this->assertSame(['confirmed', 'walk_in', 'PT PLN UP3 Palopo', 'Bagus Wicaksono'], [$r->status, $r->booking_channel, $r->institution->name, $r->customer->full_name]);
        $this->assertTrue($r->instansiLangsung());
        $this->assertFalse($r->perluBukti());
        $this->assertSame(['2026-10-06', '2026-10-08', 2, 'Pemeliharaan jaringan'], [$r->request->check_in_date->toDateString(), $r->request->check_out_date->toDateString(), (int) $r->request->room_count, $r->request->event_name]);
        // Narahubung utama instansi baru dan skema tagih sama dengan persetujuan biasa
        $this->assertSame($r->customer_id, $r->institution->primary_contact_id);
        $this->assertSame([null, 'satu_nota', 7], [$r->billing_scheme, $r->service_billing_scheme, (int) $r->institution->due_days]);
        $this->assertSame('Reservasi instansi langsung oleh '.$this->akun('manager')->name, $r->logs->where('status', 'confirmed')->last()?->note);

        // Bukti pemesanan dikirim ke penanggung jawab seperti persetujuan biasa
        $wa = Http::recorded()->map(fn ($p) => $p[0])->filter(fn (Request $q) => str_contains((string) ($q['target'] ?? ''), substr(self::HP_PJ, 1)))
            ->map(fn (Request $q) => (string) $q['message'])->last();
        $this->assertStringContainsString("*KODE BUKTI: {$r->kodeBukti()}*", (string) $wa);

        // Persetujuan biasa untuk tanggal dan tipe kamar yang sama menghasilkan tagihan kamar yang sama
        $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'name' => 'Fajar Nugroho', 'phone' => '081455500006',
            'masuk' => '2026-10-06', 'keluar' => '2026-10-08', 'jumlah' => 2, 'peserta' => 4,
        ])->assertRedirect();
        $biasa = Reservation::latest('id')->first();
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $biasa->id, 'setuju')
            ->set('instansi', (string) $r->institution_id)->set('pilihan', 'terdaftar')->set('instansi', (string) $r->institution_id)
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('108')->id, (string) $this->kamar('109')->id])->call('setujui')->assertHasNoErrors();
        $biasa = $biasa->fresh(['rooms']);
        $this->assertSame('online', $biasa->booking_channel);
        $this->assertSame($biasa->rooms->sum(fn ($b) => (float) $b->price_per_night), $r->rooms->sum(fn ($b) => (float) $b->price_per_night));
        $this->assertSame([$biasa->billing_scheme, $biasa->service_billing_scheme], [$r->billing_scheme, $r->service_billing_scheme]);

        // Daftar: tidak di tab Menunggu, ada di Sudah diputuskan dengan label Langsung
        $daftar = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class);
        $daftar->assertDontSee($r->reservation_code);
        $daftar->set('tab', 'diputuskan')->assertSeeHtmlInOrder([$r->reservation_code, 'data-lencana-langsung']);
    }

    public function test_IL2_front_office_tidak_bisa_membuka_fitur_ini(): void
    {
        $fo = $this->akun('fo');
        Livewire::actingAs($fo)->test(PengajuanInstansi::class)->assertDontSee('data-tombol-instansi-langsung', false)
            ->call('bukaLangsung')->assertForbidden();
        $this->actingAs($fo)->get(route('staf.pengajuan-instansi', ['langsung' => 1]))->assertForbidden();
        Livewire::actingAs($fo)->test(PengajuanInstansi::class)->call('simpanLangsung')->assertForbidden();

        $this->actingAs($this->akun('manager'))->get(route('staf.pengajuan-instansi'))->assertOk()->assertSee('Reservasi instansi langsung');
        $this->actingAs($this->akun('manager'))->get(route('staf.pengajuan-instansi', ['langsung' => 1]))->assertOk()->assertSee('Data kedatangan');
    }

    public function test_IL3_check_in_tanpa_kode_bukti_hanya_untuk_reservasi_instansi_langsung(): void
    {
        $this->formulir()->call('simpanLangsung')->assertHasNoErrors();
        $r = Reservation::latest('id')->first();

        // Kartu: label "Instansi · langsung", bukan tombol Verifikasi bukti; panel check-in langsung terbuka
        $this->checkInFo()->assertSee('Instansi · langsung')->assertDontSee('data-tombol-verifikasi', false)
            ->call('open', $r->id)->assertSet('selectedId', $r->id)->assertSet('verifikasiUntuk', null)
            ->set('ktpDitahan', false)->call('simpan')->assertHasNoErrors();
        $this->assertSame('checked_in', $r->fresh()->status);

        // Dari halaman Pengajuan Instansi (?kode=): panel check-in terbuka bagi FO
        $this->formulir(['108'], 'PT PLN UP2 Makassar')->call('simpanLangsung')->assertHasNoErrors();
        $r2 = Reservation::latest('id')->first();
        Livewire::withQueryParams(['kode' => $r2->reservation_code])->actingAs($this->akun('fo'))->test(CheckIn::class)
            ->assertSet('selectedId', $r2->id)->assertSet('cari', $r2->reservation_code);
        Livewire::withQueryParams([]);

        // Reservasi instansi dari pengajuan biasa tetap wajib kode bukti
        $this->post(route('instansi.store'), [
            'instansi' => 'PT Vale Indonesia', 'name' => 'Fajar Nugroho', 'phone' => '081455500006',
            'masuk' => '2026-10-06', 'keluar' => '2026-10-07', 'jumlah' => 1, 'peserta' => 2,
        ])->assertRedirect();
        $biasa = Reservation::latest('id')->first();
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $biasa->id, 'setuju')
            ->set('pilihan', 'baru')->set('alamatBaru', 'Jl. Sorowako')->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('109')->id])->call('setujui')->assertHasNoErrors();
        $this->assertTrue($biasa->fresh()->perluBukti());
        try {
            app(ReservasiService::class)->checkIn($biasa->fresh(), [], false, null, $this->akun('fo'));
            $this->fail('Reservasi instansi dari pengajuan seharusnya tidak bisa check-in tanpa bukti.');
        } catch (ValidationException $e) {
            $this->assertSame('Reservasi instansi hanya bisa check-in setelah bukti pemesanan diverifikasi.', $e->errors()['status'][0]);
        }
        $this->checkInFo()->call('open', $biasa->id)->assertSet('selectedId', null)->assertSet('verifikasiUntuk', $biasa->id);
    }

    public function test_IL4_galat_membatalkan_seluruh_transaksi(): void
    {
        $sebelum = Reservation::count();

        // Kamar bentrok dengan reservasi lain: tidak ada reservasi, pelanggan, atau instansi yang tersimpan
        app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Tamu Lain', 'phone' => '081399990000']),
            Carbon::parse('2026-10-06'), Carbon::parse('2026-10-07'), [$this->kamar('106')->id], $this->akun('fo'));
        $this->formulir(['106'])->call('simpanLangsung')->assertHasErrors('kamar')->assertNoRedirect();
        $this->assertSame($sebelum + 1, Reservation::count());
        $this->assertNull(Customer::where('phone', self::HP_PJ)->first());
        $this->assertDatabaseMissing('institutions', ['name' => 'PT PLN UP3 Palopo']);

        // Data wajib kurang: galat di bagian yang salah
        $this->formulir()->set('namaPj', '')->set('hpPj', '')->set('alamatBaru', '')->set('masukLangsung', '2026-10-01')
            ->call('simpanLangsung')->assertHasErrors(['namaPj', 'hpPj', 'masukLangsung']);
        $this->assertSame($sebelum + 1, Reservation::count());
    }

    public function test_IL5_extra_bed_dan_sarapan_tambahan_di_bawah_kamar_terpilih(): void
    {
        Service::create(['code' => Service::EXTRA_BED, 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        Service::create(['code' => Service::SARAPAN_TAMBAHAN, 'name' => 'Sarapan Tambahan', 'category' => 'fnb', 'menu_group' => 'Paket', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 80000, 'is_active' => true]);
        $k106 = $this->kamar('106')->id;

        // Panel muncul di bawah kamar terpilih; tanpa jumlah tamu kamar dianggap penuh: sarapan tambahan maks 1, 2 dengan extra bed
        $lw = $this->formulir()->assertSeeHtmlInOrder(['data-kamar-bebas="106"', 'data-panel-tambahan', 'data-baris-tambahan="'.$k106.'"', 'Extra bed', 'Termasuk 2 orang'])
            ->call('aturTambahan', $k106, 'sarapan', 3)->assertSet("tambahan.{$k106}", ['extra' => 0, 'sarapan' => 1])
            ->call('aturTambahan', $k106, 'extra', 1)->assertSet("tambahan.{$k106}", ['extra' => 1, 'sarapan' => 1])
            // 2 malam: (100.000 + 80.000) × 2 ikut total tagihan kamar
            ->assertSeeHtml('data-biaya-tambahan>Rp360.000</dd>');
        // × melepas kamar beserta tambahannya
        $lw->call('lepasKamar', $this->kamar('107')->id)->assertSet('kamar', [(string) $k106])->set('jumlahKamarLangsung', '1');

        $lw->call('simpanLangsung')->assertHasNoErrors();
        $r = Reservation::latest('id')->first();
        $baris = $r->rooms()->where('room_id', $k106)->first();
        $this->assertSame(['extra' => 1, 'sarapan' => 1], app(TambahanKamar::class)->pilihan($baris));

        // Setujui pengajuan biasa memakai panel yang sama
        $this->post(route('instansi.store'), [
            'instansi' => 'PT Vale Indonesia', 'name' => 'Fajar Nugroho', 'phone' => '081455500006',
            'masuk' => '2026-10-06', 'keluar' => '2026-10-07', 'jumlah' => 1, 'peserta' => 2,
        ])->assertRedirect();
        $biasa = Reservation::latest('id')->first();
        $k108 = $this->kamar('108')->id;
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $biasa->id, 'setuju')
            ->set('pilihan', 'baru')->set('alamatBaru', 'Jl. Sorowako')->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $k108])->call('aturTambahan', $k108, 'extra', 1)->call('setujui')->assertHasNoErrors();
        $this->assertSame(['extra' => 1, 'sarapan' => 0], app(TambahanKamar::class)->pilihan($biasa->fresh()->rooms()->where('room_id', $k108)->first()));
    }

    private function checkInFo()
    {
        return Livewire::actingAs($this->akun('fo'))->test(CheckIn::class);
    }
}
