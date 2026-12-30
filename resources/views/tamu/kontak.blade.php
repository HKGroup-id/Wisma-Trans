@php
    use App\Models\Setting;

    $wa = fn (string $teks) => 'https://wa.me/'.($wisma['whatsapp'] ?? '').'?text='.rawurlencode($teks);
    $jam = fn (string $kunci, string $bawaan) => str_replace(':', '.', substr((string) Setting::get($kunci, $bawaan), 0, 5));
    // [judul, pesan pembuka WhatsApp, ikon x-tamu.ikon]
    $topik = [
        ['Reservasi kamar', 'Halo Wisma Trans, saya ingin bertanya tentang reservasi kamar.', 'kasur'],
        ['Sewa aula', 'Halo Wisma Trans, saya ingin bertanya tentang sewa aula.', 'aula'],
        ['Restoran', 'Halo Wisma Trans, saya ingin bertanya tentang menu restoran.', 'makanan'],
        ['Laundry', 'Halo Wisma Trans, saya ingin bertanya tentang layanan laundry.', 'laundry'],
        ['Instansi / rombongan', 'Halo Wisma Trans, saya ingin bertanya tentang reservasi untuk instansi.', 'gedung'],
        ['Lainnya', 'Halo Wisma Trans, saya ingin bertanya.', 'tanya'],
    ];
    $pesanUmum = 'Halo Wisma Trans, saya ingin bertanya.';
    $alamatSatuBaris = implode(', ', $wisma['alamat'] ?? []);
    $telepon = $wisma['telepon'] ?? '';
    // Media sosial dari $wisma: hanya yang tautannya ada
    $sosial = collect([['instagram', 'Instagram', '@'], ['facebook', 'Facebook', '']])
        ->filter(fn ($p) => filled($wisma[$p[0]] ?? null))
        ->map(fn ($p) => ['url' => $wisma[$p[0]], 'nama' => $p[1], 'ikon' => asset('ds/icons/'.$p[0].'.svg'),
            'akun' => ($jalur = trim((string) parse_url($wisma[$p[0]], PHP_URL_PATH), '/')) !== '' ? $p[2].$jalur : null])
        ->values();
    // Pintasan: [label, keterangan, rute, ikon]
    $pintasan = [
        ['Pesan kamar', 'Cek kamar kosong, lalu pesan online', route('kamar'), 'kasur'],
        ['Pengajuan instansi', 'Reservasi rombongan dari kantor', route('instansi'), 'gedung'],
        ['Sewa aula', 'Tarif dan pengajuan jadwal', route('aula'), 'aula'],
        auth()->check() ? ['Pesanan saya', 'Semua pesanan di akun Anda', route('pesanan'), 'tas'] : ['Cek pesanan', 'Pakai kode pesanan dan nomor WhatsApp', route('cek'), 'cari'],
    ];
    $fokus = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-clay-500';
    $alis = 'wt-eyebrow flex items-center gap-3';
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $hargaLaundry = \App\Models\Service::where('category', 'laundry')->where('is_active', true)->value('price');
    // [kategori, pertanyaan, jawaban]; angka aturan dibaca dari pengaturan
    $tanya = [
        ['Menginap', 'Jam berapa check-in dan check-out?', 'Check-in mulai pukul '.$jam('check_in_time', '14:00').' WITA, check-out paling lambat pukul '.$jam('check_out_time', '12:00').' WITA. Terlambat keluar dikenai biaya '.$rp(Setting::get('late_checkout_fee', 250000)).'.'],
        ['Pembayaran', 'Berapa uang muka reservasi online?', Setting::get('dp_min_percent', 50).'% dari total kamar, dibayar dalam '.Setting::get('dp_due_hours', 24).' jam setelah memesan. Sisanya dibayar di resepsionis saat check-out (tunai, transfer bank, QRIS, atau kartu debit/kredit).'],
        ['Pembayaran', 'Metode pembayaran apa saja yang bisa dipakai?', 'Pembayaran online lewat QRIS atau virtual account BCA, BNI, BRI, Mandiri, dan Permata. Di resepsionis, Anda juga bisa membayar tunai.'],
        ['Menginap', 'Bagaimana jika saya batal atau ingin mengubah tanggal?', \App\Services\Reservasi\ReservasiService::teksAturanUmum().' Batas lengkap dengan hari, tanggal, dan jam tertulis di halaman reservasi Anda.'],
        ['Menginap', 'Apakah harus punya akun untuk memesan?', 'Ya, untuk memesan kamar secara online Anda perlu masuk atau daftar akun tamu. Melihat kamar dan harga tetap bisa tanpa akun. Semua pesanan tersimpan di Pesanan saya, dan konfirmasinya juga dikirim ke WhatsApp.'],
        ['Layanan', 'Berapa tarif laundry?', ($hargaLaundry ? $rp($hargaLaundry).' per kg, ' : '').'minimal '.\App\Services\Layanan\LaundryService::MIN_KG.' kg per pesanan, selesai dalam 24 jam. Tamu menginap cukup memesan dari kamar; cucian kami ambil ke kamar.'],
        ['Layanan', 'Berapa harga sewa aula?', 'Harga sewa disesuaikan dengan tanggal, durasi, dan kebutuhan acara. Ajukan jadwal lewat halaman Sewa aula, lalu staf kami menghubungi Anda untuk membicarakannya.'],
        ['Instansi', 'Bisa memesan untuk kantor atau rombongan?', 'Bisa. Ajukan lewat halaman Pengajuan instansi. Tidak perlu uang muka online; tagihan dikirim ke instansi sesuai skema yang disepakati.'],
    ];
    // Chip saringan dengan jumlah pertanyaan, dan nomor urut tiap pertanyaan di "Semua" dan di kategorinya (dari $tanya)
    $jumlahKategori = ['Semua' => count($tanya)] + collect($tanya)->countBy(0)->all();
    $urutKategori = [];
    $nomorTanya = array_map(function ($t) use (&$urutKategori) {
        $urutKategori[$t[0]] = ($urutKategori[$t[0]] ?? 0) + 1;

        return $urutKategori[$t[0]];
    }, $tanya);
    // Bahan saringan Alpine: kategori dan teks cari (pertanyaan + jawaban, huruf kecil)
    $bahanTanya = array_map(fn ($t) => [$t[0], mb_strtolower($t[1].' '.$t[2])], $tanya);
