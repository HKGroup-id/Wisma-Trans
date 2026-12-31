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
    @php
        // Dashboard Manager versi 4: butir belum beres diurutkan merah, kuning, abu (urutan asli dipertahankan di dalam
        // tingkat), lalu yang beres. Saringan chip, batas tampil (HP 5, lg 8 dalam dua kolom), "Tampilkan lainnya", dan
        // tombol beres dijalankan di peramban (Alpine) tanpa permintaan ke server; aturan berlaku per kelompok peran.
        $urutTingkat = ['merah' => 0, 'kuning' => 1, 'abu' => 2];
        $lembut = [
            'merah' => 'bg-[rgba(212,81,74,.10)] text-status-dirty',
            'kuning' => 'bg-[rgba(232,172,69,.14)] text-[#9A6B12]',
            'abu' => 'bg-cream-200 text-ink-500',
        ];
        $susun = [];
        $jumlah = ['semua' => 0, 'merah' => 0, 'kuning' => 0];
        foreach ($kelompok as $g) {
            $belum = array_values(array_filter($g['butir'], fn ($b) => ! $b['beres']));
            usort($belum, fn ($a, $b) => $urutTingkat[$a['tingkat']] <=> $urutTingkat[$b['tingkat']]);
            $sudah = array_values(array_filter($g['butir'], fn ($b) => $b['beres']));
            $n = ['semua' => 0, 'merah' => 0, 'kuning' => 0, 'abu' => 0];
            $nb = ['semua' => 0, 'merah' => 0, 'kuning' => 0, 'abu' => 0];
            $baris = [];
            foreach ($belum as $b) {
                $baris[] = $b + ['u' => ['t' => $b['tingkat'], 'beres' => false, 'i' => $n['semua']++, 'j' => $n[$b['tingkat']]++]];
            }
            foreach ($sudah as $b) {
                $baris[] = $b + ['u' => ['t' => $b['tingkat'], 'beres' => true, 'i' => $nb['semua']++, 'j' => $nb[$b['tingkat']]++]];
            }
            $hitung = ['n' => array_intersect_key($n, $jumlah), 'b' => array_intersect_key($nb, $jumlah)];
            $susun[] = $g + ['baris' => $baris, 'hitung' => $hitung];
            foreach ($jumlah as $f => $_) {
                $jumlah[$f] += $n[$f];
            }
        }
        $semuaHitung = array_column($susun, 'hitung');
        $sisaHp = array_sum(array_map(fn ($h) => max(0, $h['n']['semua'] - 5), $semuaHitung));
        $nBeres = $kemajuan['beres'];
        $lingkar = 2 * M_PI * 17;
        $chip = 'inline-flex h-8 items-center gap-1 whitespace-nowrap rounded-full border-0 px-[9px] text-[12.5px] sm:gap-1.5 sm:px-3 sm:text-[13px] font-semibold pointer-coarse:h-11';
        $tombolBawah = 'inline-flex h-10 min-w-0 items-center justify-center gap-1.5 whitespace-nowrap rounded-xl border-0 bg-cream-100 px-3 text-[13px] font-semibold hover:bg-cream-200 pointer-coarse:h-11';
    @endphp
