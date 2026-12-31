@php
    use App\Livewire\Staf\Keuangan\Nota as LayarNota;
    use App\Models\InvoiceItem;
    use App\Models\Payment;
    use App\Services\Keuangan\TagihanBulananService;
    use App\Services\Reservasi\FolioService;
    use Illuminate\Support\Carbon;

    $rp = fn ($n) => FolioService::rp($n);
    // Jatuh tempo yang berlaku: milik nota, atau jatuh tempo tagihan bulanan yang memuatnya (tempo_efektif dari kueri daftar)
    $tanggalTempo = function ($x) {
        $t = $x->tempo_efektif ?? $x->due_date
            ?? ($x->billing_statement_id && $x->billingStatement && $x->billingStatement->status !== 'cancelled' ? $x->billingStatement->due_date : null);

        return $t ? Carbon::parse($t)->startOfDay() : null;
    };
    // [label, kelas] status nota; titik berwarna mengikuti warna teks (bg-current)
    $lencana = fn ($x) => match (true) {
        $x->status === 'cancelled' => ['Dibatalkan', 'bg-[rgba(155,139,120,.20)] text-[#6E604F]'],
        $x->status === 'paid' => ['Lunas', 'bg-[rgba(92,158,103,.16)] text-status-available'],
        $x->status === 'open' => ['Menunggu diterbitkan', 'bg-[rgba(155,139,120,.20)] text-[#6E604F]'],
        ($t = $tanggalTempo($x)) && $t->lt(today()) => ['Lewat jatuh tempo', 'bg-[rgba(212,81,74,.12)] text-status-dirty'],
        $x->status === 'partially_paid' => ['Dibayar sebagian', 'bg-[rgba(232,172,69,.18)] text-[#8A5E10]'],
        default => ['Belum dibayar', 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]'],
    };
    // Lencana jenis di samping nomor nota
    $jenisNota = fn ($x) => match (true) {
        $x->billing_statement_id !== null => ['Tagihan bulanan', 'bg-[rgba(92,158,103,.14)] text-[#3E7448]'],
        $x->invoice_type === 'stay' => ['Menginap', 'bg-[rgba(166,124,82,.16)] text-[#7A5434]'],
        $x->invoice_type === 'service' => ['Layanan', 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]'],
        default => ['Aula', 'bg-[rgba(139,110,170,.15)] text-[#6A4E8C]'],
    };
    $skema = ['upfront' => 'bayar langsung', 'monthly_fixed_date' => 'bulanan', 'due_after_checkout' => 'setelah check-out'];
    $skemaNota = fn ($x) => $x->reservation?->billing_scheme ?? $x->institution?->default_billing_scheme;
    // [nama, keterangan kecil: kode reservasi/pesanan dan segmen]
    $pelanggan = function ($x) use ($skema, $skemaNota) {
        $kode = $x->reservation?->reservation_code ?? $x->hallBooking?->booking_code ?? $x->serviceOrders->first()?->order_code;
        $segmen = match (true) {
            $x->institution_id !== null => 'Instansi'.(($s = $skema[$skemaNota($x)] ?? null) ? ' · '.$s : ''),
            $x->invoice_type === 'service' && $x->serviceOrders->isNotEmpty() && $x->serviceOrders->every(fn ($o) => $o->order_type === 'outside_guest') => 'Tamu luar',
            $x->invoice_type === 'service' && $x->serviceOrders->isNotEmpty() => 'Tamu menginap',
            default => 'Perorangan',
        };

        return [$x->institution?->name ?? $x->customer?->full_name ?? '—', ($kode ? $kode.' · ' : '').$segmen];
    };
    // Tanggal ringkas di tabel: tanpa tahun bila tahun berjalan
    $tglRingkas = fn ($t) => $t ? $t->translatedFormat($t->isSameYear(today()) ? 'j M' : 'j M Y') : '';
    // [tanggal, sisa hari, kelas sisa hari]
    $sisaHari = function (Carbon $t) use ($tglRingkas) {
        $hari = (int) today()->diffInDays($t, false);

        return match (true) {
            $hari < 0 => [$tglRingkas($t), 'lewat '.abs($hari).' hari', 'font-semibold text-status-dirty'],
            $hari === 0 => [$tglRingkas($t), 'hari ini', 'font-semibold text-[#8A5E10]'],
            default => [$tglRingkas($t), $hari.' hari lagi', 'text-ink-500'],
        };
    };
    // Jatuh tempo: [baris utama, baris kecil, kelas baris kecil, keterangan (title)]. Tanggal jatuh tempo nota atau tagihan
    // bulanannya; nota instansi bulanan yang belum masuk tagihan bulanan memakai perkiraan dari tanggal tagih dan masa jatuh
    // tempo instansi; "Saat check-out" untuk tamu yang masih menginap; "—" hanya untuk nota tanpa jatuh tempo.
    $tempo = function ($x) use ($tanggalTempo, $sisaHari, $skemaNota) {
        if (in_array($x->status, ['paid', 'cancelled'], true)) {
            return ['—', null, '', null];
        }
        if ($x->status === 'open' && $x->institution) {
            return ['Saat diterbitkan', null, '', 'Jatuh tempo '.TagihanBulananService::hariJatuhTempo($x->institution).' hari setelah Manager menerbitkan nota ini'];
        }
        if ($t = $tanggalTempo($x)) {
            return [...$sisaHari($t), $x->billing_statement_id ? 'Jatuh tempo tagihan bulanan '.$x->billingStatement?->statement_number : null];
        }
        $i = $x->institution;
        if ($i && $x->payment_term === 'credit' && $x->billing_statement_id === null && $skemaNota($x) === 'monthly_fixed_date'
            && ($p = $i->periodeTagihan(Carbon::parse($x->period_end ?? $x->issue_date ?? today())))) {
            $terbit = $p['terbit']->lt(today()) ? today() : Carbon::parse($p['terbit']->toDateString());

            [$tgl, $ket, $kelas] = $sisaHari($terbit->copy()->addDays(TagihanBulananService::hariJatuhTempo($i)));

            return ['≈ '.$tgl, $ket, $kelas, 'Perkiraan: masuk tagihan bulanan '.$terbit->translatedFormat('j M Y').', jatuh tempo '.TagihanBulananService::hariJatuhTempo($i).' hari setelahnya'];
        }
        if (in_array($x->invoice_type, ['stay', 'service'], true) && in_array($x->reservation?->status, ['pending_payment', 'confirmed', 'checked_in'], true)) {
            return ['Saat check-out', null, '', null];
        }

        return ['—', null, '', null];
    };
    // Nota dibatalkan yang pernah dibayar: "Dana Rp270.000 · dikembalikan" / "· menunggu pengembalian"
    $dana = fn ($x) => $x->status === 'cancelled' && (float) $x->dana_masuk > 0
        ? 'Dana '.$rp($x->dana_masuk).' · '.((float) $x->dana_kembali >= (float) $x->dana_masuk && ! $x->refund_menunggu ? 'dikembalikan' : 'menunggu pengembalian')
        : null;
    $persen = fn ($x) => (float) $x->total_amount > 0 ? (int) min(100, max(0, round((float) $x->paid_amount / (float) $x->total_amount * 100))) : 0;
    // Terima bayar: ['nota'] isian pembayaran di detail nota ini, ['url', alamat] pencatatan pembayaran piutang instansi
    // atau tagihan bulanan yang sudah ada, null bila tidak bisa dibayar oleh pengguna ini
    // Nota aula boleh dicatat FO dan Manager (record-hall-payment)
    $bolehCatatNota = fn ($x) => $bolehCatat || ($x->invoice_type === 'hall' && $bolehCatatAula);
    $terima = function ($x) use ($bolehCatatNota, $bolehPiutang) {
        if (in_array($x->status, ['paid', 'cancelled'], true) || $x->sisa() <= 0) {
            return null;
        }
        if ($x->billing_statement_id !== null) {
            return $bolehPiutang && $x->billingStatement && in_array($x->billingStatement->status, ['issued', 'partially_paid', 'overdue'], true)
                ? ['url', route('staf.keuangan.tagihan-bulanan', ['lihat' => $x->billing_statement_id, 'bayar' => 1])] : null;
        }
        if ($x->institution_id !== null && $x->payment_term === 'credit' && $bolehPiutang) {
            return ['url', route('staf.keuangan.piutang', ['lihat' => $x->institution_id, 'bayar' => 'nota-'.$x->id])];
        }

        return $bolehCatatNota($x) ? ['nota'] : null;
    };
    $pengingat = fn ($x) => $bolehPengingat && $x->institution_id !== null && ! in_array($x->status, ['paid', 'cancelled'], true)
        && ($t = $tanggalTempo($x)) && $t->lt(today());
    // Tombol bergaris tipis; berlatar gelap hanya saat baris diarahkan kursor atau dipilih
    $tombolBayar = 'inline-flex h-8 items-center gap-1.5 whitespace-nowrap rounded-md border px-2.5 text-[12.5px] font-semibold transition-colors hover:no-underline pointer-coarse:h-10';
    $bayarBiasa = 'border-cream-300 bg-white text-brown-800 hover:border-brown-800 hover:bg-brown-800 hover:text-cream-50 group-hover:border-brown-800 group-hover:bg-brown-800 group-hover:text-cream-50';
    $bayarDipilih = 'border-brown-800 bg-brown-800 text-cream-50 hover:text-cream-50';
    $ikonDompet = '<svg class="hidden flex-none 2xl:block" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 7V5a2 2 0 0 0-2-2H5a2 2 0 0 0 0 4h14a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg>';
    $tautanLihat = 'whitespace-nowrap border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline pointer-coarse:py-2.5';
    // Kartu ringkasan: [ikon (path SVG), kelas kotak ikon]
    $gayaKartu = [
        'belum' => ['<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>', 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]'],
        'lewat' => ['<circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16.5h.01"/>', 'bg-[rgba(212,81,74,.12)] text-status-dirty'],
        'lunas' => ['<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.5 2.5L16 9.5"/>', 'bg-[rgba(92,158,103,.16)] text-status-available'],
        'refund' => ['<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>', 'bg-[rgba(232,172,69,.18)] text-[#8A5E10]'],
    ];
    $kotakKartu = 'flex h-full min-w-0 items-center gap-3 rounded-xl border bg-white px-3.5 py-3 text-left text-ink-900 shadow-wt-xs transition-colors hover:border-cream-400 hover:text-ink-900 hover:no-underline';
    $ikonKartu = fn (string $k) => '<span class="flex h-9 w-9 flex-none items-center justify-center rounded-lg '.$gayaKartu[$k][1].'"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'.$gayaKartu[$k][0].'</svg></span>';
    // Angka kartu: 0 abu-abu dan tidak tebal
    $angkaKartu = fn ($v, bool $merah = false) => 'text-2xl leading-none tabular-nums '.((int) $v === 0 ? 'font-medium text-ink-500' : 'font-bold '.($merah ? 'text-status-dirty' : 'text-ink-900'));
    $periodeKustom = ($dari !== '' || $sampai !== '') && ! in_array([$dari, $sampai], array_map(fn ($k) => LayarNota::rentangPeriode($k), array_keys(LayarNota::PERIODE)), true);
    // Filter aktif: garis gelap dan tombol × (menggantikan panah pilihan)
    $aktif = '!border-brown-800';
    $tombolX = 'absolute right-1.5 top-1/2 flex h-7 w-7 pointer-coarse:right-0 pointer-coarse:h-11 pointer-coarse:w-11 -translate-y-1/2 items-center justify-center rounded border-0 bg-transparent p-0 text-ink-500 hover:bg-cream-200 hover:text-ink-900';
    $ikonX = '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
    $satuan = ['belum' => 'nota belum lunas', 'lewat' => 'nota lewat jatuh tempo', 'lunas' => 'nota lunas', 'batal' => 'nota dibatalkan', 'semua' => 'nota'][$tab] ?? 'nota';
    $kepalaUrut = function (string $kolom) use ($urut, $arah) {
        $aktifUrut = $urut === $kolom;

        return [$aktifUrut ? ($arah === 'asc' ? 'ascending' : 'descending') : 'none', $aktifUrut ? ($arah === 'asc' ? 'M12 19V5M6 11l6-6 6 6' : 'M12 5v14M6 13l6 6 6-6') : 'M8 9l4-4 4 4M8 15l4 4 4-4'];
    };
