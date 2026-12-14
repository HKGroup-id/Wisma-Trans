<?php

namespace App\Livewire\Staf\Keuangan;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\Payment;
use App\Services\Keuangan\DetailBayar;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\PengembalianDana;
use App\Services\Keuangan\RekapKas;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\FolioService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Pembayaran: daftar transaksi per tanggal dengan rekap kas (pengganti rekap Excel harian),
 * dan antrean "Pengembalian dana" (refund pending). Semua aksi pengembalian (catat transfer/tunai, kirim ulang
 * refund Midtrans, dana tidak dikembalikan) hanya Manager (gate process-refund); FO melihat antreannya saja (view-refunds),
 * F&B tidak melihat tab ini.
 */
class Pembayaran extends Component
{
    use DengarDenyut;
    use WithPagination;

    /** transaksi | refund */
    #[Url(except: 'transaksi')]
    public string $tab = 'transaksi';

    /** Y-m-d; bawaan hari ini */
    #[Url(except: '')]
    public string $tanggal = '';

    #[Url(except: '')]
    public string $metode = '';

    #[Url(except: '')]
    public string $kanal = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $tujuan = '';

    /* Antrean pengembalian dana */
    #[Locked]
    public ?int $refundId = null;

    /** selesai | hangus */
    public string $aksi = '';

    /** Kosong = wajib dipilih (misalnya masih menunggu rekening tamu); tidak otomatis Tunai. */
    public string $metodeRefund = '';

    /** Rekening tujuan diisi Manager bila tamu belum mengisinya (misalnya diberikan lewat telepon). */
    public string $bank = '';

    public string $nomorRekening = '';

    public string $namaRekening = '';

    public string $catatan = '';

    /** Tanggal transfer pengembalian dana (Tandai sudah ditransfer). */
    public string $tanggalTransfer = '';

    public function mount(): void
    {
        Gate::authorize('view-finance');
        if ($this->tanggal === '' || strtotime($this->tanggal) === false) {
            $this->tanggal = today()->toDateString();
        }
        $this->tabSah();
    }

    /** Tab refund hanya untuk yang boleh melihat antrean (Manager, FO); selain itu kembali ke transaksi. */
    private function tabSah(): void
    {
        if ($this->tab !== 'transaksi' && ($this->tab !== 'refund' || ! Gate::allows('view-refunds'))) {
            $this->tab = 'transaksi';
        }
    }

    public function updated(string $nama): void
    {
        if ($nama === 'tab') {
            $this->tabSah();
        }
        if (in_array($nama, ['tanggal', 'metode', 'kanal', 'status', 'tujuan', 'tab'], true)) {
            $this->resetPage();
        }
    }

    public function mulai(int $id, string $aksi): void
    {
        Gate::authorize('process-refund');
        $refund = $this->antrean()->findOrFail($id);
        $this->refundId = $refund->id;
        $this->aksi = $aksi === 'hangus' ? 'hangus' : 'selesai';
        $this->reset('catatan', 'bank', 'nomorRekening', 'namaRekening');
        // Bawaan dari cara pengembalian: rekening terisi transfer bank, asal tunai tunai; selain itu wajib dipilih
        $this->metodeRefund = match (PengembalianDana::cara($refund)['kode']) {
            'transfer' => 'bank_transfer',
            'tunai' => 'cash',
            default => '',
        };
        $this->tanggalTransfer = today()->toDateString();
        $this->resetValidation();
    }

    public function tutup(): void
    {
        $this->reset('refundId', 'aksi', 'catatan', 'bank', 'nomorRekening', 'namaRekening');
        $this->resetValidation();
    }

    public function selesaikan(PembayaranService $pembayaran): void
    {
        Gate::authorize('process-refund');
        $this->validate([
            'metodeRefund' => ['required', Rule::in(array_keys(PembayaranService::METODE))],
            'tanggalTransfer' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'catatan' => ['nullable', 'string', 'max:100'],
        ], [
            'metodeRefund.*' => 'Pilih metode pengembalian.',
            'tanggalTransfer.required' => 'Isi tanggal transfer.',
            'tanggalTransfer.date_format' => 'Tanggal tidak valid.',
            'tanggalTransfer.before_or_equal' => 'Tanggal transfer tidak boleh setelah hari ini.',
        ]);
        $refund = $this->antrean()->findOrFail((int) $this->refundId);
        // Transfer bank tanpa rekening dari tamu: Manager mengisinya, disimpan lewat simpanRekening sebelum diselesaikan
        // (hanya pengembalian milik reservasi; formulir rekening tamu ada di halaman reservasinya)
        if ($this->metodeRefund === 'bank_transfer' && self::perluIsiRekening($refund)) {
            $this->nomorRekening = (string) preg_replace('/[\s.\-]/', '', $this->nomorRekening);
            $this->validate(...PengembalianDana::aturanRekening('bank', 'nomorRekening', 'namaRekening'));
            $reservasi = $refund->invoice->reservation;
            $refund = app(PengembalianDana::class)->simpanRekening($reservasi, $this->bank, $this->nomorRekening, preg_replace('/\s+/', ' ', trim($this->namaRekening)));
        }
        $bukti = trim($this->catatan);
        $r = $pembayaran->selesaikanRefund($refund, $this->metodeRefund, Auth::user(),
            $bukti !== '' ? 'Bukti transfer: '.$bukti : null, Carbon::parse($this->tanggalTransfer));
        $this->tutup();
        // Pengembalian uang muka reservasi: tamu diberi tahu lewat WhatsApp dan email
        if ($reservasi = $r->invoice?->reservation) {
            app(NotifikasiReservasi::class)->danaDikembalikan($reservasi, $r);
        }
        $this->dispatch('toast', teks: FolioService::rp($r->amount).' sudah dikembalikan.');
    }

