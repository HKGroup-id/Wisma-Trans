<?php

namespace Tests\Feature;

use App\Livewire\Tamu\PesanKamar;
use App\Models\Reservation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Isian galat di halaman pesan kamar: aria-invalid dan aria-describedby, pesan x-galat-isian (data-error) tepat di bawah
 * isian, validasi ulang saat blur, dan ringkasan galat di dekat tombol bayar. Gulirnya sendiri (gulir-ke-error.js) diuji
 * di tests/js/gulir-ke-error.test.mjs.
 */
class GulirKeGalatTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private const CARI = ['masuk' => '2026-10-10', 'keluar' => '2026-10-12', 'tamu' => '2-0', 'pilihan' => 'DLX', 'kasur' => 'king'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);
    }

    private function formulir()
    {
        $this->pastikanTamuMasuk();

        // Masuk (wajib sebelum membayar); nama dan nomor dikosongkan seperti formulir baru, email tetap terisi dari akun
        return Livewire::withQueryParams(self::CARI)->test(PesanKamar::class, ['kode' => 'dlx'])->set('nama', '')->set('hp', '')->set('email', 'rizky.pratama@contoh.id');
    }

    public function test_GG01_nomor_hp_salah_menandai_isian_dan_ringkasan_di_dekat_tombol_bayar(): void
    {
        $lw = $this->formulir()->set('nama', 'Rizky Pratama')->set('hp', '12345')->set('metode', 'bca_va')->call('pesan')
            ->assertHasErrors('hp')->assertHasNoErrors(['nama', 'metode']);

        $this->assertSame(0, Reservation::count());
        $lw->assertSee('id="isian-hp"', false)
            ->assertSeeHtml('aria-invalid="true" aria-describedby="galat-hp"')
            ->assertSeeHtml('id="galat-hp" data-error="hp" role="alert"')
            ->assertSee('Nomor HP tidak valid. Gunakan format 08xxxxxxxxxx.')
            // Ringkasan galat di aside dan di bar bawah HP; nama isian menggulir ke isiannya
            ->assertSee('Periksa kembali 1 isian:')
            ->assertSeeHtml('data-gulir-error="hp"')
            ->assertSee('Nomor WhatsApp');
        $this->assertSame(2, substr_count($lw->html(), 'data-ringkasan-galat'));
        // Isian lain tidak ditandai galat
        $this->assertStringNotContainsString('aria-describedby="galat-nama"', $lw->html());
        $this->assertSame(1, substr_count($lw->html(), 'aria-invalid="true"'));
    }

    public function test_GG02_beberapa_galat_urut_sesuai_letak_isian(): void
    {
        // Metode belum dipilih dan nama kosong: tombol bar bawah tetap mengirim, server memeriksa semua isian
        $lw = $this->formulir()->set('hp', '081299110022')->call('pesan')->assertHasErrors(['nama', 'metode']);

        $lw->assertSee('Periksa kembali 2 isian:')
            ->assertSeeHtmlInOrder(['data-gulir-error="nama"', 'data-gulir-error="metode"'])
            ->assertSeeHtml('id="galat-metode" data-error="metode"');
    }

    public function test_GG03_galat_hilang_saat_isian_diperbaiki_lalu_blur(): void
    {
        $lw = $this->formulir()->set('hp', '12345')->call('pesan')->assertHasErrors('hp');

        // wire:model.blur: memperbaiki isian memvalidasi isian itu saja; galat isian lain tetap
        $lw->set('hp', '0812 9911 0022')->assertHasNoErrors('hp')->assertHasErrors('nama')->assertSet('hp', '081299110022')
            ->assertDontSeeHtml('id="galat-hp"')->assertSee('Periksa kembali 2 isian:');

        // Isian kosong yang belum pernah galat tidak langsung divalidasi saat blur
        $this->formulir()->set('email', '')->assertHasNoErrors('email');
        // Isian salah langsung diberi galat saat blur
        $this->formulir()->set('hp', '0812')->assertHasErrors('hp')->assertDontSee('Periksa kembali 2 isian:');
    }

    public function test_GG04_galat_kamar_di_ringkasan_ditandai_data_error(): void
    {
        // 3 dewasa di Deluxe King tanpa extra bed yang tersedia: galat 'kamar' tampil di aside (bukan isian) dan ikut ringkasan
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['tamu' => '3-0'] + self::CARI)->test(PesanKamar::class, ['kode' => 'dlx'])
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va')->call('pesan')
            ->assertHasErrors('kamar')
            ->assertSeeHtml('id="galat-kamar" data-error="kamar"')
            ->assertSee('Periksa kembali 1 isian:')->assertSeeHtml('data-gulir-error="kamar"')->assertSee('Pilihan kamar');
        $this->assertSame(0, Reservation::count());
    }

    public function test_GG05_komponen_pesan_galat_dan_formulir_lain_bertanda_data_error(): void
    {
        $this->withViewErrors(['hp' => 'Nomor HP tidak valid.'])->blade('<x-galat-isian nama="hp" />')
            ->assertSee('id="galat-hp" data-error="hp" role="alert"', false)->assertSee('Nomor HP tidak valid.')->assertSee('<svg', false);
        $this->withViewErrors([])->blade('<x-galat-isian nama="hp" />')->assertDontSee('data-error', false);

        // Formulir lain cukup menandai pesan galatnya; skrip global menautkannya ke isian
        $this->withViewErrors(['nama' => 'Isi nama.'])->blade('<x-staf.isian nama="nama" label="Nama"><input class="wt-input"></x-staf.isian>')
            ->assertSee('data-isian', false)->assertSee('data-galat data-error', false);
        foreach (['livewire/tamu/sewa-aula', 'livewire/tamu/pesan-laundry', 'livewire/tamu/profil', 'livewire/staf/reservasi/reservasi-langsung',
            'livewire/staf/reservasi/check-in', 'livewire/staf/reservasi/ubah-reservasi'] as $v) {
            $this->assertStringContainsString('data-error', file_get_contents(resource_path("views/{$v}.blade.php")), $v);
        }
    }
}
