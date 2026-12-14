<?php

namespace App\Support;

use App\Models\Reservation;
use App\Services\Reservasi\DetailMenginap;
use App\Services\Reservasi\ReservasiService;
use GdImage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Kartu reservasi untuk diunduh tamu (PNG potret 1080 x 1600 px) dan disimpan di galeri HP, lalu ditunjukkan ke
 * resepsionis saat check-in. Dari atas ke bawah: pita "Wisma Trans · Kartu Reservasi", QR besar (isi sama persis dengan
 * QR di halaman, QrReservasi::url), kode reservasi dan token, rincian (pemesan, instansi, check-in, check-out, kamar),
 * instruksi, peringatan agar kartu tidak dibagikan, lalu kaki berisi nomor resepsionis dan alamat website.
 *
 * Akses mengikuti QR: pemanggil (ReservasiTamuController::kartuQr) memastikan token cocok dan QrReservasi::boleh($r).
 * Gambar dibuat saat diminta dengan GD dan font DejaVu bawaan dompdf, tidak disimpan di storage.
 */
final class KartuQrReservasi
{
    public const LEBAR = 1080;

    public const TINGGI = 1600;

    private const QR_MAKS = 500;

    private const MARGIN = 110;

    /** Warna tema aplikasi (resources/css/app.css, @theme). */
    private const WARNA = [
        'latar' => '#FFFDF6',   // cream-50
        'pita' => '#4E3423',    // brown-800
        'aksen' => '#B5714A',   // clay-500
        'aksenTua' => '#9C5D3B', // clay-600
        'garis' => '#E5DCC6',   // cream-300
        'kaki' => '#F1E4CE',    // cream-200
        'teks' => '#37281C',    // ink-900
        'redup' => '#96826A',   // ink-500
        'terang' => '#FFFDF6',  // cream-50
        'putih' => '#FFFFFF',
    ];

    public const INSTRUKSI = 'Tunjukkan kartu ini ke resepsionis saat check-in. Pindai QR untuk memesan makanan atau laundry selama menginap.';

    public const PERINGATAN = 'Jangan bagikan kartu ini selain kepada tamu yang menginap bersama Anda.';

    private GdImage $img;

    /** @var array<string, int> */
    private array $warna = [];

    public static function namaBerkas(Reservation $r): string
    {
        return 'Kartu-Reservasi-'.$r->reservation_code.'.png';
    }

