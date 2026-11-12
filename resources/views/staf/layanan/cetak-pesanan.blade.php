@php
    use App\Models\ServiceOrder;
    use App\Services\Keuangan\DetailBayar;
    use App\Services\Layanan\PesananMakananService as PM;

    /*
     * Struk (58 mm, untuk tamu) atau tiket dapur (tanpa harga) satu pesanan makanan, untuk printer thermal.
     * $jenis: struk | dapur. Dialog cetak terbuka otomatis saat halaman dibuka.
     */
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $dapur = $jenis === 'dapur';
    $meja = $o->nomorMeja();
    $kamar = $o->reservationRoom?->room?->room_number;
    $saji = ServiceOrder::SERVING[$o->serving_type] ?? $o->serving_type;
    $tempat = match (true) {
        $o->serving_type === 'room_service' && $kamar => 'Antar ke kamar '.$kamar,
        $o->serving_type === 'dine_in' && $meja => 'Makan di tempat · Meja '.$meja,
        default => $saji.($kamar ? ' · Kamar '.$kamar : ''),
    };
    $catatan = $o->catatanTanpaMeja();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $dapur ? 'Tiket dapur' : 'Struk' }} {{ $o->order_code }}</title>
    <style>
        @page { size: 58mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #EDE6D8; font: 11px/1.35 ui-monospace, 'Courier New', Courier, monospace; color: #000; }
        .kertas { width: 58mm; margin: 12px auto; padding: 3mm 3mm 5mm; background: #FFF; }
        .tengah { text-align: center; }
        .tebal { font-weight: bold; }
        .besar { font-size: 15px; }
        .sangat-besar { font-size: 20px; }
        .garis { border-top: 1px dashed #000; margin: 2mm 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 0; vertical-align: top; }
        .kanan { text-align: right; white-space: nowrap; }
        .kecil { font-size: 10px; }
        .catatan-menu { font-weight: bold; padding-left: 3mm; }
        .alat { text-align: center; font: 13px Helvetica, Arial, sans-serif; }
        .alat button { height: 40px; padding: 0 18px; border: 0; border-radius: 4px; background: #4E3423; color: #FFFDF6; font-weight: bold; cursor: pointer; }
        @media print { body { background: none; } .kertas { margin: 0; } .alat { display: none; } }
    </style>
</head>
<body onload="window.print()">
    <div class="kertas" data-cetak="{{ $jenis }}">
        @if ($dapur)
            {{-- Tiket dapur: tanpa harga --}}
            <div class="tengah tebal besar">TIKET DAPUR</div>
            <div class="tengah tebal">{{ $o->order_code }}</div>
            <div class="garis"></div>
            <div>Masuk dapur: <span class="tebal">{{ PM::mulaiAntre($o)->format('H.i') }}</span> · {{ PM::mulaiAntre($o)->translatedFormat('j M') }}</div>
            <div class="tebal" data-tempat>{{ $tempat }}</div>
            @if ($meja)
                <div class="tengah tebal sangat-besar" data-meja>MEJA {{ $meja }}</div>
            @elseif ($kamar)
                <div class="tengah tebal sangat-besar">KAMAR {{ $kamar }}</div>
            @endif
            <div class="garis"></div>
            @foreach ($o->items as $i)
                <div class="tebal besar">{{ (int) $i->quantity }} × {{ $i->service?->name }}</div>
                @if ($i->note)
                    <div class="catatan-menu" data-catatan-menu>» {{ $i->note }}</div>
                @endif
            @endforeach
            @if ($catatan)
                <div class="garis"></div>
                <div class="tebal">Catatan: {{ $catatan }}</div>
            @endif
        @else
            {{-- Struk tamu --}}
            <div class="tengah tebal besar">{{ mb_strtoupper(config('wisma.nama')) }}</div>
            <div class="tengah kecil">{{ implode(', ', array_slice(config('wisma.alamat', []), 0, 2)) }}</div>
            <div class="tengah kecil">{{ config('wisma.telepon') }}</div>
            <div class="garis"></div>
            <div class="tebal">{{ $o->order_code }}</div>
            <div>{{ $o->order_date->translatedFormat('j M Y · H.i') }} WITA</div>
            <div data-tempat>{{ $tempat }}</div>
            <div class="garis"></div>
            <table>
                @foreach ($o->items as $i)
                    <tr><td colspan="2">{{ $i->service?->name }}</td></tr>
                    <tr><td class="kecil">{{ (int) $i->quantity }} × {{ $rp($i->unit_price) }}</td><td class="kanan">{{ $rp($i->subtotal) }}</td></tr>
                @endforeach
            </table>
            <div class="garis"></div>
            <table>
                <tr class="tebal besar"><td>TOTAL</td><td class="kanan" data-total>{{ $rp(PM::total($o)) }}</td></tr>
            </table>
            <div class="garis"></div>
            @if ($o->payment_mode === 'charge_to_room')
                <div>Ditagihkan ke kamar {{ $kamar }}</div>
            @elseif ($bayar->isEmpty())
                <div>Belum dibayar</div>
            @else
                @foreach ($bayar as $p)
                    <table>
                        <tr><td>{{ $p->labelMetode() }}</td><td class="kanan">{{ $rp($p->amount) }}</td></tr>
                        @if (($kembali = DetailBayar::kembalian($p->note)) !== null)
                            <tr class="kecil"><td>Diterima</td><td class="kanan">{{ $rp((float) $p->amount + $kembali) }}</td></tr>
                            <tr><td>Kembali</td><td class="kanan" data-kembalian>{{ $rp($kembali) }}</td></tr>
                        @elseif ($detail = DetailBayar::ringkas($p))
                            <tr class="kecil"><td colspan="2">{{ $detail }}</td></tr>
                        @endif
                    </table>
                @endforeach
            @endif
            <div class="garis"></div>
            <div class="tengah">Terima kasih</div>
        @endif
    </div>
    <p class="alat"><button type="button" onclick="window.print()">{{ $dapur ? 'Cetak tiket dapur' : 'Cetak struk' }}</button></p>
</body>
</html>
