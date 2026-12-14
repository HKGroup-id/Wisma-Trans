@php
    // Penanda: merah = terlambat/lewat batas, kuning = harus hari ini, abu = informasi; beres = centang hijau, pudar
    $warna = [
        'merah' => ['garis' => 'bg-status-dirty', 'ikon' => 'bg-[rgba(212,81,74,.12)] text-status-dirty', 'angka' => 'text-status-dirty'],
        'kuning' => ['garis' => 'bg-status-maintenance', 'ikon' => 'bg-[rgba(232,172,69,.18)] text-[#9A6B12]', 'angka' => 'text-[#9A6B12]'],
        'abu' => ['garis' => 'bg-cream-400', 'ikon' => 'bg-cream-200 text-ink-500', 'angka' => 'text-ink-900'],
    ];
    $persen = $kemajuan['total'] ? (int) round($kemajuan['beres'] / $kemajuan['total'] * 100) : 100;
    $semuaBeres = $kemajuan['total'] > 0 && $kemajuan['beres'] === $kemajuan['total'];
    $banyakPeran = count($kelompok) > 1;
@endphp

<div>{{-- satu elemen akar untuk Livewire --}}
<x-staf.pantau :jalan="$pantauJalan" :teks="false" class="hidden" />
@if ($gaya === 'rapat' || $gaya === 'lainnya')
    @include('livewire.staf.dashboard.partials.kerja-rapat')
@elseif ($ringkas)
    @include('livewire.staf.dashboard.partials.kerja-ringkas')
@else
<section class="wt-card rounded-xl p-5" aria-labelledby="judul-daftar-kerja" data-daftar-kerja>
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <h2 id="judul-daftar-kerja" class="m-0 font-display text-sm font-bold uppercase tracking-[.08em]">Daftar kerja hari ini</h2>
        @if ($kemajuan['total'])
            <span class="text-[13px] tabular-nums text-ink-500" data-kemajuan>{{ $kemajuan['beres'] }} dari {{ $kemajuan['total'] }} beres</span>
        @endif
    </div>
    @if ($kemajuan['total'])
        <div class="mt-2.5 h-1.5 overflow-hidden rounded-full bg-cream-200" role="progressbar" aria-label="Kemajuan daftar kerja"
             aria-valuemin="0" aria-valuemax="{{ $kemajuan['total'] }}" aria-valuenow="{{ $kemajuan['beres'] }}">
            <div class="h-full rounded-full bg-status-available transition-[width] duration-500" style="width: {{ $persen }}%"></div>
        </div>
    @endif

    @if (! $kelompok)
        <p class="mb-0 mt-4 text-sm text-ink-500">Tidak ada daftar kerja untuk peran Anda.</p>
    @elseif ($semuaBeres)
        <div class="mt-5 flex flex-col items-center gap-2 rounded-lg bg-[rgba(92,158,103,.08)] px-4 py-6 text-center" data-semua-beres>
            <span class="flex h-11 w-11 items-center justify-center rounded-full bg-[rgba(92,158,103,.16)] text-status-available"><x-tamu.ikon nama="centang" ukuran="22" /></span>
            <p class="m-0 font-display text-[15px] font-bold">Semua pekerjaan hari ini beres.</p>
            <p class="m-0 text-[13px] text-ink-500">Daftar ini diperbarui otomatis bila ada pekerjaan baru.</p>
        </div>
    @endif

    @foreach ($kelompok as $g)
        <div @class(['mt-4' => ! $semuaBeres, 'mt-3' => $semuaBeres]) wire:key="kk-{{ $g['peran'] }}" data-kelompok-kerja="{{ $g['peran'] }}">
            @if ($banyakPeran)
                <h3 class="mb-1 mt-0 text-[11px] font-semibold uppercase tracking-[.1em] text-ink-500">{{ $g['label'] }}</h3>
            @endif
            <ul class="m-0 list-none divide-y divide-cream-300 p-0">
                @foreach ($g['butir'] as $b)
                    @php $w = $warna[$b['tingkat']]; @endphp
                    <li wire:key="kb-{{ $g['peran'] }}-{{ $b['kunci'] }}" data-butir="{{ $b['kunci'] }}" data-tingkat="{{ $b['beres'] ? 'beres' : $b['tingkat'] }}"
                        @class(['relative flex items-center gap-3 py-3 pl-3', 'opacity-60' => $b['beres']])>
                        <span @class(['absolute inset-y-2.5 left-0 w-[3px] rounded-full', $b['beres'] ? 'bg-status-available' : $w['garis']]) aria-hidden="true"></span>
                        <span @class(['flex h-9 w-9 flex-none items-center justify-center rounded-full',
                            'bg-[rgba(92,158,103,.14)] text-status-available' => $b['beres'], $w['ikon'] => ! $b['beres']])>
                            @if ($b['beres'])
                                <x-tamu.ikon nama="centang" ukuran="17" />
                            @elseif ($b['ikon'][0] === 'staf')
                                <x-staf.ikon :nama="$b['ikon'][1]" ukuran="17" />
                            @else
                                <x-tamu.ikon :nama="$b['ikon'][1]" ukuran="17" />
                            @endif
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-semibold leading-snug">{{ $b['judul'] }}</span>
                            <span class="mt-0.5 block truncate text-[12px] text-ink-500">{{ $b['beres'] ? 'Beres' : $b['ket'] }}</span>
                        </span>
                        @unless ($b['beres'])
                            <span @class(['font-display text-[22px] font-extrabold tabular-nums', $w['angka']]) data-angka>{{ $b['angka'] }}</span>
                            <a href="{{ $b['url'] }}" class="wt-btn-sm h-9 flex-none hover:no-underline">Buka</a>
                        @endunless
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</section>
@endif
</div>
