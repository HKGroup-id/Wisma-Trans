<?php

namespace App\Services\Reservasi;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationLog;
use App\Models\ReservationRoom;
use App\Models\Service;
use App\Models\ServiceOrder;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Ringkasan reservasi yang sudah berakhir (dibatalkan, ditolak, tamu tidak datang) untuk halaman status tamu dan bukti
 * pembatalan PDF: waktu, alasan, siapa yang membatalkan, tambahan per kamar saat dibatalkan, dan pengembalian uang muka
 * dari antrean Keuangan › Pembayaran. Semuanya disusun dari data yang ada (log status terakhir, pengguna pencatat,
 * pembayaran); teks log di basis data tidak diubah.
 */
class RincianPembatalan
{
    public const STATUS = ['cancelled', 'rejected', 'no_show'];

    /** Catatan log yang ditambahkan ReservasiService::batalkan di belakang alasan. */
    private const AKHIRAN_LOG = '/;\s*(dana kembali|uang muka hangus|uang muka dikembalikan|uang muka tidak dikembalikan).*$/su';

    public static function berlaku(Reservation $r): bool
    {
        return in_array($r->status, self::STATUS, true);
    }

    /**
     * @param  bool  $pemesan  halaman dibuka pemesan (pembatal tampil "Anda"), bukan penerima tautan bagikan
     * @return array{judul: string, waktu: ?string, alasan: string, labelOleh: string, oleh: string, uangMuka: ?array}
     */
    public static function untuk(Reservation $r, bool $pemesan = true): array
    {
        $log = self::logAkhir($r);
        $catatan = trim((string) $log?->note);

        [$judul, $kata] = match ($r->status) {
            'rejected' => ['Pengajuan belum dapat kami terima', 'Ditolak'],
            'no_show' => ['Tamu tidak datang', 'Ditandai tidak datang'],
            default => ['Reservasi dibatalkan', 'Dibatalkan'],
        };

        return [
            'judul' => $judul,
            'waktu' => $log?->changed_at ? $kata.' '.ReservasiService::teksWaktu($log->changed_at) : null,
            'alasan' => self::alasan($r, $catatan),
            'labelOleh' => $r->status === 'rejected' ? 'Ditolak oleh' : 'Dibatalkan oleh',
            'oleh' => match (true) {
                $r->status === 'rejected' => 'Manager',
                $log?->changed_by !== null => 'Resepsionis',
                str_starts_with($catatan, 'Dibatalkan tamu:') => $pemesan ? 'Anda' : 'Pemesan',
                default => 'Sistem',
            },
            'uangMuka' => self::uangMuka($r),
        ];
    }

    /** Log perubahan status terakhir ke status reservasi sekarang. */
    public static function logAkhir(Reservation $r): ?ReservationLog
    {
        return $r->logs->where('event_type', 'status_change')->where('status', $r->status)->sortByDesc('id')->first();
    }

    /** Alasan tanpa awalan atau akhiran teks log ("Dibatalkan tamu: …; dana kembali …"). */
    private static function alasan(Reservation $r, string $catatan): string
    {
        if ($r->status === 'rejected') {
            return Str::after($catatan, 'Ditolak: ') ?: 'Tanpa keterangan';
        }
        if ($r->status === 'no_show') {
            // Batas yang sama dengan catatan log penjadwal: jam check-out esok hari setelah tanggal masuk
            $batas = ReservasiService::batasTidakDatang($r);

            return $batas ? 'Tamu tidak datang sampai '.ReservasiService::teksWaktu($batas) : 'Tamu tidak datang pada tanggal kedatangan';
        }
        if (str_starts_with($catatan, 'Batal otomatis')) {
            return 'Dibatalkan otomatis karena uang muka belum dibayar';
        }
        $alasan = trim((string) preg_replace(self::AKHIRAN_LOG, '', Str::after($catatan, 'Dibatalkan tamu:')));

        return $alasan !== '' ? $alasan : 'Tanpa keterangan';
    }

