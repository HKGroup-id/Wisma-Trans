@props(['title', 'grup' => null, 'induk' => null]) {{-- induk: [label, url] halaman daftar di jejak halaman formulir --}}
@php
    $user = auth()->user()->loadMissing('roles');
    $menu = \App\Support\MenuStaf::untuk($user);
    $grup ??= \App\Support\MenuStaf::grupAktif();
    $namaPeran = $user->roles->whereIn('code', \App\Models\Role::STAFF)->pluck('name')->join(', ');
    // Menu akun: semua staf mendapat Profil saya (foto, data diri, kata sandi) dan Keluar; Admin dan Manager juga Lihat situs
    $lihatSitus = $user->roles->whereIn('code', ['admin', 'manager'])->isNotEmpty();
    // Denyut realtime (resources/js/denyut.js): versi awal, lencana menu, dan item yang sudah ada saat halaman dibuka
    // Di Dashboard denyut juga membawa versi angka daftar kerja (area "kerja", App\Services\Dashboard\DaftarKerja::versi)
    $denyutKerja = request()->routeIs('staf.dashboard');
    $denyut = \App\Services\Realtime\Denyut::untuk($user, $denyutKerja);
    $lencana = $denyut['lencana'];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} · Panel Staf Wisma Trans</title>
    @include('partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh" x-data="panelStaf" @keydown.escape.window="laci = false; akun = false" data-denyut="{{ route('staf.denyut', $denyutKerja ? ['kerja' => 1] : []) }}" data-denyut-jeda="{{ \App\Support\IntervalPantau::ms() }}">
<script type="application/json" id="denyut-awal">@json($denyut)</script>

{{-- Sidebar: 256px, dapat diciutkan menjadi 72px berisi ikon. Di layar kecil menjadi laci.
     Gaya ciut diatur CSS (.wt-sidebar.is-ciut) supaya perubahan lebar terasa halus. --}}
<div x-show="laci" x-cloak @click="laci = false" class="fixed inset-0 z-[55] bg-[rgba(62,42,28,.44)] lg:hidden"
     x-transition:enter="transition-opacity duration-300 ease-wt motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
     x-transition:leave="transition-opacity duration-300 ease-wt motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>
<aside class="wt-sidebar fixed inset-y-0 left-0 z-[60] flex -translate-x-full flex-col overflow-hidden bg-brown-800 text-cream-150 lg:translate-x-0"
       :class="ciut && !laci && 'is-ciut'" :style="laci && 'translate: none'"
       @mouseover="tunjuk($event.target.closest('[data-tip]'))" @mouseleave="sembunyi(); tutupMelayang()"
       @focusin="tunjuk($event.target.closest('[data-tip]'))" @focusout="sembunyi()">
    <div class="relative flex h-16 flex-none items-center gap-2 pl-5 pr-4">
        <a href="{{ route('staf.dashboard') }}" class="flex min-w-0 items-center pointer-coarse:min-h-11 pointer-coarse:min-w-11 hover:no-underline" aria-label="Dashboard">
            <span class="wt-label block"><img src="{{ asset('ds/logo/DC-wismatrans-landscape.png') }}" alt="Wisma Trans" class="h-9 w-auto max-w-none"></span>
            <img src="{{ asset('ds/logo/LC-wismatrans-Logo-NoBG.png') }}" alt="" class="wt-logo-kecil absolute left-5 top-1/2 h-8 w-8 -translate-y-1/2 object-contain">
        </a>
        <button type="button" @click="laci = false" class="ml-auto flex h-11 w-11 flex-none items-center justify-center rounded border-0 bg-transparent text-cream-150 hover:bg-[rgba(242,235,220,.12)] lg:hidden" aria-label="Tutup menu">
            <x-staf.ikon nama="tutup" />
        </button>
    </div>

    <nav @click="$event.target.closest('a[href]') && (laci = false)" class="flex-1 overflow-y-auto overscroll-contain overflow-x-hidden px-3 py-4 [scrollbar-color:rgba(242,235,220,.22)_transparent] [scrollbar-width:thin]" aria-label="Menu staf" @scroll="sembunyi()">
        @foreach ($menu as $g)
            @if (! $g['anak'])
                <a href="{{ $g['url'] }}" data-tip="{{ $g['label'] }}"
                   @class(['mb-1 flex h-10 pointer-coarse:h-11 items-center gap-3 rounded px-[15px] text-sm hover:no-underline',
                       'wt-grup-aktif bg-[rgba(242,235,220,.16)] font-semibold text-cream-50' => $g['aktif'],
                       'text-[rgba(242,235,220,.78)] hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50' => ! $g['aktif']])>
                    <x-staf.ikon :nama="$g['ikon']" />
                    <span class="wt-label">{{ $g['label'] }}</span>
                </a>
            @else
                <div x-data="{ buka: @js($g['aktif']) }" class="mb-1">
                    {{-- Saat sidebar diciutkan, grup membuka panel melayang (lihat di bawah) --}}
                    <button type="button" data-tip="{{ $g['label'] }}" data-grup="g{{ $loop->index }}" :aria-expanded="modeCiut() ? melayang === 'g{{ $loop->index }}' : buka"
                            @click="modeCiut() ? alihMelayang($el) : buka = !buka"
                            :class="melayang === 'g{{ $loop->index }}' && 'bg-[rgba(242,235,220,.10)] text-cream-50'"
                            @class(['flex h-10 pointer-coarse:h-11 w-full items-center gap-3 rounded border-0 bg-transparent pl-[15px] pr-3 text-left text-sm hover:bg-[rgba(242,235,220,.10)]',
                                'wt-grup-aktif text-cream-50' => $g['aktif'], 'text-[rgba(242,235,220,.78)] hover:text-cream-50' => ! $g['aktif']])>
                        <span class="relative flex flex-none">
                            <x-staf.ikon :nama="$g['ikon']" />
                            {{-- Titik bila ada submenu berlencana (juga saat sidebar diciutkan) --}}
                            @if ($g['lencana'] ?? [])
                                <span data-lencana-grup="{{ implode(' ', $g['lencana']) }}" @unless (collect($g['lencana'])->sum(fn ($k) => $lencana[$k] ?? 0)) hidden @endunless
                                      class="absolute -right-1 -top-1 h-2 w-2 rounded-full bg-sand-300 ring-2 ring-brown-800" aria-hidden="true"></span>
                            @endif
                        </span>
                        <span class="wt-label flex-1 @if ($g['aktif']) font-semibold @endif">{{ $g['label'] }}</span>
                        <span class="wt-label flex flex-none"><x-staf.ikon nama="panah" ukuran="14" class="opacity-60 transition-transform duration-300" ::class="buka && 'rotate-180'" /></span>
                    </button>
                    {{-- Submenu membuka dan menutup dengan animasi tinggi, juga saat sidebar diciutkan --}}
                    <div x-show="buka && (!ciut || laci)" x-collapse.duration.300ms x-cloak>
                        {{-- Garis cabang tepat di bawah tengah ikon grup (12px nav + 15px + 9px) --}}
                        <x-staf.submenu :anak="$g['anak']" :lencana="$lencana" class="wt-label ml-6 pb-1 pt-0.5" />
                    </div>
                </div>
            @endif
        @endforeach
    </nav>

    {{-- Bawah sidebar: ke situs tamu (Admin dan Manager) dan keluar (ciut/lebar hanya lewat tombol ☰ di kepala) --}}
    <div class="flex-none border-t border-[rgba(242,235,220,.12)] px-3 py-3">
        @if ($lihatSitus)
            <a href="{{ route('home') }}" target="_blank" rel="noopener" data-tip="Lihat situs tamu" data-sidebar-situs
               class="mb-1 flex h-10 pointer-coarse:h-11 items-center gap-3 rounded px-[15px] text-sm text-[rgba(242,235,220,.78)] hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50 hover:no-underline">
                <x-staf.ikon nama="tautan-keluar" />
                <span class="wt-label">Lihat situs tamu</span>
            </a>
        @endif
        {{-- Konfirmasi keluar bersama (x-konfirmasi-keluar di bawah halaman) --}}
        <div data-sidebar-keluar>
            <button type="button" data-tip="Keluar" @click="$dispatch('konfirmasi-keluar')"
                    class="flex h-10 pointer-coarse:h-11 w-full items-center gap-3 rounded border-0 bg-transparent px-[15px] text-left text-sm font-medium text-[#F0918A] hover:bg-[rgba(212,81,74,.22)] hover:text-[#FFC2BC]">
                <x-staf.ikon nama="keluar" />
                <span class="wt-label">Keluar</span>
            </button>
        </div>
    </div>
</aside>

{{-- Panel submenu melayang saat sidebar diciutkan --}}
@foreach ($menu as $g)
    @if ($g['anak'])
        <div x-show="melayang === 'g{{ $loop->index }}'" x-cloak id="melayang-g{{ $loop->index }}" :style="{ left: posMelayang.x + 'px', top: posMelayang.y + 'px' }"
             @mouseenter="tahanMelayang()" @mouseleave="tutupMelayang()" @keydown.escape.window="melayang = null"
             x-transition:enter="transition duration-150 ease-wt" x-transition:enter-start="opacity-0 -translate-x-1" x-transition:enter-end="opacity-100"
             x-transition:leave="transition duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
             class="fixed z-[70] hidden w-[236px] rounded-lg border border-[rgba(242,235,220,.12)] bg-brown-800 p-2 shadow-wt-lg before:absolute before:inset-y-0 before:-left-[12px] before:w-[12px] lg:block">
            <div class="flex h-9 items-center px-3 font-display text-[11px] font-bold uppercase tracking-[.12em] text-sand-300">{{ $g['label'] }}</div>
            <x-staf.submenu :anak="$g['anak']" :lencana="$lencana" class="ml-[21px] pb-1" />
        </div>
    @endif
@endforeach

{{-- Label menu saat sidebar diciutkan: melayang di kanan ikon (di luar sidebar supaya tidak terpotong) --}}
<div x-show="tip.tampil" x-cloak role="tooltip" :style="{ left: tip.x + 'px', top: tip.y + 'px' }"
     x-transition:enter="transition duration-150 ease-wt" x-transition:enter-start="opacity-0 -translate-x-1" x-transition:enter-end="opacity-100"
     x-transition:leave="transition duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
     class="pointer-events-none fixed z-[70] hidden -translate-y-1/2 whitespace-nowrap rounded-md bg-brown-800 px-3 py-1.5 text-[13px] font-semibold text-cream-50 shadow-wt-lg lg:block"
     x-text="tip.teks"></div>

{{-- Model F2: kepala dan bingkai cokelat satu warna dengan sidebar (brown-800); isi halaman di panel krem bersudut bulat --}}
<div class="wt-konten flex min-h-dvh min-w-0 flex-col bg-brown-800" :class="ciut && 'is-ciut'">
    {{-- Kepala: tombol menu, judul (HP: grup + judul; sm ke atas: jejak Panel / Grup / Induk + judul), tanggal, dan akun --}}
    <header class="sticky top-0 z-40 flex h-[52px] items-center sm:h-16 gap-2 bg-brown-800 px-3 sm:gap-4 sm:px-6">
        {{-- 1024px ke atas: ciutkan/lebarkan sidebar; di bawahnya: buka laci menu (off-canvas) --}}
        <button type="button" @click="window.innerWidth >= 1024 ? ubahCiut() : (laci = !laci)"
                :aria-label="window.innerWidth >= 1024 ? (ciut ? 'Lebarkan sidebar' : 'Ciutkan sidebar') : (laci ? 'Tutup menu' : 'Buka menu')" :aria-expanded="window.innerWidth >= 1024 ? !ciut : laci"
                class="flex h-11 w-11 flex-none items-center justify-center rounded-lg border-0 bg-transparent text-cream-50 transition hover:bg-[rgba(242,235,220,.10)] focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-sand-300" data-tombol-menu>
            <x-staf.ikon nama="menu" ukuran="22" />
        </button>

        <div class="min-w-0 flex-1">
            <nav aria-label="Jejak halaman" class="hidden sm:block">
                <ol class="m-0 flex min-w-0 list-none items-center gap-1.5 p-0 text-[11.5px] leading-tight text-[rgba(242,235,220,.6)]">
                    <li class="flex-none">
                        <a href="{{ route('staf.dashboard') }}" class="inline-flex items-center rounded-sm text-[rgba(242,235,220,.6)] pointer-coarse:min-h-11 hover:text-cream-50 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300">Panel</a>
                    </li>
                    @if ($grup)
                        <li class="flex min-w-0 items-center gap-1.5"><span aria-hidden="true">/</span><span class="truncate">{{ $grup }}</span></li>
                    @endif
                    @if ($induk)
                        <li class="flex min-w-0 items-center gap-1.5">
                            <span aria-hidden="true">/</span><a href="{{ $induk[1] }}" class="inline-flex min-w-0 items-center truncate rounded-sm text-[rgba(242,235,220,.6)] pointer-coarse:min-h-11 hover:text-cream-50 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300">{{ $induk[0] }}</a>
                        </li>
                    @endif
                </ol>
            </nav>
            {{-- Judul satu baris: HP 15px semibold (model B · Chip akun), sm ke atas 17px extrabold di bawah jejak halaman --}}
            <h1 class="m-0 truncate font-display text-[15px] font-semibold normal-case leading-tight tracking-normal text-cream-50 sm:mt-1 sm:text-[17px] sm:font-extrabold" aria-current="page" title="{{ $title }}">{{ $title }}</h1>
        </div>

        {{-- Tanggal dan jam berjalan (WITA, mengikuti jam server) --}}
        <div class="hidden flex-none items-center gap-4 lg:flex">
            <div class="text-[13px] tabular-nums text-[rgba(242,235,220,.6)]" x-data="jamStaf(@js(['ms' => now()->getTimestampMs(), 'zona' => config('app.timezone')]))">
                <span x-text="tanggal">{{ now()->translatedFormat('j M Y') }}</span>
                <span class="mx-1">·</span>
                <span x-text="jam">{{ now()->format('H.i') }}</span> WITA
            </div>
            <span class="h-6 w-px bg-[rgba(242,235,220,.15)]" aria-hidden="true"></span>
        </div>

        <div class="relative flex-none" @click.outside="akun = false">
            <button type="button" x-ref="tombolAkun" @click="akun = !akun" :aria-expanded="akun" aria-label="Akun {{ $user->name }}"
                    class="group flex min-h-11 items-center gap-2 rounded-full border-0 bg-transparent p-0 transition focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-sand-300 sm:gap-2.5 sm:rounded-xl sm:py-1 sm:pl-1.5 sm:pr-2.5 sm:hover:bg-[rgba(242,235,220,.10)]">
                {{-- HP: chip akun berbentuk pil (foto 30px, nama depan, panah) di dalam area ketuk 44px; peran ada di kotak atas
                     dropdown. sm ke atas: pil "contents" sehingga foto ikut tata letak tombol seperti biasa. --}}
                <span class="flex h-[38px] min-w-0 items-center gap-2 rounded-full bg-[rgba(242,235,220,.10)] pl-1 pr-2.5 ring-1 ring-inset ring-[rgba(242,235,220,.12)] transition group-hover:bg-[rgba(242,235,220,.16)] group-active:bg-[rgba(242,235,220,.16)] group-aria-expanded:bg-[rgba(242,235,220,.18)] group-aria-expanded:ring-[rgba(242,235,220,.2)] sm:contents">
                    <x-avatar :user="$user" :ukuran="32" class="max-sm:!h-[30px] max-sm:!w-[30px] sm:order-first sm:ring-[1.5px] sm:ring-[rgba(228,185,143,.65)] sm:ring-offset-2 sm:ring-offset-brown-800" />
                    <span class="max-w-[96px] truncate text-[13px] font-semibold leading-tight text-cream-50 sm:hidden">{{ \Illuminate\Support\Str::before($user->name, ' ') }}</span>
                    <x-staf.ikon nama="panah" ukuran="13" class="flex-none text-[rgba(242,235,220,.55)] transition-transform sm:hidden" ::class="akun && 'rotate-180'" />
                </span>
                <span class="hidden min-w-0 text-left sm:block">
                    <span class="block max-w-[180px] truncate text-[13px] font-semibold leading-tight text-cream-50">{{ $user->name }}</span>
                    <span class="block max-w-[180px] truncate text-[11px] leading-tight text-[rgba(242,235,220,.65)]">{{ $namaPeran }}</span>
                </span>
                <x-staf.ikon nama="panah" ukuran="14" class="hidden flex-none text-[rgba(242,235,220,.65)] transition-transform sm:block" ::class="akun && 'rotate-180'" />
            </button>
            {{-- HP: area di bawah kepala diredupkan selama menu terbuka; ketuk untuk menutup (sm ke atas tanpa lapisan) --}}
            <div x-show="akun" x-cloak @click="akun = false" class="fixed inset-x-0 bottom-0 top-[52px] z-40 bg-[rgba(30,22,17,.18)] sm:hidden"
                 x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
                 x-transition:leave="transition-opacity duration-150 motion-reduce:transition-none" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0" aria-hidden="true"></div>
            {{-- Menu akun model B (Rapat): menempel 2px di bawah chip di HP (chip 38px di tengah tombol 44px), 6px di bawah tombol
                 di sm ke atas; tepi kanan sejajar chip/tombol. Kepala menu (foto, nama, lencana peran) di semua ukuran. --}}
            <div x-show="akun" x-cloak
                 x-transition:enter="transition duration-150 ease-out motion-reduce:transition-none" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
                 x-transition:leave="transition duration-150 ease-in motion-reduce:transition-none" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 -translate-y-1"
                 class="absolute right-0 top-[calc(50%+21px)] z-50 w-[248px] max-w-[calc(100vw-24px)] overflow-hidden rounded-2xl border border-[rgba(62,42,28,.08)] bg-cream-50 py-1.5 shadow-[0_12px_32px_rgba(62,42,28,.22)] sm:top-[calc(100%+6px)]">
                <div class="flex items-center gap-3 border-b border-cream-200 px-4 pb-3 pt-2.5">
                    <x-avatar :user="$user" :ukuran="40" />
                    <div class="min-w-0">
                        <div class="truncate text-[14.5px] font-bold leading-tight text-ink-900">{{ $user->name }}</div>
                        <span class="mt-1 inline-flex h-5 max-w-full items-center truncate rounded-full bg-cream-200 px-2 text-[11px] font-semibold leading-none text-clay-600">{{ $namaPeran }}</span>
                    </div>
                </div>
                <div class="pt-1.5">
                    <a href="{{ route('profil') }}" @class(['mx-1.5 flex h-11 items-center gap-3 rounded-[10px] px-2.5 text-[14px] text-ink-900 hover:bg-row-hover hover:text-ink-900 hover:no-underline active:bg-row-hover', 'bg-row-hover font-semibold' => request()->routeIs('profil')]) data-menu-profil><x-staf.ikon nama="pelanggan" ukuran="18" class="text-ink-500" />Profil saya</a>
                    {{-- Suara notifikasi item baru (denyut), disimpan di localStorage peramban ini; sakelar visual + status untuk pembaca layar --}}
                    <button type="button" @click="$store.notifStaf.alihSuara()" role="menuitemcheckbox" :aria-checked="$store.notifStaf.suara.toString()"
                            class="mx-1.5 flex h-11 w-[calc(100%-12px)] items-center gap-3 rounded-[10px] border-0 bg-transparent px-2.5 text-left text-[14px] text-ink-900 hover:bg-row-hover active:bg-row-hover" data-menu-suara>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" class="flex-none text-ink-500" aria-hidden="true"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></svg>
                        <span class="flex-1">Suara notifikasi</span>
                        <span class="sr-only" x-text="$store.notifStaf.suara ? 'Aktif' : 'Mati'"></span>
                        <span class="relative h-[22px] w-9 flex-none rounded-full transition-colors duration-150 motion-reduce:transition-none" :class="$store.notifStaf.suara ? 'bg-status-available' : 'bg-cream-300'" aria-hidden="true" data-sakelar-suara>
                            <span class="absolute left-[3px] top-[3px] h-4 w-4 rounded-full bg-white shadow-wt-xs transition-transform duration-150 motion-reduce:transition-none" :class="$store.notifStaf.suara && 'translate-x-[14px]'"></span>
                        </span>
                    </button>
                    @if ($lihatSitus)
                        <a href="{{ route('home') }}" class="mx-1.5 flex h-11 items-center gap-3 rounded-[10px] px-2.5 text-[14px] text-ink-900 hover:bg-row-hover hover:text-ink-900 hover:no-underline active:bg-row-hover" data-menu-situs><x-staf.ikon nama="situs" ukuran="18" class="text-ink-500" />Lihat situs</a>
                    @endif
                    <div class="my-1.5 border-t border-cream-200"></div>
                    <button type="button" @click="akun = false; $dispatch('konfirmasi-keluar', { kembali: $refs.tombolAkun })" data-menu-keluar
                            class="mx-1.5 flex h-11 w-[calc(100%-12px)] items-center gap-3 rounded-[10px] border-0 bg-transparent px-2.5 text-left text-[14px] text-status-dirty hover:bg-row-hover active:bg-row-hover"><x-staf.ikon nama="keluar" ukuran="18" />Keluar</button>
                </div>
            </div>
        </div>
    </header>

    {{-- Panel krem di atas bingkai cokelat: sudut atas di bawah lg; di lg hanya sudut kiri atas (22px), menempel ke tepi
         kanan dan bawah layar. Panel mengikuti tinggi isi; halaman pendek tetap sampai bawah layar. --}}
    <main class="min-w-0 flex-1 rounded-t-[18px] bg-cream-100 p-3.5 pb-[max(14px,env(safe-area-inset-bottom))] sm:p-6 lg:rounded-t-none lg:rounded-tl-[22px]">
        {{ $slot }}
    </main>
</div>

{{-- Konfirmasi sebelum tindakan seperti menonaktifkan data --}}
<form id="form-aksi" method="POST" class="hidden">
    @csrf
    <input type="hidden" name="_method" value="PATCH">
</form>
<div x-data x-show="$store.konfirmasi.buka" x-cloak @keydown.escape.window="$store.konfirmasi.buka = false"
     class="fixed inset-0 z-[380] flex items-end justify-center sm:items-center sm:p-4">
    <div @click="$store.konfirmasi.buka = false" class="absolute inset-0 bg-[rgba(62,42,28,.44)]"></div>
    <div role="alertdialog" aria-modal="true" aria-labelledby="konfirmasi-judul"
         class="relative max-h-[90dvh] w-full overflow-y-auto animate-wt-fade rounded-t-xl border border-cream-300 bg-cream-50 p-6 pb-[max(24px,env(safe-area-inset-bottom))] shadow-wt-lg sm:w-[420px] sm:max-w-full sm:rounded-md sm:pb-6">
        <div id="konfirmasi-judul" class="font-display text-base font-bold uppercase tracking-[.04em]" x-text="$store.konfirmasi.judul"></div>
        <p class="mb-0 mt-2 text-sm text-ink-500" x-text="$store.konfirmasi.pesan"></p>
        <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
            <button type="button" @click="$store.konfirmasi.buka = false" class="h-11 rounded sm:h-10 border border-cream-300 bg-transparent px-4 text-[13px] text-brown-800 hover:bg-cream-200">Batal</button>
            <button type="button" x-ref="ya" @click="$store.konfirmasi.lanjut()" x-effect="$store.konfirmasi.buka && setTimeout(() => $refs.ya.focus(), 60)"
                    class="h-11 rounded border-0 bg-status-dirty px-4 font-display sm:h-10 text-[13px] font-semibold text-cream-50 hover:opacity-90" x-text="$store.konfirmasi.label"></button>
        </div>
    </div>
</div>

<x-konfirmasi-keluar versi="staf" />

{{-- Toast "Urungkan" (sakelar aktif di tabel data master), 5 detik --}}
<div x-data x-show="$store.urungkan.item" x-cloak x-transition.opacity role="status" aria-live="polite" data-toast-urungkan
     class="fixed bottom-[max(16px,env(safe-area-inset-bottom))] left-1/2 z-[330] flex w-[min(420px,calc(100vw-32px))] -translate-x-1/2 items-center gap-3 rounded-xl bg-[#2B211A] py-2.5 pl-4 pr-2 text-[13.5px] text-[#FAF7F2] shadow-wt-lg">
    <span class="min-w-0 flex-1" x-text="$store.urungkan.item?.teks"></span>
    <button type="button" @click="$store.urungkan.urungkan()" class="h-9 flex-none rounded-lg border-0 bg-transparent px-3 font-semibold text-sand-300 pointer-coarse:h-11 hover:bg-[rgba(250,247,242,.1)]" data-tombol-urungkan>Urungkan</button>
</div>

{{-- Notifikasi item baru dari denyut (resources/js/denyut.js): kanan bawah, maks. 3, hilang setelah 8 detik --}}
<div x-data class="pointer-events-none fixed bottom-4 right-4 z-[310] flex w-[360px] max-w-[calc(100vw-32px)] flex-col gap-2" aria-live="polite" data-notif-staf>
    <template x-for="t in $store.notifStaf.items" :key="t.kunci">
        <div class="pointer-events-auto flex animate-wt-fade items-center gap-3 rounded-lg border border-l-4 border-cream-300 border-l-clay-500 bg-cream-50 py-2.5 pl-4 pr-2 shadow-wt-lg" role="status">
            <p class="m-0 min-w-0 flex-1 text-[13px] leading-snug text-ink-900" x-text="t.teks"></p>
            <a :href="t.url" class="flex h-8 flex-none items-center rounded bg-clay-500 px-3 text-xs pointer-coarse:h-11 font-semibold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline">Tinjau</a>
            <button type="button" @click="$store.notifStaf.tutup(t.kunci)" aria-label="Tutup notifikasi"
                    class="flex h-8 w-8 flex-none items-center justify-center rounded border-0 bg-transparent text-ink-500 hover:bg-cream-200 hover:text-ink-900 pointer-coarse:h-11 pointer-coarse:w-11"><x-staf.ikon nama="tutup" ukuran="14" /></button>
        </div>
    </template>
</div>

@include('partials.toasts')
@include('partials.staf-skrip')
@stack('scripts')
@livewireScripts
</body>
</html>
