@props(['tipe'])
{{-- Galeri halaman detail tipe kamar (tipe dengan foto; tanpa foto halaman memakai foto bangunan).
     HP: satu foto 4/3 yang bisa digeser dengan penanda "1/13". Tablet (sm): tinggi 320px, satu foto besar dan dua kecil.
     Desktop (lg): tinggi 400px, grid 2fr 1fr 1fr dua baris, satu foto besar dan empat kecil. Foto kecil terakhir diberi lapisan
     "Lihat semua foto (n)". Foto lebih sedikit: 1 besar + 2 kecil (3–4 foto), 1 besar + 1 kecil (2 foto), atau satu foto.
     Klik foto mana pun membuka galeri layar penuh mulai dari foto itu. --}}
@php
    $foto = $tipe->photoUrls();
    $n = count($foto);
    // Jumlah petak: tablet maks 3, desktop 5 (4 foto tetap 3 petak supaya grid penuh)
    $sm = min($n, 3);
    $lg = match (true) { $n >= 5 => 5, $n >= 3 => 3, default => $n };
    $grid = Arr::toCssClasses([
        'sm:grid-cols-1' => $sm === 1,
        'sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' => $sm >= 2,
        'sm:grid-rows-2' => $sm === 3,
        'lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)]' => $lg === 5,
    ]);
@endphp
<div x-data="{
        i: 0, n: {{ $n }}, layar: false,
        putar(k) { return ((k % this.n) + this.n) % this.n; },
        geserLayar(d) { const el = this.$refs.jalurLayar; if (el) el.scrollTo({ left: el.clientWidth * this.putar(this.i + d), behavior: 'smooth' }); },
        bukaLayar(k) { this.i = k; this.layar = true; this.$nextTick(() => { const el = this.$refs.jalurLayar; if (el) el.scrollLeft = el.clientWidth * k; }); },
     }" {{ $attributes }} data-galeri-detail>
    {{-- HP --}}
    <div class="relative -mx-4 aspect-[4/3] overflow-hidden bg-brown-800 sm:hidden">
        <div @scroll.debounce.60ms="i = Math.round($el.scrollLeft / $el.clientWidth)"
             class="flex h-full snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @foreach ($foto as $k => $url)
                <button type="button" @click="bukaLayar({{ $k }})" class="block h-full w-full flex-none snap-center border-0 bg-transparent p-0" aria-label="Lihat foto {{ $k + 1 }} layar penuh">
                    <img src="{{ $url }}" alt="Foto {{ $tipe->name }} {{ $k + 1 }}" @if ($k) loading="lazy" @endif class="h-full w-full object-cover">
                </button>
            @endforeach
        </div>
        @if ($n > 1)
            <span class="pointer-events-none absolute bottom-3 right-3 rounded-full bg-[rgba(40,27,18,.72)] px-2.5 py-1 text-xs font-semibold tabular-nums text-cream-50" x-text="(i + 1) + '/' + n">1/{{ $n }}</span>
        @endif
    </div>

    {{-- Tablet dan desktop --}}
    <div class="hidden h-[320px] gap-2 overflow-hidden rounded-xl sm:grid lg:h-[400px] {{ $grid }}">
        @foreach (array_slice($foto, 0, $lg) as $k => $url)
            @php
                $akhirSm = $n > 1 && $k === $sm - 1;
                $akhirLg = $n > 1 && $k === $lg - 1;
            @endphp
            <button type="button" @click="bukaLayar({{ $k }})" aria-label="{{ $akhirSm || $akhirLg ? 'Lihat semua '.$n.' foto, mulai dari foto '.($k + 1) : 'Lihat foto '.($k + 1).' layar penuh' }}"
                    @class(['group/foto relative min-h-0 overflow-hidden border-0 bg-brown-800 p-0',
                        'sm:row-span-2' => $k === 0 && $sm === 3,
                        'hidden lg:block' => $k >= $sm])>
                <img src="{{ $url }}" alt="Foto {{ $tipe->name }} {{ $k + 1 }}" @if ($k) loading="lazy" @endif
                     class="h-full w-full object-cover motion-safe:transition-transform motion-safe:duration-500 motion-safe:ease-wt motion-safe:group-hover/foto:scale-[1.03]">
                @if ($akhirSm || $akhirLg)
                    <span @class(['absolute inset-0 items-center justify-center gap-2 bg-[rgba(40,27,18,.58)] px-3 text-center font-display text-xs font-bold uppercase tracking-[.12em] text-cream-50 transition-colors group-hover/foto:bg-[rgba(40,27,18,.68)]',
                        'flex' => $akhirSm && $akhirLg,
                        'flex lg:hidden' => $akhirSm && ! $akhirLg,
                        'hidden lg:flex' => $akhirLg && ! $akhirSm]) data-lihat-semua-foto>
                        <x-tamu.ikon nama="grid" ukuran="16" />Lihat semua foto ({{ $n }})
                    </span>
                @endif
            </button>
        @endforeach
    </div>

    <x-tamu.galeri-layar-penuh :tipe="$tipe" :foto="$foto" />
</div>
