@props(['untuk', 'maks'])
{{-- Penghitung karakter di bawah isian bebas (catatan, permintaan khusus): "120/500", merah saat mendekati batas. --}}
<span x-data="{ n: 0, init() { const el = document.getElementById(@js($untuk)); if (! el) return; const hitung = () => this.n = el.value.length; el.addEventListener('input', hitung); hitung(); } }"
      {{ $attributes->merge(['class' => 'block text-right text-xs tabular-nums']) }}
      :class="n > {{ (int) $maks }} * .9 ? 'text-status-dirty' : 'text-ink-500'" aria-live="polite" data-hitung-karakter="{{ $untuk }}">
    <span x-text="n">0</span>/{{ (int) $maks }}
</span>
