{{-- Reservasi instansi langsung: data kedatangan dan penanggung jawab rombongan (di atas isian Setujui yang sama).
     Tanggal mengikuti aturan walk-in: mulai hari ini, atau kemarin bila datang sebelum jam early check-in. --}}
@php $galatIsian = fn ($f) => $errors->has($f) ? 'is-invalid' : ''; @endphp
<section class="rounded-md border border-cream-300 bg-cream-100 p-3.5 sm:p-4" data-data-kedatangan>
    <h3 class="mb-3 mt-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">Data kedatangan</h3>
    <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] sm:items-end">
        <div class="min-w-0" data-isian>
            <span class="wt-field-label mb-1.5 flex items-baseline justify-between gap-3">Check-in <x-tanda-wajib />
                @error('masukLangsung')<span class="min-w-0 truncate text-[11px] font-medium normal-case tracking-normal text-status-dirty" data-error>{{ $message }}</span>@enderror</span>
            <x-staf.tanggal wire:model.live="masukLangsung" :nilai="$masukLangsung" :min="$masukPalingAwal" label="Tanggal check-in" wajib hari class="w-full" />
        </div>
        <div class="min-w-0" data-isian>
            <span class="wt-field-label mb-1.5 flex items-baseline justify-between gap-3">Check-out <x-tanda-wajib />
                @error('keluarLangsung')<span class="min-w-0 truncate text-[11px] font-medium normal-case tracking-normal text-status-dirty" data-error>{{ $message }}</span>@enderror</span>
            <x-staf.tanggal wire:model.live="keluarLangsung" :nilai="$keluarLangsung" :min="\App\Livewire\Tamu\UbahReservasi::tanggalSah($masukLangsung) ? \Carbon\CarbonImmutable::parse($masukLangsung)->addDay()->toDateString() : $masukPalingAwal" label="Tanggal check-out" wajib hari class="w-full" />
        </div>
        <span @class(['inline-flex h-11 flex-none items-center self-start rounded-full px-3.5 text-[13px] font-semibold tabular-nums sm:self-auto',
                      'bg-cream-200 text-brown-800' => $malam, 'bg-cream-50 text-ink-500' => ! $malam]) data-malam-langsung>{{ $malam ? $malam.' malam' : '– malam' }}</span>
    </div>
    @if ($masukKemarin)
        <p class="mb-0 mt-2 text-xs leading-normal text-ink-500">Kedatangan sebelum pukul {{ $jamEarly }} dihitung menginap mulai malam sebelumnya.</p>
    @endif

    <div class="mt-4 grid gap-3 sm:grid-cols-[140px_minmax(0,1fr)]">
        <x-staf.isian nama="jumlahKamarLangsung" label="Jumlah kamar" wajib>
            <input type="number" min="1" max="100" inputmode="numeric" wire:model.live.debounce.400ms="jumlahKamarLangsung" aria-required="true" class="wt-input tabular-nums {{ $galatIsian('jumlahKamarLangsung') }}">
        </x-staf.isian>
        <x-staf.isian nama="kegiatanLangsung" label="Kegiatan (opsional)">
            <input type="text" wire:model="kegiatanLangsung" maxlength="150" placeholder="Contoh: Pemeliharaan gardu" class="wt-input {{ $galatIsian('kegiatanLangsung') }}">
        </x-staf.isian>
        <x-staf.isian nama="catatanLangsung" label="Catatan (opsional)" class="sm:col-span-2">
            <input type="text" wire:model="catatanLangsung" maxlength="500" placeholder="Contoh: Mohon kamar berdekatan" class="wt-input {{ $galatIsian('catatanLangsung') }}">
        </x-staf.isian>
    </div>

    <h4 class="mb-2 mt-4 text-[13px] font-semibold">Penanggung jawab rombongan</h4>
    <div class="grid gap-3 sm:grid-cols-3">
        <x-staf.isian nama="namaPj" label="Nama" wajib>
            <input type="text" wire:model.live.blur="namaPj" maxlength="100" autocomplete="off" aria-required="true" class="wt-input {{ $galatIsian('namaPj') }}">
        </x-staf.isian>
        <x-staf.isian nama="hpPj" label="Nomor HP / WhatsApp" wajib>
            <input type="tel" wire:model.live.blur="hpPj" autocomplete="off" placeholder="08xxxxxxxxxx" aria-required="true" class="wt-input {{ $galatIsian('hpPj') }}">
        </x-staf.isian>
        <x-staf.isian nama="emailPj" label="Email (opsional)">
            <input type="email" wire:model="emailPj" maxlength="150" autocomplete="off" class="wt-input {{ $galatIsian('emailPj') }}">
        </x-staf.isian>
    </div>
    <p class="mb-0 mt-2 text-xs text-ink-500">Bukti pemesanan dikirim ke penanggung jawab lewat WhatsApp (dan email bila diisi) setelah disimpan.</p>
</section>
