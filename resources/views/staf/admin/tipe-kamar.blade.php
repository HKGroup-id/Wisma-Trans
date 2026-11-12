@php
    use App\Http\Controllers\Staf\Admin\MasterController;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $baris = $tipe->values()->map(fn ($t) => [
        'nama' => $t->name,
        'cari' => implode(' ', [$t->code, $t->name, $t->facilities->pluck('name')->join(' ')]),
        'isi' => [
            'code' => $t->code, 'name' => $t->name, 'description' => $t->description ?? '',
            'base_price' => (int) $t->base_price, 'max_capacity' => $t->max_capacity,
            'fasilitas' => $t->facilities->pluck('id')->map(fn ($id) => (string) $id)->values(),
            'foto' => array_map(fn ($f) => $f + ['jenis' => 'lama'], MasterController::daftarFoto($t->photos)),
        ],
        'url' => route('staf.tipe-kamar.update', $t),
        'urlHapus' => route('staf.tipe-kamar.destroy', $t),
        'judulHapus' => "Hapus tipe kamar {$t->name}?",
        'pesanHapus' => "Tipe kamar {$t->name} beserta fotonya akan dihapus permanen.",
        'tolakHapus' => match (true) {
            $t->kamar_aktif_count > 0 => "Tipe kamar ini masih dipakai oleh {$t->kamar_aktif_count} kamar. Pindahkan atau nonaktifkan kamarnya dulu.",
            $t->rooms_count > 0 => "Tipe kamar ini masih tercatat pada {$t->rooms_count} kamar nonaktif. Pindahkan kamarnya ke tipe lain dulu.",
            default => null,
        },
    ]);
    $kosong = ['code' => '', 'name' => '', 'description' => '', 'base_price' => '', 'max_capacity' => 2, 'fasilitas' => [], 'foto' => []];
@endphp

<x-layouts.staf title="Tipe Kamar">
<div x-data="dataMaster(@js(['baris' => $baris, 'kosong' => $kosong, 'urlSimpan' => route('staf.tipe-kamar.store')]))">
    <x-staf.toolbar tambah="Tambah tipe kamar" cari="Cari kode, nama, atau fasilitas" :url-tambah="route('staf.tipe-kamar.create')" />

    <div class="wt-card overflow-x-auto">
        <table class="w-full min-w-[960px] border-collapse">
            <thead>
                <tr>
                    <th class="wt-th">Foto</th>
                    <th class="wt-th">Kode</th>
                    <th class="wt-th">Nama</th>
                    <th class="wt-th text-right">Harga per malam</th>
                    <th class="wt-th">Kapasitas</th>
                    <th class="wt-th">Kamar aktif</th>
                    <th class="wt-th">Fasilitas</th>
                    <th class="wt-th"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($tipe->values() as $i => $t)
                    @php $jumlahFoto = count($t->photos ?? []); @endphp
                    <tr x-show="cocok(baris[{{ $i }}])" @class(['hover:bg-row-hover', 'wt-baru' => (string) session('sorot') === (string) $t->id]) @if ((string) session('sorot') === (string) $t->id) data-disorot x-init="$el.scrollIntoView({ block: 'center' })" @endif>
                        <td class="wt-td">
                            <div class="relative h-11 w-16 overflow-hidden rounded bg-cream-200">
                                <img src="{{ $t->main_photo_url }}" alt="Foto utama {{ $t->name }}" class="h-full w-full object-cover" loading="lazy">
                            </div>
                            <div class="mt-1 text-[11px] text-ink-500">{{ $jumlahFoto }} foto</div>
                        </td>
                        <td class="wt-td font-semibold">{{ $t->code }}</td>
                        <td class="wt-td">{{ $t->name }}</td>
                        <td class="wt-td text-right tabular-nums">{{ $rp($t->base_price) }}</td>
                        <td class="wt-td">{{ $t->max_capacity }} orang</td>
                        <td class="wt-td tabular-nums">
                            {{ $t->kamar_aktif_count }}
                            @if ($t->rooms_count > $t->kamar_aktif_count)<span class="text-[11px] text-ink-500">(+{{ $t->rooms_count - $t->kamar_aktif_count }} nonaktif)</span>@endif
                        </td>
                        <td class="wt-td">
                            <div class="flex max-w-[260px] flex-wrap gap-1">
                                @forelse ($t->facilities->sortBy('name') as $f)
                                    <span class="wt-lencana wt-lencana-netral">{{ $f->name }}</span>
                                @empty
                                    <span class="text-ink-500">—</span>
                                @endforelse
                            </div>
                        </td>
                        <td class="wt-td"><x-staf.aksi :i="$i" hapus :url-ubah="route('staf.tipe-kamar.edit', $t)" /></td>
                    </tr>
                @endforeach
                <tr x-show="jumlah === 0" x-cloak><td colspan="8" class="wt-td py-10 text-center text-sm text-ink-500">Tidak ada tipe kamar yang cocok dengan pencarian.</td></tr>
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-ink-500">Harga baru hanya berlaku untuk reservasi berikutnya. Reservasi yang sudah dibuat tetap memakai harga saat dipesan.</p>

</div>
</x-layouts.staf>
