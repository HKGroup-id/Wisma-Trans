@props(['ringkas' => false])
{{-- Lencana rekomendasi chef (services.is_recommended): ikon topi chef dalam lingkaran clay muda. Ringkas = ikon saja
     dengan title/aria-label, untuk ruang sempit. --}}
@if ($ringkas)
    <span {{ $attributes->merge(['class' => 'inline-flex h-5 w-5 flex-none items-center justify-center rounded-full bg-[rgba(181,113,74,.16)] text-clay-600']) }}
          role="img" title="Rekomendasi Chef" aria-label="Rekomendasi Chef" data-lencana-chef>
        <x-tamu.ikon nama="topi-chef-isi" ukuran="12" />
    </span>
@else
    <span {{ $attributes->merge(['class' => 'inline-flex flex-none items-center gap-1 rounded-full bg-[rgba(181,113,74,.12)] py-0.5 pl-0.5 pr-2 font-display text-[10.5px] font-bold uppercase tracking-[.12em] sm:text-[9px] text-clay-600']) }} data-lencana-chef>
        <span class="flex h-4 w-4 items-center justify-center rounded-full bg-[rgba(181,113,74,.18)]" aria-hidden="true"><x-tamu.ikon nama="topi-chef-isi" ukuran="11" /></span>
        Rekomendasi Chef
    </span>
@endif
