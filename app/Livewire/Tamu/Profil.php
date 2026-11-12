<?php

namespace App\Livewire\Tamu;

use App\Models\HallBooking;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Notifications\KataSandiDiubah;
use App\Rules\EmailWajar;
use App\Rules\NomorHp;
use App\Support\FotoProfil;
use App\Support\KirimNanti;
use App\Support\PersonName;
use App\Support\Phone;
use App\Support\SesiPerangkat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Halaman /profil untuk semua akun. Tamu mengubah data diri (ikut memperbarui data pelanggannya) dan kata sandi;
 * staf memakai halaman yang sama di panel staf.
 *
 * Tanggal lahir dipilih dari tiga pilihan (tanggal, bulan, tahun 17-100 tahun lalu): ketiganya diisi atau dikosongkan,
 * disimpan sebagai Y-m-d di customers.date_of_birth.
 * Kartu Keamanan akun: kata sandi diubah di modal (syarat: minimal 8 karakter, ada huruf, ada angka, berbeda dari yang
 * sekarang). Akun Google tanpa kata sandi sendiri (password null, lihat GoogleController) mengatur kata sandi tanpa
 * kata sandi saat ini. Kata sandi saat ini yang salah dibatasi 5 kali per 15 menit. Setelah berhasil: email
 * pemberitahuan, dan bila dipilih, perangkat lain dikeluarkan (Auth::logoutOtherDevices + SesiPerangkat).
 * Foto profil: diunggah dari tombol kamera di avatar, dipratinjau di modal, lalu diproses FotoProfil (400x400 WebP).
 * Komponen selalu memakai akun yang sedang masuk, jadi hanya pemilik akun yang bisa mengganti atau menghapus fotonya.
 */
class Profil extends Component
{
    use WithFileUploads;

    /** Singkatan tiga huruf supaya pilihan bulan tidak terpotong di HP. */
    public const BULAN = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public const PESAN_LAHIR = 'Lengkapi tanggal, bulan, dan tahun lahir.';

    /** Percobaan kata sandi saat ini yang salah: 5 kali per 15 menit per akun. */
    public const MAKS_SALAH = 5;

    public const DETIK_KUNCI = 900;

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $gender = '';

    public string $lahirTanggal = '';

    public string $lahirBulan = '';

    public string $lahirTahun = '';

    public string $sandiLama = '';

    public string $sandiBaru = '';

    public string $sandiBaru_confirmation = '';

    public bool $keluarkanLain = true;

    /** Pesan hijau di kartu Keamanan akun setelah kata sandi berhasil diubah. */
    public bool $sandiBerhasil = false;

    /** Foto yang baru dipilih (unggahan sementara Livewire), disimpan setelah tombol "Simpan foto". */
    public ?TemporaryUploadedFile $foto = null;

    /** Unggahan sementara sudah lolos validasi: tombol "Simpan foto" aktif (dibaca Alpine lewat $wire). */
    public bool $fotoSiap = false;

    public function mount(): void
    {
        $user = $this->pengguna();
        $c = $user->customer;
        $lahir = $c?->date_of_birth;
        $this->fill([
            'name' => $user->name,
            'phone' => (string) ($user->phone ?? $c?->phone),
            'email' => $user->email,
            'gender' => (string) $c?->gender,
            'lahirTanggal' => $lahir ? (string) $lahir->day : '',
            'lahirBulan' => $lahir ? (string) $lahir->month : '',
            'lahirTahun' => $lahir ? (string) $lahir->year : '',
        ]);
    }

    private function pengguna(): User
    {
        return Auth::user()->loadMissing('customer', 'socialAccounts', 'roles');
    }

    /** Jumlah hari bulan terpilih (tahun kabisat bila tahunnya dipilih); 31 bila bulan belum dipilih. */
    public function jumlahHari(): int
    {
        $bulan = (int) $this->lahirBulan;
        if ($bulan < 1 || $bulan > 12) {
            return 31;
        }

        return CarbonImmutable::create((int) $this->lahirTahun ?: 2000, $bulan, 1)->daysInMonth;
    }

    /** Bulan atau tahun diganti: tanggal yang tidak ada di bulan itu dipotong ke tanggal terakhirnya (31 April -> 30). */
    public function updated(string $isian): void
    {
        if (in_array($isian, ['lahirBulan', 'lahirTahun'], true) && (int) $this->lahirTanggal > $this->jumlahHari()) {
            $this->lahirTanggal = (string) $this->jumlahHari();
        }
    }