    /** Transfer bank untuk refund reservasi yang rekening tujuannya belum diisi tamu: Manager mengisinya di formulir. */
    public static function perluIsiRekening(Payment $refund): bool
    {
        $reservasi = $refund->invoice?->reservation;

        return ! PengembalianDana::rekening($refund) && $reservasi && PengembalianDana::menungguRekening($reservasi)?->id === $refund->id;
    }

    /** Refund otomatis Midtrans yang gagal: kirim ulang ke Midtrans. */
    public function cobaLagi(int $id, PengembalianDana $pengembalian): void
    {
        Gate::authorize('process-refund');
        $r = $pengembalian->cobaLagi($this->antrean()->findOrFail($id), Auth::user());
        $this->tutup();
        $this->dispatch('toast', teks: FolioService::rp($r->amount).' dikembalikan lewat Midtrans.');
    }

    public function hanguskan(PembayaranService $pembayaran): void
    {
        Gate::authorize('process-refund');
        $this->validate(['catatan' => ['required', 'string', 'max:100']], ['catatan.required' => 'Isi alasan dana tidak dikembalikan.']);
        $pembayaran->hanguskanRefund($this->antrean()->findOrFail((int) $this->refundId), $this->catatan, Auth::user());
        $this->tutup();
        $this->dispatch('toast', teks: 'Pengembalian dana ditandai: dana tidak dikembalikan.', peringatan: true);
    }

    /** Refund pending yang boleh dilihat, terlama di atas. */
    private function antrean()
    {
        return Payment::query()->terlihatOleh(Auth::user())->where('transaction_type', 'refund')->where('status', 'pending');
    }

    protected function areaDenyut(): array
    {
        return ['pembayaran', 'tagihan'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->refundId !== null;
    }

    public function render(): View
    {
        $tanggal = Carbon::parse($this->tanggal ?: today());
        $transaksi = Payment::query()->terlihatOleh(Auth::user())
            ->with(['invoice.customer', 'billingStatement', 'receivedBy'])
            ->whereRaw('DATE(COALESCE(paid_at, created_at)) = ?', [$tanggal->toDateString()])
            // Kelompok metode (DetailBayar::KELOMPOK): Midtrans online = kanal online; lima metode di meja = kanal manual
            ->when($this->metode === 'midtrans', fn ($q) => $q->where('channel', 'online'))
            ->when(isset(PembayaranService::METODE[$this->metode]), fn ($q) => $q->where('method', $this->metode)->where('channel', 'manual'))
            ->when($this->metode !== '' && $this->metode !== 'midtrans' && ! isset(PembayaranService::METODE[$this->metode]), fn ($q) => $q->where('method', $this->metode))
            ->when($this->kanal !== '', fn ($q) => $q->where('channel', $this->kanal))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->tujuan === 'refund', fn ($q) => $q->where('transaction_type', 'refund'))
            ->when($this->tujuan !== '' && $this->tujuan !== 'refund', fn ($q) => $q->where('transaction_type', 'payment')->where('payment_purpose', $this->tujuan))
            ->orderByDesc('id')
            ->paginate(30);

        $lihatRefund = Gate::allows('view-refunds');
        $antrean = $lihatRefund ? $this->antrean()->with('invoice.customer', 'invoice.reservation')->orderBy('created_at')->orderBy('id')->get() : collect();
        // Pembayaran asal dimuat sekaligus (bukan per baris) untuk cara pengembalian dan metode asal
        $asal = Payment::whereIn('payment_code', $antrean->map(fn ($p) => $p->kodeAsal())->filter()->unique()->values())->get()->keyBy('payment_code');
        $cara = $antrean->mapWithKeys(fn ($p) => [$p->id => PengembalianDana::cara($p, $p->kodeAsal() ? $asal->get($p->kodeAsal()) : null)]);

        return view('livewire.staf.keuangan.pembayaran', [
            'transaksi' => $transaksi,
            'rekap' => RekapKas::untuk($tanggal, Auth::user()),
            'antrean' => $antrean,
            'cara' => $cara,
            'dipilih' => $this->refundId ? $antrean->firstWhere('id', $this->refundId) : null,
            'lihatRefund' => $lihatRefund,
            'bolehRefund' => Gate::allows('process-refund'),
            'metodeRefundPilihan' => PembayaranService::METODE,
            'kelompokMetode' => DetailBayar::KELOMPOK,
        ])->layout('components.layouts.staf', ['title' => 'Pembayaran']);
    }
}
