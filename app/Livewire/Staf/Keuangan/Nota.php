<?php

namespace App\Livewire\Staf\Keuangan;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Livewire\Staf\Concerns\IsianBayar;
use App\Livewire\Staf\Concerns\QrisMeja;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Services\Keuangan\KoreksiNota;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\PengingatPenagihan;
use App\Services\Keuangan\PiutangService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\FolioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Nota (Manager, FO, F&B sebatas nota makanan): daftar dengan penyaring, detail beserta sumber dan pembayaran,
 * pencatatan pembayaran dan QRIS di meja, kirim ulang ke tamu, serta diskon, koreksi baris, dan pembatalan oleh Manager.
 */
class Nota extends Component
{
    use DengarDenyut;
    use IsianBayar, QrisMeja, WithPagination;

    /** '' | stay | service | hall */
    #[Url(except: '')]
    public string $jenis = '';

    /** Tab status: belum (bawaan: belum dibayar dan dibayar sebagian) | lewat | lunas | batal | semua */
    #[Url(except: 'belum')]
    public string $status = 'belum';

    public const TAB = ['belum' => 'Belum lunas', 'lewat' => 'Lewat jatuh tempo', 'lunas' => 'Lunas', 'batal' => 'Dibatalkan', 'semua' => 'Semua'];

    /** Pilihan cepat periode terbit: kunci => label. */
    public const PERIODE = ['hari-ini' => 'Hari ini', '7-hari' => '7 hari terakhir', 'bulan-ini' => 'Bulan ini', 'bulan-lalu' => 'Bulan lalu'];

    private const BELUM = ['open', 'issued', 'partially_paid', 'overdue'];

    /** Kolom yang bisa diurutkan dari kepala tabel. */
    public const URUT = ['terbit', 'total', 'sisa', 'tempo'];

    public const PER_HALAMAN = [20, 50];

    /**
     * Jatuh tempo nota: tanggal jatuh tempo nota itu sendiri, atau untuk nota yang digabung ke tagihan bulanan,
     * jatuh tempo tagihan bulanannya (yang tidak dibatalkan).
     */
    public const SQL_TEMPO = "COALESCE(invoices.due_date, (SELECT bs.due_date FROM billing_statements bs WHERE bs.id = invoices.billing_statement_id AND bs.status <> 'cancelled'))";

    #[Url(except: '')]
    public string $dari = '';

    #[Url(except: '')]
    public string $sampai = '';

    #[Url(except: '')]
    public string $instansi = '';

    /** '' | immediate | credit */
    #[Url(except: '')]
    public string $termin = '';

    #[Url(except: '')]
    public string $cari = '';

    /** '' (bawaan per tab) | terbit | total | sisa | tempo */
    #[Url(except: '')]
    public string $urut = '';

    /** asc | desc */
    #[Url(except: '')]
    public string $arah = '';

    #[Url(as: 'per', except: 20)]
    public int $perHalaman = 20;

    /**
     * Nota yang dibuka (?lihat=ID). Detail tampil menggantikan daftar; riwayat peramban dipakai supaya tombol Kembali
     * kembali ke daftar. Diperiksa ulang lewat terlihat() setiap dipakai, jadi tidak dikunci.
     */
    #[Url(as: 'lihat', except: null, history: true)]
    public ?int $selectedId = null;

    /** '' | bayar | diskon | koreksi | hapus | batal */
    public string $aksi = '';

    #[Locked]
    public ?int $barisId = null;

    public string $diskonJenis = 'percent';

    public string $diskonNilai = '';

    public string $barisJumlah = '';

    public string $barisHarga = '';

    public string $alasan = '';

    public function mount(): void
    {
        Gate::authorize('view-finance');
        // ?lihat=12 (dari halaman Pembayaran atau muat ulang) sudah mengisi selectedId lewat #[Url]; ?bayar=12 (dari
        // Pemesanan Aula, "Catat pembayaran") membuka nota itu dengan isian pembayaran. Nota hanya dibuka sekali.
        $lihat = $this->selectedId ?? (request()->integer('lihat') ?: null);
        $bayar = request()->integer('bayar') ?: null;
        $this->selectedId = null;
        if ($id = $bayar ?? $lihat) {
            $this->open($id);
        }
        if ($id = $bayar) {
            $n = $this->terpilih();
            if ($this->penghalangBayar($n) === null && $n->status !== 'paid'
                && (Gate::allows('record-payment') || ($n->invoice_type === 'hall' && Gate::allows('record-hall-payment')))) {
                $this->mulai('bayar');
            }
        }
    }

