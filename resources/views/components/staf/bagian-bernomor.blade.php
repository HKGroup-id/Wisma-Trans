@props([
    'nomor',          // nomor urut bagian (1, 2, ...)
    'judul',          // judul bagian
])
{{-- Bagian bernomor formulir panjang staf (panel Setujui / Reservasi instansi langsung): lingkaran nomor + judul, isi di bawahnya --}}
<section {{ $attributes->merge(['class' => 'min-w-0 rounded-[20px] border border-cream-300 bg-cream-50 p-4 sm:p-5']) }} data-bagian-bernomor="{{ $nomor }}">
    <div class="mb-4 flex items-center gap-2.5">
        <span class="flex h-[26px] w-[26px] flex-none items-center justify-center rounded-full bg-brown-900 text-[12px] font-bold leading-none text-cream-50 tabular-nums" aria-hidden="true">{{ $nomor }}</span>
        <h3 class="m-0 font-display text-[15px] font-extrabold leading-tight text-ink-900">{{ $judul }}</h3>
    </div>
    {{ $slot }}
</section>
