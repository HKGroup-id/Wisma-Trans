{{--
    Kartu "Tugas saya hari ini" Dashboard Housekeeping (App\Livewire\Staf\Dashboard\TugasKamarSaya): urut prioritas sama
    dengan Tugas Saya; Mulai/Selesai hanya untuk tugas pengguna ini; yang selesai pudar di bawah.
--}}
@php
    $persen = $total ? (int) round($selesai / $total * 100) : 0;
    $tombol = 'inline-flex h-11 min-w-[88px] items-center justify-center rounded-lg border-0 px-4 text-[13px] font-semibold text-cream-50 disabled:opacity-70';
@endphp
<section class="wt-card rounded-xl" aria-labelledby="judul-tugas-kamar" data-tugas-kamar-saya>
    <header class="border-b border-cream-300 px-4 py-3 sm:px-5">
        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <h2 id="judul-tugas-kamar" class="m-0 font-sans text-[15px] font-semibold normal-case tracking-normal text-ink-900">Tugas saya hari ini</h2>
            @if ($total)
                <span class="text-[12px] sm:text-[13px] tabular-nums text-ink-500" data-kemajuan-tugas>urut prioritas · {{ $selesai }} dari {{ $total }} selesai</span>
            @endif
        </div>
        @if ($total)
            <div class="mt-2.5 h-1 overflow-hidden rounded-full bg-cream-200" role="progressbar" aria-label="Kemajuan tugas" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $selesai }}">
                <div class="h-full rounded-full bg-status-available transition-[width] duration-500" style="width: {{ $persen }}%"></div>
            </div>
        @endif
    </header>

    @if ($tugas->isEmpty())
        <div class="p-4 sm:p-5">
            @if (! $dibagi)
                <p class="m-0 rounded-lg border border-dashed border-[rgba(232,172,69,.7)] bg-[rgba(232,172,69,.1)] px-4 py-3 text-[13px] text-[#7A520C]" data-belum-dibagi>
                    Belum ada pembagian tugas hari ini. Tunggu Manager membagi tugas, atau lihat <a href="{{ route('staf.housekeeping.prioritas') }}" class="font-semibold text-[#7A520C] underline">Prioritas pembersihan</a>.
                </p>
            @else
                <p class="m-0 text-[12px] sm:text-[13px] text-ink-500" data-tanpa-tugas>Tidak ada kamar yang ditugaskan kepada Anda hari ini.</p>
            @endif
        </div>
    @else
        <ol class="m-0 list-none p-0">
            @foreach ($tugas as $i => $t)
                @php
                    $room = $t->room;
                    $beres = in_array($t->status, ['completed', 'verified'], true);
                    $urut = $t->item?->priority_rank;
                @endphp
                <li wire:key="tk-{{ $t->id }}" data-tugas="{{ $t->id }}" data-status-tugas="{{ $t->status }}"
                    @class(['flex min-w-0 items-center gap-3 border-t border-cream-200 px-4 py-3 first:border-t-0 sm:px-5', 'opacity-60' => $beres, 'bg-[rgba(91,127,166,.06)]' => $t->status === 'in_progress'])>
                    <span @class(['flex h-8 w-8 flex-none items-center justify-center rounded-full text-[13px] font-bold tabular-nums',
                        'bg-[#2B211A] text-cream-50' => $urut === 1 && ! $beres, 'bg-cream-200 text-ink-900' => $urut !== 1 || $beres])
                          title="{{ $urut ? 'Prioritas #'.$urut : 'Tanpa peringkat' }}">{{ $urut ?? '–' }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-baseline gap-x-2">
                            <span class="font-display text-[22px] font-extrabold leading-none tabular-nums text-ink-900">{{ $room->room_number }}</span>
                            <span class="inline-flex items-center gap-1.5 text-[12px] text-ink-500"><span class="h-2 w-2 rounded-full" style="background-color: {{ $room->status->color() }}"></span>{{ $room->status->label() }} · {{ $room->roomType?->name }}</span>
                        </span>
                        @if ($beres)
                            <span class="mt-0.5 block text-[12px] text-ink-500">Selesai {{ $t->completed_at?->format('H.i') }}</span>
                        @else
                            <span class="mt-0.5 block truncate text-[12px] text-ink-500">
                                @unless ($t->task_date->isToday())<span class="font-semibold text-status-dirty">Belum selesai sejak {{ $t->task_date->translatedFormat('j M') }} · </span>@endunless
                                {{ $alasan[$room->id] ?? ($t->status === 'in_progress' ? 'Sedang dibersihkan' : 'Kamar ditugaskan') }}
                                @if ($t->item?->preference_score !== null)<span class="tabular-nums"> · skor {{ number_format((float) $t->item->preference_score, 3, ',', '.') }}</span>@endif
                            </span>
                        @endif
                    </span>
                    @if ($beres)
                        <span class="flex-none whitespace-nowrap rounded-full bg-[rgba(92,158,103,.14)] px-2.5 py-1 text-[12px] font-semibold text-status-available" data-selesai>Selesai ✓</span>
                    @elseif ($t->status === 'in_progress')
                        <button type="button" wire:click="selesai({{ $t->id }})" wire:loading.attr="disabled" wire:target="selesai({{ $t->id }})" class="{{ $tombol }} bg-status-available hover:opacity-90" data-tombol-selesai>Selesai</button>
                    @else
                        <button type="button" wire:click="mulai({{ $t->id }})" wire:loading.attr="disabled" wire:target="mulai({{ $t->id }})" class="{{ $tombol }} bg-clay-500 hover:bg-clay-600" data-tombol-mulai>Mulai</button>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</section>
