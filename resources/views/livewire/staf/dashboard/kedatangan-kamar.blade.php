{{-- Kartu "Kedatangan hari ini" Dashboard Housekeeping (App\Livewire\Staf\Dashboard\KedatanganKamar): kamar mana yang harus siap lebih dulu. Gaya Dashboard Manager versi 4 (ubin krem). --}}
<section class="wt-card rounded-[20px] p-4 lg:p-[18px]" aria-labelledby="judul-kedatangan-hk" data-kedatangan-hk>
    <h2 id="judul-kedatangan-hk" class="m-0 whitespace-nowrap font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900">Kedatangan hari ini</h2>
    <div class="mt-3 flex flex-col gap-2">
        @forelse ($datang as $d)
            @php $siap = $d['status'][0] === 'hijau'; $tanpaKamar = $d['status'][0] === 'abu'; @endphp
            <div wire:key="kh-{{ $d['kode'] }}" class="flex min-w-0 items-center gap-3 rounded-[14px] bg-cream-100 p-3">
                <span class="w-11 flex-none text-[12.5px] font-bold tabular-nums text-clay-600">{{ $d['jam'] }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[13px] font-semibold text-ink-900">{{ $d['kamar'] }}</span>
                    <span class="block truncate text-[12px] text-ink-500">{{ $d['kode'] }}</span>
                </span>
                <span @class(['flex-none whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold',
                    'bg-[rgba(92,158,103,.14)] text-status-available' => $siap, 'bg-cream-200 text-ink-500' => $tanpaKamar,
                    'bg-[rgba(232,172,69,.18)] text-[#7A520C]' => ! $siap && ! $tanpaKamar]) data-kesiapan="{{ $siap ? 'siap' : 'belum' }}">{{ $siap ? 'Siap' : ($tanpaKamar ? 'Belum ada kamar' : 'Belum siap') }}</span>
            </div>
        @empty
            <p class="m-0 rounded-[14px] bg-cream-100 p-3 text-center text-[12.5px] text-ink-500"><span class="lg:hidden">Tidak ada kedatangan.</span><span class="max-lg:hidden">Tidak ada kedatangan hari ini.</span></p>
        @endforelse
    </div>
</section>
