@php
    use App\Services\Laporan\Format;
    use App\Services\Reservasi\FolioService;

    // Kolom kanan Dashboard Manager: Uang masuk hari ini, Bulan ini, dan Piutang instansi. Admin tanpa peran Manager: satu kartu ringkas baca saja (tanpa tautan)
    $bacaSaja ??= false;
    $tag = $bacaSaja ? 'div' : 'a';
    $judul = 'm-0 font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900';
@endphp

{{-- Dimuat ulang otomatis (IntervalPantau, bawaan 10 detik) --}}
<div wire:poll.{{ \App\Support\IntervalPantau::teks() }} class="flex flex-col gap-4 lg:gap-[18px]" data-pantau-staf="{{ \App\Support\IntervalPantau::teks() }}">
  @if ($bacaSaja && $manager)
    {{-- Admin tanpa peran Manager: satu kartu ringkas "Operasional" (Hari ini / Bulan ini) --}}
    <div>@include('livewire.staf.dashboard.partials.operasional-ringkas')</div>
  @else
    @php
        // Dashboard Manager versi 4: Uang masuk hari ini, Bulan ini, Piutang instansi (gaya kartu bersama)
        $kartu = 'wt-card rounded-[20px] p-[18px] lg:p-5';
        $tautanJudul = 'whitespace-nowrap text-[12.5px] font-semibold text-clay-600 hover:text-brown-800 hover:no-underline';
        $ubin = 'block min-w-0 rounded-[14px] bg-cream-100 p-3 text-ink-900'.($bacaSaja ? '' : ' hover:bg-row-hover hover:text-ink-900 hover:no-underline');
        // "Rp64,5 jt" untuk rupiah besar di ubin; nilai lengkap di title
        $singkat = fn (float $n, string $format) => $format === 'rp' && abs($n) >= 1_000_000
            ? ($n < 0 ? '−' : '').'Rp'.(abs($n) >= 1_000_000_000 ? number_format(abs($n) / 1_000_000_000, 1, ',', '.').' M' : number_format(abs($n) / 1_000_000, 1, ',', '.').' jt')
            : Format::tampil($n, $format);
        $warnaUbah = fn (array $u) => match ($u['arah']) { 'naik' => 'text-status-available', 'turun' => 'text-status-dirty', default => 'text-ink-500' };
    @endphp
    @if ($manager)
        @php
            $t = collect($manager['hariIni'])->firstWhere('kunci', 'transaksi');
            $warna = ['tunai' => 'bg-brown-800', 'midtrans' => 'bg-clay-500', 'langsung' => 'bg-sand-300'];
        @endphp
        <section class="{{ $kartu }}" aria-labelledby="judul-hari-ini" data-uang-masuk>
            <div class="flex items-baseline justify-between gap-3">
                <h2 id="judul-hari-ini" class="{{ $judul }}">{{ $t['label'] }}</h2>
                <span class="whitespace-nowrap text-[11.5px] text-ink-500">{{ $bacaSaja ? 'Tampilan baca saja · ' : '' }}{{ now()->format('H.i') }} WITA</span>
            </div>
            <{{ $tag }} @unless ($bacaSaja) href="{{ $t['url'] }}" @endunless class="mt-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-ink-900 hover:text-ink-900 hover:no-underline" data-kartu="transaksi">
                <span class="whitespace-nowrap font-display text-[20px] sm:text-[26px] font-extrabold leading-tight tabular-nums" data-total-masuk>{{ $t['nilai'] }}</span>
                <span class="inline-flex h-6 flex-none items-center whitespace-nowrap rounded-full bg-cream-100 px-2.5 text-[11.5px] font-semibold text-ink-500">{{ $t['jumlah'] }} pembayaran</span>
            </{{ $tag }}>
            @if ($t['refund'] > 0)
                <p class="m-0 mt-0.5 text-[11.5px] text-ink-500" data-refund-hari-ini>Pengembalian dana {{ FolioService::rp($t['refund']) }} · bersih {{ FolioService::rp($t['bersih']) }}</p>
            @endif
            <div class="mt-3 flex h-2 gap-[2px] overflow-hidden rounded-full bg-cream-200" aria-hidden="true" data-batang-uang>
                @foreach ($t['kelompok'] as $kunci => $g)
                    @if ($g['nominal'] > 0)
                        <span class="h-full {{ $warna[$kunci] }}" style="flex: {{ $g['nominal'] }} 1 0%"></span>
                    @endif
                @endforeach
            </div>
            <div class="mt-1">
                @foreach ($t['kelompok'] as $kunci => $g)
                    <div class="border-t border-cream-200 py-3 first:border-t-0 last:pb-0" data-kelompok-uang="{{ $kunci }}">
                        <div class="flex items-center gap-2.5">
                            <span class="h-2 w-2 flex-none rounded-[2px] {{ $warna[$kunci] }}" aria-hidden="true"></span>
                            <span class="min-w-0 flex-1 truncate text-[14px] font-semibold">{{ $g['label'] }}</span>
                            <span class="flex-none text-right text-[14px] font-bold tabular-nums">{{ FolioService::rp($g['nominal']) }}</span>
                        </div>
                        <div class="mt-0.5 flex flex-wrap items-baseline justify-between gap-x-3 pl-[18px] text-[11.5px] text-ink-500">
                            <span class="min-w-0">{{ $g['ket'] }}</span>
                            <span class="ml-auto whitespace-nowrap tabular-nums">{{ $g['jumlah'] }} pembayaran · {{ $g['porsi'] }}%</span>
                        </div>
                        @if (! empty($g['rincian']))
                            {{-- Satu kisi untuk semua sub-baris: nama, jumlah, dan nominal (rata kanan) sejajar --}}
                            <div class="ml-[18px] mt-2 grid grid-cols-[auto_minmax(0,1fr)_auto] items-baseline gap-x-3 gap-y-2 border-l-[1.5px] border-cream-300 py-0.5 pl-3" data-rincian-langsung>
                                @foreach ($g['rincian'] as $nama => $r)
                                    <div class="contents" data-rincian-uang="{{ $nama }}">
                                        <span class="whitespace-nowrap text-[12.5px]">{{ $nama }}</span>
                                        <span class="whitespace-nowrap text-[11.5px] text-ink-500">{{ $r['jumlah'] }} pembayaran</span>
                                        <span class="whitespace-nowrap text-right text-[12.5px] font-semibold tabular-nums">{{ FolioService::rp($r['nominal']) }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>

        @php
            $b = collect($manager['bulanIni'])->keyBy('label');
            $kePendapatan = $b['Pendapatan kamar']['url'] ?? null;
            $ubinBulan = $b->only(['Pendapatan kamar', 'Okupansi rata-rata', 'ADR', 'Pendapatan F&B'])->sortBy(fn ($x, $l) => array_search($l, ['Pendapatan kamar', 'Okupansi rata-rata', 'ADR', 'Pendapatan F&B']));
            $laundry = $b['Pendapatan laundry'] ?? null;
        @endphp
        <section class="{{ $kartu }}" aria-labelledby="judul-bulan-ini" data-bulan-ini>
            <div class="flex items-baseline justify-between gap-3">
                <h2 id="judul-bulan-ini" class="{{ $judul }}">Bulan ini</h2>
                <span class="whitespace-nowrap text-[11.5px] text-ink-500">1–{{ today()->translatedFormat('j M') }} vs {{ today()->subMonthNoOverflow()->translatedFormat('M') }}</span>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-2.5">
                @foreach ($ubinBulan as $k)
                    @php $u = Format::perubahan($k['nilai'], $k['sebelum']); $teks = Format::teksPerubahan($k['nilai'], $k['sebelum']); @endphp
                    <{{ $tag }} @unless ($bacaSaja) href="{{ $k['url'] }}" @endunless class="{{ $ubin }}" data-kartu="{{ $k['label'] }}" title="{{ $k['label'] }}: {{ Format::tampil($k['nilai'], $k['format']) }}">
                        <span class="block truncate text-[12px] text-ink-500">{{ $k['label'] }}</span>
                        <span class="mt-1 block whitespace-nowrap font-display text-[16px] font-extrabold leading-tight tabular-nums">{{ $singkat($k['nilai'], $k['format']) }}</span>
                        @if ($teks)
                            <span class="mt-1 block whitespace-nowrap text-[11.5px] font-bold {{ $warnaUbah($u) }}" title="Bulan lalu {{ Format::tampil($k['sebelum'], $k['format']) }}">{{ $teks }}</span>
                        @endif
                    </{{ $tag }}>
                @endforeach
            </div>
            @if ($laundry)
                @php $u = Format::perubahan($laundry['nilai'], $laundry['sebelum']); $teks = Format::teksPerubahan($laundry['nilai'], $laundry['sebelum']); @endphp
                <{{ $tag }} @unless ($bacaSaja) href="{{ $laundry['url'] }}" @endunless class="{{ $ubin }} mt-2.5 flex flex-wrap items-center justify-between gap-x-3 gap-y-1" data-kartu="{{ $laundry['label'] }}" title="{{ $laundry['label'] }}: {{ Format::tampil($laundry['nilai'], 'rp') }}">
                    <span class="whitespace-nowrap text-[12px] text-ink-500">{{ $laundry['label'] }}</span>
                    <span class="ml-auto flex flex-none items-baseline gap-2">
                        <span class="whitespace-nowrap font-display text-[16px] font-extrabold tabular-nums">{{ $singkat($laundry['nilai'], 'rp') }}</span>
                        @if ($teks)
                            <span class="whitespace-nowrap text-[11.5px] font-bold {{ $warnaUbah($u) }}" title="Bulan lalu {{ Format::tampil($laundry['sebelum'], 'rp') }}">{{ $teks }}</span>
                        @endif
                    </span>
                </{{ $tag }}>
            @endif
            @if ($kePendapatan && ! $bacaSaja)
                <p class="m-0 mt-3 text-center"><a href="{{ $kePendapatan }}" class="text-[12.5px] font-semibold text-clay-600 hover:text-brown-800 hover:no-underline pointer-coarse:inline-block pointer-coarse:py-3">Buka laporan ›</a></p>
            @endif
        </section>
    @endif

    @if ($piutang)
        <section class="{{ $kartu }}" aria-labelledby="judul-piutang" data-kartu-piutang>
            <div class="flex items-baseline justify-between gap-3">
                <h2 id="judul-piutang" class="{{ $judul }}">Piutang instansi</h2>
                @unless ($bacaSaja)
                    <a href="{{ route('staf.keuangan.piutang') }}" class="{{ $tautanJudul }} pointer-coarse:-my-3 pointer-coarse:py-3">Buka ›</a>
                @endunless
            </div>
            <div class="mt-1 flex flex-col">
                @foreach ([
                    ['Total piutang', FolioService::rp($piutang['total']), 'belum lunas', false],
                    ['Lewat jatuh tempo', FolioService::rp($piutang['lewat']), $piutang['jumlahLewat'].' tagihan', $piutang['lewat'] > 0],
                    ['Diterima bulan ini', FolioService::rp($piutang['diterima']), now()->translatedFormat('F Y'), false],
                ] as [$label, $nilai, $ket, $awas])
                    <{{ $tag }} @unless ($bacaSaja) href="{{ route('staf.keuangan.piutang') }}" @endunless class="flex items-start justify-between gap-3 border-t border-cream-200 py-3 text-ink-900 first:border-t-0 last:pb-0 {{ $bacaSaja ? '' : 'hover:text-clay-600 hover:no-underline' }}">
                        <span class="min-w-0">
                            <span class="block text-[14px] font-semibold">{{ $label }}</span>
                            <span class="block text-[12px] text-ink-500">{{ $ket }}</span>
                        </span>
                        <span @class(['flex-none self-center font-display text-[15px] font-extrabold tabular-nums', 'text-status-dirty' => $awas])>{{ $nilai }}</span>
                    </{{ $tag }}>
                @endforeach
            </div>
        </section>
    @endif
  @endif
</div>
