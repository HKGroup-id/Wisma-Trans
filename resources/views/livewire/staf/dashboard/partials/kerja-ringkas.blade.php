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
@endphp
<section class="wt-card rounded-xl" aria-labelledby="judul-daftar-kerja" data-daftar-kerja data-ringkas
         x-data="{ tampil: (() => { try { return localStorage.getItem('wt.dashboard.tampilBeres') === '1'; } catch { return false; } })(),
                   ubah() { this.tampil = !this.tampil; try { localStorage.setItem('wt.dashboard.tampilBeres', this.tampil ? '1' : '0'); } catch {} } }">
    <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-cream-300 px-4 py-3 sm:px-5">
        <h2 id="judul-daftar-kerja" class="m-0 font-sans text-[15px] font-semibold normal-case tracking-normal text-ink-900">Daftar kerja hari ini</h2>
        @if ($kemajuan['total'])
            <span class="text-[12px] sm:text-[13px] tabular-nums text-ink-500" data-kemajuan>{{ $kemajuan['beres'] }} dari {{ $kemajuan['total'] }} beres</span>
        @endif
    </header>

    <div class="flex flex-col gap-3 p-4 sm:px-5">
        {{-- Peringatan sistem: judul tebal, perintah atau nama kunci dalam kode kecil --}}
        @foreach ($peringatan as $p)
            <div id="peringatan-{{ $p['id'] }}" class="scroll-mt-24 rounded-lg border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.07)] px-3.5 py-3 text-[13px] text-status-dirty" role="alert"
                 data-peringatan-sistem="{{ $p['id'] }}" @if ($p['id'] === 'penjadwal') data-penjadwal-mati @endif>
                <strong class="font-semibold">{{ $p['judul'] }}</strong>
                @if ($p['kode'])
                    <code class="ml-1 whitespace-nowrap rounded bg-white/80 px-1.5 py-0.5 font-mono text-[12px] text-ink-900">{{ $p['kode'] }}</code>
                @endif
                @if ($p['ket'])<span class="mt-0.5 block text-[12px] text-ink-500">{{ $p['ket'] }}</span>@endif
            </div>
        @endforeach

        @if (! $kelompok)
            <p class="m-0 text-sm text-ink-500">Tidak ada daftar kerja untuk peran Anda.</p>
        @else
            @if ($semuaBeres)
                <div class="flex items-start gap-3 rounded-lg bg-[rgba(92,158,103,.09)] px-3.5 py-3" data-semua-beres>
                    <span class="flex h-8 w-8 flex-none items-center justify-center rounded-full bg-[rgba(92,158,103,.18)] text-status-available"><x-tamu.ikon nama="centang" ukuran="16" /></span>
                    <span class="min-w-0 flex-1">
                        <span class="block text-[14px] font-semibold">{{ $hanyaAdmin ? 'Semua pekerjaan data master beres' : 'Semua pekerjaan hari ini beres' }}</span>
                        <span class="block text-[12px] text-ink-500">Daftar diperbarui otomatis bila ada pekerjaan baru</span>
                    </span>
                    <button type="button" @click="ubah()" class="flex-none border-0 bg-transparent p-0 text-[12px] font-semibold text-clay-600 hover:underline pointer-coarse:min-h-11 pointer-coarse:py-2"
                            x-text="tampil ? 'Sembunyikan yang beres' : 'Tampilkan yang beres'" data-tampil-beres>Tampilkan yang beres</button>
                </div>
            @endif
            @if ($kemajuan['total'])
                <div class="h-1 overflow-hidden rounded-full bg-cream-200" role="progressbar" aria-label="Kemajuan daftar kerja"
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
