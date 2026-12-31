/*
 * Input tanggal bersama (x-input-tanggal) berbasis flatpickr: tampil dd/mm/yyyy (tidak bergantung bahasa peramban),
 * nilai yang dikirim tetap Y-m-d di input asli (wire:model, x-model, atau name formulir biasa). Kalender berbahasa
 * Indonesia, minggu mulai Senin, tombol "Hari ini". Batas min/max dibaca dari data-min/data-max pembungkus (ikut berubah
 * saat Livewire memperbarui halaman), nilai dari server/Alpine ikut tampil. Ketikan dd/mm/yyyy diperiksa saat keluar isian.
 * cfg.panjang: tampil "Rab, 6 Jan 2027" (singkatan bulan sama dengan Carbon translatedFormat 'D, j M Y'), hanya lewat kalender.
 */
import flatpickr from 'flatpickr';
import { Indonesian } from 'flatpickr/dist/l10n/id.js';
import 'flatpickr/dist/flatpickr.css';

const fHari = new Intl.DateTimeFormat('id-ID', { weekday: 'long' });
const POLA = /^(\d{2})\/(\d{2})\/(\d{4})$/;

export function pasangInputTanggal() {
    document.addEventListener('alpine:init', () => {
        window.Alpine.data('inputTanggal', (cfg = {}) => ({
            fp: null,
            hari: cfg.hari || '',
            galat: '',
            init() {
                // Satu tick: nilai wire:model / x-model sudah terpasang di input asli
                this.$nextTick(() => this.pasang());
            },
            pasang() {
                const asli = this.$refs.isian;
                const panjang = !!cfg.panjang;
                const bulanPendek = [...Indonesian.months.shorthand];
                bulanPendek[7] = 'Agt';
                const batas = (k) => this.$el.dataset[k] || null;
                const tutup = () => { try { return JSON.parse(this.$el.dataset.tutup || '[]'); } catch { return []; } };
                this.fp = flatpickr(asli, {
                    disable: tutup(),
                    locale: panjang
                        ? { ...Indonesian, firstDayOfWeek: 1, months: { ...Indonesian.months, shorthand: bulanPendek } }
                        : { ...Indonesian, firstDayOfWeek: 1 },
                    dateFormat: 'Y-m-d',
                    altInput: true,
                    altFormat: panjang ? 'D, j M Y' : 'd/m/Y',
                    altInputClass: cfg.kelas || 'wt-input',
                    allowInput: !panjang,
                    disableMobile: true,
                    clickOpens: !asli.disabled,
                    minDate: batas('min'),
                    maxDate: batas('max'),
                    defaultDate: asli.value || null,
                    onReady: (_, __, fp) => this.tambahHariIni(fp),
                    onChange: (tgl) => {
                        this.galat = '';
                        this.hari = tgl[0] && !panjang ? fHari.format(tgl[0]) : '';
                        if (cfg.kirim) asli.form?.requestSubmit();
                    },
                    onOpen: (_, __, fp) => fp.calendarContainer.classList.add('wt-kalender'),
                });
                const alt = this.fp.altInput;
                // Tampilan server (sebelum skrip jalan) diganti isian flatpickr di tempat yang sama
                this.$refs.tampil?.remove();
                alt.placeholder = cfg.placeholder || 'dd/mm/yyyy';
                // Layar sentuh: hanya lewat kalender, papan ketik tidak muncul saat isian diketuk
                const sentuh = matchMedia('(pointer: coarse)').matches;
                if (!panjang && !sentuh) alt.inputMode = 'numeric';
                if (panjang || sentuh) {
                    // Hanya lewat kalender, tapi tidak tampak abu-abu seperti isian readonly
                    alt.readOnly = false;
                    alt.inputMode = 'none';
                    alt.addEventListener('keydown', (e) => { if (e.key.length === 1 || e.key === 'Backspace' || e.key === 'Delete') e.preventDefault(); });
                }
                alt.autocomplete = 'off';
                if (cfg.label) alt.setAttribute('aria-label', cfg.label);
                if (cfg.id) alt.id = cfg.id;
                if (asli.required) alt.required = true;
                alt.disabled = asli.disabled;
                // Fase capture: diperiksa sebelum flatpickr membaca ketikan (ketikan salah dikembalikan ke tanggal sebelumnya)
                if (!panjang) alt.addEventListener('blur', () => this.periksaKetikan(), true);
                if (!panjang) alt.addEventListener('keydown', (e) => {
                    if (e.key !== 'Enter') return;
                    e.preventDefault();
                    if (!this.periksaKetikan()) e.stopImmediatePropagation();
                }, true);

                // Batas min/max dan nonaktif dari pembungkus (diperbarui Livewire atau Alpine)
                new MutationObserver(() => {
                    this.fp.set('minDate', batas('min'));
                    this.fp.set('maxDate', batas('max'));
                    this.fp.set('disable', tutup());
                    alt.disabled = this.$el.dataset.nonaktif === '1';
                    this.fp.set('clickOpens', !alt.disabled);
                }).observe(this.$el, { attributes: true, attributeFilter: ['data-min', 'data-max', 'data-tutup', 'data-nonaktif'] });

                // Nilai yang diubah dari luar (server Livewire atau Alpine x-model) ikut tampil
                if (cfg.wire && this.$wire) this.$wire.$watch(cfg.wire, (v) => this.samakan(v));
                if (cfg.model) this.$watch(cfg.model, (v) => this.samakan(v));
            },
            destroy() { this.fp?.destroy(); },
            samakan(v) {
                // Pengamat $wire bisa terpanggil sebelum flatpickr terpasang (atau setelah elemennya diganti morph Livewire)
                if (!this.fp) return;
                const nilai = v || '';
                // Dibandingkan dengan tanggal terpilih flatpickr, bukan input asli: x-model bisa sudah mengisi input asli lebih dulu
                const kini = this.fp.selectedDates[0] ? this.fp.formatDate(this.fp.selectedDates[0], 'Y-m-d') : '';
                if (nilai === kini) return;
                this.fp.setDate(nilai || null, false);
                this.hari = this.fp.selectedDates[0] && !cfg.panjang ? fHari.format(this.fp.selectedDates[0]) : '';
            },
            // Ketikan langsung dd/mm/yyyy: tanggal tidak ada atau di luar batas ditolak dengan pesan kecil. true = boleh diteruskan.
            periksaKetikan() {
                const alt = this.fp.altInput;
                const teks = alt.value.trim();
                const sekarang = this.fp.selectedDates[0];
                const kembalikan = () => { alt.value = sekarang ? this.fp.formatDate(sekarang, 'd/m/Y') : ''; };
                if (teks === '') {
                    this.galat = '';
                    if (!cfg.kosong) { kembalikan(); return false; }
                    return true;
                }
                const m = teks.match(POLA);
                const d = m ? new Date(Number(m[3]), Number(m[2]) - 1, Number(m[1])) : null;
                const sah = !!d && d.getDate() === Number(m[1]) && d.getMonth() === Number(m[2]) - 1;
                const min = this.fp.config.minDate, max = this.fp.config.maxDate;
                const lewat = sah && ((min && d < new Date(min.getFullYear(), min.getMonth(), min.getDate())) || (max && d > max));
                if (!sah || lewat) {
                    this.galat = !sah ? 'Tulis tanggal dengan format dd/mm/yyyy, misalnya 08/11/2026.' : 'Tanggal di luar batas yang boleh dipilih.';
                    kembalikan();
                    return false;
                }
                this.galat = '';
                return true;
            },
            // Tombol "Hari ini" di bawah kalender
            tambahHariIni(fp) {
                const tombol = document.createElement('button');
                tombol.type = 'button';
                tombol.className = 'wt-kalender-hari-ini';
                tombol.textContent = 'Hari ini';
                tombol.addEventListener('click', () => {
                    const hariIni = new Date();
                    const min = fp.config.minDate, max = fp.config.maxDate;
                    if ((min && hariIni < new Date(min.getFullYear(), min.getMonth(), min.getDate())) || (max && hariIni > max)) {
                        fp.jumpToDate(hariIni);
                        return;
                    }
                    fp.setDate(hariIni, true);
                    fp.close();
                });
                fp.calendarContainer.appendChild(tombol);
            },
        }));

        /*
         * Rentang tanggal (penyaring GET): satu kotak "1 Agt – 13 Des 2026", nilai di input tersembunyi dari/sampai (Y-m-d).
         * Formulir induk dikirim saat kalender ditutup dengan rentang lengkap, atau saat dikosongkan (cfg.kirim).
         * cfg.wire: komponen Livewire, properti dari/sampai diisi lewat $wire (bungkus dengan wire:ignore).
         */
        window.Alpine.data('rentangTanggal', (cfg = {}) => ({
            fp: null,
            init() { this.$nextTick(() => this.pasang()); },
            pasang() {
                const bulanPendek = [...Indonesian.months.shorthand];
                bulanPendek[7] = 'Agt';
                const locale = { ...Indonesian, firstDayOfWeek: 1, months: { ...Indonesian.months, shorthand: bulanPendek }, rangeSeparator: ' – ' };
                const tampil = this.$refs.tampil;
                const awal = [this.$refs.dari.value, this.$refs.sampai.value].filter(Boolean);
                const tulis = (tgl, fp) => {
                    if (!tgl.length) return '';
                    const [a, b = tgl[0]] = tgl;
                    const f = (d, pola) => fp.formatDate(d, pola);
                    if (a.getTime() === b.getTime()) return f(a, 'j M Y');
                    return (a.getFullYear() === b.getFullYear() ? f(a, 'j M') : f(a, 'j M Y')) + ' – ' + f(b, 'j M Y');
                };
                this.fp = flatpickr(tampil, {
                    mode: 'range',
                    locale,
                    dateFormat: 'Y-m-d',
                    disableMobile: true,
                    defaultDate: awal.length ? awal : null,
                    onReady: (tgl, _, fp) => {
                        tampil.value = tulis(tgl, fp);
                        // Hanya lewat kalender, tapi tidak tampak abu-abu seperti isian readonly
                        tampil.readOnly = false;
                        tampil.inputMode = 'none';
                        tampil.addEventListener('keydown', (e) => { if (e.key.length === 1 || e.key === 'Backspace' || e.key === 'Delete') e.preventDefault(); });
                    },
                    onValueUpdate: (tgl, _, fp) => { tampil.value = tulis(tgl, fp); },
                    onOpen: (_, __, fp) => fp.calendarContainer.classList.add('wt-kalender'),
                    onClose: (tgl, _, fp) => {
                        if (tgl.length === 1) tgl = [tgl[0], tgl[0]];
                        const nilai = tgl.map((d) => fp.formatDate(d, 'Y-m-d'));
                        tampil.value = tulis(tgl, fp);
                        if ((nilai[0] || '') === this.$refs.dari.value && (nilai[1] || '') === this.$refs.sampai.value) return;
                        this.$refs.dari.value = nilai[0] || '';
                        this.$refs.sampai.value = nilai[1] || '';
                        this.kirimNilai();
                    },
                });
            },
            kosongkan() {
                this.fp.clear();
                this.$refs.dari.value = '';
                this.$refs.sampai.value = '';
                this.kirimNilai();
            },
            kirimNilai() {
                if (cfg.wire && this.$wire) {
                    this.$wire.set('dari', this.$refs.dari.value, false);
                    this.$wire.set('sampai', this.$refs.sampai.value);
                } else if (cfg.kirim) {
                    this.$refs.tampil.form?.requestSubmit();
                }
            },
            destroy() { this.fp?.destroy(); },
        }));
    });
}
