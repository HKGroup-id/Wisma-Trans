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
use App\Services\Keuangan\TagihanBulananService;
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
 * Tagihan Bulanan (Manager): draft disusun otomatis setelah tanggal potong dan saat check-out (atau "Susun sekarang"),
 * lalu Manager menerbitkan (PDF dikirim ke narahubung), mengeluarkan nota dari draft, membatalkan, dan mencatat
 * pembayaran. Di atasnya daftar nota jatuh tempo setelah check-out yang menunggu diterbitkan (tautan ke Nota).
 */
class TagihanBulanan extends Component
{
    use DengarDenyut, IsianBayar;
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $instansi = '';

    /** Tanggal dalam periode (Y-m-d) */
    #[Url(except: '')]
    public string $periode = '';

    #[Locked]
    public ?int $selectedId = null;

    public bool $formSusun = false;

    public string $susunInstansi = '';

    public string $susunTanggal = '';

    public bool $formBayar = false;

    public function mount(): void
    {
        Gate::authorize('manage-receivables');
        // Dari "Terima bayar" di halaman Nota: ?lihat=5&bayar=1 membuka tagihan itu beserta isian pembayarannya
        if ($id = request()->integer('lihat')) {
            $s = BillingStatement::find($id);
            if ($s) {
                $this->open($s->id);
                if (request()->boolean('bayar') && in_array($s->status, ['issued', 'partially_paid', 'overdue'], true)) {
                    $this->bukaBayar();
                }
            }
        }
    }

    public function updated(string $nama): void
    {
        if (in_array($nama, ['status', 'instansi', 'periode'], true)) {
            $this->resetPage();
        }
    }

    public function open(int $id): void
    {
        $this->selectedId = BillingStatement::findOrFail($id)->id;
        $this->tutupBayar();
        $this->resetValidation();
    }

    /** Form pencatatan pembayaran dari instansi (form bersama IsianBayar), nominal bawaan = sisa tagihan. */
    public function bukaBayar(): void
    {
        Gate::authorize('manage-receivables');
        $this->formBayar = true;
        $this->kosongkanIsianBayar($this->terpilih()->sisa(), 'bank_transfer');
    }

    public function tutupBayar(): void
    {
        $this->formBayar = false;
        $this->kosongkanIsianBayar(null, 'bank_transfer');
    }

    public function close(): void
    {
        $this->selectedId = null;
        $this->tutupBayar();
    }

    public function bukaSusun(): void
    {
        $this->formSusun = true;
        $this->susunTanggal = today()->subDay()->toDateString();
        $this->resetValidation();
    }

    /** Susun sekarang per instansi dan periode (untuk nota susulan dan demo). */
    public function susun(TagihanBulananService $bulanan): void
    {
        Gate::authorize('manage-receivables');
        $this->validate([
            'susunInstansi' => ['required', Rule::exists('institutions', 'id')->where('default_billing_scheme', 'monthly_fixed_date')],
            'susunTanggal' => ['required', 'date'],
        ], ['susunInstansi.*' => 'Pilih instansi dengan tagihan bulanan.', 'susunTanggal.*' => 'Pilih tanggal dalam periode.']);
        $i = Institution::findOrFail((int) $this->susunInstansi);
        $p = $i->periodeTagihan(Carbon::parse($this->susunTanggal));
        if (! $p) {
            $this->addError('susunInstansi', 'Tanggal tagih instansi ini belum diatur.');

            return;
        }
        $s = $bulanan->susun($i, $p, Auth::user());
        if (! $s) {
            $this->addError('susunTanggal', 'Tidak ada nota kredit yang siap ditagih sampai '.$p['akhir']->translatedFormat('j M Y').'.');

            return;
        }
        $this->formSusun = false;
        $this->open($s->id);
        $this->dispatch('toast', teks: "Draft {$s->statement_number} disusun.");
    }

