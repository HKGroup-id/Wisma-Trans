<div>
    <p class="mb-4 mt-0 text-xs text-ink-500" data-catatan-absensi>Data kehadiran mengacu pada catatan absensi staf wisma; sistem menampilkannya untuk perencanaan pembagian tugas.</p>
    <div class="mb-4 flex flex-wrap items-end gap-3">
        <div class="block">
            <span class="wt-field-label mb-1.5 block">Tanggal</span>
            <x-staf.tanggal wire:model.live="tanggal" :nilai="$tanggal" :max="$maks" label="Tanggal" class="w-[210px]" />
        </div>
        {{-- Tombol cepat; tanggal bawaan hari ini (WITA) --}}
        <div class="flex gap-2" data-tanggal-cepat>
            <button type="button" wire:click="$set('tanggal', '{{ today()->toDateString() }}')"
                    @class(['wt-btn-sm h-10', 'bg-cream-200 font-semibold' => $hariIni]) @if ($hariIni) aria-pressed="true" @endif>Hari ini</button>
            <button type="button" wire:click="$set('tanggal', '{{ $besok }}')"
                    @class(['wt-btn-sm h-10', 'bg-cream-200 font-semibold' => $tanggal === $besok]) @if ($tanggal === $besok) aria-pressed="true" @endif>Besok</button>
        </div>
        @if ($lewat)
            <span class="wt-lencana wt-lencana-nonaktif mb-2.5" data-tanggal-lewat>Tanggal sudah lewat</span>
        @endif
    </div>
    @if ($sudahDibagi && ! $lewat)
        <div class="mb-3 rounded-md border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-4 py-3 text-[13px] text-[#7A520C]" role="status" data-sudah-dibagi>
            Tugas tanggal ini sudah dibagi. Perubahan baru berlaku bila pembagian tugas diulang.
        </div>
    @endif
    @foreach ($peringatan as $p)
        <div wire:key="peringatan-{{ $loop->index }}" class="mb-3 flex flex-wrap items-center gap-3 rounded-md border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-4 py-3 text-[13px] text-[#7A520C]" role="status">
            <span class="flex-1">{{ $p }}</span>
            @if ($hariIni)
                <a href="{{ route('staf.housekeeping.pembagian') }}" class="wt-btn-sm hover:no-underline">Ke Pembagian Tugas</a>
            @endif
        </div>
    @endforeach

    <form wire:submit="simpan" novalidate>
        <div class="wt-card overflow-x-auto">
            <table class="w-full min-w-[920px] border-collapse">
                <thead>
                    <tr>
                        <th class="wt-th">Staf</th>
                        <th class="wt-th">Hadir</th>
                        <th class="wt-th">Tugas rangkap</th>
                        {{-- Angka batas dari settings (halaman Pengaturan) dan poin dari config/housekeeping.php, tidak ditulis di sini --}}
                        @php $infoBatas = 'Dihitung otomatis: HK murni '.$otomatis['murni'].' poin, multi-role '.$otomatis['multirole'].' poin. Kamar kosong kotor '.($poin['vacant_dirty'] ?? '').' poin, kamar terisi kotor '.($poin['occupied_dirty'] ?? '').' poin.'; @endphp
                        <th class="wt-th">
                            <span class="inline-flex items-center gap-1">Batas beban
                                <span class="group relative inline-flex normal-case tracking-normal" data-info-batas>
                                    <button type="button" class="inline-flex h-4 w-4 items-center justify-center rounded-full border-0 bg-transparent p-0 text-ink-500 hover:text-ink-900 pointer-coarse:h-6 pointer-coarse:w-6" aria-label="{{ $infoBatas }}">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                                    </button>
                                    <span role="tooltip" class="pointer-events-none absolute left-1/2 top-full z-20 mt-1 hidden w-64 -translate-x-1/2 rounded-md bg-ink-900 px-3 py-2 text-left text-[12px] font-normal leading-snug text-cream-50 shadow-wt-md group-focus-within:block group-hover:block">{{ $infoBatas }}</span>
                                </span>
                            </span>
                        </th>
                        <th class="wt-th">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($staf as $s)
                        @php
                            $otomatisStaf = $batasStaf[$s->id];
                            $angkaOtomatis = \App\Services\SmartCleaning\PembagianTugasService::angka($otomatisStaf['batas']);
                            $hadirKini = (bool) ($baris[$s->id]['hadir'] ?? true);
                        @endphp
                        {{-- Semua sel rata atas dengan padding sama; isi tiap sel setinggi isian (h-10) supaya sejajar --}}
                        <tr wire:key="staf-{{ $s->id }}-{{ $tanggal }}" data-baris-staf="{{ $s->id }}"
                            x-data="{ get hadir() { return !! this.$wire.baris[{{ $s->id }}].hadir } }"
                            @class(['align-top', 'bg-[rgba(155,139,120,.10)]' => ! $hadirKini]) :class="! hadir && 'bg-[rgba(155,139,120,.10)]'">
                            <td class="wt-td align-top">
                                <span @class(['flex h-10 items-center font-semibold', 'text-ink-500' => ! $hadirKini]) :class="! hadir && 'text-ink-500'">{{ $s->name }}</span>
                            </td>
                            <td class="wt-td align-top">
                                <label class="flex h-10 cursor-pointer items-center gap-2 text-[13px]">
                                    <input type="checkbox" wire:model="baris.{{ $s->id }}.hadir" @disabled($lewat) class="h-4 w-4 accent-brown-800 disabled:cursor-not-allowed">
                                    Hadir
                                </label>
                            </td>
                            <td class="wt-td align-top">
                                {{-- Dari peran staf (user_roles), bukan isian --}}
                                <span class="flex h-10 items-center text-ink-900" data-rangkap="{{ $s->id }}">{{ $rangkap[$s->id] }}</span>
                            </td>
                            <td class="wt-td align-top">
                                {{-- Baca saja: batas otomatis BatasBebanStaf; "—" bila tidak hadir (ikut kotak Hadir sebelum disimpan) --}}
                                <div class="flex h-10 items-center gap-2 whitespace-nowrap" data-batas-staf="{{ $s->id }}">
                                    <span x-show="hadir" @style(['display: none' => ! $hadirKini]) class="flex items-center gap-2">
                                        <span class="text-[13px] font-semibold tabular-nums text-ink-900">{{ $angkaOtomatis }} poin</span>
                                        <span @class(['wt-lencana', 'wt-lencana-netral' => $otomatisStaf['jenis'] === 'murni', 'bg-[rgba(181,113,74,.16)] text-clay-600' => $otomatisStaf['jenis'] !== 'murni'])
                                              data-jenis-batas="{{ $otomatisStaf['jenis'] }}">{{ $otomatisStaf['jenis'] === 'murni' ? 'HK murni' : 'Multi-role' }}</span>
                                    </span>
                                    <span x-show="! hadir" @style(['display: none' => $hadirKini]) class="text-[13px] text-ink-500" aria-label="Batas beban {{ $s->name }}: tidak hadir">—</span>
                                </div>
                            </td>
                            <td class="wt-td align-top">
                                <input type="text" wire:model="baris.{{ $s->id }}.catatan" maxlength="255" placeholder="Contoh: izin sakit" aria-label="Catatan {{ $s->name }}" @disabled($lewat)
                                       @class(['wt-input min-w-[200px]', 'is-invalid' => $errors->has('baris.'.$s->id.'.catatan')])>
                                @error('baris.'.$s->id.'.catatan')
                                    <p class="m-0 mt-1.5 text-[11px] font-medium leading-snug text-status-dirty" data-galat data-error>{{ $message }}</p>
                                @enderror
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="wt-td py-10 text-center text-sm text-ink-500">Belum ada akun Housekeeping yang aktif.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{-- Tanggal lewat hanya dilihat: tombol Simpan disembunyikan --}}
        @unless ($lewat)
        <button type="submit" wire:loading.attr="disabled" wire:target="simpan" class="mt-4 h-10 rounded border-0 bg-clay-500 px-5 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-70">Simpan ketersediaan</button>
        @endunless
    </form>
</div>
