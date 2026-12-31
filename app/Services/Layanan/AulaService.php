<?php

namespace App\Services\Layanan;

use App\Models\Customer;
use App\Models\Hall;
use App\Models\HallBooking;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\PengembalianDana;
use App\Services\Reservasi\CheckOutService;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Support\KunciAksi;
use App\Support\Nomor;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Pemesanan aula (keputusan pemilik, tahap 1): aula disewa per hari penuh, semua keputusan hanya Manager.
 *
 * - Pengajuan (tamu masuk akun, atau Manager) langsung menahan tanggal. Manager memutuskan paling lambat
 *   JAM_KEPUTUSAN jam sejak dibuat (tidak melewati jam mulai acara): pengingat sekali setelah JAM_PENGINGAT jam,
 *   lewat batas ditolak otomatis (ALASAN_KEDALUWARSA).
 * - Disetujui dengan harga akhir: nota aula sendiri dengan jadwal bayar (jadwalBayar: uang muka 50% lalu pelunasan
 *   H-1 pukul 12.00, lunas H-1 bila mendadak, atau lunas dalam 3 jam bila disetujui H-1/hari acara), atau ikut tagihan
 *   reservasi instansi yang sedang menginap (hall_bookings.reservation_id, tanpa uang muka).
 * - Penjadwal: lewat batas bayar dibatalkan (uang muka hangus bila sudah tahap pelunasan); acara yang berakhir dan
 *   lunas/ikut reservasi otomatis selesai.
 * - Batal atas permintaan penyewa: >= HARI_BATAL_GRATIS hari sebelum tanggal mulai uang muka kembali (PengembalianDana),
 *   kurang dari itu uang muka hangus.
 */
class AulaService
{
    /** Alasan penolakan otomatis pengajuan yang tidak diputuskan sampai batasKeputusan. */
    public const ALASAN_KEDALUWARSA = 'Belum diproses dalam 3×24 jam';

    /** Batas keputusan Manager sejak pengajuan dibuat. */
    public const JAM_KEPUTUSAN = 72;

    /** Pengingat ke Manager (sekali) setelah pengajuan menunggu selama ini. */
    public const JAM_PENGINGAT = 24;

    /** Paling lama satu pemesanan, dalam hari kalender (tanggal berakhir <= tanggal mulai + MAKS_HARI - 1). */
    public const MAKS_HARI = 7;

    public const PERSEN_UANG_MUKA = 50;

    /** Batas uang muka: tanggal disetujui + HARI_UANG_MUKA hari pukul JAM_BATAS. Pelunasan: H-1 pukul JAM_BATAS. */
    public const HARI_UANG_MUKA = 3;

    public const JAM_BATAS = '12:00';

    /** Disetujui pada H-1 atau hari acara: lunas dalam sekian jam. */
    public const JAM_LUNAS_KILAT = 3;

    /** Batal atas permintaan penyewa paling lambat sekian hari sebelum tanggal mulai: uang muka dikembalikan. */
    public const HARI_BATAL_GRATIS = 7;

    public function __construct(private NotaService $nota) {}

    /* ---------------- Batas keputusan Manager ---------------- */

    /** created_at + JAM_KEPUTUSAN jam, tidak melewati jam mulai acara. */
    public static function batasKeputusan(HallBooking $b): CarbonImmutable
    {
        $batas = CarbonImmutable::parse($b->created_at ?? now())->addHours(self::JAM_KEPUTUSAN);

        return $batas->min(CarbonImmutable::parse($b->start_at));
    }

    /**
     * Pengajuan yang sudah menunggu JAM_PENGINGAT jam dan belum diingatkan (sekali per pengajuan, penanda cache).
     *
     * @return Collection<int, HallBooking>
     */
    public function perluPengingat(): Collection
    {
        return HallBooking::with('hall', 'customer')->where('status', 'pending')
            ->where('created_at', '<=', now()->subHours(self::JAM_PENGINGAT))
            ->where('start_at', '>', now())->orderBy('created_at')->get()
            ->filter(fn (HallBooking $b) => now()->lt(self::batasKeputusan($b)))
            ->filter(fn (HallBooking $b) => cache()->add('aula:pengingat-keputusan:'.$b->id, true, now()->addDays(10)))
            ->values();
    }

    /**
     * Penjadwal: pengajuan yang tidak diputuskan sampai batasKeputusan ditolak (ALASAN_KEDALUWARSA).
     *
     * @return list<HallBooking> pemesanan yang ditolak
     */
    public function tolakKedaluwarsa(): array
    {
        $hasil = [];
        $calon = HallBooking::where('status', 'pending')
            ->where(fn ($q) => $q->where('created_at', '<=', now()->subHours(self::JAM_KEPUTUSAN))->orWhere('start_at', '<=', now()))
            ->orderBy('start_at')->get();
        foreach ($calon as $b) {
            try {
                $this->tolak($b, self::ALASAN_KEDALUWARSA);
                $hasil[] = $b->fresh(['hall', 'customer']);
            } catch (ValidationException) {
                // Sudah diputuskan Manager di antara pengambilan dan penolakan
            }
        }

        return $hasil;
    }