    public function updated(string $nama): void
    {
        if (in_array($nama, ['jenis', 'status', 'dari', 'sampai', 'instansi', 'termin', 'cari', 'perHalaman'], true)) {
            $this->resetPage();
        }
        // Tombol Kembali/Maju peramban mengganti ?lihat: buka nota itu (bila terlihat) atau kembali ke daftar
        if ($nama === 'selectedId') {
            $id = $this->selectedId;
            $this->selectedId = $id !== null ? $this->terlihat()->find($id)?->id : null;
            $this->qris = null;
            $this->tutupAksi();
        }
    }

    /** Reset filter (tab status tetap). */
    public function resetSaringan(): void
    {
        $this->reset('jenis', 'dari', 'sampai', 'instansi', 'termin', 'cari');
        $this->resetPage();
    }

    /** Tombol × pada satu filter. */
    public function hapusSaringan(string $nama): void
    {
        match ($nama) {
            'jenis', 'termin', 'instansi', 'cari' => $this->{$nama} = '',
            'periode' => [$this->dari, $this->sampai] = ['', ''],
            default => null,
        };
        $this->resetPage();
    }

    /** Klik kepala kolom: kolom baru diurutkan dari yang terbesar/terbaru (jatuh tempo: terdekat), klik lagi membalik. */
    public function urutkan(string $kolom): void
    {
        if (! in_array($kolom, self::URUT, true)) {
            return;
        }
        if ($this->urut === $kolom) {
            $this->arah = $this->arah === 'asc' ? 'desc' : 'asc';
        } else {
            $this->urut = $kolom;
            $this->arah = $kolom === 'tempo' ? 'asc' : 'desc';
        }
        $this->resetPage();
    }

    public function pilihTab(string $tab): void
    {
        $this->status = array_key_exists($tab, self::TAB) ? $tab : 'belum';
        $this->resetPage();
    }

    /** Pilihan cepat periode terbit; "Pilih tanggal" memakai isian dari/sampai langsung. */
    public function pilihPeriode(string $kunci): void
    {
        [$dari, $sampai] = self::rentangPeriode($kunci) ?? ['', ''];
        $this->dari = $dari;
        $this->sampai = $sampai;
        $this->resetPage();
    }

