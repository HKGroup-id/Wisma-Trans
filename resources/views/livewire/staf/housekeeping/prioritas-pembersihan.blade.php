@php
    use App\Services\SmartCleaning\NilaiKriteria;

    $d = fn ($n, $k = 8) => number_format((float) $n, $k, ',', '.');
    $mentah = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, ',', '.'), '0'), ',');
    $skor = fn ($item) => $item->scores->keyBy('criteria_id');
    $c1 = $kriteria->firstWhere('code', 'C1');
    $c2 = $kriteria->firstWhere('code', 'C2');
    $c3 = $kriteria->firstWhere('code', 'C3');
    $statusTugas = function ($t) {
        if (! $t) {
            return ['Belum terbagi', 'text-status-dirty'];
        }

        return match ($t->status) {
            'assigned' => [$t->namaStaf() ?: 'Belum terbagi', 'text-ink-900'],
            'in_progress' => ['Sedang · '.$t->namaStaf(), 'text-[#3F6D9E]'],
            default => ['Selesai', 'text-status-available'],
        };
    };
    // HP: nama depan staf saja
    $tugasSingkat = function ($t) use ($statusTugas) {
        [$teks, $warna] = $statusTugas($t);
        if ($t && in_array($t->status, ['assigned', 'in_progress'], true)) {
            $depan = $t->assignees->map(fn ($a) => $a->user?->name ? strtok($a->user->name, ' ') : null)->filter()->implode(', ');
            if ($depan !== '') {
                $teks = $t->status === 'in_progress' ? 'Sedang · '.$depan : $depan;
            }
        }

        return [$teks, $warna];
    };
    $durasiSingkat = fn (int $menit) => str_replace([' jam ', ' menit'], ['j ', 'm'], NilaiKriteria::durasi($menit));
    $statusC2 = fn ($nilai) => \App\Enums\RoomStatus::tryFrom((string) array_search((int) round((float) $nilai), NilaiKriteria::C2, true));
    $wKosong = \App\Enums\RoomStatus::VacantDirty->warna();
    $wTerisi = \App\Enums\RoomStatus::OccupiedDirty->warna();
@endphp

