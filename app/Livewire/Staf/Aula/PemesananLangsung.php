<?php

namespace App\Livewire\Staf\Aula;

use App\Models\Customer;
use App\Models\Hall;
use App\Models\HallBooking;
use App\Models\Institution;
use App\Rules\NomorHp;
use App\Services\Keuangan\PembayaranService;
use App\Services\Layanan\AulaService;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Support\Pelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;
use Throwable;

/**
 * Pemesanan aula langsung oleh Manager (penyewa datang atau menelepon, tanpa akun): tanpa tahap pengajuan, langsung
 * terkonfirmasi dengan harga akhir (AulaService::buatLangsung, satu transaksi dan kunci aula). Bayar langsung: uang muka
 * sekarang, lunas sekarang, atau bayar nanti menurut AulaService::jadwalBayar sejak disimpan. Instansi yang sedang
 * menginap pada tanggal acara bisa ikut tagihan reservasinya.
 */
class PemesananLangsung extends Component
{
    /** perorangan | instansi */
    public string $jenis = 'perorangan';

    /* Perorangan: pilih pelanggan yang ada atau isi penyewa baru */
    public string $cariPelanggan = '';

    public ?int $pelangganId = null;

    public string $nama = '';

    public string $hp = '';

    public string $email = '';

    /* Instansi: instansi terdaftar dan penanggung jawabnya ('baru' = isi nama dan nomor) */
    public string $instansiId = '';

    public string $picId = '';

    public string $aulaId = '';

    public string $acara = '';

    public string $peserta = '';

    public string $tanggal = '';

    /** Kosong = satu hari. */
    public string $tanggalSelesai = '';

    public string $jamMulai = '08:00';

    public string $jamSelesai = '16:00';

    public string $harga = '';

    /** nanti | dp | lunas (bayar langsung) */
    public string $bayar = 'nanti';

    /** langsung | reservasi (instansi yang sedang menginap) */
    public string $tagih = 'langsung';

    public string $ikut = '';

    public string $metode = 'cash';

    public string $catatan = '';

    public function mount(): void
    {
        Gate::authorize('approve-halls');
        $this->aulaId = (string) Hall::where('is_active', true)->orderBy('id')->value('id');
    }

    public function updatedJenis(): void
    {
        $this->resetValidation();
    }

    public function updatedInstansiId(): void
    {
        $this->picId = '';
    }

    public function updatedTanggal(): void
    {
        $this->tanggalSelesai = AulaService::rapikanTanggalAkhir($this->tanggal, $this->tanggalSelesai);
    }

    public function pilihTagih(string $tagih, string $ikut = ''): void
    {
        $this->tagih = $tagih === 'reservasi' ? 'reservasi' : 'langsung';
        $this->ikut = $this->tagih === 'reservasi' ? $ikut : '';
        $this->resetValidation('ikut');
    }

    public function pilihPelanggan(int $id): void
    {
        $c = Customer::findOrFail($id);
        $this->pelangganId = $c->id;
        $this->cariPelanggan = '';
        $this->resetValidation(['nama', 'hp']);
    }

    public function lepasPelanggan(): void
    {
        $this->pelangganId = null;
    }

    private function aula(): ?Hall
    {
        return Hall::where('is_active', true)->find((int) $this->aulaId);
    }

    /** [mulai, selesai] dari isian tanggal dan jam, null bila belum lengkap. */
    private function waktu(): ?array
    {
        try {
            if ($this->tanggal === '' || $this->jamMulai === '' || $this->jamSelesai === '') {
                return null;
            }

            return [CarbonImmutable::createFromFormat('Y-m-d H:i', $this->tanggal.' '.$this->jamMulai),
                CarbonImmutable::createFromFormat('Y-m-d H:i', ($this->tanggalSelesai ?: $this->tanggal).' '.$this->jamSelesai)];
        } catch (Throwable) {
            return null;
        }
    }

    /** Pemeriksaan jadwal langsung: ['nada' => ok|galat, 'teks' => ...] atau null bila belum lengkap. */
    private function cekJadwal(?Hall $aula): ?array
    {
        $w = $this->waktu();
        if (! $aula || ! $w) {
            return null;
        }
        [$mulai, $selesai] = $w;
        $tgl = HallBooking::hitungHari($mulai, $selesai) > 1 ? HallBooking::rentangTanggal($mulai, $selesai) : $mulai->translatedFormat('l, j F Y');
        if ($lain = app(AulaService::class)->bentrok($aula->id, $mulai, $selesai)) {
            return ['nada' => 'galat', 'teks' => AulaService::teksBentrok($lain, $mulai, $selesai)];
        }
        if ($mulai->lt(now())) {
            return ['nada' => 'galat', 'teks' => 'Jam mulai sudah lewat. Pilih jam atau tanggal lain.'];
        }
        if ($selesai->lte($mulai)) {
            return ['nada' => 'galat', 'teks' => 'Jam selesai harus setelah jam mulai.'];
        }

        return ['nada' => 'ok', 'teks' => "{$aula->name} kosong pada {$tgl}."];
    }

