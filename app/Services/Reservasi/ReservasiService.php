<?php

namespace App\Services\Reservasi;

use App\Enums\RoomStatus;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationLog;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\ServiceOrder;
use App\Models\Setting;
use App\Models\User;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Kamar\RoomStatusService;
use App\Services\Kamar\SaranKamar;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\PengembalianDana;
use App\Services\Layanan\PesananMakananService;
use App\Services\Pelanggan\ProfilPelanggan;
use App\Services\SmartCleaning\TugasHousekeepingService;
use App\Support\KetentuanReservasi;
use App\Support\KunciAksi;
use App\Support\Nomor;
use App\Support\Pelanggan;
use App\Support\PilihanKamar;
use App\Support\TokenAkses;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semua perubahan reservasi lewat kelas ini: membuat (online, langsung, instansi), menyetujui, mengubah tanggal,
 * membatalkan, check-in, perpanjangan, dan pindah kamar. Setiap perubahan dibungkus transaksi dan dicatat
 * di reservation_logs. Angka aturan (uang muka, batas bayar, jam check-in, pembatalan) dibaca dari settings.
 */
class ReservasiService
{
    public const MAKS_MALAM = 30;

    /** Batas malam pengajuan instansi (form /instansi, pengajuan oleh staf, ajukanInstansi); satu-satunya tempat angka ini. */
    public const MAKS_MALAM_INSTANSI = 180;

    /** Awalan log perubahan reservasi gabungan (tanggal, tipe kamar, jenis kasur, jumlah tamu). */
    public const AWALAN_UBAH = 'Reservasi diubah: ';

    /** Kamar habis saat disimpan (pemesanan bersamaan): "Maaf, Family Room · King Bed baru saja dipesan tamu lain. ..." */
    public const BARU_SAJA_DIPESAN = 'baru saja dipesan tamu lain. Silakan pilih jenis kasur atau tanggal lain.';

    /** Check-in reservasi instansi yang uang mukanya belum dibayar (pending_payment). */
    public const UANG_MUKA_BELUM = 'Uang muka belum dibayar.';

    public function __construct(
        private KetersediaanKamar $ketersediaan,
        private NotaService $nota,
        private RoomStatusService $statusKamar,
        private TambahanKamar $tambahan,
    ) {}

    /** Batas waktu pengelola memproses pengajuan instansi, jam sejak dikirim (teks PIC, kartu, dasbor, pengingat Manager). */
    public const JAM_PROSES_PENGAJUAN = 24;

    /** Penanda log pengingat sekali per pengajuan (reservation_logs, tanpa kolom baru). */
    public const LOG_PENGINGAT_PENGAJUAN = 'Pengingat Manager: pengajuan belum diproses lewat 24 jam';

    /** "1 × 24 jam" (atau "36 jam" bila bukan kelipatan 24). */
    public static function teksJamProses(): string
    {
        $jam = self::JAM_PROSES_PENGAJUAN;

        return $jam % 24 === 0 ? ($jam / 24).' × 24 jam' : $jam.' jam';
    }

    /** Pesan "pengajuan diterima" (WA/email): pengajuan belum menahan kamar. */
    public static function teksBelumMenahanKamar(): string
    {
        return 'Pengajuan belum menahan kamar. Kamar baru ditahan setelah disetujui pengelola, paling lambat '.self::teksJamProses()
            .'. Setelah disetujui, Anda membayar uang muka untuk mengamankan kamar.';
    }

    /** Halaman status pengajuan: "Kamar belum ditahan. Pengelola memproses pengajuan paling lambat 1 × 24 jam sejak dikirim (…)." */
    public static function teksKamarBelumDitahan(Reservation $r): string
    {
        return 'Kamar belum ditahan. Pengelola memproses pengajuan paling lambat '.self::teksJamProses().' sejak dikirim ('
            .self::teksWaktu(CarbonImmutable::parse($r->created_at ?? now())).').';
    }

    /** Batas proses pengajuan: waktu dikirim (reservations.created_at) + JAM_PROSES_PENGAJUAN. */
    public static function batasProsesPengajuan(Reservation $r): CarbonImmutable
    {
        return CarbonImmutable::parse($r->created_at ?? now())->addHours(self::JAM_PROSES_PENGAJUAN);
    }

    /** Pengajuan instansi yang belum diputuskan dan sudah melewati batas proses. */
    public static function pengajuanLewatBatasProses(Reservation $r): bool
    {
        return $r->status === 'waiting_approval' && now()->gte(self::batasProsesPengajuan($r));
    }

    /** "Menunggu 5 jam", "Menunggu 1 hari 3 jam", "Menunggu 20 menit". */
    public static function teksLamaMenunggu(Reservation $r): string
    {
        $menit = max(0, (int) CarbonImmutable::parse($r->created_at ?? now())->diffInMinutes(now()));
        [$hari, $jam] = [intdiv($menit, 1440), intdiv($menit % 1440, 60)];

        return 'Menunggu '.match (true) {
            $hari > 0 => $hari.' hari'.($jam > 0 ? ' '.$jam.' jam' : ''),
            $jam > 0 => $jam.' jam',
            default => max(1, $menit).' menit',
        };
    }

    /**
     * Pengajuan instansi yang baru melewati batas proses dan belum pernah diingatkan: dicatat di reservation_logs
     * (LOG_PENGINGAT_PENGAJUAN) supaya pengingat Manager hanya terkirim sekali. Pengajuan yang sudah diputuskan tidak ikut.
     *
     * @return list<Reservation>
     */
    public function tandaiPengajuanPerluPengingat(): array
    {
        $hasil = [];
        Reservation::where('status', 'waiting_approval')->whereHas('request')
            ->where('created_at', '<=', now()->subHours(self::JAM_PROSES_PENGAJUAN))
            ->whereDoesntHave('logs', fn ($q) => $q->where('note', self::LOG_PENGINGAT_PENGAJUAN))
            ->orderBy('created_at')->get()
            ->each(function (Reservation $r) use (&$hasil) {
                $baru = DB::transaction(function () use ($r) {
                    $kini = Reservation::whereKey($r->id)->lockForUpdate()->first();
                    if (! $kini || $kini->status !== 'waiting_approval' || $kini->logs()->where('note', self::LOG_PENGINGAT_PENGAJUAN)->exists()) {
                        return false;
                    }
                    $this->catat($kini, null, null, self::LOG_PENGINGAT_PENGAJUAN);

                    return true;
                });
                if ($baru) {
                    $hasil[] = $r;
                }
            });

        return $hasil;
    }

    /* ======================== Pengaturan ======================== */

    public static function persenUangMuka(): int
    {
        return (int) Setting::get('dp_min_percent', 50);
    }

    public static function jamBatasBayar(): int
    {
        return (int) Setting::get('dp_due_hours', 24);
    }

    /*
     * Aturan instansi (database/sql/struktur-dan-data-tetap.sql): uang muka = biaya dp_instansi_nights malam pertama
     * (bawaan 7; menginap tidak lebih dari itu = lunas di muka), batas bayar dp_instansi_due_hours jam sejak disetujui
     * (bawaan 72), batal gratis sampai instansi_free_cancel_days × 24 jam sebelum jam check-in (bawaan 7; sesudahnya uang
     * muka hangus). Aturan batal hanya untuk instansi yang disetujui sejak instansi_rule_since (tanpa baris:
     * config wisma.aturan_instansi_sejak, waktu kode ini dipasang); yang disetujui sebelumnya memakai aturan lama.
     */

    /** Jumlah malam pertama yang dibayar di muka oleh instansi (dp_instansi_nights, bawaan 7). */
    public static function malamUangMukaInstansi(): int
    {
        return max(1, (int) Setting::get('dp_instansi_nights', 7));
    }

    /** Batas bayar uang muka instansi sejak disetujui, dalam jam (dp_instansi_due_hours, bawaan 72). */
    public static function jamBatasBayarInstansi(): int
    {
        return (int) Setting::get('dp_instansi_due_hours', 72);
    }

    /** Batas batal gratis instansi, hari sebelum jam check-in (instansi_free_cancel_days, bawaan 7). */
    public static function hariBatalGratisInstansi(): int
    {
        return (int) Setting::get('instansi_free_cancel_days', 7);
    }

