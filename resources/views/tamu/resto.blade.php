@php
    use Illuminate\Support\Str;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $harga = fn ($m) => $m->price === null ? null : $rp($m->price);
    $minuman = ['Jus Buah', 'Teh', 'Kopi', 'Non Kopi'];
    // Bagian Rekomendasi Chef (services.is_recommended) dari RestoController; menunya tampil juga di kelompok aslinya
    $namaChef = \App\Http\Controllers\Tamu\RestoController::REKOMENDASI;
    // Keterangan singkat per kelompok, mengikuti menu cetak
    $catatan = [
        'Teh' => 'Tersedia panas atau dingin.',
        'Kopi' => 'Tersedia panas atau dingin.',
        'Paket' => 'Lengkap dengan nasi, sup, dan sambal.',
        'Tambahan' => 'Pelengkap untuk menu utama.',
    ];
    // Isi penampil foto (ketuk foto menu): foto besar, nama, deskripsi, harga, dan tombol pesan bila bisa dipesan
    $dataFoto = fn ($m) => ['id' => $m->id, 'url' => $m->fotoUrl(), 'nama' => $m->name, 'ket' => (string) $m->description, 'grup' => (string) $m->menu_group,
        'harga' => $harga($m) ?? 'Sesuai ukuran', 'nilai' => (int) $m->price, 'pesan' => ! $m->habis() && $m->price !== null, 'habis' => $m->habis()];
    // Foto kategori = menu ber-foto yang paling banyak terjual di kategori itu (Service::jumlahTerjual)
    $terjual = \App\Models\Service::jumlahTerjual();
    $tanyaWa = 'https://wa.me/'.$wisma['whatsapp'].'?text='.rawurlencode('Halo Wisma Trans, saya ingin bertanya tentang menu restoran.');
    // Teks yang dicocokkan pencarian: nama dan deskripsi menu (sama dengan x-show tiap menu)
    $daftarGrup = $grup->map(fn ($isi, $nama) => ['nama' => $nama, 'slug' => Str::slug($nama), 'chef' => $nama === $namaChef, 'menu' => $isi->map(fn ($m) => Str::lower($m->name.' '.$m->description))->values()])->values();
@endphp

