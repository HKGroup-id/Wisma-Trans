@props([
    'tahun' => [],     // pilihan tahun, terbaru dulu
    'galat' => false,  // isian bergalat (aria-invalid + bingkai merah)
    'awal' => [],      // ['tgl' => '12', 'bln' => '4', 'thn' => '1995']: teks tombol sebelum Alpine aktif
])
{{--
    Pemilih tanggal lahir di halaman Profil: tiga tombol (Tgl, Bulan, Tahun) yang masing-masing membuka panel kisi,
    pengganti <select> bawaan peramban. Nilai dibaca dan ditulis langsung ke $wire.lahirTanggal/lahirBulan/lahirTahun.
    Tanggal ditulis tanpa permintaan (seperti wire:model); bulan dan tahun langsung ke server supaya tanggal yang tidak
    ada (31 April, 29 Februari bukan kabisat) dipotong Profil::updated. Jumlah hari di panel dihitung di peramban.
    Setelah memilih, panel berikutnya yang masih kosong terbuka otomatis. Keyboard: panah berpindah, Enter memilih,
    Esc menutup.
--}}
@php
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $tombol = 'wt-input flex w-full items-center gap-1.5 pl-3 pr-2.5 text-left';
    $opsi = 'flex items-center justify-center rounded-lg border-0 text-sm tabular-nums transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-clay-500 focus-visible:ring-offset-1 focus-visible:ring-offset-cream-50';
    $panel = 'absolute top-[calc(100%+6px)] z-[60] w-[min(100%,312px)] rounded-xl border border-cream-300 bg-cream-50 p-2.5 shadow-wt-lg';
