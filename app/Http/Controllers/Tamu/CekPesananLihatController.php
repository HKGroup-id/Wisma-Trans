<?php

namespace App\Http\Controllers\Tamu;

use App\Http\Controllers\Controller;
use App\Mail\RingkasanReservasi;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Services\Notifikasi\WhatsAppService;
use App\Services\Reservasi\ReservasiService;
use App\Support\IzinCekPesanan;
use App\Support\KontakWisma;
use App\Support\TeksWa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

/**
 * Halaman pesanan LIHAT SAJA dari Cek Pesanan (reservasi, makanan, laundry). Hanya tampil bila izin lihat di session
 * masih berlaku (IzinCekPesanan, 30 menit); token akses tidak pernah dikirim ke peramban. Batal dan ubah tanggal tetap
 * lewat tautan bertoken dari WhatsApp/email atau akun pemilik; tamu bisa meminta tautan kelola dikirim ulang ke WhatsApp
 * atau email pemesan yang tersimpan. Tidak ada riwayat pesanan di peramban (keputusan bimbingan: seperti tiket pesawat).
 */
class CekPesananLihatController extends Controller
{
    /** Kirim ulang tautan: sekali per 10 menit per pesanan. */
    public const DETIK_KIRIM_ULANG = 600;

    public function show(string $jenis, string $kode): View|RedirectResponse
    {
        // Akun pemilik yang sedang masuk: langsung halaman penuh
        if (($ada = $this->cari($jenis, $kode)) && ($url = self::urlPenuh($ada))) {
            return redirect()->to($url);
        }
        $pesanan = $this->pesanan($jenis, $kode);
        if (! $pesanan) {
            return $this->sesiBerakhir();
        }

        return match ($jenis) {
            'reservasi' => app(ReservasiTamuController::class)->lihat($pesanan),
            'makanan' => app(PesananMakananController::class)->lihat($pesanan),
            default => app(LaundryController::class)->lihat($pesanan),
        };
    }

    /**
     * Kirim tautan kelola (halaman status bertoken) ke nomor WhatsApp atau email pemesan yang tersimpan di basis data,
     * bukan yang diketik di Cek Pesanan. Email hanya untuk reservasi kamar. Sekali per 10 menit per pesanan, gabungan kedua
     * saluran. Pengiriman ulang tautan reservasi dicatat di riwayat reservasi tanpa token.
     */
    public function kirimUlang(Request $request, string $jenis, string $kode, WhatsAppService $wa): RedirectResponse
    {
        $pesanan = $this->pesanan($jenis, $kode);
        if (! $pesanan) {
            return $this->sesiBerakhir();
        }
        $email = $request->input('saluran') === 'email';
        $tujuanEmail = $pesanan instanceof Reservation ? $pesanan->customer?->email : null;
        if ($email && ! $tujuanEmail) {
            return back()->with('error', 'Pemesan tidak punya email tersimpan. Kirim lewat WhatsApp.');
        }
        $kunci = self::kunciKirim($jenis, $pesanan);
        if (RateLimiter::tooManyAttempts($kunci, 1)) {
            $menit = (int) ceil(RateLimiter::availableIn($kunci) / 60);

            return back()->with('error', "Tautan baru saja dikirim. Kirim ulang lagi dalam {$menit} menit.");
        }

        $gagal = 'Tautan belum dapat dikirim. Hubungi resepsionis '.KontakWisma::telepon().'.';
        if ($email) {
            try {
                Mail::to($tujuanEmail)->send(RingkasanReservasi::tautanKelola($pesanan));
            } catch (Throwable $e) {
                Log::warning('Email tautan kelola gagal dikirim', ['reservasi' => $pesanan->reservation_code, 'pesan' => $e->getMessage()]);

                return back()->with('error', $gagal);
            }
            $ke = 'email '.self::samarkanEmail($tujuanEmail);
        } else {
            $hp = $pesanan->customer?->phone;
            if (! $wa->kirim($hp, self::teksWhatsApp($jenis, $pesanan))) {
                return back()->with('error', $gagal);
            }
            $ke = 'WhatsApp '.IzinCekPesanan::samarkan($hp);
        }
        RateLimiter::hit($kunci, self::DETIK_KIRIM_ULANG);
        if ($pesanan instanceof Reservation) {
            // Catatan riwayat tanpa status (bukan perubahan status, jadi tidak ikut laporan) dan tanpa token
            app(ReservasiService::class)->catat($pesanan, null, null, 'Tautan kelola dikirim ulang lewat '.$ke.' atas permintaan dari Cek Pesanan.');
        }

        return back()->with('tautan_terkirim', 'Tautan sudah dikirim ke '.$ke.'. Buka tautan itu untuk mengelola pesanan.');
    }

