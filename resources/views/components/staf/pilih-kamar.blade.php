@props([
    'tipe',                    // Collection RoomType (urut tampil), dikunci id
    'perTipe',                 // Collection id tipe => kamar (objek: id, room_number, bed_type, status, terpakai?) yang ditampilkan
    'sisa' => [],              // id tipe => kamar yang masih bisa dijual pada tanggal itu
    'terpilih',                // Collection kamar terpilih, urut dipilih
    'pilihan' => [],           // id kamar => ['extra' => n, 'sarapan' => n]
    'layanan' => ['extra' => null, 'sarapan' => null], // TambahanKamar::layanan()
    'maksExtra' => 0,
    'maksSarapan' => [],       // id kamar => batas sarapan tambahan
    'aksiBatal' => 'hapusKamar', // method Livewire untuk melepas satu kamar (tombol ×)
    'potongan' => false,       // formulir instansi: kolom potongan per kamar di baris panel
    'harga' => [],             // id kamar => ['harga', 'jenis', 'nilai', 'sendiri'] (PengajuanInstansi)
    'hitung' => null,          // id kamar => ['kotor', 'potong', 'bersih']
    'malam' => 0,
    'sembunyikanKosong' => false, // lewati tipe tanpa kamar yang ditampilkan (saat disaring jenis kasur)
    'legenda' => true,         // legenda status di kanan atas (Reservasi Langsung menampilkannya di kepala langkah)
])
{{--
    Pilih kamar bersama Reservasi Langsung dan formulir instansi (Setujui / Reservasi instansi langsung): legenda status,
    judul tiap tipe dengan lencana "n tersedia", grid kartu kamar (garis kiri dan label berwarna RoomStatus::gaya(); terpilih
    cokelat tua dengan centang dan segitiga penunjuk), lalu panel tambahan per kamar terpilih tipe itu: Extra bed, Sarapan
    tambahan (aturan TambahanKamar), potongan per kamar (instansi), dan tombol ×. Lebar kolom mengikuti lebar wadah
    (container query), jadi seragam di halaman sempit (kolom kiri Reservasi Langsung) maupun lebar (formulir instansi).
--}}
@php
    use App\Enums\RoomStatus;
    use App\Models\Room;
    use App\Models\RoomType;
    use App\Services\Reservasi\TambahanKamar;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    // Status kamar yang bisa muncul di kamar bebas: [teks legenda, label kartu]. Maintenance tidak dijual.
    $statusUbin = [
        'available' => ['Siap', 'Siap'],
        'occupied_clean' => ['Tamu check-out hari ini', 'Check-out hari ini'],
        'occupied_dirty' => ['Tamu check-out hari ini, kamar kotor', 'Check-out, kotor'],
        'vacant_dirty' => ['Kotor', 'Kotor'],
        'cleaning' => ['Sedang dibersihkan', 'Dibersihkan'],
    ];
    $adaStatus = $perTipe->flatten()->pluck('status')->unique();
    $daftarLegenda = collect($statusUbin)->filter(fn ($v, $s) => $s !== 'occupied_dirty' || $adaStatus->contains($s));
    $adaLayanan = $layanan['extra'] || $layanan['sarapan'];
    // Extra bed per kamar di Pengaturan bernilai 1 (atau 0): pilihan nyala/mati; lebih dari 1: stepper. Nilai tetap jumlah (0/1).
    $extraToggle = TambahanKamar::maksExtraBed() <= 1;
    $labelPotongan = ['' => 'Tanpa', 'percent' => '%', 'amount' => 'Rp', 'free' => 'Gratis'];
    $ringkasPotongan = fn (array $h) => match ($h['jenis'] ?? '') {
        'percent' => (float) ($h['nilai'] ?: 0) > 0 ? '−'.rtrim(rtrim(number_format((float) $h['nilai'], 1, ',', '.'), '0'), ',').'%' : 'Persen belum diisi',
        'amount' => (float) ($h['nilai'] ?: 0) > 0 ? '−'.$rp($h['nilai']).'/malam' : 'Nominal belum diisi',
        'free' => 'Gratis',
        default => 'Tanpa potongan',
    };
    $tombolStepper = "relative flex h-full w-9 items-center justify-center border-0 bg-transparent p-0 text-lg font-bold text-brown-800 before:absolute before:-inset-x-1 before:-inset-y-1 before:content-[''] disabled:cursor-not-allowed disabled:opacity-30";
