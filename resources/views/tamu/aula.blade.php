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
        <section class="grid items-center gap-12 lg:grid-cols-[minmax(0,.9fr)_minmax(0,1.1fr)] lg:gap-14" aria-labelledby="judul-aula" data-atas-aula>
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
                            <button type="button" @click="bukaLayar(0)" class="absolute bottom-5 right-5 rounded-full border-0 bg-[rgba(40,27,18,.78)] px-3.5 py-1.5 text-xs font-semibold text-cream-50 hover:bg-[rgba(40,27,18,.92)]" data-lihat-foto-aula>Lihat {{ count($foto) }} foto</button>
                        @else
                            <img src="{{ $tumpuk[0] }}" alt="{{ $utama?->name ?? 'Aula Wisma Trans' }}" class="h-full w-full rounded-lg object-cover">
                        @endif
                    </div>
                </div>
                {{-- Stiker kapasitas promosi (batas pemesanan tetap kolom capacity) --}}
                <div class="absolute -bottom-5 -left-3 z-30 flex h-[96px] w-[96px] flex-col items-center justify-center rounded-full border-4 border-cream-50 bg-brown-900 text-center shadow-wt-md sm:-left-6 sm:h-[124px] sm:w-[124px]" data-kapasitas-aula>
                    <span class="font-display text-[28px] font-extrabold leading-none text-sand-300 sm:text-[36px]">{{ Hall::KAPASITAS_PROMOSI }}</span>
                    <span class="mt-1 text-xs text-[rgba(242,235,220,.85)] sm:text-sm">orang</span>
                </div>
                @if ($foto)
                    {{-- Semua foto aula (termasuk foto ke-4 dan seterusnya) di galeri layar penuh --}}
                    <x-tamu.galeri-layar-penuh :tipe="$utama" :foto="$foto" />
                @endif
            </div>

            <div class="min-w-0">
                <div class="{{ $alis }}"><span class="h-px w-7 flex-none bg-clay-500" aria-hidden="true"></span>Sewa aula · Malili</div>
                <h1 id="judul-aula" class="mb-0 mt-4 font-display text-[34px] font-extrabold leading-[1.08] tracking-[-.01em] text-brown-900 sm:text-[46px] lg:text-[38px] xl:text-[44px]">
                    Ruang serbaguna,<br><span class="text-clay-500">siap untuk acara Anda.</span>
                </h1>
                <p class="mb-0 mt-5 max-w-[560px] text-[15px] leading-relaxed text-ink-500 sm:text-base">Rapat, pelatihan, syukuran, hingga acara keluarga di pusat kota Malili. Ajukan tanggal acara Anda, lalu staf kami akan menghubungi Anda.</p>

                {{-- Harga mulai dari Pengaturan (Hall::tarif) --}}
                <div class="mt-7 flex flex-col gap-4 rounded-xl border border-cream-300 bg-cream-50 p-5 sm:flex-row sm:items-center sm:justify-between sm:px-7 sm:py-6" data-tarif-aula data-harga-aula>
                    <div>
                        <div class="wt-micro-label">Mulai dari</div>
                        <div class="mt-1.5 flex items-baseline gap-1.5">
                            <span class="font-display text-[30px] font-extrabold leading-none tabular-nums text-clay-500 sm:text-[34px]">{{ $rp($tarif['min']) }}</span>
                            <span class="text-sm text-ink-500">/ hari</span>
                        </div>
                        <div class="mt-1.5 text-[13px] text-ink-500">{{ Str::ucfirst(Hall::KETERANGAN_HARGA) }}</div>
                    </div>
                    <a href="{{ route('aula.ajukan') }}"{!! \App\Livewire\Tamu\SewaAula::klikMasuk() !!} class="wt-btn-primary h-12 flex-none px-8 text-xs tracking-[.18em]">Ajukan sewa</a>
                </div>

                <ul class="m-0 mt-5 flex list-none flex-wrap gap-x-5 gap-y-2 p-0 text-[13px] text-ink-900" data-poin-aula>
                    @foreach (['Satu hari penuh', 'Tanpa uang muka saat mengajukan', 'Lunas paling lambat sehari sebelum acara'] as $poin)
                        <li class="flex items-center gap-1.5">{!! $centang !!}{{ $poin }}</li>
                    @endforeach
                </ul>
                <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="mt-6 inline-flex items-center gap-2.5 text-[15px] font-semibold text-clay-600 hover:text-clay-500">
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

        {{-- Pita fasilitas: yang termasuk (Hall::TERMASUK) dan yang belum (Hall::CATATAN_HARGA) --}}
        <section aria-label="Fasilitas aula" data-termasuk-aula>
            <ul class="m-0 grid list-none grid-cols-2 gap-px overflow-hidden rounded-2xl border border-cream-300 bg-cream-300 p-0 lg:grid-cols-[repeat(4,minmax(0,1fr))_minmax(0,1.7fr)]">
                @foreach (Hall::TERMASUK as $f)
                    @php $kecil = Str::lower($f); @endphp
                    <li class="flex items-center gap-3.5 bg-cream-50 p-5 sm:p-6">
                        <span class="flex h-11 w-11 flex-none items-center justify-center rounded-lg bg-cream-200 text-clay-600" aria-hidden="true">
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
                            <div class="mt-0.5 font-display text-[15px] font-bold leading-snug text-ink-900">{{ $f }}</div>
                        </div>
                    </li>
                @endforeach
                <li class="col-span-2 bg-cream-200 p-5 sm:p-6 lg:col-span-1" data-belum-termasuk-aula>
                    <div class="wt-micro-label text-clay-600">Belum termasuk</div>
                    {{-- Teks di-escape dulu; hanya kemunculan pertama "dekorasi" dan "konsumsi" (huruf kecil) yang ditebalkan --}}
                    <p class="mb-0 mt-1.5 text-[13px] leading-relaxed text-ink-900">{!! preg_replace('/\b(dekorasi|konsumsi)\b/u', '<strong class="font-semibold text-ink-900">$1</strong>', e(Hall::CATATAN_HARGA), 2) !!}</p>
                </li>
            </ul>
        </section>

        {{-- Cara sewa: tiga kartu langkah --}}
        <section aria-labelledby="judul-cara-sewa" data-cara-sewa>
            <div class="flex flex-col gap-5 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <div class="wt-eyebrow">Cara sewa</div>
                    <h2 id="judul-cara-sewa" class="mb-0 mt-2 font-display text-[26px] font-extrabold leading-tight text-brown-900 text-balance sm:text-[30px]">Ajukan dulu, bayar setelah harga disepakati</h2>
                </div>
                <span class="inline-flex -rotate-3 self-start rounded-full border-2 border-dashed border-clay-500 px-6 py-2.5 font-display text-xs font-bold uppercase tracking-[.22em] text-clay-600 sm:self-auto" data-cap-tanpa-bayar>Tanpa bayar di muka</span>
            </div>
            <ol class="m-0 mt-7 grid list-none gap-5 p-0 md:grid-cols-3">
                @foreach ([
                    ['formulir', 'Isi formulir', 'Pilih tanggal, jam, dan jumlah peserta. Gratis, tanpa bayar di muka.'],
                    ['telepon', 'Kami hubungi Anda', 'Manager kami menghubungi Anda lewat WhatsApp paling lambat 3×24 jam untuk menyepakati harga.'],
                    ['centang', 'Bayar uang muka', 'Setelah disetujui, bayar uang muka '.\App\Services\Layanan\AulaService::PERSEN_UANG_MUKA.'%. Tautan pembayaran kami kirim ke WhatsApp Anda.'],
                ] as $i => [$ikon, $judul, $isi])
                    <li class="wt-card relative overflow-hidden p-6 sm:p-7" data-langkah="{{ $i + 1 }}">
                        <span class="pointer-events-none absolute right-5 top-1 font-display text-[88px] font-extrabold leading-none text-cream-200 sm:text-[104px]" aria-hidden="true">{{ $i + 1 }}</span>
                        <span class="relative flex h-12 w-12 items-center justify-center rounded-lg bg-brown-900 text-cream-50" aria-hidden="true"><x-tamu.ikon :nama="$ikon" ukuran="20" /></span>
                        <h3 class="relative mb-0 mt-8 font-display text-[19px] font-bold text-ink-900"><span class="sr-only">Langkah {{ $i + 1 }}: </span>{{ $judul }}</h3>
                        <p class="relative mb-0 mt-2 text-sm leading-relaxed text-ink-500">{{ $isi }}</p>
                    </li>
                @endforeach
            </ol>

            {{-- Ketentuan sewa aula (satu sumber: KetentuanReservasi::aula) --}}
            <div class="wt-card mt-5 p-6 sm:p-7" data-ketentuan-aula>
                <div class="wt-eyebrow">Ketentuan</div>
                <h3 class="mb-0 mt-2 font-display text-[20px] font-extrabold leading-tight text-brown-900">Yang perlu Anda ketahui</h3>
                <dl class="m-0 mt-4 flex flex-col divide-y divide-cream-300">
                    @foreach (\App\Support\KetentuanReservasi::aula() as $p)
                        <div class="grid gap-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-[180px_1fr] sm:gap-4">
                            <dt class="text-[13px] font-bold text-ink-900">{{ $p['judul'] }}</dt>
                            <dd class="m-0 text-sm leading-relaxed text-ink-900">{{ $p['teks'] }}</dd>
                        </div>
                    @endforeach
                </dl>
                <a href="{{ route('ketentuan') }}#aula" class="mt-4 inline-block text-[13px] font-semibold text-clay-600">Lihat semua ketentuan</a>
            </div>
        </section>
    </div>

    {{-- Pita ajakan penutup selebar halaman --}}
    <section class="bg-brown-900" aria-labelledby="judul-ajakan-aula" data-ajakan-aula>
        <div class="wt-container flex max-w-[1180px] flex-col items-start gap-6 py-12 sm:py-14 md:flex-row md:items-center md:justify-between">
            <div>
                <h2 id="judul-ajakan-aula" class="m-0 font-display text-[26px] font-extrabold leading-tight text-cream-50 sm:text-[32px]">Sudah punya tanggal acara?</h2>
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
</div>
</x-layouts.guest>
