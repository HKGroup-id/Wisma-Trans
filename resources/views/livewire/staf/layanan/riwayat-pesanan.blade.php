@php
    use App\Livewire\Staf\Layanan\RiwayatPesanan;
    use App\Services\Layanan\PesananMakananService as PM;
    use App\Support\GayaPesanan;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $kartu = [
        ['Jumlah pesanan', number_format($ringkasan['jumlah'], 0, ',', '.'), '#6E5233'],
        ['Total lunas', $rp($ringkasan['lunas']), '#5C9E67'],
        ['Total tagihan kamar', $rp($ringkasan['tagihanKamar']), '#5B86B8'],
        ['Dibatalkan', $ringkasan['batal'], '#D4514A'],
    ];
    // Jumlah saringan aktif di lembar Saring (HP)
    $saringAktif = collect([$status, $jenis, $bayar])->filter(fn ($v) => (string) $v !== '')->count();
@endphp

<div>
    {{-- Saringan. md+: satu baris. HP: cari, lalu tanggal + Saring; pilihan status/jenis/bayar di lembar bawah --}}
    <div class="mb-4 [&_.wt-input]:!h-[42px] [&_.wt-input]:!min-h-[42px]" x-data="{ lembar: false }" @keydown.escape.window="lembar = false">
        <div class="flex flex-col gap-2 md:flex-row md:flex-wrap md:items-center md:gap-3">
            <label class="relative block min-w-0 md:w-[260px] md:flex-none">
                <span class="sr-only">Cari pesanan</span>
                <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
                <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Kode atau nama pemesan" class="wt-input pl-9">
            </label>
            <div class="flex gap-2 md:contents">
                <label class="block min-w-0 flex-1 md:flex-none">
                    <span class="sr-only">Tanggal</span>
                    <x-staf.tanggal wire:model.live="tanggal" :nilai="$tanggal" kosong label="Tanggal pesanan" class="w-full md:w-[200px]" />
                </label>
                <button type="button" @click="lembar = true" :aria-expanded="lembar" aria-controls="lembar-saring-pesanan"
                        class="inline-flex h-[42px] flex-none items-center gap-2 rounded-[10px] border border-cream-300 bg-white px-3.5 text-[13px] font-semibold text-brown-800 md:hidden max-sm:text-[13px]">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
                    Saring
                    @if ($saringAktif)
                        <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-brown-800 px-1 text-[11px] font-bold tabular-nums text-cream-50 max-sm:text-[11px]" data-jumlah-saring>{{ $saringAktif }}</span>
                    @endif
                </button>
            </div>

            {{-- Satu pembungkus pilihan: md+ sebaris, HP hanya saat lembar terbuka (latar gelap + panel bawah) --}}
            <div id="lembar-saring-pesanan" wire:ignore.self class="max-md:hidden md:contents" :class="{ 'max-md:hidden': ! lembar, 'max-md:fixed max-md:inset-0 max-md:z-50': lembar }">
                <div class="absolute inset-0 bg-[rgba(46,32,20,.45)] md:hidden" @click="lembar = false" aria-hidden="true"></div>
                <div class="md:contents max-md:absolute max-md:inset-x-0 max-md:bottom-0 max-md:rounded-t-[22px] max-md:bg-cream-50 max-md:px-4 max-md:pb-[max(16px,env(safe-area-inset-bottom))] max-md:pt-4 max-md:shadow-wt-lg"
                     role="dialog" aria-label="Saring pesanan">
                    <div class="mb-3 flex items-center justify-between md:hidden">
                        <h2 class="m-0 font-display text-[15px] font-extrabold text-ink-900 max-sm:text-[15px]">Saring pesanan</h2>
                        <button type="button" wire:click="resetSaringan" class="border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 pointer-coarse:py-3 max-sm:text-[13px]">Atur ulang</button>
                    </div>
                    <div class="flex flex-col gap-3 md:contents">
                        <div class="md:contents">
                            <span class="mb-1 block text-[12px] font-semibold text-ink-500 md:hidden">Status</span>
                            <x-staf.pilih model="$wire.status" x-on:change="$wire.$commit()" label="Saring status" class="w-full md:w-[160px]" :nilai="$status"
                                          :pilihan="['' => 'Semua status'] + PM::STATUS" />
                        </div>
                        <div class="md:contents">
                            <span class="mb-1 block text-[12px] font-semibold text-ink-500 md:hidden">Pemesan</span>
                            <x-staf.pilih model="$wire.jenis" x-on:change="$wire.$commit()" label="Saring jenis" class="w-full md:w-[170px]" :nilai="$jenis"
                                          :pilihan="['' => 'Semua pemesan'] + RiwayatPesanan::JENIS" />
                        </div>
                        <div class="md:contents">
                            <span class="mb-1 block text-[12px] font-semibold text-ink-500 md:hidden">Pembayaran</span>
                            <x-staf.pilih model="$wire.bayar" x-on:change="$wire.$commit()" label="Saring pembayaran" class="w-full md:w-[196px]" :nilai="$bayar"
                                          :pilihan="['' => 'Semua pembayaran'] + RiwayatPesanan::BAYAR" />
                        </div>
                    </div>
                    <button type="button" wire:click="resetSaringan" class="wt-btn-sm h-[42px] rounded-[10px] px-4 max-md:hidden">Atur ulang</button>
                    <button type="button" @click="lembar = false" class="mt-4 h-[46px] w-full rounded-xl border-0 bg-brown-800 font-display text-[14px] font-bold text-cream-50 md:hidden max-sm:text-[14px]">Selesai</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Ringkasan sesuai saringan. HP: 2×2 lalu Menu terlaris selebar penuh --}}
    <div class="mb-4 grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-[repeat(4,minmax(0,1fr))_minmax(0,1.4fr)]">
        @foreach ($kartu as [$label, $nilai, $warna])
            <div class="wt-card relative min-w-0 overflow-hidden px-3 py-2.5 shadow-wt-xs max-sm:rounded-xl sm:px-5 sm:py-4">
                <span class="absolute inset-y-0 left-0 w-[3px] sm:w-1" style="background-color: {{ $warna }}"></span>
                <div class="text-[9px] font-semibold uppercase leading-tight tracking-widest text-ink-500 max-sm:text-[9px] sm:text-[11px]">{{ $label }}</div>
                <div class="mt-1 truncate font-display text-[17px] font-extrabold leading-none tabular-nums max-sm:text-[17px] sm:mt-1.5 sm:text-[24px]">{{ $nilai }}</div>
            </div>
        @endforeach
        <div class="wt-card col-span-2 px-3.5 py-3 shadow-wt-xs max-sm:rounded-xl sm:px-5 sm:py-4 lg:col-span-1">
            <div class="text-[9px] font-semibold uppercase tracking-widest text-ink-500 max-sm:text-[9px] sm:text-[11px]">Menu terlaris</div>
            @if ($ringkasan['terlaris']->isEmpty())
                <div class="mt-2 text-[12px] sm:text-[13px] text-ink-500">Belum ada.</div>
            @else
                <ol class="m-0 mt-2 flex list-none flex-col gap-1 p-0 text-[13px]">
                    @foreach ($ringkasan['terlaris'] as $i => $t)
                        <li class="flex items-baseline gap-2 max-sm:[&:nth-child(n+4)]:hidden"><span class="w-4 flex-none font-display font-extrabold text-clay-500">{{ $i + 1 }}</span><span class="min-w-0 flex-1 truncate">{{ $t->name }}</span><span class="flex-none tabular-nums text-ink-500"><span class="sm:hidden">{{ (int) $t->porsi }}×</span><span class="max-sm:hidden">{{ (int) $t->porsi }} porsi</span></span></li>
                    @endforeach
                </ol>
            @endif
        </div>
    </div>

    {{-- HP (< md): daftar baris di satu kartu; seluruh baris membuka detail --}}
    <ul class="wt-card m-0 list-none overflow-hidden rounded-2xl p-0 shadow-wt-xs md:hidden" data-daftar-pesanan-hp>
        @forelse ($daftar as $x)
            @php
                [$kunciBayar, $labelBayar] = PM::pembayaran($x);
                $batal = $x->status === 'cancelled';
            @endphp
            <li wire:key="rwy-hp-{{ $x->id }}" class="border-b border-cream-300/70 last:border-b-0">
                <button type="button" wire:click="open({{ $x->id }})" class="block w-full border-0 bg-transparent px-3.5 py-3 text-left hover:bg-row-hover">
                    <div class="flex items-baseline justify-between gap-2 text-[11.5px] tabular-nums text-ink-500 max-sm:text-[11.5px]">
                        <span class="truncate">{{ $x->order_code }}</span>
                        <span class="flex-none">{{ $x->order_date->translatedFormat('j M, H.i') }}</span>
                    </div>
                    <div class="mt-0.5 flex items-baseline justify-between gap-2">
                        <span class="min-w-0 truncate text-[14px] font-bold text-ink-900 max-sm:text-[14px]">{{ $x->customer?->full_name }}</span>
                        <span @class(['flex-none font-display text-[14px] font-extrabold tabular-nums max-sm:text-[14px]', 'text-ink-500 line-through' => $batal, 'text-ink-900' => ! $batal])>{{ $rp(PM::total($x)) }}</span>
                    </div>
                    <div class="truncate text-[11.5px] text-ink-500 max-sm:text-[11.5px]">{{ PM::jenis($x) }}</div>
                    <div class="mt-1 truncate text-[12.5px] text-ink-900 max-sm:text-[12.5px]">{{ PM::ringkasMenu($x) }}</div>
                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                        <span class="wt-lencana {{ GayaPesanan::BAYAR[$kunciBayar] }}">{{ $labelBayar }}</span>
                        <span class="wt-lencana {{ GayaPesanan::TAHAP[$x->status] ?? 'wt-lencana-netral' }}">{{ PM::STATUS[$x->status] ?? $x->status }}</span>
                    </div>
                </button>
            </li>
        @empty
            <li class="px-4 py-10 text-center text-[13px] text-ink-500">Tidak ada pesanan yang cocok dengan saringan.</li>
        @endforelse
    </ul>

    {{-- md+: tabel --}}
    <div class="wt-card @container overflow-x-auto shadow-wt-xs max-md:hidden">
        <table class="w-full min-w-[960px] border-collapse">
            <thead class="[&_th]:bg-cream-200">
                <tr>
                    <th class="wt-th">Kode</th><th class="wt-th">Waktu</th><th class="wt-th">Pemesan</th><th class="wt-th">Menu</th>
                    <th class="wt-th text-right">Total</th><th class="wt-th">Pembayaran</th><th class="wt-th">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $x)
                    @php
                        [$kunciBayar, $labelBayar] = PM::pembayaran($x);
                        $batal = $x->status === 'cancelled';
                    @endphp
                    <tr wire:key="rwy-{{ $x->id }}" wire:click="open({{ $x->id }})" class="cursor-pointer hover:bg-row-hover">
                        <td class="wt-td font-semibold tabular-nums">{{ $x->order_code }}</td>
                        <td class="wt-td whitespace-nowrap tabular-nums" data-label="Waktu">{{ $x->order_date->translatedFormat('j M, H.i') }}</td>
                        <td class="wt-td" data-label="Pemesan"><div class="font-semibold">{{ $x->customer?->full_name }}</div><div class="text-[11px] text-ink-500">{{ PM::jenis($x) }}</div></td>
                        <td class="wt-td text-[13px]" data-label="Menu">{{ PM::ringkasMenu($x) }}</td>
                        <td @class(['wt-td text-right tabular-nums', 'text-ink-500 line-through' => $batal]) data-label="Total">{{ $rp(PM::total($x)) }}</td>
                        <td class="wt-td" data-label="Pembayaran"><span class="wt-lencana {{ GayaPesanan::BAYAR[$kunciBayar] }}">{{ $labelBayar }}</span></td>
                        <td class="wt-td" data-label="Status"><span class="wt-lencana {{ GayaPesanan::TAHAP[$x->status] ?? 'wt-lencana-netral' }}">{{ PM::STATUS[$x->status] ?? $x->status }}</span></td>
                    </tr>
                @empty
                    <x-staf.baris-kosong kolom="7">Tidak ada pesanan yang cocok dengan saringan.</x-staf.baris-kosong>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $daftar->links('partials.halaman') }}

    @if ($o)
        @include('livewire.staf.layanan.partials.detail-pesanan', ['aksiDapur' => false])
    @endif
</div>
