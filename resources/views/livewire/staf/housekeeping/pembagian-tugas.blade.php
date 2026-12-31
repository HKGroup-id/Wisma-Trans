@php
    use App\Enums\RoomStatus;
    use App\Services\SmartCleaning\PembagianTugasService;

    $angka = fn ($n) => PembagianTugasService::angka($n);
    // Status singkat kartu kamar: Kotor (kosong kotor) atau Terisi kotor
    $statusSingkat = fn (string $label) => match ($label) {
        RoomStatus::VacantDirty->label() => 'Kotor',
        RoomStatus::OccupiedDirty->label() => 'Terisi kotor',
        default => $label,
    };
    // Warna kartu Belum terbagi menurut status kamar (label dari usulan/menunggu)
    $warnaKamar = function (string $label) {
        $st = collect(RoomStatus::cases())->first(fn ($c) => $c->label() === $label) ?? RoomStatus::VacantDirty;

        return $st->warna();
    };
    // Warna sel baris tugas menurut status tugas
    $warnaTugas = fn (string $status) => match ($status) {
        'in_progress' => ['garis' => '#3F6D9E', 'teks' => 'text-[#3F6D9E]'],
        'completed', 'verified' => ['garis' => 'var(--color-status-available)', 'teks' => 'text-status-available'],
        default => ['garis' => '#8A7660', 'teks' => 'text-ink-900'],
    };
    $tombolKepala = 'inline-flex h-10 items-center justify-center whitespace-nowrap rounded-[11px] px-4 font-display text-[13px] font-bold max-sm:flex-1 max-sm:text-[13px]';
@endphp

