@props([
    'id',
    'judul',
    'acara' => 'buka-modal',  // dibuka dengan $dispatch(acara, { id, asal: $el }); fokus kembali ke "asal" saat ditutup
    'lebar' => 'max-w-[560px]',
    'lembar' => false,         // di HP tampil sebagai lembar dari bawah layar
    'terbuka' => false,        // sudah terbuka saat halaman dimuat (misalnya formulir di dalamnya ditolak server)
])
{{--
    Modal halaman tamu (kebijakan, detail menginap). Dipindahkan ke <body> supaya tidak terpotong kartu sticky.
    Tutup: tombol X, klik di luar, atau Esc; Tab tidak keluar dari modal selama terbuka. Atribut lain dipasang di lapisan modal.
    Slot "kaki" (opsional): baris tombol di bawah isi yang bergulir; di dalamnya tutup() menutup modal.
--}}
<div x-data="{
        buka: @js((bool) $terbuka),
        asal: null,
        dialog() { return document.getElementById(@js($id.'-dialog')); },
        bukaModal(d) {
            if ((d?.id ?? @js($id)) !== @js($id)) return;
            this.asal = d?.asal ?? document.activeElement;
            this.buka = true;
            this.$nextTick(() => this.dialog()?.focus());
        },
        tutup() {
            if (! this.buka) return;
            this.buka = false;
            this.$nextTick(() => this.asal?.focus());
        },
        jebak(e) {
            const bisa = [...this.dialog().querySelectorAll('button, [href], [tabindex]:not([tabindex=\'-1\'])')].filter((el) => el.offsetParent !== null);
            if (! bisa.length) return;
            const awal = bisa[0], akhir = bisa[bisa.length - 1];
            if (e.shiftKey && (document.activeElement === awal || document.activeElement === this.dialog())) { e.preventDefault(); akhir.focus(); }
            else if (! e.shiftKey && document.activeElement === akhir) { e.preventDefault(); awal.focus(); }
        },
     }"
     x-on:{{ $acara }}.window="bukaModal($event.detail)"
     {{-- Ditutup dari server, misalnya Livewire $this->dispatch('tutup-modal', id: ...) setelah berhasil menyimpan --}}
     @tutup-modal.window="($event.detail?.id ?? null) === @js($id) && tutup()"
     @keydown.escape.window="buka && tutup()"
     x-effect="document.documentElement.style.overflow = buka ? 'hidden' : ''">
    <template x-teleport="body">
        <div x-show="buka" x-cloak x-transition.opacity.duration.150ms {{ $attributes->merge(['class' => 'fixed inset-0 z-[60] flex justify-center '.($lembar ? 'items-end sm:items-center sm:p-4' : 'items-center p-4')]) }}>
            <div class="absolute inset-0 bg-[rgba(40,27,18,.55)]" @click="tutup()" aria-hidden="true"></div>
            <div id="{{ $id }}-dialog" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-judul" @keydown.tab="jebak($event)"
                 @class(['relative flex w-full flex-col overflow-hidden bg-cream-50 shadow-wt-lg outline-none', $lebar,
                     'max-h-[calc(100dvh-32px)] rounded-2xl' => ! $lembar,
                     'max-h-[92dvh] rounded-t-2xl sm:max-h-[calc(100dvh-32px)] sm:rounded-2xl' => $lembar])>
                <div class="flex flex-none items-start gap-3 border-b border-cream-300 px-5 py-4 sm:px-6">
                    <h2 id="{{ $id }}-judul" class="m-0 min-w-0 flex-1 pt-1 text-[17px] font-bold leading-snug text-ink-900">{{ $judul }}</h2>
                    <button type="button" @click="tutup()" aria-label="Tutup"
                            class="flex h-9 w-9 flex-none items-center justify-center rounded-full border-0 bg-cream-200 pointer-coarse:h-11 pointer-coarse:w-11 text-brown-800 hover:bg-cream-300">
                        <x-tamu.ikon nama="tutup" ukuran="16" />
                    </button>
                </div>

                <div class="min-h-0 flex-1 overflow-y-auto px-5 pb-6 pt-5 text-sm leading-relaxed text-ink-900 sm:px-6">
                    {{ $slot }}
                </div>
                @isset($kaki)
                    <div class="flex-none border-t border-cream-300 bg-cream-50 px-5 pb-[max(16px,env(safe-area-inset-bottom))] pt-4 sm:px-6">{{ $kaki }}</div>
                @endisset
            </div>
        </div>
    </template>
</div>
