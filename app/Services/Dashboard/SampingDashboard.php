<?php

namespace App\Services\Dashboard;

use App\Models\HallBooking;
use App\Models\MaintenanceSchedule;
use App\Models\ReservationLog;
use App\Models\ReservationRoom;
use App\Models\RoomStatusLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Layanan\PesananMakananService;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Kolom samping Dashboard: "Jadwal hari ini" (kedatangan, keberangkatan, acara aula, pesanan terjadwal, perawatan
 * rutin, berurutan menurut jam dan sesuai izin) dan "Aktivitas terakhir" untuk Manager dan Admin (reservation_logs,
 * room_status_logs, dan pengaturan).
 */
class SampingDashboard
{
    /** Butir jadwal yang langsung tampil; sisanya dibuka lewat "Lihat semua". */
    public const JADWAL_TAMPIL = 8;

    /** Kejadian terbaru di kartu "Aktivitas terakhir" (gabungan log reservasi, status kamar, dan pengaturan). */
    public const AKTIVITAS = 5;

    /** Kata kerja log reservasi per status. */
    private const KATA_STATUS = [
        'pending_payment' => 'reservasi baru', 'waiting_approval' => 'pengajuan instansi', 'confirmed' => 'konfirmasi',
        'checked_in' => 'check-in', 'checked_out' => 'check-out', 'cancelled' => 'pembatalan', 'rejected' => 'penolakan',
        'no_show' => 'tidak datang',
    ];

    /**
     * @return list<array{jam: ?string, judul: string, ket: string, jenis: string, url: ?string}> jam null = sepanjang hari (di atas)
     */
    public function jadwal(User $user): array
    {
        $hari = today()->toDateString();
        $baris = collect();

        if ($user->can('view-reservations')) {
            $jamMasuk = ReservasiService::jamCheckIn();
            $jamKeluar = str_replace(':', '.', FolioService::jamKeluar());
            $kamar = fn (Collection $b) => $b->map(fn ($x) => $x->room?->room_number)->filter()->sort()->join(', ') ?: $b->count().' kamar belum ditetapkan';
            ReservationRoom::with('room:id,room_number', 'reservation:id,reservation_code,status')->where('status', 'booked')->whereDate('check_in_date', $hari)
                ->whereHas('reservation', fn ($q) => $q->where('status', 'confirmed'))->get()->groupBy('reservation_id')
                ->each(fn ($b) => $baris->push(['jam' => $jamMasuk, 'judul' => 'Kedatangan '.$b->first()->reservation->reservation_code,
                    'ket' => 'Kamar '.$kamar($b), 'jenis' => 'kedatangan', 'url' => route('staf.check-in')]));
            ReservationRoom::with('room:id,room_number', 'reservation:id,reservation_code')->where('status', 'checked_in')->whereDate('check_out_date', $hari)
                ->get()->groupBy('reservation_id')
                ->each(fn ($b) => $baris->push(['jam' => $jamKeluar, 'judul' => 'Keberangkatan '.$b->first()->reservation->reservation_code,
                    'ket' => 'Kamar '.$kamar($b), 'jenis' => 'keberangkatan', 'url' => route('staf.check-out')]));
        }
        if ($user->can('view-halls')) {
            HallBooking::with('hall:id,name')->where('status', 'confirmed')->where('start_at', '<', today()->addDay())->where('end_at', '>', today())
                ->get()->each(fn ($b) => $baris->push(['jam' => $b->start_at->isSameDay(today()) ? $b->start_at->format('H.i') : null,
                    'judul' => 'Acara '.$b->hall?->name, 'ket' => Str::limit((string) ($b->purpose ?: $b->booking_code), 40).($b->participant_count ? ' · '.$b->participant_count.' peserta' : ''),
                    'jenis' => 'aula', 'url' => route('staf.aula-pemesanan')]));
        }
        if ($user->can('view-fnb')) {
            PesananMakananService::terjadwal()->with('reservationRoom.room:id,room_number')->whereDate('order_date', $hari)->get()
                ->each(fn ($o) => $baris->push(['jam' => $o->order_date->format('H.i'), 'judul' => 'Pesanan terjadwal '.$o->order_code,
                    'ket' => $o->reservationRoom?->room ? 'Kamar '.$o->reservationRoom->room->room_number : 'Tamu luar', 'jenis' => 'pesanan', 'url' => route('staf.fnb.papan')]));
        }
        if ($user->can('manage-maintenance')) {
            MaintenanceSchedule::with('facility:id,name')->where('is_active', true)->whereDate('next_due_date', $hari)->get()
                ->each(fn ($j) => $baris->push(['jam' => null, 'judul' => 'Perawatan '.$j->facility?->name, 'ket' => $j->area_label.($j->vendor_name ? ' · '.$j->vendor_name : ''),
                    'jenis' => 'perawatan', 'url' => route('staf.maintenance.jadwal')]));
        }

        return $baris->sortBy(fn ($b) => [$b['jam'] ?? '00.00', $b['judul']])->values()->all();
    }

    /**
     * Perubahan terbaru: "Rina · check-in RSV-0279", "Rahmat · Kamar 203 menjadi Siap", "Hendra · ubah pengaturan Jam check-out".
     *
     * @return list<array{siapa: string, inisial: string, apa: string, waktu: Carbon}>
     */
    public function aktivitas(): array
    {
        $nama = fn (?User $u) => $u ? Str::before($u->name, ' ') : 'Sistem';
        // Inisial lingkaran Dashboard Manager: huruf pertama dua kata nama pertama ("Dewi Sartika" = DS)
        $inisial = fn (?User $u) => $u ? Str::upper(collect(preg_split('/\s+/', trim($u->name)))->take(2)->map(fn ($k) => mb_substr($k, 0, 1))->join('')) : 'SI';
        $reservasi = ReservationLog::with('changedBy:id,name', 'reservation:id,reservation_code')->latest('changed_at')->latest('id')->limit(self::AKTIVITAS)->get()
            ->map(fn ($l) => ['siapa' => $nama($l->changedBy), 'inisial' => $inisial($l->changedBy), 'waktu' => $l->changed_at, 'apa' => match ($l->event_type) {
                'id_card_received' => 'KTP diterima '.$l->reservation?->reservation_code,
                'id_card_returned' => 'KTP dikembalikan '.$l->reservation?->reservation_code,
                default => (self::KATA_STATUS[(string) $l->status] ?? 'perubahan').' '.$l->reservation?->reservation_code,
            }]);
        $kamar = RoomStatusLog::with('changedBy:id,name', 'room:id,room_number')->latest('changed_at')->latest('id')->limit(self::AKTIVITAS)->get()
            ->map(fn ($l) => ['siapa' => $nama($l->changedBy), 'inisial' => $inisial($l->changedBy), 'waktu' => $l->changed_at,
                'apa' => 'Kamar '.$l->room?->room_number.' menjadi '.$l->status->label()]);
        $pengaturan = Setting::whereNotNull('updated_by')->latest('updated_at')->limit(self::AKTIVITAS)->get()
            ->map(fn ($s) => ['siapa' => $nama($u = User::find($s->updated_by)), 'inisial' => $inisial($u), 'waktu' => Carbon::parse($s->updated_at),
                'apa' => 'ubah pengaturan '.Str::limit(Str::lcfirst((string) ($s->description ?: $s->setting_key)), 40)]);

        return $reservasi->concat($kamar)->concat($pengaturan)->sortByDesc('waktu')->take(self::AKTIVITAS)->values()->all();
    }
}
