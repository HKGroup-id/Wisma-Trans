@props(['jenis'])
{{-- Token sekali pakai untuk formulir pembuatan pesanan (App\Support\TokenSekali): dikirim sebagai _sekali; kiriman ganda
     dengan token yang sama diarahkan ke pesanan yang sudah dibuat. --}}
<input type="hidden" name="_sekali" value="{{ \App\Support\TokenSekali::buat($jenis) }}">
