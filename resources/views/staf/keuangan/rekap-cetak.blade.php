@php
    use App\Models\Payment;
    use App\Services\Reservasi\FolioService;
    use App\Support\KontakWisma;

    // Rekap kas harian siap cetak, bergaya sama dengan nota (pdf/partials); di layar tampil sebagai lembar A4
    $rp = fn ($n) => FolioService::rp($n);
    $hari = $rekap['tanggal']->translatedFormat('D, j M Y');
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rekap Kas {{ $hari }} · {{ config('wisma.nama') }}</title>
    @include('pdf.partials.gaya')
    <style>
        * { box-sizing: border-box; }
        .ttd td { width: 50%; padding: 0 24px; text-align: center; font-size: 9px; }
        .ttd .ruang { height: 52px; border-bottom: 1px solid #3E2A1C; margin-bottom: 4px; }
        .alat { max-width: 210mm; margin: 0 auto; padding: 16px 0 0; text-align: right; }
        .alat button { height: 36px; padding: 0 16px; border: 0; border-radius: 4px; background: #4E3423; color: #FFFDF6; font: bold 13px Helvetica, Arial, sans-serif; cursor: pointer; }
        .gulir { overflow-x: auto; }
        @media screen {
            body { background: #EDE6D8; padding: 0 16px 24px; }
            .kertas { position: relative; max-width: 210mm; min-height: 297mm; margin: 12px auto 0; background: #FFFFFF; box-shadow: 0 1px 4px rgba(62, 42, 28, .18); }
            .kertas .halaman { padding-bottom: 24px; }
            .kaki { position: static; }
        }
        @media screen and (min-width: 900px) {
            .kertas, .alat { zoom: 1.25; }
        }
        @media screen { .bingkai { table-layout: fixed; } }
        /* HP: tabel lebar digeser di tempatnya, kartu ringkasan 2 × 2 */
        @media screen and (max-width: 640px) {
            body { padding: 0 8px 16px; }
            .kertas { min-height: 0; }
            .kartu-angka, .kartu-angka tbody, .kartu-angka tr { display: block; }
            .kartu-angka td.sela { display: none; }
            .kartu-angka td.k { display: inline-block; width: 49% !important; margin-bottom: 6px; vertical-align: top; }
            .kartu-angka .nilai { white-space: normal; }
            .gulir .rincian td { white-space: nowrap; }
            .bawah, .bawah > tbody, .bawah > tbody > tr { display: block; }
            .bawah > tbody > tr > td { display: block; width: auto !important; padding: 0 !important; }
            .bawah .ttd { margin-bottom: 16px; }
            .kertas .halaman { padding: 20px 16px; }
            .kaki { padding: 0 16px 16px; }
            .alat button { min-height: 44px; }
        }
        /* Bingkai cetak: tfoot kosong diulang peramban di setiap halaman sebagai ruang kaki yang tetap di bawah */
        .bingkai > tbody > tr, .bingkai > tfoot > tr { page-break-inside: auto; }
        .ruang-kaki { display: none; }
        @media print {
            @page { size: A4; margin: 12mm 0 6mm; }
            .alat { display: none; }
            .halaman { padding: 0 44px; }
            .ruang-kaki { display: block; height: 22mm; }
        }
    </style>
</head>
<body>
    <div class="alat"><button type="button" onclick="window.print()">Cetak</button></div>

    <div class="kertas">
        <table class="bingkai"><tbody><tr><td>
        <div class="halaman">
            @include('pdf.partials.kepala', [
                'logo' => asset('ds/logo/wismatrans-nota-gelap.png'),
                'alamat' => KontakWisma::alamat(),
                'telepon' => KontakWisma::telepon(),
                'jenis' => 'Rekap Kas',
                'nomor' => $hari,
                'tanggal' => 'Dicetak oleh '.$oleh->name,
            ])

            {{-- Ringkasan hari ini --}}
            <table class="kartu-angka utuh" style="margin-top: 16px;">
                <tr>
                    @foreach ([
                        ['Total masuk', $rp($rekap['masuk']), $rekap['jumlah'].' transaksi berhasil'],
                        ['Pengembalian dana', '-'.$rp($rekap['refund']), 'Dikembalikan ke tamu'],
                        ['Online / manual', $rp($rekap['kanal']['online']).' / '.$rp($rekap['kanal']['manual']), 'Midtrans / kasir'],
                        ['Total bersih', $rp($rekap['bersih']), 'Masuk dikurangi pengembalian'],
                    ] as $n => [$label, $nilai, $ket])
                        @if ($n > 0)<td class="sela"></td>@endif
                        <td class="k" style="width: 25%;">
                            <div class="label">{{ $label }}</div>
                            <div class="nilai">{{ $nilai }}</div>
                            <div class="redup" style="font-size: 7.5px;">{{ $ket }}</div>
                        </td>
                    @endforeach
                </tr>
            </table>

            {{-- Per metode --}}
            <div class="judul-bagian" style="margin-top: 20px;">Per metode pembayaran</div>
            <div class="gulir">
                <table class="rincian">
                    <thead><tr><th>Metode</th><th class="kanan">Masuk</th><th class="kanan">Dikembalikan</th><th class="kanan">Bersih</th></tr></thead>
                    <tbody>
                        {{-- Kelompok metode: lima metode di meja dan Midtrans online, hanya yang ada transaksinya --}}
                        @forelse (collect($rekap['kelompok'])->where('jumlah', '>', 0) as $m => $x)
                            <tr>
                                <td class="tebal gelap">{{ $x['label'] }}</td>
                                <td class="angka">{{ $rp($x['masuk']) }}</td>
                                <td class="angka">{{ $x['keluar'] > 0 ? '-'.$rp($x['keluar']) : '-' }}</td>
                                <td class="angka tebal gelap">{{ $rp($x['bersih']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="redup">Belum ada transaksi berhasil.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot><tr><td>Total</td><td class="angka">{{ $rp($rekap['masuk']) }}</td><td class="angka">-{{ $rp($rekap['refund']) }}</td><td class="angka">{{ $rp($rekap['bersih']) }}</td></tr></tfoot>
                </table>
            </div>

            {{-- Daftar pembayaran --}}
            <div class="judul-bagian" style="margin-top: 20px;">Daftar pembayaran</div>
            <div class="gulir">
                <table class="rincian">
                    <thead><tr><th>Jam</th><th>Kode</th><th>Nota</th><th>Pelanggan</th><th>Metode</th><th>Kanal</th><th>Penerima</th><th class="kanan">Jumlah</th></tr></thead>
                    <tbody>
                        @forelse ($transaksi as $p)
                            <tr>
                                <td class="redup" style="white-space: nowrap;">{{ $p->paid_at?->format('H.i') }}</td>
                                <td style="white-space: nowrap;">{{ $p->payment_code }}</td>
                                <td style="white-space: nowrap;">{{ $p->invoice?->invoice_number ?? '-' }}</td>
                                <td class="gelap">{{ $p->invoice?->customer?->full_name }}</td>
                                <td>{{ $p->labelMetode() }}@if ($detail = \App\Services\Keuangan\DetailBayar::ringkas($p))<br><span class="redup">{{ $detail }}</span>@endif</td>
                                <td>{{ $p->channel === 'online' ? 'Online' : 'Manual' }}</td>
                                <td>{{ $p->receivedBy?->name ?? ($p->channel === 'online' ? 'Midtrans' : '-') }}</td>
                                <td @class(['angka tebal', 'merah' => $p->transaction_type === 'refund', 'gelap' => $p->transaction_type !== 'refund'])>{{ $p->transaction_type === 'refund' ? '-' : '' }}{{ $rp($p->amount) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="redup">Belum ada pembayaran pada tanggal ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Total dan tanda tangan --}}
            <table class="utuh bawah" style="margin-top: 16px;">
                <tr>
                    <td style="width: 54%; padding-right: 24px; vertical-align: bottom;">
                        <table class="ttd">
                            <tr><td><div class="ruang"></div>Petugas</td><td><div class="ruang"></div>Manager</td></tr>
                        </table>
                    </td>
                    <td style="width: 46%;">
                        <table class="ringkas">
                            <tr><td class="redup" style="padding-top: 9px;">Total masuk</td><td class="angka" style="padding-top: 9px;">{{ $rp($rekap['masuk']) }}</td></tr>
                            <tr><td class="redup" style="padding-bottom: 9px;">Dikembalikan</td><td class="angka merah" style="padding-bottom: 9px;">-{{ $rp($rekap['refund']) }}</td></tr>
                            <tr class="akhir"><td style="background: #B5714A;">Total bersih</td><td class="angka" style="background: #B5714A;">{{ $rp($rekap['bersih']) }}</td></tr>
                        </table>
                    </td>
                </tr>
            </table>
        </div>
        </td></tr></tbody><tfoot><tr><td><div class="ruang-kaki"></div></td></tr></tfoot></table>

        @include('pdf.partials.kaki', [
            'sapaan' => 'Rekap kas '.config('wisma.nama'),
            'kontak' => KontakWisma::alamat().' · '.KontakWisma::telepon(),
            'sah' => 'Dicocokkan dengan kas fisik dan ditandatangani petugas serta Manager.',
        ])
    </div>
</body>
</html>
