{{-- Alur setelah pesanan laundry dikirim (formulir Pesan laundry): 3 langkah vertikal, langkah 1 terisi.
     $alur = [[judul, keterangan], ...] disusun di pesan-laundry menurut jenis tamu. --}}
<div class="rounded-2xl border border-cream-300 bg-cream-100 p-4" data-alur-laundry>
    <h3 class="m-0 font-display text-[13px] font-extrabold uppercase tracking-[.08em] text-ink-900">Setelah pesanan dikirim</h3>
    <ol class="m-0 mt-3.5 list-none p-0">
        @foreach ($alur as $i => [$judulLangkah, $ketLangkah])
            <li class="relative flex gap-3 {{ $loop->last ? '' : 'pb-4' }}">
                @unless ($loop->last)
                    <span class="absolute bottom-0 left-[11px] top-6 w-px bg-cream-400" aria-hidden="true"></span>
                @endunless
                <span @class(['relative flex h-6 w-6 flex-none items-center justify-center rounded-full border-[1.5px] border-brown-800 text-[12px] font-extrabold',
                    'bg-brown-800 text-cream-50' => $loop->first, 'bg-cream-100 text-brown-800' => ! $loop->first]) aria-hidden="true">{{ $i + 1 }}</span>
                <div class="min-w-0 pt-0.5">
                    <div class="text-[13px] font-bold leading-snug text-ink-900">{{ $judulLangkah }}</div>
                    <div class="mt-0.5 text-[12px] leading-snug text-ink-500">{{ $ketLangkah }}</div>
                </div>
            </li>
        @endforeach
    </ol>
</div>
