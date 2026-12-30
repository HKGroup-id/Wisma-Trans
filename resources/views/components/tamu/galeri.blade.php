@props(['tipe', 'tautan' => null, 'layarPenuh' => false, 'otomatis' => false, 'zoom' => false, 'titikHp' => null])
{{-- Foto tipe kamar (atau aula: model dengan photoUrls() dan name) yang bisa digeser. Tanpa foto: panel pengganti bernama tipe.
     tautan: foto menjadi tautan (kartu daftar); layarPenuh: ketuk foto untuk galeri layar penuh (halaman detail).
     Panah berputar (foto terakhir -> pertama). otomatis: foto berganti sendiri tiap 5 detik tanpa henti; berhenti sementara saat
     disorot/difokus atau galeri layar penuh terbuka, berhenti seterusnya setelah tamu menggeser sendiri, dan tidak berjalan
     bila pengguna memilih kurangi gerakan. zoom: foto membesar halus saat kartu induk (group/kartu) disorot.
     Lebih dari 6 foto: penanda "1/12" menggantikan deretan titik. --}}
@php
    $foto = $tipe->photoUrls();
    $n = count($foto);
    $kelasFoto = Arr::toCssClasses(['h-full w-full object-cover',
        'motion-safe:transition-transform motion-safe:duration-500 motion-safe:ease-wt motion-safe:group-hover/kartu:scale-[1.04]' => $zoom]);
