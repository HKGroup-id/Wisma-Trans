{{-- Kartu "Antrean dapur" Dashboard F&B (App\Livewire\Staf\Dashboard\AntreanDapur): pesanan baru/diproses yang sudah lunas atau tagihan kamar, paling lama menunggu di atas. --}}
@php $tombol = 'inline-flex h-11 min-w-[80px] items-center justify-center rounded-lg border-0 px-3.5 text-[13px] font-semibold text-cream-50 disabled:opacity-70'; @endphp
<section class="wt-card rounded-xl" aria-labelledby="judul-antrean" data-antrean-dapur>
    <header class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-b border-cream-300 px-4 py-3 sm:px-5">
        <h2 id="judul-antrean" class="m-0 font-sans text-[15px] font-semibold normal-case tracking-normal text-ink-900">Antrean dapur</h2>
        <a href="{{ route('staf.fnb.papan') }}" class="wt-sentuh text-[13px] font-semibold text-clay-600 hover:no-underline">Buka papan pesanan ›</a>
    </header>
    @forelse ($daftar as $o)
        <div wire:key="ad-{{ $o['id'] }}" data-pesanan-antre="{{ $o['kode'] }}"
             class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-2 border-t border-cream-200 px-4 py-3 first-of-type:border-t-0 sm:flex-nowrap sm:px-5">
            <div class="min-w-0 flex-1 basis-[200px]">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                    <span class="text-[14px] font-bold tabular-nums text-ink-900">{{ $o['kode'] }}</span>
                    @if ($o['status'] === 'in_progress')<span class="rounded-full bg-[rgba(91,127,166,.14)] px-2 py-0.5 text-[11px] font-semibold text-[#3F6289]">Diproses</span>@endif
                    @if ($o['terlambat'] > 0)<span class="rounded-full bg-[rgba(212,81,74,.12)] px-2 py-0.5 text-[11px] font-semibold text-status-dirty" data-terlambat>Terlambat {{ $o['terlambat'] }} mnt</span>@endif
                </div>
                <div class="mt-0.5 truncate text-[13px] text-ink-900" title="{{ $o['menu'] }}">{{ $o['menu'] }}</div>
                <div class="truncate text-[12px] text-ink-500">{{ $o['ket'] }}</div>
            </div>
            <div class="ml-auto flex flex-none items-center gap-3">
                <div class="text-right">
                    <div class="text-[13px] font-semibold tabular-nums text-ink-900">{{ $o['masuk'] }}</div>
                    <div class="whitespace-nowrap text-[12px] text-ink-500">{{ $o['tunggu'] }}</div>
                </div>
                @if ($bolehKelola)
                    @if ($o['status'] === 'pending')
                        <button type="button" wire:click="mulai({{ $o['id'] }})" wire:loading.attr="disabled" wire:target="mulai({{ $o['id'] }})" class="{{ $tombol }} bg-clay-500 hover:bg-clay-600" data-tombol-proses>Proses</button>
                    @else
                        <button type="button" wire:click="siap({{ $o['id'] }})" wire:loading.attr="disabled" wire:target="siap({{ $o['id'] }})" class="{{ $tombol }} bg-status-available hover:opacity-90" data-tombol-siap>Siap</button>
                    @endif
                @endif
            </div>
        </div>
    @empty
        <p class="m-0 px-4 py-5 text-[12px] sm:text-[13px] text-ink-500 sm:px-5" data-antrean-kosong>Tidak ada pesanan di antrean. Pesanan baru muncul di sini otomatis dengan suara notifikasi.</p>
    @endforelse
    @if ($jumlah > count($daftar))
        <a href="{{ route('staf.fnb.papan') }}" class="block border-t border-cream-200 px-4 py-2.5 text-[13px] font-semibold text-clay-600 hover:no-underline sm:px-5">Lihat {{ $jumlah - count($daftar) }} lainnya di papan pesanan ›</a>
    @endif
</section>
