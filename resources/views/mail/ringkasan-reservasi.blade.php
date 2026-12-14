{{--
    App\Mail\RingkasanReservasi: email ringkasan reservasi (menunggu uang muka, pengajuan diterima, uang muka diterima,
    pengajuan disetujui atau ditolak, Bagikan). HTML email berbasis tabel lebar 600px dengan CSS inline (Gmail web/HP, Outlook):
    tanpa flex/grid, tanpa emoji. Data dari App\Services\Reservasi\EmailRingkasan::isi().
--}}
@php
    $font = "font-family: Arial, Helvetica, sans-serif;";
    $tembaga = '#B5714A';
    $tinta = '#3E2A1C';
    $redup = '#8C7B67';
    $garis = '#E8DCC8';
    $judulBagian = "margin: 0 0 10px; {$font} font-size: 11px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; color: {$tembaga};";
    $logoSrc = isset($message) && is_file($logo) ? $message->embed($logo) : asset(\App\Mail\RingkasanReservasi::LOGO);
    // QR reservasi sebagai lampiran inline (CID); data URI diblokir Gmail
    $qrSrc = ($qr ?? null) && isset($message) ? $message->embedData($qr['png'], 'qr-reservasi.png', 'image/png') : null;
    $ikonJamSrc = $ikon === 'jam' ? (isset($message) && is_file($ikonJam) ? $message->embed($ikonJam) : asset(\App\Mail\RingkasanReservasi::IKON_JAM)) : null;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="x-apple-disable-message-reformatting">
    <title>{{ $kode }}</title>
    {{-- Layar sempit (Gmail HP, Apple Mail): kolom ditumpuk. Outlook desktop mengabaikan ini dan memakai tata letak 600px. --}}
    <style>
        @media only screen and (max-width: 480px) {
            .tumpuk { display: block !important; width: 100% !important; box-sizing: border-box; }
            .tumpuk-garis { border-right: 0 !important; border-bottom: 1px solid #E8DCC8 !important; }
            .tumpuk-kode { padding: 0 18px 16px !important; }
            .lebar-penuh { width: 100% !important; }
            .jarak-tombol { display: block !important; width: 100% !important; height: 10px !important; }
            .tombol a { display: block !important; text-align: center !important; }
            .tumpuk-akses { border-right: 0 !important; border-bottom: 1px dashed #E4B98F !important; }
            .kecil-hp { font-size: 26px !important; }
        }
    </style>
</head>
<body style="margin: 0; padding: 0; background-color: #F4EEE3;">
    {{-- Preheader: teks pratinjau di kotak masuk, tidak tampil di isi email --}}
    <div style="display: none; max-height: 0; overflow: hidden; mso-hide: all; font-size: 1px; line-height: 1px; color: #F4EEE3; opacity: 0;">{{ $preheader }}&#8203;&#847;&#8203;&#847;&#8203;&#847;&#8203;&#847;&#8203;&#847;&#8203;&#847;</div>

    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#F4EEE3" style="background-color: #F4EEE3;">
        <tr>
            <td align="center" style="padding: 24px 12px;">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width: 100%; max-width: 600px; background-color: #FFFDF8; border: 1px solid {{ $garis }};">

                    {{-- Kepala: logo krem dan label status --}}
                    <tr>
                        <td bgcolor="#4E3423" style="background-color: #4E3423; padding: 20px 28px;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    <td valign="middle"><img src="{{ $logoSrc }}" width="150" alt="Wisma Trans" style="display: block; width: 150px; height: auto; border: 0; {{ $font }} color: #F4EEE3; font-size: 16px; font-weight: bold;"></td>
                                    <td valign="middle" align="right" style="{{ $font }} font-size: 10px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; color: #E4B98F;">{{ $label }}</td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    {{-- Atas: ikon (centang atau jam), judul, pembuka, kode reservasi --}}
                    <tr>
                        <td align="center" style="padding: 32px 28px 8px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                <tr>
                                    @if ($ikonJamSrc)
                                        <td width="48" height="48" align="center" valign="middle"><img src="{{ $ikonJamSrc }}" width="48" height="48" alt="" style="display: block; width: 48px; height: 48px; border: 0;"></td>
                                    @elseif ($ikon === 'silang')
                                        {{-- Pengajuan ditolak: silang merah dalam lingkaran merah muda lembut --}}
                                        <td width="48" height="48" align="center" valign="middle" bgcolor="#FCEEEC" style="width: 48px; height: 48px; border-radius: 24px; background-color: #FCEEEC; {{ $font }} font-size: 22px; line-height: 48px; font-weight: bold; color: #C2453E;" data-ikon-silang>&#10005;</td>
                                    @else
                                        <td width="48" height="48" align="center" valign="middle" bgcolor="#3F7D4A" style="width: 48px; height: 48px; border-radius: 24px; background-color: #3F7D4A; {{ $font }} font-size: 26px; line-height: 48px; font-weight: bold; color: #FFFFFF;">&#10003;</td>
                                    @endif
                                </tr>
                            </table>
                            <h1 style="margin: 18px 0 8px; {{ $font }} font-size: 22px; line-height: 1.3; font-weight: bold; color: {{ $tinta }};">{{ $judul }}</h1>
                            <p style="margin: 0; {{ $font }} font-size: 14px; line-height: 1.6; color: #5B4A3C;">{{ $pembuka }}</p>
                            @if ($kodeAtas)
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top: 20px;">
                                    <tr>
                                        <td align="center" style="padding: 12px 28px; border: 2px dashed #E4B98F; background-color: #FBF7EF;">
                                            <div style="{{ $font }} font-size: 10px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; color: {{ $redup }};">Kode reservasi</div>
                                            <div style="margin-top: 4px; {{ $font }} font-size: 26px; font-weight: bold; letter-spacing: 2px; color: {{ $tinta }};">{{ $kode }}</div>
                                        </td>
                                    </tr>
                                </table>
                            @endif
                            @if ($qrSrc)
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top: 16px;" data-qr-reservasi>
                                    <tr>
                                        <td width="132" valign="middle" style="padding: 6px; border: 1px solid {{ $garis }}; background-color: #FFFFFF;">
                                            <img src="{{ $qrSrc }}" width="120" height="120" alt="QR reservasi {{ $kode }}" style="display: block; border: 0; width: 120px; height: 120px;">
                                        </td>
                                        <td valign="middle" style="padding-left: 16px;">
                                            <div style="{{ $font }} font-size: 10px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; color: {{ $redup }};">QR reservasi</div>
                                            <div style="margin-top: 4px; {{ $font }} font-size: 13px; line-height: 1.6; color: #5B4A3C;">{{ $qr['teks'] }}</div>
                                        </td>
                                    </tr>
                                </table>
                            @endif
                        </td>
                    </tr>

                    {{-- Uang muka (menunggu bayar): nominal, batas bayar, tombol bayar, dan metode yang tersedia --}}
                    @if ($uangMuka)
                        <tr>
                            <td style="padding: 20px 28px 0;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#FBF1E4" style="background-color: #FBF1E4; border: 1px solid #EBD3B5; border-radius: 8px;">
                                    <tr>
                                        <td align="center" style="padding: 22px 20px 20px;">
                                            <div style="{{ $font }} font-size: 11px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; color: {{ $redup }};">{{ $uangMuka['label'] }}</div>
                                            <div class="kecil-hp" style="margin-top: 6px; {{ $font }} font-size: 32px; line-height: 1.2; font-weight: bold; color: {{ $tinta }};" data-nominal-uang-muka>{{ $uangMuka['nominal'] }}</div>
                                            <div style="margin-top: 8px; {{ $font }} font-size: 13px; line-height: 1.5; color: #5B4A3C;">Bayar sebelum <strong style="color: {{ $tinta }};">{{ $uangMuka['tanggal'] }}</strong> pukul <strong style="color: {{ $tinta }};">{{ $uangMuka['jam'] }}</strong></div>
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="lebar-penuh" style="margin-top: 16px;">
                                                <tr>
                                                    <td bgcolor="{{ $tembaga }}" class="tombol" style="background-color: {{ $tembaga }}; border-radius: 4px;">
                                                        <a href="{{ $url }}" target="_blank" style="display: inline-block; padding: 14px 34px; {{ $font }} font-size: 13px; font-weight: bold; letter-spacing: 1.4px; text-transform: uppercase; color: #FFFDF8; text-decoration: none; white-space: nowrap;">{{ $uangMuka['tombol'] }}</a>
                                                    </td>
                                                </tr>
                                            </table>
                                            <div style="margin-top: 10px; {{ $font }} font-size: 12px; line-height: 1.5; color: {{ $redup }};">{{ $uangMuka['metode'] }}</div>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif

                    {{-- Jadwal menginap --}}
                    <tr>
                        <td style="padding: 28px 28px 0;">
                            <p style="{{ $judulBagian }}">Jadwal menginap</p>
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border: 1px solid {{ $garis }};">
                                <tr>
                                    <td width="40%" valign="top" class="tumpuk tumpuk-garis" style="padding: 12px 14px; border-right: 1px solid {{ $garis }};">
                                        <div style="{{ $font }} font-size: 11px; color: {{ $redup }};">Check-in</div>
                                        <div style="margin-top: 3px; {{ $font }} font-size: 14px; font-weight: bold; color: {{ $tinta }};">{{ $jadwal['masuk'] }}</div>
                                        @if ($jadwal['jamMasuk'])
                                            <div style="margin-top: 2px; {{ $font }} font-size: 12px; color: {{ $redup }};">{{ $jadwal['jamMasuk'] }}</div>
                                        @endif
                                    </td>
                                    <td width="20%" valign="middle" align="center" class="tumpuk tumpuk-garis" style="padding: 12px 8px; border-right: 1px solid {{ $garis }}; background-color: #FBF7EF;">
                                        <div style="{{ $font }} font-size: 11px; color: {{ $redup }};">Durasi</div>
                                        <div style="margin-top: 3px; {{ $font }} font-size: 14px; font-weight: bold; color: {{ $tinta }};">{{ $jadwal['malam'] }}</div>
                                    </td>
                                    <td width="40%" valign="top" class="tumpuk" style="padding: 12px 14px;">
                                        <div style="{{ $font }} font-size: 11px; color: {{ $redup }};">Check-out</div>
                                        <div style="margin-top: 3px; {{ $font }} font-size: 14px; font-weight: bold; color: {{ $tinta }};">{{ $jadwal['keluar'] }}</div>
                                        @if ($jadwal['jamKeluar'])
                                            <div style="margin-top: 2px; {{ $font }} font-size: 12px; color: {{ $redup }};">{{ $jadwal['jamKeluar'] }}</div>
                                        @endif
                                    </td>
                                </tr>
                                @if ($batasNoShow ?? null)
                                    <tr>
                                        <td colspan="3" style="padding: 12px 14px; border-top: 1px solid {{ $garis }};" data-batas-noshow>
                                            <div style="{{ $font }} font-size: 11px; color: {{ $redup }};">Batas kedatangan</div>
                                            <div style="margin-top: 3px; {{ $font }} font-size: 14px; font-weight: bold; color: {{ $tinta }};">{{ $batasNoShow['waktu'] }}</div>
                                        </td>
                                    </tr>
                                @endif
                            </table>
                            @if ($batasNoShow ?? null)
                                <p style="margin: 8px 0 0; {{ $font }} font-size: 12px; line-height: 1.6; color: {{ $redup }};">{{ $batasNoShow['teks'] }}</p>
                            @endif
                        </td>
                    </tr>

                    {{-- Pesan makanan: tautan Resto bertoken, hanya untuk pemesan/PIC yang terkonfirmasi dan belum check-out --}}
                    @if ($resto ?? null)
                        <tr>
                            <td style="padding: 24px 28px 0;" data-pesan-makanan>
                                <p style="{{ $judulBagian }}">Pesan makanan</p>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border: 1px solid {{ $garis }}; background-color: #FBF7EF;">
                                    <tr>
                                        <td style="padding: 16px 18px;">
                                            <div style="{{ $font }} font-size: 14px; line-height: 1.55; color: {{ $tinta }};">{{ $resto['teks'] }}</div>
                                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin-top: 14px;">
                                                <tr>
                                                    <td bgcolor="{{ $tembaga }}" class="tombol" style="background-color: {{ $tembaga }}; border-radius: 4px;">
                                                        <a href="{{ $resto['url'] }}" target="_blank" style="display: inline-block; padding: 12px 26px; {{ $font }} font-size: 13px; font-weight: bold; color: #FFFDF8; text-decoration: none; white-space: nowrap;">{{ $resto['tombol'] }}</a>
                                                    </td>
                                                </tr>
                                            </table>
                                            <div style="margin-top: 10px; {{ $font }} font-size: 12px; line-height: 1.5; color: {{ $redup }};">{{ $resto['jam'] }}@if ($resto['laundry'] ?? null) · {{ $resto['laundry'] }}@endif</div>
                                            <div style="margin-top: 6px; {{ $font }} font-size: 12px; line-height: 1.5; color: {{ $redup }}; word-break: break-all;">Tombol tidak berfungsi? Buka tautan ini: <a href="{{ $resto['url'] }}" target="_blank" style="color: {{ $tembaga }};">{{ $resto['url'] }}</a></div>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif

                    {{-- Kamar --}}
                    @if ($kamar)
                        <tr>
                            <td style="padding: 24px 28px 0;">
                                <p style="{{ $judulBagian }}">Kamar</p>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                    @foreach ($kamar as $k)
                                        <tr>
                                            <td valign="top" style="padding: 10px 0; border-bottom: 1px solid {{ $garis }};">
                                                <div style="{{ $font }} font-size: 14px; font-weight: bold; color: {{ $tinta }};">{{ $k['judul'] }}</div>
                                                @if ($k['keterangan'])
                                                    <div style="margin-top: 2px; {{ $font }} font-size: 12px; color: {{ $redup }};">{{ $k['keterangan'] }}</div>
                                                @endif
                                                @if ($k['label'])
                                                    <div style="margin-top: 6px; line-height: 22px;">
                                                        @foreach ($k['label'] as $l)
                                                            <span style="display: inline-block; margin: 0 4px 2px 0; padding: 2px 8px; border-radius: 3px; background-color: #F4E6D3; {{ $font }} font-size: 11px; line-height: 16px; color: #7A4E33; white-space: nowrap;">{{ $l }}</span>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </td>
                                            @if ($k['harga'])
                                                <td valign="top" align="right" style="padding: 10px 0 10px 12px; border-bottom: 1px solid {{ $garis }}; {{ $font }} font-size: 14px; color: {{ $tinta }}; white-space: nowrap;">{{ $k['harga'] }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </table>
                            </td>
                        </tr>
                    @endif

                    {{-- Pembayaran (hanya untuk pemesan) --}}
                    @if ($pembayaran)
                        <tr>
                            <td style="padding: 24px 28px 0;">
                                <p style="{{ $judulBagian }}">Pembayaran</p>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                    @foreach ($pembayaran['baris'] as $b)
                                        @php
                                            $warna = ['hijau' => '#3F7D4A', 'tembaga' => $tembaga][$b['gaya']] ?? $tinta;
                                            $tebal = in_array($b['gaya'], ['tebal', 'tembaga'], true) ? 'font-weight: bold;' : '';
                                            $atas = $b['gaya'] === 'tebal' ? "border-top: 1px solid {$garis}; padding-top: 10px;" : 'padding-top: 6px;';
                                        @endphp
                                        <tr>
                                            <td style="{{ $atas }} padding-bottom: 6px; {{ $font }} font-size: 14px; color: {{ $warna }}; {{ $tebal }}">{{ $b['label'] }}</td>
                                            <td align="right" style="{{ $atas }} padding-bottom: 6px; {{ $font }} font-size: 14px; color: {{ $warna }}; {{ $tebal }} white-space: nowrap;">{{ $b['nilai'] }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                                @if ($pembayaran['catatan'])
                                    <p style="margin: 8px 0 0; {{ $font }} font-size: 12px; color: {{ $redup }};">{{ $pembayaran['catatan'] }}</p>
                                @endif
                            </td>
                        </tr>
                    @endif

                    {{-- Akses cek pesanan: kode reservasi; token hanya setelah terkonfirmasi (Reservation::tokenBolehTampil) --}}
                    @if ($akses)
                        <tr>
                            <td style="padding: 24px 28px 0;">
                                <p style="{{ $judulBagian }}">Akses cek pesanan</p>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border: 2px dashed #E4B98F; background-color: #FBF7EF;">
                                    <tr>
                                        <td @if ($akses['token']) width="50%" @endif valign="top" class="tumpuk tumpuk-akses" style="padding: 14px 18px;@if ($akses['token']) border-right: 1px dashed #E4B98F;@endif">
                                            <div style="{{ $font }} font-size: 10px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; color: {{ $redup }};">Kode reservasi</div>
                                            <div style="margin-top: 4px; {{ $font }} font-size: 20px; font-weight: bold; letter-spacing: 1.5px; color: {{ $tinta }};">{{ $akses['kode'] }}</div>
                                        </td>
                                        @if ($akses['token'])
                                            <td width="50%" valign="top" class="tumpuk" style="padding: 14px 18px;">
                                                <div style="{{ $font }} font-size: 10px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; color: {{ $redup }};">Token</div>
                                                <div style="margin-top: 4px; {{ $font }} font-size: 20px; font-weight: bold; letter-spacing: 1.5px; text-transform: uppercase; color: {{ $tinta }};">{{ $akses['token'] }}</div>
                                            </td>
                                        @endif
                                    </tr>
                                </table>
                                <p style="margin: 8px 0 0; {{ $font }} font-size: 12px; line-height: 1.5; color: {{ $redup }};">{{ $akses['teks'] }}</p>
                            </td>
                        </tr>
                    @endif

                    {{-- Alasan penolakan (pengajuan ditolak): garis kiri merah lembut --}}
                    @if ($alasan)
                        <tr>
                            <td style="padding: 24px 28px 0;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                    <tr>
                                        <td style="padding: 12px 16px; border-left: 3px solid #E9A29C; background-color: #FCEEEC;" data-alasan-tolak>
                                            <div style="{{ $font }} font-size: 11px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; color: #A33A33;">Alasan</div>
                                            <div style="margin-top: 4px; {{ $font }} font-size: 14px; line-height: 1.6; color: {{ $tinta }}; white-space: pre-line;">{{ $alasan }}</div>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif

                    {{-- Peringatan batal otomatis (menunggu bayar) --}}
                    @if ($peringatan)
                        <tr>
                            <td style="padding: 20px 28px 0;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                    <tr>
                                        <td style="padding: 12px 16px; border-left: 3px solid #D4514A; background-color: #FCEEEC; {{ $font }} font-size: 13px; line-height: 1.6; color: #7A2E29;">{{ $peringatan }}</td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif

                    {{-- Saat check-in (hanya reservasi yang sudah terkonfirmasi) --}}
                    @if ($checkIn)
                        <tr>
                            <td style="padding: 24px 28px 0;">
                                <p style="{{ $judulBagian }}">Saat check-in</p>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                    @foreach ($checkIn as $poin)
                                        <tr>
                                            <td width="16" valign="top" style="padding: 3px 0; {{ $font }} font-size: 14px; color: {{ $tembaga }};">&bull;</td>
                                            <td valign="top" style="padding: 3px 0; {{ $font }} font-size: 14px; line-height: 1.5; color: {{ $tinta }};">{{ $poin }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </td>
                        </tr>
                    @endif

                    {{-- Ubah atau batal --}}
                    @if ($ubahBatal)
                        <tr>
                            <td style="padding: 20px 28px 0;">
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                    <tr>
                                        <td style="padding: 12px 16px; border-left: 3px solid #E4B98F; background-color: #FBF7EF; {{ $font }} font-size: 13px; line-height: 1.6; color: #5B4A3C;">
                                            <strong style="color: {{ $tinta }};">Ubah atau batal:</strong> {{ $ubahBatal }}
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>
                    @endif

                    {{-- Tombol: utama (tembaga) dan petunjuk arah (garis); email menunggu bayar memakai tombol di kotak uang muka --}}
                    @if (! $tombolBawah)
                        <tr><td style="padding: 0 0 28px; font-size: 0; line-height: 0;">&nbsp;</td></tr>
                    @else
                    <tr>
                        <td align="center" style="padding: 28px 28px 32px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" border="0" class="lebar-penuh">
                                <tr>
                                    <td bgcolor="{{ $tembaga }}" class="tumpuk tombol" style="background-color: {{ $tembaga }}; border-radius: 4px;">
                                        <a href="{{ $url }}" target="_blank" style="display: inline-block; padding: 13px 26px; {{ $font }} font-size: 13px; font-weight: bold; letter-spacing: 1.4px; text-transform: uppercase; color: #FFFDF8; text-decoration: none; white-space: nowrap;">{{ $tombol }}</a>
                                    </td>
                                    @if ($peta)
                                        <td width="12" class="jarak-tombol" style="width: 12px; font-size: 0; line-height: 0;">&nbsp;</td>
                                        <td class="tumpuk tombol" style="border: 1px solid {{ $tembaga }}; border-radius: 4px;">
                                            <a href="{{ $peta }}" target="_blank" style="display: inline-block; padding: 12px 22px; {{ $font }} font-size: 13px; font-weight: bold; letter-spacing: 1.4px; text-transform: uppercase; color: {{ $tembaga }}; text-decoration: none; white-space: nowrap;">Petunjuk arah</a>
                                        </td>
                                    @endif
                                </tr>
                            </table>
                            @if ($tautanKedua)
                                <p style="margin: 14px 0 0; {{ $font }} font-size: 13px;"><a href="{{ $tautanKedua['url'] }}" target="_blank" style="color: {{ $tembaga }}; font-weight: bold; text-decoration: underline;">{{ $tautanKedua['label'] }}</a></p>
                            @endif
                        </td>
                    </tr>
                    @endif

                    {{-- Kaki: alamat, kontak resepsionis, dan tautan cadangan --}}
                    <tr>
                        <td bgcolor="#F7F1E6" style="background-color: #F7F1E6; padding: 20px 28px; border-top: 1px solid {{ $garis }};">
                            <p style="margin: 0; {{ $font }} font-size: 12px; line-height: 1.6; color: #5B4A3C;"><strong style="color: {{ $tinta }};">{{ $nama }}</strong> &middot; {{ $alamat }}</p>
                            <p style="margin: 4px 0 0; {{ $font }} font-size: 12px; line-height: 1.6; color: #5B4A3C;">Resepsionis 24 jam &middot; Telepon/WhatsApp {{ $telepon }}</p>
                            <p style="margin: 10px 0 0; {{ $font }} font-size: 11px; line-height: 1.5; color: {{ $redup }};">Email ini dikirim otomatis. Balas email ini atau hubungi WhatsApp bila ada pertanyaan.</p>
                            @if ($cadangan)
                                <p style="margin: 6px 0 0; {{ $font }} font-size: 11px; line-height: 1.5; color: {{ $redup }}; word-break: break-all;">Tombol tidak bisa diklik? Buka tautan ini: <a href="{{ $url }}" target="_blank" style="color: {{ $tembaga }};">{{ $url }}</a></p>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
