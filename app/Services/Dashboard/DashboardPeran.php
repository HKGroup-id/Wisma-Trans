<?php

namespace App\Services\Dashboard;

use App\Enums\RoomStatus;
use App\Models\HallBooking;
use App\Models\HousekeepingTask;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Layanan\JadwalResto;
use App\Services\Layanan\PesananMakananService;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Services\SmartCleaning\BatasBebanStaf;
use App\Services\SmartCleaning\NilaiKriteria;
use App\Services\SmartCleaning\PembagianTugasService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Isi Dashboard per peran (Front Office, Housekeeping, F&B): kartu ringkasan dan daftar di kolom kanan. Tidak ada
 * aturan baru; angka diambil dari sumber yang sama dengan halaman tujuannya: DaftarKerja::kartu dan
 * RingkasanDashboard::arusHariIni (Check-in/Check-out), FolioService (sisa tagihan), TugasSaya dan NilaiKriteria
 * (urutan prioritas dan alasannya), BatasBebanStaf (batas beban), PesananMakananService dan JadwalResto (dapur).
 *
 * Kartu: kunci, label, nilai ("3 / 32"), ket, url, opsional merah (baris kecil merah di bawah ket).
 */
class DashboardPeran
{
    /** Baris Menginap di kartu Tamu hari ini; sisanya lewat "Lihat semua". */
    public const MENGINAP_TAMPIL = 8;

    /** Baris Terlambat check-out di bawah tab. */
    public const TERLAMBAT_TAMPIL = 3;

    /** Pesanan di kartu Antrean dapur; sisanya lewat papan pesanan. */
    public const ANTREAN_TAMPIL = 6;

    public function __construct(private DaftarKerja $kerja, private RingkasanDashboard $ringkasan, private FolioService $folio) {}

    /* ======================= Front Office ======================= */

    /** @return list<array> */
    public function kartuFrontOffice(User $user): array
    {
        $dasar = collect($this->kerja->kartu($user))->keyBy('kunci');
        $kartu = $dasar->only(['terisi', 'kedatangan', 'keberangkatan'])->values()->all();
        foreach ($kartu as $i => $k) {
            if ($k['kunci'] === 'keberangkatan' && ($lewat = $this->ringkasan->arusHariIni()['terlambat']->count())) {
                $kartu[$i]['merah'] = $lewat.' kamar lewat jam check-out';
            }
        }
        if ($user->can('view-rooms') || $user->can('view-reservations')) {
            // Kamar Siap yang tidak dipakai reservasi mana pun malam ini (sama dengan pilihan kamar Reservasi Langsung)
            $siap = app(KetersediaanKamar::class)->kamarBebas(today(), today()->addDay())
                ->filter(fn ($k) => self::status($k) === RoomStatus::Available)->count();
            // Kosong kotor dan sedang dibersihkan dihitung sekali; dipakai 'ket' dan ubin Kamar kotor di kartu Kamar hari ini
            $kotor = Room::active()->where('status', RoomStatus::VacantDirty->value)->count();
            $dibersihkan = Room::active()->where('status', RoomStatus::Cleaning->value)->count();
            $kartu[] = ['kunci' => 'siap-jual', 'label' => 'Kamar siap dijual malam ini', 'nilai' => (string) $siap,
                'ket' => $kotor.' kotor · '.$dibersihkan.' sedang dibersihkan',
                'url' => route('staf.papan-status'), 'kotor' => $kotor, 'dibersihkan' => $dibersihkan];
        }

        return $kartu;
    }

