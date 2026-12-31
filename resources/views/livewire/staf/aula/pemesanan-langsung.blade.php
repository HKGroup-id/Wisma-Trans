@php
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $galat = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    $kisaran = 'Kisaran '.$rp($tarif['min']).($tarif['maks'] > $tarif['min'] ? '–'.$rp($tarif['maks']) : '').' per hari × '.$jumlahHari.' hari';
    $kartu = 'rounded-2xl border border-cream-300 bg-cream-50 shadow-[0_1px_3px_rgba(62,42,28,.07)]';
    $judulBagian = 'm-0 flex items-center gap-2.5 font-display text-[15px] font-bold text-ink-900';
    $nomor = 'inline-flex h-6 w-6 items-center justify-center rounded-full bg-clay-500 text-[12px] font-bold text-cream-50';
    $segmen = fn ($aktif) => 'h-9 rounded-md border-0 px-4 text-[13px] font-semibold '.($aktif ? 'bg-brown-800 text-cream-50' : 'bg-transparent text-ink-500 hover:text-ink-900');
    $instansiMode = $jenis === 'instansi';
    $picTerpilih = $instansiMode && $picId !== '' && $picId !== 'baru' ? $daftarPic->firstWhere('id', (int) $picId) : null;
    $namaPenyewa = $instansiMode
        ? ($instansi ? $instansi->name.($picTerpilih ? ' · '.$picTerpilih->full_name : ($picId === 'baru' && $nama !== '' ? ' · '.$nama : '')) : null)
        : ($pelanggan?->full_name ?? ($nama !== '' ? $nama : null));
    $waktuBatas = fn ($t) => $t ? $t->translatedFormat('l, j M Y').' pukul '.$t->format('H.i') : '';
    $ikutReservasi = $tagih === 'reservasi' ? $calonReservasi->firstWhere('id', (int) $ikut) : null;
    $teksBayar = match (true) {
        $ikutReservasi !== null => 'Ikut tagihan '.$ikutReservasi->reservation_code,
        $bayar === 'dp' => 'DP sekarang · '.($metodeBayar[$metode] ?? ''),
        $bayar === 'lunas' => 'Lunas sekarang · '.($metodeBayar[$metode] ?? ''),
        $jadwal !== null => 'Bayar nanti · '.($jadwal['skema'] === 'bertahap' ? 'DP paling lambat '.$waktuBatas($jadwal['batas_uang_muka']) : 'lunas paling lambat '.$waktuBatas($jadwal['batas_lunas'])),
        default => 'Bayar nanti',
    };
@endphp