@endphp
<div x-data="{
        i: 0, n: {{ $n }}, layar: false, jeda: false, berhenti: false, titik: {{ $titikHp ? min($n, (int) $titikHp) : 0 }},
        {{-- Titik HP meluncur (gaya Instagram): satu titik per foto dalam deret yang dipotong selebar jendela `titik`;
             awal jendela s mengikuti foto aktif dan deret digeser halus, jadi setiap geser foto titiknya ikut bergerak.
             ukuranTitik satu sumber lebar (px): aktif 16, biasa 6, tepi/di luar jendela 4; jarak antartitik 6 (gap-1.5) --}}
        get awalTitik() { return this.n <= this.titik ? 0 : Math.min(Math.max(this.i - Math.floor(this.titik / 2), 0), this.n - this.titik); },
        ukuranTitik(j) {
            const s = this.awalTitik, akhir = s + this.titik - 1;
            if (j === this.i) return 16;
            if (j < s || j > akhir || (j === s && s > 0) || (j === akhir && akhir < this.n - 1)) return 4;
            return 6;
        },
        kelasTitik(j) { return { 16: 'h-1.5 w-4 opacity-100', 6: 'h-1.5 w-1.5 opacity-60', 4: 'h-1 w-1 opacity-50' }[this.ukuranTitik(j)]; },
        get geserTitik() { let x = 0; for (let j = 0; j < this.awalTitik; j++) x += this.ukuranTitik(j) + 6; return x; },
        get lebarJendela() { let x = -6; for (let j = this.awalTitik; j < this.awalTitik + this.titik; j++) x += this.ukuranTitik(j) + 6; return x; },
        putar(k) { return ((k % this.n) + this.n) % this.n; },
        ke(k) { const el = this.$refs.jalur; if (el) el.scrollTo({ left: el.clientWidth * this.putar(k), behavior: 'smooth' }); },
        geserLayar(d) { const el = this.$refs.jalurLayar; if (el) el.scrollTo({ left: el.clientWidth * this.putar(this.i + d), behavior: 'smooth' }); },
        bukaLayar() { this.layar = true; this.$nextTick(() => { const el = this.$refs.jalurLayar; if (el) el.scrollLeft = el.clientWidth * this.i; }); },
        mulai() {
            if (this.n < 2 || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            setInterval(() => { if (! this.jeda && ! this.berhenti && ! this.layar && ! document.hidden) this.ke(this.i + 1); }, 5000);
        },
     }"
     @if ($otomatis) x-init="mulai()" @mouseenter="jeda = true" @mouseleave="jeda = false" @focusin="jeda = true" @focusout="jeda = false" @touchstart.passive="berhenti = true" data-otomatis @endif
     {{ $attributes->merge(['class' => 'group/galeri relative isolate overflow-hidden bg-brown-800']) }}>
    @if ($n)
        <div x-ref="jalur" @scroll.debounce.60ms="i = Math.round($el.scrollLeft / $el.clientWidth)"
             class="flex h-full snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @foreach ($foto as $url)
                @if ($tautan)
                    <a href="{{ $tautan }}" class="block h-full w-full flex-none snap-center overflow-hidden max-md:relative max-md:outline-none max-md:after:pointer-events-none max-md:after:absolute max-md:after:inset-0 max-md:after:z-[1] max-md:focus-visible:after:shadow-[inset_0_0_0_3px_var(--color-sand-300)]" tabindex="{{ $loop->first ? 0 : -1 }}" aria-label="Lihat detail {{ $tipe->name }}">
                        <img src="{{ $url }}" alt="Foto {{ $tipe->name }} {{ $loop->iteration }}" loading="lazy" class="{{ $kelasFoto }}">
                    </a>
                @elseif ($layarPenuh)
                    <button type="button" @click="bukaLayar()" class="block h-full w-full flex-none snap-center border-0 bg-transparent p-0 max-md:relative max-md:outline-none max-md:after:pointer-events-none max-md:after:absolute max-md:after:inset-0 max-md:after:z-[1] max-md:focus-visible:after:shadow-[inset_0_0_0_3px_var(--color-sand-300)]" aria-label="Lihat foto {{ $loop->iteration }} layar penuh">
                        <img src="{{ $url }}" alt="Foto {{ $tipe->name }} {{ $loop->iteration }}" @unless ($loop->first) loading="lazy" @endunless class="h-full w-full object-cover">
                    </button>
                @else
                    <img src="{{ $url }}" alt="Foto {{ $tipe->name }} {{ $loop->iteration }}" loading="lazy" class="h-full w-full flex-none snap-center object-cover">
                @endif
            @endforeach
        </div>
        {{-- Lapisan tambahan dari pemakai (misalnya nama tipe di atas foto kartu HP), di bawah titik dan panah --}}
        {{ $slot }}

        @if ($n > 1)
            {{-- Panah muncul saat disorot (layar lebar); di ponsel cukup digeser --}}
            @foreach ([['kiri', -1, 'left-2', 'Foto sebelumnya'], ['kanan', 1, 'right-2', 'Foto berikutnya']] as [$ikon, $arah, $posisi, $label])
                <button type="button" @click.prevent="ke(i + {{ $arah }})" aria-label="{{ $label }}"
                        class="absolute {{ $posisi }} top-1/2 z-10 hidden h-9 w-9 pointer-coarse:h-11 pointer-coarse:w-11 -translate-y-1/2 items-center justify-center rounded-full border-0 bg-[rgba(255,253,246,.92)] text-brown-800 opacity-0 pointer-coarse:opacity-100 shadow-wt-xs transition group-hover/galeri:opacity-100 sm:flex">
                    <x-tamu.ikon :nama="$ikon" ukuran="18" />
                </button>
            @endforeach
            @if ($titikHp)
                {{-- titikHp: di bawah md paling banyak N titik terlihat di kanan bawah, menggantikan penghitung. Lebih banyak foto dari titik:
                     deret meluncur (geserTitik), titik tepi mengecil bila masih ada foto di luar jendela --}}
                <div class="pointer-events-none absolute bottom-4 right-[18px] z-10 overflow-hidden transition-[width] motion-reduce:transition-none md:hidden"
                     :style="'width: ' + lebarJendela + 'px'" aria-hidden="true" data-titik-hp>
                    <div class="flex items-center gap-1.5 transition-transform motion-reduce:transition-none" :style="'transform: translateX(-' + geserTitik + 'px)'">
                        @for ($k = 0; $k < $n; $k++)
                            <span class="flex-none rounded-full bg-cream-50 transition-all motion-reduce:transition-none" :class="kelasTitik({{ $k }})"></span>
                        @endfor
                    </div>
                </div>
            @endif
            @if ($layarPenuh || $n > 6)
                <span @class(['pointer-events-none absolute bottom-3 right-3 z-10 rounded-full bg-[rgba(40,27,18,.72)] px-2.5 py-1 text-xs font-semibold tabular-nums text-cream-50', 'max-md:hidden' => $titikHp]) x-text="(i + 1) + '/' + n"></span>
            @else
                <div @class(['pointer-events-none absolute inset-x-0 bottom-2.5 z-10 flex justify-center gap-1.5', 'max-md:hidden' => $titikHp])>
                    @for ($k = 0; $k < $n; $k++)
                        <span class="h-1.5 rounded-full bg-cream-50 transition-all" :class="i === {{ $k }} ? 'w-4 opacity-100' : 'w-1.5 opacity-60'"></span>
                    @endfor
                </div>
            @endif
        @endif
        @if ($layarPenuh)
            <button type="button" @click="bukaLayar()" aria-label="Lihat foto layar penuh"
                    class="absolute right-3 top-3 z-10 flex h-9 w-9 items-center justify-center rounded-full border-0 bg-[rgba(40,27,18,.6)] text-cream-50 hover:bg-[rgba(40,27,18,.8)]">
                <x-tamu.ikon nama="perbesar" ukuran="16" />
            </button>

            {{-- Galeri layar penuh --}}
            <x-tamu.galeri-layar-penuh :tipe="$tipe" :foto="$foto" />
        @endif
    @else
        @if ($tautan)<a href="{{ $tautan }}" class="block h-full hover:no-underline" aria-label="Lihat detail {{ $tipe->name }}">@endif
        <div class="flex h-full flex-col items-center justify-center gap-3 bg-[radial-gradient(circle_at_30%_20%,rgba(228,185,143,.22),transparent_55%),radial-gradient(circle_at_80%_90%,rgba(181,113,74,.30),transparent_50%)] text-sand-300">
            <span class="flex h-16 w-16 items-center justify-center rounded-full border border-[rgba(228,185,143,.4)]">
                <x-tamu.ikon nama="kasur" ukuran="28" />
            </span>
            <span class="px-4 text-center font-display text-[11px] font-semibold uppercase tracking-[.28em] text-[rgba(242,235,220,.82)]">{{ $tipe->name }}</span>
        </div>
        @if ($tautan)</a>@endif
        {{ $slot }}
    @endif
</div>
