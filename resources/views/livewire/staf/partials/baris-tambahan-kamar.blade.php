{{-- Satu baris tambahan kamar terpilih (x-staf.pilih-kamar): Extra bed, Sarapan tambahan, [Potongan], tombol ×.
     $gabung = panel gabungan "Kamar dipilih" (formulir instansi): wadah sempit = kartu bertumpuk, wadah lebar = satu baris;
     judul dengan lencana kode tipe kamar. Tanpa $gabung tampilannya sama seperti sebelumnya (Reservasi Langsung). --}}
@php
    use App\Models\Room;
    use App\Services\Reservasi\TambahanKamar;

    $gabung ??= false;
    $p = $pilihan[$k->id] ?? ['extra' => 0, 'sarapan' => 0];
    $hS = $sarapanKamar[$k->id] ?? null;
    $mS = (int) ($hS['maks'] ?? $maksSarapan[$k->id] ?? 0);
    // Satu sumber angka (TambahanKamar::hitungSarapan): kurang berapa, atau sudah termasuk semua
    $ketSarapan = $hS ? TambahanKamar::keteranganSarapanStaf($hS, (int) $p['sarapan'], $maksExtra, $isiTamu) : null;
    $stepper = $adaLayanan ? [
        'extra' => ['Extra bed', $layanan['extra'], $p['extra'], $maksExtra,
            $maksExtra > 0 ? ($extraToggle ? null : 'Maks '.$maksExtra.' per kamar') : 'Extra bed habis untuk tanggal ini', '/malam'],
        'sarapan' => ['Sarapan tambahan', $layanan['sarapan'], $p['sarapan'], $mS, null, '/orang'],
    ] : [];
    $h = $harga[(string) $k->id] ?? $harga[$k->id] ?? null;
    $hk = $hitung?->get((string) $k->id) ?? $hitung?->get($k->id) ?? ['kotor' => 0, 'potong' => 0, 'bersih' => 0];
    $kodeTipe = $gabung ? $tipe->firstWhere('id', $k->room_type_id)?->code : null;
    // Panel gabungan: tiap isian dipisah garis tipis di kartu sempit, tanpa garis di baris lebar
    $kelasIsi = $gabung ? 'mt-2.5 border-t border-[rgba(156,93,59,.16)] pt-2.5 @min-[760px]:mt-0 @min-[760px]:border-t-0 @min-[760px]:pt-0' : '';
