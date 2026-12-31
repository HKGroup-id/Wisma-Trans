<?php

namespace Tests\Feature;

use App\Livewire\Staf\Housekeeping\PembagianTugas;
use App\Livewire\Staf\Housekeeping\TugasSaya;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Models\Customer;
use App\Models\Institution;
use App\Services\Reservasi\ReservasiService;
use App\Services\SmartCleaning\PembagianTugasService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Tugas Saya dan Pembagian Tugas memakai peringkat batch prioritas TERBARU hari itu
 * (PembagianTugasService::peringkatTerbaru dan urutkan), bukan peringkat batch saat tugas dibuat. Urutan: sedang dikerjakan,
 * terbuka menurut peringkat terbaru, terbuka tanpa peringkat (waktu dibuat), selesai. Waktu acuan: 6 Okt 2026.
 */
class UrutanTugasHousekeepingTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->siapkanKriteriaAhp();
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, int> $peringkat nomor kamar => peringkat */
    private function batch(string $jam, array $peringkat): array
    {
        $id = DB::table('cleaning_priority_batches')->insertGetId(['batch_date' => '2026-10-06', 'generated_at' => '2026-10-06 '.$jam, 'ahp_session_id' => 1, 'note' => 'uji']);
        $item = [];
        foreach ($peringkat as $nomor => $rank) {
            $item[$nomor] = DB::table('cleaning_priority_items')->insertGetId(['cleaning_priority_batch_id' => $id, 'room_id' => $this->kamar($nomor)->id,
                'preference_score' => 1 / $rank, 'priority_rank' => $rank]);
        }

        return $item;
    }

    private function tugas(string $nomor, ?int $item, string $status, string $dibuat): int
    {
        $id = DB::table('housekeeping_tasks')->insertGetId(['room_id' => $this->kamar($nomor)->id, 'task_date' => '2026-10-06', 'cleaning_priority_item_id' => $item,
            'workload_point' => 1, 'assignment_method' => $item ? 'greedy' : 'manual', 'status' => $status, 'created_at' => '2026-10-06 '.$dibuat,
            'started_at' => $status === 'in_progress' ? '2026-10-06 10:30:00' : null, 'completed_at' => $status === 'completed' ? '2026-10-06 09:30:00' : null]);
        DB::table('housekeeping_task_assignees')->insert(['housekeeping_task_id' => $id, 'user_id' => $this->akun('hk')->id, 'workload_share' => 1]);

        return $id;
    }

    public function test_UT01_tugas_saya_dan_pembagian_tugas_memakai_peringkat_batch_terbaru(): void
    {
        Carbon::setTestNow('2026-10-06 13:00:00');
        // Batch pagi: A (105) peringkat 1. Tugas B (112) dari Papan Status tanpa item. Batch siang (terbaru): B=1, C=2, A=3
        $pagi = $this->batch('06:00:00', ['105' => 1]);
        $a = $this->tugas('105', $pagi['105'], 'assigned', '06:01:00');
        $b = $this->tugas('112', null, 'assigned', '09:00:00');
        $siang = $this->batch('12:00:00', ['112' => 1, '201' => 2, '105' => 3]);
        $c = $this->tugas('201', $siang['201'], 'assigned', '12:01:00');
        $kerja = $this->tugas('203', null, 'in_progress', '08:00:00');
        $beres = $this->tugas('101', null, 'completed', '07:00:00');

        $this->assertSame([$this->kamar('112')->id => 1, $this->kamar('201')->id => 2, $this->kamar('105')->id => 3],
            app(PembagianTugasService::class)->peringkatTerbaru(today()));

        $lw = Livewire::actingAs($this->akun('hk'))->test(TugasSaya::class);
        $this->assertSame([$kerja, $b, $c, $a, $beres], $lw->viewData('tugas')->pluck('id')->all());
        // Nomor urut di kartu tugas terbuka (Sekarang: pita "urutan n" di atas nomor; Berikutnya: "Urutan n" di bawah nomor); tugas selesai tanpa nomor
        $lw->assertSeeInOrder(['urutan 1', '203', '112', 'Urutan 2', '201', 'Urutan 3', '105', 'Urutan 4', '101'])
            ->assertDontSee('Urutan 5');

        // Manager melihat urutan yang sama
        $per = Livewire::actingAs($this->akun('manager'))->test(PembagianTugas::class)->viewData('tugasPerStaf');
        $this->assertSame([$kerja, $b, $c, $a, $beres], $per[$this->akun('hk')->id]->pluck('id')->all());
    }

    public function test_UT02_label_skema_bayar_langsung_nilai_tetap_upfront(): void
    {
        $i = Institution::create(['name' => 'Dinas PU Luwu Timur', 'address' => 'Jl. Sudirman', 'default_billing_scheme' => 'upfront']);
        $this->assertSame('upfront', $i->fresh()->default_billing_scheme);
        $this->assertSame('Bayar langsung (lunas saat check-out)', $i->ringkasSkema());
        $this->assertSame('Sisa tagihan dibayar langsung oleh penanggung jawab, paling lambat saat check-out.', Institution::KETERANGAN_SKEMA['upfront']);

        // Pelanggan > Instansi: daftar dan pilihan skema
        $this->actingAs($this->akun('manager'))->get(route('staf.pelanggan.instansi'))->assertOk()
            ->assertSee('Bayar langsung (lunas saat check-out)')->assertDontSee('Bayar di muka');

        // Panel Setujui: pilihan skema dan keterangannya
        $pic = Customer::create(['full_name' => 'Fajar Nugroho', 'phone' => '081455500006', 'email' => 'fajar@contoh.id']);
        $layanan = app(ReservasiService::class);
        $r = $layanan->ajukanInstansi($pic, $i, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), 1, 'Rapat', null);
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->set('pilihan', 'terdaftar')->set('instansi', (string) $i->id)->set('skema', 'upfront')
            ->assertSee('Bayar langsung (lunas saat check-out)')->assertSee('Sisa tagihan dibayar langsung oleh penanggung jawab, paling lambat saat check-out.');

        // Dokumen cetak (bukti pemesanan instansi)
        $layanan->setujui($r, $i, [['room_id' => $this->kamar('106')->id, 'price' => 360000]], 'upfront', 'tamu_bayar', null, $this->akun('manager'));
        $html = view('pdf.bukti-instansi', ['r' => $r->fresh(), 'jamCheckIn' => '14.00'])->render();
        $this->assertStringContainsString('skema bayar langsung (lunas saat check-out)', $html);
        $this->assertSame('upfront', $i->fresh()->default_billing_scheme);
    }
}