<div>
    <div class="mb-2 flex justify-end"><x-staf.pantau :jalan="$pantauJalan" class="text-[12px] text-ink-500" /></div>
    {{-- Tugas yang dimulai hari sebelumnya tetapi belum selesai: perlu ditindaklanjuti Manager --}}
    @if ($belumSelesaiKemarin->isNotEmpty())
        <div class="wt-card mb-4 border-l-4 border-l-status-dirty p-4">
            <h2 class="m-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">Belum selesai kemarin ({{ $belumSelesaiKemarin->count() }})</h2>
            <p class="mb-0 mt-1 text-xs text-ink-500">Sudah dimulai tetapi belum ditandai selesai. Minta staf menyelesaikannya di Tugas Saya, atau sesuaikan status kamar di Papan Status.</p>
            <ul class="m-0 mt-3 flex list-none flex-col gap-1.5 p-0 text-[13px]">
                @foreach ($belumSelesaiKemarin as $t)
                    <li wire:key="kemarin-{{ $t->id }}" class="flex flex-wrap items-center gap-2 border-t border-cream-300 pt-1.5">
                        <span class="font-display font-extrabold tabular-nums">{{ $t->room->room_number }}</span>
                        <span class="text-ink-500">{{ $t->namaStaf() ?: 'Tanpa staf' }}</span>
                        <span class="text-[11px] text-ink-500">· tugas {{ $t->task_date->translatedFormat('j M') }}, dimulai {{ $t->started_at?->translatedFormat('j M H.i') ?? '—' }}</span>
                        <span class="wt-lencana wt-st-lencana" style="{{ $t->room->status->gaya() }}">{{ $t->room->status->label() }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (! $usulan['batch'])
        <div class="wt-card px-6 py-12 text-center text-sm text-ink-500" data-belum-dibagi>
            Tugas dibagi otomatis setiap hari pukul 06.00 WITA dan saat ada kamar perlu dibersihkan. Belum ada kamar yang dihitung hari ini.
            <a href="{{ route('staf.housekeeping.prioritas') }}" class="font-semibold pointer-coarse:py-3.5">Buka Prioritas Pembersihan</a>
        </div>
    @else
        {{-- Kepala: tombol, teks diperbarui, dan bilah angka (satu baris di laptop) --}}
        <div class="mb-4 flex flex-col gap-2.5 lg:flex-row lg:items-center lg:gap-4">
            <div class="flex gap-2">
                @if (! $pratinjau)
                    <button type="button" wire:click="buatUsulan" @disabled($menunggu->isEmpty())
                            class="{{ $tombolKepala }} border-0 bg-clay-500 text-cream-50 hover:bg-clay-600 disabled:opacity-50">Buat usulan</button>
                @else
                    <button type="button" wire:click="simpan" wire:loading.attr="disabled" wire:target="simpan"
                            class="{{ $tombolKepala }} border-0 bg-clay-500 text-cream-50 hover:bg-clay-600 disabled:opacity-70">Simpan pembagian</button>
                    <button type="button" wire:click="batalUsulan" class="{{ $tombolKepala }} border border-cream-300 bg-white text-brown-800 hover:bg-cream-100">Batal</button>
                @endif
                <button type="button" wire:click="bagiUlang" wire:confirm="Tugas yang belum dimulai dilepas lalu dibagi lagi. Lanjutkan?" class="{{ $tombolKepala }} border border-cream-300 bg-white text-brown-800 hover:bg-cream-100">Bagi ulang</button>
            </div>
            <span class="min-w-0 text-[12px] text-ink-500 sm:text-[13px]" data-diperbarui>
                @if ($sumber)
                    Diperbarui otomatis pukul {{ $usulan['batch']->generated_at->format('H.i') }} WITA ({{ $sumber }})
                @else
                    Prioritas dihitung ulang {{ $usulan['batch']->generated_at->format('H.i') }} WITA
                @endif
                · <a href="{{ route('staf.housekeeping.prioritas') }}" class="pointer-coarse:py-3">lihat prioritas</a></span>

            {{-- Ringkasan papan: kamar kotor, yang sudah terbagi, poin terpakai / kapasitas tim (jumlah batas staf hadir) --}}
            <div class="lg:ml-auto lg:w-[420px] lg:flex-none">
                <div class="grid grid-cols-3 divide-x divide-cream-300 rounded-xl border border-cream-300 bg-cream-50 py-2" data-ringkasan-papan>
                    <div class="flex items-baseline justify-center gap-1 px-2">
                        <span class="font-display text-[15px] font-extrabold tabular-nums text-ink-900 max-sm:text-[15px]">{{ $ringkasan['kotor'] }}</span>
                        <span class="text-[10.5px] text-ink-500 max-sm:text-[10.5px]">kotor</span>
                    </div>
                    <div class="flex items-baseline justify-center gap-1 px-2">
                        <span class="font-display text-[15px] font-extrabold tabular-nums text-ink-900 max-sm:text-[15px]">{{ $ringkasan['terbagi'] }}</span>
                        <span class="text-[10.5px] text-ink-500 max-sm:text-[10.5px]">terbagi</span>
                    </div>
                    <div class="flex items-baseline justify-center gap-1 px-2">
                        <span @class(['font-display text-[15px] font-extrabold tabular-nums max-sm:text-[15px]', 'text-status-dirty' => $ringkasan['terpakai'] > $ringkasan['kapasitas'], 'text-ink-900' => $ringkasan['terpakai'] <= $ringkasan['kapasitas']])>{{ $angka($ringkasan['terpakai']) }}/{{ $angka($ringkasan['kapasitas']) }}</span>
                        <span class="whitespace-nowrap text-[10.5px] text-ink-500 max-sm:text-[10.5px]">poin tim</span>
                    </div>
                </div>
                @if ($tidakHadir)
                    <p class="m-0 mt-1.5 text-[12px] text-ink-500 lg:text-right">Tidak hadir hari ini: {{ implode(', ', $tidakHadir) }}</p>
                @endif
            </div>
        </div>

        @foreach (['pembagian', 'ke', 'status'] as $f)
            @error($f)<p class="mb-4 rounded-md border border-[rgba(212,81,74,.3)] bg-[rgba(212,81,74,.06)] px-4 py-3 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
        @endforeach

        @if ($pratinjau)
            <p class="mb-4 rounded-xl border border-cream-300 bg-cream-100 px-4 py-3 text-[13px]">
                Usulan Greedy: setiap kamar, menurut urutan prioritas, diberikan ke staf hadir dengan beban terkecil tanpa melewati batasnya. Belum disimpan.
            </p>
        @else
            <p class="mb-2 text-[12px] text-ink-500">Seret kamar dari <strong>Belum terbagi</strong> ke kolom staf untuk menugaskan. Tugas berstatus <strong>Belum dimulai</strong> bisa diseret ke staf lain, atau kembali ke Belum terbagi.</p>
        @endif

        @php
            $belum = $pratinjau ? collect($usulan['belum']) : $menunggu;
            $bisaTugaskan = ! $pratinjau && $bolehManual;
            // Pilihan "Tugaskan ke…": staf hadir beserta sisa poinnya
            $pilihanStaf = $staf->where('hadir', true)->map(fn ($s) => ['id' => $s['id'], 'nama' => $s['nama'], 'sisa' => $s['batas'] - $s['beban']])->values();
        @endphp

        {{-- Papan seret: Belum terbagi di kiri (paling atas di layar sempit), kolom staf di kanan (urutan sama dengan Ketersediaan Staf) --}}
        <div class="flex flex-col gap-3 lg:flex-row lg:items-start" data-papan-tugas
             x-data="{
                seret: null,
                targetId: null,
                mulai(e, jenis, id, asal) {
                    this.seret = { jenis, id, asal };
                    if (e.dataTransfer) {
                        e.dataTransfer.effectAllowed = 'move';
                        e.dataTransfer.setData('text/plain', jenis + ':' + id);
                    }
                },
                // stafId 0 = kolom Belum terbagi: hanya menerima tugas yang dikembalikan
                boleh(stafId) {
                    if (!this.seret) return false;
                    if (stafId === 0) return this.seret.jenis === 'tugas';
                    return this.seret.jenis === 'kamar' || this.seret.asal !== stafId;
                },
                atas(e, stafId) {
                    if (!this.boleh(stafId)) return;
                    e.preventDefault();
                    if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                    this.targetId = stafId;
                },
                keluar(e, el, stafId) {
                    if (this.targetId === stafId && !el.contains(e.relatedTarget)) this.targetId = null;
                },
                jatuhkan(e, stafId) {
                    const s = this.seret;
                    this.selesai();
                    if (!s || (s.jenis === 'tugas' && s.asal === stafId)) return;
                    if (stafId === 0) { if (s.jenis === 'tugas') $wire.kembalikan(s.id); return; }
                    s.jenis === 'kamar' ? $wire.tugaskanManual(s.id, stafId) : $wire.pindahkan(s.id, stafId);
                },
                selesai() {
                    this.seret = null;
                    this.targetId = null;
                },
             }">

            {{-- Belum terbagi: HP berjajar mendatar (geser), laptop kolom kiri lengket dengan grid 2 kolom --}}
            <section class="flex min-w-0 flex-col rounded-2xl border border-cream-300 bg-cream-200 p-3 transition-shadow lg:sticky lg:top-4 lg:max-h-[calc(100vh-7rem)] lg:w-[320px] lg:min-w-[300px] lg:max-w-[340px] lg:flex-none lg:overflow-y-auto"
                     aria-label="Belum terbagi, juga area lepas, untuk mengembalikan tugas yang belum dimulai" data-kolom-belum-terbagi
                     @dragover="atas($event, 0)" @dragenter.prevent="atas($event, 0)" @dragleave="keluar($event, $el, 0)" @drop.prevent="jatuhkan($event, 0)"
                     :class="targetId === 0 ? 'ring-2 ring-clay-500' : ''">
                <div class="flex items-baseline justify-between gap-2">
                    <h2 id="judul-belum-terbagi" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">
                        <span class="lg:hidden">Belum terbagi · {{ $belum->count() }}</span><span class="max-lg:hidden">Belum terbagi ({{ $belum->count() }})</span>
                    </h2>
                    @if ($belum->count() > 2)
                        <span class="text-[11px] text-ink-500 lg:hidden" aria-hidden="true">geser ›</span>
                    @endif
                </div>
                @if ($belum->isEmpty())
                    <p class="mb-0 mt-2 text-[12px] sm:text-[13px] text-ink-500">Semua kamar kotor pada perhitungan terakhir sudah punya tugas.</p>
                @else
                    @if ($pratinjau || $belum->contains(fn ($t) => in_array($t['room_id'], $tidakMuat, true)))
                        <p class="mb-0 mt-1 text-xs text-ink-500" data-belum-terbagi-arahan>Tidak muat di batas beban staf mana pun. Tugaskan ke staf yang hadir (boleh melebihi batas), atau ubah batas di Pengaturan.</p>
                    @endif
                    @if (! $pratinjau && $peringatanManual)
                        <p class="mb-0 mt-2 rounded-lg bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] text-[#7A520C]" role="status" data-peringatan-manual>{{ $peringatanManual }}</p>
                    @endif
                    @error('manual')<p class="mb-0 mt-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                    <ul class="-mx-3 mb-0 mt-2.5 flex list-none snap-x snap-mandatory gap-2 overflow-x-auto px-3 pb-1 scroll-px-3 lg:mx-0 lg:grid lg:grid-cols-2 lg:overflow-visible lg:px-0 lg:pb-0">
                        @foreach ($belum as $t)
                            @php $w = $warnaKamar($t['status']); @endphp
                            <li wire:key="belum-{{ $t['room_id'] }}" class="relative w-[118px] min-w-0 flex-none snap-start lg:w-auto" data-belum-terbagi="{{ $t['nomor'] }}"
                                @if ($bisaTugaskan)
                                    x-data="{ menu: false }" @keydown.escape="menu = false"
                                    draggable="true" @dragstart="mulai($event, 'kamar', {{ $t['room_id'] }}, null)" @dragend="selesai()"
                                    :class="seret && seret.jenis === 'kamar' && seret.id === {{ $t['room_id'] }} && 'opacity-45'"
                                    title="Seret ke kolom staf untuk menugaskan"
                                @endif>
                                <div @class(['flex h-full flex-col overflow-hidden rounded-xl border border-cream-300 bg-cream-50 shadow-wt-xs', 'cursor-grab select-none active:cursor-grabbing' => $bisaTugaskan])>
                                    <div class="flex flex-1">
                                        <div class="flex w-12 flex-none flex-col items-center justify-center py-2" style="background: {{ $w['latar'] }}; color: {{ $w['teks'] }}">
                                            <span class="font-display text-[15px] font-extrabold leading-none tabular-nums max-sm:text-[15px]">{{ $t['nomor'] }}</span>
                                            <span class="mt-1 text-[10px] font-bold leading-none tabular-nums max-sm:text-[10px]">#{{ $t['peringkat'] ?? '—' }}</span>
                                        </div>
                                        <div class="min-w-0 flex-1 px-2 py-1.5 text-[11.5px] leading-snug max-sm:text-[11.5px]">
                                            <div class="font-semibold" style="color: {{ $w['teks'] }}">{{ $statusSingkat($t['status']) }}</div>
                                            <div class="text-ink-500">{{ $angka($t['poin']) }} poin</div>
                                        </div>
                                    </div>
                                    @if ($bisaTugaskan)
                                        <button type="button" @click="menu = !menu" :aria-expanded="menu" aria-haspopup="true"
                                                class="flex h-8 w-full items-center justify-center gap-1 border-0 border-t border-solid border-cream-300 bg-white text-[12px] font-semibold text-brown-800 hover:bg-cream-100 max-sm:text-[12px]"
                                                aria-label="Tugaskan kamar {{ $t['nomor'] }} ke staf">Tugaskan <span aria-hidden="true">⌄</span></button>
                                    @endif
                                </div>
                                @if ($bisaTugaskan)
                                    {{-- HP/tablet: lembar bawah tetap (tidak terpotong daftar geser); laptop: menu di bawah kartu --}}
                                    <div x-show="menu" x-cloak @click.outside="menu = false" role="menu" aria-label="Staf untuk kamar {{ $t['nomor'] }}"
                                         class="z-50 rounded-xl border border-cream-300 bg-cream-50 p-1 text-left shadow-wt-lg max-lg:fixed max-lg:inset-x-3 max-lg:bottom-3 lg:absolute lg:left-0 lg:top-full lg:z-20 lg:mt-1 lg:w-56">
                                        <p class="m-0 px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-[.08em] text-ink-500 lg:hidden">Tugaskan kamar {{ $t['nomor'] }} ke</p>
                                        @forelse ($pilihanStaf as $p)
                                            <button type="button" role="menuitem" @click="menu = false; $wire.tugaskanManual({{ $t['room_id'] }}, {{ $p['id'] }})"
                                                    class="flex w-full items-baseline justify-between gap-2 rounded-md border-0 bg-transparent px-3 py-2 text-left text-[13px] hover:bg-cream-200" data-tugaskan-ke="{{ $p['id'] }}">
                                                <span class="min-w-0 truncate font-semibold text-ink-900">{{ $p['nama'] }}</span>
                                                <span @class(['flex-none text-[11px] tabular-nums', 'text-status-dirty' => $p['sisa'] < $t['poin'], 'text-ink-500' => $p['sisa'] >= $t['poin']])>sisa {{ $angka($p['sisa']) }} poin</span>
                                            </button>
                                        @empty
                                            <p class="m-0 px-3 py-2 text-[12px] text-ink-500">Belum ada staf yang hadir hari ini.</p>
                                        @endforelse
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Kolom per staf --}}
            <div class="grid min-w-0 flex-1 items-start gap-3 sm:grid-cols-2 lg:grid-cols-1 xl:grid-cols-2 2xl:grid-cols-3" data-kolom-staf>
            @foreach ($kolomStaf as $s)
                @php
                    $usul = $pratinjau ? ($usulan['penugasan'][$s['id']] ?? []) : [];
                    $bebanTampil = $pratinjau ? ($usulan['beban'][$s['id']] ?? $s['beban']) : $s['beban'];
                    $milik = $tugasPerStaf[$s['id']] ?? collect();
                    // Beban / batas efektif (BatasBebanStaf) dan persentasenya, bukti keseimbangan beban
                    $persen = $s['batas'] > 0 ? $bebanTampil / $s['batas'] * 100 : 0;
                    $lebih = $bebanTampil > $s['batas'];
                    $sisa = $s['batas'] - $bebanTampil;
                    $bisaLepas = $s['hadir'];
                @endphp
                <section wire:key="staf-{{ $s['id'] }}" data-staf-kartu="{{ $s['id'] }}" aria-label="Kolom {{ $s['nama'] }}"
                         @if ($bisaLepas)
                             @dragover="atas($event, {{ $s['id'] }})"
                             @dragenter.prevent="atas($event, {{ $s['id'] }})"
                             @dragleave="keluar($event, $el, {{ $s['id'] }})"
                             @drop.prevent="jatuhkan($event, {{ $s['id'] }})"
                             :class="targetId === {{ $s['id'] }} ? 'ring-2 ring-clay-500' : ''"
                         @endif
                         @class(['wt-card flex flex-col overflow-hidden rounded-2xl transition-shadow', 'opacity-60' => ! $s['hadir']])>
                    {{-- Kepala: nama dan sumber di kiri, beban dan bilahnya di kanan --}}
                    <div class="flex items-start gap-3 px-3 pb-2.5 pt-3">
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-[13.5px] font-bold text-ink-900 max-sm:text-[13.5px]">{{ $s['nama'] }}</div>
                            <div class="truncate text-[11.5px] text-ink-500 max-sm:text-[11.5px]">
                                {{ $s['hadir'] ? $s['sumberSingkat'] : 'Tidak hadir' }}
                                @if ($s['rangkap']) · rangkap: {{ $s['rangkap'] }}@endif
                            </div>
                        </div>
                        <div class="flex-none text-right" data-batas="{{ $s['id'] }}">
                            <div class="flex items-baseline justify-end gap-1.5">
                                <span @class(['font-display text-[14px] font-extrabold tabular-nums max-sm:text-[14px]', 'text-status-dirty' => $lebih])>{{ $angka($bebanTampil) }}<span class="text-[11.5px] font-semibold text-ink-500 max-sm:text-[11.5px]"> / {{ $angka($s['batas']) }} poin</span></span>
                                <span @class(['text-[11px] font-semibold tabular-nums max-sm:text-[11px]', 'text-status-dirty' => $lebih, 'text-ink-500' => ! $lebih]) data-persen>{{ $angka(round($persen, 1)) }}%</span>
                            </div>
                            <div class="ml-auto mt-1 h-1.5 w-[86px] overflow-hidden rounded-full bg-cream-200" role="progressbar" aria-label="Beban {{ $s['nama'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) min(100, round($persen)) }}">
                                <div @class(['h-full rounded-full', 'bg-status-dirty' => $lebih, 'bg-clay-500' => ! $lebih]) style="width: {{ min(100, round($persen, 1)) }}%"></div>
                            </div>
                            @if ($lebih)
                                <div class="mt-1 text-[11px] font-semibold text-status-dirty max-sm:text-[11px]" data-melebihi-batas>melebihi batas {{ $angka(-$sisa) }} poin</div>
                            @endif
                        </div>
                    </div>

                    {{-- Daftar tugas: baris dengan garis pemisah --}}
                    <ul class="m-0 list-none border-t border-cream-300 p-0 text-[13px]">
                        @foreach ($milik as $t)
                            @php
                                $bisaSeret = $t->status === 'assigned';
                                $wt = $warnaTugas($t->status);
                            @endphp
                            <li wire:key="tugas-{{ $t->id }}"
                                data-tugas-id="{{ $t->id }}"
                                @if ($bisaSeret)
                                    draggable="true"
                                    @dragstart="mulai($event, 'tugas', {{ $t->id }}, {{ $s['id'] }})"
                                    @dragend="selesai()"
                                    :class="seret && seret.jenis === 'tugas' && seret.id === {{ $t->id }} && 'opacity-45'"
                                    title="Seret ke kolom staf lain untuk memindahkan"
                                @endif
                                @class([
                                    'flex items-stretch border-b border-cream-300/70 last:border-b-0',
                                    'cursor-grab select-none hover:bg-cream-100 active:cursor-grabbing' => $bisaSeret,
                                ])>
                                <div class="flex w-[54px] flex-none flex-col items-center justify-center border-l-[3px] py-2" style="background: color-mix(in srgb, {{ $wt['garis'] }} 12%, var(--color-cream-50)); border-left-color: {{ $wt['garis'] }}">
                                    <span class="font-display text-[16px] font-extrabold leading-none tabular-nums max-sm:text-[16px]" style="color: {{ $wt['garis'] }}">{{ $t->room->room_number }}</span>
                                    @if ($t->item)
                                        <span class="mt-1 text-[10.5px] font-bold leading-none tabular-nums text-ink-500 max-sm:text-[10.5px]">#{{ $t->item->priority_rank }}</span>
                                    @endif
                                </div>
                                <div class="flex min-w-0 flex-1 items-center gap-2 px-2.5 py-2">
                                    @if ($bisaSeret)
                                        <svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor" class="flex-none text-ink-500/70" aria-hidden="true">
                                            <circle cx="5" cy="3" r="1.2"/><circle cx="11" cy="3" r="1.2"/>
                                            <circle cx="5" cy="8" r="1.2"/><circle cx="11" cy="8" r="1.2"/>
                                            <circle cx="5" cy="13" r="1.2"/><circle cx="11" cy="13" r="1.2"/>
                                        </svg>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <div class="text-[12.5px] font-bold leading-tight max-sm:text-[12.5px] {{ $wt['teks'] }}">{{ $t->label() }}</div>
                                        <div class="text-[11px] tabular-nums text-ink-500 max-sm:text-[11px]">{{ $angka($t->workload_point) }} poin</div>
                                    </div>
                                    @if ($t->status === 'completed')
                                        <button type="button" wire:click="verifikasi({{ $t->id }})" class="inline-flex h-8 flex-none items-center rounded-[9px] border border-cream-300 bg-white px-3 text-[12px] font-semibold text-brown-800 hover:bg-cream-100 max-sm:text-[12px]">Verifikasi</button>
                                    @elseif ($bisaSeret)
                                        {{-- Tanpa seret (layar sentuh): aksi pindahkan yang sama dengan seret ke kolom staf lain --}}
                                        @php $tujuan = $pilihanStaf->where('id', '!=', $s['id']); @endphp
                                        @if ($tujuan->isNotEmpty())
                                            <span class="relative flex-none">
                                                <select aria-label="Pindahkan kamar {{ $t->room->room_number }} ke staf lain"
                                                        @change="const ke = Number($event.target.value); $event.target.value = ''; if (ke) $wire.pindahkan({{ $t->id }}, ke)"
                                                        class="h-8 w-[92px] lg:pointer-fine:w-[74px] cursor-pointer appearance-none truncate rounded-[9px] border border-cream-300 bg-white py-0 pl-2.5 pr-6 text-[12px] font-semibold text-brown-800">
                                                    <option value="">Pindah</option>
                                                    <optgroup label="Pindahkan ke…">
                                                        @foreach ($tujuan as $p)
                                                            <option value="{{ $p['id'] }}">{{ $p['nama'] }} · sisa {{ $angka($p['sisa']) }} poin</option>
                                                        @endforeach
                                                    </optgroup>
                                                </select>
                                                <span class="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-[11px] text-brown-800" aria-hidden="true">⌄</span>
                                            </span>
                                        @endif
                                        {{-- Tanpa seret: kembalikan ke Belum terbagi --}}
                                        <button type="button" wire:click="kembalikan({{ $t->id }})" class="inline-flex h-8 w-8 flex-none items-center justify-center rounded-[9px] border-0 bg-transparent text-ink-500 hover:bg-cream-200 hover:text-status-dirty"
                                                aria-label="Kembalikan kamar {{ $t->room->room_number }} ke Belum terbagi" title="Kembalikan ke Belum terbagi" data-kembalikan-tugas>
                                            <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 4l8 8M12 4l-8 8"/></svg>
                                        </button>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                        @foreach ($usul as $t)
                            <li wire:key="usul-{{ $s['id'] }}-{{ $t['room_id'] }}" class="flex items-stretch border-b border-cream-300/70 last:border-b-0">
                                <div class="m-1 mr-0 flex w-[50px] flex-none flex-col items-center justify-center rounded-lg border border-dashed border-clay-500 bg-[rgba(181,113,74,.06)] py-1.5">
                                    <span class="font-display text-[16px] font-extrabold leading-none tabular-nums text-clay-600 max-sm:text-[16px]">{{ $t['nomor'] }}</span>
                                    <span class="mt-1 text-[10.5px] font-bold leading-none tabular-nums text-ink-500 max-sm:text-[10.5px]">#{{ $t['peringkat'] }}</span>
                                </div>
                                <div class="flex min-w-0 flex-1 items-center gap-2 px-2.5 py-2">
                                    <div class="min-w-0 flex-1">
                                        <span class="wt-lencana bg-[rgba(181,113,74,.14)] text-clay-600">Usulan</span>
                                        <div class="mt-0.5 text-[11px] tabular-nums text-ink-500 max-sm:text-[11px]">{{ $angka($t['poin']) }} poin</div>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                        @if ($milik->isEmpty() && ! $usul)
                            <li class="px-3 py-2.5 text-[12px] text-ink-500">Belum ada tugas hari ini.</li>
                        @endif
                    </ul>

                    {{-- Area lepas: kaki kartu --}}
                    @if ($bisaLepas)
                        <div class="border-0 border-t border-dashed border-cream-300 bg-cream-100 px-3 py-2.5 text-center text-[12px] transition-colors max-sm:text-[12px]"
                             :class="targetId === {{ $s['id'] }} ? '!border-clay-500 !bg-[rgba(181,113,74,.10)] text-clay-600' : 'text-ink-500'"
                             aria-label="Area lepas untuk {{ $s['nama'] }}, sisa {{ $angka($sisa) }} poin" data-area-lepas="{{ $s['id'] }}">
                            Seret kamar ke sini ·
                            <span @class(['font-semibold tabular-nums', 'text-status-dirty' => $lebih])>{{ $lebih ? 'melebihi batas' : 'sisa '.$angka($sisa).' poin' }}</span>
                        </div>
                    @endif
                </section>
            @endforeach
            </div>
        </div>
    @endif
</div>
