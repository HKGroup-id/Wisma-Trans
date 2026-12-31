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
    $kgTeks = fn ($n) => \App\Services\Layanan\LaundryService::kg((float) $n);
    $durasi = \App\Services\Layanan\LaundryService::JAM_PENGERJAAN.' jam';
    // Chip kartu layanan (harga, minimal, lama pengerjaan) dari ketentuan yang sama dengan perkiraan biaya
    $chip = array_values(array_filter([
        $ketentuan ? ['dompet', $rp($ketentuan['harga']).'/kg'] : null,
        ['timbangan', 'min. '.$kgTeks($minKg)],
        ['jam', 'selesai '.$durasi],
    ]));
    // Alur setelah pesanan dikirim; kalimat mengikuti cara pesan di halaman /laundry (InfoLaundry::JALUR_*)
    $alamat = implode(', ', array_slice((array) ($wisma['alamat'] ?? []), 0, 2));
    $alur = $menginap
        ? [
            ['Petugas mengambil cucian', 'Ke kamar Anda setelah pesanan diterima.'],
            ['Kami timbang', 'Tagihan masuk ke kamar, atau dikirim ke WhatsApp bila bayar setelah ditimbang.'],
            ['Selesai dalam '.$durasi, 'Cucian bersih diantar ke kamar.'],
        ]
        : [
            ['Antar cucian ke resepsionis', 'Wisma Trans'.($alamat !== '' ? ', '.$alamat : '').'.'],
            ['Kami timbang dan kirim tagihan', 'Tautan pembayaran dikirim ke WhatsApp Anda.'],
            ['Dikerjakan setelah dibayar', 'Selesai dalam '.$durasi.'. Kami kabari lewat WhatsApp saat cucian siap diambil di resepsionis.'],
        ];
    // Perkiraan biaya dihitung di browser dari $wire.perkiraan (wire:model, tanpa request setiap ketik) dengan rumus
    // LaundryService::hitung: berat dibulatkan 0,1 kg, ditagih minimal; harga dan minimum dari server. Dipakai kotak
    // perkiraan di formulir dan kartu ringkasan kolom kanan (lg).
    if ($ketentuan) {
        $teksKosong = 'Isi perkiraan berat untuk melihat perkiraan biaya. '.$rp($ketentuan['harga']).'/kg, minimal '.$kgTeks($ketentuan['min']).'. Biaya akhir mengikuti hasil timbang.';
        $teksMinimal = 'Dihitung minimal '.$kgTeks($ketentuan['min']).' × '.$rp($ketentuan['harga']).'/kg';
        $baris1Awal = match (true) {
            $perkiraanAwal === null => '',
            $perkiraanAwal['minimum'] => $teksMinimal,
            default => $kgTeks($perkiraanAwal['berat']).' × '.$rp($ketentuan['harga']),
        };
    }
    $wajibMasukAwal = auth()->guest() && (! $menginap || $tagih === 'sekarang');
    $nomor = 'flex h-6 w-6 flex-none items-center justify-center rounded-full bg-cream-200 text-[12px] font-extrabold text-clay-600';
    $judulBagian = 'm-0 font-display text-[14.5px] font-extrabold leading-tight text-ink-900';
@endphp

