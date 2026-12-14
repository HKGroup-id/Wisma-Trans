<?php

namespace App\Services\SmartCleaning;

use App\Enums\RoomStatus;
use App\Models\CleaningPriorityBatch;
use App\Models\HousekeepingTask;
use App\Models\Room;
use App\Models\User;
use App\Support\KirimNanti;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Prioritas pembersihan dan pembagian tugas tanpa menekan tombol:
 * - jadwal harian 06.00 WITA (harian): hitung AHP–SAW lalu bagi semua kamar kotor, kecuali pembagian hari itu sudah disimpan manual;
 *   bila penjadwal tidak berjalan pada jamnya, disusulkan sekali (susulkanHarian) oleh perintah --antrean atau saat halaman dibuka;
 * - kamar baru kotor (pemicu dari RoomStatusService): hitung ulang peringkat, lalu tambahkan HANYA kamar yang belum punya
 *   tugas terbuka ke staf berbeban terendah (Greedy dan BatasBebanStaf lewat PembagianTugasService::simpan). Tugas yang sudah
 *   ada, sedang dikerjakan, atau selesai tidak disentuh. Pemicu digabung: paling sering sekali per 5 menit; kejadian di dalam
 *   jeda menunggu di antrean dan diproses penjadwal (housekeeping:pembagian-otomatis tiap menit) setelah jeda lewat.
 *
 * Batch otomatis ditandai di kolom note ("Otomatis · sumber · n kamar"), tugasnya di kolom note ("Dibuat otomatis: sumber").
 */
class PembagianOtomatis
{
    public const JEDA_DETIK = 300;

    public const SUMBER_JADWAL = 'jadwal 06.00';

    public const SUMBER_SUSULAN = 'jadwal 06.00 (disusulkan)';

    private const ZONA = 'Asia/Makassar';

    public const AWALAN_BATCH = 'Otomatis · ';

    public const AWALAN_TUGAS = 'Dibuat otomatis: ';

    private const KUNCI_ANTRE = 'smart-cleaning:pemicu';

    private const KUNCI_JEDA = 'smart-cleaning:jeda';

    private const KUNCI_BELUM = 'smart-cleaning:belum-terbagi:';

    private const KUNCI_HARIAN = 'smart-cleaning:harian:';

    private const KUNCI_KUNCI_HARIAN = 'smart-cleaning:harian-berjalan';

    public function __construct(private PrioritasPembersihanService $prioritas, private PembagianTugasService $pembagian) {}

    public static function aktif(): bool
    {
        return (bool) config('housekeeping.otomatis', true);
    }

    /**
     * Kamar baru Kosong kotor atau Terisi kotor (minta dibersihkan). Dipanggil RoomStatusService setelah status tersimpan;
     * perhitungan berjalan setelah respons (KirimNanti) supaya check-out dan Papan Status tidak menunggu.
     */
    public static function pemicu(Room $room): void
    {
        if (! self::aktif()) {
            return;
        }
        $antre = Cache::get(self::KUNCI_ANTRE, []);
        $antre[] = (string) $room->room_number;
        Cache::put(self::KUNCI_ANTRE, array_values(array_unique($antre)), now()->addDay());

        KirimNanti::jalankan(static function () {
            try {
                app(self::class)->prosesAntrean();
            } catch (Throwable $e) {
                Log::warning('Pembagian tugas otomatis gagal: '.$e->getMessage());
            }
        }, 'pembagian-otomatis');
    }

    /**
     * Proses kamar yang menunggu di antrean bila jeda 5 menit sejak perhitungan pemicu terakhir sudah lewat.
     *
     * @return bool true bila perhitungan dijalankan
     */
    public function prosesAntrean(?Carbon $sekarang = null): bool
    {
        if (Cache::get(self::KUNCI_ANTRE, []) === []) {
            return false;
        }
        // Kunci tidak dilepas: kedaluwarsa sendiri setelah 5 menit, sehingga pemicu berikutnya digabung ke perhitungan sesudahnya
        if (! Cache::lock(self::KUNCI_JEDA, self::JEDA_DETIK)->get()) {
            return false;
        }
        $kamar = Cache::pull(self::KUNCI_ANTRE, []);
        if ($kamar === []) {
            return false;
        }
        sort($kamar, SORT_NATURAL);
        $sumber = 'kamar '.implode(', ', array_slice($kamar, 0, 8)).(count($kamar) > 8 ? ' dan '.(count($kamar) - 8).' lainnya' : '').' perlu dibersihkan';
        $this->jalankan($sumber, $sekarang);

        return true;
    }

