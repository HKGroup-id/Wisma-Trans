<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\UbahReservasi;
use App\Livewire\Tamu\PesanLaundry;
use App\Mail\RingkasanReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\AksesReservasi;
use App\Services\Reservasi\ReservasiService;
use App\Support\QrReservasi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * QR reservasi (URL halaman reservasi bertoken), pengalihan staf saat URL dibuka, pencarian Check-in dengan kode/nama/URL QR,
 * verifikasi nomor WhatsApp pemesan untuk Resto/Laundry, dan pilihan kamar Ubah Reservasi tanpa kamar terpakai.
 */
class QrReservasiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private ReservasiService $reservasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        config(['services.fonnte.token' => 'uji-token', 'services.midtrans.server_key' => null]);
        Http::fake();
        Mail::fake();
        Carbon::setTestNow('2026-10-06 10:00:00');
        $this->reservasi = app(ReservasiService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Reservasi langsung terkonfirmasi (Rizky Pratama, kamar 209). */
    private function terkonfirmasi(string $masuk = '2026-10-06', string $keluar = '2026-10-08', string $kamar = '209'): Reservation
    {
        $c = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);

        return $this->reservasi->buatLangsung($c, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), [$this->kamar($kamar)->id], $this->akun('fo'))->fresh();
    }

    public function test_QR01_url_qr_staf_ke_check_in_tamu_ke_halaman_reservasi_token_salah_ditolak(): void
    {
        $r = $this->terkonfirmasi();
        $url = QrReservasi::url($r);
        $this->assertSame(route('reservasi.status', ['kode' => $r->reservation_code, 't' => $r->access_token]), $url);

        // Staf FO: diarahkan ke halaman Check-in dengan reservasi itu terbuka
        $this->actingAs($this->akun('fo'))->get($url)->assertRedirect(route('staf.check-in', ['proses' => $r->reservation_code]));
        Livewire::actingAs($this->akun('fo'))->withQueryParams(['proses' => $r->reservation_code])->test(CheckIn::class)
            ->assertSet('selectedId', $r->id);
        // Token salah tetap ditolak, juga untuk staf
        $this->actingAs($this->akun('fo'))->get(route('reservasi.status', ['kode' => $r->reservation_code, 't' => 'SALAH123']))->assertNotFound();

        // Tamu (tidak login staf): halaman reservasi tamu dengan kotak QR reservasi
        $this->sebagaiTamu()->get($url)->assertOk()->assertSee('data-qr-reservasi', false)->assertSee('QR reservasi')
            ->assertSee(QrReservasi::KETERANGAN)->assertSee('<svg', false);
        $this->get(route('reservasi.status', ['kode' => $r->reservation_code, 't' => 'SALAH123']))->assertNotFound();

        // Staf membuka QR reservasi yang sedang menginap: detail reservasi staf
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        $this->reservasi->checkIn($r, [], false, null, $this->akun('fo'));
        $this->actingAs($this->akun('fo'))->get($url)->assertRedirect(route('staf.reservasi.detail', ['kode' => $r->reservation_code]));
    }

    public function test_QR02_qr_tidak_tampil_sebelum_terkonfirmasi_dan_wa_hanya_tautan(): void
    {
        $tamu = Customer::create(['full_name' => 'Dian Permata', 'phone' => '081388776655', 'email' => 'dian@contoh.id']);
        $r = $this->reservasi->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
        $this->assertFalse(QrReservasi::boleh($r));
        $this->get($r->urlStatus())->assertOk()->assertDontSee('data-qr-reservasi', false);

        // WhatsApp reservasi langsung: tanpa gambar, hanya tautan dan ajakan membuka QR
        $langsung = $this->terkonfirmasi('2026-10-10', '2026-10-11', '210');
        $teks = app(NotifikasiReservasi::class)->teksReservasiLangsung($langsung);
        $this->assertStringContainsString($langsung->urlStatus(), $teks);
        $this->assertStringContainsString(QrReservasi::TEKS_WA, $teks);
    }

    public function test_QR03_email_bukti_setelah_dp_lunas_memuat_qr_inline_email_menunggu_dp_tidak(): void
    {
        Mail::swap(new MailManager($this->app));
        config(['mail.default' => 'array']);
        $tamu = Customer::create(['full_name' => 'Dian Permata', 'phone' => '081388776655', 'email' => 'dian@contoh.id']);
        $r = $this->reservasi->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('STD')->id => 1]);
        $kirim = function (RingkasanReservasi $m) {
            Mail::to('dian@contoh.id')->send($m);

            return Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        };

        // Menunggu uang muka: tanpa QR
        $menunggu = $kirim(RingkasanReservasi::menungguBayar($r));
        $this->assertStringNotContainsString('QR reservasi', $menunggu->getHtmlBody());
        $this->assertCount(0, collect($menunggu->getAttachments())->filter(fn ($a) => $a->getFilename() === 'qr-reservasi.png'));

        // Uang muka lunas: QR sebagai PNG inline (CID), bukan data URI
        $r->update(['status' => 'confirmed']);
        $lunas = $kirim(RingkasanReservasi::uangMuka($r->fresh()));
        $qr = collect($lunas->getAttachments())->filter(fn ($a) => $a->getFilename() === 'qr-reservasi.png');
        $this->assertCount(1, $qr);
        $this->assertSame(['inline', 'image/png'], [$qr->first()->getDisposition(), $qr->first()->getMediaType().'/'.$qr->first()->getMediaSubtype()]);
        $this->assertStringStartsWith("\x89PNG", $qr->first()->getBody());
        $this->assertStringContainsString('alt="QR reservasi '.$r->reservation_code.'"', $lunas->getHtmlBody());
        $this->assertStringNotContainsString('data:image', $lunas->getHtmlBody());
        $this->assertStringContainsString(QrReservasi::KETERANGAN, $lunas->getHtmlBody());
    }

    public function test_QR04_pencarian_check_in_kode_nama_sebagian_dan_url_qr(): void
    {
        $r = $this->terkonfirmasi();
        $lain = $this->reservasi->buatLangsung(Customer::create(['full_name' => 'Agus Salim', 'phone' => '081288800022']),
            CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-07'), [$this->kamar('210')->id], $this->akun('fo'));
        $layar = fn () => Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)
            ->assertSee('Kode reservasi, nama pemesan, nomor HP, atau pindai QR')->assertSee('Kode, nama, atau no. HP')->assertSee('data-tombol-pindai-qr', false);
        $kode = fn ($l) => $l->viewData('daftar')->pluck('reservation_code')->all();

        // Kode lengkap atau angka saja, dan nama sebagian tanpa peka huruf besar/kecil
        $this->assertSame([$r->reservation_code], $kode($layar()->set('cari', $r->reservation_code)));
        $this->assertSame([$r->reservation_code], $kode($layar()->set('cari', substr($r->reservation_code, 4))));
        $this->assertSame([$r->reservation_code], $kode($layar()->set('cari', 'rizky pra')));
        $this->assertSame([$lain->reservation_code], $kode($layar()->set('cari', 'SALIM')));

        // URL QR (pemindai USB atau tempelan): token dicocokkan, kolom cari berisi kode, reservasi langsung dibuka
        $l = $layar()->set('cari', QrReservasi::url($r))->assertHasNoErrors()
            ->assertSet('cari', $r->reservation_code)->assertSet('selectedId', $r->id);
        $this->assertStringNotContainsString((string) $r->access_token, (string) $l->get('cari'));
        // URL dengan token salah ditolak
        $layar()->set('cari', route('reservasi.status', ['kode' => $r->reservation_code, 't' => 'SALAH123']))
            ->assertHasErrors('cari')->assertSet('cari', '')->assertSet('selectedId', null);
    }

    public function test_QR05_verifikasi_nomor_whatsapp_pemesan_untuk_resto_dan_laundry(): void
    {
        $r = $this->terkonfirmasi();
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        $this->reservasi->checkIn($r, [], false, null, $this->akun('fo'));
        $r = $r->fresh();
        $baris = $r->rooms()->where('status', 'checked_in')->sole();
        $verifikasi = fn (string $hp) => $this->postJson(route('resto.verifikasi-hp'), ['kode' => $r->reservation_code, 'hp' => $hp]);

        // Token cocok lewat tautan: Resto meminta nomor WhatsApp pemesan (petunjuk tersamar), pesanan ditahan
        $this->get(route('menu', ['reservasi' => $r->reservation_code, 't' => $r->access_token]))->assertOk()
            ->assertViewHas('reservasi', fn ($d) => $d->first()['perluHp'] === true && $d->first()['petunjukHp'] === '0812•••••022')
            ->assertSee(AksesReservasi::MINTA_HP)->assertDontSee('081299110022');
        $this->postJson(route('resto.pesan'), ['items' => [], 'reservation_room_id' => $baris->id, 'tagih' => 'kamar', 'serving_type' => 'room_service'])
            ->assertStatus(422)->assertJsonPath('pesan', AksesReservasi::PERLU_HP);
        Livewire::test(PesanLaundry::class)->assertSee('data-verifikasi-hp', false);

        // Nomor lain ditolak; nomor pemesan (format apa pun) cocok
        $verifikasi('081211112222')->assertStatus(422)->assertJsonPath('pesan', AksesReservasi::HP_SALAH);
        $verifikasi('+62 812-9911-0022')->assertOk()->assertJsonPath('reservasi.0.perluHp', false);
        $this->assertTrue(app(AksesReservasi::class)->hpTerverifikasi($r));

        // Laundry tidak meminta ulang dalam sesi yang sama
        Livewire::test(PesanLaundry::class)->assertDontSee('data-verifikasi-hp', false)->assertSee('Kamar 209');
    }

    public function test_QR06_batas_lima_nomor_salah_per_15_menit(): void
    {
        $r = $this->terkonfirmasi();
        $this->get(route('menu', ['reservasi' => $r->reservation_code, 't' => $r->access_token]))->assertOk();
        for ($i = 1; $i <= AksesReservasi::BATAS_HP; $i++) {
            $this->postJson(route('resto.verifikasi-hp'), ['kode' => $r->reservation_code, 'hp' => '08121111222'.$i])
                ->assertStatus(422)->assertJsonPath('pesan', AksesReservasi::HP_SALAH);
        }
        // Percobaan ke-6 dalam 15 menit ditolak walau nomornya benar
        $this->postJson(route('resto.verifikasi-hp'), ['kode' => $r->reservation_code, 'hp' => '081299110022'])
            ->assertStatus(429)->assertJsonPath('pesan', fn ($p) => str_starts_with($p, 'Terlalu banyak percobaan.'));
        $this->assertFalse(app(AksesReservasi::class)->hpTerverifikasi($r));

        // Setelah 15 menit boleh lagi
        $this->travel(16)->minutes();
        $this->postJson(route('resto.verifikasi-hp'), ['kode' => $r->reservation_code, 'hp' => '081299110022'])->assertOk();
    }

    public function test_QR07_ubah_reservasi_tanpa_kamar_terpakai_tetapi_kamar_milik_reservasi_tetap_tampil(): void
    {
        $tamu = Customer::create(['full_name' => 'Dian Permata', 'phone' => '081388776655']);
        $r = $this->reservasi->buatLangsung($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->kamar('209')->id], $this->akun('fo'));
        // Semua kamar VIP terpakai reservasi lain pada tanggal yang sama
        $vip = Room::where('room_type_id', $this->tipe('VIP')->id)->where('is_active', true)->pluck('id')->all();
        $this->reservasi->buatLangsung(Customer::create(['full_name' => 'Agus Salim', 'phone' => '081288800022']),
            CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), $vip, $this->akun('fo'));

        $layar = Livewire::actingAs($this->akun('fo'))->test(UbahReservasi::class, ['reservasi' => $r]);
        $baris = $r->kamarBerlaku()->first();
        $pilihan = collect($layar->viewData('pilihanBaris')[$baris->id]);
        $milik = $this->tipe('DLX')->id.'|'.$this->kamar('209')->bed_type;
        $this->assertTrue($pilihan->has($milik));
        $this->assertSame($milik, $layar->get("kamar.{$baris->id}.pilihan"));
        $this->assertFalse($pilihan->keys()->contains(fn ($k) => str_starts_with($k, $this->tipe('VIP')->id.'|')));
        $this->assertTrue($pilihan->every(fn ($p, $k) => $p['sisa'] > 0 || $k === $milik));
        $layar->assertDontSee('Kotor')->assertDontSee('Dibersihkan');
    }
}
