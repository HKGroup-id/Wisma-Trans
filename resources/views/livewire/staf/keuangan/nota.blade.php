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
    // Tab garis (sm ke atas): "Lewat jatuh tempo" berangka merah saat tidak aktif
    $tabNota = collect(LayarNota::TAB)->map(fn ($l, $k) => ['kunci' => $k, 'label' => $l, 'jumlah' => $jumlahTab[$k], 'penting' => $k === 'lewat', 'aksi' => "pilihTab('{$k}')"])->values()->all();
    $satuan = ['belum' => 'nota belum lunas', 'lewat' => 'nota lewat jatuh tempo', 'lunas' => 'nota lunas', 'batal' => 'nota dibatalkan', 'semua' => 'nota'][$tab] ?? 'nota';
    $kepalaUrut = function (string $kolom) use ($urut, $arah) {
        $aktifUrut = $urut === $kolom;

        return [$aktifUrut ? ($arah === 'asc' ? 'ascending' : 'descending') : 'none', $aktifUrut ? ($arah === 'asc' ? 'M12 19V5M6 11l6-6 6 6' : 'M12 5v14M6 13l6 6 6-6') : 'M8 9l4-4 4 4M8 15l4 4 4-4'];
    };
    // Garis warna status 4px di kiri baris HP (warna sama dengan lencana status)
    $garisStatus = fn ($x) => match (true) {
        $x->status === 'cancelled' => 'bg-[#B5A794]',
        $x->status === 'paid' => 'bg-status-available',
        $x->status === 'open' => 'bg-[#9B8B78]',
        ($t = $tanggalTempo($x)) && $t->lt(today()) => 'bg-status-dirty',
        $x->status === 'partially_paid' => 'bg-[#E8AC45]',
        default => 'bg-[#6C95C4]',
    };
    $ikonLonceng = '<svg class="flex-none" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>';
    $ikonChevron = '<svg class="flex-none" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>';
    $ikonDompetDetail = str_replace('class="hidden flex-none 2xl:block"', 'class="flex-none"', $ikonDompet);
@endphp

