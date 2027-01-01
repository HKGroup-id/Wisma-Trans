@props([
    'model',             // nama properti Livewire, misalnya 'jenis'
    'pilihan' => [],     // [nilai => label]; nilai '' = semua (saringan tidak aktif)
    'label' => null,     // aria-label
    'kelas' => '',       // lebar, misalnya 'lg:w-[160px]'
    'hapus' => null,     // ekspresi wire:click tombol × (bawaan: kosongkan properti)
])
@php
    // Nilai sekarang dibaca dari komponen Livewire yang sedang dirender; setiap perubahan dirender ulang server
    $nilai = (string) (data_get(\Livewire\Livewire::current(), $model) ?? '');
    $pilihan = collect($pilihan)->mapWithKeys(fn ($l, $v) => [(string) $v => (string) $l])->all();
    $labelTerpilih = $pilihan[$nilai] ?? (reset($pilihan) ?: '');
    $aktif = $nilai !== '';
    $hapus ??= "\$set('{$model}', '')";
@endphp
{{-- Pengganti <select> saringan: panel bergaya wisma, tutup dengan klik di luar atau Esc, keyboard ↑ ↓ Enter --}}
<div x-data="pilihanSaring(@js(['model' => $model]))" @click.outside="tutup()" @keydown.escape="buka && (tutup(), $event.stopPropagation())"
     {{ $attributes->merge(['class' => trim('relative min-w-0 '.$kelas)]) }} data-pilihan="{{ $model }}">
    <button type="button" x-ref="tombol" @click="buka ? tutup() : bukaDaftar()"
            @keydown.arrow-down.prevent="gerak(1)" @keydown.arrow-up.prevent="gerak(-1)" @keydown.enter.prevent="buka ? pakai() : bukaDaftar()"
            aria-haspopup="listbox" :aria-expanded="buka.toString()" @if ($label) aria-label="{{ $label }}" @endif
            @class(['wt-input flex w-full min-w-0 items-center gap-2 text-left', '!border-brown-800 pr-9' => $aktif])>
        <span class="min-w-0 flex-1 truncate">{{ $labelTerpilih }}</span>
        @unless ($aktif)
            <svg class="flex-none text-ink-500 transition-transform duration-200" :class="buka && 'rotate-180'" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        @endunless
    </button>
    @if ($aktif)
        <button type="button" wire:click="{{ $hapus }}" aria-label="Hapus filter {{ strtolower($label ?? $model) }}" data-hapus-filter="{{ $model }}"
                class="absolute right-1.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded border-0 bg-transparent p-0 text-ink-500 hover:bg-cream-200 hover:text-ink-900 pointer-coarse:right-0 pointer-coarse:h-11 pointer-coarse:w-11">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
    @endif
    <div x-show="buka" x-cloak x-transition.opacity.duration.100ms
         class="absolute left-0 z-30 mt-1 max-h-[300px] min-w-full overflow-y-auto rounded-lg border border-cream-300 bg-white p-1.5 shadow-wt-lg">
        <ul x-ref="daftar" role="listbox" @if ($label) aria-label="{{ $label }}" @endif class="m-0 list-none p-0">
            @foreach ($pilihan as $v => $l)
                <li role="option" aria-selected="{{ $v === $nilai ? 'true' : 'false' }}" data-nilai="{{ $v }}" wire:key="pilihan-{{ $model }}-{{ $v }}"
                    @click="pilih(@js($v))" @mousemove="sorot = {{ $loop->index }}"
                    :class="sorot === {{ $loop->index }} && 'bg-cream-100'"
                    @class(['flex cursor-pointer items-center gap-2 whitespace-nowrap rounded-md px-3 py-2 text-sm text-ink-900 hover:bg-cream-100 pointer-coarse:py-2.5', 'font-semibold' => $v === $nilai])>
                    <span class="flex-1">{{ $l }}</span>
                    @if ($v === $nilai)
                        <svg class="flex-none text-clay-500" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
</div>
