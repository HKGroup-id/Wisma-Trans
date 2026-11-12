<?php

namespace App\Services\Keuangan;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Notifikasi\NotifikasiManager;
use App\Support\Nomor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pengembalian uang muka reservasi (pembatalan, atau total turun di bawah yang sudah dibayar saat Ubah reservasi).
 *
 * - Metode yang didukung Midtrans (PembayaranMidtrans::BISA_REFUND): langsung Transaction::refund; berhasil dicatat
 *   sebagai refund success. Gagal: masuk antrean Keuangan › Pembayaran bertanda CATATAN_GAGAL (tombol "Coba refund lagi").
 * - Metode lain (virtual account, gerai, tunai): masuk antrean; tamu mengisi rekening tujuan di halaman reservasinya,
 *   lalu staf menandai sudah ditransfer.
 *
 * Rekening tujuan disimpan di kolom note refund yang menunggu ("Rekening tujuan: BCA 1234567890 a.n. Rizky · …");
 * halaman tamu dan daftar staf hanya menampilkan 4 angka terakhir.
 */
class PengembalianDana
{
    public const CATATAN_GAGAL = 'Refund otomatis Midtrans gagal';

    public const CATATAN_OTOMATIS = 'refund otomatis Midtrans';

    private const AWALAN_REKENING = 'Rekening tujuan: ';

    private const POLA_REKENING = '/^Rekening tujuan: (.+?) (\d{6,20}) a\.n\. (.+?)(?: · |$)/u';

    /** Pilihan bank di formulir rekening tujuan. */
    public const BANK = ['BCA', 'BNI', 'BRI', 'Mandiri', 'BSI', 'CIMB Niaga', 'Permata', 'Danamon', 'BTN', 'OCBC', 'Maybank', 'Bank Jago', 'SeaBank', 'Bank Sulselbar'];

    /** Nama lengkap bank di daftar pilihan (ikut dicari: "rakyat" menemukan BRI). */
    private const NAMA_BANK = [
        'BCA' => 'Bank Central Asia', 'BNI' => 'Bank Negara Indonesia', 'BRI' => 'Bank Rakyat Indonesia', 'Mandiri' => 'Bank Mandiri',
        'BSI' => 'Bank Syariah Indonesia', 'CIMB Niaga' => 'Bank CIMB Niaga', 'Permata' => 'Bank Permata', 'Danamon' => 'Bank Danamon',
        'BTN' => 'Bank Tabungan Negara', 'OCBC' => 'Bank OCBC NISP', 'Maybank' => 'Maybank Indonesia', 'Bank Jago' => 'Bank digital Jago',
        'SeaBank' => 'SeaBank Indonesia', 'Bank Sulselbar' => 'BPD Sulawesi Selatan dan Barat',
    ];

    /**
     * Logo bank di public/ds/img/bayar: logo metode bayar untuk bank yang sama, dan bank_*.svg|png untuk bank lainnya
     * (dari Wikimedia Commons). Bank tanpa logo memakai inisial.
     */
    private const LOGO_BANK = [
        'BCA' => 'bca_va', 'BNI' => 'bni_va', 'BRI' => 'bri_va', 'Mandiri' => 'echannel', 'BSI' => 'bsi_va',
        'CIMB Niaga' => 'cimb_va', 'Permata' => 'permata_va', 'Danamon' => 'danamon_va',
        'BTN' => 'bank_btn', 'OCBC' => 'bank_ocbc', 'Maybank' => 'bank_maybank', 'Bank Jago' => 'bank_jago',
        'SeaBank' => 'bank_seabank', 'Bank Sulselbar' => 'bank_sulselbar',
    ];

    /**
     * Daftar bank untuk komponen x-tamu.pilih-bank.
     *
     * @return list<array{kode: string, nama: string, logo: ?string, inisial: string}>
     */
    public static function daftarBank(): array
    {
        return array_map(fn ($b) => [
            'kode' => $b,
            'nama' => self::NAMA_BANK[$b],
            'logo' => isset(self::LOGO_BANK[$b]) ? PembayaranMidtrans::logo(self::LOGO_BANK[$b]) : null,
            'inisial' => mb_strtoupper(mb_substr(str_replace('Bank ', '', $b), 0, 2)),
        ], self::BANK);
    }

    public function __construct(private PembayaranMidtrans $midtrans, private PembayaranService $pembayaran, private NotaService $nota) {}

