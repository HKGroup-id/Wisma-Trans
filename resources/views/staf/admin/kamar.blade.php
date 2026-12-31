@php
    use App\Enums\RoomStatus;
    use App\Models\Room;

    $baris = $kamar->getCollection()->values()->map(fn (Room $k) => [
        'nama' => 'Kamar '.$k->room_number,
        'cari' => $k->room_number,
        'isi' => ['room_number' => $k->room_number, 'floor' => $k->floor, 'room_type_id' => (string) $k->room_type_id, 'bed_type' => $k->bed_type],
        'url' => route('staf.kamar.update', $k),
        'aktif' => (bool) $k->is_active,
        'urlAktif' => route('staf.kamar.toggle', $k),
        'pesanNonaktif' => "Kamar {$k->room_number} tidak tampil di Papan Status dan tidak dapat dipilih untuk reservasi baru. Riwayatnya tetap tersimpan.",
    ]);
    // lantaiManual: setelah lantai diisi sendiri, lantai tidak lagi mengikuti nomor kamar
    $kosong = ['room_number' => '', 'floor' => '', 'room_type_id' => (string) $tipe->first()?->id, 'bed_type' => 'double', 'lantaiManual' => false];
    $adaSaringan = collect($saring)->filter(fn ($v) => $v !== '')->isNotEmpty();
    // Lencana tombol Saring (HP): saringan aktif selain pencarian (tipe, lantai, status, aktif)
    $jumlahSaring = collect($saring)->except('cari')->filter(fn ($v) => $v !== '' && $v !== null)->count();
@endphp

