{{-- Kartu angka kepala Dashboard (DaftarKerja::kartu); kosong untuk peran tanpa kartu --}}
<div>{{-- satu elemen akar untuk Livewire --}}
@if ($ringkas)
    @php
        // Dashboard Admin: empat kartu sama tinggi, label huruf biasa, angka besar; "32 / 32" dengan "/ 32" kecil abu-abu
        $merah = collect($sistem)->where('status', 'merah');
        $warna = ['hijau' => 'bg-[rgba(92,158,103,.14)] text-status-available', 'merah' => 'bg-[rgba(212,81,74,.12)] text-status-dirty', 'abu' => 'bg-cream-200 text-ink-500'];
        $kotak = 'wt-card flex h-full min-w-0 flex-col rounded-xl px-4 py-3.5 text-ink-900';
    @endphp
    <div class="grid grid-cols-2 gap-3 xl:grid-cols-4" data-kartu-ringkas>
        @foreach ($kartu as $k)
            @php [$utama, $per] = array_pad(explode(' / ', $k['nilai'], 2), 2, null); @endphp
            <div wire:key="kr-{{ $k['kunci'] }}" data-kartu-ringkas-butir="{{ $k['kunci'] }}" class="{{ $kotak }}">
                <a href="{{ $k['url'] }}" class="block text-ink-900 hover:text-clay-600 hover:no-underline">
                    <span class="block text-[12px] sm:text-[13px] leading-snug text-ink-500 sm:truncate">{{ $k['label'] }}</span>
                    <span @class(['mt-1 block truncate font-display font-bold leading-tight tabular-nums', 'text-[26px]' => mb_strlen($utama) <= 8, 'text-[20px] sm:text-[24px]' => mb_strlen($utama) > 8])>{{ $utama }}@if ($per !== null)<span class="text-[15px] font-semibold text-ink-500"> / {{ $per }}</span>@endif</span>
                </a>
                @if ($k['kunci'] === 'staf-aktif' && $perPeran)
                    {{-- Staf aktif per peran: tautan ke Pengguna tersaring --}}
                    <span class="mt-1 flex flex-wrap gap-x-2 gap-y-0.5 text-[12px]" data-staf-per-peran>
                        @foreach ($perPeran as $r)
                            <a href="{{ route('staf.pengguna.index', ['peran' => $r['kode']]) }}" class="whitespace-nowrap text-ink-500 pointer-coarse:py-3.5 hover:text-clay-600" title="{{ $r['nama'] }}: {{ $r['jumlah'] }} orang">{{ $r['nama'] }} <span class="font-semibold tabular-nums text-ink-900">{{ $r['jumlah'] }}</span></a>
                        @endforeach
                    </span>
                @else
                    <span class="mt-1 block text-[12px] leading-snug text-ink-500 sm:truncate" title="{{ $k['ket'] }}">{{ $k['ket'] }}</span>
                    @if (! empty($k['merah']))
                        <span class="mt-0.5 block text-[12px] font-semibold leading-snug text-status-dirty sm:truncate" data-merah>{{ $k['merah'] }}</span>
                    @endif
                @endif
            </div>
        @endforeach
        @if ($sistem)
            <div class="{{ $kotak }}" data-kartu-kesehatan>
                <span class="block truncate text-[12px] sm:text-[13px] text-ink-500">Kesehatan sistem</span>
                <span class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($sistem as $l)
                        @if ($l['status'] === 'merah')
                            <a href="#peringatan-{{ $l['id'] }}" class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 pointer-coarse:min-h-11 text-[12px] font-medium hover:no-underline {{ $warna['merah'] }}"
                               title="{{ $l['nama'] }}: {{ $l['ket'] }}" data-lencana-sistem="merah">
                                <span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ $l['nama'] }}
                            </a>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[12px] font-medium {{ $warna[$l['status']] }}" title="{{ $l['nama'] }}: {{ $l['ket'] }}" data-lencana-sistem="{{ $l['status'] }}">
                                <span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ $l['nama'] }}<span class="sr-only">: {{ $l['ket'] }}</span>
                            </span>
                        @endif
                    @endforeach
                </span>
                <span @class(['mt-auto block pt-1.5 text-[12px]', 'font-semibold text-status-dirty' => $merah->isNotEmpty(), 'text-ink-500' => $merah->isEmpty()]) data-ringkasan-sistem>
                    {{ $merah->isEmpty() ? 'Semua layanan normal' : $merah->count().' layanan perlu perhatian' }}
                </span>
            </div>
        @endif
    </div>
