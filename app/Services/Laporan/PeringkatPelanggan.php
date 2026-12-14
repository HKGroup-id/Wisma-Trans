<?php

namespace App\Services\Laporan;

use App\Models\Customer;
use App\Models\Institution;
use Illuminate\Support\Collection;

/**
 * Peringkat pelanggan dan instansi dalam satu periode: pendapatan diakui (baris nota dalam periode, sama dengan
 * halaman Pendapatan), jumlah kunjungan (reservasi yang menginap dalam periode), dan malam kamar.
 * Aturan hitung sama dengan Daftar Pelanggan (HitunganPelanggan): bagian B2C dihitung ke orangnya, bagian B2B ke
 * instansinya, jadi PIC hanya membawa urusan pribadinya dan setiap reservasi/nota dihitung satu kali.
 */
class PeringkatPelanggan
{
    public function __construct(private LaporanPendapatan $pendapatan, private LaporanHunian $hunian) {}

    /** Orang (hanya bagian B2C). @return Collection<int, array{id: int, nama: string, pendapatan: float, kunjungan: int, malam: int}> */
    public function pelanggan(Periode $p, int $jumlah = 10, ?Collection $potongan = null, ?Collection $malam = null): Collection
    {
        $potongan ??= $this->pendapatan->potongan($p);
        $malam ??= $this->hunian->malamTerisi($p);

        return $this->peringkat($potongan->where('b2b', false)->groupBy('pelanggan'), $malam->where('b2b', false)->groupBy('pelanggan'), $jumlah,
            fn ($ids) => Customer::withTrashed()->whereIn('id', $ids)->pluck('full_name', 'id'));
    }

    /** Instansi (hanya bagian B2B). @return Collection<int, array{id: int, nama: string, pendapatan: float, kunjungan: int, malam: int}> */
    public function instansi(Periode $p, int $jumlah = 10, ?Collection $potongan = null, ?Collection $malam = null): Collection
    {
        $potongan ??= $this->pendapatan->potongan($p);
        $malam ??= $this->hunian->malamTerisi($p);

        return $this->peringkat($potongan->where('b2b', true)->whereNotNull('instansi')->groupBy('instansi'),
            $malam->where('b2b', true)->whereNotNull('instansi')->groupBy('instansi'), $jumlah,
            fn ($ids) => Institution::whereIn('id', $ids)->pluck('name', 'id'));
    }

    /**
     * Orang dan instansi dalam satu peringkat (instansi tampil sebagai satu pelanggan).
     *
     * @return Collection<int, array{nama: string, segmen: string, pendapatan: float, kunjungan: int, malam: int}>
     */
    public function gabungan(Periode $p, int $jumlah = 10, ?Collection $potongan = null, ?Collection $malam = null): Collection
    {
        $potongan ??= $this->pendapatan->potongan($p);
        $malam ??= $this->hunian->malamTerisi($p);
        $baris = fn (Collection $x, string $segmen) => $x->map(fn ($r) => ['nama' => $r['nama'], 'segmen' => $segmen] + $r);

        return $baris($this->pelanggan($p, PHP_INT_MAX, $potongan, $malam), 'Perorangan')
            ->concat($baris($this->instansi($p, PHP_INT_MAX, $potongan, $malam), 'Instansi'))
            ->sortByDesc('pendapatan')->take($jumlah)
            ->map(fn ($r) => ['nama' => $r['nama'], 'segmen' => $r['segmen'], 'pendapatan' => $r['pendapatan'], 'kunjungan' => $r['kunjungan'], 'malam' => $r['malam']])
            ->values();
    }

    /** Kunci pemilik satu potongan/malam: "i:<id>" untuk bagian B2B (instansi), "c:<id>" untuk bagian B2C (orang). */
    public static function pemilik(object $x): string
    {
        return $x->b2b && $x->instansi ? 'i:'.$x->instansi : 'c:'.$x->pelanggan;
    }

    private function peringkat(Collection $uang, Collection $inap, int $jumlah, callable $nama): Collection
    {
        $ids = $uang->keys()->merge($inap->keys())->unique()->values();
        $daftar = $nama($ids);

        return $ids->map(fn ($id) => [
            'id' => (int) $id,
            'nama' => $daftar[$id] ?? '—',
            'pendapatan' => (float) ($uang[$id] ?? collect())->sum('nilai'),
            'kunjungan' => ($inap[$id] ?? collect())->pluck('reservasi')->unique()->count(),
            'malam' => ($inap[$id] ?? collect())->count(),
        ])->sortByDesc('pendapatan')->take($jumlah)->values();
    }
}