    /** @return array{0: string, 1: string}|null */
    public static function rentangPeriode(string $kunci): ?array
    {
        $h = today();

        return match ($kunci) {
            'hari-ini' => [$h->toDateString(), $h->toDateString()],
            '7-hari' => [$h->copy()->subDays(6)->toDateString(), $h->toDateString()],
            'bulan-ini' => [$h->copy()->startOfMonth()->toDateString(), $h->copy()->endOfMonth()->toDateString()],
            'bulan-lalu' => [$h->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $h->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            default => null,
        };
    }

    /** Label tombol periode: pilihan cepat yang cocok, rentang tanggal (dd/mm/yyyy), atau "Semua tanggal". */
    private function labelPeriode(): string
    {
        foreach (self::PERIODE as $k => $label) {
            if (self::rentangPeriode($k) === [$this->dari, $this->sampai]) {
                return $label;
            }
        }
        $f = fn (string $t) => strtotime($t) ? date('d/m/Y', strtotime($t)) : '';

        return match (true) {
            $this->dari !== '' && $this->sampai !== '' => $f($this->dari).' – '.$f($this->sampai),
            $this->dari !== '' => 'Sejak '.$f($this->dari),
            $this->sampai !== '' => 'Sampai '.$f($this->sampai),
            default => 'Semua tanggal',
        };
    }

    /** Tombol "Terima bayar" di baris: buka detail langsung dengan isian pembayaran. */
    public function terimaBayar(int $id): void
    {
        $this->open($id);
        $this->mulai('bayar');
    }

    public function open(int $id): void
    {
        $this->selectedId = $this->terlihat()->findOrFail($id)->id;
        $this->tutupAksi();
        $this->qris = null;
        $this->dispatch('nota-gulir-atas');
    }

    public function close(): void
    {
        $this->selectedId = null;
        $this->qris = null;
        $this->tutupAksi();
        $this->dispatch('nota-gulir-atas');
    }

    public function tutupAksi(): void
    {
        $this->reset('aksi', 'barisId', 'diskonNilai', 'barisJumlah', 'barisHarga', 'alasan');
        $this->kosongkanIsianBayar();
        $this->resetValidation();
    }

    public function mulai(string $aksi, ?int $baris = null): void
    {
        $aksi === 'bayar' ? $this->izinkanBayar($this->terpilih()) : Gate::authorize('approve-finance');
        $this->tutupAksi();
        if (! in_array($aksi, ['bayar', 'diskon', 'koreksi', 'hapus', 'batal'], true)) {
            return;
        }
        $n = $this->terpilih();
        if ($baris !== null) {
            $item = $n->items()->findOrFail($baris);
            $this->barisId = $item->id;
            $this->barisJumlah = rtrim(rtrim(number_format((float) $item->quantity, 2, '.', ''), '0'), '.');
            $this->barisHarga = (string) (int) round((float) $item->unit_price);
        }
        $this->aksi = $aksi;
        if ($aksi === 'bayar') {
            $this->kosongkanIsianBayar(app(PembayaranService::class)->sisaTagihan($n));
        }
    }

    public function bayar(PembayaranService $pembayaran): void
    {
        $n = $this->terpilih();
        $this->izinkanBayar($n);
        if ($galat = $this->penghalangBayar($n)) {
            $this->addError('jumlah', $galat);

            return;
        }
        [$jumlah, $catatan] = $this->periksaIsianBayar($pembayaran->sisaTagihan($n), 'Dicatat di menu Nota');
        $pembayaran->catatManual($n, $jumlah, $this->metode, PembayaranService::tujuan($n, $jumlah), Auth::user(), $catatan);
        $this->tutupAksi();
        $this->qris = null;
        $this->dispatch('toast', teks: 'Pembayaran '.FolioService::rp($jumlah).' dicatat.');
    }

    public function mulaiQris(PembayaranService $pembayaran): void
    {
        $n = $this->terpilih();
        $this->izinkanBayar($n);
        if ($galat = $this->penghalangBayar($n)) {
            $this->addError('jumlah', $galat);

            return;
        }
        $this->tampilkanQris($n, (int) round($pembayaran->sisaTagihan($n)));
    }

    public function kirimUlang(NotifikasiReservasi $notifikasi): void
    {
        $n = $this->terpilih();
        $this->izinkanBayar($n);
        // Nota instansi yang belum diterbitkan baru dikirim lewat Terbitkan dan kirim
        if (PiutangService::menungguTerbit($n)) {
            $this->dispatch('toast', teks: 'Nota ini belum diterbitkan. Tekan Terbitkan dan kirim.', peringatan: true);

            return;
        }
        // Klik ganda: nota yang sama tidak dikirim dua kali dalam 10 detik
        if (! Cache::add('kirim-ulang-nota:'.$n->id, true, 10)) {
            $this->dispatch('toast', teks: 'Nota ini baru saja dikirim.', peringatan: true);

            return;
        }
        $hasil = $notifikasi->kirimNota($n);
        $gagal = $hasil['kanal'] === [];
        $this->dispatch('toast', teks: $gagal
            ? ($n->institution_id ? 'Instansi dan narahubungnya tidak punya WhatsApp atau email yang bisa dihubungi.' : 'Pelanggan tidak punya WhatsApp atau email yang bisa dihubungi.')
            : 'Nota dikirim ke '.$hasil['tujuan'].'.',
            peringatan: $gagal);
    }

    /** Nota jatuh tempo setelah check-out: terbitkan (jatuh tempo dihitung dari hari ini) lalu kirim ke instansi. */
    public function terbitkanNota(PiutangService $piutang): void
    {
        Gate::authorize('manage-receivables');
        $n = $this->terpilih();
        if (! Cache::add('terbitkan-nota:'.$n->id, true, 10)) {
            return;
        }
        $hasil = $piutang->terbitkanNota($n, Auth::user());
        $gagal = $hasil['kanal'] === [];
        $this->dispatch('toast', teks: $gagal
            ? 'Nota diterbitkan, tetapi belum terkirim: instansi dan narahubungnya tidak punya WhatsApp atau email.'
            : 'Nota diterbitkan dan dikirim ke '.$hasil['tujuan'].'.', peringatan: $gagal);
    }

    /** Surat tagihan resmi nota instansi yang sudah diterbitkan (total di atas ambang). */
    public function suratTerkirim(PengingatPenagihan $pengingat): void
    {
        Gate::authorize('manage-receivables');
        $n = $this->terpilih();
        abort_unless(PengingatPenagihan::suratBoleh($n), 404);
        $pengingat->suratTerkirim($n, Auth::user());
        $this->dispatch('toast', teks: 'Surat tagihan dicatat terkirim.');
    }

    public function simpanDiskon(KoreksiNota $koreksi): void
    {
        Gate::authorize('approve-finance');
        $this->validate([
            'diskonJenis' => ['required', Rule::in(['percent', 'amount'])],
            'diskonNilai' => ['required', 'numeric', 'min:0.01'],
            'alasan' => ['required', 'string', 'max:150'],
        ], ['diskonNilai.*' => 'Isi nilai diskon.', 'alasan.required' => 'Isi alasan diskon.']);
        $koreksi->diskon($this->terpilih(), $this->diskonJenis, (float) $this->diskonNilai, $this->alasan, Auth::user());
        $this->tutupAksi();
        $this->dispatch('toast', teks: 'Diskon nota disimpan.');
    }

    public function simpanBaris(KoreksiNota $koreksi): void
    {
        Gate::authorize('approve-finance');
        $this->barisJumlah = str_replace(',', '.', trim($this->barisJumlah));
        $this->validate([
            'barisJumlah' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'barisHarga' => ['required', 'numeric', 'min:0'],
            'alasan' => ['required', 'string', 'max:150'],
        ], ['barisJumlah.*' => 'Isi jumlah.', 'barisHarga.*' => 'Isi harga.', 'alasan.required' => 'Isi alasan koreksi.']);
        $koreksi->ubahBaris($this->baris(), (float) $this->barisJumlah, (float) $this->barisHarga, $this->alasan, Auth::user());
        $this->tutupAksi();
        $this->dispatch('toast', teks: 'Baris nota dikoreksi.');
    }

    public function hapusBaris(KoreksiNota $koreksi): void
    {
        Gate::authorize('approve-finance');
        $this->validate(['alasan' => ['required', 'string', 'max:150']], ['alasan.required' => 'Isi alasan menghapus baris.']);
        $koreksi->hapusBaris($this->baris(), $this->alasan, Auth::user());
        $this->tutupAksi();
        $this->dispatch('toast', teks: 'Baris nota dihapus.');
    }

    public function batalkanNota(KoreksiNota $koreksi): void
    {
        Gate::authorize('approve-finance');
        $this->validate(['alasan' => ['required', 'string', 'max:150']], ['alasan.required' => 'Isi alasan pembatalan.']);
        $n = $koreksi->batalkan($this->terpilih(), $this->alasan, Auth::user());
        $this->tutupAksi();
        $this->dispatch('toast', teks: "Nota {$n->invoice_number} dibatalkan.");
    }

    /** Mencatat pembayaran: record-payment, atau nota aula oleh FO/Manager (record-hall-payment). */
    private function izinkanBayar(Invoice $n): void
    {
        abort_unless(Gate::allows('record-payment') || ($n->invoice_type === 'hall' && Gate::allows('record-hall-payment')), 403);
    }

    private function penghalangBayar(Invoice $n): ?string
    {
        return match (true) {
            $n->status === 'cancelled' => 'Nota ini sudah dibatalkan.',
            $n->billing_statement_id !== null => 'Bagian dari tagihan bulanan '.$n->billingStatement?->statement_number.'; dibayar lewat tagihan bulanannya.',
            default => null,
        };
    }

    /** Nota yang boleh dilihat pengguna ini. */
    private function terlihat(): Builder
    {
        return Invoice::query()->terlihatOleh(Auth::user());
    }

    private function terpilih(): Invoice
    {
        abort_if($this->selectedId === null, 404);

        return $this->terlihat()->with(['reservation', 'billingStatement'])->findOrFail($this->selectedId);
    }

    private function baris(): InvoiceItem
    {
        return $this->terpilih()->items()->findOrFail((int) $this->barisId);
    }

    protected function areaDenyut(): array
    {
        return ['pembayaran', 'tagihan', 'layanan'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->selectedId !== null;
    }

    /** Nota terlihat dengan semua filter kecuali tab status. */
    private function tersaring(): Builder
    {
        $kata = trim($this->cari);
        $angka = preg_replace('/\D/', '', $kata);

        return $this->terlihat()
            ->when(in_array($this->jenis, ['stay', 'service', 'hall'], true), fn ($q) => $q->where('invoice_type', $this->jenis))
            ->when(in_array($this->termin, ['immediate', 'credit'], true), fn ($q) => $q->where('payment_term', $this->termin))
            ->when($this->instansi !== '', fn ($q) => $q->where('institution_id', (int) $this->instansi))
            ->when($this->dari !== '' && strtotime($this->dari), fn ($q) => $q->whereDate('issue_date', '>=', $this->dari))
            ->when($this->sampai !== '' && strtotime($this->sampai), fn ($q) => $q->whereDate('issue_date', '<=', $this->sampai))
            ->when($kata !== '', fn ($q) => $q->where(fn ($q) => $q->where('invoice_number', 'like', "%{$kata}%")
                ->orWhereHas('reservation', fn ($r) => $r->where('reservation_code', 'like', "%{$kata}%"))
                ->orWhereHas('serviceOrders', fn ($o) => $o->where('order_code', 'like', "%{$kata}%"))
                ->orWhereHas('hallBooking', fn ($b) => $b->where('booking_code', 'like', "%{$kata}%"))
                ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', "%{$kata}%")
                    ->when(strlen($angka) >= 4, fn ($c) => $c->orWhere('phone', 'like', "%{$angka}%")))
                ->orWhereHas('institution', fn ($i) => $i->where('name', 'like', "%{$kata}%"))));
    }

    private static function saringTab(Builder $q, string $tab): Builder
    {
        return match ($tab) {
            'belum' => $q->whereIn('status', self::BELUM),
            'lewat' => $q->whereIn('status', self::BELUM)->whereRaw('('.self::SQL_TEMPO.') < ?', [today()->toDateString()]),
            'lunas' => $q->where('status', 'paid'),
            'batal' => $q->where('status', 'cancelled'),
            default => $q,
        };
    }

    /**
     * Urutan daftar. Bawaan tab Belum lunas: lewat jatuh tempo paling atas (terlama lewat dulu), lalu jatuh tempo
     * terdekat, lalu sisanya terbit terbaru. Tab lain: terbit terbaru.
     */
    private function urutkanDaftar(Builder $q, string $tab): Builder
    {
        $tempo = self::SQL_TEMPO;
        $arah = $this->arah === 'asc' ? 'asc' : 'desc';

        return match (in_array($this->urut, self::URUT, true) ? $this->urut : '') {
            'terbit' => $q->orderBy('invoices.issue_date', $arah)->orderBy('invoices.id', $arah),
            'total' => $q->orderBy('invoices.total_amount', $arah)->orderByDesc('invoices.id'),
            'sisa' => $q->orderByRaw("GREATEST(invoices.total_amount - invoices.paid_amount, 0) {$arah}")->orderByDesc('invoices.id'),
            'tempo' => $q->orderByRaw("({$tempo}) IS NULL")->orderByRaw("({$tempo}) {$arah}")->orderByDesc('invoices.id'),
            default => $tab === 'belum'
                ? $q->orderByRaw("CASE WHEN ({$tempo}) IS NULL THEN 2 WHEN ({$tempo}) < ? THEN 0 ELSE 1 END", [today()->toDateString()])
                    ->orderByRaw("({$tempo}) ASC")->orderByDesc('invoices.issue_date')->orderByDesc('invoices.id')
                : $q->orderByDesc('invoices.issue_date')->orderByDesc('invoices.id'),
        };
    }

    public function render(PembayaranService $pembayaran, KoreksiNota $koreksi): View
    {
        $tab = array_key_exists($this->status, self::TAB) ? $this->status : 'belum';
        $sukses = fn (string $jenis) => fn ($p) => $p->where('transaction_type', $jenis)->where('status', 'success');
        $per = in_array($this->perHalaman, self::PER_HALAMAN, true) ? $this->perHalaman : self::PER_HALAMAN[0];
        $daftar = self::saringTab($this->tersaring(), $tab)
            ->select('invoices.*')->selectRaw(self::SQL_TEMPO.' AS tempo_efektif')
            ->with(['customer', 'institution', 'reservation:id,reservation_code,status,billing_scheme', 'serviceOrders:id,invoice_id,order_code,order_type',
                'hallBooking:id,invoice_id,booking_code', 'billingStatement:id,statement_number,status,due_date'])
            // Nota dibatalkan yang pernah dibayar: dana masuk, sudah dikembalikan, dan pengembalian yang menunggu
            ->withSum(['payments as dana_masuk' => $sukses('payment')], 'amount')
            ->withSum(['payments as dana_kembali' => $sukses('refund')], 'amount')
            ->withExists(['payments as refund_menunggu' => fn ($p) => $p->where('transaction_type', 'refund')->where('status', 'pending')])
            ->tap(fn ($q) => $this->urutkanDaftar($q, $tab))
            ->paginate($per);
        $jumlahTab = collect(self::TAB)->map(fn ($l, $k) => self::saringTab($this->tersaring(), $k)->count());

        $belum = self::BELUM;
        $kartu = [
            'belum' => $this->terlihat()->whereIn('status', $belum)->whereColumn('paid_amount', '<', 'total_amount'),
            'lewat' => $this->terlihat()->whereIn('status', $belum)->whereRaw('('.self::SQL_TEMPO.') < ?', [today()->toDateString()]),
            'lunas' => $this->terlihat()->where('status', 'paid')
                ->whereHas('payments', fn ($p) => $p->where('transaction_type', 'payment')->where('status', 'success')->whereDate('paid_at', today())),
        ];
        $diterimaHariIni = Payment::whereIn('invoice_id', (clone $kartu['lunas'])->select('id'))
            ->where('transaction_type', 'payment')->where('status', 'success')->whereDate('paid_at', today())->sum('amount');

        $n = $this->selectedId ? $this->terlihat()->with([
            'items', 'customer', 'institution', 'reservation', 'billingStatement', 'hallBooking.hall', 'serviceOrders.items.service',
            'payments' => fn ($q) => $q->with('receivedBy')->orderBy('id'),
        ])->find($this->selectedId) : null;

        return view('livewire.staf.keuangan.nota', [
            'daftar' => $daftar,
            'tab' => $tab,
            'jumlahTab' => $jumlahTab,
            'labelPeriode' => $this->labelPeriode(),
            'adaFilter' => $this->jenis.$this->termin.$this->instansi.$this->dari.$this->sampai.trim($this->cari) !== '',
            // [label, jumlah, nominal kecil]
            'kartu' => [
                'belum' => ['Belum lunas', $kartu['belum']->count(), 'sisa '.FolioService::rp((clone $kartu['belum'])->get()->sum(fn ($x) => $x->sisa()))],
                'lewat' => ['Lewat jatuh tempo', $kartu['lewat']->count(), FolioService::rp((clone $kartu['lewat'])->get()->sum(fn ($x) => $x->sisa()))],
                'lunas' => ['Lunas hari ini', $kartu['lunas']->count(), FolioService::rp($diterimaHariIni)],
            ],
            'bolehPengingat' => Gate::allows('manage-receivables'),
            'bolehPiutang' => Gate::allows('manage-receivables'),
            'menungguTerbit' => $n !== null && PiutangService::menungguTerbit($n),
            'suratTagihan' => $n !== null && Gate::allows('manage-receivables') && PengingatPenagihan::suratBoleh($n),
            'perHalamanAktif' => $per,
            'bolehRefund' => $bolehRefund = Gate::allows('process-refund'),
            'perluRefund' => $bolehRefund ? PembayaranMidtrans::jumlahPerluRefund(Auth::user()) : 0,
            'daftarInstansi' => Gate::allows('approve-finance') || Auth::user()->hasRole('front_office') ? Institution::orderBy('name')->pluck('name', 'id') : collect(),
            'n' => $n,
            'sisa' => $n ? $pembayaran->sisaTagihan($n) : 0,
            'lebih' => $n ? $pembayaran->lebihBayar($n) : 0,
            'refundTertunda' => $n ? $pembayaran->refundTertunda($n) : null,
            'penghalang' => $n ? $koreksi->penghalang($n) : null,
            'penghalangBayar' => $n ? $this->penghalangBayar($n) : null,
            'urlPdf' => $n ? app(NotaPdf::class)->tautan($n) : null,
            'bolehCatat' => Gate::allows('record-payment'),
            'bolehCatatAula' => Gate::allows('record-hall-payment'),
            'bolehUbah' => Gate::allows('approve-finance'),
            'midtransSiap' => PembayaranMidtrans::siap(),
            'metodeBayar' => PembayaranService::METODE,
        ])->layout('components.layouts.staf', ['title' => 'Nota']);
    }
}