<div>
    {{-- Dihitung otomatis (jadwal 06.00 dan kamar baru kotor, PembagianOtomatis); Hitung ulang tetap ada untuk Manager --}}
    {{-- Laptop: kartu (teks kiri, tombol kanan). HP: satu baris ringkas lalu dua tombol berdampingan --}}
    <div class="mb-4 flex flex-col gap-2.5 md:flex-row md:items-center md:gap-4 md:rounded-2xl md:border md:border-cream-300 md:bg-cream-50 md:px-4 md:py-3">
        <p class="m-0 flex items-center gap-2 text-[12px] text-ink-500 max-sm:text-[12px] md:hidden" data-diperbarui-hp>
            <span class="h-2 w-2 flex-none rounded-full {{ $batch ? 'bg-status-available' : 'bg-cream-400' }}" aria-hidden="true"></span>
            <span class="min-w-0">
                @if ($batch)
                    Diperbarui {{ $batch->generated_at->format('H.i') }} · jadwal 06.00 · {{ $items->count() }} kamar
                @else
                    Belum ada perhitungan hari ini.
                @endif
            </span>
        </p>
        <span class="min-w-0 flex-1 text-[13px] text-ink-500 max-md:hidden" data-diperbarui>
            @if ($batch && $sumber)
                Jadwal harian 06.00 WITA · terakhir diperbarui pukul {{ $batch->generated_at->format('H.i') }} WITA ({{ $sumber }}) · {{ $ringkasan }}
            @elseif ($batch)
                Dihitung ulang {{ $batch->generated_at->translatedFormat('j M Y, H.i') }} WITA oleh {{ $batch->generatedBy?->name ?? 'sistem' }} · {{ $batch->note }}
            @else
                Belum ada perhitungan hari ini.
            @endif
        </span>
        @if ($bolehKelola)
            <div class="grid gap-2 {{ $batch ? 'grid-cols-2' : 'grid-cols-1' }} md:flex md:flex-none md:items-center">
                <button type="button" wire:click="hitung" wire:loading.attr="disabled" wire:target="hitung" class="inline-flex h-10 items-center justify-center rounded-[10px] border border-cream-300 bg-white px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-100 max-sm:text-[13px]" data-hitung-ulang>
                    <span wire:loading.remove wire:target="hitung">Hitung ulang</span><span wire:loading wire:target="hitung">Menghitung…</span>
                </button>
                @if ($batch)
                    <a href="{{ route('staf.housekeeping.pembagian') }}" class="inline-flex h-10 items-center justify-center whitespace-nowrap rounded-[10px] bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900 hover:text-cream-50 hover:no-underline max-sm:text-[13px]"><span class="md:hidden">Pembagian tugas ›</span><span class="max-md:hidden">Lanjut ke pembagian tugas ›</span></a>
                @endif
            </div>
        @endif
    </div>

    @if ($penjadwalMati)
        <p class="mb-4 rounded-xl border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] p-3 text-[13px] text-[#7A520C]" role="status" data-penjadwal-mati>
            Penjadwal tidak berjalan, jadwal 06.00 tidak akan jalan otomatis. Jalankan <code>php artisan schedule:work</code>.
        </p>
    @endif

    @error('batch')
        <p class="mb-4 rounded-md border border-[rgba(212,81,74,.3)] bg-[rgba(212,81,74,.06)] px-4 py-3 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>
    @enderror

    @if (count($kotorBaru))
        <div class="mb-4 flex flex-wrap items-center gap-3 rounded-md border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-4 py-3 text-[13px] text-[#7A520C]" role="status">
            <span class="flex-1">Ada {{ count($kotorBaru) }} kamar kotor sejak perhitungan terakhir ({{ implode(', ', $kotorBaru) }}).{{ $otomatis ? ' Diperbarui otomatis paling lama 5 menit.' : ($bolehKelola ? '' : ' Manager akan menghitung ulang.') }}</span>
        </div>
    @endif

    @unless ($bolehKelola)
        <p class="mb-4 mt-0 text-[12px] sm:text-[13px] text-ink-500" data-keterangan-hk>Urutan kamar yang perlu dibersihkan lebih dulu. Perhitungan diatur oleh Manager.</p>
    @endunless

    @if ($items->isEmpty())
        <div class="wt-card px-6 py-12 text-center text-sm text-ink-500">
            {{ $batch ? 'Tidak ada kamar pada perhitungan terakhir.' : 'Prioritas dihitung otomatis setiap hari pukul 06.00 WITA dan saat ada kamar perlu dibersihkan.' }}
        </div>
    @else
        {{-- Cara membaca tabel: bisa dilipat, pilihan diingat per peramban (localStorage) --}}
        <div class="wt-card mb-4 px-4 py-3 text-[12px] sm:text-[13px] text-ink-500" data-cara-membaca
             x-data="{ buka: (() => { try { const v = localStorage.getItem('wt.prioritas.caraMembaca'); if (v !== null) return v !== '0'; } catch {} return window.matchMedia('(min-width: 768px)').matches; })(),
                       ubah() { this.buka = !this.buka; try { localStorage.setItem('wt.prioritas.caraMembaca', this.buka ? '1' : '0'); } catch {} } }">
            <button type="button" @click="ubah()" class="flex w-full items-center justify-between gap-3 pointer-coarse:min-h-11 text-left font-semibold text-ink-900" :aria-expanded="buka ? 'true' : 'false'">
                <span>Cara membaca tabel</span>
                <span class="text-[12px] font-normal text-ink-500" x-text="buka ? 'Sembunyikan' : 'Tampilkan'">Sembunyikan</span>
            </button>
            @php $kode = fn ($c) => '<span class="mr-1.5 inline-flex h-[18px] min-w-[26px] items-center justify-center rounded-md bg-brown-800 px-1 align-[1px] font-display text-[10.5px] font-extrabold text-cream-50 max-md:hidden" aria-hidden="true">'.e($c).'</span>'; @endphp
            <ul class="mb-0 mt-2 list-disc space-y-1.5 pl-5 md:list-none md:pl-0" x-show="buka" x-cloak>
                <li>{!! $kode('C1') !!}<strong class="text-ink-900">C1 {{ $c1?->name }}</strong> (cost): makin kecil makin mendesak. Dihitung dalam menit sampai jam check-in, paling besar 1440 menit (24 jam). 1440 berarti tidak ada tamu yang membutuhkan kamar ini dalam 24 jam ke depan. Kamar yang sudah ditetapkan untuk tamu hari ini (misalnya kamar instansi yang ditetapkan saat persetujuan) dihitung sampai jam check-in tamu itu. Bila tamu hari ini kekurangan kamar Siap untuk suatu tipe, hanya sebanyak kekurangannya, mulai dari yang paling lama kotor, yang mendapat menit sampai check-in; sisanya 1440. Kamar terisi kotor selalu 1440 karena tamunya masih menginap.</li>
                <li>{!! $kode('C2') !!}<strong class="text-ink-900">C2 {{ $c2?->name }}</strong> (benefit): kosong kotor 3, terisi kotor 2; kosong kotor didahulukan karena bisa langsung dijual.</li>
                <li>{!! $kode('C3') !!}<strong class="text-ink-900">C3 {{ $c3?->name }}</strong> (benefit): makin lama kotor makin didahulukan.</li>
                <li><strong class="text-ink-900">Nilai V</strong> (0–1): makin besar makin didahulukan. V = {{ $kriteria->map(fn ($k) => number_format($bobot[$k->code] ?? 0, 3, ',', '.').' × nilai ternormalisasi '.$k->code)->implode(' + ') }}. Bobot dari sesi AHP aktif.</li>
                <li>Bila V sama: C1 lebih kecil dulu, lalu nomor kamar.</li>
            </ul>
        </div>

        {{-- HP (< md): daftar baris ringkas di satu kartu, urutan sama dengan tabel --}}
        <div class="md:hidden" data-daftar-prioritas-hp>
            <div class="mb-2 flex items-center gap-3 text-[11px] text-ink-500 max-sm:text-[11px]" data-legenda-prioritas>
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-[3px]" style="background: {{ $wKosong['utama'] }}" aria-hidden="true"></span>Kosong, kotor</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-[3px]" style="background: {{ $wTerisi['utama'] }}" aria-hidden="true"></span>Terisi, kotor</span>
                <span class="ml-auto">urut nilai V</span>
            </div>
            <ul class="wt-card m-0 list-none overflow-hidden rounded-2xl p-0">
                @foreach ($items as $item)
                    @php
                        $s = $skor($item);
                        $ket = $keterangan[$item->id] ?? null;
                        [$teksTugas, $warnaTugas] = $tugasSingkat($tugas[$item->room_id] ?? null);
                        $w = $item->room->status->warna();
                        $mendesak = (float) ($s[$c1?->id]?->raw_value ?? NilaiKriteria::C1_MAKS) < NilaiKriteria::C1_MAKS;
                    @endphp
                    <li wire:key="prioritas-hp-{{ $item->id }}" class="flex border-b border-cream-300/70 last:border-b-0">
                        <div class="flex w-[58px] flex-none flex-col items-center justify-center border-l-[3px] py-2" style="background: color-mix(in srgb, {{ $w['utama'] }} 14%, var(--color-cream-50)); border-left-color: {{ $w['utama'] }}">
                            <span class="font-display text-[16px] font-extrabold leading-none tabular-nums max-sm:text-[16px]" style="color: {{ $w['teks'] }}">{{ $item->room->room_number }}</span>
                            <span class="mt-1 text-[10.5px] font-bold leading-none text-ink-500 max-sm:text-[10.5px]">#{{ $item->priority_rank }}</span>
                        </div>
                        <div class="min-w-0 flex-1 px-3 py-2">
                            <div class="flex items-baseline gap-2">
                                <span class="min-w-0 flex-1 truncate text-[11.5px] text-ink-500 max-sm:text-[11.5px]" data-tipe-kasur>{{ $item->room->roomType?->name }}{{ $item->room->bed_type ? ' · '.$item->room->bedTypeLabel() : '' }}</span>
                                <span class="flex-none text-[13px] font-bold tabular-nums text-ink-900 max-sm:text-[13px]">{{ $d($item->preference_score, 4) }}</span>
                            </div>
                            <div class="truncate text-[12.5px] max-sm:text-[12.5px] {{ $mendesak ? 'font-bold text-clay-600' : 'text-ink-900' }}" data-ket-c1 @if ($ket['rinci'] ?? null) title="{{ $ket['rinci'] }}" @endif>{{ $ket['c1'] ?? '—' }}</div>
                            <span class="sr-only" data-ket-c2>{{ $ket['c2'] ?? '—' }}</span>
                            <div class="flex items-baseline gap-2 text-[11.5px] max-sm:text-[11.5px]">
                                <span class="flex-none text-ink-500">Kotor {{ $durasiSingkat((int) ($s[$c3?->id]?->raw_value ?? 0)) }}</span>
                                <span class="ml-auto min-w-0 truncate font-semibold {{ $warnaTugas }}">{{ $teksTugas }}</span>
                            </div>
                            @if ($ket['berubah'] ?? null)
                                <div class="mt-1 text-[11px] text-ink-500 max-sm:text-[11px]" data-keadaan-berubah>Keadaan berubah sejak dihitung (sekarang: {{ $ket['berubah'] }}).@if ($bolehKelola) Tekan Hitung ulang untuk memperbarui.@endif</div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>

        {{-- Laptop (md+): tabel lengkap --}}
        <div class="wt-card overflow-x-auto rounded-2xl max-md:hidden">
            <table class="w-full min-w-[860px] border-collapse">
                <thead>
                    <tr>
                        <th class="wt-th">No</th>
                        <th class="wt-th">Kamar</th>
                        <th class="wt-th min-w-[180px] whitespace-normal" title="{{ $c1?->name }}">C1 · {{ $c1?->name }}</th>
                        <th class="wt-th" title="{{ $c2?->name }}">C2 · Status</th>
                        <th class="wt-th" title="{{ $c3?->name }}">C3 · Lama kotor</th>
                        <th class="wt-th text-right">Nilai V</th>
                        <th class="wt-th">Tugas hari ini</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($items as $item)
                        @php
                            $s = $skor($item);
                            $ket = $keterangan[$item->id] ?? null;
                            [$teksTugas, $warnaTugas] = $statusTugas($tugas[$item->room_id] ?? null);
                            $st = $statusC2($s[$c2?->id]?->raw_value ?? 0);
                            $v = max(0, min(1, (float) $item->preference_score));
                        @endphp
                        <tr wire:key="prioritas-{{ $item->id }}" class="hover:bg-row-hover">
                            <td class="wt-td" data-label="Prioritas">
                                <span class="inline-flex h-6 min-w-[30px] items-center justify-center rounded-full px-2 text-[12px] font-bold tabular-nums {{ (int) $item->priority_rank === 1 ? 'bg-brown-800 text-cream-50' : 'bg-cream-200 text-ink-900' }}">#{{ $item->priority_rank }}</span>
                            </td>
                            <td class="wt-td whitespace-nowrap">
                                <div class="font-display text-[15px] font-extrabold tabular-nums">{{ $item->room->room_number }}</div>
                                <div class="text-[11px] text-ink-500" data-tipe-kasur>{{ $item->room->roomType?->name }}{{ $item->room->bed_type ? ' · '.$item->room->bedTypeLabel() : '' }}</div>
                            </td>
                            <td class="wt-td" data-label="{{ $c1?->name }}">
                                <div data-ket-c1>{{ $ket['c1'] ?? '—' }}</div>
                                @if ($ket['rinci'] ?? null)
                                    <div class="text-[11px] text-ink-500" data-ket-rinci>{{ $ket['rinci'] }}</div>
                                @endif
                                <div class="text-[11px] tabular-nums text-ink-500">{{ $mentah($s[$c1?->id]?->raw_value ?? 0) }} menit</div>
                                @if ($ket['berubah'] ?? null)
                                    <div class="mt-1 text-[11px] text-ink-500" data-keadaan-berubah>Keadaan berubah sejak dihitung (sekarang: {{ $ket['berubah'] }}).@if ($bolehKelola) Tekan Hitung ulang untuk memperbarui.@endif</div>
                                @endif
                            </td>
                            <td class="wt-td" data-label="{{ $c2?->name }}">
                                @if ($st)
                                    <span class="wt-lencana" style="background: {{ $st->warna()['badge'] }}; color: {{ $st->warna()['teks'] }}" data-ket-c2>{{ $ket['c2'] ?? '—' }}</span>
                                @else
                                    <div data-ket-c2>{{ $ket['c2'] ?? '—' }}</div>
                                @endif
                                <div class="mt-1 text-[11px] tabular-nums text-ink-500">nilai {{ $mentah($s[$c2?->id]?->raw_value ?? 0) }}</div>
                            </td>
                            <td class="wt-td whitespace-nowrap" data-label="{{ $c3?->name }}">{{ NilaiKriteria::durasi((int) ($s[$c3?->id]?->raw_value ?? 0)) }}</td>
                            <td class="wt-td text-right" data-label="Nilai V">
                                <div class="font-semibold tabular-nums">{{ $d($item->preference_score, 4) }}</div>
                                <div class="ml-auto mt-1 h-1 w-20 overflow-hidden rounded-full bg-cream-200" aria-hidden="true"><div class="h-full rounded-full bg-brown-800" style="width: {{ round($v * 100, 1) }}%"></div></div>
                            </td>
                            <td class="wt-td whitespace-nowrap text-[13px] font-semibold {{ $warnaTugas }}" data-label="Tugas hari ini">{{ $teksTugas }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <button type="button" wire:click="$toggle('lihatPerhitungan')" class="wt-btn-sm mt-4 !h-10 rounded-[10px] px-4">{{ $lihatPerhitungan ? 'Sembunyikan perhitungan' : 'Lihat perhitungan' }}</button>

        @if ($lihatPerhitungan)
            {{-- Tiga tabel untuk dicocokkan dengan hitungan manual --}}
            @foreach ([
                ['Matriks keputusan (nilai mentah)', 'raw_value', null],
                ['Matriks ternormalisasi', 'normalized_value', 8],
                ['Nilai terbobot dan preferensi V', 'weighted_value', 8],
            ] as [$judul, $kolom, $desimal])
                <div class="wt-card mt-4 overflow-x-auto p-4">
                    <h3 class="mb-3 mt-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">{{ $judul }}</h3>
                    <table class="w-full min-w-[640px] border-collapse text-[13px]">
                        <thead>
                            <tr>
                                <th class="wt-th">Kamar</th>
                                @foreach ($kriteria as $k)
                                    <th class="wt-th text-right">
                                        {{ $k->code }}<span class="block text-[11px] font-normal normal-case tracking-normal sm:text-[10px]">{{ $k->name }}@if ($kolom === 'normalized_value') ({{ $k->attribute_type }}: {{ $k->attribute_type === 'cost' ? 'min ÷ x' : 'x ÷ max' }})@endif</span>
                                    </th>
                                @endforeach
                                @if ($kolom === 'weighted_value')<th class="wt-th text-right">V</th><th class="wt-th text-right">Peringkat</th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                @php $s = $skor($item); @endphp
                                <tr wire:key="hitung-{{ $kolom }}-{{ $item->id }}">
                                    <td class="wt-td font-semibold tabular-nums">{{ $item->room->room_number }}</td>
                                    @foreach ($kriteria as $k)
                                        <td class="wt-td text-right tabular-nums">{{ $desimal ? $d($s[$k->id]?->{$kolom} ?? 0, $desimal) : $mentah($s[$k->id]?->{$kolom} ?? 0) }}</td>
                                    @endforeach
                                    @if ($kolom === 'weighted_value')
                                        <td class="wt-td text-right font-semibold tabular-nums">{{ $d($item->preference_score) }}</td>
                                        <td class="wt-td text-right tabular-nums">{{ $item->priority_rank }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
            <p class="mt-2 text-xs text-ink-500">Bobot: {{ $kriteria->map(fn ($k) => $k->code)->implode(', ') }} dari sesi AHP aktif (lihat Bobot Kriteria). V = Σ bobot × nilai ternormalisasi.</p>
        @endif
    @endif
</div>
