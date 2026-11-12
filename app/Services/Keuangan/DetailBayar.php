<?php

namespace App\Services\Keuangan;

use App\Models\Payment;
use App\Models\Setting;

/**
 * Detail pembayaran manual di meja yang disimpan di payments.note (tidak ada kolom referensi tersendiri), dengan format
 * tetap supaya mudah dicocokkan dengan kas, mutasi rekening, dan settlement EDC:
 *   Tunai          "Tunai · Diterima Rp200.000 · Kembali Rp40.000"
 *   Transfer bank  "Transfer BCA · a.n. Budi Santoso · Ref 123456"
 *   QRIS           "QRIS · RRN 401234567890"
 *   Kartu          "EDC BCA · Debit · **** 1234 · Appr 567890" (hanya 4 digit terakhir; nomor lengkap, CVV, dan masa
 *                  berlaku tidak pernah diminta maupun disimpan)
 * Konteks (misalnya "Pelunasan check-out RSV-0012") ditambahkan di belakangnya.
 */
class DetailBayar
{
    /** Kelompok metode untuk rekap dan saringan: lima metode di meja ditambah Midtrans online. */
    public const KELOMPOK = [
        'cash' => 'Tunai',
        'bank_transfer' => 'Transfer bank',
        'qris' => 'QRIS',
        'debit_card' => 'Kartu debit',
        'credit_card' => 'Kartu kredit',
        'midtrans' => 'Midtrans online',
    ];

    /** @return list<string> */
    public static function mesinEdc(): array
    {
        return array_values(config('wisma.mesin_edc', ['BCA', 'Mandiri', 'BRI', 'BNI']));
    }

    /** @return list<string> */
    public static function bankPengirim(): array
    {
        return array_values(config('wisma.bank_pengirim', []));
    }

    /** Rekening tujuan transfer dari Pengaturan (Tagihan instansi), null bila belum diisi. */
    public static function rekeningTujuan(): ?string
    {
        $bank = trim((string) Setting::get('bank_name', ''));
        $nomor = trim((string) Setting::get('bank_account_number', ''));
        $nama = trim((string) Setting::get('bank_account_name', ''));

        return $bank !== '' && $nomor !== '' ? trim($bank.' '.$nomor.($nama !== '' ? ' a.n. '.$nama : '')) : null;
    }

    /**
     * @param  array{diterima?: float|int|null, bank?: ?string, nama?: ?string, referensi?: ?string, edc?: ?string, digit?: ?string, approval?: ?string}  $isian
     */
    public static function catatan(string $metode, array $isian, float $nominal, ?string $konteks = null): string
    {
        $bersih = fn (?string $t) => trim(preg_replace('/\s+/', ' ', str_replace(['·', '|'], ' ', (string) $t)));
        $detail = match ($metode) {
            'cash' => 'Tunai · Diterima '.self::rp((float) ($isian['diterima'] ?? $nominal)).' · Kembali '.self::rp(max(0, (float) ($isian['diterima'] ?? $nominal) - $nominal)),
            'bank_transfer' => 'Transfer '.$bersih($isian['bank'] ?? '').' · a.n. '.$bersih($isian['nama'] ?? '')
                .($bersih($isian['referensi'] ?? '') !== '' ? ' · Ref '.$bersih($isian['referensi']) : ''),
            'qris' => 'QRIS · RRN '.$bersih($isian['referensi'] ?? ''),
            'debit_card', 'credit_card' => 'EDC '.$bersih($isian['edc'] ?? '').' · '.($metode === 'debit_card' ? 'Debit' : 'Kredit')
                .' · **** '.substr(preg_replace('/\D/', '', (string) ($isian['digit'] ?? '')), -4).' · Appr '.preg_replace('/\D/', '', (string) ($isian['approval'] ?? '')),
            default => '',
        };

        return mb_substr(trim($detail.($konteks ? ' · '.$konteks : ''), ' ·'), 0, 255);
    }

    /**
     * Detail singkat pembayaran di meja untuk nota dan riwayat, tanpa nama metode dan konteks: "Diterima Rp200.000 · Kembali
     * Rp40.000", "BCA · a.n. Budi Santoso · Ref 123456", "RRN 401234567890", "EDC BCA · **** 1234 · Appr 567890".
     * Null untuk pembayaran online (Midtrans) atau catatan tanpa detail metode.
     */
    public static function ringkas(Payment $p): ?string
    {
        if ($p->channel !== 'manual' || $p->transaction_type !== 'payment') {
            return null;
        }
        $bagian = collect(explode('·', (string) $p->note))->map(fn ($s) => trim($s))
            ->filter(fn ($s) => preg_match('/^(Diterima Rp|Kembali Rp|Transfer |a\.n\. |Ref |RRN |EDC |\*{4} |Appr )/u', $s))
            ->map(fn ($s) => preg_replace('/^Transfer /u', '', $s))->values();

        return $bagian->isNotEmpty() ? $bagian->join(' · ') : null;
    }

    /** Kembalian tunai yang tercatat di catatan pembayaran, null bila tidak ada. */
    public static function kembalian(?string $catatan): ?float
    {
        return preg_match('/Kembali Rp([\d.]+)/u', (string) $catatan, $m) ? (float) str_replace('.', '', $m[1]) : null;
    }

    /** Kelompok metode satu pembayaran: Midtrans online dipisah dari QRIS/kartu di meja. */
    public static function kelompok(Payment $p): string
    {
        return $p->channel === 'online' ? 'midtrans' : $p->method;
    }

    private static function rp(float $n): string
    {
        return 'Rp'.number_format($n, 0, ',', '.');
    }
}
