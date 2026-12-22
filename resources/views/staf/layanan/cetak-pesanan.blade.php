@php
    use App\Models\ServiceOrder;
    use App\Services\Keuangan\DetailBayar;
    use App\Services\Layanan\PesananMakananService as PM;

    /*
     * Struk (58 mm, untuk tamu) atau tiket dapur (tanpa harga) satu pesanan makanan, untuk printer thermal.
     * $jenis: struk | dapur. Dialog cetak terbuka otomatis setelah huruf siap; tinggi kertas mengikuti isi (@page disisipkan
     * skrip di bawah, 58mm 297mm hanya cadangan).
     */
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $dapur = $jenis === 'dapur';
    $meja = $o->nomorMeja();
    $kamar = $o->reservationRoom?->room?->room_number;
    $saji = ServiceOrder::SERVING[$o->serving_type] ?? $o->serving_type;
    $pemesan = $o->customer?->full_name;
    $catatan = $o->catatanTanpaMeja();
    $jumlahItem = (int) $o->items->sum('quantity');
    $total = PM::total($o);
    $keKamar = $o->payment_mode === 'charge_to_room';

    // Struk: jenis penyajian dan lokasi, masing-masing satu baris
    $baris = match (true) {
        $o->serving_type === 'room_service' && $kamar => ['Antar ke kamar '.$kamar],
        $o->serving_type === 'dine_in' && $meja => ['Makan di tempat', 'Meja '.$meja],
        $o->serving_type === 'dine_in' && $kamar => ['Makan di tempat', 'Tamu kamar '.$kamar],
        default => [$saji.($kamar ? ' · Kamar '.$kamar : '')],
    };
    // Tiket dapur: tujuan penyajian sangat besar, baris tebal tambahan untuk tamu kamar yang makan di tempat
    [$tujuan, $tujuanTambah] = match (true) {
        $o->serving_type === 'room_service' => [$kamar ? 'ANTAR KAMAR '.$kamar : 'ANTAR KE KAMAR', null],
        $o->serving_type === 'dine_in' && $meja => ['MEJA '.$meja, null],
        $o->serving_type === 'dine_in' => ['MAKAN DI TEMPAT', $kamar ? 'Tamu kamar '.$kamar : null],
        default => [mb_strtoupper($saji), $kamar ? 'Tamu kamar '.$kamar : null],
    };
    // Kasir: penerima pembayaran pertama, atau pengguna yang mencetak
    $kasir = $bayar->first()?->receivedBy?->name ?? auth()->user()?->name;
    $status = match (true) {
        $keKamar => 'DITAGIHKAN KE KAMAR '.$kamar,
        (float) $bayar->sum('amount') >= $total && $bayar->isNotEmpty() => 'LUNAS',
        default => 'BELUM LUNAS',
    };
    $masuk = PM::mulaiAntre($o);
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $dapur ? 'Tiket dapur' : 'Struk' }} {{ $o->order_code }}</title>
    <style>
        /* Cadangan; ukuran sebenarnya (58 mm × tinggi isi) disisipkan skrip sebelum mencetak */
        @page { size: 58mm 297mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #EDE6D8; font: 11px/1.35 ui-monospace, 'Courier New', Courier, monospace; color: #000; }
        .kertas { width: 58mm; margin: 12px auto; padding: 3mm 3mm 5mm; background: #FFF; overflow-wrap: anywhere; }
        .tengah { text-align: center; }
        .tebal { font-weight: bold; }
        .besar { font-size: 15px; }
        .sangat-besar { font-size: 20px; line-height: 1.2; }
        .garis { border-top: 1px dashed #000; margin: 2mm 0; width: 100%; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 0; vertical-align: top; }
        .kanan { text-align: right; white-space: nowrap; padding-left: 2mm; }
        .kecil { font-size: 10px; }
        .status { margin: 2mm 0; padding: 1.5mm 1mm; border: 2px solid #000; text-align: center; font-weight: bold; }
        .menu-dapur { display: flex; gap: 1.5mm; font-weight: bold; font-size: 15px; }
        .menu-dapur .jumlah { flex: none; white-space: nowrap; }
        .menu-dapur .nama { flex: 1; min-width: 0; }
        .catatan-menu { font-weight: bold; padding-left: 3mm; }
        .alat { text-align: center; font: 13px Helvetica, Arial, sans-serif; }
        .alat button { height: 40px; padding: 0 18px; border: 0; border-radius: 4px; background: #4E3423; color: #FFFDF6; font-weight: bold; cursor: pointer; }
        @media print { body { background: none; } .kertas { margin: 0; } .alat { display: none; } }
    </style>
</head>
<body>
    <div class="kertas" data-cetak="{{ $jenis }}">
        @if ($dapur)
            {{-- Tiket dapur: tanpa harga --}}
            <div class="tengah tebal besar">TIKET DAPUR</div>
            <div class="tengah tebal">{{ $o->order_code }}</div>
            <div class="garis"></div>
            <div>Masuk dapur <b>{{ $masuk->format('H.i') }} · {{ $masuk->translatedFormat('j M Y') }}</b></div>
            <div class="tengah tebal sangat-besar" style="margin-top: 2mm;" data-tempat>{{ $tujuan }}</div>
            @if ($tujuanTambah)
                <div class="tengah tebal">{{ $tujuanTambah }}</div>
            @endif
            @if ($pemesan)
                <div class="tengah kecil">Pemesan: {{ $pemesan }}</div>
            @endif
            <div class="garis"></div>
            @foreach ($o->items as $i)
                {{-- Nama menu yang turun baris tetap sejajar dengan awal nama, bukan dengan angka --}}
                <div class="menu-dapur"><span class="jumlah">{{ (int) $i->quantity }} ×</span><span class="nama">{{ $i->service?->name }}</span></div>
                @if ($i->note)
                    <div class="catatan-menu" data-catatan-menu>» {{ $i->note }}</div>
                @endif
            @endforeach
            @if ($catatan)
                <div class="garis"></div>
                <div class="tebal">Catatan: {{ $catatan }}</div>
            @endif
            <div class="garis"></div>
            <div class="tebal">Total: {{ $jumlahItem }} item</div>
            <div class="kecil">Dicetak {{ now()->format('H.i') }}</div>
        @else
            {{-- Struk tamu --}}
            <div class="tengah tebal besar">{{ mb_strtoupper(config('wisma.nama')) }}</div>
            <div class="tengah kecil">{{ implode(', ', array_slice(config('wisma.alamat', []), 0, 2)) }}</div>
            <div class="tengah kecil">{{ config('wisma.telepon') }}</div>
            <div class="garis"></div>
            <div class="tebal">{{ $o->order_code }}</div>
            <div>{{ $o->order_date->translatedFormat('j M Y · H.i') }} WITA</div>
            @foreach ($baris as $b)
                <div data-tempat>{{ $b }}</div>
            @endforeach
            @if ($pemesan)
                <div class="kecil">Pemesan: {{ $pemesan }}</div>
            @endif
            @if ($kasir)
                <div class="kecil" style="white-space: pre-wrap;">Kasir  : {{ $kasir }}</div>
            @endif
            <div class="garis"></div>
            <table>
                @foreach ($o->items as $i)
                    <tr><td colspan="2">{{ $i->service?->name }}</td></tr>
                    <tr><td class="kecil">{{ (int) $i->quantity }} × {{ $rp($i->unit_price) }}</td><td class="kanan">{{ $rp($i->subtotal) }}</td></tr>
                @endforeach
            </table>
            <div class="kecil" style="margin-top: 1mm;" data-jumlah-item>{{ $jumlahItem }} item</div>
            <div class="garis"></div>
            <table>
                <tr class="tebal besar"><td>TOTAL</td><td class="kanan" data-total>{{ $rp($total) }}</td></tr>
            </table>
            <div class="garis"></div>
            @unless ($keKamar)
                @foreach ($bayar as $p)
                    <table style="margin-bottom: 1mm;">
                        <tr class="tebal"><td>Dibayar</td><td class="kanan">{{ $rp($p->amount) }}</td></tr>
                        <tr class="kecil"><td colspan="2">{{ $p->labelMetode() }}{{ $p->paid_at ? ' · '.$p->paid_at->format('H.i') : '' }}</td></tr>
                        @if ($p->payment_code)
                            <tr class="kecil"><td colspan="2">{{ $p->payment_code }}</td></tr>
                        @endif
                        @if (($kembali = DetailBayar::kembalian($p->note)) !== null)
                            <tr class="kecil"><td>Diterima</td><td class="kanan">{{ $rp((float) $p->amount + $kembali) }}</td></tr>
                            <tr><td>Kembali</td><td class="kanan" data-kembalian>{{ $rp($kembali) }}</td></tr>
                        @elseif ($detail = DetailBayar::ringkas($p))
                            <tr class="kecil"><td colspan="2">{{ $detail }}</td></tr>
                        @endif
                    </table>
                @endforeach
            @endunless
            <div class="status" data-status-bayar>{{ $status }}</div>
            <div class="garis"></div>
            <div class="tengah">Terima kasih</div>
            <div class="tengah kecil">Dicetak {{ now()->translatedFormat('j M Y H.i') }} WITA</div>
        @endif
    </div>
    <p class="alat"><button type="button" onclick="cetak()">{{ $dapur ? 'Cetak tiket dapur' : 'Cetak struk' }}</button></p>
    <script>
        // Tinggi kertas mengikuti isi: @page 58 mm × (tinggi .kertas + 5 mm), supaya Chrome tidak menawarkan Layout/A4
        function cetak() {
            const k = document.querySelector('.kertas');
            const mm = Math.ceil(k.getBoundingClientRect().height * 25.4 / 96) + 5;
            let gaya = document.getElementById('ukuran-kertas');
            if (!gaya) {
                gaya = document.createElement('style');
                gaya.id = 'ukuran-kertas';
                document.head.appendChild(gaya);
            }
            gaya.textContent = '@page { size: 58mm ' + mm + 'mm; margin: 0; }';
            window.print();
        }
        (document.fonts ? document.fonts.ready : Promise.resolve()).then(cetak, cetak);
    </script>
</body>
</html>
