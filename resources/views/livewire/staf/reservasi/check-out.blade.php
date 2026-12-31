@php
    use App\Services\Reservasi\FolioService;

    $rp = fn ($n) => FolioService::rp($n);
    $warna = ['terlambat' => '#D4514A', 'hari-ini' => '#D69A2E', 'menginap' => '#5B86B8'];
    // Tombol aksi: terlambat dan hari ini berwarna (perlu ditindak), masih menginap bergaris
    $gayaAksi = fn (string $k) => in_array($k, ['terlambat', 'hari-ini'], true)
        ? 'border-clay-500 bg-clay-500 text-cream-50 hover:border-clay-600 hover:bg-clay-600 hover:text-cream-50'
        : 'border-cream-300 bg-white text-brown-800 hover:bg-cream-100 hover:text-brown-800';
    $tglKeluar = fn ($x) => \Illuminate\Support\Carbon::parse($x['keluar'])->translatedFormat('j M Y');
@endphp

<div>
    {{-- Baru saja check-out (dari halaman check-out): tawaran cetak atau kirim nota --}}
    @if ($selesai)
        <div class="mb-4 flex flex-wrap items-center gap-x-3 gap-y-2.5 rounded-[14px] border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)] px-4 py-3 text-[13px]" role="status" data-tawaran-nota>
            <span class="min-w-0 flex-1 max-sm:basis-[calc(100%-44px)]"><strong>{{ $selesai->reservation_code }} sudah check-out.</strong> {{ $urlNotaSelesai ? 'Cetak atau kirim nota ke tamu?' : '' }}</span>
            <button type="button" wire:click="tutupTawaran" class="flex h-8 w-8 flex-none items-center justify-center rounded border-0 bg-transparent text-ink-500 hover:bg-cream-200 sm:order-last" aria-label="Tutup"><x-staf.ikon nama="tutup" ukuran="14" /></button>
            @if ($urlNotaSelesai)
                {{-- HP: kedua tombol berdampingan selebar penuh di bawah teks --}}
                <div class="flex gap-2 max-sm:w-full">
                    <a href="{{ $urlNotaSelesai }}" target="_blank" rel="noopener"
                       class="inline-flex h-[36px] items-center justify-center whitespace-nowrap rounded-[10px] border border-cream-300 bg-white px-3.5 text-[12.5px] font-bold text-brown-800 hover:bg-cream-100 hover:text-brown-800 hover:no-underline max-sm:flex-1 max-sm:text-[12.5px]">Cetak nota</a>
                    @if ($bolehKelola)
                        <button type="button" wire:click="kirimNota" wire:loading.attr="disabled" wire:target="kirimNota"
                                class="inline-flex h-[36px] items-center justify-center whitespace-nowrap rounded-[10px] border border-cream-300 bg-white px-3.5 text-[12.5px] font-bold text-brown-800 hover:bg-cream-100 disabled:opacity-60 max-sm:flex-1 max-sm:text-[12.5px]"><span class="max-sm:hidden">Kirim nota (WhatsApp)</span><span class="sm:hidden">Kirim nota (WA)</span></button>
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- Laptop: cari, ringkasan, Diperbarui (kanan) satu baris; HP: cari selebar penuh, ringkasan dan Diperbarui dua baris kecil di bawahnya --}}
    <div class="mb-4 flex flex-col gap-1.5 sm:flex-row sm:flex-wrap sm:items-center sm:gap-x-4 sm:gap-y-2">
        <label class="relative block w-full min-w-0 sm:w-[340px] sm:flex-none">
            <span class="sr-only">Cari tamu menginap</span>
            <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
            <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Nomor kamar, kode, atau nama" class="wt-input !h-[44px] !min-h-[44px] !rounded-xl pl-9">
        </label>
        <span class="min-w-0 text-[12.5px] text-ink-500 max-sm:mt-1 max-sm:text-[12.5px]" data-ringkasan-check-out><strong class="font-bold text-ink-900">{{ $jumlahTamu }} reservasi menginap</strong> · batas check-out pukul {{ $jamKeluar }} WITA</span>
        <x-staf.pantau :jalan="$pantauJalan" class="text-[12px] text-ink-500 max-sm:text-[11.5px] sm:ml-auto" />
    </div>

    @if ($jumlahTamu === 0)
        <div class="wt-card px-6 py-12 text-center text-sm text-ink-500">Tidak ada tamu menginap{{ $cari !== '' ? ' dengan kata kunci itu' : '' }}.</div>
    @else
        <div class="flex min-w-0 flex-col gap-6">
            @foreach ($kelompok as $k => $g)
                @continue($g['isi']->isEmpty())
                <section id="{{ $k }}" class="min-w-0 scroll-mt-20" aria-label="{{ $g['label'] }}">
                    <h2 class="m-0 mb-2.5 flex items-center gap-2 font-display text-[12px] font-extrabold uppercase tracking-[.08em] max-sm:text-[12px]">
                        <span class="h-2.5 w-2.5 flex-none rounded-full" style="background-color: {{ $warna[$k] }}"></span>
                        {{ $g['label'] }}
                        <span class="inline-flex h-5 min-w-[22px] items-center justify-center rounded-full bg-cream-200 px-1.5 text-[11px] tabular-nums text-ink-500">{{ $g['isi']->count() }}</span>
                    </h2>

                    {{-- Laptop/tablet: tabel --}}
                    <div class="wt-card relative hidden overflow-x-auto rounded-2xl shadow-wt-xs sm:block">
                        <table class="w-full min-w-[720px] border-collapse">
                            <thead class="bg-cream-200"><tr><th class="wt-th">Kamar</th><th class="wt-th">Tamu</th><th class="wt-th">Reservasi</th><th class="wt-th">Keluar</th><th class="wt-th text-right">Sisa tagihan</th><th class="wt-th"><span class="sr-only">Aksi</span></th></tr></thead>
                            <tbody>
                                @foreach ($g['isi'] as $x)
                                    @php $urlProses = route('staf.check-out.proses', ['kode' => $x['r']->reservation_code]); @endphp
                                    {{-- Seluruh baris membuka halaman check-out reservasi ini --}}
                                    <tr wire:key="co-{{ $x['r']->id }}" x-data @click="if (!$event.target.closest('a')) Livewire.navigate(@js($urlProses))" class="cursor-pointer hover:bg-row-hover" data-baris-check-out>
                                        <td class="wt-td font-display text-[16px] font-extrabold tabular-nums"><a href="{{ $urlProses }}" wire:navigate class="text-ink-900 pointer-coarse:inline-flex pointer-coarse:min-h-11 pointer-coarse:min-w-11 pointer-coarse:items-center hover:text-ink-900 hover:no-underline">{{ $x['kamar'] ?: '—' }}</a></td>
                                        <td class="wt-td">
                                            <div class="text-[14px] font-bold text-ink-900">{{ $x['r']->customer?->full_name }}</div>
                                            @if ($x['r']->institution)<div class="text-[11.5px] text-ink-500">{{ $x['r']->institution->name }}</div>@endif
                                        </td>
                                        <td class="wt-td tabular-nums text-[13px]">{{ $x['r']->reservation_code }}</td>
                                        <td @class(['wt-td whitespace-nowrap text-[13px]', 'font-bold text-status-dirty' => $k === 'terlambat'])>{{ $tglKeluar($x) }}</td>
                                        <td class="wt-td text-right tabular-nums">
                                            @if ($x['sisa'] > 0)
                                                <span class="font-semibold">{{ $rp($x['sisa']) }}</span>
                                            @elseif ($x['piutang'] > 0)
                                                <span class="text-[12px] text-ink-500">Piutang {{ $rp($x['piutang']) }}</span>
                                            @else
                                                <span class="wt-lencana bg-[rgba(92,158,103,.16)] text-status-available">Lunas</span>
                                            @endif
                                        </td>
                                        <td class="wt-td text-right"><a href="{{ $urlProses }}" wire:navigate @class(['inline-flex h-9 items-center justify-center whitespace-nowrap rounded-[10px] border px-4 font-display text-[13px] font-bold hover:no-underline', $gayaAksi($k)]) data-buka-check-out>{{ $bolehKelola ? 'Check-out' : 'Lihat' }}</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- HP: kartu per reservasi; seluruh kartu membuka halaman check-out --}}
                    <div class="flex flex-col gap-2.5 sm:hidden">
                        @foreach ($g['isi'] as $x)
                            @php
                                $urlProses = route('staf.check-out.proses', ['kode' => $x['r']->reservation_code]);
                                $banyakKamar = str_contains((string) $x['kamar'], ',');
                            @endphp
                            <article wire:key="co-hp-{{ $x['r']->id }}" x-data @click="if (!$event.target.closest('a')) Livewire.navigate(@js($urlProses))"
                                     @class(['cursor-pointer rounded-2xl border border-cream-300 bg-cream-50 p-3 active:bg-[rgba(242,235,220,.6)]',
                                         'border-l-4 border-l-[rgba(212,81,74,.55)]' => $k === 'terlambat']) data-baris-check-out>
                                <div class="flex items-center gap-3">
                                    <div class="flex min-h-[58px] min-w-[58px] max-w-[96px] flex-none flex-col items-center justify-center rounded-xl border border-cream-300 bg-cream-100 px-1.5 py-1 text-center">
                                        <span class="text-[8.5px] font-bold uppercase tracking-[.12em] text-ink-500">Kamar</span>
                                        <span @class(['font-display font-extrabold tabular-nums leading-tight text-ink-900', 'text-[15px] break-words' => $banyakKamar, 'text-[22px]' => ! $banyakKamar])>{{ $x['kamar'] ?: '—' }}</span>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate text-[15px] font-bold leading-snug text-ink-900">{{ $x['r']->customer?->full_name }}</div>
                                        @if ($x['r']->institution)<div class="truncate text-[11.5px] text-ink-500 max-sm:text-[11.5px]">{{ $x['r']->institution->name }}</div>@endif
                                        <div class="text-[12px] tabular-nums text-ink-500 max-sm:text-[12px]">{{ $x['r']->reservation_code }}</div>
                                    </div>
                                    <span class="flex-none text-[20px] leading-none text-cream-400" aria-hidden="true">›</span>
                                </div>
                                <dl class="m-0 mt-2.5 grid grid-cols-2 gap-3 rounded-xl bg-cream-100 px-3 py-2.5">
                                    <div class="min-w-0">
                                        <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-ink-500">Keluar</dt>
                                        <dd @class(['m-0 mt-0.5 text-[13.5px] tabular-nums', 'font-bold text-status-dirty' => $k === 'terlambat', 'font-semibold text-ink-900' => $k !== 'terlambat'])>{{ $tglKeluar($x) }}</dd>
                                    </div>
                                    <div class="min-w-0 text-right">
                                        <dt class="text-[10px] font-semibold uppercase tracking-[.12em] text-ink-500">Sisa tagihan</dt>
                                        <dd class="m-0 mt-0.5 text-[13.5px] tabular-nums">
                                            @if ($x['sisa'] > 0)
                                                <span class="font-bold text-ink-900">{{ $rp($x['sisa']) }}</span>
                                            @elseif ($x['piutang'] > 0)
                                                <span class="text-[12px] text-ink-500 max-sm:text-[12px]">Piutang {{ $rp($x['piutang']) }}</span>
                                            @else
                                                <span class="wt-lencana bg-[rgba(92,158,103,.16)] text-status-available">Lunas</span>
                                            @endif
                                        </dd>
                                    </div>
                                </dl>
                                <a href="{{ $urlProses }}" wire:navigate @class(['mt-2.5 flex h-[44px] w-full items-center justify-center rounded-xl border font-display text-[13.5px] font-bold hover:no-underline', $gayaAksi($k)]) data-buka-check-out>{{ $bolehKelola ? 'Check-out' : 'Lihat' }}</a>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif

</div>
