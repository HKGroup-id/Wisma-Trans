@props([
    'kode',                       // kode yang ditampilkan, misalnya kode bukti instansi (Reservation::kodeBukti)
    'label' => 'Kode',
    'besar' => false,             // kode ditampilkan besar (halaman reservasi)
    'catatan' => null,
])
{{-- Kode (misalnya kode bukti instansi) dengan tombol Salin. --}}
<div {{ $attributes->merge(['class' => 'min-w-0']) }}
     x-data="{
        kode() { return this.$refs.kode.textContent.trim(); },
        salin() {
            navigator.clipboard?.writeText(this.kode())
                .then(() => $store.toasts.tampil(@js($label.' disalin')))
                .catch(() => $store.toasts.tampil(@js($label.' tidak dapat disalin'), '#E8AC45'));
        },
     }">
    <div class="wt-eyebrow">{{ $label }}</div>
    <div class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-2">
        <span x-ref="kode" @class(['font-display font-extrabold tabular-nums', 'text-[30px] tracking-[.16em]' => $besar, 'text-xl tracking-[.12em]' => ! $besar]) data-kode-tampil>{{ $kode }}</span>
        <span class="flex gap-1.5">
            <button type="button" @click="salin()" class="inline-flex h-8 pointer-coarse:h-11 items-center gap-1.5 rounded-full border border-cream-300 bg-cream-50 px-3 text-[13px] font-semibold text-brown-800 hover:bg-cream-200 sm:text-[12px]">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                Salin
            </button>
        </span>
    </div>
    {{ $slot }}
    @if ($catatan)
        <p class="mb-0 mt-2 text-xs leading-relaxed text-ink-500">{{ $catatan }}</p>
    @endif
</div>
