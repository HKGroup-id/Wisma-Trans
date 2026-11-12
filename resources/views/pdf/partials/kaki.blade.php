{{-- Kaki tetap di bawah setiap halaman dokumen bergaya nota. Parameter: $sapaan (tebal), $kontak, $sah. --}}
<div class="kaki">
    <div class="kaki-isi">
        <table>
            <tr>
                <td style="width: 55%;">
                    <span class="tebal gelap">{{ $sapaan }}</span><br>
                    {{ $kontak }}
                </td>
                <td class="kanan">
                    {{ $sah }}<br>
                    Dicetak {{ now()->translatedFormat('D, j M Y') }}, {{ now()->format('H.i') }} WITA
                </td>
            </tr>
        </table>
    </div>
</div>