    /**
     * Jadwal harian 06.00 WITA. Pembagian hari itu yang sudah disimpan manual tidak ditimpa (tidak dihitung ulang sama sekali).
     *
     * @return array{dijalankan: bool, alasan: string, dibuat: int, belum: int}
     */
    public function harian(?Carbon $sekarang = null): array
    {
        return $this->jalankanHarian($sekarang ?? now(), self::SUMBER_JADWAL, false);
    }

    /**
     * Susulan jadwal 06.00 bila penjadwal (schedule:work) tidak berjalan pada jamnya: hanya setelah 06.00 WITA, sekali per
     * hari (penanda di cache, diisi juga oleh harian()), dan tidak menimpa pembagian manual. Dipanggil perintah
     * housekeeping:pembagian-otomatis --antrean dan saat halaman Prioritas Pembersihan atau Pembagian Tugas dibuka.
     *
     * @return array{dijalankan: bool, alasan: string, dibuat: int, belum: int}
     */
    public function susulkanHarian(?Carbon $sekarang = null): array
    {
        return $this->jalankanHarian($sekarang ?? now(), self::SUMBER_SUSULAN, true);
    }

    /** Susulan jadwal harian dari halaman staf: dijalankan setelah respons (KirimNanti) supaya halaman tidak menunggu. */
    public static function susulkanSetelahRespons(): void
    {
        if (! self::perluSusulan()) {
            return;
        }
        KirimNanti::jalankan(static function () {
            try {
                app(self::class)->susulkanHarian();
            } catch (Throwable $e) {
                Log::warning('Susulan jadwal harian Smart Cleaning gagal: '.$e->getMessage());
            }
        }, 'susulan-harian');
    }

    /** Jadwal harian hari ini perlu disusulkan (otomatis aktif, sudah lewat 06.00 WITA, belum dicoba). Pemeriksaan murah tanpa query. */
    public static function perluSusulan(?Carbon $sekarang = null): bool
    {
        $sekarang ??= now();

        return self::aktif() && $sekarang->gte(self::jamHarian($sekarang)) && ! self::harianDicoba($sekarang);
    }

    /** Jadwal harian hari itu sudah dicoba (dijalankan atau dilewati), oleh jadwal 06.00 maupun susulan. */
    public static function harianDicoba(?Carbon $sekarang = null): bool
    {
        return Cache::has(self::kunciHarian($sekarang ?? now()));
    }

    /** Pukul 06.00 WITA pada tanggal (WITA) $sekarang. */
    public static function jamHarian(Carbon $sekarang): Carbon
    {
        return $sekarang->copy()->setTimezone(self::ZONA)->setTime(6, 0);
    }

    private static function kunciHarian(Carbon $sekarang): string
    {
        return self::KUNCI_HARIAN.$sekarang->copy()->setTimezone(self::ZONA)->toDateString();
    }

    /**
     * @return array{dijalankan: bool, alasan: string, dibuat: int, belum: int}
     */
    private function jalankanHarian(Carbon $sekarang, string $sumber, bool $susulan): array
    {
        $tidak = fn (string $alasan) => ['dijalankan' => false, 'alasan' => $alasan, 'dibuat' => 0, 'belum' => 0];
        if (! self::aktif()) {
            return $tidak('Pembagian otomatis dimatikan.');
        }
        if ($susulan && $sekarang->lt(self::jamHarian($sekarang))) {
            return $tidak('Belum pukul 06.00 WITA.');
        }
        if ($susulan && self::harianDicoba($sekarang)) {
            return $tidak('Jadwal harian hari ini sudah dicoba.');
        }
        $kunci = Cache::lock(self::KUNCI_KUNCI_HARIAN, 300);
        if (! $kunci->get()) {
            return $tidak('Perhitungan harian sedang berjalan.');
        }
        try {
            // Diperiksa ulang di dalam kunci: dua pemanggil bersamaan hanya satu yang menghitung
            if ($susulan && self::harianDicoba($sekarang)) {
                return $tidak('Jadwal harian hari ini sudah dicoba.');
            }
            // Ditandai sebelum dihitung, juga bila hasilnya tidak dijalankan, supaya susulan tidak diulang tiap menit
            Cache::put(self::kunciHarian($sekarang), $sekarang->toIso8601String(), $sekarang->copy()->setTimezone(self::ZONA)->endOfDay());
            if (self::sudahDibagiManual($sekarang)) {
                return $tidak('Pembagian hari ini sudah disimpan manual, tidak ditimpa.');
            }
            // Kamar di antrean pemicu ikut tercakup perhitungan jadwal
            Cache::forget(self::KUNCI_ANTRE);

            return $this->jalankan($sumber, $sekarang);
        } finally {
            $kunci->release();
        }
    }

