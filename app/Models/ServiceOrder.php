<?php

namespace App\Models;

use App\Contracts\BayarOnline;
use App\Services\Layanan\JadwalResto;
use App\Services\Layanan\LaundryService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Pesanan layanan (makanan, laundry). Tamu luar memesan makanan lewat halaman Resto.
 *
 * Tambahan pemesanan kamar (Extra bed, Sarapan tambahan) juga disimpan di sini sebagai layanan berdurasi:
 * service_start_date/service_end_date terisi dan ditagihkan lewat nota menginap (App\Services\Reservasi\TambahanKamar).
 * Pesanan seperti itu bukan pesanan dapur atau laundry, jadi disaring keluar dari semua kueri lewat lingkup global
 * LINGKUP_LAYANAN; ambil dengan ServiceOrder::tambahanKamar().
 */
class ServiceOrder extends Model implements BayarOnline
{
    public const SERVING = ['take_away' => 'Ambil di tempat', 'dine_in' => 'Makan di tempat', 'room_service' => 'Antar ke kamar'];

    /** Nama lingkup global yang menyembunyikan tambahan pemesanan kamar. */
    public const LINGKUP_LAYANAN = 'layanan_harian';

    protected $fillable = [
        'order_code', 'access_token', 'order_type', 'customer_id', 'reservation_room_id', 'service_start_date', 'service_end_date',
        'serving_type', 'invoice_id', 'payment_mode', 'order_date', 'status', 'created_by', 'note',
    ];

