@php
    $baris = $jadwal->values()->map(fn ($j) => [
        'id' => $j->id,
        'nama' => $j->facility->name.' '.$j->area_label,
        'cari' => $j->facility->name.' '.$j->area_label.' '.$j->vendor_name,
        'isi' => [
            'facility_id' => (string) $j->facility_id, 'area_label' => $j->area_label, 'interval_months' => (string) $j->interval_months,
            'next_due_date' => $j->next_due_date->toDateString(), 'vendor_name' => $j->vendor_name ?? '', 'note' => $j->note ?? '',
        ],
        'url' => route('staf.maintenance.jadwal.update', $j),
        'urlAktif' => route('staf.maintenance.jadwal.toggle', $j),
        'pesanNonaktif' => "Jadwal {$j->facility->name} {$j->area_label} tidak lagi diingatkan dan tidak ditandai terlambat. Riwayat perawatannya tetap tersimpan.",
    ]);
    $kosong = ['facility_id' => '', 'area_label' => '', 'interval_months' => '6', 'next_due_date' => today()->addMonths(6)->toDateString(), 'vendor_name' => '', 'note' => ''];
    // Jadwal yang sudah ada, untuk cek ganda fasilitas + area langsung di panel (tanpa request tambahan)
    $ada = $jadwal->values()->map(fn ($j, $i) => [
        'i' => $i, 'id' => $j->id, 'facility_id' => (string) $j->facility_id, 'area_label' => $j->area_label, 'is_active' => (bool) $j->is_active,
        'next_due_date' => $j->next_due_date->toDateString(), 'tanggal' => $j->next_due_date->translatedFormat('D, j M Y'), 'lewat' => $j->hariLewat(),
    ]);
    $cekGanda = "ganda(isi.facility_id, isi.area_label, sedangUbah ? baris[rekam].id : null)";
    $lewat = $jadwal->filter(fn ($j) => $j->is_active && $j->penanda() === 'lewat')->count();
    $segera = $jadwal->filter(fn ($j) => $j->is_active && $j->penanda() === 'segera')->count();
@endphp

<x-layouts.staf title="Jadwal Perawatan Rutin">
<div x-data="(() => {
        const ada = @js($ada);
        return {
            unit: @js($jumlahUnit), namaFasilitas: @js($fasilitas), lain: false,
            ganda(f, a, id) { return f && a ? ada.find((j) => j.facility_id === String(f) && j.area_label === a && j.id !== id) || null : null; },
        };
    })()">
