/*
 * Cegah aksi ganda di tampilan (layout tamu dan staf, lewat app.js). Lapisan ini hanya kenyamanan: server tetap mengunci
 * aksinya (App\Support\KunciAksi, TokenSekali), karena klik ganda bisa lolos dari peramban.
 *
 * - Formulir biasa (POST, bukan Livewire/Alpine yang sudah mencegah kiriman bawaan): kiriman kedua dibatalkan, tombol
 *   submit dinonaktifkan setelah data formulir disusun (supaya nilai tombol pengirim tetap ikut), dan teksnya diganti
 *   data-proses bila ada. Aktif lagi saat halaman dipulihkan dari cache tombol kembali, atau setelah BATAS_MS untuk
 *   respons yang tidak berpindah halaman (misalnya unduhan). Formulir bertanda data-tanpa-kunci dilewati.
 * - Livewire 4 menandai elemen pemicu aksi dengan data-loading selama permintaan berjalan: klik kedua (termasuk Enter
 *   berulang pada tombol yang terfokus) diabaikan. Gaya spinner-nya di app.css.
 */

export const BATAS_MS = 15000;

const TOMBOL = 'button[type=submit], button:not([type]), input[type=submit]';

/** Formulir yang dikunci skrip ini: POST biasa yang belum dicegah penangan lain. */
export function perluDikunci(form, dicegah) {
    if (dicegah || !form || form.tagName !== 'FORM') return false;
    if (form.hasAttribute('data-tanpa-kunci') || form.target === '_blank') return false;

    return (form.getAttribute('method') || 'get').toLowerCase() === 'post';
}

function tombolForm(form) {
    const luar = form.id ? [...document.querySelectorAll(`[form="${CSS.escape(form.id)}"]`)] : [];

    return [...form.querySelectorAll(TOMBOL), ...luar.filter((el) => el.matches(TOMBOL))];
}

function kunci(form, pengirim) {
    tombolForm(form).forEach((b) => {
        b.disabled = true;
        b.setAttribute('aria-busy', 'true');
    });
    if (pengirim?.dataset?.proses) {
        pengirim.dataset.teksAsli = pengirim.innerHTML;
        pengirim.textContent = pengirim.dataset.proses;
    }
}

export function lepas(form) {
    delete form.dataset.mengirim;
    tombolForm(form).forEach((b) => {
        b.disabled = false;
        b.removeAttribute('aria-busy');
        if (b.dataset.teksAsli !== undefined) {
            b.innerHTML = b.dataset.teksAsli;
            delete b.dataset.teksAsli;
        }
    });
}

export function pasangKunciKirim() {
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!perluDikunci(form, e.defaultPrevented)) return;
        if (form.dataset.mengirim) {
            e.preventDefault();
            return;
        }
        form.dataset.mengirim = '1';
        const pengirim = e.submitter;
        // Setelah data formulir disusun: tombol yang dinonaktifkan sebelum itu tidak ikut terkirim
        setTimeout(() => kunci(form, pengirim), 0);
        setTimeout(() => form.isConnected && lepas(form), BATAS_MS);
    });

    // Kembali ke halaman ini lewat tombol kembali (bfcache): formulir bisa dipakai lagi
    window.addEventListener('pageshow', (e) => {
        if (e.persisted) document.querySelectorAll('form[data-mengirim]').forEach(lepas);
    });

    // Livewire: tombol atau tautan yang sedang memproses aksi tidak bisa ditekan lagi
    document.addEventListener('click', (e) => {
        const el = e.target.closest?.('[data-loading]');
        if (el && el.matches('button, a, [role=button], input[type=submit]')) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);
}
