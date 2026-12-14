<?php

namespace App\Services\Keuangan;

use App\Models\BillingStatement;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Support\Nomor;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Piutang instansi. "Tagihan" = nota kredit instansi yang belum masuk tagihan bulanan, atau tagihan bulanan (statement).
 * Keduanya diringkas dalam bentuk yang sama. Juga tugas harian penagihan, semuanya idempoten dan menyusul
 * bila penjadwal sempat tidak berjalan: status overdue, nota sewa aula instansi, dan nota periode menginap panjang.
 */
class PiutangService
{
    public const UMUR = ['belum' => 'Belum jatuh tempo', '1-30' => '1–30 hari', '31-60' => '31–60 hari', '60+' => '> 60 hari'];

    /** Instansi jatuh tempo setelah check-out yang menginap lebih dari sekian malam ditagih per sekian malam selama menginap. */
    public const MALAM_PER_PERIODE = 30;

    public function __construct(private NotaService $nota) {}

    /**
     * Tagihan terbuka (masih bersisa), paling lama lewat jatuh tempo dulu.
     *
     * @return Collection<int, array{jenis: string, model: Invoice|BillingStatement, nomor: string, instansi: Institution, total: float,
     *                               terbayar: float, sisa: float, jatuh_tempo: ?CarbonImmutable, status: string, umur: int, kelompok: string}>
     */
    public function tagihanTerbuka(?int $instansiId = null): Collection
    {
        $nota = Invoice::with('institution')->where('payment_term', 'credit')->whereNotNull('institution_id')->whereNull('billing_statement_id')
            ->whereNotIn('status', ['paid', 'cancelled'])->whereColumn('paid_amount', '<', 'total_amount')
            ->when($instansiId, fn ($q) => $q->where('institution_id', $instansiId))->get();
        $bulanan = BillingStatement::with('institution')->whereIn('status', ['issued', 'partially_paid', 'overdue'])
            ->when($instansiId, fn ($q) => $q->where('institution_id', $instansiId))->get();

        return $nota->map(fn (Invoice $n) => self::ringkas($n))->concat($bulanan->map(fn (BillingStatement $s) => self::ringkas($s)))
            ->sortByDesc('umur')->values();
    }

    public static function ringkas(Invoice|BillingStatement $t): array
    {
        $nota = $t instanceof Invoice;
        $jatuhTempo = $t->due_date ? CarbonImmutable::parse($t->due_date) : null;
        $umur = $jatuhTempo && $jatuhTempo->lt(today()) ? (int) $jatuhTempo->diffInDays(today()) : 0;

        return [
            'jenis' => $nota ? 'nota' : 'bulanan',
            'model' => $t,
            'nomor' => $nota ? $t->invoice_number : $t->statement_number,
            'instansi' => $t->institution,
            'total' => (float) $t->total_amount,
            // Nota anggota statement dibayar lewat statement: selalu baca paid_amount, bukan Invoice::terbayar()
            'terbayar' => (float) $t->paid_amount,
            'sisa' => max(0, (float) $t->total_amount - (float) $t->paid_amount),
            'jatuh_tempo' => $jatuhTempo,
            'status' => $t->status,
            'umur' => $umur,
            'kelompok' => self::kelompokUmur($umur),
        ];
    }

    public static function kelompokUmur(int $umur): string
    {
        return match (true) {
            $umur <= 0 => 'belum',
            $umur <= 30 => '1-30',
            $umur <= 60 => '31-60',
            default => '60+',
        };
    }

    /** Ringkasan per instansi: sisa, jumlah tagihan, umur piutang, pembayaran terakhir; paling lama lewat jatuh tempo dulu. */
    public function perInstansi(): Collection
    {
        return $this->tagihanTerbuka()->groupBy(fn ($t) => $t['instansi']->id)->map(function (Collection $g) {
            $i = $g->first()['instansi'];

            return [
                'instansi' => $i,
                'sisa' => (float) $g->sum('sisa'),
                'jumlah' => $g->count(),
                'umur' => collect(self::UMUR)->map(fn ($l, $k) => (float) $g->where('kelompok', $k)->sum('sisa'))->all(),
                'terlama' => (int) $g->max('umur'),
                'terakhir' => $this->pembayaranInstansi($i->id)->first(),
            ];
        })->sortByDesc('terlama')->values();
    }

