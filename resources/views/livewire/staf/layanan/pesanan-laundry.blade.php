@php
    use App\Models\Payment;
    use App\Services\Layanan\LaundryService;
    use App\Support\InfoLaundry;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $galat = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    $tahap = [
        'pending' => ['Menunggu ditimbang', 'bg-[rgba(232,172,69,.18)] text-[#8A5E10]'],
        'in_progress' => ['Dicuci', 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]'],
        'ready' => ['Siap', 'bg-[rgba(92,158,103,.18)] text-status-available'],
        'delivered' => ['Diserahkan', 'bg-[rgba(155,139,120,.20)] text-[#6E604F]'],
        'cancelled' => ['Dibatalkan', 'bg-[rgba(212,81,74,.12)] text-status-dirty'],
    ];
    // Tahap: label, keterangan kartu ringkasan, warna aksen
    $ringkasan = collect([
        'pending' => ['Menunggu ditimbang', 'Timbang untuk menetapkan tagihan', '#D69A2E'],
        'in_progress' => ['Dicuci', 'Sedang dalam proses cuci', '#5B86B8'],
        'ready' => ['Siap diserahkan', 'Antar ke kamar atau serahkan', '#5C9E67'],
        'delivered' => ['Diserahkan hari ini', 'Selesai hari ini', '#9B8B78'],
    ]);
    $siapa = fn ($x) => $x->reservationRoom ? 'Kamar '.$x->reservationRoom->room?->room_number : 'Tamu luar';
    // Bayar sekarang yang sudah ditimbang tetapi belum lunas: belum dikerjakan (status tetap in_progress)
    $tahapLabel = fn ($x) => LaundryService::menungguBayar($x) ? ['Menunggu pembayaran', 'bg-[rgba(212,81,74,.12)] text-status-dirty'] : $tahap[$x->status];
    // Tamu menginap yang memesan di luar jam penerimaan: dijemput mulai jam buka
    $jemputNanti = fn ($x) => $x->status === 'pending' && $x->order_type === 'in_house' && $x->created_by === null && InfoLaundry::diLuarJam($x->order_date);
    $bayarLabel = fn ($x) => match (true) {
        $x->payment_mode === 'charge_to_room' => 'Tagihan kamar',
        $x->sudahDibayar() => 'Lunas',
        LaundryService::menungguBayar($x) => 'Menunggu pembayaran',
        (bool) $x->invoice => 'Belum dibayar',
        default => 'Bayar setelah ditimbang',
    };
@endphp

