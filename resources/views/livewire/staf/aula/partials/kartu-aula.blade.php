{{--
    Kartu pemesanan aula (tab Menunggu dan Terkonfirmasi). Variabel: $x (HallBooking), $kelompok ('lewat' | 'datang'),
    $lihatSaja, $bolehKelola, $bolehPutuskan, $bolehCatatBayar, $rp.
    Kepala: blok tanggal (latar mengikuti nada status) + kode, lencana, judul; lalu info acara, kotak keterangan,
    dan kaki kartu (harga + status bayar kiri, tombol aksi kanan; di HP menumpuk dengan tombol selebar kartu).
--}}
@php
    use App\Services\Layanan\AulaService;
    use App\Services\Notifikasi\WhatsAppService;

    $menunggu = $x->status === 'pending';
    $kedaluwarsa = $menunggu && $kelompok === 'lewat';
    $instansi = $x->namaInstansi();
    $batasKeputusan = $menunggu ? AulaService::batasKeputusan($x) : null;
    // Label staf satu sumber (HallBooking::labelStaf): Menunggu keputusan, Kedaluwarsa; terkonfirmasi: status bayar di kaki
    [$labelStatus, $nadaStatus] = match (true) {
        $kedaluwarsa => ['Kedaluwarsa', 'merah'],
        $menunggu => ['Menunggu keputusan', 'kuning'],
        $kelompok === 'lewat' => ['Sudah berakhir', 'abu'],
        default => ['Terkonfirmasi', 'biru'],
    };
    // Sisa waktu keputusan: merah bila kurang dari 24 jam
    $mepet = $menunggu && ! $kedaluwarsa && now()->diffInHours($batasKeputusan, false) < 24;
    $nada = [
        'kuning' => ['border-[rgba(232,172,69,.55)] text-[#7A520C]', 'bg-[#E8AC45]'],
        'merah' => ['border-[rgba(212,81,74,.45)] text-status-dirty', 'bg-status-dirty'],
        'biru' => ['border-[rgba(108,149,196,.55)] text-[#3F6D9E]', 'bg-[#6C95C4]'],
        'hijau' => ['border-[rgba(92,158,103,.5)] text-status-available', 'bg-status-available'],
        'abu' => ['border-cream-300 text-ink-500', 'bg-[#9B8B78]'],
    ];
    // Blok tanggal: latar dan warna bulan mengikuti nada status
    [$latarTanggal, $teksBulan] = [
        'merah' => ['bg-[rgba(212,81,74,.10)]', 'text-status-dirty'],
        'kuning' => ['bg-[rgba(232,172,69,.16)]', 'text-[#8A5E10]'],
        'biru' => ['bg-[rgba(108,149,196,.15)]', 'text-[#3F6D9E]'],
        'abu' => ['bg-cream-100', 'text-clay-600'],
    ][$nadaStatus];
    // Kotak keterangan (batas keputusan, kedaluwarsa, melebihi kapasitas)
    $kotak = [
        'merah' => 'bg-[rgba(212,81,74,.08)] text-status-dirty',
        'kuning' => 'bg-[rgba(232,172,69,.14)] text-[#7A520C]',
    ];
    // Teks jadwal satu sumber (HallBooking::jadwal): aula per hari penuh, jam hanya informasi acara
    $jam = $x->jadwal().' WITA';
    $penyewa = $instansi ? $instansi.' · '.$x->customer?->full_name : $x->customer?->full_name;
    [$teksBayar, $nadaBayar] = $menunggu ? [null, null] : $x->teksBayarStaf();
    $perluBayar = ! $menunggu && AulaService::perluDibayar($x);
    $rincianBatal = ! $menunggu && $bolehPutuskan ? AulaService::rincianBatal($x) : null;
    $urlNotaKartu = ! $lihatSaja && $x->invoice && $x->invoice->status !== 'cancelled' ? app(\App\Services\Keuangan\NotaPdf::class)->tautan($x->invoice) : null;
    $melebihi = $x->participant_count && $x->hall && $x->participant_count > $x->hall->capacity;
    $catatBayar = $perluBayar && $bolehCatatBayar && $x->invoice_id;
    $tombol = 'inline-flex h-[42px] items-center justify-center whitespace-nowrap rounded-[11px] px-4 text-[13px] font-semibold sm:h-10 hover:no-underline';
    $tombolIkon = 'inline-flex h-[40px] w-[40px] flex-none items-center justify-center rounded-[11px] border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200';
