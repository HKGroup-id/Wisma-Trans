@props(['versi' => 'staf'])
{{--
    Konfirmasi keluar akun bersama (panel staf dan situs tamu). Dibuka dengan $dispatch('konfirmasi-keluar'),
    boleh membawa { kembali: elemen } sebagai tujuan fokus setelah ditutup bila tombol asal ikut tersembunyi (misalnya di dropdown).
    Tombol Keluar mengirim form POST logout (dengan CSRF) lalu nonaktif supaya tidak terkirim dua kali.
--}}
<div x-data="{
         buka: false,
         proses: false,
         asal: null,
         cadangan: null,
         bukaModal(e) {
             this.asal = document.activeElement;
             this.cadangan = e.detail?.kembali || null;
             this.proses = false;
             this.buka = true;
             this.$nextTick(() => this.$refs.batal.focus());
         },
         tutup() {
             if (this.proses || !this.buka) return;
             this.buka = false;
             const tujuan = [this.asal, this.cadangan].find((el) => el && el.isConnected && el.offsetParent !== null);
             this.$nextTick(() => tujuan?.focus());
         },
         kunciFokus(e) {
             const daftar = [...this.$refs.kotak.querySelectorAll('button:not([disabled])')];
             if (!daftar.length) return;
             const i = daftar.indexOf(document.activeElement);
             const n = e.shiftKey ? (i <= 0 ? daftar.length - 1 : i - 1) : (i === -1 || i === daftar.length - 1 ? 0 : i + 1);
             daftar[n].focus();
         },
         keluar() {
             if (this.proses) return;
             this.proses = true;
             this.$refs.form.submit();
         },
     }"
     @konfirmasi-keluar.window="bukaModal($event)"
     @keydown.escape.window="buka && (tutup(), $event.stopPropagation())"
     x-show="buka" x-cloak
     @class(['fixed inset-0 flex items-end justify-center sm:items-center sm:p-4', 'z-[60]' => $versi === 'tamu', 'z-[390]' => $versi !== 'tamu']) data-konfirmasi-keluar="{{ $versi }}">
    <div @click="tutup()" class="absolute inset-0 bg-[rgba(43,33,26,.45)] backdrop-blur-[2px]" aria-hidden="true"></div>
    {{-- Gaya ringkas rata tengah: ikon keluar, judul, satu kalimat; Batal (tombol teks) dan Keluar (utama) sama lebar --}}
    <div x-ref="kotak" role="dialog" aria-modal="true" aria-labelledby="judul-konfirmasi-keluar" aria-describedby="isi-konfirmasi-keluar"
         @keydown.tab.prevent="kunciFokus($event)"
         class="relative max-h-[90dvh] w-full overflow-y-auto animate-wt-fade rounded-t-3xl bg-white px-6 pb-[max(24px,env(safe-area-inset-bottom))] pt-7 text-center shadow-wt-lg sm:max-w-[340px] sm:rounded-3xl sm:pb-6">
        <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-[#F3ECE1] text-[#2B211A]" aria-hidden="true" data-ikon-keluar>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></svg>
        </span>
        <h2 id="judul-konfirmasi-keluar" class="m-0 mt-4 font-sans text-xl font-semibold normal-case leading-snug tracking-normal text-[#2B211A]">Keluar dari akun</h2>
        <p id="isi-konfirmasi-keluar" class="mb-0 mt-1.5 text-sm leading-relaxed text-[#8C7764]">Apakah Anda yakin ingin keluar dari akun Anda?</p>
        <form x-ref="form" method="POST" action="{{ route('logout') }}" @submit.prevent="keluar()" class="mt-6 grid grid-cols-2 gap-2">
            @csrf
            <button type="button" x-ref="batal" @click="tutup()" :disabled="proses"
                    class="inline-flex h-11 items-center justify-center rounded-xl border-0 bg-transparent px-4 text-sm font-semibold text-brown-800 transition-colors hover:bg-[#F5F0E8] disabled:opacity-50"
                    data-batal-keluar>Batal</button>
            <button type="submit" :disabled="proses"
                    class="inline-flex h-11 items-center justify-center rounded-xl border-0 bg-[#2B211A] px-4 text-sm font-semibold text-white transition-opacity hover:opacity-90 disabled:cursor-wait disabled:opacity-70"
                    data-ya-keluar><span x-text="proses ? 'Keluar...' : 'Keluar'">Keluar</span></button>
        </form>
    </div>
</div>
