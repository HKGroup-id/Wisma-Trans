@php
    use App\Services\Reservasi\FolioService;
    use App\Support\KetentuanReservasi;

    $masukSah = \App\Livewire\Tamu\UbahReservasi::tanggalSah($masuk);
@endphp

{{-- Ubah reservasi instansi aturan baru oleh Manager (App\Livewire\Staf\Reservasi\UbahInstansi), di halaman detail reservasi --}}
<form wire:submit="simpan" novalidate class="flex flex-col gap-4" data-ubah-instansi>
    <div class="grid gap-3 sm:grid-cols-2">
        <x-staf.isian nama="masuk" label="Check-in"><x-input-tanggal wire:model.live="masuk" :value="$masuk" :min="today()->toDateString()" label="Check-in" /></x-staf.isian>
        <x-staf.isian nama="keluar" label="Check-out">
            <x-input-tanggal wire:model.live="keluar" :value="$keluar" label="Check-out"
                             :min="$masukSah ? \Carbon\CarbonImmutable::parse($masuk)->addDay()->toDateString() : null" :max="$masukSah ? \Carbon\CarbonImmutable::parse($masuk)->addDays($maksMalam)->toDateString() : null" /></x-staf.isian>
    </div>

    @if ($peringatan)
        {{-- Bukan blokir: peringatan tanggal mendadak / mundur jauh, alasan wajib dan dicatat di riwayat --}}
        <div class="flex flex-col gap-2 rounded border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3 py-2.5 text-[13px] text-[#7A520C]" role="status" data-peringatan-tanggal>
            @foreach ($peringatan as $p)
                <p class="m-0 font-semibold">{{ $p }}</p>
            @endforeach
            <x-staf.isian nama="alasanUbah" :label="KetentuanReservasi::LABEL_ALASAN">
                <input type="text" wire:model.live.debounce.500ms="alasanUbah" maxlength="150" placeholder="Contoh: {{ KetentuanReservasi::CONTOH_ALASAN }}" aria-required="true"
                       @class(['wt-input', 'is-invalid' => $errors->has('alasanUbah')]) data-alasan-ubah>
            </x-staf.isian>
        </div>
    @endif

    <section aria-label="Kamar" class="rounded border border-cream-300 bg-cream-50 p-3">
        <p class="m-0 mb-3 text-xs text-ink-500">Pilih kamar baru untuk menambah atau naik/turun tipe; lepas pilihan untuk mengurangi kamar. Kamar abu-abu tidak bisa dipilih.</p>
        <x-staf.pilih-kamar :tipe="$tipe" :per-tipe="$perTipe" :sisa="$sisa" :ringkas="$ringkas" aksi-otomatis="pilihOtomatis" :terpilih="$terpilih"
                            :isi-tamu="false" aksi-batal="hapusKamar" sembunyikan-kosong />
    </section>

    @if ($pratinjau)
        <div class="rounded bg-cream-200 px-3 py-2.5 text-[13px] leading-relaxed text-ink-900" data-ringkasan-ubah-instansi>
            <dl class="m-0 grid gap-1">
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Total menginap</dt><dd class="m-0 tabular-nums">{{ FolioService::rp($totalLama) }} → {{ FolioService::rp($pratinjau['total']) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Uang muka wajib</dt><dd class="m-0 tabular-nums" data-uang-muka-wajib>{{ FolioService::rp($pratinjau['dpLama']) }} → {{ FolioService::rp($pratinjau['dpBaru']) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Sudah dibayar</dt><dd class="m-0 tabular-nums">{{ FolioService::rp($pratinjau['dibayar']) }}</dd></div>
            </dl>
            @if ($pratinjau['kurang'] > 0)
                <p class="m-0 mt-2 font-semibold text-status-dirty" data-kekurangan-staf>{{ KetentuanReservasi::kekuranganStaf($pratinjau['kurang']) }}</p>
            @elseif ($pratinjau['saldo'] > 0)
                <p class="m-0 mt-2 font-semibold text-status-available" data-saldo-ditahan>{{ KetentuanReservasi::saldoStaf($pratinjau['saldo']) }}</p>
            @endif
            <ul class="m-0 mt-1.5 list-disc pl-4 text-xs text-ink-500">
                @foreach ($pratinjau['rincian'] as $baris_)
                    @unless (str_starts_with($baris_, 'total ') || str_starts_with($baris_, 'uang muka wajib') || str_starts_with($baris_, 'kurang bayar') || str_starts_with($baris_, 'saldo ditahan'))
                        <li>{{ \Illuminate\Support\Str::ucfirst($baris_) }}</li>
                    @endunless
                @endforeach
            </ul>
        </div>
    @endif
    @if ($galat)
        <p class="m-0 text-xs font-medium text-status-dirty" role="alert" data-galat-ubah data-error>{{ $galat }}</p>
    @endif
    @foreach (['tanggal', 'kamar', 'alasanUbah', 'verifikasi'] as $kunci)
        @error($kunci)<p class="m-0 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
    @endforeach

    <div class="flex flex-wrap items-center gap-2">
        <button type="submit" @disabled(! $pratinjau) wire:loading.attr="disabled" wire:target="simpan" class="h-10 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-60">Simpan perubahan</button>
        <button type="button" wire:click="$parent.tutupAksi()" class="wt-btn-sm h-10">Batal</button>
        <span class="text-xs text-ink-500">Kamar yang bertambah dibayar sebelum check-in; yang berkurang ditahan untuk tagihan. Perubahan dicatat di riwayat dan dikirim ke PIC.</span>
    </div>
</form>