    /** Batas kirim ulang per pesanan (WhatsApp dan email bersama). */
    public static function kunciKirim(string $jenis, Reservation|ServiceOrder $p): string
    {
        return 'kirim-ulang-tautan:'.$jenis.'|'.($p instanceof Reservation ? $p->reservation_code : $p->order_code);
    }

    /**
     * Halaman penuh hanya bila pengguna yang masuk adalah pemilik pesanan. Selain itu null (tetap lihat saja): tidak ada
     * token yang diingat peramban, jadi perangkat bersama tidak bisa membuka pesanan tamu sebelumnya.
     */
    public static function urlPenuh(Reservation|ServiceOrder $p): ?string
    {
        return Auth::check() && $p->customer?->user_id === Auth::id() ? $p->urlStatus() : null;
    }

    /** "r***@gmail.com" */
    public static function samarkanEmail(?string $email): string
    {
        if (! $email || ! str_contains($email, '@')) {
            return '—';
        }
        [$nama, $domain] = explode('@', $email, 2);

        return mb_substr($nama, 0, 1).'***@'.$domain;
    }

    /** Pesan WhatsApp berisi tautan kelola. */
    public static function teksWhatsApp(string $jenis, Reservation|ServiceOrder $p): string
    {
        $nama = TeksWa::aman(Str::before((string) $p->customer?->full_name, ' '));
        $kode = $p instanceof Reservation ? $p->reservation_code : $p->order_code;
        $untuk = match ($jenis) {
            'reservasi' => "mengelola reservasi *{$kode}* (ubah tanggal atau batalkan)",
            'makanan' => "mengelola pesanan makanan *{$kode}* (bayar dan pantau pesanan)",
            default => "mengelola laundry *{$kode}* (bayar dan pantau cucian)",
        };

        return "Halo {$nama}, ini tautan untuk {$untuk}:\n{$p->urlStatus()}\n\n"
            .'Abaikan pesan ini bila Anda tidak memintanya. Jangan bagikan tautan ini kepada orang lain.';
    }

    /** Pesanan jenis itu yang izin lihatnya masih berlaku; null bila tidak ada atau izin berakhir. */
    private function pesanan(string $jenis, string $kode): Reservation|ServiceOrder|null
    {
        $pesanan = $this->cari($jenis, $kode);
        $kodeAsli = $pesanan instanceof Reservation ? $pesanan->reservation_code : $pesanan?->order_code;

        return $pesanan && IzinCekPesanan::berlaku($jenis, $kodeAsli) ? $pesanan : null;
    }

    /** kode di alamat: RSV-0016, atau ORD-2026-10-0084 untuk ORD/2026/10/0084. */
    private function cari(string $jenis, string $kode): Reservation|ServiceOrder|null
    {
        if ($jenis === 'reservasi') {
            return Reservation::where('reservation_code', strtoupper($kode))->whereNotNull('access_token')->first();
        }
        $order = ServiceOrder::dariKodeUrl(strtoupper($kode));

        return $order && $order->access_token && $order->jenisLayanan() === $jenis ? $order : null;
    }

    private function sesiBerakhir(): RedirectResponse
    {
        return redirect()->route('cek')->with('error', 'Sesi cek pesanan berakhir, cari ulang.');
    }
}
