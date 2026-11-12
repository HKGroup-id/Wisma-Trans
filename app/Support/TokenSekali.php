<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Token sekali pakai (idempotency key) untuk formulir pembuatan pesanan: dibuat saat halaman dibuka, dikirim bersama
 * formulir, dan setelah pesanan berhasil dibuat ditandai dengan hasilnya (kode dan alamat status). Permintaan kedua dengan
 * token yang sama (klik ganda, Enter berulang, kirim ulang setelah koneksi putus) tidak membuat pesanan baru, tetapi
 * diarahkan ke pesanan yang sudah dibuat. Disimpan di session (tanpa tabel), maksimal MAKS token terakhir.
 */
final class TokenSekali
{
    public const SESSION = 'token_sekali';

    public const MAKS = 30;

    /** Lama token berlaku: 6 jam. */
    public const DETIK = 6 * 3600;

    public static function buat(string $jenis): string
    {
        $token = Str::random(40);
        $semua = self::semua();
        $semua[$token] = ['jenis' => $jenis, 'dibuat' => time(), 'hasil' => null];
        session()->put(self::SESSION, array_slice($semua, -self::MAKS, preserve_keys: true));

        return $token;
    }

    /** Hasil pesanan yang sudah dibuat dengan token ini: ['kode' => ..., 'url' => ...], atau null. */
    public static function hasil(?string $token): ?array
    {
        if (! $token) {
            return null;
        }

        // Cache lebih dulu: session dua permintaan yang berjalan bersamaan bisa saling menimpa
        return Cache::get('token-sekali:'.$token) ?? self::semua()[$token]['hasil'] ?? null;
    }

    /** Token dikenal session ini dan jenisnya sama (token palsu atau dari formulir lain ditolak). */
    public static function sah(?string $token, string $jenis): bool
    {
        return $token !== null && (self::semua()[$token]['jenis'] ?? null) === $jenis;
    }

    public static function selesai(string $token, string $kode, string $url): void
    {
        Cache::put('token-sekali:'.$token, ['kode' => $kode, 'url' => $url], self::DETIK);
        $semua = self::semua();
        if (isset($semua[$token])) {
            $semua[$token]['hasil'] = ['kode' => $kode, 'url' => $url];
            session()->put(self::SESSION, $semua);
        }
    }

    /**
     * Jalankan aksi pembuatan pesanan sekali untuk token ini. Mengembalikan hasil yang sudah ada (permintaan ulang) atau
     * hasil aksi: callable mengembalikan ['kode' => ..., 'url' => ...]. Permintaan kembar yang datang bersamaan dicegah
     * KunciAksi; yang datang sesudahnya mendapat hasil yang tersimpan.
     *
     * @param  callable(): array{kode: string, url: string}  $aksi
     * @return array{kode: string, url: string, ulang: bool}
     */
    public static function jalankan(string $token, int $detik, callable $aksi, string $kolom = 'aksi'): array
    {
        if ($ada = self::hasil($token)) {
            return $ada + ['ulang' => true];
        }

        return KunciAksi::jalankan('sekali:'.$token, $detik, function () use ($token, $aksi) {
            // Diperiksa lagi setelah memegang kunci: permintaan pertama bisa baru saja selesai
            if ($ada = self::hasil($token)) {
                return $ada + ['ulang' => true];
            }
            $hasil = $aksi();
            self::selesai($token, $hasil['kode'], $hasil['url']);

            return $hasil + ['ulang' => false];
        }, $kolom);
    }

    /** @return array<string, array{jenis: string, dibuat: int, hasil: ?array}> */
    private static function semua(): array
    {
        $semua = session()->get(self::SESSION, []);

        return array_filter(is_array($semua) ? $semua : [], fn ($t) => is_array($t) && ($t['dibuat'] ?? 0) > time() - self::DETIK);
    }
}
