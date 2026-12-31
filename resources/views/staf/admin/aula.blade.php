@php
    use App\Http\Controllers\Staf\Admin\MasterController;

    // Pemesanan mendatang yang masih berjalan: menonaktifkan aula itu meminta konfirmasi yang menyebut jumlahnya
    $mendatang = \App\Models\HallBooking::whereIn('status', ['pending', 'confirmed'])->where('start_at', '>=', now())
        ->selectRaw('hall_id, COUNT(*) AS n')->groupBy('hall_id')->pluck('n', 'hall_id');
    $baris = $aula->values()->map(fn ($a) => ($n = (int) ($mendatang[$a->id] ?? 0)) >= 0 ? [
        'nama' => $a->name,
        'cari' => $a->name.' '.$a->description,
        'isi' => [
            'name' => $a->name, 'capacity' => $a->capacity, 'description' => $a->description ?? '',
            'foto' => array_map(fn ($f) => $f + ['jenis' => 'lama'], MasterController::daftarFoto($a->photos)),
        ],
        'url' => route('staf.aula.update', $a),
        'urlAktif' => route('staf.aula.toggle', $a),
        'pesanNonaktif' => "{$a->name} tidak dapat dipesan lagi sampai diaktifkan kembali. Pemesanan lama tetap tersimpan.",
        'aktif' => (bool) $a->is_active,
        'terdampak' => $n,
        'pesanTerdampak' => "{$n} pemesanan mendatang memakai {$a->name}. Pemesanan itu tetap tersimpan, tetapi aula tidak bisa dipesan lagi sampai diaktifkan kembali.",
    ] : []);
    $kosong = ['name' => '', 'capacity' => '', 'description' => '', 'foto' => []];
@endphp

<x-layouts.staf title="Aula">
<div x-data="dataMaster(@js(['baris' => $baris, 'kosong' => $kosong, 'urlSimpan' => route('staf.aula.store')]))">
    <x-staf.toolbar judul="Semua aula" satuan="aula" tambah="Tambah aula" cari="Cari aula" :url-tambah="route('staf.aula.create')" />

    <div class="wt-card @container overflow-x-auto">
        <table class="w-full min-w-[820px] border-collapse">
            <thead>
                <tr>
                    <th class="wt-th">Foto</th>
                    <th class="wt-th">Nama</th>
                    <th class="wt-th">Kapasitas</th>
                    <th class="wt-th">Deskripsi</th>
                    <th class="wt-th">Status</th>
                    <th class="wt-th"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($aula->values() as $i => $a)
                    @php $foto = MasterController::daftarFoto($a->photos); $utama = collect($foto)->firstWhere('url', '!=', null); @endphp
                    <tr x-show="cocok(baris[{{ $i }}])" @class(['hover:bg-row-hover', 'wt-baru' => (string) session('sorot') === (string) $a->id]) :class="!baris[{{ $i }}].aktif && 'opacity-55'" @if ((string) session('sorot') === (string) $a->id) data-disorot x-init="$el.scrollIntoView({ block: 'center' })" @endif>
                        <td class="wt-td">
                            <div class="h-11 w-16 overflow-hidden rounded bg-cream-200">
                                @if ($utama)
                                    <img src="{{ $utama['url'] }}" alt="" class="h-full w-full object-cover">
                                @else
                                    <div class="flex h-full items-center justify-center text-ink-500"><x-staf.ikon nama="foto" ukuran="16" /></div>
                                @endif
                            </div>
                            <div class="mt-1 text-[11px] text-ink-500">{{ count($foto) }} foto</div>
                        </td>
                        <td class="wt-td font-semibold">{{ $a->name }}</td>
                        <td class="wt-td tabular-nums">{{ $a->capacity }} orang</td>
                        <td class="wt-td max-w-[420px] text-ink-500">{{ $a->description ?: '—' }}</td>
                        <td class="wt-td"><x-staf.sakelar :i="$i" :nama="$a->name" /></td>
                        <td class="wt-td"><x-staf.aksi :i="$i" :url-ubah="route('staf.aula.edit', $a)" /></td>
                    </tr>
                @endforeach
                <x-staf.baris-kosong kolom="6" jarak="py-10" x-show="jumlah === 0" x-cloak>Tidak ada aula yang cocok dengan pencarian.</x-staf.baris-kosong>
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-ink-500">Tarif aula tidak ditampilkan kepada tamu. Harga disepakati saat pengajuan sewa diproses.</p>

</div>
</x-layouts.staf>
