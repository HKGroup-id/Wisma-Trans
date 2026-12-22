<?php

namespace App\Livewire\Staf\Reservasi;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Livewire\Staf\Concerns\IsianBayar;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\PiutangService;
use App\Services\Layanan\LaundryService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\CheckOutService;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Halaman check-out satu reservasi (/staf/check-out/{kode}), menggantikan modal di daftar Check-out. Front Office memproses,
 * Manager hanya melihat. Rincian tagihan (kamar, layanan, biaya tambahan) di kiri; ringkasan, pencatatan pembayaran di meja
 * (IsianBayar: tunai, transfer, QRIS, kartu debit/kredit; nota kredit instansi hanya kartu informasi), dan daftar periksa di kanan. Semua aturan tetap di CheckOutService dan FolioService (biaya terlambat dan
 * pembebasannya, keluar lebih awal, laundry belum ditimbang, piutang instansi, KTP, check-out sebagian kamar).
 * Setelah check-out terakhir: kembali ke daftar dengan toast dan tawaran cetak/kirim nota (bila ada lebih bayar, halaman
 * tetap terbuka untuk mencatat pengembaliannya).
 */
class ProsesCheckOut extends Component
{
    use DengarDenyut;
    use IsianBayar;

    #[Locked]
    public ?int $selectedId = null;

    /** id baris reservasi => ikut keluar */
    public array $kamar = [];

    /** id baris reservasi => biaya terlambat dibebaskan */
    public array $bebas = [];

    /** id baris reservasi => alasan pembebasan */
    public array $alasan = [];

    public bool $ktpKembali = false;

    /** Centang di jendela konfirmasi: tamu sudah diberi tahu tentang laundry yang belum dikembalikan (bukan penghalang). */
    public bool $laundryDiberitahu = false;

    public const TEKS_LAUNDRY_DIBERITAHU = 'Tamu sudah diberi tahu tentang cucian yang belum dikembalikan';

    /* Pembayaran (isian lain di IsianBayar) */
    /** stay | service */
    public string $notaBayar = 'stay';

    public function mount(string $kode): void
    {
        Gate::authorize('view-reservations');
        $r = Reservation::where('reservation_code', strtoupper(trim($kode)))->first();
        abort_if(! $r, 404);
        if ($r->status !== 'checked_in') {
            session()->flash('error', "{$r->reservation_code} tidak sedang menginap.");
            $this->redirectRoute('staf.check-out', navigate: true);

            return;
        }
        $this->open($r->id);
    }

    /** Siapkan pilihan awal: semua kamar yang masih menginap ikut keluar. */
    public function open(int $id): void
    {
        Gate::authorize('view-reservations');
        $r = Reservation::with('rooms')->where('status', 'checked_in')->findOrFail($id);
        $this->selectedId = $r->id;
        $this->kamar = $r->rooms->where('status', 'checked_in')->mapWithKeys(fn ($b) => [$b->id => true])->all();
        $this->reset('bebas', 'alasan', 'ktpKembali', 'notaBayar', 'laundryDiberitahu');
        $this->resetValidation();
        $this->isiNominal();
    }

    /** Nominal bawaan = sisa nota yang sedang dibayar (berubah bila kamar, biaya terlambat, atau nota berganti). */
    private function isiNominal(?string $metode = null): void
    {
        $r = Reservation::with('rooms.room', 'institution', 'customer')->find($this->selectedId);
        $segera = $r && $r->status === 'checked_in' ? $this->folio($r)['nota']->filter(fn ($n) => $n['termin'] === 'immediate' && $n['sisa'] > 0) : collect();
        if ($segera->isNotEmpty() && ! $segera->has($this->notaBayar)) {
            $this->notaBayar = (string) $segera->keys()->first();
        }
        $this->kosongkanIsianBayar($segera[$this->notaBayar]['sisa'] ?? null, $metode ?? 'cash');
    }

    public function updated(string $nama): void
    {
        if ($nama === 'notaBayar' || str_starts_with($nama, 'kamar') || str_starts_with($nama, 'bebas')) {
            $this->isiNominal($this->metode);
        }
    }

