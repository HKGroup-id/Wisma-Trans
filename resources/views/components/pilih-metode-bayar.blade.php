@props([
    'awal' => null,      // kode metode yang sudah dipilih (isian sebelumnya dari server)
    'wire' => null,      // properti Livewire yang diisi metode terpilih (halaman pesan kamar)
    'id' => 'metode-bayar',
    'catatan' => null,   // satu baris di bawah kotak, misalnya batas bayar uang muka
    'kecuali' => [],     // kode metode yang tidak ditawarkan, misalnya gerai ritel untuk pesanan makanan
    'catatanMidtrans' => true, // baris "Pembayaran diproses aman oleh Midtrans."; dimatikan di halaman pesan kamar
])
@php
    use App\Services\Keuangan\PembayaranMidtrans;

    // Pilihan metode bayar (accordion). Logika Alpine: resources/js/pilih-metode-bayar.js. Induk menerima pilihan lewat
    // event metode-dipilih (detail = kode metode) atau properti Livewire $wire.
    $kelompok = PembayaranMidtrans::kelompokTampil(kecuali: $kecuali);
    $semuaMetode = collect($kelompok)->flatMap(fn ($g) => $g['metode']);
    $cfg = [
        'awal' => $awal,
        'aktif' => $semuaMetode->pluck('kunci')->values()->all(),
        'kelompok' => array_map(fn ($g) => ['kunci' => $g['kunci'], 'metode' => array_column($g['metode'], 'kunci')], $kelompok),
        'kelompokAwal' => PembayaranMidtrans::KELOMPOK_AWAL,
        'bawaan' => PembayaranMidtrans::METODE_BAWAAN,
        'nama' => $semuaMetode->pluck('pendek', 'kunci')->all(),
        'petunjuk' => $semuaMetode->pluck('ket', 'kunci')->all(),
        'tersembunyi' => collect($kelompok)->where('kunci', 'va')->flatMap(fn ($g) => array_slice(array_column($g['metode'], 'kunci'), PembayaranMidtrans::VA_TAMPIL))->values()->all(),
        'wire' => $wire,
    ];
@endphp

