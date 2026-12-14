/*
 * Pantau status di halaman tamu (status reservasi, pesanan makanan, laundry, Pesanan saya). Elemen
 * [data-pantau-status] membawa url endpoint versi ringan, versi awal, dan butir status awal (JSON kunci => kalimat).
 * Tiap 5 detik (atau data-jeda dalam ms, misalnya Pesanan saya 10 detik) selama tab terlihat dan online, endpoint ditanya;
 * respons boleh membawa aktif: false (tidak ada pesanan aktif lagi) untuk menghentikan pemantauan. Bila versinya berubah:
 * - halaman dimuat ulang dan kalimat status yang berubah tampil sebagai toast ("Pesanan Anda sedang dimasak.");
 * - bila tamu sedang mengetik atau dialog terbuka, cukup tampil bilah "Status diperbarui · Muat ulang".
 * Halaman pembayaran yang sudah punya pemeriksaan sendiri (x-bayar-online) tidak memasang elemen ini.
 */
const JEDA_BAWAAN = 5000;

/** Jeda pemantauan (ms) dari data-jeda; tidak sah atau kurang dari 1 detik memakai bawaan 5 detik. */
export function jedaPantau(nilai) {
    const n = Number(nilai);

    return Number.isFinite(n) && n >= 1000 ? n : JEDA_BAWAAN;
}
const KUNCI_TOAST = 'wt-toast-setelah-muat';

/** Kalimat butir yang berubah atau baru. */
export function pesanBerubah(lama, kini) {
    return Object.entries(kini || {}).filter(([k, v]) => (lama || {})[k] !== v).map(([, v]) => v);
}

function sibuk() {
    const el = document.activeElement;
    const mengetik = el && (el.isContentEditable || ['TEXTAREA', 'SELECT'].includes(el.tagName)
        || (el.tagName === 'INPUT' && !['button', 'submit', 'checkbox', 'radio', 'reset'].includes(el.type)));
    const dialog = [...document.querySelectorAll('[aria-modal="true"], dialog[open]')].some((d) => d.offsetParent !== null || d.getClientRects().length);

    return mengetik || dialog;
}

function bilah() {
    if (document.getElementById('bilah-status-baru')) return;
    const el = document.createElement('div');
    el.id = 'bilah-status-baru';
    el.setAttribute('role', 'status');
    el.className = 'fixed inset-x-4 bottom-4 z-[320] mx-auto flex max-w-md items-center gap-3 rounded-lg border border-cream-300 bg-cream-50 px-4 py-3 text-sm text-ink-900 shadow-wt-lg';
    el.innerHTML = '<span class="flex-1">Status diperbarui.</span>'
        + '<button type="button" class="h-9 rounded bg-clay-500 px-4 text-[13px] font-semibold text-cream-50 hover:bg-clay-600">Muat ulang</button>';
    el.querySelector('button').addEventListener('click', () => location.reload());
    document.body.appendChild(el);
}

export function pasangPantauStatus() {
    // Toast dari pemuatan ulang sebelumnya
    let simpanan = null;
    try {
        simpanan = JSON.parse(sessionStorage.getItem(KUNCI_TOAST) || 'null');
        sessionStorage.removeItem(KUNCI_TOAST);
    } catch { /* penyimpanan diblokir */ }
    if (simpanan?.length) {
        document.addEventListener('alpine:initialized', () => simpanan.forEach((t) => window.Alpine.store('toasts')?.tampil(t, '#5C9E67', 6000)));
    }

    const el = document.querySelector('[data-pantau-status]');
    if (!el) return;
    const url = el.dataset.pantauStatus;
    const JEDA = jedaPantau(el.dataset.jeda);
    let versi = el.dataset.versi;
    let butir = {};
    try { butir = JSON.parse(el.dataset.butir || '{}'); } catch { /* tanpa butir */ }
    let timer = null;
    let selesai = false;

    const jadwal = () => {
        clearTimeout(timer);
        if (!selesai && !document.hidden && navigator.onLine) timer = setTimeout(cek, JEDA);
    };

    async function cek() {
        clearTimeout(timer);
        if (selesai || document.hidden || !navigator.onLine) return;
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (!res.ok || !(res.headers.get('content-type') || '').includes('json')) {
                // Izin lihat kedaluwarsa atau tautan tidak berlaku lagi: berhenti diam-diam
                if (res.status !== 429) selesai = true;
            } else {
                const data = await res.json();
                if (data.versi === versi && data.aktif === false) {
                    // Tidak ada pesanan aktif lagi: berhenti memantau
                    selesai = true;

                    return;
                }
                if (data.versi !== versi) {
                    const pesan = pesanBerubah(butir, data.butir);
                    versi = data.versi;
                    butir = data.butir || {};
                    if (sibuk()) {
                        bilah();
                    } else {
                        try { sessionStorage.setItem(KUNCI_TOAST, JSON.stringify(pesan.length ? pesan.slice(0, 2) : ['Status pesanan diperbarui.'])); } catch { /* abaikan */ }
                        selesai = true;
                        location.reload();

                        return;
                    }
                }
            }
        } catch { /* jaringan putus sesaat */ }
        jadwal();
    }

    document.addEventListener('visibilitychange', () => (document.hidden ? clearTimeout(timer) : cek()));
    window.addEventListener('online', () => cek());
    window.addEventListener('offline', () => clearTimeout(timer));
    jadwal();
}
