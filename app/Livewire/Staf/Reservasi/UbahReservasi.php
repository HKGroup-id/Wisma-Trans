<?php

namespace App\Livewire\Staf\Reservasi;

use App\Livewire\Tamu\UbahReservasi as UbahTanggalTamu;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
use App\Support\PilihanKamar;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Ubah reservasi" oleh Front Office di halaman detail reservasi (BPMN 4.2.2): tanggal, lalu per kamar tipe kamar + jenis
 * kasur dan jumlah dewasa/anak (kapasitas RoomType::kapasitasKasur ditambah extra bed), dengan extra bed dan sarapan tambahan
 * dihitung ulang lewat TambahanKamar. Jumlah kamar tetap. Tanpa batas sekali dan H-1; setiap perubahan tercatat di log
 * (ReservasiService::ubahReservasi dengan olehStaf). Bila pilihan tidak tersedia, ditawarkan tipe/kasur lain yang kosong dan
 * tanggal terdekat (maks 14 hari ke depan) untuk tipe yang sama. Ringkasan dihitung dengan pratinjauUbah (dibatalkan lagi).
 */
class UbahReservasi extends Component
{
    /** Tanggal pengganti dicari sampai sekian hari setelah tanggal masuk yang dipilih. */
    public const HARI_CARI_TANGGAL = 14;

    #[Locked]
    public int $reservasiId;

    public string $masuk = '';

    public string $keluar = '';

    /** id baris reservasi => ['pilihan' => "id tipe|jenis kasur", 'dewasa', 'anak', 'extra', 'sarapan'] */
    public array $kamar = [];

    /** id baris => true bila sarapan tambahannya baru dipotong karena extra bed (catatan di kamar itu). */
    public array $sarapanDipotong = [];

    /** $masukAwal: tanggal masuk yang langsung terisi (dari Check-in: hari ini, tanggal keluar tetap). */
    public function mount(Reservation $reservasi, string $masukAwal = ''): void
    {
        Gate::authorize('manage-reservations');
        $this->reservasiId = $reservasi->id;
        $this->masuk = $reservasi->masuk()->toDateString();
        $this->keluar = $reservasi->keluar()->toDateString();
        foreach (app(ReservasiService::class)->pilihanUbah($reservasi) as $id => $p) {
            $this->kamar[$id] = ['pilihan' => $p['tipe'].'|'.$p['kasur'], 'dewasa' => $p['dewasa'], 'anak' => $p['anak'], 'extra' => $p['extra'], 'sarapan' => $p['sarapan']];
        }
        if ($masukAwal === today()->toDateString() && $masukAwal < $this->masuk) {
            $this->masuk = $masukAwal;
            $this->rapikan();
        }
    }

    /** Check-in digeser: jumlah malam yang sedang dipilih dipertahankan. */
    public function updatingMasuk(string $baru): void
    {
        if (UbahTanggalTamu::tanggalSah($baru) && UbahTanggalTamu::tanggalSah($this->masuk) && UbahTanggalTamu::tanggalSah($this->keluar)) {
            $this->keluar = CarbonImmutable::parse($baru)->addDays($this->malam())->toDateString();
        }
    }

    public function updated(string $nama = ''): void
    {
        $this->resetErrorBag();
        $sebelum = array_map(fn ($k) => (int) ($k['sarapan'] ?? 0), $this->kamar);
        $this->rapikan();
        // Extra bed membuat sarapan tambahan melebihi batas: dipotong (rapikan), dengan catatan di kamar itu sampai pilihan berubah
        $this->sarapanDipotong = [];
        if (preg_match('/^kamar\.(\d+)\.extra$/', $nama, $m) && (int) ($this->kamar[$m[1]]['sarapan'] ?? 0) < ($sebelum[$m[1]] ?? 0)) {
            $this->sarapanDipotong[$m[1]] = true;
        }
    }

    /** Tombol "Pakai pilihan ini": tipe/kasur lain untuk satu kamar. */
    public function pakaiKamar(int $id, string $pilihan): void
    {
        if (isset($this->kamar[$id]) && $this->pisah($pilihan)[1]) {
            $this->kamar[$id]['pilihan'] = $pilihan;
            $this->updated();
        }
    }

    /** Tombol "Pakai pilihan ini": tanggal masuk lain dengan jumlah malam yang sama. */
    public function pakaiTanggal(string $masuk): void
    {
        if (UbahTanggalTamu::tanggalSah($masuk)) {
            $this->updatingMasuk($masuk);
            $this->masuk = $masuk;
            $this->updated();
        }
    }

    public function simpan(ReservasiService $layanan, NotifikasiReservasi $notifikasi): void
    {
        Gate::authorize('manage-reservations');
        $r = $this->reservasi();
        [$masuk, $keluar, $kamar] = $this->rencana();
        $rincian = $layanan->ubahReservasi($r, $masuk, $keluar, $kamar, Auth::user(), olehStaf: true);
        $notifikasi->reservasiDiubah($r->fresh(), $rincian);
        $this->dispatch('reservasi-diubah', pesan: "Reservasi {$r->reservation_code} diubah.", kode: $r->reservation_code);
    }