    /**
     * Kartu "Tamu hari ini": kedatangan yang belum check-in, keberangkatan hari ini, tamu menginap, dan yang
     * terlambat check-out.
     *
     * @return array{datang: list<array>, pulang: list<array>, menginap: list<array>, jumlahMenginap: int, terlambat: list<array>, kamarTerlambat: int}
     */
    public function tamuHariIni(): array
    {
        $a = $this->ringkasan->arusHariIni();
        $menginap = Reservation::with(['customer:id,full_name', 'rooms' => fn ($q) => $q->where('status', 'checked_in')->with('room:id,room_number')])
            ->where('status', 'checked_in')->get()
            ->sortBy(fn ($r) => [$r->rooms->min(fn ($b) => $b->check_out_date->toDateString()), $r->id])->values();

        return [
            'datang' => $this->kedatangan(),
            'pulang' => $this->barisKeluar($a['keberangkatan']),
            'menginap' => $menginap->take(self::MENGINAP_TAMPIL)->map(fn (Reservation $r) => [
                'kode' => $r->reservation_code,
                'nama' => $r->customer?->full_name,
                'kamar' => self::nomorKamar($r->rooms),
                'sampai' => $r->rooms->min('check_out_date')?->translatedFormat('j M'),
                'url' => route('staf.reservasi.detail', ['kode' => $r->reservation_code]),
            ])->all(),
            'jumlahMenginap' => $menginap->count(),
            'terlambat' => array_slice($this->barisKeluar($a['terlambat']), 0, self::TERLAMBAT_TAMPIL),
            'kamarTerlambat' => $a['terlambat']->count(),
        ];
    }

    /**
     * Kedatangan yang belum check-in (sama dengan daftar Check-in), urut tanggal lalu jam masuk. Jam: perkiraan tiba
     * bila tamu datang terlambat, selain itu jam check-in; dari tanggal sebelumnya ditampilkan tanggalnya.
     *
     * @return list<array{kode: string, nama: ?string, jam: string, kamar: string, malam: int, status: array{0: string, 1: string}, siap: bool, url: string}>
     */
    public function kedatangan(): array
    {
        $hari = today()->toDateString();
        $jamMasuk = ReservasiService::jamCheckIn();

        return Reservation::menungguCheckIn()
            ->with(['customer:id,full_name', 'logs' => fn ($q) => $q->where('note', 'like', Reservation::AWALAN_TERLAMBAT.'%'),
                'rooms' => fn ($q) => $q->where('status', 'booked')->with('room:id,room_number,status', 'roomType:id,name')])
            ->get()
            ->map(function (Reservation $r) use ($hari, $jamMasuk) {
                $masuk = $r->rooms->min(fn ($b) => $b->check_in_date->toDateString());
                $keluar = $r->rooms->max(fn ($b) => $b->check_out_date->toDateString());
                $tiba = $r->datangTerlambat()['tiba'] ?? null;
                $jam = match (true) {
                    $tiba && $tiba->toDateString() === $hari => $tiba->format('H.i'),
                    $masuk < $hari => Carbon::parse($masuk)->translatedFormat('j M'),
                    default => $jamMasuk,
                };
                $kamar = $r->rooms->filter(fn ($b) => $b->room);
                $tipe = $r->rooms->map(fn ($b) => $b->roomType?->name)->filter()->unique()->join(', ');

                return [
                    'kode' => $r->reservation_code,
                    'nama' => $r->customer?->full_name,
                    'jam' => $jam,
                    'urut' => $masuk.' '.str_pad(str_replace('.', ':', $tiba && $tiba->toDateString() === $hari ? $tiba->format('H.i') : $jamMasuk), 5, '0', STR_PAD_LEFT),
                    'kamar' => ($kamar->isNotEmpty() ? 'Kamar '.self::nomorKamar($kamar) : $r->rooms->count().' kamar').($tipe ? ' · '.$tipe : ''),
                    'malam' => (int) Carbon::parse($masuk)->diffInDays(Carbon::parse($keluar)),
                    'status' => self::statusKedatangan($r->rooms),
                    'url' => route('staf.check-in', ['sorot' => $r->reservation_code]),
                ];
            })
            ->sortBy('urut')->values()->all();
    }

