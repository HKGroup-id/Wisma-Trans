@php
    $desimal = fn ($n, $d = 6) => number_format((float) $n, $d, ',', '.');
    // Nilai perbandingan ditulis seperti di kuesioner: 3, 1/3, 5, 1/5
    $pecahan = function (float $n) {
        if (abs($n - round($n)) < 1e-9) {
            return (string) (int) round($n);
        }
        $balik = 1 / $n;

        return abs($balik - round($balik)) < 1e-9 ? '1/'.(int) round($balik) : number_format($n, 4, ',', '.');
    };
    $kode = $kriteria->pluck('code', 'id');
    $cr = $sesi ? (float) $sesi->consistency_ratio : null;
@endphp

<x-layouts.staf title="Bobot Kriteria">
<div>
    <div class="mb-4 flex items-start gap-3 rounded-xl border border-cream-300 bg-cream-100 px-4 py-3 text-[13px] text-ink-900">
        <x-tamu.ikon nama="info" ukuran="18" class="mt-px text-clay-500" />
        <span>Bobot dari penelitian terdahulu. Bobot dipakai untuk menghitung prioritas pembersihan (AHP–SAW) dan tidak diubah dari halaman ini.</span>
    </div>

    @include('staf.partials.tabel-kriteria')

    @if ($sesi && $hitung && $hitung['kriteria'])
        <div class="mt-6 grid gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
            <div class="wt-card rounded-2xl p-4">
                <h2 class="mb-3 mt-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">Matriks perbandingan berpasangan</h2>
                <div class="overflow-x-auto rounded-xl border border-cream-300">
                    <table class="w-full border-collapse text-[13px]">
                        <thead>
                            <tr>
                                <th class="wt-th"></th>
                                @foreach ($hitung['kriteria'] as $id)<th class="wt-th text-center">{{ $kode[$id] ?? $id }}</th>@endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($hitung['matriks'] as $i => $baris)
                                <tr>
                                    <th class="wt-td text-left font-semibold">{{ $kode[$hitung['kriteria'][$i]] ?? '' }}</th>
                                    @foreach ($baris as $j => $nilai)
                                        <td @class(['wt-td text-center tabular-nums', 'bg-cream-100 text-ink-500' => $i === $j, 'font-semibold text-ink-900' => $i !== $j])>{{ $pecahan($nilai) }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mb-0 mt-3 text-xs text-ink-500">Baris dibandingkan dengan kolom (skala Saaty 1–9). Bobot = rata-rata baris matriks yang dinormalisasi per kolom.</p>
            </div>

            <div class="wt-card rounded-2xl p-4">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 class="m-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">Uji konsistensi</h2>
                    <span @class(['wt-lencana', 'bg-[rgba(92,158,103,.16)] text-[#1F6B3A]' => $cr < 0.1, 'bg-[rgba(212,81,74,.12)] text-[#93271F]' => $cr >= 0.1]) data-kesimpulan-konsistensi>
                        {{ $cr < 0.1 ? '✓ Konsisten (CR < 0,1)' : 'Tidak konsisten (CR ≥ 0,1)' }}
                    </span>
                </div>
                <dl class="m-0 grid grid-cols-2 gap-2.5 text-[13px] md:grid-cols-4">
                    @foreach ([['λ MAKS', 'λ maks', $desimal($sesi->lambda_max)], ['CI', 'Consistency Index (CI)', $desimal($sesi->consistency_index)], ['RI', 'Random Index (RI)', $desimal($sesi->random_index, 2)], ['CR', 'Consistency Ratio (CR)', $desimal($sesi->consistency_ratio)]] as [$label, $nama, $nilai])
                        <div class="min-w-0 rounded-xl bg-cream-100 px-2.5 py-2" title="{{ $nama }}">
                            <dt class="text-[10.5px] font-semibold tracking-[.08em] text-ink-500 max-sm:text-[10.5px]"><abbr title="{{ $nama }}" class="no-underline">{{ $label }}</abbr></dt>
                            <dd class="m-0 mt-0.5 font-display text-[16px] font-bold tabular-nums max-sm:text-[16px] lg:text-[14.5px]">{{ $nilai }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mb-0 mt-3 text-xs text-ink-500" data-rumus-konsistensi>λ maks = Σ (jumlah kolom × bobot) · CI = (λ maks − n) / (n − 1) · CR = CI / RI</p>
            </div>
        </div>
        <p class="mb-0 mt-3 text-xs text-ink-500">
            Sumber: {{ $sesi->session_name ?: 'Bobot dari penelitian terdahulu' }}. Hitung ulang dari matriks:
            λ maks {{ $desimal($hitung['lambda_max']) }}, CR {{ $desimal($hitung['cr']) }}.
        </p>
    @elseif (! $sesi)
        <p class="mt-3 text-xs text-ink-500">Belum ada bobot AHP aktif di basis data.</p>
    @endif
</div>
</x-layouts.staf>
