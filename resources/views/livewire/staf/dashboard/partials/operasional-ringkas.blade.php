{{--
    Kartu "Operasional" Dashboard Admin (baca saja): Hari ini dan Bulan ini digabung dalam satu kartu dengan pilihan
    segmen, masing-masing grid 2 x 2 berpemisah tipis. Angka dari RingkasanDashboard dan PiutangService (sama dengan
    kartu Manager), tanpa tautan. $manager, $piutang.
--}}
@php
    use App\Services\Laporan\Format;
    use App\Services\Reservasi\FolioService;

    $h = collect($manager['hariIni'])->keyBy(fn ($k) => $k['kunci'] ?? $k['label']);
    $b = collect($manager['bulanIni'])->keyBy('label');
    $tamu = $h['tamu']['angka'];
    $terisi = $h['terisi']['angka'];
    $datang = $h['kedatangan']['angka'];
    $berangkat = $h['keberangkatan']['angka'];
    $transaksi = $h['transaksi'] ?? null;
    // Pendapatan bulan ini: kamar + F&B + laundry (jumlah tampilan dari angka yang sudah ada)
    $kunciUang = ['Pendapatan kamar', 'Pendapatan F&B', 'Pendapatan laundry'];
    $uang = ['label' => 'Pendapatan', 'nilai' => $b->only($kunciUang)->sum('nilai'), 'sebelum' => $b->only($kunciUang)->sum('sebelum'), 'format' => 'rp',
        'ket' => 'kamar, F&B, dan laundry'];
    $bulan = array_values(array_filter([
        $uang,
        isset($b['Pendapatan kamar']) ? $b['Pendapatan kamar'] + ['ket' => 'malam yang diakui bulan ini'] : null,
        isset($b['Okupansi rata-rata']) ? $b['Okupansi rata-rata'] + ['ket' => '1–'.today()->translatedFormat('j M')] : null,
        isset($b['ADR']) ? $b['ADR'] + ['ket' => 'rata-rata harga kamar per malam'] : null,
    ]));
    // HP (di bawah lg): ubin krem bergaya Dashboard Manager versi 4 dengan kotak ikon 22px dan label pendek;
    // lg ke atas: grid 2 x 2 berpemisah tipis seperti sebelumnya (nilai lama dikunci di lg:)
    $sel = 'min-w-0 rounded-[14px] bg-cream-100 p-3 lg:rounded-none lg:bg-transparent lg:border-cream-200 lg:p-3.5';
    $grid = 'mt-3 grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)] gap-2 lg:mt-0 lg:grid-cols-2 lg:gap-0 lg:[&>*:nth-child(odd)]:border-r lg:[&>*:nth-child(-n+2)]:border-b';
    $angka = 'mt-2 font-display text-[21px] font-extrabold leading-none tabular-nums lg:mt-1 lg:text-[22px]';
    $label = 'block truncate text-[12px] text-ink-500 max-lg:hidden';
    $labelHp = 'flex min-w-0 items-center gap-1.5 lg:hidden';
    $ikonHp = 'flex h-[22px] w-[22px] flex-none items-center justify-center rounded-[7px] bg-cream-150 text-ink-500';
    $ketHp = 'mt-1.5 block truncate text-[11px] text-ink-500 lg:hidden';
    $ketLg = 'mt-1 block text-[12px] text-ink-500 max-lg:hidden';
    $ikonBulan = ['Pendapatan' => ['staf', 'keuangan'], 'Pendapatan kamar' => ['tamu', 'kasur'], 'Okupansi rata-rata' => ['staf', 'kamar'], 'ADR' => ['tamu', 'dompet']];
    $baris = 'mt-2 flex items-center justify-between gap-3 rounded-xl bg-cream-100 px-3 py-2.5 text-[13px] lg:mt-0 lg:rounded-none lg:border-t lg:border-cream-300 lg:bg-transparent lg:px-4 lg:py-3';
@endphp

