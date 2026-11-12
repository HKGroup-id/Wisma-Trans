/*
 * Pilihan metode bayar berbentuk accordion (resources/views/components/pilih-metode-bayar.blade.php), dipakai di
 * halaman pesan kamar, halaman bayar reservasi/pesanan/laundry, dan checkout Resto. Hanya satu kelompok terbuka.
 * Metode terpilih dikirim ke induk lewat event "metode-dipilih" (detail = kode metode) dan, bila cfg.wire diisi,
 * langsung ke properti Livewire itu. Pilihan terakhir disimpan di localStorage dan hanya dipakai lagi bila masih aktif.
 * Fungsi murni di atas diuji tanpa browser (tests/js/pilih-metode-bayar.test.mjs).
 */
export const KUNCI_SIMPAN = 'wt.metode-bayar';

/**
 * Metode awal: isian sebelumnya dari server, lalu pilihan tersimpan, lalu metode bawaan (QRIS); semuanya hanya bila
 * masih aktif. Tanpa ketiganya tidak ada yang terpilih.
 */
export function metodeAwal(awal, tersimpan, aktif, bawaan = '') {
    for (const m of [awal, tersimpan, bawaan]) {
        if (m && aktif.includes(m)) return m;
    }

    return '';
}

/** Kelompok yang terbuka: kelompok metode terpilih; tanpa pilihan, kelompok bawaan (E-wallet & QRIS) bila tampil. */
export function kelompokAwal(metode, kelompok, bawaan) {
    const g = kelompok.find((k) => k.metode.includes(metode));
    if (g) return g.kunci;

    return kelompok.some((k) => k.kunci === bawaan) ? bawaan : (kelompok[0]?.kunci ?? '');
}

/** Ubin berikutnya untuk tombol panah (berputar), dari daftar ubin yang terlihat. */
export function ubinBerikut(daftar, sekarang, tombol) {
    const maju = tombol === 'ArrowRight' || tombol === 'ArrowDown';
    const i = daftar.indexOf(sekarang);

    return daftar[(i + (maju ? 1 : -1) + daftar.length) % daftar.length];
}

function bacaSimpanan() {
    try {
        return localStorage.getItem(KUNCI_SIMPAN) || '';
    } catch {
        return ''; // mode privat atau penyimpanan diblokir
    }
}

/**
 * cfg: { awal, aktif: [kode], kelompok: [{ kunci, metode: [kode] }], kelompokAwal, bawaan, nama: {kode: nama pendek},
 *        petunjuk: {kode: teks}, tersembunyi: [kode di balik "Tampilkan bank lain"], wire }
 */
export function pilihMetodeBayar(cfg) {
    return {
        terpilih: '',
        terbuka: '',
        semuaBank: false,

        init() {
            this.terpilih = metodeAwal(cfg.awal, bacaSimpanan(), cfg.aktif, cfg.bawaan);
            this.terbuka = kelompokAwal(this.terpilih, cfg.kelompok, cfg.kelompokAwal);
            this.semuaBank = cfg.tersembunyi.includes(this.terpilih);
            // Ditunda agar pendengar event di induk sudah terpasang
            if (this.terpilih) this.$nextTick(() => this.kabari());
        },

        get kelompokTerpilih() {
            return cfg.kelompok.find((k) => k.metode.includes(this.terpilih))?.kunci ?? '';
        },

        nama(k) {
            return cfg.nama[k] ?? '';
        },

        petunjuk(k) {
            return cfg.petunjuk[k] ?? '';
        },

        buka(g) {
            this.terbuka = this.terbuka === g ? '' : g;
        },

        // Event "wt-buka-bagian" dari gulir-ke-error.js: buka kelompok tempat isian galat berada (dan daftar bank lain)
        bukaUntuk(el) {
            const g = el.closest('[data-kelompok-metode]')?.getAttribute('data-kelompok-metode');
            if (g) this.terbuka = g;
            if (el.closest('[data-bank-lain]')) this.semuaBank = true;
        },

        pilih(k) {
            if (!cfg.aktif.includes(k)) return;
            this.terpilih = k;
            if (cfg.tersembunyi.includes(k)) this.semuaBank = true;
            try {
                localStorage.setItem(KUNCI_SIMPAN, k);
            } catch {
                // mode privat
            }
            this.kabari();
        },

        kabari() {
            if (cfg.wire) this.$wire[cfg.wire] = this.terpilih;
            this.$dispatch('metode-dipilih', this.terpilih);
        },

        // Satu ubin per kelompok bisa difokus dengan Tab (roving tabindex): yang terpilih, atau ubin pertama
        tabUbin(g, k, pertama) {
            return (this.kelompokTerpilih === g ? this.terpilih === k : k === pertama) ? 0 : -1;
        },

        panah(e) {
            if (!['ArrowRight', 'ArrowLeft', 'ArrowDown', 'ArrowUp'].includes(e.key)) return;
            e.preventDefault();
            const ubin = [...e.currentTarget.querySelectorAll('[role="radio"]')].filter((u) => u.offsetParent !== null);
            const tujuan = ubinBerikut(ubin, e.target.closest('[role="radio"]'), e.key);
            if (!tujuan) return;
            tujuan.focus();
            this.pilih(tujuan.dataset.metode);
        },
    };
}
