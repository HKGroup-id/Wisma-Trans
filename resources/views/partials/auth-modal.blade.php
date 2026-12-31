@php
    // Buka modal otomatis bila ada galat validasi, atau saat diakses lewat /login dan /register
    $authMode = $errors->register->any() ? 'daftar'
        : ($errors->login->any() ? 'masuk' : request()->route()?->parameter('authModal'));

    // Bekal formulir daftar: isian lama (bila galat datang dari server) dan aturan yang sama dengan RegisterController
    $daftarAwal = [
        'isi' => collect(['name', 'phone', 'email'])
            ->mapWithKeys(fn ($f) => [$f => $errors->register->any() ? (string) old($f) : ''])
            ->all(),
        'galat' => (object) collect($errors->register->messages())->map(fn ($pesan) => $pesan[0])->all(),
        'polaNama' => \App\Support\PersonName::PATTERN,
        'pesanNama' => \App\Support\PersonName::MESSAGE,
        'polaHp' => \App\Support\Phone::MOBILE_PATTERN,
        'polaEmail' => \App\Rules\EmailWajar::PATTERN,
        'salahKetik' => \App\Rules\EmailWajar::TYPO_DOMAINS,
    ];
@endphp

<div x-data="{
        open: @js((bool) $authMode),
        mode: @js($authMode ?? 'masuk'),
        sempit: window.innerWidth < 768,
        // Elemen yang membuka jendela: fokus kembali ke sini saat ditutup
        pemicu: null,
        // Garis tab aktif di kepala lembar HP (bergeser ke tab yang dipilih)
        garisTab: '',
        waktuTinggi: null,
        lihat: false,
        lupa: false,
        // Halaman asal: setelah masuk/daftar (termasuk lewat Google) tamu kembali ke sini, misalnya formulir pesan kamar
        // /login?kembali=... (jawaban 401 endpoint bayar): halaman asal dari alamat, diperiksa lagi oleh simpanKembali
        kembali: @js(is_string(request()->query('kembali')) ? request()->query('kembali') : null) || location.href,
        // Konteks 'pesan' (tombol Lanjutkan pemesanan / Bayar uang muka): judul Masuk untuk memesan dan ringkasan pilihan
        // kamar dari server ({ kamar, rincian, total }); tanpa konteks tampilan biasa.
        // Konteks 'instansi' (tombol Ajukan, halaman /instansi) dan 'instansi-kirim' (tombol Kirim pengajuan): judul pengajuan
        // instansi, ringkasan { instansi, rincian, catatan } dari MasukInstansi, panel kiri manfaat akun.
        // Jangan memakai tanda kutip ganda di komentar ini: atribut x-data akan terpotong.
        konteks: null,
        ringkasan: null,
        get up() { return this.mode === 'daftar' },
        get pesan() { return this.konteks === 'pesan' },
        get instansi() { return this.konteks === 'instansi' || this.konteks === 'instansi-kirim' },
        get kirimInstansi() { return this.konteks === 'instansi-kirim' },
        buka(mode, kembali, hp, konteks, ringkasan) {
            this.mode = mode;
            this.kembali = kembali || location.href;
            this.konteks = konteks || null;
            this.ringkasan = konteks && ringkasan ? ringkasan : null;
            // Ajakan setelah memesan: nomor WhatsApp pemesan langsung terisi
            if (hp) this.$nextTick(() => window.dispatchEvent(new CustomEvent('isi-akun', { detail: { hp } })));
            this.lupa = false;
            this.open = true;
            // Dicatat setelah pemicu lain (misalnya laci menu) selesai memindahkan fokus
            setTimeout(() => { if (!this.$refs.lembar.contains(document.activeElement)) this.pemicu = document.activeElement; }, 0);
            this.$nextTick(() => { this.fokus(); this.ukurGaris(); });
        },
        tutup() {
            this.open = false;
            const pemicu = this.pemicu;
            this.pemicu = null;
            if (pemicu && pemicu !== document.body && pemicu.isConnected) this.$nextTick(() => pemicu.getClientRects().length && pemicu.focus({ preventScroll: true }));
            if (['/login', '/register'].includes(location.pathname)) history.replaceState(null, '', @js(route('home')));
        },
        fokus() {
            const el = document.getElementById(this.up ? 'daftar-name' : 'masuk-login');
            if (el) setTimeout(() => el.focus({ preventScroll: true }), 50);
        },
        // Pindah panel masuk/daftar di dalam jendela: alamat kembali dan konteks tetap
        ganti(mode) {
            this.ubahTinggi(() => { this.mode = mode; this.lupa = false; });
            this.$nextTick(() => { this.fokus(); this.ukurGaris(); });
        },
        bukaLupa(email) {
            this.ubahTinggi(() => { this.mode = 'masuk'; this.lupa = true; });
            this.open = true;
            this.$dispatch('lupa-sandi', { email });
        },
        kembaliMasuk() {
            this.ubahTinggi(() => { this.lupa = false; });
            this.$nextTick(() => { this.fokus(); this.ukurGaris(); });
        },
        ukurGaris() {
            const tab = document.getElementById(this.up ? 'tab-daftar' : 'tab-masuk');
            if (tab && tab.offsetWidth) this.garisTab = `width:${tab.offsetWidth}px;transform:translateX(${tab.offsetLeft}px)`;
        },
        // Lembar HP: tinggi berubah mulus saat berpindah Masuk/Daftar/Lupa (tinggi auto tidak bisa ditransisikan CSS)
        ubahTinggi(ubah) {
            const el = this.$refs.lembar;
            if (!this.sempit || !this.open || matchMedia('(prefers-reduced-motion: reduce)').matches) return ubah();
            const dari = el.getBoundingClientRect().height;
            ubah();
            this.$nextTick(() => {
                const ke = el.getBoundingClientRect().height;
                if (Math.abs(dari - ke) < 2) return;
                el.style.height = dari + 'px';
                el.getBoundingClientRect();
                el.style.transition = 'height 320ms cubic-bezier(.2, .6, .3, 1)';
                el.style.height = ke + 'px';
                clearTimeout(this.waktuTinggi);
                this.waktuTinggi = setTimeout(() => { el.style.height = ''; el.style.transition = 'height 650ms var(--ease-slide)'; }, 340);
            });
        },
        // Tab dan Shift+Tab berputar di dalam jendela
        kurung(e) {
            const bisa = [...this.$refs.lembar.querySelectorAll('a[href], button:not([disabled]), input:not([type=hidden]):not([disabled])')]
                .filter((el) => el.tabIndex >= 0 && el.getClientRects().length && !el.closest('[inert]'));
            if (!bisa.length) return;
            const awal = bisa[0], akhir = bisa[bisa.length - 1];
            if (e.shiftKey && (document.activeElement === awal || !this.$refs.lembar.contains(document.activeElement))) { e.preventDefault(); akhir.focus(); }
            else if (!e.shiftKey && (document.activeElement === akhir || !this.$refs.lembar.contains(document.activeElement))) { e.preventDefault(); awal.focus(); }
        },
        toast(teks, warna) { Alpine.store('toasts').tampil(teks, warna) },
     }"
     x-init="if (new URLSearchParams(location.search).has('lupa')) { $nextTick(() => bukaLupa('')) } else if (open) { fokus() }; $nextTick(() => ukurGaris())"
     x-effect="document.body.style.overflow = open ? 'hidden' : ''"
     @buka-akun.window="buka($event.detail.mode, $event.detail.kembali, $event.detail.hp, $event.detail.konteks, $event.detail.ringkasan)"
     @keydown.escape.window="open && tutup()"
     @resize.window="sempit = window.innerWidth < 768; ukurGaris()">
    <div x-show="open" x-cloak x-transition:leave="max-md:duration-200" x-transition:leave-end="wt-akun-tutup">
            <div @click="tutup()" class="fixed inset-0 z-[60] bg-[rgba(62,42,28,.44)] backdrop-blur-[2px] max-md:animate-wt-pudar max-md:bg-[rgba(20,13,9,.5)] max-md:backdrop-blur-none"></div>

            {{-- Di HP (di bawah md) jendela menjadi lembar gelap dari bawah: gaya isian di app.css (.wt-akun), sisanya kelas max-md: --}}
            <div x-ref="lembar" role="dialog" aria-modal="true" :aria-label="up ? 'Buat akun' : (lupa ? 'Lupa kata sandi' : 'Masuk')"
                 :class="up ? (pesan || instansi ? 'md:h-[720px]' : 'md:h-[650px]') : (pesan || instansi ? 'md:h-[640px]' : 'md:h-[560px]')"
                 style="transition:height 650ms var(--ease-slide)" @keydown.tab="kurung($event)"
                 class="wt-akun fixed inset-0 z-[60] m-auto h-[min(740px,calc(100dvh-24px))] md:max-h-[calc(100dvh-24px)] w-[900px] max-w-[calc(100vw-24px)] animate-wt-fade overflow-hidden rounded-2xl bg-cream-50 shadow-wt-lg max-md:top-auto max-md:m-0 max-md:h-auto max-md:max-h-[92dvh] max-md:w-full max-md:max-w-none max-md:animate-wt-naik max-md:rounded-none max-md:rounded-t-[28px] max-md:shadow-[0_-20px_50px_rgba(0,0,0,.4)] max-md:motion-reduce:animate-none">
                {{-- Tanda W samar di latar lembar HP --}}
                <img src="{{ asset('ds/logo/LC-wismatrans-Logo-NoBG.png') }}" alt="" aria-hidden="true" class="pointer-events-none absolute -right-[60px] bottom-10 w-[260px] max-w-none select-none opacity-[.045] md:hidden">
                <div class="absolute inset-0 overflow-y-auto overflow-x-hidden max-md:relative max-md:inset-auto max-md:max-h-[92dvh] max-md:overscroll-contain">
                    <div class="relative h-full min-h-[500px] max-md:h-auto max-md:min-h-0 max-md:px-6 max-md:pb-[calc(26px+env(safe-area-inset-bottom))] max-md:pt-3">

                        {{-- Kepala lembar HP: pegangan, logo, tutup, teks konteks, tab Masuk/Daftar --}}
                        <div class="md:hidden" data-kepala-lembar>
                            <div class="mx-auto h-1 w-10 rounded-full bg-[rgba(242,235,220,.2)]" aria-hidden="true"></div>
                            <div class="mt-3.5 flex items-center justify-between">
                                <img src="{{ asset('ds/logo/wismatrans-landscape-cream-clear.png') }}" alt="Wisma Trans" class="h-[18px] w-auto">
                                <button type="button" @click="tutup()" aria-label="Tutup"
                                        class="relative flex h-9 w-9 items-center justify-center rounded-full border border-[rgba(242,235,220,.18)] bg-transparent text-[#FFFDF6] before:absolute before:-inset-1 hover:bg-[rgba(242,235,220,.08)]">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg>
                                </button>
                            </div>
                            {{-- Teks konteks sama dengan judul dan keterangan panel di layar lebar --}}
                            <div x-show="!lupa && (pesan || instansi)" x-cloak class="mt-4" data-konteks-lembar>
                                <div class="font-display text-[10.5px] font-bold uppercase tracking-[.26em] sm:text-[10px] text-[#E2B48A]"
                                     x-text="up ? (pesan ? 'Daftar untuk memesan' : (kirimInstansi ? 'Daftar untuk mengirim pengajuan' : 'Daftar untuk mengajukan pesanan instansi')) : (pesan ? 'Masuk untuk memesan' : (kirimInstansi ? 'Masuk untuk mengirim pengajuan' : 'Masuk untuk mengajukan pesanan instansi'))"></div>
                                <p class="mb-0 mt-1.5 text-[13px] leading-normal text-[rgba(242,235,220,.62)]"
                                   x-text="pesan ? (up ? 'Buat akun tamu dulu untuk melanjutkan pemesanan. Pilihan kamar Anda tetap tersimpan.' : 'Masuk dulu untuk melanjutkan pemesanan. Pilihan kamar Anda tetap tersimpan.') : (kirimInstansi ? 'Isian Anda tetap tersimpan.' : 'Data penanggung jawab akan terisi otomatis.')"></p>
                            </div>
                            <div x-show="!lupa" role="tablist" aria-label="Masuk atau daftar" class="relative mt-5 flex gap-[26px] border-b border-[rgba(242,235,220,.12)]">
                                <span class="pointer-events-none absolute -bottom-px left-0 h-0.5 rounded-full bg-[#E2B48A] transition-[transform,width] duration-300 ease-wt motion-reduce:transition-none" :style="garisTab" aria-hidden="true"></span>
                                @foreach ([['masuk', 'Masuk', '!up'], ['daftar', 'Daftar', 'up']] as [$tab, $labelTab, $aktifTab])
                                    <button type="button" role="tab" id="tab-{{ $tab }}" aria-controls="panel-{{ $tab }}" :aria-selected="{{ $aktifTab }} ? 'true' : 'false'"
                                            @click="ganti('{{ $tab }}')"
                                            class="-mb-px h-11 border-0 border-b-2 border-solid bg-transparent px-0 text-[14px] sm:text-[15px] transition-colors duration-200"
                                            :class="{{ $aktifTab }} ? 'border-transparent font-bold text-[#FFFDF6]' : 'border-transparent font-medium text-[rgba(242,235,220,.5)] hover:text-[rgba(242,235,220,.75)]'">{{ $labelTab }}</button>
                                @endforeach
                            </div>
                        </div>

                        {{-- Panel yang sedang tersembunyi diberi overflow-hidden agar isinya tidak ikut membuat modal bisa digulir --}}
                        {{-- Panel masuk --}}
                        <div id="panel-masuk" class="absolute inset-y-0 flex flex-col gap-2.5 px-6 py-5 [justify-content:safe_center] sm:px-10 max-md:relative max-md:inset-auto max-md:mt-[22px] max-md:!p-0"
                             style="transition:opacity 450ms var(--ease-wt),transform 650ms var(--ease-slide)"
                             :style="{ left: sempit ? '0' : '50%', width: sempit ? '100%' : '50%', opacity: up ? 0 : 1, pointerEvents: up ? 'none' : 'auto', transform: `translateX(${sempit ? '0' : (up ? '-40px' : '0')})` }"
                             :class="up && 'overflow-hidden max-md:hidden'"
                             :inert="up">
                            <div x-show="!lupa" class="contents" data-anim-akun="kiri">
                            <div class="flex-none font-display text-[10px] font-bold uppercase tracking-[.24em] text-clay-500 max-md:hidden">Wisma Trans · Malili</div>
                            <div class="flex flex-none flex-col gap-0.5 max-md:hidden">
                                <div class="font-display text-[22px] font-bold uppercase tracking-[.05em] text-ink-900" x-text="pesan ? 'Masuk untuk memesan' : (instansi ? (kirimInstansi ? 'Masuk untuk mengirim pengajuan' : 'Masuk untuk mengajukan pesanan instansi') : 'Selamat datang kembali')" data-judul-masuk>Selamat datang kembali</div>
                                <div class="text-[13px] text-ink-500" x-text="pesan ? 'Masuk dulu untuk melanjutkan pemesanan. Pilihan kamar Anda tetap tersimpan.' : (instansi ? (kirimInstansi ? 'Isian Anda tetap tersimpan.' : 'Data penanggung jawab akan terisi otomatis.') : 'Silakan masuk untuk melihat pesanan kamar, restoran, dan aula Anda.')">Silakan masuk untuk melihat pesanan kamar, restoran, dan aula Anda.</div>
                            </div>
                            @include('partials.ringkasan-masuk-pesan')
                            
                            {{-- Dikirim lewat fetch: kata sandi salah tidak memuat ulang halaman --}}
                            <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-2.5 max-md:gap-3.5" novalidate
                                  x-data="formMasuk(@js(['login' => $errors->login->any() ? (string) old('login') : '', 'galat' => (string) $errors->login->first()]))" @isi-akun.window="isi.login = $event.detail.hp"
                                  @submit.prevent="kirim($el)" :class="goyang && 'wt-goyang'">
                                @csrf
                                <input type="hidden" name="kembali" :value="kembali">
                                <label class="block flex-none">
                                    <span class="wt-field-label">Email atau nomor telepon <x-tanda-wajib /></span>
                                    <span class="wt-line-field h-[42px]" :class="salah.login && 'is-invalid'">
                                        <img src="{{ asset('ds/icons/mail-muted.svg') }}" alt="" width="16" height="16" class="flex-none">
                                        <input id="masuk-login" x-ref="login" type="text" name="login" x-model="isi.login" @input="bersihkan()" placeholder="Email atau nomor telepon Anda" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" aria-required="true"
                                               :aria-invalid="salah.login ? 'true' : 'false'" :aria-describedby="galat ? 'masuk-galat' : null">
                                    </span>
                                </label>
                                <label class="block flex-none">
                                    <span class="wt-field-label">Kata sandi <x-tanda-wajib /></span>
                                    <span class="wt-line-field h-[42px]" :class="salah.password && 'is-invalid'">
                                        <img src="{{ asset('ds/icons/lock-muted.svg') }}" alt="" width="16" height="16" class="flex-none">
                                        <input id="masuk-sandi" x-ref="sandi" :type="lihat ? 'text' : 'password'" type="password" name="password" x-model="isi.password" @input="bersihkan()" placeholder="Masukkan kata sandi" autocomplete="current-password" aria-required="true"
                                               :aria-invalid="salah.password ? 'true' : 'false'" :aria-describedby="galat ? 'masuk-galat' : null">
                                        <button type="button" @click="lihat = !lihat" :title="lihat ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" class="flex border-0 bg-transparent p-0 pointer-coarse:-my-3 pointer-coarse:-mr-3 pointer-coarse:h-11 pointer-coarse:w-11 pointer-coarse:items-center pointer-coarse:justify-center" aria-label="Tampilkan kata sandi" :aria-label="lihat ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" data-mata>
                                            <img x-show="!lihat" src="{{ asset('ds/icons/eye-muted.svg') }}" alt="" width="16" height="16">
                                            <img x-show="lihat" x-cloak src="{{ asset('ds/icons/eye-off-muted.svg') }}" alt="" width="16" height="16">
                                        </button>
                                    </span>
                                </label>
                                <div class="flex flex-none items-center justify-between gap-3 max-md:-my-1">
                                    <label class="flex cursor-pointer items-center gap-2 text-[13px] text-ink-900 pointer-coarse:min-h-11 max-md:min-h-11 max-md:text-[rgba(242,235,220,.62)]">
                                        <input type="checkbox" name="remember" value="1" checked class="m-0 h-4 w-4 accent-clay-500 max-md:accent-[#E2B48A]">Ingat saya
                                    </label>
                                    <button type="button" @click="bukaLupa(isi.login.includes('@') ? isi.login.trim() : '')"
                                            class="wt-sentuh border-0 bg-transparent p-0 text-[13px] font-medium text-olive-600 hover:text-brown-800 max-md:-mr-1 max-md:min-h-11 max-md:px-1 max-md:font-semibold max-md:text-[#E2B48A] max-md:hover:text-[#F0CBA6]">Lupa kata sandi?</button>
                                </div>
                                <div id="masuk-galat" x-show="galat" x-text="galat" role="alert" @unless ($errors->login->any()) x-cloak @endunless
                                     class="flex-none text-[13px] text-status-dirty max-md:-mt-1.5 max-md:text-xs max-md:text-[#F0A29C]">{{ $errors->login->first() }}</div>
                                <button type="submit" :disabled="proses" :aria-busy="proses" x-text="proses ? 'Memproses…' : (instansi ? 'Masuk & lanjutkan' : 'Masuk')"
                                        class="h-11 w-full flex-none rounded-[10px] border-0 bg-clay-500 font-display text-[13px] font-semibold sm:text-xs uppercase tracking-[.16em] text-cream-50 hover:bg-clay-600 disabled:cursor-wait disabled:opacity-70 max-md:h-[52px] max-md:rounded-full max-md:bg-[#E2B48A] max-md:font-extrabold max-md:tracking-[.14em] max-md:text-brown-950 max-md:hover:bg-[#EBC39D] max-md:mt-1.5">Masuk</button>
                            </form>

                            <div class="flex flex-none items-center gap-3 text-xs text-ink-500 max-md:my-1.5 max-md:text-[rgba(242,235,220,.5)]"><span class="h-px flex-1 bg-cream-300 max-md:bg-[rgba(242,235,220,.14)]"></span>atau<span class="h-px flex-1 bg-cream-300 max-md:bg-[rgba(242,235,220,.14)]"></span></div>
                            <a href="{{ route('auth.google') }}" :href="@js(route('auth.google')) + '?kembali=' + encodeURIComponent(kembali)" data-google
                               class="flex h-11 w-full flex-none items-center justify-center gap-2.5 rounded-[10px] border border-cream-300 bg-cream-50 text-sm font-medium text-ink-900 hover:border-[#D8CBB0] hover:bg-row-hover hover:text-ink-900 hover:no-underline max-md:h-[50px] max-md:rounded-full max-md:border-[rgba(242,235,220,.22)] max-md:bg-transparent max-md:font-semibold max-md:text-[#FFFDF6] max-md:hover:border-[rgba(242,235,220,.36)] max-md:hover:bg-[rgba(242,235,220,.06)] max-md:hover:text-[#FFFDF6]">
                                @include('partials.google-icon')
                                Masuk dengan Google
                            </a>
                            {{-- Di HP diganti tab Masuk/Daftar di kepala lembar --}}
                            <div class="flex-none text-center text-[13px] text-ink-500 max-md:hidden">Belum punya akun?
                                <button type="button" @click="ganti('daftar')" class="wt-sentuh border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-500">Daftar</button>
                            </div>
                            </div>

                            {{-- Lupa kata sandi: tautan dikirim ke email, atau ke WhatsApp dan email bila diisi nomor HP; jawaban sama untuk data terdaftar maupun tidak --}}
                            <div x-show="lupa" x-cloak class="contents" data-anim-akun="kanan" x-data="formLupa" @lupa-sandi.window="mulai($event.detail.email)">
                                {{-- HP (max-md) saat terkirim: tombol kembali atas, judul "Lupa kata sandi", ikon amplop, dan kotak resepsionis disembunyikan;
                                     "Periksa email Anda" menjadi judul lembar, "Kirim ke email atau nomor lain" tombol garis, dan
                                     "Kembali ke halaman masuk" tampil di bawah. md ke atas tidak berubah. --}}
                                <button type="button" @click="kembaliMasuk()" :class="terkirim && 'max-md:hidden'" class="-ml-1 -mt-3 flex min-h-11 flex-none items-center self-start border-0 bg-transparent px-1 text-[13.5px] font-semibold text-[#E2B48A] hover:text-[#F0CBA6] md:hidden">← Kembali ke masuk</button>
                                <div id="judul-lupa" :class="terkirim && 'max-md:hidden'" class="flex-none font-display text-[10px] font-bold uppercase tracking-[.24em] text-clay-500 max-md:text-[22px] max-md:font-extrabold max-md:normal-case max-md:leading-tight max-md:tracking-normal max-md:text-[#FFFDF6]">Lupa kata sandi</div>
                                <div x-show="!terkirim" class="contents">
                                    <div class="flex flex-none flex-col gap-0.5">
                                        <div class="font-display text-[22px] font-bold uppercase tracking-[.05em] text-ink-900 max-md:hidden">Atur ulang kata sandi</div>
                                        <div class="text-[13px] text-ink-500 max-md:text-[13.5px] max-md:leading-normal max-md:text-[rgba(242,235,220,.62)]">Masukkan email atau nomor WhatsApp akun Anda. Kami akan mengirim tautan untuk membuat kata sandi baru.</div>
                                    </div>
                                    <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-2.5 max-md:mt-1 max-md:gap-3.5" novalidate @submit.prevent="kirim($el)" :class="goyang && 'wt-goyang'">
                                        @csrf
                                        <label class="block flex-none">
                                            <span class="wt-field-label">Email atau nomor WhatsApp <x-tanda-wajib /></span>
                                            <span class="wt-line-field h-[42px]" :class="galat && 'is-invalid'">
                                                <img src="{{ asset('ds/icons/mail-muted.svg') }}" alt="" width="16" height="16" class="flex-none">
                                                <input id="lupa-email" x-ref="email" type="text" name="login" x-model="email" @input="galat = ''" placeholder="nama@email.com atau 0812…" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" aria-required="true"
                                                       :aria-invalid="galat ? 'true' : 'false'" :aria-describedby="galat ? 'lupa-galat' : null">
                                            </span>
                                        </label>
                                        <div id="lupa-galat" x-show="galat" x-text="galat" x-cloak role="alert" class="flex-none text-[13px] text-status-dirty max-md:-mt-1.5 max-md:text-xs max-md:text-[#F0A29C]"></div>
                                        <button type="submit" :disabled="proses" :aria-busy="proses" x-text="proses ? 'Mengirim…' : 'Kirim tautan'"
                                                class="h-11 w-full flex-none rounded-[10px] border-0 bg-clay-500 font-display text-[13px] font-semibold sm:text-xs uppercase tracking-[.16em] text-cream-50 hover:bg-clay-600 disabled:cursor-wait disabled:opacity-70 max-md:h-[52px] max-md:rounded-full max-md:bg-[#E2B48A] max-md:font-extrabold max-md:tracking-[.14em] max-md:text-brown-950 max-md:hover:bg-[#EBC39D] max-md:mt-1.5">Kirim tautan</button>
                                    </form>
                                </div>
                                <div x-show="terkirim" x-cloak class="contents">
                                    <div class="flex h-12 w-12 flex-none items-center justify-center rounded-full bg-[rgba(92,158,103,.16)] max-md:hidden">
                                        <img src="{{ asset('ds/icons/mail-muted.svg') }}" alt="" width="22" height="22" class="max-md:[filter:brightness(0)_saturate(100%)_invert(83%)_sepia(21%)_saturate(722%)_hue-rotate(332deg)]">
                                    </div>
                                    <div class="flex flex-none flex-col gap-1">
                                        <div class="font-display text-[22px] font-bold uppercase tracking-[.05em] text-ink-900 max-md:text-[22px] max-sm:text-[22px] max-md:font-extrabold max-md:normal-case max-md:leading-tight max-md:tracking-normal max-md:text-[#FFFDF6]" x-text="lewatHp ? 'Periksa WhatsApp Anda' : 'Periksa email Anda'" role="status">Periksa email Anda</div>
                                        <div class="text-[13px] leading-relaxed text-ink-500 max-md:text-[13.5px] max-md:text-[rgba(242,235,220,.62)]">
                                            Jika <strong class="font-semibold text-ink-900 max-md:text-[#FFFDF6]" x-text="email"></strong> terdaftar, tautan untuk membuat kata sandi baru sudah dikirim<span x-show="lewatHp"> ke WhatsApp nomor itu dan ke email akun Anda</span>.
                                            Tautan berlaku 60 menit. <span x-show="!lewatHp">Bila tidak ada di kotak masuk, periksa folder Spam.</span>
                                        </div>
                                    </div>
                                    <button type="button" @click="terkirim = false; $nextTick(() => $refs.email.focus())" class="self-start border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-500 max-md:mt-1 max-md:h-12! max-md:w-full max-md:self-stretch max-md:rounded-full max-md:border max-md:border-[rgba(255,253,246,.3)] max-md:text-center max-md:text-[13.5px] max-md:text-[#FFFDF6]">Kirim ke email atau nomor lain</button>
                                </div>
                                <div :class="terkirim && 'max-md:hidden'" class="flex-none rounded-lg bg-cream-200 px-3.5 py-2.5 text-xs leading-relaxed text-ink-500 max-md:mt-1 max-md:rounded-[14px] max-md:bg-[rgba(255,253,246,.05)] max-md:text-[rgba(242,235,220,.62)]">
                                    Tautan tidak diterima? Hubungi resepsionis di {{ $wisma['telepon'] }}.
                                </div>
                                <button type="button" @click="kembaliMasuk()" :class="! terkirim && 'max-md:hidden'" class="flex-none self-center border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-500 max-md:min-h-11 max-md:text-center max-md:text-[#E2B48A]">Kembali ke halaman masuk</button>
                            </div>
                        </div>

                        {{-- Panel daftar --}}
                        <div id="panel-daftar" class="absolute inset-y-0 flex flex-col gap-2.5 px-6 py-5 [justify-content:safe_center] sm:px-10 max-md:relative max-md:inset-auto max-md:mt-[22px] max-md:!p-0" data-panel-daftar data-anim-akun="kanan"
                             style="transition:opacity 450ms var(--ease-wt),transform 650ms var(--ease-slide)"
                             :style="{ left: '0', width: sempit ? '100%' : '50%', opacity: up ? 1 : 0, pointerEvents: up ? 'auto' : 'none', transform: `translateX(${sempit ? '0' : (up ? '0' : '40px')})` }"
                             :class="!up && 'overflow-hidden max-md:hidden'"
                             :inert="!up">
                            <div class="flex flex-none flex-col gap-0.5 max-md:hidden">
                                <div class="font-display text-[22px] font-bold uppercase tracking-[.05em] text-ink-900" x-text="pesan ? 'Daftar untuk memesan' : (instansi ? (kirimInstansi ? 'Daftar untuk mengirim pengajuan' : 'Daftar untuk mengajukan pesanan instansi') : 'Buat akun')" data-judul-daftar>Buat akun</div>
                                <div class="text-[13px] text-ink-500" x-text="pesan ? 'Buat akun tamu dulu untuk melanjutkan pemesanan. Pilihan kamar Anda tetap tersimpan.' : (instansi ? (kirimInstansi ? 'Isian Anda tetap tersimpan.' : 'Data penanggung jawab akan terisi otomatis.') : 'Lengkapi data berikut untuk membuat akun tamu.')">Lengkapi data berikut untuk membuat akun tamu.</div>
                            </div>
                            @include('partials.ringkasan-masuk-pesan')

                            {{-- Dikirim lewat fetch: bila ada yang salah, halaman tidak dimuat ulang dan isian tetap ada.
                                 Pesan galat tampil di samping label agar tinggi kartu tidak berubah. --}}
                            <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-3" novalidate
                                  x-data="formDaftar(@js($daftarAwal))" @submit.prevent="kirim($el)" @isi-akun.window="isi.phone = $event.detail.hp">
                                @csrf
                                <input type="hidden" name="kembali" :value="kembali">
                                {{-- HP: nama, telepon, email selebar penuh; kata sandi dan ulangi berdampingan, lalu bilah kekuatan --}}
                                <div class="flex flex-none flex-col gap-2.5 max-md:grid max-md:grid-cols-2 max-md:gap-x-2.5 max-md:gap-y-3">
                                    @foreach ([
                                        ['name', 'Nama lengkap', 'text', 'user-muted', 'Nama lengkap Anda', 'name', null, null],
                                        ['phone', 'Nomor telepon', 'tel', 'phone-muted', '08xxxxxxxxxx', 'tel', null, 'tel'],
                                        ['email', 'Email', 'email', 'mail-muted', 'Alamat email Anda', 'email', null, 'email'],
                                        ['password', 'Kata sandi', 'password', 'lock-muted', 'Minimal 8 karakter', 'new-password', 'lihat1', null],
                                        ['password_confirmation', 'Konfirmasi kata sandi', 'password', 'lock-muted', 'Ulangi kata sandi', 'new-password', 'lihat2', null],
                                    ] as [$field, $label, $type, $icon, $placeholder, $autocomplete, $lihat, $inputmode])
                                        @php($galatServer = $errors->register->first($field))
                                        <label @class(['block flex-none min-w-0 max-md:col-span-2', 'max-md:order-1' => $field === 'password_confirmation'])>
                                            <span class="flex items-baseline justify-between gap-3">
                                                @if ($field === 'password_confirmation')
                                                    <span class="wt-field-label flex-none"><span class="md:hidden">Ulangi kata sandi</span><span class="max-md:hidden">{{ $label }}</span> <x-tanda-wajib /></span>
                                                @else
                                                    <span class="wt-field-label flex-none">{{ $label }} <x-tanda-wajib /></span>
                                                @endif
                                                {{-- Di HP pesan salah tampil di bawah isian --}}
                                                <span x-show="pesan('{{ $field }}')" x-text="pesan('{{ $field }}')" :title="pesan('{{ $field }}')" @unless ($galatServer) x-cloak @endunless
                                                      class="min-w-0 truncate text-[11px] font-medium text-status-dirty max-md:hidden">{{ $galatServer }}</span>
                                            </span>
                                            <span @class(['wt-line-field h-9', 'is-invalid' => $galatServer]) :class="pesan('{{ $field }}') && 'is-invalid'">
                                                <img src="{{ asset("ds/icons/{$icon}.svg") }}" alt="" width="16" height="16" class="flex-none">
                                                <input id="daftar-{{ $field }}" x-model="isi.{{ $field }}" @input="hapus('{{ $field }}')"
                                                       @if ($lihat) :type="{{ $lihat }} ? 'text' : 'password'" @endif
                                                       type="{{ $type }}" name="{{ $field }}" value="{{ $daftarAwal['isi'][$field] ?? '' }}" placeholder="{{ $placeholder }}" autocomplete="{{ $autocomplete }}" aria-required="true"
                                                       @if ($inputmode) inputmode="{{ $inputmode }}" @endif
                                                       @if ($lihat) :placeholder="sempit ? '••••••••' : @js($placeholder)" @endif
                                                       :aria-invalid="pesan('{{ $field }}') ? 'true' : 'false'" :aria-describedby="pesan('{{ $field }}') ? 'daftar-{{ $field }}-galat' : null">
                                                @if ($lihat)
                                                    <button type="button" @click="{{ $lihat }} = !{{ $lihat }}" :title="{{ $lihat }} ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" class="flex border-0 bg-transparent p-0 pointer-coarse:-my-3 pointer-coarse:-mr-3 pointer-coarse:h-11 pointer-coarse:w-11 pointer-coarse:items-center pointer-coarse:justify-center" aria-label="Tampilkan kata sandi" :aria-label="{{ $lihat }} ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" data-mata>
                                                        <img x-show="!{{ $lihat }}" src="{{ asset('ds/icons/eye-muted.svg') }}" alt="" width="16" height="16">
                                                        <img x-show="{{ $lihat }}" x-cloak src="{{ asset('ds/icons/eye-off-muted.svg') }}" alt="" width="16" height="16">
                                                    </button>
                                                @endif
                                            </span>
                                            <span id="daftar-{{ $field }}-galat" x-show="pesan('{{ $field }}')" x-text="pesan('{{ $field }}')" @unless ($galatServer) x-cloak @endunless
                                                  class="mt-1.5 block text-xs text-[#F0A29C] md:hidden">{{ $galatServer }}</span>
                                        </label>
                                    @endforeach
                                    {{-- Bilah kekuatan kata sandi (HP): petunjuk saja, aturan server tidak berubah --}}
                                    <div class="col-span-2 md:hidden" aria-live="polite" data-kekuatan-sandi>
                                        <div x-show="isi.password" x-cloak>
                                            <div class="grid grid-cols-4 gap-[5px]" aria-hidden="true">
                                                @for ($n = 1; $n <= 4; $n++)
                                                    <span class="h-1 rounded-full" :class="kekuatan >= {{ $n }} ? 'bg-[#E2B48A]' : 'bg-[rgba(242,235,220,.14)]'"></span>
                                                @endfor
                                            </div>
                                            <div class="mt-1.5 text-[11.5px]" :class="kekuatan <= 1 ? 'text-[#F0A29C]' : 'text-[#E2B48A]'" x-text="'Kekuatan kata sandi: ' + labelKekuatan"></div>
                                        </div>
                                        <div x-show="!isi.password" class="text-[11.5px] text-[rgba(242,235,220,.5)]">Minimal 8 karakter.</div>
                                    </div>
                                </div>
                                <button type="submit" :disabled="proses" :aria-busy="proses" x-text="proses ? 'Memproses…' : 'Buat akun'"
                                        class="h-11 w-full flex-none rounded-[10px] border-0 bg-clay-500 font-display text-[13px] font-semibold sm:text-xs uppercase tracking-[.16em] text-cream-50 hover:bg-clay-600 disabled:cursor-wait disabled:opacity-70 max-md:h-[52px] max-md:rounded-full max-md:bg-[#E2B48A] max-md:font-extrabold max-md:tracking-[.14em] max-md:text-brown-950 max-md:hover:bg-[#EBC39D] max-md:mt-2.5">Buat akun</button>
                            </form>

                            {{-- Akun Google baru diarahkan melengkapi nomor telepon, lalu dibuat sebagai customer --}}
                            {{-- HP: teks persetujuan langsung di bawah tombol Buat akun, Google sesudahnya (order) --}}
                            <div class="flex flex-none items-center gap-3 text-xs text-ink-500 max-md:my-1.5 max-md:text-[rgba(242,235,220,.5)] max-md:order-2"><span class="h-px flex-1 bg-cream-300 max-md:bg-[rgba(242,235,220,.14)]"></span>atau<span class="h-px flex-1 bg-cream-300 max-md:bg-[rgba(242,235,220,.14)]"></span></div>
                            <a href="{{ route('auth.google') }}" :href="@js(route('auth.google')) + '?kembali=' + encodeURIComponent(kembali)" data-google
                               class="flex h-11 w-full flex-none items-center justify-center gap-2.5 rounded-[10px] border border-cream-300 bg-cream-50 text-sm font-medium text-ink-900 hover:border-[#D8CBB0] hover:bg-row-hover hover:text-ink-900 hover:no-underline max-md:h-[50px] max-md:rounded-full max-md:border-[rgba(242,235,220,.22)] max-md:bg-transparent max-md:font-semibold max-md:text-[#FFFDF6] max-md:hover:border-[rgba(242,235,220,.36)] max-md:hover:bg-[rgba(242,235,220,.06)] max-md:hover:text-[#FFFDF6] max-md:order-2">
                                @include('partials.google-icon')
                                Daftar dengan Google
                            </a>

                            <div class="flex-none text-center text-xs leading-[1.6] text-ink-500 max-md:order-1 max-md:mt-1 max-md:text-[11.5px] max-md:leading-normal max-md:text-[rgba(242,235,220,.5)]">
                                <p class="m-0">Dengan mendaftar, Anda menyetujui <a href="#" class="font-semibold text-olive-600 max-md:text-[#E2B48A]">Syarat dan Ketentuan</a> serta <a href="#" class="font-semibold text-olive-600 max-md:text-[#E2B48A]">Kebijakan Privasi</a>.</p>
                                {{-- Di layar lebar tombol Masuk sudah ada di panel foto; di HP diganti tab Masuk/Daftar --}}
                                <div x-show="sempit" x-cloak class="mt-1 max-md:hidden">Sudah punya akun?
                                    <button type="button" @click="ganti('masuk')" class="wt-sentuh border-0 bg-transparent p-0 text-xs font-semibold text-clay-500">Masuk di sini</button>
                                </div>
                            </div>
                        </div>

                        {{-- Panel foto yang bergeser --}}
                        <div x-show="!sempit" class="absolute inset-y-0 z-[2] w-1/2 overflow-hidden bg-brown-800"
                             style="transition:left 650ms var(--ease-slide)" :style="{ left: up ? '50%' : '0' }">
                            <img src="{{ asset('ds/img/bangunan_depan.png') }}" alt="" class="absolute inset-0 h-full w-full object-cover opacity-[.22]">
                            <div class="absolute inset-0 bg-[linear-gradient(180deg,rgba(62,42,28,.55),rgba(62,42,28,.92))]"></div>
                            <div class="absolute inset-4 rounded-[10px] border border-[rgba(242,235,220,.22)]"></div>
                            <img src="{{ asset('ds/logo/wismatrans-landscape-cream-clear.png') }}" alt="Wisma Trans"
                                 class="absolute inset-x-0 top-11 mx-auto block h-[38px] w-auto max-w-[calc(100%-80px)] object-contain">
                            <div class="absolute inset-0 flex flex-col items-center justify-center px-14 text-center">
                                <div class="grid w-full">
                                    <div x-show="!instansi" class="flex flex-col items-center gap-3.5 [grid-area:1/1]" style="transition:opacity 400ms ease" :style="{ opacity: up ? 0 : 1 }">
                                        <div class="h-px w-7 bg-sand-300"></div>
                                        <div class="font-display text-[22px] font-semibold uppercase leading-[1.4] tracking-[.08em] text-cream-150">Tamu baru?</div>
                                        <div class="max-w-[260px] text-sm leading-[1.7] text-[rgba(242,235,220,.78)]">Buat akun agar semua pesanan kamar, restoran, dan aula tersimpan di satu tempat.</div>
                                    </div>
                                    {{-- Konteks instansi: manfaat akun untuk pengajuan --}}
                                    <div x-show="instansi" x-cloak class="flex flex-col items-center gap-3.5 [grid-area:1/1]" style="transition:opacity 400ms ease" :style="{ opacity: up ? 0 : 1 }" data-panel-instansi>
                                        <div class="h-px w-7 bg-sand-300"></div>
                                        <div class="font-display text-[22px] font-semibold uppercase leading-[1.4] tracking-[.08em] text-cream-150">Ajukan lebih cepat dengan akun</div>
                                        <div class="max-w-[280px] text-sm leading-[1.7] text-[rgba(242,235,220,.78)]">Pengajuan dan statusnya tersimpan di Pesanan Saya.</div>
                                        <ul class="m-0 flex list-none flex-col gap-2 p-0 text-left text-sm text-cream-150">
                                            @foreach (['Data penanggung jawab terisi otomatis', 'Cek status pengajuan kapan saja'] as $poin)
                                                <li class="flex items-start gap-2"><x-tamu.ikon nama="centang" ukuran="16" class="mt-0.5 flex-none text-sand-300" />{{ $poin }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    <div class="flex flex-col items-center gap-3.5 [grid-area:1/1]" style="transition:opacity 400ms ease" :style="{ opacity: up ? 1 : 0 }">
                                        <div class="h-px w-7 bg-sand-300"></div>
                                        <div class="font-display text-[22px] font-semibold uppercase leading-[1.4] tracking-[.08em] text-cream-150">Sudah punya akun?</div>
                                        <div class="max-w-[260px] text-sm leading-[1.7] text-[rgba(242,235,220,.78)]">Silakan masuk untuk melihat dan memantau pesanan Anda.</div>
                                    </div>
                                </div>
                                <button type="button" @click="ganti(up ? 'masuk' : 'daftar')" x-text="up ? 'Masuk' : 'Daftar'"
                                        class="mt-[26px] h-11 min-w-40 rounded-[10px] border border-[rgba(242,235,220,.55)] bg-transparent px-[26px] font-display text-xs font-semibold uppercase tracking-[.16em] text-cream-150 hover:bg-[rgba(242,235,220,.12)]"></button>
                            </div>
                            <div class="absolute inset-x-0 bottom-10 whitespace-nowrap text-center font-display text-[10.5px] font-semibold uppercase tracking-[.24em] sm:text-[10px] text-sand-300">Simple · Clean · Favour</div>
                        </div>

                        <button type="button" @click="tutup()" title="Tutup"
                                class="max-md:hidden absolute right-4 top-7 z-[3] flex h-[34px] w-[34px] items-center justify-center rounded-lg border-0 bg-transparent pointer-coarse:right-2 pointer-coarse:top-5 pointer-coarse:h-11 pointer-coarse:w-11"
                                :class="up && !sempit ? 'hover:bg-[rgba(242,235,220,.12)]' : 'hover:bg-cream-200'">
                            <img x-show="up && !sempit" src="{{ asset('ds/icons/x-cream.svg') }}" alt="Tutup" width="16" height="16">
                            <img x-show="!(up && !sempit)" src="{{ asset('ds/icons/x-olive.svg') }}" alt="Tutup" width="16" height="16">
                        </button>
                    </div>
                </div>
            </div>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        // Aturan sama dengan RegisterController, supaya kesalahan umum langsung terlihat tanpa menunggu server
        // Lupa kata sandi: minta tautan atur ulang lewat email atau nomor WhatsApp
        Alpine.data('formLupa', () => ({
            email: '',
            galat: '',
            proses: false,
            terkirim: false,
            goyang: false,
            get lewatHp() { return !this.email.includes('@'); },

            mulai(email) {
                this.email = email;
                this.galat = '';
                this.terkirim = false;
                setTimeout(() => this.$refs.email.focus(), 80);
            },
            salah(pesan) {
                this.galat = pesan;
                this.goyang = false;
                this.$nextTick(() => { this.goyang = true; setTimeout(() => { this.goyang = false; }, 450); this.$refs.email.focus(); });
            },

            async kirim(form) {
                if (this.proses) return;
                const email = this.email.trim();
                if (!email) return this.salah('Email atau nomor WhatsApp wajib diisi.');
                if (email.includes('@') && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return this.salah('Format email tidak valid.');

                this.proses = true;
                try {
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: new FormData(form),
                    });
                    if (res.ok) {
                        this.terkirim = true;
                    } else if (res.status === 422) {
                        this.salah(Object.values((await res.json()).errors)[0][0]);
                    } else if (res.status === 419) {
                        Alpine.store('toasts').tampil('Sesi Anda sudah berakhir. Muat ulang halaman, lalu coba lagi.', '#D4514A');
                    } else {
                        Alpine.store('toasts').tampil('Terjadi kesalahan pada server. Silakan coba lagi.', '#D4514A');
                    }
                } catch {
                    Alpine.store('toasts').tampil('Tidak dapat terhubung ke server. Periksa koneksi internet Anda, lalu coba lagi.', '#D4514A');
                }
                this.proses = false;
            },
        }));

        // Formulir masuk: galat tampil di tempat, email tetap terisi, kata sandi dipilih agar mudah diketik ulang
        Alpine.data('formMasuk', (awal) => ({
            isi: { login: awal.login, password: '' },
            galat: awal.galat,
            salah: { login: !!awal.galat, password: false },
            proses: false,
            goyang: false,

            bersihkan() {
                this.galat = '';
                this.salah = { login: false, password: false };
            },
            tampilkan(pesan, salah, fokus) {
                this.galat = pesan;
                this.salah = salah;
                this.goyang = false;
                this.$nextTick(() => {
                    this.goyang = true;
                    setTimeout(() => { this.goyang = false; }, 450);
                    fokus.focus();
                    fokus.select();
                });
            },

            async kirim(form) {
                if (this.proses) return;
                if (!this.isi.login.trim()) return this.tampilkan('Email atau nomor telepon wajib diisi.', { login: true }, this.$refs.login);
                if (!this.isi.password) return this.tampilkan('Kata sandi wajib diisi.', { password: true }, this.$refs.sandi);

                const gagal = (teks) => Alpine.store('toasts').tampil(teks, '#D4514A');
                this.proses = true;
                try {
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: new FormData(form),
                    });
                    if (res.ok) {
                        window.location.href = (await res.json()).redirect;
                        return; // tombol tetap "Memproses…" sampai halaman berpindah
                    }
                    if (res.status === 422) {
                        const { errors } = await res.json();
                        if (errors.password && !errors.login) {
                            this.tampilkan(errors.password[0], { password: true }, this.$refs.sandi);
                        } else {
                            // Email/sandi salah atau terlalu banyak percobaan: tandai keduanya, ketik ulang sandi
                            this.tampilkan(errors.login[0], { login: true, password: true }, this.$refs.sandi);
                        }
                    } else if (res.status === 419) {
                        gagal('Sesi Anda sudah berakhir. Muat ulang halaman, lalu coba lagi.');
                    } else {
                        gagal('Terjadi kesalahan pada server. Silakan coba lagi.');
                    }
                } catch {
                    gagal('Tidak dapat terhubung ke server. Periksa koneksi internet Anda, lalu coba lagi.');
                }
                this.proses = false;
            },
        }));

        Alpine.data('formDaftar', (awal) => ({
            isi: { name: '', phone: '', email: '', password: '', password_confirmation: '', ...awal.isi },
            galat: awal.galat,
            proses: false,
            lihat1: false,
            lihat2: false,

            get beda() {
                return this.isi.password_confirmation !== '' && this.isi.password_confirmation !== this.isi.password;
            },

            // Bilah kekuatan kata sandi (HP): +1 panjang >= 8, angka, huruf besar dan kecil, simbol
            get kekuatan() {
                const s = this.isi.password;
                return (s.length >= 8) + /\d/.test(s) + (/[a-z]/.test(s) && /[A-Z]/.test(s)) + /[^A-Za-z0-9]/.test(s);
            },
            get labelKekuatan() {
                return ['Lemah', 'Lemah', 'Cukup', 'Kuat', 'Sangat kuat'][this.kekuatan];
            },

            pesan(field) {
                return this.galat[field] || (field === 'password_confirmation' && this.beda ? 'Tidak sesuai.' : '');
            },

            hapus(field) {
                delete this.galat[field];
            },

            periksa() {
                const g = {};
                const isi = this.isi;
                // Sama seperti PersonName::normalize(): apostrof ponsel jadi ' dan spasi dirapikan
                const nama = isi.name.replace(/[’‘ʼ`]/g, "'").replace(/\s+/g, ' ').trim();
                const email = isi.email.trim().toLowerCase();
                let hp = isi.phone.replace(/\D/g, '');
                if (hp.startsWith('62')) hp = '0' + hp.slice(2);
                else if (hp.startsWith('8')) hp = '0' + hp;

                if (!nama) g.name = 'Wajib diisi.';
                else if (nama.length < 3) g.name = 'Minimal 3 huruf.';
                else if (!new RegExp(awal.polaNama, 'u').test(nama)) g.name = awal.pesanNama;

                if (!isi.phone.trim()) g.phone = 'Wajib diisi.';
                else if (/[^\d\s+\-().]/.test(isi.phone) || !new RegExp(awal.polaHp).test(hp) || /(\d)\1{6,}/.test(hp.slice(4))) {
                    g.phone = 'Nomor tidak valid, contoh 0812xxxxxxxx.';
                }

                if (!email) g.email = 'Wajib diisi.';
                else if (!new RegExp(awal.polaEmail).test(email)) g.email = 'Format email tidak valid.';
                else {
                    const benar = awal.salahKetik[email.split('@')[1]];
                    if (benar) g.email = `Mungkin maksud Anda @${benar}?`;
                }

                if (!isi.password) g.password = 'Wajib diisi.';
                else if (isi.password.length < 8) g.password = 'Minimal 8 karakter.';
                else if (isi.password.length > 72) g.password = 'Maksimal 72 karakter.';

                if (!isi.password_confirmation) g.password_confirmation = 'Wajib diisi.';

                return g;
            },

            fokusGalat() {
                const pertama = ['name', 'phone', 'email', 'password', 'password_confirmation'].find((f) => this.pesan(f));
                if (pertama) document.getElementById('daftar-' + pertama)?.focus();
            },

            async kirim(form) {
                if (this.proses) return;
                this.galat = this.periksa();
                if (this.beda || Object.keys(this.galat).length) return this.fokusGalat();

                const gagal = (teks) => Alpine.store('toasts').tampil(teks, '#D4514A');
                this.proses = true;
                try {
                    const res = await fetch(form.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                        body: new FormData(form),
                    });

                    if (res.ok) {
                        window.location.href = (await res.json()).redirect;
                        return; // tombol tetap "Memproses…" sampai halaman berpindah
                    }

                    if (res.status === 422) {
                        const { errors } = await res.json();
                        this.galat = Object.fromEntries(Object.entries(errors).map(([f, pesan]) => [f, pesan[0]]));
                        this.fokusGalat();
                    } else if (res.status === 419) {
                        gagal('Sesi Anda sudah berakhir. Muat ulang halaman, lalu coba lagi.');
                    } else {
                        gagal('Terjadi kesalahan pada server. Silakan coba lagi.');
                    }
                } catch {
                    gagal('Tidak dapat terhubung ke server. Periksa koneksi internet Anda, lalu coba lagi.');
                }
                this.proses = false;
            },
        }));
    });
</script>
@endpush
