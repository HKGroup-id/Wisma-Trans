{{-- Kepala dokumen bergaya nota: logo cokelat, alamat, dan telepon resepsionis di kiri; jenis dokumen, nomor, dan
     tanggal di kanan; garis tembaga di bawahnya. Parameter: $alamat, $telepon, $jenis, $nomor, $tanggal (teks lengkap),
     dan $logo (opsional; bawaan public_path untuk dompdf, halaman cetak HTML memakai asset()). --}}
<table class="kepala">
    <tr>
        <td style="width: 58%;">
            <img src="{{ $logo ?? public_path('ds/logo/wismatrans-nota-gelap.png') }}" alt="{{ config('wisma.nama') }}" style="height: 28px; width: auto;">
            <div class="alamat">
                {{ $alamat }}<br>
                Resepsionis 24 jam · Telepon/WhatsApp {{ $telepon }}
            </div>
        </td>
        <td class="kanan">
            <div class="jenis">{{ $jenis }}</div>
            <div class="nomor">{{ $nomor }}</div>
            <div class="tanggal-nota">{{ $tanggal }}</div>
        </td>
    </tr>
</table>
<div class="garis-tembaga"></div>
