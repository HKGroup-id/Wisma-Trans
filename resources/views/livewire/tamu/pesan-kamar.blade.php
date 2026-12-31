@php
    use App\Models\Room;
    use App\Services\Keuangan\PembayaranMidtrans;
    use App\Services\Reservasi\ReservasiService;
    use App\Support\PilihanKamar;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $kolomGalat = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    // Atribut isian yang galat: aria-invalid dan aria-describedby ke pesan x-galat-isian ("galat-{nama}"), ditambah id keterangan lain
    $ariaGalat = fn ($f, ?string $keterangan = null) => new \Illuminate\View\ComponentAttributeBag(array_filter([
        'aria-invalid' => $errors->has($f) ? 'true' : null,
        'aria-describedby' => trim(($errors->has($f) ? 'galat-'.$f : '').' '.$keterangan) ?: null,
    ]));
    // Ringkasan galat di dekat tombol bayar, urut sesuai letaknya di halaman
    $labelGalat = ['nama' => 'Nama lengkap', 'hp' => 'Nomor WhatsApp', 'email' => 'Email', 'permintaan' => 'Permintaan khusus',
        'tambahan' => 'Tambahan per kamar', 'metode' => 'Metode pembayaran', 'kamar' => 'Pilihan kamar', 'tanggal' => 'Tanggal menginap', 'aksi' => 'Pemesanan'];
    $daftarGalat = collect($labelGalat)->filter(fn ($l, $k) => $errors->has($k))
        ->merge(collect($errors->keys())->reject(fn ($k) => isset($labelGalat[$k]))->mapWithKeys(fn ($k) => [$k => ucfirst($k)]));
    // Nama metode terpilih di kartu pembayaran ("BCA Virtual Account")
    $namaMetode = collect(PembayaranMidtrans::METODE)->map(fn ($m) => $m[0])->all();
@endphp

