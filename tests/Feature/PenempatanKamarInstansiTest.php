<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\MaintenanceRequest;
use App\Models\Reservation;
use App\Models\ReservationLog;
use App\Models\ReservationRoom;
use App\Notifications\PesanReservasi;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Kamar\SaranKamar;
use App\Services\Maintenance\MaintenanceService;
use App\Services\Notifikasi\NotifikasiManager;
use App\Services\Reservasi\ReservasiService;
use App\Services\SmartCleaning\NilaiKriteria;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Penetapan kamar model campuran (keputusan bimbingan): instansi per nomor kamar saat disetujui, umum per tipe (nomor
 * saat check-in), walk-in per nomor saat dibuat. Pemilih kamar instansi (penghitung, kamar abu-abu, saran menyambung,
 * Pilih otomatis), pengaman kamar instansi (perbaikan, ganti saat check-in, tukar penempatan), dan C1 Smart Cleaning
 * sebanyak kekurangan. Data contoh: Standard 101–110 (103 Perbaikan, 105 kosong kotor); hari ini 6 Okt 2026 10.00.
 */
class PenempatanKamarInstansiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private Institution $pln;

    private Customer $pic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->pln = Institution::create(['code' => 'PLN', 'name' => 'PT PLN UP3 Palopo', 'default_billing_scheme' => 'upfront']);
        $this->pic = Customer::create(['full_name' => 'Fajar Nugroho', 'phone' => '081455500006', 'institution_id' => $this->pln->id, 'is_active' => true]);
    }

    /** Hanya kamar Standard bernomor ini yang aktif (sisanya dinonaktifkan). */
    private function hanyaStandard(array $nomor): void
    {
        DB::table('rooms')->where('room_type_id', $this->tipe('STD')->id)->whereNotIn('room_number', $nomor)->update(['is_active' => 0]);
        DB::table('rooms')->whereIn('room_number', $nomor)->update(['status' => 'available', 'dirty_since' => null]);
    }

    /** Reservasi langsung lewat DB: instansi (bernomor kamar) atau tamu umum (per tipe, $kamar null). */
    private function pesanan(string $kode, ?string $kamar, string $masuk, string $keluar, bool $instansi = false, string $status = 'confirmed'): ReservationRoom
    {
        $pelanggan = DB::table('customers')->insertGetId(['full_name' => 'Tamu '.$kode, 'phone' => '08'.random_int(1000000000, 9999999999)]);
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => $kode, 'customer_id' => $pelanggan, 'status' => $status,
            'booking_channel' => $instansi ? 'walk_in' : 'online', 'institution_id' => $instansi ? $this->pln->id : null, 'access_token' => 'TK'.random_int(100000, 999999)]);
        if ($instansi) {
            // Reservasi instansi langsung: check-in tanpa kode bukti
            DB::table('reservation_requests')->insert(['reservation_id' => $rsv, 'check_in_date' => $masuk, 'check_out_date' => $keluar, 'room_count' => 1]);
        }
        $id = DB::table('reservation_rooms')->insertGetId(['reservation_id' => $rsv, 'room_type_id' => $this->tipe('STD')->id,
            'room_id' => $kamar ? $this->kamar($kamar)->id : null, 'check_in_date' => $masuk, 'check_out_date' => $keluar,
            'price_per_night' => 360000, 'status' => 'booked']);

        return ReservationRoom::with('reservation', 'room')->find($id);
    }

    /** Pengajuan instansi 12–14 Okt. */
    private function ajukan(int $kamar = 3, string $masuk = '2026-10-12', string $keluar = '2026-10-14'): Reservation
    {
        return app(ReservasiService::class)->ajukanInstansi($this->pic, $this->pln, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), $kamar, 'Rapat', null);
    }

    private function panel(Reservation $r)
    {
        return Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju');
    }

    private function id(string $nomor): string
    {
        return (string) $this->kamar($nomor)->id;
    }

    private function log(ReservationRoom $b): string
    {
        return ReservationLog::where('reservation_id', $b->reservation_id)->pluck('note')->join(' | ');
    }

    /* ---------- 1. Pemilih kamar instansi ---------- */

    public function test_PI01_penghitung_kamar_abu_abu_dan_server_menolak_pilihan_lebih_dari_sisa(): void
    {
        // 4 kamar Standard siap jual, 1 dipesan tamu umum (per tipe) pada tanggal itu: sisa 3
        $this->hanyaStandard(['101', '102', '104', '106']);
        $this->pesanan('RSV-U01', null, '2026-10-12', '2026-10-14');
        $r = $this->ajukan(4);

        $layar = $this->panel($r)->set('kamar', [$this->id('101'), $this->id('102'), $this->id('104')])
            ->assertSee('Standard Room: dipilih 3 dari sisa 3 · 1 dipesan tamu umum')
            ->assertSee('data-kamar-nonaktif="106"', false)
            ->assertSee('Sisa Standard Room sudah terpakai (1 untuk tamu umum)');
        $this->assertMatchesRegularExpression('/value="'.$this->id('106').'"[^>]*disabled/', $layar->html());

        // Dipaksa memilih yang keempat: validasi server (periksaSisa, fungsi sisa yang sama) menolak
        $layar->set('kamar', [$this->id('101'), $this->id('102'), $this->id('104'), $this->id('106')])
            ->call('setujui')->assertHasErrors('kamar');
        $this->assertSame('waiting_approval', $r->fresh()->status);
        $this->assertSame(3, app(KetersediaanKamar::class)->ringkasTipe(CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-14'), [$this->tipe('STD')->id], $r->id)[$this->tipe('STD')->id]['sisa']);
    }

    public function test_PI02_sisa_dihitung_per_malam_diambil_yang_terkecil(): void
    {
        // 4 kamar: pesanan 11–13 (2 kamar) dan 14–15 (2 kamar); untuk 13–15 sisanya 2 (malam 14 terpakai 2)
        $this->hanyaStandard(['101', '102', '104', '106']);
        $this->pesanan('RSV-A1', null, '2026-10-11', '2026-10-13');
        $this->pesanan('RSV-A2', null, '2026-10-11', '2026-10-13');
        $this->pesanan('RSV-B1', null, '2026-10-14', '2026-10-15');
        $this->pesanan('RSV-B2', null, '2026-10-14', '2026-10-15');
        $std = $this->tipe('STD')->id;

        $ringkas = app(KetersediaanKamar::class)->ringkasTipe(CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-15'), [$std]);
        $this->assertSame(['sisa' => 2, 'umum' => 2], $ringkas[$std]);
        $this->assertSame(2, app(KetersediaanKamar::class)->sisa(CarbonImmutable::parse('2026-10-13'), CarbonImmutable::parse('2026-10-15'), [$std])[$std]);
        $this->panel($this->ajukan(2, '2026-10-13', '2026-10-15'))->assertSee('Standard Room: dipilih 0 dari sisa 2 · 2 dipesan tamu umum');
    }

    public function test_PI03_saran_menyambung_di_atas_celah_satu_malam_di_bawah_dan_pilih_otomatis(): void
    {
        // Pengajuan 12–14: 106 pesanannya berakhir tepat 12 (menyambung), 107 akan menyisakan 1 malam kosong (pesanan 15–17)
        $this->pesanan('RSV-S1', '106', '2026-10-10', '2026-10-12', instansi: true);
        $this->pesanan('RSV-S2', '107', '2026-10-15', '2026-10-17', instansi: true);
        $r = $this->ajukan(1);

        $data = app(SaranKamar::class)->pemilihInstansi(CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-14'), $r->id, [])['tipe'][$this->tipe('STD')->id];
        $this->assertSame((int) $this->id('106'), $data['saran'][0]);
        $this->assertSame((int) $this->id('107'), end($data['saran']));
        $this->assertTrue($data['kamar']->firstWhere('room_number', '106')->menyambung);
        $this->assertTrue($data['kamar']->firstWhere('room_number', '107')->celah);

        $layar = $this->panel($r)->assertSee('data-menyambung', false);
        $this->assertMatchesRegularExpression('/data-kamar-bebas="106".*?data-menyambung/s', $layar->html());
        $layar->call('pilihOtomatis', $this->tipe('STD')->id)->assertSet('kamar', [$this->id('106')]);
    }

    /* ---------- 2a. Kamar instansi masuk perbaikan ---------- */

    public function test_PI04_perbaikan_kamar_instansi_memberi_tahu_manager_lencana_dan_ganti_kamar(): void
    {
        $layanan = app(ReservasiService::class);
        $r = $this->ajukan(1, '2026-10-08', '2026-10-10');
        $layanan->setujui($r, $this->pln, [['room_id' => $this->kamar('108')->id, 'price' => 360000]], 'upfront', 'satu_nota', null, $this->akun('manager'));
        $b = $r->fresh()->rooms->first();

        app(MaintenanceService::class)->lapor($this->akun('fo'), null, $this->kamar('108'), null, 'AC bocor', 'high', true);

        Notification::assertSentTo($this->akun('manager'), PesanReservasi::class,
            fn (PesanReservasi $n) => $n->toMail($this->akun('manager'))->subject === 'Kamar 108 diperbaiki, perlu kamar pengganti');
        $this->assertStringContainsString("Kamar 108 diperbaiki sejak 6 Okt. {$r->reservation_code} (8–10 Okt) perlu kamar pengganti.",
            app(NotifikasiManager::class)->teksKamarInstansiDiperbaiki($this->kamar('108'), collect([$b->fresh('reservation')])));
        $this->assertTrue(SaranKamar::perluPengganti($b->fresh()));

        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->set('tab', 'diputuskan')
            ->assertSee('Perlu kamar pengganti')->assertSee('data-tautan-ganti-kamar', false);
        Livewire::actingAs($this->akun('manager'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->assertSee('data-perlu-pengganti', false)
            ->call('mulaiGanti', $b->id)->assertSee('data-formulir-ganti', false)->assertDontSee('data-upgrade', false)
            ->set('kamarPengganti', $this->id('109'))->call('simpanGanti')->assertHasNoErrors();

        $this->assertSame('109', $b->fresh('room')->room->room_number);
        $this->assertStringContainsString('Kamar diganti: 108 → 109 (kamar diperbaiki)', $this->log($b));
        $this->assertFalse(SaranKamar::perluPengganti($b->fresh()));
    }

    public function test_PI04b_tanpa_kamar_setipe_pengganti_ditawarkan_upgrade_harga_tetap(): void
    {
        $this->hanyaStandard(['101']);
        $b = $this->pesanan('RSV-I9', '101', '2026-10-08', '2026-10-10', instansi: true);
        $calon = app(SaranKamar::class)->calonPengganti($b);
        $this->assertTrue($calon['setipe']->isEmpty());
        $this->assertSame($this->tipe('DLX')->id, $calon['upgrade']->first()->room_type_id);

        app(ReservasiService::class)->gantiKamar($b, $this->kamar((string) $calon['upgrade']->first()->room_number), $this->akun('manager'));
        $b->refresh();
        $this->assertSame($this->tipe('DLX')->id, $b->room_type_id);
        $this->assertSame('360000.00', (string) $b->price_per_night);
        $this->assertStringContainsString('upgrade ke Deluxe Room, harga tetap', $this->log($b));
    }

    /* ---------- 2b. Ganti kamar saat check-in ---------- */

    public function test_PI05_ganti_kamar_saat_check_in_alasan_wajib_log_dan_bentrok_ditolak(): void
    {
        $b = $this->pesanan('RSV-I1', '101', '2026-10-06', '2026-10-08', instansi: true);
        $this->pesanan('RSV-L1', '104', '2026-10-07', '2026-10-09');

        $layar = Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('open', $b->reservation_id)
            ->assertSee('data-kamar-tetap="101"', false)->call('mulaiGanti', $b->id)->assertSee('data-panel-ganti-kamar', false)
            ->set('kamarGanti', $this->id('102'))->call('simpanGanti')->assertHasErrors('alasanGanti');
        $this->assertSame('101', $b->fresh('room')->room->room_number);

        // Kamar yang bentrok dengan pesanan lain di sisa rentang ditolak
        try {
            app(ReservasiService::class)->gantiKamarCheckIn($b, $this->kamar('104'), 'rusak', null, $this->akun('fo'));
            $this->fail('Kamar bentrok seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Kamar 104 sudah dipesan', $e->errors()['kamarGanti'][0]);
        }
        // Lainnya wajib catatan
        $layar->set('alasanGanti', 'lainnya')->call('simpanGanti')->assertHasErrors('catatanGanti');

        $layar->set('alasanGanti', 'belum_bersih')->call('simpanGanti')->assertHasNoErrors()->assertSet('penempatan.'.$b->id, $this->id('102'));
        $this->assertSame('102', $b->fresh('room')->room->room_number);
        $this->assertStringContainsString('Kamar diganti saat check-in: 101 → 102 (kamar belum bersih)', $this->log($b));

        // Mengganti kamar instansi lewat isian penempatan biasa (tanpa alasan) ditolak server
        try {
            app(ReservasiService::class)->checkIn($b->reservation->fresh(), [$b->id => $this->kamar('106')->id], false, null, $this->akun('fo'));
            $this->fail('Ganti tanpa alasan seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Ganti kamar', $e->errors()['kamar.'.$b->id][0]);
        }
    }

    /* ---------- 2c. Tukar penempatan untuk tamu umum ---------- */

    public function test_PI06_tukar_penempatan_memberi_tamu_umum_satu_kamar_untuk_dua_malam(): void
    {
        // Standard hanya 101 dan 102: 101 terkunci instansi malam 6, 102 terkunci instansi malam 7; tamu umum 6–8
        $this->hanyaStandard(['101', '102']);
        $a = $this->pesanan('RSV-IA', '101', '2026-10-06', '2026-10-07', instansi: true);
        $this->pesanan('RSV-IB', '102', '2026-10-07', '2026-10-08', instansi: true);
        $umum = $this->pesanan('RSV-UM', null, '2026-10-06', '2026-10-08');

        $calon = app(SaranKamar::class)->calonTukar($umum);
        $this->assertNotEmpty($calon);
        $pilihan = $calon->first(fn ($c) => $c['baris']->id === $a->id);
        $this->assertSame('102', $pilihan['pengganti']->room_number);

        Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('open', $umum->reservation_id)
            ->assertSee('data-tukar-penempatan', false)->assertSee('instansi pindah ke Kamar 102')
            ->call('tukar', $umum->id, $a->id)->assertHasNoErrors()
            ->assertSet('penempatan.'.$umum->id, $this->id('101'))
            ->call('simpan')->assertHasNoErrors();

        $this->assertSame('101', $umum->fresh('room')->room->room_number);
        $this->assertSame('checked_in', $umum->fresh()->status);
        $this->assertSame('102', $a->fresh('room')->room->room_number);
        $this->assertStringContainsString('Kamar dipindah: 101 → 102 (ditukar untuk tamu umum RSV-UM)', $this->log($a));
        $this->assertStringContainsString('Ditempatkan di kamar 101 (tukar dengan RSV-IA, yang dipindah ke 102)', $this->log($umum));
    }

    public function test_PI06b_tukar_ditolak_bila_instansi_tidak_punya_kamar_pengganti(): void
    {
        $this->hanyaStandard(['101', '102']);
        $a = $this->pesanan('RSV-IA', '101', '2026-10-06', '2026-10-07', instansi: true);
        $this->pesanan('RSV-IB', '102', '2026-10-07', '2026-10-08', instansi: true);
        $umum = $this->pesanan('RSV-UM', null, '2026-10-06', '2026-10-08');
        // 102 punya laporan kerusakan terbuka yang menahan kamar: tidak bisa menjadi pengganti instansi
        MaintenanceRequest::create(['request_code' => 'MNT-9001', 'maintenance_type' => 'corrective', 'room_id' => $this->kamar('102')->id,
            'damage_description' => 'Pintu rusak', 'priority' => 'high', 'blocks_room' => true, 'reported_at' => now(), 'status' => 'reported']);

        $this->assertNull(app(SaranKamar::class)->calonTukar($umum)->first(fn ($c) => $c['baris']->id === $a->id)['pengganti']);
        try {
            app(ReservasiService::class)->tukarPenempatan($umum, $a, $this->akun('fo'));
            $this->fail('Tukar tanpa pengganti seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Tidak ada kamar setipe lain yang bebas untuk RSV-IA', $e->errors()['tukar'][0]);
        }
        $this->assertNull($umum->fresh()->room_id);
        $this->assertSame('101', $a->fresh('room')->room->room_number);
    }

    /* ---------- 3. Smart Cleaning C1 ---------- */

    public function test_PI07_c1_hanya_sebanyak_kekurangan_yang_paling_lama_kotor(): void
    {
        // 3 tamu Standard hari ini (per tipe), 0 kamar Standard Siap, 6 kosong kotor; 107 terisi kotor; 108 kosong kotor diblok perbaikan
        $std = $this->tipe('STD')->id;
        foreach (['101' => '01:00', '102' => '02:00', '103' => '03:00', '104' => '04:00', '105' => '05:00', '106' => '06:00'] as $n => $jam) {
            DB::table('rooms')->where('room_number', $n)->update(['status' => 'vacant_dirty', 'dirty_since' => "2026-10-06 {$jam}:00"]);
        }
        DB::table('rooms')->where('room_number', '107')->update(['status' => 'occupied_dirty', 'dirty_since' => '2026-10-06 00:10:00']);
        DB::table('rooms')->where('room_number', '108')->update(['status' => 'vacant_dirty', 'dirty_since' => '2026-10-06 00:20:00']);
        MaintenanceRequest::create(['request_code' => 'MNT-9002', 'maintenance_type' => 'corrective', 'room_id' => $this->kamar('108')->id,
            'damage_description' => 'Kloset bocor', 'priority' => 'high', 'blocks_room' => true, 'reported_at' => now(), 'status' => 'reported']);
        DB::table('rooms')->where('room_type_id', $std)->whereIn('room_number', ['109', '110'])->update(['is_active' => 0]);
        foreach (['RSV-C1', 'RSV-C2', 'RSV-C3'] as $kode) {
            $this->pesanan($kode, null, '2026-10-06', '2026-10-07');
        }
        // Kamar instansi yang ditetapkan saat persetujuan untuk tamu hari ini
        DB::table('rooms')->where('room_number', '201')->update(['status' => 'vacant_dirty', 'dirty_since' => '2026-10-06 09:15:00']);
        $i = $this->pesanan('RSV-IN', null, '2026-10-06', '2026-10-08', instansi: true);
        $i->update(['room_id' => $this->kamar('201')->id, 'room_type_id' => $this->tipe('DLX')->id]);

        $n = collect(app(NilaiKriteria::class)->hitung(Carbon::parse('2026-10-06 10:00:00')))->mapWithKeys(fn ($m) => [$m['room']->room_number => $m])->all();
        foreach (['101', '102', '103'] as $nomor) {
            $this->assertSame(240.0, $n[$nomor]['nilai']['C1'], $nomor);
            $this->assertSame('Dibutuhkan: Standard Room kurang 3 untuk check-in 14.00', $n[$nomor]['keterangan']['C1']);
        }
        foreach (['104', '105', '106'] as $nomor) {
            $this->assertSame(1440.0, $n[$nomor]['nilai']['C1'], $nomor);
            $this->assertSame('Tidak dibutuhkan hari ini (kekurangan Standard Room sudah ditutup kamar lain)', $n[$nomor]['keterangan']['C1']);
        }
        // Terisi kotor tidak ikut menutup kekurangan; kamar yang diblok perbaikan juga tidak
        $this->assertSame([1440.0, 'Tamu masih menginap'], [$n['107']['nilai']['C1'], $n['107']['keterangan']['C1']]);
        $this->assertSame([1440.0, 'Tidak ada tamu berikutnya hari ini'], [$n['108']['nilai']['C1'], $n['108']['keterangan']['C1']]);
        $this->assertSame('Disiapkan untuk RSV-IN (ditetapkan saat persetujuan), check-in 14.00', $n['201']['keterangan']['C1']);
        $this->assertSame(240.0, $n['201']['nilai']['C1']);
    }
}