    public function simpan(AulaService $layanan, NotifikasiLayanan $notifikasi)
    {
        Gate::authorize('approve-halls');
        $aula = $this->aula();
        $instansi = $this->jenis === 'instansi';
        $baruPerorangan = ! $instansi && $this->pelangganId === null;
        $baruPic = $instansi && $this->picId === 'baru';
        if ($baruPerorangan || $baruPic) {
            $this->nama = PersonName::normalize($this->nama);
            $this->hp = Phone::normalizeInput($this->hp);
        }
        $this->validate([
            'jenis' => ['required', Rule::in(['perorangan', 'instansi'])],
            'aulaId' => ['required', Rule::exists('halls', 'id')->where('is_active', true)],
            'nama' => [$baruPerorangan || $baruPic ? 'required' : 'nullable', 'string', 'min:3', 'max:100', PersonName::rule()],
            'hp' => [$baruPerorangan || $baruPic ? 'required' : 'nullable', new NomorHp],
            'email' => ['nullable', 'email', 'max:100'],
            'instansiId' => [$instansi ? 'required' : 'nullable', Rule::exists('institutions', 'id')],
            'picId' => [$instansi ? 'required' : 'nullable'],
            'acara' => ['required', 'string', 'max:150'],
            'peserta' => ['required', 'integer', 'min:1', 'max:'.($aula?->capacity ?? 1000)],
            'tanggal' => ['required', 'date_format:Y-m-d'],
            'tanggalSelesai' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:tanggal'],
            'jamMulai' => ['required', 'date_format:H:i'],
            'jamSelesai' => ['required', 'date_format:H:i'],
            'harga' => ['required', 'numeric', 'min:1000'],
            'bayar' => [Rule::in(['nanti', 'dp', 'lunas'])],
            'tagih' => [Rule::in(['langsung', 'reservasi'])],
            'metode' => [$this->bayarSekarang() ? 'required' : 'nullable', Rule::in(array_keys(self::metodeBayar()))],
            'catatan' => ['nullable', 'string', 'max:200'],
        ], [
            'nama.required' => $instansi ? 'Isi nama penanggung jawab.' : 'Isi nama penyewa.',
            'nama.regex' => PersonName::MESSAGE,
            'hp.required' => 'Isi nomor WhatsApp. Gunakan format 08xxxxxxxxxx.',
            'email.email' => 'Email belum benar. Contoh: nama@contoh.com.',
            'instansiId.required' => 'Pilih instansi.',
            'picId.required' => 'Pilih penanggung jawab instansi.',
            'acara.required' => 'Isi nama acara.',
            'peserta.required' => 'Isi jumlah peserta.',
            'peserta.max' => 'Peserta melebihi kapasitas '.($aula?->capacity ?? '').' orang.',
            'peserta.*' => 'Isi jumlah peserta dengan angka.',
            'tanggal.required' => 'Pilih tanggal mulai.',
            'tanggalSelesai.*' => 'Tanggal berakhir tidak boleh sebelum tanggal mulai.',
            'harga.*' => 'Isi harga akhir sewa dalam rupiah.',
            'metode.*' => 'Pilih cara bayar.',
        ]);
        $w = $this->waktu();
        if (! $w) {
            $this->addError('jamMulai', 'Jam belum benar. Pilih jam mulai dan jam selesai.');

            return null;
        }

        $inst = $instansi ? Institution::findOrFail((int) $this->instansiId) : null;
        if ($instansi && ! $baruPic && ! $inst->customers()->whereKey((int) $this->picId)->exists()) {
            $this->addError('picId', 'Pilih penanggung jawab dari instansi ini.');

            return null;
        }
        try {
            $penyewa = match (true) {
                $baruPerorangan || $baruPic => Pelanggan::dariIsian(['name' => $this->nama, 'phone' => $this->hp, 'email' => $this->email ?: null], null, 'hp'),
                $instansi => Customer::findOrFail((int) $this->picId),
                default => Customer::findOrFail($this->pelangganId),
            };
            if ($inst && $penyewa->institution_id === null) {
                $penyewa->update(['institution_id' => $inst->id]);
            }
            $ikut = $this->tagih === 'reservasi' ? AulaService::reservasiInstansi($penyewa, $w[0], $w[1])->firstWhere('id', (int) $this->ikut) : null;
            if ($this->tagih === 'reservasi' && ! $ikut) {
                $this->addError('ikut', 'Pilih reservasi yang mencakup tanggal acara.');

                return null;
            }
            $b = $layanan->buatLangsung($penyewa, $aula, $w[0], $w[1], (int) $this->peserta, trim($this->acara),
                trim($this->catatan) ?: null, (float) $this->harga, $ikut, $this->bayarSekarang() ? $this->bayar : null,
                $this->bayarSekarang() ? $this->metode : null, Auth::user());
        } catch (ValidationException $e) {
            // Galat layanan (jadwal, kapasitas, harga) ke isian halaman ini
            $peta = ['mulai' => 'jamMulai', 'selesai' => 'jamSelesai', 'aula' => 'aulaId', 'bayar' => 'bayar'];
            foreach ($e->errors() as $kunci => $pesan) {
                $this->addError($peta[$kunci] ?? $kunci, $pesan[0]);
            }

            return null;
        }
        // Pembayaran yang dicatat saat simpan sudah tercantum di pesan konfirmasi: pesan "diterima/lunas" tidak dikirim lagi
        if ($this->bayarSekarang()) {
            cache()->add('terkirim:aula-bayar:'.$b->id.':'.($b->invoice?->status === 'paid' ? 'lunas' : 'dp'), true, now()->addDays(60));
        }
        $notifikasi->aula($b);
        session()->flash('status', "Pemesanan {$b->booking_code} dibuat dan langsung terkonfirmasi.");

        return $this->redirectRoute('staf.aula-pemesanan', ['tab' => 'terkonfirmasi']);
    }

