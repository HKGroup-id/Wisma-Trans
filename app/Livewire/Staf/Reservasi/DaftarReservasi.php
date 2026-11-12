<?php

namespace App\Livewire\Staf\Reservasi;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\Reservation;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Daftar Reservasi untuk Manager dan Front Office. Baris dibuka di halaman detail sendiri (DetailReservasi,
 * /staf/reservasi/{kode}); di sana FO mengubah, membatalkan, memperpanjang, memindahkan kamar, dan mencatat datang terlambat.
 */
class DaftarReservasi extends Component
{
    use DengarDenyut, WithPagination;

    #[Url(except: '')]
    public string $cari = '';

    /** aktif = belum selesai (menunggu, terkonfirmasi, menginap); atau satu status tertentu */
    #[Url(except: 'aktif')]
    public string $status = 'aktif';

    /** '' semua, perorangan, instansi, langsung */
    #[Url(except: '')]
    public string $jenis = '';

    public const STATUS_AKTIF = ['pending_payment', 'waiting_approval', 'confirmed', 'checked_in'];

    /**
     * Tautan lama ?buka={id}[&ubah=…&kembali=check-in] (Kalender, Check-in, Papan Status Kamar) diteruskan ke halaman detail;
     * id yang tidak ada diabaikan.
     */
    #[Url(except: '')]
    public string $buka = '';

    public function mount(): void
    {
        Gate::authorize('view-reservations');
        $kode = ctype_digit($this->buka) ? Reservation::whereKey((int) $this->buka)->value('reservation_code') : null;
        $this->buka = '';
        if ($kode) {
            $this->redirect(self::urlDetail($kode, (string) request()->query('ubah', ''), (string) request()->query('kembali', '')), navigate: true);
        }
    }

    /** Alamat halaman detail; $ubah/$kembali untuk alur tamu datang lebih awal dari Check-in. */
    public static function urlDetail(string $kode, string $ubah = '', string $kembali = ''): string
    {
        return route('staf.reservasi.detail', array_filter(['kode' => $kode, 'ubah' => $ubah, 'kembali' => $kembali]));
    }

    public function updated(string $nama): void
    {
        if (in_array($nama, ['cari', 'status', 'jenis'], true)) {
            $this->resetPage();
        }
    }

    protected function areaDenyut(): array
    {
        return ['reservasi', 'pembayaran'];
    }

    public function render(): View
    {
        $kata = trim($this->cari);
        $angka = preg_replace('/\D/', '', $kata);
        $daftar = Reservation::query()
            ->with(['customer', 'institution', 'request', 'rooms.roomType', 'rooms.room', 'stayInvoice'])
            ->when($this->status === 'aktif', fn ($q) => $q->whereIn('status', self::STATUS_AKTIF))
            ->when(isset(Reservation::STATUS[$this->status]), fn ($q) => $q->where('status', $this->status))
            ->when($this->jenis === 'instansi', fn ($q) => $q->where(fn ($q) => $q->whereNotNull('institution_id')->orWhereHas('request')))
            ->when($this->jenis === 'perorangan', fn ($q) => $q->whereNull('institution_id')->whereDoesntHave('request')->where('booking_channel', 'online'))
            ->when($this->jenis === 'langsung', fn ($q) => $q->where('booking_channel', 'walk_in'))
            ->when($kata !== '', fn ($q) => $q->where(fn ($q) => $q->where('reservation_code', 'like', "%{$kata}%")
                ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', "%{$kata}%")
                    ->when(strlen($angka) >= 4, fn ($c) => $c->orWhere('phone', 'like', "%{$angka}%")))
                ->orWhereHas('institution', fn ($i) => $i->where('name', 'like', "%{$kata}%"))))
            ->orderByDesc('id')
            ->paginate(15);

        return view('livewire.staf.reservasi.daftar-reservasi', [
            'daftar' => $daftar,
            'bolehKelola' => Gate::allows('manage-reservations'),
        ])->layout('components.layouts.staf', ['title' => 'Daftar Reservasi']);
    }
}
