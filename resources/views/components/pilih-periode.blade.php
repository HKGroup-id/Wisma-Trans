@props([
    'periode',            // App\Services\Laporan\Periode terpilih
    'aksi' => null,       // URL formulir GET (Laporan); kosong = mode Livewire (wire:model.live periode, dari, sampai)
])
{{--
    Pemilih periode bersama untuk grafik dan laporan: 7 hari, 30 hari, 3/6/12 bulan, tahun ini, rentang khusus, dan seterusnya
    (Periode::PRESET). Periode tersimpan di query string (?periode=&dari=&sampai=) supaya tautannya bisa dibagikan.
--}}
@php
    use App\Services\Laporan\Periode;

    $p = $periode;
    $livewire = $aksi === null;
@endphp
@if ($livewire)
    <div {{ $attributes->class('flex flex-wrap items-end gap-3') }} x-data="{ periode: @js($p->preset) }" data-pilih-periode>
        <label class="block max-sm:w-full">
            <span class="wt-field-label mb-1.5 block">Periode</span>
            <select wire:model.live="periode" x-model="periode" class="wt-input w-full sm:w-[170px]">
                @foreach (Periode::PRESET as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select>
        </label>
        <template x-if="periode === 'rentang'">
            <div class="flex flex-wrap items-end gap-2">
                <label class="block"><span class="wt-field-label mb-1.5 block">Dari</span><x-input-tanggal wire:model.live="dari" :value="$p->mulai->toDateString()" label="Dari" class="w-full sm:w-[170px]" /></label>
                <label class="block"><span class="wt-field-label mb-1.5 block">Sampai</span><x-input-tanggal wire:model.live="sampai" :value="$p->akhir->toDateString()" label="Sampai" class="w-full sm:w-[170px]" /></label>
            </div>
        </template>
        <div class="text-[13px] text-ink-500">
            <div class="font-semibold text-ink-900" data-label-periode>{{ $p->label() }}</div>
            dibanding {{ $p->pembandingSamaPanjang()->label() }}
        </div>
        {{ $slot }}
    </div>
@else
    <form method="GET" action="{{ $aksi }}" {{ $attributes->class('flex flex-wrap items-end gap-3') }} x-data="{ periode: @js($p->preset) }" data-pilih-periode>
        <label class="block max-sm:w-full">
            <span class="wt-field-label mb-1.5 block">Periode</span>
            <select name="periode" x-model="periode" @change="periode !== 'rentang' && $el.form.submit()" class="wt-input w-full sm:w-[170px]">
                @foreach (Periode::PRESET as $v => $l)<option value="{{ $v }}" @selected($p->preset === $v)>{{ $l }}</option>@endforeach
            </select>
        </label>
        <template x-if="periode === 'rentang'">
            <div class="flex flex-wrap items-end gap-2">
                <label class="block"><span class="wt-field-label mb-1.5 block">Dari</span><x-input-tanggal name="dari" :value="$p->mulai->toDateString()" label="Dari" class="w-full sm:w-[170px]" /></label>
                <label class="block"><span class="wt-field-label mb-1.5 block">Sampai</span><x-input-tanggal name="sampai" :value="$p->akhir->toDateString()" label="Sampai" class="w-full sm:w-[170px]" /></label>
                <button class="h-10 rounded border-0 bg-brown-800 px-4 text-xs font-bold text-cream-50 hover:bg-brown-900">Terapkan</button>
            </div>
        </template>
        <div class="text-[13px] text-ink-500">
            <div class="font-semibold text-ink-900" data-label-periode>{{ $p->label() }}</div>
            dibanding {{ $p->sebelumnya()->label() }}
        </div>
        {{ $slot }}
    </form>
@endif
