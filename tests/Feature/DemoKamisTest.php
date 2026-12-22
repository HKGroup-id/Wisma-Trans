<?php

namespace Tests\Feature;

use App\Console\Commands\DemoKamis;
use App\Models\Customer;
use App\Models\Hall;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Testing\Fakes\MailFake;
use Illuminate\Support\Testing\Fakes\NotificationFake;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Perintah demo:kamis: data demo Hari 6 bertanda DEMO-KAMIS lewat alur asli, tanpa pesan keluar, dan --hapus. */
class DemoKamisTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->siapkanKriteriaAhp();
        $this->siapkanSettingTagihan();
        Service::create(['code' => 'F-TEH', 'name' => 'Teh Manis', 'category' => 'fnb', 'menu_group' => 'Minuman', 'department' => 'fnb', 'unit' => 'gelas', 'price' => 8000, 'is_active' => true]);
        Service::create(['code' => 'LDR01', 'name' => 'Laundry Kiloan', 'category' => 'laundry', 'menu_group' => 'Laundry', 'department' => 'housekeeping', 'unit' => 'kg', 'price' => 15000, 'is_active' => true]);
        Hall::create(['name' => 'Aula Utama', 'capacity' => 100, 'is_active' => true]);
        Carbon::setTestNow('2026-11-12 10:00:00');
        Http::fake();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_DK01_data_demo_tiap_bagian_bertanda_tanpa_pesan_keluar_lalu_dihapus(): void
    {
        $this->artisan('demo:kamis', ['--force' => true])->expectsOutputToContain('Untuk menghapus: php artisan demo:kamis --hapus')->assertExitCode(0);

        $tanda = '%'.DemoKamis::PENANDA.'%';
        $demo = Invoice::where('note', 'like', $tanda)->with('reservation')->get();
        $milik = fn (string $ket) => $demo->first(fn ($n) => str_contains((string) $n->reservation?->special_request, $ket));
        // Nota lunas (tamu A), dibayar sebagian (tamu B, menginap), 5 kamar lunas (tamu C)
        $this->assertSame('paid', $milik('tamu A')?->status);
        $this->assertSame('partially_paid', $milik('tamu B')?->status);
        $this->assertSame(5, $milik('tamu C')?->reservation->rooms()->count());
        $this->assertSame('checked_in', $milik('tamu B')->reservation->status);

        // Piutang: satu nota lewat jatuh tempo 5 hari, satu jatuh tempo 3 hari lagi, satu dibayar sebagian
        $kredit = $demo->where('payment_term', 'credit')->filter(fn ($n) => $n->institution?->default_billing_scheme === 'due_after_checkout');
        $this->assertContains('2026-11-07', $kredit->map(fn ($n) => $n->due_date?->toDateString())->all());
        $this->assertContains('2026-11-15', $kredit->map(fn ($n) => $n->due_date?->toDateString())->all());
        $this->assertTrue($kredit->contains(fn ($n) => $n->status === 'partially_paid'));

        // Tagihan bulanan Oktober: nota kredit instansi skema bulanan disusun ke draft saat check-out
        $vale = Institution::where('code', 'DMK-VALE')->firstOrFail();
        $this->assertGreaterThanOrEqual(2, Invoice::where('institution_id', $vale->id)->whereHas('billingStatement', fn ($s) => $s->where('status', 'draft'))->count());

        // Rekap kas hari ini: tunai, QRIS, VA, dan kartu debit
        $hariIni = Payment::where('status', 'success')->where('transaction_type', 'payment')->whereDate('paid_at', '2026-11-12')->pluck('method')->unique()->all();
        foreach (['cash', 'qris', 'virtual_account', 'debit_card'] as $m) {
            $this->assertContains($m, $hariIni, $m);
        }
        $this->assertTrue(Payment::where('note', 'like', $tanda)->exists());

        // Laporan bulan lalu: minimal 10 reservasi selesai; pelanggan setia 3 kunjungan
        $this->assertGreaterThanOrEqual(10, Reservation::where('special_request', 'like', $tanda)->where('status', 'checked_out')
            ->whereHas('rooms', fn ($q) => $q->whereBetween('check_out_date', ['2026-10-01', '2026-10-31']))->count());
        $this->assertSame(3, Reservation::where('status', 'checked_out')->whereHas('customer', fn ($q) => $q->where('full_name', 'Rina Setiawati'))->count());

        // Daftar kerja: pengajuan instansi menunggu, kedatangan hari ini, dan nomor/email demo
        $this->assertTrue(Reservation::where('special_request', 'like', $tanda)->where('status', 'waiting_approval')->exists());
        $this->assertSame(0, Customer::where('email', 'like', '%@contoh.test')->where('phone', 'not like', '0800000%')->count());

        // Tidak ada pesan keluar: notifikasi tamu (email ringkasan reservasi) hanya tertahan di Notification::fake perintah ini,
        // tanpa email dan tanpa permintaan HTTP (WhatsApp Fonnte, Midtrans)
        $this->assertInstanceOf(NotificationFake::class, Notification::getFacadeRoot());
        $this->assertInstanceOf(MailFake::class, Mail::getFacadeRoot());
        $this->assertSame('array', config('mail.default'));
        $this->assertNull(config('services.fonnte.token'));
        $this->assertNull(config('services.midtrans.server_key'));
        Http::assertNothingSent();

        // Dijalankan ulang: data lama dihapus dulu, tidak dobel
        $this->artisan('demo:kamis', ['--force' => true])->expectsOutputToContain('Data DEMO-KAMIS lama ditemukan')->assertExitCode(0);
        $this->assertSame(1, Institution::where('code', 'DMK-VALE')->count());

        // --hapus menghapus semuanya tanpa galat
        $this->artisan('demo:kamis', ['--hapus' => true])->assertExitCode(0);
        $this->assertSame(0, Customer::withTrashed()->where('email', 'like', '%@contoh.test')->count());
        $this->assertSame(0, Reservation::where('special_request', 'like', $tanda)->count());
        $this->assertSame(0, Invoice::where('note', 'like', $tanda)->count());
        $this->assertSame(0, Payment::where('note', 'like', $tanda)->count());
        $this->assertSame(0, Institution::where('code', 'like', 'DMK-%')->count());
    }

    public function test_DK03_tanggal_acuan_untuk_menyiapkan_file_sql_sebelum_harinya(): void
    {
        $this->artisan('demo:kamis', ['--force' => true, '--tanggal' => '2026-11-19'])->expectsOutputToContain('Kamis, 19 Nov 2026 08.00')->assertExitCode(0);
        // Pembayaran "hari ini" tercatat pada tanggal acuan, bukan tanggal perintah dijalankan; jam kembali normal sesudahnya
        $this->assertTrue(Payment::where('status', 'success')->whereDate('paid_at', '2026-11-19')->exists());
        $this->assertFalse(Payment::where('note', 'like', '%'.DemoKamis::PENANDA.'%')->whereDate('paid_at', '2026-11-12')->exists());
        $this->assertSame('2026-11-12 10:00', now()->format('Y-m-d H:i'));

        $this->artisan('demo:kamis', ['--force' => true, '--tanggal' => '19-11-2026'])->expectsOutputToContain('Format --tanggal')->assertExitCode(1);
    }

    public function test_DK02_tanpa_force_meminta_konfirmasi(): void
    {
        $this->artisan('demo:kamis')->expectsConfirmation('Siapkan data demo Hari Kamis?', 'no')->expectsOutput('Dibatalkan.')->assertExitCode(0);
        $this->assertSame(0, Customer::where('email', 'like', '%@contoh.test')->count());
    }
}