    /**
     * Sisa piutang berjalan per instansi (id => rupiah) dari tagihanTerbuka(), untuk daftar yang tidak butuh
     * umur dan pembayaran terakhir seperti perInstansi().
     *
     * @return Collection<int, float>
     */
    public function sisaPerInstansi(): Collection
    {
        return $this->tagihanTerbuka()->groupBy(fn ($t) => $t['instansi']->id)->map(fn (Collection $g) => (float) $g->sum('sisa'));
    }

    /** Pembayaran atas nota kredit dan tagihan bulanan instansi, terbaru dulu. */
    public function pembayaranInstansi(int $instansiId)
    {
        return Payment::with('invoice', 'billingStatement', 'receivedBy')->where('status', 'success')
            ->where(fn ($q) => $q->whereHas('invoice', fn ($n) => $n->where('institution_id', $instansiId)->where('payment_term', 'credit'))
                ->orWhereHas('billingStatement', fn ($s) => $s->where('institution_id', $instansiId)))
            ->orderByDesc('paid_at')->orderByDesc('id')->get();
    }

    /** Kartu: total piutang, lewat jatuh tempo, dan diterima bulan ini. */
    public function ringkasan(): array
    {
        $terbuka = $this->tagihanTerbuka();
        $diterima = Payment::where('status', 'success')->where('transaction_type', 'payment')
            ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->where(fn ($q) => $q->whereNotNull('billing_statement_id')
                ->orWhereHas('invoice', fn ($n) => $n->where('payment_term', 'credit')->whereNotNull('institution_id')))
            ->sum('amount');

        return [
            'total' => (float) $terbuka->sum('sisa'),
            'lewat' => (float) $terbuka->where('umur', '>', 0)->sum('sisa'),
            'jumlahLewat' => $terbuka->where('umur', '>', 0)->count(),
            'diterima' => (float) $diterima,
        ];
    }

    /* ======================== Tugas harian (penagihan:harian) ======================== */

    /** @return array{overdue: int, periode: int, bulanan: int} */
    public function harian(): array
    {
        return [
            'periode' => $this->notaPeriode(),
            'bulanan' => app(TagihanBulananService::class)->susunOtomatis(),
            'overdue' => $this->tandaiOverdue(),
        ];
    }

    /** Nota kredit dan tagihan bulanan lewat jatuh tempo yang masih bersisa menjadi overdue. */
    public function tandaiOverdue(): int
    {
        $n = Invoice::where('payment_term', 'credit')->whereIn('status', ['issued', 'partially_paid'])
            ->whereDate('due_date', '<', today())->whereColumn('paid_amount', '<', 'total_amount')->update(['status' => 'overdue']);

        return $n + BillingStatement::whereIn('status', ['issued', 'partially_paid'])
            ->whereDate('due_date', '<', today())->whereColumn('paid_amount', '<', 'total_amount')->update(['status' => 'overdue']);
    }

    /**
     * Periode tagih menginap panjang instansi yang memuat $tanggal, menurut skema reservasi; null bila skema tidak
     * menagih per periode selama menginap.
     *   monthly_fixed_date  periode tagihan bulanan instansi (Institution::periodeTagihan)
     *   due_after_checkout  blok MALAM_PER_PERIODE malam dihitung dari tanggal masuk (malam ke-1–30, 31–60, ...)
     *
     * @return array{mulai: CarbonImmutable, akhir: CarbonImmutable, terbit: CarbonImmutable}|null
     */
    public static function periodeMenginap(Reservation $r, CarbonInterface $tanggal): ?array
    {
        $masuk = $r->masuk();

        return match (FolioService::skemaTagih($r)) {
            'monthly_fixed_date' => $r->institution?->periodeTagihan($tanggal),
            'due_after_checkout' => $masuk ? self::blokMalam($masuk, $tanggal) : null,
            default => null,
        };
    }

    /**
     * Blok MALAM_PER_PERIODE malam yang memuat malam $tanggal, dihitung dari $masuk. period_end = malam terakhir blok
     * (inklusif), sama seperti periode tagihan bulanan; nota diterbitkan sehari setelahnya.
     *
     * @return array{mulai: CarbonImmutable, akhir: CarbonImmutable, terbit: CarbonImmutable}
     */
    public static function blokMalam(CarbonInterface $masuk, CarbonInterface $tanggal): array
    {
        $awal = CarbonImmutable::parse($masuk->toDateString());
        $hari = (int) $awal->diffInDays(CarbonImmutable::parse($tanggal->toDateString()), false);
        $mulai = $awal->addDays(intdiv(max(0, $hari), self::MALAM_PER_PERIODE) * self::MALAM_PER_PERIODE);
        $akhir = $mulai->addDays(self::MALAM_PER_PERIODE - 1);

        return ['mulai' => $mulai, 'akhir' => $akhir, 'terbit' => $akhir->addDay()];
    }

