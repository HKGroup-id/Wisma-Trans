@props([
    'user',
    'ukuran' => 40,                          // diameter dalam piksel
    'warna' => 'bg-clay-500 text-cream-50',  // latar dan warna inisial bila belum ada foto
])
{{--
    Avatar bulat akun: foto profil (users.photo) bila ada, bila tidak inisial dua kata pertama nama.
    Avatar akun yang sedang masuk (navbar, header staf) ikut berganti tanpa muat ulang lewat acara avatar-diubah
    dari halaman Profil.
--}}
@php
    $url = $user?->urlFoto();
    $milikSaya = $user && auth()->id() === $user->id;
@endphp
<span {{ $attributes->class(['inline-flex flex-none items-center justify-center overflow-hidden rounded-full font-display font-bold leading-none tracking-[.02em]', $warna]) }}
      style="width: {{ $ukuran }}px; height: {{ $ukuran }}px; font-size: {{ max(10, round($ukuran * .36)) }}px" data-avatar="{{ $url ? 'foto' : 'inisial' }}" aria-hidden="true"
      @if ($milikSaya) x-data="{ url: @js($url) }" @avatar-diubah.window="url = $event.detail.url" :data-avatar="url ? 'foto' : 'inisial'" @endif>
    @if ($milikSaya)
        <img x-show="url" :src="url" @if ($url) src="{{ $url }}" @else x-cloak @endif alt="" width="{{ $ukuran }}" height="{{ $ukuran }}" class="h-full w-full object-cover" decoding="async">
        <span x-show="! url" @if ($url) x-cloak @endif>{{ $user->inisial() }}</span>
    @elseif ($url)
        <img src="{{ $url }}" alt="" width="{{ $ukuran }}" height="{{ $ukuran }}" class="h-full w-full object-cover" loading="lazy" decoding="async">
    @else
        {{ $user?->inisial() }}
    @endif
</span>
