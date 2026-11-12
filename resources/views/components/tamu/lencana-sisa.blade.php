@props([
    'sisa' => null,   // sisa kamar nyata untuk tanggal yang dipilih (KetersediaanKamar); null bila tanggal belum dipilih
])
{{-- Penanda kamar hampir habis: "Tinggal 1 kamar!" / "Tinggal 2 kamar!", atau "Penuh" bila 0. Tanpa tanggal atau sisa ≥ 3: tidak tampil. --}}
@if ($sisa === 0)
    <span {{ $attributes->merge(['class' => 'inline-flex flex-none items-center whitespace-nowrap rounded-full bg-cream-200 px-2 py-0.5 text-[11px] font-bold leading-4 text-ink-500']) }} data-lencana-sisa="0">Penuh</span>
@elseif ($sisa !== null && $sisa >= 1 && $sisa <= 2)
    <span {{ $attributes->merge(['class' => 'inline-flex flex-none items-center whitespace-nowrap rounded-full bg-[rgba(212,81,74,.1)] px-2 py-0.5 text-[11px] font-bold leading-4 text-status-dirty']) }} data-lencana-sisa="{{ $sisa }}">Tinggal {{ $sisa }} kamar!</span>
@endif
