{{--
    Daftar kerja hari ini, tampilan ringkas Dashboard Admin. Peringatan sistem (merah lembut) di atas daftar, baris rapat
    (ikon bulat kecil, judul, status di kanan). Bila semua beres: satu kotak hijau ringkas, butir beres disembunyikan
    (pilihan "Tampilkan yang beres" disimpan di localStorage). Variabel dari kerja-hari-ini.blade.php.
--}}
@php
    // Tombol tindakan butir Admin; selain itu "Buka"
    $tindakan = ['foto-tipe' => 'Tambah foto', 'foto-aula' => 'Tambah foto', 'foto-menu' => 'Tambah foto', 'unit-pasang' => 'Isi tanggal',
        'tanpa-peran' => 'Atur peran', 'tipe-kosong' => 'Tambah kamar'];
    $hanyaAdmin = count($kelompok) === 1 && ($kelompok[0]['peran'] ?? null) === 'admin';
    // Cincin kemajuan HP (sama dengan kerja-hari-ini Manager)
    $lingkar = 2 * M_PI * 17;
@endphp
<section class="wt-card rounded-[20px] lg:rounded-xl" aria-labelledby="judul-daftar-kerja" data-daftar-kerja data-ringkas
         x-data="{ tampil: (() => { try { return localStorage.getItem('wt.dashboard.tampilBeres') === '1'; } catch { return false; } })(),
                   ubah() { this.tampil = !this.tampil; try { localStorage.setItem('wt.dashboard.tampilBeres', this.tampil ? '1' : '0'); } catch {} } }">
    {{-- HP (di bawah lg): kepala gaya Manager dengan cincin persen, tanpa garis bawah --}}
    <div class="flex items-center justify-between gap-3 px-4 pt-4 lg:hidden" data-kepala-kerja-hp>
        <div class="min-w-0">
            <h2 class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900">Daftar kerja hari ini</h2>
            @if ($kemajuan['total'])
                <p class="m-0 mt-1 text-[12.5px] tabular-nums text-ink-500" data-kemajuan-hp><strong class="font-semibold text-ink-900">{{ $kemajuan['beres'] }} dari {{ $kemajuan['total'] }} beres</strong>{{ $hanyaAdmin ? ' · data master' : '' }}</p>
            @endif
        </div>
        @if ($kemajuan['total'])
            <div class="relative h-[42px] w-[42px] flex-none" role="progressbar" aria-label="Kemajuan daftar kerja"
                 aria-valuemin="0" aria-valuemax="{{ $kemajuan['total'] }}" aria-valuenow="{{ $kemajuan['beres'] }}" aria-valuetext="{{ $kemajuan['beres'] }} dari {{ $kemajuan['total'] }} beres">
                <svg width="42" height="42" viewBox="0 0 42 42" class="-rotate-90" aria-hidden="true">
                    <circle cx="21" cy="21" r="17" fill="none" stroke="var(--color-cream-200)" stroke-width="4" />
                    <circle cx="21" cy="21" r="17" fill="none" stroke="var(--color-status-available)" stroke-width="4" stroke-linecap="round"
                            stroke-dasharray="{{ round($lingkar * $persen / 100, 2) }} {{ round($lingkar, 2) }}" class="transition-[stroke-dasharray] duration-500" />
                </svg>
                <span class="absolute inset-0 flex items-center justify-center text-[10.5px] font-extrabold tabular-nums text-ink-900">{{ $persen }}%</span>
            </div>
        @endif
    </div>
    <header class="hidden flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-cream-300 px-4 py-3 sm:px-5 lg:flex">
        <h2 id="judul-daftar-kerja" class="m-0 font-sans text-[15px] font-semibold normal-case tracking-normal text-ink-900">Daftar kerja hari ini</h2>
        @if ($kemajuan['total'])
            <span class="text-[12px] sm:text-[13px] tabular-nums text-ink-500" data-kemajuan>{{ $kemajuan['beres'] }} dari {{ $kemajuan['total'] }} beres</span>
        @endif
    </header>

    <div class="flex flex-col gap-3 p-4 max-lg:pt-3 lg:px-5">
        {{-- Peringatan sistem: judul tebal, perintah atau nama kunci dalam kode kecil --}}
        @foreach ($peringatan as $p)
            {{-- HP: baris berbatas garis atas-bawah dengan kotak ikon merah; lg: kotak merah lembut seperti sebelumnya --}}
            <div id="peringatan-{{ $p['id'] }}" class="scroll-mt-24 text-[13px] max-lg:flex max-lg:min-w-0 max-lg:items-center max-lg:gap-3 max-lg:border-y max-lg:border-cream-200 max-lg:py-3 max-lg:[[data-peringatan-sistem]+&]:-mt-3 max-lg:[[data-peringatan-sistem]+&]:border-t-0 lg:rounded-lg lg:border lg:border-[rgba(212,81,74,.35)] lg:bg-[rgba(212,81,74,.07)] lg:px-3.5 lg:py-3 lg:text-status-dirty" role="alert"
                 data-peringatan-sistem="{{ $p['id'] }}" @if ($p['id'] === 'penjadwal') data-penjadwal-mati @endif>
                <span class="flex h-[34px] w-[34px] flex-none items-center justify-center rounded-[10px] bg-[rgba(212,81,74,.10)] text-status-dirty lg:hidden" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5M12 16.5h.01"/></svg>
                </span>
                <span class="min-w-0 flex-1 lg:hidden">
                    <span class="line-clamp-2 block text-[14px] font-semibold leading-snug text-ink-900">{{ $p['judul'] }}</span>
                    @if ($p['kode'] || $p['ket'])
                        <span class="mt-0.5 block truncate text-[12px] text-ink-500">@if ($p['kode'])<code class="font-mono text-[12px] text-ink-900">{{ $p['kode'] }}</code>@endif{{ $p['kode'] && $p['ket'] ? ' · ' : '' }}{{ $p['ket'] }}</span>
                    @endif
                </span>
                <span class="max-lg:hidden">
                    <strong class="font-semibold">{{ $p['judul'] }}</strong>
                    @if ($p['kode'])
                        <code class="ml-1 whitespace-nowrap rounded bg-white/80 px-1.5 py-0.5 font-mono text-[12px] text-ink-900">{{ $p['kode'] }}</code>
                    @endif
                    @if ($p['ket'])<span class="mt-0.5 block text-[12px] text-ink-500">{{ $p['ket'] }}</span>@endif
                </span>
            </div>
        @endforeach

        @if (! $kelompok)
            <p class="m-0 text-sm text-ink-500">Tidak ada daftar kerja untuk peran Anda.</p>
        @else
            @if ($semuaBeres)
                {{-- HP: kotak krem dengan bulatan hijau, tombol tampilkan selebar kartu di bawahnya; lg: kotak hijau lembut seperti sebelumnya --}}
                <div class="flex items-center gap-3 rounded-[14px] bg-cream-100 p-3 lg:items-start lg:rounded-lg lg:bg-[rgba(92,158,103,.09)] lg:px-3.5 lg:py-3" data-semua-beres>
                    <span class="flex h-7 w-7 flex-none items-center justify-center rounded-full bg-status-available text-white lg:h-8 lg:w-8 lg:bg-[rgba(92,158,103,.18)] lg:text-status-available"><x-tamu.ikon nama="centang" ukuran="16" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-[13px] font-semibold lg:text-[14px]">{{ $hanyaAdmin ? 'Semua pekerjaan data master beres' : 'Semua pekerjaan hari ini beres' }}</span>
                        <span class="block text-[11.5px] text-ink-500 lg:hidden">Diperbarui otomatis bila ada yang baru</span>
                        <span class="block text-[12px] text-ink-500 max-lg:hidden">Daftar diperbarui otomatis bila ada pekerjaan baru</span>
                    </span>
                    <button type="button" @click="ubah()" class="flex-none border-0 bg-transparent p-0 text-[12px] font-semibold text-clay-600 hover:underline max-lg:hidden pointer-coarse:min-h-11 pointer-coarse:py-2"
                            x-text="tampil ? 'Sembunyikan yang beres' : 'Tampilkan yang beres'" data-tampil-beres>Tampilkan yang beres</button>
                </div>
                <button type="button" @click="ubah()" class="flex h-10 w-full items-center justify-center gap-1.5 rounded-xl border-0 bg-cream-100 text-[13px] font-semibold text-status-available hover:bg-cream-200 lg:hidden"
                        data-tampil-beres-hp>
                    <x-tamu.ikon nama="centang" ukuran="14" />
                    <span x-text="tampil ? 'Sembunyikan yang beres' : @js('Tampilkan '.$kemajuan['beres'].' yang beres')">Tampilkan {{ $kemajuan['beres'] }} yang beres</span>
                </button>
            @endif
            @if ($kemajuan['total'])
                <div class="h-1 overflow-hidden rounded-full bg-cream-200 max-lg:hidden" role="progressbar" aria-label="Kemajuan daftar kerja"
                     aria-valuemin="0" aria-valuemax="{{ $kemajuan['total'] }}" aria-valuenow="{{ $kemajuan['beres'] }}">
                    <div class="h-full rounded-full bg-status-available transition-[width] duration-500" style="width: {{ $persen }}%"></div>
                </div>
            @endif

            @foreach ($kelompok as $g)
                <div wire:key="kk-{{ $g['peran'] }}" data-kelompok-kerja="{{ $g['peran'] }}" @if ($semuaBeres) x-show="tampil" x-cloak @endif>
                    @if ($banyakPeran)
                        <h3 class="mb-1 mt-0 text-[12px] font-semibold text-ink-500">{{ $g['label'] }}</h3>
                    @endif
                    <ul class="m-0 list-none divide-y divide-cream-200 p-0">
                        @foreach ($g['butir'] as $b)
                            @php $w = $warna[$b['tingkat']]; @endphp
                            <li wire:key="kb-{{ $g['peran'] }}-{{ $b['kunci'] }}" data-butir="{{ $b['kunci'] }}" data-tingkat="{{ $b['beres'] ? 'beres' : $b['tingkat'] }}"
                                class="flex min-w-0 items-center gap-2.5 py-2">
                                <span @class(['flex h-7 w-7 flex-none items-center justify-center rounded-full',
                                    'bg-[rgba(92,158,103,.12)] text-status-available' => $b['beres'], $w['ikon'] => ! $b['beres']])>
                                    @if ($b['beres'])
                                        <x-tamu.ikon nama="centang" ukuran="14" />
                                    @elseif ($b['ikon'][0] === 'staf')
                                        <x-staf.ikon :nama="$b['ikon'][1]" ukuran="14" />
                                    @else
                                        <x-tamu.ikon :nama="$b['ikon'][1]" ukuran="14" />
                                    @endif
                                </span>
                                <span @class(['min-w-0 flex-1 truncate text-[13px]', 'text-ink-500' => $b['beres'], 'font-semibold text-ink-900' => ! $b['beres']]) title="{{ $b['ket'] }}">{{ $b['judul'] }}</span>
                                @if ($b['beres'])
                                    <span class="flex-none text-[12px] text-ink-500">Beres</span>
                                @else
                                    <span @class(['flex-none font-display text-[15px] font-extrabold tabular-nums', $w['angka']]) data-angka>{{ $b['angka'] }}</span>
                                    <a href="{{ $b['url'] }}" class="wt-btn-sm h-8 flex-none whitespace-nowrap hover:no-underline pointer-coarse:h-10">{{ $tindakan[$b['kunci']] ?? 'Buka' }}</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        @endif
    </div>
</section>
