<?php

namespace App\Support;

/**
 * Status kehadiran staf di staff_availabilities tanpa kolom baru: is_available (hadir atau tidak) dan jenis status sebagai
 * awalan di note, misalnya "[Sakit] Demam, surat dokter menyusul". Hadir disimpan tanpa awalan (catatan saja, atau null).
 * Note lama tanpa awalan: is_available false = izin, true = hadir; catatannya tetap. Tidak ada baris = hadir.
 * PembagianTugasService dan Greedy tetap hanya membaca is_available.
 */
final class StatusKehadiran
{
    public const STATUS = ['hadir' => 'Hadir', 'izin' => 'Izin', 'sakit' => 'Sakit', 'libur' => 'Libur', 'cuti' => 'Cuti'];

    /** Panjang note maksimal (kolom note), awalan ikut dihitung. */
    public const MAKS_NOTE = 255;

    public static function label(string $status): string
    {
        return self::STATUS[$status] ?? $status;
    }

    public static function hadir(string $status): bool
    {
        return $status === 'hadir';
    }

    /**
     * Status dan catatan dari satu baris (null = tidak ada baris = hadir).
     *
     * @return array{status: string, catatan: string}
     */
    public static function baca(?bool $tersedia, ?string $note): array
    {
        $note = trim((string) $note);
        if ($tersedia === null) {
            return ['status' => 'hadir', 'catatan' => $note];
        }
        $pola = '/^\[('.implode('|', self::STATUS).')\]\s*(.*)$/su';
        if (preg_match($pola, $note, $m)) {
            $status = array_search($m[1], self::STATUS, true);
            // Awalan yang tidak cocok dengan is_available tidak dipakai: is_available tetap penentu hadir atau tidak
            if (self::hadir($status) === $tersedia) {
                return ['status' => $status, 'catatan' => trim($m[2])];
            }
        }

        return ['status' => $tersedia ? 'hadir' : 'izin', 'catatan' => $note];
    }

    /** Isi note dari status dan catatan: hadir tanpa awalan (null bila tanpa catatan), selain itu "[Label] catatan". */
    public static function susun(string $status, ?string $catatan): ?string
    {
        $catatan = trim((string) $catatan);
        if (self::hadir($status)) {
            return $catatan !== '' ? $catatan : null;
        }

        return trim('['.self::label($status).'] '.$catatan);
    }

    /** Kelompok warna sel: hadir (hijau), izin/sakit (oranye), libur/cuti (abu-abu). */
    public static function nada(string $status): string
    {
        return match ($status) {
            'hadir' => 'hadir',
            'izin', 'sakit' => 'berhalangan',
            default => 'libur',
        };
    }
}
