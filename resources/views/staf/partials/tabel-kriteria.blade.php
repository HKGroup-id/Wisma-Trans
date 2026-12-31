{{-- Tabel kriteria Smart Cleaning dan bobot AHP-nya; dipakai halaman Kriteria (Admin) dan Bobot Kriteria (Manager). Laptop: tabel; HP: satu kartu per kriteria --}}
@php
    $desimalKriteria = fn ($n, $d = 6) => number_format((float) $n, $d, ',', '.');
    $persenKriteria = fn ($n) => number_format((float) $n * 100, 1, ',', '.').'%';
    $sifatKriteria = [
        'cost' => 'bg-[rgba(212,81,74,.12)] text-[#93271F]',
        'benefit' => 'bg-[rgba(92,158,103,.16)] text-[#1F6B3A]',
    ];
    $totalBobot = collect($kriteria)->sum(fn ($k) => (float) ($bobot[$k->id] ?? 0));
    $kotakKode = 'inline-flex h-[26px] w-[34px] flex-none items-center justify-center rounded-md bg-brown-800 font-display text-[12px] font-extrabold tracking-[.02em] text-cream-50 max-sm:text-[12px]';
@endphp
    {{-- HP (< md) --}}
    <div class="flex flex-col gap-2.5 md:hidden" data-kriteria-hp>
        @forelse ($kriteria as $k)
            @php
                $b = $bobot[$k->id] ?? null;
                $sifat = $sifatKriteria[$k->attribute_type] ?? 'wt-lencana-netral';
            @endphp
            <div class="wt-card rounded-2xl px-3.5 py-3">
                <div class="flex items-center gap-2.5">
                    <span class="{{ $kotakKode }}">{{ $k->code }}</span>
                    <span class="min-w-0 flex-1 text-[13.5px] font-bold leading-snug text-ink-900 max-sm:text-[13.5px]">{{ $k->name }}</span>
                    <span class="wt-lencana flex-none {{ $sifat }}">{{ \App\Models\CleaningCriterion::TYPES[$k->attribute_type] ?? $k->attribute_type }}</span>
                </div>
                @if ($b !== null)
                    <div class="mt-2.5 flex items-baseline justify-between gap-3 tabular-nums">
                        <span class="font-display text-[18px] font-extrabold text-ink-900 max-sm:text-[18px]">{{ $desimalKriteria($b) }}</span>
                        <span class="text-[13px] font-bold text-clay-600 max-sm:text-[13px]">{{ $persenKriteria($b) }}</span>
                    </div>
                    <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-cream-200" aria-hidden="true">
                        <div class="h-full rounded-full bg-clay-500" style="width: {{ round((float) $b * 100, 2) }}%"></div>
                    </div>
                @else
                    <div class="mt-2 text-[13px] text-ink-500">Bobot: —</div>
                @endif
                <p class="mb-0 mt-2 text-[12px] leading-relaxed text-ink-500 max-sm:text-[12px]">{{ $k->description ?: '—' }}</p>
            </div>
        @empty
            <div class="wt-card rounded-2xl px-4 py-10 text-center text-[13px] text-ink-500">Data kriteria belum ada di basis data.</div>
        @endforelse
        @if (collect($kriteria)->isNotEmpty() && $totalBobot > 0)
            <div class="flex items-baseline justify-between gap-3 rounded-xl bg-cream-200 px-3.5 py-2.5 tabular-nums">
                <span class="text-[13px] font-bold text-ink-900 max-sm:text-[13px]">Total bobot</span>
                <span class="text-[13px] font-bold text-ink-900 max-sm:text-[13px]">{{ $desimalKriteria($totalBobot) }} <span class="font-semibold text-ink-500">· {{ $persenKriteria($totalBobot) }}</span></span>
            </div>
        @endif
    </div>

    {{-- Laptop (md+) --}}
    <div class="wt-card @container overflow-x-auto rounded-xl max-md:hidden">
        <table class="w-full min-w-[720px] table-fixed border-collapse">
            <colgroup>
                <col class="w-[76px]">
                <col class="w-[26%]">
                <col class="w-[120px]">
                <col class="w-[220px]">
                <col>
            </colgroup>
            <thead>
                <tr>
                    <th class="wt-th">Kode</th>
                    <th class="wt-th">Kriteria</th>
                    <th class="wt-th">Sifat</th>
                    <th class="wt-th text-right">Bobot AHP</th>
                    <th class="wt-th">Cara mengukur</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($kriteria as $k)
                    @php
                        $b = $bobot[$k->id] ?? null;
                        $sifat = $sifatKriteria[$k->attribute_type] ?? 'wt-lencana-netral';
                    @endphp
                    <tr class="align-top hover:bg-row-hover">
                        <td class="wt-td">
                            <span class="{{ $kotakKode }}">{{ $k->code }}</span>
                        </td>
                        <td class="wt-td pt-[14px] font-semibold text-ink-900">{{ $k->name }}</td>
                        <td class="wt-td pt-[13px]">
                            <span class="wt-lencana {{ $sifat }}">{{ \App\Models\CleaningCriterion::TYPES[$k->attribute_type] ?? $k->attribute_type }}</span>
                        </td>
                        <td class="wt-td">
                            @if ($b !== null)
                                <div class="flex items-baseline justify-end gap-3 tabular-nums">
                                    <span class="font-semibold">{{ $desimalKriteria($b) }}</span>
                                    <span class="w-12 text-right text-xs font-semibold text-clay-600">{{ $persenKriteria($b) }}</span>
                                </div>
                                {{-- Porsi bobot terhadap total (1,0) --}}
                                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-cream-200" aria-hidden="true">
                                    <div class="h-full rounded-full bg-clay-500" style="width: {{ round((float) $b * 100, 2) }}%"></div>
                                </div>
                            @else
                                <span class="text-ink-500">—</span>
                            @endif
                        </td>
                        <td class="wt-td pt-[14px] leading-relaxed text-ink-500">{{ $k->description ?: '—' }}</td>
                    </tr>
                @empty
                    <x-staf.baris-kosong kolom="5" jarak="py-10">Data kriteria belum ada di basis data.</x-staf.baris-kosong>
                @endforelse
            </tbody>
            @if (collect($kriteria)->isNotEmpty() && $totalBobot > 0)
                <tfoot>
                    <tr class="bg-cream-100">
                        <td class="wt-td bg-cream-100"></td>
                        <td class="wt-td bg-cream-100 font-semibold" colspan="2">Total bobot</td>
                        <td class="wt-td bg-cream-100">
                            <div class="flex items-baseline justify-end gap-3 font-semibold tabular-nums">
                                <span>{{ $desimalKriteria($totalBobot) }}</span>
                                <span class="w-12 text-right text-xs text-ink-500">{{ $persenKriteria($totalBobot) }}</span>
                            </div>
                        </td>
                        <td class="wt-td bg-cream-100"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