    /** "malam ke-31–60" untuk blok malam due_after_checkout. */
    public static function teksMalamKe(Reservation $r, CarbonInterface $mulai, CarbonInterface $akhir): string
    {
        $awal = CarbonImmutable::parse($r->masuk()?->toDateString() ?? $mulai->toDateString());
        $ke = fn (CarbonInterface $t) => (int) $awal->diffInDays(CarbonImmutable::parse($t->toDateString()), false) + 1;

        return 'malam ke-'.$ke($mulai).'–'.$ke($akhir);
    }

    /** Reservasi instansi yang menginap ditagih per periode: tagihan bulanan dengan tanggal tagih, atau jatuh tempo > 30 malam. */
    public static function ditagihPerPeriode(Reservation $r): bool
    {
        return match (FolioService::skemaTagih($r)) {
            'monthly_fixed_date' => (bool) $r->institution?->billing_day,
            'due_after_checkout' => $r->masuk() && $r->keluar() && (int) $r->masuk()->diffInDays($r->keluar()) > self::MALAM_PER_PERIODE,
            default => false,
        };
    }

    /**
     * Nota periode menginap panjang instansi: untuk reservasi yang masih menginap, setiap periode yang sudah berakhir
     * (period_end < hari ini) dan belum bernota dibuatkan nota kredit berisi malam dalam periode itu saja.
     * Tagihan bulanan memakai periode tanggal tagih (tanpa jatuh tempo; masuk draft tagihan bulanan). Jatuh tempo setelah
     * check-out yang menginap lebih dari 30 malam ditagih per 30 malam: jatuh tempo = terbit + due_days, dan nota dikirim
     * ke narahubung instansi. Reservasi yang sudah check-out tidak diproses, karena check-out sudah menagih sisa malamnya.
     */
    public function notaPeriode(): int
    {
        $n = 0;
        Reservation::with('institution', 'rooms.room', 'rooms.roomType')->where('status', 'checked_in')->whereNotNull('institution_id')->get()
            ->filter(fn (Reservation $r) => self::ditagihPerPeriode($r))
            ->each(function (Reservation $r) use (&$n) {
                $p = self::periodeMenginap($r, $r->masuk());
                while ($p && $p['akhir']->lt(today())) {
                    if ($nota = $this->buatNotaPeriode($r, $p)) {
                        $n++;
                        if ($nota->due_date !== null) {
                            $this->kirimNotaPeriode($nota);
                        }
                    }
                    $p = self::periodeMenginap($r, $p['akhir']->addDay());
                }
            });

        return $n;
    }

    /** Nota periode jatuh tempo dikirim ke narahubung instansi lewat pengiriman nota yang sama dengan kirim ulang nota. */
    private function kirimNotaPeriode(Invoice $nota): void
    {
        try {
            app(NotifikasiReservasi::class)->kirimNota($nota);
        } catch (Throwable $e) {
            Log::warning('Nota periode menginap gagal dikirim', ['nota' => $nota->invoice_number, 'pesan' => $e->getMessage()]);
        }
    }

    private function buatNotaPeriode(Reservation $r, array $p): ?Invoice
    {
        return DB::transaction(function () use ($r, $p) {
            $r = Reservation::with('institution')->whereKey($r->id)->lockForUpdate()->first();
            $ada = $r->invoices()->where('invoice_type', 'stay')->where('status', '!=', 'cancelled')
                ->whereDate('period_start', $p['mulai']->toDateString())->exists();
            if ($r->status !== 'checked_in' || $ada) {
                return null;
            }
            $r->load('rooms.room', 'rooms.roomType');
            $malam = $r->rooms->whereIn('status', ['checked_in', 'checked_out', 'moved'])
                ->map(fn ($b) => NotaService::potong($b, $p['mulai'], $p['akhir']))->filter()->sum(fn ($b) => $b->malam());
            if ($malam === 0) {
                return null;
            }
            $jatuhTempo = FolioService::skemaTagih($r) === 'due_after_checkout';
            $rentang = $p['mulai']->translatedFormat('j M').' – '.$p['akhir']->translatedFormat('j M Y');
            $nota = Invoice::create([
                'invoice_number' => Nomor::nota(),
                'invoice_type' => 'stay',
                'customer_id' => $r->customer_id,
                'reservation_id' => $r->id,
                'institution_id' => $r->institution_id,
                'payment_term' => 'credit',
                'issue_date' => today()->toDateString(),
                'period_start' => $p['mulai']->toDateString(),
                'period_end' => $p['akhir']->toDateString(),
                'due_date' => $jatuhTempo ? today()->addDays(TagihanBulananService::hariJatuhTempo($r->institution))->toDateString() : null,
                'status' => 'issued',
                'note' => $jatuhTempo
                    ? 'Menginap '.$r->reservation_code.' '.self::teksMalamKe($r, $p['mulai'], $p['akhir']).' ('.$rentang.')'
                    : 'Menginap '.$r->reservation_code.' periode '.$rentang,
            ]);

            $nota = $this->nota->susunKamar($nota, $r, $p['mulai'], $p['akhir']);
            // Uang muka instansi dikurangkan dari nota periode pertama (dan berikutnya bila masih bersisa), bukan ditagih dua kali
            $this->alokasikanUangMuka($r, $nota);

            return $nota->fresh();
        });
    }

