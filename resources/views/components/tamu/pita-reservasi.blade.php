@props([
    'res',                 // ringkasan AksesReservasi::ringkas + 'sesi' (dari token/tautan di session)
    'hp',                  // baris 2 di HP
    'lebar',               // baris 2 di sm ke atas
    'prapesan' => false,   // ikon kalender (pra-pesan) atau centang (sedang menginap)
])
{{--
    Pita reservasi di bawah navigasi (Resto, Pesan laundry): "{kode} · {nama tersamar} · {kamar}" dan keterangan.
    Tombol Ganti hanya untuk reservasi dari session (token/tautan), bukan milik akun yang masuk. Konfirmasi lewat
    x-modal-tamu; "Ganti reservasi" mengirim event ganti-reservasi-ya ke window, ditangani halaman pemakainya
    (Resto: lupakan token lalu muat ulang; Laundry: $wire.gantiToken()).
--}}
@php
    $kamarPita = count($res['kamar']) === 1
        ? ($res['kamar'][0]['nomor'] ? 'Kamar '.$res['kamar'][0]['nomor'] : $res['kamar'][0]['label'])
        : count($res['kamar']).' kamar';
@endphp
<div {{ $attributes->merge(['class' => 'bg-[rgba(92,158,103,.1)]']) }} role="status" x-data>
    <div class="wt-container flex items-center gap-3 py-2.5">
        <span class="flex h-7 w-7 flex-none items-center justify-center rounded-full bg-status-available text-white" aria-hidden="true">
            @if ($prapesan)
                <x-tamu.ikon nama="kalender" ukuran="14" />
            @else
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
            @endif
        </span>
        <div class="min-w-0 flex-1 sm:flex sm:items-baseline sm:gap-2.5">
            <div class="truncate whitespace-nowrap text-[13px] font-bold leading-snug tabular-nums text-ink-900 sm:flex-none" data-pita-judul>{{ $res['kode'] }} · {{ $res['nama'] }} · {{ $kamarPita }}</div>
            <div class="text-[12px] leading-snug text-status-available sm:min-w-0">
                <span class="sm:hidden">{{ $hp }}</span><span class="max-sm:hidden">{{ $lebar }}</span>
            </div>
        </div>
        @if ($res['sesi'] ?? false)
            <button type="button" @click="$dispatch('buka-ganti-reservasi', { id: 'ganti-reservasi', asal: $el })" data-ganti-reservasi
                    class="relative inline-flex h-8 flex-none items-center rounded-full border border-[rgba(92,158,103,.45)] bg-white/60 px-3 text-[12.5px] font-bold text-status-available transition hover:bg-white pointer-coarse:before:absolute pointer-coarse:before:inset-x-0 pointer-coarse:before:-inset-y-1">
                <span class="sm:hidden">Ganti</span><span class="max-sm:hidden">Ganti reservasi</span>
            </button>
        @endif
    </div>
</div>
@if ($res['sesi'] ?? false)
    <x-modal-tamu id="ganti-reservasi" judul="Ganti reservasi?" acara="buka-ganti-reservasi" lebar="sm:max-w-[420px]" lembar data-konfirmasi-ganti>
        <p class="m-0">{{ $res['kode'] }} tidak lagi dipakai di perangkat ini. Reservasi dan pesanan yang sudah ada tidak berubah. Setelah itu, masukkan token reservasi Anda.</p>
        <x-slot:kaki>
            <div class="grid grid-cols-2 gap-2">
                <button type="button" @click="tutup()" class="h-11 rounded border border-cream-400 bg-transparent text-[13.5px] font-semibold text-ink-900 hover:bg-cream-200">Batal</button>
                <button type="button" @click="tutup(); $dispatch('ganti-reservasi-ya')" data-ganti-reservasi-ya
                        class="h-11 rounded border-0 bg-brown-800 text-[13.5px] font-semibold text-cream-50 hover:bg-brown-900">Ganti reservasi</button>
            </div>
        </x-slot:kaki>
    </x-modal-tamu>
@endif
