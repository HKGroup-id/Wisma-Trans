@props([
    'name' => null,        // nama isian formulir biasa (nilai Y-m-d)
    'value' => null,       // nilai awal Y-m-d (Livewire: dari properti wire:model)
    'min' => null,         // tanggal paling awal (Y-m-d)
    'max' => null,         // tanggal paling akhir (Y-m-d)
    'disabled' => false,
    'required' => false,
    'wajib' => false,
    'label' => null,       // label aksesibilitas
    'id' => null,          // id isian tampil (untuk <label for>)
    'kosong' => false,     // boleh dikosongkan (penyaring)
    'kirim' => false,      // kirim formulir induk setiap tanggal berubah (penyaring GET)
    'placeholder' => 'dd/mm/yyyy',
    'kelasIsian' => '',    // kelas tambahan isian tampil (misalnya h-11, is-invalid)
    'panjang' => false,    // tampil "Rab, 6 Jan 2027" (tanpa nama hari di kanan), dipilih lewat kalender
    'tutup' => [],         // tanggal Y-m-d yang tidak bisa dipilih (misalnya tanggal aula yang sudah dipesan)
])
{{--
    Input tanggal bersama (resources/js/input-tanggal.js, flatpickr): tampil dd/mm/yyyy dengan nama hari di kanan dan ikon
    kalender di kiri; yang dikirim tetap Y-m-d lewat input asli (wire:model / wire:model.live / x-model diteruskan ke sana).
    Sebelum skrip jalan, tampilan dd/mm/yyyy dirender server di tempat yang sama.
--}}
@php
    $wire = $attributes->whereStartsWith('wire:model');
    $xmodel = $attributes->whereStartsWith('x-model');
    $pemicu = $attributes->filter(fn ($v, $k) => str_starts_with($k, '@') || str_starts_with($k, 'x-on:'));
    $tgl = filled($value) ? rescue(fn () => \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', substr((string) $value, 0, 10)), null, false) : null;
    $kelas = trim('wt-input wt-isian-tanggal tabular-nums '.$kelasIsian);
    $galatServer = str_contains($kelasIsian, 'is-invalid');
@endphp
<div x-data="inputTanggal(@js(['hari' => $panjang ? '' : ($tgl?->translatedFormat('l') ?? ''), 'panjang' => $panjang, 'kelas' => $kelas, 'placeholder' => $placeholder, 'label' => $label, 'id' => $id,
        'kosong' => $kosong, 'kirim' => $kirim, 'wire' => $wire->first(), 'model' => $xmodel->first()]))"
     data-min="{{ $min }}" data-max="{{ $max }}" data-tutup="{{ json_encode(array_values($tutup)) }}" data-nonaktif="{{ $disabled ? '1' : '0' }}" data-input-tanggal
     {{ $attributes->whereDoesntStartWith(['wire:model', 'x-model', '@', 'x-on:'])->merge(['class' => 'relative min-w-0']) }}>
    <div wire:ignore class="relative">
        <svg class="pointer-events-none absolute left-3 top-1/2 z-[1] -translate-y-1/2 text-clay-600" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4.5" width="18" height="16.5" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/></svg>
        <input type="hidden" x-ref="isian" @if ($name) name="{{ $name }}" @endif value="{{ $tgl?->toDateString() }}" @disabled($disabled) @if ($wajib || $required) aria-required="true" @endif {{ $wire }} {{ $xmodel }} {{ $pemicu }}>
        {{-- Tampilan sebelum skrip jalan; diganti isian flatpickr --}}
        <input type="text" x-ref="tampil" value="{{ $panjang ? $tgl?->translatedFormat('D, j M Y') : $tgl?->format('d/m/Y') }}" placeholder="{{ $placeholder }}" readonly tabindex="-1" @disabled($disabled) @if ($wajib || $required) aria-required="true" @endif
               @if ($label) aria-label="{{ $label }}" @endif class="{{ $kelas }}" data-tanggal-tampil>
        <span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[12px] text-ink-500" x-text="hari" data-hari-tampil>{{ $panjang ? '' : $tgl?->translatedFormat('l') }}</span>
    </div>
    <p x-show="galat" x-text="galat" x-cloak class="m-0 mt-1 text-[11px] font-medium text-status-dirty" role="alert" data-galat-tanggal></p>
</div>
