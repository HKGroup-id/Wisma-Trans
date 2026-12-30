<?php

namespace App\Services\Keuangan;

use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Rekap kas harian (pengganti rekap Excel): hanya transaksi berhasil pada tanggal itu, dijumlah per metode
 * dan per kanal; pengembalian dana mengurangi total. Refund yang masih menunggu tidak ikut.
 * Dipakai juga kartu "Uang masuk hari ini" di Dashboard ($user null = semua transaksi, untuk tampilan baca saja Admin).
 */
class RekapKas
{
    /**
     * @return array{tanggal: CarbonInterface, metode: array<string, array{masuk: float, keluar: float, bersih: float}>,
     *               kelompok: array<string, array{label: string, masuk: float, keluar: float, bersih: float, jumlah: int, jumlahMasuk: int}>,
     *               kanal: array<string, float>, masuk: float, refund: float, bersih: float, jumlah: int, jumlahMasuk: int}
     */
    public static function untuk(CarbonInterface $tanggal, ?User $user): array
    {
        $transaksi = Payment::query()->when($user, fn ($q) => $q->terlihatOleh($user))->where('status', 'success')
            ->whereDate('paid_at', $tanggal->toDateString())->get(['transaction_type', 'method', 'channel', 'amount']);

        $metode = $transaksi->groupBy('method')->map(fn ($g) => [
            'masuk' => (float) $g->where('transaction_type', 'payment')->sum('amount'),
            'keluar' => (float) $g->where('transaction_type', 'refund')->sum('amount'),
        ])->map(fn ($m) => [...$m, 'bersih' => $m['masuk'] - $m['keluar']])
            ->sortKeysUsing(fn ($a, $b) => array_search($a, array_keys(Payment::METHODS)) <=> array_search($b, array_keys(Payment::METHODS)))
            ->all();
        $bertanda = fn ($g) => (float) $g->sum(fn (Payment $p) => $p->jumlahBertanda());
        $masuk = (float) $transaksi->where('transaction_type', 'payment')->sum('amount');
        $refund = (float) $transaksi->where('transaction_type', 'refund')->sum('amount');
        // Per kelompok untuk pencocokan: tunai dengan kas, transfer dengan mutasi rekening, QRIS/kartu meja dengan settlement EDC,
        // dan Midtrans online terpisah dari QRIS/kartu di meja
        $kelompok = collect(DetailBayar::KELOMPOK)->map(function ($label, $kunci) use ($transaksi) {
            $g = $transaksi->filter(fn (Payment $p) => DetailBayar::kelompok($p) === $kunci);
            $masuk = (float) $g->where('transaction_type', 'payment')->sum('amount');
            $keluar = (float) $g->where('transaction_type', 'refund')->sum('amount');

            return ['label' => $label, 'masuk' => $masuk, 'keluar' => $keluar, 'bersih' => $masuk - $keluar, 'jumlah' => $g->count(),
                'jumlahMasuk' => $g->where('transaction_type', 'payment')->count()];
        })->all();

        return [
            'tanggal' => $tanggal,
            'metode' => $metode,
            'kelompok' => $kelompok,
            'kanal' => ['online' => $bertanda($transaksi->where('channel', 'online')), 'manual' => $bertanda($transaksi->where('channel', 'manual'))],
            'masuk' => $masuk,
            'refund' => $refund,
            'bersih' => $masuk - $refund,
            'jumlah' => $transaksi->count(),
            'jumlahMasuk' => $transaksi->where('transaction_type', 'payment')->count(),
        ];
    }
}
