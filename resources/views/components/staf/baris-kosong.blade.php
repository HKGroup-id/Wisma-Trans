@props(['kolom', 'teks' => null, 'jarak' => 'py-16'])
{{-- Baris "Tidak ada …" tabel staf. Pesannya selebar area tabel yang terlihat (100cqw dari pembungkus geser ber-@container)
     dan menempel di kiri, jadi tetap di tengah layar walau tabel lebar digeser ke samping. Bila tabel muat, sama dengan
     sel biasa yang rata tengah. Di tabel kartu HP (.wt-tabel-kartu) kembali selebar kartu seperti sebelumnya.
     Atribut lain (x-show, x-cloak, data-*) dipasang di <tr>. --}}
<tr {{ $attributes }}>
    <td colspan="{{ $kolom }}" class="wt-td p-0">
        <div class="sticky left-0 w-[100cqw] {{ $jarak }} text-center text-sm text-ink-500 max-md:in-[.wt-tabel-kartu]:static max-md:in-[.wt-tabel-kartu]:w-auto max-md:in-[.wt-tabel-kartu]:py-0">{{ $teks ?? $slot }}</div>
    </td>
</tr>
