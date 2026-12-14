<?php

namespace Tests\Feature;

use App\Enums\RoomStatus;
use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\RoomStatusLog;
use App\Services\Reservasi\BuktiInstansi;
use App\Services\Reservasi\ReservasiService;
use App\Support\QrReservasi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Bukti pemesanan instansi berupa kode bukti (turunan token akses, XXXX-XXXX, berbeda dari token) yang dikirim ke PIC saat disetujui.
 * Reservasi instansi hanya bisa check-in setelah kode bukti diverifikasi. Waktu acuan 6 Okt 2026 15.00 WITA.
 */
class BuktiInstansiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const HP_PIC = '081455500006';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        // Setelah data contoh (yang memasang 10.00): sudah lewat jam check-in 14.00
        Carbon::setTestNow('2026-10-06 15:00:00');
        $this->withoutVite();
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

    /** Pengajuan dari situs, lalu disetujui Manager dengan dua kamar. */
    private function disetujui(string $masuk = '2026-10-06', string $keluar = '2026-10-08', array $kamar = ['106', '107']): Reservation
    {
        $this->instansiTerverifikasi('PT PLN UP3 Palopo');
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => self::HP_PIC, 'email' => 'fajar@pln.test',
            'masuk' => $masuk, 'keluar' => $keluar, 'jumlah' => count($kamar), 'peserta' => count($kamar) * 2, 'kegiatan' => 'Pemeliharaan jaringan',
        ])->assertRedirect();
        $r = Reservation::latest('id')->first();
        $this->lampirkanSurat($r);

        // Instansi terverifikasi sudah terdaftar: pengajuan tertaut otomatis; surat terlampir (syarat skema kredit)
        $dialog = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju');
        $dialog
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', array_map(fn ($n) => (string) $this->kamar($n)->id, $kamar))
            ->call('setujui')->assertHasNoErrors();
        // Kode bukti dikirim setelah uang muka dibayar (semua reservasi instansi membayar uang muka)
        $this->assertSame('pending_payment', $r->fresh()->status);

        return $this->bayarUangMukaInstansi($r);
    }

    /** @return list<string> isi pesan WhatsApp ke PIC */
    private function pesanWaPic(): array
    {
        return Http::recorded()->map(fn ($p) => $p[0])->filter(fn (Request $q) => str_contains((string) ($q['target'] ?? ''), substr(self::HP_PIC, 1)))
            ->map(fn (Request $q) => (string) $q['message'])->values()->all();
    }

    private function checkIn()
    {
        return Livewire::actingAs($this->akun('fo'))->test(CheckIn::class);
    }

    public function test_B1_persetujuan_mengirim_kode_bukti_lewat_whatsapp_dan_email(): void
    {
        $r = $this->disetujui();
        // Kode bukti turunan: berbeda dari token
        $this->assertNotSame($r->token(), $r->kodeBukti());
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $r->kodeBukti());

        $wa = collect($this->pesanWaPic())->last();
        // Dikirim setelah uang muka diterima: pembuka uang muka, rincian pembayaran, dan sisa ditagihkan ke instansi (kredit)
        $dp = 'Rp'.number_format((float) $r->dp_amount_required, 0, ',', '.');
        $this->assertStringContainsString("uang muka *{$dp}* sudah kami terima. Reservasi *{$r->reservation_code}* *terkonfirmasi*.", $wa);
        $this->assertStringContainsString("Uang muka: -{$dp}", $wa);
        $this->assertStringContainsString('ditagihkan ke instansi*', $wa);
        // Pesan persetujuan sebelumnya (menunggu uang muka) tanpa kode bukti
        $this->assertStringNotContainsString($r->kodeBukti(), collect($this->pesanWaPic())->first(fn ($t) => str_contains($t, 'PENGAJUAN DISETUJUI')));
        $this->assertStringContainsString("*KODE BUKTI: {$r->kodeBukti()}*", $wa);
        // Tanpa kode kamar
        $this->assertStringNotContainsString('KODE KAMAR', $wa);
        // Setelah disetujui token ditampilkan untuk Cek pesanan dan memesan layanan
        $this->assertStringContainsString("Kode *{$r->reservation_code}* · Token *{$r->token()}*", $wa);
        $this->assertStringContainsString('/bukti-instansi/'.$r->reservation_code.'?expires=', $wa);
        $this->assertStringContainsString('Teruskan kode ini kepada staf yang ditugaskan menginap. Tunjukkan di resepsionis bersama KTP saat kedatangan.', $wa);
        // Tanpa gambar: tautan reservasi dengan ajakan membuka QR reservasi
        $this->assertStringContainsString(QrReservasi::TEKS_WA, $wa);

        // Email ringkasan (sama dengan uang muka diterima): skema tagihan instansi, kode, dan bukti PDF terlampir
        Mail::assertSent(RingkasanReservasi::class, fn (RingkasanReservasi $m) => $m->hasTo('fajar@pln.test')
            && str_starts_with($m->subjek, "Reservasi {$r->reservation_code} terkonfirmasi · ")
            && $m->lampiran[1] === "Bukti-{$r->reservation_code}.pdf" && str_starts_with($m->lampiran[0], '%PDF')
            && str_contains($m->render(), $r->kodeBukti()) && str_starts_with($m->pembayaran()['baris'][0]['label'], 'Tagihan mengikuti skema ')
            && str_contains($m->render(), 'Tunjukkan kode bukti instansi '.$r->kodeBukti().' kepada resepsionis.')
            && str_contains($m->render(), 'Pengajuan disetujui'));
    }

    public function test_B2_pdf_lewat_tautan_bertanda_tangan_dan_halaman_status_satu_kode(): void
    {
        $r = $this->disetujui();

        $this->get(url('/bukti-instansi/'.$r->reservation_code))->assertForbidden();
        $tautan = app(BuktiInstansi::class)->tautan($r);
        $unduh = $this->get($tautan)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString("Bukti-{$r->reservation_code}.pdf", (string) $unduh->headers->get('Content-Disposition'));
        // Tanda tangan diubah: ditolak
        $this->get(preg_replace('/signature=([0-9a-f])/', 'signature=0$1', $tautan))->assertForbidden();

        // Gaya nota: kepala putih (logo gelap), info tiga kolom, rincian kamar per tipe dan jenis kasur, saat kedatangan
        $html = view('pdf.bukti-instansi', ['r' => $r, 'jamCheckIn' => '14.00'])->render();
        $teks = preg_replace('/\s+/', ' ', html_entity_decode(preg_replace('/<[^>]+>/', ' ', $html)));
        $this->assertStringContainsString('<title>Bukti Pemesanan Instansi '.$r->reservation_code.'</title>', $html);
        $this->assertStringContainsString('wismatrans-nota-gelap.png', $html);
        $this->assertStringNotContainsString('<img src="data:', $html);
        foreach ([
            'Bukti Pemesanan', $r->reservation_code, 'Disetujui 6 Okt 2026',
            'Dipesan oleh', 'PT PLN UP3 Palopo', 'PIC: Fajar Nugroho', self::HP_PIC, 'fajar@pln.test',
            'Terkonfirmasi', 'Check-in Selasa, 6 Okt 2026 · 14.00', 'Check-out Kamis, 8 Okt 2026 · 12.00', 'Menginap 2 malam · 2 kamar', 'No. kamar 106, 107',
            'Kode bukti '.$r->kodeBukti(), 'Tunjukkan kode ini bersama KTP di resepsionis saat kedatangan.',
            'Rincian kamar', 'Kamar 106', 'Kamar 107', 'Total 2 kamar', '2 malam',
            'Pembayaran', 'Tagihan mengikuti skema', 'Tagihan resmi dikirim ke instansi sesuai jatuh tempo.',
            'Saat kedatangan', '1. Tunjukkan kode bukti '.$r->kodeBukti().' di resepsionis.', '2. Bawa KTP setiap tamu yang menginap.',
            '3. Check-in mulai pukul 14.00 WITA, check-out paling lambat 12.00 WITA.',
            'Bila kode bukti hilang, PIC dapat menghubungi resepsionis untuk dikirim ulang.',
            'Dokumen ini dibuat otomatis oleh sistem Wisma Trans dan sah tanpa tanda tangan.',
        ] as $isi) {
            $this->assertStringContainsString($isi, $teks);
        }
        // Rincian per tipe: satu baris per tipe dan jenis kasur
        $tipe = $this->kamar('106')->roomType->name;
        $this->assertMatchesRegularExpression('/'.preg_quote($tipe, '/').' · [A-Za-z ]+/', $teks);

        // Halaman status: satu kode berlabel "Kode bukti", tanpa baris Token dan tanpa QR
        $halaman = $this->sebagaiTamu()->get($r->urlStatus())->assertOk()->assertSee('Kode bukti')->assertSee('Unduh bukti (PDF)')
            ->assertDontSee('· Token')->assertDontSee('data:image/png', false);
        // Tampil sekali di halaman; selebihnya hanya di data pesan Bagikan (pesan Bagikan)
        $this->assertSame(1, substr_count(strip_tags($halaman->getContent()), $r->kodeBukti()));
    }

    public function test_B3_kode_bukti_diterima_dengan_atau_tanpa_tanda_hubung(): void
    {
        $r = $this->disetujui();
        $sah = "Bukti sah: {$r->reservation_code} · PT PLN UP3 Palopo · 2 kamar · 6–8 Okt 2026";

        foreach ([$r->kodeBukti(), strtolower($r->kodeBukti()), strtolower(str_replace('-', '', $r->kodeBukti()))] as $kode) {
            $this->assertSame($sah, app(BuktiInstansi::class)->verifikasi($kode)['pesan']);
            $this->checkIn()->call('mulaiVerifikasi', $r->id)->set('kodeBukti', $kode)->call('verifikasi')->assertHasNoErrors()->assertSet('buktiUntuk', $r->id);
        }
        // Kode salah atau terlalu pendek ditolak (percobaan ke-4 dan ke-5)
        foreach (['ZZZZ-ZZZZ' => 6, substr($r->access_token, 0, 6) => 5] as $kode => $sisa) {
            $this->assertSame('Bukti tidak dikenal. Minta PIC mengirim ulang bukti.', app(BuktiInstansi::class)->verifikasi($kode)['pesan']);
            $this->checkIn()->call('mulaiVerifikasi', $r->id)->set('kodeBukti', $kode)->call('verifikasi')
                ->assertSee("Kode bukti tidak cocok untuk {$r->reservation_code}. Sisa percobaan: {$sisa}.")->assertSet('buktiUntuk', null);
        }

        // Kedatangan mendatang: kode bukti sah, kartu terverifikasi dan tanggal masuk bisa diubah ke hari ini
        $nanti = $this->disetujui('2026-10-12', '2026-10-14', ['108']);
        $this->checkIn()->set('cari', $nanti->kodeBukti())->assertHasNoErrors()->assertSet('buktiUntuk', $nanti->id)
            ->assertSet('cari', $nanti->reservation_code)->assertSee('data-tombol-ubah-hari-ini', false);
        session()->forget('checkin.bukti');
        app(ReservasiService::class)->batalkan($nanti, 'Kegiatan ditunda', $this->akun('fo'));
        $this->checkIn()->set('cari', $nanti->kodeBukti())
            ->assertSee("Reservasi {$nanti->reservation_code} berstatus dibatalkan. Bukti tidak berlaku.");
    }

    public function test_B4_kode_milik_reservasi_lain_ditolak_saat_memverifikasi_baris(): void
    {
        $r = $this->disetujui();
        $lain = $this->disetujui('2026-10-06', '2026-10-07', ['108']);

        // Tombol "Verifikasi bukti" pada kartu $r: isian kode bukti untuk $r
        $this->checkIn()->call('mulaiVerifikasi', $r->id)->assertSet('verifikasiUntuk', $r->id)
            ->set('kodeBukti', $lain->kodeBukti())->call('verifikasi')
            ->assertSee("Kode bukti tidak cocok untuk {$r->reservation_code}. Sisa percobaan: 9.")->assertSet('buktiUntuk', null)
            ->set('kodeBukti', $r->kodeBukti())->call('verifikasi')->assertSet('buktiUntuk', $r->id);
        $this->assertSame("Kode bukti ini bukan untuk {$r->reservation_code}.", app(BuktiInstansi::class)->verifikasi($lain->kodeBukti(), $r)['pesan']);

        // Dari Daftar Reservasi (?kode=) kartu reservasi itu langsung dalam mode verifikasi
        $l = Livewire::withQueryParams(['kode' => $r->reservation_code])->actingAs($this->akun('fo'))->test(CheckIn::class)
            ->assertSet('verifikasiUntuk', $r->id)->assertSee('data-isian-bukti', false);
        $this->assertStringContainsString('data-isian-bukti', str($l->html())->after('data-kartu-checkin="'.$r->reservation_code.'"')->before('</article>')->toString());
    }

    public function test_B5_percobaan_ke_sebelas_dalam_semenit_ditolak(): void
    {
        $r = $this->disetujui();
        $halaman = $this->checkIn()->call('mulaiVerifikasi', $r->id);
        for ($i = 0; $i < 10; $i++) {
            $halaman->set('kodeBukti', 'ZZZZ-ZZZZ')->call('verifikasi')->assertSee('Sisa percobaan: '.(9 - $i).'.');
        }
        $halaman->set('kodeBukti', $r->kodeBukti())->call('verifikasi')
            ->assertHasErrors(['kodeBukti'])->assertSee('Terlalu banyak percobaan. Coba lagi dalam')->assertSet('buktiUntuk', null);
    }

    public function test_B6_instansi_hanya_check_in_setelah_verifikasi_dan_tercatat_di_log_kamar(): void
    {
        $r = $this->disetujui();
        $fo = $this->akun('fo');

        try {
            app(ReservasiService::class)->checkIn($r, [], false, null, $fo);
            $this->fail('Reservasi instansi seharusnya tidak bisa check-in tanpa bukti.');
        } catch (ValidationException $e) {
            $this->assertSame('Reservasi instansi hanya bisa check-in setelah bukti pemesanan diverifikasi.', $e->errors()['status'][0]);
        }
        $this->checkIn()->assertSee('Verifikasi bukti')->call('open', $r->id)->assertSet('selectedId', null)->assertSet('verifikasiUntuk', $r->id);
        Livewire::actingAs($fo)->test(DetailReservasi::class, ['kode' => $r->reservation_code])->assertSee('Verifikasi bukti')->assertSee('Kirim ulang bukti');

        $this->checkIn()->call('mulaiVerifikasi', $r->id)->set('kodeBukti', $r->kodeBukti())->call('verifikasi')
            ->call('open', $r->id)->assertSet('selectedId', $r->id)
            ->set('ktpDitahan', false)->call('simpan')->assertHasNoErrors();

        $this->assertSame('checked_in', $r->fresh()->status);
        foreach (['106', '107'] as $nomor) {
            $this->assertSame(RoomStatus::OccupiedClean, $this->kamar($nomor)->status);
            $this->assertSame('Check-in instansi, bukti diverifikasi oleh Yusuf Ramadhan',
                RoomStatusLog::where('room_id', $this->kamar($nomor)->id)->latest('id')->value('note'));
        }
        $this->checkIn()->set('cari', $r->kodeBukti())
            ->assertSee("{$r->reservation_code} sudah check-in pada 6 Okt 2026 15.00.");
    }

    public function test_B7_reservasi_perorangan_tetap_check_in_seperti_biasa(): void
    {
        $fo = $this->akun('fo');
        $r = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Hasan Basri', 'phone' => '081322006677']),
            CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-08'), [$this->kamar('104')->id], $fo);

        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        $this->checkIn()->assertSee('data-tombol-checkin', false)->assertDontSee('data-tombol-verifikasi', false)
            ->call('open', $r->id)->assertSet('selectedId', $r->id)
            ->set('ktpDitahan', false)->call('simpan')->assertHasNoErrors();
        $this->assertSame('checked_in', $r->fresh()->status);
        $this->assertSame('Check-in '.$r->reservation_code, RoomStatusLog::where('room_id', $this->kamar('104')->id)->latest('id')->value('note'));
    }

    public function test_B8_kirim_ulang_bukti_ke_pic(): void
    {
        $r = $this->disetujui();
        $sebelum = count($this->pesanWaPic());

        Livewire::actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])->call('kirimUlangBukti')
            ->assertDispatched('toast', teks: "Bukti {$r->reservation_code} dikirim ulang ke Fajar Nugroho.");
        $this->assertCount($sebelum + 1, $this->pesanWaPic());
        $terakhir = collect($this->pesanWaPic())->last();
        $this->assertStringStartsWith("*BUKTI PEMESANAN · {$r->reservation_code}*\nHalo Fajar, berikut bukti pemesanan dengan data terbaru.", $terakhir);

        Livewire::actingAs($this->akun('manager'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])->call('kirimUlangBukti')->assertForbidden();
    }
}
