<?php

namespace Tests\Feature;

use App\Livewire\Staf\Layanan\Kasir;
use App\Livewire\Staf\Layanan\KetersediaanMenu;
use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\ReservasiLangsung;
use App\Livewire\Tamu\PesanKamar;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Services\Layanan\PesananMakananService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\PesanBagikan;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
use App\Support\Pelanggan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Tambahan pemesanan kamar: Sarapan tambahan (SRP01) disembunyikan dari menu kafe; Extra bed (EXB01) dan Sarapan tambahan
 * dipilih per kamar saat memesan, ikut total dan uang muka, dan ditagihkan di nota menginap.
 */
class TambahanKamarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private Service $extraBed;

    private Service $sarapan;

    private Service $teh;

    /** Pesanan Deluxe 10–13 Okt 2026 (3 malam) untuk 2 dewasa. */
    private const CARI = ['masuk' => '2026-10-10', 'keluar' => '2026-10-13', 'tamu' => '2-0'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        config(['services.midtrans.server_key' => null, 'services.midtrans.client_key' => null, 'services.fonnte.token' => null]);

        $this->extraBed = Service::create(['code' => 'EXB01', 'name' => 'Extra Bed', 'description' => 'Kasur tambahan, maksimal 1 per kamar. Termasuk sarapan untuk 1 orang.',
            'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        $this->sarapan = Service::create(['code' => 'SRP01', 'name' => 'Sarapan Tambahan', 'description' => 'Satu kali sarapan untuk 1 orang, disajikan setiap pagi selama menginap.',
            'category' => 'fnb', 'menu_group' => 'Paket', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 80000, 'is_active' => true]);
        $this->teh = Service::create(['code' => 'TEH01', 'name' => 'Teh Manis', 'category' => 'fnb', 'menu_group' => 'Teh',
            'department' => 'fnb', 'unit' => 'gelas', 'price' => 10000, 'is_active' => true]);
    }

    private function formulir(array $cari = self::CARI, string $kode = 'dlx')
    {
        $this->pastikanTamuMasuk();

        return Livewire::withQueryParams($cari)->test(PesanKamar::class, ['kode' => $kode]);
    }

    public function test_D1_sarapan_tambahan_tidak_tampil_dan_ditolak_di_resto_kasir_dan_ketersediaan_menu(): void
    {
        $this->get(route('menu'))->assertOk()->assertSee('Teh Manis')->assertDontSee('Sarapan Tambahan');

        $kasir = Livewire::actingAs($this->akun('fnb'))->test(Kasir::class)->assertSee('Teh Manis')->assertDontSee('Sarapan Tambahan');
        $this->assertNotContains($this->sarapan->id, $kasir->viewData('grup')->flatten()->pluck('id')->all());

        Livewire::actingAs($this->akun('fnb'))->test(KetersediaanMenu::class)->assertSee('Teh Manis')->assertDontSee('Sarapan Tambahan')
            ->call('tandaiHabis', $this->sarapan->id)->assertHasErrors('menu');
        $this->assertFalse($this->sarapan->fresh()->is_sold_out);

        // Pesanan Resto berisi SRP01 ditolak di server (sebelum tagihan Midtrans dibuat)
        config(['services.midtrans.server_key' => 'uji-server-key', 'services.midtrans.client_key' => 'uji-client-key']);
        $this->pastikanTamuMasuk();
        $this->postJson(route('resto.pesan'), [
            'items' => [['id' => $this->sarapan->id, 'qty' => 1]], 'name' => 'Dian Permata', 'phone' => '081234567890',
            'serving_type' => 'take_away', 'metode' => 'bca_va',
        ])->assertUnprocessable()->assertJsonPath('hapus', [$this->sarapan->id]);

        // Kasir: tidak bisa ditambah ke keranjang, dan layanan pesanan menolaknya
        try {
            app(PesananMakananService::class)->buatDariKasir([['id' => $this->sarapan->id, 'qty' => 1]], null, null, 'dine_in', false, 'cash', null, $this->akun('fnb'));
            $this->fail('Sarapan tambahan seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Sarapan Tambahan sedang tidak tersedia.', $e->errors()['keranjang'][0]);
        }
        $this->assertSame(0, ServiceOrder::count());
        $this->assertSame(['TEH01'], Service::menuKafe()->pluck('code')->all());
    }

    public function test_D2_sarapan_tambahan_tetap_dikelola_admin(): void
    {
        $this->actingAs($this->akun('admin'))->get(route('staf.layanan.index'))->assertOk()
            ->assertSee('Sarapan Tambahan')->assertSee('SRP01')->assertSee('Extra Bed');
    }

    public function test_D3_extra_bed_dan_sarapan_tambahan_ikut_total_uang_muka_dan_nota(): void
    {
        // Deluxe 3 dewasa + 1 anak: extra bed wajib (dewasa ke-3). Sarapan tercakup 2 (kamar) + 1 (extra bed) = 3 dari 4 orang,
        // jadi sarapan tambahan maks 1.
        // Kamar 460.000 × 3 = 1.380.000; Extra bed 100.000 × 3 = 300.000; Sarapan 1 × 80.000 × 3 = 240.000
        $f = $this->formulir(['tamu' => '3-1', 'kasur' => 'twin_double'] + self::CARI)->assertSee('Tambahan')->assertSee('Extra bed')->assertSee('+Rp100.000/malam')
            ->assertSee('Kasur tambahan, maksimal 1 per kamar. Termasuk sarapan untuk 1 orang.')->assertDontSee('Belum termasuk sarapan')
            ->assertSee('Sarapan termasuk untuk 2 orang')->assertSee('data-sarapan-termasuk', false)
            ->call('aturTambahan', 1, 'extra', 1)
            ->assertSee('data-maks-sarapan="1"', false)->assertSee('Sarapan tambahan')->assertSee('+Rp80.000/orang')
            ->assertSee('1 orang di kamar ini belum termasuk sarapan.')->assertSee('Sarapan 1 orang dari extra bed sudah diperhitungkan.')
            // Petunjuk "tamu extra bed belum mendapat sarapan" sudah tidak ada
            ->assertDontSee('data-petunjuk-sarapan', false)->assertDontSee('belum mendapat sarapan')
            ->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 0])
            ->call('aturTambahan', 1, 'sarapan', 1)
            ->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 1])
            ->assertSee('Extra bed × 1 · 3 malam')->assertSee('Rp300.000')
            ->assertSee('Sarapan tambahan · 1 orang × 3 malam')->assertSee('Rp240.000')
            ->assertSee('Rp1.920.000')->assertSee('Bayar uang muka')->assertSee('Rp960.000');

        // Batas: 4 orang − (2 sarapan kamar + 1 dari extra bed) = 1
        $f->call('aturTambahan', 1, 'sarapan', 9)->assertSet('tambahan.1.sarapan', 1);

        $f->set('nama', 'Rizky Pratama')->set('hp', '0812 9911 0022')->set('metode', 'bca_va')->call('pesan')->assertHasNoErrors();
        $r = Reservation::sole();
        $nota = $r->stayInvoice;
        $this->assertSame(960000.0, (float) $r->dp_amount_required);
        $this->assertSame(1920000.0, (float) $nota->total_amount);
        $this->assertSame(
            [['room', 3.0, 1380000.0], ['amenity', 3.0, 300000.0], ['fnb', 3.0, 240000.0]],
            $nota->items()->orderBy('id')->get()->map(fn ($i) => [$i->item_type, (float) $i->quantity, (float) $i->subtotal])->all()
        );
        $o = ServiceOrder::tambahanKamar()->sole();
        $this->assertSame([$nota->id, '2026-10-10', '2026-10-13'], [$o->invoice_id, $o->service_start_date->toDateString(), $o->service_end_date->toDateString()]);
        // Dua baris nota terpisah dengan teks yang sama seperti ringkasan pemesanan
        $this->assertStringStartsWith('Extra bed × 1 · 3 malam, Kamar 111 (TMB/2026/10/', $nota->items()->where('item_type', 'amenity')->value('description'));
        $this->assertStringStartsWith('Sarapan tambahan · 1 orang × 3 malam, Kamar 111 (TMB/2026/10/', $nota->items()->where('item_type', 'fnb')->value('description'));

        // Bukan pesanan dapur: tidak masuk antrean, riwayat, dan daftar pesanan biasa
        $this->assertSame(0, ServiceOrder::count());
        $this->assertSame(0, PesananMakananService::diDapur()->count());

        // Ditampilkan di WhatsApp konfirmasi dan halaman reservasi tamu: sarapan 2 + 1 (extra bed) + 1 (tambahan) = 4 orang
        $wa = app(NotifikasiReservasi::class)->teksDibuat($r);
        $this->assertStringContainsString("*KAMAR (1)*\n- Kamar 111 · Deluxe Room · Twin Double\n  3 dewasa, 1 anak · extra bed · sarapan untuk 4 orang", $wa);
        $this->assertStringContainsString("*PEMBAYARAN*\nTotal menginap: Rp1.920.000", $wa);
        $this->get($r->urlStatus())->assertOk()->assertSee('+ Extra bed × 1 · Sarapan tambahan 1 orang')->assertDontSee('porsi')
            // Perangkat yang baru memesan tidak diminta konfirmasi nomor WhatsApp untuk Kelola reservasi
            ->assertDontSee('data-konfirmasi-hp', false);
        // Pesan Bagikan: tambahan di baris kamar yang sama
        $this->assertStringContainsString("\n- Kamar 111 · Deluxe Room · Twin Double\n  3 dewasa, 1 anak · extra bed · sarapan untuk 4 orang\n",
            PesanBagikan::susun($r, 'https://contoh/lihat')['wa']);

        // Ubah tanggal menjadi 2 malam oleh Front Office (tamu tidak bisa mengurangi malam): tambahan ikut dihitung ulang (920.000 + 200.000 + 160.000)
        $r->update(['status' => 'confirmed']);
        app(ReservasiService::class)->ubahReservasi($r->fresh(), CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-12'), [], $this->akun('fo'), olehStaf: true);
        $this->assertSame(1280000.0, (float) $nota->fresh()->total_amount);
        $this->assertSame([2.0, 2.0], $nota->items()->whereIn('item_type', ['amenity', 'fnb'])->orderBy('id')->pluck('quantity')->map(fn ($q) => (float) $q)->all());
        $this->assertSame('2026-10-12', $o->fresh()->service_end_date->toDateString());

        // Batal: tambahan ikut batal
        app(ReservasiService::class)->batalkan($r->fresh(), 'Uji', null);
        $this->assertSame('cancelled', $o->fresh()->status);
    }

    public function test_D4_batas_sarapan_tambahan_diperiksa_server(): void
    {
        // Deluxe 2 dewasa tanpa extra bed: semua sudah termasuk sarapan (maks 0), nilai dipotong ke 0 tanpa galat
        $this->formulir()->call('aturTambahan', 1, 'sarapan', 2)->assertSet('tambahan.1', ['extra' => 0, 'sarapan' => 0])
            // Isian yang diubah langsung tetap diperiksa di server: maks 0 disimpan tanpa sarapan
            ->set('tambahan', [1 => ['extra' => 0, 'sarapan' => 2]])
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va')->call('pesan')->assertHasNoErrors();
        $this->assertSame(['room'], Reservation::sole()->stayInvoice->items()->pluck('item_type')->all());

        // Tanpa pembagian tamu per kamar: batas atas kamar penuh (2 dewasa + 1 anak, ditambah 1 dewasa di extra bed yang
        // sarapannya ikut extra bed), jadi maks 1 dengan atau tanpa extra bed
        $layanan = app(ReservasiService::class);
        $pemesan = Pelanggan::dariIsian(['name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => null], null, 'hp');
        foreach ([
            [['extra' => 2, 'sarapan' => 0], 'Extra bed maksimal 1 per kamar.'],
            [['extra' => 1, 'sarapan' => 4], 'Sarapan tambahan kamar 1 maksimal 1 orang.'],
        ] as [$pilih, $pesan]) {
            try {
                $layanan->buatOnline($pemesan, CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-13'), [2 => 1], null, [2 => [$pilih]]);
                $this->fail('Seharusnya ditolak: '.$pesan);
            } catch (ValidationException $e) {
                $this->assertSame($pesan, $e->errors()['tambahan'][0]);
            }
        }
        $this->assertSame(1, Reservation::count());

        // Dengan pembagian tamu: Deluxe 2 dewasa + 1 anak, tanpa extra bed, maks 1; 2 ditolak
        try {
            $layanan->buatOnline($pemesan, CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-13'), [2 => 1], null,
                [2 => [['extra' => 0, 'sarapan' => 2]]], [2 => [null]], [2 => [['dewasa' => 2, 'anak' => 1]]]);
            $this->fail('Seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertSame('Sarapan tambahan kamar 1 maksimal 1 orang.', $e->errors()['tambahan'][0]);
        }
        $r = $layanan->buatOnline($pemesan, CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-13'), [2 => 1], null,
            [2 => [['extra' => 0, 'sarapan' => 1]]], [2 => [null]], [2 => [['dewasa' => 2, 'anak' => 1]]]);
        $this->assertSame(['room', 'fnb'], $r->stayInvoice->items()->orderBy('id')->pluck('item_type')->all());

        // Dengan pembagian tamu dan extra bed: Deluxe 2 dewasa + 1 anak + extra bed sudah tercakup semua (maks 0),
        // sarapan tambahan disimpan 0 tanpa galat
        $r = $layanan->buatOnline($pemesan, CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-13'), [2 => 1], null,
            [2 => [['extra' => 1, 'sarapan' => 1]]], [2 => [null]], [2 => [['dewasa' => 2, 'anak' => 1]]]);
        $this->assertSame(['room', 'amenity'], $r->stayInvoice->items()->orderBy('id')->pluck('item_type')->all());
    }

    public function test_D5_menambah_extra_bed_memotong_sarapan_tambahan(): void
    {
        // Deluxe 2 dewasa + 1 anak: tanpa extra bed maks 1; extra bed membawa sarapan 1 orang, jadi maks 0 dan sarapan dilepas
        $this->formulir(['tamu' => '2-1'] + self::CARI)
            ->call('aturTambahan', 1, 'sarapan', 1)->assertSet('tambahan.1', ['extra' => 0, 'sarapan' => 1])
            ->assertSee('data-maks-sarapan="1"', false)
            ->call('aturTambahan', 1, 'extra', 1)
            ->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 0])
            ->assertSee('data-maks-sarapan="0"', false)
            ->assertDontSee('Sarapan tambahan · 1 orang')->assertSee('Extra bed × 1 · 3 malam');

        // Family Twin Queen 4 dewasa + 2 anak: maks 2 tanpa extra bed, 1 dengan extra bed; extra bed dilepas lagi: nilai tetap
        $this->formulir(['masuk' => '2026-10-10', 'keluar' => '2026-10-11', 'tamu' => '4-2', 'kasur' => 'twin_queen'], 'fam')
            ->call('aturTambahan', 1, 'sarapan', 2)->assertSet('tambahan.1', ['extra' => 0, 'sarapan' => 2])
            ->call('aturTambahan', 1, 'extra', 1)->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 1])
            ->call('aturTambahan', 1, 'extra', 0)->assertSet('tambahan.1', ['extra' => 0, 'sarapan' => 1])
            ->assertSee('Sarapan tambahan · 1 orang × 1 malam');
    }

    public function test_D6_extra_bed_lebih_dari_satu_memakai_stepper(): void
    {
        DB::table('settings')->updateOrInsert(['setting_key' => 'extra_bed_max_qty'], ['value' => '2', 'type' => 'integer']);
        Cache::forget('settings.all');

        // Family Twin Queen 4 dewasa + 2 anak (sarapan kamar 4): tiap extra bed membawa sarapan 1 orang, jadi batasnya turun 2, 1, 0
        $this->formulir(['masuk' => '2026-10-10', 'keluar' => '2026-10-11', 'tamu' => '4-2', 'kasur' => 'twin_queen'], 'fam')
            ->call('aturTambahan', 1, 'sarapan', 2)->assertSet('tambahan.1', ['extra' => 0, 'sarapan' => 2])
            ->call('aturTambahan', 1, 'extra', 1)->assertSee('aria-label="Jumlah extra bed"', false)->assertDontSee('maks 2 extra bed')
            ->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 1])
            ->call('aturTambahan', 1, 'extra', 2)->assertSet('tambahan.1', ['extra' => 2, 'sarapan' => 0])
            ->call('aturTambahan', 1, 'sarapan', 4)->assertSet('tambahan.1', ['extra' => 2, 'sarapan' => 0]);
    }

    public function test_D7_walk_in_front_office_dengan_tambahan_dan_tampil_di_check_in(): void
    {
        Carbon::setTestNow('2026-10-06 15:00:00');
        $kamar = $this->kamar('104'); // Standard Twin Single: 2 dewasa + 1 anak, sarapan termasuk 2 orang
        // Jumlah tamu tidak diisi: batas atas kamar penuh (2 dewasa + 1 anak, tamu di extra bed sarapannya ikut extra bed),
        // jadi sarapan tambahan maks 1 dengan atau tanpa extra bed
        Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)
            ->set('kamar', [(string) $kamar->id])->set('langsungCheckIn', false)
            ->call('aturTambahan', $kamar->id, 'sarapan', 2)->assertSet('tambahan', [$kamar->id => ['extra' => 0, 'sarapan' => 1]])
            ->call('aturTambahan', $kamar->id, 'extra', 1)->call('aturTambahan', $kamar->id, 'sarapan', 3)
            ->assertSet('tambahan', [$kamar->id => ['extra' => 1, 'sarapan' => 1]])
            ->assertSee('Paling banyak 1 orang · isi jumlah tamu untuk hitungan tepat')->assertDontSee('dengan extra bed)')
            ->assertSeeHtml('data-rincian-kamar>Twin Single · extra bed 1 · sarapan +1 orang<')->assertSee('Rp540.000')
            ->set('nama', 'Agus Salim')->set('hp', '081277003344')->set('diterima', '1.000.000')
            ->call('simpan')->assertHasNoErrors()->assertRedirect();

        $r = Reservation::sole();
        // 360.000 + 100.000 + 80.000
        $this->assertSame(540000.0, (float) $r->stayInvoice->total_amount);
        $this->assertStringContainsString('Kamar 104', $r->stayInvoice->items()->where('item_type', 'fnb')->value('description'));

        Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->assertSee('+ Extra bed × 1 · Sarapan tambahan 1 orang');
        $this->assertSame(540000.0, app(FolioService::class)->rincian($r->fresh())['nota']['stay']['total']);
    }

    public function test_D8_extra_bed_termasuk_sarapan_tanpa_sarapan_tambahan(): void
    {
        // Deluxe 2 dewasa + extra bed: sarapan tercakup 2 + 1 = 3, jadi Sarapan tambahan tidak ditawarkan
        // Kamar 460.000 × 3 = 1.380.000; Extra bed 100.000 × 3 = 300.000
        $f = $this->formulir()->call('aturTambahan', 1, 'extra', 1)
            ->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 0])
            ->assertSee('data-maks-sarapan="0"', false)->assertDontSee('belum mendapat sarapan')
            ->assertSee('Extra bed × 1 · 3 malam')->assertDontSee('Sarapan tambahan ·')->assertSee('Rp1.680.000')
            // Rincian menginap: sarapan untuk 3 orang, 1 di antaranya dari extra bed
            ->assertSee('Sarapan untuk 3 orang (termasuk 1 dari extra bed)')
            ->assertSee('ditambah 1 orang untuk setiap extra bed');
        $f->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va')->call('pesan')->assertHasNoErrors();

        $r = Reservation::sole();
        $nota = $r->stayInvoice;
        $this->assertSame(1680000.0, (float) $nota->total_amount);
        $this->assertSame(['room', 'amenity'], $nota->items()->orderBy('id')->pluck('item_type')->all());
        $this->assertSame(0, $nota->items()->where('item_type', 'fnb')->count());
        $this->assertStringStartsWith('Extra bed × 1 · 3 malam, Kamar 111 (TMB/', $nota->items()->where('item_type', 'amenity')->value('description'));
        $this->assertSame(1, ServiceOrder::tambahanKamar()->sole()->items()->count());

        // Pesan dan halaman tamu: sarapan untuk 3 orang (2 kamar + 1 extra bed), tanpa sarapan tambahan
        $this->assertStringContainsString("- Kamar 111 · Deluxe Room · Twin Double\n  2 dewasa · extra bed · sarapan untuk 3 orang\n", app(NotifikasiReservasi::class)->teksDibuat($r));
        $this->get($r->urlStatus())->assertOk()->assertSee('+ Extra bed × 1')->assertDontSee('Sarapan tambahan');
    }

    public function test_D10_extra_bed_termasuk_sarapan_satu_orang(): void
    {
        $std = $this->tipe('STD');
        $fam = $this->tipe('FAM');
        // Standard 1 dewasa (sarapan termasuk 2 orang): tidak ada sarapan tambahan, dengan atau tanpa extra bed
        $this->assertSame([0, 0], [TambahanKamar::maksSarapan($std, 'twin_single', 1, 0, 0), TambahanKamar::maksSarapan($std, 'twin_single', 1, 0, 1)]);
        $h = TambahanKamar::hitungSarapan($std, 'twin_single', 1, 0, 1);
        $this->assertSame([1, 3, 0, ''], [$h['orang'], $h['termasuk'], $h['maks'], $h['keterangan']]);
        // Standard 2 dewasa + 1 anak: kurang 1 tanpa extra bed, tercakup semua dengan extra bed
        $this->assertSame([1, 0], [TambahanKamar::maksSarapan($std, 'twin_single', 2, 1, 0), TambahanKamar::maksSarapan($std, 'twin_single', 2, 1, 1)]);
        // Family Twin Queen 5 dewasa + 2 anak (extra bed wajib): 7 orang − (4 + 1) = 2
        $this->assertSame(2, TambahanKamar::maksSarapan($fam, 'twin_queen', 5, 2, 1));
        // Jumlah orang yang mendapat sarapan di satu kamar
        $this->assertSame(5, TambahanKamar::jumlahSarapan($std, 1, 2));
        $this->assertSame('Kasur tambahan, maksimal 1 per kamar. Termasuk sarapan untuk 1 orang.', TambahanKamar::keterangan('extra'));

        $cari = ['masuk' => '2026-10-10', 'keluar' => '2026-10-11', 'tamu' => '2-1', 'kasur' => 'twin_single'];
        $this->formulir($cari, 'std')
            ->assertSee('data-maks-sarapan="1"', false)->assertSee('1 orang di kamar ini belum termasuk sarapan.')
            ->call('aturTambahan', 1, 'sarapan', 1)->assertSet('tambahan.1', ['extra' => 0, 'sarapan' => 1])
            // Extra bed dicentang: sarapan tamu ke-3 ikut extra bed, sarapan tambahan dilepas
            ->call('aturTambahan', 1, 'extra', 1)->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 0])
            ->assertSee('data-maks-sarapan="0"', false);
    }

    public function test_D9_batas_sarapan_tambahan_mengikuti_jumlah_orang_di_kamar(): void
    {
        $fam = $this->tipe('FAM');
        $std = $this->tipe('STD');
        // Family Twin Queen 4 orang tanpa extra bed: semua termasuk sarapan
        $this->assertSame(0, TambahanKamar::maksSarapan($fam, 'twin_queen', 4, 0, 0));
        // Family Twin Queen 3 dewasa + 2 anak: 5 orang, 4 termasuk (sarapan Twin Queen 4)
        $this->assertSame(1, TambahanKamar::maksSarapan($fam, 'twin_queen', 3, 2, 0));
        // Family Twin Queen 4 dewasa + 2 anak: 2, dengan extra bed 1 (extra bed membawa sarapan 1 orang)
        $this->assertSame(2, TambahanKamar::maksSarapan($fam, 'twin_queen', 4, 2, 0));
        $this->assertSame(1, TambahanKamar::maksSarapan($fam, 'twin_queen', 4, 2, 1));
        // Family Twin Queen 5 dewasa + 2 anak: extra bed wajib untuk dewasa ke-5 dan sarapannya ikut extra bed (2)
        $this->assertSame(2, TambahanKamar::maksSarapan($fam, 'twin_queen', 5, 2, 1));
        // Standard 2 dewasa + extra bed: tercakup semua
        $this->assertSame(0, TambahanKamar::maksSarapan($std, 'twin_single', 2, 0, 1));
        // Tanpa jumlah tamu per kamar: batas atas kamar penuh (total orang − sarapan kasur), tidak bergantung extra bed
        // Twin Queen 6 − 4 = 2, King 3 − 2 = 1, Triple Single 3 − 3 = 0
        $this->assertSame([2, 1, 0], [TambahanKamar::maksSarapan($fam, 'twin_queen', null, null, 0), TambahanKamar::maksSarapan($fam, 'king', null, null, 0), TambahanKamar::maksSarapan($fam, 'triple_single', null, null, 0)]);
        $this->assertSame([1, 1], [TambahanKamar::maksSarapan($std, 'twin_single', null, null, 0), TambahanKamar::maksSarapan($std, 'twin_single', null, null, 1)]);

        $cari = ['masuk' => '2026-10-10', 'keluar' => '2026-10-11'];
        $tersembunyi = fn ($lw, string $data) => (bool) preg_match('/style="display: none;?"[^>]*'.$data.'/', $lw->html());

        // Maks 0: pilihan sarapan tidak ditampilkan
        $lw = $this->formulir($cari + ['tamu' => '4-0', 'kasur' => 'twin_queen'], 'fam')
            ->assertSee('Sarapan termasuk untuk 4 orang')->assertSee('data-maks-sarapan="0"', false);
        $this->assertTrue($tersembunyi($lw, 'data-pilihan-tambahan="sarapan"'));

        // Maks 1: hanya kotak centang, tanpa stepper
        $lw = $this->formulir($cari + ['tamu' => '3-2', 'kasur' => 'twin_queen'], 'fam')
            ->assertSee('data-maks-sarapan="1"', false)->assertSee('1 orang di kamar ini belum termasuk sarapan.')
            ->call('aturTambahan', 1, 'sarapan', 5)->assertSet('tambahan.1', ['extra' => 0, 'sarapan' => 1])
            ->assertSee('Sarapan tambahan · 1 orang × 1 malam');
        $this->assertFalse($tersembunyi($lw, 'data-pilihan-tambahan="sarapan"'));
        $this->assertTrue($tersembunyi($lw, 'data-stepper-sarapan'));

        // Maks 2: stepper setelah dicentang; dengan extra bed maks 1 (nilai dipotong); 2 ditolak server
        $lw = $this->formulir($cari + ['tamu' => '4-2', 'kasur' => 'twin_queen'], 'fam')
            ->assertSee('data-maks-sarapan="2"', false)->assertSee('2 orang di kamar ini belum termasuk sarapan.')
            ->call('aturTambahan', 1, 'sarapan', 2)->assertSet('tambahan.1', ['extra' => 0, 'sarapan' => 2]);
        $this->assertFalse($tersembunyi($lw, 'data-stepper-sarapan'));
        $lw->call('aturTambahan', 1, 'extra', 1)->assertSee('data-maks-sarapan="1"', false)->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 1])
            ->set('tambahan', [1 => ['extra' => 1, 'sarapan' => 2]])
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va')->call('pesan')
            ->assertHasErrors(['tambahan' => 'Sarapan tambahan kamar 1 maksimal 1 orang.']);
        $this->assertSame(0, Reservation::count());

        // Extra bed wajib (5 dewasa + 2 anak): maks 2
        $this->formulir($cari + ['tamu' => '5-2', 'kasur' => 'twin_queen'], 'fam')
            ->assertSet('tambahan', [])->assertSee('data-extra-wajib', false)->assertSee('data-maks-sarapan="2"', false)
            ->call('aturTambahan', 1, 'sarapan', 4)->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 2]);

        // Standard 2 dewasa + 1 anak: maks 1, dengan extra bed 0
        $this->formulir($cari + ['tamu' => '2-1', 'kasur' => 'twin_single'], 'std')
            ->assertSee('data-maks-sarapan="1"', false)->call('aturTambahan', 1, 'extra', 1)->assertSee('data-maks-sarapan="0"', false);
    }

    public function test_D10_sarapan_tanpa_extra_bed_diterima_bila_ada_orang_belum_termasuk_sarapan(): void
    {
        // Family Twin Queen 4 dewasa + 2 anak, tanpa extra bed: 2 orang belum termasuk sarapan
        $this->formulir(['masuk' => '2026-10-10', 'keluar' => '2026-10-11', 'tamu' => '4-2', 'kasur' => 'twin_queen'], 'fam')
            ->call('aturTambahan', 1, 'sarapan', 2)
            ->set('nama', 'Rizky Pratama')->set('hp', '081299110022')->set('metode', 'bca_va')->call('pesan')->assertHasNoErrors();

        $nota = Reservation::sole()->stayInvoice;
        $this->assertSame([['room', 1.0], ['fnb', 2.0]], $nota->items()->orderBy('id')->get()->map(fn ($i) => [$i->item_type, (float) $i->quantity])->all());
        $this->assertStringStartsWith('Sarapan tambahan · 2 orang × 1 malam', $nota->items()->where('item_type', 'fnb')->value('description'));
    }

    public function test_D11_reservasi_langsung_memakai_jumlah_tamu_yang_diisi_staf(): void
    {
        Carbon::setTestNow('2026-10-06 15:00:00');
        $kamar = $this->kamar('104'); // Standard Twin Single, sarapan termasuk 2 orang
        Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)
            ->set('kamar', [(string) $kamar->id])->set('langsungCheckIn', false)
            ->set("tamuKamar.{$kamar->id}.dewasa", 2)
            ->assertSee('Sudah termasuk semua (2 kamar)')->assertSee('data-sarapan-nonaktif', false)->assertSee('data-maks-sarapan="0"', false)
            ->call('aturTambahan', $kamar->id, 'sarapan', 1)->assertSet("tambahan.{$kamar->id}", ['extra' => 0, 'sarapan' => 0])
            // 2 dewasa + 1 anak: maks 1
            ->set("tamuKamar.{$kamar->id}.anak", 1)->call('aturTambahan', $kamar->id, 'sarapan', 3)
            ->assertSet("tambahan.{$kamar->id}", ['extra' => 0, 'sarapan' => 1])->assertSee('data-maks-sarapan="1"', false)
            // Extra bed membawa sarapan 1 orang: maks 0, sarapan tambahan dipotong ke 0
            ->call('aturTambahan', $kamar->id, 'extra', 1)->assertSet("tambahan.{$kamar->id}", ['extra' => 1, 'sarapan' => 0])
            ->assertSee('Sudah termasuk semua (2 kamar + 1 extra bed)')->assertSee('Sarapan tambahan dikurangi karena extra bed termasuk sarapan 1 orang.')->assertSee('data-maks-sarapan="0"', false)
            // 3 dewasa + 1 anak dengan extra bed: 4 orang − 3 = 1
            ->set("tamuKamar.{$kamar->id}.dewasa", 3)->call('aturTambahan', $kamar->id, 'sarapan', 2)
            ->assertSet("tambahan.{$kamar->id}", ['extra' => 1, 'sarapan' => 1])
            ->assertSee('extra bed 1 · sarapan +1 orang')
            ->set('nama', 'Agus Salim')->set('hp', '081277003344')->set('diterima', '1.000.000')
            ->call('simpan')->assertHasNoErrors()->assertRedirect();

        // 360.000 + 100.000 + 80.000
        $this->assertSame(540000.0, (float) Reservation::sole()->stayInvoice->total_amount);
    }

    public function test_D12_keterangan_sarapan_menghitung_sarapan_dari_extra_bed(): void
    {
        $fam = $this->tipe('FAM');
        // Twin Queen 4 dewasa + 2 anak + extra bed: 6 orang − (4 kamar + 1 extra bed) = 1
        $h = TambahanKamar::hitungSarapan($fam, 'twin_queen', 4, 2, 1);
        $this->assertSame([6, 5, 1, false], [$h['orang'], $h['termasuk'], $h['maks'], $h['wajib']]);
        $this->assertSame('1 orang di kamar ini belum termasuk sarapan.', $h['keterangan']);
        $this->assertSame('Sarapan 1 orang dari extra bed sudah diperhitungkan.', $h['catatan']);
        // Tanpa extra bed: 2, tanpa catatan
        $t = TambahanKamar::hitungSarapan($fam, 'twin_queen', 4, 2, 0);
        $this->assertSame([2, null], [$t['maks'], $t['catatan']]);
        $this->assertSame('2 orang di kamar ini belum termasuk sarapan.', $t['keterangan']);
        // Family Twin Queen 4 dewasa + extra bed: tercakup semua
        $this->assertSame([0, ''], [($e = TambahanKamar::hitungSarapan($fam, 'twin_queen', 4, 0, 1))['maks'], $e['keterangan']]);
        // Extra bed wajib (5 dewasa + 2 anak): 7 − 5 = 2
        $w = TambahanKamar::hitungSarapan($fam, 'twin_queen', 5, 2, 1);
        $this->assertSame([2, true], [$w['maks'], $w['wajib']]);
        // Tanpa jumlah tamu: batas atas dengan ajakan mengisi jumlah tamu
        $this->assertSame('Paling banyak 2 orang. Isi jumlah tamu kamar ini untuk hitungan yang tepat.', TambahanKamar::hitungSarapan($fam, 'twin_queen', null, null, 0)['keterangan']);

        // Halaman pesan: rincian tiap jumlah extra bed ikut dikirim ke Alpine, jadi teks berganti langsung
        $lw = $this->formulir(['masuk' => '2026-10-10', 'keluar' => '2026-10-11', 'tamu' => '4-2', 'kasur' => 'twin_queen'], 'fam')
            ->assertSee('2 orang di kamar ini belum termasuk sarapan.')->assertSee('1 orang di kamar ini belum termasuk sarapan.', false);
        $lw->call('aturTambahan', 1, 'extra', 1)
            ->assertSee('data-maks-sarapan="1"', false)
            ->assertSee('Sarapan 1 orang dari extra bed sudah diperhitungkan.')
            ->call('aturTambahan', 1, 'sarapan', 2)->assertSet('tambahan.1.sarapan', 1);
    }

    /** Elemen dengan penanda $data tampil saat dimuat (ada di HTML dan tanpa display: none). */
    private static function tampil(string $html, string $data): bool
    {
        if (! preg_match('/<[a-z]+ [^>]*'.preg_quote($data, '/').'[^>]*>/', $html, $m)) {
            return false;
        }

        return ! str_contains($m[0], 'display: none');
    }

    public function test_D13_petunjuk_pilih_salah_satu_dan_sarapan_dilepas_karena_extra_bed(): void
    {
        // Standard Twin Single 2 dewasa + 1 anak: sarapan termasuk 2, orang ke-3 belum termasuk sarapan
        $lw = $this->formulir(['tamu' => '2-1', 'kasur' => 'twin_single'] + self::CARI, 'std');
        $html = $lw->html();
        $this->assertTrue(self::tampil($html, 'data-petunjuk-sarapan'));
        $this->assertStringContainsString('1 orang di kamar ini belum termasuk sarapan. Pilih salah satu: extra bed (sudah termasuk sarapan 1 orang) atau sarapan tambahan saja.', $html);
        $this->assertStringContainsString('data-maks-sarapan="1"', $html);
        // Kalimat yang sama tidak diulang di bawah Sarapan tambahan selama petunjuk tampil; keterangan extra bed tetap
        $this->assertFalse(self::tampil($html, 'x-text="h.keterangan"'));
        $this->assertStringContainsString('Kasur tambahan, maksimal 1 per kamar. Termasuk sarapan untuk 1 orang.', $html);

        // Sarapan 1 lalu extra bed: sarapan menjadi 0, catatan "sudah termasuk" dan pemberitahuan dilepas
        $lw->call('aturTambahan', 1, 'sarapan', 1)->assertSet('tambahan.1', ['extra' => 0, 'sarapan' => 1])
            ->call('aturTambahan', 1, 'extra', 1)->assertSet('tambahan.1', ['extra' => 1, 'sarapan' => 0]);
        $html = $lw->html();
        $this->assertTrue(self::tampil($html, 'data-sarapan-cukup'));
        $this->assertStringContainsString('Sarapan semua tamu sudah termasuk (2 dari kamar + 1 dari extra bed).', $html);
        $this->assertTrue(self::tampil($html, 'data-sarapan-dipotong'));
        $this->assertStringContainsString('Sarapan tambahan dilepas karena extra bed sudah termasuk sarapan 1 orang.', $html);
        $this->assertFalse(self::tampil($html, 'data-petunjuk-sarapan'));

        // Extra bed dilepas: petunjuk kembali, sarapan tidak dipilih ulang, pemberitahuan hilang
        $lw->call('aturTambahan', 1, 'extra', 0)->assertSet('tambahan.1', ['extra' => 0, 'sarapan' => 0]);
        $html = $lw->html();
        $this->assertTrue(self::tampil($html, 'data-petunjuk-sarapan'));
        $this->assertFalse(self::tampil($html, 'data-sarapan-dipotong'));
        $this->assertFalse(self::tampil($html, 'data-sarapan-cukup'));
    }

    public function test_D14_sarapan_cukup_tanpa_petunjuk_dan_family_dengan_extra_bed(): void
    {
        // Standard 2 dewasa: sarapan sudah cukup, tanpa petunjuk dan tanpa baris sarapan tambahan
        $html = $this->formulir(['tamu' => '2-0', 'kasur' => 'twin_single'] + self::CARI, 'std')->html();
        $this->assertStringNotContainsString('data-petunjuk-sarapan', $html);
        $this->assertStringNotContainsString('data-sarapan-cukup', $html);
        $this->assertFalse(self::tampil($html, 'data-pilihan-tambahan="sarapan"'));

        // Family Twin Queen 4 dewasa + 2 anak dengan extra bed: 6 − (4 + 1) = 1, catatan extra bed sudah diperhitungkan
        $lw = $this->formulir(['masuk' => '2026-10-10', 'keluar' => '2026-10-11', 'tamu' => '4-2', 'kasur' => 'twin_queen'], 'fam')
            ->call('aturTambahan', 1, 'extra', 1)->assertSet('tambahan.1.extra', 1);
        $html = $lw->html();
        $this->assertStringContainsString('data-maks-sarapan="1"', $html);
        $this->assertTrue(self::tampil($html, 'x-text="h.keterangan"'));
        $this->assertStringContainsString('1 orang di kamar ini belum termasuk sarapan.', $html);
        $this->assertStringContainsString('Sarapan 1 orang dari extra bed sudah diperhitungkan.', $html);
        $this->assertFalse(self::tampil($html, 'data-petunjuk-sarapan'));
    }

    public function test_D15_extra_bed_wajib_tanpa_petunjuk_pilih_salah_satu(): void
    {
        // Standard Twin Single 3 dewasa: melebihi kasur, extra bed wajib; tidak ada pilihan "salah satu"
        $html = $this->formulir(['tamu' => '3-0', 'kasur' => 'twin_single'] + self::CARI, 'std')->html();
        $this->assertStringContainsString('data-extra-wajib', $html);
        $this->assertStringNotContainsString('Pilih salah satu', $html);
        $this->assertNull(TambahanKamar::petunjukSarapan(TambahanKamar::hitungSarapan($this->tipe('STD'), 'twin_single', 3, 0, 0), 1));
    }
}