<div {{ $attributes->merge(['class' => '@container min-w-0']) }} @wt-buka-bagian="bukaUntuk($event.target)" x-data="pilihMetodeBayar(@js($cfg))" data-pilih-metode>
    <div class="divide-y divide-cream-300 overflow-hidden rounded-lg border border-cream-300 bg-cream-50">
        @foreach ($kelompok as $g)
            @php
                $k = $g['kunci'];
                $jumlahLogo = count($g['logo']);
                $pertama = $g['metode'][0]['kunci'];
                $sisaBank = $k === 'va' ? max(0, count($g['metode']) - PembayaranMidtrans::VA_TAMPIL) : 0;
            @endphp
            {{-- Kelompok terpilih: latar krem tipis dan garis kiri tembaga 3px --}}
            <div data-kelompok-metode="{{ $k }}" class="transition-colors duration-150"
                 :class="kelompokTerpilih === @js($k) && 'bg-[rgba(181,113,74,.06)] shadow-[inset_3px_0_0_var(--color-clay-500)]'">
                {{-- Baris: radio · teks (judul, keterangan atau pilihan, logo) · chevron; seluruh baris dapat diklik --}}
                <button type="button" id="{{ $id }}-kepala-{{ $k }}" aria-controls="{{ $id }}-isi-{{ $k }}" aria-expanded="false"
                        :aria-expanded="(terbuka === @js($k)).toString()" @click="buka(@js($k))" data-kepala-kelompok
                        class="grid min-h-14 w-full grid-cols-[20px_1fr_auto] items-center gap-x-3 border-0 bg-transparent px-4 py-3.5 text-left hover:bg-[rgba(181,113,74,.04)] focus-visible:shadow-[inset_0_0_0_2px_var(--color-clay-500)]">
                    <span class="h-[18px] w-[18px] rounded-full border bg-white transition-[border-width] duration-150" aria-hidden="true"
                          :class="kelompokTerpilih === @js($k) ? 'border-[5px] border-clay-500' : 'border-cream-400'"></span>
                    {{-- Logo di baris ketiga; panel di atas 420px: di kanan judul bila muat (flex-wrap), kalau tidak turun sendiri --}}
                    <span class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                        <span class="whitespace-nowrap text-[15px] font-semibold leading-snug text-ink-900" data-judul-kelompok>{{ $g['judul'] }}</span>
                        <span class="order-3 flex h-[18px] min-w-0 basis-full items-center gap-2 overflow-hidden @min-[420px]:order-2 @min-[420px]:ml-auto @min-[420px]:basis-auto" aria-hidden="true" data-logo-kelompok>
                            {{-- Maks 4 logo lalu "+n"; panel sempit (di bawah 340px) cukup 3 logo agar lencana tetap terlihat --}}
                            @foreach (array_slice($g['logo'], 0, 4) as $i => $logo)
                                <img src="{{ $logo }}" alt="" loading="lazy" @class(['h-4 w-auto max-w-[40px] flex-none object-contain', '@max-[340px]:hidden' => $i === 3 && $jumlahLogo > 4])>
                            @endforeach
                            @if ($jumlahLogo > 4)
                                <span class="flex-none rounded-full bg-cream-200 px-1.5 text-[11px] font-semibold leading-[18px] tabular-nums text-ink-500 @min-[340px]:hidden">+{{ $jumlahLogo - 3 }}</span>
                                <span class="flex-none rounded-full bg-cream-200 px-1.5 text-[11px] font-semibold leading-[18px] tabular-nums text-ink-500 @max-[340px]:hidden">+{{ $jumlahLogo - 4 }}</span>
                            @endif
                        </span>
                        <span class="order-2 min-w-0 basis-full @min-[420px]:order-3">
                            <span x-show="kelompokTerpilih !== @js($k)" class="block truncate text-xs leading-snug text-ink-500" data-ket-kelompok>{{ $g['ket'] }}</span>
                            <span x-show="kelompokTerpilih === @js($k)" x-cloak x-text="'✓ ' + nama(terpilih)" class="block truncate text-xs font-semibold leading-snug text-clay-600" data-ringkas-pilihan></span>
                        </span>
                    </span>
                    <svg class="text-ink-500 transition-transform duration-150" :class="terbuka === @js($k) && 'rotate-180'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>

                <div id="{{ $id }}-isi-{{ $k }}" role="region" aria-labelledby="{{ $id }}-kepala-{{ $k }}" x-show="terbuka === @js($k)" x-collapse.duration.150ms x-cloak>
                    <div class="px-4 pb-4 pt-0.5">
                        <div role="radiogroup" aria-label="{{ $g['judul'] }}" aria-required="true" @class(['grid gap-2.5', 'grid-cols-2' => $k === 'va', 'grid-cols-2 @min-[480px]:grid-cols-3' => $k !== 'va']) @keydown="panah($event)">
                            @foreach ($g['metode'] as $i => $m)
                                <div role="radio" data-metode="{{ $m['kunci'] }}" aria-checked="false" tabindex="-1"
                                     :aria-checked="(terpilih === @js($m['kunci'])).toString()" :tabindex="tabUbin(@js($k), @js($m['kunci']), @js($pertama))"
                                     @click="pilih(@js($m['kunci']))" @keydown.space.prevent="pilih(@js($m['kunci']))" @keydown.enter.prevent="pilih(@js($m['kunci']))"
                                     @if ($k === 'va' && $i >= PembayaranMidtrans::VA_TAMPIL) x-show="semuaBank" x-cloak @endif
                                     @class(['relative flex min-w-0 cursor-pointer select-none rounded-lg border bg-white transition-colors duration-150 hover:border-clay-400 focus-visible:shadow-[0_0_0_3px_rgba(181,113,74,.45)]',
                                             'min-h-12 flex-col items-start justify-center gap-1 py-2 pl-3 pr-7 text-left @min-[400px]:flex-row @min-[400px]:items-center @min-[400px]:gap-2.5' => $k === 'va',
                                             'min-h-[88px] flex-col items-center justify-center gap-1.5 px-2 pb-2.5 pt-3 text-center' => $k !== 'va'])
                                     :class="terpilih === @js($m['kunci']) ? 'border-clay-500 shadow-[0_0_0_1px_var(--color-clay-500)]' : 'border-cream-300'">
                                    <span @class(['flex items-center gap-1', 'h-5 w-11 flex-none justify-start @min-[400px]:justify-center' => $k === 'va', 'h-6 max-w-full justify-center' => $k !== 'va'])>
                                        @foreach ($m['logo'] as $logo)
                                            <img src="{{ $logo }}" alt="" loading="lazy" @class(['w-auto object-contain', 'h-5 max-w-[44px]' => $k === 'va', 'h-6 max-w-[96px]' => $k !== 'va' && count($m['logo']) === 1, 'h-[18px] max-w-[34px]' => $k !== 'va' && count($m['logo']) > 1])>
                                        @endforeach
                                    </span>
                                    @if ($m['logoKecil'])
                                        <span class="-mt-0.5 flex items-center justify-center gap-1" aria-hidden="true">
                                            @foreach ($m['logoKecil'] as $logo)
                                                <img src="{{ $logo }}" alt="" loading="lazy" class="h-3 w-auto max-w-[44px] object-contain">
                                            @endforeach
                                        </span>
                                    @endif
                                    <span class="min-w-0 text-[13px] font-semibold leading-tight text-ink-900">{{ $m['pendek'] }}</span>
                                    @if ($m['lencana'])
                                        <span class="rounded-full bg-[rgba(92,158,103,.16)] px-1.5 py-px text-[11px] font-bold uppercase tracking-[.06em] sm:text-[9px] text-status-available">{{ $m['lencana'] }}</span>
                                    @endif
                                    <span x-show="terpilih === @js($m['kunci'])" x-cloak class="absolute right-1.5 top-1.5 flex h-4 w-4 items-center justify-center rounded-full bg-clay-500 text-cream-50" aria-hidden="true">
                                        <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
                                    </span>
                                </div>
                            @endforeach
                        </div>
                        @if ($sisaBank > 0)
                            <button type="button" x-show="! semuaBank" @click="semuaBank = true" data-tampilkan-bank
                                    class="mt-2.5 inline-flex items-center gap-1.5 rounded border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:text-clay-500 hover:underline">
                                Tampilkan bank lain ({{ $sisaBank }})
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                            </button>
                        @endif
                        <p x-show="kelompokTerpilih === @js($k)" x-cloak x-text="petunjuk(terpilih)" class="mb-0 mt-3 text-[13px] leading-snug text-ink-900" data-petunjuk-metode></p>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if ($catatan)
        <p class="mb-0 mt-3 text-xs leading-relaxed text-ink-500" data-batas-bayar>{{ $catatan }}</p>
    @endif
    @if ($catatanMidtrans)
    <p @class(['mb-0 flex items-center gap-1.5 text-xs text-ink-500', 'mt-1.5' => $catatan, 'mt-3' => ! $catatan])>
        <svg class="flex-none text-status-available" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>
        Pembayaran diproses aman oleh Midtrans.
    </p>
    @endif
</div>
