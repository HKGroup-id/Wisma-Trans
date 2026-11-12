<?php

namespace App\Http\Controllers\Staf\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Pola bersama halaman data master: tabel + panel formulir.
 * Formulir dikirim lewat fetch (JSON) sehingga galat tampil tanpa memuat ulang halaman;
 * tanpa JavaScript tetap berjalan sebagai formulir biasa.
 */
abstract class MasterController extends Controller
{
    /** Batas galeri; null berarti tanpa batas (Tipe Kamar). */
    protected ?int $maksFoto = 10;

    protected ?int $maksUkuranFotoKb = 4096;

    /**
     * Selesai menyimpan. Dari halaman formulir (isian _halaman, lihat x-staf.halaman-form): kembali ke daftar $kembali dengan
     * baris $sorot disorot sebentar; dari panel: halaman dimuat ulang oleh skrip, lalu pesan tampil sebagai notifikasi.
     */
    protected function selesai(Request $request, string $pesan, ?string $kembali = null, int|string|null $sorot = null): JsonResponse|RedirectResponse
    {
        $halaman = $kembali !== null && $request->boolean('_halaman');
        $request->session()->flash('status', $pesan);
        if ($halaman && $sorot !== null) {
            $request->session()->flash('sorot', (string) $sorot);
        }
        if ($request->expectsJson()) {
            return response()->json(array_filter(['pesan' => $pesan, 'redirect' => $halaman ? $kembali : null]));
        }

        return $halaman ? redirect($kembali) : back();
    }

    /** Menonaktifkan tidak menghapus data, jadi riwayat transaksi tetap utuh. Sakelar di tabel memakai JSON (bisa diurungkan). */
    protected function balikAktif(Model $model, string $nama, string $kolom = 'is_active'): JsonResponse|RedirectResponse
    {
        $model->update([$kolom => ! $model->{$kolom}]);
        $pesan = $model->{$kolom} ? "{$nama} diaktifkan." : "{$nama} dinonaktifkan.";

        return request()->expectsJson()
            ? response()->json(['aktif' => (bool) $model->{$kolom}, 'pesan' => $pesan])
            : back()->with('status', $pesan);
    }

    /** Sakelar aktif ditolak: pesan galat (JSON 422 untuk sakelar di tabel). */
    protected function tolakAktif(string $pesan): JsonResponse|RedirectResponse
    {
        return request()->expectsJson() ? response()->json(['pesan' => $pesan], 422) : back()->with('error', $pesan);
    }

    /** Aturan validasi galeri: urutan[] berisi "lama:<path>" atau "baru:<indeks foto_baru>". */
    protected function aturanFoto(): array
    {
        return self::aturanGaleri($this->maksFoto, $this->maksUkuranFotoKb);
    }

    /** Dipakai juga oleh FormRequest. */
    public static function aturanGaleri(?int $maksFoto, ?int $maksUkuranKb): array
    {
        $jumlah = $maksFoto ? ['max:'.$maksFoto] : [];

        return [
            'urutan' => ['nullable', 'array', ...$jumlah],
            'urutan.*' => ['string', 'max:255'],
            'foto_baru' => ['nullable', 'array', ...$jumlah],
            'foto_baru.*' => ['image', 'mimes:jpg,jpeg,png,webp', ...($maksUkuranKb ? ['max:'.$maksUkuranKb] : [])],
        ];
    }

    protected function pesanFoto(): array
    {
        return self::pesanGaleri($this->maksFoto, $this->maksUkuranFotoKb);
    }

    public static function pesanGaleri(?int $maksFoto, ?int $maksUkuranKb): array
    {
        return [
            'urutan.max' => 'Maksimal '.$maksFoto.' foto.',
            'foto_baru.max' => 'Maksimal '.$maksFoto.' foto.',
            'foto_baru.*.image' => 'Berkas harus berupa gambar.',
            'foto_baru.*.mimes' => 'Foto harus JPG, PNG, atau WEBP.',
            'foto_baru.*.max' => 'Ukuran foto maksimal '.intdiv((int) $maksUkuranKb, 1024).' MB.',
        ];
    }

    /**
     * Susun galeri sesuai urutan dari formulir. Foto pertama menjadi foto utama.
     * Foto lama yang dibuang ikut dihapus dari penyimpanan.
     *
     * @param  list<string>  $lama
     * @return list<string>
     */
    protected function susunFoto(Request $request, array $lama, string $folder): array
    {
        $baru = $request->file('foto_baru', []);
        // foto_diatur dikirim formulir panel; urutan kosong berarti semua foto dihapus
        $urutan = $request->boolean('foto_diatur') ? $request->input('urutan', []) : null;

        // Tanpa JavaScript: foto lama tetap, foto baru ditambahkan di belakang
        if (! is_array($urutan)) {
            $urutan = array_merge(
                array_map(fn ($p) => "lama:$p", $lama),
                array_map(fn ($i) => "baru:$i", array_keys($baru)),
            );
        }

        $hasil = [];
        foreach ($urutan as $item) {
            [$jenis, $nilai] = array_pad(explode(':', $item, 2), 2, '');
            if ($jenis === 'lama' && in_array($nilai, $lama, true)) {
                $hasil[] = $nilai;
            } elseif ($jenis === 'baru' && isset($baru[(int) $nilai])) {
                $hasil[] = $baru[(int) $nilai]->store($folder, 'public');
            }
        }
        $hasil = array_slice(array_values(array_unique($hasil)), 0, $this->maksFoto);  // null = tanpa batas

        foreach (array_diff($lama, $hasil) as $dibuang) {
            if (str_contains($dibuang, '/') && ! $this->fotoBersama($dibuang)) {
                Storage::disk('public')->delete($dibuang);
            }
        }

        return $hasil;
    }

    /** Foto yang dipakai bersama beberapa data: hanya dilepas dari galeri, berkasnya tidak dihapus. */
    protected function fotoBersama(string $path): bool
    {
        return false;
    }

    /**
     * Data galeri untuk formulir. Nama berkas lama dari data contoh (misalnya std-1.jpg)
     * belum punya berkas, jadi tampil sebagai kotak bernama.
     *
     * @param  list<string>|null  $foto
     * @return list<array{path: string, url: ?string}>
     */
    public static function daftarFoto(?array $foto): array
    {
        return array_map(fn (string $path) => [
            'path' => $path,
            'url' => str_contains($path, '/') && Storage::disk('public')->exists($path) ? asset('storage/'.$path) : null,
        ], $foto ?? []);
    }
}
