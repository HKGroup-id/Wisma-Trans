<?php

namespace App\Services\Realtime;

use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Dashboard\DaftarKerja;
use App\Services\Layanan\JadwalResto;
use App\Services\Layanan\PesananMakananService;
use App\Services\Notifikasi\NotifikasiManager;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Denyut panel staf (GET /staf/denyut, dipanggil resources/js/denyut.js tiap 8 detik): tanpa WebSocket, cukup versi kecil
 * per area yang berubah bila datanya berubah, angka lencana menu, dan beberapa item terbaru untuk toast.
 *
 * - versi: hash pendek dari COUNT, MAX(id), dan MAX(updated_at) tabel area itu (tanpa memuat relasi). Area hanya
 *   yang boleh dilihat peran pengguna (Gate di AppServiceProvider).
 * - lencana: jumlah yang menunggu tindakan (pengajuan instansi, pesanan F&B antre, laundry baru, laporan kerusakan
 *   baru, refund menunggu), ditampilkan di menu samping.
 * - baru: paling banyak 3 item terbaru per jenis toast; peramban yang mencatat mana yang sudah pernah dilihat.
 *
 * Hasilnya di-cache 3 detik per gabungan peran, jadi banyak tab atau staf berperan sama hanya menghasilkan satu kueri.
 * Dari Dashboard (?kerja=1) ditambah area "kerja": versi angka daftar kerja pengguna (App\Services\Dashboard\DaftarKerja).
 */
final class Denyut
{
    public const DETIK_CACHE = 3;

    /** Area => gate; area tampil bila salah satu gate dibolehkan. */
    public const AREA = [
        'pengajuan' => ['view-reservations'],
        'reservasi' => ['view-reservations', 'view-rooms'],
        'pembayaran' => ['view-finance', 'view-reservations'],
        'kamar' => ['view-rooms', 'view-reservations'],
        'housekeeping' => ['view-cleaning-priority', 'do-housekeeping-task', 'manage-housekeeping'],
        'layanan' => ['view-fnb', 'take-fnb-order', 'view-laundry'],
        // Menu habis/tersedia lagi (Ketersediaan Menu, Kasir)
        'menu' => ['view-fnb', 'take-fnb-order'],
        'aula' => ['view-halls'],
        'maintenance' => ['report-damage'],
        'tagihan' => ['view-finance'],
    ];

    /** Lencana menu => [gate, route menu]. */
    public const LENCANA = [
        'pengajuan' => ['view-reservations', 'staf.pengajuan-instansi'],
        'fnb' => ['view-fnb', 'staf.fnb.papan'],
        'laundry' => ['view-laundry', 'staf.laundry'],
        'maintenance' => ['manage-maintenance', 'staf.maintenance.index'],
        // Hanya yang bisa memproses pengembalian dana (Manager); FO hanya melihat antreannya tanpa penanda kerja
        'refund' => ['process-refund', 'staf.keuangan.pembayaran'],
    ];

    /** Jenis toast item baru => gate penerimanya. */
    public const TOAST = [
        'pengajuan' => 'view-reservations',
        'fnb' => 'manage-fnb',
        'laundry' => 'manage-laundry',
        'maintenance' => 'manage-maintenance',
        // Pembayaran online yang masuk setelah pesanan makanan batal karena lewat batas bayar (Kasir dan F&B)
        'bayar-terlambat' => 'take-fnb-order',
    ];

    /** @return array{versi: array<string, string>, lencana: array<string, int>, baru: array<string, list<array{id: int, teks: string, url: string}>>} */
    public static function untuk(User $user, bool $kerja = false): array
    {
        $peran = $user->loadMissing('roles')->roles->pluck('code')->sort()->join(',');
        $data = self::bersama($user, $peran);
        // Halaman Dashboard: versi angka daftar kerja pengguna ini (per pengguna, bukan per peran)
        if ($kerja) {
            $data['versi']['kerja'] = app(DaftarKerja::class)->versi($user);
        }

        return $data;
    }

    private static function bersama(User $user, string $peran): array
    {
        return Cache::remember('denyut:'.$peran, self::DETIK_CACHE, fn () => [
            'versi' => collect(self::AREA)->filter(fn ($gate) => $user->canAny($gate))->keys()->mapWithKeys(fn ($a) => [$a => self::versi($a)])->all(),
            'lencana' => collect(self::LENCANA)->filter(fn ($x) => $user->can($x[0]))->keys()->mapWithKeys(fn ($k) => [$k => self::lencana($k)])->all(),
            'baru' => collect(self::TOAST)->filter(fn ($gate) => $user->can($gate))->keys()->mapWithKeys(fn ($j) => [$j => self::baru($j)])->all(),
        ]);
    }

    /** Hanya lencana (untuk menu samping saat halaman dirender), tanpa versi dan item baru. */
    public static function lencanaUntuk(User $user): array
    {
        return self::untuk($user)['lencana'];
    }

