<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class TandaWajibTest extends TestCase
{
    public function test_komponen_isian_menampilkan_tanda_hanya_saat_wajib(): void
    {
        $this->withViewErrors([]);

        $wajib = Blade::render('<x-staf.isian nama="nama" label="Nama" wajib><input type="text" aria-required="true"></x-staf.isian>');
        $opsional = Blade::render('<x-staf.isian nama="email" label="Email (opsional)"><input type="email"></x-staf.isian>');

        $this->assertMatchesRegularExpression('/Nama\s*<span class="ml-0\.5 text-status-dirty" aria-hidden="true">\*<\/span><span class="sr-only">\(wajib\)<\/span>/s', $wajib);
        $this->assertStringNotContainsString('(wajib)', $opsional);
    }
}
