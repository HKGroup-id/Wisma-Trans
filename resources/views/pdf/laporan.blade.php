@php
    use App\Services\Laporan\Format;
    use App\Support\KontakWisma;

    /*
     * PDF laporan Manager (A4 landscape), bergaya sama dengan nota: kepala (jenis = nama laporan, nomor = periode),
     * kartu angka ringkasan dalam satu baris, grafik batang dan tabel bergaya rincian nota, lalu catatan. Kartu, baris
     * tabel dan grafik, serta grafik pendek tidak dipotong antarhalaman.
     */
    $jumlahKartu = max(1, count($d['ringkasan']));
    $ukuranNilai = $jumlahKartu > 8 ? 11 : ($jumlahKartu > 6 ? 12 : 13);
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $d['judul'] }} {{ $p->label() }}</title>
@include('pdf.partials.gaya', ['bersambung' => true])
<style>
    .kartu-angka { table-layout: fixed; }
    .kartu-angka .label { letter-spacing: 1px; }
    .kartu-angka .nilai { font-size: {{ $ukuranNilai }}px; }
    .kartu-angka .ket { margin-top: 2px; font-size: 7px; line-height: 1.35; }
    /* Tanda ▲▼ tidak ada di Helvetica bawaan dompdf */
    .perubahan { font-family: 'DejaVu Sans', sans-serif; font-size: 6.5px; }
    .naik { color: #3F7D4A; } .turun { color: #B23B33; }
    /* Grafik batang mendatar dengan tabel (dompdf tidak mendukung flexbox/grid) */
    .grafik td { padding: 1.5px 0; }
    .grafik .lbl { width: 80px; padding-right: 6px; text-align: right; color: #8C7B67; font-size: 7.5px; }
    .grafik .nil { width: 90px; padding-left: 6px; font-size: 7.5px; }
    .batang { height: 9px; }
    .legenda { margin-bottom: 4px; font-size: 7.5px; color: #5B4A3C; }
</style>
</head>
<body>
    @include('pdf.partials.kaki', [
        'sapaan' => config('wisma.nama').' · '.$d['judul'],
        'kontak' => KontakWisma::alamat().' · '.KontakWisma::telepon(),
        'sah' => 'Laporan dibuat otomatis oleh sistem dari data transaksi.',
    ])

    <div class="halaman">
        @include('pdf.partials.kepala', [
            'alamat' => KontakWisma::alamat(),
            'telepon' => KontakWisma::telepon(),
            'jenis' => $d['judul'],
            'nomor' => $p->label(),
            'tanggal' => 'Dibanding '.$p->sebelumnya()->label(),
        ])

        {{-- Kartu angka ringkasan dalam satu baris --}}
        <table class="kartu-angka utuh" style="margin-top: 16px;">
            <tr>
                @foreach ($d['ringkasan'] as $n => $k)
                    @php $u = Format::perubahan($k['nilai'], $k['sebelum']); $teks = Format::teksPerubahan($k['nilai'], $k['sebelum']); @endphp
                    @if ($n > 0)<td class="sela"></td>@endif
                    <td class="k" style="width: {{ round((100 - ($jumlahKartu - 1) * 0.8) / $jumlahKartu, 2) }}%;">
                        <div class="label">{{ $k['label'] }}</div>
                        <div class="nilai">{{ Format::tampil($k['nilai'], $k['format']) }}</div>
                        <div class="ket">
                            @if ($teks)<span class="perubahan tebal {{ $u['arah'] === 'naik' ? 'naik' : ($u['arah'] === 'turun' ? 'turun' : 'redup') }}">{{ $teks }}</span>@endif
                            @if ($k['ket'])<span class="redup"> {{ $k['ket'] }}</span>@endif
                        </div>
                    </td>
                @endforeach
            </tr>
        </table>

        @foreach ($d['grafik'] as $g)
            @php
                $totalPer = collect($g['label'])->keys()->map(fn ($i) => collect($g['seri'])->sum(fn ($s) => max(0, (float) ($s['nilai'][$i] ?? 0))));
                $maks = max((float) ($g['maks'] ?? 0), (float) $totalPer->max(), 1);
            @endphp
            {{-- Grafik pendek dijaga utuh; grafik panjang boleh bersambung per baris --}}
            <div @class(['utuh' => count($g['label']) <= 16]) style="margin-top: 18px;">
                <div class="judul-bagian">{{ $g['judul'] }}</div>
                @if (count($g['seri']) > 1)
                    <div class="legenda">
                        @foreach ($g['seri'] as $s)<span style="display: inline-block; width: 8px; height: 8px; background: {{ $s['warna'] }};"></span> {{ $s['nama'] }} &nbsp; @endforeach
                    </div>
                @endif
                <table class="grafik">
                    @foreach ($g['label'] as $i => $label)
                        <tr>
                            <td class="lbl">{{ $label }}</td>
                            <td>
                                <table><tr>
                                    @foreach ($g['seri'] as $s)
                                        @php $lebar = round(max(0, (float) ($s['nilai'][$i] ?? 0)) / $maks * 100, 2); @endphp
                                        @if ($lebar > 0)<td class="batang" style="width: {{ $lebar }}%; background: {{ $s['warna'] }};"></td>@endif
                                    @endforeach
                                    @if ($totalPer[$i] < $maks)<td class="batang" style="width: {{ round(100 - $totalPer[$i] / $maks * 100, 2) }}%; background: #F6F0E4;"></td>@endif
                                </tr></table>
                            </td>
                            <td class="nil angka" style="text-align: left;">{{ Format::tampil($totalPer[$i], $g['format']) }}</td>
                        </tr>
                    @endforeach
                </table>
                @if ($g['keterangan'] ?? null)<div class="redup" style="margin-top: 3px; font-size: 7.5px;">{{ $g['keterangan'] }}</div>@endif
            </div>
        @endforeach

        @foreach ($d['tabel'] as $t)
            <div class="judul-bagian" style="margin-top: 18px;">{{ $t['judul'] }}</div>
            <table class="rincian">
                <thead><tr>@foreach ($t['kolom'] as [$label, $format])<th @if ($format !== 'teks') class="kanan" @endif>{{ $label }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($t['baris'] as $baris)
                        <tr>@foreach (array_values($baris) as $i => $v)<td @if (($t['kolom'][$i][1] ?? 'teks') !== 'teks') class="angka" @endif>{{ Format::tampil($v, $t['kolom'][$i][1] ?? 'teks') }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($t['kolom']) }}" class="redup">Belum ada data pada periode ini.</td></tr>
                    @endforelse
                </tbody>
                @isset($t['total'])
                    <tfoot><tr>@foreach (array_values($t['total']) as $i => $v)<td @if (($t['kolom'][$i][1] ?? 'teks') !== 'teks') class="angka" @endif>{{ Format::tampil($v, $t['kolom'][$i][1] ?? 'teks') }}</td>@endforeach</tr></tfoot>
                @endisset
            </table>
            @if (! empty($t['catatan']))
                <div class="catatan" style="margin-top: 4px;">{{ $t['catatan'] }}</div>
            @endif
        @endforeach

        @if ($d['catatan'])
            <div class="catatan utuh" style="margin-top: 16px;">
                @foreach ($d['catatan'] as $c)
                    <div @if (! $loop->first) style="margin-top: 3px;" @endif>{{ $c }}</div>
                @endforeach
            </div>
        @endif
    </div>
</body>
</html>
