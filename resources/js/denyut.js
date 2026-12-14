/*
 * Denyut realtime panel staf (tanpa WebSocket). Aktif hanya bila <body data-denyut="url"> ada, yaitu di layout staf.
 * - Memanggil GET /staf/denyut tiap interval bersama (<body data-denyut-jeda>, config app.poll_interval, bawaan 10 detik) selama tab terlihat dan online; berhenti saat tab disembunyikan atau offline,
 *   langsung mengecek lagi saat tab terlihat atau kembali online. Sesi habis (bukan JSON) menghentikan denyut.
 * - Versi area berubah: Livewire.dispatch('data-berubah', { area }) dan event 'denyut:berubah' untuk halaman non-Livewire
 *   (bilah "Ada data baru · Muat ulang", data-denyut-bar). Selama isian sedang diketik, pengiriman ditunda sampai
 *   isian ditinggalkan supaya ketikan tidak hilang.
 * - Lencana menu ([data-lencana], titik grup [data-lencana-grup]) diperbarui.
 * - Item baru (pengajuan instansi, F&B, laundry, kerusakan) tampil sebagai toast kanan bawah dengan tombol Tinjau,
 *   hilang setelah 8 detik, paling banyak 3. Item yang sudah pernah dilihat dicatat di sessionStorage.
 * - Suara singkat opsional, bisa dimatikan dari menu akun (localStorage wt-suara-notif).
 * - Elemen ber-wire:key yang baru muncul karena denyut diberi sorotan lembut 2 detik (.wt-baru).
 */
const JEDA_BAWAAN = 10000;
const KUNCI_DILIHAT = 'wt-denyut-dilihat';
const KUNCI_SUARA = 'wt-suara-notif';

const baca = (simpan, kunci) => { try { return JSON.parse(simpan.getItem(kunci) || 'null'); } catch { return null; } };
const tulis = (simpan, kunci, nilai) => { try { simpan.setItem(kunci, JSON.stringify(nilai)); } catch { /* penyimpanan diblokir */ } };

export function suaraAktif() {
    return baca(window.localStorage, KUNCI_SUARA) !== false;
}

export function aturSuara(aktif) {
    tulis(window.localStorage, KUNCI_SUARA, !!aktif);
}

function bunyi() {
    if (!suaraAktif()) return;
    try {
        const ctx = new (window.AudioContext || window.webkitAudioContext)();
        const nada = ctx.createOscillator();
        const kuat = ctx.createGain();
        nada.type = 'sine';
        nada.frequency.value = 880;
        kuat.gain.setValueAtTime(0.0001, ctx.currentTime);
        kuat.gain.exponentialRampToValueAtTime(0.12, ctx.currentTime + 0.02);
        kuat.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.3);
        nada.connect(kuat).connect(ctx.destination);
        nada.start();
        nada.stop(ctx.currentTime + 0.32);
        nada.onended = () => ctx.close();
    } catch { /* peramban menolak audio sebelum ada interaksi */ }
}

/** Isian yang sedang diketik (bukan tombol, bukan readonly). */
function sedangMengetik() {
    const el = document.activeElement;
    if (!el || el === document.body) return false;
    if (el.isContentEditable) return true;
    if (el.tagName === 'TEXTAREA' || el.tagName === 'SELECT') return !el.readOnly && !el.disabled;
    return el.tagName === 'INPUT' && !['button', 'submit', 'checkbox', 'radio', 'reset', 'file'].includes(el.type) && !el.readOnly && !el.disabled;
}

/** Item yang belum pernah dilihat, dan catatan dilihat yang baru (maks. 50 id per jenis). */
export function itemBaru(baru, dilihat) {
    const tampil = [];
    const catatan = { ...dilihat };
    for (const [jenis, daftar] of Object.entries(baru || {})) {
        const lama = new Set(dilihat[jenis] || []);
        for (const item of daftar) {
            if (!lama.has(item.id)) tampil.push(item);
        }
        catatan[jenis] = [...new Set([...daftar.map((x) => x.id), ...(dilihat[jenis] || [])])].slice(0, 50);
    }

    return { tampil, catatan };
}

/** Area yang versinya berubah dibanding sebelumnya (area baru tanpa pembanding tidak dihitung). */
export function areaBerubah(lama, kini) {
    return Object.keys(kini || {}).filter((a) => lama && a in lama && lama[a] !== kini[a]);
}

/** Jeda denyut (ms) dari data-denyut-jeda; nilai tidak sah atau kurang dari 1 detik memakai bawaan 10 detik. */
export function jedaDenyut(nilai) {
    const n = Number(nilai);

    return Number.isFinite(n) && n >= 1000 ? n : JEDA_BAWAAN;
}

