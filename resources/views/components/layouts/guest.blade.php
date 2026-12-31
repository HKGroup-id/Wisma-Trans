@props(['title' => null])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · Wisma Trans' : 'Wisma Trans · Penginapan di Malili' }}</title>
    @include('partials.favicon')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@500;600;700;800&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    @stack('head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-dvh">
@php
    $nav = [
        ['label' => 'Kamar', 'route' => 'kamar', 'aktif' => ['kamar', 'kamar.tipe']],
        ['label' => 'Resto', 'route' => 'menu', 'aktif' => ['menu']],
        ['label' => 'Laundry', 'route' => 'laundry', 'aktif' => ['laundry', 'laundry.pesan']],
        ['label' => 'Aula', 'route' => 'aula', 'aktif' => ['aula', 'aula.ajukan']],
        ['label' => 'Kontak', 'route' => 'kontak', 'aktif' => ['kontak']],
    ];
    // Dipakai laci menu dan footer HP (satu sumber): tagline dan tautan sosial dari pengaturan ($wisma)
    $taglineWisma = 'Simple · Clean · Favour';
    $sosialWisma = [
        ['WhatsApp', 'https://wa.me/'.$wisma['whatsapp'], '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/><path d="M8.5 9.5c0 3 2.5 5.5 5.5 5.5l1-1.5-2-1-1 1a5 5 0 0 1-2-2l1-1-1-2z"/>'],
        ['Instagram', $wisma['instagram'], '<rect x="3.5" y="3.5" width="17" height="17" rx="4.5"/><circle cx="12" cy="12" r="3.8"/><path d="M17.2 6.8h.01"/>'],
        ['Facebook', $wisma['facebook'], '<path d="M14.5 3.5h-2a3.5 3.5 0 0 0-3.5 3.5v3H7v3h2v7.5h3V13h2.4l.6-3h-3V7.4a.9.9 0 0 1 .9-.9h1.6Z"/>'],
    ];
@endphp

{{-- Laci: kunci gulir halaman selama terbuka, fokus ke tombol tutup saat dibuka dan kembali ke tombol pembukanya saat ditutup --}}
{{-- HP (di bawah md): gaya hotel premium 64px, grid tiga kolom: menu di kiri, logo di tengah, akun di kanan --}}
<header x-data="{ laci: false, akun: false, pembukaLaci: null }" @keydown.escape.window="laci = false; akun = false"
        x-init="$watch('laci', buka => { document.documentElement.classList.toggle('overflow-hidden', buka); if (buka) { $nextTick(() => $refs.tutupLaci.focus()) } else if ($refs.panelLaci.contains(document.activeElement) || document.activeElement === document.body) { ((pembukaLaci && pembukaLaci.getClientRects().length) ? pembukaLaci : $refs.tombolLaci).focus() } })"
        class="sticky top-0 z-40 bg-brown-900 shadow-[inset_0_-1px_0_rgba(242,235,220,.06)]">
    <div class="flex min-h-[72px] items-center gap-4 px-4 py-2 sm:px-6 max-md:grid max-md:h-16 max-sm:h-[52px] max-md:min-h-0 max-md:grid-cols-[1fr_auto_1fr] max-md:gap-0 max-md:!px-[18px] max-md:py-0">
        <a href="{{ route('home') }}" class="flex flex-none items-center pointer-coarse:min-h-11 max-md:order-2 max-md:min-h-11 max-md:justify-self-center max-md:rounded-sm max-md:focus-visible:shadow-none max-md:focus-visible:outline max-md:focus-visible:outline-1 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-[#E2B48A] max-md:active:opacity-80">
            <img src="{{ asset('ds/logo/DC-wismatrans-landscape-transparan.png') }}" alt="Wisma Trans" class="h-10 w-auto sm:h-12 max-md:hidden">
            <img src="{{ asset('ds/logo/wismatrans-landscape-cream-clear.png') }}" alt="Wisma Trans" width="131" height="20" class="h-5 w-auto md:hidden">
        </a>

        <nav class="mx-auto hidden flex-wrap justify-center gap-1 lg:flex" aria-label="Menu utama">
            @foreach ($nav as $item)
                @php $aktif = request()->routeIs(...$item['aktif']); @endphp
                {{-- Menu aktif: kotak dengan garis bawah yang menyatu di tepi bawahnya --}}
                <a href="{{ route($item['route']) }}"
                   @class([
                       'relative whitespace-nowrap rounded-t px-2.5 py-2 pointer-coarse:py-4 font-display text-xs font-semibold uppercase leading-none tracking-[.08em] hover:bg-[rgba(242,235,220,.12)] hover:no-underline',
                       'bg-[rgba(242,235,220,.14)] text-cream-50 hover:text-cream-50 after:absolute after:inset-x-0 after:bottom-0 after:h-0.5 after:bg-sand-300' => $aktif,
                       'text-cream-150 hover:text-cream-150' => ! $aktif,
                   ])
                   @if ($aktif) aria-current="page" @endif>{{ $item['label'] }}</a>
            @endforeach
        </nav>

        {{-- Di HP isi kelompok ini menjadi sel grid header (contents): tombol menu kolom kiri, akun kolom kanan --}}
        <div class="ml-auto flex flex-none items-center gap-3 lg:ml-0 max-md:contents">
            {{-- Cek Pesanan hanya untuk tamu tanpa akun; yang sudah masuk memakai Pesanan saya. Di HP ada di laci menu. --}}
            @guest
                <a href="{{ route('cek') }}" class="hidden whitespace-nowrap p-2 text-sm text-[rgba(242,235,220,.78)] pointer-coarse:py-3 hover:text-cream-150 hover:no-underline sm:inline-block max-md:!hidden">Cek Pesanan</a>
            @endguest

            @auth
                <div class="relative hidden lg:block" @click.outside="akun = false">
                    <button type="button" x-ref="tombolAkunTamu" @click="akun = !akun" :aria-expanded="akun"
                            class="flex h-10 pointer-coarse:h-11 max-w-[220px] items-center gap-2 rounded border border-[rgba(242,235,220,.22)] bg-[rgba(242,235,220,.12)] pl-1.5 pr-4 font-display text-[13px] font-semibold text-cream-150">
                        <x-avatar :user="auth()->user()" :ukuran="28" warna="bg-sand-300 text-brown-800" />
                        <span class="truncate">{{ auth()->user()->name }}</span>
                        <img src="{{ asset('ds/icons/chevron-up.svg') }}" alt="" width="12" height="12" class="flex-none brightness-0 invert transition-transform" :class="akun ? '' : 'rotate-180'">
                    </button>
                    <div x-cloak x-show="akun" x-transition.opacity.duration.150ms
                         class="absolute right-0 top-12 z-50 w-52 max-w-[calc(100vw-32px)] overflow-hidden rounded-md border border-cream-300 bg-cream-50 py-1 shadow-wt-lg">
                        @if (auth()->user()->isStaff())
                            <a href="{{ route('staf.dashboard') }}" class="block px-4 py-2.5 text-sm pointer-coarse:py-3 text-ink-900 hover:bg-row-hover hover:text-ink-900 hover:no-underline">Panel staf</a>
                        @endif
                        <a href="{{ route('pesanan') }}" class="block px-4 py-2.5 text-sm pointer-coarse:py-3 text-ink-900 hover:bg-row-hover hover:text-ink-900 hover:no-underline">Pesanan saya</a>
                        <a href="{{ route('profil') }}" class="block px-4 py-2.5 text-sm pointer-coarse:py-3 text-ink-900 hover:bg-row-hover hover:text-ink-900 hover:no-underline">Profil</a>
                        <div class="border-t border-cream-300">
                            <button type="button" @click="akun = false; $dispatch('konfirmasi-keluar', { kembali: $refs.tombolAkunTamu })" data-menu-keluar
                                    class="block w-full px-4 py-2.5 text-left text-sm pointer-coarse:py-3 text-status-dirty hover:bg-row-hover">Keluar</button>
                        </div>
                    </div>
                </div>
                {{-- HP: nama depan + foto, membuka laci menu (bagian akun ada di atas laci); tamu dan staf sama --}}
                @php
                    $penggunaHeader = auth()->user();
                    $namaDepan = \Illuminate\Support\Str::before(trim((string) $penggunaHeader->name).' ', ' ');
                @endphp
                <button type="button" @click="pembukaLaci = $el; laci = true" :aria-expanded="laci" aria-controls="laci-menu" aria-label="Akun {{ $namaDepan }}, buka menu" data-akun-header
                        class="order-3 flex min-h-11 min-w-0 items-center gap-2 justify-self-end border-0 bg-transparent p-0 text-[12.5px] font-semibold text-[#FFFDF6] sm:text-[13.5px] md:hidden max-md:rounded-sm max-md:focus-visible:shadow-none max-md:focus-visible:outline max-md:focus-visible:outline-1 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-[#E2B48A] max-md:active:opacity-80">
                    <span class="max-w-[9ch] truncate">{{ $namaDepan }}</span>
                    <x-avatar :user="$penggunaHeader" :ukuran="30" warna="bg-[linear-gradient(135deg,#E2B48A,#B5714A)] text-brown-950"
                              class="!text-[11.5px] !font-extrabold shadow-[0_0_0_1.5px_rgba(242,235,220,.25)]" />
                </button>
            @else
                <a href="{{ route('login') }}" @click.prevent="$dispatch('buka-akun', { mode: 'masuk' })"
                   class="wt-btn-primary h-10 px-5 text-[13px] !font-semibold !normal-case max-md:order-3 max-md:-mr-2 max-md:h-11 max-md:min-w-11 max-md:justify-self-end max-md:bg-transparent max-md:px-2 max-md:text-[13.5px] max-sm:text-[12.5px] max-md:tracking-[.02em] max-md:text-[#E2B48A] max-md:hover:bg-transparent max-md:hover:text-[#F0CBA6] max-md:rounded-sm max-md:focus-visible:shadow-none max-md:focus-visible:outline max-md:focus-visible:outline-1 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-[#E2B48A] max-md:active:opacity-80">Masuk</a>
            @endauth

            <button type="button" x-ref="tombolLaci" @click="pembukaLaci = $el; laci = true" :aria-expanded="laci" aria-controls="laci-menu" class="flex h-11 w-11 flex-col items-center justify-center gap-[5px] rounded border border-[rgba(242,235,220,.22)] lg:hidden max-md:order-1 max-md:-ml-[11px] max-md:justify-self-start max-md:border-0 max-md:rounded-sm max-md:focus-visible:shadow-none max-md:focus-visible:outline max-md:focus-visible:outline-1 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-[#E2B48A] max-md:active:opacity-80" aria-label="Buka menu">
                <span class="block h-0.5 w-[18px] rounded bg-cream-150 max-md:hidden"></span>
                <span class="block h-0.5 w-[18px] rounded bg-cream-150 max-md:hidden"></span>
                <span class="block h-0.5 w-[18px] rounded bg-cream-150 max-md:hidden"></span>
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#FFFDF6" stroke-width="1.6" stroke-linecap="round" aria-hidden="true" class="md:hidden"><path d="M4 8h16M10 16h10"/></svg>
            </button>
        </div>
    </div>

    {{-- Laci menu untuk layar kecil (acuan docs/mockup laci HP: belum masuk, tamu, staf) --}}
    @php
        $fokusLaci = 'focus-visible:outline focus-visible:outline-1 focus-visible:outline-offset-2 focus-visible:outline-[#E2B48A]';
        // Ikon garis per menu, kunci = nama route di $nav
        $ikonLaci = [
            'kamar' => '<path d="M2 20v-8a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v8"/><path d="M4 10V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v4"/><path d="M2 17h20"/>',
            'menu' => '<path d="M7 3v8M5 3v4a2 2 0 0 0 4 0V3M7 11v10M17 3c-2 2-2 6 0 8v10"/>',
            'laundry' => '<rect x="4" y="3" width="16" height="18" rx="2"/><circle cx="12" cy="13" r="4"/><path d="M8 6h2"/>',
            'aula' => '<rect x="3" y="4" width="18" height="12" rx="1.5"/><path d="M8 20h8M12 16v4"/>',
            'kontak' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
        ];
        $panahLaci = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="flex-none"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
    @endphp
    <div x-cloak x-show="laci" class="fixed inset-0 z-50 lg:hidden">
        <div x-show="laci" x-transition.opacity @click="laci = false" class="absolute inset-0 bg-[rgba(20,13,9,.6)] backdrop-blur-[4px]"></div>
        <div id="laci-menu" x-ref="panelLaci" x-show="laci" role="dialog" aria-modal="true" aria-label="Menu" data-laci-menu
             x-transition:enter="transition duration-200 ease-wt motion-reduce:transition-none" x-transition:enter-start="translate-x-full max-md:-translate-x-full" x-transition:enter-end="translate-x-0"
             x-transition:leave="transition duration-150 ease-wt motion-reduce:transition-none" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full max-md:-translate-x-full"
             class="absolute inset-y-0 right-0 flex w-[272px] max-w-[80vw] flex-col sm:w-[336px] sm:max-w-[86vw] overflow-hidden border-l border-[rgba(242,235,220,.06)] text-[#FFFDF6] shadow-[-30px_0_60px_rgba(0,0,0,.4)] max-md:left-0 max-md:right-auto max-md:border-l-0 max-md:border-r max-md:shadow-[30px_0_60px_rgba(0,0,0,.4)]"
             style="background: radial-gradient(ellipse 90% 45% at 100% 0%, rgba(226,180,138,.12), transparent 70%), linear-gradient(180deg, var(--color-brown-900), var(--color-brown-950))">
            {{-- Tanda W samar di latar --}}
            <img src="{{ asset('ds/logo/LC-wismatrans-Logo-NoBG.png') }}" alt="" aria-hidden="true" class="pointer-events-none absolute -right-[70px] bottom-[90px] w-[300px] max-w-none select-none opacity-[.045]">

            <div class="relative flex min-h-0 flex-1 flex-col overflow-y-auto overscroll-contain pb-[env(safe-area-inset-bottom)]">
                <div class="flex flex-none items-center justify-between px-4 pb-3 pt-4 sm:px-[26px] sm:pb-[18px] sm:pt-[22px]">
                    <img src="{{ asset('ds/logo/wismatrans-landscape-cream-clear.png') }}" alt="Wisma Trans" class="h-[22px] w-auto sm:h-[26px]">
                    <button type="button" x-ref="tutupLaci" @click="laci = false" aria-label="Tutup menu"
                            class="relative flex h-9 w-9 flex-none items-center justify-center rounded-full border border-[rgba(242,235,220,.18)] sm:h-[38px] sm:w-[38px] bg-transparent text-[#FFFDF6] before:absolute before:-inset-[3px] hover:bg-[rgba(242,235,220,.08)] {{ $fokusLaci }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                    </button>
                </div>

                @auth
                    @php
                        $pengguna = auth()->user()->loadMissing('roles');
                        // Lencana peran hanya untuk staf, dari data peran (sama dengan header panel staf)
                        $peranLaci = $pengguna->isStaff() ? $pengguna->roles->whereIn('code', \App\Models\Role::STAFF)->pluck('name')->join(' · ') : '';
                        $pilAkun = 'relative inline-flex h-8 items-center whitespace-nowrap rounded-full px-2 text-[11.5px] font-semibold sm:px-[13px] sm:text-[12.5px] before:absolute before:inset-x-0 before:-inset-y-1.5 hover:no-underline '.$fokusLaci;
                    @endphp
                    {{-- Akun (di layar lebar ada di tombol profil header) --}}
                    <div class="flex-none px-4 pb-4 pt-1 sm:px-[26px] sm:pb-[22px]" data-laci-akun>
                        <div class="flex items-center gap-3 sm:gap-3.5">
                            <x-avatar :user="$pengguna" :ukuran="48" warna="bg-[linear-gradient(135deg,#E2B48A,#B5714A)] text-brown-950"
                                      class="!text-[13px] !font-extrabold shadow-[0_0_0_3px_rgba(226,180,138,.15)] max-sm:!h-10 max-sm:!w-10 sm:!text-[15px]" />
                            <div class="min-w-0 flex-1">
                                <div class="text-xs leading-tight text-[rgba(242,235,220,.55)]">Selamat datang,</div>
                                <div class="mt-0.5 flex min-w-0 items-center gap-2">
                                    <span class="truncate text-[14px] font-bold leading-tight sm:text-base">{{ $pengguna->name }}</span>
                                    @if ($peranLaci !== '')
                                        <span class="inline-flex h-[18px] min-w-0 max-w-[55%] flex-none items-center rounded-full border border-[rgba(226,180,138,.45)] px-[7px] font-display text-[10.5px] font-bold uppercase tracking-[.14em] sm:text-[8.5px] text-[#E2B48A]" data-laci-peran>
                                            <span class="truncate">{{ $peranLaci }}</span>
                                        </span>
                                    @endif
                                </div>
                                <div class="mt-0.5 truncate text-[11.5px] text-[rgba(242,235,220,.5)]">{{ $pengguna->email }}</div>
                            </div>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-1.5 sm:mt-3.5 sm:gap-2" @click="$event.target.closest('a') && (laci = false)">
                            @if ($pengguna->isStaff())
                                <a href="{{ route('staf.dashboard') }}" class="{{ $pilAkun }} bg-[#E2B48A] text-brown-950 hover:bg-[#EBC39D] hover:text-brown-950">Panel staf</a>
                            @endif
                            @foreach ([['Pesanan saya', 'pesanan'], ['Profil', 'profil']] as [$labelPil, $routePil])
                                @php $pilAktif = request()->routeIs($routePil); @endphp
                                <a href="{{ route($routePil) }}" @if ($pilAktif) aria-current="page" @endif
                                   @class([$pilAkun, 'border hover:bg-[rgba(242,235,220,.08)]',
                                       'border-[rgba(226,180,138,.55)] text-[#E2B48A] hover:text-[#E2B48A]' => $pilAktif,
                                       'border-[rgba(242,235,220,.16)] text-[rgba(255,253,246,.88)] hover:text-[#FFFDF6]' => ! $pilAktif])>{{ $labelPil }}</a>
                            @endforeach
                        </div>
                    </div>
                @endauth

                <div class="mx-4 sm:mx-[26px] h-px flex-none bg-[linear-gradient(90deg,rgba(242,235,220,.14),transparent)]" aria-hidden="true"></div>

                {{-- Laci menutup saat tautan diklik (termasuk Masuk/Daftar yang membuka jendela akun) atau Esc --}}
                <nav class="flex flex-none flex-col px-4 pt-1 sm:px-[26px] sm:pt-1.5" aria-label="Menu utama" @click="$event.target.closest('a') && (laci = false)">
                    @foreach ($nav as $item)
                        @php $aktif = request()->routeIs(...$item['aktif']); @endphp
                        <a href="{{ route($item['route']) }}" @if ($aktif) aria-current="page" @endif
                           @class([
                               'relative flex min-h-10 items-center gap-3 py-[9px] font-display text-[13px] uppercase leading-none tracking-[.12em] hover:no-underline sm:min-h-11 sm:gap-3.5 sm:py-[11px] sm:text-[14px] sm:tracking-[.14em]',
                               $fokusLaci,
                               'font-extrabold text-[#E2B48A] hover:text-[#E2B48A]' => $aktif,
                               'font-semibold text-[rgba(255,253,246,.92)] hover:text-[#FFFDF6]' => ! $aktif,
                           ])>
                            @if ($aktif)
                                <span class="absolute -left-4 sm:-left-[26px] top-1/2 h-[18px] w-[3px] -translate-y-1/2 rounded-r-sm bg-[#E2B48A]" aria-hidden="true"></span>
                            @endif
                            <span @class(['flex w-5 flex-none justify-center sm:w-[22px]', 'text-[#E2B48A]' => $aktif, 'text-[rgba(226,180,138,.75)]' => ! $aktif])>
                                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="h-4 w-4 sm:h-[18px] sm:w-[18px]">{!! $ikonLaci[$item['route']] ?? '' !!}</svg>
                            </span>
                            {{ $item['label'] }}
                        </a>
                    @endforeach
                </nav>

                <div class="mt-auto flex-none px-4 pb-5 pt-5 sm:px-[26px] sm:pb-[26px] sm:pt-6">
                    @guest
                        <div @click="$event.target.closest('a') && (laci = false)">
                            <a href="{{ route('cek') }}" class="flex items-center gap-3 border-y border-[rgba(242,235,220,.08)] py-3.5 text-[13.5px] text-[rgba(255,253,246,.85)] hover:text-[#FFFDF6] hover:no-underline {{ $fokusLaci }}">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#E2B48A" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="flex-none"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                                <span class="min-w-0 flex-1">Cek pesanan</span>
                                <span class="text-[rgba(242,235,220,.4)]">{!! $panahLaci !!}</span>
                            </a>
                            <p class="mb-0 mt-[18px] text-[12.5px] leading-normal text-[rgba(242,235,220,.6)]">Masuk untuk memesan kamar dan melihat semua pesanan Anda.</p>
                            <div class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-[1.3fr_1fr] sm:gap-2.5">
                                <a href="{{ route('login') }}" @click.prevent="$dispatch('buka-akun', { mode: 'masuk' })"
                                   class="inline-flex h-10 items-center justify-center rounded-full bg-[#E2B48A] font-display text-[11px] font-extrabold uppercase tracking-[.14em] sm:h-12 sm:text-[11.5px] sm:tracking-[.16em] text-brown-950 hover:bg-[#EBC39D] hover:text-brown-950 hover:no-underline {{ $fokusLaci }}">Masuk</a>
                                <a href="{{ route('register') }}" @click.prevent="$dispatch('buka-akun', { mode: 'daftar' })"
                                   class="inline-flex h-10 items-center justify-center rounded-full border border-[rgba(242,235,220,.28)] font-display text-[11px] font-bold uppercase tracking-[.14em] sm:h-12 sm:text-[11.5px] sm:tracking-[.16em] text-[#FFFDF6] hover:bg-[rgba(242,235,220,.08)] hover:text-[#FFFDF6] hover:no-underline {{ $fokusLaci }}">Daftar</a>
                            </div>
                        </div>
                    @endguest
                    @auth
                        <button type="button" @click="laci = false; $dispatch('konfirmasi-keluar', { kembali: $refs.tombolLaci })" data-laci-keluar
                                class="flex w-full items-center justify-between gap-3 border-0 border-t border-[rgba(242,235,220,.08)] bg-transparent py-3.5 text-left text-[13.5px] text-[#F0A29C] hover:text-[#F6B9B4] {{ $fokusLaci }}">
                            Keluar
                            <span class="opacity-60">{!! $panahLaci !!}</span>
                        </button>
                    @endauth

                    <div class="mt-[22px] flex flex-wrap items-center justify-between gap-x-2 gap-y-3">
                        <span class="whitespace-nowrap font-display text-[10.5px] font-bold uppercase tracking-[.2em] sm:text-[8.5px] text-[rgba(226,180,138,.75)]">{{ $taglineWisma }}</span>
                        <div class="flex gap-2">
                            @foreach ($sosialWisma as [$namaSosial, $urlSosial, $ikonSosial])
                                <a href="{{ $urlSosial }}" target="_blank" rel="noopener" aria-label="{{ $namaSosial }}"
                                   class="flex h-[34px] w-[34px] items-center justify-center rounded-full border border-[rgba(242,235,220,.18)] text-[rgba(255,253,246,.75)] hover:border-[rgba(242,235,220,.32)] hover:text-[#FFFDF6] {{ $fokusLaci }}">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $ikonSosial !!}</svg>
                                </a>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</header>

