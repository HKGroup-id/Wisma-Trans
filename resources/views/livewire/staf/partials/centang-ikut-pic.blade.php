{{-- Verifikasi instansi dari sebuah pengajuan: PIC pengajuan itu ikut dikonfirmasi dengan catatan yang sama (bawaan tercentang).
     Variabel: $nama (nama PIC), $untuk (id reservasi asal tombol), $verifikasiReservasiId. --}}
@if ($nama && $verifikasiReservasiId === $untuk)
    <label class="mt-2 flex items-start gap-2 text-[13px] text-ink-900">
        <input type="checkbox" wire:model.live="ikutKonfirmasiPic" class="mt-0.5 accent-brown-800" data-ikut-konfirmasi-pic>
        <span>Pastikan juga {{ $nama }} pegawai instansi ini</span>
    </label>
@endif
