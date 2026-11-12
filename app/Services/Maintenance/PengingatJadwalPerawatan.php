<?php

namespace App\Services\Maintenance;

use App\Models\MaintenanceSchedule;
use App\Models\User;
use App\Notifications\PesanReservasi;
use App\Services\Notifikasi\WhatsAppService;
use App\Support\PesanWa;
use App\Support\TeksWa;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pengingat harian perawatan rutin untuk Manager: jadwal aktif yang perawatannya terlambat atau harus dilakukan
 * dalam MaintenanceSchedule::HARI_SEGERA hari. Dikirim lewat WhatsApp dan email, paling banyak sekali sehari,
 * dan terus dikirim tiap hari sampai perawatannya dicatat (tanggal berikutnya maju) atau jadwal dinonaktifkan.
 */
class PengingatJadwalPerawatan
{
    public function __construct(private WhatsAppService $wa) {}

    /** @return Collection<int, MaintenanceSchedule> yang terlambat dulu, lalu yang paling dekat */
    public function daftar(): Collection
    {
        return MaintenanceSchedule::with('facility')
            ->where('is_active', true)
            ->whereDate('next_due_date', '<=', today()->addDays(MaintenanceSchedule::HARI_SEGERA))
            ->orderBy('next_due_date')
            ->get();
    }

    public static function judul(MaintenanceSchedule $j): string
    {
        return trim($j->facility->name.' '.$j->area_label);
    }

    /** Satu baris per jadwal, misalnya "AC Lantai 2: Min, 20 Sep 2026, terlambat 16 hari (CV Sejuk Teknik)". */
    public static function baris(MaintenanceSchedule $j): string
    {
        $sisa = (int) today()->diffInDays($j->next_due_date, false);
        $kapan = match (true) {
            $sisa < 0 => 'terlambat '.abs($sisa).' hari',
            $sisa === 0 => 'hari ini',
            $sisa === 1 => 'besok',
            default => "{$sisa} hari lagi",
        };

        return TeksWa::aman(self::judul($j)).': '.PesanWa::tanggal($j->next_due_date).", {$kapan}"
            .($j->vendor_name ? ' ('.TeksWa::aman($j->vendor_name).')' : '');
    }

    /**
     * Pesan internal untuk Manager (tanpa sapaan): *TERLAMBAT DIRAWAT* lalu *PERLU DIRAWAT n HARI KE DEPAN*.
     *
     * @param  Collection<int, MaintenanceSchedule>  $daftar
     */
    public function teks(Collection $daftar): string
    {
        [$lewat, $segera] = $daftar->partition(fn (MaintenanceSchedule $j) => $j->penanda() === 'lewat');

        return PesanWa::judul('Pengingat perawatan rutin', PesanWa::tanggal(today()))
            ->pembuka($daftar->count().' jadwal perawatan rutin perlu dikerjakan.')
            ->daftar('Terlambat dirawat', $lewat->map(fn ($j) => self::baris($j)))
            ->daftar('Perlu dirawat '.MaintenanceSchedule::HARI_SEGERA.' hari ke depan', $segera->map(fn ($j) => self::baris($j)))
            ->paragraf('Setelah dirawat, catat perawatannya supaya tanggal perawatan berikutnya dihitung ulang.')
            ->tautan('Catat perawatan', route('staf.maintenance.jadwal'))
            ->teks();
    }

    /** @return Collection<int, User> Manager aktif */
    public static function penerima(): Collection
    {
        return User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('code', 'manager'))->get();
    }

    /**
     * Kirim pengingat hari ini. Mengembalikan jumlah jadwal yang diingatkan (0 bila tidak ada atau sudah dikirim hari ini).
     * $paksa mengabaikan batas sekali sehari.
     */
    public function kirim(bool $paksa = false): int
    {
        $daftar = $this->daftar();
        if ($daftar->isEmpty()) {
            return 0;
        }
        $kunci = 'pengingat-jadwal-perawatan:'.today()->toDateString();
        if (! $paksa && ! Cache::add($kunci, true, today()->addDays(2))) {
            return 0;
        }

        $teks = $this->teks($daftar);
        foreach (self::penerima() as $manager) {
            try {
                $this->wa->kirim($manager->phone, $teks);
            } catch (Throwable $e) {
                Log::warning('Pengingat jadwal perawatan via WhatsApp gagal', ['user' => $manager->id, 'pesan' => $e->getMessage()]);
            }
            try {
                $manager->notify(new PesanReservasi(
                    'Pengingat perawatan rutin: '.$daftar->count().' jadwal perlu dirawat',
                    'Halo '.Str::before($manager->name, ' ').',',
                    PesanWa::barisEmail($teks),
                    'Buka Jadwal Rutin',
                    route('staf.maintenance.jadwal'),
                ));
            } catch (Throwable $e) {
                Log::warning('Pengingat jadwal perawatan via email gagal', ['user' => $manager->id, 'pesan' => $e->getMessage()]);
            }
        }

        return $daftar->count();
    }
}
