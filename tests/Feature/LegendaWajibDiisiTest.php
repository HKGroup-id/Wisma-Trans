<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Keterangan "* wajib diisi" di bawah judul formulir tidak dipakai lagi (tanda * di label tetap ada).
 * Pesan galat seperti "Nama kontak wajib diisi." tidak termasuk.
 */
class LegendaWajibDiisiTest extends TestCase
{
    public function test_LW01_tidak_ada_legenda_wajib_diisi_di_tampilan(): void
    {
        foreach (File::allFiles(resource_path('views')) as $berkas) {
            $this->assertDoesNotMatchRegularExpression('#\*</span>\s*wajib diisi#', $berkas->getContents(), $berkas->getRelativePathname());
        }
    }
}
