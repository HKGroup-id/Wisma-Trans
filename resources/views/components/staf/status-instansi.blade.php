@props(['instansi' => null])
{{-- Lencana status instansi (Institution::kodeStatus): Baru, Belum terverifikasi, Terverifikasi. Tanpa instansi = Baru. --}}
@php $kode = $instansi?->kodeStatus() ?? 'baru'; @endphp
<span {{ $attributes->class([
    'wt-lencana',
    'bg-[rgba(92,158,103,.16)] text-status-available' => $kode === 'terverifikasi',
    'bg-[rgba(232,172,69,.2)] text-[#7A520C]' => $kode === 'baru',
    'bg-[rgba(212,81,74,.12)] text-status-dirty' => $kode === 'belum',
]) }} data-status-instansi="{{ $kode }}">{{ \App\Models\Institution::STATUS[$kode] }}</span>
