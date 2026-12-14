<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Hall;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Service;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\RincianNota;
use App\Services\Layanan\AulaService;
use App\Services\Layanan\PesananMakananService;
use App\Services\Reservasi\ReservasiService;
use App\Support\Nomor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Nota PDF (resources/views/pdf/nota.blade.php) untuk nota menginap, layanan, sewa aula, instansi, dan lunas.
 * Dengan SIMPAN_NOTA_PDF=1 PDF-nya juga disimpan ke storage/app/responsive/nota untuk diperiksa.
 */
class NotaPdfTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        Notification::fake();
        config(['services.fonnte.token' => null, 'services.midtrans.server_key' => null, 'services.midtrans.client_key' => null]);
        Http::fake();
        Service::create(['code' => 'EXB01', 'name' => 'Extra Bed', 'category' => 'amenity', 'department' => 'housekeeping', 'unit' => 'malam', 'price' => 100000, 'is_active' => true]);
        Service::create(['code' => 'SRP01', 'name' => 'Sarapan Tambahan', 'category' => 'fnb', 'menu_group' => 'Paket', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 80000, 'is_active' => true]);
    }

    private function nota(Invoice $n, string $nama): array
    {
        $pdf = app(NotaPdf::class);
        $isi = $pdf->isi($n->fresh());
        if (getenv('SIMPAN_NOTA_PDF')) {
            @mkdir(storage_path('app/responsive/nota'), 0777, true);
            file_put_contents(storage_path("app/responsive/nota/{$nama}.pdf"), $isi);
        }
        $this->assertStringStartsWith('%PDF', $isi);

        return ['html' => $pdf->html($n->fresh()), 'halaman' => preg_match_all('#/Type\s*/Page[^s]#', $isi)];
    }

    /** Teks yang terlihat (tanpa tag), spasi dirapatkan. */
    private function teks(string $html): string
    {
        $html = str_replace('<', ' <', preg_replace('#<style.*?</style>#s', '', $html));

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html))));
    }

    private function tamu(): Customer
    {
        return Customer::create(['full_name' => 'Rizky Pratama', 'phone' => '081299110022', 'email' => 'rizky@contoh.id']);
    }

    /** Menginap 10–13 Okt: 2 Standard, 2 Deluxe, 1 Family Twin Queen (5 dewasa 2 anak, extra bed wajib dan termasuk sarapan 1 orang) dengan sarapan tambahan 2 orang. */
    private function menginapLimaKamar(): Reservation
    {
        $std = $this->tipe('STD')->id;
        $dlx = $this->tipe('DLX')->id;
        $fam = $this->tipe('FAM')->id;
        $r = app(ReservasiService::class)->buatOnline($this->tamu(), CarbonImmutable::parse('2026-10-10'), CarbonImmutable::parse('2026-10-13'),
            [$std => 2, $dlx => 2, $fam => 1], null, [$fam => [['extra' => 1, 'sarapan' => 2]]], [$fam => ['twin_queen']],
            [$std => [['dewasa' => 2, 'anak' => 0], ['dewasa' => 2, 'anak' => 0]], $dlx => [['dewasa' => 2, 'anak' => 0], ['dewasa' => 2, 'anak' => 1]], $fam => [['dewasa' => 5, 'anak' => 2]]]);
        (new PembayaranMidtrans)->terapkan(['order_id' => 'WT-RSV0001-DP-AAAA', 'transaction_status' => 'settlement',
            'gross_amount' => (string) $r->dp_amount_required, 'payment_type' => 'bank_transfer', 'settlement_time' => '2026-10-06 10:05:00']);

        return $r->fresh();
    }

    public function test_NP01_nota_menginap_lima_kamar_dengan_sarapan_tambahan(): void
    {
        $r = $this->menginapLimaKamar();
        $n = $r->stayInvoice;
        ['html' => $html, 'halaman' => $halaman] = $this->nota($n, '1-menginap-lima-kamar');
        $teks = $this->teks($html);

        $this->assertSame(1, $halaman);
        // Kepala ringkas: jenis nota, nomor, tanggal; tanpa pita dan tulisan lama
        $this->assertStringContainsString('wismatrans-nota-gelap.png', $html);
        $this->assertStringContainsString("Nota Menginap {$n->invoice_number} Tanggal nota 6 Okt 2026", $teks);
        $this->assertStringContainsString('Resepsionis 24 jam · Telepon/WhatsApp '.config('wisma.telepon'), $teks);
        foreach (['Penginapan · Resto · Aula', 'Simple · Clean · Favour', 'NOTA ', '>NOTA<'] as $lama) {
            $this->assertStringNotContainsString($lama, $html);
        }
        // Info atas
        $this->assertStringContainsString('Ditagihkan kepada Rizky Pratama 081299110022 rizky@contoh.id', $teks);
        $this->assertStringContainsString("Reservasi {$r->reservation_code} Uang muka diterima", $teks);
        $this->assertStringContainsString('Check-in Sabtu, 10 Okt 2026 · 14.00 Check-out Selasa, 13 Okt 2026 · 12.00 Menginap 3 malam · 5 kamar', $teks);
        $this->assertStringContainsString('Sisa tagihan Rp'.number_format($n->sisa(), 0, ',', '.').' dari total Rp'.number_format((float) $n->total_amount, 0, ',', '.'), $teks);
        $this->assertStringContainsString('Dilunasi di resepsionis saat check-out', $teks);

        // Rincian: tanpa kolom tanggal, dikelompokkan, baris kamar dari kamar reservasi
        $this->assertStringContainsString('No Keterangan Jumlah Harga satuan Subtotal', $teks);
        $this->assertStringContainsString('Kamar · 10–13 Okt 2026', $teks);
        $fam = $r->rooms->first(fn ($k) => $k->roomType->code === 'FAM');
        $this->assertStringContainsString("Family Room · Twin Queen Kamar {$fam->room->room_number} 3 malam Rp550.000 Rp1.650.000", $teks);
        $this->assertStringContainsString('Tambahan', $teks);
        $this->assertMatchesRegularExpression('#Extra bed Kamar '.$fam->room->room_number.' · TMB/2026/10/\d+ 1 × 3 malam Rp100\.000 Rp300\.000#u', $teks);
        $this->assertMatchesRegularExpression('#Sarapan tambahan Kamar '.$fam->room->room_number.' · TMB/2026/10/\d+ 2 orang × 3 malam Rp80\.000 Rp480\.000#u', $teks);
        $this->assertStringNotContainsString('Makanan & minuman', $teks);
        // Nomor urut lanjut antarkelompok: 5 kamar + 2 tambahan
        $this->assertStringContainsString('07 Sarapan tambahan', $teks);

        // Bawah dan kaki
        $this->assertStringContainsString('Riwayat pembayaran Uang muka', $teks);
        $this->assertStringContainsString('Sudah dibayar -Rp', $teks);
        $this->assertStringNotContainsString('-Rp0', $teks);
        $this->assertStringContainsString('Sisa yang harus dibayar', $teks);
        $this->assertStringContainsString('Terima kasih telah menginap di Wisma Trans. Pertanyaan tentang nota ini: '.config('wisma.telepon'), $teks);
        $this->assertStringContainsString('Nota dibuat otomatis oleh sistem dan sah tanpa tanda tangan. Dicetak', $teks);

        // Nominal dan isi baris nota tidak berubah
        $this->assertSame(7, $n->items()->count());
        $this->assertStringStartsWith("Kamar {$fam->room->room_number} · Twin Queen, 3 malam", $n->items()->where('item_type', 'room')->where('description', 'like', "Kamar {$fam->room->room_number}%")->value('description'));
    }

    public function test_NP02_nota_yang_sudah_lunas(): void
    {
        $n = $this->menginapLimaKamar()->stayInvoice;
        app(PembayaranService::class)->catatManual($n, $n->sisa(), 'cash', 'settlement', $this->akun('fo'));
        ['html' => $html, 'halaman' => $halaman] = $this->nota($n->fresh(), '2-menginap-lunas');
        $teks = $this->teks($html);

        $this->assertSame(1, $halaman);
        $this->assertStringContainsString('Lunas', $teks);
        $this->assertStringContainsString('Sisa tagihan Lunas Total Rp', $teks);
        $this->assertStringContainsString('Uang muka · Virtual account', $teks);
        $this->assertStringContainsString('Pelunasan · Tunai', $teks);
        $this->assertStringContainsString('Lunas Rp0', $teks);
        $this->assertStringNotContainsString('Sisa yang harus dibayar', $teks);
        $this->assertStringNotContainsString('Dilunasi di resepsionis', $teks);
    }

    public function test_NP03_nota_layanan_makanan_dan_minuman(): void
    {
        $menu = collect([['NSG01', 'Nasi Goreng Spesial', 35000], ['MIE01', 'Mie Goreng Jawa', 30000], ['TEH01', 'Teh Manis', 10000]])
            ->map(fn ($m) => Service::create(['code' => $m[0], 'name' => $m[1], 'category' => 'fnb', 'menu_group' => 'Makanan', 'department' => 'fnb', 'unit' => 'porsi', 'price' => $m[2], 'is_active' => true]));
        $o = app(PesananMakananService::class)->buatDariKasir($menu->map(fn ($s, $i) => ['id' => $s->id, 'qty' => $i + 1])->all(), null, $this->tamu(),
            'dine_in', false, 'cash', null, $this->akun('fnb'));
        ['html' => $html, 'halaman' => $halaman] = $this->nota($o->invoice, '3-layanan-fnb');
        $teks = $this->teks($html);

        $this->assertSame(1, $halaman);
        $this->assertStringContainsString("Nota Layanan {$o->invoice->invoice_number}", $teks);
        $this->assertStringContainsString("Pesanan {$o->order_code} Lunas", $teks);
        $this->assertStringContainsString('Layanan Makanan & minuman', $teks);
        $this->assertStringContainsString('Makanan & minuman 01 Nasi Goreng Spesial 1 Rp35.000 Rp35.000 02 Mie Goreng Jawa 2', $teks);
        $this->assertStringNotContainsString('Kamar ·', $teks);
        $this->assertStringContainsString('Terima kasih telah memesan di Wisma Trans.', $teks);
    }

    public function test_NP04_nota_sewa_aula(): void
    {
        Carbon::setTestNow('2026-10-06 10:00:00');
        $aula = Hall::firstOrCreate(['name' => 'Aula Utama'], ['capacity' => 100, 'is_active' => true]);
        $layanan = app(AulaService::class);
        $b = $layanan->ajukan($this->tamu(), $aula, Carbon::parse('2026-10-20 08:00'), Carbon::parse('2026-10-20 16:00'), 80, 'Rapat tahunan', null);
        $layanan->setujui($b, 2000000, null, null, $this->akun('manager'));
        ['html' => $html, 'halaman' => $halaman] = $this->nota($b->fresh()->invoice, '4-sewa-aula');
        $teks = $this->teks($html);

        $this->assertSame(1, $halaman);
        $this->assertStringContainsString('Nota Sewa Aula', $teks);
        $this->assertStringContainsString("Pemesanan aula {$b->booking_code} Jatuh tempo 19 Okt 2026", $teks);
        $this->assertStringContainsString('Mohon bayar uang muka Rp1.000.000 paling lambat Jumat, 9 Okt 2026 pukul 12.00 WITA.', $teks);
        $this->assertStringContainsString('Aula Aula Utama Tanggal acara Sel, 20 Okt 2026 · acara 08.00–16.00 WITA Peserta 80 orang', $teks);
        $this->assertStringContainsString('Sewa aula 01 Sewa Aula Utama HB-0001 (20 Okt), 80 peserta 1 acara Rp2.000.000', $teks);
        $this->assertStringContainsString('Terima kasih telah menyewa aula Wisma Trans.', $teks);
    }

    public function test_NP05_nota_instansi_skema_jatuh_tempo(): void
    {
        $siti = Customer::create(['full_name' => 'Siti Rahma', 'phone' => '081377700001', 'email' => 'siti@vale.test']);
        $vale = Institution::create(['name' => 'PT Vale Indonesia Tbk', 'address' => 'Sorowako', 'email' => 'kantor@vale.test', 'primary_contact_id' => $siti->id,
            'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        $n = Invoice::create(['invoice_number' => Nomor::nota(), 'invoice_type' => 'service', 'customer_id' => $siti->id, 'institution_id' => $vale->id,
            'payment_term' => 'credit', 'issue_date' => '2026-10-06', 'due_date' => '2026-10-20', 'status' => 'issued']);
        $n->items()->create(['item_type' => 'fnb', 'description' => 'Konsumsi rapat koordinasi', 'service_date' => '2026-10-05', 'quantity' => 40, 'unit_price' => 45000, 'subtotal' => 1800000]);
        $n->items()->create(['item_type' => 'fnb', 'description' => 'Coffee break sore', 'service_date' => '2026-10-06', 'quantity' => 40, 'unit_price' => 20000, 'subtotal' => 800000]);
        app(NotaService::class)->hitungUlang($n);
        ['html' => $html, 'halaman' => $halaman] = $this->nota($n, '5-instansi-jatuh-tempo');
        $teks = $this->teks($html);

        $this->assertSame(1, $halaman);
        $this->assertStringContainsString('Ditagihkan kepada PT Vale Indonesia Tbk u.p. Siti Rahma', $teks);
        $this->assertStringContainsString('Jatuh tempo 20 Okt 2026', $teks);
        $this->assertStringContainsString('Ditagihkan ke instansi, dibayar paling lambat 20 Oktober 2026.', $teks);
        // Tanggal berbeda dalam satu kelompok: tanggal di baris kecil
        $this->assertStringContainsString('Konsumsi rapat koordinasi Sen, 5 Okt 2026 40', $teks);
    }

    public function test_NP06_nota_lama_dan_dua_belas_baris_muat_satu_halaman(): void
    {
        $n = Invoice::create(['invoice_number' => Nomor::nota(), 'invoice_type' => 'stay', 'customer_id' => $this->tamu()->id,
            'payment_term' => 'immediate', 'issue_date' => '2026-10-06', 'status' => 'issued']);
        // Deskripsi lama tanpa nomor kamar yang bisa dicocokkan: ditampilkan apa adanya
        $n->items()->create(['item_type' => 'room', 'description' => 'Deluxe Room, 3 malam', 'service_date' => '2026-10-10', 'quantity' => 3, 'unit_price' => 460000, 'subtotal' => 1380000]);
        $n->items()->create(['item_type' => 'amenity', 'description' => 'Extra Bed 1 × 3 malam, Kamar 111 (TMB/2026/09/0001)', 'service_date' => '2026-10-10', 'quantity' => 3, 'unit_price' => 100000, 'subtotal' => 300000]);
        foreach (range(1, 10) as $i) {
            $n->items()->create(['item_type' => $i % 2 ? 'fnb' : 'laundry', 'description' => ($i % 2 ? 'Makanan SO/2026/10/00' : 'Laundry SO/2026/10/00').str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                'service_date' => '2026-10-'.(10 + intdiv($i, 4)), 'quantity' => $i % 2 ? 2 : 3.5, 'unit_price' => 25000, 'subtotal' => $i % 2 ? 50000 : 87500]);
        }
        app(NotaService::class)->hitungUlang($n);
        ['html' => $html, 'halaman' => $halaman] = $this->nota($n, '6-dua-belas-baris');
        $teks = $this->teks($html);

        $this->assertSame(1, $halaman);
        $this->assertStringContainsString('Kamar 01 Deluxe Room, 3 malam 3 malam', $teks);
        $this->assertStringContainsString('Extra bed Kamar 111 · TMB/2026/09/0001 1 × 3 malam', $teks);
        $this->assertStringContainsString('Laundry', $teks);
        $this->assertStringContainsString('3,5 kg', $teks);
        $this->assertSame(['kamar', 'tambahan', 'fnb', 'laundry'], array_column(RincianNota::kelompok($n->fresh()->load('items', 'reservation')), 'kunci'));
    }
}
