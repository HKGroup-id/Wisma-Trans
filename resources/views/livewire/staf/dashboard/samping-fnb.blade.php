{{-- Kolom kanan Dashboard F&B (App\Livewire\Staf\Dashboard\SampingFnb): Terjadwal hari ini dan Menu habis. --}}
@php
    $lencana = ['lunas' => 'bg-[rgba(92,158,103,.14)] text-status-available', 'tagihan-kamar' => 'bg-[rgba(91,127,166,.14)] text-[#3F6289]',
        'tagihan-instansi' => 'bg-[rgba(181,113,74,.16)] text-clay-600', 'aula' => 'bg-cream-200 text-ink-900', 'belum-dibayar' => 'bg-[rgba(232,172,69,.18)] text-[#7A520C]'];
    $judulKartu = 'm-0 font-sans text-[15px] font-semibold normal-case tracking-normal text-ink-900';
@endphp
<div class="flex min-w-0 flex-col gap-5">
    <section class="wt-card rounded-xl" aria-labelledby="judul-terjadwal" data-terjadwal-hari-ini>
        <h2 id="judul-terjadwal" class="{{ $judulKartu }} border-b border-cream-300 px-4 py-3">Terjadwal hari ini</h2>
        @forelse ($terjadwal as $i => $j)
            <div wire:key="tj-{{ $i }}-{{ $j['jam'] }}" class="flex min-w-0 items-center gap-3 border-t border-cream-200 px-4 py-2.5 first-of-type:border-t-0">
                <span class="w-12 flex-none text-[12px] font-semibold tabular-nums text-clay-600">{{ $j['jam'] }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[13px] font-semibold text-ink-900" title="{{ $j['judul'] }}">{{ $j['judul'] }}</span>
                    <span class="block truncate text-[12px] text-ink-500">{{ $j['ket'] }}</span>
                </span>
                <span class="flex-none whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $lencana[$j['bayar'][0]] ?? 'bg-cream-200 text-ink-500' }}">{{ $j['bayar'][1] }}</span>
            </div>
        @empty
            <p class="m-0 px-4 py-4 text-[12px] sm:text-[13px] text-ink-500">Tidak ada pesanan terjadwal hari ini.</p>
        @endforelse
    </section>

    <section class="wt-card rounded-xl" aria-labelledby="judul-menu-habis" data-menu-habis>
        <header class="flex items-baseline justify-between gap-3 border-b border-cream-300 px-4 py-3">
            <h2 id="judul-menu-habis" class="{{ $judulKartu }}">Menu habis</h2>
            <a href="{{ route('staf.fnb.ketersediaan', ['saring' => 'habis']) }}" class="wt-sentuh text-[13px] font-semibold text-clay-600 hover:no-underline">Kelola ›</a>
        </header>
        @forelse ($menuHabis as $m)
            <div wire:key="mh-{{ $m->id }}" class="flex min-w-0 items-center gap-3 border-t border-cream-200 px-4 py-2 first-of-type:border-t-0" data-menu-habis-butir="{{ $m->id }}">
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[13px] font-semibold text-ink-900">{{ $m->name }}</span>
                    <span class="block text-[12px] text-ink-500">Ditandai habis {{ $m->updated_at?->isToday() ? $m->updated_at->format('H.i') : $m->updated_at?->translatedFormat('j M, H.i') }}</span>
                </span>
                @if ($bolehKelola)
                    {{-- Sakelar mati = habis; ditekan untuk menandai tersedia lagi --}}
                    <button type="button" role="switch" aria-checked="false" aria-label="Tandai {{ $m->name }} tersedia lagi" wire:click="tersediaLagi({{ $m->id }})"
                            wire:loading.attr="disabled" wire:target="tersediaLagi({{ $m->id }})" data-sakelar-tersedia="{{ $m->id }}"
                            class="relative inline-flex h-11 w-12 flex-none items-center justify-center border-0 bg-transparent p-0 disabled:opacity-60">
                        <span class="relative block h-6 w-10 rounded-full bg-cream-300 transition-colors"><span class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow-wt-xs"></span></span>
                    </button>
                @endif
            </div>
        @empty
            <p class="m-0 px-4 py-4 text-[12px] sm:text-[13px] text-ink-500">Semua menu tersedia.</p>
        @endforelse
    </section>
</div>
