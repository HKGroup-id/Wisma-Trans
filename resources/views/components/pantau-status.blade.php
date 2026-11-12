@props(['url', 'data'])
{{-- Pemantau status halaman tamu (resources/js/pantau-status.js): url endpoint versi ringan dan versi/butir awal
     dari App\Services\Realtime\StatusTamu. Halaman dimuat ulang dengan toast bila staf mengubah statusnya. --}}
<div hidden data-pantau-status="{{ $url }}" data-versi="{{ $data['versi'] }}" data-butir="{{ json_encode($data['butir']) }}"></div>
