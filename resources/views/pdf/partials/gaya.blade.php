{{-- Gaya bersama semua dokumen bergaya nota (PDF dompdf dan halaman cetak HTML): tanpa flex/grid.
     $warnaCap / $latarCap: warna lencana status (bawaan abu); $bersambung: dokumen yang bisa lebih dari satu halaman. --}}
@php
    $warnaCap ??= '#8C7B67';
    $latarCap ??= '#F6F0E4';
@endphp
<style>
    @page { margin: 0; }
    body { margin: 0; font-family: Helvetica, Arial, sans-serif; font-size: 9px; color: #3A2C21; line-height: 1.45; background: #FFFFFF; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: top; padding: 0; }
    tr { page-break-inside: avoid; }
    .kanan { text-align: right; }
    .tengah { text-align: center; }
    .redup { color: #8C7B67; }
    .tebal { font-weight: bold; }
    .gelap { color: #3E2A1C; }
    .hijau { color: #3F7D4A; }
    .merah { color: #B23B33; }
    .angka { text-align: right; font-variant-numeric: tabular-nums; }
    .utuh { page-break-inside: avoid; }

    .halaman { padding: 30px 44px 100px; }

    /* Kepala */
    .kepala td { vertical-align: bottom; }
    .alamat { margin-top: 7px; font-size: 8.5px; line-height: 1.5; color: #8C7B67; }
    .jenis { font-size: 17px; font-weight: bold; letter-spacing: 2.5px; text-transform: uppercase; color: #3E2A1C; }
    .nomor { margin-top: 3px; font-size: 10.5px; font-weight: bold; color: #3E2A1C; }
    .tanggal-nota { margin-top: 1px; font-size: 8.5px; color: #8C7B67; }
    .garis-tembaga { height: 3px; background: #B5714A; margin-top: 14px; }

    /* Info atas */
    .info { margin-top: 18px; }
    .info > tbody > tr > td, .info > tr > td { padding: 0 16px; border-left: 1px solid #E5DCC6; }
    .info > tbody > tr > td.pertama, .info > tr > td.pertama { padding-left: 0; border-left: 0; }
    .info > tbody > tr > td.terakhir, .info > tr > td.terakhir { padding-right: 0; }
    .label { font-size: 7px; font-weight: bold; letter-spacing: 1.5px; text-transform: uppercase; color: #A0896F; margin-bottom: 4px; }
    .nama { font-size: 12px; font-weight: bold; color: #3E2A1C; }
    .lencana { display: inline-block; padding: 2px 8px; font-size: 7.5px; font-weight: bold; color: {{ $warnaCap }}; background: {{ $latarCap }}; border-radius: 8px; }
    .pasangan td { padding: 2px 0 0; font-size: 8.5px; }
    .pasangan td.l { width: 38%; color: #8C7B67; }
    .sisa-kotak { background: #F6F0E4; padding: 11px 13px; }
    .sisa-angka { font-size: 19px; font-weight: bold; color: #B5714A; line-height: 1.2; margin-top: 2px; }

    /* Rincian (tabel bergaris tipis, kepala tabel cream) */
    .judul-bagian { font-size: 8px; font-weight: bold; letter-spacing: 2px; text-transform: uppercase; color: #3E2A1C; padding-bottom: 6px; }
    .rincian th { font-size: 7px; font-weight: bold; letter-spacing: 1.3px; text-transform: uppercase; color: #8C7B67; text-align: left; padding: 6px 8px; background: #F6F0E4; border-top: 1.5px solid #3E2A1C; }
    .rincian th.kanan, .rincian th.angka { text-align: right; }
    .rincian td { padding: 5px 8px; border-bottom: 1px solid #EFE7D7; }
    .rincian tr.kelompok td { padding: 8px 8px 3px; font-size: 7px; font-weight: bold; letter-spacing: 1.5px; text-transform: uppercase; color: #B5714A; border-bottom: 0; }
    .rincian tfoot td { font-weight: bold; color: #3E2A1C; background: #FBF7EF; border-top: 1px solid #D9CBAE; border-bottom: 0; }
    .rincian .sub { font-size: 7.5px; color: #A0896F; margin-top: 1px; }
    .rincian .potong { font-size: 7.5px; color: #3F7D4A; margin-top: 1px; }

    /* Bawah */
    .bayar td { padding: 5px 0; border-bottom: 1px solid #EFE7D7; }
    .catatan { border-left: 3px solid #E4B98F; background: #FBF7EF; padding: 8px 12px; color: #5B4A3C; font-size: 8.5px; }
    .ringkas { background: #FBF7EF; border: 1px solid #EFE7D7; }
    .ringkas td { padding: 5px 12px; }
    .ringkas tr.total td { border-top: 1px solid #D9CBAE; font-size: 11px; font-weight: bold; color: #3E2A1C; padding-top: 7px; padding-bottom: 7px; }
    .ringkas tr.akhir td { color: #FFFDF6; font-weight: bold; font-size: 10.5px; padding-top: 8px; padding-bottom: 8px; }

    /* Kartu angka ringkasan */
    .kartu-angka td.k { border: 1px solid #EFE7D7; background: #FBF7EF; padding: 8px 10px; }
    .kartu-angka td.sela { width: 8px; border: 0; background: none; padding: 0; }
    .kartu-angka .nilai { font-size: 13px; font-weight: bold; color: #3E2A1C; margin-top: 2px; white-space: nowrap; }

    /* Kaki di setiap halaman */
    .kaki { position: fixed; bottom: 0; left: 0; right: 0; padding: 0 44px 18px; }
    .kaki-isi { border-top: 1px solid #E5DCC6; padding-top: 9px; font-size: 7.5px; color: #8C7B67; line-height: 1.6; }

    @if ($bersambung ?? false)
    /* Dokumen yang bisa lebih dari satu halaman: margin halaman memberi ruang atas dan kaki di setiap halaman */
    @page { margin: 28px 0 64px; }
    .halaman { padding: 0 44px; }
    .kaki { bottom: -64px; }
    @endif

    .tanda-air { position: absolute; top: 360px; left: 0; width: 100%; text-align: center; font-size: 80px; font-weight: bold; letter-spacing: 10px; color: {{ $warnaCap }}; opacity: .05; transform: rotate(-24deg); text-transform: uppercase; }
</style>
