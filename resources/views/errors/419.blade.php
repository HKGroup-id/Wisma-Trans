@php
    // Formulir dikirim setelah sesi habis (token CSRF tidak berlaku). Halaman sebelumnya dibuka ulang supaya mendapat token baru.
    $kembali = url()->previous() !== url()->current() ? url()->previous() : route('home');
@endphp
@include('errors.layout', [
    'kode' => '419',
    'polos' => true,
    'judul' => 'Sesi berakhir',
    'pesan' => 'Halaman sudah terlalu lama dibuka. Muat ulang halaman lalu coba lagi.',
    'tombol' => [
        ['label' => 'Muat ulang', 'url' => $kembali, 'utama' => true],
        ['label' => 'Ke beranda', 'url' => route('home')],
    ],
])
