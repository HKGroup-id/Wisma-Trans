@php
    $ubah = $unit !== null;
    $judul = $ubah ? 'Ubah unit '.$unit->unit_label : 'Tambah unit fasilitas';
    $isian = 'wt-input wt-isian';
    $lantaiKamar = $kamar->mapWithKeys(fn ($k) => [$k->id => 'Lantai '.$k->floor]);
@endphp
<x-layouts.staf :title="$judul" grup="Data Master" :induk="['Unit Fasilitas', route('staf.unit-fasilitas.index')]">
<x-staf.halaman-form :judul="$judul" subjudul="Unit di kamar otomatis masuk area lantai kamarnya (kamar 201 → Lantai 2), sehingga tercakup jadwal perawatan rutin lantai itu."
                     :url-kembali="route('staf.unit-fasilitas.index')" :url-simpan="$ubah ? route('staf.unit-fasilitas.update', $unit) : route('staf.unit-fasilitas.store')"
                     :metode="$ubah ? 'PUT' : 'POST'" :isi="$isi" :label-simpan="$ubah ? 'Simpan perubahan' : 'Simpan'">
    <x-staf.kartu-form judul="Unit">
        <x-staf.baris-form nama="facility_id" label="Fasilitas" wajib bantuan="Jenis fasilitas unit ini." tag="div">
            <x-staf.pilih name="facility_id" model="isi.facility_id" x-on:change="hapus('facility_id')" galat="pesan('facility_id')" label="Fasilitas"
                          :pilihan="$fasilitas->pluck('name', 'id')->all()" wajib />
        </x-staf.baris-form>
        <x-staf.baris-form nama="unit_label" label="Label unit" wajib bantuan="Harus unik, misalnya AC-101 untuk AC di kamar 101.">
            <input type="text" id="isian-unit_label" name="unit_label" x-model="isi.unit_label" @input="hapus('unit_label')" maxlength="50" placeholder="Contoh: AC-101"
                   aria-required="true" class="{{ $isian }}" :class="pesan('unit_label') && 'is-invalid'">
        </x-staf.baris-form>
        <x-staf.baris-form nama="installed_at" label="Tanggal pasang" bantuan="Opsional, untuk riwayat perawatan.">
            <x-input-tanggal id="isian-installed_at" name="installed_at" x-model="isi.installed_at" @input="hapus('installed_at')" :value="$isi['installed_at']" :max="now()->toDateString()"
                             kosong label="Tanggal pasang" kelas-isian="wt-isian" />
        </x-staf.baris-form>
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Lokasi">
        <x-staf.baris-form nama="room_id" label="Kamar" bantuan="Pilih kamar bila unit berada di dalam kamar." tag="div">
            <x-staf.pilih name="room_id" model="isi.room_id" x-on:change="hapus('room_id')" galat="pesan('room_id')" label="Kamar"
                          :pilihan="['' => 'Bukan di kamar'] + $kamar->mapWithKeys(fn ($k) => [$k->id => 'Kamar '.$k->room_number])->all()" />
        </x-staf.baris-form>
        {{-- Unit di kamar: area mengikuti lantai kamar dan tidak bisa diketik --}}
        <div x-data="{ lantai: @js($lantaiKamar) }" x-effect="if (isi.room_id) isi.area_label = lantai[isi.room_id] ?? isi.area_label">
            <x-staf.baris-form nama="area_label" label="Area" wajib bantuan="Mengikuti lantai kamar bila unit di kamar.">
                <input type="text" id="isian-area_label" name="area_label" x-model="isi.area_label" @input="hapus('area_label')" maxlength="50" placeholder="Contoh: Aula"
                       aria-required="true" class="{{ $isian }} read-only:bg-cream-100 read-only:text-ink-500" :readonly="!!isi.room_id" :class="pesan('area_label') && 'is-invalid'">
            </x-staf.baris-form>
        </div>
    </x-staf.kartu-form>
</x-staf.halaman-form>
</x-layouts.staf>