{{-- Halaman formulir pemesanan laundry; harga dan alur ada di halaman /laundry (tamu.laundry) --}}
<div class="wt-isian-kecil animate-wt-masuk"
     x-data="{
         {{-- Bayar setelah ditimbang (tamu luar, atau tamu menginap yang tidak menggabung ke kamar) wajib masuk (WajibMasukBayar) --}}
         get wajibMasuk() { return @js(auth()->guest()) && ($wire.jenis !== 'menginap' || $wire.tagih === 'sekarang'); },
         @if ($ketentuan)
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
             if (this.kosong) return '';
             if (! this.sah) return @js(\App\Livewire\Tamu\PesanLaundry::GALAT_BERAT);
             return this.berat < this.min ? @js($teksMinimal) : this.kg(this.berat) + ' × ' + this.rp(this.harga);
         },
         @endif
     }"
     @ganti-reservasi-ya.window="$wire.gantiToken()">
    {{-- Pita reservasi aktif (session atau akun); tombol Ganti hanya untuk reservasi dari session --}}
    @if ($res)
        @if ($res['tahap'] === 'menginap')
            <x-tamu.pita-reservasi :res="$res" data-pita-laundry hp="Sedang menginap · cucian diambil di kamar" lebar="Sedang menginap · cucian bisa diambil di kamar" />
        @else
            <x-tamu.pita-reservasi :res="$res" prapesan data-pita-laundry :hp="'Pra-pesan · '.$res['tanggal']"
                                   :lebar="'Belum check-in · '.$res['tanggal'].'. '.\App\Services\Reservasi\AksesReservasi::LAUNDRY_NANTI" />
        @endif
    @endif

    <x-tamu.kepala-halaman judul="Pesan Laundry" gambar="ds/img/laundry.jpg" kelasIsi="pb-[72px] sm:pb-[76px] lg:pb-[96px]"
                           teks="Tamu menginap cukup memilih kamar, lalu petugas kami mengambil cucian. Tamu dari luar mengisi nama dan nomor WhatsApp, lalu mengantar cucian ke resepsionis.">
        <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto sm:gap-3">
            <a href="{{ route('laundry') }}" class="inline-flex h-11 min-w-0 items-center justify-center gap-2 rounded-sm border border-[rgba(242,235,220,.38)] px-3 font-display text-[11.5px] font-semibold uppercase tracking-[.1em] text-cream-50 hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50 hover:no-underline sm:px-6 sm:text-xs sm:tracking-[.16em]">
                <x-tamu.ikon nama="info" ukuran="16" />Info laundry
            </a>
            <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="inline-flex h-11 min-w-0 items-center justify-center gap-2 rounded-sm border border-[rgba(242,235,220,.38)] px-3 font-display text-[11.5px] font-semibold uppercase tracking-[.1em] text-cream-50 hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50 hover:no-underline sm:gap-2.5 sm:px-6 sm:text-xs sm:tracking-[.16em]">
                <img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="16" height="16" class="brightness-0 invert"><span class="sm:hidden">WhatsApp</span><span class="max-sm:hidden">Tanya lewat WhatsApp</span>
            </a>
        </div>
    </x-tamu.kepala-halaman>

    <div class="wt-container relative z-10 -mt-11 max-w-[1180px] pb-10 sm:pb-14 lg:-mt-16">
        <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_380px] lg:items-start lg:gap-6">
            <div class="min-w-0">
                {{-- Kartu layanan (HP dan tablet; di lg isinya ada di kartu ringkasan kolom kanan) --}}
                <div class="flex items-center gap-3.5 rounded-[18px] border border-cream-300 bg-cream-50 p-3 shadow-[0_16px_34px_-20px_rgba(40,27,18,.45)] lg:hidden" data-ringkasan-laundry>
                    <img src="{{ asset('ds/img/laundry.jpg') }}" alt="" class="h-[76px] w-[76px] flex-none rounded-xl object-cover">
                    <div class="min-w-0">
                        <div class="font-display text-[15px] font-extrabold leading-tight text-ink-900">Laundry Kiloan</div>
                        <div class="mt-1.5 flex flex-wrap gap-1">
                            @foreach ($chip as [$ikonChip, $teksChip])
                                <span class="inline-flex h-6 items-center gap-1 whitespace-nowrap rounded-full bg-cream-100 px-2 text-[11.5px] font-semibold tabular-nums text-ink-900"><x-tamu.ikon :nama="$ikonChip" ukuran="12" class="text-clay-600" />{{ $teksChip }}</span>
                            @endforeach
                        </div>
                        <a href="{{ route('laundry') }}#judul-cara-pesan" class="mt-1.5 inline-flex min-h-6 items-center text-[12.5px] font-bold text-clay-600 hover:underline pointer-coarse:min-h-10">Lihat cara pesan ›</a>
                    </div>
                </div>

                {{-- Formulir --}}
                {{-- Tamu belum masuk ditawari masuk/daftar (pop-up x-tawaran-akun) saat mulai mengisi, sebelum ada isian yang bisa hilang --}}
                <form id="pesan-laundry" wire:submit="kirim" class="wt-card mt-4 scroll-mt-24 overflow-hidden lg:mt-0" novalidate
                      @guest @focusin.once="$dispatch('tawar-akun', { varian: $wire.jenis === 'menginap' ? 'menginap' : 'luar' })" @endguest>
                    <div class="border-b border-cream-200 px-4 py-4 sm:px-6">
                        <h2 class="m-0 font-display text-[16px] font-extrabold uppercase tracking-[.06em]">Pesan laundry</h2>
                        <p class="mb-0 mt-1 text-[12.5px] text-ink-500">Pilih jenis tamu, lalu isi data cucian.</p>
                    </div>

                    <div class="divide-y divide-cream-200">
                        {{-- 1. Jenis tamu --}}
                        <section class="px-4 py-5 sm:px-6" aria-labelledby="bagian-jenis">
                            <div class="flex items-center gap-2.5">
                                <span class="{{ $nomor }}" aria-hidden="true">1</span>
                                <h3 id="bagian-jenis" class="{{ $judulBagian }}">Jenis tamu</h3>
                            </div>
                            <div class="mt-3.5 grid grid-cols-2 gap-2" role="radiogroup" aria-labelledby="bagian-jenis" data-jenis-tamu>
                                @foreach ([
                                    'menginap' => ['Tamu menginap', 'Cucian diambil ke kamar, tagihan bisa digabung', 'kasur'],
                                    'luar' => ['Tamu dari luar', 'Antar ke resepsionis, bayar setelah ditimbang', 'meja'],
                                ] as $v => [$l, $k, $ikonJenis])
                                    @php $aktif = $jenis === $v; @endphp
                                    <button type="button" wire:click="$set('jenis', '{{ $v }}')" role="radio" aria-checked="{{ $aktif ? 'true' : 'false' }}"
                                            @class(['relative flex min-w-0 flex-col items-start gap-2 rounded-xl border-[1.5px] p-3 text-left transition',
                                                'border-brown-800 bg-white' => $aktif, 'border-cream-300 bg-cream-50 hover:border-cream-400' => ! $aktif])>
                                        <span @class(['flex h-[34px] w-[34px] items-center justify-center rounded-lg', 'bg-brown-800 text-cream-50' => $aktif, 'bg-cream-200 text-clay-600' => ! $aktif]) aria-hidden="true">
                                            <x-tamu.ikon :nama="$ikonJenis" ukuran="18" />
                                        </span>
                                        <span class="min-w-0">
                                            <span class="block text-[13.5px] font-bold leading-tight text-ink-900">{{ $l }}</span>
                                            <span class="mt-0.5 block text-[12px] leading-snug text-ink-500">{{ $k }}</span>
                                        </span>
                                        @if ($aktif)
                                            <span class="absolute right-2.5 top-2.5 flex h-[18px] w-[18px] items-center justify-center rounded-full bg-status-available text-white" aria-hidden="true">
                                                <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                                            </span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                        </section>

                        {{-- 2. Data reservasi (tamu menginap) atau data pemesan (tamu luar) --}}
                        <section class="px-4 py-5 sm:px-6" aria-labelledby="bagian-data">
                            <div class="flex items-start gap-2.5">
                                <span class="{{ $nomor }}" aria-hidden="true">2</span>
                                <div class="min-w-0 pt-0.5">
                                    <h3 id="bagian-data" class="{{ $judulBagian }}">{{ $menginap ? 'Data reservasi' : 'Data Anda' }}</h3>
                                    @if ($menginap)<p class="mb-0 mt-0.5 text-[12px] text-ink-500">Untuk tamu yang sedang menginap</p>@endif
                                </div>
                            </div>
                            <div class="mt-3.5 flex flex-col gap-3.5">
                                @if ($menginap)
                                    @error('akses')<p class="m-0 rounded-xl bg-[rgba(212,81,74,.08)] px-3.5 py-2.5 text-[13px] font-medium text-status-dirty" role="alert" data-akses-galat>{{ $message }}</p>@enderror
                                    @if ($aksesInfo)
                                        {{-- Reservasi dari tautan yang belum terkonfirmasi atau sudah selesai/batal --}}
                                        <p class="m-0 rounded-xl bg-cream-200 px-3.5 py-2.5 text-[13px] text-ink-900" data-akses-info>{{ $aksesInfo }}</p>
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
                                            <p class="mb-0 mt-1.5 text-[12px] leading-snug text-ink-500">Ada di email/WhatsApp bukti pemesanan dan halaman reservasi. Lupa? <a href="{{ $urlCekPesanan }}" class="font-semibold text-clay-600 hover:underline">Cek pesanan</a></p>
                                        </div>
                                    @else
                                        @if (count($daftar) > 1)
                                            {{-- Akun dengan beberapa reservasi aktif: pilih reservasi dulu --}}
                                            <fieldset class="m-0 min-w-0 border-0 p-0" data-pilih-reservasi>
                                                <legend class="mb-2 p-0 text-[12.5px] font-semibold text-ink-900">Pilih reservasi</legend>
                                                <div class="flex flex-col gap-2">
                                                    @foreach ($daftar as $d)
                                                        <button type="button" wire:key="rsv-{{ $d['kode'] }}" wire:click="pilihReservasi('{{ $d['kode'] }}')" aria-pressed="{{ $reservasiKode === $d['kode'] ? 'true' : 'false' }}"
                                                                @class(['flex min-h-11 items-center justify-between gap-3 rounded-xl border-[1.5px] px-3.5 py-2.5 text-left text-[13px]',
                                                                    'border-brown-800 bg-white' => $reservasiKode === $d['kode'], 'border-cream-300 bg-cream-50 hover:border-cream-400' => $reservasiKode !== $d['kode']])>
                                                            <span class="font-semibold tabular-nums">{{ $d['kode'] }}</span>
                                                            <span class="text-ink-500">{{ $d['tanggal'] }} · {{ $d['status'] }}</span>
                                                        </button>
                                                    @endforeach
                                                </div>
                                            </fieldset>
                                        @endif
                                        @if ($res)
                                            {{-- Ringkasan reservasi terpilih --}}
                                            <div class="flex items-start gap-3 rounded-xl border border-[rgba(92,158,103,.4)] bg-[rgba(92,158,103,.06)] p-3.5" data-ringkasan-reservasi>
                                                <span class="flex h-8 w-8 flex-none items-center justify-center rounded-full bg-status-available text-white" aria-hidden="true">
                                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                                                </span>
                                                <div class="min-w-0 flex-1">
                                                    <div class="text-[14px] font-bold leading-snug tabular-nums text-ink-900">{{ $res['kode'] }} · {{ $res['nama'] }}</div>
                                                    <div class="mt-0.5 text-[12px] leading-snug text-ink-500">{{ $res['tanggal'] }}</div>
                                                    <div @class(['mt-1 text-[12px] font-bold', 'text-[#7A520C]' => $res['tahap'] !== 'menginap', 'text-status-available' => $res['tahap'] === 'menginap'])>{{ $res['status'] }}</div>
                                                </div>
                                                @if ($res['sesi'])
                                                    <button type="button" wire:click="gantiToken" class="wt-sentuh flex-none border-0 bg-transparent p-0 text-[12.5px] font-bold text-clay-600 hover:underline" data-ganti-token>Ganti</button>
                                                @endif
                                            </div>
                                        @endif
                                        @if ($res && $res['perluHp'] && $res['tahap'] === 'menginap')
                                            {{-- Lewat token: konfirmasi nomor WhatsApp pemesan sekali (AksesReservasi::verifikasiHp); sama dengan panel Resto --}}
                                            <div class="rounded-xl border border-[rgba(92,158,103,.4)] bg-[rgba(92,158,103,.06)] p-3.5" data-verifikasi-hp>
                                                <label class="block text-[13px] font-bold leading-snug text-ink-900" for="hp-pemesan">{{ \App\Services\Reservasi\AksesReservasi::MINTA_HP }} <x-tanda-wajib /></label>
                                                <p class="mb-0 mt-0.5 text-[12px] leading-snug text-ink-500">Sekali saja untuk reservasi ini. Berlaku juga untuk resto.</p>
                                                <div class="mt-2.5 flex gap-2">
                                                    <input id="hp-pemesan" type="tel" inputmode="tel" wire:model="hpPemesan" wire:keydown.enter.prevent="verifikasiHp" maxlength="20" autocomplete="tel" placeholder="08xxxxxxxxxx"
                                                           aria-required="true" @class(['wt-input h-11! min-h-11! min-w-0 flex-1 bg-white', 'is-invalid' => $errors->has('hpPemesan')])>
                                                    <button type="button" wire:click="verifikasiHp" wire:loading.attr="disabled" wire:target="verifikasiHp" class="h-11 flex-none rounded-lg border-0 bg-brown-800 px-4 text-[13.5px] font-semibold text-cream-50 hover:bg-brown-900 disabled:opacity-60">Konfirmasi</button>
                                                </div>
                                                @error('hpPemesan')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error data-galat-hp>{{ $message }}</span>@enderror
                                                @if ($res['petunjukHp'])<p class="mb-0 mt-1.5 text-[12px] text-ink-500">Nomor pemesan: <span class="tabular-nums">{{ $res['petunjukHp'] }}</span></p>@endif
                                            </div>
                                        @elseif ($res && $res['tahap'] !== 'menginap')
                                            <p class="m-0 rounded-xl bg-cream-200 px-3.5 py-2.5 text-[13px] text-ink-900" data-laundry-nanti>{{ \App\Services\Reservasi\AksesReservasi::LAUNDRY_NANTI }}</p>
                                        @elseif ($res)
                                            <fieldset class="m-0 min-w-0 border-0 p-0" data-pilih-kamar>
                                                <legend class="mb-2 flex w-full items-baseline justify-between gap-3 p-0">
                                                    <span class="wt-field-label">Kamar <x-tanda-wajib /></span>
                                                </legend>
                                                <div class="flex flex-col gap-2">
                                                    @foreach ($res['kamar'] as $k)
                                                        <label wire:key="km-{{ $k['id'] }}" class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-xl border-[1.5px] border-cream-300 bg-cream-50 px-3.5 py-2.5 text-[13px] hover:border-cream-400 has-[:checked]:border-brown-800 has-[:checked]:bg-white">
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
                                                        <label class="group flex cursor-pointer items-start gap-2.5 rounded-xl border-[1.5px] border-cream-300 bg-cream-50 px-3 py-3 hover:border-cream-400 has-[:checked]:border-brown-800 has-[:checked]:bg-white has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-clay-500">
                                                            <input type="radio" wire:model="tagih" value="{{ $v }}" aria-required="true" class="sr-only">
                                                            <span class="mt-px flex h-[18px] w-[18px] flex-none items-center justify-center rounded-full border-[1.5px] border-cream-400 group-has-[:checked]:border-brown-800" aria-hidden="true">
                                                                <span class="hidden h-2 w-2 rounded-full bg-brown-800 group-has-[:checked]:block"></span>
                                                            </span>
                                                            <span class="min-w-0"><span class="block text-[13.5px] font-bold leading-tight">{{ $l }}</span><span class="mt-0.5 block text-[12px] text-ink-500">{{ $k }}</span></span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                            </fieldset>
                                            @if ($luarJam)
                                                <p class="m-0 rounded-xl border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3.5 py-2.5 text-[13px] text-[#7A520C]" data-info-luar-jam>{{ \App\Support\InfoLaundry::teksLuarJam(true, $nomorKamar) }}</p>
                                            @endif
                                        @endif
                                        @if (! $res)
                                            @error('kamar')<span class="flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
                                        @endif
                                    @endif
                                @else
                                    <div class="grid gap-3.5 sm:grid-cols-2">
                                        @foreach ([
                                            ['nama', 'Nama', 'text', 'name', 'Nama Anda'],
                                            ['hp', 'Nomor WhatsApp', 'tel', 'tel', '08xxxxxxxxxx'],
                                            ['email', 'Email', 'email', 'email', 'Untuk bukti pembayaran'],
                                        ] as [$f, $label, $type, $auto, $ph])
                                            <label @class(['block', 'sm:col-span-2' => $f === 'email'])>
                                                <span class="wt-field-label mb-1.5 block">{{ $label }} <x-tanda-wajib /></span>
                                                <input type="{{ $type }}" wire:model="{{ $f }}" autocomplete="{{ $auto }}" placeholder="{{ $ph }}" aria-required="true" class="wt-input h-11 {{ $galat($f) }}">
                                                @error($f)<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
                                                @if ($f === 'email')<span class="mt-1.5 block text-xs leading-snug text-ink-500" data-bantuan-email>Bukti pemesanan dan tagihan kami kirim ke email ini.</span>@endif
                                            </label>
                                        @endforeach
                                    </div>
                                    @if ($luarJam)
                                        <p class="m-0 rounded-xl border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3.5 py-2.5 text-[13px] text-[#7A520C]" data-info-luar-jam>{{ \App\Support\InfoLaundry::teksLuarJam(false) }}</p>
                                    @endif
                                @endif
                            </div>
                        </section>

                        {{-- 3. Cucian: perkiraan berat (opsional) dengan perkiraan biaya, lalu catatan --}}
                        <section class="px-4 py-5 sm:px-6" aria-labelledby="bagian-cucian">
                            <div class="flex items-center gap-2.5">
                                <span class="{{ $nomor }}" aria-hidden="true">3</span>
                                <h3 id="bagian-cucian" class="{{ $judulBagian }}">Cucian</h3>
                            </div>
                            <div class="mt-3.5 flex flex-col gap-4">
                                <div>
                                    <label for="laundry-berat" class="mb-1.5 flex items-baseline justify-between gap-3">
                                        <span class="wt-field-label">Perkiraan berat</span>
                                        <span class="text-[12px] text-ink-500">opsional</span>
                                    </label>
                                    <div class="relative">
                                        <input id="laundry-berat" type="text" inputmode="decimal" wire:model="perkiraan" placeholder="Contoh: 3" aria-describedby="laundry-perkiraan" class="wt-input h-11 pr-11 {{ $galat('perkiraan') }}">
                                        <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-sm text-ink-500">kg</span>
                                    </div>
                                    {{-- Pesan galat berat tampil (merah) di kotak perkiraan; di sini hanya untuk pembaca layar --}}
                                    @error('perkiraan')<span class="{{ $ketentuan ? 'sr-only' : 'mt-1.5 flex text-xs font-medium text-status-dirty' }}" role="alert" data-error>{{ $message }}</span>@enderror
                                    @if ($ketentuan)
                                        <div id="laundry-perkiraan" class="mt-2 rounded-2xl bg-cream-100 px-3.5 py-3" aria-live="polite" data-perkiraan-biaya>
                                            <p x-show="kosong" @if ($perkiraanAwal !== null) x-cloak @endif class="m-0 text-[12.5px] leading-snug text-ink-500">{{ $teksKosong }}</p>
                                            <div x-show="! kosong" @if ($perkiraanAwal === null) x-cloak @endif class="flex items-center justify-between gap-3">
                                                <div class="min-w-0">
                                                    <div class="text-[12px] leading-snug tabular-nums" :class="sah ? 'text-ink-500' : 'font-medium text-status-dirty'" x-text="baris1" data-rincian-perkiraan>{{ $baris1Awal }}</div>
                                                    <div x-show="sah" class="mt-0.5 text-[11.5px] text-ink-500">Biaya akhir mengikuti hasil timbang.</div>
                                                </div>
                                                <div x-show="sah" class="flex-none font-display text-[18px] font-extrabold tabular-nums text-clay-600" x-text="sah ? rp(ditagih * harga) : ''" data-total-perkiraan>{{ $perkiraanAwal ? $rp($perkiraanAwal['subtotal']) : '' }}</div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                                <div>
                                    <label for="laundry-catatan" class="mb-1.5 flex items-baseline justify-between gap-3">
                                        <span class="wt-field-label">Catatan</span>
                                        <span class="text-[12px] text-ink-500">opsional</span>
                                    </label>
                                    <textarea id="laundry-catatan" wire:model="catatan" rows="3" maxlength="200" placeholder="Permintaan khusus untuk cucian Anda" class="wt-input {{ $galat('catatan') }}"></textarea>
                                    <x-hitung-karakter untuk="laundry-catatan" maks="200" class="mt-1" />
                                    @error('catatan')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
                                </div>
                                <x-jebakan wire />
                                <x-galat-isian nama="aksi" class="!mt-0" />
                                @error('layanan')<p class="m-0 text-sm font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                            </div>
                        </section>

                        {{-- Alur dan tombol kirim (di lg pindah ke kolom kanan) --}}
                        <div class="flex flex-col gap-4 px-4 py-5 sm:px-6 lg:hidden">
                            @include('partials.laundry.alur-pesan', ['alur' => $alur])
                            {{-- Bayar setelah ditimbang wajib masuk saat dipesan (WajibMasukBayar), supaya pesanan terhubung ke akun;
                                 tagihkan ke kamar tetap tanpa akun --}}
                            @guest
                                <div x-show="wajibMasuk" @if (! $wajibMasukAwal) x-cloak @endif><x-masuk-bayar :kembali="route('laundry.pesan', ['jenis' => $jenis])" /></div>
                            @endguest
                            <div x-show="! wajibMasuk" @if ($wajibMasukAwal) x-cloak @endif>
                                <button type="submit" wire:loading.attr="disabled" @disabled(! $bisaKirim) data-kirim-laundry
                                        class="h-12 w-full rounded border-0 bg-clay-500 font-display text-[13px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-45">
                                    <span wire:loading.remove wire:target="kirim">Pesan sekarang</span>
                                    <span wire:loading wire:target="kirim">Mengirim…</span>
                                </button>
                                @if ($menginap && ! $res)
                                    <p class="mb-0 mt-2 text-center text-[12px] text-ink-500">Cek token dulu untuk melanjutkan.</p>
                                @endif
                            </div>
                        </div>
                    </div>
                </form>
            </div>

            {{-- Kolom kanan (lg): ringkasan pesanan, alur, dan WhatsApp --}}
            <aside class="hidden lg:sticky lg:top-24 lg:flex lg:flex-col lg:gap-4" aria-label="Ringkasan pesanan laundry">
                <div class="rounded-[18px] border border-cream-300 bg-cream-50 p-5 shadow-[0_16px_34px_-20px_rgba(40,27,18,.45)]" data-ringkasan-pesanan>
                    <div class="flex items-center gap-3">
                        <img src="{{ asset('ds/img/laundry.jpg') }}" alt="" class="h-14 w-14 flex-none rounded-xl object-cover">
                        <div class="min-w-0">
                            <div class="font-display text-[15px] font-extrabold leading-tight text-ink-900">Laundry Kiloan</div>
                            <div class="mt-1.5 flex flex-wrap gap-1">
                                @foreach ($chip as [$ikonChip, $teksChip])
                                    <span class="inline-flex h-6 items-center gap-1 whitespace-nowrap rounded-full bg-cream-100 px-2 text-[11.5px] font-semibold tabular-nums text-ink-900"><x-tamu.ikon :nama="$ikonChip" ukuran="12" class="text-clay-600" />{{ $teksChip }}</span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                    <dl class="m-0 mt-4 flex flex-col gap-2 border-t border-cream-200 pt-4 text-[13px]">
                        <div class="flex justify-between gap-3"><dt class="text-ink-500">Jenis</dt><dd class="m-0 text-right font-semibold">{{ $menginap ? 'Tamu menginap' : 'Tamu dari luar' }}</dd></div>
                        @if ($menginap)
                            <div class="flex justify-between gap-3"><dt class="text-ink-500">Reservasi</dt>
                                <dd class="m-0 text-right font-semibold tabular-nums">{{ $res ? $res['kode'].($kamarDipilih ? ' · '.($nomorKamar ? 'Kamar '.$nomorKamar : $kamarDipilih['label']) : '') : '—' }}</dd></div>
                        @endif
                        <div class="flex justify-between gap-3"><dt class="text-ink-500">Pembayaran</dt>
                            <dd class="m-0 text-right font-semibold" @if ($menginap) x-text="$wire.tagih === 'kamar' ? 'Gabung ke tagihan kamar' : 'Bayar setelah ditimbang'" @endif>{{ $menginap && $tagih === 'kamar' ? 'Gabung ke tagihan kamar' : 'Bayar setelah ditimbang' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-ink-500">Perkiraan berat</dt>
                            <dd class="m-0 text-right font-semibold tabular-nums" @if ($ketentuan) x-text="sah ? kg(berat) : '—'" @endif>{{ $perkiraanAwal ? $kgTeks($perkiraanAwal['berat']) : '—' }}</dd></div>
                    </dl>
                    @if ($ketentuan)
                        <div class="mt-4 rounded-2xl bg-cream-100 px-4 py-3.5">
                            <div class="flex items-baseline justify-between gap-3">
                                <span class="text-[13px] font-semibold text-ink-900">Perkiraan biaya</span>
                                <span class="font-display text-[22px] font-extrabold tabular-nums text-clay-600" x-text="sah ? rp(ditagih * harga) : '—'">{{ $perkiraanAwal ? $rp($perkiraanAwal['subtotal']) : '—' }}</span>
                            </div>
                            <p class="mb-0 mt-0.5 text-[11.5px] text-ink-500">Biaya akhir mengikuti hasil timbang.</p>
                        </div>
                    @endif
                    <div class="mt-4 flex flex-col gap-3">
                        @guest
                            <div x-show="wajibMasuk" @if (! $wajibMasukAwal) x-cloak @endif><x-masuk-bayar :kembali="route('laundry.pesan', ['jenis' => $jenis])" /></div>
                        @endguest
                        <div x-show="! wajibMasuk" @if ($wajibMasukAwal) x-cloak @endif>
                            <button type="submit" form="pesan-laundry" wire:loading.attr="disabled" @disabled(! $bisaKirim) data-kirim-laundry-samping
                                    class="h-12 w-full rounded border-0 bg-clay-500 font-display text-[13px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-45">
                                <span wire:loading.remove wire:target="kirim">Pesan sekarang</span>
                                <span wire:loading wire:target="kirim">Mengirim…</span>
                            </button>
                            @if ($menginap && ! $res)
                                <p class="mb-0 mt-2 text-center text-[12px] text-ink-500">Cek token dulu untuk melanjutkan.</p>
                            @endif
                        </div>
                    </div>
                </div>
                @include('partials.laundry.alur-pesan', ['alur' => $alur])
                <a href="{{ $tanyaWa }}" target="_blank" rel="noopener"
                   class="inline-flex h-11 items-center justify-center gap-2 rounded border border-cream-400 bg-transparent text-[13px] font-semibold text-ink-900 hover:bg-cream-200 hover:text-ink-900 hover:no-underline">
                    <x-tamu.ikon nama="whatsapp" ukuran="16" />Tanya lewat WhatsApp
                </a>
            </aside>
        </div>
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
