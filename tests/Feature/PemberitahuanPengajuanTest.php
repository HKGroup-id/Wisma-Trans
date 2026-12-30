<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Livewire\Tamu\SewaAula;
use App\Models\Customer;
use App\Models\Hall;
use App\Models\HallBooking;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Notifications\PesanReservasi;
use App\Services\Keuangan\PembayaranService;
use App\Services\Layanan\AulaService;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Notifikasi\NotifikasiManager;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * BPMN 4.2.1: Manager diberi tahu pengajuan instansi dan sewa aula baru. BPMN 4.2.5: aula perorangan harus lunas paling
 * lambat H-1 pukul jam check-in, atau dibatalkan otomatis; aula instansi tidak tersentuh.
 */
class PemberitahuanPengajuanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private Hall $aula;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->akun('manager')->update(['phone' => '081200000002']);
        $this->aula = Hall::create(['name' => 'Aula Utama', 'capacity' => 150, 'description' => 'Aula serbaguna', 'is_active' => true]);
    }

    private function keManager(string $isi): void
    {
        Http::assertSent(fn (Request $req) => $req['target'] === '081200000002' && str_contains($req['message'], $isi));
    }

    public function test_P01_pengajuan_instansi_memberi_tahu_manager(): void
    {
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006',
            'masuk' => '2026-10-12', 'keluar' => '2026-10-15', 'jumlah' => 2, 'peserta' => 4, 'kegiatan' => 'Pemeliharaan jaringan',
        ])->assertRedirect();

        // Check-in 6 hari lagi: tanpa baris MENDESAK; tipe belum dipilih pemohon; instansi belum terdaftar; tanpa catatan
        $tautan = route('staf.pengajuan-instansi', ['buka' => 'RSV-0001']);
        $this->keManager("*PENGAJUAN INSTANSI BARU · RSV-0001*\n\n"
            ."Instansi: PT PLN UP3 Palopo\nMenginap: Sen, 12 Okt 2026 – Kam, 15 Okt 2026 (3 malam)\nTamu: 4 orang\n\n"
            ."*KAMAR DIMINTA (2)*\n2 kamar, tipe belum ditentukan\n\n"
            ."Skema tagihan: Instansi baru, skema belum ditentukan\n\n"
            ."Pemohon: Fajar Nugroho · 081455500006\nDiajukan: Sel, 6 Okt 2026 pukul 10.00 WITA\n\n"
            ."Tinjau pengajuan:\n".$tautan);
        Http::assertNotSent(fn (Request $req) => str_contains($req['message'], 'MENDESAK') || str_contains($req['message'], 'Catatan pemohon'));
        // Email memakai isi yang sama: judul tebal Markdown, tautan menjadi tombol
        Notification::assertSentTo($this->akun('manager'), PesanReservasi::class, function (PesanReservasi $n) use ($tautan) {
            $mail = $n->toMail($this->akun('manager'));

            return $mail->subject === 'Pengajuan instansi baru RSV-0001' && $mail->actionUrl === $tautan
                && $n->baris[0] === '**PENGAJUAN INSTANSI BARU · RSV-0001**' && in_array('**KAMAR DIMINTA (2)**', $n->baris, true)
                && in_array('Diajukan: Sel, 6 Okt 2026 pukul 10.00 WITA', $n->baris, true)
                && ! collect($n->baris)->contains(fn ($b) => str_contains($b, 'http') || $b === 'Tinjau pengajuan:');
        });
        // Staf lain tidak ikut dikirimi
        Notification::assertNotSentTo($this->akun('fo'), PesanReservasi::class);
    }

    public function test_P01b_mendesak_tipe_kamar_skema_dan_teks_pemohon_dibersihkan(): void
    {
        Institution::create(['name' => 'Universitas Surabaya', 'default_billing_scheme' => 'monthly_fixed_date', 'billing_day' => 25]);
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'Universitas Surabaya', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006',
            'masuk' => '2026-10-06', 'keluar' => '2026-10-08', 'jumlah' => 3, 'peserta' => 6,
            'catatan' => "Mohon *lantai bawah* untuk_lansia ~segera~\n".str_repeat('a', 300),
        ])->assertRedirect();

        $pesan = collect(Http::recorded())->map(fn ($x) => $x[0]['message'])->first(fn ($m) => str_contains($m, 'PENGAJUAN INSTANSI BARU'));
        $this->assertStringContainsString("*PENGAJUAN INSTANSI BARU · RSV-0001*\n*MENDESAK: check-in hari ini*\n\n", $pesan);
        $this->assertStringContainsString('Skema tagihan: Tagihan bulanan, tiap tanggal 25', $pesan);
        // Tanda format WhatsApp dari pemohon diganti karakter serupa; catatan satu baris, maksimal 200 karakter
        preg_match('/^Catatan pemohon: (.*)$/m', $pesan, $c);
        $this->assertStringNotContainsString('*lantai', $c[1]);
        $this->assertStringNotContainsString('_', $c[1]);
        $this->assertStringNotContainsString('~', $c[1]);
        $this->assertStringContainsString('lantai bawah', $c[1]);
        $this->assertLessThanOrEqual(203, mb_strlen($c[1]));

        // Check-in besok, dan kamar yang sudah tercatat dirinci per tipe
        $r = Reservation::where('reservation_code', 'RSV-0001')->firstOrFail();
        $r->request->update(['check_in_date' => '2026-10-07']);
        $tipe = RoomType::orderBy('id')->take(2)->get();
        foreach ([$tipe[0], $tipe[0], $tipe[1]] as $t) {
            DB::table('reservation_rooms')->insert(['reservation_id' => $r->id, 'room_type_id' => $t->id,
                'check_in_date' => '2026-10-07', 'check_out_date' => '2026-10-08', 'price_per_night' => 300000]);
        }
        $teks = app(NotifikasiManager::class)->teksPengajuanInstansi($r->fresh());
        $this->assertStringContainsString('*MENDESAK: check-in besok*', $teks);
        $this->assertStringContainsString("*KAMAR DIMINTA (3)*\n- 2 {$tipe[0]->name}\n- 1 {$tipe[1]->name}\n\n", $teks);

        // Lusa: tidak mendesak
        $r->request->update(['check_in_date' => '2026-10-08']);
        $this->assertStringNotContainsString('MENDESAK', app(NotifikasiManager::class)->teksPengajuanInstansi($r->fresh()));
    }

    public function test_P01c_tautan_langsung_membuka_pengajuan_untuk_manager(): void
    {
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006',
            'masuk' => '2026-10-12', 'keluar' => '2026-10-15', 'jumlah' => 2, 'peserta' => 4,
        ])->assertRedirect();
        $id = Reservation::where('reservation_code', 'RSV-0001')->value('id');

        // Wajib masuk (PIC yang mengajukan keluar dulu)
        $this->app['auth']->forgetGuards();
        $this->get(route('staf.pengajuan-instansi', ['buka' => 'RSV-0001']))->assertRedirect(route('login'));
        // Manager: detail pengajuan langsung terbuka
        Livewire::withQueryParams(['buka' => 'RSV-0001'])->actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->assertSet('selectedId', $id)->assertSet('mode', 'setuju');
        $this->actingAs($this->akun('manager'))->get(route('staf.pengajuan-instansi', ['buka' => 'RSV-0001']))->assertOk()->assertSee('data-kembali-daftar', false);
        // Front Office (tanpa approve-reservations) hanya melihat daftar; kode tak dikenal diabaikan
        Livewire::withQueryParams(['buka' => 'RSV-0001'])->actingAs($this->akun('fo'))->test(PengajuanInstansi::class)->assertSet('selectedId', null);
        Livewire::withQueryParams(['buka' => 'RSV-9999'])->actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->assertSet('selectedId', null);
        // Sudah diputuskan: tab Sudah terkonfirmasi
        Reservation::whereKey($id)->update(['status' => 'rejected']);
        Livewire::withQueryParams(['buka' => 'RSV-0001'])->actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->assertSet('selectedId', null)->assertSet('tab', 'diputuskan');
    }

    public function test_P02_pengajuan_aula_memberi_tahu_manager_dan_gagal_kirim_tidak_menggagalkan(): void
    {
        Livewire::actingAs($this->akun('customer'))->test(SewaAula::class)->set('tanggal', '2026-10-17')->set('jamMulai', '18:00')->set('jamSelesai', '22:00')
            ->set('peserta', '120')->set('keperluan', 'Syukuran keluarga')->set('instansi', '')
            ->set('nama', 'Abdul Rahman')->set('hp', '081244556677')->set('email', 'abdul.rahman@contoh.id')->call('kirim')->assertHasNoErrors();

        $this->keManager("*PENGAJUAN AULA BARU · HB-0001*\n\n"
            ."Aula: Aula Utama\nJadwal: Sab, 17 Okt 2026 · acara 18.00–22.00 WITA\nPeserta: 120 orang\nKeperluan: Syukuran keluarga\n\n"
            ."Penyewa: Abdul Rahman · 081244556677\nDiajukan: Sel, 6 Okt 2026 pukul 10.00 WITA\n\n"
            ."Tinjau:\n".route('staf.aula-pemesanan'));
        Notification::assertSentTo($this->akun('manager'), PesanReservasi::class, fn (PesanReservasi $n) => $n->toMail($this->akun('manager'))->subject === 'Pengajuan sewa aula baru HB-0001');

        // WhatsApp gagal: pengajuan tetap tersimpan
        Http::fake(['api.fonnte.com/*' => fn () => throw new \RuntimeException('Fonnte mati')]);
        Livewire::actingAs($this->akun('customer'))->test(SewaAula::class)->set('tanggal', '2026-10-24')->set('jamMulai', '08:00')->set('jamSelesai', '12:00')
            ->set('peserta', '50')->set('keperluan', 'Rapat')->set('instansi', '')
            ->set('nama', 'Abdul Rahman')->set('hp', '081244556677')->set('email', 'abdul.rahman@contoh.id')->call('kirim')->assertHasNoErrors();
        $this->assertSame(2, HallBooking::count());
    }

    private function disetujui(string $mulai, string $hp = '081244556677'): HallBooking
    {
        $penyewa = Customer::firstOrCreate(['phone' => $hp], ['full_name' => 'Abdul Rahman', 'email' => 'abdul'.substr($hp, -2).'@contoh.id', 'is_active' => true]);
        $layanan = app(AulaService::class);
        $b = $layanan->ajukan($penyewa, $this->aula, CarbonImmutable::parse($mulai), CarbonImmutable::parse($mulai)->addHours(4), 100, 'Syukuran', null);
        $layanan->setujui($b, 2500000, null, null, $this->akun('manager'));

        return $b->fresh(['invoice']);
    }

    public function test_P03_aula_perorangan_belum_lunas_lewat_h_1_batal_otomatis_instansi_tidak(): void
    {
        // Disetujui Sel 6 Okt 10.00: uang muka 50% paling lambat Jum 9 Okt 12.00, pelunasan H-1 pukul 12.00
        $tanpaBayar = $this->disetujui('2026-10-17 18:00');
        $lunas = $this->disetujui('2026-10-16 08:00', '081244550000');
        $lunas->invoice->update(['paid_amount' => 2500000, 'status' => 'paid']);
        $uangMuka = $this->disetujui('2026-10-18 08:00', '081244551111');
        app(PembayaranService::class)->catatManual($uangMuka->invoice, 1250000, 'cash', AulaService::tujuanBayar($uangMuka, 1250000), $this->akun('fo'));
        $this->assertDatabaseHas('payments', ['invoice_id' => $uangMuka->invoice_id, 'payment_purpose' => 'down_payment', 'amount' => 1250000]);

        $j = AulaService::jadwalBayar($tanpaBayar);
        $this->assertSame(['bertahap', 'dp', 1250000.0, '2026-10-09 12:00', '2026-10-16 12:00'],
            [$j['skema'], $j['tahap'], $j['nominal'], $j['batas']->format('Y-m-d H:i'), $j['batas_lunas']->format('Y-m-d H:i')]);
        $this->assertStringContainsString('Mohon bayar uang muka Rp1.250.000 paling lambat Jum, 9 Okt 2026 pukul 12.00 WITA.', app(NotifikasiLayanan::class)->teksAula($tanpaBayar));
        $this->assertSame('pelunasan', AulaService::jadwalBayar($uangMuka->fresh())['tahap']);

        Carbon::setTestNow('2026-10-09 12:00:00');
        $this->artisan('aula:batalkan-belum-lunas')->assertSuccessful();
        $this->assertSame('confirmed', $tanpaBayar->fresh()->status);

        // Uang muka lewat batas: dibatalkan
        Carbon::setTestNow('2026-10-09 12:01:00');
        $this->artisan('aula:batalkan-belum-lunas')->assertSuccessful();
        $tanpaBayar->refresh();
        $this->assertSame('cancelled', $tanpaBayar->status);
        $this->assertStringContainsString('Dibatalkan: Uang muka tidak dibayar sampai', $tanpaBayar->note);
        $this->assertSame('cancelled', $tanpaBayar->invoice->fresh()->status);
        $this->assertSame(['confirmed', 'confirmed'], [$lunas->fresh()->status, $uangMuka->fresh()->status]);

        // Lunas dan acara berakhir: selesai otomatis
        Carbon::setTestNow('2026-10-16 13:00:00');
        $this->artisan('aula:batalkan-belum-lunas')->assertSuccessful();
        $this->assertSame('completed', $lunas->fresh()->status);

        // Pelunasan lewat batas H-1 pukul 12.00: dibatalkan, uang muka hangus (tanpa pengembalian)
        Carbon::setTestNow('2026-10-17 12:01:00');
        $this->artisan('aula:batalkan-belum-lunas')->assertSuccessful();
        $uangMuka->refresh();
        $this->assertSame('cancelled', $uangMuka->status);
        $this->assertStringContainsString('uang muka tidak dikembalikan', $uangMuka->note);
        $this->assertSame([1250000.0, 'paid'], [(float) $uangMuka->invoice->fresh()->total_amount, $uangMuka->invoice->fresh()->status]);
        $this->assertSame(0, Payment::where('invoice_id', $uangMuka->invoice_id)->where('transaction_type', 'refund')->count());

        Http::assertSent(fn (Request $req) => $req['target'] === '081244556677'
            && str_starts_with($req['message'], "*SEWA AULA DIBATALKAN · HB-0001*\nHalo Abdul, sewa Aula Utama untuk Sab, 17 Okt 2026 · acara 18.00–22.00 WITA dibatalkan.")
            && str_contains($req['message'], "*ALASAN*\nUang muka tidak dibayar sampai")
            && str_contains($req['message'], "Pesan aula lagi:\n".route('aula')));
        Http::assertSent(fn (Request $req) => $req['target'] === '081244551111' && str_contains($req['message'], 'Uang muka Rp1.250.000 tidak dikembalikan.'));
        // Email memakai baris yang sama: tanpa sapaan WhatsApp dan tanpa tautan
        Notification::assertSentOnDemand(PesanReservasi::class, fn (PesanReservasi $n, array $s, $tujuan) => $tujuan->routes['mail'] === 'abdul77@contoh.id'
            && $n->toMail($tujuan)->subject === 'Pemesanan aula HB-0001 dibatalkan'
            && $n->baris[0] === '**SEWA AULA DIBATALKAN · HB-0001**'
            && ! collect($n->baris)->contains(fn ($b) => str_contains($b, 'http') || $b === 'Pesan aula lagi:'));
    }
}