<div x-data="dataMaster(@js(['baris' => $baris, 'kosong' => $kosong, 'urlSimpan' => route('staf.maintenance.jadwal.store')]))">
    @php
        $angkaRingkas = 'font-display text-xl font-extrabold tabular-nums max-sm:text-xl sm:text-2xl';
        $labelRingkas = 'text-[11px] leading-tight text-ink-500 max-sm:text-[11px] sm:text-[12px] sm:leading-normal';
    @endphp
    <div class="mb-4 grid grid-cols-3 gap-2 sm:max-w-[600px] sm:gap-3">
        <div @class(['wt-card px-3 py-2.5 sm:px-4 sm:py-3', '!border-[rgba(212,81,74,.35)] !bg-[rgba(212,81,74,.05)]' => $lewat > 0])><div class="{{ $angkaRingkas }} {{ $lewat ? 'text-status-dirty' : '' }}">{{ $lewat }}</div><div class="{{ $labelRingkas }}">Terlambat dirawat</div></div>
        <div class="wt-card px-3 py-2.5 sm:px-4 sm:py-3"><div class="{{ $angkaRingkas }} {{ $segera ? 'text-[#8A5E10]' : '' }}">{{ $segera }}</div><div class="{{ $labelRingkas }}">Perlu dirawat minggu ini</div></div>
        <div class="wt-card px-3 py-2.5 sm:px-4 sm:py-3"><div class="{{ $angkaRingkas }}">{{ $jadwal->where('is_active', true)->count() }}</div><div class="{{ $labelRingkas }}">Jadwal aktif</div></div>
    </div>
    <p class="-mt-1 mb-4 text-[12px] text-ink-500">Setiap pagi pukul 07.00 WITA, Manager menerima pengingat lewat WhatsApp dan email untuk perawatan yang sudah terlambat atau harus dilakukan dalam {{ \App\Models\MaintenanceSchedule::HARI_SEGERA }} hari ke depan. Pengingat berhenti setelah perawatannya dicatat atau jadwalnya dinonaktifkan.</p>

    <x-staf.toolbar tambah="Tambah jadwal" cari="Cari fasilitas, area, atau vendor" />

    <div class="wt-card @container overflow-x-auto max-md:hidden">
        <table class="w-full min-w-[980px] border-collapse">
            <thead>
                <tr>
                    <th class="wt-th">Fasilitas</th>
                    <th class="wt-th">Area</th>
                    <th class="wt-th">Interval</th>
                    <th class="wt-th">Terakhir dirawat</th>
                    <th class="wt-th">Perawatan berikutnya</th>
                    <th class="wt-th">Vendor</th>
                    <th class="wt-th">Status</th>
                    <th class="wt-th"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($jadwal->values() as $i => $j)
                    @php $penanda = $j->penanda(); $unit = $jumlahUnit[$j->facility_id.'|'.$j->area_label] ?? 0; @endphp
                    <tr x-show="cocok(baris[{{ $i }}])" @class(['hover:bg-row-hover', 'opacity-55' => ! $j->is_active, 'bg-[rgba(212,81,74,.04)]' => $j->is_active && $penanda === 'lewat'])>
                        <td class="wt-td font-semibold"><a href="{{ route('staf.maintenance.riwayat', ['cari' => $j->area_label, 'jenis' => 'preventive']) }}" class="text-ink-900 pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center hover:text-clay-600" title="Riwayat perawatan rutin {{ $j->facility->name }} {{ $j->area_label }}">{{ $j->facility->name }}</a><div class="text-[11px] font-normal text-ink-500">{{ $unit }} unit tercakup</div></td>
                        <td class="wt-td whitespace-nowrap">{{ $j->area_label }}</td>
                        <td class="wt-td whitespace-nowrap">Tiap {{ $j->interval_months }} bulan</td>
                        <td class="wt-td whitespace-nowrap text-ink-500">{{ $j->last_maintenance_date?->translatedFormat('d M Y') ?? 'Belum pernah' }}</td>
                        <td class="wt-td whitespace-nowrap">
                            <div class="tabular-nums">{{ $j->next_due_date->translatedFormat('d M Y') }}</div>
                            @if ($j->is_active && $penanda === 'lewat')
                                <span class="wt-lencana mt-1 bg-[rgba(212,81,74,.12)] text-status-dirty">Terlambat {{ $j->hariLewat() }} hari</span>
                            @elseif ($j->is_active && $penanda === 'segera')
                                <span class="wt-lencana mt-1 bg-[rgba(232,172,69,.18)] text-[#7A520C]">{{ ($sisa = (int) today()->diffInDays($j->next_due_date)) === 0 ? 'Hari ini' : "{$sisa} hari lagi" }}</span>
                            @endif
                        </td>
                        <td class="wt-td max-w-[160px] text-ink-500">{{ $j->vendor_name ?: '—' }}</td>
                        <td class="wt-td"><x-staf.status :aktif="$j->is_active" /></td>
                        <td class="wt-td">
                            <div class="flex items-center justify-end gap-2">
                                @if ($j->is_active)
                                    <button type="button" class="wt-btn-sm whitespace-nowrap {{ $penanda === 'lewat' ? '!border-clay-500 !bg-clay-500 !text-cream-50' : '!border-clay-500 !text-clay-600' }}"
                                            title="Catat perawatan yang sudah dilakukan" @click="$dispatch('catat-pelaksanaan', @js(['url' => route('staf.maintenance.jadwal.laksanakan', $j), 'nama' => $j->facility->name.' '.$j->area_label, 'interval' => $j->interval_months, 'vendor' => $j->vendor_name ?? '']))">Catat perawatan</button>
                                @endif
                                <x-staf.aksi :i="$i" :aktif="$j->is_active" />
                            </div>
                        </td>
                    </tr>
                @endforeach
                <x-staf.baris-kosong kolom="8" jarak="py-10" x-show="jumlah === 0" x-cloak>Tidak ada jadwal yang cocok.</x-staf.baris-kosong>
            </tbody>
        </table>
    </div>

    {{-- HP (< 768px): kartu per jadwal dari $jadwal->values() yang sama, disaring cocok() seperti tabel --}}
    <div class="wt-card divide-y divide-cream-300 overflow-hidden md:hidden" data-daftar-jadwal-hp>
        @foreach ($jadwal->values() as $i => $j)
            @php $penanda = $j->penanda(); $unit = $jumlahUnit[$j->facility_id.'|'.$j->area_label] ?? 0; $terlambat = $j->is_active && $penanda === 'lewat'; @endphp
            <div x-show="cocok(baris[{{ $i }}])" @class(['px-3.5 py-3', 'opacity-55' => ! $j->is_active, 'bg-[rgba(212,81,74,.04)]' => $terlambat])>
                <div class="flex items-start gap-2">
                    <div class="min-w-0 flex-1">
                        <div class="text-[14px] font-bold leading-snug max-sm:text-[14px]">
                            <a href="{{ route('staf.maintenance.riwayat', ['cari' => $j->area_label, 'jenis' => 'preventive']) }}" class="text-ink-900 hover:text-clay-600" title="Riwayat perawatan rutin {{ $j->facility->name }} {{ $j->area_label }}">{{ $j->facility->name }}</a> · {{ $j->area_label }}
                        </div>
                        <div class="text-[11px] text-ink-500">{{ $unit }} unit tercakup</div>
                    </div>
                    <x-staf.status :aktif="$j->is_active" />
                </div>
                <dl class="m-0 mt-2.5 grid grid-cols-2 gap-3 text-[13px]">
                    <div>
                        <dt class="text-[11px] font-semibold uppercase tracking-[.06em] text-ink-500">Berikutnya</dt>
                        <dd @class(['m-0 mt-0.5 tabular-nums', 'font-semibold text-status-dirty' => $terlambat])>{{ $j->next_due_date->translatedFormat('d M Y') }}</dd>
                        @if ($terlambat)
                            <dd class="m-0"><span class="wt-lencana mt-1 bg-[rgba(212,81,74,.12)] text-status-dirty">Terlambat {{ $j->hariLewat() }} hari</span></dd>
                        @elseif ($j->is_active && $penanda === 'segera')
                            <dd class="m-0"><span class="wt-lencana mt-1 bg-[rgba(232,172,69,.18)] text-[#7A520C]">{{ ($sisa = (int) today()->diffInDays($j->next_due_date)) === 0 ? 'Hari ini' : "{$sisa} hari lagi" }}</span></dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-[11px] font-semibold uppercase tracking-[.06em] text-ink-500">Terakhir</dt>
                        <dd class="m-0 mt-0.5 tabular-nums">{{ $j->last_maintenance_date?->translatedFormat('d M Y') ?? 'Belum pernah' }}</dd>
                        <dd class="m-0 mt-0.5 text-[12px] text-ink-500">Tiap {{ $j->interval_months }} bulan{{ $j->vendor_name ? ' · '.$j->vendor_name : '' }}</dd>
                    </div>
                </dl>
                <div class="mt-3 flex flex-wrap items-center gap-1.5">
                    @if ($j->is_active)
                        <button type="button" class="wt-btn-sm flex-1 whitespace-nowrap {{ $terlambat ? '!border-clay-500 !bg-clay-500 !text-cream-50' : '!border-clay-500 !text-clay-600' }}"
                                title="Catat perawatan yang sudah dilakukan" @click="$dispatch('catat-pelaksanaan', @js(['url' => route('staf.maintenance.jadwal.laksanakan', $j), 'nama' => $j->facility->name.' '.$j->area_label, 'interval' => $j->interval_months, 'vendor' => $j->vendor_name ?? '']))">Catat perawatan</button>
                    @endif
                    <x-staf.aksi :i="$i" :aktif="$j->is_active" />
                </div>
            </div>
        @endforeach
        <p x-show="jumlah === 0" x-cloak class="m-0 px-4 py-10 text-center text-sm text-ink-500">Tidak ada jadwal yang cocok.</p>
    </div>
    <p class="mt-3 text-xs text-ink-500">Perawatan yang terlambat tampil paling atas. Klik nama fasilitas untuk melihat riwayat perawatannya. Jadwal tidak dihapus, cukup dinonaktifkan.</p>

    <x-staf.panel nama="jadwal" subjudul="Perawatan berkala untuk satu fasilitas di satu area." label-simpan="Simpan jadwal" :tolak-simpan="$cekGanda">
        @php $judulBagian = 'm-0 font-display text-[11px] font-bold uppercase tracking-[.08em] text-clay-600'; @endphp
        <div x-init="$watch('buka', (b) => { if (b) lain = ![1, 3, 6, 12].includes(Number(isi.interval_months)); })" class="contents"></div>

        {{-- Apa yang dirawat --}}
        <section class="flex flex-col gap-3" aria-labelledby="bagian-apa">
            <h3 id="bagian-apa" class="{{ $judulBagian }}">Apa yang dirawat</h3>
            <div class="grid grid-cols-2 gap-3">
                <x-staf.field nama="facility_id" label="Fasilitas" wajib tag="div">
                    <x-staf.pilih name="facility_id" model="isi.facility_id" label="Fasilitas" galat="pesan('facility_id')" :pilihan="['' => 'Pilih fasilitas'] + $fasilitas->all()" wajib />
                </x-staf.field>
                <x-staf.field nama="area_label" label="Area" wajib tag="div">
                    <x-staf.pilih name="area_label" model="isi.area_label" label="Area" galat="pesan('area_label') || {{ $cekGanda }}" :pilihan="['' => 'Pilih area'] + collect($area)->mapWithKeys(fn ($a) => [$a => $a])->all()" wajib />
                </x-staf.field>
            </div>
            <template x-if="isi.facility_id && isi.area_label && !{{ $cekGanda }}">
                <p class="m-0 text-[12px]" data-unit-jadwal
                   :class="(unit[isi.facility_id + '|' + isi.area_label] || 0) ? 'text-status-available' : 'text-[#8A5E10]'"
                   x-text="(unit[isi.facility_id + '|' + isi.area_label] || 0)
                       ? '✓ ' + unit[isi.facility_id + '|' + isi.area_label] + ' unit ' + namaFasilitas[isi.facility_id] + ' di ' + isi.area_label + ' ikut dirawat'
                       : 'Belum ada unit ' + namaFasilitas[isi.facility_id] + ' di ' + isi.area_label"></p>
            </template>
            <template x-if="{{ $cekGanda }}">
                <div x-data="{ get j() { return {{ $cekGanda }}; } }" role="alert" data-jadwal-ganda
                     class="rounded-md border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.07)] px-3 py-2.5 text-[13px] leading-normal text-[#93271F]">
                    <p class="m-0">
                        <span x-text="'Jadwal ' + namaFasilitas[j.facility_id] + ' · ' + j.area_label + ' sudah ada.'"></span>
                        <span x-text="j.is_active ? 'Perawatan berikutnya ' + j.tanggal + (j.lewat ? ' (terlambat ' + j.lewat + ' hari)' : '') + '.' : 'Jadwal ini nonaktif.'"></span>
                        Satu fasilitas di satu area cukup satu jadwal.
                    </p>
                    <button type="button" x-show="j.is_active" @click="ubah(j.i); $nextTick(() => lain = ![1, 3, 6, 12].includes(Number(isi.interval_months)))" data-buka-jadwal-ganda
                            class="mt-1.5 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 underline-offset-2 hover:underline"
                            x-text="'Buka jadwal ' + namaFasilitas[j.facility_id] + ' · ' + j.area_label + ' →'"></button>
                    <button type="button" x-show="!j.is_active" @click="tutup(); aktifkan(j.i)" data-aktifkan-jadwal-ganda
                            class="mt-1.5 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 underline-offset-2 hover:underline">Aktifkan kembali →</button>
                </div>
            </template>
        </section>

        {{-- Kapan --}}
        <fieldset :disabled="!!{{ $cekGanda }}" :class="{{ $cekGanda }} && 'pointer-events-none opacity-50'" class="m-0 flex min-w-0 flex-col gap-3 border-0 p-0" data-bagian-kapan>
            <legend class="{{ $judulBagian }} mb-3 p-0">Kapan</legend>
            <x-staf.field nama="interval_months" label="Dirawat setiap" wajib tag="div">
                <input type="hidden" name="interval_months" :value="isi.interval_months">
                <div class="flex w-full rounded-md border border-cream-300 bg-cream-100 p-0.5" role="radiogroup" aria-label="Dirawat setiap" aria-required="true">
                    @foreach ([1, 3, 6, 12] as $n)
                        <button type="button" role="radio" :aria-checked="!lain && Number(isi.interval_months) === {{ $n }} ? 'true' : 'false'"
                                @click="lain = false; isi.interval_months = '{{ $n }}'; hapus('interval_months')" data-interval="{{ $n }}"
                                :class="!lain && Number(isi.interval_months) === {{ $n }} ? 'bg-brown-800 text-cream-50' : 'bg-transparent text-ink-500 hover:text-ink-900'"
                                class="h-8 min-w-0 flex-1 rounded border-0 px-1 text-[13px] font-semibold">{{ $n }} bln</button>
                    @endforeach
                    <button type="button" role="radio" :aria-checked="lain ? 'true' : 'false'" @click="lain = true; $nextTick(() => $refs.intervalLain?.focus())" data-interval="lainnya"
                            :class="lain ? 'bg-brown-800 text-cream-50' : 'bg-transparent text-ink-500 hover:text-ink-900'"
                            class="h-8 min-w-0 flex-1 rounded border-0 px-1 text-[13px] font-semibold">Lainnya</button>
                </div>
                <span x-show="lain" x-cloak class="mt-2 flex items-center gap-2 text-[13px] text-ink-900">
                    <input type="number" x-ref="intervalLain" x-model="isi.interval_months" @input="hapus('interval_months')" min="1" max="24" aria-label="Jumlah bulan"
                           class="wt-input w-20 tabular-nums" :class="pesan('interval_months') && 'is-invalid'">
                    bulan
                </span>
            </x-staf.field>
            <x-staf.field nama="next_due_date" label="Tanggal perawatan pertama" label-ubah="Perawatan berikutnya" wajib>
                <x-input-tanggal name="next_due_date" x-model="isi.next_due_date" @input="hapus('next_due_date')" label="Tanggal perawatan" panjang wajib />
            </x-staf.field>
            <p class="-mt-1.5 mb-0 text-xs leading-normal text-ink-500" data-bantuan-interval
               x-text="'Setelah perawatan dicatat selesai, jadwal berikutnya otomatis maju ' + (Number(isi.interval_months) > 0 ? isi.interval_months + ' bulan.' : 'sesuai interval.')"></p>
        </fieldset>

        {{-- Lainnya --}}
        <fieldset :disabled="!!{{ $cekGanda }}" :class="{{ $cekGanda }} && 'pointer-events-none opacity-50'" class="m-0 flex min-w-0 flex-col gap-3 border-0 p-0" data-bagian-lainnya>
            <legend class="{{ $judulBagian }} mb-3 p-0">Lainnya</legend>
            <x-staf.field nama="vendor_name" label="Vendor langganan (opsional)">
                <input type="text" name="vendor_name" x-model="isi.vendor_name" @input="hapus('vendor_name')" maxlength="100" placeholder="Contoh: CV Sejuk Abadi" class="wt-input" :class="pesan('vendor_name') && 'is-invalid'">
            </x-staf.field>
            <x-staf.field nama="note" label="Catatan (opsional)">
                <textarea name="note" x-model="isi.note" @input="hapus('note')" rows="2" maxlength="255" placeholder="Contoh: bersihkan elemen dan cek kebocoran pipa" class="wt-input" :class="pesan('note') && 'is-invalid'"></textarea>
            </x-staf.field>
        </fieldset>
    </x-staf.panel>

    {{-- Catat perawatan rutin yang sudah dilakukan --}}
    <div x-data="formStaf({ j: null, pengerja: 'vendor' })" @catat-pelaksanaan.window="j = $event.detail; pengerja = j.vendor ? 'vendor' : 'staf'; galat = {}"
         @keydown.escape.window="j && !proses && (j = null)">
        <template x-if="j">
            <div class="wt-modal fixed inset-0 z-[350] flex items-center justify-center p-4">
                <div @click="!proses && (j = null)" class="absolute inset-0 bg-[rgba(62,42,28,.44)]"></div>
                <form :action="j.url" @submit.prevent="kirim($el)" novalidate role="dialog" aria-modal="true" aria-labelledby="laksana-judul"
                      class="wt-dialog relative flex max-h-[92dvh] w-[500px] max-w-full animate-wt-fade flex-col overflow-hidden rounded-md border border-cream-300 bg-cream-50 shadow-wt-lg">
                    @csrf
                    <div class="flex-none border-b border-cream-300 px-6 py-4">
                        <div id="laksana-judul" class="font-display text-[17px] font-extrabold uppercase tracking-[.04em]" x-text="'Catat perawatan ' + j.nama"></div>
                        <div class="mt-0.5 text-[12px] sm:text-[13px] text-ink-500" x-text="'Perawatan berikutnya dijadwalkan ' + j.interval + ' bulan setelah tanggal perawatan ini'"></div>
                    </div>
                    <div class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-6 py-5">
                        <x-staf.field nama="tanggal" label="Tanggal perawatan" wajib>
                            <x-input-tanggal name="tanggal" :value="today()->toDateString()" :max="today()->toDateString()" @input="hapus('tanggal')" label="Tanggal perawatan" wajib />
                        </x-staf.field>
                        <x-staf.field nama="pengerja" label="Dikerjakan oleh" wajib tag="div">
                            <input type="hidden" name="pengerja" :value="pengerja">
                            <div class="inline-flex rounded-md border border-cream-300 bg-cream-100 p-0.5" role="radiogroup" aria-label="Dikerjakan oleh" aria-required="true">
                                @foreach (['vendor' => 'Vendor luar', 'staf' => 'Staf internal'] as $v => $l)
                                    <button type="button" @click="pengerja = '{{ $v }}'" :class="pengerja === '{{ $v }}' ? 'bg-brown-800 text-cream-50' : 'bg-transparent text-ink-500'" class="h-8 rounded border-0 px-3.5 text-[13px] font-semibold">{{ $l }}</button>
                                @endforeach
                            </div>
                        </x-staf.field>
                        <x-staf.field nama="vendor_name" label="Nama vendor" wajib x-show="pengerja === 'vendor'">
                            <input type="text" name="vendor_name" :value="j.vendor" maxlength="100" :aria-required="pengerja === 'vendor' ? 'true' : null" class="wt-input" :class="pesan('vendor_name') && 'is-invalid'" @input="hapus('vendor_name')">
                        </x-staf.field>
                        <x-staf.field nama="handled_by" label="Staf" wajib tag="div" x-show="pengerja === 'staf'">
                            <select name="handled_by" :aria-required="pengerja === 'staf' ? 'true' : null" class="wt-input" :class="pesan('handled_by') && 'is-invalid'" @change="hapus('handled_by')">
                                <option value="">Pilih staf</option>
                                @foreach ($staf as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                            </select>
                        </x-staf.field>
                        <x-staf.field nama="cost" label="Biaya (opsional)">
                            <span class="relative block">
                                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[12px] sm:text-[13px] text-ink-500">Rp</span>
                                <input type="text" name="cost" inputmode="numeric" placeholder="1.200.000" class="wt-input pl-9 tabular-nums" :class="pesan('cost') && 'is-invalid'" @input="hapus('cost')">
                            </span>
                        </x-staf.field>
                        <x-staf.field nama="catatan" label="Catatan (opsional)">
                            <textarea name="catatan" rows="2" maxlength="1000" class="wt-input" placeholder="Contoh: 12 unit AC dicuci, 1 unit perlu ganti kapasitor."></textarea>
                        </x-staf.field>
                    </div>
                    <div class="flex flex-none gap-2 border-t border-cream-300 px-6 py-4">
                        <button type="submit" :disabled="proses" :aria-busy="proses" class="h-11 flex-1 rounded border-0 bg-clay-500 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-70">Simpan perawatan</button>
                        <button type="button" @click="j = null" class="h-11 rounded border border-cream-300 bg-transparent px-5 text-[13px] text-brown-800 hover:bg-cream-200">Batal</button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</div>
</div>
</x-layouts.staf>
