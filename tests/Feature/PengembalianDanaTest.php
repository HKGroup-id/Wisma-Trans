<?php

namespace Tests\Feature;

use App\Livewire\Staf\Keuangan\Pembayaran;
use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Setting;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PengembalianDana;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Pengembalian uang muka: otomatis lewat Midtrans (Transaction::refund) untuk kartu, e-wallet, QRIS, dan paylater;
 * rekening tujuan dari tamu untuk metode lain. Midtrans tidak pernah dipanggil sungguhan.
 */
class PengembalianDanaTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private PembayaranMidtrans $midtrans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.midtrans.server_key' => 'uji-server', 'services.midtrans.client_key' => 'uji-client', 'services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->midtrans = new class extends PembayaranMidtrans
        {
            public array $refund = [];

            public bool $gagal = false;

            protected function refundDiMidtrans(string $idMidtrans, array $parameter): array
            {
                $this->refund[] = ['order_id' => $idMidtrans] + $parameter;
                if ($this->gagal) {
                    throw new RuntimeException('Midtrans API is returning API error. HTTP status code: 412');
                }

                return ['status_code' => '200', 'status_message' => 'Success, refund request is approved', 'order_id' => $idMidtrans,
                    'refund_amount' => (string) $parameter['amount'], 'refund_key' => $parameter['refund_key']];
            }

            protected function akhiriDiMidtrans(string $idMidtrans): void {}
        };
        $this->app->instance(PembayaranMidtrans::class, $this->midtrans);
    }

    /** Reservasi STD 20–22 Okt, uang muka dibayar lewat Midtrans dengan $status (payment_type dan lainnya). */
    private function dibayar(array $status, string $hp = '081299110022', string $keluar = '2026-10-22'): Reservation
    {
        $tamu = Customer::firstOrCreate(['phone' => $hp], ['full_name' => 'Rizky Pratama', 'email' => 'rizky@contoh.id']);
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse($keluar), [$this->tipe('STD')->id => 1]);
        $this->midtrans->terapkan($status + ['order_id' => $r->awalanMidtrans().'-AAAA', 'transaction_status' => 'settlement',
            'gross_amount' => (string) $r->dp_amount_required, 'settlement_time' => '2026-10-06 10:05:00']);

        return $r->fresh();
    }

    /** Pemesan lewat token yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp). */
    private function batalkan(Reservation $r)
    {
        $this->konfirmasiHp($r);

        return $this->post(route('reservasi.batal', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'alasan' => 'Jadwal berubah']);
    }

    private function kirimRekening(Reservation $r, array $isi)
    {
        $this->konfirmasiHp($r);

        return $this->post(route('reservasi.rekening', ['kode' => $r->reservation_code]), $isi + ['t' => $r->access_token]);
    }

    public function test_RF01_kartu_gopay_dan_qris_dikembalikan_otomatis(): void
    {
        foreach ([
            ['payment_type' => 'credit_card', 'transaction_status' => 'capture', 'fraud_status' => 'accept', 'card_type' => 'credit'],
            ['payment_type' => 'gopay'],
            ['payment_type' => 'qris'],
        ] as $i => $st) {
            $r = $this->dibayar($st, '08129911002'.$i);
            // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
            $this->konfirmasiHp($r);
            $dp = $r->dpDibayar();
            $asal = Payment::where('midtrans_order_id', $r->awalanMidtrans().'-AAAA')->sole();
            Carbon::setTestNow('2026-10-07 09:00:00');
            $this->batalkan($r)->assertRedirect($r->urlStatus());

            $panggil = end($this->midtrans->refund);
            $this->assertSame([$asal->midtrans_order_id, (int) $dp, 'Pembatalan reservasi '.$r->reservation_code],
                [$panggil['order_id'], $panggil['amount'], $panggil['reason']]);
            $this->assertStringStartsWith('RF-'.$asal->payment_code.'-', $panggil['refund_key']);

            $refund = Payment::where('transaction_type', 'refund')->whereIn('invoice_id', $r->invoices()->select('id'))->sole();
            $this->assertSame(['success', $asal->method, 'online', $dp], [$refund->status, $refund->method, $refund->channel, (float) $refund->amount]);
            $this->assertSame($asal->midtrans_order_id, json_decode($refund->gateway_response, true)['order_id']);
            $this->assertSame(0.0, (float) $r->fresh()->stayInvoice->paid_amount);
            $label = $asal->labelMetode();
            $this->get($r->urlStatus())->assertOk()
                ->assertSee('Sudah dikembalikan 7 Okt 2026')
                ->assertSee("Dikembalikan ke {$label} pada 7 Okt 2026. Dana masuk sesuai waktu proses bank atau penyedia {$label}.")
                ->assertDontSee('Kirim data rekening')->assertDontSee('Resepsionis akan menghubungi Anda');
            Carbon::setTestNow('2026-10-06 10:00:00');
        }
        $this->assertCount(3, $this->midtrans->refund);
        $this->assertSame(['Kartu kredit', 'GoPay', 'QRIS'], Payment::where('transaction_type', 'refund')->orderBy('id')->get()->map->labelMetode()->all());
        // Antrean Keuangan kosong
        $this->assertSame(0, Payment::where('transaction_type', 'refund')->where('status', 'pending')->count());
    }

    public function test_RF02_shopeepay_sebagian_tidak_memanggil_refund_dan_masuk_alur_rekening(): void
    {
        Setting::set('cancellation_refund_percent', '50');
        $r = $this->dibayar(['payment_type' => 'shopeepay']);
        $this->batalkan($r);

        $this->assertSame([], $this->midtrans->refund);
        $this->assertSame((float) round($r->dpDibayar() / 2), (float) Payment::where('transaction_type', 'refund')->where('status', 'pending')->sole()->amount);
        $this->get($r->urlStatus())->assertOk()->assertSee('Isi rekening tujuan agar kami bisa mengembalikan dana')->assertSee('Kirim data rekening');

        // ShopeePay penuh: dikembalikan otomatis
        Setting::set('cancellation_refund_percent', '100');
        $penuh = $this->dibayar(['payment_type' => 'shopeepay'], '081299110077');
        $this->batalkan($penuh);
        $this->assertCount(1, $this->midtrans->refund);
        $this->assertSame((int) $penuh->dpDibayar(), $this->midtrans->refund[0]['amount']);
    }

    public function test_RF03_refund_gagal_masuk_antrean_dan_bisa_dicoba_lagi(): void
    {
        $this->midtrans->gagal = true;
        $r = $this->dibayar(['payment_type' => 'gopay']);
        $this->batalkan($r);

        $refund = Payment::where('transaction_type', 'refund')->sole();
        $this->assertSame('pending', $refund->status);
        $this->assertTrue(PengembalianDana::gagalOtomatis($refund));
        $this->get($r->urlStatus())->assertOk()->assertSee('Sedang diproses')->assertDontSee('Kirim data rekening')->assertDontSee('Isi rekening tujuan');

        $layar = Livewire::actingAs($this->akun('manager'))->test(Pembayaran::class)->set('tab', 'refund')
            ->assertSee('Midtrans gagal')->assertSee('Coba refund lagi');
        // Masih gagal: pesan tampil, tetap di antrean
        $layar->call('cobaLagi', $refund->id)->assertHasErrors('refund')->assertSee('Midtrans menolak pengembalian ini lagi.');
        $this->assertSame('pending', $refund->fresh()->status);

        $this->midtrans->gagal = false;
        $layar->call('cobaLagi', $refund->id)->assertHasNoErrors()->assertSee('Tidak ada dana yang perlu dikembalikan.');
        $refund->refresh();
        $this->assertSame(['success', 'qris', $this->akun('manager')->id], [$refund->status, $refund->method, (int) $refund->received_by]);
        $this->assertTrue(PengembalianDana::otomatis($refund));
        $this->assertCount(3, $this->midtrans->refund);
        $this->get($r->urlStatus())->assertOk()->assertSee('Dikembalikan ke GoPay pada 6 Okt 2026.');
    }

    public function test_RF04_virtual_account_rekening_tersamar_lalu_staf_menandai_sudah_ditransfer(): void
    {
        $r = $this->dibayar(['payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bca', 'va_number' => '1']]]);
        $this->batalkan($r);
        $this->assertSame([], $this->midtrans->refund);
        $this->get($r->urlStatus())->assertOk()->assertSee('Rekening tujuan pengembalian')->assertSee('Isi rekening tujuan agar kami bisa mengembalikan dana')
            // Dropdown bank berlogo dengan pencarian; nilainya lewat input tersembunyi "bank"
            ->assertSee('data-pilih-bank', false)->assertSee('<input type="hidden" name="bank"', false)->assertSee('placeholder="Cari nama bank"', false)
            ->assertSee('Bank Rakyat Indonesia')->assertSee('bri_va.svg', false);

        $this->akun('manager')->update(['phone' => '081200000002']);
        $this->akun('fo')->update(['phone' => '081200000003']);
        $this->kirimRekening($r, ['bank' => 'BCA', 'nomor_rekening' => '1234 5678-904321', 'nama_rekening' => 'Rizky Pratama'])->assertRedirect($r->urlStatus());
        $refund = Payment::where('transaction_type', 'refund')->sole();
        $this->assertSame(['bank' => 'BCA', 'nomor' => '12345678904321', 'nama' => 'Rizky Pratama', 'samar' => '****4321'], PengembalianDana::rekening($refund));
        $this->assertSame('RSV-0001', Reservation::find($r->id)->reservation_code);

        // Halaman tamu: hanya 4 angka terakhir
        $html = $this->get($r->urlStatus())->assertOk()->assertSee('Sedang diproses')
            ->assertSee('Data rekening diterima. Dana dikirim ke BCA ****4321 a.n. Rizky Pratama.')->assertSee('Ubah rekening')->getContent();
        $this->assertStringNotContainsString('12345678904321', $html);

        // Hanya Manager yang diberi tahu (pengembalian dana diproses Manager)
        $pesan = "*PENGEMBALIAN DANA · RSV-0001*\nTamu sudah mengisi rekening tujuan. Pengembalian dana siap ditransfer.\n\n"
            ."*RINCIAN*\nJumlah: Rp".number_format($refund->amount, 0, ',', '.')."\nTujuan: BCA ****4321 a.n. Rizky Pratama";
        Http::assertSent(fn (Request $q) => $q['target'] === $this->akun('manager')->phone && str_starts_with($q['message'], $pesan));
        Http::assertNotSent(fn (Request $q) => $q['target'] === $this->akun('fo')->phone);

        // Tamu mengubah rekening selama belum dikembalikan
        $this->kirimRekening($r, ['bank' => 'Bank Jago', 'nomor_rekening' => '9988776655', 'nama_rekening' => 'Rizky Pratama'])->assertRedirect();
        $this->assertSame('Bank Jago', PengembalianDana::rekening($refund->fresh())['bank']);
        // Rekening disimpan di kolom refund_*, tidak lagi di catatan
        $this->assertSame(['Bank Jago', '9988776655', 'Rizky Pratama'], [$refund->fresh()->refund_bank_name, $refund->fresh()->refund_account_number, $refund->fresh()->refund_account_name]);
        $this->assertStringNotContainsString('Rekening tujuan:', (string) $refund->fresh()->note);

        // Manager (sehari kemudian): rekening lengkap untuk ditransfer (Front Office tetap tersamar); tanggal transfer tidak boleh setelah hari ini
        Carbon::setTestNow('2026-10-08 09:00:00');
        $layar = Livewire::actingAs($this->akun('manager'))->test(Pembayaran::class)->set('tab', 'refund')
            ->assertSee('Transfer manual')->assertSee('9988776655')->assertSee('Tandai sudah ditransfer');
        Livewire::actingAs($this->akun('fo'))->test(Pembayaran::class)->set('tab', 'refund')->assertSee('Bank Jago ****6655')->assertDontSee('9988776655');
        $this->actingAs($this->akun('manager'));
        $layar->call('mulai', $refund->id, 'selesai')->assertSee('Bank Jago 9988776655')->assertSet('metodeRefund', 'bank_transfer')
            ->set('tanggalTransfer', '2026-10-09')->call('selesaikan')->assertHasErrors(['tanggalTransfer' => 'before_or_equal'])
            ->set('tanggalTransfer', '2026-10-07')->set('catatan', 'REF123456')->call('selesaikan')->assertHasNoErrors();

        $refund->refresh();
        $this->assertSame(['success', 'bank_transfer', '2026-10-07'], [$refund->status, $refund->method, $refund->paid_at->toDateString()]);
        $this->get($r->urlStatus())->assertOk()->assertSee('Sudah dikembalikan 7 Okt 2026')->assertSee('ke Bank Jago ****6655 a.n. Rizky Pratama')
            ->assertDontSee('Kirim data rekening');
        Http::assertSent(fn (Request $q) => $q['target'] === '081299110022' && str_contains($q['message'], 'pengembalian dana reservasi Anda sudah kami transfer.')
            && str_contains($q['message'], "Tujuan: Bank Jago ****6655 a.n. Rizky Pratama\nTanggal: Rab, 7 Okt 2026\nNomor bukti transfer: REF123456"));

        // Sudah dikembalikan: rekening tidak bisa diubah lagi
        $this->kirimRekening($r, ['bank' => 'BCA', 'nomor_rekening' => '1234567890', 'nama_rekening' => 'Rizky Pratama'])
            ->assertSessionHas('error', 'Pengembalian dana ini sudah diproses.');
    }

    public function test_RF04b_setiap_bank_di_daftar_punya_logo(): void
    {
        $daftar = PengembalianDana::daftarBank();
        $this->assertCount(count(PengembalianDana::BANK), $daftar);
        foreach ($daftar as $b) {
            $this->assertNotNull($b['logo'], $b['kode']);
            $this->assertFileExists(public_path(parse_url($b['logo'], PHP_URL_PATH)), $b['kode']);
        }
    }

    public function test_RF05_validasi_rekening(): void
    {
        $r = $this->dibayar(['payment_type' => 'echannel']);
        $this->batalkan($r);

        $this->kirimRekening($r, [])->assertSessionHasErrors([
            'bank' => 'Pilih bank tujuan.', 'nomor_rekening' => 'Isi nomor rekening.', 'nama_rekening' => 'Isi nama pemilik rekening.',
        ]);
        foreach (['12345', '123456789012345678901', '12ab5678'] as $nomor) {
            $this->kirimRekening($r, ['bank' => 'BNI', 'nomor_rekening' => $nomor, 'nama_rekening' => 'Rizky Pratama'])
                ->assertSessionHasErrors(['nomor_rekening' => 'Nomor rekening hanya angka, 6–20 digit.']);
        }
        $this->kirimRekening($r, ['bank' => 'Bank Antah', 'nomor_rekening' => '1234567890', 'nama_rekening' => 'Rizky'])->assertSessionHasErrors(['bank' => 'Pilih bank tujuan.']);
        // Opsi "Lainnya" sudah tidak ada: hanya bank di daftar yang diterima
        $this->kirimRekening($r, ['bank' => 'Lainnya', 'bank_lain' => 'Bank Mega', 'nomor_rekening' => '1234567890', 'nama_rekening' => 'Rizky'])->assertSessionHasErrors(['bank' => 'Pilih bank tujuan.']);
        $this->kirimRekening($r, ['bank' => 'BNI', 'nomor_rekening' => '1234567890', 'nama_rekening' => 'R1zky'])->assertSessionHasErrors(['nama_rekening' => 'Nama hanya boleh berisi huruf.']);
        // Tanpa token: tidak ditemukan
        $this->post(route('reservasi.rekening', ['kode' => $r->reservation_code]), ['bank' => 'BNI', 'nomor_rekening' => '1234567890', 'nama_rekening' => 'Rizky'])->assertNotFound();
        $this->assertNull(PengembalianDana::rekening(Payment::where('transaction_type', 'refund')->sole()));

        $this->kirimRekening($r, ['bank' => 'BNI', 'nomor_rekening' => '0123456789', 'nama_rekening' => 'Rizky Pratama'])->assertSessionHasNoErrors();
        $this->assertSame('0123456789', PengembalianDana::rekening(Payment::where('transaction_type', 'refund')->sole())['nomor']);
    }

    public function test_RF06_pembatalan_staf_dan_ubah_reservasi_memakai_alur_yang_sama(): void
    {
        // Staf membatalkan reservasi yang dibayar kartu: otomatis
        $r = $this->dibayar(['payment_type' => 'credit_card', 'transaction_status' => 'capture', 'fraud_status' => 'accept']);
        Livewire::actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])->call('mulai', 'batal')->set('alasan', 'Tamu menelepon')->call('simpanBatal')
            ->assertDispatched('toast', teks: 'Reservasi dibatalkan. Uang muka Rp'.number_format($r->dpDibayar(), 0, ',', '.').' dikembalikan otomatis lewat Midtrans.');
        $this->assertCount(1, $this->midtrans->refund);

        // Ubah reservasi oleh FO: 4 malam (uang muka = 2 malam) menjadi 1 malam, selisih 1 malam dikembalikan lewat Midtrans
        $b = $this->dibayar(['payment_type' => 'gopay'], '081299110088', '2026-10-24');
        $dibayar = (float) $b->stayInvoice->paid_amount;
        $layanan = app(ReservasiService::class);
        // Pratinjau (rollback) tidak boleh mengembalikan dana
        $layanan->pratinjauUbah($b, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-21'), [], $this->akun('fo'), true);
        $this->assertCount(1, $this->midtrans->refund);
        $layanan->ubahReservasi($b->fresh(), CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-21'), [], $this->akun('fo'), true);
        $lebih = $dibayar - (float) $b->fresh()->stayInvoice->total_amount;
        $this->assertGreaterThan(0, $lebih);
        $this->assertCount(2, $this->midtrans->refund);
        $this->assertSame([(int) round($lebih), 'Perubahan reservasi '.$b->reservation_code], [$this->midtrans->refund[1]['amount'], $this->midtrans->refund[1]['reason']]);
        $this->assertSame((float) $b->fresh()->stayInvoice->total_amount, (float) $b->fresh()->stayInvoice->paid_amount);
        $this->sebagaiTamu()->get($b->urlStatus())->assertOk()->assertSee('Pengembalian dana')->assertSee('Dikembalikan ke GoPay pada 6 Okt 2026.');
    }
}
