@props([
    'name' => 'bank',
    'nilai' => '',
    'galat' => false,
    'id' => 'pilih-bank',
    'wajib' => false,
])
{{--
    Pilihan bank tujuan pengembalian dana: tombol berlogo, panel dengan pencarian dan navigasi keyboard
    (resources/js/pilih-bank.js). Nilai dikirim lewat input tersembunyi; induk menerima event "bank-dipilih".
--}}
<div {{ $attributes->merge(['class' => 'relative']) }} x-data="pilihBank(@js(['daftar' => \App\Services\Keuangan\PengembalianDana::daftarBank(), 'nilai' => $nilai]))"
     @click.outside="tutup(false)" data-pilih-bank>
    <input type="hidden" name="{{ $name }}" :value="nilai" value="{{ $nilai }}" @if ($wajib) aria-required="true" @endif>

    <button type="button" x-ref="tombol" id="{{ $id }}-tombol" @click="buka ? tutup() : bukaPanel()"
            @keydown.arrow-down.prevent="bukaPanel()" @keydown.arrow-up.prevent="bukaPanel()"
            aria-haspopup="listbox" :aria-expanded="buka.toString()" aria-expanded="false" aria-controls="{{ $id }}-daftar" @if ($wajib) aria-required="true" @endif
            @class(['wt-input flex h-11 w-full items-center gap-2.5 text-left', 'is-invalid' => $galat])
            :class="buka && 'border-clay-500 shadow-[0_0_0_3px_rgba(181,113,74,.16)]'">
        <template x-if="terpilih">
            <span class="flex h-7 w-11 flex-none items-center justify-center rounded border border-cream-300 bg-white px-1">
                <template x-if="terpilih.logo"><img :src="terpilih.logo" alt="" class="max-h-4 max-w-full object-contain"></template>
                <template x-if="! terpilih.logo"><span class="font-display text-[11px] font-bold text-clay-600" x-text="terpilih.inisial"></span></template>
            </span>
        </template>
        <span class="min-w-0 flex-1 truncate" :class="terpilih ? 'font-semibold text-ink-900' : 'text-ink-500'" x-text="terpilih ? terpilih.kode : 'Pilih bank'">{{ $nilai ?: 'Pilih bank' }}</span>
        <svg class="flex-none text-ink-500 transition-transform duration-150" :class="buka && 'rotate-180'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
    </button>

    <div x-show="buka" x-cloak x-transition.opacity.duration.150ms
         class="absolute inset-x-0 top-[calc(100%+6px)] z-40 overflow-hidden rounded-lg border border-cream-300 bg-cream-50 shadow-wt-lg sm:right-auto sm:w-[340px]">
        <div class="border-b border-cream-300 p-2">
            <label class="relative block">
                <span class="sr-only">Cari bank</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                <input type="text" x-ref="cari" x-model="kata" @input="ketik()" @keydown="tombolCari($event)" placeholder="Cari nama bank"
                       role="combobox" aria-autocomplete="list" aria-controls="{{ $id }}-daftar" :aria-expanded="buka.toString()"
                       :aria-activedescendant="aktif >= 0 ? '{{ $id }}-opsi-' + aktif : null" autocomplete="off"
                       class="wt-input h-10 pl-9 text-sm">
            </label>
        </div>
        <ul x-ref="daftar" id="{{ $id }}-daftar" role="listbox" aria-label="Bank tujuan" class="m-0 max-h-[280px] list-none overflow-y-auto p-1.5">
            <li x-show="hasil.length === 0" class="px-2.5 py-2 text-xs text-ink-500" role="presentation">Bank tidak ditemukan.</li>
            <template x-for="(b, i) in hasil" :key="b.kode">
                <li :id="'{{ $id }}-opsi-' + i" :data-indeks="i" role="option" :aria-selected="(nilai === b.kode).toString()"
                    @click="pilih(b.kode)" @mouseenter="aktif = i"
                    class="flex cursor-pointer items-center gap-3 rounded-md px-2.5 py-2"
                    :class="aktif === i && 'bg-cream-200'">
                    <span class="flex h-8 w-12 flex-none items-center justify-center rounded border border-cream-300 bg-white px-1">
                        <template x-if="b.logo"><img :src="b.logo" alt="" loading="lazy" class="max-h-[18px] max-w-full object-contain"></template>
                        <template x-if="! b.logo"><span class="font-display text-[12px] font-bold text-clay-600" x-text="b.inisial"></span></template>
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-sm font-semibold leading-tight text-ink-900" x-text="b.kode"></span>
                        <span class="block truncate text-xs text-ink-500" x-text="b.nama"></span>
                    </span>
                    <svg x-show="nilai === b.kode" class="flex-none text-clay-600" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                </li>
            </template>
        </ul>
    </div>
</div>
