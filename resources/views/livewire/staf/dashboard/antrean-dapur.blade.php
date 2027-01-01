{{-- Kartu "Antrean dapur" Dashboard F&B (App\Livewire\Staf\Dashboard\AntreanDapur): pesanan baru/diproses yang sudah lunas atau tagihan kamar, paling lama menunggu di atas.
     Gaya Dashboard Manager versi 4: tiap pesanan satu ubin krem. HP: kode + jam masuk, menu satu baris, terlambat/keterangan
     ringkas + tombol; lg: kiri kode, menu, keterangan; kanan jam masuk dan lama menunggu, lalu tombol. --}}
@php
    $tombol = 'inline-flex h-[38px] min-w-[84px] items-center justify-center rounded-[10px] border-0 px-3.5 text-[13px] font-semibold text-cream-50 disabled:opacity-70 lg:h-10';
    $nTerlambat = collect($daftar)->where('terlambat', '>', 0)->count();
    $tautan = 'whitespace-nowrap text-[12.5px] font-semibold text-clay-600 hover:text-brown-800 hover:no-underline pointer-coarse:-my-3 pointer-coarse:py-3';
@endphp
<section class="wt-card rounded-[20px] p-4 lg:p-[18px]" aria-labelledby="judul-antrean" data-antrean-dapur>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 id="judul-antrean" class="m-0 whitespace-nowrap font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900">Antrean dapur</h2>
            <p class="m-0 mt-1 text-[12.5px] tabular-nums text-ink-500"><strong class="font-semibold text-ink-900">{{ $jumlah }} pesanan</strong>@if ($nTerlambat)<span class="font-semibold text-status-dirty"> · {{ $nTerlambat }} terlambat</span>@endif</p>
        </div>
        <a href="{{ route('staf.fnb.papan') }}" class="{{ $tautan }} max-lg:hidden">Buka papan pesanan ›</a>
    </div>
    <div class="mt-3 flex flex-col gap-2">
        @forelse ($daftar as $o)
            <div wire:key="ad-{{ $o['id'] }}" data-pesanan-antre="{{ $o['kode'] }}"
                 class="grid min-w-0 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 rounded-[14px] bg-cream-100 p-3 lg:grid-cols-[minmax(0,1fr)_auto_auto] lg:items-center lg:gap-y-0.5">
                {{-- Kode dan lencana --}}
                <div class="col-start-1 row-start-1 flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="text-[14px] font-bold tabular-nums text-ink-900">{{ $o['kode'] }}</span>
                    @if ($o['status'] === 'in_progress')<span class="rounded-full bg-[rgba(91,127,166,.14)] px-2 py-0.5 text-[11px] font-semibold text-[#3F6289]">Diproses</span>@endif
                    @if ($o['terlambat'] > 0)<span class="rounded-full bg-[rgba(212,81,74,.12)] px-2 py-0.5 text-[11px] font-semibold text-status-dirty max-lg:hidden" data-terlambat>Terlambat {{ $o['terlambat'] }} mnt</span>@endif
                </div>
                {{-- Jam masuk (HP di kanan kode; lg kolom tengah bersama lama menunggu) --}}
                <div class="col-start-2 row-start-1 text-right lg:row-span-3">
                    <div class="text-[12.5px] tabular-nums text-ink-500 lg:text-[13px] lg:font-semibold lg:text-ink-900">{{ $o['masuk'] }}</div>
                    <div class="whitespace-nowrap text-[11.5px] text-ink-500 max-lg:hidden">{{ $o['tunggu'] }}</div>
                </div>
                {{-- Menu --}}
                <div class="col-span-2 col-start-1 row-start-2 min-w-0 truncate text-[13px] text-ink-900 lg:col-span-1" title="{{ $o['menu'] }}">{{ $o['menu'] }}</div>
                {{-- Keterangan: HP terlambat + ringkas (tanpa cara saji); lg keterangan lengkap --}}
                <div class="col-start-1 row-start-3 min-w-0 self-center">
                    @if ($o['terlambat'] > 0)<div class="text-[12px] font-bold text-status-dirty lg:hidden">Terlambat {{ $o['terlambat'] }} mnt</div>@endif
                    <div class="truncate text-[12px] text-ink-500 lg:hidden">{{ $o['ketHp'] ?? $o['ket'] }}</div>
                    <div class="truncate text-[12px] text-ink-500 max-lg:hidden">{{ $o['ket'] }}</div>
                </div>
                @if ($bolehKelola)
                    <div class="col-start-2 row-start-3 self-end justify-self-end lg:col-start-3 lg:row-span-3 lg:row-start-1 lg:self-center">
                        @if ($o['status'] === 'pending')
                            <button type="button" wire:click="mulai({{ $o['id'] }})" wire:loading.attr="disabled" wire:target="mulai({{ $o['id'] }})" class="{{ $tombol }} bg-clay-500 hover:bg-clay-600" data-tombol-proses>Proses</button>
                        @else
                            <button type="button" wire:click="siap({{ $o['id'] }})" wire:loading.attr="disabled" wire:target="siap({{ $o['id'] }})" class="{{ $tombol }} bg-status-available hover:opacity-90" data-tombol-siap>Siap</button>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <p class="m-0 rounded-[14px] bg-cream-100 p-3 text-center text-[12.5px] text-ink-500" data-antrean-kosong>Tidak ada pesanan di antrean. Pesanan baru muncul di sini otomatis dengan suara notifikasi.</p>
        @endforelse
    </div>
    @if ($jumlah > count($daftar))
        <a href="{{ route('staf.fnb.papan') }}" class="mt-2 block py-1.5 text-center text-[13px] font-semibold text-clay-600 hover:no-underline pointer-coarse:py-3">Lihat {{ $jumlah - count($daftar) }} lainnya di papan pesanan ›</a>
    @endif
    <a href="{{ route('staf.fnb.papan') }}" class="mt-2 block py-1.5 text-center text-[12.5px] font-semibold text-clay-600 hover:text-brown-800 hover:no-underline pointer-coarse:py-3 lg:hidden">Buka papan pesanan ›</a>
</section>
