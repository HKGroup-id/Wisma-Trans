@php
    use App\Models\RoomType;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $q = $queryCari ? '?'.http_build_query($queryCari) : '';
    $keTanggal = "document.getElementById('pesan').scrollIntoView({ behavior: 'smooth', block: 'start' })";
    $kePilihKasur = "document.getElementById('pilih-kasur').scrollIntoView({ behavior: 'smooth', block: 'start' })";
    // Buka kalender di kotak pesan. Di HP kotak itu tersembunyi sampai cariTerbuka (dibuka lewat bilah tanggal atau kartu kasur).
    $bukaTanggal = "cariTerbuka = true; \$nextTick(() => { document.getElementById('pesan').scrollIntoView({ behavior: 'smooth', block: 'start' }); setTimeout(() => bukaKalender('masuk'), 350) })";
    // HP: gulir ke Pilih jenis kasur, tanpa animasi bila pengguna memilih gerak dikurangi
    $keKasurHp = "document.getElementById('pilih-kasur').scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' })";
    // HP: label kecil di atas judul bagian dan judul bagian
    $labelHp = 'max-md:font-display max-md:text-[10px] max-md:font-bold max-md:uppercase max-md:tracking-[.24em] max-sm:text-[10.5px] max-md:text-clay-600';
    $judulHp = 'mb-0 mt-1.5 font-display text-xl font-extrabold leading-tight text-ink-900 md:hidden';
    // HP: teks bilah tanggal dari server (Alpine memperbaruinya)
    $hpBaris1 = $hpBaris2 = null;
    if ($cari->aktif()) {
        [$m, $kl] = [$cari->masuk, $cari->keluar];
        $hpBaris1 = ($m->isSameMonth($kl) ? $m->day.'–'.$kl->translatedFormat('j M') : $m->translatedFormat('j M').' – '.$kl->translatedFormat('j M')).' · '.$cari->malam().' malam';
        $hpDewasa = collect($susunanTamu)->sum('dewasa');
        $hpAnak = collect($susunanTamu)->sum('anak');
        $hpBaris2 = $m->translatedFormat('D').'–'.$kl->translatedFormat('D').' · '.$hpDewasa.' dewasa'.($hpAnak ? ' · '.$hpAnak.' anak' : '').' · '.count($susunanTamu).' kamar';
    }
    $adaPilihan = $ringkasan['jumlah'] > 0;
    $kodeTipe = Str::upper($tipe->code);
    $penuh = $sisaTipe === 0;
    $fotoTipe = $tipe->photoUrls();
    $adaFoto = $fotoTipe !== [];
    $dendaTelat = $rp(\App\Models\Setting::get('late_checkout_fee', 250000));
    $waTanya = 'https://wa.me/'.$wisma['whatsapp'].'?text='.rawurlencode('Halo Wisma Trans, saya ingin bertanya tentang '.$tipe->name.($cari->aktif() ? ' untuk '.$cari->rentang() : '').'.');
    $jumlahKasur = count($tipe->kasur ?? []);
    // Rentang luas kamar aktif tipe ini (rooms.area_m2); tidak tampil bila belum ada data
    $luasTipe = $tipe->luasTeks();
    // Kotak info di bawah judul (satu-satunya tempat ringkasan tipe; strip fakta lama dihapus)
    $info = [
        ['orang', 'Kapasitas', RoomType::totalBatas($tipe->kapasitas).' orang'],
        ['kasur', 'Pilihan kasur', $jumlahKasur > 1 ? $jumlahKasur.' jenis' : ($tipe->kasur[0] ?? '-')],
        ...($luasTipe ? [['luas', 'Luas', $luasTipe]] : []),
        ['sarapan', 'Sarapan', $tipe->sarapan().' orang'],
    ];
    $paragraf = $tipe->paragrafDeskripsi();
    // Pembuka di bawah judul: seluruh paragraf deskripsi berurutan (ringkasan, kasur, layanan, lokasi);
    // bagian Fasilitas kamar hanya ubin fasilitas, jadi tidak ada teks yang diulang
    $pembuka = $paragraf;
    $susunanCari = $teksTamuTerkecil;
    $layanan = [
        ['makanan', 'Restoran, bisa diantar ke kamar', route('menu'), 'Lihat menu'],
        ['laundry', 'Laundry kiloan, diambil dari kamar', route('laundry.pesan'), 'Pesan'],
        ['aula', 'Sewa aula untuk rapat dan acara', route('aula.ajukan'), 'Ajukan'],
    ];
    $ketentuanTamu = [
        ['jam', 'Check-in '.$ketentuan['checkIn'].' · Check-out '.$ketentuan['checkOut'], 'Terlambat keluar dikenai biaya '.$dendaTelat.'.'],
        ['dompet', 'Uang muka '.$ketentuan['dpPersen'].'%', 'Bayar online (QRIS atau virtual account) paling lambat '.$ketentuan['dpJam'].' jam setelah memesan. Sisanya dibayar saat check-out.'],
        ['kalender', 'Ubah tanggal atau batal', \App\Services\Reservasi\ReservasiService::teksAturanUmum()],
        ['kasur', 'Kasur dijamin sesuai', 'Jenis kasur yang Anda pilih dijamin. Nomor kamar diberikan saat check-in.'],
    ];
    // Ringkasan pilihan di kotak pesan: dikelompokkan per tipe dan jenis kasur
    $barisPilihan = collect($ringkasan['kamar'])->groupBy('judul')->map(fn ($g, $judul) => ['judul' => $judul, 'jumlah' => $g->count(), 'harga' => $g->sum('harga')])->values();
    $uangMuka = app(\App\Services\Reservasi\ReservasiService::class)->uangMuka((float) $ringkasan['total']);
    $judul = 'm-0 font-display text-[20px] font-extrabold text-ink-900 sm:text-[22px]';
    $kotakIkon = 'flex h-10 w-10 flex-none items-center justify-center rounded-lg bg-cream-200 text-clay-600';
@endphp

