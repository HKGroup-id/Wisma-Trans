/*
 * Pengukuran skala tampilan HP (font, line-height, tinggi elemen) per jenis elemen.
 *
 *   php tools/responsive/siapkan.php --sumber=ta_5     (salin data ke wisma_trans_test, akun contoh tiap peran)
 *   node tools/responsive/ukur-hp.mjs [--label=sebelum] [--ukuran=360,390,1280] [--foto]
 *
 * Membuka halaman tamu (masuk sebagai customer; /login sebagai tamu tanpa akun) dan staf di tiap lebar, lalu
 * mengelompokkan elemen yang terlihat: judul hero/halaman/bagian/kartu, teks isi, teks bantuan, label isian,
 * isian, tombol, chip, eyebrow, angka besar, navigasi. Hasil: storage/app/responsive/ukur-hp-{label}.json
 * (ringkasan per jenis + pelanggaran terhadap skala target HP) dan foto storage/app/responsive/ukur-{label}/.
 * Jangan dijalankan bersamaan dengan php artisan test (sama-sama memakai wisma_trans_test).
 */
import { spawn, spawnSync } from 'node:child_process';
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { chromium } from 'playwright-core';

const AKAR = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const KELUARAN = join(AKAR, 'storage', 'app', 'responsive');
const PORT = 8123;
const arg = (k) => process.argv.find((a) => a.startsWith(`--${k}=`))?.split('=')[1];
const label = arg('label') ?? 'sebelum';
const lebar = (arg('ukuran') ?? '360,390').split(',').map(Number);
const foto = process.argv.includes('--foto');
const { akun } = JSON.parse(readFileSync(join(KELUARAN, 'rute.json'), 'utf8'));

export const HALAMAN = [
    ['tamu', 'beranda', '/'], ['tamu', 'kamar', '/kamar'], ['tamu', 'resto', '/resto'], ['tamu', 'laundry', '/laundry'], ['tamu', 'pesan-laundry', '/laundry/pesan'],
    ['tamu', 'aula', '/aula'], ['tamu', 'ajukan-aula', '/aula/ajukan'], ['tamu', 'kontak', '/kontak'], ['tanpa-akun', 'masuk', '/login'], ['tanpa-akun', 'daftar', '/register'],
    ['tamu', 'pesanan-saya', '/pesanan-saya'],
    ['manager', 'dashboard', '/staf'], ['manager', 'daftar-reservasi', '/staf/reservasi'], ['manager', 'pengajuan-instansi', '/staf/pengajuan-instansi'],
    ['manager', 'instansi-langsung', '/staf/pengajuan-instansi?langsung=1'],
    ['front_office', 'reservasi-langsung', '/staf/reservasi-langsung'], ['front_office', 'check-in', '/staf/check-in'], ['front_office', 'check-out', '/staf/check-out'],
    ['manager', 'housekeeping', '/staf/housekeeping/pembagian'], ['manager', 'laporan', '/staf/laporan/pendapatan'], ['manager', 'detail-reservasi', '/staf/reservasi/RSV-0316'],
];

// Skala target HP (< 640px): [font maks, tinggi maks] (null = tidak dibatasi)
export const TARGET = {
    hero: [22, null], 'judul-halaman': [18, null], 'judul-bagian': [15, null], 'judul-kartu': [14, null], 'teks-isi': [13.5, null],
    bantuan: [11.5, null], label: [12, null], eyebrow: [10, null], chip: [11, null], 'angka-besar': [18, null], tombol: [13, 42],
    isian: [16, 40], navigasi: [13.5, null],
};
/* Kotak HP: padding kartu 12–14px, radius kartu 16px (maks), padding samping halaman 14px */
export const TARGET_KOTAK = { padKartu: 14, radiusKartu: 16, padHalaman: 14 };