<main>
    {{ $slot }}
</main>

<footer class="bg-brown-950 text-[rgba(242,235,220,.72)] max-md:text-[rgba(242,235,220,.75)]">
    @php
        $labelFooter = 'font-display text-[11px] font-bold uppercase tracking-[.16em] text-[rgba(242,235,220,.45)]';
        // Cek Pesanan hanya untuk tamu tanpa akun (sama dengan navbar); yang sudah masuk ke Pesanan saya
        $jelajahi = [['Kamar', route('kamar')], ['Resto', route('menu')], ['Laundry', route('laundry')], ['Aula', route('aula')], (auth()->check() ? ['Pesanan saya', route('pesanan')] : ['Cek Pesanan', route('cek')]), ['Ketentuan', route('ketentuan')], ['Kontak', route('kontak')]];
        // Jam dari pengaturan: check-in/out (AppServiceProvider, settings) dan Resto (JadwalResto, bawaan JAM_BUKA–JAM_TUTUP)
        $jamLayanan = [
            ['Check-in', $wisma['checkIn'].' WITA'],
            ['Check-out', $wisma['checkOut'].' WITA'],
            ['Resto', \App\Services\Layanan\JadwalResto::jamBuka().'–'.\App\Services\Layanan\JadwalResto::jamTutup().' WITA'],
            ['Resepsionis', '24 jam'],
        ];
        // Dipakai footer desktop dan HP (satu sumber)
        $deskripsiFooter = 'Menginap nyaman, bersantap hangat, dan ruang pertemuan untuk setiap acara di pusat kota Malili.';
        $taglineFooter = $taglineWisma;
    @endphp
    {{-- 4 kolom di desktop; 768–1023px dua kolom (Merek + Jelajahi, Jam Layanan + Hubungi Kami); ponsel satu kolom --}}
    <div class="wt-container grid grid-cols-1 items-start gap-x-8 gap-y-10 py-14 max-md:hidden md:grid-cols-2 lg:grid-cols-[1.3fr_1fr_1fr_1.15fr]">
        <div class="flex min-w-0 flex-col gap-5">
            <img src="{{ asset('ds/logo/wismatrans-landscape-dark-transparan.png') }}" alt="Wisma Trans" class="-mb-3 h-[52px] w-auto self-start">
            <p class="m-0 max-w-[280px] text-sm leading-[1.7]">{{ $deskripsiFooter }}</p>
            <div class="flex items-center gap-4 pointer-coarse:-mx-3 pointer-coarse:gap-0">
                <a href="https://wa.me/{{ $wisma['whatsapp'] }}" target="_blank" rel="noopener" title="WhatsApp" class="flex opacity-80 hover:opacity-100 pointer-coarse:h-11 pointer-coarse:w-11 pointer-coarse:items-center pointer-coarse:justify-center"><img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="WhatsApp" width="20" height="20"></a>
                <a href="{{ $wisma['instagram'] }}" target="_blank" rel="noopener" title="Instagram" class="flex opacity-80 hover:opacity-100 pointer-coarse:h-11 pointer-coarse:w-11 pointer-coarse:items-center pointer-coarse:justify-center"><img src="{{ asset('ds/icons/instagram.svg') }}" alt="Instagram" width="20" height="20"></a>
                <a href="{{ $wisma['facebook'] }}" target="_blank" rel="noopener" title="Facebook" class="flex opacity-80 hover:opacity-100 pointer-coarse:h-11 pointer-coarse:w-11 pointer-coarse:items-center pointer-coarse:justify-center"><img src="{{ asset('ds/icons/facebook.svg') }}" alt="Facebook" width="20" height="20"></a>
            </div>
            <div class="font-display text-[11px] font-bold uppercase tracking-[.2em] text-sand-300">{{ $taglineFooter }}</div>
        </div>
        <nav class="flex min-w-0 flex-col gap-3" aria-labelledby="footer-jelajahi" data-footer-jelajahi>
            <div id="footer-jelajahi" class="{{ $labelFooter }}">Jelajahi</div>
            {{-- Ponsel: dua kolom kecil agar tidak terlalu panjang. Tautan rapat (32px) untuk mouse; layar sentuh tetap 44px --}}
            <ul class="m-0 grid list-none grid-cols-2 gap-x-6 p-0 md:grid-cols-1" role="list">
                @foreach ($jelajahi as [$label, $url])
                    <li><a href="{{ $url }}" class="flex min-h-8 items-center pointer-coarse:min-h-11 text-sm text-[rgba(242,235,220,.82)] transition-colors hover:text-sand-300 hover:no-underline">{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>
        <div class="flex min-w-0 flex-col gap-3" data-footer-jam>
            <div class="{{ $labelFooter }}">Jam layanan</div>
            @foreach ($jamLayanan as [$label, $nilai])
                <div class="flex flex-col gap-0.5">
                    <span class="text-[13px] text-[rgba(242,235,220,.55)]">{{ $label }}</span>
                    <span class="text-[15px] tabular-nums text-[rgba(242,235,220,.82)]">{{ $nilai }}</span>
                </div>
            @endforeach
        </div>
        <div class="flex min-w-0 flex-col gap-3" data-footer-hubungi>
            <div class="{{ $labelFooter }}">Hubungi kami</div>
            <div class="text-sm leading-[1.7] text-[rgba(242,235,220,.82)]">{!! implode('<br>', array_map('e', $wisma['alamat'])) !!}</div>
            <a href="{{ $wisma['maps'] }}" target="_blank" rel="noopener" class="-my-3 self-start py-3 text-sm text-sand-300 underline underline-offset-4 hover:text-cream-150">Lihat di Google Maps</a>
            <div class="mt-2">
                <div class="whitespace-nowrap font-display text-[19px] font-bold tabular-nums tracking-[.02em] text-cream-150">{{ $wisma['telepon'] }}</div>
                <div class="text-sm text-[rgba(242,235,220,.62)]">Telepon atau WhatsApp</div>
            </div>
            <a href="mailto:{{ $wisma['email'] }}" class="-my-1.5 flex min-h-11 min-w-0 items-center gap-2 self-start text-sm text-[rgba(242,235,220,.82)] transition-colors hover:text-sand-300 hover:no-underline" data-footer-email>
                <svg class="flex-none" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6 8.5-6"/></svg>
                <span class="min-w-0 break-words [overflow-wrap:anywhere]">{{ $wisma['email'] }}</span>
            </a>
            <a href="{{ route('instansi') }}"{!! \App\Support\MasukInstansi::klik() !!} class="-my-3 self-start py-3 text-sm text-sand-300 underline underline-offset-4 hover:text-cream-150">Pengajuan untuk instansi</a>
        </div>
    </div>
    <div class="border-t border-[rgba(255,255,255,.12)] max-md:hidden">
        <div class="wt-container py-6 text-center text-[13px] text-[rgba(242,235,220,.55)] md:text-left" data-hak-cipta>
            © {{ now()->year }} Wisma Trans. Hak cipta dilindungi.
        </div>
    </div>

    {{-- HP (< md): versi minimalis tanpa kartu, data sama dengan footer desktop di atas ($wisma, $jamLayanan, $jelajahi) --}}
    @php
        $fokusHp = 'rounded-sm focus-visible:outline focus-visible:outline-1 focus-visible:outline-offset-2 focus-visible:outline-[#E2B48A]';
        $labelHp = 'm-0 mt-[30px] font-display text-[10.5px] font-semibold uppercase tracking-[.24em] sm:text-[9.5px] text-[rgba(226,180,138,.75)]';
        $panahSerong = '<svg class="flex-none text-[rgba(242,235,220,.45)]" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg>';
        // Alamat satu baris pendek: jalan + kota ("Jl. Soekarno Hatta No. 17, Malili")
        $alamatSingkat = trim(($wisma['alamat'][0] ?? '').(isset($wisma['alamat'][1]) ? ', '.Str::before($wisma['alamat'][1], ',') : ''), ', ');
        $kontakHp = [
            ['Telepon / WhatsApp', $wisma['telepon'], 'https://wa.me/'.$wisma['whatsapp'], true, 'data-footer-hp-wa'],
            ['Alamat', $alamatSingkat, $wisma['maps'], true, 'data-footer-hp-alamat'],
            ['Email', $wisma['email'], 'mailto:'.$wisma['email'], false, 'data-footer-hp-email'],
        ];
        // Jelajahi HP: daftar yang sama (huruf kecil setelah kata pertama), ditambah pengajuan instansi berlabel pendek
        $jelajahiHp = array_map(fn ($j) => [Str::ucfirst(Str::lower($j[0])), $j[1], ''], $jelajahi);
        $jelajahiHp[] = ['Instansi', route('instansi'), \App\Support\MasukInstansi::klik()];
    @endphp
    <div class="px-7 pb-[30px] pt-10 md:hidden" data-footer-hp>
        <img src="{{ asset('ds/logo/wismatrans-landscape-cream-clear.png') }}" alt="Wisma Trans" class="block h-6 w-auto">
        <p class="m-0 mt-3.5 text-[14px] leading-[1.65]">{{ $deskripsiFooter }}</p>

        <h2 class="{{ $labelHp }}">Hubungi kami</h2>
        <div class="mt-1.5">
            @foreach ($kontakHp as [$label, $nilai, $url, $tabBaru, $penanda])
                <a href="{{ $url }}" @if ($tabBaru) target="_blank" rel="noopener" @endif {{ $penanda }}
                   class="flex min-h-11 items-center justify-between gap-4 border-b border-[rgba(242,235,220,.08)] py-3.5 hover:no-underline {{ $fokusHp }}">
                    <span class="min-w-0">
                        <span class="block text-[11.5px] text-[rgba(242,235,220,.5)]">{{ $label }}</span>
                        <span class="mt-[3px] block text-[14px] text-[#FFFDF6] [overflow-wrap:anywhere] sm:text-[15px]">{{ $nilai }}</span>
                    </span>
                    {!! $panahSerong !!}
                </a>
            @endforeach
        </div>

        <h2 class="{{ $labelHp }}">Jam layanan</h2>
        <dl class="m-0 mt-2.5">
            @foreach ($jamLayanan as [$label, $nilai])
                <div class="flex items-baseline justify-between gap-4 py-1.5 text-[14px]">
                    <dt class="text-[rgba(242,235,220,.55)]">{{ $label }}</dt>
                    <dd class="m-0 text-right tabular-nums text-[#FFFDF6]">{{ $nilai }}</dd>
                </div>
            @endforeach
        </dl>

        <nav aria-labelledby="footer-hp-jelajahi" data-footer-hp-jelajahi>
            <h2 id="footer-hp-jelajahi" class="{{ $labelHp }}">Jelajahi</h2>
            <ul class="m-0 mt-2.5 grid list-none grid-cols-2 gap-x-6 gap-y-3 p-0" role="list">
                @foreach ($jelajahiHp as [$label, $url, $klik])
                    <li><a href="{{ $url }}"{!! $klik !!} class="flex min-h-8 items-center text-[14px] text-[rgba(255,253,246,.85)] sm:text-[14.5px] hover:text-sand-300 hover:no-underline {{ $fokusHp }}">{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>

        <div class="mt-9 flex items-center justify-between">
            <div class="-ml-[13px] flex items-center -space-x-1 text-[rgba(255,253,246,.7)]">
                @foreach ($sosialWisma as [$nama, $url, $ikon])
                    <a href="{{ $url }}" target="_blank" rel="noopener" aria-label="{{ $nama }}" class="flex h-11 w-11 items-center justify-center hover:text-[#FFFDF6] {{ $fokusHp }}">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $ikon !!}</svg>
                    </a>
                @endforeach
            </div>
            <button type="button" x-data @click="window.scrollTo({ top: 0, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })"
                    class="-mr-2 inline-flex min-h-11 items-center gap-1.5 border-0 bg-transparent px-2 text-[13px] text-[rgba(255,253,246,.7)] sm:text-[12.5px] hover:text-[#FFFDF6] {{ $fokusHp }}" data-ke-atas>
                Ke atas
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6"/></svg>
            </button>
        </div>

        <div class="mt-[22px] flex items-center justify-between gap-3 border-t border-[rgba(242,235,220,.08)] pt-[18px] text-[11.5px] text-[rgba(242,235,220,.45)]" data-hak-cipta-hp>
            <span>© {{ now()->year }} Wisma Trans</span>
            <span class="font-display text-[10px] font-semibold uppercase tracking-[.24em] sm:text-[8.5px] text-[rgba(226,180,138,.6)]">{{ $taglineFooter }}</span>
        </div>
    </div>
</footer>

@guest
    @include('partials.auth-modal')
    @include('partials.google-one-tap')
@endguest

@auth
    <x-konfirmasi-keluar versi="tamu" />
@endauth
@include('partials.toasts', ['lapisan' => 'tamu'])
@stack('scripts')
@livewireScripts
</body>
</html>
