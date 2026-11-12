@props(['tipe', 'foto'])
{{-- Galeri layar penuh untuk x-tamu.galeri dan x-tamu.galeri-detail. Memakai state Alpine induknya: layar (terbuka), i (foto aktif),
     n (jumlah foto), dan geserLayar(arah); jalurnya x-ref="jalurLayar". Panah kiri/kanan dan Esc bekerja selama terbuka. --}}
<template x-teleport="body">
    <div x-show="layar" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-label="Foto {{ $tipe->name }}"
         @keydown.escape.window="layar = false" @keydown.arrow-right.window="layar && geserLayar(1)" @keydown.arrow-left.window="layar && geserLayar(-1)"
         class="fixed inset-0 z-[400] flex flex-col bg-[rgba(20,13,8,.96)]">
        <div class="flex flex-none items-center justify-between px-4 py-3 text-cream-50 sm:px-6">
            <span class="font-display text-xs font-semibold uppercase tracking-[.16em]">{{ $tipe->name }}</span>
            <span class="text-sm tabular-nums text-[rgba(242,235,220,.8)]" x-text="(i + 1) + ' / ' + n"></span>
            <button type="button" @click="layar = false" aria-label="Tutup galeri"
                    class="flex h-10 w-10 items-center justify-center rounded-full border-0 bg-[rgba(242,235,220,.12)] text-cream-50 hover:bg-[rgba(242,235,220,.2)]">
                <x-tamu.ikon nama="tutup" ukuran="18" />
            </button>
        </div>
        <div x-ref="jalurLayar" @scroll.debounce.60ms="i = Math.round($el.scrollLeft / $el.clientWidth)"
             class="flex min-h-0 flex-1 snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @foreach ($foto as $url)
                <div class="flex h-full w-full flex-none snap-center items-center justify-center p-3 sm:p-8">
                    <img src="{{ $url }}" alt="Foto {{ $tipe->name }} {{ $loop->iteration }}" loading="lazy" class="max-h-full max-w-full object-contain">
                </div>
            @endforeach
        </div>
        <div class="flex flex-none justify-center gap-3 pb-6 pt-3">
            <button type="button" @click="geserLayar(-1)" aria-label="Foto sebelumnya"
                    class="flex h-11 w-11 items-center justify-center rounded-full border border-[rgba(242,235,220,.3)] bg-transparent text-cream-50 hover:bg-[rgba(242,235,220,.12)]"><x-tamu.ikon nama="kiri" ukuran="20" /></button>
            <button type="button" @click="geserLayar(1)" aria-label="Foto berikutnya"
                    class="flex h-11 w-11 items-center justify-center rounded-full border border-[rgba(242,235,220,.3)] bg-transparent text-cream-50 hover:bg-[rgba(242,235,220,.12)]"><x-tamu.ikon nama="kanan" ukuran="20" /></button>
        </div>
    </div>
</template>
