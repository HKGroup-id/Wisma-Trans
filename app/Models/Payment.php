<?php

namespace App\Models;

use App\Services\Dashboard\RingkasanDashboard;
use App\Services\Keuangan\PembayaranMidtrans;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    /** Catatan pembayaran online pesanan makanan yang masuk setelah pesanan dibatalkan karena lewat batas bayar. */
    public const CATATAN_BAYAR_TERLAMBAT = 'Dibayar setelah batas waktu; pesanan sudah dibatalkan, dana dikembalikan';

    public const METHODS = [
        'cash' => 'Tunai', 'bank_transfer' => 'Transfer bank', 'qris' => 'QRIS / dompet digital',
        'debit_card' => 'Kartu debit', 'credit_card' => 'Kartu kredit', 'virtual_account' => 'Virtual account',
        'retail_outlet' => 'Gerai ritel',
    ];

    protected $fillable = [
        'payment_code', 'invoice_id', 'billing_statement_id', 'transaction_type', 'payment_purpose', 'amount',
        'method', 'channel', 'status', 'paid_at', 'midtrans_order_id', 'midtrans_transaction_id',
        'gateway_response', 'received_by', 'refund_bank_name', 'refund_account_number', 'refund_account_name', 'note',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        // Pembayaran dicatat (tunai, transfer, atau Midtrans): angka "Bulan ini" di Dashboard dihitung ulang
        static::saved(fn () => RingkasanDashboard::lupakanBulan());
    }

    public const TUJUAN = [
        'down_payment' => 'Uang muka', 'settlement' => 'Pelunasan', 'service' => 'Layanan', 'hall' => 'Aula', 'other' => 'Lainnya',
    ];

    /** Status pengembalian dana yang tidak dilanjutkan (refund expired lewat PembayaranService::hanguskanRefund). */
    public const TIDAK_DIKEMBALIKAN = 'Dana tidak dikembalikan';

    public const STATUS = [
        'pending' => 'Menunggu', 'success' => 'Berhasil', 'failed' => 'Gagal', 'expired' => 'Kedaluwarsa',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function billingStatement(): BelongsTo
    {
        return $this->belongsTo(BillingStatement::class);
    }

    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** Pembayaran yang boleh dilihat: Manager dan FO semua; F&B hanya pembayaran nota yang boleh ia lihat. */
    public function scopeTerlihatOleh(Builder $q, User $user): void
    {
        if (! $user->hasRole('manager', 'front_office')) {
            $q->whereHas('invoice', fn ($n) => $n->terlihatOleh($user));
        }
    }

    /**
     * Nama metode untuk tampilan (Keuangan, nota, riwayat, email/WA): pembayaran online memakai nama di
     * PembayaranMidtrans::METODE ("BSI Virtual Account", "Kartu debit") dari pilihan tamu, atau dari payment_type Midtrans
     * untuk pembayaran lama (termasuk "Semua metode Midtrans"); metode yang sudah tidak ditawarkan memakai LABEL_LAMA.
     * Pembayaran di kasir memakai METHODS.
     */
    public function labelMetode(): string
    {
        $g = json_decode((string) $this->gateway_response, true);
        $g = is_array($g) ? $g : [];
        $pilihan = $g['pilihan'] ?? null;
        $dikenal = fn ($k) => $k !== null && (isset(PembayaranMidtrans::METODE[$k]) || isset(PembayaranMidtrans::LABEL_LAMA[$k]));
        $kunci = $dikenal($pilihan) ? $pilihan : PembayaranMidtrans::kunciDariStatus($g);
        if ($kunci !== null) {
            return PembayaranMidtrans::nama($kunci);
        }

        return self::METHODS[$this->method] ?? (string) $this->method;
    }

    /**
     * Label status untuk lencana: refund pending "Menunggu dikembalikan", refund yang tidak dilanjutkan "Dana tidak
     * dikembalikan" (catatan lama "Tidak diambil" ikut dikenali); selain itu STATUS.
     */
    public function labelStatus(): string
    {
        if ($this->transaction_type === 'refund' && $this->status === 'pending') {
            return 'Menunggu dikembalikan';
        }
        $note = (string) $this->note;
        if ($this->transaction_type === 'refund' && $this->status === 'expired'
            && (str_contains($note, '· '.self::TIDAK_DIKEMBALIKAN.',') || str_contains($note, '· Tidak diambil,'))) {
            return self::TIDAK_DIKEMBALIKAN;
        }

        return self::STATUS[$this->status] ?? (string) $this->status;
    }

    /** Jumlah bertanda: refund negatif. */
    public function jumlahBertanda(): float
    {
        return $this->transaction_type === 'refund' ? -(float) $this->amount : (float) $this->amount;
    }

    /** Kode pembayaran asal dari catatan refund ("· asal PAY-0012"). */
    public function kodeAsal(): ?string
    {
        return preg_match('/asal (PAY-\d+)/', (string) $this->note, $m) ? $m[1] : null;
    }
}
