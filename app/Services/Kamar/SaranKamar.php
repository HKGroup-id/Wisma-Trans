<?php

namespace App\Services\Kamar;

use App\Enums\RoomStatus;
use App\Models\MaintenanceRequest;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Penetapan kamar model campuran (keputusan bimbingan): reservasi instansi ditetapkan per NOMOR kamar saat disetujui
 * Manager, reservasi umum per TIPE (nomor dipilih FO saat check-in), walk-in memilih nomor saat dibuat.
 *
 * Kelas ini hanya membaca (tidak menyimpan); validasi akhir tetap di ReservasiService (periksaKamarBebas, periksaSisa,
 * kunci transaksi). Angka sisa per tipe memakai KetersediaanKamar::ringkasTipe, fungsi yang sama dengan validasi server.
 *  - urutkan(): saran kamar menyambung. Untuk tiap kamar calon dihitung jarak malam kosong sebelum tanggal masuk dan
 *    sesudah tanggal keluar (±JENDELA hari). Jarak 0 (tepat menyambung, label "Menyambung") dulu, kamar yang akan
 *    menyisakan celah 1–2 malam paling bawah, sisanya menurut nomor kamar.
 *  - pemilihInstansi(): data pemilih kamar panel Setujui / Reservasi instansi langsung: penghitung per tipe dan semua
 *    kamar aktif, yang tidak bisa dipilih abu-abu dengan alasan singkat.
 *  - kamarDiblok(), perluPengganti(), calonPengganti(): pengaman kamar instansi yang sudah ditetapkan lalu diperbaiki.
 */
class SaranKamar
{
    /** Rentang hari di sekitar tanggal menginap yang dilihat saat menghitung jarak menyambung. */
    public const JENDELA = 14;

    /** Celah malam kosong yang sulit dijual lagi: kamar yang menyisakannya diletakkan paling bawah. */
    public const CELAH = [1, 2];

    /** Status reservasi instansi yang kamarnya sudah ditetapkan dan belum check-in. */
    public const STATUS_DITETAPKAN = ['pending_payment', 'confirmed'];

    public function __construct(private KetersediaanKamar $ketersediaan) {}

    /** "2–3 Des" atau "30 Nov – 2 Des". */
    public static function rentangPendek(CarbonInterface $masuk, CarbonInterface $keluar): string
    {
        return $masuk->isSameMonth($keluar)
            ? $masuk->day.'–'.$keluar->translatedFormat('j M')
            : $masuk->translatedFormat('j M').' – '.$keluar->translatedFormat('j M');
    }

    /**
     * Kamar diurutkan menurut saran menyambung; tiap objek kamar diberi jarakSebelum, jarakSesudah, menyambung, celah.
     *
     * @param  Collection<int, object>  $kamar  objek berisi id dan room_number (hasil kamarBebas atau model Room)
     */
    public function urutkan(Collection $kamar, CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali = null): Collection
    {
        $jarak = $this->ketersediaan->jarak($kamar->pluck('id')->map(fn ($id) => (int) $id)->all(), $masuk, $keluar, $kecuali, self::JENDELA);

        return $kamar->map(function ($k) use ($jarak) {
            $j = $jarak[(int) $k->id] ?? ['sebelum' => null, 'sesudah' => null];
            $k->jarakSebelum = $j['sebelum'];
            $k->jarakSesudah = $j['sesudah'];
            $k->menyambung = $j['sebelum'] === 0 || $j['sesudah'] === 0;
            $k->celah = ! $k->menyambung && (in_array($j['sebelum'], self::CELAH, true) || in_array($j['sesudah'], self::CELAH, true));

            return $k;
        })->sortBy(fn ($k) => [
            $k->menyambung ? 0 : ($k->celah ? 2 : 1),
            // Menyambung di kedua sisi lebih dulu daripada satu sisi
            -(int) ($k->jarakSebelum === 0) - (int) ($k->jarakSesudah === 0),
            strlen((string) $k->room_number), (string) $k->room_number,
        ])->values();
    }

