@php
    use App\Models\Service;
    use Illuminate\Support\Facades\Storage;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $urlFoto = fn (?string $p) => $p && str_contains($p, '/') && Storage::disk('public')->exists($p) ? asset('storage/'.$p) : null;
    $baris = $layanan->values()->map(fn ($s) => [
        'nama' => $s->name,
        'cari' => implode(' ', [$s->code, $s->name, $s->menu_group, Service::CATEGORIES[$s->category] ?? '', $s->description]),
        'kelompok' => $s->category,
        'grup' => $s->menu_group ?? '',
        'isi' => [
            'code' => $s->code, 'name' => $s->name, 'description' => $s->description ?? '', 'category' => $s->category,
            'menu_group' => $s->menu_group ?? '', 'department' => $s->department, 'unit' => $s->unit,
            'price' => $s->price === null ? '' : (int) $s->price,
            'fotoUrl' => $urlFoto($s->photo), 'fotoBaru' => null, 'hapus_foto' => false, 'is_recommended' => $s->direkomendasikan(),
        ],
        'url' => route('staf.layanan.update', $s),
        'aktif' => (bool) $s->is_active,
        'urlAktif' => route('staf.layanan.toggle', $s),
        'pesanNonaktif' => "{$s->name} tidak tampil di menu tamu dan kasir sampai diaktifkan kembali. Pesanan lama tetap tersimpan.",
    ]);
    // Kelompok menu makanan & minuman, urut seperti menu cetak
    // Rekomendasi bukan kelompok menu lagi (penanda is_recommended), jadi tidak ditawarkan sebagai pilihan kelompok
    $grupMenu = Service::kelompokkan($layanan->where('category', 'fnb')->sortBy('id')->filter(fn ($s) => filled($s->menu_group)))->keys()
        ->reject(fn ($g) => in_array(mb_strtolower($g), \App\Http\Controllers\Staf\Admin\LayananController::BUKAN_KELOMPOK, true))->mapWithKeys(fn ($g) => [$g => $g])->all();
    $kosong = ['code' => '', 'name' => '', 'description' => '', 'category' => 'fnb', 'menu_group' => '', 'department' => 'fnb', 'unit' => 'porsi', 'price' => '', 'fotoUrl' => null, 'fotoBaru' => null, 'hapus_foto' => false, 'is_recommended' => false];
@endphp

