{{-- Kartu "Kedatangan hari ini" Dashboard Housekeeping (App\Livewire\Staf\Dashboard\KedatanganKamar): kamar mana yang harus siap lebih dulu. --}}
<section class="wt-card rounded-xl" aria-labelledby="judul-kedatangan-hk" data-kedatangan-hk>
    <h2 id="judul-kedatangan-hk" class="m-0 border-b border-cream-300 px-4 py-3 font-sans text-[15px] font-semibold normal-case tracking-normal text-ink-900">Kedatangan hari ini</h2>
    @forelse ($datang as $d)
        @php $siap = $d['status'][0] === 'hijau'; $tanpaKamar = $d['status'][0] === 'abu'; @endphp
        <div wire:key="kh-{{ $d['kode'] }}" class="flex min-w-0 items-center gap-3 border-t border-cream-200 px-4 py-2.5 first-of-type:border-t-0">
            <span class="w-12 flex-none text-[12px] font-semibold tabular-nums text-clay-600">{{ $d['jam'] }}</span>
            <span class="min-w-0 flex-1">
                <span class="block truncate text-[13px] font-semibold text-ink-900">{{ $d['kamar'] }}</span>
                <span class="block truncate text-[12px] text-ink-500">{{ $d['kode'] }}</span>
            </span>
            <span @class(['flex-none whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold',
                'bg-[rgba(92,158,103,.14)] text-status-available' => $siap, 'bg-cream-200 text-ink-500' => $tanpaKamar,
                'bg-[rgba(232,172,69,.18)] text-[#7A520C]' => ! $siap && ! $tanpaKamar]) data-kesiapan="{{ $siap ? 'siap' : 'belum' }}">{{ $siap ? 'Siap' : ($tanpaKamar ? 'Belum ada kamar' : 'Belum siap') }}</span>
        </div>
    @empty
        <p class="m-0 px-4 py-4 text-[12px] sm:text-[13px] text-ink-500">Tidak ada kedatangan hari ini.</p>
    @endforelse
</section>