    public function bayar(PembayaranService $pembayaran, CheckOutService $checkOut): void
    {
        Gate::authorize('manage-reservations');
        $this->validate(['notaBayar' => ['required', Rule::in(['stay', 'service'])]]);
        $r = $this->terpilih();
        $ringkas = $this->folio($r)['nota'][$this->notaBayar] ?? null;
        if (! $ringkas || $ringkas['termin'] !== 'immediate') {
            $this->addError('jumlah', 'Nota ini ditagihkan ke instansi, tidak dibayar di meja.');

            return;
        }
        [$jumlah, $catatan] = $this->periksaIsianBayar($ringkas['sisa'], 'Pelunasan check-out '.$r->reservation_code);
        $nota = DB::transaction(fn () => $checkOut->siapkanNota($r, $this->notaBayar, Auth::user()));
        $pembayaran->catatManual($nota, $jumlah, $this->metode, 'settlement', Auth::user(), $catatan);
        $this->dispatch('toast', teks: 'Pembayaran '.FolioService::rp($jumlah).' ('.PembayaranService::METODE[$this->metode].') dicatat.');
        $this->isiNominal();
    }

    /** Kembalikan kelebihan bayar ke tamu (dicatat sebagai refund manual); pengembalian dana hanya Manager. */
    public function kembalikan(string $kunci, PembayaranService $pembayaran): void
    {
        Gate::authorize('process-refund');
        $this->validate(['metode' => ['required', Rule::in(array_keys(PembayaranService::METODE))]], ['metode.*' => 'Pilih metode pengembalian.']);
        $r = Reservation::findOrFail((int) $this->selectedId);
        $ringkas = $this->folio($r)['nota'][$kunci] ?? null;
        if (! $ringkas || ! $ringkas['model'] || $ringkas['lebih'] <= 0) {
            $this->addError('jumlah', 'Tidak ada kelebihan bayar.');

            return;
        }
        $pembayaran->kembalikanDiMeja($ringkas['model'], $this->metode, Auth::user(), 'Lebih bayar saat check-out '.$r->reservation_code);
        $this->dispatch('toast', teks: FolioService::rp($ringkas['lebih']).' dikembalikan ke tamu.');
        if ($r->status !== 'checked_in') {
            $this->keDaftar($r);
        }
    }

    /** Kirim nota menginap ke tamu (WhatsApp/email) dari kepala halaman. */
    public function kirimNota(NotifikasiReservasi $notifikasi, FolioService $folio): void
    {
        Gate::authorize('manage-reservations');
        $n = $folio->notaMenginap(Reservation::findOrFail((int) $this->selectedId));
        abort_if(! $n, 404);
        // Nota instansi jatuh tempo setelah check-out baru dikirim ke instansi setelah Manager menerbitkannya
        if (PiutangService::menungguTerbit($n)) {
            $this->dispatch('toast', teks: 'Nota instansi ini dikirim setelah Manager menerbitkannya.', peringatan: true);

            return;
        }
        if (! Cache::add('kirim-ulang-nota:'.$n->id, true, 10)) {
            $this->dispatch('toast', teks: 'Nota ini baru saja dikirim.', peringatan: true);

            return;
        }
        $hasil = $notifikasi->kirimNota($n);
        $this->dispatch('toast', teks: $hasil['kanal'] === [] ? 'Tamu tidak punya WhatsApp atau email yang bisa dihubungi.' : 'Nota dikirim ke '.$hasil['tujuan'].'.',
            peringatan: $hasil['kanal'] === []);
    }

