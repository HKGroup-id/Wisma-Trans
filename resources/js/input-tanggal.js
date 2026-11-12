/*
 * Input tanggal bersama (x-input-tanggal) berbasis flatpickr: tampil dd/mm/yyyy (tidak bergantung bahasa peramban),
 * nilai yang dikirim tetap Y-m-d di input asli (wire:model, x-model, atau name formulir biasa). Kalender berbahasa
 * Indonesia, minggu mulai Senin, tombol "Hari ini". Batas min/max dibaca dari data-min/data-max pembungkus (ikut berubah
 * saat Livewire memperbarui halaman), nilai dari server/Alpine ikut tampil. Ketikan dd/mm/yyyy diperiksa saat keluar isian.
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
                const batas = (k) => this.$el.dataset[k] || null;
                this.fp = flatpickr(asli, {
                    locale: { ...Indonesian, firstDayOfWeek: 1 },
                    dateFormat: 'Y-m-d',
                    altInput: true,
                    altFormat: 'd/m/Y',
                    altInputClass: cfg.kelas || 'wt-input',
                    allowInput: true,
                    disableMobile: true,
                    clickOpens: !asli.disabled,
                    minDate: batas('min'),
                    maxDate: batas('max'),
                    defaultDate: asli.value || null,
                    onReady: (_, __, fp) => this.tambahHariIni(fp),
                    onChange: (tgl) => {
                        this.galat = '';
                        this.hari = tgl[0] ? fHari.format(tgl[0]) : '';
                        if (cfg.kirim) asli.form?.requestSubmit();
                    },
                    onOpen: (_, __, fp) => fp.calendarContainer.classList.add('wt-kalender'),
                });
                const alt = this.fp.altInput;
                // Tampilan server (sebelum skrip jalan) diganti isian flatpickr di tempat yang sama
                this.$refs.tampil?.remove();
                alt.placeholder = cfg.placeholder || 'dd/mm/yyyy';
                alt.inputMode = 'numeric';
                alt.autocomplete = 'off';
                if (cfg.label) alt.setAttribute('aria-label', cfg.label);
                if (cfg.id) alt.id = cfg.id;
                if (asli.required) alt.required = true;
                alt.disabled = asli.disabled;
                // Fase capture: diperiksa sebelum flatpickr membaca ketikan (ketikan salah dikembalikan ke tanggal sebelumnya)
                alt.addEventListener('blur', () => this.periksaKetikan(), true);
                alt.addEventListener('keydown', (e) => {
                    if (e.key !== 'Enter') return;
                    e.preventDefault();
                    if (!this.periksaKetikan()) e.stopImmediatePropagation();
                }, true);

                // Batas min/max dan nonaktif dari pembungkus (diperbarui Livewire atau Alpine)
                new MutationObserver(() => {
                    this.fp.set('minDate', batas('min'));
                    this.fp.set('maxDate', batas('max'));
                    alt.disabled = this.$el.dataset.nonaktif === '1';
                    this.fp.set('clickOpens', !alt.disabled);
                }).observe(this.$el, { attributes: true, attributeFilter: ['data-min', 'data-max', 'data-nonaktif'] });

                // Nilai yang diubah dari luar (server Livewire atau Alpine x-model) ikut tampil
                if (cfg.wire && this.$wire) this.$wire.$watch(cfg.wire, (v) => this.samakan(v));
                if (cfg.model) this.$watch(cfg.model, (v) => this.samakan(v));
            },
            destroy() { this.fp?.destroy(); },
            samakan(v) {
                const nilai = v || '';
                if (nilai === (this.fp.input.value || '')) return;
                this.fp.setDate(nilai || null, false);
                this.hari = this.fp.selectedDates[0] ? fHari.format(this.fp.selectedDates[0]) : '';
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
    });
}
