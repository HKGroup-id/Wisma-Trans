<?php

namespace App\Services\Layanan;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ReservationRoom;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Support\Nomor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Laundry kiloan. Alur: diterima (menunggu ditimbang) → ditimbang dan dicuci (in_progress) → siap (ready) → diserahkan (delivered).
 *  - Tamu menginap: dijemput dari kamar dan diantar kembali; ditagihkan ke kamar atau dibayar sekarang.
 *  - Tamu luar: cucian diantar ke resepsionis dan diambil di sana; dibayar setelah ditimbang (online atau tunai).
 * Berat baru diketahui saat ditimbang, jadi nota bayar-sekarang dibuat pada tahap itu. Pesanan bayar-sekarang baru
 * dikerjakan setelah lunas (status tetap in_progress, tampil "Menunggu pembayaran"; siap() menolak), perkiraan selesai
 * 24 jam sejak lunas; tagihan kamar 24 jam sejak ditimbang.
 */
class LaundryService
{
    /** Berat minimal yang ditagihkan, sesuai keterangan layanan "minimal 2 kg". */
    public const MIN_KG = 2;

    /** Batas perkiraan berat yang boleh diisi tamu di formulir pesan laundry. */
    public const MAKS_PERKIRAAN_KG = 50;

    /** Pesanan tamu luar yang cucian belum diantar selama ini (jam sejak dipesan) dibatalkan otomatis. */
    public const JAM_BATAL_TIDAK_DIANTAR = 24;

    public const ALASAN_TIDAK_DIANTAR = 'Cucian tidak diantar dalam 24 jam';

    /** Pengingat ambil ke tamu luar, sekali, pada hari ke-N setelah cucian ditandai siap. */
    public const HARI_INGATKAN_AMBIL = 3;

    /** Lama pengerjaan: perkiraan selesai dan tanda "Lewat 24 jam" di halaman staf. */
    public const JAM_PENGERJAAN = 24;

    public const TEKS_BELUM_DIBAYAR = 'Tagihan laundry belum dibayar. Cucian dikerjakan setelah dibayar.';

    public function __construct(private NotaService $nota) {}

    /** Bayar sekarang, sudah ditimbang, tetapi belum lunas: cucian belum dikerjakan ("Menunggu pembayaran"). */
    public static function menungguBayar(ServiceOrder $o): bool
    {
        return $o->payment_mode === 'pay_now' && $o->status === 'in_progress' && $o->invoice_id !== null && ! $o->sudahDibayar();
    }

    /**
     * Waktu cucian mulai dikerjakan: bayar sekarang = waktu lunas (paid_at pembayaran terakhir yang berhasil),
     * tagihan kamar = saat ditimbang (updated_at pesanan in_progress). Null bila belum dibayar.
     */
    public static function mulaiDikerjakan(ServiceOrder $o): ?Carbon
    {
        if ($o->payment_mode === 'charge_to_room') {
            return $o->status === 'pending' ? null : $o->updated_at?->copy();
        }
        if (! $o->sudahDibayar()) {
            return null;
        }
        $o->invoice->loadMissing('payments');
        $paid = $o->invoice->payments->where('transaction_type', 'payment')->where('status', 'success')->max('paid_at');

        return $paid ? Carbon::parse($paid) : $o->invoice->updated_at?->copy();
    }

    /** Perkiraan selesai: JAM_PENGERJAAN jam sejak mulai dikerjakan, atau null. */
    public static function perkiraanSelesai(ServiceOrder $o): ?Carbon
    {
        return self::mulaiDikerjakan($o)?->addHours(self::JAM_PENGERJAAN);
    }

    /** Sedang dikerjakan lebih dari JAM_PENGERJAAN jam tetapi belum ditandai siap (lencana "Lewat 24 jam" staf). */
    public static function lewatBatasKerja(ServiceOrder $o): bool
    {
        return $o->status === 'in_progress' && ! self::menungguBayar($o) && (self::perkiraanSelesai($o)?->isPast() ?? false);
    }