@endphp
<article wire:key="kartu-aula-{{ $x->id }}" data-kartu-aula="{{ $x->booking_code }}"
         class="rounded-[18px] border border-cream-300 bg-cream-50 p-3.5 shadow-[0_1px_3px_rgba(62,42,28,.07),0_4px_14px_rgba(62,42,28,.04)] sm:p-5">
    {{-- Kepala: blok tanggal + kode, lencana, judul --}}
    <div class="flex gap-3 sm:gap-4">
        <div class="flex w-[52px] flex-none flex-col items-center justify-center rounded-xl py-1.5 text-center leading-none sm:w-[64px] sm:py-2 {{ $latarTanggal }}">
            <span class="font-display text-[10px] font-bold uppercase tracking-[.08em] max-sm:text-[10px] sm:text-[11px] {{ $teksBulan }}">{{ $x->start_at->translatedFormat('M') }}</span>
            <span class="mt-0.5 font-display text-[22px] font-extrabold leading-tight tabular-nums text-ink-900 max-sm:text-[22px] sm:text-[26px]">{{ $x->start_at->format('j') }}</span>
            <span class="text-[10px] text-ink-500 max-sm:text-[10px] sm:text-[11px]"><span class="sm:hidden">{{ $x->start_at->translatedFormat('D') }}</span><span class="max-sm:hidden">{{ $x->start_at->translatedFormat('l') }}</span></span>
        </div>
        <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                <button type="button" wire:click="open({{ $x->id }})" class="border-0 bg-transparent p-0 pointer-coarse:-my-3.5 pointer-coarse:py-3.5 text-[12px] font-semibold tabular-nums text-ink-500 hover:text-clay-600">{{ $x->booking_code }}</button>
                <span class="inline-flex items-center gap-1.5 rounded-full border bg-transparent px-2 py-0.5 text-[11px] font-semibold {{ $nada[$nadaStatus][0] }}" data-status-kartu>
                    <span class="h-1.5 w-1.5 rounded-full {{ $nada[$nadaStatus][1] }}" aria-hidden="true"></span>{{ $labelStatus }}
                </span>
                <span class="rounded-full bg-cream-200 px-2 py-0.5 text-[11px] font-semibold text-brown-800">{{ $instansi ? 'Instansi' : 'Perorangan' }}</span>
            </div>
            <button type="button" wire:click="open({{ $x->id }})" class="mt-1.5 block border-0 bg-transparent p-0 pointer-coarse:-mb-3 pointer-coarse:mt-[-6px] pointer-coarse:py-3 text-left font-display text-[16px] font-bold leading-snug text-ink-900 max-sm:text-[16px] hover:text-clay-600">
                {{ \Illuminate\Support\Str::ucfirst($x->purpose ?: 'Acara') }}
            </button>
        </div>
    </div>

    {{-- Info acara: satu kolom di HP, dua kolom di sm ke atas --}}
    <div class="mt-3 grid grid-cols-1 gap-y-1.5 text-[13px] text-ink-900 sm:ml-[80px] sm:grid-cols-[minmax(0,auto)_minmax(0,auto)] sm:justify-start sm:gap-x-6">
        <span class="flex min-w-0 items-start gap-1.5"><x-staf.ikon nama="jam" ukuran="15" class="mt-0.5 flex-none text-ink-500" /><span>{{ $jam }}</span></span>
        <span class="flex min-w-0 items-center gap-1.5">
            <x-tamu.ikon :nama="$instansi ? 'gedung' : 'orang'" class="h-[15px] w-[15px] flex-none text-ink-500" />
            <span class="truncate" title="{{ $penyewa }}">{{ $x->participant_count ?? '—' }} peserta · {{ $penyewa }}</span>
        </span>
        @if (! $lihatSaja && $x->customer?->phone)
            <span class="flex min-w-0 items-center gap-1.5 tabular-nums"><x-tamu.ikon nama="telepon" class="h-[15px] w-[15px] flex-none text-ink-500" />{{ $x->customer->phone }}</span>
        @endif
    </div>

    {{-- Kotak keterangan --}}
    @if ($kedaluwarsa || ($melebihi && ! $lihatSaja) || ($menunggu && ! $kedaluwarsa && ! $lihatSaja))
        <div class="mt-3 flex flex-col gap-2 sm:ml-[80px]">
            @if ($kedaluwarsa)
                <p class="m-0 rounded-[10px] px-3 py-2 text-[12px] font-semibold leading-snug max-sm:text-[12px] {{ $kotak['merah'] }}" data-catatan-kedaluwarsa>
                    Belum diputuskan sampai {{ $batasKeputusan->translatedFormat('D, j M') }} pukul {{ $batasKeputusan->format('H.i') }}. Penjadwal akan menolaknya otomatis.
                </p>
            @endif
            @if ($melebihi && ! $lihatSaja)
                <p class="m-0 rounded-[10px] px-3 py-2 text-[12px] font-semibold leading-snug max-sm:text-[12px] {{ $kotak['kuning'] }}" data-melebihi-kapasitas>{{ $x->participant_count }} peserta melebihi kapasitas {{ $x->hall->capacity }} orang.</p>
            @endif
            @if ($menunggu && ! $kedaluwarsa && ! $lihatSaja)
                <p class="m-0 flex items-start gap-1.5 rounded-[10px] px-3 py-2 text-[12px] font-semibold leading-snug max-sm:text-[12px] {{ $kotak[$mepet ? 'merah' : 'kuning'] }}" data-batas-keputusan-kartu @if ($mepet) data-mepet @endif>
                    <x-staf.ikon nama="jam" ukuran="14" class="mt-px flex-none" /><span>{{ AulaService::teksSisaKeputusan($x) }}</span>
                </p>
            @endif
        </div>
    @endif

    {{-- Kaki: harga dan aksi --}}
    @unless ($lihatSaja)
        <div class="mt-3.5 flex flex-col gap-3 border-t border-cream-300 pt-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
            @if ($menunggu)
                <div class="text-[13px] font-semibold text-ink-500" data-harga-kartu>Harga belum ditetapkan</div>
            @else
                <div class="min-w-0">
                    <div class="flex flex-wrap items-baseline gap-x-2">
                        <span class="text-[11px] font-semibold uppercase tracking-[.06em] text-ink-500">Harga</span>
                        <span class="font-display text-[17px] font-extrabold tabular-nums max-sm:text-[17px]">{{ $rp($x->rental_price) }}</span>
                    </div>
                    <div class="mt-0.5 flex items-start gap-1.5 text-[12px] font-semibold leading-snug text-ink-900" data-status-bayar="{{ $x->statusBayar() }}">
                        <span class="mt-[5px] h-2 w-2 flex-none rounded-full {{ $nada[$nadaBayar][1] }}" aria-hidden="true"></span><span>{{ $teksBayar }}</span>
                    </div>
                </div>
            @endif

            @if ($kedaluwarsa)
                @if ($bolehPutuskan)
                    <button type="button" wire:click="tolakKedaluwarsa({{ $x->id }})" wire:loading.attr="disabled" wire:confirm="Tolak {{ $x->booking_code }} karena kedaluwarsa? Penyewa akan diberi tahu."
                            class="{{ $tombol }} w-full flex-none border-0 bg-status-dirty text-cream-50 hover:opacity-90 sm:w-auto" data-tolak-kedaluwarsa>Tolak (kedaluwarsa)</button>
                @else
                    <span class="text-[12px] text-ink-500">Menunggu keputusan Manager.</span>
                @endif
            @elseif ($menunggu)
                @if ($bolehPutuskan)
                    <div class="grid flex-none grid-cols-2 gap-2 sm:flex">
                        <button type="button" wire:click="aksiKartu({{ $x->id }}, 'tolak')" class="{{ $tombol }} border border-cream-300 bg-transparent text-status-dirty hover:bg-cream-200">Tolak</button>
                        <button type="button" wire:click="aksiKartu({{ $x->id }}, 'setuju')" class="{{ $tombol }} border-0 bg-clay-500 font-display font-bold text-cream-50 hover:bg-clay-600">Setujui</button>
                    </div>
                @else
                    <span class="text-[12px] text-ink-500">Menunggu keputusan Manager.</span>
                @endif
            @elseif ($catatBayar || $urlNotaKartu || $x->customer?->phone || $bolehPutuskan)
                <div class="flex flex-none flex-col gap-2 sm:flex-row sm:items-center">
                    @if ($catatBayar)
                        <a href="{{ route('staf.keuangan.nota', ['bayar' => $x->invoice_id]) }}" class="{{ $tombol }} w-full border-0 bg-clay-500 font-display font-bold text-cream-50 hover:bg-clay-600 hover:text-cream-50 sm:w-auto" data-catat-bayar-aula>Catat pembayaran</a>
                    @endif
                    <div class="flex items-center gap-2">
                        @if ($urlNotaKartu)
                            <a href="{{ $urlNotaKartu }}" target="_blank" rel="noopener" class="inline-flex h-[40px] flex-1 items-center justify-center whitespace-nowrap rounded-[11px] border border-cream-300 px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-200 hover:no-underline sm:flex-none">Buka nota</a>
                        @endif
                        @if ($x->customer?->phone)
                            <a href="{{ WhatsAppService::tautan($x->customer->phone, '') }}" target="_blank" rel="noopener" aria-label="WhatsApp {{ $x->customer->full_name }}" title="WhatsApp penyewa"
                               class="{{ $tombolIkon }}"><x-tamu.ikon nama="whatsapp" class="h-[18px] w-[18px]" /></a>
                        @endif
                        @if ($bolehPutuskan)
                            <div x-data="{ menu: false }" class="relative" @keydown.escape="menu = false">
                                <button type="button" @click="menu = !menu" :aria-expanded="menu" aria-label="Aksi lain {{ $x->booking_code }}"
                                        class="{{ $tombolIkon }}"><x-staf.ikon nama="lainnya" ukuran="16" /></button>
                                <div x-show="menu" x-cloak @click.outside="menu = false" class="absolute bottom-full right-0 z-20 mb-1.5 w-56 rounded-lg border border-cream-300 bg-cream-50 p-1 text-left shadow-wt-lg sm:bottom-auto sm:top-11 sm:mb-0">
                                    <button type="button" wire:click="aksiKartu({{ $x->id }}, 'batal')" class="block w-full rounded-md border-0 bg-transparent px-3 py-2 text-left hover:bg-cream-200">
                                        <span class="block text-[13px] font-semibold text-status-dirty">Batalkan</span>
                                        @if ($rincianBatal && $rincianBatal['dibayar'] > 0)
                                            <span class="mt-0.5 block text-[11px] leading-snug text-ink-500" data-keterangan-batal>{{ $rincianBatal['gratis'] ? 'Uang muka dikembalikan ('.AulaService::HARI_BATAL_GRATIS.' hari atau lebih sebelum acara)' : 'Uang muka hangus (kurang dari '.AulaService::HARI_BATAL_GRATIS.' hari)' }}</span>
                                        @endif
                                    </button>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    @endunless
</article>
