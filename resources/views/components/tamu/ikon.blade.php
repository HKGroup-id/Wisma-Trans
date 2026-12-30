@props(['nama' => null, 'fasilitas' => null, 'ukuran' => 18])
{{-- Ikon garis halaman tamu; warna mengikuti currentColor. Beri "fasilitas" (nama fasilitas) untuk memilih ikon otomatis. --}}
@php
    if ($fasilitas !== null) {
        $f = Str::lower($fasilitas);
        $nama = match (true) {
            $f === 'ac' || str_contains($f, 'pendingin') => 'ac',
            str_contains($f, 'tv') || str_contains($f, 'televisi') => 'tv',
            str_contains($f, 'wifi') || str_contains($f, 'wi-fi') || str_contains($f, 'internet') => 'wifi',
            str_contains($f, 'shower') => 'shower',
            str_contains($f, 'heater') || str_contains($f, 'air panas') || str_contains($f, 'pemanas') || str_contains($f, 'wastafel') || str_contains($f, 'bathtub') => 'air-panas',
            str_contains($f, 'perlengkapan mandi') || str_contains($f, 'sabun') || str_contains($f, 'sampo') => 'perlengkapan-mandi',
            str_contains($f, 'handuk') => 'handuk',
            str_contains($f, 'kloset') || str_contains($f, 'toilet') || str_contains($f, 'kamar mandi') => 'kloset',
            str_contains($f, 'kulkas') || str_contains($f, 'lemari es') => 'kulkas',
            str_contains($f, 'ketel') || str_contains($f, 'kopi') || str_contains($f, ' teh') => 'ketel',
            str_contains($f, 'meja') => 'meja',
            str_contains($f, 'sofa') || str_contains($f, 'kursi') || str_contains($f, 'duduk') => 'kursi',
            default => 'cek',
        };
    }