<div class="max-lg:pb-24" data-halaman-aula-langsung>
    <a href="{{ route('staf.aula-pemesanan') }}" class="mb-3 inline-flex items-center gap-1.5 text-[13px] font-semibold text-clay-600 hover:underline pointer-coarse:min-h-11" data-kembali-daftar>
        <span aria-hidden="true">←</span> Kembali ke daftar
    </a>
    <div class="mb-5">
        <h1 class="m-0 font-display text-[24px] font-extrabold leading-tight text-ink-900">Pemesanan langsung</h1>
        <p class="m-0 mt-1 text-[12px] sm:text-[13px] text-ink-500">Untuk penyewa yang datang atau menelepon. Pemesanan langsung terkonfirmasi dengan harga akhir.</p>
    </div>

    <form wire:submit="simpan" novalidate class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div class="flex min-w-0 flex-col gap-5">
            {{-- 1. Penyewa --}}
            <section class="{{ $kartu }} p-5 sm:p-6" aria-labelledby="bagian-penyewa">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 id="bagian-penyewa" class="{{ $judulBagian }}"><span class="{{ $nomor }}">1</span>Penyewa</h2>
                    <div class="inline-flex rounded-lg border border-cream-300 bg-cream-50 p-0.5" role="group" aria-label="Jenis penyewa">
                        <button type="button" wire:click="$set('jenis', 'perorangan')" aria-pressed="{{ $instansiMode ? 'false' : 'true' }}" class="{{ $segmen(! $instansiMode) }}" data-jenis-penyewa="perorangan">Perorangan</button>
                        <button type="button" wire:click="$set('jenis', 'instansi')" aria-pressed="{{ $instansiMode ? 'true' : 'false' }}" class="{{ $segmen($instansiMode) }}" data-jenis-penyewa="instansi">Instansi</button>
                    </div>
                </div>

                @if (! $instansiMode)
                    @if ($pelanggan)
                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-cream-300 bg-cream-100 px-4 py-3" data-pelanggan-terpilih>
                            <div class="min-w-0">
                                <div class="font-semibold">{{ $pelanggan->full_name }}</div>
                                <div class="text-[12px] text-ink-500">{{ $pelanggan->phone }}{{ $pelanggan->email ? ' · '.$pelanggan->email : '' }}</div>
                            </div>
                            <button type="button" wire:click="lepasPelanggan" class="border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline">Ganti</button>
                        </div>
                    @else
                        <label class="relative mb-1 block">
                            <span class="wt-field-label mb-1.5 block">Cari pelanggan yang sudah ada</span>
                            <span class="relative block">
                                <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
                                <input type="search" wire:model.live.debounce.350ms="cariPelanggan" maxlength="100" placeholder="Nama atau nomor HP" class="wt-input pl-9" data-cari-pelanggan>
                            </span>
                        </label>
                        @if ($hasilCari->isNotEmpty())
                            <ul class="m-0 mb-3 list-none divide-y divide-cream-300 rounded-xl border border-cream-300 p-0" data-hasil-pelanggan>
                                @foreach ($hasilCari as $c)
                                    <li wire:key="cari-{{ $c->id }}">
                                        <button type="button" wire:click="pilihPelanggan({{ $c->id }})" class="flex w-full items-center justify-between gap-3 border-0 bg-transparent px-4 py-2.5 text-left hover:bg-row-hover">
                                            <span class="min-w-0"><span class="block font-semibold">{{ $c->full_name }}</span><span class="block text-[12px] text-ink-500">{{ $c->phone }}</span></span>
                                            <span class="text-[12px] font-semibold text-clay-600">Pilih</span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @elseif (mb_strlen(trim($cariPelanggan)) >= 2)
                            <p class="m-0 mb-3 text-[12px] text-ink-500">Belum ada pelanggan dengan nama atau nomor itu. Isi sebagai penyewa baru di bawah.</p>
                        @endif
                        <p class="m-0 mb-3 mt-3 text-[12px] font-semibold uppercase tracking-[.06em] text-ink-500">Atau penyewa baru</p>
                        <div class="grid gap-4 sm:grid-cols-2">
                            <x-staf.isian nama="nama" label="Nama penyewa" wajib><input type="text" wire:model.blur="nama" maxlength="100" class="wt-input {{ $galat('nama') }}"></x-staf.isian>
                            <x-staf.isian nama="hp" label="Nomor WhatsApp" wajib><input type="tel" wire:model.blur="hp" placeholder="08xxxxxxxxxx" class="wt-input {{ $galat('hp') }}"></x-staf.isian>
                            <x-staf.isian nama="email" label="Email (opsional)" class="sm:col-span-2"><input type="email" wire:model.blur="email" maxlength="100" class="wt-input {{ $galat('email') }}"></x-staf.isian>
                        </div>
                    @endif
                @else
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-staf.isian nama="instansiId" label="Instansi" wajib tag="div">
                            <x-staf.pilih model="$wire.instansiId" label="Instansi" :nilai="$instansiId" :galat="$errors->has('instansiId') ? 'true' : null" :pilihan="['' => 'Pilih instansi terdaftar'] + $daftarInstansi->all()" wajib wire:key="pilih-instansi" wire:change="$refresh" />
                        </x-staf.isian>
                        <x-staf.isian nama="picId" label="Penanggung jawab" wajib tag="div">
                            <x-staf.pilih model="$wire.picId" label="Penanggung jawab" :nilai="$picId" :galat="$errors->has('picId') ? 'true' : null"
                                :pilihan="['' => $instansi ? 'Pilih penanggung jawab' : 'Pilih instansi dulu'] + $daftarPic->mapWithKeys(fn ($c) => [$c->id => $c->full_name.' · '.$c->phone])->all() + ($instansi ? ['baru' => 'Penanggung jawab baru'] : [])"
                                wajib wire:key="pilih-pic-{{ $instansiId }}" wire:change="$refresh" />
                        </x-staf.isian>
                        @if ($picId === 'baru')
                            <x-staf.isian nama="nama" label="Nama penanggung jawab" wajib><input type="text" wire:model.blur="nama" maxlength="100" class="wt-input {{ $galat('nama') }}"></x-staf.isian>
                            <x-staf.isian nama="hp" label="Nomor WhatsApp" wajib><input type="tel" wire:model.blur="hp" placeholder="08xxxxxxxxxx" class="wt-input {{ $galat('hp') }}"></x-staf.isian>
                        @endif
                    </div>
                    <p class="m-0 mt-3 text-[12px] text-ink-500">Hanya instansi yang sudah terdaftar. Instansi baru ditambahkan lewat Pelanggan › Instansi.</p>
                @endif
            </section>

            {{-- 2. Acara --}}
            <section class="{{ $kartu }} p-5 sm:p-6" aria-labelledby="bagian-acara">
                <h2 id="bagian-acara" class="{{ $judulBagian }} mb-4"><span class="{{ $nomor }}">2</span>Acara</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    @if ($daftarAula->count() > 1)
                        <x-staf.isian nama="aulaId" label="Aula" wajib tag="div" class="sm:col-span-2"><x-staf.pilih model="$wire.aulaId" label="Aula" :nilai="$aulaId" :pilihan="$daftarAula->all()" wajib /></x-staf.isian>
                    @endif
                    @include('partials.aula.isian-jadwal', [
                        'm' => ['tanggal' => 'tanggal', 'akhir' => 'tanggalSelesai', 'mulai' => 'jamMulai', 'selesai' => 'jamSelesai'],
                        'nilai' => ['tanggal' => $tanggal, 'akhir' => $tanggalSelesai, 'mulai' => $jamMulai, 'selesai' => $jamSelesai],
                        'terpakai' => $terpakai, 'bentrok' => null, 'cekTersedia' => false,
                    ])
                    <x-staf.isian nama="acara" label="Nama acara" wajib><input type="text" wire:model.blur="acara" maxlength="150" placeholder="Misalnya rapat kerja, syukuran" class="wt-input {{ $galat('acara') }}"></x-staf.isian>
                    <x-staf.isian nama="peserta" label="Peserta" wajib :bantuan="$aula ? 'Kapasitas '.$aula->capacity.' orang.' : null"><input type="number" min="1" @if ($aula) max="{{ $aula->capacity }}" @endif wire:model.live.debounce.500ms="peserta" class="wt-input {{ $galat('peserta') }}"></x-staf.isian>
                </div>
                @if ($cekJadwal)
                    <p @class(['m-0 mt-4 flex items-start gap-2 rounded-lg px-3.5 py-2.5 text-[13px]',
                        'bg-[rgba(92,158,103,.12)] text-[#2F6B3A]' => $cekJadwal['nada'] === 'ok',
                        'bg-[rgba(212,81,74,.10)] text-status-dirty' => $cekJadwal['nada'] !== 'ok'])
                       data-cek-jadwal="{{ $cekJadwal['nada'] }}" aria-live="polite">
                        <x-staf.ikon :nama="$cekJadwal['nada'] === 'ok' ? 'centang' : 'tutup'" ukuran="16" class="mt-0.5 shrink-0" />{{ $cekJadwal['teks'] }}
                    </p>
                @endif
            </section>

            {{-- 3. Harga akhir dan pembayaran --}}
            <section class="{{ $kartu }} p-5 sm:p-6" aria-labelledby="bagian-harga">
                <h2 id="bagian-harga" class="{{ $judulBagian }} mb-4"><span class="{{ $nomor }}">3</span>Harga dan pembayaran</h2>
                <x-staf.isian nama="harga" label="Harga akhir sewa" wajib :bantuan="$kisaran" class="sm:max-w-[320px]">
                    <span class="relative block">
                        <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[12px] sm:text-[13px] text-ink-500">Rp</span>
                        <input type="number" min="0" step="50000" wire:model.live.debounce.500ms="harga" class="wt-input pl-9 tabular-nums {{ $galat('harga') }}" data-harga-akhir>
                    </span>
                </x-staf.isian>
                <div class="mt-5">
                    @if ($calonReservasi->isNotEmpty())
                        <span class="wt-field-label mb-1.5 block">Tagihan</span>
                        <div class="mb-4 grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label="Tagihan" data-pilih-tagih-aula>
                            @foreach ($calonReservasi as $r)
                                <label @class(['flex cursor-pointer items-start gap-2.5 rounded-xl border px-4 py-3', 'border-clay-500 bg-[rgba(196,106,61,.06)]' => $ikutReservasi?->id === $r->id, 'border-cream-300' => $ikutReservasi?->id !== $r->id])>
                                    <input type="radio" name="tagih-aula" wire:click="pilihTagih('reservasi', '{{ $r->id }}')" @checked($ikutReservasi?->id === $r->id) class="mt-0.5 accent-clay-500">
                                    <span><span class="block text-[13px] font-semibold">Ikut tagihan reservasi {{ $r->reservation_code }}</span><span class="block text-[12px] text-ink-500">Tanpa uang muka, ditagih bersama reservasi.</span></span>
                                </label>
                            @endforeach
                            <label @class(['flex cursor-pointer items-start gap-2.5 rounded-xl border px-4 py-3', 'border-clay-500 bg-[rgba(196,106,61,.06)]' => $tagih === 'langsung', 'border-cream-300' => $tagih !== 'langsung'])>
                                <input type="radio" name="tagih-aula" wire:click="pilihTagih('langsung')" @checked($tagih === 'langsung') class="mt-0.5 accent-clay-500">
                                <span><span class="block text-[13px] font-semibold">Bayar langsung</span><span class="block text-[12px] text-ink-500">Uang muka dan pelunasan sendiri.</span></span>
                            </label>
                        </div>
                        @error('ikut')<p class="m-0 mb-2 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
                    @endif
                    @if ($tagih !== 'reservasi')
                        @php
                            $pilihanBayar = array_filter([
                                'dp' => $jadwal && $jadwal['skema'] === 'bertahap' ? ['DP sekarang', 'Dicatat '.$rp($jadwal['uang_muka']).'. Sisanya '.$rp($jadwal['total'] - $jadwal['uang_muka']).' lunas paling lambat '.$waktuBatas($jadwal['batas_lunas']).'.'] : null,
                                'lunas' => ['Lunas sekarang', $jadwal ? 'Dicatat lunas '.$rp($jadwal['total']).' saat disimpan.' : 'Dicatat lunas saat disimpan.'],
                                'nanti' => ['Bayar nanti', $jadwal ? ($jadwal['skema'] === 'bertahap'
                                    ? 'DP '.$rp($jadwal['uang_muka']).' paling lambat '.$waktuBatas($jadwal['batas_uang_muka']).'. Lunas paling lambat '.$waktuBatas($jadwal['batas_lunas']).'.'
                                    : 'Lunas paling lambat '.$waktuBatas($jadwal['batas_lunas']).'.') : 'Isi tanggal dan harga untuk melihat batas bayar.'],
                            ]);
                        @endphp
                        <span class="wt-field-label mb-1.5 block">Pembayaran</span>
                        <div class="grid gap-2 sm:grid-cols-3" role="radiogroup" aria-label="Pembayaran">
                            @foreach ($pilihanBayar as $v => [$l, $k])
                                <label @class(['flex cursor-pointer items-start gap-2.5 rounded-xl border px-4 py-3', 'border-clay-500 bg-[rgba(196,106,61,.06)]' => $bayar === $v, 'border-cream-300' => $bayar !== $v]) data-pilihan-bayar="{{ $v }}">
                                    <input type="radio" wire:model.live="bayar" value="{{ $v }}" class="mt-0.5 accent-clay-500">
                                    <span><span class="block text-[13px] font-semibold">{{ $l }}</span><span class="block text-[12px] text-ink-500">{{ $k }}</span></span>
                                </label>
                            @endforeach
                        </div>
                        @error('bayar')<p class="m-0 mt-2 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
                        @if ($bayar !== 'nanti')
                            <x-staf.isian nama="metode" label="Cara bayar" wajib tag="div" class="mt-4 sm:max-w-[320px]">
                                <x-staf.pilih model="$wire.metode" label="Cara bayar" :nilai="$metode" :pilihan="$metodeBayar" wajib wire:change="$refresh" />
                            </x-staf.isian>
                        @else
                            <p class="m-0 mt-3 text-[12px] text-ink-500">Lewat batas itu pemesanan dibatalkan otomatis. Tautan bayar online dikirim ke WhatsApp penyewa.</p>
                        @endif
                    @endif
                </div>
            </section>

            {{-- 4. Catatan --}}
            <section class="{{ $kartu }} p-5 sm:p-6" aria-labelledby="bagian-catatan">
                <h2 id="bagian-catatan" class="{{ $judulBagian }} mb-4"><span class="{{ $nomor }}">4</span>Catatan <span class="text-[12px] font-normal text-ink-500">(opsional)</span></h2>
                <x-staf.isian nama="catatan" label="Catatan untuk staf"><textarea wire:model.blur="catatan" rows="2" maxlength="200" class="wt-input min-h-[72px] py-2" placeholder="Misalnya susunan meja, kebutuhan pengeras suara"></textarea></x-staf.isian>
            </section>
        </div>

        {{-- Ringkasan menempel --}}
        <aside class="{{ $kartu }} p-5 lg:sticky lg:top-20" aria-labelledby="ringkasan-judul" data-ringkasan-aula>
            <h2 id="ringkasan-judul" class="m-0 mb-4 font-display text-[15px] font-bold text-ink-900">Ringkasan</h2>
            <dl class="m-0 flex flex-col gap-2.5 text-[13px]">
                @foreach ([
                    'Aula' => $aula?->name,
                    'Tanggal' => $waktu ? ($jumlahHari > 1 ? $jumlahHari.' hari · '.\App\Models\HallBooking::rentangTanggal($waktu[0], $waktu[1]) : $waktu[0]->translatedFormat('l, j M Y')) : null,
                    'Jam acara' => $waktu ? ($jumlahHari > 1 ? 'mulai '.$waktu[0]->format('H.i').', selesai '.$waktu[1]->format('H.i').' hari terakhir' : $waktu[0]->format('H.i').'–'.$waktu[1]->format('H.i')).' WITA' : null,
                    'Peserta' => $peserta !== '' ? $peserta.' orang' : null,
                    'Penyewa' => $namaPenyewa,
                    'Pembayaran' => $teksBayar,
                ] as $l => $v)
                    <div class="flex justify-between gap-4">
                        <dt class="shrink-0 text-ink-500">{{ $l }}</dt>
                        <dd class="m-0 text-right font-medium">{{ $v ?? '—' }}</dd>
                    </div>
                @endforeach
                <div class="mt-1 flex items-baseline justify-between gap-4 border-t border-cream-300 pt-3">
                    <dt class="font-semibold">Harga akhir</dt>
                    <dd class="m-0 font-display text-[18px] font-extrabold tabular-nums">{{ is_numeric($harga) && (float) $harga > 0 ? $rp($harga) : '—' }}</dd>
                </div>
            </dl>
            <p class="m-0 mt-4 flex items-start gap-2 rounded-lg bg-[rgba(92,158,103,.12)] px-3.5 py-2.5 text-[12px] text-[#2F6B3A]">
                <x-staf.ikon nama="centang" ukuran="14" class="mt-0.5 shrink-0" />Langsung terkonfirmasi · WhatsApp dan tautan pembayaran dikirim ke penyewa
            </p>
            <div class="mt-4 flex flex-col gap-2">
                <button type="submit" wire:loading.attr="disabled" wire:target="simpan" class="h-11 rounded-lg border-0 bg-clay-500 px-6 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-60 max-lg:hidden" data-simpan-langsung>Simpan dan konfirmasi</button>
                <a href="{{ route('staf.aula-pemesanan') }}" class="inline-flex h-11 items-center justify-center rounded-lg border border-cream-300 text-[13px] text-brown-800 hover:bg-cream-200 hover:no-underline">Batal</a>
            </div>
            <p class="m-0 mt-3 text-center text-[11px] text-ink-500">Dicatat atas nama {{ auth()->user()->name }}</p>
        </aside>

        {{-- Di bawah lg: bilah bawah menempel dengan harga akhir (nilai sama dengan ringkasan) dan tombol simpan form yang sama;
             tombol di kartu Ringkasan disembunyikan supaya tidak ada dua tombol --}}
        <div class="fixed inset-x-0 bottom-0 z-40 flex items-center justify-between gap-3 border-t border-cream-300 bg-cream-50 px-4 pt-3 pb-[max(12px,env(safe-area-inset-bottom))] shadow-[0_-6px_18px_-12px_rgba(62,42,28,.35)] lg:hidden" data-bilah-simpan-aula>
            <div class="min-w-0">
                <div class="text-[11px] font-semibold uppercase tracking-[.08em] text-ink-500">Harga akhir</div>
                <div class="truncate font-display text-[17px] font-extrabold tabular-nums text-clay-600">{{ is_numeric($harga) && (float) $harga > 0 ? $rp($harga) : '—' }}</div>
            </div>
            <button type="submit" wire:loading.attr="disabled" wire:target="simpan" class="h-11 flex-none rounded-lg border-0 bg-clay-500 px-5 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-60">Simpan dan konfirmasi</button>
        </div>
    </form>
</div>
