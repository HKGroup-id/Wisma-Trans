@php
    use App\Livewire\Tamu\UbahReservasi;
    use App\Services\Reservasi\FolioService;

    $lamaMasuk = $r->masuk();
    $lamaKeluar = $r->keluar();
    $selisih = $ringkasan ? $ringkasan['total'] - $totalLama : 0;
    $kalender = [
        'hariIni' => today()->toDateString(),
        'masuk' => $lamaMasuk->toDateString(),
        'keluar' => $lamaKeluar->toDateString(),
        'maksMalam' => $maksMalam,
        'maks' => $batasBaru->toDateString(),
        'malamMin' => $malamLama,
        'pembanding' => ['masuk' => $lamaMasuk->toDateString(), 'keluar' => $lamaKeluar->toDateString()],
    ];
@endphp

{{-- Tombol "Ubah tanggal" (baris kartu Kelola reservasi) dan modal Pilih tanggal baru (App\Livewire\Tamu\UbahReservasi) --}}
<div data-ubah-reservasi>
    <button type="button" @click="$dispatch('buka-modal', { id: 'ubah-tanggal-modal', asal: $el })" aria-haspopup="dialog"
            class="h-10 w-full whitespace-nowrap rounded-lg border border-cream-400 bg-cream-50 px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-200 sm:w-auto" data-tombol-ubah-tanggal>Ubah tanggal</button>

    <x-modal-tamu id="ubah-tanggal-modal" judul="Pilih tanggal baru" lebar="max-w-[720px]" lembar class="wt-teks-ringkas" data-modal-ubah>
        {{-- Kalender (Alpine) tidak ikut dirender ulang Livewire; tanggal lengkap dikirim ke pilihTanggal untuk dicek --}}
        <div wire:ignore x-data="wtGabung(wtRentangInap(@js($kalender)), {
                init() { this.$watch('keluar', (k) => this.$wire.pilihTanggal(this.masuk, k ?? '')); },
                get baru() { return this.keluar && ! (this.masuk === @js($kalender['masuk']) && this.keluar === @js($kalender['keluar'])); },
             })" @resize.window.debounce.150ms="lebar = window.innerWidth">
            <x-tamu.rentang-tanggal sebaris />

            {{-- Perbandingan tanggal --}}
            <div class="mt-5 grid grid-cols-2 overflow-hidden rounded-xl border border-cream-300" data-banding-tanggal>
                <div class="min-w-0 bg-cream-100 px-4 py-3">
                    <div class="text-[11px] font-semibold uppercase tracking-[.12em] text-ink-500">Sebelumnya</div>
                    <div class="mt-1 text-[13px] text-ink-500 line-through decoration-1">{{ $lamaMasuk->translatedFormat('D, j M') }} – {{ $lamaKeluar->translatedFormat('D, j M') }} · {{ $malamLama }} malam</div>
                </div>
                <div class="min-w-0 border-l border-cream-300 px-4 py-3">
                    <div class="text-[11px] font-semibold uppercase tracking-[.12em] text-clay-600">Tanggal baru</div>
                    <div class="mt-1 text-[13px]" :class="baru ? 'font-bold text-ink-900' : 'text-ink-500'"
                         x-text="baru ? teksRentang + ' · ' + malam + ' malam' : (keluar ? 'Pilih tanggal di kalender' : 'Pilih tanggal check-out')">Pilih tanggal di kalender</div>
                </div>
            </div>
        </div>

        {{-- Ketersediaan dan harga: pratinjau, belum disimpan --}}
        <div class="mt-4 min-h-[24px]" aria-live="polite">
            <div wire:loading.flex wire:target="pilihTanggal" class="items-center gap-2 text-[13px] text-ink-500" data-memeriksa>
                <svg class="animate-spin" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.2-8.56" stroke-linecap="round"/></svg>
                Memeriksa ketersediaan…
            </div>
            <div wire:loading.remove wire:target="pilihTanggal">
                @if ($ringkasan)
                    <div class="flex flex-col gap-2 rounded-xl border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.08)] px-4 py-3" data-pratinjau-ubah>
                        <p class="m-0 flex items-center gap-2 text-[13px] font-semibold text-status-available"><x-tamu.ikon nama="cek" ukuran="15" />Kamar tersedia untuk tanggal ini</p>
                        <dl class="m-0 flex flex-col gap-1 text-[13px]">
                            <div class="flex justify-between gap-3"><dt class="text-ink-500">Total menginap baru</dt><dd class="m-0 font-semibold tabular-nums">{{ FolioService::rp($ringkasan['total']) }}</dd></div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-ink-500">Selisih</dt>
                                <dd class="m-0 text-right font-semibold tabular-nums" data-selisih-ubah>
                                    @if ($selisih > 0)
                                        +{{ FolioService::rp($selisih) }} dibayar saat check-out
                                    @elseif ($selisih < 0)
                                        −{{ FolioService::rp(-$selisih) }} dari total sebelumnya
                                    @else
                                        Tidak ada perubahan harga
                                    @endif
                                </dd>
                            </div>
                        </dl>
                    </div>
                @elseif ($galat)
                    <p class="m-0 flex items-start gap-2 rounded-xl border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-4 py-3 text-[13px] font-medium text-status-dirty" role="alert" data-galat-ubah>
                        <x-tamu.ikon nama="info" ukuran="15" class="mt-px" />{{ $galat }}
                    </p>
                @endif
            </div>
        </div>

        <x-slot:kaki>
            @if ($errors->any())
                <p class="mb-3 mt-0 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $errors->first() }}</p>
            @endif
            @if ($yakin && $ringkasan)
                <p class="mb-3 mt-0 text-[13px] font-semibold text-ink-900" data-konfirmasi-ubah>Tanggal hanya bisa diubah satu kali. Ubah ke {{ $ringkasan['rentangHari'] }}?</p>
                <div class="flex gap-2.5">
                    <button type="button" wire:click="$set('yakin', false)" class="h-11 rounded-lg border border-cream-400 bg-transparent px-5 text-[13px] font-semibold text-brown-800 hover:bg-cream-200">Kembali</button>
                    <button type="button" wire:click="simpan" wire:loading.attr="disabled" wire:target="simpan"
                            class="h-11 flex-1 rounded-lg border-0 bg-clay-500 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:opacity-60">Ya, ubah tanggal</button>
                </div>
            @else
                <div class="flex gap-2.5">
                    <button type="button" @click="tutup()" class="h-11 rounded-lg border border-cream-400 bg-transparent px-5 text-[13px] font-semibold text-brown-800 hover:bg-cream-200">Batal</button>
                    <button type="button" wire:click="simpan" @disabled(! $ringkasan) wire:loading.attr="disabled" wire:target="pilihTanggal,simpan"
                            class="h-11 flex-1 rounded-lg border-0 bg-clay-500 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-50" data-simpan-ubah>Simpan tanggal baru</button>
                </div>
            @endif
        </x-slot:kaki>
    </x-modal-tamu>
</div>
