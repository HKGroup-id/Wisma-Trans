{{-- Satu butir daftar kerja satu baris: titik warna (merah mendesak, kuning hari ini, abu informasi, hijau beres), judul tebal,
     keterangan kecil, angka di kanan, tautan "Buka ›". Variabel: $b (butir DaftarKerja), $kunciPeran. --}}
@php
    $titik = ['merah' => 'bg-status-dirty', 'kuning' => 'bg-status-maintenance', 'abu' => 'bg-cream-400'];
    $angka = ['merah' => 'text-status-dirty', 'kuning' => 'text-[#9A6B12]', 'abu' => 'text-ink-900'];
@endphp
<li wire:key="kb-{{ $kunciPeran }}-{{ $b['kunci'] }}" data-butir="{{ $b['kunci'] }}" data-tingkat="{{ $b['beres'] ? 'beres' : $b['tingkat'] }}"
    @class(['flex min-w-0 items-center gap-3 py-2.5', 'opacity-60' => $b['beres']])>
    <span @class(['h-2 w-2 flex-none rounded-full', $b['beres'] ? 'bg-status-available' : $titik[$b['tingkat']]]) aria-hidden="true"></span>
    <span class="min-w-0 flex-1">
        <span @class(['block truncate text-[13px] leading-snug', 'font-semibold text-ink-900' => ! $b['beres'], 'text-ink-500' => $b['beres']])>{{ $b['judul'] }}</span>
        <span class="block truncate text-[12px] text-ink-500" title="{{ $b['ket'] }}">{{ $b['beres'] ? 'Beres' : $b['ket'] }}</span>
    </span>
    @unless ($b['beres'])
        <span @class(['flex-none font-display text-[17px] font-extrabold tabular-nums', $angka[$b['tingkat']]]) data-angka>{{ $b['angka'] }}</span>
        <a href="{{ $b['url'] }}" class="inline-flex flex-none items-center whitespace-nowrap text-[13px] font-semibold text-clay-600 hover:text-clay-500 hover:no-underline pointer-coarse:min-h-11 pointer-coarse:min-w-11">Buka ›</a>
    @endunless
</li>