    /** Tanggal lahir Y-m-d dari tiga pilihan, null bila dikosongkan; galat di 'lahir' bila sebagian atau tidak valid. */
    private function tanggalLahir(): ?string
    {
        $isi = array_filter([$this->lahirTanggal, $this->lahirBulan, $this->lahirTahun], fn ($v) => $v !== '');
        if ($isi === []) {
            return null;
        }
        [$t, $b, $y] = [(int) $this->lahirTanggal, (int) $this->lahirBulan, (int) $this->lahirTahun];
        if (count($isi) < 3) {
            $this->addError('lahir', self::PESAN_LAHIR);
        } elseif (! checkdate($b, $t, $y) || $y < 1900) {
            $this->addError('lahir', 'Tanggal lahir tidak valid.');
        } elseif (CarbonImmutable::create($y, $b, $t)->isFuture()) {
            $this->addError('lahir', 'Tanggal lahir tidak boleh di masa depan.');
        } else {
            return sprintf('%04d-%02d-%02d', $y, $b, $t);
        }

        return null;
    }

    public function simpanData(): void
    {
        $user = $this->pengguna();
        $this->name = PersonName::normalize($this->name);
        $this->email = Str::lower(trim($this->email));
        $this->phone = Phone::normalizeInput($this->phone);

        $this->validate([
            'name' => ['required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'phone' => [$user->customer ? 'required' : 'nullable', new NomorHp, Rule::unique('users', 'phone')->ignore($user->id)],
            'email' => ['required', 'max:150', new EmailWajar, Rule::unique('users', 'email')->ignore($user->id)],
            'gender' => ['nullable', 'in:L,P'],
        ], [
            'name.required' => 'Wajib diisi.',
            'name.min' => 'Minimal 3 huruf.',
            'name.max' => 'Maksimal 100 huruf.',
            'name.regex' => PersonName::MESSAGE,
            'phone.required' => 'Wajib diisi.',
            'phone.unique' => 'Nomor ini sudah dipakai akun lain.',
            'email.required' => 'Wajib diisi.',
            'email.max' => 'Maksimal 150 karakter.',
            'email.unique' => 'Email ini sudah dipakai akun lain.',
        ]);
        $lahir = $user->customer ? $this->tanggalLahir() : null;
        if ($this->getErrorBag()->has('lahir')) {
            return;
        }

        DB::transaction(function () use ($user, $lahir) {
            $emailBerubah = $user->email !== $this->email;
            $user->fill(['name' => $this->name, 'phone' => $this->phone ?: null, 'email' => $this->email]);
            if ($emailBerubah) {
                $user->email_verified_at = null;
            }
            $user->save();

            // Data pelanggan mengikuti akun supaya nota dan pesan WhatsApp memakai data terbaru
            $user->customer?->update([
                'full_name' => $this->name,
                'phone' => $this->phone,
                'email' => $this->email,
                'gender' => $this->gender ?: null,
                'date_of_birth' => $lahir,
            ]);
        });

        $this->dispatch('toast', teks: 'Data diri sudah disimpan.');
    }

    public function simpanSandi(): void
    {
        $user = $this->pengguna();
        $adaSandi = $user->password !== null;
        $this->sandiBerhasil = false;

        // Kata sandi saat ini yang salah dibatasi per akun
        if ($adaSandi) {
            $kunci = 'ganti-sandi:'.$user->id;
            if (RateLimiter::tooManyAttempts($kunci, self::MAKS_SALAH)) {
                $this->addError('sandiLama', 'Terlalu banyak percobaan. Coba lagi dalam '.(int) ceil(RateLimiter::availableIn($kunci) / 60).' menit.');

                return;
            }
            if ($this->sandiLama === '') {
                $this->addError('sandiLama', 'Isi kata sandi saat ini.');

                return;
            }
            if (! Hash::check($this->sandiLama, $user->password)) {
                RateLimiter::hit($kunci, self::DETIK_KUNCI);
                $this->addError('sandiLama', 'Kata sandi saat ini salah.');

                return;
            }
            RateLimiter::clear($kunci);
        }

        $this->validate([
            'sandiBaru' => ['required', 'string', 'min:8', 'max:72', 'regex:/\pL/u', 'regex:/\d/', 'confirmed'],
        ], [
            'sandiBaru.required' => 'Isi kata sandi baru.',
            'sandiBaru.min' => 'Minimal 8 karakter.',
            'sandiBaru.max' => 'Maksimal 72 karakter.',
            'sandiBaru.regex' => 'Kata sandi harus memuat huruf dan angka.',
            'sandiBaru.confirmed' => 'Kata sandi belum sama.',
        ]);
        if ($adaSandi && Hash::check($this->sandiBaru, $user->password)) {
            $this->addError('sandiBaru', 'Kata sandi baru harus berbeda dari kata sandi saat ini.');

            return;
        }

        $user->forceFill(['password' => $this->sandiBaru])->save();
        if ($this->keluarkanLain) {
            // Hash disegarkan dan sesi lain berakhir (SesiPerangkat); token "ingat saya" di perangkat lain tidak berlaku lagi
            Auth::logoutOtherDevices($this->sandiBaru);
            $user->forceFill(['remember_token' => Str::random(60)])->save();
            SesiPerangkat::keluarkanLain($user);
        }
        // Email pemberitahuan dikirim setelah respons, supaya modal langsung tertutup walau server email lambat
        KirimNanti::jalankan(function () use ($user) {
            try {
                $user->notify(new KataSandiDiubah);
            } catch (Throwable $e) {
                Log::warning('Email pemberitahuan kata sandi diubah gagal dikirim', ['user' => $user->id, 'pesan' => $e->getMessage()]);
            }
        }, 'kata-sandi-diubah-'.$user->id);

        $this->reset('sandiLama', 'sandiBaru', 'sandiBaru_confirmation');
        $this->keluarkanLain = true;
        $this->sandiBerhasil = true;
        $this->dispatch('tutup-modal', id: 'modal-sandi');
        $this->dispatch('sandi-diubah');
    }

    /** Diperiksa begitu berkas selesai diunggah, supaya galat langsung tampil di modal pratinjau. */
    public function updatedFoto(): void
    {
        $this->resetErrorBag('foto');
        $this->fotoSiap = false;
        $this->validate(['foto' => FotoProfil::aturan()], FotoProfil::pesan('foto'));
        $this->fotoSiap = true;
    }

    public function simpanFoto(): void
    {
        $this->validate(['foto' => FotoProfil::aturan()], FotoProfil::pesan('foto'));
        try {
            FotoProfil::simpan(Auth::user(), $this->foto->get());
        } catch (Throwable $e) {
            report($e);
            $this->addError('foto', FotoProfil::PESAN);

            return;
        }

        $this->foto = null;
        $this->fotoSiap = false;
        $this->dispatch('tutup-modal', id: 'modal-foto');
        $this->dispatch('avatar-diubah', url: Auth::user()->urlFoto()); // avatar navbar/header ikut berganti
        $this->dispatch('toast', teks: 'Foto profil disimpan.');
    }

    public function batalFoto(): void
    {
        $this->foto = null;
        $this->fotoSiap = false;
        $this->resetErrorBag('foto');
    }

    public function hapusFoto(): void
    {
        FotoProfil::hapus(Auth::user());
        $this->dispatch('avatar-diubah', url: null);
        $this->dispatch('toast', teks: 'Foto profil dihapus.');
    }

    public function render(): View
    {
        $user = $this->pengguna();
        $staf = $user->isStaff();
        $c = $user->customer;
        $tahunIni = (int) now()->year;
        // Tahun lahir: 17 sampai 100 tahun lalu, terbaru dulu; tahun tersimpan di luar rentang itu tetap bisa dipilih
        $tahun = range($tahunIni - 17, $tahunIni - 100);
        if ($this->lahirTahun !== '' && ! in_array((int) $this->lahirTahun, $tahun, true)) {
            $tahun[] = (int) $this->lahirTahun;
            rsort($tahun);
        }

        $data = [
            'user' => $user,
            'staf' => $staf,
            'google' => $user->socialAccounts->firstWhere('provider', 'google'),
            'adaSandi' => $user->password !== null,
            'pilihanTahun' => $tahun,
            'jumlahHari' => $this->jumlahHari(),
            'jumlah' => $c ? [
                'reservasi' => $c->reservations()->count(),
                'layanan' => ServiceOrder::where('customer_id', $c->id)->count(),
                'aula' => HallBooking::where('customer_id', $c->id)->count(),
            ] : null,
        ];

        return $staf
            ? view('livewire.tamu.profil', $data)->layout('components.layouts.staf', ['title' => 'Profil'])
            : view('livewire.tamu.profil', $data)->layout('components.layouts.guest', ['title' => 'Profil']);
    }
}
