<?php

namespace Tests\Feature;

use App\Services\Laporan\LaporanHunian;
use App\Services\Laporan\LaporanOperasional;
use App\Services\Laporan\LaporanPelanggan;
use App\Services\Laporan\LaporanPendapatan;
use App\Services\Laporan\Periode;
use App\Services\Laporan\TujuanGrafik;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Kartu ringkasan Laporan dikurangi menjadi 4 per tab (16), disusun di service sehingga web, PDF, dan CSV sama. Kartu
 * gabungan memakai angka lama (jumlah atau persen) dengan rincian di keterangan; angka lain tetap di grafik/tabel.
 */
class LaporanKartuRingkasTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const JUDUL = [
        'pendapatan' => ['Pendapatan diakui', 'Kas masuk bersih', 'Kamar', 'Pendapatan layanan'],
        'hunian' => ['Okupansi', 'ADR', 'RevPAR', 'Penjualan hilang'],
        'pelanggan' => ['Tamu menginap', 'Tamu berulang', 'Porsi instansi (B2B)', 'Piutang instansi'],
        'operasional' => ['Pesanan layanan', 'Kerusakan selesai', 'Biaya maintenance', 'Tugas housekeeping selesai'],
    ];

    private const LAYANAN = [
        'pendapatan' => LaporanPendapatan::class, 'hunian' => LaporanHunian::class,
        'pelanggan' => LaporanPelanggan::class, 'operasional' => LaporanOperasional::class,
    ];

    private Periode $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Carbon::setTestNow('2026-10-12 10:00:00');
        $this->p = Periode::buat('rentang', '2026-10-01', '2026-10-12');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function q(): array
    {
        return ['periode' => 'rentang', 'dari' => '2026-10-01', 'sampai' => '2026-10-12'];
    }

    public function test_KR01_tiap_tab_tepat_empat_kartu_dengan_judul_baru_dan_tujuan(): void
    {
        foreach (self::LAYANAN as $jenis => $kelas) {
            $d = app($kelas)->dokumen($this->p);
            $this->assertSame(self::JUDUL[$jenis], array_column($d['ringkasan'], 'label'), $jenis);
            foreach ($d['ringkasan'] as $k) {
                // Kartu gabungan tetap punya pembanding periode sebelumnya (kecuali piutang yang memang keadaan saat ini)
                if ($k['label'] !== 'Piutang instansi') {
                    $this->assertNotNull($k['sebelum'], $k['label']);
                }
            }
        }
        foreach (['Pendapatan layanan', 'Penjualan hilang', 'Tamu berulang', 'Porsi instansi (B2B)', 'Pesanan layanan', 'Kerusakan selesai'] as $judul) {
            $this->assertNotNull(TujuanGrafik::judul($judul), $judul);
        }
        $this->assertSame('Melihat apakah wisma berhasil membuat tamu kembali.', TujuanGrafik::judul('Tamu berulang'));
        foreach (['Tidak datang', 'Pembatalan', 'Malam hilang karena Perbaikan', 'Tamu baru', 'Rata-rata waktu perbaikan'] as $lama) {
            $this->assertArrayNotHasKey($lama, TujuanGrafik::JUDUL, $lama);
        }
    }

    public function test_KR02_nilai_kartu_gabungan_dari_angka_lama(): void
    {
        $kartu = fn (string $kelas, string $label) => collect(app($kelas)->dokumen($this->p)['ringkasan'])->firstWhere('label', $label);

        // Pendapatan layanan = F&B + Laundry + Aula
        $kat = app(LaporanPendapatan::class)->diakui($this->p)['kategori'];
        $k = $kartu(LaporanPendapatan::class, 'Pendapatan layanan');
        $this->assertEqualsWithDelta($kat['fnb'] + $kat['laundry'] + $kat['aula'], $k['nilai'], 0.01);
        $this->assertStringStartsWith('F&B Rp', $k['ket']);

        // Penjualan hilang = reservasi batal + tidak datang; malam perbaikan hanya di keterangan
        $g = app(LaporanHunian::class)->pergerakan($this->p);
        $k = $kartu(LaporanHunian::class, 'Penjualan hilang');
        $this->assertSame($g['batal'] + $g['tidakDatang'], $k['nilai']);
        $this->assertSame('Batal '.$g['batal'].' · Tidak datang '.$g['tidakDatang'].' · Perbaikan '.app(LaporanHunian::class)->hilangPerbaikan($this->p).' malam', $k['ket']);

        // Pesanan layanan = F&B + laundry
        $h = app(LaporanOperasional::class)->hitung($this->p);
        $k = $kartu(LaporanOperasional::class, 'Pesanan layanan');
        $this->assertSame($h['fnb'] + $h['laundry'], $k['nilai']);
        $this->assertStringContainsString('F&B '.$h['fnb'].' ('.$h['fnbBatal'].' batal) · Laundry '.$h['laundry'], $k['ket']);
        $k = $kartu(LaporanOperasional::class, 'Kerusakan selesai');
        $this->assertSame($h['mntSelesai'], $k['nilai']);
        $this->assertStringStartsWith('dari '.$h['mntBaru'].' laporan baru · rata-rata ', $k['ket']);
    }

    public function test_KR03_persen_tamu_berulang_dan_porsi_b2b_aman_saat_pembagi_nol(): void
    {
        // 3 tamu, 1 berulang = 33,3%
        $this->assertEqualsWithDelta(33.333, LaporanPelanggan::persenBerulang(['tamu' => 3, 'baru' => 2, 'berulang' => 1]), 0.001);
        $this->assertSame(0.0, LaporanPelanggan::persenBerulang(['tamu' => 0, 'baru' => 0, 'berulang' => 0]));
        // B2B 300.000 dari 1.200.000 = 25%
        $this->assertEqualsWithDelta(25.0, LaporanPelanggan::porsiB2b(['b2b' => ['pendapatan' => 300000], 'b2c' => ['pendapatan' => 900000]]), 0.001);
        $this->assertSame(0.0, LaporanPelanggan::porsiB2b(['b2b' => ['pendapatan' => 0], 'b2c' => ['pendapatan' => 0]]));

        $k = collect(app(LaporanPelanggan::class)->dokumen($this->p)['ringkasan']);
        $this->assertSame('persen', $k->firstWhere('label', 'Tamu berulang')['format']);
        $this->assertMatchesRegularExpression('/^\d+ baru · \d+ berulang$/', $k->firstWhere('label', 'Tamu berulang')['ket']);
        $this->assertMatchesRegularExpression('/^B2B Rp[\d.]+ · B2C Rp[\d.]+$/', $k->firstWhere('label', 'Porsi instansi (B2B)')['ket']);
    }

    public function test_KR04_web_tujuan_kartu_lewat_ikon_info_pdf_dan_csv_empat_kartu(): void
    {
        $manager = $this->akun('manager');
        foreach (self::LAYANAN as $jenis => $kelas) {
            $html = $this->actingAs($manager)->get(route('staf.laporan.'.$jenis, $this->q()))->assertOk()->getContent();
            preg_match_all('/data-kartu="([^"]+)"/', $html, $m);
            $this->assertSame(array_map('e', self::JUDUL[$jenis]), $m[1], $jenis);
            // Kalimat tujuan kartu tidak tampil sebagai teks di bawah judul; data-tujuan hanya untuk grafik/tabel
            $d = app($kelas)->dokumen($this->p);
            $lain = [...array_map(fn ($x) => TujuanGrafik::judul($x['judul']), [...$d['grafik'], ...$d['tabel']]), ...array_values(TujuanGrafik::PERTUMBUHAN)];
            foreach (self::JUDUL[$jenis] as $judul) {
                if ($tujuan = TujuanGrafik::judul($judul)) {
                    // Kalimat yang juga dipakai grafik/tabel di halaman itu (mis. Piutang instansi = tabel Umur piutang) tetap tampil di grafik/tabelnya
                    if (! in_array($tujuan, $lain, true)) {
                        $this->assertStringNotContainsString('data-tujuan>'.e($tujuan), $html, $judul);
                    }
                    $this->assertStringContainsString('aria-label="'.e($tujuan).'"', $html, $judul);
                }
            }
            $this->assertMatchesRegularExpression('/title="[^"]+" aria-label="[^"]+"\s+class="[^"]*" data-info-kartu/', $html, $jenis);
            $this->assertStringContainsString('data-keterangan-kartu', $html);
            $this->assertStringContainsString('grid grid-cols-2 gap-3 lg:grid-cols-4', $html);

            // CSV: 4 baris ringkasan dengan kolom keterangan
            $csv = $this->actingAs($manager)->get(route('staf.laporan.'.$jenis, [...$this->q(), 'format' => 'csv']))->assertOk()->streamedContent();
            $this->assertStringContainsString('Ringkasan;Nilai;"Periode sebelumnya";"Perubahan %";Keterangan', $csv);
            $ringkasan = explode("\n\n", explode("Keterangan\n", $csv, 2)[1])[0];
            $this->assertCount(4, explode("\n", trim($ringkasan)), $jenis);

            // PDF: satu baris 4 kartu
            $pdf = view('pdf.laporan', ['d' => app($kelas)->dokumen($this->p), 'p' => $this->p])->render();
            $this->assertSame(4, substr_count($pdf, '<td class="k"'), $jenis);
        }
    }
}