    /** Pesanan bayar sekarang yang sudah ditimbang tetapi belum dibayar sama sekali: boleh dibatalkan (cucian dikembalikan). */
    public static function bolehBatalSetelahTimbang(ServiceOrder $o): bool
    {
        return self::menungguBayar($o) && (float) $o->invoice?->paid_amount <= 0;
    }

    public static function layanan(): ?Service
    {
        return Service::where('category', 'laundry')->where('is_active', true)->orderBy('id')->first();
    }

    /**
     * Hitungan tagihan laundry kiloan: berat dibulatkan 0,1 kg dan ditagih minimal MIN_KG. Satu-satunya rumus untuk
     * perkiraan saat memesan (terima), hasil timbang staf (timbang), dan perkiraan di halaman tamu (perkiraan), supaya
     * angkanya selalu sama. Rumus yang sama ditiru Alpine di formulir pesan laundry (livewire.tamu.pesan-laundry).
     *
     * @return array{berat: float, ditagih: float, harga: float, subtotal: float, minimum: bool}
     */
    public static function hitung(float $beratKg, float $hargaPerKg): array
    {
        $berat = round($beratKg, 1);
        $ditagih = (float) max(self::MIN_KG, $berat);

        return ['berat' => $berat, 'ditagih' => $ditagih, 'harga' => $hargaPerKg, 'subtotal' => $ditagih * $hargaPerKg, 'minimum' => $ditagih > $berat];
    }

    /** Perkiraan biaya untuk berat yang diisi tamu, memakai harga layanan laundry aktif; null bila layanan tidak tersedia. */
    public static function perkiraan(float $beratKg, ?Service $layanan = null): ?array
    {
        $layanan ??= self::layanan();

        return $layanan && $layanan->price !== null ? self::hitung($beratKg, (float) $layanan->price) : null;
    }

    /**
     * Ketentuan untuk hitungan perkiraan di browser (tanpa permintaan ke server setiap ketik).
     *
     * @return array{harga: float, min: float, maks: float}|null
     */
    public static function ketentuan(?Service $layanan = null): ?array
    {
        $layanan ??= self::layanan();

        return $layanan && $layanan->price !== null
            ? ['harga' => (float) $layanan->price, 'min' => (float) self::MIN_KG, 'maks' => (float) self::MAKS_PERKIRAAN_KG]
            : null;
    }

    /** Pesanan laundry baru. $kamar diisi untuk tamu menginap (baris reservasi yang sedang check-in). */
    public function terima(Customer $pemesan, ?ReservationRoom $kamar, bool $tagihKeKamar, ?float $perkiraanKg, ?string $catatan, ?User $oleh = null): ServiceOrder
    {
        $layanan = self::layanan();
        if (! $layanan || $layanan->price === null) {
            throw ValidationException::withMessages(['layanan' => 'Layanan laundry sedang tidak tersedia.']);
        }
        if ($kamar && ($kamar->status !== 'checked_in' || $kamar->reservation?->status !== 'checked_in')) {
            throw ValidationException::withMessages(['kamar' => 'Kamar ini tidak sedang ditempati.']);
        }
        $hitung = self::hitung((float) ($perkiraanKg ?? self::MIN_KG), (float) $layanan->price);

        return DB::transaction(function () use ($pemesan, $kamar, $tagihKeKamar, $hitung, $catatan, $oleh, $layanan) {
            // Periksa ulang dengan kunci: check-out yang berjalan bersamaan tidak boleh melewatkan pesanan ini
            $kamar = $kamar ? ReservationRoom::kunciMenginap($kamar->id) : null;
            $order = ServiceOrder::create([
                'order_code' => Nomor::pesanan(),
                'access_token' => ServiceOrder::tokenBaru(),
                'order_type' => $kamar ? 'in_house' : 'outside_guest',
                'customer_id' => $pemesan->id,
                'reservation_room_id' => $kamar?->id,
                // Tamu menginap: dijemput dan diantar ke kamar. Tamu luar: diantar dan diambil di resepsionis
                'serving_type' => $kamar ? 'room_service' : 'take_away',
                'payment_mode' => $kamar && $tagihKeKamar ? 'charge_to_room' : 'pay_now',
                'order_date' => now(),
                'status' => 'pending',
                'created_by' => $oleh?->id,
                'note' => $catatan,
            ]);
            // Perkiraan berat sampai cucian ditimbang
            $order->items()->create([
                'service_id' => $layanan->id,
                'quantity' => $hitung['ditagih'],
                'unit_price' => $layanan->price,
                'subtotal' => $hitung['subtotal'],
                'note' => 'Perkiraan '.self::kg($hitung['ditagih']),
            ]);

            return $order;
        });
    }

