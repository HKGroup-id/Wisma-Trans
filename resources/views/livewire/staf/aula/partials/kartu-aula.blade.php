{{--
    Kartu pemesanan aula (tab Menunggu dan Terkonfirmasi). Variabel: $x (HallBooking), $kelompok ('lewat' | 'datang'),
    $lihatSaja, $bolehKelola, $bolehPutuskan, $bolehCatatBayar, $rp.
    Kiri blok tanggal, tengah kode + label + judul + info, kanan harga dan tombol aksi.
--}}
@php
    use App\Services\Layanan\AulaService;
    use App\Services\Notifikasi\WhatsAppService;

    $menunggu = $x->status === 'pending';
    $kedaluwarsa = $menunggu && $kelompok === 'lewat';
    $instansi = $x->namaInstansi();
    $batasKeputusan = $menunggu ? AulaService::batasKeputusan($x) : null;
    // Label staf satu sumber (HallBooking::labelStaf): Menunggu keputusan, Kedaluwarsa; terkonfirmasi: status bayar di kanan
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
    // Teks jadwal satu sumber (HallBooking::jadwal): aula per hari penuh, jam hanya informasi acara
    $jam = $x->jadwal().' WITA';
    [$teksBayar, $nadaBayar] = $menunggu ? [null, null] : $x->teksBayarStaf();
    $perluBayar = ! $menunggu && AulaService::perluDibayar($x);
    $rincianBatal = ! $menunggu && $bolehPutuskan ? AulaService::rincianBatal($x) : null;
    $urlNotaKartu = ! $lihatSaja && $x->invoice && $x->invoice->status !== 'cancelled' ? app(\App\Services\Keuangan\NotaPdf::class)->tautan($x->invoice) : null;
    $melebihi = $x->participant_count && $x->hall && $x->participant_count > $x->hall->capacity;
