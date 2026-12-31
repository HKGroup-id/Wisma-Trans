{{-- Kartu "Tamu hari ini" Dashboard Front Office (App\Livewire\Staf\Dashboard\TamuHariIni): tab Datang, Pulang, Menginap;
     di bawahnya tamu yang terlambat check-out (tampil di semua tab). --}}
@php
    $rp = fn ($n) => \App\Services\Reservasi\FolioService::rp($n);
    $lencana = ['hijau' => 'bg-[rgba(92,158,103,.14)] text-status-available', 'kuning' => 'bg-[rgba(232,172,69,.18)] text-[#7A520C]', 'abu' => 'bg-cream-200 text-ink-500'];
    $tab = ['datang' => ['Datang', count($datang)], 'pulang' => ['Pulang', count($pulang)], 'menginap' => ['Menginap', $jumlahMenginap]];
    $baris = 'flex min-w-0 items-center gap-3 border-t border-cream-200 px-4 py-2.5 text-ink-900 first:border-t-0 hover:bg-row-hover hover:text-ink-900 hover:no-underline';
@endphp
<section class="wt-card rounded-xl" aria-labelledby="judul-tamu-hari-ini" data-tamu-hari-ini
         x-data="{ tab: (() => { try { return sessionStorage.getItem('wt.dashboard.tamu') || 'datang'; } catch { return 'datang'; } })(),
                   pilih(t) { this.tab = t; try { sessionStorage.setItem('wt.dashboard.tamu', t); } catch {} } }">
    <header class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-cream-300 px-4 py-3">
        <h2 id="judul-tamu-hari-ini" class="m-0 font-sans text-[15px] font-semibold normal-case tracking-normal text-ink-900">Tamu hari ini</h2>
        <div class="inline-flex rounded-lg bg-cream-200 p-0.5" role="tablist" aria-label="Tamu hari ini">
            @foreach ($tab as $k => [$label, $n])
                <button type="button" role="tab" @click="pilih('{{ $k }}')" :aria-selected="tab === '{{ $k }}'" data-tab-tamu="{{ $k }}"
                        :class="tab === '{{ $k }}' ? 'bg-white text-ink-900 shadow-wt-xs' : 'bg-transparent text-ink-500 hover:text-ink-900'"
                        class="inline-flex h-8 items-center gap-1 whitespace-nowrap rounded-md border-0 px-2.5 text-[12px] font-semibold pointer-coarse:h-10">
                    {{ $label }} <span class="tabular-nums">{{ $n }}</span>
                </button>
            @endforeach
        </div>
    </header>

    {{-- Datang: klik membuka kartu check-in reservasi itu --}}
    <div x-show="tab === 'datang'" role="tabpanel" data-panel-tamu="datang">
        @forelse ($datang as $d)
            <a href="{{ $d['url'] }}" wire:key="dt-{{ $d['kode'] }}" class="{{ $baris }}">
                <span class="w-12 flex-none text-[12px] font-semibold tabular-nums text-clay-600">{{ $d['jam'] }}</span>
                <span class="min-w-0 flex-1">
                    <span class="block truncate text-[13px] font-semibold">{{ $d['kode'] }} · {{ $d['nama'] }}</span>
                    <span class="block truncate text-[12px] text-ink-500">{{ $d['kamar'] }} · {{ $d['malam'] }} malam</span>
                </span>
                <span class="flex-none whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $lencana[$d['status'][0]] }}" data-status-kamar="{{ $d['status'][0] }}">{{ $d['status'][1] }}</span>
            </a>
        @empty
            <p class="m-0 px-4 py-4 text-[12px] sm:text-[13px] text-ink-500">Tidak ada kedatangan yang menunggu check-in.</p>
        @endforelse
    </div>

    {{-- Pulang: klik membuka halaman check-out --}}
    <div x-show="tab === 'pulang'" x-cloak role="tabpanel" data-panel-tamu="pulang">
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
            <p class="m-0 px-4 py-4 text-[12px] sm:text-[13px] text-ink-500">Tidak ada keberangkatan lagi hari ini.</p>
        @endforelse
    </div>

    {{-- Menginap --}}
    <div x-show="tab === 'menginap'" x-cloak role="tabpanel" data-panel-tamu="menginap">
        @forelse ($menginap as $g)
            <a href="{{ $g['url'] }}" wire:navigate wire:key="mi-{{ $g['kode'] }}" class="{{ $baris }}">
                <span class="w-12 flex-none truncate text-[12px] font-semibold tabular-nums text-ink-900" title="Kamar {{ $g['kamar'] }}">{{ $g['kamar'] }}</span>
                <span class="min-w-0 flex-1 truncate text-[13px]">{{ $g['nama'] }}</span>
                <span class="flex-none whitespace-nowrap text-[12px] text-ink-500">sampai {{ $g['sampai'] }}</span>
            </a>
        @empty
            <p class="m-0 px-4 py-4 text-[12px] sm:text-[13px] text-ink-500">Belum ada tamu yang menginap.</p>
        @endforelse
        @if ($jumlahMenginap > count($menginap))
            <a href="{{ route('staf.reservasi', ['status' => 'checked_in']) }}" class="block border-t border-cream-200 px-4 py-2.5 text-[13px] font-semibold text-clay-600 hover:no-underline">Lihat semua ({{ $jumlahMenginap }}) ›</a>
        @endif
    </div>

    {{-- Terlambat check-out: tampil di semua tab --}}
    @if ($kamarTerlambat > 0)
        <div class="border-t border-cream-300 bg-[rgba(212,81,74,.04)]" data-terlambat-check-out>
            <h3 class="m-0 px-4 pb-1 pt-3 font-sans text-[12px] font-semibold normal-case tracking-normal text-status-dirty">Terlambat check-out · {{ $kamarTerlambat }} kamar</h3>
            @foreach ($terlambat as $t)
                <a href="{{ $t['url'] }}" wire:navigate wire:key="tl-{{ $t['kode'] }}" class="flex min-w-0 items-center gap-3 px-4 py-2 text-ink-900 hover:bg-row-hover hover:text-ink-900 hover:no-underline">
                    <span class="w-12 flex-none text-[12px] font-semibold tabular-nums text-ink-500">{{ $t['tanggal'] }}</span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-[13px] font-semibold">{{ $t['kode'] }} · {{ $t['nama'] }}</span>
                        <span class="block truncate text-[12px] text-ink-500">{{ $t['kamar'] }} · {{ $t['sisa'] > 0 ? 'sisa '.$rp($t['sisa']) : ($t['piutang'] > 0 ? 'piutang '.$rp($t['piutang']) : 'lunas') }}</span>
                    </span>
                    <span class="flex-none whitespace-nowrap rounded-full bg-[rgba(212,81,74,.12)] px-2 py-0.5 text-[11px] font-semibold text-status-dirty">{{ $t['lewatHari'] > 0 ? 'Lewat '.$t['lewatHari'].' hari' : 'Lewat jam keluar' }}</span>
                </a>
            @endforeach
            <a href="{{ route('staf.check-out') }}#terlambat" class="block px-4 pb-3 pt-1 pointer-coarse:py-3 text-[13px] font-semibold text-clay-600 hover:no-underline">Lihat semua di Check-out ›</a>
        </div>
    @endif
</section>