    /** Hasil timbang: tagihan dihitung minimal MIN_KG; pesanan bayar-sekarang dibuatkan nota. */
    public function timbang(ServiceOrder $order, float $beratKg, User $oleh): ServiceOrder
    {
        if ($order->status !== 'pending') {
            throw ValidationException::withMessages(['berat' => 'Cucian ini sudah ditimbang.']);
        }
        if ($beratKg <= 0 || $beratKg > 100) {
            throw ValidationException::withMessages(['berat' => 'Isi berat antara 0,1 dan 100 kg.']);
        }

        return DB::transaction(function () use ($order, $beratKg, $oleh) {
            $item = $order->items()->with('service')->firstOrFail();
            ['berat' => $berat, 'ditagih' => $ditagih, 'subtotal' => $subtotal] = self::hitung($beratKg, (float) $item->unit_price);
            $item->update([
                'quantity' => $ditagih,
                'subtotal' => $subtotal,
                'note' => 'Berat '.self::kg($berat).($ditagih > $berat ? ' (dihitung minimal '.self::kg(self::MIN_KG).')' : ''),
            ]);

            if ($order->payment_mode === 'pay_now') {
                $nota = Invoice::create([
                    'invoice_number' => Nomor::nota(),
                    'invoice_type' => 'service',
                    'customer_id' => $order->customer_id,
                    'reservation_id' => $order->reservationRoom?->reservation_id,
                    'payment_term' => 'immediate',
                    'issue_date' => today()->toDateString(),
                    'status' => 'issued',
                    'issued_by' => $oleh->id,
                    'note' => 'Laundry '.$order->order_code,
                ]);
                $nota->items()->create([
                    'item_type' => 'laundry',
                    'description' => $item->service->name.' ('.self::kg($berat).')',
                    'service_date' => today()->toDateString(),
                    'quantity' => $ditagih,
                    'unit_price' => $item->unit_price,
                    'subtotal' => $subtotal,
                ]);
                $this->nota->hitungUlang($nota);
                $order->invoice_id = $nota->id;
            }
            $order->status = 'in_progress';
            $order->save();

            return $order->fresh(['items.service', 'invoice', 'customer']);
        });
    }

    public function siap(ServiceOrder $order): void
    {
        if ($order->status !== 'in_progress') {
            throw ValidationException::withMessages(['status' => 'Cucian belum ditimbang atau sudah siap.']);
        }
        if (self::menungguBayar($order)) {
            throw ValidationException::withMessages(['status' => self::TEKS_BELUM_DIBAYAR]);
        }
        $order->update(['status' => 'ready']);
    }

    /** Serahkan cucian: pesanan bayar-sekarang harus sudah lunas. */
    public function serahkan(ServiceOrder $order): void
    {
        if ($order->status !== 'ready') {
            throw ValidationException::withMessages(['status' => 'Cucian belum siap.']);
        }
        if ($order->payment_mode === 'pay_now' && ! $order->sudahDibayar()) {
            throw ValidationException::withMessages(['status' => 'Tagihan laundry belum dibayar. Catat pembayaran tunai dulu.']);
        }
        $order->update(['status' => 'delivered']);
    }

