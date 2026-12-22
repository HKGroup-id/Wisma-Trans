@php
    use App\Models\Payment;
    use App\Models\Setting;
    use App\Services\Keuangan\DetailBayar;
    use App\Services\Keuangan\RincianNota;
    use App\Services\Keuangan\TagihanBulananService;
    use App\Services\Reservasi\ReservasiService;
    use App\Services\Reservasi\RincianPembatalan;

    /*
     * Nota PDF untuk semua jenis nota (menginap, layanan, sewa aula). Tata letak memakai <table> karena dompdf tidak
     * mendukung flex/grid. Kelompok dan teks baris rincian dari App\Services\Keuangan\RincianNota.
     */
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $r = $nota->reservation;
    $masuk = $r?->masuk();
    $keluar = $r?->keluar();
    $dibayar = (float) $nota->paid_amount;
    $sisa = max(0, (float) $nota->total_amount - $dibayar);
    $batal = $nota->status === 'cancelled';
    $lunas = ! $batal && $sisa <= 0 && $dibayar > 0;
    $jatuhTempo = ! $batal && ! $lunas && $nota->due_date;
    [$cap, $warnaCap, $latarCap] = match (true) {
        $batal => ['Dibatalkan', '#B23B33', '#F8E5E3'],
        $lunas => ['Lunas', '#3F7D4A', '#E3F0E4'],
        (bool) $jatuhTempo => ['Jatuh tempo '.$nota->due_date->translatedFormat('j M Y'), '#9A4A1F', '#F7E6D8'],
        $dibayar > 0 && $r?->dp_amount_required && $dibayar >= (float) $r->dp_amount_required => ['Uang muka diterima', '#8A5A0B', '#F7EBD3'],
        $dibayar > 0 => ['Dibayar sebagian', '#8A5A0B', '#F7EBD3'],
        default => ['Belum dibayar', '#B23B33', '#F8E5E3'],
    };
    $judulJenis = ['stay' => 'Nota Menginap', 'service' => 'Nota Layanan', 'hall' => 'Nota Sewa Aula'][$nota->invoice_type] ?? 'Nota';
    $terimaKasih = ['stay' => 'telah menginap di', 'service' => 'telah memesan di', 'hall' => 'telah menyewa aula'][$nota->invoice_type] ?? 'telah memilih';
    $jenisBayar = ['down_payment' => 'Uang muka', 'settlement' => 'Pelunasan', 'service' => 'Layanan', 'hall' => 'Sewa aula', 'other' => 'Pembayaran'];
    $aula = $nota->invoice_type === 'hall' ? $nota->hallBooking : null;
    $pesanan = $nota->invoice_type === 'service' ? $nota->serviceOrders->first() : null;
    $kamar = $r?->kamarBerlaku() ?? collect();
    $nomorKamar = $kamar->pluck('room.room_number')->filter()->unique()->implode(', ');
    $tanggalNota = $nota->issue_date ?? $nota->created_at;
    $jam = fn (string $kunci, string $bawaan) => str_replace(':', '.', mb_substr((string) Setting::get($kunci, $bawaan), 0, 5));

    // Ditagihkan kepada: nota instansi ke instansi "u.p." narahubung
    $instansi = $nota->institution ?? $r?->institution;
    $penerima = $instansi ? TagihanBulananService::penerima($instansi) : null;

    // Cara pelunasan (kotak sisa tagihan dan catatan bawah)
    $rekening = TagihanBulananService::rekening();
    $caraLunas = match (true) {
        $batal || $lunas || $sisa <= 0 => null,
        // Nota kredit instansi: keterangan penagihan dan jatuh tempo, bukan ajakan membayar di resepsionis
        $nota->payment_term === 'credit' && ! $nota->due_date && ($nota->billing_statement_id || $instansi?->default_billing_scheme === 'monthly_fixed_date')
            => 'Ditagihkan ke instansi melalui tagihan bulanan.',
        $nota->payment_term === 'credit' || $instansi !== null => 'Ditagihkan ke instansi'.($nota->due_date ? ', dibayar paling lambat '.$nota->due_date->translatedFormat('j F Y') : '').'.',
        $nota->invoice_type === 'stay' => 'Dilunasi di resepsionis saat check-out, tunai atau non-tunai.',
        default => 'Dibayar di resepsionis, tunai atau non-tunai.',
    };
    $catatanLunas = match (true) {
        $caraLunas === null => null,
        $nota->payment_term === 'credit' || $instansi !== null => $caraLunas.($rekening ? ' Transfer ke '.$rekening['bank'].' '.$rekening['nomor'].' a.n. '.$rekening['nama'].', cantumkan nomor nota '.$nota->invoice_number.'.' : ''),
        $nota->invoice_type === 'stay' && $r && $r->status !== 'checked_out' => 'Sisa pembayaran dilunasi di resepsionis saat menginap, tunai atau non-tunai. Check-in mulai pukul '.$jam('check_in_time', '14:00').' WITA, check-out paling lambat pukul '.$jam('check_out_time', '12:00').' WITA.',
        // Aula: jadwal bayar (uang muka lalu pelunasan, atau lunas) atau batal otomatis (AulaService::jadwalBayar)
        $aula && $aula->status === 'confirmed' && $nota->status !== 'paid' => \App\Services\Layanan\AulaService::teksJadwalBayar($aula),
        $aula && $nota->due_date => 'Sewa aula dilunasi paling lambat '.$nota->due_date->translatedFormat('j F Y').'.',
        default => null,
    };
    // Catatan bawah hanya bila lebih lengkap dari keterangan di kotak sisa tagihan
    $catatanLunas = $catatanLunas !== $caraLunas ? $catatanLunas : null;
    $kelompok = RincianNota::kelompok($nota);
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>{{ $judulJenis }} {{ $nota->invoice_number }}</title>
@include('pdf.partials.gaya')
</head>
<body>
    @if ($batal || $lunas)
        <div class="tanda-air">{{ $cap }}</div>
    @endif

    {{-- Kaki tetap di bawah setiap halaman --}}
    @include('pdf.partials.kaki', [
        'sapaan' => 'Terima kasih '.$terimaKasih.' '.config('wisma.nama').'.',
        'kontak' => 'Pertanyaan tentang nota ini: '.config('wisma.telepon'),
        'sah' => 'Nota dibuat otomatis oleh sistem dan sah tanpa tanda tangan.',
    ])

    <div class="halaman">
        {{-- Kepala: logo dan alamat, jenis dan nomor nota --}}
        @include('pdf.partials.kepala', [
            'alamat' => implode(', ', config('wisma.alamat', [])),
            'telepon' => config('wisma.telepon'),
            'jenis' => $judulJenis,
            'nomor' => $nota->invoice_number,
            'tanggal' => 'Tanggal nota '.$tanggalNota->translatedFormat('j M Y'),
        ])

        {{-- Info atas: pihak, rujukan, sisa tagihan --}}
        <table class="info">
            <tr>
                <td class="pertama" style="width: 31%;">
                    <div class="label">Ditagihkan kepada</div>
                    @if ($instansi)
                        <div class="nama">{{ $instansi->name }}</div>
                        <div class="gelap">u.p. {{ $instansi->primaryContact?->full_name ?? $nota->customer?->full_name }}</div>
                        @if ($penerima['hp'] ?? null)<div class="redup">{{ $penerima['hp'] }}</div>@endif
                        @if ($penerima['email'] ?? null)<div class="redup">{{ $penerima['email'] }}</div>@endif
                    @else
                        <div class="nama">{{ $nota->customer?->full_name }}</div>
                        @if ($nota->customer?->phone)<div class="redup">{{ $nota->customer->phone }}</div>@endif
                        @if ($nota->customer?->email)<div class="redup">{{ $nota->customer->email }}</div>@endif
                    @endif
                </td>
                <td style="width: 39%;">
                    @if ($r && $nota->invoice_type === 'stay')
                        <div class="label">Reservasi</div>
                        <div><span class="tebal gelap" style="font-size: 10.5px;">{{ $r->reservation_code }}</span>&nbsp; <span class="lencana">{{ $cap }}</span></div>
                        <table class="pasangan">
                            @if ($masuk)
                                {{-- Waktu aktual bila sudah ada; selain itu tanggal rencana dengan jam standar. Malam = malam yang dipesan (ditagih). --}}
                                @php $inAktual = $r->checkInAktual(); $outAktual = $r->checkOutAktual(); @endphp
                                <tr><td class="l">Check-in</td><td>{{ ($inAktual ?? $masuk)->translatedFormat('l, j M Y') }} · {{ $inAktual ? $inAktual->format('H.i') : $jam('check_in_time', '14:00') }}</td></tr>
                                <tr><td class="l">Check-out</td><td>{{ ($outAktual ?? $keluar)->translatedFormat('l, j M Y') }} · {{ $outAktual ? $outAktual->format('H.i') : $jam('check_out_time', '12:00') }}</td></tr>
                                <tr><td class="l">Menginap</td><td>{{ (int) $masuk->diffInDays($keluar) }} malam · {{ $kamar->count() }} kamar
                                    @if ($r->keluarLebihAwal())<div class="redup" style="font-size: 8px;">(keluar lebih awal, rencana s.d. {{ $keluar->translatedFormat('j M Y') }})</div>@endif</td></tr>
                            @endif
                            @if ($nomorKamar)<tr><td class="l">No. kamar</td><td>{{ $nomorKamar }}</td></tr>@endif
                        </table>
                    @elseif ($aula)
                        <div class="label">Pemesanan aula</div>
                        <div><span class="tebal gelap" style="font-size: 10.5px;">{{ $aula->booking_code }}</span>&nbsp; <span class="lencana">{{ $cap }}</span></div>
                        <table class="pasangan">
                            <tr><td class="l">Aula</td><td>{{ $aula->hall?->name }}</td></tr>
                            <tr><td class="l">Tanggal acara</td><td>{{ $aula->jadwal() }} WITA</td></tr>
                            @if ($aula->participant_count)<tr><td class="l">Peserta</td><td>{{ $aula->participant_count }} orang</td></tr>@endif
                        </table>
                    @else
                        <div class="label">{{ $pesanan ? 'Pesanan' : 'Nota' }}</div>
                        <div><span class="tebal gelap" style="font-size: 10.5px;">{{ $pesanan?->order_code ?? $nota->invoice_number }}</span>&nbsp; <span class="lencana">{{ $cap }}</span></div>
                        <table class="pasangan">
                            @if ($pesanan?->order_date)<tr><td class="l">Tanggal</td><td>{{ $pesanan->order_date->translatedFormat('l, j M Y · H.i') }}</td></tr>@endif
                            @if ($pesanan)<tr><td class="l">Layanan</td><td>{{ $pesanan->jenisLayanan() === 'laundry' ? 'Laundry' : 'Makanan & minuman' }}</td></tr>@endif
                            @if ($r)<tr><td class="l">Reservasi</td><td>{{ $r->reservation_code }}</td></tr>@endif
                        </table>
                    @endif
                </td>
                <td class="terakhir" style="width: 30%;">
                    <div class="sisa-kotak">
                        <div class="label">Sisa tagihan</div>
                        @if ($batal)
                            <div class="sisa-angka" style="color: #8C7B67;">Dibatalkan</div>
                            <div class="redup" style="margin-top: 3px;">Tidak ada tagihan.</div>
                        @elseif ($lunas)
                            <div class="sisa-angka hijau">Lunas</div>
                            <div class="redup" style="margin-top: 3px;">Total {{ $rp($nota->total_amount) }} sudah dibayar.</div>
                        @else
                            <div class="sisa-angka">{{ $rp($sisa) }}</div>
                            <div class="redup" style="margin-top: 3px;">dari total {{ $rp($nota->total_amount) }}</div>
                            @if ($caraLunas)<div style="margin-top: 4px; font-size: 8px; color: #5B4A3C;">{{ $caraLunas }}</div>@endif
                        @endif
                    </div>
                </td>
            </tr>
        </table>

        {{-- Rincian tagihan per kelompok --}}
        <div class="judul-bagian" style="margin-top: 20px;">Rincian tagihan</div>
        <table class="rincian">
            <thead>
                <tr>
                    <th style="width: 6%;">No</th>
                    <th style="width: 44%;">Keterangan</th>
                    <th class="kanan" style="width: 17%;">Jumlah</th>
                    <th class="kanan" style="width: 15%;">Harga satuan</th>
                    <th class="kanan" style="width: 18%;">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($kelompok as $g)
                    <tr class="kelompok"><td colspan="5">{{ $g['judul'] }}</td></tr>
                    @foreach ($g['baris'] as $b)
                        @php $item = $b['item']; @endphp
                        <tr>
                            <td class="redup">{{ str_pad($b['no'], 2, '0', STR_PAD_LEFT) }}</td>
                            <td>
                                <div class="tebal gelap">{{ $b['judul'] }}</div>
                                @if ($b['sub'])<div class="sub">{{ $b['sub'] }}</div>@endif
                                @if ((float) $item->discount_amount > 0)
                                    <div class="potong">Potongan{{ $item->discount_type === 'percent' ? ' '.RincianNota::angka($item->discount_value).'%' : '' }}: -{{ $rp($item->discount_amount) }}</div>
                                @elseif ((float) $item->unit_price === 0.0)
                                    <div class="potong">Tanpa biaya</div>
                                @endif
                            </td>
                            <td class="kanan">{{ $b['jumlah'] }}</td>
                            <td class="kanan">{{ $rp($item->unit_price) }}</td>
                            <td class="kanan tebal gelap">{{ $rp($item->subtotal) }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>

        {{-- Bawah: riwayat pembayaran dan catatan, ringkasan --}}
        <table style="margin-top: 16px;">
            <tr>
                <td style="width: 54%; padding-right: 24px;">
                    @if ($nota->payments->isNotEmpty())
                        <div class="judul-bagian">Riwayat pembayaran</div>
                        <table class="bayar">
                            @foreach ($nota->payments as $bayar)
                                <tr>
                                    <td>
                                        <span class="tebal gelap">{{ $bayar->transaction_type === 'refund' ? 'Pengembalian dana' : ($jenisBayar[$bayar->payment_purpose] ?? 'Pembayaran') }}</span>
                                        <span class="redup">· {{ $bayar->labelMetode() }}</span><br>
                                        <span class="redup" style="font-size: 7.5px;">{{ $bayar->paid_at?->translatedFormat('j M Y, H.i') }} WITA · {{ $bayar->payment_code }}</span>
                                        {{-- Detail di meja: bank pengirim, 4 digit kartu, nomor referensi/approval, uang diterima dan kembalian tunai --}}
                                        @if ($detailBayar = DetailBayar::ringkas($bayar))
                                            <br><span class="redup" style="font-size: 7.5px;" data-detail-bayar>{{ $detailBayar }}</span>
                                        @endif
                                    </td>
                                    <td class="kanan tebal" style="color: {{ $bayar->transaction_type === 'refund' ? '#B23B33' : '#3F7D4A' }};">{{ $bayar->transaction_type === 'refund' ? '-' : '' }}{{ $rp($bayar->amount) }}</td>
                                </tr>
                            @endforeach
                        </table>
                    @endif

                    {{-- Bukti pembatalan: pengembalian uang muka dari antrean Keuangan (menunggu atau selesai) --}}
                    @if ($batal && $r && RincianPembatalan::berlaku($r) && ($kembali = RincianPembatalan::uangMuka($r)))
                        <div class="judul-bagian" style="margin-top: {{ $nota->payments->isNotEmpty() ? 12 : 0 }}px;">Pengembalian uang muka</div>
                        <table class="bayar" data-pengembalian-pdf>
                            <tr>
                                <td><span class="tebal gelap">{{ $kembali['penuh'] ? 'Dikembalikan (penuh)' : 'Dikembalikan ('.$kembali['persen'].'%)' }}</span><br>
                                    <span class="redup" style="font-size: 7.5px;">{{ match ($kembali['status']) { 'proses' => 'Sedang diproses', 'selesai' => 'Sudah dikembalikan '.$kembali['selesai'].($kembali['ke'] ? ' ke '.$kembali['ke'] : ''), default => $kembali['batas'] } }}</span></td>
                                <td class="kanan tebal" style="color: #3F7D4A;">{{ $rp($kembali['kembali']) }}</td>
                            </tr>
                            @unless ($kembali['penuh'])
                                <tr>
                                    <td><span class="tebal gelap">Tidak dikembalikan</span></td>
                                    <td class="kanan tebal redup">{{ $rp($kembali['tidak']) }}</td>
                                </tr>
                            @endunless
                        </table>
                    @endif

                    @if ($catatanLunas)
                        <div class="catatan" style="margin-top: {{ $nota->payments->isNotEmpty() ? 12 : 0 }}px;">{{ $catatanLunas }}</div>
                    @elseif ($nota->note && ! $aula && ! $pesanan)
                        <div class="catatan" style="margin-top: {{ $nota->payments->isNotEmpty() ? 12 : 0 }}px;">{{ $nota->note }}</div>
                    @endif

                    {{-- Ketentuan sewa aula, satu sumber KetentuanReservasi::aula --}}
                    @if ($aula && ! $batal && ! $aula->reservation_id)
                        <div class="judul-bagian" style="margin-top: 12px;">Ketentuan sewa aula</div>
                        <ul style="margin: 4px 0 0 10px; padding: 0; font-size: 7.5px; line-height: 1.45;" data-ketentuan-aula-pdf>
                            @foreach (\App\Support\KetentuanReservasi::aula() as $p)
                                <li>{{ $p['teks'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                </td>
                <td style="width: 46%;">
                    <table class="ringkas">
                        <tr><td class="redup" style="padding-top: 9px;">Subtotal</td><td class="kanan" style="padding-top: 9px;">{{ $rp($nota->subtotal) }}</td></tr>
                        @if ((float) $nota->discount_amount > 0)
                            <tr><td class="redup">Potongan{{ $nota->discount_type === 'percent' ? ' '.RincianNota::angka($nota->discount_value).'%' : '' }}</td><td class="kanan hijau">-{{ $rp($nota->discount_amount) }}</td></tr>
                        @endif
                        <tr class="total"><td>Total</td><td class="kanan">{{ $rp($nota->total_amount) }}</td></tr>
                        <tr><td class="redup" style="padding-bottom: 9px;">Sudah dibayar</td><td class="kanan hijau" style="padding-bottom: 9px;">{{ $dibayar > 0 ? '-' : '' }}{{ $rp($dibayar) }}</td></tr>
                        @if ($batal)
                            <tr class="akhir"><td style="background: #8C7B67;">Nota dibatalkan</td><td class="kanan" style="background: #8C7B67;">Tidak ada tagihan</td></tr>
                        @elseif ($lunas)
                            <tr class="akhir"><td style="background: #3F7D4A;">Lunas</td><td class="kanan" style="background: #3F7D4A;">{{ $rp(0) }}</td></tr>
                        @else
                            <tr class="akhir"><td style="background: #B5714A;">Sisa yang harus dibayar</td><td class="kanan" style="background: #B5714A;">{{ $rp($sisa) }}</td></tr>
                        @endif
                    </table>
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
