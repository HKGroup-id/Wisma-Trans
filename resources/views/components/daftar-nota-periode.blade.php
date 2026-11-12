@props([
    'periode',          // hasil App\Services\Reservasi\FolioService::daftarPeriode()
    'judul' => 'Nota periode menginap',
])
@php
    $rp = fn ($n) => \App\Services\Reservasi\FolioService::rp($n);
    $warna = [
        'paid' => 'text-status-available',
        'overdue' => 'text-status-dirty',
        'partially_paid' => 'text-[#8A5E10]',
    ];
@endphp
{{-- Menginap panjang instansi: nota kredit yang sudah terbit per periode (tagihan bulanan, atau per 30 malam untuk jatuh tempo setelah check-out) --}}
@if ($periode->isNotEmpty())
    <div {{ $attributes->merge(['class' => 'overflow-hidden rounded border border-cream-300']) }} data-nota-periode>
        <div class="bg-cream-200 px-4 py-2 text-[11px] font-bold uppercase tracking-[.08em] text-ink-500">{{ $judul }}</div>
        <ul class="m-0 list-none p-0 text-[13px]">
            @foreach ($periode as $p)
                <li class="flex items-start justify-between gap-3 border-t border-cream-200 px-4 py-2.5 first:border-t-0" wire:key="periode-{{ $p['nomor'] }}" data-baris-periode>
                    <span class="min-w-0">
                        <span class="block font-medium text-ink-900">{{ $p['mulai']->translatedFormat('j M') }} – {{ $p['akhir']->translatedFormat('j M Y') }}</span>
                        <span class="block text-[12px] text-ink-500">
                            <span class="tabular-nums">{{ $p['nomor'] }}</span> ·
                            <span @class(['font-semibold', $warna[$p['status']] ?? 'text-ink-500'])>{{ $p['label_status'] }}</span>
                            @if ($p['jatuh_tempo'] && $p['status'] !== 'paid')
                                · jatuh tempo {{ $p['jatuh_tempo']->translatedFormat('j M Y') }}
                            @endif
                        </span>
                    </span>
                    <span class="flex-none font-semibold tabular-nums">{{ $rp($p['total']) }}</span>
                </li>
            @endforeach
        </ul>
    </div>
@endif
