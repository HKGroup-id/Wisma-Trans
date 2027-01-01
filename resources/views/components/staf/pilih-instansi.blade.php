@props([
    'model',                 // nama properti Livewire (id instansi; '' = semua/kosong)
    'instansi' => [],        // [id => ['nama' => ..., 'ket' => ?string]] (atau [id => nama])
    'semua' => false,        // baris "Semua instansi" di atas (mode saringan)
    'placeholder' => null,   // bawaan "Semua instansi" (semua) atau "Pilih instansi"
    'label' => 'Instansi',   // aria-label
    'wajib' => false,
    'galat' => false,        // true = is-invalid
    'hapus' => null,         // ekspresi wire:click tombol × saat ada pilihan (bawaan: kosongkan properti)
    'kelas' => '',
])
@php
    $nilai = (string) (data_get(\Livewire\Livewire::current(), $model) ?? '');
    $daftar = collect($instansi)->map(fn ($isi, $id) => [
        'v' => (string) $id,
        'n' => (string) (is_array($isi) ? $isi['nama'] : $isi),
        'k' => is_array($isi) ? ($isi['ket'] ?? null) : null,
    ])->values();
    $namaTerpilih = $daftar->firstWhere('v', $nilai)['n'] ?? null;
    $placeholder ??= $semua ? 'Semua instansi' : 'Pilih instansi';
    $hapus ??= "\$set('{$model}', '')";
    $idDaftar = 'daftar-instansi-'.str_replace('.', '-', $model);