    /**
     * Kamar yang sedang diblok perbaikan: berstatus Perbaikan, atau punya laporan kerusakan terbuka yang membuatnya tidak
     * bisa dipakai (blocks_room, misalnya kamar terisi yang baru akan ditutup setelah tamu keluar).
     *
     * @return array<int, ?CarbonImmutable> id kamar => sejak (laporan terbuka paling lama; null bila tidak diketahui)
     */
    public static function kamarDiblok(): array
    {
        $hasil = Room::where('status', RoomStatus::Maintenance->value)->pluck('id')->mapWithKeys(fn ($id) => [(int) $id => null])->all();
        if (MaintenanceRequest::adaKolomMenahan()) {
            DB::table('maintenance_requests as m')->leftJoin('facility_units as u', 'u.id', '=', 'm.facility_unit_id')
                ->whereIn('m.status', ['reported', 'in_progress'])->where('m.blocks_room', true)
                ->whereRaw('COALESCE(u.room_id, m.room_id) IS NOT NULL')
                ->selectRaw('COALESCE(u.room_id, m.room_id) AS kamar, MIN(m.reported_at) AS sejak')
                ->groupByRaw('COALESCE(u.room_id, m.room_id)')->get()
                ->each(function ($b) use (&$hasil) {
                    $hasil[(int) $b->kamar] = CarbonImmutable::parse($b->sejak);
                });
        }

        return $hasil;
    }

    /** "Perbaikan (sejak 1 Des)" atau "Perbaikan". */
    public static function teksPerbaikan(?CarbonInterface $sejak): string
    {
        return 'Perbaikan'.($sejak ? ' (sejak '.$sejak->translatedFormat('j M').')' : '');
    }

    /**
     * Baris kamar instansi yang nomornya sudah ditetapkan, belum check-in, dan kamarnya sekarang diblok perbaikan:
     * perlu kamar pengganti (lencana di Detail reservasi dan kartu Pengajuan Instansi, butir dashboard Manager).
     *
     * @param  array<int, ?CarbonImmutable>|null  $diblok  hasil kamarDiblok() (dihitung sekali untuk banyak baris)
     */
    public static function perluPengganti(ReservationRoom $b, ?array $diblok = null, ?Reservation $r = null): bool
    {
        $r ??= $b->reservation;
        $diblok ??= self::kamarDiblok();

        return $b->status === 'booked' && $b->room_id !== null && array_key_exists((int) $b->room_id, $diblok)
            && $r && in_array($r->status, self::STATUS_DITETAPKAN, true) && $r->institution_id !== null
            && $b->check_out_date->gt(today());
    }

    /**
     * Semua baris yang perlu kamar pengganti (butir dashboard Manager dan pemberitahuan), urut tanggal masuk.
     *
     * @param  list<int>|null  $kamar  batasi ke kamar tertentu (misalnya kamar yang baru dilaporkan rusak)
     * @return Collection<int, ReservationRoom>
     */
    public static function barisPerluPengganti(?array $kamar = null): Collection
    {
        $diblok = self::kamarDiblok();
        $ids = array_keys($diblok);
        if ($kamar !== null) {
            $ids = array_values(array_intersect($ids, $kamar));
        }
        if ($ids === []) {
            return collect();
        }

        return ReservationRoom::with('reservation', 'room', 'roomType')->where('status', 'booked')->whereIn('room_id', $ids)
            ->whereDate('check_out_date', '>', today())
            ->whereHas('reservation', fn ($q) => $q->whereIn('status', self::STATUS_DITETAPKAN)->whereNotNull('institution_id'))
            ->orderBy('check_in_date')->orderBy('id')->get()
            ->filter(fn (ReservationRoom $b) => self::perluPengganti($b, $diblok))->values();
    }

