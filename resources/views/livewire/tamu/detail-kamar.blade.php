@php
    use App\Models\RoomType;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $q = $queryCari ? '?'.http_build_query($queryCari) : '';
    $keTanggal = "document.getElementById('pesan').scrollIntoView({ behavior: 'smooth', block: 'start' })";
    $kePilihKasur = "document.getElementById('pilih-kasur').scrollIntoView({ behavior: 'smooth', block: 'start' })";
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

    <div class="wt-container pt-5 sm:pt-6">
        <nav class="flex items-center gap-1.5 text-[13px] text-ink-500" aria-label="Lokasi halaman">
            <a href="{{ route('kamar', $queryCari) }}" class="text-ink-500 hover:text-clay-600">Kamar</a>
            <x-tamu.ikon nama="kanan" ukuran="14" />
            <span class="truncate text-ink-900" aria-current="page">{{ $tipe->name }}</span>
        </nav>
    </div>

    {{-- 1. Galeri, tepat di bawah breadcrumb. Tanpa foto tipe: foto bangunan dengan keterangan yang jujur. --}}
    <div class="wt-container mt-4" data-bagian="galeri">
        @if ($adaFoto)
            <x-tamu.galeri-detail :tipe="$tipe" />
        @else
            <div class="-mx-4 grid gap-2.5 sm:mx-0 sm:h-[340px] sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] sm:grid-rows-2 sm:overflow-hidden sm:rounded-2xl lg:h-[460px]">
                <figure class="relative m-0 aspect-[4/3] overflow-hidden bg-brown-800 sm:row-span-2 sm:aspect-auto">
                    <img src="{{ asset('ds/img/bangunan_depan.jpg') }}" alt="Bangunan Wisma Trans tampak depan" class="h-full w-full object-cover">
                    <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(180deg,transparent_45%,rgba(40,27,18,.78))]"></div>
                    <figcaption class="absolute inset-x-0 bottom-0 flex flex-wrap items-end justify-between gap-3 p-4 sm:p-6">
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

    <div class="wt-container mt-8 grid items-start gap-10 lg:grid-cols-[minmax(0,1fr)_360px] lg:gap-12">
        <div class="flex min-w-0 flex-col gap-12">
            {{-- 2. Judul, kalimat pembuka, dan kotak info --}}
            <header data-bagian="judul">
                <div class="font-display text-[11px] font-semibold uppercase tracking-[.24em] text-clay-500">Tipe kamar · {{ $kodeTipe }}</div>
                <h1 class="mb-0 mt-2 font-display text-[32px] font-extrabold leading-tight text-ink-900 sm:text-[42px]">{{ $tipe->name }}</h1>
                @if ($pembuka)
                    <div class="mt-2 flex max-w-[720px] flex-col gap-2 text-[15px] leading-relaxed text-ink-500" data-pembuka-kamar>
                        @foreach ($pembuka as $isi)
                            <p class="m-0 whitespace-pre-line">{{ $isi }}</p>
                        @endforeach
                    </div>
                @endif
                <dl class="m-0 mt-6 grid grid-cols-2 overflow-hidden rounded-xl border border-cream-300 bg-cream-50 sm:grid-flow-col sm:auto-cols-fr sm:grid-cols-none" data-info-kamar>
                    @foreach ($info as [$ikon, $label, $nilai])
                        <div @class(['flex min-w-0 items-center gap-3 px-4 py-3.5',
                            'border-l border-cream-300' => $loop->index % 2 === 1,
                            'sm:border-l sm:border-cream-300' => $loop->index > 0,
                            'max-sm:border-t max-sm:border-cream-300' => $loop->index >= 2])>
                            <span class="{{ $kotakIkon }}" aria-hidden="true"><x-tamu.ikon :nama="$ikon" ukuran="18" /></span>
                            <div class="min-w-0">
                                <dt class="text-xs text-ink-500">{{ $label }}</dt>
                                <dd class="m-0 truncate text-[15px] font-bold text-ink-900" @if ($ikon === 'luas') data-luas-kamar @endif>{{ $nilai }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </header>

            {{-- 3. Pilih jenis kasur: tombol Pilih menambah satu kamar, lalu stepper − n + (sama dengan bar bawah, ?pilih=), tanpa pindah halaman --}}
            @if ($kartuKasur)
                <section id="pilih-kasur" class="scroll-mt-24" aria-labelledby="judul-kasur" data-pilih-kasur data-bagian="pilih-kasur">
                    <h2 id="judul-kasur" class="{{ $judul }}">Pilih jenis kasur</h2>
                    <p class="mb-0 mt-1 text-[13px] text-ink-500">
                        @if ($cari->aktif())Untuk {{ $ringkasan['rentang'] }} · {{ $ringkasan['sekarang'] }}. @endif Kasur yang Anda pilih dijamin sesuai saat menginap.
                    </p>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2">
                        @foreach ($kartuKasur as $kk)
                            @php
                                $habis = $kk['sisa'] === 0;
                                $dipilih = $kk['jumlah'] > 0;
                                // Foto jenis kasur bila ada, bila tidak foto pertama tipe ini
                                $thumb = $kk['foto'] ?? ($fotoTipe[0] ?? null);
                                $batas = $kk['kapasitas'];
                            @endphp
                            <article wire:key="kasur-{{ $kk['kode'] }}" data-kartu-kasur="{{ $kk['kode'] }}"
                                     @class(['flex flex-col overflow-hidden rounded-xl border bg-cream-50 transition',
                                        'border-clay-500 shadow-wt-md ring-1 ring-clay-500' => $dipilih,
                                        'border-clay-500' => ! $dipilih && $kk['ditandai'],
                                        'border-cream-300' => ! $dipilih && ! $kk['ditandai']]) @if ($kk['ditandai']) data-kasur-ditandai @endif>
                                <div class="relative h-[170px] bg-cream-200">
                                    @if ($thumb)
                                        <img src="{{ $thumb }}" alt="{{ $kk['foto'] ? 'Contoh '.$kk['nama'] : 'Foto '.$tipe->name }}" loading="lazy" @if ($kk['foto']) data-foto-kasur @endif
                                             @class(['h-full w-full object-cover', 'grayscale' => $habis])>
                                    @else
                                        <span class="flex h-full w-full items-center justify-center text-clay-600" aria-hidden="true"><x-tamu.ikon nama="kasur" ukuran="32" /></span>
                                    @endif
                                    {{-- Lencana sisa nyata untuk tanggal yang dipilih (tanpa tanggal: tidak tampil) --}}
                                    <div class="absolute left-3 top-3">
                                            @if ($kk['sisa'] !== null && $kk['sisa'] >= 3)
                                                <span class="inline-flex items-center rounded-full bg-white px-2.5 py-0.5 text-[11px] font-bold leading-4 text-status-available shadow-wt-sm" data-lencana-tersedia>Tersedia</span>
                                            @else
                                                {{-- Di atas foto: latar putih seperti "Tersedia" supaya teks merah terbaca --}}
                                                <x-tamu.lencana-sisa :sisa="$kk['sisa']" class="bg-white! px-2.5 shadow-wt-sm" />
                                            @endif
                                    </div>
                                </div>

                                <div class="flex flex-1 flex-col p-4 sm:p-5">
                                    <div class="flex items-baseline justify-between gap-3">
                                        <h3 class="m-0 font-display text-[17px] font-extrabold text-ink-900">{{ $kk['nama'] }}
                                            @if ($kk['ditandai'])<span class="ml-1.5 align-middle font-sans text-[11px] font-semibold text-clay-600">Pilihan terakhir Anda</span>@endif
                                        </h3>
                                        @if ($luasKk = $tipe->luasKasur($kk['kode']))<span class="flex-none text-xs text-ink-500" data-luas-kasur>{{ $luasKk }}</span>@endif
                                    </div>
                                    <ul class="m-0 mt-3 flex list-none flex-wrap gap-1.5 p-0 text-xs text-ink-900">
                                        <li class="inline-flex items-center gap-1.5 rounded-full border border-cream-300 px-2.5 py-1"><x-tamu.ikon nama="kasur" ukuran="13" class="text-clay-600" />{{ $kk['info'] }}</li>
                                        <li class="inline-flex items-center gap-1.5 rounded-full border border-cream-300 px-2.5 py-1" data-kapasitas-kasur><x-tamu.ikon nama="orang" ukuran="13" class="text-clay-600" />Maks. {{ RoomType::totalBatas($batas) }} orang · dewasa {{ $batas['dewasa'] }}</li>
                                        <li class="inline-flex items-center gap-1.5 rounded-full border border-cream-300 px-2.5 py-1" data-sarapan-kasur><x-tamu.ikon nama="sarapan" ukuran="13" class="text-clay-600" />Sarapan {{ $tipe->sarapan($kk['kode']) }} orang</li>
                                    </ul>
                                    @if ($kk['cocok'] === RoomType::MUAT_EXTRA)
                                        <p class="mb-0 mt-2 text-xs text-ink-500" data-extra-sarapan>Extra bed termasuk sarapan untuk 1 orang</p>
                                    @endif

                                    <div class="mt-auto flex flex-wrap items-center justify-between gap-x-3 gap-y-2 pt-4">
                                        {{-- Kecocokan dengan susunan tamu di pencarian; tidak muat dalam 1 kamar tanpa keterangan (bisa beberapa kamar) --}}
                                        @if ($kk['cocok'] === RoomType::MUAT_EXTRA)
                                            <span class="text-xs font-semibold text-clay-600" data-cocok-kasur="muat-extra">Perlu extra bed</span>
                                        @elseif ($kk['cocok'] === RoomType::MUAT)
                                            <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-status-available" data-cocok-kasur="muat"><x-tamu.ikon nama="centang" ukuran="13" />Cocok untuk {{ $susunanCari }}</span>
                                        @endif

                                        <div class="ml-auto">
                                            @if ($kk['sisa'] === null)
                                                <button type="button" @click="{{ $keTanggal }}; setTimeout(() => bukaKalender('masuk'), 350)" class="wt-btn-outline h-10 px-4 text-xs tracking-[.06em]">Pilih tanggal dulu</button>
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
                                                <button type="button" disabled class="wt-btn-outline h-10 cursor-not-allowed px-4 text-xs tracking-[.06em] opacity-60" data-sisa-kasur>Penuh</button>
                                            @else
                                                <button type="button" wire:click="pilihKasur('{{ $kodeTipe }}', '{{ $kk['kode'] }}')" wire:loading.attr="disabled" wire:target="pilihKasur"
                                                        class="wt-btn-primary h-10 px-6 text-xs tracking-[.12em]" data-tombol-pilih>Pilih</button>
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
            <section aria-labelledby="judul-tentang" data-tentang-kamar data-bagian="tentang">
                <h2 id="judul-tentang" class="{{ $judul }}">Fasilitas kamar</h2>
                <p class="mb-0 mt-1.5 text-[15px] text-ink-500">Yang tersedia di {{ $tipe->name }}, termasuk sarapan dan tambahan yang bisa dipesan.</p>
                <div @class(['mt-5 grid gap-px overflow-hidden rounded-2xl border border-cream-300 bg-cream-300 md:grid-cols-2', 'lg:grid-cols-3' => $tigaKolom]) data-fasilitas-kamar>
                    @foreach ($kolomFasilitas as $k)
                        <div @class(['bg-cream-50 px-6 py-5 sm:px-7 sm:py-6', 'md:col-span-2 lg:col-span-1' => $tigaKolom && $loop->last]) data-kolom-fasilitas>
                            <h3 class="m-0 font-display text-[11px] font-bold uppercase tracking-[.2em] text-clay-600">{{ $k['judul'] }}</h3>
                            <ul class="m-0 mt-4 flex list-none flex-col gap-3.5 p-0">
                                @foreach ($k['baris'] as $b)
                                    <li class="flex items-start gap-3">
                                        <x-tamu.ikon :nama="$b['ikon']" :fasilitas="$b['fasilitas']" ukuran="18" class="mt-0.5 text-clay-600" />
                                        <div class="min-w-0">
                                            <div class="text-[15px] text-ink-900">{{ $b['teks'] }}</div>
                                            @foreach ($b['ket'] as $ket)
                                                <div class="text-[13px] leading-snug text-ink-500">{{ $ket }}</div>
                                            @endforeach
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- 5. Yang perlu diketahui: angka dari pengaturan --}}
            <section aria-labelledby="judul-ketentuan" data-ketentuan>
                <h2 id="judul-ketentuan" class="{{ $judul }}">Yang perlu diketahui</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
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
            <div class="grid gap-4 md:grid-cols-2">
                <section class="rounded-xl border border-cream-300 bg-cream-50 p-5" aria-labelledby="judul-layanan" data-layanan-kamar>
                    <h2 id="judul-layanan" class="m-0 font-display text-[11px] font-semibold uppercase tracking-[.2em] text-ink-500">Selama menginap</h2>
                    <ul class="m-0 mt-2 list-none divide-y divide-cream-300 p-0">
                        @foreach ($layanan as [$ikon, $teks, $url, $aksi])
                            <li class="flex items-center gap-3 py-3">
                                <x-tamu.ikon :nama="$ikon" ukuran="17" class="text-clay-600" />
                                <span class="min-w-0 flex-1 text-sm font-semibold text-ink-900">{{ $teks }}</span>
                                <a href="{{ $url }}" class="inline-flex min-h-11 flex-none items-center gap-1 text-xs font-semibold text-clay-600 hover:text-clay-500">{{ $aksi }}<x-tamu.ikon nama="kanan" ukuran="13" /></a>
                            </li>
                        @endforeach
                    </ul>
                </section>
                <section class="flex flex-col rounded-xl bg-brown-900 p-5 text-cream-50" aria-labelledby="judul-lokasi" data-lokasi-kamar>
                    <div class="font-display text-[11px] font-semibold uppercase tracking-[.2em] text-sand-300">Lokasi</div>
                    <h2 id="judul-lokasi" class="m-0 mt-1.5 font-display text-lg font-extrabold">{{ $wisma['nama'] ?? 'Wisma Trans' }} Malili</h2>
                    <address class="mt-1.5 text-[13px] not-italic leading-relaxed text-[rgba(242,235,220,.8)]">{{ implode(', ', $wisma['alamat']) }}</address>
                    <div class="mt-auto grid grid-cols-2 gap-2.5 pt-4">
                        @if (filled($wisma['maps'] ?? null))
                            <a href="{{ $wisma['maps'] }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-clay-500 px-3 text-[13px] font-semibold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline">Petunjuk arah</a>
                        @endif
                        <a href="{{ $waTanya }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-[rgba(242,235,220,.35)] px-3 text-[13px] font-semibold text-cream-50 hover:bg-[rgba(242,235,220,.08)] hover:text-cream-50 hover:no-underline">Tanya resepsionis</a>
                    </div>
                </section>
            </div>
        </div>

        {{-- Kotak pemesanan: di layar lebar menempel di kolom kanan --}}
        <aside id="pesan" class="scroll-mt-24 lg:sticky lg:top-[96px]">
            <div class="overflow-hidden rounded-2xl border border-cream-300 bg-cream-50 shadow-[0_18px_40px_-24px_rgba(62,42,28,.45)]" data-kotak-pesan>
                <div class="p-5 sm:p-6">
                    <div class="flex items-baseline gap-1.5" data-harga-mulai>
                        <span class="text-xs text-ink-500">Mulai</span>
                        <span class="font-display text-[26px] font-extrabold leading-none tabular-nums text-ink-900">{{ $rp($tipe->base_price) }}</span>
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
                                    <span class="font-display text-[22px] font-extrabold tabular-nums text-ink-900" data-total-kotak>{{ $rp($ringkasan['total']) }}</span>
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
                </div>

                <a href="{{ $waTanya }}" target="_blank" rel="noopener"
                   class="flex items-center gap-3 border-t border-cream-300 bg-cream-100 px-5 py-3.5 text-ink-900 hover:bg-cream-200 hover:text-ink-900 hover:no-underline sm:px-6">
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
        <section class="wt-container mt-14 pb-16" aria-labelledby="judul-lain">
            <div class="font-display text-[11px] font-semibold uppercase tracking-[.24em] text-clay-500">Masih menimbang?</div>
            <h2 id="judul-lain" class="mb-0 mt-1.5 {{ $judul }}">Tipe kamar lain</h2>
            <div class="mt-5 grid gap-4 md:grid-cols-3">
                @foreach ($lain as $t)
                    @php $st = $t->sisaTanggal; $url = route('kamar.tipe', ['kode' => Str::lower($t->code)] + $queryCari); @endphp
                    <a href="{{ $url }}" wire:key="lain-{{ $t->id }}"
                       class="group flex min-h-[120px] overflow-hidden rounded-xl border border-cream-300 bg-cream-50 text-ink-900 shadow-wt-xs transition hover:-translate-y-0.5 hover:text-ink-900 hover:no-underline hover:shadow-wt-md">
                        <span class="relative w-[130px] flex-none bg-cream-200 sm:w-[150px]"><img src="{{ $t->photoUrls()[0] ?? asset('ds/img/bangunan_depan.jpg') }}" alt="" class="absolute inset-0 h-full w-full object-cover"></span>
                        <div class="flex min-w-0 flex-1 flex-col gap-1 p-4">
                            <span class="font-display text-[15px] font-bold">{{ $t->name }}</span>
                            <span class="text-xs leading-snug text-ink-500">Maks. {{ RoomType::totalBatas($t->kapasitas) }} orang{{ $t->kasur ? ' · '.implode(', ', $t->kasur) : '' }}</span>
                            <div class="mt-auto flex flex-wrap items-center justify-between gap-2 pt-1.5">
                                <span class="text-sm"><span class="font-display font-extrabold tabular-nums text-ink-900">{{ $rp($t->base_price) }}</span><span class="text-xs text-ink-500"> / malam</span></span>
                                @if ($st !== null)
                                    <span @class(['whitespace-nowrap text-xs font-semibold', 'text-status-dirty' => $st === 0, 'text-status-available' => $st > 0])>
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

    @if ($adaPilihan)
        {{-- Di lg ke atas ringkasan sudah tampil di kotak pesan, jadi bar disembunyikan; panel rincian dibuka lewat "Ubah rincian" --}}
        @include('livewire.tamu.partials.bar-pilihan', ['r' => $ringkasan, 'urlKamar' => $urlKamar, 'sembunyiBarLg' => true])
    @else
        {{-- Belum ada pilihan: bilah ringkas di bawah layar ponsel --}}
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-cream-300 bg-cream-50 px-4 pb-[max(12px,env(safe-area-inset-bottom))] pt-3 shadow-[0_-10px_28px_-14px_rgba(62,42,28,.35)] lg:hidden" data-bilah-ringkas>
            <div class="flex items-center gap-3">
                <div class="min-w-0 flex-1 leading-tight">
                    <div class="text-[11px] uppercase tracking-[.12em] text-ink-500">{{ $penuh ? 'Penuh untuk tanggal ini' : 'Mulai dari' }}</div>
                    <div class="text-sm"><span class="font-display text-base font-extrabold tabular-nums text-clay-600">{{ $rp($tipe->base_price) }}</span> <span class="text-xs text-ink-500">/ malam</span></div>
                </div>
                @if ($sisaTipe === null || $penuh)
                    <button type="button" @click="{{ $keTanggal }}" class="h-12 flex-none rounded border-0 bg-brown-800 px-5 font-display text-xs font-semibold uppercase tracking-[.1em] text-cream-50">{{ $penuh ? 'Ubah tanggal' : 'Cek tanggal' }}</button>
                @else
                    <button type="button" @click="{{ $kePilihKasur }}" class="wt-btn-primary h-12 flex-none px-5 text-xs tracking-[.08em]">Pilih kasur</button>
                @endif
            </div>
        </div>
    @endif

    @include('livewire.tamu.skrip-cari-kamar')
</div>
