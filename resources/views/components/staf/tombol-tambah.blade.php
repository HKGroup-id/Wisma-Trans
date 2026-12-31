@props(['label', 'href' => null])
{{-- Tombol tambah baris kepala daftar (Model A). HP: bulat kecil 36px berlabel "Tambah" (label lengkap di aria-label/title),
     area sentuh 44px lewat ::before; sm ke atas: 40px bersudut dengan label lengkap. Tanpa href: tombol @click="tambah()" (dataMaster),
     kecuali pemanggil memberi aksinya sendiri (misalnya wire:click). h-[36px], bukan h-9, supaya aturan target sentuh terpusat
     (h-9 menjadi 40–44px) tidak membesarkan tombolnya. --}}
@php
    $kelas = "relative inline-flex h-[36px] flex-none items-center justify-center gap-1.5 whitespace-nowrap rounded-full border-0 bg-clay-500 px-3.5 font-display text-[12.5px] font-bold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline before:absolute before:-inset-y-1 before:inset-x-0 before:content-[''] sm:h-10 sm:gap-2 sm:rounded sm:px-4 sm:text-[13px] sm:font-semibold";
@endphp
@if ($href)
    <a href="{{ $href }}" data-tombol-tambah aria-label="{{ $label }}" title="{{ $label }}" {{ $attributes->merge(['class' => $kelas]) }}>
        <x-staf.ikon nama="tambah" ukuran="16" /><span class="sm:hidden">Tambah</span><span class="max-sm:hidden">{{ $label }}</span>
    </a>
@else
    <button type="button" aria-label="{{ $label }}" title="{{ $label }}" {{ $attributes->merge(['class' => $kelas]) }}
            @unless ($attributes->hasAny(['wire:click', '@click', 'x-on:click'])) @click="tambah()" @endunless>
        <x-staf.ikon nama="tambah" ukuran="16" /><span class="sm:hidden">Tambah</span><span class="max-sm:hidden">{{ $label }}</span>
    </button>
@endif
