@php
    $gaya = [
        'pending' => 'bg-[rgba(232,172,69,.2)] text-[#7A520C] ring-1 ring-inset ring-[rgba(232,172,69,.5)]',
        'confirmed' => 'bg-brown-800 text-cream-50',
        'completed' => 'bg-cream-200 text-ink-500',
    ];
    $nama = ['pending' => 'Menunggu persetujuan', 'confirmed' => 'Terkonfirmasi', 'completed' => 'Selesai'];
    $urlAcara = fn ($b) => route('staf.aula-pemesanan', ['tab' => $b->status === 'pending' ? 'menunggu' : ($b->status === 'confirmed' ? 'terkonfirmasi' : 'riwayat'), 'buka' => $b->id]);
    $tombol = 'inline-flex h-[40px] items-center justify-center whitespace-nowrap rounded-[11px] border border-cream-300 bg-cream-50 text-[13px] font-semibold text-brown-800 hover:bg-cream-200 hover:no-underline';
@endphp

<div>
    {{-- Kepala. HP: ‹ bulan › / legenda / Bulan ini + Daftar pemesanan. md ke atas: satu baris --}}
    <div class="mb-4 grid grid-cols-[40px_1fr_1fr_40px] items-center gap-2 md:flex md:flex-wrap md:gap-2">
        <button type="button" wire:click="geser(-1)" class="{{ $tombol }} w-[40px] px-0 text-[18px]" aria-label="Bulan sebelumnya">‹</button>
        <h2 class="col-span-2 m-0 whitespace-nowrap text-center font-display text-[16px] font-extrabold leading-tight text-ink-900 max-sm:text-[16px] md:px-1.5 md:text-[20px]">{{ $awal->translatedFormat('F Y') }}</h2>
        <button type="button" wire:click="geser(1)" class="{{ $tombol }} w-[40px] px-0 text-[18px]" aria-label="Bulan berikutnya">›</button>
        <button type="button" wire:click="geser(0)" class="{{ $tombol }} col-span-2 px-4 max-md:order-2">Bulan ini</button>
        <div class="col-span-4 flex flex-wrap items-center gap-x-3.5 gap-y-1.5 text-[12px] text-ink-500 max-md:order-1 max-sm:text-[12px] md:ml-auto md:mr-2" data-legenda-kalender>
            @foreach ($lihatSaja ? array_diff_key($nama, ['pending' => 1]) : $nama as $s => $l)
                <span class="inline-flex items-center gap-1.5 whitespace-nowrap"><span class="h-[11px] w-[18px] flex-none rounded-[3px] {{ $gaya[$s] }}"></span>{{ $l }} <span class="font-semibold tabular-nums text-ink-900">({{ $jumlah[$s] ?? 0 }})</span></span>
            @endforeach
        </div>
        <a href="{{ route('staf.aula-pemesanan') }}" class="{{ $tombol }} col-span-2 px-4 max-md:order-2">Daftar pemesanan ›</a>
    </div>

    {{-- Layar sempit (< 768 px): daftar per hari yang ada pemesanannya (bulan ini dan sisa kisi bulan berikutnya) --}}
    @php
        $adaAcara = collect($hari)->filter(fn ($h) => count($h['pemesanan']) && ($h['tanggal']->isSameMonth($awal) || $h['tanggal']->gt($awal)));
        $bulanDaftar = $awal->format('Y-m');
    @endphp
    <div class="wt-card overflow-hidden rounded-2xl md:hidden" data-kalender-daftar>
        @forelse ($adaAcara as $h)
            @php $d = $h['tanggal']; @endphp
            @if ($d->format('Y-m') !== $bulanDaftar)
                @php $bulanDaftar = $d->format('Y-m'); @endphp
                <div wire:key="bln-{{ $bulanDaftar }}" class="border-t border-cream-300 bg-cream-100 px-3.5 py-1.5 font-display text-[10px] font-extrabold uppercase tracking-[.12em] text-ink-500 max-sm:text-[10px]">{{ $d->translatedFormat('F Y') }}</div>
            @endif
            <div wire:key="d-{{ $d->toDateString() }}" @class(['flex gap-3 px-3.5 py-3', 'border-t border-cream-300' => ! $loop->first])>
                <div @class(['flex w-[46px] flex-none flex-col items-center justify-center self-start rounded-xl py-1.5 leading-none', 'bg-clay-500 text-cream-50' => $d->isToday(), 'bg-cream-200 text-ink-900' => ! $d->isToday()])>
                    <span class="text-[9.5px] font-bold uppercase tracking-[.06em] max-sm:text-[9.5px]">{{ $d->translatedFormat('D') }}</span>
                    <span class="mt-0.5 font-display text-[19px] font-extrabold tabular-nums max-sm:text-[19px]">{{ $d->day }}</span>
                </div>
                <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                    @foreach ($h['pemesanan'] as $b)
                        <a href="{{ $urlAcara($b) }}"
                           class="flex min-h-11 flex-col justify-center rounded-[10px] px-3 py-2 leading-snug hover:no-underline hover:opacity-90 {{ $gaya[$b->status] }}">
                            <span class="text-[13px] font-bold max-sm:text-[13px]">{{ $b->start_at->isSameDay($d) ? $b->start_at->format('H.i') : 'Lanjutan' }} · {{ $b->purpose ?: $b->booking_code }}</span>
                            <span class="truncate text-[11.5px] opacity-80 max-sm:text-[11.5px]">{{ $b->booking_code }} · {{ $b->customer?->full_name }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @empty
            <p class="m-0 px-4 py-10 text-center text-sm text-ink-500">Belum ada pemesanan aula bulan ini.</p>
        @endforelse
    </div>

    {{-- md ke atas: kisi bulan --}}
    <div class="wt-card overflow-hidden overflow-x-auto rounded-2xl max-md:hidden">
        <div class="grid min-w-[700px] grid-cols-7">
            @foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $h)
                <div @class(['border-b border-cream-300 bg-cream-200 px-2.5 py-2 font-display text-[11px] font-bold uppercase tracking-[.1em]', 'text-clay-600' => $h === 'Min', 'text-ink-500' => $h !== 'Min'])>{{ $h }}</div>
            @endforeach
            @foreach ($hari as $h)
                @php $d = $h['tanggal']; $luar = ! $d->isSameMonth($awal); @endphp
                <div wire:key="h-{{ $d->toDateString() }}" @class(['min-h-[92px] min-w-0 border-b border-r border-cream-200 p-1.5 [&:nth-child(7n)]:border-r-0', 'bg-cream-100' => $luar])>
                    <div @class(['mb-1 flex h-[26px] w-[26px] items-center justify-center rounded-full text-[12px] font-semibold tabular-nums',
                        'bg-clay-500 text-white' => $d->isToday(), 'text-cream-400' => $luar && ! $d->isToday(), 'text-ink-900' => ! $luar && ! $d->isToday()])>{{ $d->day }}</div>
                    <div class="flex flex-col gap-1">
                        @foreach ($h['pemesanan'] as $b)
                            <a href="{{ $urlAcara($b) }}"
                               title="{{ $b->booking_code }} · {{ $b->purpose }} · {{ $b->jadwal() }}"
                               class="block truncate rounded-[7px] px-1.5 py-1 text-[11.5px] font-bold leading-tight hover:no-underline hover:opacity-90 {{ $gaya[$b->status] }}">
                                {{ $b->start_at->isSameDay($d) ? $b->start_at->format('H.i') : 'lanjutan' }} · {{ $b->purpose ?: $b->booking_code }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