@endphp
<div {{ $attributes->merge(['class' => '@container']) }} data-pilih-kamar-bersama>
    @if ($legenda)
        <ul class="m-0 mb-3 flex list-none flex-wrap justify-end gap-x-4 gap-y-1.5 p-0 text-[12px] text-ink-500" aria-label="Keterangan warna status kamar" data-legenda>
            @foreach ($daftarLegenda as $s => [$teks])
                <li class="inline-flex items-center gap-1.5" style="{{ RoomStatus::from($s)->gaya() }}"><span class="wt-st-titik h-2.5 w-2.5 rounded-full" aria-hidden="true"></span>{{ $teks }}</li>
            @endforeach
        </ul>
    @endif

    <div class="divide-y divide-cream-300">
        @foreach ($tipe as $t)
            @php
                $kamarTipe = $perTipe->get($t->id, collect());
                $n = (int) ($sisa[$t->id] ?? 0);
                $terpilihTipe = $terpilih->where('room_type_id', $t->id)->values();
            @endphp
            @continue($sembunyikanKosong && $kamarTipe->isEmpty())
            <div wire:key="tipe-{{ $t->id }}" class="py-4 first:pt-0 last:pb-0" data-tipe-kamar data-kode-tipe="{{ $t->code }}">
                <div class="mb-3 flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="text-[15px] font-bold text-ink-900">{{ $t->name }}</div>
                        <div class="mt-0.5 text-[13px] text-ink-500">{{ $rp($t->base_price) }}/malam · hingga {{ RoomType::teksBatas($t->kapasitasTerbesar()) }}</div>
                    </div>
                    <span @class(['wt-lencana flex-none', 'wt-lencana-aktif' => $n > 0, 'wt-lencana-nonaktif' => $n === 0]) data-tersedia>{{ $n }} tersedia</span>
                </div>
                @if ($kamarTipe->isEmpty())
                    <p class="m-0 text-[12px] text-ink-500">Tidak ada kamar kosong.</p>
                @else
                    <div class="grid grid-cols-2 gap-x-2.5 gap-y-4 @min-[460px]:grid-cols-4 @min-[600px]:grid-cols-6">
                        @foreach ($kamarTipe as $k)
                            @php
                                $terpakai = (bool) ($k->terpakai ?? false);
                                $st = RoomStatus::tryFrom((string) $k->status) ?? RoomStatus::Available;
                                $labelSt = $terpakai ? 'Sudah terpakai' : ($statusUbin[$st->value][1] ?? $st->label());
                            @endphp
                            {{-- Garis kiri 4px dan label kecil berwarna status (sama dengan Papan Status Kamar); terpilih: latar cokelat tua --}}
                            <label wire:key="kmr-{{ $k->id }}" style="{{ ($terpakai ? RoomStatus::VacantDirty : $st)->gaya() }}" data-kasur="{{ $k->bed_type }}" data-ubin-kamar data-kamar-bebas="{{ $k->room_number }}"
                                   title="{{ $terpakai ? 'Kamar ini sudah terpakai reservasi lain' : '' }}"
                                   @class(['group relative flex min-h-[98px] min-w-0 cursor-pointer flex-col justify-center rounded-md border border-l-4 border-l-[color:var(--st)] px-3 py-2.5 transition-colors hover:border-y-brown-800 hover:border-r-brown-800 has-[:checked]:border-y-brown-900 has-[:checked]:border-r-brown-900 has-[:checked]:bg-brown-900 has-[:checked]:text-cream-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-clay-500 has-[:focus-visible]:ring-offset-1',
                                       "after:pointer-events-none after:absolute after:left-1/2 after:top-[calc(100%+8px)] after:hidden after:h-0 after:w-0 after:-translate-x-1/2 after:border-x-8 after:border-b-8 after:border-t-0 after:border-x-transparent after:border-b-[#F3E8DA] after:content-[''] has-[:checked]:after:block",
                                       'border-cream-300 bg-cream-50' => ! $terpakai, 'border-[rgba(212,81,74,.4)] bg-[rgba(212,81,74,.06)]' => $terpakai])>
                                <input type="checkbox" wire:model.live="kamar" value="{{ $k->id }}" class="sr-only">
                                <span class="pr-5 font-display text-xl font-extrabold leading-none tabular-nums">{{ $k->room_number }}</span>
                                <span class="mt-1 text-xs leading-tight text-ink-500 group-has-[:checked]:text-sand-300">{{ Room::labelKasur($k->bed_type) }}</span>
                                <span class="wt-st-teks mt-1 text-[11px] font-semibold leading-tight group-has-[:checked]:text-cream-50" data-status-ubin>{{ $labelSt }}</span>
                                <span class="absolute right-1.5 top-1.5 hidden h-5 w-5 items-center justify-center rounded-full bg-clay-500 text-cream-50 group-has-[:checked]:flex" aria-hidden="true">
                                    <x-staf.ikon nama="centang" ukuran="12" />
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif

                {{-- Panel tambahan per kamar terpilih tipe ini (urut dipilih). Tanpa jumlah tamu, batas sarapan tambahan dihitung
                     seolah kamar terisi penuh sesuai kapasitas kasurnya (TambahanKamar, sama dengan pemesanan online). --}}
                @if ($terpilihTipe->isNotEmpty() && ($adaLayanan || $potongan))
                    <div class="@container mt-4 rounded-2xl bg-[#F3E8DA] px-4 py-1.5" data-panel-tambahan>
                        @foreach ($terpilihTipe as $k)
                            @php
                                $p = $pilihan[$k->id] ?? ['extra' => 0, 'sarapan' => 0];
                                $mS = (int) ($maksSarapan[$k->id] ?? 0);
                                $stepper = $adaLayanan ? [
                                    'extra' => ['Extra bed', $layanan['extra'], $p['extra'], $maksExtra,
                                        $maksExtra > 0 ? ($extraToggle ? null : 'Maks '.$maksExtra.' per kamar') : 'Extra bed habis untuk tanggal ini', '/malam'],
                                    'sarapan' => ['Sarapan tambahan', $layanan['sarapan'], $p['sarapan'], $mS, 'Termasuk '.$t->sarapan().' orang', '/orang'],
                                ] : [];
                                $h = $harga[(string) $k->id] ?? $harga[$k->id] ?? null;
                                $hk = $hitung?->get((string) $k->id) ?? $hitung?->get($k->id) ?? ['kotor' => 0, 'potong' => 0, 'bersih' => 0];
                            @endphp
                            <div wire:key="tambah-{{ $k->id }}" data-baris-tambahan="{{ $k->id }}"
                                 @class(['relative grid gap-3 border-t border-[rgba(156,93,59,.18)] py-3 pr-12 first:border-t-0',
                                     // Wadah lebar: satu baris rapat (nama, extra bed, sarapan, [potongan], ×); sempit: ditumpuk, × di kanan atas
                                     '@min-[540px]:grid-cols-[170px_1fr_1fr_28px] @min-[540px]:items-center @min-[540px]:gap-4 @min-[540px]:pr-0' => ! $potongan,
                                     '@min-[760px]:grid-cols-[150px_1fr_1fr_1.2fr_28px] @min-[760px]:items-center @min-[760px]:gap-4 @min-[760px]:pr-0' => $potongan])>
                                <div class="min-w-0">
                                    <div class="text-[14px] font-bold text-ink-900">Kamar {{ $k->room_number }}</div>
                                    <div class="text-xs text-ink-500">{{ Room::labelKasur($k->bed_type) }}</div>
                                </div>
                                @foreach ($stepper as $jenis => [$label, $lay, $nilai, $maks, $ket, $satuan])
                                    @if (! $lay && $jenis === 'sarapan')
                                        <div class="hidden @min-[540px]:block"></div>
                                        @continue
                                    @endif
                                    @php
                                        $toggle = $jenis === 'extra' && $extraToggle;
                                        $habis = $jenis === 'extra' && $maksExtra === 0;
                                    @endphp
                                    <div class="min-w-0" role="group" aria-label="{{ $label }} Kamar {{ $k->room_number }}" @if ($toggle) data-toggle-extra @else data-stepper-{{ $jenis }} @endif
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
                                            <div class="inline-flex h-[38px] items-center rounded-lg border border-[#E1D3BF] bg-white">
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
                                    </div>
                                @endforeach
                                @if ($potongan && $h)
                                    {{-- Potongan per kamar (instansi): jenis lalu besarnya; mengubahnya menandai kamar "diatur sendiri" --}}
                                    @php $jenis = $h['jenis'] ?? ''; @endphp
                                    <div class="min-w-0" data-potongan-kamar="{{ $k->room_number }}">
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
                                {{-- Tampil 28px di baris lebar dengan area sentuh 44px (::before); di baris tumpuk 44px di kanan atas --}}
                                <button type="button" wire:click="{{ $aksiBatal }}({{ $k->id }})" aria-label="Batalkan pilihan Kamar {{ $k->room_number }}"
                                        @class(['absolute right-0 top-2 flex h-11 w-11 items-center justify-center rounded-full border-0 bg-transparent p-0 text-clay-600 hover:bg-[rgba(156,93,59,.12)]',
                                            "@min-[540px]:relative @min-[540px]:right-auto @min-[540px]:top-auto @min-[540px]:h-7 @min-[540px]:w-7 @min-[540px]:before:absolute @min-[540px]:before:-inset-2 @min-[540px]:before:content-['']" => ! $potongan,
                                            "@min-[760px]:relative @min-[760px]:right-auto @min-[760px]:top-auto @min-[760px]:h-7 @min-[760px]:w-7 @min-[760px]:before:absolute @min-[760px]:before:-inset-2 @min-[760px]:before:content-['']" => $potongan]) data-batal-kamar>
                                    <x-staf.ikon nama="tutup" ukuran="16" />
                                </button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
