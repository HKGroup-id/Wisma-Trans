/*
 * Gulir ke galat pertama (layout tamu dan staf, lewat app.js). Galat = elemen [data-error] (pesan galat) atau
 * [aria-invalid="true"] (isian), diurutkan menurut posisinya di halaman. Isian yang terkait pesan galat (lewat
 * aria-describedby, atau isian di label/[data-isian] yang sama) yang digulir dan difokuskan; galat tanpa isian
 * (misalnya galat kamar di Ringkasan) menggulir ke pesannya. Bagian yang tertutup (details, accordion Alpine) dibuka
 * dulu lewat event "wt-buka-bagian". Tanpa animasi bila pengguna memilih prefers-reduced-motion.
 *
 * Dijalankan:
 * - saat halaman dimuat bila ada galat (formulir biasa yang dikembalikan dengan $errors);
 * - setelah permintaan Livewire selesai (hook "commit" Livewire 4, callback succeed berjalan setelah morph) bila ada galat
 *   validasi dan permintaannya kiriman formulir/tombol, atau galatnya bertambah atau berubah. Pembaruan wire:model saja
 *   (misalnya validasi saat blur) tidak menggulir.
 * Fungsi murni diuji tanpa browser (tests/js/gulir-ke-error.test.mjs).
 */

const PEMILIH = '[data-error], [aria-invalid="true"]';
const ISIAN = 'input:not([type=hidden]), select, textarea';

/** Galat dari snapshot Livewire (memo.errors) menjadi teks pembanding, misalnya "hp:Nomor tidak valid|nama:Isi nama". */
export function sidikGalat(errors) {
    if (!errors || typeof errors !== 'object') return '';

    return Object.keys(errors).sort().map((k) => `${k}:${[].concat(errors[k]).join('/')}`).join('|');
}

/**
 * Perlu menggulir setelah permintaan Livewire: ada galat, dan permintaannya kiriman (submit/klik tombol baru saja) atau
 * galatnya berbeda dari sebelum permintaan dan permintaan itu memanggil aksi.
 */
export function perluGulir({ sebelum, sesudah, adaAksi, baruKirim }) {
    if (!sesudah) return false;
    if (baruKirim) return true;

    return adaAksi && sesudah !== sebelum;
}

/** Urutkan elemen menurut posisinya di dokumen. */
export function urutkanPosisi(daftar) {
    // 4 = Node.DOCUMENT_POSITION_FOLLOWING: b sesudah a
    return [...daftar].sort((a, b) => (a === b ? 0 : a.compareDocumentPosition(b) & 4 ? -1 : 1));
}

/** Isian untuk sebuah pesan galat: yang menunjuknya lewat aria-describedby, atau isian di label/[data-isian] yang sama. */
function isianUntuk(pesan) {
    if (pesan.id) {
        const tunjuk = document.querySelector(`[aria-describedby~="${CSS.escape(pesan.id)}"]`);
        if (tunjuk) return tunjuk;
    }
    const wadah = pesan.closest('label, [data-isian]');

    return wadah?.querySelector(ISIAN) ?? null;
}

let nomor = 0;

/** Tautkan pesan galat ke isiannya: aria-invalid="true" dan aria-describedby (bila server belum memasangnya). */
export function tautkanGalat(akar = document) {
    akar.querySelectorAll('[data-error]').forEach((pesan) => {
        const isian = isianUntuk(pesan);
        if (!isian) return;
        if (!pesan.id) pesan.id = `galat-isian-${++nomor}`;
        isian.setAttribute('aria-invalid', 'true');
        const ada = (isian.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
        if (!ada.includes(pesan.id)) isian.setAttribute('aria-describedby', [...ada, pesan.id].join(' '));
    });
}

function tersembunyi(el) {
    return !el.getClientRects().length;
}

/** Buka bagian tertutup di atas elemen: <details>, lalu event "wt-buka-bagian" untuk accordion/tab Alpine. */
function bukaBagian(el) {
    let dibuka = false;
    for (let p = el.parentElement; p; p = p.parentElement) {
        if (p.tagName === 'DETAILS' && !p.open) {
            p.open = true;
            dibuka = true;
        }
    }
    if (tersembunyi(el)) {
        el.dispatchEvent(new CustomEvent('wt-buka-bagian', { bubbles: true }));
        dibuka = true;
    }

    return dibuka;
}

function gulir(el) {
    const halus = !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    el.scrollIntoView({ behavior: halus ? 'smooth' : 'auto', block: 'center' });
    if (el.matches(`${ISIAN}, button, [tabindex]`)) el.focus({ preventScroll: true });
}

/** Elemen tujuan untuk galat: isian (bila pesan punya isian) atau pesannya sendiri. */
function tujuan(el) {
    return el.matches('[data-error]') ? (isianUntuk(el) ?? el) : el;
}

/** Gulir ke galat pertama di dalam akar; kunci (opsional) memilih galat isian tertentu, misalnya 'hp'. */
export function gulirKeGalat(akar = document, kunci = null) {
    tautkanGalat(akar);
    const daftar = kunci
        ? [...akar.querySelectorAll(`[data-error="${CSS.escape(kunci)}"]`)]
        : urutkanPosisi(akar.querySelectorAll(PEMILIH));
    const pertama = daftar[0];
    if (!pertama) return false;
    const el = tujuan(pertama);
    // Bagian yang baru dibuka butuh waktu untuk tampil (x-collapse)
    if (bukaBagian(el)) {
        setTimeout(() => gulir(el), 220);
    } else {
        gulir(el);
    }

    return true;
}

let kirimTerakhir = 0;

export function pasangGulirKeError() {
    // Kiriman formulir, tombol submit, atau tombol [data-kirim] (aksi simpan lewat wire:click): galat yang sama pun digulir
    // lagi supaya tombol tidak terlihat diam. Tombol lain (stepper, tab) tidak.
    document.addEventListener('submit', () => { kirimTerakhir = Date.now(); }, true);
    document.addEventListener('click', (e) => {
        const b = e.target.closest?.('button, [data-kirim]');
        if (b && (b.hasAttribute('data-kirim') || (b.type === 'submit' && b.form))) kirimTerakhir = Date.now();
    }, true);

    // Tautan di ringkasan galat: <button data-gulir-error="hp">
    document.addEventListener('click', (e) => {
        const t = e.target.closest?.('[data-gulir-error]');
        if (!t) return;
        e.preventDefault();
        gulirKeGalat(document, t.getAttribute('data-gulir-error') || null);
    });

    const muat = () => {
        tautkanGalat();
        if (document.querySelector(PEMILIH)) gulirKeGalat();
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', muat);
    } else {
        muat();
    }

    document.addEventListener('livewire:init', () => {
        window.Livewire.hook('commit', ({ component, commit, succeed }) => {
            const sebelum = sidikGalat(component.snapshot?.memo?.errors);
            const adaAksi = (commit?.calls ?? []).length > 0;
            const baruKirim = Date.now() - kirimTerakhir < 2000;
            // Saat succeed berjalan (setelah render), snapshot baru sudah digabung ke komponen
            succeed(() => {
                const sesudah = sidikGalat(component.snapshot?.memo?.errors);
                tautkanGalat(component.el);
                if (perluGulir({ sebelum, sesudah, adaAksi, baruKirim })) {
                    kirimTerakhir = 0;
                    // Galat pertama di seluruh halaman (galat Ringkasan bisa di luar elemen komponen); fokus setelah morph selesai
                    requestAnimationFrame(() => gulirKeGalat(document));
                }
            });
        });
    });
}
