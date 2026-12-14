<?php

namespace App\Livewire\Staf\Pelanggan;

use App\Models\Customer;
use App\Models\Reservation;
use App\Rules\EmailWajar;
use App\Rules\NomorHp;
use App\Services\Pelanggan\HitunganPelanggan;
use App\Services\Pelanggan\ProfilPelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use App\Support\SegmenPelanggan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Daftar Pelanggan (Manager, FO): satu daftar berisi baris orang (lencana "Perorangan") dan baris instansi (lencana
 * "Instansi"), dihitung dengan aturan HitunganPelanggan (sama dengan Laporan Pelanggan): reservasi pribadi (B2C) ke
 * orangnya, reservasi atas nama instansi (B2B) ke instansinya, setiap reservasi satu kali. Kolom kunjungan, total malam,
 * terakhir menginap, dan total belanja (hanya Manager). PIC yang belum pernah menginap pribadi tetap tampil (kunjungan "—")
 * supaya kontaknya bisa dicari. Urutan: total belanja terbesar (Manager) atau terakhir menginap (FO).
 * Detail orang (?lihat=) memuat kontak (boleh diubah FO dan Manager tanpa menyentuh akun pengguna), kamar langganan,
 * ringkasan, dan riwayat menginap pribadinya saja. Baris instansi membuka detail Instansi (Manager, ?buka=).
 * Tanpa grafik: pertumbuhan pelanggan ada di Laporan Pelanggan (tautan "Laporan pelanggan lengkap" untuk Manager).
 */
