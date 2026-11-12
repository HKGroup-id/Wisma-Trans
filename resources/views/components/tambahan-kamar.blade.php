@props(['kunci', 'judul', 'tipe', 'pilih' => [], 'layanan', 'subjudul' => null, 'kasur' => null, 'wajib' => 0, 'dewasa' => null, 'anak' => null])
{{--
    Pilihan Extra bed dan Sarapan tambahan untuk satu kamar (App\Services\Reservasi\TambahanKamar). Dipakai halaman Pesan
    Kamar tamu dan Reservasi Langsung FO; komponen Livewire induknya punya aksi aturTambahan(kunci, jenis, jumlah).
    Harga dari tabel services; judul dan keterangan dari TambahanKamar (extra bed belum termasuk sarapan).
    Sarapan tambahan mengikuti jumlah orang di kamar (TambahanKamar::maksSarapan; dewasa/anak null = tidak diketahui):
    maks 0 tidak ditampilkan, maks 1 hanya kotak centang, maks 2 ke atas kotak centang lalu stepper 1..maks
    (awal = kekurangan di kamar, atau maks bila kamarnya sudah cukup). Rincian dan teksnya dihitung TambahanKamar::hitungSarapan
    untuk setiap jumlah extra bed (0..maks extra bed), jadi komponen Alpine tambahanKamar (resources/js/app.js) langsung
    memakai rincian yang sesuai saat extra bed dicentang dan mengirim tiap perubahan ke server; isinya wire:ignore dan
    baru diganti bila jumlah tamu atau jenis kasur berubah.
    wajib = extra bed yang harus ada karena tamu kamar ini melebihi kapasitas jenis kasurnya; tidak bisa dilepas.
--}}
@php
    use App\Services\Reservasi\TambahanKamar;

    $extra = (int) ($pilih['extra'] ?? 0);
    $sarapan = (int) ($pilih['sarapan'] ?? 0);
    $maksExtra = TambahanKamar::maksExtraBed();
    $wajib = (int) $wajib;
    // Rincian sarapan per jumlah extra bed yang mungkin dipilih
    $hitung = collect(range(0, max($maksExtra, $extra)))->mapWithKeys(fn ($n) => [$n => TambahanKamar::hitungSarapan($tipe, $kasur, $dewasa, $anak, $n)])->all();
    $h = $hitung[$extra];
    $maksSarapan = $h['maks'];
    $id = 'tambahan-'.\Illuminate\Support\Str::slug((string) $kunci);
    // Isi diganti (Alpine dimulai ulang) hanya bila bahan perhitungannya berubah
    $tanda = implode('-', [$id, $kasur ?? 'x', $dewasa ?? 'x', $anak ?? 'x', $wajib, $maksExtra, $layanan['extra']?->id ?? 0, $layanan['sarapan']?->id ?? 0]);
    $tombol = 'flex h-7 w-7 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full border-0 bg-transparent text-brown-800 hover:bg-cream-200 disabled:cursor-default disabled:opacity-30 disabled:hover:bg-transparent';