    /** Aturan uang muka dan batal instansi berlaku untuk persetujuan sejak waktu ini. */
    public static function aturanInstansiSejak(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) (Setting::get('instansi_rule_since') ?: config('wisma.aturan_instansi_sejak', '2026-12-01 00:00:00')));
    }

    /**
     * Waktu reservasi disetujui: log pertama berstatus pending_payment/confirmed (persetujuan Manager atau Reservasi instansi
     * langsung). Belum ada log (sedang disetujui di transaksi yang sama): sekarang.
     */
    public static function waktuDisetujui(Reservation $r): CarbonImmutable
    {
        $waktu = $r->relationLoaded('logs')
            ? $r->logs->where('event_type', 'status_change')->whereIn('status', ['pending_payment', 'confirmed'])->min(fn ($l) => $l->changed_at?->format('Y-m-d H:i:s'))
            : $r->logs()->where('event_type', 'status_change')->whereIn('status', ['pending_payment', 'confirmed'])->min('changed_at');

        return $waktu ? CarbonImmutable::parse($waktu) : CarbonImmutable::now();
    }

    /** Reservasi instansi yang disetujui sejak aturanInstansiSejak(): aturan batal gratis instansi berlaku. */
    public static function aturanInstansiBaru(Reservation $r): bool
    {
        return $r->instansi() && self::waktuDisetujui($r)->gte(self::aturanInstansiSejak());
    }

    /** Batas batal gratis instansi: jam check-in tanggal masuk dikurangi instansi_free_cancel_days × 24 jam. */
    public static function batasBatalGratisInstansi(Reservation $r): ?CarbonImmutable
    {
        $masuk = $r->loadMissing('rooms', 'request')->masuk();

        return $masuk ? self::jamCheckInPada($masuk)->subHours(24 * self::hariBatalGratisInstansi()) : null;
    }

    /** Jam check-in pada tanggal $masuk, misalnya 2026-12-20 14:00. */
    public static function jamCheckInPada(CarbonInterface $masuk): CarbonImmutable
    {
        return self::padaJamCheckIn($masuk, 0);
    }

    /** Disetujui setelah batas batal gratis (kurang dari N hari sebelum kedatangan): tidak ada masa batal gratis. */
    public static function tanpaBatalGratis(Reservation $r): bool
    {
        $batas = self::batasBatalGratisInstansi($r);

        return $batas !== null && self::waktuDisetujui($r)->gte($batas);
    }

    /** "Tidak ada batal gratis karena kurang dari 7 hari sebelum kedatangan." */
    public static function teksTanpaBatalGratis(): string
    {
        return 'Tidak ada batal gratis karena kurang dari '.self::hariBatalGratisInstansi().' hari sebelum kedatangan.';
    }

    /** "Sel, 13 Des 2026 14.00 WITA" */
    public static function teksWaktuSingkat(CarbonInterface $t): string
    {
        return $t->translatedFormat('D, j M Y').' '.$t->format('H.i').' WITA';
    }

    /**
     * Kalimat pembatalan reservasi instansi aturan baru (halaman status PIC, pesan persetujuan, dialog batal PIC dan staf):
     * "Batal gratis sampai Sel, 13 Des 2026 14.00 WITA. Uang muka dikembalikan penuh.", atau setelah batas (dan bila tidak ada
     * masa batal gratis) "Uang muka Rp X tidak dikembalikan bila dibatalkan." X = uang muka yang dibayar, atau yang
     * ditagih bila belum dibayar.
     */
    public static function teksBatalInstansi(Reservation $r, ?CarbonInterface $kini = null): string
    {
        $batas = self::batasBatalGratisInstansi($r);
        if (! $batas) {
            return '';
        }
        $dp = $r->dpDibayar() > 0 ? $r->dpDibayar() : (float) $r->dp_amount_required;
        $hangus = $dp > 0 ? 'Uang muka '.self::rp($dp).' tidak dikembalikan bila dibatalkan.' : '';
        if (self::tanpaBatalGratis($r)) {
            return trim(self::teksTanpaBatalGratis().' '.$hangus);
        }
        if (($kini ?? now())->lte($batas)) {
            return 'Batal gratis sampai '.self::teksWaktuSingkat($batas).'.'.($dp > 0 ? ' Uang muka dikembalikan penuh.' : '');
        }

        return trim('Batas batal gratis ('.self::teksWaktuSingkat($batas).') sudah lewat. '.$hangus);
    }

    /**
     * Uang muka instansi: biaya malam pertama sampai dp_instansi_nights malam tiap baris kamar (harga per malam setelah
     * potongan, potongan nominal dibagi rata per malam, ditambah Extra bed/Sarapan tambahan per malam), paling banyak total
     * nota menginap. Semua kamar menginap tidak lebih dari N malam: sama dengan total nota (lunas di muka).
     */
    public function uangMukaInstansi(Reservation $r, ?float $total = null): float
    {
        if ($total === null) {
            $r->unsetRelation('stayInvoice');
            $total = (float) (app(FolioService::class)->notaMenginap($r)?->total_amount ?? 0);
        }
        $n = self::malamUangMukaInstansi();
        $baris = $r->rooms()->get()->filter(fn (ReservationRoom $b) => $b->ditagih());
        if ($baris->every(fn (ReservationRoom $b) => $b->malam() <= $n)) {
            return $total;
        }
        $dp = $baris->sum(function (ReservationRoom $b) use ($n) {
            $malam = $b->malam();
            $k = min($malam, $n);
            if ($k <= 0) {
                return 0.0;
            }
            $kotor = (float) $b->price_per_night * $k;
            $potong = match ($b->discount_type) {
                'percent' => round($kotor * (float) $b->discount_value / 100),
                'amount' => min($kotor, round((float) $b->discount_value * $k / $malam)),
                default => 0.0,
            };

            return $kotor - $potong + $this->tambahan->biayaPerMalam($b) * $k;
        });

        return min($total, round($dp));
    }

    /** Uang muka instansi menutup seluruh nota menginap (menginap tidak lebih dari dp_instansi_nights malam). */
    public static function lunasDiMukaInstansi(Reservation $r): bool
    {
        $total = (float) $r->stayInvoice?->total_amount;

        return $total > 0 && (float) $r->dp_amount_required >= $total;
    }

    /** "Uang muka = biaya 7 malam pertama" atau "Lunas di muka (menginap paling lama 7 malam)"; null bila bukan aturan instansi baru. */
    public static function keteranganUangMukaInstansi(Reservation $r): ?string
    {
        if (! self::aturanInstansiBaru($r) || (float) $r->dp_amount_required <= 0) {
            return null;
        }
        $n = self::malamUangMukaInstansi();

        return self::lunasDiMukaInstansi($r) ? "Lunas di muka (menginap paling lama {$n} malam)" : "Uang muka = biaya {$n} malam pertama";
    }

    /** Label nominal uang muka: "Uang muka 50%" (tamu online, instansi aturan lama), "Uang muka 7 malam pertama", atau "Pelunasan di muka". */
    public static function labelUangMuka(Reservation $r): string
    {
        if (! self::aturanInstansiBaru($r)) {
            return 'Uang muka '.self::persenUangMuka().'%';
        }

        return self::lunasDiMukaInstansi($r) ? 'Pelunasan di muka' : 'Uang muka '.self::malamUangMukaInstansi().' malam pertama';
    }

    /**
     * Batas bayar uang muka: yang lebih awal antara $jam jam setelah memesan/disetujui (bawaan jamBatasBayar(), tamu online
     * 24; instansi memakai jamBatasBayarInstansi()) dan jam check-in pada hari kedatangan. Memesan untuk hari ini setelah
     * jam check-in: 1 jam setelah memesan.
     */
    public static function batasBayarUangMuka(CarbonInterface $masuk, ?CarbonInterface $dipesan = null, ?int $jam = null): CarbonImmutable
    {
        $dipesan = CarbonImmutable::instance($dipesan ?? now());
        $jamMasuk = self::padaJamCheckIn($masuk, 0);
        if ($jamMasuk->lte($dipesan)) {
            return $dipesan->addHour();
        }

        return $dipesan->addHours($jam ?? self::jamBatasBayar())->min($jamMasuk);
    }

    /** Batas bayar uang muka instansi: aturan batasBayarUangMuka dengan jamBatasBayarInstansi(). */
    public static function batasBayarUangMukaInstansi(CarbonInterface $masuk, ?CarbonInterface $disetujui = null): CarbonImmutable
    {
        return self::batasBayarUangMuka($masuk, $disetujui, self::jamBatasBayarInstansi());
    }

    /** "Bayar paling lambat Selasa, 6 Okt 2026 pukul 14.00 WITA; lewat dari itu reservasi dibatalkan otomatis." */
    public static function teksBatasBayar(CarbonInterface $batas): string
    {
        return 'Bayar paling lambat '.self::teksWaktu($batas).'; lewat dari itu reservasi dibatalkan otomatis.';
    }

    /** "14.00" */
    public static function jamCheckIn(): string
    {
        return str_replace(':', '.', substr((string) Setting::get('check_in_time', '14:00'), 0, 5));
    }

    /** "12.00" */
    public static function jamCheckOut(): string
    {
        return str_replace(':', '.', substr((string) Setting::get('check_out_time', '12:00'), 0, 5));
    }

    /** "06.00": tamu yang tiba mulai jam ini boleh early check-in bila kamarnya sudah Siap. */
    public static function jamEarlyCheckIn(): string
    {
        return str_replace(':', '.', substr((string) Setting::get('early_check_in_from', '06:00'), 0, 5));
    }

    /**
     * Tanggal masuk paling awal untuk walk-in: kemarin bila sekarang sebelum jam early check-in (tamu yang datang pukul
     * 01.00 dihitung menginap mulai malam sebelumnya, sehingga bisa langsung check-in), selain itu hari ini.
     */
    public static function masukPalingAwalLangsung(): CarbonImmutable
    {
        return now()->format('H:i') < str_replace('.', ':', self::jamEarlyCheckIn()) ? today()->subDay()->toImmutable() : today()->toImmutable();
    }

    /** Kalimat untuk tamu di halaman reservasi dan pesan konfirmasi. */
    public static function teksEarlyCheckIn(): string
    {
        return 'Early check-in mulai pukul '.self::jamEarlyCheckIn().', bila kamar sudah siap.';
    }

    /**
     * Masa check-in pada hari kedatangan menurut jam sekarang: 'normal' mulai check_in_time, 'early' mulai
     * early_check_in_from sampai sebelum check_in_time, dan 'terlalu_pagi' sebelum early_check_in_from.
     *
     * @return 'normal'|'early'|'terlalu_pagi'
     */
    public static function masaCheckIn(): string
    {
        $jam = now()->format('H:i');

        return match (true) {
            $jam >= str_replace('.', ':', self::jamCheckIn()) => 'normal',
            $jam >= str_replace('.', ':', self::jamEarlyCheckIn()) => 'early',
            default => 'terlalu_pagi',
        };
    }

    public static function hariMinimalBatal(): int
    {
        // Bawaan 0: pengembalian uang muka bila batal paling lambat H-1 pukul jam check-in (BAB 3.1.2), sama dengan batas ubah tanggal
        return (int) Setting::get('cancellation_min_days', 0);
    }

    /** Ubah tanggal oleh tamu paling lambat N hari sebelum kedatangan, pukul jam check-in (bawaan 1 = H-1). */
    public static function hariMinimalUbah(): int
    {
        return (int) Setting::get('reschedule_min_days', 1);
    }

    /** Tanggal masuk baru saat ubah tanggal oleh tamu paling lambat N hari setelah tanggal masuk awal. */
    public static function hariMaksUbah(): int
    {
        return (int) Setting::get('reschedule_max_days', 30);
    }

    public static function persenPengembalian(): int
    {
        return (int) Setting::get('cancellation_refund_percent', 100);
    }

    /** Persentase pengembalian uang muka reservasi ini sebelum batas: instansi aturan baru selalu 100 (batal gratis). */
    public static function persenPengembalianUntuk(Reservation $r): int
    {
        return self::aturanInstansiBaru($r) ? 100 : self::persenPengembalian();
    }

    /** "dikembalikan penuh" (100%), atau "dikembalikan 50%" bila cancellation_refund_percent diubah di bawah 100. */
    public static function teksKembali(?Reservation $r = null): string
    {
        $persen = $r ? self::persenPengembalianUntuk($r) : self::persenPengembalian();

        return $persen >= 100 ? 'dikembalikan penuh' : "dikembalikan {$persen}%";
    }

    /** Uang muka tamu online dari total (dp_min_percent); $persen untuk persentase lain. Instansi memakai uangMukaInstansi(). */
    public function uangMuka(float $total, ?int $persen = null): float
    {
        return round($total * ($persen ?? self::persenUangMuka()) / 100);
    }

    /* ======================== A. Reservasi online ======================== */

    /**
     * Reservasi online tamu perorangan: berstatus menunggu uang muka sampai pembayaran Midtrans berhasil.
     *
     * Uang muka dihitung dari total kamar ditambah Extra bed dan Sarapan tambahan (TambahanKamar).
     * Setiap kamar langsung mendapat nomor kamar fisik dengan jenis kasur pilihan tamu (nomor terkecil yang bebas; kamar
     * langganan pemesan didahulukan untuk satu kamar bila tipe dan kasurnya sama serta kosong), jadi jenis kasurnya terjamin.
     * Jumlah tamu per kamar diperiksa dengan kapasitas jenis kasur kamar itu (RoomType::muatKasur:
     * minimal 1 dewasa, dewasa maks dan total orang, ditambah extra bed yang dipilih); kamar tanpa pilihan kasur mendapat jenis
     * kasur terkecil yang muat untuk tamunya.
     *
     * @param  array<int, int>  $pesanan  id tipe kamar => jumlah kamar
     * @param  array<int, list<array{extra?: int, sarapan?: int}>>  $tambahan  id tipe kamar => pilihan tambahan per kamar, urut kamar
     * @param  array<int, list<string|null>>  $kasur  id tipe kamar => jenis kasur per kamar (Room::BED_TYPES), urut kamar
     * @param  array<int, list<array{dewasa: int, anak: int}|null>>  $orang  id tipe kamar => tamu per kamar, urut kamar; kosong = tidak diperiksa
     */
    public function buatOnline(Customer $pemesan, CarbonInterface $masuk, CarbonInterface $keluar, array $pesanan, ?string $permintaan = null, array $tambahan = [], array $kasur = [], array $orang = []): Reservation
    {
        $this->periksaTanggal($masuk, $keluar);
        $pesanan = array_filter($pesanan, fn ($n) => $n > 0);
        if ($pesanan === []) {
            throw ValidationException::withMessages(['kamar' => 'Pilih minimal satu kamar.']);
        }

        return $this->transaksiKamar(array_keys($pesanan), function () use ($pemesan, $masuk, $keluar, $pesanan, $permintaan, $tambahan, $kasur, $orang) {
            $tipe = $this->kunciTipe(array_keys($pesanan));
            // Dihitung ulang di dalam transaksi setelah tipe dikunci, bukan memakai hitungan halaman pemesanan
            $this->periksaSisa($tipe, $pesanan, $masuk, $keluar, baruSaja: true);

            // Kamar fisik per kamar yang dipesan, sesuai jenis kasur; tipe sudah dikunci sehingga pemesanan bersamaan antre.
            // Kamar langganan pemesan (kamar yang paling sering ditempati pada kunjungan pribadi) diutamakan untuk kamar pertama bertipe dan berkasur sama
            // bila kosong di semua malam; kamar berikutnya tetap nomor terkecil.
            $langganan = $pemesan->exists ? (app(ProfilPelanggan::class)->untuk($pemesan)['kamar'] ?? null) : null;
            $kamarFisik = [];
            $diambil = [];
            $pilihan = [];
            $pembagian = [];
            $no = 0;
            foreach ($pesanan as $id => $n) {
                for ($i = 0; $i < $n; $i++) {
                    $no++;
                    $jenis = $kasur[$id][$i] ?? null;
                    $tamu = isset($orang[$id][$i]) ? ['dewasa' => (int) $orang[$id][$i]['dewasa'], 'anak' => (int) ($orang[$id][$i]['anak'] ?? 0)] : null;
                    $extra = max(0, (int) ($tambahan[$id][$i]['extra'] ?? 0));
                    $calon = $this->calonKasur($tipe[$id], $jenis, $tamu, $extra);
                    if ($calon === []) {
                        throw ValidationException::withMessages(['kamar' => "{$tipe[$id]->name} tidak punya jenis kasur untuk ".self::teksTamu($tamu).' dalam satu kamar.']);
                    }
                    $room = null;
                    foreach ($calon as $b) {
                        $utamakan = $langganan && (int) $langganan['tipe_id'] === (int) $id && $langganan['kasur'] === $b ? (int) $langganan['id'] : null;
                        if ($room = $this->ketersediaan->ambilKamar($id, $b, $masuk, $keluar, null, $diambil, $utamakan)) {
                            if ($utamakan === (int) $room->id) {
                                $langganan = null;
                            }
                            break;
                        }
                    }
                    if (! $room) {
                        throw ValidationException::withMessages(['kamar' => $jenis
                            ? 'Maaf, '.$tipe[$id]->name.' · '.Room::labelKasur($jenis).' '.self::BARU_SAJA_DIPESAN
                            : "Maaf, {$tipe[$id]->name} ".self::BARU_SAJA_DIPESAN]);
                    }
                    // Tamu melebihi kapasitas kasur: hanya boleh bila extra bed yang dipilih menutup kekurangannya
                    if ($tamu !== null && ! $tipe[$id]->muatKasur($room->bed_type, $tamu['dewasa'], $tamu['anak'], $extra)) {
                        $perlu = $tipe[$id]->extraPerlu($room->bed_type, $tamu['dewasa'], $tamu['anak']);
                        $bisaExtra = $perlu !== null && $perlu <= $this->tambahan->extraTersedia();
                        throw ValidationException::withMessages(['kamar' => Room::labelKasur($room->bed_type).' hanya muat '.$tipe[$id]->teksKapasitas($room->bed_type)
                            .($extra > 0 ? " ditambah {$extra} extra bed" : '').", sedangkan kamar {$no} untuk ".self::teksTamu($tamu).'. '
                            .($bisaExtra ? 'Tambahkan extra bed atau pilih jenis kasur lain.' : 'Silakan pilih jenis kasur lain.')]);
                    }
                    $diambil[] = $room->id;
                    $kamarFisik[$id][$i] = $room;
                    if ($tamu !== null) {
                        $pembagian[] = "Kamar {$no} {$tipe[$id]->name} · ".Room::labelKasur($room->bed_type).": {$tamu['dewasa']} dewasa".($tamu['anak'] > 0 ? " {$tamu['anak']} anak" : '');
                    }
                    $pilihan[$id][$i] = $this->tambahan->periksa($tambahan[$id][$i] ?? [], $tipe[$id], "kamar {$no}", 'tambahan', $room->bed_type, $tamu['dewasa'] ?? null, $tamu['anak'] ?? null);
                }
            }

            $malam = (int) $masuk->diffInDays($keluar);
            $total = collect($pesanan)->sum(fn ($n, $id) => (float) $tipe[$id]->base_price * $malam * $n)
                + collect($pilihan)->flatten(1)->sum(fn ($p) => $this->tambahan->biaya($p, $malam));

            $r = Reservation::create([
                'reservation_code' => Nomor::reservasi(),
                'customer_id' => $pemesan->id,
                'service_billing_scheme' => 'satu_nota',
                'booking_channel' => 'online',
                'status' => 'pending_payment',
                'special_request' => $permintaan,
                'dp_amount_required' => $this->uangMuka($total),
                'dp_due_at' => self::batasBayarUangMuka($masuk),
                'access_token' => $this->tokenUnik(),
            ]);
            foreach ($pesanan as $id => $n) {
                for ($i = 0; $i < $n; $i++) {
                    $this->tambahan->simpan($this->barisKamar($r, $tipe[$id], $kamarFisik[$id][$i], $masuk, $keluar), $r, $pilihan[$id][$i], null);
                }
            }
            $this->notaMenginap($r, null);
            // Pembagian tamu tidak punya kolom sendiri: dicatat sebagai teks di log pembuatan (Reservation::pembagianTamu)
            $this->catat($r, 'pending_payment', null, $pembagian ? Reservation::AWALAN_PEMBAGIAN.implode('; ', $pembagian) : null);
            $this->catatPerubahanPemesan($r);

            return $r;
        });
    }

    /**
     * Jenis kasur yang dicoba untuk satu kamar: pilihan tamu; tanpa pilihan dan tanpa jumlah tamu semua jenis (null);
     * tanpa pilihan dengan jumlah tamu: jenis kasur tipe itu yang muat (dengan extra bed yang dipilih), dari yang terkecil.
     *
     * @return list<string|null>
     */
    private function calonKasur(RoomType $tipe, ?string $jenis, ?array $tamu, int $extra): array
    {
        if ($jenis !== null || $tamu === null) {
            return [$jenis];
        }

        return Room::where('room_type_id', $tipe->id)->where('is_active', true)->distinct()->pluck('bed_type')
            ->filter(fn ($b) => $tipe->muatKasur($b, $tamu['dewasa'], $tamu['anak'], $extra))
            ->sortBy(fn ($b) => [$tipe->kapasitasKasur($b)['total'], $tipe->kapasitasKasur($b)['dewasa'], array_search($b, array_keys(Room::BED_TYPES), true)])
            ->values()->all();
    }

    /** "3 dewasa" atau "2 dewasa dan 2 anak". */
    private static function teksTamu(array $tamu): string
    {
        return $tamu['dewasa'].' dewasa'.($tamu['anak'] > 0 ? " dan {$tamu['anak']} anak" : '');
    }

    /* ======================== B. Reservasi langsung (walk-in) ======================== */

    /**
     * Tamu datang langsung: tamu memilih nomor kamar, reservasi langsung terkonfirmasi.
     *
     * @param  list<int>  $kamar  id kamar
     * @param  array<int, array{extra?: int, sarapan?: int}>  $tambahan  id kamar => Extra bed dan Sarapan tambahan (TambahanKamar)
     * @param  array<int, array{dewasa: int, anak?: int}>  $tamu  id kamar => jumlah tamu yang diisi staf; dipakai batas Sarapan tambahan
     * @param  ?array{lunas: bool, metode: string, isian: callable}  $bayarDiMuka  pesanan untuk tanggal lain: uang muka atau pelunasan di kasir
     *
     * $bayarDiMuka['isian'](float $wajib, Reservation $r) memeriksa isian kasir dan mengembalikan [nominal, catatan]. Dibayar di
     * transaksi yang sama (bayarDiMukaLangsung): pencatatan gagal = reservasi tidak tersimpan.
     */
    public function buatLangsung(Customer $pemesan, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, User $oleh, ?string $permintaan = null, array $tambahan = [], array $tamu = [], ?array $bayarDiMuka = null): Reservation
    {
        $this->periksaTanggal($masuk, $keluar, palingAwal: self::masukPalingAwalLangsung());
        $kamar = array_values(array_unique(array_map('intval', $kamar)));
        if ($kamar === []) {
            throw ValidationException::withMessages(['kamar' => 'Pilih minimal satu kamar.']);
        }

        return $this->transaksiKamar(Room::whereIn('id', $kamar)->pluck('room_type_id')->all(), function () use ($pemesan, $masuk, $keluar, $kamar, $oleh, $permintaan, $tambahan, $tamu, $bayarDiMuka) {
            $rooms = Room::with('roomType')->whereIn('id', $kamar)->lockForUpdate()->get()->keyBy('id');
            $tipe = $this->kunciTipe($rooms->pluck('room_type_id')->unique()->values()->all());
            $pilihan = [];
            foreach ($kamar as $id) {
                $this->periksaKamarBebas($rooms->get($id), $masuk, $keluar, null);
                // Anak tanpa dewasa, atau total orang yang tidak tertutup extra bed yang tersedia (RoomType::kapasitasKasur), ditolak.
                // Dewasa yang melebihi dewasa maks tetap hanya peringatan di formulir (bisa ditutup extra bed).
                $t = $tipe[$rooms[$id]->room_type_id];
                $dIsi = (int) ($tamu[$id]['dewasa'] ?? 0);
                $aIsi = (int) ($tamu[$id]['anak'] ?? 0);
                if (isset($tamu[$id]) && $aIsi > 0 && ($dIsi < 1 || $dIsi + $aIsi > $t->kapasitasKasur($rooms[$id]->bed_type)['total'] + $this->tambahan->extraTersedia())) {
                    throw ValidationException::withMessages(['kamar' => 'Kamar '.$rooms[$id]->room_number.' ('.Room::labelKasur($rooms[$id]->bed_type).') '
                        .($dIsi < 1 ? 'harus diisi minimal 1 dewasa.' : 'hanya muat '.$t->teksKapasitas($rooms[$id]->bed_type).', sedangkan diisi '
                        .self::teksTamu(['dewasa' => $dIsi, 'anak' => $aIsi]).'; pilih kamar lain.')]);
                }
                $pilihan[$id] = $this->tambahan->periksa($tambahan[$id] ?? [], $tipe[$rooms[$id]->room_type_id], 'kamar '.$rooms[$id]->room_number, 'tambahan',
                    $rooms[$id]->bed_type, isset($tamu[$id]) ? (int) $tamu[$id]['dewasa'] : null, isset($tamu[$id]) ? (int) ($tamu[$id]['anak'] ?? 0) : null);
            }
            $this->periksaSisa($tipe, $rooms->countBy('room_type_id')->all(), $masuk, $keluar);

            $r = Reservation::create([
                'reservation_code' => Nomor::reservasi(),
                'customer_id' => $pemesan->id,
                'service_billing_scheme' => 'satu_nota',
                'booking_channel' => 'walk_in',
                'status' => 'confirmed',
                'special_request' => $permintaan,
                'access_token' => $this->tokenUnik(),
                'created_by' => $oleh->id,
            ]);
            foreach ($kamar as $id) {
                $this->tambahan->simpan($this->barisKamar($r, $tipe[$rooms[$id]->room_type_id], $rooms[$id], $masuk, $keluar), $r, $pilihan[$id], $oleh);
            }
            $this->notaMenginap($r, $oleh);
            $this->catat($r, 'confirmed', $oleh, 'Tamu datang langsung');
            $this->catatPerubahanPemesan($r);
            if ($bayarDiMuka !== null) {
                $this->bayarDiMukaLangsung($r, $bayarDiMuka, $oleh);
            }

            return $r;
        });
    }

    /**
     * Uang muka Reservasi Langsung untuk tanggal lain: persenUangMuka (dp_min_percent) dari biaya kamar di nota menginap
     * (kamar, extra bed, sarapan tambahan), atau seluruhnya bila tamu membayar lunas. Pembayaran manual di kasir
     * (PembayaranService::catatManual, payment_purpose down_payment, atau settlement bila lunas), tanpa status menunggu
     * uang muka, batas bayar, atau tautan bayar online. dp_amount_required diisi seperti reservasi online, jadi aturan
     * pembatalan dan tidak datang (uang muka hangus) berlaku sama. Sisa dilunasi di halaman Check-in (FolioService::belumLunasCheckIn).
     */
    private function bayarDiMukaLangsung(Reservation $r, array $bayar, User $oleh): void
    {
        $nota = app(FolioService::class)->notaMenginap($r);
        $total = round((float) $nota?->total_amount);
        if (! $nota || $total <= 0) {
            return;
        }
        $dp = $this->uangMuka($total);
        $lunas = (bool) $bayar['lunas'] || $dp >= $total;
        $wajib = $lunas ? $total : $dp;
        [$jumlah, $catatan] = ($bayar['isian'])($wajib, $r);
        if (round((float) $jumlah) !== $wajib) {
            throw ValidationException::withMessages(['jumlah' => ($lunas ? 'Pembayaran lunas ' : 'Uang muka ').'harus '.self::rp($wajib).'.']);
        }
        if (! $lunas) {
            $r->update(['dp_amount_required' => $dp]);
        }
        $p = app(PembayaranService::class)->catatManual($nota, $wajib, (string) $bayar['metode'], $lunas ? 'settlement' : 'down_payment', $oleh, $catatan);
        $this->catat($r, 'confirmed', $oleh, ($lunas ? 'Dibayar lunas ' : 'Uang muka ').self::rp($wajib).' diterima ('.$p->labelMetode().', dicatat '.$oleh->name.')'
            .($lunas ? '' : '; sisa '.self::rp($total - $wajib).' dibayar saat check-in'));
    }

    /* ======================== C. Pengajuan instansi ======================== */

    /**
     * @param  ?CarbonInterface  $palingAwal  tanggal masuk paling awal (bawaan hari ini); Reservasi instansi langsung memakai
     *                                        masukPalingAwalLangsung seperti walk-in
     * @param  string  $saluran  booking_channel: online (pengajuan) atau walk_in (Reservasi instansi langsung oleh Manager)
     */
    public function ajukanInstansi(Customer $pic, ?Institution $instansi, CarbonInterface $masuk, CarbonInterface $keluar, int $jumlahKamar, ?string $kegiatan, ?string $catatan, ?User $oleh = null, bool $ikutInstansiNarahubung = true, ?CarbonInterface $palingAwal = null, string $saluran = 'online'): Reservation
    {
        $this->periksaTanggal($masuk, $keluar, maksMalam: self::MAKS_MALAM_INSTANSI, palingAwal: $palingAwal);

        return DB::transaction(function () use ($pic, $instansi, $masuk, $keluar, $jumlahKamar, $kegiatan, $catatan, $oleh, $ikutInstansiNarahubung, $saluran) {
            $r = Reservation::create([
                'reservation_code' => Nomor::reservasi(),
                'customer_id' => $pic->id,
                // Pengajuan dari situs tidak ikut instansi narahubung: narahubung bisa saja mengajukan untuk instansi lain
                'institution_id' => $instansi?->id ?? ($ikutInstansiNarahubung ? $pic->institution_id : null),
                'service_billing_scheme' => 'satu_nota',
                'booking_channel' => $saluran === 'walk_in' ? 'walk_in' : 'online',
                'status' => 'waiting_approval',
                'special_request' => $catatan,
                'access_token' => $this->tokenUnik(),
                'created_by' => $oleh?->id,
            ]);
            $r->request()->create([
                'check_in_date' => $masuk->toDateString(),
                'check_out_date' => $keluar->toDateString(),
                'room_count' => $jumlahKamar,
                'event_name' => $kegiatan,
            ]);
            $this->catat($r, 'waiting_approval', $oleh, "Pengajuan: {$jumlahKamar} kamar, ".self::rentang($masuk, $keluar));
            $this->catatPerubahanPemesan($r);

            return $r;
        });
    }

    /**
     * Manager menyetujui pengajuan instansi: menetapkan kamar, harga atau potongan yang disepakati, dan skema penagihan.
     *
     * @param  list<array{room_id: int, price: float|int|string, discount_type?: ?string, discount_value?: float|int|string|null}>  $kamar
     */
    public function setujui(Reservation $r, Institution $instansi, array $kamar, ?string $skemaTagih, string $skemaLayanan, ?string $catatan, User $oleh, bool $suratDilihat = false): void
    {
        KunciAksi::jalankan('setujui:reservasi:'.$r->id, 60, fn () => $this->setujuiTanpaKunci($r, $instansi, $kamar, $skemaTagih, $skemaLayanan, $catatan, $oleh, $suratDilihat));
        // Harga terakhir di pola rombongan instansi berubah setelah persetujuan
        ProfilPelanggan::lupakan((int) $r->customer_id, $instansi->id);
    }

    private function setujuiTanpaKunci(Reservation $r, Institution $instansi, array $kamar, ?string $skemaTagih, string $skemaLayanan, ?string $catatan, User $oleh, bool $suratDilihat): void
    {
        if ($r->status !== 'waiting_approval' || ! $r->request) {
            throw ValidationException::withMessages(['status' => 'Pengajuan ini sudah diputuskan.']);
        }
        // Skema kredit (termasuk bila mengikuti bawaan instansi) hanya dengan hak penuh (instansi terverifikasi dan PIC
        // dikonfirmasi, Institution::hakPenuh) dan surat resmi. PIC dibaca ulang: bisa baru dikonfirmasi di tempat.
        $pic = $r->customer()->first();
        if (in_array($skemaTagih ?? $instansi->default_billing_scheme, Institution::SKEMA_KREDIT, true) && ! $instansi->bolehKredit($r->request, $suratDilihat, $pic)) {
            throw ValidationException::withMessages(['skema' => $instansi->pesanHakPenuh($pic, Institution::PESAN_KREDIT)]);
        }
        if (self::pengajuanLewatTanggal($r)) {
            throw ValidationException::withMessages(['status' => self::pesanLewatTanggal($r)]);
        }
        if ($kamar === []) {
            throw ValidationException::withMessages(['kamar' => 'Tetapkan minimal satu kamar.']);
        }
        $masuk = CarbonImmutable::parse($r->request->check_in_date);
        $keluar = CarbonImmutable::parse($r->request->check_out_date);
        // Tanpa hak penuh (instansi Baru, atau PIC belum dikonfirmasi) hanya sampai instansi_baru_max_nights malam
        if ($instansi->perluVerifikasiUntuk((int) $masuk->diffInDays($keluar), $pic)) {
            throw ValidationException::withMessages(['verifikasi' => $instansi->pesanHakPenuh($pic, Institution::pesanPerluVerifikasi())]);
        }
        // Skema mengikuti lama menginap (Institution::MALAM_TAGIHAN_BULANAN)
        if ($pesan = Institution::pesanSkemaMalam($skemaTagih ?? $instansi->default_billing_scheme, (int) $masuk->diffInDays($keluar))) {
            throw ValidationException::withMessages(['skema' => $pesan]);
        }

        $tipeKamar = Room::whereIn('id', array_map(fn ($k) => (int) $k['room_id'], $kamar))->pluck('room_type_id')->all();
        $this->transaksiKamar($tipeKamar, function () use ($r, $instansi, $kamar, $skemaTagih, $skemaLayanan, $catatan, $oleh, $masuk, $keluar) {
            $ids = array_map(fn ($k) => (int) $k['room_id'], $kamar);
            if (count($ids) !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['kamar' => 'Ada kamar yang dipilih dua kali.']);
            }
            $rooms = Room::whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
            $tipe = $this->kunciTipe($rooms->pluck('room_type_id')->unique()->values()->all());
            foreach ($ids as $id) {
                // Kamar dikunci (lockForUpdate) lalu diperiksa ulang: bisa saja terpakai reservasi lain sejak dialog dibuka
                $this->periksaKamarBebas($rooms->get($id), $masuk, $keluar, $r->id, pesanBentrok: 'Kamar %s baru saja dipakai reservasi lain. Pilih kamar lain.');
            }
            $this->periksaSisa($tipe, $rooms->countBy('room_type_id')->all(), $masuk, $keluar, $r->id);

            foreach ($kamar as $k) {
                $room = $rooms[(int) $k['room_id']];
                $diskon = in_array($k['discount_type'] ?? null, ['percent', 'amount'], true) && (float) ($k['discount_value'] ?? 0) > 0;
                $this->barisKamar($r, $tipe[$room->room_type_id], $room, $masuk, $keluar, (float) $k['price'],
                    $diskon ? $k['discount_type'] : null, $diskon ? (float) $k['discount_value'] : null);
            }

            // Keputusan bimbingan: semua reservasi instansi (termasuk skema kredit) membayar uang muka setelah disetujui
            $r->update([
                'status' => 'pending_payment',
                'institution_id' => $instansi->id,
                // Skema sama dengan bawaan instansi disimpan kosong (ikut bawaan)
                'billing_scheme' => $skemaTagih === $instansi->default_billing_scheme ? null : $skemaTagih,
                'service_billing_scheme' => $skemaLayanan,
            ]);
            $pic = $r->customer;
            if ($pic && $pic->institution_id === null) {
                $pic->update(['institution_id' => $instansi->id]);
            }
            $this->tetapkanUangMukaInstansi($r, $oleh);
            $this->catat($r, $r->status, $oleh, $catatan ?: 'Disetujui, '.count($kamar).' kamar');
        });
    }

    /**
     * Uang muka reservasi instansi yang baru disetujui: nota menginap dibuat (atau disusun ulang, misalnya setelah Extra bed
     * dan Sarapan tambahan dicatat panel persetujuan), dp_amount_required = uangMukaInstansi (biaya
     * dp_instansi_nights malam pertama, bawaan 7; menginap tidak lebih dari itu = seluruh nota), dan dp_due_at =
     * batasBayarUangMukaInstansi (dp_instansi_due_hours, bawaan 72 jam, tidak melewati jam check-in). Nota tetap dibayar
     * langsung sampai check-out; saat check-out
     * CheckOutService::siapkanNota mengubahnya menurut skema instansi (kredit: sisa ditagihkan, bayar langsung: dilunasi).
     * Total Rp0 (semua kamar gratis): tanpa uang muka, langsung terkonfirmasi. Panggil di dalam transaksi, sebelum uang
     * muka dibayar.
     */
    public function tetapkanUangMukaInstansi(Reservation $r, ?User $oleh): void
    {
        if (! in_array($r->status, ['pending_payment', 'confirmed'], true) || $r->dpDibayar() > 0) {
            return;
        }
        $r->unsetRelation('rooms');
        $nota = app(FolioService::class)->notaMenginap($r);
        $nota = $nota ? $this->nota->susunKamar($nota, $r) : $this->notaMenginap($r, $oleh);
        // Persetujuan sebelum instansi_rule_since (misalnya data demo bertanggal lampau): aturan lama, seperti tamu online
        $baru = now()->gte(self::aturanInstansiSejak());
        $dp = $baru ? $this->uangMukaInstansi($r, (float) $nota->total_amount) : $this->uangMuka((float) $nota->total_amount);
        $batas = $baru ? self::batasBayarUangMukaInstansi($r->masuk()) : self::batasBayarUangMuka($r->masuk());
        $r->update($dp > 0
            ? ['status' => 'pending_payment', 'dp_amount_required' => $dp, 'dp_due_at' => $r->dp_due_at ?? $batas]
            : ['status' => 'confirmed', 'dp_amount_required' => 0, 'dp_due_at' => null]);
        $r->unsetRelation('stayInvoice');
    }

    /**
     * Pembayaran di luar Midtrans uang muka (Catat pembayaran: transfer ke rekening wisma, tunai, QRIS dengan struk) atau
     * QRIS meja pada nota menginap reservasi instansi yang menunggu uang muka: dicatat sebagai uang muka (down_payment),
     * dan bila jumlahnya sudah mencukupi dp_amount_required reservasi terkonfirmasi (uangMukaDiterima), sama seperti
     * pembayaran Midtrans. Panggil di dalam transaksi pencatatan pembayaran. Benar bila reservasi baru terkonfirmasi.
     */
    public function uangMukaDiNota(Invoice $nota, Payment $bayar, ?User $oleh = null): bool
    {
        if ($nota->invoice_type !== 'stay' || $nota->period_start !== null || ! $nota->reservation_id || $bayar->transaction_type !== 'payment') {
            return false;
        }
        $r = Reservation::whereKey($nota->reservation_id)->lockForUpdate()->first();
        // Kekurangan uang muka setelah perubahan reservasi instansi (sudah terkonfirmasi): dicatat sebagai uang muka juga
        if ($r && ($kurangAwal = self::kekuranganUangMuka($r)) > 0) {
            $bayar->update(['payment_purpose' => 'down_payment']);
            $sisa = max(0.0, $kurangAwal - (float) $bayar->amount);
            $this->catat($r, $r->status, $oleh, 'Kekurangan uang muka '.self::rp((float) $bayar->amount).' diterima ('.$bayar->labelMetode()
                .($bayar->channel === 'online' ? ' lewat Midtrans' : ($oleh ? ', dicatat '.$oleh->name : '')).')'.($sisa > 0 ? '; masih kurang '.self::rp($sisa) : '; lunas'));

            return false;
        }
        if (! $r || $r->status !== 'pending_payment' || ! $r->instansi()) {
            return false;
        }
        $bayar->update(['payment_purpose' => 'down_payment']);
        $metode = $bayar->labelMetode().($bayar->channel === 'online' ? ' lewat Midtrans' : ($oleh ? ', dicatat '.$oleh->name : ''));
        $kurang = round((float) $r->dp_amount_required - $r->dpDibayar());
        if ($kurang > 0) {
            $this->catat($r, 'pending_payment', $oleh, 'Uang muka sebagian '.self::rp((float) $bayar->amount)." diterima ({$metode}); kurang ".self::rp($kurang));

            return false;
        }
        $this->uangMukaDiterima($r, 'Uang muka '.self::rp($r->dpDibayar())." diterima ({$metode})", $oleh);

        return true;
    }

    /** Alasan penolakan otomatis pengajuan instansi yang belum diputuskan sampai tanggal masuknya. */
    public const ALASAN_KEDALUWARSA = 'Kedaluwarsa: belum diputuskan sampai tanggal masuk';

    /** Pengajuan (waiting_approval) yang tanggal masuknya sudah lewat (sebelum hari ini): tidak bisa disetujui lagi. */
    public static function pengajuanLewatTanggal(Reservation $r): bool
    {
        $masuk = $r->loadMissing('request')->request?->check_in_date;

        return $r->status === 'waiting_approval' && $masuk && CarbonImmutable::parse($masuk)->startOfDay()->lt(today());
    }

    public static function pesanLewatTanggal(Reservation $r): string
    {
        return 'Tanggal masuk pengajuan ini ('.CarbonImmutable::parse($r->request->check_in_date)->translatedFormat('j M Y')
            .') sudah lewat, jadi tidak bisa disetujui. Tolak pengajuan ini; narahubung bisa mengajukan ulang dengan tanggal baru.';
    }

    /**
     * Penjadwal (reservasi:tolak-pengajuan-kedaluwarsa): pengajuan instansi yang belum diputuskan sampai tanggal masuknya
     * lewat ditolak otomatis dengan ALASAN_KEDALUWARSA. Pemberitahuan ke narahubung dikirim pemanggil.
     *
     * @return list<Reservation> pengajuan yang ditolak
     */
    public function tolakPengajuanKedaluwarsa(): array
    {
        return Reservation::where('status', 'waiting_approval')
            ->whereHas('request', fn ($q) => $q->where('check_in_date', '<', today()->toDateString()))
            ->orderBy('id')->get()
            ->filter(fn (Reservation $r) => KunciAksi::jalankan('tolak:reservasi:'.$r->id, 60, fn () => DB::transaction(function () use ($r) {
                $kini = Reservation::whereKey($r->id)->lockForUpdate()->first();
                if (! $kini || ! self::pengajuanLewatTanggal($kini)) {
                    return false;
                }
                $kini->update(['status' => 'rejected']);
                $this->catat($kini, 'rejected', null, self::ALASAN_KEDALUWARSA);

                return true;
            })))
            ->map->fresh()->values()->all();
    }

    public function tolak(Reservation $r, string $alasan, User $oleh): void
    {
        KunciAksi::jalankan('tolak:reservasi:'.$r->id, 60, fn () => $this->tolakTanpaKunci($r, $alasan, $oleh));
    }

    private function tolakTanpaKunci(Reservation $r, string $alasan, User $oleh): void
    {
        if ($r->status !== 'waiting_approval') {
            throw ValidationException::withMessages(['status' => 'Pengajuan ini sudah diputuskan.']);
        }
        DB::transaction(function () use ($r, $alasan, $oleh) {
            $r->update(['status' => 'rejected']);
            $this->catat($r, 'rejected', $oleh, $alasan);
        });
    }

    /* ======================== D. Perubahan dan pembatalan ======================== */

    /** Jumlah hari dari hari ini sampai tanggal kedatangan. */
    public function hariMenujuKedatangan(Reservation $r): int
    {
        $masuk = $r->loadMissing('rooms', 'request')->masuk();

        return $masuk ? (int) today()->diffInDays($masuk, false) : 0;
    }

    /** Hari tanggal masuk dikurangi $hari, pukul jam check-in. */
    private static function padaJamCheckIn(CarbonInterface $masuk, int $hari): CarbonImmutable
    {
        [$jam, $menit] = array_map('intval', explode('.', self::jamCheckIn()));

        return CarbonImmutable::parse($masuk->toDateString())->subDays($hari)->setTime($jam, $menit);
    }

    /** Batas ubah tanggal oleh tamu: (tanggal masuk − reschedule_min_days) pukul jam check-in. */
    public static function batasUbahDari(CarbonInterface $masuk): CarbonImmutable
    {
        return self::padaJamCheckIn($masuk, self::hariMinimalUbah());
    }

    /** Batas batal dengan pengembalian uang muka: (tanggal masuk − (cancellation_min_days + 1)) pukul jam check-in. */
    public static function batasBatalDari(CarbonInterface $masuk): CarbonImmutable
    {
        return self::padaJamCheckIn($masuk, self::hariMinimalBatal() + 1);
    }

    public static function batasUbahTanggal(Reservation $r): ?CarbonImmutable
    {
        $masuk = $r->loadMissing('rooms', 'request')->masuk();

        return $masuk ? self::batasUbahDari($masuk) : null;
    }

    public static function batasPembatalan(Reservation $r): ?CarbonImmutable
    {
        // Instansi yang disetujui sejak aturan baru: batal gratis sampai N × 24 jam sebelum jam check-in
        if (self::aturanInstansiBaru($r)) {
            return self::batasBatalGratisInstansi($r);
        }
        $masuk = $r->loadMissing('rooms', 'request')->masuk();

        return $masuk ? self::batasBatalDari($masuk) : null;
    }

    /**
     * Kalimat ubah tanggal dan pembatalan untuk pemesan (email ringkasan, WA uang muka diterima), sesuai keadaan sekarang:
     * keduanya masih bisa, salah satu sudah lewat, atau keduanya sudah lewat.
     */
    public static function teksUbahBatal(Reservation $r, ?CarbonInterface $kini = null): string
    {
        if (self::aturanInstansiBaru($r)) {
            return self::teksBatalInstansi($r, $kini);
        }
        $ubah = self::batasUbahTanggal($r);
        $batal = self::batasPembatalan($r);
        if (! $ubah || ! $batal) {
            return '';
        }
        $kini ??= now();
        $bisaUbah = $kini->lte($ubah);
        $bisaBatal = $kini->lte($batal);
        $kalimatBatal = 'Batal paling lambat '.self::teksWaktu($batal).': uang muka '.self::teksKembali().'.';

        return match (true) {
            $bisaUbah && $bisaBatal => 'Ubah tanggal paling lambat '.self::teksWaktu($ubah).'. '.$kalimatBatal,
            $bisaBatal => 'Batas ubah tanggal ('.self::teksWaktu($ubah).') sudah lewat. '.$kalimatBatal,
            $bisaUbah => 'Ubah tanggal paling lambat '.self::teksWaktu($ubah).'. Batas pembatalan dengan pengembalian ('.self::teksWaktu($batal)
                .') sudah lewat; uang muka tidak dikembalikan bila dibatalkan atau tidak datang.',
            default => 'Batas perubahan dan pembatalan dengan pengembalian ('.self::teksWaktu($ubah->max($batal)).') sudah lewat. '
                .'Uang muka tidak dikembalikan bila dibatalkan atau tidak datang.',
        };
    }

    /**
     * Kalimat bagian "UBAH ATAU BATAL" di WhatsApp uang muka diterima. Bila batas ubah dan batas batal sama (bawaan H-1
     * pukul jam check-in): sebelum batas "Ubah tanggal atau batalkan gratis sampai … (uang muka dikembalikan 100%).",
     * sesudah batas "Batas pembatalan gratis (…) sudah lewat. …". Bila batasnya berbeda, kalimat teksUbahBatal.
     */
    public static function teksUbahBatalWa(Reservation $r, ?CarbonInterface $kini = null): string
    {
        if (self::aturanInstansiBaru($r)) {
            return self::teksBatalInstansi($r, $kini);
        }
        $ubah = self::batasUbahTanggal($r);
        $batal = self::batasPembatalan($r);
        if (! $ubah || ! $batal) {
            return '';
        }
        if (! $ubah->equalTo($batal)) {
            return self::teksUbahBatal($r, $kini);
        }
        $persen = self::persenPengembalian();
        $waktu = self::teksWaktu($batal);

        return ($kini ?? now())->lte($batal)
            ? 'Ubah tanggal atau batalkan '.($persen >= 100 ? 'gratis ' : '')."sampai {$waktu} (uang muka dikembalikan {$persen}%)."
            : "Batas pembatalan gratis ({$waktu}) sudah lewat. Bila dibatalkan atau tidak datang, uang muka hangus.";
    }

    /** "Senin, 3 Nov 2026 pukul 14.00 WITA": batas selalu ditulis dengan hari, tanggal, dan jam. */
    public static function teksWaktu(CarbonInterface $t): string
    {
        return $t->translatedFormat('l, j M Y').' pukul '.$t->format('H.i').' WITA';
    }

    /**
     * Kalimat batas ubah tanggal dan pembatalan untuk tanggal masuk tertentu (halaman pesan kamar, pesan konfirmasi,
     * Cek pesanan), selalu dengan hari, tanggal, dan jam.
     */
    public static function teksBatas(CarbonInterface $masuk): string
    {
        if (now()->gt(self::batasBatalDari($masuk))) {
            return self::TEKS_BATAS_LEWAT;
        }

        return 'Batal paling lambat '.self::teksWaktu(self::batasBatalDari($masuk)).': uang muka '.self::teksKembali().'. '
            .'Setelah itu, atau bila tidak datang, uang muka tidak dikembalikan.';
    }

    /** Ringkasan pemesanan yang sudah melewati batas pembatalan saat dipesan (misalnya tiba besok atau hari ini). */
    public const TEKS_BATAS_LEWAT = 'Pemesanan ini sudah melewati batas pembatalan. Uang muka tidak dikembalikan bila dibatalkan atau tidak datang.';

    /** Aturan umum tanpa tanggal tertentu (detail kamar, FAQ): jumlah hari sebelum kedatangan dan jam batasnya. */
    public static function teksAturanUmum(): string
    {
        $jam = self::jamCheckIn();
        $hariUbah = self::hariMinimalUbah();
        $hariBatal = self::hariMinimalBatal() + 1;
        $kembali = self::teksKembali();

        return ($hariUbah === $hariBatal
            ? "Ubah tanggal (sekali) atau batal dengan uang muka {$kembali} paling lambat pukul {$jam} WITA {$hariUbah} hari sebelum tanggal kedatangan; "
            : "Ubah tanggal bisa sekali, paling lambat pukul {$jam} WITA {$hariUbah} hari sebelum tanggal kedatangan. "
                ."Uang muka {$kembali} bila dibatalkan paling lambat pukul {$jam} WITA {$hariBatal} hari sebelum tanggal kedatangan; ")
            .'setelah itu, atau bila tidak datang, uang muka tidak dikembalikan.';
    }

    /** Masih sebelum (atau tepat pada) batas ubah tanggal oleh tamu. */
    public function bolehUbahTanggal(Reservation $r): bool
    {
        $batas = self::batasUbahTanggal($r);

        return $batas !== null && now()->lte($batas);
    }

    /** Masih sebelum (atau tepat pada) batas pembatalan dengan pengembalian uang muka. */
    public function bolehBatalDenganPengembalian(Reservation $r): bool
    {
        $batas = self::batasPembatalan($r);

        return $batas !== null && now()->lte($batas);
    }

    /** Tamu (bukan staf) sudah pernah mengubah reservasinya: log "Tanggal diubah" atau "Reservasi diubah" tanpa changed_by. */
    public function sudahDiubahTamu(Reservation $r): bool
    {
        return $r->logs()->where('event_type', 'status_change')->whereNull('changed_by')
            ->where(fn ($q) => $q->where('note', 'like', 'Tanggal diubah%')->orWhere('note', 'like', self::AWALAN_UBAH.'%'))->exists();
    }

    /** Tamu masih bisa mengubah tanggal sendiri: terkonfirmasi, belum check-in, belum pernah mengubah, dan sebelum batas. */
    public function tamuBolehUbahTanggal(Reservation $r): bool
    {
        // Reservasi instansi aturan baru diubah pengelola (Manager), bukan oleh PIC sendiri
        return $r->status === 'confirmed' && ! self::aturanInstansiBaru($r) && $r->kamarBerlaku()->every(fn ($k) => $k->status === 'booked')
            && $this->bolehUbahTanggal($r) && ! $this->sudahDiubahTamu($r);
    }

    /**
     * Kalimat untuk tamu bila tanggal tidak bisa diubah sendiri lagi (baris Ubah tanggal di kartu Kelola reservasi), null
     * bila masih bisa. Hanya membaca keadaan yang sama dengan tamuBolehUbahTanggal; perubahan berikutnya lewat resepsionis.
     */
    public function alasanTidakBisaUbah(Reservation $r): ?string
    {
        if ($this->tamuBolehUbahTanggal($r)) {
            return null;
        }
        $batas = self::batasUbahTanggal($r);

        return match (true) {
            $this->sudahDiubahTamu($r) => 'Tanggal sudah diubah satu kali.',
            $batas !== null && now()->gt($batas) => 'Batas ubah tanggal ('.self::teksWaktu($batas).') sudah lewat.',
            default => 'Tanggal tidak dapat diubah lagi.',
        };
    }

    /** Tanggal masuk baru paling lambat saat ubah tanggal oleh tamu: tanggal masuk awal + reschedule_max_days. */
    public static function batasTanggalBaru(Reservation $r): ?CarbonImmutable
    {
        $masuk = $r->masuk();

        return $masuk ? CarbonImmutable::parse($masuk->toDateString())->addDays(self::hariMaksUbah()) : null;
    }

    /** Uang muka yang dikembalikan bila reservasi dibatalkan sekarang. */
    public function pengembalian(Reservation $r): float
    {
        if ($r->status !== 'confirmed' || ! $this->bolehBatalDenganPengembalian($r)) {
            return 0.0;
        }

        return round($r->dpDibayar() * self::persenPengembalianUntuk($r) / 100);
    }

    /** Aturan perubahan oleh tamu: sebelum batas, hanya sekali, jumlah malam tidak berkurang, tanggal masuk baru paling lambat batasTanggalBaru. */
    private function periksaAturanTamu(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar): void
    {
        $galat = match (true) {
            ! $this->bolehUbahTanggal($r) => 'Batas ubah tanggal sudah lewat ('.self::teksWaktu(self::batasUbahTanggal($r)).').',
            $this->sudahDiubahTamu($r) => 'Tanggal sudah pernah diubah. Untuk perubahan berikutnya, hubungi resepsionis.',
            (int) $masuk->diffInDays($keluar) < (int) $r->masuk()->diffInDays($r->keluar()) => 'Jumlah malam tidak bisa dikurangi. Hubungi resepsionis bila ingin mempersingkat menginap.',
            $masuk->toDateString() > self::batasTanggalBaru($r)->toDateString() => 'Tanggal masuk baru paling lambat '.self::batasTanggalBaru($r)->translatedFormat('j M Y').'.',
            default => null,
        };
        if ($galat) {
            throw ValidationException::withMessages(['tanggal' => $galat]);
        }
    }

    /**
     * Pilihan awal formulir Ubah reservasi per baris kamar: tipe, jenis kasur, tamu (dari catatan pembagian tamu; bila tidak
     * tercatat, kapasitas jenis kasurnya), dan tambahan.
     *
     * @return array<int, array{tipe: int, kasur: ?string, dewasa: int, anak: int, extra: int, sarapan: int}>
     */
    public function pilihanUbah(Reservation $r): array
    {
        $r->loadMissing('rooms.room', 'rooms.roomType', 'logs');
        $baris = $r->kamarBerlaku();
        $tamu = $r->pembagianTamuAngka();
        $tamu = count($tamu) === $baris->count() ? array_values($tamu) : [];

        return $baris->values()->mapWithKeys(function (ReservationRoom $k, $i) use ($tamu) {
            $kasur = $k->room?->bed_type;
            $t = $tamu[$i] ?? ($kasur ? ['dewasa' => $k->roomType->kapasitasKasur($kasur)['dewasa'], 'anak' => 0] : ['dewasa' => 1, 'anak' => 0]);

            return [$k->id => ['tipe' => (int) $k->room_type_id, 'kasur' => $kasur, 'dewasa' => $t['dewasa'], 'anak' => $t['anak']] + $this->tambahan->pilihan($k)];
        })->all();
    }

    /**
     * Ubah reservasi sekaligus: tanggal, tipe kamar, jenis kasur, dan jumlah tamu per kamar (jumlah kamar tetap). Satu kali
     * simpan = satu perubahan. Kapasitas diperiksa seperti saat memesan (RoomType::muatKasur dengan extra bed), tambahan
     * kamar diperiksa dan dihitung ulang, ketersediaan dicek untuk tanggal baru tanpa menghitung reservasi ini, nomor kamar
     * dicari ulang dengan jenis kasur pilihan, lalu nota disusun ulang. Tipe yang diganti memakai harga tipe baru; tipe yang
     * sama tetap memakai harga saat memesan.
     *
     * Oleh tamu ($olehStaf = false) hanya tanggal yang dikirim halaman status; berlaku aturan ubah tanggal (periksaAturanTamu) dan
     * total baru tidak boleh lebih kecil dari uang muka yang sudah dibayar. Oleh Front Office ($olehStaf = true) tanpa batas
     * sekali dan H-1; total yang turun di bawah yang sudah dibayar membuat selisihnya masuk antrean pengembalian dana.
     * Log: "Reservasi diubah: …" (tamu) atau "Reservasi diubah oleh {staf}: …".
     *
     * @param  array<int, array{tipe?: int, kasur?: ?string, dewasa?: int, anak?: int, extra?: int, sarapan?: int}>  $kamar  id baris => pilihan; yang tidak disebut tetap
     * @return list<string> rincian perubahan "sebelum → sesudah", juga dicatat di log
     */
    public function ubahReservasi(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, ?User $oleh, bool $olehStaf = false): array
    {
        return KunciAksi::jalankan('ubah:reservasi:'.$r->id, 60, fn () => $this->ubahReservasiTanpaKunci($r, $masuk, $keluar, $kamar, $oleh, $olehStaf));
    }

    private function ubahReservasiTanpaKunci(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, ?User $oleh, bool $olehStaf = false): array
    {
        $r->load('rooms.room', 'rooms.roomType', 'logs', 'stayInvoice');
        if ($r->status !== 'confirmed' || $r->kamarBerlaku()->contains(fn ($k) => $k->status !== 'booked')) {
            throw ValidationException::withMessages(['tanggal' => 'Reservasi hanya bisa diubah bila terkonfirmasi dan belum check-in.']);
        }
        // Instansi aturan baru: semua perubahan lewat Manager (PIC menghubungi pengelola, FO tidak bisa)
        $instansiBaru = self::aturanInstansiBaru($r);
        if ($instansiBaru && ! ($olehStaf && $oleh?->hasRole('manager'))) {
            throw ValidationException::withMessages(['tanggal' => $olehStaf ? KetentuanReservasi::TEKS_HANYA_MANAGER : KetentuanReservasi::perubahanOlehPengelola()]);
        }
        $this->periksaTanggal($masuk, $keluar, $r->instansi() ? self::MAKS_MALAM_INSTANSI : self::MAKS_MALAM);
        $this->periksaBatasInstansiBaru($r, (int) $masuk->diffInDays($keluar), 'tanggal');
        $this->periksaSkemaMalam($r, (int) $masuk->diffInDays($keluar), 'tanggal');
        if (! $olehStaf) {
            $this->periksaAturanTamu($r, $masuk, $keluar);
        }

        $baris = $r->kamarBerlaku()->values();
        $awal = $this->pilihanUbah($r);
        $rencana = [];
        foreach ($baris as $k) {
            $p = ($kamar[$k->id] ?? []) + $awal[$k->id];
            $rencana[$k->id] = ['tipe' => (int) $p['tipe'], 'kasur' => $p['kasur'] ?: null, 'dewasa' => max(1, (int) $p['dewasa']), 'anak' => max(0, (int) $p['anak']),
                'extra' => max(0, (int) $p['extra']), 'sarapan' => max(0, (int) $p['sarapan'])];
        }
        $tanggalBerubah = $masuk->toDateString() !== $r->masuk()->toDateString() || $keluar->toDateString() !== $r->keluar()->toDateString();
        if (! $tanggalBerubah && $rencana === array_map(fn ($a) => array_merge($a, ['kasur' => $a['kasur'] ?: null]), $awal)) {
            throw ValidationException::withMessages(['tanggal' => 'Belum ada yang diubah.']);
        }
        $lama = self::rentang($r->masuk(), $r->keluar());
        $totalLama = (float) $r->stayInvoice?->total_amount;
        $teks = fn (RoomType $t, ?string $kasur, array $p) => $t->name.($kasur ? ' · '.Room::labelKasur($kasur) : '').', '.self::teksTamu($p)
            .($p['extra'] > 0 ? ', extra bed '.$p['extra'] : '').($p['sarapan'] > 0 ? ', sarapan tambahan '.$p['sarapan'].' orang' : '');

        return $this->transaksiKamar(collect($rencana)->pluck('tipe')->all(), function () use ($r, $masuk, $keluar, $oleh, $olehStaf, $baris, $awal, $rencana, $tanggalBerubah, $lama, $totalLama, $teks, $instansiBaru) {
            $tipe = $this->kunciTipe(collect($rencana)->pluck('tipe')->unique()->values()->all());
            $tidakTersedia = fn (RoomType $t, ?string $kasur) => ValidationException::withMessages(['tanggal' => 'Kamar '.$t->name.($kasur ? ' '.Room::labelKasur($kasur) : '')
                .' tidak tersedia pada tanggal itu. Pilih tanggal lain atau hubungi resepsionis.']);
            if ($olehStaf) {
                $this->periksaSisa($tipe, collect($rencana)->countBy('tipe')->all(), $masuk, $keluar, $r->id);
            } else {
                $sisa = $this->ketersediaan->sisa($masuk, $keluar, array_keys($tipe->all()), $r->id);
                foreach (collect($rencana)->groupBy('tipe') as $id => $g) {
                    if (($sisa[$id] ?? 0) < $g->count()) {
                        throw $tidakTersedia($tipe[$id], $g->first()['kasur']);
                    }
                }
            }

            // Kamar yang dipertahankan: tipe dan jenis kasur sama, dan masih bebas pada tanggal baru
            $tetap = [];
            foreach ($baris as $k) {
                $p = $rencana[$k->id];
                if ($k->room_id && $p['tipe'] === (int) $k->room_type_id && $p['kasur'] === $k->room?->bed_type
                    && $this->ketersediaan->bebas($k->room_id, $masuk, $keluar, $r->id)) {
                    $tetap[$k->id] = Room::with('roomType')->lockForUpdate()->find($k->room_id);
                }
            }
            $dipakai = collect($tetap)->map(fn (Room $x) => $x->id)->values()->all();

            $rincian = $tanggalBerubah ? ['tanggal '.$lama.' → '.self::rentang($masuk, $keluar)] : [];
            $pembagian = [];
            foreach ($baris as $i => $k) {
                $no = $i + 1;
                $p = $rencana[$k->id];
                $t = $tipe[$p['tipe']];
                $tamu = ['dewasa' => $p['dewasa'], 'anak' => $p['anak']];
                $room = $tetap[$k->id] ?? null;
                if (! $room) {
                    $calon = $this->calonKasur($t, $p['kasur'], $tamu, $p['extra']);
                    if ($calon === []) {
                        throw ValidationException::withMessages(['kamar' => "{$t->name} tidak punya jenis kasur untuk ".self::teksTamu($tamu).' dalam satu kamar.']);
                    }
                    foreach ($calon as $b) {
                        if ($room = $this->ketersediaan->ambilKamar($t->id, $b, $masuk, $keluar, $r->id, $dipakai)) {
                            break;
                        }
                    }
                    if (! $room) {
                        throw $olehStaf
                            ? ValidationException::withMessages(['kamar' => "Kamar {$no}: ".PilihanKamar::namaPendek($t).($p['kasur'] ? ' · '.Room::labelKasur($p['kasur']) : '')
                                .' tidak tersedia pada tanggal itu. Pilih tipe atau jenis kasur lain.'])
                            : $tidakTersedia($t, $p['kasur']);
                    }
                    $dipakai[] = $room->id;
                }
                if (! $t->muatKasur($room->bed_type, $tamu['dewasa'], $tamu['anak'], $p['extra'])) {
                    $perlu = $t->extraPerlu($room->bed_type, $tamu['dewasa'], $tamu['anak']);
                    $bisaExtra = $perlu !== null && $perlu <= $this->tambahan->extraTersedia();
                    throw ValidationException::withMessages(['kamar' => Room::labelKasur($room->bed_type).' hanya muat '.$t->teksKapasitas($room->bed_type)
                        .($p['extra'] > 0 ? " ditambah {$p['extra']} extra bed" : '').", sedangkan kamar {$no} untuk ".self::teksTamu($tamu).'. '
                        .($bisaExtra ? 'Tambahkan extra bed atau pilih jenis kasur lain.' : 'Silakan pilih jenis kasur atau tipe kamar lain.')]);
                }
                $pilih = $this->tambahan->periksa(['extra' => $p['extra'], 'sarapan' => $p['sarapan']], $t, "kamar {$no}", 'tambahan', $room->bed_type, $tamu['dewasa'], $tamu['anak']);

                $sebelum = $teks($k->roomType, $k->room?->bed_type, $awal[$k->id]);
                $nomorLama = $k->room?->room_number;
                $gantiTipe = $t->id !== (int) $k->room_type_id;
                $k->update(['room_type_id' => $t->id, 'room_id' => $room->id, 'check_in_date' => $masuk->toDateString(), 'check_out_date' => $keluar->toDateString()]
                    + ($gantiTipe ? ['price_per_night' => $t->base_price, 'discount_type' => null, 'discount_value' => null] : []));
                $this->tambahan->ganti($k->fresh(), $r, $pilih, $oleh);
                $sesudah = $teks($t, $room->bed_type, array_merge($p, $pilih));
                if ($sebelum !== $sesudah) {
                    $rincian[] = "kamar {$no} {$sebelum} → {$sesudah}";
                } elseif ($nomorLama && $nomorLama !== $room->room_number) {
                    // Jenis kasur dipertahankan: kamar lama sudah dipesan tamu lain pada tanggal baru
                    $rincian[] = "kamar {$no} nomor {$nomorLama} → {$room->room_number} (jenis kasur sama)";
                }
                $pembagian[] = "Kamar {$no} {$t->name} · ".Room::labelKasur($room->bed_type).": {$tamu['dewasa']} dewasa".($tamu['anak'] > 0 ? " {$tamu['anak']} anak" : '');
            }

            $this->susunUlangNota($r);
            $nota = $r->stayInvoice()->where('status', '!=', 'cancelled')->first();
            $totalBaru = (float) $nota?->total_amount;
            if (! $olehStaf && $totalBaru < $r->dpDibayar()) {
                throw ValidationException::withMessages(['kamar' => 'Perubahan ini membuat total lebih kecil dari uang muka. Hubungi resepsionis.']);
            }
            $rincian[] = 'total '.self::rp($totalLama).' → '.self::rp($totalBaru);
            if ($instansiBaru) {
                // Yang bertambah dibayar, yang berkurang ditahan (tanpa pengembalian dana sekarang)
                $rincian = [...$rincian, ...$this->sesuaikanUangMukaInstansi($r)];
            } elseif ($nota && ($lebih = self::kelebihanBayar($nota)) > 0) {
                // Oleh Front Office total boleh turun di bawah yang sudah dibayar: selisihnya masuk antrean pengembalian dana
                $asal = Payment::where('invoice_id', $nota->id)->where('transaction_type', 'payment')->where('status', 'success')->orderBy('id')->first();
                // Setelah commit (pratinjau yang di-rollback tidak mengembalikan dana): otomatis lewat Midtrans atau antrean
                DB::afterCommit(fn () => app(PengembalianDana::class)->kembalikan($nota, $lebih,
                    "Reservasi {$r->reservation_code} diubah, total lebih kecil dari yang sudah dibayar", $asal, "Perubahan reservasi {$r->reservation_code}"));
                $rincian[] = 'selisih '.self::rp($lebih).' masuk antrean pengembalian dana';
            }
            $this->catat($r, 'confirmed', $oleh, Reservation::AWALAN_PEMBAGIAN.implode('; ', $pembagian));
            $this->catat($r, 'confirmed', $oleh, ($oleh && $olehStaf ? "Reservasi diubah oleh {$oleh->name}: " : self::AWALAN_UBAH).implode('; ', $rincian));

            return $rincian;
        });
    }

    /** Yang sudah dibayar melebihi total nota, dikurangi pengembalian yang sudah diajukan dan belum selesai. */
    public static function kelebihanBayar(Invoice $nota): float
    {
        $menunggu = (float) Payment::where('invoice_id', $nota->id)->where('transaction_type', 'refund')->where('status', 'pending')->sum('amount');

        return max(0.0, round((float) $nota->paid_amount - $menunggu - (float) $nota->total_amount));
    }

    /**
     * Pratinjau ubahReservasi tanpa menyimpan: perubahan dijalankan lalu dibatalkan (rollback), jadi total dan galatnya sama
     * persis dengan saat disimpan.
     *
     * @return array{total: float, rincian: list<string>}
     *
     * @throws ValidationException
     */
    public function pratinjauUbah(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, ?User $oleh = null, bool $olehStaf = false): array
    {
        DB::beginTransaction();
        try {
            $rincian = $this->ubahReservasi(Reservation::findOrFail($r->id), $masuk, $keluar, $kamar, $oleh, $olehStaf);

            return ['total' => (float) Invoice::where('reservation_id', $r->id)->where('invoice_type', 'stay')->where('status', '!=', 'cancelled')->value('total_amount'), 'rincian' => $rincian];
        } finally {
            DB::rollBack();
        }
    }

    /* ======================== Perubahan reservasi instansi (aturan baru) ======================== */

    /*
     * Perubahan reservasi instansi aturan baru sebelum check-in, hanya oleh Manager: "yang bertambah dibayar, yang berkurang
     * ditahan". Uang muka wajib (dp_amount_required) dihitung ulang dengan uangMukaInstansi dari nota yang disusun ulang.
     * - Sudah dibayar kurang dari uang muka wajib baru: kekurangan dibayar sebelum check-in (tanpa batas jam, tanpa batal
     *   otomatis; status tetap confirmed). checkIn menolak sampai lunas.
     * - Sudah dibayar lebih (atau total turun): tidak ada pengembalian dana sekarang. Pembayaran tetap di nota sebagai saldo
     *   ditahan; saat check-out mengurangi tagihan, sisanya diproses sebagai lebih bayar check-out yang sudah ada.
     * Kekurangan dan saldo dihitung dari data (tanpa kolom baru): dp_amount_required dan Reservation::dpDibayar.
     */

    /** Reservasi instansi aturan baru yang terkonfirmasi dan belum satu kamar pun check-in. */
    private static function instansiBaruSebelumCheckIn(Reservation $r): bool
    {
        return $r->status === 'confirmed' && self::aturanInstansiBaru($r)
            && ! $r->loadMissing('rooms')->rooms->contains(fn ($b) => in_array($b->status, ['checked_in', 'checked_out'], true));
    }

    /** Kekurangan uang muka setelah perubahan (instansi aturan baru, sebelum check-in), atau 0. */
    public static function kekuranganUangMuka(Reservation $r): float
    {
        return self::instansiBaruSebelumCheckIn($r) ? max(0.0, round((float) $r->dp_amount_required - $r->dpDibayar())) : 0.0;
    }

    /** Kelebihan uang yang ditahan setelah perubahan (instansi aturan baru, sebelum check-in), atau 0. */
    public static function saldoDitahan(Reservation $r): float
    {
        return self::instansiBaruSebelumCheckIn($r) && (float) $r->dp_amount_required > 0
            ? max(0.0, round($r->dpDibayar() - (float) $r->dp_amount_required)) : 0.0;
    }

    /**
     * Setelah nota disusun ulang: dp_amount_required = uangMukaInstansi. Panggil di dalam transaksi perubahan.
     *
     * @return list<string> rincian untuk log dan pesan: uang muka wajib lama → baru, kekurangan atau saldo ditahan
     */
    private function sesuaikanUangMukaInstansi(Reservation $r): array
    {
        $lama = (float) $r->dp_amount_required;
        $baru = $this->uangMukaInstansi($r);
        $r->update(['dp_amount_required' => $baru]);
        $rincian = [];
        if (round($lama) !== round($baru)) {
            $rincian[] = 'uang muka wajib '.self::rp($lama).' → '.self::rp($baru);
        }
        $dibayar = $r->dpDibayar();
        if ($baru > $dibayar) {
            $rincian[] = 'kurang bayar '.self::rp($baru - $dibayar).', dilunasi sebelum check-in';
        } elseif ($dibayar > $baru) {
            $rincian[] = 'saldo ditahan '.self::rp($dibayar - $baru).', mengurangi tagihan saat check-out';
        }

        return $rincian;
    }

    /**
     * Manager mengubah reservasi instansi aturan baru sebelum check-in: tanggal (semua kamar) dan susunan kamar lewat pemilih
     * kamar instansi ($kamar = id kamar terpilih). Kamar yang tetap dipilih dipertahankan; kamar yang tidak dipilih lagi
     * dilepas (baris dibatalkan, tidak ditagih); kamar baru ditambahkan. Baris yang dilepas dipakai ulang untuk kamar baru
     * (tipe sama dulu), jadi naik/turun tipe tercatat "Kamar 105 Standard → Kamar 201 Deluxe". Harga: tipe sama tetap
     * memakai harga dan potongan baris itu; tipe lain memakai harga baris tipe itu di reservasi ini, atau harga dasar tipe.
     * Ketersediaan (periksaKamarBebas, periksaSisa, kunci tipe), batas instansi Baru, dan MAKS_MALAM_INSTANSI tetap berlaku.
     * Peringatan tanggal (KetentuanReservasi::peringatanUbahTanggal) mewajibkan alasan. Nota disusun ulang lewat alur
     * yang sama, lalu uang muka wajib dihitung ulang (sesuaikanUangMukaInstansi). Dicatat di reservation_logs.
     *
     * @param  list<int|string>  $kamar
     * @return list<string> rincian perubahan "sebelum → sesudah"
     */
    public function ubahInstansi(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, User $oleh, ?string $alasan = null): array
    {
        return KunciAksi::jalankan('ubah:reservasi:'.$r->id, 60, fn () => $this->ubahInstansiTanpaKunci($r, $masuk, $keluar, $kamar, $oleh, $alasan));
    }

    private function ubahInstansiTanpaKunci(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, User $oleh, ?string $alasan): array
    {
        if (! $oleh->hasRole('manager')) {
            throw ValidationException::withMessages(['kamar' => KetentuanReservasi::TEKS_HANYA_MANAGER]);
        }
        $r->load('rooms.room', 'rooms.roomType', 'logs', 'stayInvoice', 'institution');
        if ($r->status !== 'confirmed' || ! self::aturanInstansiBaru($r) || $r->kamarBerlaku()->contains(fn ($k) => $k->status !== 'booked')) {
            throw ValidationException::withMessages(['kamar' => 'Hanya reservasi instansi terkonfirmasi yang belum check-in.']);
        }
        $this->periksaTanggal($masuk, $keluar, self::MAKS_MALAM_INSTANSI);
        $this->periksaBatasInstansiBaru($r, (int) $masuk->diffInDays($keluar), 'tanggal');
        $this->periksaSkemaMalam($r, (int) $masuk->diffInDays($keluar), 'tanggal');
        $ids = array_values(array_unique(array_map('intval', $kamar)));
        if ($ids === []) {
            throw ValidationException::withMessages(['kamar' => 'Pilih minimal satu kamar. Untuk membatalkan semua kamar, gunakan Batalkan.']);
        }
        $alasan = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $alasan)), 0, 150);
        $peringatan = KetentuanReservasi::peringatanUbahTanggal($r->masuk(), $masuk);
        if ($peringatan !== [] && $alasan === '') {
            throw ValidationException::withMessages(['alasanUbah' => 'Isi alasan perubahan.']);
        }

        $baris = $r->kamarBerlaku()->values();
        $tetap = $baris->filter(fn ($b) => $b->room_id && in_array((int) $b->room_id, $ids, true))->values();
        $lepas = $baris->reject(fn ($b) => $tetap->contains('id', $b->id))->values();
        $baru = array_values(array_diff($ids, $tetap->pluck('room_id')->map(fn ($id) => (int) $id)->all()));
        $tanggalBerubah = $masuk->toDateString() !== $r->masuk()->toDateString() || $keluar->toDateString() !== $r->keluar()->toDateString();
        if (! $tanggalBerubah && $lepas->isEmpty() && $baru === []) {
            throw ValidationException::withMessages(['kamar' => 'Belum ada yang diubah.']);
        }
        $rooms = Room::with('roomType')->whereIn('id', $ids)->get()->keyBy('id');
        if ($rooms->count() !== count($ids)) {
            throw ValidationException::withMessages(['kamar' => 'Kamar tidak ditemukan.']);
        }
        $lamaRentang = self::rentang($r->masuk(), $r->keluar());
        $totalLama = (float) $r->stayInvoice?->total_amount;
        $nama = fn (?Room $x, ?RoomType $t) => 'Kamar '.($x?->room_number ?? '-').' '.($t ? PilihanKamar::namaPendek($t) : '');

        return $this->transaksiKamar($rooms->pluck('room_type_id')->all(), function () use ($r, $masuk, $keluar, $oleh, $alasan, $peringatan, $ids, $tetap, $lepas, $baru, $tanggalBerubah, $lamaRentang, $totalLama, $nama, $baris) {
            $kunci = Room::with('roomType')->whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
            $tipe = $this->kunciTipe($kunci->pluck('room_type_id')->unique()->values()->all());
            foreach ($ids as $id) {
                $this->periksaKamarBebas($kunci->get($id), $masuk, $keluar, $r->id, pesanBentrok: 'Kamar %s sudah dipakai reservasi lain pada tanggal itu. Pilih kamar lain.');
            }
            $this->periksaSisa($tipe, $kunci->countBy('room_type_id')->all(), $masuk, $keluar, $r->id);

            // Harga per tipe: dari baris tipe itu di reservasi ini (harga kesepakatan), atau harga dasar tipe
            $acuan = $baris->groupBy('room_type_id')->map->first();
            $harga = fn (RoomType $t) => ($a = $acuan->get($t->id))
                ? ['price_per_night' => $a->price_per_night, 'discount_type' => $a->discount_type, 'discount_value' => $a->discount_value]
                : ['price_per_night' => $t->base_price, 'discount_type' => null, 'discount_value' => null];
            $tanggal = ['check_in_date' => $masuk->toDateString(), 'check_out_date' => $keluar->toDateString()];

            $rincian = $tanggalBerubah ? ['tanggal '.$lamaRentang.' → '.self::rentang($masuk, $keluar)] : [];
            foreach ($tetap as $b) {
                $b->update($tanggal);
            }
            // Kamar baru: pakai ulang baris yang dilepas (tipe sama dulu), sisanya baris baru
            $sisaLepas = $lepas->all();
            $baruUrut = collect($baru)->sortBy(fn ($id) => collect($sisaLepas)->contains('room_type_id', $kunci[$id]->room_type_id) ? 0 : 1)->values();
            foreach ($baruUrut as $id) {
                $room = $kunci[$id];
                $t = $tipe[$room->room_type_id];
                $i = collect($sisaLepas)->search(fn ($b) => (int) $b->room_type_id === (int) $t->id);
                $i = $i === false ? array_key_first($sisaLepas) : $i;
                if ($i !== null) {
                    $b = $sisaLepas[$i];
                    unset($sisaLepas[$i]);
                    $gantiTipe = (int) $b->room_type_id !== (int) $t->id;
                    $sebelum = $nama($b->room, $b->roomType);
                    $b->update(['room_type_id' => $t->id, 'room_id' => $room->id] + $tanggal + ($gantiTipe ? $harga($t) : []));
                    if ($gantiTipe) {
                        $this->tambahan->ganti($b->fresh(), $r, ['extra' => 0, 'sarapan' => 0], $oleh);
                    }
                    $rincian[] = $sebelum.' → '.$nama($room, $t);
                } else {
                    $h = $harga($t);
                    $this->barisKamar($r, $t, $room, $masuk, $keluar, (float) $h['price_per_night'], $h['discount_type'], $h['discount_value'] !== null ? (float) $h['discount_value'] : null);
                    $rincian[] = 'tambah '.$nama($room, $t);
                }
            }
            foreach ($sisaLepas as $b) {
                $this->tambahan->ganti($b, $r, ['extra' => 0, 'sarapan' => 0], $oleh);
                $b->update(['status' => 'cancelled']);
                $rincian[] = 'kurangi '.$nama($b->room, $b->roomType);
            }

            $this->susunUlangNota($r);
            $totalBaru = (float) $r->stayInvoice()->where('status', '!=', 'cancelled')->value('total_amount');
            $rincian[] = 'total '.self::rp($totalLama).' → '.self::rp($totalBaru);
            $uangMuka = $this->sesuaikanUangMukaInstansi($r);
            $jumlah = $r->rooms()->whereNotIn('status', ['moved', 'cancelled'])->count();
            $this->catat($r, 'confirmed', $oleh, "Reservasi instansi diubah oleh {$oleh->name} ({$jumlah} kamar): ".implode('; ', $rincian));
            $this->catat($r, 'confirmed', $oleh, 'Uang muka setelah perubahan: '.(implode('; ', $uangMuka) ?: 'tidak berubah')
                .($alasan !== '' ? '. Alasan: '.$alasan : '').($peringatan !== [] ? ' (peringatan tanggal ditampilkan)' : ''));

            return [...$rincian, ...$uangMuka];
        });
    }

    /**
     * Pratinjau ubahInstansi tanpa menyimpan (dijalankan lalu dibatalkan), untuk Manager: total, rincian, uang muka wajib
     * lama dan baru, sudah dibayar, kekurangan atau saldo ditahan.
     *
     * @return array{total: float, rincian: list<string>, dpLama: float, dpBaru: float, dibayar: float, kurang: float, saldo: float}
     *
     * @throws ValidationException
     */
    public function pratinjauUbahInstansi(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, User $oleh, ?string $alasan = null): array
    {
        $dpLama = (float) $r->dp_amount_required;
        DB::beginTransaction();
        try {
            // Alasan wajib diperiksa saat menyimpan; pratinjau tetap tampil selama alasan belum diisi
            $rincian = $this->ubahInstansi(Reservation::findOrFail($r->id), $masuk, $keluar, $kamar, $oleh, trim((string) $alasan) ?: 'pratinjau');
            $kini = Reservation::findOrFail($r->id);
            $dibayar = $kini->dpDibayar();
            $dpBaru = (float) $kini->dp_amount_required;

            return ['total' => (float) Invoice::where('reservation_id', $r->id)->where('invoice_type', 'stay')->where('status', '!=', 'cancelled')->value('total_amount'),
                'rincian' => $rincian, 'dpLama' => $dpLama, 'dpBaru' => $dpBaru, 'dibayar' => $dibayar,
                'kurang' => max(0.0, round($dpBaru - $dibayar)), 'saldo' => max(0.0, round($dibayar - $dpBaru))];
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Batalkan reservasi. Uang muka dikembalikan sesuai cancellation_refund_percent bila dibatalkan paling lambat
     * batasPembatalan; selain itu uang muka tidak dikembalikan. Pengembalian dananya dicatat di menu Pembayaran.
     *
     * @return float jumlah uang muka yang dikembalikan
     */
    public function batalkan(Reservation $r, ?string $alasan, ?User $oleh): float
    {
        return KunciAksi::jalankan('batal:reservasi:'.$r->id, 60, fn () => $this->batalkanTanpaKunci($r, $alasan, $oleh));
    }

    private function batalkanTanpaKunci(Reservation $r, ?string $alasan, ?User $oleh): float
    {
        if (! in_array($r->status, ['pending_payment', 'waiting_approval', 'confirmed'], true)) {
            throw ValidationException::withMessages(['status' => 'Reservasi ini tidak bisa dibatalkan lagi.']);
        }
        if ($r->loadMissing('rooms')->rooms->contains('status', 'checked_in')) {
            throw ValidationException::withMessages(['status' => 'Tamu sudah check-in; gunakan check-out.']);
        }
        $kembali = $this->pengembalian($r);
        $dp = $r->dpDibayar();

        DB::transaction(function () use ($r, $alasan, $oleh, $kembali, $dp) {
            $keterangan = match (true) {
                $dp <= 0 => null,
                $kembali > 0 => 'uang muka '.self::teksKembali($r).' ('.self::rp($kembali).')',
                // Instansi aturan baru: lewat batas batal gratis (atau disetujui tanpa masa batal gratis), uang muka hangus
                self::aturanInstansiBaru($r) => 'Batal kurang dari '.self::hariBatalGratisInstansi().' hari sebelum check-in, uang muka hangus',
                default => 'uang muka tidak dikembalikan karena lewat batas pengembalian ('.self::teksWaktu(self::batasPembatalan($r)).')',
            };
            $this->akhiri($r, 'cancelled', $alasan.($keterangan ? '; '.$keterangan : ''), $oleh,
                'Dibatalkan'.($keterangan ? '; '.$keterangan : ''));
            // Uang muka yang kembali: otomatis lewat Midtrans bila metodenya mendukung, selain itu antrean Keuangan > Pembayaran
            // (tamu mengisi rekening tujuan). Dijalankan setelah commit agar pembatalan yang gagal tidak mengembalikan dana.
            if ($kembali > 0 && $nota = $r->invoices()->where('invoice_type', 'stay')->orderByDesc('id')->first()) {
                $asal = Payment::where('invoice_id', $nota->id)->where('payment_purpose', 'down_payment')
                    ->where('transaction_type', 'payment')->where('status', 'success')->orderBy('id')->first();
                DB::afterCommit(fn () => app(PengembalianDana::class)->kembalikan($nota, $kembali,
                    "Reservasi {$r->reservation_code} dibatalkan, uang muka ".self::teksKembali($r), $asal, "Pembatalan reservasi {$r->reservation_code}"));
            }
        });

        return $kembali;
    }

    /**
     * Penjadwal: reservasi yang uang mukanya tidak dibayar sampai batas waktu dibatalkan otomatis.
     *
     * @return list<Reservation> reservasi yang dibatalkan
     */
    public function batalkanKedaluwarsa(): array
    {
        return Reservation::where('status', 'pending_payment')->where('dp_due_at', '<=', now())->get()
            ->filter(fn (Reservation $r) => $this->batalkanBilaKedaluwarsa($r))
            ->map->fresh()->values()->all();
    }

    /** Batalkan satu reservasi bila batas bayar uang mukanya sudah lewat. Benar bila dibatalkan sekarang. */
    public function batalkanBilaKedaluwarsa(Reservation $r): bool
    {
        if ($r->status !== 'pending_payment' || ! $r->dp_due_at?->lte(now())) {
            return false;
        }

        return DB::transaction(function () use ($r) {
            $kini = Reservation::whereKey($r->id)->lockForUpdate()->first();
            if ($kini->status !== 'pending_payment') {
                return false;
            }
            // Reservasi instansi yang disetujui juga: semua baris kamar dibatalkan (kamar dilepas) dan notanya ditutup
            $this->akhiri($kini, 'cancelled', 'Batal otomatis: uang muka tidak dibayar sampai '.self::teksWaktu($kini->dp_due_at).($kini->instansi() ? ', kamar dilepas' : ''), null,
                'Batal otomatis, uang muka tidak dibayar');
            $r->refresh();

            return true;
        });
    }

    /** Penjadwal: tamu yang tidak datang sampai batasnya (batasTidakDatang) ditandai no_show, uang muka hangus. */
    public function tandaiTidakDatang(): int
    {
        $n = 0;
        Reservation::where('status', 'confirmed')
            ->whereHas('rooms', fn ($q) => $q->where('status', 'booked')->where('check_in_date', '<=', today()->toDateString()))
            ->whereDoesntHave('rooms', fn ($q) => $q->whereIn('status', ['checked_in', 'checked_out']))
            ->with('rooms', 'logs')
            ->get()
            ->each(function (Reservation $r) use (&$n) {
                $batas = self::batasTidakDatang($r);
                if (! $batas || now()->lt($batas)) {
                    return;
                }
                $terlambat = $r->datangTerlambat() !== null;
                $ditandai = DB::transaction(function () use ($r, $batas, $terlambat) {
                    // Tamu bisa saja baru check-in saat penjadwal berjalan
                    if (Reservation::whereKey($r->id)->lockForUpdate()->value('status') !== 'confirmed') {
                        return false;
                    }
                    // "Tamu tidak datang sampai 3 Nov 2026 pukul 12.00 WITA, uang muka hangus"
                    $sampai = 'tidak datang sampai '.$batas->translatedFormat('j M Y').' pukul '.$batas->format('H.i').' WITA, uang muka hangus';
                    $this->akhiri($r, 'no_show', ($terlambat ? 'Tamu datang terlambat ' : 'Tamu ').$sampai, null, 'Tamu tidak datang, uang muka hangus');

                    return true;
                });
                $n += $ditandai ? 1 : 0;
            });

        return $n;
    }

    /**
     * Batas tahan kamar: sampai waktu ini reservasi yang belum check-in tetap ditahan (malam yang terlewat tetap ditagih),
     * sesudahnya penjadwal menandainya tidak datang. Satu sumber untuk penjadwal dan semua teks (batasNoShow, lencana,
     * halaman tamu, WA/email, Check-in). Jam = jam check-out (check_out_time); N = dp_instansi_nights.
     *
     * | Tamu                                   | Tanpa kabar terlambat  | Ada kabar (catatTerlambat)                     |
     * | Umum                                   | tanggal masuk + 1 hari | tanggal check-out                              |
     * | Instansi aturan baru, menginap <= N    | tanggal check-out      | tanggal check-out                              |
     * | Instansi aturan baru, menginap > N     | tanggal masuk + N hari | tanggal check-out                              |
     * | Instansi disetujui sebelum aturan baru | tanggal masuk + 1 hari | perkiraan tiba + 1 hari (paling lambat check-out) |
     *
     * Aturan baru = aturanInstansiBaru (disetujui sejak instansi_rule_since). Menginap = malam terpanjang di antara baris kamar.
     */
    public static function batasTidakDatang(Reservation $r): ?CarbonImmutable
    {
        $masuk = $r->masuk();
        $keluar = $r->keluar();
        if (! $masuk || ! $keluar) {
            return null;
        }
        [$jam, $menit] = array_map('intval', explode('.', self::jamCheckOut()));
        $akhir = $keluar->toImmutable()->setTime($jam, $menit);
        $terlambat = $r->datangTerlambat();
        if (self::aturanInstansiBaru($r)) {
            $n = self::malamUangMukaInstansi();
            if ($terlambat || $r->malamTerpanjang() <= $n) {
                return $akhir;
            }

            return $masuk->toImmutable()->addDays($n)->setTime($jam, $menit)->min($akhir);
        }
        if (! $terlambat) {
            return $masuk->toImmutable()->addDay()->setTime($jam, $menit)->min($akhir);
        }
        // Instansi yang disetujui sebelum aturan baru: aturan lama (sehari setelah perkiraan tiba)
        if ($r->instansi()) {
            return $terlambat['tiba']->toImmutable()->addDay()->setTime($jam, $menit)->min($akhir);
        }

        // Tamu umum yang mengabarkan terlambat: perkiraan tiba hanya catatan, kamar ditahan sampai tanggal check-out
        return $akhir;
    }

    /**
     * Keterangan di isian "Tamu datang terlambat": sampai kapan kamar ditahan setelah kabar dicatat (aturan yang sama
     * dengan batasTidakDatang). Instansi aturan lama: sehari setelah perkiraan tiba; selain itu sampai tanggal check-out.
     */
    public static function teksTahanSetelahKabar(Reservation $r): string
    {
        $jam = self::jamCheckOut();
        if ($r->instansi() && ! self::aturanInstansiBaru($r)) {
            return "Tamu ditunggu sampai pukul {$jam} WITA sehari setelah perkiraan tiba.";
        }
        $keluar = $r->status === 'checked_in'
            ? $r->rooms->where('status', 'booked')->max(fn ($b) => $b->check_out_date->toDateString())
            : $r->keluar()?->toDateString();

        return ($r->status === 'checked_in' ? 'Kamar yang belum check-in' : 'Kamar').' ditahan sampai tanggal check-out'
            .($keluar ? ', '.CarbonImmutable::parse($keluar)->translatedFormat('j F Y').' pukul '.$jam.' WITA' : '').'.';
    }

    /** "Senin, 12 Okt 2026 pukul 12.00 WITA": batas tahan kamar (batasTidakDatang), atau null. */
    public static function teksDitahanSampai(Reservation $r): ?string
    {
        $b = self::batasTidakDatang($r);

        return $b ? $b->translatedFormat('l, j M Y').' pukul '.$b->format('H.i').' WITA' : null;
    }

    /**
     * "Tamu datang terlambat" untuk kamar yang belum check-in: reservasi terkonfirmasi yang belum check-in, atau
     * rombongan yang sebagian kamarnya sudah check-in (peserta menyusul). Tanggal menginap tidak berubah: kamar tetap
     * ditahan (dan ditagihkan) sejak tanggal masuk, sampai batas tahan kamar (batasTidakDatang). Perkiraan tiba paling
     * lambat sehari sebelum tanggal keluar, supaya tersisa minimal 1 malam. Dicatat di reservation_logs; bila diubah
     * lagi, log terbaru yang berlaku.
     */
    public function catatTerlambat(Reservation $r, CarbonInterface $tiba, ?string $catatan, User $oleh): void
    {
        $r->loadMissing('rooms');
        $tunggu = $r->rooms->where('status', 'booked');
        $sudahMasuk = $r->rooms->contains(fn ($k) => in_array($k->status, ['checked_in', 'checked_out'], true));
        $boleh = $tunggu->isNotEmpty() && (($r->status === 'confirmed' && ! $sudahMasuk) || ($r->status === 'checked_in' && $sudahMasuk));
        if (! $boleh) {
            throw ValidationException::withMessages(['tiba' => 'Hanya untuk kamar yang belum check-in pada reservasi terkonfirmasi atau rombongan yang sedang menginap.']);
        }
        $masuk = CarbonImmutable::parse($tunggu->min(fn ($k) => $k->check_in_date->toDateString()));
        $keluar = CarbonImmutable::parse($tunggu->max(fn ($k) => $k->check_out_date->toDateString()));
        $tiba = CarbonImmutable::parse($tiba)->startOfMinute();
        if ($tiba->lt($masuk->startOfDay())) {
            throw ValidationException::withMessages(['tiba' => 'Perkiraan tiba tidak boleh sebelum tanggal masuk, '.$masuk->translatedFormat('j F Y').'.']);
        }
        if ($tiba->toDateString() >= $keluar->toDateString()) {
            throw ValidationException::withMessages(['tiba' => 'Perkiraan tiba harus sebelum tanggal keluar ('.$keluar->translatedFormat('j F Y').'), minimal 1 malam tersisa.']);
        }
        if ($tiba->lt(now()->startOfMinute())) {
            throw ValidationException::withMessages(['tiba' => 'Perkiraan tiba sudah lewat.']);
        }
        $catatan = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $catatan)), 0, 150);

        $this->catat($r, $r->status, $oleh, Reservation::AWALAN_TERLAMBAT.$tiba->format('Y-m-d H:i').($catatan !== '' ? ' · '.$catatan : ''));
    }

    /** "Datang terlambat · perkiraan Sabtu 20.00" untuk lencana staf, atau null. */
    public static function lencanaTerlambat(Reservation $r): ?string
    {
        $t = $r->datangTerlambat();

        if (! $t) {
            return null;
        }
        $b = $r->status === 'confirmed' ? self::batasTidakDatang($r) : null;

        return 'Datang terlambat · perkiraan '.$t['tiba']->translatedFormat('l H.i').($b ? ' · ditahan sampai '.$b->translatedFormat('j M H.i') : '');
    }

    /** Kalimat di halaman reservasi tamu yang dicatat datang terlambat, atau null. */
    public static function teksDatangTerlambat(Reservation $r): ?string
    {
        $t = $r->status === 'confirmed' ? $r->datangTerlambat() : null;

        return $t ? 'Kami mencatat Anda akan tiba '.$t['tiba']->translatedFormat('l, j M').' sekitar pukul '.$t['tiba']->format('H.i')
            .'. Kamar tetap kami tahan sampai '.self::teksDitahanSampai($r).'.' : null;
    }

    /** Info di dialog check-in bagi tamu yang tiba setelah tanggal masuk: malam yang terlewat tetap ditagihkan. */
    public static function teksMalamDitahan(Reservation $r): ?string
    {
        $masuk = $r->masuk();
        if (! $masuk || ! $masuk->lt(today())) {
            return null;
        }
        $akhir = today()->subDay();
        $malam = $masuk->isSameDay($akhir) ? $masuk->translatedFormat('j M') : $masuk->translatedFormat('j M').'–'.$akhir->translatedFormat('j M');

        $sampai = $r->status === 'confirmed' ? self::teksDitahanSampai($r) : null;

        return "Malam {$malam} tetap ditagihkan karena kamar ditahan untuk tamu".($sampai ? " (ditahan sampai {$sampai})" : '').'.';
    }

    /* ================= Datang sebagian (rombongan) ================= */

    /**
     * Pengingat datang sebagian: baris kamar yang belum check-in padahal kamar lain di reservasi itu sudah check-in,
     * mulai jam check-out sehari setelah tanggal masuk baris itu sampai jam check-out tanggal keluarnya. Tidak dilepas
     * otomatis: kamar tetap ditahan sampai FO menjalankan check-in atau Lepas kamar (lepasKamar).
     *
     * @return Collection<int, ReservationRoom>
     */
    public static function kamarBelumCheckIn(Reservation $r, ?CarbonInterface $kini = null): Collection
    {
        if ($r->status !== 'checked_in') {
            return collect();
        }
        $r->loadMissing('rooms.room', 'rooms.roomType');
        if (! $r->rooms->contains(fn ($b) => in_array($b->status, ['checked_in', 'checked_out'], true))) {
            return collect();
        }
        $kini ??= now();
        [$jam, $menit] = array_map('intval', explode('.', self::jamCheckOut()));

        return $r->rooms->where('status', 'booked')
            ->filter(fn (ReservationRoom $b) => $kini->gte($b->check_in_date->copy()->addDay()->setTime($jam, $menit))
                && $kini->lt($b->check_out_date->copy()->setTime($jam, $menit)))
            ->sortBy(fn (ReservationRoom $b) => [$b->room?->room_number ?? '', $b->id])
            ->values();
    }

    /** "1 kamar belum check-in" (kamarBelumCheckIn), atau null. */
    public static function lencanaBelumCheckIn(Reservation $r): ?string
    {
        $n = self::kamarBelumCheckIn($r)->count();

        return $n > 0 ? KetentuanReservasi::lencanaDatangSebagian($n) : null;
    }

    /**
     * Reservasi menginap yang punya kamar belum check-in (kamarBelumCheckIn), untuk dasbor FO/Manager.
     *
     * @return Collection<int, Reservation>
     */
    public static function rombonganBelumLengkap(): Collection
    {
        return Reservation::with('rooms.room', 'rooms.roomType', 'institution', 'customer')->where('status', 'checked_in')
            ->whereHas('rooms', fn ($q) => $q->where('status', 'booked')->where('check_in_date', '<', today()->toDateString()))
            ->orderBy('id')->get()
            ->filter(fn (Reservation $r) => self::kamarBelumCheckIn($r)->isNotEmpty())
            ->values();
    }

    /** "Kamar 103 · Standard": nama baris kamar untuk log dan pesan. */
    public static function namaBaris(ReservationRoom $b): string
    {
        return $b->room ? 'Kamar '.$b->room->room_number : ($b->roomType?->name ?? 'Kamar');
    }

    /**
     * Lepas kamar (FO/Manager) yang belum check-in pada reservasi yang sebagian kamarnya sudah check-in, misalnya peserta
     * batal mendadak. Baris dibatalkan dan kamarnya bebas dijual lagi; kamar lain tidak terpengaruh. Uang yang sudah
     * dibayar tidak dikembalikan: tagihan kamar itu menjadi sebesar porsi uang muka kamar itu lewat penyusunan nota yang
     * sama (NotaService::susunKamar, baris ReservationRoom::dilepas tetap ditagih).
     * - Instansi aturan baru (uang muka = N malam pertama, dp_instansi_nights): menginap <= N malam tidak berubah;
     *   lebih dari N malam, malam sesudah malam ke-N dihapus (tanggal keluar baris menjadi tanggal masuk + N).
     * - Reservasi lain (tamu umum, instansi aturan lama): tagihan kamar itu tidak berubah, karena porsi uang mukanya tidak
     *   dihitung per malam; tanpa pengembalian dana.
     * Dicatat di reservation_logs: "Kamar 103 dilepas: <alasan>".
     */
    public function lepasKamar(ReservationRoom $b, string $alasan, User $oleh): ReservationRoom
    {
        $alasan = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $alasan)), 0, 150);
        if ($alasan === '') {
            throw ValidationException::withMessages(['alasanLepas' => 'Isi alasan kamar dilepas.']);
        }

        return DB::transaction(function () use ($b, $alasan, $oleh) {
            $r = Reservation::whereKey($b->reservation_id)->lockForUpdate()->firstOrFail();
            $b = ReservationRoom::with('room', 'roomType')->whereKey($b->id)->lockForUpdate()->firstOrFail();
            $sudahMasuk = ReservationRoom::where('reservation_id', $r->id)->whereIn('status', ['checked_in', 'checked_out'])->exists();
            if ($r->status !== 'checked_in' || ! $sudahMasuk || $b->status !== 'booked') {
                throw ValidationException::withMessages(['alasanLepas' => 'Hanya kamar yang belum check-in pada rombongan yang sebagian kamarnya sudah check-in.']);
            }
            $n = self::malamUangMukaInstansi();
            $data = ['status' => 'cancelled', 'actual_check_out_at' => now()];
            if (self::aturanInstansiBaru($r) && $b->malam() > $n) {
                $data['check_out_date'] = $b->check_in_date->copy()->addDays($n)->toDateString();
            }
            $b->update($data);
            $this->susunUlangNota($r);
            $this->catat($r, $r->status, $oleh, self::namaBaris($b).' dilepas: '.$alasan);

            return $b;
        });
    }

    /* ======================== E. Check-in ======================== */

    /**
     * Check-in pada hari kedatangan mulai check_in_time. Mulai early_check_in_from tamu boleh early check-in tanpa biaya
     * tambahan, asalkan semua kamarnya sudah Siap; kedatangan sebelum itu dihitung menginap malam sebelumnya.
     * Tamu yang terlambat (tanggal kedatangan sudah lewat) bisa check-in kapan saja.
     * Nomor kamar ditetapkan untuk baris yang belum punya, kamar harus berstatus Siap; status kamar menjadi Terisi lewat RoomStatusService.
     *
     * Reservasi instansi hanya bisa check-in dengan bukti pemesanan yang cocok ($bukti = access_token hasil verifikasi
     * kode bukti), supaya jatah instansi tidak dipakai orang yang tidak ditugaskan.
     *
     * @param  array<int, int>  $penempatan  id baris reservasi => id kamar
     */
    /**
     * Lunasi biaya kamar walk-in perorangan di meja sebelum check-in (Reservation::wajibLunasSebelumCheckIn), lewat
     * pencatatan pembayaran yang sama dengan check-out (PembayaranService::catatManual). Null bila tidak ada sisa.
     */
    public function lunasiBiayaKamar(Reservation $r, string $metode, User $oleh, ?string $catatan = null): ?Payment
    {
        $sisa = app(FolioService::class)->belumLunasCheckIn($r);
        $nota = app(FolioService::class)->notaMenginap($r);

        return $sisa > 0 && $nota
            ? app(PembayaranService::class)->catatManual($nota, $sisa, $metode, 'settlement', $oleh, $catatan ?? 'Biaya kamar walk-in '.$r->reservation_code)
            : null;
    }

    public function checkIn(Reservation $r, array $penempatan, bool $ktpDitahan, ?string $namaKtp, User $oleh, ?string $bukti = null, ?array $hanya = null): void
    {
        KunciAksi::jalankan('checkin:reservasi:'.$r->id, 60, fn () => $this->checkInTanpaKunci($r, $penempatan, $ktpDitahan, $namaKtp, $oleh, $bukti, $hanya));
    }

    /** Check-in susulan: rombongan yang sebagian kamarnya sudah check-in dan masih punya kamar yang belum check-in. */
    public static function bolehCheckInSusulan(Reservation $r): bool
    {
        $r->loadMissing('rooms');

        return $r->status === 'checked_in' && $r->rooms->contains('status', 'booked')
            && $r->rooms->contains(fn ($b) => in_array($b->status, ['checked_in', 'checked_out'], true));
    }

    /**
     * $hanya: id baris yang check-in sekarang (check-in sebagian, misalnya sebagian peserta rombongan belum tiba); null =
     * semua kamar yang belum check-in. Sisanya tetap ditahan dan bisa check-in susulan (bolehCheckInSusulan) atau dilepas.
     */
    private function checkInTanpaKunci(Reservation $r, array $penempatan, bool $ktpDitahan, ?string $namaKtp, User $oleh, ?string $bukti = null, ?array $hanya = null): void
    {
        $r->loadMissing('rooms');
        // Reservasi instansi yang disetujui tetapi uang mukanya belum dibayar
        if ($r->status === 'pending_payment' && $r->instansi()) {
            throw ValidationException::withMessages(['status' => self::UANG_MUKA_BELUM]);
        }
        // Instansi aturan baru yang pesanannya bertambah: kekurangan uang muka lunas dulu (tanpa batas jam)
        if (($kurang = self::kekuranganUangMuka($r)) > 0) {
            throw ValidationException::withMessages(['status' => KetentuanReservasi::checkInKurangBayar($kurang)]);
        }
        $susulan = self::bolehCheckInSusulan($r);
        if ($r->status !== 'confirmed' && ! $susulan) {
            throw ValidationException::withMessages(['status' => 'Hanya reservasi terkonfirmasi yang bisa check-in.']);
        }
        $instansi = $r->instansi();
        // Reservasi instansi langsung (dibuat Manager, penanggung jawab hadir) tidak perlu kode bukti; check-in susulan
        // sudah diverifikasi saat kamar pertama check-in
        if (! $susulan && $r->perluBukti() && ! ($bukti && $r->access_token && hash_equals((string) $r->kodeBuktiMentah(), $bukti))) {
            throw ValidationException::withMessages(['status' => 'Reservasi instansi hanya bisa check-in setelah bukti pemesanan diverifikasi.']);
        }
        $masuk = $r->masuk();
        $sekarang = now();
        if ($masuk === null || $masuk->isAfter(today())) {
            throw ValidationException::withMessages(['status' => 'Check-in baru bisa pada tanggal kedatangan, '.$masuk?->translatedFormat('j F Y').'.']);
        }
        $masa = $masuk->isSameDay(today()) ? self::masaCheckIn() : 'normal';
        if ($masa === 'terlalu_pagi') {
            throw ValidationException::withMessages(['status' => 'Kedatangan sebelum pukul '.self::jamEarlyCheckIn()
                .' dihitung menginap malam sebelumnya. Ubah tanggal masuk reservasi terlebih dahulu.']);
        }
        $early = $masa === 'early';
        if ($ktpDitahan && blank($namaKtp)) {
            throw ValidationException::withMessages(['nama_ktp' => 'Isi nama sesuai KTP yang ditahan.']);
        }
        // Walk-in perorangan: biaya kamar (nota menginap utama) lunas dulu (setelah syarat tanggal dan jam); layanan selama menginap tetap saat check-out
        if ($sisa = app(FolioService::class)->belumLunasCheckIn($r)) {
            throw ValidationException::withMessages(['status' => 'Tamu langsung harus melunasi biaya kamar sebelum check-in. Sisa '.FolioService::rp($sisa).'.']);
        }

        // Perorangan: jumlah tamu dan extra bed per baris untuk pemeriksaan kapasitas bila kamarnya berjenis kasur lain
        $tamuBaris = $instansi ? [] : $this->pilihanUbah($r);

        DB::transaction(function () use ($r, $penempatan, $ktpDitahan, $namaKtp, $oleh, $instansi, $early, $sekarang, $hanya, $susulan, $tamuBaris) {
            $semua = ReservationRoom::where('reservation_id', $r->id)->where('status', 'booked')->lockForUpdate()->get();
            if ($semua->isEmpty()) {
                throw ValidationException::withMessages(['status' => 'Tidak ada kamar yang menunggu check-in.']);
            }
            $baris = $hanya === null ? $semua : $semua->whereIn('id', array_map('intval', $hanya))->values();
            if ($baris->isEmpty()) {
                throw ValidationException::withMessages(['status' => 'Pilih minimal satu kamar yang check-in sekarang.']);
            }
            if ($baris->contains(fn ($k) => $k->check_in_date->gt(today()))) {
                throw ValidationException::withMessages(['status' => 'Ada kamar yang tanggal masuknya belum tiba.']);
            }
            $dipakai = [];
            foreach ($baris as $k) {
                $roomId = (int) ($penempatan[$k->id] ?? $k->room_id);
                $room = $roomId ? Room::with('roomType')->lockForUpdate()->find($roomId) : null;
                $galat = "kamar.{$k->id}";
                if (! $room) {
                    throw ValidationException::withMessages([$galat => 'Pilih nomor kamar.']);
                }
                // Model campuran: kamar instansi ditetapkan saat persetujuan; menggantinya lewat Ganti kamar (alasan dicatat)
                if ($instansi && $k->room_id && $room->id !== (int) $k->room_id) {
                    throw ValidationException::withMessages([$galat => 'Kamar instansi sudah ditetapkan. Gunakan "Ganti kamar" dengan alasan untuk menggantinya.']);
                }
                if (in_array($room->id, $dipakai, true)) {
                    throw ValidationException::withMessages([$galat => "Kamar {$room->room_number} dipilih dua kali."]);
                }
                if ($room->room_type_id !== $k->room_type_id) {
                    throw ValidationException::withMessages([$galat => "Kamar {$room->room_number} bukan tipe yang dipesan."]);
                }
                if ($room->status !== RoomStatus::Available) {
                    throw ValidationException::withMessages([$galat => $early
                        ? "Kamar {$room->room_number} belum siap. Early check-in hanya untuk kamar berstatus Siap."
                        : "Kamar {$room->room_number} belum siap ({$room->status->label()})."]);
                }
                if (! $this->ketersediaan->bebas($room->id, $k->check_in_date, $k->check_out_date, $r->id)) {
                    throw ValidationException::withMessages([$galat => "Kamar {$room->room_number} sudah dipesan tamu lain."]);
                }
                // Perorangan: jenis kasur pesanan = kasur kamar yang disisihkan saat memesan. Kasur lain boleh tanpa alasan,
                // asal muat untuk tamu baris itu (kapasitas kasur + extra bed), lalu dicatat otomatis.
                $mau = ! $instansi && $k->room_id ? Room::whereKey($k->room_id)->value('bed_type') : null;
                $bedaKasur = $mau && $room->bed_type !== $mau;
                if ($bedaKasur && isset($tamuBaris[$k->id])) {
                    $t = $tamuBaris[$k->id];
                    $tipeK = $room->roomType;
                    if (! $tipeK->muatKasur($room->bed_type, $t['dewasa'], $t['anak'], $t['extra'])) {
                        $kap = $tipeK->kapasitasKasur($room->bed_type);
                        throw ValidationException::withMessages([$galat => "Kamar {$room->room_number} · ".Room::labelKasur($room->bed_type).' hanya muat '
                            .RoomType::teksBatas(['dewasa' => $kap['dewasa'] + max(0, $t['extra']), 'total' => $kap['total'] + max(0, $t['extra'])]).($t['extra'] > 0 ? ' termasuk extra bed' : '')
                            .', sedangkan kamar ini untuk '.self::teksTamu($t).'.']);
                    }
                }
                $dipakai[] = $room->id;

                $k->update(['room_id' => $room->id, 'status' => 'checked_in', 'actual_check_in_at' => now()]);
                if ($bedaKasur) {
                    $this->catat($r, null, $oleh, "Kamar {$room->room_number} · ".Room::labelKasur($room->bed_type).', berbeda dari pesanan ('.Room::labelKasur($mau).')');
                }
                $this->statusKamar->change($room, RoomStatus::OccupiedClean, $instansi
                    ? "Check-in instansi, bukti diverifikasi oleh {$oleh->name}" : 'Check-in '.$r->reservation_code, $oleh, 'check-in');
            }

            $nomor = $baris->map(fn ($k) => Room::whereKey($k->room_id)->value('room_number'))->join(', ');
            if ($susulan) {
                // KTP sudah dicatat saat kamar pertama check-in
                $this->catat($r, 'checked_in', $oleh, 'Check-in susulan: Kamar '.$nomor);
            } else {
                $r->update(['status' => 'checked_in', 'id_card_held' => $ktpDitahan, 'id_card_holder_name' => $ktpDitahan ? trim((string) $namaKtp) : null]);
                if ($ktpDitahan) {
                    $this->catat($r, null, $oleh, 'KTP atas nama '.trim((string) $namaKtp), 'id_card_received');
                }
                $sebagian = $baris->count() < $semua->count() ? 'Check-in '.$baris->count().' dari '.$semua->count().' kamar (Kamar '.$nomor.'), sisanya belum tiba' : null;
                $this->catat($r, 'checked_in', $oleh, collect([$early ? 'Early check-in pukul '.$sekarang->format('H.i').' WITA' : null, $sebagian])->filter()->join('; ') ?: null);
            }
            $this->susunUlangNota($r);
        });
    }

    /**
     * Instansi Baru (belum diverifikasi) tidak boleh menginap lebih dari instansi_baru_max_nights malam
     * (Institution::perluVerifikasiUntuk). Hanya bila hasilnya lebih panjang dari malam terpanjang sekarang, supaya
     * reservasi yang disetujui sebelum aturan ini tetap bisa dipendekkan atau diubah tanpa menambah malam.
     */
    private function periksaBatasInstansiBaru(Reservation $r, int $malamBaru, string $kunci): void
    {
        $instansi = $r->institution;
        $pic = $r->customer;
        if ($instansi && $instansi->perluVerifikasiUntuk($malamBaru, $pic) && $malamBaru > $r->malamTerpanjang()) {
            throw ValidationException::withMessages([$kunci => $instansi->pesanHakPenuh($pic, Institution::pesanPerluVerifikasi())]);
        }
    }

    /** Lama menginap diubah: skema penagihan instansi harus tetap sesuai (Institution::pesanSkemaMalam). */
    private function periksaSkemaMalam(Reservation $r, int $malamBaru, string $kunci): void
    {
        $skema = FolioService::skemaTagih($r->loadMissing('institution'));
        if ($skema && $malamBaru !== $r->malamTerpanjang() && $pesan = Institution::pesanSkemaMalam($skema, $malamBaru)) {
            throw ValidationException::withMessages([$kunci => $pesan]);
        }
    }

    /**
     * Peringatan untuk Manager: instansi Baru yang sedang menginap (perpanjangan tidak diblok) melewati batas malam.
     * $keluarBaru = tanggal keluar yang sedang diisi di formulir perpanjang; null = keadaan sekarang.
     */
    public static function peringatanInstansiBaru(Reservation $r, ?ReservationRoom $baris = null, ?CarbonInterface $keluarBaru = null): ?string
    {
        $instansi = $r->institution;
        $malam = $baris && $keluarBaru ? max($r->malamTerpanjang(), (int) $baris->check_in_date->diffInDays($keluarBaru)) : $r->malamTerpanjang();
        if (! $instansi || ! $instansi->perluVerifikasiUntuk($malam, $r->customer)) {
            return null;
        }
        if ($instansi->perluKonfirmasiPic($r->customer)) {
            return "Menginap {$malam} malam, lebih dari ".Institution::batasMalamBaru().' malam, dan penanggung jawab belum dikonfirmasi sebagai pegawai '.$instansi->name.'. Konfirmasi PIC (telepon kantor resmi atau surat tugas).';
        }

        return "Instansi Baru menginap {$malam} malam, lebih dari ".Institution::batasMalamBaru().' malam. Verifikasi instansi (telepon kantor resmi).';
    }

    /* ======================== F. Perpanjangan dan pindah kamar ======================== */

    /** Perpanjang menginap di kamar yang sama; harga per malam yang sama berlaku untuk malam tambahan. */
    public function perpanjang(ReservationRoom $k, CarbonInterface $keluarBaru, User $oleh): void
    {
        KunciAksi::jalankan('perpanjang:kamar:'.$k->id, 60, fn () => $this->perpanjangTanpaKunci($k, $keluarBaru, $oleh));
    }

    private function perpanjangTanpaKunci(ReservationRoom $k, CarbonInterface $keluarBaru, User $oleh): void
    {
        $k->loadMissing('reservation', 'room');
        $r = $k->reservation;
        if (! in_array($k->status, ['booked', 'checked_in'], true)) {
            throw ValidationException::withMessages(['keluar' => 'Kamar ini tidak bisa diperpanjang.']);
        }
        $keluarLama = CarbonImmutable::parse($k->check_out_date);
        if (! $keluarBaru->gt($keluarLama)) {
            throw ValidationException::withMessages(['keluar' => 'Tanggal check-out baru harus setelah '.$keluarLama->translatedFormat('j F Y').'.']);
        }
        if ($k->check_in_date->diffInDays($keluarBaru) > 366) {
            throw ValidationException::withMessages(['keluar' => 'Perpanjangan terlalu panjang.']);
        }
        // Belum check-in: batas instansi Baru berlaku. Sudah check-in: tidak diblok, peringatan tampil untuk Manager
        if ($k->status === 'booked') {
            $this->periksaBatasInstansiBaru($r->loadMissing('rooms', 'institution'), (int) $k->check_in_date->diffInDays($keluarBaru), 'keluar');
        }

        $this->transaksiKamar([$k->room_type_id], function () use ($k, $r, $keluarLama, $keluarBaru, $oleh) {
            $tipe = $this->kunciTipe([$k->room_type_id]);
            $this->periksaSisa($tipe, [$k->room_type_id => 1], $keluarLama, $keluarBaru, $r->id);
            if ($k->room_id && ! $this->ketersediaan->bebas($k->room_id, $keluarLama, $keluarBaru, $r->id)) {
                throw ValidationException::withMessages(['keluar' => "Kamar {$k->room->room_number} sudah dipesan tamu lain pada tanggal tambahan. Pindahkan tamu ke kamar lain bila perlu."]);
            }
            $k->update(['check_out_date' => $keluarBaru->toDateString()]);
            $this->susunUlangNota($r);
            $this->catat($r, $r->status, $oleh, ($k->room ? 'Kamar '.$k->room->room_number : 'Kamar').' diperpanjang sampai '.$keluarBaru->translatedFormat('j M Y'));
        });
    }

    /**
     * Pindah kamar mulai hari ini: baris lama berstatus moved, baris baru dibuat dengan harga dan potongan yang sama
     * (tamu tidak dirugikan, jumlah malam bersambung). Kamar lama menjadi kotor, kamar baru menjadi terisi.
     */
    public function pindahKamar(ReservationRoom $k, Room $baru, ?string $alasan, User $oleh): ReservationRoom
    {
        return KunciAksi::jalankan('pindah:kamar:'.$k->id, 60, fn () => $this->pindahKamarTanpaKunci($k, $baru, $alasan, $oleh));
    }

    /**
     * Perpanjang dengan pindah kamar (kamar sekarang sudah dipesan tamu lain pada tanggal tambahan): alur pindah kamar
     * mulai hari ini, lalu baris di kamar baru langsung sampai tanggal keluar baru, dalam satu transaksi. Tipe sama: harga
     * per malam tetap; tipe lain: harga tipe kamar baru untuk malam di kamar baru. Malam yang sudah berjalan tetap harga lama.
     */
    public function pindahDanPerpanjang(ReservationRoom $k, Room $baru, CarbonInterface $keluarBaru, User $oleh): ReservationRoom
    {
        return KunciAksi::jalankan('perpanjang:kamar:'.$k->id, 60, function () use ($k, $baru, $keluarBaru, $oleh) {
            $keluarLama = CarbonImmutable::parse($k->check_out_date);
            $keluarBaru = CarbonImmutable::parse($keluarBaru->toDateString());
            if (! $keluarBaru->gt($keluarLama)) {
                throw ValidationException::withMessages(['kamar_baru' => 'Tanggal check-out baru harus setelah '.$keluarLama->translatedFormat('j F Y').'.']);
            }
            if ($k->check_in_date->diffInDays($keluarBaru) > 366) {
                throw ValidationException::withMessages(['kamar_baru' => 'Perpanjangan terlalu panjang.']);
            }

            return $this->pindahKamarTanpaKunci($k, $baru, null, $oleh, $keluarBaru);
        });
    }

    /** Harga per malam di kamar baru saat pindah dan perpanjang: tipe sama tetap harga baris lama, tipe lain harga tipe kamar baru. */
    public static function hargaPindahPerpanjang(ReservationRoom $k, int $tipeBaru): float
    {
        return $tipeBaru === $k->room_type_id ? (float) $k->price_per_night : (float) RoomType::whereKey($tipeBaru)->value('base_price');
    }

    /** $keluarBaru diisi oleh pindahDanPerpanjang: baris baru langsung sampai tanggal itu. */
    private function pindahKamarTanpaKunci(ReservationRoom $k, Room $baru, ?string $alasan, User $oleh, ?CarbonImmutable $keluarBaru = null): ReservationRoom
    {
        $k->loadMissing('reservation', 'room');
        $r = $k->reservation;
        if ($k->status !== 'checked_in') {
            throw ValidationException::withMessages(['kamar_baru' => 'Hanya kamar yang sedang ditempati yang bisa dipindah.']);
        }
        if ($baru->id === $k->room_id) {
            throw ValidationException::withMessages(['kamar_baru' => 'Pilih kamar yang berbeda.']);
        }
        $hariIni = today()->toImmutable();
        $keluar = $keluarBaru ?? CarbonImmutable::parse($k->check_out_date);
        if (! $keluar->gt($hariIni)) {
            throw ValidationException::withMessages(['kamar_baru' => 'Tamu dijadwalkan check-out hari ini.']);
        }

        return $this->transaksiKamar([$k->room_type_id, $baru->room_type_id], function () use ($k, $r, $baru, $alasan, $oleh, $hariIni, $keluar, $keluarBaru) {
            $baru = Room::whereKey($baru->id)->lockForUpdate()->first();
            $this->periksaKamarBebas($baru, $hariIni, $keluar, $r->id, 'kamar_baru',
                $keluarBaru ? 'Kamar %s sudah dipesan sebelum '.$keluarBaru->translatedFormat('j M Y').'. Pilih kamar lain.' : 'Kamar %s sudah dipesan pada tanggal itu.');
            if ($baru->status !== RoomStatus::Available) {
                throw ValidationException::withMessages(['kamar_baru' => "Kamar {$baru->room_number} belum siap ({$baru->status->label()})."]);
            }
            // Pindah biasa: tipe yang sama sudah dihitung baris lama. Perpanjang: malam tambahan juga harus muat di tipe kamar baru.
            if ($baru->room_type_id !== $k->room_type_id || $keluarBaru) {
                $this->periksaSisa($this->kunciTipe([$baru->room_type_id]), [$baru->room_type_id => 1], $hariIni, $keluar, $r->id);
            }

            $k->update(['check_out_date' => $hariIni->toDateString(), 'status' => 'moved', 'actual_check_out_at' => now()]);
            $barisBaru = $r->rooms()->create([
                'room_type_id' => $baru->room_type_id,
                'room_id' => $baru->id,
                'check_in_date' => $hariIni->toDateString(),
                'check_out_date' => $keluar->toDateString(),
                'price_per_night' => $keluarBaru ? self::hargaPindahPerpanjang($k, $baru->room_type_id) : $k->price_per_night,
                'discount_type' => $k->discount_type,
                'discount_value' => $k->discount_value,
                'actual_check_in_at' => now(),
                'status' => 'checked_in',
                'moved_from_id' => $k->id,
            ]);
            $this->tambahan->pindahkan($k, $barisBaru);

            $lama = $k->room;
            if ($lama && $lama->status->canTransitionTo(RoomStatus::VacantDirty)) {
                $this->statusKamar->change($lama, RoomStatus::VacantDirty, "Tamu {$r->reservation_code} pindah ke kamar {$baru->room_number}", $oleh, 'pindah-kamar');
                app(TugasHousekeepingService::class)->sinkron($lama, $lama->fresh()->status, $oleh);
            }
            $this->statusKamar->change($baru, RoomStatus::OccupiedClean, "Pindahan dari kamar {$lama?->room_number}, {$r->reservation_code}", $oleh, 'pindah-kamar');

            $this->susunUlangNota($r);
            $this->catat($r, $r->status, $oleh, $keluarBaru
                ? 'Perpanjang sampai '.$keluarBaru->translatedFormat('j M Y')." dengan pindah dari Kamar {$lama?->room_number} ke Kamar {$baru->room_number} (kamar lama sudah dipesan)"
                : "Pindah dari kamar {$lama?->room_number} ke {$baru->room_number}".($alasan ? ": {$alasan}" : ''));

            return $barisBaru;
        });
    }

    /* ======================== G. Ganti dan tukar kamar (model campuran) ======================== */

    /** Alasan ganti kamar instansi saat check-in (wajib dipilih); 'lainnya' wajib disertai catatan. */
    public const ALASAN_GANTI_CHECKIN = [
        'belum_bersih' => 'kamar belum bersih',
        'rusak' => 'kamar rusak',
        'permintaan' => 'permintaan tamu',
        'lainnya' => 'lainnya',
    ];

    /**
     * Manager mengganti kamar baris instansi yang nomornya sudah ditetapkan dan belum check-in (misalnya kamarnya masuk
     * perbaikan: lencana "Perlu kamar pengganti"). Kamar baru harus bebas untuk seluruh rentang baris dan tidak sedang
     * diperbaiki; setipe, atau tipe yang lebih tinggi sebagai upgrade dengan harga per malam tetap.
     */
    public function gantiKamar(ReservationRoom $b, Room $baru, User $oleh, string $sebab = 'kamar diperbaiki'): ReservationRoom
    {
        return KunciAksi::jalankan('ganti:kamar:'.$b->id, 60, function () use ($b, $baru, $oleh, $sebab) {
            $b = ReservationRoom::with('reservation', 'room', 'roomType')->findOrFail($b->id);
            $r = $b->reservation;
            if ($b->status !== 'booked' || ! $b->room_id || ! $r->institution_id || ! in_array($r->status, SaranKamar::STATUS_DITETAPKAN, true)) {
                throw ValidationException::withMessages(['kamarPengganti' => 'Hanya kamar instansi yang sudah ditetapkan dan belum check-in yang bisa diganti di sini.']);
            }
            if ($baru->id === $b->room_id) {
                throw ValidationException::withMessages(['kamarPengganti' => 'Pilih kamar yang berbeda.']);
            }
            $tipeBaru = RoomType::findOrFail($baru->room_type_id);
            $upgrade = $tipeBaru->id !== $b->room_type_id;
            if ($upgrade && (float) $tipeBaru->base_price <= (float) $b->roomType->base_price) {
                throw ValidationException::withMessages(['kamarPengganti' => 'Kamar pengganti harus setipe, atau tipe yang lebih tinggi (upgrade).']);
            }

            return $this->transaksiKamar([$b->room_type_id, $tipeBaru->id], function () use ($b, $r, $baru, $oleh, $sebab, $tipeBaru, $upgrade) {
                $room = Room::whereKey($baru->id)->lockForUpdate()->first();
                $this->periksaKamarBebas($room, $b->check_in_date, $b->check_out_date, null, 'kamarPengganti', 'Kamar %s sudah dipakai reservasi lain pada tanggal itu.');
                if (array_key_exists($room->id, SaranKamar::kamarDiblok())) {
                    throw ValidationException::withMessages(['kamarPengganti' => "Kamar {$room->room_number} sedang diperbaiki."]);
                }
                if ($upgrade) {
                    $this->periksaSisa($this->kunciTipe([$tipeBaru->id]), [$tipeBaru->id => 1], $b->check_in_date, $b->check_out_date);
                }
                $lama = $b->room?->room_number;
                // Upgrade: tipe baris ikut berubah supaya ketersediaan per tipe benar, harga per malam tetap
                $b->update(['room_id' => $room->id, 'room_type_id' => $tipeBaru->id]);
                $this->susunUlangNota($r);
                $this->catat($r, $r->status, $oleh, "Kamar diganti: {$lama} → {$room->room_number} ({$sebab})"
                    .($upgrade ? ", upgrade ke {$tipeBaru->name}, harga tetap" : ''));

                return $b->fresh(['room', 'roomType']);
            });
        });
    }

    /**
     * FO mengganti kamar baris instansi yang sudah ditetapkan, saat check-in: kamar setipe yang Siap dan bebas untuk sisa
     * rentang menginap. Alasan wajib (ALASAN_GANTI_CHECKIN; 'lainnya' dengan catatan), dicatat di log reservasi.
     */
    public function gantiKamarCheckIn(ReservationRoom $b, Room $baru, string $alasan, ?string $catatan, User $oleh): ReservationRoom
    {
        if (! isset(self::ALASAN_GANTI_CHECKIN[$alasan])) {
            throw ValidationException::withMessages(['alasanGanti' => 'Pilih alasan penggantian kamar.']);
        }
        $catatan = filled($catatan) ? trim((string) $catatan) : null;
        if ($alasan === 'lainnya' && $catatan === null) {
            throw ValidationException::withMessages(['catatanGanti' => 'Isi catatan alasan penggantian kamar.']);
        }

        return KunciAksi::jalankan('ganti:kamar:'.$b->id, 60, function () use ($b, $baru, $alasan, $catatan, $oleh) {
            $b = ReservationRoom::with('reservation', 'room')->findOrFail($b->id);
            $r = $b->reservation;
            if ($b->status !== 'booked' || ! $b->room_id || ! $r->instansi() || $r->status !== 'confirmed') {
                throw ValidationException::withMessages(['kamarGanti' => 'Hanya kamar instansi yang sudah ditetapkan dan menunggu check-in yang bisa diganti.']);
            }

            return $this->transaksiKamar([$b->room_type_id], function () use ($b, $r, $baru, $alasan, $catatan, $oleh) {
                $room = Room::whereKey($baru->id)->lockForUpdate()->first();
                if (! $room || $room->id === $b->room_id) {
                    throw ValidationException::withMessages(['kamarGanti' => 'Pilih kamar pengganti yang berbeda.']);
                }
                if ($room->room_type_id !== $b->room_type_id) {
                    throw ValidationException::withMessages(['kamarGanti' => "Kamar {$room->room_number} bukan tipe yang dipesan."]);
                }
                $mulai = $b->check_in_date->lt(today()) ? today() : $b->check_in_date;
                $this->periksaKamarBebas($room, $mulai, $b->check_out_date, null, 'kamarGanti', 'Kamar %s sudah dipesan tamu lain pada tanggal itu.');
                if ($room->status !== RoomStatus::Available) {
                    throw ValidationException::withMessages(['kamarGanti' => "Kamar {$room->room_number} belum siap ({$room->status->label()})."]);
                }
                $lama = $b->room?->room_number;
                $b->update(['room_id' => $room->id]);
                $teks = $alasan === 'lainnya' ? $catatan : self::ALASAN_GANTI_CHECKIN[$alasan].($catatan ? ": {$catatan}" : '');
                $this->catat($r, $r->status, $oleh, "Kamar diganti saat check-in: {$lama} → {$room->room_number} ({$teks})");

                return $b->fresh('room');
            });
        });
    }

    /**
     * Tukar penempatan saat check-in tamu umum (baris per tipe tanpa nomor kamar) yang tidak mendapat kamar setipe Siap dan
     * bebas untuk seluruh malamnya: kamar baris instansi setipe yang belum check-in (Siap dan bebas untuk seluruh malam tamu
     * umum) diberikan ke tamu umum, dan baris instansi dipindah ke kamar setipe lain yang bebas untuk seluruh rentangnya
     * (urutan saran menyambung; $pengganti bila FO memilih yang lain dari daftar). Tanpa pengganti untuk instansi: ditolak.
     * Satu transaksi dengan kunci tipe dan baris, log di kedua reservasi. Tamu umum lalu check-in seperti biasa.
     *
     * @return array{kamar: Room, pengganti: Room}
     */
    public function tukarPenempatan(ReservationRoom $umum, ReservationRoom $instansi, User $oleh, ?int $pengganti = null): array
    {
        return KunciAksi::jalankan('tukar:kamar:'.$instansi->id, 60, fn () => $this->transaksiKamar([$umum->room_type_id], function () use ($umum, $instansi, $oleh, $pengganti) {
            $umum = ReservationRoom::with('reservation')->lockForUpdate()->findOrFail($umum->id);
            $instansi = ReservationRoom::with('reservation', 'room')->lockForUpdate()->findOrFail($instansi->id);
            $rU = $umum->reservation;
            $rI = $instansi->reservation;
            if ($umum->status !== 'booked' || $umum->room_id !== null || $rU->status !== 'confirmed' || $rU->instansi()) {
                throw ValidationException::withMessages(['tukar' => 'Tukar penempatan hanya untuk kamar tamu umum yang belum mendapat nomor kamar.']);
            }
            if ($instansi->status !== 'booked' || ! $instansi->room_id || ! $rI->institution_id || ! in_array($rI->status, SaranKamar::STATUS_DITETAPKAN, true)
                || $instansi->room_type_id !== $umum->room_type_id || $rI->id === $rU->id) {
                throw ValidationException::withMessages(['tukar' => 'Kamar instansi itu tidak bisa ditukar.']);
            }
            $kamar = Room::whereKey($instansi->room_id)->lockForUpdate()->first();
            if ($kamar->status !== RoomStatus::Available || ! $kamar->is_active) {
                throw ValidationException::withMessages(['tukar' => "Kamar {$kamar->room_number} belum siap ({$kamar->status->label()})."]);
            }
            if (! $this->ketersediaan->bebasKecualiBaris($kamar->id, $umum->check_in_date, $umum->check_out_date, $instansi->id)) {
                throw ValidationException::withMessages(['tukar' => "Kamar {$kamar->room_number} tidak bebas untuk seluruh malam tamu umum."]);
            }
            $calon = app(SaranKamar::class)->calonPengganti($instansi)['setipe'];
            $pilih = $pengganti !== null ? $calon->firstWhere('id', $pengganti) : $calon->first();
            if (! $pilih) {
                throw ValidationException::withMessages(['tukar' => "Tidak ada kamar setipe lain yang bebas untuk {$rI->reservation_code} ("
                    .SaranKamar::rentangPendek($instansi->check_in_date, $instansi->check_out_date).'). Penukaran tidak bisa dilakukan.']);
            }
            $ganti = Room::whereKey($pilih->id)->lockForUpdate()->first();
            $this->periksaKamarBebas($ganti, $instansi->check_in_date, $instansi->check_out_date, null, 'tukar', 'Kamar %s baru saja dipakai reservasi lain.');

            $instansi->update(['room_id' => $ganti->id]);
            $umum->update(['room_id' => $kamar->id]);
            $this->catat($rI, $rI->status, $oleh, "Kamar dipindah: {$kamar->room_number} → {$ganti->room_number} (ditukar untuk tamu umum {$rU->reservation_code})");
            $this->catat($rU, $rU->status, $oleh, "Ditempatkan di kamar {$kamar->room_number} (tukar dengan {$rI->reservation_code}, yang dipindah ke {$ganti->room_number})");

            return ['kamar' => $kamar, 'pengganti' => $ganti];
        }));
    }

    /* ======================== Bantuan ======================== */

    /** Uang muka berhasil dibayar (dipanggil dari notifikasi Midtrans, di dalam transaksi). */
    public function uangMukaDiterima(Reservation $r, string $keterangan, ?User $oleh = null): void
    {
        if ($r->status === 'pending_payment') {
            $r->update(['status' => 'confirmed']);
            $this->catat($r, 'confirmed', $oleh, $keterangan);
        }
    }

    public static function rentang(?CarbonInterface $masuk, ?CarbonInterface $keluar): string
    {
        if (! $masuk || ! $keluar) {
            return '';
        }

        return $masuk->isSameMonth($keluar)
            ? $masuk->day.'–'.$keluar->translatedFormat('j M Y')
            : $masuk->translatedFormat('j M').' – '.$keluar->translatedFormat('j M Y');
    }

    private static function rp(float $n): string
    {
        return 'Rp'.number_format($n, 0, ',', '.');
    }

    /** Email pemesan diperbarui atau nama yang diisi berbeda dari data pelanggan (Pelanggan::dariIsian): dicatat di reservasi baru. */
    private function catatPerubahanPemesan(Reservation $r): void
    {
        foreach (Pelanggan::perubahanUntuk($r->customer_id) as $catatan) {
            $this->catat($r, $r->status, null, $catatan);
        }
    }

    public function catat(Reservation $r, ?string $status, ?User $oleh, ?string $catatan, string $jenis = 'status_change'): void
    {
        ReservationLog::create([
            'reservation_id' => $r->id,
            'event_type' => $jenis,
            'status' => $jenis === 'status_change' ? $status : null,
            'changed_by' => $oleh?->id,
            'changed_at' => now(),
            'note' => $catatan !== null ? mb_substr($catatan, 0, 255) : null,
        ]);
    }

    /** Akhiri reservasi (batal / tidak datang): baris kamar dibatalkan, nota ditutup, tagihan online yang belum dibayar kedaluwarsa. */
    private function akhiri(Reservation $r, string $status, ?string $catatanLog, ?User $oleh, string $catatanNota): void
    {
        $r->update(['status' => $status]);
        $r->rooms()->whereIn('status', ['booked'])->update(['status' => 'cancelled']);
        $this->tambahan->batalkan($r);
        $this->batalkanPraPesan($r);
        foreach ($r->invoices()->where('status', '!=', 'cancelled')->get() as $nota) {
            $nota->update(['status' => 'cancelled', 'note' => mb_substr($catatanNota, 0, 255)]);
            Payment::where('invoice_id', $nota->id)->where('status', 'pending')->update(['status' => 'expired']);
        }
        $this->catat($r, $status, $oleh, $catatanLog);
    }

    /**
     * Pra-pesan makanan yang belum disiapkan ikut batal bersama reservasinya (batal atau tidak datang) dan tidak masuk
     * tagihan: tagihan kamar dibatalkan, bayar sekarang yang belum lunas notanya ikut dibatalkan. Yang sudah lunas
     * dibiarkan untuk ditangani staf (pengembalian dana lewat Keuangan).
     */
    private function batalkanPraPesan(Reservation $r): void
    {
        PesananMakananService::query()->whereIn('reservation_room_id', $r->rooms()->pluck('id'))->where('status', 'pending')
            ->where(fn ($q) => $q->where('payment_mode', 'charge_to_room')->orWhereHas('invoice', fn ($i) => $i->where('status', '!=', 'paid')))
            ->with('invoice')->get()
            ->each(function (ServiceOrder $o) {
                $o->update(['status' => 'cancelled', 'note' => mb_substr(trim(($o->note ? $o->note.' · ' : '').'Dibatalkan otomatis: reservasi berakhir'), 0, 255)]);
                $o->invoice?->update(['status' => 'cancelled']);
            });
    }

    private function susunUlangNota(Reservation $r): void
    {
        $r->unsetRelation('rooms');
        $nota = $r->stayInvoice()->where('status', '!=', 'cancelled')->first();
        if ($nota) {
            $this->nota->susunKamar($nota, $r, app(FolioService::class)->awalBelumDitagih($r));
        }
    }

    private function notaMenginap(Reservation $r, ?User $oleh): Invoice
    {
        $nota = Invoice::create([
            'invoice_number' => Nomor::nota(),
            'invoice_type' => 'stay',
            'customer_id' => $r->customer_id,
            'reservation_id' => $r->id,
            'payment_term' => 'immediate',
            'issue_date' => today()->toDateString(),
            'status' => 'issued',
            'issued_by' => $oleh?->id,
        ]);

        return $this->nota->susunKamar($nota, $r);
    }

    private function barisKamar(Reservation $r, RoomType $tipe, ?Room $room, CarbonInterface $masuk, CarbonInterface $keluar, ?float $harga = null, ?string $jenisDiskon = null, ?float $nilaiDiskon = null): ReservationRoom
    {
        return $r->rooms()->create([
            'room_type_id' => $tipe->id,
            'room_id' => $room?->id,
            'check_in_date' => $masuk->toDateString(),
            'check_out_date' => $keluar->toDateString(),
            'price_per_night' => $harga ?? $tipe->base_price,
            'discount_type' => $jenisDiskon,
            'discount_value' => $nilaiDiskon,
            'status' => 'booked',
        ]);
    }

    /** Kunci baris tipe kamar agar dua pemesanan bersamaan tidak sama-sama mengambil kamar terakhir. */
    private function kunciTipe(array $ids)
    {
        $tipe = RoomType::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($tipe->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['kamar' => 'Tipe kamar tidak ditemukan.']);
        }

        return $tipe;
    }

    /**
     * @param  array<int, int>  $pesanan  id tipe => jumlah
     * @param  bool  $baruSaja  pemesanan tamu yang halamannya masih menunjukkan kamar tersedia: kamar baru saja diambil tamu lain
     */
    private function periksaSisa($tipe, array $pesanan, CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali = null, bool $baruSaja = false): void
    {
        $sisa = $this->ketersediaan->sisa($masuk, $keluar, array_keys($pesanan), $kecuali);
        foreach ($pesanan as $id => $n) {
            $ada = $sisa[$id] ?? 0;
            if ($ada < $n) {
                throw ValidationException::withMessages(['kamar' => match (true) {
                    // Habis sama sekali: baru saja diambil tamu lain; masih ada sisa: jumlahnya disebut
                    $baruSaja && $ada === 0 => "Maaf, {$tipe[$id]->name} ".self::BARU_SAJA_DIPESAN,
                    $ada === 0 => "{$tipe[$id]->name} sudah penuh pada tanggal itu.",
                    default => "{$tipe[$id]->name} tinggal {$ada} kamar pada tanggal itu.",
                }]);
            }
        }
    }

    /**
     * Pemesanan kamar dalam satu transaksi dengan dua lapis kunci: Cache::lock per tipe kamar (lapisan kedua, urut id
     * supaya dua pemesanan tidak saling menunggu) lalu DB::transaction, yang di dalamnya mengunci baris room_types/rooms
     * (lockForUpdate) dan menghitung ulang ketersediaan. Kunci per tipe, bukan per rentang tanggal: rentang yang
     * tumpang tindih (10-12 dan 11-13) harus tetap antre.
     *
     * @template T
     *
     * @param  list<int>  $tipe
     * @param  callable(): T  $aksi
     * @return T
     */
    private function transaksiKamar(array $tipe, callable $aksi): mixed
    {
        $tipe = array_values(array_unique(array_map('intval', $tipe)));
        sort($tipe);
        $jalan = fn () => DB::transaction($aksi);
        foreach (array_reverse($tipe) as $id) {
            $dalam = $jalan;
            $jalan = fn () => KunciAksi::tunggu('kamar:tipe:'.$id, 30, $dalam, 15, 'kamar');
        }

        return $jalan();
    }

    /** $pesanBentrok: pesan bila kamar sudah terpakai, dengan %s untuk nomor kamar. */
    private function periksaKamarBebas(?Room $room, CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali, string $kunci = 'kamar', string $pesanBentrok = 'Kamar %s sudah dipesan pada tanggal itu.'): void
    {
        if (! $room || ! $room->is_active) {
            throw ValidationException::withMessages([$kunci => 'Kamar tidak ditemukan atau nonaktif.']);
        }
        if ($room->status === RoomStatus::Maintenance) {
            throw ValidationException::withMessages([$kunci => "Kamar {$room->room_number} sedang diperbaiki."]);
        }
        if (! $this->ketersediaan->bebas($room->id, $masuk, $keluar, $kecuali)) {
            throw ValidationException::withMessages([$kunci => sprintf($pesanBentrok, $room->room_number)]);
        }
    }

    /** $palingAwal: tanggal masuk paling awal (bawaan hari ini; walk-in dini hari boleh kemarin, lihat masukPalingAwalLangsung). */
    private function periksaTanggal(CarbonInterface $masuk, CarbonInterface $keluar, int $maksMalam = self::MAKS_MALAM, ?CarbonInterface $palingAwal = null): void
    {
        $palingAwal ??= today();
        $galat = match (true) {
            $masuk->lt($palingAwal) => $palingAwal->lt(today()) ? 'Tanggal check-in paling cepat kemarin.' : 'Tanggal check-in tidak boleh sebelum hari ini.',
            $keluar->lte($masuk) => 'Tanggal check-out harus setelah check-in.',
            $masuk->diffInDays($keluar) > $maksMalam => "Maksimal {$maksMalam} malam per pemesanan.",
            default => null,
        };
        if ($galat) {
            throw ValidationException::withMessages(['tanggal' => $galat]);
        }
    }

    private function tokenUnik(): string
    {
        do {
            $token = TokenAkses::baru();
        } while (Reservation::where('access_token', $token)->exists());

        return $token;
    }
}
