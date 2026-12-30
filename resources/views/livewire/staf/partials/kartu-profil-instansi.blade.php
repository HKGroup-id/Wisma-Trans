{{--
    Kartu profil instansi (CRM) untuk Pengajuan Instansi, Detail reservasi, dan detail Instansi: nama, lencana "Instansi",
    status Terverifikasi/Baru (Institution::labelStatus), dan "Kunjungan: N kali · terakhir <tanggal>"
    (ProfilPelanggan::untukInstansi: reservasi atas nama instansi yang sudah check-out, dari PIC mana pun), plus tautan ke
    detail instansi. $instansi (Institution), $profil, $tautan (opsional).
--}}
@php
    $terakhir = $profil['terakhir'] ?? null;
@endphp
<section class="rounded border border-cream-300 bg-cream-100 px-4 py-3 text-[13px]" data-profil-instansi>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <span class="wt-lencana bg-[rgba(108,149,196,.16)] text-[#3F6D9E]" data-segmen>Instansi</span>
        <span class="font-semibold">{{ $instansi->name }}</span>
        <x-staf.status-instansi :instansi="$instansi" />
        @if (! empty($tautan))
            <a href="{{ $tautan }}" class="wt-sentuh ml-auto text-[12px] font-semibold text-clay-600" data-lihat-instansi>Lihat instansi</a>
        @endif
    </div>
    <p class="m-0 mt-1.5" data-kunjungan-instansi>
        <span class="text-ink-500">Kunjungan:</span>
        @if ($profil['kunjungan'] > 0)
            {{ $profil['kunjungan'] }} kali · terakhir {{ \Illuminate\Support\Carbon::parse($terakhir)->translatedFormat('j M Y') }}
        @else
            belum pernah menginap
        @endif
    </p>
</section>
