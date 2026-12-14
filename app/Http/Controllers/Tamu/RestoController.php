<?php

namespace App\Http\Controllers\Tamu;

use App\Http\Controllers\Controller;
use App\Models\Reservation;
use App\Models\Service;
use App\Models\User;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Layanan\JadwalResto;
use App\Services\Pelanggan\RekomendasiMenu;
use App\Services\Reservasi\AksesReservasi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** Katalog menu restoran untuk tamu, pemesanan online (tamu luar dan tamu menginap lewat token reservasi). */
class RestoController extends Controller
{
    /** Judul bagian menu rekomendasi chef di halaman Resto (bukan menu_group). */
    public const REKOMENDASI = 'Rekomendasi Chef';

    public function __invoke(Request $request, AksesReservasi $akses, RekomendasiMenu $rekomendasi): Response
    {
        // Urutan kelompok mengikuti urutan menu di basis data (sama dengan menu cetak)
        $menu = Service::menuKafe()->orderBy('id')->get();
        $ids = Service::terlarisIds();

        // Isian pemesan diisi otomatis untuk tamu yang sudah masuk
        $user = $request->user();
        $pemesan = [
            'name' => $user?->customer?->full_name ?? $user?->name ?? '',
            'phone' => $user?->customer?->phone ?? $user?->phone ?? '',
            'email' => $user?->email ?? '',
        ];

        // Tautan bertoken reservasi /resto?reservasi=RSV-…&t=token (atau akun pemilik tanpa t): disimpan di session,
        // jadi Laundry mengenali reservasi yang sama. Token salah dibatasi 10 kali per menit per IP (429).
        $aksesGalat = null;
        $statusHttp = 200;
        $dibuka = null;
        if ($request->filled('reservasi')) {
            try {
                $dibuka = $akses->buka(AksesReservasi::teks($request->input('reservasi')), AksesReservasi::teks($request->input('t')), $user, (string) $request->ip());
            } catch (ValidationException $e) {
                $aksesGalat = collect($e->errors())->flatten()->first();
                $statusHttp = $e->status === 429 ? 429 : 200;
            }
        }
        // Reservasi yang dibuka tetapi statusnya belum atau tidak lagi berhak: keterangan, tetap bisa pesan sebagai tamu luar
        $aksesInfo = $dibuka ? AksesReservasi::keterangan($dibuka) : null;
        // Reservasi aktif dari session (tautan atau token) dan akun: ringkasan, kamar, dan jadwal masing-masing
        $reservasi = self::daftar($akses, $user);
        $aktifDibuka = $dibuka && $reservasi->contains('kode', $dibuka->reservation_code);
        // Tab "Tamu menginap" langsung aktif bila dibuka lewat tautan, sudah cocok di session, atau akun sedang menginap
        $jenisAwal = $aktifDibuka || $akses->reservasiSesi() && $reservasi->isNotEmpty() || $reservasi->contains('tahap', 'menginap') ? 'menginap' : 'luar';
        $reservasiAwal = $aktifDibuka ? $dibuka->reservation_code : ($reservasi->count() === 1 ? $reservasi->first()['kode'] : null);
        // "Rekomendasi untuk Anda" hanya untuk tamu yang dikenali: akun yang masuk, atau reservasi aktif di session
        // (kode booking/token + nomor WhatsApp pemesan sudah dikonfirmasi); tanpa riwayat pesanan daftarnya kosong
        $sesi = $akses->reservasi();
        $dikenali = $user?->customer
            ?? ($sesi && $reservasi->contains('kode', $sesi->reservation_code) && ! $akses->perluVerifikasiHp($sesi, $user) ? $sesi->customer : null);

        return response()->view('tamu.resto', [
            'title' => 'Resto dan Kafe',
            // Rekomendasi Chef (is_recommended) di urutan pertama; menunya tetap tampil juga di kelompok aslinya
            'grup' => collect($menu->contains->direkomendasikan() ? [self::REKOMENDASI => $menu->filter->direkomendasikan()->values()] : [])
                ->union(Service::kelompokkan($menu)),
            'terlaris' => $menu->whereIn('id', $ids)->sortBy(fn (Service $s) => array_search($s->id, $ids))->values(),
            'rekomendasi' => $dikenali ? $rekomendasi->untuk($dikenali) : collect(),
            // Hanya menu berharga tetap yang tidak sedang habis yang dapat dipesan online; menu sesuai ukuran dipesan di tempat
            'katalog' => $menu->whereNotNull('price')->reject(fn (Service $s) => $s->habis())->mapWithKeys(fn (Service $s) => [$s->id => ['nama' => $s->name, 'harga' => (int) $s->price]]),
            'pemesan' => $pemesan,
            'bayarOnline' => PembayaranMidtrans::siap(),
            'reservasi' => $reservasi,
            'reservasiAwal' => $reservasiAwal,
            'jenisAwal' => $jenisAwal,
            'aksesGalat' => $aksesGalat,
            'aksesInfo' => $aksesInfo,
            // Pilihan "Jadwalkan": slot 30 menit di jam operasional; pra-pesan dibatasi jam check-in dan check-out
            'jadwal' => JadwalResto::pilihan(),
            // Pesan sekarang hanya selama Resto buka (pesanan siap sebelum tutup); di luar itu pilihan Sekarang nonaktif
            'sekarangBisa' => JadwalResto::sekarangBisa(),
            'bukaLagi' => JadwalResto::teksBukaLagi(),
            'jamBuka' => JadwalResto::teksJamBuka(),
            'urlCekPesanan' => route('cek'),
        ], $statusHttp);
    }

