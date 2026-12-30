<?php

namespace App\Livewire\Tamu;

use App\Livewire\Concerns\JebakanBot;
use App\Models\Hall;
use App\Rules\EmailWajar;
use App\Rules\NomorHp;
use App\Services\Layanan\AulaService;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Notifikasi\NotifikasiManager;
use App\Support\BatasPublik;
use App\Support\Pelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use App\Support\Rapikan;
use App\Support\TokenSekali;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Js;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * Pengajuan wajib masuk akun tamu (keputusan pemilik, pola pengajuan instansi): jendela masuk dibuka saat halaman dimuat
 * dan saat Kirim pengajuan; isian disimpan sebagai draf di session (SESI_DRAF) lalu dipulihkan setelah masuk.
 *
 * Halaman /aula/ajukan: formulir pengajuan sewa (informasi aula di /aula, InfoLayananController). Jadwal pemesanan lain tidak ditampilkan; bentrok tetap dicek. Tamu tidak mengisi harga;
 * kisaran tarif per hari (Hall::tarif) hanya informasi, harga sewa dirundingkan staf lalu ditetapkan Manager saat menyetujui.
 */
class SewaAula extends Component
{
    use JebakanBot;

    public const SESI_DRAF = 'sewa-aula-draf';

    /** Isian yang disimpan sebagai draf sebelum masuk akun. */
    private const ISIAN_DRAF = ['aula', 'tanggal', 'jamMulai', 'tanggalSelesai', 'jamSelesai', 'peserta', 'keperluan', 'instansi', 'nama', 'hp', 'email', 'catatan'];

    /** Isian dipulihkan dari draf setelah masuk akun. */
    #[Locked]
    public bool $dipulihkan = false;

    public string $aula = '';

    public string $tanggal = '';

    public string $jamMulai = '08:00';

    public string $tanggalSelesai = '';

    /** Sewa dihitung per hari penuh; jam acara hanya untuk persiapan ruangan dan konsumsi. */
    public string $jamSelesai = '16:00';

    public string $peserta = '';

    public string $keperluan = '';

    public string $instansi = '';

    public string $nama = '';

    public string $hp = '';

    public string $email = '';

    public string $catatan = '';

    /** Kode pemesanan setelah pengajuan terkirim. */
    #[Locked]
    public ?string $terkirim = null;

    /** Token sekali pakai formulir ini (TokenSekali): kiriman ganda hanya membuat satu pesanan. */
    #[Locked]
    public string $tokenKirim = '';

    public function mount(): void
    {
        $this->tokenKirim = TokenSekali::buat('sewa-aula');
        $this->aula = (string) Hall::where('is_active', true)->orderBy('id')->value('id');
        // Penanggung jawab acara belum tentu pemilik akun: data kontaknya diisi sendiri, tidak diambil dari akun
        if (Auth::check() && is_array($draf = session()->pull(self::SESI_DRAF))) {
            foreach (self::ISIAN_DRAF as $k) {
                if (isset($draf[$k]) && is_string($draf[$k])) {
                    $this->{$k} = mb_substr($draf[$k], 0, 200);
                }
            }
            $this->dipulihkan = true;
        }
    }

    /** Isi event buka-akun: kembali ke formulir ini setelah masuk atau daftar. */
    public static function bukaMasuk(): array
    {
        return ['mode' => 'masuk', 'kembali' => route('aula.ajukan')];
    }

    /** Atribut @click.prevent tombol "Ajukan sewa" untuk tamu belum masuk (href tetap /aula/ajukan tanpa JavaScript). */
    public static function klikMasuk(): string
    {
        return Auth::check() ? '' : ' x-data @click.prevent="'.e("\$dispatch('buka-akun', ".Js::from(self::bukaMasuk()).')').'" data-masuk-aula-dulu';
    }

    /** Waktu mulai dan selesai dari isian; null bila belum lengkap atau tidak valid. */
    private function waktu(): ?array
    {
        try {
            $mulai = CarbonImmutable::createFromFormat('Y-m-d H:i', $this->tanggal.' '.$this->jamMulai);
            $selesai = CarbonImmutable::createFromFormat('Y-m-d H:i', ($this->tanggalSelesai ?: $this->tanggal).' '.$this->jamSelesai);
        } catch (Throwable) {
            return null;
        }

        return $mulai && $selesai ? [$mulai, $selesai] : null;
    }

    /** Tanggal mulai berubah: tanggal berakhir di luar rentang (mulai sampai mulai + 6 hari) dikosongkan. */
    public function updatedTanggal(): void
    {
        $this->tanggalSelesai = AulaService::rapikanTanggalAkhir($this->tanggal, $this->tanggalSelesai);
    }

    /** Selesai satu pengajuan: formulir untuk jadwal lain memakai token baru. */
    public function ajukanLagi(): void
    {
        $this->terkirim = null;
        $this->tokenKirim = TokenSekali::buat('sewa-aula');
    }