/* Dijalankan di halaman: kelompokkan elemen terlihat yang punya teks langsung (isian: semua yang terlihat). */
function kumpulkan() {
    const hasil = [];
    /* Jumlah baris teks sebenarnya (puncak kotak baris berbeda) dan teks yang terpotong elipsis/overflow */
    const barisTeks = (e) => { const puncak = new Set(); for (const n of e.childNodes) { if (n.nodeType !== 3 || !n.textContent.trim()) continue; const r = document.createRange(); r.selectNodeContents(n); for (const k of r.getClientRects()) if (k.width > 1) puncak.add(Math.round(k.top)); } return puncak.size || 1; };
    const terpotong = (e) => { for (let x = e, i = 0; x && i < 3; x = x.parentElement, i++) { const g = getComputedStyle(x); if ((g.overflow !== 'visible' || g.textOverflow === 'ellipsis' || g.webkitLineClamp !== 'none') && (x.scrollWidth > x.clientWidth + 1 || (g.webkitLineClamp !== 'none' && x.scrollHeight > x.clientHeight + 1))) return true; } return false; };
    const terlihat = (e) => { const r = e.getBoundingClientRect(); const s = getComputedStyle(e); return r.width > 1 && r.height > 1 && s.visibility !== 'hidden' && s.opacity !== '0' && !e.closest('.sr-only, [hidden]'); };
    const teksLangsung = (e) => [...e.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim().length > 1);
    const kelas = (e) => (typeof e.className === 'string' ? e.className : '').replace(/\s+/g, ' ').slice(0, 140);
    const latar = (e) => { const b = getComputedStyle(e).backgroundColor; return b && b !== 'rgba(0, 0, 0, 0)' && b !== 'transparent'; };
    const abu = (e) => { const m = getComputedStyle(e).color.match(/\d+(\.\d+)?/g)?.map(Number) ?? [0, 0, 0]; const [r, g, b] = m; return Math.max(r, g, b) - Math.min(r, g, b) < 60 && r > 90 && r < 200; };
    const tombolDari = (e) => e.closest('button, a.wt-btn, a.wt-btn-outline, [role="button"], a[class*="h-"], a[class*="rounded"]');
    const lihat = new Set();
    for (const e of document.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), select, textarea')) {
        if (!terlihat(e)) continue;
        const s = getComputedStyle(e);
        hasil.push({ jenis: 'isian', font: parseFloat(s.fontSize), lh: s.lineHeight, tinggi: Math.round(e.getBoundingClientRect().height), teks: e.placeholder || e.name || e.tagName, kelas: kelas(e) });
    }
    for (const e of document.querySelectorAll('body *')) {
        if (['SCRIPT', 'STYLE', 'SVG', 'PATH', 'OPTION', 'INPUT', 'SELECT', 'TEXTAREA'].includes(e.tagName.toUpperCase()) || !teksLangsung(e) || !terlihat(e)) continue;
        const s = getComputedStyle(e);
        const font = parseFloat(s.fontSize);
        const teks = e.textContent.trim().replace(/\s+/g, ' ').slice(0, 40);
        const nav = e.closest('nav, aside, [data-laci-akun], [role="menu"], [data-menu-akun]');
        const t = tombolDari(e);
        let jenis;
        const tag = e.tagName;
        if (t && lihat.has(t)) continue;
        if (nav && (e.closest('a, button'))) jenis = 'navigasi';
        else if (t && (latar(t) || parseFloat(getComputedStyle(t).borderTopWidth) > 0) && t.getBoundingClientRect().height >= 26 && t.getBoundingClientRect().height <= 64) { jenis = 'tombol'; lihat.add(t); }
        else if (/^H1$/.test(tag)) jenis = font >= 26 || e.closest('section[class*="bg-brown"], [data-hero]') ? 'hero' : 'judul-halaman';
        else if (/^H2$/.test(tag)) jenis = 'judul-bagian';
        else if (/^H[3-6]$/.test(tag)) jenis = 'judul-kartu';
        else if (e.closest('.wt-field-label') || (tag === 'SPAN' && e.parentElement?.tagName === 'LABEL' && e === e.parentElement.firstElementChild && font <= 14)) jenis = 'label';
        else if (s.textTransform === 'uppercase' && font <= 12.5) jenis = 'eyebrow';
        else if (/inline-flex/.test(s.display) && parseFloat(s.borderTopLeftRadius) >= 8 && e.getBoundingClientRect().height <= 30 && latar(e)) jenis = 'chip';
        else if (font >= 17 && (/Rp|\d/.test(teks)) && teks.length <= 20) jenis = 'angka-besar';
        else if (font >= 17 && /^(DIV|P|SPAN|STRONG|A)$/.test(tag) && parseInt(s.fontWeight) >= 700) jenis = 'judul-kartu';
        else if (font <= 13 && abu(e)) jenis = 'bantuan';
        else jenis = 'teks-isi';
        const kotak = (t && jenis === 'tombol') ? t : e;
        hasil.push({ jenis, font, lh: s.lineHeight, tinggi: Math.round(kotak.getBoundingClientRect().height), teks, kelas: kelas(e) || kelas(e.parentElement), kelasTombol: jenis === 'tombol' ? kelas(t) : undefined, baris: barisTeks(e), terpotong: terpotong(e) });
    }
    /* Kartu: kotak berbingkai dan bersudut (lebar > 200px) — padding kiri dan radius; halaman: padding samping <main> */
    for (const e of document.querySelectorAll('main *, body > div *')) {
        if (!terlihat(e)) continue;
        const s = getComputedStyle(e);
        const r = e.getBoundingClientRect();
        if (r.width < 200 || parseFloat(s.borderTopWidth) < 1 || parseFloat(s.borderTopLeftRadius) < 10 || e.matches('input, select, textarea, button, a')) continue;
        hasil.push({ jenis: 'kartu', font: parseFloat(s.fontSize), pad: parseFloat(s.paddingLeft), radius: parseFloat(s.borderTopLeftRadius), tinggi: Math.round(r.height), teks: e.textContent.trim().replace(/\s+/g, ' ').slice(0, 40), kelas: kelas(e) });
    }
    const main = document.querySelector('main');
    if (main) hasil.push({ jenis: 'halaman', font: 0, pad: parseFloat(getComputedStyle(main).paddingLeft), tinggi: 0, teks: 'main', kelas: kelas(main) });
    const kepala = document.querySelector('header');
    if (kepala) hasil.push({ jenis: 'kepala', font: 0, tinggi: Math.round(kepala.getBoundingClientRect().height), teks: 'header', kelas: kelas(kepala) });
    return hasil;
}

