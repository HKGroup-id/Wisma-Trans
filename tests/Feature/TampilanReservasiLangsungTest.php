<?php

namespace Tests\Feature;

use App\Enums\RoomStatus;
use App\Livewire\Staf\Reservasi\ReservasiLangsung;
use App\Models\Customer;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Tampilan Reservasi Langsung: langkah bernomor, tanggal berformat Indonesia, jumlah tamu langkah 1 (dibagi ke kamar terpilih),
 * legenda dan ubin status kamar, ringkasan (hapus kamar, total), serta teks dan alasan tombol simpan.
 */
class TampilanReservasiLangsungTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Carbon::setTestNow('2026-10-06 15:00:00');
    }

    private function halaman()
    {
        return Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class);
    }

    private function id(string $nomor): string
    {
        return (string) $this->kamar($nomor)->id;
    }

    public function test_RL01_langkah_bernomor_tanggal_indonesia_legenda_dan_ubin_status(): void
    {
        $lw = $this->halaman();
        $html = $lw->html();

        $lw->assertSeeHtmlInOrder(['data-langkah="1"', '>1</span>Tanggal menginap', 'data-langkah="2"', '>2</span>Pilih kamar', 'data-langkah="3"', '>3</span>Data tamu']);
        // Tanggal tampil dd/mm/yyyy (x-input-tanggal) dengan nama hari di kanan, nilai tetap Y-m-d; tanpa isian dewasa dan anak
        $lw->assertSeeHtmlInOrder(['value="2026-10-06"', 'value="06/10/2026"', 'data-hari-tampil>Selasa</span>', 'value="2026-10-07"', 'value="07/10/2026"', 'data-hari-tampil>Rabu</span>'])
            ->assertSee('1 malam')->assertDontSee('data-stepper', false)->assertDontSee('Jumlah tamu tidak disimpan');

        // Legenda: empat status dengan warna dari RoomStatus::gaya()
        $legenda = Str::before(Str::after($html, 'data-legenda'), '</ul>');
        foreach (['available' => 'Siap', 'occupied_clean' => 'Tamu check-out hari ini', 'vacant_dirty' => 'Kotor', 'cleaning' => 'Sedang dibersihkan'] as $s => $teks) {
            $this->assertStringContainsString('style="'.RoomStatus::from($s)->gaya().'"><span class="wt-st-titik h-2.5 w-2.5 rounded-full" aria-hidden="true"></span>'.$teks.'</li>', $legenda);
        }

        // Per tipe: lencana "n tersedia"; ubin memakai garis kiri warna status dan label status
        $lw->assertSeeHtmlInOrder(['Standard Room', 'tersedia</span>', 'data-ubin-kamar'])->assertSee('data-tersedia', false);
        $ubin105 = Str::before(Str::after($html, 'value="'.$this->id('105').'"'), '</label>');
        $this->assertStringContainsString('data-status-ubin>Kotor</span>', $ubin105);
        $this->assertMatchesRegularExpression('/style="'.preg_quote(RoomStatus::VacantDirty->gaya(), '/').'"[^>]*data-ubin-kamar[^>]*border-l-4/', $html);
        $this->assertStringContainsString('data-status-ubin>Dibersihkan</span>', $html);
    }

    public function test_RL02_ringkasan_kamar_terpilih_dan_hapus(): void
    {
        [$a, $b] = [$this->id('101'), $this->id('102')];
        $lw = $this->halaman()->set('kamar', [$a, $b])
            ->assertSeeHtmlInOrder(['data-ringkasan-kamar', 'Kamar 101 · Standard Room', 'Hapus', 'Kamar 102 · Standard Room', 'Hapus', 'data-total>Rp720.000</span>']);

        // Hapus dari ringkasan: kamar dan tambahannya dilepas
        $lw->set("tambahan.{$b}", ['extra' => 1, 'sarapan' => 0])->call('hapusKamar', (int) $b)
            ->assertSet('kamar', [$a])->assertSet("tambahan.{$b}", null)->assertDontSee('Kamar 102 · Standard Room')
            ->assertSeeHtml('data-total>Rp360.000</span>');
    }

    public function test_RL03_ringkasan_dan_tombol_simpan_mengikuti_isian(): void
    {
        $lw = $this->halaman();
        $lw->assertSee('Belum ada kamar dipilih.')->assertSee('data-rentang>6–7 Okt 2026 · 1 malam', false)
            ->assertSeeHtml('data-alasan-nonaktif>Pilih minimal satu kamar</p>')->assertSee('Simpan dan check-in');
        $this->assertMatchesRegularExpression('/<button type="submit"[^>]*\sdisabled[\s>][^>]*data-tombol-simpan/', $lw->html());

        $lw->set('kamar', [$this->id('101')])->assertSeeHtml('data-alasan-nonaktif>Lengkapi nama dan nomor HP</p>')
            ->assertSeeHtml('data-total>Rp360.000</span>')
            ->set('nama', 'Agus Salim')->set('hp', '081277003344')->assertSeeHtml('data-alasan-nonaktif></p>');
        $this->assertDoesNotMatchRegularExpression('/<button type="submit"[^>]*\sdisabled[\s>][^>]*data-tombol-simpan/', $lw->html());

        $lw->set('langsungCheckIn', false)->assertSee('Simpan reservasi')->assertDontSee('Simpan dan check-in');

        // Tanggal lain (bukan hari ini): tidak ada pilihan langsung check-in
        $lw->set('masuk', '2026-10-10')->set('keluar', '2026-10-12')->set('kamar', [$this->id('101')])->set('langsungCheckIn', true)
            ->assertSee('data-rentang>10–12 Okt 2026 · 2 malam', false)->assertSee('Simpan reservasi')->assertDontSee('Langsung check-in');
    }

    public function test_RL04_tamu_lama_ditemukan_dari_nomor_hp(): void
    {
        $lw = $this->halaman()->set('hp', '081277003344')->assertDontSee('data-tamu-lama', false);
        Customer::create(['full_name' => 'Dian Permata', 'phone' => '081388776655']);
        $lw->set('hp', '081388776655')->assertSee('Tamu lama ditemukan: Dian Permata');
    }

    public function test_RL05_panel_tambahan_per_kamar_di_bawah_tipe_dan_ringkasan(): void
    {
        $this->layananTambahan();
        [$a, $b] = [(int) $this->id('104'), (int) $this->id('101')];

        // Panel di bawah grid tipe kamar, satu baris per kamar terpilih sesuai urutan dipilih. Extra bed per kamar = 1:
        // pilihan nyala/mati (bukan stepper), harga di bawah kontrol, tanpa "Maks 1 per kamar"
        $lw = $this->halaman()->set('kamar', [(string) $a, (string) $b])
            ->assertSeeHtmlInOrder(['Standard Room', 'data-ubin-kamar', 'data-panel-tambahan', 'data-baris-tambahan="'.$a.'"', 'Kamar 104', 'Extra bed', 'data-toggle-extra',
                'Tambah extra bed', 'Rp100.000/malam', 'Sarapan tambahan', 'Rp80.000/orang', 'Termasuk 2 orang', 'data-batal-kamar', 'data-baris-tambahan="'.$b.'"', 'Kamar 101', 'Deluxe Room'])
            ->assertDontSee('Maks 1 per kamar')->assertDontSee('data-stepper-extra', false)->assertDontSee('aria-label="Kurangi extra bed', false)
            // Jumlah tamu tidak diisi: kamar dianggap penuh (2 dewasa + 1 anak, termasuk 2), jadi sarapan tambahan maks 1
            ->assertSeeHtml('data-maks-sarapan="1"');
        $this->assertMatchesRegularExpression('/aria-pressed="false"\s+data-nilai-extra="0"/', $lw->html());

        // Nyalakan extra bed (+Rp100.000/malam), lalu sarapan tambahan: ringkasan dan total ikut berubah (360.000 + 100.000 + 80.000)
        $lw->call('aturTambahan', $a, 'extra', 1)->call('aturTambahan', $a, 'sarapan', 1)
            ->assertSet("tambahan.{$a}", ['extra' => 1, 'sarapan' => 1])
            ->assertSeeHtml('data-rincian-kamar>Twin Single · extra bed 1 · sarapan +1 orang</span>')
            ->assertSeeHtml('data-subtotal-kamar>Rp540.000</span>')->assertSeeHtml('data-total>Rp900.000</span>');
        $this->assertMatchesRegularExpression('/wire:click="aturTambahan\('.$a.', \'extra\', 0\)" aria-pressed="true"\s+data-nilai-extra="1"/', $lw->html());

        // Matikan lagi: extra bed lepas dari ringkasan
        $lw->call('aturTambahan', $a, 'extra', 0)->assertSet("tambahan.{$a}.extra", 0)
            ->assertSeeHtml('data-subtotal-kamar>Rp440.000</span>')->assertSeeHtml('data-total>Rp800.000</span>');

        // × membatalkan pilihan kamar beserta tambahannya
        $lw->call('hapusKamar', $a)->assertSet('kamar', [(string) $b])->assertDontSee('data-baris-tambahan="'.$a.'"', false)->assertSeeHtml('data-total>Rp360.000</span>');

        // Extra bed tidak ditawarkan (batas 0): keterangan habis dan pilihan nonaktif
        DB::table('settings')->updateOrInsert(['setting_key' => 'extra_bed_max_qty'], ['value' => '0', 'type' => 'integer']);
        Cache::forget('settings.all');
        $html = $this->halaman()->set('kamar', [(string) $a])->assertSee('Extra bed habis untuk tanggal ini')->html();
        $this->assertMatchesRegularExpression('/aria-pressed="false"\s+disabled\s+data-nilai-extra="0"/', $html);
    }

    public function test_RL06_extra_bed_lebih_dari_satu_memakai_stepper(): void
    {
        $this->layananTambahan();
        DB::table('settings')->updateOrInsert(['setting_key' => 'extra_bed_max_qty'], ['value' => '2', 'type' => 'integer']);
        Cache::forget('settings.all');
        $a = (int) $this->id('104');

        $lw = $this->halaman()->set('kamar', [(string) $a])
            ->assertSee('data-stepper-extra', false)->assertDontSee('data-toggle-extra', false)->assertSee('Maks 2 per kamar')
            ->assertSeeHtml('data-nilai-extra>0</span>');
        $this->assertMatchesRegularExpression('/disabled[^>]*aria-label="Kurangi extra bed Kamar 104"/', $lw->html());

        $lw->call('aturTambahan', $a, 'extra', 2)->assertSet("tambahan.{$a}.extra", 2)->assertSeeHtml('data-nilai-extra>2</span>');
        $this->assertMatchesRegularExpression('/disabled[^>]*aria-label="Tambah extra bed Kamar 104"/', $lw->html());
    }

    private function layananTambahan(): void
    {
        Service::create(['code' => Service::EXTRA_BED, 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        Service::create(['code' => Service::SARAPAN_TAMBAHAN, 'name' => 'Sarapan Tambahan', 'category' => 'fnb', 'menu_group' => 'Paket', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 80000, 'is_active' => true]);
    }
}
