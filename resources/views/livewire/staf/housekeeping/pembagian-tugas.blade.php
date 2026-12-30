@php
    use App\Enums\RoomStatus;
    use App\Services\SmartCleaning\PembagianTugasService;

    $angka = fn ($n) => PembagianTugasService::angka($n);
    $gayaStatus = [
        'assigned' => 'bg-cream-200 text-ink-500',
        'in_progress' => 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]',
        'completed' => 'bg-[rgba(92,158,103,.16)] text-status-available',
        'verified' => 'bg-[rgba(92,158,103,.16)] text-status-available',
    ];
    // Status singkat kartu kamar: Kotor (kosong kotor) atau Terisi kotor
    $statusSingkat = fn (string $label) => match ($label) {
        RoomStatus::VacantDirty->label() => 'Kotor',
        RoomStatus::OccupiedDirty->label() => 'Terisi kotor',
        default => $label,
    };
    // "Rahmat Hidayat" menjadi "RH"
    $inisial = fn (string $nama) => collect(preg_split('/\s+/u', trim($nama)))->filter()->take(2)
        ->map(fn ($k) => mb_strtoupper(mb_substr($k, 0, 1)))->implode('');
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
        <div class="mb-3 flex flex-wrap items-center gap-3">
            @if (! $pratinjau)
                <button type="button" wire:click="buatUsulan" @disabled($menunggu->isEmpty())
                        class="h-10 rounded border-0 bg-clay-500 px-4 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-50">Buat usulan</button>
            @else
                <button type="button" wire:click="simpan" wire:loading.attr="disabled" wire:target="simpan"
                        class="h-10 rounded border-0 bg-clay-500 px-4 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-70">Simpan pembagian</button>
                <button type="button" wire:click="batalUsulan" class="wt-btn-sm h-10">Batal</button>
            @endif
            <button type="button" wire:click="bagiUlang" wire:confirm="Tugas yang belum dimulai dilepas lalu dibagi lagi. Lanjutkan?" class="wt-btn-sm h-10">Bagi ulang</button>
            <span class="text-[13px] text-ink-500" data-diperbarui>
                @if ($sumber)
                    Diperbarui otomatis pukul {{ $usulan['batch']->generated_at->format('H.i') }} WITA ({{ $sumber }})
                @else
                    Prioritas dihitung ulang {{ $usulan['batch']->generated_at->format('H.i') }} WITA
                @endif
                · <a href="{{ route('staf.housekeeping.prioritas') }}" class="pointer-coarse:py-3">lihat prioritas</a></span>
        </div>

        {{-- Ringkasan papan: kamar kotor, yang sudah terbagi, kapasitas tim (jumlah batas staf hadir) dan poin terpakai --}}
        <p class="m-0 mb-4 flex flex-wrap items-center gap-x-4 gap-y-1 text-[13px] text-ink-500" data-ringkasan-papan>
            <span><span class="font-semibold tabular-nums text-ink-900">{{ $ringkasan['kotor'] }}</span> kamar kotor</span>
            <span><span class="font-semibold tabular-nums text-ink-900">{{ $ringkasan['terbagi'] }}</span> sudah terbagi</span>
            <span>Kapasitas tim <span @class(['font-semibold tabular-nums', 'text-status-dirty' => $ringkasan['terpakai'] > $ringkasan['kapasitas'], 'text-ink-900' => $ringkasan['terpakai'] <= $ringkasan['kapasitas']])>{{ $angka($ringkasan['terpakai']) }} / {{ $angka($ringkasan['kapasitas']) }} poin</span> terpakai</span>
            @if ($tidakHadir)
                <span>Tidak hadir hari ini: {{ implode(', ', $tidakHadir) }}</span>
            @endif
        </p>

        @foreach (['pembagian', 'ke', 'status'] as $f)
            @error($f)<p class="mb-4 rounded-md border border-[rgba(212,81,74,.3)] bg-[rgba(212,81,74,.06)] px-4 py-3 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
        @endforeach

        @if ($pratinjau)
            <p class="mb-4 rounded-md border border-cream-300 bg-cream-100 px-4 py-3 text-[13px]">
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

            {{-- Kolom Belum terbagi: kartu kamar kecil dari prioritas tertinggi --}}
            <section class="flex flex-col rounded-md border border-cream-300 bg-cream-200 p-3 transition-shadow lg:sticky lg:top-4 lg:max-h-[calc(100vh-7rem)] lg:w-[340px] lg:flex-none lg:overflow-y-auto"
                     aria-label="Belum terbagi, juga area lepas, untuk mengembalikan tugas yang belum dimulai" data-kolom-belum-terbagi
                     @dragover="atas($event, 0)" @dragenter.prevent="atas($event, 0)" @dragleave="keluar($event, $el, 0)" @drop.prevent="jatuhkan($event, 0)"
                     :class="targetId === 0 ? 'ring-2 ring-clay-500' : ''">
                <h2 id="judul-belum-terbagi" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">Belum terbagi ({{ $belum->count() }})</h2>
                @if ($belum->isEmpty())
                    <p class="mb-0 mt-2 text-[13px] text-ink-500">Semua kamar kotor pada perhitungan terakhir sudah punya tugas.</p>
                @else
                    @if ($pratinjau || $belum->contains(fn ($t) => in_array($t['room_id'], $tidakMuat, true)))
                        <p class="mb-0 mt-1 text-xs text-ink-500" data-belum-terbagi-arahan>Tidak muat di batas beban staf mana pun. Tugaskan ke staf yang hadir (boleh melebihi batas), atau ubah batas di Pengaturan.</p>
                    @endif
                    @if (! $pratinjau && $peringatanManual)
                        <p class="mb-0 mt-2 rounded bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] text-[#7A520C]" role="status" data-peringatan-manual>{{ $peringatanManual }}</p>
                    @endif
                    @error('manual')<p class="mb-0 mt-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                    <ul class="m-0 mt-3 grid list-none grid-cols-2 gap-2 p-0">
                        @foreach ($belum as $t)
                            <li wire:key="belum-{{ $t['room_id'] }}" class="relative min-w-0" data-belum-terbagi="{{ $t['nomor'] }}"
                                @if ($bisaTugaskan)
                                    x-data="{ menu: false }" @keydown.escape="menu = false"
                                    draggable="true" @dragstart="mulai($event, 'kamar', {{ $t['room_id'] }}, null)" @dragend="selesai()"
                                    :class="seret && seret.jenis === 'kamar' && seret.id === {{ $t['room_id'] }} && 'opacity-45'"
                                    title="Seret ke kolom staf untuk menugaskan"
                                @endif>
                                <div @class(['flex h-full flex-col gap-1 rounded-md border border-cream-300 bg-cream-50 px-2.5 py-2 text-[13px] shadow-wt-xs', 'cursor-grab select-none active:cursor-grabbing' => $bisaTugaskan])>
                                    <div class="flex items-baseline justify-between gap-2">
                                        <span class="font-display text-[15px] font-extrabold tabular-nums">{{ $t['nomor'] }}</span>
                                        <span class="text-[11px] font-semibold tabular-nums text-clay-600">#{{ $t['peringkat'] ?? '—' }}</span>
                                    </div>
                                    <div class="text-[11px] leading-snug text-ink-500">{{ $statusSingkat($t['status']) }} · {{ $angka($t['poin']) }} poin</div>
                                    @if ($bisaTugaskan)
                                        <button type="button" @click="menu = !menu" :aria-expanded="menu" aria-haspopup="true"
                                                class="mt-1 h-7 rounded border border-cream-300 bg-transparent px-2 text-left text-[12px] font-semibold text-brown-800 hover:bg-cream-200 pointer-coarse:h-11"
                                                aria-label="Tugaskan kamar {{ $t['nomor'] }} ke staf">Tugaskan ke…</button>
                                    @endif
                                </div>
                                @if ($bisaTugaskan)
                                    <div x-show="menu" x-cloak @click.outside="menu = false" role="menu" aria-label="Staf untuk kamar {{ $t['nomor'] }}"
                                         class="absolute left-0 top-full z-20 mt-1 w-56 rounded-lg border border-cream-300 bg-cream-50 p-1 text-left shadow-wt-lg">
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
                         @class(['wt-card flex flex-col p-3 transition-shadow', 'opacity-60' => ! $s['hadir']])>
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-brown-800 font-display text-[12px] font-bold text-cream-50" aria-hidden="true">{{ $inisial($s['nama']) }}</span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate font-semibold">{{ $s['nama'] }}</div>
                            <div class="truncate text-[12px] text-ink-500">
                                {{ $s['hadir'] ? $s['sumberSingkat'] : 'Tidak hadir' }}
                                @if ($s['rangkap']) · rangkap: {{ $s['rangkap'] }}@endif
                            </div>
                        </div>
                    </div>

                    {{-- Bilah beban: beban / batas poin dan persen; merah bila melebihi batas --}}
                    <div class="mt-3" data-batas="{{ $s['id'] }}">
                        <div class="flex items-baseline justify-between gap-2">
                            <div @class(['font-display text-[15px] font-extrabold tabular-nums', 'text-status-dirty' => $lebih])>
                                {{ $angka($bebanTampil) }}<span class="text-[12px] font-semibold text-ink-500"> / {{ $angka($s['batas']) }} poin</span>
                            </div>
                            <span @class(['text-[12px] font-semibold tabular-nums', 'text-status-dirty' => $lebih, 'text-ink-900' => ! $lebih]) data-persen>{{ $angka(round($persen, 1)) }}%</span>
                        </div>
                        <div class="mt-1 h-1.5 overflow-hidden rounded-full bg-cream-200" role="progressbar" aria-label="Beban {{ $s['nama'] }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) min(100, round($persen)) }}">
                            <div @class(['h-full rounded-full', 'bg-status-dirty' => $lebih, 'bg-clay-500' => ! $lebih]) style="width: {{ min(100, round($persen, 1)) }}%"></div>
                        </div>
                        @if ($lebih)
                            <div class="mt-1 text-[11px] font-semibold text-status-dirty" data-melebihi-batas>melebihi batas {{ $angka(-$sisa) }} poin</div>
                        @endif
                    </div>

                    <ul class="m-0 mt-3 flex list-none flex-col gap-1.5 p-0 text-[13px]">
                        @foreach ($milik as $t)
                            @php $bisaSeret = $t->status === 'assigned'; @endphp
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
                                    'flex flex-wrap items-center gap-2 rounded-md border border-cream-300 bg-cream-50 px-2.5 py-1.5',
                                    'cursor-grab select-none hover:bg-cream-100 active:cursor-grabbing' => $bisaSeret,
                                ])>
                                @if ($bisaSeret)
                                    <svg width="12" height="12" viewBox="0 0 16 16" fill="currentColor" class="flex-none text-ink-500/70" aria-hidden="true">
                                        <circle cx="5" cy="3" r="1.2"/><circle cx="11" cy="3" r="1.2"/>
                                        <circle cx="5" cy="8" r="1.2"/><circle cx="11" cy="8" r="1.2"/>
                                        <circle cx="5" cy="13" r="1.2"/><circle cx="11" cy="13" r="1.2"/>
                                    </svg>
                                @endif
                                <span class="font-display font-extrabold tabular-nums">{{ $t->room->room_number }}</span>
                                <span class="text-[11px] text-ink-500">{{ $angka($t->workload_point) }} poin @if ($t->item) · #{{ $t->item->priority_rank }}@endif</span>
                                <span class="wt-lencana {{ $gayaStatus[$t->status] ?? 'wt-lencana-netral' }}">{{ $t->label() }}</span>
                                @if ($t->status === 'completed')
                                    <span class="ml-auto flex gap-1.5">
                                        <button type="button" wire:click="verifikasi({{ $t->id }})" class="wt-btn-sm h-7 px-2 text-[12px]">Verifikasi</button>
                                    </span>
                                @elseif ($bisaSeret)
                                    {{-- Tanpa seret: kembalikan ke Belum terbagi --}}
                                    <button type="button" wire:click="kembalikan({{ $t->id }})" class="ml-auto h-7 rounded border-0 bg-transparent px-1.5 text-[12px] font-semibold text-clay-600 hover:underline pointer-coarse:h-11"
                                            aria-label="Kembalikan kamar {{ $t->room->room_number }} ke Belum terbagi" title="Kembalikan ke Belum terbagi" data-kembalikan-tugas>Lepas</button>
                                    {{-- Tanpa seret (layar sentuh): aksi pindahkan yang sama dengan seret ke kolom staf lain --}}
                                    @php $tujuan = $pilihanStaf->where('id', '!=', $s['id']); @endphp
                                    @if ($tujuan->isNotEmpty())
                                        <select aria-label="Pindahkan kamar {{ $t->room->room_number }} ke staf lain"
                                                @change="const ke = Number($event.target.value); $event.target.value = ''; if (ke) $wire.pindahkan({{ $t->id }}, ke)"
                                                class="h-8 w-full rounded border border-cream-300 bg-cream-50 px-2 text-[12px] text-brown-800 pointer-coarse:h-11">
                                            <option value="">Pindahkan ke…</option>
                                            @foreach ($tujuan as $p)
                                                <option value="{{ $p['id'] }}">{{ $p['nama'] }} · sisa {{ $angka($p['sisa']) }} poin</option>
                                            @endforeach
                                        </select>
                                    @endif
                                @endif
                            </li>
                        @endforeach
                        @foreach ($usul as $t)
                            <li wire:key="usul-{{ $s['id'] }}-{{ $t['room_id'] }}" class="flex items-center gap-2 rounded-md border border-dashed border-clay-500 bg-[rgba(181,113,74,.06)] px-2.5 py-1.5">
                                <span class="font-display font-extrabold tabular-nums">{{ $t['nomor'] }}</span>
                                <span class="text-[11px] text-ink-500">{{ $angka($t['poin']) }} poin · #{{ $t['peringkat'] }}</span>
                                <span class="wt-lencana bg-[rgba(181,113,74,.14)] text-clay-600">Usulan</span>
                            </li>
                        @endforeach
                        @if ($milik->isEmpty() && ! $usul)
                            <li class="text-[12px] text-ink-500">Belum ada tugas hari ini.</li>
                        @endif
                    </ul>

                    {{-- Area lepas --}}
                    @if ($bisaLepas)
                        <div class="mt-3 rounded-md border-2 border-dashed px-3 py-3 text-center text-[12px] transition-colors"
                             :class="targetId === {{ $s['id'] }} ? 'border-clay-500 bg-[rgba(181,113,74,.08)] text-clay-600' : 'border-cream-300 text-ink-500'"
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
