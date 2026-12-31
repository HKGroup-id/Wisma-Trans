@php
    use App\Services\SmartCleaning\PembagianTugasService;

    $angka = fn ($n) => PembagianTugasService::angka($n);

    // Urutan kerja (PembagianTugasService::urutkan): sedang dikerjakan, peringkat batch prioritas terbaru, tanpa peringkat, selesai.
    // Nomor urut dihitung dari urutan itu (tugas selesai tanpa nomor), lalu dikelompokkan tanpa mengubah urutannya.
    $urutan = 0;
    $nomor = [];
    foreach ($tugas as $t) {
        if (! in_array($t->status, ['completed', 'verified'], true)) {
            $nomor[$t->id] = ++$urutan;
        }
    }
    $sekarang = $tugas->where('status', 'in_progress');
    $berikutnya = $tugas->where('status', 'assigned');
    $sudah = $tugas->whereIn('status', ['completed', 'verified']);

    $total = $hariIni->count();
    $keliling = 2 * M_PI * 36;
    $busur = $total > 0 ? $keliling * min(1, $selesai / $total) : 0;

    $judulBagian = 'm-0 mb-2 flex items-center gap-2 font-display text-[12px] font-extrabold uppercase tracking-[.08em] text-ink-900 max-sm:text-[12px]';
    $bulatan = 'inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-cream-200 px-1.5 text-[11px] font-bold tabular-nums text-ink-900 max-sm:text-[11px]';
@endphp

