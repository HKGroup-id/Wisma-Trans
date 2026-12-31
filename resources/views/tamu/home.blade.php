@php
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $hariIni = now()->toDateString();
@endphp

<x-layouts.guest :title="$title ?? null">
<div class="animate-wt-masuk">

    {{-- Hero --}}
    <section class="relative flex min-h-[440px] items-center overflow-hidden bg-brown-900 max-sm:!min-h-0" style="min-height: clamp(480px, 62vh, 560px)">
        <img src="{{ asset('ds/img/bangunan_depan.png') }}" alt="Bangunan Wisma Trans" class="absolute inset-0 h-full w-full object-cover opacity-[.42]">
        <div class="absolute inset-0" style="background: linear-gradient(90deg, rgba(40,27,18,.95) 0%, rgba(52,35,23,.82) 42%, rgba(62,42,28,.35) 100%)"></div>
        <div class="absolute inset-0" style="background: linear-gradient(180deg, rgba(40,27,18,0) 60%, rgba(40,27,18,.6) 100%)"></div>
        <div class="wt-container relative w-full pt-12 max-sm:!pb-[72px] max-sm:pt-9" style="padding-bottom: 112px">
            <div class="flex items-center gap-3 font-display text-[10px] font-bold uppercase text-sand-300 sm:text-xs" style="letter-spacing: .28em">
                <span aria-hidden="true" class="bg-sand-300" style="display:block; width:40px; height:1px; opacity:.7"></span>Wisma Trans · Malili
            </div>
            <h1 class="mt-4 mb-0 max-w-[720px] font-display text-[28px] leading-[1.12] font-extrabold uppercase tracking-[.04em] text-balance text-cream-150 max-sm:text-[24px] max-sm:leading-[1.15] sm:text-[40px] lg:text-[46px]">Menginap nyaman di jantung Malili</h1>
            <span aria-hidden="true" class="mt-4 block bg-sand-300" style="width:56px; height:2px"></span>
            <p class="mt-4 mb-7 max-w-[520px] text-base text-[rgba(242,235,220,.82)] max-sm:mb-6 max-sm:text-[14px]" style="line-height:1.7"><span class="sm:hidden">Kamar bersih dan tenang, sarapan setiap pagi, dan pelayanan yang hangat.</span><span class="max-sm:hidden">Kamar yang bersih dan tenang, sarapan setiap pagi, dan pelayanan yang hangat. Tempat singgah yang tepat untuk perjalanan dinas maupun liburan keluarga.</span></p>
            {{-- HP: dua tombol berdampingan; sm ke atas sebaris seperti biasa --}}
            <div class="grid grid-cols-2 gap-3 sm:flex sm:flex-row sm:flex-wrap">
                <a href="{{ route('kamar') }}" class="wt-btn-primary h-12 px-7 text-[13px] tracking-[.08em] max-sm:px-3">Pesan kamar</a>
                <a href="#layanan" class="inline-flex h-12 items-center justify-center gap-2 whitespace-nowrap rounded border border-[rgba(242,235,220,.28)] px-7 font-display text-[13px] font-semibold uppercase tracking-[.08em] text-cream-150 hover:bg-[rgba(242,235,220,.12)] hover:text-cream-150 hover:no-underline max-sm:px-3"><span><span class="sm:hidden">Fasilitas</span><span class="max-sm:hidden">Lihat fasilitas</span></span> <span aria-hidden="true" class="max-sm:hidden">→</span></a>
            </div>
            <ul class="mb-0 flex list-none flex-wrap p-0 text-[13px] text-[rgba(242,235,220,.82)]" style="margin-top:24px; column-gap:24px; row-gap:8px">
                @foreach (['Sarapan termasuk', 'Check-in '.$wisma['checkIn'].' WITA', 'Resepsionis 24 jam'] as $poin)
                    <li class="flex items-center gap-2"><span aria-hidden="true" class="bg-sand-300" style="display:block; width:6px; height:6px; border-radius:9999px"></span>{{ $poin }}</li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- Bilah pencarian --}}
    <div class="wt-container relative z-[5] -mt-[52px]">
        <form method="GET" action="{{ route('kamar') }}"
              x-data="pencarianKamar(@js($hariIni))" @submit="kirim" @resize.window.debounce.150ms="lebar = window.innerWidth"
              class="flex flex-wrap items-stretch rounded-md border border-cream-300 bg-cream-50 p-2 shadow-wt-lg">
            <x-tamu.rentang-tanggal class="flex-[2_1_400px]" />
            <div class="relative min-w-[260px] flex-[1_1_340px] px-5 py-3 max-sm:px-3 max-sm:pb-2 max-sm:pt-1 md:border-l lg:max-w-[380px] md:border-cream-300" @click.outside="buka = false" @click="kalender = false">
                <span class="wt-micro-label mb-1.5 block">Kamar dan tamu</span>
                <button type="button" @click="buka = !buka" :aria-expanded="buka"
                        class="flex h-[42px] pointer-coarse:h-11 w-full items-center justify-between gap-2 rounded border border-cream-300 bg-cream-50 px-3 text-left text-[14px] text-ink-900 sm:text-[15px]">
                    <span class="min-w-0 truncate" x-text="ringkasTombol">1 kamar · 2 dewasa</span>
                    <img src="{{ asset('ds/icons/chevron-up.svg') }}" alt="" width="14" height="14" class="flex-none opacity-60 transition-transform" :class="buka ? '' : 'rotate-180'">
                </button>
                <x-tamu.pilih-tamu />
            </div>
            <div class="flex min-w-[190px] flex-col justify-center py-2 pr-2 pl-5 max-md:w-full max-md:pl-2 md:border-l md:border-cream-300">
                <button type="submit" class="wt-btn-primary h-[52px] w-full px-6 text-[13px] tracking-[.1em] sm:text-xs">Cek ketersediaan</button>
            </div>
        </form>
    </div>

    {{-- Ringkasan fasilitas --}}
    <section class="mt-14 bg-cream-200 max-sm:mt-5 max-sm:bg-transparent" x-data="geserHp" aria-label="Ringkasan fasilitas">
        <div x-ref="jalur" :tabindex="hp ? 0 : null" :role="hp ? 'region' : null" :aria-label="hp ? 'Ringkasan fasilitas, geser untuk melihat semua' : null"
             class="wt-container grid grid-cols-2 gap-y-8 py-9 max-md:!hidden sm:grid-cols-3 lg:grid-cols-5 max-sm:flex max-sm:snap-x max-sm:snap-mandatory max-sm:overflow-x-auto max-sm:overscroll-x-contain max-sm:[scrollbar-width:none] max-sm:[&::-webkit-scrollbar]:hidden max-sm:scroll-px-4 max-sm:gap-2.5 max-sm:py-1 focus-visible:outline-2 focus-visible:outline-clay-500" data-geser-fasilitas>
            @foreach ([
                ['map-pin', 'Di pusat Malili', 'Jln. Soekarno Hatta No. 17'],
                ['bed-double', $roomCount.' kamar', 'AC, TV, air panas, kulkas mini'],
                ['utensils', 'Resto dan kafe', 'Sarapan termasuk, antar ke kamar'],
                ['users', 'Aula '.$hallCapacity.' orang', 'Mulai '.$rp($tarifAula['min']).' per hari'],
                ['sparkles', 'Laundry', $rp($laundryPrice).' per kilogram'],
            ] as [$ikon, $judul, $isi])
                <div @class(['flex flex-col items-center gap-2.5 px-4 text-center max-sm:w-[132px] max-sm:flex-none max-sm:snap-start max-sm:items-start max-sm:gap-1.5 max-sm:rounded-xl max-sm:border max-sm:border-cream-300 max-sm:bg-cream-50 max-sm:p-3.5 max-sm:text-left', 'lg:border-l lg:border-cream-300' => ! $loop->first])>
                    <img src="{{ asset("ds/icons/{$ikon}.svg") }}" alt="" width="24" height="24" class="block flex-none max-sm:mb-1 max-sm:h-5 max-sm:w-5">
                    <div class="font-display text-xs font-bold uppercase tracking-[.12em] text-ink-900 max-sm:text-[11px] max-sm:leading-snug">{{ $judul }}</div>
                    <div class="text-[13px] text-ink-500 max-sm:text-[12px] max-sm:leading-snug">{{ $isi }}</div>
                </div>
            @endforeach
        </div>
        {{-- HP: tiga keunggulan (ikon + judul + keterangan); jumlah kamar, jam resto, dan alamat dari data/pengaturan --}}
        @php
            $jamResto = fn (string $j) => str_replace(':', '.', $j);
            $jamBukaResto = $jamResto(\App\Services\Layanan\JadwalResto::jamBuka()).' – '.$jamResto(\App\Services\Layanan\JadwalResto::jamTutup());
        @endphp
        <ul class="m-0 flex list-none px-4 py-3 sm:py-[26px] md:hidden" data-keunggulan-hp>
            @foreach ([
                ['bed-double', $roomCount.' kamar', e('AC, TV, air panas')],
                ['utensils', 'Restoran', 'Buka dari <span class="whitespace-nowrap">'.e($jamBukaResto).'</span>'],
                ['map-pin', 'Pusat Malili', e(str_replace(['Jln. ', 'No. '], ['Jl. ', ''], $wisma['alamat'][0] ?? ''))],
            ] as [$ikon, $judul, $ket])
                <li @class(['flex min-w-0 flex-1 flex-col items-center px-2 py-1 text-center', 'border-l border-[#E2D3BF]' => ! $loop->first])>
                    <span class="flex h-10 w-10 flex-none items-center justify-center rounded-xl bg-[rgba(181,113,74,.12)]" aria-hidden="true">
                        <img src="{{ asset('ds/icons/'.$ikon.'.svg') }}" alt="" aria-hidden="true" width="20" height="20" class="h-5 w-5">
                    </span>
                    <span class="mt-2 block font-display text-[14px] font-extrabold leading-tight text-ink-900">{{ $judul }}<span class="sr-only">,</span></span>
                    <span class="mt-1 block text-[12px] leading-[1.4] text-[#6E5A4B]">{!! $ket !!}</span>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- Pilihan kamar --}}
    <section class="wt-container pt-16 max-sm:pt-8" x-data="geserHp">
        <div class="mb-8 flex flex-col items-center gap-3 text-center max-sm:mb-5 max-sm:gap-2">
            <div class="wt-eyebrow">Menginap dengan nyaman</div>
            <h2 class="wt-section-title">Pilihan kamar</h2>
            <div class="h-px w-16 bg-cream-300"></div>
            <p class="m-0 max-w-[480px] text-[14px] text-ink-500 sm:text-[15px]">Harga sudah termasuk pajak dan sarapan.</p>
        </div>
        <div x-ref="jalur" @scroll.debounce.50ms="posisi()" class="grid grid-cols-[repeat(auto-fit,minmax(200px,1fr))] gap-4 max-sm:flex max-sm:snap-x max-sm:snap-mandatory max-sm:overflow-x-auto max-sm:overscroll-x-contain max-sm:[scrollbar-width:none] max-sm:[&::-webkit-scrollbar]:hidden max-sm:-mx-4 max-sm:scroll-px-4 max-sm:px-4 max-sm:pb-3 max-sm:pt-0.5" data-geser-kamar>
            @foreach ($roomTypes as $tipe)
                <a href="{{ route('kamar.tipe', $tipe->code) }}"
                   class="group flex flex-col overflow-hidden rounded-md border border-cream-300 bg-cream-50 text-ink-900 shadow-wt-xs hover:-translate-y-0.5 hover:text-ink-900 hover:no-underline hover:shadow-wt-md max-sm:w-[min(300px,82vw)] max-sm:flex-none max-sm:snap-start max-sm:rounded-xl max-sm:hover:translate-y-0">
                    <div class="relative flex aspect-[4/3] items-center justify-center overflow-hidden border-b border-cream-300 bg-cream-200 max-sm:aspect-[16/10]">
                        @if ($foto = $tipe->photoUrls()[0] ?? null)
                            <img src="{{ $foto }}" alt="{{ $tipe->name }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover transition-transform duration-500 motion-safe:group-hover:scale-105">
                        @else
                            <span class="text-xs uppercase tracking-[.14em] text-ink-500">Foto kamar</span>
                        @endif
                        <span class="absolute top-3 left-3 whitespace-nowrap rounded-full bg-[rgba(78,52,35,.82)] px-2.5 py-[5px] font-display text-[11px] font-bold uppercase tracking-[.12em] text-cream-150">{{ $tipe->code }}</span>
                    </div>
                    {{-- HP: nama dan fasilitas, lalu harga di kiri dan tombol Detail di kanan --}}
                    <div class="flex flex-1 flex-col items-center gap-2.5 p-5 text-center max-sm:grid max-sm:grid-cols-[minmax(0,1fr)_auto] max-sm:content-start max-sm:items-end max-sm:gap-x-3 max-sm:gap-y-1 max-sm:p-4 max-sm:text-left">
                        <div class="font-display text-[17px] font-bold uppercase tracking-[.04em] max-sm:col-span-2 max-sm:truncate max-sm:text-[16px]">{{ $tipe->name }}</div>
                        <div class="text-[13px] text-pretty text-ink-500 max-sm:col-span-2 max-sm:truncate max-sm:text-[12.5px]">{{ $tipe->facilities->take(4)->pluck('name')->join(' · ') }}</div>
                        <div class="mt-1 flex flex-col items-center gap-0.5 max-sm:mt-2.5 max-sm:items-start">
                            <span class="wt-micro-label !tracking-[.16em]">Mulai dari</span>
                            <div class="flex items-baseline gap-[5px] whitespace-nowrap">
                                <span class="font-display text-[19px] font-bold tabular-nums text-clay-500">{{ $rp($tipe->base_price) }}</span>
                                <span class="text-xs text-ink-500">/ malam</span>
                            </div>
                        </div>
                        <span class="mt-auto flex h-10 w-full items-center justify-center rounded bg-brown-800 font-display text-[11px] font-semibold uppercase tracking-[.12em] text-cream-150 group-hover:bg-brown-600 max-sm:mt-0 max-sm:w-auto max-sm:px-4"><span class="sm:hidden">Detail</span><span class="max-sm:hidden">Lihat detail</span></span>
                    </div>
                </a>
            @endforeach
        </div>
        <div class="mt-4 flex justify-center gap-1.5 sm:hidden" aria-hidden="true" data-titik-karusel>
            @for ($k = 0; $k < $roomTypes->count(); $k++)
                <span class="h-1.5 rounded-full transition-all duration-300 motion-reduce:transition-none" :class="i === {{ $k }} ? 'w-5 bg-clay-500' : 'w-1.5 bg-cream-400'"></span>
            @endfor
        </div>
        <div class="mt-7 flex justify-center max-sm:mt-5">
            <a href="{{ route('kamar') }}" class="wt-btn-outline h-11 px-7 text-[13px] tracking-[.12em] sm:text-[11px] max-sm:h-10 max-sm:px-6 max-sm:text-[12px] max-sm:tracking-[.1em] max-md:border-brown-900 max-md:bg-brown-900 max-md:font-bold max-md:text-cream-50 max-md:hover:border-brown-800 max-md:hover:bg-brown-800 max-md:hover:text-cream-50 max-md:focus-visible:outline-2 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-clay-500">Lihat semua kamar</a>
        </div>
    </section>

    {{-- Layanan --}}
    <section id="layanan" class="mt-16 scroll-mt-20 bg-cream-200 max-sm:mt-8">
        <div class="wt-container py-16 max-sm:py-8" x-data="geserHp">
            <div class="mb-8 flex flex-col items-center gap-3 text-center max-sm:mb-5 max-sm:gap-2">
                <div class="wt-eyebrow">Selama Anda menginap</div>
                <h2 class="wt-section-title">Layanan kami</h2>
                <div class="relative h-px w-16 bg-cream-400"><span class="absolute left-1/2 top-1/2 h-[7px] w-[7px] -translate-x-1/2 -translate-y-1/2 rotate-45 bg-clay-500 ring-[5px] ring-cream-200 sm:hidden" aria-hidden="true"></span></div>
            </div>
            <div x-ref="jalur" @scroll.debounce.50ms="posisi()" class="grid gap-4 sm:grid-cols-3 max-sm:flex max-sm:snap-x max-sm:snap-mandatory max-sm:overflow-x-auto max-sm:overscroll-x-contain max-sm:[scrollbar-width:none] max-sm:[&::-webkit-scrollbar]:hidden max-sm:-mx-4 max-sm:scroll-px-4 max-sm:px-4 max-sm:pb-4 max-sm:pt-0.5" data-geser-layanan>
                @foreach ([
                    ['ds/img/resto-kafe-wisma.jpg', 'utensils', 'Resto dan kafe', 'Sarapan termasuk. Pesanan dapat diantar ke kamar.', 'Lihat menu', route('menu')],
                    ['ds/img/laundry.jpg', 'sparkles', 'Laundry', 'Cuci kiloan '.$rp($laundryPrice).' per kg, selesai 1×24 jam.', 'Lihat tarif', route('laundry')],
                    ['ds/img/resepsionis.jpg', 'clock', 'Resepsionis 24 jam', 'Check-in '.$wisma['checkIn'].' WITA, check-out '.$wisma['checkOut'].' WITA.', ...(auth()->check() ? ['Pesanan saya', route('pesanan')] : ['Cek pesanan', route('cek')])],
                ] as [$foto, $ikon, $judul, $isi, $tautan, $url])
                    <div class="flex flex-col items-center text-center max-sm:w-[min(300px,82vw)] max-sm:flex-none max-sm:snap-start max-sm:overflow-hidden max-sm:rounded-2xl max-sm:bg-cream-50 max-sm:pb-5 max-sm:shadow-[0_10px_28px_-14px_rgba(62,42,28,.35)]">
                        <div class="aspect-[16/10] w-full overflow-hidden rounded-md border border-cream-400 bg-cream-500 max-sm:relative max-sm:rounded-none max-sm:border-0">
                            <img src="{{ asset($foto) }}" alt="{{ $judul }}" loading="lazy" class="h-full w-full object-cover">
                            <span class="absolute left-3 top-3 rounded-full bg-[rgba(40,27,18,.78)] px-2.5 py-1 font-display text-[11px] font-bold tabular-nums tracking-[.06em] text-cream-50 sm:hidden" aria-hidden="true">{{ sprintf('%02d', $loop->iteration) }} / {{ sprintf('%02d', $loop->count) }}</span>
                        </div>
                        <div class="relative z-[2] -mt-6 flex h-12 w-12 items-center justify-center rounded-full border border-cream-300 bg-cream-50 max-sm:h-[52px] max-sm:w-[52px] max-sm:shadow-wt-xs">
                            <img src="{{ asset("ds/icons/{$ikon}.svg") }}" alt="" width="22" height="22" class="block flex-none">
                        </div>
                        <div class="mt-3 font-display text-[13px] font-bold uppercase tracking-[.12em] max-sm:text-[12px] max-sm:tracking-[.1em]">{{ $judul }}</div>
                        <div class="mt-1.5 max-w-[220px] text-sm text-pretty text-ink-500 max-sm:max-w-none max-sm:px-5 max-sm:text-[12.5px] max-sm:leading-[1.45]">{{ $isi }}</div>
                        <a href="{{ $url }}" class="wt-sentuh pt-1 text-[13px] text-olive-600 max-sm:mt-3.5 max-sm:inline-flex max-sm:h-10 max-sm:items-center max-sm:gap-1 max-sm:rounded-full max-sm:border max-sm:border-brown-900 max-sm:bg-brown-900 max-sm:px-5 max-sm:pt-0 max-sm:font-semibold max-sm:text-cream-50 max-sm:hover:border-brown-800 max-sm:hover:bg-brown-800 max-sm:hover:text-cream-50 max-sm:hover:no-underline max-sm:focus-visible:outline-2 max-sm:focus-visible:outline-offset-2 max-sm:focus-visible:outline-clay-500">{{ $tautan }}<span class="sm:hidden" aria-hidden="true">→</span></a>
                    </div>
                @endforeach
            </div>
            <div class="mt-4 flex justify-center gap-1.5 sm:hidden" aria-hidden="true" data-titik-karusel>
            @for ($k = 0; $k < 3; $k++)
                <span class="h-1.5 rounded-full transition-all duration-300 motion-reduce:transition-none" :class="i === {{ $k }} ? 'w-5 bg-clay-500' : 'w-1.5 bg-cream-400'"></span>
            @endfor
        </div>
        </div>
    </section>

    {{-- Sewa aula (rancangan Opsi C, elegan dan modern): kapasitas Hall::KAPASITAS_PROMOSI, harga mulai Hall::tarif()['min'] (harga maksimal tidak ditampilkan),
         yang termasuk Hall::TERMASUK, catatan Hall::CATATAN_HARGA --}}
    @php
        $kapasitasAula = (string) $hallCapacity;
        $kapasitasPlus = str_ends_with($kapasitasAula, '+');
        $acaraAula = ['Rapat', 'Pelatihan', 'Syukuran', 'Acara keluarga'];
        // Fokus keyboard di HP: ring tipis pasir
        $fokusAulaHp = 'max-md:focus-visible:outline-2 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-sand-300';
        $termasukAula = \App\Models\Hall::TERMASUK;
        // Baris terakhir grid 2 kolom tanpa garis bawah
        $awalBarisAkhir = count($termasukAula) - (count($termasukAula) % 2 ?: 2);
        // Ikon garis menurut kata kunci label; tidak cocok = centang
        $ikonTermasuk = function (string $label): string {
            $l = mb_strtolower($label);
            return match (true) {
                (bool) preg_match('/\bac\b/', $l) => '<rect x="3" y="5" width="18" height="8" rx="1.5"/><path d="M6.5 10h11"/><path d="M8 16.5v2.5M12 16.5v3.5M16 16.5v2.5"/>',
                str_contains($l, 'sound') || str_contains($l, 'pengeras') => '<path d="M4 9.5v5h3.5L12 18V6L7.5 9.5H4Z"/><path d="M15.5 9a4 4 0 0 1 0 6"/><path d="M18 6.5a7.5 7.5 0 0 1 0 11"/>',
                str_contains($l, 'kursi') || str_contains($l, 'meja') => '<path d="M3.5 10h17"/><path d="M5.5 6h13l2 4h-17l2-4Z"/><path d="M6 10v9M18 10v9M9 14.5h6"/>',
                str_contains($l, 'proyektor') => '<rect x="2.5" y="8" width="19" height="9" rx="2"/><circle cx="15.5" cy="12.5" r="2.5"/><path d="M6 11.5h3.5M6 17v2M18 17v2"/>',
                default => '<path d="M20 6 9 17l-5-5"/>',
            };
        };
    @endphp
    <section id="aula" class="relative scroll-mt-20 overflow-hidden py-16 text-cream-150 max-md:pb-[26px] max-md:pt-[22px] max-md:text-cream-50 lg:py-24" data-promo-aula
             style="background: radial-gradient(ellipse 60% 55% at 92% 0%, rgba(228,185,143,.10), transparent 70%), linear-gradient(180deg, var(--color-brown-900) 0%, var(--color-brown-900) 100%)">
        <div class="wt-container grid items-center gap-10 max-md:!px-5 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)] lg:gap-[72px]">
            {{-- Kolom teks --}}
            <div class="min-w-0">
                <div class="flex items-center gap-3">
                    <span class="h-px w-8 flex-none bg-sand-300 max-md:w-7" aria-hidden="true"></span>
                    <span class="font-display text-[10px] font-bold uppercase tracking-[.22em] text-sand-300 sm:text-[11px]">Sewa aula</span>
                </div>
                <h2 class="mt-4 mb-0 max-w-[520px] font-display text-[30px] leading-[1.12] font-extrabold uppercase text-balance text-cream-50 max-md:mt-2.5 max-md:text-[25px] max-sm:text-[20px] lg:text-[40px]">
                    Satu tempat untuk <span class="text-sand-300">acara besar</span> Anda
                </h2>
                <p class="mt-4 mb-0 max-w-[460px] text-[16px] leading-relaxed text-cream-150/72 max-md:hidden max-sm:text-[14.5px]">Ruang ber-AC di dalam Wisma Trans untuk rapat, pelatihan, hingga syukuran keluarga.</p>

                {{-- HP: foto bertumpuk dengan stiker kapasitas, lalu harga satu baris (desktop memakai kolom foto dan angka di bawah) --}}
                <div class="relative mr-2 mt-[22px] h-[270px] md:hidden" data-foto-aula-hp>
                    <span class="absolute inset-y-0 left-4 right-0 rotate-3 rounded-[22px] border border-sand-300/30 bg-sand-300/22" aria-hidden="true"></span>
                    <a href="{{ route('aula') }}" aria-label="Lihat aula" class="absolute inset-y-0 left-0 right-4 block overflow-hidden rounded-[22px] shadow-[0_16px_30px_rgba(0,0,0,.35)] hover:no-underline {{ $fokusAulaHp }}">
                        <img src="{{ $fotoAula }}" alt="" loading="lazy" class="h-full w-full object-cover">
                    </a>
                    <div class="pointer-events-none absolute -bottom-3.5 -right-1 flex h-[92px] w-[92px] flex-col items-center justify-center rounded-full bg-sand-300 text-center text-ink-900 shadow-[0_0_0_5px_var(--color-brown-900)]">
                        <span class="font-display text-[20px] font-extrabold leading-none sm:text-2xl">{{ $kapasitasAula }}</span>
                        <span class="mt-[3px] text-[11px] font-semibold sm:text-[10.5px]">orang</span>
                    </div>
                </div>
                <p class="m-0 mt-[26px] flex flex-wrap items-baseline gap-1.5 md:hidden">
                    <span class="text-[12.5px] text-cream-150/60">Mulai</span>
                    <span class="font-display text-[20px] sm:text-[22px] font-extrabold leading-none tabular-nums text-sand-300">{{ $rp($tarifAula['min']) }}</span>
                    <span class="text-[12.5px] text-cream-150/60">per hari</span>
                </p>

                {{-- Angka: kapasitas dan harga mulai --}}
                <div class="mt-7 flex flex-wrap max-md:!hidden items-stretch gap-x-6 gap-y-4 border-y border-cream-150/14 py-6 max-sm:mt-6 max-sm:grid max-sm:grid-cols-[1fr_1.45fr] max-sm:gap-2.5 max-sm:border-y-0 max-sm:py-0 sm:gap-x-8 lg:gap-x-6 xl:gap-x-12">
                    <div class="max-sm:min-w-0 max-sm:rounded-xl max-sm:border max-sm:border-cream-150/12 max-sm:bg-cream-150/6 max-sm:px-3.5 max-sm:py-3.5" data-kapasitas-aula>
                        <div class="font-display text-[34px] leading-none font-bold whitespace-nowrap text-cream-50 max-sm:text-[26px] xl:text-[44px]">{{ $kapasitasPlus ? substr($kapasitasAula, 0, -1) : $kapasitasAula }}@if ($kapasitasPlus)<span class="text-sand-300">+</span>@endif</div>
                        <div class="mt-2 text-[13px] text-cream-150/62 max-sm:text-[12px] max-sm:leading-snug lg:max-xl:max-w-[72px]">orang kapasitas</div>
                    </div>
                    <div class="w-px flex-none bg-cream-150/14 max-sm:hidden" aria-hidden="true"></div>
                    <div class="max-sm:min-w-0 max-sm:rounded-xl max-sm:border max-sm:border-sand-300/30 max-sm:bg-sand-300/14 max-sm:px-3.5 max-sm:py-3.5" data-harga-aula>
                        <div class="font-display leading-none font-bold whitespace-nowrap tabular-nums text-cream-50">
                            <span class="mr-0.5 align-top text-[18px] text-sand-300 max-sm:text-[13px] xl:text-[22px]">Rp</span><span class="text-[34px] max-sm:text-[25px] xl:text-[44px]">{{ number_format((float) $tarifAula['min'], 0, ',', '.') }}</span>
                        </div>
                        <div class="mt-2 text-[13px] text-cream-150/62 max-sm:text-[12px] max-sm:leading-snug">mulai dari, per hari</div>
                    </div>
                </div>

                {{-- HP: 4 fasilitas pertama sebagai ikon bulat --}}
                <ul class="m-0 mt-4 grid list-none grid-cols-4 gap-1.5 p-0 text-center md:hidden" aria-label="Sudah termasuk" data-fasilitas-aula-hp>
                    @foreach (array_slice($termasukAula, 0, 4) as $f)
                        <li class="flex min-w-0 flex-col items-center">
                            <span class="flex h-11 w-11 items-center justify-center rounded-full border border-cream-150/14 bg-cream-50/6 text-sand-300" aria-hidden="true">
                                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">{!! $ikonTermasuk($f) !!}</svg>
                            </span>
                            <span class="mt-1.5 text-[11.5px] font-semibold leading-tight text-cream-50/85">{{ $f }}</span>
                        </li>
                    @endforeach
                </ul>

                {{-- Yang sudah termasuk --}}
                <div class="mt-6 font-display text-[11px] font-bold uppercase tracking-[.18em] text-cream-150/62 max-md:hidden">Sudah termasuk</div>
                <ul class="m-0 mt-2 grid max-w-[480px] list-none grid-cols-2 gap-x-8 p-0 max-md:!hidden max-sm:mt-3 max-sm:gap-2">
                    @foreach ($termasukAula as $f)
                        <li @class(['flex min-w-0 items-center gap-3 py-3 text-[15px] text-cream-50 max-sm:min-h-[46px] max-sm:gap-2.5 max-sm:rounded-lg max-sm:border max-sm:border-cream-150/10 max-sm:bg-cream-150/6 max-sm:px-3 max-sm:py-2 max-sm:text-[13.5px] max-sm:leading-snug', 'border-b border-cream-150/10' => $loop->index < $awalBarisAkhir])>
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" class="flex-none text-sand-300 max-sm:h-[18px] max-sm:w-[18px]" aria-hidden="true">{!! $ikonTermasuk($f) !!}</svg>
                            <span class="min-w-0">{{ $f }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-4 mb-0 max-w-[480px] text-[13.5px] leading-relaxed text-cream-150/58 max-md:hidden">{{ \App\Models\Hall::CATATAN_HARGA }}</p>

                <div class="mt-8 flex flex-col items-start gap-5 max-md:!mt-5 max-md:items-center max-sm:gap-3 lg:flex-row lg:flex-wrap lg:items-center lg:gap-7">
                    <a href="{{ route('aula.ajukan') }}" class="inline-flex h-[54px] items-center justify-center gap-2 rounded-full bg-sand-300 px-8 font-display text-[13px] font-bold uppercase tracking-[.14em] text-brown-900 transition-colors hover:bg-cream-200 hover:text-brown-900 hover:no-underline max-lg:w-full max-md:h-[52px] max-md:text-[12px] max-md:font-extrabold max-md:text-ink-900 max-md:hover:text-ink-900 {{ $fokusAulaHp }}">
                        Ajukan sewa <span aria-hidden="true">→</span>
                    </a>
                    <a href="https://wa.me/{{ $wisma['whatsapp'] }}?text={{ rawurlencode('Halo Wisma Trans, saya ingin bertanya tentang sewa aula.') }}" target="_blank" rel="noopener"
                       class="inline-flex items-center gap-2 border-b border-cream-150/35 pb-1 pointer-coarse:min-h-11 text-[14px] font-semibold text-cream-150 transition-colors hover:border-cream-50 hover:text-cream-50 hover:no-underline">
                        <img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="16" height="16" class="flex-none">Tanya dulu lewat WhatsApp
                    </a>
                </div>
                <p class="mt-5 mb-0 text-[12.5px] text-cream-150/50 max-sm:mt-4 max-sm:flex max-sm:items-start max-sm:justify-center max-sm:gap-1.5 max-sm:text-center"><x-tamu.ikon nama="centang" ukuran="14" class="mt-px flex-none text-sand-300 sm:hidden" /><span>Ajukan tanpa bayar di muka. Staf kami menghubungi Anda.</span></p>
            </div>

            {{-- Kolom foto: bingkai garis bergeser ke kiri-bawah; di layar sempit di atas teks --}}
            <div class="relative min-w-0 pb-4 pl-4 max-md:hidden max-lg:order-first lg:pb-7 lg:pl-7">
                <div class="pointer-events-none absolute top-4 right-4 bottom-0 left-0 rounded-[4px] border border-sand-300/45 lg:top-7 lg:right-7" aria-hidden="true"></div>
                <a href="{{ route('aula') }}" class="group relative block overflow-hidden rounded-[4px] shadow-[0_32px_64px_-24px_rgba(0,0,0,.6)] hover:no-underline" aria-label="Lihat aula">
                    <img src="{{ $fotoAula }}" alt="Aula Wisma Trans" loading="lazy" class="aspect-[16/11] w-full object-cover transition-transform duration-700 motion-safe:group-hover:scale-105">
                    <div class="absolute inset-0 bg-[linear-gradient(180deg,rgba(40,27,18,0)_55%,rgba(40,27,18,.55)_100%)]" aria-hidden="true"></div>
                    <span class="absolute top-4 right-4 inline-flex items-center gap-1.5 rounded-full bg-cream-50/92 px-3.5 py-1.5 text-[13px] font-semibold text-brown-900">Lihat aula <span aria-hidden="true">→</span></span>
                    <div class="absolute right-5 bottom-5 left-5 flex flex-col gap-1 rounded-xl border border-cream-50/16 bg-brown-900/45 px-[18px] py-[14px] backdrop-blur-md lg:flex-row lg:items-center lg:justify-between lg:gap-4">
                        <span class="flex-none font-display text-[11px] font-bold uppercase tracking-[.18em] text-sand-300">Cocok untuk</span>
                        <span class="text-[14px] text-cream-50 lg:text-right">{{ implode(' · ', $acaraAula) }}</span>
                    </div>
                </a>
            </div>
        </div>
    </section>

    {{-- Menu pilihan: kartu bisa diklik untuk melihat detail menu (HP: lembar bawah; md+: jendela tengah) --}}
    <section class="wt-container pt-14 max-sm:pt-8" x-data="{ detail: null, buka: false }" @keydown.escape.window="buka = false">
        <div class="mb-8 flex flex-col items-center gap-3 text-center max-sm:mb-5 max-sm:gap-2">
            <div class="wt-eyebrow">Dari dapur kami</div>
            <h2 class="wt-section-title">Menu pilihan</h2>
            <div class="relative h-px w-16 bg-cream-300"><span class="absolute left-1/2 top-1/2 h-[7px] w-[7px] -translate-x-1/2 -translate-y-1/2 rotate-45 bg-clay-500 ring-[5px] ring-cream-100 sm:hidden" aria-hidden="true"></span></div>
        </div>
        <div class="grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-[repeat(auto-fit,minmax(200px,1fr))]">
            @foreach ($menus as $menu)
                @php
                    $detailMenu = ['nama' => $menu->name, 'foto' => $menu->fotoUrl(), 'ket' => (string) $menu->description, 'grup' => (string) $menu->menu_group,
                        'harga' => $menu->price === null ? 'Menyesuaikan ukuran' : $rp($menu->price), 'terlaris' => $menu->isTerlaris(), 'chef' => $menu->direkomendasikan(), 'baru' => $menu->isNew()];
                @endphp
                <div class="relative overflow-hidden rounded-md border border-cream-300 bg-cream-50 transition-shadow md:hover:shadow-wt-md max-sm:rounded-xl max-sm:border-0 max-sm:shadow-[0_8px_22px_-12px_rgba(62,42,28,.32)]" data-menu-pilihan>
                    <button type="button" @click="detail = @js($detailMenu); buka = true" aria-label="Lihat detail {{ $menu->name }}" aria-haspopup="dialog"
                            class="absolute inset-0 z-[1] block cursor-pointer border-0 bg-transparent p-0 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-clay-500" data-buka-detail-menu></button>
                    {{-- Rasio 4:3 sama dengan foto menu, supaya foto tampil utuh tanpa terpotong --}}
                    <div class="relative flex aspect-[4/3] items-center justify-center overflow-hidden bg-cream-200 text-xs uppercase tracking-[.14em] text-ink-500">
                        @if ($foto = $menu->fotoUrl())
                            <img src="{{ $foto }}" alt="{{ $menu->name }}" loading="lazy" class="absolute inset-0 h-full w-full object-cover">
                        @else
                            Foto menu
                        @endif
                        @if ($menu->isTerlaris())
                            <span title="Menu terlaris" class="absolute top-2.5 right-2.5 flex h-[26px] w-[26px] items-center justify-center rounded-full bg-[rgba(78,52,35,.82)]">
                                <img src="{{ asset('ds/icons/star.svg') }}" alt="Menu terlaris" width="14" height="14" class="block">
                            </span>
                        @endif
                    </div>
                    <div class="flex flex-col gap-1.5 p-3 max-sm:gap-0.5 sm:p-4">
                        <div class="flex flex-wrap items-center gap-2 max-sm:flex-nowrap max-sm:gap-1.5">
                            <span class="font-semibold max-sm:min-w-0 max-sm:truncate max-sm:text-[14px]">{{ $menu->name }}</span>
                            @if ($menu->direkomendasikan())
                                <x-resto.lencana-chef ringkas />
                            @endif
                            @if ($menu->isNew())
                                <span class="whitespace-nowrap rounded-full bg-[rgba(92,158,103,.18)] px-2 py-0.5 text-[11px] font-bold text-status-available max-sm:flex-none">Baru</span>
                            @endif
                        </div>
                        <div class="font-display text-[14px] font-bold tabular-nums text-clay-500 sm:text-[15px]">{{ $menu->price === null ? 'Menyesuaikan ukuran' : $rp($menu->price) }}</div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="mt-7 flex justify-center max-sm:mt-5">
            <a href="{{ route('menu') }}" class="wt-btn-outline h-11 px-7 text-[13px] tracking-[.12em] sm:text-[11px] max-sm:h-10 max-sm:px-6 max-sm:text-[12px] max-sm:tracking-[.1em] max-md:border-brown-900 max-md:bg-brown-900 max-md:font-bold max-md:text-cream-50 max-md:hover:border-brown-800 max-md:hover:bg-brown-800 max-md:hover:text-cream-50">Lihat menu lengkap</a>
        </div>

        {{-- Detail menu --}}
        <template x-teleport="body">
            <div x-show="buka" x-cloak class="fixed inset-0 z-[300] flex items-end justify-center md:items-center md:p-6" data-detail-menu-beranda>
                <div x-show="buka" x-transition:enter="transition-opacity duration-300 ease-wt" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100" x-transition:leave="transition-opacity duration-200 ease-wt" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" @click="buka = false" class="absolute inset-0 bg-[rgba(20,13,9,.55)]" aria-hidden="true"></div>
                <div x-show="buka" x-trap.noscroll="buka"
                     x-transition:enter="transition duration-300 ease-wt motion-reduce:transition-none" x-transition:enter-start="max-md:translate-y-full md:translate-y-3 md:scale-[.97] md:opacity-0" x-transition:enter-end="translate-y-0 md:scale-100 md:opacity-100"
                     x-transition:leave="transition duration-200 ease-wt motion-reduce:transition-none" x-transition:leave-start="translate-y-0 md:scale-100 md:opacity-100" x-transition:leave-end="max-md:translate-y-full md:translate-y-3 md:scale-[.97] md:opacity-0" role="dialog" aria-modal="true" aria-labelledby="judul-detail-menu"
                     class="relative grid max-h-[92dvh] w-full grid-cols-1 overflow-y-auto rounded-t-[22px] bg-cream-50 shadow-wt-lg md:w-[760px] md:max-w-full md:grid-cols-2 md:overflow-hidden md:rounded-2xl">
                    <div class="relative flex aspect-[4/3] items-center justify-center bg-cream-200 text-xs uppercase tracking-[.14em] text-ink-500 md:aspect-auto md:min-h-[300px]">
                        <template x-if="detail?.foto"><img :src="detail.foto" :alt="detail.nama" class="absolute inset-0 h-full w-full object-cover"></template>
                        <span x-show="! detail?.foto">Foto menu</span>
                    </div>
                    <div class="flex min-w-0 flex-col p-4 pb-[max(16px,env(safe-area-inset-bottom))] md:p-7">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div x-show="detail?.grup" class="wt-eyebrow" x-text="detail?.grup"></div>
                                <h3 id="judul-detail-menu" class="mb-0 mt-1.5 font-display text-[18px] font-extrabold leading-tight text-ink-900 md:text-[22px]" x-text="detail?.nama"></h3>
                            </div>
                            <button type="button" @click="buka = false" aria-label="Tutup detail menu"
                                    class="flex h-9 w-9 flex-none items-center justify-center rounded-full border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                            </button>
                        </div>
                        <div class="mt-2.5 flex flex-wrap gap-1.5">
                            <span x-show="detail?.terlaris" class="rounded-full bg-[rgba(78,52,35,.1)] px-2.5 py-0.5 text-[11.5px] font-bold text-brown-800">Menu terlaris</span>
                            <span x-show="detail?.chef" class="rounded-full bg-[rgba(181,113,74,.14)] px-2.5 py-0.5 text-[11.5px] font-bold text-clay-600">Rekomendasi Chef</span>
                            <span x-show="detail?.baru" class="rounded-full bg-[rgba(92,158,103,.18)] px-2.5 py-0.5 text-[11.5px] font-bold text-status-available">Baru</span>
                        </div>
                        <p x-show="detail?.ket" class="mb-0 mt-3 text-[13.5px] leading-relaxed text-ink-500 md:text-[14px]" x-text="detail?.ket"></p>
                        <div class="mt-auto pt-4 md:pt-6">
                            <div class="font-display text-[18px] font-extrabold tabular-nums text-clay-500 md:text-[22px]" x-text="detail?.harga"></div>
                            <div class="mt-4 flex gap-2.5">
                                <a href="{{ route('menu') }}" class="wt-btn-primary h-11 flex-1 px-5 text-[12px] tracking-[.1em] max-sm:h-10">Pesan di Resto</a>
                                <button type="button" @click="buka = false" class="wt-btn-outline h-11 px-5 text-[12px] tracking-[.1em] max-sm:h-10">Tutup</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </template>
    </section>

    {{-- Ajakan untuk instansi --}}
    <section class="relative mt-16 flex min-h-[300px] items-center overflow-hidden bg-brown-900 max-sm:mx-4 max-sm:mb-8 max-sm:mt-8 max-sm:min-h-0 max-sm:rounded-2xl max-sm:shadow-wt-lg">
        <img src="{{ asset('ds/img/bangunan_samping.png') }}" alt="Bangunan Wisma Trans" loading="lazy" class="absolute inset-0 h-full w-full object-cover opacity-[.42]">
        <div class="absolute inset-0 bg-[linear-gradient(90deg,rgba(62,42,28,.92),rgba(62,42,28,.35))]"></div>
        <div class="wt-container relative flex w-full flex-col items-start gap-3.5 py-14 max-sm:gap-3 max-sm:px-5 max-sm:py-6">
            <div class="font-display text-[10px] font-bold uppercase tracking-[.22em] text-sand-300 sm:text-[11px]">Untuk instansi dan perusahaan</div>
            <h2 class="m-0 max-w-[560px] font-display text-[26px] leading-[1.2] font-extrabold uppercase tracking-[.05em] text-balance text-cream-150 max-sm:text-[20px] sm:text-[30px]">Rencanakan kunjungan kerja tim Anda</h2>
            <ul class="m-0 flex list-none flex-col gap-2 p-0 text-[13.5px] text-cream-150 sm:hidden" role="list">
                @foreach (['Tanpa uang muka online', 'Dihubungi tim kami dalam 1×24 jam'] as $poin)
                    <li class="flex items-center gap-2.5"><span class="flex h-[18px] w-[18px] flex-none items-center justify-center rounded-full bg-cream-150/14 text-sand-300" aria-hidden="true"><x-tamu.ikon nama="centang" ukuran="12" /></span>{{ $poin }}</li>
                @endforeach
            </ul>
            <p class="m-0 max-w-[480px] text-[15px] text-[rgba(242,235,220,.82)] max-sm:hidden">Ajukan kebutuhan kamar tanpa pembayaran di muka. Tim kami menghubungi Anda dalam 1×24 jam.</p>
            <a href="{{ route('instansi') }}"{!! \App\Support\MasukInstansi::klik() !!} class="wt-btn-primary mt-2 h-11 px-7 text-[13px] tracking-[.1em] sm:text-xs max-sm:mt-1 max-sm:h-10 max-sm:self-start max-sm:px-5 max-sm:text-[12px] max-sm:tracking-[.08em]">Ajukan reservasi instansi</a>
        </div>
    </section>
</div>

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        // Karusel geser HP (< sm): i = kartu yang sedang tampil, untuk titik penanda; hp = lebar HP (tabindex baris tanpa tautan)
        Alpine.data('geserHp', () => ({
            i: 0, hp: false,
            init() {
                const m = matchMedia('(max-width: 639.98px)');
                this.hp = m.matches;
                m.addEventListener('change', (e) => { this.hp = e.matches; });
            },
            posisi() {
                const el = this.$refs.jalur, kartu = el && [...el.children];
                if (! kartu || kartu.length < 2) return;
                const langkah = kartu[1].offsetLeft - kartu[0].offsetLeft;
                this.i = el.scrollLeft >= el.scrollWidth - el.clientWidth - 2 ? kartu.length - 1 : Math.round(el.scrollLeft / langkah);
            },
        }));

        // Kalender dari partials/tamu-rentang-skrip; di sini susunan tamu per kamar (panel x-tamu.pilih-tamu)
        Alpine.data('pencarianKamar', (hariIni) => wtGabung(wtRentangInap({ hariIni }), {
            kamar: [{ dewasa: 2, anak: 0 }],
            batasTamu: @js(\App\Models\RoomType::batasPencarian()), // { dewasa, anak } per kamar
            buka: false,
            saatBukaKalender() { this.buka = false; },
            get ringkasTombol() {
                const dewasa = this.kamar.reduce((a, k) => a + k.dewasa, 0);
                const anak = this.kamar.reduce((a, k) => a + k.anak, 0);
                return this.kamar.length + ' kamar · ' + dewasa + ' dewasa' + (anak ? ' · ' + anak + ' anak' : '');
            },
            ubahTamu(i, jenis, delta) {
                const k = this.kamar[i], baru = k[jenis] + delta;
                if (baru < (jenis === 'dewasa' ? 1 : 0)) return;
                // Batas per kamar dari RoomType::batasPencarian (dewasa maks 4, anak maks 2); muat tidaknya per kamar dihitung server (total orang)
                if (delta > 0 && baru > this.batasTamu[jenis]) return;
                k[jenis] = baru;
            },
            tambahKamar() {
                if (this.kamar.length < {{ \App\Support\PencarianInap::MAKS_KAMAR }}) this.kamar.push({ dewasa: 2, anak: 0 });
            },
            terapkanTamu() { this.buka = false; },
            // Susunan tamu dikirim sebagai tamu=dewasa-anak per kamar ("2-0_3-1"); 1 kamar 2 dewasa tidak perlu dikirim
            kirim(e) {
                this.pastikanKeluar();
                const form = e.target;
                form.querySelectorAll('input[data-tamu]').forEach(el => el.remove());
                const tamu = this.kamar.map(k => k.dewasa + '-' + k.anak).join('_');
                if (tamu === '2-0') return;
                const el = document.createElement('input');
                el.type = 'hidden'; el.name = 'tamu'; el.value = tamu; el.dataset.tamu = '';
                form.appendChild(el);
            },
        }));
    });
</script>
@endpush

{{-- Langkah terakhir daftar dengan Google tampil di atas beranda --}}
@isset($googlePending)
    @include('auth.google-lengkapi')
@endisset
@isset($aturUlang)
    @include('auth.atur-ulang-sandi')
@endisset
</x-layouts.guest>
