@props(['i', 'aktif' => null, 'hapus' => false, 'urlUbah' => null]) {{-- urlUbah: formulir di halaman sendiri --}}
{{-- Tombol per baris: Ubah, Nonaktifkan/Aktifkan bila datanya punya status aktif, dan Hapus bila diizinkan --}}
<div class="flex flex-wrap items-center justify-end gap-1.5">
    {{ $slot }}
    @if ($urlUbah)
        <a href="{{ $urlUbah }}" class="wt-btn-sm text-brown-800 hover:text-brown-800 hover:no-underline" data-tautan-ubah>Ubah</a>
    @else
        <button type="button" @click="ubah({{ $i }})" class="wt-btn-sm">Ubah</button>
    @endif
    @if ($aktif === true)
        <button type="button" @click="nonaktifkan({{ $i }})" class="wt-btn-sm !text-clay-600">Nonaktifkan</button>
    @elseif ($aktif === false)
        <button type="button" @click="aktifkan({{ $i }})" class="wt-btn-sm !text-status-available">Aktifkan</button>
    @endif
    @if ($hapus)
        <button type="button" @click="hapusData({{ $i }})" class="wt-btn-sm !text-status-dirty">Hapus</button>
    @endif
</div>
