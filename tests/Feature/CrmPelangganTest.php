<?php

namespace Tests\Feature;

use App\Livewire\Staf\Pelanggan\DaftarPelanggan;
use App\Livewire\Staf\Pelanggan\Instansi;
use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Livewire\Staf\Reservasi\ReservasiLangsung;
use App\Livewire\Tamu\DaftarKamar;
use App\Livewire\Tamu\DetailKamar;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Service;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\PiutangService;
use App\Services\Laporan\LaporanHunian;
use App\Services\Laporan\LaporanPelanggan;
use App\Services\Laporan\LaporanPendapatan;
use App\Services\Laporan\PeringkatPelanggan;
use App\Services\Laporan\Periode;
use App\Services\Pelanggan\HitunganPelanggan;
use App\Services\Pelanggan\ProfilPelanggan;
use App\Services\Reservasi\CheckOutService;
use App\Services\Reservasi\ReservasiService;
use App\Support\MenuStaf;
use App\Support\Nomor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * CRM: kartu profil tamu (segmen, label kunjungan, terakhir menginap) dan kamar langganan, Daftar Pelanggan (orang dan
 * instansi dalam satu daftar, aturan hitung HitunganPelanggan), kartu profil instansi, tabel Kunjungan selesai di Laporan
 * Pelanggan (pengganti Riwayat Tamu), kartu Pesan lagi, dan hak akses.
 */
class CrmPelangganTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private int $n = 0;

    private Service $nasi;

    private Service $mie;

    private Service $laundry;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Carbon::setTestNow('2026-10-12 15:00:00');
        $this->withoutVite();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->nasi = Service::create(['code' => 'NG02', 'name' => 'Nasi Goreng Spesial', 'category' => 'fnb', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 35000, 'is_active' => true]);
        $this->mie = Service::create(['code' => 'MG01', 'name' => 'Mie Goreng', 'category' => 'fnb', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 30000, 'is_active' => true]);
        $this->laundry = Service::create(['code' => 'LDR01', 'name' => 'Laundry Kiloan', 'category' => 'laundry', 'department' => 'housekeeping', 'unit' => 'kg', 'price' => 15000, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /* ---------------- Bantuan ---------------- */

    private function pelanggan(string $nama, ?int $instansi = null): Customer
    {
        return Customer::create(['full_name' => $nama, 'phone' => '081322'.str_pad((string) ++$this->n, 2, '0', STR_PAD_LEFT).'4567', 'institution_id' => $instansi]);
    }

    /**
     * Reservasi dengan baris kamar [nomor, masuk, keluar, status baris?].
     *
     * @param  list<array{0: string, 1: string, 2: string, 3?: string}>  $baris
     */
    private function kunjungan(Customer $c, array $baris, string $status = 'checked_out', ?int $instansi = null): int
    {
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-C'.(++$this->n), 'customer_id' => $c->id, 'institution_id' => $instansi,
            'booking_channel' => $instansi ? 'online' : 'walk_in', 'status' => $status]);
        $bawaan = ['checked_out' => 'checked_out', 'checked_in' => 'checked_in'][$status] ?? 'booked';
        foreach ($baris as $b) {
            $room = $this->kamar($b[0]);
            DB::table('reservation_rooms')->insert(['reservation_id' => $rsv, 'room_type_id' => $room->room_type_id,
                'room_id' => ($b[3] ?? $bawaan) === 'booked' ? null : $room->id,
                'check_in_date' => $b[1], 'check_out_date' => $b[2], 'price_per_night' => 400000, 'status' => $b[3] ?? $bawaan]);
        }

        return $rsv;
    }

    private function barisKamar(int $rsv): int
    {
        return (int) DB::table('reservation_rooms')->where('reservation_id', $rsv)->where('status', '!=', 'moved')->value('id');
    }

    private function pesan(Customer $c, ?int $barisKamar, Service $s, float $jumlah, string $status = 'delivered'): void
    {
        $o = DB::table('service_orders')->insertGetId(['order_code' => 'ORD-C'.(++$this->n), 'order_type' => $barisKamar ? 'in_house' : 'outside_guest',
            'customer_id' => $c->id, 'reservation_room_id' => $barisKamar, 'serving_type' => 'room_service', 'payment_mode' => 'charge_to_room',
            'order_date' => '2026-09-01 12:00:00', 'status' => $status]);
        DB::table('service_order_items')->insert(['service_order_id' => $o, 'service_id' => $s->id, 'quantity' => $jumlah,
            'unit_price' => $s->price, 'subtotal' => $jumlah * (float) $s->price]);
    }

    private function nota(Customer $c, float $total, ?int $instansi = null, string $status = 'paid', string $termin = 'immediate'): Invoice
    {
        return Invoice::create(['invoice_number' => Nomor::nota(), 'invoice_type' => 'service', 'customer_id' => $c->id, 'institution_id' => $instansi,
            'payment_term' => $termin, 'issue_date' => '2026-09-10', 'subtotal' => $total, 'total_amount' => $total, 'status' => $status]);
    }

    private function bayar(Invoice $n, float $jumlah, string $jenis = 'payment', string $status = 'success'): void
    {
        Payment::create(['payment_code' => 'PAY-C'.(++$this->n), 'invoice_id' => $n->id, 'transaction_type' => $jenis, 'payment_purpose' => 'service',
            'amount' => $jumlah, 'method' => 'cash', 'channel' => 'manual', 'status' => $status, 'paid_at' => $status === 'success' ? '2026-09-10 10:00:00' : null]);
    }

    private function profil(Customer $c): array
    {
        ProfilPelanggan::lupakan($c->id);

        return app(ProfilPelanggan::class)->untuk($c);
    }

    /* ---------------- 1. Segmen ---------------- */

    public function test_CRM01_segmen_mengikuti_segmen_pelanggan_dan_sama_dengan_laporan(): void
    {
        $vale = Institution::create(['name' => 'PT Vale Indonesia', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $andi = $this->pelanggan('Andi Pratama');
        $this->kunjungan($andi, [['201', '2026-10-01', '2026-10-03']], instansi: $vale->id);
        $this->kunjungan($andi, [['101', '2026-10-05', '2026-10-06']]);
        $budi = $this->pelanggan('Budi Hartawan');
        $this->kunjungan($budi, [['102', '2026-10-02', '2026-10-04']]);
        $narahubung = $this->pelanggan('Citra Narahubung', $vale->id);

        $this->assertSame('Instansi (1 kunjungan instansi, 1 kunjungan pribadi)', $this->profil($andi)['segmen']['rincian']);
        $this->assertFalse($this->profil($budi)['segmen']['b2b']);
        $this->assertTrue($this->profil($narahubung)['segmen']['b2b']);

        // Porsi malam B2B/B2C di tabel Kunjungan selesai sama dengan Laporan Pelanggan untuk data yang sama
        $p = Periode::buat('rentang', '2026-10-01', '2026-10-11');
        $laporan = app(LaporanPelanggan::class)->segmen(app(LaporanPendapatan::class)->potongan($p), app(LaporanHunian::class)->malamTerisi($p));
        $kunjungan = LaporanPelanggan::kunjunganSelesai($p->mulai, $p->akhir);
        $riwayat = [(int) $kunjungan->where('b2b', 1)->sum('malam'), (int) $kunjungan->where('b2b', 0)->sum('malam')];
        $this->assertSame([2, 3], $riwayat);
        $this->assertSame([$laporan['b2b']['malam'], $laporan['b2c']['malam']], $riwayat);

        // Daftar Pelanggan: saringan Instansi hanya baris instansi, Perorangan hanya baris orang (termasuk PIC); detail orang
        // berlencana Perorangan tanpa rincian kunjungan instansi
        $t = Livewire::actingAs($this->akun('manager'))->test(DaftarPelanggan::class)->call('pilihSegmen', 'instansi')
            ->assertSee('PT Vale Indonesia')->assertDontSee('Andi Pratama')->assertDontSee('Budi Hartawan');
        $t->call('pilihSegmen', 'perorangan')->assertSee('Andi Pratama')->assertSee('Citra Narahubung')->assertSee('Budi Hartawan')->assertDontSee('PT Vale Indonesia')
            ->call('open', $andi->id)->assertSeeHtml('data-segmen>Perorangan</span>')->assertDontSee('kunjungan instansi');
    }

    /* ---------------- 2. Profil sederhana dan riwayat menginap ---------------- */

    public function test_CRM02_profil_hanya_segmen_label_kunjungan_dan_terakhir_menginap(): void
    {
        $rudi = $this->pelanggan('Rudi Tandiarrang');
        foreach (['2026-08-01', '2026-08-08', '2026-08-15', '2026-08-22'] as $m) {
            $this->kunjungan($rudi, [['205', $m, CarbonImmutable::parse($m)->addDays(2)->toDateString()]]);
        }
        // Pindah kamar dalam satu kunjungan tetap satu kunjungan
        $this->kunjungan($rudi, [['205', '2026-08-29', '2026-08-30', 'moved'], ['104', '2026-08-30', '2026-08-31', 'checked_out']]);
        $k = $this->kunjungan($rudi, [['102', '2026-09-05', '2026-09-06']]);
        DB::table('reservations')->where('id', $k)->update(['special_request' => 'Kamar dekat tangga']);
        $this->pesan($rudi, $this->barisKamar($k), $this->nasi, 2);
        $this->pesan($rudi, $this->barisKamar($k), $this->laundry, 3);

        $p = $this->profil($rudi);
        // Segmen, kunjungan, dan kamar langganan (paling sering ditempati); tanpa menu, laundry, permintaan, rata-rata, dan tipe tersering
        $this->assertSame(['segmen', 'kunjungan', 'kamar'], array_keys($p));
        $this->assertSame(['jumlah' => 6, 'terakhir' => '2026-09-06', 'pribadi' => 6, 'rombongan' => 0, 'terakhir_pribadi' => '2026-09-06'], $p['kunjungan']);
        // 205 di 5 reservasi (termasuk kamar lama yang dipindah), 102 hanya sekali walaupun paling akhir
        $this->assertSame(['205', 5], [$p['kamar']['nomor'], $p['kamar']['jumlah']]);
        $this->assertSame(['Perorangan', 'Perorangan'], [$p['segmen']['label'], $p['segmen']['rincian']]);
        $this->assertSame('Kunjungan ke-7', ProfilPelanggan::labelBerikutnya($p));

        // Kartu profil di Detail reservasi: segmen, label, terakhir menginap, tautan Lihat profil
        $wati = $this->pelanggan('Wati Lestari');
        $rsv = $this->kunjungan($wati, [['205', '2026-09-20', '2026-09-22']]);
        Livewire::actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => DB::table('reservations')->where('id', $rsv)->value('reservation_code')])
            ->assertSeeHtml('data-kartu-profil')->assertSeeHtml('data-segmen>Perorangan</span>')->assertSee('Tamu baru')
            ->assertSee('terakhir menginap 22 Sep 2026')->assertSeeHtml('data-lihat-profil')
            ->assertDontSee('kunjungan selesai')->assertDontSee('pertama')->assertDontSee('Kebiasaan:');

        // Kartu profil di Reservasi Langsung (pelanggan lama ditemukan dari nomor HP)
        Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)->set('hp', $rudi->phone)
            ->assertSee('Tamu lama ditemukan: '.$rudi->full_name)->assertSeeHtml('data-kartu-profil')->assertSee('Kunjungan ke-7')
            ->assertSee('terakhir menginap 6 Sep 2026')
            ->assertDontSee('Kebiasaan:')->assertDontSee('Permintaan terakhir')->assertDontSee('Kamar dekat tangga')->assertDontSee('Menu favorit');

        // Kartu tanpa menu, laundry, dan permintaan khusus
        $html = view('livewire.staf.partials.kartu-profil-pelanggan', ['profil' => $p, 'label' => 'Kunjungan ke-7'])->render();
        foreach (['Nasi Goreng', 'laundry', 'Kamar dekat tangga', 'data-kebiasaan', 'data-permintaan-terakhir'] as $tidak) {
            $this->assertStringNotContainsString($tidak, $html);
        }
        $this->assertStringContainsString('belum pernah menginap', view('livewire.staf.partials.kartu-profil-pelanggan',
            ['profil' => $this->profil($this->pelanggan('Tamu Pertama')), 'label' => 'Tamu baru'])->render());
    }

    public function test_CRM03_detail_pelanggan_menampilkan_riwayat_menginap_terbaru_dulu(): void
    {
        $lukas = $this->pelanggan('Lukas Wibowo');
        $lama = $this->kunjungan($lukas, [['101', '2026-08-01', '2026-08-03']]);
        $baru = $this->kunjungan($lukas, [['205', '2026-09-10', '2026-09-13']]);
        $mendatang = $this->kunjungan($lukas, [['102', '2026-10-20', '2026-10-21', 'booked']], 'confirmed');
        $this->pesan($lukas, $this->barisKamar($lama), $this->nasi, 3);
        $kode = fn (int $id) => DB::table('reservations')->where('id', $id)->value('reservation_code');

        $html = Livewire::actingAs($this->akun('manager'))->test(DaftarPelanggan::class)->call('open', $lukas->id)
            ->assertSee('Riwayat menginap pribadi')->assertSeeHtml('data-riwayat-menginap')
            ->assertSeeHtml('data-segmen>Perorangan</span>')->assertSee('Kamar langganan')
            // Ringkasan Kunjungan / Malam / Terakhir / Belanja (belanja hanya Manager)
            ->assertViewHas('ringkasan', fn ($r) => [$r['kunjungan'], $r['malam'], $r['terakhir']] === [2, 5, '2026-09-13'])
            ->assertSee('Belanja')->assertSee('13 Sep 2026')
            // Ringkasan olahan dihapus
            ->assertDontSee('Rata-rata')->assertDontSee('Rekomendasi')->assertDontSee('Sering dipakai')->assertDontSee('Tawaran baru')
            ->assertDontSee('Nasi Goreng Spesial')->assertDontSee('Total belanja pribadi')->assertDontSee('Pola kebiasaan')->html();

        // Kolom tabel, lalu baris terbaru di atas: reservasi mendatang, 10–13 Sep (205 Deluxe, 3 malam), 1–3 Agt (101 Standard)
        $this->assertMatchesRegularExpression('#Kode reservasi</th>.*Tanggal</th>.*Kamar / tipe</th>.*Malam</th>.*Total</th>.*Status</th>#s', $html);
        // Kamar langganan (205 · Deluxe Room) tampil di atas; urutan diperiksa di tabel riwayat saja
        $html = Str::after($html, 'data-riwayat-menginap');
        $urutan = array_map(fn ($t) => strpos($html, $t), [$kode($mendatang), '20 Okt 2026', $kode($baru), '10 Sep 2026 – 13 Sep 2026', '205 · Deluxe Room',
            $kode($lama), '1 Agt 2026 – 3 Agt 2026', '101 · Standard Room']);
        $this->assertNotContains(false, $urutan);
        $this->assertSame($urutan, collect($urutan)->sort()->values()->all());
    }

    /* ---------------- 4. Total belanja ---------------- */

    public function test_CRM04_total_belanja_mengurangi_refund_mengabaikan_nota_batal_dan_nota_instansi(): void
    {
        $yohana = $this->pelanggan('Yohana Palullungan');
        $n = $this->nota($yohana, 500000);
        $this->bayar($n, 500000);
        $this->bayar($n, 100000, 'refund');
        $this->bayar($n, 50000, 'refund', 'pending');
        $batal = $this->nota($yohana, 200000, status: 'cancelled');
        $this->bayar($batal, 200000);
        $belanja = fn (Customer $c) => HitunganPelanggan::ringkasOrang($c->id)['belanja'];
        $this->assertSame(400000.0, $belanja($yohana));

        // PIC: nota instansi lunas tidak dihitung, hanya pesanan makanan pribadinya
        $pln = Institution::create(['name' => 'PT PLN UP3 Palopo', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $fajar = $this->pelanggan('Fajar Nugroho', $pln->id);
        $this->bayar($this->nota($fajar, 1000000, $pln->id), 1000000);
        $this->bayar($this->nota($fajar, 75000), 75000);
        $this->assertSame(75000.0, $belanja($fajar));

        Livewire::actingAs($this->akun('manager'))->test(DaftarPelanggan::class)->set('cari', 'Fajar')
            ->assertSee('Rp75.000')->assertDontSee('Rp1.075.000');
        // Nota instansi masuk ke baris instansinya
        $this->assertSame(1000000.0, HitunganPelanggan::ringkasInstansi($pln->id)['belanja']);
    }

    /* ---------------- 6. Instansi ---------------- */

    public function test_CRM06_instansi_validasi_skema_pendapatan_piutang_dan_narahubung(): void
    {
        $t = Livewire::actingAs($this->akun('manager'))->test(Instansi::class)->call('mulaiTambah')
            ->set('nama', 'Dinas Kesehatan Luwu Timur')->set('skema', 'monthly_fixed_date')->set('tanggalTagih', '')
            ->call('simpan')->assertHasErrors(['tanggalTagih']);
        $t->set('skema', 'due_after_checkout')->set('jatuhTempo', '')->call('simpan')->assertHasErrors(['jatuhTempo']);
        $t->set('jatuhTempo', '400')->call('simpan')->assertHasErrors(['jatuhTempo']);
        $t->set('skema', 'monthly_fixed_date')->set('tanggalTagih', '25')->set('jatuhTempo', '')->call('simpan')->assertHasNoErrors();
        $dinkes = Institution::where('name', 'Dinas Kesehatan Luwu Timur')->firstOrFail();
        $this->assertSame([25, null], [$dinkes->billing_day, $dinkes->due_days]);

        // Pendapatan dari PeringkatPelanggan, piutang dari PiutangService
        $vale = Institution::create(['name' => 'PT Vale Indonesia', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $pic = $this->pelanggan('Hendra Saputra', $vale->id);
        $rina = $this->pelanggan('Rina Maharani', $vale->id);
        $vale->update(['primary_contact_id' => $pic->id]);
        $n = Invoice::create(['invoice_number' => Nomor::nota(), 'invoice_type' => 'stay', 'customer_id' => $pic->id, 'institution_id' => $vale->id,
            'payment_term' => 'credit', 'issue_date' => '2026-09-03', 'due_date' => '2026-09-17', 'status' => 'issued', 'paid_amount' => 300000]);
        $n->items()->create(['item_type' => 'room', 'description' => 'Kamar 201, 2 malam', 'service_date' => '2026-09-01', 'quantity' => 2, 'unit_price' => 400000, 'subtotal' => 800000]);
        app(NotaService::class)->hitungUlang($n);

        $l = Livewire::actingAs($this->akun('manager'))->test(Instansi::class)->assertSee('Pendapatan, 12 bulan terakhir');
        $baris = $l->viewData('daftar')->firstWhere('instansi.id', $vale->id);
        $peringkat = app(PeringkatPelanggan::class)->instansi($l->instance()->periodeTerpilih(), PHP_INT_MAX)->firstWhere('id', $vale->id);
        $this->assertSame(800000.0, $baris['pendapatan']);
        $this->assertSame($peringkat['pendapatan'], $baris['pendapatan']);
        $this->assertSame(500000.0, $baris['piutang']);
        $this->assertSame(app(PiutangService::class)->perInstansi()->firstWhere('instansi.id', $vale->id)['sisa'], $baris['piutang']);

        // Narahubung utama tidak bisa dinonaktifkan sebelum ada penggantinya
        $l->call('open', $vale->id)->call('nonaktifkan', $pic->id)->assertHasErrors(['narahubung']);
        $this->assertTrue($pic->fresh()->is_active);
        $l->call('jadikanUtama', $rina->id)->call('nonaktifkan', $pic->id)->assertHasNoErrors();
        $this->assertSame([$rina->id, false], [$vale->fresh()->primary_contact_id, $pic->fresh()->is_active]);
        $l->call('jadikanUtama', $pic->id)->assertHasErrors(['narahubung']);
        $l->call('aktifkan', $pic->id);
        $this->assertTrue($pic->fresh()->is_active);

        // Tambah narahubung: buat baru, atau tautkan pelanggan lama; narahubung instansi lain ditolak
        $l->call('mulaiNarahubung')->set('hpNarahubung', '081377884455')->set('namaNarahubung', 'Yusuf Pagiling')->call('simpanNarahubung')->assertHasNoErrors();
        $this->assertSame($vale->id, Customer::where('phone', '081377884455')->value('institution_id'));
        $lepas = $this->pelanggan('Daniel Sampe');
        $l->call('mulaiNarahubung')->set('hpNarahubung', $lepas->phone)->call('simpanNarahubung')->assertHasNoErrors();
        $this->assertSame($vale->id, $lepas->fresh()->institution_id);
        $orangDinkes = $this->pelanggan('Agus Dinkes', $dinkes->id);
        $l->call('mulaiNarahubung')->set('hpNarahubung', $orangDinkes->phone)->call('simpanNarahubung');
        $this->assertSame('Sudah menjadi narahubung Dinas Kesehatan Luwu Timur.', $l->errors()->first('hpNarahubung'));
        $this->assertSame($dinkes->id, $orangDinkes->fresh()->institution_id);
    }

    /* ---------------- 7. HP dobel ---------------- */

    public function test_CRM07_hp_dobel_ditolak_dengan_nama_pemiliknya(): void
    {
        $andi = $this->pelanggan('Andi Pratama');
        $budi = $this->pelanggan('Budi Hartawan');
        $hapus = $this->pelanggan('Cahyo Terhapus');
        $hapus->delete();

        $t = Livewire::actingAs($this->akun('fo'))->test(DaftarPelanggan::class)->call('open', $budi->id)->call('mulaiUbah')
            ->set('hp', $andi->phone)->call('simpanUbah');
        $this->assertSame('Nomor ini sudah dipakai pelanggan Andi Pratama', $t->errors()->first('hp'));
        $t->set('hp', $hapus->phone)->call('simpanUbah');
        $this->assertSame('Nomor ini dipakai pelanggan yang sudah dihapus (Cahyo Terhapus)', $t->errors()->first('hp'));

        $t->set('hp', '0813 9988 7766')->set('email', 'budi@contoh.id')->call('simpanUbah')->assertHasNoErrors();
        $this->assertSame(['081399887766', 'budi@contoh.id'], [$budi->fresh()->phone, $budi->fresh()->email]);
    }

    /* ---------------- 8. Hak akses ---------------- */

    public function test_CRM08_hak_akses_pelanggan_instansi_dan_riwayat(): void
    {
        $c = $this->pelanggan('Andi Pratama');
        $this->bayar($this->nota($c, 250000), 250000);

        $this->actingAs($this->akun('fo'))->get(route('staf.pelanggan'))->assertOk()->assertSee('Andi Pratama')
            ->assertDontSee('Total belanja')->assertDontSee('Rp250.000');
        $this->actingAs($this->akun('manager'))->get(route('staf.pelanggan'))->assertOk()->assertSee('Total belanja')->assertSee('Rp250.000');
        Livewire::actingAs($this->akun('fo'))->test(DaftarPelanggan::class)->call('open', $c->id)->assertDontSee('Total belanja pribadi');

        $this->actingAs($this->akun('manager'))->get(route('staf.pelanggan.instansi'))->assertOk();
        $this->actingAs($this->akun('fo'))->get(route('staf.pelanggan.instansi'))->assertForbidden();
        foreach (['hk', 'fnb'] as $peran) {
            foreach (['staf.pelanggan', 'staf.pelanggan.instansi'] as $route) {
                $this->actingAs($this->akun($peran))->get(route($route))->assertForbidden();
            }
        }
    }

    /* ---------------- 9. Riwayat Tamu pindah ke Laporan Pelanggan (tabel Kunjungan selesai) ---------------- */

    public function test_CRM09_riwayat_tamu_dihapus_tabel_kunjungan_selesai_di_laporan_pelanggan_dan_csv(): void
    {
        $vale = Institution::create(['name' => 'PT Vale Indonesia', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $dewi = $this->kunjungan($this->pelanggan('Dewi Instansi'), [['201', '2026-10-01', '2026-10-03']], instansi: $vale->id);
        $eko = $this->pelanggan('Eko Perorangan');
        $k = $this->kunjungan($eko, [['101', '2026-10-02', '2026-10-05']]);
        $this->pesan($eko, $this->barisKamar($k), $this->nasi, 1);
        $this->bayar($n = $this->nota($eko, 250000), 250000);
        DB::table('invoices')->where('id', $n->id)->update(['reservation_id' => $k]);
        $this->kunjungan($this->pelanggan('Fani Lama'), [['102', '2026-06-01', '2026-06-02']]);
        $this->kunjungan($this->pelanggan('Gita Menginap'), [['103', '2026-10-04', '2026-10-06']], 'checked_in');

        // Halaman dan menu Riwayat Tamu tidak ada lagi
        $this->assertFalse(Route::has('staf.pelanggan.riwayat'));
        $this->actingAs($this->akun('manager'))->get('/staf/pelanggan/riwayat-tamu')->assertNotFound();
        $this->assertStringNotContainsString('Riwayat Tamu', json_encode(MenuStaf::untuk($this->akun('manager'))));

        // Laporan Pelanggan: tabel Kunjungan selesai sesuai periode (tanggal masuk), baris dan total; tetap 4 kartu ringkasan
        $p = Periode::buat('rentang', '2026-10-01', '2026-10-11');
        $d = app(LaporanPelanggan::class)->dokumen($p);
        $this->assertCount(4, $d['ringkasan']);
        $t = collect($d['tabel'])->firstWhere('judul', 'Kunjungan selesai');
        $this->assertSame(['Tanggal', 'Pelanggan', 'Segmen', 'Instansi', 'Kamar', 'Malam', 'Total nota', 'Layanan'], array_column($t['kolom'], 0));
        $this->assertSame([['2–5 Okt 2026', 'Eko Perorangan', 'B2C', '', '101', 3, 250000.0, 'Makanan'], ['1–3 Okt 2026', 'Dewi Instansi', 'B2B', 'PT Vale Indonesia', '201', 2, 0.0, '']], $t['baris']);
        $this->assertSame(['Total (2 kunjungan)', '', '', '', '', 5, 250000.0, ''], $t['total']);
        // Sama dengan query Riwayat Tamu lama: hanya checked_out, tanggal masuk dalam periode
        $this->assertSame([$k, $dewi], LaporanPelanggan::kunjunganSelesai($p->mulai, $p->akhir)->pluck('id')->map(fn ($x) => (int) $x)->all());

        $q = ['periode' => 'rentang', 'dari' => '2026-10-01', 'sampai' => '2026-10-11'];
        $this->actingAs($this->akun('manager'))->get(route('staf.laporan.pelanggan', $q))->assertOk()
            ->assertSeeInOrder(['Kunjungan selesai', 'Eko Perorangan', 'Dewi Instansi'])->assertDontSee('Fani Lama');
        $csv = $this->actingAs($this->akun('manager'))->get(route('staf.laporan.pelanggan', [...$q, 'format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("\"Kunjungan selesai\"\n", $csv);
        $this->assertStringContainsString('Tanggal;Pelanggan;Segmen;Instansi;Kamar;Malam;"Total nota";Layanan', $csv);
        $this->assertStringContainsString('"2–5 Okt 2026";"Eko Perorangan";B2C;;101;3;250000;Makanan', $csv);
        $this->assertStringNotContainsString('Fani Lama', $csv);
    }

    /* ---------------- 11–14. Kunjungan pribadi dan pola rombongan ---------------- */

    /** @return list<array{0: string, 1: string, 2: string}> */
    private function rombongan(array $kamar, string $masuk, string $keluar): array
    {
        return array_map(fn ($k) => [(string) $k, $masuk, $keluar], $kamar);
    }

    public function test_CRM11_kunjungan_rombongan_dipisah_dari_kunjungan_pribadi_pic(): void
    {
        $pln = Institution::create(['name' => 'PT PLN UP3 Palopo', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $teh = Service::create(['code' => 'TM01', 'name' => 'Teh Manis', 'category' => 'fnb', 'department' => 'fnb', 'unit' => 'gelas', 'price' => 8000, 'is_active' => true]);
        $fajar = $this->pelanggan('Fajar Nugroho', $pln->id);
        foreach ([['2026-08-01', '2026-08-03', range(101, 110)], ['2026-09-01', '2026-09-03', range(111, 116) + [6 => 201, 7 => 202, 8 => 204, 9 => 206]]] as [$m, $k, $kamar]) {
            $rsv = $this->kunjungan($fajar, $this->rombongan($kamar, $m, $k), instansi: $pln->id);
            $baris = DB::table('reservation_rooms')->where('reservation_id', $rsv)->pluck('id');
            for ($x = 0; $x < 15; $x++) {
                $this->pesan($fajar, $baris[$x % 10], $this->nasi, 1);
            }
        }
        // Kunjungan pribadi: satu kamar atas nama instansi (dinas sendiri) dan satu kamar perorangan
        $dinas = $this->kunjungan($fajar, [['207', '2026-09-20', '2026-09-21']], instansi: $pln->id);
        $liburan = $this->kunjungan($fajar, [['111', '2026-10-01', '2026-10-02']]);
        $this->pesan($fajar, $this->barisKamar($dinas), $teh, 1);
        $this->pesan($fajar, $this->barisKamar($liburan), $teh, 2);

        $p = $this->profil($fajar);
        $this->assertSame([4, 2, 2], [$p['kunjungan']['jumlah'], $p['kunjungan']['pribadi'], $p['kunjungan']['rombongan']]);
        $this->assertSame('Kunjungan ke-3 (pribadi)', ProfilPelanggan::labelBerikutnya($p));

        // Daftar Pelanggan: baris Fajar hanya reservasi pribadi (B2C); rombongan dan dinas atas nama PLN ke baris instansi
        Livewire::actingAs($this->akun('manager'))->test(DaftarPelanggan::class)
            ->assertViewHas('daftar', fn ($d) => (int) collect($d->items())->first(fn ($x) => $x->jenis === 'orang' && (int) $x->id === $fajar->id)->kunjungan === 1
                && (int) collect($d->items())->first(fn ($x) => $x->jenis === 'instansi' && (int) $x->id === $pln->id)->kunjungan === 3)
            ->call('open', $fajar->id)->assertSee(DB::table('reservations')->where('id', $liburan)->value('reservation_code'))
            ->assertDontSee(DB::table('reservations')->where('id', $dinas)->value('reservation_code'))->assertDontSee('Menu favorit');
    }

    public function test_CRM12_pic_yang_hanya_datang_bersama_rombongan_tampil_tamu_baru_pribadi(): void
    {
        $pln = Institution::create(['name' => 'PT PLN UP3 Palopo', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $fajar = $this->pelanggan('Fajar Nugroho', $pln->id);
        $this->kunjungan($fajar, $this->rombongan(['101', '102', '104'], '2026-08-01', '2026-08-03'), instansi: $pln->id);
        $this->kunjungan($fajar, $this->rombongan(['101', '102', '104'], '2026-09-01', '2026-09-03'), instansi: $pln->id);

        $p = $this->profil($fajar);
        $this->assertSame([2, 0], [$p['kunjungan']['jumlah'], $p['kunjungan']['pribadi']]);
        $this->assertSame('Tamu baru (pribadi)', ProfilPelanggan::labelBerikutnya($p));

        Livewire::actingAs($this->akun('fo'))->test(ReservasiLangsung::class)->set('hp', $fajar->phone)
            ->assertSee('Tamu lama ditemukan: '.$fajar->full_name)->assertSee('Tamu baru (pribadi)')->assertDontSee('Sering dipakai');
    }

    public function test_CRM13_kartu_profil_instansi_status_dan_kunjungan_tanpa_pola_dan_harga_terakhir(): void
    {
        $vale = Institution::create(['name' => 'PT Vale Indonesia', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $pic = $this->pelanggan('Hendra Saputra', $vale->id);
        $dedi = $this->pelanggan('Dedi Saputra', $vale->id);
        $this->kunjungan($pic, $this->rombongan(range(101, 110), '2026-03-02', '2026-03-04'), instansi: $vale->id);
        $this->kunjungan($dedi, $this->rombongan(range(111, 116), '2025-09-01', '2025-09-04'), instansi: $vale->id);
        $this->kunjungan($pic, [['201', '2025-03-10', '2025-03-11']], instansi: $vale->id);
        // Belum selesai (dikonfirmasi) dan menginap pribadi PIC: bukan kunjungan instansi
        $akhir = $this->kunjungan($pic, $this->rombongan(['101', '102'], '2026-12-10', '2026-12-12'), 'confirmed', $vale->id);
        $this->kunjungan($pic, [['205', '2026-05-01', '2026-05-03']]);

        // Kunjungan instansi dari PIC mana pun; tanpa rata-rata, tipe, menu, laundry, dan harga terakhir
        $profil = app(ProfilPelanggan::class)->untukInstansi($vale);
        $this->assertSame(['kunjungan', 'malam', 'terakhir', 'belanja'], array_keys($profil));
        $this->assertSame([3, '2026-03-04'], [$profil['kunjungan'], $profil['terakhir']]);

        $kartu = fn () => view('livewire.staf.partials.kartu-profil-instansi', ['instansi' => $vale->fresh(), 'profil' => $profil])->render();
        $html = $kartu();
        // Sudah pernah reservasi disetujui, belum diverifikasi: Belum terverifikasi
        $this->assertStringContainsString('data-status-instansi="belum">Belum terverifikasi', $html);
        $this->assertStringContainsString('3 kali · terakhir 4 Mar 2026', $html);
        foreach (['Harga terakhir', 'Rata-rata', 'Tipe tersering', 'Menu terbanyak', 'laundry', 'Pola rombongan'] as $tidak) {
            $this->assertStringNotContainsString($tidak, $html);
        }
        $vale->update(['verified_at' => now()]);
        $this->assertStringContainsString('data-status-instansi="terverifikasi">Terverifikasi', $kartu());

        // Detail Instansi: kartu profil, ringkasan, dan riwayat reservasi instansi dengan "Dipesan oleh"
        Livewire::actingAs($this->akun('manager'))->test(Instansi::class)->call('open', $vale->id)->assertSet('buka', $vale->id)
            ->assertSeeHtml('data-profil-instansi')->assertSeeHtml('data-ringkasan-instansi')->assertSee('Dipesan oleh')
            ->assertSeeHtml('data-dipesan-oleh>Dedi Saputra</td>')->assertSee(DB::table('reservations')->where('id', $akhir)->value('reservation_code'))
            ->assertDontSee('Pola rombongan')->assertDontSee('Harga terakhir');

        // Pengajuan Instansi (Setujui) dan Detail reservasi rombongan: kartu profil instansi dengan tautan ke detail instansi
        ProfilPelanggan::lupakan($pic->id, $vale->id);
        $r = app(ReservasiService::class)->ajukanInstansi($pic, $vale, CarbonImmutable::parse('2026-10-20'), CarbonImmutable::parse('2026-10-22'), 5, 'Pelatihan K3', null);
        $tautan = route('staf.pelanggan.instansi', ['buka' => $vale->id]);
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)->call('open', $r->id, 'setuju')
            ->assertSeeHtml('data-profil-instansi')->assertSee('3 kali · terakhir 4 Mar 2026')->assertSeeHtml('href="'.$tautan.'"')
            ->assertDontSee('Pola rombongan')->assertDontSeeHtml('data-pakai-harga-terakhir');
        $this->assertFalse(method_exists(PengajuanInstansi::class, 'pakaiHargaTerakhir'));
        Livewire::actingAs($this->akun('manager'))->test(DetailReservasi::class, ['kode' => DB::table('reservations')->where('id', $akhir)->value('reservation_code')])
            ->assertSeeHtml('data-profil-instansi')->assertSee('Lihat instansi');

        // Dibuka langsung dari alamat (?buka=), misalnya dari Daftar Pelanggan
        $this->actingAs($this->akun('manager'))->get($tautan)->assertOk()->assertSee('Riwayat reservasi instansi');
    }

    public function test_CRM14_reservasi_instansi_satu_kamar_adalah_kunjungan_pribadi_pic(): void
    {
        $vale = Institution::create(['name' => 'PT Vale Indonesia', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $pic = $this->pelanggan('Hendra Saputra', $vale->id);
        $this->kunjungan($pic, [['205', '2026-08-01', '2026-08-04']], instansi: $vale->id);
        $this->kunjungan($pic, [['205', '2026-09-01', '2026-09-04']], instansi: $vale->id);
        $this->kunjungan($pic, $this->rombongan(['101', '102'], '2026-09-10', '2026-09-12'), instansi: $vale->id);

        $p = $this->profil($pic);
        $this->assertSame([3, 2, 1], [$p['kunjungan']['jumlah'], $p['kunjungan']['pribadi'], $p['kunjungan']['rombongan']]);
        $this->assertSame('Kunjungan ke-3 (pribadi)', ProfilPelanggan::labelBerikutnya($p));
    }

    /* ---------------- 10. Cache profil ---------------- */

    public function test_CRM10_cache_profil_dihapus_setelah_check_out(): void
    {
        $i = Institution::create(['name' => 'PT PLN UP3 Palopo', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $pic = $this->pelanggan('Fajar Nugroho', $i->id);
        $this->kunjungan($pic, [['107', '2026-08-01', '2026-08-03']]);
        $this->assertSame(1, $this->profil($pic)['kunjungan']['jumlah']);

        Carbon::setTestNow('2026-10-12 15:00:00');
        $layanan = app(ReservasiService::class);
        $r = $layanan->ajukanInstansi($pic, $i, CarbonImmutable::parse('2026-10-12'), CarbonImmutable::parse('2026-10-14'), 1, 'Pemeliharaan jaringan', null);
        // Skema kredit bawaan instansi: instansi terverifikasi dan pengajuan bersurat (Institution::bolehKredit)
        $i->update(['verified_at' => now()]);
        $this->picOtomatisDikonfirmasi($i);
        $this->lampirkanSurat($r);
        // Skema kredit: instansi terverifikasi dan pengajuan bersurat (Institution::bolehKredit)
        $i->update(['verified_at' => now()]);
        $this->picOtomatisDikonfirmasi($i);
        $this->lampirkanSurat($r);
        $r->load('request');
        $layanan->setujui($r, $i, [['room_id' => $this->kamar('107')->id, 'price' => 300000]], null, 'satu_nota', null, $this->akun('manager'));
        // Semua reservasi instansi membayar uang muka setelah disetujui
        $this->bayarUangMukaInstansi($r);
        $r = $r->fresh();
        $layanan->checkIn($r, [], false, null, $this->akun('fo'), $r->kodeBuktiMentah());

        // Tersimpan di cache (persetujuan juga menghapus cache, jadi dihitung lagi di sini): kunjungan baru yang ditulis
        // langsung belum terlihat
        app(ProfilPelanggan::class)->untuk($pic);
        $this->kunjungan($pic, [['108', '2026-08-10', '2026-08-11']]);
        $this->assertSame(1, app(ProfilPelanggan::class)->untuk($pic)['kunjungan']['jumlah']);
        $this->assertSame('2026-08-03', app(ProfilPelanggan::class)->untuk($pic)['kunjungan']['terakhir_pribadi']);

        Carbon::setTestNow('2026-10-14 10:00:00');
        app(CheckOutService::class)->proses($r->fresh(), $r->rooms()->pluck('id')->all(), [], $this->akun('fo'));
        $this->assertSame('checked_out', $r->fresh()->status);
        $this->assertSame(3, app(ProfilPelanggan::class)->untuk($pic)['kunjungan']['jumlah']);
        // Ikut dihitung ulang: kunjungan pribadi terakhir (reservasi instansi satu kamar) di kamar 107
        $this->assertSame(['2026-10-14', '107'], [app(ProfilPelanggan::class)->untuk($pic)['kunjungan']['terakhir_pribadi'], app(ProfilPelanggan::class)->untuk($pic)['kamar']['nomor']]);
    }

    /* ---------------- 18–22. Kamar langganan, kartu profil, Pesan lagi ---------------- */

    /** Rina: 2× Deluxe King kamar 204, lalu 1× Standard Queen kamar 106 (kunjungan terakhir), ditambah satu rombongan instansi. */
    private function rina(): Customer
    {
        $rina = $this->pelanggan('Rina Langganan');
        $k1 = $this->kunjungan($rina, [['204', '2026-06-01', '2026-06-03']]);
        $k2 = $this->kunjungan($rina, [['204', '2026-07-01', '2026-07-04']]);
        $k3 = $this->kunjungan($rina, [['106', '2026-08-01', '2026-08-02']]);
        DB::table('reservations')->where('id', $k1)->update(['special_request' => 'Kamar dekat tangga']);
        DB::table('reservations')->where('id', $k2)->update(['special_request' => 'Mohon lantai bawah '.str_repeat('dan bantal tambahan ', 8)]);
        DB::table('reservations')->where('id', $k3)->update(['special_request' => '   ']);
        $this->pesan($rina, $this->barisKamar($k1), $this->nasi, 2);
        $this->pesan($rina, $this->barisKamar($k2), $this->nasi, 1);
        $this->pesan($rina, $this->barisKamar($k3), $this->mie, 1);
        $this->pesan($rina, $this->barisKamar($k2), $this->laundry, 3);
        // Rombongan instansi (3 kamar Standard, 5 malam) tidak ikut kebiasaan pribadi
        $pln = Institution::create(['name' => 'PT PLN UP3 Palopo', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $this->kunjungan($rina, $this->rombongan(['107', '108', '109'], '2026-09-01', '2026-09-06'), instansi: $pln->id);
        DB::table('rooms')->whereIn('room_number', ['202', '204', '206'])->update(['status' => 'available']);

        return $rina;
    }

    /** Reservasi walk-in hari ini untuk satu kamar Deluxe King yang disisihkan di kamar $nomor. */
    private function datangHariIni(Customer $c, string $nomor = '202'): int
    {
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-H'.(++$this->n), 'customer_id' => $c->id,
            'booking_channel' => 'walk_in', 'status' => 'confirmed']);
        $room = $this->kamar($nomor);
        DB::table('reservation_rooms')->insert(['reservation_id' => $rsv, 'room_type_id' => $room->room_type_id, 'room_id' => $room->id,
            'check_in_date' => '2026-10-12', 'check_out_date' => '2026-10-14', 'price_per_night' => 460000, 'status' => 'booked']);

        return $rsv;
    }

    /** Kamar $nomor dipakai tamu lain pada rentang itu. */
    private function tempati(string $nomor, string $masuk, string $keluar, string $status = 'checked_in'): void
    {
        $rsv = DB::table('reservations')->insertGetId(['reservation_code' => 'RSV-T'.(++$this->n), 'customer_id' => $this->pelanggan('Tamu Lain '.$this->n)->id,
            'booking_channel' => 'walk_in', 'status' => $status === 'booked' ? 'confirmed' : $status]);
        $room = $this->kamar($nomor);
        DB::table('reservation_rooms')->insert(['reservation_id' => $rsv, 'room_type_id' => $room->room_type_id, 'room_id' => $room->id,
            'check_in_date' => $masuk, 'check_out_date' => $keluar, 'price_per_night' => 460000, 'status' => $status]);
    }

    public function test_CRM18_kamar_langganan_dan_terakhir_menginap_dari_kunjungan_pribadi(): void
    {
        $p = $this->profil($this->rina());
        // Kamar langganan = paling sering ditempati pada kunjungan pribadi (204, 2 kali; 106 hanya sekali walaupun paling akhir),
        // bukan kamar rombongan; terakhir menginap pribadi tetap 2 Agt 2026
        $this->assertSame(['204', 'king', $this->tipe('DLX')->id, 2], [$p['kamar']['nomor'], $p['kamar']['kasur'], $p['kamar']['tipe_id'], $p['kamar']['jumlah']]);
        $this->assertSame(['2026-08-02', '2026-09-06'], [$p['kunjungan']['terakhir_pribadi'], $p['kunjungan']['terakhir']]);
        $this->assertArrayNotHasKey('kebiasaan', $p);

        // Kartu profil hanya segmen, label kunjungan, dan terakhir menginap
        $html = view('livewire.staf.partials.kartu-profil-pelanggan', ['profil' => $p, 'label' => 'Kunjungan ke-4 (pribadi)'])->render();
        $this->assertStringContainsString('data-segmen>Instansi</span>', $html);
        $this->assertStringContainsString('Kunjungan ke-4 (pribadi)', $html);
        $this->assertStringContainsString('terakhir menginap 2 Agt 2026', $html);
        foreach (['Nasi Goreng', 'Mie Goreng', 'laundry', 'Mohon lantai bawah', 'Kamar dekat tangga', 'Deluxe Room', 'malam'] as $tidak) {
            $this->assertStringNotContainsString($tidak, $html);
        }

        // Tamu baru dan PIC yang hanya datang bersama rombongan: tanpa kamar langganan
        $this->assertNull($this->profil($this->pelanggan('Tamu Baru'))['kamar']);
        $pic = $this->pelanggan('PIC Rombongan');
        $this->kunjungan($pic, $this->rombongan(['110', '111'], '2026-09-01', '2026-09-03'), instansi: Institution::first()->id);
        $this->assertNull($this->profil($pic)['kamar']);
    }

    public function test_CRM19_check_in_kartu_profil_dan_kamar_langganan(): void
    {
        $rina = $this->rina();
        // Kunjungan pribadi terakhir di 204 (Deluxe King)
        $this->kunjungan($rina, [['204', '2026-09-20', '2026-09-22']]);
        $rsv = $this->datangHariIni($rina);
        $baris = $this->barisKamar($rsv);

        Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('open', $rsv)
            ->assertSeeHtml('data-kartu-profil')->assertSee('Kunjungan ke-5 (pribadi)')->assertSee('terakhir menginap 22 Sep 2026')
            ->assertDontSee('Kebiasaan:')->assertDontSee('Permintaan terakhir')
            ->assertSet("penempatan.{$baris}", (string) $this->kamar('204')->id)
            ->assertSee(CheckIn::LABEL_LANGGANAN)->assertSeeHtml('data-kamar-langganan="204"')->assertDontSee('sedang dipakai');

        // Kamar langganan sedang dipakai: tidak dipilih, hanya keterangan
        $this->tempati('204', '2026-10-11', '2026-10-13');
        Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('open', $rsv)
            ->assertSet("penempatan.{$baris}", (string) $this->kamar('202')->id)
            ->assertSee('Kamar langganan 204 sedang dipakai')->assertDontSeeHtml('data-kamar-langganan=');
    }

    public function test_CRM20_pemesanan_online_mengutamakan_kamar_langganan_yang_kosong(): void
    {
        $rina = $this->rina();
        $this->kunjungan($rina, [['204', '2026-09-20', '2026-09-22']]);
        $dlx = $this->tipe('DLX')->id;
        $pesan = fn (Customer $c, string $masuk, string $keluar, string $kasur = 'king') => (int) app(ReservasiService::class)
            ->buatOnline($c, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), [$dlx => 1], null, [], [$dlx => [$kasur]])
            ->rooms()->value('room_id');

        $this->assertSame($this->kamar('204')->id, $pesan($rina, '2026-10-20', '2026-10-22'));
        // 204 terpakai di salah satu malam: nomor terkecil (Deluxe King terkecil = 112) seperti biasa
        $this->tempati('204', '2026-11-02', '2026-11-03', 'booked');
        $this->assertSame($this->kamar('112')->id, $pesan($rina, '2026-11-01', '2026-11-04'));
        // Jenis kasur berbeda: aturan lama (Twin Double terkecil = 111)
        $this->assertSame($this->kamar('111')->id, $pesan($rina, '2026-11-10', '2026-11-12', 'twin_double'));
        // Pemesan baru: nomor terkecil
        $this->assertSame($this->kamar('112')->id, $pesan($this->pelanggan('Pemesan Baru'), '2026-11-20', '2026-11-22'));
    }

    public function test_CRM21_daftar_pelanggan_pic_dihitung_pribadi_dan_instansi_tanpa_dobel(): void
    {
        $mitra = Institution::create(['name' => 'PT Mitra Nikel Malili', 'phone' => '0474321000', 'default_billing_scheme' => 'upfront', 'due_days' => 14]);
        $rina = $this->pelanggan('Rina Wulandari', $mitra->id);
        $dedi = $this->pelanggan('Dedi Saputra', $mitra->id);
        // Rina: 2 menginap pribadi, 3 rombongan atas nama PT Mitra; Dedi: 1 rombongan atas nama PT Mitra (total 4 instansi)
        $pribadi = [$this->kunjungan($rina, [['206', '2026-07-12', '2026-07-13']]), $this->kunjungan($rina, [['108', '2026-09-18', '2026-09-20']])];
        $instansi = [];
        foreach ([['2026-03-09', '2026-03-13'], ['2026-06-02', '2026-06-06'], ['2026-10-05', '2026-10-09']] as [$m, $k]) {
            $instansi[] = $this->kunjungan($rina, $this->rombongan(['101', '102', '104'], $m, $k), instansi: $mitra->id);
        }
        $instansi[] = $this->kunjungan($dedi, $this->rombongan(['105', '106'], '2026-08-11', '2026-08-15'), instansi: $mitra->id);
        // Nota: pribadi Rina 300.000, instansi 2.000.000
        $this->bayar($this->nota($rina, 300000), 300000);
        $this->bayar($this->nota($rina, 2000000, $mitra->id), 2000000);
        // PIC yang belum pernah menginap pribadi tetap tampil supaya kontaknya bisa dicari
        $baru = $this->pelanggan('Yusuf Pagiling', $mitra->id);
        $kode = fn (int $id) => DB::table('reservations')->where('id', $id)->value('reservation_code');

        $t = Livewire::actingAs($this->akun('manager'))->test(DaftarPelanggan::class);
        $baris = fn ($t) => collect($t->viewData('daftar')->items())->keyBy(fn ($x) => $x->jenis.'-'.$x->id);
        $b = $baris($t);
        $this->assertSame([2, 3, '2026-09-20', 300000.0], [(int) $b['orang-'.$rina->id]->kunjungan, (int) $b['orang-'.$rina->id]->malam, $b['orang-'.$rina->id]->terakhir, (float) $b['orang-'.$rina->id]->belanja]);
        $this->assertSame([4, 44, '2026-10-09', 2000000.0], [(int) $b['instansi-'.$mitra->id]->kunjungan, (int) $b['instansi-'.$mitra->id]->malam, $b['instansi-'.$mitra->id]->terakhir, (float) $b['instansi-'.$mitra->id]->belanja]);
        $this->assertSame(0, (int) $b['orang-'.$dedi->id]->kunjungan);
        // Setiap reservasi dihitung satu kali: 2 pribadi + 4 instansi = 6
        $this->assertSame(6, $b->sum(fn ($x) => (int) $x->kunjungan));
        // Urutan Manager: total belanja terbesar dulu; tanpa keterangan PIC di daftar; PIC baru dengan kunjungan "—"
        $this->assertSame(['instansi-'.$mitra->id, 'orang-'.$rina->id], $b->keys()->take(2)->all());
        $t->assertDontSee('PIC')->assertSeeHtml('data-baris-pelanggan="orang-'.$baru->id.'"')->assertSeeHtml('data-baris-pelanggan="instansi-'.$mitra->id.'"')
            ->assertSeeHtml('href="'.route('staf.pelanggan.instansi', ['buka' => $mitra->id]).'"');
        // Tamu berulang: PIC tanpa menginap pribadi tidak muncul; cari instansi lewat telepon kantor
        $t->set('berulang', true)->assertDontSeeHtml('data-baris-pelanggan="orang-'.$baru->id.'"')->assertSeeHtml('data-baris-pelanggan="orang-'.$rina->id.'"');
        $t->call('resetSaringan')->set('cari', '0474321')->assertSeeHtml('data-baris-pelanggan="instansi-'.$mitra->id.'"')->assertDontSee('Rina Wulandari');

        // FO: urut terakhir menginap, tanpa total belanja; baris instansi tidak membuka detail Instansi (khusus Manager)
        $fo = Livewire::actingAs($this->akun('fo'))->test(DaftarPelanggan::class);
        $this->assertSame(['instansi-'.$mitra->id, 'orang-'.$rina->id], $baris($fo)->keys()->take(2)->all());
        $fo->assertDontSee('Total belanja')->assertDontSeeHtml('href="'.route('staf.pelanggan.instansi', ['buka' => $mitra->id]).'"');

        // Detail orang: hanya reservasi pribadinya
        $d = Livewire::actingAs($this->akun('manager'))->test(DaftarPelanggan::class)->call('open', $rina->id)
            ->assertViewHas('ringkasan', fn ($r) => $r['kunjungan'] === 2 && $r['malam'] === 3);
        foreach ($pribadi as $id) {
            $d->assertSee($kode($id));
        }
        foreach ($instansi as $id) {
            $d->assertDontSee($kode($id));
        }

        // Detail instansi: semua reservasi atas nama instansi dengan kolom "Dipesan oleh", tanpa menginap pribadi PIC
        $i = Livewire::actingAs($this->akun('manager'))->test(Instansi::class)->call('open', $mitra->id)->assertSee('Dipesan oleh')
            ->assertSeeHtml('data-dipesan-oleh>Rina Wulandari</td>')->assertSeeHtml('data-dipesan-oleh>Dedi Saputra</td>');
        foreach ($instansi as $id) {
            $i->assertSee($kode($id));
        }
        foreach ($pribadi as $id) {
            $i->assertDontSee($kode($id));
        }

        // Laporan Pelanggan: instansi sebagai satu pelanggan, PIC hanya dengan urusan pribadinya (angka sama dengan daftar)
        $p = Periode::buat('rentang', '2026-01-01', '2026-10-31');
        $atas = collect(collect(app(LaporanPelanggan::class)->dokumen($p)['tabel'])->firstWhere('judul', '10 pelanggan teratas')['baris'])->keyBy(0);
        $this->assertSame(['Instansi', 4, 44], [$atas['PT Mitra Nikel Malili'][1], $atas['PT Mitra Nikel Malili'][3], $atas['PT Mitra Nikel Malili'][4]]);
        $this->assertSame(['Perorangan', 2, 3], [$atas['Rina Wulandari'][1], $atas['Rina Wulandari'][3], $atas['Rina Wulandari'][4]]);
        $this->assertArrayNotHasKey('Dedi Saputra', $atas->all());
        // Tamu menginap: Rina (pribadi) dan PT Mitra; Dedi tidak terhitung sendiri
        $this->assertSame(2, app(LaporanPelanggan::class)->tamu($p)['tamu']);
    }

    public function test_CRM22_kartu_pesan_lagi_untuk_tamu_langganan(): void
    {
        $rina = $this->pelanggan('Rina Langganan');
        $this->kunjungan($rina, [['204', '2026-06-01', '2026-06-03']]);
        $this->kunjungan($rina, [['206', '2026-08-01', '2026-08-04']]);
        $akun = $this->tamuMasuk();
        DB::table('customers')->where('id', $rina->id)->update(['user_id' => $akun->id]);

        $url = route('kamar.tipe', ['kode' => 'dlx', 'kasur' => 'king']).'#pilih-kasur';
        Livewire::actingAs($akun)->test(DaftarKamar::class)
            ->assertSee('Pesan lagi Deluxe Room · King Bed')->assertSee('Terakhir menginap Agustus 2026')->assertSeeHtml('href="'.$url.'"');
        // Halaman detail: jenis kasur itu ditandai, tanpa tanggal dan tanpa menambah pilihan
        Livewire::withQueryParams(['kasur' => 'king'])->test(DetailKamar::class, ['kode' => 'dlx'])
            ->assertSeeHtml('data-kasur-ditandai')->assertSee('Pilihan terakhir Anda')->assertSet('pilih', '')->assertSet('masuk', '');

        // Belum masuk, akun tanpa kunjungan, akun tanpa data pelanggan: tidak tampil
        $this->sebagaiTamu();
        Livewire::test(DaftarKamar::class)->assertDontSeeHtml('data-pesan-lagi');
        $lain = $this->tamuMasuk();
        Customer::create(['full_name' => 'Tamu Belum Menginap', 'phone' => '081399990000', 'user_id' => $lain->id]);
        Livewire::actingAs($lain)->test(DaftarKamar::class)->assertDontSeeHtml('data-pesan-lagi');
        Livewire::actingAs($this->tamuMasuk())->test(DaftarKamar::class)->assertDontSeeHtml('data-pesan-lagi');

        // Jenis kasur itu tidak aktif lagi: kartu tidak tampil
        DB::table('rooms')->where('room_type_id', $this->tipe('DLX')->id)->where('bed_type', 'king')->update(['is_active' => 0]);
        Livewire::actingAs($akun)->test(DaftarKamar::class)->assertDontSeeHtml('data-pesan-lagi');
    }

    public function test_CRM17_halaman_detail_pelanggan_bukan_modal_dan_saringan_tetap(): void
    {
        $andi = $this->pelanggan('Andi Pratama');
        $this->pelanggan('Budi Hartawan');

        $t = Livewire::actingAs($this->akun('fo'))->test(DaftarPelanggan::class)->set('cari', 'Andi')
            ->call('open', $andi->id)->assertSet('lihat', $andi->id)
            ->assertSee('data-halaman-pelanggan', false)->assertSee('Kembali ke daftar pelanggan')->assertSee('Riwayat menginap')
            ->assertDontSee('aria-modal', false)->assertDontSee('role="dialog"', false)->assertDontSee('Tamu berulang');
        $t->call('close')->assertSet('lihat', null)->assertSet('cari', 'Andi')->assertSee('Tamu berulang')->assertSee('Andi Pratama')->assertDontSee('Budi Hartawan');

        // Dimuat ulang lewat ?lihat=
        $this->actingAs($this->akun('fo'))->get(route('staf.pelanggan', ['lihat' => $andi->id]))->assertOk()
            ->assertSee('data-halaman-pelanggan', false)->assertSee('Kembali ke daftar pelanggan');
    }
}
