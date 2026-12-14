<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\Setting;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
use App\Support\RingkasanPembayaran;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Aturan khusus instansi (database/sql/struktur-dan-data-tetap.sql): uang muka = biaya 7 malam pertama (menginap 7 malam
 * atau kurang = lunas di muka), batas bayar 72 jam sejak disetujui (tidak melewati jam check-in), batal gratis sampai
 * 7 × 24 jam sebelum jam check-in (sesudahnya uang muka hangus). Hanya untuk persetujuan sejak instansi_rule_since.
 * Tamu online tetap 50%, 24 jam, kembali penuh sampai H-1. Waktu acuan: Selasa, 6 Okt 2026 pukul 10.00 WITA.
 */
class AturanInstansiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const KAMAR = ['101', '102', '104', '106', '107'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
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

    private function setelan(string $kunci, string $nilai, string $tipe = 'integer'): void
    {
        DB::table('settings')->updateOrInsert(['setting_key' => $kunci], ['value' => $nilai, 'type' => $tipe]);
        Cache::forget('settings.all');
    }

    private function pengajuan(string $masuk, string $keluar, int $kamar, string $hp = '081455500006'): Reservation
    {
        // Hak penuh (instansi terverifikasi dan PIC dikonfirmasi): menginap lebih dari batas tanpa hak penuh (7 malam)
        $i = Institution::firstOrCreate(['name' => 'PT PLN UP3 Palopo'], ['address' => 'Jl. Andi Djemma', 'default_billing_scheme' => 'upfront', 'verified_at' => now()]);
        $this->picOtomatisDikonfirmasi($i);
        $pic = Customer::firstOrCreate(['phone' => $hp], ['full_name' => 'Fajar Nugroho', 'email' => $hp.'@pln.test']);

        return app(ReservasiService::class)->ajukanInstansi($pic, $i, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), $kamar * 2, 'Pemeliharaan jaringan', null);
    }

    /**
     * Disetujui seperti panel Manager: kamar dan harga (potongan 10% semua kamar), Extra bed di kamar pertama, lalu uang muka
     * dihitung ulang dari nota yang memuat tambahan.
     */
    private function disetujui(string $masuk, string $keluar, array $nomor = self::KAMAR, bool $extra = false, string $hp = '081455500006'): Reservation
    {
        $r = $this->pengajuan($masuk, $keluar, count($nomor), $hp);
        $layanan = app(ReservasiService::class);
        $kamar = collect($nomor)->map(fn ($n) => ['room_id' => $this->kamar($n)->id, 'price' => 360000, 'discount_type' => 'percent', 'discount_value' => 10])->all();
        $layanan->setujui($r, $r->institution ?? Institution::first(), $kamar, 'upfront', 'tamu_bayar', null, $this->akun('manager'));
        if ($extra) {
            $baris = $r->rooms()->where('room_id', $this->kamar($nomor[0])->id)->first();
            app(TambahanKamar::class)->simpan($baris, $r, ['extra' => 1, 'sarapan' => 0], $this->akun('manager'));
            $layanan->tetapkanUangMukaInstansi($r->refresh(), $this->akun('manager'));
        }

        return $r->fresh(['stayInvoice', 'rooms']);
    }

    private function hargaExtra(): float
    {
        return 100000.0;
    }

    public function test_AI01_lima_kamar_tiga_malam_uang_muka_sama_dengan_total_nota(): void
    {
        $r = $this->disetujui('2026-10-20', '2026-10-23');

        $total = (float) $r->stayInvoice->total_amount;
        $this->assertSame(5 * 3 * 324000.0, $total);
        $this->assertSame('pending_payment', $r->status);
        $this->assertEquals($total, (float) $r->dp_amount_required);
        $this->assertSame('Lunas di muka (menginap paling lama 7 malam)', ReservasiService::keteranganUangMukaInstansi($r));
        $this->assertSame('Pelunasan di muka', ReservasiService::labelUangMuka($r));
    }

    public function test_AI02_lima_kamar_empat_belas_malam_uang_muka_tujuh_malam_dengan_potongan_dan_extra_bed(): void
    {
        Service::create(['code' => Service::EXTRA_BED, 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        $r = $this->disetujui('2026-10-20', '2026-11-03', extra: true);

        // 360.000 − 10% = 324.000 per malam; Extra bed di satu kamar ikut 7 malam
        $harapan = 5 * 7 * 324000.0 + 7 * $this->hargaExtra();
        $this->assertEquals($harapan, (float) $r->dp_amount_required);
        $this->assertEquals(5 * 14 * 324000.0 + 14 * $this->hargaExtra(), (float) $r->stayInvoice->total_amount);
        $this->assertSame('Uang muka = biaya 7 malam pertama', ReservasiService::keteranganUangMukaInstansi($r));

        // Halaman status PIC dan ringkasan pembayaran check-in menyebut aturannya
        $this->get($r->urlStatus())->assertOk()->assertSee('Uang muka 7 malam pertama')->assertSee('Uang muka = biaya 7 malam pertama')
            ->assertSee('Batal gratis sampai Sel, 13 Okt 2026 14.00 WITA.');
        $this->assertStringContainsString('Uang muka = biaya 7 malam pertama.', RingkasanPembayaran::dariReservasi($r->load('stayInvoice.payments', 'request'))['kapanLunas']);
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->set('tab', 'diputuskan')
            ->assertSee('data-menunggu-uang-muka', false)->assertSee('· Uang muka = biaya 7 malam pertama');
    }

    public function test_AI03_batas_bayar_72_jam_atau_jam_check_in_bila_lebih_dekat(): void
    {
        $jauh = $this->disetujui('2026-10-20', '2026-10-22', ['101']);
        $this->assertSame('2026-10-09 10:00', $jauh->dp_due_at->format('Y-m-d H:i'));

        $dekat = $this->disetujui('2026-10-07', '2026-10-08', ['102'], hp: '081455500007');
        $this->assertSame('2026-10-07 14:00', $dekat->dp_due_at->format('Y-m-d H:i'));
        $this->assertEquals(ReservasiService::batasBayarUangMuka(CarbonImmutable::parse('2026-10-07'), null, 72), $dekat->dp_due_at);
    }

    public function test_AI04_batal_delapan_hari_sebelum_check_in_uang_muka_kembali_penuh(): void
    {
        $r = $this->bayarUangMukaInstansi($this->disetujui('2026-10-20', '2026-11-03'));
        $dp = $r->dpDibayar();
        $this->assertSame('confirmed', $r->status);
        $this->assertSame('2026-10-13 14:00', ReservasiService::batasPembatalan($r)->format('Y-m-d H:i'));

        Carbon::setTestNow('2026-10-12 14:00');
        Livewire::actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])->call('mulai', 'batal')->assertSet('aksi', 'batal')
            ->assertSee('Batal gratis sampai Sel, 13 Okt 2026 14.00 WITA.');
        $kembali = app(ReservasiService::class)->batalkan($r->fresh(), 'Kegiatan ditunda', $this->akun('manager'));

        $this->assertEquals($dp, $kembali);
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertEquals($dp, (float) Payment::where('transaction_type', 'refund')->whereIn('invoice_id', $r->invoices()->select('id'))->sum('amount'));
    }

    public function test_AI05_batal_lima_hari_sebelum_check_in_uang_muka_hangus_dan_tidak_datang_hangus(): void
    {
        $r = $this->bayarUangMukaInstansi($this->disetujui('2026-10-20', '2026-11-03'));
        $dp = $r->dpDibayar();

        Carbon::setTestNow('2026-10-15 09:00');
        $this->get($r->fresh()->urlStatus())->assertOk()->assertSee('Uang muka '.'Rp'.number_format($dp, 0, ',', '.').' tidak dikembalikan bila dibatalkan.');
        $this->assertSame(0.0, app(ReservasiService::class)->batalkan($r->fresh(), 'Kegiatan dibatalkan', $this->akun('manager')));
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertSame(0, Payment::where('transaction_type', 'refund')->whereIn('invoice_id', $r->invoices()->select('id'))->count());
        $this->assertTrue($r->logs()->where('status', 'cancelled')->where('note', 'like', '%Batal kurang dari 7 hari sebelum check-in, uang muka hangus%')->exists());

        // Tidak datang: tandaiTidakDatang, uang muka hangus
        Carbon::setTestNow('2026-10-06 10:00');
        $lain = $this->bayarUangMukaInstansi($this->disetujui('2026-10-20', '2026-10-22', ['108'], hp: '081455500008'));
        // Instansi aturan baru, menginap tidak lebih dari 7 malam: ditahan sampai jam check-out tanggal check-out
        Carbon::setTestNow('2026-10-21 12:01');
        app(ReservasiService::class)->tandaiTidakDatang();
        $this->assertSame('confirmed', $lain->fresh()->status);
        Carbon::setTestNow('2026-10-22 12:01');
        app(ReservasiService::class)->tandaiTidakDatang();
        $this->assertSame('no_show', $lain->fresh()->status);
        $this->assertSame(0, Payment::where('transaction_type', 'refund')->whereIn('invoice_id', $lain->invoices()->select('id'))->count());
    }

    public function test_AI06_persetujuan_tiga_hari_sebelum_kedatangan_tanpa_batal_gratis(): void
    {
        $r = $this->pengajuan('2026-10-09', '2026-10-11', 1);
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->set('kamar', [(string) $this->kamar('104')->id])->assertSee('Tidak ada batal gratis karena kurang dari 7 hari sebelum kedatangan.');

        $r = $this->disetujui('2026-10-09', '2026-10-11', ['104'], hp: '081455500009');
        $this->assertTrue(ReservasiService::tanpaBatalGratis($r));
        $this->get($r->urlStatus())->assertOk()->assertSee('Tidak ada batal gratis karena kurang dari 7 hari sebelum kedatangan.');

        $r = $this->bayarUangMukaInstansi($r);
        $this->assertSame(0.0, app(ReservasiService::class)->pengembalian($r));
    }

    public function test_AI07_disetujui_sebelum_instansi_rule_since_tetap_aturan_lama(): void
    {
        $r = $this->bayarUangMukaInstansi($this->disetujui('2026-10-20', '2026-11-03'));
        // Aturan baru dipasang sesudah persetujuan ini
        $this->setelan('instansi_rule_since', '2026-10-07 00:00:00', 'string');
        $this->assertFalse(ReservasiService::aturanInstansiBaru($r));

        // Aturan lama: kembali penuh sampai H-1 pukul 14.00 (19 Okt), jadi batal 15 Okt masih kembali penuh
        $this->assertSame('2026-10-19 14:00', ReservasiService::batasPembatalan($r)->format('Y-m-d H:i'));
        Carbon::setTestNow('2026-10-15 09:00');
        $dp = $r->dpDibayar();
        $this->assertEquals($dp, app(ReservasiService::class)->batalkan($r->fresh(), 'Kegiatan dibatalkan', $this->akun('manager')));
        $this->assertFalse($r->logs()->where('note', 'like', '%uang muka hangus%')->exists());
    }

    public function test_AI08_reservasi_online_tetap_50_persen_24_jam_kembali_penuh_sampai_h_1(): void
    {
        $tamu = Customer::create(['full_name' => 'Rina Amalia', 'phone' => '081277700001', 'email' => 'rina@contoh.id']);
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-11-03'), [$this->tipe('STD')->id => 1]);

        $this->assertEquals(round((float) $r->stayInvoice->total_amount * 0.5), (float) $r->dp_amount_required);
        $this->assertSame('2026-10-07 10:00', $r->dp_due_at->format('Y-m-d H:i'));
        $this->assertSame('2026-10-19 14:00', ReservasiService::batasPembatalan($r)->format('Y-m-d H:i'));
        $this->assertFalse(ReservasiService::aturanInstansiBaru($r));
        $this->assertSame('Uang muka 50%', ReservasiService::labelUangMuka($r));
    }

    public function test_AI09_ubah_pengaturan_admin_hanya_untuk_persetujuan_berikutnya(): void
    {
        $lama = $this->disetujui('2026-10-20', '2026-11-03', ['101']);
        $this->assertEquals(7 * 324000.0, (float) $lama->dp_amount_required);
        $this->assertSame('2026-10-09 10:00', $lama->dp_due_at->format('Y-m-d H:i'));

        // Batas: malam 1–30, jam 24–168, hari 1–30
        $isi = Setting::all()->pluck('value', 'setting_key')->all();
        $this->actingAs($this->akun('admin'))->putJson(route('staf.pengaturan.update'), ['dp_instansi_nights' => '31', 'dp_instansi_due_hours' => '200', 'instansi_free_cancel_days' => '0'] + $isi)
            ->assertJsonValidationErrors(['dp_instansi_nights', 'dp_instansi_due_hours', 'instansi_free_cancel_days']);
        $this->actingAs($this->akun('admin'))->putJson(route('staf.pengaturan.update'), ['dp_instansi_nights' => '3', 'dp_instansi_due_hours' => '48', 'instansi_free_cancel_days' => '10'] + $isi)
            ->assertOk()->assertJsonPath('pesan', 'Pengaturan disimpan dan langsung berlaku.');

        $baru = $this->disetujui('2026-10-20', '2026-11-03', ['102'], hp: '081455500007');
        $this->assertEquals(3 * 324000.0, (float) $baru->dp_amount_required);
        $this->assertSame('2026-10-08 10:00', $baru->dp_due_at->format('Y-m-d H:i'));
        $this->assertSame('2026-10-10 14:00', ReservasiService::batasBatalGratisInstansi($baru)->format('Y-m-d H:i'));

        // Yang sudah disetujui tidak berubah
        $lama->refresh();
        $this->assertEquals(7 * 324000.0, (float) $lama->dp_amount_required);
        $this->assertSame('2026-10-09 10:00', $lama->dp_due_at->format('Y-m-d H:i'));
    }

    public function test_AI10_tanpa_baris_settings_memakai_bawaan_dan_admin_menampilkan_isian(): void
    {
        foreach (['dp_instansi_nights', 'dp_instansi_due_hours', 'instansi_free_cancel_days', 'instansi_rule_since'] as $k) {
            $this->assertNull(Setting::find($k));
        }
        $this->assertSame([7, 72, 7], [ReservasiService::malamUangMukaInstansi(), ReservasiService::jamBatasBayarInstansi(), ReservasiService::hariBatalGratisInstansi()]);

        $this->actingAs($this->akun('admin'))->get(route('staf.pengaturan'))->assertOk()
            ->assertSee('data-baris="dp_instansi_nights"', false)->assertSee('data-baris="dp_instansi_due_hours"', false)
            ->assertSee('data-baris="instansi_free_cancel_days"', false)->assertSee('Batal gratis instansi');
    }
}
