@props([
    'kelompok',               // App\Services\Reservasi\DetailMenginap::kelompok() / dariReservasi()
    'masuk' => null,          // kosong: kotak tanggal dan baris kebijakan tidak tampil
    'keluar' => null,
    'kebijakan' => null,      // DetailMenginap::kebijakan(); kosong: baris kebijakan dan modalnya tidak tampil
    'tamuKosong' => null,     // teks bila jumlah tamu tidak tercatat; null = barisnya disembunyikan
    'sarapanPilih' => false,  // keterangan sarapan menyebut sarapan tambahan dapat dipilih di atas (halaman pesan kamar)
    'rinciTerbuka' => false,  // "Rincian per kamar" terbuka sejak awal (layar Check-in)
    'id' => 'detail-menginap',
])
{{--
    Kartu "Detail menginap": tanggal check-in/out dengan jamnya, satu blok per tipe kamar (tamu, kasur + extra bed,
    sarapan, dan "Rincian per kamar" yang bisa dilipat), dan dua baris kebijakan yang membuka x-modal-kebijakan.
    Lebih dari dua tipe: dua blok pertama tampil, sisanya di balik tombol "Lihat N tipe lainnya".
--}}
@php
    use App\Services\Reservasi\DetailMenginap;
    use App\Services\Reservasi\ReservasiService;

    $baris = 'flex items-start gap-2.5';
    $ikon = 'mt-px text-ink-500';
    $tombolInfo = 'flex h-6 w-6 pointer-coarse:-m-2.5 pointer-coarse:h-11 pointer-coarse:w-11 flex-none items-center justify-center rounded-full border-0 bg-transparent p-0 text-ink-500 hover:bg-cream-200 hover:text-clay-600';
    $kebijakan = $masuk ? $kebijakan : null;
    $tampilAwal = 2;
    $sisaTipe = max(0, count($kelompok) - $tampilAwal);
