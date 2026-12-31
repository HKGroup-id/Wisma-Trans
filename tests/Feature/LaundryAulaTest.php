<?php

namespace Tests\Feature;

use App\Contracts\BayarOnline;
use App\Livewire\Staf\Aula\KalenderAula;
use App\Livewire\Staf\Aula\PemesananAula;
use App\Livewire\Staf\Layanan\PesananLaundry;
use App\Livewire\Tamu\PesanLaundry;
use App\Livewire\Tamu\SewaAula;
use App\Models\Customer;
use App\Models\Hall;
use App\Models\HallBooking;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Layanan\AulaService;
use App\Services\Layanan\LaundryService;
use App\Services\Reservasi\ReservasiService;
use App\Support\InfoLaundry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/** Laundry (tamu menginap dan tamu luar), sewa aula (F&B hanya melihat jadwal terkonfirmasi), dan halaman kontak. */
class LaundryAulaTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private Hall $aula;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte', 'services.midtrans.server_key' => 'uji', 'services.midtrans.client_key' => 'uji']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->app->instance(PembayaranMidtrans::class, new class extends PembayaranMidtrans
        {
            public function buatTagihan(BayarOnline $x, string $metode): array
            {
                $t = ['metode' => $metode, 'order_id' => $x->awalanMidtrans().'-UJI1', 'jumlah' => $x->jumlahBayar(), 'nomor' => '8277000099990000', 'kode_perusahaan' => null, 'qr' => null];
                Cache::put(PembayaranMidtrans::kunci($x, 'tagihan'), $t);

                return $t;
            }

            public function sinkronkan(BayarOnline $x): void {}
        });
        Service::create(['code' => 'LDR01', 'name' => 'Laundry Kiloan', 'description' => 'Cuci dan setrika, minimal 2 kg, selesai 1x24 jam',
            'category' => 'laundry', 'menu_group' => 'Laundry', 'department' => 'housekeeping', 'unit' => 'kg', 'price' => 15000, 'is_active' => true]);
        $this->aula = Hall::create(['name' => 'Aula Utama', 'capacity' => 150, 'description' => 'Aula serbaguna', 'is_active' => true]);
    }

    private function tamuMenginap(): Reservation
    {
        $fo = $this->akun('fo');
        $r = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Hasan Basri', 'phone' => '081322006677']),
            CarbonImmutable::parse('2026-10-06'), CarbonImmutable::parse('2026-10-08'), [$this->kamar('104')->id], $fo);
        Carbon::setTestNow('2026-10-06 15:00:00');
        $r = $this->lunasiWalkIn($r); // walk-in perorangan: biaya kamar lunas sebelum check-in
        app(ReservasiService::class)->checkIn($r, [], false, null, $fo);

        return $r->fresh();
    }

    public function test_L01_tamu_luar_bayar_setelah_ditimbang_minimal_dua_kg(): void
    {
        $this->pastikanTamuMasuk();
        Livewire::test(PesanLaundry::class)
            ->set('jenis', 'luar')->set('nama', 'Lukas Wibowo')->set('hp', '085211008899')->set('perkiraan', '3')
            ->call('kirim')->assertHasNoErrors()->assertRedirect();
        $o = ServiceOrder::sole();
        $this->assertSame(['outside_guest', 'pay_now', 'take_away', 'pending'], [$o->order_type, $o->payment_mode, $o->serving_type, $o->status]);
        $this->get($o->urlStatus())->assertOk()->assertSee('Menunggu ditimbang')->assertSee('Antar cucian ke resepsionis');
        Http::assertSent(fn (Request $q) => str_contains($q['message'], 'Silakan antar cucian ke resepsionis'));

        // Ditimbang 1,4 kg: ditagih minimal 2 kg
        Livewire::actingAs($this->akun('hk'))->test(PesananLaundry::class)
            ->call('open', $o->id)->call('mulai', 'timbang')->set('berat', '1,4')->call('timbang')->assertHasNoErrors();
        $o->refresh();
        $item = $o->items()->sole();
        $this->assertSame(['in_progress', 2.0, 30000.0], [$o->status, (float) $item->quantity, (float) $item->subtotal]);
        $this->assertSame('Berat 1,4 kg (dihitung minimal 2 kg)', $item->note);
        $this->assertSame(['service', 30000.0], [$o->invoice->invoice_type, (float) $o->invoice->total_amount]);
        $this->get($o->urlStatus())->assertOk()->assertSee('Bayar laundry')->assertSee('Rp30.000');

        // Lewat batas bayar pesanan makanan pun laundry tidak dibatalkan otomatis
        Carbon::setTestNow(now()->addHours(3));
        $this->assertSame('in_progress', $o->fresh()->batalkanBilaKedaluwarsa()->status);

        (new PembayaranMidtrans)->terapkan(['order_id' => $o->awalanMidtrans().'-UJI1', 'transaction_status' => 'settlement', 'gross_amount' => '30000.00', 'payment_type' => 'qris']);
        $this->assertTrue($o->fresh()->sudahDibayar());

        Livewire::actingAs($this->akun('hk'))->test(PesananLaundry::class)->call('open', $o->id)->call('siap')->call('serahkan')->assertHasNoErrors();
        $this->assertSame('delivered', $o->fresh()->status);
    }

    public function test_L02_tamu_menginap_lewat_tautan_reservasi_ditagihkan_ke_kamar(): void
    {
        $r = $this->tamuMenginap();
        $belum = app(ReservasiService::class)->buatLangsung(Customer::create(['full_name' => 'Dian Permata', 'phone' => '081388776655']),
            CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-21'), [$this->kamar('105')->id], $this->akun('fo'));

        // Nomor WhatsApp pemesan sudah dikonfirmasi (diuji tersendiri di VerifikasiHpTest)
        $this->konfirmasiHp($r);
        $this->konfirmasiHp($belum);
        // Reservasi terkonfirmasi (belum check-in): laundry baru tersedia setelah check-in
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['reservasi' => $belum->reservation_code, 't' => $belum->access_token])->test(PesanLaundry::class)
            ->assertSee('Laundry bisa dipesan setelah check-in.')->assertDontSee('data-pilih-kamar', false);
        $this->pastikanTamuMasuk();
        Livewire::withQueryParams(['reservasi' => $r->reservation_code, 't' => strtolower($r->access_token)])->test(PesanLaundry::class)
            ->assertHasNoErrors()->assertSee('Kamar 104')
            ->set('tagih', 'kamar')->set('catatan', 'Pisahkan pakaian putih')
            ->call('kirim')->assertHasNoErrors();

        $o = ServiceOrder::sole();
        $this->assertSame(['in_house', 'charge_to_room', 'room_service', $r->rooms->first()->id], [$o->order_type, $o->payment_mode, $o->serving_type, $o->reservation_room_id]);
        Http::assertSent(fn (Request $q) => str_contains($q['message'], 'Petugas kami menjemput cucian ke kamar 104'));

        $hk = Livewire::actingAs($this->akun('hk'))->test(PesananLaundry::class)->call('open', $o->id)->call('mulai', 'timbang')->set('berat', '3,5')->call('timbang');
        $o->refresh();
        $this->assertNull($o->invoice_id); // ditagih saat check-out
        $this->assertSame(52500.0, (float) $o->items()->sole()->subtotal);
        $hk->call('siap')->call('serahkan')->assertHasNoErrors();
        $this->assertSame('delivered', $o->fresh()->status);
    }

    public function test_L03_pembayaran_tunai_dan_hak_akses_laundry(): void
    {
        $this->actingAs($this->akun('fnb'))->get(route('staf.laundry'))->assertForbidden();
        $this->actingAs($this->akun('manager'))->get(route('staf.laundry'))->assertOk();

        // Diterima langsung di resepsionis oleh FO, berat sudah ditimbang
        $fo = Livewire::actingAs($this->akun('fo'))->test(PesananLaundry::class)
            ->call('bukaTerima')->set('jenisBaru', 'luar')->set('namaBaru', 'Yudi Kurniawan')->set('hpBaru', '082199887766')->set('beratBaru', '4')
            ->call('terima')->assertHasNoErrors();
        $o = ServiceOrder::sole();
        $this->assertSame(['in_progress', 60000.0], [$o->status, (float) $o->invoice->total_amount]);

        // Bayar dulu, baru dicuci: belum dibayar tidak bisa ditandai siap
        $fo->call('open', $o->id)->assertSee(LaundryService::TEKS_BELUM_DIBAYAR)->call('siap')->assertHasErrors('status');
        $fo->call('bayarTunai')->call('siap')->call('serahkan')->assertHasNoErrors();
        $this->assertSame(['delivered', 'paid'], [$o->fresh()->status, $o->fresh()->invoice->status]);
        $this->assertDatabaseHas('payments', ['invoice_id' => $o->invoice_id, 'method' => 'cash', 'received_by' => $this->akun('fo')->id, 'amount' => 60000]);

        Livewire::actingAs($this->akun('manager'))->test(PesananLaundry::class)->call('mulai', 'timbang')->assertForbidden();
    }

    private function ajukan(string $tanggal, string $mulai, string $selesai, string $hp = '081244556677'): mixed
    {
        // Pengajuan aula wajib masuk akun tamu
        return Livewire::actingAs($this->akun('customer'))->test(SewaAula::class)
            ->set('tanggal', $tanggal)->set('jamMulai', $mulai)->set('jamSelesai', $selesai)
            ->set('peserta', '120')->set('keperluan', 'Syukuran keluarga')->set('instansi', '')
            ->set('nama', 'Abdul Rahman')->set('hp', $hp)->set('email', 'abdul.rahman@contoh.id')->call('kirim');
    }

    public function test_L04_riwayat_laundry_disaring_per_tanggal_masuk(): void
    {
        $hk = $this->akun('hk');
        foreach (['2026-10-04 09:00:00' => ['Rina Marlina', '081377001100'], '2026-10-05 16:00:00' => ['Yosef Lado', '081377002200']] as $waktu => [$nama, $hp]) {
            Carbon::setTestNow($waktu);
            Livewire::actingAs($hk)->test(PesananLaundry::class)->call('bukaTerima')
                ->set('jenisBaru', 'luar')->set('namaBaru', $nama)->set('hpBaru', $hp)->set('tagihBaru', 'sekarang')
                ->call('terima')->assertHasNoErrors();
        }
        [$lama, $baru] = ServiceOrder::orderBy('order_date')->get()->all();
        ServiceOrder::query()->update(['status' => 'delivered']);
        Carbon::setTestNow('2026-10-06 10:00:00');

        $t = Livewire::actingAs($hk)->test(PesananLaundry::class)->set('tab', 'selesai')
            ->assertSee($lama->order_code)->assertSee($baru->order_code)
            ->set('tanggal', '2026-10-05')->assertDontSee($lama->order_code)->assertSee($baru->order_code)->assertSee('Semua tanggal')
            ->set('tanggal', '2026-10-01')->assertSee('Tidak ada cucian diserahkan atau dibatalkan yang masuk 1 Oktober 2026.')
            ->set('status', 'selesai')->assertSee('Tidak ada cucian diserahkan yang masuk 1 Oktober 2026.');

        // Papan Aktif tidak memakai saringan tanggal
        $t->set('tab', 'aktif')->assertSet('tanggal', '')->assertDontSee('Semua tanggal');
    }

    public function test_A01_pengajuan_aula_tanpa_harga_dan_jadwal_bentrok_ditolak(): void
    {
        $this->ajukan('2026-10-17', '18:00', '22:00')->assertHasNoErrors()->assertSee('Pengajuan HB-0001 terkirim');
        $b = HallBooking::sole();
        $this->assertSame(['pending', 0.0, 120], [$b->status, (float) $b->rental_price, $b->participant_count]);
        Http::assertSent(fn (Request $q) => str_starts_with($q['message'], "*SEWA AULA · HB-0001*\nHalo Abdul, pengajuan sewa Aula Utama untuk Sab, 17 Okt 2026 · acara 18.00–22.00 WITA sudah kami terima.")
            && str_contains($q['message'], 'Manager kami akan menghubungi Anda paling lambat Jum, 9 Okt 2026 pukul 10.00 WITA untuk menyepakati harga.')
            && str_contains($q['message'], "Aula: Aula Utama\nJadwal: Sab, 17 Okt 2026 · acara 18.00–22.00 WITA"));

        $this->ajukan('2026-10-17', '21:00', '23:00', '082199887766')->assertHasErrors('mulai');
        // Aula per hari penuh: tanggal yang sama selalu bentrok, tanggal lain boleh
        $this->ajukan('2026-10-18', '22:00', '23:30', '082199887766')->assertHasNoErrors();
        Livewire::actingAs($this->akun('customer'))->test(SewaAula::class)->set('tanggal', '2026-10-17')->set('peserta', '200')->set('keperluan', 'Rapat')
            ->set('nama', 'Abdul Rahman')->set('hp', '081244556677')->set('email', 'abdul.rahman@contoh.id')->set('jamMulai', '08:00')->set('jamSelesai', '10:00')
            ->call('kirim')->assertHasErrors(['peserta']);
        $this->assertSame(2, HallBooking::count());

        // Tamu belum masuk: isian disimpan sebagai draf dan jendela masuk dibuka; setelah masuk isian dipulihkan
        auth()->logout();
        Livewire::test(SewaAula::class)->assertSee('data-buka-masuk-otomatis', false)
            ->set('tanggal', '2026-10-25')->set('jamMulai', '09:00')->set('jamSelesai', '12:00')->set('peserta', '40')
            ->set('keperluan', 'Arisan keluarga')->set('nama', 'Abdul Rahman')->set('hp', '081244556677')->set('email', 'abdul.rahman@contoh.id')
            ->call('kirim')->assertDispatched('buka-akun');
        $this->assertSame(2, HallBooking::count());
        Livewire::actingAs($this->akun('customer'))->test(SewaAula::class)
            ->assertSet('dipulihkan', true)->assertSet('tanggal', '2026-10-25')->assertSet('keperluan', 'Arisan keluarga')
            ->assertSee('Isian Anda sudah dipulihkan')->call('kirim')->assertHasNoErrors();
        $this->assertSame(3, HallBooking::count());
    }

    public function test_A02_harga_usulan_lalu_manager_menyetujui_dengan_nota_atau_menolak(): void
    {
        $this->ajukan('2026-10-17', '18:00', '22:00');
        $b = HallBooking::sole();

        // Tanpa harga usulan FO: hanya Manager yang menyetujui dengan harga akhir
        Livewire::actingAs($this->akun('fo'))->test(PemesananAula::class)
            ->call('open', $b->id)->call('mulai', 'setuju')->assertForbidden();
        $this->assertSame(0.0, (float) $b->fresh()->rental_price);

        Livewire::actingAs($this->akun('manager'))->test(PemesananAula::class)
            ->call('open', $b->id)->call('mulai', 'setuju')->assertSet('harga', '')->assertSet('tagih', 'langsung')
            ->set('harga', '1200000')->call('setujui')->assertHasNoErrors();
        $b->refresh();
        $this->assertSame('confirmed', $b->status);
        $this->assertSame(['hall', 1200000.0, '2026-10-16'], [$b->invoice->invoice_type, (float) $b->invoice->total_amount, $b->invoice->due_date->toDateString()]);
        Http::assertSent(fn (Request $q) => str_contains($q['message'], 'sudah disetujui dengan harga Rp1.200.000.')
            && str_contains($q['message'], 'Mohon bayar uang muka Rp600.000 paling lambat Jum, 9 Okt 2026 pukul 12.00 WITA. Sisanya Rp600.000 paling lambat Jum, 16 Okt 2026 pukul 12.00 WITA.')
            && str_contains($q['message'], "Bayar online:\n".url('/aula/pesanan/'.$b->booking_code)));

        $this->ajukan('2026-10-24', '09:00', '12:00', '082199887766');
        $lain = HallBooking::latest('id')->first();
        Livewire::actingAs($this->akun('manager'))->test(PemesananAula::class)
            ->call('open', $lain->id)->call('mulai', 'tolak')->call('tolak')->assertHasErrors('alasan')
            ->set('alasan', 'Aula dipakai renovasi')->call('tolak')->assertHasNoErrors();
        $this->assertSame('rejected', $lain->fresh()->status);
        Http::assertSent(fn (Request $q) => str_contains($q['message'], "*ALASAN*\nAula dipakai renovasi"));
    }

    public function test_A03_sewa_aula_instansi_ditagihkan_bersama_tagihan_instansi(): void
    {
        // Instansi tanpa reservasi yang mencakup tanggal acara: bayar langsung (nota aula sendiri), tidak ada lagi tagihan instansi
        Livewire::actingAs($this->akun('customer'))->test(SewaAula::class)->set('tanggal', '2026-10-09')->set('jamMulai', '08:00')->set('jamSelesai', '16:00')
            ->set('peserta', '80')->set('keperluan', 'Pelatihan keselamatan kerja')->set('instansi', 'PT Vale Indonesia Tbk')
            ->set('nama', 'Andi Saputra')->set('hp', '081255500001')->set('email', 'abdul.rahman@contoh.id')->call('kirim')->assertHasNoErrors();
        $b = HallBooking::sole();

        Livewire::actingAs($this->akun('manager'))->test(PemesananAula::class)
            ->call('open', $b->id)->call('mulai', 'setuju')->assertSet('tagih', 'langsung')->assertDontSee('data-pilih-tagih-aula', false)
            ->set('harga', '1500000')->call('setujui')->assertHasNoErrors();
        $b->refresh();
        // Disetujui 6 Okt untuk acara 9 Okt: batas uang muka jatuh H-1 atau sesudahnya, jadi langsung lunas H-1 pukul 12.00
        $j = AulaService::jadwalBayar($b);
        $this->assertSame(['confirmed', null, 'mendadak', 1500000.0, '2026-10-08 12:00'],
            [$b->status, $b->reservation_id, $j['skema'], $j['nominal'], $j['batas']->format('Y-m-d H:i')]);
        Http::assertSent(fn (Request $q) => str_contains($q['message'], 'Mohon lunasi Rp1.500.000 paling lambat Kam, 8 Okt 2026 pukul 12.00 WITA.'));
    }

    public function test_A03b_data_penanggung_jawab_tidak_diisi_otomatis(): void
    {
        Livewire::actingAs($this->akun('customer'))->test(SewaAula::class)
            ->assertSet('nama', '')->assertSet('email', '')->assertSet('hp', '')
            ->assertSee('Nama yang akan kami hubungi')->assertSee('Untuk salinan konfirmasi');
    }

    public function test_A04_kalender_kontak_dan_akses(): void
    {
        $this->ajukan('2026-10-17', '18:00', '22:00');
        $this->actingAs($this->akun('hk'))->get(route('staf.aula-pemesanan'))->assertForbidden();
        Livewire::actingAs($this->akun('fo'))->test(KalenderAula::class)->assertSee('Oktober 2026')->assertSee('18.00 · Syukuran keluarga');

        $this->get(route('kontak'))->assertOk()->assertSee('Pertanyaan yang sering ditanyakan')
            ->assertSee('Check-in mulai pukul 14.00 WITA')->assertSee('Buka WhatsApp');
        // Jadwal pemesanan lain tidak ditampilkan ke tamu
        $this->get(route('aula'))->assertOk()->assertSee('Rp1.000.000')->assertDontSee('18.00–22.00');
        $this->get(route('laundry'))->assertOk()->assertSee('Rp15.000');
    }

    public function test_A08_halaman_aula_dan_laundry_hanya_informasi_formulir_di_halaman_sendiri(): void
    {
        // Halaman informasi: tanpa formulir, tombol menuju halaman formulir
        $this->get(route('aula'))->assertOk()->assertSee(route('aula.ajukan'))
            ->assertDontSee('wire:submit="kirim"', false)->assertDontSee('Nama atau jenis acara')->assertDontSee('data-tawar-akun', false);
        $this->get(route('laundry'))->assertOk()->assertSee(route('laundry.pesan'))->assertSee('Cucian di bawah 2 kg tetap dihitung 2 kg.')
            ->assertDontSee('wire:submit="kirim"', false)->assertDontSee('Kode kamar');

        // Halaman formulir: formulir, ringkasan singkat, dan tautan kembali ke informasi
        $this->get(route('aula.ajukan'))->assertOk()->assertSee('wire:submit="kirim"', false)->assertSee('Nama atau jenis acara')
            ->assertSeeInOrder(['data-ringkasan-aula', '75+ orang', 'mulai Rp1.000.000/hari', 'Lihat foto dan fasilitas'], false)->assertSee(route('aula'))
            ->assertDontSee('data-galeri-aula', false);
        $this->get(route('laundry.pesan'))->assertOk()->assertSee('wire:submit="kirim"', false)->assertSee('data-ringkasan-laundry', false)
            ->assertSee('Rp15.000/kg')->assertSee(route('laundry'));

        // Tautan lama dari WhatsApp (/laundry?t=…) diteruskan ke formulir
        $this->get(route('laundry', ['t' => 'LK7Q2M9X']))->assertRedirect(route('laundry.pesan', ['t' => 'LK7Q2M9X']));
    }

    public function test_A09_deskripsi_dari_database_dan_tiga_langkah_cara_sewa(): void
    {
        // Deskripsi aula (halls.description) tampil di formulir pengajuan; halaman informasi memakai judul dan paragraf tetap
        $this->aula->update(['description' => 'Ruang serbaguna untuk rapat, seminar, dan acara keluarga di jantung Malili.']);

        $this->get(route('aula'))->assertOk()
            ->assertDontSee('Aula serbaguna')
            ->assertSee('data-cara-sewa', false)
            ->assertSeeInOrder(['Cara sewa', 'Ajukan dulu, bayar setelah harga disepakati', 'Tanpa bayar di muka',
                'Langkah 1', 'Isi formulir', 'Pilih tanggal, jam, dan jumlah peserta. Gratis, tanpa bayar di muka.',
                'Langkah 2', 'Kami hubungi Anda', 'Manager kami menghubungi Anda lewat WhatsApp paling lambat 3×24 jam untuk menyepakati harga.',
                'Langkah 3', 'Bayar uang muka', 'Setelah disetujui, bayar uang muka 50%. Tautan pembayaran kami kirim ke WhatsApp Anda.'])
            // Catatan pelunasan/instansi dan tombol "Mulai ajukan sewa" di bawah kartu dihapus
            ->assertDontSee('data-catatan-bayar-aula', false)->assertDontSee('Pemesan perorangan melunasi paling lambat sehari sebelum acara')
            ->assertDontSee('Untuk instansi, tagihan bisa dikirim ke kantor')->assertDontSee('data-mulai-ajukan', false)->assertDontSee('Mulai ajukan sewa')
            ->assertSee('https://wa.me/6282292224111?text=', false)
            ->assertDontSee('Ajukan jadwal')->assertDontSee('Dihubungi staf')->assertDontSee('Jadwal terkonfirmasi');

        // Formulir: kartu alur "Setelah pengajuan dikirim" sekali per tata letak (di formulir untuk HP, di kolom kanan untuk laptop),
        // dan anchor #ajukan-aula ada
        $form = $this->get(route('aula.ajukan'))->assertOk()->assertSee('id="ajukan-aula"', false)->getContent();
        $this->assertSame(2, substr_count($form, 'Belum ada pembayaran sekarang'));
        $this->assertSame(2, substr_count($form, 'data-info-bayar-aula'));
    }

    public function test_A05_fnb_hanya_melihat_jadwal_aula_terkonfirmasi(): void
    {
        $this->ajukan('2026-10-17', '18:00', '22:00');
        $menunggu = HallBooking::sole();
        $this->ajukan('2026-10-24', '09:00', '12:00', '082199887766');
        $jadi = HallBooking::latest('id')->first();
        Livewire::actingAs($this->akun('manager'))->test(PemesananAula::class)
            ->call('open', $jadi->id)->call('mulai', 'setuju')->set('harga', '1500000')->call('setujui')->assertHasNoErrors();

        // F&B: bisa membuka halaman, hanya tab Terkonfirmasi dan Riwayat, tanpa nomor, harga, dan aksi
        $this->actingAs($this->akun('fnb'))->get(route('staf.aula-pemesanan'))->assertOk();
        $this->actingAs($this->akun('fnb'))->get(route('staf.aula-kalender'))->assertOk();
        Livewire::actingAs($this->akun('fnb'))->test(PemesananAula::class)
            ->assertSet('tab', 'terkonfirmasi')
            ->assertSee('Jadwal acara yang sudah terkonfirmasi, untuk persiapan konsumsi.')->assertDontSee('Rundingkan harga')
            ->assertDontSee('data-tab-aula="menunggu"', false)->assertDontSee('Catat pengajuan')
            ->assertSee($jadi->booking_code)->assertDontSee($menunggu->booking_code)
            ->assertSee('Syukuran keluarga')->assertSee('120 peserta')->assertSee('Abdul Rahman')
            ->assertDontSee('Rp1.500.000')->assertDontSee('082199887766')
            ->set('tab', 'menunggu')->assertSet('tab', 'terkonfirmasi')
            ->call('open', $jadi->id)->assertSee('120 orang')
            ->assertDontSee('Batalkan')->assertDontSee('Kabari penyewa (WhatsApp)')->assertDontSee('Nota PDF')
            ->assertDontSee('Harga sewa')->assertDontSee('082199887766')->assertDontSee('Rp1.500.000');

        // Aksi ubah ditolak di server, bukan hanya disembunyikan
        foreach ([['bukaBaru'], ['simpanBaru'], ['mulai', 'batal'], ['batalkan'], ['mulai', 'setuju']] as $aksi) {
            Livewire::actingAs($this->akun('fnb'))->test(PemesananAula::class)->call('open', $jadi->id)->call(...$aksi)->assertForbidden();
        }
        $this->assertSame(['pending', 'confirmed'], [$menunggu->fresh()->status, $jadi->fresh()->status]);

        // Pemesanan yang belum disepakati tidak bisa dibuka lewat tautan
        $this->assertNull(Livewire::actingAs($this->akun('fnb'))->withQueryParams(['buka' => $menunggu->id])->test(PemesananAula::class)->get('selectedId'));

        // Kalender: hanya terkonfirmasi dan selesai
        Livewire::actingAs($this->akun('fnb'))->test(KalenderAula::class)
            ->assertSee('09.00 · Syukuran keluarga')->assertDontSee('18.00 · Syukuran keluarga')->assertDontSee('Menunggu persetujuan');

        // FO melihat semua tab dan nomor penyewa, tetapi keputusan (catat, setujui, batalkan) hanya Manager
        Livewire::withQueryParams([])->actingAs($this->akun('fo'))->test(PemesananAula::class)
            ->assertSet('tab', 'menunggu')->assertSeeInOrder(['data-tab-aula="menunggu"', 'Menunggu', '1', 'data-tab-aula="terkonfirmasi"'], false)->assertDontSee('Catat pengajuan')->assertSee($menunggu->booking_code)
            ->call('open', $menunggu->id)->assertSee('081244556677')->assertDontSee('Batalkan');
        Livewire::actingAs($this->akun('fo'))->test(KalenderAula::class)->assertSee('18.00 · Syukuran keluarga')->assertSee('Menunggu persetujuan');
        Livewire::actingAs($this->akun('fo'))->test(PemesananAula::class)->call('bukaBaru')->assertForbidden();
        Livewire::actingAs($this->akun('manager'))->test(PemesananAula::class)->assertSee('Catat pengajuan')
            ->call('bukaBaru')->assertSet('formBaru', true);
    }

    public function test_A06_tarif_aula_per_hari_di_beranda_halaman_aula_dan_form_staf(): void
    {
        // Tanpa baris pengaturan: kisaran bawaan Rp1.000.000–Rp2.500.000
        $this->get(route('home'))->assertOk()
            ->assertSee('data-promo-aula', false)
            ->assertSee('Aula 75+ orang')->assertSee('Rp1.000.000')->assertSeeInOrder(['data-kapasitas-aula', '75', '+', 'orang kapasitas', 'data-harga-aula', 'Rp', '1.000.000', 'mulai dari, per hari'], false)->assertDontSee('full day')
            ->assertSee('Sound system')->assertDontSee('Pengeras suara')->assertSee('Proyektor')->assertSee('Konsumsi bisa dipesan terpisah, harganya mengikuti menu dan jumlah peserta.')->assertSee('Belum termasuk dekorasi')
            ->assertDontSee('Aula 150 orang')->assertDontSee('Rp2.500.000');

        $this->get(route('aula'))->assertOk()
            ->assertSeeInOrder(['75+', 'orang', 'Mulai dari', 'Rp1.000.000', '/ hari', 'Harga disesuaikan dengan kebutuhan acara'])
            ->assertDontSee('Maks. 150 orang')->assertDontSee('Rp2.500.000')->assertDontSee('Full day')->assertDontSee('Bisa dipadukan dengan menginap')
            ->assertSee('Kursi dan meja')->assertDontSee('data-belum-termasuk-aula', false)
            ->assertDontSee('meja, dan konsumsi')->assertDontSee('Sesuai kesepakatan');
        Livewire::test(SewaAula::class)->assertSet('jamMulai', '08:00')->assertSet('jamSelesai', '16:00');
        $this->get(route('aula.ajukan'))->assertOk()->assertSeeInOrder(['75+ orang', 'mulai Rp1.000.000/hari'])->assertDontSee('Rp2.500.000');

        // Harga dibaca dari Pengaturan, bukan tertulis di tampilan
        DB::table('settings')->insert([
            ['setting_key' => 'hall_price_min', 'value' => '1200000', 'type' => 'decimal', 'description' => 'Harga sewa aula terendah per hari'],
            ['setting_key' => 'hall_price_max', 'value' => '2000000', 'type' => 'decimal', 'description' => 'Harga sewa aula tertinggi per hari'],
        ]);
        Cache::forget('settings.all');
        $this->get(route('home'))->assertSee('Rp1.200.000')->assertDontSee('Rp1.000.000');
        $this->get(route('aula'))->assertSee('Rp1.200.000')->assertDontSee('Rp2.000.000');
        $this->get(route('aula.ajukan'))->assertSeeInOrder(['75+ orang', 'mulai Rp1.200.000/hari'])->assertDontSee('Rp2.000.000');

        // Manager melihat patokan tarif saat mengisi harga akhir
        $this->ajukan('2026-10-17', '08:00', '17:00');
        Livewire::actingAs($this->akun('manager'))->test(PemesananAula::class)
            ->call('open', HallBooking::sole()->id)->call('mulai', 'setuju')
            ->assertSee('Kisaran Rp1.200.000–Rp2.000.000 per hari × 1 hari');
    }

    public function test_A07_semua_foto_aula_tampil_di_galeri_dan_foto_pertama_di_beranda(): void
    {
        // Tanpa foto unggahan: gambar gedung, tanpa galeri
        $this->get(route('aula'))->assertOk()->assertDontSee('data-galeri-aula', false)->assertSee('ds/img/bangunan_depan.png');

        Storage::fake('public');
        $foto = ['aula/kelas.png', 'aula/teater.png', 'aula/meja_bundar.png'];
        foreach ($foto as $p) {
            Storage::disk('public')->put($p, 'isi');
        }
        $this->aula->update(['photos' => $foto]);

        $this->get(route('aula'))->assertOk()->assertSee('data-galeri-aula', false)
            ->assertSee('storage/aula/kelas.png')->assertSee('storage/aula/teater.png')->assertSee('storage/aula/meja_bundar.png')
            ->assertSee('Foto Aula Utama 3')->assertSee('Lihat 3 foto')->assertSee('data-lihat-foto-aula', false)->assertDontSee('data-otomatis', false);
        $this->get(route('home'))->assertSee('storage/aula/kelas.png')->assertDontSee('storage/aula/teater.png');
    }

    public function test_A10_label_placeholder_dan_pesan_validasi_formulir_aula(): void
    {
        $this->aula->update(['description' => 'Ruang serbaguna untuk rapat, seminar, dan acara keluarga di jantung Malili.']);

        $this->get(route('aula.ajukan'))->assertOk()
            ->assertSee('Isi data acara Anda. Tanggal langsung kami tahan setelah pengajuan terkirim.')
            ->assertSee('Ruang serbaguna untuk rapat, seminar, dan acara keluarga di jantung Malili.')
            ->assertSeeInOrder(['Jadwal acara', 'Tanggal mulai', 'Tanggal selesai', 'Sewa per hari, paling lama 7 hari.', 'Jam mulai acara', 'Jam selesai acara',
                'Untuk menyiapkan ruangan dan konsumsi.',
                'Tentang acara', 'Perkiraan peserta', 'orang', 'Nama atau jenis acara', 'Nama kegiatan di aula',
                'Kontak', 'Nama kontak', 'Nama yang akan kami hubungi', 'Nomor WhatsApp', '08xxxxxxxxxx',
                'Email', 'Untuk salinan konfirmasi', 'Instansi atau perusahaan', 'opsional', 'Isi bila acara atas nama instansi',
                'Catatan', 'Catatan tambahan', 'opsional', 'Kebutuhan tambahan untuk acara Anda',
                'Setelah pengajuan dikirim', 'Tanggal kami tahan', 'Begitu pengajuan terkirim.',
                'Manager menghubungi Anda', 'Lewat WhatsApp paling lambat 3×24 jam untuk menyepakati harga.',
                'Bayar uang muka 50%', 'Setelah disetujui. Belum ada pembayaran sekarang.',
                'Ajukan sewa aula', 'Ada pertanyaan?', 'Tanya lewat WhatsApp'])
            ->assertDontSee('Lebih dari satu hari')->assertDontSee('data-jam-cepat', false)->assertDontSee('(opsional)')
            ->assertDontSee('Perlu waktu untuk dekorasi')
            ->assertDontSee('Tanggal acara')->assertDontSee('Acara selesai di hari lain')->assertDontSee('Nama penanggung jawab')
            ->assertDontSee('Kebutuhan lain')->assertDontSee('Isi jadwal dan kebutuhan acara Anda');

        // Pesan validasi memakai nama isian yang sama dengan label
        Livewire::test(SewaAula::class)->set('jamMulai', '')->set('jamSelesai', '')->call('kirim')
            ->assertSee('Tanggal mulai wajib diisi.')->assertSee('Jam mulai wajib diisi.')->assertSee('Jam selesai wajib diisi.')
            ->assertSee('Perkiraan jumlah peserta wajib diisi.')->assertSee('Nama atau jenis acara wajib diisi.')
            ->assertSee('Nama kontak wajib diisi.')->assertSee('Nomor WhatsApp wajib diisi.');
        Livewire::test(SewaAula::class)->set('tanggal', '2026-10-17')->set('tanggalSelesai', '2026-10-16')->call('kirim')
            ->assertHasErrors(['tanggalSelesai'])->assertSee('Tanggal berakhir tidak boleh sebelum tanggal mulai.');
        $this->assertSame(0, HallBooking::count());
    }

    public function test_A11_halaman_laundry_tata_letak_baru_atas_dua_jalur_jenis_jam_tanya_jawab(): void
    {
        $halaman = $this->get(route('laundry'))->assertOk();
        $html = $halaman->getContent();

        // Bagian atas tanpa banner kepala halaman; fakta harga dari layanan dan minimal LaundryService::MIN_KG (dt sebelum dd)
        $halaman->assertDontSee('rgba(40,27,18,.55)', false)->assertSee('data-atas-laundry', false)
            ->assertSeeInOrder(['Laundry kiloan', 'Cucian bersih dan rapi,', 'besok sudah kembali.',
                'Cuci, kering, dan setrika. Tamu menginap cukup memesan dari kamar, dan tagihannya bisa digabung ke tagihan kamar. Tamu dari luar bisa mengantar cucian ke resepsionis.',
                'per kg', 'Rp15.000', 'minimal pesanan', '2 kg', 'ke kamar Anda', 'Ambil &amp; antar', 'Pesan laundry', 'Tanya lewat WhatsApp'], false)
            ->assertSee('https://wa.me/6282292224111?text=', false);

        // Nota perkiraan: kalkulator Alpine yang sama (1–15 kg kelipatan 0,5, ditagih = max(min, berat)), tanpa penggeser
        $halaman->assertSee('data-kalkulator-laundry', false)
            ->assertSeeInOrder(['Nota perkiraan', 'Geser jumlah kg untuk menghitung', 'Berat cucian', 'aria-label="Kurangi berat"', 'aria-label="Tambah berat"',
                '2 kg × Rp15.000', 'Rp30.000', 'Cuci + kering + setrika', 'Termasuk', 'Selesai', 'dalam 24 jam', 'Perkiraan', 'Rp30.000',
                'Berat minimal 2 kg. Cucian di bawah 2 kg tetap dihitung 2 kg. Total akhir mengikuti hasil timbang di wisma.', 'Pesan 2 kg'], false)
            ->assertSee('harga: 15000, min: 2, berat: 2', false)
            ->assertSee("x-text=\"kg(ditagih) + ' × ' + rp(harga)\"", false)
            ->assertSee('Math.min(15, Math.max(1, Math.round', false)
            ->assertSee('lg:-rotate-2', false)->assertDontSee('type="range"', false);

        // Cara pesan: dua jalur dari InfoLaundry, tombol tamu luar membuka formulir dengan jenis=luar
        $halaman->assertSee('data-cara-pesan', false)
            ->assertSeeInOrder(['Cara pesan', 'Pilih sesuai keadaan Anda',
                'Sedang menginap', 'Pesan dari kamar, tanpa repot', 'Pesan dan pilih kamar', 'Cucian diambil ke kamar', 'Diantar kembali',
                'Tagihkan ke kamar, atau bayar setelah ditimbang sebelum cucian dikerjakan.', 'Pesan dari kamar',
                'Tamu dari luar', 'Antar sendiri ke resepsionis', 'Pesan dengan nama dan WhatsApp', 'Ditimbang, lalu dibayar', 'Dikerjakan setelah dibayar', 'Ambil di resepsionis',
                'Bayar online lewat tautan, atau tunai/QRIS di resepsionis.', 'Pesan tamu luar']);
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('laundry.pesan'), '/').'"[^>]*data-tombol-jalur="menginap"/s', $html);
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('laundry.pesan', ['jenis' => 'luar']), '/').'"[^>]*data-tombol-jalur="luar"/s', $html);
        Livewire::withQueryParams(['jenis' => 'luar'])->test(PesanLaundry::class)->assertSet('jenis', 'luar');
        $this->assertFalse(defined(InfoLaundry::class.'::LANGKAH'));

        // Jenis cucian (chip), jam layanan (kartu clay), dan tanya jawab
        $halaman->assertSeeInOrder(['Yang kami terima', 'Diterima', 'Kaos dan kemeja', 'Handuk dan sarung pribadi',
            'Tidak diterima', 'Jas, blazer, dan dry clean', 'Selimut atau bed cover tebal', 'Ragu dengan pakaian Anda? Tanyakan dulu ke resepsionis.',
            'Jam layanan', 'Penerimaan cucian', 'Setiap hari', '07.00–18.00', 'Pengantaran ke kamar', '08.00–21.00', 'Semua jam dalam WITA.',
            'Tanya jawab', 'Masih ada pertanyaan?', 'Tanya lewat WhatsApp', 'Berapa lama cucian selesai?', 'Berapa lama cucian disimpan?', 'Apakah bisa layanan kilat?'])
            ->assertSee('data-tanya-laundry', false)->assertSee('aria-controls="jawab-laundry-1"', false)
            ->assertSee('Cucian kami kerjakan setelah tagihan dibayar, kecuali Anda menginap dan memilih menagihkannya ke kamar.')
            ->assertSee(InfoLaundry::BATAS_SIMPAN)
            ->assertDontSee('data-ajakan-laundry', false);

        // Dua tombol WhatsApp memakai logo hijau berisi (x-tamu.ikon whatsapp), bukan ds/icons/whatsapp.svg yang berwarna krem
        $isi = Str::before(Str::after($html, '<main'), '<footer');
        $this->assertStringNotContainsString('ds/icons/whatsapp.svg', $isi);
        $this->assertSame(2, substr_count($isi, 'fill="#25D366"'));
        $this->assertSame(2, preg_match_all('/fill="#25D366"[^>]*aria-hidden="true">\s*(?:\{\{--.*?--\}\}\s*)?<path[^>]*>\s*<\/svg>\s*Tanya lewat WhatsApp/s', $isi));
        $halaman->assertSee('Jas, blazer, dan dry clean')->assertDontSee('dicuci kering');
        // Nota perkiraan sedikit lebih turun di desktop, dengan jarak bawah sebelum Cara pesan
        $this->assertStringContainsString('lg:translate-y-24', $html);
        $this->assertStringContainsString('lg:pb-12" aria-labelledby="judul-laundry"', $html);

        // Semua tombol pesan menuju formulir laundry
        $this->assertGreaterThanOrEqual(3, substr_count($html, 'href="'.route('laundry.pesan').'"'));
    }

    public function test_A13_laundry_tanpa_harga_struk_tidak_tampil(): void
    {
        DB::table('services')->where('category', 'laundry')->update(['is_active' => 0]);
        $this->get(route('laundry'))->assertOk()->assertDontSee('data-kalkulator-laundry', false)->assertDontSee('Nota perkiraan')
            ->assertSee('Pilih sesuai keadaan Anda');
    }

    public function test_A14_halaman_aula_tata_letak_baru_tanpa_kepala_halaman(): void
    {
        Storage::fake('public');
        $foto = ['aula/a.png', 'aula/b.png', 'aula/c.png', 'aula/d.png', 'aula/e.png'];
        foreach ($foto as $p) {
            Storage::disk('public')->put($p, 'isi');
        }
        $this->aula->update(['photos' => $foto]);

        $html = $this->get(route('aula'))->assertOk()
            // Tanpa banner x-tamu.kepala-halaman
            ->assertDontSee('rgba(40,27,18,.55)', false)->assertSee('data-atas-aula', false)
            ->assertSeeInOrder(['data-galeri-aula', 'Lihat 5 foto', 'data-kapasitas-aula', '75+', 'orang',
                'Sewa aula · Malili', 'Ruang serbaguna,', 'siap untuk acara Anda.',
                'Rapat, pelatihan, syukuran, hingga acara keluarga di pusat kota Malili. Ajukan tanggal acara Anda, lalu staf kami akan menghubungi Anda.',
                'data-harga-aula', 'Mulai dari', 'Rp1.000.000', '/ hari', 'Harga disesuaikan dengan kebutuhan acara', 'Ajukan sewa',
                'Satu hari penuh', 'Tanpa uang muka saat mengajukan', 'Lunas paling lambat sehari sebelum acara', 'Ada pertanyaan? Tanya lewat WhatsApp'], false)
            // Pita fasilitas: empat termasuk, tanpa sel belum termasuk (keputusan pemilik)
            ->assertSeeInOrder(['data-termasuk-aula', 'Termasuk', 'AC', 'Termasuk', 'Sound system', 'Termasuk', 'Kursi dan meja',
                'Termasuk', 'Proyektor'], false)
            ->assertDontSee('data-belum-termasuk-aula', false)
            // Pita penutup
            ->assertSeeInOrder(['data-ajakan-aula', 'Sudah punya tanggal acara?', 'Ajukan sekarang. Staf kami akan segera menghubungi Anda.', 'Ajukan sewa', 'Tanya lewat WhatsApp'], false)
            ->getContent();
        $this->assertStringNotContainsString('Pengeras suara', $html);

        // Semua foto bisa dibuka di galeri layar penuh
        foreach ($foto as $i => $p) {
            $this->assertStringContainsString('Foto Aula Utama '.($i + 1), $html);
        }
        $this->assertSame(3, substr_count($html, 'href="'.route('aula.ajukan').'"')); // kartu harga + pita penutup + bilah bawah HP

        // Aula aktif kedua tampil sebagai kartu sederhana
        Hall::create(['name' => 'Ruang Rapat Kecil', 'capacity' => 20, 'description' => 'Ruang rapat', 'is_active' => true]);
        $this->get(route('aula'))->assertSee('data-aula-lain', false)->assertSeeInOrder(['data-aula-lain', 'Ruang Rapat Kecil', 'Hingga 20 orang', 'Ajukan sewa'], false);
    }

    /** Teks tamu yang terlihat (tanpa tag, skrip, dan gaya). */
    private function teksTerlihat(string $html): string
    {
        return html_entity_decode(strip_tags(preg_replace('#<(script|style|template)\b.*?</\1>#s', '', $html)));
    }

    public function test_A15_istilah_baku_laundry_dan_aula_tanpa_dp_dan_h_1(): void
    {
        foreach ([route('laundry'), route('laundry.pesan'), route('aula'), route('aula.ajukan')] as $url) {
            $teks = $this->teksTerlihat($this->get($url)->assertOk()->getContent());
            $this->assertDoesNotMatchRegularExpression('/\bDP\b/', $teks, $url);
            $this->assertDoesNotMatchRegularExpression('/\bH-1\b/', $teks, $url);
            $this->assertDoesNotMatchRegularExpression('/1\s*[×x]\s*24/', $teks, $url);
            $this->assertStringNotContainsString('tidak valid', $teks, $url);
        }
        // Aula: "uang muka" dan "sehari sebelum acara" di kartu harga
        $this->get(route('aula'))->assertSee('Tanpa uang muka saat mengajukan')->assertSee('Lunas paling lambat sehari sebelum acara');
        // Laundry: tagihan bisa digabung ke tagihan kamar, selesai dalam 24 jam
        $this->get(route('laundry'))->assertSee('bisa digabung ke tagihan kamar')->assertSee('Selesai dalam 24 jam setelah tagihan dibayar.');
        // Pesan galat formulir menjelaskan apa yang harus dilakukan
        Livewire::test(PesanLaundry::class)->set('jenis', 'luar')->set('nama', 'Budi Santoso')->set('hp', '12')->call('kirim')
            ->assertSee('Nomor WhatsApp belum benar. Gunakan format 08xxxxxxxxxx.');
        Livewire::test(SewaAula::class)->set('hp', '12')->call('kirim')->assertSee('Nomor WhatsApp belum benar. Gunakan format 08xxxxxxxxxx.');
    }

    public function test_A12_catat_pemesanan_dan_detail_aula_tampil_sebagai_halaman_bukan_modal(): void
    {
        $this->ajukan('2026-10-17', '18:00', '22:00');
        $b = HallBooking::sole();

        // Catat pemesanan: daftar disembunyikan, tanpa dialog, bisa dimuat ulang lewat ?catat=1
        $layar = Livewire::actingAs($this->akun('manager'))->test(PemesananAula::class)->assertSee($b->booking_code)
            ->call('bukaBaru')->assertSet('formBaru', true)
            ->assertSee('data-halaman-catat-aula', false)->assertSee('Kembali ke daftar pemesanan')
            ->assertDontSee('aria-modal', false)->assertDontSee('role="dialog"', false)->assertDontSee($b->booking_code);
        $layar->call('tutupBaru')->assertSet('formBaru', false)->assertSee($b->booking_code);
        Livewire::actingAs($this->akun('manager'))->withQueryParams(['catat' => '1'])->test(PemesananAula::class)
            ->assertSet('formBaru', true)->assertSet('baru.mulai', '08:00')->assertSee('data-halaman-catat-aula', false);
        // Tanpa hak mengelola, ?catat=1 diabaikan
        Livewire::actingAs($this->akun('fnb'))->withQueryParams(['catat' => '1'])->test(PemesananAula::class)
            ->assertSet('formBaru', false)->assertDontSee('data-halaman-catat-aula', false);

        // Simpan: kembali ke daftar tab Menunggu
        Livewire::actingAs($this->akun('manager'))->test(PemesananAula::class)->set('tab', 'riwayat')->call('bukaBaru')
            ->set('baru.nama', 'Budi Santoso')->set('baru.hp', '081277788899')->set('baru.tanggal', '2026-10-24')
            ->set('baru.peserta', '50')->set('baru.keperluan', 'Rapat warga')->call('simpanBaru')->assertHasNoErrors()
            ->assertSet('formBaru', false)->assertSet('tab', 'menunggu')->assertSee('Rapat warga');

        // Detail: halaman di tempat daftar, tanpa dialog
        Livewire::actingAs($this->akun('manager'))->test(PemesananAula::class)
            ->call('open', $b->id)->assertSee('data-halaman-detail-aula', false)->assertDontSee('aria-modal', false)
            ->assertSee('Setujui')->assertSee('data-batas-keputusan-aula', false)->assertDontSee('Catat pengajuan')
            ->call('close')->assertSet('selectedId', null)->assertSee('Catat pengajuan');
    }
}
