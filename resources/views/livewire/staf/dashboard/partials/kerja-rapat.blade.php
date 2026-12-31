{{--
    Daftar kerja Dashboard per peran (gaya rapat): satu baris per butir, yang mendesak (merah) di atas, butir beres
    disembunyikan dengan "n beres disembunyikan · Tampilkan". Gaya lainnya: kartu kecil "Lainnya hari ini" berisi
    butir yang belum beres selain $kecuali. Variabel dari kerja-hari-ini.blade.php.
--}}
@php
    $urutTingkat = ['merah' => 0, 'kuning' => 1, 'abu' => 2];
    $semua = collect($kelompok)->flatMap(fn ($g) => collect($g['butir'])->map(fn ($b) => $b + ['peran' => $g['peran']]))
        ->reject(fn ($b) => in_array($b['kunci'], $kecuali, true))
        ->sortBy(fn ($b) => [$b['beres'] ? 1 : 0, $urutTingkat[$b['tingkat']] ?? 3])->values();
    $aktif = $semua->where('beres', false)->values();
    $beres = $semua->where('beres', true)->values();
    $judulKartu = 'm-0 font-sans text-[15px] font-semibold normal-case tracking-normal text-ink-900';
@endphp
@if ($gaya === 'lainnya')
    @if ($aktif->isNotEmpty() || $kosong !== null)
        <section class="wt-card rounded-xl" aria-labelledby="judul-lainnya" data-lainnya-hari-ini>
            <h2 id="judul-lainnya" class="{{ $judulKartu }} border-b border-cream-300 px-4 py-3">Lainnya hari ini</h2>
            @if ($aktif->isEmpty())
                <p class="m-0 px-4 py-3 text-[12px] sm:text-[13px] text-ink-500">{{ $kosong }}</p>
            @else
                <ul class="m-0 list-none divide-y divide-cream-200 px-4 py-0.5">
                    @foreach ($aktif as $b)
                        @include('livewire.staf.dashboard.partials.butir-rapat', ['kunciPeran' => $b['peran']])
                    @endforeach
                </ul>
            @endif
        </section>
    @endif
@else
    <section class="wt-card rounded-xl" aria-labelledby="judul-daftar-kerja" data-daftar-kerja data-rapat x-data="{ tampil: false }">
        <header class="border-b border-cream-300 px-4 py-3 sm:px-5">
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <h2 id="judul-daftar-kerja" class="{{ $judulKartu }}">Daftar kerja hari ini</h2>
                @if ($semua->isNotEmpty())
                    <span class="text-[12px] sm:text-[13px] tabular-nums text-ink-500" data-kemajuan>{{ $beres->count() }} dari {{ $semua->count() }} beres</span>
                @endif
            </div>
            @if ($semua->isNotEmpty())
                <div class="mt-2.5 h-1 overflow-hidden rounded-full bg-cream-200" role="progressbar" aria-label="Kemajuan daftar kerja"
                     aria-valuemin="0" aria-valuemax="{{ $semua->count() }}" aria-valuenow="{{ $beres->count() }}">
                    <div class="h-full rounded-full bg-status-available transition-[width] duration-500" style="width: {{ (int) round($beres->count() / $semua->count() * 100) }}%"></div>
                </div>
            @endif
        </header>
        <div class="px-4 py-1 sm:px-5">
            @if ($semua->isEmpty())
                <p class="m-0 py-3 text-sm text-ink-500">Tidak ada daftar kerja untuk peran Anda.</p>
            @elseif ($aktif->isEmpty())
                <div class="my-2.5 flex items-center gap-2.5 rounded-lg bg-[rgba(92,158,103,.09)] px-3 py-2.5 text-[13px] font-semibold text-ink-900" data-semua-beres>
                    <span class="flex h-6 w-6 flex-none items-center justify-center rounded-full bg-[rgba(92,158,103,.18)] text-status-available"><x-tamu.ikon nama="centang" ukuran="13" /></span>
                    Semua pekerjaan hari ini beres
                </div>
            @endif
            {{-- Pengguna multi-peran: dikelompokkan per peran (urutan yang sama di dalam tiap kelompok) --}}
            @foreach ($semua->groupBy('peran') as $kodePeran => $isi)
                <div wire:key="kr-{{ $kodePeran }}" data-kelompok-kerja="{{ $kodePeran }}">
                    @if ($banyakPeran)
                        <h3 class="mb-0 mt-2.5 font-sans text-[12px] font-semibold normal-case tracking-normal text-ink-500">{{ \App\Services\Dashboard\DaftarKerja::PERAN[$kodePeran] ?? $kodePeran }}</h3>
                    @endif
                    <ul class="m-0 list-none divide-y divide-cream-200 p-0">
                        @foreach ($isi->where('beres', false) as $b)
                            @include('livewire.staf.dashboard.partials.butir-rapat', ['kunciPeran' => $kodePeran])
                        @endforeach
                        @foreach ($isi->where('beres', true) as $b)
                            <template x-if="tampil">
                                @include('livewire.staf.dashboard.partials.butir-rapat', ['kunciPeran' => $kodePeran])
                            </template>
                        @endforeach
                    </ul>
                </div>
            @endforeach
            @if ($beres->isNotEmpty())
                <p class="m-0 border-t border-cream-200 py-2.5 text-[12px] text-ink-500" data-beres-tersembunyi>
                    <span x-show="! tampil">{{ $beres->count() }} beres disembunyikan ·</span>
                    <button type="button" @click="tampil = ! tampil" class="border-0 bg-transparent p-0 text-[12px] font-semibold text-clay-600 hover:underline pointer-coarse:py-2"
                            x-text="tampil ? 'Sembunyikan yang beres' : 'Tampilkan'">Tampilkan</button>
                </p>
            @endif
        </div>
    </section>
@endif
