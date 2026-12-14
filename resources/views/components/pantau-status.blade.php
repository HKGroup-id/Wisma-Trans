@props(['url', 'data', 'jeda' => null, 'aktif' => true])
{{-- Pemantau status halaman tamu (resources/js/pantau-status.js): url endpoint versi ringan dan versi/butir awal
     dari App\Services\Realtime\StatusTamu. Halaman dimuat ulang dengan toast bila staf mengubah statusnya.
     $jeda: interval dalam ms (bawaan 5 detik di JS); $aktif false: tidak dipasang sama sekali (tidak ada yang dipantau). --}}
@if ($aktif)
    <div hidden data-pantau-status="{{ $url }}" data-versi="{{ $data['versi'] }}" data-butir="{{ json_encode($data['butir']) }}" @if ($jeda) data-jeda="{{ $jeda }}" @endif></div>
@endif
