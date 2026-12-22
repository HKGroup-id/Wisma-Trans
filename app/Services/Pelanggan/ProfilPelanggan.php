<?php

namespace App\Services\Pelanggan;

use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Support\SegmenPelanggan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Profil satu pelanggan (CRM), dibuat sederhana untuk kartu profil tamu (Check-in, Reservasi Langsung, Detail reservasi):
 * segmen (Perorangan/Instansi, SegmenPelanggan), jumlah kunjungan selesai, label "Tamu baru" / "Kunjungan ke-N", tanggal
 * terakhir menginap, dan kamar yang paling sering ditempati (kamar langganan: diusulkan di Check-in dan diutamakan saat
 * pemesanan online bila tipe dan jenis kasurnya sama serta kosong). Nilai dihitung saat query lalu di-cache 10 menit; cache
 * dihapus saat check-out (CheckOutService) dan saat pengajuan instansi disetujui.
 *
 * Kunjungan = reservasi berstatus checked_out. Kunjungan pribadi: reservasi perorangan, atau reservasi instansi dengan satu
 * kamar (PIC menginap sendiri untuk dinas); dipakai untuk label kunjungan, terakhir menginap, dan kamar langganan.
 * Profil instansi (untukInstansi): jumlah kunjungan dan terakhir menginap menurut aturan hitung HitunganPelanggan
 * (reservasi atas nama instansi, dari PIC mana pun). Angka Daftar Pelanggan dan Laporan Pelanggan juga memakai
 * HitunganPelanggan.
 */
class ProfilPelanggan
{
    public const MENIT_CACHE = 10;

    /** Batas "tamu berulang" di penyaring Daftar Pelanggan. */
    public const MIN_KUNJUNGAN = 2;

    public static function kunci(int $customerId): string
    {
        return 'profil-pelanggan:'.$customerId;
    }

    public static function kunciInstansi(int $institutionId): string
    {
        return 'profil-instansi:'.$institutionId;
    }

    public static function lupakan(int $customerId, ?int $institutionId = null): void
    {
        Cache::forget(self::kunci($customerId));
        if ($institutionId) {
            Cache::forget(self::kunciInstansi($institutionId));
        }
    }

    /** Kunjungan pribadi: reservasi perorangan (SegmenPelanggan), atau reservasi instansi dengan satu kamar. Bernilai 1 atau 0. */
    public static function sqlPribadi(string $r = 'r'): string
    {
        return '(CASE WHEN ('.SegmenPelanggan::ekspresiReservasi($r).') = 0'
            ." OR (SELECT COUNT(*) FROM reservation_rooms rkp WHERE rkp.reservation_id = {$r}.id AND rkp.status NOT IN ('moved', 'cancelled')) = 1"
            .' THEN 1 ELSE 0 END)';
    }

    public static function pribadi(Reservation $r): bool
    {
        return ! $r->instansi() || $r->kamarBerlaku()->count() === 1;
    }

    /* ---------- Profil pelanggan ---------- */

    /**
     * @return array{
     *     segmen: array{b2b: bool, label: string, instansi: int, pribadi: int, rincian: string},
     *     kunjungan: array{jumlah: int, terakhir: ?string, pribadi: int, rombongan: int, terakhir_pribadi: ?string},
     *     kamar: ?array{id: int, nomor: string, tipe_id: int, kasur: string, jumlah: int}
     * }
     */
    public function untuk(Customer $c): array
    {
        return Cache::remember(self::kunci($c->id), now()->addMinutes(self::MENIT_CACHE), fn () => $this->susun($c->id));
    }

    private function susun(int $id): array
    {
        $b2b = (bool) DB::table('customers as c')->where('c.id', $id)->selectRaw(SegmenPelanggan::ekspresiPelanggan('c').' AS b2b')->value('b2b');
        $kunjungan = $this->kunjungan($id);
        $pribadi = $kunjungan->where('pribadi', 1);
        $instansi = $kunjungan->where('b2b', 1)->count();

        return [
            'segmen' => [
                'b2b' => $b2b,
                'label' => $b2b ? 'Instansi' : 'Perorangan',
                'instansi' => $instansi,
                'pribadi' => $kunjungan->count() - $instansi,
                'rincian' => self::rincianSegmen($b2b, $instansi, $kunjungan->count() - $instansi),
            ],
            'kunjungan' => [
                'jumlah' => $kunjungan->count(),
                'terakhir' => $kunjungan->max('keluar'),
                'pribadi' => $pribadi->count(),
                'rombongan' => $kunjungan->count() - $pribadi->count(),
                'terakhir_pribadi' => $pribadi->max('keluar'),
            ],
            'kamar' => $this->kamarLangganan($pribadi->pluck('id')->all()),
        ];
    }

