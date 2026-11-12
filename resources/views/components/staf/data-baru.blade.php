@props(['area'])
{{-- Halaman staf non-Livewire: bilah "Ada data baru · Muat ulang" yang dimunculkan resources/js/denyut.js bila versi area
     (App\Services\Realtime\Denyut::AREA, boleh beberapa dipisah spasi) berubah. Tidak memuat ulang otomatis. --}}
<div hidden data-denyut-bar="{{ $area }}" role="status"
     {{ $attributes->merge(['class' => 'mb-4 flex items-center gap-3 rounded-lg border border-sand-300/70 bg-sand-300/15 px-4 py-2.5 text-[13px] text-ink-900']) }}>
    <span class="flex-1">Ada data baru.</span>
    <button type="button" onclick="location.reload()" class="h-8 rounded border-0 bg-brown-800 px-3.5 text-[12px] font-semibold text-cream-50 hover:bg-brown-900">Muat ulang</button>
</div>