    /**
     * Pengembalian uang muka, hanya bila ada uang muka yang dibayar. Dikembalikan = antrean refund nota menginap
     * (menunggu atau selesai); sisanya tidak dikembalikan.
     *
     * penuh: seluruh uang muka dikembalikan (baris "Tidak dikembalikan" tidak perlu ditampilkan).
     *
     * @return array{dibayar: float, metode: ?string, tanggal: ?string, kembali: float, tidak: float, persen: int, penuh: bool,
     *               status: ?string, selesai: ?string, ke: ?string, batas: ?string}|null
     */
    public static function uangMuka(Reservation $r): ?array
    {
        $dp = $r->dpDibayar();
        if ($dp <= 0 || $r->status === 'rejected') {
            return null;
        }
        $nota = $r->invoices()->pluck('id');
        $asal = Payment::whereIn('invoice_id', $nota)->where('payment_purpose', 'down_payment')->where('transaction_type', 'payment')
            ->where('status', 'success')->orderBy('paid_at')->first();
        $refund = Payment::whereIn('invoice_id', $nota)->where('transaction_type', 'refund')->whereIn('status', ['pending', 'success'])->orderBy('id')->get();
        $kembali = min($dp, (float) $refund->sum('amount'));
        $selesai = $refund->where('status', 'success')->sortByDesc('paid_at')->first();
        $status = match (true) {
            $kembali <= 0 => null,
            $refund->contains('status', 'pending') => 'proses',
            default => 'selesai',
        };
        $masuk = $r->masuk();

        return [
            'dibayar' => $dp,
            'metode' => $asal?->labelMetode(),
            'tanggal' => $asal?->paid_at?->translatedFormat('j M Y'),
            'kembali' => $kembali,
            'tidak' => $dp - $kembali,
            'persen' => (int) round($kembali * 100 / $dp),
            'penuh' => $kembali > 0 && $kembali >= $dp,
            'status' => $status,
            'selesai' => $status === 'selesai' ? $selesai?->paid_at?->translatedFormat('j M Y') : null,
            'ke' => $status === 'selesai' && $selesai ? self::tujuanRefund($selesai) : null,
            'batas' => match (true) {
                $kembali > 0 => null,
                $r->status === 'no_show' => 'Uang muka tidak dikembalikan karena tamu tidak datang.',
                $masuk !== null && ReservasiService::aturanInstansiBaru($r) && ReservasiService::tanpaBatalGratis($r) => 'Uang muka tidak dikembalikan. '.ReservasiService::teksTanpaBatalGratis(),
                $masuk !== null => 'Uang muka tidak dikembalikan karena dibatalkan setelah batas ('.ReservasiService::teksWaktu(ReservasiService::batasPembatalan($r)).').',
                default => 'Uang muka tidak dikembalikan.',
            },
        ];
    }

    /** "Transfer bank ••••7890": metode pengembalian, ditambah 4 angka terakhir rekening bila dicatat di catatan refund. */
    private static function tujuanRefund(Payment $refund): string
    {
        // Kode pembayaran asal ("asal PAY-0012") bukan nomor rekening
        $catatan = (string) preg_replace('/asal PAY-\d+/', '', (string) $refund->note);
        preg_match_all('/\d{6,}/', str_replace([' ', '-', '.'], '', $catatan), $m);
        $rekening = end($m[0]) ?: null;

        return $refund->labelMetode().($rekening ? ' ••••'.substr($rekening, -4) : '');
    }

    /**
     * Tambahan kamar seperti saat reservasi masih berjalan: pesanan tambahan yang ikut dibatalkan bersama reservasi
     * (diubah pada atau setelah waktu pembatalan), bukan pesanan lama yang sudah diganti sebelumnya.
     *
     * @return array{teks: ?string, biaya: float, extra: int, sarapan: int}
     */
    public static function tambahan(ReservationRoom $b, ?CarbonInterface $waktuBatal): array
    {
        $o = ServiceOrder::tambahanKamar()->where('reservation_room_id', $b->id)->with('items.service')->orderByDesc('id')
            ->get()->first(fn (ServiceOrder $o) => $o->status !== 'cancelled' || ($waktuBatal && $o->updated_at?->gte($waktuBatal->copy()->subMinute())));
        if (! $o) {
            return ['teks' => null, 'biaya' => 0.0, 'extra' => 0, 'sarapan' => 0];
        }
        $sarapan = (int) $o->items->filter(fn ($i) => $i->service?->code === Service::SARAPAN_TAMBAHAN)->sum('quantity');

        return [
            'teks' => $o->items->map(fn ($i) => $i->service?->code === Service::SARAPAN_TAMBAHAN
                ? TambahanKamar::NAMA['sarapan'].' '.(int) $i->quantity.' orang'
                : TambahanKamar::NAMA['extra'].' × '.(int) $i->quantity)->join(' · ') ?: null,
            'biaya' => (float) $o->items->sum('subtotal'),
            'extra' => (int) $o->items->sum('quantity') - $sarapan,
            'sarapan' => $sarapan,
        ];
    }

    /**
     * Baris kamar dengan tambahan saat dibatalkan dan total semula (jumlah biaya kamar + tambahan).
     *
     * @param  Collection<int, ReservationRoom>  $kamar
     * @return array{tambahan: array<int, array{teks: ?string, biaya: float, extra: int, sarapan: int}>, total: float}
     */
    public static function kamar(Reservation $r, Collection $kamar): array
    {
        $waktu = self::logAkhir($r)?->changed_at;
        $tambahan = $kamar->mapWithKeys(fn (ReservationRoom $b) => [$b->id => self::tambahan($b, $waktu)])->all();

        return [
            'tambahan' => $tambahan,
            'total' => (float) $kamar->sum(fn (ReservationRoom $b) => $b->biaya() + $tambahan[$b->id]['biaya']),
        ];
    }

    /** Bukti pembatalan (nota bercap Dibatalkan) hanya untuk nota menginap yang pernah menerima uang muka. */
    public static function adaBukti(Invoice $nota): bool
    {
        $r = $nota->reservation;

        return $nota->status === 'cancelled' && $nota->invoice_type === 'stay' && $r && self::berlaku($r)
            && Payment::where('invoice_id', $nota->id)->where('payment_purpose', 'down_payment')->where('transaction_type', 'payment')
                ->where('status', 'success')->exists();
    }
}
