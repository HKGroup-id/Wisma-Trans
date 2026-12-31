<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\Constraints\SeeInOrder;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Tampilan Check-in: chip ringkasan yang menyaring, urutan kartu, tombol utama kartu (Check-in / Verifikasi bukti),
 * panel lebar dengan usulan kamar terisi otomatis, tombol "Check-in sekarang" nonaktif sampai semua kamar dipilih,
 * dan panel sukses di panel yang sama. Waktu acuan Rabu, 7 Okt 2026 15.00 WITA.
 */
class CheckInTampilanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private Reservation $telat;

    private Reservation $andi;

    private Reservation $budi;

    private Reservation $instansi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $fo = $this->akun('fo');
        $layanan = app(ReservasiService::class);

        // Hasan dijadwalkan datang kemarin (terlambat), lainnya tiba hari ini
        Carbon::setTestNow('2026-10-06 15:00:00');
        $this->telat = $layanan->buatLangsung(Customer::create(['full_name' => 'Hasan Basri', 'phone' => '081322006677']),
            CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-09'), [$this->kamar('104')->id], $fo);
        Carbon::setTestNow('2026-10-07 15:00:00');
        $this->budi = $layanan->buatLangsung(Customer::create(['full_name' => 'Budi Santoso', 'phone' => '081322001122']),
            CarbonImmutable::parse('2026-10-07'), CarbonImmutable::parse('2026-10-09'), [$this->kamar('109')->id], $fo);
        $this->andi = $layanan->buatLangsung(Customer::create(['full_name' => 'Andi Wijaya', 'phone' => '081322003344']),
            CarbonImmutable::parse('2026-10-07'), CarbonImmutable::parse('2026-10-08'), [$this->kamar('108')->id], $fo);
        // Budi belum punya nomor kamar: usulan diisi otomatis saat panel dibuka
        $this->budi->rooms()->update(['room_id' => null]);
        $this->instansi = $this->disetujui();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function disetujui(): Reservation
    {
        $this->instansiTerverifikasi('PT PLN UP3 Palopo');
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006', 'email' => 'fajar@pln.test',
            'masuk' => '2026-10-07', 'keluar' => '2026-10-09', 'jumlah' => 2, 'peserta' => 4, 'kegiatan' => 'Pemeliharaan jaringan',
        ])->assertRedirect();
        $r = Reservation::latest('id')->first();
        $this->lampirkanSurat($r);
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('106')->id, (string) $this->kamar('107')->id])
            ->call('setujui')->assertHasNoErrors();

        // Terkonfirmasi setelah uang muka dibayar
        return $this->bayarUangMukaInstansi($r);
    }

    private function layar()
    {
        return Livewire::actingAs($this->akun('fo'))->test(CheckIn::class);
    }

    /** @return list<string> kode reservasi di daftar, sesuai urutan tampil */
    private function urutan($layar): array
    {
        return $layar->viewData('daftar')->pluck('reservation_code')->all();
    }

    public function test_CI01_chip_menyaring_dan_urutan_terlambat_instansi_lalu_tiba_hari_ini(): void
    {
        $l = $this->layar()->assertSet('saring', 'hari-ini')
            // Jumlah per tab dalam bulatan kecil; tab "Instansi perlu verifikasi" dihapus (kartu instansi tetap di Tiba hari ini)
            ->assertSeeInOrder(['Tiba hari ini', 'data-jumlah-tab>3</span>', 'Terlambat', 'data-jumlah-tab>1</span>', 'Mendatang', 'data-jumlah-tab>0</span>', 'Semua', 'data-jumlah-tab>4</span>'], false)
            ->assertDontSee('Instansi perlu verifikasi')
            ->assertSee('Sudah check-in hari ini')->assertSee('Kode, nama, atau no. HP')->assertSee('Kode reservasi, nama pemesan, nomor HP, atau pindai QR');
        // Semua: terlambat, instansi menunggu verifikasi, lalu tiba hari ini urut nama
        $this->assertSame([$this->telat->reservation_code, $this->instansi->reservation_code, $this->andi->reservation_code, $this->budi->reservation_code], $this->urutan($l->set('saring', 'semua')));

        $this->assertSame([$this->telat->reservation_code], $this->urutan($l->call('$set', 'saring', 'terlambat')));
        $l->assertSee('aria-pressed="true" data-chip-saring="terlambat"', false)->assertSee('Datang 6 Okt');
        $this->assertSame([$this->instansi->reservation_code, $this->andi->reservation_code, $this->budi->reservation_code], $this->urutan($l->set('saring', 'hari-ini')));
        // ?tab=instansi lama kembali ke Tiba hari ini
        Livewire::withQueryParams(['tab' => 'instansi'])->actingAs($this->akun('fo'))->test(CheckIn::class)->assertSet('saring', 'hari-ini');
        // Saringan tetap berlaku bersama pencarian (nomor HP ikut dicari)
        $this->assertSame([$this->budi->reservation_code], $this->urutan($l->set('saring', 'semua')->set('cari', '0011 22')));
    }

    public function test_CI02_kartu_berisi_info_ringkas_dan_menu_titik_tiga(): void
    {
        $l = $this->layar()->set('saring', 'terlambat');
        $l->assertSee('Hasan Basri')->assertSee('0813****6677')->assertDontSee('081322006677')
            ->assertSee('Sel 6 – Jum 9 Okt')->assertSee('3 malam')->assertSee('1 kamar · Standard Room')->assertSee('Tidak tercatat')
            ->assertSee('Aksi lain '.$this->telat->reservation_code)->assertSee('data-tombol-terlambat', false)->assertSee('Lihat reservasi')
            ->assertSee('border-l-[rgba(212,81,74,.55)]', false);
        // Tombol teks "Tamu datang terlambat" hanya di menu, tidak lagi di badan kartu
        $this->assertSame(1, substr_count($l->html(), 'Tamu datang terlambat'));
        // Menginap: rentang lalu jumlah malam di baris kecil; Kamar: nomor ditonjolkan lalu "1 kamar · tipe"
        $this->assertThat(['Sel 6 – Jum 9 Okt', '3 malam', 'data-nomor-kamar-kartu', '104', '1 kamar · Standard Room'], new SeeInOrder($l->html()));
    }

    public function test_CI03_kartu_instansi_verifikasi_bukti_sampai_terverifikasi(): void
    {
        $kartu = fn ($l) => str($l->html())->after('data-kartu-checkin="'.$this->instansi->reservation_code.'"')->before('</article>')->toString();
        $l = $this->layar();
        $this->assertStringContainsString('Verifikasi bukti', $kartu($l));
        $this->assertStringContainsString('Tagihan instansi', $kartu($l));
        $this->assertStringNotContainsString('data-tombol-checkin', $kartu($l));

        $l->call('mulaiVerifikasi', $this->instansi->id)->set('kodeBukti', $this->instansi->kodeBukti())->call('verifikasi')->set('saring', 'semua')
            ->assertDontSee('Instansi perlu verifikasi');
        $this->assertStringContainsString('Bukti terverifikasi', $kartu($l));
        $this->assertStringContainsString('data-tombol-checkin', $kartu($l));
        $this->assertStringNotContainsString('data-tombol-verifikasi', $kartu($l));
        // Setelah verifikasi, instansi berurutan bersama yang tiba hari ini (urut nama)
        $this->assertSame([$this->telat->reservation_code, $this->andi->reservation_code, $this->budi->reservation_code, $this->instansi->reservation_code], $this->urutan($l));
    }

    public function test_CI04_panel_usulan_terisi_otomatis_dan_tombol_nonaktif_sampai_semua_kamar_dipilih(): void
    {
        // Walk-in perorangan: biaya kamar lunas dulu, supaya tombol hanya bergantung pada pilihan kamar
        $this->budi = $this->lunasiWalkIn($this->budi);
        $baris = $this->budi->rooms()->sole();
        $tombol = fn ($l) => str($l->html())->match('/<button type="submit"[^>]*data-tombol-simpan[^>]*>/')->toString();
        $l = $this->layar()->call('open', $this->budi->id)
            // Halaman di tempat daftar (bukan modal): daftar tersembunyi, tautan kembali, kode reservasi di alamat halaman
            ->assertDontSee('aria-modal="true"', false)->assertSee('data-halaman-checkin', false)->assertSee('Kembali ke daftar check-in')
            ->assertDontSee('data-hasil-pencarian', false)->assertDontSee('Sudah check-in hari ini')->assertSet('proses', $this->budi->reservation_code)
            ->assertSee('Cocokkan identitas')->assertSee('Tetapkan kamar')->assertSee('KTP dan pembayaran')
            ->assertSee('Cocokkan nama di KTP dengan pemesan')->assertSee('Dipesan untuk')->assertSee('data-usulan', false)
            ->assertSee('data-status-kamar', false)->assertSee('Check-in sekarang');

        // Usulan kamar Siap bertipe sama langsung terpilih, tombol aktif, ringkasan menyebut nomornya
        $usul = $l->viewData('usulan')[$baris->id];
        $l->assertSet('penempatan.'.$baris->id, (string) $usul['id'])->assertSee('1 kamar · '.$usul['nomor']);
        $this->assertDoesNotMatchRegularExpression('/\sdisabled[\s>]/', $tombol($l));

        // Pilihan dikosongkan: tombol nonaktif
        $l->set('penempatan.'.$baris->id, '')->assertSee('1 kamar · belum dipilih');
        $this->assertMatchesRegularExpression('/\sdisabled[\s>]/', $tombol($l));

        // Batal dan "Kembali ke daftar check-in" menutup halaman proses
        $l->call('close')->assertSet('selectedId', null)->assertSet('proses', '')->assertDontSee('data-tombol-simpan', false)->assertSee('Sudah check-in hari ini');

        // Muat ulang dengan ?proses= membuka lagi halaman check-in reservasi itu
        Livewire::withQueryParams(['proses' => $this->budi->reservation_code])->actingAs($this->akun('fo'))->test(CheckIn::class)
            ->assertSet('selectedId', $this->budi->id)->assertSee('data-halaman-checkin', false);
        Livewire::withQueryParams([]);
    }

    public function test_CI05_alur_check_in_dan_panel_sukses_di_panel_yang_sama(): void
    {
        $this->budi = $this->lunasiWalkIn($this->budi); // walk-in perorangan: biaya kamar lunas sebelum check-in
        $baris = $this->budi->rooms()->sole();
        $l = $this->layar()->assertSee('Sudah check-in hari ini <span class="font-display text-[14px] font-bold tabular-nums text-ink-900">0</span>', false)
            ->call('open', $this->budi->id)->set('ktpDitahan', false)->call('simpan')->assertHasNoErrors();
        $this->assertSame('checked_in', $this->budi->fresh()->status);
        $this->assertNotNull($baris->fresh()->room_id);

        $l->assertSee('data-panel-checkin', false)->assertSee('data-sukses-checkin', false)->assertDontSee('data-tombol-simpan', false)
            ->assertSee('Check-in berhasil · '.$this->budi->reservation_code)->assertSee('Tautan layanan tamu')->assertDontSee('Kode kamar')
            ->assertSee('Kirim ke WhatsApp tamu')->assertSee('Salin tautan')->assertDontSee('Cetak kartu')->assertSee('Selesai');

        // Selesai menutup panel dan kembali ke daftar
        $l->call('tutupSukses')->assertDontSee('data-panel-checkin', false)->assertSet('saring', 'hari-ini')
            ->assertSee('Sudah check-in hari ini <span class="font-display text-[14px] font-bold tabular-nums text-ink-900">1</span>', false);
        $this->assertThat(['Semua', 'data-jumlah-tab>3</span>'], new SeeInOrder($l->html()));
    }

    /** Isi kartu reservasi (sampai </article>) di HTML komponen. */
    private function kartu($l, Reservation $r): string
    {
        return str($l->html())->after('data-kartu-checkin="'.$r->reservation_code.'"')->before('</article>')->toString();
    }

    public function test_CI07_verifikasi_bukti_langsung_di_kartu(): void
    {
        $kode = $this->instansi->reservation_code;
        // Kotak verifikasi di atas daftar tidak ada lagi
        $l = $this->layar()->assertDontSee('Verifikasi bukti instansi')->assertDontSee('data-kartu-verifikasi', false)->assertDontSee('reservasi lain')
            ->assertDontSee('Contoh:')->assertDontSee('data-isian-bukti', false);

        // Tombol "Verifikasi bukti" membuka isian kode bukti di kartu itu saja
        $l->call('mulaiVerifikasi', $this->instansi->id)->assertSet('verifikasiUntuk', $this->instansi->id);
        $kartu = $this->kartu($l, $this->instansi);
        foreach (['data-isian-bukti', 'Kode bukti', 'placeholder="XXXX-XXXX"', 'inputmode="text"', 'autocomplete="off"', '>Batal</button>', '>Verifikasi</button>'] as $isi) {
            $this->assertStringContainsString($isi, $kartu);
        }
        $this->assertStringNotContainsString('data-tombol-verifikasi', $kartu);
        $this->assertSame(1, substr_count($l->html(), 'data-isian-bukti'));
        $this->assertStringNotContainsString('data-isian-bukti', $this->kartu($l, $this->andi));

        // Kode salah: isian merah dan sisa percobaan
        $l->set('kodeBukti', 'ZZZZ-ZZZZ')->call('verifikasi')->assertHasErrors(['kodeBukti'])->assertSet('buktiUntuk', null);
        $this->assertStringContainsString("Kode bukti tidak cocok untuk {$kode}. Sisa percobaan: 9.", $this->kartu($l, $this->instansi));
        $this->assertStringContainsString('is-invalid', $this->kartu($l, $this->instansi));

        // Batal: kartu kembali seperti semula
        $l->call('batalVerifikasi')->assertSet('verifikasiUntuk', null)->assertHasNoErrors();
        $this->assertStringContainsString('data-tombol-verifikasi', $this->kartu($l, $this->instansi));

        // Kode benar (tanpa tanda hubung, huruf kecil): lencana hijau dan tombol Check-in
        $l->call('mulaiVerifikasi', $this->instansi->id)->set('kodeBukti', strtolower(str_replace('-', '', $this->instansi->kodeBukti())))->call('verifikasi')
            ->assertHasNoErrors()->assertSet('buktiUntuk', $this->instansi->id)->assertSet('verifikasiUntuk', null);
        $kartu = $this->kartu($l, $this->instansi);
        $this->assertStringContainsString('data-bukti-terverifikasi', $kartu);
        $this->assertStringContainsString('data-tombol-checkin', $kartu);
        $this->assertStringNotContainsString('data-isian-bukti', $kartu);
        $l->call('open', $this->instansi->id)->assertSet('selectedId', $this->instansi->id);
    }

    public function test_CI08_cari_dengan_kode_bukti_menampilkan_reservasi_itu_dan_menandai_terverifikasi(): void
    {
        $l = $this->layar()->set('saring', 'terlambat')->set('cari', strtolower($this->instansi->kodeBukti()))
            ->assertSet('buktiUntuk', $this->instansi->id)->assertSet('cari', $this->instansi->reservation_code)->assertSet('saring', 'semua')
            ->assertSee('Kode bukti cocok dengan '.$this->instansi->reservation_code)->assertDontSee($this->instansi->kodeBukti());
        $this->assertSame([$this->instansi->reservation_code], $this->urutan($l));
        $this->assertStringContainsString('data-tombol-checkin', $this->kartu($l, $this->instansi));

        // Kode tidak dikenal: daftar kosong seperti pencarian biasa; pesan cocok hilang
        $l->set('cari', 'ZZZZ-ZZZZ')->assertDontSee('data-cocok-bukti', false)->assertSee('Tidak ada reservasi yang menunggu check-in dengan kata kunci itu.');
        $this->assertSame([], $this->urutan($l));
        // Pencarian biasa tidak memakai percobaan kode bukti
        $l->set('cari', 'Budi')->set('cari', '');
        $this->assertSame(8, RateLimiter::remaining('verifikasi-bukti:'.$this->akun('fo')->id, 10));
    }

    public function test_CI09_cari_kode_bukti_ikut_batas_percobaan(): void
    {
        $l = $this->layar();
        for ($i = 0; $i < 10; $i++) {
            $l->set('cari', 'ZZZZ-ZZZ'.($i % 2 ? 'Y' : 'Z'))->assertHasNoErrors();
        }
        $l->set('cari', $this->instansi->kodeBukti())->assertHasErrors(['cari'])->assertSee('Terlalu banyak percobaan. Coba lagi dalam')
            ->assertSet('buktiUntuk', null);
        // Isian di kartu memakai batas yang sama
        $l->call('mulaiVerifikasi', $this->instansi->id)->set('kodeBukti', $this->instansi->kodeBukti())->call('verifikasi')
            ->assertHasErrors(['kodeBukti'])->assertSet('buktiUntuk', null);
    }

    public function test_CI06_banner_early_satu_baris(): void
    {
        Carbon::setTestNow('2026-10-07 09:00:00');
        $this->layar()->assertSee('Sebelum 14.00: early check-in hanya untuk kamar Siap.')->assertSee('data-kartu-early', false);
        Carbon::setTestNow('2026-10-07 15:00:00');
        $this->layar()->assertDontSee('data-banner-early', false)->assertDontSee('data-kartu-early', false);
    }
}
