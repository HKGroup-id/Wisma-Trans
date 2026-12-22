<?php

namespace Tests\Feature;

use App\Enums\RoomStatus;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\CleaningPriorityBatch;
use App\Models\Customer;
use App\Models\HousekeepingTask;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\RoomStatusLog;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\StaffAvailability;
use App\Services\Demo\SkenarioSmartCleaning;
use App\Services\Reservasi\ReservasiService;
use App\Services\SmartCleaning\PrioritasPembersihanService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Perintah demo:rapikan-menginap (check-out reservasi yang tanggal keluarnya lewat) dan demo:smart-cleaning (skenario
 * AHP–SAW yang selalu sama). Pesan keluar dimatikan perintah: WhatsApp tidak pernah terkirim walau token terisi.
 */
class PerintahDemoTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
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

    /** Tamu umum walk-in Kamar 104, 6–8 Okt, check-in 6 Okt; satu pesanan makanan tagihan kamar masih "Siap". */
    private function tamuUmum(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Agus Salim', 'phone' => '081277003344']);
        $r = app(ReservasiService::class)->buatLangsung($tamu, CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-08'), [$this->kamar('104')->id], $this->akun('fo'));
        Carbon::setTestNow('2026-10-06 15:00:00');
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        app(ReservasiService::class)->checkIn($r->fresh(), [], true, 'Agus Salim', $this->akun('fo'));
        $menu = Service::create(['code' => 'NSG01', 'name' => 'Nasi Goreng', 'category' => 'fnb', 'menu_group' => 'Makanan Utama',
            'department' => 'fnb', 'unit' => 'porsi', 'price' => 35000, 'is_active' => true]);
        $o = ServiceOrder::create(['order_code' => 'ORD/2026/10/0001', 'order_type' => 'in_house', 'reservation_room_id' => $r->rooms()->value('id'),
            'serving_type' => 'room_service', 'payment_mode' => 'charge_to_room', 'order_date' => '2026-10-07 19:00:00', 'status' => 'ready']);
        $o->items()->create(['service_id' => $menu->id, 'quantity' => 2, 'unit_price' => 35000, 'subtotal' => 70000]);
        Carbon::setTestNow('2026-10-06 10:00:00');

        return $r->fresh();
    }

    /** Pengajuan instansi disetujui dengan skema jatuh tempo 7 hari setelah check-out (Kamar 106 dan 107, 6–8 Okt). */
    private function instansiKredit(): Reservation
    {
        // Uang muka 1 malam (bawaan 7 malam = lunas di muka untuk 2 malam) supaya ada sisa yang menjadi piutang
        DB::table('settings')->insert(['setting_key' => 'dp_instansi_nights', 'value' => '1', 'type' => 'integer']);
        cache()->forget('settings.all');
        $this->instansiTerverifikasi('PT PLN UP3 Palopo');
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006', 'email' => 'fajar@pln.test',
            'masuk' => '2026-10-06', 'keluar' => '2026-10-08', 'jumlah' => 2, 'peserta' => 4,
        ])->assertRedirect();
        $r = Reservation::latest('id')->first();
        $this->lampirkanSurat($r);
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('106')->id, (string) $this->kamar('107')->id])->call('setujui')->assertHasNoErrors();
        auth()->logout();
        Carbon::setTestNow('2026-10-06 15:00:00');
        $r = $this->bayarUangMukaInstansi($r);
        app(ReservasiService::class)->checkIn($r, [], false, null, $this->akun('fo'), $r->kodeBuktiMentah());
        Carbon::setTestNow('2026-10-06 10:00:00');

        return $r->fresh();
    }

    /** Ringkasan keadaan yang tidak boleh berubah oleh --dry-run. */
    private function jejak(): array
    {
        return [
            Reservation::orderBy('id')->pluck('status', 'reservation_code')->all(),
            DB::table('reservation_rooms')->orderBy('id')->get(['status', 'actual_check_out_at'])->map(fn ($b) => (array) $b)->all(),
            Payment::count(), DB::table('invoice_items')->count(), RoomStatusLog::count(),
            DB::table('rooms')->orderBy('id')->pluck('status')->all(), ServiceOrder::pluck('status')->all(),
        ];
    }

    public function test_D01_rapikan_menginap_dry_run_tidak_mengubah_data(): void
    {
        $umum = $this->tamuUmum();
        $instansi = $this->instansiKredit();
        Carbon::setTestNow('2026-10-10 09:00:00');
        $sebelum = $this->jejak();
        $pesan = count(Http::recorded());

        $this->artisan('demo:rapikan-menginap', ['--dry-run' => true])
            // Satu baris tabel per reservasi: tamu umum (kamar Rp720.000 sudah lunas di muka) melunasi makanan tunai, instansi kredit menjadi piutang
            // Instansi: uang muka 1 malam sudah dibayar setelah disetujui, sisanya piutang
            ->expectsOutputToContain('lunasi tunai Rp70.000')->expectsOutputToContain('Piutang Rp720.000')
            ->expectsOutputToContain('Dry run: tidak ada data yang diubah.')
            ->assertSuccessful();

        $this->assertSame($sebelum, $this->jejak());
        $this->assertCount($pesan, Http::recorded());
    }

    public function test_D02_rapikan_menginap_check_out_pada_tanggal_keluar_lunas_piutang_dan_kamar_siap(): void
    {
        $umum = $this->tamuUmum();
        $instansi = $this->instansiKredit();
        Carbon::setTestNow('2026-10-10 09:00:00');
        $pesan = count(Http::recorded());

        $this->artisan('demo:rapikan-menginap')
            ->expectsConfirmation('Rapikan 2 reservasi di atas?', 'yes')
            ->expectsOutputToContain('Reservasi dirapikan: 2 dari 2')
            ->expectsOutputToContain('Kamar kembali Siap: 3 (Kamar 104, 106, 107)')
            ->assertSuccessful();

        // Check-out tercatat pada tanggal keluar pukul jam check-out, tanpa biaya terlambat, KTP dikembalikan
        foreach ([$umum, $instansi] as $r) {
            $r->refresh();
            $this->assertSame('checked_out', $r->status);
            $this->assertFalse((bool) $r->id_card_held);
            $this->assertSame(['2026-10-08 12:00:00'], $r->rooms()->pluck('actual_check_out_at')->map(fn ($t) => (string) $t)->unique()->values()->all());
        }
        $this->assertSame(0, DB::table('invoice_items')->where('item_type', 'late_checkout')->count());
        $this->assertSame(now()->toDateTimeString(), '2026-10-10 09:00:00');

        // Tamu umum: lunas tunai oleh FO pertama; pesanan yang tertinggal ditandai diserahkan dan masuk nota
        $nota = $umum->stayInvoice()->first();
        $this->assertSame('paid', $nota->status);
        $this->assertSame(0.0, (float) $nota->sisa());
        // Biaya kamar dibayar di muka sebelum check-in (walk-in); sisanya (makanan) dilunasi saat dirapikan
        $bayar = Payment::where('invoice_id', $nota->id)->where('note', 'Pelunasan data demo')->sole();
        $this->assertSame(['cash', 'manual', 'Pelunasan data demo', 3, '2026-10-08 12:00:00'],
            [$bayar->method, $bayar->channel, $bayar->note, $bayar->received_by, (string) $bayar->paid_at]);
        $this->assertSame((float) $nota->total_amount, (float) Payment::where('invoice_id', $nota->id)->sum('amount'));
        $this->assertSame(70000.0, (float) $bayar->amount);
        $o = ServiceOrder::sole();
        $this->assertSame(['delivered', 'Dirapikan: data demo', $nota->id], [$o->status, $o->note, $o->invoice_id]);
        $this->assertSame('INV/2026/10/', substr($nota->invoice_number, 0, 12));

        // Instansi kredit: menjadi piutang yang menunggu diterbitkan Manager (jatuh tempo dihitung saat terbit); pembayaran hanya uang muka setelah disetujui
        $kredit = Invoice::where('reservation_id', $instansi->id)->where('invoice_type', 'stay')->sole();
        $this->assertSame(['credit', 'open', null], [$kredit->payment_term, $kredit->status, $kredit->due_date]);
        $this->assertGreaterThan(0, (float) $kredit->sisa());
        $this->assertSame(['down_payment'], Payment::where('invoice_id', $kredit->id)->pluck('payment_purpose')->all());

        // Kamar dibersihkan dua jam setelah check-out lewat Sedang dibersihkan, kembali Siap
        foreach (['104', '106', '107'] as $n) {
            $k = $this->kamar($n);
            $this->assertSame(RoomStatus::Available, $k->status, $n);
            $this->assertNull($k->dirty_since);
            $log = RoomStatusLog::where('room_id', $k->id)->latest('id')->first();
            $this->assertSame(['available', 'Dibersihkan (data demo)', '2026-10-08 14:00:00'], [$log->status->value, $log->note, (string) $log->changed_at]);
        }
        // Pelanggan data demo tidak menerima pesan terima kasih (pesan keluar dimatikan perintah)
        $this->assertCount($pesan, Http::recorded());

        // Dijalankan lagi: tidak ada yang perlu dirapikan
        $this->artisan('demo:rapikan-menginap')->expectsOutputToContain('Tidak ada reservasi menginap')->assertSuccessful();
    }

    public function test_D03_rapikan_menginap_dibatalkan_bila_tidak_dikonfirmasi(): void
    {
        $umum = $this->tamuUmum();
        Carbon::setTestNow('2026-10-10 09:00:00');
        $this->artisan('demo:rapikan-menginap')->expectsConfirmation('Rapikan 1 reservasi di atas?', 'no')
            ->expectsOutputToContain('Dibatalkan, tidak ada data yang diubah.')->assertSuccessful();
        $this->assertSame('checked_in', $umum->fresh()->status);
    }

    /** Nilai mentah per kamar skenario dan urutan semua kamar kotor saat ini. */
    private function hasilSkenario(): array
    {
        $p = app(SkenarioSmartCleaning::class)->pratinjau(now());
        $skenario = collect($p['baris'])->filter(fn ($b) => $b['skenario'])->mapWithKeys(fn ($b) => [$b['skenario'] => $b['mentah']])->sortKeys()->all();

        return [$skenario, array_column($p['baris'], 'kamar'), array_column($p['baris'], 'v')];
    }

    public function test_D04_smart_cleaning_dua_kali_hasilnya_sama(): void
    {
        $this->siapkanKriteriaAhp();
        Carbon::setTestNow('2026-10-06 09:00:00');
        $csv = storage_path('app/demo/smart-cleaning-20261006.csv');
        @unlink($csv);

        $this->artisan('demo:smart-cleaning', ['--csv' => true])->expectsOutputToContain('Skenario disiapkan')->assertSuccessful();
        $pertama = $this->hasilSkenario();

        // a: tamu 14.00 (300 menit lagi), kotor 30 menit; b: tanpa tamu, kotor sehari; c: kotor 3 jam;
        // d dan e: tamu menginap (C1 maksimum, C2 terisi kotor)
        $this->assertSame([
            'a' => ['C1' => 300.0, 'C2' => 3.0, 'C3' => 30.0],
            'b' => ['C1' => 1440.0, 'C2' => 3.0, 'C3' => 1440.0],
            'c' => ['C1' => 300.0, 'C2' => 3.0, 'C3' => 180.0],
            'd' => ['C1' => 1440.0, 'C2' => 2.0, 'C3' => 120.0],
            'e' => ['C1' => 1440.0, 'C2' => 2.0, 'C3' => 20.0],
        ], $pertama[0]);

        // Reservasi demo: a dan c datang hari ini, d dan e menginap; staf 3 hadir dan 1 libur
        $demo = Reservation::with('rooms.room')->whereHas('customer', fn ($q) => $q->where('phone', 'like', '0800000000%'))->orderBy('id')->get();
        $this->assertSame(['115' => 'confirmed', '215' => 'confirmed', '104' => 'checked_in', '108' => 'checked_in'],
            $demo->mapWithKeys(fn ($r) => [$r->rooms->first()->room->room_number => $r->status])->all());
        $this->assertStringStartsWith('Skenario demo', (string) $demo->first()->special_request);
        $this->assertSame(['Rahmat Hidayat' => true, 'Rina Wulandari' => true, 'Anto Saputra' => true, 'Dewi Anggraini' => false],
            StaffAvailability::with('user')->whereDate('work_date', today())->orderBy('id')->get()->mapWithKeys(fn ($s) => [$s->user->name => (bool) $s->is_available])->all());

        // CSV untuk Excel: BOM, titik koma, nilai mentah, bobot, normalisasi, dan V
        $isi = file_get_contents($csv);
        $this->assertStringStartsWith("\xEF\xBB\xBFPeringkat;Kamar;Skenario;C1;C2;C3;\"Bobot C1\";\"Bobot C2\";\"Bobot C3\";\"Normal C1\";\"Normal C2\";\"Normal C3\";V", $isi);
        $this->assertStringContainsString(';115;a;300;3;30;0,647947;0,229871;0,122182;', $isi);

        // Dijalankan lagi: data lama dihapus dulu, hasilnya sama persis dan tidak berlipat
        $this->artisan('demo:smart-cleaning')->assertSuccessful();
        $this->assertSame($pertama, $this->hasilSkenario());
        $this->assertSame(4, Reservation::whereHas('customer', fn ($q) => $q->where('phone', 'like', '0800000000%'))->count());
        $this->assertSame(4, Customer::withTrashed()->where('phone', 'like', '0800000000%')->count());
        $this->assertSame(4, StaffAvailability::whereDate('work_date', today())->count());
        @unlink($csv);
    }

    public function test_D05_smart_cleaning_reset_menghapus_semua_data_demo(): void
    {
        $this->siapkanKriteriaAhp();
        Carbon::setTestNow('2026-10-06 09:00:00');
        $this->artisan('demo:smart-cleaning')->assertSuccessful();
        app(PrioritasPembersihanService::class)->hitungBatch($this->akun('manager'));
        HousekeepingTask::create(['room_id' => $this->kamar('115')->id, 'task_date' => today()->toDateString(), 'workload_point' => 1, 'status' => 'assigned']);
        $notaDemo = Invoice::whereIn('reservation_id', Reservation::where('special_request', 'like', 'Skenario demo%')->select('id'))->count();
        $this->assertSame(4, $notaDemo);

        $this->artisan('demo:smart-cleaning', ['--reset' => true])->expectsOutputToContain('Data skenario dihapus: 4 reservasi demo')->assertSuccessful();

        $this->assertSame(0, Reservation::where('special_request', 'like', 'Skenario demo%')->count());
        $this->assertSame(0, Customer::withTrashed()->where('phone', 'like', '0800000000%')->count());
        $this->assertSame(0, Invoice::whereNull('reservation_id')->orWhereNotIn('reservation_id', Reservation::select('id'))->count());
        $this->assertSame(0, CleaningPriorityBatch::whereDate('batch_date', today())->count());
        $this->assertSame(0, HousekeepingTask::whereDate('task_date', today())->count());
        $this->assertSame(0, StaffAvailability::whereDate('work_date', today())->count());
        foreach (SkenarioSmartCleaning::KAMAR as $n) {
            $this->assertSame(RoomStatus::Available, $this->kamar($n)->status, $n);
        }
        // Kamar kotor lain tidak tersentuh
        $this->assertSame(RoomStatus::VacantDirty, $this->kamar('105')->status);
    }

    public function test_D06_smart_cleaning_dibatalkan_bila_kamar_dipakai_tamu_nyata(): void
    {
        $this->siapkanKriteriaAhp();
        $umum = $this->tamuUmum();
        Carbon::setTestNow('2026-10-07 09:00:00');
        $sebelum = [DB::table('rooms')->pluck('status')->all(), Reservation::count()];

        $this->artisan('demo:smart-cleaning')
            ->expectsOutputToContain("Kamar 104 (skenario d) dipakai tamu nyata {$umum->reservation_code} yang sedang menginap.")
            ->expectsOutputToContain('Skenario dibatalkan, tidak ada data yang diubah.')
            ->assertFailed();
        $this->assertSame($sebelum, [DB::table('rooms')->pluck('status')->all(), Reservation::count()]);
    }
}