@endphp
<svg {{ $attributes->merge(['class' => 'flex-none']) }} width="{{ $ukuran }}" height="{{ $ukuran }}" viewBox="0 0 24 24" @if ($nama === 'topi-chef-isi') fill="currentColor" @elseif ($nama === 'whatsapp') fill="#25D366" @else fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" @endif aria-hidden="true">
    @switch($nama)
        @case('orang')
            <path d="M16 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="9.5" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>
            @break
        @case('luas')
            {{-- Luas kamar: persegi dengan panah di dua sudut --}}
            <rect x="3" y="3" width="18" height="18" rx="2"/><path d="M8 16 16 8M11 8h5v5M13 16H8v-5"/>
            @break
        @case('kasur')
            <path d="M2 20v-8a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v8"/><path d="M4 10V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v4"/><path d="M12 4v6M2 17h20"/>
            @break
        @case('ac')
            <path d="M12 2v20M4.9 4.9l14.2 14.2M2 12h20M4.9 19.1 19.1 4.9"/><path d="m9 3 3 2 3-2M9 21l3-2 3 2M3 9l2 3-2 3M21 9l-2 3 2 3"/>
            @break
        @case('tv')
            <rect x="2" y="7" width="20" height="13" rx="2"/><path d="m17 2-5 5-5-5"/>
            @break
        @case('wifi')
            <path d="M5 12.55a11 11 0 0 1 14.08 0M1.42 9a16 16 0 0 1 21.16 0M8.53 16.11a6 6 0 0 1 6.95 0"/><path d="M12 20h.01"/>
            @break
        @case('air-panas')
            <path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7Z"/><path d="M12 18a3 3 0 0 1-3-3"/>
            @break
        @case('kloset')
            <path d="M8 3h5v6H8z"/><path d="M5 9h14v1a6 6 0 0 1-6 6h-2a6 6 0 0 1-6-6Z"/><path d="m9 16-1 5h8l-1-5"/>
            @break
        @case('kulkas')
            <rect x="5" y="2" width="14" height="20" rx="2"/><path d="M5 10h14M9 5v2M9 13v3"/>
            @break
        @case('shower')
            {{-- Kepala pancuran dengan titik air --}}
            <path d="m4 4 2.5 2.5"/><path d="M13.5 6.5a4.95 4.95 0 0 0-7 7"/><path d="M15 5 5 15"/><path d="M14 17v.01M10 16v.01M13 13v.01M16 10v.01M11 20v.01M17 14v.01M20 11v.01"/>
            @break
        @case('perlengkapan-mandi')
            {{-- Botol sabun/sampo dengan pompa --}}
            <path d="M10 2h4M12 2v3"/><path d="M9 5h6l1 3v12a2 2 0 0 1-2 2h-4a2 2 0 0 1-2-2V8Z"/><path d="M8 12h8"/>
            @break
        @case('handuk')
            {{-- Handuk tergantung di gantungan --}}
            <path d="M3 4h18"/><path d="M6 4v13a3 3 0 0 0 3 3h6a3 3 0 0 0 3-3V4"/><path d="M6 13h12"/>
            @break
        @case('ketel')
            {{-- Cangkir kopi/teh --}}
            <path d="M6 2v2M10 2v2M14 2v2"/><path d="M16 8a1 1 0 0 1 1 1v8a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V9a1 1 0 0 1 1-1h14a4 4 0 1 1 0 8h-1"/>
            @break
        @case('meja')
            {{-- Meja kerja dengan laci --}}
            <path d="M3 8h18"/><path d="M5 8v12M19 8v12"/><path d="M14 8v6h5M16 11h1"/>
            @break
        @case('kursi')
            <path d="M5 11V6a3 3 0 0 1 3-3h8a3 3 0 0 1 3 3v5"/><path d="M3 11h18v5H3zM5 16v4M19 16v4"/>
            @break
        @case('jam')
            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
            @break
        @case('dompet')
            <rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20M6 15h4"/>
            @break
        @case('kartu')
            <rect x="2.5" y="5" width="19" height="14" rx="2"/><path d="M2.5 10h19M6.5 15h4"/>
            @break
        @case('centang')
            <path d="m5 12.5 4.5 4.5L19 7.5"/>
            @break
        @case('gedung')
            <path d="M3 21h18M5 21V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2v16"/><path d="M9 7h1M14 7h1M9 11h1M14 11h1M9 15h1M14 15h1M10 21v-3h4v3"/>
            @break
        @case('kiri')
            <path d="m15 18-6-6 6-6"/>
            @break
        @case('kanan')
            <path d="m9 18 6-6-6-6"/>
            @break
        @case('bawah')
            <path d="m6 9 6 6 6-6"/>
            @break
        @case('perbesar')
            <path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/>
            @break
        @case('tutup')
            <path d="M18 6 6 18M6 6l12 12"/>
            @break
        @case('info')
            <circle cx="12" cy="12" r="9"/><path d="M12 16v-4M12 8h.01"/>
            @break
        @case('makanan')
            <path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>
            @break
        @case('laundry')
            <path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23Z"/>
            @break
        @case('kalender')
            <rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>
            @break
        @case('formulir')
            <rect x="5" y="4" width="14" height="18" rx="2"/><path d="M9 2h6v4H9zM9 11h6M9 15h6M9 19h3"/>
            @break
        @case('tas')
            <path d="M5 8h14l-1 13H6Z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>
            @break
        @case('timbangan')
            <path d="M12 3v18M5 21h14M5 7h14"/><path d="m5 7-3 7a3 3 0 0 0 6 0Zm14 0-3 7a3 3 0 0 0 6 0Z"/>
            @break
        @case('antar')
            <circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>
            @break
        @case('sarapan')
            <path d="M4 8h13v5a6 6 0 0 1-6 6h-1a6 6 0 0 1-6-6Z"/><path d="M17 9h1a3 3 0 0 1 0 6h-1.3M8 2v3M12 2v3"/>
            @break
        @case('extra-bed')
            <path d="M2 19v-6a2 2 0 0 1 2-2h11a2 2 0 0 1 2 2v6M2 16h15"/><path d="M5 11V9a1.5 1.5 0 0 1 1.5-1.5H9A1.5 1.5 0 0 1 10.5 9v2"/><path d="M20 3v6M17 6h6"/>
            @break
        @case('kalender-silang')
            <rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M10 14l4 4M14 14l-4 4"/>
            @break
        @case('kalender-panah')
            <rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18M8 16h8M13 13l3 3-3 3"/>
            @break
        @case('panah-kanan')
            <path d="M5 12h14M13 6l6 6-6 6"/>
            @break
        @case('gembok')
            <rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>
            @break
        @case('mata')
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
            @break
        @case('mata-tutup')
            <path d="M9.9 4.24A9.1 9.1 0 0 1 12 4c6.5 0 10 7 10 7a17.6 17.6 0 0 1-2.2 3.2M6.6 6.6A17.4 17.4 0 0 0 2 12s3.5 7 10 7a9.7 9.7 0 0 0 5.4-1.6M2 2l20 20M9.9 9.9a3 3 0 0 0 4.2 4.2"/>
            @break
        @case('kamera')
            <path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3Z"/><circle cx="12" cy="13" r="3.5"/>
            @break
        @case('batal')
            <circle cx="12" cy="12" r="9"/><path d="m15 9-6 6M9 9l6 6"/>
            @break
        @case('tautan')
            <path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>
            @break
        @case('perangkat')
            <rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/>
            @break
        @case('telepon')
            <path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1 1 .4 1.9.7 2.8a2 2 0 0 1-.5 2.1L8 9.9a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.8.7a2 2 0 0 1 1.7 2Z"/>
            @break
        @case('grid')
            <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>
            @break
        @case('topi-chef')
            {{-- Topi chef (toque): rekomendasi chef --}}
            <path d="M7 17v-2.8a3.5 3.5 0 0 1 .6-6.9 4.5 4.5 0 0 1 8.8 0 3.5 3.5 0 0 1 .6 6.9V17Z"/><path d="M7 17v3a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1v-3M10.5 17v-2.5M13.5 17v-2.5"/>
            @break
        @case('topi-chef-isi')
            {{-- Topi chef versi isi (tanpa garis tepi) untuk lencana Rekomendasi Chef di samping nama menu --}}
            <path d="M16.5 6.1A4.5 4.5 0 0 0 7.5 6.1 4 4 0 0 0 7 14v1h10v-1a4 4 0 0 0-.5-7.9Z"/>
            <path d="M7 16.5h10V19a1.5 1.5 0 0 1-1.5 1.5h-7A1.5 1.5 0 0 1 7 19Z"/>
            @break
        @case('pin')
            <path d="M12 21s-7-6.2-7-11.5A7 7 0 0 1 19 9.5C19 14.8 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/>
            @break
        @case('bagikan')
            <circle cx="18" cy="5" r="2.5"/><circle cx="6" cy="12" r="2.5"/><circle cx="18" cy="19" r="2.5"/><path d="m8.2 10.8 7.6-4.4M8.2 13.2l7.6 4.4"/>
            @break
        @case('navigasi')
            <path d="M3 11 21 3l-8 18-2-8-8-2Z"/>
            @break
        @case('keluar')
            <path d="M14 4h6v6"/><path d="M20 4 11 13"/><path d="M19 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1h5"/>
            @break
        @case('tanya')
            <circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 0 1 4.9.7c0 1.7-2.4 2.2-2.4 3.8"/><path d="M12 17h.01"/>
            @break
        @case('aula')
            <path d="M3 21h18"/><path d="M5 21V10l7-5 7 5v11"/><path d="M9 21v-6h6v6"/>
            @break
        @case('whatsapp')
            {{-- Logo WhatsApp berisi hijau #25D366, untuk latar terang; di latar gelap tetap ds/icons/whatsapp.svg --}}
            <path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/>
            @break
        @case('salin')
            {{-- Salin: dua lembar bertumpuk --}}
            <rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/>
            @break
        @case('cari')
            <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>
            @break
        @default
            <path d="M20 6 9 17l-5-5"/>
    @endswitch
</svg>