const server = spawn('php', [join(AKAR, 'tools', 'responsive', 'serve.php'), String(PORT)], { cwd: AKAR, stdio: 'ignore', windowsHide: true });
const matikan = () => { try { process.platform === 'win32' ? spawnSync('taskkill', ['/pid', String(server.pid), '/T', '/F']) : server.kill(); } catch {} };
process.on('exit', matikan);
const basis = `http://127.0.0.1:${PORT}`;
for (let i = 0; i < 60; i++) { try { if ((await fetch(basis + '/kontak')).ok) break; } catch {} await new Promise((r) => setTimeout(r, 500)); }

const browser = await chromium.launch({ channel: 'chrome' });
const semua = {};
const dirFoto = join(KELUARAN, `ukur-${label}`);
if (foto) mkdirSync(dirFoto, { recursive: true });
try {
    for (const w of lebar) {
        const hp = w < 640;
        const konteks = {};
        for (const [peran, nama, url] of HALAMAN) {
            const kunci = peran === 'tanpa-akun' ? 'tanpa-akun' : (peran === 'tamu' ? 'customer' : peran);
            if (!konteks[kunci]) {
                konteks[kunci] = await browser.newContext({ viewport: { width: w, height: hp ? (w === 390 ? 844 : 800) : 800 }, isMobile: hp, hasTouch: hp, deviceScaleFactor: 1 });
                if (kunci !== 'tanpa-akun') {
                    const p = await konteks[kunci].newPage();
                    await p.goto(basis + '/kontak');
                    await p.evaluate(async (email) => { const token = document.querySelector('meta[name=csrf-token]').content;
                        await fetch('/login', { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ login: email, password: 'password' }) }); }, akun[kunci]);
                    await p.close();
                }
            }
            const p = await konteks[kunci].newPage();
            await p.goto(basis + url, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {});
            await p.waitForTimeout(400);
            await p.evaluate(() => document.querySelectorAll('[data-toast], [role="status"].fixed').forEach((e) => e.remove()));
            const data = await p.evaluate(kumpulkan);
            const ukuranLebar = await p.evaluate(() => [document.documentElement.scrollWidth, document.documentElement.clientWidth]);
            semua[`${w}|${nama}`] = { peran, url, lebar: ukuranLebar, elemen: data };
            if (foto) await p.screenshot({ path: join(dirFoto, `${w}-${nama}.png`), fullPage: true });
            await p.close();
        }
        for (const k of Object.values(konteks)) await k.close();
    }
} finally { await browser.close(); matikan(); }