    /**
     * Calon kamar pengganti untuk satu baris: kamar setipe yang bebas untuk seluruh rentang baris (sejak $mulai bila diisi,
     * misalnya hari ini saat check-in), urut saran menyambung. Tidak ada setipe: kamar tipe lebih tinggi (harga dasar lebih
     * mahal, masih ada sisa) sebagai upgrade dengan harga tetap. $hanyaSiap: hanya kamar berstatus Siap (check-in).
     *
     * @return array{setipe: Collection<int, object>, upgrade: Collection<int, object>}
     */
    public function calonPengganti(ReservationRoom $b, ?CarbonInterface $mulai = null, bool $hanyaSiap = false): array
    {
        $b->loadMissing('roomType');
        $masuk = CarbonImmutable::parse(($mulai && $mulai->gt($b->check_in_date) ? $mulai : $b->check_in_date)->toDateString());
        $keluar = CarbonImmutable::parse($b->check_out_date->toDateString());
        $diblok = self::kamarDiblok();
        $saring = fn (Collection $k) => $k->reject(fn ($x) => (int) $x->id === (int) $b->room_id || array_key_exists((int) $x->id, $diblok))
            ->when($hanyaSiap, fn ($k) => $k->where('status', RoomStatus::Available->value))->values();

        $setipe = $this->urutkan($saring($this->ketersediaan->kamarBebas($masuk, $keluar, [$b->room_type_id])), $masuk, $keluar);
        $upgrade = collect();
        if ($setipe->isEmpty()) {
            $lebihTinggi = RoomType::where('base_price', '>', (float) $b->roomType->base_price)->orderBy('base_price')->orderBy('id')->get()->keyBy('id');
            $sisa = $this->ketersediaan->sisa($masuk, $keluar, $lebihTinggi->keys()->all());
            $tipeAda = $lebihTinggi->filter(fn ($t) => ($sisa[$t->id] ?? 0) > 0);
            if ($tipeAda->isNotEmpty()) {
                $urutTipe = $tipeAda->keys()->flip();
                $upgrade = $this->urutkan($saring($this->ketersediaan->kamarBebas($masuk, $keluar, $tipeAda->keys()->all())), $masuk, $keluar)
                    ->sortBy(fn ($x) => $urutTipe[$x->room_type_id])->values();
            }
        }

        return ['setipe' => $setipe, 'upgrade' => $upgrade];
    }

    /**
     * Tukar penempatan untuk baris tamu umum (per tipe, belum bernomor) yang tidak mendapat kamar setipe Siap dan bebas
     * untuk seluruh malamnya. Kosong bila masih ada kamar seperti itu (tidak perlu menukar).
     * Daftar: baris instansi setipe yang belum check-in, kamarnya Siap dan bebas untuk seluruh malam tamu umum (tanpa
     * menghitung baris instansi itu), dan baris instansi itu punya kamar pengganti setipe untuk seluruh rentangnya.
     *
     * @return Collection<int, array{baris: ReservationRoom, kamar: Room, pengganti: ?object}> pengganti null = tidak bisa ditukar
     */
    public function calonTukar(ReservationRoom $umum): Collection
    {
        if ($umum->status !== 'booked' || $umum->room_id !== null) {
            return collect();
        }
        $masuk = $umum->check_in_date;
        $keluar = $umum->check_out_date;
        $masihAda = $this->ketersediaan->kamarBebas($masuk, $keluar, [$umum->room_type_id], $umum->reservation_id)
            ->where('status', RoomStatus::Available->value)->isNotEmpty();
        if ($masihAda) {
            return collect();
        }

        return ReservationRoom::with('reservation', 'room')->where('status', 'booked')->where('room_type_id', $umum->room_type_id)
            ->whereNotNull('room_id')->where('reservation_id', '!=', $umum->reservation_id)
            ->whereDate('check_out_date', '>', today())
            ->whereHas('reservation', fn ($q) => $q->whereIn('status', self::STATUS_DITETAPKAN)->whereNotNull('institution_id'))
            ->whereHas('room', fn ($q) => $q->where('is_active', true)->where('status', RoomStatus::Available->value))
            ->orderBy('check_in_date')->get()
            ->filter(fn (ReservationRoom $b) => $this->ketersediaan->bebasKecualiBaris($b->room_id, $masuk, $keluar, $b->id))
            ->map(fn (ReservationRoom $b) => ['baris' => $b, 'kamar' => $b->room, 'pengganti' => $this->calonPengganti($b)['setipe']->first()])
            ->sortBy(fn ($c) => [$c['pengganti'] ? 0 : 1, strlen($c['kamar']->room_number), $c['kamar']->room_number])
            ->values();
    }