    /** Pembayaran tunai di resepsionis untuk laundry bayar-sekarang. */
    public function bayarTunai(ServiceOrder $order, User $oleh): void
    {
        $nota = $order->invoice;
        if (! $nota || $order->sudahDibayar() || $nota->status === 'cancelled') {
            throw ValidationException::withMessages(['status' => 'Tidak ada tagihan yang perlu dibayar.']);
        }
        DB::transaction(function () use ($nota, $oleh, $order) {
            Payment::create([
                'payment_code' => Nomor::pembayaran(),
                'invoice_id' => $nota->id,
                'transaction_type' => 'payment',
                'payment_purpose' => 'service',
                'amount' => $nota->sisa(),
                'method' => 'cash',
                'channel' => 'manual',
                'status' => 'success',
                'paid_at' => now(),
                'received_by' => $oleh->id,
                'note' => 'Laundry '.$order->order_code,
            ]);
            $nota->paid_amount = $nota->total_amount;
            $this->nota->hitungUlang($nota);
        });
        NotifikasiLayanan::laundryDibayar((int) $nota->id);
    }

    /**
     * Batalkan pesanan: yang belum ditimbang, atau bayar sekarang yang sudah ditimbang tetapi belum dibayar sama sekali
     * (nota ikut dibatalkan, cucian dikembalikan ke tamu). Yang sudah dibayar atau ditagihkan ke kamar tidak bisa dibatalkan.
     */
    public function batalkan(ServiceOrder $order, string $alasan): void
    {
        $setelahTimbang = $order->status !== 'pending';
        if ($setelahTimbang && ! self::bolehBatalSetelahTimbang($order)) {
            throw ValidationException::withMessages(['status' => 'Cucian yang sudah ditimbang tidak bisa dibatalkan.']);
        }
        DB::transaction(function () use ($order, $alasan, $setelahTimbang) {
            $order->update(['status' => 'cancelled', 'note' => mb_substr(trim(($order->note ? $order->note."\n" : '').'Dibatalkan: '.$alasan), 0, 255)]);
            if ($setelahTimbang) {
                $order->invoice?->update(['status' => 'cancelled']);
            }
        });
        if ($setelahTimbang) {
            // Tautan/QR pembayaran yang sempat dibuat diakhiri
            app(PembayaranMidtrans::class)->akhiriTagihan($order);
        }
    }

    /**
     * Pesanan tamu luar dari formulir tamu yang cuciannya tidak diantar dalam JAM_BATAL_TIDAK_DIANTAR jam: dibatalkan.
     * Tamu menginap tidak ikut (cucian dijemput petugas), begitu juga pesanan yang dicatat staf (cucian sudah di tangan).
     *
     * @return Collection<int, ServiceOrder>
     */
    public function batalkanTidakDiantar(): Collection
    {
        $daftar = ServiceOrder::with('items.service', 'customer')
            ->where('order_type', 'outside_guest')->where('status', 'pending')->whereNull('created_by')
            ->where('order_date', '<', now()->subHours(self::JAM_BATAL_TIDAK_DIANTAR))
            ->whereHas('items.service', fn ($q) => $q->where('category', 'laundry'))
            ->get();

        return $daftar->each(fn (ServiceOrder $o) => $this->batalkan($o, self::ALASAN_TIDAK_DIANTAR))->map->fresh(['items.service', 'customer']);
    }

    /**
     * Cucian tamu luar yang siap diambil sejak tepat HARI_INGATKAN_AMBIL hari lalu (tanggal ditandai siap = updated_at).
     *
     * @return Collection<int, ServiceOrder>
     */
    public function perluDiingatkanAmbil(): Collection
    {
        return ServiceOrder::with('items.service', 'customer')
            ->where('order_type', 'outside_guest')->where('status', 'ready')
            ->whereDate('updated_at', today()->subDays(self::HARI_INGATKAN_AMBIL)->toDateString())
            ->whereHas('items.service', fn ($q) => $q->where('category', 'laundry'))
            ->get();
    }

    /** 1.5 menjadi "1,5 kg". */
    public static function kg(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, ',', '.'), '0'), ',').' kg';
    }
}
