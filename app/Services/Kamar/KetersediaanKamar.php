<?php

namespace App\Services\Kamar;

use App\Enums\RoomStatus;
use App\Models\Room;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ketersediaan kamar untuk rentang menginap.
 *  - sisa(): per tipe. Tamu online memesan tipe, bukan nomor kamar, jadi yang dihitung jumlah kamar siap jual
 *    tipe itu dikurangi pemakaian tertinggi di salah satu malamnya (termasuk pesanan yang belum punya nomor kamar).
 *  - kamarBebas(): per nomor kamar, untuk reservasi langsung, persetujuan instansi, check-in, dan pindah kamar.
 *  - sisaKasur(): per tipe per jenis kasur, untuk pilihan kasur tamu: kamar bebas berjenis kasur itu, dibatasi sisa tipe
 *    (pesanan tipe yang sama yang belum punya nomor kamar tetap mengurangi semua jenis kasur tipe itu).
 *  - ambilKamar(): satu kamar bebas berjenis kasur tertentu (kamar yang diutamakan bila bebas, selain itu nomor terkecil),
 *    dikunci untuk disimpan ke reservasi.
 *  - ringkasTipe(), pemakai(), jarak(): penghitung, alasan kamar abu-abu, dan saran kamar menyambung di pemilih kamar
 *    instansi (App\Services\Kamar\SaranKamar).
 * Kamar nonaktif dan kamar berstatus perbaikan (maintenance) tidak dihitung tersedia.
 */
class KetersediaanKamar
{
    /** Status reservasi yang masih menahan kamar. Menunggu bayar hanya menahan selama batas uang muka belum lewat. */
    private const RESERVASI_MENAHAN = ['waiting_approval', 'confirmed', 'checked_in'];

    /** Status baris kamar yang masih memakai kamar (moved = sudah dipindah ke baris baru). */
    private const KAMAR_MENAHAN = ['booked', 'checked_in'];

    /**
     * @param  list<int>|null  $tipe  batasi ke tipe tertentu; null = semua tipe
     * @param  int|null  $kecuali  id reservasi yang tidak dihitung (misalnya saat reservasi itu sendiri diubah tanggalnya)
     * @return array<int, int> id tipe => sisa kamar yang bisa dipesan untuk semua malam di rentang itu
     */
    public function sisa(CarbonInterface $masuk, CarbonInterface $keluar, ?array $tipe = null, ?int $kecuali = null): array
    {
        return array_map(fn (array $r) => $r['sisa'], $this->ringkasTipe($masuk, $keluar, $tipe, $kecuali));
    }

    /**
     * Ringkasan per tipe, satu sumber angka untuk validasi server (ReservasiService::periksaSisa lewat sisa()) dan
     * penghitung pemilih kamar instansi ("Standard: dipilih 3 dari sisa 3 · 1 dipesan tamu umum"):
     *  - sisa: kamar siap jual (aktif, bukan Perbaikan) dikurangi pemakaian tertinggi di salah satu malam;
     *  - umum: pesanan tipe itu yang belum punya nomor kamar (tamu umum per tipe), terbanyak di salah satu malam.
     *
     * @param  list<int>|null  $tipe
     * @return array<int, array{sisa: int, umum: int}>
     */
    public function ringkasTipe(CarbonInterface $masuk, CarbonInterface $keluar, ?array $tipe = null, ?int $kecuali = null): array
    {
        $total = $this->kamarSiapJual($tipe)
            ->groupBy('room_type_id')
            ->selectRaw('room_type_id, COUNT(*) AS n')
            ->pluck('n', 'room_type_id')
            ->map(fn ($n) => (int) $n);

        $pakai = $this->pemakaian($masuk, $keluar, $kecuali)
            ->when($tipe !== null, fn ($q) => $q->whereIn('rr.room_type_id', $tipe))
            ->get(['rr.room_type_id', 'rr.room_id', 'rr.check_in_date', 'rr.check_out_date'])
            ->groupBy('room_type_id');

        $malam = [];
        for ($d = $masuk->copy(); $d->lt($keluar); $d = $d->addDay()) {
            $malam[] = $d->toDateString();
        }

        return $total->map(function (int $jumlah, $idTipe) use ($pakai, $malam) {
            $baris = $pakai->get($idTipe, collect());
            $padaMalam = fn ($t) => $baris->filter(fn ($b) => $b->check_in_date <= $t && $b->check_out_date > $t);
            $tertinggi = collect($malam)->max(fn ($t) => $padaMalam($t)->count()) ?? 0;
            $umum = collect($malam)->max(fn ($t) => $padaMalam($t)->whereNull('room_id')->count()) ?? 0;

            return ['sisa' => max(0, $jumlah - $tertinggi), 'umum' => (int) $umum];
        })->all();
    }