    /** Lencana kesiapan kamar kedatangan: [warna hijau|kuning|abu, label]. */
    private static function statusKedatangan(Collection $baris): array
    {
        if ($baris->isEmpty() || $baris->contains(fn ($b) => ! $b->room)) {
            return ['abu', 'Belum ada kamar'];
        }
        $status = $baris->map(fn ($b) => self::status($b->room));

        return match (true) {
            $status->every(fn ($s) => $s === RoomStatus::Available) => ['hijau', 'Siap'],
            $status->contains(RoomStatus::Cleaning) => ['kuning', 'Dibersihkan'],
            $status->contains(fn ($s) => $s?->isDirty()) => ['kuning', 'Kamar kotor'],
            default => ['kuning', 'Belum siap'],
        };
    }

    /**
     * Keberangkatan atau terlambat check-out per reservasi, dengan sisa tagihan (FolioService, sama dengan halaman
     * Check-out); urut tanggal keluar terlama.
     *
     * @param  Collection<int, ReservationRoom>  $baris
     */
    private function barisKeluar(Collection $baris): array
    {
        if ($baris->isEmpty()) {
            return [];
        }
        $keluar = $baris->groupBy('reservation_id')->map(fn ($b) => $b->min(fn ($x) => $x->check_out_date->toDateString()));

        return Reservation::with(['customer:id,full_name', 'institution:id,name', 'rooms.room'])->whereIn('id', $keluar->keys())->get()
            ->map(function (Reservation $r) use ($keluar, $baris) {
                $f = $this->folio->rincian($r);
                $tanggal = CarbonImmutable::parse($keluar[$r->id]);
                $kamar = $r->rooms->whereIn('id', $baris->where('reservation_id', $r->id)->pluck('id'));

                return [
                    'kode' => $r->reservation_code,
                    'nama' => $r->customer?->full_name,
                    'kamar' => 'Kamar '.self::nomorKamar($kamar),
                    'tanggal' => $tanggal->translatedFormat('j M'),
                    'keluar' => $tanggal->toDateString(),
                    'sisa' => (float) $f['sisa'],
                    'piutang' => (float) $f['piutang'],
                    'lewatHari' => (int) $tanggal->diffInDays(today()),
                    'url' => route('staf.check-out.proses', ['kode' => $r->reservation_code]),
                ];
            })
            ->sortBy(fn ($x) => [$x['keluar'], $x['kode']])->values()->all();
    }

    /* ======================= Housekeeping ======================= */