@endphp
<div {{ $attributes }} x-data="{ semuaTipe: false }" data-detail-menginap>
    @if ($masuk && $keluar)
        <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] items-center gap-2 rounded-lg bg-cream-150 px-3.5 py-3" data-kotak-tanggal>
            <div class="min-w-0">
                <div class="text-xs text-ink-500">Check-in</div>
                <div class="mt-0.5 text-[15px] font-bold text-ink-900">{{ DetailMenginap::tanggalPendek($masuk) }}</div>
                <div class="text-xs text-ink-500 sm:whitespace-nowrap">Dari {{ ReservasiService::jamCheckIn() }} WITA</div>
            </div>
            <div class="flex flex-col items-center text-xs text-ink-500">
                <span class="whitespace-nowrap">{{ (int) $masuk->diffInDays($keluar) }} malam</span>
                <x-tamu.ikon nama="panah-kanan" ukuran="16" />
            </div>
            <div class="min-w-0 text-right">
                <div class="text-xs text-ink-500">Check-out</div>
                <div class="mt-0.5 text-[15px] font-bold text-ink-900">{{ DetailMenginap::tanggalPendek($keluar) }}</div>
                <div class="text-xs text-ink-500 sm:whitespace-nowrap">Sebelum {{ DetailMenginap::jamKeluar() }} WITA</div>
            </div>
        </div>
    @endif

    @foreach ($kelompok as $i => $g)
        <div @class(['mt-4' => $masuk || ! $loop->first]) @if ($i >= $tampilAwal) x-show="semuaTipe" x-cloak @endif data-blok-menginap>
            <div class="text-[15px] font-bold text-ink-900">{{ $g['judul'] }}</div>
            <ul class="m-0 mt-2 flex list-none flex-col gap-1.5 p-0 text-sm leading-snug text-ink-900">
                @if ($g['tamu'] || $tamuKosong)
                    <li class="{{ $baris }}" data-baris-tamu>
                        <x-tamu.ikon nama="orang" class="{{ $ikon }}" />
                        <span @class(['min-w-0', 'text-ink-500' => ! $g['tamu']])>{{ $g['tamu'] ?? $tamuKosong }}</span>
                    </li>
                @endif
                {{-- Jenis kasur dan extra bed satu baris: "3 Twin Single, 2 Double · 3 extra bed" --}}
                <li class="{{ $baris }}" data-baris-kasur><x-tamu.ikon nama="kasur" class="{{ $ikon }}" /><span class="min-w-0">{{ $g['kasur'] }}</span></li>
                <li class="{{ $baris }} relative" x-data="{ info: false }" @click.outside="info = false" @keydown.escape="info = false" data-baris-sarapan>
                    <span class="relative mt-px flex-none text-ink-500">
                        <x-tamu.ikon nama="sarapan" />
                        <span class="absolute -bottom-0.5 -right-1 flex h-3 w-3 items-center justify-center rounded-full bg-status-available text-cream-50 ring-2 ring-cream-50" aria-hidden="true">
                            <svg width="7" height="7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                        </span>
                    </span>
                    <span class="min-w-0 flex-1">{{ $g['sarapan'] }}</span>
                    <button type="button" @click="info = ! info" :aria-expanded="info" aria-controls="{{ $id }}-sarapan-{{ $i }}" aria-label="Keterangan sarapan" class="{{ $tombolInfo }}">
                        <x-tamu.ikon nama="info" ukuran="16" />
                    </button>
                    <div id="{{ $id }}-sarapan-{{ $i }}" x-show="info" x-cloak x-transition.opacity.duration.120ms role="note"
                         class="absolute right-0 top-full z-20 mt-1.5 w-[min(280px,100%)] rounded-md border border-cream-300 bg-cream-50 p-3 text-xs leading-relaxed text-ink-900 shadow-wt-lg" data-info-sarapan>
                        Sarapan sudah termasuk {{ $g['sarapanPerKamar'] !== null ? 'untuk '.$g['sarapanPerKamar'].' orang per kamar' : 'sesuai jenis kasur tiap kamar' }}, ditambah 1 orang untuk setiap extra bed{{ $sarapanPilih ? '; sarapan tambahan dapat dipilih di atas.' : '.' }}
                    </div>
                </li>
            </ul>
            {{-- Rincian per kamar (lebih dari satu kamar tipe ini), dilipat kecuali di layar Check-in --}}
            @if ($g['rinci'])
                <div x-data="{ rinci: @js((bool) $rinciTerbuka) }" class="mt-1.5 pl-[28px]">
                    <button type="button" @click="rinci = ! rinci" :aria-expanded="rinci.toString()" aria-expanded="{{ $rinciTerbuka ? 'true' : 'false' }}" aria-controls="{{ $id }}-rinci-{{ $i }}"
                            class="inline-flex items-center gap-1 border-0 bg-transparent p-0 text-[13px] font-medium text-clay-600 hover:text-clay-500" data-tombol-rinci>
                        Rincian per kamar
                        <svg class="transition-transform duration-150" :class="rinci && 'rotate-180'" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <ul id="{{ $id }}-rinci-{{ $i }}" x-show="rinci" @unless ($rinciTerbuka) x-cloak @endunless
                        class="m-0 mt-1 flex list-none flex-col gap-0.5 p-0 text-[13px] leading-snug text-ink-500" data-rinci-kamar>
                        @foreach ($g['rinci'] as $teksKamar)
                            <li>{{ $teksKamar }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    @endforeach
    @if ($sisaTipe)
        <button type="button" x-show="! semuaTipe" @click="semuaTipe = true" class="mt-3 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 underline underline-offset-2 hover:text-clay-500" data-lihat-tipe-lain>
            Lihat {{ $sisaTipe }} tipe lainnya
        </button>
    @endif

    @if ($kebijakan)
        <ul class="m-0 mt-4 flex list-none flex-col gap-1.5 border-t border-cream-300 p-0 pt-3 text-sm leading-snug text-ink-900" x-data data-baris-kebijakan>
            <li class="flex items-center gap-2.5">
                <x-tamu.ikon nama="kalender-silang" class="text-ink-500" />
                <span class="min-w-0 flex-1">Kebijakan pembatalan berlaku</span>
                <button type="button" @click="$dispatch('buka-kebijakan', { id: @js($id.'-kebijakan'), asal: $el })" aria-haspopup="dialog" aria-label="Lihat kebijakan pembatalan" class="{{ $tombolInfo }}" data-buka-kebijakan>
                    <x-tamu.ikon nama="info" ukuran="16" />
                </button>
            </li>
            <li class="flex items-center gap-2.5">
                <x-tamu.ikon nama="kalender-panah" class="text-ink-500" />
                <span class="min-w-0 flex-1" data-baris-ubah>{{ $kebijakan['barisUbah'] }}</span>
                <button type="button" @click="$dispatch('buka-kebijakan', { id: @js($id.'-kebijakan'), asal: $el })" aria-haspopup="dialog" aria-label="Lihat kebijakan ubah tanggal" class="{{ $tombolInfo }}">
                    <x-tamu.ikon nama="info" ukuran="16" />
                </button>
            </li>
        </ul>
        <x-modal-kebijakan :kebijakan="$kebijakan" :id="$id.'-kebijakan'" />
    @endif
</div>
