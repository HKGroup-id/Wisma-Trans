@php
    /*
     * Isian jadwal aula bersama (formulir tamu /aula/ajukan, Catat pengajuan staf, Pemesanan langsung). Aula disewa per hari
     * penuh: tanggal mulai, "Lebih dari satu hari", tanggal berakhir (paling lama AulaService::MAKS_HARI hari), lalu jam acara
     * yang hanya informasi untuk persiapan ruangan dan konsumsi.
     *
     * $m        nama properti Livewire: ['tanggal' => ..., 'akhir' => ..., 'mulai' => ..., 'selesai' => ...]
     * $nilai    nilai saat ini dengan kunci yang sama
     * $terpakai tanggal Y-m-d yang sudah dipesan (dinonaktifkan di kalender)
     * $bentrok  teks bentrok (AulaService::teksBentrok) atau null
     * $tinggi   kelas tinggi isian (tamu: h-11)
     * $tamu     true di formulir tamu (kalimat untuk penyewa)
     */
    $tinggi = $tinggi ?? '';
    $bentrok = $bentrok ?? null;
    $galatJadwal = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    $tglMulai = rescue(fn () => filled($nilai['tanggal']) ? \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $nilai['tanggal']) : null, null, false);
    $tglAkhir = rescue(fn () => filled($nilai['akhir']) ? \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $nilai['akhir']) : null, null, false);
    $maksHari = \App\Services\Layanan\AulaService::MAKS_HARI;
    $akhir = $tglAkhir && $tglMulai && $tglAkhir->gte($tglMulai) ? $tglAkhir : $tglMulai;
    $jumlahHari = $tglMulai ? \App\Models\HallBooking::hitungHari($tglMulai, $akhir) : null;
    $lintasAwal = $tglMulai && $tglAkhir && $tglAkhir->gt($tglMulai);
    $pilihanJam = collect(range(0, 47))->mapWithKeys(fn ($i) => [sprintf('%02d:%02d', intdiv($i, 2), ($i % 2) * 30) => sprintf('%02d.%02d', intdiv($i, 2), ($i % 2) * 30)]);
    $cepat = ['Pagi' => ['08:00', '12:00'], 'Siang' => ['13:00', '17:00'], 'Malam' => ['18:00', '22:00'], 'Seharian' => ['08:00', '22:00']];
@endphp
<div x-data="{ lintas: @js((bool) $lintasAwal) }" class="grid gap-4 sm:col-span-2 sm:grid-cols-2" data-isian-jadwal-aula>
    <label class="block">
        <span class="wt-field-label mb-1.5 block">Tanggal mulai <x-tanda-wajib /></span>
        <x-input-tanggal wire:model.live="{{ $m['tanggal'] }}" :value="$nilai['tanggal']" :min="today()->toDateString()" :tutup="$terpakai" panjang wajib placeholder="Pilih tanggal"
                         :kelas-isian="trim($tinggi.' '.$galatJadwal($m['tanggal']))" label="Tanggal mulai" />
    </label>
    <div class="flex items-end pb-2.5">
        <label class="flex items-center gap-2 pointer-coarse:min-h-11 text-[13px]">
            <input type="checkbox" x-model="lintas" @change="if (!lintas) $wire.set('{{ $m['akhir'] }}', '')" class="h-4 w-4 accent-brown-800" data-lebih-sehari>
            Lebih dari satu hari
        </label>
    </div>
    <label x-show="lintas" x-cloak class="block">
        <span class="wt-field-label mb-1.5 block">Tanggal berakhir</span>
        <x-input-tanggal wire:model.live="{{ $m['akhir'] }}" :value="$nilai['akhir']" :min="$tglMulai?->toDateString() ?? today()->toDateString()"
                         :max="$tglMulai?->addDays($maksHari - 1)->toDateString()" :tutup="$terpakai" panjang kosong placeholder="Pilih tanggal"
                         :kelas-isian="trim($tinggi.' '.$galatJadwal($m['akhir']))" label="Tanggal berakhir" />
    </label>
    <div class="sm:col-span-2">
        @if ($jumlahHari)
            <p class="m-0 text-[13px] font-semibold text-ink-900" data-jumlah-hari-aula>{{ $jumlahHari }} hari · {{ $jumlahHari > 1 ? \App\Models\HallBooking::rentangTanggal($tglMulai, $akhir) : $tglMulai->translatedFormat('D, j M Y') }}</p>
        @endif
        <p class="m-0 mt-1 text-xs leading-snug text-ink-500" data-keterangan-hari-aula>Aula disewa per hari penuh, paling lama {{ $maksHari }} hari.</p>
        @if ($tamu ?? false)
            <p class="m-0 mt-0.5 text-xs leading-snug text-ink-500">Perlu waktu untuk dekorasi? Pilih juga tanggal sebelumnya.</p>
        @endif
    </div>

    <div class="sm:col-span-2">
        <div class="mb-2 flex flex-wrap gap-2" role="group" aria-label="Pilihan jam cepat">
            @foreach ($cepat as $l => [$a, $b])
                <button type="button" @click="$wire.set('{{ $m['mulai'] }}', '{{ $a }}', false); $wire.set('{{ $m['selesai'] }}', '{{ $b }}')"
                        @class(['h-8 pointer-coarse:h-11 rounded-full border px-3 text-[13px] font-semibold sm:text-[12px]',
                            'border-brown-800 bg-brown-800 text-cream-50' => $nilai['mulai'] === $a && $nilai['selesai'] === $b,
                            'border-cream-300 bg-cream-50 text-brown-800 hover:bg-cream-200' => ! ($nilai['mulai'] === $a && $nilai['selesai'] === $b)])
                        data-jam-cepat="{{ $l }}">{{ $l }} {{ str_replace(':', '.', $a) }}–{{ str_replace(':', '.', $b) }}</button>
            @endforeach
        </div>
        <div class="grid grid-cols-2 gap-3">
            <label class="block">
                <span class="wt-field-label mb-1.5 block"><span x-text="lintas ? 'Jam mulai (hari pertama)' : 'Jam mulai acara'">Jam mulai acara</span> <x-tanda-wajib /></span>
                <select wire:model.live="{{ $m['mulai'] }}" aria-required="true" class="wt-input tabular-nums {{ $tinggi }} {{ $galatJadwal($m['mulai']) }}" data-jam-mulai-aula>
                    @foreach ($pilihanJam as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                </select>
            </label>
            <label class="block">
                <span class="wt-field-label mb-1.5 block"><span x-text="lintas ? 'Jam selesai (hari terakhir)' : 'Jam selesai acara'">Jam selesai acara</span> <x-tanda-wajib /></span>
                <select wire:model.live="{{ $m['selesai'] }}" aria-required="true" class="wt-input tabular-nums {{ $tinggi }} {{ $galatJadwal($m['selesai']) }}" data-jam-selesai-aula>
                    @foreach ($pilihanJam as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                </select>
            </label>
        </div>
        <p class="m-0 mt-1.5 text-xs leading-snug text-ink-500">{{ ($tamu ?? false) ? 'Jam acara kami gunakan untuk menyiapkan ruangan dan konsumsi.' : 'Jam acara hanya untuk persiapan ruangan dan konsumsi.' }}</p>
        @foreach (array_unique(array_merge(array_values($m), $galatLain ?? [])) as $f)
            @error($f)<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
        @endforeach
        @if ($bentrok)
            <p class="mb-0 mt-2 rounded-md bg-[rgba(212,81,74,.08)] px-3 py-2 text-xs text-status-dirty" role="alert" data-bentrok-aula>{{ $bentrok }}</p>
        @endif
    </div>
</div>
