{{-- Kartu "Tamu hari ini" Dashboard Front Office (App\Livewire\Staf\Dashboard\TamuHariIni): tab Datang, Pulang, Menginap;
     di bawahnya tamu yang terlambat check-out (tampil di semua tab). Gaya Dashboard Manager versi 4: kartu 20px, judul
     kapital, tab di kanan judul (lg) atau selebar kartu (HP), baris berupa ubin krem. --}}
@php
    $rp = fn ($n) => \App\Services\Reservasi\FolioService::rp($n);
    $lencana = ['hijau' => 'bg-[rgba(92,158,103,.14)] text-status-available', 'kuning' => 'bg-[rgba(232,172,69,.18)] text-[#7A520C]', 'abu' => 'bg-cream-200 text-ink-500'];
    $tab = ['datang' => ['Datang', count($datang)], 'pulang' => ['Pulang', count($pulang)], 'menginap' => ['Menginap', $jumlahMenginap]];
    $baris = 'flex min-w-0 items-center gap-3 rounded-[14px] bg-cream-100 p-3 text-ink-900 hover:bg-row-hover hover:text-ink-900 hover:no-underline';
    $kosong = 'm-0 rounded-[14px] bg-cream-100 p-3 text-[12px] sm:text-[13px] text-ink-500';