    /**
     * @return array{dijalankan: bool, alasan: string, dibuat: int, belum: int}
     */
    private function jalankan(string $sumber, ?Carbon $sekarang = null): array
    {
        $sekarang ??= now();
        $oleh = self::pengguna();
        if (! $oleh) {
            return ['dijalankan' => false, 'alasan' => 'Tidak ada Manager aktif.', 'dibuat' => 0, 'belum' => 0];
        }
        try {
            $this->prioritas->hitungBatch($oleh, $sekarang, $sumber);
            $hasil = $this->pembagian->simpan($oleh, $sekarang->copy()->startOfDay(), mb_substr(self::AWALAN_TUGAS.$sumber, 0, 255));
        } catch (ValidationException $e) {
            // Tidak ada kamar kotor, atau bobot kriteria belum tersedia
            return ['dijalankan' => false, 'alasan' => collect($e->errors())->flatten()->first() ?? 'Tidak dihitung.', 'dibuat' => 0, 'belum' => 0];
        }

        $hari = $sekarang->toDateString();
        if ($hasil['belum']) {
            Cache::put(self::KUNCI_BELUM.$hari, ['waktu' => $sekarang->format('H.i'), 'kamar' => collect($hasil['belum'])->pluck('nomor')->all()], $sekarang->copy()->endOfDay());
        } else {
            Cache::forget(self::KUNCI_BELUM.$hari);
        }

        return ['dijalankan' => true, 'alasan' => '', 'dibuat' => $hasil['dibuat'], 'belum' => count($hasil['belum'])];
    }

    /** Pengguna atas nama perhitungan otomatis: Manager aktif pertama, atau Admin aktif pertama. */
    public static function pengguna(): ?User
    {
        foreach (['manager', 'admin'] as $peran) {
            $u = User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('code', $peran))->orderBy('id')->first();
            if ($u) {
                return $u;
            }
        }

        return null;
    }

    /**
     * Pembagian dari batch prioritas (Simpan pembagian atau Bagi ulang) yang disimpan Manager hari itu: tugas dari batch
     * yang tidak bertanda otomatis. Tugas satu kamar dari Papan Status (tanpa batch) tidak dihitung.
     */
    public static function sudahDibagiManual(Carbon $tanggal): bool
    {
        return HousekeepingTask::whereDate('task_date', $tanggal->toDateString())->where('status', '!=', 'cancelled')
            ->whereNotNull('cleaning_priority_item_id')
            ->where(fn ($q) => $q->whereNull('note')->orWhere('note', 'not like', self::AWALAN_TUGAS.'%'))
            ->exists();
    }

    /** Sumber perhitungan otomatis dari catatan batch ("jadwal 06.00", "kamar 205 perlu dibersihkan"); null bila manual. */
    public static function sumber(?CleaningPriorityBatch $batch): ?string
    {
        $note = (string) $batch?->note;
        if (! str_starts_with($note, self::AWALAN_BATCH)) {
            return null;
        }

        return explode(' · ', substr($note, strlen(self::AWALAN_BATCH)))[0];
    }

    /** Catatan batch tanpa awalan otomatis dan sumbernya, misalnya "5 kamar". */
    public static function ringkasan(?CleaningPriorityBatch $batch): string
    {
        $note = (string) $batch?->note;
        if (! str_starts_with($note, self::AWALAN_BATCH)) {
            return $note;
        }
        $bagian = explode(' · ', substr($note, strlen(self::AWALAN_BATCH)), 2);

        return $bagian[1] ?? '';
    }

    /**
     * Kamar yang tidak muat di beban staf mana pun pada perhitungan otomatis terakhir hari itu (notifikasi dasbor Manager).
     *
     * @return array{waktu: string, kamar: list<string>}|null
     */
    public static function belumTerbagi(?Carbon $tanggal = null): ?array
    {
        return Cache::get(self::KUNCI_BELUM.($tanggal ?? today())->toDateString());
    }

    /** Status kamar yang memicu perhitungan otomatis. */
    public static function memicu(RoomStatus $status): bool
    {
        return in_array($status, [RoomStatus::VacantDirty, RoomStatus::OccupiedDirty], true);
    }
}
