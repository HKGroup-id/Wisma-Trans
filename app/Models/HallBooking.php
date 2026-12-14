<?php

namespace App\Models;

use App\Services\Layanan\AulaService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

/**
 * Pemesanan aula. Harga sewa tidak tetap: dirundingkan Manager dengan penyewa. rental_price = harga akhir yang
 * ditetapkan Manager saat menyetujui (0 selama menunggu). Dibayar lewat nota aula sendiri (invoice_id, jadwal bayar
 * AulaService::jadwalBayar) atau ikut tagihan reservasi instansi yang sedang menginap (reservation_id).
 * Perubahan status lewat App\Services\Layanan\AulaService.
 */
class HallBooking extends Model
{
    public const STATUS = [
        'pending' => 'Menunggu persetujuan',
        'confirmed' => 'Terkonfirmasi',
        'completed' => 'Selesai',
        'rejected' => 'Ditolak',
        'cancelled' => 'Dibatalkan',
    ];

    protected $fillable = [
        'booking_code', 'hall_id', 'customer_id', 'reservation_id', 'invoice_id', 'start_at', 'end_at',
        'participant_count', 'rental_price', 'purpose', 'status', 'created_by', 'note',
    ];

    protected function casts(): array
    {
        return ['start_at' => 'datetime', 'end_at' => 'datetime', 'rental_price' => 'decimal:2'];
    }

