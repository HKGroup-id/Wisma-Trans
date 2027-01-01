{{--
    Kartu "Tugas saya hari ini" Dashboard Housekeeping (App\Livewire\Staf\Dashboard\TugasKamarSaya): urut prioritas sama
    dengan Tugas Saya; Mulai/Selesai hanya untuk tugas pengguna ini; yang selesai pudar di bawah. Gaya Dashboard Manager
    versi 4: cincin kemajuan di kepala, tiap tugas satu ubin krem. HP: nomor kamar lalu titik status + alasan; lg: ditambah
    label status, tipe, dan skor.
--}}
@php
    $persen = $total ? (int) round($selesai / $total * 100) : 0;
    $lingkar = 2 * M_PI * 17;
    $tombol = 'inline-flex h-9 min-w-16 flex-none items-center justify-center rounded-[10px] border-0 px-3 text-[13px] font-semibold text-cream-50 disabled:opacity-70 lg:h-10 lg:min-w-20 lg:px-4';
@endphp
<section class="wt-card rounded-[20px] p-4 lg:p-[18px]" aria-labelledby="judul-tugas-kamar" data-tugas-kamar-saya>
    <div class="flex items-center justify-between gap-3">
        <div class="min-w-0">
            <h2 id="judul-tugas-kamar" class="m-0 whitespace-nowrap font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900">Tugas saya hari ini</h2>
            @if ($total)
                <p class="m-0 mt-1 text-[12.5px] tabular-nums text-ink-500" data-kemajuan-tugas><strong class="font-semibold text-ink-900">{{ $selesai }} dari {{ $total }} selesai</strong><span class="max-lg:hidden"> · urut prioritas</span></p>
            @endif
        </div>
        @if ($total)
            <div class="relative h-[42px] w-[42px] flex-none" role="progressbar" aria-label="Kemajuan tugas" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $selesai }}"
                 aria-valuetext="{{ $selesai }} dari {{ $total }} selesai">
                <svg width="42" height="42" viewBox="0 0 42 42" class="-rotate-90" aria-hidden="true">
                    <circle cx="21" cy="21" r="17" fill="none" stroke="var(--color-cream-200)" stroke-width="4" />
                    <circle cx="21" cy="21" r="17" fill="none" stroke="var(--color-status-available)" stroke-width="4" stroke-linecap="round"
                            stroke-dasharray="{{ round($lingkar * $persen / 100, 2) }} {{ round($lingkar, 2) }}" class="transition-[stroke-dasharray] duration-500" />
                </svg>
                <span class="absolute inset-0 flex items-center justify-center text-[10.5px] font-extrabold tabular-nums text-ink-900">{{ $persen }}%</span>
            </div>
        @endif
    </div>

    @if ($tugas->isEmpty())
        @if (! $dibagi)
            <div class="mt-3 flex items-start gap-3 rounded-[14px] border border-dashed border-[rgba(232,172,69,.6)] bg-[rgba(232,172,69,.10)] p-3.5" data-belum-dibagi>
                <span class="flex h-7 w-7 flex-none items-center justify-center rounded-full bg-[rgba(232,172,69,.18)] text-[#7A520C]"><x-staf.ikon nama="jam" ukuran="15" /></span>
                <p class="m-0 min-w-0 self-center text-[13px] font-semibold text-[#7A520C]">
                    <span class="lg:hidden">Belum ada pembagian tugas hari ini.<a href="{{ route('staf.housekeeping.prioritas') }}" class="mt-1 block text-clay-600 hover:text-brown-800 hover:no-underline pointer-coarse:-my-2 pointer-coarse:py-2">Lihat prioritas pembersihan ›</a></span>
                    <span class="max-lg:hidden">Belum ada pembagian tugas hari ini. Tunggu Manager membagi tugas, atau lihat <a href="{{ route('staf.housekeeping.prioritas') }}" class="font-semibold text-[#7A520C] underline">Prioritas pembersihan</a>.</span>
                </p>
            </div>
        @else
            <p class="m-0 mt-3 rounded-[14px] bg-cream-100 p-3 text-center text-[12.5px] text-ink-500" data-tanpa-tugas>Tidak ada kamar yang ditugaskan kepada Anda hari ini.</p>
        @endif
    @else
        <ol class="m-0 mt-3 flex list-none flex-col gap-2 p-0">
            @foreach ($tugas as $i => $t)
                @php
                    $room = $t->room;
                    $beres = in_array($t->status, ['completed', 'verified'], true);
                    $urut = $t->item?->priority_rank;
                    $titik = '<span class="h-2 w-2 flex-none rounded-full" style="background-color: '.e($room->status->color()).'" aria-hidden="true"></span>';
                @endphp
                <li wire:key="tk-{{ $t->id }}" data-tugas="{{ $t->id }}" data-status-tugas="{{ $t->status }}"
                    @class(['flex min-w-0 items-center gap-3 rounded-[14px] p-3', 'opacity-60' => $beres,
                        'bg-[rgba(91,127,166,.08)]' => $t->status === 'in_progress', 'bg-cream-100' => $t->status !== 'in_progress'])>
                    <span @class(['flex h-7 w-7 flex-none items-center justify-center rounded-full text-[12.5px] font-bold tabular-nums',
                        'bg-[#2B211A] text-cream-50' => $urut === 1 && ! $beres, 'bg-cream-200 text-ink-900' => $urut !== 1 || $beres])
                          title="{{ $urut ? 'Prioritas #'.$urut : 'Tanpa peringkat' }}">{{ $urut ?? '–' }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="flex min-w-0 flex-wrap items-baseline gap-x-2">
                            <span class="font-display text-[20px] font-extrabold leading-none tabular-nums text-ink-900">{{ $room->room_number }}</span>
                            <span class="inline-flex min-w-0 items-center gap-1.5 text-[12px] text-ink-500 max-lg:hidden">{!! $titik !!}{{ $room->status->label() }} · {{ $room->roomType?->name }}</span>
                        </span>
                        @if ($beres)
                            <span class="mt-1 block text-[12px] text-ink-500">Selesai {{ $t->completed_at?->format('H.i') }}</span>
                        @else
                            <span class="mt-1 flex min-w-0 items-center gap-1.5 text-[12px] text-ink-500">
                                <span class="contents lg:hidden">{!! $titik !!}</span>
                                <span class="min-w-0 truncate">
                                    @unless ($t->task_date->isToday())<span class="font-semibold text-status-dirty">Belum selesai sejak {{ $t->task_date->translatedFormat('j M') }} · </span>@endunless
                                    {{ $alasan[$room->id] ?? ($t->status === 'in_progress' ? 'Sedang dibersihkan' : 'Kamar ditugaskan') }}
                                    @if ($t->item?->preference_score !== null)<span class="tabular-nums max-lg:hidden"> · skor {{ number_format((float) $t->item->preference_score, 3, ',', '.') }}</span>@endif
                                </span>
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
