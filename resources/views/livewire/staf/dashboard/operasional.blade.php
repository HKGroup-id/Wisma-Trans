@php
    use App\Services\Laporan\Format;
    use App\Services\Reservasi\FolioService;

    // Kolom samping Dashboard: kartu kecil Hari ini, Bulan ini, dan Piutang instansi. Admin tanpa peran Manager: baca saja (tanpa tautan)
    $bacaSaja ??= false;
    $tag = $bacaSaja ? 'div' : 'a';
    $baris = 'flex items-start justify-between gap-3 border-t border-cream-300 py-2.5 text-ink-900 first:border-t-0'
        .($bacaSaja ? '' : ' hover:text-clay-600 hover:no-underline');
    $judul = 'm-0 font-display text-[13px] font-bold uppercase tracking-[.08em]';
@endphp

{{-- Dimuat ulang otomatis (IntervalPantau, bawaan 10 detik) --}}
<div wire:poll.{{ \App\Support\IntervalPantau::teks() }} class="flex flex-col gap-4" data-pantau-staf="{{ \App\Support\IntervalPantau::teks() }}">
  @if ($bacaSaja && $manager)
    {{-- Admin tanpa peran Manager: satu kartu ringkas "Operasional" (Hari ini / Bulan ini) --}}
    <div>@include('livewire.staf.dashboard.partials.operasional-ringkas')</div>
  @else
    @if ($manager)
        <section class="wt-card rounded-xl px-5 py-4" aria-labelledby="judul-hari-ini">
            <div class="mb-1 flex items-baseline justify-between gap-3">
                <h2 id="judul-hari-ini" class="{{ $judul }}">Hari ini</h2>
                <span class="text-[11px] text-ink-500">{{ $bacaSaja ? 'Tampilan baca saja · ' : '' }}{{ now()->format('H.i') }} WITA</span>
            </div>
            <div class="flex flex-col">
                @foreach ($manager['hariIni'] as $k)
                    <{{ $tag }} @unless ($bacaSaja) href="{{ $k['url'] }}" @endunless class="{{ $baris }}" @isset($k['kunci']) data-kartu="{{ $k['kunci'] }}" @endisset>
                        <span class="min-w-0">
                            <span class="block text-[13px] font-semibold">{{ $k['label'] }}</span>
                            <span class="block text-[12px] text-ink-500">{{ $k['ket'] }}</span>
                            @if (! empty($k['rincian']))
                                <span class="mt-0.5 flex flex-wrap gap-x-2 text-[11px] tabular-nums text-ink-500" data-rincian-metode>
                                    @foreach ($k['rincian'] as $r)<span>{{ $r }}</span>@endforeach
                                </span>
                            @endif
                        </span>
                        <span class="flex-none text-right font-display text-[15px] font-extrabold tabular-nums">{{ $k['nilai'] }}</span>
                    </{{ $tag }}>
                @endforeach
            </div>
        </section>

        <section class="wt-card rounded-xl px-5 py-4" aria-labelledby="judul-bulan-ini">
            <div class="mb-1 flex items-baseline justify-between gap-3">
                <h2 id="judul-bulan-ini" class="{{ $judul }}">Bulan ini</h2>
                <span class="text-[11px] text-ink-500">1–{{ today()->translatedFormat('j M') }} vs bulan lalu</span>
            </div>
            <div class="flex flex-col">
                @foreach ($manager['bulanIni'] as $k)
                    @php $u = Format::perubahan($k['nilai'], $k['sebelum']); $teks = Format::teksPerubahan($k['nilai'], $k['sebelum']); @endphp
                    <{{ $tag }} @unless ($bacaSaja) href="{{ $k['url'] }}" @endunless class="{{ $baris }}" data-kartu="{{ $k['label'] }}">
                        <span class="text-[13px] font-semibold">{{ $k['label'] }}</span>
                        <span class="flex-none text-right">
                            <span class="block font-display text-[15px] font-extrabold tabular-nums">{{ Format::tampil($k['nilai'], $k['format']) }}</span>
                            @if ($teks)
                                <span @class(['block text-[11px] font-semibold', 'text-status-available' => $u['arah'] === 'naik', 'text-status-dirty' => $u['arah'] === 'turun', 'text-ink-500' => $u['arah'] === 'tetap'])
                                      title="Bulan lalu {{ Format::tampil($k['sebelum'], $k['format']) }}">{{ $teks }}</span>
                            @endif
                        </span>
                    </{{ $tag }}>
                @endforeach
            </div>
        </section>
    @endif

    @if ($piutang)
        <section class="wt-card rounded-xl px-5 py-4" aria-labelledby="judul-piutang" data-kartu-piutang>
            <h2 id="judul-piutang" class="{{ $judul }} mb-1">Piutang instansi</h2>
            <div class="flex flex-col">
                @foreach ([
                    ['Total piutang', FolioService::rp($piutang['total']), 'belum lunas', false],
                    ['Lewat jatuh tempo', FolioService::rp($piutang['lewat']), $piutang['jumlahLewat'].' tagihan', $piutang['lewat'] > 0],
                    ['Diterima bulan ini', FolioService::rp($piutang['diterima']), now()->translatedFormat('F Y'), false],
                ] as [$label, $nilai, $ket, $awas])
                    <{{ $tag }} @unless ($bacaSaja) href="{{ route('staf.keuangan.piutang') }}" @endunless class="{{ $baris }}">
                        <span class="min-w-0">
                            <span class="block text-[13px] font-semibold">{{ $label }}</span>
                            <span class="block text-[12px] text-ink-500">{{ $ket }}</span>
                        </span>
                        <span @class(['flex-none font-display text-[15px] font-extrabold tabular-nums', 'text-status-dirty' => $awas])>{{ $nilai }}</span>
                    </{{ $tag }}>
                @endforeach
            </div>
        </section>
    @endif
  @endif
</div>
