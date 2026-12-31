<?php

namespace App\Livewire\Staf\Aula;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\Hall;
use App\Models\HallBooking;
use App\Rules\NomorHp;
use App\Services\Keuangan\NotaPdf;
use App\Services\Layanan\AulaService;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Notifikasi\NotifikasiManager;
use App\Services\Notifikasi\WhatsAppService;
use App\Support\Pelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

/**
 * Pemesanan Aula. Semua keputusan hanya Manager (manage-halls/approve-halls): mencatat pengajuan, menyetujui dengan
 * harga akhir (bayar langsung menurut AulaService::jadwalBayar, atau ikut tagihan reservasi instansi yang sedang
 * menginap), menolak, dan membatalkan (uang muka kembali atau hangus, AulaService::rincianBatal). Acara selesai
 * ditandai otomatis oleh penjadwal. FO melihat dan mencatat pembayaran di Nota.
 * Pengguna tanpa manage-halls/approve-halls/record-hall-payment (F&B) hanya melihat jadwal yang sudah terkonfirmasi, untuk persiapan
 * konsumsi: tanpa tab Menunggu, tanpa nomor WhatsApp penyewa, harga, nota, dan aksi apa pun.
 */
class PemesananAula extends Component
{
    use DengarDenyut;
    use WithPagination;

    /** Status yang boleh dilihat pengguna lihat saja. */
    public const STATUS_LIHAT_SAJA = ['confirmed', 'completed'];