    private function bayarSekarang(): bool
    {
        return $this->tagih !== 'reservasi' && in_array($this->bayar, ['dp', 'lunas'], true);
    }

    /** Cara bayar di resepsionis: tunai, QRIS, kartu EDC (tanpa transfer bank manual). */
    public static function metodeBayar(): array
    {
        return array_intersect_key(PembayaranService::METODE, array_flip(['cash', 'qris', 'debit_card', 'credit_card']));
    }

    /** Penyewa yang terpilih saat ini (untuk mencari reservasi instansi yang sedang menginap), tanpa membuat data baru. */
    private function penyewaTerpilih(): ?Customer
    {
        return match (true) {
            $this->jenis === 'instansi' && $this->picId !== '' && $this->picId !== 'baru' => Customer::find((int) $this->picId),
            $this->jenis === 'instansi' && $this->instansiId !== '' => (new Customer)->forceFill(['institution_id' => (int) $this->instansiId]),
            $this->pelangganId !== null => Customer::find($this->pelangganId),
            default => null,
        };
    }

    public function render(): View
    {
        $aula = $this->aula();
        $kata = trim($this->cariPelanggan);
        $suka = '%'.addcslashes($kata, '%_\\').'%';
        $w = $this->waktu();
        $calon = $w ? AulaService::reservasiInstansi($this->penyewaTerpilih(), $w[0], $w[1]) : collect();
        if ($this->tagih === 'reservasi' && ! $calon->contains('id', (int) $this->ikut)) {
            $this->tagih = 'langsung';
            $this->ikut = '';
        }
        // Pratinjau jadwal bayar bila disimpan sekarang
        $jadwal = $w && is_numeric($this->harga) && (float) $this->harga > 0
            ? AulaService::jadwalBayar(new HallBooking(['start_at' => $w[0], 'end_at' => $w[1], 'rental_price' => (float) $this->harga]), now())
            : null;
        if ($this->bayar === 'dp' && $jadwal && $jadwal['skema'] !== 'bertahap') {
            $this->bayar = 'lunas';
        }

        return view('livewire.staf.aula.pemesanan-langsung', [
            'aula' => $aula,
            'daftarAula' => Hall::where('is_active', true)->orderBy('id')->pluck('name', 'id'),
            'tarif' => Hall::tarif(),
            'hasilCari' => $this->jenis === 'perorangan' && $this->pelangganId === null && mb_strlen($kata) >= 2
                ? Customer::where(fn ($q) => $q->where('full_name', 'like', $suka)->orWhere('phone', 'like', $suka))->orderBy('full_name')->limit(6)->get()
                : collect(),
            'pelanggan' => $this->pelangganId ? Customer::find($this->pelangganId) : null,
            'daftarInstansi' => Institution::orderBy('name')->pluck('name', 'id'),
            'instansi' => $this->instansiId !== '' ? Institution::find((int) $this->instansiId) : null,
            'daftarPic' => $this->instansiId !== '' ? Customer::where('institution_id', (int) $this->instansiId)->orderBy('full_name')->get() : collect(),
            'cekJadwal' => $this->cekJadwal($aula),
            'waktu' => $w,
            'jadwal' => $jadwal,
            'calonReservasi' => $calon,
            'jumlahHari' => $w ? HallBooking::hitungHari($w[0], $w[1]) : 1,
            'terpakai' => $aula ? app(AulaService::class)->tanggalTerpakai($aula->id) : [],
            'metodeBayar' => self::metodeBayar(),
        ])->layout('components.layouts.staf', ['title' => 'Pemesanan Aula Langsung']);
    }
}
