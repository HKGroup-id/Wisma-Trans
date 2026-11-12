@props(['wire' => false])
{{-- Isian jebakan bot (App\Support\Jebakan): tidak terlihat dan tidak bisa difokus manusia; bot yang mengisi semua isian
     ditolak. wire: komponen Livewire (properti situsWeb dan waktu buka dari trait JebakanBot); tanpa wire: formulir biasa
     dengan penanda waktu _mulai terenkripsi. --}}
<div aria-hidden="true" style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden">
    <label>Situs web <input type="text" tabindex="-1" autocomplete="off"
        @if ($wire) wire:model="situsWeb" @else name="{{ \App\Support\Jebakan::ISIAN }}" @endif></label>
</div>
@unless ($wire)
    <input type="hidden" name="_mulai" value="{{ \App\Support\Jebakan::penandaMulai() }}">
@endunless