    /** Saringan status tab Riwayat. */
    public const STATUS_RIWAYAT = ['completed' => 'Selesai', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    /* Saringan tab Riwayat (kode, nama acara, penyewa; status; rentang tanggal acara start_at) */
    #[Url(except: '')]
    public string $cari = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $dari = '';

    #[Url(except: '')]
    public string $sampai = '';

    /** menunggu | terkonfirmasi | riwayat */
    #[Url(except: 'menunggu')]
    public string $tab = 'menunggu';

    /** Buka detail pemesanan tertentu, misalnya dari Kalender Aula. */
    #[Url(as: 'buka', except: null)]
    #[Locked]
    public ?int $selectedId = null;

    /** setuju | tolak | batal */
    public string $aksi = '';

    public string $harga = '';

    /** langsung (nota aula sendiri) | reservasi (ikut tagihan reservasi instansi) */
    public string $tagih = 'langsung';

    /** Id reservasi instansi untuk "Ikut tagihan reservasi". */
    public string $ikut = '';

    public string $alasan = '';

    /* Formulir pemesanan baru, tampil sebagai halaman di tempat daftar (?catat=1 bisa dimuat ulang) */
    #[Url(as: 'catat', except: false)]
    public bool $formBaru = false;

    public array $baru = [];

    public function mount(): void
    {
        Gate::authorize('view-halls');
        if ($this->selectedId && ! $this->terlihat()->whereKey($this->selectedId)->exists()) {
            $this->selectedId = null;
        }
        if (self::lihatSaja() && $this->tab === 'menunggu') {
            $this->tab = 'terkonfirmasi';
        }
        if ($this->formBaru) {
            $this->formBaru = false;
            if (Gate::allows('manage-halls')) {
                $this->bukaBaru();
            }
        }
    }

    /**
     * Tidak bisa mengelola, menyetujui, maupun mencatat pembayaran aula (F&B): hanya melihat jadwal terkonfirmasi.
     * FO (record-hall-payment) melihat semua pemesanan, nomor penyewa, dan tagihan tanpa tombol keputusan.
     */
    public static function lihatSaja(): bool
    {
        return ! Gate::any(['manage-halls', 'approve-halls', 'record-hall-payment']);
    }

    /** Pemesanan yang boleh dilihat pengguna ini. */
    private function terlihat()
    {
        return HallBooking::query()->when(self::lihatSaja(), fn ($q) => $q->whereIn('status', self::STATUS_LIHAT_SAJA));
    }

    public function updatedTab(): void
    {
        if (self::lihatSaja() && $this->tab === 'menunggu') {
            $this->tab = 'terkonfirmasi';
        }
        $this->resetPage();
    }

    public function updated(string $nama): void
    {
        if (in_array($nama, ['cari', 'status', 'dari', 'sampai'], true)) {
            $this->resetPage();
        }
    }

    /** Formulir catat: tanggal selesai mengikuti tanggal mulai (AulaService::rapikanTanggalAkhir). */
    public function updatedBaru(mixed $nilai, string $kunci): void
    {
        if ($kunci === 'tanggal') {
            $this->baru['tanggal_selesai'] = AulaService::rapikanTanggalAkhir((string) $nilai, (string) ($this->baru['tanggal_selesai'] ?? ''));
        }
    }

    public function resetSaringan(): void
    {
        $this->reset('cari', 'status', 'dari', 'sampai');
        $this->resetPage();
    }

    /** Tombol di kartu daftar: buka detail lalu panel aksinya (Setujui, Tolak, Batalkan). */
    public function aksiKartu(int $id, string $aksi): void
    {
        $this->open($id);
        $this->mulai($aksi);
    }

    /** "Tolak (kedaluwarsa)": pengajuan yang lewat batas keputusan, langsung ditolak dengan alasan tetap. */
    public function tolakKedaluwarsa(int $id, AulaService $layanan, NotifikasiLayanan $notifikasi): void
    {
        Gate::authorize('approve-halls');
        $b = $this->terlihat()->findOrFail($id);
        if ($b->status !== 'pending' || AulaService::batasKeputusan($b)->isFuture()) {
            $this->dispatch('toast', teks: 'Hanya pengajuan yang sudah lewat batas keputusan yang bisa ditolak di sini.');

            return;
        }
        $layanan->tolak($b, AulaService::ALASAN_KEDALUWARSA);
        $notifikasi->aula($b->fresh());
        $this->dispatch('toast', teks: "Pemesanan {$b->booking_code} ditolak (kedaluwarsa).");
    }

    public function open(int $id): void
    {
        $this->formBaru = false;
        $this->selectedId = $this->terlihat()->findOrFail($id)->id;
        $this->tutupAksi();
    }

    public function close(): void
    {
        $this->selectedId = null;
        $this->tutupAksi();
    }

    public function tutupAksi(): void
    {
        $this->reset('aksi', 'harga', 'tagih', 'ikut', 'alasan');
        $this->resetValidation();
    }

    public function mulai(string $aksi): void
    {
        Gate::authorize('approve-halls');
        $b = $this->terpilih();
        $this->tutupAksi();
        $this->aksi = in_array($aksi, ['setuju', 'tolak', 'batal'], true) ? $aksi : '';
        $this->harga = $b->hargaDisepakati() ? (string) (int) $b->rental_price : '';
        // Instansi yang sedang menginap pada tanggal acara: bawaannya ikut tagihan reservasi
        $calon = AulaService::reservasiInstansi($b->customer, $b->start_at, $b->end_at);
        $this->tagih = $calon->isNotEmpty() ? 'reservasi' : 'langsung';
        $this->ikut = $calon->isNotEmpty() ? (string) $calon->first()->id : '';
    }

    public function pilihTagih(string $tagih, string $ikut = ''): void
    {
        $this->tagih = $tagih === 'reservasi' ? 'reservasi' : 'langsung';
        $this->ikut = $this->tagih === 'reservasi' ? $ikut : '';
        $this->resetValidation('ikut');
    }

    public function setujui(AulaService $layanan, NotifikasiLayanan $notifikasi): void
    {
        Gate::authorize('approve-halls');
        $this->validate([
            'harga' => 'required|numeric|min:1000',
            'tagih' => ['required', Rule::in(['langsung', 'reservasi'])],
            'ikut' => [$this->tagih === 'reservasi' ? 'required' : 'nullable'],
        ], ['harga.*' => 'Isi harga sewa yang disepakati.', 'ikut.required' => 'Pilih reservasi yang ditagih.']);
        $b = $this->terpilih();
        $ikut = $this->tagih === 'reservasi'
            ? AulaService::reservasiInstansi($b->customer, $b->start_at, $b->end_at)->firstWhere('id', (int) $this->ikut) : null;
        if ($this->tagih === 'reservasi' && ! $ikut) {
            $this->addError('ikut', 'Reservasi ini tidak mencakup tanggal acara.');

            return;
        }
        $layanan->setujui($b, (float) $this->harga, $ikut, null, Auth::user());
        $notifikasi->aula($b->fresh());
        $this->selesai("Pemesanan {$b->booking_code} disetujui.");
    }

    public function tolak(AulaService $layanan, NotifikasiLayanan $notifikasi): void
    {
        Gate::authorize('approve-halls');
        $this->validate(['alasan' => 'required|string|max:150'], ['alasan.required' => 'Isi alasan; dikirim ke penyewa.']);
        $b = $this->terpilih();
        $layanan->tolak($b, trim($this->alasan));
        $notifikasi->aula($b->fresh());
        $this->selesai("Pemesanan {$b->booking_code} ditolak.");
    }

    /** Batal atas permintaan penyewa: uang muka kembali atau hangus menurut AulaService::rincianBatal. */
    public function batalkan(AulaService $layanan, NotifikasiLayanan $notifikasi): void
    {
        Gate::authorize('approve-halls');
        $this->validate(['alasan' => 'required|string|max:150'], ['alasan.required' => 'Isi alasan pembatalan.']);
        $b = $this->terpilih();
        $layanan->batalkan($b, trim($this->alasan), Auth::user());
        $notifikasi->aula($b->fresh());
        $this->selesai("Pemesanan {$b->booking_code} dibatalkan.");
    }

    public function bukaBaru(): void
    {
        Gate::authorize('manage-halls');
        $this->baru = ['aula' => (string) Hall::where('is_active', true)->orderBy('id')->value('id'), 'nama' => '', 'hp' => '', 'instansi' => '',
            'tanggal' => '', 'mulai' => '08:00', 'tanggal_selesai' => '', 'selesai' => '12:00', 'peserta' => '', 'keperluan' => '', 'catatan' => ''];
        $this->resetValidation();
        $this->selectedId = null;
        $this->tutupAksi();
        $this->formBaru = true;
    }

    public function tutupBaru(): void
    {
        $this->formBaru = false;
        $this->baru = [];
        $this->resetValidation();
    }

    public function simpanBaru(AulaService $layanan, NotifikasiLayanan $notifikasi): void
    {
        Gate::authorize('manage-halls');
        $this->baru['nama'] = PersonName::normalize((string) ($this->baru['nama'] ?? ''));
        $this->baru['hp'] = Phone::normalizeInput((string) ($this->baru['hp'] ?? ''));
        $this->validate([
            'baru.aula' => ['required', Rule::exists('halls', 'id')],
            'baru.nama' => ['required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'baru.hp' => ['required', new NomorHp],
            'baru.instansi' => ['nullable', 'string', 'max:150'],
            'baru.tanggal' => ['required', 'date_format:Y-m-d'],
            'baru.mulai' => ['required', 'date_format:H:i'],
            'baru.tanggal_selesai' => ['nullable', 'date_format:Y-m-d'],
            'baru.selesai' => ['required', 'date_format:H:i'],
            'baru.peserta' => ['required', 'integer', 'min:1'],
            'baru.keperluan' => ['required', 'string', 'max:150'],
            'baru.catatan' => ['nullable', 'string', 'max:200'],
        ], [
            'baru.nama.required' => 'Isi nama penyewa.',
            'baru.nama.regex' => PersonName::MESSAGE,
            'baru.hp.required' => 'Isi nomor WhatsApp.',
            'baru.tanggal.required' => 'Pilih tanggal.',
            'baru.peserta.*' => 'Isi jumlah peserta.',
            'baru.keperluan.required' => 'Isi jenis acara.',
        ]);
        try {
            $mulai = CarbonImmutable::createFromFormat('Y-m-d H:i', $this->baru['tanggal'].' '.$this->baru['mulai']);
            $selesai = CarbonImmutable::createFromFormat('Y-m-d H:i', ($this->baru['tanggal_selesai'] ?: $this->baru['tanggal']).' '.$this->baru['selesai']);
        } catch (Throwable) {
            $this->addError('baru.mulai', 'Tanggal atau jam belum benar. Pilih ulang.');

            return;
        }
        $penyewa = Pelanggan::dariIsian(['name' => $this->baru['nama'], 'phone' => $this->baru['hp']], null, 'baru.hp');
        $catatan = collect([$this->baru['instansi'] ? 'Instansi: '.trim($this->baru['instansi']) : null, trim((string) $this->baru['catatan']) ?: null])->filter()->join("\n");
        try {
            $b = $layanan->ajukan($penyewa, Hall::findOrFail((int) $this->baru['aula']), $mulai, $selesai, (int) $this->baru['peserta'],
                trim($this->baru['keperluan']), $catatan ?: null, Auth::user());
        } catch (ValidationException $e) {
            // Galat jadwal dari layanan ditampilkan di kolom formulir ini
            foreach ($e->errors() as $kunci => $pesan) {
                $this->addError('baru.'.$kunci, $pesan[0]);
            }

            return;
        }
        $notifikasi->aula($b);
        app(NotifikasiManager::class)->pengajuanAula($b, Auth::user());
        $this->tutupBaru();
        // Pemesanan baru menunggu persetujuan: tampilkan di tab Menunggu
        $this->tab = 'menunggu';
        $this->dispatch('toast', teks: "Pemesanan {$b->booking_code} dicatat.");
    }

    private function selesai(string $pesan): void
    {
        $this->tutupAksi();
        $this->dispatch('toast', teks: $pesan);
    }

    private function terpilih(): HallBooking
    {
        abort_if($this->selectedId === null, 404);

        return $this->terlihat()->with(['hall', 'customer.institution', 'invoice', 'reservation', 'createdBy'])->findOrFail($this->selectedId);
    }

    protected function areaDenyut(): array
    {
        return ['aula'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->selectedId !== null || $this->formBaru;
    }

    /** Pratinjau "Penyewa akan diminta membayar …" panel Setujui, mengikuti harga dan pilihan tagihan saat ini. */
    private function pratinjauBayar(HallBooking $b): ?string
    {
        $ikut = $this->tagih === 'reservasi' && $this->ikut !== ''
            ? AulaService::reservasiInstansi($b->customer, $b->start_at, $b->end_at)->firstWhere('id', (int) $this->ikut) : null;

        return AulaService::pratinjauBayar($b, is_numeric($this->harga) ? (float) $this->harga : 0.0, $ikut);
    }

    /** Riwayat sesuai saringan (tanpa urutan), dipakai daftar dan jumlah pendapatan. */
    private function riwayat()
    {
        $kata = trim($this->cari);
        $suka = '%'.addcslashes($kata, '%_\\').'%';
        $tanggal = fn ($v) => rescue(fn () => $v !== '' ? CarbonImmutable::createFromFormat('!Y-m-d', $v) : null, null, false);
        $dari = $tanggal($this->dari);
        $sampai = $tanggal($this->sampai);

        return $this->terlihat()->whereIn('status', array_keys(self::STATUS_RIWAYAT))
            ->when(array_key_exists($this->status, self::STATUS_RIWAYAT), fn ($q) => $q->where('status', $this->status))
            ->when($kata !== '', fn ($q) => $q->where(fn ($q) => $q->where('booking_code', 'like', $suka)->orWhere('purpose', 'like', $suka)
                ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', $suka)
                    ->orWhereHas('institution', fn ($i) => $i->where('name', 'like', $suka)))))
            ->when($dari, fn ($q) => $q->where('start_at', '>=', $dari->startOfDay()))
            ->when($sampai, fn ($q) => $q->where('start_at', '<=', $sampai->endOfDay()));
    }

    /** Tanggal terpakai dan teks bentrok untuk formulir Catat pengajuan. */
    private function jadwalBaru(): array
    {
        if (! $this->formBaru || ! ($aula = Hall::where('is_active', true)->find((int) ($this->baru['aula'] ?? 0)))) {
            return ['terpakaiBaru' => [], 'bentrokBaru' => null];
        }
        $layanan = app(AulaService::class);
        $w = rescue(fn () => ($this->baru['tanggal'] ?? '') !== '' ? [
            CarbonImmutable::createFromFormat('Y-m-d H:i', $this->baru['tanggal'].' '.($this->baru['mulai'] ?: '00:00')),
            CarbonImmutable::createFromFormat('Y-m-d H:i', (($this->baru['tanggal_selesai'] ?? '') ?: $this->baru['tanggal']).' '.($this->baru['selesai'] ?: '00:00')),
        ] : null, null, false);
        $lain = $w ? $layanan->bentrok($aula->id, $w[0], $w[1]) : null;

        return ['terpakaiBaru' => $layanan->tanggalTerpakai($aula->id), 'bentrokBaru' => $lain ? AulaService::teksBentrok($lain, ...$w) : null];
    }

    public function render(): View
    {
        $lihatSaja = self::lihatSaja();
        $relasi = ['hall', 'customer.institution', 'invoice', 'reservation.institution'];
        $riwayat = $this->tab === 'riwayat' ? $this->riwayat()->with($relasi)->orderByDesc('start_at')->orderByDesc('id')->paginate(20) : null;
        $daftar = $this->tab === 'riwayat' ? collect() : $this->terlihat()->with($relasi)
            ->where('status', $this->tab === 'menunggu' ? 'pending' : 'confirmed')->orderBy('start_at')->orderBy('id')->get();
        // Menunggu: lewat batas keputusan dulu (perlu keputusan); Terkonfirmasi: acara sudah berakhir dulu (menunggu pelunasan)
        [$lewat, $datang] = $daftar->partition(fn ($x) => $this->tab === 'menunggu' ? AulaService::batasKeputusan($x)->isPast() : $x->end_at->isPast());
        $b = $this->selectedId ? $this->terpilih() : null;
        $aula = Hall::where('is_active', true)->orderBy('id')->first();

        return view('livewire.staf.aula.pemesanan-aula', [
            'daftar' => $daftar,
            'kelompokLewat' => $lewat->values(),
            'kelompokDatang' => $datang->values(),
            'riwayat' => $riwayat,
            'pendapatanSelesai' => $this->tab === 'riwayat' ? (float) $this->riwayat()->where('status', 'completed')->sum('rental_price') : 0.0,
            'aulaUtama' => $aula,
            'adaSaringan' => $this->cari !== '' || $this->status !== '' || $this->dari !== '' || $this->sampai !== '',
            'jumlah' => $this->terlihat()->whereIn('status', ['pending', 'confirmed'])->selectRaw('status, COUNT(*) n')->groupBy('status')->pluck('n', 'status'),
            'b' => $b,
            'lihatSaja' => $lihatSaja,
            'bolehKelola' => Gate::allows('manage-halls'),
            'bolehPutuskan' => Gate::allows('approve-halls'),
            'bolehCatatBayar' => Gate::allows('record-hall-payment'),
            'pratinjauBayar' => $b && $b->status === 'pending' && $this->aksi === 'setuju' ? $this->pratinjauBayar($b) : null,
            'calonReservasi' => $b && $b->status === 'pending' && ! $lihatSaja ? AulaService::reservasiInstansi($b->customer, $b->start_at, $b->end_at) : collect(),
            'jadwalBayar' => $b && $b->status === 'confirmed' && ! $lihatSaja ? AulaService::jadwalBayar($b) : null,
            'rincianBatal' => $b && $this->aksi === 'batal' ? AulaService::rincianBatal($b) : null,
            'daftarAula' => Hall::where('is_active', true)->orderBy('id')->pluck('name', 'id'),
            ...$this->jadwalBaru(),
            'bentrok' => $b && $b->status === 'pending' ? app(AulaService::class)->bentrok($b->hall_id, $b->start_at, $b->end_at, $b->id) : null,
            // Nomor penyewa dan nota tidak dikirim ke halaman lihat saja
            'waUlang' => $b && ! $lihatSaja ? WhatsAppService::tautan($b->customer?->phone, app(NotifikasiLayanan::class)->teksAula($b)) : null,
            'urlNota' => ! $lihatSaja && $b?->invoice && $b->invoice->status !== 'cancelled' ? app(NotaPdf::class)->tautan($b->invoice) : null,
        ])->layout('components.layouts.staf', ['title' => 'Pemesanan Aula']);
    }
}
