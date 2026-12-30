@php
    use App\Models\Reservation;
    use App\Models\ReservationLog;
    use App\Models\ReservationRoom;
    use App\Models\Room;
    use App\Services\Kamar\SaranKamar;
    use App\Services\Reservasi\ReservasiService;
    use App\Services\Reservasi\TambahanKamar;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $m = $r->masuk(); $k = $r->keluar();
    $nota = $r->stayInvoice;
    $kamar = $r->rooms->sortBy(fn ($b) => [$b->check_in_date->toDateString(), $b->id]);
    $jenisRsv = $r->booking_channel === 'walk_in' ? 'Datang langsung' : ($r->request ? 'Instansi' : 'Online');
    $kartu = 'min-w-0 rounded-xl border border-cream-300 bg-white shadow-wt-xs';
    $judulKartu = 'm-0 font-sans text-[15px] font-semibold normal-case tracking-normal text-ink-900';
    $tombolUtama = 'inline-flex h-10 items-center whitespace-nowrap rounded-lg bg-clay-500 px-4 text-[13px] font-semibold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline';
    $tombolSekunder = 'inline-flex h-10 items-center whitespace-nowrap rounded-lg border border-cream-300 bg-white px-3.5 text-[13px] font-semibold text-brown-800 hover:bg-cream-100 hover:text-brown-800 hover:no-underline disabled:opacity-60';
    $barisAksi = $barisId ? $r->rooms->firstWhere('id', $barisId) : null;
    $judulAksi = match ($aksi) {
        'ubah', 'ubah-instansi' => 'Ubah reservasi',
        'batal' => 'Batalkan reservasi',
        'perpanjang' => 'Perpanjang menginap'.($barisAksi?->room ? ' · Kamar '.$barisAksi->room->room_number : ''),
        'pindah' => 'Pindah kamar'.($barisAksi?->room ? ' · dari Kamar '.$barisAksi->room->room_number : ''),
        'terlambat' => 'Tamu datang terlambat',
        'ganti' => 'Ganti kamar'.($barisAksi?->room ? ' · Kamar '.$barisAksi->room->room_number : ''),
        'lepas' => \App\Support\KetentuanReservasi::judulLepas($barisAksi?->room?->room_number ?? ($barisAksi ? ReservasiService::namaBaris($barisAksi) : '')),
        default => '',
    };
@endphp

