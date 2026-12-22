<?php

namespace App\Livewire\Staf\Keuangan;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\BillingReminder;
use App\Models\Invoice;
use App\Services\Keuangan\PengingatPenagihan as Layanan;
use App\Services\Keuangan\RincianNota;
use App\Services\Keuangan\TagihanBulananService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Pengingat Penagihan (Manager): pengingat ke instansi yang jadwalnya tiba menunggu diperiksa, lalu dikirim lewat email dan/atau WhatsApp,
 * ditunda (scheduled_date diubah), atau dibatalkan; tab Terjadwal memuat pengingat berikutnya. Surat tagihan resmi dicetak dari panel tagihan setelah diterbitkan (Nota, Tagihan Bulanan). Riwayat memuat semua pengingat.
 * Periksa & kirim membuka panel pengganti daftar (bukan modal), id pengingat di alamat (?buka=) supaya bisa dimuat ulang;
 * Batalkan hanya dari panel itu. Panel memuat Rincian tagihan (hanya baca) dan tautan PDF yang sama dengan lampiran email;
 * membukanya tidak mengubah status pengingat.
 */
class PengingatPenagihan extends Component
{
    use DengarDenyut;
    use WithPagination;

    /** periksa | terjadwal | riwayat */
    #[Url(except: 'periksa')]
    public string $tab = 'periksa';

    /** Pengingat yang sedang diperiksa (panel pengganti daftar) */
    #[Url(as: 'buka', except: null)]
    public ?int $selectedId = null;

    public bool $kirimWa = true;

    public bool $kirimEmail = false;

    public string $hp = '';

    public string $email = '';

    public string $tanggalTunda = '';

    public function mount(): void
    {
        Gate::authorize('manage-receivables');
        // Dimuat ulang dengan ?buka=: isi formulir lagi, atau kembali ke daftar bila pengingat sudah diproses
        if ($this->selectedId !== null) {
            $this->pending()->whereKey($this->selectedId)->exists() ? $this->open($this->selectedId) : $this->selectedId = null;
        }
    }

    public function open(int $id): void
    {
        $p = $this->pending()->findOrFail($id);
        $p->tagihan()->loadMissing('institution.primaryContact');
        $tujuan = TagihanBulananService::penerima($p->tagihan()->institution);
        $this->selectedId = $p->id;
        $this->hp = (string) $tujuan['hp'];
        $this->email = (string) $tujuan['email'];
        $this->kirimWa = $this->hp !== '';
        $this->kirimEmail = $this->email !== '';
        $this->tanggalTunda = today()->addDays(3)->toDateString();
        $this->resetValidation();
    }

    public function close(): void
    {
        $this->selectedId = null;
        $this->resetValidation();
    }

    public function kirim(Layanan $layanan): void
    {
        Gate::authorize('manage-receivables');
        $kanal = array_keys(array_filter(['whatsapp' => $this->kirimWa, 'email' => $this->kirimEmail]));
        $hasil = $layanan->periksaDanKirim($this->terpilih(), $kanal, trim($this->email) ?: null, trim($this->hp) ?: null, Auth::user());
        $gagal = array_keys(array_filter($hasil, fn ($ok) => ! $ok));
        $this->close();
        $this->dispatch('toast', teks: $gagal === [] ? 'Pengingat terkirim.' : 'Sebagian gagal terkirim: '.implode(', ', $gagal).'. Lihat Riwayat.', peringatan: $gagal !== []);
    }

    public function tunda(Layanan $layanan): void
    {
        Gate::authorize('manage-receivables');
        $layanan->tunda($this->terpilih(), $this->tanggalTunda);
        $this->close();
        $this->dispatch('toast', teks: 'Jadwal pengingat diubah.');
    }

    public function batalkan(Layanan $layanan): void
    {
        Gate::authorize('manage-receivables');
        $layanan->batalkan($this->terpilih());
        $this->close();
        $this->dispatch('toast', teks: 'Pengingat dibatalkan.');
    }

    private function pending()
    {
        return BillingReminder::where('reminder_stage', 'to_institution')->where('status', 'pending');
    }

    private function terpilih(): BillingReminder
    {
        return $this->pending()->findOrFail((int) $this->selectedId);
    }

    protected function areaDenyut(): array
    {
        return ['tagihan'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->selectedId !== null;
    }

    public function render(Layanan $layanan): View
    {
        $relasi = ['invoice.institution', 'billingStatement.institution'];
        $periksa = $this->pending()->with($relasi)->whereDate('scheduled_date', '<=', today())->orderBy('scheduled_date')->get();
        $terjadwal = $this->pending()->with($relasi)->whereDate('scheduled_date', '>', today())->orderBy('scheduled_date')->get();
        $riwayat = $this->tab === 'riwayat'
            ? BillingReminder::with([...$relasi, 'verifiedBy'])->orderByDesc('id')->paginate(30) : null;
        $p = $this->selectedId ? $this->pending()->with($relasi)->find($this->selectedId) : null;
        $t = $p?->tagihan();
        // Rincian tagihan: baris nota seperti di PDF nota, atau nota anggota seperti di PDF tagihan bulanan
        if ($t instanceof Invoice) {
            $t->loadMissing(['items', 'reservation.rooms.room', 'reservation.rooms.roomType']);
        } elseif ($t) {
            $t->loadMissing(['invoices' => fn ($q) => $q->with('reservation', 'hallBooking')->orderBy('issue_date')->orderBy('id')]);
        }

        return view('livewire.staf.keuangan.pengingat-penagihan', [
            'periksa' => $periksa,
            'terjadwal' => $terjadwal,
            'riwayat' => $riwayat,
            'p' => $p,
            't' => $t,
            'pratinjau' => $t ? $layanan->teks($t) : null,
            'rincianNota' => $t instanceof Invoice ? RincianNota::kelompok($t) : null,
            // PDF yang sama dengan lampiran email (NotaPdf::isi / TagihanBulananService::pdf), hanya ditampilkan
            'urlPdf' => $t ? ($t instanceof Invoice ? route('staf.keuangan.nota.pdf', $t) : route('staf.keuangan.tagihan-bulanan.pdf', $t)) : null,
        ])->layout('components.layouts.staf', ['title' => 'Pengingat Penagihan']);
    }
}