@endphp
<article wire:key="kartu-aula-{{ $x->id }}" data-kartu-aula="{{ $x->booking_code }}"
         class="flex flex-col gap-4 rounded-2xl border border-cream-300 bg-cream-50 p-4 shadow-[0_1px_3px_rgba(62,42,28,.07),0_4px_14px_rgba(62,42,28,.04)] sm:flex-row sm:p-5">
    {{-- Blok tanggal --}}
    <div class="flex w-full flex-none items-center gap-3 sm:w-[72px] sm:flex-col sm:gap-0">
        <div @class(['flex w-[72px] flex-none flex-col items-center rounded-xl py-2 text-center',
                'bg-[rgba(212,81,74,.08)]' => $kedaluwarsa, 'bg-cream-100' => ! $kedaluwarsa])>
            <span @class(['font-display text-[11px] font-bold uppercase tracking-[.08em]', 'text-status-dirty' => $kedaluwarsa, 'text-clay-600' => ! $kedaluwarsa])>{{ $x->start_at->translatedFormat('M') }}</span>
            <span class="font-display text-[26px] font-extrabold leading-tight tabular-nums">{{ $x->start_at->format('j') }}</span>
            <span class="text-[11px] text-ink-500">{{ $x->start_at->translatedFormat('l') }}</span>
        </div>
    </div>

    {{-- Tengah --}}
    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="open({{ $x->id }})" class="border-0 bg-transparent p-0 pointer-coarse:-my-3.5 pointer-coarse:py-3.5 text-[12px] font-semibold tabular-nums text-ink-500 hover:text-clay-600">{{ $x->booking_code }}</button>
            <span class="inline-flex items-center gap-1.5 rounded-full border bg-transparent px-2 py-0.5 text-[11px] font-semibold {{ $nada[$nadaStatus][0] }}" data-status-kartu>
                <span class="h-1.5 w-1.5 rounded-full {{ $nada[$nadaStatus][1] }}" aria-hidden="true"></span>{{ $labelStatus }}
            </span>
            <span class="rounded-full bg-cream-200 px-2 py-0.5 text-[11px] font-semibold text-brown-800">{{ $instansi ? 'Instansi' : 'Perorangan' }}</span>
        </div>
        <button type="button" wire:click="open({{ $x->id }})" class="mt-1.5 block border-0 bg-transparent p-0 pointer-coarse:-mb-3 pointer-coarse:mt-[-6px] pointer-coarse:py-3 text-left font-display text-[16px] font-bold leading-snug text-ink-900 hover:text-clay-600">
            {{ \Illuminate\Support\Str::ucfirst($x->purpose ?: 'Acara') }}
        </button>
        <div class="mt-2 flex flex-wrap items-center gap-x-4 gap-y-1.5 text-[13px] text-ink-900">
            <span class="inline-flex items-center gap-1.5"><x-staf.ikon nama="jam" ukuran="15" class="text-ink-500" />{{ $jam }}</span>
            <span class="inline-flex items-center gap-1.5"><x-staf.ikon nama="pelanggan" ukuran="15" class="text-ink-500" />{{ $x->participant_count ?? '—' }} peserta</span>
            <span class="inline-flex min-w-0 items-center gap-1.5">
                <x-tamu.ikon :nama="$instansi ? 'gedung' : 'orang'" class="h-[15px] w-[15px] flex-none text-ink-500" />
                <span class="truncate">{{ $instansi ? $instansi.' · '.$x->customer?->full_name : $x->customer?->full_name }}</span>
            </span>
            @if (! $lihatSaja && $x->customer?->phone)
                <span class="inline-flex items-center gap-1.5 tabular-nums"><x-tamu.ikon nama="telepon" class="h-[15px] w-[15px] flex-none text-ink-500" />{{ $x->customer->phone }}</span>
            @endif
        </div>

        @if ($kedaluwarsa)
            <p class="m-0 mt-2.5 text-[13px] font-medium text-status-dirty" data-catatan-kedaluwarsa>
                Belum diputuskan sampai {{ $batasKeputusan->translatedFormat('D, j M') }} pukul {{ $batasKeputusan->format('H.i') }}. Penjadwal akan menolaknya otomatis.
            </p>
        @endif
        @if ($melebihi && ! $lihatSaja)
            <p class="m-0 mt-2.5 rounded-lg bg-[rgba(232,172,69,.14)] px-3 py-1.5 text-[12px] text-[#7A520C]" data-melebihi-kapasitas>{{ $x->participant_count }} peserta melebihi kapasitas {{ $x->hall->capacity }} orang.</p>
        @endif
        @if ($menunggu && ! $kedaluwarsa && ! $lihatSaja)
            <p @class(['m-0 mt-2.5 inline-flex items-center gap-1.5 text-[12px]', 'font-semibold text-status-dirty' => $mepet, 'text-ink-500' => ! $mepet]) data-batas-keputusan-kartu @if ($mepet) data-mepet @endif>
                <x-staf.ikon nama="jam" ukuran="14" />{{ AulaService::teksSisaKeputusan($x) }}
            </p>
        @endif
    </div>

    {{-- Kanan: harga dan aksi --}}
    @unless ($lihatSaja)
        <div class="flex flex-none flex-col gap-3 border-t border-cream-300 pt-3 sm:w-[210px] sm:items-end sm:border-l sm:border-t-0 sm:pl-5 sm:pt-0 sm:text-right">
            @if ($menunggu)
                <div class="text-[13px]" data-harga-kartu>
                    <span class="text-ink-500">Harga:</span> <span class="font-semibold text-ink-900">belum ditetapkan</span>
                </div>
            @else
                <div>
                    <div class="text-[11px] font-semibold uppercase tracking-[.06em] text-ink-500">Harga</div>
                    <div class="font-display text-[17px] font-extrabold tabular-nums">{{ $rp($x->rental_price) }}</div>
                    <div class="mt-0.5 inline-flex items-center gap-1.5 text-[12px] font-semibold text-ink-900" data-status-bayar="{{ $x->statusBayar() }}">
                        <span class="h-2 w-2 flex-none rounded-full {{ $nada[$nadaBayar][1] }}" aria-hidden="true"></span>{{ $teksBayar }}
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap gap-2 sm:justify-end">
                @if ($kedaluwarsa)
                    @if ($bolehPutuskan)
                        <button type="button" wire:click="tolakKedaluwarsa({{ $x->id }})" wire:loading.attr="disabled" wire:confirm="Tolak {{ $x->booking_code }} karena kedaluwarsa? Penyewa akan diberi tahu."
                                class="h-9 rounded-lg border-0 bg-status-dirty px-3.5 text-[13px] font-semibold text-cream-50 hover:opacity-90" data-tolak-kedaluwarsa>Tolak (kedaluwarsa)</button>
                    @else
                        <span class="text-[12px] text-ink-500">Menunggu keputusan Manager.</span>
                    @endif
                @elseif ($menunggu)
                    @if ($bolehPutuskan)
                        <button type="button" wire:click="aksiKartu({{ $x->id }}, 'setuju')" class="h-9 rounded-lg border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600">Setujui</button>
                        <button type="button" wire:click="aksiKartu({{ $x->id }}, 'tolak')" class="h-9 rounded-lg border border-cream-300 bg-transparent px-3.5 text-[13px] font-semibold text-status-dirty hover:bg-cream-200">Tolak</button>
                    @else
                        <span class="text-[12px] text-ink-500">Menunggu keputusan Manager.</span>
                    @endif
                @else
                    @if ($perluBayar && $bolehCatatBayar && $x->invoice_id)
                        <a href="{{ route('staf.keuangan.nota', ['bayar' => $x->invoice_id]) }}" class="inline-flex h-9 items-center rounded-lg border-0 bg-clay-500 px-3.5 font-display text-xs font-bold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline" data-catat-bayar-aula>Catat pembayaran</a>
                    @endif
                    @if ($urlNotaKartu)
                        <a href="{{ $urlNotaKartu }}" target="_blank" rel="noopener" class="inline-flex h-9 items-center rounded-lg border border-cream-300 px-3.5 text-[13px] font-semibold text-brown-800 hover:bg-cream-200 hover:no-underline">Buka nota</a>
                    @endif
                    @if ($x->customer?->phone)
                        <a href="{{ WhatsAppService::tautan($x->customer->phone, '') }}" target="_blank" rel="noopener" aria-label="WhatsApp {{ $x->customer->full_name }}" title="WhatsApp penyewa"
                           class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-cream-300 hover:bg-cream-200"><x-tamu.ikon nama="whatsapp" class="h-[18px] w-[18px]" /></a>
                    @endif
                    @if ($bolehPutuskan)
                        <div x-data="{ menu: false }" class="relative" @keydown.escape="menu = false">
                            <button type="button" @click="menu = !menu" :aria-expanded="menu" aria-label="Aksi lain {{ $x->booking_code }}"
                                    class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200"><x-staf.ikon nama="lainnya" ukuran="16" /></button>
                            <div x-show="menu" x-cloak @click.outside="menu = false" class="absolute right-0 top-10 z-20 w-56 rounded-lg border border-cream-300 bg-cream-50 p-1 text-left shadow-wt-lg">
                                <button type="button" wire:click="aksiKartu({{ $x->id }}, 'batal')" class="block w-full rounded-md border-0 bg-transparent px-3 py-2 text-left hover:bg-cream-200">
                                    <span class="block text-[13px] font-semibold text-status-dirty">Batalkan</span>
                                    @if ($rincianBatal && $rincianBatal['dibayar'] > 0)
                                        <span class="mt-0.5 block text-[11px] leading-snug text-ink-500" data-keterangan-batal>{{ $rincianBatal['gratis'] ? 'Uang muka dikembalikan ('.AulaService::HARI_BATAL_GRATIS.' hari atau lebih sebelum acara)' : 'Uang muka hangus (kurang dari '.AulaService::HARI_BATAL_GRATIS.' hari)' }}</span>
                                    @endif
                                </button>
                            </div>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    @endunless
</article>
