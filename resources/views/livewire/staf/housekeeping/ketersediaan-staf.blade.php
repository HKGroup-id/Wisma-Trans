@php
    use App\Services\SmartCleaning\PembagianTugasService;
    use App\Support\StatusKehadiran;
    use Illuminate\Support\Carbon;

    $angka = fn ($n) => PembagianTugasService::angka($n);
    $awalMinggu = Carbon::parse($hari[0]);
    $akhirMinggu = Carbon::parse($hari[6]);
    // "22–28 Des 2026", "29 Des 2026 – 4 Jan 2027"
    $teksMinggu = $awalMinggu->isSameMonth($akhirMinggu)
        ? $awalMinggu->format('j').'–'.$akhirMinggu->translatedFormat('j M Y')
        : $awalMinggu->translatedFormat($awalMinggu->isSameYear($akhirMinggu) ? 'j M' : 'j M Y').' – '.$akhirMinggu->translatedFormat('j M Y');
    // Warna sel per kelompok status (StatusKehadiran::nada); teks status tetap tertulis di sel
    $nada = [
        'hadir' => 'bg-[rgba(92,158,103,.16)] text-status-available',
        'berhalangan' => 'bg-[rgba(232,172,69,.18)] text-[#8A5E10]',
        'libur' => 'bg-[rgba(155,139,120,.20)] text-[#6E604F]',
    ];
    $infoBatas = 'Dihitung otomatis: HK murni '.$otomatis['murni'].' poin, multi-role '.$otomatis['multirole'].' poin. Kamar kosong kotor '.($poin['vacant_dirty'] ?? '').' poin, kamar terisi kotor '.($poin['occupied_dirty'] ?? '').' poin.';
    // Peringatan kapasitas rendah: hari dikelompokkan per kapasitas ("Sab 26 dan Min 27 hanya 20 poin")
    $kalimatRendah = $rendah->groupBy(fn ($k) => (string) $k, true)->map(function ($g, $k) use ($angka) {
        $nama = collect(array_keys($g->all()))->map(fn ($t) => Carbon::parse($t)->translatedFormat('D j'));
        $daftar = $nama->count() > 1 ? $nama->slice(0, -1)->implode(', ').' dan '.$nama->last() : $nama->first();

        return $daftar.' hanya '.$angka((float) $k).' poin';
    })->values();
@endphp