<section class="wt-card rounded-[20px] p-4 lg:rounded-xl lg:p-0" x-data="{ tab: 'hari' }" aria-labelledby="judul-operasional" data-operasional-ringkas>
    <header class="flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-center lg:justify-between lg:gap-2 lg:border-b lg:border-cream-300 lg:px-4 lg:py-3">
        <h2 id="judul-operasional" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900 lg:font-sans lg:text-[15px] lg:font-semibold lg:normal-case lg:tracking-normal">Operasional</h2>
        <div role="tablist" aria-label="Periode" class="flex w-full rounded-lg bg-cream-200 p-0.5 text-[12px] lg:inline-flex lg:w-auto">
            @foreach (['hari' => 'Hari ini', 'bulan' => 'Bulan ini'] as $k => $l)
                <button type="button" role="tab" @click="tab = '{{ $k }}'" :aria-selected="(tab === '{{ $k }}').toString()" aria-selected="{{ $k === 'hari' ? 'true' : 'false' }}"
                        :class="tab === '{{ $k }}' ? 'bg-white font-semibold text-ink-900 shadow-wt-xs' : 'text-ink-500'"
                        class="h-[30px] flex-1 rounded-md border-0 bg-transparent px-3 py-1 lg:h-auto lg:flex-none pointer-coarse:py-2" data-segmen="{{ $k }}">{{ $l }}</button>
            @endforeach
        </div>
    </header>

    {{-- Hari ini --}}
    <div x-show="tab === 'hari'" role="tabpanel" data-panel-hari>
        <div class="{{ $grid }}">
            <div class="{{ $sel }}" data-kotak="tamu">
                <span class="{{ $labelHp }}"><span class="{{ $ikonHp }}"><x-tamu.ikon nama="kasur" ukuran="13" /></span><span class="truncate text-[11px] text-ink-500">Menginap</span></span>
                <span class="{{ $label }}">Tamu menginap</span>
                <div class="{{ $angka }}">{{ $tamu['reservasi'] }}</div>
                <span class="{{ $ketHp }}">{{ $tamu['kamar'] }} kamar</span>
                <span class="{{ $ketLg }}">reservasi · {{ $tamu['kamar'] }} kamar</span>
            </div>
            <div class="{{ $sel }}" data-kotak="okupansi">
                <span class="{{ $labelHp }}"><span class="{{ $ikonHp }}"><x-staf.ikon nama="kamar" ukuran="13" /></span><span class="truncate text-[11px] text-ink-500">Okupansi</span></span>
                <span class="{{ $label }}">Okupansi malam ini</span>
                <div class="{{ $angka }}">{{ $h['okupansi']['nilai'] }}</div>
                <span class="{{ $ketHp }}">{{ $terisi['terisi'] }} / {{ $terisi['tersedia'] }} kamar</span>
                <span class="{{ $ketLg }}">{{ $h['okupansi']['angka']['proyeksi'] }} bila semua datang · {{ $terisi['terisi'] }}/{{ $terisi['tersedia'] }} kamar terisi</span>
            </div>
            <div class="{{ $sel }}" data-kotak="kedatangan">
                <span class="{{ $labelHp }}"><span class="{{ $ikonHp }}"><x-tamu.ikon nama="kalender-panah" ukuran="13" /></span><span class="truncate text-[11px] text-ink-500">Datang</span></span>
                <span class="{{ $label }}">Kedatangan</span>
                <div class="{{ $angka }}">{{ $datang['sudah'] }}<span class="text-[15px] font-bold text-ink-500"> / {{ $datang['sudah'] + $datang['belum'] }}</span></div>
                <span class="mt-1.5 block truncate text-[11px] text-ink-500 lg:mt-1 lg:whitespace-normal lg:text-[12px]">{{ $datang['belum'] }} belum check-in</span>
            </div>
            <div class="{{ $sel }}" data-kotak="keberangkatan">
                <span class="{{ $labelHp }}"><span class="{{ $ikonHp }}"><x-staf.ikon nama="keluar" ukuran="13" /></span><span class="truncate text-[11px] text-ink-500">Berangkat</span></span>
                <span class="{{ $label }}">Keberangkatan</span>
                <div class="{{ $angka }}">{{ $berangkat['sudah'] }}</div>
                <span class="{{ $ketHp }}">{{ $berangkat['lagi'] }} lagi</span>
                <span class="{{ $ketLg }}">sudah keluar · {{ $berangkat['lagi'] }} lagi</span>
                @if ($berangkat['terlambat'] > 0)
                    <span class="block truncate text-[11px] font-semibold text-status-dirty lg:whitespace-normal lg:text-[12px]" data-terlambat-check-out>{{ $berangkat['terlambat'] }} terlambat<span class="max-lg:hidden"> check-out</span></span>
                @endif
            </div>
        </div>
        @if ($transaksi)
            <div class="{{ $baris }}" data-transaksi-hari-ini>
                <span class="group relative min-w-0" x-data="{ buka: false }" @click.outside="buka = false" @keydown.escape="buka = false">
                    <span class="font-semibold max-lg:block max-lg:text-[12.5px] max-lg:font-normal max-lg:text-ink-500">Transaksi hari ini</span> <span class="text-ink-500 max-lg:text-[11px]"><span class="max-lg:hidden">· </span>{{ $transaksi['ket'] }}</span>
                    @if (! empty($transaksi['rincian']))
                        <button type="button" @click="buka = ! buka" :aria-expanded="buka" class="ml-1 inline-flex h-4 w-4 pointer-coarse:-m-3.5 pointer-coarse:ml-0 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full border-0 bg-transparent p-0 align-middle text-ink-500 hover:text-ink-900" aria-label="Rincian metode: {{ implode(', ', $transaksi['rincian']) }}">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                        </button>
                        <span role="tooltip" class="pointer-events-none invisible absolute bottom-full left-0 z-20 mb-1 flex w-56 flex-col gap-0.5 rounded-md bg-ink-900 px-3 py-2 text-[12px] tabular-nums text-cream-50 opacity-0 shadow-wt-md transition-opacity group-focus-within:visible group-focus-within:opacity-100 group-hover:visible group-hover:opacity-100 max-w-[calc(100vw-2rem)]" :class="buka && '!visible !opacity-100'" data-rincian-metode>
                            @foreach ($transaksi['rincian'] as $r)<span>{{ $r }}</span>@endforeach
                        </span>
                    @endif
                </span>
                <span class="flex-none font-display text-[16px] font-extrabold tabular-nums lg:text-[15px]">{{ $transaksi['nilai'] }}</span>
            </div>
        @endif
    </div>

    {{-- Bulan ini: 1 sampai hari ini dibanding tanggal yang sama bulan lalu --}}
    <div x-show="tab === 'bulan'" x-cloak role="tabpanel" data-panel-bulan>
        <div class="{{ $grid }}">
            @foreach ($bulan as $k)
                @php $u = Format::perubahan($k['nilai'], $k['sebelum']); $teks = Format::teksPerubahan($k['nilai'], $k['sebelum']); @endphp
                @php $ib = $ikonBulan[$k['label']] ?? ['staf', 'laporan']; @endphp
                <div class="{{ $sel }}" data-kotak-bulan="{{ $k['label'] }}">
                    <span class="{{ $labelHp }}"><span class="{{ $ikonHp }}">@if ($ib[0] === 'staf')<x-staf.ikon :nama="$ib[1]" ukuran="13" />@else<x-tamu.ikon :nama="$ib[1]" ukuran="13" />@endif</span><span class="truncate text-[11px] text-ink-500">{{ $k['label'] }}</span></span>
                    <span class="{{ $label }}">{{ $k['label'] }}</span>
                    <div class="mt-2 truncate font-display text-[17px] font-extrabold leading-tight tabular-nums lg:mt-1 lg:text-[18px]">{{ Format::tampil($k['nilai'], $k['format']) }}</div>
                    <span class="mt-1 flex min-w-0 flex-wrap items-center gap-x-1.5 text-[11px] text-ink-500 lg:text-[12px]">
                        @if ($teks)
                            <span @class(['inline-flex items-center gap-0.5 font-semibold', 'text-status-available' => $u['arah'] === 'naik', 'text-status-dirty' => $u['arah'] === 'turun'])
                                  title="Bulan lalu {{ Format::tampil($k['sebelum'], $k['format']) }}">{{ $u['arah'] === 'naik' ? '↑' : ($u['arah'] === 'turun' ? '↓' : '→') }} {{ $teks }}</span>
                        @else
                            <span>{{ $k['ket'] }}</span>
                        @endif
                    </span>
                </div>
            @endforeach
        </div>
        @if ($piutang)
            <div class="{{ $baris }}" data-kartu-piutang>
                <span class="min-w-0"><span class="font-semibold max-lg:block max-lg:text-[12.5px] max-lg:font-normal max-lg:text-ink-500">Piutang instansi</span>
                    <span @class(['block text-[11px] lg:text-[12px]', 'font-semibold text-status-dirty' => $piutang['lewat'] > 0, 'text-ink-500' => $piutang['lewat'] <= 0])>{{ $piutang['jumlahLewat'] }} tagihan lewat jatuh tempo{{ $piutang['lewat'] > 0 ? ' · '.FolioService::rp($piutang['lewat']) : '' }}</span></span>
                <span class="flex-none font-display text-[16px] font-extrabold tabular-nums lg:text-[15px]">{{ FolioService::rp($piutang['total']) }}</span>
            </div>
        @endif
    </div>
</section>
<p class="m-0 mt-2 text-[12px] text-ink-500 max-lg:text-center">Tampilan baca saja · laporan lengkap ada di menu Manager</p>
