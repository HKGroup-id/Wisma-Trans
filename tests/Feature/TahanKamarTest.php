<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Dashboard\DaftarKerja;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Tahan kamar (keputusan bimbingan): batas tidak datang per jenis tamu (ReservasiService::batasTidakDatang), datang
 * sebagian tanpa pelepasan otomatis (lencana "n kamar belum check-in"), dan Lepas kamar manual (lepasKamar).
 * Jam check-out 12.00, dp_instansi_nights 7. Waktu acuan: Selasa, 6 Okt 2026 pukul 10.00 WITA.
 */
class TahanKamarTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private ReservasiService $reservasi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Notification::fake();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        $this->reservasi = app(ReservasiService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Tamu umum (walk-in perorangan) yang sudah lunas, belum check-in. */
    private function umum(array $nomor, string $masuk, string $keluar, string $hp = '081277003355'): Reservation
    {
        $tamu = Customer::firstOrCreate(['phone' => $hp], ['full_name' => 'Rudi Hartono', 'is_active' => true]);
        $r = $this->reservasi->buatLangsung($tamu, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar),
            collect($nomor)->map(fn ($n) => $this->kamar($n)->id)->all(), $this->akun('fo'));

        return $this->lunasiWalkIn($r)->fresh();
    }

    /** Instansi terverifikasi, disetujui sekarang (aturan baru), uang muka dibayar: confirmed. */
    private function instansi(array $nomor, string $masuk, string $keluar, string $hp = '081455500006'): Reservation
    {
        $i = Institution::firstOrCreate(['name' => 'PT PLN UP3 Palopo'], ['address' => 'Jl. Andi Djemma', 'default_billing_scheme' => 'upfront', 'verified_at' => now()]);
        $this->picOtomatisDikonfirmasi($i);
        $pic = Customer::firstOrCreate(['phone' => $hp], ['full_name' => 'Fajar Nugroho', 'email' => $hp.'@pln.test']);
        $r = $this->reservasi->ajukanInstansi($pic, $i, CarbonImmutable::parse($masuk), CarbonImmutable::parse($keluar), count($nomor), 'Pemeliharaan jaringan', null);
        $this->reservasi->setujui($r, $i, collect($nomor)->map(fn ($n) => ['room_id' => $this->kamar($n)->id, 'price' => 360000])->all(),
            'upfront', 'tamu_bayar', null, $this->akun('manager'));

        return $this->bayarUangMukaInstansi($r)->fresh();
    }

    private function terlambat(Reservation $r, string $tiba, ?string $catatan = null): void
    {
        $this->reservasi->catatTerlambat($r->fresh(), CarbonImmutable::parse($tiba), $catatan, $this->akun('fo'));
    }

    private function batas(Reservation $r): string
    {
        return ReservasiService::batasTidakDatang($r->fresh())->format('Y-m-d H:i');
    }

    /** Check-in sebagian (instansi: kode bukti sudah diverifikasi). */
    private function checkInSebagian(Reservation $r, array $nomor): void
    {
        $r = $r->fresh('rooms.room');
        $hanya = $r->rooms->filter(fn ($b) => in_array($b->room?->room_number, $nomor, true))->pluck('id')->all();
        $this->reservasi->checkIn($r, [], false, null, $this->akun('fo'), $r->perluBukti() ? $r->kodeBuktiMentah() : null, $hanya);
    }

    public function test_TK01_umum_tanpa_kabar_tidak_datang_jam_check_out_h_plus_1(): void
    {
        $r = $this->umum(['104'], '2026-10-06', '2026-10-09');
        $this->assertSame('2026-10-07 12:00', $this->batas($r));

        Carbon::setTestNow('2026-10-07 11:59:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        Carbon::setTestNow('2026-10-07 12:01:00');
        $this->assertSame(1, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('no_show', $r->fresh()->status);
    }

    public function test_TK02_umum_dengan_kabar_ditahan_sampai_tanggal_check_out_malam_terlewat_tetap_ditagih(): void
    {
        $r = $this->umum(['104'], '2026-10-06', '2026-10-09');
        $total = (float) $r->stayInvoice->total_amount;
        // Perkiraan tiba malam ini tidak memendekkan batas (aturan lama: 7 Okt 12.00)
        $this->terlambat($r, '2026-10-06 22:00', 'Pesawat ditunda');
        $this->assertSame('2026-10-09 12:00', $this->batas($r));
        $this->assertSame('Datang terlambat · perkiraan Selasa 22.00 · ditahan sampai 9 Okt 12.00', ReservasiService::lencanaTerlambat($r->fresh()));
        $this->assertStringContainsString('Kamar tetap kami tahan sampai Jumat, 9 Okt 2026 pukul 12.00 WITA.', ReservasiService::teksDatangTerlambat($r->fresh()));
        // Halaman status tamu memakai fungsi yang sama
        $this->get($r->fresh()->urlStatus())->assertOk()->assertSee('Jumat, 9 Oktober 2026 · 12.00 WITA');

        Carbon::setTestNow('2026-10-08 12:01:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('confirmed', $r->fresh()->status);
        $this->assertSame('Malam 6 Okt–7 Okt tetap ditagihkan karena kamar ditahan untuk tamu (ditahan sampai Jumat, 9 Okt 2026 pukul 12.00 WITA).',
            ReservasiService::teksMalamDitahan($r->fresh()));

        $this->reservasi->checkIn($r->fresh(), [], false, null, $this->akun('fo'));
        $this->assertSame('checked_in', $r->fresh()->status);
        $this->assertSame($total, (float) $r->stayInvoice->fresh()->total_amount);
        $this->assertStringContainsString('3 malam', $r->stayInvoice->items()->first()->description);
    }

    public function test_TK03_instansi_lima_malam_ditahan_sampai_tanggal_check_out(): void
    {
        $r = $this->instansi(['104'], '2026-10-07', '2026-10-12');
        $this->assertTrue(ReservasiService::aturanInstansiBaru($r));
        $this->assertSame('2026-10-12 12:00', $this->batas($r));

        Carbon::setTestNow('2026-10-08 12:01:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        Carbon::setTestNow('2026-10-12 11:59:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        Carbon::setTestNow('2026-10-12 12:01:00');
        $this->assertSame(1, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('no_show', $r->fresh()->status);
    }

    public function test_TK04_instansi_dua_puluh_malam_tanpa_kabar_setelah_malam_ke_7_dengan_kabar_sampai_check_out(): void
    {
        $tanpa = $this->instansi(['104'], '2026-10-07', '2026-10-27');
        $kabar = $this->instansi(['106'], '2026-10-07', '2026-10-27', '081455500007');
        $this->assertSame('2026-10-14 12:00', $this->batas($tanpa));
        // Pesan WA/email dan halaman tamu memakai batas yang sama
        $this->assertSame('Rabu, 14 Oktober 2026 · 12.00 WITA', $tanpa->fresh()->teksBatasNoShow());

        Carbon::setTestNow('2026-10-08 18:00:00');
        $this->terlambat($kabar, '2026-10-09 20:00');
        $this->assertSame('2026-10-27 12:00', $this->batas($kabar));

        Carbon::setTestNow('2026-10-14 11:59:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        Carbon::setTestNow('2026-10-14 12:01:00');
        $this->assertSame(1, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('no_show', $tanpa->fresh()->status);
        $this->assertSame('confirmed', $kabar->fresh()->status);
    }

    public function test_TK05_instansi_disetujui_sebelum_instansi_rule_since_memakai_aturan_lama(): void
    {
        $r = $this->instansi(['104'], '2026-10-07', '2026-10-27');
        DB::table('settings')->updateOrInsert(['setting_key' => 'instansi_rule_since'], ['value' => '2026-10-06 11:00:00', 'type' => 'string']);
        Cache::forget('settings.all');
        $this->assertFalse(ReservasiService::aturanInstansiBaru($r->fresh()));

        // Aturan lama: jam check-out H+1; dengan kabar sehari setelah perkiraan tiba
        $this->assertSame('2026-10-08 12:00', $this->batas($r));
        $this->terlambat($r, '2026-10-09 20:00');
        $this->assertSame('2026-10-10 12:00', $this->batas($r));
    }

    public function test_TK06_datang_sebagian_lencana_setelah_jam_check_out_h_plus_1_tanpa_pelepasan_otomatis(): void
    {
        $r = $this->instansi(['104', '106', '107'], '2026-10-07', '2026-10-10');
        Carbon::setTestNow('2026-10-07 14:00:00');
        $this->checkInSebagian($r, ['104', '106']);
        $r->refresh()->load('rooms.room');
        $this->assertSame('checked_in', $r->status);
        $this->assertSame(['104' => 'checked_in', '106' => 'checked_in', '107' => 'booked'],
            $r->rooms->mapWithKeys(fn ($b) => [$b->room->room_number => $b->status])->sortKeys()->all());
        $this->assertTrue($r->logs()->where('note', 'like', 'Check-in 2 dari 3 kamar (Kamar 104, 106)%')->exists());
        $this->assertNull(ReservasiService::lencanaBelumCheckIn($r));

        Carbon::setTestNow('2026-10-08 12:00:00');
        $this->assertSame('1 kamar belum ada tamunya. Tanyakan ke penanggung jawab rombongan: menyusul atau tidak jadi datang?', ReservasiService::lencanaBelumCheckIn($r->fresh()));
        Carbon::setTestNow('2026-10-08 12:01:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('booked', $r->rooms()->where('room_id', $this->kamar('107')->id)->value('status'));

        // Daftar Check-in, Detail reservasi, dan dasbor FO/Manager
        Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->set('saring', 'semua')
            ->assertSee('data-lencana-belum-check-in', false)->assertSee('1 kamar belum ada tamunya. Tanyakan ke penanggung jawab rombongan: menyusul atau tidak jadi datang?')->assertSee('Check-in susulan');
        Livewire::actingAs($this->akun('manager'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->assertSee('1 kamar belum ada tamunya. Tanyakan ke penanggung jawab rombongan: menyusul atau tidak jadi datang?')->assertSee('data-baris-belum-check-in', false)->assertSee('Lepas kamar');
        foreach (['fo', 'manager'] as $akun) {
            $butir = collect(app(DaftarKerja::class)->kelompok($this->akun($akun)))->flatMap(fn ($k) => $k['butir'])->keyBy('kunci');
            $this->assertSame(1, $butir['belum-check-in']['angka'], $akun);
            $this->assertStringContainsString($r->reservation_code.' · 1 kamar belum ada tamunya (Kamar 107)', $butir['belum-check-in']['ket']);
        }
        // Check-out terakhir tertahan sampai kamar itu check-in atau dilepas
        $this->assertContains('Kamar 107 belum check-in. Check-in susulan atau lepas kamar di Detail reservasi',
            app(FolioService::class)->rincian($r->fresh())['penghalang']);

        // Lencana berhenti setelah jam check-out tanggal keluarnya; kamar tetap tidak dilepas
        Carbon::setTestNow('2026-10-10 12:00:00');
        $this->assertNull(ReservasiService::lencanaBelumCheckIn($r->fresh()));
        $this->assertSame('booked', $r->rooms()->where('room_id', $this->kamar('107')->id)->value('status'));
    }

    public function test_TK07_check_in_sebagian_lewat_halaman_lalu_check_in_susulan(): void
    {
        $r = $this->umum(['104', '106', '107'], '2026-10-06', '2026-10-08');
        $r->load('rooms.room');
        $baris = $r->rooms->mapWithKeys(fn ($b) => [$b->room->room_number => $b->id]);

        Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('open', $r->id)
            ->assertSee('Check-in sekarang')->set("ikut.{$baris['107']}", false)->call('simpan')->assertHasNoErrors();
        $this->assertSame('checked_in', $r->fresh()->status);
        $this->assertSame('booked', $r->rooms()->whereKey($baris['107'])->value('status'));

        // Kartu susulan di daftar Check-in: tanpa KTP lagi, hanya kamar yang tersisa
        Carbon::setTestNow('2026-10-06 18:00:00');
        Livewire::actingAs($this->akun('fo'))->test(CheckIn::class)->call('open', $r->id)
            ->assertSee('Check-in susulan '.$r->reservation_code)->assertSee('KTP sudah dicatat')->call('simpan')->assertHasNoErrors();
        $this->assertSame('checked_in', $r->rooms()->whereKey($baris['107'])->value('status'));
        $this->assertTrue($r->logs()->where('note', 'Check-in susulan: Kamar 107')->exists());
    }

    public function test_TK08_lepas_kamar_alasan_wajib_kamar_bebas_tanpa_pengembalian_nota_tujuh_malam(): void
    {
        $r = $this->instansi(['104', '106', '107'], '2026-10-07', '2026-10-27');
        Carbon::setTestNow('2026-10-07 14:00:00');
        $this->checkInSebagian($r, ['104', '106']);
        $nota = $r->fresh()->stayInvoice;
        $totalAwal = (float) $nota->total_amount;
        $dibayar = (float) $nota->paid_amount;
        $this->assertSame(360000.0 * 20 * 3, $totalAwal);

        Carbon::setTestNow('2026-10-08 13:00:00');
        $b = $r->rooms()->where('room_id', $this->kamar('107')->id)->first();
        try {
            $this->reservasi->lepasKamar($b, '  ', $this->akun('fo'));
            $this->fail('Alasan kosong seharusnya ditolak');
        } catch (ValidationException $e) {
            $this->assertSame('Isi alasan kamar dilepas.', $e->errors()['alasanLepas'][0]);
        }
        // Manager lewat Detail reservasi: alasan wajib
        Livewire::actingAs($this->akun('manager'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->call('mulaiLepas', $b->id)->assertSee('Lepas kamar 107?')->assertSee('Kamar ini akan bisa disewakan lagi. Uang untuk kamar ini tidak dikembalikan.')->assertSee('Ya, lepas kamar')->assertSee('dihitung 7 malam pertama saja')
            ->call('simpanLepas')->assertHasErrors('alasanLepas')
            ->set('alasanLepas', 'Kata PIC, Pak Budi batal')->call('simpanLepas')->assertHasNoErrors();

        $b->refresh();
        $this->assertSame('cancelled', $b->status);
        $this->assertTrue($b->dilepas());
        $this->assertSame('2026-10-14', $b->check_out_date->toDateString());
        $this->assertTrue(app(KetersediaanKamar::class)->bebas($this->kamar('107')->id, CarbonImmutable::parse('2026-10-08'), CarbonImmutable::parse('2026-10-27')));
        $this->assertTrue($r->logs()->where('note', 'Kamar 107 dilepas: Kata PIC, Pak Budi batal')->exists());
        $this->assertSame(0, Payment::where('transaction_type', 'refund')->whereIn('invoice_id', $r->invoices()->select('id'))->count());

        // Nota: Kamar 107 menjadi 7 malam (sebesar uang mukanya), kamar lain tetap 20 malam; pembayaran tidak berubah
        $nota->refresh();
        $this->assertSame(360000.0 * (20 + 20 + 7), (float) $nota->total_amount);
        $this->assertSame($dibayar, (float) $nota->paid_amount);
        $item = $nota->items()->where('item_type', 'room')->orderBy('id')->get();
        $this->assertSame(['Kamar 104', 'Kamar 106', 'Kamar 107'], $item->map(fn ($i) => explode(' · ', $i->description)[0])->sort()->values()->all());
        $this->assertStringContainsString('7 malam (dilepas, tidak datang)', $item->first(fn ($i) => str_starts_with($i->description, 'Kamar 107'))->description);
        $this->assertSame(2, $r->rooms()->where('status', 'checked_in')->whereDate('check_out_date', '2026-10-27')->count());
        $this->assertNull(ReservasiService::lencanaBelumCheckIn($r->fresh()));

        // Menginap tidak lebih dari 7 malam: tagihan kamar yang dilepas tidak berubah
        Carbon::setTestNow('2026-10-06 10:00:00');
        $pendek = $this->instansi(['108', '109'], '2026-10-07', '2026-10-10', '081455500007');
        Carbon::setTestNow('2026-10-07 14:00:00');
        $this->checkInSebagian($pendek, ['108']);
        $totalPendek = (float) $pendek->fresh()->stayInvoice->total_amount;
        $this->reservasi->lepasKamar($pendek->rooms()->where('room_id', $this->kamar('109')->id)->first(), 'Peserta sakit', $this->akun('fo'));
        $this->assertSame($totalPendek, (float) $pendek->fresh()->stayInvoice->total_amount);
    }

    public function test_TK09_kabar_terlambat_pada_datang_sebagian_menahan_kamar_sampai_check_out(): void
    {
        $r = $this->instansi(['104', '106', '107'], '2026-10-07', '2026-10-27');
        Carbon::setTestNow('2026-10-07 14:00:00');
        $this->checkInSebagian($r, ['104', '106']);

        Carbon::setTestNow('2026-10-08 13:00:00');
        $this->terlambat($r, '2026-10-12 19:00', 'Peserta menyusul');
        $this->assertSame('2026-10-12 19:00', $r->fresh()->datangTerlambat()['tiba']->format('Y-m-d H:i'));
        $this->assertSame('Kamar yang belum check-in ditahan sampai tanggal check-out, 27 Oktober 2026 pukul 12.00 WITA.',
            ReservasiService::teksTahanSetelahKabar($r->fresh()->load('rooms')));

        // Lewat malam ke-7: tetap ditahan (tidak ada pelepasan otomatis), lencana tetap tampil sebagai pengingat
        Carbon::setTestNow('2026-10-15 12:01:00');
        $this->assertSame(0, $this->reservasi->tandaiTidakDatang());
        $this->assertSame('booked', $r->rooms()->where('room_id', $this->kamar('107')->id)->value('status'));
        $this->assertSame('1 kamar belum ada tamunya. Tanyakan ke penanggung jawab rombongan: menyusul atau tidak jadi datang?', ReservasiService::lencanaBelumCheckIn($r->fresh()));
        Livewire::actingAs($this->akun('manager'))->test(DetailReservasi::class, ['kode' => $r->reservation_code])
            ->assertSee('Peserta menyusul')->assertSee('kamar yang belum check-in ditahan sampai tanggal check-out');
    }
}