    /** Sarapan tambahan dipotong ke batas kamar yang baru (jumlah orang yang belum termasuk sarapan). */
    private function rapikan(): void
    {
        foreach ($this->kamar as $id => $k) {
            [$tipe, $kasur] = $this->pisah((string) $k['pilihan']);
            $t = $tipe ? RoomType::find($tipe) : null;
            if ($t && $kasur) {
                $this->kamar[$id] = app(TambahanKamar::class)->rapikan($k, $t, $kasur, (int) $k['dewasa'], (int) $k['anak']) + $k;
            }
        }
    }

    private function malam(): int
    {
        return max(1, (int) CarbonImmutable::parse($this->masuk)->diffInDays(CarbonImmutable::parse($this->keluar), false));
    }

    private function reservasi(): Reservation
    {
        return Reservation::with('rooms.room', 'rooms.roomType', 'logs', 'stayInvoice')->findOrFail($this->reservasiId);
    }

    /** @return array{0: ?int, 1: ?string} */
    private function pisah(string $pilihan): array
    {
        [$tipe, $kasur] = array_pad(explode('|', $pilihan, 2), 2, '');

        return [ctype_digit($tipe) ? (int) $tipe : null, isset(Room::BED_TYPES[$kasur]) ? $kasur : null];
    }

    /** Argumen ubahReservasi / pratinjauUbah (selain reservasi): masuk, keluar, pilihan per kamar. */
    private function rencana(): array
    {
        if (! UbahTanggalTamu::tanggalSah($this->masuk) || ! UbahTanggalTamu::tanggalSah($this->keluar)) {
            throw ValidationException::withMessages(['tanggal' => 'Pilih tanggal check-in dan check-out.']);
        }
        $kamar = [];
        foreach ($this->kamar as $id => $k) {
            [$tipe, $kasur] = $this->pisah((string) $k['pilihan']);
            if (! $tipe || ! $kasur) {
                throw ValidationException::withMessages(['kamar' => 'Pilih tipe kamar dan jenis kasur.']);
            }
            $kamar[(int) $id] = ['tipe' => $tipe, 'kasur' => $kasur, 'dewasa' => (int) $k['dewasa'], 'anak' => (int) $k['anak'], 'extra' => (int) $k['extra'], 'sarapan' => (int) $k['sarapan']];
        }

        return [CarbonImmutable::parse($this->masuk), CarbonImmutable::parse($this->keluar), $kamar];
    }

    /** Sisa kamar per tipe dan jenis kasur pada tanggal itu, tanpa menghitung reservasi ini. @return array<int, array<string, int>> */
    private function sisa(KetersediaanKamar $ketersediaan, int $reservasiId, CarbonImmutable $masuk, CarbonImmutable $keluar): array
    {
        return $ketersediaan->sisaKasur($masuk, $keluar, null, $reservasiId);
    }

