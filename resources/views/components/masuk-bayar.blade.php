@props([
    'kembali' => null,   // halaman setelah masuk/daftar (RedirectsAfterLogin::simpanKembali); kosong = halaman ini
    'judul' => 'Masuk untuk membayar.',
])
{{--
    Pengganti tombol Bayar untuk tamu yang belum masuk (WajibMasukBayar). Masuk dan Daftar membuka modal akun dengan alamat
    kembali, Google lewat ?kembali=; setelah masuk tamu kembali ke halaman ini dan langsung bisa membayar.
    Dipakai juga saat endpoint bayar menjawab 401 (sesi habis): bungkus dengan x-show di komponen pemanggil.
--}}
@php $kembali ??= url()->full(); @endphp
<div {{ $attributes->merge(['class' => 'rounded-[10px] border border-cream-300 bg-cream-100 px-4 py-3.5']) }} data-masuk-bayar>
    <p class="m-0 text-[13px] leading-snug text-ink-500">
        <span class="font-semibold text-ink-900">{{ $judul }}</span> Pesanan dan pembayaran tersimpan di akun Anda dan bisa dilihat di Pesanan Saya.
    </p>
    <div class="mt-3 flex flex-wrap gap-2">
        <button type="button" @click="$dispatch('buka-akun', { mode: 'masuk', kembali: @js($kembali) })" data-masuk-bayar-masuk
                class="h-10 pointer-coarse:h-11 rounded-md border-0 bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900">Masuk</button>
        <button type="button" @click="$dispatch('buka-akun', { mode: 'daftar', kembali: @js($kembali) })" data-masuk-bayar-daftar
                class="h-10 pointer-coarse:h-11 rounded-md border border-cream-300 bg-cream-50 px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-200">Daftar</button>
        <a href="{{ route('auth.google', ['kembali' => $kembali]) }}" data-masuk-bayar-google
           class="inline-flex h-10 pointer-coarse:h-11 items-center gap-2 rounded-md border border-cream-300 bg-cream-50 px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-200 hover:no-underline">
            @include('partials.google-icon')
            Masuk dengan Google
        </a>
    </div>
</div>
