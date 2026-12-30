@php
    $ubah = $pengguna !== null;
    $judul = $ubah ? 'Ubah '.$pengguna->name : 'Tambah pengguna';
    $isian = 'wt-input wt-isian';
@endphp
<x-layouts.staf :title="$judul" grup="Pengguna dan Akses" :induk="['Pengguna', route('staf.pengguna.index')]">
<x-staf.halaman-form :judul="$judul" subjudul="Akun staf untuk masuk ke panel. Peran menentukan menu yang terlihat."
                     :url-kembali="route('staf.pengguna.index')" :url-simpan="$ubah ? route('staf.pengguna.update', $pengguna) : route('staf.pengguna.store')"
                     :metode="$ubah ? 'PUT' : 'POST'" :isi="$isi" :label-simpan="$ubah ? 'Simpan perubahan' : 'Simpan'">
    <x-staf.kartu-form judul="Data diri">
        <x-staf.baris-form nama="name" label="Nama lengkap" wajib bantuan="Tampil di panel dan riwayat pekerjaan.">
            <input type="text" id="isian-name" name="name" x-model="isi.name" @input="hapus('name')" maxlength="100" autocomplete="off" aria-required="true" class="{{ $isian }}" :class="pesan('name') && 'is-invalid'">
        </x-staf.baris-form>
        <x-staf.baris-form nama="email" label="Email" wajib bantuan="Dipakai untuk masuk ke panel staf.">
            <input type="email" id="isian-email" name="email" x-model="isi.email" @input="hapus('email')" maxlength="150" autocomplete="off" placeholder="nama@wismatrans.id"
                   aria-required="true" class="{{ $isian }}" :class="pesan('email') && 'is-invalid'">
        </x-staf.baris-form>
        <x-staf.baris-form nama="phone" label="Nomor telepon" bantuan="Opsional, untuk notifikasi WhatsApp.">
            <input type="tel" id="isian-phone" name="phone" x-model="isi.phone" @input="hapus('phone')" autocomplete="off" placeholder="08xxxxxxxxxx" class="{{ $isian }}" :class="pesan('phone') && 'is-invalid'">
        </x-staf.baris-form>
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Peran">
        <x-staf.baris-form nama="peran" label="Peran (boleh lebih dari satu)" wajib bantuan="Staf yang merangkap peran melihat gabungan menu dari semua perannya." lebar tag="div">
            <div class="flex flex-wrap gap-2" role="group" aria-label="Peran" aria-required="true">
                @foreach ($peran as $r)
                    <label class="inline-flex min-h-10 pointer-coarse:min-h-11 cursor-pointer items-center rounded-xl border border-[#E5DACB] bg-white px-3.5 text-[13px] has-[:checked]:border-brown-800 has-[:checked]:bg-brown-800 has-[:checked]:text-cream-150">
                        <input type="checkbox" name="peran[]" value="{{ $r->id }}" x-model="isi.peran" @change="hapus('peran')" aria-required="true" class="sr-only">{{ $r->name }}
                    </label>
                @endforeach
            </div>
        </x-staf.baris-form>
    </x-staf.kartu-form>

    <x-staf.kartu-form judul="Kata sandi">
        <div x-data="{ lihat: false }">
            <x-staf.baris-form nama="password" label="Kata sandi" :wajib="! $ubah"
                               :bantuan="$ubah ? 'Kosongkan bila tidak diganti. Bila diisi, sampaikan kata sandi baru kepada staf yang bersangkutan.' : 'Minimal 8 karakter. Sampaikan kata sandi awal ini kepada staf yang bersangkutan.'">
                <span class="relative block">
                    <input :type="lihat ? 'text' : 'password'" type="password" id="isian-password" name="password" x-model="isi.password" @input="hapus('password')" autocomplete="new-password" @if (! $ubah) aria-required="true" @endif
                           placeholder="{{ $ubah ? 'Kosongkan bila tidak diganti' : 'Minimal 8 karakter' }}" class="{{ $isian }} pr-11" :class="pesan('password') && 'is-invalid'">
                    <button type="button" @click="lihat = !lihat" :aria-label="lihat ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                            class="absolute right-1 top-1/2 flex h-10 w-10 pointer-coarse:right-0 pointer-coarse:h-11 pointer-coarse:w-11 -translate-y-1/2 items-center justify-center border-0 bg-transparent p-0">
                        <img x-show="!lihat" src="{{ asset('ds/icons/eye-muted.svg') }}" alt="" width="16" height="16">
                        <img x-show="lihat" x-cloak src="{{ asset('ds/icons/eye-off-muted.svg') }}" alt="" width="16" height="16">
                    </button>
                </span>
            </x-staf.baris-form>
        </div>
    </x-staf.kartu-form>
</x-staf.halaman-form>
</x-layouts.staf>
