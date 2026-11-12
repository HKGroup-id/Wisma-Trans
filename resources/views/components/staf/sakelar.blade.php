@props(['i', 'nama'])
{{-- Sakelar Aktif/Nonaktif di baris tabel data master: langsung tersimpan (dataMaster.sakelar), toast dengan Urungkan 5 detik --}}
<label class="inline-flex min-h-11 cursor-pointer items-center gap-2.5" data-sakelar-aktif>
    <button type="button" role="switch" :aria-checked="baris[{{ $i }}].aktif.toString()" aria-label="Aktif {{ $nama }}" @click="sakelar({{ $i }})" :disabled="!!baris[{{ $i }}].memproses"
            class="relative inline-flex h-6 w-11 flex-none items-center rounded-full border-0 p-0 transition-colors disabled:cursor-wait disabled:opacity-60"
            :class="baris[{{ $i }}].aktif ? 'bg-status-available' : 'bg-cream-400'">
        <span class="inline-block h-5 w-5 rounded-full bg-white shadow-wt-xs transition-transform" :class="baris[{{ $i }}].aktif ? 'translate-x-[22px]' : 'translate-x-0.5'"></span>
    </button>
    <span class="text-[13px] font-medium" :class="baris[{{ $i }}].aktif ? 'text-status-available' : 'text-ink-500'" x-text="baris[{{ $i }}].aktif ? 'Aktif' : 'Nonaktif'"></span>
</label>