    /** @return list<array> */
    public function kartuHousekeeping(User $user): array
    {
        $kartu = [];
        if ($user->can('do-housekeeping-task')) {
            $hariIni = $this->tugasHariIni($user)->filter(fn ($t) => $t->task_date->isToday());
            $selesai = $hariIni->whereIn('status', ['completed', 'verified'])->count();
            $beban = $hariIni->sum(fn ($t) => (float) ($t->assignees->firstWhere('user_id', $user->id)?->workload_share ?? 0));
            $batas = app(PembagianTugasService::class)->staf(today())->firstWhere('id', $user->id)['batas'] ?? BatasBebanStaf::untuk($user, today())[0];
            $kartu[] = ['kunci' => 'tugas-saya', 'label' => 'Tugas saya hari ini', 'nilai' => $selesai.' / '.$hariIni->count().' kamar',
                'ket' => 'beban '.PembagianTugasService::angka($beban).' dari '.PembagianTugasService::angka($batas).' poin',
                'ketHp' => PembagianTugasService::angka($beban).' / '.PembagianTugasService::angka($batas).' poin', 'url' => route('staf.housekeeping.tugas-saya')];
        }
        $kosong = Room::active()->where('status', RoomStatus::VacantDirty->value)->count();
        $terisi = Room::active()->where('status', RoomStatus::OccupiedDirty->value)->count();
        $kartu[] = ['kunci' => 'kotor', 'label' => 'Kamar kotor', 'nilai' => (string) ($kosong + $terisi), 'ket' => $kosong.' kosong · '.$terisi.' terisi',
            'ketHp' => $kosong.' kosong · '.$terisi.' terisi',
            'url' => $user->can('view-cleaning-priority') ? route('staf.housekeeping.prioritas') : route('staf.papan-status')];
        $petugas = HousekeepingTask::with('assignees.user:id,name')->where('status', 'in_progress')->get()
            ->flatMap(fn ($t) => $t->assignees->pluck('user'))->filter()->unique('id');
        $ketPetugas = match ($petugas->count()) {
            0 => 'Belum ada tugas yang dimulai', 1 => Str::before($petugas->first()->name, ' '), default => $petugas->count().' staf'
        };
        $kartu[] = ['kunci' => 'dibersihkan', 'label' => 'Sedang dibersihkan', 'nilai' => (string) Room::active()->where('status', RoomStatus::Cleaning->value)->count(),
            'ket' => $ketPetugas, 'ketHp' => $petugas->isEmpty() ? 'belum dimulai' : $ketPetugas,
            'url' => route('staf.papan-status')];
        $datang = collect($this->kedatangan());
        $datangSiap = $datang->where('status.0', 'hijau')->count();
        $kartu[] = ['kunci' => 'siap', 'label' => 'Kamar siap', 'nilai' => (string) Room::active()->where('status', RoomStatus::Available->value)->count(),
            'ket' => $datang->isEmpty() ? 'Tidak ada kedatangan hari ini' : $datangSiap.' dari '.$datang->count().' kedatangan siap',
            // HP: ringkas dari angka yang sama ('ket' tetap untuk lg)
            'ketHp' => $datang->isEmpty() ? '0 kedatangan' : $datangSiap.'/'.$datang->count().' siap',
            'url' => route('staf.papan-status')];

        return $kartu;
    }

