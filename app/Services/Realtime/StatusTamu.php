<?php

namespace App\Services\Realtime;

use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\PesananAkun;
use Illuminate\Support\Facades\DB;

/**
 * Versi ringan halaman status tamu (resources/js/pantau-status.js, tiap 10 detik): versi berubah bila status atau data
 * terkait berubah oleh staf; butir berisi kalimat status untuk toast setelah halaman dimuat ulang. Tanpa memuat relasi
 * dan tanpa menanyakan Midtrans (pemeriksaan pembayaran tetap lewat endpoint cek masing-masing).
 *
 * @phpstan-type Hasil array{versi: string, butir: array<string, string>}
 */
final class StatusTamu
{
    public const KALIMAT_RESERVASI = [
        'pending_payment' => 'Reservasi menunggu pembayaran uang muka.',
        'waiting_approval' => 'Pengajuan Anda sedang kami periksa.',
        'confirmed' => 'Reservasi Anda sudah terkonfirmasi.',
        'checked_in' => 'Check-in berhasil. Selamat beristirahat.',
        'checked_out' => 'Check-out selesai. Terima kasih sudah menginap.',
        'cancelled' => 'Reservasi dibatalkan.',
        'rejected' => 'Pengajuan belum dapat kami terima.',
        'no_show' => 'Reservasi berakhir karena tamu tidak datang.',
    ];

    /** @return array{versi: string, butir: array<string, string>} */
    public static function reservasi(Reservation $r): array
    {
        $nota = DB::table('invoices')->where('reservation_id', $r->id)->pluck('id');
        $bayar = DB::table('payments')->whereIn('invoice_id', $nota)
            ->selectRaw("COUNT(*) AS n, MAX(updated_at) AS w, SUM(transaction_type = 'refund' AND status = 'success') AS kembali")->first();
        $kamar = DB::table('reservation_rooms')->where('reservation_id', $r->id)->selectRaw('COUNT(*) AS n, MAX(updated_at) AS w')->first();
        $status = DB::table('reservations')->where('id', $r->id)->first(['status', 'updated_at']);

        $butir = ['status' => $r->request()->exists() && $status->status === 'confirmed'
            ? 'Pengajuan Anda sudah disetujui.'
            : (self::KALIMAT_RESERVASI[$status->status] ?? 'Status reservasi diperbarui.')];
        if ((int) $bayar->kembali > 0) {
            $butir['kembali'] = 'Pengembalian dana sudah ditransfer.';
        }

        return self::hasil([$status->status, $status->updated_at, $kamar->n, $kamar->w, $bayar->n, $bayar->w], $butir);
    }

    /** Pesanan makanan dan laundry. @return array{versi: string, butir: array<string, string>} */
    public static function pesanan(ServiceOrder $o): array
    {
        $o = ServiceOrder::query()->with('items.service:id,category')->findOrFail($o->id);
        $laundry = $o->jenisLayanan() === 'laundry';
        $nota = $o->invoice_id ? DB::table('invoices')->where('id', $o->invoice_id)->first(['status', 'updated_at']) : null;
        $item = DB::table('service_order_items')->where('service_order_id', $o->id)->selectRaw("COUNT(*) AS n, CONCAT(MAX(id), '-', SUM(quantity)) AS w")->first();

        $antar = $o->serving_type === 'room_service';
        $kalimat = $laundry ? [
            'pending' => 'Laundry Anda sudah kami terima.',
            'in_progress' => 'Laundry Anda sedang dikerjakan.',
            'ready' => 'Laundry Anda sudah selesai.',
            'delivered' => 'Laundry Anda sudah diserahkan.',
            'cancelled' => 'Laundry dibatalkan.',
        ] : [
            'pending' => 'Pesanan Anda masuk antrean dapur.',
            'in_progress' => 'Pesanan Anda sedang dimasak.',
            'ready' => $antar ? 'Pesanan Anda siap dan segera diantar.' : 'Pesanan Anda siap diambil.',
            'delivered' => $antar ? 'Pesanan Anda sudah diantar.' : 'Pesanan Anda sudah diserahkan.',
            'cancelled' => 'Pesanan dibatalkan.',
        ];
        $butir = ['status' => $kalimat[$o->status] ?? 'Status pesanan diperbarui.'];
        if ($nota?->status === 'paid') {
            $butir['bayar'] = 'Pembayaran sudah kami terima.';
        }

        return self::hasil([$o->status, $o->updated_at, $nota?->status, $nota?->updated_at, $item->n, $item->w], $butir);
    }

    /** Halaman Pesanan saya: satu butir per pesanan, "Laundry LDY-0004: Siap diambil." @return array{versi: string, butir: array<string, string>} */
    public static function akun(User $user): array
    {
        $pesanan = PesananAkun::untuk($user);
        $butir = $pesanan
            ->mapWithKeys(fn ($p) => [$p['kode'] => (PesananAkun::JENIS[$p['jenis']] ?? 'Pesanan').' '.$p['kode'].': '.$p['label'].'.'])
            ->all();

        // Pesanan saya dipantau hanya selama ada pesanan aktif (belum dibayar, atau sedang diproses/siap/diantar/menginap)
        return self::hasil([$butir], $butir) + ['aktif' => $pesanan->whereIn('keadaan', PesananAkun::AKTIF)->isNotEmpty()];
    }

    /** @return array{versi: string, butir: array<string, string>} */
    private static function hasil(array $jejak, array $butir): array
    {
        return ['versi' => substr(md5(json_encode($jejak)), 0, 12), 'butir' => $butir];
    }
}