<div data-halaman-detail-reservasi>
    {{-- Kembali ke daftar dengan saringan dan halaman terakhir (disimpan saat baris di daftar diklik) --}}
    <a href="{{ $urlDaftar }}" wire:navigate data-kembali-daftar
       x-data x-init="(() => { try { const u = sessionStorage.getItem('wt.daftarReservasi'); if (u && new URL(u).pathname === new URL($el.href).pathname) $el.href = u; } catch {} })()"
       class="mb-3 inline-flex items-center gap-1 pointer-coarse:min-h-11 text-[13px] font-semibold text-clay-600 hover:text-clay-500 hover:no-underline">← Kembali ke daftar reservasi</a>

    {{-- Kepala --}}
    <div class="mb-4 min-w-0">
        <h2 class="m-0 flex flex-wrap items-center gap-x-3 gap-y-1.5 font-sans text-2xl font-semibold normal-case tracking-normal text-ink-900">
            <span class="tabular-nums">{{ $r->reservation_code }}</span>
            <x-staf.status-reservasi :status="$r->status" />
            @if ($belumCheckIn)
                <span class="wt-lencana h-auto whitespace-normal bg-[rgba(212,81,74,.12)] py-1 text-left text-[13px] text-status-dirty" data-lencana-belum-check-in>{{ ReservasiService::lencanaBelumCheckIn($r) }}</span>
            @endif
        </h2>
        <p class="m-0 mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-ink-500">
            <span class="font-semibold text-ink-900">{{ $r->customer?->full_name }}</span>
            @if ($r->institution)<span aria-hidden="true">·</span><span>{{ $r->institution->name }}</span>@endif
            @if ($r->customer?->phone)<span aria-hidden="true">·</span><span class="tabular-nums">{{ $r->customer->phone }}</span>@endif
            <span aria-hidden="true">·</span><span>{{ $jenisRsv }}</span>
        </p>
    </div>

    {{-- Tindakan --}}
    <div class="mb-5 flex flex-wrap gap-2" data-aksi-reservasi>
        @if ($r->status === 'confirmed' && $m && ! $m->isFuture() && $bolehKelola)
            {{-- Reservasi instansi check-in lewat kode bukti pemesanan --}}
            <a href="{{ route('staf.check-in', $buktiBerlaku ? ['kode' => $r->reservation_code] : ['cari' => $r->reservation_code]) }}" class="{{ $tombolUtama }}">{{ $buktiBerlaku ? 'Verifikasi bukti' : 'Check-in' }}</a>
        @endif
        @if ($susulan && $bolehKelola)
            <a href="{{ route('staf.check-in', ['cari' => $r->reservation_code]) }}" class="{{ $tombolUtama }}" data-tombol-check-in-susulan>Check-in susulan</a>
        @endif
        @if ($r->status === 'checked_in')
            <a href="{{ route('staf.check-out.proses', ['kode' => $r->reservation_code]) }}" wire:navigate class="{{ $tombolUtama }}">Check-out</a>
        @endif
        @if ($r->status === 'waiting_approval')
            <a href="{{ route('staf.pengajuan-instansi') }}" class="{{ $tombolSekunder }}">Buka pengajuan instansi</a>
        @endif
        @if ($bolehUbah && $ubahInstansi && ($bolehKelola || $bolehUbahInstansi))
            {{-- Instansi aturan baru: hanya Manager; FO mendapat pesan "Perubahan reservasi instansi hanya bisa dilakukan Manager." --}}
            <button type="button" wire:click="mulaiUbahInstansi" @class([$tombolSekunder, '!border-clay-500 !bg-cream-100' => $aksi === 'ubah-instansi']) data-tombol-ubah data-tombol-ubah-instansi>Ubah reservasi</button>
        @elseif ($bolehKelola && $bolehUbah)
            <button type="button" wire:click="mulai('ubah')" @class([$tombolSekunder, '!border-clay-500 !bg-cream-100' => $aksi === 'ubah']) data-tombol-ubah>Ubah reservasi</button>
        @endif
        @if ($bolehKelola && $bolehTerlambat)
            <button type="button" wire:click="mulai('terlambat')" @class([$tombolSekunder, '!border-clay-500 !bg-cream-100' => $aksi === 'terlambat']) data-tombol-terlambat>Tamu datang terlambat</button>
        @endif
        @if ($bolehKelola && $buktiBerlaku)
            <button type="button" wire:click="kirimUlangBukti" wire:loading.attr="disabled" wire:target="kirimUlangBukti" class="{{ $tombolSekunder }}">Kirim ulang bukti</button>
        @endif
        @if ($waUlang && $r->customer?->phone)
            <a href="{{ $waUlang }}" target="_blank" rel="noopener" class="{{ $tombolSekunder }}">{{ $r->dpDibayar() > 0 ? 'Kirim ulang nota (WhatsApp)' : 'Kirim ulang konfirmasi (WhatsApp)' }}</a>
        @endif
        @if ($urlNota)
            <a href="{{ $urlNota }}" target="_blank" rel="noopener" class="{{ $tombolSekunder }}">Nota PDF</a>
        @endif
        @if ($bolehKelola && $bolehBatal)
            <button type="button" wire:click="mulai('batal')" @class([$tombolSekunder, '!text-status-dirty', '!border-status-dirty' => $aksi === 'batal'])>Batalkan</button>
        @endif
    </div>

    {{-- Formulir tindakan yang sedang dibuka --}}
    @if ($aksi !== '')
        <section wire:key="aksi-{{ $aksi }}-{{ $barisId }}" x-data x-init="$el.scrollIntoView({ block: 'nearest', behavior: 'smooth' })"
                 @class([$kartu, 'mb-5 scroll-mt-24 p-4 sm:p-5', '!border-[rgba(212,81,74,.4)]' => $aksi === 'batal']) aria-labelledby="judul-aksi" data-formulir-aksi="{{ $aksi }}">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h3 id="judul-aksi" @class([$judulKartu, '!text-status-dirty' => $aksi === 'batal'])>{{ $judulAksi }}</h3>
                <button type="button" wire:click="tutupAksi" class="flex h-8 w-8 flex-none items-center justify-center rounded-lg border-0 bg-transparent text-ink-500 hover:bg-cream-100 hover:text-ink-900 pointer-coarse:h-11 pointer-coarse:w-11" aria-label="Tutup formulir">
                    <x-staf.ikon nama="tutup" ukuran="16" />
                </button>
            </div>
            @if ($aksi === 'ubah-instansi')
                <livewire:staf.reservasi.ubah-instansi :reservasi="$r" :key="'ubah-instansi-'.$r->id" />
            @elseif ($aksi === 'ubah')
                <livewire:staf.reservasi.ubah-reservasi :reservasi="$r" :masuk-awal="$masukUbah" :key="'ubah-'.$r->id" />
            @elseif ($aksi === 'batal')
                <form wire:submit="simpanBatal" class="flex max-w-[560px] flex-col gap-3" novalidate>
                    <p class="m-0 text-[13px]">
                        @if ($r->dpDibayar() > 0 && ReservasiService::aturanInstansiBaru($r))
                            {{-- Instansi aturan baru: batal gratis sampai N × 24 jam sebelum jam check-in, sesudahnya uang muka hangus --}}
                            <span data-batal-instansi>{{ ReservasiService::teksBatalInstansi($r) }}</span>
                            Uang muka yang dikembalikan: <strong>{{ $rp($pengembalian) }}</strong>.
                        @elseif ($r->status === 'confirmed' && $r->dpDibayar() > 0)
                            Uang muka yang dikembalikan: <strong>{{ $rp($pengembalian) }}</strong>{{ $pengembalian > 0 ? '' : ' (uang muka tidak dikembalikan, batas pengembalian '.ReservasiService::teksWaktu(ReservasiService::batasPembatalan($r)).' sudah lewat)' }}.
                        @else
                            Belum ada uang muka yang dibayar.
                        @endif
                    </p>
                    <x-staf.isian nama="alasan" label="Alasan pembatalan" wajib><input type="text" wire:model="alasan" maxlength="200" placeholder="Contoh: tamu membatalkan lewat telepon" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('alasan')])></x-staf.isian>
                    @error('status')<p class="m-0 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
                    <div class="flex gap-2"><button class="h-10 rounded-lg border-0 bg-status-dirty px-4 text-[13px] font-semibold text-cream-50 hover:opacity-90">Batalkan reservasi</button><button type="button" wire:click="tutupAksi" class="{{ $tombolSekunder }}">Tidak</button></div>
                </form>
            @elseif ($aksi === 'perpanjang')
                <form wire:submit="simpanPerpanjang" class="grid max-w-[560px] gap-3 sm:grid-cols-[1fr_auto] sm:items-end" novalidate>
                    <x-staf.isian nama="keluar" label="Check-out baru" wajib><x-input-tanggal wire:model.live="keluar" :value="$keluar" :kelas-isian="$errors->has('keluar') ? 'is-invalid' : ''" label="Check-out baru" wajib /></x-staf.isian>
                    @unless ($tawaran)
                        <div class="flex gap-2"><button class="h-10 rounded-lg border-0 bg-clay-500 px-4 text-[13px] font-semibold text-cream-50 hover:bg-clay-600">Perpanjang</button><button type="button" wire:click="tutupAksi" class="{{ $tombolSekunder }}">Batal</button></div>
                        @error('kamar')<p class="m-0 text-xs font-medium text-status-dirty sm:col-span-2" data-error>{{ $message }}</p>@enderror
                        <p class="m-0 text-xs text-ink-500 sm:col-span-2">Malam tambahan memakai harga per malam yang sama.</p>
                    @endunless
                    {{-- Instansi Baru yang sudah check-in: perpanjangan tidak diblok, hanya diperingatkan --}}
                    @if ($barisAksi?->status === 'checked_in' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $keluar)
                        && ($peringatanBaru = ReservasiService::peringatanInstansiBaru($r, $barisAksi, \Carbon\CarbonImmutable::parse($keluar))))
                        <p class="m-0 rounded border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3 py-2 text-[13px] text-[#7A520C] sm:col-span-2" data-peringatan-instansi-baru>{{ $peringatanBaru }}</p>
                    @endif
                </form>

                {{-- Kamar sekarang sudah dipesan tamu lain pada tanggal tambahan: pindah ke kamar kosong lalu perpanjang --}}
                @if ($tawaran)
                    @php
                        $tglLengkap = fn ($t) => $t->translatedFormat('j M Y');
                        $bisaDipilih = $tawaran['kandidat']->where('status', 'available');
                        $batasKamar = $tawaran['dipesanMulai'] && $tawaran['dipesanMulai']->gt($tawaran['keluarLama']) ? $tawaran['dipesanMulai'] : null;
                    @endphp
                    <div class="mt-4 max-w-[720px] rounded-lg border border-[rgba(232,172,69,.5)] bg-[rgba(232,172,69,.08)] p-4" data-tawaran-pindah>
                        @if ($bisaDipilih->isEmpty())
                            <p class="m-0 text-[13px] font-semibold text-status-dirty" role="alert" data-tanpa-alternatif>Tidak ada kamar kosong sampai {{ $tglLengkap($tawaran['keluarBaru']) }}. Perpanjangan tidak bisa diproses.</p>
                            <p class="m-0 mt-1 text-[13px] text-ink-900">Kamar {{ $tawaran['nomor'] }} sudah dipesan mulai {{ $tglLengkap($tawaran['dipesanMulai']) }}.</p>
                            @if ($tawaran['kandidat']->isNotEmpty())
                                <p class="m-0 mt-1 text-xs text-ink-500">Kamar kosong yang belum siap: {{ $tawaran['kandidat']->pluck('room_number')->map(fn ($n) => 'Kamar '.$n)->join(', ') }}. Tamu bisa pindah setelah kamar itu Siap.</p>
                            @endif
                            <div class="mt-3 flex flex-wrap gap-2">
                                @if ($batasKamar)
                                    <button type="button" wire:click="pakaiBatasKamar" class="{{ $tombolSekunder }}" data-pakai-batas>Perpanjang sampai {{ $tglLengkap($batasKamar) }} saja (tetap di Kamar {{ $tawaran['nomor'] }})</button>
                                @endif
                                <button type="button" wire:click="tutupAksi" class="{{ $tombolSekunder }}">Tutup</button>
                            </div>
                        @else
                            <form wire:submit="simpanPindahPerpanjang" novalidate>
                                <p class="m-0 text-[13px] font-semibold text-ink-900" id="judul-tawaran">Kamar {{ $tawaran['nomor'] }} sudah dipesan mulai {{ $tglLengkap($tawaran['dipesanMulai']) }}. Pilih kamar lain untuk pindah dan perpanjang:</p>
                                <p class="m-0 mt-0.5 text-xs text-ink-500">Kamar kosong dari hari ini sampai {{ $tglLengkap($tawaran['keluarBaru']) }}. Hanya kamar yang sudah Siap ditampilkan karena tamu pindah sekarang.</p>
                                <div role="radiogroup" aria-labelledby="judul-tawaran" aria-required="true" class="mt-3 grid gap-1.5 sm:grid-cols-2">
                                    @foreach ($tawaran['kandidat'] as $x)
                                        <label wire:key="tawar-{{ $x->id }}" data-kamar-alternatif="{{ $x->room_number }}"
                                               @class(['flex min-w-0 items-start gap-2.5 rounded-lg border bg-white px-3 py-2.5 text-[13px]',
                                                   'cursor-pointer hover:border-clay-500',
                                                   'border-clay-500 ring-1 ring-clay-500' => (string) $x->id === $kamarBaru, 'border-cream-300' => (string) $x->id !== $kamarBaru])>
                                            <input type="radio" wire:model.live="kamarBaru" value="{{ $x->id }}" aria-required="true" class="mt-0.5 h-4 w-4 flex-none accent-clay-500">
                                            <span class="min-w-0 flex-1">
                                                <span class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5">
                                                    <span class="font-semibold">Kamar {{ $x->room_number }}</span>
                                                    @if ($x->room_type_id === $tawaran['tipeBaris'])<span class="wt-lencana bg-[rgba(92,158,103,.14)] text-[11px] text-[#3E7448]">Tipe sama</span>@endif
                                                </span>
                                                <span class="mt-0.5 block text-xs text-ink-500">{{ $namaTipe[$x->room_type_id] ?? '' }} · {{ Room::labelKasur($x->bed_type) }} · {{ $rp($tawaran['harga'][$x->room_type_id]) }}/malam</span>
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('kamarBaru')<p class="m-0 mt-2 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
                                @error('kamar_baru')<p class="m-0 mt-2 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                                @error('kamar')<p class="m-0 mt-2 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror

                                @if ($p = $tawaran['pratinjau'])
                                    <dl class="m-0 mt-3 grid gap-1 rounded-lg bg-white px-3 py-2.5 text-[13px]" data-pratinjau-pindah>
                                        <div class="font-semibold text-ink-900">Pindah ke Kamar {{ $p['nomor'] }} hari ini, menginap sampai {{ $tglLengkap($tawaran['keluarBaru']) }}</div>
                                        <div class="flex justify-between gap-3"><dt class="text-ink-500">Malam tambahan</dt><dd class="m-0 tabular-nums">{{ $tawaran['malamTambahan'] }} × {{ $rp($p['harga']) }} = {{ $rp($tawaran['malamTambahan'] * $p['harga']) }}</dd></div>
                                        <div class="flex justify-between gap-3"><dt class="text-ink-500">Perubahan total tagihan kamar</dt><dd class="m-0 font-semibold tabular-nums" data-selisih-pindah>{{ $p['selisih'] >= 0 ? '+' : '−' }}{{ $rp(abs($p['selisih'])) }}</dd></div>
                                        @unless ($p['tipeSama'])
                                            <div class="text-xs text-[#7A520C]">Tipe kamar berbeda: harga {{ $rp($p['harga']) }}/malam berlaku untuk malam di kamar baru.</div>
                                        @endunless
                                    </dl>
                                @endif
                                <div class="mt-3 flex flex-wrap gap-2">
                                    <button type="submit" wire:loading.attr="disabled" wire:target="simpanPindahPerpanjang" @disabled(! $tawaran['pratinjau'])
                                            class="h-10 rounded-lg border-0 bg-clay-500 px-4 text-[13px] font-semibold text-cream-50 hover:bg-clay-600 disabled:opacity-50" data-tombol-pindah-perpanjang>Pindah dan perpanjang</button>
                                    <button type="button" wire:click="tutupAksi" class="{{ $tombolSekunder }}">Batal</button>
                                </div>
                                <p class="m-0 mt-2 text-xs text-ink-500">Malam yang sudah berjalan tetap harga lama. Kamar {{ $tawaran['nomor'] }} menjadi kotor dan masuk antrean pembersihan.</p>
                            </form>
                        @endif
                    </div>
                @endif
            @elseif ($aksi === 'terlambat')
                <form wire:submit="simpanTerlambat" class="flex max-w-[560px] flex-col gap-3" novalidate>
                    @include('livewire.staf.partials.form-datang-terlambat', ['r' => $r])
                    <div class="flex gap-2"><button class="h-10 rounded-lg border-0 bg-clay-500 px-4 text-[13px] font-semibold text-cream-50 hover:bg-clay-600">Simpan perkiraan tiba</button><button type="button" wire:click="tutupAksi" class="{{ $tombolSekunder }}">Batal</button></div>
                </form>
            @elseif ($aksi === 'pindah')
                <form wire:submit="simpanPindah" class="flex max-w-[560px] flex-col gap-3" novalidate>
                    <x-staf.isian nama="kamarBaru" label="Pindah ke kamar (siap ditempati)" wajib>
                        <x-staf.pilih model="$wire.kamarBaru" label="Kamar tujuan" :galat="$errors->has('kamarBaru') ? 'true' : null"
                                      :pilihan="['' => 'Pilih kamar'] + $kamarPindah->mapWithKeys(fn ($x) => [$x->id => 'Kamar '.$x->room_number.' · '.($namaTipe[$x->room_type_id] ?? '').' · '.Room::labelKasur($x->bed_type)])->all()" wajib />
                        @if ($kasurPindah)
                            <span x-data="{ kasur: @js($kamarPindah->mapWithKeys(fn ($x) => [$x->id => $x->bed_type])) }" data-peringatan-kasur
                                  x-show="kasur[$wire.kamarBaru] && kasur[$wire.kamarBaru] !== @js($kasurPindah)" style="display: none"
                                  class="mt-1.5 flex rounded bg-[rgba(232,172,69,.14)] px-2.5 py-1.5 text-xs font-medium text-[#7A520C]" role="status">
                                Jenis kasur berbeda dari pesanan tamu ({{ Room::labelKasur($kasurPindah) }})
                            </span>
                            <span x-data="{ kurang: @js($kurangPindah) }" data-peringatan-kapasitas x-show="kurang[$wire.kamarBaru]" style="display: none"
                                  class="mt-1.5 flex rounded bg-[rgba(212,81,74,.1)] px-2.5 py-1.5 text-xs font-medium text-status-dirty" role="status">
                                Kamar ini menampung lebih sedikit tamu dari pesanan (pesanan: maks. {{ $barisAksi?->roomType->teksKapasitas($kasurPindah) }})
                            </span>
                        @endif
                    </x-staf.isian>
                    <x-staf.isian nama="alasan" label="Alasan (opsional)"><input type="text" wire:model="alasan" maxlength="150" placeholder="Contoh: AC kamar rusak" class="wt-input"></x-staf.isian>
                    @error('kamar')<p class="m-0 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
                    <div class="flex gap-2"><button class="h-10 rounded-lg border-0 bg-clay-500 px-4 text-[13px] font-semibold text-cream-50 hover:bg-clay-600">Pindahkan</button><button type="button" wire:click="tutupAksi" class="{{ $tombolSekunder }}">Batal</button></div>
                    <p class="m-0 text-xs text-ink-500">Harga dan potongan tetap sama. Kamar lama menjadi kotor dan masuk antrean pembersihan.</p>
                </form>
            @elseif ($aksi === 'lepas' && $barisAksi)
                {{-- Datang sebagian: kamar dilepas tanpa pengembalian dana; tagihannya menjadi porsi uang muka kamar itu --}}
                @php
                    $nLepas = ReservasiService::malamUangMukaInstansi();
                    $potongLepas = ReservasiService::aturanInstansiBaru($r) && $barisAksi->malam() > $nLepas;
                @endphp
                <form wire:submit="simpanLepas" class="flex max-w-[560px] flex-col gap-3" novalidate data-formulir-lepas>
                    <p class="m-0 text-[13px] font-semibold" data-isi-lepas>{{ \App\Support\KetentuanReservasi::ISI_LEPAS }}</p>
                    <p class="m-0 text-xs text-ink-500">
                        {{ ReservasiService::rentang($barisAksi->check_in_date, $barisAksi->check_out_date) }}, {{ $barisAksi->malam() }} malam.
                        {{ $potongLepas ? "Di nota, kamar ini dihitung {$nLepas} malam pertama saja." : 'Tagihan kamar ini di nota tetap.' }} Kamar lain tidak berubah.
                    </p>
                    <x-staf.isian nama="alasanLepas" label="Alasan" wajib>
                        <input type="text" wire:model="alasanLepas" maxlength="150" placeholder="Contoh: Kata PIC, Pak Budi batal" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('alasanLepas')])>
                    </x-staf.isian>
                    <div class="flex gap-2"><button class="h-10 rounded-lg border-0 bg-status-dirty px-4 text-[13px] font-semibold text-cream-50 hover:opacity-90">{{ \App\Support\KetentuanReservasi::TOMBOL_LEPAS }}</button><button type="button" wire:click="tutupAksi" class="{{ $tombolSekunder }}">Batal</button></div>
                </form>
            @elseif ($aksi === 'ganti' && $calonGanti)
                {{-- Manager: kamar setipe yang bebas untuk seluruh rentang baris (saran menyambung); tidak ada: upgrade, harga tetap --}}
                @php
                    $upgrade = $calonGanti['setipe']->isEmpty();
                    $daftarGanti = $upgrade ? $calonGanti['upgrade'] : $calonGanti['setipe'];
                @endphp
                <form wire:submit="simpanGanti" class="flex max-w-[560px] flex-col gap-3" novalidate data-formulir-ganti>
                    <p class="m-0 text-[13px] text-ink-500">Untuk {{ ReservasiService::rentang($barisAksi->check_in_date, $barisAksi->check_out_date) }}. Kamar bebas untuk seluruh rentang ini, yang menyambung dengan pesanan lain didahulukan.</p>
                    @if ($daftarGanti->isEmpty())
                        <p class="m-0 text-[13px] font-medium text-status-dirty" role="status">Tidak ada kamar {{ $barisAksi->roomType->name }} atau tipe yang lebih tinggi yang bebas untuk seluruh rentang ini.</p>
                    @else
                        @if ($upgrade)
                            <p class="m-0 rounded bg-[rgba(232,172,69,.14)] px-2.5 py-1.5 text-xs font-medium text-[#7A520C]" role="status" data-upgrade>Tidak ada kamar {{ $barisAksi->roomType->name }} yang bebas. Pilihan di bawah adalah tipe lebih tinggi: upgrade, harga tetap.</p>
                        @endif
                        <x-staf.isian nama="kamarPengganti" label="Kamar pengganti" wajib>
                            <x-staf.pilih model="$wire.kamarPengganti" label="Kamar pengganti" :galat="$errors->has('kamarPengganti') ? 'true' : null"
                                          :pilihan="['' => 'Pilih kamar'] + $daftarGanti->mapWithKeys(fn ($x) => [$x->id => 'Kamar '.$x->room_number.' · '.($namaTipe[$x->room_type_id] ?? '').' · '.Room::labelKasur($x->bed_type).($upgrade ? ' (upgrade, harga tetap)' : '').($x->menyambung ? ' · Menyambung' : '')])->all()" wajib />
                        </x-staf.isian>
                    @endif
                    <div class="flex gap-2"><button class="h-10 rounded-lg border-0 bg-clay-500 px-4 text-[13px] font-semibold text-cream-50 hover:bg-clay-600" @disabled($daftarGanti->isEmpty())>Ganti kamar</button><button type="button" wire:click="tutupAksi" class="{{ $tombolSekunder }}">Batal</button></div>
                </form>
            @endif
        </section>
    @endif

    <div class="grid min-w-0 gap-5 lg:grid-cols-[minmax(0,1fr)_340px] lg:items-start">
        {{-- Kolom kiri: data reservasi, profil pemesan, kamar --}}
        <div class="flex min-w-0 flex-col gap-5">
            <section class="{{ $kartu }} p-4 sm:p-5" aria-labelledby="judul-info-rsv">
                <h3 id="judul-info-rsv" class="{{ $judulKartu }} mb-3">Data reservasi</h3>
                <dl class="m-0 grid grid-cols-2 gap-x-6 gap-y-3 text-[13px] sm:grid-cols-4">
                    {{-- Waktu aktual bila sudah ada; selain itu tanggal rencana. Lama = malam yang dipesan (ditagih). --}}
                    @php $inAktual = $r->checkInAktual(); $outAktual = $r->checkOutAktual(); @endphp
                    <div><dt class="wt-field-label">Check-in</dt><dd class="m-0 mt-1" data-check-in-aktual="{{ $inAktual ? 1 : 0 }}">{{ $inAktual ? $inAktual->translatedFormat('D, j M Y').' · '.$inAktual->format('H.i') : ($m?->translatedFormat('D, j M Y') ?? '—') }}</dd></div>
                    <div><dt class="wt-field-label">Check-out</dt><dd class="m-0 mt-1" data-check-out-aktual="{{ $outAktual ? 1 : 0 }}">{{ $outAktual ? $outAktual->translatedFormat('D, j M Y').' · '.$outAktual->format('H.i') : ($k?->translatedFormat('D, j M Y') ?? '—') }}</dd></div>
                    <div><dt class="wt-field-label">Lama</dt><dd class="m-0 mt-1">{{ $m && $k ? $m->diffInDays($k).' malam' : '—' }}
                        @if ($r->keluarLebihAwal())<span class="mt-0.5 block text-[12px] text-ink-500" data-keluar-lebih-awal>(keluar lebih awal, rencana s.d. {{ $k->translatedFormat('j M Y') }})</span>@endif</dd></div>
                    <div><dt class="wt-field-label">Token tamu</dt><dd class="m-0 mt-1 font-semibold tabular-nums tracking-[.06em]">{{ $r->token() ?: '—' }}</dd></div>
                    @if ($r->request)
                        <div class="col-span-2"><dt class="wt-field-label">Kegiatan</dt><dd class="m-0 mt-1">{{ $r->request->event_name ?: '—' }} · {{ $r->request->room_count }} kamar diajukan</dd></div>
                    @endif
                    @if ($susulan && ($telat = $r->datangTerlambat()))
                        <div class="col-span-2 sm:col-span-4" data-datang-terlambat><dt class="wt-field-label">Peserta menyusul</dt>
                            <dd class="m-0 mt-1"><span class="wt-lencana bg-[rgba(232,172,69,.18)] text-[#7A520C]">{{ ReservasiService::lencanaTerlambat($r) }}</span>
                                <span class="text-ink-500">· kamar yang belum check-in ditahan sampai tanggal check-out{{ $telat['catatan'] ? ' · '.$telat['catatan'] : '' }}</span></dd></div>
                    @endif
                    @if ($r->status === 'confirmed' && ($telat = $r->datangTerlambat()))
                        <div class="col-span-2 sm:col-span-4" data-datang-terlambat><dt class="wt-field-label">Datang terlambat</dt>
                            <dd class="m-0 mt-1"><span class="wt-lencana bg-[rgba(232,172,69,.18)] text-[#7A520C]">{{ ReservasiService::lencanaTerlambat($r) }}</span>
                                <span class="text-ink-500">· ditunggu sampai {{ ReservasiService::batasTidakDatang($r)?->translatedFormat('j M Y, H.i') }} WITA{{ $telat['catatan'] ? ' · '.$telat['catatan'] : '' }}</span></dd></div>
                    @endif
                    @if ($r->status === 'cancelled' && ($alasanBatal = $r->logs->where('event_type', 'status_change')->where('status', 'cancelled')->sortByDesc('id')->first()?->note))
                        <div class="col-span-2 sm:col-span-4" data-alasan-batal><dt class="wt-field-label">Alasan pembatalan</dt><dd class="m-0 mt-1">{{ $alasanBatal }}</dd></div>
                    @endif
                    @if ($r->status === 'pending_payment')
                        <div class="col-span-2"><dt class="wt-field-label">Batas bayar uang muka</dt><dd class="m-0 mt-1">{{ $r->dp_due_at?->translatedFormat('j M Y, H.i') }} WITA</dd></div>
                    @endif
                    @if ($r->id_card_held)
                        <div class="col-span-2"><dt class="wt-field-label">KTP ditahan</dt><dd class="m-0 mt-1">{{ $r->id_card_holder_name }}</dd></div>
                    @endif
                    @if ($bagiTamu = $r->catatanPembagian())
                        <div class="col-span-2 sm:col-span-4" data-pembagian-tamu><dt class="wt-field-label">Pembagian tamu</dt><dd class="m-0 mt-1">{{ $bagiTamu }}</dd></div>
                    @endif
                    @if ($peserta = $r->pesertaInstansi())
                        <div data-peserta-instansi><dt class="wt-field-label">Peserta</dt><dd class="m-0 mt-1">{{ $peserta }} orang</dd></div>
                    @endif
                    @if (($catatanTamu = $r->catatanTamu(tanpaInstansi: false)) !== '')
                        <div class="col-span-2 sm:col-span-4"><dt class="wt-field-label">Permintaan / catatan</dt><dd class="m-0 mt-1 whitespace-pre-line">{{ $catatanTamu }}</dd></div>
                    @endif
                </dl>
            </section>

            @if ($profilPemesan)
                <div>@include('livewire.staf.partials.kartu-profil-pelanggan', $profilPemesan)</div>
            @elseif ($profilInstansi)
                <div>@include('livewire.staf.partials.kartu-profil-instansi', $profilInstansi)</div>
            @endif

            {{-- Kamar --}}
            <section class="{{ $kartu }}" aria-labelledby="judul-kamar-rsv">
                <h3 id="judul-kamar-rsv" class="{{ $judulKartu }} border-b border-cream-300 px-4 py-3 sm:px-5">Kamar</h3>
                @if ($kamar->isEmpty())
                    <p class="m-0 px-4 py-4 text-[13px] text-ink-500 sm:px-5">Belum ada kamar. Kamar ditetapkan Manager saat menyetujui pengajuan.</p>
                @else
                    @foreach ($kamar as $b)
                        <div wire:key="baris-{{ $b->id }}" @class(['flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-cream-200 px-4 py-3 text-[13px] first-of-type:border-t-0 sm:px-5', 'opacity-60' => in_array($b->status, ['moved', 'cancelled'], true)])>
                            <div class="min-w-[160px] flex-1">
                                <div class="font-semibold">{{ $b->room ? 'Kamar '.$b->room->room_number : 'Belum ditetapkan' }} · {{ $b->roomType->name }}{{ $b->room ? ' · '.$b->room->bedTypeLabel() : '' }}</div>
                                <div class="text-[12px] text-ink-500">
                                    {{ ReservasiService::rentang($b->check_in_date, $b->check_out_date) }} · {{ $b->malam() }} malam · {{ $rp($b->price_per_night) }}/malam
                                    @if ($b->potongan() > 0) · potongan {{ $rp($b->potongan()) }} @endif
                                </div>
                                @if ($t = TambahanKamar::teks($b))
                                    <div class="mt-0.5 text-[12px] font-medium text-clay-600" data-tambahan-detail>+ {{ $t }}</div>
                                @endif
                            </div>
                            {{-- Manager: instansi Baru yang menginap melewati batas malam (perpanjangan saat menginap tidak diblok) --}}
                            @if ($bolehGanti && $b->status === 'checked_in' && $r->institution?->perluVerifikasiUntuk($b->malam(), $r->customer))
                                <span class="wt-lencana bg-[rgba(232,172,69,.2)] text-[#7A520C]" title="{{ ReservasiService::peringatanInstansiBaru($r) }}" data-peringatan-instansi-baru>Instansi Baru, lebih dari {{ \App\Models\Institution::batasMalamBaru() }} malam</span>
                            @endif
                            @if (in_array($b->id, $perluPengganti, true))
                                <span class="wt-lencana bg-[rgba(212,81,74,.12)] text-status-dirty" data-perlu-pengganti>Perlu kamar pengganti</span>
                            @endif
                            @if (in_array($b->id, $belumCheckIn, true))
                                <span class="wt-lencana bg-[rgba(212,81,74,.12)] text-status-dirty" data-baris-belum-check-in>Belum check-in</span>
                            @endif
                            <span class="wt-lencana wt-lencana-netral">{{ $b->dilepas() ? 'Dilepas' : (ReservationRoom::STATUS[$b->status] ?? $b->status) }}</span>
                            @if ($bolehLepas && $b->status === 'booked')
                                <button type="button" wire:click="mulaiLepas({{ $b->id }})" class="wt-btn-sm" data-tombol-lepas-kamar>Lepas kamar</button>
                            @endif
                            @if ($bolehGanti && $b->status === 'booked' && $b->room_id && in_array($r->status, SaranKamar::STATUS_DITETAPKAN, true))
                                <button type="button" wire:click="mulaiGanti({{ $b->id }})" class="wt-btn-sm" data-tombol-ganti-kamar>Ganti kamar</button>
                            @endif
                            @if ($bolehKelola && $b->status === 'checked_in')
                                <div class="flex gap-1.5">
                                    <button type="button" wire:click="mulai('perpanjang', {{ $b->id }})" class="wt-btn-sm">Perpanjang</button>
                                    <button type="button" wire:click="mulai('pindah', {{ $b->id }})" class="wt-btn-sm">Pindah kamar</button>
                                </div>
                            @endif
                        </div>
                    @endforeach
                @endif
            </section>
        </div>

        {{-- Kolom kanan: tagihan; selama menginap tampil tagihan sementara (kamar, layanan tagihan kamar, terlambat) --}}
        <aside class="min-w-0 lg:sticky lg:top-4 lg:col-start-2 lg:row-span-2 lg:row-start-1" aria-labelledby="judul-tagihan-rsv">
            <section class="{{ $kartu }}" data-tagihan-reservasi>
                <h3 id="judul-tagihan-rsv" class="{{ $judulKartu }} border-b border-cream-300 px-4 py-3">{{ $folio ? 'Tagihan sementara' : 'Tagihan' }}</h3>
                @if ($folio)
                    <x-tagihan-sementara :folio="$folio" :staf="true" />
                @elseif ($nota)
                    {{-- Total, sudah dibayar (hijau, dikurangkan), bilah persen terbayar, lalu kotak Sisa (kuning) atau Lunas (hijau) --}}
                    @php
                        $totalNota = (float) $nota->total_amount;
                        $bayarNota = (float) $nota->paid_amount;
                        $sisaNota = max(0, $totalNota - $bayarNota);
                        $persenBayar = $totalNota > 0 ? (int) min(100, round($bayarNota / $totalNota * 100)) : 0;
                    @endphp
                    <div class="px-4 py-4 text-[13px]">
                        <dl class="m-0 flex flex-col gap-2.5">
                            <div class="flex items-baseline justify-between gap-3">
                                <dt class="text-ink-500">Total nota<span class="block text-[11px] tabular-nums">{{ $nota->invoice_number }}</span></dt>
                                <dd class="m-0 font-semibold tabular-nums text-ink-900">{{ $rp($totalNota) }}</dd>
                            </div>
                            <div class="flex items-baseline justify-between gap-3" data-sudah-dibayar>
                                <dt class="text-ink-500">
                                    Sudah dibayar
                                    @if ($r->dp_amount_required)<span class="block text-[11px]">uang muka {{ $rp($r->dp_amount_required) }}</span>@endif
                                </dt>
                                <dd @class(['m-0 font-semibold tabular-nums', 'text-status-available' => $bayarNota > 0, 'text-ink-500' => $bayarNota <= 0])>{{ $bayarNota > 0 ? '-' : '' }}{{ $rp($bayarNota) }}</dd>
                            </div>
                        </dl>
                        <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-cream-200" role="progressbar" aria-label="Persen terbayar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $persenBayar }}">
                            <div class="h-full rounded-full bg-status-available" style="width: {{ $persenBayar }}%"></div>
                        </div>
                        <p class="m-0 mt-1 text-[11px] text-ink-500">{{ $persenBayar }}% terbayar</p>
                        @if ($sisaNota > 0)
                            <div class="mt-3 flex items-center justify-between gap-3 rounded-lg border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3 py-2.5" data-sisa-tagihan>
                                <span class="font-semibold text-[#7A520C]">Sisa</span>
                                <span class="font-display text-[17px] font-bold tabular-nums text-[#7A520C]">{{ $rp($sisaNota) }}</span>
                            </div>
                        @else
                            <div class="mt-3 flex items-center justify-between gap-3 rounded-lg border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.08)] px-3 py-2.5" data-sisa-tagihan>
                                <span class="font-semibold text-status-available">Lunas</span>
                                <span class="font-display text-[17px] font-bold tabular-nums text-status-available">{{ $rp(0) }}</span>
                            </div>
                        @endif
                    </div>
                @else
                    <p class="m-0 px-4 py-4 text-[13px] text-ink-500">Belum ada nota.</p>
                @endif
                @if ($r->wajibLunasSebelumCheckIn())
                    {{-- Walk-in perorangan (Reservation::wajibLunasSebelumCheckIn): biaya kamar dibayar di muka sebelum check-in --}}
                    @php $belumLunasWalkIn = $r->status === 'confirmed' ? app(\App\Services\Reservasi\FolioService::class)->belumLunasCheckIn($r) : 0; @endphp
                    <p class="m-0 border-t border-cream-300 px-4 py-3 text-[12px] text-ink-500" data-walk-in-di-muka>
                        Walk-in: biaya kamar dibayar di muka.
                        @if ($belumLunasWalkIn > 0)
                            <span class="font-semibold text-[#7A520C]">Belum lunas {{ $rp($belumLunasWalkIn) }}, dilunasi sebelum check-in.</span>
                        @endif
                    </p>
                @endif
                @if ($periode->isNotEmpty())
                    <div class="border-t border-cream-300 p-4">
                        <x-daftar-nota-periode :periode="$periode" />
                    </div>
                @endif
            </section>
        </aside>

        {{-- Riwayat --}}
        <section class="{{ $kartu }} lg:col-start-1" aria-labelledby="judul-riwayat-rsv">
            <h3 id="judul-riwayat-rsv" class="{{ $judulKartu }} border-b border-cream-300 px-4 py-3 sm:px-5">Riwayat</h3>
            <ol class="m-0 flex list-none flex-col px-4 py-0 sm:px-5">
                @foreach ($r->logs->sortByDesc(fn ($l) => [$l->changed_at, $l->id]) as $log)
                    <li wire:key="log-{{ $log->id }}" class="border-t border-cream-200 py-2.5 text-[13px] first:border-t-0">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                            <span class="font-semibold">{{ $log->event_type === 'status_change' ? ($log->status ? (Reservation::STATUS[$log->status] ?? $log->status) : 'Catatan') : ReservationLog::EVENT[$log->event_type] }}</span>
                            <span class="text-[12px] tabular-nums text-ink-500">{{ $log->changed_at->translatedFormat('d M Y, H.i') }}</span>
                        </div>
                        <div class="text-[12px] text-ink-500">oleh {{ $log->changedBy?->name ?? 'Sistem atau tamu' }}</div>
                        @if ($log->note)<div class="mt-0.5 text-[12px] text-ink-900">{{ $log->note }}</div>@endif
                    </li>
                @endforeach
            </ol>
        </section>
    </div>
</div>
