<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Tampilan halaman Pengaturan: kepala dengan riwayat ubah, daftar bagian, kartu per kelompok, baris label + penjelasan,
 * satuan di dalam isian, rupiah berpemisah ribuan, teks "Saat ini" untuk batas, dan pesan setelah simpan.
 */
class TampilanPengaturanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        DB::table('settings')->insert([
            ['setting_key' => 'check_in_time', 'value' => '14:00', 'type' => 'time'],
            ['setting_key' => 'check_out_time', 'value' => '12:00', 'type' => 'time'],
            ['setting_key' => 'dp_min_percent', 'value' => '50', 'type' => 'integer'],
            ['setting_key' => 'dp_due_hours', 'value' => '24', 'type' => 'integer'],
            ['setting_key' => 'extra_bed_max_qty', 'value' => '1', 'type' => 'integer'],
            ['setting_key' => 'late_checkout_fee', 'value' => '250000', 'type' => 'decimal'],
        ]);
        Cache::forget('settings.all');
    }

    public function test_TP01_kepala_daftar_bagian_kartu_dan_baris(): void
    {
        $html = $this->actingAs($this->akun('admin'))->get(route('staf.pengaturan'))->assertOk()
            ->assertSee('Aturan yang dipakai seluruh sistem')->assertDontSee('Perubahan langsung dipakai oleh seluruh halaman')
            ->assertSee('Simpan perubahan')->assertSee('Batalkan')->assertSee('data-bilah-simpan-bawah', false)
            // Daftar bagian: satu tautan per kelompok yang ada
            ->assertSeeHtmlInOrder(['data-daftar-bagian', 'href="#bagian-reservasi-dan-uang-muka"', 'href="#bagian-check-in-dan-check-out"',
                'href="#bagian-ubah-tanggal-dan-pembatalan"', 'href="#bagian-tagihan-instansi"', 'href="#bagian-restoran"'])
            // Bagian Pembayaran online sudah dihapus dari halaman ini
            ->assertDontSee('href="#bagian-pembayaran-online"', false)->assertDontSee('data-pengaturan-bayar', false)
            // Kartu: judul huruf biasa dan satu kalimat penjelasan; baris: label baru dan penjelasan
            ->assertSeeInOrder(['Reservasi dan uang muka', 'Aturan pembayaran saat tamu memesan kamar.',
                'Uang muka minimum', 'Persentase dari total biaya kamar yang wajib dibayar saat memesan.',
                'Batas bayar uang muka', 'Dihitung sejak memesan. Bila jam check-in lebih dulu, batasnya jam check-in.',
                'Extra bed per kamar', 'Early check-in mulai', 'Biaya terlambat check-out',
                'Batas ubah tanggal', 'Rentang tanggal baru', 'Batas batal dengan pengembalian', 'Uang muka dikembalikan'])
            ->assertDontSee('Uang muka minimum tamu perorangan')->assertDontSee('Pembatalan dengan pengembalian, hari sebelum H-1')
            ->getContent();

        // Tombol simpan nonaktif sampai ada isian yang berubah
        $this->assertMatchesRegularExpression('/<button type="submit"[^>]*\sdisabled[\s>][^>]*data-tombol-simpan/', $html);
        // Satuan menempel di dalam isian; rupiah tampil berpemisah ribuan, yang dikirim tetap angka
        $baris = fn (string $k) => Str::before(Str::after($html, 'data-baris="'.$k.'"'), 'data-galat');
        $this->assertStringContainsString('>%</span>', $baris('dp_min_percent'));
        $this->assertStringContainsString('>WITA</span>', $baris('check_in_time'));
        $this->assertStringContainsString('value="250.000"', $baris('late_checkout_fee'));
        $this->assertStringContainsString('type="hidden" name="late_checkout_fee" value="250000"', $baris('late_checkout_fee'));
        // Batas diterjemahkan dari nilai saat ini (bawaan: ubah H-1, batal H-1, rentang 30 hari)
        $this->assertStringContainsString('data-saat-ini>Saat ini: paling lambat H-1 pukul 14.00</p>', $baris('reschedule_min_days'));
        $this->assertStringContainsString('data-saat-ini>Saat ini: paling jauh 30 hari setelah tanggal masuk awal</p>', $baris('reschedule_max_days'));
        $this->assertStringContainsString('data-saat-ini>Saat ini: paling lambat H-1 pukul 14.00</p>', $baris('cancellation_min_days'));
    }

    public function test_TP02_simpan_memberi_pesan_berlaku_dan_riwayat_pengubah(): void
    {
        // Baris contoh memakai waktu basis data (CURRENT_TIMESTAMP, jam nyata); simpan sesudah baris terbaru supaya baris ini
        // yang terakhir diubah, berapa pun tanggal tes dijalankan
        Carbon::setTestNow(Carbon::parse(Setting::max('updated_at'))->addMinute());
        $isi = Setting::all()->pluck('value', 'setting_key')->merge(['late_checkout_fee' => '300000', 'cancellation_min_days' => '2'])->all();
        $this->actingAs($this->akun('admin'))->putJson(route('staf.pengaturan.update'), $isi)->assertOk()
            ->assertJsonPath('pesan', 'Pengaturan disimpan dan langsung berlaku.')->assertSessionHas('status', 'Pengaturan disimpan dan langsung berlaku.');
        $this->assertSame('300000', Setting::find('late_checkout_fee')->value);

        $this->actingAs($this->akun('admin'))->get(route('staf.pengaturan'))->assertOk()
            ->assertSee('oleh Hendra Wijaya')->assertSee('value="300.000"', false)
            ->assertSee('data-saat-ini>Saat ini: paling lambat H-3 pukul 14.00</p>', false);
    }
}
