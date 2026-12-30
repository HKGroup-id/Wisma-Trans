{{-- Bilah "Anda sedang offline" (atas) dan toast koneksi/sesi (bawah) untuk layout tamu dan staf; diisi resources/js/koneksi.js --}}
<div x-data="{ offline: ! navigator.onLine }" @online.window="offline = false" @offline.window="offline = true">
    <div x-show="offline" x-cloak x-transition.opacity
         class="fixed inset-x-0 top-0 {{ ($tamu ?? false) ? 'z-[70]' : 'z-[1100]' }} bg-ink-900 px-4 py-1.5 text-center text-xs font-semibold tracking-[.02em] text-cream-50" role="status" data-bilah-offline>
        Anda sedang offline
    </div>
</div>
<div x-data x-show="$store.koneksi.pesan" x-cloak x-transition.opacity
     class="fixed inset-x-4 bottom-4 {{ ($tamu ?? false) ? 'z-[70]' : 'z-[1100]' }} mx-auto flex max-w-[480px] items-center gap-3 rounded-lg bg-brown-900 py-3 pl-4 pr-2 text-sm text-cream-50 shadow-wt-lg sm:bottom-6"
     role="alert" data-toast-koneksi>
    <span class="min-w-0 flex-1 leading-snug" x-text="$store.koneksi.pesan"></span>
    <button type="button" x-show="$store.koneksi.tombol" @click="$store.koneksi.jalankan()" x-text="$store.koneksi.tombol"
            class="h-9 flex-none rounded border-0 bg-clay-500 px-3.5 font-display text-[11px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600"></button>
    <button type="button" @click="$store.koneksi.tutup()" aria-label="Tutup"
            class="flex h-9 w-9 flex-none items-center justify-center rounded-full border-0 bg-transparent text-cream-50/80 hover:bg-[rgba(242,235,220,.12)]">
        <x-tamu.ikon nama="tutup" ukuran="16" />
    </button>
</div>
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.store('koneksi', {
            pesan: '',
            tombol: '',
            aksi: null,
            tampil(pesan, tombol = '', aksi = null) { this.pesan = pesan; this.tombol = tombol; this.aksi = aksi; },
            tutup() { this.pesan = ''; this.tombol = ''; this.aksi = null; },
            jalankan() { const aksi = this.aksi; this.tutup(); aksi?.(); },
        });
    });
</script>