export function pasangDenyut() {
    const url = document.body?.dataset.denyut;
    if (!url) return;
    const JEDA = jedaDenyut(document.body.dataset.denyutJeda);

    let awal = {};
    try { awal = JSON.parse(document.getElementById('denyut-awal')?.textContent || '{}'); } catch { /* tanpa data awal */ }
    let versi = awal.versi || null;
    let dilihat = baca(window.sessionStorage, KUNCI_DILIHAT);
    if (!dilihat) {
        // Pertama kali di sesi tab ini: semua item yang sudah ada dianggap sudah dilihat
        dilihat = itemBaru(awal.baru, {}).catatan;
        tulis(window.sessionStorage, KUNCI_DILIHAT, dilihat);
    }
    let timer = null;
    let berhenti = false;
    let sorotSampai = 0;
    const tertunda = new Set();

    // Semua area yang berubah dikirim bersama (semua): event satu denyut diproses Livewire dalam satu permintaan
    const kirim = (daftar) => {
        if (!daftar.length) return;
        // Permintaan Livewire karena denyut tidak memunculkan bilah muat (lihat app.js)
        window.wtSenyap = Date.now() + 1500;
        sorotSampai = Date.now() + 4000;
        daftar.forEach((area) => {
            window.Livewire?.dispatch('data-berubah', { area, semua: daftar });
            document.dispatchEvent(new CustomEvent('denyut:berubah', { detail: { area } }));
        });
    };
    const berubah = (daftar) => {
        if (sedangMengetik()) daftar.forEach((a) => tertunda.add(a));
        else kirim(daftar);
    };
    document.addEventListener('focusout', () => setTimeout(() => {
        if (sedangMengetik() || !tertunda.size) return;
        kirim([...tertunda]);
        tertunda.clear();
    }, 0));

    const lencana = (data) => {
        document.querySelectorAll('[data-lencana]').forEach((el) => {
            const n = data[el.dataset.lencana];
            if (n === undefined) return;
            el.textContent = n > 99 ? '99+' : String(n);
            el.hidden = n < 1;
        });
        document.querySelectorAll('[data-lencana-grup]').forEach((el) => {
            el.hidden = !el.dataset.lencanaGrup.split(' ').some((k) => (data[k] || 0) > 0);
        });
    };

    const terapkan = (data) => {
        berubah(areaBerubah(versi, data.versi));
        versi = data.versi || versi;
        lencana(data.lencana || {});
        const { tampil, catatan } = itemBaru(data.baru, dilihat);
        dilihat = catatan;
        tulis(window.sessionStorage, KUNCI_DILIHAT, dilihat);
        if (tampil.length) {
            tampil.slice(0, 3).reverse().forEach((t) => window.Alpine?.store('notifStaf')?.tambah(t));
            bunyi();
        }
    };

    const jadwal = (ms = JEDA) => {
        clearTimeout(timer);
        if (!berhenti && !document.hidden && navigator.onLine) timer = setTimeout(cek, ms);
    };

    async function cek() {
        clearTimeout(timer);
        if (berhenti || document.hidden || !navigator.onLine) return;
        try {
            const res = await fetch(url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', cache: 'no-store' });
            if (res.status === 429) return jadwal(JEDA * 3);
            // Sesi habis atau bukan staf lagi (dialihkan ke halaman login): hentikan denyut
            if (!res.ok || !(res.headers.get('content-type') || '').includes('json')) {
                berhenti = true;

                return;
            }
            terapkan(await res.json());
        } catch { /* jaringan putus sesaat: coba lagi di jadwal berikutnya */ }
        jadwal();
    }

    document.addEventListener('visibilitychange', () => (document.hidden ? clearTimeout(timer) : cek()));
    window.addEventListener('online', () => cek());
    window.addEventListener('offline', () => clearTimeout(timer));

    // Bilah "Ada data baru" di halaman non-Livewire
    document.addEventListener('denyut:berubah', (e) => {
        document.querySelectorAll('[data-denyut-bar]').forEach((el) => {
            if (el.dataset.denyutBar.split(' ').includes(e.detail.area)) el.hidden = false;
        });
    });

    document.addEventListener('livewire:init', () => {
        window.Livewire.hook('morph.added', ({ el }) => {
            if (Date.now() < sorotSampai && el.nodeType === 1 && el.hasAttribute('wire:key')) {
                el.classList.add('wt-baru');
                setTimeout(() => el.classList.remove('wt-baru'), 2100);
            }
        });
    });

    document.addEventListener('alpine:init', () => {
        window.Alpine.store('notifStaf', {
            items: [],
            suara: suaraAktif(),
            tambah({ id, teks, url: tujuan }) {
                const kunci = `${id}-${Math.random().toString(36).slice(2, 7)}`;
                this.items = [{ kunci, teks, url: tujuan }, ...this.items].slice(0, 3);
                setTimeout(() => this.tutup(kunci), 8000);
            },
            tutup(kunci) {
                this.items = this.items.filter((t) => t.kunci !== kunci);
            },
            alihSuara() {
                this.suara = !this.suara;
                aturSuara(this.suara);
            },
        });
    });

    jadwal();
}