    public function hall(): BelongsTo
    {
        return $this->belongsTo(Hall::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** Halaman pemesanan untuk penyewa (status dan tombol bayar), tautan bertanda tangan tanpa token di tabel. */
    public function urlPesanan(): string
    {
        return URL::signedRoute('aula.pesanan', ['kode' => $this->booking_code]);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function label(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    /** Harga akhir dari Manager sudah ditetapkan. */
    public function hargaDisepakati(): bool
    {
        return (float) $this->rental_price > 0;
    }

    /**
     * Nama instansi penyewa: instansi pelanggan, instansi nota, catatan "Ditagihkan ke X" (setelah disetujui), atau
     * "Instansi: X" yang ditulis penyewa. Null = perorangan.
     */
    public function namaInstansi(): ?string
    {
        if ($this->reservation_id) {
            return $this->reservation?->institution?->name ?? $this->customer?->institution?->name;
        }

        return $this->customer?->institution?->name
            ?? (preg_match('/^Instansi: (.+)$/m', (string) $this->note, $m) ? trim($m[1]) : null);
    }

    /** Status bayar untuk kartu Terkonfirmasi: reservasi (ikut tagihan reservasi), lunas, uang muka (sudah dibayar sebagian), atau belum. */
    public function statusBayar(): string
    {
        return match (true) {
            $this->reservation_id !== null => 'reservasi',
            $this->invoice?->status === 'paid' => 'lunas',
            (float) $this->invoice?->paid_amount > 0 => 'dp',
            default => 'belum',
        };
    }

    /**
     * Label status untuk staf: Menunggu keputusan, Kedaluwarsa, Menunggu DP, DP dibayar, Menunggu pelunasan (lunas sekaligus),
     * Lunas, Ikut tagihan RSV-…, Selesai, Ditolak, Dibatalkan.
     */
    public function labelStaf(): string
    {
        return match ($this->status) {
            'pending' => AulaService::batasKeputusan($this)->isPast() ? 'Kedaluwarsa' : 'Menunggu keputusan',
            'confirmed' => match (($j = AulaService::jadwalBayar($this))['tahap']) {
                'reservasi' => 'Ikut tagihan '.($this->reservation?->reservation_code ?? 'reservasi'),
                'lunas' => 'Lunas',
                'dp' => 'Menunggu DP',
                default => $j['dibayar'] > 0 ? 'DP dibayar' : 'Menunggu pelunasan',
            },
            'rejected' => $this->alasanAkhir() === AulaService::ALASAN_KEDALUWARSA ? 'Kedaluwarsa' : 'Ditolak',
            default => $this->label(),
        };
    }

    /**
     * Status bayar untuk kartu Terkonfirmasi staf: [teks, nada], misalnya ["Menunggu DP · batas Kam, 17 Des 12.00", 'kuning'],
     * ["DP dibayar · lunasi sebelum Sel, 22 Des 12.00", 'biru'], ["Lunas", 'hijau'], ["Ikut tagihan RSV-0270", 'biru'].
     *
     * @return array{0: string, 1: string}
     */
    public function teksBayarStaf(): array
    {
        $j = AulaService::jadwalBayar($this);
        $w = fn ($t) => $t ? $t->translatedFormat('D, j M').' '.$t->format('H.i') : '';

        return match ($j['tahap']) {
            'reservasi' => ['Ikut tagihan '.($this->reservation?->reservation_code ?? 'reservasi'), 'biru'],
            'lunas' => ['Lunas', 'hijau'],
            'dp' => ['Menunggu DP · batas '.$w($j['batas']), 'kuning'],
            default => $j['dibayar'] > 0
                ? ['DP dibayar · lunasi sebelum '.$w($j['batas']), 'biru']
                : ['Menunggu pelunasan · batas '.$w($j['batas']), 'kuning'],
        };
    }

    /**
     * Label status untuk penyewa: Menunggu konfirmasi Manager, Menunggu uang muka, Menunggu pembayaran (lunas sekaligus),
     * Uang muka diterima, Lunas, Terkonfirmasi (ikut tagihan reservasi), Selesai, Ditolak, Dibatalkan.
     */
    public function labelTamu(): string
    {
        return match ($this->status) {
            'pending' => 'Menunggu konfirmasi Manager',
            'confirmed' => match (($j = AulaService::jadwalBayar($this))['tahap']) {
                'reservasi' => 'Terkonfirmasi',
                'lunas' => 'Lunas',
                'dp' => 'Menunggu uang muka',
                default => $j['dibayar'] > 0 ? 'Uang muka diterima' : 'Menunggu pembayaran',
            },
            default => $this->label(),
        };
    }

    /** Alasan tolak/batal dari catatan ("Ditolak: ..." / "Dibatalkan: ..."), untuk Riwayat. */
    public function alasanAkhir(): ?string
    {
        return preg_match('/^(?:Ditolak|Dibatalkan): (.+)$/m', (string) $this->note, $m) ? trim($m[1]) : null;
    }

    /** Teks jadwal aula (disewa per hari penuh; jam hanya informasi acara). Satu sumber untuk semua tampilan. */
    public function jadwal(): string
    {
        return self::teksJadwal($this->start_at, $this->end_at);
    }

    /** Jumlah hari kalender yang dipakai (DATE(start_at) sampai DATE(end_at)). */
    public function jumlahHari(): int
    {
        return self::hitungHari($this->start_at, $this->end_at);
    }

    public static function hitungHari(CarbonInterface $mulai, CarbonInterface $selesai): int
    {
        return (int) CarbonImmutable::parse($mulai->toDateString())->diffInDays(CarbonImmutable::parse($selesai->toDateString())) + 1;
    }

    /**
     * 1 hari: "Rab, 16 Des 2026 · acara 08.00–16.00".
     * Lebih: "3 hari · Rab 16 – Jum 18 Des 2026 · acara mulai 08.00".
     */
    public static function teksJadwal(CarbonInterface $mulai, CarbonInterface $selesai): string
    {
        $n = self::hitungHari($mulai, $selesai);
        if ($n <= 1) {
            return $mulai->translatedFormat('D, j M Y').' · acara '.$mulai->format('H.i').'–'.$selesai->format('H.i');
        }

        return $n.' hari · '.self::rentangTanggal($mulai, $selesai).' · acara mulai '.$mulai->format('H.i');
    }

    /** "Rab 16 – Jum 18 Des 2026", "Senin 30 Nov – Rab 2 Des 2026", atau lengkap bila beda tahun. */
    public static function rentangTanggal(CarbonInterface $mulai, CarbonInterface $selesai): string
    {
        $akhir = $selesai->translatedFormat('D j M Y');
        if ($mulai->isSameDay($selesai)) {
            return $mulai->translatedFormat('D, j M Y');
        }

        return match (true) {
            $mulai->isSameMonth($selesai) => $mulai->translatedFormat('D j'),
            $mulai->isSameYear($selesai) => $mulai->translatedFormat('D j M'),
            default => $mulai->translatedFormat('D j M Y'),
        }.' – '.$akhir;
    }
}
