{{--
    Konfirmasi nomor WhatsApp pemesan sebelum batal, ubah tanggal, atau rekening pengembalian lewat token/QR
    (ReservasiTamuController::konfirmasiHp, AksesReservasi::verifikasiHp; sekali per session, batas 5 salah per 15 menit).
    Hanya ditampilkan bila $perluHp (bukan akun pemilik dan belum dikonfirmasi). Satu formulir per halaman (id konfirmasi-hp).
    Variabel: $r, $token, $petunjukHp (boleh null), $untuk (kalimat tujuan, opsional).
--}}
@php($untuk ??= 'mengubah atau membatalkan reservasi')

<form id="konfirmasi-hp" method="POST" action="{{ route('reservasi.konfirmasi-hp', ['kode' => $r->reservation_code]) }}" novalidate
      class="scroll-mt-24 rounded-lg border border-cream-300 bg-cream-100 p-4" data-konfirmasi-hp>
    @csrf
    <input type="hidden" name="t" value="{{ $token }}">
    <p class="m-0 text-[13px] leading-relaxed text-ink-900">Untuk {{ $untuk }}, konfirmasi dulu nomor WhatsApp pemesan. Langkah ini menjaga reservasi Anda bila tautan atau QR terlihat orang lain.</p>
    <label class="wt-field-label mb-1.5 mt-3 block" for="hp-kelola">{{ \App\Services\Reservasi\AksesReservasi::MINTA_HP }}</label>
    <div class="flex gap-2">
        <input id="hp-kelola" type="tel" name="hp" inputmode="tel" maxlength="20" autocomplete="tel" placeholder="08xxxxxxxxxx" value="{{ old('hp') }}"
               class="wt-input min-w-0 flex-1 @error('hp') is-invalid @enderror" @error('hp') aria-invalid="true" aria-describedby="galat-hp-kelola" @enderror>
        <button type="submit" class="h-10 pointer-coarse:h-11 flex-none rounded-lg border-0 bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900">Konfirmasi</button>
    </div>
    @error('hp')<p id="galat-hp-kelola" class="mb-0 mt-1.5 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
    @if ($petunjukHp)
        <p class="mb-0 mt-1.5 text-xs text-ink-500">Nomor pemesan: <span class="tabular-nums">{{ $petunjukHp }}</span></p>
    @endif
</form>
