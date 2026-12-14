<?php

namespace App\Services\Pelanggan;

use App\Support\SegmenPelanggan;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Aturan hitung pelanggan (CRM), satu sumber untuk Daftar Pelanggan, detail Instansi, kartu profil instansi, dan Laporan
 * Pelanggan supaya angkanya sama:
 * - reservasi pribadi (B2C menurut SegmenPelanggan) dihitung ke ORANGNYA (reservations.customer_id);
 * - reservasi atas nama instansi (B2B) dihitung ke INSTANSINYA (reservations.institution_id; reservasi B2B tanpa
 *   institution_id jatuh ke instansi pemesannya, customers.institution_id), bukan ke PIC yang memesan;
 * - setiap reservasi dihitung satu kali. Nota mengikuti aturan yang sama (SegmenPelanggan::ekspresiNota).
 *
 * Kunjungan = reservasi berstatus checked_out; malam = malam kamar yang ditempati (baris checked_out dan moved); terakhir =
 * tanggal keluar terakhir; belanja = pembayaran berhasil dikurangi refund berhasil, dari nota yang tidak batal.
 */
class HitunganPelanggan
{
    /** Ekspresi SQL id instansi pemilik reservasi B2B (alias reservations $r). */
    public static function sqlInstansiReservasi(string $r = 'r'): string
    {
        return "COALESCE({$r}.institution_id, (SELECT cxi.institution_id FROM customers cxi WHERE cxi.id = {$r}.customer_id))";
    }

    /**
     * Kunci pemilik reservasi (alias $r): "i:<id instansi>" untuk reservasi B2B, "c:<id pelanggan>" untuk reservasi pribadi.
     * Sama dengan PeringkatPelanggan::pemilik untuk potongan pendapatan dan malam terisi.
     */
    public static function sqlPemilikReservasi(string $r = 'r'): string
    {
        $instansi = self::sqlInstansiReservasi($r);

        return 'CASE WHEN ('.SegmenPelanggan::ekspresiReservasi($r).") = 1 AND {$instansi} IS NOT NULL THEN CONCAT('i:', {$instansi}) ELSE CONCAT('c:', {$r}.customer_id) END";
    }

    /** Syarat reservasi $r milik orang $c (alias customers): miliknya dan B2C. */
    public static function sqlMilikOrang(string $r, string $c): string
    {
        return "{$r}.customer_id = {$c}.id AND (".SegmenPelanggan::ekspresiReservasi($r).') = 0';
    }

    /** Syarat reservasi $r milik instansi $i (alias institutions): B2B dan instansinya $i. */
    public static function sqlMilikInstansi(string $r, string $i): string
    {
        return '('.SegmenPelanggan::ekspresiReservasi($r).') = 1 AND '.self::sqlInstansiReservasi($r)." = {$i}.id";
    }

    /** Kolom kunjungan, malam, terakhir, dan belanja untuk pemilik dengan syarat reservasi $milik (alias rk) dan nota $nota (alias iv, rv). */
    private static function kolom(string $milik, string $nota): array
    {
        $kamar = "rrk.reservation_id = rk.id AND rrk.status IN ('checked_out', 'moved')";

        return [
            'kunjungan' => "(SELECT COUNT(*) FROM reservations rk WHERE rk.status = 'checked_out' AND {$milik})",
            'malam' => '(SELECT COALESCE(SUM(DATEDIFF(rrk.check_out_date, rrk.check_in_date)), 0) FROM reservation_rooms rrk'
                ." JOIN reservations rk ON {$kamar} WHERE rk.status = 'checked_out' AND {$milik})",
            'terakhir' => "(SELECT MAX(rrk.check_out_date) FROM reservation_rooms rrk JOIN reservations rk ON {$kamar} WHERE rk.status = 'checked_out' AND {$milik})",
            'belanja' => "(SELECT COALESCE(SUM(CASE WHEN pb.transaction_type = 'refund' THEN -pb.amount ELSE pb.amount END), 0) FROM payments pb"
                .' JOIN invoices iv ON iv.id = pb.invoice_id LEFT JOIN reservations rv ON rv.id = iv.reservation_id'
                ." WHERE pb.status = 'success' AND iv.status <> 'cancelled' AND {$nota})",
        ];
    }

    /** Kolom untuk orang (alias customers $c): hanya reservasi dan nota pribadinya. */
    public static function kolomOrang(string $c = 'c'): array
    {
        return self::kolom(self::sqlMilikOrang('rk', $c),
            "iv.customer_id = {$c}.id AND (".SegmenPelanggan::ekspresiNota('iv', 'rv').') = 0');
    }

    /** Kolom untuk instansi (alias institutions $i): reservasi dan nota atas nama instansi itu, dari PIC mana pun. */
    public static function kolomInstansi(string $i = 'ins'): array
    {
        return self::kolom(self::sqlMilikInstansi('rk', $i),
            '('.SegmenPelanggan::ekspresiNota('iv', 'rv').') = 1 AND COALESCE(iv.institution_id, '.self::sqlInstansiReservasi('rv').", (SELECT cxn.institution_id FROM customers cxn WHERE cxn.id = iv.customer_id)) = {$i}.id");
    }

    /**
     * Gabungan baris orang dan instansi (Daftar Pelanggan): jenis (orang/instansi), id, nama, hp (instansi: telepon kantor),
     * email, aktif, kunjungan, malam, terakhir, dan belanja.
     */
    public static function daftar(): Builder
    {
        $o = self::kolomOrang('c');
        $i = self::kolomInstansi('ins');
        $orang = DB::table('customers as c')->whereNull('c.deleted_at')
            ->selectRaw("'orang' AS jenis, c.id, c.full_name AS nama, c.phone AS hp, c.email, c.is_active AS aktif, "
                ."{$o['kunjungan']} AS kunjungan, {$o['malam']} AS malam, {$o['terakhir']} AS terakhir, {$o['belanja']} AS belanja");
        $instansi = DB::table('institutions as ins')
            ->selectRaw("'instansi' AS jenis, ins.id, ins.name AS nama, ins.phone AS hp, ins.email, 1 AS aktif, "
                ."{$i['kunjungan']} AS kunjungan, {$i['malam']} AS malam, {$i['terakhir']} AS terakhir, {$i['belanja']} AS belanja");

        return DB::query()->fromSub($orang->unionAll($instansi), 'p');
    }

    /** @return array{kunjungan: int, malam: int, terakhir: ?string, belanja: float} */
    public static function ringkasOrang(int $customerId): array
    {
        return self::ringkas(DB::table('customers as c')->where('c.id', $customerId), self::kolomOrang('c'));
    }

    /** @return array{kunjungan: int, malam: int, terakhir: ?string, belanja: float} */
    public static function ringkasInstansi(int $institutionId): array
    {
        return self::ringkas(DB::table('institutions as ins')->where('ins.id', $institutionId), self::kolomInstansi('ins'));
    }

    private static function ringkas(Builder $q, array $kolom): array
    {
        $x = $q->selectRaw(collect($kolom)->map(fn ($sql, $nama) => "{$sql} AS {$nama}")->join(', '))->first();

        return ['kunjungan' => (int) ($x->kunjungan ?? 0), 'malam' => (int) ($x->malam ?? 0), 'terakhir' => $x->terakhir ?? null, 'belanja' => (float) ($x->belanja ?? 0)];
    }
}
