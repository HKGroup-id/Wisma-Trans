@props(['grafik'])
{{--
    Grafik pertumbuhan bersama (App\Services\Laporan\GrafikPertumbuhan, resources/js/grafik.js): judul, angka total periode
    dengan perubahan (%) terhadap periode sebelumnya yang sama panjang, legenda (≥ 2 seri), kanvas chart.js, tabel data, keterangan.
    wire:key mengikuti isi data supaya grafik dibuat ulang saat periode berganti di halaman Livewire.
--}}
@php
    use App\Services\Laporan\Format;

    $g = $grafik;
    $t = $g['total'];
    $u = Format::perubahan($t['nilai'], $t['sebelum']);
    $teks = Format::teksPerubahan($t['nilai'], $t['sebelum']);
    $id = 'grafik-'.$g['kunci'];
    $sidik = md5(json_encode([$g['label'], $g['seri'], $t]));
    $kosong = collect($g['seri'])->every(fn ($s) => collect($s['nilai'])->every(fn ($v) => (float) $v == 0.0));
@endphp
<section {{ $attributes->class('wt-card min-w-0 p-5 shadow-wt-xs') }} aria-labelledby="{{ $id }}-judul" data-grafik="{{ $g['kunci'] }}" wire:key="{{ $id }}-{{ $sidik }}">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 id="{{ $id }}-judul" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">{{ $g['judul'] }}</h2>
            @if ($g['tujuan'] ?? null)<div class="mt-0.5 text-[12px] text-ink-500" data-tujuan>{{ $g['tujuan'] }}</div>@endif
            <div class="mt-0.5 text-[12px] text-ink-500">Per {{ ['harian' => 'hari', 'mingguan' => 'minggu', 'bulanan' => 'bulan'][$g['granularitas']] }} · dibanding {{ $g['pembanding'] }}</div>
        </div>
        <div class="text-right">
            <div class="text-[11px] font-semibold uppercase tracking-widest text-ink-500">{{ $t['label'] }}</div>
            <div class="font-display text-[22px] font-extrabold leading-tight tabular-nums" data-total>{{ Format::tampil($t['nilai'], $t['format']) }}</div>
            @if ($t['catatan'] ?? null)<div class="text-[12px] text-ink-500" data-catatan-total>{{ $t['catatan'] }}</div>@endif
            @if ($teks)
                <div @class(['text-[12px] font-semibold', 'text-status-available' => $u['arah'] === 'naik', 'text-status-dirty' => $u['arah'] === 'turun', 'text-ink-500' => $u['arah'] === 'tetap'])
                     data-perubahan="{{ $u['arah'] }}" title="Periode sebelumnya {{ Format::tampil($t['sebelum'], $t['format']) }}">
                    <span class="sr-only">{{ $u['arah'] === 'naik' ? 'Naik' : ($u['arah'] === 'turun' ? 'Turun' : 'Tetap') }}</span>{{ $teks }}
                </div>
            @endif
        </div>
    </div>

    @if (count($g['seri']) > 1)
        <ul class="m-0 mt-3 flex list-none flex-wrap gap-x-4 gap-y-1 p-0 text-[12px] text-ink-500" data-legenda-grafik>
            @foreach ($g['seri'] as $s)
                <li class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $s['warna'] }}" aria-hidden="true"></span>{{ $s['nama'] }}</li>
            @endforeach
        </ul>
    @endif

    @if ($kosong)
        <p class="m-0 mt-3 flex h-24 items-center justify-center rounded border border-dashed border-cream-300 text-[12px] text-ink-500" data-grafik-kosong>Belum ada data pada periode ini.</p>
    @else
        <div class="relative mt-3 h-56" wire:ignore x-data="grafikPertumbuhan(@js(['jenis' => $g['jenis'], 'format' => $g['format'], 'label' => $g['label'], 'seri' => $g['seri']]))">
            <canvas x-ref="kanvas" role="img" aria-label="{{ $g['judul'] }}, {{ $t['label'] }} {{ Format::tampil($t['nilai'], $t['format']) }}"></canvas>
            <p x-show="gagal" x-cloak class="absolute inset-0 m-0 flex items-center justify-center text-[12px] text-ink-500">Grafik tidak dapat dimuat. Lihat tabel data.</p>
        </div>
    @endif

    <details class="mt-2 text-[12px]">
        <summary class="cursor-pointer text-ink-500">Tabel data</summary>
        <div class="mt-2 overflow-x-auto">
            <table class="w-full border-collapse" data-tabel-grafik>
                <thead><tr><th class="wt-th">Periode</th>@foreach ($g['seri'] as $s)<th class="wt-th text-right">{{ $s['nama'] }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($g['label'] as $i => $label)
                        <tr><td class="wt-td">{{ $label }}</td>@foreach ($g['seri'] as $s)<td class="wt-td text-right tabular-nums">{{ Format::tampil($s['nilai'][$i] ?? 0, $g['format']) }}</td>@endforeach</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
    <p class="mb-0 mt-2 text-[11px] text-ink-500" data-keterangan-grafik>{{ $g['keterangan'] }}</p>
</section>
