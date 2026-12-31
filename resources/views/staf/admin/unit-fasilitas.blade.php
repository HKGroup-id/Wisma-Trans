@php
    $baris = $unit->values()->map(fn ($u) => [
        'nama' => $u->unit_label,
        'cari' => implode(' ', [$u->unit_label, $u->facility?->name, $u->area_label, $u->room?->room_number]),
        'kelompok' => (string) $u->facility_id,
        'isi' => [
            'facility_id' => (string) $u->facility_id, 'unit_label' => $u->unit_label, 'area_label' => $u->area_label,
            'room_id' => $u->room_id ? (string) $u->room_id : '', 'installed_at' => $u->installed_at?->toDateString() ?? '',
        ],
        'url' => route('staf.unit-fasilitas.update', $u),
        'aktif' => (bool) $u->is_active,
        'urlAktif' => route('staf.unit-fasilitas.toggle', $u),
        'pesanNonaktif' => "Unit {$u->unit_label} tidak dijadwalkan perawatannya lagi. Riwayat perawatannya tetap tersimpan.",
    ]);
    $lantaiKamar = $kamar->mapWithKeys(fn ($k) => [$k->id => 'Lantai '.$k->floor]);
    $kosong = ['facility_id' => (string) $fasilitas->firstWhere('is_maintainable', true)?->id, 'unit_label' => '', 'area_label' => '', 'room_id' => '', 'installed_at' => ''];
@endphp

<x-layouts.staf title="Unit Fasilitas">
<div x-data="dataMaster(@js(['baris' => $baris, 'kosong' => $kosong, 'urlSimpan' => route('staf.unit-fasilitas.store')]))">
    <x-staf.toolbar judul="Semua unit fasilitas" satuan="unit" tambah="Tambah unit" cari="Cari label unit, area, atau kamar" :url-tambah="route('staf.unit-fasilitas.create')">
        <x-staf.pilih model="saring" label="Saring fasilitas" class="w-[190px]" :pilihan="['' => 'Semua fasilitas'] + $fasilitas->pluck('name', 'id')->all()" />
    </x-staf.toolbar>

    <div class="wt-card @container overflow-x-auto">
        <table class="w-full min-w-[900px] border-collapse">
            <thead>
                <tr>
                    <th class="wt-th">Label unit</th>
                    <th class="wt-th">Fasilitas</th>
                    <th class="wt-th">Area</th>
                    <th class="wt-th">Kamar</th>
                    <th class="wt-th">Tanggal pasang</th>
                    <th class="wt-th">Status</th>
                    <th class="wt-th"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($unit->values() as $i => $u)
                    <tr x-show="cocok(baris[{{ $i }}])" @class(['hover:bg-row-hover', 'wt-baru' => (string) session('sorot') === (string) $u->id]) :class="!baris[{{ $i }}].aktif && 'opacity-55'" @if ((string) session('sorot') === (string) $u->id) data-disorot x-init="$el.scrollIntoView({ block: 'center' })" @endif>
                        <td class="wt-td font-semibold">{{ $u->unit_label }}</td>
                        <td class="wt-td">{{ $u->facility?->name }}</td>
                        <td class="wt-td">{{ $u->area_label }}</td>
                        <td class="wt-td tabular-nums">{{ $u->room?->room_number ?? '—' }}</td>
                        <td class="wt-td tabular-nums">{{ $u->installed_at?->translatedFormat('j M Y') ?? '—' }}</td>
                        <td class="wt-td"><x-staf.sakelar :i="$i" :nama="'Unit '.$u->unit_label" /></td>
                        <td class="wt-td"><x-staf.aksi :i="$i" :url-ubah="route('staf.unit-fasilitas.edit', $u)" /></td>
                    </tr>
                @endforeach
                <x-staf.baris-kosong kolom="7" jarak="py-10" x-show="jumlah === 0" x-cloak>Tidak ada unit yang cocok dengan pencarian.</x-staf.baris-kosong>
            </tbody>
        </table>
    </div>

</div>
</x-layouts.staf>
