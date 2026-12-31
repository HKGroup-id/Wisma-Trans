@php
    use App\Support\PilihanKamar;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $wa = 'https://wa.me/'.$wisma['whatsapp'].'?text='.rawurlencode('Halo Wisma Trans, saya ingin menanyakan ketersediaan kamar'.($cari->aktif() ? ' untuk '.$cari->rentang() : '').'.');
    $jumlahKamar = $tipe->sum(fn ($t) => $t->rooms->count());
    // Latar kepala halaman: semua foto di public/ds/img/kamar (urut nama berkas), bergantian; cadangan kamar-hotel.jpg
    $latar = collect(glob(public_path('ds/img/kamar/*')) ?: [])
        ->filter(fn ($f) => in_array(strtolower(pathinfo($f, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'webp'], true))
        ->map(fn ($f) => asset('ds/img/kamar/'.basename($f)))->sort()->values();
    if ($latar->isEmpty()) {
        $latar = collect([asset('ds/img/kamar-hotel.jpg')]);
    }
@endphp

<div class="animate-wt-masuk"
     x-data="cariKamar(@js(['hariIni' => today()->toDateString(), 'masuk' => $cari->masuk?->toDateString(), 'keluar' => $cari->keluar?->toDateString(), 'kamar' => $susunanTamu, 'batasTamu' => $batasTamu]))"
     @resize.window.debounce.150ms="lebar = window.innerWidth">

    {{-- Kepala halaman --}}
    <section class="relative isolate overflow-hidden bg-brown-900 max-md:h-[340px]">
        {{-- Foto kamar bergantian pelan (crossfade); diam bila pengguna memilih kurangi gerakan --}}
        <div class="absolute inset-0 -z-10 max-md:[&>img.opacity-40]:opacity-100" aria-hidden="true" data-latar-kamar="{{ $latar->count() }}"
             x-data="{ i: 0, n: {{ $latar->count() }} }"
             x-init="if (n > 1 && ! matchMedia('(prefers-reduced-motion: reduce)').matches) setInterval(() => { if (! document.hidden) i = (i + 1) % n }, 6000)">
            @foreach ($latar as $url)
                <img src="{{ $url }}" alt="" @if (! $loop->first) loading="lazy" @endif
                     :class="i === {{ $loop->index }} ? 'opacity-40' : 'opacity-0'"
                     @class(['absolute inset-0 h-full w-full object-cover object-[center_45%] transition-opacity duration-[1500ms] ease-in-out', 'opacity-40' => $loop->first, 'opacity-0' => ! $loop->first])>
            @endforeach
        </div>
        <div class="absolute inset-0 -z-10 bg-[linear-gradient(90deg,rgba(62,42,28,.94),rgba(62,42,28,.55))] max-md:bg-[linear-gradient(180deg,rgba(62,42,28,.25),rgba(62,42,28,.55)_45%,rgba(62,42,28,.96))]"></div>
        <div class="wt-container pb-16 pt-7 sm:pb-24 sm:pt-14 max-md:flex max-md:h-full max-md:flex-col max-md:justify-end max-md:!pb-[74px] max-md:!pt-0">
            <div class="font-display text-[10px] font-semibold uppercase tracking-[.26em] text-sand-300 sm:text-[11px] max-md:flex max-md:items-center max-md:gap-2.5"><span class="h-px w-7 flex-none bg-sand-300 md:hidden" aria-hidden="true"></span>Menginap di Wisma Trans</div>
            <h1 class="mb-0 mt-3 font-display text-[30px] font-extrabold uppercase leading-tight tracking-[.04em] text-cream-50 max-sm:text-[28px] sm:text-[40px] max-md:!text-[34px] max-md:!leading-[1.05] max-sm:!text-[24px] max-sm:!leading-[1.15]">Pilih kamar</h1>
            <p class="mb-0 mt-2 max-w-[560px] text-[13.5px] text-[rgba(242,235,220,.82)] max-md:hidden sm:text-[15px]">
                {{ $tipe->count() }} tipe, {{ $jumlahKamar }} kamar. Check-in mulai {{ $ketentuan['checkIn'] }}, check-out paling lambat {{ $ketentuan['checkOut'] }} WITA.
            </p>
            {{-- HP: info yang sama sebagai pil --}}
            <ul class="m-0 mt-3.5 flex list-none flex-wrap gap-1.5 p-0 md:hidden" data-info-kepala-hp>
                @foreach (["{$tipe->count()} tipe · {$jumlahKamar} kamar", 'Check-in '.$ketentuan['checkIn'], 'Check-out '.$ketentuan['checkOut'].' WITA'] as $pil)
                    <li class="inline-flex h-7 items-center whitespace-nowrap rounded-full border border-cream-150/20 bg-cream-50/10 px-3 text-xs font-semibold text-cream-50">{{ $pil }}</li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- Pencarian --}}
    @php
        // Bilah cari ringkas HP: teks awal dari server (tanggal bawaan hari ini sampai besok), lalu diperbarui Alpine
        $hpMasuk = $cari->masuk ?? today();
        $hpKeluar = $cari->keluar ?? today()->addDay();
        $hpRentang = $hpMasuk->isSameMonth($hpKeluar) ? $hpMasuk->day.'–'.$hpKeluar->translatedFormat('j M') : $hpMasuk->translatedFormat('j M').' – '.$hpKeluar->translatedFormat('j M');
        $hpHari = $hpMasuk->translatedFormat('D').'–'.$hpKeluar->translatedFormat('D').' · '.(int) $hpMasuk->diffInDays($hpKeluar).' malam';
        $hpDewasa = collect($susunanTamu)->sum('dewasa');
        $hpAnak = collect($susunanTamu)->sum('anak');
    @endphp
    <div class="wt-container relative z-30 -mt-12 max-md:-mt-[52px]" x-ref="kotakCari">
        {{-- HP: satu bilah ringkas; mengetuk kolom membuka form lengkap (cariTerbuka) dengan kalender atau panel tamu yang sama --}}
        <div x-show="! cariTerbuka" class="flex items-stretch gap-1 rounded-[22px] bg-cream-50 p-2 max-[380px]:gap-0 max-[380px]:p-1.5 shadow-[0_22px_44px_rgba(55,40,28,.22)] md:hidden" data-cari-ringkas>
            <button type="button" @click="cariTerbuka = true; $nextTick(() => bukaKalender('masuk'))"
                    class="flex min-w-0 flex-1 flex-col items-start justify-center rounded-2xl border-0 bg-transparent px-3 py-1.5 max-[380px]:px-2 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300">
                <span class="wt-micro-label">Tanggal</span>
                <span class="mt-0.5 max-w-full truncate text-[14.5px] font-bold tabular-nums text-ink-900" x-text="rentangSingkat">{{ $hpRentang }}</span>
                <span class="max-w-full truncate text-[11.5px] text-ink-500" x-text="hariSingkat">{{ $hpHari }}</span>
            </button>
            <span class="my-2 w-px flex-none bg-cream-300" aria-hidden="true"></span>
            <button type="button" @click="cariTerbuka = true; $nextTick(() => { tutupKalender(); buka = true })"
                    class="flex min-w-0 flex-1 flex-col items-start justify-center rounded-2xl border-0 bg-transparent px-3 py-1.5 max-[380px]:px-2 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300">
                <span class="wt-micro-label">Tamu</span>
                <span class="mt-0.5 max-w-full truncate text-[14.5px] font-bold text-ink-900" x-text="dewasaSingkat">{{ $hpDewasa }} dewasa</span>
                <span class="max-w-full truncate text-[11.5px] text-ink-500" x-text="anakKamarSingkat">{{ $hpAnak ? $hpAnak.' anak · ' : '' }}{{ count($susunanTamu) }} kamar</span>
            </button>
            <button type="button" @click="cek()" aria-label="Cek ketersediaan" wire:loading.attr="disabled" wire:target="cek"
                    class="flex h-14 w-14 flex-none items-center justify-center self-center rounded-2xl border-0 bg-clay-500 text-cream-50 hover:bg-clay-600 disabled:cursor-wait disabled:opacity-80 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300">
                <x-tamu.ikon nama="cari" ukuran="22" wire:loading.remove wire:target="cek" />
                <span wire:loading wire:target="cek" class="h-5 w-5 animate-spin rounded-full border-2 border-cream-50 border-r-transparent" aria-hidden="true"></span>
            </button>
        </div>
        <form @submit.prevent="cek()" novalidate class="flex flex-wrap items-stretch rounded-md border border-cream-300 bg-cream-50 p-2 shadow-wt-lg max-md:hidden" :class="cariTerbuka && 'max-md:!flex'" data-form-cari>
            <x-tamu.rentang-tanggal class="flex-[2_1_400px]" />
            {{-- Kamar dan tamu: sama seperti di beranda --}}
            <div class="relative min-w-[260px] flex-[1_1_340px] px-5 py-3 md:border-l lg:max-w-[380px] md:border-cream-300" @click.outside="buka = false" @click="kalender = false">
                <span class="wt-micro-label mb-1.5 block">Kamar dan tamu</span>
                <button type="button" @click="buka = !buka" :aria-expanded="buka"
                        class="flex h-[42px] pointer-coarse:h-11 w-full items-center justify-between gap-2 rounded border border-cream-300 bg-cream-50 px-3 text-left text-[15px] text-ink-900">
                    <span class="min-w-0 truncate" x-text="ringkasTombol">{{ PilihanKamar::teksPencarian($susunanTamu) }}</span>
                    <img src="{{ asset('ds/icons/chevron-up.svg') }}" alt="" width="14" height="14" class="flex-none opacity-60 transition-transform" :class="buka ? '' : 'rotate-180'">
                </button>
                <x-tamu.pilih-tamu />
            </div>
            <div class="flex min-w-[190px] flex-col justify-center py-2 pl-5 pr-2 max-md:w-full max-md:pl-2 md:border-l md:border-cream-300">
                <button type="submit" wire:loading.attr="disabled" wire:target="cek" class="wt-btn-primary h-[52px] w-full px-6 text-[13px] tracking-[.1em] sm:text-xs disabled:cursor-wait disabled:opacity-80">
                    <span wire:loading.remove wire:target="cek">Cek ketersediaan</span>
                    {{-- Tanpa elipsis supaya tidak terbaca sebagai teks terpotong; ikon berputar menandakan sedang memuat --}}
                    <span wire:loading.flex wire:target="cek" class="hidden items-center gap-2.5" role="status">
                        <span class="h-4 w-4 flex-none animate-spin rounded-full border-2 border-cream-50 border-r-transparent" aria-hidden="true"></span>Mengecek
                    </span>
                </button>
                {{-- HP: tutup form lengkap tanpa mengecek, kembali ke bilah ringkas --}}
                <button type="button" @click="tutupKalender(); buka = false; cariTerbuka = false" class="mt-1 min-h-11 border-0 bg-transparent text-[13px] font-semibold text-ink-500 hover:text-ink-900 md:hidden">Tutup</button>
            </div>
        </form>
    </div>

    @if ($cari->aktif())
        @php
            [$m, $kl] = [$cari->masuk, $cari->keluar];
            $rentangSingkat = $m->isSameMonth($kl) ? $m->day.'–'.$kl->translatedFormat('j M') : $m->translatedFormat('j M').' – '.$kl->translatedFormat('j M');
        @endphp
        <div class="sticky top-[52px] z-30 h-0 sm:hidden"
             x-data="{ lewat: false }"
             x-init="(() => { const a = $el.previousElementSibling; if (a) new IntersectionObserver(([e]) => { lewat = ! e.isIntersecting && e.boundingClientRect.top < 64 }, { rootMargin: '-64px 0px 0px 0px' }).observe(a) })()">
            <div x-show="lewat" x-cloak :inert="! lewat"
                 x-transition:enter="transition duration-200 ease-out motion-reduce:transition-none" x-transition:enter-start="-translate-y-2 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
                 class="absolute inset-x-0 top-0 flex items-center gap-3 border-b border-cream-300 bg-cream-50 px-4 py-2 shadow-wt-xs" data-ringkasan-cari>
                <x-tamu.ikon nama="kalender" ukuran="18" class="flex-none text-clay-600" />
                <div class="min-w-0 flex-1 leading-tight">
                    <div class="truncate text-[13px] font-bold text-ink-900">{{ $rentangSingkat }} · {{ $cari->malam() }} malam</div>
                    <div class="truncate text-[11.5px] text-ink-500">{{ PilihanKamar::teksPencarian($susunanTamu) }}</div>
                </div>
                <button type="button" @click="ubahTanggal()" class="h-9 flex-none rounded border border-cream-400 bg-cream-50 px-3.5 text-xs font-semibold text-brown-800 hover:bg-cream-200">Ubah</button>
            </div>
        </div>
    @endif

    <div class="wt-container pb-16 pt-6 sm:pt-8 max-md:!pt-[34px]">
        @if ($cari->galat)
            <div class="mb-5 flex items-start gap-3 rounded-md border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-4 py-3 text-sm text-ink-900" role="alert">
                <x-tamu.ikon nama="info" ukuran="18" class="mt-0.5 text-status-dirty" />
                <span>{{ $cari->galat }}</span>
            </div>
        @endif

        {{-- Gagal memuat (jaringan atau server) --}}
        <div x-show="gagal" x-cloak class="mb-5 flex flex-wrap items-center gap-3 rounded-md border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-4 py-3 text-sm" role="alert">
            <x-tamu.ikon nama="info" ukuran="18" class="text-status-dirty" />
            <span class="min-w-0 flex-1">Tidak bisa memuat data kamar. Periksa koneksi lalu coba lagi.</span>
            <button type="button" @click="cek()" class="h-9 rounded border border-cream-400 bg-cream-50 px-4 text-xs font-semibold text-brown-800 hover:bg-cream-200">Coba lagi</button>
        </div>

        {{-- Judul hasil --}}
        <div class="mb-5 flex flex-wrap items-end justify-between gap-2">
            <div class="max-md:w-full">
                <div class="max-md:flex max-md:items-baseline max-md:justify-between max-md:gap-3">
                    <h2 class="m-0 font-display text-lg font-extrabold uppercase tracking-[.04em] max-md:text-[22px] max-sm:text-[20px] max-md:normal-case max-md:tracking-normal">{{ $cari->aktif() ? 'Ketersediaan kamar' : 'Tipe kamar' }}</h2>
                    <span class="flex-none text-xs font-semibold text-ink-500 md:hidden">{{ $tipe->count() }} tipe</span>
                </div>
                <p class="mb-0 mt-1 text-sm text-ink-500 max-md:text-[13px]">
                    @if ($cari->aktif())
                        {{ $cari->masuk->translatedFormat('D, j M') }} – {{ $cari->keluar->translatedFormat('D, j M Y') }} · {{ $cari->malam() }} malam · {{ PilihanKamar::teksPencarian($susunanTamu) }}
                    @else
                        Pilih tanggal menginap untuk melihat ketersediaan. Jenis kasur dipilih di halaman detail tiap tipe.
                    @endif
                </p>
                @if ($saran)
                    <p class="mb-0 mt-1 flex items-start gap-1.5 text-[13px] text-clay-600" data-saran-tipe><x-tamu.ikon nama="info" ukuran="15" class="mt-px flex-none" />{{ $saran }}</p>
                @endif
            </div>
            <span class="text-xs text-ink-500">Harga per kamar per malam, termasuk pajak &amp; sarapan</span>
        </div>

        @if ($pesanLagi)
            {{-- Tamu langganan: tipe dan jenis kasur kamar yang paling sering ditempati, ke halaman detail dengan kasur itu ditandai --}}
            <section class="mb-5 flex items-center gap-4 rounded-xl border border-cream-300 bg-cream-50 p-3 pr-4 shadow-wt-xs sm:p-4" aria-label="Pesan lagi" data-pesan-lagi>
                <div class="h-16 w-20 flex-none overflow-hidden rounded-lg bg-cream-200 sm:h-[72px] sm:w-24">
                    @if ($pesanLagi['foto'])
                        <img src="{{ $pesanLagi['foto'] }}" alt="Foto {{ $pesanLagi['tipe']->name }}" loading="lazy" class="h-full w-full object-cover">
                    @else
                        <span class="flex h-full w-full items-center justify-center text-clay-600" aria-hidden="true"><x-tamu.ikon nama="kasur" ukuran="24" /></span>
                    @endif
                </div>
                <div class="min-w-0 flex-1">
                    <div class="font-display text-[15px] font-bold text-ink-900">Pesan lagi {{ $pesanLagi['tipe']->name }} · {{ $pesanLagi['kasur'] }}</div>
                    <div class="mt-0.5 text-[13px] text-ink-500">Terakhir menginap {{ $pesanLagi['terakhir'] }}</div>
                </div>
                <a href="{{ $pesanLagi['url'] }}" class="wt-btn-primary h-10 flex-none px-4 text-xs tracking-[.08em]" data-tombol-pesan-lagi>Pesan lagi</a>
            </section>
        @endif

        @if ($semuaPenuh)
            <div class="mb-5 rounded-md border border-cream-300 bg-cream-200 px-5 py-5 sm:px-6" wire:loading.remove wire:target="cek">
                <p class="m-0 font-semibold text-ink-900">Semua kamar penuh untuk {{ $cari->rentang() }}.</p>
                <p class="mb-0 mt-1 text-sm text-ink-500">Coba tanggal lain atau hubungi kami.</p>
                <div class="mt-4 flex flex-wrap gap-2.5">
                    <button type="button" @click="ubahTanggal()" class="wt-btn-primary h-10 px-5 text-xs tracking-[.08em]">Ubah tanggal</button>
                    <a href="{{ $wa }}" target="_blank" rel="noopener" class="wt-btn-outline h-10 gap-2 px-5 text-xs tracking-[.08em]">
                        <x-tamu.ikon nama="whatsapp" ukuran="18" />Hubungi via WhatsApp
                    </a>
                </div>
            </div>
        @endif

        @if ($rekomendasi)
            {{-- Rekomendasi untuk pencarian beberapa kamar; tombolnya mengisi keranjang dengan kombinasi ini.
                 ≥ lg: kiri isi (flex-1), kanan total + tombol (lebar tetap, tidak pernah turun); < lg: total dan tombol di bawah. --}}
            @php $duaKolom = count($rekomendasi['kamar']) > 3; @endphp
            <section class="relative mb-5 overflow-hidden rounded-xl border border-[rgba(181,113,74,.35)] bg-cream-50 shadow-wt-xs" wire:loading.remove wire:target="cek" data-rekomendasi>
                <span class="absolute inset-y-0 left-0 w-1 bg-clay-500" aria-hidden="true"></span>
                <div class="flex flex-col lg:flex-row">
                    <div class="min-w-0 flex-1 p-5 sm:p-6">
                        <div class="inline-flex items-center gap-1.5 rounded-full bg-[rgba(181,113,74,.1)] px-2.5 py-1 text-[11px] font-semibold uppercase tracking-[.1em] text-clay-600">
                            <img src="{{ asset('ds/icons/sparkles.svg') }}" alt="" width="12" height="12">Rekomendasi untuk {{ count($rekomendasi['kamar']) }} kamar
                        </div>
                        <h3 class="mb-0 mt-2.5 font-display text-lg font-extrabold uppercase tracking-[.03em]">{{ $rekomendasi['judul'] }}</h3>
                        <p class="mb-0 mt-1 text-sm text-ink-500">Kombinasi termurah yang muat untuk semua tamu dan masih tersedia di tanggal ini.</p>
                        <ul @class(['m-0 mt-4 grid list-none grid-cols-1 border-t border-dashed border-cream-300 p-0', 'xl:grid-cols-2 xl:gap-x-8' => $duaKolom]) data-rekomendasi-kamar>
                            @foreach ($rekomendasi['kamar'] as $k)
                                {{-- Kiri: kamar dan penghuni; kanan: tipe · kasur, jenis kasur lain yang juga muat di baris kecil --}}
                                <li class="grid grid-cols-[auto_minmax(0,1fr)] items-start gap-x-4 border-b border-dashed border-cream-300 py-2.5 text-[13px]">
                                    <span class="leading-snug">
                                        <span class="block font-semibold text-ink-900">Kamar {{ $k['no'] }}</span>
                                        <span class="block text-ink-500">{{ $k['tamu'] }}</span>
                                    </span>
                                    <span class="min-w-0 text-right leading-snug">
                                        <span class="inline-flex items-center gap-1.5 text-ink-900"><x-tamu.ikon nama="kasur" ukuran="14" class="flex-none text-clay-600" />{{ $k['tipe'] }} · {{ $k['kasur'] }}</span>
                                        @if ($k['lain'])
                                            <span class="block text-xs text-ink-500">atau {{ implode(', ', $k['lain']) }}</span>
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="flex flex-col gap-3 border-t border-cream-300 p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6 lg:w-[260px] lg:flex-none lg:flex-col lg:items-stretch lg:justify-start lg:border-l lg:border-t-0">
                        <div class="flex flex-col sm:items-start lg:items-end">
                            <span class="text-xs text-ink-500">Total {{ $cari->malam() }} malam</span>
                            <span class="font-display text-[20px] sm:text-[26px] font-extrabold leading-tight tabular-nums text-ink-900">{{ $rp($rekomendasi['total']) }}</span>
                        </div>
                        <button type="button" wire:click="isiOtomatis" wire:loading.attr="disabled" wire:target="isiOtomatis"
                                class="wt-btn-primary wt-muat-tengah h-11 w-full px-6 text-xs tracking-[.08em] sm:w-auto lg:w-full" data-isi-otomatis>Masukkan ke keranjang</button>
                    </div>
                </div>
            </section>
        @endif

        {{-- Kerangka kartu saat mengecek --}}
        <div wire:loading.flex wire:target="cek" class="hidden flex-col gap-5" aria-hidden="true">
            @for ($k = 0; $k < min(3, max(1, $tipe->count())); $k++)
                <div class="grid animate-pulse overflow-hidden rounded-lg border border-cream-300 bg-cream-50 lg:grid-cols-[minmax(0,360px)_minmax(0,1fr)]">
                    <div class="aspect-[16/10] bg-cream-200 lg:aspect-auto lg:min-h-[240px]"></div>
                    <div class="flex flex-col gap-3 p-5 sm:p-6">
                        <div class="h-5 w-44 rounded bg-cream-200"></div>
                        <div class="h-3.5 w-full max-w-[420px] rounded bg-cream-200"></div>
                        <div class="h-3.5 w-3/5 rounded bg-cream-200"></div>
                        <div class="mt-2 flex gap-2"><div class="h-7 w-16 rounded-full bg-cream-200"></div><div class="h-7 w-16 rounded-full bg-cream-200"></div><div class="h-7 w-16 rounded-full bg-cream-200"></div></div>
                        <div class="mt-auto h-10 w-40 rounded bg-cream-200"></div>
                    </div>
                </div>
            @endfor
        </div>

        {{-- Kartu tipe kamar: info ringkas di tengah, harga + jenis kasur + satu tombol di kanan. Setelah pencarian, tipe termurah
             yang memuat semua tamu dalam 1 kamar diberi garis tepi dan penanda hijau (#1F9D36) "Cocok untuk ..." dan naik ke urutan pertama (DaftarKamar::penandaCocok).
             Sisanya urut termurah, habis di bawah. Semua tipe tampil normal walau tidak muat semua tamu dalam 1 kamar (tamu bisa
             memesan beberapa kamar; kecukupan diperiksa di bar pilihan dan halaman pemesan). Kartu habis cukup bertanda teks:
             lencana netral di atas judul, tombol "Penuh", dan kasur habis tercoret. --}}
        <div wire:loading.remove wire:target="cek" class="flex flex-col gap-5 max-md:gap-[22px]">
            @forelse ($tipe as $t)
                @php
                    $urlDetail = route('kamar.tipe', ['kode' => Str::lower($t->code)] + $queryCari);
                    $fasilitas = $t->facilities;
                    $cocokSusunan = $penanda && $penanda['id'] === $t->id;
                    $redup = $t->habis;
                    // HP: baris di atas foto (kapasitas dan luas) dan baris sorotan + fasilitas utama
                    $luasHp = $t->luasTeks();
                    $sorotanHp = $t->keunggulan();
                    $fasilitasHp = $fasilitas->take(3)->pluck('name');
                    $lebihHp = max(0, $fasilitas->count() - 3);
                @endphp
                {{-- Seluruh kartu menuju halaman detail (seperti foto, judul, dan "Lihat detail"). Klik pada tautan/tombol di dalamnya
                     tetap menjalankan aksinya sendiri; teks yang sedang diblok tidak memicu pindah halaman; Ctrl/Cmd+klik membuka tab baru.
                     Untuk keyboard dan pembaca layar tetap lewat tautan judul dan "Lihat detail & foto". --}}
                <article wire:key="tipe-{{ $t->id }}" data-tipe-kamar="{{ $t->code }}" 
                         data-kartu-tautan="{{ $urlDetail }}"
                         @click="if (! $event.target.closest('a, button, input, select, textarea, label') && ! String(window.getSelection()).trim()) { ($event.ctrlKey || $event.metaKey) ? window.open($el.dataset.kartuTautan, '_blank') : (window.location.href = $el.dataset.kartuTautan) }"
                         @if ($cocokSusunan) data-cocok-susunan @endif
                         @class(['group/kartu relative grid cursor-pointer overflow-hidden rounded-lg bg-cream-50 shadow-wt-xs transition-shadow duration-200 lg:grid-cols-[minmax(0,360px)_minmax(0,1fr)]',
                             'max-md:rounded-[26px] max-md:!border-0 max-md:shadow-[0_14px_34px_rgba(55,40,28,.10)]',
                             'border-2 border-[#1F9D36]' => $cocokSusunan, 'border border-cream-300' => ! $cocokSusunan, 'hover:shadow-wt-lg' => ! $redup])>
                    {{-- HP: foto 270px, nama dan kapasitas di atas foto, titik foto di kanan bawah (maks. 5) --}}
                    <x-tamu.galeri :tipe="$t" :tautan="$urlDetail" zoom titik-hp="5" class="aspect-[16/10] lg:aspect-auto lg:min-h-[260px] max-md:aspect-auto max-md:h-[270px]">
                        <span class="pointer-events-none absolute inset-0 flex flex-col justify-end bg-[linear-gradient(180deg,rgba(30,20,14,0)_38%,rgba(30,20,14,.85))] px-[18px] pb-3.5 pr-24 md:hidden" aria-hidden="true">
                            <span class="font-display text-[18px] font-extrabold uppercase leading-tight text-cream-50 sm:text-[21px]">{{ $t->name }}</span>
                            <span class="mt-1 text-[12.5px] leading-snug text-cream-150/85">Maks. {{ \App\Models\RoomType::totalBatas($t->kapasitas) }} orang · maks. {{ $t->kapasitas['dewasa'] }} dewasa{{ $luasHp ? ' · '.$luasHp : '' }}</span>
                        </span>
                    </x-tamu.galeri>

                    <div class="flex min-w-0 flex-col p-5 sm:p-6 lg:flex-row lg:gap-7 max-md:!px-[18px] max-md:!pb-[18px] max-md:!pt-4">
                        <div class="min-w-0 flex-1 max-md:contents">
                            @if ($redup)
                                <span class="mb-2 inline-flex rounded-full border border-cream-300 bg-cream-100 px-2.5 py-1 text-[11px] font-semibold text-ink-500 max-md:self-start" data-lencana-tidak-tersedia>Habis di tanggal ini</span>
                            @endif
                            @if ($cocokSusunan)
                                {{-- HP: label biru di kiri atas foto --}}
                                <span class="mb-2 inline-flex rounded-full bg-[#1F9D36] px-3 py-1 text-[13px] font-semibold text-white max-md:absolute max-md:left-3 max-md:top-3 max-md:z-[2] max-md:m-0 max-md:max-w-[calc(100%-24px)] max-md:bg-aksen-700 max-md:text-xs max-md:leading-snug" data-penanda-cocok>{{ $penanda['teks'] }}</span>
                            @endif
                            <h3 class="m-0 font-display text-lg font-extrabold uppercase leading-snug tracking-[.04em] max-md:sr-only">
                                <a href="{{ $urlDetail }}" class="text-ink-900 pointer-coarse:py-3 hover:text-clay-600 hover:no-underline">{{ $t->name }}</a>
                            </h3>
                            {{-- Hanya paragraf pertama; deskripsi lengkap di bawah judul halaman detail --}}
                            @if ($singkat = $t->deskripsiSingkat())
                                <p class="mb-0 mt-1.5 line-clamp-3 text-sm leading-relaxed text-ink-500 max-md:order-2 max-md:mt-2.5 max-md:line-clamp-2 max-md:text-[13px] max-md:leading-normal">{{ $singkat }}</p>
                            @endif
                            @if ($sorotanHp || $fasilitasHp->isNotEmpty())
                                <p class="m-0 mt-2 line-clamp-2 text-[12.5px] leading-snug text-ink-500 md:hidden max-md:order-3" data-sorotan-hp>@foreach ($sorotanHp as $sorot)<span class="font-semibold text-ink-900">{{ $sorot }}</span>@if (! $loop->last || $fasilitasHp->isNotEmpty()) · @endif @endforeach{{ $fasilitasHp->join(' · ') }}@if ($lebihHp) +{{ $lebihHp }}@endif</p>
                            @endif
                            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-[13px] text-ink-900 max-md:hidden">
                                <span class="inline-flex items-center gap-1.5"><x-tamu.ikon nama="orang" ukuran="16" class="text-clay-600" />Maks. {{ \App\Models\RoomType::teksBatas($t->kapasitas) }}</span>
                                @if ($t->barisKasur)
                                    <span class="inline-flex items-center gap-1.5"><x-tamu.ikon nama="kasur" ukuran="16" class="text-clay-600" />{{ count($t->barisKasur) }} pilihan kasur</span>
                                @endif
                                @if ($luas = $t->luasTeks())
                                    <span class="inline-flex items-center gap-1.5" data-luas-kamar><x-tamu.ikon nama="luas" ukuran="16" class="text-clay-600" />{{ $luas }}</span>
                                @endif
                            </div>
                            @if ($fasilitas->isNotEmpty())
                                <div class="mt-3.5 flex flex-wrap gap-1.5 max-md:hidden">
                                    @foreach ($fasilitas->take(4) as $f)
                                        <span class="inline-flex items-center gap-1.5 rounded-full border border-cream-300 bg-cream-100 px-2.5 py-1 text-xs text-ink-900">
                                            <x-tamu.ikon :fasilitas="$f->name" ukuran="14" class="text-clay-600" />{{ $f->name }}
                                        </span>
                                    @endforeach
                                    @if ($fasilitas->count() > 4)
                                        <span class="inline-flex items-center rounded-full px-1.5 py-1 text-xs text-ink-500">+{{ $fasilitas->count() - 4 }} lainnya</span>
                                    @endif
                                </div>
                            @endif
                            <x-tamu.keunggulan :tipe="$t" class="mt-3.5 max-md:hidden" />
                        </div>

                        {{-- Harga, jenis kasur (Tinggal 1-2 / Habis setelah tanggal dipilih), satu tombol utama, tautan detail --}}
                        <div class="mt-5 flex flex-col border-t border-cream-300 pt-4 lg:mt-0 lg:w-[236px] lg:flex-none lg:border-l lg:border-t-0 lg:pl-7 lg:pt-0 max-md:contents">
                            <span class="wt-micro-label max-md:hidden">Mulai dari</span>
                            <div class="mt-1 flex items-baseline gap-1.5 max-md:order-1 max-md:mt-0">
                                <span class="text-[11.5px] text-ink-500 md:hidden">Mulai dari</span>
                                <span @class(['font-display text-[24px] font-extrabold leading-tight tabular-nums max-md:text-[22px] max-sm:text-[20px]', 'text-ink-500' => $redup, 'text-clay-600' => ! $redup])>{{ $rp($t->base_price) }}</span>
                                <span class="text-xs text-ink-500">/ malam</span>
                            </div>
                            @if ($t->diKeranjang > 0)
                                <span class="mt-1 text-xs font-semibold text-clay-600 max-md:order-1" data-di-keranjang>{{ $t->diKeranjang }} kamar di keranjang · {{ $rp((float) $t->base_price * $t->diKeranjang * max(1, $cari->malam())) }}</span>
                            @endif

                            @if ($t->barisKasur)
                                <span class="mt-4 font-display text-[10px] font-bold uppercase tracking-[.18em] sm:text-[9px] text-ink-500 md:hidden max-md:order-4">{{ count($t->barisKasur) }} pilihan kasur</span>
                            @endif
                            {{-- HP: pil jenis kasur; setelah tanggal dipilih bertitik hijau (tersedia), merah + sisa (tinggal 1-2), abu dan tercoret (habis) --}}
                            <ul class="m-0 mt-3.5 flex list-none flex-col gap-2 border-t border-cream-300 p-0 pt-3.5 text-[13px] max-md:order-4 max-md:mt-2 max-md:flex-row max-md:flex-wrap max-md:gap-1.5 max-md:border-t-0 max-md:pt-0" data-kasur-kartu>
                                @foreach ($t->barisKasur as $k)
                                    @php $kasurRedup = $k['sisa'] === 0; @endphp
                                    <li class="flex items-start gap-2 max-md:h-[34px] max-md:items-center max-md:gap-1.5 max-md:rounded-full max-md:border max-md:border-cream-300 max-md:bg-cream-50 max-md:px-3 max-md:text-[12.5px] max-md:font-semibold" data-kasur="{{ $k['kode'] }}" data-cocok="{{ $k['cocok'] }}">
                                        <x-tamu.ikon nama="kasur" ukuran="14" @class(['mt-0.5 flex-none max-md:hidden', 'text-clay-600' => ! $kasurRedup, 'text-ink-500 opacity-60' => $kasurRedup]) />
                                        @if ($k['sisa'] !== null)
                                            <span @class(['h-1.5 w-1.5 flex-none rounded-full md:hidden', 'bg-ink-500' => $kasurRedup, 'bg-[#B4483C]' => ! $kasurRedup && $k['sisa'] <= 2, 'bg-status-available' => $k['sisa'] > 2]) aria-hidden="true"></span>
                                        @endif
                                        <span class="min-w-0 flex-1 max-md:flex-none">
                                            <span @class(['block truncate', 'text-ink-900' => ! $kasurRedup, 'text-ink-500 line-through opacity-60' => $kasurRedup])>{{ $k['nama'] }}</span>
                                            @if ($k['cocok'] === \App\Models\RoomType::MUAT_EXTRA && ! $kasurRedup)
                                                <span class="block whitespace-nowrap text-[11px] leading-tight text-ink-500 max-md:hidden" data-perlu-extra>perlu extra bed</span>
                                            @endif
                                        </span>
                                        @if ($k['sisa'] === 0)
                                            <span class="flex-none text-xs text-ink-500 line-through opacity-60 max-md:sr-only" data-sisa-kasur="0">Habis</span>
                                        @elseif ($k['sisa'] !== null && $k['sisa'] <= 2)
                                            {{-- Angka sisa hanya bila tinggal 1-2 --}}
                                            <span class="flex-none text-xs font-bold text-clay-600 max-md:sr-only" data-sisa-kasur="{{ $k['sisa'] }}">Tinggal {{ $k['sisa'] }} kamar!</span>
                                            <span class="flex-none text-[11px] font-semibold text-[#B4483C] md:hidden" aria-hidden="true">· sisa {{ $k['sisa'] }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>

                            <div class="mt-4 flex flex-col lg:mt-auto lg:pt-4 max-md:order-5">
                                @php $tombolHp = 'max-md:h-12 max-md:rounded-full max-md:font-display max-md:text-[11.5px] max-md:font-extrabold max-md:tracking-[.12em] max-sm:text-[13px] max-md:focus-visible:outline-2 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-sand-300'; @endphp
                                @if (! $cari->aktif())
                                    <button type="button" @click="ubahTanggal()" class="wt-btn-primary h-11 w-full px-4 text-xs tracking-[.08em] {{ $tombolHp }} max-md:bg-ink-900 max-md:hover:bg-brown-900" data-pilih-tanggal>Pilih tanggal dulu</button>
                                    <span class="mt-1.5 text-center text-[11px] text-ink-500 max-md:mt-2">Pilih tanggal untuk cek ketersediaan</span>
                                @elseif ($t->habis)
                                    <button type="button" disabled class="wt-btn-primary h-11 w-full cursor-not-allowed px-4 text-xs tracking-[.08em] opacity-50 {{ $tombolHp }}" data-tipe-penuh>Penuh</button>
                                @else
                                    {{-- Jenis kasur dipilih di halaman detail --}}
                                    <a href="{{ $urlDetail }}#pilih-kasur" class="wt-btn-primary h-11 w-full px-4 text-xs tracking-[.08em] {{ $tombolHp }}" data-pilih-kamar>Pilih kamar</a>
                                @endif
                                {{-- HP: seluruh kartu sudah menuju detail --}}
                                <a href="{{ $urlDetail }}" class="mt-3 inline-flex items-center justify-center gap-1 pointer-coarse:min-h-11 text-[13px] font-semibold text-clay-600 hover:text-clay-600 hover:underline max-md:hidden" data-lihat-detail>Lihat detail &amp; foto <span aria-hidden="true">→</span></a>
                            </div>
                        </div>
                    </div>
                </article>
            @empty
                <div class="rounded-md border border-cream-300 bg-cream-50 px-6 py-12 text-center text-ink-500">Belum ada kamar yang dapat dipesan online. Silakan hubungi kami.</div>
            @endforelse

        </div>

        {{-- Informasi dan jalur instansi --}}
        @php
            // Semua angka dari pengaturan lewat helper (PencarianKamar::ketentuan): jam, uang muka, batas bayar, batas batal
            $k = $ketentuan;
            $batalGratis = $k['persenKembali'] >= 100;
            $poinKetentuan = [
                ['jam', 'Jam menginap', "Check-in {$k['checkIn']} · Check-out {$k['checkOut']}", "Early check-in mulai {$k['early']} bila kamar siap."],
                // ReservasiService::batasBayarUangMuka: yang lebih awal antara dpJam jam setelah memesan dan jam check-in
                ['kartu', 'Pembayaran', "Uang muka {$k['dpPersen']}% secara online", "Bayar dalam {$k['dpJam']} jam setelah memesan, atau sebelum jam check-in bila lebih dulu. Sisanya saat check-out."],
                ['kalender', 'Pembatalan', ($batalGratis ? 'Batal gratis' : 'Batal').' sampai H-'.$k['batalHari'].' pukul '.$k['checkIn'], "Uang muka dikembalikan {$k['persenKembali']}% sebelum batas."],
                ['kasur', 'Kamar', 'Jenis kasur dijamin', 'Sesuai pilihan Anda saat memesan.'],
            ];
        @endphp
        {{-- Dua kartu sama tinggi (stretch) mulai 1024px; lebih sempit dari itu kartu instansi turun ke bawah (di 768px dua kartu
             berdampingan terlalu sempit untuk petak 2 × 2 dan tombol instansi). Petak tetap 2 × 2 mulai 768px. --}}
        <div class="mt-10 grid items-stretch gap-5 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            <section class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-cream-300 bg-cream-50 max-md:overflow-visible max-md:rounded-none max-md:border-0 max-md:bg-transparent" aria-labelledby="judul-sebelum-memesan" data-sebelum-memesan>
                <div class="flex items-start justify-between gap-3 px-5 pb-4 pt-5 sm:px-6 sm:pt-6 max-md:!p-0">
                    <div class="min-w-0">
                        <h2 id="judul-sebelum-memesan" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.1em] text-ink-900 max-md:text-[11px] max-md:tracking-[.2em] max-md:text-clay-600">Sebelum memesan</h2>
                        <p class="mb-0 mt-1 text-[13px] text-ink-500 max-md:mt-1.5 max-md:font-display max-md:text-xl max-sm:text-[18px] max-md:font-extrabold max-md:leading-tight max-md:text-ink-900">Ketentuan singkat menginap di Wisma Trans</p>
                    </div>
                </div>
                {{-- Petak 2 × 2 mengisi sisa tinggi kartu, dipisah garis tipis tanpa bingkai luar; HP: satu kolom, garis mendatar saja --}}
                <ul class="m-0 grid flex-1 list-none grid-cols-1 border-t border-cream-300 p-0 md:grid-cols-2 md:grid-rows-2 max-md:mt-4 max-md:grid-cols-2 max-md:gap-2.5 max-md:border-t-0" role="list">
                    @foreach ($poinKetentuan as $i => [$ikon, $label, $judul, $keterangan])
                        <li @class(['flex gap-3.5 border-cream-300 px-4 py-3.5 sm:px-6 sm:py-4', 'border-t' => $i > 0, 'md:border-t-0' => $i === 1, 'md:border-r' => $i % 2 === 0,
                            'max-md:grid max-md:grid-cols-[32px_minmax(0,1fr)] max-md:content-start max-md:items-center max-md:gap-x-2 max-md:gap-y-0 max-md:rounded-[18px] max-md:border max-md:bg-cream-50 max-md:!p-3.5']) data-ketentuan>
                            <span class="flex h-[42px] w-[42px] flex-none items-center justify-center rounded-[10px] bg-cream-200 text-clay-600 max-md:h-8 max-md:w-8 max-md:rounded-full max-md:[&>svg]:h-4 max-md:[&>svg]:w-4" aria-hidden="true"><x-tamu.ikon :nama="$ikon" ukuran="20" /></span>
                            <span class="min-w-0 max-md:contents">
                                <span class="block font-display text-[10px] font-bold uppercase tracking-[.14em] text-clay-600 max-md:min-w-0 max-md:text-[9px] max-md:leading-tight max-sm:text-[10.5px]">{{ $label }}</span>
                                <span class="mt-1 block text-sm font-bold leading-snug text-ink-900 max-md:col-span-2 max-md:mt-2.5 max-md:text-[13.5px]">{{ $judul }}</span>
                                <span class="mt-0.5 block text-[13px] leading-snug text-ink-500 max-md:col-span-2 max-md:text-xs">{{ $keterangan }}</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
                <div class="flex flex-col gap-3 border-t border-cream-300 bg-cream-100 px-5 py-4 sm:px-6 md:flex-row md:items-center md:justify-between max-md:mt-3 max-md:border-t-0 max-md:bg-transparent max-md:!p-0" data-baris-bawah-ketentuan>
                    <p class="m-0 text-[13px] text-ink-900 max-md:hidden">Ada pertanyaan sebelum memesan?</p>
                    <div class="flex flex-col items-stretch gap-2 md:flex-row md:items-center md:gap-4 max-md:flex-row max-md:items-center">
                        <a href="{{ route('kontak') }}" class="inline-flex min-h-11 items-center justify-center whitespace-nowrap rounded border border-cream-300 bg-white px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-50 hover:text-brown-800 hover:no-underline max-md:h-[46px] max-md:min-w-0 max-md:flex-1 max-md:gap-2 max-md:rounded-full max-md:px-3.5 max-[380px]:text-[12.5px] max-md:bg-cream-50 max-md:focus-visible:outline-2 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-sand-300" data-hubungi-resepsionis><span class="h-[18px] w-[18px] flex-none bg-[#25A244] md:hidden" style="-webkit-mask: url('{{ asset('ds/icons/whatsapp.svg') }}') center / contain no-repeat; mask: url('{{ asset('ds/icons/whatsapp.svg') }}') center / contain no-repeat" aria-hidden="true"></span>Hubungi resepsionis</a>
                        <button type="button" @click="$dispatch('buka-kebijakan', { id: 'daftar-kebijakan', asal: $el })" aria-haspopup="dialog"
                                class="inline-flex min-h-11 items-center justify-center gap-1 whitespace-nowrap border-0 bg-transparent px-1 text-[13px] font-semibold text-clay-600 hover:underline max-md:flex-none max-md:px-1 max-md:focus-visible:outline-2 max-md:focus-visible:outline-sand-300" data-buka-kebijakan>
                            <span class="max-md:hidden">Lihat ketentuan lengkap</span><span class="md:hidden">Ketentuan lengkap</span><x-tamu.ikon nama="kanan" ukuran="14" />
                        </button>
                    </div>
                </div>
            </section>

            <section class="relative overflow-hidden rounded-xl bg-brown-900 p-6 text-cream-50 sm:p-7" aria-labelledby="judul-instansi-rombongan" data-ajakan-instansi>
                {{-- Hiasan: cahaya sand di pojok kanan atas dan bingkai garis tipis bagian dalam --}}
                <div class="pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-[radial-gradient(circle,rgba(228,185,143,.22)_0%,rgba(228,185,143,0)_70%)]" aria-hidden="true"></div>
                <div class="pointer-events-none absolute inset-2.5 rounded-lg border border-[rgba(255,253,246,.16)]" aria-hidden="true"></div>
                <div class="relative flex h-full flex-col items-start">
                    <span class="flex h-11 w-11 items-center justify-center rounded-full border border-sand-300/70 text-sand-300" aria-hidden="true"><x-tamu.ikon nama="gedung" ukuran="20" /></span>
                    <p class="mb-0 mt-4 font-display text-[11px] font-bold uppercase tracking-[.14em] text-sand-300">Instansi &amp; rombongan</p>
                    <h2 id="judul-instansi-rombongan" class="mb-0 mt-1.5 font-display text-xl font-bold leading-snug text-cream-50">Menginap bersama tim atau rombongan?</h2>
                    {{-- Sesuai alur pengajuan instansi: tanpa uang muka online, kamar dan harga ditetapkan Manager, bukti pemesanan PDF setelah disetujui --}}
                    <ul class="m-0 mt-4 flex list-none flex-col gap-2.5 p-0 text-sm leading-snug text-cream-50" role="list">
                        @foreach (['Tanpa uang muka online, tagihan mengikuti skema penagihan instansi', 'Ketersediaan kamar dan harga dikonfirmasi oleh Manager', 'Bukti pemesanan resmi untuk instansi setelah disetujui'] as $poin)
                            <li class="flex gap-2.5" data-poin-instansi><x-tamu.ikon nama="centang" ukuran="18" class="mt-px text-sand-300" />{{ $poin }}</li>
                        @endforeach
                    </ul>
                    <div class="mt-6 flex w-full flex-col items-stretch gap-3 sm:items-start lg:mt-auto lg:pt-6">
                        {{-- Tamu belum masuk: jendela masuk konteks instansi (MasukInstansi), kembali ke /instansi dengan tanggal, kamar, dan tamu yang dipilih --}}
                        @php $qInstansi = $cari->aktif() ? \App\Support\MasukInstansi::query($cari->masuk->toDateString(), $cari->keluar->toDateString(), $cari->kamar) : []; @endphp
                        <a href="{{ route('instansi', $qInstansi) }}"{!! \App\Support\MasukInstansi::klik($qInstansi) !!} class="inline-flex h-11 items-center justify-center gap-1.5 whitespace-nowrap rounded bg-clay-500 px-4 font-display text-xs font-semibold uppercase tracking-[.05em] text-cream-50 sm:gap-2 sm:px-5 sm:tracking-[.1em] hover:bg-clay-600 hover:text-cream-50 hover:no-underline" data-ajukan-instansi>
                            Ajukan pemesanan instansi<x-tamu.ikon nama="kanan" ukuran="16" />
                        </a>
                        <a href="{{ route('cek') }}" class="wt-sentuh text-center text-[13px] text-sand-300 underline underline-offset-2 hover:text-cream-50 sm:text-left">Sudah mengajukan? Cek status pengajuan</a>
                    </div>
                </div>
            </section>
        </div>
        <x-modal-kebijakan :kebijakan="$kebijakan" id="daftar-kebijakan" />
    </div>

    @include('livewire.tamu.partials.bar-pilihan', ['r' => $ringkasan, 'urlKamar' => null])

    @include('livewire.tamu.skrip-cari-kamar')
</div>
