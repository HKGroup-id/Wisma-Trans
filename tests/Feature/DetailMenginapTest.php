<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Tamu\PesanKamar;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\Setting;
use App\Services\Reservasi\DetailMenginap;
use App\Services\Reservasi\ReservasiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Kartu "Detail menginap" (x-detail-menginap) dan modal "Kebijakan Pembatalan dan Ubah Tanggal" (x-modal-kebijakan) di
 * halaman pesan kamar, halaman status reservasi, dan layar Check-in Front Office.
 */
class DetailMenginapTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    /** Dua Deluxe King 10–12 Okt 2026: kamar 1 berisi 2 dewasa 1 anak, kamar 2 berisi 2 dewasa. Sekarang Selasa, 6 Okt 2026 pukul 10.00. */
    private const CARI = ['masuk' => '2026-10-10', 'keluar' => '2026-10-12', 'tamu' => '2-1_2-0', 'pilihan' => 'DLX,DLX', 'kasur' => 'king,king'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);

        Service::create(['code' => 'EXB01', 'name' => 'Extra Bed', 'description' => 'Kasur tambahan, maksimal 1 per kamar. Termasuk sarapan untuk 1 orang.',
            'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        Service::create(['code' => 'SRP01', 'name' => 'Sarapan Tambahan', 'description' => 'Satu kali sarapan untuk 1 orang, disajikan setiap pagi selama menginap.',
            'category' => 'fnb', 'menu_group' => 'Paket', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 80000, 'is_active' => true]);
    }

    private function formulir(array $cari = self::CARI)
    {
        $this->pastikanTamuMasuk();

        return Livewire::withQueryParams($cari)->test(PesanKamar::class, ['kode' => 'dlx']);
    }

    private function rp(float $n): string
    {
        return 'Rp'.number_format($n, 0, ',', '.');
    }

    /** Pesan lewat halaman pesan kamar (tanpa Midtrans), lalu kembalikan reservasinya. */
    private function pesan(array $cari = self::CARI): Reservation
    {
        $this->formulir($cari)->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va')->call('pesan')->assertHasNoErrors();

        return Reservation::sole();
    }

    public function test_DM1_halaman_pesan_menampilkan_tamu_kasur_sarapan_jam_dan_kebijakan(): void
    {
        // Kamar 1 (2 dewasa + 1 anak) dengan extra bed: sarapan 3 orang sudah tercakup (2 kamar + 1 extra bed), jadi sarapan
        // tambahan dipotong ke 0
        $lw = $this->formulir()
            ->call('aturTambahan', 1, 'extra', 1)
            ->call('aturTambahan', 1, 'sarapan', 1)
            ->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 0]);
        $uangMuka = (float) $lw->viewData('uangMuka');
        $this->assertGreaterThan(0, $uangMuka);

        $lw->assertSeeInOrder(['Pesanan Anda', 'Check-in', 'Sab, 10 Okt', 'Dari 14.00 WITA', '2 malam', 'Check-out', 'Sen, 12 Okt', 'Sebelum 12.00 WITA', 'Total menginap'])
            ->assertSee('(2x) Deluxe Room')
            ->assertSee('4 dewasa, 1 anak')
            // Satu blok per tipe: kasur dan extra bed satu baris; rincian per kamar dilipat
            ->assertSee('2 King · 1 extra bed')
            ->assertSee('Rincian per kamar')
            ->assertSee('Kamar 1 · King · 2 dewasa, 1 anak · extra bed')->assertDontSee('sarapan tambahan 1 orang')
            ->assertSee('Kamar 2 · King · 2 dewasa')
            // Deluxe termasuk sarapan 2 orang per kamar: 2 × 2 + 1 dari extra bed
            ->assertSee('Sarapan untuk 5 orang (termasuk 1 dari extra bed)')
            ->assertSee('Sarapan sudah termasuk untuk 2 orang per kamar, ditambah 1 orang untuk setiap extra bed; sarapan tambahan dapat dipilih di atas.')
            ->assertSee('Kebijakan pembatalan berlaku')->assertSee('Bisa ubah tanggal satu kali')
            // Modal: batas H-1 pukul 14.00 dan nominal uang muka
            ->assertSee('Kebijakan Pembatalan dan Ubah Tanggal')
            ->assertSee('role="dialog" aria-modal="true" aria-labelledby="pesan-menginap-kebijakan-judul"', false)
            ->assertSee('Pembatalan gratis sebelum <strong>Jum, 09 Okt 2026 pukul 14.00 WITA</strong>. Uang muka <strong>'.$this->rp($uangMuka).'</strong> dikembalikan 100%.', false)
            ->assertSee('Setelah <strong>Jum, 09 Okt 2026 pukul 14.00 WITA</strong> atau tidak datang, uang muka <strong>'.$this->rp($uangMuka).'</strong> hangus.', false)
            ->assertSee('Perubahan tanggal dapat dilakukan satu kali, paling lambat <strong>Jum, 09 Okt 2026 pukul 14.00 WITA</strong>.', false)
            ->assertSee('Tanggal baru paling lama 30 hari dari tanggal check-in awal.')
            ->assertSee('Jumlah malam tidak boleh berkurang.')
            ->assertSee('Perubahan tipe kamar dilakukan melalui Front Office.')
            ->assertDontSee('Anak tidak dikenai biaya tambahan')->assertDontSee('usia', false);

        // Tanpa sarapan tambahan: jumlah sarapan hanya yang termasuk kamar
        $this->formulir()->assertSee('Sarapan untuk 4 orang')->assertDontSee('sarapan tambahan)')->assertDontSee('· 1 extra bed');
    }

    public function test_DM2_jam_dan_kebijakan_mengikuti_pengaturan(): void
    {
        Setting::set('check_in_time', '13:00');
        Setting::set('check_out_time', '11:00');
        Setting::set('reschedule_max_days', 14);
        Setting::set('cancellation_refund_percent', 50);

        $lw = $this->formulir();
        $uangMuka = $this->rp((float) $lw->viewData('uangMuka'));
        $lw->assertSee('Dari 13.00 WITA')->assertSee('Sebelum 11.00 WITA')
            ->assertSee('Batal sebelum <strong>Jum, 09 Okt 2026 pukul 13.00 WITA</strong>. Uang muka <strong>'.$uangMuka.'</strong> dikembalikan 50%.', false)
            ->assertSee('Tanggal baru paling lama 14 hari dari tanggal check-in awal.');
    }

    public function test_DM3_check_in_hari_ini_setelah_batas_hanya_baris_uang_muka_hangus(): void
    {
        Carbon::setTestNow('2026-10-06 15:00:00');
        $lw = $this->formulir(['masuk' => '2026-10-06', 'keluar' => '2026-10-07', 'tamu' => '2-0', 'pilihan' => 'DLX', 'kasur' => 'king']);
        $uangMuka = $this->rp((float) $lw->viewData('uangMuka'));

        $lw->assertSee('Pesanan ini sudah melewati batas pembatalan gratis. Bila dibatalkan, uang muka <strong>'.$uangMuka.'</strong> hangus.', false)
            ->assertDontSee('data-batal-kembali', false)->assertDontSee('Pembatalan gratis sebelum')->assertDontSee('atau tidak datang, uang muka')
            ->assertSee('Batas ubah tanggal sudah lewat')->assertSee('Tanggal pesanan tidak dapat diubah lagi.')->assertDontSee('Bisa ubah tanggal satu kali');

        $k = DetailMenginap::kebijakan(Carbon::parse('2026-10-06'), 100000);
        $this->assertTrue($k['batal']['lewat'] && $k['ubah']['lewat']);
    }

    public function test_DM4_tanpa_tanggal_kotak_tanggal_dan_kebijakan_disembunyikan_blok_kamar_tetap(): void
    {
        $this->formulir(['tamu' => '2-0', 'pilihan' => 'DLX', 'kasur' => 'king'])
            ->assertSee('(1x) Deluxe Room')->assertSee('1 King Bed')->assertSee('Sarapan untuk 2 orang')
            ->assertDontSee('data-kotak-tanggal', false)->assertDontSee('data-baris-kebijakan', false)->assertDontSee('Kebijakan Pembatalan dan Ubah Tanggal');
    }

    public function test_DM5_teks_kasur_dan_kasur_tidak_dipilih(): void
    {
        $this->assertSame(['1 King Bed', '1 Double Bed', '2 Single Bed', '2 Queen Bed', '3 Single Bed'],
            array_map([DetailMenginap::class, 'teksKasur'], ['king', 'double', 'twin_single', 'twin_queen', 'triple_single']));

        // Rekomendasi kombinasi tanpa jenis kasur
        $this->formulir(['masuk' => '2026-10-10', 'keluar' => '2026-10-12', 'tamu' => '2-0', 'pilihan' => 'DLX'])
            ->assertSee('Jenis kasur menyesuaikan ketersediaan');
    }

    public function test_DM6_halaman_status_dengan_dan_tanpa_catatan_pembagian_tamu(): void
    {
        $r = $this->pesan();
        $dp = $this->rp((float) $r->dp_amount_required);

        $this->get($r->urlStatus())->assertOk()
            ->assertSee('Detail menginap')->assertSee('(2x) Deluxe Room')
            ->assertSee('4 dewasa, 1 anak')->assertSee('Kamar 1 · King · 2 dewasa, 1 anak')->assertSee('Kamar 2 · King · 2 dewasa')
            ->assertSee('Sab, 10 Okt')->assertSee('Sebelum 12.00 WITA')
            ->assertSee('Kebijakan pembatalan berlaku')->assertSee('Bisa ubah tanggal satu kali')
            ->assertSee('Uang muka <strong>'.$dp.'</strong> dikembalikan 100%.', false)
            ->assertSee('ditambah 1 orang untuk setiap extra bed.')->assertDontSee('dapat dipilih di atas');

        // Catatan pembagian tamu tidak ada: halaman tetap tampil tanpa baris jumlah tamu
        $r->logs()->where('note', 'like', Reservation::AWALAN_PEMBAGIAN.'%')->delete();
        $this->get($r->urlStatus())->assertOk()
            ->assertSee('(2x) Deluxe Room')->assertSee('2 King')
            ->assertDontSee('data-baris-tamu', false)->assertDontSee('4 dewasa, 1 anak');
    }

    public function test_DM7_halaman_status_sudah_ubah_tanggal_dan_status_berakhir(): void
    {
        $r = $this->pesan();
        $r->update(['status' => 'confirmed']);
        app(ReservasiService::class)->catat($r, 'confirmed', null, ReservasiService::AWALAN_UBAH.'tanggal 9–11 Okt 2026 → 10–12 Okt 2026');

        $this->get($r->urlStatus())->assertOk()
            ->assertSee('Tanggal sudah diubah satu kali')->assertDontSee('Bisa ubah tanggal satu kali')
            ->assertSee('Tanggal pesanan ini sudah diubah satu kali. Perubahan berikutnya melalui Front Office');

        // Sudah check-in atau dibatalkan: baris kebijakan disembunyikan, blok kamar tetap
        foreach (['checked_in', 'cancelled'] as $status) {
            $r->update(['status' => $status]);
            $this->get($r->urlStatus())->assertOk()
                ->assertSee('(2x) Deluxe Room')->assertDontSee('data-baris-kebijakan', false)->assertDontSee('Kebijakan Pembatalan dan Ubah Tanggal');
        }
    }

    public function test_DM8_layar_check_in_menampilkan_dipesan_untuk_tanpa_kebijakan(): void
    {
        $r = $this->pesan(['masuk' => '2026-10-06', 'keluar' => '2026-10-08', 'tamu' => '2-1', 'pilihan' => 'DLX', 'kasur' => 'king']);
        $r->update(['status' => 'confirmed']);
        $layar = fn () => Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('open', $r->id);

        $layar()->assertSee('Dipesan untuk')->assertSee('(1x) Deluxe Room')->assertSee('2 dewasa, 1 anak')->assertSee('1 King Bed')->assertSee('Sarapan untuk 2 orang')
            ->assertDontSee('data-baris-kebijakan', false)->assertDontSee('Kebijakan Pembatalan dan Ubah Tanggal');

        $r->logs()->where('note', 'like', Reservation::AWALAN_PEMBAGIAN.'%')->delete();
        $layar()->assertSee('Jumlah tamu tidak tercatat');
    }

    public function test_DM9_lima_kamar_satu_tipe_kasur_berbeda_menjadi_satu_blok(): void
    {
        // 5 Standard: 3 Twin Single (kamar 1 berisi 3 dewasa, extra bed wajib) dan 2 Double berisi 2 dewasa 1 anak
        $lw = $this->formulir(['masuk' => '2026-10-10', 'keluar' => '2026-10-12', 'tamu' => '3-0_2-0_2-0_2-1_2-1', 'pilihan' => 'STD,STD,STD,STD,STD',
            'kasur' => 'twin_single,twin_single,twin_single,double,double']);
        $this->assertNull($lw->viewData('galat'));
        // Kamar 1 (extra bed wajib) dan kamar 2 (extra bed) sudah tercakup sarapannya; kamar 4 dan 5 (2 dewasa + 1 anak) kurang 1
        $lw->call('aturTambahan', 2, 'extra', 1)->call('aturTambahan', 1, 'sarapan', 1)->call('aturTambahan', 2, 'sarapan', 1)
            ->call('aturTambahan', 4, 'sarapan', 1)->call('aturTambahan', 5, 'sarapan', 1);

        $html = $lw->html();
        $this->assertSame(1, substr_count($html, 'data-blok-menginap'));
        $lw->assertSee('(5x) Standard Room')
            ->assertSee('11 dewasa, 2 anak')
            ->assertSee('3 Twin Single, 2 Double · 2 extra bed')
            // Standard termasuk sarapan 2 orang per kamar: 5 × 2 + 2 dari extra bed + 2 sarapan tambahan
            ->assertSee('Sarapan untuk 14 orang (termasuk 2 dari extra bed dan 2 sarapan tambahan)')
            ->assertSee('Rincian per kamar')
            ->assertSeeHtml('aria-expanded="false" aria-controls="pesan-menginap-rinci-0"')
            // Rincian harga per tipe, bukan per jenis kasur
            ->assertSee('Standard Room × 5 · 2 malam')->assertDontSee('Twin Single × 3');
        $this->assertSame(1, substr_count($html, 'data-kelompok-kamar'));
        // Rincian per kamar: 5 baris, urut kamar
        preg_match('/<ul id="pesan-menginap-rinci-0".*?<\/ul>/s', $html, $m);
        preg_match_all('/<li>(.*?)<\/li>/s', $m[0] ?? '', $baris);
        $this->assertSame([
            'Kamar 1 · Twin Single · 3 dewasa · extra bed',
            'Kamar 2 · Twin Single · 2 dewasa · extra bed',
            'Kamar 3 · Twin Single · 2 dewasa',
            'Kamar 4 · Double · 2 dewasa, 1 anak · sarapan tambahan 1 orang',
            'Kamar 5 · Double · 2 dewasa, 1 anak · sarapan tambahan 1 orang',
        ], $baris[1]);
        // Aside tanpa batas tinggi atau scroll sendiri
        $this->assertStringNotContainsString('overflow-y-auto" aria-labelledby="judul-ringkasan"', $html);
        $this->assertStringNotContainsString('max-h-[calc(100dvh-120px)]', $html);
    }

    public function test_DM10_lebih_dari_dua_tipe_dan_rincian_terbuka_di_check_in(): void
    {
        $lw = $this->formulir(['masuk' => '2026-10-10', 'keluar' => '2026-10-12', 'tamu' => '2-0_2-0_2-0', 'pilihan' => 'STD,DLX,FAM', 'kasur' => 'double,king,king']);
        $lw->assertSeeInOrder(['(1x) Standard Room', '(1x) Deluxe Room', '(1x) Family Room', 'Lihat 1 tipe lainnya'])
            ->assertSeeHtml('x-show="semuaTipe"')->assertDontSee('Rincian per kamar');

        // Rincian per kamar terbuka sejak awal (layar Check-in)
        $kelompok = DetailMenginap::kelompok([
            ['no' => 1, 'tipe' => $this->tipe('DLX'), 'kasur' => 'king', 'tamu' => ['dewasa' => 2, 'anak' => 0], 'extra' => 0, 'sarapan' => 0],
            ['no' => 2, 'tipe' => $this->tipe('DLX'), 'kasur' => null, 'tamu' => ['dewasa' => 1, 'anak' => 0], 'extra' => 0, 'sarapan' => 0],
        ]);
        $this->assertSame('1 King, 1 menyesuaikan ketersediaan', $kelompok[0]['kasur']);
        $this->blade('<x-detail-menginap :kelompok="$k" rinci-terbuka id="ci" />', ['k' => $kelompok])
            ->assertSee('aria-expanded="true" aria-controls="ci-rinci-0"', false)
            ->assertSee('Kamar 2 · kasur menyesuaikan · 1 dewasa')
            ->assertDontSee('Lihat');
    }
}
