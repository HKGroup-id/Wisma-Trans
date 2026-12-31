<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\DaftarReservasi;
use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Livewire\Staf\Reservasi\UbahReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Check-in: tab bawaan Tiba hari ini (?tab=), tab Mendatang (besok sampai 7 hari), pencarian semua tanggal, kolom "Kamar malam ini",
 * dan tamu yang datang lebih awal: ubah tanggal masuk ke hari ini lewat Ubah reservasi lalu check-in. Hari ini Rabu, 7 Okt 2026 15.00.
 */
class CheckInMendatangTest extends TestCase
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
        Carbon::setTestNow('2026-10-07 15:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function langsung(string $nama, string $hp, string $masuk, string $keluar, string $kamar): Reservation
    {
        return app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => $nama, 'phone' => $hp]),
            CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), [$this->kamar($kamar)->id], $this->akun('fo'));
    }

    private function layar(array $query = [])
    {
        return Livewire::withQueryParams($query)->actingAs($this->akun('fo'))->test(CheckIn::class);
    }

    private function kartu($layar, Reservation $r): string
    {
        return Str::before(Str::after($layar->html(), 'data-kartu-checkin="'.$r->reservation_code.'"'), '</article>');
    }

    public function test_CM01_tab_bawaan_tiba_hari_ini_dan_mendatang_terpisah_dari_semua(): void
    {
        $hariIni = $this->langsung('Andi Wijaya', '081322003344', '2026-10-07', '2026-10-08', '108');
        // Bulan depan (dibuat lebih dulu): tetap di belakang reservasi besok
        $jauh = $this->langsung('Joko Susilo', '081322007788', '2026-11-16', '2026-11-17', '105');
        $besok = $this->langsung('Rina Putri', '081322005566', '2026-10-08', '2026-10-10', '101');

        // Tanpa parameter: tab Tiba hari ini; reservasi besok dan bulan depan tidak ada di Tiba hari ini maupun Semua
        $l = $this->layar()->assertSet('saring', 'hari-ini')
            ->assertSeeInOrder(['Tiba hari ini', 'data-jumlah-tab>1</span>', 'Terlambat', 'data-jumlah-tab>0</span>', 'Mendatang', 'data-jumlah-tab>2</span>', 'Semua', 'data-jumlah-tab>1</span>'], false)
            ->assertSee('Pencarian mencakup semua tanggal');
        $this->assertSame([$hariIni->reservation_code], $l->viewData('daftar')->pluck('reservation_code')->all());
        $this->assertSame([$hariIni->reservation_code], $l->set('saring', 'semua')->viewData('daftar')->pluck('reservation_code')->all());

        // Mendatang: semua tanggal, terdekat dulu, dikelompokkan per tanggal; lencana netral (tanpa kotak petunjuk)
        $l->set('saring', 'mendatang')->assertSee('BESOK · KAMIS, 8 OKTOBER')->assertSee('SENIN, 16 NOVEMBER')->assertDontSee('data-petunjuk-mendatang', false)->assertSee('Datang besok')->assertSee('Datang 16 Nov')->assertDontSee('data-muat-lagi', false);
        $this->assertSame([$besok->reservation_code, $jauh->reservation_code], $l->viewData('daftar')->pluck('reservation_code')->all());

        // Tab tersimpan di ?tab=
        $this->layar(['tab' => 'mendatang'])->assertSet('saring', 'mendatang');

        // Pencarian mencakup semua tanggal, tab disembunyikan
        $cari = $this->layar()->set('cari', 'Joko')->assertSee('Hasil pencarian')->assertDontSee('data-chip-saring', false);
        $this->assertSame([$jauh->reservation_code], $cari->viewData('daftar')->pluck('reservation_code')->all());
        $this->assertSame([$besok->reservation_code], $this->layar()->set('cari', $besok->reservation_code)->viewData('daftar')->pluck('reservation_code')->all());
    }

    public function test_CM06_muat_lebih_banyak_tetap_urut_tanggal_terdekat(): void
    {
        // 14 reservasi mendatang dibuat acak tanggalnya; tahun berikutnya ditulis lengkap di judul tanggal
        $kamar = ['101', '102', '104', '105', '106', '107', '108', '109', '110', '111', '112', '113', '114', '115'];
        $tanggal = ['2026-10-20', '2026-10-09', '2026-12-01', '2026-10-08', '2027-01-04', '2026-10-15', '2026-10-09', '2026-11-03', '2026-10-12', '2026-10-30', '2026-10-10', '2026-10-25', '2026-11-20', '2026-10-11'];
        $kode = [];
        foreach ($kamar as $n => $k) {
            $r = $this->langsung('Tamu '.$n, '0813220090'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), $tanggal[$n], CarbonImmutable::parse($tanggal[$n])->addDay()->toDateString(), $k);
            $kode[] = [$tanggal[$n], $r->reservation_code];
        }
        sort($kode);
        $urut = array_column($kode, 1);

        $l = $this->layar(['tab' => 'mendatang'])->assertSeeInOrder(['Mendatang', 'data-jumlah-tab>14</span>'], false)->assertSee('Muat lebih banyak (2 lagi)');
        $this->assertSame(array_slice($urut, 0, 12), $l->viewData('daftar')->pluck('reservation_code')->all());
        $l->call('muatLagi')->assertDontSee('data-muat-lagi', false)->assertSee('SENIN, 4 JANUARI 2027');
        $this->assertSame($urut, $l->viewData('daftar')->pluck('reservation_code')->all());
    }

    public function test_CM02_kosong_hari_ini_menawarkan_tab_lain(): void
    {
        $this->langsung('Rina Putri', '081322005566', '2026-10-08', '2026-10-10', '101');
        $this->layar()->assertSee('Belum ada tamu yang dijadwalkan tiba hari ini.')->assertSee('Mendatang (1)')->assertSee('data-tautan-tab="mendatang"', false)
            ->assertDontSee('data-tautan-tab="terlambat"', false);
    }

    public function test_CM03_kamar_malam_ini_kosong_terisi_atau_penuh(): void
    {
        // 102 dipakai tamu malam ini; VIP (215, 216) penuh malam ini
        $this->langsung('Tamu Malam Ini', '081322000001', '2026-10-07', '2026-10-08', '102');
        $this->langsung('VIP Satu', '081322000002', '2026-10-07', '2026-10-08', '215');
        $this->langsung('VIP Dua', '081322000003', '2026-10-07', '2026-10-08', '216');
        $kosong = $this->langsung('Rina Putri', '081322005566', '2026-10-08', '2026-10-10', '101');
        $terisi = $this->langsung('Sari Dewi', '081322005577', '2026-10-09', '2026-10-11', '102');
        $penuh = $this->langsung('Budi Hartono', '081322005588', '2026-10-09', '2026-10-10', '215');

        $l = $this->layar(['tab' => 'mendatang']);
        $k = $this->kartu($l, $kosong);
        $this->assertStringContainsString('data-kamar-malam-ini="kosong"', $k);
        $this->assertStringContainsString('101 kosong', $k);
        // Kamis 8 → hari ini Rabu 7: tambah 1 malam × 360.000
        $this->assertStringContainsString('Menjadi Rab 7 – Sab 10 Okt · 3 malam · +Rp360.000', $k);
        $this->assertStringContainsString('Ubah tanggal masuk ke hari ini', $k);

        $k = $this->kartu($l, $terisi);
        $this->assertStringContainsString('data-kamar-malam-ini="terisi"', $k);
        $this->assertStringContainsString('102 terisi', $k);
        $this->assertStringContainsString('Tipe Standard Room lain masih ada', $k);
        $this->assertStringContainsString('Kamar akan dipindah ke Standard Room lain yang kosong', $k);

        $k = $this->kartu($l, $penuh);
        $this->assertStringContainsString('data-kamar-malam-ini="penuh"', $k);
        $this->assertStringContainsString('Tipe penuh malam ini', $k);
        $this->assertStringContainsString('Tipe penuh malam ini, pilih tipe lain di Ubah Reservasi', $k);
    }

    public function test_CM04_ubah_tanggal_masuk_ke_hari_ini_lalu_check_in(): void
    {
        $r = $this->langsung('Rina Putri', '081322005566', '2026-10-09', '2026-10-11', '101');
        $url = route('staf.reservasi.detail', ['kode' => $r->reservation_code, 'ubah' => '2026-10-07', 'kembali' => 'check-in']);
        $this->assertStringContainsString('href="'.e($url).'"', $this->kartu($this->layar(['tab' => 'mendatang']), $r));

        // Check-in dibuka sebelum tanggalnya: pesan dan tombol yang sama
        $this->layar()->call('open', $r->id)->assertSet('selectedId', null)
            ->assertSee('Reservasi ini untuk tanggal Jumat, 9 Oktober 2026. Bila tamu ingin masuk hari ini, ubah tanggal masuk terlebih dahulu; malam tambahan akan masuk tagihan.')
            ->assertSee('data-tombol-ubah-hari-ini', false);

        // Ubah reservasi terbuka dengan tanggal masuk hari ini, tanggal keluar tetap
        $daftar = Livewire::withQueryParams(['ubah' => '2026-10-07', 'kembali' => 'check-in'])
            ->actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->assertSet('selectedId', $r->id)->assertSet('aksi', 'ubah')->assertSet('masukUbah', '2026-10-07');
        // Tautan lama ?buka= diteruskan beserta ubah dan kembali
        Livewire::withQueryParams(['buka' => (string) $r->id, 'ubah' => '2026-10-07', 'kembali' => 'check-in'])->actingAs($this->akun('fo'))
            ->test(DaftarReservasi::class)->assertRedirect($url);
        Livewire::actingAs($this->akun('fo'))->test(UbahReservasi::class, ['reservasi' => $r, 'masukAwal' => '2026-10-07'])
            ->assertSet('masuk', '2026-10-07')->assertSet('keluar', '2026-10-11')
            ->call('simpan')->assertHasNoErrors()->assertDispatched('reservasi-diubah', kode: $r->reservation_code);
        $this->assertSame('2026-10-07', $r->fresh()->masuk()->toDateString());

        // Kembali ke Check-in tab Tiba hari ini dengan kartu disorot, lalu check-in berhasil
        $daftar->call('reservasiDiubah', "Reservasi {$r->reservation_code} diubah.", $r->reservation_code)
            ->assertRedirect(route('staf.check-in', ['sorot' => $r->reservation_code]));
        Livewire::withQueryParams([])->actingAs($this->akun('fo'));
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        $l = $this->layar(['sorot' => $r->reservation_code])->assertSet('saring', 'hari-ini')->assertSee('data-disorot', false);
        $this->assertSame([$r->reservation_code], $l->viewData('daftar')->pluck('reservation_code')->all());
        $l->call('open', $r->id)->assertSet('selectedId', $r->id)->call('simpan')->assertHasNoErrors();
        $this->assertSame('checked_in', $r->fresh()->status);

        // Tanpa ?kembali: Ubah reservasi biasa (tanggal tidak diubah otomatis)
        Livewire::withQueryParams(['ubah' => '2026-10-07'])->actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->assertSet('aksi', '')->assertSet('kembali', '');
    }

    public function test_CM05_instansi_mendatang_diverifikasi_dulu(): void
    {
        $this->instansiTerverifikasi('PT PLN UP3 Palopo');
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT PLN UP3 Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Fajar Nugroho', 'phone' => '081455500006', 'email' => 'fajar@pln.test',
            'masuk' => '2026-10-08', 'keluar' => '2026-10-10', 'jumlah' => 1, 'peserta' => 2, 'kegiatan' => 'Pemeliharaan jaringan',
        ])->assertRedirect();
        $r = Reservation::latest('id')->first();
        $this->lampirkanSurat($r);
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->set('skema', 'due_after_checkout')->set('jatuhTempo', '7')
            ->set('kamar', [(string) $this->kamar('106')->id])->call('setujui')->assertHasNoErrors();
        $r = $this->bayarUangMukaInstansi($r);

        $l = $this->layar(['tab' => 'mendatang']);
        $k = $this->kartu($l, $r);
        $this->assertStringContainsString('data-tombol-verifikasi', $k);
        $this->assertStringContainsString('Setelah kode bukti benar, tanggal masuk bisa diubah ke hari ini', $k);
        $this->assertStringNotContainsString('data-tombol-ubah-hari-ini', $k);

        $l->call('mulaiVerifikasi', $r->id)->set('kodeBukti', $r->kodeBukti())->call('verifikasi')->assertHasNoErrors()->assertSet('buktiUntuk', $r->id);
        $k = $this->kartu($l, $r);
        $this->assertStringContainsString('data-tombol-ubah-hari-ini', $k);
        $this->assertStringNotContainsString('data-tombol-verifikasi', $k);
    }
}