    /**
     * Pemakai tiap kamar pada rentang itu (alasan kamar abu-abu di pemilih kamar instansi): id kamar => baris
     * [kode reservasi, masuk, keluar], urut tanggal masuk.
     *
     * @param  list<int>  $kamar
     * @return array<int, list<array{kode: string, masuk: CarbonImmutable, keluar: CarbonImmutable}>>
     */
    public function pemakai(array $kamar, CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali = null): array
    {
        if ($kamar === []) {
            return [];
        }

        return $this->pemakaian($masuk, $keluar, $kecuali)->whereIn('rr.room_id', $kamar)->orderBy('rr.check_in_date')
            ->get(['rr.room_id', 'r.reservation_code', 'rr.check_in_date', 'rr.check_out_date'])
            ->groupBy('room_id')
            ->map(fn ($g) => $g->map(fn ($b) => ['kode' => $b->reservation_code, 'masuk' => CarbonImmutable::parse($b->check_in_date),
                'keluar' => CarbonImmutable::parse($b->check_out_date)])->values()->all())
            ->all();
    }

    /**
     * Jarak malam kosong tiap kamar di sekitar rentang (saran kamar menyambung): 'sebelum' = malam kosong sejak pesanan
     * terakhir di kamar itu berakhir sampai tanggal masuk, 'sesudah' = malam kosong sejak tanggal keluar sampai pesanan
     * berikutnya dimulai. Hanya dalam $jendela hari; tidak ada pesanan dalam jendela itu: null.
     *
     * @param  list<int>  $kamar
     * @return array<int, array{sebelum: ?int, sesudah: ?int}>
     */
    public function jarak(array $kamar, CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali = null, int $jendela = 14): array
    {
        if ($kamar === []) {
            return [];
        }
        $m = CarbonImmutable::parse($masuk->toDateString());
        $k = CarbonImmutable::parse($keluar->toDateString());
        $akhir = $this->barisMenahan($kecuali)->whereIn('rr.room_id', $kamar)
            ->where('rr.check_out_date', '<=', $m->toDateString())->where('rr.check_out_date', '>=', $m->subDays($jendela)->toDateString())
            ->groupBy('rr.room_id')->selectRaw('rr.room_id, MAX(rr.check_out_date) AS t')->pluck('t', 'room_id');
        $mulai = $this->barisMenahan($kecuali)->whereIn('rr.room_id', $kamar)
            ->where('rr.check_in_date', '>=', $k->toDateString())->where('rr.check_in_date', '<=', $k->addDays($jendela)->toDateString())
            ->groupBy('rr.room_id')->selectRaw('rr.room_id, MIN(rr.check_in_date) AS t')->pluck('t', 'room_id');

        return collect($kamar)->mapWithKeys(fn ($id) => [$id => [
            'sebelum' => isset($akhir[$id]) ? (int) CarbonImmutable::parse($akhir[$id])->diffInDays($m) : null,
            'sesudah' => isset($mulai[$id]) ? (int) $k->diffInDays(CarbonImmutable::parse($mulai[$id])) : null,
        ]])->all();
    }

    /**
     * Kamar yang tidak dipakai reservasi lain pada rentang itu, urut nomor.
     *
     * @param  list<int>|null  $tipe
     * @param  int|null  $kecuali  id reservasi yang barisnya diabaikan
     * @param  string|null  $kasur  batasi ke satu jenis kasur (Room::BED_TYPES)
     * @return Collection<int, object{id: int, room_number: string, room_type_id: int, status: string, floor: int, bed_type: string}>
     */
    public function kamarBebas(CarbonInterface $masuk, CarbonInterface $keluar, ?array $tipe = null, ?int $kecuali = null, ?string $kasur = null): Collection
    {
        $terpakai = $this->pemakaian($masuk, $keluar, $kecuali)->whereNotNull('rr.room_id')->pluck('rr.room_id');

        return $this->kamarSiapJual($tipe)
            ->whereNotIn('id', $terpakai)
            ->when($kasur !== null, fn ($q) => $q->where('bed_type', $kasur))
            ->orderBy('floor')->orderByRaw('CHAR_LENGTH(room_number)')->orderBy('room_number')
            ->get(['id', 'room_number', 'room_type_id', 'status', 'floor', 'bed_type']);
    }

