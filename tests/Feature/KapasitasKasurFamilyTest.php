<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Reservation;
use App\Models\ReservationLog;
use App\Models\Room;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Batas anak per jenis kasur Family (Room::BED_ANAK, konfirmasi pemilik): King Bed 2 dewasa + 1 anak, Triple Single 3 dewasa
 * tanpa anak, Twin Queen 4 dewasa + 2 anak. Reservasi Langsung menolak anak di atas batas kasur; reservasi lama tetap bisa check-in.
 * Waktu acuan Selasa, 6 Okt 2026 14.10 WITA.
 */
class KapasitasKasurFamilyTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
        Carbon::setTestNow('2026-10-06 14:10:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function kamarFamily(string $kasur): Room
    {
        return Room::where('room_type_id', $this->tipe('FAM')->id)->where('bed_type', $kasur)->where('is_active', true)->orderBy('room_number')->firstOrFail();
    }

    private function langsung(Room $kamar, ?array $tamu, string $masuk = '2026-10-20', string $keluar = '2026-10-21'): Reservation
    {
        return app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Hasan Basri', 'phone' => '0813'.random_int(10000000, 99999999)]),
            CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), [$kamar->id], $this->akun('fo'), null, [], $tamu ? [$kamar->id => $tamu] : []);
    }

    public function test_KF01_kapasitas_per_jenis_kasur_family(): void
    {
        // Aturan total orang: anak maks = total - 1 (slot dewasa boleh diisi anak), minimal 1 dewasa
        $fam = $this->tipe('FAM');
        $this->assertSame(['dewasa' => 2, 'anak' => 2, 'total' => 3], $fam->kapasitasKasur('king'));
        $this->assertSame(['dewasa' => 3, 'anak' => 2, 'total' => 3], $fam->kapasitasKasur('triple_single'));
        $this->assertSame(['dewasa' => 4, 'anak' => 5, 'total' => 6], $fam->kapasitasKasur('twin_queen'));
        $this->assertSame(['3 orang (dewasa maks. 2)', '3 orang (dewasa maks. 3)', '6 orang (dewasa maks. 4)'],
            [$fam->teksKapasitas('king'), $fam->teksKapasitas('triple_single'), $fam->teksKapasitas('twin_queen')]);
        $this->assertSame(['dewasa' => 4, 'anak' => 5, 'total' => 6], $fam->kapasitasTerbesar(['king', 'twin_queen', 'triple_single']));
        // Sarapan per jenis kasur = dewasa maks kasur itu; extra bed menambah 1 dewasa dan 1 total
        $this->assertSame([2, 3, 4], [$fam->sarapan('king'), $fam->sarapan('triple_single'), $fam->sarapan('twin_queen')]);
        $this->assertTrue($fam->muatKasur('king', 3, 1, 1));
        $this->assertFalse($fam->muatKasur('king', 2, 3, 1));
        $this->assertTrue($fam->muatKasur('triple_single', 3, 1, 1));
        $this->assertFalse($fam->muatKasur('triple_single', 3, 1));
        // Tipe lain memakai aturan yang sama (King VIP 3 orang, dewasa maks. 2)
        $this->assertSame(['dewasa' => 2, 'anak' => 2, 'total' => 3], $this->tipe('VIP')->kapasitasKasur('king'));
    }

    /** Galat 'kamar' dari ReservasiService, atau null bila tersimpan. */
    private function galat(callable $aksi): ?string
    {
        try {
            $aksi();
        } catch (ValidationException $e) {
            return $e->errors()['kamar'][0] ?? collect($e->errors())->flatten()->first();
        }

        return null;
    }

    public function test_KF02_reservasi_langsung_menolak_anak_di_atas_batas_kasur(): void
    {
        $king = $this->kamarFamily('king');
        $triple = $this->kamarFamily('triple_single');

        $this->assertSame("Kamar {$king->room_number} (King Bed) hanya muat 3 orang (dewasa maks. 2), sedangkan diisi 2 dewasa dan 2 anak; pilih kamar lain.",
            $this->galat(fn () => $this->langsung($king, ['dewasa' => 2, 'anak' => 2])));
        $this->assertSame("Kamar {$triple->room_number} (Triple Single) hanya muat 3 orang (dewasa maks. 3), sedangkan diisi 3 dewasa dan 1 anak; pilih kamar lain.",
            $this->galat(fn () => $this->langsung($triple, ['dewasa' => 3, 'anak' => 1])));
        $this->assertSame(0, Reservation::count());

        // Dalam batas: tersimpan (King 1 dewasa + 2 anak, Twin Queen 2 dewasa + 4 anak)
        $this->assertNull($this->galat(fn () => $this->langsung($king, ['dewasa' => 1, 'anak' => 2])));
        $this->assertNull($this->galat(fn () => $this->langsung($this->kamarFamily('twin_queen'), ['dewasa' => 2, 'anak' => 4])));
        $this->assertSame(2, Reservation::count());
    }

    public function test_KF03_reservasi_lama_di_atas_batas_baru_tetap_tampil_dan_bisa_check_in(): void
    {
        $king = $this->kamarFamily('king');
        DB::table('rooms')->where('id', $king->id)->update(['status' => 'available']);
        // Dibuat sebelum aturan baru: King berisi 2 dewasa 2 anak (dicatat di log pembagian tamu)
        $r = $this->langsung($king, null, '2026-10-06', '2026-10-08');
        ReservationLog::create(['reservation_id' => $r->id, 'event_type' => 'status_change', 'status' => 'confirmed', 'changed_at' => now(),
            'note' => 'Pembagian tamu: Kamar 1 Family Room · King Bed: 2 dewasa 2 anak']);
        $this->assertSame(['2 dewasa · 2 anak'], $r->fresh()->pembagianTamu());

        $this->get($r->fresh()->urlStatus())->assertOk()->assertSee($r->reservation_code);
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        app(ReservasiService::class)->checkIn($r->fresh(), [], false, null, $this->akun('fo'));
        $this->assertSame('checked_in', $r->fresh()->status);
    }
}