    /* ---------------- Jadwal bayar ---------------- */

    /** Batas pelunasan: sehari sebelum tanggal mulai pukul JAM_BATAS. */
    public static function batasPelunasan(CarbonInterface $mulai): CarbonImmutable
    {
        [$jam, $menit] = array_map('intval', explode(':', self::JAM_BATAS));

        return CarbonImmutable::parse($mulai->toDateString())->subDay()->setTime($jam, $menit);
    }

    /**
     * Jadwal bayar sewa aula yang dibayar langsung (bukan ikut tagihan reservasi). Waktu disetujui = created_at nota aula
     * ($disetujui untuk pratinjau sebelum disimpan).
     *
     * skema: bertahap (uang muka PERSEN_UANG_MUKA% lalu pelunasan), mendadak (batas uang muka jatuh H-1 atau sesudahnya:
     * lunas H-1 pukul 12.00), kilat (disetujui H-1 atau hari acara: lunas dalam JAM_LUNAS_KILAT jam, tidak melewati mulai
     * acara), reservasi (ikut tagihan reservasi). tahap: dp | pelunasan | lunas | reservasi.
     *
     * @return array{skema: string, tahap: string, total: float, dibayar: float, uang_muka: ?float, sisa: float,
     *     nominal: float, batas: ?CarbonImmutable, batas_uang_muka: ?CarbonImmutable, batas_lunas: ?CarbonImmutable}
     */
    public static function jadwalBayar(HallBooking $b, ?CarbonInterface $disetujui = null, ?float $total = null): array
    {
        $b->loadMissing('invoice');
        $total ??= (float) $b->rental_price;
        $dibayar = $b->invoice ? (float) $b->invoice->paid_amount : 0.0;
        if ($b->reservation_id) {
            return ['skema' => 'reservasi', 'tahap' => 'reservasi', 'total' => $total, 'dibayar' => $dibayar, 'uang_muka' => null,
                'sisa' => 0.0, 'nominal' => 0.0, 'batas' => null, 'batas_uang_muka' => null, 'batas_lunas' => null];
        }
        $disetujui = CarbonImmutable::parse($disetujui ?? $b->invoice?->created_at ?? now());
        $mulai = CarbonImmutable::parse($b->start_at);
        $h1 = self::batasPelunasan($mulai);
        [$jam, $menit] = array_map('intval', explode(':', self::JAM_BATAS));
        $batasDp = $disetujui->startOfDay()->addDays(self::HARI_UANG_MUKA)->setTime($jam, $menit);

        [$skema, $batasDp, $batasLunas] = match (true) {
            $disetujui->toDateString() >= $h1->toDateString() => ['kilat', null, $disetujui->addHours(self::JAM_LUNAS_KILAT)->min($mulai)],
            $batasDp->toDateString() >= $h1->toDateString() => ['mendadak', null, $h1],
            default => ['bertahap', $batasDp, $h1],
        };
        $uangMuka = $skema === 'bertahap' ? round($total * self::PERSEN_UANG_MUKA / 100) : null;
        $tahap = match (true) {
            $total > 0 && $dibayar >= $total => 'lunas',
            $uangMuka !== null && $dibayar < $uangMuka => 'dp',
            default => 'pelunasan',
        };

        return [
            'skema' => $skema,
            'tahap' => $tahap,
            'total' => $total,
            'dibayar' => $dibayar,
            'uang_muka' => $uangMuka,
            'sisa' => max(0, $total - $dibayar),
            'nominal' => match ($tahap) {
                'dp' => $uangMuka - $dibayar,
                'pelunasan' => max(0, $total - $dibayar),
                default => 0.0,
            },
            'batas' => match ($tahap) {
                'dp' => $batasDp,
                'pelunasan' => $batasLunas,
                default => null,
            },
            'batas_uang_muka' => $batasDp,
            'batas_lunas' => $batasLunas,
        ];
    }

    /** Tujuan pembayaran nota aula: uang muka bila masih tahap uang muka dan belum melunasi, selain itu pelunasan. */
    public static function tujuanBayar(HallBooking $b, float $jumlah): string
    {
        $j = self::jadwalBayar($b);

        return $j['tahap'] === 'dp' && $jumlah < $j['total'] - $j['dibayar'] ? 'down_payment' : 'settlement';
    }

