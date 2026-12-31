@php
    /* Kartu "Setelah pengajuan dikirim" (formulir tamu /aula/ajukan): di dalam formulir untuk HP/tablet, di kolom kanan untuk laptop. */
    $langkahAlur = [
        ['Tanggal kami tahan', 'Begitu pengajuan terkirim.'],
        ['Manager menghubungi Anda', 'Lewat WhatsApp paling lambat 3×24 jam untuk menyepakati harga.'],
        ['Bayar uang muka '.\App\Services\Layanan\AulaService::PERSEN_UANG_MUKA.'%', 'Setelah disetujui. Belum ada pembayaran sekarang.'],
    ];
@endphp
<div class="rounded-2xl border border-cream-300 bg-cream-100 p-4 {{ $kelas ?? '' }}" data-info-bayar-aula>
    <div class="font-display text-[14px] font-extrabold text-ink-900">Setelah pengajuan dikirim</div>
    <ol class="m-0 mt-3 list-none p-0">
        @foreach ($langkahAlur as $i => [$judulAlur, $teksAlur])
            <li class="relative flex gap-3 pb-4 last:pb-0">
                @unless ($loop->last)
                    <span class="absolute bottom-0 left-[11.5px] top-[26px] w-px bg-cream-300" aria-hidden="true"></span>
                @endunless
                <span @class(['relative flex h-6 w-6 flex-none items-center justify-center rounded-full font-display text-[12px] font-extrabold tabular-nums',
                    'bg-brown-800 text-cream-50' => $i === 0,
                    'border border-brown-800 bg-cream-100 text-brown-800' => $i > 0]) aria-hidden="true">{{ $i + 1 }}</span>
                <div class="min-w-0 pt-0.5">
                    <div class="text-[13px] font-semibold leading-snug text-ink-900">{{ $judulAlur }}</div>
                    <div class="mt-0.5 text-[12.5px] leading-snug text-ink-500">{{ $teksAlur }}</div>
                </div>
            </li>
        @endforeach
    </ol>
</div>
