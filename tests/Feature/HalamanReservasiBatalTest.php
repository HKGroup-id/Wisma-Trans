<?php

namespace Tests\Feature;

use App\Livewire\Staf\Keuangan\Pembayaran;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\Setting;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Halaman status reservasi untuk status Dibatalkan, Ditolak, dan Tamu tidak datang. */
class HalamanReservasiBatalTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        Http::fake();
        config(['services.fonnte.token' => null]);
        Service::create(['code' => 'EXB01', 'name' => 'Extra Bed', 'description' => 'Kasur tambahan, maksimal 1 per kamar. Termasuk sarapan untuk 1 orang.',
            'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
    }

    /** Reservasi STD 20–22 Okt dengan extra bed, uang muka dibayar lewat BCA VA. */
    private function terkonfirmasi(string $hp = '081299110022'): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => $hp, 'email' => 'rizky@contoh.id']);
        $std = $this->tipe('STD')->id;
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'),
            [$std => 1], null, [$std => [['extra' => 1]]], [], [$std => [['dewasa' => 2, 'anak' => 0]]]);
        (new PembayaranMidtrans)->terapkan(['order_id' => 'WT-'.str_replace('-', '', $r->reservation_code).'-DP-AAAA', 'transaction_status' => 'settlement',
            'gross_amount' => (string) $r->dp_amount_required, 'payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bca', 'va_number' => '1']],
            'settlement_time' => '2026-10-06 10:05:00']);

        return $r->fresh();
    }

    private function batalkan(Reservation $r, string $alasan = 'Jadwal dinas berubah')
    {
        return $this->post(route('reservasi.batal', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'alasan' => $alasan]);
    }

    public function test_B01_dibatalkan_tamu_satu_kotak_status_tanpa_token_dan_alasan_tanpa_awalan(): void
    {
        $r = $this->terkonfirmasi();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);
        $kode = $r->token();
        $this->assertNotNull(TambahanKamar::teks($r->rooms->first()));
        Carbon::setTestNow('2026-10-07 09:30:00');
        $this->batalkan($r)->assertRedirect($r->urlStatus());

        $html = $this->followingRedirects()->get($r->urlStatus())->assertOk()
            ->assertSee('Reservasi dibatalkan')
            ->assertSee('Dibatalkan Rabu, 7 Okt 2026 pukul 09.30 WITA')
            ->assertSee('Jadwal dinas berubah')->assertDontSee('Dibatalkan tamu:')->assertDontSee('uang muka dikembalikan penuh (')->assertDontSee('kembali 50%')->assertDontSee('dikembalikan 50%')
            ->assertSee('Dibatalkan oleh')->assertSee('Anda')
            ->assertSee('Hubungi resepsionis: 0822-9222-4111')
            ->assertSee('Rincian reservasi yang dibatalkan')
            ->assertSee('Extra bed × 1')
            ->assertSee('data-total-semula', false)
            ->assertDontSee('Sudah dibayar')->assertDontSee('data-kode-akses', false)->assertDontSee('data-bagikan', false)
            ->assertDontSee('Unduh nota (PDF)')->assertDontSee('Pilih tanggal baru')->assertDontSee('Ya, batalkan')
            ->assertDontSee('Uang muka dibayar</dt><dd class="m-0 font-semibold">', false)
            ->getContent();
        // Token dan tombol layanan tidak tampil di mana pun, dan pesan flash hijau tidak ada
        $this->assertStringNotContainsString('data-layanan-tamu', $html);
        $this->assertStringNotContainsString($kode, $html);
        $this->assertStringNotContainsString('Reservasi dibatalkan. Uang muka', $html);

        // "Pesan lagi" ke halaman kamar dengan tanggal dan tamu yang sama
        $this->assertStringContainsString('href="'.e(route('kamar', ['masuk' => '2026-10-20', 'keluar' => '2026-10-22'])).'"', $html);

        // Total semula = biaya kamar + extra bed 2 malam × Rp100.000
        $total = $r->fresh()->rooms->first()->biaya() + 200000;
        $this->assertMatchesRegularExpression('/data-total-semula>.*?Rp'.preg_quote(number_format($total, 0, ',', '.'), '/').'</s', $html);
    }

    public function test_B02_dikembalikan_penuh_sebelum_batas_satu_baris_tanpa_tidak_dikembalikan(): void
    {
        $r = $this->terkonfirmasi();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);
        $dp = $r->dpDibayar();
        $this->batalkan($r);
        $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');

        $this->get($r->urlStatus())->assertOk()
            ->assertSee('Pengembalian uang muka')
            ->assertSee($rp($dp).' · BCA Virtual Account · 6 Okt 2026')
            ->assertSee('data-dp-kembali>'.$rp($dp).' (penuh)', false)
            ->assertDontSee('Tidak dikembalikan')->assertDontSee('data-dp-tidak', false)->assertDontSee('(50%)')->assertDontSee('dikembalikan 50%')
            // Dibayar lewat virtual account: tidak bisa di-refund Midtrans, tamu mengisi rekening tujuan
            ->assertSee('Isi rekening tujuan agar kami bisa mengembalikan dana')->assertSee('Kirim data rekening')
            ->assertDontSee('Resepsionis akan menghubungi Anda')
            ->assertSee('Unduh bukti pembatalan (PDF)');
        $refund = Payment::where('transaction_type', 'refund')->sole();
        $this->assertSame($dp, (float) $refund->amount);

        // Bukti pembatalan: nota yang sama bercap Dibatalkan dengan baris pengembalian penuh
        $nota = $r->fresh()->stayInvoice;
        $this->get(app(NotaPdf::class)->tautan($nota))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $pdf = app(NotaPdf::class)->html($nota);
        $this->assertStringContainsString('Dibatalkan', $pdf);
        $this->assertStringContainsString('Pengembalian uang muka', $pdf);
        $this->assertStringContainsString('Dikembalikan (penuh)', $pdf);
        $this->assertStringNotContainsString('Tidak dikembalikan', $pdf);
    }

    public function test_B02b_persentase_diubah_ke_50_teks_dan_nominal_mengikuti(): void
    {
        Setting::set('cancellation_refund_percent', '50');
        $r = $this->terkonfirmasi();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);
        $dp = $r->dpDibayar();
        $rp = fn ($n) => 'Rp'.number_format($n, 0, ',', '.');
        $this->assertSame('Batal paling lambat Senin, 19 Okt 2026 pukul 14.00 WITA: uang muka dikembalikan 50%. Setelah itu, atau bila tidak datang, uang muka tidak dikembalikan.',
            ReservasiService::teksBatas(CarbonImmutable::parse('2026-10-20')));
        $this->get($r->urlStatus())->assertOk()
            ->assertSee('Batal sampai Senin, 19 Okt 2026 pukul 14.00 WITA. Uang muka '.$rp($dp).' dikembalikan 50%.')
            ->assertSee('Dana yang dikembalikan '.$rp($dp / 2).'.');
        $this->batalkan($r);

        $this->get($r->urlStatus())->assertOk()
            ->assertSee('Dikembalikan (50%)')
            ->assertSeeInOrder(['data-dp-kembali', $rp($dp / 2)], false)
            ->assertSeeInOrder(['data-dp-tidak', $rp($dp - $dp / 2)], false);
        $this->assertSame($dp / 2, (float) Payment::where('transaction_type', 'refund')->sole()->amount);
        $this->assertStringContainsString('Dikembalikan (50%)', app(NotaPdf::class)->html($r->fresh()->stayInvoice));
    }

    public function test_B02c_kebijakan_100_persen_batas_dan_tidak_datang(): void
    {
        $this->assertSame(100, ReservasiService::persenPengembalian());
        $layanan = app(ReservasiService::class);

        // Batal tepat pada batas (H-1 pukul 14.00): penuh
        $a = $this->terkonfirmasi();
        Carbon::setTestNow('2026-10-19 14:00:00');
        $this->assertSame($a->dpDibayar(), $layanan->batalkan($a->fresh(), 'Batal', null));

        // Satu menit setelah batas: 0
        Carbon::setTestNow('2026-10-06 10:00:00');
        $b = $this->terkonfirmasi('081299110044');
        Carbon::setTestNow('2026-10-19 14:01:00');
        $this->assertSame(0.0, $layanan->pengembalian($b->fresh()));
        $this->assertSame(0.0, $layanan->batalkan($b->fresh(), 'Batal', null));

        // Tidak datang: 0, tanpa antrean pengembalian
        Carbon::setTestNow('2026-10-06 10:00:00');
        $c = $this->terkonfirmasi('081299110055');
        Carbon::setTestNow('2026-10-21 12:20:00');
        $layanan->tandaiTidakDatang();
        $this->assertSame('no_show', $c->fresh()->status);
        $this->assertSame(0, Payment::where('transaction_type', 'refund')->whereIn('invoice_id', $c->invoices()->select('id'))->count());
        $this->assertSame(1, Payment::where('transaction_type', 'refund')->count());

        // Teks halaman tidak lagi memuat 50%
        $this->get(route('kontak'))->assertOk()->assertDontSee('kembali 50%')->assertSee('uang muka dikembalikan penuh');
    }

    public function test_B03_status_sedang_diproses_menjadi_sudah_dikembalikan_setelah_refund_dicatat(): void
    {
        $r = $this->terkonfirmasi();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);
        $this->batalkan($r);
        $refund = Payment::where('transaction_type', 'refund')->where('status', 'pending')->sole();
        Carbon::setTestNow('2026-10-08 11:00:00');

        Livewire::actingAs($this->akun('manager'))->test(Pembayaran::class)
            ->call('mulai', $refund->id, 'selesaikan')->set('metodeRefund', 'bank_transfer')
            // Tamu belum mengisi rekening: Manager mencatat rekening tujuan di formulir
            ->set('bank', 'BCA')->set('nomorRekening', '1234567890')->set('namaRekening', 'Rizky Pratama')->set('catatan', 'REF-77')
            ->call('selesaikan')->assertHasNoErrors();

        $this->get($r->urlStatus())->assertOk()
            ->assertDontSee('Sedang diproses')
            ->assertSee('Sudah dikembalikan 8 Okt 2026')
            // Rekening dicatat Manager (PengembalianDana::simpanRekening): tujuan tersamar dari rekening itu
            ->assertSee('ke BCA ****7890 a.n. Rizky Pratama')
            ->assertDontSee('1234567890');
    }

    public function test_B04_batal_setelah_batas_tidak_ada_pengembalian(): void
    {
        $r = $this->terkonfirmasi();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);
        // Batas pengembalian: H-1 (19 Okt) pukul 14.00
        Carbon::setTestNow('2026-10-19 15:00:00');
        $this->batalkan($r);

        $this->get($r->urlStatus())->assertOk()
            ->assertSee('Dikembalikan (0%)')
            ->assertSee('Uang muka tidak dikembalikan karena dibatalkan setelah batas (Senin, 19 Okt 2026 pukul 14.00 WITA).')
            ->assertDontSee('Sedang diproses')
            ->assertSee('Jadwal dinas berubah')->assertDontSee('uang muka tidak dikembalikan karena lewat');
    }

    public function test_B05_batal_otomatis_tidak_datang_dan_ditolak(): void
    {
        // Batal otomatis: belum ada uang muka, tanpa kartu pengembalian dan tanpa bukti
        $tamu = Customer::create(['full_name' => 'Dian Permata', 'phone' => '081234567890']);
        $otomatis = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-21'), [$this->tipe('STD')->id => 1]);
        Carbon::setTestNow('2026-10-07 11:00:00');
        app(ReservasiService::class)->batalkanKedaluwarsa();
        $this->get($otomatis->fresh()->urlStatus())->assertOk()
            ->assertSee('Dibatalkan otomatis karena uang muka belum dibayar')->assertSee('Sistem')
            ->assertDontSee('Pengembalian uang muka')->assertDontSee('Unduh bukti pembatalan');

        // Tamu tidak datang: uang muka hangus
        Carbon::setTestNow('2026-10-06 10:00:00');
        $r = $this->terkonfirmasi();
        Carbon::setTestNow('2026-10-21 12:20:00');
        app(ReservasiService::class)->tandaiTidakDatang();
        $this->assertSame('no_show', $r->fresh()->status);
        $this->get($r->fresh()->urlStatus())->assertOk()
            ->assertSee('Tamu tidak datang')
            ->assertSee('Tamu tidak datang sampai Rabu, 21 Okt 2026 pukul 12.00 WITA')
            ->assertSee('Uang muka tidak dikembalikan karena tamu tidak datang.')
            ->assertDontSee('data-kode-akses', false);
    }
}
