@props(['r', 'unduh' => null])
{{-- QR reservasi (App\Support\QrReservasi): isinya hanya URL halaman reservasi bertoken. Pemanggil memastikan
     QrReservasi::boleh($r) (Reservation::tokenBolehTampil) dan bukan tampilan lihat saja/bagikan. --}}
<div {{ $attributes->merge(['class' => 'flex items-center gap-4 rounded-lg border border-cream-300 bg-white p-3']) }} data-qr-reservasi>
    <div class="h-[112px] w-[112px] flex-none [&>svg]:h-full [&>svg]:w-full" role="img" aria-label="QR reservasi {{ $r->reservation_code }}">
        {!! \App\Support\QrReservasi::svg($r) !!}
    </div>
    <div class="min-w-0">
        <div class="wt-micro-label">QR reservasi</div>
        <div class="mt-0.5 font-display text-[15px] font-bold tabular-nums">{{ $r->reservation_code }}</div>
        <p class="mb-0 mt-1 text-xs leading-relaxed text-ink-500">{{ \App\Support\QrReservasi::KETERANGAN }}</p>
        @if ($unduh)
            {{-- Kartu reservasi PNG (App\Support\KartuQrReservasi) untuk disimpan di galeri HP --}}
            <a href="{{ $unduh }}" download class="wt-btn-sm mt-2 hover:no-underline" data-unduh-kartu-qr>
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14"/></svg>
                Unduh kartu QR
            </a>
        @endif
    </div>
</div>