@endphp
<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-lg border border-cream-300 bg-cream-50']) }} data-tambahan-kamar="{{ $kunci }}">
    <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 border-b border-cream-300 bg-cream-100 px-4 py-2.5">
        <span class="min-w-0">
            <span class="block text-[13px] font-semibold text-ink-900">{{ $judul }}</span>
            <span class="block text-xs text-ink-500" data-sarapan-termasuk>Sarapan termasuk untuk {{ $tipe->sarapan() }} orang</span>
        </span>
        @if ($subjudul)<span class="text-xs text-ink-500">{{ $subjudul }}</span>@endif
    </div>
    <div wire:ignore wire:key="{{ $tanda }}" class="divide-y divide-cream-300"
         x-data="tambahanKamar(@js(['kunci' => $kunci, 'extra' => $extra, 'sarapan' => $sarapan, 'wajib' => $wajib, 'maksExtra' => $maksExtra, 'hitung' => $hitung]))">
        @if ($layanan['extra'])
            <div class="flex flex-wrap items-start gap-x-3 gap-y-2 px-4 py-3" data-pilihan-tambahan="extra">
                <input type="checkbox" id="{{ $id }}-extra" @checked($extra > 0) :checked="extra > 0" @disabled($wajib > 0) @change="aturExtra($event.target.checked ? 1 : 0)"
                       class="mt-0.5 h-4 w-4 flex-none cursor-pointer accent-brown-800 disabled:cursor-default">
                <label for="{{ $id }}-extra" class="min-w-0 flex-[1_1_calc(100%-28px)] cursor-pointer sm:flex-1">
                    <span class="block text-sm font-semibold leading-snug text-ink-900">{{ TambahanKamar::NAMA['extra'] }}</span>
                    <span class="mt-0.5 block text-xs leading-relaxed text-ink-500" data-keterangan-tambahan>{{ TambahanKamar::keterangan('extra') }}</span>
                    @if ($wajib > 0)<span class="mt-1 block text-xs font-semibold text-[#8A5A0B]" data-extra-wajib>Wajib: jumlah tamu kamar ini melebihi kapasitas kasurnya.</span>@endif
                </label>
                <div class="ml-7 flex flex-wrap items-center gap-x-3 gap-y-2 sm:ml-0 sm:flex-col sm:items-end">
                    <span class="whitespace-nowrap text-[13px] font-semibold tabular-nums text-clay-600">{{ TambahanKamar::hargaTeks($layanan['extra']) }}</span>
                    @if ($maksExtra > 1)
                        <div x-show="extra > 0" @style(['display: none' => $extra === 0]) class="flex items-center gap-0.5 rounded-full border border-cream-300 bg-cream-50 p-0.5" role="group" aria-label="Jumlah extra bed">
                            <button type="button" @click="aturExtra(extra - 1)" :disabled="extra <= Math.max(1, {{ $wajib }})" aria-label="Kurangi Extra bed" class="{{ $tombol }}">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>
                            </button>
                            <span class="min-w-6 text-center text-sm font-bold tabular-nums" x-text="extra" data-jumlah-tambahan>{{ $extra }}</span>
                            <button type="button" @click="aturExtra(extra + 1)" :disabled="extra >= {{ $maksExtra }}" aria-label="Tambah Extra bed" class="{{ $tombol }}">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                            </button>
                        </div>
                    @endif
                </div>
            </div>
        @endif
        @if ($layanan['sarapan'])
            {{-- Tidak ditampilkan bila semua orang di kamar ini sudah termasuk sarapan (maks 0) --}}
            <div x-show="maks > 0" @style(['display: none' => $maksSarapan === 0]) class="flex flex-wrap items-start gap-x-3 gap-y-2 px-4 py-3"
                 data-pilihan-tambahan="sarapan" data-maks-sarapan="{{ $maksSarapan }}" :data-maks-sarapan="maks">
                <input type="checkbox" id="{{ $id }}-sarapan" @checked($sarapan > 0) :checked="sarapan > 0" @change="centangSarapan($event.target.checked)"
                       class="mt-0.5 h-4 w-4 flex-none cursor-pointer accent-brown-800">
                <label for="{{ $id }}-sarapan" class="min-w-0 flex-[1_1_calc(100%-28px)] cursor-pointer sm:flex-1">
                    <span class="block text-sm font-semibold leading-snug text-ink-900">{{ TambahanKamar::NAMA['sarapan'] }}</span>
                    <span class="mt-0.5 block text-xs leading-relaxed text-ink-500" x-text="h.keterangan" data-keterangan-tambahan>{{ $h['keterangan'] }}</span>
                    <span x-show="h.catatan" x-text="h.catatan" @style(['display: none' => ! $h['catatan']]) class="mt-0.5 block text-[11px] leading-relaxed text-ink-500" data-catatan-sarapan>{{ $h['catatan'] }}</span>
                </label>
                <div class="ml-7 flex flex-wrap items-center gap-x-3 gap-y-2 sm:ml-0 sm:flex-col sm:items-end">
                    <span class="whitespace-nowrap text-[13px] font-semibold tabular-nums text-clay-600">{{ TambahanKamar::hargaTeks($layanan['sarapan']) }}</span>
                    {{-- Maks 1: cukup kotak centang; maks 2 ke atas: stepper 1..maks setelah dicentang --}}
                    <div x-show="sarapan > 0 && maks > 1" @style(['display: none' => ! ($sarapan > 0 && $maksSarapan > 1)])
                         class="flex items-center gap-0.5 rounded-full border border-cream-300 bg-cream-50 p-0.5" role="group" aria-label="Jumlah orang sarapan tambahan" data-stepper-sarapan>
                        <button type="button" @click="aturSarapan(sarapan - 1)" :disabled="sarapan <= 1" aria-label="Kurangi Sarapan tambahan" class="{{ $tombol }}">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M5 12h14"/></svg>
                        </button>
                        <span class="min-w-6 text-center text-sm font-bold tabular-nums" x-text="sarapan" data-jumlah-tambahan>{{ $sarapan }}</span>
                        <button type="button" @click="aturSarapan(sarapan + 1)" :disabled="sarapan >= maks" aria-label="Tambah Sarapan tambahan" class="{{ $tombol }}">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        </button>
                    </div>
                </div>
                {{-- Petunjuk netral, bukan peringatan: extra bed belum termasuk sarapan --}}
                <p x-show="extra > 0 && sarapan === 0" @style(['display: none' => ! ($extra > 0 && $sarapan === 0)])
                   class="m-0 ml-7 flex basis-full items-start gap-1.5 rounded bg-cream-100 px-2.5 py-1.5 text-xs leading-relaxed text-ink-900" data-petunjuk-sarapan>
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" class="mt-px flex-none text-ink-500" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                    {{ TambahanKamar::PETUNJUK_SARAPAN }}
                </p>
            </div>
        @endif
    </div>
</div>
