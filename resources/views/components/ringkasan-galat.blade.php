@props([
    'daftar',   // kunci galat => label isian, urut sesuai letaknya di halaman
])
{{--
    Ringkasan galat di dekat tombol kirim: "Periksa kembali 2 isian: Nomor WhatsApp, Metode pembayaran". Setiap nama
    isian menggulir ke isiannya (data-gulir-error, ditangani gulir-ke-error.js).
--}}
@if (count($daftar))
    <div role="alert" {{ $attributes->merge(['class' => 'flex items-start gap-2 rounded-md border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-3 py-2 text-xs leading-snug text-ink-900']) }} data-ringkasan-galat>
        <svg class="mt-px flex-none text-status-dirty" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/></svg>
        <span class="min-w-0">
            <span class="font-semibold text-status-dirty">Periksa kembali {{ count($daftar) }} isian:</span>
            @foreach ($daftar as $kunci => $label)
                <button type="button" data-gulir-error="{{ $kunci }}" class="border-0 bg-transparent p-0 text-xs text-ink-900 underline decoration-[rgba(212,81,74,.5)] underline-offset-2 hover:text-status-dirty">{{ $label }}</button>{{ $loop->last ? '' : ',' }}
            @endforeach
        </span>
    </div>
@endif
