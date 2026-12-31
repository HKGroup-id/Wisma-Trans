@php
    use App\Enums\RoomStatus;
    use App\Livewire\Staf\Kamar\RiwayatStatus;
    use Illuminate\Support\Carbon;

    $lencana = fn (?RoomStatus $s) => $s
        ? '<span class="wt-lencana wt-st-lencana" style="'.$s->gaya().'">'.e($s->label()).'</span>'
        : '<span class="text-ink-500">—</span>';
    // Catatan: kode RSV-xxxx dan MNT-xxxx ditebalkan (gaya teks saja, tanpa tautan)
    $catatan = fn (?string $note) => filled($note)
        ? preg_replace('/\b(?:RSV|MNT)-\d+\b/', '<strong class="font-bold text-clay-600">$0</strong>', e($note))
        : '—';
    // Baris halaman aktif dikelompokkan per tanggal perubahan; data turunan dihitung sekali untuk tabel (md+) dan daftar (HP)
    $kelompok = collect($logs->items())->map(function ($l) use ($sebelum) {
        $lalu = $sebelum[$l->id] ?? null;

        return (object) [
            'l' => $l,
            'statusLalu' => $lalu?->status_lalu ? RoomStatus::tryFrom($lalu->status_lalu) : null,
            'lama' => $lalu?->waktu_lalu ? RiwayatStatus::lama((int) Carbon::parse($lalu->waktu_lalu)->diffInSeconds($l->changed_at)) : '—',
        ];
    })->groupBy(fn ($x) => $x->l->changed_at->toDateString());
    $jumlahSaringan = collect([$kamar, $status, $staf])->filter(fn ($v) => filled($v))->count();
    $panah = '<svg class="flex-none text-cream-400" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
@endphp