<x-layouts.staf title="Kamar">
<div x-data="dataMaster(@js(['baris' => $baris, 'kosong' => $kosong, 'urlSimpan' => route('staf.kamar.store')]))">
    {{-- Baris kepala (Model A): judul, jumlah kamar, tombol tambah; di luar form saringan --}}
    <div class="mb-3 flex items-center justify-between gap-3" data-kepala-daftar>
        <div class="min-w-0">
            <h2 class="m-0 font-display text-[17px] font-bold leading-tight text-ink-900">Semua kamar</h2>
            <div class="mt-0.5 text-[12.5px] text-ink-500" data-jumlah-daftar>{{ $kamar->total() }} kamar</div>
        </div>
        <x-staf.tombol-tambah label="Tambah kamar" :href="route('staf.kamar.create')" />
    </div>
    {{-- Saringan dikirim lewat query string supaya paginasi 15 kamar per halaman tetap benar --}}
    {{-- HP: kolom cari + tombol Saring yang membuka panel berisi keempat saringan (bertumpuk, tetap terkirim otomatis);
         sm ke atas: semua sebaris seperti semula (pembungkus display: contents, tombol Saring tersembunyi) --}}
    <form method="GET" action="{{ route('staf.kamar.index') }}" class="mb-4 flex flex-wrap items-center gap-3" x-data="{ saringBuka: false }">
        <label class="relative block min-w-0 flex-[1_1_180px] sm:max-w-[220px]">
            <span class="sr-only">Cari nomor kamar</span>
            <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
            <input type="search" name="cari" value="{{ $saring['cari'] }}" placeholder="Cari nomor kamar" class="wt-input pl-9">
        </label>
        <button type="button" @click="saringBuka = ! saringBuka" :aria-expanded="saringBuka" aria-controls="panel-saring-kamar"
                class="inline-flex h-11 flex-none items-center gap-2 rounded border border-cream-300 bg-white px-3.5 text-[13px] font-semibold text-ink-900 hover:bg-cream-100 sm:hidden" data-tombol-saring>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
            Saring
            @if ($jumlahSaring > 0)
                <span class="flex h-5 min-w-5 items-center justify-center rounded-full bg-clay-500 px-1.5 text-[11px] font-bold text-cream-50" data-jumlah-saring>{{ $jumlahSaring }}</span>
            @endif
        </button>
        <div id="panel-saring-kamar" class="w-full flex-col gap-2.5 max-sm:hidden sm:contents" :class="saringBuka && 'max-sm:flex!'">
        <x-staf.pilih name="tipe" kirim label="Saring tipe kamar" class="w-[180px]" :nilai="$saring['tipe']"
                      :pilihan="['' => 'Semua tipe'] + $tipe->pluck('name', 'id')->all()" />
        <x-staf.pilih name="lantai" kirim label="Saring lantai" class="w-[150px]" :nilai="$saring['lantai']"
                      :pilihan="['' => 'Semua lantai'] + $lantai->mapWithKeys(fn ($l) => [$l => 'Lantai '.$l])->all()" />
        <x-staf.pilih name="status" kirim label="Saring status kamar" class="w-[230px]" :nilai="$saring['status']"
                      :pilihan="['' => 'Semua status'] + collect(RoomStatus::cases())->mapWithKeys(fn ($s) => [$s->value => ['label' => $s->label(), 'warna' => $s->color()]])->all()" />
        <x-staf.pilih name="aktif" kirim label="Saring aktif atau nonaktif" class="w-[180px]" :nilai="$saring['aktif']"
                      :pilihan="['' => 'Aktif dan nonaktif', '1' => 'Aktif', '0' => 'Nonaktif']" />
        @if ($adaSaringan)
            <a href="{{ route('staf.kamar.index') }}" class="wt-btn-sm hover:no-underline max-sm:self-start">Hapus saringan</a>
        @endif
        </div>
    </form>

    <div class="wt-card @container overflow-x-auto max-sm:hidden">
        <table class="w-full min-w-[820px] border-collapse">
            <thead>
                <tr>
                    <th class="wt-th">Nomor</th>
                    <th class="wt-th">Tipe</th>
                    <th class="wt-th">Lantai</th>
                    <th class="wt-th">Jenis kasur</th>
                    <th class="wt-th text-right">Luas</th>
                    <th class="wt-th">Status kamar</th>
                    <th class="wt-th">Aktif</th>
                    <th class="wt-th"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($kamar as $i => $k)
                    <tr @class(['hover:bg-row-hover', 'wt-baru' => (string) session('sorot') === (string) $k->id]) :class="!baris[{{ $i }}].aktif && 'opacity-55'" @if ((string) session('sorot') === (string) $k->id) data-disorot x-init="$el.scrollIntoView({ block: 'center' })" @endif>
                        <td class="wt-td font-semibold tabular-nums">{{ $k->room_number }}</td>
                        <td class="wt-td">{{ $k->roomType?->name }} <span class="text-ink-500">({{ $k->roomType?->code }})</span></td>
                        <td class="wt-td tabular-nums">{{ $k->floor }}</td>
                        <td class="wt-td">{{ $k->bedTypeLabel() }}</td>
                        <td class="wt-td whitespace-nowrap text-right tabular-nums" data-luas>{{ $k->area_m2 !== null ? \App\Models\Room::formatLuas($k->area_m2).' m²' : '—' }}</td>
                        <td class="wt-td">
                            <span class="inline-flex items-center gap-2 whitespace-nowrap">
                                <span class="h-2.5 w-2.5 flex-none rounded-full" style="background-color: {{ $k->status->color() }}"></span>{{ $k->status->label() }}
                            </span>
                        </td>
                        <td class="wt-td"><x-staf.sakelar :i="$i" :nama="'Kamar '.$k->room_number" /></td>
                        <td class="wt-td"><x-staf.aksi :i="$i" :url-ubah="route('staf.kamar.edit', $k)" /></td>
                    </tr>
                @empty
                    <x-staf.baris-kosong kolom="8" jarak="py-10">Tidak ada kamar yang cocok dengan saringan.</x-staf.baris-kosong>
                @endforelse
            </tbody>
        </table>
    </div>
    {{-- HP: daftar baris (petak nomor berwarna status, tipe, lantai · kasur · status, sakelar dan aksi yang sama dengan tabel) --}}
    <div class="wt-card sm:hidden" data-daftar-kamar-hp>
        <ul class="m-0 list-none p-0">
            @forelse ($kamar as $i => $k)
                @php $warna = $k->status->color(); @endphp
                <li class="flex items-center gap-3 border-t border-cream-200 p-3.5 first:border-t-0" :class="!baris[{{ $i }}].aktif && 'opacity-55'">
                    <span class="flex h-12 w-12 flex-none items-center justify-center rounded-[8px] text-[15px] font-bold tabular-nums"
                          style="background-color: color-mix(in srgb, {{ $warna }} 14%, transparent); color: {{ $warna }}">{{ $k->room_number }}</span>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-[14.5px] font-bold text-ink-900">{{ $k->roomType?->name }}</div>
                        <div class="mt-0.5 text-[12.5px] leading-snug text-ink-500">
                            Lantai {{ $k->floor }} · {{ $k->bedTypeLabel() }} · <span class="font-semibold" style="color: {{ $warna }}">{{ $k->status->label() }}</span>
                        </div>
                    </div>
                    <div class="flex flex-none flex-col items-end">
                        <x-staf.sakelar :i="$i" :nama="'Kamar '.$k->room_number" />
                        <x-staf.aksi :i="$i" :url-ubah="route('staf.kamar.edit', $k)" />
                    </div>
                </li>
            @empty
                <li class="px-4 py-10 text-center text-[13px] text-ink-500">Tidak ada kamar yang cocok dengan saringan.</li>
            @endforelse
        </ul>
    </div>
    {{ $kamar->links('partials.halaman') }}
    <p class="mt-3 text-xs text-ink-500">Status kamar diganti oleh Front Office dan Housekeeping di Papan Status Kamar, bukan dari halaman ini. Kamar tidak dihapus, cukup dinonaktifkan.</p>

</div>
</x-layouts.staf>
