<?php

namespace App\Livewire\Staf\Layanan;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Livewire\Staf\Concerns\IsianBayar;
use App\Models\ReservationRoom;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Rules\NomorHp;
use App\Services\Layanan\PesananMakananService;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Notifikasi\WhatsAppService;
use App\Support\Pelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Kasir F&B (F&B dan FO): mencatat pesanan langsung untuk tamu menginap (tagihan kamar atau bayar sekarang)
 * dan tamu luar (selalu bayar sekarang), serta menerima pembayaran pesanan yang belum lunas. Pembayaran memakai isian
 * bersama meja check-out (IsianBayar: tunai dengan kembalian, transfer, QRIS, kartu debit/kredit), selalu sebesar tagihan.
 */
class Kasir extends Component
{
    use DengarDenyut;
    use IsianBayar;

    public string $cari = '';

    /** Tab kategori aktif: 'semua', 'rekomendasi' (services.is_recommended), atau nama menu_group. */
    public string $kategori = 'semua';

    /** id menu => ['qty' => string, 'catatan' => string, 'harga' => string] */
    public array $keranjang = [];

    /** kamar | luar */
    public string $jenis = 'kamar';

    public string $kamar = '';

    public string $penyajian = 'dine_in';

    /** kamar | sekarang */
    public string $tagih = 'kamar';

    public string $nama = '';

    public string $hp = '';

    public string $catatan = '';

    /** Nomor meja (makan di tempat), disimpan di awal catatan pesanan: "Meja 5 · ..." */
    public string $meja = '';

    /** Pesanan tamu luar yang baru disimpan: tautan status untuk dikirim lewat WhatsApp. */
    #[Locked]
    public ?array $terakhir = null;

    #[Locked]
    public ?int $bayarId = null;

    public function mount(): void
    {
        Gate::authorize('take-fnb-order');
    }

    public function updatedJenis(): void
    {
        $this->resetValidation();
        if ($this->jenis === 'luar') {
            $this->tagih = 'sekarang';
            if ($this->penyajian === 'room_service') {
                $this->penyajian = 'dine_in';
            }
        } else {
            $this->tagih = 'kamar';
        }
    }

    public function tambah(int $id): void
    {
        Gate::authorize('take-fnb-order');
        $m = Service::menuKafe()->findOrFail($id);
        if ($m->habis()) {
            $this->addError('keranjang', "{$m->name} sedang tidak tersedia.");

            return;
        }
        $baris = $this->keranjang[$id] ?? null;
        $this->keranjang[$id] = $baris
            ? ['qty' => (string) min(20, (int) $baris['qty'] + 1)] + $baris
            : ['qty' => '1', 'catatan' => '', 'harga' => ''];
        $this->resetValidation('keranjang');
    }

    public function hapus(int $id): void
    {
        unset($this->keranjang[$id]);
    }

    /** Tombol − di kartu menu dan panel Pesanan: kurangi satu porsi; porsi terakhir menghapus menu dari keranjang. */
    public function kurang(int $id): void
    {
        if (! isset($this->keranjang[$id])) {
            return;
        }
        $qty = (int) $this->keranjang[$id]['qty'] - 1;
        if ($qty < 1) {
            unset($this->keranjang[$id]);

            return;
        }
        $this->keranjang[$id]['qty'] = (string) $qty;
    }

