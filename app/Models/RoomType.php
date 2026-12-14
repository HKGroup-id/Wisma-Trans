<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

class RoomType extends Model
{
    /**
     * Foto standar kamar di storage/app/public/kamar (dipakai bersama semua tipe, tidak ikut terhapus saat dibuang dari galeri):
     * ruangan/{jenis kasur}.png (tampak dari pintu), kasur/{jenis kasur}.png, fasilitas/*.png, dan condiment/condiment_{kapasitas}.png.
     * Galeri tiap tipe diisi dari database/sql/struktur-dan-data-tetap.sql.
     */
    public const FOLDER_FOTO_STANDAR = 'kamar';

    /** Fasilitas yang sama di semua kamar. */
    public const FOTO_FASILITAS = [
        'kamar/fasilitas/kamar_mandi.png',
        'kamar/fasilitas/shower.png',
        'kamar/fasilitas/perlengkapan_mandi.png',
        'kamar/fasilitas/tv_meja_lemari.png',
        'kamar/fasilitas/kulkas.png',
    ];

    protected $fillable = ['code', 'name', 'description', 'base_price', 'max_capacity', 'photos'];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'photos' => 'array',
        ];
    }

    /** Kamar aktif berluas (area_m2) tipe ini, dihitung sekali per objek; memakai relasi rooms bila sudah dimuat. */
    private ?Collection $kamarBerluas = null;

    private function kamarBerluas(): Collection
    {
        return $this->kamarBerluas ??= ($this->relationLoaded('rooms') ? $this->rooms : $this->rooms()->get(['id', 'room_type_id', 'bed_type', 'area_m2', 'is_active']))
            ->filter(fn ($r) => $r->is_active && $r->area_m2 !== null)->values();
    }

    /** Rentang luas kamar aktif tipe ini: "18–20 m²", "36 m²" bila sama, null bila belum ada data. */
    public function luasTeks(): ?string
    {
        return self::teksLuas($this->kamarBerluas());
    }

    /** Luas kamar aktif tipe ini untuk satu jenis kasur, aturan sama dengan luasTeks(). */
    public function luasKasur(string $bed): ?string
    {
        return self::teksLuas($this->kamarBerluas()->where('bed_type', $bed));
    }

    private static function teksLuas(Collection $kamar): ?string
    {
        if ($kamar->isEmpty()) {
            return null;
        }
        [$min, $maks] = [(float) $kamar->min('area_m2'), (float) $kamar->max('area_m2')];

        return ($min === $maks ? Room::formatLuas($min) : Room::formatLuas($min).'–'.Room::formatLuas($maks)).' m²';
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function facilities(): BelongsToMany
    {
        return $this->belongsToMany(Facility::class, 'room_type_facilities');
    }

    /**
     * URL foto yang berkasnya benar-benar ada, sesuai urutan galeri (foto pertama = utama).
     *
     * @return list<string>
     */
    public function photoUrls(): array
    {
        return collect($this->photos ?? [])
            ->filter(fn ($p) => is_string($p) && str_contains($p, '/') && Storage::disk('public')->exists($p))
            ->map(fn ($p) => asset('storage/'.$p))
            ->values()
            ->all();
    }

    /** Tiga keunggulan per kode tipe untuk kartu di /kamar dan halaman detail; tipe tanpa entri tidak menampilkannya. */
    public const KEUNGGULAN = [
        'STD' => ['Sarapan 2 orang', 'Air panas', 'Kulkas mini'],
        'DLX' => ['Sarapan 2 orang', 'Ruang lebih lega', 'Kulkas mini'],
        'FAM' => ['Sarapan hingga 4 orang', '3 pilihan kasur', 'Kulkas mini'],
        'VIP' => ['Sarapan 2 orang', 'Ruang duduk', 'Ruangan paling luas'],
    ];

    /**
     * Paragraf deskripsi, dipisah baris kosong. Paragraf pertama = deskripsi singkat untuk kartu di luar halaman detail;
     * semua paragraf tampil di bawah judul halaman detail.
     *
     * @return list<string>
     */
    public function paragrafDeskripsi(): array
    {
        $teks = trim(str_replace(["\r\n", "\r"], "\n", (string) $this->description));

        return $teks === '' ? [] : array_values(array_filter(array_map('trim', preg_split('/\n[ \t]*\n/', $teks)), fn ($p) => $p !== ''));
    }

    /** Teks sebelum baris kosong pertama, untuk kartu tipe kamar (daftar kamar dan tempat lain di luar halaman detail). */
    public function deskripsiSingkat(): string
    {
        return $this->paragrafDeskripsi()[0] ?? '';
    }

    /** @return list<string> */
    public function keunggulan(): array
    {
        return self::KEUNGGULAN[strtoupper((string) $this->code)] ?? [];
    }

    /**
     * Aturan kapasitas per kode tipe, satu-satunya tempat aturan ini ditulis (dipakai lewat kapasitasKasur()).
     * Daya tampung dihitung dari TOTAL orang per kamar: dewasa maks = kapasitas jenis kasur (Room::BED_KAPASITAS) dibatasi
     * 'dewasa'; total = dewasa maks + batas anak kasur (Room::BED_ANAK bila ada, dibatasi 'anak'). Slot dewasa boleh diisi
     * anak, slot anak tidak boleh diisi dewasa, dan tiap kamar minimal 1 dewasa, jadi anak maks = total - 1. Extra bed
     * menambah 1 slot dewasa sekaligus 1 total per unit. 'sarapan' hanya untuk teks umum tipe; sarapan termasuk per kamar
     * mengikuti jenis kasurnya (sarapan($kasur) = dewasa maks kasur itu). Tipe tanpa entri: dewasa = kapasitas kasur
     * dibatasi max_capacity, tanpa slot anak tambahan.
     */
    public const ATURAN_KAPASITAS = [
        'STD' => ['dewasa' => 2, 'anak' => 1, 'sarapan' => 2],
        'DLX' => ['dewasa' => 2, 'anak' => 1, 'sarapan' => 2],
        'VIP' => ['dewasa' => 2, 'anak' => 1, 'sarapan' => 2],
        'FAM' => ['dewasa' => 4, 'anak' => 2, 'sarapan' => 4],
    ];

    /** Kecocokan penghuni satu kamar dengan jenis kasur (kecocokan()), urut dari yang terbaik. */
    public const MUAT = 'muat';

    public const MUAT_EXTRA = 'muat-extra';

    public const TIDAK_MUAT = 'tidak-muat';

    public const URUT_KECOCOKAN = [self::MUAT => 0, self::MUAT_EXTRA => 1, self::TIDAK_MUAT => 2];

    /**
     * Kapasitas satu jenis kasur di tipe ini menurut ATURAN_KAPASITAS. Satu-satunya sumber kapasitas kasur; pemakai lain
     * memanggil fungsi ini.
     * - dewasa = min(Room::BED_KAPASITAS, batas dewasa tipe)
     * - total = dewasa + min(Room::BED_ANAK bila ada, batas anak tipe)
     * - anak = total - 1 (slot dewasa boleh diisi anak, minimal 1 dewasa per kamar)
     * Contoh: Standard/Deluxe/VIP semua kasur 3 orang (dewasa maks 2, anak maks 2); Family King 3 (2/2), Triple Single 3 (3/2),
     * Twin Queen 6 (4/5).
     *
     * @return array{dewasa: int, anak: int, total: int}
     */
    public function kapasitasKasur(string $bed): array
    {
        $aturan = $this->aturanKapasitas();
        $dewasa = min(Room::BED_KAPASITAS[$bed] ?? $aturan['dewasa'], $aturan['dewasa']);
        $total = $dewasa + min(Room::BED_ANAK[$bed] ?? $aturan['anak'], $aturan['anak']);

        return ['dewasa' => $dewasa, 'anak' => max(0, $total - 1), 'total' => $total];
    }

    /**
     * Apakah dewasa dan anak muat di kapasitas $k (hasil kapasitasKasur): minimal 1 dewasa, dewasa tidak melebihi dewasa maks,
     * dan jumlah orang tidak melebihi total. Tiap extra bed menambah 1 slot dewasa dan 1 total.
     *
     * @param  array{dewasa: int, total?: int, anak?: int}  $k
     */
    public static function muatBatas(array $k, int $dewasa, int $anak, int $extraBed = 0): bool
    {
        $extraBed = max(0, $extraBed);

        return $dewasa >= 1 && $dewasa <= $k['dewasa'] + $extraBed && $dewasa + $anak <= self::totalBatas($k) + $extraBed;
    }

    /** Extra bed paling sedikit agar tamu muat di kapasitas $k (0 bila sudah muat); null tanpa dewasa. */
    public static function extraPerluBatas(array $k, int $dewasa, int $anak): ?int
    {
        return $dewasa < 1 ? null : max(0, $dewasa - $k['dewasa'], $dewasa + $anak - self::totalBatas($k));
    }

    /** Total orang kapasitas $k; array lama tanpa 'total' dihitung dari anak maks (total = anak + 1, minimal dewasa). */
    public static function totalBatas(array $k): int
    {
        return (int) ($k['total'] ?? max($k['dewasa'], ($k['anak'] ?? 0) + 1));
    }

    /** @return array{dewasa: int, anak: int, sarapan: int} */
    private function aturanKapasitas(): array
    {
        return self::ATURAN_KAPASITAS[strtoupper((string) $this->code)]
            ?? ['dewasa' => (int) $this->max_capacity, 'anak' => 0, 'sarapan' => (int) $this->max_capacity];
    }

    /**
     * Sarapan yang termasuk per kamar. Dengan jenis kasur = dewasa maks kasur itu (Family King 2, Triple Single 3,
     * Twin Queen 4; Standard/Deluxe/VIP 2). Tanpa kasur = aturan tipe (Family 4), hanya untuk teks umum.
     */
    public function sarapan(?string $kasur = null): int
    {
        return $kasur ? $this->kapasitasKasur($kasur)['dewasa'] : $this->aturanKapasitas()['sarapan'];
    }

    /** MUAT tanpa extra bed, MUAT_EXTRA bila cukup ditambah extra bed yang tersedia, atau TIDAK_MUAT. */
    public function kecocokan(string $bed, int $dewasa, int $anak, int $extraTersedia): string
    {
        $perlu = $this->extraPerlu($bed, $dewasa, $anak);

        return match (true) {
            $perlu === 0 => self::MUAT,
            $perlu !== null && $perlu <= $extraTersedia => self::MUAT_EXTRA,
            default => self::TIDAK_MUAT,
        };
    }

    /**
     * Apakah dewasa dan anak muat di jenis kasur ini (muatBatas): minimal 1 dewasa, dewasa <= dewasa maks + extra bed,
     * dewasa + anak <= total + extra bed.
     */
    public function muatKasur(string $bed, int $dewasa, int $anak, int $extraBed = 0): bool
    {
        return self::muatBatas($this->kapasitasKasur($bed), $dewasa, $anak, $extraBed);
    }

    /** Extra bed paling sedikit agar tamu muat: max(0, dewasa - dewasa maks, dewasa + anak - total); null tanpa dewasa. */
    public function extraPerlu(string $bed, int $dewasa, int $anak): ?int
    {
        return self::extraPerluBatas($this->kapasitasKasur($bed), $dewasa, $anak);
    }

    /**
     * Apakah jenis kasur ini (di tipe ini) menampung lebih sedikit orang (total) atau dewasa daripada kapasitas pesanan.
     * Jumlah tamu tidak disimpan, jadi Check-in dan pindah kamar membandingkan dengan kapasitas kasur yang dipesan.
     *
     * @param  array{dewasa: int, anak?: int, total?: int}  $pesanan
     */
    public function kurangDari(string $bed, array $pesanan): bool
    {
        $k = $this->kapasitasKasur($bed);

        return $k['dewasa'] < $pesanan['dewasa'] || $k['total'] < self::totalBatas($pesanan);
    }

    /** "3 orang (dewasa maks. 2)" untuk pesan kepada tamu dan staf; dipakai dengan awalan "Maks." atau "hanya muat". */
    public function teksKapasitas(string $bed): string
    {
        return self::teksBatas($this->kapasitasKasur($bed));
    }

    /** Teks kapasitas: "3 orang (dewasa maks. 2)", "6 orang (dewasa maks. 4)". @param  array{dewasa: int, total?: int, anak?: int}  $k */
    public static function teksBatas(array $k): string
    {
        return self::totalBatas($k).' orang (dewasa maks. '.$k['dewasa'].')';
    }

    /** Susunan tamu: "2 dewasa + 1 anak" (tanpa anak bila 0), misalnya "Tidak muat untuk 4 dewasa + 2 anak". */
    public static function teksSusunan(array $s): string
    {
        return $s['dewasa'].' dewasa'.(($s['anak'] ?? 0) > 0 ? ' + '.$s['anak'].' anak' : '');
    }

    /**
     * Dewasa maks, anak maks, dan total terbesar dari jenis kasur yang dimiliki tipe ini, misalnya Family 6 orang (dewasa maks 4).
     * Jenis kasur dari atribut kodeKasur (diisi pencarian kamar) atau dari kamar aktifnya.
     *
     * @param  list<string>|null  $kasur
     * @return array{dewasa: int, anak: int, total: int}
     */
    public function kapasitasTerbesar(?array $kasur = null): array
    {
        $kasur ??= $this->getAttribute('kodeKasur') ?? $this->rooms()->where('is_active', true)->distinct()->pluck('bed_type')->all();
        if ($kasur === []) {
            $a = $this->aturanKapasitas();
            $total = $a['dewasa'] + $a['anak'];

            return ['dewasa' => $a['dewasa'], 'anak' => max(0, $total - 1), 'total' => $total];
        }
        $kap = array_map(fn ($b) => $this->kapasitasKasur($b), $kasur);

        return ['dewasa' => max(array_column($kap, 'dewasa')), 'anak' => max(array_column($kap, 'anak')), 'total' => max(array_column($kap, 'total'))];
    }

    /** Batas tamu per kamar di panel pencarian tamu (keputusan pemilik): paling banyak 4 dewasa dan 2 anak. */
    public const BATAS_CARI_DEWASA = 4;

    public const BATAS_CARI_ANAK = 2;

    /**
     * Batas per kamar di panel pencarian tamu (stepper beranda, daftar kamar, detail kamar, dan Cek Ketersediaan lewat
     * PencarianInap::susunan dengan batas): 4 dewasa, 2 anak. Muat tidaknya di tipe/kasur tertentu tetap dihitung kapasitasKasur.
     */
    public static function batasPencarian(): array
    {
        return ['dewasa' => self::BATAS_CARI_DEWASA, 'anak' => self::BATAS_CARI_ANAK];
    }

    /**
     * Foto condiment (gelas, cangkir, kopi/teh) mengikuti jumlah orang di kamar (kapasitasKasur): tersedia untuk 2, 3, dan 4 orang.
     */
    public static function fotoCondiment(int $orang): string
    {
        return 'kamar/condiment/condiment_'.min(4, max(2, $orang)).'.png';
    }

    /** Foto pertama = foto utama. Nama berkas data contoh (std-1.jpg) belum punya berkas, jadi memakai gambar pengganti. */
    protected function mainPhotoUrl(): Attribute
    {
        return Attribute::get(function () {
            $utama = $this->photos[0] ?? null;

            return $utama && str_contains($utama, '/') && Storage::disk('public')->exists($utama)
                ? asset('storage/'.$utama)
                : asset('ds/img/bangunan_depan.png');
        });
    }
}
