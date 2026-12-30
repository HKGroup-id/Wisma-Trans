@once
@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        /*
         * Pencarian kamar di halaman daftar dan detail: kalender dari wtRentangInap ditambah susunan tamu per kamar (Tambah kamar).
         * cek() mengirim tanggal dan tamu ("2-2_2-0", lihat PencarianInap) ke komponen Livewire; hasilnya diperbarui tanpa pindah
         * halaman. Susunan itu menjadi pembagian tamu awal di rincian dan dasar "Isi otomatis termurah".
         */
        Alpine.data('cariKamar', (cfg) => wtGabung(wtRentangInap({ hariIni: cfg.hariIni, masuk: cfg.masuk, keluar: cfg.keluar }), {
            kamar: cfg.kamar.map(k => ({ ...k })),
            batasTamu: cfg.batasTamu, // { dewasa, anak } per kamar
            gagal: false,
            buka: false, // panel susunan tamu
            cariTerbuka: cfg.cariTerbuka ?? false, // form pencarian lengkap di halaman daftar
            saatBukaKalender() { this.buka = false; },
            init() {
                window.addEventListener('kamar-gagal', () => { this.gagal = true; });
                window.addEventListener('offline', () => { this.gagal = true; });
                // "Pesan untuk … saja" atau Batalkan di bar pilihan: susunan tamu diganti server, kotak Tamu ikut berubah
                window.addEventListener('tamu-diubah', (e) => { if (Array.isArray(e.detail?.kamar)) this.kamar = e.detail.kamar.map(k => ({ ...k })); });
            },
            // Teks untuk server; susunan bawaan (1 kamar, 2 dewasa) dikirim kosong seperti di URL
            get teksTamu() {
                const t = this.kamar.map(k => k.dewasa + '-' + k.anak).join('_');
                return t === '2-0' ? '' : t;
            },
            get ringkasTombol() {
                const dewasa = this.kamar.reduce((a, k) => a + k.dewasa, 0);
                const anak = this.kamar.reduce((a, k) => a + k.anak, 0);
                return this.kamar.length + ' kamar · ' + dewasa + ' dewasa' + (anak ? ' · ' + anak + ' anak' : '');
            },
            // Kotak Tamu halaman detail: "6 dewasa · 1 anak · 2 kamar" (sama dengan PilihanKamar::ringkasSusunan)
            get ringkasTamu() {
                const dewasa = this.kamar.reduce((a, k) => a + k.dewasa, 0);
                const anak = this.kamar.reduce((a, k) => a + k.anak, 0);
                return dewasa + ' dewasa' + (anak ? ' · ' + anak + ' anak' : '') + ' · ' + this.kamar.length + ' kamar';
            },
            // Bilah cari ringkas HP: "29–30 Des" (beda bulan "30 Des – 2 Jan"), "Sel–Rab · 1 malam", "2 dewasa", "1 kamar"
            get rentangSingkat() {
                if (! this.masuk || ! this.keluar) return 'Pilih tanggal';
                const T = window.wtTanggal, a = T.tanggal(this.masuk), b = T.tanggal(this.keluar);
                const bln = (d) => d.toLocaleDateString('id-ID', { month: 'short', timeZone: 'UTC' });
                return a.getUTCMonth() === b.getUTCMonth() && a.getUTCFullYear() === b.getUTCFullYear()
                    ? a.getUTCDate() + '–' + b.getUTCDate() + ' ' + bln(b)
                    : a.getUTCDate() + ' ' + bln(a) + ' – ' + b.getUTCDate() + ' ' + bln(b);
            },
            get hariSingkat() {
                return this.masuk && this.keluar ? this.hariPendek(this.masuk) + '–' + this.hariPendek(this.keluar) + ' · ' + this.malam + ' malam' : '';
            },
            get tamuSingkat() {
                const dewasa = this.kamar.reduce((a, k) => a + k.dewasa, 0);
                const anak = this.kamar.reduce((a, k) => a + k.anak, 0);
                return dewasa + ' dewasa' + (anak ? ' · ' + anak + ' anak' : '');
            },
            // Kolom Tamu bilah cari ringkas HP: "3 dewasa" lalu "2 anak · 1 kamar" (tanpa anak: "1 kamar")
            get dewasaSingkat() {
                return this.kamar.reduce((a, k) => a + k.dewasa, 0) + ' dewasa';
            },
            get anakKamarSingkat() {
                const anak = this.kamar.reduce((a, k) => a + k.anak, 0);
                return (anak ? anak + ' anak · ' : '') + this.kamar.length + ' kamar';
            },
            // Satu baris per kamar, kosong bila hanya 1 kamar (sama dengan PilihanKamar::rincianSusunan)
            get rincianTamu() {
                if (this.kamar.length < 2) return [];
                return this.kamar.map((k, i) => 'Kamar ' + (i + 1) + ' · ' + k.dewasa + ' dewasa' + (k.anak ? ', ' + k.anak + ' anak' : ''));
            },
            // Tanggal atau tamu di kotak berbeda dengan yang sudah dicek server
            get berubah() {
                return this.masuk !== this.$wire.masuk || this.keluar !== this.$wire.keluar || this.teksTamu !== this.$wire.tamu;
            },
            ubahTamu(i, jenis, delta) {
                const k = this.kamar[i], baru = k[jenis] + delta;
                if (baru < (jenis === 'dewasa' ? 1 : 0)) return;
                // Batas per kamar dari RoomType::batasPencarian (dewasa maks 4, anak maks 2); muat tidaknya per kamar dihitung server (total orang)
                if (delta > 0 && baru > this.batasTamu[jenis]) return;
                k[jenis] = baru;
            },
            tambahKamar() {
                if (this.kamar.length < {{ \App\Support\PencarianInap::MAKS_KAMAR }}) this.kamar.push({ dewasa: Math.min(2, this.batasTamu.dewasa), anak: 0 });
            },
            // Tanggal sudah lengkap: langsung cek ulang dengan susunan baru
            terapkanTamu() {
                this.buka = false;
                if (this.masuk && this.keluar && this.berubah) this.cek();
            },
            cek() {
                this.buka = false;
                if (this.masuk && this.keluar) this.cariTerbuka = false;
                this.tutupKalender();
                this.pastikanKeluar();
                this.gagal = false;
                return this.$wire.cek(this.masuk, this.keluar, this.teksTamu);
            },
            // Gulir kembali ke kotak pencarian lalu buka panel tamu
            bukaTamu() {
                this.cariTerbuka = true;
                const kotak = this.$refs.kotakCari;
                if (kotak) window.scrollTo({ top: kotak.getBoundingClientRect().top + window.scrollY - 96, behavior: 'smooth' });
                setTimeout(() => { this.tutupKalender(); this.buka = true; }, 350);
            },
            // Gulir kembali ke kotak pencarian lalu buka kalender
            ubahTanggal() {
                this.cariTerbuka = true;
                const kotak = this.$refs.kotakCari;
                if (kotak) window.scrollTo({ top: kotak.getBoundingClientRect().top + window.scrollY - 96, behavior: 'smooth' });
                setTimeout(() => this.bukaKalender('masuk'), 350);
            },
        }));
    });

    // Permintaan Livewire yang gagal (jaringan atau server) ditampilkan sebagai pesan "Coba lagi"
    document.addEventListener('livewire:init', () => {
        Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                if (status === 419) return; // sesi habis: biarkan Livewire meminta muat ulang
                preventDefault();
                window.dispatchEvent(new CustomEvent('kamar-gagal'));
            });
        });
    });
</script>
@endpush
@endonce