/* Ringkasan per jenis (HP saja) dan pelanggaran terhadap target */
const ringkas = {};
const langgar = [];
for (const [kunci, h] of Object.entries(semua)) {
    const [w, nama] = kunci.split('|');
    if (Number(w) >= 640) continue;
    for (const e of h.elemen) {
        const r = (ringkas[e.jenis] ??= { jumlah: 0, font: {}, tinggi: {}, lebih: 0 });
        r.jumlah++; r.font[e.font] = (r.font[e.font] ?? 0) + 1;
        if (['tombol', 'isian', 'chip'].includes(e.jenis)) r.tinggi[e.tinggi] = (r.tinggi[e.tinggi] ?? 0) + 1;
        if (e.pad !== undefined) { r.pad ??= {}; r.pad[e.pad] = (r.pad[e.pad] ?? 0) + 1; }
        if (e.radius !== undefined) { r.radius ??= {}; r.radius[e.radius] = (r.radius[e.radius] ?? 0) + 1; }
        if (e.jenis === 'kepala') r.tinggi[e.tinggi] = (r.tinggi[e.tinggi] ?? 0) + 1;
        if (['kartu', 'halaman', 'kepala'].includes(e.jenis)) {
            const lebihPad = e.pad !== undefined && e.pad > (e.jenis === 'halaman' ? TARGET_KOTAK.padHalaman : TARGET_KOTAK.padKartu) + 0.5 ? e.pad : 0;
            const lebihRadius = e.radius !== undefined && e.radius > TARGET_KOTAK.radiusKartu + 0.5 ? e.radius : 0;
            if (lebihPad || lebihRadius) { r.lebih++; langgar.push({ w: Number(w), halaman: nama, jenis: e.jenis, pad: e.pad, radius: e.radius, teks: e.teks, kelas: e.kelas }); }
            continue;
        }
        const [fMaks, tMaks] = TARGET[e.jenis] ?? [null, null];
        const lebihFont = fMaks !== null && e.jenis !== 'isian' && e.font > fMaks + 0.25 ? e.font - fMaks : 0;
        const lebihTinggi = tMaks !== null && e.tinggi > tMaks + 1 ? e.tinggi - tMaks : 0;
        if (lebihFont || lebihTinggi) { r.lebih++; langgar.push({ w: Number(w), halaman: nama, jenis: e.jenis, font: e.font, tinggi: e.tinggi, lebihFont, lebihTinggi, teks: e.teks, kelas: e.kelasTombol ?? e.kelas }); }
    }
}
writeFileSync(join(KELUARAN, `ukur-hp-${label}.json`), JSON.stringify({ ringkas, langgar, semua }, null, 1));
console.log(`Tersimpan: storage/app/responsive/ukur-hp-${label}.json`);
for (const [j, r] of Object.entries(ringkas)) {
    const f = Object.entries(r.font).sort((a, b) => b[1] - a[1]);
    console.log(j.padEnd(14), String(r.jumlah).padStart(5), 'font', f.slice(0, 4).map(([k, v]) => `${k}px×${v}`).join(' '), '| min', Math.min(...f.map(([k]) => +k)), 'maks', Math.max(...f.map(([k]) => +k)),
        r.pad ? '| pad ' + Object.entries(r.pad).sort((a, b) => b[1] - a[1]).slice(0, 4).map(([k, v]) => `${k}×${v}`).join(' ') : '',
        r.radius ? '| radius ' + Object.entries(r.radius).sort((a, b) => b[1] - a[1]).slice(0, 4).map(([k, v]) => `${k}×${v}`).join(' ') : '',
        Object.keys(r.tinggi).length ? '| tinggi ' + Object.entries(r.tinggi).sort((a, b) => b[1] - a[1]).slice(0, 4).map(([k, v]) => `${k}×${v}`).join(' ') : '', '| lebih', r.lebih);
}