    /**
     * Kamar langganan = kamar yang PALING SERING ditempati pada kunjungan pribadi: baris checked_out, atau kamar lama
     * yang dipindah (moved). Jumlah dihitung per reservasi (kamar yang sama dua kali dalam satu reservasi dihitung satu).
     * Seri: kamar yang paling akhir ditempati (waktu keluar, lalu id baris terbesar). Null tanpa kunjungan pribadi.
     */
    private function kamarLangganan(array $reservasiIds): ?array
    {
        if ($reservasiIds === []) {
            return null;
        }
        $terpilih = DB::table('reservation_rooms as rr')->join('rooms as rm', 'rm.id', '=', 'rr.room_id')
            ->whereIn('rr.reservation_id', $reservasiIds)->whereIn('rr.status', ['checked_out', 'moved'])
            ->get(['rr.id', 'rr.reservation_id', 'rr.check_out_date', 'rr.actual_check_out_at', 'rr.room_type_id', 'rm.id AS room_id', 'rm.room_number', 'rm.bed_type'])
            ->groupBy('room_id')
            ->map(fn ($baris) => [
                'jumlah' => $baris->pluck('reservation_id')->unique()->count(),
                'terakhir' => $baris->sortByDesc(fn ($k) => [(string) ($k->actual_check_out_at ?? $k->check_out_date), $k->id])->first(),
            ])
            ->sortByDesc(fn ($k) => [$k['jumlah'], (string) ($k['terakhir']->actual_check_out_at ?? $k['terakhir']->check_out_date), $k['terakhir']->id])
            ->first();

        if (! $terpilih) {
            return null;
        }
        $k = $terpilih['terakhir'];

        return [
            'id' => (int) $k->room_id, 'nomor' => (string) $k->room_number, 'tipe_id' => (int) $k->room_type_id,
            'kasur' => (string) $k->bed_type, 'jumlah' => (int) $terpilih['jumlah'],
        ];
    }

    /** "Instansi (3 kunjungan instansi, 1 kunjungan pribadi)" */
    public static function rincianSegmen(bool $b2b, int $instansi, int $pribadi): string
    {
        if (! $b2b) {
            return 'Perorangan';
        }
        if ($instansi + $pribadi === 0) {
            return 'Instansi (narahubung instansi, belum ada kunjungan selesai)';
        }

        return "Instansi ({$instansi} kunjungan instansi, {$pribadi} kunjungan pribadi)";
    }

    /* ---------- Profil instansi ---------- */

    /**
     * Profil ringkas satu instansi (kartu profil instansi): kunjungan = reservasi atas nama instansi itu yang sudah
     * check-out, dari PIC mana pun (HitunganPelanggan), beserta malam, terakhir menginap, dan belanja.
     *
     * @return array{kunjungan: int, malam: int, terakhir: ?string, belanja: float}
     */
    public function untukInstansi(Institution $i): array
    {
        return Cache::remember(self::kunciInstansi($i->id), now()->addMinutes(self::MENIT_CACHE), fn () => HitunganPelanggan::ringkasInstansi($i->id));
    }

    /** Kunjungan selesai pelanggan ini: tanggal keluar, segmen, dan apakah kunjungan pribadi. */
    private function kunjungan(int $customerId): Collection
    {
        return DB::table('reservations as r')->join('reservation_rooms as rr', 'rr.reservation_id', '=', 'r.id')
            ->where('r.customer_id', $customerId)->where('r.status', 'checked_out')->whereIn('rr.status', ['checked_out', 'moved'])
            ->groupBy('r.id')
            ->selectRaw('r.id, MAX(rr.check_out_date) AS keluar, MAX('.SegmenPelanggan::ekspresiReservasi('r').') AS b2b, MAX('.self::sqlPribadi('r').') AS pribadi')
            ->get()->map(function ($k) {
                $k->b2b = (int) $k->b2b;
                $k->pribadi = (int) $k->pribadi;

                return $k;
            });
    }

    /* ---------- Bantuan tampilan ---------- */

    /** "Tamu baru" untuk kunjungan pertama, selebihnya "Kunjungan ke-N"; "(pribadi)" bila pelanggan juga datang bersama rombongan. */
    public static function labelKunjungan(int $ke, bool $pribadi = false): string
    {
        return ($ke <= 1 ? 'Tamu baru' : "Kunjungan ke-{$ke}").($pribadi ? ' (pribadi)' : '');
    }

    /** Label kunjungan berikutnya untuk pelanggan dengan profil $p (misalnya di Reservasi Langsung). */
    public static function labelBerikutnya(array $p): string
    {
        return self::labelKunjungan($p['kunjungan']['pribadi'] + 1, $p['kunjungan']['rombongan'] > 0);
    }

    /** Urutan kunjungan pribadi reservasi ini: kunjungan pribadi selesai lain yang masuk lebih dulu, ditambah satu. */
    public function kunjunganKe(Reservation $r): int
    {
        $masuk = $r->masuk()?->toDateString() ?? today()->toDateString();

        return DB::table('reservations as x')->where('x.customer_id', $r->customer_id)->where('x.status', 'checked_out')->where('x.id', '!=', $r->id)
            ->whereRaw(self::sqlPribadi('x').' = 1')
            ->whereRaw("(SELECT MIN(y.check_in_date) FROM reservation_rooms y WHERE y.reservation_id = x.id AND y.status IN ('checked_out', 'moved')) < ?", [$masuk])
            ->count() + 1;
    }
}
