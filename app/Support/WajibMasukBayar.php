<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Keputusan bimbingan: tamu wajib masuk (login) sebelum membayar online apa pun. Memilih kamar, menu, atau laundry tetap
 * boleh tanpa akun; aturan ini hanya di titik yang membuat tagihan Midtrans untuk tamu (uang muka kamar, bayar ulang
 * uang muka, pesanan makanan bayar sekarang, bayar makanan/laundry). Pembayaran oleh staf, webhook, dan tagih ke kamar
 * tidak memakai kelas ini.
 *
 * Aturan:
 *  (a) harus masuk;
 *  (b) akun tamu, bukan akun staf;
 *  (c) pemilik pesanan: customer.user_id sama dengan pengguna boleh; milik akun lain ditolak 403; belum terhubung ke akun
 *      mana pun (pesanan lama atau dibuat staf) boleh dibayar tanpa dihubungkan otomatis, pembayarnya dicatat di log.
 */
class WajibMasukBayar
{
    public const PESAN_MASUK = 'Masuk atau daftar dulu untuk membayar.';

    public const PESAN_STAF = 'Gunakan akun tamu untuk membayar.';

    public const PESAN_AKUN_LAIN = 'Pesanan ini terhubung ke akun lain. Masuk dengan akun pemesan.';

    /**
     * Alasan penolakan, atau null bila boleh membayar.
     *
     * @return array{kode: int, pesan: string}|null
     */
    public static function alasan(?Customer $pemilik = null, ?User $user = null): ?array
    {
        $user ??= Auth::user();
        if (! $user) {
            return ['kode' => 401, 'pesan' => self::PESAN_MASUK];
        }
        if ($user->loadMissing('roles')->isStaff()) {
            return ['kode' => 403, 'pesan' => self::PESAN_STAF];
        }
        if ($pemilik?->user_id && (int) $pemilik->user_id !== (int) $user->id) {
            return ['kode' => 403, 'pesan' => self::PESAN_AKUN_LAIN];
        }

        return null;
    }

    public static function boleh(?Customer $pemilik = null, ?User $user = null): bool
    {
        return self::alasan($pemilik, $user) === null;
    }

    /** Respons JSON penolakan (401 dengan alamat masuk yang kembali ke $kembali), atau null bila boleh. */
    public static function tolakJson(?Customer $pemilik = null, ?string $kembali = null): ?JsonResponse
    {
        $alasan = self::alasan($pemilik);
        if (! $alasan) {
            return null;
        }

        return response()->json(array_filter([
            'pesan' => $alasan['pesan'],
            'masuk' => $alasan['kode'] === 401 ? self::urlMasuk($kembali) : null,
        ]), $alasan['kode']);
    }

    /** Halaman masuk yang mengembalikan tamu ke $kembali (RedirectsAfterLogin::simpanKembali memeriksa alamatnya). */
    public static function urlMasuk(?string $kembali = null): string
    {
        return route('login', ['kembali' => $kembali ?: url()->previous()]);
    }

    /**
     * Pesanan belum terhubung ke akun mana pun: siapa yang membayar dicatat, tanpa menghubungkan pesanan ke akun itu.
     * Reservasi di reservation_logs (tanpa perubahan status); pesanan layanan (tidak punya tabel log) di log aplikasi.
     */
    public static function catatPembayarTanpaAkun(Reservation|ServiceOrder $x, string $metode): void
    {
        $user = Auth::user();
        if (! $user || $x->customer?->user_id) {
            return;
        }
        $catatan = mb_substr('Tagihan online '.$metode.' dibuat oleh akun '.$user->name.' (#'.$user->id.'); pesanan tidak terhubung ke akun', 0, 255);
        if ($x instanceof Reservation) {
            $x->logs()->create(['event_type' => 'status_change', 'status' => null, 'changed_by' => $user->id, 'changed_at' => now(), 'note' => $catatan]);

            return;
        }
        Log::info('Pembayaran pesanan tanpa akun', ['pesanan' => $x->order_code, 'user_id' => $user->id, 'metode' => $metode]);
    }
}
