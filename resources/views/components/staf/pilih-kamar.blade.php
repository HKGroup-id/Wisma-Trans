@props([
    'tipe',                    // Collection RoomType (urut tampil), dikunci id
    'perTipe',                 // Collection id tipe => kamar (objek: id, room_number, bed_type, status, terpakai?) yang ditampilkan
    'sisa' => [],              // id tipe => kamar yang masih bisa dijual pada tanggal itu
    'ringkas' => [],           // formulir instansi: id tipe => "Standard: dipilih 3 dari sisa 3 · 1 dipesan tamu umum"
    'aksiOtomatis' => null,    // formulir instansi: method Livewire "Pilih otomatis" per tipe (id tipe)
    'terpilih',                // Collection kamar terpilih, urut dipilih
    'pilihan' => [],           // id kamar => ['extra' => n, 'sarapan' => n]
    'layanan' => ['extra' => null, 'sarapan' => null], // TambahanKamar::layanan()
    'maksExtra' => 0,
    'maksSarapan' => [],       // id kamar => batas sarapan tambahan
    'sarapanKamar' => [],      // id kamar => TambahanKamar::hitungSarapan (keterangan di bawah stepper sarapan)
    'sarapanDipotong' => [],   // id kamar => true bila sarapan tambahan baru dipotong karena extra bed
    'isiTamu' => true,         // formulir punya isian jumlah tamu per kamar (instansi: tidak)
    'aksiBatal' => 'hapusKamar', // method Livewire untuk melepas satu kamar (tombol ×)
    'potongan' => false,       // formulir instansi: kolom potongan per kamar di baris panel
    'harga' => [],             // id kamar => ['harga', 'jenis', 'nilai', 'sendiri'] (PengajuanInstansi)
    'hitung' => null,          // id kamar => ['kotor', 'potong', 'bersih']
    'malam' => 0,
    'sembunyikanKosong' => false, // lewati tipe tanpa kamar yang ditampilkan (saat disaring jenis kasur)
    'panelTerpisah' => false,  // formulir instansi: panel tambahan semua kamar terpilih dikumpulkan di bawah ("Kamar dipilih"), slot sebelumTambahan di atasnya
    'legenda' => false,        // tidak dipakai lagi: label status kamar hanya di Papan Status Kamar dan Housekeeping
    'wajib' => false,
])
{{--
    Pilih kamar bersama Reservasi Langsung dan formulir instansi (Setujui / Reservasi instansi langsung): hanya kamar yang
    tersedia untuk rentang tanggal (KetersediaanKamar), tanpa label status kamar saat ini. Judul tiap tipe dengan lencana
    "n tersedia", grid kartu kamar (terpilih cokelat tua dengan centang dan segitiga penunjuk; kamar terpilih yang ternyata
    sudah terpakai reservasi lain ditandai merah "Sudah terpakai"), lalu panel tambahan per kamar terpilih tipe itu: Extra bed, Sarapan
    tambahan (aturan TambahanKamar), potongan per kamar (instansi), dan tombol ×. Lebar kolom mengikuti lebar wadah
    (container query), jadi seragam di halaman sempit (kolom kiri Reservasi Langsung) maupun lebar (formulir instansi).
--}}
@php
    use App\Enums\RoomStatus;
    use App\Models\Room;
    use App\Models\RoomType;
    use App\Services\Reservasi\TambahanKamar;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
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
                        <div class="mt-0.5 text-[12px] text-ink-500 max-sm:hidden sm:text-[13px]">{{ $rp($t->base_price) }}/malam · hingga {{ RoomType::teksBatas($t->kapasitasTerbesar()) }}</div>
                    </div>
                    @if ($aksiOtomatis && $n > 0)
                        <button type="button" wire:click="{{ $aksiOtomatis }}({{ $t->id }})" class="wt-btn-sm flex-none" data-pilih-otomatis="{{ $t->code }}">Pilih otomatis</button>
                    @else
                        <span @class(['wt-lencana flex-none', 'wt-lencana-aktif' => $n > 0, 'wt-lencana-nonaktif' => $n === 0]) data-tersedia>{{ $n }} tersedia</span>
                    @endif
                </div>
                @if ($ringkas[$t->id] ?? null)
                    <p class="-mt-1.5 mb-3 text-[12px] font-semibold tabular-nums text-ink-900" data-penghitung-tipe="{{ $t->code }}">{{ $ringkas[$t->id] }}</p>
                @endif
                @if ($kamarTipe->isEmpty())
                    <p class="m-0 text-[12px] text-ink-500">Tidak ada kamar kosong.</p>
                @else
                    <div class="grid grid-cols-2 gap-x-2.5 gap-y-4 @min-[460px]:grid-cols-4 @min-[600px]:grid-cols-6">
                        @foreach ($kamarTipe as $k)
                            @php
                                $terpakai = (bool) ($k->terpakai ?? false);
                                // Formulir instansi: kamar yang tidak bisa dipilih tetap tampil abu-abu dengan alasan singkat;
                                // kamar terpilih yang ternyata terpakai tetap aktif supaya bisa dilepas
                                $alasan = $k->alasan ?? null;
                                $nonaktif = $alasan !== null && ! $terpakai;
                            @endphp
                            {{-- Tanpa label status kamar (hanya di Papan Status Kamar dan Housekeeping); terpilih: latar cokelat tua --}}
                            <label wire:key="kmr-{{ $k->id }}" data-kasur="{{ $k->bed_type }}" data-ubin-kamar
                                   @if ($nonaktif) data-kamar-nonaktif="{{ $k->room_number }}" @else data-kamar-bebas="{{ $k->room_number }}" @endif
                                   title="{{ $terpakai ? 'Kamar ini sudah terpakai reservasi lain' : ($alasan ?? '') }}"
                                   @class(['group relative flex min-h-[84px] min-w-0 flex-col justify-center rounded-md border px-3 py-2.5 transition-colors',
                                       'cursor-pointer hover:border-y-brown-800 hover:border-r-brown-800 has-[:checked]:border-y-brown-900 has-[:checked]:border-r-brown-900 has-[:checked]:bg-brown-900 has-[:checked]:text-cream-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-clay-500 has-[:focus-visible]:ring-offset-1' => ! $nonaktif,
                                       "after:pointer-events-none after:absolute after:left-1/2 after:top-[calc(100%+8px)] after:hidden after:h-0 after:w-0 after:-translate-x-1/2 after:border-x-8 after:border-b-8 after:border-t-0 after:border-x-transparent after:border-b-[#F3E8DA] after:content-[''] has-[:checked]:after:block" => ! $panelTerpisah,
                                       'cursor-not-allowed border-dashed border-cream-300 bg-cream-150 text-ink-500' => $nonaktif,
                                       'border-cream-300 bg-cream-50' => ! $terpakai && ! $nonaktif, 'border-[rgba(212,81,74,.4)] bg-[rgba(212,81,74,.06)]' => $terpakai])>
                                <input type="checkbox" wire:model.live="kamar" value="{{ $k->id }}" @if ($wajib) aria-required="true" @endif @disabled($nonaktif) class="sr-only">
                                <span class="pr-5 font-display text-xl font-extrabold leading-none tabular-nums">{{ $k->room_number }}</span>
                                <span class="mt-1 text-xs leading-tight text-ink-500 group-has-[:checked]:text-sand-300">{{ Room::labelKasur($k->bed_type) }}</span>
                                @if ($k->menyambung ?? false)
                                    <span class="mt-1 self-start rounded-full bg-cream-200 px-1.5 py-px text-[10.5px] font-bold uppercase tracking-[.08em] sm:text-[10px] text-brown-800 group-has-[:checked]:bg-cream-50" data-menyambung>Menyambung</span>
                                @endif
                                @if ($terpakai)
                                    <span class="mt-1 text-[11px] font-semibold leading-tight text-status-dirty group-has-[:checked]:text-cream-50" data-kamar-terpakai>{{ $alasan ?? 'Sudah terpakai' }}</span>
                                @elseif ($nonaktif)
                                    <span class="mt-1 text-[11px] font-medium leading-tight" data-alasan-kamar>{{ $alasan }}</span>
                                @endif
                                <span class="absolute right-1.5 top-1.5 hidden h-5 w-5 items-center justify-center rounded-full bg-clay-500 text-cream-50 group-has-[:checked]:flex" aria-hidden="true">
                                    <x-staf.ikon nama="centang" ukuran="12" />
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif

                {{-- Panel tambahan per kamar terpilih tipe ini (urut dipilih). Tanpa jumlah tamu, batas sarapan tambahan dihitung
                     seolah kamar terisi penuh sesuai kapasitas kasurnya (TambahanKamar, sama dengan pemesanan online).
                     panelTerpisah: semua baris dikumpulkan di kelompok "Kamar dipilih" setelah tipe terakhir. --}}
                @if (! $panelTerpisah && $terpilihTipe->isNotEmpty() && ($adaLayanan || $potongan))
                    <div class="@container mt-4 rounded-2xl bg-[#F3E8DA] px-4 py-1.5" data-panel-tambahan>
                        @foreach ($terpilihTipe as $k)
                            @include('livewire.staf.partials.baris-tambahan-kamar', ['k' => $k, 'gabung' => false])
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </div>

    {{-- Kamar dipilih (panelTerpisah): satu kelompok di bawah petak kamar, urut dipilih; slot sebelumTambahan = potongan bersama --}}
    @if ($panelTerpisah && $terpilih->isNotEmpty() && ($adaLayanan || $potongan))
        <div class="mt-5 border-t-2 border-cream-300 pt-4" data-kamar-dipilih>
            <div class="mb-3 flex items-center gap-2">
                <h4 class="m-0 font-display text-[15px] font-extrabold text-ink-900">Kamar dipilih</h4>
                <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-brown-800 px-1.5 text-[11px] font-bold tabular-nums text-cream-50" data-jumlah-kamar-dipilih>{{ $terpilih->count() }}</span>
            </div>
            {{ $sebelumTambahan ?? '' }}
            <div class="@container mt-3">
                <div class="grid gap-2.5 @min-[760px]:block @min-[760px]:rounded-2xl @min-[760px]:bg-[#F3E8DA] @min-[760px]:px-4 @min-[760px]:py-1.5" data-panel-tambahan>
                    @foreach ($terpilih as $k)
                        @include('livewire.staf.partials.baris-tambahan-kamar', ['k' => $k, 'gabung' => true])
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
