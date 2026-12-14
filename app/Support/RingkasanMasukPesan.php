<?php

namespace App\Support;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Js;

/**
 * Ringkasan pilihan kamar di jendela masuk (auth-modal, konteks 'pesan'), dari data yang sudah dihitung pemanggil
 * (bar-pilihan: PilihKamarTamu::ringkasanPilihan; halaman pesan: PesanKamar). Harga tidak dihitung ulang di sini.
 */
class RingkasanMasukPesan
{
    /**
     * @param  list<string>  $judulKamar  satu judul per kamar, mis. "Standard Room · Double Bed"
     * @return array{kamar: string, rincian: string, total: string}
     */
    public static function susun(array $judulKamar, string $rentang, int $malam, string $tamu, float $total): array
    {
        $kamar = collect($judulKamar)->countBy()->map(fn ($n, $judul) => $judul.' × '.$n)->implode(', ');

        return [
            'kamar' => $kamar,
            'rincian' => implode(' · ', array_filter([$rentang, max(1, $malam).' malam', $tamu])),
            'total' => 'Rp'.number_format($total, 0, ',', '.'),
        ];
    }

    /**
     * Isi @click tombol "Lanjutkan pemesanan" (bar-pilihan dan kotak pesan detail kamar) untuk tamu yang belum masuk:
     * membuka jendela masuk dengan konteks 'pesan' dan kembali ke urlLanjut. Null bila sudah masuk atau pilihan belum siap,
     * sehingga tombolnya tautan biasa. href tetap urlLanjut, jadi tanpa JavaScript tamu dibawa ke halaman pesan.
     *
     * @param  array  $r  PilihKamarTamu::ringkasanPilihan()
     */
    public static function klikLanjut(array $r): ?string
    {
        if (! $r['urlLanjut'] || Auth::check()) {
            return null;
        }

        return "\$dispatch('buka-akun', ".Js::from([
            'mode' => 'masuk',
            'kembali' => $r['urlLanjut'],
            'konteks' => 'pesan',
            'ringkasan' => self::susun(array_column($r['kamar'], 'judul'), $r['rentang'], $r['malam'], $r['sekarang'], $r['total']),
        ]).')';
    }
}
