<?php

namespace App\Console\Commands;

use App\Enums\RoomStatus;
use App\Models\BillingReminder;
use App\Models\BillingStatement;
use App\Models\Customer;
use App\Models\Hall;
use App\Models\HallBooking;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Demo\RapikanMenginap;
use App\Services\Demo\WaktuDemo;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Kamar\RoomStatusService;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\PengingatPenagihan;
use App\Services\Keuangan\PiutangService;
use App\Services\Keuangan\TagihanBulananService;
use App\Services\Layanan\AulaService;
use App\Services\Layanan\LaundryService;
use App\Services\Layanan\PesananMakananService;
use App\Services\Maintenance\MaintenanceService;
use App\Services\Reservasi\CheckOutService;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Services\SmartCleaning\PembagianTugasService;
use App\Services\SmartCleaning\PrioritasPembersihanService;
use App\Services\SmartCleaning\TugasHousekeepingService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Data demo Hari 6 sprint (Kamis): keuangan, pelanggan, laporan, admin, dan dashboard per peran. Bukan migration atau
 * seeder; semua data dibuat lewat alur aslinya (ReservasiService, CheckOutService, PembayaranService, AulaService, ...)
 * dengan waktu dibekukan per langkah (WaktuDemo), dan pembayaran online disimulasikan lewat PembayaranMidtrans::terapkan
 * (tanpa memanggil Midtrans). WhatsApp, email, dan permintaan HTTP keluar dimatikan selama perintah berjalan.
 *
 * Penanda: pelanggan demo bernomor 0800000xxxxx dengan email @contoh.test, instansi demo berkode DMK-, dan teks
 * "DEMO-KAMIS" di kolom catatan (special_request, note, damage_description, address). --hapus menghapus semuanya.
 *
 *   php artisan demo:kamis           siapkan (minta konfirmasi; data DEMO-KAMIS lama dihapus dulu)
 *   php artisan demo:kamis --force   tanpa konfirmasi
 *   php artisan demo:kamis --hapus   hapus semua data DEMO-KAMIS lalu selesai
 *   php artisan demo:kamis --tanggal=2026-11-12   data untuk hari itu (jam acuan 08:00), misalnya untuk file SQL demo
 */
class DemoKamis extends Command
{
    protected $signature = 'demo:kamis {--force : tanpa konfirmasi} {--hapus : hapus semua data DEMO-KAMIS lalu selesai}
        {--tanggal= : waktu acuan "hari ini" (Y-m-d atau "Y-m-d H:i", bawaan jam 08:00), misalnya untuk menyiapkan file SQL demo sebelum harinya}';

    protected $description = 'Siapkan data demo Hari 6 sprint (keuangan, pelanggan, laporan, admin, dashboard per peran)';

    public const PENANDA = 'DEMO-KAMIS';

    /** Nomor HP demo: 0800000 + 5 angka (bukan nomor asli). */
    public const AWALAN_HP = '0800000';

    public const DOMAIN = '@contoh.test';

    public const AWALAN_INSTANSI = 'DMK-';

    private int $nomor = 90000;

    private User $fo;

    private User $manager;

    private ?User $hk;

    /** Baris ringkasan per kode tugas sprint: kode => [data[], halaman]. */
    private array $hasil = [];

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('demo:kamis tidak boleh dijalankan di production.');

