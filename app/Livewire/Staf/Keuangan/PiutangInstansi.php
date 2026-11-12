<?php

namespace App\Livewire\Staf\Keuangan;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Livewire\Staf\Concerns\IsianBayar;
use App\Models\BillingStatement;
use App\Models\Institution;
use App\Models\Invoice;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\PengingatPenagihan;
use App\Services\Keuangan\PiutangService;
use App\Services\Reservasi\FolioService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Piutang Instansi (Manager): sisa piutang per instansi dengan umur piutang, lalu detail tagihan terbuka,
 * riwayat pembayaran, dan narahubung. Pembayaran transfer/tunai dicatat per tagihan (nota kredit atau tagihan bulanan).
 */
class PiutangInstansi extends Component
{
    use DengarDenyut;
    use IsianBayar;

    /** Metode pembayaran dari instansi: sama dengan pembayaran di meja (form bersama IsianBayar). */
    public const METODE = PembayaranService::METODE;

    #[Locked]
    public ?int $instansiId = null;

    /** nota | bulanan */
    #[Locked]
    public string $bayarJenis = '';

    #[Locked]
    public ?int $bayarId = null;

    public function mount(): void
    {
        Gate::authorize('manage-receivables');
        // Dari halaman Instansi: ?lihat=3 membuka detail piutang instansi itu
        if ($id = request()->integer('lihat')) {
            $this->instansiId = Institution::find($id)?->id;
        }
        // Dari "Terima bayar" di halaman Nota: ?lihat=3&bayar=nota-12 langsung membuka isian pembayaran nota itu
        if ($this->instansiId && preg_match('/^(nota|bulanan)-(\d+)$/', (string) request()->query('bayar'), $m)) {
            $this->mulaiBayar($m[1], (int) $m[2]);
        }
    }

    public function open(int $id): void
    {
        $this->instansiId = Institution::findOrFail($id)->id;
        $this->tutupBayar();
    }

    public function close(): void
    {
        $this->instansiId = null;
        $this->tutupBayar();
    }

    public function tutupBayar(): void
    {
        $this->reset('bayarJenis', 'bayarId');
        $this->kosongkanIsianBayar(null, 'bank_transfer');
        $this->resetValidation();
    }

    public function mulaiBayar(string $jenis, int $id): void
    {
        Gate::authorize('manage-receivables');
        $t = $this->tagihan($jenis, $id);
        $this->tutupBayar();
        $this->bayarJenis = $jenis;
        $this->bayarId = $t->id;
        $this->kosongkanIsianBayar(PengingatPenagihan::sisa($t), 'bank_transfer');
    }

    public function bayar(PembayaranService $pembayaran): void
    {
        Gate::authorize('manage-receivables');
        $t = $this->tagihan($this->bayarJenis, (int) $this->bayarId);
        [$jumlah, $catatan] = $this->periksaIsianBayar(PengingatPenagihan::sisa($t), 'Dari instansi', self::METODE);
        $t instanceof Invoice
            ? $pembayaran->catatManual($t, $jumlah, $this->metode, PembayaranService::tujuan($t), Auth::user(), $catatan)
            : $pembayaran->catatTagihanBulanan($t, $jumlah, $this->metode, Auth::user(), $catatan);
        $this->dispatch('toast', teks: 'Pembayaran '.FolioService::rp($jumlah).' untuk '.PengingatPenagihan::nomor($t).' dicatat.');
        $this->tutupBayar();
    }

    public function kirimPengingat(string $jenis, int $id, PengingatPenagihan $pengingat): void
    {
        Gate::authorize('manage-receivables');
        $t = $this->tagihan($jenis, $id);
        $pengingat->kirimSekarang($t);
        $this->dispatch('toast', teks: 'Pengingat '.PengingatPenagihan::nomor($t).' menunggu diperiksa di Pengingat Penagihan.');
    }

    private function tagihan(string $jenis, int $id): Invoice|BillingStatement
    {
        $t = $jenis === 'nota'
            ? Invoice::where('payment_term', 'credit')->whereNull('billing_statement_id')->findOrFail($id)
            : BillingStatement::findOrFail($id);
        abort_if($this->instansiId !== null && $t->institution_id !== $this->instansiId, 404);

        return $t;
    }

    protected function areaDenyut(): array
    {
        return ['pembayaran', 'tagihan'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->bayarId !== null || $this->bayarJenis !== '';
    }

    public function render(PiutangService $piutang): View
    {
        $i = $this->instansiId ? Institution::with('primaryContact')->find($this->instansiId) : null;

        return view('livewire.staf.keuangan.piutang-instansi', [
            'ringkasan' => $piutang->ringkasan(),
            'daftar' => $piutang->perInstansi(),
            'i' => $i,
            'terbuka' => $i ? $piutang->tagihanTerbuka($i->id) : collect(),
            'riwayat' => $i ? $piutang->pembayaranInstansi($i->id)->take(20) : collect(),
            'metodeBayar' => self::METODE,
            'tagihanBayar' => $i && $this->bayarId ? $this->tagihan($this->bayarJenis, (int) $this->bayarId) : null,
        ])->layout('components.layouts.staf', ['title' => 'Piutang Instansi']);
    }
}