@endphp

{{-- Kontak (acuan tata letak docs/mockup/kontak-final.png): bagian atas dengan jendela chat topik WhatsApp, peta lebar dengan
     kartu Datang langsung, Tanya jawab (saring kategori + cari), lalu pita Pintasan. Data dari $wisma dan pengaturan. --}}
<x-layouts.guest title="Kontak">
<div class="animate-wt-masuk">
    <div class="wt-container flex max-w-[1180px] flex-col gap-14 pb-16 pt-10 sm:gap-20 sm:pb-20 sm:pt-14">
        {{-- 1. Bagian atas: teks di kiri, jendela chat di kanan --}}
        <section class="grid items-center gap-10 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] lg:gap-14" aria-labelledby="judul-kontak" data-atas-kontak>
            <div class="min-w-0">
                <div class="{{ $alis }}"><span class="h-px w-7 flex-none bg-clay-500" aria-hidden="true"></span>Kontak</div>
                <h1 id="judul-kontak" class="mb-0 mt-4 font-display text-[29px] font-extrabold leading-[1.08] tracking-[-.01em] text-ink-900 sm:text-[48px] lg:text-[52px]">
                    Butuh bantuan?<br><span class="text-clay-500">Chat saja kami.</span>
                </h1>
                <p class="mb-0 mt-5 max-w-[520px] text-[15px] leading-relaxed text-ink-500 sm:text-base">Pilih topik pertanyaan di <span class="hidden lg:inline">samping</span><span class="lg:hidden">bawah</span>, pesan pembukanya langsung terisi di WhatsApp. Resepsionis kami siap membalas 24 jam.</p>

                <dl class="m-0 mt-6 grid w-full max-w-full grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1fr)] divide-x sm:mt-7 sm:inline-flex sm:w-auto divide-cream-300 overflow-hidden rounded-lg border border-cream-300 bg-cream-50" data-jam-kontak>
                    @foreach ([['Resepsionis', '24 jam'], ['Check-in', $jam('check_in_time', '14:00')], ['Check-out', $jam('check_out_time', '12:00')]] as [$label, $nilai])
                        <div class="flex min-w-0 flex-col px-3 py-3 sm:px-6">
                            <dt class="whitespace-nowrap font-display text-[10px] font-semibold uppercase tracking-[.1em] text-ink-500 sm:tracking-[.18em]">{{ $label }}</dt>
                            <dd class="m-0 mt-1 whitespace-nowrap font-display text-[16px] font-extrabold tabular-nums text-ink-900 sm:text-[20px]" data-jam="{{ $label }}">{{ $nilai }}</dd>
                        </div>
                    @endforeach
                </dl>

                <div class="mt-6 flex flex-wrap items-center gap-x-4 gap-y-3 max-sm:mt-4 max-sm:flex-nowrap max-sm:gap-x-2.5">
                    <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-ink-500 max-sm:relative max-sm:grid max-sm:h-12 max-sm:min-w-0 max-sm:flex-1 max-sm:grid-cols-[auto_minmax(0,1fr)] max-sm:content-center max-sm:gap-x-3 max-sm:gap-y-0 max-sm:rounded-lg max-sm:border max-sm:border-cream-300 max-sm:bg-cream-50 max-sm:px-3.5">
                        <x-tamu.ikon nama="telepon" ukuran="16" class="text-clay-600 max-sm:row-span-2" />
                        <span class="max-sm:truncate max-sm:text-[11px] max-sm:leading-tight">Lebih suka telepon?</span>
                        <a href="tel:{{ preg_replace('/\D/', '', $telepon) }}" data-aksi-telepon data-nomor-telepon
                           class="font-display font-extrabold tabular-nums text-ink-900 pointer-coarse:py-3 underline decoration-clay-500 decoration-2 underline-offset-4 hover:text-clay-600 max-sm:truncate max-sm:text-[14px] max-sm:leading-tight max-sm:no-underline max-sm:after:absolute max-sm:after:inset-0 max-sm:after:rounded-lg max-sm:pointer-coarse:py-0 {{ $fokus }}">{{ $telepon }}</a>
                    </div>
                    @if ($sosial->isNotEmpty())
                        <span class="hidden h-6 w-px bg-cream-400 sm:block" aria-hidden="true"></span>
                        <div class="flex flex-none items-center gap-2">
                            @foreach ($sosial as $s)
                                <a href="{{ $s['url'] }}" target="_blank" rel="noopener" data-sosial="{{ $s['nama'] }}" aria-label="{{ $s['nama'] }}{{ $s['akun'] ? ' '.$s['akun'] : '' }}" title="{{ $s['nama'] }}{{ $s['akun'] ? ' '.$s['akun'] : '' }}"
                                   class="flex h-11 w-11 items-center justify-center rounded-full border border-cream-400 bg-cream-50 hover:border-clay-500 {{ $fokus }}">
                                    <img src="{{ $s['ikon'] }}" alt="" width="17" height="17" class="brightness-0 opacity-70">
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            {{-- Jendela chat: klik topik hanya mengganti pilihan dan pratinjau. Tanpa JavaScript, tiap topik langsung membuka WhatsApp. --}}
            <section class="min-w-0 overflow-hidden rounded-2xl border border-cream-300 bg-cream-50 shadow-wt-lg" aria-labelledby="judul-chat"
                     x-data="{ pilih: 0, topik: @js(array_map(fn ($t) => [$t[1], $wa($t[1])], $topik)) }" data-chat-kontak>
                <div class="flex items-center gap-3 bg-brown-900 px-5 py-4 text-cream-50 sm:px-6">
                    <span class="flex h-11 w-11 flex-none items-center justify-center rounded-full bg-clay-500 font-display text-sm font-extrabold" aria-hidden="true">WT</span>
                    <div class="min-w-0">
                        <h2 id="judul-chat" class="m-0 truncate text-[15px] font-semibold">Resepsionis {{ $wisma['nama'] ?? 'Wisma Trans' }}</h2>
                        <p class="m-0 mt-0.5 flex items-center gap-1.5 text-xs text-sand-300"><span class="h-2 w-2 rounded-full bg-[#25A244]" aria-hidden="true"></span>Online 24 jam</p>
                    </div>
                </div>

                <div class="px-4 pb-5 pt-5 sm:px-6" style="background-image: repeating-linear-gradient(135deg, rgba(62,42,28,.035) 0 1px, transparent 1px 14px)">
                    <div class="max-w-[85%] rounded-xl rounded-tl-sm bg-white px-4 py-3 text-sm leading-relaxed text-ink-900 shadow-wt-sm">
                        Halo, selamat datang di Wisma Trans! Ada yang bisa kami bantu? Silakan pilih topiknya.
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-2" role="group" aria-label="Topik pertanyaan">
                        @foreach ($topik as $i => [$judul, $teks, $ikon])
                            <a href="{{ $wa($teks) }}" target="_blank" rel="noopener" data-topik-wa="{{ $judul }}"
                               @click.prevent="pilih = {{ $i }}" :aria-current="pilih === {{ $i }} ? 'true' : null" :data-aktif="pilih === {{ $i }}" @if ($i === 0) data-aktif @endif
                               class="flex min-h-11 min-w-0 items-center gap-2 rounded-full border border-cream-300 bg-white px-3 py-2 text-[13px] sm:gap-2.5 sm:px-4 font-semibold text-clay-600 transition-colors hover:border-clay-500 hover:no-underline data-[aktif]:border-clay-500 data-[aktif]:bg-clay-500 data-[aktif]:text-white {{ $fokus }}">
                                <x-tamu.ikon :nama="$ikon" ukuran="16" />
                                <span class="min-w-0 flex-1 truncate max-sm:whitespace-normal max-sm:leading-tight">{{ $judul }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>

                <div class="flex flex-col gap-3 border-t border-cream-300 px-4 py-4 sm:flex-row sm:items-center sm:px-6">
                    <div class="min-w-0 flex-1 rounded-lg border border-dashed border-cream-400 px-3.5 py-2.5" data-pratinjau-pesan>
                        <div class="font-display text-[10.5px] font-semibold uppercase tracking-[.18em] text-ink-500 sm:text-[9px]">Pesan yang akan terkirim</div>
                        <p class="m-0 mt-1 text-[13px] italic leading-snug text-ink-900" x-text="'“' + topik[pilih][0] + '”'">“{{ $topik[0][1] }}”</p>
                    </div>
                    <a href="{{ $wa($topik[0][1]) }}" :href="topik[pilih][1]" target="_blank" rel="noopener" data-aksi-whatsapp
                       class="inline-flex min-h-12 flex-none items-center justify-center gap-2 rounded-full bg-[#25A244] px-5 text-sm font-bold text-white hover:bg-[#1f8c3a] hover:text-white hover:no-underline {{ $fokus }}">
                        <img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="18" height="18" class="brightness-0 invert">Buka WhatsApp
                    </a>
                </div>
            </section>
        </section>

        {{-- 2. Peta lebar. iframe mengisi bingkai (absolute inset-0); tanpa alamat tampil pengganti dengan pin dan tombol Maps.
             Desktop: kartu di kanan peta; HP: satu kartu cokelat, peta di atas dengan pil "Buka di Maps", isi di bawah. --}}
        <section class="relative overflow-hidden rounded-2xl border border-cream-300 max-md:mx-0.5 max-md:rounded-[22px] max-md:border-0 max-md:bg-brown-900 max-md:shadow-[0_16px_34px_rgba(43,29,20,.18)]" aria-label="Lokasi" data-lokasi-kontak>
            <div class="relative h-[220px] overflow-hidden bg-cream-200 md:h-[320px] lg:h-[420px]" data-bingkai-peta>
                @if (filled($alamatSatuBaris))
                    <iframe title="Peta lokasi Wisma Trans" src="https://www.google.com/maps?q={{ rawurlencode('Wisma Trans, '.$alamatSatuBaris) }}&output=embed"
                            class="absolute inset-0 block h-full w-full border-0" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
                    @if (filled($wisma['maps'] ?? null))
                        <a href="{{ $wisma['maps'] }}" target="_blank" rel="noopener" data-buka-maps
                           class="absolute right-3 top-3 z-[1] inline-flex h-[30px] items-center rounded-full bg-[rgba(255,253,246,.95)] px-3 text-xs font-semibold text-brown-950 shadow-[0_4px_10px_rgba(0,0,0,.12)] before:absolute before:-inset-[7px] before:content-[''] hover:bg-[#FFFDF6] hover:text-brown-950 hover:no-underline md:hidden {{ $fokus }}">
                            Buka di Maps <span aria-hidden="true" class="ml-1">↗</span>
                        </a>
                    @endif
                @else
                    <div class="absolute inset-0 flex flex-col items-center justify-center gap-4 bg-[#EDE5D6]" data-peta-pengganti>
                        <span class="flex h-12 w-12 items-center justify-center rounded-full bg-[#B5714A] text-[#FFFDF6] shadow-[0_6px_14px_rgba(181,113,74,.35)]" aria-hidden="true"><x-tamu.ikon nama="pin" ukuran="22" /></span>
                        @if (filled($wisma['maps'] ?? null))
                            <a href="{{ $wisma['maps'] }}" target="_blank" rel="noopener" data-buka-maps
                               class="inline-flex h-11 items-center rounded-full bg-[#FFFDF6] px-5 text-[13px] font-semibold text-brown-950 shadow-[0_4px_10px_rgba(0,0,0,.12)] hover:text-brown-950 hover:no-underline {{ $fokus }}">Buka di Maps <span aria-hidden="true" class="ml-1">↗</span></a>
                        @endif
                    </div>
                @endif
            </div>
            <div class="bg-brown-900 p-6 text-cream-50 max-md:!px-5 max-md:!pb-5 max-md:!pt-[18px] max-md:text-[#FFFDF6] sm:p-7 lg:absolute lg:right-6 lg:top-1/2 lg:w-[340px] lg:-translate-y-1/2 lg:rounded-2xl lg:bg-brown-900/95 lg:shadow-wt-lg" data-kartu-peta
                 x-data="{ disalin: false, salin() { navigator.clipboard?.writeText(@js($alamatSatuBaris)).then(() => { this.disalin = true; setTimeout(() => this.disalin = false, 2000); }); } }">
                <div class="font-display text-[11px] font-semibold uppercase tracking-[.2em] text-sand-300 max-md:text-[9.5px] max-md:font-bold max-md:tracking-[.22em] max-sm:text-[10.5px] max-md:text-[#E2B48A]">Datang langsung</div>
                <h2 class="m-0 mt-2 font-display text-[22px] font-extrabold max-md:mt-1.5 max-md:text-[19px]">{{ $wisma['nama'] ?? 'Wisma Trans' }} Malili</h2>
                <address class="mt-2 text-sm not-italic leading-relaxed text-[rgba(242,235,220,.82)] max-md:mt-1.5 max-md:text-[13px] max-md:leading-[1.55] max-md:text-[rgba(242,235,220,.72)]">{{ $alamatSatuBaris }}</address>
                <div class="mt-5 flex flex-col gap-2.5 max-md:mt-4 max-md:grid max-md:grid-cols-2 max-md:gap-[10px]">
                    @if (filled($wisma['maps'] ?? null))
                        <a href="{{ $wisma['maps'] }}" target="_blank" rel="noopener" data-petunjuk-arah
                           class="inline-flex min-h-12 items-center justify-center gap-2 whitespace-nowrap rounded-lg bg-clay-500 px-3 text-sm font-semibold text-cream-50 sm:px-5 hover:bg-clay-600 hover:text-cream-50 hover:no-underline max-md:h-[46px] max-md:min-h-0 max-md:gap-1.5 max-md:rounded-full max-md:bg-[#E2B48A] max-md:!px-2 max-md:text-[13px] max-md:font-bold max-md:text-brown-950 max-md:hover:bg-[#EBC39D] max-md:hover:text-brown-950 {{ $fokus }}">
                            <x-tamu.ikon nama="navigasi" ukuran="16" class="max-md:h-[15px] max-md:w-[15px]" />Petunjuk arah
                        </a>
                    @endif
                    <button type="button" @click="salin()" data-salin-alamat
                            class="inline-flex min-h-12 items-center justify-center rounded-lg border border-[rgba(242,235,220,.35)] bg-transparent px-3 text-sm whitespace-nowrap sm:px-5 {{ filled($wisma['maps'] ?? null) ? '' : 'max-md:col-span-2' }} font-semibold text-cream-50 hover:bg-[rgba(242,235,220,.08)] max-md:h-[46px] max-md:min-h-0 max-md:gap-1.5 max-md:rounded-full max-md:border-[rgba(242,235,220,.24)] max-md:!px-2 max-md:text-[13px] max-md:text-[#FFFDF6] {{ $fokus }}">
                        <x-tamu.ikon nama="salin" ukuran="15" class="md:hidden" /><span x-text="disalin ? 'Alamat disalin' : 'Salin alamat'" aria-live="polite">Salin alamat</span>
                    </button>
                </div>
            </div>
        </section>

        {{-- 3. Tanya jawab: chip kategori + cari, kartu 2 kolom. Angka dari pengaturan sistem. --}}
        <section aria-labelledby="judul-tanya" x-data="saringTanya(@js($bahanTanya))" data-tanya-kontak>
            <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <div class="{{ $alis }}"><span class="h-px w-7 flex-none bg-clay-500" aria-hidden="true"></span>Tanya jawab</div>
                    <h2 id="judul-tanya" class="mb-0 mt-2 font-display text-[26px] font-extrabold leading-tight text-ink-900 sm:text-[32px]">Pertanyaan yang sering ditanyakan</h2>
                </div>
                <div class="relative w-full lg:w-[380px]">
                    <label for="cari-tanya" class="sr-only">Cari pertanyaan</label>
                    <x-tamu.ikon nama="cari" ukuran="17" class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-ink-500" />
                    <input id="cari-tanya" type="search" x-model="cari" placeholder="Cari pertanyaan…" autocomplete="off" data-cari-tanya
                           class="h-12 w-full rounded-lg border border-cream-300 bg-cream-50 pl-11 pr-4 text-base text-ink-900 placeholder:text-ink-500 focus:border-clay-500 focus:outline-none sm:text-sm">
                </div>
            </div>

            <div class="-mx-4 mt-6 flex gap-2 overflow-x-auto px-4 pb-1 [scrollbar-width:none] sm:mx-0 sm:flex-wrap sm:px-0 [&::-webkit-scrollbar]:hidden" role="group" aria-label="Saring pertanyaan" data-chip-tanya>
                @foreach ($jumlahKategori as $k => $n)
                    <button type="button" @click="kategori = @js($k)" :aria-pressed="(kategori === @js($k)).toString()" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"
                            :data-aktif="kategori === @js($k)" @if ($loop->first) data-aktif @endif
                            data-kategori-chip="{{ $k }}" data-jumlah="{{ $n }}"
                            class="flex-none rounded-full border border-cream-400 bg-cream-50 px-4 py-2 pointer-coarse:min-h-11 text-[13px] font-semibold text-brown-800 transition-colors hover:border-clay-500 data-[aktif]:border-brown-900 data-[aktif]:bg-brown-900 data-[aktif]:text-cream-50 {{ $fokus }}">
                        {{ $k }}<span class="ml-1.5 text-[11px] tabular-nums opacity-60">{{ $n }}</span>
                    </button>
                @endforeach
            </div>

            <ul class="m-0 mt-5 grid list-none items-start gap-3 p-0 lg:grid-cols-2" data-daftar-tanya>
                @foreach ($tanya as $i => [$kat, $q, $a])
                    <li x-show="cocok({{ $i }})" data-kategori="{{ $kat }}" data-nomor-semua="{{ $i + 1 }}" data-nomor-kategori="{{ $nomorTanya[$i] }}"
                        :data-buka="buka === {{ $i }}" @if ($i === 0) data-buka @endif
                        class="group rounded-xl border border-cream-300 bg-cream-50 transition-colors data-[buka]:border-sand-300 data-[buka]:bg-white">
                        <h3 class="m-0">
                            <button type="button" id="tanya-{{ $i }}" @click="buka = buka === {{ $i }} ? null : {{ $i }}" :aria-expanded="(buka === {{ $i }}).toString()" aria-expanded="{{ $i === 0 ? 'true' : 'false' }}" aria-controls="jawab-{{ $i }}"
                                    class="flex w-full items-start gap-3.5 rounded-xl border-0 bg-transparent px-4 py-3.5 text-left focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-clay-500 sm:px-6 sm:py-5">
                                <span class="flex-none pt-0.5 font-display text-[13px] font-extrabold tabular-nums text-sand-300 max-sm:text-clay-500" x-text="nomor({{ $i + 1 }}, {{ $nomorTanya[$i] }})" data-nomor-tanya>{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-[15px] font-semibold leading-snug text-ink-900">{{ $q }}</span>
                                    <span class="mt-2 block font-display text-[10.5px] font-semibold uppercase tracking-[.18em] text-clay-600 sm:text-[10px]" data-label-kategori>{{ $kat }}</span>
                                </span>
                                <span class="flex h-8 w-8 flex-none items-center justify-center rounded-full border border-cream-400 text-brown-800 transition-colors group-data-[buka]:border-clay-500 group-data-[buka]:bg-clay-500 group-data-[buka]:text-cream-50" aria-hidden="true">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M5 12h14"/><path d="M12 5v14" x-show="buka !== {{ $i }}" @if ($i === 0) style="display: none" @endif/></svg>
                                </span>
                            </button>
                        </h3>
                        <div id="jawab-{{ $i }}" role="region" aria-labelledby="tanya-{{ $i }}" x-show="buka === {{ $i }}" @if ($i !== 0) x-cloak inert @endif :inert="buka !== {{ $i }}">
                            <p class="m-0 px-4 pb-5 pl-[3.1rem] text-sm leading-relaxed text-ink-500 sm:px-6 sm:pb-6 sm:pl-[3.6rem]">{{ $a }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div x-show="kosong" x-cloak class="mt-3 rounded-xl border border-dashed border-cream-400 px-6 py-8 text-center" data-tanya-kosong>
                <p class="m-0 text-[15px] font-semibold text-ink-900">Belum ada jawaban untuk itu.</p>
                <a href="{{ $wa($pesanUmum) }}" target="_blank" rel="noopener" class="mt-2 inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-clay-600 hover:text-clay-500 {{ $fokus }}">
                    <x-tamu.ikon nama="whatsapp" ukuran="18" />Tanya resepsionis di WhatsApp
                </a>
            </div>
        </section>

        {{-- 4. Pintasan: pita cokelat gelap --}}
        <section class="grid overflow-hidden rounded-2xl bg-brown-900 sm:rounded-3xl text-cream-50 lg:grid-cols-[1.15fr_repeat(4,minmax(0,1fr))]" aria-labelledby="judul-pintasan" data-pintasan-kontak>
            <div class="p-5 sm:px-8 sm:pb-2 sm:pt-7 lg:py-8">
                <h2 id="judul-pintasan" class="m-0 font-display text-[22px] font-extrabold leading-tight">Mau langsung urus sendiri?</h2>
                <p class="m-0 mt-1.5 text-[13px] text-[rgba(242,235,220,.7)]">Pintasan ke halaman lain</p>
            </div>
            <ul class="m-0 grid list-none grid-cols-2 p-0 lg:col-span-4 lg:grid-cols-4">
                @foreach ($pintasan as [$label, $ket, $url, $ikon])
                    <li class="border-[rgba(242,235,220,.14)] max-lg:border-t max-lg:odd:border-r lg:border-l">
                        <a href="{{ $url }}" data-pintasan="{{ $label }}"{!! $url === route('instansi') ? \App\Support\MasukInstansi::klik() : '' !!}
                           class="group flex h-full flex-col p-4 text-cream-50 sm:px-7 sm:py-6 hover:bg-[rgba(242,235,220,.05)] hover:text-cream-50 hover:no-underline lg:py-8 {{ $fokus }}">
                            <x-tamu.ikon :nama="$ikon" ukuran="18" class="text-sand-300" />
                            <span class="mt-4 flex items-center justify-between gap-2 text-[15px] font-semibold">{{ $label }}<x-tamu.ikon nama="kanan" ukuran="15" class="text-[rgba(242,235,220,.7)] transition-transform group-hover:translate-x-0.5" /></span>
                            <span class="mt-1 text-xs leading-snug text-[rgba(242,235,220,.65)]">{{ $ket }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    {{-- HP: bilah "Chat resepsionis" muncul setelah jendela chat lewat dari layar --}}
    <x-tamu.bilah-bawah pemicu="[data-chat-kontak]">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex h-10 w-10 flex-none items-center justify-center rounded-full bg-clay-500 font-display text-[13px] font-extrabold text-cream-50" aria-hidden="true">WT</span>
            <div class="min-w-0">
                <div class="truncate text-[14px] font-semibold text-cream-50">Chat resepsionis</div>
                <div class="mt-0.5 flex items-center gap-1.5 text-[11px] text-sand-300"><span class="h-1.5 w-1.5 flex-none rounded-full bg-[#25A244]" aria-hidden="true"></span>Online 24 jam</div>
            </div>
        </div>
        <a href="{{ $wa($pesanUmum) }}" target="_blank" rel="noopener"
           class="inline-flex h-11 flex-none items-center gap-2 rounded-full bg-[#25A244] px-4 text-sm font-bold text-white hover:bg-[#1f8c3a] hover:text-white hover:no-underline {{ $fokus }}">
            <img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="16" height="16" class="brightness-0 invert">WhatsApp
        </a>
    </x-tamu.bilah-bawah>
</div>

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        /*
         * Saringan Tanya jawab. butir = [kategori, teks pertanyaan + jawaban huruf kecil] per pertanyaan.
         * Tampil bila cocok dengan chip aktif DAN memuat kata yang dicari (tanpa membedakan huruf besar/kecil).
         */
        Alpine.data('saringTanya', (butir) => ({
            butir,
            buka: 0,
            kategori: 'Semua',
            cari: '',
            cocok(i) {
                const [kat, teks] = this.butir[i];
                const kata = this.cari.trim().toLowerCase();
                return (this.kategori === 'Semua' || this.kategori === kat) && (kata === '' || teks.includes(kata));
            },
            get kosong() { return !this.butir.some((_, i) => this.cocok(i)); },
            nomor(semua, perKategori) { return String(this.kategori === 'Semua' ? semua : perKategori).padStart(2, '0'); },
        }));
    });
</script>
@endpush
</x-layouts.guest>
