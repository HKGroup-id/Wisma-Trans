@props([
    'nama',          // kunci galat validasi, misalnya 'hp'
    'id' => null,    // id pesan untuk aria-describedby isiannya; bawaan "galat-{nama}"
])
{{--
    Pesan galat satu isian: teks kecil merah dengan ikon peringatan, tepat di bawah isian. data-error dipakai skrip
    gulir-ke-error.js (gulir ke galat pertama, tautkan aria-invalid/aria-describedby). Isiannya memberi
    aria-invalid="true" dan aria-describedby="{{ id }}" bila $errors->has($nama).
--}}
@error($nama)
    <span id="{{ $id ?? 'galat-'.str_replace('.', '-', $nama) }}" data-error="{{ $nama }}" role="alert"
          {{ $attributes->merge(['class' => 'mt-1.5 flex items-start gap-1.5 text-xs font-medium leading-snug text-status-dirty']) }}>
        <svg class="mt-px flex-none" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/></svg>
        <span>{{ $message }}</span>
    </span>
@enderror
