@props([
    // Teks kecil di kiri (mis. "Laundry kiloan") dan nilai tebal di bawahnya (mis. "Rp15.000 / kg")
    'label' => null,
    'nilai' => null,
    'href' => null,
    'tombol' => null,
    // Selektor elemen pemicu: bilah muncul setelah elemen ini lewat ke atas layar
    'pemicu',
    // Selektor elemen penutup (opsional): bilah disembunyikan selama elemen ini terlihat
    'penutup' => null,
    // Atribut tambahan untuk tautan tombol (HTML mentah dari kode kita, mis. SewaAula::klikMasuk())
    'atributTombol' => '',
])
{{-- Bilah bawah tetap terlihat, hanya di HP (< sm). Ruang bawah footer: body.wt-ada-bilah di app.css.
     Saat tersembunyi bilah di-inert supaya tidak bisa difokus. --}}
<div x-data="{ lewat: false, tutup: false }"
     x-init="(() => {
         document.body.classList.add('wt-ada-bilah');
         const a = document.querySelector(@js($pemicu));
         // Root diperluas jauh ke bawah: pemicu hanya tidak berpotongan bila sudah lewat ke atas layar, jadi lompatan gulir pun terdeteksi
         if (a) new IntersectionObserver(([e]) => { lewat = ! e.isIntersecting }, { rootMargin: '0px 0px 100000px 0px' }).observe(a);
         const z = @js($penutup) ? document.querySelector(@js($penutup)) : null;
         if (z) new IntersectionObserver(([e]) => { tutup = e.isIntersecting }).observe(z);
     })()"
     :inert="! (lewat && ! tutup)"
     :class="lewat && ! tutup ? 'translate-y-0 opacity-100' : 'pointer-events-none translate-y-4 opacity-0'"
     x-cloak class="fixed inset-x-3 bottom-[calc(12px+env(safe-area-inset-bottom))] z-30 transition duration-300 ease-out motion-reduce:translate-y-0 motion-reduce:transition-none sm:hidden"
     data-bilah-bawah>
    {{-- Isi lain lewat slot (mis. Kontak: lingkaran WT dan tombol WhatsApp); bawaan: label, nilai, dan tombol sand --}}
    @if ($slot->isNotEmpty())
        <div class="flex items-center justify-between gap-3 rounded-2xl bg-brown-900 py-2.5 pl-3 pr-2.5 shadow-wt-lg">{{ $slot }}</div>
    @else
    <div class="flex items-center justify-between gap-3 rounded-2xl bg-brown-900 py-2.5 pl-5 pr-2.5 shadow-wt-lg">
        <div class="min-w-0">
            <div class="font-display text-[10.5px] font-semibold uppercase tracking-[.2em] sm:text-[10px] text-sand-300">{{ $label }}</div>
            <div class="mt-0.5 font-display text-[17px] font-extrabold leading-tight tabular-nums text-cream-50">{{ $nilai }}</div>
        </div>
        <a href="{{ $href }}" {!! $atributTombol !!}
           class="inline-flex h-11 flex-none items-center gap-2 rounded-xl bg-sand-300 px-5 font-display text-xs font-bold uppercase tracking-[.16em] text-brown-900 hover:bg-cream-500 hover:text-brown-900 hover:no-underline">
            {{ $tombol }}<span aria-hidden="true">→</span>
        </a>
    </div>
    @endif
</div>
