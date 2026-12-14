<?php

namespace App\Support;

use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;

/**
 * Ringkasan pembayaran nota menginap sebuah reservasi untuk staf: total, apa saja yang sudah dibayar (kapan, lewat apa),
 * sisa, dan kapan sisanya dilunasi. Dipakai halaman Check-in; bisa dipakai halaman lain.
 * Muat stayInvoice.payments lebih dulu (eager loading) supaya daftar tidak membuat query per reservasi.
 *
 * @phpstan-type Baris array{tujuan: string, jumlah: float, metode: string, waktu: string, waktuPendek: string}
 */
class RingkasanPembayaran
{
    public const LUNAS = 'Lunas';

    public const UANG_MUKA = 'Uang muka dibayar';

    public const BELUM = 'Belum dibayar';

    public const INSTANSI = 'Tagihan instansi';

    /** Warna lencana status (sama dengan lencana yang sudah ada): hijau, kuning, biru. */
    public const WARNA = [
        self::LUNAS => 'bg-[rgba(92,158,103,.16)] text-status-available',
        self::UANG_MUKA => 'bg-[rgba(232,172,69,.2)] text-[#7A520C]',
        self::BELUM => 'bg-[rgba(232,172,69,.2)] text-[#7A520C]',
        self::INSTANSI => 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]',
    ];

    /**
     * @return array{ada: bool, total: ?float, dibayar: list<array>, uangMuka: float, sudahDibayar: float, sisa: ?float,
     *     menunggu: list<string>, status: string, warna: string, kapanLunas: string}
     */
    public static function dariReservasi(Reservation $r): array
    {
        $nota = $r->stayInvoice;
        // Sama dengan Reservation::instansi(), tanpa query bila relasi request sudah dimuat
        $instansi = $r->institution_id !== null || ($r->relationLoaded('request') ? $r->request !== null : $r->instansi());
        if (! $nota) {
            return ['ada' => false, 'total' => null, 'dibayar' => [], 'uangMuka' => 0.0, 'sudahDibayar' => 0.0, 'sisa' => null, 'menunggu' => [],
                'status' => $instansi ? self::INSTANSI : self::BELUM, 'warna' => self::WARNA[$instansi ? self::INSTANSI : self::BELUM],
                // Nota menginap instansi biasanya baru disusun saat check-out (FolioService)
                'kapanLunas' => $instansi ? 'Ditagihkan ke instansi setelah check-out, jatuh tempo sesuai tagihan instansi.' : 'Nota belum dibuat.'];
        }

        $total = (float) $nota->total_amount;
        $sudah = (float) $nota->paid_amount;
        // Sama dengan perhitungan halaman Check-in sebelumnya: total dikurangi paid_amount, tidak negatif
        $sisa = max(0, $total - $sudah);
        $bayar = $nota->payments->sortBy(fn (Payment $p) => [$p->paid_at?->getTimestamp() ?? PHP_INT_MAX, $p->id])->values();

        $dibayar = $bayar->where('status', 'success')->map(fn (Payment $p) => [
            'tujuan' => $p->transaction_type === 'refund' ? 'Dikembalikan' : (Payment::TUJUAN[$p->payment_purpose] ?? 'Lainnya'),
            'jumlah' => $p->jumlahBertanda(),
            'metode' => self::metode($p),
            'waktu' => $p->paid_at?->translatedFormat('j M Y, H.i') ?? '—',
            'waktuPendek' => $p->paid_at?->translatedFormat('j M, H.i') ?? '—',
            'refund' => $p->transaction_type === 'refund',
        ])->values()->all();

        // Pembayaran online yang belum selesai dan belum lewat batas bayar uang muka
        $menunggu = $bayar->filter(fn (Payment $p) => $p->status === 'pending' && $p->channel === 'online' && $p->transaction_type === 'payment'
            && (! $r->dp_due_at || $r->dp_due_at->isFuture()))
            ->map(fn (Payment $p) => 'Menunggu pembayaran '.$p->labelMetode())->unique()->values()->all();

        $uangMuka = (float) collect($dibayar)->where('refund', false)->where('tujuan', 'Uang muka')->sum('jumlah');
        // Instansi: uang muka setelah disetujui tampil seperti tamu online; sisanya mengikuti skema instansi
        $status = match (true) {
            $sisa <= 0 => self::LUNAS,
            $sudah > 0 => self::UANG_MUKA,
            $instansi && $r->status !== 'pending_payment' => self::INSTANSI,
            default => self::BELUM,
        };

        return [
            'ada' => true,
            'total' => $total,
            'dibayar' => $dibayar,
            'uangMuka' => $uangMuka,
            'sudahDibayar' => $sudah,
            'sisa' => $sisa,
            'menunggu' => $menunggu,
            'status' => $status,
            'warna' => self::WARNA[$status],
            'kapanLunas' => self::kapanLunas($r, $nota, $sisa, $instansi),
            // Instansi aturan baru setelah perubahan oleh Manager: kekurangan uang muka (lunas sebelum check-in) atau saldo ditahan
            'perubahan' => match (true) {
                ($kurang = ReservasiService::kekuranganUangMuka($r)) > 0 => ['jenis' => 'kurang', 'teks' => KetentuanReservasi::checkInKurangBayar($kurang)],
                ($saldo = ReservasiService::saldoDitahan($r)) > 0 => ['jenis' => 'saldo', 'teks' => KetentuanReservasi::saldoStaf($saldo)],
                default => null,
            },
        ];
    }

    /** "Virtual account BCA · online", "Tunai · resepsionis". */
    public static function metode(Payment $p): string
    {
        return $p->labelMetode().' · '.($p->channel === 'online' ? 'online' : 'resepsionis');
    }

    private static function kapanLunas(Reservation $r, $nota, float $sisa, bool $instansi): string
    {
        // Instansi aturan baru: "Uang muka = biaya 7 malam pertama" atau "Lunas di muka (menginap paling lama 7 malam)"
        $ketDp = $instansi ? ReservasiService::keteranganUangMukaInstansi($r) : null;
        if ($sisa <= 0) {
            return 'Biaya kamar sudah lunas.'.($ketDp && ReservasiService::lunasDiMukaInstansi($r) ? ' '.$ketDp.'.' : '');
        }
        $rp = 'Rp'.number_format($sisa, 0, ',', '.');
        if ($instansi) {
            // Nota menginap instansi dibuat saat disetujui (bayar langsung); termin kredit baru diterapkan saat check-out
            $belumDp = $r->status === 'pending_payment' && (float) $r->dp_amount_required > 0
                ? 'Uang muka Rp'.number_format((float) $r->dp_amount_required, 0, ',', '.').' belum dibayar'
                    .($r->dp_due_at ? ' (batas '.$r->dp_due_at->translatedFormat('j M Y, H.i').' WITA)' : '').'. ' : '';
            $belumDp = ($ketDp ? $ketDp.'. ' : '').$belumDp;
            // Lunas di muka: uang muka yang belum dibayar adalah seluruh tagihan kamar, tidak ada sisa sesudahnya
            if ($belumDp !== '' && ReservasiService::lunasDiMukaInstansi($r) && $r->status === 'pending_payment') {
                return trim($belumDp);
            }
            if ($nota->payment_term === 'credit' || FolioService::terminMenginap($r) === 'credit') {
                return $belumDp.'Sisa '.$rp.' ditagihkan ke instansi setelah check-out, jatuh tempo '.($nota->due_date ? $nota->due_date->translatedFormat('j M Y') : 'sesuai tagihan instansi').'.';
            }

            return $belumDp.'Sisa '.$rp.' dilunasi instansi saat check-out.';
        }
        if ($r->wajibLunasSebelumCheckIn()) {
            return "Sisa {$rp} wajib dilunasi sebelum check-in.";
        }

        return "Sisa {$rp} dilunasi saat check-out.";
    }
}
