<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Service;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\AksesReservasi;
use App\Services\Reservasi\PesanBagikan;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Pesan WhatsApp reservasi (menunggu uang muka dan uang muka diterima) dan tautan layanan bertoken reservasi.
 */
class PesanWhatsappReservasiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        Mail::fake();
        Http::fake();
        config(['services.fonnte.token' => null]);
        Service::create(['code' => 'EXB01', 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        Service::create(['code' => 'SRP01', 'name' => 'Sarapan Tambahan', 'category' => 'fnb', 'menu_group' => 'Paket', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 80000, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Dua Standard 20–22 Okt 2026: Twin Single 3 dewasa (extra bed dan 1 sarapan tambahan) dan Double 2 dewasa. */
    private function reservasi(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);
        $std = $this->tipe('STD')->id;

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$std => 2], null,
            [$std => [['extra' => 1, 'sarapan' => 1], ['extra' => 0, 'sarapan' => 0]]], [$std => ['twin_single', 'double']],
            [$std => [['dewasa' => 3, 'anak' => 0], ['dewasa' => 2, 'anak' => 0]]]);
    }

    private function bayar(Reservation $r): Reservation
    {
        (new PembayaranMidtrans)->terapkan(['order_id' => $r->awalanMidtrans().'-AAAA', 'transaction_status' => 'settlement', 'payment_type' => 'qris',
            'gross_amount' => (string) $r->dp_amount_required, 'settlement_time' => '2026-10-06 10:05:00']);

        return $r->fresh();
    }

    private function rp(float $n): string
    {
        return 'Rp'.number_format($n, 0, ',', '.');
    }

    /** Baris kamar: "- Kamar 101 · Standard Room · Twin Single" dan baris tamu berindentasi. */
    private function kamar(Reservation $r): string
    {
        [$a, $b] = $r->rooms()->with('room')->orderBy('id')->get()->all();

        return "*KAMAR (2)*\n- Kamar {$a->room->room_number} · Standard Room · Twin Single\n  3 dewasa · extra bed · sarapan untuk 3 orang\n"
            ."- Kamar {$b->room->room_number} · Standard Room · Double Bed\n  2 dewasa · sarapan untuk 2 orang";
    }

    public function test_WA01_menunggu_uang_muka(): void
    {
        $r = $this->reservasi();
        $total = (float) $r->stayInvoice->total_amount;
        $dp = (float) $r->dp_amount_required;
        $teks = app(NotifikasiReservasi::class)->teksDibuat($r);

        $harap = implode("\n", [
            "Halo Rizky, reservasi *{$r->reservation_code}* sudah kami terima.",
            '',
            '*SELESAIKAN PEMBAYARAN UANG MUKA*',
            'Uang muka 50%: *'.$this->rp($dp).'*',
            'Bayar sebelum *Rabu, 7 Okt 2026 pukul 10.00 WITA*',
            'Bila lewat batas, reservasi dibatalkan otomatis.',
            '',
            'Bayar di sini:',
            $r->urlStatus(),
            '',
            '*MENGINAP*',
            'Selasa, 20 Okt 2026 – Kamis, 22 Okt 2026 (2 malam)',
            'Check-in 14.00 · Check-out 12.00 WITA',
            'Batas kedatangan: Rabu, 21 Oktober 2026 pukul 12.00 WITA. Reservasi otomatis batal bila belum check-in sampai waktu tersebut.',
            '',
            $this->kamar($r),
            '',
            '*PEMBAYARAN*',
            'Total menginap: '.$this->rp($total),
            'Uang muka: '.$this->rp($dp),
            'Sisa di resepsionis: '.$this->rp($total - $dp),
            '',
            "Kode *{$r->reservation_code}*",
            'Token untuk cek pesanan dan memesan layanan dikirim setelah reservasi terkonfirmasi.',
        ]);
        $this->assertSame($harap, $teks);
        foreach (['•', '→', 'Early check-in', 'KODE KAMAR'] as $s) {
            $this->assertStringNotContainsString($s, $teks, $s);
        }
    }

    public function test_WA02_uang_muka_diterima_dan_ubah_batal_sebelum_dan_sesudah_batas(): void
    {
        $r = $this->bayar($this->reservasi());
        $this->assertSame('confirmed', $r->status);
        $nota = $r->stayInvoice;
        $teks = app(NotifikasiReservasi::class)->teksUangMukaDiterima($r);

        $dp = $this->rp($r->dpDibayar());
        foreach ([
            "Halo Rizky, uang muka *{$dp}* sudah kami terima. Reservasi *{$r->reservation_code}* *terkonfirmasi*.\n\n*MENGINAP*",
            "*MENGINAP*\nSelasa, 20 Okt 2026 – Kamis, 22 Okt 2026 (2 malam)\nCheck-in 14.00 · Check-out 12.00 WITA",
            $this->kamar($r),
            "*PEMBAYARAN*\nTotal menginap: ".$this->rp($nota->total_amount)."\nUang muka (QRIS, 6 Okt 10.05 WITA): -{$dp}\n*Sisa di resepsionis: ".$this->rp($nota->sisa()).'*',
            "*UBAH ATAU BATAL*\nUbah tanggal atau batalkan gratis sampai Senin, 19 Okt 2026 pukul 14.00 WITA (uang muka dikembalikan 100%).",
            "Kelola reservasi dan unduh nota:\n{$r->urlStatus()}\nBuka tautan ini untuk menampilkan QR reservasi Anda.\nNota tersedia di halaman Kelola reservasi dan terlampir di email.",
            'Ada pertanyaan? Hubungi resepsionis 0822-9222-4111.',
        ] as $s) {
            $this->assertStringContainsString($s, $teks, $s);
        }
        // Setelah uang muka lunas: kode dan token untuk Cek pesanan dan memesan layanan
        $this->assertStringContainsString("Kode *{$r->reservation_code}* · Token *{$r->token()}*\nPakai kode dan token ini di menu Cek pesanan, serta untuk memesan makanan dan laundry. Jangan bagikan token kepada orang lain.", $teks);
        // Tanpa status ganda, early check-in, tautan nota PDF panjang, bullet titik tengah, atau kode kamar
        foreach (['Status:', 'Early check-in', '(PDF)', 'signature=', $nota->invoice_number, '•', 'KODE KAMAR'] as $s) {
            $this->assertStringNotContainsString($s, $teks, $s);
        }

        Carbon::setTestNow('2026-10-19 14:01:00');
        $this->assertStringContainsString("*UBAH ATAU BATAL*\nBatas pembatalan gratis (Senin, 19 Okt 2026 pukul 14.00 WITA) sudah lewat. Bila dibatalkan atau tidak datang, uang muka hangus.",
            app(NotifikasiReservasi::class)->teksUangMukaDiterima($r));
    }

    public function test_WA03_bagikan_tanpa_harga_pembayaran_token_dan_batas(): void
    {
        $r = $this->bayar($this->reservasi());
        $wa = PesanBagikan::susun($r, 'https://contoh.test/lihat')['wa'];

        $this->assertStringStartsWith("*WISMA TRANS · RESERVASI TERKONFIRMASI*\nKode reservasi: *{$r->reservation_code}*", $wa);
        $this->assertStringContainsString($this->kamar($r), $wa);
        // Terkonfirmasi, belum check-in: tanpa kode kamar
        foreach (['PEMBAYARAN', 'Rp', $r->token(), 'UBAH ATAU BATAL', 'Status:', '•', 'KODE KAMAR'] as $s) {
            $this->assertStringNotContainsString($s, $wa, $s);
        }
    }

    public function test_WA04_tautan_layanan_satu_pola_dengan_token_reservasi(): void
    {
        $r = $this->bayar($this->reservasi());

        // Resto dan Laundry: /resto?reservasi={kode}&t={token} dan /laundry/pesan?reservasi={kode}&t={token}
        $this->assertSame(route('menu', ['reservasi' => $r->reservation_code, 't' => $r->access_token]), $r->urlPesanMakanan());
        $this->assertSame(route('laundry.pesan', ['reservasi' => $r->reservation_code, 't' => $r->access_token]), $r->urlPesanLaundry());
        // Tanpa token: dicocokkan lewat akun pemilik
        $this->assertSame(route('menu', ['reservasi' => $r->reservation_code]), $r->urlPesanMakanan(false));
        // Terkonfirmasi: tautan Resto untuk WhatsApp/email; menunggu uang muka atau selesai: tidak ada
        $this->assertSame($r->urlPesanMakanan(), $r->urlResto());
        $r->status = 'pending_payment';
        $this->assertNull($r->urlResto());
        $r->status = 'checked_out';
        $this->assertNull($r->urlResto());

        // Token salah tidak membuka Resto
        $this->get(route('menu', ['reservasi' => $r->reservation_code, 't' => 'SALAH123']))->assertOk()
            ->assertSee(AksesReservasi::TOKEN_SALAH)->assertDontSee('data-banner-prapesan', false);
        $this->assertNull(session(AksesReservasi::SESI));
        $this->get($r->fresh()->urlPesanMakanan())->assertOk()->assertSee('data-banner-prapesan', false);
        $this->assertSame($r->id, session(AksesReservasi::SESI));
    }
}
