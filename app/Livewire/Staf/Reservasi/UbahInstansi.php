<?php

namespace App\Livewire\Staf\Reservasi;

use App\Livewire\Tamu\UbahReservasi as UbahTanggalTamu;
use App\Models\Reservation;
use App\Models\RoomType;
use App\Services\Kamar\SaranKamar;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\ReservasiService;
use App\Support\KetentuanReservasi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * "Ubah reservasi" untuk reservasi instansi aturan baru (ReservasiService::aturanInstansiBaru), hanya Manager, di halaman
 * detail reservasi: tanggal semua kamar dan susunan kamar lewat pemilih kamar instansi yang sama dengan Setujui (sisa per
 * tipe, kamar abu-abu dengan alasan, saran menyambung). Tambah kamar = pilih kamar baru; kurangi = lepas pilihan; naik/turun
 * tipe = lepas kamar satu tipe lalu pilih kamar tipe lain. Pratinjau (pratinjauUbahInstansi, dibatalkan lagi) menampilkan
 * uang muka wajib lama dan baru, yang sudah dibayar, dan kekurangan atau saldo ditahan. Peringatan tanggal mendadak/mundur
 * jauh mewajibkan alasan.
 */
class UbahInstansi extends Component
{
    #[Locked]
    public int $reservasiId;

    public string $masuk = '';

    public string $keluar = '';

    /** id kamar terpilih (string, dari pemilih kamar) */
    public array $kamar = [];

    public string $alasanUbah = '';

    public function mount(Reservation $reservasi): void
    {
        Gate::authorize('approve-reservations');
        $this->reservasiId = $reservasi->id;
        $this->masuk = $reservasi->masuk()->toDateString();
        $this->keluar = $reservasi->keluar()->toDateString();
        $this->kamar = $reservasi->kamarBerlaku()->pluck('room_id')->filter()->map(fn ($id) => (string) $id)->values()->all();
    }

    /** Check-in digeser: jumlah malam dipertahankan. */
    public function updatingMasuk(string $baru): void
    {
        if (UbahTanggalTamu::tanggalSah($baru) && $this->tanggalSah()) {
            $malam = max(1, (int) CarbonImmutable::parse($this->masuk)->diffInDays(CarbonImmutable::parse($this->keluar), false));
            $this->keluar = CarbonImmutable::parse($baru)->addDays($malam)->toDateString();
        }
    }

    public function updated(): void
    {
        $this->resetErrorBag();
    }

    /** "Pilih otomatis" per tipe: kamar tipe itu diganti dengan kamar teratas menurut saran menyambung (jumlahnya tetap). */
    public function pilihOtomatis(int $tipe): void
    {
        Gate::authorize('approve-reservations');
        if (! $this->tanggalSah()) {
            return;
        }
        $data = $this->pemilih()[$tipe] ?? null;
        if (! $data) {
            return;
        }
        $n = min($data['sisa'], count($data['saran']), max(1, $data['dipilih']));
        $tipeIni = collect($data['kamar'])->pluck('id')->map(fn ($id) => (string) $id)->all();
        $lain = array_values(array_filter($this->kamar, fn ($id) => ! in_array((string) $id, $tipeIni, true)));
        $this->kamar = array_merge($lain, array_map('strval', array_slice($data['saran'], 0, $n)));
    }

    public function hapusKamar(int $id): void
    {
        $this->kamar = array_values(array_diff($this->kamar, [(string) $id]));
    }

    public function simpan(ReservasiService $layanan, NotifikasiReservasi $notifikasi): void
    {
        Gate::authorize('approve-reservations');
        $r = $this->reservasi();
        [$masuk, $keluar] = $this->tanggal();
        $rincian = $layanan->ubahInstansi($r, $masuk, $keluar, $this->kamar, Auth::user(), $this->alasanUbah);
        $notifikasi->reservasiDiubah($r->fresh(), $rincian);
        $this->dispatch('reservasi-diubah', pesan: "Reservasi {$r->reservation_code} diubah.", kode: $r->reservation_code);
    }

    private function tanggalSah(): bool
    {
        return UbahTanggalTamu::tanggalSah($this->masuk) && UbahTanggalTamu::tanggalSah($this->keluar) && $this->keluar > $this->masuk;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function tanggal(): array
    {
        if (! $this->tanggalSah()) {
            throw ValidationException::withMessages(['tanggal' => 'Pilih tanggal check-in dan check-out.']);
        }

        return [CarbonImmutable::parse($this->masuk), CarbonImmutable::parse($this->keluar)];
    }

    private function reservasi(): Reservation
    {
        return Reservation::with('rooms.room', 'rooms.roomType', 'logs', 'stayInvoice', 'institution')->findOrFail($this->reservasiId);
    }

    private function pemilih(): array
    {
        [$masuk, $keluar] = $this->tanggal();

        return app(SaranKamar::class)->pemilihInstansi($masuk, $keluar, $this->reservasiId, array_map('intval', $this->kamar))['tipe'];
    }

    public function render(ReservasiService $layanan): View
    {
        $r = $this->reservasi();
        $sah = $this->tanggalSah();
        $tipe = RoomType::orderBy('base_price')->get()->keyBy('id');
        $pemilih = $sah ? $this->pemilih() : [];
        $perTipe = collect($pemilih)->map(fn ($p) => $p['kamar']);
        $info = $perTipe->flatten(1)->keyBy('id');
        $ringkas = $tipe->mapWithKeys(fn ($t) => [$t->id => isset($pemilih[$t->id])
            ? $t->name.': dipilih '.$pemilih[$t->id]['dipilih'].' dari sisa '.$pemilih[$t->id]['sisa'].($pemilih[$t->id]['umum'] > 0 ? ' · '.$pemilih[$t->id]['umum'].' dipesan tamu umum' : '')
            : null])->all();

        $peringatan = $sah ? KetentuanReservasi::peringatanUbahTanggal($r->masuk(), CarbonImmutable::parse($this->masuk)) : [];
        $pratinjau = null;
        $galat = null;
        if ($sah) {
            try {
                $pratinjau = $layanan->pratinjauUbahInstansi($r, ...[...$this->tanggal(), $this->kamar, Auth::user(), $this->alasanUbah]);
            } catch (ValidationException $e) {
                $pesan = collect($e->errors())->flatten()->first();
                $galat = $pesan === 'Belum ada yang diubah.' ? null : $pesan;
            }
        }

        return view('livewire.staf.reservasi.ubah-instansi', [
            'r' => $r,
            'tipe' => $tipe,
            'perTipe' => $perTipe,
            'sisa' => collect($pemilih)->map(fn ($p) => $p['sisa'])->all(),
            'ringkas' => $ringkas,
            'terpilih' => collect($this->kamar)->map(fn ($id) => $info->get((int) $id))->filter()->values(),
            'peringatan' => $peringatan,
            'pratinjau' => $pratinjau,
            'galat' => $galat,
            'totalLama' => (float) $r->stayInvoice?->total_amount,
            'maksMalam' => ReservasiService::MAKS_MALAM_INSTANSI,
        ]);
    }
}
