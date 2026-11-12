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
    $teksKasur = $jumlahKasur > 1 ? $jumlahKasur.' pilihan kasur' : ($tipe->kasur[0] ?? '-');
    // Baris ringkas di bawah judul: dari data tipe, ditambah keunggulan (RoomType::KEUNGGULAN) yang belum tersebut di sana
    $ringkasTipe = [
        ['orang', 'Hingga '.RoomType::teksBatas($tipe->kapasitas)],
        ['kasur', $teksKasur],
        ['sarapan', 'Sarapan untuk '.$tipe->sarapan().' orang'],
        ...collect($tipe->keunggulan())->reject(fn ($p) => Str::contains(Str::lower($p), ['sarapan', 'kasur']))->map(fn ($p) => ['cek', $p])->all(),
    ];
    $fakta = [
        ['Kapasitas', RoomType::teksBatas($tipe->kapasitas)],
        ['Kasur', $jumlahKasur > 1 ? $jumlahKasur.' pilihan' : $teksKasur],
        ['Sarapan', $tipe->sarapan().' orang'],
        ['Check-in', $ketentuan['checkIn'].' – '.$ketentuan['checkOut']],
    ];
    $layanan = [
        ['makanan', 'Restoran', 'Pesan makanan dan minuman, diantar ke kamar atau ditagihkan ke kamar.', route('menu'), 'Lihat menu'],
        ['laundry', 'Laundry kiloan', 'Cucian dijemput dari kamar dan diantar kembali setelah selesai.', route('laundry.pesan'), 'Pesan laundry'],
        ['gedung', 'Sewa aula', 'Aula untuk rapat, pelatihan, atau acara keluarga.', route('aula.ajukan'), 'Ajukan sewa'],
    ];
    $judul = 'm-0 font-display text-[15px] font-extrabold uppercase tracking-[.08em]';
@endphp

