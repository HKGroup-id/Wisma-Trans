@php
    use App\Services\Layanan\JadwalResto;
    use App\Services\Layanan\PesananMakananService as PM;
    use App\Support\GayaPesanan;

    // Lama menunggu untuk kartu: "n menit", "j jam m menit", "h hari j jam" (PM::durasi tidak diubah karena dipakai di tempat lain)
    $lamaTunggu = function (int $m) {
        if ($m < 60) {
            return $m.' menit';
        }
        if ($m < 1440) {
            return intdiv($m, 60).' jam '.($m % 60).' menit';
        }

        return intdiv($m, 1440).' hari '.intdiv($m % 1440, 60).' jam';
    };
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $judulKolom = ['pending' => 'Antre', 'in_progress' => 'Dimasak', 'ready' => 'Siap'];
    $tombol = ['pending' => ['mulai', 'Mulai masak'], 'in_progress' => ['siap', 'Siap'], 'ready' => ['serahkan', 'Serahkan']];
    $ringkasan = [
        ['Antre', $kolom['pending']->count(), GayaPesanan::AKSEN['pending'], false],
        ['Dimasak', $kolom['in_progress']->count(), GayaPesanan::AKSEN['in_progress'], false],
        ['Siap', $kolom['ready']->count(), GayaPesanan::AKSEN['ready'], false],
        ['Terlambat', $terlambat, '#D4514A', $terlambat > 0],
        ['Selesai hari ini', $selesaiHariIni, '#9B8B78', false],
    ];
@endphp