<div class="wt-teks-ringkas wt-container animate-wt-masuk max-w-[1188px] py-8 sm:py-10">
    <a href="{{ $urlKembali }}" class="mb-4 inline-flex items-center gap-1.5 pointer-coarse:min-h-11 text-[13px] text-ink-500 hover:text-clay-600">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>Ubah pilihan kamar
    </a>

    <div class="font-display text-[11px] font-semibold uppercase tracking-[.22em] text-clay-600">Langkah 2 dari 3 · Data pemesan dan pembayaran</div>
    <h1 class="mb-0 mt-2 font-display text-[26px] font-extrabold uppercase leading-tight tracking-[.03em] sm:text-[32px]">Selesaikan pemesanan</h1>
    <p class="mb-0 mt-1.5 text-sm text-ink-500">Konfirmasi dan tautan cek pesanan dikirim ke WhatsApp Anda.</p>

    @if ($galat)
        <div class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-5 py-4" role="alert">
            <span class="text-sm text-ink-900">{{ $galat }}</span>
            <a href="{{ $urlKembali }}" class="wt-btn-outline h-9 px-4 text-xs !normal-case">Pilih ulang kamar</a>
        </div>
    @endif

    {{-- Reservasi dengan pilihan yang sama sudah dibuat dari peramban ini (misalnya kembali lewat tombol kembali):
         banner, bukan formulir yang siap dikirim ulang --}}
    @if ($sudahDibuat)
        <div class="mt-7 flex flex-col gap-4 rounded-xl border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.08)] p-5 sm:flex-row sm:items-center sm:p-6" role="status" data-sudah-dibuat>
            <span class="flex h-10 w-10 flex-none items-center justify-center rounded-full bg-status-available text-cream-50" aria-hidden="true"><x-tamu.ikon nama="cek" ukuran="20" /></span>
            <div class="min-w-0 flex-1">
                <p class="m-0 text-[15px] font-bold text-ink-900">Reservasi {{ $sudahDibuat['kode'] }} sudah dibuat.</p>
                <p class="mb-0 mt-0.5 text-sm text-ink-500">Lanjutkan pembayaran atau cek statusnya di halaman pesanan.</p>
            </div>
            <div class="flex flex-none flex-col gap-2 sm:items-end">
                <a href="{{ $sudahDibuat['url'] }}" class="wt-btn-primary h-11 px-5 text-xs tracking-[.08em]" data-lihat-status>Lihat status pesanan</a>
                <button type="button" wire:click="pesanLagi" class="border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 underline underline-offset-2 hover:text-clay-500">Pesan lagi dengan pilihan yang sama</button>
            </div>
        </div>
    @else
    {{-- Di bawah lg: tombol bayar menempel di bawah layar --}}
    <form wire:submit="pesan" @class(["mt-7 grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_380px] lg:gap-7", "max-lg:pb-24" => $daftarGalat->isEmpty(), "max-lg:pb-40" => $daftarGalat->isNotEmpty()]) novalidate>
        {{-- Kartu terpisah: Data pemesan (dengan permintaan khusus), Tambahan per kamar, Metode pembayaran --}}
        <div class="relative flex min-w-0 flex-col gap-[18px]">
            <x-jebakan wire />
            @if ($bukaMasuk)
                {{-- Tamu belum masuk: jendela masuk dibuka sekali saat halaman dimuat. Bila ditutup, halaman tetap bisa dilihat;
                     tombol Bayar uang muka membukanya lagi. setTimeout: menunggu jendela masuk di tata letak selesai disiapkan Alpine. --}}
                <div wire:ignore x-data x-init="setTimeout(() => $dispatch('buka-akun', @js($bukaMasuk)), 0)" data-buka-masuk-otomatis></div>
            @endif
            {{-- Data pemesan --}}
            <section class="wt-card rounded-xl p-5 sm:p-6" aria-labelledby="judul-pemesan">
                <h2 id="judul-pemesan" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.1em]">Data pemesan</h2>
                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                    @foreach ([
                        ['nama', 'Nama lengkap', 'text', 'name', 'Sesuai kartu identitas', 'sm:col-span-2'],
                        ['hp', 'Nomor WhatsApp', 'tel', 'tel', '08xxxxxxxxxx', ''],
                        ['email', 'Email', 'email', 'email', 'Untuk bukti pembayaran', ''],
                    ] as [$f, $label, $type, $auto, $ph, $kolom])
                        <label class="block {{ $kolom }}">
                            <span class="wt-field-label mb-1.5 block">{{ $label }} <x-tanda-wajib /></span>
                            {{-- Divalidasi ulang saat blur (PesanKamar::updated), jadi galatnya hilang begitu isian diperbaiki --}}
                            <input type="{{ $type }}" id="isian-{{ $f }}" wire:model.live.blur="{{ $f }}" autocomplete="{{ $auto }}" placeholder="{{ $ph }}"
                                   class="wt-input h-11 text-[15px] {{ $kolomGalat($f) }}" aria-required="true" {{ $ariaGalat($f, $f === 'email' ? 'bantuan-email' : null) }}>
                            <x-galat-isian :nama="$f" />
                            @if ($f === 'email')<span id="bantuan-email" class="mt-1.5 block text-xs leading-snug text-ink-500" data-bantuan-email>Bukti pemesanan dan nota dikirim ke email ini.</span>@endif
                        </label>
                    @endforeach
                </div>
                <label class="mt-5 block border-t border-cream-300 pt-5">
                    <span class="wt-field-label mb-1.5 block">Permintaan khusus (opsional)</span>
                    <textarea id="isian-permintaan" wire:model.live.blur="permintaan" rows="2" maxlength="500" placeholder="Permintaan khusus untuk kamar atau kedatangan Anda"
                              class="wt-input {{ $kolomGalat('permintaan') }}" {{ $ariaGalat('permintaan') }}></textarea>
                    <x-galat-isian nama="permintaan" />
                    <span class="mt-1.5 flex items-start justify-between gap-3 text-xs text-ink-500">
                        <span>Permintaan disesuaikan dengan ketersediaan saat check-in.</span>
                        <x-hitung-karakter untuk="isian-permintaan" maks="500" class="flex-none" />
                    </span>
                </label>
            </section>

            {{-- Tambahan per kamar (Extra bed, Sarapan tambahan); harga dan keterangan dari tabel services --}}
            @if (($layananTambahan['extra'] || $layananTambahan['sarapan']) && $kamar)
                <section class="wt-card rounded-xl p-5 sm:p-6" aria-labelledby="judul-tambahan" data-bagian-tambahan>
                    <div class="flex flex-wrap items-baseline justify-between gap-3">
                        <h2 id="judul-tambahan" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.1em]">Tambahan per kamar <span class="font-normal normal-case tracking-normal text-ink-500">(opsional)</span></h2>
                    </div>
                    <x-galat-isian nama="tambahan" />
                    <p class="mb-0 mt-1.5 text-xs leading-relaxed text-ink-500">Biaya tambahan ikut dihitung dalam total dan uang muka.</p>
                    <div class="mt-4 flex flex-col gap-3">
                        @foreach ($kamar as $k)
                            <x-tambahan-kamar :kunci="$k['no']" :judul="$k['tipe']->name.($k['kasur'] ? ' · '.Room::labelKasur($k['kasur']) : '')" :tipe="$k['tipe']" :pilih="$pilihanTambahan[$k['no']]"
                                              :kasur="$k['kasur']" :wajib="$k['wajib']" :dewasa="$k['dewasa']" :anak="$k['anak']" :layanan="$layananTambahan" :dipotong="$sarapanDipotong[$k['no']] ?? false" :subjudul="'Kamar '.$k['no'].' · '.PilihanKamar::teksTamu($k['dewasa'], $k['anak'])" wire:key="tambahan-{{ $k['no'] }}" />
                        @endforeach
                    </div>
                </section>
            @endif

            <section id="bagian-metode" class="wt-card scroll-mt-24 rounded-xl p-5 sm:p-6" aria-labelledby="judul-metode">
                <div class="flex flex-wrap items-baseline justify-between gap-3">
                    <h2 id="judul-metode" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.1em]">Metode pembayaran uang muka</h2>
                </div>
                <x-galat-isian nama="metode" />
                {{-- Accordion bersama (x-pilih-metode-bayar); isinya statis, jadi tidak ikut diperbarui Livewire --}}
                <div wire:ignore class="mt-3">
                    <x-pilih-metode-bayar wire="metode" :awal="$metode" id="metode-uang-muka"
                                          :catatan="$batasBayar ? ReservasiService::teksBatasBayar($batasBayar) : null" :catatan-midtrans="false" />
                </div>
            </section>
        </div>

        {{-- Ringkasan: kartu "Pesanan Anda" dan kartu pembayaran.
             Desktop: keduanya menempel di kolom kanan tanpa scroll sendiri. Layar lebih pendek dari 760px, atau isinya lebih tinggi
             dari layar: hanya kartu pembayaran yang menempel, kartu Pesanan Anda ikut bergulir. Di HP aside di bawah formulir, ditambah bar bawah. --}}
        <aside class="min-w-0 lg:self-stretch" aria-labelledby="judul-ringkasan" data-ringkasan-pesan
               x-data="{ muat: true, ukur() { const t = window.innerHeight, isi = [...this.$refs.isi.children].reduce((n, el) => n + el.offsetHeight, 14); this.muat = t >= 760 && isi <= t - 112; } }"
               x-init="ukur(); new ResizeObserver(() => ukur()).observe($refs.isi)" @resize.window.debounce.100ms="ukur()">
            <div x-ref="isi" class="flex flex-col gap-[14px]" :class="muat ? 'lg:sticky lg:top-24' : 'lg:h-full'">
                <section class="rounded-xl border border-cream-300 bg-cream-50" data-kartu-pesanan>
                    <div class="px-5 pb-3.5 pt-5">
                        <h2 id="judul-ringkasan" class="m-0 font-display text-[11px] font-semibold uppercase tracking-[.22em] text-clay-600">Pesanan Anda</h2>
                        @if ($cari->masuk && $cari->keluar)
                            <p class="mb-0 mt-2.5 text-[15px] font-bold leading-snug text-ink-900" data-tanggal-pesanan>
                                {{ $cari->masuk->translatedFormat('D, j M') }} <span class="font-normal text-ink-500" aria-label="sampai">→</span> {{ $cari->keluar->translatedFormat('D, j M') }} · {{ $malam }} malam
                            </p>
                        @endif
                        <p class="mb-0 mt-1 text-[13px] leading-snug text-ink-500">
                            {{ count($kamar) }} kamar · {{ PilihanKamar::teksTamu($jumlahTamu['dewasa'], $jumlahTamu['anak'], ', ') }} · check-in {{ ReservasiService::jamCheckIn() }} WITA
                        </p>
                        {{-- Rincian tamu per kamar (sama dengan kotak Tamu di halaman detail); hanya bila lebih dari 1 kamar --}}
                        @if (count($kamar) > 1)
                            <ul class="m-0 mt-1 flex list-none flex-col gap-0.5 p-0 text-xs leading-snug text-ink-500" data-rincian-tamu>
                                @foreach ($kamar as $k)
                                    <li>Kamar {{ $k['no'] }} · {{ PilihanKamar::teksTamu($k['dewasa'], $k['anak'], ', ') }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                    {{-- Satu baris per tipe; subtotal sudah termasuk extra bed dan sarapan tambahan tipe itu (rinciannya di modal) --}}
                    <ul class="m-0 flex list-none flex-col gap-3 border-t border-cream-300 px-5 py-3.5">
                        @foreach ($kelompok as $g)
                            <li class="flex items-start justify-between gap-3" data-tipe-pesanan>
                                <span class="min-w-0">
                                    <span class="block text-sm font-bold text-ink-900">{{ $g['tipe']->name }} × {{ $g['jumlah'] }}</span>
                                    <span class="mt-0.5 block text-xs leading-snug text-ink-500">{{ $g['kasur'] }} · sarapan {{ $g['sarapan'] }} orang</span>
                                </span>
                                <span class="flex-none text-sm font-semibold tabular-nums text-ink-900">{{ $rp($g['subtotal']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="px-5 pb-4">
                        <button type="button" @click="$dispatch('buka-modal', { id: 'pesan-detail', asal: $el })" aria-haspopup="dialog"
                                class="inline-flex items-center gap-0.5 border-0 bg-transparent p-0 pointer-coarse:min-h-11 text-[13px] font-semibold text-clay-600 hover:text-clay-500" data-lihat-detail>
                            Lihat detail menginap<x-tamu.ikon nama="kanan" ukuran="15" />
                        </button>
                    </div>
                    @if ($kebijakan)
                        @php $batal = $kebijakan['batal']; @endphp
                        <div @class(['flex items-start gap-2 rounded-b-xl border-t border-cream-300 bg-cream-150 px-5 py-3 text-[13px] leading-snug',
                                     'text-status-available' => ! $batal['lewat'], 'text-status-dirty' => $batal['lewat']]) data-baris-kebijakan>
                            <x-tamu.ikon :nama="$batal['lewat'] ? 'info' : 'cek'" ukuran="15" class="mt-px" />
                            <span class="min-w-0">
                                @if ($batal['lewat'])
                                    Uang muka tidak dapat dikembalikan bila dibatalkan
                                @elseif ($batal['gratis'])
                                    Batal gratis sampai {{ $batal['waktu'] }}
                                @else
                                    Batal sampai {{ $batal['waktu'] }}, uang muka kembali {{ $batal['persen'] }}%
                                @endif
                                ·
                                <button type="button" @click="$dispatch('buka-kebijakan', { id: 'pesan-menginap-kebijakan', asal: $el })" aria-haspopup="dialog"
                                        class="border-0 bg-transparent p-0 pointer-coarse:-my-3.5 pointer-coarse:py-3.5 text-[13px] font-semibold text-current underline underline-offset-2 hover:text-clay-600" data-buka-kebijakan>Kebijakan</button>
                            </span>
                        </div>
                    @endif
                    <p class="m-0 border-t border-cream-300 px-5 py-3 text-xs leading-relaxed text-ink-500" data-ketentuan-noshow>
                        Check-in mulai {{ \App\Services\Reservasi\ReservasiService::jamCheckIn() }}. Reservasi otomatis batal bila belum check-in sampai pukul {{ \App\Services\Reservasi\ReservasiService::jamCheckOut() }} sehari setelah tanggal kedatangan.
                        <a href="{{ route('ketentuan') }}#perorangan" target="_blank" rel="noopener" class="font-semibold text-clay-600 hover:text-clay-500" data-tautan-ketentuan>Ketentuan reservasi</a>
                    </p>
                </section>

                <section class="rounded-xl bg-brown-900 p-5 text-cream-50 shadow-[0_18px_36px_-20px_rgba(40,27,18,.65)]" :class="! muat && 'lg:sticky lg:top-24'"
                         aria-label="Pembayaran" data-bayar-ringkasan>
                    <dl class="m-0 flex flex-col gap-1.5 text-[13px]">
                        <div class="flex justify-between gap-3">
                            <dt class="text-[rgba(242,235,220,.72)]">Total menginap</dt>
                            <dd class="m-0 tabular-nums">{{ $rp($total) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-[rgba(242,235,220,.72)]">Sisa dibayar saat check-out</dt>
                            <dd class="m-0 tabular-nums">{{ $rp($total - $uangMuka) }}</dd>
                        </div>
                    </dl>
                    <div class="mt-3.5 flex items-end justify-between gap-3 border-t border-[rgba(242,235,220,.16)] pt-3.5">
                        <span class="min-w-0 pb-0.5 text-xs leading-snug text-sand-300">Bayar sekarang · uang muka {{ $persen }}%</span>
                        <span class="flex-none font-display text-2xl font-extrabold leading-none tabular-nums text-cream-50">{{ $rp($uangMuka) }}</span>
                    </div>

                    {{-- Metode terpilih di accordion; Ubah/Pilih menggulir ke accordion --}}
                    <div class="mt-4 flex items-center justify-between gap-3 rounded-lg bg-[rgba(242,235,220,.08)] px-3.5 py-2.5 text-[13px]" x-data="{ nama: @js($namaMetode) }" data-metode-terpilih>
                        <span class="min-w-0 truncate" :class="! nama[$wire.metode] && 'text-[rgba(242,235,220,.72)]'"
                              x-text="nama[$wire.metode] ?? 'Belum memilih metode pembayaran'">{{ $namaMetode[$metode] ?? 'Belum memilih metode pembayaran' }}</span>
                        <button type="button" @click="document.getElementById('bagian-metode').scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' })"
                                class="wt-sentuh pointer-coarse:-my-3 flex-none border-0 bg-transparent p-0 text-[13px] font-semibold text-sand-300 underline underline-offset-2 hover:text-cream-50"
                                x-text="nama[$wire.metode] ? 'Ubah' : 'Pilih'">{{ isset($namaMetode[$metode]) ? 'Ubah' : 'Pilih' }}</button>
                    </div>

                    {{-- Galat yang tidak terkait isian (kamar, tanggal) tampil di sini; galat isian lain di bawah isiannya.
                         Ringkasan galat di HP ada di bar bawah. --}}
                    @if ($daftarGalat->isNotEmpty())
                        <div @class(['mt-4 flex flex-col gap-2.5 rounded-lg bg-cream-50 p-2.5', 'max-lg:hidden' => ! $errors->hasAny(['kamar', 'tanggal', 'aksi'])])>
                            <x-galat-isian nama="kamar" class="!mt-0" />
                            <x-galat-isian nama="tanggal" class="!mt-0" />
                            <x-galat-isian nama="aksi" class="!mt-0" />
                            <x-ringkasan-galat :daftar="$daftarGalat" class="max-lg:hidden" />
                        </div>
                    @endif
                    {{-- Selalu dikirim (sama dengan bar bawah HP): server memeriksa semua isian termasuk metode, lalu gulir-ke-error.js menggulir ke galat pertama --}}
                    {{-- Label sama untuk semua tamu. Belum masuk (tautan langsung, sesi habis): masukDulu menyimpan isian lalu membuka
                         jendela masuk; reservasi tetap baru dibuat setelah masuk (WajibMasukBayar, diperiksa lagi di pesan()) --}}
                    <button @auth type="submit" @else type="button" wire:click="masukDulu" @endauth @disabled($galat) wire:loading.attr="disabled"
                            class="mt-4 h-[52px] w-full rounded-lg border-0 bg-clay-500 px-3 font-display text-sm font-bold uppercase tracking-[.1em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-60 max-lg:hidden" data-tombol-bayar>
                        <span wire:loading.remove wire:target="pesan,masukDulu">Bayar uang muka</span>
                        <span wire:loading wire:target="pesan,masukDulu">Memproses…</span>
                    </button>
                </section>
            </div>

            {{-- Modal: kartu Detail menginap lengkap dan rincian harga (harga kamar, extra bed, sarapan tambahan) --}}
            <x-modal-tamu id="pesan-detail" judul="Detail menginap" class="wt-teks-ringkas" data-modal-detail>
                <x-detail-menginap :kelompok="$detail" :masuk="$cari->masuk" :keluar="$cari->keluar" sarapan-pilih id="pesan-menginap" />
                <dl class="m-0 mt-5 flex flex-col gap-2 border-t border-cream-300 pt-4 text-sm" data-rincian-harga>
                    @foreach ($kelompok as $g)
                        <div class="flex justify-between gap-3" data-kelompok-kamar>
                            <dt class="text-ink-900">{{ $g['tipe']->name }} × {{ $g['jumlah'] }} · {{ $malam }} malam</dt>
                            <dd class="m-0 flex-none tabular-nums">{{ $rp((float) $g['tipe']->base_price * $g['jumlah'] * $malam) }}</dd>
                        </div>
                    @endforeach
                    @foreach ($rincianTambahan as $t)
                        <div class="flex justify-between gap-3" data-ringkasan-tambahan>
                            <dt class="text-ink-500">{{ $t['teks'] }}</dt>
                            <dd class="m-0 flex-none tabular-nums">{{ $rp($t['subtotal']) }}</dd>
                        </div>
                    @endforeach
                    <div class="mt-1 flex justify-between gap-3 border-t border-cream-300 pt-3 font-semibold">
                        <dt>Total menginap</dt>
                        <dd class="m-0 tabular-nums">{{ $rp($total) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3 font-semibold text-clay-600">
                        <dt>Bayar sekarang <span class="font-normal">(uang muka {{ $persen }}%)</span></dt>
                        <dd class="m-0 tabular-nums">{{ $rp($uangMuka) }}</dd>
                    </div>
                </dl>
            </x-modal-tamu>
            @if ($kebijakan)
                <x-modal-kebijakan :kebijakan="$kebijakan" id="pesan-menginap-kebijakan" />
            @endif
        </aside>

        {{-- Bar bawah (di bawah lg): uang muka dan tombol bayar selalu terlihat --}}
        <div class="fixed inset-x-0 bottom-0 z-30 border-t border-cream-300 bg-cream-50 px-4 pb-[max(12px,env(safe-area-inset-bottom))] pt-3 shadow-[0_-10px_28px_-14px_rgba(62,42,28,.35)] lg:hidden" data-bar-bayar>
            <x-ringkasan-galat :daftar="$daftarGalat" class="mx-auto mb-2.5 max-w-[720px]" />
            <div class="mx-auto flex max-w-[720px] items-center gap-3">
                <button type="button" @click="document.getElementById('judul-ringkasan').scrollIntoView({ behavior: 'smooth', block: 'start' })"
                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-left">
                    <span class="block text-[11px] text-ink-500">Uang muka {{ $persen }}% · <span class="underline underline-offset-2">rincian</span></span>
                    <span class="block truncate font-display text-lg font-extrabold tabular-nums text-clay-600">{{ $rp($uangMuka) }}</span>
                </button>
                {{-- Selalu dikirim: server memeriksa semua isian (termasuk metode bayar), lalu gulir-ke-error.js menggulir ke galat pertama --}}
                <button @auth type="submit" @else type="button" wire:click="masukDulu" @endauth @disabled($galat) wire:loading.attr="disabled"
                        class="h-12 flex-none rounded border-0 bg-clay-500 px-5 font-display text-[13px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-60" data-tombol-bayar-hp>
                    <span wire:loading.remove wire:target="pesan,masukDulu">Bayar uang muka</span>
                    <span wire:loading wire:target="pesan,masukDulu">Memproses…</span>
                </button>
            </div>
        </div>
    </form>
    @endif
</div>
