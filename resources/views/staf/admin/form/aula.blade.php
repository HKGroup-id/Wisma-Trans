@php
    $ubah = $aula !== null;
    $judul = $ubah ? 'Ubah '.$aula->name : 'Tambah aula';
    $isian = 'wt-input wt-isian';
@endphp
<x-layouts.staf :title="$judul" grup="Data Master" :induk="['Aula', route('staf.aula.index')]">
<x-staf.halaman-form :judul="$judul" subjudul="Tarif aula tidak ditampilkan kepada tamu. Harga disepakati saat pengajuan sewa diproses."
                     :url-kembali="route('staf.aula.index')" :url-simpan="$ubah ? route('staf.aula.update', $aula) : route('staf.aula.store')"
                     :metode="$ubah ? 'PUT' : 'POST'" :isi="$isi" :label-simpan="$ubah ? 'Simpan perubahan' : 'Simpan'">
    <x-staf.kartu-form judul="Informasi aula">
        <x-staf.baris-form nama="name" label="Nama" wajib bantuan="Nama ruangan yang tampil di halaman Aula.">
            <input type="text" id="isian-name" name="name" x-model="isi.name" @input="hapus('name')" maxlength="80" aria-required="true" class="{{ $isian }}" :class="pesan('name') && 'is-invalid'">
        </x-staf.baris-form>
        <x-staf.baris-form nama="capacity" label="Kapasitas" wajib bantuan="Jumlah peserta paling banyak.">
            <div class="relative">
                <input type="number" id="isian-capacity" name="capacity" x-model="isi.capacity" @input="hapus('capacity')" min="1" max="5000" aria-required="true"
                       class="{{ $isian }} wt-tanpa-putar pr-16 tabular-nums" :class="pesan('capacity') && 'is-invalid'">
                <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-[13px] text-[#8C7764]">orang</span>
            </div>
        </x-staf.baris-form>
        <x-staf.baris-form nama="description" label="Deskripsi" bantuan="Kegunaan ruangan dan fasilitasnya." lebar>
            <textarea id="isian-description" name="description" x-model="isi.description" @input="hapus('description')" rows="4" maxlength="2000"
                      placeholder="Contoh: Ruang serbaguna untuk rapat, pelatihan, dan acara keluarga." class="{{ $isian }}" :class="pesan('description') && 'is-invalid'"></textarea>
        </x-staf.baris-form>
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Foto" keterangan="Foto pertama menjadi foto utama di halaman Aula.">
        <div class="px-5 py-4 sm:px-6" data-baris="foto"><x-staf.galeri /></div>
    </x-staf.kartu-form>
</x-staf.halaman-form>
</x-layouts.staf>
