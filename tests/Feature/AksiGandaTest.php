<?php

namespace Tests\Feature;

use App\Livewire\Tamu\PesanKamar;
use App\Mail\RingkasanReservasi;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PembayaranService;
use App\Services\Reservasi\ReservasiService;
use App\Support\KunciAksi;
use App\Support\Pelanggan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Aksi ganda (klik dua kali, Enter berulang, kirim ulang karena koneksi lambat) tidak membuat data ganda: token sekali
 * pakai formulir pesanan (TokenSekali), kunci aksi per objek (KunciAksi), tagihan Midtrans yang dipakai ulang, notifikasi
 * Midtrans yang idempoten, dan pembayaran manual staf yang tidak tercatat dua kali.
 */
class AksiGandaTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    private function midtransPalsu(): PembayaranMidtrans
    {
        config(['services.midtrans.server_key' => 'uji-server', 'services.midtrans.client_key' => 'uji-client']);
        $palsu = new class extends PembayaranMidtrans
        {
            public int $charge = 0;

            protected function chargeDiMidtrans(array $parameter): array
            {
                $this->charge++;

                return ['va_numbers' => [['bank' => 'bca', 'va_number' => '8277000011112222']]];
            }

            protected function akhiriDiMidtrans(string $idMidtrans): void {}
        };
        $this->app->instance(PembayaranMidtrans::class, $palsu);

        return $palsu;
    }

    private function reservasi(): Reservation
    {
        $tamu = Pelanggan::dariIsian(['name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id'], null, 'hp');

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
    }

    public function test_AG01_pesan_dua_kali_dengan_token_yang_sama_hanya_satu_reservasi_dan_satu_nota(): void
    {
        $this->pastikanTamuMasuk();
        $lw = Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])->test(PesanKamar::class, ['kode' => 'std'])
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va');

        // Permintaan kembar yang datang saat permintaan pertama masih berjalan (kunci dipegang): ditolak, tidak membuat apa pun
        $kunci = Cache::lock('aksi:sekali:'.$lw->get('tokenPesan'), 60);
        $kunci->get();
        $lw->call('pesan')->assertHasErrors(['aksi' => KunciAksi::PESAN]);
        $kunci->release();
        $this->assertSame(0, Reservation::count());

        $lw->call('pesan')->assertHasNoErrors();
        $r = Reservation::sole();
        $lw->assertRedirect($r->urlStatus());

        // Kiriman kedua dengan token yang sama: diarahkan ke reservasi yang sama
        $lw->call('pesan')->assertRedirect($r->urlStatus());
        $this->assertSame(1, Reservation::count());
        $this->assertSame(1, Invoice::where('reservation_id', $r->id)->where('invoice_type', 'stay')->count());

        // Halaman yang dibuka lagi memakai token baru: pesanan baru tetap bisa dibuat
        $this->pastikanTamuMasuk();
        $this->assertNotSame($lw->get('tokenPesan'), Livewire::withQueryParams(['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0'])
            ->test(PesanKamar::class, ['kode' => 'std'])->get('tokenPesan'));
    }

    public function test_AG02_pengajuan_instansi_dikirim_dua_kali_dengan_token_yang_sama(): void
    {
        $html = $this->get(route('instansi'))->assertOk()->getContent();
        preg_match('/name="_sekali" value="([^"]+)"/', $html, $m);
        $this->assertNotEmpty($m[1] ?? null);
        $isi = ['_sekali' => $m[1], 'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081277001122',
            'masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'jumlah' => 2, 'peserta' => 4];

        $this->masukSebagaiPic();
        $pertama = $this->post(route('instansi.store'), $isi)->assertRedirect();
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), $isi)->assertRedirect($pertama->headers->get('Location'));
        $this->assertSame(1, Reservation::count());
    }

    public function test_AG03_tagihan_midtrans_yang_sama_memakai_order_yang_sama_selama_pending(): void
    {
        $midtrans = $this->midtransPalsu();
        $r = $this->reservasi();

        $a = $midtrans->buatTagihan($r, 'bca_va');
        $b = $midtrans->buatTagihan($r->fresh(), 'bca_va');

        $this->assertSame($a['order_id'], $b['order_id']);
        $this->assertSame(1, $midtrans->charge);
        $this->assertSame(1, Payment::where('status', 'pending')->count());
    }

    public function test_AG04_notifikasi_midtrans_sukses_dua_kali_satu_pembayaran_satu_notifikasi(): void
    {
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $midtrans = $this->midtransPalsu();
        $r = $this->reservasi();
        $t = $midtrans->buatTagihan($r, 'bca_va');
        $st = ['order_id' => $t['order_id'], 'transaction_status' => 'settlement', 'status_code' => '200', 'gross_amount' => $t['jumlah'].'.00',
            'payment_type' => 'bank_transfer', 'transaction_id' => 'trx-1', 'transaction_time' => '2026-10-06 10:05:00', 'settlement_time' => '2026-10-06 10:06:00'];
        $kirim = fn () => $this->postJson(route('midtrans.notifikasi'), $st + ['signature_key' => hash('sha512', $st['order_id'].'200'.$st['gross_amount'].'uji-server')])->assertOk();

        $kirim();
        $kirim();

        $this->assertSame(1, Payment::where('midtrans_order_id', $t['order_id'])->count());
        $this->assertSame('confirmed', $r->fresh()->status);
        $this->assertSame((float) $t['jumlah'], (float) $r->fresh()->stayInvoice->paid_amount);
        // Satu WhatsApp "uang muka diterima" dan satu email ringkasan uang muka
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($p) => $p[0] instanceof Request && str_contains((string) $p[0]['message'], 'sudah kami terima'))->count());
        Mail::assertSent(RingkasanReservasi::class, 1);
    }

    public function test_AG05_pembayaran_manual_staf_dua_kali_hanya_tercatat_sekali(): void
    {
        $r = $this->reservasi();
        $nota = $r->stayInvoice;
        $layanan = app(PembayaranService::class);
        $fo = $this->akun('fo');

        $a = $layanan->catatManual($nota, 100000, 'cash', 'settlement', $fo, 'Pelunasan');
        $b = $layanan->catatManual($nota->fresh(), 100000, 'cash', 'settlement', $fo, 'Pelunasan');

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Payment::where('invoice_id', $nota->id)->where('channel', 'manual')->count());
        $this->assertSame(100000.0, (float) $nota->fresh()->paid_amount);

        // Permintaan kembar yang datang bersamaan (kunci nota dipegang): ditolak dengan pesan proses
        $kunci = Cache::lock('aksi:bayar-manual:nota:'.$nota->id, 60);
        $kunci->get();
        try {
            $layanan->catatManual($nota->fresh(), 50000, 'cash', 'settlement', $fo);
            $this->fail('Seharusnya ditolak saat kunci dipegang');
        } catch (ValidationException $e) {
            $this->assertSame([KunciAksi::PESAN], $e->errors()['aksi']);
        } finally {
            $kunci->release();
        }

        // Pembayaran berbeda (jumlah lain) atau setelah jeda tetap tercatat
        $layanan->catatManual($nota->fresh(), 50000, 'cash', 'settlement', $fo);
        $this->travel(PembayaranService::DETIK_KEMBAR + 1)->seconds();
        $layanan->catatManual($nota->fresh(), 100000, 'cash', 'settlement', $fo, 'Pelunasan');
        $this->assertSame(3, Payment::where('invoice_id', $nota->id)->where('channel', 'manual')->count());
    }

    public function test_AG06_aksi_staf_dikunci_per_objek(): void
    {
        $r = $this->reservasi();
        $kunci = Cache::lock('aksi:batal:reservasi:'.$r->id, 60);
        $kunci->get();
        try {
            app(ReservasiService::class)->batalkan($r, 'Rencana berubah', null);
            $this->fail('Seharusnya ditolak saat kunci dipegang');
        } catch (ValidationException $e) {
            $this->assertSame(KunciAksi::PESAN, $e->errors()['aksi'][0]);
        } finally {
            $kunci->release();
        }
        $this->assertSame('pending_payment', $r->fresh()->status);

        app(ReservasiService::class)->batalkan($r->fresh(), 'Rencana berubah', null);
        $this->assertSame('cancelled', $r->fresh()->status);
    }
}
