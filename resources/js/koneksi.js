/*
 * Koneksi dan sesi (layout tamu dan staf, lewat app.js), bersama partials/koneksi (bilah offline dan toast bawah):
 * - Permintaan Livewire gagal karena jaringan (Livewire 4: status 503 tanpa isi): toast "Koneksi terputus…" dengan tombol
 *   Coba lagi yang mengulang klik/kiriman terakhir, bukan halaman error penuh.
 * - Sesi kedaluwarsa (419): toast "Halaman sudah terlalu lama dibuka…" dengan tombol Muat ulang, menggantikan dialog
 *   confirm() bawaan Livewire. Isian yang sudah diketik disimpan di sessionStorage lalu dipulihkan setelah dimuat ulang
 *   (hanya isian yang masih kosong; sandi, berkas, dan token tidak pernah disimpan).
 * Fungsi kumpulkan/pulihkan diuji tanpa browser (tests/js/koneksi.test.mjs).
 */

export const PESAN_PUTUS = 'Koneksi terputus. Periksa internet lalu coba lagi.';
export const PESAN_SESI = 'Halaman sudah terlalu lama dibuka. Muat ulang halaman lalu coba lagi.';

const AWALAN = 'wt-isian:';
const LEWATI_JENIS = ['hidden', 'password', 'file', 'submit', 'button', 'reset', 'image'];
const LEWATI_NAMA = ['_token', '_sekali', '_method'];

/** Isian halaman yang bisa dipulihkan: kunci = id (atau radio:name / name), nilai = teks atau status centang. */
export function kumpulkanIsian(daftar) {
    const hasil = {};
    for (const el of daftar) {
        const nama = el.id || el.name;
        if (!nama || LEWATI_JENIS.includes(el.type) || LEWATI_NAMA.includes(el.name)) continue;
        if (el.type === 'radio') {
            if (el.checked && el.name) hasil['radio:' + el.name] = el.value;
        } else if (el.type === 'checkbox') {
            hasil[nama] = el.checked;
        } else if (el.value !== '') {
            hasil[nama] = el.value;
        }
    }

    return hasil;
}

/**
 * Kembalikan isian ke elemen yang ditemukan cari(kunci) / cariRadio(name, value). Teks hanya diisi bila isiannya masih
 * kosong (nilai dari server didahulukan). Mengembalikan elemen yang diubah, supaya pemanggil memicu event input/change.
 */
export function pulihkanIsian(isi, cari, cariRadio) {
    const diubah = [];
    for (const [kunci, nilai] of Object.entries(isi || {})) {
        if (kunci.startsWith('radio:')) {
            const el = cariRadio(kunci.slice(6), nilai);
            if (el && !el.checked) { el.checked = true; diubah.push(el); }
            continue;
        }
        const el = cari(kunci);
        if (!el || LEWATI_JENIS.includes(el.type)) continue;
        if (el.type === 'checkbox') {
            if (el.checked !== nilai) { el.checked = nilai; diubah.push(el); }
        } else if (el.value === '') {
            el.value = nilai;
            diubah.push(el);
        }
    }

    return diubah;
}

function kunciHalaman() {
    return AWALAN + location.pathname + location.search;
}

function simpan() {
    try {
        sessionStorage.setItem(kunciHalaman(), JSON.stringify(kumpulkanIsian(document.querySelectorAll('input, textarea, select'))));
    } catch { /* penyimpanan peramban tidak tersedia: muat ulang saja */ }
}

function pulihkan() {
    let isi = null;
    try {
        isi = JSON.parse(sessionStorage.getItem(kunciHalaman()) || 'null');
        sessionStorage.removeItem(kunciHalaman());
    } catch { return; }
    if (!isi) return;
    const diubah = pulihkanIsian(isi,
        (k) => document.getElementById(k) || document.querySelector(`[name="${CSS.escape(k)}"]`),
        (nama, nilai) => document.querySelector(`input[type=radio][name="${CSS.escape(nama)}"][value="${CSS.escape(nilai)}"]`));
    // wire:model dan x-model membaca event input/change
    diubah.forEach((el) => {
        el.dispatchEvent(new Event('input', { bubbles: true }));
        el.dispatchEvent(new Event('change', { bubbles: true }));
    });
}

function toast(pesan, tombol, aksi) {
    window.Alpine?.store('koneksi')?.tampil(pesan, tombol, aksi);
}

export function pasangKoneksi() {
    // Elemen yang terakhir memicu aksi Livewire, untuk tombol Coba lagi
    let terakhir = null;
    document.addEventListener('click', (e) => {
        const el = e.target.closest?.('[wire\\:click], button[type=submit], button:not([type])');
        if (el?.closest('[wire\\:id]')) terakhir = el;
    }, true);
    document.addEventListener('submit', (e) => {
        if (e.target.closest?.('[wire\\:id]')) terakhir = e.submitter || e.target;
    }, true);
    const ulangi = () => {
        if (!terakhir?.isConnected) return;
        terakhir.tagName === 'FORM' ? terakhir.requestSubmit() : terakhir.click();
    };

    document.addEventListener('livewire:init', () => {
        window.Livewire.hook('request', ({ fail }) => {
            fail(({ status, content, preventDefault }) => {
                if (status === 419) {
                    preventDefault();
                    toast(PESAN_SESI, 'Muat ulang', () => { simpan(); location.reload(); });
                } else if (status === 503 && content === null) {
                    // Gagal di jaringan (tanpa respons server)
                    preventDefault();
                    toast(PESAN_PUTUS, 'Coba lagi', ulangi);
                }
            });
        });
    });

    // Livewire menolak promise aksi yang gagal (jaringan, 419) dengan objek { status, body, json, errors }: sudah dijelaskan
    // toast di atas, jadi tidak perlu tercatat sebagai galat tak tertangani di konsol
    window.addEventListener('unhandledrejection', (e) => {
        const r = e.reason;
        if (r && typeof r === 'object' && !(r instanceof Error) && 'status' in r && 'json' in r) e.preventDefault();
    });

    // Kembali online: toast koneksi putus tidak perlu lagi
    window.addEventListener('online', () => {
        const s = window.Alpine?.store('koneksi');
        if (s?.pesan === PESAN_PUTUS) s.tutup();
    });

    // Setelah Livewire/Alpine siap memasang wire:model
    window.addEventListener('load', () => setTimeout(pulihkan, 0));
}
