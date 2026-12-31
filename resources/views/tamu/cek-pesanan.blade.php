{{--
    Cek pesanan untuk tamu tanpa akun, seperti cek pesanan tiket pesawat: kode pesanan + nomor WhatsApp pemesan, hasilnya
    halaman lihat saja (CekPesananController::cari). Tidak ada riwayat pesanan di peramban; riwayat hanya di akun (Pesanan saya).
    $aula: pengajuan aula yang baru ditemukan (belum punya halaman status), tampil sekali sebagai kartu lihat saja.
--}}
@php
    $aula ??= null;
    $fokus = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-clay-500';
@endphp
<x-layouts.guest title="Cek pesanan">
<div class="wt-teks-ringkas-hp wt-container animate-wt-masuk max-w-[560px] py-10 sm:py-14">
    <form method="POST" action="{{ route('cek.cari') }}" class="wt-card flex flex-col gap-4 p-5 sm:p-7" novalidate data-formulir-cek>
        @csrf
        <div>
            <h1 class="m-0 font-display text-[24px] font-extrabold leading-tight tracking-[.02em] sm:text-[26px]">Cek pesanan</h1>
            <p class="mb-0 mt-1.5 text-sm leading-relaxed text-ink-500">
                Untuk reservasi kamar, pesanan makanan, laundry, dan sewa aula. Masukkan kode pesanan dan nomor WhatsApp yang Anda pakai saat memesan.
            </p>
        </div>
        <label class="block">
            <span class="wt-field-label mb-1.5 block">Kode pesanan <x-tanda-wajib /></span>
            <input type="text" name="kode" value="{{ old('kode') }}" placeholder="RSV-0273" autocomplete="off" maxlength="30"
                   autocapitalize="characters" spellcheck="false" aria-required="true" aria-describedby="bantuan-kode" @error('kode') aria-invalid="true" @enderror
                   class="wt-input h-11 text-[15px] uppercase tracking-[.06em] placeholder:normal-case placeholder:tracking-normal @error('kode') is-invalid @enderror">
            @error('kode')
                <span class="mt-1.5 flex text-xs font-medium leading-snug text-status-dirty" role="alert" data-error>{{ $message }}</span>
            @enderror
            <span id="bantuan-kode" class="mt-1.5 block text-xs leading-relaxed text-ink-500" data-bantuan-kode>Kode ada di pesan WhatsApp atau email konfirmasi (contoh: RSV-0273, ORD/2026/11/0142, HB-0012)</span>
            <span class="mt-1 block text-xs leading-relaxed text-ink-500" data-bantuan-pengajuan>Pengajuan instansi memakai kode RSV yang dikirim lewat WhatsApp saat pengajuan dikirim.</span>
        </label>
        <label class="block">
            <span class="wt-field-label mb-1.5 block">Nomor WhatsApp pemesan <x-tanda-wajib /></span>
            <input type="text" name="kunci" value="{{ old('kunci') }}" placeholder="08xxxxxxxxxx" autocomplete="tel" inputmode="text" maxlength="30"
                   spellcheck="false" aria-required="true" @error('kunci') aria-invalid="true" @enderror
                   class="wt-input h-11 text-[15px] @error('kunci') is-invalid @enderror">
            @error('kunci')
                <span class="mt-1.5 flex text-xs font-medium leading-snug text-status-dirty" role="alert" data-error>{{ $message }}</span>
            @enderror
        </label>
        <button class="h-12 rounded border-0 bg-clay-500 font-display text-[13px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 {{ $fokus }}">Cari pesanan</button>
    </form>

    {{-- Pengajuan aula yang baru ditemukan: lihat saja, hanya pada respons ini --}}
    @if ($aula)
        <section class="mt-5" aria-label="Hasil pencarian" data-hasil-aula>
            <x-tamu.kartu-pesanan :p="$aula" />
        </section>
    @endif

    <p class="mb-0 mt-5 text-center text-sm leading-relaxed text-ink-500" data-ajak-masuk>
        Punya akun? <a href="{{ route('login', ['kembali' => route('pesanan')]) }}" @click.prevent="$dispatch('buka-akun', { mode: 'masuk', kembali: @js(route('pesanan')) })" class="font-semibold">Masuk</a> untuk melihat semua pesanan Anda.
    </p>
    <p class="mb-0 mt-1.5 text-center text-xs text-ink-500">Kehilangan kode? Hubungi resepsionis {{ $wisma['telepon'] ?? '' }}.</p>
</div>
</x-layouts.guest>
