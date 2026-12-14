<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Tanya jawab di halaman Kontak: chip kategori dengan jumlah pertanyaan (dihitung dari data), kolom cari, kartu dua kolom
 * dengan nomor urut per kategori untuk Alpine (saringTanya), label kategori, dan atribut aksesibilitas.
 */
class KontakPertanyaanUmumTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
    }

    /** Butir pertanyaan dari HTML: [kategori, nomor semua, nomor kategori]. */
    private function butir(string $html): array
    {
        preg_match_all('/<li x-show="cocok\(\d+\)" data-kategori="([^"]+)" data-nomor-semua="(\d+)" data-nomor-kategori="(\d+)"/', $html, $m, PREG_SET_ORDER);

        return array_map(fn ($x) => [$x[1], (int) $x[2], (int) $x[3]], $m);
    }

    public function test_KP01_chip_dengan_jumlah_dari_data_pertanyaan(): void
    {
        $html = $this->get(route('kontak'))->assertOk()->assertSee('x-data="saringTanya(', false)
            ->assertSee('Pertanyaan yang sering ditanyakan')->getContent();
        $butir = $this->butir($html);
        $this->assertNotEmpty($butir);

        $harap = ['Semua' => count($butir)] + collect($butir)->countBy(0)->all();
        preg_match_all('/data-kategori-chip="([^"]+)" data-jumlah="(\d+)"/', $html, $chip, PREG_SET_ORDER);
        $this->assertSame($harap, collect($chip)->mapWithKeys(fn ($c) => [$c[1] => (int) $c[2]])->all());
        foreach ($harap as $k => $n) {
            $this->assertMatchesRegularExpression('/data-kategori-chip="'.preg_quote($k, '/').'"[^>]*>\s*'.preg_quote($k, '/').'<span[^>]*>'.$n.'<\/span>/s', $html, $k);
        }
        // Chip Semua aktif sejak awal (data-aktif dari server, kemudian dikendalikan Alpine)
        $this->assertMatchesRegularExpression('/aria-pressed="true"\s+:data-aktif="kategori === \'Semua\'"\s+data-aktif\s/', $html);
    }

    public function test_KP02_nomor_urut_per_kategori_dan_label_kategori(): void
    {
        $html = $this->get(route('kontak'))->getContent();
        $butir = $this->butir($html);
        $this->assertSame(range(1, count($butir)), array_column($butir, 1));
        foreach (collect($butir)->groupBy(0) as $kat => $isi) {
            $this->assertSame(range(1, $isi->count()), $isi->pluck(2)->all(), $kat);
        }
        $this->assertStringContainsString('x-text="nomor(1, 1)" data-nomor-tanya>01</span>', $html);
        $this->assertSame(count($butir), substr_count($html, 'data-label-kategori>'));
        $this->assertStringContainsString('data-label-kategori>Pembayaran</span>', $html);
    }

    public function test_KP03_atribut_aksesibilitas_tetap_ada(): void
    {
        $html = $this->get(route('kontak'))->getContent();
        $n = count($this->butir($html));
        $this->assertSame(count(collect($this->butir($html))->countBy(0)) + 1, substr_count($html, ':aria-pressed="(kategori === '));
        $this->assertSame($n, substr_count($html, 'aria-controls="jawab-'));
        $this->assertSame($n, substr_count($html, ':aria-expanded="(buka === '));
        for ($i = 0; $i < $n; $i++) {
            $this->assertStringContainsString('id="jawab-'.$i.'" role="region" aria-labelledby="tanya-'.$i.'"', $html);
        }
        // Jawaban tertutup tidak bisa difokus (inert); hanya jawaban pertama terbuka
        $this->assertSame($n - 1, preg_match_all('/id="jawab-\d+"[^>]*\sinert[\s>]/', $html));
    }

    public function test_KP04_kolom_cari_dan_pesan_kosong(): void
    {
        $html = $this->get(route('kontak'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<input id="cari-tanya" type="search" x-model="cari" placeholder="Cari pertanyaan…"/', $html);
        $this->assertStringContainsString('<label for="cari-tanya" class="sr-only">Cari pertanyaan</label>', $html);
        // Teks cari = pertanyaan + jawaban huruf kecil, dikirim ke Alpine
        $this->assertStringContainsString('jam berapa check-in dan check-out?', $html);
        $this->assertStringContainsString('teks.includes(kata)', $html);
        // Tidak ada yang cocok: ajakan bertanya lewat WhatsApp
        $this->assertStringContainsString('x-show="kosong"', $html);
        $this->assertStringContainsString('Belum ada jawaban untuk itu.', $html);
        $this->assertStringContainsString('href="https://wa.me/'.config('wisma.whatsapp').'?text='.rawurlencode('Halo Wisma Trans, saya ingin bertanya.').'" target="_blank" rel="noopener" class="mt-2', $html);
        $this->assertStringContainsString('Tanya resepsionis di WhatsApp', $html);
    }
}
