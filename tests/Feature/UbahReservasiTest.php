<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Livewire\Staf\Reservasi\UbahReservasi;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\Service;
use App\Notifications\PesanReservasi;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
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
 * Ubah reservasi oleh Front Office (BPMN 4.2.2): tanggal, tipe kamar + jenis kasur, dan jumlah tamu per kamar, tanpa batas
 * sekali, H-1, dan 30 hari; setiap perubahan tercatat. Reservasi acuan: 1 Standard Room, 2 dewasa, 4–6 Nov 2026, uang muka dibayar.
 */
class UbahReservasiTest extends TestCase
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
        Service::create(['code' => Service::EXTRA_BED, 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
    }

    private function dibayar(string $keluar = '2026-11-06'): Reservation
    {
        $tamu = Customer::firstOrCreate(['phone' => '081299110022'], ['full_name' => 'Rizky Pratama', 'email' => 'rizky@contoh.id', 'is_active' => true]);
        $r = $this->reservasi->buatOnline($tamu, CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse($keluar),
            [$this->tipe('STD')->id => 1], null, [], [], [$this->tipe('STD')->id => [['dewasa' => 2, 'anak' => 0]]]);
        (new PembayaranMidtrans)->terapkan(['order_id' => 'WT-'.str_replace('-', '', $r->reservation_code).'-DP-AAAA', 'transaction_status' => 'settlement',
            'gross_amount' => (string) $r->dp_amount_required, 'payment_type' => 'qris']);

        return $r->fresh();
    }

    private function galat(callable $f, string $pesan): void
    {
        try {
            $f();
            $this->fail('Seharusnya ditolak: '.$pesan);
        } catch (ValidationException $e) {
            $this->assertStringContainsString($pesan, collect($e->errors())->flatten()->join(' | '));
        }
    }

    private function kasur(string $tipe): string
    {
        return Room::where('room_type_id', $this->tipe($tipe)->id)->where('is_active', true)->orderBy('room_number')->value('bed_type');
    }

    private function form(Reservation $r)
    {
        return Livewire::actingAs($this->akun('fo'))->test(UbahReservasi::class, ['reservasi' => $r]);
    }

    public function test_UR01_fo_ganti_standard_ke_deluxe_total_naik_dan_tercatat(): void
    {
        $r = $this->dibayar();
        $baris = $r->rooms->first();
        $totalLama = (float) $r->stayInvoice->total_amount;
        $dibayar = (float) $r->stayInvoice->paid_amount;
        $kasurDlx = $this->kasur('DLX');
        $rp = fn (float $n) => 'Rp'.number_format($n, 0, ',', '.');

        // Detail Daftar Reservasi: aksi "Ubah reservasi" memuat formulir FO
        Livewire::actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->assertSee('Ubah reservasi')->assertDontSee('>Ubah tanggal<', false)->call('mulai', 'ubah')->assertSee('Simpan perubahan');

        $this->form($r)->set("kamar.{$baris->id}.pilihan", $this->tipe('DLX')->id.'|'.$kasurDlx)
            ->assertSee('Total '.$rp($totalLama).' → Rp920.000 · Uang muka dibayar '.$rp($dibayar).' · Sisa dibayar saat check-in '.$rp(920000 - $dibayar))
            ->call('simpan')->assertHasNoErrors()->assertDispatched('reservasi-diubah', pesan: "Reservasi {$r->reservation_code} diubah.");

        $baris->refresh();
        $this->assertSame([$this->tipe('DLX')->id, $kasurDlx, 460000.0], [$baris->room_type_id, $baris->room->bed_type, (float) $baris->price_per_night]);
        $this->assertSame(920000.0, (float) $r->stayInvoice->fresh()->total_amount);
        $this->assertSame($dibayar, (float) $r->stayInvoice->fresh()->paid_amount);

        $log = $r->logs()->where('note', 'like', 'Reservasi diubah oleh%')->sole();
        $this->assertSame($this->akun('fo')->id, $log->changed_by);
        $this->assertStringStartsWith('Reservasi diubah oleh '.$this->akun('fo')->name.': kamar 1 Standard Room · ', $log->note);
        $this->assertStringContainsString('→ Deluxe Room · '.Room::labelKasur($kasurDlx).', 2 dewasa', $log->note);
        $this->assertStringContainsString('total '.$rp($totalLama).' → Rp920.000', $log->note);

        Http::assertSent(fn (Request $req) => str_starts_with($req['message'], "*RESERVASI DIUBAH · {$r->reservation_code}*\nHalo ")
            && str_contains($req['message'], 'perubahan reservasi Anda sudah kami simpan.')
            && str_contains($req['message'], '→ Deluxe Room') && str_contains($req['message'], 'Sisa pembayaran: '.$rp(920000 - $dibayar).', dibayar di resepsionis'));
        Notification::assertSentOnDemand(PesanReservasi::class, fn (PesanReservasi $n, array $s, $tujuan) => $n->toMail($tujuan)->subject === 'Reservasi '.$r->reservation_code.' diubah');
    }

    public function test_UR02_tipe_penuh_menampilkan_pilihan_lain(): void
    {
        $r = $this->dibayar();
        $baris = $r->rooms->first();
        // Semua Deluxe terisi 4–6 Nov
        $dlx = Room::where('room_type_id', $this->tipe('DLX')->id)->where('is_active', true)->pluck('id')->all();
        $this->reservasi->buatLangsung(Customer::create(['full_name' => 'Rombongan', 'phone' => '081277009999']),
            CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-06'), $dlx, $this->akun('fo'));
        $pilihDlx = $this->tipe('DLX')->id.'|'.$this->kasur('DLX');

        $form = $this->form($r)->set("kamar.{$baris->id}.pilihan", $pilihDlx)
            ->assertSee('Kamar tidak tersedia. Pilihan lain:')->assertSee('Pakai pilihan ini')
            ->assertSee('6–8 Nov 2026 (tipe yang sama)');
        $saran = $form->viewData('saranKamar')[$baris->id];
        $this->assertNotEmpty($saran);
        $this->assertFalse(collect(array_keys($saran))->contains(fn ($k) => str_starts_with($k, $this->tipe('DLX')->id.'|')));

        // Tanggal terdekat: 6–8 Nov
        $form->call('pakaiTanggal', '2026-11-06')->assertSet('masuk', '2026-11-06')->assertSet('keluar', '2026-11-08')
            ->assertDontSee('Kamar tidak tersedia. Pilihan lain:');
        // Atau tipe lain yang kosong
        $lain = array_key_first($saran);
        $this->form($r)->set("kamar.{$baris->id}.pilihan", $pilihDlx)->call('pakaiKamar', $baris->id, $lain)
            ->assertSet("kamar.{$baris->id}.pilihan", $lain)->assertDontSee('Kamar tidak tersedia. Pilihan lain:');
    }

    public function test_UR03_fo_ubah_dua_kali_tanpa_batas_h_1(): void
    {
        $r = $this->dibayar();
        $id = $r->rooms->first()->id;
        Carbon::setTestNow('2026-11-04 10:00:00');

        $this->form($r)->set("kamar.{$id}.dewasa", 1)->call('simpan')->assertHasNoErrors();
        $this->form($r->fresh())->set('keluar', '2026-11-07')->call('simpan')->assertHasNoErrors();

        $this->assertSame([['dewasa' => 1, 'anak' => 0]], $r->fresh()->pembagianTamuAngka());
        $this->assertSame('2026-11-07', $r->fresh()->keluar()->toDateString());
        $this->assertSame(2, $r->logs()->where('note', 'like', 'Reservasi diubah oleh%')->count());
        // Perubahan oleh FO tidak dihitung sebagai ubah tanggal oleh tamu
        $this->assertFalse($this->reservasi->sudahDiubahTamu($r));
    }

    public function test_UR04_total_turun_di_bawah_uang_muka_masuk_antrean_pengembalian(): void
    {
        $r = $this->dibayar('2026-11-07');
        $dibayar = (float) $r->stayInvoice->paid_amount;

        $this->form($r)->set('keluar', '2026-11-05')
            ->assertSee('Total baru lebih kecil dari uang muka. Selisih Rp'.number_format($dibayar - 360000, 0, ',', '.').' masuk antrean pengembalian dana.')
            ->call('simpan')->assertHasNoErrors();

        $this->assertSame(360000.0, (float) $r->stayInvoice->fresh()->total_amount);
        $refund = Payment::where('invoice_id', $r->stayInvoice->id)->where('transaction_type', 'refund')->sole();
        $this->assertSame(['pending', $dibayar - 360000], [$refund->status, (float) $refund->amount]);
        $this->assertStringContainsString('masuk antrean pengembalian dana', $r->logs()->where('note', 'like', 'Reservasi diubah oleh%')->value('note'));
    }

    public function test_UR05_tamu_melebihi_kapasitas_tanpa_extra_bed_ditolak(): void
    {
        $r = $this->dibayar();
        $baris = $r->rooms->first();
        $kasur = $baris->room->bed_type;
        $ubah = fn (array $p) => $this->reservasi->ubahReservasi($r->fresh(), CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-06'),
            [$baris->id => $p], $this->akun('fo'), true);

        $this->galat(fn () => $ubah(['dewasa' => 3, 'anak' => 0, 'extra' => 0]),
            Room::labelKasur($kasur).' hanya muat 3 orang (dewasa maks. 2), sedangkan kamar 1 untuk 3 dewasa. Tambahkan extra bed');

        $ubah(['dewasa' => 3, 'anak' => 0, 'extra' => 1]);
        $this->assertSame(['extra' => 1, 'sarapan' => 0], app(TambahanKamar::class)->pilihan($baris->fresh()));
        $this->assertStringContainsString('Extra bed', $r->stayInvoice->items()->where('item_type', 'amenity')->value('description'));
    }

    public function test_UR06_manager_hanya_melihat(): void
    {
        $r = $this->dibayar();
        Livewire::actingAs($this->akun('manager'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])->assertDontSee('data-tombol-ubah', false);
        Livewire::actingAs($this->akun('manager'))->test(UbahReservasi::class, ['reservasi' => $r])->assertForbidden();
    }

    public function test_UR07_batal_tanpa_alasan_ditolak_dan_alasan_tampil_di_panel_staf(): void
    {
        $r = $this->dibayar();
        // Pemesan yang sudah mengonfirmasi nomor WhatsApp (AksesReservasi::verifikasiHp)
        $this->konfirmasiHp($r);

        $this->post(route('reservasi.batal', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'alasan' => ''])
            ->assertSessionHasErrors(['alasan' => 'Isi alasan pembatalan.']);
        $this->post(route('reservasi.batal', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'alasan' => str_repeat('a', 201)])
            ->assertSessionHasErrors('alasan');
        $this->assertSame('confirmed', $r->fresh()->status);

        $this->post(route('reservasi.batal', ['kode' => $r->reservation_code]), ['t' => $r->access_token, 'alasan' => 'Jadwal dinas dibatalkan kantor'])
            ->assertRedirect($r->urlStatus());
        $this->assertSame('cancelled', $r->fresh()->status);
        $this->assertStringStartsWith('Dibatalkan tamu: Jadwal dinas dibatalkan kantor', $r->logs()->where('status', 'cancelled')->value('note'));

        Livewire::actingAs($this->akun('fo'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->assertSee('Alasan pembatalan')->assertSee('Dibatalkan tamu: Jadwal dinas dibatalkan kantor');
    }
}