@endphp
<div x-data="{
        buka: null,
        singkat: @js(array_values(\App\Livewire\Tamu\Profil::BULAN)),
        panjang: @js(array_values($bulan)),
        tahun: @js(array_values($tahun)),
        kolom: { tgl: 7, bln: 3, thn: 4 },
        model: { tgl: 'lahirTanggal', bln: 'lahirBulan', thn: 'lahirTahun' },
        nilai(j) { return String(this.$wire[this.model[j]] ?? ''); },
        get jumlahHari() {
            const b = +this.nilai('bln');
            return b ? new Date(+this.nilai('thn') || 2000, b, 0).getDate() : 31;
        },
        get adaIsi() { return ['tgl', 'bln', 'thn'].some((j) => this.nilai(j) !== ''); },
        teks(j) {
            const v = this.nilai(j);
            if (v === '') return '';
            return j === 'bln' ? this.singkat[+v - 1] : v;
        },
        bukaPanel(j) {
            if (this.buka === j) return this.tutup(j);
            this.buka = j;
            // x-show bertransisi baru menampilkan panel pada frame berikutnya; fokus dan gulir setelahnya
            const fokuskan = () => {
                if (this.buka !== j) return;
                const p = this.$refs['panel-' + j];
                const sasaran = p.querySelector('[aria-selected=true]')
                    ?? (j === 'thn' ? p.querySelector('[data-nilai=\'' + (new Date().getFullYear() - 30) + '\']') : null)
                    ?? p.querySelector('[role=option]');
                sasaran?.scrollIntoView({ block: 'center' });
                sasaran?.focus({ preventScroll: true });
            };
            requestAnimationFrame(() => requestAnimationFrame(fokuskan));
        },
        tutup(j, fokus = true) {
            this.buka = null;
            if (fokus && j) this.$refs['tombol-' + j].focus();
        },
        pilih(j, v) {
            v = String(v);
            if (j === 'tgl') this.$wire.lahirTanggal = v;
            else this.$wire.set(this.model[j], v);
            // Lanjut ke bagian berikutnya yang masih kosong
            const urutan = { tgl: ['bln', 'thn'], bln: ['thn'], thn: [] }[j].find((k) => this.nilai(k) === '');
            this.tutup(j, ! urutan);
            if (urutan) this.$nextTick(() => this.bukaPanel(urutan));
        },
        kosongkan() {
            this.$wire.lahirTanggal = '';
            this.$wire.lahirBulan = '';
            this.$wire.set('lahirTahun', '');
            this.buka = null;
        },
        geser(e, j) {
            const daftar = [...this.$refs['panel-' + j].querySelectorAll('[role=option]')];
            const i = daftar.indexOf(document.activeElement);
            const langkah = { ArrowRight: 1, ArrowLeft: -1, ArrowDown: this.kolom[j], ArrowUp: -this.kolom[j], Home: -999, End: 999 }[e.key];
            if (langkah === undefined || i < 0) return;
            e.preventDefault();
            const k = Math.min(daftar.length - 1, Math.max(0, i + langkah));
            daftar[k].focus();
            daftar[k].scrollIntoView({ block: 'nearest' });
        },
     }"
     @click.outside="buka = null"
     {{-- Tab keluar menutup panel; fokus yang hilang karena panel disembunyikan (relatedTarget null) diabaikan --}}
     @focusout="$event.relatedTarget && ! $el.contains($event.relatedTarget) && (buka = null)"
     @keydown.escape="buka && (tutup(buka), $event.stopPropagation())"
     {{ $attributes->merge(['class' => 'min-w-0']) }} data-tanggal-lahir>
    <div class="flex items-baseline justify-between gap-2">
        <span id="label-lahir" class="wt-field-label">Tanggal lahir <span class="font-normal normal-case tracking-normal text-ink-500">(opsional)</span></span>
        <button type="button" x-show="adaIsi" x-cloak @click="kosongkan()" class="wt-sentuh pointer-coarse:-my-3 border-0 bg-transparent p-0 text-[13px] text-ink-500 underline sm:text-xs underline-offset-2 hover:text-clay-600" data-kosongkan-lahir>Kosongkan</button>
    </div>

    <div class="relative grid grid-cols-[minmax(0,1fr)_minmax(0,1.6fr)_minmax(0,1.2fr)] gap-2" role="group" aria-labelledby="label-lahir">
        @foreach (['tgl' => ['Tgl', 'Tanggal lahir'], 'bln' => ['Bulan', 'Bulan lahir'], 'thn' => ['Tahun', 'Tahun lahir']] as $j => [$placeholder, $aria])
            <button type="button" id="lahir-{{ $j }}" x-ref="tombol-{{ $j }}" @click="bukaPanel('{{ $j }}')" @keydown.arrow-down.prevent="bukaPanel('{{ $j }}')"
                    aria-haspopup="listbox" :aria-expanded="buka === '{{ $j }}'" aria-label="{{ $aria }}" aria-controls="panel-lahir-{{ $j }}"
                    @if ($galat) aria-invalid="true" @if ($j === 'tgl') aria-describedby="galat-lahir" @endif @endif
                    class="{{ $tombol }}" :class="buka === '{{ $j }}' && '!border-clay-500 shadow-[0_0_0_3px_rgba(181,113,74,.16)]'" data-pilih-lahir="{{ $j }}">
                <span class="min-w-0 flex-1 truncate tabular-nums" :class="teks('{{ $j }}') ? 'text-ink-900' : 'text-ink-500'" x-text="teks('{{ $j }}') || '{{ $placeholder }}'">{{ filled($awal[$j] ?? null) ? ($j === 'bln' ? \App\Livewire\Tamu\Profil::BULAN[(int) $awal[$j]] ?? '' : $awal[$j]) : $placeholder }}</span>
                <svg class="flex-none text-ink-500 transition-transform duration-200" :class="buka === '{{ $j }}' && 'rotate-180 text-clay-600'" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
            </button>
        @endforeach

        @php
            $transisi = 'x-transition:enter="transition duration-150 ease-wt" x-transition:enter-start="-translate-y-1 opacity-0" x-transition:enter-end="translate-y-0 opacity-100" x-transition:leave="transition duration-100 ease-wt" x-transition:leave-end="opacity-0"';
        @endphp

        {{-- Panel tanggal: kisi 7 kolom, sebanyak hari pada bulan terpilih --}}
        <div wire:ignore x-show="buka === 'tgl'" x-cloak {!! $transisi !!} class="{{ $panel }} left-0">
            <div class="mb-2 flex items-baseline justify-between px-1">
                <span class="text-[11px] font-semibold uppercase tracking-[.12em] text-ink-500">Tanggal</span>
                <span class="text-xs text-ink-500" x-text="nilai('bln') ? panjang[+nilai('bln') - 1] + ' ' + nilai('thn') : ''"></span>
            </div>
            <div id="panel-lahir-tgl" x-ref="panel-tgl" role="listbox" aria-label="Tanggal lahir" class="grid grid-cols-7 gap-1" @keydown="geser($event, 'tgl')">
                <template x-for="h in jumlahHari" :key="h">
                    <button type="button" role="option" :data-nilai="h" :aria-selected="nilai('tgl') === String(h)" @click="pilih('tgl', h)" x-text="h"
                            class="{{ $opsi }} h-9" :class="nilai('tgl') === String(h) ? 'bg-clay-500 font-bold text-cream-50' : 'bg-transparent text-ink-900 hover:bg-cream-200'"></button>
                </template>
            </div>
        </div>

        {{-- Panel bulan: kisi 3 x 4 --}}
        <div wire:ignore x-show="buka === 'bln'" x-cloak {!! $transisi !!} class="{{ $panel }} inset-x-0 mx-auto">
            <div class="mb-2 px-1 text-[11px] font-semibold uppercase tracking-[.12em] text-ink-500">Bulan</div>
            <div id="panel-lahir-bln" x-ref="panel-bln" role="listbox" aria-label="Bulan lahir" class="grid grid-cols-3 gap-1.5" @keydown="geser($event, 'bln')">
                <template x-for="(b, i) in singkat" :key="i">
                    <button type="button" role="option" :data-nilai="i + 1" :aria-selected="nilai('bln') === String(i + 1)" :aria-label="panjang[i]" @click="pilih('bln', i + 1)" x-text="b"
                            class="{{ $opsi }} h-10" :class="nilai('bln') === String(i + 1) ? 'bg-clay-500 font-bold text-cream-50' : 'bg-cream-100 text-ink-900 hover:bg-cream-200'"></button>
                </template>
            </div>
        </div>

        {{-- Panel tahun: kisi 4 kolom bergulir, dibuka di tahun terpilih (atau sekitar 30 tahun lalu) --}}
        <div wire:ignore x-show="buka === 'thn'" x-cloak {!! $transisi !!} class="{{ $panel }} right-0">
            <div class="mb-2 px-1 text-[11px] font-semibold uppercase tracking-[.12em] text-ink-500">Tahun</div>
            <div id="panel-lahir-thn" x-ref="panel-thn" role="listbox" aria-label="Tahun lahir" class="-mr-1 grid max-h-[220px] grid-cols-4 gap-1 overflow-y-auto overscroll-contain pr-1" @keydown="geser($event, 'thn')" data-pilihan-tahun="{{ implode(',', $tahun) }}">
                <template x-for="t in tahun" :key="t">
                    <button type="button" role="option" :data-nilai="t" :aria-selected="nilai('thn') === String(t)" @click="pilih('thn', t)" x-text="t"
                            class="{{ $opsi }} h-9" :class="nilai('thn') === String(t) ? 'bg-clay-500 font-bold text-cream-50' : 'bg-transparent text-ink-900 hover:bg-cream-200'"></button>
                </template>
            </div>
        </div>
    </div>
    <x-galat-isian nama="lahir" />
</div>
