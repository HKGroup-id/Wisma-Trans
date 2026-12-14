<?php

namespace Tests\Feature;

use App\Contracts\BayarOnline;
use App\Livewire\Staf\Layanan\PapanPesanan;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\Setting;
use App\Models\User;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Layanan\JadwalResto;
use App\Services\Layanan\PesananMakananService;
use App\Services\Reservasi\AksesReservasi;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Resto: pesan sekarang atau pesan nanti (order_date = waktu disiapkan), pra-pesan sebelum check-in lewat token atau
 * akun pemilik, pembatalan, dan kolom Terjadwal di papan pesanan. Waktu uji: Selasa, 6 Okt 2026 pukul 10.00 WITA.
 */
class PesanNantiTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private Service $menu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        config(['services.midtrans.server_key' => 'uji-server-key', 'services.midtrans.client_key' => 'uji-client-key', 'services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        // Tagihan tidak meminta ke Midtrans sungguhan
        $this->app->instance(PembayaranMidtrans::class, new class extends PembayaranMidtrans
        {
            public function buatTagihan(BayarOnline $order, string $metode): array
            {
                $tagihan = ['metode' => $metode, 'order_id' => 'WT-UJI', 'jumlah' => $order->jumlahBayar(), 'nomor' => '8277000012345678', 'kode_perusahaan' => null, 'qr' => null];
                Cache::put(PembayaranMidtrans::kunci($order, 'tagihan'), $tagihan);

                return $tagihan;
            }

            public function sinkronkan(BayarOnline $order): void {}
        });
        $this->menu = Service::create(['code' => 'NSG01', 'name' => 'Nasi Goreng', 'category' => 'fnb', 'menu_group' => 'Makanan Utama',
            'department' => 'fnb', 'unit' => 'porsi', 'price' => 35000, 'is_active' => true]);
    }

    private function pesanLuar(?string $jadwal, string $penyajian = 'dine_in', string $hp = '081234567890')
    {
        $this->pastikanTamuMasuk();

        return $this->postJson(route('resto.pesan'), [
            'items' => [['id' => $this->menu->id, 'qty' => 2]], 'name' => 'Dian Permata', 'phone' => $hp,
            'serving_type' => $penyajian, 'metode' => 'bca_va', 'jadwal' => $jadwal,
        ]);
    }

    /** Reservasi online terkonfirmasi 20–22 Okt 2026 (uang muka dibayar), belum check-in. */
    private function terkonfirmasi(): Reservation
    {
        $tamu = Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);
        $std = $this->tipe('STD')->id;
        $r = app(ReservasiService::class)->buatOnline($tamu, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), [$std => 1]);
        $r->update(['status' => 'confirmed']);

        return $r->fresh(['rooms']);
    }

    private function praPesan(Reservation $r, string $jadwal, array $tambahan = [])
    {
        // Pemegang token sudah mengonfirmasi nomor WhatsApp pemesan (diuji tersendiri di VerifikasiHpTest)
        $this->konfirmasiHp($r);

        $this->pastikanTamuMasuk();

        return $this->postJson(route('resto.pesan'), [
            'items' => [['id' => $this->menu->id, 'qty' => 1]], 'serving_type' => 'room_service', 'tagih' => 'kamar',
            'reservasi' => $r->reservation_code, 't' => $r->access_token, 'reservation_room_id' => $r->kamarBerlaku()->first()->id,
            'jadwal' => $jadwal, ...$tambahan,
        ]);
    }

    public function test_PN01_pesan_sekarang_tetap_seperti_sebelumnya(): void
    {
        $this->pesanLuar(null)->assertOk();
        $o = ServiceOrder::sole();
        $this->assertSame('2026-10-06 10:00:00', $o->order_date->format('Y-m-d H:i:s'));
        $this->assertSame('pending', $o->status);
        // Tanpa pesan WhatsApp jadwal
        Http::assertNotSent(fn (Request $q) => str_contains((string) $q['message'], 'dijadwalkan'));
    }

    public function test_PN02_pesan_nanti_menyimpan_order_date_sesuai_slot(): void
    {
        $this->pesanLuar('2026-10-06 18:30', 'take_away')->assertOk();
        $o = ServiceOrder::sole();
        $this->assertSame('2026-10-06 18:30:00', $o->order_date->format('Y-m-d H:i:s'));
        $this->assertSame('2026-10-06 10:00:00', $o->created_at->format('Y-m-d H:i:s'));
        Http::assertSent(fn (Request $q) => $q['target'] === '081234567890'
            && str_starts_with((string) $q['message'], "*PESANAN TERJADWAL · {$o->order_code}*\n")
            && str_contains((string) $q['message'], "*RINCIAN*\nDisiapkan: Sel, 6 Okt 2026 pukul 18.30 WITA\nPenyajian: Ambil di tempat"));

        // Halaman Resto menampilkan kontrol Kapan disiapkan dengan chip tanggal
        $this->get(route('menu'))->assertOk()->assertSee('Kapan disiapkan?')->assertSee('Siap sekitar 20–30 menit')->assertSee('Jadwalkan')
            ->assertSee('Hari ini')->assertSee('Besok');
    }

    public function test_PN03_slot_di_luar_aturan_ditolak(): void
    {
        foreach ([
            '2026-10-07 06:30' => 'Resto melayani pukul 07.00–22.00 WITA.',
            '2026-10-06 22:00' => 'Resto melayani pukul 07.00–22.00 WITA.',
            '2026-10-06 10:30' => 'Pilih waktu paling cepat 60 menit dari sekarang.',
            '2026-10-14 12:00' => 'Pesanan bisa dijadwalkan paling lama 7 hari ke depan.',
            '2026-10-06 18:15' => 'Pilih jam dalam kelipatan 30 menit.',
        ] as $jadwal => $pesan) {
            // Nomor berbeda tiap percobaan: batas percobaan per nomor tamu luar tidak ikut diuji di sini
            $this->pesanLuar($jadwal, 'dine_in', '0812345600'.sprintf('%02d', crc32($jadwal) % 100))->assertStatus(422)->assertJsonPath('errors.jadwal.0', $pesan);
        }
        // Batas terdekat yang masih boleh: tepat 60 menit, slot pertama 07.00, slot terakhir 21.30, dan hari ketujuh
        $this->pesanLuar('2026-10-06 11:00', 'dine_in', '081234567801')->assertOk();
        $this->pesanLuar('2026-10-07 07:00', 'dine_in', '081234567803')->assertOk();
        $this->pesanLuar('2026-10-06 21:30', 'dine_in', '081234567804')->assertOk();
        $this->pesanLuar('2026-10-13 20:30', 'dine_in', '081234567802')->assertOk();
        $this->assertSame(4, ServiceOrder::count());
    }

    public function test_PN09_pemilih_hanya_mengirim_slot_tersedia_per_bagian_hari(): void
    {
        $pilihan = JadwalResto::pilihan();
        [$hariIni, $besok] = $pilihan;
        $this->assertSame(['Hari ini', 'Besok'], [$hariIni['label'], $besok['label']]);
        $this->assertCount(8, $pilihan);

        // Besok: bagian hari tetap, slot pertama 07.00 dan terakhir 21.30
        $this->assertSame([['pagi', 'Pagi', '07.00–10.30'], ['siang', 'Siang', '11.00–14.30'], ['sore', 'Sore', '15.00–17.30'], ['malam', 'Malam', '18.00–21.30']],
            array_map(fn ($b) => [$b['kunci'], $b['label'], $b['rentang']], $besok['bagian']));
        $this->assertSame('07:00', $besok['bagian'][0]['slot'][0]);
        $this->assertSame('21:30', last($besok['bagian'][3]['slot']));
        $this->assertSame(['18:00', '18:30', '19:00', '19:30', '20:00', '20:30', '21:00', '21:30'], $besok['bagian'][3]['slot']);

        // Hari ini pukul 10.00: pagi tanpa slot (nonaktif), slot tersedia mulai 11.00 (60 menit dari sekarang)
        $this->assertSame([], $hariIni['bagian'][0]['slot']);
        $this->assertSame('11:00', $hariIni['bagian'][1]['slot'][0]);

        // Setiap slot yang dikirim lolos aturan jadwal; tidak ada lagi slot pudar
        foreach ($pilihan as $d) {
            foreach ($d['bagian'] as $b) {
                foreach ($b['slot'] as $s) {
                    $this->assertNull(JadwalResto::galat(CarbonImmutable::parse("{$d['tanggal']} {$s}")), "{$d['tanggal']} {$s}");
                }
            }
        }

        // Pukul 21.00: hari ini tidak punya slot lagi, jadi tidak ditampilkan
        Carbon::setTestNow('2026-10-06 21:00:00');
        $this->assertSame('2026-10-07', JadwalResto::pilihan()[0]['tanggal']);
    }

    public function test_PN10_halaman_resto_jam_buka_dan_sekarang_nonaktif_saat_tutup(): void
    {
        $this->get(route('menu'))->assertOk()->assertSee('Buka setiap hari 07.00–22.00 WITA')
            ->assertSee('data-waktu-sekarang', false)->assertSee('Siap sekitar 20–30 menit')->assertDontSee('Buka lagi pukul')
            ->assertSee('placeholder="Permintaan khusus untuk restoran (opsional)"', false)->assertDontSee('placeholder="Contoh:', false)
            ->assertSee('Pilih jam pesanan disiapkan.');

        // Setelah 21.30 (pesanan tidak sempat siap sebelum tutup) dan sebelum buka: Sekarang nonaktif
        foreach (['2026-10-06 21:31:00', '2026-10-07 06:45:00'] as $kini) {
            Carbon::setTestNow($kini);
            $html = $this->get(route('menu'))->assertOk()->assertSee('Buka lagi pukul 07.00')->assertDontSee('Siap sekitar 20–30 menit')->getContent();
            $this->assertMatchesRegularExpression('/<button[^>]*disabled[^>]*data-waktu-sekarang|<button[^>]*data-waktu-sekarang[^>]*disabled/s', $html);
        }
        $this->assertTrue(JadwalResto::sekarangBisa(Carbon::parse('2026-10-06 07:00')));
        $this->assertTrue(JadwalResto::sekarangBisa(Carbon::parse('2026-10-06 21:30')));
    }

    public function test_PN11_pra_pesan_tanpa_pilihan_sekarang(): void
    {
        $r = $this->terkonfirmasi();
        $this->get(route('menu', ['reservasi' => $r->reservation_code, 't' => $r->access_token]))->assertOk()
            ->assertSee('Pra-pesan untuk kedatangan Sel, 20 Okt · mulai 14.00 WITA')
            // Pra-pesan: keterangan tampil, pilihan Sekarang disembunyikan (x-cloak sampai Alpine)
            ->assertSee('data-prapesan-jadwal', false)
            ->assertSee('data-pilih-waktu', false)
            // Kotak waktu langsung berisi slot pertama hari kedatangan; lembar pilih (Alpine) dimulai dari hari itu
            ->assertSee('data-kotak-waktu', false)->assertSee('Sel, 20 Okt · 14.00')->assertSee('Disiapkan Sel, 20 Okt pukul 14.00 WITA')
            ->assertSee('data-lembar-waktu', false)->assertDontSee('data-pilih-dropdown', false)
            ->assertViewHas('reservasi', fn ($d) => $d->first()['jadwal'][0]['tanggal'] === '2026-10-20');
        $this->assertMatchesRegularExpression('/x-show="!prapesan"\s+x-cloak\s+class="grid/', $this->get(route('menu'))->getContent());

        // Pemilih pra-pesan dimulai pukul 14.00 hari kedatangan
        $hari = JadwalResto::pilihan($r)[0];
        $this->assertSame('2026-10-20', $hari['tanggal']);
        $this->assertSame([], $hari['bagian'][0]['slot']);
        $this->assertSame(['14:00', '14:30'], $hari['bagian'][1]['slot']);
    }

    public function test_PN13_kotak_waktu_dan_lembar_pilih_hanya_slot_tersedia_per_bagian_hari(): void
    {
        $html = $this->get(route('menu'))->assertOk()
            // Kotak waktu: pilihan awal tanggal pertama dan slot pertamanya (pukul 10.00 → paling cepat 11.00), ringkasan ikut
            ->assertSee('Waktu disiapkan')->assertSee('data-kotak-waktu', false)->assertSee('Sel, 6 Okt · 11.00')->assertSee('Ubah')
            ->assertSee('Disiapkan Sel, 6 Okt pukul 11.00 WITA')
            // Lembar pilih: dialog dengan daftar tanggal dan jam sebagai radiogroup
            ->assertSee('role="dialog" aria-modal="true" aria-labelledby="judul-lembar-waktu"', false)->assertSee('Pilih waktu')->assertSee('Pakai waktu ini')
            ->assertSee('data-lembar-tanggal', false)
            ->assertDontSee('data-bagian-hari', false)->assertDontSee('data-pilih-dropdown', false)
            ->viewData('jadwal');

        // Lembar pilih dirender Alpine dari jadwal yang sama: label tanggal dan hanya slot tersedia per bagian hari
        $this->assertSame(['Hari ini', 'Besok', 'Kam, 8 Okt'], array_column(array_slice($html, 0, 3), 'label'));
        $hari = collect($html[0]['bagian'])->filter(fn ($b) => $b['slot'] !== []);
        // Hari ini: pagi tidak punya slot tersedia; slot 11.00–21.30
        $this->assertSame(['siang', 'sore', 'malam'], $hari->pluck('kunci')->values()->all());
        $slot = $hari->flatMap(fn ($b) => $b['slot'])->values()->all();
        $this->assertSame(['11:00', '21:30', 22], [$slot[0], last($slot), count($slot)]);
        // Besok: empat bagian, 30 slot 07.00–21.30
        $besok = collect($html[1]['bagian'])->filter(fn ($b) => $b['slot'] !== []);
        $this->assertSame(['pagi', 'siang', 'sore', 'malam'], $besok->pluck('kunci')->values()->all());
        $this->assertSame(30, $besok->sum(fn ($b) => count($b['slot'])));

        // Mengirim pilihan awal tetap memakai jadwal "Y-m-d H:i"
        $this->pesanLuar('2026-10-06 11:00')->assertOk();
        $this->assertSame('2026-10-06 11:00:00', ServiceOrder::sole()->order_date->format('Y-m-d H:i:s'));
    }

    public function test_PN12_jam_operasional_tampil_dan_disimpan_di_pengaturan(): void
    {
        $this->assertNull(Setting::find('resto_open_time'));
        $this->actingAs($this->akun('admin'))->get(route('staf.pengaturan'))->assertOk()
            ->assertSeeInOrder(['Restoran', 'Jam buka Resto', 'Jam tutup Resto'])
            ->assertViewHas('settings', fn ($s) => [$s['resto_open_time']->value, $s['resto_close_time']->value] === ['07:00', '22:00']);

        $isi = fn (array $ubah) => Setting::all()->pluck('value', 'setting_key')->merge($ubah)->all();
        $this->actingAs($this->akun('admin'))->putJson(route('staf.pengaturan.update'), $isi(['resto_open_time' => '08:00', 'resto_close_time' => '07:30']))
            ->assertUnprocessable()->assertJsonValidationErrors(['resto_close_time' => 'Harus lebih akhir dari jam buka Resto.']);
        $this->actingAs($this->akun('admin'))->putJson(route('staf.pengaturan.update'), $isi(['resto_open_time' => '08:00', 'resto_close_time' => '21:00']))->assertOk();
        $this->assertSame('Buka setiap hari 08.00–21.00 WITA', JadwalResto::teksJamBuka());
        $this->assertSame('Resto melayani pukul 08.00–21.00 WITA.', JadwalResto::galat(CarbonImmutable::parse('2026-10-07 07:30')));
    }

    public function test_PN04_pra_pesan_hanya_di_rentang_menginap_dan_lewat_token_atau_akun_pemilik(): void
    {
        $r = $this->terkonfirmasi();

        // Halaman status reservasi bertoken menampilkan tombol pra-pesan; Resto terbuka dalam mode pra-pesan
        $this->get($r->urlStatus())->assertOk()->assertSee('data-pesan-makanan', false)->assertSee(e($r->urlPesanMakanan()), false);
        $this->get(route('menu', ['reservasi' => $r->reservation_code, 't' => $r->access_token]))->assertOk()
            ->assertSee('data-banner-prapesan', false)->assertSee('Pra-pesan untuk '.$r->reservation_code);
        $this->get(route('menu', ['reservasi' => $r->reservation_code, 't' => 'SALAH123']))->assertOk()->assertDontSee('data-banner-prapesan', false)
            ->assertSee(AksesReservasi::TOKEN_SALAH);

        // Sebelum jam check-in hari kedatangan, atau melewati jam check-out: ditolak
        $this->praPesan($r, '2026-10-20 12:00')->assertStatus(422)->assertJsonPath('errors.jadwal.0', 'Pra-pesan paling cepat pukul 14.00 WITA pada hari kedatangan.');
        $this->praPesan($r, '2026-10-22 12:30')->assertStatus(422)->assertJsonPath('errors.jadwal.0', fn ($p) => str_starts_with($p, 'Waktu melewati jam check-out'));
        // Tanpa jadwal ditolak; token salah tidak berlaku
        $this->praPesan($r, '')->assertStatus(422)->assertJsonValidationErrors('jadwal');
        $this->praPesan($r, '2026-10-20 18:30', ['t' => 'SALAH123'])->assertStatus(422)->assertJsonPath('errors.kamar.0', AksesReservasi::TOKEN_SALAH);
        $this->assertSame(0, ServiceOrder::count());

        // Token benar, di rentang menginap (lebih dari 7 hari dari sekarang tetap boleh): masuk tagihan kamar
        $this->praPesan($r, '2026-10-20 18:30')->assertOk();
        $o = ServiceOrder::sole();
        $this->assertSame(['in_house', 'charge_to_room', 'room_service', '2026-10-20 18:30'], [$o->order_type, $o->payment_mode, $o->serving_type, $o->order_date->format('Y-m-d H:i')]);
        $this->assertSame($r->kamarBerlaku()->first()->id, $o->reservation_room_id);
        Http::assertSent(fn (Request $q) => str_contains((string) $q['message'], "Disiapkan: Sel, 20 Okt 2026 pukul 18.30 WITA\nPenyajian: Antar ke kamar")
            && str_contains((string) $q['message'], "\n\nPesanan diantar ke kamar setelah Anda check-in.\n\n"));

        // Akun pemilik tanpa token boleh; akun lain tidak
        $pemilik = User::create(['name' => 'Rizky Pratama', 'email' => 'rizky@contoh.id', 'phone' => '081299110022', 'password' => 'rahasia123', 'is_active' => true]);
        $r->customer->update(['user_id' => $pemilik->id]);
        $this->actingAs($pemilik)->praPesan($r, '2026-10-21 07:00', ['t' => null])->assertOk();
        $this->actingAs($this->akun('customer'))->praPesan($r, '2026-10-21 08:00', ['t' => null])->assertStatus(422);
        $this->assertSame(2, ServiceOrder::count());
    }

    public function test_PN05_pembatalan_reservasi_membatalkan_pra_pesan_yang_belum_disiapkan(): void
    {
        $r = $this->terkonfirmasi();
        $this->praPesan($r, '2026-10-20 18:30')->assertOk();
        $this->praPesan($r, '2026-10-21 07:00')->assertOk();
        ServiceOrder::orderBy('id')->first()->update(['status' => 'in_progress']);

        app(ReservasiService::class)->batalkan($r->fresh(), 'Jadwal berubah', null);

        $this->assertSame(['in_progress', 'cancelled'], ServiceOrder::orderBy('id')->pluck('status')->all());
        $this->assertStringContainsString('Dibatalkan otomatis: reservasi berakhir', ServiceOrder::orderByDesc('id')->value('note'));
    }

    public function test_PN06_papan_menampilkan_terjadwal_lalu_pindah_ke_antre_30_menit_sebelumnya(): void
    {
        $r = $this->terkonfirmasi();
        $this->praPesan($r, '2026-10-20 18:30')->assertOk();
        $o = ServiceOrder::sole();

        Livewire::actingAs($this->akun('fnb'))->test(PapanPesanan::class)
            ->assertSee('data-kolom-terjadwal', false)->assertSee('Terjadwal (1)')->assertSee('Pra-pesan · belum check-in')
            ->assertViewHas('kolom', fn ($k) => $k['pending']->isEmpty());

        // 31 menit sebelumnya: masih terjadwal; 30 menit sebelumnya: masuk kolom Antre dengan peringatan belum check-in
        Carbon::setTestNow('2026-10-20 17:59:00');
        Livewire::actingAs($this->akun('fnb'))->test(PapanPesanan::class)->assertViewHas('kolom', fn ($k) => $k['pending']->isEmpty());
        Carbon::setTestNow('2026-10-20 18:00:00');
        Livewire::actingAs($this->akun('fnb'))->test(PapanPesanan::class)
            ->assertViewHas('kolom', fn ($k) => $k['pending']->pluck('id')->all() === [$o->id])
            ->assertViewHas('terjadwal', fn ($t) => $t->isEmpty())
            ->assertSee('Terjadwal Hari ini 18.30')->assertSee('data-belum-checkin', false)->assertSee('Tamu belum check-in');
    }

    public function test_PN07_tamu_membatalkan_terjadwal_tagihan_kamar_sampai_60_menit_sebelumnya(): void
    {
        $r = $this->terkonfirmasi();
        $this->praPesan($r, '2026-10-20 18:30')->assertOk();
        $this->praPesan($r, '2026-10-21 07:00')->assertOk();
        [$satu, $dua] = ServiceOrder::orderBy('id')->get()->all();

        $this->get($satu->urlStatus())->assertOk()->assertSee('data-label-terjadwal', false)->assertSee('Terjadwal')
            ->assertSee('dijadwalkan disiapkan Sel, 20 Okt pukul 18.30 WITA')->assertSee('Batalkan pesanan');
        $this->post(route('pesanan.batal', ['kode' => $satu->kodeUrl(), 't' => $satu->access_token]))->assertRedirect($satu->urlStatus());
        $this->assertSame('cancelled', $satu->fresh()->status);

        // Kurang dari 60 menit sebelum waktunya: tidak bisa lagi
        Carbon::setTestNow('2026-10-21 06:01:00');
        $this->get($dua->urlStatus())->assertOk()->assertDontSee('Batalkan pesanan')->assertSee('Hubungi resepsionis untuk perubahan.');
        $this->post(route('pesanan.batal', ['kode' => $dua->kodeUrl(), 't' => $dua->access_token]))->assertRedirect();
        $this->assertSame('pending', $dua->fresh()->status);

        // Dibayar online: tidak bisa dibatalkan sendiri
        Carbon::setTestNow('2026-10-06 10:00:00');
        $this->pesanLuar('2026-10-06 18:30')->assertOk();
        $luar = ServiceOrder::latest('id')->first();
        $luar->invoice->update(['status' => 'paid', 'paid_amount' => $luar->invoice->total_amount]);
        $this->get($luar->urlStatus())->assertOk()->assertSee('Hubungi resepsionis untuk perubahan.')->assertDontSee('Batalkan pesanan');
    }

    public function test_PN08_halaman_status_membedakan_batal_oleh_tamu_dan_oleh_restoran(): void
    {
        $r = $this->terkonfirmasi();
        $this->praPesan($r, '2026-10-20 18:30')->assertOk();
        $this->praPesan($r, '2026-10-21 07:00')->assertOk();
        [$tamu, $staf] = ServiceOrder::orderBy('id')->get()->all();

        // Dibatalkan tamu sendiri: penanda dan waktunya di catatan, teks untuk tamu, tanpa teks restoran
        Carbon::setTestNow('2026-10-06 15:20:00');
        $this->post(route('pesanan.batal', ['kode' => $tamu->kodeUrl(), 't' => $tamu->access_token]))->assertRedirect($tamu->urlStatus());
        $this->assertSame('Dibatalkan tamu 2026-10-06 15:20', $tamu->fresh()->note);
        Carbon::setTestNow('2026-10-07 09:00:00');
        $this->get($tamu->urlStatus())->assertOk()->assertSee('Pesanan dibatalkan')
            ->assertSee('Anda membatalkan pesanan ini. Biaya tidak ditagihkan ke kamar.')
            ->assertSee('Dibatalkan Sel, 6 Okt pukul 15.20 WITA')
            ->assertDontSee('dibatalkan restoran');

        // Dibatalkan staf restoran: teks restoran tetap, tanpa teks pembatalan tamu
        app(PesananMakananService::class)->batalkan($staf->fresh(), 'Bahan habis');
        $this->get($staf->urlStatus())->assertOk()->assertSee('Pesanan dibatalkan')
            ->assertSee('Pesanan ini dibatalkan restoran. Hubungi resepsionis bila ada pertanyaan.')
            ->assertDontSee('Anda membatalkan pesanan ini')->assertDontSee('data-waktu-batal', false);

        // Catatan lama tanpa waktu tetap dikenali sebagai pembatalan tamu
        $tamu->update(['note' => 'Dibatalkan tamu']);
        $this->assertNotNull(JadwalResto::waktuBatalTamu($tamu->fresh()));
        // Alasan staf yang kebetulan berbunyi "Dibatalkan tamu" bukan penanda
        $staf->update(['note' => 'Dibatalkan: Dibatalkan tamu']);
        $this->assertNull(JadwalResto::waktuBatalTamu($staf->fresh()));
    }
}
