@props(['menu', 'besar' => false, 'gaya' => null])
{{-- Tombol tambah ke keranjang; berubah menjadi pengatur jumlah setelah ditambahkan. Menu yang ditandai habis tidak bisa dipesan.
     gaya: terang (di atas foto: latar putih, ikon clay), ringkas (kartu sempit: pengatur 36px, tombol 30px),
     baris (baris menu HP: pil berbingkai "+ Tambah" 30px, pengatur jumlah pil gelap 30px; area sentuh 44px lewat before). --}}
@php
    $terang = $gaya === 'terang';
    $ringkas = $gaya === 'ringkas';
    $baris = $gaya === 'baris';
@endphp
@if ($menu->habis())
    <span @class(['flex-none rounded-full px-2.5 py-1 font-display text-[10.5px] font-bold uppercase tracking-[.12em] sm:text-[10px] text-status-dirty', 'bg-white' => $terang, 'bg-[rgba(212,81,74,.1)]' => ! $terang])>Sedang tidak tersedia</span>
@elseif ($menu->price === null)
    <span @class(['flex-none text-right text-[11px] leading-tight', 'text-cream-50' => $terang, 'text-ink-500' => ! $terang])>Pesan<br>di tempat</span>
@else
    <div class="flex-none">
        <button type="button" x-show="!jumlah({{ $menu->id }})" @click="tambah({{ $menu->id }})" aria-label="Tambah {{ $menu->name }} ke pesanan"
                @class(['flex items-center justify-center gap-1.5 rounded-full font-display font-semibold',
                    'border-0 shadow-wt-xs' => ! $baris,
                    'bg-white text-clay-600 hover:bg-cream-100' => $terang, 'bg-clay-500 text-cream-50 hover:bg-clay-600' => ! $terang && ! $baris,
                    'relative h-[30px] gap-1 border border-solid border-clay-500 bg-transparent px-3 text-[12.5px] text-clay-600 before:absolute before:-inset-y-[7px] before:inset-x-0 hover:bg-[rgba(181,113,74,.08)] sm:text-[12px]' => $baris,
                    'h-9 px-4 text-[13px] sm:text-xs pointer-coarse:h-11' => $besar,
                    'h-9 w-9 pointer-coarse:h-11 pointer-coarse:w-11' => ! $besar && ! $baris])>
            <svg width="{{ $baris ? 14 : 16 }}" height="{{ $baris ? 14 : 16 }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            @if ($besar || $baris)<span>Tambah</span>@endif
        </button>
        <div x-show="jumlah({{ $menu->id }})" x-cloak @class(['flex items-center gap-0.5 rounded-full border',
                'h-9 p-[2px]' => $ringkas, 'h-[30px] p-[2px]' => $baris, 'p-0.5' => ! $ringkas && ! $baris,
                'border-transparent bg-white' => $terang, 'border-brown-900 bg-brown-900' => $baris, 'border-cream-300 bg-cream-50' => ! $terang && ! $baris])>
            <button type="button" @click="kurang({{ $menu->id }})" aria-label="Kurangi {{ $menu->name }}"
                    @class(['flex items-center justify-center rounded-full border-0 bg-transparent',
                        'text-brown-800 hover:bg-cream-200' => ! $baris, 'relative text-cream-50 before:absolute before:-inset-y-[9px] before:inset-x-0 hover:bg-[rgba(242,235,220,.14)]' => $baris,
                        'h-[30px] w-[30px]' => $ringkas, 'h-[24px] w-[28px]' => $baris, 'h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11' => ! $ringkas && ! $baris])>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>
            </button>
            <span @class(['text-center font-display font-bold tabular-nums', 'text-ink-900' => ! $baris, 'text-cream-50' => $baris, 'min-w-5 text-[13px]' => $ringkas || $baris, 'min-w-6 text-sm' => ! $ringkas && ! $baris]) x-text="jumlah({{ $menu->id }})"></span>
            <button type="button" @click="tambah({{ $menu->id }})" aria-label="Tambah {{ $menu->name }}"
                    @class(['flex items-center justify-center rounded-full border-0 text-cream-50',
                        'bg-clay-500 hover:bg-clay-600' => ! $baris, 'relative bg-transparent before:absolute before:-inset-y-[9px] before:inset-x-0 hover:bg-[rgba(242,235,220,.14)]' => $baris,
                        'h-[30px] w-[30px]' => $ringkas, 'h-[24px] w-[28px]' => $baris, 'h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11' => ! $ringkas && ! $baris])>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            </button>
        </div>
    </div>
@endif
