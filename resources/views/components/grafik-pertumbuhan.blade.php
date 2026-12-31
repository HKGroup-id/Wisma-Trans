@props(['grafik'])
{{--
    Grafik pertumbuhan bersama (App\Services\Laporan\GrafikPertumbuhan, resources/js/grafik.js): judul + tujuan, angka total periode
    dengan lencana perubahan (%) terhadap periode sebelumnya yang sama panjang, legenda (≥ 2 seri; bertumpuk dengan porsi),
    kanvas chart.js (titik yang belum berjalan = null, diarsir), kaki kartu Tabel data + Cara menghitung.
    Kartu sempit (< 34rem, HP dan dua kolom di laptop): judul di atas, lalu total kiri dan lencana kanan. Kartu lebar: judul kiri,
    total dan lencana rata kanan atas (container query, mengikuti lebar kartu).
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
    $tumpuk = $g['jenis'] === 'tumpuk';
    // Porsi tiap seri terhadap jumlah semua seri (legenda batang bertumpuk), dibulatkan ke persen utuh
    $jumlahSeri = collect($g['seri'])->map(fn ($s) => (float) collect($s['nilai'])->filter(fn ($v) => $v !== null)->sum());
    $semua = $jumlahSeri->sum();
    // Garis satu seri: rata-rata titik yang sudah berjalan (sama dengan garis rata-rata di kanvas)
    $garisTunggal = $g['jenis'] === 'garis' && count($g['seri']) === 1;
    $berjalanNilai = $garisTunggal ? collect($g['seri'][0]['nilai'])->filter(fn ($v) => $v !== null) : collect();
    $adaBelumBerjalan = collect($g['seri'])->contains(fn ($s) => in_array(null, $s['nilai'], true));
    $warnaUbah = match ($u['arah']) {
        'naik' => 'bg-status-available/10 text-status-available',
        'turun' => 'bg-status-dirty/10 text-status-dirty',
        default => 'bg-cream-150 text-ink-500',
    };
@endphp
<section {{ $attributes->class('@container min-w-0 rounded-[20px] border border-cream-300 bg-cream-50 p-[18px] sm:p-5 lg:px-6 lg:py-[22px]') }} aria-labelledby="{{ $id }}-judul" data-grafik="{{ $g['kunci'] }}" wire:key="{{ $id }}-{{ $sidik }}">
    <div class="flex flex-col gap-3 @[34rem]:flex-row @[34rem]:items-start @[34rem]:justify-between @[34rem]:gap-5">
        <div class="min-w-0">
            <h2 id="{{ $id }}-judul" class="m-0 font-display text-[12.5px] font-bold uppercase leading-snug tracking-[.06em] text-ink-900 sm:text-[13px]">{{ $g['judul'] }}</h2>
            @if ($g['tujuan'] ?? null)<div class="mt-1 text-[12px] leading-snug text-ink-500" data-tujuan>{{ $g['tujuan'] }}</div>@endif
        </div>
        <div class="flex items-start justify-between gap-3 @[34rem]:flex-none @[34rem]:justify-end @[34rem]:gap-4">
            <div class="flex-none @[34rem]:text-right">
                <div class="font-display text-[20px] sm:text-[26px] font-extrabold leading-none tabular-nums text-ink-900" data-total>{{ Format::tampil($t['nilai'], $t['format']) }}</div>
                <div class="mt-1.5 text-[11.5px] leading-tight text-ink-500">{{ $t['label'] }}</div>
                @if ($t['catatan'] ?? null)<div class="mt-0.5 text-[11.5px] leading-tight text-ink-500" data-catatan-total>{{ $t['catatan'] }}</div>@endif
            </div>
            @if ($teks)
                <div class="flex min-w-0 flex-col items-end text-right">
                    <span class="inline-flex items-center whitespace-nowrap rounded-full px-2.5 py-1 text-[12px] font-semibold leading-none tabular-nums {{ $warnaUbah }}"
                          data-perubahan="{{ $u['arah'] }}" title="Periode sebelumnya {{ Format::tampil($t['sebelum'], $t['format']) }}">
                        <span class="sr-only">{{ $u['arah'] === 'naik' ? 'Naik' : ($u['arah'] === 'turun' ? 'Turun' : 'Tetap') }}</span>{{ $teks }}
                    </span>
                    <span class="mt-1.5 text-[11px] leading-tight text-ink-500">vs {{ Format::tampil($t['sebelum'], $t['format']) }} · {{ $g['pembanding'] }}</span>
                </div>
            @endif
        </div>
    </div>

    @if (count($g['seri']) > 1)
        <ul class="m-0 mt-4 flex list-none flex-wrap gap-x-4 gap-y-1.5 p-0 text-[12px] text-ink-500" data-legenda-grafik>
            @foreach ($g['seri'] as $i => $s)
                <li class="inline-flex items-center gap-1.5">
                    <span class="h-2 w-2 flex-none rounded-[3px]" style="background: {{ $s['warna'] }}" aria-hidden="true"></span>{{ $s['nama'] }}
                    @if ($tumpuk && $semua > 0)<span class="font-bold tabular-nums text-ink-900">{{ number_format(round($jumlahSeri[$i] / $semua * 100), 0, ',', '.') }}%</span>@endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($kosong)
        <p class="m-0 mt-3 flex h-24 items-center justify-center rounded border border-dashed border-cream-300 text-[12px] text-ink-500" data-grafik-kosong>Belum ada data pada periode ini.</p>
    @else
        <div class="relative mt-4 h-48 sm:h-56" wire:ignore x-data="grafikPertumbuhan(@js(['jenis' => $g['jenis'], 'format' => $g['format'], 'label' => $g['label'], 'seri' => $g['seri'], 'berjalan' => $g['berjalan'] ?? null, 'sebagian' => $g['sebagian'] ?? null]))">
            <canvas x-ref="kanvas" role="img" aria-label="{{ $g['judul'] }}, {{ $t['label'] }} {{ Format::tampil($t['nilai'], $t['format']) }}"></canvas>
            <p x-show="gagal" x-cloak class="absolute inset-0 m-0 flex items-center justify-center text-[12px] text-ink-500">Grafik tidak dapat dimuat. Lihat tabel data.</p>
        </div>
        @if ($garisTunggal && ($berjalanNilai->isNotEmpty() || $adaBelumBerjalan))
            <ul class="m-0 mt-2 flex list-none flex-wrap gap-x-4 gap-y-1 p-0 text-[11.5px] text-ink-500" data-legenda-garis>
                @if ($berjalanNilai->isNotEmpty())
                    <li class="inline-flex items-center gap-1.5"><span class="w-4 border-t border-dashed border-ink-500/55" aria-hidden="true"></span>Rata-rata {{ Format::tampil($berjalanNilai->avg(), $g['format']) }}</li>
                @endif
                @if ($adaBelumBerjalan)
                    <li class="inline-flex items-center gap-1.5"><span class="h-2.5 w-3.5 rounded-[3px] border border-cream-300 bg-[repeating-linear-gradient(135deg,var(--color-cream-300)_0_1px,transparent_1px_4px)]" aria-hidden="true"></span>Belum berjalan</li>
                @endif
            </ul>
        @endif
    @endif

    {{-- Kaki kartu: Tabel data (details) di kiri, Cara menghitung di kanan; keterangan terbuka sebagai panel kecil di bawahnya --}}
    <div class="mt-4 border-t border-cream-300 pt-1" x-data="{ cara: false }">
        <div class="relative">
            <details class="group text-[13px] sm:text-[12px]">
                <summary class="inline-flex min-h-9 cursor-pointer list-none items-center gap-1 font-semibold text-clay-600 pointer-coarse:min-h-11 [&::-webkit-details-marker]:hidden">
                    Tabel data<x-staf.ikon nama="panah" ukuran="14" class="transition-transform group-open:rotate-180 motion-reduce:transition-none" />
                </summary>
                <div class="mt-1 overflow-x-auto">
                    <table class="w-full border-collapse" data-tabel-grafik>
                        <thead><tr><th class="wt-th">Periode</th>@foreach ($g['seri'] as $s)<th class="wt-th text-right">{{ $s['nama'] }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($g['label'] as $i => $label)
                                <tr><td class="wt-td">{{ $label }}</td>@foreach ($g['seri'] as $s)<td class="wt-td text-right tabular-nums">{{ Format::tampil($s['nilai'][$i] ?? null, $g['format']) }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
            <button type="button" @click="cara = !cara" :aria-expanded="cara" aria-controls="{{ $id }}-cara"
                    class="absolute right-0 top-0 inline-flex min-h-9 items-center gap-1 border-0 bg-transparent p-0 text-[13px] text-ink-500 hover:text-ink-900 pointer-coarse:min-h-11 sm:text-[12px]">
                <x-tamu.ikon nama="info" ukuran="13" />Cara menghitung
            </button>
        </div>
        <p id="{{ $id }}-cara" x-show="cara" x-cloak class="m-0 mt-1.5 rounded-xl bg-cream-150 px-3 py-2.5 text-[11.5px] leading-relaxed text-ink-500" data-keterangan-grafik>{{ $g['keterangan'] }}</p>
    </div>
</section>