    /**
     * Kembalikan $jumlah dari nota: otomatis lewat Midtrans bila metode $asal mendukung, selain itu (atau bila Midtrans
     * menolak) masuk antrean. Dipanggil setelah transaksi basis data selesai (DB::afterCommit), jadi pratinjau yang
     * dibatalkan (rollback) tidak pernah memicu refund sungguhan.
     */
    public function kembalikan(Invoice $nota, float $jumlah, string $alasan, ?Payment $asal, string $alasanMidtrans): Payment
    {
        if ($asal && $this->midtrans->bisaRefundOtomatis($asal, $jumlah)) {
            try {
                $hasil = $this->midtrans->refund($asal, $jumlah, $alasanMidtrans);

                return $this->catatBerhasil($nota, $jumlah, $alasan, $asal, $hasil);
            } catch (Throwable $e) {
                Log::warning('Refund otomatis Midtrans gagal', ['nota' => $nota->invoice_number, 'order_id' => $asal->midtrans_order_id, 'pesan' => $e->getMessage()]);

                return $this->pembayaran->ajukanRefund($nota, $jumlah, $alasan.' · '.self::CATATAN_GAGAL, $asal);
            }
        }

        return $this->pembayaran->ajukanRefund($nota, $jumlah, $alasan, $asal);
    }

    /** Refund berhasil di Midtrans: baris refund success dengan metode yang sama, paid_amount nota berkurang. */
    private function catatBerhasil(Invoice $nota, float $jumlah, string $alasan, Payment $asal, array $hasil): Payment
    {
        return DB::transaction(function () use ($nota, $jumlah, $alasan, $asal, $hasil) {
            $refund = Payment::create([
                'payment_code' => Nomor::pembayaran(),
                'invoice_id' => $nota->id,
                'transaction_type' => 'refund',
                'payment_purpose' => $asal->payment_purpose,
                'amount' => round($jumlah),
                'method' => $asal->method,
                'channel' => 'online',
                'status' => 'success',
                'paid_at' => now(),
                // midtrans_order_id unik per baris, jadi order_id asal disimpan di sini (label metode mengikuti pembayaran asal)
                'gateway_response' => json_encode(self::jejakAsal($asal) + ['order_id' => $asal->midtrans_order_id, 'refund' => $hasil]),
                'note' => mb_substr($alasan.' · asal '.$asal->payment_code.' · '.self::CATATAN_OTOMATIS, 0, 255),
            ]);
            $this->kurangiDibayar($nota, $jumlah);

            return $refund;
        });
    }

    /** Kunci gateway_response pembayaran asal yang menentukan label metode (Payment::labelMetode). */
    private static function jejakAsal(Payment $asal): array
    {
        $g = json_decode((string) $asal->gateway_response, true) ?: [];

        return array_intersect_key($g, array_flip(['payment_type', 'pilihan', 'card_type', 'store', 'va_numbers']));
    }

    private function kurangiDibayar(Invoice $nota, float $jumlah): void
    {
        $nota = Invoice::whereKey($nota->id)->lockForUpdate()->first();
        $nota->paid_amount = max(0, (float) $nota->paid_amount - $jumlah);
        $this->nota->hitungUlang($nota);
    }

    /** Refund otomatis yang gagal: bisa dicoba ulang dari antrean Keuangan. */
    public static function gagalOtomatis(Payment $refund): bool
    {
        return $refund->status === 'pending' && str_contains((string) $refund->note, self::CATATAN_GAGAL);
    }

    /** Hasil refund otomatis Midtrans (berhasil langsung atau setelah dicoba ulang). */
    public static function otomatis(Payment $refund): bool
    {
        return $refund->status === 'success' && str_contains((string) $refund->note, self::CATATAN_OTOMATIS);
    }

    /** "Coba refund lagi" dari antrean Keuangan: refund pending yang gagal otomatis dikirim ulang ke Midtrans. */
    public function cobaLagi(Payment $pending, User $oleh): Payment
    {
        $asal = $pending->kodeAsal() ? Payment::where('payment_code', $pending->kodeAsal())->first() : null;
        if (! self::gagalOtomatis($pending) || ! $asal || ! $this->midtrans->bisaRefundOtomatis($asal, (float) $pending->amount)) {
            throw ValidationException::withMessages(['refund' => 'Pengembalian ini tidak bisa dikirim lewat Midtrans. Tandai sudah ditransfer setelah dana dikirim manual.']);
        }
        try {
            $hasil = $this->midtrans->refund($asal, (float) $pending->amount, 'Pengembalian dana '.$pending->invoice?->invoice_number);
        } catch (Throwable $e) {
            Log::warning('Refund Midtrans gagal lagi', ['refund' => $pending->payment_code, 'pesan' => $e->getMessage()]);
            throw ValidationException::withMessages(['refund' => 'Midtrans menolak pengembalian ini lagi. Coba beberapa saat lagi atau tandai sudah ditransfer setelah dana dikirim manual.']);
        }

        return DB::transaction(function () use ($pending, $asal, $hasil, $oleh) {
            $refund = Payment::whereKey($pending->id)->lockForUpdate()->first();
            if ($refund->status !== 'pending') {
                throw ValidationException::withMessages(['refund' => 'Pengembalian dana ini sudah diproses.']);
            }
            $refund->update([
                'status' => 'success',
                'method' => $asal->method,
                'channel' => 'online',
                'paid_at' => now(),
                'received_by' => $oleh->id,
                'gateway_response' => json_encode(self::jejakAsal($asal) + ['order_id' => $asal->midtrans_order_id, 'refund' => $hasil]),
                'note' => mb_substr(str_replace(self::CATATAN_GAGAL, self::CATATAN_OTOMATIS.' (dicoba ulang)', (string) $refund->note), 0, 255),
            ]);
            $this->kurangiDibayar($refund->invoice, (float) $refund->amount);

            return $refund;
        });
    }