    public function render(ReservasiService $layanan, KetersediaanKamar $ketersediaan, TambahanKamar $tambahan): View
    {
        $r = $this->reservasi();
        $sah = UbahTanggalTamu::tanggalSah($this->masuk) && UbahTanggalTamu::tanggalSah($this->keluar) && $this->keluar > $this->masuk;
        $sisa = $sah ? $this->sisa($ketersediaan, $r->id, CarbonImmutable::parse($this->masuk), CarbonImmutable::parse($this->keluar)) : [];

        // Pilihan tipe · jenis kasur dari kamar aktif, dengan sisa kamar pada tanggal yang dipilih
        $tipe = RoomType::whereIn('id', Room::where('is_active', true)->select('room_type_id'))->orderBy('base_price')->get()->keyBy('id');
        $kasurTipe = Room::where('is_active', true)->distinct()->get(['room_type_id', 'bed_type'])->groupBy('room_type_id');
        $pilihan = [];
        foreach ($tipe as $t) {
            foreach (array_keys(Room::BED_TYPES) as $b) {
                if ($kasurTipe->get($t->id)?->contains('bed_type', $b)) {
                    $n = $sisa[$t->id][$b] ?? 0;
                    $pilihan[$t->id.'|'.$b] = ['label' => PilihanKamar::namaPendek($t).' · '.Room::labelKasur($b).' · '.FolioService::rp($t->base_price).'/malam'
                        .($sah ? ' · sisa '.$n : ''), 'nama' => PilihanKamar::namaPendek($t).' · '.Room::labelKasur($b), 'sisa' => $n];
                }
            }
        }

        // Pilihan yang kurang kamarnya pada tanggal itu: tawarkan tipe/kasur lain yang kosong dan tanggal terdekat
        $butuh = collect($this->kamar)->countBy('pilihan');
        $kurang = $sah ? $butuh->filter(fn ($n, $p) => $n > ($pilihan[$p]['sisa'] ?? 0)) : collect();
        $saranKamar = [];
        foreach ($this->kamar as $id => $k) {
            if ($kurang->has($k['pilihan'])) {
                $saranKamar[$id] = collect($pilihan)->except($k['pilihan'])->filter(fn ($p) => $p['sisa'] > 0)
                    ->sortByDesc(fn ($p, $kunci) => str_starts_with($kunci, $this->pisah($k['pilihan'])[0].'|'))->take(4)->all();
            }
        }
        $saranTanggal = null;
        if ($kurang->isNotEmpty()) {
            $malam = $this->malam();
            for ($d = 1; $d <= self::HARI_CARI_TANGGAL && ! $saranTanggal; $d++) {
                $mulai = CarbonImmutable::parse($this->masuk)->addDays($d);
                $s = $this->sisa($ketersediaan, $r->id, $mulai, $mulai->addDays($malam));
                if ($butuh->every(function ($n, $p) use ($s) {
                    [$tid, $b] = $this->pisah($p);

                    return ($s[$tid][$b] ?? 0) >= $n;
                })) {
                    $saranTanggal = ['masuk' => $mulai->toDateString(), 'teks' => ReservasiService::rentang($mulai, $mulai->addDays($malam))];
                }
            }
        }

        // Pilihan per kamar: hanya tipe/kasur yang masih tersedia pada tanggal itu (KetersediaanKamar, tanpa menghitung reservasi
        // ini), ditambah pilihan yang sedang terpasang di kamar itu (tetap tampil dan terpilih). Tanpa label status kamar.
        $terpasang = collect($layanan->pilihanUbah($r))->map(fn ($p) => $p['tipe'].'|'.$p['kasur']);
        $pilihanBaris = [];
        foreach ($this->kamar as $id => $k) {
            $tetap = array_filter([(string) $k['pilihan'], (string) ($terpasang[$id] ?? '')]);
            $pilihanBaris[$id] = collect($pilihan)->filter(fn ($p, $nilai) => ! $sah || $p['sisa'] > 0 || in_array((string) $nilai, $tetap, true))->all();
        }
        $tanpaKamar = $sah && collect($pilihan)->every(fn ($p) => $p['sisa'] <= 0);

        // Batas isian per kamar: dewasa sampai dewasa maks + extra bed, anak sampai anak maks + extra bed (server memeriksa total),
        // sarapan sampai maksSarapan
        $layananTambahan = $tambahan->layanan();
        $batas = [];
        foreach ($this->kamar as $id => $k) {
            [$tid, $kasur] = $this->pisah((string) $k['pilihan']);
            $t = $tipe[$tid] ?? null;
            $kap = $t && $kasur ? $t->kapasitasKasur($kasur) : ['dewasa' => 1, 'anak' => 0, 'total' => 1];
            // Satu sumber angka (TambahanKamar::hitungSarapan) untuk batas dan keterangan sarapan tambahan
            $h = $t && $kasur && $layananTambahan['sarapan'] ? TambahanKamar::hitungSarapan($t, $kasur, (int) $k['dewasa'], (int) $k['anak'], (int) $k['extra']) : null;
            $batas[$id] = ['dewasa' => $kap['dewasa'] + $tambahan->extraTersedia(), 'anak' => $kap['anak'] + $tambahan->extraTersedia(), 'kapasitas' => RoomType::teksBatas($kap),
                'sarapan' => $h['maks'] ?? 0,
                'ketSarapan' => $h ? TambahanKamar::keteranganSarapanStaf($h, (int) $k['sarapan'], $tambahan->extraTersedia()) : null];
        }

        // Ringkasan: total lama → baru, yang sudah dibayar, sisa dibayar saat check-in
        $ringkasan = null;
        $galat = null;
        try {
            $hasil = $layanan->pratinjauUbah($r, ...[...$this->rencana(), Auth::user(), true]);
            $ringkasan = $hasil;
        } catch (ValidationException $e) {
            $pesan = collect($e->errors())->flatten()->first();
            $galat = $pesan === 'Belum ada yang diubah.' ? null : $pesan;
        }

        return view('livewire.staf.reservasi.ubah-reservasi', [
            'baris' => $r->kamarBerlaku()->values(),
            'nomorBaris' => $r->kamarBerlaku()->values()->mapWithKeys(fn ($b, $i) => [$b->id => $i + 1])->all(),
            'tidakTersedia' => $kurang->isNotEmpty(),
            'uangMuka' => $r->dpDibayar(),
            'pilihan' => $pilihan,
            'pilihanBaris' => $pilihanBaris,
            'tanpaKamar' => $tanpaKamar,
            'saranKamar' => $saranKamar,
            'saranTanggal' => $saranTanggal,
            'batas' => $batas,
            'extraTersedia' => $tambahan->extraTersedia(),
            'ringkasan' => $ringkasan,
            'galat' => $galat,
            'totalLama' => (float) $r->stayInvoice?->total_amount,
            'dibayar' => (float) $r->stayInvoice?->paid_amount,
            'maksMalam' => $r->instansi() ? ReservasiService::MAKS_MALAM_INSTANSI : ReservasiService::MAKS_MALAM,
        ]);
    }
}
