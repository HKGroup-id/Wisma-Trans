@props([
    'items' => [],     // [['kunci' => ..., 'label' => ..., 'jumlah' => ?int, 'penting' => bool, 'aksi' => 'ekspresi wire:click'], ...]
    'aktif' => null,   // kunci tab yang aktif
    'label' => null,   // aria-label daftar tab
])
{{-- Tab bergaris bawah (laptop, sm ke atas): tab aktif bergaris clay 3px; bisa digeser mendatar di layar sempit --}}
<div {{ $attributes->merge(['class' => 'overflow-x-auto border-b border-cream-300 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden']) }}>
    <div role="tablist" @if ($label) aria-label="{{ $label }}" @endif class="flex min-w-max gap-[22px]">
        @foreach ($items as $t)
            @php
                $kunci = (string) $t['kunci'];
                $on = $kunci === (string) $aktif;
                $jumlah = $t['jumlah'] ?? null;
                $penting = (bool) ($t['penting'] ?? false);
            @endphp
            <button type="button" role="tab" aria-selected="{{ $on ? 'true' : 'false' }}" @if (! empty($t['aksi'])) wire:click="{{ $t['aksi'] }}" @endif data-tab="{{ $kunci }}"
                    @class(['-mb-px flex items-center gap-1.5 whitespace-nowrap border-0 border-b-[3px] bg-transparent px-0 pb-2.5 pt-3 text-[14px] pointer-coarse:min-h-11',
                        'border-clay-500 font-semibold text-ink-900' => $on, 'border-transparent text-ink-500 hover:text-ink-900' => ! $on])>
                {{ $t['label'] }}
                @if ($jumlah !== null)
                    <span @class(['rounded-full px-1.5 text-[11px] font-semibold tabular-nums',
                        'bg-brown-800 text-cream-50' => $on,
                        'bg-[rgba(212,81,74,.12)] text-status-dirty' => ! $on && $penting,
                        'bg-cream-200 text-ink-500' => ! $on && ! $penting])>{{ $jumlah }}</span>
                @endif
            </button>
        @endforeach
    </div>
</div>
