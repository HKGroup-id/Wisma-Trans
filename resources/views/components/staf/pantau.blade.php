@props([
    'jalan' => true,   // false selama panel atau formulir terbuka (DengarDenyut::sedangSibuk): elemen polling dilepas
    'teks' => true,    // false: elemen kosong tanpa tulisan (halaman yang tidak punya tempat "Diperbarui")
])
{{--
    Pembaruan otomatis halaman staf pantauan: wire:poll dengan interval bersama (App\Support\IntervalPantau,
    config app.poll_interval, bawaan 10 detik). Tanpa .visible supaya tetap berjalan saat halaman digulir; Livewire sendiri
    memperlambat polling di tab latar. wire:key berbeda supaya polling benar-benar berhenti dan mulai lagi saat panel dibuka
    dan ditutup. Isi bawaan: "Diperbarui HH.mm WITA".
--}}
@php $interval = \App\Support\IntervalPantau::teks(); @endphp
@if ($jalan)
    <span wire:key="pantau-jalan" wire:poll.{{ $interval }} {{ $attributes }} data-pantau-staf="{{ $interval }}" @unless ($teks) aria-hidden="true" @endunless>{{ $teks ? 'Diperbarui '.now()->format('H.i').' WITA' : '' }}</span>
@else
    <span wire:key="pantau-jeda" {{ $attributes }} data-pantau-staf="jeda" @unless ($teks) aria-hidden="true" @endunless>{{ $teks ? 'Diperbarui '.now()->format('H.i').' WITA · jeda' : '' }}</span>
@endif
