<?php

namespace App\Services\SmartCleaning;

use App\Models\Setting;
use App\Models\StaffAvailability;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Batas beban staf Housekeeping; satu-satunya tempat aturan ini. Selalu dihitung otomatis dari peran:
 *   - multi-role (HK + F&B dan/atau Front Office) → settings hk_max_workload_multirole,
 *   - HK murni                                    → settings hk_max_workload.
 * Tidak ada batas manual per staf per hari; untuk tugas di atas batas, Manager menugaskan manual di Pembagian Tugas.
 * Peran dibaca dari user_roles; Admin, Manager, dan Customer tidak dihitung sebagai peran operasional. Angka batas
 * otomatis hanya ada di settings (diubah lewat halaman Pengaturan), tidak di kode.
 */
class BatasBebanStaf
{
    /** Kunci settings per jenis batas otomatis. */
    public const SETTING = [
        'murni' => 'hk_max_workload',
        'multirole' => 'hk_max_workload_multirole',
    ];

    /** Peran operasional selain Housekeeping yang membuat staf menjadi multi-role, urut tampilan. */
    public const PERAN_LAIN = ['fnb' => 'F&B', 'front_office' => 'Front Office'];

    /** Batas otomatis dari settings; tanpa angka cadangan supaya file SQL yang belum dijalankan langsung ketahuan. */
    public static function otomatis(string $jenis): float
    {
        $nilai = Setting::get(self::SETTING[$jenis]);
        if ($nilai === null || $nilai === '') {
            throw new RuntimeException('Pengaturan '.self::SETTING[$jenis].' belum ada. Isi di Admin > Pengaturan (nilai awal ada di database/sql/struktur-dan-data-tetap.sql).');
        }

        return (float) str_replace(',', '.', (string) $nilai);
    }

    /** Peran operasional lain yang dimiliki staf, misalnya ['F&B', 'Front Office']; kosong berarti HK murni. */
    public static function peranLain(User $staf): array
    {
        $staf->loadMissing('roles');
        $kode = $staf->roles->pluck('code');

        return collect(self::PERAN_LAIN)->filter(fn ($label, $c) => $kode->contains($c))->values()->all();
    }

    /**
     * Batas otomatis staf menurut perannya.
     *
     * @return array{batas: float, jenis: string, sumber: string, singkat: string}
     */
    public static function otomatisUntuk(User $staf): array
    {
        $lain = self::peranLain($staf);

        return $lain !== []
            ? ['batas' => self::otomatis('multirole'), 'jenis' => 'multirole', 'sumber' => 'Multi-role (HK + '.implode(' + ', $lain).')', 'singkat' => 'multi-role']
            : ['batas' => self::otomatis('murni'), 'jenis' => 'murni', 'sumber' => 'HK murni', 'singkat' => 'HK murni'];
    }

    /**
     * Batas efektif satu staf. Baris ketersediaannya ($k) tidak mengubah batas.
     *
     * @return array{batas: float, jenis: string, sumber: string, singkat: string}
     */
    public static function dari(User $staf, ?StaffAvailability $k = null): array
    {
        return self::otomatisUntuk($staf);
    }

    /**
     * Batas efektif satu staf pada tanggal itu.
     *
     * @return array{0: float, 1: string} batas dan sumbernya
     */
    public static function untuk(User $staf, Carbon $tanggal): array
    {
        $b = self::dari($staf);

        return [$b['batas'], $b['sumber']];
    }

    /**
     * Batas efektif banyak staf sekaligus (tanpa query per staf).
     *
     * @param  Collection<int, User>  $staf  sebaiknya sudah memuat roles
     * @param  Collection<int, StaffAvailability>  $ketersediaan  kunci user_id
     * @return array<int, array{batas: float, jenis: string, sumber: string, singkat: string}>
     */
    public static function untukBanyak(Collection $staf, Collection $ketersediaan): array
    {
        return $staf->mapWithKeys(fn (User $u) => [$u->id => self::dari($u, $ketersediaan[$u->id] ?? null)])->all();
    }
}