@endphp
<section class="wt-card rounded-[20px] p-4 lg:p-[18px]" aria-labelledby="judul-tamu-hari-ini" data-tamu-hari-ini
         x-data="{ tab: (() => { try { return sessionStorage.getItem('wt.dashboard.tamu') || 'datang'; } catch { return 'datang'; } })(),
                   pilih(t) { this.tab = t; try { sessionStorage.setItem('wt.dashboard.tamu', t); } catch {} } }">
    <header class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
        <h2 id="judul-tamu-hari-ini" class="m-0 whitespace-nowrap font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900">Tamu hari ini</h2>
        <div class="flex w-full rounded-lg bg-cream-100 p-0.5 lg:w-[232px] lg:flex-none" role="tablist" aria-label="Tamu hari ini">
            @foreach ($tab as $k => [$label, $n])
                <button type="button" role="tab" @click="pilih('{{ $k }}')" :aria-selected="tab === '{{ $k }}'" data-tab-tamu="{{ $k }}"
                        :class="tab === '{{ $k }}' ? 'bg-white text-ink-900 shadow-wt-xs' : 'bg-transparent text-ink-500 hover:text-ink-900'"
                        class="inline-flex h-8 min-w-0 flex-1 items-center justify-center gap-1 whitespace-nowrap rounded-md border-0 px-1.5 text-[12px] font-semibold pointer-coarse:h-10">
                    {{ $label }} <span class="tabular-nums">{{ $n }}</span>
                </button>
            @endforeach
        </div>
    </header>

    {{-- Datang: klik membuka kartu check-in reservasi itu --}}
    <div x-show="tab === 'datang'" role="tabpanel" class="mt-3 flex flex-col gap-2" data-panel-tamu="datang">
        @forelse ($datang as $d)
            <a href="{{ $d['url'] }}" wire:key="dt-{{ $d['kode'] }}" class="{{ $baris }}">
                <span class="w-11 flex-none text-[12px] font-semibold tabular-nums text-clay-600">{{ $d['jam'] }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[13px] font-semibold">{{ $d['kode'] }} · {{ $d['nama'] }}</span>
                    <span class="block truncate text-[12px] text-ink-500">{{ $d['kamar'] }} · {{ $d['malam'] }} malam</span>
                </span>
                <span class="flex-none whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $lencana[$d['status'][0]] }}" data-status-kamar="{{ $d['status'][0] }}">{{ $d['status'][1] }}</span>
            </a>
        @empty
            <p class="{{ $kosong }}">Tidak ada kedatangan yang menunggu check-in.</p>
        @endforelse
    </div>

    {{-- Pulang: klik membuka halaman check-out --}}
    <div x-show="tab === 'pulang'" x-cloak role="tabpanel" class="mt-3 flex flex-col gap-2" data-panel-tamu="pulang">
        @forelse ($pulang as $p)
            <a href="{{ $p['url'] }}" wire:navigate wire:key="pl-{{ $p['kode'] }}" class="{{ $baris }}">
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[13px] font-semibold">{{ $p['kode'] }} · {{ $p['nama'] }}</span>
                    <span class="block truncate text-[12px] text-ink-500">{{ $p['kamar'] }}</span>
                </span>
                @if ($p['sisa'] > 0)
                    <span class="flex-none whitespace-nowrap rounded-full bg-[rgba(232,172,69,.18)] px-2 py-0.5 text-[11px] font-semibold tabular-nums text-[#7A520C]">Sisa {{ $rp($p['sisa']) }}</span>
                @else
                    <span class="flex-none whitespace-nowrap rounded-full bg-[rgba(92,158,103,.14)] px-2 py-0.5 text-[11px] font-semibold text-status-available">{{ $p['piutang'] > 0 ? 'Piutang instansi' : 'Lunas' }}</span>
                @endif
            </a>
        @empty
            <p class="{{ $kosong }}">Tidak ada keberangkatan lagi hari ini.</p>
        @endforelse
    </div>

    {{-- Menginap: nomor kamar dalam kotak bergaris kiri warna status terisi --}}
    <div x-show="tab === 'menginap'" x-cloak role="tabpanel" class="mt-3 flex flex-col gap-2" data-panel-tamu="menginap">
        @forelse ($menginap as $g)
            <a href="{{ $g['url'] }}" wire:navigate wire:key="mi-{{ $g['kode'] }}" class="{{ $baris }}">
                <span class="flex h-[38px] w-11 flex-none items-center justify-center overflow-hidden rounded-[10px] border-l-[3px] border-status-occupied bg-[rgba(155,139,120,.16)] px-0.5 text-[12px] font-bold tabular-nums text-ink-900" title="Kamar {{ $g['kamar'] }}"><span class="truncate">{{ $g['kamar'] }}</span></span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[14px] font-semibold">{{ $g['nama'] }}</span>
                    <span class="block truncate text-[12px] text-ink-500">Menginap · sampai {{ $g['sampai'] }}</span>
                </span>
            </a>
        @empty
            <p class="{{ $kosong }}">Belum ada tamu yang menginap.</p>
        @endforelse
        @if ($jumlahMenginap > count($menginap))
            <a href="{{ route('staf.reservasi', ['status' => 'checked_in']) }}" class="block py-1.5 text-center text-[13px] font-semibold text-clay-600 hover:no-underline pointer-coarse:py-3">Lihat semua ({{ $jumlahMenginap }}) ›</a>
        @endif
    </div>

    {{-- Terlambat check-out: tampil di semua tab --}}
    @if ($kamarTerlambat > 0)
        <div class="mt-3.5 border-t border-cream-200 pt-3" data-terlambat-check-out>
            <h3 class="m-0 font-sans text-[12.5px] font-semibold normal-case tracking-normal text-status-dirty">Terlambat check-out · {{ $kamarTerlambat }} kamar</h3>
            <div class="mt-1 flex flex-col">
                @foreach ($terlambat as $t)
                    @php $lewat = $t['lewatHari'] > 0 ? 'Lewat '.$t['lewatHari'].' hari' : 'Lewat jam keluar'; @endphp
                    <a href="{{ $t['url'] }}" wire:navigate wire:key="tl-{{ $t['kode'] }}" class="flex min-w-0 items-start gap-3 py-2 text-ink-900 hover:text-ink-900 hover:no-underline lg:items-center">
                        <span class="flex h-[34px] w-[34px] flex-none items-center justify-center rounded-[10px] bg-[rgba(212,81,74,.10)] text-status-dirty" aria-hidden="true"><x-staf.ikon nama="jam" ukuran="16" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-[14px] font-semibold">{{ $t['kode'] }} · {{ $t['nama'] }}</span>
                            <span class="block truncate text-[12px] text-ink-500">{{ $t['tanggal'] }} · {{ $t['kamar'] }} · {{ $t['sisa'] > 0 ? 'sisa '.$rp($t['sisa']) : ($t['piutang'] > 0 ? 'piutang '.$rp($t['piutang']) : 'lunas') }}</span>
                            <span class="mt-1.5 inline-flex whitespace-nowrap rounded-full bg-[rgba(212,81,74,.12)] px-2 py-0.5 text-[11px] font-semibold text-status-dirty lg:hidden">{{ $lewat }}</span>
                        </span>
                        <span class="flex-none whitespace-nowrap rounded-full bg-[rgba(212,81,74,.12)] px-2 py-0.5 text-[11px] font-semibold text-status-dirty max-lg:hidden">{{ $lewat }}</span>
                    </a>
                @endforeach
            </div>
            <a href="{{ route('staf.check-out') }}#terlambat" class="block pt-1 text-center text-[13px] font-semibold text-clay-600 hover:no-underline pointer-coarse:py-3">Lihat semua di Check-out ›</a>
        </div>
    @endif
</section>
