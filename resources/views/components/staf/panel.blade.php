@props(['nama', 'lebar' => 'w-[480px]', 'bisaTambah' => true, 'ringkas' => false, 'subjudul' => null, 'labelSimpan' => 'Simpan', 'tolakSimpan' => null])
{{--
    Panel formulir yang muncul dari kanan. $nama dipakai di judul: "Tambah kamar" / "Ubah kamar".
    ringkas: modal kecil di tengah (lebar maks 420px, di ponsel lembar dari bawah) untuk formulir 1–3 isian.
    Esc dan klik latar menutup, fokus otomatis ke isian pertama (dataMaster.bukaPanel), Enter menyimpan.
    Panel samping: subjudul (teks kecil di bawah judul), labelSimpan, tolakSimpan (ekspresi Alpine; benar = tombol simpan mati).
--}}
@if ($ringkas)
<div x-show="buka" x-cloak @keydown.escape.window="buka && tutup()" class="fixed inset-0 z-[345] flex items-end justify-center sm:items-center sm:p-4" data-modal-ringkas>
    <div @click="tutup()" x-show="buka" x-transition.opacity class="absolute inset-0 bg-[rgba(43,33,26,.45)] backdrop-blur-[2px]" aria-hidden="true"></div>
    <div x-ref="panel" x-show="buka" role="dialog" aria-modal="true" aria-labelledby="panel-judul"
         x-transition:enter="transition duration-200 ease-wt" x-transition:enter-start="translate-y-6 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
         class="relative flex max-h-[90dvh] w-full flex-col rounded-t-2xl bg-white pb-[env(safe-area-inset-bottom)] shadow-wt-lg sm:max-w-[420px] sm:rounded-2xl">
        <form @submit.prevent="kirim($el)" novalidate class="flex min-h-0 flex-1 flex-col">
            @csrf
            <div class="flex flex-none items-center gap-3 px-6 pt-5">
                <h2 id="panel-judul" class="m-0 min-w-0 flex-1 font-sans text-lg font-semibold normal-case tracking-normal text-[#2B211A]"
                    x-text="(sedangUbah ? 'Ubah ' : 'Tambah ') + @js($nama)"></h2>
            </div>
            <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-6 py-4">
                {{ $slot }}
            </div>
            <div class="flex flex-none flex-col-reverse gap-2 px-6 pb-5 sm:flex-row sm:justify-end">
                <button type="button" @click="tutup()" class="h-11 rounded-xl border border-[#E5DACB] bg-white px-5 text-[13.5px] font-medium text-[#2B211A] hover:bg-[#F5F0E8]">Batal</button>
                <button type="submit" :disabled="proses" x-text="proses ? 'Menyimpan…' : 'Simpan'"
                        class="h-11 rounded-xl border-0 bg-[#2B211A] px-6 text-[13.5px] font-semibold text-[#FAF7F2] hover:bg-[#3D3027] disabled:cursor-wait disabled:opacity-60">Simpan</button>
            </div>
        </form>
    </div>
</div>
@else
<div x-show="buka" x-cloak @click="tutup()" x-transition.opacity class="fixed inset-0 z-[340] bg-[rgba(62,42,28,.30)]"></div>
<aside x-ref="panel" x-show="buka" x-cloak @keydown.escape.window="buka && tutup()"
       x-transition:enter="transition duration-200 ease-wt" x-transition:enter-start="translate-x-8 opacity-0" x-transition:enter-end="translate-x-0 opacity-100"
       x-transition:leave="transition duration-150 ease-wt" x-transition:leave-start="opacity-100" x-transition:leave-end="translate-x-8 opacity-0"
       role="dialog" aria-modal="true" aria-labelledby="panel-judul"
       class="fixed inset-y-0 right-0 z-[345] flex {{ $lebar }} max-w-full flex-col border-l pb-[env(safe-area-inset-bottom)] sm:max-w-[94vw] border-cream-300 bg-cream-50 shadow-wt-lg">
    <form @submit.prevent="{{ $tolakSimpan ? '!('.$tolakSimpan.') && ' : '' }}kirim($el)" novalidate class="flex min-h-0 flex-1 flex-col">
        @csrf
        <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-6 py-4">
            <div class="min-w-0 flex-1">
                <div id="panel-judul" class="font-display text-[17px] font-extrabold uppercase leading-tight tracking-[.04em]"
                     x-text="(sedangUbah ? 'Ubah ' : 'Tambah ') + @js($nama)"></div>
                @if ($subjudul)<div class="mt-0.5 text-[12px] sm:text-[13px] text-ink-500" data-panel-subjudul>{{ $subjudul }}</div>@endif
            </div>
            <button type="button" @click="tutup()" class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 flex-none items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200" aria-label="Tutup">
                <x-staf.ikon nama="tutup" ukuran="16" />
            </button>
        </div>
        <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-6 py-5">
            {{ $slot }}
        </div>
        <div class="flex flex-none gap-2 border-t border-cream-300 px-6 py-4">
            <button type="submit" :disabled="proses{{ $tolakSimpan ? ' || !!('.$tolakSimpan.')' : '' }}" x-text="proses ? 'Menyimpan…' : @js($labelSimpan)" data-panel-simpan
                    class="h-11 flex-1 rounded border-0 bg-clay-500 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:cursor-wait disabled:opacity-70">{{ $labelSimpan }}</button>
            <button type="button" @click="tutup()" class="h-11 rounded border border-cream-300 bg-transparent px-5 text-[13px] text-brown-800 hover:bg-cream-200">Batal</button>
        </div>
    </form>
</aside>
@endif
