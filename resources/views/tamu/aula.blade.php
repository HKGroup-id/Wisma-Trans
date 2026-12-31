@php
    use App\Models\Hall;
    use Illuminate\Support\Str;

    $tanyaWa = 'https://wa.me/'.($wisma['whatsapp'] ?? '').'?text='.rawurlencode('Halo Wisma Trans, saya ingin bertanya tentang sewa aula.');
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $alis = 'wt-eyebrow flex items-center gap-3';
    // Bagian atas memakai aula aktif pertama; aula lain tampil sebagai kartu sederhana di bawahnya
    $utama = $daftarAula->first();
    $lain = $daftarAula->slice(1);
    $foto = $utama?->photoUrls() ?? [];
    $tumpuk = $foto ? array_slice($foto, 0, 3) : [$utama?->fotoUtama() ?? asset('ds/img/bangunan_depan.png')];
    // Dua bingkai belakang selalu tampil (hiasan); bila foto kurang dari 3, foto yang ada dipakai ulang
    $belakang = [2 => $tumpuk[2] ?? $tumpuk[1] ?? $tumpuk[0], 1 => $tumpuk[1] ?? $tumpuk[0]];
    $bingkai = 'absolute inset-0 rounded-xl bg-cream-50 p-2 shadow-wt-lg sm:p-2.5';
    $centang = '<svg class="flex-none text-clay-500" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>';
@endphp

{{-- Informasi aula (acuan tata letak docs/mockup/aula-final.png). Formulir pengajuan ada di halaman sendiri (aula.ajukan),
     dibuka lewat tombol. Kapasitas, harga, yang termasuk, dan catatan harga dari App\Models\Hall dan Pengaturan (Hall::tarif). --}}