    public function terbitkan(TagihanBulananService $bulanan): void
    {
        Gate::authorize('manage-receivables');
        $kanal = $bulanan->terbitkan($this->terpilih(), Auth::user());
        $this->dispatch('toast', teks: $kanal === [] ? 'Tagihan diterbitkan, tetapi belum terkirim: narahubung tidak punya WhatsApp atau email.'
            : 'Tagihan diterbitkan dan dikirim lewat '.implode(' dan ', array_map(fn ($k) => $k === 'whatsapp' ? 'WhatsApp' : 'email', $kanal)).'.', peringatan: $kanal === []);
    }

    public function keluarkan(int $notaId, TagihanBulananService $bulanan): void
    {
        Gate::authorize('manage-receivables');
        $s = $this->terpilih();
        $bulanan->keluarkanNota($s, Invoice::where('billing_statement_id', $s->id)->findOrFail($notaId));
        $this->dispatch('toast', teks: 'Nota dikeluarkan; ikut tagihan periode berikutnya.');
    }

    /** Surat tagihan resmi tagihan bulanan yang sudah diterbitkan (total di atas ambang). */
    public function suratTerkirim(PengingatPenagihan $pengingat): void
    {
        Gate::authorize('manage-receivables');
        $s = $this->terpilih();
        abort_unless(PengingatPenagihan::suratBoleh($s), 404);
        $pengingat->suratTerkirim($s, Auth::user());
        $this->dispatch('toast', teks: 'Surat tagihan dicatat terkirim.');
    }

    public function batalkan(TagihanBulananService $bulanan): void
    {
        Gate::authorize('manage-receivables');
        $s = $bulanan->batalkan($this->terpilih());
        $this->dispatch('toast', teks: "{$s->statement_number} dibatalkan; notanya dilepas.");
    }

    public function bayar(PembayaranService $pembayaran): void
    {
        Gate::authorize('manage-receivables');
        $s = $this->terpilih();
        [$jumlah, $catatan] = $this->periksaIsianBayar($s->sisa(), 'Dari instansi', PiutangInstansi::METODE);
        $pembayaran->catatTagihanBulanan($s, $jumlah, $this->metode, Auth::user(), $catatan);
        $this->tutupBayar();
        $this->dispatch('toast', teks: 'Pembayaran tagihan bulanan '.FolioService::rp($jumlah).' dicatat.');
    }

    private function terpilih(): BillingStatement
    {
        return BillingStatement::findOrFail((int) $this->selectedId);
    }

    protected function areaDenyut(): array
    {
        return ['pembayaran', 'tagihan'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->selectedId !== null || $this->formSusun || $this->formBayar;
    }

    public function render(): View
    {
        $daftar = BillingStatement::with('institution')
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->when($this->instansi !== '', fn ($q) => $q->where('institution_id', (int) $this->instansi))
            ->when($this->periode !== '' && strtotime($this->periode), fn ($q) => $q->whereDate('period_start', '<=', $this->periode)->whereDate('period_end', '>=', $this->periode))
            ->orderByDesc('period_end')->orderByDesc('id')->paginate(20);

        $s = $this->selectedId ? BillingStatement::with([
            'institution.primaryContact', 'issuedBy', 'payments.receivedBy',
            'invoices' => fn ($q) => $q->with('reservation.rooms.room', 'hallBooking.hall', 'customer', 'items')->orderBy('issue_date')->orderBy('id'),
        ])->find($this->selectedId) : null;

        return view('livewire.staf.keuangan.tagihan-bulanan', [
            'daftar' => $daftar,
            's' => $s,
            'instansiBulanan' => Institution::where('default_billing_scheme', 'monthly_fixed_date')->orderBy('name')->get(),
            'urlPdf' => $s ? route('staf.keuangan.tagihan-bulanan.pdf', $s) : null,
            'metodeBayar' => PiutangInstansi::METODE,
            // Nota jatuh tempo setelah check-out yang belum diterbitkan (diterbitkan dari panel nota di halaman Nota)
            'menungguTerbit' => PiutangService::notaMenungguTerbit()->with('institution', 'reservation')->get(),
            'rp' => fn ($n) => FolioService::rp($n),
        ])->layout('components.layouts.staf', ['title' => 'Tagihan Bulanan']);
    }
}
