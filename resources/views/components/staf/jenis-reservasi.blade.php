@props(['reservasi'])
@php
    // Jenis reservasi, sama dengan penentuan sebelumnya: walk_in = Datang langsung, ada pengajuan = Instansi, selain itu Online
    $r = $reservasi;
    [$label, $warna] = match (true) {
        $r->booking_channel === 'walk_in' => ['Datang langsung', 'text-[#5B46C2] bg-[rgba(98,80,214,.11)]'],
        (bool) $r->request => ['Instansi', 'text-[#0E6F78] bg-[rgba(15,124,134,.11)]'],
        default => ['Online', 'text-[#9C5D3B] bg-[rgba(181,113,74,.13)]'],
    };
@endphp
<span {{ $attributes->merge(['class' => "inline-flex h-5 items-center whitespace-nowrap rounded-md px-[7px] text-[11px] font-bold leading-none {$warna}"]) }} data-jenis-reservasi>{{ $label }}</span>
