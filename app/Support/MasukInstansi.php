<?php

namespace App\Support;

use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Js;

/**
 * Masuk sebelum mengisi pengajuan instansi (PIC wajib masuk, sama seperti pemesanan kamar). Isi event buka-akun untuk
 * jendela masuk (partials/auth-modal) dengan konteks 'instansi' (tombol Ajukan dan halaman /instansi) atau
 * 'instansi-kirim' (tombol Kirim pengajuan, cadangan bila jendela ditutup), dan ringkasan pengajuan.
 */
class MasukInstansi
{
    public const KONTEKS = 'instansi';

    public const KONTEKS_KIRIM = 'instansi-kirim';

    /**
     * Query /instansi dari pencarian kamar yang sedang dipilih (formulir membaca masuk, keluar, kamar, peserta).
     *
     * @param  list<array{dewasa: int, anak: int}>|null  $susunan  PencarianInap::susunan
     */
    public static function query(?string $masuk, ?string $keluar, ?array $susunan = null): array
    {
        if (! self::tanggal($masuk) || ! self::tanggal($keluar)) {
            return [];
        }
        $susunan = $susunan ?: [];

        return array_filter([
            'masuk' => $masuk,
            'keluar' => $keluar,
            'kamar' => count($susunan) ?: null,
            'peserta' => array_sum(array_map(fn ($k) => (int) $k['dewasa'] + (int) $k['anak'], $susunan)) ?: null,
        ]);
    }

    /**
     * Kotak ringkasan di jendela masuk: nama instansi (bila diisi), "20–22 Okt 2026 · 2 malam · 3 kamar · 6 tamu", dan
     * "Tidak ada pembayaran sekarang". Null tanpa tanggal yang benar (kotak disembunyikan).
     *
     * @return array{instansi: ?string, rincian: string, catatan: string}|null
     */
    public static function ringkasan(mixed $nama, mixed $masuk, mixed $keluar, mixed $kamar = null, mixed $peserta = null): ?array
    {
        $m = self::tanggal($masuk);
        $k = self::tanggal($keluar);
        if (! $m || ! $k || $k->lte($m)) {
            return null;
        }
        $kamar = is_numeric($kamar) ? (int) $kamar : 0;
        $peserta = is_numeric($peserta) ? (int) $peserta : 0;
        $nama = is_string($nama) ? mb_substr(trim($nama), 0, 150) : '';

        return [
            'instansi' => $nama !== '' ? $nama : null,
            'rincian' => implode(' · ', array_filter([
                ReservasiService::rentang($m, $k),
                $m->diffInDays($k).' malam',
                $kamar > 0 ? $kamar.' kamar' : null,
                $peserta > 0 ? $peserta.' tamu' : null,
            ])),
            'catatan' => 'Tidak ada pembayaran sekarang',
        ];
    }

    /** Isi event buka-akun: masuk, kembali ke /instansi (dengan pilihan tanggal/kamar/tamu), konteks instansi. */
    public static function buka(array $query = [], ?string $kembali = null, ?string $nama = null): array
    {
        return [
            'mode' => 'masuk',
            'kembali' => $kembali ?? route('instansi', $query),
            'konteks' => self::KONTEKS,
            'ringkasan' => self::ringkasan($nama, $query['masuk'] ?? null, $query['keluar'] ?? null, $query['kamar'] ?? null, $query['peserta'] ?? null),
        ];
    }

    /**
     * Atribut @click.prevent untuk tombol/tautan ke /instansi: tamu belum masuk membuka jendela masuk di halaman itu.
     * Kosong bila sudah masuk, sehingga tautannya biasa (href tetap /instansi, juga tanpa JavaScript).
     */
    public static function klik(array $query = []): string
    {
        if (Auth::check()) {
            return '';
        }

        return ' @click.prevent="'.e("\$dispatch('buka-akun', ".Js::from(self::buka($query)).')').'" data-masuk-instansi-dulu';
    }

    private static function tanggal(mixed $nilai): ?CarbonImmutable
    {
        if (! is_string($nilai) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai)) {
            return null;
        }
        $t = CarbonImmutable::createFromFormat('!Y-m-d', $nilai);

        return $t && $t->format('Y-m-d') === $nilai ? $t : null;
    }
}
