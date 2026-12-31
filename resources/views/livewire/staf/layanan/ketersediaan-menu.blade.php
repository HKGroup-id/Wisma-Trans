@php
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
@endphp

{{-- konfirmasi: menu yang akan ditandai habis ({id, nama}); null = dialog tertutup --}}
<div x-data="{ konfirmasi: null }" @keydown.escape.window="konfirmasi = null">
    {{-- Baris alat. HP: segmen selebar penuh, lalu cari + ikon info. sm+: satu baris --}}
    <div class="mb-4 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3">
        <div class="grid w-full grid-cols-2 rounded-xl border border-cream-300 bg-cream-50 p-0.5 sm:inline-flex sm:w-auto sm:max-w-full sm:rounded-lg" role="tablist" aria-label="Saring menu">
            @foreach (['semua' => ['Semua', $jumlah], 'habis' => ['Sedang habis', $jumlahHabis]] as $v => [$l, $n])
                <button type="button" wire:click="$set('saring', '{{ $v }}')" role="tab" aria-selected="{{ $saring === $v ? 'true' : 'false' }}"
                        @class(['h-9 whitespace-nowrap rounded-[10px] border-0 px-3.5 text-[13px] font-semibold transition-colors max-sm:text-[13px] sm:h-8 sm:rounded-md',
                            'bg-brown-800 text-cream-50' => $saring === $v, 'bg-transparent text-ink-500 hover:text-ink-900' => $saring !== $v])>{{ $l }} <span class="font-normal opacity-70">({{ $n }})</span></button>
            @endforeach
        </div>
        <div class="flex items-center gap-2 sm:contents">
            <label class="relative block min-w-0 flex-1 sm:w-[300px] sm:flex-none">
                <span class="sr-only">Cari menu</span>
                <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
                <input type="search" wire:model.live.debounce.300ms="cari" placeholder="Cari menu…" class="wt-input pl-9">
            </label>
            {{-- Info: muncul saat ikon disorot, difokus (keyboard), atau diketuk; Esc menutup --}}
            <div class="relative flex-none" x-data="{ buka: false }" @mouseenter="buka = true" @mouseleave="buka = false" @keydown.escape="buka = false">
                <button type="button" @click="buka = !buka" @focus="buka = true" @blur="buka = false" :aria-expanded="buka"
                        aria-label="Info tanda habis" aria-describedby="info-tanda-habis" data-info-habis
                        class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full border-0 bg-transparent text-ink-500 transition hover:bg-cream-200 hover:text-brown-800 focus-visible:bg-cream-200 focus-visible:text-brown-800">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9.5"/><path d="M12 16.5v-5"/><path d="M12 8h.01"/></svg>
                </button>
                <div id="info-tanda-habis" role="tooltip" x-show="buka" x-cloak
                     x-transition:enter="transition duration-150 ease-wt" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100"
                     x-transition:leave="transition duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                     class="absolute right-0 top-full z-30 mt-2 w-[280px] max-w-[calc(100vw-2rem)] rounded-md bg-brown-800 px-3.5 py-2.5 text-[12.5px] leading-relaxed text-cream-50 shadow-wt-lg sm:left-0 sm:right-auto sm:translate-x-[-12px]">
                    Tanda habis hanya berlaku untuk pesanan baru. Untuk menghapus menu dari daftar, minta Admin menonaktifkannya di Data Master.
                </div>
            </div>
        </div>
    </div>

    @forelse ($grup as $nama => $isi)
        <section wire:key="grup-{{ \Illuminate\Support\Str::slug($nama) }}" class="mb-5">
            <h2 class="mb-2.5 mt-0 font-display text-[12px] font-extrabold uppercase tracking-[.08em] text-ink-900 max-sm:text-[12px]">{{ $nama }} <span class="font-semibold text-ink-500">· {{ $isi->count() }}</span></h2>
            {{-- HP: daftar baris dalam satu kartu. sm+: kartu per menu dalam grid --}}
            <div class="grid grid-cols-1 overflow-hidden rounded-2xl border border-cream-300 bg-cream-50 sm:grid-cols-2 sm:gap-2.5 sm:overflow-visible sm:rounded-none sm:border-0 sm:bg-transparent xl:grid-cols-3">
                @foreach ($isi as $m)
                    @php $habis = $m->habis(); @endphp
                    <div wire:key="menu-{{ $m->id }}" @class(['flex min-w-0 items-center gap-3 border-b border-cream-300/70 px-3 py-2.5 last:border-b-0 sm:rounded-xl sm:border sm:p-3 sm:shadow-wt-xs sm:last:border-b',
                        'bg-[rgba(212,81,74,.04)] sm:border-[rgba(212,81,74,.35)]' => $habis, 'sm:border-cream-300 sm:bg-cream-50' => ! $habis])>
                        @if ($foto = $m->fotoUrl())
                            <img src="{{ $foto }}" alt="" class="h-11 w-11 flex-none rounded-[10px] object-cover sm:h-12 sm:w-12" loading="lazy">
                        @else
                            <span class="flex h-11 w-11 flex-none items-center justify-center rounded-[10px] bg-cream-200 text-clay-500 sm:h-12 sm:w-12" aria-hidden="true"><x-staf.ikon nama="layanan" ukuran="20" /></span>
                        @endif
                        <div class="min-w-0 flex-1">
                            <div @class(['truncate text-[13.5px] font-bold max-sm:text-[13.5px] sm:text-[14px]', 'text-ink-500' => $habis, 'text-ink-900' => ! $habis]) title="{{ $m->name }}">{{ $m->name }}</div>
                            <div class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12px]">
                                <span class="tabular-nums text-ink-500">{{ $m->price !== null ? $rp($m->price) : 'Harga sesuai ukuran' }}</span>
                                <span @class(['wt-lencana', 'bg-[rgba(212,81,74,.12)] text-status-dirty' => $habis, 'wt-lencana-aktif' => ! $habis])>{{ $habis ? 'Habis' : 'Tersedia' }}</span>
                            </div>
                        </div>
                        @if ($bolehKelola)
                            @if ($habis)
                                <button type="button" wire:click="tersediaLagi({{ $m->id }})" wire:loading.attr="disabled" class="h-[34px] flex-none whitespace-nowrap rounded-[9px] border-0 bg-status-available px-3 text-[12px] font-bold text-cream-50 max-sm:text-[12px]">Tersedia lagi</button>
                            @else
                                <button type="button" @click="konfirmasi = { id: {{ $m->id }}, nama: @js($m->name) }" wire:loading.attr="disabled" class="h-[34px] flex-none whitespace-nowrap rounded-[9px] border border-cream-300 bg-white px-3 text-[12px] font-bold text-brown-800 hover:bg-cream-100 max-sm:text-[12px]">Tandai habis</button>
                            @endif
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @empty
        <div class="wt-card px-6 py-12 text-center text-sm text-ink-500">{{ $saring === 'habis' ? 'Tidak ada menu yang sedang habis.' : 'Menu tidak ditemukan.' }}</div>
    @endforelse
    {{-- Konfirmasi sebelum menandai habis. HP: lembar bawah; sm+: dialog di tengah --}}
    <div x-show="konfirmasi" x-cloak class="fixed inset-0 z-[340] flex items-end justify-center sm:items-center sm:p-4" data-konfirmasi-habis>
        <div @click="konfirmasi = null" x-show="konfirmasi" x-transition.opacity class="absolute inset-0 bg-[rgba(62,42,28,.44)]"></div>
        <div x-show="konfirmasi" x-transition role="alertdialog" aria-modal="true" aria-labelledby="judul-konfirmasi-habis" aria-describedby="isi-konfirmasi-habis"
             x-effect="konfirmasi && $nextTick(() => $refs.yaHabis.focus())"
             class="relative w-full rounded-t-[22px] border border-cream-300 bg-cream-50 px-5 pb-[max(20px,env(safe-area-inset-bottom))] pt-5 shadow-wt-lg sm:w-[420px] sm:max-w-full sm:rounded-xl sm:p-6">
            <span class="flex h-11 w-11 items-center justify-center rounded-full bg-[rgba(212,81,74,.1)] text-status-dirty" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4"/><path d="M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
            </span>
            <h2 id="judul-konfirmasi-habis" class="mb-0 mt-4 font-display text-[17px] font-extrabold leading-snug">
                Apakah Anda yakin menandai <span x-text="konfirmasi?.nama"></span> habis?
            </h2>
            <p id="isi-konfirmasi-habis" class="mb-0 mt-2 text-[12px] sm:text-[13px] leading-relaxed text-ink-500">
                Menu ini tidak bisa dipesan tamu maupun lewat Kasir sampai ditandai tersedia lagi. Pesanan yang sudah masuk tetap diproses.
            </p>
            <div class="mt-6 grid grid-cols-2 gap-2 sm:flex sm:justify-end">
                <button type="button" @click="konfirmasi = null" class="wt-btn-sm h-[46px] justify-center rounded-xl px-4 sm:h-10 sm:rounded">Batal</button>
                <button type="button" x-ref="yaHabis" @click="$wire.tandaiHabis(konfirmasi.id); konfirmasi = null"
                        class="h-[46px] rounded-xl border-0 bg-status-dirty px-4 font-display text-[13px] font-bold text-cream-50 hover:opacity-90 max-sm:text-[13px] sm:h-10 sm:rounded sm:text-xs">Ya, tandai habis</button>
            </div>
        </div>
    </div>
</div>