@endphp
{{-- Kotak instansi yang bisa diketik: disaring di peramban; Enter memakai hasil yang disorot. HP: lembar bawah. --}}
<div x-data="pilihInstansi(@js(['model' => $model, 'daftar' => $daftar, 'semua' => (bool) $semua]))"
     @click.outside="!hp && buka && tutup()" @keydown.escape="buka && (tutup(), $event.stopPropagation())"
     {{ $attributes->merge(['class' => trim('relative min-w-0 '.$kelas)]) }} data-pilih-instansi="{{ $model }}">
    <div class="relative">
        <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
        <input type="text" x-ref="kotak" role="combobox" autocomplete="off" aria-autocomplete="list" aria-controls="{{ $idDaftar }}" :aria-expanded="buka.toString()"
               aria-label="{{ $label }}" @if ($wajib) aria-required="true" @endif
               placeholder="{{ $namaTerpilih ?? $placeholder }}" value="{{ $namaTerpilih }}"
               :value="buka && !hp ? q : (terpilih ? terpilih.n : '')" :placeholder="terpilih ? terpilih.n : @js($placeholder)"
               :readonly="window.matchMedia('(max-width: 639.98px)').matches"
               @focus="!window.matchMedia('(max-width: 639.98px)').matches && bukaDaftar()" @click="bukaDaftar()"
               @input="ketik($event.target.value)"
               @keydown.arrow-down.prevent="gerak(1)" @keydown.arrow-up.prevent="gerak(-1)" @keydown.enter.prevent="buka ? pakai() : bukaDaftar()"
               @class(['wt-input w-full min-w-0 cursor-pointer pl-9 pr-9 read-only:!bg-cream-50 read-only:!text-ink-900', '!border-brown-800' => $nilai !== '', 'is-invalid' => $galat])
               :class="buka && !hp ? '!border-clay-500 shadow-[0_0_0_3px_rgba(181,113,74,.16)] cursor-text' : 'placeholder:!text-ink-900 placeholder:!opacity-100'">
        {{-- ×: hapus ketikan (peramban), atau kosongkan pilihan (server) --}}
        <button type="button" x-show="buka && !hp && q !== ''" x-cloak @click="q = ''; sorot = 0; $refs.kotak.focus()" aria-label="Hapus ketikan"
                class="absolute right-1.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded border-0 bg-transparent p-0 text-ink-500 hover:bg-cream-200 hover:text-ink-900 pointer-coarse:right-0 pointer-coarse:h-11 pointer-coarse:w-11">
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
        @if ($nilai !== '')
            <button type="button" x-show="!(buka && !hp && q !== '')" wire:click="{{ $hapus }}" aria-label="Hapus filter instansi" data-hapus-filter="{{ $model }}"
                    class="absolute right-1.5 top-1/2 flex h-7 w-7 -translate-y-1/2 items-center justify-center rounded border-0 bg-transparent p-0 text-ink-500 hover:bg-cream-200 hover:text-ink-900 pointer-coarse:right-0 pointer-coarse:h-11 pointer-coarse:w-11">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        @else
            <svg class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-ink-500" x-show="!(buka && !hp && q !== '')" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        @endif
    </div>

    {{-- Laptop: panel di bawah kotak. HP: lapisan gelap + lembar bawah dengan kolom cari sendiri --}}
    <div x-show="buka" x-cloak @click.self="tutup()" class="max-sm:fixed max-sm:inset-0 max-sm:z-[380] max-sm:flex max-sm:items-end max-sm:bg-[rgba(43,33,26,.45)]">
        <div class="w-full overflow-hidden border border-cream-300 bg-white shadow-wt-lg max-sm:max-h-[85dvh] max-sm:rounded-t-[22px] max-sm:border-0 max-sm:bg-cream-50 max-sm:pb-[max(12px,env(safe-area-inset-bottom))] sm:absolute sm:left-0 sm:z-30 sm:mt-1 sm:min-w-full sm:w-max sm:max-w-[min(420px,90vw)] sm:rounded-lg"
             role="dialog" :aria-modal="hp.toString()" aria-label="Pilih instansi">
            <div class="px-4 pt-2.5 sm:hidden">
                <div class="mx-auto h-1 w-10 rounded-full bg-cream-300" aria-hidden="true"></div>
                <div class="mt-2.5 flex items-center justify-between gap-3">
                    <span class="font-display text-[15px] font-bold text-ink-900">Pilih instansi</span>
                    <button type="button" @click="tutup()" class="wt-sentuh border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600">Tutup</button>
                </div>
                <div class="relative mt-2">
                    <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
                    <input type="search" x-ref="cariHp" :value="q" @input="ketik($event.target.value)" autocomplete="off" placeholder="Cari instansi" aria-label="Cari instansi"
                           @keydown.arrow-down.prevent="gerak(1)" @keydown.arrow-up.prevent="gerak(-1)" @keydown.enter.prevent="pakai()"
                           class="wt-input w-full pl-9 [&::-webkit-search-cancel-button]:appearance-none">
                </div>
            </div>
            <ul x-ref="daftar" id="{{ $idDaftar }}" role="listbox" aria-label="{{ $label }}" class="m-0 max-h-[300px] list-none overflow-y-auto p-1.5 max-sm:max-h-[55dvh] max-sm:px-3">
                <template x-for="(d, i) in tampil" :key="d.v">
                    <li role="option" :aria-selected="(d.v === nilai).toString()" @click="pilih(d.v)" @mousemove="sorot = i"
                        class="flex cursor-pointer items-center gap-2 rounded-md px-3 py-2 text-sm text-ink-900 pointer-coarse:py-2.5"
                        :class="[sorot === i && 'bg-cream-100', d.v === nilai && 'font-semibold']">
                        <span class="min-w-0 flex-1">
                            <span class="block truncate"><template x-for="(b, j) in bagian(d.n)" :key="j"><span :class="b.m && 'rounded-sm bg-[rgba(232,172,69,.35)] font-semibold'" x-text="b.t"></span></template></span>
                            <span x-show="d.k" class="block truncate text-[11.5px] font-normal text-ink-500" x-text="d.k"></span>
                        </span>
                        <svg x-show="d.v === nilai" class="flex-none text-clay-500" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                        <span x-show="sorot === i && d.v !== nilai" class="flex-none text-[11px] font-normal text-ink-500 max-sm:hidden">Enter</span>
                    </li>
                </template>
                <li x-show="!cocok.length && q.trim() !== ''" class="px-3 py-3 text-sm text-ink-500" x-text="'Tidak ada instansi bernama &quot;' + q.trim() + '&quot;.'"></li>
            </ul>
            <div class="border-t border-cream-200 px-3.5 py-2 text-[11px] text-ink-500 max-sm:px-4" x-text="cocok.length + ' dari ' + daftar.length + ' instansi · ↑↓ pilih, Enter pakai'"></div>
        </div>
    </div>
</div>
