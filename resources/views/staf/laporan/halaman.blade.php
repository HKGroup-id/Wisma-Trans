@php
    use App\Services\Laporan\Format;

    $judulHalaman = \Illuminate\Support\Str::ucfirst($jenis);
    $q = $p->query();
@endphp

<x-layouts.staf :title="$judulHalaman">
<div class="flex flex-col gap-5">
    {{-- Penyaring periode (GET, sehingga grafik dan tautan CSV/PDF memakai periode yang sama) --}}
    <x-pilih-periode :periode="$p" :aksi="route('staf.laporan.'.$jenis)">
        <div class="ml-auto flex gap-2">
            <a href="{{ route('staf.laporan.'.$jenis, [...$q, 'format' => 'pdf']) }}" target="_blank" rel="noopener" class="wt-btn-sm h-10 hover:no-underline" data-unduh-pdf>Cetak/PDF</a>
            <a href="{{ route('staf.laporan.'.$jenis, [...$q, 'format' => 'csv']) }}" class="wt-btn-sm h-10 hover:no-underline">CSV</a>
        </div>
    </x-pilih-periode>

    {{-- Ringkasan dengan pembanding --}}
    {{-- 4 kartu per tab: satu baris di desktop, 2 kolom di HP. Tujuan kartu lewat ikon (i): title/aria-label, ketuk untuk keterangan kecil. --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        @foreach ($d['ringkasan'] as $k)
            @php $u = Format::perubahan($k['nilai'], $k['sebelum']); $teks = Format::teksPerubahan($k['nilai'], $k['sebelum']); @endphp
            <div class="wt-card relative min-w-0 px-4 py-4 shadow-wt-xs sm:px-5" data-kartu="{{ $k['label'] }}" x-data="{ info: false }" @click.outside="info = false">
                <div class="flex items-start gap-1.5">
                    <div class="min-w-0 text-[10px] font-semibold uppercase tracking-widest text-ink-500 sm:text-[11px]">{{ $k['label'] }}</div>
                    @if ($k['tujuan'] ?? null)
                        <button type="button" @click="info = !info" :aria-expanded="info" title="{{ $k['tujuan'] }}" aria-label="{{ $k['tujuan'] }}"
                                class="-m-1 flex flex-none border-0 bg-transparent p-1 pointer-coarse:-m-[15.5px] pointer-coarse:h-11 pointer-coarse:w-11 pointer-coarse:items-center pointer-coarse:justify-center pointer-coarse:p-0 text-ink-500 hover:text-clay-600" data-info-kartu>
                            <x-tamu.ikon nama="info" ukuran="13" />
                        </button>
                    @endif
                </div>
                @if ($k['tujuan'] ?? null)
                    <div x-show="info" x-cloak class="absolute inset-x-3 top-9 z-10 rounded-md bg-brown-900 px-3 py-2 text-[12px] leading-snug text-cream-50 shadow-wt-md" role="note" data-keterangan-kartu>{{ $k['tujuan'] }}</div>
                @endif
                <div class="mt-1.5 break-words font-display text-[18px] font-extrabold leading-none tabular-nums sm:text-[22px]">{{ Format::tampil($k['nilai'], $k['format']) }}</div>
                <div class="mt-2 flex flex-wrap items-baseline gap-x-2 text-[12px]">
                    @if ($teks)
                        <span @class(['font-semibold', 'text-status-available' => $u['arah'] === 'naik', 'text-status-dirty' => $u['arah'] === 'turun', 'text-ink-500' => $u['arah'] === 'tetap'])
                              title="Sebelumnya {{ Format::tampil($k['sebelum'], $k['format']) }}">{{ $teks }}</span>
                    @endif
                    @if ($k['ket'])<span class="text-ink-500">{{ $k['ket'] }}</span>@endif
                </div>
            </div>
        @endforeach
    </div>

    {{-- Grafik pertumbuhan (chart.js, komponen bersama) --}}
    @if ($pertumbuhan)
        {{-- lg ke atas: dua grafik berdampingan (celah 18px), satu grafik selebar halaman; HP satu kolom --}}
        <div @class(['grid gap-[18px]', 'lg:grid-cols-2' => count($pertumbuhan) > 1]) data-grafik-pertumbuhan>
            @foreach ($pertumbuhan as $g)
                <x-grafik-pertumbuhan :grafik="$g" />
            @endforeach
        </div>
    @endif

    {{-- Grafik batang CSS (bertumpuk per seri): di web hanya grafik bertanda 'web' (Beban housekeeping per staf); sisanya untuk PDF --}}
    @foreach (array_filter($d['grafik'], fn ($g) => $g['web'] ?? false) as $g)
        @php
            $jumlahLabel = count($g['label']);
            $totalPer = collect(range(0, $jumlahLabel - 1))->map(fn ($i) => collect($g['seri'])->sum(fn ($s) => max(0, (float) ($s['nilai'][$i] ?? 0))));
            $maks = max((float) ($g['maks'] ?? 0), (float) $totalPer->max(), 1);
        @endphp
        <section class="wt-card p-5 shadow-wt-xs" aria-label="{{ $g['judul'] }}" data-grafik-batang="{{ $g['judul'] }}">
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <div class="min-w-0">
                    <h2 class="m-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">{{ $g['judul'] }}</h2>
                    @if ($g['tujuan'] ?? null)<div class="mt-0.5 text-[12px] text-ink-500" data-tujuan>{{ $g['tujuan'] }}</div>@endif
                </div>
                @if (count($g['seri']) > 1)
                    <div class="flex flex-wrap gap-3 text-[12px] text-ink-500">
                        @foreach ($g['seri'] as $s)<span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $s['warna'] }}"></span>{{ $s['nama'] }}</span>@endforeach
                    </div>
                @endif
            </div>
            <div class="overflow-x-auto">
                <div class="flex h-48 items-end gap-1 border-b border-cream-300" style="min-width: {{ max(320, $jumlahLabel * 26) }}px">
                    @foreach ($g['label'] as $i => $label)
                        <div class="flex h-full min-w-0 flex-1 flex-col justify-end" title="{{ $label }}: {{ collect($g['seri'])->map(fn ($s) => $s['nama'].' '.Format::tampil($s['nilai'][$i] ?? 0, $g['format']))->join(', ') }}">
                            @foreach (array_reverse($g['seri']) as $s)
                                @php $v = max(0, (float) ($s['nilai'][$i] ?? 0)); @endphp
                                @if ($v > 0)<div style="height: {{ round($v / $maks * 100, 2) }}%; background: {{ $s['warna'] }}" class="w-full first:rounded-t-sm"></div>@endif
                            @endforeach
                        </div>
                    @endforeach
                </div>
                <div class="flex gap-1 pt-1" style="min-width: {{ max(320, $jumlahLabel * 26) }}px">
                    @foreach ($g['label'] as $i => $label)
                        <div class="min-w-0 flex-1 truncate text-center text-[11px] text-ink-500 sm:text-[10px]">{{ $jumlahLabel > 16 && $i % 2 ? '' : $label }}</div>
                    @endforeach
                </div>
            </div>
            @if ($g['keterangan'] ?? null)<p class="mb-0 mt-2 text-[12px] text-ink-500" data-keterangan-grafik>{{ $g['keterangan'] }}</p>@endif
        </section>
    @endforeach

    {{-- Tabel --}}
    <div class="grid gap-5 xl:grid-cols-2">
        @foreach ($d['tabel'] as $t)
            <section @class(['wt-card overflow-hidden shadow-wt-xs', 'xl:col-span-2' => count($t['kolom']) > 4]) aria-label="{{ $t['judul'] }}">
                <div class="border-b border-cream-300 px-5 py-3">
                    <h2 class="m-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">{{ $t['judul'] }}</h2>
                    @if ($t['tujuan'] ?? null)<div class="mt-0.5 text-[12px] text-ink-500" data-tujuan>{{ $t['tujuan'] }}</div>@endif
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-[13px]">
                        <thead><tr>@foreach ($t['kolom'] as [$label, $format])<th @class(['wt-th', 'text-right' => $format !== 'teks'])>{{ $label }}</th>@endforeach</tr></thead>
                        <tbody>
                            @forelse ($t['baris'] as $baris)
                                <tr>@foreach ($baris as $i => $v)<td @class(['wt-td', 'text-right tabular-nums' => ($t['kolom'][$i][1] ?? 'teks') !== 'teks'])>{{ Format::tampil($v, $t['kolom'][$i][1] ?? 'teks') }}</td>@endforeach</tr>
                            @empty
                                <tr><td colspan="{{ count($t['kolom']) }}" class="wt-td py-6 text-center text-ink-500">Belum ada data pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                        @isset($t['total'])
                            <tfoot><tr class="bg-cream-100 font-semibold">@foreach ($t['total'] as $i => $v)<td @class(['wt-td', 'text-right tabular-nums' => ($t['kolom'][$i][1] ?? 'teks') !== 'teks'])>{{ Format::tampil($v, $t['kolom'][$i][1] ?? 'teks') }}</td>@endforeach</tr></tfoot>
                        @endisset
                    </table>
                </div>
                @if (! empty($t['catatan']))
                    <p class="m-0 border-t border-cream-300 px-5 py-2.5 text-[12px] text-ink-500" data-catatan-tabel>{{ $t['catatan'] }}</p>
                @endif
            </section>
        @endforeach
    </div>

    @if ($d['catatan'])
        <ul class="m-0 flex list-none flex-col gap-1 p-0 text-[12px] text-ink-500" data-catatan>
            @foreach ($d['catatan'] as $c)<li>· {{ $c }}</li>@endforeach
        </ul>
    @endif
</div>
</x-layouts.staf>