<x-layouts.guest title="Sewa aula">
<div class="animate-wt-masuk overflow-x-clip">
    <div class="wt-container flex max-w-[1180px] flex-col gap-16 pb-16 pt-10 sm:gap-20 sm:pb-20 sm:pt-14">
        {{-- Bagian atas: tumpukan foto di kiri, teks dan harga di kanan --}}
        <section class="grid items-center gap-11 sm:gap-12 lg:grid-cols-[minmax(0,.9fr)_minmax(0,1.1fr)] lg:gap-14" aria-labelledby="judul-aula" data-atas-aula>
            {{-- Tumpukan foto berbingkai: depan = foto utama, dua di belakang miring. "Lihat N foto" membuka galeri layar penuh. --}}
            <div class="relative mx-auto w-full max-w-[260px] sm:max-w-[380px] lg:max-w-[330px] xl:max-w-[370px]"
                 @if ($foto)
                     x-data="{
                         layar: false, i: 0, n: {{ count($foto) }},
                         putar(k) { return ((k % this.n) + this.n) % this.n; },
                         geserLayar(d) { const el = this.$refs.jalurLayar; if (el) el.scrollTo({ left: el.clientWidth * this.putar(this.i + d), behavior: 'smooth' }); },
                         bukaLayar(k = 0) { this.i = k; this.layar = true; this.$nextTick(() => { const el = this.$refs.jalurLayar; if (el) el.scrollLeft = el.clientWidth * this.i; }); },
                     }" data-galeri-aula
                 @endif>
                <div class="relative aspect-[4/5]">
                    @foreach ($belakang as $k => $url)
                        <div @class([$bingkai, 'z-0 -translate-x-[16%] -rotate-[4deg] sm:-rotate-[7deg]' => $k === 1, 'z-10 translate-x-[16%] translate-y-[-4%] rotate-[4deg] sm:rotate-[7deg]' => $k === 2]) aria-hidden="true">
                            <img src="{{ $url }}" alt="" loading="lazy" class="h-full w-full rounded-lg object-cover">
                        </div>
                    @endforeach
                    <div class="{{ $bingkai }} z-20">
                        @if ($foto)
                            <button type="button" @click="bukaLayar(0)" class="block h-full w-full border-0 bg-transparent p-0" aria-label="Lihat foto {{ $utama->name }} layar penuh">
                                <img src="{{ $tumpuk[0] }}" alt="Foto {{ $utama->name }} 1" class="h-full w-full rounded-lg object-cover">
                            </button>
                            <button type="button" @click="bukaLayar(0)" class="absolute bottom-5 right-5 rounded-full border-0 bg-[rgba(40,27,18,.78)] px-3.5 py-1.5 pointer-coarse:min-h-11 pointer-coarse:px-4 text-[13px] font-semibold text-cream-50 sm:text-xs hover:bg-[rgba(40,27,18,.92)]" data-lihat-foto-aula>Lihat {{ count($foto) }} foto</button>
                        @else
                            <img src="{{ $tumpuk[0] }}" alt="{{ $utama?->name ?? 'Aula Wisma Trans' }}" class="h-full w-full rounded-lg object-cover">
                        @endif
                    </div>
                </div>
                {{-- Stiker kapasitas promosi (batas pemesanan tetap kolom capacity) --}}
                <div class="absolute -bottom-5 -left-3 z-30 flex h-[96px] w-[96px] flex-col items-center justify-center rounded-full border-4 border-cream-50 bg-brown-900 text-center shadow-wt-md sm:-left-6 sm:h-[124px] sm:w-[124px]" data-kapasitas-aula>
                    <span class="font-display text-[20px] font-extrabold leading-none text-sand-300 sm:text-[36px]">{{ Hall::KAPASITAS_PROMOSI }}</span>
                    <span class="mt-1 text-xs text-[rgba(242,235,220,.85)] sm:text-sm">orang</span>
                </div>
                @if ($foto)
                    {{-- Semua foto aula (termasuk foto ke-4 dan seterusnya) di galeri layar penuh --}}
                    <x-tamu.galeri-layar-penuh :tipe="$utama" :foto="$foto" />
                @endif
            </div>

            <div class="min-w-0">
                <div class="{{ $alis }}"><span class="h-px w-7 flex-none bg-clay-500" aria-hidden="true"></span>Sewa aula · Malili</div>
                <h1 id="judul-aula" class="mb-0 mt-4 font-display text-[24px] font-extrabold leading-[1.15] tracking-[-.01em] text-brown-900 sm:text-[46px] sm:leading-[1.08] lg:text-[38px] xl:text-[44px]">
                    Ruang serbaguna,<br><span class="text-clay-500">siap untuk acara Anda.</span>
                </h1>
                <p class="mb-0 mt-4 max-w-[560px] text-[14px] leading-relaxed text-ink-500 sm:mt-5 sm:text-base">Rapat, pelatihan, syukuran, hingga acara keluarga di pusat kota Malili. Ajukan tanggal acara Anda, lalu staf kami akan menghubungi Anda.</p>

                {{-- Harga mulai dari Pengaturan (Hall::tarif) --}}
                <div class="mt-6 flex flex-col gap-4 rounded-xl border border-cream-300 bg-cream-50 p-5 sm:mt-7 sm:flex-row sm:items-center sm:justify-between sm:px-7 sm:py-6" data-tarif-aula data-harga-aula>
                    <div>
                        <div class="wt-micro-label">Mulai dari</div>
                        <div class="mt-1.5 flex items-baseline gap-1.5">
                            <span class="font-display text-[20px] font-extrabold leading-none tabular-nums text-clay-500 sm:text-[34px]">{{ $rp($tarif['min']) }}</span>
                            <span class="text-sm text-ink-500">/ hari</span>
                        </div>
                        <div class="mt-1.5 text-[13px] text-ink-500">{{ Str::ucfirst(Hall::KETERANGAN_HARGA) }}</div>
                    </div>
                    <a href="{{ route('aula.ajukan') }}"{!! \App\Livewire\Tamu\SewaAula::klikMasuk() !!} class="wt-btn-primary h-12 flex-none px-8 text-[11.5px] tracking-[.14em] max-sm:text-[11.5px] sm:text-xs sm:tracking-[.18em]" data-ajukan-atas>Ajukan sewa</a>
                </div>

                <ul class="m-0 mt-5 flex list-none flex-col gap-2.5 p-0 text-[13px] text-ink-900 sm:flex-row sm:flex-wrap sm:gap-x-5 sm:gap-y-2" data-poin-aula>
                    @foreach (['Satu hari penuh', 'Tanpa uang muka saat mengajukan', 'Lunas paling lambat sehari sebelum acara'] as $poin)
                        <li class="flex items-center gap-1.5">{!! $centang !!}{{ $poin }}</li>
                    @endforeach
                </ul>
                <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="mt-6 inline-flex items-center gap-2.5 pointer-coarse:min-h-11 text-[14px] font-semibold text-clay-600 hover:text-clay-500 sm:text-[15px]">
                    <x-tamu.ikon nama="whatsapp" ukuran="20" />Ada pertanyaan? Tanya lewat WhatsApp →
                </a>
            </div>
        </section>

        {{-- Aula aktif lainnya (bila ada lebih dari satu) --}}
        @if ($lain->isNotEmpty())
            <section aria-label="Aula lainnya" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3" data-aula-lain>
                @foreach ($lain as $a)
                    <article class="wt-card flex flex-col overflow-hidden">
                        <img src="{{ $a->fotoUtama() }}" alt="{{ $a->name }}" loading="lazy" class="aspect-[16/10] w-full object-cover">
                        <div class="flex flex-1 flex-col p-5">
                            <h2 class="m-0 font-display text-lg font-bold">{{ $a->name }}</h2>
                            <p class="mb-0 mt-1 text-[13px] text-ink-500">Hingga {{ $a->capacity }} orang</p>
                            <a href="{{ route('aula.ajukan') }}"{!! \App\Livewire\Tamu\SewaAula::klikMasuk() !!} class="wt-btn-primary mt-4 h-11 self-start px-6 text-xs tracking-[.16em]">Ajukan sewa</a>
                        </div>
                    </article>
                @endforeach
            </section>
        @endif

        {{-- Pita fasilitas: yang termasuk (Hall::TERMASUK) --}}
        <section aria-label="Fasilitas aula" data-termasuk-aula>
            <ul class="m-0 grid list-none grid-cols-2 gap-px overflow-hidden rounded-2xl border border-cream-300 bg-cream-300 p-0 lg:grid-cols-4">
                @foreach (Hall::TERMASUK as $f)
                    @php $kecil = Str::lower($f); @endphp
                    <li class="flex items-center gap-3 bg-cream-50 p-4 sm:gap-3.5 sm:p-6">
                        <span class="flex h-10 w-10 flex-none items-center justify-center rounded-lg bg-cream-200 text-clay-600 sm:h-11 sm:w-11" aria-hidden="true">
                            @if (str_contains($kecil, 'suara') || str_contains($kecil, 'sound'))
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="3" width="12" height="18" rx="2"/><circle cx="12" cy="14" r="3"/><circle cx="12" cy="7.5" r=".8" fill="currentColor"/></svg>
                            @elseif (str_contains($kecil, 'proyektor'))
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="10" rx="2"/><circle cx="15" cy="12" r="2.5"/><path d="M7 17v2M17 17v2"/></svg>
                            @elseif (str_contains($kecil, 'kursi') || str_contains($kecil, 'meja'))
                                <x-tamu.ikon nama="kursi" ukuran="20" />
                            @else
                                <x-tamu.ikon nama="ac" ukuran="20" />
                            @endif
                        </span>
                        <div class="min-w-0">
                            <div class="wt-micro-label text-status-available">Termasuk</div>
                            <div class="mt-0.5 font-display text-[14px] font-bold leading-snug text-ink-900 sm:text-[15px]">{{ $f }}</div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Cara sewa: tiga kartu langkah --}}
        <section aria-labelledby="judul-cara-sewa" data-cara-sewa>
            <div class="relative flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <div class="wt-eyebrow">Cara sewa</div>
                    <h2 id="judul-cara-sewa" class="mb-0 mt-2 font-display text-[20px] font-extrabold leading-tight text-brown-900 text-balance sm:text-[30px]">Ajukan dulu, bayar setelah harga disepakati</h2>
                </div>
                <span class="inline-flex self-start rounded-full border border-solid border-clay-500 px-3 py-1 font-display text-[10.5px] font-bold uppercase tracking-[.16em] text-clay-600 sm:text-[10px] max-sm:absolute max-sm:right-0 max-sm:top-[-5px] sm:-rotate-3 sm:self-auto sm:border-2 sm:border-dashed sm:px-6 sm:py-2.5 sm:text-xs sm:tracking-[.22em]" data-cap-tanpa-bayar>Tanpa bayar di muka</span>
            </div>
            <ol class="m-0 mt-6 grid list-none gap-5 p-0 sm:mt-7 md:grid-cols-3">
                @foreach ([
                    ['formulir', 'Isi formulir', 'Pilih tanggal, jam, dan jumlah peserta. Gratis, tanpa bayar di muka.'],
                    ['telepon', 'Kami hubungi Anda', 'Manager kami menghubungi Anda lewat WhatsApp paling lambat 3×24 jam untuk menyepakati harga.'],
                    ['centang', 'Bayar uang muka', 'Setelah disetujui, bayar uang muka '.\App\Services\Layanan\AulaService::PERSEN_UANG_MUKA.'%. Tautan pembayaran kami kirim ke WhatsApp Anda.'],
                ] as $i => [$ikon, $judul, $isi])
                    {{-- HP: langkah bernomor tegak (lingkaran 32px + garis penghubung); sm ke atas kartu seperti semula --}}
                    <li class="wt-card relative overflow-hidden p-6 max-sm:grid max-sm:grid-cols-[32px_minmax(0,1fr)] max-sm:gap-x-3.5 max-sm:overflow-visible max-sm:rounded-none max-sm:border-0 max-sm:bg-transparent max-sm:p-0 sm:p-7" data-langkah="{{ $i + 1 }}">
                        <span @class(['relative z-[1] row-span-2 flex h-8 w-8 items-center justify-center rounded-full font-display text-[13px] font-bold sm:hidden',
                                      'bg-clay-500 text-cream-50' => $loop->first, 'border border-sand-300 bg-cream-50 text-clay-600' => ! $loop->first]) aria-hidden="true">{{ $i + 1 }}</span>
                        @unless ($loop->last)<span class="absolute -bottom-5 left-[15.5px] top-8 w-px bg-sand-300/70 sm:hidden" aria-hidden="true"></span>@endunless
                        <span class="pointer-events-none absolute right-5 top-1 font-display text-[88px] font-extrabold leading-none text-cream-200 max-sm:hidden sm:text-[104px]" aria-hidden="true">{{ $i + 1 }}</span>
                        <span class="relative flex h-12 w-12 items-center justify-center rounded-lg bg-brown-900 text-cream-50 max-sm:hidden" aria-hidden="true"><x-tamu.ikon :nama="$ikon" ukuran="20" /></span>
                        <h3 class="relative mb-0 mt-8 font-display text-[19px] font-bold text-ink-900 max-sm:col-start-2 max-sm:mt-1 max-sm:text-[15px] max-sm:leading-snug"><span class="sr-only">Langkah {{ $i + 1 }}: </span>{{ $judul }}</h3>
                        <p class="relative mb-0 mt-2 text-sm leading-relaxed text-ink-500 max-sm:col-start-2 max-sm:mt-1 max-sm:text-[13px]">{{ $isi }}</p>
                    </li>
                @endforeach
            </ol>

            {{-- Ketentuan sewa aula (satu sumber: KetentuanReservasi::aula) --}}
            <div class="wt-card mt-5 p-5 sm:p-7" data-ketentuan-aula x-data="{ buka: 0 }">
                <div class="wt-eyebrow">Ketentuan</div>
                <h3 class="mb-0 mt-2 font-display text-[18px] font-extrabold leading-tight text-brown-900 sm:text-[20px]">Yang perlu Anda ketahui</h3>
                <dl class="m-0 mt-4 flex flex-col divide-y divide-cream-300">
                    @foreach (\App\Support\KetentuanReservasi::aula() as $p)
                        <div class="grid gap-1 py-3 first:pt-0 last:pb-0 max-sm:gap-0 max-sm:py-1 max-sm:first:pt-0 max-sm:last:pb-0 sm:grid-cols-[180px_1fr] sm:gap-4">
                            <dt class="text-[13px] font-bold text-ink-900">
                                {{-- Tombol asli di HP; di sm ke atas tampil sebagai teks biasa (tidak bisa diklik, isi selalu tampil) --}}
                                <button type="button" id="ketentuan-aula-{{ $loop->index }}" aria-controls="isi-ketentuan-aula-{{ $loop->index }}"
                                        @click="buka = buka === {{ $loop->index }} ? null : {{ $loop->index }}" :aria-expanded="buka === {{ $loop->index }}" aria-expanded="{{ $loop->first ? 'true' : 'false' }}"
                                        class="flex w-full items-center justify-between gap-3 border-0 bg-transparent p-0 text-left font-bold text-inherit max-sm:min-h-11 sm:pointer-events-none sm:block">
                                    <span class="min-w-0">{{ $p['judul'] }}</span>
                                    <span class="flex h-7 w-7 flex-none items-center justify-center rounded-full border border-cream-400 text-clay-500 sm:hidden" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M5 12h14"/><path d="M12 5v14" class="origin-center transition-transform [transform-box:fill-box] duration-300" :class="buka === {{ $loop->index }} && 'scale-y-0'"/></svg></span>
                                </button>
                            </dt>
                            <dd id="isi-ketentuan-aula-{{ $loop->index }}" x-show="buka === {{ $loop->index }}" class="m-0 text-sm leading-relaxed text-ink-900 max-sm:pb-3 sm:!block">{{ $p['teks'] }}</dd>
                        </div>
                    @endforeach
                </dl>
                <a href="{{ route('ketentuan') }}#aula" class="wt-sentuh mt-4 inline-block text-[13px] font-semibold text-clay-600">Lihat semua ketentuan</a>
            </div>
        </section>
    </div>

    {{-- Pita ajakan penutup selebar halaman --}}
    <section class="bg-brown-900" aria-labelledby="judul-ajakan-aula" data-ajakan-aula>
        <div class="wt-container flex max-w-[1180px] flex-col items-start gap-6 py-10 sm:py-14 md:flex-row md:items-center md:justify-between">
            <div>
                <h2 id="judul-ajakan-aula" class="m-0 font-display text-[20px] font-extrabold leading-tight text-cream-50 sm:text-[32px]">Sudah punya tanggal acara?</h2>
                <p class="mb-0 mt-2 text-[15px] text-[rgba(242,235,220,.8)]">Ajukan sekarang. Staf kami akan segera menghubungi Anda.</p>
            </div>
            <div class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row md:flex-none">
                <a href="{{ route('aula.ajukan') }}"{!! \App\Livewire\Tamu\SewaAula::klikMasuk() !!} class="inline-flex h-12 items-center justify-center whitespace-nowrap rounded bg-clay-500 px-8 font-display text-xs font-bold uppercase tracking-[.18em] text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline">Ajukan sewa</a>
                <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="inline-flex h-12 items-center justify-center gap-2.5 whitespace-nowrap rounded border border-[rgba(242,235,220,.38)] px-6 text-sm font-semibold text-cream-50 hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50 hover:no-underline">
                    <img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="18" height="18">Tanya lewat WhatsApp
                </a>
            </div>
        </div>
    </section>

    {{-- HP: bilah bawah muncul setelah tombol "Ajukan sewa" di kartu harga lewat, hilang lagi saat pita penutup terlihat --}}
    @if (($tarif['min'] ?? 0) > 0)
        <x-tamu.bilah-bawah label="Sewa aula · mulai" :nilai="$rp($tarif['min']).' / hari'" :href="route('aula.ajukan')" tombol="Ajukan"
                            pemicu="[data-ajukan-atas]" penutup="[data-ajakan-aula]" :atribut-tombol="\App\Livewire\Tamu\SewaAula::klikMasuk()" />
    @endif
</div>
</x-layouts.guest>