    /**
     * Kalimat jadwal bayar untuk penyewa dan staf, misalnya "Mohon bayar uang muka Rp1.000.000 paling lambat Kamis,
     * 10 Des 2026 pukul 12.00 WITA. Sisanya Rp1.000.000 paling lambat Senin, 14 Des 2026 pukul 12.00 WITA."
     */
    public static function teksJadwalBayar(HallBooking $b): string
    {
        $j = self::jadwalBayar($b);
        $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');

        return match ($j['tahap']) {
            'reservasi' => 'Biaya sewa masuk tagihan reservasi '.($b->reservation?->reservation_code ?? '').'.',
            'lunas' => 'Sudah lunas.',
            'dp' => 'Mohon bayar uang muka '.$rp($j['nominal']).' paling lambat '.ReservasiService::teksWaktu($j['batas_uang_muka'])
                .'. Sisanya '.$rp($j['total'] - $j['uang_muka']).' paling lambat '.ReservasiService::teksWaktu($j['batas_lunas']).'.',
            default => ($j['dibayar'] > 0 ? 'Sisa '.$rp($j['nominal']) : 'Mohon lunasi '.$rp($j['nominal']))
                .' paling lambat '.ReservasiService::teksWaktu($j['batas_lunas']).'.',
        };
    }

    /**
     * Langkah bayar berikutnya untuk penyewa: ['tombol' => 'Bayar uang muka', 'teks' => 'Bayar uang muka Rp750.000 paling
     * lambat Kamis, 17 Des 2026 pukul 12.00 WITA.'], tombol "Bayar pelunasan" (sudah bayar uang muka) atau "Bayar lunas"
     * (lunas sekaligus). Null bila tidak ada yang perlu dibayar.
     *
     * @return array{tombol: string, teks: string, nominal: float}|null
     */
    public static function langkahBayar(HallBooking $b, bool $lunas = false): ?array
    {
        if (! self::perluDibayar($b)) {
            return null;
        }
        $j = self::jadwalBayar($b);
        if ($j['nominal'] <= 0 || ! $j['batas']) {
            return null;
        }
        [$tombol, $nominal] = match (true) {
            $j['tahap'] === 'dp' && ! $lunas => ['Bayar uang muka', $j['nominal']],
            $j['dibayar'] > 0 => ['Bayar pelunasan', $j['sisa']],
            default => ['Bayar lunas', $j['sisa']],
        };

        return ['tombol' => $tombol, 'nominal' => (float) $nominal,
            'teks' => $tombol.' '.self::rp($nominal).' paling lambat '.ReservasiService::teksWaktu($j['batas']).'.'];
    }

    /**
     * Pratinjau panel Setujui dan Pemesanan langsung: "Penyewa akan diminta membayar uang muka Rp750.000 paling lambat
     * Kamis, 17 Des 2026 pukul 12.00 WITA, lalu pelunasan Rp750.000 paling lambat Selasa, 22 Des 2026 pukul 12.00 WITA."
     */
    public static function pratinjauBayar(HallBooking $b, float $harga, ?Reservation $ikut = null): ?string
    {
        if ($ikut) {
            return 'Biaya sewa masuk tagihan reservasi '.$ikut->reservation_code.'. Tanpa uang muka.';
        }
        if ($harga <= 0) {
            return null;
        }
        $salin = $b->replicate();
        $salin->setRelation('invoice', null);
        $salin->reservation_id = null;
        $j = self::jadwalBayar($salin, now(), $harga);

        return $j['skema'] === 'bertahap'
            ? 'Penyewa akan diminta membayar uang muka '.self::rp($j['uang_muka']).' paling lambat '.ReservasiService::teksWaktu($j['batas_uang_muka'])
                .', lalu pelunasan '.self::rp($harga - $j['uang_muka']).' paling lambat '.ReservasiService::teksWaktu($j['batas_lunas']).'.'
            : 'Penyewa akan diminta melunasi '.self::rp($harga).' paling lambat '.ReservasiService::teksWaktu($j['batas_lunas']).'.';
    }

    /** "Putuskan sebelum Rab, 16 Des pukul 10.00 (tinggal 1 hari 3 jam)". */
    public static function teksSisaKeputusan(HallBooking $b): string
    {
        $batas = self::batasKeputusan($b);

        return 'Putuskan sebelum '.$batas->translatedFormat('D, j M').' pukul '.$batas->format('H.i').' ('.self::teksSisa($batas).')';
    }

    /** "tinggal 1 hari 3 jam", "tinggal 5 jam", "tinggal 20 menit", atau "lewat batas". */
    public static function teksSisa(CarbonInterface $batas): string
    {
        $menit = (int) floor(now()->diffInMinutes($batas, false));
        if ($menit <= 0) {
            return 'lewat batas';
        }
        [$hari, $jam] = [intdiv($menit, 1440), intdiv($menit % 1440, 60)];

        return 'tinggal '.match (true) {
            $hari > 0 => $hari.' hari'.($jam > 0 ? ' '.$jam.' jam' : ''),
            $jam > 0 => $jam.' jam',
            default => $menit.' menit',
        };
    }

    private static function rp(float $n): string
    {
        return 'Rp'.number_format($n, 0, ',', '.');
    }

