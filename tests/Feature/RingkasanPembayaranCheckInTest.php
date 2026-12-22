<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Reservasi\ReservasiService;
use App\Support\RingkasanPembayaran;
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
 * Ringkasan pembayaran di halaman Check-in (RingkasanPembayaran): total, pembayaran berhasil (tujuan, waktu, metode),
 * pengembalian dana, pembayaran yang masih menunggu, sisa, dan kapan sisanya dilunasi. Waktu acuan 7 Okt 2026 10.00 WITA.
 */
class RingkasanPembayaranCheckInTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const RP = 'Rp';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        Http::fake();
        config(['services.fonnte.token' => null, 'services.midtrans.server_key' => null, 'services.midtrans.client_key' => null]);
        Carbon::setTestNow('2026-10-07 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function rp(float $n): string
    {
        return self::RP.number_format($n, 0, ',', '.');
    }

    private function online(string $nama = 'Rizky Pratama', string $hp = '081299110022'): Reservation
    {
        $r = app(ReservasiService::class)->buatOnline(Customer::create(['full_name' => $nama, 'phone' => $hp]),
            CarbonImmutable::parse('2026-10-07'), CarbonImmutable::parse('2026-10-09'), [$this->tipe('STD')->id => 1]);
        Reservation::whereKey($r->id)->update(['status' => 'confirmed']);

        return $r->fresh('stayInvoice');
    }

    private function bayar(Reservation $r, float $jumlah, string $status = 'success', array $lain = []): Payment
    {
        $nota = $r->stayInvoice;
        $p = Payment::create(array_merge([
            'payment_code' => 'PAY-'.str_pad((string) (Payment::count() + 1), 4, '0', STR_PAD_LEFT), 'invoice_id' => $nota->id,
            'transaction_type' => 'payment', 'payment_purpose' => 'down_payment', 'amount' => $jumlah, 'method' => 'virtual_account',
            'channel' => 'online', 'status' => $status, 'paid_at' => $status === 'success' ? '2026-10-05 10:48:00' : null,
            'gateway_response' => json_encode(['pilihan' => 'bca_va']),
        ], $lain));
        if ($status === 'success') {
            $nota->update(['paid_amount' => (float) $nota->paid_amount + $p->jumlahBertanda()]);
        }

        return $p;
    }

    private function panel(Reservation $r)
    {
        return Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('open', $r->id);
    }

    private function kotak($lw): string
    {
        return str($lw->html())->after('data-ringkasan-pembayaran')->before('data-kapan-lunas')->toString();
    }

    public function test_RP01_online_dengan_uang_muka_tampil_nominal_waktu_metode_dan_sisa(): void
    {
        $r = $this->online();
        $total = (float) $r->stayInvoice->total_amount;
        $this->bayar($r, 150000);
        $sisa = $total - 150000;

        $lw = $this->panel($r)->assertSee('Pembayaran')->assertSee(RingkasanPembayaran::UANG_MUKA)
            ->assertSee('Total biaya kamar')->assertSee($this->rp($total))
            ->assertSee('Uang muka · 5 Okt, 10.48 · BCA Virtual Account · online')->assertSee($this->rp(150000))
            ->assertSee('Sisa '.$this->rp($sisa).' dilunasi saat check-out.')
            ->assertDontSee('>Sisa bayar<', false);
        $this->assertStringContainsString($this->rp($sisa), $this->kotak($lw));
        // Langkah 3 memakai kalimat yang sama
        $this->assertStringContainsString('Sisa '.$this->rp($sisa).' dilunasi saat check-out.', str($lw->html())->after('data-sisa-bayar')->toString());

        // Kartu daftar: lencana sisa, uang muka di baris kecil di bawahnya
        $kartu = str(Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->html())->after('data-kartu-checkin="'.$r->reservation_code.'"')->before('</article>')->toString();
        $this->assertStringContainsString('Sisa '.$this->rp($sisa).'</span>', $kartu);
        $this->assertStringContainsString('Uang muka '.$this->rp(150000).' dibayar', $kartu);
    }

    public function test_RP02_uang_muka_lalu_sebagian_dikembalikan_mengurangi_dan_sisa_benar(): void
    {
        $r = $this->online();
        $total = (float) $r->stayInvoice->total_amount;
        $this->bayar($r, 150000);
        $this->bayar($r->fresh('stayInvoice'), 50000, 'success', ['transaction_type' => 'refund', 'payment_purpose' => 'other', 'method' => 'bank_transfer', 'channel' => 'manual', 'gateway_response' => null]);

        $ringkas = RingkasanPembayaran::dariReservasi($r->fresh('stayInvoice.payments'));
        $this->assertSame(['Uang muka', 'Dikembalikan'], array_column($ringkas['dibayar'], 'tujuan'));
        $this->assertSame([150000.0, -50000.0], array_column($ringkas['dibayar'], 'jumlah'));
        $this->assertSame($total - 100000, $ringkas['sisa']);

        $this->panel($r)->assertSee('Dikembalikan · 5 Okt, 10.48 · Transfer bank · resepsionis')->assertSee('−'.$this->rp(50000))
            ->assertSee('Sisa '.$this->rp($total - 100000).' dilunasi saat check-out.');
    }

    public function test_RP03_menunggu_pembayaran_tampil_gagal_dan_kedaluwarsa_tidak(): void
    {
        $r = $this->online();
        Reservation::whereKey($r->id)->update(['dp_due_at' => '2026-10-07 12:00:00']);
        $this->bayar($r, 150000, 'pending', ['gateway_response' => json_encode(['pilihan' => 'qris']), 'method' => 'qris', 'midtrans_order_id' => 'WT-A']);
        $this->bayar($r, 150000, 'failed', ['gateway_response' => json_encode(['pilihan' => 'bni_va']), 'midtrans_order_id' => 'WT-B']);
        $this->bayar($r, 150000, 'expired', ['gateway_response' => json_encode(['pilihan' => 'bri_va']), 'midtrans_order_id' => 'WT-C']);

        $this->panel($r->fresh())->assertSee('Menunggu pembayaran QRIS')->assertSee(RingkasanPembayaran::BELUM)
            ->assertDontSee('Menunggu pembayaran BNI')->assertDontSee('Menunggu pembayaran BRI');
        // Lewat batas bayar: tidak lagi ditampilkan
        Carbon::setTestNow('2026-10-07 12:30:00');
        $this->assertSame([], RingkasanPembayaran::dariReservasi($r->fresh(['stayInvoice.payments']))['menunggu']);
    }

    public function test_RP04_walk_in_belum_lunas_tetap_diblokir_dan_lunas_berstatus_lunas(): void
    {
        $r = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Hasan Basri', 'phone' => '081322006677']),
            CarbonImmutable::parse('2026-10-07'), CarbonImmutable::parse('2026-10-08'), [$this->kamar('108')->id], $this->akun('fo'));
        $belum = (float) $r->stayInvoice->total_amount;
        $lw = $this->panel($r)->assertSee('Belum lunas:')->assertSee('data-terima-bayar', false)->assertSee(RingkasanPembayaran::BELUM)
            ->assertSee('Sisa '.$this->rp($belum).' wajib dilunasi sebelum check-in.');
        // Tombol Check-in tetap nonaktif selama belum lunas
        $this->assertMatchesRegularExpression('/<button type="submit" disabled[^>]*data-tombol-simpan/', $lw->html());

        $r = $this->lunasiWalkIn($r);
        $this->panel($r)->assertSee(RingkasanPembayaran::LUNAS)->assertSee('Pelunasan · 7 Okt, 10.00 · Tunai · resepsionis')->assertSee('Biaya kamar sudah lunas.');
    }

    public function test_RP05_instansi_kredit_dengan_jatuh_tempo_dan_bayar_langsung_saat_check_out(): void
    {
        // Uang muka 1 malam (bawaan 7 malam = lunas di muka untuk 2 malam) supaya ada sisa yang ditagihkan ke instansi
        DB::table('settings')->insert(['setting_key' => 'dp_instansi_nights', 'value' => '1', 'type' => 'integer']);
        cache()->forget('settings.all');
        $this->instansiTerverifikasi('PT PLN UP3 Palopo');
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006', 'email' => 'fajar@pln.test',
            'masuk' => '2026-10-07', 'keluar' => '2026-10-09', 'jumlah' => 1, 'peserta' => 2, 'kegiatan' => 'Pemeliharaan jaringan',
        ])->assertRedirect();
        $r = Reservation::latest('id')->first();
        $this->lampirkanSurat($r);
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('106')->id])->call('setujui')->assertHasNoErrors();
        $r = $r->fresh(['stayInvoice.payments', 'request']);
        // Disetujui: nota menginap dibuat, uang muka belum dibayar; sisanya ditagihkan ke instansi (kredit)
        $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
        $total = (float) $r->stayInvoice->total_amount;
        $dp = (float) $r->dp_amount_required;
        $ringkas = RingkasanPembayaran::dariReservasi($r);
        $this->assertSame(RingkasanPembayaran::BELUM, $ringkas['status']);
        $this->assertSame('Uang muka = biaya 1 malam pertama. Uang muka '.$rp($dp).' belum dibayar (batas '.$r->dp_due_at->translatedFormat('j M Y, H.i').' WITA). Sisa '.$rp($total)
            .' ditagihkan ke instansi setelah check-out, jatuh tempo sesuai tagihan instansi.', $ringkas['kapanLunas']);

        // Uang muka dibayar: tampil sebagai uang muka, sisanya tetap ditagihkan ke instansi
        $r = $this->bayarUangMukaInstansi($r)->load('stayInvoice.payments', 'request');
        $ringkas = RingkasanPembayaran::dariReservasi($r);
        $this->assertSame([RingkasanPembayaran::UANG_MUKA, $dp, 'Uang muka'], [$ringkas['status'], $ringkas['uangMuka'], $ringkas['dibayar'][0]['tujuan']]);
        $this->assertSame('Uang muka = biaya 1 malam pertama. Sisa '.$rp($total - $dp).' ditagihkan ke instansi setelah check-out, jatuh tempo sesuai tagihan instansi.', $ringkas['kapanLunas']);

        // Jatuh tempo nota kredit (setelah check-out) ikut tampil
        $r->stayInvoice->update(['payment_term' => 'credit', 'due_date' => '2026-10-16']);
        $this->assertStringEndsWith('jatuh tempo 16 Okt 2026.', RingkasanPembayaran::dariReservasi($r->fresh(['stayInvoice.payments', 'request']))['kapanLunas']);
    }

    public function test_RP06_jumlah_query_daftar_tidak_naik_per_reservasi(): void
    {
        $hitung = function () {
            DB::flushQueryLog();
            DB::enableQueryLog();
            Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->set('saring', 'semua');
            DB::disableQueryLog();

            // Hanya query ke tabel payments: dimuat sekali (stayInvoice.payments), bukan per kartu
            return collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], '`payments`'))->count();
        };
        $a = $this->online('Andi Wijaya', '081322003344');
        $this->bayar($a, 150000);
        $dua = $this->online('Budi Darmawan', '081322001122');
        $this->bayar($dua, 150000);
        $sebelum = $hitung();

        foreach ([['Citra Ayu', '081322005566'], ['Dedi Kurnia', '081322007788']] as [$n, $hp]) {
            $this->bayar($this->online($n, $hp), 150000);
        }
        $this->assertSame($sebelum, $hitung());
    }
}