    protected function casts(): array
    {
        return ['order_date' => 'datetime', 'service_start_date' => 'date', 'service_end_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope(self::LINGKUP_LAYANAN, fn (Builder $q) => $q->whereNull($q->qualifyColumn('service_start_date')));
    }

    /** Tambahan pemesanan kamar (layanan berdurasi), yang disembunyikan lingkup global. */
    public static function tambahanKamar(): Builder
    {
        return static::withoutGlobalScope(self::LINGKUP_LAYANAN)->whereNotNull('service_start_date');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceOrderItem::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** Kamar dan periode menginap yang dipesankan; kosong untuk tamu luar. */
    public function reservationRoom(): BelongsTo
    {
        return $this->belongsTo(ReservationRoom::class);
    }

    /** Kode untuk URL: ORD/2026/10/0011 menjadi ORD-2026-10-0011. */
    public function kodeUrl(): string
    {
        return str_replace('/', '-', $this->order_code);
    }

    public static function dariKodeUrl(string $kode): ?self
    {
        return static::where('order_code', str_replace('-', '/', $kode))->first();
    }

    public function sudahDibayar(): bool
    {
        return $this->invoice?->status === 'paid';
    }

    /**
     * Tenggang sebelum pesanan yang lewat batas bayar dibatalkan: notifikasi Midtrans untuk pembayaran tepat sebelum
     * batas bisa datang sedikit terlambat. Midtrans sendiri menolak pembayaran setelah batas (custom_expiry).
     */
    public const MENIT_TENGGANG_BATAL = 2;

    /**
     * Batas waktu bayar online. Makanan: JadwalResto::batasBayar (15 menit untuk pesan sekarang; pesan nanti paling
     * lama 60 menit dan paling lambat 30 menit sebelum jam siap). Laundry: tagihan baru ada setelah ditimbang,
     * jadi dihitung 24 jam dari nota dibuat (lewat dari itu tetap bisa dibayar tunai/QRIS di resepsionis).
     */
    public function batasBayar(): Carbon
    {
        if ($this->jenisLayanan() === 'laundry') {
            return ($this->invoice?->created_at ?? $this->order_date)->copy()->addDay();
        }

        return Carbon::instance(JadwalResto::batasBayar($this->created_at ?? $this->order_date, $this->order_date));
    }

    /**
     * Pesanan online yang tidak dibayar melewati batas waktu dibatalkan, walau tamu belum sempat memilih metode bayar.
     * Pesanan tamu menginap yang ditagihkan ke kamar tidak punya batas bayar. Laundry tidak dibatalkan:
     * tagihannya dibuat setelah ditimbang dan bisa dibayar tunai saat cucian diambil.
     */
    public function batalkanBilaKedaluwarsa(): self
    {
        if ($this->created_by === null && $this->payment_mode === 'pay_now' && $this->jenisLayanan() !== 'laundry'
            && $this->status === 'pending' && ! $this->sudahDibayar() && $this->batasBayar()->addMinutes(self::MENIT_TENGGANG_BATAL)->isPast()) {
            $this->update(['status' => 'cancelled']);
            $this->invoice?->update(['status' => 'cancelled']);
        }

        return $this;
    }

    /**
     * Dibatalkan sistem karena lewat batas bayar (bukan oleh staf atau tamu): pesanan online bayar sekarang yang batal
     * sekitar atau setelah batas bayar (notifikasi expire Midtrans bisa datang sampai 1 menit sebelum batas, karena masa
     * berlaku transaksi dibulatkan ke bawah). Staf hanya bisa membatalkan sebelum batas; sesudahnya pesanan sudah batal otomatis.
     */
    public function batalKedaluwarsa(): bool
    {
        return $this->status === 'cancelled' && $this->created_by === null && $this->payment_mode === 'pay_now'
            && $this->jenisLayanan() !== 'laundry' && JadwalResto::waktuBatalTamu($this) === null && $this->updated_at !== null
            && $this->updated_at->gte($this->batasBayar()->subMinutes(2));
    }

    /** Pembayaran online yang masuk setelah pesanan dibatalkan karena lewat batas bayar (dana dikembalikan). */
    public function bayarTerlambat(): ?Payment
    {
        return $this->invoice_id ? Payment::where('invoice_id', $this->invoice_id)->where('transaction_type', 'payment')
            ->where('status', 'success')->where('note', Payment::CATATAN_BAYAR_TERLAMBAT)->latest('id')->first() : null;
    }

    /**
     * Keadaan pesanan untuk tamu: [kunci, label]. Kunci dipakai penyaring di halaman Pesanan saya.
     *
     * @return array{0: string, 1: string}
     */
    public function keadaanTamu(): array
    {
        $laundry = $this->jenisLayanan() === 'laundry';
        if ($laundry) {
            return match (true) {
                $this->status === 'cancelled' => ['batal', 'Dibatalkan'],
                $this->status === 'pending' => ['diproses', $this->order_type === 'in_house' ? 'Menunggu dijemput' : 'Menunggu ditimbang'],
                $this->payment_mode === 'pay_now' && ! $this->sudahDibayar() && $this->status !== 'delivered' => ['belum-bayar', 'Menunggu pembayaran'],
                $this->status === 'in_progress' => ['diproses', 'Sedang dicuci'],
                $this->status === 'ready' => ['diproses', $this->order_type === 'in_house' ? 'Siap diantar' : 'Siap diambil'],
                default => ['selesai', 'Selesai'],
            };
        }

        return match (true) {
            $this->status === 'cancelled' => ['batal', 'Dibatalkan'],
            $this->payment_mode === 'pay_now' && ! $this->sudahDibayar() => ['belum-bayar', 'Menunggu pembayaran'],
            $this->status === 'delivered' => ['selesai', 'Selesai'],
            $this->status === 'ready' => ['diproses', $this->serving_type === 'take_away' ? 'Siap diambil' : 'Siap disajikan'],
            $this->status === 'in_progress' => ['diproses', 'Sedang disiapkan'],
            // Pesan nanti: "Terjadwal" selama waktunya belum tiba dan dapur belum mulai (terjadwalBelumMulai)
            $this->terjadwalBelumMulai() => ['diproses', 'Terjadwal'],
            default => ['diproses', $this->payment_mode === 'pay_now' ? 'Dibayar, menunggu dapur' : 'Menunggu dapur'],
        };
    }

    /**
     * Pesanan makanan terjadwal (pesan nanti, JadwalResto::terjadwal) yang waktu layanannya masih di depan dan belum
     * dimulai dapur (status pending). Dipakai lencana "Terjadwal", langkah status, dan teks jadwal supaya sama di semua halaman.
     */
    public function terjadwalBelumMulai(?CarbonInterface $kini = null): bool
    {
        return $this->status === 'pending' && JadwalResto::terjadwal($this) && $this->order_date->gt($kini ?? now());
    }

    /** "Dijadwalkan Kam, 12 Nov · 15.30 WITA. Dapur mulai menyiapkan menjelang waktunya." */
    public function teksJadwalTamu(): string
    {
        return 'Dijadwalkan '.$this->order_date->translatedFormat('D, j M').' · '.$this->order_date->format('H.i').' WITA. Dapur mulai menyiapkan menjelang waktunya.';
    }

    /**
     * Judul pesanan untuk tamu (daftar dan kartu pesanan): makanan = cara layanan + tujuan ("Antar ke Kamar 106",
     * "Makan di tempat · Meja 5", "Ambil di resto"); laundry = "Laundry kiloan · 3,5 kg" atau "· menunggu ditimbang".
     * $ringkas: bentuk pendek untuk daftar ("Antar ke kamar · 4 item").
     */
    public function judulTamu(bool $ringkas = false): string
    {
        if ($this->jenisLayanan() === 'laundry') {
            if ($this->status === 'pending') {
                return 'Laundry kiloan · menunggu ditimbang';
            }
            // Berat hasil timbang dari catatan butir ("Berat 3,5 kg"); tanpa catatan: jumlah yang ditagih
            $butir = $this->items->first();
            $berat = preg_match('/Berat ([\d.,]+ kg)/u', (string) $butir?->note, $m) ? $m[1] : ($butir ? LaundryService::kg((float) $butir->quantity) : null);

            return 'Laundry kiloan'.($berat ? ' · '.$berat : '');
        }
        $nomor = $this->reservationRoom?->room?->room_number;
        $meja = $this->serving_type === 'dine_in' ? $this->nomorMeja() : null;
        $cara = match ($this->serving_type) {
            'take_away' => 'Ambil di resto',
            'dine_in' => self::SERVING['dine_in'].($meja && ! $ringkas ? ' · Meja '.$meja : ''),
            default => ! $ringkas && $nomor ? 'Antar ke Kamar '.$nomor : self::SERVING['room_service'],
        };

        return $ringkas ? $cara.' · '.$this->jumlahPorsi().' item' : $cara;
    }

    /** Jumlah porsi pesanan (jumlah quantity, bukan jumlah baris menu). */
    public function jumlahPorsi(): int
    {
        return (int) round((float) $this->items->sum('quantity'));
    }

    /** Panjang maksimal nomor meja (makan di tempat). */
    public const MAKS_MEJA = 10;

    /**
     * Nomor meja makan di tempat, disimpan di awal catatan pesanan ("Meja 5 · tanpa sambal" atau "Meja 5") karena tidak
     * ada kolom tersendiri. Null bila catatan tidak diawali nomor meja.
     */
    public function nomorMeja(): ?string
    {
        return self::bacaMeja($this->note);
    }

    public static function bacaMeja(?string $catatan): ?string
    {
        return preg_match('/^Meja ([^·\r\n]{1,'.self::MAKS_MEJA.'}?)\s*(?:·|\r?\n|$)/u', (string) $catatan, $m) && trim($m[1]) !== '' ? trim($m[1]) : null;
    }

    /** Catatan pesanan tanpa awalan nomor meja, untuk tampilan dan tiket dapur. */
    public function catatanTanpaMeja(): ?string
    {
        $sisa = trim((string) preg_replace('/^Meja [^·\r\n]{1,'.self::MAKS_MEJA.'}?\s*(?:·\s*|(?=\r?\n)|$)/u', '', (string) $this->note));

        return $sisa !== '' ? $sisa : null;
    }

    /** Gabungkan nomor meja (hanya makan di tempat) dan catatan tamu menjadi isi kolom note: "Meja 5 · catatan". */
    public static function catatanDenganMeja(?string $meja, ?string $catatan, string $penyajian): ?string
    {
        $meja = trim(preg_replace('/[\s·]+/u', ' ', (string) $meja));
        $meja = $penyajian === 'dine_in' && $meja !== '' ? mb_substr($meja, 0, self::MAKS_MEJA) : null;
        $catatan = trim((string) $catatan) ?: null;
        $isi = $meja ? 'Meja '.$meja.($catatan ? ' · '.$catatan : '') : $catatan;

        return $isi !== null ? mb_substr($isi, 0, 255) : null;
    }

    /** laundry bila ada layanan laundry di pesanan, selain itu makanan. */
    public function jenisLayanan(): string
    {
        return $this->items->contains(fn ($i) => $i->service?->category === 'laundry') ? 'laundry' : 'makanan';
    }

    /** Alamat status pesanan yang dibagikan kepada tamu (berisi token akses). */
    public function urlStatus(): string
    {
        return route($this->jenisLayanan() === 'laundry' ? 'laundry.status' : 'pesanan.status', ['kode' => $this->kodeUrl(), 't' => $this->access_token]);
    }

    /* ---------------- Pembayaran online lewat Midtrans ---------------- */

    public function kunciBayar(): string
    {
        return (string) $this->access_token;
    }

    /** ORD/2026/09/0132 menjadi WT-ORD202609-0132. */
    public function awalanMidtrans(): string
    {
        return 'WT-'.str_replace('/', '', substr($this->order_code, 0, 11)).'-'.substr($this->order_code, -4);
    }

    public function jumlahBayar(): int
    {
        return (int) round((float) $this->invoice?->total_amount);
    }

    public function rincianBayar(): array
    {
        // Midtrans hanya menerima jumlah bulat; berat laundry (misalnya 3,5 kg) dikirim sebagai satu baris senilai subtotal
        return $this->loadMissing('items.service')->items->map(fn ($i) => fmod((float) $i->quantity, 1.0) == 0.0 ? [
            'id' => $i->service->code,
            'price' => (int) $i->unit_price,
            'quantity' => (int) $i->quantity,
            'name' => Str::limit($i->service->name, 50, ''),
        ] : [
            'id' => $i->service->code,
            'price' => (int) round((float) $i->subtotal),
            'quantity' => 1,
            'name' => Str::limit($i->service->name.' '.rtrim(rtrim(number_format((float) $i->quantity, 2, ',', ''), '0'), ',').' '.$i->service->unit, 50, ''),
        ])->values()->all();
    }

    public function keteranganBayar(): string
    {
        return ($this->jenisLayanan() === 'laundry' ? 'Laundry ' : 'Pesanan ').$this->order_code;
    }

    public function pembayar(): ?Customer
    {
        return $this->customer;
    }

    public function notaBayar(): ?Invoice
    {
        return $this->invoice;
    }

    public static function tokenBaru(): string
    {
        return Str::random(40);
    }
}
