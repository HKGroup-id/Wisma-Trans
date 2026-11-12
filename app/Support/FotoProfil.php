<?php

namespace App\Support;

use App\Models\User;
use GdImage;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Foto profil akun (users.photo berisi nama berkas saja, berkasnya di disk public folder avatars/).
 * Gambar diproses dengan GD bawaan PHP: dipotong tengah menjadi persegi, diperkecil ke 400x400, lalu disimpan ulang
 * sebagai WebP kualitas 85 (JPG bila GD tanpa WebP). Menyimpan ulang sekaligus membuang data EXIF.
 */
class FotoProfil
{
    public const DISK = 'public';

    public const FOLDER = 'avatars';

    public const SISI = 400;

    public const SISI_MIN = 200;

    public const MAKS_KB = 2048;

    public const PESAN = 'Foto harus JPG, PNG, atau WebP, maksimal 2 MB.';

    /** Aturan validasi unggahan (Livewire WithFileUploads). */
    public static function aturan(): array
    {
        return ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.self::MAKS_KB,
            'dimensions:min_width='.self::SISI_MIN.',min_height='.self::SISI_MIN];
    }

    public static function pesan(string $isian): array
    {
        return collect(['required', 'file', 'uploaded', 'mimes', 'mimetypes', 'max'])
            ->mapWithKeys(fn ($r) => ["$isian.$r" => self::PESAN])
            ->put("$isian.dimensions", 'Foto minimal '.self::SISI_MIN.'×'.self::SISI_MIN.' piksel.')
            ->all();
    }

    public static function path(string $berkas): string
    {
        return self::FOLDER.'/'.$berkas;
    }

    public static function url(?string $berkas): ?string
    {
        return $berkas && Storage::disk(self::DISK)->exists(self::path($berkas))
            ? asset('storage/'.self::path($berkas))
            : null;
    }

    /** Simpan isi gambar sebagai foto profil pengguna; berkas lama dihapus. Mengembalikan nama berkas baru. */
    public static function simpan(User $user, string $isi): string
    {
        [$data, $ekstensi] = self::proses($isi);
        $berkas = Str::uuid().'.'.$ekstensi;
        Storage::disk(self::DISK)->put(self::path($berkas), $data);

        $lama = $user->photo;
        $user->forceFill(['photo' => $berkas])->save();
        if ($lama && $lama !== $berkas) {
            Storage::disk(self::DISK)->delete(self::path($lama));
        }

        return $berkas;
    }

    public static function hapus(User $user): void
    {
        if ($user->photo) {
            Storage::disk(self::DISK)->delete(self::path($user->photo));
        }
        $user->forceFill(['photo' => null])->save();
    }

    /**
     * Foto Google dipakai satu kali saat akun dibuat atau dihubungkan, hanya bila belum ada foto (foto unggahan
     * pengguna tidak ditimpa). Hanya dari googleusercontent.com; gagal apa pun diabaikan.
     */
    public static function dariGoogle(User $user, ?string $url): void
    {
        if ($user->photo || ! $url) {
            return;
        }
        try {
            $host = (string) parse_url($url, PHP_URL_HOST);
            if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! Str::endsWith($host, '.googleusercontent.com')) {
                return;
            }
            // Avatar Google bawaan 96px: minta 400px
            $url = preg_match('/=s\d+(-c)?$/', $url) ? preg_replace('/=s\d+(-c)?$/', '=s'.self::SISI.'-c', $url) : $url;
            $respons = Http::timeout(5)->get($url);
            if ($respons->successful() && strlen($respons->body()) <= 5 * 1024 * 1024) {
                self::simpan($user, $respons->body());
            }
        } catch (Throwable $e) {
            Log::info('Foto Google tidak dapat disimpan', ['user' => $user->id, 'pesan' => $e->getMessage()]);
        }
    }

    /** @return array{0: string, 1: string} isi berkas hasil proses dan ekstensinya */
    private static function proses(string $isi): array
    {
        $asal = @imagecreatefromstring($isi);
        if (! $asal instanceof GdImage) {
            throw new \InvalidArgumentException('Berkas bukan gambar yang dapat dibaca.');
        }
        $asal = self::tegakkan($asal, $isi);

        // Potong tengah menjadi persegi, lalu perkecil (atau perbesar sedikit untuk foto Google kecil) ke 400x400
        $w = imagesx($asal);
        $h = imagesy($asal);
        $sisi = min($w, $h);
        $hasil = imagecreatetruecolor(self::SISI, self::SISI);
        imagealphablending($hasil, false);
        imagesavealpha($hasil, true);
        imagefill($hasil, 0, 0, imagecolorallocatealpha($hasil, 255, 255, 255, 127));
        imagecopyresampled($hasil, $asal, 0, 0, intdiv($w - $sisi, 2), intdiv($h - $sisi, 2), self::SISI, self::SISI, $sisi, $sisi);

        ob_start();
        if (function_exists('imagewebp')) {
            imagewebp($hasil, null, 85);
            $ekstensi = 'webp';
        } else {
            // JPG tanpa transparansi: latar putih
            $putih = imagecreatetruecolor(self::SISI, self::SISI);
            imagefill($putih, 0, 0, imagecolorallocate($putih, 255, 255, 255));
            imagecopy($putih, $hasil, 0, 0, 0, 0, self::SISI, self::SISI);
            imagejpeg($putih, null, 85);
            $ekstensi = 'jpg';
        }

        return [(string) ob_get_clean(), $ekstensi];
    }

    /** Foto kamera HP sering tersimpan miring dengan tanda Orientation di EXIF; EXIF dibuang, jadi putar dulu. */
    private static function tegakkan(GdImage $gambar, string $isi): GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($isi, "\xFF\xD8")) {
            return $gambar;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($isi));
        $sudut = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $sudut ? (imagerotate($gambar, $sudut, 0) ?: $gambar) : $gambar;
    }
}
