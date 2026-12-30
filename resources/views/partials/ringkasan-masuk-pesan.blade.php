{{-- Ringkasan pilihan kamar di jendela masuk/daftar (konteks 'pesan'); isinya dari server (RingkasanMasukPesan::susun), bukan dihitung di sini --}}
<template x-if="pesan && ringkasan">
    <div class="flex flex-none items-center justify-between gap-3 rounded-lg border border-cream-300 bg-cream-200 px-3.5 py-2.5 max-md:rounded-[14px] max-md:border-[rgba(242,235,220,.14)] max-md:bg-[rgba(255,253,246,.05)]" data-ringkasan-masuk>
        <div class="min-w-0">
            <div class="truncate text-[13px] font-semibold text-ink-900 max-md:text-[#FFFDF6]" x-text="ringkasan.kamar"></div>
            <div class="truncate text-xs text-ink-500 max-md:text-[rgba(242,235,220,.62)]" x-text="ringkasan.rincian"></div>
        </div>
        <div class="flex-none font-display text-[15px] font-extrabold tabular-nums text-clay-600 max-md:text-[#E2B48A]" x-text="ringkasan.total"></div>
    </div>
</template>
{{-- Ringkasan pengajuan instansi (konteks 'instansi'/'instansi-kirim', MasukInstansi::ringkasan): tanpa uang muka --}}
<template x-if="instansi && ringkasan">
    <div class="flex-none rounded-lg border border-cream-300 bg-cream-200 px-3.5 py-2.5 max-md:rounded-[14px] max-md:border-[rgba(242,235,220,.14)] max-md:bg-[rgba(255,253,246,.05)]" data-ringkasan-masuk-instansi>
        <div x-show="ringkasan.instansi" class="truncate text-[13px] font-semibold text-ink-900 max-md:text-[#FFFDF6]" x-text="ringkasan.instansi"></div>
        <div class="truncate text-xs text-ink-500 max-md:text-[rgba(242,235,220,.62)]" x-text="ringkasan.rincian"></div>
        <div class="mt-0.5 text-xs font-semibold text-status-available max-md:text-[#A9D3A0]" x-text="ringkasan.catatan"></div>
    </div>
</template>