class DaftarPelanggan extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $cari = '';

    /** '' | perorangan | instansi */
    #[Url(except: '')]
    public string $segmen = '';

    #[Url(except: false)]
    public bool $berulang = false;

    /** '' | aktif | nonaktif */
    #[Url(except: '')]
    public string $status = '';

    #[Url(except: null)]
    public ?int $lihat = null;

    public bool $ubah = false;

    public string $nama = '';

    public string $hp = '';

    public string $email = '';

    public function mount(): void
    {
        Gate::authorize('view-customers');
    }

    public function updated(string $nama): void
    {
        if (in_array($nama, ['cari', 'segmen', 'berulang', 'status'], true)) {
            $this->resetPage();
        }
    }

    public function resetSaringan(): void
    {
        $this->reset('cari', 'segmen', 'berulang', 'status');
        $this->resetPage();
    }

    /** Saringan segmen dari chip Semua / Perorangan / Instansi. */
    public function pilihSegmen(string $segmen): void
    {
        $this->segmen = in_array($segmen, ['perorangan', 'instansi'], true) ? $segmen : '';
        $this->resetPage();
    }

    public function open(int $id): void
    {
        $this->lihat = Customer::findOrFail($id)->id;
        $this->tutupUbah();
    }

    public function close(): void
    {
        $this->lihat = null;
        $this->tutupUbah();
    }

    public function mulaiUbah(): void
    {
        Gate::authorize('view-customers');
        $c = Customer::findOrFail($this->lihat);
        $this->nama = $c->full_name;
        $this->hp = $c->phone;
        $this->email = (string) $c->email;
        $this->resetValidation();
        $this->ubah = true;
    }

    public function tutupUbah(): void
    {
        $this->ubah = false;
        $this->reset('nama', 'hp', 'email');
        $this->resetValidation();
    }

    public function simpanUbah(): void
    {
        Gate::authorize('view-customers');
        $c = Customer::findOrFail($this->lihat);
        $this->nama = PersonName::normalize($this->nama);
        $this->hp = Phone::normalizeInput($this->hp);
        $this->email = Str::lower(trim($this->email));
        $this->validate([
            'nama' => ['required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'hp' => ['required', new NomorHp, function ($a, $v, $gagal) use ($c) {
                // Indeks unik nomor HP juga berlaku untuk pelanggan yang sudah dihapus
                $pemilik = Customer::withTrashed()->where('phone', $v)->whereKeyNot($c->id)->first();
                if ($pemilik) {
                    $gagal($pemilik->trashed()
                        ? "Nomor ini dipakai pelanggan yang sudah dihapus ({$pemilik->full_name})"
                        : "Nomor ini sudah dipakai pelanggan {$pemilik->full_name}");
                }
            }],
            'email' => ['nullable', 'max:150', new EmailWajar],
        ], [
            'nama.required' => 'Isi nama pelanggan.',
            'nama.min' => 'Minimal 3 huruf.',
            'nama.regex' => PersonName::MESSAGE,
            'hp.required' => 'Isi nomor HP.',
        ]);
        $c->update(['full_name' => $this->nama, 'phone' => $this->hp, 'email' => $this->email ?: null]);
        $this->tutupUbah();
        $this->dispatch('toast', teks: "Kontak {$c->full_name} disimpan.");
    }

    private function manager(): bool
    {
        return (bool) Auth::user()?->hasRole('manager');
    }

    public function render(ProfilPelanggan $profil): View
    {
        $manager = $this->manager();
        $kata = trim($this->cari);
        $angka = preg_replace('/\D/', '', $kata);

        $daftar = HitunganPelanggan::daftar()
            ->when($kata !== '', fn ($q) => $q->where(fn ($q) => $q->where('p.nama', 'like', "%{$kata}%")->orWhere('p.email', 'like', "%{$kata}%")
                ->when(strlen($angka) >= 4, fn ($q) => $q->orWhere('p.hp', 'like', "%{$angka}%"))))
            ->when($this->segmen === 'perorangan', fn ($q) => $q->where('p.jenis', 'orang'))
            ->when($this->segmen === 'instansi', fn ($q) => $q->where('p.jenis', 'instansi'))
            ->when($this->berulang, fn ($q) => $q->where('p.kunjungan', '>=', ProfilPelanggan::MIN_KUNJUNGAN))
            ->when($this->status === 'aktif', fn ($q) => $q->where('p.aktif', 1))
            ->when($this->status === 'nonaktif', fn ($q) => $q->where('p.aktif', 0))
            ->when($manager, fn ($q) => $q->orderByDesc('p.belanja'))
            ->orderByRaw('p.terakhir IS NULL')->orderByDesc('p.terakhir')->orderBy('p.nama')->orderBy('p.jenis')->orderBy('p.id')
            ->paginate(25);

        $c = $this->lihat ? Customer::with('user:id')->find($this->lihat) : null;

        return view('livewire.staf.pelanggan.daftar-pelanggan', [
            'daftar' => $daftar,
            'bolehLaporan' => Gate::allows('view-reports'),
            'bolehInstansi' => Gate::allows('manage-institutions'),
            'manager' => $manager,
            'c' => $c,
            'profil' => $c ? $profil->untuk($c) : null,
            // Ringkasan dan riwayat hanya reservasi pribadi (B2C); rombongan yang dipesan untuk instansi dihitung di instansinya
            'ringkasan' => $c ? HitunganPelanggan::ringkasOrang($c->id) : null,
            'riwayat' => $c ? Reservation::with(['rooms.room', 'rooms.roomType:id,name'])->where('customer_id', $c->id)
                ->whereRaw('('.SegmenPelanggan::ekspresiReservasi('reservations').') = 0')
                ->selectRaw("reservations.*, (SELECT COALESCE(SUM(iv.total_amount), 0) FROM invoices iv WHERE iv.reservation_id = reservations.id AND iv.status <> 'cancelled') AS total_nota")
                ->orderByRaw('(SELECT MIN(rr.check_in_date) FROM reservation_rooms rr WHERE rr.reservation_id = reservations.id) DESC')
                ->orderByDesc('id')->limit(20)->get() : collect(),
        ])->layout('components.layouts.staf', ['title' => 'Daftar Pelanggan']);
    }
}