<x-layouts.guest :title="$title">
<div class="animate-wt-masuk" x-data="menuResto(@js($daftarGrup), @js($katalog), @js(['pemesan' => $pemesan, 'urlPesan' => route('resto.pesan'), 'tokenSekali' => \App\Support\TokenSekali::buat('pesan-makanan'), 'mulai' => \App\Support\Jebakan::penandaMulai(), 'bayarOnline' => $bayarOnline,
        'reservasi' => $reservasi, 'reservasiAwal' => $reservasiAwal, 'jenisAwal' => $jenisAwal, 'jadwal' => $jadwal, 'sekarangBisa' => $sekarangBisa,
        // Batas bayar online (JadwalResto::batasBayar): menit pesan sekarang, menit maksimal pesan nanti, jarak sebelum jam siap
        'bayar' => ['sekarang' => \App\Services\Layanan\JadwalResto::menitBayarSekarang(), 'nanti' => \App\Services\Layanan\JadwalResto::menitBayarNanti(),
            'siapkan' => \App\Services\Layanan\JadwalResto::MENIT_SIAPKAN, 'kini' => now()->getTimestampMs(), 'zona' => now()->format('P')],
        'urlToken' => route('resto.token'), 'urlVerifikasiHp' => route('resto.verifikasi-hp'), 'urlLupakanToken' => route('resto.token.lupakan'), 'tamu' => auth()->guest()]))"
     x-effect="document.body.style.overflow = (panel || foto) ? 'hidden' : ''; document.body.classList.toggle('wt-ada-keranjang', totalItem > 0)"
     @ganti-reservasi-ya.window="lepasReservasi()" @tawar-akun-buka.window="tawarAkun = true" @tawar-akun-tutup.window="tawarAkun = false" @tanpa-akun.window="lanjutTanpaAkun($event.detail.varian)">

    {{-- Datang lewat tautan reservasi bertoken (AksesReservasi) --}}
    {{-- HP: rata kiri dengan ikon kecil di kiri; sm ke atas tetap satu baris rata tengah tanpa ikon --}}
    @php
        $pita = 'px-4 py-2.5 text-[13px] font-medium max-sm:flex max-sm:items-start max-sm:gap-2.5 max-sm:py-3 max-sm:text-left max-sm:leading-snug sm:text-center';
        $ikonPita = 'flex h-6 w-6 flex-none items-center justify-center rounded-full sm:hidden';
    @endphp
    @if ($aksesGalat)
        <div class="{{ $pita }} bg-[rgba(212,81,74,.08)] text-status-dirty" role="alert" data-akses-galat>
            <span class="{{ $ikonPita }} bg-[rgba(212,81,74,.14)]" aria-hidden="true"><x-tamu.ikon nama="info" ukuran="13" /></span><span>{{ $aksesGalat }}</span>
        </div>
    @elseif ($aksesInfo)
        <div class="{{ $pita }} bg-[rgba(232,172,69,.12)] text-ink-900" role="status" data-akses-info>
            <span class="{{ $ikonPita }} bg-[rgba(232,172,69,.22)] text-[#7A520C]" aria-hidden="true"><x-tamu.ikon nama="info" ukuran="13" /></span><span>{{ $aksesInfo }}</span>
        </div>
    @elseif (($awal = $reservasi->firstWhere('kode', $reservasiAwal)) && $jenisAwal === 'menginap')
        {{-- Pita reservasi (x-tamu.pita-reservasi): kode, nama tersamar, kamar; tombol Ganti hanya untuk reservasi dari session --}}
        @if ($awal['tahap'] === 'prapesan')
            <x-tamu.pita-reservasi :res="$awal" prapesan data-banner-prapesan
                                   :hp="'Pra-pesan · '.$awal['tanggal']"
                                   :lebar="'Pra-pesan untuk '.$awal['kode'].' · '.$awal['tanggal'].'. Pesanan disiapkan sesuai jadwal; antar ke kamar dikirim setelah Anda check-in.'" />
        @else
            <x-tamu.pita-reservasi :res="$awal" data-banner-menginap
                                   hp="Sedang menginap · tagih ke kamar" lebar="Sedang menginap · pesanan bisa diantar dan ditagihkan ke kamar" />
        @endif
    @endif

    {{-- Kepala halaman --}}
    {{-- HP (< sm): rata kiri dan lebih pendek supaya Menu terlaris sudah terlihat di layar pertama; sm ke atas tidak berubah. --}}
    <section class="relative isolate overflow-hidden bg-brown-900">
        <img src="{{ asset('ds/img/resto-header.jpg') }}" alt="" class="absolute inset-0 -z-10 h-full w-full object-cover opacity-45">
        <div class="absolute inset-0 -z-10 bg-[linear-gradient(180deg,rgba(40,27,18,.55)_0%,rgba(40,27,18,.72)_55%,rgba(40,27,18,.94)_100%)] max-sm:bg-[linear-gradient(180deg,rgba(40,27,18,.6)_0%,rgba(40,27,18,.8)_45%,rgba(40,27,18,.97)_100%)]"></div>
        <div class="wt-container flex flex-col items-start justify-center py-6 text-left sm:min-h-[340px] sm:items-center sm:py-12 sm:text-center">
            <div class="flex items-center gap-3 font-display text-[10px] font-semibold uppercase tracking-[.32em] text-sand-300 sm:text-[11px]">
                <span class="h-px w-8 bg-sand-300/60"></span>Wisma Trans · Malili<span class="h-px w-8 bg-sand-300/60 max-sm:hidden"></span>
            </div>
            <h1 class="mb-0 mt-3 whitespace-nowrap font-display text-[24px] font-extrabold uppercase leading-[1.15] tracking-[.04em] text-cream-50 sm:mt-5 sm:leading-[1.05] sm:whitespace-normal sm:text-[60px]">
                Resto <span class="text-sand-300">&amp;</span> Kafe
            </h1>
            <x-resto.ornamen terang class="mt-4 max-sm:hidden" />
            <p class="mb-0 mt-2.5 max-w-[560px] text-[14px] leading-snug text-[rgba(242,235,220,.82)] sm:mt-4 sm:text-base sm:leading-relaxed">
                <span class="sm:hidden">Kopi, jus, dan masakan rumahan khas Malili. Pesan dan bayar online, ambil atau santap di tempat.</span>
                <span class="max-sm:hidden">Kopi, jus, dan masakan rumahan khas Malili. Pesan dan bayar online, lalu ambil pesanan Anda atau nikmati langsung di restoran kami.</span>
            </p>
            {{-- Jam operasional dari App\Services\Layanan\JadwalResto (pengaturan resto_open_time / resto_close_time).
                 HP: chip; titik hijau bila pesan sekarang tersedia (JadwalResto::sekarangBisa), abu bila tidak. --}}
            <p @class(['mb-0 mt-3 inline-flex items-center gap-2 font-display text-[11px] font-semibold uppercase tracking-[.18em] text-sand-300',
                       'max-sm:rounded-full max-sm:px-3 max-sm:py-1 max-sm:font-sans max-sm:text-[12px] max-sm:font-medium max-sm:normal-case max-sm:tracking-normal',
                       'max-sm:bg-[rgba(92,158,103,.22)] max-sm:text-[#BFE3C4]' => $sekarangBisa,
                       'max-sm:bg-[rgba(242,235,220,.10)] max-sm:text-[rgba(242,235,220,.82)]' => ! $sekarangBisa]) data-jam-buka>
                <span @class(['h-1.5 w-1.5 flex-none rounded-full sm:hidden', 'bg-status-available' => $sekarangBisa, 'bg-status-occupied' => ! $sekarangBisa]) aria-hidden="true"></span>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="max-sm:hidden"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                <span class="sm:hidden">{{ $sekarangBisa ? 'Buka sekarang' : 'Tutup' }} · {{ \App\Services\Layanan\JadwalResto::rentangJam() }}</span><span class="max-sm:hidden">{{ $jamBuka }}</span>
            </p>
            {{-- HP: dua tombol berdampingan 44px; sm ke atas tetap seperti semula --}}
            <div class="mt-5 grid w-full grid-cols-2 gap-2.5 sm:mt-6 sm:flex sm:w-auto sm:flex-wrap sm:justify-center sm:gap-3">
                <button type="button" @click="lompat(grup[0].slug)"
                        class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-sm border-0 bg-clay-500 px-3 font-display text-[11.5px] font-semibold uppercase tracking-[.14em] text-cream-50 max-sm:text-[11.5px] sm:tracking-[.16em] transition-colors hover:bg-clay-600 sm:h-12 sm:text-xs sm:w-auto sm:max-w-[260px] sm:gap-2.5 sm:px-7">
                    Lihat menu
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 5v14M6 13l6 6 6-6"/></svg>
                </button>
                <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" aria-label="Tanya menu lewat WhatsApp"
                   class="inline-flex h-11 w-full items-center justify-center gap-2 rounded-sm border border-[rgba(242,235,220,.38)] px-3 sm:h-12 sm:w-auto sm:max-w-[260px] sm:gap-2.5 sm:px-7 font-display text-[11.5px] font-semibold uppercase tracking-[.14em] text-cream-50 max-sm:text-[11.5px] sm:text-xs sm:tracking-[.16em] transition-colors hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50 hover:no-underline">
                    <img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="16" height="16" class="brightness-0 invert">
                    <span>Tanya<span class="max-sm:hidden"> menu</span></span>
                </a>
            </div>
        </div>

        {{-- Keunggulan singkat: grid 3 kolom bergaris tegak. HP: strip menempel di dasar kepala halaman dengan judul dan keterangan pendek --}}
        <div class="border-t border-[rgba(242,235,220,.12)] bg-[rgba(20,13,8,.28)] max-sm:bg-[rgba(20,13,8,.42)]" data-strip-keunggulan>
            <div class="wt-container grid grid-cols-3 divide-x divide-[rgba(242,235,220,.10)] max-sm:px-0">
                @foreach ([
                    ['Pesan dari mana saja', 'Bayar praktis dengan QRIS, e-wallet, atau transfer bank', 'kartu', 'Bayar online', 'QRIS, e-wallet, transfer'],
                    ['Santap di tempat atau dibawa pulang', 'Hidangan segera disiapkan begitu pembayaran diterima', 'tas', 'Di tempat / bawa', 'Disiapkan setelah bayar'],
                    ['Layanan antar ke kamar', 'Tamu menginap memesan lewat tautan reservasi dari WhatsApp atau email, biaya masuk tagihan kamar.', 'antar', 'Antar ke kamar', 'Untuk tamu menginap'],
                ] as [$judulInfo, $isiInfo, $ikonInfo, $judulPendek, $isiPendek])
                    <div class="min-w-0 px-4 py-5 text-center max-sm:flex max-sm:flex-col max-sm:items-center max-sm:gap-1.5 max-sm:px-1.5 max-sm:py-3">
                        <span class="flex h-7 w-7 flex-none items-center justify-center rounded-full border border-[rgba(242,235,220,.18)] bg-[rgba(242,235,220,.06)] text-sand-300 sm:hidden" aria-hidden="true"><x-tamu.ikon :nama="$ikonInfo" ukuran="13" /></span>
                        <div class="min-w-0">
                            <div class="font-display text-[10px] font-semibold uppercase tracking-[.24em] text-sand-300 max-sm:whitespace-nowrap max-sm:leading-snug max-sm:tracking-[.04em]"><span class="sm:hidden">{{ $judulPendek }}</span><span class="max-sm:hidden">{{ $judulInfo }}</span></div>
                            <div class="mt-1.5 text-[13px] text-[rgba(242,235,220,.74)] max-sm:mt-0.5 max-sm:text-[11px] max-sm:leading-snug"><span class="sm:hidden">{{ $isiPendek }}</span><span class="max-sm:hidden">{{ $isiInfo }}</span></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{--
        a) Rekomendasi untuk Anda (RekomendasiMenu): hanya untuk tamu yang dikenali dan pernah memesan, kartu tanpa peringkat
           dan tanpa label. b) Menu terlaris: 5 menu dengan jumlah terjual terbanyak sepanjang waktu (Service::terlarisIds,
           tanpa batas periode), selalu tampil untuk semua pengunjung. Lalu semua menu.
    --}}
    @foreach ([
        ['kunci' => 'rekomendasi', 'menu' => $rekomendasi, 'peringkat' => false, 'eyebrow' => 'Pilihan untuk Anda', 'judul' => 'Rekomendasi untuk Anda', 'sub' => 'Menu favorit Anda dan pilihan serupa yang mungkin Anda suka.'],
        ['kunci' => 'terlaris', 'menu' => $terlaris, 'peringkat' => true, 'eyebrow' => 'Paling sering dipesan', 'judul' => 'Menu terlaris', 'sub' => 'Lima menu yang paling banyak dipesan tamu.'],
    ] as $bagian)
        @if ($bagian['menu']->isNotEmpty())
        <section @class(['pb-8 pt-[22px] sm:py-16', 'bg-cream-100' => $bagian['kunci'] === 'terlaris' && $rekomendasi->isNotEmpty(), 'bg-cream-50' => ! ($bagian['kunci'] === 'terlaris' && $rekomendasi->isNotEmpty())]) data-bagian-menu="{{ $bagian['kunci'] }}"
                 x-data="{ posisi: 0 }">
            <div class="wt-container">
                <div class="mb-8 flex flex-wrap items-end justify-between gap-3 max-sm:mb-4 max-sm:flex-nowrap">
                    <div class="min-w-0">
                        <div class="font-display text-[10px] font-semibold uppercase tracking-[.28em] text-clay-500 sm:text-[11px]">{{ $bagian['eyebrow'] }}</div>
                        <h2 class="mb-0 mt-2 font-display text-[26px] font-extrabold uppercase leading-tight tracking-[.04em] max-sm:mt-1 max-sm:text-[20px] sm:text-[30px]">{{ $bagian['judul'] }}</h2>
                        <p class="mb-0 mt-1.5 text-[13px] text-ink-500 max-sm:mt-1 max-sm:text-[12.5px]" data-keterangan-{{ $bagian['kunci'] }}>{{ $bagian['sub'] }}</p>
                    </div>
                </div>
                {{-- HP: digeser mendatar; titik di bawah menandai posisi geser (dihitung dari scrollLeft) --}}
                <div class="-mx-4 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 pb-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden sm:mx-0 sm:grid sm:grid-cols-3 sm:gap-5 sm:overflow-visible sm:px-0 lg:grid-cols-5"
                     @scroll.passive="posisi = $el.scrollWidth > $el.clientWidth ? Math.round($el.scrollLeft / ($el.scrollWidth - $el.clientWidth) * {{ $bagian['menu']->count() - 1 }}) : 0">
                    @foreach ($bagian['menu'] as $i => $m)
                        @php $bisaDetail = (bool) $m->fotoUrl(); @endphp
                        <article @if ($bisaDetail) @click="bukaKartu($event, @js($dataFoto($m)))" @endif
                                 @class(['group flex w-[168px] flex-none snap-start flex-col overflow-hidden rounded-xl border border-cream-300 bg-cream-50 transition duration-300 hover:-translate-y-1 hover:border-cream-400 hover:shadow-wt-md max-sm:relative sm:w-auto',
                                     'cursor-pointer active:translate-y-0 active:shadow-wt-xs' => $bisaDetail, 'opacity-60' => $m->habis()])>
                            <div class="relative aspect-[4/3] overflow-hidden bg-[linear-gradient(150deg,#F4EADB,#E6D3B3)] max-sm:aspect-square">
                                @if ($foto = $m->fotoUrl())
                                    <button type="button" @click="lihatFoto(@js($dataFoto($m)))" aria-label="Lihat foto {{ $m->name }}" data-lihat-foto="{{ $m->id }}"
                                            class="block h-full w-full cursor-zoom-in border-0 bg-transparent p-0">
                                        <img src="{{ $foto }}" alt="{{ $m->name }}" loading="lazy" class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105">
                                    </button>
                                @else
                                    <div class="flex h-full items-center justify-center text-clay-500/50">
                                        <x-resto.ikon :minum="in_array($m->menu_group, $minuman)" ukuran="36" />
                                    </div>
                                @endif
                                @if ($bagian['peringkat'])
                                    <span class="absolute left-3 top-3 flex h-7 min-w-7 items-center justify-center rounded-full bg-brown-800 px-2 font-display text-[11px] font-bold text-sand-300 shadow-wt-xs max-sm:left-2.5 max-sm:top-2.5 max-sm:h-6 max-sm:min-w-6 max-sm:bg-brown-900/90 max-sm:px-1.5">#{{ $i + 1 }}</span>
                                @endif
                            </div>
                            <div class="flex flex-1 flex-col p-3.5 max-sm:px-3 max-sm:pb-3 max-sm:pt-2.5 sm:p-4">
                                <div class="flex items-center gap-1.5 font-display text-[10px] font-semibold uppercase tracking-[.18em] text-ink-500 max-sm:hidden">
                                    {{ $m->menu_group }}
                                    @if ($bagian['peringkat'] && $m->direkomendasikan())<x-resto.lencana-chef ringkas />@endif
                                </div>
                                <h3 class="mb-0 mt-1 text-[15px] font-semibold leading-snug max-sm:mt-0 max-sm:truncate max-sm:text-[14px]">@if ($bisaDetail)<button type="button" @click="lihatFoto(@js($dataFoto($m)))" class="m-0 cursor-pointer appearance-none border-0 bg-transparent p-0 text-left text-inherit [font:inherit] [letter-spacing:inherit] [text-transform:inherit] hover:text-clay-600" data-buka-detail aria-label="Lihat detail {{ $m->name }}">{{ $m->name }}</button>@else{{ $m->name }}@endif</h3>
                                @if ($m->description)
                                    <p class="mb-0 mt-1 line-clamp-2 text-[13px] leading-snug text-ink-500 max-sm:hidden">{{ $m->description }}</p>
                                @endif
                                {{-- Harga dan tombol tidak terpotong: pengatur jumlah ringkas, dan pindah ke baris bawah bila tetap tidak muat.
                                     HP: tombol + menumpang di kanan bawah foto persegi (kartu 168px, foto 166px) --}}
                                <div class="mt-auto flex flex-wrap items-center justify-between gap-x-2 gap-y-2 pt-4 max-sm:pt-0.5">
                                    <span class="whitespace-nowrap text-[14px] font-semibold tabular-nums text-clay-600 sm:text-[15px]">{{ $harga($m) ?? 'Sesuai ukuran' }}</span>
                                    <div @class(['flex-none', 'max-sm:absolute max-sm:right-2 max-sm:top-[114px] max-sm:z-10 max-sm:[&_button]:shadow-wt-md' => ! $m->habis() && $m->price !== null])><x-resto.tambah :menu="$m" gaya="ringkas" /></div>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
                @if ($bagian['menu']->count() > 1)
                    <div class="mt-3 flex justify-center gap-1.5 sm:hidden" aria-hidden="true" data-titik-geser>
                        @foreach ($bagian['menu'] as $i => $m)
                            <span class="h-1.5 rounded-full transition-all duration-300" :class="posisi === {{ $i }} ? 'w-5 bg-clay-500' : 'w-1.5 bg-cream-300'"></span>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>
        @endif
    @endforeach

    {{-- Tab kelompok (menempel saat digulir) dan pencarian --}}
    <div class="sticky top-[72px] z-30 max-md:top-16 max-sm:top-[52px] border-y border-cream-300 bg-[rgba(246,243,233,.96)] backdrop-blur">
        <div class="wt-container relative flex items-center gap-3 sm:gap-8">
            {{-- Layar lebar: tab dibentangkan sampai ke kotak pencarian (justify-between), dipisah garis tegak.
                 Di bawah lg tab digeser mendatar (snap), gradasi pudar di kanan menandai masih ada tab lain. --}}
            {{-- HP: saat kolom cari terbuka seluruh deretan pil disembunyikan (bukan ditimpa), kolom cari mengisi baris --}}
            <div class="relative min-w-0 flex-1 max-sm:animate-wt-pudar max-sm:motion-reduce:animate-none" :class="cariBuka && 'max-sm:hidden'" :aria-hidden="cariBuka ? 'true' : null">
            <nav class="-mx-1 flex min-w-0 snap-x items-center gap-4 overflow-x-auto px-1 pr-8 max-sm:gap-2 max-sm:py-2 max-sm:pr-3 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden lg:justify-between lg:gap-2.5 lg:overflow-visible lg:pr-1 xl:gap-3" aria-label="Kelompok menu" x-ref="tab">
                <template x-for="(g, i) in grupTampil" :key="g.slug">
                    <div class="contents">
                        <span x-show="i > 0" class="h-3.5 w-px flex-none bg-cream-400 max-sm:hidden" aria-hidden="true"></span>
                        <button type="button" @click="lompat(g.slug)" :data-tab="g.slug"
                                class="relative inline-flex h-12 max-lg:min-w-11 lg:pointer-coarse:-mx-2.5 lg:pointer-coarse:px-2.5 flex-none snap-start items-center justify-center gap-1.5 whitespace-nowrap border-0 bg-transparent p-0 font-display text-[11px] font-semibold uppercase tracking-[.16em] transition-colors after:absolute after:inset-x-0 after:bottom-0 after:h-0.5 after:bg-clay-500 after:transition-transform max-sm:h-[34px] max-sm:rounded-full max-sm:border max-sm:border-solid max-sm:px-3 max-sm:text-[9px] max-sm:tracking-[.07em] max-sm:before:absolute max-sm:before:inset-x-0 max-sm:before:-inset-y-[5px] max-sm:after:hidden lg:h-14 lg:tracking-[.1em]"
                                :class="aktif === g.slug ? 'text-ink-900 after:scale-x-100 max-sm:border-brown-900 max-sm:bg-brown-900 max-sm:text-cream-50' : 'text-ink-500 after:scale-x-0 hover:text-ink-900 max-sm:border-cream-300 max-sm:bg-cream-50'"
                                :aria-current="aktif === g.slug ? 'true' : null">
                            @if ($grup->has($namaChef))<template x-if="g.chef"><x-tamu.ikon nama="topi-chef" ukuran="14" class="text-clay-500" /></template>@endif
                            <span x-text="g.nama"></span>
                        </button>
                    </div>
                </template>
            </nav>
            <div class="pointer-events-none absolute inset-y-0 right-0 w-10 bg-[linear-gradient(90deg,rgba(246,243,233,0),rgba(246,243,233,.98))] max-sm:hidden lg:hidden" aria-hidden="true"></div>
            </div>
            {{-- HP: tombol cari bulat 36px (area sentuh 44px) di ujung kanan, bayangan ke kiri memudarkan tab yang tergeser di bawahnya;
                 kolom cari terbuka selebar bilah, ✕ menutup dan mengosongkan --}}
            <button type="button" x-ref="tombolCari" @click="bukaCari()" aria-label="Cari menu" data-buka-cari :class="cariBuka && 'max-sm:hidden'"
                    class="max-sm:animate-wt-pudar max-sm:motion-reduce:animate-none relative z-[1] -ml-3 flex h-9 w-9 flex-none items-center justify-center rounded-full border border-cream-300 bg-cream-50 text-brown-800 shadow-[-14px_0_14px_4px_rgba(246,243,233,.96)] before:absolute before:-inset-1 sm:hidden">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
            </button>
            <div x-show="cariBuka" x-cloak x-transition:enter="transition-opacity duration-150 motion-reduce:transition-none" x-transition:enter-start="opacity-0"
                 class="flex min-w-0 flex-1 items-center gap-2 py-[5px] sm:hidden" data-kolom-cari-hp>
                <label class="relative block min-w-0 flex-1">
                    <span class="sr-only">Cari menu</span>
                    <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                    <input type="search" x-ref="cariHp" x-model="cari" placeholder="Cari menu" @keydown.escape.stop="tutupCari()"
                           class="h-10 w-full rounded-full border border-cream-300 bg-cream-50 pl-9 pr-3 text-base focus:border-clay-500 [&::-webkit-search-cancel-button]:appearance-none">
                </label>
                <button type="button" @click="tutupCari()" aria-label="Tutup pencarian"
                        class="relative flex h-[34px] w-[34px] flex-none items-center justify-center rounded-full border-0 bg-cream-200 text-brown-800 before:absolute before:-inset-[5px]">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <label class="relative hidden w-[200px] flex-none xl:block">
                <span class="sr-only">Cari menu</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                <input type="search" x-model="cari" placeholder="Cari menu" class="h-9 w-full rounded-full border border-cream-300 bg-cream-50 pl-9 pr-3 text-[13px] focus:border-clay-500">
            </label>
        </div>
        <div class="wt-container hidden pb-3 sm:block xl:hidden">
            <label class="relative block">
                <span class="sr-only">Cari menu</span>
                <svg class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
                <input type="search" x-model="cari" placeholder="Cari menu" class="h-10 w-full rounded-full border border-cream-300 bg-cream-50 pl-9 pr-3 text-sm focus:border-clay-500">
            </label>
        </div>
    </div>

    {{-- Menu per kelompok, tata letak zigzag: satu gambar kelompok bergantian kiri dan kanan --}}
    <div class="bg-cream-50">
        <div class="wt-container py-14 lg:py-20" x-ref="daftarMenu">
            {{-- Ringkasan hasil pencarian --}}
            <div x-show="kata && totalCocok > 0" x-cloak class="mb-10 flex flex-wrap items-center justify-between gap-3 border-b border-cream-300 pb-4">
                <p class="m-0 text-sm text-ink-500">
                    <span class="font-semibold text-ink-900" x-text="totalCocok"></span> menu cocok dengan
                    &ldquo;<span class="font-semibold text-ink-900" x-text="cari.trim()"></span>&rdquo;
                </p>
                <button type="button" @click="cari = ''" class="h-9 rounded-full border border-cream-400 bg-transparent px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-200">Hapus pencarian</button>
            </div>

            @foreach ($grup as $nama => $isi)
                @php
                    $slug = Str::slug($nama);
                    $kanan = $loop->index % 2 === 1;
                    $minum = in_array($nama, $minuman);
                    $chef = $nama === $namaChef;
                    // Gambar kelompok: menu ber-foto yang paling banyak terjual (seri: urutan sekarang); belum ada yang terjual:
                    // menu ber-foto pertama. $menuFotoLaris hanya benar bila menu itu pernah terjual.
                    $menuFotoGrup = $isi->filter(fn ($m) => $m->fotoUrl())->sortByDesc(fn ($m) => $terjual[$m->id] ?? 0)->first();
                    $fotoGrup = $menuFotoGrup?->fotoUrl();
                    $menuFotoLaris = $menuFotoGrup && ($terjual[$menuFotoGrup->id] ?? 0) > 0;
                @endphp
                <section id="grup-{{ $slug }}" data-grup="{{ $slug }}" x-show="jumlahCocok(grup[{{ $loop->index }}]) > 0" :class="kata && 'mb-12!'"
                         @class(['scroll-mt-[190px] lg:scroll-mt-[200px] xl:scroll-mt-[160px]', 'mb-20 max-sm:mb-0 lg:mb-28' => ! $loop->last])>
                    @unless ($loop->first)
                        {{-- HP: 30px setelah menu terakhir kategori sebelumnya (baris terakhir sudah 16px), garis, lalu 18px --}}
                        <div x-show="!kata" class="pb-[18px] pt-[14px] sm:hidden" aria-hidden="true" data-pemisah-kategori>
                            <div class="relative h-px bg-[linear-gradient(90deg,transparent,var(--color-cream-400)_50%,transparent)]">
                                <span class="absolute left-1/2 top-1/2 h-[7px] w-[7px] -translate-x-1/2 -translate-y-1/2 rotate-45 bg-clay-500"></span>
                            </div>
                        </div>
                    @endunless
                    <div @class(['grid items-start gap-8 lg:gap-16',
                        'lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]' => ! $kanan,
                        'lg:grid-cols-[minmax(0,7fr)_minmax(0,5fr)]' => $kanan]) :class="kata && 'lg:grid-cols-1!'">

                        {{-- Gambar kelompok --}}
                        {{-- Tinggi gambar mengikuti panjang daftar (320–560px) dan menempel saat daftar panjang digulir --}}
                        <div x-show="!kata" @class(['hidden lg:block lg:self-stretch', 'lg:order-2' => $kanan])>
                            <div class="relative aspect-[16/10] overflow-hidden rounded-sm bg-brown-800 lg:sticky lg:top-[200px] xl:top-[160px] lg:aspect-auto lg:h-[clamp(320px,100%,560px)]">
                                @if ($fotoGrup)
                                    <button type="button" @click="lihatFoto(@js($dataFoto($menuFotoGrup)))" aria-label="Lihat foto {{ $menuFotoGrup->name }}" data-lihat-foto="{{ $menuFotoGrup->id }}"
                                            class="block h-full w-full cursor-zoom-in border-0 bg-transparent p-0">
                                        <img src="{{ $fotoGrup }}" alt="{{ $menuFotoGrup->name }}" class="h-full w-full object-cover" loading="lazy">
                                    </button>
                                @else
                                    <div class="flex h-full flex-col items-center justify-center gap-4 bg-[radial-gradient(circle_at_30%_20%,rgba(228,185,143,.22),transparent_55%),radial-gradient(circle_at_80%_90%,rgba(181,113,74,.30),transparent_50%)] text-sand-300">
                                        <span class="flex h-20 w-20 items-center justify-center rounded-full border border-[rgba(228,185,143,.4)]">
                                            @if ($chef)<x-tamu.ikon nama="topi-chef" ukuran="34" />@else<x-resto.ikon :minum="$minum" ukuran="34" />@endif
                                        </span>
                                        <span class="font-display text-xs font-semibold uppercase tracking-[.3em] text-[rgba(242,235,220,.8)]">{{ $nama }}</span>
                                    </div>
                                @endif
                                <div class="pointer-events-none absolute inset-3 border border-[rgba(255,253,246,.35)]"></div>
                                @if ($fotoGrup)
                                    {{-- Kartu nama menu di atas foto; klik di dalam kartu tidak membuka penampil foto --}}
                                    <div @click.stop="bukaKartu($event, @js($dataFoto($menuFotoGrup)))" class="absolute inset-x-7 bottom-7 z-10 flex cursor-pointer items-center justify-between gap-4 rounded-2xl bg-cream-50/92 px-[22px] py-4 shadow-[0_14px_34px_-14px_rgba(40,27,18,.55)] backdrop-blur-md" data-kartu-foto-grup>
                                        <div class="min-w-0">
                                            <div class="font-display text-[17px] font-extrabold uppercase leading-tight tracking-[.03em] text-ink-900">{{ $menuFotoGrup->name }}</div>
                                            @if ($menuFotoLaris)
                                                <div class="mt-1 text-[12.5px] text-ink-500">Paling sering dipesan dari {{ $nama }}</div>
                                            @endif
                                        </div>
                                        <div class="flex flex-none items-center gap-3">
                                            <span class="whitespace-nowrap font-display text-base font-bold tabular-nums text-clay-600">{{ $harga($menuFotoGrup) ?? 'Sesuai ukuran' }}</span>
                                            <x-resto.tambah :menu="$menuFotoGrup" />
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- Daftar menu --}}
                        <div class="min-w-0">
                            <div x-show="!kata" class="mb-2 font-display text-[10px] font-semibold uppercase tracking-[.28em] text-clay-500 sm:text-[11px] max-sm:mb-1 max-sm:text-center">{{ $chef ? 'Pilihan dapur kami' : ($minum ? 'Minuman' : 'Makanan') }}</div>
                            <h2 class="m-0 font-display text-[28px] font-extrabold uppercase leading-tight tracking-[.05em] max-sm:text-center max-sm:text-[20px] sm:text-[32px]" :class="kata && 'text-lg! tracking-[.12em]!'" @if ($chef) data-judul-chef @endif>
                                @if ($chef)<x-tamu.ikon nama="topi-chef" ukuran="28" class="mr-2 inline-block -translate-y-0.5 align-middle text-clay-500 max-sm:h-[22px] max-sm:w-[22px]" />@endif{{ $nama }}
                            </h2>
                            {{-- HP: keterangan dan jumlah menu kategori ini dalam satu baris kecil; sm ke atas hanya keterangan --}}
                            <p x-show="!kata" @class(['mb-0 mt-2 text-sm text-ink-500 max-sm:mt-1 max-sm:text-center max-sm:text-[12.5px]', 'sm:hidden' => ! isset($catatan[$nama])]) data-ringkas-kategori>
                                @isset($catatan[$nama])<span class="max-sm:hidden">{{ $catatan[$nama] }}</span>@endisset<span class="sm:hidden">@isset($catatan[$nama]){{ rtrim($catatan[$nama], '.') }} · @endisset{{ $isi->count() }} menu</span>
                            </p>
                            {{-- Di bawah lg: foto kategori sesudah judul, nama dan harga di atas foto, tombol + versi terang --}}
                            <div x-show="!kata" class="relative mt-5 overflow-hidden rounded-[18px] bg-brown-800 shadow-[0_14px_30px_-14px_rgba(40,27,18,.5)] max-sm:mt-4 lg:hidden" data-foto-grup-hp>
                                @if ($fotoGrup)
                                    <button type="button" @click="lihatFoto(@js($dataFoto($menuFotoGrup)))" aria-label="Lihat foto {{ $menuFotoGrup->name }}" data-lihat-foto="{{ $menuFotoGrup->id }}"
                                            class="block w-full cursor-zoom-in border-0 bg-transparent p-0">
                                        <img src="{{ $fotoGrup }}" alt="{{ $menuFotoGrup->name }}" class="aspect-[16/11] w-full object-cover max-sm:aspect-auto max-sm:h-[270px]" loading="lazy">
                                    </button>
                                    <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(180deg,rgba(40,27,18,0)_42%,rgba(40,27,18,.82)_100%)]" aria-hidden="true"></div>
                                    @if ($menuFotoLaris)
                                        <span class="pointer-events-none absolute left-3 top-3 rounded-full bg-cream-50/92 px-2.5 py-1 text-[11px] font-semibold text-ink-900 shadow-wt-xs sm:hidden">Paling sering dipesan</span>
                                    @endif
                                    <div class="pointer-events-none absolute bottom-4 left-4 right-[72px] min-w-0">
                                        <div class="font-display text-[15px] font-extrabold uppercase leading-tight tracking-[.03em] text-white sm:text-[18px]">{{ $menuFotoGrup->name }}</div>
                                        <div class="mt-1 font-display text-sm font-bold tabular-nums text-sand-300">{{ $harga($menuFotoGrup) ?? 'Sesuai ukuran' }}</div>
                                    </div>
                                    <div class="absolute bottom-3.5 right-3.5">
                                        <x-resto.tambah :menu="$menuFotoGrup" gaya="terang" />
                                    </div>
                                @else
                                    <div class="flex aspect-[16/11] flex-col items-center justify-center gap-3 bg-[radial-gradient(circle_at_30%_20%,rgba(228,185,143,.22),transparent_55%),radial-gradient(circle_at_80%_90%,rgba(181,113,74,.30),transparent_50%)] text-sand-300">
                                        <span class="flex h-16 w-16 items-center justify-center rounded-full border border-[rgba(228,185,143,.4)]">
                                            @if ($chef)<x-tamu.ikon nama="topi-chef" ukuran="28" />@else<x-resto.ikon :minum="$minum" ukuran="28" />@endif
                                        </span>
                                        <span class="font-display text-xs font-semibold uppercase tracking-[.3em] text-[rgba(242,235,220,.8)]">{{ $nama }}</span>
                                    </div>
                                @endif
                            </div>
                            <div class="mt-6 flex flex-col" :class="kata && 'mt-3!'">
                                @foreach ($isi as $m)
                                    @php $bisaDetail = (bool) $m->fotoUrl(); @endphp
                                    <article x-show="cocok(@js(Str::lower($m->name.' '.$m->description)))" @if ($bisaDetail) @click="bukaKartu($event, @js($dataFoto($m)))" @endif
                                             @class(['flex items-start gap-3 border-b border-cream-300/70 py-3 last:border-b-0 sm:items-center sm:gap-4 sm:py-4',
                                                 'cursor-pointer transition-colors hover:bg-[rgba(242,235,220,.35)] active:bg-[rgba(242,235,220,.7)]' => $bisaDetail, 'opacity-60' => $m->habis()])>
                                        @if ($foto = $m->fotoUrl())
                                            <button type="button" @click="lihatFoto(@js($dataFoto($m)))" aria-label="Lihat foto {{ $m->name }}" data-lihat-foto="{{ $m->id }}"
                                                    class="h-[80px] w-[80px] flex-none cursor-zoom-in overflow-hidden rounded-[12px] border-0 bg-transparent p-0 transition hover:ring-2 hover:ring-clay-500/50 sm:h-14 sm:w-14 sm:rounded-full">
                                                <img src="{{ $foto }}" alt="{{ $m->name }}" class="h-full w-full object-cover" loading="lazy">
                                            </button>
                                        @endif
                                        <div class="min-w-0 flex-1 max-sm:flex max-sm:min-h-[80px] max-sm:flex-col">
                                            <div class="flex items-center gap-3">
                                                {{-- Nama menu beserta lencana Favorit/Rekomendasi Chef/Baru; baris di bawahnya khusus deskripsi --}}
                                                <div class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1">
                                                    <h3 class="m-0 min-w-0 font-display text-[13px] font-bold uppercase leading-snug tracking-[.08em] text-ink-900 max-sm:font-sans max-sm:text-[14px] max-sm:normal-case max-sm:tracking-normal">@if ($bisaDetail)<button type="button" @click="lihatFoto(@js($dataFoto($m)))" class="m-0 cursor-pointer appearance-none border-0 bg-transparent p-0 text-left text-inherit [font:inherit] [letter-spacing:inherit] [text-transform:inherit] hover:text-clay-600" data-buka-detail aria-label="Lihat detail {{ $m->name }}">{{ $m->name }}</button>@else{{ $m->name }}@endif</h3>
                                                    @if ($m->isTerlaris())
                                                        <span class="flex-none rounded-full bg-[rgba(181,113,74,.12)] px-2 py-0.5 font-display text-[10.5px] font-bold uppercase tracking-[.12em] text-clay-600 sm:text-[9px]" title="Termasuk 5 menu terlaris">★ Favorit</span>
                                                    @endif
                                                    @if ($m->direkomendasikan() && ! $chef)
                                                        <x-resto.lencana-chef />
                                                    @endif
                                                    @if ($m->isNew())
                                                        <span class="flex-none rounded-full bg-[rgba(92,158,103,.14)] px-2 py-0.5 font-display text-[10.5px] font-bold uppercase tracking-[.12em] text-status-available sm:text-[9px]">Baru</span>
                                                    @endif
                                                </div>
                                                <span class="h-[5px] min-w-6 flex-1 border-y border-[rgba(181,113,74,.35)] max-sm:hidden" aria-hidden="true"></span>
                                                <span class="flex-none whitespace-nowrap font-display text-sm font-bold tabular-nums text-clay-600 max-sm:hidden">{{ $harga($m) ?? 'Sesuai ukuran' }}</span>
                                            </div>
                                            @if ($m->description)
                                                <p class="mb-0 mt-1.5 text-[13px] text-ink-500 max-sm:mt-0.5 max-sm:line-clamp-2 max-sm:text-[11.5px] max-sm:leading-[1.3]">{{ $m->description }}</p>
                                            @endif
                                            {{-- HP: baris paling bawah, harga di kiri dan "+ Tambah" / "− n +" (30px, area sentuh 44px) di kanan --}}
                                            <div class="mt-2 flex items-center justify-between gap-3 max-sm:mt-auto max-sm:pt-1.5 sm:hidden">
                                                <span class="whitespace-nowrap font-display text-sm font-bold tabular-nums text-clay-600">{{ $harga($m) ?? 'Sesuai ukuran' }}</span>
                                                <x-resto.tambah :menu="$m" gaya="baris" />
                                            </div>
                                        </div>
                                        <div class="flex-none max-sm:hidden">
                                            <x-resto.tambah :menu="$m" />
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </section>
            @endforeach

            <div x-show="totalCocok === 0" x-cloak class="mx-auto max-w-[520px] py-10 text-center">
                <h2 class="m-0 font-display text-lg font-extrabold uppercase tracking-[.04em]">Menu tidak ditemukan</h2>
                <p class="mb-0 mt-2 text-sm text-ink-500">Coba kata lain, atau tanyakan langsung kepada staf restoran.</p>
                <button type="button" @click="cari = ''" class="mt-5 h-10 rounded-full border border-cream-400 bg-transparent px-5 text-[13px] font-semibold text-brown-800 hover:bg-cream-200">Tampilkan semua menu</button>
            </div>
        </div>
    </div>

    {{-- Penutup: kartu kontak di atas latar krem supaya terpisah jelas dari footer yang sama-sama cokelat --}}
    <section class="bg-cream-50 pb-16 lg:pb-20">
        <div class="wt-container">
            <div class="relative overflow-hidden rounded-sm bg-brown-800 bg-[radial-gradient(circle_at_12%_0%,rgba(228,185,143,.16),transparent_45%),radial-gradient(circle_at_95%_100%,rgba(181,113,74,.28),transparent_50%)]">
                <div class="pointer-events-none absolute inset-3 border border-[rgba(255,253,246,.18)]" aria-hidden="true"></div>
                <div class="relative grid items-center gap-8 px-8 py-10 sm:px-12 sm:py-12 md:grid-cols-[1fr_auto]">
                    <div>
                        <div class="font-display text-[11px] font-semibold uppercase tracking-[.28em] text-sand-300">Butuh bantuan?</div>
                        <h2 class="mb-0 mt-3 font-display text-[20px] font-extrabold uppercase leading-tight tracking-[.04em] text-cream-50 sm:text-[28px]">Ada pertanyaan tentang menu?</h2>
                        <p class="mb-0 mt-2 max-w-[480px] text-sm text-[rgba(242,235,220,.74)]">Staf restoran siap membantu soal bahan, porsi, atau pesanan khusus.</p>
                    </div>
                    <a href="{{ $tanyaWa }}" target="_blank" rel="noopener"
                       class="inline-flex h-12 items-center gap-2.5 self-start rounded-sm bg-clay-500 px-7 font-display text-xs font-semibold uppercase tracking-[.16em] text-cream-50 transition-colors hover:bg-clay-600 hover:text-cream-50 hover:no-underline md:self-auto">
                        <img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="18" height="18" class="brightness-0 invert">
                        Tanya lewat WhatsApp
                    </a>
                </div>
            </div>
        </div>
    </section>

    {{-- Penampil foto menu: ketuk foto untuk melihat lebih detail; ketuk foto besar untuk memperbesar di titik itu --}}
    <template x-teleport="body">
        <div x-show="foto" x-cloak x-transition.opacity role="dialog" aria-modal="true" :aria-label="foto ? 'Foto ' + foto.nama : ''"
             @keydown.escape.window="foto && tutupFoto()" @click.self="tutupFoto()" data-penampil-foto
             class="fixed inset-0 z-[60] flex flex-col bg-[rgba(20,13,8,.96)] max-sm:justify-end max-sm:bg-[rgba(20,13,8,.6)]">
            {{-- Di bawah sm: lembar bawah (foto 4/3, nama, kategori, harga, deskripsi lengkap, jumlah + Tambah); ketuk di luar menutup --}}
            <div x-show="foto" x-transition:enter="transition duration-250 ease-wt" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
                 class="relative max-h-[92dvh] w-full overflow-y-auto overscroll-contain rounded-t-[26px] bg-cream-50 px-5 pt-3 pb-[max(20px,env(safe-area-inset-bottom))] text-ink-900 sm:hidden" data-lembar-foto>
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-cream-400" aria-hidden="true"></div>
                <div class="relative aspect-[4/3] overflow-hidden rounded-[18px] bg-cream-200">
                    <img :src="foto?.url" :alt="foto?.nama" @click="ketukFoto($event)"
                         :style="zoom ? `transform: scale(2.2); transform-origin: ${asalZoom}` : ''"
                         :class="zoom ? 'cursor-zoom-out' : 'cursor-zoom-in'"
                         class="h-full w-full select-none object-cover transition-transform duration-200">
                    <button type="button" @click="tutupFoto()" x-ref="tutupFotoHp" aria-label="Tutup foto"
                            class="absolute right-3 top-3 flex h-11 w-11 items-center justify-center rounded-full border-0 bg-[rgba(20,13,8,.55)] text-cream-50 backdrop-blur-sm">
                        <x-tamu.ikon nama="tutup" ukuran="18" />
                    </button>
                </div>
                <span class="mt-4 inline-flex rounded-full bg-cream-200 px-2.5 py-1 font-display text-[10.5px] font-bold uppercase tracking-[.14em] text-clay-600 sm:text-[10px]" x-show="foto?.grup" x-text="foto?.grup"></span>
                <div class="mt-2 flex items-baseline justify-between gap-4">
                    <div class="min-w-0 font-display text-[20px] font-extrabold uppercase leading-tight tracking-[.03em] text-ink-900" x-text="foto?.nama"></div>
                    <span class="flex-none whitespace-nowrap font-display text-[20px] font-bold tabular-nums text-clay-600" x-text="foto?.harga"></span>
                </div>
                <p class="mb-0 mt-3 text-[15px] leading-relaxed text-ink-900/80" x-show="foto?.ket" x-text="foto?.ket"></p>
                <span x-show="foto?.habis" class="mt-4 inline-block rounded-full bg-[rgba(212,81,74,.1)] px-3 py-1.5 font-display text-[11px] font-bold uppercase tracking-[.12em] text-status-dirty">Sedang tidak tersedia</span>
                <template x-if="foto?.pesan">
                    <div class="mt-5 flex items-center gap-3" x-data="{ n: 1 }">
                        <div class="flex h-[50px] flex-none items-center gap-1 rounded-2xl border border-cream-300 bg-white px-1">
                            <button type="button" @click="n = Math.max(1, n - 1)" :disabled="n <= 1" :aria-label="'Kurangi jumlah ' + foto.nama"
                                    class="flex h-11 w-11 items-center justify-center rounded-xl border-0 bg-transparent text-brown-800 hover:bg-cream-200 disabled:opacity-40">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>
                            </button>
                            <span class="min-w-7 text-center font-display text-base font-bold tabular-nums" x-text="n"></span>
                            <button type="button" @click="n = Math.min(20, n + 1)" :aria-label="'Tambah jumlah ' + foto.nama"
                                    class="flex h-11 w-11 items-center justify-center rounded-xl border-0 bg-transparent text-brown-800 hover:bg-cream-200">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                            </button>
                        </div>
                        <button type="button" @click="Array.from({ length: n }).forEach(() => tambah(foto.id)); tutupFoto()" data-tambah-lembar
                                class="flex h-[50px] min-w-0 flex-1 items-center justify-center gap-1.5 whitespace-nowrap rounded-2xl border-0 bg-clay-500 px-4 font-display text-[13px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600"
                                x-text="'Tambah · ' + rupiah(foto.nilai * n)"></button>
                    </div>
                </template>
            </div>
            <div class="flex flex-none items-center justify-between gap-4 px-4 py-3 text-cream-50 max-sm:hidden sm:px-6">
                <span class="min-w-0 truncate font-display text-xs font-semibold uppercase tracking-[.16em]" x-text="foto?.nama"></span>
                <button type="button" @click="tutupFoto()" x-ref="tutupFoto" aria-label="Tutup foto"
                        class="flex h-10 w-10 flex-none items-center justify-center rounded-full border-0 bg-[rgba(242,235,220,.12)] text-cream-50 hover:bg-[rgba(242,235,220,.2)]">
                    <x-tamu.ikon nama="tutup" ukuran="18" />
                </button>
            </div>
            {{-- Ketuk di luar foto untuk menutup --}}
            <div class="flex min-h-0 flex-1 items-center justify-center overflow-hidden p-3 max-sm:hidden sm:p-8" @click.self="tutupFoto()">
                <img :src="foto?.url" :alt="foto?.nama" @click="ketukFoto($event)" @mousemove="zoom && geserFoto($event)"
                     :style="zoom ? `transform: scale(2.2); transform-origin: ${asalZoom}` : ''"
                     :class="zoom ? 'cursor-zoom-out' : 'cursor-zoom-in'"
                     class="max-h-full max-w-full select-none rounded-sm object-contain transition-transform duration-200">
            </div>
            <div class="flex flex-none flex-wrap items-center justify-between gap-x-6 gap-y-3 border-t border-[rgba(242,235,220,.12)] px-4 py-4 text-cream-50 max-sm:hidden sm:px-6">
                <div class="min-w-0 flex-1">
                    <p class="m-0 text-[13px] leading-snug text-[rgba(242,235,220,.8)]" x-show="foto?.ket" x-text="foto?.ket"></p>
                    <p class="m-0 mt-1 text-[11px] text-[rgba(242,235,220,.55)]" x-text="zoom ? 'Ketuk foto untuk kembali.' : 'Ketuk foto untuk memperbesar.'"></p>
                </div>
                <div class="flex flex-none items-center gap-4">
                    <span class="font-display text-base font-bold tabular-nums text-sand-300" x-text="foto?.harga"></span>
                    <span x-show="foto?.habis" class="rounded-full bg-[rgba(212,81,74,.2)] px-2.5 py-1 font-display text-[10.5px] font-bold uppercase tracking-[.12em] text-[#F2B8B4] sm:text-[10px]">Sedang tidak tersedia</span>
                    <template x-if="foto?.pesan">
                        <div>
                            <button type="button" x-show="!jumlah(foto.id)" @click="tambah(foto.id)"
                                    class="flex h-10 items-center gap-1.5 rounded-full border-0 bg-clay-500 px-5 font-display text-xs font-semibold text-cream-50 hover:bg-clay-600">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                Tambah ke pesanan
                            </button>
                            <div x-show="jumlah(foto.id)" class="flex items-center gap-0.5 rounded-full border border-[rgba(242,235,220,.3)] p-0.5">
                                <button type="button" @click="kurang(foto.id)" :aria-label="'Kurangi ' + foto.nama"
                                        class="flex h-9 w-9 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full border-0 bg-transparent text-cream-50 hover:bg-[rgba(242,235,220,.12)]">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>
                                </button>
                                <span class="min-w-7 text-center font-display text-sm font-bold tabular-nums" x-text="jumlah(foto.id)"></span>
                                <button type="button" @click="tambah(foto.id)" :aria-label="'Tambah ' + foto.nama"
                                        class="flex h-9 w-9 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full border-0 bg-clay-500 text-cream-50 hover:bg-clay-600">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </template>

    {{-- Kartu keranjang melayang di bawah layar; klik di mana saja membuka panel pesanan --}}
    <div x-show="totalItem > 0 && !panel" x-cloak
         x-transition:enter="transition duration-300 ease-wt" x-transition:enter-start="translate-y-6 opacity-0" x-transition:enter-end="translate-y-0 opacity-100"
         x-transition:leave="transition duration-150 ease-wt" x-transition:leave-start="translate-y-0 opacity-100" x-transition:leave-end="translate-y-6 opacity-0"
         class="pointer-events-none fixed inset-x-0 bottom-0 z-30 px-3 pb-[max(12px,env(safe-area-inset-bottom))] sm:px-6 sm:pb-6" data-bar-keranjang>
        <div class="pointer-events-auto mx-auto flex max-w-[680px] items-center gap-3 rounded-[18px] bg-brown-900 p-2.5 pl-3 shadow-[0_18px_40px_-12px_rgba(40,27,18,.6),0_2px_6px_rgba(40,27,18,.12)] sm:gap-4 sm:p-3 sm:pl-4">
            <button type="button" @click="bukaPanel()" class="flex min-w-0 flex-1 items-center gap-3 border-0 bg-transparent p-0 text-left" aria-label="Lihat pesanan">
                <span class="relative flex h-11 w-11 flex-none items-center justify-center rounded-xl bg-[rgba(242,235,220,.10)] text-cream-150">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5.5 8h13l-1.1 11.1a1 1 0 0 1-1 .9H7.6a1 1 0 0 1-1-.9L5.5 8Z"/><path d="M9 8V7a3 3 0 0 1 6 0v1"/></svg>
                    {{-- Lencana jumlah; berdenyut sebentar setiap jumlah berubah --}}
                    <span x-text="totalItem" x-effect="totalItem && $el.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.3)' }, { transform: 'scale(1)' }], { duration: 280, easing: 'ease-out' })"
                          class="absolute -right-1.5 -top-1.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-sand-300 px-1 text-[11px] font-bold tabular-nums text-brown-900 ring-2 ring-brown-900"></span>
                </span>
                <span class="min-w-0">
                    <span class="block font-display text-[11px] font-bold uppercase leading-tight tracking-[.06em] text-sand-300 sm:text-[10px] sm:tracking-[.16em]">Pesanan Anda</span>
                    <span class="mt-0.5 block whitespace-nowrap font-display text-[17px] font-bold tabular-nums text-cream-50" x-text="rupiah(total)"></span>
                </span>
            </button>
            <button type="button" @click="bukaPanel()"
                    class="group inline-flex h-12 flex-none items-center gap-2 rounded-xl border-0 bg-sand-300 px-4 font-display text-xs font-bold uppercase tracking-[.08em] text-brown-900 shadow-wt-xs transition-colors hover:bg-cream-200 sm:px-6 sm:text-[13px]">
                Lanjutkan
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="transition-transform group-hover:translate-x-0.5"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </button>
        </div>
    </div>

    {{-- Tawaran masuk saat tamu (belum masuk) menekan Lanjut: masuk/daftar, atau lanjut tanpa akun. Keranjang tetap tersimpan. --}}
    <x-tawaran-akun kunci="wt.resto.tanpa-akun" :kembali="route('menu', ['lanjut' => 1])" :varian="[
        'luar' => ['manfaat' => [
                ['Data pemesan terisi otomatis', 'Nama dan nomor WhatsApp tidak perlu diketik ulang setiap kali memesan.'],
                ['Riwayat pesanan tersimpan', 'Pantau status pesanan kapan saja melalui menu Pesanan saya.'],
            ], 'lanjut' => 'Lanjutkan sebagai tamu', 'ingat' => true, 'catatan' => 'Isi keranjang Anda tetap tersimpan setelah masuk.'],
        'menginap' => ['manfaat' => [
                ['Kamar langsung dikenali', 'Pesanan berikutnya tidak lagi memerlukan tautan reservasi.'],
                ['Riwayat pesanan tersimpan', 'Pantau status pesanan kapan saja melalui menu Pesanan saya.'],
            ], 'lanjut' => 'Lanjutkan sebagai tamu', 'ingat' => true, 'catatan' => 'Isi keranjang Anda tetap tersimpan setelah masuk.'],
        'kamar' => ['manfaat' => [
                ['Kamar langsung dikenali', 'Masuk dengan akun yang dipakai saat memesan kamar, tanpa tautan reservasi.'],
                ['Tagihkan ke kamar', 'Pesanan dapat dibayar sekaligus saat check-out.'],
                ['Riwayat pesanan tersimpan', 'Pantau status pesanan kapan saja melalui menu Pesanan saya.'],
            ], 'lanjut' => 'Pakai tautan reservasi', 'ingat' => false, 'catatan' => 'Isi keranjang Anda tetap tersimpan setelah masuk.'],
    ]" />


    {{-- Panel pesanan: 1) keranjang dan cara penyajian, 2) data pemesan dan metode bayar --}}
    <div x-show="panel" x-cloak @click="tutupPanel()" x-transition.opacity class="fixed inset-0 z-[60] bg-[rgba(62,42,28,.40)]"></div>
    <aside x-show="panel" x-cloak x-ref="panel" @keydown.escape.window="if (lembar) return tutupLembar(); panel && !tawarAkun && tutupPanel()"
           x-transition:enter="transition duration-250 ease-wt" x-transition:enter-start="translate-x-full" x-transition:enter-end="translate-x-0"
           x-transition:leave="transition duration-200 ease-wt" x-transition:leave-start="translate-x-0" x-transition:leave-end="translate-x-full"
           role="dialog" aria-modal="true" aria-labelledby="judul-pesanan"
           class="wt-panel-kecil wt-isian-kecil fixed inset-y-0 right-0 z-[60] flex w-[460px] max-w-full flex-col bg-cream-50 shadow-wt-lg">
        <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-4 py-3.5 sm:px-6 sm:py-4" :inert="lembar">
            <button type="button" x-show="langkah === 2" @click="langkah = 1" aria-label="Kembali ke keranjang"
                    class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
            </button>
            <div class="min-w-0 flex-1">
                <div id="judul-pesanan" class="font-display text-[15px] font-extrabold uppercase tracking-[.04em] sm:text-[17px]" x-text="langkah === 1 ? 'Pesanan Anda' : 'Pemesan dan pembayaran'"></div>
                <div class="text-xs text-ink-500" x-text="'Langkah ' + langkah + ' dari 2'"></div>
            </div>
            <button type="button" @click="tutupPanel()" aria-label="Tutup"
                    class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4 sm:px-6 sm:py-5" :inert="lembar">
            {{-- Langkah 1 --}}
            <div x-show="langkah === 1" class="flex flex-col gap-5">
                {{-- Tamu menginap (pra-pesan sebelum check-in, atau sedang menginap) lewat token reservasi, tautan bertoken (session),
                     atau akun; tamu luar membayar di muka --}}
                <div data-isian="kamar">
                    {{-- Dua kartu radio: lingkaran di kiri, judul dan keterangan singkat --}}
                    <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Jenis tamu" data-jenis-tamu>
                        @foreach (['luar' => ['Tidak menginap', 'Bayar saat pesan'], 'menginap' => ['Tamu menginap', 'Tagih ke kamar']] as $nilai => [$label, $ket])
                            <button type="button" role="radio" :aria-checked="(jenis === '{{ $nilai }}').toString()" @click="pilihJenis('{{ $nilai }}')"
                                    class="flex min-h-14 min-w-0 items-center gap-2 rounded-xl border-[1.5px] px-2.5 py-2.5 text-left transition"
                                    :class="jenis === '{{ $nilai }}' ? 'border-brown-800 bg-white' : 'border-cream-300 bg-cream-50 hover:border-cream-400'">
                                <span class="flex h-[18px] w-[18px] flex-none items-center justify-center rounded-full border-[1.5px] transition" aria-hidden="true"
                                      :class="jenis === '{{ $nilai }}' ? 'border-brown-800' : 'border-cream-400'">
                                    <span class="h-2 w-2 rounded-full bg-brown-800" x-show="jenis === '{{ $nilai }}'"></span>
                                </span>
                                <span class="min-w-0">
                                    <span class="block whitespace-nowrap text-[13px] font-bold leading-tight text-ink-900">{{ $label }}</span>
                                    <span class="mt-0.5 block whitespace-nowrap text-[11.5px] leading-tight text-ink-500">{{ $ket }}</span>
                                </span>
                            </button>
                        @endforeach
                    </div>

                    <div x-show="jenis === 'menginap'" x-cloak class="mt-3 flex flex-col gap-3">
                        {{-- Belum ada reservasi aktif: isian token reservasi --}}
                        <template x-if="!reservasiList.length">
                            <form @submit.prevent="cekToken()" novalidate data-isian-token>
                                <label class="wt-field-label mb-1.5 block" for="token-reservasi">Token reservasi <x-tanda-wajib /></label>
                                <div class="flex gap-2">
                                    <input id="token-reservasi" type="text" x-model="tokenIsian" @input="tokenGalat = null" maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false"
                                           placeholder="Misalnya H3ET-867W" aria-required="true" class="wt-input h-11 min-w-0 flex-1 uppercase tracking-[.08em] placeholder:normal-case placeholder:tracking-normal"
                                           :class="tokenGalat && 'is-invalid'">
                                    <button type="submit" :disabled="!!cekProses" class="h-11 flex-none rounded border-0 bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900 disabled:opacity-70"
                                            x-text="cekProses ? 'Memeriksa…' : 'Cek'">Cek</button>
                                </div>
                                <span x-show="tokenGalat" x-text="tokenGalat" x-cloak class="mt-1.5 block text-xs font-medium text-status-dirty" role="alert" data-galat-token></span>
                                <p class="mb-0 mt-1.5 text-xs leading-snug text-ink-500">{{ \App\Services\Reservasi\AksesReservasi::TANPA_AKSES }} Lupa token? <a href="{{ $urlCekPesanan }}" class="font-semibold text-clay-600 hover:underline">Cek Pesanan</a></p>
                            </form>
                        </template>
                        {{-- Akun dengan beberapa reservasi aktif: pilih reservasi dulu --}}
                        <template x-if="reservasiList.length > 1">
                            <div role="radiogroup" aria-label="Reservasi" class="flex flex-col gap-2" data-pilih-reservasi>
                                <span class="text-[12.5px] font-semibold text-ink-900">Pilih reservasi</span>
                                <template x-for="r in reservasiList" :key="r.kode">
                                    <button type="button" role="radio" :aria-checked="(reservasiKode === r.kode).toString()" @click="pilihReservasi(r.kode)"
                                            class="flex min-h-11 items-center justify-between gap-3 rounded-xl border-[1.5px] px-3.5 py-2.5 text-left text-[13px] transition"
                                            :class="reservasiKode === r.kode ? 'border-brown-800 bg-white' : 'border-cream-300 bg-cream-50 hover:border-cream-400'">
                                        <span class="font-semibold tabular-nums" x-text="r.kode"></span>
                                        <span class="text-ink-500" x-text="r.tanggal + ' · ' + r.status"></span>
                                    </button>
                                </template>
                            </div>
                        </template>
                        {{-- Ringkasan reservasi terpilih dan pilihan kamar --}}
                        <template x-if="res">
                            <div class="rounded-xl border border-[rgba(92,158,103,.4)] bg-[rgba(92,158,103,.06)] p-3.5" data-ringkasan-reservasi>
                                <div class="flex items-start gap-3">
                                    <span class="flex h-[30px] w-[30px] flex-none items-center justify-center rounded-full bg-status-available text-white" aria-hidden="true">
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <div class="text-[14px] font-bold leading-snug tabular-nums text-ink-900" x-text="res.kode + ' · ' + res.nama"></div>
                                        <div class="mt-0.5 text-[12px] leading-snug text-ink-500" x-text="res.tanggal + (kamarList.length === 1 ? ' · ' + kamarList[0].label : '')"></div>
                                        <div class="mt-1 text-[12px] font-bold" :class="prapesan ? 'text-[#7A520C]' : 'text-status-available'" x-text="res.status"></div>
                                    </div>
                                    <button type="button" x-show="dariSesi" @click="gantiToken()" class="wt-sentuh flex-none border-0 bg-transparent p-0 text-[12.5px] font-bold text-clay-600 hover:underline" data-ganti-token>Ganti</button>
                                </div>
                                {{-- Lewat token: konfirmasi nomor WhatsApp pemesan sekali (AksesReservasi::verifikasiHp) --}}
                                <template x-if="res.perluHp">
                                    <form @submit.prevent="verifikasiHp()" class="mt-3 border-t border-dashed border-[rgba(92,158,103,.5)] pt-3" novalidate data-verifikasi-hp>
                                        <label class="block text-[13px] font-bold leading-snug text-ink-900" for="hp-pemesan">{{ \App\Services\Reservasi\AksesReservasi::MINTA_HP }} <x-tanda-wajib /></label>
                                        <p class="mb-0 mt-0.5 text-[12px] leading-snug text-ink-500">Sekali saja untuk reservasi ini. Berlaku juga untuk laundry.</p>
                                        <div class="mt-2.5 flex gap-2">
                                            <input id="hp-pemesan" type="tel" inputmode="tel" x-model="hpIsian" @input="hpGalat = null" maxlength="20" autocomplete="tel" placeholder="08xxxxxxxxxx"
                                                   aria-required="true" class="wt-input h-11! min-h-11! min-w-0 flex-1 bg-white" :class="hpGalat && 'is-invalid'">
                                            <button type="submit" :disabled="!!hpProses" class="h-11 flex-none rounded-lg border-0 bg-brown-800 px-4 text-[13.5px] font-semibold text-cream-50 hover:bg-brown-900 disabled:opacity-60">Konfirmasi</button>
                                        </div>
                                        <span x-show="hpGalat" x-text="hpGalat" x-cloak class="mt-1.5 block text-xs font-medium text-status-dirty" role="alert" data-galat-hp></span>
                                        <p class="mb-0 mt-1.5 text-[12px] text-ink-500" x-show="res.petunjukHp">Nomor pemesan: <span class="tabular-nums" x-text="res.petunjukHp"></span></p>
                                    </form>
                                </template>
                                <div x-show="!res.perluHp && kamarList.length > 1" class="mt-3 border-t border-dashed border-[rgba(92,158,103,.5)] pt-3" role="radiogroup" aria-label="Kamar" data-pilih-kamar>
                                    <span class="mb-1.5 block text-[12.5px] font-semibold text-ink-900">Kamar</span>
                                    <div class="flex flex-col gap-1.5">
                                        <template x-for="k in kamarList" :key="k.id">
                                            <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-lg border bg-white px-3 py-2 text-[13px] transition hover:border-brown-800 has-[:checked]:border-brown-800 has-[:checked]:bg-cream-200"
                                                   :class="galat.kamar ? 'border-status-dirty' : 'border-cream-300'">
                                                <input type="radio" name="reservation_room_id" :value="k.id" :checked="kamarId === k.id" @change="kamarId = k.id; delete galat.kamar" class="accent-brown-800">
                                                <span class="font-semibold" x-text="k.label"></span>
                                            </label>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </template>
                        <span x-show="galat.kamar" x-text="galat.kamar" x-cloak class="block text-xs font-medium text-status-dirty" role="alert"></span>
                    </div>
                </div>

                {{-- Daftar menu: jumlah menu dan porsi, tautan kembali ke daftar menu, baris per menu tanpa kotak luar --}}
                <div data-daftar-keranjang>
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="text-[13.5px] font-bold text-ink-900" x-text="daftar.length + ' menu · ' + totalItem + ' porsi'"></span>
                        <button type="button" @click="tutupPanel(); $nextTick(() => $refs.daftarMenu?.scrollIntoView({ behavior: 'smooth', block: 'start' }))"
                                class="wt-sentuh flex-none border-0 bg-transparent p-0 text-[13px] font-bold text-clay-600 hover:underline" data-tambah-menu>+ Tambah menu</button>
                    </div>
                    <div class="mt-1 flex flex-col divide-y divide-cream-200">
                        <template x-for="b in daftar" :key="b.id">
                            <div class="py-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0 flex-1 text-[14px] font-bold leading-snug text-ink-900 [overflow-wrap:anywhere]" x-text="b.nama"></div>
                                    <div class="flex-none text-[14px] font-bold tabular-nums text-ink-900" x-text="rupiah(b.subtotal)"></div>
                                </div>
                                <div class="mt-1 flex items-center justify-between gap-3">
                                    <div class="min-w-0 flex-1">
                                        <div class="text-[12px] tabular-nums text-ink-500" x-text="rupiah(b.harga) + ' / porsi'"></div>
                                        {{-- Catatan per menu untuk dapur, seperti di aplikasi pesan antar --}}
                                        <template x-if="ubahCatatan !== b.id">
                                            <button type="button" @click="bukaCatatan(b.id)"
                                                    class="mt-1 flex min-h-8 max-w-full items-center gap-1.5 border-0 bg-transparent p-0 text-left text-[12px] pointer-coarse:min-h-10"
                                                    :aria-label="(b.note ? 'Ubah catatan ' : 'Tambah catatan untuk ') + b.nama">
                                                <svg class="flex-none text-clay-600" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/></svg>
                                                <span x-show="!b.note" class="font-bold text-clay-600">Tambah catatan</span>
                                                <span x-show="b.note" class="min-w-0 truncate italic text-ink-900" x-text="'“' + b.note + '”'"></span>
                                                <span x-show="b.note" class="flex-none font-bold text-clay-600">Ubah</span>
                                            </button>
                                        </template>
                                    </div>
                                    <div class="flex flex-none items-center gap-0.5 rounded-full border border-cream-300 bg-white p-0.5">
                                        <button type="button" @click="kurang(b.id)" :aria-label="'Kurangi ' + b.nama" class="flex h-8 w-8 pointer-coarse:h-10 pointer-coarse:w-10 items-center justify-center rounded-full border-0 bg-transparent text-brown-800 hover:bg-cream-200">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>
                                        </button>
                                        <span class="min-w-5 text-center text-[14px] font-bold tabular-nums" x-text="b.qty"></span>
                                        <button type="button" @click="tambah(b.id)" :aria-label="'Tambah ' + b.nama" class="flex h-8 w-8 pointer-coarse:h-10 pointer-coarse:w-10 items-center justify-center rounded-full border-0 bg-transparent text-brown-800 hover:bg-cream-200">
                                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                                        </button>
                                    </div>
                                </div>
                                <template x-if="ubahCatatan === b.id">
                                    <div class="mt-2">
                                        <div class="flex items-center gap-2">
                                            <input type="text" x-model="catatan[b.id]" maxlength="150" placeholder="Permintaan untuk menu ini"
                                                   x-init="$nextTick(() => $el.focus())" @keydown.enter.prevent="simpanCatatan()" @keydown.escape.stop="simpanCatatan()"
                                                   class="wt-input h-9 min-w-0 flex-1 text-[13px]" :aria-label="'Catatan untuk ' + b.nama">
                                            <button type="button" @click="simpanCatatan()"
                                                    class="h-9 flex-none rounded border-0 bg-brown-800 px-3.5 text-xs font-semibold text-cream-50 hover:bg-brown-900">Simpan</button>
                                        </div>
                                        <div class="mt-1 text-right text-[11px] tabular-nums text-ink-500" x-text="(catatan[b.id] || '').length + '/150'"></div>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>

                <div>
                    <div class="mb-2 flex items-baseline justify-between gap-3">
                        <span class="wt-field-label">Cara terima <x-tanda-wajib /></span>
                        <span x-show="galat.serving_type" x-text="galat.serving_type" x-cloak class="text-[11px] font-medium text-status-dirty"></span>
                    </div>
                    {{-- Kartu pilihan: 3 kolom bila ada Antar ke kamar (hanya tamu menginap), selain itu 2 kolom; nilai serving_type tetap --}}
                    <div class="grid gap-2" :class="jenis !== 'luar' ? 'grid-cols-3' : 'grid-cols-2'" role="radiogroup" aria-label="Cara terima" aria-required="true" data-cara-menikmati>
                        @foreach ([
                            ['room_service', 'Antar ke kamar', 'Ke kamar Anda', '<path d="M4 21V5a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v16"/><path d="M2 21h20"/><path d="M15 12h.01"/>'],
                            ['take_away', 'Ambil sendiri', 'Dibungkus, ambil di resto', '<path d="M6 8h12l1 13H5L6 8Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>'],
                            ['dine_in', 'Makan di tempat', 'Disajikan di resto', '<path d="M7 3v8a2 2 0 0 0 2 2v8"/><path d="M11 3v8a2 2 0 0 1-2 2"/><path d="M17 21V3c-1.7 1-3 3.2-3 6v4h3"/>'],
                        ] as [$nilai, $label, $ket, $ikon])
                            <label @if ($nilai === 'room_service') x-show="jenis !== 'luar'" x-cloak @endif
                                   class="group relative flex min-w-0 cursor-pointer flex-col items-start gap-2 rounded-xl border-[1.5px] bg-cream-50 p-2.5 transition hover:border-cream-400 has-[:checked]:border-brown-800 has-[:checked]:bg-white has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-clay-500"
                                   :class="galat.serving_type ? 'border-status-dirty' : 'border-cream-300'">
                                <input type="radio" name="serving_type" value="{{ $nilai }}" x-model="isi.serving_type" @change="delete galat.serving_type" class="sr-only">
                                <span class="flex h-[30px] w-[30px] flex-none items-center justify-center rounded-lg bg-cream-200 text-clay-600 transition group-has-[:checked]:bg-brown-800 group-has-[:checked]:text-cream-50" aria-hidden="true">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">{!! $ikon !!}</svg>
                                </span>
                                <span class="min-w-0 max-w-full">
                                    <span class="block text-[12.5px] font-bold leading-tight text-ink-900">{{ $label }}</span>
                                    <span class="mt-0.5 block text-[11px] leading-snug text-ink-500 [overflow-wrap:anywhere]" @if ($nilai === 'room_service') x-text="kamarDipilih ? (kamarDipilih.nomor ? 'Kamar ' + kamarDipilih.nomor : kamarDipilih.label) : @js($ket)" @endif>{{ $ket }}</span>
                                </span>
                                <span class="absolute right-2 top-2 hidden h-4 w-4 items-center justify-center rounded-full bg-status-available text-white group-has-[:checked]:flex" aria-hidden="true">
                                    <svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    {{-- Makan di tempat: nomor meja (opsional), disimpan di awal catatan pesanan ("Meja 5 · ...") --}}
                    <div x-show="isi.serving_type === 'dine_in'" x-cloak class="mt-2" data-isian-meja>
                        <input type="text" x-model="isi.meja" @input="delete galat.meja" maxlength="{{ \App\Models\ServiceOrder::MAKS_MEJA }}" placeholder="Nomor meja"
                               aria-label="Nomor meja (opsional)" autocomplete="off" class="wt-input h-11" :class="galat.meja && 'is-invalid'">
                        <span x-show="galat.meja" x-text="galat.meja" x-cloak class="mt-1 block text-[11px] font-medium text-status-dirty"></span>
                    </div>
                </div>

                {{-- Kapan disiapkan: sekarang atau dijadwalkan. Waktu dipilih di lembar pilih (slot 30 menit dari App\Services\Layanan\JadwalResto);
                     pilihan awal tanggal pertama yang tersedia dan slot pertamanya --}}
                @php
                    // Tampilan awal (sebelum Alpine): jadwal reservasi awal bila tab Tamu menginap aktif, selain itu jadwal umum
                    $resAwal = $jenisAwal === 'menginap' ? $reservasi->firstWhere('kode', $reservasiAwal) : null;
                    $praAwal = ($resAwal['tahap'] ?? null) === 'prapesan';
                    $jadwalAwal = $resAwal['jadwal'] ?? $jadwal;
                    $jamAwal = $jadwalAwal ? collect($jadwalAwal[0]['bagian'])->flatMap(fn ($b) => $b['slot'])->first() : null;
                    $teksWaktuAwal = $jamAwal ? $jadwalAwal[0]['teks'].' · '.str_replace(':', '.', $jamAwal) : 'Belum ada jadwal yang bisa dipilih';
                    $nantiAwal = $praAwal || ! $sekarangBisa;
                @endphp
                <div data-isian="jadwal" data-kapan-disiapkan>
                    <span class="wt-field-label mb-2 block">Kapan disiapkan?</span>
                    {{-- Pra-pesan selalu dijadwalkan (rentang JadwalResto::batasReservasi): cukup keterangan, tanpa pilihan Sekarang --}}
                    <p x-show="prapesan" @unless ($praAwal) x-cloak @endunless class="m-0 flex items-start gap-2 rounded-lg border border-cream-300 bg-cream-100 px-3 py-2.5 text-[13px] leading-snug text-ink-900" data-prapesan-jadwal>
                        <x-tamu.ikon nama="kalender" ukuran="16" class="mt-px text-clay-600" />
                        <span x-text="res?.keterangan">{{ $resAwal['keterangan'] ?? '' }}</span>
                    </p>
                    {{-- Kontrol segmen: Sekarang nonaktif selama Resto tutup (JadwalResto::sekarangBisa) --}}
                    <div x-show="!prapesan" @if ($praAwal) x-cloak @endif class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="Kapan disiapkan" data-pilih-waktu>
                        <button type="button" role="radio" :aria-checked="(waktu === 'sekarang').toString()" @click="pilihWaktu('sekarang')" @disabled(! $sekarangBisa) data-waktu-sekarang
                                class="min-h-14 min-w-0 rounded-xl border-[1.5px] px-3 py-2.5 text-left leading-tight transition disabled:cursor-not-allowed disabled:opacity-60"
                                :class="waktu === 'sekarang' ? 'border-brown-800 bg-brown-800 text-cream-50' : 'border-cream-300 bg-cream-50 text-ink-900 enabled:hover:border-cream-400'">
                            <span class="block text-[13px] font-bold">Sekarang</span>
                            <span class="mt-0.5 block text-[11.5px]" :class="waktu === 'sekarang' ? 'text-sand-300' : 'text-ink-500'">{{ $sekarangBisa ? 'Siap 20–30 menit' : $bukaLagi }}</span>
                        </button>
                        <button type="button" role="radio" :aria-checked="(waktu === 'nanti').toString()" @click="pilihWaktu('nanti')"
                                class="min-h-14 min-w-0 rounded-xl border-[1.5px] px-3 py-2.5 text-left leading-tight transition"
                                :class="waktu === 'nanti' ? 'border-brown-800 bg-brown-800 text-cream-50' : 'border-cream-300 bg-cream-50 text-ink-900 hover:border-cream-400'">
                            <span class="block text-[13px] font-bold">Jadwalkan</span>
                            <span class="mt-0.5 block truncate text-[11.5px] tabular-nums" :class="waktu === 'nanti' ? 'text-sand-300' : 'text-ink-500'"
                                  x-text="waktu === 'nanti' && jam && hariDipilih ? waktuRingkas : 'Pilih hari dan jam'">Pilih hari dan jam</span>
                        </button>
                    </div>
                    {{-- Kotak waktu: seluruh kotak membuka lembar pilih --}}
                    <div x-show="waktu === 'nanti'" @unless ($nantiAwal) x-cloak @endunless class="mt-3" data-pilih-jadwal>
                        <span id="label-waktu-disiapkan" class="wt-field-label mb-1.5 block">Waktu disiapkan <span x-show="prapesan" x-cloak><x-tanda-wajib /></span></span>
                        <button type="button" x-ref="kotakWaktu" @click="bukaLembar()" :disabled="!jadwalAktif.length" aria-haspopup="dialog"
                                aria-labelledby="label-waktu-disiapkan teks-waktu-disiapkan" aria-describedby="galat-jadwal" :aria-invalid="(!!galat.jadwal).toString()"
                                :aria-required="prapesan ? 'true' : null"
                                class="flex min-h-14 w-full items-center gap-3 rounded-[10px] border bg-white px-3.5 py-2 text-left transition hover:border-brown-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-clay-500 disabled:cursor-not-allowed disabled:opacity-60"
                                :class="galat.jadwal ? 'border-status-dirty' : 'border-cream-400'" data-kotak-waktu>
                            <span id="teks-waktu-disiapkan" class="min-w-0 flex-1">
                                <span class="block text-[15px] font-bold leading-tight tabular-nums text-ink-900" x-text="kotakWaktu" data-teks-waktu>{{ $teksWaktuAwal }}</span>
                                <span x-show="jadwalAktif.length" class="block text-[11px] text-ink-500">WITA</span>
                            </span>
                            <span x-show="jadwalAktif.length" class="flex-none text-[13px] font-semibold text-clay-600">Ubah</span>
                        </button>
                        <span x-show="galat.jadwal" id="galat-jadwal" x-text="galat.jadwal" x-cloak class="mt-1.5 block text-xs font-medium text-status-dirty" role="alert"></span>
                    </div>
                </div>

                <label class="block">
                    <span class="wt-field-label mb-1.5 block">Catatan untuk restoran (opsional)</span>
                    <textarea x-model="isi.note" rows="2" maxlength="255" placeholder="Permintaan khusus untuk restoran (opsional)" class="wt-input"></textarea>
                </label>
            </div>

            {{-- Langkah 2 --}}
            <div x-show="langkah === 2" x-cloak class="flex flex-col gap-5">
                {{-- Ringkasan pesanan dari langkah 1; Ubah kembali ke keranjang --}}
                <div class="flex items-start gap-3 rounded-2xl bg-cream-100 px-4 py-3.5" data-ringkasan-langkah2>
                    <div class="min-w-0 flex-1">
                        <div class="text-[13.5px] font-bold text-ink-900" x-text="daftar.length + ' menu · ' + totalItem + ' porsi'"></div>
                        <div class="mt-0.5 text-[12px] leading-snug text-ink-500" x-text="ringkasCara"></div>
                        <div x-show="kamarDipilih && jenis !== 'luar'" class="mt-0.5 text-[12px] leading-snug text-ink-500" x-text="kamarDipilih?.label"></div>
                    </div>
                    <button type="button" @click="langkah = 1" class="wt-sentuh flex-none border-0 bg-transparent p-0 text-[12.5px] font-bold text-clay-600 hover:underline">Ubah</button>
                </div>

                {{-- Keranjang tersimpan di peramban; setelah masuk panel pesanan dibuka lagi (?lanjut) --}}
                {{-- Tamu menginap: pemesan = pemesan reservasi, tinggal memilih cara bayar --}}
                <template x-if="jenis !== 'luar'">
                    <div class="flex flex-col gap-4">
                        <div class="rounded-xl border border-[rgba(92,158,103,.4)] bg-[rgba(92,158,103,.06)] px-3.5 py-3" data-pemesan-reservasi>
                            <div class="text-[13px] font-bold text-ink-900">Pemesan: <span x-text="res?.nama"></span></div>
                            <div class="mt-0.5 text-[12px] leading-snug text-ink-500">Sesuai data reservasi <span class="tabular-nums" x-text="res?.kode"></span>, tidak perlu diisi lagi.</div>
                        </div>
                        <fieldset class="m-0 min-w-0 border-0 p-0">
                            <legend class="wt-field-label mb-2 p-0">Pembayaran</legend>
                            <div class="flex flex-col gap-2">
                                @foreach ([['kamar', 'Masuk tagihan kamar', 'Dibayar saat check-out. Pesanan langsung diproses dapur.'], ['sekarang', 'Bayar sekarang', 'Virtual account atau QRIS']] as [$nilai, $label, $ket])
                                    <label class="group flex cursor-pointer items-start gap-2.5 rounded-xl border-[1.5px] border-cream-300 bg-cream-50 px-3 py-3 transition hover:border-cream-400 has-[:checked]:border-brown-800 has-[:checked]:bg-white has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-clay-500">
                                        <input type="radio" name="tagih" value="{{ $nilai }}" x-model="tagih" class="sr-only">
                                        <span class="mt-px flex h-[18px] w-[18px] flex-none items-center justify-center rounded-full border-[1.5px] border-cream-400 transition group-has-[:checked]:border-brown-800" aria-hidden="true">
                                            <span class="hidden h-2 w-2 rounded-full bg-brown-800 group-has-[:checked]:block"></span>
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block text-[13px] font-bold leading-tight text-ink-900">{{ $label }}</span>
                                            <span class="mt-0.5 block text-[11.5px] leading-snug text-ink-500">{{ $ket }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    </div>
                </template>

                {{-- Tidak menginap: data pemesan (terisi dari akun bila sudah masuk) --}}
                <div x-show="jenis === 'luar'" class="flex flex-col gap-3.5" data-data-pemesan>
                    <div class="flex items-baseline justify-between gap-3">
                        <span class="text-[13.5px] font-bold text-ink-900">Data pemesan</span>
                        <span x-show="!cfg.tamu && !!(cfg.pemesan?.name || cfg.pemesan?.phone || cfg.pemesan?.email)" x-cloak class="text-[12px] text-ink-500" data-terisi-akun>Terisi dari akun</span>
                    </div>
                    @foreach ([
                        ['name', 'Nama', 'text', 'name', 'Nama Anda'],
                        ['phone', 'Nomor WhatsApp', 'tel', 'tel', '08xxxxxxxxxx'],
                        ['email', 'Email', 'email', 'email', 'Untuk bukti pembayaran'],
                    ] as [$f, $label, $type, $auto, $ph])
                        <label class="block">
                            <span class="wt-field-label mb-1.5 block">{{ $label }} <x-tanda-wajib /></span>
                            <input type="{{ $type }}" x-model="isi.{{ $f }}" @input="delete galat.{{ $f }}" autocomplete="{{ $auto }}" placeholder="{{ $ph }}"
                                   data-isian="{{ $f }}" aria-required="true" class="wt-input h-11 text-[15px]" :class="galat.{{ $f }} && 'is-invalid'">
                            {{-- Pesan galat di bawah kolom agar tampil utuh --}}
                            <span x-show="galat.{{ $f }}" x-text="galat.{{ $f }}" x-cloak class="mt-1.5 flex text-xs font-medium leading-snug text-status-dirty" role="alert"></span>
                            @if ($f === 'email')<span class="mt-1.5 block text-xs leading-snug text-ink-500" data-bantuan-email>Bukti pemesanan dan nota dikirim ke email ini.</span>@endif
                        </label>
                    @endforeach
                </div>

                {{-- Metode bayar: nomor VA atau QRIS langsung dibuat bersama pesanan --}}
                <fieldset x-show="perluBayar" class="m-0 mt-1 min-w-0 border-0 p-0">
                    <legend class="mb-2 flex w-full items-baseline justify-between gap-3 p-0">
                        <span class="wt-field-label">Metode pembayaran <x-tanda-wajib /></span>
                        <span x-show="galat.metode" x-text="galat.metode" x-cloak class="text-[11px] font-medium text-status-dirty"></span>
                    </legend>
                    {{-- Accordion bersama; pilihan (dan pilihan tersimpan yang masih aktif) masuk ke isi.metode --}}
                    <div class="rounded-lg" :class="galat.metode && 'ring-1 ring-status-dirty'" data-isian="metode" aria-required="true">
                        <x-pilih-metode-bayar id="metode-resto" :kecuali="\App\Services\Keuangan\PembayaranMidtrans::kecualiMakanan()" @metode-dipilih="isi.metode = $event.detail; delete galat.metode" />
                    </div>
                    <p class="mb-0 mt-2 text-xs leading-relaxed text-ink-500">Nomor pembayaran langsung tampil setelah pesanan dibuat.</p>
                    <p class="mb-0 mt-2 text-xs font-medium leading-relaxed text-[#7A520C]" data-catatan-proses>Pesanan diproses dapur setelah pembayaran berhasil.</p>
                    <p class="mb-0 mt-1 text-xs leading-relaxed text-ink-500" data-batas-bayar-resto>Selesaikan pembayaran dalam <span class="font-semibold text-ink-900" x-text="menitBayar">{{ \App\Services\Layanan\JadwalResto::menitBayarSekarang() }}</span> menit setelah pesanan dibuat.</p>
                </fieldset>
            </div>
        </div>

        <div class="flex-none border-t border-cream-300 px-4 pb-[max(16px,env(safe-area-inset-bottom))] pt-3.5 sm:px-6" :inert="lembar">
            {{-- Ringkasan waktu di atas tombol Lanjut/Bayar, ikut berubah setelah waktu dipakai --}}
            <p class="mb-2 mt-0 text-[13px] font-semibold text-ink-900" x-show="waktu === 'nanti' && jam" @unless ($nantiAwal) x-cloak @endunless data-ringkas-jadwal
               x-text="'Disiapkan ' + jadwalTeks">@if ($jamAwal)Disiapkan {{ $jadwalAwal[0]['teks'] }} pukul {{ str_replace(':', '.', $jamAwal) }} WITA @endif</p>
            <div class="mb-3 flex items-baseline justify-between gap-3">
                <span class="text-[12.5px] text-ink-500" x-text="totalItem + ' porsi'"></span>
                <span class="font-display text-[19px] font-extrabold tabular-nums" x-text="rupiah(total)"></span>
            </div>
            <button type="button" x-show="langkah === 1" @click="lanjut()"
                    class="group inline-flex h-12 w-full items-center justify-center gap-2 rounded border-0 bg-clay-500 font-display text-[13px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600">
                Lanjut
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="transition-transform group-hover:translate-x-0.5"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </button>
            {{-- Bayar sekarang wajib masuk (WajibMasukBayar); tagih ke kamar tetap tanpa akun. Keranjang tersimpan di peramban. --}}
            <x-masuk-bayar x-show="langkah === 2 && wajibMasuk" x-cloak :kembali="route('menu', ['lanjut' => 1])" />
            <button type="button" x-show="langkah === 2 && !wajibMasuk" x-cloak @click="bayar()" :disabled="proses"
                    class="h-12 w-full rounded border-0 bg-clay-500 font-display text-[13px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:cursor-wait disabled:opacity-70"
                    x-text="proses ? 'Membuat pesanan…' : (perluBayar ? 'Bayar ' : 'Pesan · ') + rupiah(total)"></button>
        </div>

        {{-- Lembar pilih waktu: muncul dari bawah panel (di HP panel selebar layar, jadi dari bawah layar). Dua roda gulir (Hari, Jam);
             pilihan ditentukan saat guliran berhenti dan disimpan di draf, baru dipakai lewat tombol Pakai; ditutup dengan cara
             lain berarti batal. Kolom Jam hanya slot yang tersedia untuk hari terpilih (JadwalResto::pilihan). --}}
        <div x-show="lembar" x-cloak x-transition.opacity @click="tutupLembar()" class="absolute inset-0 z-20 bg-[rgba(62,42,28,.45)]" data-latar-lembar></div>
        <div x-show="lembar" x-cloak x-ref="lembar" @keydown.tab="kurungTab($event)"
             x-transition:enter="transition duration-250 ease-wt" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
             x-transition:leave="transition duration-200 ease-wt" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
             :style="tarik ? { transform: `translateY(${tarik}px)`, transition: 'none' } : {}"
             role="dialog" aria-modal="true" aria-labelledby="judul-lembar-waktu"
             class="absolute inset-x-0 bottom-0 z-30 flex max-h-[85dvh] flex-col rounded-t-2xl bg-cream-50 shadow-wt-lg" data-lembar-waktu>
            {{-- Pegangan: geser ke bawah untuk menutup --}}
            <div class="flex-none touch-none px-4 pb-2 pt-2 sm:px-6" @touchstart.passive="mulaiTarik($event)" @touchmove.passive="geserTarik($event)" @touchend="akhirTarik()" @touchcancel="akhirTarik()">
                <div class="mx-auto h-1 w-10 rounded-full bg-cream-400" aria-hidden="true"></div>
                <div class="mt-2 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="judul-lembar-waktu" class="m-0 font-display text-[15px] font-extrabold uppercase tracking-[.04em] text-ink-900">Pilih waktu</h2>
                        <p class="mb-0 mt-0.5 text-[12px] text-ink-500" data-jam-buka-lembar>Buka {{ \App\Services\Layanan\JadwalResto::rentangJam() }} WITA</p>
                    </div>
                    <button type="button" @click="tutupLembar()" aria-label="Tutup pilihan waktu"
                            class="flex h-10 w-10 flex-none items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200">
                        <x-tamu.ikon nama="tutup" ukuran="16" />
                    </button>
                </div>
            </div>
            <div class="flex-none px-4 pt-2 sm:px-6">
                <div class="grid grid-cols-[58fr_42fr] pb-1.5 text-center font-display text-[10px] font-bold uppercase tracking-[.16em] text-ink-500" aria-hidden="true">
                    <span>Hari</span><span>Jam</span>
                </div>
                <div class="relative h-[200px]">
                    {{-- Pita pilihan di tengah (di belakang roda) --}}
                    <div class="pointer-events-none absolute inset-x-0 top-[80px] h-10 rounded-xl border-y border-cream-300 bg-cream-200" aria-hidden="true"></div>
                    <div class="relative grid h-full grid-cols-[58fr_42fr] [mask-image:linear-gradient(to_bottom,transparent,#000_32%,#000_68%,transparent)]">
                        @foreach (['hari' => ['Hari', 'data-lembar-tanggal'], 'jam' => ['Jam', 'data-lembar-jam']] as $kolom => [$labelKolom, $atribut])
                            <div x-ref="roda{{ ucfirst($kolom) }}" role="listbox" aria-label="{{ $labelKolom }}" tabindex="0" {{ $atribut }}
                                 :aria-activedescendant="'roda-{{ $kolom }}-' + indeksRoda('{{ $kolom }}')"
                                 @scroll="gulirRoda('{{ $kolom }}')" @scrollend="berhentiRoda('{{ $kolom }}')" @keydown="tombolRoda($event, '{{ $kolom }}')"
                                 @class(['h-full overflow-y-auto overscroll-contain py-[80px] [scroll-snap-type:y_mandatory] [scrollbar-width:none] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-clay-500 [&::-webkit-scrollbar]:hidden',
                                     'border-l border-cream-300' => $kolom === 'jam'])>
                                <template x-for="(baris, i) in barisRoda('{{ $kolom }}')" :key="baris.kunci">
                                    <div role="option" :id="'roda-{{ $kolom }}-' + i" :aria-selected="(i === indeksRoda('{{ $kolom }}')).toString()"
                                         @click="keBaris('{{ $kolom }}', i)" @if ($kolom === 'hari') :data-tanggal="baris.kunci" @else :data-slot="baris.kunci" @endif
                                         class="flex h-10 cursor-pointer select-none items-center justify-center whitespace-nowrap px-1 tabular-nums text-ink-900 [scroll-snap-align:center]"
                                         :style="gayaBaris('{{ $kolom }}', i)" x-text="baris.teks"></div>
                                </template>
                            </div>
                        @endforeach
                    </div>
                </div>
                <p class="mb-0 mt-2 text-center text-[12px] text-ink-500">Hanya jam yang masih tersedia.</p>
            </div>
            <div class="flex-none px-4 pb-[max(16px,env(safe-area-inset-bottom))] pt-3 sm:px-6">
                <button type="button" @click="pakaiLembar()" :disabled="!draf.jam" data-pakai-waktu
                        class="h-12 w-full rounded border-0 bg-clay-500 font-display text-[13px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:opacity-60"
                        x-text="draf.jam && hariDraf ? 'Pakai ' + hariDraf.teks.replace(',', '') + ' · ' + draf.jam.replace(':', '.') : 'Pakai waktu ini'">Pakai waktu ini</button>
            </div>
        </div>
    </aside>
</div>

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        const simpananDari = (kunci) => ({
            baca() { try { return JSON.parse(localStorage.getItem(kunci) || '{}'); } catch { return {}; } },
            tulis(v) { try { localStorage.setItem(kunci, JSON.stringify(v)); } catch { /* mode privat */ } },
        });
        const simpanan = simpananDari('wt.keranjang');
        const simpananCatatan = simpananDari('wt.keranjang.catatan');
        // Metode bayar terakhir dipilih di perangkat ini diingat untuk pesanan berikutnya

        Alpine.data('menuResto', (grup, katalog, cfg) => ({
            grup,
            cari: '',
            // Kolom cari di HP (bilah kategori) terbuka
            cariBuka: false,
            // Elemen yang membuka detail menu (fokus kembali ke sana saat detail ditutup)
            asalFoto: null,
            aktif: grup[0]?.slug ?? null,
            kunciTab: 0,

            // Keranjang disimpan di perangkat ini saja: { idMenu: jumlah }
            keranjang: {},
            // Catatan per menu: { idMenu: teks }; ubahCatatan = id menu yang catatannya sedang diketik
            catatan: {},
            ubahCatatan: null,
            panel: false,
            // Pop-up x-tawaran-akun sedang terbuka (Esc menutup pop-up dulu, bukan panel)
            tawarAkun: false,
            // Penampil foto menu: { id, url, nama, ket, harga, pesan, habis } atau null
            foto: null,
            zoom: false,
            asalZoom: '50% 50%',
            langkah: 1,
            isi: { ...cfg.pemesan, serving_type: cfg.jenisAwal !== 'luar' ? 'room_service' : '', note: '', meja: '', metode: '' },
            cfg,
            // Kapan disiapkan: sekarang atau dijadwalkan; pra-pesan selalu dijadwalkan, begitu juga saat Resto tutup
            waktu: !cfg.sekarangBisa ? 'nanti' : 'sekarang',
            // Pilihan awal: tanggal pertama yang tersedia dan slot pertamanya (server hanya mengirim slot yang tersedia)
            tanggal: cfg.jadwal[0]?.tanggal ?? null,
            jam: cfg.jadwal[0]?.bagian.flatMap((b) => b.slot)[0] ?? null,
            // Jadwal yang berlaku: reservasi terpilih (pra-pesan dibatasi jam check-in dan check-out) atau umum (tamu luar)
            get jadwalAktif() { return this.jenis === 'menginap' && this.res ? this.res.jadwal : cfg.jadwal; },
            // Ganti reservasi atau jenis tamu: pilihan waktu kembali ke slot pertama jadwal yang berlaku; pra-pesan selalu dijadwalkan
            aturJadwal() {
                const j = this.jadwalAktif;
                this.tanggal = j[0]?.tanggal ?? null;
                this.jam = j[0]?.bagian.flatMap((b) => b.slot)[0] ?? null;
                if (this.prapesan || !cfg.sekarangBisa) this.waktu = 'nanti';
            },
            slotDari(t) { return (this.jadwalAktif.find((d) => d.tanggal === t)?.bagian ?? []).flatMap((b) => b.slot); },
            get hariDipilih() { return this.jadwalAktif.find((d) => d.tanggal === this.tanggal) ?? null; },
            // "Rab, 4 Nov pukul 18.30 WITA"
            get jadwalTeks() { return this.hariDipilih && this.jam ? `${this.hariDipilih.teks} pukul ${this.jam.replace(':', '.')} WITA` : ''; },
            // Isi kotak waktu: "Rab, 4 Nov · 18.30"
            // Ringkas tanpa koma: "Kam 31 Des · 19.00" (kotak Jadwalkan, ringkasan langkah 2)
            get waktuRingkas() { return this.hariDipilih && this.jam ? `${this.hariDipilih.teks.replace(',', '')} · ${this.jam.replace(':', '.')}` : ''; },
            // Ringkasan langkah 2: cara terima dan waktu disiapkan
            get ringkasCara() {
                const cara = { room_service: 'Antar ke kamar', take_away: 'Ambil sendiri', dine_in: 'Makan di tempat' }[this.isi.serving_type] ?? 'Cara terima belum dipilih';
                return cara + ' · ' + (this.waktu === 'nanti' && this.waktuRingkas ? this.waktuRingkas : 'sekarang, siap 20–30 menit');
            },
            get kotakWaktu() { return this.hariDipilih && this.jam ? `${this.hariDipilih.teks} · ${this.jam.replace(':', '.')}` : (this.jadwalAktif.length ? 'Pilih waktu' : 'Belum ada jadwal yang bisa dipilih'); },
            pilihWaktu(w) { if (w === 'sekarang' && (!cfg.sekarangBisa || this.prapesan)) return; this.waktu = w; delete this.galat.jadwal; },
            // Lama waktu bayar (sama dengan JadwalResto::batasBayar): pesan sekarang 15 menit; pesan nanti yang lebih awal
            // antara 60 menit dan (jam siap - 30 menit), paling sedikit 15 menit. Jam server dipakai lewat selisihJam.
            selisihJam: cfg.bayar.kini - Date.now(),
            get menitBayar() {
                const b = this.cfg.bayar;
                if (this.waktu !== 'nanti' || !this.tanggal || !this.jam) return b.sekarang;
                const siap = new Date(`${this.tanggal}T${this.jam}:00${b.zona}`).getTime();
                const sisa = Math.floor((siap - (Date.now() + this.selisihJam)) / 60000) - b.siapkan;
                return Math.max(b.sekarang, Math.min(b.nanti, sisa));
            },

            // Lembar pilih waktu: perubahan di draf, baru dipakai lewat "Pakai waktu ini"
            lembar: false,
            draf: { tanggal: null, jam: null },
            get hariDraf() { return this.jadwalAktif.find((d) => d.tanggal === this.draf.tanggal) ?? null; },
            tarik: 0,
            yTarik: null,
            bukaLembar() {
                if (!this.jadwalAktif.length) return;
                this.draf = { tanggal: this.tanggal, jam: this.jam };
                this.lembar = true;
                this.$nextTick(() => {
                    this.aturRoda('hari');
                    this.aturRoda('jam');
                    this.$refs.rodaHari?.focus({ preventScroll: true });
                });
            },
            tutupLembar() {
                if (!this.lembar) return;
                this.lembar = false;
                this.tarik = 0;
                this.yTarik = null;
                this.$nextTick(() => this.$refs.kotakWaktu?.focus());
            },
            pakaiLembar() {
                if (!this.draf.jam) return;
                this.tanggal = this.draf.tanggal;
                this.jam = this.draf.jam;
                delete this.galat.jadwal;
                this.tutupLembar();
            },
            // Ganti tanggal: jam yang tidak tersedia di tanggal baru diganti slot yang paling dekat dengan jam sebelumnya
            drafTanggal(t) {
                const slot = this.slotDari(t);
                const menit = (s) => { const [h, m] = s.split(':'); return h * 60 + +m; };
                let jam = slot.includes(this.draf.jam) ? this.draf.jam : (slot[0] ?? null);
                if (jam && this.draf.jam && jam !== this.draf.jam) {
                    const acuan = menit(this.draf.jam);
                    jam = slot.reduce((a, s) => (Math.abs(menit(s) - acuan) < Math.abs(menit(a) - acuan) ? s : a), slot[0]);
                }
                this.draf = { tanggal: t, jam };
            },

            // Roda gulir (Hari, Jam): baris 40 px, padding 80 px; posisi gulir (dalam baris) untuk ukuran dan pudar tiap baris
            posRoda: { hari: 0, jam: 0 },
            jedaRoda: {},
            barisRoda(k) {
                if (k === 'hari') return this.jadwalAktif.map((d) => ({ kunci: d.tanggal, teks: ['Hari ini', 'Besok'].includes(d.label) ? d.label : d.teks.replace(',', '') }));
                return this.slotDari(this.draf.tanggal).map((s) => ({ kunci: s, teks: s.replace(':', '.') }));
            },
            indeksRoda(k) {
                return k === 'hari' ? this.jadwalAktif.findIndex((d) => d.tanggal === this.draf.tanggal) : this.slotDari(this.draf.tanggal).indexOf(this.draf.jam);
            },
            elRoda(k) { return k === 'hari' ? this.$refs.rodaHari : this.$refs.rodaJam; },
            // Baris terpilih 17 px tebal; makin jauh dari tengah makin kecil dan pudar
            gayaBaris(k, i) {
                const d = Math.min(3, Math.abs(i - this.posRoda[k]));
                return `font-size:${(17 - d * 1.5).toFixed(2)}px;opacity:${(1 - d * 0.26).toFixed(2)};font-weight:${d < 0.5 ? 700 : 500}`;
            },
            // Pasang posisi gulir sesuai draf (tanpa animasi)
            aturRoda(k) {
                const el = this.elRoda(k);
                if (!el) return;
                el.scrollTop = Math.max(0, this.indeksRoda(k)) * 40;
                this.posRoda[k] = el.scrollTop / 40;
            },
            gulirRoda(k) {
                const el = this.elRoda(k);
                this.posRoda[k] = el.scrollTop / 40;
                // Cadangan bila peramban belum mengenal event scrollend
                clearTimeout(this.jedaRoda[k]);
                this.jedaRoda[k] = setTimeout(() => this.berhentiRoda(k), 160);
            },
            // Guliran berhenti: baris di tengah menjadi pilihan draf
            berhentiRoda(k) {
                clearTimeout(this.jedaRoda[k]);
                const el = this.elRoda(k);
                const baris = this.barisRoda(k);
                if (!el || !baris.length) return;
                const i = Math.min(baris.length - 1, Math.max(0, Math.round(el.scrollTop / 40)));
                if (k === 'hari') {
                    if (baris[i].kunci === this.draf.tanggal) return;
                    this.drafTanggal(baris[i].kunci);
                    this.$nextTick(() => this.aturRoda('jam'));
                } else if (baris[i].kunci !== this.draf.jam) {
                    this.draf = { ...this.draf, jam: baris[i].kunci };
                }
            },
            // Klik sebuah baris: gulir ke tengah (pilihan ditentukan saat berhenti)
            keBaris(k, i) {
                this.elRoda(k)?.scrollTo({ top: i * 40, behavior: 'smooth' });
            },
            // Panah atas/bawah menggeser pilihan satu baris, Page Up/Down lima baris, Home/End ke ujung
            tombolRoda(e, k) {
                const geser = { ArrowDown: 1, ArrowUp: -1, PageDown: 5, PageUp: -5, Home: -Infinity, End: Infinity }[e.key];
                if (geser === undefined) return;
                e.preventDefault();
                const n = this.barisRoda(k).length;
                if (!n) return;
                this.keBaris(k, Math.min(n - 1, Math.max(0, Math.round(this.posRoda[k]) + geser)));
            },
            // Tab tetap di dalam lembar selama terbuka
            kurungTab(e) {
                const fokus = [...this.$refs.lembar.querySelectorAll('button:not([disabled]), [tabindex="0"]')].filter((b) => b.tabIndex >= 0 && b.offsetParent);
                const [awal, akhir] = [fokus[0], fokus[fokus.length - 1]];
                if (e.shiftKey && document.activeElement === awal) { e.preventDefault(); akhir?.focus(); }
                else if (!e.shiftKey && document.activeElement === akhir) { e.preventDefault(); awal?.focus(); }
            },
            // Geser pegangan ke bawah lebih dari 80 px untuk menutup (batal)
            mulaiTarik(e) { this.yTarik = e.touches[0].clientY; },
            geserTarik(e) { if (this.yTarik !== null) this.tarik = Math.max(0, e.touches[0].clientY - this.yTarik); },
            akhirTarik() {
                if (this.tarik > 80) return this.tutupLembar();
                this.tarik = 0;
                this.yTarik = null;
            },
            galat: {},
            proses: false,

            // Tamu menginap: reservasi aktif dari token/tautan (session) atau akun; ringkasan, kamar, dan jadwal dari server
            jenis: cfg.jenisAwal,
            reservasiList: cfg.reservasi,
            reservasiKode: cfg.reservasiAwal,
            kamarId: null,
            tagih: 'kamar',
            tokenIsian: '',
            tokenGalat: null,
            hpIsian: '',
            hpGalat: null,
            hpProses: false,
            cekProses: false,
            get res() { return this.reservasiList.find((r) => r.kode === this.reservasiKode) ?? null; },
            get prapesan() { return this.jenis === 'menginap' && this.res?.tahap === 'prapesan'; },
            get kamarList() { return this.res?.kamar ?? []; },
            // Ringkasan dari token atau tautan (bukan hanya akun) bisa diganti
            get dariSesi() { return !!this.res?.sesi; },
            get kamarDipilih() { return this.kamarList.find((k) => k.id === this.kamarId) ?? null; },
            get perluBayar() { return this.jenis === 'luar' || this.tagih === 'sekarang'; },
            // Belum masuk (atau sesi masuk habis, jawaban 401) dan pesanan dibayar sekarang
            perluMasuk: !!cfg.tamu,
            get wajibMasuk() { return this.perluMasuk && this.perluBayar; },
            pilihJenis(j) {
                this.jenis = j;
                delete this.galat.kamar;
                if (j === 'menginap' && !this.isi.serving_type) this.isi.serving_type = 'room_service';
                if (j === 'luar' && this.isi.serving_type === 'room_service') this.isi.serving_type = '';
                this.aturJadwal();
            },
            pilihReservasi(kode) {
                this.reservasiKode = kode;
                this.kamarId = this.kamarList.length === 1 ? this.kamarList[0].id : null;
                delete this.galat.kamar;
                this.aturJadwal();
            },
            async kirimJson(url, body) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    },
                    body: JSON.stringify(body),
                });
                return [res, await res.json().catch(() => ({}))];
            },
            async cekToken() {
                if (this.cekProses) return;
                if (!this.tokenIsian.trim()) { this.tokenGalat = 'Isi token reservasi.'; return; }
                this.cekProses = true;
                try {
                    const [res, data] = await this.kirimJson(cfg.urlToken, { token: this.tokenIsian });
                    if (res.ok) {
                        this.reservasiList = data.reservasi;
                        this.tokenIsian = '';
                        this.pilihReservasi(data.kode);
                    } else if (res.status === 419) {
                        this.tokenGalat = 'Sesi Anda sudah berakhir. Muat ulang halaman, lalu coba lagi.';
                    } else {
                        this.tokenGalat = data.pesan || 'Token tidak cocok.';
                    }
                } catch {
                    this.tokenGalat = 'Tidak dapat terhubung ke server. Periksa koneksi internet Anda.';
                }
                this.cekProses = false;
            },
            // Konfirmasi nomor WhatsApp pemesan (sekali per reservasi per sesi)
            async verifikasiHp() {
                if (this.hpProses || !this.res) return;
                if (!this.hpIsian.trim()) { this.hpGalat = 'Isi nomor WhatsApp pemesan.'; return; }
                this.hpProses = true;
                try {
                    const [res, data] = await this.kirimJson(cfg.urlVerifikasiHp, { kode: this.res.kode, hp: this.hpIsian });
                    if (res.ok) {
                        this.reservasiList = data.reservasi;
                        this.hpIsian = '';
                        this.pilihReservasi(data.kode);
                    } else if (res.status === 419) {
                        this.hpGalat = 'Sesi Anda sudah berakhir. Muat ulang halaman, lalu coba lagi.';
                    } else {
                        this.hpGalat = data.pesan || 'Nomor tidak cocok dengan data reservasi.';
                    }
                } catch {
                    this.hpGalat = 'Tidak dapat terhubung ke server. Periksa koneksi internet Anda.';
                }
                this.hpProses = false;
            },
            // Ganti reservasi dari pita: lupakan reservasi di session, lalu muat ulang tanpa ?reservasi&t (keranjang di peramban tetap)
            async lepasReservasi() {
                try { await this.kirimJson(cfg.urlLupakanToken, {}); } catch { /* tetap dimuat ulang */ }
                window.location.replace(window.location.pathname);
            },
            // Ganti token: lupakan reservasi di session; reservasi milik akun yang masuk tetap tersedia
            async gantiToken() {
                try {
                    const [res, data] = await this.kirimJson(cfg.urlLupakanToken, {});
                    if (res.ok) this.reservasiList = data.reservasi;
                } catch { this.reservasiList = []; }
                this.pilihReservasi(this.reservasiList.length === 1 ? this.reservasiList[0].kode : null);
            },

            jumlah(id) { return this.keranjang[id] || 0; },
            tambah(id) {
                if (!katalog[id]) return;
                const n = this.jumlah(id);
                if (n >= 20) return Alpine.store('toasts').tampil('Maksimal 20 porsi per menu', '#E8AC45');
                this.keranjang = { ...this.keranjang, [id]: n + 1 };
            },
            kurang(id) {
                const k = { ...this.keranjang };
                if (k[id] > 1) {
                    k[id]--;
                } else {
                    delete k[id];
                    this.hapusCatatan(id);
                }
                this.keranjang = k;
                if (!Object.keys(k).length) this.tutupPanel();
            },
            get daftar() {
                return Object.entries(this.keranjang).filter(([id]) => katalog[id])
                    .map(([id, qty]) => ({ id: +id, nama: katalog[id].nama, harga: katalog[id].harga, qty, subtotal: katalog[id].harga * qty,
                        note: (this.catatan[id] || '').trim() }));
            },
            bukaCatatan(id) { this.simpanCatatan(); this.ubahCatatan = id; },
            simpanCatatan() {
                if (this.ubahCatatan === null) return;
                const id = this.ubahCatatan;
                const teks = (this.catatan[id] || '').trim().slice(0, 150);
                if (teks) this.catatan = { ...this.catatan, [id]: teks }; else this.hapusCatatan(id);
                this.ubahCatatan = null;
            },
            hapusCatatan(id) {
                const c = { ...this.catatan };
                delete c[id];
                this.catatan = c;
                if (this.ubahCatatan === +id) this.ubahCatatan = null;
            },
            get totalItem() { return this.daftar.reduce((a, b) => a + b.qty, 0); },
            get total() { return this.daftar.reduce((a, b) => a + b.subtotal, 0); },
            rupiah(n) { return 'Rp' + n.toLocaleString('id-ID'); },

            lihatFoto(data) {
                this.zoom = false;
                // Fokus kembali ke tombol pembuka (foto atau nama menu) saat detail ditutup
                this.asalFoto ??= document.activeElement;
                this.foto = data;
                this.$nextTick(() => (window.innerWidth < 640 ? this.$refs.tutupFotoHp : this.$refs.tutupFoto)?.focus());
            },
            tutupFoto() {
                const asal = this.asalFoto;
                this.foto = null; this.zoom = false; this.asalFoto = null;
                if (asal?.isConnected) this.$nextTick(() => asal.focus({ preventScroll: true }));
            },
            // Ketuk di mana saja pada kartu menu membuka detail, kecuali tombol/tautan/isian di dalamnya (Tambah, +, jumlah)
            // dan teks yang sedang diblok; fokus kembali ke nama menu (tombol) di kartu itu
            bukaKartu(e, data) {
                if (e.target.closest('button, a, input, select, textarea, label') || String(window.getSelection()).trim()) return;
                this.asalFoto = e.currentTarget.querySelector('[data-buka-detail], [data-lihat-foto]');
                this.lihatFoto(data);
            },
            // Titik yang diketuk menjadi pusat pembesaran; saat diperbesar, gerakan tetikus menggeser foto
            geserFoto(e) {
                // offsetX/Y memakai ukuran asli foto (sebelum diperbesar), jadi titiknya tetap tepat saat foto sudah membesar
                const el = e.currentTarget;
                const x = Math.min(100, Math.max(0, (e.offsetX / el.offsetWidth) * 100));
                const y = Math.min(100, Math.max(0, (e.offsetY / el.offsetHeight) * 100));
                this.asalZoom = `${x}% ${y}%`;
            },
            ketukFoto(e) {
                if (!this.zoom) this.geserFoto(e);
                this.zoom = !this.zoom;
            },
            bukaPanel() { this.langkah = 1; this.lembar = false; this.panel = true; },
            tutupPanel() { if (!this.proses) { this.simpanCatatan(); this.lembar = false; this.panel = false; } },
            lanjut() {
                this.simpanCatatan();
                if (this.jenis === 'menginap' && this.res?.perluHp) {
                    this.galat = { ...this.galat, kamar: 'Konfirmasi nomor WhatsApp pemesan dulu.' };
                    this.$nextTick(() => this.$refs.panel.querySelector('[data-verifikasi-hp] input')?.focus());
                    return;
                }
                if (this.jenis === 'menginap' && !this.kamarDipilih) {
                    // Tamu menginap tanpa reservasi: tawarkan masuk supaya reservasinya tampil sendiri
                    if (cfg.tamu && !this.reservasiList.length) return this.$dispatch('tawar-akun', { varian: 'kamar' });
                    this.galat = { ...this.galat, kamar: !this.reservasiList.length ? 'Masukkan token reservasi dulu.' : (!this.res ? 'Pilih reservasi Anda.' : 'Pilih kamar Anda.') };
                    return;
                }
                if (!this.isi.serving_type) {
                    this.galat = { ...this.galat, serving_type: 'Pilih salah satu.' };
                    return;
                }
                if (this.waktu === 'nanti' && !this.jam) {
                    this.galat = { ...this.galat, jadwal: 'Pilih jam pesanan disiapkan.' };
                    this.$nextTick(() => this.$refs.panel.querySelector('[data-isian="jadwal"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                    return;
                }
                // Tamu menginap yang sudah memakai token atau tautan: tidak perlu masuk akun
                if (this.jenis === 'menginap' && this.res) return this.keLangkah2();
                // Tamu belum masuk: tawarkan masuk/daftar; pilihan tanpa akun diingat x-tawaran-akun selama sesi peramban
                if (cfg.tamu) return this.$dispatch('tawar-akun', { varian: this.jenis === 'luar' ? 'luar' : 'menginap' });
                this.keLangkah2();
            },
            lanjutTanpaAkun(varian) {
                if (varian === 'kamar') {
                    // Tetap tanpa akun: arahkan ke keterangan tautan reservasi
                    this.galat = { ...this.galat, kamar: 'Masukkan token reservasi dulu.' };
                    this.$nextTick(() => this.$refs.panel.querySelector('[data-isian="kamar"]')?.scrollIntoView({ behavior: 'smooth', block: 'center' }));
                    return;
                }
                this.keLangkah2();
            },
            keLangkah2() {
                this.langkah = 2;
                this.$nextTick(() => this.$refs.panel.querySelector(`[data-isian="${this.isi.name ? 'phone' : 'name'}"]`)?.focus());
            },

            async bayar() {
                if (this.proses || this.wajibMasuk) return;
                const g = {};
                if (this.jenis === 'luar') {
                    const nama = this.isi.name.trim();
                    if (!nama) g.name = 'Wajib diisi.'; else if (nama.length < 3) g.name = 'Minimal 3 huruf.';
                    if (!this.isi.phone.trim()) g.phone = 'Wajib diisi.';
                    if (!(this.isi.email || '').trim()) g.email = 'Wajib diisi.';
                }
                if (this.perluBayar && !this.isi.metode) g.metode = 'Pilih metode pembayaran.';
                this.galat = g;
                if (Object.keys(g).length) {
                    this.$refs.panel.querySelector(`[data-isian="${Object.keys(g)[0]}"]`)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    return;
                }
                if (this.perluBayar && !cfg.bayarOnline) return Alpine.store('toasts').tampil('Pembayaran online belum tersedia. Silakan pesan langsung di restoran.', '#E8AC45');

                const gagal = (teks) => Alpine.store('toasts').tampil(teks, '#D4514A');
                this.proses = true;
                try {
                    const res = await fetch(cfg.urlPesan, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        },
                        body: JSON.stringify({
                            ...(this.jenis === 'luar' ? this.isi : {
                                serving_type: this.isi.serving_type, note: this.isi.note, meja: this.isi.serving_type === 'dine_in' ? this.isi.meja : null, metode: this.tagih === 'sekarang' ? this.isi.metode : null,
                                reservation_room_id: this.kamarId, tagih: this.tagih,
                            }),
                            jadwal: this.waktu === 'nanti' && this.jam ? `${this.tanggal} ${this.jam}` : null,
                            items: this.daftar.map((b) => ({ id: b.id, qty: b.qty, note: b.note || null })),
                            // Token sekali pakai: kiriman ganda diarahkan ke pesanan yang sama
                            _sekali: cfg.tokenSekali,
                            _mulai: cfg.mulai,
                        }),
                    });
                    const data = await res.json().catch(() => ({}));

                    if (res.ok || data.status_url) {
                        // Pesanan sudah tersimpan di server; keranjang dikosongkan saat pindah ke halaman status
                        const keStatus = () => {
                            this.keranjang = {}; this.catatan = {};
                            simpanan.tulis({}); simpananCatatan.tulis({});
                            window.location.href = data.status_url;
                        };
                        // Halaman pesanan langsung menampilkan nomor VA atau QRIS untuk metode yang dipilih
                        if (data.pesan) gagal(data.pesan);
                        setTimeout(keStatus, data.pesan ? 1200 : 0);
                        return;
                    }
                    if (res.status === 422 && data.errors) {
                        const pesan = {};
                        for (const [k, v] of Object.entries(data.errors)) pesan[k.split('.')[0]] ??= v[0];
                        if (pesan.items) gagal(pesan.items);
                        // Penangkal bot atau batas percobaan: pesan di toast, isian tetap
                        if (pesan.aksi) gagal(pesan.aksi);
                        if (pesan.serving_type || pesan.kamar || pesan.jadwal) this.langkah = 1;
                        if (pesan.jadwal) this.waktu = 'nanti';
                        if (pesan.kamar) gagal(pesan.kamar);
                        this.galat = pesan;
                    } else if (res.status === 422 && data.hapus) {
                        const k = { ...this.keranjang };
                        data.hapus.forEach((id) => { delete k[id]; this.hapusCatatan(id); });
                        this.keranjang = k;
                        this.langkah = 1;
                        gagal(data.pesan);
                    } else if (res.status === 401) {
                        this.perluMasuk = true;
                        gagal(data.pesan || 'Masuk atau daftar dulu untuk membayar.');
                    } else if (res.status === 419) {
                        gagal('Halaman sudah terlalu lama dibuka. Muat ulang halaman lalu coba lagi.');
                    } else if (res.status === 429) {
                        gagal(data.pesan || 'Terlalu banyak percobaan. Tunggu sebentar, lalu coba lagi.');
                    } else {
                        gagal(data.pesan || 'Terjadi kesalahan. Silakan coba lagi.');
                    }
                } catch {
                    gagal('Tidak dapat terhubung ke server. Periksa koneksi internet Anda, lalu coba lagi.');
                }
                this.proses = false;
            },

            get kata() { return this.cari.trim().toLowerCase(); },
            cocok(nama) { return !this.kata || nama.includes(this.kata); },
            // Saat mencari, bagian rekomendasi chef disembunyikan: menunya sudah ikut di kelompok aslinya (tidak dihitung dua kali)
            jumlahCocok(g) { return g.chef && this.kata ? 0 : g.menu.filter((n) => this.cocok(n)).length; },
            get grupTampil() { return this.grup.filter((g) => this.jumlahCocok(g) > 0); },
            get totalCocok() { return this.grup.reduce((a, g) => a + this.jumlahCocok(g), 0); },

            init() {
                // Reservasi awal (tautan, token di session, atau satu-satunya milik akun): kamar dan jadwalnya
                this.pilihReservasi(this.reservasiKode);
                // Muat keranjang tersimpan; menu yang sudah tidak tersedia dibuang
                this.keranjang = Object.fromEntries(Object.entries(simpanan.baca())
                    .filter(([id, qty]) => katalog[id] && Number.isInteger(qty) && qty > 0).map(([id, qty]) => [id, Math.min(qty, 20)]));
                this.$watch('keranjang', (v) => simpanan.tulis(v));
                // Catatan hanya dipertahankan untuk menu yang masih ada di keranjang
                this.catatan = Object.fromEntries(Object.entries(simpananCatatan.baca())
                    .filter(([id, teks]) => this.keranjang[id] && typeof teks === 'string' && teks.trim()).map(([id, teks]) => [id, teks.trim().slice(0, 150)]));
                this.$watch('catatan', (v) => simpananCatatan.tulis(v));

                // Kembali dari masuk/daftar di tengah memesan: buka lagi panel pesanan, lalu rapikan alamat
                const alamat = new URL(location.href);
                if (alamat.searchParams.has('lanjut')) {
                    alamat.searchParams.delete('lanjut');
                    history.replaceState(null, '', alamat);
                    if (Object.keys(this.keranjang).length) this.$nextTick(() => this.bukaPanel());
                }

                // Kategori aktif = kelompok terakhir yang judulnya sudah melewati bagian atas layar
                // (di bawah navbar, dan di bawah bilah tab pada layar kecil)
                let menunggu = false;
                const perbarui = () => {
                    menunggu = false;
                    if (Date.now() < this.kunciTab) return; // sedang bergulir karena klik kategori
                    const batas = window.innerWidth >= 1280 ? 180 : 220;
                    let slug = null;
                    document.querySelectorAll('[data-grup]').forEach((el) => {
                        if (el.offsetParent !== null && el.getBoundingClientRect().top <= batas) slug = el.dataset.grup;
                    });
                    slug ??= [...document.querySelectorAll('[data-grup]')].find((el) => el.offsetParent !== null)?.dataset.grup;
                    if (slug && slug !== this.aktif) this.tandai(slug);
                };
                window.addEventListener('scroll', () => { if (!menunggu) { menunggu = true; requestAnimationFrame(perbarui); } }, { passive: true });
                // Tunggu satu frame agar semua x-show selesai diterapkan sebelum posisi diukur
                this.$watch('cari', () => requestAnimationFrame(() => {
                    const bilah = this.$refs.tab.closest('.sticky').getBoundingClientRect().bottom;
                    const atas = this.$refs.daftarMenu.getBoundingClientRect().top;
                    if (atas < bilah) window.scrollTo({ top: window.scrollY + atas - bilah, behavior: 'instant' });
                    perbarui();
                }));
                this.$nextTick(perbarui);
            },
            // Kolom cari HP: fokus ke isian saat dibuka; saat ditutup pil tampil lagi, digeser ke pil aktif, fokus ke tombol cari
            bukaCari() {
                this.cariBuka = true;
                this.$nextTick(() => this.$refs.cariHp.focus());
            },
            tutupCari() {
                this.cari = '';
                this.cariBuka = false;
                this.$nextTick(() => {
                    const nav = this.$refs.tab, tab = nav.querySelector(`[data-tab="${this.aktif}"]`);
                    if (tab && nav.scrollWidth > nav.clientWidth) {
                        const n = nav.getBoundingClientRect(), r = tab.getBoundingClientRect();
                        nav.scrollTo({ left: nav.scrollLeft + (r.left - n.left) - (n.width - r.width) / 2, behavior: 'instant' });
                    }
                    this.$refs.tombolCari.focus({ preventScroll: true });
                });
            },
            tandai(slug) {
                this.aktif = slug;
                // Tab aktif digeser ke tengah bilah (bilah ber-snap, jadi bukan scrollIntoView nearest yang bisa ditarik kembali)
                const nav = this.$refs.tab, tab = nav.querySelector(`[data-tab="${slug}"]`);
                if (tab && nav.scrollWidth > nav.clientWidth) {
                    const n = nav.getBoundingClientRect(), r = tab.getBoundingClientRect();
                    nav.scrollTo({ left: nav.scrollLeft + (r.left - n.left) - (n.width - r.width) / 2, behavior: 'smooth' });
                }
            },
            lompat(slug) {
                this.tandai(slug);
                this.kunciTab = Date.now() + 900;
                const el = document.getElementById('grup-' + slug);
                if (!el) return;
                // Di bawah lg: kepala bagian tepat di bawah bilah kategori (tinggi header + bilah dihitung langsung),
                // supaya menu kategori sebelumnya tidak ikut terlihat. lg ke atas tetap memakai scroll-mt.
                if (window.matchMedia('(max-width: 1023.98px)').matches) {
                    const bilah = this.$refs.tab.closest('.sticky');
                    const jarak = parseFloat(getComputedStyle(bilah).top) + bilah.offsetHeight;
                    window.scrollTo({ top: el.getBoundingClientRect().top + window.scrollY - jarak, behavior: 'smooth' });
                } else {
                    el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            },
        }));
    });
</script>
@endpush
</x-layouts.guest>