@endphp

<div>
    {{-- Kepala --}}
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <h2 class="m-0 font-sans text-2xl font-semibold normal-case leading-tight tracking-normal text-ink-900">Nota</h2>
            <p class="m-0 mt-0.5 text-[12px] sm:text-[13px] text-ink-500">Tagihan menginap, layanan, dan instansi</p>
        </div>
        <x-staf.pantau :jalan="$pantauJalan" class="text-[12px] text-ink-500" />
    </div>

    {{-- Ringkasan: tiga kartu pertama memilih tab, kartu keempat (hanya Manager, yang memproses pengembalian dana) membuka antreannya --}}
    <div @class(['mb-5 grid grid-cols-2 gap-3', 'lg:grid-cols-4' => $bolehRefund, 'lg:grid-cols-3' => ! $bolehRefund]) data-kartu-ringkasan>
        @foreach ($kartu as $k => [$label, $nilai, $nominal])
            <button type="button" wire:click="pilihTab('{{ $k }}')" aria-pressed="{{ $tab === $k ? 'true' : 'false' }}" data-kartu="{{ $k }}"
                    @class([$kotakKartu, 'border-brown-800 ring-1 ring-brown-800' => $tab === $k, 'border-cream-300' => $tab !== $k])>
                {!! $ikonKartu($k) !!}
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-xs text-ink-500">{{ $label }}</span>
                    <span class="mt-1 flex flex-wrap items-baseline gap-x-1.5">
                        <span class="{{ $angkaKartu($nilai) }}" data-angka-kartu>{{ $nilai }}</span>
                        <span class="min-w-0 truncate text-xs tabular-nums text-ink-500">{{ $nominal }}</span>
                    </span>
                </span>
            </button>
        @endforeach
        @if ($bolehRefund)
        <a href="{{ route('staf.keuangan.pembayaran', ['tab' => 'refund']) }}" class="{{ $kotakKartu }} border-cream-300" data-kartu="refund">
            {!! $ikonKartu('refund') !!}
            <span class="min-w-0 flex-1">
                <span class="block truncate text-xs text-ink-500">Perlu pengembalian dana</span>
                <span class="mt-1 flex flex-wrap items-baseline gap-x-1.5">
                    <span class="{{ $angkaKartu($perluRefund, true) }}" data-angka-kartu>{{ $perluRefund }}</span>
                    <span class="text-xs text-ink-500">buka antrean</span>
                </span>
            </span>
        </a>
        @endif
    </div>

    {{-- Tab status (disimpan di ?status=, bawaan Belum lunas); bisa digeser mendatar di layar sempit --}}
    <div class="mb-3 overflow-x-auto border-b border-cream-300 [scrollbar-width:none]" data-tab-nota>
        <div role="tablist" aria-label="Status nota" class="flex min-w-max gap-1">
            @foreach (LayarNota::TAB as $k => $label)
                <button type="button" role="tab" wire:click="pilihTab('{{ $k }}')" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" data-tab="{{ $k }}"
                        @class(['-mb-px flex items-center gap-1.5 whitespace-nowrap border-0 border-b-2 bg-transparent px-3 py-2.5 text-sm pointer-coarse:py-3',
                            'border-brown-800 font-semibold text-ink-900' => $tab === $k, 'border-transparent text-ink-500 hover:text-ink-900' => $tab !== $k])>
                    {{ $label }}
                    <span @class(['rounded-full px-1.5 text-[11px] font-semibold tabular-nums', 'bg-brown-800 text-cream-50' => $tab === $k, 'bg-cream-200 text-ink-500' => $tab !== $k])>{{ $jumlahTab[$k] }}</span>
                </button>
            @endforeach
        </div>
    </div>

    {{-- Filter: satu baris di layar lebar, bertumpuk di layar sempit. Filter aktif bergaris gelap dengan tombol × --}}
    <div class="mb-4 flex flex-col gap-2 lg:flex-row lg:flex-wrap lg:items-center" data-filter-nota>
        <div class="relative min-w-0 lg:w-[340px]">
            <label class="block">
                <span class="sr-only">Cari nota</span>
                <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
                <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari nota, kode, nama, atau HP"
                       @class(['wt-input pl-9 pr-9 [&::-webkit-search-cancel-button]:appearance-none', $aktif => trim($cari) !== ''])>
            </label>
            @if (trim($cari) !== '')
                <button type="button" wire:click="hapusSaringan('cari')" class="{{ $tombolX }}" aria-label="Hapus pencarian" data-hapus-filter="cari">{!! $ikonX !!}</button>
            @endif
        </div>
        <div class="grid grid-cols-2 gap-2 lg:flex lg:flex-none">
            @foreach (array_filter([
                'jenis' => ['Jenis nota', 'lg:w-[140px]', ['' => 'Semua jenis', 'stay' => 'Menginap', 'service' => 'Layanan', 'hall' => 'Aula']],
                'termin' => ['Termin', 'lg:w-[140px]', ['' => 'Semua termin', 'immediate' => 'Langsung', 'credit' => 'Kredit']],
                'instansi' => $daftarInstansi->isNotEmpty() ? ['Instansi', 'col-span-2 lg:w-[160px]', ['' => 'Semua instansi'] + $daftarInstansi->all()] : null,
            ]) as $f => [$labelF, $lebar, $pilihan])
                <div class="relative min-w-0 {{ $lebar }}">
                    <select wire:model.live="{{ $f }}" aria-label="{{ $labelF }}" @class(['wt-input min-w-0', $aktif.' !bg-none pr-9' => $this->{$f} !== ''])>
                        @foreach ($pilihan as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                    </select>
                    @if ($this->{$f} !== '')
                        <button type="button" wire:click="hapusSaringan('{{ $f }}')" class="{{ $tombolX }}" aria-label="Hapus filter {{ strtolower($labelF) }}" data-hapus-filter="{{ $f }}">{!! $ikonX !!}</button>
                    @endif
                </div>
            @endforeach
        </div>

        {{-- Periode terbit: pilihan cepat, atau rentang tanggal (x-input-tanggal, dd/mm/yyyy) di popover --}}
        <div class="relative min-w-0" x-data="{ buka: false, pilih: @js($periodeKustom) }" @keydown.escape="buka = false"
             @click.outside="if (!$event.target.closest('.flatpickr-calendar')) buka = false" data-periode>
            <button type="button" @click="buka = !buka" :aria-expanded="buka.toString()" aria-haspopup="true"
                    @class(['wt-input flex w-full items-center gap-2 text-left lg:w-[232px]', $aktif.' pr-9' => $dari.$sampai !== '']) data-tombol-periode>
                <x-staf.ikon nama="kalender" ukuran="16" class="text-ink-500" />
                <span class="flex-none text-ink-500">Terbit:</span>
                <span class="min-w-0 flex-1 truncate font-medium text-ink-900">{{ $labelPeriode }}</span>
                @if ($dari.$sampai === '')
                    <svg class="flex-none text-ink-500" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                @endif
            </button>
            @if ($dari.$sampai !== '')
                <button type="button" wire:click="hapusSaringan('periode')" class="{{ $tombolX }} top-5" aria-label="Hapus filter periode" data-hapus-filter="periode">{!! $ikonX !!}</button>
            @endif
            <div x-show="buka" x-cloak x-transition.opacity.duration.100ms
                 class="absolute left-0 z-30 mt-1 w-full rounded-lg border border-cream-300 bg-white p-1.5 shadow-wt-lg lg:w-[300px]" data-popover-periode>
                @foreach (['' => 'Semua tanggal'] + LayarNota::PERIODE as $k => $label)
                    <button type="button" wire:click="pilihPeriode('{{ $k }}')" @click="buka = false; pilih = false"
                            @class(['flex w-full items-center rounded-md border-0 bg-transparent px-3 py-2 text-left text-sm hover:bg-cream-100 pointer-coarse:py-2.5',
                                'font-semibold text-ink-900' => $labelPeriode === $label, 'text-ink-900' => $labelPeriode !== $label])>{{ $label }}</button>
                @endforeach
                <button type="button" @click="pilih = !pilih" :aria-expanded="pilih.toString()"
                        class="flex w-full items-center justify-between rounded-md border-0 bg-transparent px-3 py-2 text-left text-sm text-ink-900 hover:bg-cream-100 pointer-coarse:py-2.5" data-pilih-tanggal>
                    Pilih tanggal…
                    <svg class="transition-transform" :class="pilih && 'rotate-180'" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <div x-show="pilih" x-cloak class="mt-1 grid gap-2 border-t border-cream-300 px-1.5 pb-1.5 pt-2.5">
                    <label class="block min-w-0"><span class="mb-1 block text-xs text-ink-500">Dari</span>
                        <x-input-tanggal wire:model.live="dari" :value="$dari" kosong label="Terbit dari" class="w-full min-w-0" /></label>
                    <label class="block min-w-0"><span class="mb-1 block text-xs text-ink-500">Sampai</span>
                        <x-input-tanggal wire:model.live="sampai" :value="$sampai" kosong label="Terbit sampai" class="w-full min-w-0" /></label>
                </div>
            </div>
        </div>

        @if ($adaFilter)
            <button type="button" wire:click="resetSaringan" class="wt-sentuh self-start border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline lg:ml-auto lg:self-center" data-reset-filter>Reset filter</button>
        @endif
    </div>

    {{-- Tabel (layar lebar). Seluruh baris membuka detail; tombol di kolom Aksi tidak memicu klik baris --}}
    <div class="wt-card hidden overflow-x-auto shadow-wt-xs lg:block" data-tabel-nota>
        <table class="w-full border-collapse text-sm">
            <thead class="bg-cream-100"><tr class="text-left text-xs font-medium text-ink-500">
                @foreach (['Nota' => ['', null], 'Pelanggan' => ['', null], 'Terbit' => ['', 'terbit'], 'Total' => ['text-right', 'total'], 'Sisa' => ['text-right', 'sisa'],
                    'Status' => ['', null], 'Jatuh tempo' => ['', 'tempo'], 'Aksi' => ['text-right', null]] as $kepala => [$rata, $kolom])
                    @if ($kolom)
                        @php [$ariaUrut, $panah] = $kepalaUrut($kolom); @endphp
                        <th class="whitespace-nowrap border-b border-cream-300 px-2.5 py-2.5 font-medium {{ $rata }}" aria-sort="{{ $ariaUrut }}">
                            <button type="button" wire:click="urutkan('{{ $kolom }}')" data-urut="{{ $kolom }}"
                                    @class(['inline-flex items-center gap-1 border-0 bg-transparent p-0 pointer-coarse:min-h-11 pointer-coarse:min-w-11 text-xs font-medium hover:text-ink-900', 'text-ink-900' => $ariaUrut !== 'none', 'text-ink-500' => $ariaUrut === 'none'])>
                                {{ $kepala }}
                                <svg @class(['flex-none', 'opacity-40' => $ariaUrut === 'none']) width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $panah }}"/></svg>
                            </button>
                        </th>
                    @else
                        <th class="whitespace-nowrap border-b border-cream-300 px-2.5 py-2.5 font-medium {{ $rata }}">{{ $kepala }}</th>
                    @endif
                @endforeach
            </tr></thead>
            <tbody>
                @forelse ($daftar as $x)
                    @php
                        [$l, $w] = $lencana($x);
                        [$jl, $jw] = $jenisNota($x);
                        [$nama, $sub] = $pelanggan($x);
                        [$tt, $tSisa, $tk, $tKet] = $tempo($x);
                        $teksDana = $dana($x);
                        $bayar = $terima($x);
                        $dipilih = $selectedId === $x->id;
                    @endphp
                    <tr wire:key="nota-{{ $x->id }}" wire:click="open({{ $x->id }})" data-baris-nota="{{ $x->id }}"
                        @class(['group cursor-pointer border-b border-cream-200 last:border-b-0 hover:bg-row-hover', 'bg-row-hover' => $dipilih, 'opacity-55' => $x->status === 'cancelled'])>
                        <td class="py-3 pl-3.5 pr-2.5 align-middle">
                            <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                                <span class="whitespace-nowrap font-semibold tabular-nums">{{ $x->invoice_number }}</span>
                                <span class="inline-flex whitespace-nowrap rounded px-1.5 py-0.5 text-[11px] font-medium leading-none {{ $jw }}" data-jenis-nota>{{ $jl }}</span>
                            </div>
                        </td>
                        <td class="px-2.5 py-3 align-middle">
                            <div class="max-w-[170px] truncate font-semibold 2xl:max-w-[280px]" title="{{ $nama }}">{{ $nama }}</div>
                            <div class="max-w-[170px] truncate text-xs text-ink-500 2xl:max-w-[280px]" data-segmen title="{{ $sub }}">{{ $sub }}</div>
                        </td>
                        <td class="whitespace-nowrap px-2.5 py-3 align-middle" title="{{ $x->issue_date?->translatedFormat('j F Y') }}">{{ $tglRingkas($x->issue_date) }}</td>
                        <td class="whitespace-nowrap px-2.5 py-3 text-right align-middle tabular-nums">{{ $rp($x->total_amount) }}</td>
                        <td class="whitespace-nowrap px-2.5 py-3 text-right align-middle">
                            @if ($teksDana)
                                <span class="text-xs text-ink-500" data-dana-batal>{{ $teksDana }}</span>
                            @elseif ($x->status === 'cancelled')
                                <span class="text-ink-500">—</span>
                            @else
                                {{-- Bilah kemajuan setipis 3px, selebar angka sisanya --}}
                                <span class="inline-flex flex-col items-stretch">
                                    <span class="font-semibold tabular-nums">{{ $rp($x->sisa()) }}</span>
                                    <span class="mt-1 block h-[3px] overflow-hidden rounded-full bg-cream-200" title="{{ $persen($x) }}% terbayar" data-bilah-sisa>
                                        <span class="block h-full rounded-full bg-status-available" style="width: {{ $persen($x) }}%"></span>
                                    </span>
                                </span>
                            @endif
                        </td>
                        <td class="px-2.5 py-3 align-middle">
                            <span class="inline-flex items-center gap-1 whitespace-nowrap rounded-full px-1.5 py-0.5 text-xs font-medium {{ $w }}" data-status-nota><span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ $l }}</span>
                        </td>
                        <td class="whitespace-nowrap px-2.5 py-3 align-middle" data-jatuh-tempo @if ($tKet) title="{{ $tKet }}" @endif>
                            <div @if ($tt === '—') class="text-ink-500" @endif>{{ $tt }}</div>
                            @if ($tSisa)<div class="text-xs {{ $tk }}">{{ $tSisa }}</div>@endif
                        </td>
                        <td class="whitespace-nowrap px-2.5 py-3 text-right align-middle">
                            <div class="flex items-center justify-end gap-2">
                                @if ($bayar && $bayar[0] === 'nota')
                                    <button type="button" wire:click.stop="terimaBayar({{ $x->id }})" class="{{ $tombolBayar }} {{ $dipilih ? $bayarDipilih : $bayarBiasa }}" data-terima-bayar>{!! $ikonDompet !!}Terima bayar</button>
                                @elseif ($bayar)
                                    <a href="{{ $bayar[1] }}" onclick="event.stopPropagation()" class="{{ $tombolBayar }} {{ $dipilih ? $bayarDipilih : $bayarBiasa }}" data-terima-bayar>{!! $ikonDompet !!}Terima bayar</a>
                                @endif
                                <button type="button" wire:click.stop="open({{ $x->id }})" class="{{ $tautanLihat }}">Lihat</button>
                            </div>
                            @if ($pengingat($x))
                                <a href="{{ route('staf.keuangan.pengingat') }}" onclick="event.stopPropagation()" class="wt-sentuh mt-1 inline-block text-xs font-semibold text-status-dirty hover:underline" data-kirim-pengingat>Kirim pengingat</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-16 text-center text-sm text-ink-500">Tidak ada nota yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Daftar kartu (di bawah 1024px) --}}
    <ul class="m-0 flex list-none flex-col gap-2.5 p-0 lg:hidden" data-kartu-nota>
        @forelse ($daftar as $x)
            @php
                [$l, $w] = $lencana($x);
                [$jl, $jw] = $jenisNota($x);
                [$nama, $sub] = $pelanggan($x);
                [$tt, $tSisa, $tk, $tKet] = $tempo($x);
                $teksDana = $dana($x);
                $bayar = $terima($x);
            @endphp
            <li wire:key="kartu-nota-{{ $x->id }}" wire:click="open({{ $x->id }})" @class(['min-w-0 cursor-pointer rounded-xl border border-cream-300 bg-white p-3.5 text-sm shadow-wt-xs', 'opacity-60' => $x->status === 'cancelled'])>
                <div class="flex items-start justify-between gap-2">
                    <div class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
                        <span class="truncate font-semibold tabular-nums">{{ $x->invoice_number }}</span>
                        <span class="inline-flex rounded px-1.5 py-0.5 text-[11px] font-medium leading-none {{ $jw }}">{{ $jl }}</span>
                    </div>
                    <span class="inline-flex flex-none items-center gap-1.5 whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium {{ $w }}"><span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ $l }}</span>
                </div>
                <div class="mt-2 min-w-0">
                    <div class="truncate font-semibold">{{ $nama }}</div>
                    <div class="truncate text-xs text-ink-500">{{ $sub }}</div>
                </div>
                <div class="mt-3 grid grid-cols-2 gap-3 border-t border-cream-200 pt-3">
                    <div class="min-w-0">
                        <div class="text-xs text-ink-500">Sisa</div>
                        @if ($teksDana)
                            <div class="text-xs text-ink-500">{{ $teksDana }}</div>
                        @elseif ($x->status === 'cancelled')
                            <div class="text-ink-500">—</div>
                        @else
                            <span class="inline-flex flex-col items-stretch">
                                <span class="font-semibold tabular-nums">{{ $rp($x->sisa()) }}</span>
                                <span class="mt-1 block h-[3px] overflow-hidden rounded-full bg-cream-200"><span class="block h-full rounded-full bg-status-available" style="width: {{ $persen($x) }}%"></span></span>
                            </span>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs text-ink-500">Jatuh tempo</div>
                        <div @if ($tt === '—') class="text-ink-500" @endif>{{ $tt }}</div>
                        @if ($tSisa)<div class="text-xs {{ $tk }}">{{ $tSisa }}</div>@endif
                    </div>
                </div>
                @if ($bayar || $pengingat($x))
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        @if ($bayar && $bayar[0] === 'nota')
                            <button type="button" wire:click.stop="terimaBayar({{ $x->id }})" class="{{ $tombolBayar }} {{ $bayarBiasa }} flex-1 justify-center">{!! $ikonDompet !!}Terima bayar</button>
                        @elseif ($bayar)
                            <a href="{{ $bayar[1] }}" onclick="event.stopPropagation()" class="{{ $tombolBayar }} {{ $bayarBiasa }} flex-1 justify-center">{!! $ikonDompet !!}Terima bayar</a>
                        @endif
                        @if ($pengingat($x))
                            <a href="{{ route('staf.keuangan.pengingat') }}" onclick="event.stopPropagation()" class="wt-sentuh text-xs font-semibold text-status-dirty hover:underline">Kirim pengingat</a>
                        @endif
                    </div>
                @endif
            </li>
        @empty
            <li class="rounded-xl border border-cream-300 bg-white px-4 py-12 text-center text-sm text-ink-500">Tidak ada nota yang cocok.</li>
        @endforelse
    </ul>

    {{-- Paginasi: ringkasan, jumlah per halaman, dan tombol halaman --}}
    @if ($daftar->total() > 0)
        <div class="mt-4 flex flex-wrap items-center justify-between gap-3" data-paginasi-nota>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-[12px] sm:text-[13px] text-ink-500">
                <span>Menampilkan {{ $daftar->firstItem() }}–{{ $daftar->lastItem() }} dari {{ $daftar->total() }} {{ $satuan }}</span>
                <label class="flex items-center gap-2">
                    Per halaman
                    <select wire:model.live="perHalaman" class="wt-input h-8 w-[72px] py-0 text-[13px]" aria-label="Jumlah nota per halaman">
                        @foreach (LayarNota::PER_HALAMAN as $j)<option value="{{ $j }}">{{ $j }}</option>@endforeach
                    </select>
                </label>
            </div>
            {{ $daftar->links('partials.halaman', ['tanpaRingkas' => true]) }}
        </div>
    @endif

    {{-- Detail nota --}}
    @if ($n)
        @php [$l, $w] = $lencana($n); @endphp
        <div class="wt-modal fixed inset-0 z-[340] flex items-center justify-center p-4" x-on:keydown.escape.window="$wire.close()">
            <div wire:click="close" class="absolute inset-0 bg-[rgba(62,42,28,.44)]"></div>
            <div role="dialog" aria-modal="true" aria-labelledby="nota-judul" class="wt-dialog relative flex max-h-[94dvh] w-[780px] max-w-full animate-wt-fade flex-col overflow-hidden rounded-md border border-cream-300 bg-cream-50 shadow-wt-lg">
                <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-6 py-4">
                    <div class="min-w-0 flex-1">
                        <div id="nota-judul" class="flex flex-wrap items-center gap-2 font-display text-[17px] font-extrabold tracking-[.02em]">
                            {{ $n->invoice_number }} <span class="wt-lencana {{ $w }} font-sans text-[11px]">{{ $l }}</span>
                        </div>
                        <div class="mt-0.5 truncate text-[12px] sm:text-[13px] text-ink-500">
                            {{ $n->jenis() }} · {{ $n->institution?->name ? $n->institution->name.' · ' : '' }}{{ $n->customer?->full_name }}{{ $n->customer?->phone ? ' · '.$n->customer->phone : '' }}
                        </div>
                    </div>
                    <button type="button" wire:click="close" class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 flex-none items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200" aria-label="Tutup">
                        <x-staf.ikon nama="tutup" ukuran="16" />
                    </button>
                </div>

                <div class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-6 py-5">
                    @if ($menungguTerbit)
                        <p class="m-0 rounded border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.10)] px-4 py-2.5 text-[13px] text-[#8A5E10]" data-menunggu-terbit>
                            Nota ini belum dikirim ke {{ $n->institution?->name }}. Periksa isinya, lalu tekan Terbitkan dan kirim.
                            Jatuh tempo {{ TagihanBulananService::hariJatuhTempo($n->institution) }} hari setelah diterbitkan.
                        </p>
                    @endif
                    @if ($suratTagihan)
                        @include('livewire.staf.keuangan.partials.surat-tagihan', ['t' => $n, 'jenis' => 'nota'])
                    @endif
                    @if ($penghalang && $n->status !== 'cancelled')
                        <p class="m-0 rounded bg-cream-200 px-4 py-2.5 text-[12px] sm:text-[13px] text-ink-500" data-penghalang>{{ $penghalang }}</p>
                    @endif

                    {{-- Sumber --}}
                    <dl class="m-0 grid gap-x-6 gap-y-2 text-[13px] sm:grid-cols-3">
                        <div><dt class="text-[11px] text-ink-500">Terbit</dt><dd class="m-0">{{ $n->issue_date?->translatedFormat('j M Y') ?? '—' }}</dd></div>
                        <div><dt class="text-[11px] text-ink-500">Termin</dt><dd class="m-0">{{ $n->payment_term === 'credit' ? 'Kredit' : 'Langsung' }}{{ $n->due_date ? ', jatuh tempo '.$n->due_date->translatedFormat('j M Y') : '' }}</dd></div>
                        <div><dt class="text-[11px] text-ink-500">Sumber</dt><dd class="m-0">
                            @if ($n->reservation)
                                <a href="{{ route('staf.reservasi', ['cari' => $n->reservation->reservation_code]) }}" class="font-semibold text-clay-600">Reservasi {{ $n->reservation->reservation_code }}</a>
                            @elseif ($n->hallBooking)
                                <a href="{{ route('staf.aula-pemesanan') }}" class="font-semibold text-clay-600">Sewa aula {{ $n->hallBooking->booking_code }}</a>
                            @elseif ($n->serviceOrders->isNotEmpty())
                                Pesanan {{ $n->serviceOrders->pluck('order_code')->join(', ') }}
                            @else
                                —
                            @endif
                        </dd></div>
                    </dl>

                    {{-- Baris nota --}}
                    <div class="overflow-hidden rounded border border-cream-300">
                        <table class="w-full border-collapse text-[13px]">
                            <thead><tr><th class="wt-th">Uraian</th><th class="wt-th text-right">Jumlah</th><th class="wt-th text-right">Harga</th><th class="wt-th text-right">Subtotal</th>@if ($bolehUbah && ! $penghalang)<th class="wt-th"></th>@endif</tr></thead>
                            <tbody>
                                @foreach ($n->items as $i)
                                    <tr wire:key="baris-{{ $i->id }}" @class(['bg-[rgba(232,172,69,.10)]' => $barisId === $i->id])>
                                        <td class="wt-td"><div>{{ $i->description }}</div><div class="text-[11px] text-ink-500">{{ InvoiceItem::JENIS[$i->item_type] ?? $i->item_type }}{{ $i->service_date ? ' · '.$i->service_date->translatedFormat('j M') : '' }}</div></td>
                                        <td class="wt-td text-right tabular-nums">{{ rtrim(rtrim(number_format((float) $i->quantity, 2, ',', '.'), '0'), ',') }}</td>
                                        <td class="wt-td text-right tabular-nums">{{ $rp($i->unit_price) }}</td>
                                        <td class="wt-td text-right tabular-nums">
                                            {{ $rp($i->subtotal) }}
                                            @if ((float) $i->discount_amount > 0)<div class="text-[11px] text-status-available">potongan {{ $rp($i->discount_amount) }}</div>@endif
                                        </td>
                                        @if ($bolehUbah && ! $penghalang)
                                            <td class="wt-td whitespace-nowrap text-right">
                                                <button type="button" wire:click="mulai('koreksi', {{ $i->id }})" class="border-0 bg-transparent p-0 text-[12px] font-semibold text-clay-600 hover:underline">Koreksi</button>
                                                @if ($i->item_type !== 'room')
                                                    <button type="button" wire:click="mulai('hapus', {{ $i->id }})" class="ml-2 border-0 bg-transparent p-0 text-[12px] font-semibold text-status-dirty hover:underline">Hapus</button>
                                                @endif
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <dl class="m-0 grid gap-1.5 border-t border-cream-300 bg-cream-100 px-4 py-3 text-[13px]">
                            <div class="flex justify-between"><dt class="text-ink-500">Subtotal</dt><dd class="m-0 tabular-nums">{{ $rp($n->subtotal) }}</dd></div>
                            @if ((float) $n->discount_amount > 0)
                                <div class="flex justify-between"><dt class="text-ink-500">Diskon nota{{ $n->discount_type === 'percent' ? ' '.rtrim(rtrim(number_format((float) $n->discount_value, 2, ',', ''), '0'), ',').'%' : '' }}</dt><dd class="m-0 tabular-nums">−{{ $rp($n->discount_amount) }}</dd></div>
                            @endif
                            <div class="flex justify-between font-semibold"><dt>Total</dt><dd class="m-0 tabular-nums" data-total>{{ $rp($n->total_amount) }}</dd></div>
                            <div class="flex justify-between"><dt class="text-ink-500">Terbayar</dt><dd class="m-0 tabular-nums">{{ $rp($n->paid_amount) }}</dd></div>
                            @if ($lebih > 0)
                                <div class="flex justify-between border-t border-cream-300 pt-1.5 font-semibold text-[#8A5E10]" data-lebih><dt>Lebih bayar</dt><dd class="m-0 tabular-nums">{{ $rp($lebih) }}</dd></div>
                            @elseif ($n->status !== 'cancelled')
                                <div class="flex justify-between border-t border-cream-300 pt-1.5"><dt class="font-semibold">Sisa</dt><dd class="m-0 font-display text-[16px] font-extrabold tabular-nums" data-sisa>{{ $rp($sisa) }}</dd></div>
                            @endif
                        </dl>
                    </div>
                    @if ($refundTertunda)
                        <p class="m-0 -mt-2 text-[12px] text-[#8A5E10]">{{ $rp($refundTertunda->amount) }} menunggu dikembalikan ke tamu ({{ $refundTertunda->payment_code }}).</p>
                    @endif

                    {{-- Pesanan yang digabung --}}
                    @if ($n->invoice_type === 'stay' && $n->serviceOrders->isNotEmpty())
                        <div>
                            <div class="wt-field-label mb-1.5">Pesanan yang digabung ke nota ini</div>
                            <ul class="m-0 flex list-none flex-col gap-1 p-0 text-[13px]">
                                @foreach ($n->serviceOrders as $o)
                                    <li class="flex justify-between gap-3">
                                        <span>{{ $o->order_code }} · {{ $o->jenisLayanan() === 'laundry' ? 'Laundry' : 'Makanan' }}{{ $o->status === 'cancelled' ? ' (dibatalkan)' : '' }}</span>
                                        <span class="tabular-nums">{{ $rp($o->items->sum('subtotal')) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Pembayaran --}}
                    <div>
                        <div class="wt-field-label mb-1.5">Pembayaran</div>
                        @if ($n->payments->isEmpty())
                            <p class="m-0 text-[12px] sm:text-[13px] text-ink-500">Belum ada pembayaran.</p>
                        @else
                            <ul class="m-0 flex list-none flex-col divide-y divide-cream-300 rounded border border-cream-300 p-0 text-[13px]">
                                @foreach ($n->payments as $p)
                                    <li class="flex flex-wrap items-baseline justify-between gap-x-3 px-3 py-2">
                                        <span class="min-w-0">
                                            <span class="font-semibold tabular-nums">{{ $p->payment_code }}</span>
                                            · {{ $p->transaction_type === 'refund' ? 'Pengembalian' : (Payment::TUJUAN[$p->payment_purpose] ?? $p->payment_purpose) }}
                                            · {{ $p->labelMetode() }}
                                            @if ($p->midtrans_order_id)<span class="text-[11px] text-ink-500">· {{ $p->midtrans_order_id }}</span>@endif
                                            @if ($p->transaction_type === 'refund' && $p->status === 'pending')
                                                <span class="wt-lencana ml-1 bg-[rgba(232,172,69,.18)] text-[#8A5E10]">Menunggu dikembalikan</span>
                                            @elseif ($p->status !== 'success')
                                                <span class="wt-lencana wt-lencana-netral ml-1">{{ $p->labelStatus() }}</span>
                                            @endif
                                            <div class="text-[11px] text-ink-500">{{ ($p->paid_at ?? $p->created_at)?->translatedFormat('j M Y H.i') }}{{ $p->receivedBy ? ' · '.$p->receivedBy->name : '' }}{{ $p->note ? ' · '.$p->note : '' }}</div>
                                        </span>
                                        <span @class(['tabular-nums font-semibold', 'text-status-dirty' => $p->transaction_type === 'refund', 'line-through text-ink-500' => ! in_array($p->status, ['success', 'pending'], true)])>{{ $p->transaction_type === 'refund' ? '−' : '' }}{{ $rp($p->amount) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    @if ($n->note)
                        <p class="m-0 whitespace-pre-line text-[12px] text-ink-500"><span class="font-semibold">Catatan:</span> {{ $n->note }}</p>
                    @endif

                    {{-- Formulir aksi --}}
                    @if ($qris)
                        @include('livewire.staf.partials.qris-meja')
                    @elseif ($aksi !== '')
                        <div class="rounded border border-cream-300 bg-cream-100 p-4">
                            @if ($aksi === 'bayar')
                                {{-- Form bersama pencatatan pembayaran di meja (IsianBayar) --}}
                                @include('livewire.staf.partials.isian-bayar', [
                                    'sisa' => $sisa, 'total' => (float) $n->total_amount, 'dibayar' => (float) $n->paid_amount,
                                    'metodeBoleh' => $metodeBayar, 'tombol' => 'Catat pembayaran', 'batal' => 'tutupAksi',
                                ])
                            @elseif ($aksi === 'diskon')
                                <form wire:submit="simpanDiskon" class="grid gap-3 sm:grid-cols-[140px_1fr] sm:items-end" novalidate>
                                    <x-staf.isian nama="diskonJenis" label="Bentuk" wajib>
                                        <select wire:model="diskonJenis" aria-required="true" class="wt-input"><option value="percent">Persen</option><option value="amount">Nominal</option></select>
                                    </x-staf.isian>
                                    <x-staf.isian nama="diskonNilai" label="Nilai" wajib>
                                        <input type="text" wire:model="diskonNilai" inputmode="decimal" placeholder="Contoh: 10 atau 50000" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('diskonNilai')])>
                                    </x-staf.isian>
                                    <x-staf.isian nama="alasan" label="Alasan" wajib class="sm:col-span-2">
                                        <input type="text" wire:model="alasan" maxlength="150" placeholder="Contoh: tamu langganan, disetujui pemilik" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('alasan')])>
                                    </x-staf.isian>
                                    <div class="flex gap-2 sm:col-span-2">
                                        <button class="h-10 rounded border-0 bg-brown-800 px-4 text-xs font-bold text-cream-50 hover:bg-brown-900">Simpan diskon</button>
                                        <button type="button" wire:click="tutupAksi" class="wt-btn-sm h-10">Batal</button>
                                    </div>
                                </form>
                            @elseif ($aksi === 'koreksi')
                                <form wire:submit="simpanBaris" class="grid gap-3 sm:grid-cols-2 sm:items-end" novalidate>
                                    <x-staf.isian nama="barisJumlah" label="Jumlah" wajib><input type="text" wire:model="barisJumlah" inputmode="decimal" aria-required="true" @class(['wt-input tabular-nums', 'is-invalid' => $errors->has('barisJumlah')])></x-staf.isian>
                                    <x-staf.isian nama="barisHarga" label="Harga satuan" wajib><input type="text" wire:model="barisHarga" inputmode="numeric" aria-required="true" @class(['wt-input tabular-nums', 'is-invalid' => $errors->has('barisHarga')])></x-staf.isian>
                                    <x-staf.isian nama="alasan" label="Alasan koreksi" wajib class="sm:col-span-2">
                                        <input type="text" wire:model="alasan" maxlength="150" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('alasan')])>
                                    </x-staf.isian>
                                    <div class="flex gap-2 sm:col-span-2">
                                        <button class="h-10 rounded border-0 bg-brown-800 px-4 text-xs font-bold text-cream-50 hover:bg-brown-900">Simpan koreksi</button>
                                        <button type="button" wire:click="tutupAksi" class="wt-btn-sm h-10">Batal</button>
                                    </div>
                                </form>
                            @elseif ($aksi === 'hapus' || $aksi === 'batal')
                                <form wire:submit="{{ $aksi === 'hapus' ? 'hapusBaris' : 'batalkanNota' }}" class="flex flex-col gap-3" novalidate>
                                    <p class="m-0 text-[13px]">{{ $aksi === 'hapus' ? 'Baris ini dihapus dari nota. Bila baris itu pesanan, pesanannya ikut dibatalkan.' : 'Nota ini dibatalkan dan tidak bisa dibayar lagi.' }}</p>
                                    <x-staf.isian nama="alasan" label="Alasan" wajib>
                                        <input type="text" wire:model="alasan" maxlength="150" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('alasan')])>
                                    </x-staf.isian>
                                    <div class="flex gap-2">
                                        <button class="h-10 rounded border-0 bg-status-dirty px-4 text-xs font-bold text-cream-50">{{ $aksi === 'hapus' ? 'Hapus baris' : 'Batalkan nota' }}</button>
                                        <button type="button" wire:click="tutupAksi" class="wt-btn-sm h-10">Tidak</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @endif
                    @foreach (['nota', 'diskon', 'baris', 'batal'] as $kunci)
                        @error($kunci)<p class="m-0 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                    @endforeach
                    @if ($aksi !== 'bayar')
                        @error('jumlah')<p class="m-0 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                    @endif
                </div>

                <div class="flex flex-none flex-wrap gap-2 border-t border-cream-300 px-6 py-4">
                    @if ($bolehCatatNota($n) && ! $penghalangBayar && $sisa > 0 && ! $qris)
                        <button type="button" wire:click="mulai('bayar')" class="h-10 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600">Catat pembayaran</button>
                        @if ($midtransSiap)
                            <button type="button" wire:click="mulaiQris" class="wt-btn-sm h-10">QRIS (Midtrans)</button>
                        @endif
                    @endif
                    @if ($menungguTerbit && $bolehPiutang)
                        <button type="button" wire:click="terbitkanNota" wire:loading.attr="disabled" wire:target="terbitkanNota" data-terbitkan-nota
                            class="h-10 rounded border-0 bg-brown-800 px-4 font-display text-xs font-bold text-cream-50 hover:bg-brown-900">Terbitkan dan kirim</button>
                    @endif
                    <a href="{{ $urlPdf }}" target="_blank" rel="noopener" class="wt-btn-sm h-10 hover:no-underline">Unduh PDF</a>
                    @if ($bolehCatatNota($n) && $n->status !== 'cancelled' && ! $menungguTerbit)
                        <button type="button" wire:click="kirimUlang" wire:loading.attr="disabled" wire:target="kirimUlang" class="wt-btn-sm h-10">Kirim ulang ke tamu</button>
                    @endif
                    @if ($bolehUbah && ! $penghalang)
                        @if ($n->status !== 'paid')
                            <button type="button" wire:click="mulai('diskon')" class="wt-btn-sm h-10">Diskon nota</button>
                        @endif
                        <button type="button" wire:click="mulai('batal')" class="wt-btn-sm ml-auto h-10 !text-status-dirty">Batalkan nota</button>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
