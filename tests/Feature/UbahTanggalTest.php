<?php

namespace Tests\Feature;

use App\Livewire\Tamu\UbahReservasi;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Setting;
use App\Notifications\PesanReservasi;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Ubah tanggal oleh tamu dan pembatalan (BAB 3.1.2, BPMN 4.2.2): keduanya paling lambat H-1 pukul jam check-in (14.00).
 * Tamu hanya mengubah tanggal: sekali, jumlah malam tidak berkurang, tanggal masuk baru paling lambat 30 hari setelah
 * tanggal masuk semula. Reservasi acuan: Standard Room, tiba Rabu 4 Nov 2026 → batas Selasa 3 Nov 14.00.
 */
class UbahTanggalTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private ReservasiService $reservasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->reservasi = app(ReservasiService::class);
    }

    private function dibayar(string $masuk = '2026-11-04', string $keluar = '2026-11-06', string $hp = '081299110022'): Reservation
    {
        $tamu = Customer::firstOrCreate(['phone' => $hp], ['full_name' => 'Rizky Pratama', 'email' => 'rizky'.substr($hp, -2).'@contoh.id', 'is_active' => true]);
        $r = $this->reservasi->buatOnline($tamu, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), [$this->tipe('STD')->id => 1]);
        (new PembayaranMidtrans)->terapkan(['order_id' => 'WT-'.str_replace('-', '', $r->reservation_code).'-DP-AAAA', 'transaction_status' => 'settlement',
            'gross_amount' => (string) $r->dp_amount_required, 'payment_type' => 'qris']);

        return $r->fresh();
    }

    /** Ubah tanggal oleh tamu (tanpa perubahan kamar), atau oleh Front Office bila $staf. */
    private function ubah(Reservation $r, string $masuk, string $keluar, bool $staf = false): void
    {
        $this->reservasi->ubahReservasi($r->fresh(), CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), [], $staf ? $this->akun('fo') : null, $staf);
    }

    private function galat(callable $f, string $pesan): void
    {
        try {
            $f();
            $this->fail('Seharusnya ditolak: '.$pesan);
        } catch (ValidationException $e) {
            $this->assertContains($pesan, collect($e->errors())->flatten()->all());
        }
    }

    public function test_U01_ubah_tanggal_tepat_pukul_14_di_h_1_boleh_14_01_ditolak(): void
    {
        $a = $this->dibayar();
        $b = $this->dibayar(hp: '081299110033');
        $this->assertSame('Selasa, 3 Nov 2026 pukul 14.00 WITA', ReservasiService::teksWaktu(ReservasiService::batasUbahTanggal($a)));

        Carbon::setTestNow('2026-11-03 14:00:00');
        $this->ubah($a, '2026-11-05', '2026-11-07');
        $this->assertSame('2026-11-05', $a->fresh()->masuk()->toDateString());

        Carbon::setTestNow('2026-11-03 14:01:00');
        $this->galat(fn () => $this->ubah($b, '2026-11-05', '2026-11-07'), 'Batas ubah tanggal sudah lewat (Selasa, 3 Nov 2026 pukul 14.00 WITA).');
        $this->assertSame('2026-11-04', $b->fresh()->masuk()->toDateString());
        $this->get($b->urlStatus())->assertOk()->assertDontSee('data-ubah-reservasi', false)
            ->assertSee('Batas ubah tanggal (Selasa, 3 Nov 2026 pukul 14.00 WITA) sudah lewat.')->assertDontSee('data-hubungi-resepsionis', false);
    }

    public function test_U02_batal_tepat_h_1_pukul_14_dikembalikan_penuh_14_01_tidak_dikembalikan(): void
    {
        $a = $this->dibayar();
        $b = $this->dibayar(hp: '081299110033');
        $this->assertSame('Selasa, 3 Nov 2026 pukul 14.00 WITA', ReservasiService::teksWaktu(ReservasiService::batasPembatalan($a)));

        Carbon::setTestNow('2026-11-03 14:00:00');
        $this->get($a->urlStatus())->assertOk()
            ->assertSee('Gratis sampai Selasa, 3 Nov 2026 pukul 14.00 WITA. Uang muka Rp'.number_format($a->dpDibayar(), 0, ',', '.').' dikembalikan 100%.');
        $this->assertSame($a->dpDibayar(), $this->reservasi->batalkan($a, 'Rencana berubah', null));

        Carbon::setTestNow('2026-11-03 14:01:00');
        $this->get($b->urlStatus())->assertOk()
            ->assertSee('Batas pengembalian sudah lewat. Uang muka Rp'.number_format($b->dpDibayar(), 0, ',', '.').' tidak dikembalikan bila dibatalkan.')
            ->assertDontSee('Gratis sampai');
        $this->assertSame(0.0, $this->reservasi->batalkan($b, 'Rencana berubah', null));
        $this->assertStringContainsString('uang muka tidak dikembalikan karena lewat batas pengembalian (Selasa, 3 Nov 2026 pukul 14.00 WITA)', $b->logs()->latest('id')->first()->note);
    }

    public function test_U03_batal_tanpa_alasan_ditolak(): void
    {
        $r = $this->dibayar();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);
        $this->get($r->urlStatus())->assertSee('Alasan pembatalan')->assertSee('placeholder="Tuliskan alasan pembatalan secara singkat"', false);

        $this->post(route('reservasi.batal', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'alasan' => '  '])
            ->assertSessionHasErrors(['alasan' => 'Isi alasan pembatalan.']);
        $this->assertSame('confirmed', $r->fresh()->status);
    }

    public function test_U04_kurangi_malam_oleh_tamu_ditolak_oleh_staf_berhasil(): void
    {
        $r = $this->dibayar('2026-11-04', '2026-11-07');

        $this->galat(fn () => $this->ubah($r, '2026-11-04', '2026-11-06'),
            'Jumlah malam tidak bisa dikurangi. Hubungi resepsionis bila ingin mempersingkat menginap.');

        $this->ubah($r, '2026-11-04', '2026-11-06', staf: true);
        $this->assertSame('2026-11-06', $r->fresh()->keluar()->toDateString());
        $log = $r->logs()->latest('id')->first();
        $this->assertSame($this->akun('fo')->id, $log->changed_by);
        $this->assertStringStartsWith('Reservasi diubah oleh '.$this->akun('fo')->name.': tanggal 4–7 Nov 2026 → 4–6 Nov 2026', $log->note);
        // Perubahan oleh staf tidak menghabiskan jatah ubah tanggal tamu
        $this->assertFalse($this->reservasi->sudahDiubahTamu($r));
        $this->assertTrue($this->reservasi->tamuBolehUbahTanggal($r->fresh()));
    }

    public function test_U05_ubah_kedua_kali_oleh_tamu_ditolak(): void
    {
        $r = $this->dibayar();
        $this->ubah($r, '2026-11-10', '2026-11-12');

        $this->galat(fn () => $this->ubah($r, '2026-11-12', '2026-11-14'), 'Tanggal sudah pernah diubah. Untuk perubahan berikutnya, hubungi resepsionis.');
        $this->assertFalse($this->reservasi->tamuBolehUbahTanggal($r->fresh()));
        $this->get($r->fresh()->urlStatus())->assertOk()->assertDontSee('Simpan tanggal baru')
            ->assertSee('Tanggal sudah diubah satu kali.')->assertSee('Tidak tersedia');
    }

    public function test_U06_tanggal_masuk_baru_lebih_dari_30_hari_ditolak(): void
    {
        $r = $this->dibayar();
        $this->assertSame('2026-12-04', ReservasiService::batasTanggalBaru($r)->toDateString());

        $this->galat(fn () => $this->ubah($r, '2026-12-05', '2026-12-07'), 'Tanggal masuk baru paling lambat 4 Des 2026.');

        // Setting reschedule_max_days dibaca dari tabel settings
        Setting::set('reschedule_max_days', '60', null, 'integer');
        $this->ubah($r, '2026-12-05', '2026-12-07');
        $this->assertSame('2026-12-05', $r->fresh()->masuk()->toDateString());
    }

    public function test_U07_halaman_tamu_hanya_ubah_tanggal_lalu_tambah_satu_malam(): void
    {
        $r = $this->dibayar();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);
        $nota = $r->stayInvoice;
        [$totalLama, $dibayar, $dp] = [(float) $nota->total_amount, (float) $nota->paid_amount, (float) $r->dp_amount_required];
        $harga = (float) $r->rooms->first()->price_per_night;
        $rp = fn (float $n) => 'Rp'.number_format($n, 0, ',', '.');

        // Kotak UBAH TANGGAL: tanpa pilihan tipe kamar dan jumlah tamu
        $this->get($r->urlStatus())->assertOk()
            ->assertSeeInOrder(['Kelola reservasi', 'Ubah tanggal', 'Bisa diubah satu kali, paling lambat Selasa, 3 Nov 2026 pukul 14.00 WITA.', 'Lihat aturan',
                'Paling lambat Selasa, 3 Nov 2026 pukul 14.00 WITA', 'Tanggal masuk baru paling lambat 4 Des 2026', 'Jumlah malam boleh ditambah, tidak bisa dikurangi',
                'data-tombol-ubah-tanggal'], false)
            ->assertDontSee('data-baris-kelola="tipe"', false)->assertDontSee('Ganti tipe kamar')
            ->assertDontSee('data-ubah-kamar', false)->assertDontSee('Tipe kamar dan jenis kasur');

        // Konfirmasi di halaman sebelum simpan
        Livewire::test(UbahReservasi::class, ['reservasi' => $r])
            ->set('keluar', '2026-11-07')
            ->call('simpan')
            ->assertSeeHtml('Tanggal hanya bisa diubah satu kali. Ubah ke Rab, 4 Nov – Sab, 7 Nov 2026?')
            ->assertSee('Total menginap baru')->assertSee('+'.$rp($harga).' dibayar saat check-out')
            ->assertSee('Ya, ubah tanggal')->assertSee('Kembali')
            ->call('simpan')->assertRedirect($r->urlStatus());
        $this->assertSame('Tanggal reservasi berhasil diubah menjadi 4–7 Nov 2026. Sisa pembayaran '.$rp($totalLama + $harga - $dibayar).' dilunasi di resepsionis.', session('status'));

        $r->refresh();
        $nota->refresh();
        $this->assertSame($totalLama + $harga, (float) $nota->total_amount);
        $this->assertSame($dibayar, (float) $nota->paid_amount);
        $this->assertSame($dp, (float) $r->dp_amount_required);

        Http::assertSent(fn (Request $req) => str_contains($req['message'], "*PERUBAHAN*\n- Tanggal 4–6 Nov 2026 → 4–7 Nov 2026") && str_contains($req['message'], 'Tanggal: 4–7 Nov 2026 (3 malam)')
            && str_contains($req['message'], 'Sisa pembayaran: '.$rp($totalLama + $harga - $dibayar).', dibayar di resepsionis'));
        Notification::assertSentOnDemand(PesanReservasi::class, fn (PesanReservasi $n, array $s, $tujuan) => $tujuan->routes['mail'] === 'rizky22@contoh.id'
            && $n->toMail($tujuan)->subject === 'Reservasi '.$r->reservation_code.' diubah');
    }

    public function test_U08_kamar_tidak_tersedia_pada_tanggal_baru(): void
    {
        $r = $this->dibayar();
        // Semua Standard Room terisi pada 10–12 Nov
        $std = Room::where('room_type_id', $this->tipe('STD')->id)->where('is_active', true)->where('status', '!=', 'maintenance')->pluck('id')->all();
        $this->reservasi->buatLangsung(Customer::create(['full_name' => 'Rombongan', 'phone' => '081277009999']),
            CarbonImmutable::parse('2026-11-10'), CarbonImmutable::parse('2026-11-12'), $std, $this->akun('fo'));
        $kasur = Room::labelKasur($r->rooms->first()->room->bed_type);

        $this->galat(fn () => $this->ubah($r, '2026-11-10', '2026-11-12'),
            "Kamar Standard Room {$kasur} tidak tersedia pada tanggal itu. Pilih tanggal lain atau hubungi resepsionis.");

        // Pratinjau di modal: alasan merah, tombol simpan nonaktif
        Livewire::test(UbahReservasi::class, ['reservasi' => $r])->call('pilihTanggal', '2026-11-10', '2026-11-12')
            ->assertSee("Kamar Standard Room {$kasur} tidak tersedia pada tanggal itu.")->assertDontSee('Kamar tersedia untuk tanggal ini')
            ->assertSeeHtml('disabled wire:loading.attr="disabled" wire:target="pilihTanggal,simpan"');
    }

    public function test_U09_kartu_ubah_tanggal_tombol_saat_boleh_dan_alasan_saat_tidak(): void
    {
        $r = $this->dibayar();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);
        // Modal memakai kalender rentang (bahasa Indonesia) dengan batas tanggal, bukan input tanggal peramban
        $this->get($r->urlStatus())->assertOk()
            ->assertSee('data-tombol-ubah-tanggal', false)->assertSee('data-modal-ubah', false)->assertSee('role="dialog" aria-modal="true" aria-labelledby="ubah-tanggal-modal-judul"', false)
            ->assertSee('maks\u0022:\u00222026-12-04\u0022', false)->assertSee('malamMin\u0022:2', false)
            ->assertSee('Rab, 4 Nov – Jum, 6 Nov · 2 malam')
            ->assertDontSee('type="date"', false);

        // Lewat batas
        Carbon::setTestNow('2026-11-03 14:01:00');
        $this->get($r->urlStatus())->assertOk()->assertDontSee('data-modal-ubah', false)
            ->assertSee('Batas ubah tanggal (Selasa, 3 Nov 2026 pukul 14.00 WITA) sudah lewat.')->assertSee('Tidak tersedia')
            // Tanpa daftar aturan, tanpa tombol Ubah tanggal, dan tanpa tombol Hubungi resepsionis
            ->assertDontSee('data-aturan-ubah', false)->assertDontSee('data-tombol-ubah-tanggal', false)
            ->assertDontSee('data-hubungi-resepsionis', false);

        // Sudah diubah sekali
        Carbon::setTestNow('2026-10-06 10:00:00');
        $this->ubah($r, '2026-11-10', '2026-11-12');
        $this->get($r->fresh()->urlStatus())->assertOk()->assertDontSee('data-modal-ubah', false)
            ->assertSee('Tanggal sudah diubah satu kali.')->assertSee('Tidak tersedia')->assertDontSee('data-aturan-ubah', false)
            ->assertSee('Batalkan reservasi');
    }

    public function test_U10_pratinjau_harga_dan_ketersediaan_tidak_menyimpan(): void
    {
        $r = $this->dibayar();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);
        $total = (float) $r->stayInvoice->total_amount;
        $harga = (float) $r->rooms->first()->price_per_night;
        $log = $r->logs()->count();
        $terkirim = count(Http::recorded());
        $rp = fn (float $n) => 'Rp'.number_format($n, 0, ',', '.');

        $lw = Livewire::test(UbahReservasi::class, ['reservasi' => $r])
            // Baru memilih check-in: belum ada pratinjau
            ->call('pilihTanggal', '2026-11-07', '')->assertDontSee('data-pratinjau-ubah', false)
            ->call('pilihTanggal', '2026-11-07', '2026-11-09')
            ->assertSee('Kamar tersedia untuk tanggal ini')->assertSee('Total menginap baru')->assertSee($rp($total))->assertSee('Tidak ada perubahan harga')
            ->call('pilihTanggal', '2026-11-07', '2026-11-10')
            ->assertSee($rp($total + $harga))->assertSee('+'.$rp($harga).' dibayar saat check-out');

        // Tidak ada yang tersimpan
        $r->refresh();
        $this->assertSame(['2026-11-04', '2026-11-06'], [$r->masuk()->toDateString(), $r->keluar()->toDateString()]);
        $this->assertSame($total, (float) $r->stayInvoice->fresh()->total_amount);
        $this->assertSame($log, $r->logs()->count());
        $this->assertFalse($this->reservasi->sudahDiubahTamu($r));
        $this->assertCount($terkirim, Http::recorded());

        // Simpan: konfirmasi dulu, lalu tersimpan
        $lw->call('simpan')->assertSeeHtml('Tanggal hanya bisa diubah satu kali. Ubah ke Sab, 7 Nov – Sel, 10 Nov 2026?')
            ->call('simpan')->assertRedirect($r->urlStatus());
        $this->assertSame('2026-11-07', $r->fresh()->masuk()->toDateString());
    }

    public function test_U11_simpan_tetap_memakai_aturan_lama(): void
    {
        $r = $this->dibayar();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);

        // Tanggal masuk baru di luar batas dan jumlah malam berkurang: pratinjau merah, simpan ditolak
        Livewire::test(UbahReservasi::class, ['reservasi' => $r])
            ->call('pilihTanggal', '2026-12-05', '2026-12-07')->assertSee('Tanggal masuk baru paling lambat 4 Des 2026.')
            ->call('simpan')->call('simpan')->assertHasErrors('tanggal');
        Livewire::test(UbahReservasi::class, ['reservasi' => $r])
            ->call('pilihTanggal', '2026-11-08', '2026-11-09')->assertSee('Jumlah malam tidak bisa dikurangi.')
            ->call('simpan')->call('simpan')->assertHasErrors();

        $r->refresh();
        $this->assertSame('2026-11-04', $r->masuk()->toDateString());
        $this->assertFalse($this->reservasi->sudahDiubahTamu($r));
    }

    public function test_U12_kartu_kelola_reservasi_tiga_baris_dan_tombol_ubah_tanggal_di_kartu_pembayaran_hilang(): void
    {
        $r = $this->dibayar();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);
        $html = $this->get($r->urlStatus())->assertOk()
            ->assertSeeInOrder(['data-baris-kelola="ubah"', 'data-baris-kelola="batal"'], false)
            ->assertDontSee('data-baris-kelola="tipe"', false)
            // Baris Batalkan membuka modal pembatalan; teks alasan wajib hanya di modal
            ->assertSee('data-tombol-batal>Batalkan</button>', false)->assertSee('data-modal-batal', false)
            // Kartu pembayaran: tautan ke kartu Kelola, bukan tombol Ubah tanggal kedua
            ->assertSee('href="#kelola-reservasi"', false)->assertDontSee('bukaUbah', false)
            ->getContent();
        $this->assertSame(2, substr_count($html, 'data-baris-kelola='));
        $this->assertSame(1, substr_count($html, 'data-tombol-ubah-tanggal'));
        preg_match('/<li id="batal-reservasi".*?<\/li>/s', $html, $baris);
        $this->assertStringNotContainsString('Alasan pembatalan wajib diisi', $baris[0] ?? 'tidak ada');
        $this->assertStringContainsString('data-batas-batal', $baris[0] ?? '');

        // Alasan kosong ditolak; modal pembatalan dibuka lagi saat halaman dimuat dengan galat alasan (x-modal-tamu terbuka)
        $this->from($r->urlStatus())->post(route('reservasi.batal', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'alasan' => ' '])->assertSessionHasErrors('alasan');
        $this->blade('<x-modal-tamu id="m" judul="Batalkan reservasi" :terbuka="true">isi</x-modal-tamu>')->assertSee('buka: true', false);

        // Sudah check-in: kartu Kelola tidak tampil
        $r->rooms()->update(['status' => 'checked_in']);
        $r->update(['status' => 'checked_in']);
        $this->get($r->fresh()->urlStatus())->assertOk()->assertDontSee('data-kelola-reservasi', false)->assertDontSee('href="#kelola-reservasi"', false);
    }
}
