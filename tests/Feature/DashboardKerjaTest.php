<?php

namespace Tests\Feature;

use App\Livewire\Staf\Dashboard\KerjaHariIni;
use App\Models\Customer;
use App\Models\HousekeepingTask;
use App\Models\ReservationLog;
use App\Models\Role;
use App\Services\Dashboard\DaftarKerja;
use App\Services\Notifikasi\WhatsAppService;
use App\Support\KesehatanSistem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Dashboard: daftar kerja hari ini per peran (App\Services\Dashboard\DaftarKerja), butir beres, kolom samping, dan
 * kesehatan sistem Admin. Waktu acuan Senin, 12 Okt 2026 pukul 10.00 WITA.
 */
class DashboardKerjaTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-10-12 10:00:00');
        $this->withoutVite();
        Notification::fake();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param  list<array{0: ?string, 1: string, 2: string, 3: string}>  $baris  kamar, masuk, keluar, status baris */
    private function reservasi(string $status, array $baris): int
    {
        $tamu = Customer::create(['full_name' => 'Lukas Wibowo', 'phone' => '081377'.str_pad((string) ++$this->n, 2, '0', STR_PAD_LEFT).'2468']);
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-K'.$this->n, 'customer_id' => $tamu->id, 'booking_channel' => 'walk_in', 'status' => $status]);
        foreach ($baris as [$kamar, $masuk, $keluar, $st]) {
            $room = $kamar ? $this->kamar($kamar) : null;
            DB::table('reservation_rooms')->insert(['reservation_id' => $rsv, 'room_type_id' => $room?->room_type_id ?? $this->tipe('STD')->id,
                'room_id' => $room?->id, 'check_in_date' => $masuk, 'check_out_date' => $keluar, 'price_per_night' => 400000, 'status' => $st,
                'actual_check_in_at' => $st === 'booked' ? null : $masuk.' 14:30:00']);
        }

        return $rsv;
    }

    private function butir(string $akun): Collection
    {
        return collect(app(DaftarKerja::class)->kelompok($this->akun($akun)))->flatMap(fn ($k) => $k['butir'])->keyBy('kunci');
    }

    public function test_K01_setiap_peran_hanya_melihat_butir_sesuai_izinnya(): void
    {
        $this->siapkanKriteriaAhp();
        $harap = [
            // Pengembalian dana diproses Manager saja: butir refund tidak untuk FO
            'fo' => ['kedatangan', 'datang-terlambat', 'belum-check-in', 'keberangkatan', 'lewat-check-out', 'uang-muka', 'laundry-baru'],
            'manager' => ['refund', 'pengajuan-instansi', 'pengajuan-lewat', 'belum-check-in', 'instansi-uang-muka', 'kamar-pengganti', 'pengajuan-aula', 'tagihan-terbit', 'pengingat', 'piutang-lewat', 'piutang-segera', 'kerusakan',
                'jalur-cepat', 'perawatan-lewat', 'perawatan', 'prioritas', 'ketersediaan', 'pembagian'],
            'hk' => ['tugas-saya', 'laundry-proses'],
            'fnb' => ['antrean', 'terjadwal', 'menu-habis', 'acara-aula'],
            'admin' => ['foto-tipe', 'foto-aula', 'foto-menu', 'unit-pasang', 'tanpa-peran', 'tipe-kosong'],
        ];
        foreach ($harap as $akun => $kunci) {
            $this->assertEqualsCanonicalizing($kunci, $this->butir($akun)->keys()->all(), $akun);
        }

        // Halaman: butir peran lain tidak tampil
        $this->actingAs($this->akun('fo'))->get(route('staf.dashboard'))->assertOk()->assertSee('Kedatangan hari ini belum check-in')
            ->assertDontSee('Pengajuan instansi menunggu persetujuan')->assertDontSee('Pesanan di antrean dapur')->assertDontSee('Tugas saya hari ini');
        $this->actingAs($this->akun('manager'))->get(route('staf.dashboard'))->assertOk()->assertSee('Pengajuan instansi menunggu persetujuan')
            ->assertDontSee('Kedatangan hari ini belum check-in')->assertDontSee('Tugas saya hari ini');
        $this->actingAs($this->akun('hk'))->get(route('staf.dashboard'))->assertOk()->assertSee('Tugas saya hari ini')
            ->assertDontSee('Pesanan di antrean dapur')->assertDontSee('Piutang lewat jatuh tempo')->assertDontSee('data-aktivitas', false);
        // F&B: antrean dapur tampil sebagai kartu sendiri, bukan butir daftar kerja
        $this->actingAs($this->akun('fnb'))->get(route('staf.dashboard'))->assertOk()->assertSee('data-antrean-dapur', false)->assertDontSee('Pesanan di antrean dapur')
            ->assertDontSee('Kedatangan hari ini belum check-in')->assertDontSee('Kesehatan sistem');
        $this->actingAs($this->akun('admin'))->get(route('staf.dashboard'))->assertOk()->assertSee('Tipe kamar tanpa kamar aktif')
            ->assertSee('Kesehatan sistem')->assertSee('data-staf-per-peran', false)->assertDontSee('Kedatangan hari ini belum check-in');
    }

    public function test_K02_angka_butir_sesuai_data_dan_jadwal_hari_ini(): void
    {
        $this->reservasi('confirmed', [['105', '2026-10-12', '2026-10-14', 'booked']]);
        $this->reservasi('confirmed', [[null, '2026-10-12', '2026-10-13', 'booked']]);
        $this->reservasi('checked_in', [['104', '2026-10-10', '2026-10-12', 'checked_in']]);

        $fo = $this->butir('fo');
        $this->assertSame(2, $fo['kedatangan']['angka']);
        $html = Livewire::actingAs($this->akun('fo'))->test(KerjaHariIni::class)->html();
        $this->assertMatchesRegularExpression('/data-butir="kedatangan" data-tingkat="kuning".*?data-angka>2</s', $html);

        // Kartu kepala dan Tamu hari ini (menggantikan Jadwal hari ini): kedatangan 14.00 dengan nomor kamar, keberangkatan di tab Pulang
        $this->actingAs($this->akun('fo'))->get(route('staf.dashboard'))->assertOk()
            ->assertSee('data-kartu-ringkas-butir="kedatangan"', false)->assertDontSee('data-jadwal-hari-ini', false)
            ->assertSeeInOrder(['data-panel-tamu="datang"', '14.00', 'RSV-K1', 'Kamar 105', 'data-panel-tamu="pulang"', 'RSV-K3', 'Kamar 104']);
    }

    public function test_K03_butir_berangka_nol_tampil_beres_di_bawah_dan_kemajuan(): void
    {
        $this->reservasi('confirmed', [[null, '2026-10-12', '2026-10-13', 'booked']]);

        $html = Livewire::actingAs($this->akun('fo'))->test(KerjaHariIni::class)->html();
        $fo = $this->butir('fo');
        $beres = $fo->where('beres', true)->count();
        $this->assertSame(6, $beres);
        $this->assertStringContainsString("{$beres} dari 7 beres", $html);
        // Butir yang belum beres di atas, yang beres pudar dengan teks Beres di bawah
        $this->assertSame('kedatangan', $fo->keys()->first());
        $this->assertMatchesRegularExpression('/data-butir="kedatangan" data-tingkat="kuning".*data-butir="laundry-baru" data-tingkat="beres"/s', $html);
        $this->assertStringContainsString('Beres', $html);
        $this->assertStringNotContainsString('Semua pekerjaan hari ini beres.', $html);

        // Housekeeping tanpa tugas dan laundry: semua beres
        Livewire::actingAs($this->akun('hk'))->test(KerjaHariIni::class)->assertSee('Semua pekerjaan hari ini beres.')->assertSee('2 dari 2 beres');

        // Tugas saya: kamar berikutnya disebut
        $t = HousekeepingTask::create(['room_id' => $this->kamar('201')->id, 'task_date' => '2026-10-12', 'workload_point' => 1, 'status' => 'assigned']);
        $t->assignees()->create(['user_id' => $this->akun('hk')->id, 'workload_share' => 1]);
        $this->assertSame([1, 'Berikutnya: Kamar 201'], [$this->butir('hk')['tugas-saya']['angka'], $this->butir('hk')['tugas-saya']['ket']]);
    }

    public function test_K04_peringatan_penjadwal_bila_denyut_lebih_dari_30_menit(): void
    {
        // Peringatan di Daftar kerja: judul tebal dan perintah dalam kode kecil; lencana Penjadwal merah menuju peringatannya
        $peringatan = 'Penjadwal tidak berjalan.';
        // Belum pernah berjalan
        $this->actingAs($this->akun('admin'))->get(route('staf.dashboard'))->assertOk()->assertSee($peringatan)->assertSee('Belum pernah tercatat berjalan.');

        Cache::forever(KesehatanSistem::KUNCI_DENYUT, now()->subMinutes(31)->toIso8601String());
        $this->actingAs($this->akun('admin'))->get(route('staf.dashboard'))->assertOk()->assertSee($peringatan)->assertSee('data-penjadwal-mati', false)
            ->assertSee('<code class="ml-1 whitespace-nowrap rounded bg-white/80 px-1.5 py-0.5 font-mono text-[12px] text-ink-900">php artisan schedule:work</code>', false)
            ->assertSee('href="#peringatan-penjadwal"', false)->assertSee('id="peringatan-penjadwal"', false);

        KesehatanSistem::denyutPenjadwal();
        $this->actingAs($this->akun('admin'))->get(route('staf.dashboard'))->assertOk()->assertDontSee($peringatan)->assertDontSee('data-penjadwal-mati', false)
            ->assertSee('Penjadwal: Berjalan');
        // Hanya untuk Admin
        Cache::forget(KesehatanSistem::KUNCI_DENYUT);
        $this->actingAs($this->akun('manager'))->get(route('staf.dashboard'))->assertOk()->assertDontSee($peringatan);
    }

    public function test_K05_kesehatan_whatsapp_dan_error_log(): void
    {
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::sequence()->push(['status' => true])->push(['status' => false, 'reason' => 'device disconnected'])]);
        app(WhatsAppService::class)->kirim('081234567890', 'Uji');
        $this->assertTrue(KesehatanSistem::ringkasan()['whatsapp']['terakhir']['berhasil']);
        app(WhatsAppService::class)->kirim('081234567890', 'Uji');
        $wa = KesehatanSistem::ringkasan()['whatsapp']['terakhir'];
        $this->assertSame([false, 'device disconnected'], [$wa['berhasil'], $wa['keterangan']]);
        $this->actingAs($this->akun('admin'))->get(route('staf.dashboard'))->assertOk()->assertSee('Kiriman WhatsApp terakhir gagal.')->assertSee('device disconnected')
            ->assertSee('href="#peringatan-whatsapp"', false)->assertSee('layanan perlu perhatian');
    }

    public function test_K06_pengguna_multi_peran_melihat_gabungan_per_peran(): void
    {
        $fohk = $this->akun('fo_hk');
        $this->actingAs($fohk)->get(route('staf.dashboard'))->assertOk()
            ->assertSee('data-kelompok-kerja="front_office"', false)->assertSee('data-kelompok-kerja="housekeeping"', false)
            ->assertSeeInOrder(['Front Office', 'Kedatangan hari ini belum check-in', 'Housekeeping', 'Tugas saya hari ini']);

        // Admin sekaligus Manager: halaman tetap 200, kelompok Manager dan Admin
        $admin = $this->akun('admin');
        $admin->roles()->attach(Role::where('code', 'manager')->value('id'));
        $this->actingAs($admin->fresh())->get(route('staf.dashboard'))->assertOk()
            ->assertSee('data-kelompok-kerja="manager"', false)->assertSee('data-kelompok-kerja="admin"', false);
    }

    public function test_K07_denyut_dashboard_membawa_versi_daftar_kerja_yang_ikut_berubah(): void
    {
        $fo = $this->akun('fo');
        $awal = $this->actingAs($fo)->getJson(route('staf.denyut', ['kerja' => 1]))->assertOk()->json('versi.kerja');
        $this->assertNotEmpty($awal);
        $this->actingAs($fo)->getJson(route('staf.denyut'))->assertOk()->assertJsonMissingPath('versi.kerja');
        // Halaman Dashboard memasang denyut dengan ?kerja=1
        $this->actingAs($fo)->get(route('staf.dashboard'))->assertSee('data-denyut="'.route('staf.denyut', ['kerja' => 1]).'"', false);

        $this->reservasi('confirmed', [[null, '2026-10-12', '2026-10-13', 'booked']]);
        $this->travel(4)->seconds();
        $this->assertNotSame($awal, $this->actingAs($fo)->getJson(route('staf.denyut', ['kerja' => 1]))->json('versi.kerja'));

        // Berubah karena waktu: lewat jam check-out tanpa perubahan data
        $this->reservasi('checked_in', [['104', '2026-10-10', '2026-10-12', 'checked_in']]);
        $this->travel(4)->seconds();
        $sebelum = $this->actingAs($fo)->getJson(route('staf.denyut', ['kerja' => 1]))->json('versi.kerja');
        Carbon::setTestNow('2026-10-12 12:01:00');
        $this->assertNotSame($sebelum, $this->actingAs($fo)->getJson(route('staf.denyut', ['kerja' => 1]))->json('versi.kerja'));
    }

    public function test_K08_aktivitas_terakhir_dan_saringan_peran_pengguna(): void
    {
        $rsv = $this->reservasi('checked_in', [['104', '2026-10-11', '2026-10-13', 'checked_in']]);
        ReservationLog::create(['reservation_id' => $rsv, 'event_type' => 'status_change', 'status' => 'checked_in',
            'changed_by' => $this->akun('fo')->id, 'changed_at' => now()->subMinutes(10)]);
        $this->actingAs($this->akun('manager'))->get(route('staf.dashboard'))->assertOk()->assertSee('data-aktivitas', false)
            ->assertSee('Yusuf')->assertSee('check-in RSV-K1')->assertSee('10 menit lalu');
        $this->actingAs($this->akun('fo'))->get(route('staf.dashboard'))->assertOk()->assertDontSee('data-aktivitas', false);

        // Staf aktif per peran: tautan ke Pengguna tersaring
        $this->actingAs($this->akun('admin'))->get(route('staf.dashboard'))->assertSee(route('staf.pengguna.index', ['peran' => 'front_office']), false);
        $fo = (string) Role::where('code', 'front_office')->value('id');
        $this->actingAs($this->akun('admin'))->get(route('staf.pengguna.index', ['peran' => 'front_office']))->assertOk()
            ->assertSee('saringPeran\u0022:[\u0022'.$fo.'\u0022]', false);
    }

    public function test_K09_dashboard_admin_ringkas(): void
    {
        $html = $this->actingAs($this->akun('admin'))->get(route('staf.dashboard'))->assertOk()
            ->assertSee('data-dashboard-admin', false)
            // Kepala: salam tanpa titik, peran huruf biasa, pintasan
            ->assertSeeHtml('href="'.route('staf.tipe-kamar.create').'"')->assertSeeHtml('href="'.route('staf.layanan.create').'"')
            ->assertSeeHtml('href="'.route('staf.pengguna.create').'"')->assertSee('+ Tipe kamar')->assertSee('+ Menu')->assertSee('+ Pengguna')
            // Kartu: tiga kartu Admin dan Kesehatan sistem; "/ n" kecil
            ->assertSee('data-kartu-ringkas-butir="staf-aktif"', false)->assertSee('data-kartu-kesehatan', false)
            ->assertSee('data-lencana-sistem', false)
            // Kanan hanya satu kartu Operasional (Hari ini / Bulan ini) dan catatan baca saja
            ->assertSee('data-operasional-ringkas', false)->assertSee('data-segmen="bulan"', false)->assertSee('data-panel-bulan', false)
            ->assertSee('Tampilan baca saja · laporan lengkap ada di menu Manager')
            ->assertDontSee('data-jadwal-hari-ini', false)->assertDontSee('data-aktivitas', false)->assertDontSee('id="judul-hari-ini"', false)
            ->assertDontSee('data-kesehatan-sistem', false)->getContent();
        $this->assertMatchesRegularExpression('/Selamat (pagi|siang|sore|malam), \w+<\/h2>/', $html);
        $this->assertStringNotContainsString('uppercase tracking-[.08em] text-ink-500">Administrator', $html);

        // Semua layanan normal: penjadwal berjalan, token WhatsApp dan kunci Midtrans terisi (Email belum tercatat = abu, bukan masalah)
        KesehatanSistem::denyutPenjadwal();
        config(['services.fonnte.token' => 'uji-fonnte', 'services.midtrans.server_key' => 'uji', 'services.midtrans.client_key' => 'uji']);
        $this->actingAs($this->akun('admin'))->get(route('staf.dashboard'))->assertOk()
            ->assertSee('Semua layanan normal')->assertDontSee('data-peringatan-sistem', false)->assertDontSee('data-lencana-sistem="merah"', false);

        // Daftar kerja ringkas: semua beres menyembunyikan butir beres, dengan tautan tampilkan/sembunyikan
        $admin = Livewire::actingAs($this->akun('admin'))->test(KerjaHariIni::class, ['ringkas' => true]);
        $kelompok = $admin->viewData('kelompok');
        $semuaBeres = collect($kelompok)->flatMap(fn ($g) => $g['butir'])->every(fn ($b) => $b['beres']);
        $admin->assertSee('data-ringkas', false);
        if ($semuaBeres) {
            $admin->assertSee('Semua pekerjaan data master beres')->assertSee('Tampilkan yang beres');
        } else {
            $admin->assertSee('Tipe kamar tanpa kamar aktif')->assertDontSee('data-semua-beres', false);
        }
    }
}
