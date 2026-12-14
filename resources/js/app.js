import './bootstrap';
import { pasangGulirKeError } from './gulir-ke-error';
import { pasangDenyut } from './denyut';
import { pasangKoneksi } from './koneksi';
import { pasangPantauStatus } from './pantau-status';
import { pasangKunciKirim } from './kunci-kirim';
import { pilihBank } from './pilih-bank';
import { pilihMetodeBayar } from './pilih-metode-bayar';
import { pindaiQr } from './pindai-qr';
import { grafikPertumbuhan } from './grafik';
import { pasangInputTanggal } from './input-tanggal';

pasangInputTanggal();

/*
 * Indikator proses. Bilah tipis di atas layar tampil saat pindah halaman, saat formulir dikirim, dan saat
 * permintaan Livewire berjalan lebih dari 250 ms. Tombol yang sedang memproses diberi aria-busy (pemutar di CSS);
 * tombol Livewire otomatis mendapat data-loading.
 */
const akar = document.documentElement;
let berjalan = 0;
let tunda;

function mulaiMuat(segera = false) {
    berjalan++;
    clearTimeout(tunda);
    tunda = setTimeout(() => akar.classList.add('wt-memuat'), segera ? 0 : 250);
}

function selesaiMuat() {
    berjalan = Math.max(0, berjalan - 1);
    if (berjalan === 0) {
        clearTimeout(tunda);
        akar.classList.remove('wt-memuat');
    }
}

document.addEventListener('click', (e) => {
    const a = e.target.closest?.('a[href]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if ((a.target && a.target !== '_self') || a.hasAttribute('download')) return;
    const tujuan = new URL(a.href, location.href);
    if (tujuan.origin !== location.origin || !/^https?:$/.test(tujuan.protocol)) return;
    if (tujuan.pathname === location.pathname && tujuan.search === location.search) return; // jangkar di halaman yang sama
    mulaiMuat(true);
    setTimeout(selesaiMuat, 15000); // berkas unduhan tidak memindah halaman
});

document.addEventListener('submit', (e) => {
    const form = e.target;
    if (e.defaultPrevented || (form.target && form.target !== '_self')) return;
    // Ditunda sedikit agar nilai tombol tetap ikut terkirim
    setTimeout(() => e.submitter?.setAttribute('aria-busy', 'true'));
    mulaiMuat(true);
});

// Kembali lewat tombol Back: halaman dari cache tidak boleh tertinggal dalam keadaan memuat
window.addEventListener('pageshow', (e) => {
    if (!e.persisted) return;
    berjalan = 0;
    akar.classList.remove('wt-memuat');
    document.querySelectorAll('[aria-busy="true"]:not([\:aria-busy])').forEach((el) => el.removeAttribute('aria-busy'));
});

// Gulir ke galat validasi pertama setelah kiriman formulir (tamu dan staf)
pasangGulirKeError();

// Cegah kiriman ganda: formulir biasa dikunci setelah dikirim, tombol Livewire yang sedang memproses tidak bisa ditekan lagi
pasangKunciKirim();

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('request', ({ respond, fail }) => {
        // Penyegaran otomatis dari denyut (resources/js/denyut.js) berjalan senyap, tanpa bilah muat
        if ((window.wtSenyap || 0) > Date.now()) return;
        let tuntas = false;
        const akhiri = () => { if (!tuntas) { tuntas = true; selesaiMuat(); } };
        mulaiMuat();
        respond(akhiri);
        fail(akhiri);
    });

    // Sesi habis (419) dan koneksi putus ditangani resources/js/koneksi.js (toast bawah dengan Muat ulang / Coba lagi)
});

// Koneksi putus, offline, dan sesi kedaluwarsa
pasangKoneksi();

// Realtime ringan panel staf (hanya di layout staf) dan halaman status tamu
pasangDenyut();
pasangPantauStatus();

/*
 * Pilihan Extra bed dan Sarapan tambahan satu kamar (resources/views/components/tambahan-kamar.blade.php). Rincian sarapan
 * (batas dan keterangan) untuk tiap jumlah extra bed sudah dihitung TambahanKamar::hitungSarapan di server, jadi batasnya
 * langsung berganti saat extra bed dicentang. Setiap perubahan dikirim ke aksi aturTambahan komponen Livewire, yang
 * menghitung ringkasan dan memeriksanya lagi di server.
 */
document.addEventListener('alpine:init', () => {
    window.Alpine.data('pilihMetodeBayar', pilihMetodeBayar);
    window.Alpine.data('pilihBank', pilihBank);
    window.Alpine.data('pindaiQr', pindaiQr);
    window.Alpine.data('grafikPertumbuhan', grafikPertumbuhan);

    window.Alpine.data('tambahanKamar', (cfg) => ({
        extra: cfg.extra,
        sarapan: cfg.sarapan,
        // Pemberitahuan sarapan tambahan yang dipotong karena extra bed; kosong lagi saat pilihan berubah
        potong: cfg.potong || '',

        // Rincian untuk extra bed yang sedang dipilih: maks, orang, termasuk, keterangan, catatan, cukup
        get h() {
            return cfg.hitung[this.extra] ?? cfg.hitung[0];
        },

        get maks() {
            return this.h.maks;
        },

        // Petunjuk "pilih salah satu" hanya selama extra bed belum dipilih
        get petunjuk() {
            return this.extra === 0 && cfg.petunjuk ? cfg.petunjuk : '';
        },

        aturExtra(n) {
            const sebelum = this.sarapan;
            this.extra = Math.min(Math.max(n, cfg.wajib, 0), cfg.maksExtra);
            // Batas turun: sarapan dipotong ke batas baru (0 bila pilihannya disembunyikan); batas naik: nilainya tetap
            // (melepas extra bed tidak memilih ulang sarapan tambahan)
            this.sarapan = Math.min(this.sarapan, this.maks);
            this.potong = this.sarapan < sebelum ? (this.sarapan === 0 ? cfg.teksDilepas : cfg.teksDikurangi) : '';
            this.$wire.aturTambahan(cfg.kunci, 'extra', this.extra);
        },

        // Dicentang: mulai dari jumlah orang yang belum termasuk sarapan (batasnya)
        centangSarapan(pakai) {
            this.aturSarapan(pakai ? this.maks : 0);
        },

        aturSarapan(n) {
            this.potong = '';
            this.sarapan = Math.min(Math.max(n, 0), this.maks);
            this.$wire.aturTambahan(cfg.kunci, 'sarapan', this.sarapan);
        },
    }));
});
