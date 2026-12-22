<?php

namespace Tests\Feature;

use App\Http\Controllers\Staf\Admin\PengaturanController;
use App\Livewire\Staf\Housekeeping\KetersediaanStaf;
use App\Models\Setting;
use App\Models\StaffAvailability;
use App\Models\User;
use App\Services\SmartCleaning\BatasBebanStaf;
use App\Services\SmartCleaning\PembagianTugasService;
use App\Services\SmartCleaning\PrioritasPembersihanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Batas beban otomatis Housekeeping: isian manual, multi-role (HK + F&B/FO), atau HK murni dari settings; tugas rangkap
 * dibaca dari peran (user_roles). Greedy berdasarkan rasio (beban + poin) / batas di balik saklar housekeeping.greedy_rasio.
 */
class SmartCleaningBatasBebanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    // Data contoh: Rahmat dan Rina HK murni, Dewi dan Anto F&B + HK, Sari FO + F&B (tanpa HK), "Uji FO dan HK"
    private const RAHMAT = 6;

    private const RINA = 7;

    private const DEWI = 8;

    private const ANTO = 9;

    private const SARI = 10;

    private const UJI_FO_HK = 13;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->siapkanKriteriaAhp();
        Carbon::setTestNow('2026-10-06 10:00:00');
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function batas(int $id, ?Carbon $tanggal = null): array
    {
        return BatasBebanStaf::untuk(User::findOrFail($id), $tanggal ?? today());
    }

    private function ketersediaan(int $id, array $isi): void
    {
        DB::table('staff_availabilities')->insert(['user_id' => $id, 'work_date' => '2026-10-06', 'is_available' => 1, ...$isi]);
    }

    private function setting(string $kunci, string $nilai): void
    {
        DB::table('settings')->where('setting_key', $kunci)->update(['value' => $nilai]);
        Cache::forget('settings.all');
    }

    /* ---------------- Aturan batas ---------------- */

    public function test_BB01_hk_murni_dan_multi_role_tanpa_isian_memakai_batas_otomatis(): void
    {
        // Batas bawaan yang disepakati: HK murni 10 poin, multi-role 5 poin
        $this->assertSame([10.0, 'HK murni'], $this->batas(self::RAHMAT));
        $this->assertSame([5.0, 'Multi-role (HK + F&B)'], $this->batas(self::ANTO));
        $this->assertSame([5.0, 'Multi-role (HK + F&B)'], $this->batas(self::DEWI));
        $this->assertSame([5.0, 'Multi-role (HK + Front Office)'], $this->batas(self::UJI_FO_HK));
        // Peran Admin dan Manager tidak dihitung: staf HK yang juga Manager tetap HK murni
        DB::table('user_roles')->insert([['user_id' => self::RINA, 'role_id' => 1], ['user_id' => self::RINA, 'role_id' => 2]]);
        $this->assertSame([10.0, 'HK murni'], $this->batas(self::RINA));
    }

    public function test_BB02_batas_manual_lama_diabaikan_pembagian_tugas_selalu_otomatis(): void
    {
        // Baris ketersediaan tidak mengubah batas (kolom max_workload sudah dihapus)
        $this->ketersediaan(self::ANTO, []);
        $this->ketersediaan(self::RAHMAT, []);
        $this->assertSame([5.0, 'Multi-role (HK + F&B)'], $this->batas(self::ANTO));
        $this->assertSame([10.0, 'HK murni'], $this->batas(self::RAHMAT));
        $staf = app(PembagianTugasService::class)->staf(today())->keyBy('id');
        $this->assertSame([5.0, 'multirole', 10.0, 'murni'],
            [$staf[self::ANTO]['batas'], $staf[self::ANTO]['jenisBatas'], $staf[self::RAHMAT]['batas'], $staf[self::RAHMAT]['jenisBatas']]);
    }

    public function test_BB03_settings_multi_role_15_dipakai_anto_dan_dewi(): void
    {
        $this->setting('hk_max_workload_multirole', '1.5');
        $staf = app(PembagianTugasService::class)->staf(today())->keyBy('id');
        $this->assertSame([1.5, 1.5, 10.0], [$staf[self::ANTO]['batas'], $staf[self::DEWI]['batas'], $staf[self::RAHMAT]['batas']]);
        // Batas kosong tersimpan NULL, jadi tanggal lain juga ikut nilai baru
        $this->assertSame(1.5, $this->batas(self::DEWI, today()->addDays(3))[0]);
        Livewire::actingAs($this->akun('manager'))->test(KetersediaanStaf::class)
            ->assertSee('Dihitung otomatis: HK murni 10 poin, multi-role 1,5 poin.')->assertSee('1,5 poin');
    }

    /* ---------------- Halaman Ketersediaan Staf ---------------- */

    public function test_BB04_tugas_rangkap_tampil_dari_peran_dan_staf_tanpa_hk_tidak_muncul(): void
    {
        Livewire::actingAs($this->akun('manager'))->test(KetersediaanStaf::class)
            ->assertDontSee('Kosongkan bila tidak ada perubahan')->assertDontSee('(opsional)')
            ->assertSee('Dihitung otomatis: HK murni 10 poin, multi-role 5 poin. Kamar kosong kotor 1 poin, kamar terisi kotor 0,5 poin.')
            ->assertDontSee('merangkap tugas hari ini')
            // Kolom staf: peran rangkap dari user_roles dan batas otomatis BatasBebanStaf, baca saja
            ->assertSeeHtml('data-batas-staf="'.self::ANTO.'" data-jenis-batas="multirole">Rangkap F&amp;B · 5 poin</div>')
            ->assertSeeHtml('data-batas-staf="'.self::DEWI.'" data-jenis-batas="multirole">Rangkap F&amp;B · 5 poin</div>')
            ->assertSeeHtml('data-batas-staf="'.self::RAHMAT.'" data-jenis-batas="murni">HK murni · 10 poin</div>')
            ->assertSeeHtml('data-batas-staf="'.self::RINA.'" data-jenis-batas="murni">HK murni · 10 poin</div>')
            ->assertSeeHtml('data-batas-staf="'.self::UJI_FO_HK.'" data-jenis-batas="multirole">Rangkap Front Office · 5 poin</div>')
            ->assertDontSeeHtml('.batas"')->assertDontSee('(otomatis)')
            // Sari (FO + F&B) bukan staf Housekeeping
            ->assertDontSee('Sari Puspita')->assertSee('Anto Saputra');
        $this->assertNotContains(self::SARI, PembagianTugasService::stafHousekeeping()->pluck('id')->all());
    }

    public function test_BB05_simpan_hadir_dengan_catatan_tanpa_awalan_dan_batas_tetap_otomatis(): void
    {
        $this->ketersediaan(self::ANTO, []);
        Livewire::actingAs($this->akun('manager'))->test(KetersediaanStaf::class)
            ->call('terapkan', self::ANTO, today()->toDateString(), 'hadir', 'Bantu resto sore')
            ->call('simpan')->assertHasNoErrors();
        $k = StaffAvailability::where('user_id', self::ANTO)->first();
        $this->assertSame([true, 'Bantu resto sore'], [$k->is_available, $k->note]);
        $this->assertSame([5.0, 'Multi-role (HK + F&B)'], $this->batas(self::ANTO));
    }

    public function test_BB06_staf_tidak_hadir_kapasitas_turun_catatan_berawalan_status(): void
    {
        $l = Livewire::actingAs($this->akun('manager'))->test(KetersediaanStaf::class)
            ->call('terapkan', self::RINA, today()->toDateString(), 'izin', 'Izin keluarga')
            ->assertSee('Simpan (1 perubahan)')
            ->call('simpan')->assertHasNoErrors()->assertSee('Simpan')
            ->assertSeeHtml('aria-label="Rina Wulandari, '.today()->translatedFormat('D j M').': Izin (Izin keluarga)"');
        // Kapasitas hari itu berkurang 10 poin (batas HK murni Rina) dan ditulis dengan warna peringatan
        $this->assertStringContainsString('data-kapasitas="'.today()->toDateString().'"', $l->html());
        $k = StaffAvailability::where('user_id', self::RINA)->first();
        $this->assertSame([false, '[Izin] Izin keluarga'], [$k->is_available, $k->note]);
    }

    /* ---------------- Pengaturan ---------------- */

    public function test_BB07_pengaturan_housekeeping_dua_angka_dan_peringatan_tidak_memblokir(): void
    {
        $this->actingAs($this->akun('admin'))->get(route('staf.pengaturan'))->assertOk()
            ->assertSee('Batas beban staf HK murni')->assertSee('Batas beban staf multi-role')
            ->assertDontSee('merangkap hari itu')->assertSee('data-peringatan-multirole', false)
            ->assertSee('style="display: none;"', false);

        $isi = Setting::all()->pluck('value', 'setting_key')->merge(['hk_max_workload' => '4', 'hk_max_workload_multirole' => '5'])->all();
        $this->actingAs($this->akun('admin'))->putJson(route('staf.pengaturan.update'), $isi)->assertOk()
            ->assertJsonPath('pesan', 'Pengaturan disimpan dan langsung berlaku. '.PengaturanController::PERINGATAN_MULTIROLE);
        $this->assertSame([5.0, 'Multi-role (HK + F&B)'], $this->batas(self::ANTO));

        // Multi-role tidak melebihi HK murni: tanpa peringatan
        $isi['hk_max_workload_multirole'] = '2';
        $this->actingAs($this->akun('admin'))->putJson(route('staf.pengaturan.update'), $isi)->assertOk()
            ->assertJsonPath('pesan', 'Pengaturan disimpan dan langsung berlaku.');
    }

    /* ---------------- File SQL ---------------- */

    public function test_BB08_file_sql_data_tetap_berisi_batas_beban_dan_tanpa_kolom_tugas_rangkap(): void
    {
        $isi = file_get_contents(database_path('sql/struktur-dan-data-tetap.sql'));
        // Batas yang disepakati: HK murni 10 poin, multi-role 5 poin
        $this->assertMatchesRegularExpression("/VALUES \('hk_max_workload','10',/", $isi);
        $this->assertMatchesRegularExpression("/VALUES \('hk_max_workload_multirole','5',/", $isi);

        // Tugas rangkap dibaca dari peran: kolom secondary_duty tidak ada di skema maupun di file struktur
        $this->assertStringNotContainsString('secondary_duty', $isi);
        $this->assertStringNotContainsString('secondary_duty', file_get_contents(database_path('sql/struktur.sql')));
        $this->assertFalse(Schema::hasColumn('staff_availabilities', 'secondary_duty'));
    }

    /* ---------------- Skenario demo: mode lama dan mode rasio ---------------- */

    /** Urutan staf Rahmat, Rina, Anto, Dewi; Anto dan Dewi multi-role (batas 5), Rahmat HK murni (10), Rina (dan staf uji) tidak hadir; urutan prioritas 207, 109, 114, 101, 102. */
    private function skenarioDemo(bool $rasio): array
    {
        config(['housekeeping.greedy_rasio' => $rasio]);
        $this->ketersediaan(self::RINA, ['is_available' => 0]);
        $this->ketersediaan(self::UJI_FO_HK, ['is_available' => 0]);

        DB::table('rooms')->where('status', '!=', 'maintenance')->update(['status' => 'available', 'dirty_since' => null]);
        foreach (['207' => ['vacant_dirty', '05:00'], '109' => ['vacant_dirty', '05:10'], '114' => ['vacant_dirty', '05:20'],
            '101' => ['occupied_dirty', '08:20'], '102' => ['occupied_dirty', '08:30']] as $nomor => [$status, $jam]) {
            DB::table('rooms')->where('room_number', $nomor)->update(['status' => $status, 'dirty_since' => '2026-10-06 '.$jam.':00']);
        }
        app(PrioritasPembersihanService::class)->hitungBatch($this->akun('manager'));
        $u = app(PembagianTugasService::class)->usulan(today());

        $urutan = collect($u['penugasan'])->flatten(1)->sortBy('peringkat')->pluck('nomor')->all();
        $this->assertSame(['207', '109', '114', '101', '102'], $urutan, 'Urutan prioritas skenario');
        $this->assertSame([], $u['belum']);
        $batas = $u['staf']->keyBy('id');
        $this->assertSame([5.0, 5.0, 10.0], [$batas[self::ANTO]['batas'], $batas[self::DEWI]['batas'], $batas[self::RAHMAT]['batas']]);
        $this->assertSame(['F&B', 'F&B', null, null], [$batas[self::ANTO]['rangkap'], $batas[self::DEWI]['rangkap'], $batas[self::RAHMAT]['rangkap'], $batas[self::RINA]['rangkap']]);
        // Tidak ada staf yang melewati batas efektifnya
        foreach ($u['staf'] as $s) {
            $this->assertLessThanOrEqual($s['batas'] + 1e-9, $u['beban'][$s['id']] ?? 0.0, $s['nama']);
        }

        return $u;
    }

    private function kamar(array $u, int $staf): array
    {
        return collect($u['penugasan'][$staf] ?? [])->pluck('nomor')->all();
    }

    /** Urutan tampilan: HK murni (Rahmat, Rina) lalu multi-role (Anto, Dewi, staf uji), Rina tidak hadir tetap di posisinya. */
    private const NAMA_URUT = ['Rahmat Hidayat', 'Rina Wulandari', 'Anto Saputra', 'Dewi Anggraini', 'Uji FO dan HK'];

    /** Papan Pembagian Tugas: kolom hanya untuk staf hadir (Rina tidak hadir, disebut di baris "Tidak hadir hari ini"). */
    private static function kolomHadir(): array
    {
        return array_values(array_diff(self::NAMA_URUT, ['Rina Wulandari']));
    }

    public function test_BB09_skenario_demo_mode_lama_beban_terkecil(): void
    {
        $u = $this->skenarioDemo(false);

        // Seri beban (dan jumlah tugas) dipecah urutan staf: Rahmat, Anto, Dewi
        $this->assertSame(['207', '101'], $this->kamar($u, self::RAHMAT));
        $this->assertSame(['109', '102'], $this->kamar($u, self::ANTO));
        $this->assertSame(['114'], $this->kamar($u, self::DEWI));
        $this->assertSame([1.5, 1.5, 1.0], [$u['beban'][self::RAHMAT], $u['beban'][self::ANTO], $u['beban'][self::DEWI]]);
    }

    public function test_BB10_skenario_demo_mode_rasio(): void
    {
        $u = $this->skenarioDemo(true);

        // Rasio (beban + poin) / batas terkecil, seri dipecah urutan staf
        $this->assertSame(['207', '109'], $this->kamar($u, self::RAHMAT));
        $this->assertSame(['114'], $this->kamar($u, self::ANTO));
        $this->assertSame(['101', '102'], $this->kamar($u, self::DEWI));
        $this->assertSame([0.2, 0.2, 0.2], [$u['rasio'][self::RAHMAT], $u['rasio'][self::ANTO], $u['rasio'][self::DEWI]]);

        // Setelah disimpan, halaman Pembagian Tugas menampilkan persentase beban dan sumber batas tiap staf, dalam urutan yang sama
        app(PembagianTugasService::class)->simpan($this->akun('manager'), today());
        $this->actingAs($this->akun('manager'))->get(route('staf.housekeeping.pembagian'))->assertOk()
            ->assertSee('/ 10 poin')->assertSee('/ 5 poin')->assertSee('20%')->assertSee('multi-role')->assertSee('HK murni')
            ->assertSee('rangkap: F&B')->assertSeeInOrder(['Rahmat Hidayat', 'Anto Saputra', 'Dewi Anggraini'])
            ->assertSee('Tidak hadir hari ini: Rina Wulandari, Uji FO dan HK');
    }

    public function test_BB11_satu_urutan_staf_hk_murni_dulu_lalu_multi_role_untuk_tampilan_dan_greedy(): void
    {
        $this->ketersediaan(self::RINA, ['is_available' => 0]);
        $ids = [self::RAHMAT, self::RINA, self::ANTO, self::DEWI, self::UJI_FO_HK];

        $this->assertSame($ids, PembagianTugasService::stafHousekeeping()->pluck('id')->all());
        // Kunci "urutan" untuk pemecah seri Greedy = posisi yang sama; staf tidak hadir tidak dipindah ke bawah
        $staf = app(PembagianTugasService::class)->staf(today());
        $this->assertSame($ids, $staf->pluck('id')->all());
        $this->assertSame([0, 1, 2, 3, 4], $staf->pluck('urutan')->all());
        $this->assertFalse($staf[1]['hadir']);

        Livewire::actingAs($this->akun('manager'))->test(KetersediaanStaf::class)->assertSeeInOrder(self::NAMA_URUT);
        // Kartu staf Pembagian Tugas tampil setelah ada batch prioritas
        app(PrioritasPembersihanService::class)->hitungBatch($this->akun('manager'));
        $this->actingAs($this->akun('manager'))->get(route('staf.housekeeping.pembagian'))->assertOk()
            ->assertSeeInOrder(self::kolomHadir())->assertSee('Tidak hadir hari ini: Rina Wulandari');

        // Nama baru di kelompok HK murni tetap di atas semua staf multi-role
        DB::table('users')->where('id', self::RINA)->update(['name' => 'Zainal Arifin']);
        $this->assertSame([self::RAHMAT, self::RINA, self::ANTO, self::DEWI, self::UJI_FO_HK], PembagianTugasService::stafHousekeeping()->pluck('id')->all());
    }
}
