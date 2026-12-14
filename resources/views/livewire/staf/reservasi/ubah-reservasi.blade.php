@php use App\Services\Reservasi\FolioService; @endphp

{{-- Ubah reservasi oleh Front Office (App\Livewire\Staf\Reservasi\UbahReservasi), di halaman detail reservasi (DetailReservasi) --}}
<form wire:submit="simpan" novalidate class="flex flex-col gap-4" data-ubah-reservasi-staf>
    <div class="grid gap-3 sm:grid-cols-2">
        <x-staf.isian nama="masuk" label="Check-in"><x-input-tanggal wire:model.live="masuk" :value="$masuk" :min="today()->toDateString()" label="Check-in" /></x-staf.isian>
        <x-staf.isian nama="keluar" label="Check-out">@php $masukSah = \App\Livewire\Tamu\UbahReservasi::tanggalSah($masuk); @endphp
            {{-- Check-out minimal sehari setelah check-in --}}
            <x-input-tanggal wire:model.live="keluar" :value="$keluar" label="Check-out"
                             :min="$masukSah ? \Carbon\CarbonImmutable::parse($masuk)->addDay()->toDateString() : null" :max="$masukSah ? \Carbon\CarbonImmutable::parse($masuk)->addDays($maksMalam)->toDateString() : null" /></x-staf.isian>
    </div>

    @foreach ($baris as $i => $b)
        <fieldset wire:key="ubah-staf-{{ $b->id }}" class="m-0 flex flex-col gap-3 rounded border border-cream-300 bg-cream-50 p-3" data-ubah-kamar>
            <legend class="px-1 text-xs font-semibold uppercase tracking-[.06em] text-ink-500">Kamar {{ $i + 1 }}{{ $b->room ? ' · sekarang '.$b->room->room_number : '' }}</legend>
            <label class="block"><span class="wt-field-label mb-1.5 block">Tipe kamar dan jenis kasur</span>
                <select wire:model.live="kamar.{{ $b->id }}.pilihan" class="wt-input">
                    @foreach ($pilihanBaris[$b->id] ?? $pilihan as $nilai => $p)
                        <option value="{{ $nilai }}">{{ $p['label'] }}</option>
                    @endforeach
                </select></label>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <label class="block"><span class="wt-field-label mb-1.5 block">Dewasa</span>
                    <select wire:model.live="kamar.{{ $b->id }}.dewasa" class="wt-input">
                        @for ($n = 1; $n <= max($batas[$b->id]['dewasa'], (int) $kamar[$b->id]['dewasa']); $n++)<option value="{{ $n }}">{{ $n }}</option>@endfor
                    </select></label>
                <label class="block"><span class="wt-field-label mb-1.5 block">Anak</span>
                    <select wire:model.live="kamar.{{ $b->id }}.anak" class="wt-input">
                        @for ($n = 0; $n <= max($batas[$b->id]['anak'], (int) $kamar[$b->id]['anak']); $n++)<option value="{{ $n }}">{{ $n }}</option>@endfor
                    </select></label>
                @if ($extraTersedia > 0)
                    <label class="block"><span class="wt-field-label mb-1.5 block">Extra bed</span>
                        <select wire:model.live="kamar.{{ $b->id }}.extra" class="wt-input">
                            @for ($n = 0; $n <= $extraTersedia; $n++)<option value="{{ $n }}">{{ $n }}</option>@endfor
                        </select></label>
                @endif
                @if ($batas[$b->id]['ketSarapan'] !== null)
                    {{-- Batas 0 (semua tamu sudah termasuk sarapan): isian nonaktif dengan keterangan "Sudah termasuk semua (...)" --}}
                    <label class="block min-w-0"><span class="wt-field-label mb-1.5 block">Sarapan tambahan</span>
                        <select wire:model.live="kamar.{{ $b->id }}.sarapan" class="wt-input" @disabled($batas[$b->id]['sarapan'] === 0) data-sarapan-ubah="{{ $batas[$b->id]['sarapan'] }}">
                            @for ($n = 0; $n <= $batas[$b->id]['sarapan']; $n++)<option value="{{ $n }}">{{ $n }} orang</option>@endfor
                        </select>
                        <span class="mt-1 block text-[11px] leading-snug text-ink-900" data-keterangan-sarapan-staf>{{ $batas[$b->id]['ketSarapan'] }}</span></label>
                @endif
            </div>
            @if ($sarapanDipotong[$b->id] ?? false)
                <p class="m-0 text-[11px] font-semibold leading-snug text-[#7A520C]" role="status" data-sarapan-dikurangi>{{ \App\Services\Reservasi\TambahanKamar::TEKS_SARAPAN_DIKURANGI }}</p>
            @endif
            <p class="m-0 text-xs text-ink-500">Muat {{ $batas[$b->id]['kapasitas'] }}{{ $extraTersedia > 0 ? ', ditambah 1 orang per extra bed' : '' }}. Extra bed termasuk sarapan untuk 1 orang.</p>
        </fieldset>
    @endforeach

    {{-- Pilihan yang tidak tersedia: tipe/kasur lain yang kosong dan tanggal terdekat (maks 14 hari ke depan) --}}
    @if ($tanpaKamar)
        <p class="m-0 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-xs font-medium text-status-dirty" role="status" data-tanpa-kamar>Tidak ada kamar tersedia untuk tanggal ini. Ubah tanggal atau pilih tipe lain.</p>
    @endif
    @if ($tidakTersedia)
        <div class="rounded bg-[rgba(232,172,69,.14)] px-3 py-2.5 text-xs text-[#7A520C]" role="status" data-pilihan-lain>
            <div class="font-semibold">Kamar tidak tersedia. Pilihan lain:</div>
            @if ($saranKamar || $saranTanggal)
                <ul class="m-0 mt-1.5 flex list-none flex-col gap-1.5 p-0">
                    @foreach ($saranKamar as $id => $daftar)
                        @foreach ($daftar as $nilai => $p)
                            <li class="flex flex-wrap items-center justify-between gap-2">
                                <span>Kamar {{ $nomorBaris[$id] }}: {{ $p['nama'] }} (sisa {{ $p['sisa'] }})</span>
                                <button type="button" wire:click="pakaiKamar({{ $id }}, @js($nilai))" class="wt-btn-sm" data-pakai-kamar>Pakai pilihan ini</button>
                            </li>
                        @endforeach
                    @endforeach
                    @if ($saranTanggal)
                        <li class="flex flex-wrap items-center justify-between gap-2" data-saran-tanggal>
                            <span>{{ $saranTanggal['teks'] }} (tipe yang sama)</span>
                            <button type="button" wire:click="pakaiTanggal(@js($saranTanggal['masuk']))" class="wt-btn-sm">Pakai pilihan ini</button>
                        </li>
                    @endif
                </ul>
            @else
                <p class="m-0 mt-1">Tidak ada kamar yang cocok dalam 14 hari ke depan.</p>
            @endif
        </div>
    @endif

    @if ($ringkasan)
        <div class="rounded bg-cream-200 px-3 py-2.5 text-[13px] leading-relaxed text-ink-900" data-ringkasan-ubah>
            <div class="font-semibold">Total {{ FolioService::rp($totalLama) }} → {{ FolioService::rp($ringkasan['total']) }} · Uang muka dibayar {{ FolioService::rp($uangMuka) }} · Sisa dibayar saat check-in {{ FolioService::rp(max(0, $ringkasan['total'] - $dibayar)) }}</div>
            <ul class="m-0 mt-1 list-disc pl-4 text-xs text-ink-500">
                @foreach ($ringkasan['rincian'] as $baris_)
                    @unless (str_starts_with($baris_, 'total ') || str_starts_with($baris_, 'selisih '))<li>{{ \Illuminate\Support\Str::ucfirst($baris_) }}</li>@endunless
                @endforeach
            </ul>
        </div>
        @if ($ringkasan['total'] < $uangMuka)
            <p class="m-0 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-xs font-medium text-status-dirty" role="alert" data-peringatan-refund>
                Total baru lebih kecil dari uang muka. Selisih {{ FolioService::rp(max(0, $dibayar - $ringkasan['total'])) }} masuk antrean pengembalian dana.
            </p>
        @endif
    @endif
    @if ($galat)
        <p class="m-0 text-xs font-medium text-status-dirty" role="alert" data-galat-ubah data-error>{{ $galat }}</p>
    @endif
    @error('tanggal')<p class="m-0 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
    @error('kamar')<p class="m-0 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
    @error('tambahan')<p class="m-0 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror

    <div class="flex flex-wrap items-center gap-2">
        <button type="submit" @disabled(! $ringkasan) wire:loading.attr="disabled" wire:target="simpan" class="h-10 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-60">Simpan perubahan</button>
        <button type="button" wire:click="$parent.tutupAksi()" class="wt-btn-sm h-10">Batal</button>
        <span class="text-xs text-ink-500">Harga tipe yang sama tetap; tipe baru memakai harga tipe itu. Perubahan dicatat di riwayat dan dikirim ke tamu.</span>
    </div>
</form>
