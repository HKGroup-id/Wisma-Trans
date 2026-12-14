<?php

namespace Tests\Feature;

use App\Enums\RoomStatus;
use App\Livewire\Staf\Housekeeping\KetersediaanStaf;
use App\Livewire\Staf\Housekeeping\PembagianTugas;
use App\Livewire\Staf\Housekeeping\PrioritasPembersihan;
use App\Models\CleaningPriorityBatch;
use App\Models\HousekeepingTask;
use App\Models\User;
use App\Services\Dashboard\DaftarKerja;
use App\Services\Kamar\RoomStatusService;
use App\Services\SmartCleaning\PembagianOtomatis;
use App\Services\SmartCleaning\PembagianTugasService;
use App\Services\SmartCleaning\PrioritasPembersihanService;
use App\Services\SmartCleaning\TugasHousekeepingService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Prioritas pembersihan dan pembagian tugas otomatis: jadwal 06.00 WITA dan pemicu kamar baru kotor (digabung 5 menit).
 * Data contoh 6 Okt 2026: 105, 112, 201 kosong kotor; 203 terisi kotor; 204 terisi bersih; 101 Siap.
 */
class PembagianOtomatisTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const RAHMAT = 6;

    private const RINA = 7;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->siapkanKriteriaAhp();
        config(['housekeeping.otomatis' => true]);
        Carbon::setTestNow('2026-10-06 10:00:00');
        $this->withoutVite();
        // Jadwal 06.00 hari ini dianggap sudah jalan, supaya susulan tidak ikut menghitung di tes pemicu
        Cache::put('smart-cleaning:harian:2026-10-06', '2026-10-06T06:00:00+08:00', now()->endOfDay());
        // Hanya Rahmat dan Rina yang hadir
        foreach ([8, 9, 13] as $id) {
            DB::table('staff_availabilities')->insert(['user_id' => $id, 'work_date' => '2026-10-06', 'is_available' => 0]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function kotor(string $nomor, RoomStatus $status): void
    {
        app(RoomStatusService::class)->change($this->kamar($nomor), $status, null, $this->akun('fo'));
    }

    private function tugas(string $kamar): ?HousekeepingTask
    {
        return HousekeepingTask::with('assignees')->where('room_id', $this->kamar($kamar)->id)->where('status', '!=', 'cancelled')->latest('id')->first();
    }

    /** id tugas => [status, penerima, poin, catatan] */
    private function potret(): array
    {
        return HousekeepingTask::with('assignees')->orderBy('id')->get()
            ->mapWithKeys(fn ($t) => [$t->id => [$t->status, $t->assignees->pluck('user_id')->all(), (string) $t->workload_point, $t->note]])->all();
    }

    public function test_pemicu_kamar_kotor_hanya_menambah_kamar_baru_tanpa_mengubah_tugas_lama(): void
    {
        // Pembagian manual pagi (4 kamar ke Rahmat dan Rina); satu tugas sedang dikerjakan, satu selesai
        app(PrioritasPembersihanService::class)->hitungBatch($this->akun('manager'));
        app(PembagianTugasService::class)->simpan($this->akun('manager'), today());
        $hk = app(TugasHousekeepingService::class);
        $penerima = fn (string $k) => User::find($this->tugas($k)->assignees->sole()->user_id);
        $hk->mulai($this->tugas('203'), $penerima('203'));
        $hk->selesai($this->tugas('203'), $penerima('203'));
        $hk->mulai($this->tugas('201'), $penerima('201'));
        $sebelum = $this->potret();
        $this->assertCount(4, $sebelum);
        // Staf hadir berbeban terendah (beban termasuk tugas selesai), pemecah seri urutan staf
        $ringan = app(PembagianTugasService::class)->staf(today())->where('hadir', true)->sortBy([['beban', 'asc'], ['urutan', 'asc']])->first();
        $this->assertContains($ringan['id'], [self::RAHMAT, self::RINA]);

        // Tamu kamar 204 minta dibersihkan
        Carbon::setTestNow('2026-10-06 10:20:00');
        $this->kotor('204', RoomStatus::OccupiedDirty);

        // Tugas lama (assigned, in_progress, completed) tidak berubah sama sekali
        $sesudah = $this->potret();
        $this->assertSame($sebelum, array_intersect_key($sesudah, $sebelum));
        // Hanya 204 yang ditambahkan, ke staf berbeban terendah
        $baru = array_diff_key($sesudah, $sebelum);
        $this->assertCount(1, $baru);
        $t204 = $this->tugas('204');
        $this->assertSame([[$ringan['id']], '0.50', 'assigned', 'greedy'], [$t204->assignees->pluck('user_id')->all(), (string) $t204->workload_point, $t204->status, $t204->assignment_method]);
        $this->assertSame('Dibuat otomatis: kamar 204 perlu dibersihkan', $t204->note);
        $this->assertNotNull($t204->cleaning_priority_item_id);

        // Peringkat AHP–SAW ikut dihitung ulang, bertanda otomatis
        $batch = CleaningPriorityBatch::terbaru(today());
        $this->assertSame(2, CleaningPriorityBatch::count());
        $this->assertSame('kamar 204 perlu dibersihkan', PembagianOtomatis::sumber($batch));
        $this->assertSame('10:20', $batch->generated_at->format('H:i'));
        $this->assertSame(PembagianOtomatis::pengguna()->id, $batch->generated_by);
        // Pembagian manual sebelumnya tetap dianggap manual (jadwal 06.00 besok tidak berlaku hari ini)
        $this->assertTrue(PembagianOtomatis::sudahDibagiManual(today()));
    }

    public function test_dua_pemicu_dalam_5_menit_hanya_satu_perhitungan_lalu_digabung_ke_berikutnya(): void
    {
        $this->kotor('204', RoomStatus::OccupiedDirty);
        $this->assertSame(1, CleaningPriorityBatch::count());
        // Kamar kotor lain yang belum punya tugas ikut terbagi
        $this->assertSame(['105', '112', '201', '203', '204'], $this->kamarBertugas());

        // 3 menit kemudian kamar 101 dan 205 perlu dibersihkan: masih dalam jeda, tidak dihitung
        Carbon::setTestNow('2026-10-06 10:03:00');
        DB::table('rooms')->where('room_number', '205')->update(['status' => RoomStatus::OccupiedClean->value]);
        $this->kotor('101', RoomStatus::VacantDirty);
        $this->kotor('205', RoomStatus::OccupiedDirty);
        $this->assertSame(1, CleaningPriorityBatch::count());
        $this->assertNull($this->tugas('101'));
        $this->assertFalse(app(PembagianOtomatis::class)->prosesAntrean());

        // Jeda lewat: penjadwal (tiap menit) memproses keduanya dalam satu perhitungan
        Carbon::setTestNow('2026-10-06 10:05:30');
        $this->artisan('housekeeping:pembagian-otomatis --antrean')->expectsOutput('Kamar kotor baru dihitung dan dibagikan.')->assertSuccessful();
        $this->assertSame(2, CleaningPriorityBatch::count());
        $this->assertSame('kamar 101, 205 perlu dibersihkan', PembagianOtomatis::sumber(CleaningPriorityBatch::terbaru(today())));
        $this->assertSame(['101', '105', '112', '201', '203', '204', '205'], $this->kamarBertugas());
        // Antrean kosong: tidak ada perhitungan lagi
        $this->artisan('housekeeping:pembagian-otomatis --antrean')->expectsOutput('Tidak ada antrean yang diproses.');
        $this->assertSame(2, CleaningPriorityBatch::count());
    }

    public function test_jadwal_0600_membagi_semua_kamar_dan_tidak_menimpa_pembagian_manual(): void
    {
        $jadwal = collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, 'housekeeping:pembagian-otomatis'));
        $this->assertEqualsCanonicalizing(['0 6 * * *', '* * * * *'], $jadwal->pluck('expression')->all());
        $this->assertSame('Asia/Makassar', $jadwal->firstWhere('expression', '0 6 * * *')->timezone);

        // Hari ini: Manager sudah menyimpan pembagian manual, lalu memindahkan satu tugas
        app(PrioritasPembersihanService::class)->hitungBatch($this->akun('manager'));
        app(PembagianTugasService::class)->simpan($this->akun('manager'), today());
        app(PembagianTugasService::class)->pindahkan($this->tugas('112'), User::find(self::RINA), $this->akun('manager'));
        $sebelum = $this->potret();
        $batch = CleaningPriorityBatch::count();
        DB::table('rooms')->where('room_number', '101')->update(['status' => RoomStatus::VacantDirty->value, 'dirty_since' => now()]);

        $this->artisan('housekeeping:pembagian-otomatis')->expectsOutput('Pembagian hari ini sudah disimpan manual, tidak ditimpa.')->assertSuccessful();
        $this->assertSame($sebelum, $this->potret());
        $this->assertSame($batch, CleaningPriorityBatch::count());

        // Besok pukul 06.00 WITA (tugas kemarin yang belum dimulai sudah dibatalkan 00.05): dibagi otomatis
        Carbon::setTestNow('2026-10-07 06:00:00');
        app(TugasHousekeepingService::class)->batalkanTugasLama();
        $this->artisan('housekeeping:pembagian-otomatis')->assertSuccessful();
        $hari = HousekeepingTask::whereDate('task_date', '2026-10-07')->get();
        $this->assertNotEmpty($hari);
        $this->assertTrue($hari->every(fn ($t) => $t->note === 'Dibuat otomatis: jadwal 06.00'));
        $this->assertSame('jadwal 06.00', PembagianOtomatis::sumber(CleaningPriorityBatch::terbaru(today())));
        $this->assertFalse(PembagianOtomatis::sudahDibagiManual(today()));

        // Halaman tanpa tombol hitung wajib: keterangan diperbarui otomatis dan sumbernya; Hitung ulang dan Bagi ulang tetap ada
        Livewire::actingAs($this->akun('manager'))->test(PrioritasPembersihan::class)
            ->assertSee('Jadwal harian 06.00 WITA · terakhir diperbarui pukul 06.00 WITA (jadwal 06.00) · ')->assertSee('Hitung ulang')->assertDontSee('Hitung prioritas sekarang');
        Livewire::actingAs($this->akun('manager'))->test(PembagianTugas::class)
            ->assertSee('Diperbarui otomatis pukul 06.00 WITA (jadwal 06.00)')->assertSee('Bagi ulang');
    }

    public function test_semua_staf_penuh_kamar_belum_terbagi_dan_manager_diberi_tahu(): void
    {
        // Batas beban HK murni 1 poin: Rahmat dan Rina masing-masing hanya muat satu kamar kosong kotor
        DB::table('settings')->where('setting_key', 'hk_max_workload')->update(['value' => '1']);
        Cache::forget('settings.all');

        $this->kotor('101', RoomStatus::VacantDirty);
        $belum = PembagianOtomatis::belumTerbagi();
        $this->assertNotNull($belum);
        $this->assertSame('10.00', $belum['waktu']);
        $this->assertNotEmpty($belum['kamar']);

        $butir = collect(app(DaftarKerja::class)->kelompok($this->akun('manager')))->flatMap(fn ($k) => $k['butir'])->keyBy('kunci')['pembagian'];
        $this->assertSame(['Semua staf Housekeeping penuh', 'merah', count($belum['kamar'])], [$butir['judul'], $butir['tingkat'], $butir['angka']]);
        $this->assertStringContainsString('Belum terbagi: kamar '.$belum['kamar'][0], $butir['ket']);

        Livewire::actingAs($this->akun('manager'))->test(PembagianTugas::class)->assertSee('Belum terbagi ('.count($belum['kamar']).')');
    }

    public function test_dimatikan_tidak_menghitung_dan_catatan_absensi_tampil(): void
    {
        config(['housekeeping.otomatis' => false]);
        $this->kotor('204', RoomStatus::OccupiedDirty);
        $this->assertSame(0, CleaningPriorityBatch::count());

        Livewire::actingAs($this->akun('manager'))->test(KetersediaanStaf::class)
            ->assertSee('Data kehadiran mengacu pada catatan absensi staf wisma; sistem menampilkannya untuk perencanaan pembagian tugas.');
    }

    public function test_susulan_jadwal_harian_berjalan_sekali_setelah_0600(): void
    {
        $otomatis = app(PembagianOtomatis::class);
        Carbon::setTestNow('2026-10-07 05:30:00');
        app(TugasHousekeepingService::class)->batalkanTugasLama();
        $jumlah = CleaningPriorityBatch::count();

        // Sebelum 06.00 WITA: tidak berjalan dan tidak ditandai
        $this->assertFalse(PembagianOtomatis::perluSusulan());
        $this->assertSame('Belum pukul 06.00 WITA.', $otomatis->susulkanHarian()['alasan']);
        $this->assertFalse(PembagianOtomatis::harianDicoba());
        $this->assertSame($jumlah, CleaningPriorityBatch::count());

        // 08.15: penjadwal tidak jalan pukul 06.00, perintah tiap menit menyusulkannya sekali
        Carbon::setTestNow('2026-10-07 08:15:00');
        $this->assertTrue(PembagianOtomatis::perluSusulan());
        $this->artisan('housekeeping:pembagian-otomatis --antrean')->expectsOutputToContain('Jadwal 06.00 disusulkan:')->assertSuccessful();
        $batch = CleaningPriorityBatch::terbaru(today());
        $this->assertSame($jumlah + 1, CleaningPriorityBatch::count());
        $this->assertSame('jadwal 06.00 (disusulkan)', PembagianOtomatis::sumber($batch));
        $this->assertSame('08:15', $batch->generated_at->format('H:i'));
        $this->assertTrue(HousekeepingTask::whereDate('task_date', '2026-10-07')->get()->every(fn ($t) => $t->note === 'Dibuat otomatis: jadwal 06.00 (disusulkan)'));
        $this->assertFalse(PembagianOtomatis::sudahDibagiManual(today()));

        // Sudah dicoba: tidak berjalan lagi (perintah berikutnya, halaman dibuka, atau dipanggil langsung)
        Carbon::setTestNow('2026-10-07 08:16:00');
        $this->assertFalse(PembagianOtomatis::perluSusulan());
        $this->artisan('housekeeping:pembagian-otomatis --antrean')->doesntExpectOutputToContain('disusulkan')->assertSuccessful();
        $this->assertSame('Jadwal harian hari ini sudah dicoba.', $otomatis->susulkanHarian()['alasan']);
        Livewire::actingAs($this->akun('manager'))->test(PrioritasPembersihan::class)
            ->assertSee('Jadwal harian 06.00 WITA · terakhir diperbarui pukul 08.15 WITA (jadwal 06.00 (disusulkan))');
        $this->assertSame($jumlah + 1, CleaningPriorityBatch::count());
    }

    public function test_susulan_tidak_berjalan_bila_jadwal_sudah_jalan_atau_sudah_dibagi_manual(): void
    {
        $otomatis = app(PembagianOtomatis::class);

        // Jadwal 06.00 berjalan tepat waktu: susulan tidak mengulang
        Carbon::setTestNow('2026-10-07 06:00:00');
        app(TugasHousekeepingService::class)->batalkanTugasLama();
        $this->assertTrue($otomatis->harian()['dijalankan']);
        $jumlah = CleaningPriorityBatch::count();
        Carbon::setTestNow('2026-10-07 09:00:00');
        $this->assertFalse($otomatis->susulkanHarian()['dijalankan']);
        $this->assertSame($jumlah, CleaningPriorityBatch::count());

        // Hari berikutnya Manager sudah menyimpan pembagian manual sebelum susulan sempat jalan: tidak ditimpa
        Carbon::setTestNow('2026-10-08 06:30:00');
        app(TugasHousekeepingService::class)->batalkanTugasLama();
        app(PrioritasPembersihanService::class)->hitungBatch($this->akun('manager'));
        app(PembagianTugasService::class)->simpan($this->akun('manager'), today());
        $sebelum = $this->potret();
        $jumlah = CleaningPriorityBatch::count();
        Carbon::setTestNow('2026-10-08 07:00:00');
        $this->assertSame('Pembagian hari ini sudah disimpan manual, tidak ditimpa.', $otomatis->susulkanHarian()['alasan']);
        $this->assertSame([$sebelum, $jumlah], [$this->potret(), CleaningPriorityBatch::count()]);
        // Ditandai sudah dicoba walau tidak dijalankan, supaya tidak diperiksa ulang tiap menit
        $this->assertTrue(PembagianOtomatis::harianDicoba());

        // Dimatikan: tidak berjalan
        config(['housekeeping.otomatis' => false]);
        Carbon::setTestNow('2026-10-09 07:00:00');
        $this->assertFalse(PembagianOtomatis::perluSusulan());
        $this->assertSame('Pembagian otomatis dimatikan.', $otomatis->susulkanHarian()['alasan']);
    }

    /** @return list<string> */
    private function kamarBertugas(): array
    {
        return HousekeepingTask::with('room')->where('status', '!=', 'cancelled')->get()->pluck('room.room_number')->sort(SORT_NATURAL)->values()->all();
    }
}
