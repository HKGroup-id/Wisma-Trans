{{-- Isian "Tamu datang terlambat" (trait App\Livewire\Staf\Concerns\CatatDatangTerlambat); $r = reservasi --}}
@php
    $masukTgl = $r->masuk();
    $keluarTgl = $r->keluar();
    $paling = $masukTgl && $masukTgl->gt(today()) ? $masukTgl : today();
@endphp
<div class="flex flex-col gap-3" data-form-terlambat>
    <x-staf.isian nama="tiba" label="Perkiraan tiba" tag="div">
        <div class="grid grid-cols-[1fr_120px] gap-2">
            <x-input-tanggal wire:model="tibaTanggal" :value="$this->tibaTanggal" :min="$paling->toDateString()" :max="$keluarTgl?->copy()->subDay()->toDateString()" label="Tanggal perkiraan tiba"
                             :kelas-isian="$errors->has('tiba') ? 'is-invalid' : ''" />
            <input type="time" wire:model="tibaJam" aria-label="Jam perkiraan tiba" @class(['wt-input', 'is-invalid' => $errors->has('tiba')])>
        </div>
    </x-staf.isian>
    <x-staf.isian nama="catatanTerlambat" label="Catatan (opsional)">
        <input type="text" wire:model="catatanTerlambat" maxlength="150" placeholder="Contoh: Pesawat ditunda, tiba besok pagi" @class(['wt-input', 'is-invalid' => $errors->has('catatanTerlambat')])>
    </x-staf.isian>
    <p class="m-0 text-xs text-ink-500">
        Paling lambat {{ $keluarTgl?->copy()->subDay()->translatedFormat('j F Y') }}, minimal 1 malam tersisa. Tamu ditunggu sampai pukul {{ \App\Services\Reservasi\ReservasiService::jamCheckOut() }} WITA
        sehari setelah perkiraan tiba. Tanggal menginap tidak berubah; malam yang terlewat tetap ditagihkan karena kamar ditahan.
    </p>
</div>