    public static function versi(string $area): string
    {
        $jejak = match ($area) {
            'pengajuan' => [self::jejak('reservations', fn ($q) => $q->where('status', 'waiting_approval')
                ->whereExists(fn ($s) => $s->from('reservation_requests')->whereColumn('reservation_requests.reservation_id', 'reservations.id')))],
            'reservasi' => [self::jejak('reservations'), self::jejak('reservation_rooms')],
            'pembayaran' => [self::jejak('payments')],
            'kamar' => [self::jejak('rooms'), self::jejak('room_status_logs', null, 'changed_at')],
            'housekeeping' => [self::jejak('housekeeping_tasks'), self::jejak('housekeeping_task_assignees', null, null),
                self::jejak('cleaning_priority_batches'), self::jejak('staff_availabilities')],
            'layanan' => [self::jejak('service_orders')],
            'menu' => [self::jejak('services', fn ($q) => $q->where('category', 'fnb'))],
            'aula' => [self::jejak('hall_bookings')],
            'maintenance' => [self::jejak('maintenance_requests')],
            'tagihan' => [self::jejak('invoices'), self::jejak('billing_statements'), self::jejak('billing_reminders')],
        };

        return substr(md5(implode('|', $jejak)), 0, 12);
    }

    /** "jumlah.id-terbesar.waktu-terakhir" satu tabel; $waktu null untuk tabel tanpa kolom waktu. */
    private static function jejak(string $tabel, ?Closure $saring = null, ?string $waktu = 'updated_at'): string
    {
        $q = DB::table($tabel);
        if ($saring) {
            $saring($q);
        }
        $r = $q->selectRaw('COUNT(*) AS n, MAX('.$tabel.'.id) AS i'.($waktu ? ', MAX('.$tabel.'.'.$waktu.') AS w' : ''))->first();

        return $r->n.'.'.$r->i.'.'.($r->w ?? '');
    }

    public static function lencana(string $kunci): int
    {
        return match ($kunci) {
            'pengajuan' => self::pengajuanMenunggu()->count(),
            'fnb' => PesananMakananService::diDapur()->where('status', 'pending')->count(),
            'laundry' => self::laundryBaru()->count(),
            'maintenance' => self::kerusakanBaru()->count(),
            'refund' => DB::table('payments')->where('transaction_type', 'refund')->where('status', 'pending')->count(),
        };
    }

    /** @return list<array{id: int, teks: string, url: string}> */
    public static function baru(string $jenis): array
    {
        return match ($jenis) {
            'pengajuan' => self::pengajuanMenunggu()->with('institution:id,name')->latest('id')->limit(3)
                ->get(['id', 'reservation_code', 'institution_id', 'special_request'])
                ->map(fn (Reservation $r) => [
                    'id' => $r->id,
                    'teks' => 'Pengajuan instansi baru: '.$r->reservation_code.' · '.($r->institution?->name ?? $r->instansiTulis() ?? 'Instansi'),
                    'url' => NotifikasiManager::urlPengajuanInstansi($r),
                ])->all(),
            'bayar-terlambat' => Payment::with('invoice.serviceOrders:id,invoice_id,order_code')->where('transaction_type', 'payment')
                ->where('status', 'success')->where('note', Payment::CATATAN_BAYAR_TERLAMBAT)->where('updated_at', '>=', now()->subDay())
                ->latest('id')->limit(3)->get()
                ->map(fn (Payment $p) => [
                    'id' => $p->id,
                    'teks' => 'Pembayaran diterima setelah batas waktu: '.($p->invoice?->serviceOrders->first()?->order_code ?? $p->payment_code)
                        .' sudah dibatalkan, dana dikembalikan.',
                    'url' => route('staf.keuangan.pembayaran', ['tab' => 'refund']),
                ])->all(),
            'fnb' => self::layanan(PesananMakananService::diDapur()->where('status', 'pending'), 'Pesanan F&B baru', route('staf.fnb.papan')),
            'laundry' => self::layanan(self::laundryBaru(), 'Laundry baru', route('staf.laundry')),
            'maintenance' => self::kerusakanBaru()->with('room:id,room_number')->latest('id')->limit(3)
                ->get(['id', 'request_code', 'room_id', 'damage_description'])
                ->map(fn (MaintenanceRequest $m) => [
                    'id' => $m->id,
                    'teks' => 'Laporan kerusakan baru: '.$m->request_code.' · '.($m->room ? 'Kamar '.$m->room->room_number.', ' : '').Str::limit((string) $m->damage_description, 40),
                    'url' => route('staf.maintenance.index'),
                ])->all(),
        };
    }

    /** @return list<array{id: int, teks: string, url: string}> */
    private static function layanan(Builder $q, string $judul, string $url): array
    {
        return $q->with('reservationRoom.room:id,room_number', 'customer:id,full_name')->latest('id')->limit(3)->get()
            ->map(fn (ServiceOrder $o) => [
                'id' => $o->id,
                // Pesan nanti: muncul saat masuk kolom Antre (30 menit sebelum waktunya)
                'teks' => JadwalResto::terjadwal($o)
                    ? 'Pesanan terjadwal '.$o->order_code.' perlu disiapkan pukul '.$o->order_date->format('H.i')
                    : $judul.': '.$o->order_code.' · '.($o->reservationRoom?->room ? 'Kamar '.$o->reservationRoom->room->room_number : ($o->customer?->full_name ?? 'Tamu')),
                'url' => $url,
            ])->all();
    }

    public static function pengajuanMenunggu(): Builder
    {
        return Reservation::query()->where('status', 'waiting_approval')->whereHas('request');
    }

    public static function laundryBaru(): Builder
    {
        return ServiceOrder::query()->where('status', 'pending')->whereHas('items.service', fn ($q) => $q->where('category', 'laundry'));
    }

    public static function kerusakanBaru(): Builder
    {
        return MaintenanceRequest::query()->where('maintenance_type', 'corrective')->where('status', 'reported');
    }
}