    /**
     * Rekening tujuan yang dicatat tamu di refund ini: [bank, nomor, nama, samar], atau null.
     *
     * @return array{bank: string, nomor: string, nama: string, samar: string}|null
     */
    public static function rekening(Payment $refund): ?array
    {
        if (! preg_match(self::POLA_REKENING, (string) $refund->note, $m)) {
            return null;
        }

        return ['bank' => $m[1], 'nomor' => $m[2], 'nama' => $m[3], 'samar' => self::samarkan($m[2])];
    }

    public static function samarkan(string $nomor): string
    {
        return '****'.substr($nomor, -4);
    }

    /** Catatan refund untuk daftar staf: nomor rekening disamarkan (detail lengkap hanya di dialog). */
    public static function catatanSamar(Payment $refund): string
    {
        $r = self::rekening($refund);

        return $r ? str_replace($r['nomor'], $r['samar'], (string) $refund->note) : (string) $refund->note;
    }

    /** Refund menunggu milik reservasi yang menanti rekening tujuan dari tamu (bukan refund otomatis yang gagal). */
    public static function menungguRekening(Reservation $r): ?Payment
    {
        return Payment::whereIn('invoice_id', $r->invoices()->select('id'))->where('transaction_type', 'refund')->where('status', 'pending')
            ->orderBy('id')->get()->first(fn (Payment $p) => ! self::gagalOtomatis($p));
    }

    /** Simpan (atau ganti) rekening tujuan di catatan refund, lalu beri tahu Manager dan Front Office. */
    public function simpanRekening(Reservation $r, string $bank, string $nomor, string $nama): Payment
    {
        $refund = DB::transaction(function () use ($r, $bank, $nomor, $nama) {
            $id = self::menungguRekening($r)?->id;
            $refund = $id ? Payment::whereKey($id)->lockForUpdate()->first() : null;
            if (! $refund || $refund->status !== 'pending') {
                throw ValidationException::withMessages(['rekening' => 'Pengembalian dana ini sudah diproses.']);
            }
            $lain = trim((string) preg_replace(self::POLA_REKENING, '', (string) $refund->note));
            $baris = self::AWALAN_REKENING.$bank.' '.$nomor.' a.n. '.str_replace('·', '', $nama);
            $refund->update(['note' => mb_substr($baris.($lain !== '' ? ' · '.$lain : ''), 0, 255)]);

            return $refund;
        });
        app(NotifikasiManager::class)->pengembalianSiap($r, $refund);

        return $refund;
    }

    /**
     * Status pengembalian dana sebuah reservasi untuk halaman tamu, dari refund terakhir (menunggu didahulukan).
     *
     * @return array{jumlah: float, status: string, tanggal: ?string, metode: ?string, otomatis: bool, rekening: ?array}|null
     *                                                                                                                        status: rekening (menunggu data rekening), proses (menunggu transfer atau refund otomatis gagal), selesai
     */
    public static function status(Reservation $r): ?array
    {
        $refund = Payment::whereIn('invoice_id', $r->invoices()->select('id'))->where('transaction_type', 'refund')->whereIn('status', ['pending', 'success'])
            ->orderByRaw("status = 'pending' desc")->orderByDesc('id')->first();
        if (! $refund) {
            return null;
        }
        $rekening = self::rekening($refund);

        return [
            'jumlah' => (float) $refund->amount,
            'status' => match (true) {
                $refund->status === 'success' => 'selesai',
                self::gagalOtomatis($refund) || $rekening !== null => 'proses',
                default => 'rekening',
            },
            'tanggal' => $refund->paid_at?->translatedFormat('j M Y'),
            'metode' => $refund->labelMetode(),
            'otomatis' => self::otomatis($refund),
            'rekening' => $rekening,
            'tujuan' => $refund->status === 'success' && ! self::otomatis($refund) ? self::tujuan($refund, $rekening) : null,
        ];
    }

    /** Tujuan transfer manual yang tersamar: "BCA ****4321 a.n. Rizky", atau metode + 4 angka terakhir dari catatan staf. */
    private static function tujuan(Payment $refund, ?array $rekening): string
    {
        if ($rekening) {
            return "{$rekening['bank']} {$rekening['samar']} a.n. {$rekening['nama']}";
        }
        // Kode pembayaran asal ("asal PAY-0012") bukan nomor rekening
        $catatan = (string) preg_replace('/asal PAY-\d+/', '', (string) $refund->note);
        preg_match_all('/\d{6,}/', str_replace([' ', '-', '.'], '', $catatan), $m);
        $nomor = end($m[0]) ?: null;

        return $refund->labelMetode().($nomor ? ' ••••'.substr($nomor, -4) : '');
    }
}
