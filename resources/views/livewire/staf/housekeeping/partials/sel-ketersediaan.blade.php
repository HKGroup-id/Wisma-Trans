{{--
    Satu sel jadwal (staf $s, tanggal $t, batas $b) untuk tabel laptop ($gaya 'tabel') dan daftar HP ($gaya 'hp').
    Isinya sama: tombol status, popover (status, catatan, terapkan sampai, pratinjau kapasitas); hari lewat hanya dilihat.
--}}
@php
    use App\Support\StatusKehadiran;
    use Illuminate\Support\Carbon;

    $sel = $jadwal[$s->id][$t] ?? ['status' => 'hadir', 'catatan' => ''];
    $berubah = ($awal[$s->id][$t] ?? null) != $sel;
    $tgl = Carbon::parse($t);
    $label = StatusKehadiran::label($sel['status']);
    $hadirSel = StatusKehadiran::hadir($sel['status']);
    // Pilihan "Terapkan juga sampai": hari sesudahnya dalam minggu yang sama
    $sesudah = collect($hari)->filter(fn ($x) => $x > $t)->values();
    $warna = $nada[StatusKehadiran::nada($sel['status'])];
    $hp = $gaya === 'hp';
    $kotak = $hp
        ? 'flex h-9 min-w-[104px] flex-col items-center justify-center rounded-[10px] border-0 px-3 text-center text-[12.5px] leading-tight max-sm:text-[12.5px]'
        : 'flex h-10 w-full flex-col items-center justify-center rounded-[10px] border-0 px-1.5 text-center text-[12px] leading-tight';
@endphp
<div class="relative {{ $hp ? 'flex flex-col items-end' : '' }}"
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
        <div class="{{ $kotak }} {{ $warna }}"
             aria-label="{{ $s->name }}, {{ $tgl->translatedFormat('D j M') }}: {{ $label }}" title="{{ $sel['catatan'] }}">
            <span class="font-semibold">{{ $label }}</span>
            @if (! $hp && $sel['catatan'] !== '')<span class="block w-full truncate text-[11px]">{{ $sel['catatan'] }}</span>@endif
        </div>
    @else
        <button type="button" @click="buka ? buka = false : bukaPop()" :aria-expanded="buka"
                aria-label="{{ $s->name }}, {{ $tgl->translatedFormat('D j M') }}: {{ $label }}{{ $sel['catatan'] !== '' ? ' ('.$sel['catatan'].')' : '' }}"
                title="{{ $sel['catatan'] }}"
                @class([$kotak, $warna, 'hover:opacity-85', 'ring-2 ring-clay-500' => $berubah])
                data-status="{{ $sel['status'] }}">
            <span class="font-semibold">{{ $label }}</span>
            @if (! $hp && $sel['catatan'] !== '')<span class="block w-full truncate text-[11px]">{{ $sel['catatan'] }}</span>@endif
        </button>
        {{-- Popover: status, catatan, terapkan sampai tanggal, pratinjau kapasitas --}}
        <div x-show="buka" x-cloak @click.outside="buka = false" role="dialog" aria-label="{{ $s->name }} · {{ $tgl->translatedFormat('l, j M') }}" :style="posisi"
             class="fixed z-50 w-72 rounded-xl border border-cream-300 bg-cream-50 p-3 text-left shadow-wt-lg" data-popover-sel>
            <div class="text-[13px] font-semibold text-ink-900">{{ $s->name }} · {{ $tgl->translatedFormat('l, j M') }}</div>
            <div class="mt-2 grid grid-cols-2 gap-1.5">
                @foreach (StatusKehadiran::STATUS as $kode => $nama)
                    <button type="button" @click="status = '{{ $kode }}'" :aria-pressed="status === '{{ $kode }}'"
                            class="flex h-9 items-center gap-1.5 rounded-lg border border-cream-300 bg-transparent px-2.5 text-left text-[13px] text-ink-900 hover:bg-cream-200"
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
                <button type="button" @click="terapkan()" class="h-9 rounded-lg border-0 bg-brown-800 px-4 text-[13px] font-bold text-cream-50 hover:bg-brown-900">Terapkan</button>
            </div>
        </div>
    @endif
    @if ($hp && $sel['catatan'] !== '')
        <span class="mt-0.5 block max-w-[140px] truncate text-right text-[11px] text-ink-500 max-sm:text-[11px]">{{ $sel['catatan'] }}</span>
    @endif
</div>