    public function simpan(PesananMakananService $layanan, NotifikasiLayanan $notifikasi): void
    {
        Gate::authorize('take-fnb-order');
        $kamar = $this->jenis === 'kamar';
        if (! $kamar) {
            $this->nama = PersonName::normalize($this->nama);
            $this->hp = Phone::normalizeInput($this->hp);
        }
        foreach ($this->keranjang as $id => $b) {
            $this->keranjang[$id]['harga'] = str_replace(['.', ' '], '', trim((string) ($b['harga'] ?? '')));
        }
        $this->validate([
            'keranjang' => ['required', 'array', 'min:1', 'max:30'],
            'keranjang.*.qty' => ['required', 'integer', 'min:1', 'max:20'],
            'keranjang.*.catatan' => ['nullable', 'string', 'max:150'],
            'keranjang.*.harga' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'kamar' => [$kamar ? 'required' : 'nullable'],
            'penyajian' => ['required', Rule::in(array_keys(ServiceOrder::SERVING))],
            'tagih' => ['required', Rule::in(['kamar', 'sekarang'])],
            'nama' => [$kamar ? 'nullable' : 'required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'hp' => [$kamar ? 'nullable' : 'required', $kamar ? 'string' : new NomorHp],
            'catatan' => ['nullable', 'string', 'max:255'],
            'meja' => ['nullable', 'string', 'max:'.ServiceOrder::MAKS_MEJA],
        ], [
            'keranjang.required' => 'Pilih minimal satu menu.',
            'keranjang.min' => 'Pilih minimal satu menu.',
            'keranjang.*.qty.*' => 'Jumlah 1–20.',
            'keranjang.*.catatan.max' => 'Catatan maksimal 150 karakter.',
            'keranjang.*.harga.*' => 'Isi harga per porsi dalam rupiah.',
            'kamar.required' => 'Pilih kamar yang sedang ditempati.',
            'nama.required' => 'Isi nama tamu.',
            'nama.min' => 'Minimal 3 huruf.',
            'nama.regex' => PersonName::MESSAGE,
            'hp.required' => 'Isi nomor WhatsApp tamu.',
            'catatan.max' => 'Catatan maksimal 255 karakter.',
            'meja.max' => 'Nomor meja maksimal '.ServiceOrder::MAKS_MEJA.' karakter.',
        ]);

        if (! $kamar && $this->penyajian === 'room_service') {
            $this->addError('penyajian', 'Antar ke kamar hanya untuk tamu menginap.');

            return;
        }
        // Bayar sekarang: isian metode diperiksa sebelum pesanan dibuat, selalu sebesar total keranjang
        $bayarSekarang = ! ($kamar && $this->tagih === 'kamar');
        $catatanBayar = $bayarSekarang ? $this->periksaIsianBayar($this->totalKeranjang(), null, PesananMakananService::METODE_KASIR)[1] : null;

        $baris = $kamar ? ReservationRoom::with('reservation.customer')->find((int) $this->kamar) : null;
        if ($kamar && ! $baris) {
            $this->addError('kamar', 'Kamar ini tidak sedang ditempati.');

            return;
        }
        $pemesan = $kamar ? null : Pelanggan::dariIsian(['name' => $this->nama, 'phone' => $this->hp], null, 'hp');

        $order = $layanan->buatDariKasir(
            collect($this->keranjang)->map(fn ($b, $id) => [
                'id' => (int) $id, 'qty' => (int) $b['qty'],
                'harga' => ($b['harga'] ?? '') !== '' ? (float) $b['harga'] : null, 'catatan' => $b['catatan'] ?? null,
            ])->values()->all(),
            $baris, $pemesan, $this->penyajian, ! $bayarSekarang,
            $bayarSekarang ? $this->metode : null, ServiceOrder::catatanDenganMeja($this->meja, $this->catatan, $this->penyajian), Auth::user(), $catatanBayar,
        );

        // Pesanan tersimpan: tombol Cetak struk; tamu luar juga tautan status untuk WhatsApp
        $luar = $order->order_type === 'outside_guest';
        $this->terakhir = [
            'kode' => $order->order_code,
            'struk' => route('staf.fnb.cetak', ['pesanan' => $order->id, 'jenis' => 'struk']),
            'url' => $luar ? $order->urlStatus() : null,
            'wa' => $luar ? WhatsAppService::tautan($order->customer?->phone, "Halo {$order->customer?->full_name}, pesanan {$order->order_code} sudah kami terima. Pantau pesanan: {$order->urlStatus()}") : null,
        ];
        $this->reset('keranjang', 'catatan', 'meja', 'nama', 'hp', 'kamar');
        $this->kosongkanIsianBayar();
        $this->resetValidation();
        $this->dispatch('toast', teks: "Pesanan {$order->order_code} masuk dapur.");
    }

    public function mulaiBayar(int $id): void
    {
        Gate::authorize('take-fnb-order');
        $this->bayarId = $this->belumDibayar()->firstWhere('id', $id)?->id;
        $this->kosongkanIsianBayar();
        $this->resetValidation();
    }

    public function batalBayar(): void
    {
        $this->bayarId = null;
        $this->resetValidation();
    }

    public function tutupTerakhir(): void
    {
        $this->terakhir = null;
    }

    public function terimaBayar(PesananMakananService $layanan): void
    {
        Gate::authorize('take-fnb-order');
        $o = PesananMakananService::query()->with('invoice')->findOrFail((int) $this->bayarId);
        [, $catatanBayar] = $this->periksaIsianBayar((float) ($o->invoice?->sisa() ?? 0), null, PesananMakananService::METODE_KASIR);
        $layanan->bayar($o, $this->metode, Auth::user(), $catatanBayar);
        $this->bayarId = null;
        $this->kosongkanIsianBayar();
        $this->terakhir = ['kode' => $o->order_code, 'struk' => route('staf.fnb.cetak', ['pesanan' => $o->id, 'jenis' => 'struk']), 'url' => null, 'wa' => null, 'dibayar' => true];
        $this->dispatch('toast', teks: "Pembayaran {$o->order_code} diterima. Pesanan masuk dapur.");
    }

    /** Total keranjang: harga menu dari basis data, menu harga pasar dari isian kasir (sama dengan PesananMakananService::buatDariKasir). */
    private function totalKeranjang(): float
    {
        $menu = Service::menuKafe()->whereIn('id', array_keys($this->keranjang))->get()->keyBy('id');

        return (float) collect($this->keranjang)->sum(function ($b, $id) use ($menu) {
            $m = $menu->get($id);
            $harga = $m?->price !== null ? (float) $m->price : (float) str_replace(['.', ' '], '', (string) ($b['harga'] ?? ''));

            return $harga * max(1, (int) $b['qty']);
        });
    }

    /** Pesanan bayar-sekarang yang belum lunas (24 jam terakhir); yang kedaluwarsa dibatalkan otomatis. */
    private function belumDibayar(): Collection
    {
        return PesananMakananService::query()->with(['items.service', 'customer', 'reservationRoom.room', 'invoice'])
            ->where('status', 'pending')->where('payment_mode', 'pay_now')
            ->whereHas('invoice', fn ($q) => $q->whereNotIn('status', ['paid', 'cancelled']))
            ->where('order_date', '>=', now()->subDay())->orderBy('order_date')->get()
            ->reject(fn ($o) => $o->batalkanBilaKedaluwarsa()->status === 'cancelled')->values();
    }

    /**
     * Kamar yang sedang ditempati, urut nomor kamar: id baris reservasi => nomor kamar, nama tamu, kode reservasi,
     * tipe kamar singkat ("Standard", tanpa "Room ..."), dan tanggal check-out ("9 Nov").
     *
     * @return Collection<int, array{nomor: ?string, nama: ?string, kode: string, tipe: string, keluar: string}>
     */
    private function kamarTerisi(): Collection
    {
        return ReservationRoom::with('room', 'roomType', 'reservation.customer')
            ->where('status', 'checked_in')->whereHas('reservation', fn ($q) => $q->where('status', 'checked_in'))
            ->get()->sortBy(fn ($b) => $b->room?->room_number)
            ->mapWithKeys(fn ($b) => [$b->id => [
                'nomor' => $b->room?->room_number,
                'nama' => $b->reservation->customer?->full_name,
                'kode' => $b->reservation->reservation_code,
                'tipe' => trim((string) preg_replace('/\s+Room\b.*$/u', '', (string) $b->roomType?->name)),
                'keluar' => $b->check_out_date?->translatedFormat('j M') ?? '',
            ]]);
    }

    protected function areaDenyut(): array
    {
        return ['layanan', 'menu'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->bayarId !== null;
    }

    public function render(): View
    {
        $kata = mb_strtolower(trim($this->cari));
        $menu = Service::menuKafe()->orderBy('id')->get();
        $dipilih = $menu->whereIn('id', array_keys($this->keranjang))->keyBy('id');
        $subtotal = collect($this->keranjang)->sum(function ($b, $id) use ($dipilih) {
            $m = $dipilih->get($id);
            $harga = $m?->price !== null ? (float) $m->price : (float) str_replace(['.', ' '], '', (string) ($b['harga'] ?? ''));

            return $harga * max(0, (int) $b['qty']);
        });

        // Tab: Semua, Rekomendasi (bila ada menu rekomendasi), lalu tiap menu_group, masing-masing dengan jumlah menunya
        $semuaGrup = Service::kelompokkan($menu);
        $rekomendasi = Service::adaPenandaRekomendasi() ? $menu->filter(fn ($m) => $m->direkomendasikan()) : collect();
        $tab = collect(['semua' => ['Semua', $menu->count()]])
            ->when($rekomendasi->isNotEmpty(), fn ($c) => $c->put('rekomendasi', ['Rekomendasi', $rekomendasi->count()]))
            ->merge($semuaGrup->mapWithKeys(fn ($isi, $nama) => [$nama => [$nama, $isi->count()]]));
        $aktif = $tab->has($this->kategori) ? $this->kategori : 'semua';
        $cocok = fn ($m) => $kata === '' || str_contains(mb_strtolower($m->name), $kata);
        $grup = match ($aktif) {
            'semua' => Service::kelompokkan($menu->filter($cocok)),
            'rekomendasi' => collect(['Rekomendasi' => $rekomendasi->filter($cocok)->values()])->filter(fn ($isi) => $isi->isNotEmpty()),
            default => collect([$aktif => $semuaGrup->get($aktif, collect())->filter($cocok)->values()])->filter(fn ($isi) => $isi->isNotEmpty()),
        };

        return view('livewire.staf.layanan.kasir', [
            'grup' => $grup,
            'tab' => $tab,
            'tabAktif' => $aktif,
            'dipilih' => $dipilih,
            'subtotal' => $subtotal,
            'porsi' => collect($this->keranjang)->sum(fn ($b) => max(0, (int) $b['qty'])),
            'kamarTerisi' => $this->kamarTerisi(),
            'belumDibayar' => $this->belumDibayar(),
            // Pesan nanti dan pra-pesan yang belum waktunya (sama dengan kolom Terjadwal di papan pesanan)
            'terjadwal' => PesananMakananService::terjadwal()->with('items.service', 'customer', 'reservationRoom.room', 'reservationRoom.reservation:id,status')->get(),
            'metodeKasir' => PesananMakananService::METODE_KASIR,
        ])->layout('components.layouts.staf', ['title' => 'Kasir']);
    }
}
