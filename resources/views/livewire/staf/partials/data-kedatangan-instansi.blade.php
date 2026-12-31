{{-- Reservasi instansi langsung, bagian Kedatangan: tanggal (satu kotak check-in | malam | check-out), jumlah kamar, kegiatan,
     catatan. Penanggung jawab rombongan ada di bagian Instansi dan penanggung jawab.
     Tanggal mengikuti aturan walk-in: mulai hari ini, atau kemarin bila datang sebelum jam early check-in. --}}
@php $galatIsian = fn ($f) => $errors->has($f) ? 'is-invalid' : ''; @endphp
<div data-data-kedatangan>
    {{-- HP: kolom sempit, jadi isian tanggal tanpa bingkai sendiri (kotak sudah berbingkai), tanpa ikon kalender dan nama hari;
         huruf tetap 16px (iOS), angka proporsional supaya dd/mm/yyyy muat --}}
    <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] rounded-xl border border-cream-300 bg-white
                max-sm:[&_[data-input-tanggal]_svg]:hidden max-sm:[&_[data-hari-tampil]]:hidden max-sm:[&_.wt-isian-tanggal]:border-transparent! max-sm:[&_.wt-isian-tanggal]:bg-transparent! max-sm:[&_.wt-isian-tanggal]:px-1! max-sm:[&_.wt-isian-tanggal]:[font-variant-numeric:normal]" data-kotak-tanggal>
        <div class="min-w-0 pt-2 sm:p-3" data-isian>
            <span class="wt-field-label mb-0.5 flex items-baseline justify-between gap-2 whitespace-nowrap px-2.5 sm:mb-1.5 sm:px-0">Check-in <x-tanda-wajib />
                @error('masukLangsung')<span class="min-w-0 truncate text-[11px] font-medium normal-case tracking-normal text-status-dirty" data-error>{{ $message }}</span>@enderror</span>
            <x-staf.tanggal wire:model.live="masukLangsung" :nilai="$masukLangsung" :min="$masukPalingAwal" label="Tanggal check-in" wajib hari class="w-full" />
        </div>
        <div @class(['flex w-14 flex-col items-center justify-center border-x border-cream-300 bg-cream-100 text-center sm:w-[72px]', 'text-ink-500' => ! $malam]) data-malam-langsung>
            <span class="font-display text-[18px] font-extrabold leading-none tabular-nums text-ink-900">{{ $malam ?: '–' }}</span>
            <span class="mt-1 text-[11px] leading-none text-ink-500">malam</span>
        </div>
        <div class="min-w-0 pt-2 sm:p-3" data-isian>
            <span class="wt-field-label mb-0.5 flex items-baseline justify-between gap-2 whitespace-nowrap px-2.5 sm:mb-1.5 sm:px-0">Check-out <x-tanda-wajib />
                @error('keluarLangsung')<span class="min-w-0 truncate text-[11px] font-medium normal-case tracking-normal text-status-dirty" data-error>{{ $message }}</span>@enderror</span>
            <x-staf.tanggal wire:model.live="keluarLangsung" :nilai="$keluarLangsung" :min="\App\Livewire\Tamu\UbahReservasi::tanggalSah($masukLangsung) ? \Carbon\CarbonImmutable::parse($masukLangsung)->addDay()->toDateString() : $masukPalingAwal" label="Tanggal check-out" wajib hari class="w-full" />
        </div>
    </div>
    @if ($masukKemarin)
        <p class="mb-0 mt-2 text-xs leading-normal text-ink-500">Kedatangan sebelum pukul {{ $jamEarly }} dihitung menginap mulai malam sebelumnya.</p>
    @endif

    {{-- HP: jumlah kamar dan kegiatan sebaris, catatan di bawahnya; sm+: tiga kolom --}}
    <div class="mt-4 grid grid-cols-[104px_minmax(0,1fr)] gap-3 sm:grid-cols-[140px_minmax(0,1fr)_minmax(0,1fr)]">
        <x-staf.isian nama="jumlahKamarLangsung" label="Jumlah kamar" wajib>
            <input type="number" min="1" max="100" inputmode="numeric" wire:model.live.debounce.400ms="jumlahKamarLangsung" aria-required="true" class="wt-input tabular-nums {{ $galatIsian('jumlahKamarLangsung') }}">
        </x-staf.isian>
        <x-staf.isian nama="kegiatanLangsung" label="Kegiatan (opsional)">
            <input type="text" wire:model="kegiatanLangsung" maxlength="150" placeholder="Contoh: Pemeliharaan gardu" class="wt-input {{ $galatIsian('kegiatanLangsung') }}">
        </x-staf.isian>
        <x-staf.isian nama="catatanLangsung" label="Catatan (opsional)" class="col-span-2 sm:col-span-1">
            <input type="text" wire:model="catatanLangsung" maxlength="500" placeholder="Contoh: Mohon kamar berdekatan" class="wt-input {{ $galatIsian('catatanLangsung') }}">
        </x-staf.isian>
    </div>
</div>
