<?php

namespace App\Services\Reservasi;

use App\Models\Reservation;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\PiutangService;

/**
 * Kartu "Sisa tagihan" di halaman reservasi tamu, sebagai informasi saja: tidak ada pelunasan online oleh tamu.
 *   Perorangan (uang muka sudah dibayar) dan instansi bayar langsung (upfront): dibayar saat check-out di resepsionis (KETERANGAN).
 *   Instansi jatuh tempo setelah check-out dan tagihan bulanan: ditagihkan ke instansi (Institution::deskripsiSkema).
 * Hanya untuk reservasi terkonfirmasi atau sedang menginap.
 */
class SisaTagihanTamu
{
    public const KETERANGAN = 'Dibayar saat check-out di resepsionis melalui tunai, transfer bank, QRIS, atau kartu debit/kredit. Jumlah dapat bertambah bila ada pesanan atau biaya lain selama menginap.';

    public function __construct(private PembayaranService $pembayaran, private FolioService $folio) {}

    public static function berlaku(Reservation $r): bool
    {
        if (! in_array($r->status, ['confirmed', 'checked_in'], true)) {
            return false;
        }
        if ($r->institution_id !== null) {
            return true;
        }
        $nota = $r->stayInvoice;

        return $r->request === null
            && $nota !== null && $nota->status !== 'cancelled' && $nota->payment_term !== 'credit' && $nota->institution_id === null
            && $r->dpDibayar() > 0;
    }

    /** Teks di bawah angka sisa, menurut jenis reservasi dan skema penagihan instansi. */
    public static function keterangan(Reservation $r): string
    {
        $skema = FolioService::skemaTagih($r);
        $perPeriode = $skema === 'due_after_checkout' && PiutangService::ditagihPerPeriode($r);

        return ($skema ? $r->institution?->deskripsiSkema($skema, $perPeriode) : null) ?? self::KETERANGAN;
    }

    /**
     * Rincian singkat dari folio (kamar, layanan yang masuk tagihan kamar, biaya lain, sudah dibayar) dan sisanya.
     * Kamar instansi menginap panjang tidak memuat malam yang sudah ditagih nota periode.
     *
     * @return array{kamar: float, layanan: float, lain: float, dibayar: float, sisa: float, lunas: bool, kredit: bool, keterangan: string}|null
     */
    public function kartu(Reservation $r): ?array
    {
        if (! self::berlaku($r)) {
            return null;
        }
        $f = $this->folio->rincian($r);
        $instansi = $r->institution_id !== null;
        // Perorangan: hanya nota menginap; instansi: semua nota folio (nota layanan terpisah ikut dihitung)
        $layanan = $instansi ? collect($f['layanan']) : collect($f['layanan'])->where('nota', 'stay');
        $stay = $f['nota']['stay'] ?? null;
        $sisa = $instansi ? (float) $f['nota']->sum('sisa') : $this->pembayaran->sisaTagihan($r->stayInvoice);
        $dibayar = $instansi ? (float) $f['sudah_dibayar'] : (float) ($stay['dibayar'] ?? $r->stayInvoice->paid_amount);

        return [
            'kamar' => (float) $f['kamar']->sum('subtotal'),
            'layanan' => (float) $layanan->whereIn('jenis', ['fnb', 'laundry'])->sum('subtotal'),
            'lain' => (float) $layanan->whereNotIn('jenis', ['fnb', 'laundry'])->sum('subtotal') + (float) $f['terlambat']->sum('subtotal'),
            'dibayar' => $dibayar,
            'sisa' => $sisa,
            // Instansi yang semua malamnya sudah masuk nota periode (sisa Rp0 tanpa pembayaran) bukan "lunas"
            'lunas' => $sisa <= 0 && ($dibayar > 0 || ! $instansi),
            'kredit' => FolioService::terminMenginap($r) === 'credit',
            'keterangan' => self::keterangan($r),
        ];
    }
}
