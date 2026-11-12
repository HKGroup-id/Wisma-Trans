@php
    use App\Models\Room;
    use App\Services\Reservasi\DetailMenginap;
    use App\Support\KontakWisma;

    /*
     * Bukti pemesanan instansi (App\Services\Reservasi\BuktiInstansi), bergaya sama dengan nota menginap: kepala, kaki,
     * dan gaya dari pdf/partials. Data: $r (reservasi dengan rooms.roomType, customer, institution, request) dan
     * $jamCheckIn. Kotak "Sisa tagihan" nota diganti kotak kode bukti; harga hanya tampil bila nota menginap sudah ada.
     */
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $masuk = $r->masuk();
    $keluar = $r->keluar();
    $malam = $masuk && $keluar ? (int) $masuk->diffInDays($keluar) : 0;
    $jamKeluar = DetailMenginap::jamKeluar();
    $kamar = $r->kamarBerlaku()->loadMissing('room', 'roomType');
    $jumlahKamar = $kamar->count() ?: (int) ($r->request?->room_count ?? 0);
    $nomorKamar = $kamar->pluck('room.room_number')->filter()->unique()->sort()->implode(', ');
    $kode = $r->kodeBukti();
    $instansi = $r->institution;

    // Disetujui: perubahan status terakhir ke confirmed; bila tidak tercatat, tanggal reservasi dibuat
    $disetujui = $r->logs()->where('event_type', 'status_change')->where('status', 'confirmed')->latest('id')->value('changed_at');
    $disetujui = $disetujui ? \Carbon\CarbonImmutable::parse($disetujui) : $r->created_at;
    [$cap, $warnaCap, $latarCap] = $r->status === 'checked_in' ? ['Sedang menginap', '#3F7D4A', '#E3F0E4'] : ['Terkonfirmasi', '#3F7D4A', '#E3F0E4'];

    // Satu baris per tipe dan jenis kasur; harga dari nota menginap yang sudah ada
    $nota = $r->stayInvoice;
    $berharga = $nota && (float) $nota->total_amount > 0;
    $baris = $kamar->groupBy(fn ($k) => $k->room_type_id.'|'.($k->room?->bed_type ?? ''))->values()->map(fn ($g) => [
        'judul' => $g->first()->roomType->name.($g->first()->room ? ' · '.Room::labelKasur($g->first()->room->bed_type) : ''),
        'nomor' => $g->pluck('room.room_number')->filter()->sort()->implode(', '),
        'jumlah' => $g->count(),
        'harga' => $g->pluck('price_per_night')->map(fn ($h) => (float) $h)->unique()->count() === 1 ? (float) $g->first()->price_per_night : null,
        'subtotal' => $g->sum(fn ($k) => $k->biaya()),
    ]);
    $skema = $instansi ? 'Tagihan mengikuti skema '.\Illuminate\Support\Str::lcfirst($instansi->ringkasSkema()) :'Skema tagihan sesuai kesepakatan dengan '.config('wisma.nama');
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Bukti Pemesanan Instansi {{ $r->reservation_code }}</title>
@include('pdf.partials.gaya')
<style>
    .kode-angka { font-size: 19px; font-weight: bold; letter-spacing: 2px; color: #B5714A; line-height: 1.2; margin-top: 2px; }
    .langkah td { padding: 3px 0; font-size: 8.5px; }
    .langkah td.n { width: 14px; font-weight: bold; color: #B5714A; }
</style>
</head>
<body>
    @include('pdf.partials.kaki', [
        'sapaan' => 'Terima kasih telah memilih '.config('wisma.nama').'.',
        'kontak' => 'Pertanyaan tentang pemesanan ini: '.KontakWisma::telepon(),
        'sah' => 'Dokumen ini dibuat otomatis oleh sistem '.config('wisma.nama').' dan sah tanpa tanda tangan.',
    ])

    <div class="halaman">
        @include('pdf.partials.kepala', [
            'alamat' => KontakWisma::alamat(),
            'telepon' => KontakWisma::telepon(),
            'jenis' => 'Bukti Pemesanan',
            'nomor' => $r->reservation_code,
            'tanggal' => 'Disetujui '.$disetujui->translatedFormat('j M Y'),
        ])

        {{-- Info atas: pemesan, reservasi, kode bukti --}}
        <table class="info">
            <tr>
                <td class="pertama" style="width: 31%;">
                    <div class="label">Dipesan oleh</div>
                    <div class="nama">{{ $instansi?->name ?? $r->instansiTulis() ?? 'Instansi' }}</div>
                    <div class="gelap">PIC: {{ $r->customer?->full_name }}</div>
                    @if ($r->customer?->phone)<div class="redup">{{ $r->customer->phone }}</div>@endif
                    @if ($r->customer?->email)<div class="redup">{{ $r->customer->email }}</div>@endif
                </td>
                <td style="width: 39%;">
                    <div class="label">Reservasi</div>
                    <div><span class="tebal gelap" style="font-size: 10.5px;">{{ $r->reservation_code }}</span>&nbsp; <span class="lencana">{{ $cap }}</span></div>
                    <table class="pasangan">
                        @if ($masuk)
                            <tr><td class="l">Check-in</td><td>{{ $masuk->translatedFormat('l, j M Y') }} · {{ $jamCheckIn }}</td></tr>
                            <tr><td class="l">Check-out</td><td>{{ $keluar->translatedFormat('l, j M Y') }} · {{ $jamKeluar }}</td></tr>
                            <tr><td class="l">Menginap</td><td>{{ $malam }} malam · {{ $jumlahKamar }} kamar</td></tr>
                        @endif
                        <tr><td class="l">No. kamar</td><td>{{ $nomorKamar ?: 'Ditetapkan saat check-in' }}</td></tr>
                    </table>
                </td>
                <td class="terakhir" style="width: 30%;">
                    <div class="sisa-kotak">
                        <div class="label">Kode bukti</div>
                        <div class="kode-angka">{{ $kode }}</div>
                        <div style="margin-top: 4px; font-size: 8px; color: #5B4A3C;">Tunjukkan kode ini bersama KTP di resepsionis saat kedatangan.</div>
                    </div>
                </td>
            </tr>
        </table>

        {{-- Rincian kamar per tipe dan jenis kasur --}}
        <div class="judul-bagian" style="margin-top: 20px;">Rincian kamar</div>
        <table class="rincian">
            <thead>
                <tr>
                    <th style="width: 6%;">No</th>
                    <th style="width: {{ $berharga ? 44 : 64 }}%;">Keterangan</th>
                    <th class="kanan" style="width: {{ $berharga ? 12 : 15 }}%;">Jumlah</th>
                    <th class="kanan" style="width: {{ $berharga ? 10 : 15 }}%;">Malam</th>
                    @if ($berharga)
                        <th class="kanan" style="width: 12%;">Harga satuan</th>
                        <th class="kanan" style="width: 16%;">Subtotal</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($baris as $i => $b)
                    <tr>
                        <td class="redup">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</td>
                        <td>
                            <div class="tebal gelap">{{ $b['judul'] }}</div>
                            @if ($b['nomor'])<div class="sub">Kamar {{ $b['nomor'] }}</div>@endif
                        </td>
                        <td class="kanan">{{ $b['jumlah'] }} kamar</td>
                        <td class="kanan">{{ $malam }} malam</td>
                        @if ($berharga)
                            <td class="kanan">{{ $b['harga'] !== null ? $rp($b['harga']) : 'Bervariasi' }}</td>
                            <td class="kanan tebal gelap">{{ $rp($b['subtotal']) }}</td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td class="redup">01</td>
                        <td><div class="tebal gelap">Kamar diajukan</div><div class="sub">Tipe dan nomor kamar ditetapkan saat check-in</div></td>
                        <td class="kanan">{{ $jumlahKamar }} kamar</td>
                        <td class="kanan">{{ $malam }} malam</td>
                    </tr>
                @endforelse
                <tr>
                    <td></td>
                    <td class="tebal gelap">Total</td>
                    <td class="kanan tebal gelap">{{ $jumlahKamar }} kamar</td>
                    <td></td>
                    @if ($berharga)
                        <td></td>
                        <td class="kanan tebal gelap">{{ $rp($baris->sum('subtotal')) }}</td>
                    @endif
                </tr>
            </tbody>
        </table>

        {{-- Bawah: pembayaran dan saat kedatangan; perkiraan total bila harga sudah ada --}}
        <table style="margin-top: 16px;">
            <tr>
                <td style="width: 54%; padding-right: 24px;">
                    <div class="judul-bagian">Pembayaran</div>
                    <div class="tebal gelap">{{ $skema }}</div>
                    <div class="redup" style="margin-top: 2px;">Tagihan resmi dikirim ke instansi sesuai jatuh tempo.</div>

                    <div class="judul-bagian" style="margin-top: 14px;">Saat kedatangan</div>
                    <table class="langkah">
                        <tr><td class="n">1.</td><td>Tunjukkan kode bukti <span class="tebal gelap">{{ $kode }}</span> di resepsionis.</td></tr>
                        <tr><td class="n">2.</td><td>Bawa KTP setiap tamu yang menginap.</td></tr>
                        <tr><td class="n">3.</td><td>Check-in mulai pukul {{ $jamCheckIn }} WITA, check-out paling lambat {{ $jamKeluar }} WITA.</td></tr>
                    </table>

                    <div class="catatan" style="margin-top: 12px;">Bila kode bukti hilang, PIC dapat menghubungi resepsionis untuk dikirim ulang.</div>
                </td>
                <td style="width: 46%;">
                    @if ($berharga)
                        <table class="ringkas">
                            <tr><td class="redup" style="padding-top: 9px;">Subtotal</td><td class="kanan" style="padding-top: 9px;">{{ $rp($nota->subtotal) }}</td></tr>
                            @if ((float) $nota->discount_amount > 0)
                                <tr><td class="redup">Potongan</td><td class="kanan hijau">-{{ $rp($nota->discount_amount) }}</td></tr>
                            @endif
                            <tr class="akhir"><td style="background: #B5714A;">Perkiraan total</td><td class="kanan" style="background: #B5714A;">{{ $rp($nota->total_amount) }}</td></tr>
                        </table>
                        <div class="redup" style="margin-top: 5px; font-size: 7.5px;">Perkiraan kamar saja; layanan selama menginap ditagihkan terpisah.</div>
                    @endif
                </td>
            </tr>
        </table>
    </div>
</body>
</html>
