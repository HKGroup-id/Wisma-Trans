<?php

namespace Tests\Feature;

use App\Enums\RoomStatus;
use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Perpanjangan menginap yang bentrok dengan reservasi lain: tawaran pindah kamar lalu perpanjang dalam satu transaksi. */
class PerpanjangPindahTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private ReservasiService $reservasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->reservasi = app(ReservasiService::class);
        config(['services.fonnte.token' => 'uji-token', 'services.midtrans.server_key' => null]);
        Http::fake();
        Carbon::setTestNow('2026-10-06 14:30:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function tgl(string $t): CarbonImmutable
    {
        return CarbonImmutable::parse($t);
    }

    /** Tamu menginap di kamar 209 (6–9 Okt), sudah check-in. */
    private function menginap(): Reservation
    {
        $c = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022']);
        $r = $this->reservasi->buatLangsung($c, $this->tgl('2026-10-06'), $this->tgl('2026-10-09'), [$this->kamar('209')->id], $this->akun('fo'));
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        $this->reservasi->checkIn($r, [], false, null, $this->akun('fo'));

        return $r->fresh();
    }

    /** Tamu lain sudah memesan kamar 209 mulai $masuk. */
    private function pesananLain(string $masuk, string $keluar): Reservation
    {
        $c = Customer::create(['full_name' => 'Dewi Lestari', 'phone' => '081277700011']);

        return $this->reservasi->buatLangsung($c, $this->tgl($masuk), $this->tgl($keluar), [$this->kamar('209')->id], $this->akun('fo'));
    }

    private function layar(Reservation $r)
    {
        return Livewire::actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->call('mulai', 'perpanjang', $r->rooms()->where('status', 'checked_in')->sole()->id);
    }

    public function test_PP01_perpanjang_tanpa_bentrok_tetap_seperti_biasa(): void
    {
        $r = $this->menginap();
        $this->layar($r)->set('keluar', '2026-10-11')->call('simpanPerpanjang')->assertHasNoErrors()
            ->assertSet('tawarPindah', false)->assertSet('aksi', '')->assertDispatched('toast', teks: 'Masa menginap diperpanjang.');
        $baris = $r->rooms()->sole();
        $this->assertSame(['209', '2026-10-11', 'checked_in'], [$baris->room->room_number, $baris->check_out_date->toDateString(), $baris->status]);
        $this->assertSame(5 * 460000.0, (float) $r->stayInvoice->fresh()->total_amount);
    }

    public function test_PP02_bentrok_menawarkan_kamar_lain_lalu_pindah_dan_perpanjang(): void
    {
        $r = $this->menginap();
        $lain = $this->pesananLain('2026-10-09', '2026-10-12');
        // Hari kedua: tamu minta menginap sampai 11 Okt, tetapi kamar 209 sudah dipesan mulai 9 Okt
        Carbon::setTestNow('2026-10-07 10:00:00');
        DB::table('rooms')->where('room_number', '113')->update(['status' => RoomStatus::VacantDirty->value]);

        $layar = $this->layar($r)->set('keluar', '2026-10-11')->call('simpanPerpanjang')->assertHasNoErrors()
            ->assertSet('tawarPindah', true)->assertSet('aksi', 'perpanjang')
            ->assertSee('Kamar 209 sudah dipesan mulai 9 Okt 2026. Pilih kamar lain untuk pindah dan perpanjang:')
            ->assertDontSee('sudah dipesan tamu lain pada tanggal tambahan');
        // Tipe dan jenis kasur yang sama di atas; tamu pindah sekarang, jadi hanya kamar Siap yang ditampilkan, tanpa label status
        $kandidat = $layar->viewData('tawaran')['kandidat'];
        $this->assertSame([2, 'twin_double'], [$kandidat->first()->room_type_id, $kandidat->first()->bed_type]);
        $this->assertFalse($kandidat->pluck('room_number')->contains('209'));
        $this->assertFalse($kandidat->pluck('room_number')->contains('113'));
        $layar->assertDontSee('data-kamar-alternatif="113"', false)->assertDontSee('Belum siap');

        $layar->set('kamarBaru', (string) $this->kamar('115')->id)
            ->assertSee('Pindah ke Kamar 115 hari ini, menginap sampai 11 Okt 2026')
            ->assertSee('2 × Rp460.000 = Rp920.000')->assertSeeHtml('data-selisih-pindah>+Rp920.000')
            ->call('simpanPindahPerpanjang')->assertHasNoErrors()->assertSet('aksi', '')
            ->assertDispatched('toast', teks: 'Tamu pindah ke Kamar 115 dan menginap sampai 11 Okt 2026.');

        $baris = $r->rooms()->orderBy('id')->get();
        $this->assertSame([['209', 'moved', '2026-10-06', '2026-10-07'], ['115', 'checked_in', '2026-10-07', '2026-10-11']],
            $baris->map(fn ($b) => [$b->room->room_number, $b->status, $b->check_in_date->toDateString(), $b->check_out_date->toDateString()])->all());
        $this->assertSame([460000.0, $baris[0]->id], [(float) $baris[1]->price_per_night, $baris[1]->moved_from_id]);
        $this->assertSame(RoomStatus::VacantDirty, $this->kamar('209')->status);
        $this->assertSame(RoomStatus::OccupiedClean, $this->kamar('115')->status);
        // 1 malam di 209 + 4 malam di 115
        $this->assertSame(5 * 460000.0, (float) $r->stayInvoice->fresh()->total_amount);
        $this->assertSame('Perpanjang sampai 11 Okt 2026 dengan pindah dari Kamar 209 ke Kamar 115 (kamar lama sudah dipesan)', $r->logs()->latest('id')->first()->note);
        // Kamar lama kotor masuk antrean pembersihan seperti pindah kamar biasa
        $this->assertStringContainsString('pindah ke kamar 115', (string) DB::table('room_status_logs')->where('room_id', $this->kamar('209')->id)->latest('id')->value('note'));
        // Reservasi tamu lain tetap memegang kamar 209
        $this->assertSame('209', $lain->rooms()->sole()->room->room_number);
        Http::assertSent(fn (Request $q) => str_contains((string) $q['message'], 'diperpanjang sampai 11 Okt 2026 dan pindah dari Kamar 209 ke Kamar 115'));
    }

    public function test_PP03_tipe_lain_memakai_harga_tipe_kamar_baru(): void
    {
        $r = $this->menginap();
        $this->pesananLain('2026-10-09', '2026-10-12');
        $baris = $r->rooms()->sole();
        $this->assertSame(650000.0, ReservasiService::hargaPindahPerpanjang($baris, 4));
        $this->assertSame(460000.0, ReservasiService::hargaPindahPerpanjang($baris, 2));

        $baru = $this->reservasi->pindahDanPerpanjang($baris, $this->kamar('215'), $this->tgl('2026-10-10'), $this->akun('fo'));
        // Check-in dan pindah di hari yang sama: semua malam di VIP 215
        $this->assertSame([650000.0, '2026-10-10'], [(float) $baru->price_per_night, $baru->check_out_date->toDateString()]);
        $this->assertSame(4 * 650000.0, (float) $r->stayInvoice->fresh()->total_amount);
    }

    public function test_PP04_tanpa_kamar_alternatif_ditolak_dan_bisa_diperpendek(): void
    {
        $r = $this->menginap();
        $this->pesananLain('2026-10-10', '2026-10-12');
        // Semua kamar lain tidak bisa dijual
        DB::table('rooms')->where('room_number', '!=', '209')->update(['status' => RoomStatus::Maintenance->value]);

        $layar = $this->layar($r)->set('keluar', '2026-10-11')->call('simpanPerpanjang')->assertHasNoErrors()
            ->assertSet('tawarPindah', true)
            ->assertSee('Tidak ada kamar kosong sampai 11 Okt 2026. Perpanjangan tidak bisa diproses.')
            ->assertDontSee('data-tombol-pindah-perpanjang', false)
            ->assertSee('Perpanjang sampai 10 Okt 2026 saja (tetap di Kamar 209)');
        $layar->call('pakaiBatasKamar')->assertSet('keluar', '2026-10-10')->assertSet('tawarPindah', false)
            ->call('simpanPerpanjang')->assertHasNoErrors()->assertSet('aksi', '');
        $this->assertSame('2026-10-10', $r->rooms()->sole()->check_out_date->toDateString());
    }

    public function test_PP05_kamar_baru_keburu_dipakai_seluruh_transaksi_dibatalkan(): void
    {
        $r = $this->menginap();
        $this->pesananLain('2026-10-09', '2026-10-12');
        $baris = $r->rooms()->sole();
        // Kamar 115 dipesan tamu lain untuk 10–11 Okt sebelum FO menekan tombol
        $c = Customer::create(['full_name' => 'Agus Salim', 'phone' => '081288800022']);
        $this->reservasi->buatLangsung($c, $this->tgl('2026-10-10'), $this->tgl('2026-10-11'), [$this->kamar('115')->id], $this->akun('fo'));

        $layar = $this->layar($r)->set('keluar', '2026-10-11')->call('simpanPerpanjang')->set('kamarBaru', (string) $this->kamar('115')->id)
            ->call('simpanPindahPerpanjang')->assertHasErrors('kamar_baru')->assertSee('Kamar 115 sudah dipesan sebelum 11 Okt 2026. Pilih kamar lain.');
        $this->assertSame(['checked_in', '209', '2026-10-09'], [$baris->fresh()->status, $baris->fresh()->room->room_number, $baris->fresh()->check_out_date->toDateString()]);
        $this->assertSame(1, ReservationRoom::where('reservation_id', $r->id)->count());
        $this->assertSame(RoomStatus::OccupiedClean, $this->kamar('209')->status);
        $layar->assertSet('aksi', 'perpanjang');

        // Kamar belum Siap ditolak di server
        DB::table('rooms')->where('room_number', '113')->update(['status' => RoomStatus::VacantDirty->value]);
        $this->expectException(ValidationException::class);
        $this->reservasi->pindahDanPerpanjang($baris->fresh(), $this->kamar('113'), $this->tgl('2026-10-11'), $this->akun('fo'));
    }
}
