@php
    use App\Support\KontakWisma;

    /*
     * Tagihan bulanan instansi (App\Services\Keuangan\TagihanBulananService::pdf), bergaya sama dengan nota: kepala,
     * kaki, dan gaya dari pdf/partials. Data: $s (BillingStatement dengan institution.primaryContact dan invoices) dan
     * $rekening (atau null bila belum diatur).
     */
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $tgl = fn ($d) => $d?->translatedFormat('D, j M Y');
    $i = $s->institution;
    $kontak = $i->primaryContact;
    $sisa = max(0, (float) $s->total_amount - (float) $s->paid_amount);
    $lunas = $s->status === 'paid';
    $lewat = ! $lunas && $sisa > 0 && $s->due_date && $s->due_date->lt(today());
    [$cap, $warnaCap, $latarCap] = match (true) {
        $s->status === 'cancelled' => ['Dibatalkan', '#B23B33', '#F8E5E3'],
        $lunas => ['Lunas', '#3F7D4A', '#E3F0E4'],
        $lewat => ['Lewat jatuh tempo', '#B23B33', '#F8E5E3'],
        (float) $s->paid_amount > 0 => ['Dibayar sebagian', '#8A5A0B', '#F7EBD3'],
        default => [$s->label(), '#9A4A1F', '#F7E6D8'],
    };
    // Per nota: rujukan (reservasi dan kamar, atau aula) dan periode
    $rujukan = function ($n) {
        if ($n->invoice_type === 'stay') {
            $kamar = $n->reservation?->rooms->pluck('room.room_number')->filter()->unique()->sort()->implode(', ');

            return ['Menginap '.($n->reservation?->reservation_code ?? ''), $kamar ? 'Kamar '.$kamar : null];
        }
        if ($n->invoice_type === 'hall') {
            return ['Sewa '.($n->hallBooking?->hall?->name ?? 'aula'), $n->hallBooking?->booking_code];
        }

        return [$n->note ?: 'Layanan', null];
    };
    $periode = function ($n) {
        if ($n->period_start && $n->period_end) {
            return $n->period_start->translatedFormat('j M').' – '.$n->period_end->translatedFormat('j M Y');
        }
        if ($n->invoice_type === 'hall' && $n->hallBooking) {
            return $n->hallBooking->start_at->translatedFormat('j M Y');
        }

        return $n->issue_date?->translatedFormat('j M Y');
    };
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Tagihan Bulanan {{ $s->statement_number }}</title>
@include('pdf.partials.gaya', ['bersambung' => true])
</head>
<body>
    @if ($lunas)
        <div class="tanda-air">Lunas</div>
    @endif

    @include('pdf.partials.kaki', [
        'sapaan' => 'Terima kasih atas kepercayaan '.$i->name.' kepada '.config('wisma.nama').'.',
        'kontak' => 'Pertanyaan tentang tagihan ini: '.KontakWisma::telepon(),
        'sah' => 'Tagihan dibuat otomatis oleh sistem dan sah tanpa tanda tangan.',
    ])

    <div class="halaman">
        @include('pdf.partials.kepala', [
            'alamat' => KontakWisma::alamat(),
            'telepon' => KontakWisma::telepon(),
            'jenis' => 'Tagihan Bulanan',
            'nomor' => $s->statement_number,
            'tanggal' => 'Terbit '.$tgl($s->issue_date ?? today()),
        ])

        {{-- Info atas: ditagihkan kepada, tagihan, total tagihan --}}
        <table class="info">
            <tr>
                <td class="pertama" style="width: 36%;">
                    <div class="label">Ditagihkan kepada</div>
                    <div class="nama">{{ $i->name }}</div>
                    @if ($i->address)<div class="gelap">{{ $i->address }}</div>@endif
                    @if ($kontak)
                        <div class="redup" style="margin-top: 2px;">u.p. {{ $kontak->full_name }}</div>
                        @if ($kontak->phone)<div class="redup">{{ $kontak->phone }}</div>@endif
                        @if ($kontak->email)<div class="redup">{{ $kontak->email }}</div>@endif
                    @endif
                </td>
                <td style="width: 34%;">
                    <div class="label">Tagihan</div>
                    <div><span class="tebal gelap" style="font-size: 10.5px;">{{ $s->statement_number }}</span>&nbsp; <span class="lencana">{{ $cap }}</span></div>
                    <table class="pasangan">
                        <tr><td class="l">Periode</td><td>{{ $s->rentang() }}</td></tr>
                        <tr><td class="l">Jumlah nota</td><td>{{ $s->invoices->count() }} nota</td></tr>
                        <tr><td class="l">Jatuh tempo</td><td @class(['tebal', 'merah' => $lewat])>{{ $tgl($s->due_date) }}</td></tr>
                    </table>
                </td>
                <td class="terakhir" style="width: 30%;">
                    <div class="sisa-kotak">
                        <div class="label">Total tagihan</div>
                        @if ($lunas)
                            <div class="sisa-angka hijau">Lunas</div>
                            <div class="redup" style="margin-top: 3px;">Total {{ $rp($s->total_amount) }} sudah dibayar.</div>
                        @else
                            <div class="sisa-angka">{{ $rp($sisa) }}</div>
                            <div class="redup" style="margin-top: 3px;">Dibayar paling lambat {{ $tgl($s->due_date) }}</div>
                        @endif
                    </div>
                </td>
            </tr>
        </table>

        {{-- Nota yang digabung --}}
        <div class="judul-bagian" style="margin-top: 20px;">Rincian nota</div>
        <table class="rincian">
            <thead>
                <tr>
                    <th style="width: 6%;">No</th>
                    <th style="width: 22%;">Nomor nota</th>
                    <th style="width: 34%;">Reservasi / aula</th>
                    <th style="width: 20%;">Periode</th>
                    <th class="kanan" style="width: 18%;">Jumlah</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($s->invoices as $k => $n)
                    @php [$judul, $sub] = $rujukan($n); @endphp
                    <tr>
                        <td class="redup">{{ str_pad($k + 1, 2, '0', STR_PAD_LEFT) }}</td>
                        <td class="tebal gelap">{{ $n->invoice_number }}</td>
                        <td>
                            <div class="gelap">{{ $judul }}</div>
                            <div class="sub">{{ collect([$sub, $n->customer?->full_name])->filter()->implode(' · ') }}</div>
                        </td>
                        <td>{{ $periode($n) }}</td>
                        <td class="angka tebal gelap">{{ $rp($n->total_amount) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        {{-- Bawah: pembayaran, ringkasan --}}
        <table class="utuh" style="margin-top: 16px;">
            <tr>
                <td style="width: 54%; padding-right: 24px;">
                    <div class="judul-bagian">Pembayaran</div>
                    <div class="catatan">
                        @if ($rekening)
                            Transfer ke <span class="tebal gelap">{{ $rekening['bank'] }} {{ $rekening['nomor'] }}</span> a.n. {{ $rekening['nama'] }}.<br>
                        @else
                            Rekening belum diatur; hubungi resepsionis {{ config('wisma.nama') }} di {{ KontakWisma::telepon() }}.<br>
                        @endif
                        Cantumkan nomor <span class="tebal gelap">{{ $s->statement_number }}</span> pada berita transfer
                        @unless ($lunas)dan bayar paling lambat {{ $tgl($s->due_date) }}@endunless.
                        Kirim bukti transfer ke WhatsApp resepsionis {{ KontakWisma::telepon() }}.
                    </div>
                </td>
                <td style="width: 46%;">
                    <table class="ringkas">
                        <tr class="total"><td style="border-top: 0;">Total {{ $s->invoices->count() }} nota</td><td class="angka" style="border-top: 0;">{{ $rp($s->total_amount) }}</td></tr>
                        <tr><td class="redup" style="padding-bottom: 9px;">Sudah dibayar</td><td class="angka hijau" style="padding-bottom: 9px;">{{ (float) $s->paid_amount > 0 ? '-' : '' }}{{ $rp($s->paid_amount) }}</td></tr>
                        @if ($lunas)
                            <tr class="akhir"><td style="background: #3F7D4A;">Lunas</td><td class="angka" style="background: #3F7D4A;">{{ $rp(0) }}</td></tr>
                        @else
                            <tr class="akhir"><td style="background: #B5714A;">Sisa yang harus dibayar</td><td class="angka" style="background: #B5714A;">{{ $rp($sisa) }}</td></tr>
                        @endif
                    </table>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
