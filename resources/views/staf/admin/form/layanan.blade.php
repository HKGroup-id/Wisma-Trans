@php
    use App\Models\Service;

    $ubah = $layanan !== null;
    $judul = $ubah ? 'Ubah '.$layanan->name : 'Tambah layanan atau menu';
    $isian = 'wt-input wt-isian';
@endphp
<x-layouts.staf :title="$judul" grup="Data Master" :induk="['Layanan dan Menu', route('staf.layanan.index')]">
<x-staf.halaman-form :judul="$judul" subjudul="Mengubah harga tidak mengubah pesanan lama karena harga disalin saat transaksi."
                     :url-kembali="route('staf.layanan.index')" :url-simpan="$ubah ? route('staf.layanan.update', $layanan) : route('staf.layanan.store')"
                     :metode="$ubah ? 'PUT' : 'POST'" :isi="$isi" :label-simpan="$ubah ? 'Simpan perubahan' : 'Simpan'">
    <datalist id="daftar-kelompok">@foreach ($kelompok as $k)<option value="{{ $k }}">@endforeach</datalist>
    <datalist id="daftar-satuan">@foreach ($satuan as $k)<option value="{{ $k }}">@endforeach</datalist>

    <x-staf.kartu-form judul="Informasi dasar">
        <x-staf.baris-form nama="code" label="Kode" wajib bantuan="Kode unik, misalnya FNB01.">
            <input type="text" id="isian-code" name="code" x-model="isi.code" @input="hapus('code')" maxlength="20" placeholder="FNB01" aria-required="true" class="{{ $isian }} uppercase" :class="pesan('code') && 'is-invalid'">
        </x-staf.baris-form>
        <x-staf.baris-form nama="name" label="Nama" wajib bantuan="Nama yang tampil di menu tamu dan kasir.">
            <input type="text" id="isian-name" name="name" x-model="isi.name" @input="hapus('name')" maxlength="100" aria-required="true" class="{{ $isian }}" :class="pesan('name') && 'is-invalid'">
        </x-staf.baris-form>
        <x-staf.baris-form nama="description" label="Deskripsi" bantuan="Opsional, satu atau dua kalimat." lebar>
            <textarea id="isian-description" name="description" x-model="isi.description" @input="hapus('description')" rows="2" maxlength="255" class="{{ $isian }}" :class="pesan('description') && 'is-invalid'"></textarea>
        </x-staf.baris-form>
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Kategori dan kelompok">
        <x-staf.baris-form nama="category" label="Kategori" wajib bantuan="Makanan dan minuman, laundry, atau perlengkapan." tag="div">
            <x-staf.pilih name="category" model="isi.category" x-on:change="hapus('category')" galat="pesan('category')" label="Kategori" :pilihan="Service::CATEGORIES" wajib />
        </x-staf.baris-form>
        <x-staf.baris-form nama="department" label="Bagian yang mengerjakan" wajib bantuan="Pesanan masuk ke papan bagian ini." tag="div">
            <x-staf.pilih name="department" model="isi.department" x-on:change="hapus('department')" galat="pesan('department')" label="Bagian yang mengerjakan" :pilihan="Service::DEPARTMENTS" wajib />
        </x-staf.baris-form>
        {{-- Makanan & minuman: pilih dari kelompok yang ada, atau tulis kelompok baru --}}
        <x-staf.baris-form nama="menu_group" label="Kelompok menu" bantuan="Judul kelompok di menu, misalnya Nasi dan Mi." tag="div">
            <template x-if="isi.category === 'fnb' && !isi.grupBaru">
                <div>
                    <x-staf.pilih name="menu_group" model="isi.menu_group" x-on:change="hapus('menu_group')" galat="pesan('menu_group')" label="Kelompok menu"
                                  :pilihan="['' => 'Pilih kelompok'] + $grupMenu" />
                    <button type="button" @click="isi.grupBaru = true; isi.menu_group = ''; $nextTick(() => $refs.panel.querySelector('input[name=menu_group]')?.focus())"
                            class="wt-sentuh mt-1.5 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 sm:text-xs hover:text-clay-500">+ Kelompok baru</button>
                </div>
            </template>
            <template x-if="isi.category !== 'fnb' || isi.grupBaru">
                <div>
                    <input type="text" name="menu_group" list="daftar-kelompok" x-model="isi.menu_group" @input="hapus('menu_group')" maxlength="50" placeholder="Nama kelompok baru" class="{{ $isian }}" :class="pesan('menu_group') && 'is-invalid'">
                    <button type="button" x-show="isi.category === 'fnb'" @click="isi.grupBaru = false; isi.menu_group = ''"
                            class="mt-1.5 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 sm:text-xs hover:text-clay-500">Pilih dari daftar</button>
                </div>
            </template>
        </x-staf.baris-form>
        <x-staf.baris-form nama="unit" label="Satuan" wajib bantuan="Misalnya porsi, gelas, kg, atau malam.">
            <input type="text" id="isian-unit" name="unit" list="daftar-satuan" x-model="isi.unit" @input="hapus('unit')" maxlength="20" placeholder="porsi" aria-required="true" class="{{ $isian }}" :class="pesan('unit') && 'is-invalid'">
        </x-staf.baris-form>
        @if ($adaRekomendasi)
            {{-- Rekomendasi chef: hanya menu makanan & minuman (server mengabaikannya untuk kategori lain) --}}
            <div x-show="isi.category === 'fnb'" data-isian-rekomendasi>
                <x-staf.baris-form nama="is_recommended" label="Rekomendasi chef" bantuan="Tampil di bagian Rekomendasi Chef halaman Resto, tetap juga di kelompok aslinya." tag="div">
                    <label class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-xl border border-[#E5DACB] bg-white px-3.5 has-[:checked]:border-clay-500 has-[:checked]:bg-[rgba(181,113,74,.06)]">
                        <input type="checkbox" name="is_recommended" value="1" x-model="isi.is_recommended" class="h-4 w-4 flex-none accent-clay-500">
                        <span class="flex items-center gap-1.5 text-sm font-medium text-ink-900"><x-staf.ikon nama="topi-chef" ukuran="15" class="text-clay-600" /> Tampilkan sebagai rekomendasi</span>
                    </label>
                </x-staf.baris-form>
            </div>
        @endif
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Harga dan foto">
        <x-staf.baris-form nama="price" label="Harga" bantuan="Kosongkan bila harga sesuai ukuran, misalnya menu ikan. Harga diisi staf di kasir.">
            <div class="relative">
                <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[13px] text-[#8C7764]">Rp</span>
                <input type="number" id="isian-price" name="price" x-model="isi.price" @input="hapus('price')" min="0" step="500" placeholder="Sesuai ukuran"
                       class="{{ $isian }} wt-tanpa-putar pl-10 tabular-nums" :class="pesan('price') && 'is-invalid'">
            </div>
        </x-staf.baris-form>
        <x-staf.baris-form nama="foto" label="Foto" bantuan="Tampil di menu tamu. JPG, PNG, atau WEBP, maksimal 4 MB." tag="div">
            <div class="flex items-center gap-3">
                <div class="flex h-20 w-20 flex-none items-center justify-center overflow-hidden rounded-xl border border-[#E5DACB] bg-cream-200 text-ink-500">
                    <template x-if="isi.fotoBaru || (isi.fotoUrl && !isi.hapus_foto)"><img :src="isi.fotoBaru || isi.fotoUrl" alt="" class="h-full w-full object-cover"></template>
                    <template x-if="!(isi.fotoBaru || (isi.fotoUrl && !isi.hapus_foto))"><x-staf.ikon nama="foto" ukuran="20" /></template>
                </div>
                <div class="flex flex-col items-start gap-2">
                    <label class="wt-btn-sm cursor-pointer">
                        <span x-text="isi.fotoBaru || (isi.fotoUrl && !isi.hapus_foto) ? 'Ganti foto' : 'Pilih foto'"></span>
                        <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" class="sr-only"
                               @change="const f = $event.target.files[0]; isi.fotoBaru = f ? URL.createObjectURL(f) : null; isi.hapus_foto = false; hapus('foto')">
                    </label>
                    <button type="button" x-show="isi.fotoBaru || (isi.fotoUrl && !isi.hapus_foto)"
                            @click="isi.fotoBaru = null; isi.hapus_foto = true; $refs.panel.querySelector('input[name=foto]').value = ''"
                            class="border-0 bg-transparent p-0 text-xs text-clay-600">Hapus foto</button>
                </div>
            </div>
            <input type="hidden" name="hapus_foto" :value="isi.hapus_foto ? 1 : 0">
        </x-staf.baris-form>
    </x-staf.kartu-form>
</x-staf.halaman-form>
</x-layouts.staf>