<div>
    <p class="mb-3 mt-0 text-xs text-ink-500" data-catatan-absensi>Data kehadiran mengacu pada catatan absensi staf wisma; sistem menampilkannya untuk perencanaan pembagian tugas.</p>

    {{-- Bagian atas: minggu, navigasi, Simpan --}}
    <div class="mb-3 flex flex-wrap items-center gap-3">
        <div class="min-w-0 flex-1">
            <h2 class="m-0 font-display text-[17px] font-extrabold">Jadwal ketersediaan</h2>
            <p class="m-0 mt-0.5 text-[13px] text-ink-500" data-keterangan-minggu>Minggu {{ $teksMinggu }} · klik sel untuk mengganti status. Kapasitas dihitung dari batas beban staf yang hadir.
                <span class="group relative inline-flex align-middle" data-info-batas x-data="{ buka: false }" @click.outside="buka = false" @keydown.escape="buka = false">
                    <button type="button" @click="buka = ! buka" :aria-expanded="buka" class="inline-flex h-4 w-4 items-center justify-center rounded-full border-0 bg-transparent p-0 text-ink-500 hover:text-ink-900 pointer-coarse:-m-3.5 pointer-coarse:h-11 pointer-coarse:w-11" aria-label="{{ $infoBatas }}">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
                    </button>
                    <span role="tooltip" class="pointer-events-none absolute left-1/2 top-full z-20 mt-1 hidden w-64 -translate-x-1/2 rounded-md bg-ink-900 px-3 py-2 text-left text-[12px] font-normal leading-snug text-cream-50 shadow-wt-md group-focus-within:block group-hover:block max-w-[calc(100vw-2rem)]" :class="buka && '!block'">{{ $infoBatas }}</span>
                </span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" wire:click="gantiMinggu(-1)" class="wt-btn-sm h-10" data-minggu-lalu>‹ Minggu lalu</button>
            <button type="button" wire:click="gantiMinggu(1)" class="wt-btn-sm h-10" data-minggu-depan>Minggu depan ›</button>
            <button type="button" wire:click="simpan" wire:loading.attr="disabled" wire:target="simpan" @disabled($jumlahUbah === 0)
                    class="h-10 rounded border-0 bg-clay-500 px-5 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-50" data-simpan-jadwal>
                {{ $jumlahUbah > 0 ? 'Simpan ('.$jumlahUbah.' perubahan)' : 'Simpan' }}
            </button>
        </div>
    </div>

    {{-- Legenda: warna dan teks status --}}
    <div class="mb-3 flex flex-wrap items-center gap-2 text-[12px]" data-legenda>
        <span class="wt-lencana {{ $nada['hadir'] }}">Hadir</span>
        <span class="wt-lencana {{ $nada['berhalangan'] }}">Izin / Sakit</span>
        <span class="wt-lencana {{ $nada['libur'] }}">Libur / Cuti</span>
    </div>

    @if ($sudahDibagi)
        <div class="mb-3 rounded-md border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-4 py-3 text-[13px] text-[#7A520C]" role="status" data-sudah-dibagi>
            Tugas hari ini sudah dibagi. Perubahan ketersediaan hari ini baru berlaku bila pembagian tugas diulang.
        </div>
    @endif
    @foreach ($peringatan as $p)
        <div wire:key="peringatan-{{ $loop->index }}" class="mb-3 flex flex-wrap items-center gap-3 rounded-md border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-4 py-3 text-[13px] text-[#7A520C]" role="status">
            <span class="flex-1">{{ $p }}</span>
            <a href="{{ route('staf.housekeeping.pembagian') }}" class="wt-btn-sm hover:no-underline">Ke Pembagian Tugas</a>
        </div>
    @endforeach
    @error('sel')<p class="mb-3 rounded-md border border-[rgba(212,81,74,.3)] bg-[rgba(212,81,74,.06)] px-4 py-3 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror

    {{-- Tabel staf × 7 hari; kolom nama tetap terlihat saat digeser di layar sempit --}}
    <div class="wt-card @container overflow-x-auto">
        <table class="w-full min-w-[920px] border-collapse">
            <thead>
                <tr>
                    <th class="wt-th sticky left-0 z-[2] min-w-[200px] bg-cream-150">Staf</th>
                    @foreach ($hari as $t)
                        @php $tgl = Carbon::parse($t); $kini = $t === $hariIni; @endphp
                        <th @class(['wt-th text-center', '!bg-brown-800 !text-cream-50' => $kini, 'opacity-70' => $lewat[$t]]) data-kepala-hari="{{ $t }}">
                            <span class="block">{{ $tgl->translatedFormat('D j M') }}</span>
                            @if ($kini)<span class="block text-[11px] tracking-[.1em] sm:text-[10px]" data-hari-ini>HARI INI</span>@endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($staf as $s)
                    @php
                        $b = $batasStaf[$s->id];
                        $teksBatas = ($rangkap[$s->id] ? 'Rangkap '.$rangkap[$s->id] : 'HK murni').' · '.$angka($b['batas']).' poin';
                    @endphp
                    <tr wire:key="staf-{{ $s->id }}-{{ $hari[0] }}" data-baris-staf="{{ $s->id }}">
                        <td class="wt-td sticky left-0 z-[1] bg-cream-50 align-middle">
                            <div class="font-semibold">{{ $s->name }}</div>
                            <div class="text-[12px] text-ink-500" data-batas-staf="{{ $s->id }}" data-jenis-batas="{{ $b['jenis'] }}">{{ $teksBatas }}</div>
                        </td>
                        @foreach ($hari as $t)
                            @php
                                $sel = $jadwal[$s->id][$t] ?? ['status' => 'hadir', 'catatan' => ''];
                                $berubah = ($awal[$s->id][$t] ?? null) != $sel;
                                $tgl = Carbon::parse($t);
                                $label = StatusKehadiran::label($sel['status']);
                                $hadirSel = StatusKehadiran::hadir($sel['status']);
                                // Pilihan "Terapkan juga sampai": hari sesudahnya dalam minggu yang sama
                                $sesudah = collect($hari)->filter(fn ($x) => $x > $t)->values();
                            @endphp
                            <td wire:key="sel-{{ $s->id }}-{{ $t }}" class="wt-td relative p-1.5 align-top" data-sel="{{ $s->id }}-{{ $t }}"
                                @unless ($lewat[$t])
                                    x-data="{
                                        buka: false,
                                        status: @js($sel['status']),
                                        catatan: @js($sel['catatan']),
                                        sampaiAktif: false,
                                        sampai: @js($sesudah->last() ?? $t),
                                        kapasitas: {{ $kapasitas[$t] }},
                                        batas: {{ $b['batas'] }},
                                        hadirAwal: {{ $hadirSel ? 'true' : 'false' }},
                                        angka(n) { return String(Math.round(n * 100) / 100).replace('.', ',') },
                                        get kapasitasBaru() { return this.kapasitas - (this.hadirAwal ? this.batas : 0) + (this.status === 'hadir' ? this.batas : 0) },
                                        posisi: '',
                                        bukaPop() {
                                            this.status = @js($sel['status']); this.catatan = @js($sel['catatan']); this.sampaiAktif = false;
                                            // Popover fixed di bawah sel supaya tidak terpotong kotak tabel yang bisa digeser
                                            const r = this.$el.getBoundingClientRect();
                                            const atas = r.bottom + 4 + 330 > window.innerHeight ? Math.max(8, r.top - 334) : r.bottom + 4;
                                            this.posisi = `top: ${atas}px; left: ${Math.max(8, Math.min(r.left, window.innerWidth - 296))}px`;
                                            this.buka = true;
                                        },
                                        terapkan() { this.buka = false; $wire.terapkan({{ $s->id }}, @js($t), this.status, this.catatan, this.sampaiAktif ? this.sampai : null) },
                                    }"
                                    @keydown.escape="buka = false" @scroll.window="buka = false" @resize.window="buka = false"
                                @endunless>
                                @if ($lewat[$t])
                                    <div class="flex min-h-12 flex-col justify-center rounded-md px-2 py-1.5 text-center text-[12px] opacity-70 {{ $nada[StatusKehadiran::nada($sel['status'])] }}"
                                         aria-label="{{ $s->name }}, {{ $tgl->translatedFormat('D j M') }}: {{ $label }}" title="{{ $sel['catatan'] }}">
                                        <span class="font-semibold">{{ $label }}</span>
                                        @if ($sel['catatan'] !== '')<span class="block truncate text-[11px]">{{ $sel['catatan'] }}</span>@endif
                                    </div>
                                @else
                                    <button type="button" @click="buka ? buka = false : bukaPop()" :aria-expanded="buka"
                                            aria-label="{{ $s->name }}, {{ $tgl->translatedFormat('D j M') }}: {{ $label }}{{ $sel['catatan'] !== '' ? ' ('.$sel['catatan'].')' : '' }}"
                                            title="{{ $sel['catatan'] }}"
                                            @class(['flex min-h-12 w-full flex-col justify-center rounded-md border-0 px-2 py-1.5 text-center text-[12px] hover:opacity-85', $nada[StatusKehadiran::nada($sel['status'])], 'ring-2 ring-clay-500' => $berubah])
                                            data-status="{{ $sel['status'] }}">
                                        <span class="font-semibold">{{ $label }}</span>
                                        @if ($sel['catatan'] !== '')<span class="block w-full truncate text-[11px]">{{ $sel['catatan'] }}</span>@endif
                                    </button>
                                    {{-- Popover: status, catatan, terapkan sampai tanggal, pratinjau kapasitas --}}
                                    <div x-show="buka" x-cloak @click.outside="buka = false" role="dialog" aria-label="{{ $s->name }} · {{ $tgl->translatedFormat('l, j M') }}" :style="posisi"
                                         class="fixed z-50 w-72 rounded-lg border border-cream-300 bg-cream-50 p-3 text-left shadow-wt-lg" data-popover-sel>
                                        <div class="text-[13px] font-semibold text-ink-900">{{ $s->name }} · {{ $tgl->translatedFormat('l, j M') }}</div>
                                        <div class="mt-2 grid grid-cols-2 gap-1.5">
                                            @foreach (StatusKehadiran::STATUS as $kode => $nama)
                                                <button type="button" @click="status = '{{ $kode }}'" :aria-pressed="status === '{{ $kode }}'"
                                                        class="flex h-9 items-center gap-1.5 rounded border border-cream-300 bg-transparent px-2.5 text-left text-[13px] text-ink-900 hover:bg-cream-200"
                                                        :class="status === '{{ $kode }}' && '!border-brown-800 !bg-cream-200 font-semibold'">
                                                    <span class="w-3.5 flex-none text-brown-800" x-text="status === '{{ $kode }}' ? '✓' : ''" aria-hidden="true"></span>{{ $nama }}
                                                </button>
                                            @endforeach
                                        </div>
                                        <label class="mt-2.5 block">
                                            <span class="wt-field-label mb-1 block">Catatan</span>
                                            <input type="text" x-model="catatan" maxlength="240" placeholder="Contoh: surat dokter menyusul" class="wt-input">
                                        </label>
                                        @if ($sesudah->isNotEmpty())
                                            <label class="mt-2.5 flex flex-wrap items-center gap-2 text-[13px]">
                                                <input type="checkbox" x-model="sampaiAktif" class="h-4 w-4 accent-brown-800">
                                                Terapkan juga sampai
                                                <select x-model="sampai" :disabled="!sampaiAktif" class="wt-input h-8 w-auto py-0 text-[13px]" aria-label="Tanggal akhir">
                                                    @foreach ($sesudah as $x)
                                                        <option value="{{ $x }}">{{ Carbon::parse($x)->translatedFormat('D j M') }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                        @endif
                                        <p class="m-0 mt-2.5 text-[12px] text-ink-500" data-pratinjau-kapasitas>
                                            Kapasitas {{ $tgl->translatedFormat('D j') }}: <span class="tabular-nums" x-text="angka(kapasitas)"></span> → <span class="font-semibold tabular-nums text-ink-900" x-text="angka(kapasitasBaru)"></span> poin
                                        </p>
                                        <div class="mt-3 flex justify-end gap-2">
                                            <button type="button" @click="buka = false" class="wt-btn-sm h-9">Batal</button>
                                            <button type="button" @click="terapkan()" class="h-9 rounded border-0 bg-brown-800 px-4 text-[13px] font-bold text-cream-50 hover:bg-brown-900">Terapkan</button>
                                        </div>
                                    </div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <x-staf.baris-kosong kolom="8" jarak="py-10">Belum ada akun Housekeeping yang aktif.</x-staf.baris-kosong>
                @endforelse
            </tbody>
            @if ($staf->isNotEmpty())
                <tfoot>
                    <tr>
                        <th scope="row" class="wt-td sticky left-0 z-[1] bg-cream-100 text-left text-[13px] font-semibold">Kapasitas harian</th>
                        @foreach ($hari as $t)
                            @php $kurang = $kapasitas[$t] < $penuh; @endphp
                            <td @class(['wt-td bg-cream-100 text-center text-[13px] font-semibold tabular-nums', 'text-status-dirty' => $kurang, 'text-ink-900' => ! $kurang]) data-kapasitas="{{ $t }}">
                                {{ $angka($kapasitas[$t]) }} poin
                            </td>
                        @endforeach
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>

    @if ($kalimatRendah->isNotEmpty())
        <div class="mt-3 rounded-md border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-4 py-3 text-[13px] text-[#7A520C]" role="status" data-kapasitas-rendah>
            {{ $kalimatRendah->implode('; ') }} dari kapasitas penuh {{ $angka($penuh) }} poin. Kamar kotor bisa tidak terbagi semua; atur ulang jadwal atau tugaskan kamar di Pembagian Tugas.
        </div>
    @endif
</div>
