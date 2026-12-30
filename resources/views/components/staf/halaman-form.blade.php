@props([
    'judul',                 // "Ubah Standard Room" / "Tambah tipe kamar"
    'subjudul' => null,
    'urlKembali',            // daftar data
    'urlSimpan',
    'metode' => 'POST',      // POST (tambah) atau PUT (ubah)
    'isi' => [],             // nilai awal isian (Alpine isi.*)
    'labelSimpan' => 'Simpan',
])
{{--
    Halaman formulir data master (pengganti panel untuk formulir lebih dari 3 isian): judul, kartu isian, dan bilah aksi
    yang menempel di bawah. Logika Alpine halamanMaster (partials/staf-skrip): kirim lewat fetch, galat 422 di bawah isian
    (gulir ke isian pertama yang salah), galeri foto, dan konfirmasi "Perubahan belum disimpan" saat Batal atau meninggalkan halaman.
--}}
<div x-data="halamanMaster(@js(['kosong' => $isi, 'urlSimpan' => $urlSimpan, 'metode' => $metode, 'urlKembali' => $urlKembali]))"
     class="-m-4 min-h-[calc(100dvh-64px)] bg-[#FAF7F2] p-4 text-[#2B211A] sm:-m-6 sm:p-6" data-halaman-form>
    <div class="mx-auto max-w-[920px]">
        <a href="{{ $urlKembali }}" @click.prevent="tinggalkan($el.href)" data-kembali-daftar
           class="inline-flex min-h-9 items-center gap-1.5 text-[13px] pointer-coarse:min-h-11 font-medium text-clay-600 hover:text-clay-500 hover:no-underline">
            <span aria-hidden="true">←</span> Kembali ke daftar
        </a>
        <h2 class="m-0 mt-1 font-sans text-2xl font-semibold normal-case tracking-normal text-[#2B211A]">{{ $judul }}</h2>
        @if ($subjudul)
            <p class="m-0 mt-1 text-[13px] text-[#8C7764]">{{ $subjudul }}</p>
        @endif

        <form x-ref="panel" action="{{ $urlSimpan }}" method="POST" enctype="multipart/form-data" @submit.prevent="kirim($el)" novalidate class="mt-6">
            @csrf
            <input type="hidden" name="_halaman" value="1">
            <div class="flex flex-col gap-6">
                {{ $slot }}
            </div>

            {{-- Bilah aksi menempel di bawah; di ponsel selebar penuh --}}
            <div class="sticky bottom-0 z-30 -mx-4 mt-6 flex items-center gap-3 border-t border-[#EEE6DA] bg-white/95 px-4 pt-3 pb-[max(12px,env(safe-area-inset-bottom))] backdrop-blur sm:mx-0 sm:rounded-2xl sm:border sm:px-5 sm:pb-3"
                 data-bilah-aksi>
                <span x-show="berubah" x-cloak class="min-w-0 flex-1 text-[12.5px] font-medium text-clay-600 max-sm:hidden">Perubahan belum disimpan</span>
                <span x-show="!berubah" class="min-w-0 flex-1 max-sm:hidden"></span>
                <button type="button" @click="batal()" :disabled="proses"
                        class="inline-flex h-11 flex-none items-center rounded-xl border border-[#E5DACB] bg-white px-5 text-[13.5px] font-medium text-[#2B211A] hover:bg-[#F5F0E8] disabled:opacity-50 max-sm:flex-1 max-sm:justify-center">Batal</button>
                <button type="submit" :disabled="proses" data-tombol-simpan
                        class="inline-flex h-11 flex-none items-center whitespace-nowrap rounded-xl border-0 bg-[#2B211A] px-6 text-[13.5px] font-semibold text-[#FAF7F2] hover:bg-[#3D3027] disabled:cursor-wait disabled:opacity-60 max-sm:flex-1 max-sm:justify-center">
                    <span x-text="proses ? 'Menyimpan…' : @js($labelSimpan)">{{ $labelSimpan }}</span>
                </button>
            </div>
        </form>
    </div>
</div>