<div>
    @php
        $labelHp = ['pending' => 'Ditimbang', 'in_progress' => 'Dicuci', 'ready' => 'Siap', 'delivered' => 'Diserahkan'];
        // Tab Selesai: Diserahkan hijau, Dibatalkan merah
        $lencanaSelesai = fn ($x) => $x->status === 'delivered' ? ['Diserahkan', 'bg-[rgba(92,158,103,.16)] text-status-available'] : $tahapLabel($x);
        $beratTeks = fn ($x) => $x->status === 'pending' ? 'belum ditimbang' : ($x->items->first()?->note ?: '—');
    @endphp

    {{-- Ringkasan per tahap. HP: satu baris empat kotak kecil (angka di atas). sm+: kartu dengan keterangan --}}
    <div class="mb-4 grid grid-cols-4 gap-1.5 sm:mb-5 sm:grid-cols-2 sm:gap-3 lg:grid-cols-4">
        @foreach ($ringkasan as $s => [$l, $ket, $warna])
            <div class="wt-card relative min-w-0 overflow-hidden px-1 py-2 text-center shadow-wt-xs max-sm:rounded-xl sm:px-5 sm:py-3.5 sm:text-left">
                <span class="absolute inset-y-0 left-0 w-[3px] sm:w-1" style="background-color: {{ $warna }}"></span>
                <div class="sm:hidden">
                    <div class="font-display text-[18px] font-extrabold leading-none tabular-nums max-sm:text-[18px]">{{ $jumlah[$s] ?? 0 }}</div>
                    <div class="mt-1 whitespace-nowrap text-[9.5px] font-semibold text-ink-500 max-sm:text-[9.5px]">{{ $labelHp[$s] }}</div>
                </div>
                <div class="max-sm:hidden">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="text-[11px] font-semibold uppercase tracking-widest text-ink-500">{{ $l }}</div>
                            <div class="mt-1.5 font-display text-[30px] font-extrabold leading-none tabular-nums">{{ $jumlah[$s] ?? 0 }}</div>
                        </div>
                        <span class="mt-0.5 flex h-9 w-9 flex-none items-center justify-center rounded-full" style="background-color: {{ $warna }}22; color: {{ $warna }}">
                            <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $warna }}"></span>
                        </span>
                    </div>
                    <div class="mt-1.5 text-[12px] leading-snug text-ink-500">{{ $ket }}</div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Baris alat. HP: Terima laundry, segmen, cari, (tanggal), Diperbarui. sm+: segmen, cari, tanggal, Diperbarui, Terima di kanan --}}
    <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3">
        @if ($bolehKelola)
            <button type="button" wire:click="bukaTerima" class="inline-flex h-11 w-full items-center justify-center gap-2 whitespace-nowrap rounded-xl border-0 bg-clay-500 px-4 font-display text-[13.5px] font-semibold text-cream-50 hover:bg-clay-600 max-sm:text-[13.5px] sm:order-last sm:ml-auto sm:h-10 sm:w-auto sm:rounded sm:text-[13px]">
                <x-staf.ikon nama="tambah" ukuran="16" />Terima laundry
            </button>
        @endif
        <div class="grid w-full grid-cols-2 rounded-xl border border-cream-300 bg-cream-50 p-0.5 sm:inline-flex sm:w-auto sm:rounded-lg" role="tablist" aria-label="Saring laundry">
            @foreach (['aktif' => 'Aktif', 'selesai' => 'Selesai'] as $v => $l)
                <button type="button" wire:click="$set('tab', '{{ $v }}')" role="tab" aria-selected="{{ $tab === $v ? 'true' : 'false' }}"
                        @class(['h-9 rounded-[10px] border-0 px-4 text-[13px] font-semibold transition-colors max-sm:text-[13px] sm:h-8 sm:rounded-md',
                            'bg-brown-800 text-cream-50' => $tab === $v, 'bg-transparent text-ink-500 hover:text-ink-900' => $tab !== $v])>{{ $l }}</button>
            @endforeach
        </div>
        <label class="relative block min-w-0 sm:w-[300px] sm:flex-none">
            <span class="sr-only">Cari laundry</span>
            <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
            <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Kode, nama, atau nomor kamar" class="wt-input pl-9">
        </label>
        @if ($tab !== 'aktif')
            <div class="flex items-center gap-2">
                <label class="block min-w-0 flex-1 sm:flex-none">
                    <span class="sr-only">Tanggal masuk</span>
                    <x-input-tanggal wire:model.live="tanggal" :value="$tanggal" :max="today()->toDateString()" kosong label="Tanggal masuk cucian" class="w-full sm:w-[190px]" title="Tanggal cucian diterima" />
                </label>
                @if ($tanggalDipilih)
                    <button type="button" wire:click="$set('tanggal', '')" class="h-10 flex-none whitespace-nowrap rounded border border-cream-300 bg-cream-50 px-3 text-[12px] font-semibold text-brown-800 hover:bg-cream-200">Semua tanggal</button>
                @endif
            </div>
        @endif
        <x-staf.pantau :jalan="$pantauJalan" class="text-[11.5px] text-ink-500 sm:text-[12px]" />
    </div>

    @if ($tab === 'aktif')
        @php
            $kolomAktif = $ringkasan->except('delivered');
            $kolomAwal = $kolomAktif->keys()->first(fn ($s) => $daftar->where('status', $s)->isNotEmpty()) ?? 'pending';
        @endphp
        {{-- Papan per tahap. Di bawah lg: segmen Ditimbang · Dicuci · Siap (pilihan lokal), hanya kolom terpilih yang tampil. lg+: tiga kolom --}}
        <div x-data="{ kolom: @js($kolomAwal), lebar: window.matchMedia('(min-width: 1024px)').matches }"
             @resize.window="lebar = window.matchMedia('(min-width: 1024px)').matches" data-papan-laundry>
            <div class="mb-3 grid grid-cols-3 gap-1 rounded-xl border border-cream-300 bg-cream-50 p-1 lg:hidden" role="tablist" aria-label="Tahap laundry">
                @foreach ($kolomAktif as $s => [$l, $ket, $warna])
                    <button type="button" role="tab" @click="kolom = @js($s)" :aria-selected="kolom === @js($s)"
                            class="inline-flex h-10 min-w-0 items-center justify-center gap-1.5 rounded-[9px] border-0 bg-transparent px-1 text-[13px] font-semibold text-ink-900 max-sm:text-[13px]"
                            :class="kolom === @js($s) && '!bg-brown-800 !text-cream-50'" data-segmen-laundry="{{ $s }}">
                        <span class="h-2 w-2 flex-none rounded-full" style="background-color: {{ $warna }}" aria-hidden="true"></span>
                        <span class="truncate">{{ $labelHp[$s] }}</span>
                        <span class="tabular-nums opacity-80">{{ $daftar->where('status', $s)->count() }}</span>
                    </button>
                @endforeach
            </div>

            <div class="lg:grid lg:grid-cols-3 lg:items-start lg:gap-4">
                @foreach ($kolomAktif as $s => [$l, $ket, $warna])
                    @php $kolom = $daftar->where('status', $s); @endphp
                    <section wire:key="kolom-{{ $s }}" x-show="lebar || kolom === @js($s)" class="flex flex-col lg:rounded-md lg:border lg:border-cream-300 lg:bg-cream-150/60" aria-label="{{ $l }}">
                        <header class="flex items-center gap-2.5 border-b border-cream-300 px-4 py-3 max-lg:hidden">
                            <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $warna }}"></span>
                            <h2 class="m-0 flex-1 font-display text-[12px] font-bold uppercase tracking-[.08em]">{{ $l }}</h2>
                            <span class="rounded-full bg-cream-50 px-2 py-0.5 text-[12px] font-semibold tabular-nums text-ink-500">{{ $kolom->count() }}</span>
                        </header>
                        <div class="flex flex-col gap-2.5 lg:p-3">
                            @forelse ($kolom as $x)
                                @php $item = $x->items->first(); $lama = $x->order_date->diffInHours(now()) >= 24; $lewat = LaundryService::lewatBatasKerja($x); @endphp
                                <button type="button" wire:key="ldr-{{ $x->id }}" wire:click="open({{ $x->id }})"
                                        @class(['group w-full rounded-[14px] border bg-cream-50 p-4 text-left shadow-wt-xs transition hover:-translate-y-px hover:shadow-wt-md focus-visible:outline-2 focus-visible:outline-clay-500 max-sm:p-3.5',
                                            'border-[rgba(212,81,74,.45)]' => $lewat, 'border-cream-300 hover:border-cream-400' => ! $lewat])>
                                    <div class="flex items-center justify-between gap-2 text-[11px]">
                                        <span class="font-semibold tabular-nums tracking-[.02em] text-ink-500">{{ $x->order_code }}</span>
                                        <span @class(['tabular-nums', 'font-semibold text-status-dirty' => $lama, 'text-ink-500' => ! $lama])>{{ $x->order_date->translatedFormat('j M, H.i') }}</span>
                                    </div>
                                    <div class="mt-2 flex items-baseline gap-2">
                                        <span class="font-display text-[17px] font-extrabold">{{ $siapa($x) }}</span>
                                    </div>
                                    <div class="truncate text-[12px] sm:text-[13px] text-ink-500">{{ $x->customer?->full_name }}</div>
                                    <div class="mt-3 flex items-center justify-between gap-2 border-t border-dashed border-cream-300 pt-3 text-[12px]">
                                        <span class="text-ink-500">{{ $x->status === 'pending' ? 'Belum ditimbang' : $item?->note }}</span>
                                        <span class="font-display text-[14px] font-extrabold tabular-nums">{{ $x->status === 'pending' ? '—' : $rp($item?->subtotal) }}</span>
                                    </div>
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        <span @class(['wt-lencana', 'bg-[rgba(92,158,103,.16)] text-status-available' => $bayarLabel($x) === 'Lunas',
                                            'bg-[rgba(212,81,74,.12)] text-status-dirty' => in_array($bayarLabel($x), ['Belum dibayar', 'Menunggu pembayaran'], true),
                                            'wt-lencana-netral' => ! in_array($bayarLabel($x), ['Lunas', 'Belum dibayar', 'Menunggu pembayaran'], true)])
                                              @if ($bayarLabel($x) === 'Menunggu pembayaran') data-menunggu-bayar-laundry @endif>{{ $bayarLabel($x) }}</span>
                                        @if ($lewat)
                                            <span class="wt-lencana bg-status-dirty text-cream-50" data-lewat-24-jam>Lewat 24 jam</span>
                                        @endif
                                        @if ($jemputNanti($x))
                                            <span class="wt-lencana bg-[rgba(232,172,69,.18)] text-[#8A5E10]" data-jemput-nanti>{{ InfoLaundry::labelJemput() }}</span>
                                        @endif
                                    </div>
                                </button>
                            @empty
                                <div class="flex h-[116px] flex-col items-center justify-center rounded-[14px] border border-dashed border-cream-400 px-4 text-center text-[12px] sm:text-[13px] text-ink-500">
                                    {{ trim($cari) !== '' ? 'Tidak ada yang cocok.' : 'Tidak ada cucian di tahap ini.' }}
                                </div>
                            @endforelse
                        </div>
                    </section>
                @endforeach
            </div>
        </div>
    @else
        @php
            $kosong = match ($status) { 'selesai' => 'diserahkan', 'batal' => 'dibatalkan', default => 'diserahkan atau dibatalkan' };
            $teksKosong = $tanggalDipilih
                ? 'Tidak ada cucian '.$kosong.' yang masuk '.$tanggalDipilih->translatedFormat('j F Y').'.'
                : match ($status) { 'batal' => 'Tidak ada pesanan yang dibatalkan.', 'selesai' => 'Belum ada cucian yang diserahkan.', default => 'Belum ada cucian yang selesai atau dibatalkan.' };
        @endphp
        {{-- Saringan status tab Selesai --}}
        <div class="mb-3 flex flex-wrap items-center gap-2" data-saring-status-laundry>
            <span class="text-[12px] font-semibold text-ink-500">Status</span>
            @foreach (['' => 'Semua', 'selesai' => 'Diserahkan', 'batal' => 'Dibatalkan'] as $v => $l)
                <button type="button" wire:click="$set('status', '{{ $v }}')" aria-pressed="{{ $status === $v ? 'true' : 'false' }}"
                        @class(['inline-flex h-8 items-center gap-1 whitespace-nowrap rounded-full border px-3 text-[12.5px] font-semibold transition-colors max-sm:text-[12.5px]',
                            'border-brown-800 bg-brown-800 text-cream-50' => $status === $v, 'border-cream-300 bg-transparent text-ink-900 hover:bg-cream-200' => $status !== $v])>
                    {{ $l }} <span class="tabular-nums opacity-75">({{ $jumlahSelesai[$v] ?? 0 }})</span>
                </button>
            @endforeach
        </div>

        {{-- HP (< md): daftar baris dalam satu kartu --}}
        <ul class="wt-card m-0 list-none overflow-hidden rounded-2xl p-0 shadow-wt-xs md:hidden" data-daftar-laundry-hp>
            @forelse ($daftar as $x)
                @php $item = $x->items->first(); [$lbl, $gaya] = $lencanaSelesai($x); @endphp
                <li wire:key="ldr-hp-{{ $x->id }}" class="border-b border-cream-300/70 last:border-b-0">
                    <button type="button" wire:click="open({{ $x->id }})" @class(['block w-full border-0 px-3.5 py-3 text-left hover:bg-row-hover', 'bg-[rgba(212,81,74,.03)]' => $x->status === 'cancelled', 'bg-transparent' => $x->status !== 'cancelled'])>
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate text-[11.5px] font-semibold tabular-nums text-ink-500 max-sm:text-[11.5px]">{{ $x->order_code }}</span>
                            <span class="wt-lencana flex-none {{ $gaya }}">{{ $lbl }}</span>
                        </div>
                        <div class="mt-1 flex items-baseline justify-between gap-2">
                            <span class="min-w-0 truncate font-display text-[15px] font-extrabold text-ink-900 max-sm:text-[15px]">{{ $siapa($x) }}</span>
                            <span class="flex-none font-display text-[14px] font-extrabold tabular-nums max-sm:text-[14px]">{{ $x->status === 'pending' ? '—' : $rp($item?->subtotal) }}</span>
                        </div>
                        <div class="truncate text-[12.5px] text-ink-900 max-sm:text-[12.5px]">{{ $x->customer?->full_name }}</div>
                        <div class="mt-0.5 text-[11.5px] text-ink-500 max-sm:text-[11.5px]">Masuk {{ $x->order_date->translatedFormat('j M, H.i') }} · {{ $beratTeks($x) }} · {{ $bayarLabel($x) }}</div>
                    </button>
                </li>
            @empty
                <li class="px-4 py-10 text-center text-[13px] text-ink-500">{{ $teksKosong }}</li>
            @endforelse
        </ul>

        {{-- md+: tabel --}}
        <div class="wt-card @container overflow-x-auto shadow-wt-xs max-md:hidden">
            <table class="w-full min-w-[860px] border-collapse">
                <thead><tr><th class="wt-th">Kode</th><th class="wt-th">Tamu</th><th class="wt-th">Masuk</th><th class="wt-th">Berat</th><th class="wt-th">Tahap</th><th class="wt-th">Pembayaran</th><th class="wt-th text-right">Tagihan</th></tr></thead>
                <tbody>
                    @forelse ($daftar as $x)
                        @php $item = $x->items->first(); [$lbl, $gaya] = $lencanaSelesai($x); @endphp
                        <tr wire:key="ldr-{{ $x->id }}" wire:click="open({{ $x->id }})" @class(['cursor-pointer hover:bg-row-hover', 'bg-[rgba(212,81,74,.03)]' => $x->status === 'cancelled'])>
                            <td class="wt-td font-semibold tabular-nums">{{ $x->order_code }}</td>
                            <td class="wt-td" data-label="Tamu"><div class="font-semibold">{{ $siapa($x) }}</div><div class="text-[11px] text-ink-500">{{ $x->customer?->full_name }}</div></td>
                            <td class="wt-td whitespace-nowrap" data-label="Masuk">{{ $x->order_date->translatedFormat('j M, H.i') }}</td>
                            <td class="wt-td text-[12px]" data-label="Berat">{{ $x->status === 'pending' ? 'belum ditimbang' : $item?->note }}</td>
                            <td class="wt-td" data-label="Tahap"><span class="wt-lencana {{ $gaya }}">{{ $lbl }}</span></td>
                            <td class="wt-td text-[12px]" data-label="Pembayaran">{{ $bayarLabel($x) }}</td>
                            <td class="wt-td text-right tabular-nums" data-label="Tagihan">{{ $x->status === 'pending' ? '—' : $rp($item?->subtotal) }}</td>
                        </tr>
                    @empty
                        <x-staf.baris-kosong kolom="7">{{ $teksKosong }}</x-staf.baris-kosong>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif


    {{-- Detail pesanan --}}
    @if ($o)
        @php $item = $o->items->first(); $lunas = $o->invoice?->payments->firstWhere('status', 'success'); @endphp
        <div class="wt-modal fixed inset-0 z-[340] flex items-center justify-center p-4" x-on:keydown.escape.window="$wire.close()">
            <div wire:click="close" class="absolute inset-0 bg-[rgba(62,42,28,.44)]"></div>
            <div role="dialog" aria-modal="true" aria-labelledby="ldr-judul" class="wt-dialog relative flex max-h-[92dvh] w-[560px] max-w-full animate-wt-fade flex-col overflow-hidden rounded-md border border-cream-300 bg-cream-50 shadow-wt-lg">
                <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-6 py-4">
                    <div class="min-w-0 flex-1">
                        <div id="ldr-judul" class="flex flex-wrap items-center gap-2.5"><span class="font-display text-[17px] font-extrabold uppercase tracking-[.04em]">{{ $o->order_code }}</span><span class="wt-lencana {{ $tahapLabel($o)[1] }}">{{ $tahapLabel($o)[0] }}</span>@if (LaundryService::lewatBatasKerja($o))<span class="wt-lencana bg-status-dirty text-cream-50">Lewat 24 jam</span>@endif</div>
                        <div class="mt-1 text-[12px] sm:text-[13px] text-ink-500">{{ $siapa($o) }} · {{ $o->customer?->full_name }} · {{ $o->customer?->phone }}</div>
                    </div>
                    <button type="button" wire:click="close" class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 flex-none items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200" aria-label="Tutup"><x-staf.ikon nama="tutup" ukuran="16" /></button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto px-6 py-5">
                    <dl class="m-0 grid grid-cols-2 gap-x-6 gap-y-3 text-[13px]">
                        <div><dt class="wt-field-label">Diterima</dt><dd class="m-0 mt-1">{{ $o->order_date->translatedFormat('j M Y, H.i') }}</dd></div>
                        <div><dt class="wt-field-label">Serah terima</dt><dd class="m-0 mt-1">{{ $o->reservationRoom ? 'Jemput dan antar ke kamar' : 'Di resepsionis' }}</dd></div>
                        <div><dt class="wt-field-label">Berat</dt><dd class="m-0 mt-1">{{ $item?->note }}</dd></div>
                        <div><dt class="wt-field-label">Tagihan</dt><dd class="m-0 mt-1 font-semibold tabular-nums">{{ $o->status === 'pending' ? 'setelah ditimbang' : $rp($item?->subtotal) }} · {{ $bayarLabel($o) }}</dd></div>
                        @if ($o->status === 'in_progress' && ($selesaiKira = LaundryService::perkiraanSelesai($o)))<div class="col-span-2"><dt class="wt-field-label">Perkiraan selesai</dt><dd class="m-0 mt-1">{{ $selesaiKira->translatedFormat('j M Y, H.i') }}</dd></div>@endif
                        @if ($jemputNanti($o))<div class="col-span-2"><dt class="wt-field-label">Jemput</dt><dd class="m-0 mt-1">Dipesan di luar jam penerimaan · {{ InfoLaundry::labelJemput() }}</dd></div>@endif
                        @if ($lunas)<div class="col-span-2"><dt class="wt-field-label">Dibayar</dt><dd class="m-0 mt-1">{{ $lunas->labelMetode() }} · {{ $lunas->paid_at?->translatedFormat('j M, H.i') }} · {{ $lunas->payment_code }}</dd></div>@endif
                        @if ($o->note)<div class="col-span-2"><dt class="wt-field-label">Catatan</dt><dd class="m-0 mt-1 whitespace-pre-line">{{ $o->note }}</dd></div>@endif
                    </dl>

                    @if ($bolehKelola)
                        <div class="mt-5 flex flex-wrap gap-2 border-t border-cream-300 pt-5">
                            @if ($o->status === 'pending')
                                <button type="button" wire:click="mulai('timbang')" class="h-9 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600">Timbang</button>
                                <button type="button" wire:click="mulai('batal')" class="wt-btn-sm !text-status-dirty">Batalkan</button>
                            @elseif ($o->status === 'in_progress')
                                <button type="button" wire:click="siap" @disabled(LaundryService::menungguBayar($o)) @if (LaundryService::menungguBayar($o)) title="{{ LaundryService::TEKS_BELUM_DIBAYAR }}" @endif
                                        class="h-9 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-50" data-tandai-siap>Tandai siap</button>
                                @if (LaundryService::bolehBatalSetelahTimbang($o))
                                    <button type="button" wire:click="mulai('batal')" class="wt-btn-sm !text-status-dirty">Batalkan</button>
                                @endif
                            @elseif ($o->status === 'ready')
                                <button type="button" wire:click="serahkan" class="h-9 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600">{{ $o->reservationRoom ? 'Sudah diantar ke kamar' : 'Sudah diambil' }}</button>
                            @endif
                            @if ($o->payment_mode === 'pay_now' && $o->invoice && ! $o->sudahDibayar() && $o->status !== 'cancelled')
                                <button type="button" wire:click="bayarTunai" wire:confirm="Catat pembayaran tunai {{ $rp($o->invoice->total_amount) }}?" class="wt-btn-sm">Terima tunai {{ $rp($o->invoice->total_amount) }}</button>
                            @endif
                            @if ($waUlang && $o->customer?->phone)
                                <a href="{{ $waUlang }}" target="_blank" rel="noopener" class="wt-btn-sm hover:no-underline">Kabari tamu (WhatsApp)</a>
                            @endif
                            @if ($o->access_token)
                                <a href="{{ $o->urlStatus() }}" target="_blank" rel="noopener" class="wt-btn-sm hover:no-underline">Halaman tamu</a>
                            @endif
                        </div>
                        @if (LaundryService::menungguBayar($o))
                            <p class="m-0 mt-3 text-[13px] text-[#7A520C]" data-belum-dibayar-laundry>{{ LaundryService::TEKS_BELUM_DIBAYAR }}</p>
                        @endif
                        @error('status')<p class="m-0 mt-3 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror

                        @if ($aksi === 'timbang')
                            <form wire:submit="timbang" class="mt-4 grid gap-3 rounded border border-cream-300 bg-cream-100 p-4 sm:grid-cols-[1fr_auto] sm:items-end" novalidate>
                                <x-staf.isian nama="berat" label="Berat hasil timbang (kg)" wajib :bantuan="'Ditagih minimal '.LaundryService::kg(LaundryService::MIN_KG).' · '.$rp($item?->unit_price).'/kg'">
                                    <input type="text" inputmode="decimal" wire:model="berat" placeholder="Contoh: 2,5" aria-required="true" class="wt-input {{ $galat('berat') }}" autofocus>
                                </x-staf.isian>
                                <div class="flex gap-2 sm:mb-[22px]"><button class="h-10 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600">Simpan</button><button type="button" wire:click="tutupAksi" class="wt-btn-sm h-10">Batal</button></div>
                            </form>
                        @elseif ($aksi === 'batal')
                            <form wire:submit="batalkan" class="mt-4 flex flex-col gap-3 rounded border border-cream-300 bg-cream-100 p-4" novalidate>
                                @if ($o->status === 'in_progress')
                                    <p class="m-0 rounded bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] font-semibold text-[#7A520C]" data-kembalikan-cucian>Kembalikan cucian ke tamu.</p>
                                @endif
                                <x-staf.isian nama="alasan" label="Alasan pembatalan" wajib><input type="text" wire:model="alasan" maxlength="150" aria-required="true" class="wt-input {{ $galat('alasan') }}"></x-staf.isian>
                                <div class="flex gap-2"><button class="h-10 rounded border-0 bg-status-dirty px-4 font-display text-xs font-bold text-cream-50">Batalkan pesanan</button><button type="button" wire:click="tutupAksi" class="wt-btn-sm h-10">Tidak</button></div>
                            </form>
                        @endif
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Terima laundry langsung di resepsionis atau dari kamar: panel samping dari kanan (seperti x-staf.panel), setinggi layar --}}
    @if ($formTerima)
        <div class="wt-modal fixed inset-0 z-[340]" x-on:keydown.escape.window="$wire.set('formTerima', false)" data-panel-terima>
            <div wire:click="$set('formTerima', false)" class="absolute inset-0 animate-wt-fade bg-[rgba(62,42,28,.30)]"></div>
            <form wire:submit="terima" role="dialog" aria-modal="true" aria-labelledby="terima-judul" novalidate
                  class="wt-dialog absolute inset-y-0 right-0 flex w-[480px] max-w-full flex-col border-l border-cream-300 bg-cream-50 pb-[env(safe-area-inset-bottom)] shadow-wt-lg motion-safe:animate-wt-kanan sm:max-w-[94vw]">
                <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-6 py-4">
                    <div id="terima-judul" class="flex-1 font-display text-[17px] font-extrabold uppercase tracking-[.04em]">Terima laundry</div>
                    <button type="button" wire:click="$set('formTerima', false)" class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200" aria-label="Tutup"><x-staf.ikon nama="tutup" ukuran="16" /></button>
                </div>
                <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-6 py-5">
                    <div class="wt-geser inline-flex max-w-full self-start rounded-lg border border-cream-300 bg-cream-50 p-0.5">
                        @foreach (['kamar' => 'Tamu menginap', 'luar' => 'Tamu luar'] as $v => $l)
                            <button type="button" wire:click="$set('jenisBaru', '{{ $v }}')" @class(['h-8 rounded-md border-0 px-3.5 text-[13px] font-semibold', 'bg-brown-800 text-cream-50' => $jenisBaru === $v, 'bg-transparent text-ink-500' => $jenisBaru !== $v])>{{ $l }}</button>
                        @endforeach
                    </div>
                    @if ($jenisBaru === 'kamar')
                        <x-staf.isian nama="kamarBaru" label="Kamar" wajib tag="div">
                            <x-staf.pilih model="$wire.kamarBaru" label="Kamar" :galat="$errors->has('kamarBaru') ? 'true' : null" :pilihan="['' => 'Pilih kamar terisi'] + $kamarTerisi->all()" wajib />
                        </x-staf.isian>
                        <x-staf.isian nama="tagihBaru" label="Pembayaran" wajib tag="div">
                            <div class="flex gap-4 text-[13px]" role="radiogroup" aria-label="Pembayaran" aria-required="true">
                                <label class="flex items-center gap-2"><input type="radio" wire:model="tagihBaru" value="kamar" class="accent-brown-800" aria-required="true"> Tagihkan ke kamar</label>
                                <label class="flex items-center gap-2"><input type="radio" wire:model="tagihBaru" value="sekarang" class="accent-brown-800" aria-required="true"> Bayar sekarang</label>
                            </div>
                        </x-staf.isian>
                    @else
                        <x-staf.isian nama="namaBaru" label="Nama tamu" wajib><input type="text" wire:model="namaBaru" aria-required="true" class="wt-input {{ $galat('namaBaru') }}"></x-staf.isian>
                        <x-staf.isian nama="hpBaru" label="Nomor WhatsApp" wajib><input type="tel" wire:model="hpBaru" placeholder="08xxxxxxxxxx" aria-required="true" class="wt-input {{ $galat('hpBaru') }}"></x-staf.isian>
                    @endif
                    <x-staf.isian nama="beratBaru" label="Berat (kg, opsional)" :bantuan="'Isi bila sudah ditimbang. Tarif '.$rp($harga).'/kg, minimal '.LaundryService::kg(LaundryService::MIN_KG).'.'">
                        <input type="text" inputmode="decimal" wire:model="beratBaru" placeholder="Contoh: 3,2" class="wt-input {{ $galat('beratBaru') }}">
                    </x-staf.isian>
                    <x-staf.isian nama="catatanBaru" label="Catatan (opsional)"><input type="text" wire:model="catatanBaru" maxlength="200" class="wt-input"></x-staf.isian>
                    @error('layanan')<p class="m-0 text-[13px] text-status-dirty" data-error>{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-none gap-2 border-t border-cream-300 px-6 py-4">
                    <button type="submit" class="h-11 flex-1 rounded border-0 bg-clay-500 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600">Simpan</button>
                    <button type="button" wire:click="$set('formTerima', false)" class="h-11 rounded border border-cream-300 bg-transparent px-5 text-[13px] text-brown-800 hover:bg-cream-200">Batal</button>
                </div>
            </form>
        </div>
    @endif
</div>
