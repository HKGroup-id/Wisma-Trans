{{--
    Kepala Dashboard per peran: sapaan (App\Support\Sapaan) dan nama depan, lencana peran (huruf biasa), tanggal dan jam
    WITA (diperbarui tiap menit di peramban), dan tombol cepat (pertama tombol utama). Di ponsel tombol cepat bisa digeser
    mendatar. Variabel: $nama, $peran (nama peran), $tombol list<array{0: label, 1: url}>, opsional $lencana [teks, warna hijau],
    opsional $gaya: kosong = tampilan bawaan; 'manager' = kepala gaya Dashboard Manager versi 4 (FO, F&B, HK).
--}}
@php $gaya ??= ''; @endphp
@if ($gaya === 'manager')
<header class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between lg:gap-x-6" data-kepala-dashboard>
    <div class="min-w-0">
        {{-- Tanggal (tahun hanya di lg), jam WITA, dan peran sebagai teks; lencana opsional di baris yang sama --}}
        <p class="m-0 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12.5px] text-ink-500 lg:text-[13px]">
            <span x-data="{ jam: @js(now()->format('H.i')) }"
                  x-init="const atur = () => { jam = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Makassar', hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date()).replace(':', '.'); };
                          setTimeout(() => { atur(); setInterval(atur, 60000); }, (60 - new Date().getSeconds()) * 1000)">
                {{ now()->translatedFormat('l, j F') }}<span class="max-lg:hidden"> {{ now()->format('Y') }}</span> · <span class="tabular-nums" x-text="jam">{{ now()->format('H.i') }}</span> WITA @if (collect($peran)->isNotEmpty())· <span data-peran>{{ collect($peran)->join(' · ') }}</span>@endif
            </span>
            @if (! empty($lencana))
                <span class="inline-flex items-center gap-1.5 rounded-full bg-[rgba(92,158,103,.14)] px-2.5 py-0.5 text-[12px] font-medium text-status-available" data-lencana-kepala>
                    <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $lencana[0] }}
                </span>
            @endif
        </p>
        <h2 class="m-0 mt-1 font-display text-[22px] font-extrabold leading-tight tracking-normal text-ink-900 lg:text-[26px]">{{ \App\Support\Sapaan::untuk() }}, {{ \Illuminate\Support\Str::before($nama, ' ') }}</h2>
    </div>
    @if ($tombol)
        {{-- HP: satu baris yang bisa digeser dengan gradasi pudar di kanan; lg: rata bawah di kanan sapaan --}}
        <div class="relative min-w-0 lg:flex-none">
            <nav class="flex min-w-0 flex-nowrap gap-2 overflow-x-auto [scrollbar-width:none] max-lg:pr-8 lg:flex-wrap lg:overflow-visible [&::-webkit-scrollbar]:hidden" aria-label="Tombol cepat" data-tombol-cepat>
                @foreach ($tombol as $i => [$label, $url])
                    <a href="{{ $url }}" @class(['inline-flex h-10 flex-none items-center whitespace-nowrap rounded-lg px-3.5 text-[13px] font-semibold hover:no-underline pointer-coarse:h-11',
                        'bg-[#2B211A] text-white hover:bg-[#3d3027] hover:text-white' => $i === 0,
                        'border border-cream-300 bg-white text-brown-800 hover:border-cream-400 hover:bg-cream-100 hover:text-brown-800' => $i > 0])>{{ $label }}</a>
                @endforeach
            </nav>
            <span class="pointer-events-none absolute inset-y-0 right-0 w-8 bg-linear-to-l from-cream-100 to-transparent lg:hidden" aria-hidden="true"></span>
        </div>
    @endif
</header>
@else
<header class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3" data-kepala-dashboard>
    <div class="min-w-0">
        <h2 class="m-0 font-sans text-[26px] font-semibold normal-case leading-tight tracking-normal text-ink-900">{{ \App\Support\Sapaan::untuk() }}, {{ \Illuminate\Support\Str::before($nama, ' ') }}</h2>
        <div class="mt-1.5 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[12px] sm:text-[13px] text-ink-500">
            @foreach ($peran as $p)
                <span class="rounded-full bg-cream-200 px-2.5 py-0.5 text-[12px] font-medium text-ink-900" data-peran>{{ $p }}</span>
            @endforeach
            @if (! empty($lencana))
                <span class="inline-flex items-center gap-1.5 rounded-full bg-[rgba(92,158,103,.14)] px-2.5 py-0.5 text-[12px] font-medium text-status-available" data-lencana-kepala>
                    <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>{{ $lencana[0] }}
                </span>
            @endif
            <span x-data="{ jam: @js(now()->format('H.i')) }"
                  x-init="const atur = () => { jam = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Makassar', hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date()).replace(':', '.'); };
                          setTimeout(() => { atur(); setInterval(atur, 60000); }, (60 - new Date().getSeconds()) * 1000)">
                {{ now()->translatedFormat('l, j F Y') }} · <span class="tabular-nums" x-text="jam">{{ now()->format('H.i') }}</span> WITA
            </span>
        </div>
    </div>
    @if ($tombol)
        <nav class="flex w-full min-w-0 gap-2 overflow-x-auto pb-1 sm:w-auto sm:flex-wrap sm:overflow-visible sm:pb-0" aria-label="Tombol cepat" data-tombol-cepat>
            @foreach ($tombol as $i => [$label, $url])
                <a href="{{ $url }}" @class(['inline-flex h-10 flex-none items-center whitespace-nowrap rounded-lg px-3.5 text-[13px] font-semibold hover:no-underline pointer-coarse:h-11',
                    'bg-[#2B211A] text-white hover:bg-[#3d3027] hover:text-white' => $i === 0,
                    'border border-cream-300 bg-white text-brown-800 hover:border-cream-400 hover:bg-cream-100 hover:text-brown-800' => $i > 0])>{{ $label }}</a>
            @endforeach
        </nav>
    @endif
</header>
@endif
