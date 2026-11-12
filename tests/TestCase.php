<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * WhatsApp/email dikirim lewat defer (App\Support\KirimNanti). Di tes callback tertunda langsung dijalankan supaya
     * pemanggilan layanan di luar request tetap mengirim; tes yang memeriksa penundaannya memakai withDefer().
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        // Tes mengirim formulir seketika; pemeriksaan waktu isi minimal diuji tersendiri (FormulirPublikTest)
        config(['wisma.isi_minimal_detik' => 0]);
    }

    /** Pengaman: RefreshDatabase mengosongkan database, jadi tes hanya boleh jalan di database berakhiran _test. */
    protected function setUpTraits()
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Tes dihentikan: database [{$database}] bukan database tes. Periksa DB_DATABASE di phpunit.xml.");
        }

        return parent::setUpTraits();
    }
}
