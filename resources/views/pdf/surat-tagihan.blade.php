@php
    use App\Support\KontakWisma;

    /*
     * Surat tagihan resmi untuk instansi (App\Http\Controllers\Staf\Keuangan\DokumenTagihanController::surat), bergaya
     * sama dengan nota. Data: $t (Invoice atau BillingStatement), $nomor, $sisa, $rekening, $penerima, dan
     * $penandatangan (nama Manager atau null).
     */
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $tgl = fn ($d) => $d?->translatedFormat('D, j M Y');
    $i = $t->institution;
    $lewat = $t->due_date && $t->due_date->lt(today());
    $bulanan = $t instanceof \App\Models\BillingStatement;
    $nomorSurat = 'ST/'.str_replace(['INV/', 'BS/'], '', $nomor);
    $uraian = $bulanan ? 'Tagihan bulanan periode '.$t->rentang() : match ($t->invoice_type) {
        'stay' => 'Nota menginap'.($t->period_start && $t->period_end ? ' '.$t->period_start->translatedFormat('j M').' – '.$t->period_end->translatedFormat('j M Y') : ''),
        'hall' => 'Nota sewa aula',
        default => 'Nota layanan',
    };
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Surat Tagihan {{ $nomor }}</title>
@include('pdf.partials.gaya')
<style>
    .surat { font-size: 10px; line-height: 1.65; color: #3A2C21; }
    .surat p { margin: 0 0 9px; }
    .rujukan td { padding: 1px 0; font-size: 9.5px; }
    .rujukan td.l { width: 70px; color: #8C7B67; }
    .ttd { text-align: center; font-size: 10px; }
    .ttd-ruang { height: 58px; }
    .ttd-nama { border-top: 1px solid #3E2A1C; padding-top: 4px; font-weight: bold; color: #3E2A1C; }
</style>
</head>
<body>
    @include('pdf.partials.kaki', [
        'sapaan' => config('wisma.nama').' · '.KontakWisma::alamat(),
        'kontak' => 'Konfirmasi pembayaran: '.KontakWisma::telepon(),
        'sah' => 'Surat ini sah dengan tanda tangan Manager '.config('wisma.nama').'.',
    ])

    <div class="halaman">
        @include('pdf.partials.kepala', [
            'alamat' => KontakWisma::alamat(),
            'telepon' => KontakWisma::telepon(),
            'jenis' => 'Surat Tagihan',
            'nomor' => $nomorSurat,
            'tanggal' => 'Malili, '.$tgl(today()),
        ])

        {{-- Rujukan surat dan tujuan --}}
        <table class="info">
            <tr>
                <td class="pertama" style="width: 50%;">
                    <table class="rujukan">
                        <tr><td class="l">Nomor</td><td class="tebal gelap">{{ $nomorSurat }}</td></tr>
                        <tr><td class="l">Tanggal</td><td>{{ $tgl(today()) }}</td></tr>
                        <tr><td class="l">Lampiran</td><td>{{ $bulanan ? 'Tagihan bulanan '.$nomor : 'Nota '.$nomor }}</td></tr>
                        <tr><td class="l">Perihal</td><td class="tebal gelap">{{ $lewat ? 'Tagihan yang telah jatuh tempo' : 'Pemberitahuan tagihan' }}</td></tr>
                    </table>
                </td>
                <td class="terakhir" style="width: 50%;">
                    <div class="label">Kepada Yth.</div>
                    <div class="nama">Pimpinan {{ $i->name }}</div>
                    @if ($penerima['nama'] !== $i->name)<div class="gelap">u.p. {{ $penerima['nama'] }}</div>@endif
                    <div class="redup">{{ $i->address ?: 'di tempat' }}</div>
                </td>
            </tr>
        </table>

        {{-- Isi surat --}}
        <div class="surat" style="margin-top: 20px;">
            <p>Dengan hormat,</p>
            <p>
                Bersama surat ini kami sampaikan bahwa {{ $bulanan ? 'tagihan bulanan' : 'tagihan' }} {{ config('wisma.nama') }} nomor
                <span class="tebal gelap">{{ $nomor }}</span> {{ $bulanan ? 'periode '.$t->rentang().' ' : '' }}atas nama {{ $i->name }}
                {{ $lewat ? 'telah melewati jatuh tempo pada '.$tgl($t->due_date) : 'akan jatuh tempo pada '.($tgl($t->due_date) ?? '-') }}
                dan masih menyisakan pembayaran dengan rincian sebagai berikut:
            </p>
        </div>

        <table class="rincian" style="margin-top: 4px;">
            <thead>
                <tr>
                    <th style="width: 22%;">Nomor tagihan</th>
                    <th style="width: 30%;">Uraian</th>
                    <th style="width: 16%;">Jatuh tempo</th>
                    <th class="kanan" style="width: 16%;">Total</th>
                    <th class="kanan" style="width: 16%;">Sisa</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="tebal gelap">{{ $nomor }}</td>
                    <td>{{ $uraian }}@if ($bulanan)<div class="sub">{{ $t->invoices()->count() }} nota digabung</div>@endif</td>
                    <td @class(['merah tebal' => $lewat])>{{ $tgl($t->due_date) ?? '-' }}</td>
                    <td class="angka">{{ $rp($t->total_amount) }}</td>
                    <td class="angka tebal gelap">{{ $rp($sisa) }}</td>
                </tr>
            </tbody>
        </table>

        <table class="utuh" style="margin-top: 14px;">
            <tr>
                <td style="width: 54%; padding-right: 24px;">
                    <div class="judul-bagian">Rekening tujuan</div>
                    <div class="catatan">
                        @if ($rekening)
                            <span class="tebal gelap">{{ $rekening['bank'] }} {{ $rekening['nomor'] }}</span><br>a.n. {{ $rekening['nama'] }}<br>
                        @else
                            Rekening belum diatur; hubungi resepsionis {{ config('wisma.nama') }} di {{ KontakWisma::telepon() }}.<br>
                        @endif
                        Cantumkan nomor {{ $nomor }} pada berita transfer.
                    </div>
                </td>
                <td style="width: 46%;">
                    <table class="ringkas">
                        <tr><td class="redup" style="padding-top: 9px;">Total tagihan</td><td class="angka" style="padding-top: 9px;">{{ $rp($t->total_amount) }}</td></tr>
                        <tr><td class="redup" style="padding-bottom: 9px;">Sudah dibayar</td><td class="angka hijau" style="padding-bottom: 9px;">{{ (float) $t->paid_amount > 0 ? '-' : '' }}{{ $rp($t->paid_amount) }}</td></tr>
                        <tr class="akhir"><td style="background: #B5714A;">Sisa yang harus dibayar</td><td class="angka" style="background: #B5714A;">{{ $rp($sisa) }}</td></tr>
                    </table>
                </td>
            </tr>
        </table>

        <div class="surat" style="margin-top: 16px;">
            <p>
                Kami mohon pembayaran dapat dilakukan {{ $lewat ? 'secepatnya' : 'sebelum tanggal jatuh tempo' }} dengan mencantumkan nomor tagihan
                pada berita transfer. Apabila pembayaran telah dilakukan, mohon abaikan surat ini dan kirimkan bukti pembayaran kepada kami.
            </p>
            <p>Atas perhatian dan kerja samanya kami ucapkan terima kasih.</p>
        </div>

        {{-- Tanda tangan Manager --}}
        <table class="utuh" style="margin-top: 14px;">
            <tr>
                <td style="width: 60%;"></td>
                <td>
                    <div class="ttd">
                        Hormat kami,
                        <div class="ttd-ruang"></div>
                        <div class="ttd-nama">{{ $penandatangan ?? '..................................................' }}</div>
                        <div class="redup">Manager {{ config('wisma.nama') }}</div>
                    </div>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
