<?php

namespace App\Support;

use App\Models\RoomType;
use App\Models\Service;
use App\Services\Reservasi\TambahanKamar;
use Illuminate\Support\Str;

/**
 * Isi bagian "Fasilitas kamar" di halaman detail tipe kamar: tiga kolom (Di dalam kamar, Kamar mandi, Sarapan & tambahan).
 * Satu-satunya tempat aturan pengelompokan fasilitas; Blade hanya menampilkan hasilnya.
 */
class FasilitasKamar
{
    /** Potongan nama fasilitas kamar mandi (tanpa membedakan huruf besar/kecil). */
    public const KATA_KAMAR_MANDI = ['kloset', 'water heater', 'air panas', 'shower', 'wastafel', 'bathtub', 'perlengkapan mandi', 'handuk'];

    /** Nama tampilan dan keterangan untuk fasilitas tertentu (kunci huruf kecil). */
    public const TAMPILAN = [
        'wifi' => ['WiFi gratis', null],
        'water heater' => ['Air panas', 'Water heater'],
        'perlengkapan mandi' => ['Perlengkapan mandi', 'Sabun, sampo, sikat dan pasta gigi'],
    ];

    /**
     * Urutan baris per kolom: potongan nama (huruf kecil) yang didahulukan, sesuai urutan daftar; nama lain menyusul dengan
     * urutan aslinya. Kolom Di dalam kamar: baris Luas selalu terakhir.
     */
    public const URUTAN_DALAM = [['ac'], ['tv'], ['wifi'], ['kulkas'], ['ketel', 'kopi', 'teh'], ['meja']];

    public const URUTAN_MANDI = [['kloset'], ['water heater', 'air panas'], ['shower'], ['perlengkapan mandi'], ['handuk']];

    public static function kamarMandi(string $nama): bool
    {
        return Str::contains(Str::lower($nama), self::KATA_KAMAR_MANDI);
    }

    /**
     * Keunggulan yang berupa benda/fasilitas. Dilewati: sarapan (kolom sendiri), pilihan kasur (kotak info), ukuran ruang
     * (baris Luas), dan fasilitas kamar mandi (kolom kamar mandi hanya dari daftar fasilitas, supaya keunggulan yang
     * bertentangan dengan data fasilitas tidak tampil).
     */
    public static function keunggulanBenda(string $teks): bool
    {
        $t = Str::lower($teks);

        return ! Str::startsWith($t, 'sarapan') && ! Str::contains($t, 'pilihan kasur')
            && ! in_array($t, ['ruang lebih lega', 'ruangan paling luas'], true) && ! self::kamarMandi($teks);
    }

    /**
     * Kolom yang tampil (kolom kosong dilewati).
     *
     * @param  array{extra: ?Service, sarapan: ?Service}  $layanan  hasil TambahanKamar::layanan()
     * @return list<array{judul: string, baris: list<array{teks: string, ket: list<string>, ikon: ?string, fasilitas: ?string}>}>
     */
    public static function kolom(RoomType $tipe, array $layanan): array
    {
        $baris = fn (string $teks, array $ket = [], ?string $ikon = null, ?string $fasilitas = null) => compact('teks', 'ket', 'ikon', 'fasilitas');
        $tampil = function (string $nama) use ($baris) {
            [$teks, $ket] = self::TAMPILAN[Str::lower($nama)] ?? [$nama, null];

            return $baris($teks, array_filter([$ket]), null, $nama);
        };

        [$mandi, $kamar] = $tipe->facilities->partition(fn ($f) => self::kamarMandi($f->name));
        $dalam = $kamar->map(fn ($f) => $tampil($f->name))->values()->all();
        $sudah = $kamar->map(fn ($f) => Str::lower($f->name))->all();
        // Keunggulan benda yang belum ada di fasilitas (nama sama tanpa membedakan huruf tidak dobel, mis. Kulkas mini)
        foreach ($tipe->keunggulan() as $k) {
            if (self::keunggulanBenda($k) && ! in_array(Str::lower($k), $sudah, true)) {
                $dalam[] = $baris($k, [], null, $k);
                $sudah[] = Str::lower($k);
            }
        }
        $dalam = self::urutkan($dalam, self::URUTAN_DALAM);
        if ($luas = $tipe->luasTeks()) {
            $dalam[] = $baris('Luas '.$luas, [], 'luas');
        }

        $sarapan = [$baris('Sarapan '.$tipe->sarapan().' orang', ['Setiap pagi di restoran'], 'sarapan')];
        if ($layanan['extra'] ?? null) {
            $sarapan[] = $baris('Extra bed bisa ditambah', [TambahanKamar::hargaTeks($layanan['extra']), 'Sudah termasuk sarapan 1 orang'], 'extra-bed');
        }
        if ($layanan['sarapan'] ?? null) {
            $sarapan[] = $baris(TambahanKamar::NAMA['sarapan'], [TambahanKamar::hargaTeks($layanan['sarapan'])], 'makanan');
        }

        return array_values(array_filter([
            ['judul' => 'Di dalam kamar', 'baris' => $dalam],
            ['judul' => 'Kamar mandi', 'baris' => self::urutkan($mandi->map(fn ($f) => $tampil($f->name))->values()->all(), self::URUTAN_MANDI)],
            ['judul' => 'Sarapan & tambahan', 'baris' => $sarapan],
        ], fn ($k) => $k['baris'] !== []));
    }

    /** Urutkan baris menurut daftar potongan nama (nama asli fasilitas/keunggulan); yang tidak cocok menyusul, urutan tetap. */
    private static function urutkan(array $baris, array $urutan): array
    {
        $peringkat = function (array $b) use ($urutan) {
            $nama = Str::lower((string) ($b['fasilitas'] ?? $b['teks']));
            foreach ($urutan as $i => $kata) {
                // Kata utuh, supaya "ac" tidak cocok di tengah kata lain
                if (preg_match('/\b('.implode('|', array_map('preg_quote', $kata)).')\b/u', $nama)) {
                    return $i;
                }
            }

            return count($urutan);
        };

        return collect($baris)->values()->sortBy(fn ($b, $i) => [$peringkat($b), $i])->values()->all();
    }
}