    /**
     * Uang muka instansi (pembayaran down_payment yang masih di nota menginap utama) dialokasikan ke nota periode yang baru
     * terbit, sebanyak sisa nota periode itu. Tanpa ini nota periode ditagih penuh, sedangkan uang muka tetap di nota utama
     * yang saat check-out hanya memuat malam terakhir, sehingga instansi membayar dua kali dan uang mukanya menjadi
     * kelebihan bayar. Pembayaran yang muat seluruhnya dipindah ke nota periode; yang lebih besar dari sisa nota dipecah:
     * baris asli dikurangi dan baris baru (kode pembayaran baru, keterangan merujuk kode asli) dibuat di nota periode.
     * Uang yang diterima tidak berubah (Reservation::dpDibayar sama). Tagihan bulanan ikut, karena paid_amount tagihan
     * bulanan = jumlah paid_amount nota anggotanya. Panggil di dalam transaksi.
     *
     * @return float jumlah uang muka yang dialokasikan
     */
    public function alokasikanUangMuka(Reservation $r, Invoice $periode): float
    {
        $utama = app(FolioService::class)->notaMenginap($r);
        if (! $utama || $utama->id === $periode->id || $periode->period_start === null) {
            return 0.0;
        }
        $utama = Invoice::whereKey($utama->id)->lockForUpdate()->first();
        $periode = Invoice::whereKey($periode->id)->lockForUpdate()->first();
        $perlu = round((float) $periode->total_amount - (float) $periode->paid_amount);
        $uangMuka = Payment::where('invoice_id', $utama->id)->where('payment_purpose', 'down_payment')->where('transaction_type', 'payment')
            ->where('status', 'success')->orderBy('paid_at')->orderBy('id')->lockForUpdate()->get();
        $pindah = 0.0;
        foreach ($uangMuka as $p) {
            if ($perlu <= 0) {
                break;
            }
            $jumlah = min((float) $p->amount, $perlu);
            $keterangan = 'Uang muka '.$r->reservation_code.' dialokasikan ke nota periode '.$periode->invoice_number;
            if ($jumlah < (float) $p->amount) {
                $p->update(['amount' => (float) $p->amount - $jumlah]);
                $bagian = $p->replicate(['payment_code', 'midtrans_order_id', 'midtrans_transaction_id', 'gateway_response']);
                $bagian->fill(['payment_code' => Nomor::pembayaran(), 'invoice_id' => $periode->id, 'amount' => $jumlah,
                    'note' => mb_substr($keterangan.' (bagian dari '.$p->payment_code.')', 0, 255)])->save();
            } else {
                $p->update(['invoice_id' => $periode->id, 'note' => mb_substr(trim(($p->note ? $p->note.' · ' : '').$keterangan), 0, 255)]);
            }
            $pindah += $jumlah;
            $perlu -= $jumlah;
        }
        if ($pindah <= 0) {
            return 0.0;
        }
        $utama->paid_amount = max(0.0, (float) $utama->paid_amount - $pindah);
        $this->nota->hitungUlang($utama);
        $periode->paid_amount = (float) $periode->paid_amount + $pindah;
        $this->nota->hitungUlang($periode);
        app(ReservasiService::class)->catat($r, $r->status, null,
            'Uang muka '.FolioService::rp($pindah).' dikurangkan dari nota periode '.$periode->invoice_number.' ('.$periode->period_start->translatedFormat('j M').' – '.$periode->period_end->translatedFormat('j M Y').')');

        return $pindah;
    }
}
