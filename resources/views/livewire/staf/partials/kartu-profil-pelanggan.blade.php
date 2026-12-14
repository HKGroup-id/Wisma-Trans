{{--
    Kartu profil tamu (CRM) untuk Check-in, Reservasi Langsung, dan Detail reservasi: lencana segmen (Perorangan/Instansi),
    label "Tamu baru" / "Kunjungan ke-N" (kunjungan pribadi, ProfilPelanggan), dan "terakhir menginap <tanggal>" dari
    kunjungan pribadi terakhir, plus tautan "Lihat profil".
    $profil dari ProfilPelanggan::untuk(), $label, $tautan (opsional) ke detail pelanggan.
--}}
@php
    $terakhir = $profil['kunjungan']['terakhir_pribadi'] ?? null;
@endphp
<div class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded border border-cream-300 bg-cream-100 px-4 py-3 text-[13px]" data-kartu-profil>
    <span @class(['wt-lencana', 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]' => $profil['segmen']['b2b'], 'bg-[rgba(181,113,74,.14)] text-clay-600' => ! $profil['segmen']['b2b']])
          title="{{ $profil['segmen']['rincian'] }}" data-segmen>{{ $profil['segmen']['label'] }}</span>
    <span class="font-semibold" data-label-kunjungan>{{ $label }}</span>
    <span class="text-ink-500" data-terakhir-menginap>· {{ $terakhir ? 'terakhir menginap '.\Illuminate\Support\Carbon::parse($terakhir)->translatedFormat('j M Y') : 'belum pernah menginap' }}</span>
    @if (! empty($tautan))
        <a href="{{ $tautan }}" class="ml-auto text-[12px] font-semibold text-clay-600" data-lihat-profil>Lihat profil</a>
    @endif
</div>
