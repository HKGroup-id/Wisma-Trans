<?php

namespace Tests\Feature;

use App\Livewire\Tamu\PesanKamar;
use App\Models\Reservation;
use App\Models\Room;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Reservasi\ReservasiService;
use App\Support\Pelanggan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Dua tamu (atau tamu dan Front Office) yang memesan hampir bersamaan tidak mendapat kamar yang sama, termasuk kamar
 * terakhir: ketersediaan dihitung ulang di dalam transaksi yang mengunci tipe kamar (ReservasiService::transaksiKamar).
 * Reservasi menunggu bayar yang lewat batas tidak menahan kamar walau penjadwal belum berjalan.
 */
class KamarBersamaanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const CARI = ['masuk' => '2026-10-20', 'keluar' => '2026-10-22', 'tamu' => '2-0', 'pilihan' => 'VIP', 'kasur' => 'king'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    private function sisaVip(): int
    {
        return app(KetersediaanKamar::class)->sisaKasur(CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$this->tipe('VIP')->id])[$this->tipe('VIP')->id]['king'] ?? 0;
    }

    /** Pesan VIP King lewat layanan (tamu lain) sampai tinggal $sisa kamar; $isi diterapkan setelah semuanya dipesan. */
    private function sisakan(int $sisa, array $isi = []): void
    {
        $dibuat = [];
        for ($i = 1; $this->sisaVip() > $sisa && $i <= 50; $i++) {
            $tamu = Pelanggan::dariIsian(['name' => 'Tamu Lain', 'phone' => '08127700'.str_pad((string) $i, 4, '0', STR_PAD_LEFT)], null, 'hp');
            $dibuat[] = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'),
                [$this->tipe('VIP')->id => 1], kasur: [$this->tipe('VIP')->id => ['king']])->id;
        }
        $this->assertSame($sisa, $this->sisaVip());
        if ($isi) {
            Reservation::whereIn('id', $dibuat)->update($isi);
        }
    }

    private function formulir(string $hp)
    {
        $this->pastikanTamuMasuk();

        return Livewire::withQueryParams(self::CARI)->test(PesanKamar::class, ['kode' => 'vip'])
            ->set('nama', 'Rizky Pratama')->set('hp', $hp)->set('metode', 'bca_va');
    }

    public function test_KB01_dua_pemesanan_kamar_terakhir_hanya_satu_berhasil(): void
    {
        $this->sisakan(1);
        $awal = Reservation::count();
        $pesan = 'Maaf, VIP Room / Suite · King Bed baru saja dipesan tamu lain. Silakan pilih jenis kasur atau tanggal lain.';

        // Kedua tamu membuka halaman pemesanan saat kamar terakhir masih tersedia
        $a = $this->formulir('081299110022')->assertSet('tokenPesan', fn ($t) => $t !== '');
        $b = $this->formulir('081299110033');
        $this->assertNull($a->viewData('galat'));
        $this->assertNull($b->viewData('galat'));

        $a->call('pesan')->assertHasNoErrors();
        // Tamu kedua: ditolak dengan pesan yang jelas (data-error untuk gulir ke galat), sisa kamar di tampilan diperbarui
        $b->call('pesan')->assertHasErrors(['kamar' => $pesan])->assertSeeHtml('data-error="kamar"');
        $this->assertNotNull($b->viewData('galat'));
        $this->assertSame($awal + 1, Reservation::count());
        $this->assertSame(0, $this->sisaVip());

        // Lapisan layanan (misalnya halaman yang dilewati): ketersediaan dihitung ulang di dalam transaksi
        $tamu = Pelanggan::dariIsian(['name' => 'Fajar Nugroho', 'phone' => '081299110044'], null, 'hp');
        try {
            app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'),
                [$this->tipe('VIP')->id => 1], kasur: [$this->tipe('VIP')->id => ['king']]);
            $this->fail('Kamar terakhir tidak boleh dipesan dua kali');
        } catch (ValidationException $e) {
            $this->assertSame('Maaf, VIP Room / Suite '.ReservasiService::BARU_SAJA_DIPESAN, $e->errors()['kamar'][0]);
        }
        $this->assertSame($awal + 1, Reservation::count());

        // Kamar fisik tidak pernah dipakai dua reservasi pada malam yang sama
        $kamarVip = Room::where('room_type_id', $this->tipe('VIP')->id)->pluck('id');
        $dipakai = DB::table('reservation_rooms')->whereIn('room_id', $kamarVip)->where('status', 'booked')->pluck('room_id');
        $this->assertSame($dipakai->count(), $dipakai->unique()->count());
    }

    public function test_KB02_reservasi_menunggu_bayar_yang_lewat_batas_tidak_menghalangi(): void
    {
        // Semua VIP King terpakai reservasi menunggu bayar yang batas uang mukanya sudah lewat; penjadwal belum berjalan
        $this->sisakan(0, ['dp_due_at' => now()->subMinute()]);
        $this->assertSame(0, Reservation::where('status', 'pending_payment')->where('dp_due_at', '>', now())->count());
        $this->assertGreaterThan(0, Reservation::where('status', 'pending_payment')->count());

        $this->assertSame(Room::where('room_type_id', $this->tipe('VIP')->id)->where('bed_type', 'king')->where('is_active', true)->where('status', '!=', 'maintenance')->count(), $this->sisaVip());
        $this->formulir('081299110022')->call('pesan')->assertHasNoErrors();
        $this->assertSame('pending_payment', Reservation::latest('id')->first()->status);
    }
}