<div @class(['animate-wt-masuk', 'pb-36 md:pb-28' => $adaPilihan, 'pb-28 lg:pb-0' => ! $adaPilihan])
     x-data="cariKamar(@js(['hariIni' => today()->toDateString(), 'masuk' => $cari->masuk?->toDateString(), 'keluar' => $cari->keluar?->toDateString(), 'kamar' => $susunanTamu, 'batasTamu' => $batasTamu]))"
     @resize.window.debounce.150ms="lebar = window.innerWidth">

    <div class="wt-container pt-5 sm:pt-8">
        <nav class="flex items-center gap-1.5 text-[13px] text-ink-500" aria-label="Lokasi halaman">
            <a href="{{ route('kamar', $queryCari) }}" class="text-ink-500 hover:text-clay-600">Kamar</a>
            <x-tamu.ikon nama="kanan" ukuran="14" />
            <span class="truncate text-ink-900" aria-current="page">{{ $tipe->name }}</span>
        </nav>
    </div>

    {{-- Judul: nama tipe dan ringkasan di kiri, harga mulai di kanan. Deskripsi ada di "Tentang kamar". --}}
    <header class="wt-container mt-4 flex flex-wrap items-end justify-between gap-x-10 gap-y-4 sm:mt-5">
        <div class="min-w-0">
            <div class="font-display text-[11px] font-semibold uppercase tracking-[.24em] text-clay-500">Tipe kamar · {{ $kodeTipe }}</div>
            <h1 class="mb-0 mt-2 font-display text-[28px] font-extrabold uppercase leading-tight tracking-[.04em] sm:text-[36px]">{{ $tipe->name }}</h1>
            <ul class="m-0 mt-2.5 flex list-none flex-wrap items-center gap-x-2.5 gap-y-1.5 p-0 text-[13px] text-ink-900 sm:text-sm" data-keunggulan>
                @foreach ($ringkasTipe as [$ikon, $teks])
                    @unless ($loop->first)<li class="text-cream-500" aria-hidden="true">·</li>@endunless
                    <li class="inline-flex items-center gap-1.5"><x-tamu.ikon :nama="$ikon" ukuran="15" class="text-clay-600" />{{ $teks }}</li>
                @endforeach
            </ul>
        </div>
        <div class="flex-none lg:text-right" data-harga-mulai>
            <div class="text-xs text-ink-500">Mulai dari</div>
            <div class="mt-0.5"><span class="font-display text-[26px] font-extrabold leading-none tabular-nums text-clay-600 sm:text-[30px]">{{ $rp($tipe->base_price) }}</span><span class="text-[13px] text-ink-500"> / kamar / malam</span></div>
        </div>
    </header>

    {{-- Foto. Bila tipe ini belum punya foto, tampil foto bangunan dengan keterangan yang jujur (tinggi sama dengan galeri). --}}
    <div class="wt-container mt-5 sm:mt-6">
        @if ($adaFoto)
            <x-tamu.galeri-detail :tipe="$tipe" />
        @else
            <div class="-mx-4 grid gap-2 sm:mx-0 sm:h-[320px] sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)] sm:grid-rows-2 sm:overflow-hidden sm:rounded-xl lg:h-[400px]">
                <figure class="relative m-0 aspect-[4/3] overflow-hidden bg-brown-800 sm:row-span-2 sm:aspect-auto">
                    <img src="{{ asset('ds/img/bangunan_depan.jpg') }}" alt="Bangunan Wisma Trans tampak depan" class="h-full w-full object-cover">
                    <div class="pointer-events-none absolute inset-0 bg-[linear-gradient(180deg,transparent_45%,rgba(40,27,18,.78))]"></div>
                    <figcaption class="absolute inset-x-0 bottom-0 flex flex-wrap items-end justify-between gap-3 p-4 sm:p-6">
                        <span>
                            <span class="block font-display text-[11px] font-semibold uppercase tracking-[.24em] text-sand-300">Wisma Trans Malili</span>
                            <span class="mt-1 block font-display text-lg font-extrabold uppercase tracking-[.04em] text-cream-50 sm:text-[22px]">{{ $tipe->name }}</span>
                        </span>
                        <span class="rounded-full bg-[rgba(40,27,18,.6)] px-3 py-1 text-[11px] font-semibold text-cream-50 backdrop-blur-sm">Foto kamar segera kami tambahkan</span>
                    </figcaption>
                </figure>
                <figure class="relative m-0 hidden overflow-hidden bg-brown-800 sm:block">
                    <img src="{{ asset('ds/img/bangunan_samping.jpg') }}" alt="Bangunan Wisma Trans tampak samping" loading="lazy" class="h-full w-full object-cover">
                </figure>
                <div class="relative hidden flex-col justify-between overflow-hidden bg-brown-900 p-5 text-cream-50 sm:flex lg:p-6">
                    <div class="pointer-events-none absolute -right-10 -top-10 h-40 w-40 rounded-full bg-[radial-gradient(circle,rgba(228,185,143,.28),transparent_70%)]" aria-hidden="true"></div>
                    <span class="flex h-11 w-11 items-center justify-center rounded-full border border-[rgba(228,185,143,.45)] text-sand-300"><x-tamu.ikon nama="kasur" ukuran="20" /></span>
                    <div>
                        <div class="font-display text-[26px] font-extrabold leading-none tabular-nums lg:text-[30px]">{{ $rp($tipe->base_price) }}</div>
                        <div class="mt-1.5 text-xs text-[rgba(242,235,220,.75)]">per kamar per malam · {{ $tipe->rooms->count() }} kamar tipe ini</div>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <div class="wt-container mt-8 grid items-start gap-8 sm:mt-10 lg:grid-cols-[minmax(0,1fr)_380px] lg:gap-12">
        {{-- Isi: bagian dipisah garis tipis --}}
        <div class="min-w-0 divide-y divide-cream-300">
            <section class="pb-9" aria-labelledby="judul-tentang" data-tentang-kamar>
                <h2 id="judul-tentang" class="{{ $judul }}">Tentang kamar</h2>
                {{-- Seluruh paragraf deskripsi (dipisah baris kosong), tiap paragraf di-escape --}}
                @if ($paragraf = $tipe->paragrafDeskripsi())
                    <div class="mt-3 flex flex-col gap-4 text-base leading-[1.75] text-ink-900" data-deskripsi-kamar>
                        @foreach ($paragraf as $isi)
                            <p class="m-0 whitespace-pre-line">{{ $isi }}</p>
                        @endforeach
                    </div>
                @endif
                {{-- Strip fakta: satu kotak bergaris, empat kolom (dua di HP) --}}
                <dl class="m-0 mt-6 grid grid-cols-2 overflow-hidden rounded-xl border border-cream-300 bg-cream-50 sm:grid-cols-4" data-fakta-kamar>
                    @foreach ($fakta as [$label, $nilai])
                        <div @class(['min-w-0 px-4 py-3.5',
                            'border-l border-cream-300' => $loop->index % 2 === 1,
                            'sm:border-l sm:border-cream-300' => $loop->index === 2,
                            'max-sm:border-t max-sm:border-cream-300' => $loop->index >= 2])>
                            <dt class="text-[11px] font-semibold uppercase tracking-[.12em] text-ink-500">{{ $label }}</dt>
                            <dd class="m-0 mt-1 text-[15px] font-semibold text-ink-900">{{ $nilai }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            @if ($tipe->facilities->isNotEmpty())
                <section class="py-9" aria-labelledby="judul-fasilitas">
                    <h2 id="judul-fasilitas" class="{{ $judul }}">Fasilitas kamar</h2>
                    <ul class="m-0 mt-4 grid list-none grid-cols-2 gap-x-6 gap-y-3.5 p-0 sm:grid-cols-3">
                        @foreach ($tipe->facilities as $f)
                            <li class="flex items-center gap-2.5 text-sm text-ink-900"><x-tamu.ikon :fasilitas="$f->name" ukuran="17" class="text-clay-600" />{{ $f->name }}</li>
                        @endforeach
                    </ul>
                </section>
            @endif

            {{-- Pilih jenis kasur: tombol Pilih menambah satu kamar, lalu stepper − n + (sama dengan bar bawah, ?pilih=), tanpa pindah halaman --}}
            @if ($kartuKasur)
                <section id="pilih-kasur" class="scroll-mt-24 py-9" aria-labelledby="judul-kasur" data-pilih-kasur>
                    <h2 id="judul-kasur" class="{{ $judul }}">Pilih jenis kasur</h2>
                    <p class="mb-0 mt-1 text-[13px] text-ink-500">Jenis kasur yang Anda pilih dijamin saat menginap. Tekan Pilih lalu atur jumlah kamarnya; bisa digabung dengan tipe lain.</p>
                    <div class="mt-4 flex flex-col gap-3">
                        @foreach ($kartuKasur as $kk)
                            @php
                                $habis = $kk['sisa'] === 0;
                                $dipilih = $kk['jumlah'] > 0;
                                $kasurTidakMuat = $kk['cocok'] === RoomType::TIDAK_MUAT;
                                // Foto jenis kasur bila ada, bila tidak foto pertama tipe ini
                                $thumb = $kk['foto'] ?? ($fotoTipe[0] ?? null);
                            @endphp
                            <article wire:key="kasur-{{ $kk['kode'] }}" data-kartu-kasur="{{ $kk['kode'] }}"
                                     @class(['grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-4 gap-y-3 rounded-xl border p-3 transition sm:grid-cols-[auto_minmax(0,1fr)_auto] sm:p-3.5',
                                        'border-clay-500 bg-[rgba(181,113,74,.05)] shadow-wt-md ring-1 ring-clay-500' => $dipilih,
                                        'border-cream-300 bg-cream-50' => ! $dipilih,
                                        'opacity-60' => $habis || $kasurTidakMuat])>
                                @if ($thumb)
                                    <img src="{{ $thumb }}" alt="{{ $kk['foto'] ? 'Contoh '.$kk['nama'] : 'Foto '.$tipe->name }}" loading="lazy" @if ($kk['foto']) data-foto-kasur @endif
                                         @class(['aspect-[4/3] w-[88px] flex-none rounded-lg object-cover sm:w-[120px]', 'grayscale' => $habis])>
                                @else
                                    <span @class(['flex aspect-[4/3] w-[88px] flex-none items-center justify-center rounded-lg sm:w-[120px]', 'bg-clay-500 text-cream-50' => $dipilih, 'bg-cream-200 text-clay-600' => ! $dipilih]) aria-hidden="true">
                                        <x-tamu.ikon nama="kasur" ukuran="24" />
                                    </span>
                                @endif
                                <div class="min-w-0">
                                    {{-- Lencana sisa nyata untuk tanggal yang dipilih: Tinggal 1-2 kamar, atau Penuh (tanpa tanggal: tidak tampil) --}}
                                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <h3 class="m-0 text-base font-bold text-ink-900">{{ $kk['nama'] }}</h3>
                                        @unless ($kasurTidakMuat)<x-tamu.lencana-sisa :sisa="$kk['sisa']" />@endunless
                                    </div>
                                    {{-- "2 kasur queen · hingga 4 dewasa + 2 anak"; jumlah sisa hanya lewat lencana "Tinggal N kamar!" --}}
                                    <p class="mb-0 mt-0.5 text-[13px] leading-snug text-ink-500">
                                        {{ $kk['info'] }} · <span data-kapasitas-kasur>hingga {{ RoomType::teksBatas($kk['kapasitas']) }}</span>
                                    </p>
                                    @if ($kk['cocok'] === RoomType::MUAT_EXTRA && ! $kasurTidakMuat)
                                        <p class="mb-0 mt-1 text-xs text-ink-500" data-extra-tanpa-sarapan>Extra bed belum termasuk sarapan</p>
                                    @endif
                                </div>
                                <div class="col-span-2 flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5 border-t border-dashed border-cream-300 pt-3 sm:col-span-1 sm:flex-col sm:items-end sm:justify-center sm:border-0 sm:pt-0">
                                    @if ($kasurTidakMuat)
                                        <span class="text-xs font-semibold text-ink-500" data-kasur-tidak-muat>Tidak muat untuk {{ $teksTamuTerkecil }}</span>
                                    @elseif ($habis)
                                        <span class="text-xs font-semibold text-status-dirty" data-sisa-kasur>Habis untuk tanggal ini</span>
                                    @elseif ($kk['sisa'] !== null && $kk['cocok'] === RoomType::MUAT_EXTRA)
                                        <span class="text-xs font-semibold text-status-available" data-sisa-kasur>Tersedia · perlu extra bed</span>
                                    @endif
                                    <div class="ml-auto flex items-center gap-2.5 sm:ml-0">
                                        @if ($kasurTidakMuat && ! $dipilih)
                                            <button type="button" disabled class="wt-btn-outline h-10 cursor-not-allowed px-4 text-xs tracking-[.06em] opacity-60">Tidak muat</button>
                                        @elseif ($kk['sisa'] === null)
                                            <button type="button" @click="{{ $keTanggal }}; setTimeout(() => bukaKalender('masuk'), 350)" class="wt-btn-outline h-10 px-4 text-xs tracking-[.06em]">Pilih tanggal dulu</button>
                                        @elseif ($dipilih)
                                            {{-- Stepper: maks = sisa jenis kasur ini (sisa tipe dibagi bersama jenis kasur lain) --}}
                                            <div class="flex flex-col items-end gap-1">
                                            <div class="flex flex-none overflow-hidden rounded-md border border-cream-400" role="group" aria-label="Jumlah kamar {{ $kk['nama'] }}" data-stepper>
                                                <button type="button" wire:click="kurangiKasur('{{ $kodeTipe }}', '{{ $kk['kode'] }}')" wire:loading.attr="disabled" wire:target="kurangiKasur,pilihKasur" aria-label="Kurangi {{ $kk['nama'] }}"
                                                        class="flex h-10 w-10 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center border-0 bg-cream-50 text-lg text-brown-800 hover:bg-cream-200 disabled:opacity-35">−</button>
                                                <span class="flex w-10 items-center justify-center border-x border-cream-400 bg-brown-800 font-display text-sm font-bold tabular-nums text-cream-50" aria-live="polite" data-jumlah-kasur>{{ $kk['jumlah'] }}</span>
                                                <button type="button" wire:click="pilihKasur('{{ $kodeTipe }}', '{{ $kk['kode'] }}')" wire:loading.attr="disabled" wire:target="kurangiKasur,pilihKasur" @disabled($kk['jumlah'] >= $kk['maks'])
                                                        @if ($kk['jumlah'] >= $kk['maks']) title="Tinggal {{ $kk['maks'] }} kamar" @endif aria-label="Tambah {{ $kk['nama'] }}"
                                                        class="flex h-10 w-10 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center border-0 bg-clay-500 text-lg text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-35 disabled:hover:bg-clay-500">+</button>
                                            </div>
                                            @if ($kk['jumlah'] >= $kk['maks'])
                                                <span class="text-[11px] leading-none text-ink-500" data-maks-kamar>Maksimal {{ $kk['maks'] }} kamar</span>
                                            @endif
                                            </div>
                                        @elseif ($habis || $kk['maks'] === 0)
                                            <button type="button" disabled class="wt-btn-outline h-10 cursor-not-allowed px-4 text-xs tracking-[.06em] opacity-60">Habis</button>
                                        @else
                                            <button type="button" wire:click="pilihKasur('{{ $kodeTipe }}', '{{ $kk['kode'] }}')" wire:loading.attr="disabled" wire:target="pilihKasur"
                                                    class="wt-btn-primary h-10 px-5 text-xs tracking-[.08em]" data-tombol-pilih>Pilih</button>
                                        @endif
                                    </div>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endif

            {{-- Layanan selama menginap --}}
            <section class="py-9" aria-labelledby="judul-layanan">
                <h2 id="judul-layanan" class="{{ $judul }}">Selama menginap</h2>
                <p class="mb-0 mt-1 text-[13px] text-ink-500">Layanan yang bisa dipesan tamu Wisma Trans.</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    @foreach ($layanan as [$ikon, $judulLayanan, $teks, $url, $aksi])
                        <a href="{{ $url }}" class="group flex flex-col rounded-xl border border-cream-300 bg-cream-50 p-4 text-ink-900 transition hover:-translate-y-0.5 hover:border-clay-500 hover:text-ink-900 hover:no-underline hover:shadow-wt-md">
                            <span class="flex h-10 w-10 items-center justify-center rounded-md bg-brown-900 text-sand-300"><x-tamu.ikon :nama="$ikon" ukuran="19" /></span>
                            <span class="mt-3 font-display text-[13px] font-bold uppercase tracking-[.06em]">{{ $judulLayanan }}</span>
                            <span class="mt-1 flex-1 text-[13px] leading-relaxed text-ink-500">{{ $teks }}</span>
                            <span class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-clay-600">{{ $aksi }}<x-tamu.ikon nama="kanan" ukuran="14" class="transition group-hover:translate-x-0.5" /></span>
                        </a>
                    @endforeach
                </div>
            </section>

            {{-- Ketentuan: angka dari pengaturan --}}
            <section class="py-9" aria-labelledby="judul-ketentuan">
                <h2 id="judul-ketentuan" class="{{ $judul }}">Ketentuan menginap</h2>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach ([
                        ['jam', 'Check-in dan check-out', 'Check-in mulai '.$ketentuan['checkIn'].' WITA, check-out paling lambat '.$ketentuan['checkOut'].' WITA. Terlambat keluar dikenai biaya '.$dendaTelat.'.'],
                        ['dompet', 'Uang muka '.$ketentuan['dpPersen'].'%', 'Dibayar online (QRIS atau virtual account) paling lambat '.$ketentuan['dpJam'].' jam setelah memesan. Sisanya dibayar saat check-out di resepsionis.'],
                        ['kalender', 'Ubah tanggal dan pembatalan', \App\Services\Reservasi\ReservasiService::teksAturanUmum()],
                        ['kasur', 'Jenis kasur', 'Jenis kasur yang Anda pilih dijamin saat menginap. Nomor kamar dikirim bersama konfirmasi.'],
                    ] as [$ikon, $judulKetentuan, $teks])
                        <div class="flex gap-3.5 rounded-xl border border-cream-300 bg-cream-50 p-4">
                            <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-cream-200 text-clay-600"><x-tamu.ikon :nama="$ikon" ukuran="17" /></span>
                            <div class="min-w-0">
                                <h3 class="m-0 text-sm font-semibold">{{ $judulKetentuan }}</h3>
                                <p class="mb-0 mt-1 text-[13px] leading-relaxed text-ink-500">{{ $teks }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Lokasi --}}
            <section class="pt-9" aria-labelledby="judul-lokasi">
                <h2 id="judul-lokasi" class="{{ $judul }}">Lokasi</h2>
                <div class="mt-4 grid overflow-hidden rounded-xl border border-cream-300 bg-cream-50 sm:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
                    <iframe title="Lokasi Wisma Trans di peta" src="https://www.google.com/maps?q={{ rawurlencode('Wisma Trans, '.implode(', ', $wisma['alamat'])) }}&output=embed"
                            class="block h-[220px] w-full border-0 bg-cream-200 sm:h-full sm:min-h-[220px]" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
                    <div class="flex flex-col gap-3 p-5">
                        <address class="text-sm not-italic leading-relaxed text-ink-900">
                            <span class="font-semibold">Wisma Trans</span><br>
                            @foreach ($wisma['alamat'] as $baris){{ $baris }}<br>@endforeach
                        </address>
                        <div class="mt-auto flex flex-wrap gap-2">
                            <a href="{{ $wisma['maps'] }}" target="_blank" rel="noopener" class="wt-btn-outline h-10 px-4 text-xs">Petunjuk arah</a>
                            <a href="{{ $waTanya }}" target="_blank" rel="noopener" class="wt-btn-outline h-10 gap-2 px-4 text-xs"><img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="14" height="14" class="brightness-0 opacity-70">Tanya resepsionis</a>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        {{-- Kotak pemesanan: di layar lebar menempel di kolom kanan --}}
        <aside id="pesan" class="scroll-mt-24 lg:sticky lg:top-[96px]">
            <div class="rounded-xl border border-cream-300 bg-cream-50 p-5 shadow-[0_18px_40px_-24px_rgba(62,42,28,.45)] sm:p-6" data-kotak-pesan>
                <div class="font-display text-[11px] font-semibold uppercase tracking-[.2em] text-clay-600">Pesan kamar</div>
                <div class="mt-1.5 flex items-baseline gap-1.5">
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
                            @else
                                @unless ($adaPilihan)
                                    <button type="button" @click="{{ $kePilihKasur }}" class="wt-btn-primary h-12 w-full text-xs tracking-[.1em]" data-tombol-pilih-kasur>Pilih jenis kasur</button>
                                @endunless
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            <a href="{{ $waTanya }}" target="_blank" rel="noopener"
               class="mt-3 flex items-center gap-3 rounded-xl border border-cream-300 bg-cream-50 px-4 py-3 text-ink-900 hover:border-clay-500 hover:text-ink-900 hover:no-underline">
                <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-status-available"><img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="17" height="17" class="brightness-0 invert"></span>
                <span class="min-w-0 flex-1 leading-tight">
                    <span class="block text-sm font-semibold">Ada pertanyaan?</span>
                    <span class="text-xs text-ink-500">Chat resepsionis, siap 24 jam</span>
                </span>
                <x-tamu.ikon nama="kanan" ukuran="16" class="text-clay-600" />
            </a>
        </aside>
    </div>

    {{-- Tipe kamar lain --}}
    @if ($lain->isNotEmpty())
        <section class="wt-container mt-12 border-t border-cream-300 pb-16 pt-10">
            <h2 class="m-0 font-display text-lg font-extrabold uppercase tracking-[.04em]">Tipe kamar lain</h2>
            <div class="mt-5 grid gap-4 sm:grid-cols-3">
                @foreach ($lain as $t)
                    @php $st = $t->sisaTanggal; $url = route('kamar.tipe', ['kode' => Str::lower($t->code)] + $queryCari); @endphp
                    <a href="{{ $url }}" wire:key="lain-{{ $t->id }}"
                       class="group flex flex-col overflow-hidden rounded-xl border border-cream-300 bg-cream-50 text-ink-900 shadow-wt-xs transition hover:-translate-y-0.5 hover:text-ink-900 hover:no-underline hover:shadow-wt-md">
                        <x-tamu.galeri :tipe="$t" :redup="$st === 0" class="aspect-[16/10]" />
                        <div class="flex flex-1 flex-col gap-1.5 p-4">
                            <span class="font-display text-[15px] font-bold uppercase tracking-[.04em]">{{ $t->name }}</span>
                            <span class="text-xs text-ink-500">Maks. {{ RoomType::teksBatas($t->kapasitas) }}{{ $t->kasur ? ' · '.implode(' atau ', $t->kasur) : '' }}</span>
                            <div class="mt-auto flex items-center justify-between gap-2 pt-2">
                                <span class="text-sm"><span class="font-display font-bold tabular-nums text-clay-600">{{ $rp($t->base_price) }}</span><span class="text-xs text-ink-500"> / malam</span></span>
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
        @include('livewire.tamu.partials.bar-pilihan', ['r' => $ringkasan, 'urlKamar' => $urlKamar])
    @else
        {{-- Belum ada pilihan: bilah ringkas di bawah layar ponsel --}}
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-cream-300 bg-cream-50 px-4 pb-[max(12px,env(safe-area-inset-bottom))] pt-3 shadow-[0_-10px_28px_-14px_rgba(62,42,28,.35)] lg:hidden">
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
