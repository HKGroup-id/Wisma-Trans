@props(['status', 'garis' => false])
@php
    // Pil status reservasi (tinggi 24px, titik 6px warna teks). Kuning = menunggu, biru = terkonfirmasi, hijau = menginap,
    // abu = selesai, merah = berakhir tanpa menginap. garis: hanya batang warna teks status (garis kiri kartu HP Daftar Reservasi).
    [$teks, $latar] = match ($status) {
        'pending_payment', 'waiting_approval' => ['text-[#9A6B12]', 'bg-[rgba(232,172,69,.16)]'],
        'confirmed' => ['text-[#2a5fa8]', 'bg-[rgba(42,120,214,.10)]'],
        'checked_in' => ['text-status-available', 'bg-[rgba(63,138,76,.12)]'],
        'checked_out' => ['text-ink-500', 'bg-cream-200'],
        default => ['text-status-dirty', 'bg-[rgba(212,81,74,.10)]'],
    };
@endphp
@if ($garis)
    <span {{ $attributes->merge(['class' => "block bg-current {$teks}"]) }} aria-hidden="true"></span>
@else
    <span {{ $attributes->merge(['class' => "inline-flex h-6 items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 text-[12px] font-semibold leading-none {$teks} {$latar}"]) }}><span class="h-1.5 w-1.5 flex-none rounded-full bg-current" aria-hidden="true"></span>{{ \App\Models\Reservation::STATUS[$status] ?? $status }}</span>
@endif
