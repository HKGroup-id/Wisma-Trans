@php
    use App\Services\SmartCleaning\PembagianTugasService;

    $angka = fn ($n) => PembagianTugasService::angka($n);
    $gayaStatus = [
        'assigned' => 'bg-cream-200 text-ink-500',
        'in_progress' => 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]',
        'completed' => 'bg-[rgba(92,158,103,.16)] text-status-available',
        'verified' => 'bg-[rgba(92,158,103,.16)] text-status-available',
    ];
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
            <a href="{{ route('staf.housekeeping.prioritas') }}" class="font-semibold">Buka Prioritas Pembersihan</a>
        </div>
    @else
        <div class="mb-4 flex flex-wrap items-center gap-3">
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
                · <a href="{{ route('staf.housekeeping.prioritas') }}">lihat prioritas</a></span>
        </div>

        @foreach (['pembagian', 'ke', 'status'] as $f)
            @error($f)<p class="mb-4 rounded-md border border-[rgba(212,81,74,.3)] bg-[rgba(212,81,74,.06)] px-4 py-3 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
        @endforeach

        @if ($pratinjau)
            <p class="mb-4 rounded-md border border-cream-300 bg-cream-100 px-4 py-3 text-[13px]">
                Usulan Greedy: setiap kamar, menurut urutan prioritas, diberikan ke staf hadir dengan beban terkecil tanpa melewati batasnya. Belum disimpan.
            </p>
        @endif

        {{-- Kartu per staf --}}
        <p class="mb-2 text-[12px] text-ink-500">Seret tugas berstatus <strong>Belum dimulai</strong> ke kartu staf lain untuk memindahkan.</p>
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3"
             x-data="{
                seretId: null,
                asalId: null,
                targetId: null,
                mulai(e, id, stafId) {
                    this.seretId = id;
                    this.asalId = stafId;
                    if (e.dataTransfer) {
                        e.dataTransfer.effectAllowed = 'move';
                        e.dataTransfer.setData('text/plain', String(id));
                    }
                },
                atas(e, stafId) {
                    if (!this.seretId || this.asalId === stafId) return;
                    e.preventDefault();
                    if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                    this.targetId = stafId;
                },
                keluar(e, el, stafId) {
                    if (this.targetId === stafId && !el.contains(e.relatedTarget)) {
                        this.targetId = null;
                    }
                },
                jatuhkan(e, stafId) {
                    const id = this.seretId || Number(e.dataTransfer?.getData('text/plain'));
                    const asal = this.asalId;
                    this.selesai();
                    if (!id || asal === stafId) return;
                    $wire.pindahkan(id, stafId);
                },
                selesai() {
                    this.seretId = null;
                    this.asalId = null;
                    this.targetId = null;
                },
             }">
            @foreach ($staf as $s)
                @php
                    $usul = $pratinjau ? ($usulan['penugasan'][$s['id']] ?? []) : [];
                    $bebanTampil = $pratinjau ? ($usulan['beban'][$s['id']] ?? $s['beban']) : $s['beban'];
                    $milik = $tugasPerStaf[$s['id']] ?? collect();
                @endphp
                <div wire:key="staf-{{ $s['id'] }}"
                     data-staf-kartu="{{ $s['id'] }}"
                     @dragover="atas($event, {{ $s['id'] }})"
                     @dragenter.prevent="atas($event, {{ $s['id'] }})"
                     @dragleave="keluar($event, $el, {{ $s['id'] }})"
                     @drop.prevent="jatuhkan($event, {{ $s['id'] }})"
                     :class="seretId && targetId === {{ $s['id'] }} && asalId !== {{ $s['id'] }} ? 'ring-2 ring-clay-500' : ''"
                     @class(['wt-card flex flex-col p-4 transition-shadow', 'opacity-60' => ! $s['hadir']])>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="truncate font-semibold">{{ $s['nama'] }}</div>
                            <div class="text-[12px] text-ink-500">
                                {{ $s['hadir'] ? $milik->count() + count($usul).' kamar' : 'Tidak hadir' }}
                                @if ($s['rangkap']) · rangkap: {{ $s['rangkap'] }}@endif
                            </div>
                        </div>
                        {{-- Beban / batas efektif (BatasBebanStaf) dan persentasenya, bukti keseimbangan beban --}}
                        @php $persen = $s['batas'] > 0 ? $bebanTampil / $s['batas'] * 100 : 0; @endphp
                        <div class="flex-none text-right" data-batas="{{ $s['id'] }}">
                            <div @class(['font-display text-lg font-extrabold tabular-nums', 'text-status-dirty' => $bebanTampil > $s['batas']])>
                                {{ $angka($bebanTampil) }}<span class="text-[13px] font-semibold text-ink-500"> / {{ $angka($s['batas']) }} poin</span>
                            </div>
                            <div class="text-[11px] text-ink-500"><span class="font-semibold tabular-nums text-ink-900" data-persen>{{ $angka(round($persen, 1)) }}%</span> · {{ $s['sumberSingkat'] }}</div>
                        </div>
                    </div>

                    <ul class="m-0 mt-3 flex list-none flex-col gap-1.5 p-0 text-[13px]">
                        @foreach ($milik as $t)
                            @php $bisaSeret = $t->status === 'assigned'; @endphp
                            <li wire:key="tugas-{{ $t->id }}"
                                data-tugas-id="{{ $t->id }}"
                                @if ($bisaSeret)
                                    draggable="true"
                                    @dragstart="mulai($event, {{ $t->id }}, {{ $s['id'] }})"
                                    @dragend="selesai()"
                                    :class="seretId === {{ $t->id }} && 'opacity-45'"
                                    title="Seret ke kartu staf lain untuk memindahkan"
                                @endif
                                @class([
                                    'flex flex-wrap items-center gap-2 border-t border-cream-300 pt-1.5',
                                    'cursor-grab active:cursor-grabbing select-none rounded-sm hover:bg-cream-100' => $bisaSeret,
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
                                @endif
                            </li>
                        @endforeach
                        @foreach ($usul as $t)
                            <li wire:key="usul-{{ $s['id'] }}-{{ $t['room_id'] }}" class="flex items-center gap-2 border-t border-dashed border-cream-300 pt-1.5">
                                <span class="font-display font-extrabold tabular-nums">{{ $t['nomor'] }}</span>
                                <span class="text-[11px] text-ink-500">{{ $angka($t['poin']) }} poin · #{{ $t['peringkat'] }}</span>
                                <span class="wt-lencana bg-[rgba(181,113,74,.14)] text-clay-600">Usulan</span>
                            </li>
                        @endforeach
                        @if ($milik->isEmpty() && ! $usul)
                            <li class="border-t border-cream-300 pt-1.5 text-[12px] text-ink-500">Belum ada tugas hari ini.</li>
                        @endif
                    </ul>
                </div>
            @endforeach
        </div>

        {{-- Kamar yang belum punya tugas --}}
        @php $belum = $pratinjau ? collect($usulan['belum']) : $menunggu; @endphp
        <div class="wt-card mt-4 p-4">
            <h2 class="m-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">Belum terbagi ({{ $belum->count() }})</h2>
            @if ($belum->isEmpty())
                <p class="mb-0 mt-2 text-[13px] text-ink-500">Semua kamar kotor pada perhitungan terakhir sudah punya tugas.</p>
            @else
                @if ($pratinjau || $belum->contains(fn ($t) => in_array($t['room_id'], $tidakMuat, true)))
                    <p class="mb-0 mt-1 text-xs text-ink-500" data-belum-terbagi-arahan>Tidak muat di batas beban staf mana pun. Tugaskan manual ke staf yang hadir (boleh melebihi batas), atau ubah batas di Pengaturan.</p>
                @endif
                @if (! $pratinjau && $peringatanManual)
                    <p class="mb-0 mt-2 rounded bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] text-[#7A520C]" role="status" data-peringatan-manual>{{ $peringatanManual }}</p>
                @endif
                @error('manual')<p class="mb-0 mt-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                @php
                    // Pilihan staf: hanya yang hadir hari ini, dengan beban saat ini
                    $pilihanStaf = ['' => 'Pilih staf'] + $staf->where('hadir', true)
                        ->mapWithKeys(fn ($s) => [(string) $s['id'] => $s['nama'].' · '.$angka($s['beban']).'/'.$angka($s['batas']).' poin'])->all();
                @endphp
                <div @class(['mt-3', 'flex flex-wrap gap-2' => $pratinjau || ! $bolehManual, 'grid gap-2 sm:grid-cols-2 xl:grid-cols-3' => ! $pratinjau && $bolehManual])>
                    @foreach ($belum as $t)
                        @if (! $pratinjau && $bolehManual)
                            <div wire:key="belum-{{ $t['room_id'] }}" x-data="{ ke: '' }" class="flex flex-col gap-2 rounded-md border border-cream-300 bg-cream-100 px-3 py-2.5 text-[13px]" data-belum-terbagi="{{ $t['nomor'] }}">
                                <div class="flex items-baseline gap-2">
                                    <span class="font-display font-extrabold tabular-nums">{{ $t['nomor'] }}</span>
                                    <span class="text-[11px] text-ink-500">#{{ $t['peringkat'] ?? '—' }} · {{ $t['status'] }} · {{ $angka($t['poin']) }} poin</span>
                                </div>
                                <div class="flex gap-2">
                                    <x-staf.pilih model="ke" label="Staf untuk kamar {{ $t['nomor'] }}" :pilihan="$pilihanStaf" class="min-w-0 flex-1" />
                                    <button type="button" @click="$wire.tugaskanManual({{ $t['room_id'] }}, Number(ke) || 0)" wire:loading.attr="disabled" wire:target="tugaskanManual"
                                            class="h-10 flex-none rounded border-0 bg-brown-800 px-3 text-xs font-bold text-cream-50 hover:bg-brown-900 disabled:opacity-60" data-tugaskan-manual>Tugaskan</button>
                                </div>
                            </div>
                        @else
                            <span wire:key="belum-{{ $t['room_id'] }}" class="inline-flex items-center gap-2 rounded-md border border-cream-300 bg-cream-100 px-3 py-1.5 text-[13px]">
                                <span class="font-display font-extrabold tabular-nums">{{ $t['nomor'] }}</span>
                                <span class="text-[11px] text-ink-500">#{{ $t['peringkat'] ?? '—' }} · {{ $t['status'] }} · {{ $angka($t['poin']) }} poin</span>
                            </span>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</div>
