@php
    use App\Services\Reservasi\FolioService;

    $rp = fn ($n) => FolioService::rp($n);
    $warna = ['terlambat' => '#D4514A', 'hari-ini' => '#D69A2E', 'menginap' => '#5B86B8'];
@endphp

<div>
    {{-- Baru saja check-out (dari halaman check-out): tawaran cetak atau kirim nota --}}
    @if ($selesai)
        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)] px-4 py-3 text-[13px]" role="status" data-tawaran-nota>
            <span class="min-w-0 flex-1"><strong>{{ $selesai->reservation_code }} sudah check-out.</strong> {{ $urlNotaSelesai ? 'Cetak atau kirim nota ke tamu?' : '' }}</span>
            @if ($urlNotaSelesai)
                <a href="{{ $urlNotaSelesai }}" target="_blank" rel="noopener" class="wt-btn-sm h-9 hover:no-underline">Cetak nota</a>
                @if ($bolehKelola)
                    <button type="button" wire:click="kirimNota" wire:loading.attr="disabled" wire:target="kirimNota" class="wt-btn-sm h-9">Kirim nota (WhatsApp)</button>
                @endif
            @endif
            <button type="button" wire:click="tutupTawaran" class="flex h-8 w-8 flex-none items-center justify-center rounded border-0 bg-transparent text-ink-500 hover:bg-cream-200" aria-label="Tutup"><x-staf.ikon nama="tutup" ukuran="14" /></button>
        </div>
    @endif

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <label class="relative block min-w-0 flex-[1_1_240px] sm:max-w-[320px]">
            <span class="sr-only">Cari tamu menginap</span>
            <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
            <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Nomor kamar, kode, atau nama" class="wt-input pl-9">
        </label>
        <span class="text-[13px] text-ink-500">{{ $jumlahTamu }} reservasi menginap · batas check-out pukul {{ $jamKeluar }} WITA</span>
        <x-staf.pantau :jalan="$pantauJalan" class="ml-auto text-[12px] text-ink-500" />
    </div>

    @if ($jumlahTamu === 0)
        <div class="wt-card px-6 py-12 text-center text-sm text-ink-500">Tidak ada tamu menginap{{ $cari !== '' ? ' dengan kata kunci itu' : '' }}.</div>
    @else
        <div class="flex min-w-0 flex-col gap-6">
            @foreach ($kelompok as $k => $g)
                @continue($g['isi']->isEmpty())
                <section id="{{ $k }}" class="min-w-0 scroll-mt-20" aria-label="{{ $g['label'] }}">
                    <h2 class="m-0 mb-2.5 flex items-center gap-2 font-display text-[12px] font-bold uppercase tracking-[.08em]">
                        <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ $warna[$k] }}"></span>
                        {{ $g['label'] }}
                        <span class="rounded-full bg-cream-200 px-2 py-0.5 text-[11px] tabular-nums text-ink-500">{{ $g['isi']->count() }}</span>
                    </h2>
                    <div class="wt-card relative overflow-x-auto shadow-wt-xs">
                        <table class="w-full min-w-[720px] border-collapse">
                            <thead><tr><th class="wt-th">Kamar</th><th class="wt-th">Tamu</th><th class="wt-th">Reservasi</th><th class="wt-th">Keluar</th><th class="wt-th text-right">Sisa tagihan</th><th class="wt-th"><span class="sr-only">Aksi</span></th></tr></thead>
                            <tbody>
                                @foreach ($g['isi'] as $x)
                                    @php $urlProses = route('staf.check-out.proses', ['kode' => $x['r']->reservation_code]); @endphp
                                    {{-- Seluruh baris membuka halaman check-out reservasi ini --}}
                                    <tr wire:key="co-{{ $x['r']->id }}" x-data @click="if (!$event.target.closest('a')) Livewire.navigate(@js($urlProses))" class="cursor-pointer hover:bg-row-hover" data-baris-check-out>
                                        <td class="wt-td font-display text-[15px] font-extrabold tabular-nums"><a href="{{ $urlProses }}" wire:navigate class="text-ink-900 pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center hover:text-ink-900 hover:no-underline">{{ $x['kamar'] ?: '—' }}</a></td>
                                        <td class="wt-td">
                                            <div class="font-semibold">{{ $x['r']->customer?->full_name }}</div>
                                            @if ($x['r']->institution)<div class="text-[11px] text-ink-500">{{ $x['r']->institution->name }}</div>@endif
                                        </td>
                                        <td class="wt-td tabular-nums text-[13px]">{{ $x['r']->reservation_code }}</td>
                                        <td @class(['wt-td whitespace-nowrap text-[13px]', 'font-semibold text-status-dirty' => $k === 'terlambat'])>
                                            {{ \Illuminate\Support\Carbon::parse($x['keluar'])->translatedFormat('j M Y') }}
                                        </td>
                                        <td class="wt-td text-right tabular-nums">
                                            @if ($x['sisa'] > 0)
                                                <span class="font-semibold">{{ $rp($x['sisa']) }}</span>
                                            @elseif ($x['piutang'] > 0)
                                                <span class="text-[12px] text-ink-500">Piutang {{ $rp($x['piutang']) }}</span>
                                            @else
                                                <span class="wt-lencana bg-[rgba(92,158,103,.16)] text-status-available">Lunas</span>
                                            @endif
                                        </td>
                                        <td class="wt-td text-right"><a href="{{ $urlProses }}" wire:navigate class="wt-btn-sm h-9 whitespace-nowrap hover:no-underline" data-buka-check-out>{{ $bolehKelola ? 'Check-out' : 'Lihat' }}</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endforeach
        </div>
    @endif

</div>