    /** Biner PNG kartu reservasi. */
    public function png(Reservation $r): string
    {
        $r->loadMissing('customer', 'institution', 'rooms.roomType', 'rooms.room');
        $this->img = imagecreatetruecolor(self::LEBAR, self::TINGGI);
        imagealphablending($this->img, true);
        foreach (self::WARNA as $nama => $hex) {
            $this->warna[$nama] = imagecolorallocate($this->img, ...sscanf($hex, '#%02x%02x%02x'));
        }
        imagefilledrectangle($this->img, 0, 0, self::LEBAR, self::TINGGI, $this->warna['latar']);

        $this->pitaAtas();
        $y = $this->qr($r, 286);
        $y = $this->kodeDanToken($r, $y + 36);
        $y = $this->rincian($r, $y + 26);
        $this->instruksi($y + 22);
        $this->kaki();

        ob_start();
        imagepng($this->img, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($this->img);

        return $png;
    }

    private function pitaAtas(): void
    {
        imagefilledrectangle($this->img, 0, 0, self::LEBAR, 236, $this->warna['pita']);
        imagefilledrectangle($this->img, 0, 236, self::LEBAR, 248, $this->warna['aksen']);
        $this->tulisTengah(Str::upper((string) config('wisma.nama', 'Wisma Trans')), 92, 30, 'tebal', 'terang', 6);
        $this->tulisTengah('Kartu Reservasi', 176, 60, 'tebal', 'terang');
    }

    /** QR dari QrReservasi::png, diperkecil tanpa penghalusan ke kelipatan ukuran modul supaya tetap tajam. */
    private function qr(Reservation $r, int $atas): int
    {
        $sumber = imagecreatefromstring(QrReservasi::png($r, 10));
        if (! $sumber) {
            throw new RuntimeException('QR reservasi tidak dapat dibuat.');
        }
        $asli = imagesx($sumber);
        $modul = intdiv($asli, 10);
        $sisi = max($modul, intdiv(self::QR_MAKS, $modul) * $modul);
        $panel = $sisi + 40;
        $kiri = intdiv(self::LEBAR - $panel, 2);

        $this->kotakBulat($kiri, $atas, $kiri + $panel, $atas + $panel, 24, 'garis');
        $this->kotakBulat($kiri + 2, $atas + 2, $kiri + $panel - 2, $atas + $panel - 2, 22, 'putih');
        imagecopyresized($this->img, $sumber, $kiri + 20, $atas + 20, 0, 0, $sisi, $sisi, $asli, $asli);
        imagedestroy($sumber);

        return $atas + $panel;
    }

    private function kodeDanToken(Reservation $r, int $y): int
    {
        $this->tulisTengah($r->reservation_code, $y + 52, 54, 'tebal', 'teks');
        $label = 'TOKEN  ';
        $token = TokenAkses::tampil($r->access_token);
        $lebarLabel = $this->lebar($label, 22, 'tebal');
        $lebarToken = $this->lebar($token, 34, 'tebal');
        $x = intdiv(self::LEBAR - $lebarLabel - $lebarToken, 2);
        $this->tulis($label, $x, $y + 102, 22, 'tebal', 'redup');
        $this->tulis($token, $x + $lebarLabel, $y + 104, 34, 'tebal', 'aksenTua');

        return $y + 120;
    }

    private function rincian(Reservation $r, int $y): int
    {
        imagefilledrectangle($this->img, self::MARGIN, $y, self::LEBAR - self::MARGIN, $y + 1, $this->warna['garis']);
        $y += 14;
        $baris = array_filter([
            'Pemesan' => (string) $r->customer?->full_name,
            'Instansi' => $r->institution?->name ?? $r->instansiTulis(),
            'Check-in' => $r->masuk() ? PesanWa::tanggal($r->masuk()).', mulai '.ReservasiService::jamCheckIn().' WITA' : null,
            'Check-out' => $r->keluar() ? PesanWa::tanggal($r->keluar()).', paling lambat '.DetailMenginap::jamKeluar().' WITA' : null,
            'Kamar' => self::kamar($r),
        ], fn ($v) => filled($v));

        $kolomNilai = self::MARGIN + 210;
        $lebarNilai = self::LEBAR - self::MARGIN - $kolomNilai;
        foreach ($baris as $label => $nilai) {
            $this->tulis(Str::upper($label), self::MARGIN, $y + 32, 20, 'tebal', 'redup', 2);
            $tinggi = 0;
            foreach ($this->bungkus((string) $nilai, 26, 'biasa', $lebarNilai, 2) as $i => $teks) {
                $this->tulis($teks, $kolomNilai, $y + 33 + $i * 36, 26, 'biasa', 'teks');
                $tinggi = ($i + 1) * 36;
            }
            $y += $tinggi + 16;
        }
        imagefilledrectangle($this->img, self::MARGIN, $y + 4, self::LEBAR - self::MARGIN, $y + 5, $this->warna['garis']);

        return $y + 5;
    }

    private function instruksi(int $y): void
    {
        $lebar = self::LEBAR - 2 * self::MARGIN;
        $akhir = $y;
        foreach ($this->bungkus(self::INSTRUKSI, 25, 'biasa', $lebar, 3) as $i => $teks) {
            $akhir = $y + 34 + $i * 36;
            $this->tulisTengah($teks, $akhir, 25, 'biasa', 'teks');
        }
        foreach ($this->bungkus(self::PERINGATAN, 19, 'tebal', $lebar + 60, 2) as $i => $teks) {
            $this->tulisTengah($teks, $akhir + 46 + $i * 30, 19, 'tebal', 'aksenTua');
        }
    }

    private function kaki(): void
    {
        $atas = self::TINGGI - 120;
        imagefilledrectangle($this->img, 0, $atas, self::LEBAR, self::TINGGI, $this->warna['kaki']);
        $this->tulisTengah('Resepsionis '.KontakWisma::telepon(), $atas + 52, 26, 'tebal', 'teks');
        $this->tulisTengah((string) preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')), $atas + 92, 22, 'biasa', 'redup');
    }

    /** "Kamar 111, 112 · Deluxe Room" bila nomor kamar sudah ditetapkan, atau "2 Deluxe Room, 1 Standard Room". */
    public static function kamar(Reservation $r): string
    {
        $berlaku = $r->kamarBerlaku();
        $tipe = $berlaku->countBy(fn ($k) => $k->roomType?->name)->map(fn ($n, $t) => "{$n} {$t}")->values()->join(', ');
        $nomor = $berlaku->map(fn ($k) => $k->room?->room_number)->filter()->sort()->values();

        return $nomor->isNotEmpty() && $nomor->count() === $berlaku->count()
            ? 'Kamar '.$nomor->join(', ').' · '.$berlaku->map(fn ($k) => $k->roomType?->name)->unique()->join(', ')
            : $tipe;
    }

    /* ---------------- Gambar dan teks ---------------- */

    private static function font(string $jenis): string
    {
        $berkas = $jenis === 'tebal' ? 'DejaVuSans-Bold.ttf' : 'DejaVuSans.ttf';
        $jalur = base_path('vendor/dompdf/dompdf/lib/fonts/'.$berkas);
        if (! is_file($jalur)) {
            throw new RuntimeException("Font {$berkas} tidak ditemukan.");
        }

        return $jalur;
    }

    /** Ukuran dalam piksel (GD memakai poin pada 96 dpi, jadi px × 0,75). */
    private function lebar(string $teks, int $px, string $jenis, int $spasi = 0): int
    {
        $kotak = imagettfbbox($px * 0.75, 0, self::font($jenis), $teks);

        return (int) abs($kotak[2] - $kotak[0]) + $spasi * max(0, mb_strlen($teks) - 1);
    }

    private function tulis(string $teks, int $x, int $dasar, int $px, string $jenis, string $warna, int $spasi = 0): void
    {
        if ($spasi === 0) {
            imagettftext($this->img, $px * 0.75, 0, $x, $dasar, $this->warna[$warna], self::font($jenis), $teks);

            return;
        }
        foreach (mb_str_split($teks) as $huruf) {
            imagettftext($this->img, $px * 0.75, 0, $x, $dasar, $this->warna[$warna], self::font($jenis), $huruf);
            $x += $this->lebar($huruf, $px, $jenis) + $spasi;
        }
    }

    private function tulisTengah(string $teks, int $dasar, int $px, string $jenis, string $warna, int $spasi = 0): void
    {
        $this->tulis($teks, intdiv(self::LEBAR - $this->lebar($teks, $px, $jenis, $spasi), 2), $dasar, $px, $jenis, $warna, $spasi);
    }

    /**
     * Bungkus teks ke beberapa baris selebar $maks piksel; baris terakhir dipotong dengan elipsis bila masih tersisa.
     *
     * @return list<string>
     */
    private function bungkus(string $teks, int $px, string $jenis, int $maks, int $batasBaris): array
    {
        $baris = [];
        $kini = '';
        foreach (preg_split('/\s+/u', trim($teks)) ?: [] as $kata) {
            $coba = $kini === '' ? $kata : $kini.' '.$kata;
            if ($kini !== '' && $this->lebar($coba, $px, $jenis) > $maks) {
                $baris[] = $kini;
                $kini = $kata;
            } else {
                $kini = $coba;
            }
        }
        if ($kini !== '') {
            $baris[] = $kini;
        }
        if (count($baris) > $batasBaris) {
            $baris = array_slice($baris, 0, $batasBaris);
            $baris[$batasBaris - 1] .= '…';
        }

        return array_map(function (string $b) use ($px, $jenis, $maks) {
            while (mb_strlen($b) > 1 && $this->lebar($b, $px, $jenis) > $maks) {
                $b = mb_substr(rtrim($b, '…'), 0, -1).'…';
            }

            return $b;
        }, $baris);
    }

    private function kotakBulat(int $x1, int $y1, int $x2, int $y2, int $r, string $warna): void
    {
        $w = $this->warna[$warna];
        imagefilledrectangle($this->img, $x1 + $r, $y1, $x2 - $r, $y2, $w);
        imagefilledrectangle($this->img, $x1, $y1 + $r, $x2, $y2 - $r, $w);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($this->img, $cx, $cy, $r * 2, $r * 2, $w);
        }
    }
}
