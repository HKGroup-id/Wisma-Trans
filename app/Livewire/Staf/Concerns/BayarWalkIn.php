<?php

namespace App\Livewire\Staf\Concerns;

use App\Models\Payment;
use App\Models\Reservation;
use App\Services\Keuangan\PembayaranService;
use App\Services\Reservasi\FolioService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Pelunasan biaya kamar walk-in perorangan sebelum check-in (Reservation::wajibLunasSebelumCheckIn), dipakai Reservasi
 * Langsung dan halaman Check-in. Memakai isian dan pencatatan yang sama dengan Proses Check-out: IsianBayar
 * (tunai dengan kembalian, kartu debit/kredit, transfer bank) dan PembayaranService::catatManual, ditambah QRIS meja
 * Midtrans (QrisMeja). Selalu melunasi seluruh sisa nota menginap utama.
 */
trait BayarWalkIn
{
    use IsianBayar, QrisMeja;

    /** Metode yang ditawarkan; 'qris_meja' = QRIS Midtrans di meja (dipantau, bukan dicatat manual). */
    public static function metodeWalkIn(): array
    {
        return ['cash' => PembayaranService::METODE['cash'], 'debit_card' => PembayaranService::METODE['debit_card'],
            'credit_card' => PembayaranService::METODE['credit_card'], 'bank_transfer' => PembayaranService::METODE['bank_transfer'], 'qris_meja' => 'QRIS meja'];
    }

    /** Periksa isian metode manual terhadap $sisa (galat isian muncul di formulir); [nominal, catatan]. */
    protected function periksaBayarWalkIn(float $sisa, string $konteks): array
    {
        return $this->periksaIsianBayar($sisa, $konteks, array_diff_key(self::metodeWalkIn(), ['qris_meja' => 1]));
    }

    /**
     * Catat pelunasan biaya kamar dengan metode manual yang dipilih (bukan QRIS meja). Null bila sudah lunas.
     *
     * @throws ValidationException isian tidak lengkap atau pencatatan ditolak
     */
    protected function catatBayarWalkIn(Reservation $r): ?Payment
    {
        $folio = app(FolioService::class);
        $sisa = $folio->belumLunasCheckIn($r);
        if ($sisa <= 0) {
            return null;
        }
        [$jumlah, $catatan] = $this->periksaBayarWalkIn($sisa, 'Biaya kamar walk-in '.$r->reservation_code);

        return app(PembayaranService::class)->catatManual($folio->notaMenginap($r), $jumlah, $this->metode, 'settlement', Auth::user(), $catatan);
    }

    /** QRIS meja senilai sisa biaya kamar; benar bila QR tampil. */
    protected function mulaiQrisWalkIn(Reservation $r): bool
    {
        $folio = app(FolioService::class);

        return ($nota = $folio->notaMenginap($r)) ? $this->tampilkanQris($nota, (int) $folio->belumLunasCheckIn($r)) : false;
    }
}
