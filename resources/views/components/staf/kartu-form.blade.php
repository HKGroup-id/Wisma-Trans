@props(['judul', 'keterangan' => null])
{{-- Kartu kelompok isian di halaman formulir data master (gaya sama dengan halaman Pengaturan) --}}
<section {{ $attributes->merge(['class' => 'rounded-2xl border border-[#EEE6DA] bg-white']) }}>
    <header class="border-b border-[#EEE6DA] px-5 py-4 sm:px-6">
        <h3 class="m-0 font-sans text-base font-semibold normal-case tracking-normal text-[#2B211A]">{{ $judul }}</h3>
        @if ($keterangan)
            <p class="m-0 mt-0.5 text-[13px] text-[#8C7764]">{{ $keterangan }}</p>
        @endif
    </header>
    <div class="divide-y divide-[#F1EBE1]">
        {{ $slot }}
    </div>
</section>
