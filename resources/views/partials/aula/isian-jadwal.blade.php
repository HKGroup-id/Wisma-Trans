@php
    /*
     * Isian jadwal aula bersama (formulir tamu /aula/ajukan, Catat pengajuan staf, Pemesanan langsung). Aula disewa per hari
     * penuh: tanggal mulai dan tanggal selesai selalu berdampingan (paling lama AulaService::MAKS_HARI hari; tanggal selesai
     * mengikuti tanggal mulai lewat AulaService::rapikanTanggalAkhir), lalu jam acara yang hanya informasi untuk persiapan
     * ruangan dan konsumsi.
     *
     * $m           nama properti Livewire: ['tanggal' => ..., 'akhir' => ..., 'mulai' => ..., 'selesai' => ...]
     * $nilai       nilai saat ini dengan kunci yang sama
     * $terpakai    tanggal Y-m-d yang sudah dipesan (dinonaktifkan di kalender)
     * $bentrok     teks bentrok (AulaService::teksBentrok) atau null
     * $cekTersedia false bila halaman tidak memeriksa bentrok di sini (Pemesanan langsung punya pemeriksaan sendiri):
     *              pita jumlah hari tampil netral tanpa kata "tersedia"
     * $tinggi      kelas tinggi isian (tamu: h-11)
     * $tamu        true di formulir tamu (kalimat untuk penyewa)
     */
    $tinggi = $tinggi ?? '';
    $bentrok = $bentrok ?? null;
    $cekTersedia = $cekTersedia ?? true;
    $galatJadwal = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    $tglMulai = rescue(fn () => filled($nilai['tanggal']) ? \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $nilai['tanggal']) : null, null, false);
    $tglAkhir = rescue(fn () => filled($nilai['akhir']) ? \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $nilai['akhir']) : null, null, false);
    $maksHari = \App\Services\Layanan\AulaService::MAKS_HARI;
    $akhir = $tglAkhir && $tglMulai && $tglAkhir->gte($tglMulai) ? $tglAkhir : $tglMulai;
    $jumlahHari = $tglMulai ? \App\Models\HallBooking::hitungHari($tglMulai, $akhir) : null;
    $pilihanJam = collect(range(0, 47))->mapWithKeys(fn ($i) => [sprintf('%02d:%02d', intdiv($i, 2), ($i % 2) * 30) => sprintf('%02d.%02d', intdiv($i, 2), ($i % 2) * 30)]);
    // Di HP kolom tanggal sempit: tanpa nama hari di kanan, ruang kanan isian dikecilkan
    $kelasTanggal = 'max-sm:[&_[data-hari-tampil]]:hidden';
    $isianTanggal = fn ($f) => trim($tinggi.' max-sm:!pl-8 max-sm:!pr-2 '.$galatJadwal($f));
@endphp
<div class="grid gap-4 sm:col-span-2" data-isian-jadwal-aula>
    <div>
        <div class="grid grid-cols-2 gap-3">
            <label class="block min-w-0">
                <span class="wt-field-label mb-1.5 block whitespace-nowrap max-sm:tracking-[.06em]">Tanggal mulai <x-tanda-wajib /></span>
                <x-input-tanggal wire:model.live="{{ $m['tanggal'] }}" :value="$nilai['tanggal']" :min="today()->toDateString()" :tutup="$terpakai" wajib placeholder="Pilih tanggal"
                                 :class="$kelasTanggal" :kelas-isian="$isianTanggal($m['tanggal'])" label="Tanggal mulai" />
            </label>
            <label class="block min-w-0">
                <span class="wt-field-label mb-1.5 block whitespace-nowrap max-sm:tracking-[.06em]">Tanggal selesai <x-tanda-wajib /></span>
                <x-input-tanggal wire:model.live="{{ $m['akhir'] }}" :value="$nilai['akhir']" :min="$tglMulai?->toDateString() ?? today()->toDateString()"
                                 :max="$tglMulai?->addDays($maksHari - 1)->toDateString()" :tutup="$terpakai" kosong wajib placeholder="Pilih tanggal"
                                 :class="$kelasTanggal" :kelas-isian="$isianTanggal($m['akhir'])" label="Tanggal selesai" />
            </label>
        </div>
        @if ($jumlahHari && ! $bentrok)
            @php $teksTanggal = $jumlahHari > 1 ? \App\Models\HallBooking::rentangTanggal($tglMulai, $akhir) : $tglMulai->translatedFormat('D, j M Y'); @endphp
            <p @class(['m-0 mt-3 flex items-start gap-2 rounded-xl px-3 py-2 text-[12.5px] font-semibold leading-snug',
                    'bg-[rgba(63,138,76,.08)] text-status-available' => $cekTersedia,
                    'bg-cream-200 text-ink-900' => ! $cekTersedia]) data-jumlah-hari-aula>
                @if ($cekTersedia)
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" class="mt-px flex-none" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                @endif
                <span>{{ $jumlahHari }} hari · {{ $teksTanggal }}@if ($cekTersedia) · tersedia @endif</span>
            </p>
        @endif
        <p class="m-0 mt-2 text-xs leading-snug text-ink-500" data-keterangan-hari-aula>Sewa per hari, paling lama {{ $maksHari }} hari.</p>
    </div>

    <div>
        <div class="grid grid-cols-2 gap-3">
            <label class="block min-w-0">
                <span class="wt-field-label mb-1.5 block whitespace-nowrap max-sm:tracking-[.06em]">Jam mulai acara <x-tanda-wajib /></span>
                <select wire:model.live="{{ $m['mulai'] }}" aria-required="true" class="wt-input tabular-nums {{ $tinggi }} {{ $galatJadwal($m['mulai']) }}" data-jam-mulai-aula>
                    @foreach ($pilihanJam as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                </select>
            </label>
            <label class="block min-w-0">
                <span class="wt-field-label mb-1.5 block whitespace-nowrap max-sm:tracking-[.06em]">Jam selesai acara <x-tanda-wajib /></span>
                <select wire:model.live="{{ $m['selesai'] }}" aria-required="true" class="wt-input tabular-nums {{ $tinggi }} {{ $galatJadwal($m['selesai']) }}" data-jam-selesai-aula>
                    @foreach ($pilihanJam as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                </select>
            </label>
        </div>
        @if ($jumlahHari > 1)
            <p class="m-0 mt-1.5 text-xs leading-snug text-ink-500" data-keterangan-jam-lintas>Jam mulai berlaku di hari pertama, jam selesai di hari terakhir.</p>
        @endif
        <p class="m-0 mt-1.5 text-xs leading-snug text-ink-500">{{ ($tamu ?? false) ? 'Untuk menyiapkan ruangan dan konsumsi.' : 'Jam acara hanya untuk persiapan ruangan dan konsumsi.' }}</p>
        @foreach (array_unique(array_merge(array_values($m), $galatLain ?? [])) as $f)
            @error($f)<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
        @endforeach
        @if ($bentrok)
            <p class="mb-0 mt-2 rounded-md bg-[rgba(212,81,74,.08)] px-3 py-2 text-xs text-status-dirty" role="alert" data-bentrok-aula>{{ $bentrok }}</p>
        @endif
    </div>
</div>