<div x-data="{ saring: false }" @keydown.escape.window="saring && (saring = false)">
    {{-- Penyaring. md+: satu baris seperti biasa (membungkus, satu baris di 2xl). HP: cari selebar penuh, lalu rentang tanggal + tombol Saring;
         ketiga pilihan yang sama tampil di lembar bawah saat tombol Saring ditekan. --}}
    <div class="mb-4 flex flex-wrap items-center gap-2.5 2xl:flex-nowrap">
        <label class="relative block w-full md:w-auto md:min-w-[180px] md:flex-1">
            <span class="sr-only">Cari di catatan</span>
            <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
            <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari catatan: RSV-0012, MNT-0006" class="wt-input pl-9">
        </label>
        <div x-cloak class="md:contents" :class="saring ? 'max-md:fixed max-md:inset-0 max-md:z-[350] max-md:flex max-md:flex-col max-md:justify-end' : 'max-md:hidden'" data-lembar-saring>
            <div class="absolute inset-0 bg-[rgba(30,22,17,.45)] md:hidden" @click="saring = false" aria-hidden="true"></div>
            <div class="relative md:contents max-md:flex max-md:flex-col max-md:gap-3 max-md:rounded-t-[22px] max-md:bg-cream-50 max-md:px-4 max-md:pb-[max(16px,env(safe-area-inset-bottom))] max-md:pt-2.5 max-md:shadow-wt-lg max-md:[&_.wt-isian-lebar>div.absolute]:bottom-[calc(100%+6px)] max-md:[&_.wt-isian-lebar>div.absolute]:top-auto"
                 :role="saring ? 'dialog' : null" :aria-modal="saring ? 'true' : null" aria-labelledby="judul-saring">
                <span class="mx-auto block h-1 w-10 rounded-full bg-cream-300 md:hidden" aria-hidden="true"></span>
                <div class="flex items-center justify-between gap-3 md:hidden">
                    <h2 id="judul-saring" class="m-0 font-display text-[15px] font-extrabold text-ink-900">Saring riwayat</h2>
                    <button type="button" wire:click="resetSaringan" class="border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 pointer-coarse:py-3">Atur ulang</button>
                </div>
                {{-- Dropdown panel staf: pilihan disorot saat diarahkan kursor; daftar panjang (kamar) punya kotak cari --}}
                <x-staf.pilih model="$wire.kamar" x-on:change="$wire.$commit()" :nilai="$kamar" label="Kamar" class="w-full md:w-[148px] md:flex-none"
                              :pilihan="['' => 'Semua kamar'] + collect($kamarPilihan)->mapWithKeys(fn ($no, $id) => [$id => 'Kamar '.$no])->all()" />
                <x-staf.pilih model="$wire.status" x-on:change="$wire.$commit()" :nilai="$status" label="Status baru" class="w-full md:w-[190px] md:flex-none"
                              :pilihan="['' => 'Semua status'] + collect(RoomStatus::cases())->mapWithKeys(fn ($s) => [$s->value => ['label' => $s->label(), 'warna' => $s->color()]])->all()" />
                <x-staf.pilih model="$wire.staf" x-on:change="$wire.$commit()" :nilai="$staf" label="Diubah oleh" class="w-full md:w-[170px] md:flex-none"
                              :pilihan="['' => 'Semua staf', 'sistem' => 'Sistem'] + collect($stafPilihan)->all()" />
                <button type="button" @click="saring = false" class="mt-1 h-12 rounded-xl border-0 bg-brown-800 text-[14px] font-semibold text-cream-50 hover:bg-brown-900 md:hidden">Selesai</button>
            </div>
        </div>
        {{-- Satu kotak rentang tanggal ("16 – 22 Des 2026"); wire:key ikut nilai supaya kotak dipasang ulang saat Atur ulang --}}
        <div wire:ignore wire:key="rentang-{{ $dari }}-{{ $sampai }}" x-data="rentangTanggal({ wire: true })" class="relative min-w-0 flex-1 md:w-[240px] md:flex-none" data-rentang-tanggal>
            <input type="hidden" x-ref="dari" value="{{ $dari }}">
            <input type="hidden" x-ref="sampai" value="{{ $sampai }}">
            <svg class="pointer-events-none absolute left-3 top-1/2 z-[1] -translate-y-1/2 text-clay-600" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4.5" width="18" height="16.5" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/></svg>
            <input type="text" x-ref="tampil" placeholder="Pilih rentang tanggal" aria-label="Rentang tanggal perubahan" autocomplete="off" class="wt-input pl-9 tabular-nums">
        </div>
        <button type="button" @click="saring = true" :aria-expanded="saring" aria-haspopup="dialog"
                class="wt-btn-outline inline-flex h-10 flex-none items-center gap-1.5 whitespace-nowrap px-3.5 md:hidden" data-tombol-saring>
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
            Saring
            @if ($jumlahSaringan > 0)
                <span class="inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-brown-800 px-1 text-[11px] font-bold leading-none text-cream-50" data-jumlah-saringan>{{ $jumlahSaringan }}</span>
            @endif
        </button>
        <button type="button" wire:click="resetSaringan" title="Kembalikan semua penyaring"
                class="wt-btn-sm hidden h-10 flex-none items-center gap-1.5 whitespace-nowrap md:inline-flex">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
            Atur ulang
        </button>
    </div>

    {{-- md+: tabel per kelompok tanggal --}}
    <div class="wt-card @container hidden overflow-x-auto shadow-wt-xs md:block">
        <table class="w-full min-w-[960px] border-collapse">
            <thead><tr>
                <th class="wt-th">Jam</th><th class="wt-th">Kamar</th><th class="wt-th">Perubahan status</th>
                <th class="wt-th">Lama sebelumnya</th><th class="wt-th">Diubah oleh</th><th class="wt-th">Catatan</th>
            </tr></thead>
            <tbody>
                @forelse ($kelompok as $tanggal => $baris)
                    <tr wire:key="tgl-{{ $tanggal }}" data-kelompok-tanggal="{{ $tanggal }}">
                        <td colspan="6" class="border-t border-cream-300 bg-cream-100 px-4 py-2">
                            <span class="text-[13px] font-bold text-ink-900">{{ Carbon::parse($tanggal)->translatedFormat('l, j M Y') }}</span>
                            <span class="ml-2 text-[12px] text-ink-500">{{ $baris->count() }} perubahan</span>
                        </td>
                    </tr>
                    @foreach ($baris as $x)
                        @php $l = $x->l; @endphp
                        <tr wire:key="log-{{ $l->id }}" data-log="{{ $l->id }}" class="transition-colors hover:bg-row-hover">
                            <td class="wt-td whitespace-nowrap text-[13px] tabular-nums">{{ $l->changed_at->format('H.i') }}</td>
                            <td class="wt-td border-l-[3px] border-l-[var(--st)] bg-[var(--st-bg)]" style="{{ $l->status->gaya() }}">
                                <button type="button" wire:click="lini({{ $l->room_id }})" class="border-0 bg-transparent p-0 font-display text-[15px] font-extrabold tabular-nums text-[var(--st-tx)] hover:underline" title="Lini masa kamar {{ $l->room?->room_number }}">{{ $l->room?->room_number }}</button>
                            </td>
                            <td class="wt-td">
                                <div class="flex items-center gap-1.5"><span data-sebelum>{!! $lencana($x->statusLalu) !!}</span>{!! $panah !!}{!! $lencana($l->status) !!}</div>
                            </td>
                            <td class="wt-td whitespace-nowrap text-[13px]" data-lama>{{ $x->lama }}</td>
                            <td class="wt-td text-[13px]">{{ $l->changedBy?->name ?? 'Sistem' }}</td>
                            <td class="wt-td max-w-[320px] text-[12px] text-ink-500 sm:text-[13px]">{!! $catatan($l->note) !!}</td>
                        </tr>
                    @endforeach
                @empty
                    <x-staf.baris-kosong kolom="6">Tidak ada perubahan status pada {{ $rentangTeks }}.</x-staf.baris-kosong>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- HP (< 768px): daftar baris ringkas per kelompok tanggal --}}
    <div class="wt-card overflow-hidden rounded-2xl shadow-wt-xs md:hidden" data-riwayat-ringkas>
        @forelse ($kelompok as $tanggal => $baris)
            <div wire:key="tgl-hp-{{ $tanggal }}" class="flex items-baseline justify-between gap-2 border-t border-cream-300 bg-cream-100 px-3.5 py-2 first:border-t-0">
                <span class="text-[13px] font-bold text-ink-900">{{ Carbon::parse($tanggal)->translatedFormat('l, j M Y') }}</span>
                <span class="flex-none text-[12px] text-ink-500">{{ $baris->count() }} perubahan</span>
            </div>
            @foreach ($baris as $x)
                @php $l = $x->l; @endphp
                <div wire:key="log-hp-{{ $l->id }}" class="flex border-t border-cream-300" data-log-ringkas="{{ $l->id }}">
                    <div class="flex w-[58px] flex-none flex-col items-center justify-center gap-0.5 border-l-[3px] border-l-[var(--st)] bg-[var(--st-bg)] py-2" style="{{ $l->status->gaya() }}">
                        <button type="button" wire:click="lini({{ $l->room_id }})" class="border-0 bg-transparent p-0 font-display text-[0.9375rem] font-extrabold leading-none tabular-nums text-[var(--st-tx)]" title="Lini masa kamar {{ $l->room?->room_number }}">{{ $l->room?->room_number }}</button>
                        <span class="text-[10.5px] tabular-nums text-ink-500">{{ $l->changed_at->format('H.i') }}</span>
                    </div>
                    <div class="min-w-0 flex-1 px-3 py-2">
                        <div class="flex min-w-0 items-center gap-1">
                            <span class="flex-none text-[11.5px] text-ink-500">{{ $x->statusLalu?->label() ?? '—' }}</span>
                            <span class="flex-none text-[11px] text-cream-400" aria-hidden="true">→</span>
                            <span class="min-w-0 truncate text-[12.5px] font-bold" style="color: {{ $l->status->warna()['teks'] }}">{{ $l->status->label() }}</span>
                            <span class="ml-auto flex-none pl-1 text-[11px] text-ink-500">{{ $x->lama }}</span>
                        </div>
                        <div class="mt-0.5 flex min-w-0 items-baseline gap-2">
                            <span class="min-w-0 flex-1 truncate text-[12px] text-ink-500">{!! $catatan($l->note) !!}</span>
                            <span class="flex-none text-[11px] text-ink-500">{{ $l->changedBy ? \Illuminate\Support\Str::before($l->changedBy->name, ' ') : 'Sistem' }}</span>
                        </div>
                    </div>
                </div>
            @endforeach
        @empty
            <div class="px-4 py-10 text-center text-[13px] text-ink-500">Tidak ada perubahan status pada {{ $rentangTeks }}.</div>
        @endforelse
    </div>
    {{ $logs->links('partials.halaman') }}

    @if ($lini)
        <div class="wt-modal fixed inset-0 z-[340] flex items-center justify-center p-4" x-on:keydown.escape.window="$wire.tutupLini()">
            <div wire:click="tutupLini" class="absolute inset-0 bg-[rgba(62,42,28,.44)]"></div>
            <div role="dialog" aria-modal="true" aria-labelledby="lini-judul" class="wt-dialog relative flex max-h-[92dvh] w-[640px] max-w-full animate-wt-fade flex-col overflow-hidden rounded-md border border-cream-300 bg-cream-50 shadow-wt-lg">
                <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-6 py-4">
                    <div class="min-w-0 flex-1">
                        <div id="lini-judul" class="font-display text-[17px] font-extrabold uppercase tracking-[.04em]">Lini masa kamar {{ $lini['room']->room_number }}</div>
                        <div class="mt-0.5 text-[12px] sm:text-[13px] text-ink-500">{{ $rentangTeks }} · sekarang {{ $lini['room']->status->label() }}</div>
                    </div>
                    <button type="button" wire:click="tutupLini" class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 flex-none items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200" aria-label="Tutup"><x-staf.ikon nama="tutup" ukuran="16" /></button>
                </div>
                <div class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-6 py-5">
                    <section>
                        <div class="wt-field-label mb-2">Total waktu per status dalam rentang</div>
                        @if ($lini['total'] === [])
                            <p class="m-0 text-[12px] sm:text-[13px] text-ink-500">Belum ada catatan status untuk kamar ini.</p>
                        @else
                            <ul class="m-0 flex list-none flex-col gap-1.5 p-0 text-[13px]" data-total-status>
                                @foreach ($lini['total'] as $s => $detik)
                                    <li class="flex items-center justify-between gap-3"><span>{!! $lencana(RoomStatus::from($s)) !!}</span><span class="tabular-nums">{{ RiwayatStatus::lama($detik) }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                    <section>
                        <div class="wt-field-label mb-2">Urutan perubahan</div>
                        <ol class="m-0 list-none border-l-2 border-cream-300 pl-5">
                            @if ($lini['awal'])
                                <li class="relative pb-3 text-[12px] sm:text-[13px] text-ink-500">
                                    <span class="absolute -left-[27px] top-1.5 h-2.5 w-2.5 rounded-full bg-cream-400"></span>
                                    Awal rentang: {!! $lencana($lini['awal']->status) !!} sejak {{ $lini['awal']->changed_at->translatedFormat('j M Y, H.i') }}
                                </li>
                            @endif
                            @forelse ($lini['log'] as $l)
                                <li class="relative pb-3 text-[13px]">
                                    <span class="absolute -left-[27px] top-1.5 h-2.5 w-2.5 rounded-full" style="background-color: {{ $l->status->color() }}"></span>
                                    <div class="flex flex-wrap items-center gap-2">{!! $lencana($l->status) !!}<span class="text-ink-500">{{ $l->changed_at->translatedFormat('j M Y, H.i') }} · {{ $l->changedBy?->name ?? 'Sistem' }}</span></div>
                                    @if ($l->note)
                                        <div class="mt-0.5 text-ink-500">
                                            {!! preg_replace_callback('/MNT-\d+/', fn ($m) => isset($lini['tautan'][$m[0]]) ? '<a href="'.e($lini['tautan'][$m[0]]).'" class="font-semibold text-clay-600">'.$m[0].'</a>' : $m[0], e($l->note)) !!}
                                        </div>
                                    @endif
                                </li>
                            @empty
                                <li class="text-[12px] sm:text-[13px] text-ink-500">Tidak ada perubahan dalam rentang ini.</li>
                            @endforelse
                        </ol>
                    </section>
                </div>
            </div>
        </div>
    @endif
</div>