    /** Nota aula sendiri yang masih perlu dibayar (terkonfirmasi, belum lunas, tidak ikut reservasi). */
    public static function perluDibayar(HallBooking $b): bool
    {
        $b->loadMissing('invoice');

        return $b->status === 'confirmed' && ! $b->reservation_id && $b->invoice
            && ! in_array($b->invoice->status, ['paid', 'cancelled'], true);
    }

    /**
     * Penjadwal (aula:batalkan-belum-lunas): lewat batas uang muka dibatalkan; lewat batas pelunasan dibatalkan dengan uang
     * muka hangus. Sekaligus menandai selesai acara yang sudah berakhir dan lunas/ikut reservasi (selesaikanOtomatis).
     *
     * @return list<HallBooking> pemesanan yang dibatalkan
     */
    public function batalkanBelumLunas(): array
    {
        $batal = [];
        $calon = HallBooking::with('invoice', 'hall', 'customer')->where('status', 'confirmed')->whereNull('reservation_id')
            ->whereNotNull('invoice_id')->whereHas('invoice', fn ($q) => $q->whereNotIn('status', ['paid', 'cancelled']))->get();
        foreach ($calon as $b) {
            $j = self::jadwalBayar($b);
            if (! $j['batas'] || now()->lte($j['batas'])) {
                continue;
            }
            $alasan = $j['tahap'] === 'dp'
                ? 'Uang muka tidak dibayar sampai '.ReservasiService::teksWaktuSingkat($j['batas'])
                : 'Belum lunas sampai '.ReservasiService::teksWaktuSingkat($j['batas']).'; uang muka tidak dikembalikan';
            try {
                $this->batalkan($b, $alasan, null, hangus: true);
                $batal[] = $b->fresh(['invoice', 'hall', 'customer']);
            } catch (ValidationException) {
                // Sudah berubah di antara pengambilan dan pembatalan
            }
        }

        return $batal;
    }

    /**
     * Acara terkonfirmasi yang sudah berakhir dan lunas atau ikut tagihan reservasi menjadi Selesai.
     *
     * @return int jumlah yang diselesaikan
     */
    public function selesaikanOtomatis(): int
    {
        return HallBooking::with('invoice')->where('status', 'confirmed')->where('end_at', '<', now())->get()
            ->filter(fn (HallBooking $b) => $b->reservation_id || $b->invoice?->status === 'paid')
            ->each(fn (HallBooking $b) => $b->update(['status' => 'completed']))->count();
    }

    /* ---------------- Jadwal ---------------- */