    /**
     * Tugas pengguna ini: hari ini (selain batal) dan yang dimulai kemarin tetapi belum selesai; urutan sama dengan
     * Tugas Saya (sedang dikerjakan, lalu peringkat prioritas; yang selesai di bawah).
     *
     * @return Collection<int, HousekeepingTask>
     */
    public function tugasHariIni(User $user): Collection
    {
        $hari = today()->toDateString();

        return HousekeepingTask::with(['room.roomType', 'item', 'assignees'])
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereDate('task_date', $hari)->where('status', '!=', 'cancelled'))
                ->orWhere(fn ($q) => $q->whereDate('task_date', '<', $hari)->where('status', 'in_progress')))
            ->whereHas('assignees', fn ($q) => $q->where('user_id', $user->id))
            ->get()
            ->sortBy(fn ($t) => [in_array($t->status, ['completed', 'verified'], true) ? 1 : 0, $t->status === 'in_progress' ? 0 : 1,
                $t->item?->priority_rank ?? 999, $t->id])
            ->values();
    }

    /** Pembagian tugas hari ini sudah dibuat (ada tugas yang tidak batal). */
    public static function sudahDibagi(): bool
    {
        return HousekeepingTask::whereDate('task_date', today()->toDateString())->where('status', '!=', 'cancelled')->exists();
    }

    /**
     * Alasan prioritas singkat per kamar kotor dari NilaiKriteria: "Tamu datang 14.00", "Tamu menginap",
     * "Dibutuhkan tamu hari ini", "Kotor sejak kemarin 13.10".
     *
     * @return array<int, string> kunci id kamar
     */
    public static function alasanPrioritas(Collection $kamar): array
    {
        $kotor = $kamar->filter(fn ($r) => $r->status->isDirty())->unique('id')->values();
        if ($kotor->isEmpty()) {
            return [];
        }

        return collect(app(NilaiKriteria::class)->hitung(now(), $kotor))->map(function ($m) {
            $c1 = $m['keterangan']['C1'];
            $sejak = $m['room']->dirty_since;

            return match (true) {
                (bool) preg_match('/check-in (\d{1,2}[.:]\d{2})/', $c1, $j) => 'Tamu datang '.str_replace(':', '.', $j[1]),
                $c1 === 'Tamu masih menginap' => 'Tamu menginap',
                str_starts_with($c1, 'Tipe ') => 'Dibutuhkan tamu hari ini',
                (bool) $sejak => 'Kotor sejak '.($sejak->isToday() ? '' : ($sejak->isYesterday() ? 'kemarin ' : $sejak->translatedFormat('j M').' ')).$sejak->format('H.i'),
                default => $c1,
            };
        })->all();
    }

    /* ======================= F&B ======================= */

    /** @return list<array> */
    public function kartuFnb(): array
    {
        $antre = PesananMakananService::diDapur()->with('invoice.payments')->whereIn('status', ['pending', 'in_progress'])->get();
        $terlambat = $antre->filter(fn ($o) => PesananMakananService::terlambat($o))->count();
        $terjadwal = PesananMakananService::terjadwal()->whereDate('order_date', today()->toDateString());
        $berikut = (clone $terjadwal)->value('order_date');
        $menunggu = $this->menungguBayar();
        $hariIni = PesananMakananService::query()->with('items', 'invoice')->whereDate('order_date', today()->toDateString())
            ->where('status', '!=', 'cancelled')->get()
            ->filter(fn (ServiceOrder $o) => $o->status === 'delivered' || $o->sudahDibayar());

        return [
            ['kunci' => 'antrean', 'label' => 'Antrean dapur', 'nilai' => (string) $antre->count(),
                'ket' => 'Siap diproses sesuai urutan masuk', 'merah' => $terlambat ? $terlambat.' terlambat' : null, 'url' => route('staf.fnb.papan')],
            ['kunci' => 'terjadwal', 'label' => 'Terjadwal hari ini', 'nilai' => (string) (clone $terjadwal)->count(),
                'ket' => $berikut ? 'berikutnya '.Carbon::parse($berikut)->format('H.i') : 'Tidak ada lagi hari ini', 'url' => route('staf.fnb.papan')],
            ['kunci' => 'menunggu-bayar', 'label' => 'Menunggu pembayaran', 'nilai' => (string) $menunggu->count(),
                'ket' => 'belum masuk dapur', 'url' => route('staf.fnb.papan')],
            ['kunci' => 'penjualan', 'label' => 'Penjualan hari ini', 'nilai' => FolioService::rp($hariIni->sum(fn ($o) => PesananMakananService::total($o))),
                'ket' => $hariIni->count().' pesanan', 'url' => route('staf.fnb.riwayat')],
        ];
    }

    /** Pesanan bayar sekarang yang belum lunas (sama dengan kolom Menunggu bayar di Papan Pesanan). */
    public function menungguBayar(): Collection
    {
        return PesananMakananService::query()->with('invoice', 'items.service')->where('status', 'pending')->where('payment_mode', 'pay_now')
            ->whereHas('invoice', fn ($q) => $q->whereNotIn('status', ['paid', 'cancelled']))
            ->where('order_date', '>=', now()->subDay())->get()
            ->reject(fn ($o) => $o->batalkanBilaKedaluwarsa()->status === 'cancelled')->values();
    }

    /**
     * Antrean dapur: pesanan baru dan diproses yang sudah boleh dikerjakan (lunas atau tagihan kamar), paling lama
     * menunggu di atas.
     *
     * @return array{daftar: list<array>, jumlah: int}
     */
    public function antrean(): array
    {
        $batas = PesananMakananService::batasTunggu();
        $semua = PesananMakananService::diDapur()->with(['items.service', 'invoice.payments', 'reservationRoom.room:id,room_number', 'customer:id,full_name'])
            ->whereIn('status', ['pending', 'in_progress'])->get()
            ->sortBy(fn ($o) => PesananMakananService::mulaiAntre($o)->timestamp)->values();

        return [
            'daftar' => $semua->take(self::ANTREAN_TAMPIL)->map(function (ServiceOrder $o) use ($batas) {
                $menit = PesananMakananService::menitTunggu($o);

                return [
                    'id' => $o->id,
                    'kode' => $o->order_code,
                    'status' => $o->status,
                    'menu' => $o->items->map(fn ($i) => ($i->service?->name ?? 'Menu').' ×'.(int) $i->quantity)->join(', '),
                    'ket' => PesananMakananService::jenis($o).' · '.PesananMakananService::pembayaran($o)[1],
                    // HP: tanpa cara saji ("Kamar 203 · Lunas"), dari bagian yang sama dengan 'ket'
                    'ketHp' => PesananMakananService::siapa($o).' · '.PesananMakananService::pembayaran($o)[1],
                    'masuk' => PesananMakananService::mulaiAntre($o)->format('H.i'),
                    'tunggu' => PesananMakananService::durasi($menit),
                    'terlambat' => PesananMakananService::terlambat($o) ? $menit - $batas : 0,
                ];
            })->all(),
            'jumlah' => $semua->count(),
        ];
    }

    /**
     * Terjadwal hari ini: pesanan terjadwal yang belum waktunya disiapkan dan konsumsi acara aula hari ini, urut jam.
     *
     * @return list<array{jam: string, judul: string, ket: string, bayar: array{0: string, 1: string}}>
     */
    public function terjadwal(User $user): array
    {
        $pesanan = PesananMakananService::terjadwal()->with(['items.service', 'invoice', 'reservationRoom.room:id,room_number', 'reservationRoom.reservation.institution:id,name'])
            ->whereDate('order_date', today()->toDateString())->get()
            ->map(function (ServiceOrder $o) {
                $instansi = $o->reservationRoom?->reservation?->institution;
                $bayar = PesananMakananService::pembayaran($o);

                return ['jam' => $o->order_date->format('H.i'), 'judul' => $o->items->map(fn ($i) => ($i->service?->name ?? 'Menu').' ×'.(int) $i->quantity)->join(', '),
                    'ket' => PesananMakananService::jenis($o).($instansi ? ' · '.$instansi->name : ''),
                    'bayar' => $bayar[0] === 'tagihan-kamar' && $instansi ? ['tagihan-instansi', 'Tagihan instansi'] : $bayar];
            });
        $aula = ! $user->can('view-halls') ? collect() : HallBooking::with('hall:id,name')->where('status', 'confirmed')
            ->where('start_at', '<', today()->addDay())->where('end_at', '>', today())->get()
            ->map(fn (HallBooking $b) => ['jam' => $b->start_at->isToday() ? $b->start_at->format('H.i') : 'Hari ini',
                'judul' => 'Konsumsi acara: '.Str::limit((string) ($b->purpose ?: $b->booking_code), 40),
                'ket' => $b->hall?->name.($b->participant_count ? ' · '.$b->participant_count.' peserta' : ''), 'bayar' => ['aula', 'Acara aula']]);

        return $pesanan->concat($aula)->sortBy(fn ($x) => $x['jam'] === 'Hari ini' ? '00.00' : $x['jam'])->values()->all();
    }

    /** Menu yang ditandai habis, terbaru di atas; jam ditandai dari updated_at. */
    public static function menuHabis(): Collection
    {
        return Service::menuKafe()->where('is_sold_out', true)->orderByDesc('updated_at')->get();
    }

    /** Resto buka sekarang (antara jam buka dan jam tutup di Pengaturan). */
    public static function restoBuka(): bool
    {
        $kini = now()->format('H:i');

        return $kini >= JadwalResto::jamBuka() && $kini < JadwalResto::jamTutup();
    }

    /* ======================= Bantuan ======================= */

    private static function status($room): ?RoomStatus
    {
        $s = $room?->status;

        return $s instanceof RoomStatus ? $s : RoomStatus::tryFrom((string) $s);
    }

    private static function nomorKamar(Collection $baris): string
    {
        return $baris->map(fn ($b) => $b->room?->room_number)->filter()->sort()->join(', ') ?: '—';
    }
}