@endphp
<div wire:key="tambah-{{ $k->id }}" data-baris-tambahan="{{ $k->id }}"
     @class([
         'relative grid',
         // Panel gabungan: kartu bertumpuk (wadah sempit), satu baris rapat (wadah lebar)
         'rounded-2xl bg-cream-100 p-3 @min-[760px]:grid-cols-[150px_1fr_1fr_1.2fr_28px] @min-[760px]:items-center @min-[760px]:gap-4 @min-[760px]:rounded-none @min-[760px]:border-t @min-[760px]:border-[rgba(156,93,59,.18)] @min-[760px]:bg-transparent @min-[760px]:px-0 @min-[760px]:py-3 @min-[760px]:first:border-t-0' => $gabung,
         'gap-3 border-t border-[rgba(156,93,59,.18)] py-3 pr-12 first:border-t-0' => ! $gabung,
         // Wadah lebar: satu baris rapat (nama, extra bed, sarapan, [potongan], ×); sempit: ditumpuk, × di kanan atas
         '@min-[540px]:grid-cols-[170px_1fr_1fr_28px] @min-[540px]:items-center @min-[540px]:gap-4 @min-[540px]:pr-0' => ! $gabung && ! $potongan,
         '@min-[760px]:grid-cols-[150px_1fr_1fr_1.2fr_28px] @min-[760px]:items-center @min-[760px]:gap-4 @min-[760px]:pr-0' => ! $gabung && $potongan])>
    <div @class(['min-w-0', 'pr-11 @min-[760px]:pr-0' => $gabung])>
        @if ($gabung)
            <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                <span class="text-[14px] font-bold text-ink-900">Kamar {{ $k->room_number }}</span>
                @if (filled($kodeTipe))
                    <span class="rounded-md bg-[#E2CDB4] px-1.5 py-px text-[10.5px] font-extrabold uppercase leading-tight tracking-[.04em] text-[#6E4A2E]" data-kode-tipe-kamar>{{ $kodeTipe }}</span>
                @endif
            </div>
            <div class="text-[12px] text-ink-500">{{ Room::labelKasur($k->bed_type) }}</div>
        @else
            <div class="text-[14px] font-bold text-ink-900">Kamar {{ $k->room_number }}</div>
            <div class="text-xs text-ink-500">{{ Room::labelKasur($k->bed_type) }}</div>
        @endif
    </div>
    @foreach ($stepper as $jenis => [$label, $lay, $nilai, $maks, $ket, $satuan])
        @if (! $lay && $jenis === 'sarapan')
            <div @class(['hidden', '@min-[760px]:block' => $gabung, '@min-[540px]:block' => ! $gabung])></div>
            @continue
        @endif
        @php
            $toggle = $jenis === 'extra' && $extraToggle;
            $habis = $jenis === 'extra' && $maksExtra === 0;
        @endphp
        <div class="min-w-0 {{ $kelasIsi }}" role="group" aria-label="{{ $label }} Kamar {{ $k->room_number }}" @if ($toggle) data-toggle-extra @else data-stepper-{{ $jenis }} @endif
             @if ($jenis === 'sarapan') data-maks-sarapan="{{ $mS }}" @endif>
            {{-- Label satu baris; harga dan keterangan di bawah kontrol supaya kontrol semua kolom sejajar --}}
            <div class="wt-micro-label mb-1 whitespace-nowrap">{{ $label }}</div>
            @if ($toggle)
                {{-- Nyala/mati: klik menyalakan (1) atau melepas (0) extra bed kamar ini --}}
                <button type="button" wire:click="aturTambahan({{ $k->id }}, 'extra', {{ $nilai > 0 ? 0 : 1 }})" aria-pressed="{{ $nilai > 0 ? 'true' : 'false' }}"
                        @disabled($nilai <= 0 && (! $lay || $habis)) data-nilai-extra="{{ $nilai }}"
                        @class(['relative inline-flex h-[38px] items-center gap-2 whitespace-nowrap rounded-lg border px-3 text-[13px] font-semibold transition-colors before:absolute before:inset-x-0 before:-inset-y-1 disabled:cursor-not-allowed disabled:opacity-40',
                            'border-[#4A3324] bg-[#4A3324] text-white hover:bg-[#3D2A1D]' => $nilai > 0,
                            'border-[#E1D3BF] bg-white text-brown-800 hover:border-clay-400' => $nilai <= 0])>
                    @if ($nilai > 0)
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>
                        Extra bed
                    @else
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                        Tambah extra bed
                    @endif
                    <span class="sr-only">Kamar {{ $k->room_number }}</span>
                </button>
            @else
                {{-- Sarapan tambahan dengan batas 0 (semua tamu sudah termasuk sarapan): stepper nonaktif --}}
                <div @class(['inline-flex h-[38px] items-center rounded-lg border border-[#E1D3BF] bg-white', 'opacity-50' => $jenis === 'sarapan' && $maks === 0])
                     @if ($jenis === 'sarapan' && $maks === 0) aria-disabled="true" data-sarapan-nonaktif @endif>
                    <button type="button" wire:click="aturTambahan({{ $k->id }}, '{{ $jenis }}', {{ $nilai - 1 }})" @disabled($nilai <= 0)
                            class="{{ $tombolStepper }}" aria-label="Kurangi {{ Str::lower($label) }} Kamar {{ $k->room_number }}">−</button>
                    <span class="w-8 text-center font-display text-[15px] font-bold tabular-nums" aria-live="polite" data-nilai-{{ $jenis }}>{{ $nilai }}</span>
                    <button type="button" wire:click="aturTambahan({{ $k->id }}, '{{ $jenis }}', {{ $nilai + 1 }})" @disabled(! $lay || $nilai >= $maks)
                            class="{{ $tombolStepper }}" aria-label="Tambah {{ Str::lower($label) }} Kamar {{ $k->room_number }}">+</button>
                </div>
            @endif
            <div class="mt-1 text-[11px] leading-snug text-ink-500">{{ $lay ? $rp($lay->price).$satuan : 'Tidak tersedia' }}@if ($ket && ! $habis) · {{ $ket }}@endif</div>
            @if ($habis)
                <div class="text-[11px] font-semibold leading-snug text-status-dirty">{{ $ket }}</div>
            @endif
            @if ($jenis === 'sarapan' && $lay && $ketSarapan)
                <div class="text-[11px] leading-snug text-ink-900" data-keterangan-sarapan-staf>{{ $ketSarapan }}</div>
            @endif
        </div>
    @endforeach
    @if ($potongan && $h)
        {{-- Potongan per kamar (instansi): jenis lalu besarnya; mengubahnya menandai kamar "diatur sendiri" --}}
        @php $jenis = $h['jenis'] ?? ''; @endphp
        <div class="min-w-0 {{ $kelasIsi }}" data-potongan-kamar="{{ $k->room_number }}">
            <div class="wt-micro-label mb-1 whitespace-nowrap">Potongan @if ($h['sendiri'] ?? false)<span class="font-sans font-semibold normal-case tracking-normal text-brown-800" data-diatur-sendiri>· diatur sendiri</span>@endif</div>
            <div class="flex h-[38px] max-w-full items-center overflow-hidden rounded-lg border border-[#E1D3BF] bg-white">
                <label class="sr-only" for="jenis-potongan-{{ $k->id }}">Jenis potongan Kamar {{ $k->room_number }}</label>
                <select id="jenis-potongan-{{ $k->id }}" wire:change="jenisPotongan('{{ $k->id }}', $event.target.value)"
                        class="h-full flex-none border-0 border-r border-[#E1D3BF] bg-transparent pl-2.5 pr-7 text-[13px] font-semibold text-brown-800 focus:outline-none">
                    @foreach ($labelPotongan as $v => $l)
                        <option value="{{ $v }}" @selected($jenis === $v)>{{ $l }}</option>
                    @endforeach
                </select>
                @if (in_array($jenis, ['percent', 'amount'], true))
                    <input type="number" min="0" @if ($jenis === 'percent') max="100" step="0.5" @else step="1000" @endif wire:model.live.debounce.400ms="harga.{{ $k->id }}.nilai"
                           placeholder="{{ $jenis === 'percent' ? '10' : '50000' }}" aria-label="Besar potongan Kamar {{ $k->room_number }}"
                           class="h-full w-full min-w-0 border-0 bg-transparent px-2.5 text-[13px] tabular-nums focus:outline-none">
                @else
                    <span class="px-2.5 text-[12px] text-ink-500">{{ $jenis === 'free' ? 'Tidak ditagihkan' : '—' }}</span>
                @endif
            </div>
            <div class="mt-1 text-[11px] text-ink-500">
                <span @class(['text-status-available' => $hk['potong'] > 0])>{{ $ringkasPotongan($h) }}</span> ·
                @if ($hk['potong'] > 0)<span class="line-through">{{ $rp($hk['kotor']) }}</span>@endif
                <span class="font-semibold text-ink-900">{{ $jenis === 'free' ? 'Gratis' : $rp($hk['bersih']) }}</span>
            </div>
            @error('harga.'.$k->id.'.nilai')<div class="mt-1 text-[11px] font-medium text-status-dirty" role="alert" data-error>{{ $message }}</div>@enderror
        </div>
    @endif
    @if ($sarapanDipotong[$k->id] ?? false)
        {{-- Bukan toast global: catatan di baris kamar ini sampai pilihannya berubah lagi --}}
        <p @class(['col-span-full m-0 text-[11px] font-semibold leading-snug text-[#7A520C]', 'mt-2 @min-[760px]:mt-0' => $gabung]) role="status" data-sarapan-dikurangi>{{ TambahanKamar::TEKS_SARAPAN_DIKURANGI }}</p>
    @endif
    {{-- Tampil 28px di baris lebar dengan area sentuh 44px (::before); di baris tumpuk 44px di kanan atas --}}
    <button type="button" wire:click="{{ $aksiBatal }}({{ $k->id }})" aria-label="Batalkan pilihan Kamar {{ $k->room_number }}"
            @class(['absolute flex h-11 w-11 items-center justify-center rounded-full border-0 bg-transparent p-0 text-clay-600 hover:bg-[rgba(156,93,59,.12)]',
                'right-0 top-2' => ! $gabung,
                'right-1 top-1' => $gabung,
                "@min-[540px]:relative @min-[540px]:right-auto @min-[540px]:top-auto @min-[540px]:h-7 @min-[540px]:w-7 @min-[540px]:before:absolute @min-[540px]:before:-inset-2 @min-[540px]:before:content-['']" => ! $gabung && ! $potongan,
                "@min-[760px]:relative @min-[760px]:right-auto @min-[760px]:top-auto @min-[760px]:h-7 @min-[760px]:w-7 @min-[760px]:before:absolute @min-[760px]:before:-inset-2 @min-[760px]:before:content-['']" => $gabung || $potongan]) data-batal-kamar>
        <x-staf.ikon nama="tutup" ukuran="16" />
    </button>
</div>