    /**
     * Pemesanan lain yang tanggalnya beririsan. Aula disewa per hari penuh: pemesanan menunggu/terkonfirmasi memakai
     * seluruh tanggal DATE(start_at) sampai DATE(end_at), jadi dua pemesanan di tanggal yang sama selalu bentrok.
     */
    public function bentrok(int $hallId, CarbonInterface $mulai, CarbonInterface $selesai, ?int $kecuali = null): ?HallBooking
    {
        return HallBooking::where('hall_id', $hallId)
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereDate('start_at', '<=', $selesai->toDateString())
            ->whereDate('end_at', '>=', $mulai->toDateString())
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))
            ->orderBy('start_at')
            ->first();
    }

    /** Tanggal selesai (Y-m-d) mengikuti tanggal mulai: yang masih sah (mulai sampai mulai + MAKS_HARI - 1) tetap, selain itu (termasuk kosong) sama dengan tanggal mulai. */
    public static function rapikanTanggalAkhir(string $mulai, string $akhir): string
    {
        if ($mulai === '') {
            return $akhir;
        }
        $maks = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $mulai)->addDays(self::MAKS_HARI - 1)->toDateString(), null, false);
        if (! $maks) {
            return $akhir;
        }

        // Tanggal selesai kosong, sebelum tanggal mulai, atau lewat batas hari: disamakan dengan tanggal mulai (1 hari)
        return $akhir !== '' && $akhir >= $mulai && $akhir <= $maks ? $akhir : $mulai;
    }

    /** "Tanggal Rab, 16 Des 2026 sudah dipesan. Pilih tanggal lain." (tanggal irisan, tanpa nama penyewa lain). */
    public static function teksBentrok(HallBooking $lain, CarbonInterface $mulai, CarbonInterface $selesai): string
    {
        $dari = CarbonImmutable::parse(max($lain->start_at->toDateString(), $mulai->toDateString()));
        $sampai = CarbonImmutable::parse(min($lain->end_at->toDateString(), $selesai->toDateString()));

        return 'Tanggal '.HallBooking::rentangTanggal($dari, $sampai).' sudah dipesan. Pilih tanggal lain.';
    }

    /**
     * Tanggal (Y-m-d) yang sudah dipakai pemesanan menunggu/terkonfirmasi, mulai hari ini, untuk dinonaktifkan di kalender
     * formulir (tanpa data penyewa).
     *
     * @return list<string>
     */
    public function tanggalTerpakai(int $hallId, ?int $kecuali = null): array
    {
        $hari = today()->toDateString();

        return HallBooking::where('hall_id', $hallId)->whereIn('status', ['pending', 'confirmed'])
            ->whereDate('end_at', '>=', $hari)->where('start_at', '<', today()->addMonths(18))
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali))
            ->get(['start_at', 'end_at'])
            ->flatMap(function (HallBooking $b) use ($hari) {
                $tgl = [];
                for ($d = CarbonImmutable::parse($b->start_at->toDateString()); $d->toDateString() <= $b->end_at->toDateString(); $d = $d->addDay()) {
                    if ($d->toDateString() >= $hari) {
                        $tgl[] = $d->toDateString();
                    }
                }

                return $tgl;
            })->unique()->sort()->values()->all();
    }

    /* ---------------- Instansi yang sedang menginap ---------------- */

    /**
     * Reservasi instansi penyewa (terkonfirmasi atau sedang menginap) yang tanggal menginapnya mencakup tanggal acara:
     * pilihan "Ikut tagihan reservasi".
     *
     * @return Collection<int, Reservation>
     */
    public static function reservasiInstansi(?Customer $penyewa, CarbonInterface $mulai, CarbonInterface $selesai): Collection
    {
        $instansi = $penyewa?->institution_id;
        if (! $instansi) {
            return collect();
        }

        return Reservation::with('rooms')->where('institution_id', $instansi)->whereIn('status', ['confirmed', 'checked_in'])
            ->orderBy('id')->get()
            ->filter(fn (Reservation $r) => $r->masuk() && $r->keluar()
                && $r->masuk()->toDateString() <= $mulai->toDateString() && $r->keluar()->toDateString() >= $selesai->toDateString())
            ->values();
    }

    /* ---------------- Pengajuan dan persetujuan ---------------- */

    public function ajukan(Customer $penyewa, Hall $aula, CarbonInterface $mulai, CarbonInterface $selesai, ?int $peserta, ?string $keperluan, ?string $catatan, ?User $oleh = null): HallBooking
    {
        $this->periksaJadwal($aula, $mulai, $selesai, $peserta);

        // Dua lapis kunci: Cache::lock per aula, lalu baris aula (lockForUpdate) di dalam transaksi
        return KunciAksi::tunggu('aula:'.$aula->id, 30, fn () => DB::transaction(function () use ($penyewa, $aula, $mulai, $selesai, $peserta, $keperluan, $catatan, $oleh) {
            // Kunci aula agar dua pengajuan bersamaan tidak sama-sama lolos pengecekan bentrok
            Hall::whereKey($aula->id)->lockForUpdate()->first();
            $this->tolakBilaBentrok($aula, $mulai, $selesai, null);

            return $this->buatPengajuan($penyewa, $aula, $mulai, $selesai, $peserta, $keperluan, $catatan, $oleh);
        }), 15, 'jamMulai');
    }

    /** Baris pengajuan baru (status pending, langsung menahan tanggal). Dipanggil di dalam kunci aula dan transaksi. */
    private function buatPengajuan(Customer $penyewa, Hall $aula, CarbonInterface $mulai, CarbonInterface $selesai, ?int $peserta, ?string $keperluan, ?string $catatan, ?User $oleh): HallBooking
    {
        return HallBooking::create([
            'booking_code' => Nomor::berikut('hall_bookings', 'booking_code', 'HB-'),
            'hall_id' => $aula->id,
            'customer_id' => $penyewa->id,
            'start_at' => $mulai,
            'end_at' => $selesai,
            'participant_count' => $peserta,
            'rental_price' => 0,
            'purpose' => $keperluan,
            'status' => 'pending',
            'created_by' => $oleh?->id,
            'note' => $catatan,
        ]);
    }

    /**
     * Pemesanan langsung oleh Manager (penyewa datang atau menelepon, tanpa akun): pengajuan, persetujuan dengan harga
     * akhir, dan pembayaran ($bayar 'dp' atau 'lunas' dengan $metode) dalam SATU transaksi dan kunci aula yang sama
     * dengan ajukan(). Tanpa $bayar: mengikuti jadwalBayar sejak disimpan. $ikut: ikut tagihan reservasi instansi.
     */
    public function buatLangsung(Customer $penyewa, Hall $aula, CarbonInterface $mulai, CarbonInterface $selesai, int $peserta, string $acara, ?string $catatan, float $harga, ?Reservation $ikut, ?string $bayar, ?string $metode, User $oleh): HallBooking
    {
        $this->periksaJadwal($aula, $mulai, $selesai, $peserta);
        if ($harga <= 0) {
            throw ValidationException::withMessages(['harga' => 'Isi harga akhir sewa.']);
        }
        if ($ikut) {
            $bayar = null;
        }
        if ($bayar !== null && ! in_array($bayar, ['dp', 'lunas'], true)) {
            throw ValidationException::withMessages(['bayar' => 'Pilih pembayaran.']);
        }
        if ($bayar !== null && ! array_key_exists((string) $metode, PembayaranService::METODE)) {
            throw ValidationException::withMessages(['metode' => 'Pilih cara bayar.']);
        }

        return KunciAksi::tunggu('aula:'.$aula->id, 30, fn () => DB::transaction(function () use ($penyewa, $aula, $mulai, $selesai, $peserta, $acara, $catatan, $harga, $ikut, $bayar, $metode, $oleh) {
            Hall::whereKey($aula->id)->lockForUpdate()->first();
            $this->tolakBilaBentrok($aula, $mulai, $selesai, null);
            $b = $this->buatPengajuan($penyewa, $aula, $mulai, $selesai, $peserta, $acara, $catatan, $oleh);
            $this->konfirmasi($b, $harga, $ikut, null, $oleh);
            if ($bayar !== null) {
                $b = $b->fresh(['invoice']);
                $j = self::jadwalBayar($b);
                $jumlah = $bayar === 'dp' && $j['tahap'] === 'dp' ? $j['nominal'] : $j['sisa'];
                app(PembayaranService::class)->catatManual($b->invoice, $jumlah, $metode, self::tujuanBayar($b, $jumlah), $oleh, 'Sewa aula '.$b->booking_code);
            }

            return $b->fresh(['hall', 'customer', 'invoice', 'reservation']);
        }), 15, 'jamMulai');
    }

    /** Manager menyetujui dengan harga akhir. $ikut: biaya masuk tagihan reservasi instansi itu (tanpa uang muka). */
    public function setujui(HallBooking $b, float $harga, ?Reservation $ikut, ?string $catatan, User $oleh): void
    {
        KunciAksi::jalankan('aula-setujui:'.$b->id, 60, fn () => $this->setujuiTanpaKunci($b, $harga, $ikut, $catatan, $oleh));
    }

    private function setujuiTanpaKunci(HallBooking $b, float $harga, ?Reservation $ikut, ?string $catatan, User $oleh): void
    {
        if ($b->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Pemesanan ini sudah diputuskan.']);
        }
        if ($harga <= 0) {
            throw ValidationException::withMessages(['harga' => 'Isi harga sewa yang sudah disepakati.']);
        }
        if ($b->start_at->isPast()) {
            throw ValidationException::withMessages(['status' => 'Jam mulai acara sudah lewat. Pengajuan ini tidak bisa disetujui.']);
        }

        KunciAksi::tunggu('aula:'.$b->hall_id, 30, fn () => DB::transaction(function () use ($b, $harga, $ikut, $catatan, $oleh) {
            Hall::whereKey($b->hall_id)->lockForUpdate()->first();
            $this->tolakBilaBentrok($b->hall, $b->start_at, $b->end_at, $b->id);
            $this->konfirmasi($b, $harga, $ikut, $catatan, $oleh);
        }), 15, 'harga');
    }

    /**
     * Status terkonfirmasi dengan harga akhir. Bayar langsung: nota aula sendiri (created_at = waktu disetujui, acuan
     * jadwalBayar). Ikut reservasi: baris "Sewa aula" di nota reservasi menurut skema penagihannya. Di dalam kunci dan transaksi.
     */
    private function konfirmasi(HallBooking $b, float $harga, ?Reservation $ikut, ?string $catatan, User $oleh): void
    {
        $b->loadMissing('hall', 'customer');
        $b->fill(['status' => 'confirmed', 'rental_price' => $harga]);
        if ($ikut) {
            if (! self::reservasiInstansi($b->customer, $b->start_at, $b->end_at)->contains('id', $ikut->id)) {
                throw ValidationException::withMessages(['ikut' => 'Reservasi ini tidak mencakup tanggal acara.']);
            }
            $jenis = FolioService::skemaLayanan($ikut) === 'dua_nota' ? 'service' : 'stay';
            $nota = app(CheckOutService::class)->siapkanNota($ikut, $jenis, $oleh);
            $nota->items()->create($this->barisNota($b, $harga));
            $this->nota->hitungUlang($nota);
            $b->reservation_id = $ikut->id;
            $b->note = self::tambahCatatan($b->note, 'Ikut tagihan reservasi '.$ikut->reservation_code.($catatan ? '; '.$catatan : ''));
        } else {
            $nota = Invoice::create([
                'invoice_number' => Nomor::nota(),
                'invoice_type' => 'hall',
                'customer_id' => $b->customer_id,
                'payment_term' => 'immediate',
                'issue_date' => today()->toDateString(),
                // Jatuh tempo = batas pelunasan jadwal bayar (H-1, atau 3 jam setelah disetujui bila mendadak sekali)
                'due_date' => self::jadwalBayar($b, now(), $harga)['batas_lunas']->toDateString(),
                'status' => 'issued',
                'issued_by' => $oleh->id,
                'note' => 'Sewa aula '.$b->booking_code,
            ]);
            $nota->items()->create($this->barisNota($b, $harga));
            $this->nota->hitungUlang($nota);
            $b->invoice_id = $nota->id;
            if ($catatan) {
                $b->note = self::tambahCatatan($b->note, $catatan);
            }
        }
        $b->save();
    }

    /** Baris nota "Sewa Aula Utama HB-0005 (16 Des, 3 hari), 80 peserta". */
    private function barisNota(HallBooking $b, float $harga): array
    {
        $n = $b->jumlahHari();

        return [
            'item_type' => 'hall',
            'description' => mb_substr('Sewa '.$b->hall->name.' '.$b->booking_code.' ('.$b->start_at->translatedFormat('j M').($n > 1 ? ', '.$n.' hari' : '').')'
                .($b->participant_count ? ', '.$b->participant_count.' peserta' : ''), 0, 255),
            'service_date' => $b->start_at->toDateString(),
            'quantity' => 1,
            'unit_price' => $harga,
            'subtotal' => $harga,
        ];
    }

    public function tolak(HallBooking $b, string $alasan): void
    {
        KunciAksi::jalankan('aula-tolak:'.$b->id, 60, fn () => $this->tolakTanpaKunci($b, $alasan));
    }

    private function tolakTanpaKunci(HallBooking $b, string $alasan): void
    {
        if ($b->status !== 'pending') {
            throw ValidationException::withMessages(['status' => 'Pemesanan ini sudah diputuskan.']);
        }
        $b->update(['status' => 'rejected', 'note' => self::tambahCatatan($b->note, 'Ditolak: '.$alasan)]);
    }

    /* ---------------- Pembatalan ---------------- */

    /**
     * Akibat pembatalan atas permintaan penyewa (panel Batalkan Manager): >= HARI_BATAL_GRATIS hari sebelum tanggal mulai
     * semua yang sudah dibayar dikembalikan; kurang dari itu uang muka (PERSEN_UANG_MUKA% harga) hangus dan kelebihannya
     * dikembalikan. $hangus: penjadwal belum lunas (uang muka selalu hangus).
     *
     * @return array{dibayar: float, kembali: float, hangus: float, gratis: bool, teks: string}
     */
    public static function rincianBatal(HallBooking $b, bool $hangus = false): array
    {
        $b->loadMissing('invoice', 'reservation');
        $dibayar = $b->invoice && ! $b->reservation_id ? (float) $b->invoice->paid_amount : 0.0;
        $hari = (int) today()->diffInDays(CarbonImmutable::parse($b->start_at->toDateString()), false);
        $gratis = ! $hangus && $hari >= self::HARI_BATAL_GRATIS;
        $tahan = $gratis ? 0.0 : min($dibayar, round((float) $b->rental_price * self::PERSEN_UANG_MUKA / 100));
        $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
        $teks = match (true) {
            $b->reservation_id !== null => 'Biaya sewa dihapus dari tagihan reservasi '.$b->reservation?->reservation_code.'.',
            $dibayar <= 0 => 'Belum ada pembayaran, jadi tidak ada uang yang dikembalikan.',
            $gratis => 'Dibatalkan '.self::HARI_BATAL_GRATIS.' hari atau lebih sebelum acara: '.$rp($dibayar).' dikembalikan ke penyewa.',
            default => 'Kurang dari '.self::HARI_BATAL_GRATIS.' hari sebelum acara: uang muka '.$rp($tahan).' hangus'
                .($dibayar - $tahan > 0 ? ', sisanya '.$rp($dibayar - $tahan).' dikembalikan.' : '.'),
        };

        return ['dibayar' => $dibayar, 'kembali' => max(0, $dibayar - $tahan), 'hangus' => $tahan, 'gratis' => $gratis, 'teks' => $teks];
    }

    /** $oleh null = penjadwal. $hangus: uang muka tidak dikembalikan berapa pun jaraknya (lewat batas pelunasan). */
    public function batalkan(HallBooking $b, string $alasan, ?User $oleh = null, bool $hangus = false): void
    {
        KunciAksi::jalankan('aula-batal:'.$b->id, 60, fn () => $this->batalkanTanpaKunci($b, $alasan, $hangus));
    }

    private function batalkanTanpaKunci(HallBooking $b, string $alasan, bool $hangus): void
    {
        $b->refresh();
        if (! in_array($b->status, ['pending', 'confirmed'], true)) {
            throw ValidationException::withMessages(['status' => 'Pemesanan ini tidak bisa dibatalkan.']);
        }
        $rincian = self::rincianBatal($b, $hangus);
        DB::transaction(function () use ($b, $alasan, $rincian) {
            $b->update(['status' => 'cancelled', 'note' => self::tambahCatatan($b->note, 'Dibatalkan: '.$alasan)]);
            if ($b->reservation_id) {
                $this->hapusDariReservasi($b);
            } elseif ($nota = $b->invoice) {
                if ($rincian['hangus'] > 0) {
                    // Yang hangus menjadi satu-satunya tagihan nota; sisanya lebih bayar yang dikembalikan
                    $nota->items()->delete();
                    $nota->items()->create(['item_type' => 'hall', 'description' => 'Uang muka hangus, sewa aula '.$b->booking_code.' dibatalkan',
                        'service_date' => today()->toDateString(), 'quantity' => 1, 'unit_price' => $rincian['hangus'], 'subtotal' => $rincian['hangus']]);
                    $this->nota->hitungUlang($nota);
                } else {
                    $nota->update(['status' => 'cancelled', 'note' => 'Sewa aula '.$b->booking_code.' dibatalkan']);
                }
            }
        });
        if ($rincian['kembali'] > 0 && $b->invoice) {
            $this->kembalikanDana($b->invoice->fresh(), $rincian['kembali'], 'Sewa aula '.$b->booking_code.' dibatalkan');
        }
    }

    /** Kembalikan $jumlah dari pembayaran nota aula (terbaru dulu): Midtrans otomatis bila bisa, selain itu antrean. */
    private function kembalikanDana(Invoice $nota, float $jumlah, string $alasan): void
    {
        $sisa = $jumlah;
        $bayar = Payment::where('invoice_id', $nota->id)->where('transaction_type', 'payment')->where('status', 'success')->orderByDesc('id')->get();
        foreach ($bayar as $asal) {
            if ($sisa <= 0) {
                break;
            }
            $kembali = min($sisa, (float) $asal->amount);
            try {
                app(PengembalianDana::class)->kembalikan($nota, $kembali, $alasan, $asal, 'Pembatalan sewa aula');
            } catch (\Throwable $e) {
                Log::warning('Pengembalian dana aula gagal', ['nota' => $nota->invoice_number, 'pesan' => $e->getMessage()]);
            }
            $sisa -= $kembali;
        }
    }

    /** Baris sewa aula dikeluarkan dari nota reservasi (selama nota itu belum lunas). */
    private function hapusDariReservasi(HallBooking $b): void
    {
        $r = $b->reservation;
        if (! $r) {
            return;
        }
        foreach ($r->invoices()->whereIn('invoice_type', ['stay', 'service'])->where('status', '!=', 'cancelled')->get() as $nota) {
            $baris = $nota->items()->where('item_type', 'hall')->where('description', 'like', '%'.$b->booking_code.'%')->get();
            if ($baris->isNotEmpty()) {
                $baris->each->delete();
                $this->nota->hitungUlang($nota);
            }
        }
    }

    private function periksaJadwal(Hall $aula, CarbonInterface $mulai, CarbonInterface $selesai, ?int $peserta): void
    {
        $galat = match (true) {
            ! $aula->is_active => ['aula', 'Aula ini sedang tidak disewakan.'],
            $mulai->lt(now()) => ['mulai', 'Waktu mulai sudah lewat.'],
            $selesai->toDateString() < $mulai->toDateString() => ['selesai', 'Tanggal berakhir tidak boleh sebelum tanggal mulai.'],
            $selesai->lte($mulai) => ['selesai', 'Jam selesai harus setelah jam mulai.'],
            HallBooking::hitungHari($mulai, $selesai) > self::MAKS_HARI => ['selesai', 'Aula dapat disewa paling lama '.self::MAKS_HARI.' hari. Untuk acara yang lebih lama, silakan hubungi kami.'],
            $peserta !== null && $peserta > $aula->capacity => ['peserta', "Kapasitas {$aula->name} {$aula->capacity} orang."],
            default => null,
        };
        if ($galat) {
            throw ValidationException::withMessages([$galat[0] => $galat[1]]);
        }
    }

    private function tolakBilaBentrok(Hall $aula, CarbonInterface $mulai, CarbonInterface $selesai, ?int $kecuali): void
    {
        if ($lain = $this->bentrok($aula->id, $mulai, $selesai, $kecuali)) {
            throw ValidationException::withMessages(['mulai' => self::teksBentrok($lain, $mulai, $selesai)]);
        }
    }

    private static function tambahCatatan(?string $lama, string $baru): string
    {
        return mb_substr(trim(($lama ? $lama."\n" : '').$baru), 0, 255);
    }

    /* ---------------- Akun penyewa ---------------- */

    /**
     * Penyewa masuk akun lewat tautan pemesanan: customer pemesanan tanpa akun dihubungkan ke akun ini; bila akun sudah
     * punya customer lain, pemesanan dipindahkan ke customer akun itu. Customer milik akun lain tidak diubah.
     */
    public static function hubungkanAkun(HallBooking $b, User $user): void
    {
        if ($user->loadMissing('roles')->isStaff()) {
            return;
        }
        $b->loadMissing('customer');
        $milik = $user->customer()->first();
        if ($b->customer && (int) $b->customer->user_id === (int) $user->id) {
            return;
        }
        if ($milik) {
            if (! $b->customer?->user_id) {
                $b->update(['customer_id' => $milik->id]);
                $b->invoice?->update(['customer_id' => $milik->id]);
            }

            return;
        }
        if ($b->customer && $b->customer->user_id === null) {
            $b->customer->update(['user_id' => $user->id]);
        }
    }
}