<div class="mx-auto max-w-[640px]">
    {{-- Ringkasan: lingkaran kemajuan dan beban --}}
    <div class="mb-5 flex items-center gap-4 rounded-[18px] border border-cream-300 bg-cream-50 p-4" data-ringkasan-tugas>
        <div class="relative h-[84px] w-[84px] flex-none">
            <svg viewBox="0 0 84 84" class="h-full w-full -rotate-90" aria-hidden="true">
                <circle cx="42" cy="42" r="36" fill="none" stroke="var(--color-cream-200)" stroke-width="8" />
                @if ($busur > 0)
                    <circle cx="42" cy="42" r="36" fill="none" stroke="var(--color-status-available)" stroke-width="8" stroke-linecap="round"
                            stroke-dasharray="{{ round($busur, 2) }} {{ round($keliling, 2) }}" />
                @endif
            </svg>
            <div class="absolute inset-0 flex flex-col items-center justify-center leading-none">
                <span class="font-display text-[20px] font-extrabold tabular-nums max-sm:text-[20px] {{ $total ? 'text-ink-900' : 'text-ink-500' }}">{{ $selesai }}/{{ $total }}</span>
                <span class="mt-0.5 text-[10px] text-ink-500 max-sm:text-[10px]">selesai</span>
            </div>
        </div>
        <div class="min-w-0 flex-1">
            <h2 class="m-0 font-display text-[15px] font-extrabold text-ink-900 max-sm:text-[15px]">Tugas hari ini</h2>
            <p class="m-0 mt-0.5 text-[13.5px] font-semibold text-ink-900 max-sm:text-[13.5px]">{{ $selesai }} dari {{ $total }} kamar selesai</p>
            <p class="m-0 text-[12.5px] text-ink-500 max-sm:text-[12.5px]">Beban {{ $angka($beban) }} / {{ $angka($batas) }} poin</p>
            <x-staf.pantau :jalan="$pantauJalan" class="mt-1 text-[11.5px] text-ink-500" />
        </div>
    </div>

    @error('status')
        <p class="mb-4 rounded-xl border border-[rgba(212,81,74,.3)] bg-[rgba(212,81,74,.06)] px-4 py-3 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>
    @enderror

    @if ($tugas->isEmpty())
        <div class="wt-card px-6 py-12 text-center text-sm text-ink-500">Belum ada tugas untuk Anda hari ini.</div>
    @endif

    {{-- Sekarang: tugas yang sedang dikerjakan --}}
    @if ($sekarang->isNotEmpty())
        <section class="mb-5" aria-labelledby="judul-sekarang">
            <h3 id="judul-sekarang" class="{{ $judulBagian }}">Sekarang <span class="{{ $bulatan }}">{{ $sekarang->count() }}</span></h3>
            @foreach ($sekarang as $t)
                @php
                    $room = $t->room;
                    $ket = $keterangan[$room->id] ?? null;
                    $w = $room->status->warna();
                @endphp
                <div wire:key="tugas-{{ $t->id }}" class="mb-3 overflow-hidden rounded-[20px] border-2 border-[#5B7FA6] bg-cream-50 shadow-[0_6px_18px_rgba(46,32,20,.08)]">
                    @if ($selesaiId === $t->id)
                        <div class="bg-[rgba(92,158,103,.12)] px-4 py-2 text-[12.5px] font-bold text-status-available max-sm:text-[12.5px]">Tandai kamar {{ $room->room_number }} selesai</div>
                        <form wire:submit="selesai" novalidate class="flex flex-col gap-3 p-4">
                            <x-staf.isian nama="catatan" label="Catatan (opsional)">
                                <input type="text" wire:model="catatan" maxlength="255" placeholder="Contoh: handuk diganti, sabun habis" @class(['wt-input h-11', 'is-invalid' => $errors->has('catatan')])>
                            </x-staf.isian>
                            <div class="flex gap-2">
                                <button type="submit" wire:loading.attr="disabled" wire:target="selesai" class="h-[54px] flex-1 rounded-xl border-0 bg-status-available font-display text-[15px] font-bold text-cream-50 disabled:opacity-70 max-sm:text-[15px]">Tandai selesai</button>
                                <button type="button" wire:click="batalSelesai" class="h-[54px] rounded-xl border border-cream-300 bg-white px-5 text-[13.5px] font-semibold text-brown-800 max-sm:text-[13.5px]">Batal</button>
                            </div>
                        </form>
                    @else
                        <div class="bg-[rgba(91,127,166,.10)] px-4 py-2 text-[12.5px] font-bold text-[#3F6D9E] max-sm:text-[12.5px]" data-urutan-tugas="{{ $nomor[$t->id] }}">Sedang dikerjakan · urutan {{ $nomor[$t->id] }}</div>
                        <div class="flex gap-3.5 p-4">
                            <div class="flex h-[92px] w-[92px] flex-none flex-col items-center justify-center rounded-2xl" style="background: {{ $w['latar'] }}">
                                <span class="text-[9px] font-bold uppercase tracking-[.14em] text-ink-500 max-sm:text-[9px]">Kamar</span>
                                <span class="font-display text-[34px] font-extrabold leading-none tabular-nums max-sm:text-[34px]" style="color: {{ $w['teks'] }}">{{ $room->room_number }}</span>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-[14px] font-bold text-ink-900 max-sm:text-[14px]">{{ $room->roomType?->name }}</div>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <span class="wt-lencana" style="background: {{ $w['badge'] }}; color: {{ $w['teks'] }}">{{ $room->status->label() }}</span>
                                    <span class="text-[12px] text-ink-500 max-sm:text-[12px]">{{ $angka($t->workload_point) }} poin</span>
                                </div>
                                @if ($ket)
                                    <div class="mt-1.5 text-[12.5px] text-ink-900 max-sm:text-[12.5px]">{{ $ket['C1'] }}</div>
                                    <div class="text-[12px] text-ink-500 max-sm:text-[12px]">Kotor {{ $ket['C3'] }}</div>
                                @endif
                                @unless ($t->task_date->isToday())
                                    <div class="mt-1.5 text-[12.5px] font-bold text-status-dirty max-sm:text-[12.5px]">Belum selesai sejak {{ $t->task_date->translatedFormat('j M') }}. Selesaikan dulu.</div>
                                @endunless
                            </div>
                        </div>
                        <div class="px-4 pb-4">
                            <button type="button" wire:click="bukaSelesai({{ $t->id }})"
                                    class="h-[54px] w-full rounded-xl border-0 bg-status-available font-display text-[16px] font-bold text-cream-50 max-sm:text-[16px]">✓ Selesai</button>
                        </div>
                    @endif
                </div>
            @endforeach
        </section>
    @endif

    {{-- Berikutnya: tugas yang belum dimulai --}}
    @if ($berikutnya->isNotEmpty())
        <section class="mb-5" aria-labelledby="judul-berikutnya">
            <h3 id="judul-berikutnya" class="{{ $judulBagian }}">Berikutnya <span class="{{ $bulatan }}">{{ $berikutnya->count() }}</span></h3>
            <ul class="wt-card m-0 list-none overflow-hidden rounded-2xl p-0">
                @foreach ($berikutnya as $t)
                    @php
                        $room = $t->room;
                        $ket = $keterangan[$room->id] ?? null;
                        $w = $room->status->warna();
                    @endphp
                    <li wire:key="tugas-{{ $t->id }}" class="flex items-stretch border-b border-cream-300/70 last:border-b-0">
                        <div class="flex w-16 flex-none flex-col items-center justify-center border-l-[3px] py-2.5" style="background: color-mix(in srgb, {{ $w['utama'] }} 14%, var(--color-cream-50)); border-left-color: {{ $w['utama'] }}">
                            <span class="font-display text-[20px] font-extrabold leading-none tabular-nums max-sm:text-[20px]" style="color: {{ $w['teks'] }}">{{ $room->room_number }}</span>
                            <span class="mt-1 text-[10px] font-semibold leading-none text-ink-500 max-sm:text-[10px]" data-urutan-tugas="{{ $nomor[$t->id] }}">Urutan {{ $nomor[$t->id] }}</span>
                        </div>
                        <div class="flex min-w-0 flex-1 items-center gap-3 px-3 py-2.5">
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-[13px] font-bold text-ink-900 max-sm:text-[13px]">{{ $room->roomType?->name }}</div>
                                <div class="truncate text-[12px] max-sm:text-[12px]"><span class="font-semibold" style="color: {{ $w['teks'] }}">{{ $room->status->label() }}</span><span class="text-ink-500"> · {{ $angka($t->workload_point) }} poin</span></div>
                                @if ($ket)
                                    <div class="truncate text-[11.5px] text-ink-500 max-sm:text-[11.5px]" title="{{ $ket['C1'] }}">{{ $ket['C1'] }} · kotor {{ $ket['C3'] }}</div>
                                @endif
                                @unless ($t->task_date->isToday())
                                    <div class="mt-0.5 text-[12px] font-bold text-status-dirty max-sm:text-[12px]">Belum selesai sejak {{ $t->task_date->translatedFormat('j M') }}. Selesaikan dulu.</div>
                                @endunless
                            </div>
                            <button type="button" wire:click="mulai({{ $t->id }})" wire:loading.attr="disabled" wire:target="mulai({{ $t->id }})"
                                    class="h-11 flex-none rounded-xl border-0 bg-clay-500 px-5 font-display text-[14px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-70 max-sm:text-[14px]">Mulai</button>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Selesai --}}
    @if ($sudah->isNotEmpty())
        <section class="mb-5" aria-labelledby="judul-selesai">
            <h3 id="judul-selesai" class="{{ $judulBagian }}">Selesai <span class="{{ $bulatan }}">{{ $sudah->count() }}</span></h3>
            <ul class="wt-card m-0 list-none overflow-hidden rounded-2xl p-0 opacity-80">
                @foreach ($sudah as $t)
                    <li wire:key="tugas-{{ $t->id }}" class="flex items-center gap-2.5 border-b border-cream-300/70 px-3 py-2.5 last:border-b-0">
                        <span class="flex h-[22px] w-[22px] flex-none items-center justify-center rounded-full bg-status-available text-cream-50" aria-hidden="true">
                            <svg width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 8.5l3 3 6-7"/></svg>
                        </span>
                        <span class="font-display text-[15px] font-extrabold tabular-nums text-ink-900 max-sm:text-[15px]">{{ $t->room->room_number }}</span>
                        <span class="min-w-0 flex-1 truncate text-[12px] text-ink-500 max-sm:text-[12px]">{{ $t->room->roomType?->name }}</span>
                        <span class="flex-none text-[12px] font-semibold text-status-available max-sm:text-[12px]">{{ $t->label() }} {{ $t->completed_at?->format('H.i') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
</div>