<div class="animate-wt-masuk"
     x-data="cariKamar(@js(['hariIni' => today()->toDateString(), 'masuk' => $cari->masuk?->toDateString(), 'keluar' => $cari->keluar?->toDateString(), 'kamar' => $susunanTamu, 'batasTamu' => $batasTamu]))"
     @resize.window.debounce.150ms="lebar = window.innerWidth">

    <div class="wt-container pt-5 sm:pt-6 max-md:hidden">
        <nav class="flex items-center gap-1.5 text-[13px] text-ink-500" aria-label="Lokasi halaman">
            <a href="{{ route('kamar', $queryCari) }}" class="text-ink-500 pointer-coarse:-mx-1 pointer-coarse:px-1 pointer-coarse:py-3 hover:text-clay-600">Kamar</a>
            <x-tamu.ikon nama="kanan" ukuran="14" />
            <span class="truncate text-ink-900" aria-current="page">{{ $tipe->name }}</span>
        </nav>
    </div>

    {{-- 1. Galeri, tepat di bawah breadcrumb. Tanpa foto tipe: foto bangunan dengan keterangan yang jujur. --}}
    <div class="wt-container mt-4 max-md:relative max-md:mt-0" data-bagian="galeri">
        {{-- HP: tombol kembali mengambang di atas foto (remah disembunyikan) --}}
        <a href="{{ route('kamar', $queryCari) }}" aria-label="Kembali"
           class="absolute left-4 top-3 z-20 flex h-[42px] w-[42px] items-center justify-center rounded-full bg-cream-50/92 text-ink-900 shadow-[0_6px_16px_rgba(30,20,14,.25)] hover:text-ink-900 md:hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300">
            <x-tamu.ikon nama="kiri" ukuran="20" />
        </a>
        @if ($adaFoto)
            <x-tamu.galeri-detail :tipe="$tipe" />
        @else
            <div class="-mx-4 grid gap-2.5 sm:mx-0 sm:h-[340px] sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] sm:grid-rows-2 sm:overflow-hidden sm:rounded-2xl lg:h-[460px]">
                <figure class="relative m-0 aspect-[4/3] overflow-hidden bg-brown-800 sm:row-span-2 sm:aspect-auto">
                    <img src="{{ asset('ds/img/bangunan_depan.jpg') }}" alt="Bangunan Wisma Trans tampak depan" class="h-full w-full object-cover">
                    <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(180deg,transparent_45%,rgba(40,27,18,.78))]"></div>
                    <figcaption class="absolute inset-x-0 bottom-0 flex flex-wrap items-end justify-between gap-3 p-4 sm:p-6 max-md:pb-11">
                        <span class="font-display text-[11px] font-semibold uppercase tracking-[.24em] text-sand-300">Wisma Trans Malili</span>
                        <span class="rounded-full bg-[rgba(40,27,18,.6)] px-3 py-1 text-[11px] font-semibold text-cream-50 backdrop-blur-sm">Foto kamar segera kami tambahkan</span>
                    </figcaption>
                </figure>
                <figure class="relative m-0 hidden overflow-hidden bg-brown-800 sm:block">
                    <img src="{{ asset('ds/img/bangunan_samping.jpg') }}" alt="Bangunan Wisma Trans tampak samping" loading="lazy" class="h-full w-full object-cover">
                </figure>
                <div class="relative hidden flex-col justify-between overflow-hidden bg-brown-900 p-5 text-cream-50 sm:flex lg:p-6">
                    <span class="flex h-11 w-11 items-center justify-center rounded-full border border-[rgba(228,185,143,.45)] text-sand-300"><x-tamu.ikon nama="kasur" ukuran="20" /></span>
                    <div class="text-xs text-[rgba(242,235,220,.75)]">{{ $tipe->rooms->count() }} kamar tipe ini</div>
                </div>
            </div>
        @endif
    </div>

    {{-- HP: lembar isi menimpa 28px bawah foto; kolom utama "contents" supaya kotak pesan (order-2) bisa tampil di bawah judul --}}
    <div class="wt-container mt-8 grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-12 max-md:relative max-md:z-10 max-md:-mt-7 max-md:flex max-md:flex-col max-md:items-stretch max-md:gap-11 max-md:rounded-t-[28px] max-md:bg-cream-100 max-md:!px-[18px] max-md:pt-6">
        <div class="flex min-w-0 flex-col gap-12 max-md:contents">
            {{-- 2. Judul, kalimat pembuka, dan kotak info --}}
            <header data-bagian="judul" class="max-md:order-1 max-md:flex max-md:flex-col">
                <div class="font-display text-[11px] font-semibold uppercase tracking-[.24em] text-clay-500 max-md:text-[10px] max-md:font-bold max-md:text-clay-600 max-sm:text-[10.5px]">Tipe kamar · {{ $kodeTipe }}</div>
                <div class="max-md:mt-2 max-md:flex max-md:items-end max-md:justify-between max-md:gap-3">
                    <h1 class="mb-0 mt-2 font-display text-[32px] font-extrabold leading-tight text-ink-900 sm:text-[42px] max-md:mt-0 max-md:min-w-0 max-md:!text-[28px] max-md:uppercase max-md:!leading-[1.05]">{{ $tipe->name }}</h1>
                    <div class="flex-none text-right md:hidden">
                        <div class="text-[11.5px] text-ink-500">mulai</div>
                        <div class="font-display text-[20px] sm:text-[22px] font-extrabold leading-tight tabular-nums text-clay-600">{{ $rp($tipe->base_price) }}</div>
                        <div class="text-[11.5px] text-ink-500">/ kamar / malam</div>
                    </div>
                </div>
                @if ($pembuka)
                    {{-- HP: paragraf pertama saja, sisanya lewat "Baca selengkapnya" --}}
                    <div class="max-md:order-2" x-data="{ semua: false }">
                        <div id="deskripsi-kamar" class="mt-2 flex max-w-[720px] flex-col gap-2 text-[15px] leading-relaxed text-ink-500 max-md:mt-4 max-md:text-[14px] max-md:leading-[1.7]" data-pembuka-kamar>
                            @foreach ($pembuka as $isi)
                                <p @class(['m-0 whitespace-pre-line', 'max-md:hidden' => ! $loop->first]) @unless ($loop->first) :class="semua && 'max-md:!block'" @endunless>{{ $isi }}</p>
                            @endforeach
                        </div>
                        @if (count($pembuka) > 1)
                            <button type="button" @click="semua = ! semua" aria-expanded="false" :aria-expanded="semua" aria-controls="deskripsi-kamar"
                                    class="mt-1 inline-flex min-h-11 items-center border-0 bg-transparent p-0 text-[13.5px] font-semibold text-clay-600 hover:text-clay-500 md:hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300"
                                    x-text="semua ? 'Tutup ↑' : 'Baca selengkapnya ↓'">Baca selengkapnya ↓</button>
                        @endif
                    </div>
                @endif
                <dl class="m-0 mt-6 grid grid-cols-2 overflow-hidden rounded-xl border border-cream-300 bg-cream-50 sm:grid-flow-col sm:auto-cols-fr sm:grid-cols-none max-md:order-1 max-md:mt-[18px] max-md:flex max-md:rounded-none max-md:border-x-0 max-md:bg-transparent max-md:py-3.5" data-info-kamar>
                    @foreach ($info as [$ikon, $label, $nilai])
                        <div @class(['flex min-w-0 items-center gap-3 px-4 py-3.5',
                            'border-l border-cream-300' => $loop->index % 2 === 1,
                            'sm:border-l sm:border-cream-300' => $loop->index > 0,
                            'max-sm:border-t max-sm:border-cream-300' => $loop->index >= 2,
                            'max-md:flex-auto max-md:justify-center max-md:!border-t-0 max-md:px-1 max-md:py-0',
                            'max-md:border-l max-md:border-cream-300' => $loop->index > 0])>
                            <span class="{{ $kotakIkon }} max-md:hidden" aria-hidden="true"><x-tamu.ikon :nama="$ikon" ukuran="18" /></span>
                            <div class="min-w-0 max-md:flex max-md:flex-col-reverse max-md:items-center max-md:text-center">
                                <dt class="text-xs text-ink-500 max-md:mt-0.5 max-md:whitespace-nowrap max-md:text-[11px]">{{ $label }}</dt>
                                <dd class="m-0 truncate text-[15px] font-bold text-ink-900 max-md:overflow-visible max-md:whitespace-nowrap max-md:font-display max-md:text-base max-md:font-extrabold max-[380px]:text-sm" @if ($ikon === 'luas') data-luas-kamar @endif>{{ $nilai }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
                {{-- HP: bilah tanggal; "Ubah" membuka kotak pesan dengan kalender yang sama --}}
                <div class="mt-[18px] flex items-center gap-3 rounded-[18px] bg-brown-900 px-3.5 py-3 text-cream-50 md:hidden max-md:order-3" data-bilah-tanggal-hp>
                    <x-tamu.ikon nama="kalender" ukuran="20" class="flex-none text-sand-300" />
                    <div class="min-w-0 flex-1 leading-tight">
                        @if ($hpBaris1)
                            <div class="truncate text-sm font-bold tabular-nums" x-text="rentangSingkat + ' · ' + malam + ' malam'">{{ $hpBaris1 }}</div>
                            <div class="mt-1 truncate text-[11.5px] text-cream-150/75" x-text="hariPendek(masuk) + '–' + hariPendek(keluar) + ' · ' + tamuSingkat + ' · ' + kamar.length + ' kamar'">{{ $hpBaris2 }}</div>
                        @else
                            <div class="truncate text-sm font-bold">Pilih tanggal menginap</div>
                            <div class="mt-1 truncate text-[11.5px] text-cream-150/75">Untuk melihat sisa kamar</div>
                        @endif
                    </div>
                    <button type="button" @click="{{ $bukaTanggal }}" class="min-h-11 flex-none rounded-lg border-0 bg-transparent px-2 text-[13px] font-bold text-sand-300 hover:text-cream-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300">{{ $hpBaris1 ? 'Ubah' : 'Pilih' }}</button>
                </div>
            </header>

            {{-- 3. Pilih jenis kasur: tombol Pilih menambah satu kamar, lalu stepper − n + (sama dengan bar bawah, ?pilih=), tanpa pindah halaman --}}
            @if ($kartuKasur)
                <section id="pilih-kasur" class="scroll-mt-24 max-md:order-3" aria-labelledby="judul-kasur" data-pilih-kasur data-bagian="pilih-kasur">
                    <h2 id="judul-kasur" class="{{ $judul }} {{ $labelHp }}">Pilih jenis kasur</h2>
                    <p class="{{ $judulHp }}" aria-hidden="true">Kasur dijamin sesuai</p>
                    <p class="mb-0 mt-1 text-[13px] text-ink-500 max-md:mt-1.5">
                        @if ($cari->aktif())Untuk {{ $ringkasan['rentang'] }} · {{ $ringkasan['sekarang'] }}. @endif Kasur yang Anda pilih dijamin sesuai saat menginap.
                    </p>
                    {{-- HP: penggeser mendatar; ketuk kartu = tombol Pilih (atau pilih tanggal dulu) --}}
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 max-md:-mx-[18px] max-md:flex max-md:snap-x max-md:snap-mandatory max-md:scroll-pl-[18px] max-md:gap-3 max-md:overflow-x-auto max-md:px-[18px] max-md:py-1.5 max-md:[scrollbar-width:none]"
                         :role="lebar < 768 ? 'radiogroup' : null" :aria-labelledby="lebar < 768 ? 'judul-kasur' : null">
                        @foreach ($kartuKasur as $kk)
                            @php
                                $habis = $kk['sisa'] === 0;
                                $dipilih = $kk['jumlah'] > 0;
                                // Foto jenis kasur bila ada, bila tidak foto pertama tipe ini
                                $thumb = $kk['foto'] ?? ($fotoTipe[0] ?? null);
                                $batas = $kk['kapasitas'];
                                $tutupKk = $habis || ($kk['sisa'] !== null && $kk['maks'] === 0);
                                // Aksi ketuk kartu di HP: sama dengan tombol di kartu
                                $aksiKk = match (true) {
                                    $kk['sisa'] === null => $bukaTanggal,
                                    $dipilih || $tutupKk => null,
                                    default => "\$wire.pilihKasur('{$kodeTipe}', '{$kk['kode']}')",
                                };
                            @endphp
                            <article wire:key="kasur-{{ $kk['kode'] }}" data-kartu-kasur="{{ $kk['kode'] }}"
                                     @class(['flex flex-col overflow-hidden rounded-xl border bg-cream-50 transition',
                                        'max-md:w-[236px] max-md:flex-none max-md:snap-start max-md:rounded-[20px] max-md:shadow-none max-md:ring-0 max-md:focus-visible:outline-2 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-sand-300',
                                        'border-clay-500 shadow-wt-md ring-1 ring-clay-500' => $dipilih,
                                        'max-md:!border-2 max-md:!border-ink-900' => $dipilih,
                                        'max-md:!border-cream-300' => ! $dipilih,
                                        'max-md:cursor-pointer' => $aksiKk,
                                        'max-md:opacity-55' => $tutupKk,
                                        'border-clay-500' => ! $dipilih && $kk['ditandai'],
                                        'border-cream-300' => ! $dipilih && ! $kk['ditandai']]) @if ($kk['ditandai']) data-kasur-ditandai @endif
                                     :role="lebar < 768 ? 'radio' : null" :aria-checked="lebar < 768 ? @js($dipilih ? 'true' : 'false') : null"
                                     :aria-disabled="lebar < 768 && @js($tutupKk) ? 'true' : null" :tabindex="lebar < 768 ? 0 : null"
                                     :aria-label="lebar < 768 ? @js($kk['nama']) : null"
                                     @if ($aksiKk) @click="if (lebar < 768 && ! $event.target.closest('button, a')) { {{ $aksiKk }} }"
                                     @keydown.enter="if (lebar < 768 && $event.target === $el) { {{ $aksiKk }} }" @keydown.space="if (lebar < 768 && $event.target === $el) { $event.preventDefault(); {{ $aksiKk }} }" @endif>
                                <div class="relative h-[170px] bg-cream-200 max-md:h-[140px]">
                                    @if ($thumb)
                                        <img src="{{ $thumb }}" alt="{{ $kk['foto'] ? 'Contoh '.$kk['nama'] : 'Foto '.$tipe->name }}" loading="lazy" @if ($kk['foto']) data-foto-kasur @endif
                                             @class(['h-full w-full object-cover', 'grayscale' => $habis])>
                                    @else
                                        <span class="flex h-full w-full items-center justify-center text-clay-600" aria-hidden="true"><x-tamu.ikon nama="kasur" ukuran="32" /></span>
                                    @endif
                                    {{-- Lencana sisa nyata untuk tanggal yang dipilih (tanpa tanggal: tidak tampil) --}}
                                    <div class="absolute left-3 top-3">
                                            @if ($kk['sisa'] !== null && $kk['sisa'] >= 3)
                                                <span class="inline-flex items-center rounded-full bg-white px-2.5 py-0.5 text-[11px] font-bold leading-4 text-status-available shadow-wt-sm max-md:bg-cream-50/95" data-lencana-tersedia>Tersedia</span>
                                            @else
                                                {{-- Di atas foto: latar putih seperti "Tersedia" supaya teks merah terbaca --}}
                                                <x-tamu.lencana-sisa :sisa="$kk['sisa']" @class(['bg-white! px-2.5 shadow-wt-sm max-md:bg-cream-50/95!', 'max-md:hidden' => $kk['sisa'] === 0]) />
                                                @if ($kk['sisa'] === 0)
                                                    <span class="inline-flex items-center rounded-full bg-cream-50/95 px-2.5 py-0.5 text-[11px] font-bold leading-4 text-ink-500 shadow-wt-sm md:hidden">Habis</span>
                                                @endif
                                            @endif
                                    </div>
                                    @if ($dipilih)
                                        <span class="absolute right-3 top-3 flex h-[26px] w-[26px] items-center justify-center rounded-full bg-ink-900 text-cream-50 md:hidden" aria-hidden="true"><x-tamu.ikon nama="centang" ukuran="14" /></span>
                                    @endif
                                </div>

                                <div class="flex flex-1 flex-col p-4 sm:p-5 max-md:!px-3.5 max-md:!pb-3.5 max-md:!pt-3">
                                    <div class="flex items-baseline justify-between gap-3">
                                        <h3 class="m-0 font-display text-[17px] font-extrabold text-ink-900 max-md:text-[15px]">{{ $kk['nama'] }}
                                            @if ($kk['ditandai'])<span class="ml-1.5 align-middle font-sans text-[11px] font-semibold text-clay-600">Pilihan terakhir Anda</span>@endif
                                        </h3>
                                        @if ($luasKk = $tipe->luasKasur($kk['kode']))<span class="flex-none text-xs text-ink-500" data-luas-kasur>{{ $luasKk }}</span>@endif
                                    </div>
                                    <p class="mb-0 mt-1 text-xs leading-snug text-ink-500 md:hidden">{{ $kk['info'] }} · maks. {{ RoomType::totalBatas($batas) }} orang · dewasa {{ $batas['dewasa'] }} · sarapan {{ $tipe->sarapan($kk['kode']) }} orang</p>
                                    <ul class="m-0 mt-3 flex list-none flex-wrap gap-1.5 p-0 text-xs text-ink-900 max-md:hidden">
                                        <li class="inline-flex items-center gap-1.5 rounded-full border border-cream-300 px-2.5 py-1"><x-tamu.ikon nama="kasur" ukuran="13" class="text-clay-600" />{{ $kk['info'] }}</li>
                                        <li class="inline-flex items-center gap-1.5 rounded-full border border-cream-300 px-2.5 py-1" data-kapasitas-kasur><x-tamu.ikon nama="orang" ukuran="13" class="text-clay-600" />Maks. {{ RoomType::totalBatas($batas) }} orang · dewasa {{ $batas['dewasa'] }}</li>
                                        <li class="inline-flex items-center gap-1.5 rounded-full border border-cream-300 px-2.5 py-1" data-sarapan-kasur><x-tamu.ikon nama="sarapan" ukuran="13" class="text-clay-600" />Sarapan {{ $tipe->sarapan($kk['kode']) }} orang</li>
                                    </ul>
                                    @if ($kk['cocok'] === RoomType::MUAT_EXTRA)
                                        <p class="mb-0 mt-2 text-xs text-ink-500" data-extra-sarapan>Extra bed termasuk sarapan untuk 1 orang</p>
                                    @endif

                                    <div class="mt-auto flex flex-wrap items-center justify-between gap-x-3 gap-y-2 pt-4 max-md:pt-2">
                                        {{-- Kecocokan dengan susunan tamu di pencarian; tidak muat dalam 1 kamar tanpa keterangan (bisa beberapa kamar) --}}
                                        @if ($kk['cocok'] === RoomType::MUAT_EXTRA)
                                            <span class="text-xs font-semibold text-clay-600" data-cocok-kasur="muat-extra">Perlu extra bed</span>
                                        @elseif ($kk['cocok'] === RoomType::MUAT)
                                            <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-status-available max-md:text-aksen-700" data-cocok-kasur="muat"><x-tamu.ikon nama="centang" ukuran="13" />Cocok untuk {{ $susunanCari }}</span>
                                        @endif

                                        @if ($kk['sisa'] === null)
                                            <span class="text-xs font-semibold text-clay-600 md:hidden">Pilih tanggal dulu</span>
                                        @endif
                                        <div class="ml-auto">
                                            @if ($kk['sisa'] === null)
                                                <button type="button" @click="{{ $bukaTanggal }}" class="wt-btn-outline h-10 px-4 text-xs tracking-[.06em] max-md:hidden">Pilih tanggal dulu</button>
                                            @elseif ($dipilih)
                                                {{-- Stepper: maks = sisa jenis kasur ini (sisa tipe dibagi bersama jenis kasur lain) --}}
                                                <div class="flex flex-col items-end gap-1">
                                                    <div class="flex flex-none overflow-hidden rounded-md border border-clay-500" role="group" aria-label="Jumlah kamar {{ $kk['nama'] }}" data-stepper>
                                                        <button type="button" wire:click="kurangiKasur('{{ $kodeTipe }}', '{{ $kk['kode'] }}')" wire:loading.attr="disabled" wire:target="kurangiKasur,pilihKasur" aria-label="Kurangi {{ $kk['nama'] }}"
                                                                class="flex h-10 w-10 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center border-0 bg-cream-50 text-lg text-clay-600 hover:bg-cream-200 disabled:opacity-35">−</button>
                                                        <span class="flex w-10 items-center justify-center bg-cream-50 font-display text-sm font-bold tabular-nums text-ink-900" aria-live="polite" data-jumlah-kasur>{{ $kk['jumlah'] }}</span>
                                                        <button type="button" wire:click="pilihKasur('{{ $kodeTipe }}', '{{ $kk['kode'] }}')" wire:loading.attr="disabled" wire:target="kurangiKasur,pilihKasur" @disabled($kk['jumlah'] >= $kk['maks'])
                                                                @if ($kk['jumlah'] >= $kk['maks']) title="Tinggal {{ $kk['maks'] }} kamar" @endif aria-label="Tambah {{ $kk['nama'] }}"
                                                                class="flex h-10 w-10 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center border-0 bg-cream-50 text-lg text-clay-600 hover:bg-cream-200 disabled:cursor-not-allowed disabled:opacity-35">+</button>
                                                    </div>
                                                    @if ($kk['jumlah'] >= $kk['maks'])
                                                        <span class="text-[11px] leading-none text-ink-500" data-maks-kamar>Maksimal {{ $kk['maks'] }} kamar</span>
                                                    @endif
                                                </div>
                                            @elseif ($habis || $kk['maks'] === 0)
                                                <button type="button" disabled class="wt-btn-outline h-10 cursor-not-allowed px-4 text-xs tracking-[.06em] opacity-60 max-md:hidden" data-sisa-kasur>Penuh</button>
                                            @else
                                                <button type="button" wire:click="pilihKasur('{{ $kodeTipe }}', '{{ $kk['kode'] }}')" wire:loading.attr="disabled" wire:target="pilihKasur"
                                                        class="wt-btn-primary h-10 px-6 text-xs tracking-[.12em] max-md:hidden" data-tombol-pilih>Pilih</button>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- 4. Fasilitas kamar: satu kartu, kolom Di dalam kamar / Kamar mandi / Sarapan & tambahan (FasilitasKamar::kolom).
                 Garis pemisah dari celah 1px di atas latar cream-300; HP 1 kolom, tablet 2, desktop sebanyak kolomnya. --}}
            @php
                $kolomFasilitas = \App\Support\FasilitasKamar::kolom($tipe, app(\App\Services\Reservasi\TambahanKamar::class)->layanan());
                $tigaKolom = count($kolomFasilitas) === 3;
            @endphp
            <section aria-labelledby="judul-tentang" data-tentang-kamar data-bagian="tentang" class="max-md:order-4">
                <h2 id="judul-tentang" class="{{ $judul }} {{ $labelHp }}">Fasilitas kamar</h2>
                <p class="{{ $judulHp }}" aria-hidden="true">Yang tersedia di {{ $tipe->name }}</p>
                <p class="mb-0 mt-1.5 text-[15px] text-ink-500 max-md:hidden">Yang tersedia di {{ $tipe->name }}, termasuk sarapan dan tambahan yang bisa dipesan.</p>
                {{-- HP: kelompok bergaris atas, daftar dua kolom CSS (columns), tanpa kotak per butir --}}
                <div @class(['mt-5 grid gap-px overflow-hidden rounded-2xl border border-cream-300 bg-cream-300 md:grid-cols-2', 'lg:grid-cols-3' => $tigaKolom,
                    'max-md:mt-4 max-md:flex max-md:flex-col max-md:gap-5 max-md:overflow-visible max-md:rounded-none max-md:border-0 max-md:bg-transparent']) data-fasilitas-kamar>
                    @foreach ($kolomFasilitas as $k)
                        @php $tambahan = $loop->last && $k['judul'] === 'Sarapan & tambahan'; @endphp
                        <div @class(['bg-cream-50 px-6 py-5 sm:px-7 sm:py-6', 'md:col-span-2 lg:col-span-1' => $tigaKolom && $loop->last,
                            'max-md:border-t max-md:border-cream-300 max-md:bg-transparent max-md:!px-0 max-md:!pb-0 max-md:!pt-3.5']) data-kolom-fasilitas>
                            <h3 class="m-0 font-display text-[11px] font-bold uppercase tracking-[.2em] text-clay-600 max-md:text-[9.5px] max-md:tracking-[.18em] max-sm:text-[10.5px] max-md:text-ink-500">{{ $k['judul'] }}</h3>
                            <ul @class(['m-0 mt-4 flex list-none flex-col gap-3.5 p-0', 'max-md:mt-1.5 max-md:block max-md:columns-2 max-md:gap-x-4' => ! $tambahan,
                                'max-md:mt-1 max-md:gap-0 max-md:divide-y max-md:divide-cream-300' => $tambahan])>
                                @foreach ($k['baris'] as $b)
                                    @php $hargaHp = $tambahan ? ($b['ikon'] === 'sarapan' ? 'Termasuk' : ($b['ket'][0] ?? null)) : null; @endphp
                                    <li @class(['flex items-start gap-3', 'max-md:break-inside-avoid max-md:gap-2.5 max-md:py-[9px]' => ! $tambahan, 'max-md:items-center max-md:gap-3 max-md:py-3' => $tambahan])>
                                        <x-tamu.ikon :nama="$b['ikon']" :fasilitas="$b['fasilitas']" ukuran="18" @class(['mt-0.5 text-clay-600', 'max-md:hidden' => $tambahan]) />
                                        <div class="min-w-0 max-md:flex-1">
                                            <div @class(['text-[15px] text-ink-900 max-md:text-[13.5px]', 'max-md:font-bold' => $tambahan])>{{ $b['teks'] }}</div>
                                            @foreach ($b['ket'] as $ket)
                                                <div @class(['text-[13px] leading-snug text-ink-500', 'max-md:text-[11.5px]' => ! $tambahan, 'max-md:text-xs' => $tambahan,
                                                    'max-md:hidden' => $tambahan && $hargaHp === $ket && $loop->first])>{{ $ket }}</div>
                                            @endforeach
                                        </div>
                                        @if ($hargaHp)
                                            <span class="flex-none text-right text-[13px] font-bold text-clay-600 md:hidden">{{ $hargaHp }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- 5. Yang perlu diketahui: angka dari pengaturan --}}
            <section aria-labelledby="judul-ketentuan" data-ketentuan class="max-md:order-5">
                <h2 id="judul-ketentuan" class="{{ $judul }} {{ $labelHp }}">Yang perlu diketahui</h2>
                <p class="{{ $judulHp }}" aria-hidden="true">Sebelum menginap</p>
                {{-- HP: akordeon, butir pertama terbuka --}}
                <div class="mt-3 border-b border-cream-300 md:hidden" x-data="{ bukaKet: 0 }">
                    @foreach ($ketentuanTamu as [$ikon, $judulKetentuan, $teks])
                        <div class="border-t border-cream-300">
                            <h3 class="m-0">
                                <button type="button" @click="bukaKet = bukaKet === {{ $loop->index }} ? null : {{ $loop->index }}"
                                        aria-expanded="{{ $loop->first ? 'true' : 'false' }}" :aria-expanded="bukaKet === {{ $loop->index }}" aria-controls="ketentuan-hp-{{ $loop->index }}"
                                        class="flex w-full items-center gap-3 border-0 bg-transparent px-0 py-[15px] text-left text-sm font-bold text-ink-900 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300">
                                    <x-tamu.ikon :nama="$ikon" ukuran="18" class="flex-none text-clay-600" />
                                    <span class="min-w-0 flex-1">{{ $judulKetentuan }}</span>
                                    <x-tamu.ikon nama="bawah" ukuran="16" class="flex-none text-ink-500 transition-transform motion-reduce:transition-none" ::class="bukaKet === {{ $loop->index }} && 'rotate-180'" />
                                </button>
                            </h3>
                            <div id="ketentuan-hp-{{ $loop->index }}" x-show="bukaKet === {{ $loop->index }}" @unless ($loop->first) style="display: none" @endunless>
                                <p class="m-0 pb-4 pl-[30px] text-[13px] leading-relaxed text-ink-500">{{ $teks }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 max-md:hidden">
                    @foreach ($ketentuanTamu as [$ikon, $judulKetentuan, $teks])
                        <div class="flex gap-3.5 rounded-xl border border-cream-300 bg-cream-50 p-4 sm:p-5">
                            <span class="{{ $kotakIkon }}" aria-hidden="true"><x-tamu.ikon :nama="$ikon" ukuran="17" /></span>
                            <div class="min-w-0">
                                <h3 class="m-0 text-sm font-bold text-ink-900">{{ $judulKetentuan }}</h3>
                                <p class="mb-0 mt-1 text-[13px] leading-relaxed text-ink-500">{{ $teks }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- 6. Selama menginap dan lokasi --}}
            <div class="grid gap-4 md:grid-cols-2 max-md:order-6">
                {{-- HP: kartu cokelat dengan cahaya pasir tipis di kanan atas --}}
                <section class="rounded-xl border border-cream-300 bg-cream-50 p-5 max-md:rounded-[22px] max-md:border-0 max-md:bg-brown-900 max-md:bg-[radial-gradient(circle_at_100%_0%,rgba(228,185,143,.16),transparent_55%)] max-md:px-[18px] max-md:pb-2 max-md:pt-[18px]" aria-labelledby="judul-layanan" data-layanan-kamar>
                    <h2 id="judul-layanan" class="m-0 font-display text-[11px] font-semibold uppercase tracking-[.2em] text-ink-500 max-md:font-bold max-md:text-sand-300">Selama menginap</h2>
                    <ul class="m-0 mt-2 list-none divide-y divide-cream-300 p-0 max-md:divide-cream-150/12">
                        @foreach ($layanan as [$ikon, $teks, $url, $aksi])
                            <li class="flex items-center gap-3 py-3">
                                <x-tamu.ikon :nama="$ikon" ukuran="17" class="text-clay-600 max-md:flex-none max-md:text-sand-300" />
                                <span class="min-w-0 flex-1 text-sm font-semibold text-ink-900 max-md:text-[13.5px] max-md:font-normal max-md:text-cream-50">{{ $teks }}</span>
                                <a href="{{ $url }}" class="inline-flex min-h-11 flex-none items-center gap-1 text-xs font-semibold text-clay-600 hover:text-clay-500 max-md:text-[13px] max-md:font-bold max-md:text-sand-300 max-md:hover:text-cream-50 max-md:focus-visible:outline-2 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-sand-300">{{ $aksi }}<x-tamu.ikon nama="kanan" ukuran="13" /></a>
                            </li>
                        @endforeach
                    </ul>
                </section>
                {{-- HP: kartu terang ringkas dengan ubin pin; isi dibungkus (md:contents supaya desktop tetap sama) --}}
                <section class="flex flex-col rounded-xl bg-brown-900 p-5 text-cream-50 max-md:flex-row max-md:items-start max-md:gap-3 max-md:rounded-[22px] max-md:border max-md:border-cream-300 max-md:bg-cream-50 max-md:p-3.5 max-md:text-ink-900" aria-labelledby="judul-lokasi" data-lokasi-kamar>
                    <span class="flex h-16 w-16 flex-none items-center justify-center rounded-2xl bg-cream-200 text-clay-500 md:hidden" aria-hidden="true"><x-tamu.ikon nama="pin" ukuran="24" /></span>
                    <div class="flex min-w-0 flex-1 flex-col md:contents">
                        <div class="font-display text-[11px] font-semibold uppercase tracking-[.2em] text-sand-300 max-md:hidden">Lokasi</div>
                        <h2 id="judul-lokasi" class="m-0 mt-1.5 font-display text-lg font-extrabold max-md:mt-0.5 max-md:text-[15px]">{{ $wisma['nama'] ?? 'Wisma Trans' }} Malili</h2>
                        <address class="mt-1.5 text-[13px] not-italic leading-relaxed text-[rgba(242,235,220,.8)] max-md:mt-0.5 max-md:text-[12.5px] max-md:leading-snug max-md:text-ink-500">{{ implode(', ', $wisma['alamat']) }}</address>
                        <div class="mt-auto grid grid-cols-2 gap-2.5 pt-4 max-md:flex max-md:flex-wrap max-md:gap-x-4 max-md:gap-y-0 max-md:pt-0.5">
                            @if (filled($wisma['maps'] ?? null))
                                <a href="{{ $wisma['maps'] }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-clay-500 px-3 text-[13px] font-semibold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline max-md:gap-1 max-md:bg-transparent max-md:px-0 max-md:font-bold max-md:text-clay-600 max-md:hover:bg-transparent max-md:hover:text-clay-500 max-md:focus-visible:outline-2 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-sand-300">Petunjuk arah<span class="md:hidden" aria-hidden="true">→</span></a>
                            @endif
                            <a href="{{ $waTanya }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-[rgba(242,235,220,.35)] px-3 text-[13px] font-semibold text-cream-50 hover:bg-[rgba(242,235,220,.08)] hover:text-cream-50 hover:no-underline max-md:border-0 max-md:px-0 max-md:font-bold max-md:text-clay-600 max-md:hover:bg-transparent max-md:hover:text-clay-500 max-md:focus-visible:outline-2 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-sand-300">Tanya resepsionis</a>
                        </div>
                    </div>
                </section>
            </div>
        </div>

        {{-- Kotak pemesanan: di layar lebar menempel di kolom kanan --}}
        {{-- HP: tersembunyi sampai bilah tanggal atau kartu kasur membukanya (cariTerbuka); tampil di bawah judul --}}
        <aside id="pesan" class="scroll-mt-24 lg:sticky lg:top-[96px] max-md:order-2 max-md:hidden" :class="cariTerbuka && 'max-md:!block'">
            {{-- Tanpa overflow-hidden: kalender (660px) harus bisa keluar dari kotak; sudut bawah dibulatkan di tautan WhatsApp --}}
            <div class="rounded-2xl border border-cream-300 bg-cream-50 shadow-[0_18px_40px_-24px_rgba(62,42,28,.45)]" data-kotak-pesan>
                <div class="p-5 sm:p-6">
                    <div class="flex items-baseline gap-1.5" data-harga-mulai>
                        <span class="text-xs text-ink-500">Mulai</span>
                        <span class="font-display text-[20px] sm:text-[26px] font-extrabold leading-none tabular-nums text-ink-900">{{ $rp($tipe->base_price) }}</span>
                        <span class="text-xs text-ink-500">/ kamar / malam</span>
                    </div>

                    {{-- Tanggal (check-in dan check-out berdampingan) dan tamu dalam satu kotak bergaris --}}
                    <form @submit.prevent="cek()" novalidate class="mt-4 rounded-lg border border-cream-300 bg-cream-50">
                        <x-tamu.rentang-tanggal panel="left-0 lg:left-auto lg:right-0" ringkas />
                        <div class="relative border-t border-cream-300" @click.outside="buka = false" @click="kalender = false">
                            <button type="button" @click="buka = !buka" :aria-expanded="buka"
                                    class="flex w-full items-center justify-between gap-3 border-0 bg-transparent px-4 py-3 text-left">
                                <span class="min-w-0">
                                    <span class="wt-micro-label block">Tamu</span>
                                    <span class="mt-1 block truncate text-[15px] text-ink-900" x-text="ringkasTamu" data-ringkas-tamu>{{ \App\Support\PilihanKamar::ringkasSusunan($susunanTamu) }}</span>
                                    {{-- Rincian per kamar dari ?tamu= (2-0_4-0); hanya bila lebih dari 1 kamar. Baris dari server tampil sebelum
                                         Alpine aktif, lalu diganti daftar dari susunan di panel sehingga ikut berubah saat tamu diubah. --}}
                                    <span class="mt-1 flex flex-col gap-0.5 text-xs leading-snug text-ink-500" x-show="rincianTamu.length" wire:ignore data-rincian-tamu
                                          @if (count($susunanTamu) < 2) style="display: none" @endif>
                                        @foreach (\App\Support\PilihanKamar::rincianSusunan($susunanTamu) as $baris)
                                            <span class="block" x-show="false">{{ $baris }}</span>
                                        @endforeach
                                        <template x-for="(baris, i) in rincianTamu" :key="i"><span class="block" x-text="baris"></span></template>
                                    </span>
                                </span>
                                <span class="flex-none text-clay-600 transition-transform" :class="buka ? 'rotate-180' : ''" aria-hidden="true"><x-tamu.ikon nama="bawah" ukuran="16" /></span>
                            </button>
                            <x-tamu.pilih-tamu panel="inset-x-0 top-[calc(100%+6px)] w-auto" />
                        </div>
                    </form>

                    @if ($cari->galat)
                        <p class="mb-0 mt-3 text-[13px] text-status-dirty" x-show="!berubah" role="alert">{{ $cari->galat }}</p>
                    @endif
                    <p x-show="gagal" x-cloak class="mb-0 mt-3 text-[13px] text-status-dirty" role="alert">Tidak bisa memuat data kamar. Periksa koneksi lalu coba lagi.</p>

                    {{-- Sedang mengecek --}}
                    <div wire:loading.block wire:target="cek" class="mt-5 hidden animate-pulse" aria-live="polite">
                        <div class="h-5 w-48 rounded-full bg-cream-200"></div>
                        <div class="mt-4 h-12 w-full rounded bg-cream-200"></div>
                        <span class="sr-only">Mengecek ketersediaan…</span>
                    </div>

                    <div wire:loading.remove wire:target="cek">
                        {{-- Kunci berbeda per keadaan: elemen diganti saat dirender ulang, sehingga x-show dibaca ulang Alpine --}}
                        <div @if ($sisaTipe !== null) x-show="berubah || gagal" x-cloak wire:key="cek-ulang" @else wire:key="cek-awal" @endif class="mt-5">
                            <button type="button" @click="cek()" class="wt-btn-primary h-12 w-full text-xs tracking-[.1em]" x-text="gagal ? 'Coba lagi' : 'Cek ketersediaan'">Cek ketersediaan</button>
                            <p class="mb-0 mt-2.5 text-center text-xs text-ink-500">Pilih tanggal dan jumlah tamu untuk melihat sisa kamar.</p>
                        </div>

                        @if ($sisaTipe !== null)
                            <div x-show="!berubah && !gagal" x-cloak class="mt-4" data-sisa-tipe="{{ $sisaTipe }}">
                                @if ($penuh)
                                    <p class="m-0 flex items-center gap-2 text-[13px] font-semibold text-status-dirty">
                                        <span class="h-2 w-2 flex-none rounded-full bg-status-dirty" aria-hidden="true"></span>Penuh untuk tanggal ini
                                    </p>
                                    @php $tersedia = $lain->filter(fn ($t) => $t->sisaTanggal > 0); @endphp
                                    @if ($tersedia->isNotEmpty())
                                        <p class="mb-2 mt-4 text-[13px] text-ink-500">Masih tersedia di tanggal yang sama:</p>
                                        <ul class="m-0 flex list-none flex-col gap-2 p-0">
                                            @foreach ($tersedia as $t)
                                                <li>
                                                    <a href="{{ route('kamar.tipe', ['kode' => Str::lower($t->code)] + $queryCari) }}"
                                                       class="flex items-center justify-between gap-3 rounded-lg border border-cream-300 px-3.5 py-2.5 text-sm text-ink-900 hover:border-clay-500 hover:bg-row-hover hover:text-ink-900 hover:no-underline">
                                                        <span class="min-w-0">
                                                            <span class="block truncate font-semibold">{{ $t->name }}</span>
                                                            <span class="text-xs tabular-nums text-ink-500">{{ $rp($t->base_price) }} / malam</span>
                                                        </span>
                                                        <x-tamu.ikon nama="kanan" ukuran="16" class="text-clay-600" />
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                @elseif (! $adaPilihan)
                                    <button type="button" @click="{{ $kePilihKasur }}" class="wt-btn-primary h-12 w-full text-xs tracking-[.1em]" data-tombol-pilih-kasur>Pilih jenis kasur</button>
                                @endif
                            </div>
                        @endif

                        {{-- Ringkasan pilihan (sama dengan bar-pilihan; tombol ke urlLanjut yang sama) --}}
                        @if ($adaPilihan)
                            <div class="mt-5 border-t border-dashed border-cream-400 pt-4" data-ringkasan-kotak>
                                <dl class="m-0 flex flex-col gap-1.5 text-[13px] text-ink-500">
                                    @foreach ($barisPilihan as $b)
                                        <div class="flex items-baseline justify-between gap-3" data-baris-pilihan>
                                            <dt class="min-w-0">{{ $b['judul'] }} × {{ $b['jumlah'] }} kamar</dt>
                                            <dd class="m-0 flex-none font-semibold tabular-nums text-ink-900">{{ $rp($b['harga']) }}</dd>
                                        </div>
                                    @endforeach
                                    <div class="flex items-baseline justify-between gap-3">
                                        <dt>{{ max(1, $ringkasan['malam']) }} malam</dt>
                                        <dd class="m-0 text-ink-900">{{ $ringkasan['rentang'] }}</dd>
                                    </div>
                                </dl>
                                <div class="mt-3 flex items-baseline justify-between gap-3 border-t border-cream-300 pt-3">
                                    <span class="text-[15px] text-ink-900">Total</span>
                                    <span class="font-display text-[20px] sm:text-[22px] font-extrabold tabular-nums text-ink-900" data-total-kotak>{{ $rp($ringkasan['total']) }}</span>
                                </div>
                                <p class="mb-0 mt-1 text-xs font-semibold text-status-available" data-uang-muka-kotak>Bayar sekarang cukup uang muka {{ $ketentuan['dpPersen'] }}%: {{ $rp($uangMuka) }}</p>
                                @if ($ringkasan['urlLanjut'])
                                    <a href="{{ $ringkasan['urlLanjut'] }}"@if ($klikKotak = \App\Support\RingkasanMasukPesan::klikLanjut($ringkasan)) @click.prevent="{{ $klikKotak }}" data-lanjutkan-masuk @endif class="wt-btn-primary mt-4 h-12 w-full text-xs tracking-[.14em]" data-lanjutkan-kotak>Lanjutkan pesanan</a>
                                @else
                                    <button type="button" disabled class="wt-btn-primary mt-4 h-12 w-full cursor-not-allowed text-xs tracking-[.14em] opacity-50" data-lanjutkan-kotak>Lanjutkan pesanan</button>
                                    <p class="mb-0 mt-2 text-xs text-[#7A4F08]">{{ ! $ringkasan['aktif'] ? 'Pilih tanggal menginap dulu.' : Str::before($ringkasan['status']['pesan'], '. ').'.' }}</p>
                                @endif
                                <div class="mt-2.5 flex items-center justify-between gap-3">
                                    <p class="m-0 text-[11px] text-ink-500">Belum ada biaya sampai Anda membayar uang muka.</p>
                                    <button type="button" @click="$dispatch('buka-rincian')" class="hidden flex-none border-0 bg-transparent p-0 text-xs font-semibold text-clay-600 underline underline-offset-2 hover:text-clay-500 lg:inline" data-ubah-rincian>Ubah rincian</button>
                                </div>
                            </div>
                        @endif
                    </div>
                    <button type="button" @click="tutupKalender(); buka = false; cariTerbuka = false" class="mt-2 min-h-11 w-full border-0 bg-transparent text-[13px] font-semibold text-ink-500 hover:text-ink-900 md:hidden">Tutup</button>
                </div>

                <a href="{{ $waTanya }}" target="_blank" rel="noopener"
                   class="flex items-center gap-3 border-t border-cream-300 bg-cream-100 px-5 py-3.5 text-ink-900 hover:bg-cream-200 hover:text-ink-900 hover:no-underline sm:px-6 rounded-b-[15px]">
                    <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-[#25A244]"><img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="17" height="17" class="brightness-0 invert"></span>
                    <span class="min-w-0 flex-1 leading-tight">
                        <span class="block text-sm font-semibold">Ada pertanyaan?</span>
                        <span class="text-xs text-ink-500">Chat resepsionis, siap 24 jam</span>
                    </span>
                </a>
            </div>
        </aside>
    </div>

    {{-- Tipe kamar lain --}}
    @if ($lain->isNotEmpty())
        <section class="wt-container mt-14 pb-16 max-md:mt-11 max-md:!px-[18px]" aria-labelledby="judul-lain">
            <div class="font-display text-[11px] font-semibold uppercase tracking-[.24em] text-clay-500 max-md:text-[10px] max-md:font-bold max-md:text-clay-600 max-sm:text-[10.5px]">Masih menimbang?</div>
            <h2 id="judul-lain" class="mb-0 mt-1.5 {{ $judul }}">Tipe kamar lain</h2>
            {{-- HP: kartu mendatar 210px --}}
            <div class="mt-5 grid gap-4 md:grid-cols-3 max-md:-mx-[18px] max-md:mt-4 max-md:flex max-md:snap-x max-md:snap-mandatory max-md:scroll-pl-[18px] max-md:gap-3 max-md:overflow-x-auto max-md:px-[18px] max-md:py-1.5 max-md:[scrollbar-width:none]">
                @foreach ($lain as $t)
                    @php $st = $t->sisaTanggal; $url = route('kamar.tipe', ['kode' => Str::lower($t->code)] + $queryCari); @endphp
                    <a href="{{ $url }}" wire:key="lain-{{ $t->id }}"
                       class="group flex min-h-[120px] overflow-hidden rounded-xl border border-cream-300 bg-cream-50 text-ink-900 shadow-wt-xs transition hover:-translate-y-0.5 hover:text-ink-900 hover:no-underline hover:shadow-wt-md max-md:min-h-0 max-md:w-[210px] max-md:flex-none max-md:snap-start max-md:flex-col max-md:overflow-visible max-md:rounded-[18px] max-md:border-0 max-md:bg-transparent max-md:shadow-none max-md:hover:translate-y-0 max-md:hover:shadow-none max-md:focus-visible:outline-2 max-md:focus-visible:outline-offset-2 max-md:focus-visible:outline-sand-300">
                        <span class="relative w-[130px] flex-none bg-cream-200 sm:w-[150px] max-md:h-[140px] max-md:!w-full max-md:overflow-hidden max-md:rounded-[18px]"><img src="{{ $t->photoUrls()[0] ?? asset('ds/img/bangunan_depan.jpg') }}" alt="" class="absolute inset-0 h-full w-full object-cover">
                            @if ($st !== null)
                                <span @class(['absolute left-2.5 top-2.5 inline-flex items-center rounded-full bg-cream-50/95 px-2.5 py-0.5 text-[11px] font-bold leading-4 shadow-wt-sm md:hidden', 'text-ink-500' => $st === 0, 'text-status-available' => $st > 0])>{{ $st === 0 ? 'Penuh' : 'Tersedia' }}</span>
                            @endif
                        </span>
                        <div class="flex min-w-0 flex-1 flex-col gap-1 p-4 max-md:gap-0.5 max-md:px-0.5 max-md:pb-0 max-md:pt-2.5">
                            <span class="font-display text-[15px] font-bold max-md:text-[14.5px] max-md:font-extrabold">{{ $t->name }}</span>
                            <span class="text-xs leading-snug text-ink-500 max-md:hidden">Maks. {{ RoomType::totalBatas($t->kapasitas) }} orang{{ $t->kasur ? ' · '.implode(', ', $t->kasur) : '' }}</span>
                            <span class="text-xs leading-snug text-ink-500 md:hidden">Maks. {{ RoomType::totalBatas($t->kapasitas) }} orang · {{ count($t->kasur ?? []) }} pilihan kasur</span>
                            <div class="mt-auto flex flex-wrap items-center justify-between gap-2 pt-1.5 max-md:pt-1">
                                <span class="text-sm"><span class="font-display font-extrabold tabular-nums text-ink-900 max-md:text-clay-600">{{ $rp($t->base_price) }}</span><span class="text-xs text-ink-500"> / malam</span></span>
                                @if ($st !== null)
                                    <span @class(['whitespace-nowrap text-xs font-semibold max-md:hidden', 'text-status-dirty' => $st === 0, 'text-status-available' => $st > 0])>
                                        {{ $st === 0 ? 'Penuh' : 'Tersedia' }}
                                    </span>
                                @endif
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    {{-- HP: ruang di bawah supaya bilah bawah tidak menutupi footer (di luar @if agar Livewire tidak menukar elemen bar) --}}
    <div class="h-24 md:hidden" aria-hidden="true"></div>
    @if ($adaPilihan)
        {{-- Di lg ke atas ringkasan sudah tampil di kotak pesan, jadi bar disembunyikan; panel rincian dibuka lewat "Ubah rincian" --}}
        @include('livewire.tamu.partials.bar-pilihan', ['r' => $ringkasan, 'urlKamar' => $urlKamar, 'sembunyiBarLg' => true])
    @else
        {{-- Belum ada pilihan: bilah ringkas di bawah layar ponsel. HP: bilah cokelat mengambang dengan tombol ke Pilih jenis kasur. --}}
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-cream-300 bg-cream-50 px-4 pb-[max(12px,env(safe-area-inset-bottom))] pt-3 shadow-[0_-10px_28px_-14px_rgba(62,42,28,.35)] lg:hidden max-md:inset-x-3 max-md:bottom-[max(14px,env(safe-area-inset-bottom))] max-md:rounded-[22px] max-md:border-0 max-md:bg-brown-900 max-md:py-2.5 max-md:pl-[18px] max-md:pr-2.5 max-md:shadow-[0_16px_34px_rgba(43,29,20,.35)]" :class="cariTerbuka && 'max-md:hidden'" data-bilah-ringkas>
            <div class="flex items-center gap-3">
                <div class="min-w-0 flex-1 leading-tight">
                    <div class="text-[11px] uppercase tracking-[.12em] text-ink-500 max-md:text-[11.5px] max-md:normal-case max-md:tracking-normal max-md:text-cream-150/70">@if ($penuh) Penuh untuk tanggal ini @else <span class="max-md:hidden">Mulai dari</span><span class="md:hidden">Mulai · per malam</span> @endif</div>
                    <div class="text-sm max-md:whitespace-nowrap"><span class="font-display text-base font-extrabold tabular-nums text-clay-600 max-md:text-lg max-md:text-cream-50">{{ $rp($tipe->base_price) }}</span> <span class="text-xs text-ink-500 max-md:hidden">/ malam</span></div>
                </div>
                @if ($sisaTipe === null || $penuh)
                    <button type="button" @click="{{ $keTanggal }}" class="h-12 flex-none rounded border-0 bg-brown-800 px-5 font-display text-xs font-semibold uppercase tracking-[.1em] text-cream-50 max-md:hidden">{{ $penuh ? 'Ubah tanggal' : 'Cek tanggal' }}</button>
                @else
                    <button type="button" @click="{{ $kePilihKasur }}" class="wt-btn-primary h-12 flex-none px-5 text-xs tracking-[.08em] max-md:hidden">Pilih kasur</button>
                @endif
                <button type="button" @click="{{ $keKasurHp }}" class="h-12 flex-none whitespace-nowrap rounded-full border-0 bg-sand-300 px-5 font-display text-[11.5px] max-sm:text-[13px] font-extrabold uppercase tracking-[.12em] text-ink-900 hover:bg-cream-150 md:hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sand-300">Pilih jenis kasur</button>
            </div>
        </div>
    @endif

    @include('livewire.tamu.skrip-cari-kamar')
</div>