    /**
     * Sisa kamar per jenis kasur: min(kamar bebas berjenis kasur itu, sisa tipe). Jenis kasur tanpa kamar bebas tidak ada di hasil.
     *
     * @param  list<int>|null  $tipe
     * @return array<int, array<string, int>> id tipe => [jenis kasur => sisa]
     */
    public function sisaKasur(CarbonInterface $masuk, CarbonInterface $keluar, ?array $tipe = null, ?int $kecuali = null): array
    {
        $sisaTipe = $this->sisa($masuk, $keluar, $tipe, $kecuali);

        return $this->kamarBebas($masuk, $keluar, $tipe, $kecuali)->groupBy('room_type_id')
            ->map(fn (Collection $kamar, $id) => $kamar->countBy('bed_type')->map(fn ($n) => min($n, $sisaTipe[$id] ?? 0))->all())
            ->all();
    }

    /**
     * Satu kamar bebas tipe itu (dan jenis kasur itu bila diisi), nomor terkecil, dikunci lockForUpdate.
     * Panggil di dalam transaksi setelah tipe kamar dikunci, supaya dua pemesanan bersamaan tidak mendapat kamar yang sama.
     *
     * @param  list<int>  $kecualiKamar  kamar yang sudah diambil baris lain di transaksi yang sama
     */
    public function ambilKamar(int $tipe, ?string $kasur, CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali = null, array $kecualiKamar = [], ?int $utamakan = null): ?Room
    {
        // $utamakan (kamar langganan pelanggan) diambil bila termasuk kamar bebas tipe dan kasur ini di semua malam;
        // selain itu nomor terkecil seperti biasa
        $id = $this->kamarBebas($masuk, $keluar, [$tipe], $kecuali, $kasur)
            ->reject(fn ($k) => in_array($k->id, $kecualiKamar, true))
            ->sortBy(fn ($k) => [(int) $k->id === $utamakan ? 0 : 1, strlen($k->room_number), $k->room_number])
            ->first()?->id;

        return $id ? Room::with('roomType')->whereKey($id)->lockForUpdate()->first() : null;
    }

    /** Apakah satu kamar bebas pada rentang itu (baris reservasi $kecuali tidak dihitung). */
    public function bebas(int $roomId, CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali = null): bool
    {
        return ! $this->pemakaian($masuk, $keluar, $kecuali)->where('rr.room_id', $roomId)->exists();
    }

    /** Apakah satu kamar bebas pada rentang itu bila satu baris kamar tertentu tidak dihitung (tukar penempatan). */
    public function bebasKecualiBaris(int $roomId, CarbonInterface $masuk, CarbonInterface $keluar, int $baris): bool
    {
        return ! $this->pemakaian($masuk, $keluar, null)->where('rr.room_id', $roomId)->where('rr.id', '!=', $baris)->exists();
    }

    /** Malam pertama kamar itu dipakai reservasi lain di rentang itu (null bila bebas), misalnya untuk perpanjangan yang bentrok. */
    public function dipesanMulai(int $roomId, CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali = null): ?CarbonImmutable
    {
        $mulai = $this->pemakaian($masuk, $keluar, $kecuali)->where('rr.room_id', $roomId)->min('rr.check_in_date');

        return $mulai ? CarbonImmutable::parse(max($mulai, $masuk->toDateString())) : null;
    }

    private function kamarSiapJual(?array $tipe)
    {
        return DB::table('rooms')->where('is_active', true)
            ->where('status', '!=', RoomStatus::Maintenance->value)
            ->when($tipe !== null, fn ($q) => $q->whereIn('room_type_id', $tipe));
    }

    /** Baris kamar yang menahan kamar dan beririsan dengan rentang: menginap sebelum tanggal keluar dan keluar setelah tanggal masuk. */
    private function pemakaian(CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali)
    {
        return $this->barisMenahan($kecuali)
            ->where('rr.check_in_date', '<', $keluar->toDateString())
            ->where('rr.check_out_date', '>', $masuk->toDateString());
    }

    /** Baris kamar yang masih menahan kamar (status baris dan reservasi), tanpa batas tanggal. */
    private function barisMenahan(?int $kecuali)
    {
        return DB::table('reservation_rooms as rr')
            ->join('reservations as r', 'r.id', '=', 'rr.reservation_id')
            ->whereIn('rr.status', self::KAMAR_MENAHAN)
            ->where(fn ($q) => $q->whereIn('r.status', self::RESERVASI_MENAHAN)
                ->orWhere(fn ($q) => $q->where('r.status', 'pending_payment')
                    ->where(fn ($q) => $q->whereNull('r.dp_due_at')->orWhere('r.dp_due_at', '>', now()))))
            ->when($kecuali !== null, fn ($q) => $q->where('r.id', '!=', $kecuali));
    }
}
