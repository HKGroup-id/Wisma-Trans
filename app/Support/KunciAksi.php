<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Kunci aksi per objek (Cache::lock) supaya klik ganda, Enter berulang, atau permintaan kembar dari koneksi lambat tidak
 * menjalankan aksi yang sama dua kali bersamaan. Kunci = jenis aksi + id/kode objek, misalnya "batal:reservasi:12".
 *
 * jalankan(): bila kunci sedang dipakai, aksi kedua tidak dijalankan dan pemanggil mendapat galat validasi
 * "Permintaan sedang diproses, mohon tunggu." (Livewire menampilkannya sebagai galat, formulir biasa kembali dengan galat).
 * tunggu(): aksi kedua menunggu aksi pertama selesai lalu tetap dijalankan, untuk aksi yang memakai ulang hasil pertama
 * (misalnya tagihan Midtrans yang sama).
 *
 * Kunci ini lapisan pertama; aksinya sendiri tetap memeriksa keadaan di dalam DB::transaction (lockForUpdate).
 */
final class KunciAksi
{
    public const PESAN = 'Permintaan sedang diproses, mohon tunggu.';

    /**
     * @template T
     *
     * @param  callable(): T  $aksi
     * @return T
     */
    public static function jalankan(string $kunci, int $detik, callable $aksi, string $kolom = 'aksi'): mixed
    {
        $kunciCache = Cache::lock('aksi:'.$kunci, $detik);
        if (! $kunciCache->get()) {
            throw ValidationException::withMessages([$kolom => self::PESAN]);
        }
        try {
            return $aksi();
        } finally {
            $kunciCache->release();
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $aksi
     * @return T
     */
    public static function tunggu(string $kunci, int $detik, callable $aksi, int $tungguDetik = 15, string $kolom = 'aksi'): mixed
    {
        try {
            return Cache::lock('aksi:'.$kunci, $detik)->block($tungguDetik, $aksi);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([$kolom => self::PESAN]);
        }
    }

    /** Kunci sedang dipakai aksi lain (untuk menampilkan keadaan, bukan pengganti jalankan()). */
    public static function sedangDipakai(string $kunci): bool
    {
        $kunciCache = Cache::lock('aksi:'.$kunci, 1);
        if ($kunciCache->get()) {
            $kunciCache->release();

            return false;
        }

        return true;
    }
}
