<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Penangkal bot pada formulir publik yang membuat pesanan: isian jebakan tersembunyi (honeypot, x-jebakan) yang tidak
 * terlihat manusia, dan waktu pengisian minimal (config wisma.isi_minimal_detik, bawaan 3 detik). Bila terdeteksi,
 * permintaan ditolak diam-diam dengan pesan umum (tanpa menyebut alasannya) dan dicatat di log.
 */
final class Jebakan
{
    public const PESAN = 'Permintaan tidak dapat diproses. Muat ulang halaman lalu coba lagi.';

    /** Nama isian jebakan pada formulir biasa (Livewire: properti situsWeb). */
    public const ISIAN = 'situs_web';

    public static function detikMinimal(): int
    {
        return (int) config('wisma.isi_minimal_detik', 3);
    }

    /** Penanda waktu halaman dibuka untuk formulir biasa (_mulai), terenkripsi supaya tidak bisa dipalsukan. */
    public static function penandaMulai(): string
    {
        return Crypt::encryptString((string) now()->timestamp);
    }

    /** @param  int|null  $dibuka  detik Unix saat formulir dibuka; null = tidak diketahui (penanda rusak atau hilang) */
    public static function periksa(?string $isianJebakan, ?int $dibuka, string $jenis, string $kolom = 'aksi'): void
    {
        $minimal = self::detikMinimal();
        $alasan = match (true) {
            trim((string) $isianJebakan) !== '' => 'isian jebakan terisi',
            $minimal > 0 && ($dibuka === null || now()->timestamp - $dibuka < $minimal) => 'diisi terlalu cepat',
            default => null,
        };
        if ($alasan) {
            Log::notice('Kiriman formulir publik ditolak', ['formulir' => $jenis, 'alasan' => $alasan, 'ip' => request()->ip()]);

            throw ValidationException::withMessages([$kolom => self::PESAN]);
        }
    }

    /** Untuk formulir biasa: isian situs_web dan _mulai dari permintaan. */
    public static function dariPermintaan(Request $request, string $jenis, string $kolom = 'aksi'): void
    {
        try {
            $dibuka = (int) Crypt::decryptString((string) $request->input('_mulai'));
        } catch (Throwable) {
            $dibuka = null;
        }
        self::periksa($request->string(self::ISIAN)->toString(), $dibuka, $jenis, $kolom);
    }
}
