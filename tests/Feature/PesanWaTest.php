<?php

namespace Tests\Feature;

use App\Models\BillingStatement;
use App\Models\Customer;
use App\Models\Facility;
use App\Models\Hall;
use App\Models\HallBooking;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\MaintenanceRequest;
use App\Models\MaintenanceSchedule;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\User;
use App\Services\Keuangan\PengingatPenagihan;
use App\Services\Keuangan\TagihanBulananService;
use App\Services\Maintenance\PengingatJadwalPerawatan;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Notifikasi\NotifikasiMaintenance;
use App\Services\Notifikasi\NotifikasiManager;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\ReservasiService;
use App\Support\PesanWa;
use App\Support\TeksWa;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Semua pesan WhatsApp bergaya seragam (App\Support\PesanWa): judul tebal berkode di baris pertama, tautan di baris
 * sendiri dengan label di atasnya, tanpa emoji dan tanpa bullet titik tengah, serta nama berisi * atau _ tidak merusak
 * format.
 */
class PesanWaTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const NAMA = 'R*chel_ Putri';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->siapkanSettingTagihan();
        Carbon::setTestNow('2026-11-06 15:00:00');
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Aturan bersama untuk setiap pesan; $judul: awal baris pertama, misalnya "*PESANAN LAUNDRY · LDR/". */
    private function assertSeragam(string $teks, string $judul): void
    {
        $baris = explode("\n", $teks);
        $this->assertStringStartsWith($judul, $baris[0], $teks);
        $this->assertMatchesRegularExpression('/^\*[A-Z ]+ · \S.*\*$/u', $baris[0], 'Judul tebal: jenis huruf besar dan kode');
        foreach ($baris as $i => $b) {
            if (str_contains($b, 'http')) {
                $this->assertMatchesRegularExpression('/^https?:\/\/\S+$/', $b, "Tautan di baris sendiri: {$b}");
                $this->assertStringEndsWith(':', $baris[$i - 1] ?? '', "Label di atas tautan: {$b}");

                continue;
            }
            $this->assertDoesNotMatchRegularExpression('/^\s*[•·∙]/u', $b, "Bullet titik tengah: {$b}");
            $this->assertSame(0, substr_count($b, '*') % 2, "Tanda tebal tidak berpasangan: {$b}");
            $this->assertSame(0, substr_count($b, '_') % 2, "Tanda miring tidak berpasangan: {$b}");
            // Judul bagian tebal selalu huruf besar
            if (preg_match('/^\*([^*]+)\*$/u', $b, $m) && $i > 0 && ! str_starts_with($m[1], 'MENDESAK')) {
                $this->assertSame(mb_strtoupper($m[1]), $m[1], "Judul bagian huruf besar: {$b}");
            }
        }
        $this->assertDoesNotMatchRegularExpression('/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}]/u', $teks, 'Tanpa emoji');
        $this->assertStringNotContainsString("\n\n\n", $teks);
        $this->assertStringNotContainsString('R*chel', $teks);
    }

    private function tamu(): Customer
    {
        return (new Customer(['full_name' => self::NAMA, 'phone' => '081299880011']))->forceFill(['id' => 991]);
    }

    private function laundry(string $status, string $mode = 'pay_now'): ServiceOrder
    {
        $item = (new ServiceOrderItem(['unit_price' => 10000, 'subtotal' => 32000, 'note' => 'Berat 3,2 kg']))
            ->setRelation('service', new Service(['category' => 'laundry']));
        $kamar = (new ReservationRoom)->setRelation('room', new Room(['room_number' => '205']));

        return (new ServiceOrder(['order_code' => 'LDR/2026/11/0003', 'status' => $status, 'payment_mode' => $mode,
            'order_type' => 'in_house', 'serving_type' => null]))->forceFill(['id' => 3, 'access_token' => 'tok', 'updated_at' => now()])
            ->setRelation('items', collect([$item]))->setRelation('invoice', null)->setRelation('customer', $this->tamu())
            ->setRelation('reservationRoom', $kamar);
    }

    private function aula(string $status, ?string $catatan = null): HallBooking
    {
        $nota = $status === 'confirmed' ? (new Invoice(['invoice_number' => 'INV/2026/11/0009']))->forceFill(['id' => 9]) : null;

        return (new HallBooking(['booking_code' => 'HB-0007', 'start_at' => '2026-11-14 18:00', 'end_at' => '2026-11-14 22:00',
            'participant_count' => 80, 'rental_price' => 2500000, 'purpose' => 'Syukuran *keluarga*', 'status' => $status, 'note' => $catatan]))
            ->forceFill(['id' => 7, 'created_at' => now()])
            ->setRelation('hall', new Hall(['name' => 'Aula Utama']))->setRelation('customer', $this->tamu())->setRelation('invoice', $nota);
    }

    public function test_PW01_contoh_laundry_ditimbang(): void
    {
        $teks = app(NotifikasiLayanan::class)->teksLaundry($this->laundry('in_progress', 'charge_to_room'));

        $this->assertSame("*PESANAN LAUNDRY · LDR/2026/11/0003*\n"
            .'Halo '.TeksWa::aman('R*chel_').", cucian Anda sudah ditimbang.\n\n"
            ."*RINCIAN*\nBerat: 3,2 kg\nTagihan: Rp32.000 (ditagihkan ke kamar 205)\nPerkiraan selesai: Sab, 7 Nov 2026 pukul 15.00 WITA\n\n"
            ."Pantau pesanan:\n".route('laundry.status', ['kode' => 'LDR-2026-11-0003', 't' => 'tok'])."\n\n"
            .'Ada pertanyaan? Hubungi resepsionis 0822-9222-4111.', $teks);
    }

    public function test_PW02_pesan_tamu_layanan_dan_aula(): void
    {
        $l = app(NotifikasiLayanan::class);
        foreach (['pending', 'in_progress', 'ready', 'cancelled'] as $status) {
            $this->assertSeragam($l->teksLaundry($this->laundry($status)), '*PESANAN LAUNDRY · LDR/2026/11/0003*');
        }

        $makanan = $this->laundry('ready')->forceFill(['order_code' => 'ORD/2026/11/0004', 'serving_type' => 'take_away', 'order_type' => 'outside_guest',
            'order_date' => '2026-11-06 18:30']);
        $makanan->setRelation('items', collect([(new ServiceOrderItem)->setRelation('service', new Service(['category' => 'fnb']))]));
        $this->assertSeragam($l->teksMakanan($makanan), '*PESANAN MAKANAN · ORD/2026/11/0004*');
        $terjadwal = $l->teksTerjadwal($makanan->setRelation('reservationRoom', null));
        $this->assertSeragam($terjadwal, '*PESANAN TERJADWAL · ORD/2026/11/0004*');
        $this->assertStringContainsString("Disiapkan: Jum, 6 Nov 2026 pukul 18.30 WITA\nPenyajian: Ambil di tempat", $terjadwal);

        foreach (['pending', 'confirmed', 'cancelled', 'completed'] as $status) {
            $this->assertSeragam($l->teksAula($this->aula($status)), '*SEWA AULA · HB-0007*');
        }
        $tolak = $l->teksAula($this->aula('rejected', 'Ditolak: Aula *dipakai* _renovasi'));
        $this->assertSeragam($tolak, '*SEWA AULA · HB-0007*');
        $this->assertStringContainsString("*ALASAN*\n".TeksWa::aman('Aula *dipakai* _renovasi'), $tolak);
        $this->assertStringContainsString('Keperluan: '.TeksWa::aman('Syukuran *keluarga*'), $tolak);
        $this->assertSeragam($l->teksAulaBelumLunas($this->aula('cancelled')), '*SEWA AULA DIBATALKAN · HB-0007*');
    }

    public function test_PW03_pesan_internal_staf_tanpa_sapaan(): void
    {
        $m = app(NotifikasiManager::class);
        $aula = $m->teksPengajuanAula($this->aula('pending'));
        $this->assertSeragam($aula, '*PENGAJUAN AULA BARU · HB-0007*');
        $this->assertStringContainsString("\n\nTinjau:\n".route('staf.aula-pemesanan'), $aula);

        // Pengajuan instansi dari situs; nama pemohon berisi tanda format (mis. diubah staf di data pelanggan)
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), ['instansi' => 'Dinas PU', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006',
            'masuk' => '2026-11-12', 'keluar' => '2026-11-14', 'jumlah' => 2, 'peserta' => 4, 'catatan' => 'Mohon _lantai bawah_'])->assertRedirect();
        $r = Reservation::sole();
        $r->customer->update(['full_name' => self::NAMA]);
        $r = $r->fresh();
        $this->assertSeragam($m->teksPengajuanInstansi($r), '*PENGAJUAN INSTANSI BARU · RSV-0001*');

        $refund = (new Payment(['amount' => 180000, 'refund_bank_name' => 'BCA', 'refund_account_number' => '1234567890', 'refund_account_name' => 'R*chel_ Putri']))->forceFill(['id' => 5]);
        $this->assertSeragam($m->teksPengembalianSiap($r, $refund), '*PENGEMBALIAN DANA · RSV-0001*');

        // Laporan kerusakan untuk Manager dan Front Office
        $kamar = new Room(['room_number' => '204']);
        $tamu = (new ReservationRoom(['status' => 'checked_in', 'check_in_date' => '2026-11-05', 'check_out_date' => '2026-11-08']))
            ->setRelation('reservation', (new Reservation(['reservation_code' => 'RSV-0012']))->setRelation('customer', $this->tamu()));
        $laporan = (new MaintenanceRequest(['request_code' => 'MNT-0001', 'priority' => 'high', 'blocks_room' => true, 'status' => 'reported',
            'maintenance_type' => 'corrective', 'damage_description' => 'AC *mati* total', 'reported_at' => now()]))
            ->setRelation('reporter', new User(['name' => 'Rahmat_ Hidayat']))->setRelation('unit', null)->setRelation('room', $kamar)->setRelation('schedule', null);
        $n = app(NotifikasiMaintenance::class);
        $this->assertSeragam($n->teksManager($laporan, true, $tamu), '*LAPORAN KERUSAKAN · MNT-0001*');
        $fo = $n->teksFrontOffice($laporan, $kamar, $tamu);
        $this->assertSeragam($fo, '*PINDAHKAN TAMU · MNT-0001*');
        $this->assertStringContainsString('Keadaan: sedang menginap sampai Min, 8 Nov 2026', $fo);

        // Pengingat perawatan rutin: daftar "- ", bukan bullet titik tengah
        $jadwal = collect([
            (new MaintenanceSchedule(['area_label' => 'Lantai 2', 'next_due_date' => '2026-10-21', 'vendor_name' => 'CV *Sejuk*', 'is_active' => true]))
                ->setRelation('facility', new Facility(['name' => 'AC'])),
            (new MaintenanceSchedule(['area_label' => 'Aula', 'next_due_date' => '2026-11-09', 'is_active' => true]))
                ->setRelation('facility', new Facility(['name' => 'Genset'])),
        ]);
        $ingat = app(PengingatJadwalPerawatan::class)->teks($jadwal);
        $this->assertSeragam($ingat, '*PENGINGAT PERAWATAN RUTIN · Jum, 6 Nov 2026*');
        $this->assertStringContainsString("*TERLAMBAT DIRAWAT*\n- AC Lantai 2: Rab, 21 Okt 2026, terlambat 16 hari (CV ".TeksWa::aman('*Sejuk*').')', $ingat);
        $this->assertStringContainsString('- Genset Aula: Sen, 9 Nov 2026, 3 hari lagi', $ingat);
    }

    public function test_PW04_pesan_penagihan_instansi(): void
    {
        $i = Institution::create(['name' => 'Dinas *PU*', 'address' => 'Jl. Poros Malili', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $pic = Customer::create(['full_name' => self::NAMA, 'phone' => '081345000001', 'institution_id' => $i->id]);
        $i->update(['primary_contact_id' => $pic->id]);
        $nota = (new Invoice(['invoice_number' => 'INV/2026/10/0001', 'total_amount' => 400000, 'paid_amount' => 0, 'due_date' => '2026-11-01']))
            ->forceFill(['id' => 1])->setRelation('institution', $i->fresh('primaryContact'));
        $teks = app(PengingatPenagihan::class)->teks($nota);
        $this->assertSeragam($teks, '*PENGINGAT TAGIHAN · INV/2026/10/0001*');
        $this->assertStringContainsString('Halo '.TeksWa::aman('R*chel_').', kami mengingatkan tagihan Wisma Trans atas nama '.TeksWa::aman('Dinas *PU*'), $teks);
        $this->assertStringContainsString("Sisa tagihan: Rp400.000\nJatuh tempo: Min, 1 Nov 2026", $teks);
        $this->assertStringEndsWith("\n\nAda pertanyaan? Hubungi resepsionis 0822-9222-4111.", $teks);

        $s = (new BillingStatement(['statement_number' => 'BS/2026/10/0001', 'period_start' => '2026-09-26', 'period_end' => '2026-10-25',
            'total_amount' => 1250000, 'due_date' => '2026-11-09']))->forceFill(['id' => 1])->setRelation('institution', $i->fresh('primaryContact'));
        $bulanan = app(TagihanBulananService::class)->teksKirim($s);
        $this->assertSeragam($bulanan, '*TAGIHAN BULANAN · BS/2026/10/0001*');
        $this->assertStringContainsString("*PEMBAYARAN*\nTransfer ke: Bank BRI 0123-01-000456-30-1 a.n. Wisma Trans Malili\nBerita transfer: BS/2026/10/0001", $bulanan);

        // Email memakai baris yang sama: judul Markdown, tanpa sapaan WhatsApp dan tanpa tautan
        $email = PesanWa::barisEmail($teks);
        $this->assertSame('**PENGINGAT TAGIHAN · INV/2026/10/0001**', $email[0]);
        $this->assertStringStartsWith('Kami mengingatkan tagihan Wisma Trans', $email[1]);
        $this->assertFalse(collect($email)->contains(fn ($b) => str_contains($b, 'http') || $b === 'Rincian tagihan:'));
    }

    public function test_PW05_selamat_datang_dan_tautan_layanan(): void
    {
        $fo = $this->akun('fo');
        $r = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => self::NAMA, 'phone' => '081322006677']),
            CarbonImmutable::parse('2026-11-06'), CarbonImmutable::parse('2026-11-08'), [$this->kamar('104')->id], $fo);
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        app(ReservasiService::class)->checkIn($r, [], false, null, $fo);
        $r = $r->fresh();

        $notif = app(NotifikasiReservasi::class);
        $datang = $notif->teksSelamatDatang($r);
        $this->assertSeragam($datang, "*SELAMAT DATANG · {$r->reservation_code}*");
        $this->assertStringContainsString("*MENGINAP*\nKamar: 104\nCheck-out: Min, 8 Nov 2026, paling lambat pukul 12.00 WITA", $datang);
        $this->assertStringContainsString("Halaman reservasi:\n{$r->urlStatus()}\n\nPesan makanan:\n{$r->urlPesanMakanan()}\n\nPesan laundry:\n{$r->urlPesanLaundry()}", $datang);
        $this->assertStringNotContainsString('KODE KAMAR', $datang);
        $this->assertSeragam($notif->teksTautanLayanan($r), "*SELAMAT DATANG · {$r->reservation_code}*");
        $this->assertSeragam($notif->teksReservasiLangsung($r), '*RESERVASI TERKONFIRMASI · '.$r->reservation_code.'*');
    }
}