    public function kirim(AulaService $layanan, NotifikasiLayanan $notifikasi): void
    {
        // Kiriman ulang dengan token yang sama: tampilkan pengajuan yang sudah terkirim
        if ($ada = TokenSekali::hasil($this->tokenKirim)) {
            $this->terkirim = $ada['kode'];

            return;
        }
        $this->nama = PersonName::normalize($this->nama);
        $this->hp = Phone::normalizeInput($this->hp);
        $this->email = Str::lower(trim($this->email));
        $this->keperluan = Rapikan::teks($this->keperluan);
        $this->instansi = Rapikan::teks($this->instansi);
        $this->catatan = Rapikan::teks($this->catatan);
        $this->validate([
            'aula' => ['required', Rule::exists('halls', 'id')->where('is_active', true)],
            'tanggal' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'jamMulai' => ['required', 'date_format:H:i'],
            'tanggalSelesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:tanggal'],
            'jamSelesai' => ['required', 'date_format:H:i'],
            'peserta' => ['required', 'integer', 'min:1', 'max:2000'],
            'keperluan' => ['required', 'string', 'min:3', 'max:150'],
            'instansi' => ['nullable', 'string', 'max:150'],
            'nama' => ['required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'hp' => ['required', new NomorHp('Nomor WhatsApp belum benar. Gunakan format 08xxxxxxxxxx.')],
            'email' => ['required', 'max:150', new EmailWajar],
            'catatan' => ['nullable', 'string', 'max:200'],
        ], [
            // Nama isian di pesan mengikuti label formulir
            'tanggal.required' => 'Tanggal mulai wajib diisi.',
            'tanggal.date_format' => 'Tanggal mulai belum benar. Pilih tanggal dari kalender.',
            'tanggal.after_or_equal' => 'Tanggal mulai sudah lewat. Pilih hari ini atau tanggal sesudahnya.',
            'tanggalSelesai.date_format' => 'Tanggal berakhir belum benar. Pilih tanggal dari kalender.',
            'tanggalSelesai.after_or_equal' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai.',
            'jamMulai.*' => 'Jam mulai wajib diisi.',
            'jamSelesai.*' => 'Jam selesai wajib diisi.',
            'peserta.required' => 'Perkiraan jumlah peserta wajib diisi.',
            'peserta.*' => 'Jumlah peserta belum benar. Isi dengan angka, misalnya 50.',
            'keperluan.required' => 'Nama atau jenis acara wajib diisi.',
            'keperluan.min' => 'Nama atau jenis acara minimal 3 huruf.',
            'nama.required' => 'Nama kontak wajib diisi.',
            'nama.min' => 'Nama kontak minimal 3 huruf.',
            'nama.regex' => PersonName::MESSAGE,
            'hp.required' => 'Nomor WhatsApp wajib diisi.',
            'email.required' => 'Wajib diisi.',
            'catatan.max' => 'Catatan tambahan terlalu panjang. Isi paling banyak 200 karakter.',
        ]);
        [$mulai, $selesai] = $this->waktu() ?? [null, null];
        if (! $mulai) {
            $this->addError('jamMulai', 'Waktu acara belum benar. Periksa lagi tanggal, jam mulai, dan jam selesai.');

            return;
        }
        // Wajib masuk akun: isian disimpan sebagai draf, lalu jendela masuk dibuka (kembali ke formulir ini)
        if (! Auth::check()) {
            session()->put(self::SESI_DRAF, collect(self::ISIAN_DRAF)->mapWithKeys(fn ($k) => [$k => (string) $this->{$k}])->all());
            $this->dispatch('buka-akun', ...self::bukaMasuk());

            return;
        }
        // Penangkal bot dan batas percobaan per nomor WhatsApp dan per IP
        $this->periksaJebakan('sewa-aula');
        BatasPublik::periksa('sewa-aula', $this->hp);

        $hasil = TokenSekali::jalankan($this->tokenKirim, 60, function () use ($layanan, $notifikasi, $mulai, $selesai) {
            $penyewa = Pelanggan::dariIsian(['name' => $this->nama, 'phone' => $this->hp, 'email' => $this->email ?: null], Auth::user(), 'hp');
            $catatan = collect([$this->instansi !== '' ? 'Instansi: '.trim($this->instansi) : null, trim($this->catatan) ?: null])->filter()->join("\n");
            $b = $layanan->ajukan($penyewa, Hall::findOrFail((int) $this->aula), $mulai, $selesai, (int) $this->peserta, trim($this->keperluan), $catatan ?: null);
            $notifikasi->aula($b);
            // BPMN 4.2.1: Manager diberi tahu pengajuan baru
            app(NotifikasiManager::class)->pengajuanAula($b);

            return ['kode' => $b->booking_code, 'url' => route('cek')];
        });

        $this->terkirim = $hasil['kode'];
        $this->reset('tanggal', 'tanggalSelesai', 'peserta', 'keperluan', 'catatan');
    }

    public function render(): View
    {
        $aula = Hall::where('is_active', true)->orderBy('id')->get();
        $dipilih = $aula->firstWhere('id', (int) $this->aula) ?? $aula->first();
        $waktu = $this->waktu();
        // Aula disewa per hari penuh: bentrok dicek per tanggal, jam berapa pun
        $bentrok = $dipilih && $waktu && $waktu[1]->toDateString() >= $waktu[0]->toDateString() ? app(AulaService::class)->bentrok($dipilih->id, $waktu[0], $waktu[1]) : null;

        return view('livewire.tamu.sewa-aula', [
            'daftarAula' => $aula,
            'dipilih' => $dipilih,
            'bentrok' => $bentrok,
            'teksBentrok' => $bentrok ? AulaService::teksBentrok($bentrok, ...$waktu) : null,
            'terpakai' => $dipilih ? app(AulaService::class)->tanggalTerpakai($dipilih->id) : [],
            'tarif' => Hall::tarif(),
            'bukaMasuk' => Auth::check() ? null : self::bukaMasuk(),
        ])->layout('components.layouts.guest', ['title' => 'Ajukan sewa aula']);
    }
}