<div>
    {{-- Ringkasan. HP: satu baris lima kotak kecil (angka di atas). sm+: label kapital di atas, angka besar --}}
    <div class="mb-4 grid grid-cols-5 gap-1.5 sm:mb-5 sm:grid-cols-3 sm:gap-3 lg:grid-cols-5">
        @foreach ($ringkasan as [$label, $nilai, $warna, $awas])
            <div @class(['wt-card relative flex min-w-0 flex-col-reverse overflow-hidden px-1 py-2 text-center shadow-wt-xs max-sm:rounded-xl sm:flex-col sm:px-5 sm:py-3.5 sm:text-left', 'border-[rgba(212,81,74,.45)] bg-[rgba(212,81,74,.05)]' => $awas])>
                <span class="absolute inset-y-0 left-0 w-[3px] sm:w-1" style="background-color: {{ $warna }}"></span>
                <div class="mt-1 whitespace-nowrap text-[9.5px] font-semibold text-ink-500 max-sm:text-[9.5px] sm:mt-0 sm:text-[11px] sm:uppercase sm:tracking-widest">
                    @if ($label === 'Selesai hari ini')<span class="sm:hidden">Selesai</span><span class="max-sm:hidden">{{ $label }}</span>@else{{ $label }}@endif
                </div>
                <div @class(['font-display text-[18px] font-extrabold leading-none tabular-nums max-sm:text-[18px] sm:mt-1.5 sm:text-[26px] lg:text-[30px]', 'text-status-dirty' => $awas])>{{ $nilai }}</div>
            </div>
        @endforeach
    </div>

    <div class="mb-4 flex flex-col gap-0.5 text-[12px] text-ink-500 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3">
        <span>Terlambat bila belum siap lebih dari {{ $batas }} menit sejak masuk dapur.</span>
        {{-- Muat ulang otomatis (IntervalPantau), berhenti selama detail pesanan terbuka --}}
        <x-staf.pantau :jalan="$pantauJalan" class="sm:ml-auto" />
    </div>

    {{-- Menunggu pembayaran: pesanan bayar sekarang yang belum lunas. Bukan antrean dapur (tanpa tombol proses); setelah
         lunas (webhook Midtrans atau kasir) pindah ke kolom Antre dan memicu suara pesanan baru lewat denyut. Kosong: tidak tampil. --}}
    @if ($menungguBayar->isNotEmpty())
        <details class="wt-card group mb-4 p-4" open data-menunggu-bayar-papan>
            <summary class="flex cursor-pointer list-none items-center gap-2">
                <h2 class="m-0 flex-1 font-display text-[13px] font-bold uppercase tracking-[.06em]">Menunggu pembayaran ({{ $menungguBayar->count() }})</h2>
                <span class="text-ink-500 transition group-open:rotate-180" aria-hidden="true">▾</span>
            </summary>
            <p class="mb-0 mt-1 text-xs text-ink-500">Belum boleh diproses. Masuk kolom Antre otomatis setelah dibayar.</p>
            <ul class="m-0 mt-3 flex list-none flex-col p-0 text-[13px]">
                @foreach ($menungguBayar as $x)
                    @php $sisaMenit = max(0, (int) now()->diffInMinutes($x->batasBayar(), false)); @endphp
                    <li wire:key="bayar-{{ $x->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-cream-300 py-2 first:border-t-0" data-pesanan-belum-bayar="{{ $x->order_code }}">
                        <button type="button" wire:click="open({{ $x->id }})" class="border-0 bg-transparent p-0 font-semibold tabular-nums text-brown-800 hover:underline">{{ $x->order_code }}</button>
                        <span class="wt-lencana bg-cream-200 text-ink-500">Belum dibayar · jangan diproses</span>
                        <span class="min-w-0 text-ink-500">{{ $x->reservationRoom?->room ? 'Kamar '.$x->reservationRoom->room->room_number : $x->customer?->full_name }} · {{ PM::ringkasMenu($x) }}</span>
                        <span class="ml-auto tabular-nums">{{ $rp(PM::total($x)) }}</span>
                        <span class="text-[11px] tabular-nums text-ink-500">sisa {{ $sisaMenit >= 60 ? intdiv($sisaMenit, 60).' jam '.($sisaMenit % 60).' menit' : $sisaMenit.' menit' }} · batas {{ $x->batasBayar()->format('H.i') }}</span>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif

    {{-- Terjadwal: pesan nanti dan pra-pesan yang belum waktunya; masuk kolom Antre 30 menit sebelum waktunya --}}
    @if ($terjadwal->isNotEmpty())
        <section class="wt-card mb-4 p-4" aria-labelledby="judul-terjadwal" data-kolom-terjadwal>
            <div class="flex items-center gap-2">
                <h2 id="judul-terjadwal" class="m-0 flex-1 font-display text-[13px] font-bold uppercase tracking-[.06em]">Terjadwal ({{ $terjadwal->count() }})</h2>
                <span class="text-[12px] text-ink-500">Masuk kolom Antre {{ JadwalResto::MENIT_SIAPKAN }} menit sebelum waktunya</span>
            </div>
            <ul class="m-0 mt-2 flex list-none flex-col p-0 text-[13px]">
                @foreach ($terjadwal as $x)
                    @php $praPesan = $x->reservationRoom?->reservation && $x->reservationRoom->reservation->status !== 'checked_in'; @endphp
                    <li wire:key="jadwal-{{ $x->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-cream-300 py-2 first:border-t-0">
                        <span class="w-[118px] flex-none font-display font-extrabold tabular-nums text-brown-800">{{ JadwalResto::label($x->order_date) }}</span>
                        <button type="button" wire:click="open({{ $x->id }})" class="border-0 bg-transparent p-0 font-semibold tabular-nums text-brown-800 hover:underline">{{ $x->order_code }}</button>
                        <span class="min-w-0 text-ink-500">{{ PM::jenis($x) }} · {{ PM::ringkasMenu($x) }}</span>
                        @if ($praPesan)<span class="wt-lencana bg-[rgba(232,172,69,.2)] text-[#8A5E10]">Pra-pesan · belum check-in</span>@endif
                        <span class="ml-auto tabular-nums">{{ $rp(PM::total($x)) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Kolom dapur. Di bawah lg: segmen Antre · Dimasak · Siap (pilihan lokal Alpine, tanpa permintaan ke server), hanya kolom
         terpilih yang tampil selebar penuh. lg+: tiga kolom berdampingan. --}}
    <div x-data="{ tab: 'pending', lebar: window.matchMedia('(min-width: 1024px)').matches }"
         @resize.window="lebar = window.matchMedia('(min-width: 1024px)').matches" data-papan-dapur>
        <div class="mb-3 grid grid-cols-3 gap-1 rounded-xl border border-cream-300 bg-cream-50 p-1 lg:hidden" role="tablist" aria-label="Kolom dapur">
            @foreach ($kolom as $s => $daftar)
                <button type="button" role="tab" @click="tab = @js($s)" :aria-selected="tab === @js($s)"
                        class="inline-flex h-10 min-w-0 items-center justify-center gap-1.5 rounded-[9px] border-0 bg-transparent px-1 text-[13px] font-semibold text-ink-900 max-sm:text-[13px]"
                        :class="tab === @js($s) && '!bg-brown-800 !text-cream-50'" data-segmen-dapur="{{ $s }}">
                    <span class="h-2 w-2 flex-none rounded-full" style="background-color: {{ GayaPesanan::AKSEN[$s] }}" aria-hidden="true"></span>
                    <span class="truncate">{{ $judulKolom[$s] }}</span>
                    <span class="tabular-nums opacity-80">{{ $daftar->count() }}</span>
                </button>
            @endforeach
        </div>

        <div class="lg:grid lg:grid-cols-3 lg:items-start lg:gap-4">
            @foreach ($kolom as $s => $daftar)
                <section wire:key="kolom-{{ $s }}" x-show="lebar || tab === @js($s)" class="flex flex-col lg:rounded-md lg:border lg:border-cream-300 lg:bg-cream-150/60" aria-label="{{ $judulKolom[$s] }}">
                    <header class="flex items-center gap-2.5 border-b border-cream-300 px-4 py-3 max-lg:hidden">
                        <span class="h-2.5 w-2.5 rounded-full" style="background-color: {{ GayaPesanan::AKSEN[$s] }}"></span>
                        <h2 class="m-0 flex-1 font-display text-[12px] font-bold uppercase tracking-[.08em]">{{ $judulKolom[$s] }}</h2>
                        <span class="rounded-full bg-cream-50 px-2 py-0.5 text-[12px] font-semibold tabular-nums text-ink-500">{{ $daftar->count() }}</span>
                    </header>
                    <div class="flex flex-col gap-2.5 lg:p-3">
                        @forelse ($daftar as $x)
                            @php
                                $telat = PM::terlambat($x);
                                [$kunciBayar, $labelBayar] = PM::pembayaran($x);
                            @endphp
                            <article wire:key="psn-{{ $x->id }}" @class(['rounded-[14px] border bg-cream-50 shadow-wt-xs transition hover:shadow-wt-md',
                                'border-[rgba(212,81,74,.55)]' => $telat, 'border-cream-300' => ! $telat])>
                                <button type="button" wire:click="open({{ $x->id }})" class="block w-full cursor-pointer border-0 bg-transparent p-4 pb-3 text-left max-sm:p-3.5 max-sm:pb-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="truncate text-[11.5px] font-semibold tabular-nums tracking-[.02em] text-ink-500 max-sm:text-[11.5px]">{{ $x->order_code }}</span>
                                        @if ($telat)<span class="wt-lencana flex-none bg-status-dirty text-cream-50">Terlambat</span>@endif
                                    </div>
                                    <div @class(['mt-0.5 text-[12px] font-semibold tabular-nums max-sm:text-[12px]', 'text-status-dirty' => $telat, 'text-ink-500' => ! $telat])>
                                        Masuk {{ PM::mulaiAntre($x)->format('H.i') }} · menunggu <span class="whitespace-nowrap">{{ $lamaTunggu(PM::menitTunggu($x)) }}</span>
                                    </div>
                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        <span class="font-display text-[15px] font-extrabold">{{ PM::jenis($x) }}</span>
                                        @if ($meja = $x->nomorMeja())
                                            {{-- Nomor meja makan di tempat (awal catatan pesanan) --}}
                                            <span class="rounded-md bg-brown-800 px-2 py-0.5 font-display text-[15px] font-extrabold tabular-nums text-cream-50" data-nomor-meja>Meja {{ $meja }}</span>
                                        @endif
                                    </div>
                                    <div class="truncate text-[12px] sm:text-[13px] text-ink-500">{{ $x->customer?->full_name }}</div>
                                    @if (JadwalResto::terjadwal($x))
                                        <span class="mt-1.5 inline-block rounded bg-cream-200 px-2 py-0.5 text-[11px] font-semibold text-brown-800" data-label-terjadwal>Terjadwal {{ JadwalResto::label($x->order_date) }}</span>
                                    @endif
                                    {{-- Antar ke kamar jatuh tempo tetapi tamu belum check-in: tahan pengantaran --}}
                                    @if ($x->serving_type === 'room_service' && $x->reservationRoom?->reservation && $x->reservationRoom->reservation->status !== 'checked_in')
                                        <span class="mt-1.5 block rounded bg-[rgba(232,172,69,.2)] px-2 py-1 text-[12px] font-semibold text-[#8A5E10]" role="alert" data-belum-checkin>Tamu belum check-in</span>
                                    @endif

                                    <ul class="m-0 mt-3 flex list-none flex-col gap-1.5 border-t border-dashed border-cream-300 p-0 pt-3 text-[13px]">
                                        @foreach ($x->items as $i)
                                            <li class="flex gap-1">
                                                <span class="min-w-[24px] flex-none font-display font-extrabold tabular-nums">{{ (int) $i->quantity }}×</span>
                                                <span class="min-w-0">
                                                    {{ $i->service?->name }}
                                                    @if ($i->note)
                                                        <span class="mt-0.5 block w-fit rounded bg-[rgba(232,172,69,.2)] px-2 py-0.5 text-[12px] font-semibold text-[#8A5E10]">{{ $i->note }}</span>
                                                    @endif
                                                </span>
                                            </li>
                                        @endforeach
                                    </ul>
                                    @if ($catatanPesanan = $x->catatanTanpaMeja())
                                        <p class="m-0 mt-2.5 rounded bg-cream-100 px-2.5 py-1.5 text-[12px] italic text-ink-900">“{{ $catatanPesanan }}”</p>
                                    @endif
                                </button>
                                <div class="flex items-center gap-2 px-4 pb-4 max-sm:px-3.5 max-sm:pb-3.5">
                                    <span class="wt-lencana {{ GayaPesanan::BAYAR[$kunciBayar] }}">{{ $labelBayar }}</span>
                                    @if ($bolehKelola)
                                        <button type="button" wire:click="{{ $tombol[$s][0] }}({{ $x->id }})" wire:loading.attr="disabled" wire:target="{{ $tombol[$s][0] }}({{ $x->id }})"
                                                class="ml-auto h-[38px] flex-none rounded-[10px] border-0 bg-clay-500 px-4 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-60 max-sm:text-[13px]">{{ $tombol[$s][1] }}</button>
                                    @endif
                                </div>
                            </article>
                        @empty
                            <div class="flex h-[120px] items-center justify-center rounded-[14px] border border-dashed border-cream-400 px-4 text-center text-[12px] sm:text-[13px] text-ink-500">Tidak ada pesanan.</div>
                        @endforelse
                    </div>
                </section>
            @endforeach
        </div>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-2">
        {{-- Menu sedang habis, supaya tidak terlupa ditandai tersedia lagi --}}
        <div class="wt-card rounded-[14px] p-4">
            <div class="flex items-center gap-2">
                <h2 class="m-0 flex-1 font-display text-[13px] font-bold uppercase tracking-[.06em]">Menu sedang habis ({{ $menuHabis->count() }})</h2>
                <a href="{{ route('staf.fnb.ketersediaan') }}" class="wt-sentuh whitespace-nowrap text-[12.5px] font-bold text-clay-600 hover:text-clay-600 max-sm:text-[12.5px]">Ketersediaan menu ›</a>
            </div>
            @if ($menuHabis->isEmpty())
                <p class="mb-0 mt-3 text-[12px] sm:text-[13px] text-ink-500">Semua menu tersedia.</p>
            @else
                <ul class="m-0 mt-3 flex list-none flex-col p-0 text-[13px]">
                    @foreach ($menuHabis as $m)
                        <li wire:key="habis-{{ $m->id }}" class="flex items-center gap-3 border-t border-cream-300 py-2 first:border-t-0">
                            <span class="h-2 w-2 flex-none rounded-full bg-status-dirty"></span>
                            <span class="flex-1 font-semibold">{{ $m->name }}</span>
                            @if ($bolehKelola)
                                <button type="button" wire:click="tersediaLagi({{ $m->id }})" class="wt-btn-sm h-8">Tersedia lagi</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>

    @if ($o)
        @include('livewire.staf.layanan.partials.detail-pesanan', ['aksiDapur' => $bolehKelola])
    @endif
</div>
