{{--
    Saran CRM (ProfilPelanggan) dengan lencana kecil: $kebiasaan ("Sering dipakai": layanan yang berulang di kunjungan
    sebelumnya) dan $coba ("Tawaran baru": layanan populer yang belum pernah dipakai), masing-masing dengan alasan singkat
    abu-abu dari $alasan (sejajar dengan $coba, dari 'coba_alasan'). Dipakai kartu profil pelanggan, detail pelanggan,
    pola rombongan, dan dialog Check-in. $data (opsional): nama atribut penanda tambahan, misalnya data-rekomendasi.
--}}
@php
    $kebiasaan ??= [];
    $coba ??= [];
    $alasan ??= [];
    $lencana = 'ml-1 whitespace-nowrap rounded px-1.5 py-px text-[11px] font-medium';
@endphp
@if ($kebiasaan || $coba)
    <ul class="m-0 flex list-none flex-col gap-1 p-0" data-saran {{ $data ?? '' }}>
        @foreach ($kebiasaan as $saran)
            <li class="flex items-start gap-2" data-saran-kebiasaan>
                <x-staf.ikon nama="bintang" ukuran="14" class="mt-0.5 flex-none text-clay-500" />
                <span class="min-w-0">{{ $saran }} <span class="{{ $lencana }} bg-[rgba(181,113,74,.14)] text-clay-600">Sering dipakai</span></span>
            </li>
        @endforeach
        @foreach ($coba as $i => $saran)
            <li class="flex items-start gap-2" data-saran-coba>
                <x-staf.ikon nama="tambah" ukuran="14" class="mt-0.5 flex-none text-[#3F6D9E]" />
                <span class="min-w-0">{{ $saran }}@if (! empty($alasan[$i]))<span class="text-ink-500" data-alasan-saran> · {{ $alasan[$i] }}</span>@endif <span class="{{ $lencana }} bg-[rgba(108,149,196,.16)] text-[#3F6D9E]">Tawaran baru</span></span>
            </li>
        @endforeach
    </ul>
@endif