    /**
     * Data pemilih kamar instansi untuk rentang itu.
     * Per tipe: sisa dan umum (KetersediaanKamar::ringkasTipe, sama dengan validasi), jumlah dipilih, dan semua kamar aktif
     * tipe itu. Tiap kamar: alasan (null = bisa dipilih), menyambung. Kamar bebas urut saran menyambung, lalu kamar yang
     * tidak bisa dipilih menurut nomor. Kamar terpilih yang ternyata terpakai tetap bisa dilepas (terpakai = true).
     *
     * @param  list<int>  $dipilih
     * @return array{tipe: array<int, array{sisa: int, umum: int, dipilih: int, kamar: Collection<int, object>, saran: list<int>}>}
     */
    public function pemilihInstansi(CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali, array $dipilih): array
    {
        $ringkas = $this->ketersediaan->ringkasTipe($masuk, $keluar, null, $kecuali);
        $bebas = $this->ketersediaan->kamarBebas($masuk, $keluar, null, $kecuali)->pluck('id')->map(fn ($id) => (int) $id)->flip();
        $semua = Room::where('is_active', true)->get(['id', 'room_number', 'room_type_id', 'status', 'floor', 'bed_type']);
        $pemakai = $this->ketersediaan->pemakai($semua->pluck('id')->all(), $masuk, $keluar, $kecuali);
        $diblok = self::kamarDiblok();
        $nama = RoomType::pluck('name', 'id');
        $dipilih = array_map('intval', $dipilih);

        $hasil = [];
        foreach ($semua->groupBy('room_type_id') as $idTipe => $kamarTipe) {
            $r = $ringkas[$idTipe] ?? ['sisa' => 0, 'umum' => 0];
            $jumlahDipilih = $kamarTipe->filter(fn ($k) => in_array($k->id, $dipilih, true))->count();
            $penuh = $jumlahDipilih >= $r['sisa'];
            $teksPenuh = 'Sisa '.($nama[$idTipe] ?? 'tipe ini').' sudah terpakai'.($r['umum'] > 0 ? " ({$r['umum']} untuk tamu umum)" : '');
            $objek = $kamarTipe->map(function (Room $k) use ($bebas, $pemakai, $diblok, $dipilih, $penuh, $teksPenuh) {
                $pilih = in_array($k->id, $dipilih, true);
                $pakai = $pemakai[$k->id][0] ?? null;
                $alasan = match (true) {
                    $pakai !== null => 'Terpakai '.$pakai['kode'].' ('.self::rentangPendek($pakai['masuk'], $pakai['keluar']).')',
                    array_key_exists($k->id, $diblok) || $k->status === RoomStatus::Maintenance => self::teksPerbaikan($diblok[$k->id] ?? null),
                    ! $bebas->has($k->id) => 'Tidak tersedia',
                    $penuh && ! $pilih => $teksPenuh,
                    default => null,
                };

                return (object) ($k->only('id', 'room_number', 'room_type_id', 'floor', 'bed_type') + [
                    'status' => $k->status->value,
                    'alasan' => $alasan,
                    // Terpilih tetapi tidak bisa dipakai lagi (terpakai/perbaikan): tetap bisa dilepas, ditandai merah
                    'terpakai' => $pilih && $alasan !== null,
                    'menyambung' => false,
                ]);
            });
            // Kamar yang bisa dipakai (termasuk yang sudah dipilih) diurutkan menurut saran menyambung
            // Kamar bebas (termasuk yang abu-abu hanya karena sisa tipe sudah terpilih semua) urut saran menyambung
            $calon = $this->urutkan($objek->filter(fn ($k) => $k->alasan === null || str_starts_with($k->alasan, 'Sisa '))->values(), $masuk, $keluar, $kecuali);
            $lain = $objek->reject(fn ($k) => $calon->contains('id', $k->id))->sortBy(fn ($k) => [strlen($k->room_number), $k->room_number])->values();
            $hasil[(int) $idTipe] = [
                'sisa' => $r['sisa'],
                'umum' => $r['umum'],
                'dipilih' => $jumlahDipilih,
                'kamar' => $calon->concat($lain)->values(),
                'saran' => $calon->pluck('id')->map(fn ($id) => (int) $id)->all(),
            ];
        }

        return ['tipe' => $hasil];
    }
}
