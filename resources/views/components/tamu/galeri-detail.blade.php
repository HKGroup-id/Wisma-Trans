@props(['tipe'])
{{-- Galeri halaman detail tipe kamar (tipe dengan foto; tanpa foto halaman memakai foto bangunan).
     HP (di bawah md): satu foto 420px yang bisa digeser, titik (maks. 5) dan pil "13 foto" yang membuka galeri layar penuh.
     Tablet (md): tinggi 340px, satu foto besar dan dua kecil.
     Desktop (lg): tinggi 460px, grid 2fr 1fr 1fr dua baris, satu foto besar dan empat kecil. Foto kecil terakhir diberi tombol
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
    <div class="relative -mx-4 h-[420px] overflow-hidden bg-brown-800 sm:-mx-6 md:hidden">
        <div @scroll.debounce.60ms="i = Math.round($el.scrollLeft / $el.clientWidth)"
             class="flex h-full snap-x snap-mandatory overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            @foreach ($foto as $k => $url)
                <button type="button" @click="bukaLayar({{ $k }})" class="block h-full w-full flex-none snap-center border-0 bg-transparent p-0" aria-label="Lihat foto {{ $k + 1 }} layar penuh">
                    <img src="{{ $url }}" alt="Foto {{ $tipe->name }} {{ $k + 1 }}" @if ($k) loading="lazy" @endif class="h-full w-full object-cover">
                </button>
            @endforeach
        </div>
        <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(180deg,rgba(30,20,14,.35),transparent_30%)]" aria-hidden="true"></div>
        {{-- Bagian bawah foto tertutup lembar isi (-28px), jadi titik dan pil berada di atasnya --}}
        @if ($n > 1)
            @php $titik = min($n, 5); @endphp
            <div class="pointer-events-none absolute inset-x-0 bottom-[42px] flex justify-center gap-1.5" aria-hidden="true">
                @for ($k = 0; $k < $titik; $k++)
                    <span class="h-1.5 rounded-full bg-cream-50 transition-all" :class="Math.round(i * {{ $titik - 1 }} / {{ $n - 1 }}) === {{ $k }} ? 'w-4 opacity-100' : 'w-1.5 opacity-60'"></span>
                @endfor
            </div>
        @endif
        <button type="button" @click="bukaLayar(i)" aria-label="Lihat semua {{ $n }} foto"
                class="absolute bottom-[38px] right-4 inline-flex h-7 items-center gap-1.5 rounded-full border-0 bg-[rgba(30,20,14,.6)] px-3 text-[13px] font-semibold tabular-nums sm:text-xs text-cream-50 before:absolute before:-inset-2 before:content-[''] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300">
            <x-tamu.ikon nama="grid" ukuran="13" />{{ $n }} foto
        </button>
    </div>

    {{-- Tablet dan desktop --}}
    <div class="hidden h-[340px] gap-2.5 overflow-hidden rounded-2xl md:grid lg:h-[460px] {{ $grid }}">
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
                    <span @class(['absolute bottom-3 right-3 items-center gap-2 rounded-lg bg-white px-3.5 py-2 text-[13px] font-semibold text-ink-900 shadow-wt-md transition-colors group-hover/foto:bg-cream-50',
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
