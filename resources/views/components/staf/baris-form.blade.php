@props([
    'nama',              // kunci galat (pesan(nama)) dan id isian
    'label',
    'bantuan' => null,   // satu kalimat penjelasan kecil
    'lebar' => false,    // isian selebar kartu di bawah label (teks panjang, pilihan, galeri)
    'tag' => 'label',    // 'div' bila isinya bukan satu isian (pilihan, galeri)
    'wajib' => false,
])
{{-- Satu baris isian: label dan penjelasan di kiri, isian di kanan (ditumpuk di bawah 1024px atau bila lebar). Galat di bawah isian. --}}
<div @class(['grid grid-cols-1 gap-3 px-5 py-4 sm:px-6', 'lg:grid-cols-[1fr_320px] lg:items-center lg:gap-6' => ! $lebar]) data-baris="{{ $nama }}">
    <div class="min-w-0">
        @if ($tag === 'label')
            <label for="isian-{{ $nama }}" class="block text-[14.5px] font-medium text-[#2B211A]">{{ $label }}@if ($wajib) <x-tanda-wajib />@endif</label>
        @else
            <span class="block text-[14.5px] font-medium text-[#2B211A]">{{ $label }}@if ($wajib) <x-tanda-wajib />@endif</span>
        @endif
        @if ($bantuan)
            <p class="m-0 mt-0.5 text-[12.5px] leading-snug text-[#8C7764]">{{ $bantuan }}</p>
        @endif
    </div>
    <div class="min-w-0">
        {{ $slot }}
        <p x-show="pesan(@js($nama))" x-text="pesan(@js($nama))" x-cloak data-galat class="m-0 mt-1.5 text-xs font-medium text-status-dirty"></p>
    </div>
</div>
