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
    <x-staf.toolbar judul="Semua tipe kamar" satuan="tipe kamar" tambah="Tambah tipe kamar" cari="Cari kode, nama, atau fasilitas" :url-tambah="route('staf.tipe-kamar.create')" />

    <div class="wt-card @container overflow-x-auto max-sm:hidden">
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
                <x-staf.baris-kosong kolom="8" jarak="py-10" x-show="jumlah === 0" x-cloak>Tidak ada tipe kamar yang cocok dengan pencarian.</x-staf.baris-kosong>
            </tbody>
        </table>
    </div>
    {{-- HP: daftar baris (foto, nama, kode · kapasitas · kamar aktif, harga, aksi); fasilitas cukup di form Ubah --}}
    <div class="wt-card sm:hidden" data-daftar-tipe-hp>
        <ul class="m-0 list-none p-0">
            @foreach ($tipe->values() as $i => $t)
                <li x-show="cocok(baris[{{ $i }}])" class="grid grid-cols-[58px_minmax(0,1fr)_auto] items-start gap-x-3 gap-y-2 border-t border-cream-200 p-3.5 first:border-t-0">
                    <img src="{{ $t->main_photo_url }}" alt="" class="h-11 w-[58px] rounded-[6px] bg-cream-200 object-cover" loading="lazy">
                    <div class="min-w-0">
                        <div class="text-[15px] font-bold leading-snug text-ink-900">{{ $t->name }}</div>
                        <div class="mt-0.5 text-[12.5px] leading-snug text-ink-500">
                            {{ $t->code }} · {{ $t->max_capacity }} orang · <span class="tabular-nums">{{ $t->kamar_aktif_count }}</span> kamar aktif{{ $t->rooms_count > $t->kamar_aktif_count ? ' (+'.($t->rooms_count - $t->kamar_aktif_count).' nonaktif)' : '' }}
                        </div>
                    </div>
                    <div class="text-[13.5px] font-bold tabular-nums text-ink-900">{{ $rp($t->base_price) }}</div>
                    <div class="col-span-full flex justify-end">
                        <x-staf.aksi :i="$i" hapus :url-ubah="route('staf.tipe-kamar.edit', $t)" />
                    </div>
                </li>
            @endforeach
            <li x-show="jumlah === 0" x-cloak class="px-4 py-10 text-center text-[13px] text-ink-500">Tidak ada tipe kamar yang cocok dengan pencarian.</li>
        </ul>
    </div>
    <p class="mt-3 text-xs text-ink-500">Harga baru hanya berlaku untuk reservasi berikutnya. Reservasi yang sudah dibuat tetap memakai harga saat dipesan.</p>

</div>
</x-layouts.staf>
