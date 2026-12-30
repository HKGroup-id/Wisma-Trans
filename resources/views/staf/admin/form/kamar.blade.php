@php
    use App\Models\Room;

    $ubah = $kamar !== null;
    $judul = $ubah ? 'Ubah Kamar '.$kamar->room_number : 'Tambah kamar';
    $isian = 'wt-input wt-isian';
@endphp
<x-layouts.staf :title="$judul" grup="Data Master" :induk="['Kamar', route('staf.kamar.index')]">
<x-staf.halaman-form :judul="$judul" subjudul="Status kamar diganti oleh Front Office dan Housekeeping di Papan Status Kamar, bukan dari halaman ini."
                     :url-kembali="route('staf.kamar.index')" :url-simpan="$ubah ? route('staf.kamar.update', $kamar) : route('staf.kamar.store')"
                     :metode="$ubah ? 'PUT' : 'POST'" :isi="$isi" :label-simpan="$ubah ? 'Simpan perubahan' : 'Simpan'">
    <x-staf.kartu-form judul="Informasi kamar" keterangan="{{ $ubah ? 'Nomor dan lantai kamar.' : 'Kamar baru berstatus Siap; status selanjutnya diganti di Papan Status Kamar.' }}">
        <x-staf.baris-form nama="room_number" label="Nomor kamar" wajib bantuan="Nomor yang tertera di pintu kamar.">
            <input type="text" id="isian-room_number" name="room_number" x-model="isi.room_number" maxlength="10" placeholder="Contoh: 101" autocapitalize="characters"
                   @input="isi.room_number = isi.room_number.toUpperCase(); hapus('room_number');
                           if (!sedangUbah && !isi.lantaiManual) { const d = isi.room_number.match(/^[1-9]/); isi.floor = d ? d[0] : ''; }"
                   aria-required="true" class="{{ $isian }} uppercase" :class="pesan('room_number') && 'is-invalid'">
        </x-staf.baris-form>
        <x-staf.baris-form nama="floor" label="Lantai" wajib bantuan="{{ $ubah ? 'Lantai tempat kamar berada.' : 'Terisi otomatis dari digit pertama nomor kamar.' }}">
            <input type="number" id="isian-floor" name="floor" x-model="isi.floor" @input="isi.lantaiManual = true; hapus('floor')" min="1" max="10"
                   aria-required="true" class="{{ $isian }} wt-tanpa-putar tabular-nums" :class="pesan('floor') && 'is-invalid'">
        </x-staf.baris-form>
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Tipe dan kasur">
        <x-staf.baris-form nama="room_type_id" label="Tipe kamar" wajib bantuan="Menentukan harga dan kapasitas kamar." tag="div">
            <x-staf.pilih name="room_type_id" model="isi.room_type_id" x-on:change="hapus('room_type_id')" galat="pesan('room_type_id')" label="Tipe kamar"
                          :pilihan="$tipe->mapWithKeys(fn ($t) => [$t->id => $t->name.' ('.$t->code.')'])->all()" wajib />
        </x-staf.baris-form>
        <x-staf.baris-form nama="bed_type" label="Jenis kasur" wajib bantuan="Tamu memilih jenis kasur saat memesan." lebar tag="div">
            <div class="flex flex-wrap gap-2" role="radiogroup" aria-label="Jenis kasur" aria-required="true">
                @foreach (Room::BED_TYPES as $nilai => $label)
                    <label class="inline-flex min-h-10 pointer-coarse:min-h-11 cursor-pointer items-center rounded-xl border border-[#E5DACB] bg-white px-3.5 text-[13px] has-[:checked]:border-brown-800 has-[:checked]:bg-brown-800 has-[:checked]:text-cream-150">
                        <input type="radio" name="bed_type" value="{{ $nilai }}" x-model="isi.bed_type" @change="hapus('bed_type')" aria-required="true" class="sr-only">{{ $label }}
                    </label>
                @endforeach
            </div>
        </x-staf.baris-form>
        <x-staf.baris-form nama="area_m2" label="Luas (m²)" bantuan="Termasuk kamar mandi. Opsional, kelipatan 0,5.">
            <input type="text" id="isian-area_m2" name="area_m2" x-model="isi.area_m2" @input="hapus('area_m2')" inputmode="decimal" maxlength="6" placeholder="Contoh: 22,5"
                   class="{{ $isian }} tabular-nums" :class="pesan('area_m2') && 'is-invalid'">
        </x-staf.baris-form>
    </x-staf.kartu-form>
</x-staf.halaman-form>
</x-layouts.staf>
