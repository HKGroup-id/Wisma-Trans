@php
    $ubah = $tipe !== null;
    $judul = $ubah ? 'Ubah '.$tipe->name : 'Tambah tipe kamar';
    $isian = 'wt-input wt-isian';
@endphp
<x-layouts.staf :title="$judul" grup="Data Master" :induk="['Tipe Kamar', route('staf.tipe-kamar.index')]">
<x-staf.halaman-form :judul="$judul" subjudul="Harga baru hanya berlaku untuk reservasi berikutnya; reservasi yang sudah dibuat tetap memakai harga saat dipesan."
                     :url-kembali="route('staf.tipe-kamar.index')" :url-simpan="$ubah ? route('staf.tipe-kamar.update', $tipe) : route('staf.tipe-kamar.store')"
                     :metode="$ubah ? 'PUT' : 'POST'" :isi="$isi" :label-simpan="$ubah ? 'Simpan perubahan' : 'Simpan'">
    <x-staf.kartu-form judul="Informasi dasar" keterangan="Kode dan nama yang tampil di seluruh panel dan halaman tamu.">
        <x-staf.baris-form nama="code" label="Kode" wajib bantuan="Singkatan unik, misalnya DLX.">
            <input type="text" id="isian-code" name="code" x-model="isi.code" @input="isi.code = isi.code.toUpperCase(); hapus('code')" maxlength="20" placeholder="DLX" autocapitalize="characters"
                   aria-required="true" class="{{ $isian }} uppercase" :class="pesan('code') && 'is-invalid'">
        </x-staf.baris-form>
        <x-staf.baris-form nama="name" label="Nama" wajib bantuan="Nama tipe yang dilihat tamu.">
            <input type="text" id="isian-name" name="name" x-model="isi.name" @input="hapus('name')" maxlength="50" placeholder="Deluxe Room" aria-required="true" class="{{ $isian }}" :class="pesan('name') && 'is-invalid'">
        </x-staf.baris-form>
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Harga dan kapasitas">
        <x-staf.baris-form nama="base_price" label="Harga per malam" wajib bantuan="Harga dasar satu kamar untuk satu malam.">
            {{-- Tampil dengan pemisah ribuan; yang dikirim hanya angkanya --}}
            <div class="relative">
                <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[13px] text-[#8C7764]">Rp</span>
                <input type="hidden" name="base_price" :value="isi.base_price">
                <input type="text" id="isian-base_price" inputmode="numeric" maxlength="11" placeholder="360.000" aria-required="true" class="{{ $isian }} pl-10 tabular-nums" :class="pesan('base_price') && 'is-invalid'"
                       :value="isi.base_price === '' ? '' : Number(isi.base_price).toLocaleString('id-ID')"
                       @input="isi.base_price = $event.target.value.replace(/\D/g, '').replace(/^0+(?=\d)/, ''); $event.target.value = isi.base_price === '' ? '' : Number(isi.base_price).toLocaleString('id-ID'); hapus('base_price')">
            </div>
        </x-staf.baris-form>
        <x-staf.baris-form nama="max_capacity" label="Kapasitas" wajib bantuan="Jumlah tamu paling banyak dalam satu kamar.">
            <div class="relative">
                <input type="number" id="isian-max_capacity" name="max_capacity" x-model="isi.max_capacity" @input="hapus('max_capacity')" min="1" max="10" aria-required="true"
                       class="{{ $isian }} wt-tanpa-putar pr-16 tabular-nums" :class="pesan('max_capacity') && 'is-invalid'">
                <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-[13px] text-[#8C7764]">orang</span>
            </div>
        </x-staf.baris-form>
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Fasilitas kamar" keterangan="Hanya fasilitas kategori kamar. Fasilitas umum (misalnya WiFi) yang sudah tercatat tetap dipertahankan.">
        <x-staf.baris-form nama="fasilitas" label="Fasilitas di kamar" bantuan="Fasilitas baru ditambahkan di menu Fasilitas." lebar tag="div">
            <div class="flex flex-wrap gap-2">
                @foreach ($fasilitas as $f)
                    <label class="inline-flex min-h-10 pointer-coarse:min-h-11 cursor-pointer items-center rounded-xl border border-[#E5DACB] bg-white px-3.5 text-[13px] has-[:checked]:border-brown-800 has-[:checked]:bg-brown-800 has-[:checked]:text-cream-150">
                        <input type="checkbox" name="fasilitas[]" value="{{ $f->id }}" x-model="isi.fasilitas" class="sr-only">{{ $f->name }}
                    </label>
                @endforeach
            </div>
        </x-staf.baris-form>
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Deskripsi">
        <x-staf.baris-form nama="description" label="Deskripsi kamar" bantuan="Pisahkan paragraf dengan baris kosong. Paragraf pertama tampil di kartu daftar kamar; semua paragraf tampil di halaman detail kamar." lebar>
            <textarea id="isian-description" name="description" x-model="isi.description" @input="hapus('description')" rows="8" maxlength="2000" placeholder="Tampil di halaman detail kamar untuk tamu"
                      class="{{ $isian }}" :class="pesan('description') && 'is-invalid'"></textarea>
        </x-staf.baris-form>
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Foto" keterangan="Foto pertama menjadi foto utama di kartu daftar kamar.">
        <div class="px-5 py-4 sm:px-6" data-baris="foto"><x-staf.galeri :maks="null" /></div>
    </x-staf.kartu-form>
</x-staf.halaman-form>
</x-layouts.staf>
