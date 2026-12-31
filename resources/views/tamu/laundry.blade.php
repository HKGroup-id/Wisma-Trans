@php
    use App\Support\InfoLaundry;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $kg = fn ($n) => rtrim(rtrim(number_format((float) $n, 1, ',', '.'), '0'), ',').' kg';
    $tanyaWa = 'https://wa.me/'.($wisma['whatsapp'] ?? '').'?text='.rawurlencode('Halo Wisma Trans, saya ingin bertanya tentang layanan laundry.');
    $harga = (float) ($layanan?->price ?? 0);
    $alis = 'wt-eyebrow flex items-center gap-3';
@endphp

{{-- Informasi laundry (acuan tata letak docs/mockup/laundry-final.png). Formulir pemesanan ada di halaman sendiri
     (laundry.pesan), dibuka lewat tombol. Teks jalur pesan, jenis cucian, jam layanan, dan tanya jawab ada di
     App\Support\InfoLaundry; harga dari layanan laundry dan berat minimal LaundryService::MIN_KG. --}}
<x-layouts.guest title="Laundry">
<div class="animate-wt-masuk">
    <div class="wt-container flex max-w-[1180px] flex-col gap-16 pb-16 pt-10 sm:gap-20 sm:pb-20 sm:pt-14">
        {{-- Bagian atas: teks di kiri, foto lengkung dengan nota perkiraan di kanan --}}
        <section class="grid items-center gap-6 sm:gap-10 lg:grid-cols-[minmax(0,1.25fr)_minmax(0,1fr)] lg:gap-10 lg:pb-12" aria-labelledby="judul-laundry" data-atas-laundry>
            <div class="min-w-0">
                <div class="{{ $alis }}"><span class="h-px w-7 flex-none bg-clay-500" aria-hidden="true"></span>Laundry kiloan</div>
                <h1 id="judul-laundry" class="mb-0 mt-4 font-display text-[24px] font-extrabold leading-[1.15] tracking-[-.01em] text-brown-900 sm:text-[46px] sm:leading-[1.08] lg:text-[38px] xl:text-[44px]">
                    Cucian bersih dan rapi,<br><span class="text-clay-500">besok sudah kembali.</span>
                </h1>
                <p class="mb-0 mt-4 max-w-[560px] text-[14px] leading-relaxed text-ink-500 sm:mt-5 sm:text-base">Cuci, kering, dan setrika. Tamu menginap cukup memesan dari kamar, dan tagihannya bisa digabung ke tagihan kamar. Tamu dari luar bisa mengantar cucian ke resepsionis.</p>

                <dl class="m-0 mt-5 grid w-full {{ $harga > 0 ? 'grid-cols-3 max-sm:grid-cols-[repeat(3,minmax(max-content,1fr))] max-[359px]:!grid-cols-[auto_minmax(0,1fr)_auto]' : 'grid-cols-2 max-sm:grid-cols-[minmax(0,1fr)_auto]' }} max-w-full divide-x sm:mt-7 sm:inline-flex sm:w-auto sm:flex-wrap divide-cream-300 overflow-hidden rounded-lg border border-cream-300 bg-cream-50" data-fakta-laundry>
                    @if ($harga > 0)
                        <div class="flex flex-col-reverse px-3 py-3 max-sm:min-w-0 max-[380px]:px-2.5 sm:px-6" data-harga-laundry>
                            <dt class="mt-0.5 whitespace-nowrap text-[11px] tracking-[.04em] text-ink-500 max-[380px]:text-[11px] max-[380px]:tracking-normal max-[359px]:whitespace-normal">per kg</dt>
                            <dd class="m-0 font-display text-[15px] font-extrabold tabular-nums text-ink-900 max-[380px]:text-[14px] sm:text-[19px]">{{ $rp($harga) }}</dd>
                        </div>
                    @endif
                    <div class="flex flex-col-reverse px-3 py-3 max-sm:min-w-0 max-[380px]:px-2.5 sm:px-6">
                        <dt class="mt-0.5 whitespace-nowrap text-[11px] tracking-[.04em] text-ink-500 max-[380px]:text-[11px] max-[380px]:tracking-normal max-[359px]:whitespace-normal">minimal pesanan</dt>
                        <dd class="m-0 font-display text-[15px] font-extrabold tabular-nums text-ink-900 max-[380px]:text-[14px] sm:text-[19px]">{{ $kg($minKg) }}</dd>
                    </div>
                    <div class="flex flex-col-reverse px-3 py-3 max-[380px]:px-2.5 sm:px-6">
                        <dt class="mt-0.5 whitespace-nowrap text-[11px] tracking-[.04em] text-ink-500 max-[380px]:text-[11px] max-[380px]:tracking-normal max-[359px]:whitespace-normal">ke kamar Anda</dt>
                        <dd class="m-0 whitespace-nowrap font-display text-[15px] font-extrabold text-ink-900 max-[380px]:text-[14px] sm:text-[19px]">Ambil &amp; antar</dd>
                    </div>
                </dl>

                <div class="mt-6 flex flex-col gap-2 sm:mt-7 sm:flex-row sm:gap-3">
                    <a href="{{ route('laundry.pesan') }}" class="wt-btn-primary h-12 px-8 text-[13px] tracking-[.16em] sm:text-xs" data-pesan-atas>Pesan laundry</a>
                    <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="inline-flex min-h-11 items-center justify-center gap-2 self-center text-[13px] font-semibold text-ink-900 hover:text-clay-600 hover:no-underline sm:h-12 sm:gap-2.5 sm:self-auto sm:rounded sm:border sm:border-cream-300 sm:bg-cream-50 sm:px-6 sm:text-sm sm:hover:bg-cream-200 sm:hover:text-ink-900">
                        <x-tamu.ikon nama="whatsapp" ukuran="18" />Tanya lewat WhatsApp
                    </a>
                </div>
            </div>

            <div class="relative min-w-0 lg:pb-14">
                <div class="ml-auto aspect-[4/3] w-full overflow-hidden rounded-b-lg rounded-t-[180px] sm:aspect-[5/4] lg:aspect-[4/5] lg:w-[72%] lg:rounded-t-full">
                    <img src="{{ asset('ds/img/laundry.jpg') }}" alt="Tumpukan pakaian rajut yang bersih dan terlipat rapi" class="h-full w-full object-cover">
                </div>

                {{-- Nota perkiraan: hitungan di browser (tanpa permintaan ke server). Berat 1–15 kg kelipatan 0,5;
                     berat di bawah minimal ditagih sebagai minimal. Ujung bawah bergerigi dari radial-gradient. --}}
                @if ($harga > 0)
                    <section class="relative z-[1] mx-auto -mt-20 w-[calc(100%-2rem)] max-w-[400px] drop-shadow-[0_18px_28px_rgba(62,42,28,.18)] sm:-mt-28 lg:absolute lg:bottom-0 lg:left-0 lg:mx-0 lg:mt-0 lg:w-[82%] lg:translate-y-24 xl:w-[68%] lg:-rotate-2"
                             aria-labelledby="judul-kalkulator" data-kalkulator-laundry
                             x-data="{
                                 harga: {{ $harga }}, min: {{ $minKg }}, berat: {{ $minKg }},
                                 atur(v) { const n = parseFloat(String(v).replace(',', '.')); this.berat = Math.min(15, Math.max(1, Math.round((isNaN(n) ? this.min : n) * 2) / 2)); },
                                 get ditagih() { return Math.max(this.min, this.berat); },
                                 rp(n) { return 'Rp' + Math.round(n).toLocaleString('id-ID'); },
                                 kg(n) { return n.toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' kg'; },
                             }">
                        <div class="rounded-t-md bg-cream-50 px-6 pb-6 pt-6 sm:px-7">
                            <div class="text-center">
                                <h2 id="judul-kalkulator" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.24em] text-ink-900">Nota perkiraan</h2>
                                <p class="mb-0 mt-1 text-[11px] text-ink-500">Geser jumlah kg untuk menghitung</p>
                            </div>
                            <div class="mt-4 border-t border-dashed border-cream-400" aria-hidden="true"></div>

                            <dl class="m-0 mt-4 flex flex-col gap-3 text-[13px] text-ink-900">
                                <div class="flex items-center justify-between gap-3">
                                    <dt><label for="berat-laundry">Berat cucian</label></dt>
                                    <dd class="m-0 flex items-center gap-2.5">
                                        <button type="button" @click="atur(berat - 0.5)" :disabled="berat <= 1" aria-label="Kurangi berat"
                                                class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full border border-cream-400 bg-transparent text-base leading-none text-brown-800 hover:border-clay-500 hover:text-clay-600 disabled:opacity-30">−</button>
                                        <span class="min-w-[3.5rem] text-center font-display text-lg font-extrabold tabular-nums" x-text="kg(berat)" aria-hidden="true">{{ $kg($minKg) }}</span>
                                        <input id="berat-laundry" type="number" inputmode="decimal" min="1" max="15" step="0.5" :value="berat" value="{{ $minKg }}"
                                               @change="atur($event.target.value); $event.target.value = berat" class="sr-only text-base">
                                        <button type="button" @click="atur(berat + 0.5)" :disabled="berat >= 15" aria-label="Tambah berat"
                                                class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full border border-cream-400 bg-transparent text-base leading-none text-brown-800 hover:border-clay-500 hover:text-clay-600 disabled:opacity-30">+</button>
                                    </dd>
                                </div>
                                <div class="flex items-baseline justify-between gap-3">
                                    <dt class="tabular-nums" x-text="kg(ditagih) + ' × ' + rp(harga)">{{ $kg($minKg) }} × {{ $rp($harga) }}</dt>
                                    <dd class="m-0 tabular-nums" x-text="rp(ditagih * harga)">{{ $rp($minKg * $harga) }}</dd>
                                </div>
                                <div class="flex items-baseline justify-between gap-3"><dt>Cuci + kering + setrika</dt><dd class="m-0">Termasuk</dd></div>
                                <div class="flex items-baseline justify-between gap-3"><dt>Selesai</dt><dd class="m-0">dalam 24 jam</dd></div>
                            </dl>

                            <div class="mt-4 border-t border-dashed border-cream-400" aria-hidden="true"></div>
                            <div class="mt-4 flex items-end justify-between gap-3" aria-live="polite">
                                <span class="pb-1 font-display text-[11px] font-bold uppercase tracking-[.18em] text-ink-900">Perkiraan</span>
                                <span class="font-display text-[20px] font-extrabold leading-none tabular-nums text-clay-500 sm:text-[32px] lg:text-[28px] xl:text-[30px]" x-text="rp(ditagih * harga)" data-total-perkiraan>{{ $rp($minKg * $harga) }}</span>
                            </div>
                            <p class="mb-0 mt-2.5 text-[11px] leading-relaxed text-ink-500">Berat minimal {{ $kg($minKg) }}. Cucian di bawah {{ $kg($minKg) }} tetap dihitung {{ $kg($minKg) }}. Total akhir mengikuti hasil timbang di wisma.</p>
                            <a href="{{ route('laundry.pesan') }}" class="wt-btn-primary mt-4 h-11 w-full text-[13px] tracking-[.18em] sm:text-xs" x-text="'Pesan ' + kg(berat)">Pesan {{ $kg($minKg) }}</a>
                        </div>
                        <div class="h-2.5" style="background: radial-gradient(circle at 50% 0, var(--color-cream-50) 7px, transparent 7.5px) 0 0 / 16px 10px repeat-x" aria-hidden="true"></div>
                    </section>
                @endif
            </div>
        </section>

        {{-- Cara pesan: dua jalur (tamu menginap dan tamu luar) --}}
        <section aria-labelledby="judul-cara-pesan" data-cara-pesan x-data="{ jalur: 'menginap' }">
            <div class="{{ $alis }}"><span class="h-px w-7 flex-none bg-clay-500" aria-hidden="true"></span>Cara pesan</div>
            <h2 id="judul-cara-pesan" class="mb-0 mt-2 font-display text-[20px] font-extrabold leading-tight text-brown-900 sm:text-[30px]">Pilih sesuai keadaan Anda</h2>
            {{-- < md: tombol pilihan dua segmen, hanya kartu jalur yang dipilih tampil; md ke atas kedua kartu berdampingan --}}
            @php $daftarJalur = [InfoLaundry::JALUR_MENGINAP, InfoLaundry::JALUR_LUAR]; @endphp
            <div class="mt-5 flex gap-1 rounded-xl bg-cream-200 p-1 md:hidden" role="tablist" aria-label="Pilih keadaan Anda">
                @foreach ($daftarJalur as $j)
                    @php $lain = $daftarJalur[1 - $loop->index]['jenis']; @endphp
                    <button type="button" role="tab" id="tab-jalur-{{ $j['jenis'] }}" aria-controls="jalur-{{ $j['jenis'] }}"
                            :aria-selected="jalur === @js($j['jenis'])" :tabindex="jalur === @js($j['jenis']) ? 0 : -1"
                            aria-selected="{{ $loop->first ? 'true' : 'false' }}" @if (! $loop->first) tabindex="-1" @endif
                            @click="jalur = @js($j['jenis'])"
                            @keydown.arrow-right.prevent="jalur = @js($lain); $nextTick(() => document.getElementById('tab-jalur-' + jalur).focus())"
                            @keydown.arrow-left.prevent="jalur = @js($lain); $nextTick(() => document.getElementById('tab-jalur-' + jalur).focus())"
                            class="h-11 min-w-0 flex-1 rounded-lg border-0 px-2 text-[14px] font-semibold transition-colors"
                            :class="jalur === @js($j['jenis']) ? 'bg-brown-800 text-cream-50 shadow-wt-xs' : 'bg-transparent text-ink-900 hover:bg-cream-300'">{{ $j['judul'] }}</button>
                @endforeach
            </div>
            <div class="mt-5 grid gap-5 sm:mt-7 md:grid-cols-2">
                @foreach ($daftarJalur as $jalur)
                    @php $gelap = $loop->first; @endphp
                    <article @class(['flex flex-col rounded-2xl p-5 sm:p-8 md:!flex', 'bg-brown-800 text-cream-50' => $gelap, 'border border-cream-300 bg-cream-50 text-ink-900' => ! $gelap])
                             id="jalur-{{ $jalur['jenis'] }}" x-show="jalur === @js($jalur['jenis'])" @if (! $gelap) x-cloak @endif
                             data-jalur-laundry="{{ $jalur['jenis'] }}">
                        <div class="flex items-center gap-4">
                            <span @class(['flex h-12 w-12 flex-none items-center justify-center rounded-lg', 'bg-[rgba(242,235,220,.1)] text-sand-300' => $gelap, 'bg-cream-200 text-clay-600' => ! $gelap]) aria-hidden="true">
                                @if ($gelap)
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9v11h14V9"/><path d="M10 20v-6h4v6"/></svg>
                                @else
                                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17 17 7"/><path d="M8 7h9v9"/></svg>
                                @endif
                            </span>
                            <div class="min-w-0">
                                <h3 class="m-0 font-display text-[16px] font-bold leading-tight sm:text-[21px]">{{ $jalur['judul'] }}</h3>
                                <p @class(['mb-0 mt-1 text-[13px]', 'text-[rgba(242,235,220,.72)]' => $gelap, 'text-ink-500' => ! $gelap])>{{ $jalur['sub'] }}</p>
                            </div>
                        </div>

                        <ol class="relative m-0 mb-7 mt-7 flex list-none flex-col gap-5 p-0">
                            <span @class(['absolute bottom-1 left-[5px] top-1.5 w-px', 'bg-[rgba(242,235,220,.22)]' => $gelap, 'bg-cream-300' => ! $gelap]) aria-hidden="true"></span>
                            @foreach ($jalur['langkah'] as [$judul, $isi])
                                <li class="relative pl-7">
                                    <span @class(['absolute left-0 top-1.5 h-[11px] w-[11px] rounded-full', 'bg-sand-300' => $gelap, 'bg-clay-500' => ! $gelap]) aria-hidden="true"></span>
                                    <div class="text-[15px] font-semibold">{{ $judul }}</div>
                                    <p @class(['mb-0 mt-0.5 text-sm leading-relaxed', 'text-[rgba(242,235,220,.85)]' => $gelap, 'text-ink-900/80' => ! $gelap])>{{ $isi }}</p>
                                </li>
                            @endforeach
                        </ol>

                        <div @class(['mt-auto flex flex-col gap-4 border-t pt-5 sm:flex-row sm:items-center sm:justify-between', 'border-[rgba(242,235,220,.18)]' => $gelap, 'border-cream-300' => ! $gelap])>
                            <p @class(['m-0 text-[13px] leading-snug', 'text-[rgba(242,235,220,.85)]' => $gelap, 'text-ink-900/80' => ! $gelap])>{{ $jalur['kaki'] }}</p>
                            <a href="{{ $jalur['jenis'] === 'menginap' ? route('laundry.pesan') : route('laundry.pesan', ['jenis' => $jalur['jenis']]) }}"
                               @class(['inline-flex h-12 flex-none items-center justify-center whitespace-nowrap rounded-md px-7 font-display text-xs font-bold uppercase tracking-[.18em] hover:no-underline',
                                   'bg-sand-300 text-brown-900 hover:bg-cream-500 hover:text-brown-900' => $gelap,
                                   'border border-clay-500 text-clay-600 hover:bg-cream-200 hover:text-clay-600' => ! $gelap])
                               data-tombol-jalur="{{ $jalur['jenis'] }}">{{ $jalur['tombol'] }}</a>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>

        {{-- Jenis cucian dan jam layanan --}}
        <div class="grid items-start gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
            <section class="wt-card p-5 sm:p-8" aria-labelledby="judul-jenis-cucian" data-jenis-cucian>
                <h2 id="judul-jenis-cucian" class="m-0 font-display text-[20px] font-extrabold text-brown-900">Yang kami terima</h2>
                <div class="mt-5 grid grid-cols-2 gap-4 sm:gap-6">
                    <div>
                        <div class="wt-micro-label text-status-available">Diterima</div>
                        <ul class="m-0 mt-3 flex list-none flex-col gap-2.5 p-0 sm:flex-row sm:flex-wrap sm:gap-2" data-diterima>
                            @foreach (InfoLaundry::DITERIMA as $x)
                                <li class="flex items-start gap-2 text-[13px] text-ink-900 max-sm:leading-snug sm:inline-flex sm:items-center sm:rounded-full sm:border sm:border-[rgba(92,158,103,.35)] sm:bg-[rgba(92,158,103,.08)] sm:py-1.5 sm:pl-2 sm:pr-3.5">
                                    <span class="flex h-[18px] w-[18px] flex-none items-center justify-center rounded-full bg-[rgba(92,158,103,.16)] text-status-available sm:bg-status-available sm:text-cream-50" aria-hidden="true">
                                        <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                                    </span>{{ $x }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <div>
                        <div class="wt-micro-label text-status-dirty">Tidak diterima</div>
                        <ul class="m-0 mt-3 flex list-none flex-col gap-2.5 p-0 sm:flex-row sm:flex-wrap sm:gap-2" data-tidak-diterima>
                            @foreach (InfoLaundry::TIDAK_DITERIMA as $x)
                                <li class="flex items-start gap-2 text-[13px] text-ink-900 max-sm:leading-snug sm:inline-flex sm:items-center sm:rounded-full sm:border sm:border-[rgba(212,81,74,.3)] sm:bg-[rgba(212,81,74,.06)] sm:py-1.5 sm:pl-2 sm:pr-3.5">
                                    <span class="flex h-[18px] w-[18px] flex-none items-center justify-center rounded-full bg-[rgba(212,81,74,.12)] text-status-dirty sm:bg-status-dirty sm:text-cream-50" aria-hidden="true">
                                        <svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                                    </span>{{ $x }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>
                <p class="mb-0 mt-5 text-xs text-ink-500 sm:mt-6">{{ InfoLaundry::CATATAN_JENIS }}</p>
            </section>

            {{-- clay-600 (bukan clay-500) supaya teks kecil cream tetap kontras --}}
            <section class="rounded-2xl bg-clay-600 p-5 text-cream-50 sm:p-8" aria-labelledby="judul-jam-laundry" data-jam-laundry>
                <h2 id="judul-jam-laundry" class="m-0 font-display text-[20px] font-extrabold">Jam layanan</h2>
                <dl class="m-0 mt-2 sm:mt-3">
                    @foreach (InfoLaundry::JAM_LAYANAN as [$nama, $hari, $jam])
                        <div class="flex items-center justify-between gap-4 border-b border-[rgba(255,253,246,.22)] py-2.5 last:border-b-0 sm:py-4">
                            <dt class="min-w-0 text-[13px] leading-snug text-[rgba(255,253,246,.88)]">{{ $nama }}<br class="max-sm:hidden"><span class="sm:hidden"> · </span>{{ $hari }}</dt>
                            <dd class="m-0 whitespace-nowrap font-display text-[15px] font-extrabold tabular-nums sm:text-[22px]">{{ $jam }}</dd>
                        </div>
                    @endforeach
                </dl>
                <p class="mb-0 mt-2 text-[11px] text-[rgba(255,253,246,.88)] sm:mt-3 sm:text-xs">{{ InfoLaundry::CATATAN_JAM }}</p>
            </section>
        </div>

        {{-- Tanya jawab: satu jawaban terbuka sekaligus; tombol asli sehingga bisa dipakai dengan keyboard --}}
        <section class="grid gap-5 sm:gap-8 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)] lg:gap-14" x-data="{ buka: 0 }" aria-labelledby="judul-tanya-laundry" data-tanya-laundry>
            <div>
                <div class="{{ $alis }}"><span class="h-px w-7 flex-none bg-clay-500" aria-hidden="true"></span>Tanya jawab</div>
                <h2 id="judul-tanya-laundry" class="mb-0 mt-2 font-display text-[20px] font-extrabold leading-tight text-brown-900 sm:text-[30px]">Masih ada pertanyaan?</h2>
                <p class="mb-0 mt-2 max-w-[360px] text-[14px] leading-relaxed text-ink-500 sm:mt-4 sm:text-[15px]">Ragu dengan pakaian Anda atau butuh layanan kilat? Tanyakan langsung ke resepsionis.</p>
                <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="mt-3 inline-flex items-center gap-2.5 pointer-coarse:min-h-11 text-[15px] font-semibold text-clay-600 hover:text-clay-500 sm:mt-5">
                    <x-tamu.ikon nama="whatsapp" ukuran="20" />Tanya lewat WhatsApp →
                </a>
            </div>
            <ul class="m-0 list-none border-t border-cream-300 p-0">
                @foreach (InfoLaundry::TANYA_JAWAB as $i => [$q, $a])
                    <li class="border-b border-cream-300">
                        <h3 class="m-0">
                            <button type="button" id="tanya-laundry-{{ $i }}" @click="buka = buka === {{ $i }} ? null : {{ $i }}"
                                    :aria-expanded="buka === {{ $i }}" aria-expanded="{{ $i === 0 ? 'true' : 'false' }}" aria-controls="jawab-laundry-{{ $i }}"
                                    class="group flex w-full items-center gap-4 border-0 bg-transparent px-1 py-3.5 text-left sm:py-5">
                                <span class="min-w-0 flex-1 text-[15px] font-semibold leading-snug text-ink-900 group-hover:text-clay-600 sm:text-base">{{ $q }}</span>
                                <span class="flex h-8 w-8 flex-none items-center justify-center rounded-full border border-cream-400 text-clay-500 sm:h-6 sm:w-6 sm:rounded-none sm:border-0" aria-hidden="true">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M5 12h14"/><path d="M12 5v14" class="origin-center transition-transform [transform-box:fill-box] duration-300" :class="buka === {{ $i }} && 'scale-y-0'"/></svg>
                                </span>
                            </button>
                        </h3>
                        <div id="jawab-laundry-{{ $i }}" role="region" aria-labelledby="tanya-laundry-{{ $i }}" x-show="buka === {{ $i }}" x-collapse.duration.300ms @if ($i !== 0) x-cloak @endif>
                            <p class="m-0 px-1 pb-4 text-sm leading-relaxed text-ink-500 sm:pb-5">{{ $a }}</p>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    {{-- HP: bilah bawah muncul setelah tombol "Pesan laundry" di atas lewat dari layar --}}
    @if ($harga > 0)
        <x-tamu.bilah-bawah label="Laundry kiloan" :nilai="$rp($harga).' / kg'" :href="route('laundry.pesan')" tombol="Pesan" pemicu="[data-pesan-atas]" />
    @endif
</div>
</x-layouts.guest>
