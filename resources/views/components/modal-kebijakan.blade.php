@props([
    'kebijakan',          // App\Services\Reservasi\DetailMenginap::kebijakan()
    'id' => 'kebijakan',  // dibuka dengan $dispatch('buka-kebijakan', { id, asal: $el }); fokus kembali ke "asal" saat ditutup
])
{{--
    Modal "Kebijakan Pembatalan dan Ubah Tanggal". Isinya dihitung DetailMenginap::kebijakan dari tanggal masuk dan
    pengaturan (batas batal H-1 pukul jam check-in, persen pengembalian, lama ubah tanggal); blade ini hanya menyusun kalimat.
    Kerangka modal dari x-modal-tamu.
--}}
@php
    $k = $kebijakan;
    $batal = $k['batal'];
    $ubah = $k['ubah'];
    $titik = 'mt-[7px] h-2 w-2 flex-none rounded-full';
    $judulBagian = 'm-0 flex items-center gap-2.5 text-[15px] font-bold text-ink-900';
    // Nominal uang muka belum diketahui (daftar kamar): kalimat tanpa nominal
    $nominal = $k['uangMuka'] ? ' <strong>'.e($k['uangMuka']).'</strong>' : '';
@endphp
<x-modal-tamu :id="$id" judul="Kebijakan Pembatalan dan Ubah Tanggal" acara="buka-kebijakan" :data-modal-kebijakan="$id">
    <section data-kebijakan-batal>
        <h3 class="{{ $judulBagian }}"><x-tamu.ikon nama="antar" ukuran="20" class="text-ink-500" />Kebijakan pembatalan berlaku</h3>
        <p class="mb-0 mt-2">Pesanan dapat dibatalkan melalui halaman status reservasi. Alasan pembatalan wajib diisi.</p>
        @if ($k['umum'] ?? false)
            <p class="mb-0 mt-2 text-ink-500" data-kebijakan-umum>Batas dihitung dari tanggal check-in: H-1 berarti satu hari sebelum tanggal check-in.</p>
        @endif
        <ul class="m-0 mt-3 flex list-none flex-col gap-2.5 rounded-lg bg-cream-100 px-4 py-3.5" role="list">
            @if ($batal['lewat'])
                <li class="flex gap-2.5" data-batal-hangus><span class="{{ $titik }} bg-status-dirty" aria-hidden="true"></span>
                    <span>Pesanan ini sudah melewati batas pembatalan gratis. Bila dibatalkan, uang muka{!! $nominal !!} hangus.</span></li>
            @else
                <li class="flex gap-2.5" data-batal-kembali><span class="{{ $titik }} bg-status-available" aria-hidden="true"></span>
                    <span>{{ $batal['gratis'] ? 'Pembatalan gratis sebelum' : 'Batal sebelum' }} <strong>{{ $batal['waktu'] }}</strong>. Uang muka{!! $nominal !!} dikembalikan {{ $batal['persen'] }}%.</span></li>
                <li class="flex gap-2.5" data-batal-hangus><span class="{{ $titik }} bg-status-dirty" aria-hidden="true"></span>
                    <span>Setelah <strong>{{ $batal['waktu'] }}</strong> atau tidak datang, uang muka{!! $nominal !!} hangus.</span></li>
            @endif
        </ul>
    </section>

    <section class="mt-6" data-kebijakan-ubah>
        <h3 class="{{ $judulBagian }}"><x-tamu.ikon nama="antar" ukuran="20" class="text-ink-500" />{{ $k['barisUbah'] }}</h3>
        <ul class="m-0 mt-2 flex list-disc flex-col gap-1.5 pl-5 marker:text-ink-500">
            @if ($ubah['sudah'])
                <li>Tanggal pesanan ini sudah diubah satu kali. Perubahan berikutnya melalui Front Office di {{ $k['telepon'] }}.</li>
            @elseif ($ubah['lewat'])
                <li>Batas perubahan tanggal oleh tamu ({{ $ubah['waktu'] }}) sudah lewat. Perubahan tanggal melalui Front Office di {{ $k['telepon'] }}.</li>
            @else
                <li>Perubahan tanggal dapat dilakukan satu kali, paling lambat <strong>{{ $ubah['waktu'] }}</strong>.</li>
                <li>Tanggal baru paling lama {{ $ubah['maksHari'] }} hari dari tanggal check-in awal.</li>
                {{-- ReservasiService::ubahReservasi: tipe yang sama tetap memakai harga saat memesan; nota disusun ulang, sisanya dibayar saat check-out --}}
                <li>Jumlah malam tidak boleh berkurang. Harga kamar per malam tetap seperti saat memesan; bila jumlah malam bertambah, tambahannya masuk ke sisa tagihan yang dibayar saat check-out.</li>
            @endif
            <li>Perubahan tipe kamar atau jumlah tamu dilakukan melalui Front Office.</li>
            @unless ($ubah['sudah'] || $ubah['lewat'])
                <li>Cara mengubah: buka halaman status reservasi dari tautan di email atau WhatsApp, lalu pilih Ubah tanggal.</li>
            @endunless
        </ul>
    </section>
</x-modal-tamu>