    /**
     * Isian "Token reservasi" di tab Tamu menginap (AksesReservasi::cocokkanToken). Mengembalikan daftar reservasi aktif
     * (yang baru cocok di urutan pertama) beserta kamar dan jadwalnya.
     */
    public function cocokkanToken(Request $request, AksesReservasi $akses): JsonResponse
    {
        try {
            $r = $akses->cocokkanToken(AksesReservasi::teks($request->input('token')), (string) $request->ip());
        } catch (ValidationException $e) {
            return response()->json(['pesan' => collect($e->errors())->flatten()->first()], $e->status === 429 ? 429 : 422);
        }

        return response()->json(['reservasi' => self::daftar($akses, $request->user()), 'kode' => $r->reservation_code]);
    }

    /** Konfirmasi nomor WhatsApp pemesan untuk reservasi dari token/tautan (AksesReservasi::verifikasiHp). */
    public function verifikasiHp(Request $request, AksesReservasi $akses): JsonResponse
    {
        $r = $akses->reservasi();
        if (! $r || $r->reservation_code !== AksesReservasi::teks($request->input('kode'))) {
            return response()->json(['pesan' => AksesReservasi::TOKEN_SALAH], 422);
        }
        try {
            $akses->verifikasiHp($r, AksesReservasi::teks($request->input('hp')), $request->user());
        } catch (ValidationException $e) {
            return response()->json(['pesan' => collect($e->errors())->flatten()->first()], $e->status === 429 ? 429 : 422);
        }

        return response()->json(['reservasi' => self::daftar($akses, $request->user()), 'kode' => $r->reservation_code]);
    }

    /** "Ganti token": lupakan reservasi di session; reservasi milik akun yang masuk tetap tersedia. */
    public function lupakanToken(Request $request, AksesReservasi $akses): JsonResponse
    {
        $akses->lupakan();

        return response()->json(['reservasi' => self::daftar($akses, $request->user())]);
    }

    /** Reservasi aktif untuk Resto: ringkasan, kamar, keterangan pra-pesan, dan pilihan jadwal (JadwalResto::pilihan). */
    private static function daftar(AksesReservasi $akses, ?User $user)
    {
        return $akses->daftarAktif($user)->map(fn (Reservation $r) => $akses->ringkas($r) + [
            'keterangan' => AksesReservasi::tahap($r) === 'prapesan' ? JadwalResto::teksPraPesan($r) : null,
            'jadwal' => JadwalResto::pilihan($r),
            // Dari token atau tautan di session (bukan hanya akun): tautan "Ganti token"
            'sesi' => $r->id === $akses->reservasiSesi(),
            // Lewat token: nomor WhatsApp pemesan harus dikonfirmasi sekali (petunjuk tersamar)
            'perluHp' => $akses->perluVerifikasiHp($r, $user),
            'petunjukHp' => AksesReservasi::petunjukHp($r),
        ])->values();
    }
}
