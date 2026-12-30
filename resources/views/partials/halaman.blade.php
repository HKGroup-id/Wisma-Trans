{{--
    Paginasi tabel panel staf: $kamar->links('partials.halaman', ['label' => 'kamar']). Dipakai halaman biasa dan komponen Livewire.
    Di Livewire, alamat dari paginator tidak diawali "/" (misalnya "staf/riwayat-status-kamar?page=2"), sehingga browser
    menempelkannya ke alamat sekarang (/staf/staf/...). Karena itu alamat dijadikan absolut, dan di Livewire klik ditangani
    gotoPage() supaya penyaring di alamat (#[Url]) tetap terbawa. Di halaman biasa wire:click diabaikan dan tautan dipakai.

    sm ke atas: kartu dengan "Menampilkan a–b dari total" dan satu grup tombol bersekat (‹, nomor, ›). HP: "a–b dari total
    {label}" lalu grup ‹ | Halaman [kotak] dari N | ›; kotak memakai keyboard angka bawaan HP, Enter atau blur pindah halaman.
    $label: kata benda (bawaan "data", $satuan lama tetap diterima); $tanpaRingkas: halaman yang menulis "Menampilkan ..." sendiri.
--}}
@php
    $alamat = fn (?string $u) => $u !== null && ! preg_match('#^(https?:)?//|^/#', $u) ? url($u) : $u;
    $namaHalaman = $paginator->getPageName();
    $label ??= $satuan ?? 'data';
    $ringkas = empty($tanpaRingkas);
    $sekarang = $paginator->currentPage();
    $akhir = $paginator->lastPage();
    // Nomor tampil: pertama, terakhir, aktif ±1; dekat ujung 4 pertama/terakhir; celah satu nomor diisi nomornya, selain itu "…"
    $nomor = collect([1, $akhir, $sekarang - 1, $sekarang, $sekarang + 1])
        ->merge($sekarang <= 3 ? range(1, min(4, $akhir)) : [])
        ->merge($sekarang >= $akhir - 2 ? range(max(1, $akhir - 3), $akhir) : [])
        ->filter(fn ($n) => $n >= 1 && $n <= $akhir)->unique()->sort()->values();
    $deret = [];
    foreach ($nomor as $i => $n) {
        if ($i > 0 && $n - $nomor[$i - 1] === 2) {
            $deret[] = $n - 1;
        } elseif ($i > 0 && $n - $nomor[$i - 1] > 2) {
            $deret[] = '…';
        }
        $deret[] = $n;
    }
    $sel = 'flex h-9 min-w-[38px] items-center justify-center border-l border-cream-300 px-2 text-[13px] tabular-nums first:border-l-0';
    $panahHp = 'flex h-full w-12 flex-none items-center justify-center text-[18px] text-ink-900 hover:bg-cream-100 hover:text-ink-900 hover:no-underline';
    $templat = $alamat($paginator->url(987654321));
@endphp
@if ($paginator->total() > 0 && ($ringkas || $paginator->hasPages()))
    <nav @class(['mt-4' => $ringkas]) aria-label="Halaman" data-paginasi>
        {{-- sm ke atas --}}
        <div @class(['flex flex-wrap items-center justify-between gap-3 max-sm:hidden', 'px-1' => $ringkas])>
            @if ($ringkas)
                <span class="text-[13px] text-ink-500">
                    Menampilkan <strong class="font-semibold text-ink-900 tabular-nums">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> dari <strong class="font-semibold text-ink-900 tabular-nums">{{ $paginator->total() }}</strong>{{ isset($satuan) ? ' '.$satuan : '' }}
                </span>
            @endif
            @if ($paginator->hasPages())
                <div class="ml-auto flex overflow-hidden rounded-xl border border-cream-300 bg-cream-50">
                    @if ($paginator->onFirstPage())
                        <button type="button" disabled class="{{ $sel }} bg-transparent text-cream-400" aria-label="Halaman sebelumnya">‹</button>
                    @else
                        <a href="{{ $alamat($paginator->previousPageUrl()) }}" wire:click.prevent="previousPage('{{ $namaHalaman }}')" rel="prev" class="{{ $sel }} text-ink-900 hover:bg-cream-100 hover:text-ink-900 hover:no-underline" aria-label="Halaman sebelumnya">‹</a>
                    @endif
                    @foreach ($deret as $n)
                        @if ($n === '…')
                            <span class="{{ $sel }} text-ink-500" aria-hidden="true">…</span>
                        @elseif ($n === $sekarang)
                            <span aria-current="page" class="{{ $sel }} bg-brown-800 font-bold text-cream-50">{{ $n }}</span>
                        @else
                            <a href="{{ $alamat($paginator->url($n)) }}" wire:click.prevent="gotoPage({{ $n }}, '{{ $namaHalaman }}')" class="{{ $sel }} text-ink-900 hover:bg-cream-100 hover:text-ink-900 hover:no-underline" aria-label="Halaman {{ $n }}">{{ $n }}</a>
                        @endif
                    @endforeach
                    @if ($paginator->hasMorePages())
                        <a href="{{ $alamat($paginator->nextPageUrl()) }}" wire:click.prevent="nextPage('{{ $namaHalaman }}')" rel="next" class="{{ $sel }} text-ink-900 hover:bg-cream-100 hover:text-ink-900 hover:no-underline" aria-label="Halaman berikutnya">›</a>
                    @else
                        <button type="button" disabled class="{{ $sel }} bg-transparent text-cream-400" aria-label="Halaman berikutnya">›</button>
                    @endif
                </div>
            @endif
        </div>

        {{-- HP --}}
        <div class="sm:hidden">
            @if ($ringkas)
                <p class="m-0 text-center text-[11.5px] text-ink-500"><strong class="font-semibold text-ink-900 tabular-nums">{{ $paginator->firstItem() }}–{{ $paginator->lastItem() }}</strong> dari {{ $paginator->total() }} {{ $label }}</p>
            @endif
            @if ($paginator->hasPages())
                <div @class(['flex h-[50px] items-stretch overflow-hidden rounded-[14px] border border-cream-300 bg-cream-50 focus-within:border-clay-500', 'mt-2' => $ringkas])
                     x-data="{
                         n: '{{ $sekarang }}',
                         pergi() {
                             const v = parseInt(this.n, 10);
                             if (Number.isNaN(v) || ! /^\s*\d+\s*$/.test(this.n)) { this.n = '{{ $sekarang }}'; return; }
                             const h = Math.min({{ $akhir }}, Math.max(1, v));
                             this.n = String(h);
                             if (h === {{ $sekarang }}) return;
                             if ($el.closest('[wire\\:id]')) { $wire.gotoPage(h, '{{ $namaHalaman }}'); } else { window.location.href = @js($templat).replace('987654321', h); }
                         },
                     }">
                    @if ($paginator->onFirstPage())
                        <button type="button" disabled class="{{ $panahHp }} border-r border-cream-300 bg-transparent text-cream-400" aria-label="Halaman sebelumnya">‹</button>
                    @else
                        <a href="{{ $alamat($paginator->previousPageUrl()) }}" wire:click.prevent="previousPage('{{ $namaHalaman }}')" rel="prev" class="{{ $panahHp }} border-r border-cream-300" aria-label="Halaman sebelumnya">‹</a>
                    @endif
                    <label class="flex min-w-0 flex-1 items-center justify-center gap-2 text-[13px] text-ink-500">
                        Halaman
                        <input type="text" inputmode="numeric" pattern="[0-9]*" enterkeyhint="go" aria-label="Nomor halaman" x-model="n"
                               @keydown.enter.prevent="pergi()" @blur="pergi()" @focus="$el.select()"
                               value="{{ $sekarang }}" class="h-8 w-[46px] rounded-[9px] border border-cream-400 bg-white p-0 text-center text-[15px] font-bold tabular-nums text-ink-900 outline-none focus:border-2 focus:border-clay-500 focus:ring-[3px] focus:ring-[rgba(181,113,74,.18)]">
                        dari {{ $akhir }}
                    </label>
                    @if ($paginator->hasMorePages())
                        <a href="{{ $alamat($paginator->nextPageUrl()) }}" wire:click.prevent="nextPage('{{ $namaHalaman }}')" rel="next" class="{{ $panahHp }} border-l border-cream-300" aria-label="Halaman berikutnya">›</a>
                    @else
                        <button type="button" disabled class="{{ $panahHp }} border-l border-cream-300 bg-transparent text-cream-400" aria-label="Halaman berikutnya">›</button>
                    @endif
                </div>
            @endif
        </div>
    </nav>
@endif