@else
    @php
        // Dashboard Manager versi 4: kartu "Kamar hari ini" (batang terisi/kotor, legenda, empat ubin). Kartu lain
        // (Admin sekaligus Manager: staf, kamar, dan layanan aktif) tampil di kartu "Data master" dengan ubin yang sama.
        $k = collect($kartu)->keyBy('kunci');
        $kartuKamar = 'wt-card rounded-[20px] p-[18px] lg:p-5';
        $judul = 'm-0 font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900';
        $tautan = 'whitespace-nowrap text-[12.5px] font-semibold text-clay-600 hover:text-brown-800 hover:no-underline pointer-coarse:-my-3 pointer-coarse:py-3';
        $ubin = 'flex min-w-0 flex-col rounded-[14px] bg-cream-100 p-3 text-ink-900 hover:bg-row-hover hover:text-ink-900 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-clay-500';
        $tampilUbin = array_values(array_filter([
            isset($k['kedatangan']) ? ['kunci' => 'kedatangan', 'label' => 'Kedatangan', 'ikon' => ['tamu', 'kalender-panah'], 'nilai' => $k['kedatangan']['nilai'],
                'ket' => $k['kedatangan']['sudah'].' sudah check-in', 'url' => $k['kedatangan']['url'], 'judul' => $k['kedatangan']['label'].': '.$k['kedatangan']['nilai'].' reservasi, '.$k['kedatangan']['ket']] : null,
            isset($k['keberangkatan']) ? ['kunci' => 'keberangkatan', 'label' => 'Keberangkatan', 'ikon' => ['staf', 'keluar'], 'nilai' => $k['keberangkatan']['nilai'],
                'ket' => $k['keberangkatan']['sudah'].' kamar keluar', 'url' => $k['keberangkatan']['url'],
                'tambah' => $kamar && $kamar['terlambat'] > 0 ? $kamar['terlambat'].' lewat jam check-out' : null,
                'judul' => $k['keberangkatan']['label'].': '.$k['keberangkatan']['nilai'].' kamar, '.$k['keberangkatan']['ket']] : null,
            isset($k['kotor']) ? ['kunci' => 'kotor', 'label' => 'Kamar kotor', 'ikon' => ['staf', 'housekeeping'], 'nilai' => $k['kotor']['nilai'],
                'ket' => $k['kotor']['ket'], 'url' => $k['kotor']['url'], 'merah' => true, 'judul' => 'Kamar kotor: '.$k['kotor']['nilai'].', '.$k['kotor']['ket']] : null,
            $kamar && $tamuUrl ? ['kunci' => 'tamu', 'label' => 'Tamu menginap', 'ikon' => ['tamu', 'kasur'], 'nilai' => (string) $kamar['tamu']['reservasi'],
                'ket' => 'reservasi · '.$kamar['tamu']['kamar'].' kamar', 'url' => $tamuUrl, 'judul' => 'Tamu menginap: '.$kamar['tamu']['reservasi'].' reservasi, '.$kamar['tamu']['kamar'].' kamar'] : null,
        ]));
        $lain = $k->except(['terisi', 'kedatangan', 'keberangkatan', 'kotor'])->values();
        if ($kamar) {
            // Batang: Terisi lalu Kotor (kamar kosong kotor; kamar terisi yang kotor sudah dihitung di Terisi), sisanya krem
            $lebarTerisi = $kamar['tersedia'] > 0 ? min(100, $kamar['terisi'] / $kamar['tersedia'] * 100) : 0;
            $lebarKotor = $kamar['tersedia'] > 0 ? min(100 - $lebarTerisi, $kamar['kotorKosong'] / $kamar['tersedia'] * 100) : 0;
        }
    @endphp
    <div @class(['flex flex-col gap-4 lg:gap-[18px]', 'hidden' => ! $kartu]) data-kartu-ringkas>
        @if ($kamar || $tampilUbin)
            <section class="{{ $kartuKamar }}" aria-labelledby="judul-kamar-hari-ini" data-kamar-hari-ini>
                <div class="flex items-baseline justify-between gap-3">
                    <h2 id="judul-kamar-hari-ini" class="{{ $judul }}">Kamar hari ini</h2>
                    @isset($k['terisi'])
                        <a href="{{ $k['terisi']['url'] }}" class="{{ $tautan }}">Lihat kamar ›</a>
                    @endisset
                </div>
                @if ($kamar)
                    <div class="mt-3 flex items-end justify-between gap-3" wire:key="kr-terisi" data-kartu-ringkas-butir="terisi">
                        <p class="m-0 min-w-0 leading-none">
                            <span class="font-display text-[20px] sm:text-[26px] font-extrabold tabular-nums">{{ $kamar['terisi'] }}</span>
                            <span class="text-[12px] sm:text-[13px] text-ink-500">/ {{ $kamar['tersedia'] }} terisi</span>
                        </p>
                        <span class="flex-none whitespace-nowrap text-[12.5px] font-semibold tabular-nums">Okupansi {{ \App\Services\Laporan\Format::tampil($kamar['okupansi'], 'persen') }}</span>
                    </div>
                    <div class="mt-2.5 flex h-1.5 overflow-hidden rounded-full bg-cream-200" aria-hidden="true" data-batang-kamar>
                        <span class="h-full bg-clay-500" style="width: {{ round($lebarTerisi, 2) }}%"></span>
                        <span class="h-full bg-[rgba(180,72,60,.45)]" style="width: {{ round($lebarKotor, 2) }}%"></span>
                    </div>
                    <p class="m-0 mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-ink-500" data-legenda-kamar>
                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap"><span class="h-[7px] w-[7px] rounded-[2px] bg-clay-500" aria-hidden="true"></span>Terisi {{ $kamar['terisi'] }}</span>
                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap" title="Kosong kotor dan terisi kotor"><span class="h-[7px] w-[7px] rounded-[2px] bg-[rgba(180,72,60,.45)]" aria-hidden="true"></span>Kotor {{ $kamar['kotor'] }}</span>
                        <span class="inline-flex items-center gap-1.5 whitespace-nowrap"><span class="h-[7px] w-[7px] rounded-[2px] bg-cream-300" aria-hidden="true"></span>Siap {{ $kamar['siap'] }}</span>
                        <span class="whitespace-nowrap" data-proyeksi>+{{ $kamar['akanDatang'] }} akan datang · {{ $kamar['proyeksi'] }} bila semua datang</span>
                    </p>
                @endif
                @if ($tampilUbin)
                    <div class="mt-3.5 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
                        @foreach ($tampilUbin as $u)
                            <a href="{{ $u['url'] }}" wire:key="kr-{{ $u['kunci'] }}" data-kartu-ringkas-butir="{{ $u['kunci'] }}" class="{{ $ubin }}" title="{{ $u['judul'] }}">
                                <span class="flex min-w-0 items-center gap-1.5">
                                    <span @class(['flex h-[22px] w-[22px] flex-none items-center justify-center rounded-[7px]',
                                        'bg-[rgba(212,81,74,.10)] text-status-dirty' => ! empty($u['merah']), 'bg-cream-150 text-ink-500' => empty($u['merah'])])>
                                        @if ($u['ikon'][0] === 'staf')
                                            <x-staf.ikon :nama="$u['ikon'][1]" ukuran="13" />
                                        @else
                                            <x-tamu.ikon :nama="$u['ikon'][1]" ukuran="13" />
                                        @endif
                                    </span>
                                    <span class="truncate text-[11.5px] text-ink-500">{{ $u['label'] }}</span>
                                </span>
                                <span @class(['mt-2 font-display text-[21px] font-extrabold leading-none tabular-nums', 'text-status-dirty' => ! empty($u['merah'])])>{{ $u['nilai'] }}</span>
                                <span class="mt-1.5 truncate text-[11px] text-ink-500">{{ $u['ket'] }}</span>
                                @if (! empty($u['tambah']))
                                    <span class="truncate text-[11px] font-semibold text-ink-900" data-terlambat-check-out>{{ $u['tambah'] }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endif
            </section>
        @endif
        @if ($lain->isNotEmpty())
            <section class="{{ $kartuKamar }}" aria-labelledby="judul-data-master" data-data-master>
                <h2 id="judul-data-master" class="{{ $judul }}">Data master</h2>
                <div class="mt-3 grid grid-cols-2 gap-2.5 lg:grid-cols-3">
                    @foreach ($lain as $x)
                        <a href="{{ $x['url'] }}" wire:key="kr-{{ $x['kunci'] }}" data-kartu-ringkas-butir="{{ $x['kunci'] }}" class="{{ $ubin }}" title="{{ $x['label'] }}: {{ $x['nilai'] }}, {{ $x['ket'] }}">
                            <span class="truncate text-[11.5px] text-ink-500">{{ $x['label'] }}</span>
                            <span class="mt-2 font-display text-[21px] font-extrabold leading-none tabular-nums">{{ $x['nilai'] }}</span>
                            <span class="mt-1.5 truncate text-[11px] text-ink-500">{{ $x['ket'] }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endif
</div>
