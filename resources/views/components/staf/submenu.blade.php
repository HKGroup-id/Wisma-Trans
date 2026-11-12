@props(['anak', 'lencana' => []])
{{-- Daftar submenu bergaris cabang: garis tegak turun dari ikon grup, tiap item disambung lengkung kecil.
     Garis tegak berhenti di tengah item terakhir. Warnanya solid (setara krem 18% di atas cokelat sidebar)
     supaya bagian garis yang bertumpuk tidak tampak lebih terang.
     lencana: angka per kunci Denyut::LENCANA saat dirender; resources/js/denyut.js memperbaruinya ([data-lencana]). --}}
<div {{ $attributes->merge(['class' => 'flex flex-col']) }}>
    @foreach ($anak as $item)
        <div class="relative pb-0.5 pl-4">
            @unless ($loop->last)
                <span class="absolute inset-y-0 left-0 border-l border-[#6B5544]" aria-hidden="true"></span>
            @endunless
            <span class="absolute left-0 top-0 h-[calc(50%-1px)] w-2.5 rounded-bl-md border-b border-l border-[#6B5544]" aria-hidden="true"></span>
            <a href="{{ $item['url'] }}"
               @class(['flex items-center gap-2 rounded px-3 py-[7px] text-[13px] hover:no-underline pointer-coarse:py-3',
                   'bg-[rgba(242,235,220,.16)] font-semibold text-cream-50' => $item['aktif'],
                   'text-[rgba(242,235,220,.66)] hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50' => ! $item['aktif']])
               @if ($item['aktif']) aria-current="page" @endif>
                <span class="min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
                @if ($kunci = $item['lencana'] ?? null)
                    @php $n = (int) ($lencana[$kunci] ?? 0); @endphp
                    <span data-lencana="{{ $kunci }}" @if ($n < 1) hidden @endif
                          class="min-w-5 flex-none rounded-full bg-clay-500 px-1.5 text-center text-[11px] font-bold leading-5 tabular-nums text-cream-50">{{ $n > 99 ? '99+' : $n }}</span>
                @endif
            </a>
        </div>
    @endforeach
</div>