<x-layouts.staf title="Layanan dan Menu">
<div x-data="dataMaster(@js(['baris' => $baris, 'kosong' => $kosong, 'urlSimpan' => route('staf.layanan.store')]))">
  {{-- Tab: semua layanan (tabel data master) dan Menu Rekomendasi (sakelar rekomendasi chef, langsung tersimpan) --}}
  <div x-data="{ tab: @js($tabAwal) }"
       x-init="$watch('tab', (t) => { const u = new URL(location.href); t === 'rekomendasi' ? u.searchParams.set('tab', t) : u.searchParams.delete('tab'); history.replaceState(null, '', u); })">
    <div class="wt-geser mb-4 inline-flex max-w-full rounded-lg border border-cream-300 bg-cream-50 p-0.5" role="tablist" aria-label="Tampilan layanan">
        @foreach (['semua' => 'Semua layanan', 'rekomendasi' => 'Menu Rekomendasi'] as $v => $l)
            <button type="button" role="tab" id="tab-{{ $v }}" aria-controls="isi-{{ $v }}" @click="tab = '{{ $v }}'" :aria-selected="(tab === '{{ $v }}').toString()"
                    aria-selected="{{ $tabAwal === $v ? 'true' : 'false' }}" data-tab-layanan="{{ $v }}"
                    class="inline-flex h-9 items-center gap-1.5 whitespace-nowrap rounded-md border-0 px-3.5 text-[13px] font-semibold transition-colors"
                    :class="tab === '{{ $v }}' ? 'bg-brown-800 text-cream-50' : 'bg-transparent text-ink-500 hover:text-ink-900'">
                @if ($v === 'rekomendasi')<x-staf.ikon nama="topi-chef" ukuran="15" />@endif{{ $l }}
            </button>
        @endforeach
    </div>

    <div id="isi-semua" role="tabpanel" aria-labelledby="tab-semua" x-show="tab === 'semua'" @if ($tabAwal !== 'semua') x-cloak @endif>
    <x-staf.toolbar judul="Semua layanan" satuan="layanan" tambah="Tambah layanan" cari="Cari kode, nama, atau kelompok" :url-tambah="route('staf.layanan.create')">
        <x-staf.pilih model="saring" x-on:change="saringGrup = ''" label="Saring kategori" class="w-[190px]" :pilihan="['' => 'Semua kategori'] + Service::CATEGORIES" />
        {{-- Saringan kelompok hanya untuk makanan & minuman --}}
        <div x-show="saring === 'fnb'" x-cloak x-transition.opacity.duration.150ms>
            <x-staf.pilih model="saringGrup" label="Saring kelompok menu" class="w-[190px]" :pilihan="['' => 'Semua kelompok'] + $grupMenu" />
        </div>
    </x-staf.toolbar>

    <div class="wt-card @container overflow-x-auto">
        <table class="w-full min-w-[980px] border-collapse">
            <thead>
                <tr>
                    <th class="wt-th">Nama</th>
                    <th class="wt-th">Kategori</th>
                    <th class="wt-th">Kelompok</th>
                    <th class="wt-th">Bagian</th>
                    <th class="wt-th text-right">Harga</th>
                    <th class="wt-th">Status</th>
                    <th class="wt-th"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($layanan->values() as $i => $s)
                    <tr x-show="cocok(baris[{{ $i }}])" @class(['hover:bg-row-hover', 'wt-baru' => (string) session('sorot') === (string) $s->id]) :class="!baris[{{ $i }}].aktif && 'opacity-55'" @if ((string) session('sorot') === (string) $s->id) data-disorot x-init="$el.scrollIntoView({ block: 'center' })" @endif>
                        <td class="wt-td">
                            <div class="flex items-center gap-3">
                                <div class="h-9 w-9 flex-none overflow-hidden rounded bg-cream-200">
                                    @if ($u = $urlFoto($s->photo))
                                        <img src="{{ $u }}" alt="" class="h-full w-full object-cover">
                                    @endif
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5 font-semibold">
                                        {{ $s->name }}
                                        @if ($s->direkomendasikan())
                                            <span class="inline-flex text-clay-600" role="img" title="Rekomendasi Chef" aria-label="Rekomendasi Chef" data-ikon-rekomendasi><x-staf.ikon nama="topi-chef" ukuran="15" /></span>
                                        @endif
                                    </div>
                                    <div class="max-w-[300px] truncate text-xs text-ink-500"><span class="font-mono">{{ $s->code }}</span>@if ($s->description) · {{ $s->description }}@endif</div>
                                </div>
                            </div>
                        </td>
                        <td class="wt-td whitespace-nowrap">{{ Service::CATEGORIES[$s->category] ?? $s->category }}</td>
                        <td class="wt-td whitespace-nowrap">{{ $s->menu_group ?? '—' }}</td>
                        <td class="wt-td whitespace-nowrap">{{ Service::DEPARTMENTS[$s->department] ?? $s->department }}</td>
                        <td class="wt-td whitespace-nowrap text-right tabular-nums">
                            {{ $s->price === null ? 'Sesuai ukuran' : $rp($s->price) }}<span class="text-xs text-ink-500"> / {{ $s->unit }}</span>
                        </td>
                        <td class="wt-td"><x-staf.sakelar :i="$i" :nama="$s->name" /></td>
                        <td class="wt-td"><x-staf.aksi :i="$i" :url-ubah="route('staf.layanan.edit', $s)" /></td>
                    </tr>
                @endforeach
                <x-staf.baris-kosong kolom="7" jarak="py-10" x-show="jumlah === 0" x-cloak>Tidak ada layanan yang cocok dengan pencarian.</x-staf.baris-kosong>
            </tbody>
        </table>
    </div>
    <p class="mt-3 text-xs text-ink-500">Harga baru hanya berlaku untuk pesanan berikutnya. Menu tanpa harga (sesuai ukuran) diisi harganya oleh staf di kasir.</p>
    </div>

    {{-- Menu Rekomendasi: menu F&B aktif per kelompok; sakelar langsung tersimpan (staf.layanan.rekomendasi) --}}
    <div id="isi-rekomendasi" role="tabpanel" aria-labelledby="tab-rekomendasi" x-show="tab === 'rekomendasi'" @if ($tabAwal !== 'rekomendasi') x-cloak @endif data-tab-rekomendasi>
        @if (! $adaRekomendasi)
            <div class="wt-card rounded-xl px-6 py-10 text-center text-sm text-ink-500">
                Penanda rekomendasi belum tersedia di basis data ini. Kolom <span class="font-mono">services.is_recommended</span> belum ada; lihat <span class="font-mono">database/sql/struktur.sql</span>.
            </div>
        @else
            @php
                $semuaRekomendasi = $menuRekomendasi->flatten(1);
                $pilihAwal = $semuaRekomendasi->mapWithKeys(fn ($m) => [$m->id => $m->direkomendasikan()])->all();
            @endphp
            <div x-data="menuRekomendasi(@js(['pilih' => (object) $pilihAwal]))">
                <div class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-2.5">
                    <div class="flex min-w-0 items-center gap-2.5">
                        <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-[rgba(181,113,74,.14)] text-clay-600"><x-staf.ikon nama="topi-chef" ukuran="18" /></span>
                        <div class="min-w-0">
                            <div class="text-[14px] font-bold text-ink-900" aria-live="polite" data-jumlah-rekomendasi>
                                <span x-text="jumlah">{{ collect($pilihAwal)->filter()->count() }}</span> menu direkomendasikan
                            </div>
                            <div class="text-xs" :class="jumlah > 0 && (jumlah < 3 || jumlah > 6) ? 'text-[#7A520C]' : 'text-ink-500'">
                                Pilih 3–6 menu. Tampil di bagian Rekomendasi Chef halaman Resto dan didahulukan di beranda.
                            </div>
                        </div>
                    </div>
                    <label class="relative ml-auto block min-w-0 flex-[1_1_240px] max-sm:basis-full sm:max-w-[320px]">
                        <span class="sr-only">Cari menu</span>
                        <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
                        <input type="search" x-model="cariMenu" placeholder="Cari menu atau kelompok" class="wt-input pl-9">
                    </label>
                </div>

                <div class="flex flex-col gap-4">
                    @foreach ($menuRekomendasi as $grup => $isi)
                        @php
                            $teksGrup = $isi->map(fn ($m) => mb_strtolower($m->name.' '.$grup))->values()->all();
                        @endphp
                        <section class="wt-card overflow-hidden rounded-xl" x-show="adaCocok(@js($teksGrup))" data-grup-rekomendasi="{{ $grup }}">
                            <h3 class="m-0 border-b border-cream-300 bg-cream-100 px-4 py-2.5 text-[11px] font-bold uppercase tracking-[.08em] text-ink-500">{{ $grup }}</h3>
                            <ul class="m-0 list-none divide-y divide-cream-300 p-0">
                                @foreach ($isi as $m)
                                    <li class="flex items-center gap-3 px-4 py-2.5" x-show="cocok(@js(mb_strtolower($m->name.' '.$grup)))" data-menu-rekomendasi="{{ $m->id }}">
                                        <div class="h-9 w-9 flex-none overflow-hidden rounded bg-cream-200">
                                            @if ($u = $urlFoto($m->photo))
                                                <img src="{{ $u }}" alt="" class="h-full w-full object-cover" loading="lazy">
                                            @endif
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="truncate text-[14px] font-semibold text-ink-900">{{ $m->name }}</div>
                                            <div class="text-xs tabular-nums text-ink-500">{{ $m->price === null ? 'Sesuai ukuran' : $rp($m->price) }}</div>
                                        </div>
                                        <span x-show="disimpan === {{ $m->id }}" x-cloak x-transition.opacity class="text-xs font-semibold text-status-available" role="status">Disimpan</span>
                                        <button type="button" role="switch" :aria-checked="(!!pilih[{{ $m->id }}]).toString()" aria-checked="{{ $m->direkomendasikan() ? 'true' : 'false' }}"
                                                aria-label="Rekomendasi {{ $m->name }}" @click="ubah({{ $m->id }}, @js(route('staf.layanan.rekomendasi', $m)))" :disabled="!!proses[{{ $m->id }}]"
                                                class="group inline-flex min-h-10 flex-none items-center gap-2 border-0 bg-transparent p-0 text-[13px] font-semibold text-ink-900 disabled:opacity-60" data-sakelar-rekomendasi="{{ $m->id }}">
                                            <span class="max-sm:sr-only">Rekomendasi</span>
                                            <span class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors group-focus-visible:outline-2 group-focus-visible:outline-offset-2 group-focus-visible:outline-clay-500"
                                                  :class="pilih[{{ $m->id }}] ? 'bg-clay-500' : 'bg-cream-400'" aria-hidden="true">
                                                <span class="absolute left-0.5 h-5 w-5 rounded-full bg-white shadow-wt-xs transition-transform" :class="pilih[{{ $m->id }}] && 'translate-x-5'"></span>
                                            </span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                    @endforeach
                    <p x-show="!adaCocok(@js($semuaRekomendasi->map(fn ($m) => mb_strtolower($m->name.' '.$m->menu_group))->values()->all()))" x-cloak class="wt-card m-0 rounded-xl px-6 py-10 text-center text-sm text-ink-500">Tidak ada menu yang cocok dengan pencarian.</p>
                </div>
            </div>
        @endif
    </div>
  </div>

    <datalist id="daftar-kelompok">@foreach ($kelompok as $k)<option value="{{ $k }}">@endforeach</datalist>
    <datalist id="daftar-satuan">@foreach ($satuan as $k)<option value="{{ $k }}">@endforeach</datalist>

</div>
</x-layouts.staf>