<section class="wt-card rounded-[20px] p-[18px] lg:p-5" aria-labelledby="judul-daftar-kerja" data-daftar-kerja
         x-data="{
             saring: 'semua', lebih: false, beres: false, lg: false,
             batas() { return this.lg ? 8 : 5 },
             belumTampil(g) { const n = g.n[this.saring] ?? 0; return this.lebih ? n : Math.min(n, this.batas()) },
             jumlah(g) { return this.belumTampil(g) + (this.beres ? (g.b[this.saring] ?? 0) : 0) },
             pos(g, u) {
                 if (this.saring !== 'semua' && this.saring !== u.t) return -1;
                 const i = this.saring === 'semua' ? u.i : u.j;
                 if (! u.beres) return (this.lebih || i < this.batas()) ? i : -1;
                 return this.beres ? this.belumTampil(g) + i : -1;
             },
             lihat(g, u) { return this.pos(g, u) >= 0 },
             garis(g, u) { const p = this.pos(g, u); return p > 0 && ! (this.lg && p === Math.ceil(this.jumlah(g) / 2)) },
             baris(g) { return Math.max(1, Math.ceil(this.jumlah(g) / 2)) },
             sisa(daftar) { return daftar.reduce((s, g) => s + Math.max(0, (g.n[this.saring] ?? 0) - this.batas()), 0) },
         }"
         x-init="(() => { const m = window.matchMedia('(min-width: 1024px)'); lg = m.matches; m.addEventListener('change', (e) => { lg = e.matches; }); })()">
    {{-- Kepala: judul + ringkasan, chip saringan (lg di tengah), cincin kemajuan --}}
    <div class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-3 lg:grid-cols-[auto_minmax(0,1fr)_auto]">
        <div class="min-w-0">
            <h2 id="judul-daftar-kerja" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900">Daftar kerja hari ini</h2>
            @if ($kemajuan['total'])
                <p class="m-0 mt-1 text-[12.5px] tabular-nums text-ink-500" data-kemajuan><strong class="font-semibold text-ink-900">{{ $jumlah['semua'] }} perlu tindakan</strong> · {{ $nBeres }} beres</p>
            @endif
        </div>
        @if ($kemajuan['total'])
            <div class="relative h-[42px] w-[42px] flex-none lg:order-last" role="progressbar" aria-label="Kemajuan daftar kerja"
                 aria-valuemin="0" aria-valuemax="{{ $kemajuan['total'] }}" aria-valuenow="{{ $kemajuan['beres'] }}" aria-valuetext="{{ $kemajuan['beres'] }} dari {{ $kemajuan['total'] }} beres">
                <svg width="42" height="42" viewBox="0 0 42 42" class="-rotate-90" aria-hidden="true">
                    <circle cx="21" cy="21" r="17" fill="none" stroke="var(--color-cream-200)" stroke-width="4" />
                    <circle cx="21" cy="21" r="17" fill="none" stroke="var(--color-status-available)" stroke-width="4" stroke-linecap="round"
                            stroke-dasharray="{{ round($lingkar * $persen / 100, 2) }} {{ round($lingkar, 2) }}" class="transition-[stroke-dasharray] duration-500" />
                </svg>
                <span class="absolute inset-0 flex items-center justify-center text-[10.5px] font-extrabold tabular-nums text-ink-900">{{ $persen }}%</span>
            </div>
        @endif
        @if ($jumlah['semua'] > 0)
            <div class="col-span-2 flex flex-wrap gap-1.5 lg:col-span-1 lg:gap-2" role="group" aria-label="Saring daftar kerja" data-saring-kerja>
                @foreach (['semua' => ['Semua', null], 'merah' => ['Mendesak', 'bg-status-dirty'], 'kuning' => ['Hari ini', 'bg-status-maintenance']] as $f => [$label, $titik])
                    <button type="button" @click="saring = '{{ $f }}'" :aria-pressed="(saring === '{{ $f }}').toString()" aria-pressed="{{ $f === 'semua' ? 'true' : 'false' }}"
                            :class="saring === '{{ $f }}' ? 'bg-brown-800 text-cream-50' : 'bg-cream-100 text-ink-900 hover:bg-cream-200'"
                            @class([$chip, 'bg-brown-800 text-cream-50' => $f === 'semua', 'bg-cream-100 text-ink-900' => $f !== 'semua']) data-chip-saring="{{ $f }}">
                        @if ($titik)<span class="h-1.5 w-1.5 rounded-full {{ $titik }}" aria-hidden="true"></span>@endif
                        {{ $label }} <span class="tabular-nums">{{ $jumlah[$f] }}</span>
                    </button>
                @endforeach
            </div>
        @endif
    </div>

    @if (! $kelompok)
        <p class="mb-0 mt-4 text-sm text-ink-500">Tidak ada daftar kerja untuk peran Anda.</p>
    @elseif ($semuaBeres)
        <div class="mt-4 flex flex-col items-center gap-2 rounded-[14px] bg-[rgba(92,158,103,.08)] px-4 py-6 text-center" data-semua-beres>
            <span class="flex h-11 w-11 items-center justify-center rounded-full bg-[rgba(92,158,103,.16)] text-status-available"><x-tamu.ikon nama="centang" ukuran="22" /></span>
            <p class="m-0 font-display text-[15px] font-bold">Semua pekerjaan hari ini beres.</p>
            <p class="m-0 text-[12px] sm:text-[13px] text-ink-500">Daftar ini diperbarui otomatis bila ada pekerjaan baru.</p>
        </div>
    @endif

    @if ($jumlah['semua'] > 0)
        <p class="mb-0 mt-4 text-[12px] sm:text-[13px] text-ink-500" x-show="saring !== 'semua' && ({{ $jumlah['merah'] }} === 0 && saring === 'merah' || {{ $jumlah['kuning'] }} === 0 && saring === 'kuning')" x-cloak
           x-text="saring === 'merah' ? 'Tidak ada pekerjaan mendesak.' : 'Tidak ada pekerjaan yang harus selesai hari ini.'" data-saring-kosong></p>
    @endif

    @foreach ($susun as $g)
        @php $h = $g['hitung']; @endphp
        <div class="mt-3" wire:key="kk-{{ $g['peran'] }}" data-kelompok-kerja="{{ $g['peran'] }}"
             x-show="jumlah(@js($h)) > 0" @if (min($h['n']['semua'], 5) === 0) x-cloak @endif>
            @if ($banyakPeran)
                <h3 class="mb-0 mt-4 text-[11px] font-semibold uppercase tracking-[.1em] text-ink-500">{{ $g['label'] }}</h3>
            @endif
            <ul class="m-0 list-none p-0 lg:grid lg:grid-flow-col lg:grid-cols-2 lg:gap-x-8" :style="lg ? 'grid-template-rows: repeat(' + baris(@js($h)) + ', auto)' : ''">
                @foreach ($g['baris'] as $b)
                    @php $u = $b['u']; $tersembunyi = $u['beres'] || $u['i'] >= 5; @endphp
                    <li wire:key="kb-{{ $g['peran'] }}-{{ $b['kunci'] }}" data-butir="{{ $b['kunci'] }}" data-tingkat="{{ $b['beres'] ? 'beres' : $b['tingkat'] }}"
                        x-show="lihat(@js($h), @js($u))" :class="garis(@js($h), @js($u)) && 'border-t'" @if ($tersembunyi) x-cloak @endif
                        @class(['min-w-0 border-cream-200', 'opacity-60' => $b['beres']])>
                        <a href="{{ $b['url'] }}" class="-mx-2 flex min-h-[60px] items-center gap-3 rounded-xl px-2 py-3 text-ink-900 hover:bg-row-hover hover:text-ink-900 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-0 focus-visible:outline-clay-500">
                            <span @class(['flex h-[34px] w-[34px] flex-none items-center justify-center rounded-[10px]',
                                'bg-[rgba(92,158,103,.14)] text-status-available' => $b['beres'], $lembut[$b['tingkat']] => ! $b['beres']])>
                                @if ($b['beres'])
                                    <x-tamu.ikon nama="centang" ukuran="16" />
                                @elseif ($b['ikon'][0] === 'staf')
                                    <x-staf.ikon :nama="$b['ikon'][1]" ukuran="16" />
                                @else
                                    <x-tamu.ikon :nama="$b['ikon'][1]" ukuran="16" />
                                @endif
                            </span>
                            <span class="min-w-0 flex-1">
                                <span class="line-clamp-2 text-[14px] font-semibold leading-snug">{{ $b['judul'] }}</span>
                                <span class="mt-0.5 block truncate text-[12px] text-ink-500" title="{{ $b['beres'] ? 'Beres' : $b['ket'] }}">{{ $b['beres'] ? 'Beres' : $b['ket'] }}</span>
                            </span>
                            @unless ($b['beres'])
                                <span class="inline-flex h-6 min-w-6 flex-none items-center justify-center rounded-full px-2 text-[12px] font-bold tabular-nums {{ $lembut[$b['tingkat']] }}" data-angka>{{ $b['angka'] }}</span>
                            @endunless
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach

    @if ($kelompok && ($sisaHp > 0 || $nBeres > 0 || array_sum(array_map(fn ($h) => max(0, $h['n']['semua'] - 8), $semuaHitung)) > 0))
        <div class="mt-3 flex gap-2.5" data-tombol-kerja>
            <button type="button" @click="lebih = ! lebih" x-show="lebih || sisa(@js($semuaHitung)) > 0" @if ($sisaHp === 0) x-cloak @endif
                    :aria-expanded="lebih.toString()" aria-expanded="false" class="{{ $tombolBawah }} flex-1 text-clay-600" data-tampilkan-lainnya
                    x-text="lebih ? 'Ringkas' : 'Tampilkan ' + sisa(@js($semuaHitung)) + ' lainnya'">Tampilkan {{ $sisaHp }} lainnya</button>
            @if ($nBeres > 0)
                <button type="button" @click="beres = ! beres" :aria-pressed="beres.toString()" aria-pressed="false"
                        :class="beres && '!bg-[rgba(92,158,103,.14)]'" class="{{ $tombolBawah }} flex-none px-4 text-status-available lg:flex-1" data-tombol-beres>
                    <x-tamu.ikon nama="centang" ukuran="15" /> <span class="tabular-nums">{{ $nBeres }}</span> beres
                </button>
            @endif
        </div>
    @endif
</section>
@endif
</div>
