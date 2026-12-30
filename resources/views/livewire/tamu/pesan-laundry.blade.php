@php
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $galat = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    $tanyaWa = 'https://wa.me/'.($wisma['whatsapp'] ?? '').'?text='.rawurlencode('Halo Wisma Trans, saya ingin bertanya tentang layanan laundry.');
    $menginap = $jenis === 'menginap';
    // Laundry hanya untuk reservasi yang sedang menginap; terkonfirmasi (pra-pesan) diterima tetapi belum bisa memesan
    $bisaKirim = ! $menginap || ($res && $res['tahap'] === 'menginap');
    // Nomor kamar terpilih untuk kotak di luar jam ("Kamar 205 · Deluxe" menjadi "205")
    $kamarDipilih = $res ? collect($res['kamar'])->firstWhere('id', (int) $kamar) : null;
    $nomorKamar = $kamarDipilih && preg_match('/^Kamar (\S+)/u', $kamarDipilih['label'], $m) ? $m[1] : null;
@endphp

{{-- Halaman formulir pemesanan laundry; harga dan alur ada di halaman /laundry (tamu.laundry) --}}
<div class="animate-wt-masuk">
    <x-tamu.kepala-halaman judul="Pesan Laundry" gambar="ds/img/laundry.jpg"
                           teks="Tamu menginap cukup memilih kamar, lalu petugas kami mengambil cucian. Tamu dari luar mengisi nama dan nomor WhatsApp, lalu mengantar cucian ke resepsionis.">
        <a href="{{ route('laundry') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-sm border border-[rgba(242,235,220,.38)] px-6 font-display text-xs font-semibold uppercase tracking-[.16em] text-cream-50 hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50 hover:no-underline">
            <x-tamu.ikon nama="kiri" ukuran="16" />Info laundry
        </a>
        <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="inline-flex h-11 items-center justify-center gap-2.5 rounded-sm border border-[rgba(242,235,220,.38)] px-6 font-display text-xs font-semibold uppercase tracking-[.16em] text-cream-50 hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50 hover:no-underline">
            <img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="16" height="16" class="brightness-0 invert">Tanya lewat WhatsApp
        </a>
    </x-tamu.kepala-halaman>

    <div class="wt-container max-w-[1120px] py-10 sm:py-14">
        {{-- Ringkasan tarif --}}
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 rounded-lg border border-cream-300 bg-cream-50 px-5 py-3.5 text-sm" data-ringkasan-laundry>
            <span><strong class="font-semibold">{{ $layanan?->name ?? 'Laundry kiloan' }}</strong>
                <span class="text-ink-500">· {{ $rp($layanan?->price) }}/kg · minimal {{ $minKg }} kg · selesai dalam 24 jam</span></span>
            <a href="{{ route('laundry') }}" class="wt-sentuh text-[13px] font-semibold text-olive-600">Lihat cara pesan</a>
        </div>

        {{-- Formulir --}}
        {{-- Tamu belum masuk ditawari masuk/daftar (pop-up x-tawaran-akun) saat mulai mengisi, sebelum ada isian yang bisa hilang --}}
        <form id="pesan-laundry" wire:submit="kirim" class="wt-card mt-6 scroll-mt-24 overflow-hidden" novalidate
              @guest x-data @focusin.once="$dispatch('tawar-akun', { varian: $wire.jenis === 'menginap' ? 'menginap' : 'luar' })" @endguest>
            <div class="border-b border-cream-300 bg-cream-100 px-5 py-4 sm:px-6">
                <h2 class="m-0 font-display text-[15px] font-extrabold uppercase tracking-[.06em]">Pesan laundry</h2>
                <div class="mt-3 wt-geser inline-flex max-w-full rounded-lg border border-cream-300 bg-cream-50 p-0.5" role="tablist" aria-label="Jenis tamu">
                    @foreach (['menginap' => 'Tamu menginap', 'luar' => 'Tamu dari luar'] as $v => $l)
                        <button type="button" wire:click="$set('jenis', '{{ $v }}')" role="tab" aria-selected="{{ $jenis === $v ? 'true' : 'false' }}"
                                @class(['h-9 rounded-md border-0 px-4 text-[13px] font-semibold transition-colors',
                                    'bg-brown-800 text-cream-50' => $jenis === $v, 'bg-transparent text-ink-500 hover:text-ink-900' => $jenis !== $v])>{{ $l }}</button>
                    @endforeach
                </div>
                <p class="mb-0 mt-2 text-xs leading-relaxed text-ink-500" data-keterangan-jenis>{{ $jenis === 'menginap' ? 'Petugas kami mengambil cucian ke kamar Anda. Tagihannya bisa digabung ke tagihan kamar.' : 'Antar cucian ke resepsionis. Anda membayar setelah cucian ditimbang.' }}</p>
            </div>

            <div class="grid gap-6 p-5 sm:p-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <div class="flex min-w-0 flex-col gap-4">
                    @if ($menginap)
                        @error('akses')<p class="m-0 rounded-md bg-[rgba(212,81,74,.08)] px-3.5 py-2.5 text-[13px] font-medium text-status-dirty" role="alert" data-akses-galat>{{ $message }}</p>@enderror
                        @if ($aksesInfo)
                            {{-- Reservasi dari tautan yang belum terkonfirmasi atau sudah selesai/batal --}}
                            <p class="m-0 rounded-md bg-cream-200 px-3.5 py-2.5 text-[13px] text-ink-900" data-akses-info>{{ $aksesInfo }}</p>
                        @endif
                        @if (! $daftar)
                            {{-- Belum ada reservasi aktif di session atau akun: isian token reservasi --}}
                            <div data-isian-token>
                                <label class="wt-field-label mb-1.5 block" for="token-laundry">Token reservasi <x-tanda-wajib /></label>
                                <div class="flex gap-2">
                                    <input id="token-laundry" type="text" wire:model="token" wire:keydown.enter.prevent="cekToken" maxlength="12" autocomplete="off" autocapitalize="characters" spellcheck="false"
                                           placeholder="Misalnya H3ET-867W" aria-required="true" class="wt-input h-11 min-w-0 flex-1 uppercase tracking-[.08em] placeholder:normal-case placeholder:tracking-normal {{ $galat('token') }}">
                                    <button type="button" wire:click="cekToken" wire:loading.attr="disabled" wire:target="cekToken" class="h-11 flex-none rounded border-0 bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900 disabled:opacity-70">Cek</button>
                                </div>
                                @error('token')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
                                <p class="mb-0 mt-1.5 text-xs leading-snug text-ink-500">{{ \App\Services\Reservasi\AksesReservasi::TANPA_AKSES }} Lupa token? <a href="{{ $urlCekPesanan }}" class="font-semibold text-clay-600 hover:underline">Cek Pesanan</a></p>
                            </div>
                        @else
                            @if (count($daftar) > 1)
                                {{-- Akun dengan beberapa reservasi aktif: pilih reservasi dulu --}}
                                <fieldset class="m-0 min-w-0 border-0 p-0" data-pilih-reservasi>
                                    <legend class="wt-field-label mb-2 p-0">Pilih reservasi</legend>
                                    <div class="flex flex-col gap-1.5">
                                        @foreach ($daftar as $d)
                                            <button type="button" wire:key="rsv-{{ $d['kode'] }}" wire:click="pilihReservasi('{{ $d['kode'] }}')" aria-pressed="{{ $reservasiKode === $d['kode'] ? 'true' : 'false' }}"
                                                    @class(['flex items-center justify-between gap-3 rounded-lg border px-3.5 py-2.5 text-left text-[13px]',
                                                        'border-brown-800 bg-cream-200' => $reservasiKode === $d['kode'], 'border-cream-300 bg-cream-50 hover:bg-cream-200' => $reservasiKode !== $d['kode']])>
                                                <span class="font-semibold tabular-nums">{{ $d['kode'] }}</span>
                                                <span class="text-ink-500">{{ $d['tanggal'] }} · {{ $d['status'] }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </fieldset>
                            @endif
                            @if ($res)
                                {{-- Ringkasan reservasi terpilih --}}
                                <div class="rounded-lg border border-[rgba(92,158,103,.4)] bg-[rgba(92,158,103,.06)] px-3.5 py-3" data-ringkasan-reservasi>
                                    <div class="flex items-start justify-between gap-3">
                                        <div class="min-w-0">
                                            <div class="text-sm font-semibold tabular-nums text-ink-900">{{ $res['kode'] }} · {{ $res['nama'] }}</div>
                                            <div class="text-xs text-ink-500">{{ $res['tanggal'] }}</div>
                                            <div @class(['mt-1 text-xs font-semibold', 'text-[#7A520C]' => $res['tahap'] !== 'menginap', 'text-status-available' => $res['tahap'] === 'menginap'])>{{ $res['status'] }}</div>
                                        </div>
                                        @if ($res['sesi'])
                                            <button type="button" wire:click="gantiToken" class="wt-sentuh flex-none border-0 bg-transparent p-0 text-xs font-semibold text-clay-600 hover:underline" data-ganti-token>Ganti token</button>
                                        @endif
                                    </div>
                                </div>
                            @endif
                            @if ($res && $res['perluHp'] && $res['tahap'] === 'menginap')
                                {{-- Lewat token: konfirmasi nomor WhatsApp pemesan sekali (AksesReservasi::verifikasiHp) --}}
                                <div class="flex flex-col gap-1.5" data-verifikasi-hp>
                                    <label class="wt-field-label block" for="hp-pemesan">{{ \App\Services\Reservasi\AksesReservasi::MINTA_HP }} <x-tanda-wajib /></label>
                                        <div class="flex gap-2">
                                            <input id="hp-pemesan" type="tel" inputmode="tel" wire:model="hpPemesan" wire:keydown.enter.prevent="verifikasiHp" maxlength="20" autocomplete="tel" placeholder="08xxxxxxxxxx"
                                                   aria-required="true" @class(['wt-input min-w-0 flex-1', 'is-invalid' => $errors->has('hpPemesan')])>
                                            <button type="button" wire:click="verifikasiHp" wire:loading.attr="disabled" wire:target="verifikasiHp" class="h-10 pointer-coarse:h-11 flex-none rounded-lg border-0 bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900 disabled:opacity-60">Konfirmasi</button>
                                        </div>
                                    @error('hpPemesan')<span class="flex text-xs font-medium text-status-dirty" role="alert" data-error data-galat-hp>{{ $message }}</span>@enderror
                                    @if ($res['petunjukHp'])<p class="m-0 text-xs text-ink-500">Nomor pemesan: <span class="tabular-nums">{{ $res['petunjukHp'] }}</span></p>@endif
                                </div>
                            @elseif ($res && $res['tahap'] !== 'menginap')
                                <p class="m-0 rounded-md bg-cream-200 px-3.5 py-2.5 text-[13px] text-ink-900" data-laundry-nanti>{{ \App\Services\Reservasi\AksesReservasi::LAUNDRY_NANTI }}</p>
                            @elseif ($res)
                            <fieldset class="m-0 min-w-0 border-0 p-0" data-pilih-kamar>
                                <legend class="mb-2 flex w-full items-baseline justify-between gap-3 p-0">
                                    <span class="wt-field-label">Kamar <x-tanda-wajib /></span>
                                </legend>
                                <div class="flex flex-col gap-1.5">
                                    @foreach ($res['kamar'] as $k)
                                        <label wire:key="km-{{ $k['id'] }}" class="flex cursor-pointer items-center gap-2.5 rounded-lg border border-cream-300 bg-cream-50 px-3.5 py-2.5 text-[13px] hover:border-brown-800 has-[:checked]:border-brown-800 has-[:checked]:bg-cream-200">
                                            <input type="radio" wire:model="kamar" value="{{ $k['id'] }}" aria-required="true" class="accent-brown-800">
                                            <span class="font-semibold">{{ $k['label'] }}</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('kamar')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
                            </fieldset>
                            <fieldset class="m-0 min-w-0 border-0 p-0">
                                <legend class="wt-field-label mb-2 p-0">Pembayaran <x-tanda-wajib /></legend>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach (['kamar' => ['Gabung ke tagihan kamar', 'Dibayar saat check-out'], 'sekarang' => ['Bayar setelah ditimbang', 'QRIS, virtual account, atau tunai']] as $v => [$l, $k])
                                        <label class="flex cursor-pointer items-start gap-2.5 rounded-lg border border-cream-300 bg-cream-50 px-3.5 py-3 hover:border-brown-800 has-[:checked]:border-brown-800 has-[:checked]:bg-cream-200">
                                            <input type="radio" wire:model="tagih" value="{{ $v }}" aria-required="true" class="mt-1 accent-brown-800">
                                            <span><span class="block text-sm font-semibold">{{ $l }}</span><span class="block text-xs text-ink-500">{{ $k }}</span></span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            <p class="m-0 rounded-md bg-cream-200 px-3.5 py-2.5 text-[13px]">Petugas kami mengambil cucian ke kamar Anda setelah pesanan diterima.</p>
                            @if ($luarJam)
                                <p class="m-0 rounded-md border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3.5 py-2.5 text-[13px] text-[#7A520C]" data-info-luar-jam>{{ \App\Support\InfoLaundry::teksLuarJam(true, $nomorKamar) }}</p>
                            @endif
                            @endif
                            @if (! $res)
                                @error('kamar')<span class="flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
                            @endif
                        @endif
                    @else
                        @foreach ([
                            ['nama', 'Nama', 'text', 'name', 'Nama Anda'],
                            ['hp', 'Nomor WhatsApp', 'tel', 'tel', '08xxxxxxxxxx'],
                            ['email', 'Email', 'email', 'email', 'Untuk bukti pembayaran'],
                        ] as [$f, $label, $type, $auto, $ph])
                            <label class="block">
                                <span class="wt-field-label mb-1.5 block">{{ $label }} <x-tanda-wajib /></span>
                                <input type="{{ $type }}" wire:model="{{ $f }}" autocomplete="{{ $auto }}" placeholder="{{ $ph }}" aria-required="true" class="wt-input h-11 {{ $galat($f) }}">
                                @error($f)<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
                                @if ($f === 'email')<span class="mt-1.5 block text-xs leading-snug text-ink-500" data-bantuan-email>Bukti pemesanan dan tagihan kami kirim ke email ini.</span>@endif
                            </label>
                        @endforeach
                        <p class="m-0 rounded-md bg-cream-200 px-3.5 py-2.5 text-[13px]">Antar cucian ke resepsionis Wisma Trans. Kami menimbang cucian Anda, lalu mengirim tagihan dan tautan pembayaran ke WhatsApp Anda. Cucian kami kerjakan setelah tagihan dibayar.</p>
                        @if ($luarJam)
                                <p class="m-0 rounded-md border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3.5 py-2.5 text-[13px] text-[#7A520C]" data-info-luar-jam>{{ \App\Support\InfoLaundry::teksLuarJam(false) }}</p>
                        @endif
                    @endif
                </div>

                <div class="flex min-w-0 flex-col gap-4">
                    {{-- Label sebaris dengan isian berat: ruang untuk kotak perkiraan, supaya tinggi card tidak bertambah --}}
                    <label class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5">
                        <span class="wt-field-label">Perkiraan berat</span>
                        <div class="relative w-[140px] flex-none">
                            <input type="text" inputmode="decimal" wire:model="perkiraan" placeholder="Opsional" aria-label="Perkiraan berat dalam kg (opsional)" class="wt-input h-11 pr-10 {{ $galat('perkiraan') }}">
                            <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-sm text-ink-500">kg</span>
                        </div>
                        {{-- Pesan galat berat tampil (merah) di baris 1 kotak perkiraan; di sini hanya untuk pembaca layar, supaya tinggi tetap --}}
                        @error('perkiraan')<span class="{{ $ketentuan ? 'sr-only' : 'flex w-full text-xs font-medium text-status-dirty' }}" role="alert" data-error>{{ $message }}</span>@enderror
                    </label>
                    @if ($ketentuan)
                        {{-- Perkiraan biaya dihitung di browser dari $wire.perkiraan (wire:model, tanpa request setiap ketik) dengan rumus
                             LaundryService::hitung: berat dibulatkan 0,1 kg, ditagih minimal; harga dan minimum dari server --}}
                        {{-- Tinggi tetap dua baris di semua kondisi (kosong, sah, di bawah minimum, tidak sah) dan kedua tab: kedua baris
                             selalu dirender dan isinya diganti x-text, tanpa elemen yang muncul/hilang dan tanpa transisi tinggi,
                             supaya card dan tombol kirim tidak bergeser saat berat diketik atau dihapus --}}
                        @php
                            $kgTeks = fn ($n) => \App\Services\Layanan\LaundryService::kg((float) $n);
                            $teksHarga = 'Harga '.$rp($ketentuan['harga']).'/kg · minimal '.$kgTeks($ketentuan['min']);
                            $teksMinimal = 'Dihitung minimal '.$kgTeks($ketentuan['min']).' × '.$rp($ketentuan['harga']).'/kg';
                            $baris1Awal = match (true) {
                                $perkiraanAwal === null => $teksHarga,
                                $perkiraanAwal['minimum'] => $teksMinimal,
                                default => $kgTeks($perkiraanAwal['berat']).' × '.$rp($ketentuan['harga']).'/kg',
                            };
                        @endphp
                        <div class="-mt-3 flex h-[60px] flex-col justify-center gap-1 rounded-md bg-[rgba(181,113,74,.08)] px-3.5 text-xs" aria-live="polite" data-perkiraan-biaya
                             x-data="{
                                 harga: {{ $ketentuan['harga'] }}, min: {{ $ketentuan['min'] }}, maks: {{ $ketentuan['maks'] }},
                                 get isian() { return String($wire.perkiraan ?? '').trim(); },
                                 get angka() { const s = this.isian.replace(',', '.'); return /^\d+(\.\d+)?$/.test(s) ? parseFloat(s) : NaN; },
                                 get kosong() { return this.isian === '' || this.angka === 0; },
                                 get berat() { return Math.round(this.angka * 10) / 10; },
                                 get sah() { return ! this.kosong && ! isNaN(this.angka) && this.angka >= 0.1 && this.angka <= this.maks; },
                                 get ditagih() { return Math.max(this.min, this.berat); },
                                 rp(n) { return 'Rp' + Math.round(n).toLocaleString('id-ID'); },
                                 kg(n) { return n.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' kg'; },
                                 get baris1() {
                                     if (this.kosong) return @js($teksHarga);
                                     if (! this.sah) return @js(\App\Livewire\Tamu\PesanLaundry::GALAT_BERAT);
                                     return this.berat < this.min ? @js($teksMinimal) : this.kg(this.berat) + ' × ' + this.rp(this.harga) + '/kg';
                                 },
                             }">
                            {{-- Baris 1: harga dan minimal / rincian berat × harga / pesan berat tidak sah (merah) --}}
                            <div class="truncate whitespace-nowrap leading-4 tabular-nums" data-rincian-perkiraan
                                 :class="! kosong && ! sah ? 'font-medium text-status-dirty' : 'text-ink-500'" x-text="baris1">{{ $baris1Awal }}</div>
                            {{-- Baris 2: total; tanda pisah bila berat kosong atau tidak sah. Keterangan "hanya perkiraan" di tooltip ikon info --}}
                            <div class="flex min-w-0 items-center justify-between gap-2">
                                <div class="truncate whitespace-nowrap font-display text-[15px] font-extrabold leading-[22px] tabular-nums text-clay-600" data-total-perkiraan>
                                    Perkiraan biaya <span x-text="sah ? rp(ditagih * harga) : '–'">{{ $perkiraanAwal ? $rp($perkiraanAwal['subtotal']) : '–' }}</span>
                                </div>
                                <span class="group relative flex-none" x-data="{ buka: false }" @click.outside="buka = false" @keydown.escape="buka = false">
                                    <button type="button" @click="buka = ! buka" :aria-expanded="buka" class="flex h-6 w-6 pointer-coarse:-m-2.5 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full border-0 bg-transparent p-0 text-ink-500 hover:text-clay-600 focus-visible:ring-2 focus-visible:ring-clay-500"
                                            aria-label="Ini hanya perkiraan. Tagihan akhir mengikuti hasil timbang." data-info-perkiraan>
                                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/></svg>
                                    </button>
                                    {{-- hidden group-hover:block: tooltip tersembunyi tidak ikut melebarkan halaman; tampil saat disentuh/fokus di ponsel --}}
                                    <span role="tooltip" class="absolute bottom-full right-0 z-10 mb-1.5 hidden w-[210px] rounded-md bg-brown-900 px-3 py-2 text-[11px] leading-snug text-cream-50 shadow-wt-xs group-hover:block group-focus-within:block" :class="buka && '!block'">Ini hanya perkiraan. Tagihan akhir mengikuti hasil timbang.</span>
                                </span>
                            </div>
                        </div>
                    @endif
                    <label class="block">
                        {{-- Penghitung karakter sebaris dengan label, supaya kolom kanan tidak lebih tinggi dari kolom kiri --}}
                        <span class="mb-1.5 flex items-baseline justify-between gap-3">
                            <span class="wt-field-label">Catatan (opsional)</span>
                            <x-hitung-karakter untuk="laundry-catatan" maks="200" />
                        </span>
                        <textarea id="laundry-catatan" wire:model="catatan" rows="3" maxlength="200" placeholder="Permintaan khusus untuk cucian Anda" class="wt-input {{ $galat('catatan') }}"></textarea>
                        @error('catatan')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
                    </label>
                    <x-jebakan wire />
                    <x-galat-isian nama="aksi" class="!mt-0" />
                    @error('layanan')<p class="m-0 text-sm font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                    {{-- Laundry yang dibayar online setelah ditimbang wajib masuk saat dipesan (WajibMasukBayar), supaya pesanan
                         terhubung ke akun; tagihkan ke kamar tetap tanpa akun --}}
                    <div class="mt-auto flex flex-col" x-data="{ get wajibMasuk() { return @js(auth()->guest()) && (@js(! $menginap) || $wire.tagih === 'sekarang'); } }">
                        @guest
                            <x-masuk-bayar x-show="wajibMasuk" @class(['hidden' => $menginap && $tagih !== 'sekarang']) :kembali="route('laundry.pesan', ['jenis' => $jenis])" />
                        @endguest
                        <button type="submit" x-show="!wajibMasuk" wire:loading.attr="disabled" @disabled(! $bisaKirim) data-kirim-laundry
                                @class(['h-12 rounded border-0 bg-clay-500 font-display text-[13px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-60', 'hidden' => auth()->guest() && (! $menginap || $tagih === 'sekarang')])>
                            <span wire:loading.remove wire:target="kirim">Pesan sekarang</span>
                            <span wire:loading wire:target="kirim">Mengirim…</span>
                        </button>
                    </div>
                </div>
            </div>
        </form>
    </div>
    <x-tawaran-akun kunci="wt.laundry.tanpa-akun" :varian="[
        'menginap' => ['manfaat' => [
                ['Kamar langsung dikenali', 'Kamar Anda tampil otomatis, tanpa perlu membuka tautan reservasi.'],
                ['Status laundry terpantau', 'Pengambilan, penimbangan, sampai selesai tampil di menu Pesanan saya.'],
            ], 'lanjut' => 'Lanjutkan sebagai tamu', 'ingat' => true, 'catatan' => 'Sebaiknya masuk sebelum mengisi formulir agar isian tidak perlu diulang.'],
        'luar' => ['manfaat' => [
                ['Data pemesan terisi otomatis', 'Nama, nomor WhatsApp, dan email tidak perlu diketik ulang.'],
                ['Status laundry terpantau', 'Penimbangan, tagihan, hingga selesai tampil di menu Pesanan saya.'],
            ], 'lanjut' => 'Lanjutkan sebagai tamu', 'ingat' => true, 'catatan' => 'Sebaiknya masuk sebelum mengisi formulir agar isian tidak perlu diulang.'],
    ]" />
</div>
