<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Livewire\Staf\Reservasi\UbahInstansi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\Reservation;
use App\Notifications\PesanReservasi;
use App\Services\Keuangan\PembayaranService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Support\KetentuanReservasi;
use App\Support\KontakWisma;
use App\Support\RingkasanPembayaran;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Perubahan reservasi instansi aturan baru sebelum check-in (hanya Manager): yang bertambah dibayar (kekurangan uang muka,
 * tanpa batas jam, check-in ditolak sampai lunas), yang berkurang ditahan (tanpa pengembalian dana sekarang, mengurangi
 * tagihan saat check-out, sisanya lebih bayar). Contoh: 5 Standard × 10 malam @ Rp300.000, uang muka 7 malam Rp10.500.000.
 * Waktu acuan: Selasa, 6 Okt 2026 pukul 10.00 WITA.
 */
class PerubahanInstansiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const KAMAR = ['101', '102', '104', '106', '107'];

    private ReservasiService $layanan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->layanan = app(ReservasiService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function setelan(string $kunci, string $nilai, string $tipe = 'integer'): void
    {
        DB::table('settings')->updateOrInsert(['setting_key' => $kunci], ['value' => $nilai, 'type' => $tipe]);
        Cache::forget('settings.all');
    }

    /** Disetujui Manager dengan harga Rp300.000 (Deluxe Rp460.000), lalu uang muka dibayar. */
    private function instansi(string $masuk = '2026-10-20', string $keluar = '2026-10-30', array $nomor = self::KAMAR, string $hp = '081455500006'): Reservation
    {
        // Hak penuh (instansi terverifikasi dan PIC dikonfirmasi): 10 malam melebihi batas tanpa hak penuh (7 malam)
        $i = Institution::firstOrCreate(['name' => 'PT PLN UP3 Palopo'], ['address' => 'Jl. Andi Djemma', 'default_billing_scheme' => 'upfront', 'verified_at' => now()]);
        $this->picOtomatisDikonfirmasi($i);
        $pic = Customer::firstOrCreate(['phone' => $hp], ['full_name' => 'Fajar Nugroho', 'email' => $hp.'@pln.test']);
        $r = $this->layanan->ajukanInstansi($pic, $i, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), count($nomor), 'Pemeliharaan jaringan', null);
        $kamar = collect($nomor)->map(fn ($n) => ['room_id' => $this->kamar($n)->id, 'price' => $this->kamar($n)->room_type_id === 1 ? 300000 : 460000])->all();
        $this->layanan->setujui($r, $i, $kamar, 'upfront', 'tamu_bayar', null, $this->akun('manager'));

        return $this->bayarUangMukaInstansi($r)->load('rooms', 'stayInvoice');
    }

    private function ids(array $nomor): array
    {
        return collect($nomor)->map(fn ($n) => $this->kamar($n)->id)->all();
    }

    private function ubah(Reservation $r, array $nomor, string $masuk = '2026-10-20', string $keluar = '2026-10-30', ?string $alasan = null): array
    {
        return $this->layanan->ubahInstansi($r->fresh(), CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), $this->ids($nomor), $this->akun('manager'), $alasan);
    }

    private function galat(callable $aksi): array
    {
        try {
            $aksi();
        } catch (ValidationException $e) {
            return collect($e->errors())->flatten()->all();
        }
        $this->fail('Seharusnya ditolak');
    }

    private function checkIn(Reservation $r): void
    {
        $r = $r->fresh();
        $this->layanan->checkIn($r, [], false, null, $this->akun('fo'), $r->kodeBuktiMentah());
    }

    public function test_PI01_tambah_satu_kamar_kurang_bayar_tanpa_batas_jam_check_in_ditolak_sampai_lunas(): void
    {
        $r = $this->instansi();
        $this->assertSame('confirmed', $r->status);
        $this->assertEquals(10500000, (float) $r->dp_amount_required);

        $rincian = $this->ubah($r, [...self::KAMAR, '108']);
        $r->refresh();
        $this->assertSame('confirmed', $r->status);
        $this->assertEquals(12600000, (float) $r->dp_amount_required);
        $this->assertSame(2100000.0, ReservasiService::kekuranganUangMuka($r));
        $this->assertSame(0.0, ReservasiService::saldoDitahan($r));
        $this->assertContains('tambah Kamar 108 Standard', array_map(fn ($x) => preg_replace('/\s+/', ' ', $x), $rincian));
        $this->assertTrue($r->logs()->where('note', 'like', 'Uang muka setelah perubahan: uang muka wajib Rp10.500.000 → Rp12.600.000; kurang bayar Rp2.100.000%')->exists());

        // Tanpa batas jam dan tanpa batal otomatis: penjadwal uang muka kedaluwarsa tidak menyentuhnya
        Carbon::setTestNow('2026-10-19 23:00:00');
        $this->assertSame([], $this->layanan->batalkanKedaluwarsa());
        $this->assertSame('confirmed', $r->fresh()->status);

        // Halaman PIC menampilkan kekurangan; Ringkasan pembayaran check-in juga
        $this->get($r->urlStatus())->assertOk()->assertSee('Ada tambahan pembayaran Rp2.100.000 karena pesanan bertambah. Mohon dilunasi sebelum check-in.');
        $ringkas = RingkasanPembayaran::dariReservasi($r->fresh()->load('stayInvoice.payments', 'request'));
        $this->assertSame(['jenis' => 'kurang', 'teks' => 'Uang muka masih kurang Rp2.100.000. Minta tamu melunasi dulu, setelah itu check-in bisa dilanjutkan.'], $ringkas['perubahan']);

        Carbon::setTestNow('2026-10-20 14:00:00');
        $this->assertSame(['Uang muka masih kurang Rp2.100.000. Minta tamu melunasi dulu, setelah itu check-in bisa dilanjutkan.'], $this->galat(fn () => $this->checkIn($r)));

        // Staf mencatat lewat Catat pembayaran: dicatat sebagai uang muka, lalu check-in boleh
        app(PembayaranService::class)->catatManual(app(FolioService::class)->notaMenginap($r->fresh()), 2100000, 'bank_transfer', 'settlement', $this->akun('fo'), 'Kekurangan uang muka');
        $this->assertSame(0.0, ReservasiService::kekuranganUangMuka($r->fresh()));
        $this->assertSame(12600000.0, $r->fresh()->dpDibayar());
        $this->checkIn($r);
        $this->assertSame('checked_in', $r->fresh()->status);
    }

    public function test_PI02_kurangi_jadi_tiga_kamar_saldo_ditahan_tanpa_pengembalian_lalu_lebih_bayar_saat_check_out(): void
    {
        $r = $this->instansi();
        $this->ubah($r, ['101', '102', '104']);
        $r->refresh();
        $this->assertEquals(6300000, (float) $r->dp_amount_required);
        $this->assertSame(4200000.0, ReservasiService::saldoDitahan($r));
        $this->assertSame(0, Payment::where('transaction_type', 'refund')->whereIn('invoice_id', $r->invoices()->select('id'))->count());
        $this->assertEquals(10500000, (float) $r->stayInvoice->fresh()->paid_amount);
        $this->assertSame(['101', '102', '104'], $r->kamarBerlaku()->map(fn ($b) => $b->room->room_number)->sort()->values()->all());
        $this->assertTrue($r->logs()->where('note', 'like', '%saldo ditahan Rp4.200.000%')->exists());

        $this->get($r->urlStatus())->assertOk()->assertSee('Kami menyimpan kelebihan uang Anda Rp4.200.000. Uang ini otomatis mengurangi tagihan saat check-out.');
        $this->assertSame('saldo', RingkasanPembayaran::dariReservasi($r->fresh()->load('stayInvoice.payments', 'request'))['perubahan']['jenis']);

        // Check-out: tagihan 3 × 10 × Rp300.000 = Rp9.000.000 dikurangi pembayaran Rp10.500.000, sisanya lebih bayar
        Carbon::setTestNow('2026-10-20 14:00:00');
        $this->checkIn($r);
        Carbon::setTestNow('2026-10-30 11:00:00');
        $folio = app(FolioService::class)->rincian($r->fresh());
        $this->assertSame(0.0, $folio['sisa']);
        $this->assertSame(1500000.0, $folio['lebih']);
    }

    public function test_PI03_naik_tipe_kurang_bayar_turun_tipe_saldo_ditahan(): void
    {
        $r = $this->instansi();
        $rincian = $this->ubah($r, ['101', '102', '104', '107', '111']);
        $this->assertSame(1120000.0, ReservasiService::kekuranganUangMuka($r->fresh()));
        $this->assertNotEmpty(array_filter($rincian, fn ($x) => str_starts_with($x, 'Kamar 106 Standard') && str_contains($x, '→ Kamar 111')));
        $this->assertEquals(460000, (float) $r->rooms()->where('room_id', $this->kamar('111')->id)->value('price_per_night'));

        // Turun tipe: 4 Standard + 1 Deluxe dibayar Rp11.620.000, Deluxe diganti Standard (harga kesepakatan Rp300.000)
        $turun = $this->instansi('2026-10-20', '2026-10-30', ['108', '109', '110', '105', '112'], '081455500007');
        $this->assertEquals(11620000, (float) $turun->dp_amount_required);
        $this->ubah($turun, ['108', '109', '110', '105', '106']);
        $this->assertSame(1120000.0, ReservasiService::saldoDitahan($turun->fresh()));
        $this->assertSame(0.0, ReservasiService::kekuranganUangMuka($turun->fresh()));
    }

    public function test_PI04_tiga_malam_lunas_menjadi_sepuluh_malam_kurang_bayar_dipersingkat_saldo_ditahan(): void
    {
        $r = $this->instansi('2026-10-20', '2026-10-23');
        $this->assertEquals(4500000, (float) $r->dp_amount_required);
        $this->ubah($r, self::KAMAR, '2026-10-20', '2026-10-30');
        $this->assertSame(6000000.0, ReservasiService::kekuranganUangMuka($r->fresh()));

        $panjang = $this->instansi('2026-10-20', '2026-10-30', ['108', '109', '110', '105', '111'], '081455500007');
        $dibayar = $panjang->dpDibayar();
        $this->ubah($panjang, ['108', '109', '110', '105', '111'], '2026-10-20', '2026-10-23');
        $baru = $panjang->fresh();
        $this->assertEquals((float) $baru->stayInvoice->total_amount, (float) $baru->dp_amount_required);
        $this->assertSame($dibayar - (float) $baru->dp_amount_required, ReservasiService::saldoDitahan($baru));
        $this->assertSame(0, Payment::where('transaction_type', 'refund')->whereIn('invoice_id', $baru->invoices()->select('id'))->count());
    }

    public function test_PI05_hanya_manager_peringatan_mendadak_dan_mundur_jauh_dengan_alasan_wajib(): void
    {
        $r = $this->instansi();
        // FO: layanan dan halaman menolak dengan teks yang sama
        $teks = KetentuanReservasi::TEKS_HANYA_MANAGER;
        $this->assertSame([$teks], $this->galat(fn () => $this->layanan->ubahInstansi($r->fresh(), CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-30'), $this->ids([...self::KAMAR, '108']), $this->akun('fo'))));
        $this->assertSame([$teks], $this->galat(fn () => $this->layanan->ubahReservasi($r->fresh(), CarbonImmutable::parse('2026-10-21'), CarbonImmutable::parse('2026-10-31'), [], $this->akun('fo'), olehStaf: true)));
        Livewire::actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->assertSee('data-tombol-ubah-instansi', false)->call('mulaiUbahInstansi')->assertSet('aksi', '')->assertDispatched('toast', teks: $teks, galat: true);
        Livewire::actingAs($this->akun('manager'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->call('mulaiUbahInstansi')->assertSet('aksi', 'ubah-instansi')->assertSee('data-ubah-instansi', false);

        // Pratinjau Manager: tambah kamar memperlihatkan kekurangan dengan teks staf
        Livewire::actingAs($this->akun('manager'))->test(UbahInstansi::class, ['reservasi' => $r->fresh()])
            ->set('kamar', array_map('strval', $this->ids([...self::KAMAR, '108'])))
            ->assertSee('Pesanan bertambah. Tamu perlu membayar tambahan Rp2.100.000 sebelum check-in.')
            ->assertSee('Rp10.500.000 → Rp12.600.000');

        // Mundur jauh (10 hari): peringatan, alasan wajib
        $lw = Livewire::actingAs($this->akun('manager'))->test(UbahInstansi::class, ['reservasi' => $r->fresh()])->set('masuk', '2026-10-30')
            ->assertSet('keluar', '2026-11-09')
            ->assertSee('Tanggal baru mundur 10 hari dari rencana awal. Kalau rombongan sebenarnya batal, lebih tepat diproses sebagai pembatalan.')
            ->assertSee(KetentuanReservasi::LABEL_ALASAN)->assertSee('Contoh: Kegiatan diundur panitia');
        $lw->call('simpan')->assertHasErrors('alasanUbah');
        $lw->set('alasanUbah', 'Kegiatan diundur panitia')->call('simpan')->assertHasNoErrors()->assertDispatched('reservasi-diubah');
        $this->assertSame('2026-10-30', $r->fresh()->masuk()->toDateString());
        $this->assertTrue($r->logs()->where('note', 'like', '%Alasan: Kegiatan diundur panitia (peringatan tanggal ditampilkan)')->exists());

        // Mendadak: diubah 5 hari sebelum tanggal masuk lama
        Carbon::setTestNow('2026-10-25 10:00:00');
        $this->assertSame(['Rombongan dijadwalkan datang 5 hari lagi. Kamar di tanggal lama mungkin sulit disewakan lagi.'],
            KetentuanReservasi::peringatanUbahTanggal($r->fresh()->masuk(), CarbonImmutable::parse('2026-11-01')));
        $this->assertSame(['Isi alasan perubahan.'], $this->galat(fn () => $this->ubah($r, self::KAMAR, '2026-11-01', '2026-11-11')));
        $this->ubah($r, self::KAMAR, '2026-11-01', '2026-11-11', 'Panitia minta mundur dua hari');
        $this->assertSame('2026-11-01', $r->fresh()->masuk()->toDateString());
    }

    public function test_PI06_pic_tidak_melihat_ubah_tanggal_tetapi_tetap_bisa_batalkan(): void
    {
        $r = $this->instansi();
        $this->konfirmasiHp($r);
        $this->get($r->urlStatus())->assertOk()
            ->assertDontSee('data-baris-kelola="ubah"', false)->assertSee('data-tombol-batal', false)
            ->assertSee('data-aturan-instansi', false)
            ->assertSee('Perubahan reservasi instansi dilakukan oleh pengelola. Hubungi kami di '.KontakWisma::telepon().'.')
            ->assertSee('Batal gratis sampai Selasa, 13 Okt 2026 pukul 14.00. Setelah itu uang muka tidak kembali.')
            ->assertSee(route('ketentuan'), false);
        $this->assertFalse($this->layanan->tamuBolehUbahTanggal($r->fresh()));
        $this->assertSame([KetentuanReservasi::perubahanOlehPengelola()],
            $this->galat(fn () => $this->layanan->ubahReservasi($r->fresh(), CarbonImmutable::parse('2026-10-21'), CarbonImmutable::parse('2026-10-31'), [], null)));
    }

    public function test_PI07_pesan_perubahan_memuat_sebelum_sesudah_kekurangan_dan_tautan_ketentuan(): void
    {
        $r = $this->instansi();
        Livewire::actingAs($this->akun('manager'))->test(UbahInstansi::class, ['reservasi' => $r->fresh()])
            ->set('kamar', array_map('strval', $this->ids(['101', '102', '104', '107', '111'])))->call('simpan')->assertHasNoErrors();

        Http::assertSent(fn (Request $req) => str_starts_with((string) $req['message'], "*RESERVASI DIUBAH · {$r->reservation_code}*")
            && str_contains($req['message'], 'Kamar 106 Standard') && str_contains($req['message'], '→ Kamar 111')
            && str_contains($req['message'], 'Ada tambahan pembayaran Rp1.120.000 karena pesanan bertambah. Mohon dilunasi sebelum check-in.')
            && str_contains($req['message'], route('ketentuan')));
        Notification::assertSentOnDemand(PesanReservasi::class, fn (PesanReservasi $n, array $s, $tujuan) => $n->toMail($tujuan)->subject === 'Reservasi '.$r->reservation_code.' diubah');

        // Kurangi kamar: saldo ditahan di pesan
        $rincian = $this->ubah($r, ['101', '102', '104', '107']);
        $teks = app(NotifikasiReservasi::class)->teksReservasiDiubah($r->fresh(), $rincian);
        $this->assertStringContainsString('Kami menyimpan kelebihan uang Anda', $teks);
    }

    public function test_PI08_reservasi_umum_dan_instansi_lama_tidak_berubah(): void
    {
        // Instansi yang disetujui sebelum instansi_rule_since: FO tetap bisa mengubah, tanpa kekurangan/saldo ditahan
        $this->setelan('instansi_rule_since', '2027-01-01 00:00:00', 'string');
        $lama = $this->instansi('2026-10-20', '2026-10-23', ['101', '102']);
        $this->assertFalse(ReservasiService::aturanInstansiBaru($lama));
        $this->layanan->ubahReservasi($lama->fresh(), CarbonImmutable::parse('2026-10-21'), CarbonImmutable::parse('2026-10-24'), [], $this->akun('fo'), olehStaf: true);
        $this->assertSame('2026-10-21', $lama->fresh()->masuk()->toDateString());
        $this->assertSame(0.0, ReservasiService::kekuranganUangMuka($lama->fresh()));
        $this->assertSame(0.0, ReservasiService::saldoDitahan($lama->fresh()));
        // PIC instansi lama tetap melihat Ubah tanggal seperti sebelumnya (aturan tamu)
        $this->assertTrue($this->layanan->tamuBolehUbahTanggal($lama->fresh()));
    }

    public function test_PI09_halaman_ketentuan_dua_bagian_angka_mengikuti_pengaturan(): void
    {
        $this->get(route('ketentuan'))->assertOk()
            ->assertSee('data-ketentuan="perorangan"', false)->assertSee('data-ketentuan="instansi"', false)
            ->assertSee('Setelah memesan, bayar uang muka 50% dari total. Sisanya dibayar saat check-out.')
            ->assertSee('Batal paling lambat H-1 sebelum pukul 14.00: uang muka kembali penuh. Lewat dari itu, uang muka tidak kembali.')
            ->assertSee('Tanpa kabar, kamar kami simpan sampai pukul 12.00 keesokan harinya. Setelah itu kamar dilepas dan uang muka tidak kembali.')
            ->assertSee('Kirim pengajuan dulu. Kamar belum kami simpan sampai pengajuan disetujui, paling lambat 1 × 24 jam.')
            ->assertSee('Setelah disetujui, bayar uang muka sebesar biaya 7 malam pertama. Menginap kurang dari 7 malam? Bayar seluruhnya di depan. Bayar paling lambat 3 hari setelah disetujui.')
            ->assertSee('Batal paling lambat 7 hari sebelum datang: uang muka kembali penuh. Batal kurang dari 7 hari atau tidak datang: uang muka tidak kembali.')
            ->assertSee('Instansi yang belum kami verifikasi bisa memesan paling lama 7 malam dan melunasinya di depan. Menginap lebih lama atau ingin tagihan dikirim ke kantor setelah check-out perlu verifikasi instansi dan penanggung jawab terlebih dahulu.');

        $this->setelan('dp_instansi_nights', '5');
        $this->get(route('ketentuan'))->assertOk()->assertSee('bayar uang muka sebesar biaya 5 malam pertama. Menginap kurang dari 5 malam?')->assertDontSee('biaya 7 malam pertama');
        // Footer situs tamu menautkan halaman ini
        $this->get(route('kontak'))->assertOk()->assertSee(route('ketentuan'), false);
    }

    public function test_PI10_formulir_pengajuan_wajib_centang_ketentuan(): void
    {
        $this->masukSebagaiPic();
        $isi = ['instansi' => 'Dinas Kesehatan Luwu Timur', 'alamat_instansi' => 'Jl. Soekarno Hatta, Malili', 'telepon_instansi' => '0474321123',
            'name' => 'Andi Pratama', 'phone' => '081355500011', 'email' => 'andi@dinkes.test',
            'masuk' => '2026-10-20', 'keluar' => '2026-10-23', 'jumlah' => 2, 'peserta' => 4];

        $this->get(route('instansi'))->assertOk()->assertSee('data-sebelum-kirim', false)->assertSee('Saya sudah membaca ketentuan reservasi instansi')
            ->assertSee('Kirim pengajuan dulu. Kamar belum kami simpan sampai pengajuan disetujui');
        $this->from(route('instansi'))->post(route('instansi.store'), $isi + ['setuju_ketentuan' => ''])
            ->assertRedirect(route('instansi'))->assertSessionHasErrors('setuju_ketentuan');
        $this->assertSame(0, Reservation::where('status', 'waiting_approval')->count());
        $this->post(route('instansi.store'), $isi + ['setuju_ketentuan' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(1, Reservation::where('status', 'waiting_approval')->count());
    }
}