{{-- Setelah membuka/menutup nota (nota-gulir-atas), halaman digulir ke atas --}}
<div x-data x-on:nota-gulir-atas.window="window.scrollTo({ top: 0 })">
    @if ($n)
        {{-- Detail nota: tampil penuh menggantikan daftar (?lihat=ID). Laptop: isi kiri, kartu Sisa kanan (sticky).
             HP: kepala, kartu Sisa, isi, tombol, lalu bilah bawah tetap; saat Terima bayar berganti menjadi langkah bayar. --}}
        @php
            [$l, $w] = $lencana($n);
            [$jl, $jw] = $jenisNota($n);
            [$tt, $tSisa, $tk, $tKet] = $tempo($n);
            $sedangBayar = $aksi === 'bayar';
            $bisaBayar = $bolehCatatNota($n) && ! $penghalangBayar && $sisa > 0 && ! $qris;
            $ingatkan = $pengingat($n);
            $bilahBawah = $bisaBayar && ! $sedangBayar;
            $koreksi = $bolehUbah && ! $penghalang;
            $siapa = collect([$n->institution?->name, $n->customer?->full_name, $n->customer?->phone])->filter()->join(' · ');
            $namaPelanggan = $n->institution?->name ?? $n->customer?->full_name ?? '—';
            $jumlahBaris = $n->items->count();
            $bukaSemua = $barisId !== null && ($k = $n->items->search(fn ($i) => $i->id === $barisId)) !== false && $k >= 4;
            $teksTempo = $tt === '—' ? null : 'Jatuh tempo '.(str_starts_with($tt, 'Saat') ? lcfirst($tt) : $tt).($tSisa ? ' · '.$tSisa : '');
            $nadaTempo = match (true) {
                $tSisa !== null && str_starts_with($tSisa, 'lewat') => 'border-[rgba(212,81,74,.28)] bg-[rgba(212,81,74,.08)] text-status-dirty',
                $tSisa === 'hari ini' => 'border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.10)] text-[#8A5E10]',
                default => 'border-cream-300 bg-cream-100 text-ink-900',
            };
            $kartuDetail = 'wt-card rounded-[20px] p-4 lg:p-5';
            $judulKecil = 'm-0 font-display text-[12.5px] font-bold uppercase tracking-[.08em] text-ink-500 lg:text-[13px]';
            $tombolGaris = 'inline-flex h-10 items-center justify-center gap-1.5 whitespace-nowrap rounded-[10px] border border-cream-300 bg-white px-3.5 text-[13px] font-semibold text-brown-800 hover:border-brown-800 hover:text-brown-800 hover:no-underline disabled:opacity-70';
            $tombolBatal = 'inline-flex h-10 items-center justify-center gap-1.5 whitespace-nowrap rounded-[10px] border border-[rgba(212,81,74,.35)] bg-white px-3.5 text-[13px] font-semibold text-status-dirty hover:border-status-dirty hover:bg-[rgba(212,81,74,.06)]';
            $tautanKoreksi = 'wt-sentuh border-0 bg-transparent p-0 text-[12px] font-semibold text-clay-600 hover:underline';
            $tautanHapus = 'wt-sentuh border-0 bg-transparent p-0 text-[12px] font-semibold text-status-dirty hover:underline';
            $panelAksi = 'scroll-mt-20 rounded-[16px] border border-cream-300 bg-cream-100 p-4';
            $jumlahItem = fn ($i) => rtrim(rtrim(number_format((float) $i->quantity, 2, ',', '.'), '0'), ',');
        @endphp
        @php ob_start(); @endphp
            {{-- Tombol nota (laptop di kepala, HP di bawah halaman); syarat sama dengan kaki modal sebelumnya --}}
            <a href="{{ $urlPdf }}" target="_blank" rel="noopener" class="{{ $tombolGaris }}" data-unduh-pdf>Unduh PDF</a>
            @if ($bolehCatatNota($n) && $n->status !== 'cancelled' && ! $menungguTerbit)
                <button type="button" wire:click="kirimUlang" wire:loading.attr="disabled" wire:target="kirimUlang" class="{{ $tombolGaris }}" data-kirim-ulang>Kirim ulang ke tamu</button>
            @endif
            @if ($koreksi)
                @if ($n->status !== 'paid')
                    <button type="button" wire:click="mulai('diskon')" class="{{ $tombolGaris }}" data-mulai-diskon>Diskon nota</button>
                @endif
                <button type="button" wire:click="mulai('batal')" class="{{ $tombolBatal }}" data-mulai-batal>Batalkan nota</button>
            @endif
        @php $tombolNota = trim(ob_get_clean()); @endphp

        <div @class(['pb-24 lg:pb-0' => $bilahBawah || $sedangBayar]) data-detail-nota="{{ $n->id }}">
            {{-- Kepala (HP: disembunyikan selama langkah Terima bayar) --}}
            <div @class(['mb-4', 'max-lg:hidden' => $sedangBayar])>
                <div class="flex items-center justify-between gap-3">
                    <button type="button" wire:click="close" class="wt-sentuh inline-flex items-center gap-1 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline" data-kembali-daftar>‹ Daftar nota</button>
                    <x-staf.pantau :jalan="$pantauJalan" class="text-[12px] text-ink-500" />
                </div>
                <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="nota-judul" class="m-0 flex flex-wrap items-center gap-2 font-display text-[24px] font-extrabold normal-case leading-tight tracking-[.02em] text-ink-900 max-lg:text-[19px]">
                            <span class="tabular-nums">{{ $n->invoice_number }}</span>
                            <span class="wt-lencana {{ $w }} font-sans text-[11px] tracking-normal">{{ $l }}</span>
                        </h2>
                        <div class="mt-1.5 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-ink-500">
                            <span class="inline-flex flex-none rounded px-1.5 py-0.5 text-[11px] font-medium leading-none {{ $jw }}">{{ $jl }}</span>
                            @if ($siapa !== '')<span class="min-w-0 wrap-break-word">{{ $siapa }}</span>@endif
                        </div>
                    </div>
                    @if ($tombolNota !== '')
                        <div class="hidden flex-wrap items-center justify-end gap-2 lg:flex" data-tombol-nota="kepala">{!! $tombolNota !!}</div>
                    @endif
                </div>
            </div>

            {{-- Galat koreksi/pembayaran di luar isian --}}
            @php $galat = collect(['nota', 'diskon', 'baris', 'batal', ...($sedangBayar ? [] : ['jumlah'])])->map(fn ($k) => $errors->first($k))->filter(); @endphp
            @if ($galat->isNotEmpty())
                <div class="mb-4 flex flex-col gap-2">
                    @foreach ($galat as $pesan)
                        <p class="m-0 rounded-xl bg-[rgba(212,81,74,.08)] px-3.5 py-2.5 text-[13px] text-status-dirty" role="alert" data-error>{{ $pesan }}</p>
                    @endforeach
                </div>
            @endif

            {{-- Batalkan nota: di bawah kepala --}}
            @if ($aksi === 'batal')
                <div class="{{ $panelAksi }} mb-4" x-init="$el.scrollIntoView({ block: 'nearest', behavior: 'smooth' })" data-aksi-nota="batal">
                    <form wire:submit="batalkanNota" class="flex flex-col gap-3" novalidate>
                        <p class="m-0 text-[13px]">Nota ini dibatalkan dan tidak bisa dibayar lagi.</p>
                        <x-staf.isian nama="alasan" label="Alasan" wajib>
                            <input type="text" wire:model="alasan" maxlength="150" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('alasan')])>
                        </x-staf.isian>
                        <div class="flex gap-2">
                            <button class="h-10 rounded-[10px] border-0 bg-status-dirty px-4 text-xs font-bold text-cream-50">Batalkan nota</button>
                            <button type="button" wire:click="tutupAksi" class="wt-btn-sm h-10">Tidak</button>
                        </div>
                    </form>
                </div>
            @endif

            <div class="flex flex-col gap-4 lg:grid lg:grid-cols-[minmax(0,1fr)_400px] lg:items-start lg:gap-[18px]">
                {{-- Kartu Sisa (kanan di laptop, di bawah kepala di HP) --}}
                <aside class="flex min-w-0 flex-col gap-3 lg:sticky lg:top-20 lg:col-start-2 lg:row-start-1" data-kartu-sisa>
                    @if ($sedangBayar)
                        {{-- Langkah Terima bayar di HP: kembali ke detail dan ringkasan sisa --}}
                        <div class="flex flex-col gap-3 lg:hidden">
                            <button type="button" wire:click="tutupAksi" class="wt-sentuh inline-flex items-center gap-1 self-start border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline" data-kembali-detail>‹ {{ $n->invoice_number }}</button>
                            <div class="{{ $kartuDetail }}">
                                <div class="truncate text-[12px] text-ink-500">Sisa · {{ $namaPelanggan }}</div>
                                <div class="mt-1 font-display text-[26px] font-extrabold leading-none tabular-nums text-ink-900">{{ $rp($sisa) }}</div>
                                <div class="mt-1.5 text-[12px] tabular-nums text-ink-500">Total {{ $rp($n->total_amount) }} · dibayar {{ $rp($n->paid_amount) }}</div>
                            </div>
                        </div>
                    @endif
                    <div @class([$kartuDetail => ! $sedangBayar, 'lg:rounded-[20px] lg:border lg:border-cream-300 lg:bg-cream-50 lg:p-5' => $sedangBayar])>
                        <div @class(['max-lg:hidden' => $sedangBayar])>
                            <div class="text-[12px] text-ink-500">Sisa yang harus dibayar</div>
                            <div class="mt-1.5 font-display text-[28px] font-extrabold leading-none tabular-nums text-ink-900 max-lg:text-[26px]" data-sisa>{{ $n->status === 'cancelled' ? '—' : $rp($sisa) }}</div>
                            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-cream-200" title="{{ $persen($n) }}% terbayar" data-bilah-terbayar>
                                <span class="block h-full rounded-full bg-status-available" style="width: {{ $persen($n) }}%"></span>
                            </div>
                            <dl class="m-0 mt-3 flex flex-col gap-1.5 text-[13px]">
                                <div class="flex justify-between gap-3"><dt class="text-ink-500">Total tagihan</dt><dd class="m-0 tabular-nums">{{ $rp($n->total_amount) }}</dd></div>
                                <div class="flex justify-between gap-3"><dt class="text-ink-500">Sudah dibayar</dt><dd class="m-0 tabular-nums">{{ $rp($n->paid_amount) }}</dd></div>
                                @if ($lebih > 0)
                                    <div class="flex justify-between gap-3 border-t border-cream-300 pt-1.5 font-semibold text-[#8A5E10]" data-lebih><dt>Lebih bayar</dt><dd class="m-0 tabular-nums">{{ $rp($lebih) }}</dd></div>
                                @endif
                            </dl>
                            @if ($refundTertunda)
                                <p class="m-0 mt-2 text-[12px] text-[#8A5E10]">{{ $rp($refundTertunda->amount) }} menunggu dikembalikan ke tamu ({{ $refundTertunda->payment_code }}).</p>
                            @endif
                            @if ($teksTempo)
                                <div class="mt-3 flex items-center gap-2 rounded-xl border px-3 py-2.5 text-[13px] font-semibold {{ $nadaTempo }}" @if ($tKet) title="{{ $tKet }}" @endif data-tempo-nota>
                                    <svg class="flex-none" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                                    <span class="min-w-0">{{ $teksTempo }}</span>
                                </div>
                            @endif
                            @if ($menungguTerbit)
                                <p class="m-0 mt-3 rounded-xl border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.10)] px-3.5 py-2.5 text-[13px] text-[#8A5E10]" data-menunggu-terbit>
                                    Nota ini belum dikirim ke {{ $n->institution?->name }}. Periksa isinya, lalu tekan Terbitkan dan kirim.
                                    Jatuh tempo {{ TagihanBulananService::hariJatuhTempo($n->institution) }} hari setelah diterbitkan.
                                </p>
                            @endif
                            @if ($penghalang && $n->status !== 'cancelled')
                                <p class="m-0 mt-3 rounded-xl bg-cream-200 px-3.5 py-2.5 text-[12px] text-ink-500 sm:text-[13px]" data-penghalang>{{ $penghalang }}</p>
                            @endif
                            @if ($suratTagihan)
                                <div class="mt-3">@include('livewire.staf.keuangan.partials.surat-tagihan', ['t' => $n, 'jenis' => 'nota'])</div>
                            @endif
                            @if ($qris)
                                <div class="mt-4 border-t border-cream-300 pt-4">@include('livewire.staf.partials.qris-meja')</div>
                            @endif
                            @if (! $sedangBayar && ($bisaBayar || $ingatkan || ($menungguTerbit && $bolehPiutang)))
                                <div class="mt-4 flex flex-col gap-2">
                                    @if ($bisaBayar)
                                        <button type="button" wire:click="mulai('bayar')" class="flex h-[42px] w-full items-center justify-center gap-2 rounded-[12px] border-0 bg-clay-500 px-4 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 max-lg:hidden" data-mulai-bayar>{!! $ikonDompetDetail !!}Terima bayar</button>
                                        @if ($midtransSiap)
                                            <button type="button" wire:click="mulaiQris" class="{{ $tombolGaris }} w-full">QRIS (Midtrans)</button>
                                        @endif
                                    @endif
                                    @if ($ingatkan)
                                        <a href="{{ route('staf.keuangan.pengingat') }}" @class([$tombolGaris, 'w-full', 'max-lg:hidden' => $bilahBawah]) data-kirim-pengingat><span class="text-status-dirty">{!! $ikonLonceng !!}</span>Kirim pengingat</a>
                                    @endif
                                    @if ($menungguTerbit && $bolehPiutang)
                                        <button type="button" wire:click="terbitkanNota" wire:loading.attr="disabled" wire:target="terbitkanNota" data-terbitkan-nota
                                            class="h-10 w-full rounded-[10px] border-0 bg-brown-800 px-4 font-display text-xs font-bold text-cream-50 hover:bg-brown-900">Terbitkan dan kirim</button>
                                    @endif
                                </div>
                            @endif
                        </div>

                        @if ($sedangBayar)
                            {{-- Satu isian bayar: di kartu kanan (laptop) atau langkah tersendiri (HP, tombol di bilah bawah) --}}
                            <div class="lg:mt-4 lg:border-t lg:border-cream-300 lg:pt-4 max-lg:[&_[data-kembalian]]:bg-white" data-aksi-nota="bayar">
                                <h3 class="{{ $judulKecil }} mb-3">Terima bayar</h3>
                                @include('livewire.staf.partials.isian-bayar', [
                                    'sisa' => $sisa, 'total' => (float) $n->total_amount, 'dibayar' => (float) $n->paid_amount,
                                    'metodeBoleh' => $metodeBayar, 'tombol' => 'Catat pembayaran', 'batal' => 'tutupAksi',
                                    'ringkasan' => false, 'idForm' => 'isian-bayar-nota', 'kelasTombol' => 'max-lg:hidden', 'tataHp' => true,
                                ])
                            </div>
                        @endif
                    </div>
                </aside>

                {{-- Isi nota (kiri di laptop) --}}
                <div @class(['flex min-w-0 flex-col gap-4 lg:col-start-1 lg:row-start-1', 'max-lg:hidden' => $sedangBayar])>
                    {{-- Terbit · Termin · Sumber --}}
                    <dl class="{{ $kartuDetail }} m-0 grid gap-2.5 text-[13px] lg:grid-cols-3 lg:gap-6" data-sumber-nota>
                        <div class="flex items-baseline justify-between gap-3 lg:block"><dt class="text-[12px] text-ink-500">Terbit</dt><dd class="m-0 text-right font-semibold lg:mt-1 lg:text-left">{{ $n->issue_date?->translatedFormat('j M Y') ?? '—' }}</dd></div>
                        <div class="flex items-baseline justify-between gap-3 lg:block"><dt class="text-[12px] text-ink-500">Termin</dt><dd class="m-0 text-right font-semibold lg:mt-1 lg:text-left">{{ $n->payment_term === 'credit' ? 'Kredit' : 'Langsung' }}{{ $n->due_date ? ', jatuh tempo '.$n->due_date->translatedFormat('j M Y') : '' }}</dd></div>
                        <div class="flex items-baseline justify-between gap-3 lg:block"><dt class="text-[12px] text-ink-500">Sumber</dt><dd class="m-0 min-w-0 text-right font-semibold lg:mt-1 lg:text-left">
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

                    {{-- Uraian --}}
                    <section class="wt-card overflow-hidden rounded-[20px]" data-uraian-nota>
                        <h3 class="{{ $judulKecil }} px-4 pb-3 pt-4 lg:px-5">Uraian</h3>
                        <table class="hidden w-full border-collapse text-[13px] lg:table">
                            <thead><tr><th class="wt-th w-full">Uraian</th><th class="wt-th !px-2.5 text-right">Jumlah</th><th class="wt-th !px-2.5 text-right">Harga</th><th @class(['wt-th !pl-2.5 text-right', '!pr-2.5' => $koreksi])>Subtotal</th>@if ($koreksi)<th class="wt-th !pl-2"><span class="sr-only">Koreksi</span></th>@endif</tr></thead>
                            <tbody>
                                @foreach ($n->items as $i)
                                    <tr wire:key="baris-{{ $i->id }}" @class(['bg-[rgba(232,172,69,.10)]' => $barisId === $i->id])>
                                        <td class="wt-td"><div>{{ $i->description }}</div><div class="text-[11px] text-ink-500">{{ InvoiceItem::JENIS[$i->item_type] ?? $i->item_type }}{{ $i->service_date ? ' · '.$i->service_date->translatedFormat('j M') : '' }}</div></td>
                                        <td class="wt-td whitespace-nowrap !px-2.5 text-right tabular-nums">{{ $jumlahItem($i) }}</td>
                                        <td class="wt-td whitespace-nowrap !px-2.5 text-right tabular-nums">{{ $rp($i->unit_price) }}</td>
                                        <td @class(['wt-td whitespace-nowrap !pl-2.5 text-right tabular-nums', '!pr-2.5' => $koreksi])>
                                            {{ $rp($i->subtotal) }}
                                            @if ((float) $i->discount_amount > 0)<div class="text-[11px] text-status-available">potongan {{ $rp($i->discount_amount) }}</div>@endif
                                        </td>
                                        @if ($koreksi)
                                            <td class="wt-td whitespace-nowrap !pl-2 text-right">
                                                <div class="flex flex-col items-end gap-1">
                                                    <button type="button" wire:click="mulai('koreksi', {{ $i->id }})" class="{{ $tautanKoreksi }}">Koreksi</button>
                                                    @if ($i->item_type !== 'room')
                                                        <button type="button" wire:click="mulai('hapus', {{ $i->id }})" class="{{ $tautanHapus }}">Hapus</button>
                                                    @endif
                                                </div>
                                            </td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        {{-- HP: baris ringkas, 4 dulu lalu "Tampilkan n baris lainnya" (tanpa permintaan server) --}}
                        <ul class="m-0 list-none divide-y divide-cream-200 border-t border-cream-200 p-0 lg:hidden" x-data="{ semua: @js($bukaSemua) }" data-uraian-hp>
                            @foreach ($n->items as $k => $i)
                                <li wire:key="baris-hp-{{ $i->id }}" @if ($k >= 4) x-show="semua" x-cloak @endif @class(['px-4 py-3', 'bg-[rgba(232,172,69,.10)]' => $barisId === $i->id])>
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <div class="wrap-break-word text-[13.5px] text-ink-900">{{ $i->description }}</div>
                                            <div class="mt-0.5 text-[11.5px] tabular-nums text-ink-500">{{ InvoiceItem::JENIS[$i->item_type] ?? $i->item_type }} · {{ $jumlahItem($i) }} × {{ $rp($i->unit_price) }}</div>
                                        </div>
                                        <div class="flex-none text-right">
                                            <div class="text-[13.5px] font-semibold tabular-nums text-ink-900">{{ $rp($i->subtotal) }}</div>
                                            @if ((float) $i->discount_amount > 0)<div class="text-[11px] text-status-available">potongan {{ $rp($i->discount_amount) }}</div>@endif
                                        </div>
                                    </div>
                                    @if ($koreksi)
                                        <div class="-mb-2 flex gap-4 pointer-coarse:-mt-1">
                                            <button type="button" wire:click="mulai('koreksi', {{ $i->id }})" class="{{ $tautanKoreksi }}">Koreksi</button>
                                            @if ($i->item_type !== 'room')
                                                <button type="button" wire:click="mulai('hapus', {{ $i->id }})" class="{{ $tautanHapus }}">Hapus</button>
                                            @endif
                                        </div>
                                    @endif
                                </li>
                            @endforeach
                            @if ($jumlahBaris > 4)
                                <li x-show="! semua" @if ($bukaSemua) x-cloak @endif>
                                    <button type="button" @click="semua = true" class="flex min-h-11 w-full items-center justify-center border-0 bg-transparent px-4 text-[13px] font-semibold text-clay-600 hover:underline" data-tampilkan-baris>Tampilkan {{ $jumlahBaris - 4 }} baris lainnya</button>
                                </li>
                            @endif
                        </ul>
                        <dl class="m-0 grid gap-1.5 border-t border-cream-300 bg-cream-100 px-4 py-3 text-[13px] lg:px-5" data-kaki-uraian>
                            <div class="flex justify-between gap-3"><dt class="text-ink-500">Subtotal</dt><dd class="m-0 tabular-nums">{{ $rp($n->subtotal) }}</dd></div>
                            @if ((float) $n->discount_amount > 0)
                                <div class="flex justify-between gap-3"><dt class="text-ink-500">Diskon nota{{ $n->discount_type === 'percent' ? ' '.rtrim(rtrim(number_format((float) $n->discount_value, 2, ',', ''), '0'), ',').'%' : '' }}</dt><dd class="m-0 tabular-nums">−{{ $rp($n->discount_amount) }}</dd></div>
                            @endif
                            <div class="flex justify-between gap-3 font-semibold"><dt>Total</dt><dd class="m-0 tabular-nums" data-total>{{ $rp($n->total_amount) }}</dd></div>
                        </dl>
                    </section>

                    {{-- Diskon, koreksi, dan hapus baris: di bawah Uraian --}}
                    @if (in_array($aksi, ['diskon', 'koreksi', 'hapus'], true))
                        <div class="{{ $panelAksi }}" x-init="$el.scrollIntoView({ block: 'nearest', behavior: 'smooth' })" data-aksi-nota="{{ $aksi }}">
                            @if ($aksi === 'diskon')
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
                                        <button class="h-10 rounded-[10px] border-0 bg-brown-800 px-4 text-xs font-bold text-cream-50 hover:bg-brown-900">Simpan diskon</button>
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
                                        <button class="h-10 rounded-[10px] border-0 bg-brown-800 px-4 text-xs font-bold text-cream-50 hover:bg-brown-900">Simpan koreksi</button>
                                        <button type="button" wire:click="tutupAksi" class="wt-btn-sm h-10">Batal</button>
                                    </div>
                                </form>
                            @else
                                <form wire:submit="hapusBaris" class="flex flex-col gap-3" novalidate>
                                    <p class="m-0 text-[13px]">Baris ini dihapus dari nota. Bila baris itu pesanan, pesanannya ikut dibatalkan.</p>
                                    <x-staf.isian nama="alasan" label="Alasan" wajib>
                                        <input type="text" wire:model="alasan" maxlength="150" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('alasan')])>
                                    </x-staf.isian>
                                    <div class="flex gap-2">
                                        <button class="h-10 rounded-[10px] border-0 bg-status-dirty px-4 text-xs font-bold text-cream-50">Hapus baris</button>
                                        <button type="button" wire:click="tutupAksi" class="wt-btn-sm h-10">Tidak</button>
                                    </div>
                                </form>
                            @endif
                        </div>
                    @endif

                    {{-- Pesanan yang digabung --}}
                    @if ($n->invoice_type === 'stay' && $n->serviceOrders->isNotEmpty())
                        <section class="{{ $kartuDetail }}" data-pesanan-digabung>
                            <div class="mb-3 flex items-baseline justify-between gap-3">
                                <h3 class="{{ $judulKecil }}">Pesanan yang digabung</h3>
                                <span class="text-[12px] font-semibold tabular-nums text-ink-500">{{ $n->serviceOrders->count() }} pesanan</span>
                            </div>
                            <ul class="m-0 flex list-none flex-col gap-1.5 p-0 text-[13px]">
                                @foreach ($n->serviceOrders as $o)
                                    <li class="flex justify-between gap-3">
                                        <span class="min-w-0">{{ $o->order_code }} · {{ $o->jenisLayanan() === 'laundry' ? 'Laundry' : 'Makanan' }}{{ $o->status === 'cancelled' ? ' (dibatalkan)' : '' }}</span>
                                        <span class="flex-none tabular-nums">{{ $rp($o->items->sum('subtotal')) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endif

                    {{-- Pembayaran --}}
                    <section class="{{ $kartuDetail }}" data-pembayaran-nota>
                        <h3 class="{{ $judulKecil }} mb-3">Pembayaran</h3>
                        @if ($n->payments->isEmpty())
                            <p class="m-0 rounded-xl bg-cream-100 px-4 py-5 text-center text-[13px] text-ink-500">Belum ada pembayaran.</p>
                        @else
                            <ul class="m-0 flex list-none flex-col divide-y divide-cream-300 rounded-xl border border-cream-300 bg-white p-0 text-[13px]">
                                @foreach ($n->payments as $p)
                                    <li class="flex flex-wrap items-baseline justify-between gap-x-3 px-3.5 py-2.5">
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
                    </section>

                    @if ($n->note)
                        <section class="{{ $kartuDetail }}" data-catatan-nota>
                            <h3 class="{{ $judulKecil }} mb-2">Catatan nota</h3>
                            <p class="m-0 whitespace-pre-line text-[13px] text-ink-900">{{ $n->note }}</p>
                        </section>
                    @endif

                    @if ($tombolNota !== '')
                        <div class="grid grid-cols-2 gap-2 lg:hidden [&>*:only-child]:col-span-2" data-tombol-nota="bawah">{!! $tombolNota !!}</div>
                    @endif
                </div>
            </div>

            {{-- Bilah bawah HP: Terima bayar (+ pengingat), atau Catat pembayaran pada langkah bayar (mengirim isian yang sama) --}}
            @if ($bilahBawah)
                <div class="fixed inset-x-0 bottom-0 z-30 flex gap-2 border-t border-cream-300 bg-white px-3.5 pb-[max(12px,env(safe-area-inset-bottom))] pt-3 lg:hidden" data-bilah-bawah-nota>
                    <button type="button" wire:click="mulai('bayar')" class="flex h-[46px] min-w-0 flex-1 items-center justify-center gap-2 rounded-[12px] border-0 bg-clay-500 px-4 font-display text-[14px] font-bold text-cream-50 hover:bg-clay-600">{!! $ikonDompetDetail !!}Terima bayar</button>
                    @if ($ingatkan)
                        <a href="{{ route('staf.keuangan.pengingat') }}" title="Kirim pengingat" aria-label="Kirim pengingat" class="flex h-[46px] w-[46px] flex-none items-center justify-center rounded-[12px] border border-cream-300 bg-white text-status-dirty hover:border-status-dirty">{!! $ikonLonceng !!}</a>
                    @endif
                </div>
            @elseif ($sedangBayar)
                <div class="fixed inset-x-0 bottom-0 z-30 border-t border-cream-300 bg-white px-3.5 pb-[max(12px,env(safe-area-inset-bottom))] pt-3 lg:hidden" data-bilah-bawah-nota>
                    <button type="submit" form="isian-bayar-nota" wire:loading.attr="disabled" wire:target="bayar" class="flex h-[46px] w-full items-center justify-center rounded-[12px] border-0 bg-brown-800 px-4 text-[14px] font-semibold text-cream-50 hover:bg-brown-900 disabled:opacity-70">
                        <span wire:loading.remove wire:target="bayar">Catat pembayaran</span><span wire:loading wire:target="bayar">Menyimpan…</span>
                    </button>
                </div>
            @endif
        </div>
    @else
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

    {{-- Tab status (disimpan di ?status=, bawaan Belum lunas). sm ke atas: tab garis bersama; HP: tab lama, bisa digeser mendatar --}}
    <x-staf.tab-garis class="mb-3 max-sm:hidden" label="Status nota" :aktif="$tab" data-tab-nota
        :items="$tabNota" />
    <div class="mb-3 overflow-x-auto border-b border-cream-300 [scrollbar-width:none] sm:hidden" data-tab-nota>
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
            @if ($daftarInstansi->isNotEmpty())
                {{-- Instansi: kotak yang bisa diketik (disaring di peramban) --}}
                <x-staf.pilih-instansi model="instansi" semua label="Instansi" hapus="hapusSaringan('instansi')" class="col-span-2 lg:w-[230px]"
                    :instansi="$daftarInstansi->map(fn ($nama) => ['nama' => $nama])->all()" />
            @endif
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
                        <td class="whitespace-nowrap py-3 pl-2.5 pr-2 text-right align-middle">
                            <div class="flex items-center justify-end gap-2">
                                @if ($bayar && $bayar[0] === 'nota')
                                    <button type="button" wire:click.stop="terimaBayar({{ $x->id }})" class="{{ $tombolBayar }} {{ $dipilih ? $bayarDipilih : $bayarBiasa }}" data-terima-bayar>{!! $ikonDompet !!}Terima bayar</button>
                                @elseif ($bayar)
                                    <a href="{{ $bayar[1] }}" onclick="event.stopPropagation()" class="{{ $tombolBayar }} {{ $dipilih ? $bayarDipilih : $bayarBiasa }}" data-terima-bayar>{!! $ikonDompet !!}Terima bayar</a>
                                @endif
                                @if ($pengingat($x))
                                    <a href="{{ route('staf.keuangan.pengingat') }}" onclick="event.stopPropagation()" title="Kirim pengingat" aria-label="Kirim pengingat nota {{ $x->invoice_number }}"
                                       class="inline-flex h-8 w-8 flex-none items-center justify-center rounded-md border border-cream-300 bg-white text-status-dirty hover:border-status-dirty pointer-coarse:h-10 pointer-coarse:w-10" data-kirim-pengingat>{!! $ikonLonceng !!}</a>
                                @endif
                                <button type="button" wire:click.stop="open({{ $x->id }})" aria-label="Lihat nota {{ $x->invoice_number }}"
                                        class="inline-flex h-8 w-6 flex-none items-center justify-center border-0 bg-transparent p-0 text-ink-500 opacity-70 group-hover:text-ink-900 group-hover:opacity-100 pointer-coarse:h-10 pointer-coarse:w-10" data-lihat-nota>{!! $ikonChevron !!}</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-16 text-center text-sm text-ink-500">Tidak ada nota yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Daftar ringkas (di bawah 1024px): garis status di kiri, seluruh baris membuka detail; Terima bayar dan Kirim pengingat ada di detail --}}
    <ul class="m-0 flex list-none flex-col gap-2 p-0 lg:hidden" data-kartu-nota>
        @forelse ($daftar as $x)
            @php
                [$l] = $lencana($x);
                [$nama] = $pelanggan($x);
                [$tt, $tSisa, $tk, $tKet] = $tempo($x);
                $mendesak = $tSisa !== null && (str_starts_with($tSisa, 'lewat') || $tSisa === 'hari ini');
            @endphp
            <li wire:key="kartu-nota-{{ $x->id }}" wire:click="open({{ $x->id }})" role="button" tabindex="0" wire:keydown.enter="open({{ $x->id }})"
                aria-label="Lihat nota {{ $x->invoice_number }}, {{ $nama }}, {{ $l }}"
                @class(['relative flex min-w-0 cursor-pointer items-center gap-2 overflow-hidden rounded-xl border border-cream-300 bg-white py-3 pl-4 pr-2.5 shadow-wt-xs', 'opacity-60' => $x->status === 'cancelled'])>
                <span class="absolute inset-y-0 left-0 w-1 {{ $garisStatus($x) }}" aria-hidden="true"></span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="min-w-0 truncate text-[14px] font-semibold text-ink-900">{{ $nama }}</span>
                        <span class="flex-none text-[14px] font-semibold tabular-nums text-ink-900">{{ $x->status === 'cancelled' ? '—' : $rp($x->sisa()) }}</span>
                    </div>
                    <div class="mt-0.5 flex items-baseline justify-between gap-3">
                        <span class="min-w-0 truncate text-[11.5px] tabular-nums text-ink-500">{{ $x->invoice_number }}</span>
                        <span @class(['flex-none whitespace-nowrap text-[11.5px]', 'font-semibold text-status-dirty' => $mendesak, 'text-ink-500' => ! $mendesak]) @if ($tKet) title="{{ $tKet }}" @endif>{{ $tt }}</span>
                    </div>
                </div>
                <span class="text-ink-500 opacity-70">{!! $ikonChevron !!}</span>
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
    @endif
</div>
