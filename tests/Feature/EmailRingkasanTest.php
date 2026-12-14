<?php

namespace Tests\Feature;

use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\Setting;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Email ringkasan reservasi (RingkasanReservasi): kerangka tabel, logo tersemat, isi per jenis, dan kalimat ubah/batal. */
class EmailRingkasanTest extends TestCase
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
    }

    private function terkonfirmasi(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
        (new PembayaranMidtrans)->terapkan(['order_id' => $r->awalanMidtrans().'-AAAA', 'transaction_status' => 'settlement', 'payment_type' => 'qris',
            'gross_amount' => (string) $r->dp_amount_required, 'settlement_time' => '2026-10-06 10:05:00']);

        return $r->fresh();
    }

    private function teks(RingkasanReservasi $m): string
    {
        return html_entity_decode(strip_tags($m->render()));
    }

    public function test_ER01_kalimat_ubah_batal_sebelum_dan_sesudah_batas(): void
    {
        $r = $this->terkonfirmasi();
        $sebelum = 'Ubah tanggal paling lambat Senin, 19 Okt 2026 pukul 14.00 WITA. Batal paling lambat Senin, 19 Okt 2026 pukul 14.00 WITA: uang muka dikembalikan penuh.';
        $this->assertSame($sebelum, ReservasiService::teksUbahBatal($r));
        $this->assertStringContainsString('Ubah atau batal: '.$sebelum, $this->teks(RingkasanReservasi::uangMuka($r)));

        Carbon::setTestNow('2026-10-19 14:01:00');
        $lewat = 'Batas perubahan dan pembatalan dengan pengembalian (Senin, 19 Okt 2026 pukul 14.00 WITA) sudah lewat. Uang muka tidak dikembalikan bila dibatalkan atau tidak datang.';
        $this->assertSame($lewat, ReservasiService::teksUbahBatal($r));
        $this->assertStringContainsString($lewat, $this->teks(RingkasanReservasi::uangMuka($r)));
        // WA uang muka diterima: kalimat bagian UBAH ATAU BATAL (ReservasiService::teksUbahBatalWa)
        $this->assertStringContainsString('Batas pembatalan gratis (Senin, 19 Okt 2026 pukul 14.00 WITA) sudah lewat. Bila dibatalkan atau tidak datang, uang muka hangus.',
            app(NotifikasiReservasi::class)->teksUangMukaDiterima($r));
    }

    public function test_ER02_batas_ubah_lewat_tetapi_batal_belum(): void
    {
        Setting::set('reschedule_min_days', '3');
        $r = $this->terkonfirmasi();
        Carbon::setTestNow('2026-10-18 09:00:00');

        $this->assertSame('Batas ubah tanggal (Sabtu, 17 Okt 2026 pukul 14.00 WITA) sudah lewat. '
            .'Batal paling lambat Senin, 19 Okt 2026 pukul 14.00 WITA: uang muka dikembalikan penuh.', ReservasiService::teksUbahBatal($r));
    }

    public function test_ER03_isi_email_pemesan_lengkap_dan_bagikan_tanpa_pembayaran(): void
    {
        $r = $this->terkonfirmasi();
        $pemesan = RingkasanReservasi::uangMuka($r, ['%PDF-1.4', 'Nota.pdf']);
        $teks = $this->teks($pemesan);
        foreach ([
            'Reservasi terkonfirmasi', 'Kamar Anda sudah kami siapkan',
            'Halo Rizky, uang muka Rp360.000 sudah kami terima. Simpan email ini sebagai bukti pemesanan.',
            'Kode reservasi', $r->reservation_code, 'Jadwal menginap', 'Selasa, 20 Okt 2026', 'mulai 14.00 WITA', '2 malam',
            'Kamis, 22 Okt 2026', 'paling lambat 12.00 WITA', 'Kamar', 'tanpa tambahan', 'Rp720.000',
            'Pembayaran', 'Total menginap', 'Uang muka · QRIS · 6 Okt, 10.05 WITA', '−Rp360.000', 'Sisa dibayar di resepsionis',
            'Nota INV/2026/10/0001 terlampir dalam bentuk PDF.', 'Saat check-in',
            "Sebutkan kode reservasi {$r->reservation_code} di resepsionis.", 'Kelola reservasi', 'Petunjuk arah',
            'Wisma Trans · Jln. Soekarno Hatta No. 17, Malili, Luwu Timur, Sulawesi Selatan', 'Resepsionis 24 jam · Telepon/WhatsApp 0822-9222-4111',
            'Email ini dikirim otomatis. Balas email ini atau hubungi WhatsApp bila ada pertanyaan.',
        ] as $s) {
            $this->assertStringContainsString($s, $teks, $s);
        }
        // Tanpa kode kamar; laundry baru bisa dipesan setelah check-in
        $this->assertStringNotContainsString('Kode kamar', $teks);
        $this->assertStringContainsString('Laundry dapat dipesan setelah check-in.', $teks);
        // Poin KTP dan early check-in tidak ikut di email
        $this->assertStringNotContainsString('Bawa KTP', $teks);
        $this->assertStringNotContainsString('Early check-in', $teks);
        $html = $pemesan->render();
        $this->assertStringContainsString('Reservasi '.$r->reservation_code.' terkonfirmasi · 20 Okt 2026 – 22 Okt 2026', $html); // preheader
        $this->assertStringContainsString('role="presentation" width="600"', $html);
        $this->assertStringNotContainsString('display: flex', $html);
        $this->assertStringNotContainsString('display: grid', $html);
        $this->assertStringContainsString($r->urlStatus(), $html);

        $bagikan = RingkasanReservasi::bagikan($r, URL::signedRoute('reservasi.lihat', ['kode' => $r->reservation_code]));
        $teks = $this->teks($bagikan);
        $this->assertStringContainsString('Rizky Pratama membagikan reservasi ini', $teks);
        $this->assertStringContainsString('Lihat detail reservasi', $teks);
        foreach (['Pembayaran', 'Total menginap', 'Rp', 'Ubah atau batal', 'Kelola reservasi'] as $s) {
            $this->assertStringNotContainsString($s, $teks, $s);
        }
        $this->assertNull($bagikan->pembayaran());
    }

    public function test_ER04_logo_tersemat_sebagai_lampiran_inline_dan_ada_versi_teks(): void
    {
        $r = $this->terkonfirmasi();
        // Kirim sungguhan lewat transport array (bukan Mail::fake) agar pesan MIME-nya bisa diperiksa
        Mail::swap(new MailManager($this->app));
        config(['mail.default' => 'array']);
        Mail::to('rizky@contoh.id')->send(RingkasanReservasi::uangMuka($r));

        $pesan = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->getOriginalMessage();
        $inline = collect($pesan->getAttachments())->filter(fn ($a) => $a->getDisposition() === 'inline');
        // Logo dan QR reservasi (PNG inline/CID, bukan data URI)
        $this->assertCount(2, $inline);
        $this->assertSame(['image/png', 'image/png'], $inline->map(fn ($a) => $a->getMediaType().'/'.$a->getMediaSubtype())->values()->all());
        $this->assertStringContainsString('alt="QR reservasi '.$r->reservation_code.'"', $pesan->getHtmlBody());
        $this->assertStringNotContainsString('data:image', $pesan->getHtmlBody());
        $this->assertStringContainsString('src="cid:', $pesan->getHtmlBody());
        $this->assertStringContainsString('alt="Wisma Trans"', $pesan->getHtmlBody());
        $this->assertStringNotContainsString('localhost/ds/logo', $pesan->getHtmlBody());
        // Versi teks biasa
        $this->assertStringContainsString('Kode reservasi: '.$r->reservation_code, $pesan->getTextBody());
        $this->assertStringContainsString('Kelola reservasi: '.$r->urlStatus(), $pesan->getTextBody());
    }

    public function test_ER05_tautan_peta_dari_pengaturan_kosong_menyembunyikan_tombol(): void
    {
        $r = $this->terkonfirmasi();
        Setting::set('maps_url', '');
        Setting::set('hotel_phone', '0811-1111-2222');
        Setting::set('hotel_address', 'Jl. Contoh No. 1, Malili');

        $teks = $this->teks(RingkasanReservasi::uangMuka($r));
        $this->assertStringNotContainsString('Petunjuk arah', $teks);
        $this->assertStringContainsString('Resepsionis 24 jam · Telepon/WhatsApp 0811-1111-2222', $teks);
        $this->assertStringContainsString('Wisma Trans · Jl. Contoh No. 1, Malili', $teks);
    }

    /** Reservasi online Standard Twin Single 3 dewasa + 1 anak dengan extra bed (termasuk sarapan 1 orang) dan 1 sarapan tambahan, belum dibayar. */
    private function menungguBayar(): Reservation
    {
        Service::create(['code' => 'EXB01', 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        Service::create(['code' => 'SRP01', 'name' => 'Sarapan Tambahan', 'category' => 'fnb', 'menu_group' => 'Paket', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 80000, 'is_active' => true]);
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);
        $std = $this->tipe('STD')->id;

        return app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$std => 1], null,
            [$std => [['extra' => 1, 'sarapan' => 1]]], [$std => ['twin_single']], [$std => [['dewasa' => 3, 'anak' => 1]]]);
    }

    /** Kirim lewat transport array (bukan Mail::fake) supaya HTML dan teks biasanya bisa diperiksa. */
    private function kirimSungguhan(RingkasanReservasi $m)
    {
        Mail::swap(new MailManager($this->app));
        config(['mail.default' => 'array']);
        Mail::to('rizky@contoh.id')->send($m);

        return Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    }

    public function test_ER06_reservasi_dibuat_mengirim_email_menunggu_pembayaran(): void
    {
        $r = $this->menungguBayar();
        $this->assertSame('pending_payment', $r->status);
        app(NotifikasiReservasi::class)->dibuat($r);

        Mail::assertSent(RingkasanReservasi::class, fn (RingkasanReservasi $m) => $m->hasTo('rizky@contoh.id')
            && $m->subjek === 'Selesaikan pembayaran uang muka · '.$r->reservation_code);
        Notification::assertNothingSent(); // bukan lagi PesanReservasi

        $m = RingkasanReservasi::menungguBayar($r);
        $dp = 'Rp'.number_format((float) $r->dp_amount_required, 0, ',', '.');
        $this->assertSame('2026-10-07 10:00', $r->dp_due_at->format('Y-m-d H:i'));
        $this->assertSame("Bayar {$dp} sebelum 7 Okt 2026, 10.00 WITA", $m->isi['preheader']);

        $teks = $this->teks($m);
        foreach ([
            'Menunggu pembayaran', 'Satu langkah lagi, Rizky',
            "Reservasi {$r->reservation_code} sudah kami terima dan kamar kami tahan untuk Anda. Selesaikan pembayaran uang muka agar reservasi terkonfirmasi.",
            'Uang muka 50%', $dp, 'Bayar sebelum Rabu, 7 Okt 2026 pukul 10.00 WITA', 'Bayar uang muka',
            'QRIS, virtual account, kartu kredit/debit, e-wallet, atau gerai ritel',
            'Jadwal menginap', 'Selasa, 20 Okt 2026', 'Kamis, 22 Okt 2026',
            'Standard Room · Twin Single', '3 dewasa, 1 anak · sarapan untuk 4 orang', 'Extra bed × 1', 'Sarapan tambahan 1 orang',
            'Pembayaran', 'Total menginap', 'Uang muka (bayar sekarang)', 'Sisa dibayar di resepsionis',
            'Akses cek pesanan', 'Kode reservasi', $r->reservation_code,
            'Token untuk cek pesanan dan memesan layanan dikirim setelah reservasi terkonfirmasi.',
            'Bila uang muka belum dibayar sampai batas waktu, reservasi dibatalkan otomatis dan kamar dilepas untuk tamu lain.',
            'Tombol tidak bisa diklik? Buka tautan ini: '.$r->urlStatus(),
        ] as $s) {
            $this->assertStringContainsString($s, $teks, $s);
        }
        $this->assertMatchesRegularExpression('/Kamar \d{3} · Standard Room · Twin Single/', $teks);
        // Belum terkonfirmasi: tanpa Saat check-in, ubah/batal, dan kalimat kasur dijamin
        foreach (['Kode kamar', 'Saat check-in', 'Ubah atau batal', 'dijamin saat menginap', 'Kelola reservasi', 'Petunjuk arah'] as $s) {
            $this->assertStringNotContainsString($s, $teks, $s);
        }
        // Persen uang muka dari pengaturan
        Setting::set('dp_min_percent', 30);
        $this->assertStringContainsString('Uang muka 30%', $this->teks(RingkasanReservasi::menungguBayar($r)));
    }

    public function test_ER07_menunggu_pembayaran_ikon_tersemat_dan_versi_teks(): void
    {
        $r = $this->menungguBayar();
        $pesan = $this->kirimSungguhan(RingkasanReservasi::menungguBayar($r));

        // Logo dan ikon jam disematkan; tanpa emoji
        $inline = collect($pesan->getAttachments())->filter(fn ($a) => $a->getDisposition() === 'inline');
        $this->assertCount(2, $inline);
        $html = $pesan->getHtmlBody();
        $this->assertStringContainsString('role="presentation" width="600"', $html);
        $this->assertDoesNotMatchRegularExpression('/[\x{1F300}-\x{1FAFF}\x{2600}-\x{27BF}]/u', $html);

        $teks = $pesan->getTextBody();
        $urutan = ['MENUNGGU PEMBAYARAN', 'Satu langkah lagi, Rizky', 'UANG MUKA 50%: Rp', 'Bayar sebelum Rabu, 7 Okt 2026 pukul 10.00 WITA',
            'Bayar uang muka: '.$r->urlStatus(), 'JADWAL MENGINAP', 'KAMAR', 'Tambahan: Extra bed × 1, Sarapan tambahan 1 orang', 'PEMBAYARAN',
            'Uang muka (bayar sekarang): Rp', 'AKSES CEK PESANAN', 'Kode reservasi: '.$r->reservation_code, 'Token untuk cek pesanan dan memesan layanan dikirim setelah reservasi terkonfirmasi.', 'dibatalkan otomatis', 'Tombol tidak bisa diklik?'];
        $pos = -1;
        foreach ($urutan as $s) {
            $baru = strpos($teks, $s, $pos + 1);
            $this->assertNotFalse($baru, $s);
            $this->assertGreaterThan($pos, $baru, $s);
            $pos = $baru;
        }
        $this->assertStringNotContainsString('SAAT CHECK-IN', $teks);
    }

    public function test_ER08_pengajuan_instansi_memakai_template_baru_tanpa_uang_muka(): void
    {
        $pic = Customer::create(['full_name' => 'Fajar Nugroho', 'phone' => '081277700011', 'email' => 'fajar@pln.test']);
        $r = app(ReservasiService::class)->ajukanInstansi($pic, null, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), 3, 'Rapat kerja', null);
        $this->assertSame('waiting_approval', $r->status);
        app(NotifikasiReservasi::class)->dibuat($r);

        Mail::assertSent(RingkasanReservasi::class, fn (RingkasanReservasi $m) => $m->hasTo('fajar@pln.test')
            && $m->subjek === "Pengajuan reservasi {$r->reservation_code} sedang kami periksa" && $m->isi['jenis'] === 'pengajuan_diterima');
        Notification::assertNothingSent();

        $m = RingkasanReservasi::pengajuanDiterima($r);
        $teks = $this->teks($m);
        foreach (['Pengajuan diterima', 'Pengajuan Anda sedang kami periksa', 'Manager kami memeriksa ketersediaan kamar dan akan menghubungi narahubung',
            'Jadwal menginap', 'Selasa, 20 Okt 2026', '3 kamar diajukan', 'Akses cek pesanan', 'Token untuk cek pesanan dan memesan layanan dikirim setelah reservasi terkonfirmasi.', 'Cek pengajuan'] as $s) {
            $this->assertStringContainsString($s, $teks, $s);
        }
        foreach (['Uang muka', 'Bayar sebelum', 'dibatalkan otomatis', 'Rp', 'Saat check-in', 'Kode kamar', 'Ubah atau batal', $r->token()] as $s) {
            $this->assertStringNotContainsString($s, $teks, $s);
        }
        $this->assertNull($m->pembayaran());

        $teksBiasa = $this->kirimSungguhan($m)->getTextBody();
        $this->assertStringContainsString('PENGAJUAN DITERIMA', $teksBiasa);
        $this->assertStringContainsString('Cek pengajuan: '.$r->urlStatus(), $teksBiasa);
        $this->assertStringContainsString('AKSES CEK PESANAN', $teksBiasa);
    }
}
