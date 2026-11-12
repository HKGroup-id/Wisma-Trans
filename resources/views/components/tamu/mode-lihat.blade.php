@props(['jenis', 'kode', 'hp' => null, 'email' => null, 'telepon' => null])
{{-- Halaman pesanan yang dibuka dari Cek Pesanan (lihat saja, tanpa token). Tombol kirim mengirim tautan kelola bertoken
     ke WhatsApp atau email pemesan yang tersimpan, bukan yang diketik (CekPesananLihatController::kirimUlang). Email hanya
     untuk reservasi. Setelah terkirim tombol nonaktif dengan hitung mundur sampai boleh kirim ulang (10 menit, gabungan). --}}
@php
    use App\Http\Controllers\Tamu\CekPesananLihatController;
    use Illuminate\Support\Facades\RateLimiter;

    $telepon ??= \App\Support\KontakWisma::telepon();
    $reservasi = $jenis === 'reservasi';
    $email = $reservasi ? $email : null;
    // Kode di alamat ORD-2026-10-0084 = kode pesanan ORD/2026/10/0084
    $kunci = 'kirim-ulang-tautan:'.$jenis.'|'.($reservasi ? $kode : str_replace('-', '/', $kode));
    $sisa = RateLimiter::tooManyAttempts($kunci, 1) ? RateLimiter::availableIn($kunci) : 0;
    $aksi = route('cek.lihat.kirim', ['jenis' => $jenis, 'kode' => $kode]);
    $poin = 'flex items-start gap-2.5';
    $ikon = 'mt-px text-[#3F6B9C]';
@endphp
<section id="mode-lihat" {{ $attributes->merge(['class' => 'mb-6 scroll-mt-24 rounded-xl border border-[rgba(108,149,196,.35)] bg-[rgba(108,149,196,.07)] p-5']) }}
         aria-labelledby="judul-mode-lihat" data-mode-lihat
         x-data="{ sisa: {{ $sisa }}, init() { const t = setInterval(() => { if (this.sisa > 0) this.sisa--; else clearInterval(t); }, 1000); },
                   get teksSisa() { return Math.floor(this.sisa / 60) + '.' + String(this.sisa % 60).padStart(2, '0'); } }">
    <div class="flex flex-col gap-5 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0 flex-1">
            <h2 id="judul-mode-lihat" class="m-0 flex items-center gap-2 text-[15px] font-bold text-ink-900">
                <svg class="flex-none text-[#3F6B9C]" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
                Mode lihat saja
            </h2>
            <p class="mb-0 mt-1.5 text-[13px] leading-relaxed text-ink-900">
                {{ $reservasi ? 'Untuk membatalkan atau mengubah tanggal, pilih salah satu cara berikut:' : 'Untuk mengelola pesanan ini, pilih salah satu cara berikut:' }}
            </p>
            <ul class="m-0 mt-2.5 flex list-none flex-col gap-1.5 p-0 text-[13px] leading-snug text-ink-900" data-cara-kelola>
                <li class="{{ $poin }}"><x-tamu.ikon nama="tautan" ukuran="15" class="{{ $ikon }}" />Buka tautan dari pesan WhatsApp atau email {{ $reservasi ? 'reservasi' : 'pesanan' }}</li>
                <li class="{{ $poin }}"><x-tamu.ikon nama="perangkat" ukuran="15" class="{{ $ikon }}" />Buka dari perangkat yang dipakai saat memesan</li>
                <li class="{{ $poin }}"><x-tamu.ikon nama="orang" ukuran="15" class="{{ $ikon }}" />
                    <span>Masuk ke akun dengan nomor WhatsApp pemesan · <a href="{{ route('login') }}" @click.prevent="$dispatch('buka-akun', { mode: 'masuk', kembali: @js(url()->current()) })" class="font-semibold">Masuk</a></span></li>
                <li class="{{ $poin }}"><x-tamu.ikon nama="telepon" ukuran="15" class="{{ $ikon }}" />Hubungi resepsionis {{ $telepon }}</li>
            </ul>
        </div>

        <div class="flex flex-none flex-col gap-3 sm:w-[290px]">
            @if (session('tautan_terkirim'))
                <p class="m-0 rounded-lg border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)] px-3 py-2.5 text-[13px] leading-snug text-ink-900" role="status" data-tautan-terkirim>{{ session('tautan_terkirim') }}</p>
            @endif
            <form method="POST" action="{{ $aksi }}" class="m-0">
                @csrf
                <input type="hidden" name="saluran" value="wa">
                <button type="submit" :disabled="sisa > 0" @disabled($sisa > 0)
                        class="h-11 w-full rounded-lg border-0 bg-clay-500 px-4 font-display text-[11px] font-bold uppercase tracking-[.06em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-55" data-kirim-wa>
                    <span x-show="sisa === 0" @if ($sisa) x-cloak @endif>Kirim tautan kelola ke WhatsApp</span>
                    <span x-show="sisa > 0" @unless ($sisa) x-cloak @endunless x-text="'Kirim ulang dalam ' + teksSisa">Kirim ulang dalam {{ intdiv($sisa, 60) }}.{{ str_pad((string) ($sisa % 60), 2, '0', STR_PAD_LEFT) }}</span>
                </button>
                <span class="mt-1 block text-center text-[11px] text-ink-500 sm:text-right">Dikirim ke {{ \App\Support\IzinCekPesanan::samarkan($hp) }}</span>
            </form>
            @if ($email)
                <form method="POST" action="{{ $aksi }}" class="m-0">
                    @csrf
                    <input type="hidden" name="saluran" value="email">
                    <button type="submit" :disabled="sisa > 0" @disabled($sisa > 0)
                            class="h-10 w-full rounded-lg border border-[rgba(63,107,156,.4)] bg-cream-50 px-4 text-[13px] font-semibold text-[#3F6B9C] hover:bg-[rgba(108,149,196,.12)] disabled:cursor-not-allowed disabled:opacity-55" data-kirim-email>Kirim ke email</button>
                    <span class="mt-1 block text-center text-[11px] text-ink-500 sm:text-right">Dikirim ke {{ CekPesananLihatController::samarkanEmail($email) }}</span>
                </form>
            @endif
        </div>
    </div>
</section>