    public function checkOut(CheckOutService $checkOut): void
    {
        Gate::authorize('manage-reservations');
        $r = $this->terpilih();
        // Galat percobaan sebelumnya (misalnya alasan kosong) dibersihkan supaya tidak menahan percobaan berikutnya
        $this->resetValidation();
        $ids = array_keys(array_filter($this->kamar));
        $bebas = collect($this->bebas)->filter()->keys()->mapWithKeys(fn ($id) => [$id => trim((string) ($this->alasan[$id] ?? ''))])->all();
        foreach ($bebas as $id => $alasan) {
            if ($alasan === '') {
                $this->addError("alasan.{$id}", 'Isi alasan pembebasan.');
            }
        }
        // Laundry belum dikembalikan tidak menahan check-out, tetapi tamu harus sudah diberi tahu (centang di jendela konfirmasi)
        if ($this->folio($r)['laundry'] !== [] && ! $this->laundryDiberitahu) {
            $this->addError('laundry', 'Centang "'.self::TEKS_LAUNDRY_DIBERITAHU.'" terlebih dahulu.');
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $hasil = $checkOut->proses($r, $ids, ['bebas_terlambat' => $bebas, 'ktp_kembali' => $this->ktpKembali], Auth::user());
        if ($hasil['akhir'] && $hasil['lebih'] > 0 && ! Gate::allows('process-refund')) {
            // FO tidak mengembalikan dana: kelebihan bayar sudah masuk antrean pengembalian dana (CheckOutService), diproses Manager
            $this->keDaftar($r, ' Kelebihan bayar '.FolioService::rp($hasil['lebih']).' masuk antrean pengembalian dana, diproses Manager.');

            return;
        }
        if ($hasil['akhir'] && $hasil['lebih'] > 0) {
            // Manager: halaman tetap terbuka untuk mencatat pengembalian kelebihan bayar
            $this->dispatch('toast', teks: "Check-out {$r->reservation_code} selesai. Kembalikan ".FolioService::rp($hasil['lebih']).' ke tamu.', peringatan: true);

            return;
        }
        if ($hasil['akhir']) {
            $this->keDaftar($r);

            return;
        }
        $this->dispatch('toast', teks: 'Check-out sebagian kamar berhasil.');
        $this->open($r->id);
    }

    /** Laundry kamar ini yang siap dan lunas/ditagihkan ke kamar: tandai sudah diserahkan langsung dari halaman check-out. */
    public function serahkanLaundry(int $id, LaundryService $laundry): void
    {
        Gate::authorize('manage-laundry');
        $r = $this->terpilih();
        $o = ServiceOrder::with('invoice')->whereIn('reservation_room_id', $r->rooms->pluck('id'))->findOrFail($id);
        $laundry->serahkan($o);
        $this->dispatch('toast', teks: "Laundry {$o->order_code} sudah diserahkan.");
    }

    /** Kembali ke daftar Check-out: toast "RSV-0246 sudah check-out" dan tawaran cetak/kirim nota di daftar. */
    private function keDaftar(Reservation $r, string $tambahan = ''): void
    {
        session()->flash('status', "{$r->reservation_code} sudah check-out".$tambahan);
        session()->flash('checkout_selesai', $r->id);
        $this->redirectRoute('staf.check-out', navigate: true);
    }

    private function terpilih(): Reservation
    {
        $r = $this->selectedId ? Reservation::with('rooms.room', 'institution', 'customer')->find($this->selectedId) : null;
        abort_if(! $r || $r->status !== 'checked_in', 404);

        return $r;
    }

    private function opsi(Reservation $r): array
    {
        $menginap = $r->rooms->where('status', 'checked_in')->pluck('id')->all();

        return [
            'kamar' => array_values(array_intersect($menginap, array_keys(array_filter($this->kamar)))),
            'bebas_terlambat' => array_keys(array_filter($this->bebas)),
        ];
    }

    private function folio(Reservation $r): array
    {
        return app(FolioService::class)->rincian($r, null, $r->status === 'checked_in' ? $this->opsi($r) : []);
    }

    protected function areaDenyut(): array
    {
        return ['reservasi', 'pembayaran'];
    }

    protected function sedangSibuk(): bool
    {
        return true;
    }

    /**
     * Syarat check-out yang belum terpenuhi untuk teks di bawah tombol: [daftar periksa, kalimat syarat].
     *
     * @return array{0: list<array{label: string, ok: bool, alasan: ?string}>, 1: ?string}
     */
    private static function periksa(Reservation $r, array $f, bool $ktpKembali): array
    {
        $halang = collect($f['penghalang'])->reject(fn ($p) => str_starts_with($p, 'Sisa tagihan'))->values();
        $lunas = ! $f['akhir'] || $f['sisa'] <= 0;
        $ktp = $r->id_card_held && $f['akhir'];
        $daftar = [
            ['label' => 'Semua layanan selesai', 'ok' => $halang->isEmpty(), 'alasan' => $halang->first()],
            ['label' => $f['piutang'] > 0 ? 'Tagihan lunas atau masuk piutang' : 'Tagihan lunas', 'ok' => $lunas, 'alasan' => $lunas ? null : 'Sisa '.FolioService::rp($f['sisa']).' belum dibayar'],
        ];
        if ($ktp) {
            $daftar[] = ['label' => 'KTP sudah dikembalikan', 'ok' => $ktpKembali, 'alasan' => $ktpKembali ? null : 'Centang setelah KTP diserahkan', 'ktp' => true];
        }
        $syarat = collect([
            $lunas ? null : 'lunasi sisa '.FolioService::rp($f['sisa']),
            ...$halang->map(fn ($p) => str_starts_with($p, 'Laundry') ? 'timbang laundry' : lcfirst($p))->unique()->all(),
            $ktp && ! $ktpKembali ? 'kembalikan KTP' : null,
        ])->filter()->values();
        $kalimat = match ($syarat->count()) {
            0 => null,
            1 => $syarat[0],
            default => $syarat->slice(0, -1)->join(', ').' dan '.$syarat->last(),
        };

        return [$daftar, $kalimat ? ucfirst($kalimat).' terlebih dahulu.' : null];
    }

    public function render(FolioService $folio): View
    {
        $r = Reservation::with('rooms.room', 'rooms.roomType', 'institution', 'customer')->findOrFail((int) $this->selectedId);
        $f = $this->folio($r);
        $selesai = $r->status !== 'checked_in';
        $menginap = $r->rooms->where('status', 'checked_in');
        $dipilih = $menginap->filter(fn ($b) => $this->kamar[$b->id] ?? false);
        [$daftarPeriksa, $syarat] = self::periksa($r, $f, $this->ktpKembali);
        $notaKamar = $folio->notaMenginap($r);
        $notaIds = $f['nota']->pluck('model')->filter()->pluck('id');
        $batasTelat = $menginap->map(fn ($b) => FolioService::batasKeluar($b))->filter(fn ($t) => now()->gt($t))->sort()->first();

        return view('livewire.staf.reservasi.proses-check-out', [
            'r' => $r,
            'f' => $f,
            'selesai' => $selesai,
            'menginap' => $menginap,
            'dipilih' => $dipilih,
            'awal' => $dipilih->filter(fn ($b) => today()->lt($b->check_out_date)),
            'segera' => $f['nota']->filter(fn ($n) => $n['termin'] === 'immediate' && $n['sisa'] > 0),
            'daftarPeriksa' => $daftarPeriksa,
            'syarat' => $syarat,
            'bolehCheckOut' => $syarat === null && $dipilih->isNotEmpty() && ! $selesai,
            'batasTelat' => $batasTelat,
            'malam' => $r->masuk() && $r->keluar() ? (int) $r->masuk()->diffInDays($r->keluar()) : 0,
            'rentang' => ReservasiService::rentang($r->masuk(), $r->keluar()),
            'riwayatBayar' => Payment::with('receivedBy')->whereIn('invoice_id', $notaIds)->whereIn('status', ['success', 'pending'])->orderBy('id')->get(),
            // Nota kredit instansi: tidak dibayar di meja, hanya kartu informasi
            'kredit' => $f['nota']->filter(fn ($n) => $n['termin'] === 'credit' && $n['total'] > 0),
            'bolehKelola' => Gate::allows('manage-reservations'),
            'bolehSerahkan' => Gate::allows('manage-laundry'),
            'bolehRefund' => Gate::allows('process-refund'),
            'metodeBayar' => PembayaranService::METODE,
            'urlNota' => $notaKamar ? app(NotaPdf::class)->tautan($notaKamar) : null,
        ])->layout('components.layouts.staf', ['title' => $r->reservation_code, 'grup' => 'Reservasi', 'induk' => ['Check-out', route('staf.check-out')]]);
    }
}
