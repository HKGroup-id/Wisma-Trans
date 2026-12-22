<?php

namespace App\Livewire\Staf\Reservasi;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\Reservation;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\PiutangService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\FolioService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Daftar Check-out untuk Front Office (Manager melihat): tamu yang terlambat, yang keluar hari ini, lalu yang masih
 * menginap. Klik baris membuka halaman check-out reservasi itu (ProsesCheckOut, /staf/check-out/{kode}). Setelah check-out
 * terakhir, daftar menampilkan tawaran cetak atau kirim nota untuk reservasi itu.
 */
class CheckOut extends Component
{
    use DengarDenyut;

    #[Url(except: '')]
    public string $cari = '';

    /** Reservasi yang baru saja check-out (dari ProsesCheckOut): tawaran cetak/kirim nota. */
    #[Locked]
    public ?int $baruSelesai = null;

    public function mount(): void
    {
        Gate::authorize('view-reservations');
        $this->baruSelesai = session('checkout_selesai');
    }

    public function tutupTawaran(): void
    {
        $this->baruSelesai = null;
    }

    public function kirimNota(NotifikasiReservasi $notifikasi, FolioService $folio): void
    {
        Gate::authorize('manage-reservations');
        $n = $this->baruSelesai ? $folio->notaMenginap(Reservation::findOrFail($this->baruSelesai)) : null;
        abort_if(! $n, 404);
        // Nota instansi jatuh tempo setelah check-out baru dikirim ke instansi setelah Manager menerbitkannya
        if (PiutangService::menungguTerbit($n)) {
            $this->dispatch('toast', teks: 'Nota instansi ini dikirim setelah Manager menerbitkannya.', peringatan: true);

            return;
        }
        if (! Cache::add('kirim-ulang-nota:'.$n->id, true, 10)) {
            $this->dispatch('toast', teks: 'Nota ini baru saja dikirim.', peringatan: true);

            return;
        }
        $hasil = $notifikasi->kirimNota($n);
        $this->dispatch('toast', teks: $hasil['kanal'] === [] ? 'Tamu tidak punya WhatsApp atau email yang bisa dihubungi.' : 'Nota dikirim ke '.$hasil['tujuan'].'.',
            peringatan: $hasil['kanal'] === []);
    }

    protected function areaDenyut(): array
    {
        return ['reservasi', 'pembayaran'];
    }

    public function render(FolioService $folio): View
    {
        $kata = trim($this->cari);
        $hariIni = today();
        $daftar = Reservation::query()
            ->with(['customer', 'institution', 'rooms.room'])
            ->where('status', 'checked_in')
            ->when($kata !== '', fn ($q) => $q->where(fn ($q) => $q->where('reservation_code', 'like', "%{$kata}%")
                ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', "%{$kata}%"))
                ->orWhereHas('institution', fn ($i) => $i->where('name', 'like', "%{$kata}%"))
                ->orWhereHas('rooms', fn ($b) => $b->where('status', 'checked_in')->whereHas('room', fn ($k) => $k->where('room_number', $kata)))))
            ->get()
            ->map(function (Reservation $r) use ($folio, $hariIni) {
                $menginap = $r->rooms->where('status', 'checked_in');
                $f = $folio->rincian($r);

                return [
                    'r' => $r,
                    'kamar' => $menginap->map(fn ($b) => $b->room?->room_number)->filter()->join(', '),
                    'keluar' => $menginap->min(fn ($b) => $b->check_out_date->toDateString()),
                    'kelompok' => match (true) {
                        $menginap->contains(fn ($b) => now()->gt(FolioService::batasKeluar($b))) => 'terlambat',
                        $menginap->contains(fn ($b) => $b->check_out_date->lte($hariIni)) => 'hari-ini',
                        default => 'menginap',
                    },
                    'sisa' => $f['sisa'],
                    'piutang' => $f['piutang'],
                ];
            })
            ->sortBy(fn ($x) => [$x['keluar'], $x['r']->id])
            ->groupBy('kelompok');

        $selesai = $this->baruSelesai ? Reservation::with('customer')->find($this->baruSelesai) : null;
        $notaSelesai = $selesai ? $folio->notaMenginap($selesai) : null;

        return view('livewire.staf.reservasi.check-out', [
            'kelompok' => collect(['terlambat' => 'Terlambat', 'hari-ini' => 'Keluar hari ini', 'menginap' => 'Masih menginap'])
                ->map(fn ($label, $k) => ['label' => $label, 'isi' => $daftar->get($k, collect())]),
            'jumlahTamu' => $daftar->flatten(1)->count(),
            'bolehKelola' => Gate::allows('manage-reservations'),
            'jamKeluar' => str_replace(':', '.', FolioService::jamKeluar()),
            'selesai' => $selesai,
            'urlNotaSelesai' => $notaSelesai ? app(NotaPdf::class)->tautan($notaSelesai) : null,
        ])->layout('components.layouts.staf', ['title' => 'Check-out']);
    }
}