            return self::FAILURE;
        }
        // --tanggal: seluruh perintah berjalan dengan jam dibekukan pada waktu itu (WITA)
        if (($tanggal = trim((string) $this->option('tanggal'))) !== '') {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2})?$/', $tanggal) || ! strtotime($tanggal)) {
                $this->error('Format --tanggal: 2026-11-12 atau "2026-11-12 08:00".');

                return self::FAILURE;
            }

            return WaktuDemo::pada(Carbon::parse(strlen($tanggal) === 10 ? $tanggal.' 08:00' : $tanggal), fn () => $this->jalankan());
        }

        return $this->jalankan();
    }

    private function jalankan(): int
    {
        $this->matikanPesanKeluar();

        if ($this->option('hapus')) {
            $n = $this->hapus();
            $this->info("Data DEMO-KAMIS dihapus: {$n['reservasi']} reservasi, {$n['nota']} nota, {$n['pembayaran']} pembayaran, {$n['pesanan']} pesanan, "
                ."{$n['aula']} pemesanan aula, {$n['kerusakan']} laporan kerusakan, {$n['pelanggan']} pelanggan, {$n['instansi']} instansi.");

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Siapkan data demo Hari Kamis?', true)) {
            $this->line('Dibatalkan.');

            return self::SUCCESS;
        }

        if ($this->adaData()) {
            $this->warn('Data DEMO-KAMIS lama ditemukan; dihapus dulu lalu dibuat ulang.');
            $this->hapus();
        }

        try {
            $this->siapkanStaf();
            DB::transaction(fn () => $this->susun());
        } catch (ValidationException $e) {
            $this->error('Gagal menyiapkan data demo: '.collect($e->errors())->flatten()->join(' '));

            return self::FAILURE;
        } catch (RuntimeException $e) {
            $this->error('Gagal menyiapkan data demo: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->tampilkan();

        return self::SUCCESS;
    }

    /* ======================= Pengaman ======================= */

    /** WhatsApp, email, Midtrans, dan HTTP keluar dimatikan selama perintah berjalan. */
    private function matikanPesanKeluar(): void
    {
        WaktuDemo::tanpaPesanKeluar();
        Notification::fake();
        Mail::fake();
        Http::fake();
    }

    private function adaData(): bool
    {
        return $this->pelangganDemo()->exists() || Institution::where('code', 'like', self::AWALAN_INSTANSI.'%')->exists()
            || Reservation::where('special_request', 'like', '%'.self::PENANDA.'%')->exists();
    }

    private function pelangganDemo()
    {
        return Customer::withTrashed()->where('phone', 'like', self::AWALAN_HP.'%')->where('email', 'like', '%'.self::DOMAIN);
    }

    /**
     * Hapus semua data DEMO-KAMIS, urut aman terhadap foreign key: pengingat dan pembayaran, pesanan, nota, tagihan
     * bulanan, pemesanan aula, reservasi (kamar, log, pengajuan ikut terhapus), laporan kerusakan, pelanggan, instansi.
     * Kamar yang masih ditempati tamu demo dikembalikan ke Siap.
     *
     * @return array<string, int>
     */
    public function hapus(): array
    {
        $this->hk = PembagianTugasService::stafHousekeeping()->first();
        $fo = User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('code', 'front_office'))->orderBy('id')->first();

        return DB::transaction(function () use ($fo) {
            $pelanggan = $this->pelangganDemo()->pluck('id');
            $instansi = Institution::where('code', 'like', self::AWALAN_INSTANSI.'%')->pluck('id');
            $reservasi = Reservation::whereIn('customer_id', $pelanggan)->orWhereIn('institution_id', $instansi)
                ->orWhere('special_request', 'like', '%'.self::PENANDA.'%')->pluck('id');
            $baris = ReservationRoom::whereIn('reservation_id', $reservasi)->get(['id', 'room_id', 'status']);
            $ditempati = $baris->where('status', 'checked_in')->pluck('room_id')->filter()->unique();
            $aula = HallBooking::whereIn('customer_id', $pelanggan)->orWhere('note', 'like', '%'.self::PENANDA.'%')->get(['id', 'invoice_id']);
            $tagihan = BillingStatement::whereIn('institution_id', $instansi)->pluck('id');
            $nota = Invoice::whereIn('reservation_id', $reservasi)->orWhereIn('customer_id', $pelanggan)->orWhereIn('institution_id', $instansi)
                ->orWhereIn('id', $aula->pluck('invoice_id')->filter())->orWhereIn('billing_statement_id', $tagihan)
                ->orWhere('note', 'like', '%'.self::PENANDA.'%')->pluck('id');
            $pesanan = ServiceOrder::whereIn('customer_id', $pelanggan)->orWhereIn('invoice_id', $nota)
                ->orWhereIn('reservation_room_id', $baris->pluck('id'))->orWhere('note', 'like', '%'.self::PENANDA.'%')->pluck('id');

            BillingReminder::whereIn('invoice_id', $nota)->orWhereIn('billing_statement_id', $tagihan)->delete();
            $jumlah = ['pembayaran' => Payment::whereIn('invoice_id', $nota)->orWhereIn('billing_statement_id', $tagihan)->delete()];
            DB::table('service_order_items')->whereIn('service_order_id', $pesanan)->delete();
            $jumlah['pesanan'] = ServiceOrder::whereIn('id', $pesanan)->delete();
            HallBooking::whereIn('id', $aula->pluck('id'))->update(['invoice_id' => null]);
            DB::table('invoice_items')->whereIn('invoice_id', $nota)->delete();
            Invoice::whereIn('id', $nota)->update(['billing_statement_id' => null]);
            $jumlah['nota'] = Invoice::whereIn('id', $nota)->delete();
            BillingStatement::whereIn('id', $tagihan)->delete();
            $jumlah['aula'] = HallBooking::whereIn('id', $aula->pluck('id'))->delete();
            $jumlah['reservasi'] = 0;
            foreach (Reservation::whereIn('id', $reservasi)->get() as $r) {
                $r->delete();
                $jumlah['reservasi']++;
            }
            $jumlah['kerusakan'] = MaintenanceRequest::where('damage_description', 'like', self::PENANDA.'%')->delete();
            Customer::whereIn('id', $pelanggan)->update(['institution_id' => null]);
            Institution::whereIn('id', $instansi)->update(['primary_contact_id' => null]);
            $jumlah['pelanggan'] = Customer::withTrashed()->whereIn('id', $pelanggan)->forceDelete();
            $jumlah['instansi'] = Institution::whereIn('id', $instansi)->delete();

            // Kamar tamu demo yang masih menginap kembali Siap (lewat RoomStatusService, tercatat di riwayat kamar)
            foreach (Room::whereIn('id', $ditempati)->get() as $room) {
                $this->keSiap($room, $fo);
            }

            return $jumlah;
        });
    }

    /* ======================= Penyusunan ======================= */

    private function siapkanStaf(): void
    {
        $this->fo = RapikanMenginap::stafFrontOffice();
        $this->manager = User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('code', 'manager'))->orderBy('id')->first()
            ?? throw new RuntimeException('Tidak ada user Manager aktif.');
        $this->hk = PembagianTugasService::stafHousekeeping()->first();
    }

    private function susun(): void
    {
        $hari = today();

        // a. Tamu yang tanggal keluarnya sudah lewat di-check-out dulu
        $rapikan = app(RapikanMenginap::class);
        $dirapikan = $rapikan->sasaran()->map(fn ($r) => tap($r->reservation_code, fn () => $rapikan->jalankan($r)))->all();
        $this->catat('a', 'Rapikan menginap', $dirapikan ? 'Check-out '.implode(', ', $dirapikan) : 'Tidak ada tamu yang lewat tanggal keluar', 'Check-out');

        $this->bagianLaporan($hari);
        $this->bagianPelanggan($hari);
        $this->bagianNota($hari);
        $this->bagianPiutang($hari);
        $this->bagianDaftarKerja($hari);
        $this->bagianHousekeeping();
        $this->tandaiNota();
    }

    /* ---------- d6a, d6h: nota dan pembayaran ---------- */

    private function bagianNota(Carbon $hari): void
    {
        // A: online 2 malam bulan ini, uang muka VA lalu pelunasan tunai saat check-out
        $masuk = $hari->copy()->subDays(5)->max($hari->copy()->startOfMonth());
        $a = $this->menginapSelesai($this->pelanggan('Andi Pratama'), $masuk, $masuk->copy()->addDays(2), online: true, metode: 'cash', ket: 'tamu A, nota lunas');

        // B: sedang menginap sejak kemarin, uang muka saja (dibayar sebagian), check-out besok
        $b = $this->menginap($this->pelanggan('Bunga Lestari'), $hari->copy()->subDay(), $hari->copy()->addDay(), online: true, ket: 'tamu B, nota dibayar sebagian');

        // C: 5 kamar 1 malam dengan sarapan tambahan dan extra bed, check-out hari ini dan lunas dengan kartu debit
        $c = $this->menginapSelesai($this->pelanggan('Citra Rombongan Keluarga'), $hari->copy()->subDay(), $hari->copy(), kamar: 5, metode: 'debit_card',
            tambahan: ['extra' => 1, 'sarapan' => 1], ket: 'tamu C, 5 kamar', layanan: true, bersihkan: false);

        // Koreksi nota: nota menginap yang dilunasi tunai hari ini, untuk dicoba dikoreksi FO lalu Manager. Reservasi online
        // (uang muka VA): sisanya dilunasi saat check-out hari ini; walk-in perorangan sudah lunas di muka sebelum check-in
        $k = $this->menginapSelesai($this->pelanggan('Dodi Koreksi'), $hari->copy()->subDay(), $hari->copy(), metode: 'cash', ket: 'uji koreksi nota', online: true, bersihkan: false);

        // Nota layanan F&B tamu luar, lunas QRIS di kasir hari ini
        $luar = $this->pesananLuar($this->pelanggan('Eka Tamu Luar'), 'qris');

        $nota = fn (Reservation $r) => $r->fresh()->stayInvoice?->invoice_number;
        $this->catat('d6a', 'Nota dan pembayaran',
            "Lunas {$a->reservation_code} ({$nota($a)}) · sebagian {$b->reservation_code} ({$nota($b)}) · 5 kamar {$c->reservation_code} ({$nota($c)})"
            .($luar ? ' · F&B tamu luar '.$luar->order_code.' (QRIS)' : ''), 'Keuangan › Nota, Nota PDF');
        $this->catat('d6h', 'Koreksi nota', "Pembayaran tunai hari ini {$k->reservation_code} ({$nota($k)}): koreksi oleh Front Office, lalu Manager", 'Keuangan › Nota › detail nota');
    }

    /* ---------- d6b: piutang, tagihan bulanan, pengingat ---------- */

    private function bagianPiutang(Carbon $hari): void
    {
        $vale = $this->instansi('VALE', 'PT Vale Indonesia (Demo)', 'monthly_fixed_date', 14);
        $sulsel = $this->instansi('SEJ', 'PT Sulawesi Sejahtera (Demo)', 'due_after_checkout', 7);

        // Skema bulanan (hanya untuk menginap lebih dari Institution::MALAM_TAGIHAN_BULANAN malam): dua rombongan menginap
        // 32 malam dan check-out bulan lalu, nota kredit masuk draft tagihan bulanan (uang muka 7 malam pertama sudah dikurangkan)
        $lalu = $hari->copy()->subMonthNoOverflow()->startOfMonth();
        $malamVale = Institution::MALAM_TAGIHAN_BULANAN + 2;
        $v1 = $this->menginapInstansi($vale, 'Hendra Vale', $lalu->copy()->addDays(13 - $malamVale), $lalu->copy()->addDays(13), 2);
        $v2 = $this->menginapInstansi($vale, 'Hendra Vale', $lalu->copy()->addDays(23 - $malamVale), $lalu->copy()->addDays(23), 1);

        // Jatuh tempo setelah check-out (7 hari): lewat 5 hari, jatuh tempo 3 hari lagi, dan satu yang dibayar sebagian
        // (8 malam supaya ada sisa setelah uang muka 7 malam pertama; tanggal keluar dan jatuh tempo tetap)
        $lewat = $this->menginapInstansi($sulsel, 'Sari Sejahtera', $hari->copy()->subDays(20), $hari->copy()->subDays(12), 1);
        $segera = $this->menginapInstansi($sulsel, 'Sari Sejahtera', $hari->copy()->subDays(12), $hari->copy()->subDays(4), 1);
        $sebagian = $this->menginapInstansi($sulsel, 'Sari Sejahtera', $hari->copy()->subDays(11), $hari->copy()->subDays(3), 1);
        // Manager menerbitkan nota jatuh tempo setelah check-out pada hari check-out (jatuh tempo = terbit + 7 hari)
        foreach ([$lewat, $segera, $sebagian] as $r) {
            WaktuDemo::pada($r->keluar()->copy()->setTime(13, 0), fn () => app(PiutangService::class)
                ->terbitkanNota(app(FolioService::class)->notaMenginap($r->fresh()), $this->manager));
        }
        $notaSebagian = $sebagian->fresh()->stayInvoice;
        WaktuDemo::pada($hari->copy()->subDays(2)->setTime(10, 0), fn () => app(PembayaranService::class)
            ->catatManual($notaSebagian, round($notaSebagian->sisa() / 2), 'bank_transfer', 'settlement', $this->fo, self::PENANDA.': pembayaran sebagian instansi'));

        // Pengingat penagihan seperti penjadwal harian
        $pengingat = app(PengingatPenagihan::class)->jalankan();
        // Nota kredit bulanan disusun ke draft tagihan bulanan saat check-out (TagihanBulananService::susunSaatCheckOut)
        $siap = Invoice::where('institution_id', $vale->id)->where('payment_term', 'credit')->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereNull('billing_statement_id')->orWhereHas('billingStatement', fn ($s) => $s->where('status', 'draft')))->count();
        $nota = fn (Reservation $r) => $r->fresh()->stayInvoice?->invoice_number;
        $this->catat('d6b', 'Piutang dan tagihan bulanan',
            "{$vale->name}: {$v1->reservation_code}, {$v2->reservation_code} ({$siap} nota di draft tagihan bulanan) · "
            ."{$sulsel->name}: lewat jatuh tempo {$nota($lewat)}, jatuh tempo 3 hari {$nota($segera)}, sebagian {$nota($sebagian)}"
            .(is_array($pengingat) ? ' · pengingat dijalankan' : ''), 'Keuangan › Piutang, Tagihan bulanan, Pengingat');
    }

    /* ---------- d6d: pelanggan dan riwayat ---------- */

    private function bagianPelanggan(Carbon $hari): void
    {
        $setia = $this->pelanggan('Rina Setiawati');
        $kode = [];
        foreach ([3, 2, 1] as $bulan) {
            $masuk = $hari->copy()->subMonthsNoOverflow($bulan)->startOfMonth()->addDays(9);
            $kode[] = $this->menginapSelesai($setia, $masuk, $masuk->copy()->addDays(2), metode: 'cash', ket: 'pelanggan setia, kunjungan '.(4 - $bulan),
                layanan: true)->reservation_code;
        }
        $baru = $this->menginapSelesai($this->pelanggan('Tono Pendatang'), $hari->copy()->subMonthNoOverflow()->startOfMonth()->addDays(20),
            $hari->copy()->subMonthNoOverflow()->startOfMonth()->addDays(21), metode: 'cash', ket: 'tamu baru');
        $this->catat('d6d', 'Pelanggan dan riwayat', "{$setia->full_name}: 3 kunjungan ".implode(', ', $kode)." (menu dan laundry berulang) · {$baru->customer->full_name}: 1 kunjungan {$baru->reservation_code}",
            'Pelanggan › Daftar Pelanggan, Daftar Reservasi › detail');
    }

    /* ---------- d6e: laporan bulan lalu ---------- */

    private function bagianLaporan(Carbon $hari): void
    {
        $lalu = $hari->copy()->subMonthNoOverflow()->startOfMonth();
        $metode = ['cash', 'debit_card', 'bank_transfer', 'qris', 'cash', 'credit_card'];
        $kode = [];
        // Enam tamu umum dengan tipe kamar berbeda bergiliran; separuhnya memesan makanan dan laundry
        $tipe = Room::active()->distinct()->orderBy('room_type_id')->pluck('room_type_id')->values();
        foreach (range(0, 5) as $i) {
            $masuk = $lalu->copy()->addDays(1 + $i * 4);
            $kode[] = $this->menginapSelesai($this->pelanggan('Tamu Laporan '.($i + 1)), $masuk, $masuk->copy()->addDays(1 + $i % 2), metode: $metode[$i],
                ket: 'laporan bulan lalu', layanan: $i % 2 === 0, tipe: $tipe->isEmpty() ? null : $tipe[$i % $tipe->count()])->reservation_code;
        }

        // Satu sewa aula bulan lalu, lunas transfer
        $aula = $this->aulaLunas($lalu->copy()->addDays(12));
        $this->catat('d6e', 'Laporan bulan '.$lalu->translatedFormat('F Y'), count($kode).' reservasi tamu umum ('.implode(', ', $kode).'), ditambah 2 rombongan instansi, '
            .'4 kunjungan pelanggan, pesanan F&B, laundry'.($aula ? ', sewa aula '.$aula->booking_code.' (tunai)' : ''), 'Laporan › Pendapatan, Hunian, Pelanggan, Operasional');
    }

    /* ---------- d6i: daftar kerja per peran ---------- */

    private function bagianDaftarKerja(Carbon $hari): void
    {
        $data = [];
        $layanan = app(ReservasiService::class);

        // Pengajuan instansi menunggu persetujuan, masuk 3 hari lagi
        $p = $layanan->ajukanInstansi($this->pelanggan('Agus Pemohon'), null, $hari->copy()->addDays(3), $hari->copy()->addDays(5), 2,
            'Pelatihan K3 (demo)', self::PENANDA.': pengajuan menunggu persetujuan');
        $data[] = 'pengajuan instansi '.$p->reservation_code;

        // Pengajuan aula menunggu keputusan Manager
        if ($hall = Hall::where('is_active', true)->orderBy('id')->first()) {
            $mulai = $hari->copy()->addDays(6)->setTime(9, 0);
            $b = app(AulaService::class)->ajukan($this->pelanggan('Wulan Aula'), $hall, $mulai, $mulai->copy()->setTime(12, 0), 25,
                'Rapat koordinasi (demo)', self::PENANDA.': menunggu keputusan', $this->manager);
            $data[] = 'aula '.$b->booking_code;
        }

        // Laporan kerusakan belum dikerjakan (tidak menahan kamar)
        $kamarRusak = Room::active()->where('status', RoomStatus::Available->value)->orderByDesc('room_number')->first();
        if ($kamarRusak && $this->hk) {
            app(MaintenanceService::class)->lapor($this->hk, null, $kamarRusak, null, self::PENANDA.': keran wastafel bocor', 'medium', false);
            $data[] = 'kerusakan kamar '.$kamarRusak->room_number;
        }

        // Pengembalian dana menunggu: reservasi online sebulan lagi, uang muka VA, lalu dibatalkan tamu
        $refund = $layanan->buatOnline($this->pelanggan('Fajar Batal'), $hari->copy()->addDays(30), $hari->copy()->addDays(31), [$this->tipeTersedia() => 1],
            self::PENANDA.': uji pengembalian dana');
        $this->bayarUangMukaOnline($refund);
        $layanan->batalkan($refund->fresh(), self::PENANDA.': tamu membatalkan', $this->fo);
        $data[] = 'refund '.$refund->reservation_code;

        // Tamu B (sedang menginap): laundry baru belum ditimbang, satu pesanan di antrean dapur, satu terjadwal besok pagi
        $b = Reservation::where('special_request', 'like', '%tamu B%')->where('status', 'checked_in')->latest('id')->first();
        $rr = $b?->rooms()->where('status', 'checked_in')->first();
        if ($rr && LaundryService::layanan()) {
            $l = app(LaundryService::class)->terima($b->customer, $rr, true, 2.5, self::PENANDA.': belum ditimbang', $this->fo);
            $data[] = 'laundry '.$l->order_code;
        }
        if ($rr && ($menu = $this->menu())) {
            $antre = app(PesananMakananService::class)->buatDariKasir([['id' => $menu->id, 'qty' => 2]], $rr, null, 'room_service', true, null, self::PENANDA.': antrean dapur', $this->fo);
            $jadwal = app(PesananMakananService::class)->buatDariKasir([['id' => $menu->id, 'qty' => 1]], $rr, null, 'room_service', true, null, self::PENANDA.': terjadwal besok pagi', $this->fo);
            // Pesanan untuk besok pukul 07.30 (pesan nanti), masuk antrean dapur 30 menit sebelumnya
            $jadwal->update(['order_date' => $hari->copy()->addDay()->setTime(7, 30)]);
            $data[] = "pesanan {$antre->order_code} (antrean), {$jadwal->order_code} (besok 07.30)";
        }

        // Kedatangan hari ini dengan kamar Siap, dan kedatangan besok (uang muka VA dibayar hari ini)
        $kamarHariIni = $this->kamarBebas($hari, $hari->copy()->addDay(), 1)->first();
        $datang = $layanan->buatLangsung($this->pelanggan('Gilang Datang'), $hari, $hari->copy()->addDay(), [$kamarHariIni->id], $this->fo,
            self::PENANDA.': kedatangan hari ini');
        $besok = $layanan->buatOnline($this->pelanggan('Hana Besok'), $hari->copy()->addDay(), $hari->copy()->addDays(2), [$this->tipeTersedia() => 1],
            self::PENANDA.': kedatangan besok');
        $this->bayarUangMukaOnline($besok);
        $data[] = "kedatangan hari ini {$datang->reservation_code} (kamar {$kamarHariIni->room_number}), besok {$besok->reservation_code}";

        $this->catat('d6i', 'Daftar kerja per peran', implode(' · ', $data), 'Dashboard (masuk sebagai tiap peran)');
        $this->catat('d6c', 'Rekap kas hari ini', 'Tunai (koreksi nota), QRIS (F&B tamu luar), VA (uang muka '.$besok->reservation_code.'), kartu debit (layanan kamar tamu C saat check-out; biaya kamar walk-in lunas di muka)',
            'Keuangan › Pembayaran › Rekap kas');
    }

    /* ---------- h: housekeeping ---------- */

    private function bagianHousekeeping(): void
    {
        try {
            app(PrioritasPembersihanService::class)->hitungBatch($this->manager);
            $hasil = app(PembagianTugasService::class)->simpan($this->manager, today());
            $this->catat('hk', 'Prioritas dan pembagian tugas', 'Prioritas dihitung ulang; tugas hari ini dibagi ('.(is_array($hasil) ? count($hasil['tugas'] ?? $hasil) : 0).' butir)', 'Housekeeping › Pembagian Tugas, Dashboard Housekeeping');
        } catch (ValidationException|RuntimeException $e) {
            $pesan = $e instanceof ValidationException ? collect($e->errors())->flatten()->join(' ') : $e->getMessage();
            $this->catat('hk', 'Prioritas dan pembagian tugas', 'Belum dibagi: '.$pesan, 'Housekeeping › Pembagian Tugas');
        }
    }

    /* ======================= Bantuan alur ======================= */

    /**
     * Tamu umum yang sudah selesai menginap: dibuat (walk-in atau online dengan uang muka VA), check-in, opsional memesan
     * makanan dan laundry ke kamar, dilunasi dengan $metode, lalu check-out pada jam check-out (atau sekarang bila lebih
     * awal); kamar dibersihkan kembali Siap kecuali $bersihkan false.
     */
    private function menginapSelesai(Customer $c, Carbon $masuk, Carbon $keluar, string $metode, string $ket, bool $online = false, int $kamar = 1,
        array $tambahan = [], bool $layanan = false, ?int $tipe = null, bool $bersihkan = true): Reservation
    {
        $r = $this->menginap($c, $masuk, $keluar, $online, $ket, $kamar, $tambahan, $tipe, $metode);
        if ($layanan) {
            WaktuDemo::pada($masuk->copy()->setTime(19, 0), fn () => $this->layananKamar($r));
        }
        $this->checkOut($r, $metode, $bersihkan);

        return $r->fresh();
    }

    /** Tamu umum yang sudah check-in (online dengan uang muka VA, atau walk-in). */
    private function menginap(Customer $c, Carbon $masuk, Carbon $keluar, bool $online, string $ket, int $kamar = 1, array $tambahan = [], ?int $tipe = null, string $metode = 'cash'): Reservation
    {
        $catatan = self::PENANDA.': '.$ket;
        $saat = $masuk->copy()->setTimeFromTimeString(str_replace('.', ':', ReservasiService::jamCheckIn()))->min(now()->subMinutes(10));
        $layanan = app(ReservasiService::class);
        $pilih = $this->kamarBebas($masuk, $keluar, $kamar, $tipe);

        $r = WaktuDemo::pada($saat->copy()->subMinutes(5), function () use ($online, $layanan, $c, $masuk, $keluar, $pilih, $catatan, $tambahan) {
            if ($online) {
                $pesanan = $pilih->countBy('room_type_id')->all();
                $r = $layanan->buatOnline($c, $masuk, $keluar, $pesanan, $catatan);
                $this->bayarUangMukaOnline($r);

                return $r;
            }
            $ids = $pilih->pluck('id')->all();
            try {
                return $layanan->buatLangsung($c, $masuk, $keluar, $ids, $this->fo, $catatan, $tambahan ? array_fill_keys($ids, $tambahan) : []);
            } catch (ValidationException $e) {
                // Extra bed atau sarapan tambahan tidak tersedia di data ini: tanpa tambahan
                if (! $tambahan) {
                    throw $e;
                }

                return $layanan->buatLangsung($c, $masuk, $keluar, $ids, $this->fo, $catatan);
            }
        });

        // Kamar Siap ditetapkan per baris (reservasi online mendapat nomor kamar otomatis yang belum tentu Siap)
        $baris = $r->rooms()->where('status', 'booked')->orderBy('id')->get();
        $penempatan = [];
        foreach ($baris as $i => $b) {
            $cocok = $pilih->first(fn ($k) => $k->room_type_id === $b->room_type_id && ! in_array($k->id, $penempatan, true));
            $penempatan[$b->id] = ($cocok ?? $pilih[$i] ?? null)?->id ?? $b->room_id;
        }
        // Walk-in perorangan melunasi biaya kamar dulu (Reservation::wajibLunasSebelumCheckIn); selain itu tidak berpengaruh
        WaktuDemo::pada($saat, function () use ($layanan, $r, $penempatan, $metode) {
            $layanan->lunasiBiayaKamar($r->fresh(), $metode, $this->fo);
            $layanan->checkIn($r->fresh(), array_filter($penempatan), false, null, $this->fo, $r->perluBukti() ? $r->kodeBuktiMentah() : null);
        });

        return $r->fresh();
    }

    /** Rombongan instansi: pengajuan, disetujui Manager, check-in dengan kode bukti, check-out menjadi nota kredit (piutang). */
    private function menginapInstansi(Institution $i, string $pic, Carbon $masuk, Carbon $keluar, int $kamar): Reservation
    {
        $layanan = app(ReservasiService::class);
        $orang = $this->pelangganInstansi($pic, $i);
        $pilih = $this->kamarBebas($masuk, $keluar, $kamar);
        $r = WaktuDemo::pada($masuk->copy()->subDays(3)->setTime(10, 0), function () use ($layanan, $orang, $i, $masuk, $keluar, $kamar, $pilih) {
            $r = $layanan->ajukanInstansi($orang, $i, $masuk, $keluar, $kamar, 'Kunjungan kerja (demo)', self::PENANDA.': rombongan instansi');
            // Harga dasar tipe kamar per malam, tanpa potongan (seperti panel Tinjau dan setujui)
            $kamarDipilih = $pilih->map(fn (Room $k) => ['room_id' => $k->id, 'price' => (float) $k->roomType->base_price])->all();
            // Data demo rombongan kredit: instansi terverifikasi dan surat dianggap dilihat (Institution::bolehKredit)
            if (! $i->terverifikasi()) {
                $i->update(['verified_at' => now(), 'verified_by' => $this->manager->id, 'verification_note' => self::PENANDA.': verifikasi instansi']);
            }
            // Verifikasi dua tingkat: PIC demo dikonfirmasi sebagai pegawai instansi (Institution::hakPenuh)
            if (! $orang->picDikonfirmasiUntuk($i)) {
                $orang->update(['pic_confirmed_at' => now(), 'pic_confirmed_by' => $this->manager->id, 'pic_confirmed_institution_id' => $i->id,
                    'pic_confirmation_note' => self::PENANDA.': konfirmasi PIC']);
            }
            $layanan->setujui($r, $i, $kamarDipilih, null, 'satu_nota', self::PENANDA, $this->manager, suratDilihat: true);

            return $r;
        });
        // Semua reservasi instansi membayar uang muka setelah disetujui: transfer ke rekening wisma, dicatat Manager
        WaktuDemo::pada($masuk->copy()->subDay()->setTime(10, 0), fn () => app(PembayaranService::class)->catatManual(
            app(FolioService::class)->notaMenginap($r->fresh()), (float) $r->fresh()->dp_amount_required, 'bank_transfer', 'settlement', $this->manager, self::PENANDA.': uang muka instansi'));
        $saat = $masuk->copy()->setTimeFromTimeString(str_replace('.', ':', ReservasiService::jamCheckIn()));
        WaktuDemo::pada($saat, fn () => $layanan->checkIn($r->fresh(), [], false, null, $this->fo, $r->fresh()->kodeBuktiMentah()));
        $this->checkOut($r, null, true);

        return $r->fresh();
    }

    /**
     * Check-out semua kamar pada jam check-out tanggal keluar (sekarang bila lebih awal, tanpa biaya terlambat). Sisa nota
     * tamu umum dilunasi dengan $metode; nota kredit instansi menjadi piutang.
     */
    private function checkOut(Reservation $r, ?string $metode, bool $bersihkan): void
    {
        $r = $r->fresh('rooms');
        $baris = $r->rooms->where('status', 'checked_in');
        $ids = $baris->pluck('id')->all();
        $saat = FolioService::batasKeluar($baris->sortBy('check_out_date')->last())->min(now()->subMinutes(2));
        $folio = app(FolioService::class);
        $checkOut = app(CheckOutService::class);

        WaktuDemo::pada($saat, function () use ($r, $ids, $saat, $metode, $folio, $checkOut) {
            foreach (ServiceOrder::whereIn('reservation_room_id', $ids)->whereIn('status', ['pending', 'in_progress', 'ready'])->get() as $o) {
                $o->update(['status' => 'delivered']);
            }
            $f = $folio->rincian($r, $saat, ['kamar' => $ids, 'bebas_terlambat' => $ids]);
            foreach ($f['nota'] as $jenis => $ringkas) {
                if ($metode === null || $ringkas['termin'] !== 'immediate' || $ringkas['sisa'] <= 0) {
                    continue;
                }
                $nota = $checkOut->siapkanNota($r, $jenis, $this->fo);
                app(PembayaranService::class)->catatManual($nota, (float) $ringkas['sisa'], $metode, 'settlement', $this->fo, self::PENANDA.': pelunasan');
            }
            $checkOut->proses($r->fresh(), $ids, ['ktp_kembali' => true, 'bebas_terlambat' => $ids], $this->fo);
        });

        if ($bersihkan) {
            foreach (Room::whereIn('id', $baris->pluck('room_id'))->get() as $room) {
                $this->bersihkan($room, $saat);
            }
        }
    }

    /** Makanan dan laundry ke kamar (tagihan kamar), sampai diserahkan; menu sama setiap kunjungan supaya pola terbaca. */
    private function layananKamar(Reservation $r): void
    {
        $rr = $r->fresh()->rooms()->where('status', 'checked_in')->first();
        if (! $rr) {
            return;
        }
        $makanan = app(PesananMakananService::class);
        if ($menu = $this->menu()) {
            $o = $makanan->buatDariKasir([['id' => $menu->id, 'qty' => 2]], $rr, null, 'room_service', true, null, self::PENANDA.': makan malam', $this->fo);
            $makanan->mulai($o);
            $makanan->siap($o->fresh());
            $makanan->serahkan($o->fresh());
        }
        if (LaundryService::layanan()) {
            $laundry = app(LaundryService::class);
            $l = $laundry->terima($r->customer, $rr, true, 3, self::PENANDA.': laundry', $this->fo);
            $laundry->timbang($l, 3.2, $this->fo);
            $laundry->siap($l->fresh());
            $laundry->serahkan($l->fresh());
        }
    }

    /** Pesanan kasir tamu luar dibayar di tempat dengan $metode, lalu disiapkan dan diserahkan. */
    private function pesananLuar(Customer $c, string $metode): ?ServiceOrder
    {
        $menu = $this->menu();
        if (! $menu) {
            return null;
        }
        $makanan = app(PesananMakananService::class);
        $o = $makanan->buatDariKasir([['id' => $menu->id, 'qty' => 2]], null, $c, 'dine_in', false, $metode, self::PENANDA.': tamu luar', $this->fo);
        $makanan->mulai($o);
        $makanan->siap($o->fresh());
        $makanan->serahkan($o->fresh());

        return $o->fresh();
    }

    /** Sewa aula tamu umum pada $hari: diajukan seminggu sebelumnya, disetujui Manager, lunas transfer, lalu selesai. */
    private function aulaLunas(Carbon $hari): ?HallBooking
    {
        $hall = Hall::where('is_active', true)->orderBy('id')->first();
        if (! $hall) {
            return null;
        }
        $aula = app(AulaService::class);
        $mulai = $hari->copy()->setTime(9, 0);
        $b = WaktuDemo::pada($hari->copy()->subDays(7)->setTime(10, 0), function () use ($aula, $hall, $mulai) {
            $b = $aula->ajukan($this->pelanggan('Yayasan Demo Pendidikan'), $hall, $mulai, $mulai->copy()->setTime(15, 0), 40, 'Seminar pendidikan (demo)',
                self::PENANDA.': sewa aula lunas', $this->manager);
            $aula->setujui($b, 1500000, null, self::PENANDA, $this->manager);

            return $b->fresh();
        });
        WaktuDemo::pada($hari->copy()->subDays(6)->setTime(11, 0), fn () => app(PembayaranService::class)
            ->catatManual($b->invoice, (float) $b->invoice->sisa(), 'cash', 'settlement', $this->fo, self::PENANDA.': sewa aula'));
        // Acara berakhir pukul 15.00 dan sudah lunas: penjadwal menandainya selesai
        WaktuDemo::pada($hari->copy()->setTime(16, 0), fn () => $aula->selesaikanOtomatis());

        return $b->fresh();
    }

    /**
     * Uang muka reservasi online lewat VA, diterapkan seperti notifikasi Midtrans yang sudah settlement
     * (PembayaranMidtrans::terapkan), tanpa permintaan ke Midtrans.
     */
    private function bayarUangMukaOnline(Reservation $r): void
    {
        $id = 'WT-RSV'.Str::after($r->reservation_code, 'RSV-').'-DP-'.Str::upper(Str::random(6));
        app(PembayaranMidtrans::class)->terapkan([
            'order_id' => $id, 'transaction_status' => 'settlement', 'gross_amount' => (string) $r->fresh()->jumlahBayar(),
            'payment_type' => 'bank_transfer', 'va_numbers' => [['bank' => 'bca', 'va_number' => '12345'.random_int(100000, 999999)]],
            'transaction_id' => (string) Str::uuid(), 'transaction_time' => now()->toDateTimeString(), 'settlement_time' => now()->toDateTimeString(),
        ]);
        Payment::where('midtrans_order_id', $id)->update(['note' => self::PENANDA.': uang muka VA (simulasi)']);
    }

    /**
     * Kamar aktif berstatus Siap yang bebas pada rentang itu, sebanyak $n (bila $tipe diisi, tipe itu didahulukan).
     *
     * @return Collection<int, Room>
     */
    private function kamarBebas(Carbon $masuk, Carbon $keluar, int $n, ?int $tipe = null): Collection
    {
        $bebas = app(KetersediaanKamar::class)->kamarBebas($masuk, $keluar)
            ->filter(fn ($k) => ($k->status instanceof RoomStatus ? $k->status : RoomStatus::tryFrom((string) $k->status)) === RoomStatus::Available)
            ->sortBy(fn ($k) => [$tipe && $k->room_type_id !== $tipe ? 1 : 0, strlen($k->room_number), $k->room_number])->values();
        if ($bebas->count() < $n) {
            throw new RuntimeException("Kamar Siap yang bebas {$masuk->toDateString()}–{$keluar->toDateString()} kurang dari {$n}.");
        }

        return Room::whereIn('id', $bebas->take($n)->pluck('id'))->get()->sortBy(fn ($k) => $bebas->search(fn ($b) => $b->id === $k->id))->values();
    }

    private function tipeTersedia(): int
    {
        return (int) $this->kamarBebas(today()->addDays(30), today()->addDays(31), 1)->first()->room_type_id;
    }

    /** Menu kafe yang tersedia dan berharga tetap (sama setiap kali supaya pola pesanan pelanggan terbaca). */
    private function menu(): ?Service
    {
        return Service::menuKafe()->where('is_sold_out', false)->whereNotNull('price')->where('price', '>', 0)->orderBy('id')->first();
    }

    private function pelanggan(string $nama, ?Institution $instansi = null): Customer
    {
        $this->nomor++;

        return Customer::create([
            'full_name' => $nama, 'phone' => self::AWALAN_HP.$this->nomor, 'email' => Str::slug($nama, '.').'.'.$this->nomor.self::DOMAIN,
            'institution_id' => $instansi?->id, 'is_active' => true,
        ]);
    }

    /** Narahubung instansi demo dipakai ulang untuk tiap rombongannya. */
    private function pelangganInstansi(string $nama, Institution $i): Customer
    {
        return Customer::where('institution_id', $i->id)->where('full_name', $nama)->first() ?? tap($this->pelanggan($nama, $i), function ($c) use ($i) {
            $i->update(['primary_contact_id' => $c->id]);
        });
    }

    private function instansi(string $kode, string $nama, string $skema, int $hariTempo): Institution
    {
        return Institution::create([
            'code' => self::AWALAN_INSTANSI.$kode, 'name' => $nama, 'address' => self::PENANDA.': alamat instansi demo',
            'phone' => self::AWALAN_HP.(++$this->nomor), 'email' => 'tagihan.'.Str::lower($kode).self::DOMAIN,
            'default_billing_scheme' => $skema, 'billing_day' => $skema === 'monthly_fixed_date' ? 25 : null, 'due_days' => $hariTempo,
        ]);
    }

    /** Kosong-kotor → Sedang dibersihkan → Siap oleh Housekeeping, satu dan dua jam setelah check-out. */
    private function bersihkan(Room $room, Carbon $saat): void
    {
        $room = $room->fresh();
        if (! $this->hk || $room->status !== RoomStatus::VacantDirty) {
            return;
        }
        foreach ([[RoomStatus::Cleaning, 60], [RoomStatus::Available, 90]] as [$status, $menit]) {
            $waktu = $saat->copy()->addMinutes($menit)->min(now()->subMinute());
            WaktuDemo::pada($waktu, function () use ($room, $status) {
                app(RoomStatusService::class)->change($room->fresh(), $status, self::PENANDA.': dibersihkan', $this->hk);
                app(TugasHousekeepingService::class)->sinkron($room->fresh(), $room->fresh()->status, $this->hk);
            });
        }
    }

    /** Kamar yang masih ditempati tamu demo saat --hapus: kembali Siap lewat jalur status yang sah. */
    private function keSiap(Room $room, ?User $fo): void
    {
        $jalur = match ($room->status) {
            RoomStatus::OccupiedClean => [RoomStatus::OccupiedDirty, RoomStatus::Cleaning, RoomStatus::Available],
            RoomStatus::OccupiedDirty, RoomStatus::VacantDirty => [RoomStatus::Cleaning, RoomStatus::Available],
            RoomStatus::Cleaning => [RoomStatus::Available],
            default => [],
        };
        foreach ($jalur as $status) {
            try {
                app(RoomStatusService::class)->change($room->fresh(), $status, self::PENANDA.': data demo dihapus', $this->hk ?? $fo);
            } catch (Throwable) {
                return;
            }
        }
    }

    /** Nota yang dibuat layanan dengan catatannya sendiri ikut diberi penanda. */
    private function tandaiNota(): void
    {
        $pelanggan = $this->pelangganDemo()->pluck('id');
        $instansi = Institution::where('code', 'like', self::AWALAN_INSTANSI.'%')->pluck('id');
        Invoice::where(fn ($q) => $q->whereIn('customer_id', $pelanggan)->orWhereIn('institution_id', $instansi))
            ->where(fn ($q) => $q->whereNull('note')->orWhere('note', 'not like', '%'.self::PENANDA.'%'))->get()
            ->each(fn (Invoice $n) => $n->update(['note' => mb_substr(collect([$n->note, self::PENANDA])->filter()->join(' · '), 0, 255)]));
        ServiceOrder::whereIn('customer_id', $pelanggan)->where(fn ($q) => $q->whereNull('note')->orWhere('note', 'not like', '%'.self::PENANDA.'%'))->get()
            ->each(fn (ServiceOrder $o) => $o->update(['note' => mb_substr(collect([$o->note, self::PENANDA])->filter()->join(' · '), 0, 255)]));
    }

    /* ======================= Keluaran ======================= */

    private function catat(string $kode, string $judul, string $data, string $halaman): void
    {
        $this->hasil[$kode] = [$judul, $data, $halaman];
    }

    private function tampilkan(): void
    {
        $email = fn (string $peran) => User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('code', $peran))->orderBy('id')->value('email') ?? '-';
        $akun = [
            'a' => 'Front Office '.$email('front_office'), 'd6a' => 'Front Office '.$email('front_office').', Manager '.$email('manager'),
            'd6b' => 'Manager '.$email('manager'), 'd6c' => 'Manager '.$email('manager').', Front Office '.$email('front_office'),
            'd6d' => 'Manager '.$email('manager'), 'd6e' => 'Manager '.$email('manager'), 'd6h' => 'Front Office '.$email('front_office').', lalu Manager '.$email('manager'),
            'd6i' => 'Admin '.$email('admin').', Manager, Front Office, Housekeeping '.$email('housekeeping').', F&B '.$email('fnb'),
            'hk' => 'Housekeeping '.$email('housekeeping').', Manager '.$email('manager'),
        ];
        $urut = ['a', 'd6a', 'd6b', 'd6c', 'd6d', 'd6e', 'd6h', 'd6i', 'hk'];
        $this->info('Data demo Hari Kamis disiapkan ('.now()->translatedFormat('l, j M Y H.i').' WITA). Penanda: '.self::PENANDA.'.');
        $this->table(['Kode', 'Bagian', 'Data yang dibuat', 'Akun demo', 'Halaman'], collect($urut)->filter(fn ($k) => isset($this->hasil[$k]))
            ->map(fn ($k) => [$k, $this->hasil[$k][0], Str::limit($this->hasil[$k][1], 160), $akun[$k] ?? '-', $this->hasil[$k][2]])->values()->all());
        $this->newLine();
        $this->line('Jalankan php artisan schedule:work di terminal lain.');
        $this->line('Untuk menghapus: php artisan demo:kamis --hapus');
    }
}
