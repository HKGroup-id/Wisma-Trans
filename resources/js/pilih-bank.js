/*
 * Pilihan bank tujuan pengembalian dana (resources/views/components/tamu/pilih-bank.blade.php): tombol berlogo, panel
 * dengan pencarian (nama pendek atau nama lengkap, mis. "rakyat" menemukan BRI), dan navigasi keyboard
 * (panah, Enter, Escape). Nilai dikirim lewat input tersembunyi; induk diberi tahu lewat event "bank-dipilih".
 * Fungsi murni diuji tanpa browser (tests/js/pilih-bank.test.mjs).
 */

/** Huruf kecil tanpa tanda baca, untuk pencarian. */
export function rapikan(teks) {
    return String(teks ?? '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
}

/** Bank yang cocok dengan kata kunci: semua kata harus ada di nama atau nama lengkap. */
export function saringBank(daftar, kata) {
    const cari = rapikan(kata).split(' ').filter(Boolean);

    return daftar.filter((b) => cari.every((k) => rapikan(`${b.kode} ${b.nama}`).includes(k)));
}

/** Indeks berikutnya untuk panah atas/bawah (berhenti di ujung). */
export function indeksBerikut(i, jumlah, tombol) {
    if (jumlah === 0) return -1;
    if (tombol === 'ArrowDown') return Math.min(jumlah - 1, i + 1);
    if (tombol === 'ArrowUp') return Math.max(0, i - 1);
    if (tombol === 'Home') return 0;
    if (tombol === 'End') return jumlah - 1;

    return i;
}

/** cfg: { daftar: [{ kode, nama, logo, inisial }], nilai } */
export function pilihBank(cfg) {
    return {
        daftar: cfg.daftar,
        nilai: cfg.nilai ?? '',
        buka: false,
        kata: '',
        aktif: -1,

        get hasil() {
            return saringBank(this.daftar, this.kata);
        },

        get terpilih() {
            return this.daftar.find((b) => b.kode === this.nilai) ?? null;
        },

        bukaPanel() {
            this.buka = true;
            this.kata = '';
            this.aktif = Math.max(0, this.hasil.findIndex((b) => b.kode === this.nilai));
            this.$nextTick(() => {
                this.$refs.cari?.focus();
                this.gulirAktif();
            });
        },

        tutup(fokus = true) {
            if (!this.buka) return;
            this.buka = false;
            if (fokus) this.$nextTick(() => this.$refs.tombol?.focus());
        },

        pilih(kode) {
            this.nilai = kode;
            this.$dispatch('bank-dipilih', kode);
            this.tutup();
        },

        ketik() {
            this.aktif = this.hasil.length ? 0 : -1;
        },

        tombolCari(e) {
            if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(e.key)) {
                e.preventDefault();
                this.aktif = indeksBerikut(this.aktif, this.hasil.length, e.key);
                this.gulirAktif();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (this.hasil[this.aktif]) this.pilih(this.hasil[this.aktif].kode);
            } else if (e.key === 'Escape') {
                e.preventDefault();
                this.tutup();
            } else if (e.key === 'Tab') {
                this.tutup(false);
            }
        },

        gulirAktif() {
            this.$nextTick(() => this.$refs.daftar?.querySelector(`[data-indeks="${this.aktif}"]`)?.scrollIntoView({ block: 'nearest' }));
        },
    };
}
