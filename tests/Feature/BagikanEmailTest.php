<?php

namespace Tests\Feature;

use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Menu Bagikan › Email: ringkasan reservasi dikirim server ke email penerima (Mailable markdown). */
class BagikanEmailTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const POLA_EMOJI = '/[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{FE0F}]/u';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Mail::fake();
        Notification::fake();
        Http::fake();
        config(['services.fonnte.token' => null]);
    }

    private function terkonfirmasi(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'),
            [$this->tipe('STD')->id => 1], null, [], [], [$this->tipe('STD')->id => [['dewasa' => 2, 'anak' => 0]]]);
        (new PembayaranMidtrans)->terapkan(['order_id' => 'WT-'.str_replace('-', '', $r->reservation_code).'-DP-AAAA', 'transaction_status' => 'settlement',
            'gross_amount' => (string) $r->dp_amount_required, 'payment_type' => 'qris']);
        // Email "uang muka diterima" ke pemesan tidak ikut dihitung
        Mail::fake();

        return $r->fresh();
    }

    /** Email Bagikan tersedia selama terkonfirmasi atau sedang menginap (PesanBagikan::bolehEmail). */
    private function menginap(): Reservation
    {
        $r = $this->terkonfirmasi();
        // Terkonfirmasi: menu email sudah tersedia
        $this->get($r->urlStatus())->assertOk()->assertSee('data-bagikan-email', false);
        $r->update(['status' => 'checked_in']);
        $r->rooms()->update(['status' => 'checked_in']);

        return $r->fresh();
    }

    private function kirim(Reservation $r, string $email)
    {
        return $this->postJson(route('reservasi.email', ['kode' => $r->reservation_code, 't' => $r->access_token]), ['email' => $email]);
    }

    public function test_BE01_email_terkirim_dengan_subjek_dan_isi_benar(): void
    {
        $r = $this->menginap();
        $this->get($r->urlStatus())->assertOk()->assertSee('data-bagikan-email', false)
            ->assertSee('Kirim lewat email')->assertSee('Email penerima')->assertSee('placeholder="nama@contoh.com"', false)
            ->assertSee('Email berisi ringkasan reservasi dan tautan detail.');

        $this->kirim($r, 'rahmat.hidayat@gmail.com')->assertOk()->assertJson(['pesan' => 'Email terkirim ke rahmat.hidayat@gmail.com']);

        Mail::assertSent(RingkasanReservasi::class, function (RingkasanReservasi $m) use ($r) {
            $html = $m->render();
            $teks = html_entity_decode(strip_tags($html));

            return $m->hasTo('rahmat.hidayat@gmail.com')
                && $m->subjek === 'Reservasi Wisma Trans '.$r->reservation_code.' · 20 Okt 2026 – 22 Okt 2026'
                && str_contains($teks, 'Ringkasan reservasi')
                && str_contains($teks, 'Rizky Pratama membagikan reservasi ini')
                && str_contains($teks, 'Kode reservasi') && str_contains($teks, $r->reservation_code)
                && str_contains($teks, 'Selasa, 20 Okt 2026') && str_contains($teks, 'Kamis, 22 Okt 2026') && str_contains($teks, '2 malam')
                && str_contains($teks, 'Standard Room · ') && str_contains($teks, '2 dewasa')
                // Tanpa token dan tautan layanan tamu
                && ! str_contains($teks, 'Kode kamar') && ! str_contains($html, (string) $r->access_token)
                && str_contains($teks, 'Lihat detail reservasi') && str_contains($html, '/lihat?signature=')
                && str_contains($teks, 'Resepsionis 24 jam · Telepon/WhatsApp 0822-9222-4111')
                && str_contains($teks, 'Jl. Soekarno Hatta No. 17, Malili, Luwu Timur, Sulawesi Selatan')
                // Bagikan: tanpa pembayaran, harga, dan batas ubah/batal
                && $m->pembayaran() === null && ! str_contains($teks, 'Pembayaran') && ! str_contains($teks, 'Rp')
                && ! str_contains($teks, 'Ubah atau batal')
                && ! preg_match(self::POLA_EMOJI, $html);
        });
        $this->assertSame('Ringkasan reservasi dibagikan ke ra***@gmail.com', $r->logs()->latest('id')->value('note'));
    }

    public function test_BE02_batas_lima_email_per_jam(): void
    {
        $r = $this->menginap();
        foreach (range(1, 5) as $n) {
            $this->kirim($r, "tamu{$n}@contoh.id")->assertOk();
        }
        $this->kirim($r, 'tamu6@contoh.id')->assertStatus(429)->assertJson(['pesan' => 'Terlalu banyak email dikirim. Coba lagi nanti.']);
        Mail::assertSentCount(5);

        // Satu jam kemudian boleh lagi
        $this->travel(61)->minutes();
        $this->kirim($r, 'tamu6@contoh.id')->assertOk();
    }

    public function test_BE03_menunggu_persetujuan_tidak_bisa_mengirim_email(): void
    {
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT Baru Sekali', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006',
            'masuk' => '2026-10-12', 'keluar' => '2026-10-15', 'jumlah' => 2, 'peserta' => 4,
        ])->assertRedirect();
        $aju = Reservation::where('status', 'waiting_approval')->sole();

        $this->get($aju->urlStatus())->assertOk()->assertDontSee('data-bagikan-email', false);
        // Email penanggung jawab kini wajib, jadi pengajuan tadi mengirim email "pengajuan diterima"; yang diuji hanya Bagikan
        Mail::fake();
        $this->kirim($aju, 'rahmat@gmail.com')->assertStatus(422);
        Mail::assertNothingSent();
    }

    public function test_BE05_email_gagal_dikirim_502_dan_kuota_tidak_berkurang(): void
    {
        $r = $this->menginap();
        $jam = 'email-reservasi-jam:'.$r->id;
        // Server email menolak: transport mail sungguhan yang melempar exception (pengiriman langsung, bukan defer)
        Mail::swap(new MailManager($this->app));
        Mail::extend('gagal', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new TransportException('Connection could not be established with host smtp');
            }

            public function __toString(): string
            {
                return 'gagal';
            }
        });
        config(['mail.default' => 'gagal', 'mail.mailers.gagal' => ['transport' => 'gagal']]);

        $this->kirim($r, 'rahmat.hidayat@gmail.com')->assertStatus(502)
            ->assertExactJson(['pesan' => 'Email gagal dikirim. Coba lagi beberapa saat lagi.']);
        $this->assertSame(0, RateLimiter::attempts($jam));
        $this->assertFalse($r->logs()->where('note', 'like', 'Ringkasan reservasi dibagikan%')->exists());

        // Server email pulih: berhasil, baru dihitung ke batas per jam
        Mail::fake();
        $this->kirim($r, 'rahmat.hidayat@gmail.com')->assertOk()->assertJson(['pesan' => 'Email terkirim ke rahmat.hidayat@gmail.com']);
        $this->assertSame(1, RateLimiter::attempts($jam));
        Mail::assertSent(RingkasanReservasi::class, fn ($m) => $m->hasTo('rahmat.hidayat@gmail.com'));
        $this->get($r->urlStatus())->assertSee("x-text=\"surel.mengirim ? 'Mengirim…' : 'Kirim'\"", false);
    }

    public function test_BE04_email_tidak_valid_ditolak(): void
    {
        $r = $this->menginap();
        $this->kirim($r, 'rahmat@gmial.com')->assertStatus(422)->assertJsonValidationErrors('email');
        $this->kirim($r, 'bukan-email')->assertStatus(422)->assertJsonValidationErrors('email');
        $this->kirim($r, '')->assertStatus(422)->assertJsonValidationErrors(['email' => 'Isi email penerima.']);
        // Tanpa token: tidak ditemukan
        $this->postJson(route('reservasi.email', ['kode' => $r->reservation_code]), ['email' => 'rahmat@gmail.com'])->assertNotFound();
        Mail::assertNothingSent();
    }
}
