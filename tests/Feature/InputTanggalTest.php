<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Input tanggal bersama (x-input-tanggal): tampil dd/mm/yyyy dengan nama hari, nilai yang dikirim tetap Y-m-d. */
class InputTanggalTest extends TestCase
{
    public function test_IT01_nilai_y_m_d_tampil_dd_mm_yyyy_dengan_nama_hari(): void
    {
        $html = Blade::render('<x-input-tanggal name="tanggal" value="2026-11-08" min="2026-11-01" max="2026-12-31" label="Tanggal" />');

        $this->assertMatchesRegularExpression('/<input type="hidden" x-ref="isian"\s+name="tanggal"\s+value="2026-11-08"/', $html);
        $this->assertMatchesRegularExpression('/<input type="text"[^>]*value="08\/11\/2026"[^>]*data-tanggal-tampil/', $html);
        $this->assertStringContainsString('data-hari-tampil>Minggu</span>', $html);
        $this->assertStringContainsString('data-min="2026-11-01" data-max="2026-12-31"', $html);
        $this->assertStringContainsString('placeholder="dd/mm/yyyy"', $html);
        $this->assertStringNotContainsString('type="date"', $html);
    }

    public function test_IT02_wire_model_diteruskan_ke_input_asli_dan_kosong_boleh(): void
    {
        $html = Blade::render('<x-input-tanggal wire:model.live="dari" :value="null" kosong label="Dari" class="w-[170px]" />');

        $this->assertMatchesRegularExpression('/<input type="hidden" x-ref="isian"[^>]*wire:model\.live="dari"/', $html);
        $this->assertStringContainsString('class="relative min-w-0 w-[170px]"', $html);
        $this->assertMatchesRegularExpression('/x-ref="tampil" value=""/', $html);
    }

    public function test_IT03_tidak_ada_lagi_input_date_bawaan_di_tampilan(): void
    {
        $sisa = collect(File::allFiles(resource_path('views')))
            ->filter(fn ($f) => str_contains($f->getContents(), 'type="date"'))->map->getRelativePathname()->values()->all();
        $this->assertSame([], $sisa);
    }
}
