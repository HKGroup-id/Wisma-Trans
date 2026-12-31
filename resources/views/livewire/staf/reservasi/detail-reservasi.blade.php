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
    $kartu = 'min-w-0 rounded-[20px] border border-cream-300 bg-cream-50 shadow-wt-xs';
    $judulKartu = 'm-0 font-display text-[15px] font-extrabold normal-case tracking-normal text-ink-900';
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

    {{-- Kepala: kode + status, nama · HP · saluran; tindakan di kanan (sm+) atau di bawah (HP: tombol utama selebar penuh, lainnya 2 kolom) --}}
    @php
        $ikonTombol = 'flex-none';
        $tombolUtama = 'inline-flex h-10 items-center justify-center gap-1.5 whitespace-nowrap rounded-xl border border-clay-500 bg-clay-500 px-4 text-[13px] font-semibold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline max-sm:order-first max-sm:col-span-2';
        $tombolAksi = 'inline-flex min-h-10 min-w-0 items-center justify-center gap-1.5 rounded-xl border border-cream-300 bg-cream-50 px-3 py-1.5 text-center text-[13px] font-semibold leading-tight text-brown-800 hover:bg-cream-100 hover:text-brown-800 hover:no-underline disabled:opacity-60 sm:h-10 sm:whitespace-nowrap sm:px-3.5';
    @endphp
    <div class="mb-5 flex min-w-0 flex-col gap-3 sm:flex-row sm:items-start sm:justify-between sm:gap-5">
        <div class="min-w-0 sm:flex-1">
            <h2 class="m-0 flex flex-wrap items-center gap-x-3 gap-y-1.5 font-display text-[22px] font-extrabold normal-case leading-tight tracking-normal text-ink-900 sm:text-[26px]">
                <span class="tabular-nums">{{ $r->reservation_code }}</span>
                <x-staf.status-reservasi :status="$r->status" class="font-sans" />
            </h2>
            <p class="m-0 mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-ink-500">
                <span class="font-bold text-ink-900">{{ $r->customer?->full_name }}</span>
                @if ($r->institution)<span aria-hidden="true">·</span><span>{{ $r->institution->name }}</span>@endif
                @if ($r->customer?->phone)<span aria-hidden="true">·</span><span class="tabular-nums">{{ $r->customer->phone }}</span>@endif
                <x-staf.jenis-reservasi :reservasi="$r" />
            </p>
            @if ($belumCheckIn)
                <span class="wt-lencana mt-2 h-auto whitespace-normal bg-[rgba(212,81,74,.12)] py-1 text-left text-[13px] text-status-dirty" data-lencana-belum-check-in>{{ ReservasiService::lencanaBelumCheckIn($r) }}</span>
            @endif
        </div>

        {{-- Tindakan: tombol utama (latar clay) paling kanan di sm+, paling atas di HP --}}
        <div class="grid min-w-0 grid-cols-2 gap-2 sm:flex sm:max-w-[64%] sm:flex-none sm:flex-wrap sm:justify-end" data-aksi-reservasi>
            @if ($r->status === 'waiting_approval')
                <a href="{{ route('staf.pengajuan-instansi') }}" class="{{ $tombolAksi }}"><x-staf.ikon nama="tautan-keluar" ukuran="15" class="{{ $ikonTombol }}" />Buka pengajuan instansi</a>
            @endif
            @if ($bolehUbah && $ubahInstansi && ($bolehKelola || $bolehUbahInstansi))
                {{-- Instansi aturan baru: hanya Manager; FO mendapat pesan "Perubahan reservasi instansi hanya bisa dilakukan Manager." --}}
                <button type="button" wire:click="mulaiUbahInstansi" @class([$tombolAksi, '!border-clay-500 !bg-cream-100' => $aksi === 'ubah-instansi']) data-tombol-ubah data-tombol-ubah-instansi><x-staf.ikon nama="pengaturan" ukuran="15" class="{{ $ikonTombol }}" />Ubah reservasi</button>
            @elseif ($bolehKelola && $bolehUbah)
                <button type="button" wire:click="mulai('ubah')" @class([$tombolAksi, '!border-clay-500 !bg-cream-100' => $aksi === 'ubah']) data-tombol-ubah><x-staf.ikon nama="pengaturan" ukuran="15" class="{{ $ikonTombol }}" />Ubah reservasi</button>
            @endif
            @if ($bolehKelola && $bolehTerlambat)
                <button type="button" wire:click="mulai('terlambat')" @class([$tombolAksi, '!border-clay-500 !bg-cream-100' => $aksi === 'terlambat']) data-tombol-terlambat><x-staf.ikon nama="jam" ukuran="15" class="{{ $ikonTombol }}" />Tamu datang terlambat</button>
            @endif
            @if ($bolehKelola && $buktiBerlaku)
                <button type="button" wire:click="kirimUlangBukti" wire:loading.attr="disabled" wire:target="kirimUlangBukti" class="{{ $tombolAksi }}"><x-staf.ikon nama="reservasi" ukuran="15" class="{{ $ikonTombol }}" />Kirim ulang bukti</button>
            @endif
            @if ($waUlang && $r->customer?->phone)
                <a href="{{ $waUlang }}" target="_blank" rel="noopener" class="{{ $tombolAksi }}"><x-staf.ikon nama="tautan-keluar" ukuran="15" class="{{ $ikonTombol }}" />{{ $r->dpDibayar() > 0 ? 'Kirim ulang nota (WhatsApp)' : 'Kirim ulang konfirmasi (WhatsApp)' }}</a>
            @endif
            @if ($urlNota)
                <a href="{{ $urlNota }}" target="_blank" rel="noopener" class="{{ $tombolAksi }}"><x-staf.ikon nama="keuangan" ukuran="15" class="{{ $ikonTombol }}" />Nota PDF</a>
            @endif
            @if ($bolehKelola && $bolehBatal)
                <button type="button" wire:click="mulai('batal')" @class([$tombolAksi, '!text-status-dirty', '!border-status-dirty' => $aksi === 'batal'])><x-staf.ikon nama="tutup" ukuran="15" class="{{ $ikonTombol }}" />Batalkan</button>
            @endif
            @if ($r->status === 'confirmed' && $m && ! $m->isFuture() && $bolehKelola)
                {{-- Reservasi instansi check-in lewat kode bukti pemesanan --}}
                <a href="{{ route('staf.check-in', $buktiBerlaku ? ['kode' => $r->reservation_code] : ['cari' => $r->reservation_code]) }}" class="{{ $tombolUtama }}"><x-staf.ikon :nama="$buktiBerlaku ? 'centang' : 'kamar'" ukuran="15" class="{{ $ikonTombol }}" />{{ $buktiBerlaku ? 'Verifikasi bukti' : 'Check-in' }}</a>
            @endif
            @if ($susulan && $bolehKelola)
                <a href="{{ route('staf.check-in', ['cari' => $r->reservation_code]) }}" class="{{ $tombolUtama }}" data-tombol-check-in-susulan><x-staf.ikon nama="kamar" ukuran="15" class="{{ $ikonTombol }}" />Check-in susulan</a>
            @endif
            @if ($r->status === 'checked_in')
                <a href="{{ route('staf.check-out.proses', ['kode' => $r->reservation_code]) }}" wire:navigate class="{{ $tombolUtama }}"><x-staf.ikon nama="keluar" ukuran="15" class="{{ $ikonTombol }}" />Check-out</a>
            @endif
        </div>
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
                    <p class="m-0 text-[12px] sm:text-[13px] text-ink-500">Untuk {{ ReservasiService::rentang($barisAksi->check_in_date, $barisAksi->check_out_date) }}. Kamar bebas untuk seluruh rentang ini, yang menyambung dengan pesanan lain didahulukan.</p>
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

    {{-- HP: Tagihan → Data reservasi → Pemesan → Kamar → Riwayat. lg+: kiri Data reservasi, Kamar, Riwayat; kanan Tagihan lalu Pemesan. --}}
    @php
        $inAktual = $r->checkInAktual();
        $outAktual = $r->checkOutAktual();
        $kodeTipe = \App\Models\RoomType::pluck('code', 'id');
        $kodeTipeNama = \App\Models\RoomType::pluck('code', 'name');
        $lencanaKode = 'inline-flex flex-none items-center rounded-md bg-[#E2CDB4] px-1.5 py-px text-[10.5px] font-extrabold uppercase leading-tight tracking-[.04em] text-[#6E4A2E]';
        // Pembagian tamu dari teks log ("Kamar 1 Family Room · King Bed: 2 dewasa 2 anak; ..."); format lain tampil apa adanya
        $bagiTamu = $r->catatanPembagian();
        $bagiBaris = null;
        if ($bagiTamu) {
            $bagiBaris = collect(explode('; ', $bagiTamu))->map(fn ($s) => preg_match('/^Kamar (\d+) (.+?) · (.+?): (.+)$/u', trim($s), $mm)
                ? ['no' => $mm[1], 'tipe' => $mm[2], 'kasur' => $mm[3], 'tamu' => $mm[4], 'kode' => $kodeTipeNama[$mm[2]] ?? null] : null);
            if ($bagiBaris->contains(null)) {
                $bagiBaris = null;
            }
        }
        // Satu sisi kotak tanggal: tanggal (HP tanpa nama hari), baris kecil "Rab · 14.00" (HP) atau "14.00" (sm+)
        $sisiTanggal = fn ($tgl, $jam) => $tgl ? [
            'hp' => $tgl->translatedFormat('j M Y'), 'lebar' => $tgl->translatedFormat('D, j M Y'), 'hari' => $tgl->translatedFormat('D'), 'jam' => $jam,
        ] : null;
        $tglMasuk = $sisiTanggal($inAktual ?? $m, $inAktual ? $inAktual->format('H.i') : ReservasiService::jamCheckIn());
        $tglKeluar = $sisiTanggal($outAktual ?? $k, $outAktual ? $outAktual->format('H.i') : ReservasiService::jamCheckOut());
        $malamRsv = $m && $k ? $m->diffInDays($k) : null;
        $jumlahKamar = $kamar->reject(fn ($b) => in_array($b->status, ['moved', 'cancelled'], true))->count();
        // Titik warna riwayat dan lencana status kamar (warna sama dengan lencana status reservasi)
        $warnaStatus = fn (?string $s) => match ($s) {
            'pending_payment', 'waiting_approval' => 'bg-[#E8AC45]',
            'confirmed' => 'bg-[#2a78d6]',
            'checked_in' => 'bg-status-available',
            'checked_out' => 'bg-ink-500',
            'cancelled', 'rejected', 'no_show' => 'bg-status-dirty',
            default => 'bg-cream-400',
        };
        // Folio: "Laundry ORD/... (2,5 kg)" menjadi nama singkat + nomor pesanan
        $pisahPesanan = fn (string $d) => preg_match('/^(Laundry|Makanan) (\S+) \((.+)\)$/u', $d, $mm) ? ['nama' => $mm[1].' · '.$mm[3], 'kode' => $mm[2]] : ['nama' => $d, 'kode' => null];
    @endphp
    <div class="grid min-w-0 gap-5 lg:grid-cols-[minmax(0,1fr)_360px] lg:items-start">
        {{-- Kolom kanan (lg): Tagihan lalu Pemesan; di HP isinya ikut urutan halaman --}}
        <aside class="min-w-0 max-lg:contents lg:sticky lg:top-4 lg:col-start-2 lg:row-span-3 lg:row-start-1 lg:flex lg:flex-col lg:gap-5" aria-label="Tagihan dan pemesan">
            {{-- Tagihan; selama menginap tampil tagihan sementara (kamar, layanan tagihan kamar, terlambat) --}}
            @php
                $sisaKepala = null;
                if ($folio) {
                    $keadaan = 'sementara';
                    $sisaKepala = $folio['sisa'];
                } elseif ($nota) {
                    $totalNota = (float) $nota->total_amount;
                    $bayarNota = (float) $nota->paid_amount;
                    $sisaNota = max(0, $totalNota - $bayarNota);
                    $persenBayar = $totalNota > 0 ? (int) min(100, round($bayarNota / $totalNota * 100)) : 0;
                    $keadaan = $sisaNota > 0 ? 'sisa' : 'lunas';
                    $sisaKepala = $sisaNota;
                } else {
                    $keadaan = 'kosong';
                }
            @endphp
            <section class="{{ $kartu }} order-1 overflow-hidden lg:order-none" aria-labelledby="judul-tagihan-rsv" data-tagihan-reservasi>
                @if ($keadaan === 'lunas')
                    <div class="flex items-center gap-3 border-b border-[rgba(92,158,103,.3)] bg-[rgba(92,158,103,.1)] px-4 py-3.5" data-kepala-tagihan="lunas">
                        <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-status-available text-cream-50" aria-hidden="true"><x-staf.ikon nama="centang" ukuran="17" /></span>
                        <div class="min-w-0 flex-1">
                            <h3 id="judul-tagihan-rsv" class="{{ $judulKartu }} !text-[13px] !text-status-available">Tagihan lunas</h3>
                            <div class="font-display text-[20px] font-extrabold leading-tight tabular-nums text-ink-900">{{ $rp($totalNota) }}</div>
                        </div>
                        <span class="flex-none text-right text-[11px] tabular-nums text-ink-500">{{ $nota->invoice_number }}</span>
                    </div>
                @elseif ($keadaan === 'sementara' || $keadaan === 'sisa')
                    <div class="flex items-center gap-3 border-b border-[rgba(232,172,69,.4)] bg-[rgba(232,172,69,.13)] px-4 py-3.5" data-kepala-tagihan="{{ $keadaan }}">
                        <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-[#E8AC45] text-cream-50" aria-hidden="true"><x-staf.ikon nama="jam" ukuran="17" /></span>
                        <div class="min-w-0 flex-1">
                            <h3 id="judul-tagihan-rsv" class="{{ $judulKartu }} !text-[13px] !text-[#7A520C]">{{ $keadaan === 'sementara' ? 'Tagihan sementara · sisa' : 'Sisa tagihan' }}</h3>
                            <div class="font-display text-[20px] font-extrabold leading-tight tabular-nums text-ink-900">{{ $rp($sisaKepala) }}</div>
                        </div>
                        @if ($keadaan === 'sisa')
                            <span class="flex-none text-right text-[11px] tabular-nums text-ink-500">{{ $nota->invoice_number }}</span>
                        @endif
                    </div>
                @else
                    <h3 id="judul-tagihan-rsv" class="{{ $judulKartu }} border-b border-cream-300 px-4 py-3">Tagihan</h3>
                @endif

                @if ($folio)
                    @php
                        $terpisah = $folio['nota']->has('service');
                        $kelompokFolio = ['Kamar' => $folio['kamar'], 'Layanan ditagihkan ke kamar' => $folio['layanan'], 'Terlambat check-out' => $folio['terlambat']];
                    @endphp
                    <div class="text-[13px]" data-tagihan-sementara>
                        @foreach ($kelompokFolio as $judul => $barisFolio)
                            @continue($barisFolio->isEmpty())
                            <div class="border-b border-cream-300 px-4 pb-2 pt-3">
                                <div class="mb-1 flex items-baseline justify-between gap-3 text-[10px] font-bold uppercase tracking-[.1em] text-ink-500">
                                    <span>{{ $judul }}@if ($terpisah && $judul === 'Layanan ditagihkan ke kamar')<span class="ml-1 normal-case tracking-normal">· nota layanan terpisah</span>@endif</span>
                                    <span class="flex-none text-[11px] tabular-nums tracking-normal text-ink-900">{{ $rp($barisFolio->reject(fn ($b) => $b['bebas'] ?? false)->sum('subtotal')) }}</span>
                                </div>
                                <ul class="m-0 list-none p-0">
                                    @foreach ($barisFolio as $b)
                                        @php
                                            $nm = $pisahPesanan($b['deskripsi']);
                                            $pesananBatal = ($b['perkiraan'] ?? false) ? ($laundryBatal[$b['deskripsi']] ?? null) : null;
                                        @endphp
                                        <li class="flex items-start justify-between gap-3 border-t border-cream-200 py-2 first:border-t-0" data-baris-folio>
                                            <div class="min-w-0">
                                                <div @class(['text-[13.5px] font-semibold leading-snug text-ink-900', 'line-through !text-ink-500' => $b['bebas'] ?? false])>{{ $nm['nama'] }}</div>
                                                @if ($nm['kode'])
                                                    <div class="text-[11px] tabular-nums text-ink-500">{{ $nm['kode'] }}</div>
                                                @endif
                                                @if (($b['bebas'] ?? false) || ($b['perkiraan'] ?? false) || (($b['baru'] ?? false) && ! ($b['bebas'] ?? false)))
                                                    <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1">
                                                        @if ($b['bebas'] ?? false)
                                                            <span class="inline-flex h-5 items-center rounded-full bg-[rgba(92,158,103,.14)] px-2 text-[11px] font-semibold text-status-available">Dibebaskan</span>
                                                        @elseif ($b['perkiraan'] ?? false)
                                                            <span class="inline-flex h-5 items-center rounded-full bg-[rgba(232,172,69,.2)] px-2 text-[11px] font-semibold text-[#7A520C]" data-perkiraan>Perkiraan, belum ditimbang</span>
                                                            @if ($pesananBatal)
                                                                <button type="button" wire:click="mulaiBatalLaundry({{ $pesananBatal->id }})" class="relative border-0 bg-transparent p-0 text-[12px] font-bold text-status-dirty before:absolute before:-inset-x-2 before:-inset-y-3 before:content-[''] hover:underline" data-batal-laundry="{{ $pesananBatal->order_code }}">Batalkan</button>
                                                            @endif
                                                        @elseif ($b['baru'] ?? false)
                                                            <span class="inline-flex h-5 items-center rounded-full bg-cream-200 px-2 text-[11px] font-semibold text-ink-500">Masuk nota saat check-out</span>
                                                        @endif
                                                    </div>
                                                @endif
                                            </div>
                                            <span class="flex-none pt-px font-semibold tabular-nums text-ink-900">{{ $rp($b['subtotal']) }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                        @if ($folio['periode']->isNotEmpty())
                            {{-- Menginap panjang instansi: malam yang sudah ditagih per periode tidak dihitung lagi di sini --}}
                            <div class="border-b border-cream-300 px-4 py-2.5 text-[12px] text-ink-500" data-periode>
                                Sudah ditagihkan per periode:
                                {{ $folio['periode']->map(fn ($p) => $p['nomor'].' ('.$p['mulai']->translatedFormat('j M').' – '.$p['akhir']->translatedFormat('j M').', '.$rp($p['total']).')')->join('; ') }}
                            </div>
                        @endif
                        <dl class="m-0 grid gap-1.5 px-4 py-3">
                            @if ($folio['nota']->sum('diskon') > 0)
                                <div class="flex justify-between gap-3"><dt class="text-ink-500">Potongan</dt><dd class="m-0 tabular-nums">−{{ $rp($folio['nota']->sum('diskon')) }}</dd></div>
                            @endif
                            <div class="flex justify-between gap-3"><dt class="text-ink-500">Total</dt><dd class="m-0 font-semibold tabular-nums" data-total>{{ $rp($folio['total']) }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-ink-500">Sudah dibayar</dt><dd class="m-0 font-semibold tabular-nums text-status-available">{{ $folio['sudah_dibayar'] > 0 ? '−' : '' }}{{ $rp($folio['sudah_dibayar']) }}</dd></div>
                            @if ($folio['piutang'] > 0)
                                <div class="flex justify-between gap-3"><dt class="text-ink-500">Ditagihkan ke instansi</dt><dd class="m-0 tabular-nums">{{ $rp($folio['piutang']) }}</dd></div>
                            @endif
                            <div class="mt-1 flex items-baseline justify-between gap-3 border-t border-dashed border-cream-400 pt-2.5">
                                <dt class="font-bold text-ink-900">Sisa</dt>
                                <dd class="m-0 font-display text-[18px] font-extrabold tabular-nums" data-sisa>{{ $rp($folio['sisa']) }}</dd>
                            </div>
                        </dl>
                    </div>
                @elseif ($nota)
                    {{-- Total, sudah dibayar (hijau, dikurangkan), bilah persen terbayar, lalu Sisa --}}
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
                        <div class="mt-3 flex items-baseline justify-between gap-3 border-t border-dashed border-cream-400 pt-2.5" data-sisa-tagihan>
                            <span @class(['font-bold', 'text-status-available' => $sisaNota <= 0, 'text-ink-900' => $sisaNota > 0])>{{ $sisaNota > 0 ? 'Sisa' : 'Lunas' }}</span>
                            <span @class(['font-display text-[18px] font-extrabold tabular-nums', 'text-status-available' => $sisaNota <= 0, 'text-[#7A520C]' => $sisaNota > 0])>{{ $rp($sisaNota) }}</span>
                        </div>
                    </div>
                @else
                    <p class="m-0 px-4 py-4 text-[12px] sm:text-[13px] text-ink-500">Belum ada nota.</p>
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

            {{-- Pemesan: profil CRM (perorangan atau instansi) --}}
            @if ($profilPemesan || $profilInstansi)
                @php
                    $namaPemesan = $profilPemesan ? ($r->customer?->full_name ?? '') : $profilInstansi['instansi']->name;
                    $inisial = collect(preg_split('/\s+/', trim($namaPemesan)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->join('');
                @endphp
                <section class="{{ $kartu }} order-3 p-4 lg:order-none" aria-labelledby="judul-pemesan-rsv">
                    <h3 id="judul-pemesan-rsv" class="{{ $judulKartu }} mb-3">Pemesan</h3>
                    @if ($profilPemesan)
                        @php $pf = $profilPemesan['profil']; $terakhir = $pf['kunjungan']['terakhir_pribadi'] ?? null; @endphp
                        <div class="flex items-center gap-3 text-[13px]" data-kartu-profil>
                            <span class="flex h-[30px] w-[30px] flex-none items-center justify-center rounded-full bg-cream-200 font-display text-[12px] font-extrabold sm:h-10 sm:w-10 sm:text-[14px] text-clay-600" aria-hidden="true">{{ $inisial ?: '?' }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="font-bold text-ink-900">{{ $namaPemesan }}</span>
                                    <span @class(['wt-lencana', 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]' => $pf['segmen']['b2b'], 'bg-[rgba(181,113,74,.14)] text-clay-600' => ! $pf['segmen']['b2b']])
                                          title="{{ $pf['segmen']['rincian'] }}" data-segmen>{{ $pf['segmen']['label'] }}</span>
                                </div>
                                <div class="mt-0.5 text-[12px] text-ink-500"><span class="font-semibold text-ink-900" data-label-kunjungan>{{ $profilPemesan['label'] }}</span>
                                    <span data-terakhir-menginap>· {{ $terakhir ? 'terakhir menginap '.\Illuminate\Support\Carbon::parse($terakhir)->translatedFormat('j M Y') : 'belum pernah menginap' }}</span></div>
                            </div>
                            @if (! empty($profilPemesan['tautan']))
                                <a href="{{ $profilPemesan['tautan'] }}" class="wt-sentuh flex-none text-[12px] font-semibold text-clay-600 hover:no-underline" data-lihat-profil>Lihat profil ›</a>
                            @endif
                        </div>
                    @else
                        @php $pi = $profilInstansi['profil']; @endphp
                        <div class="flex items-center gap-3 text-[13px]" data-profil-instansi>
                            <span class="flex h-[30px] w-[30px] flex-none items-center justify-center rounded-full bg-cream-200 font-display text-[12px] font-extrabold sm:h-10 sm:w-10 sm:text-[14px] text-clay-600" aria-hidden="true">{{ $inisial ?: '?' }}</span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="font-bold text-ink-900">{{ $namaPemesan }}</span>
                                    <span class="wt-lencana bg-[rgba(108,149,196,.16)] text-[#3F6D9E]" data-segmen>Instansi</span>
                                    <x-staf.status-instansi :instansi="$profilInstansi['instansi']" />
                                </div>
                                <div class="mt-0.5 text-[12px] text-ink-500" data-kunjungan-instansi>Kunjungan:
                                    @if ($pi['kunjungan'] > 0)
                                        {{ $pi['kunjungan'] }} kali · terakhir {{ \Illuminate\Support\Carbon::parse($pi['terakhir'])->translatedFormat('j M Y') }}
                                    @else
                                        belum pernah menginap
                                    @endif
                                </div>
                            </div>
                            @if (! empty($profilInstansi['tautan']))
                                <a href="{{ $profilInstansi['tautan'] }}" class="wt-sentuh flex-none text-[12px] font-semibold text-clay-600 hover:no-underline" data-lihat-instansi>Lihat instansi ›</a>
                            @endif
                        </div>
                    @endif
                </section>
            @endif
        </aside>

        {{-- Data reservasi --}}
        <section class="{{ $kartu }} order-2 p-4 sm:p-5 lg:order-none lg:col-start-1" aria-labelledby="judul-info-rsv">
            <h3 id="judul-info-rsv" class="{{ $judulKartu }} mb-3">Data reservasi</h3>
            {{-- Check-in | malam | check-out; waktu aktual bila sudah ada, selain itu tanggal rencana dengan jam dari pengaturan --}}
                    <div class="grid grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)] overflow-hidden rounded-xl border border-cream-300 bg-white" data-kotak-tanggal>
                        @foreach ([['Check-in', $tglMasuk, 'data-check-in-aktual', $inAktual], ['Check-out', $tglKeluar, 'data-check-out-aktual', $outAktual]] as $i => [$labelTgl, $tg, $atr, $aktual])
                            @if ($i === 1)
                                <div class="flex w-14 flex-col items-center justify-center border-x border-cream-300 bg-cream-100 text-center sm:w-[72px]">
                                    <span class="font-display text-[18px] font-extrabold leading-none tabular-nums text-ink-900">{{ $malamRsv ?? '–' }}</span>
                                    <span class="mt-1 text-[11px] leading-none text-ink-500">malam</span>
                                </div>
                            @endif
                            <div @class(['min-w-0 px-3 py-2.5 sm:px-4 sm:py-3', 'text-right' => $i === 1])>
                                <div class="text-[10px] font-bold uppercase tracking-[.1em] text-ink-500">{{ $labelTgl }}</div>
                                <div class="mt-0.5 whitespace-nowrap text-[14px] font-bold tabular-nums text-ink-900 sm:text-[15px]" {{ $atr }}="{{ $aktual ? 1 : 0 }}">
                                    @if ($tg)<span class="sm:hidden">{{ $tg['hp'] }}</span><span class="max-sm:hidden">{{ $tg['lebar'] }}</span>@else — @endif
                                </div>
                                @if ($tg)
                                    <div class="mt-0.5 text-[11.5px] tabular-nums text-ink-500"><span class="sm:hidden">{{ $tg['hari'] }} · </span>{{ $tg['jam'] }}@if ($aktual)<span class="max-sm:hidden"> · aktual</span>@endif</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @if ($r->keluarLebihAwal())
                        <p class="m-0 mt-1.5 text-[12px] text-ink-500" data-keluar-lebih-awal>(keluar lebih awal, rencana s.d. {{ $k->translatedFormat('j M Y') }})</p>
                    @endif
            @php $adaKiri = $bagiTamu || (($susulan || $r->status === 'confirmed') && $r->datangTerlambat()); @endphp
            <div class="mt-4 grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,230px)] lg:gap-6">
                <div @class(['min-w-0', 'hidden' => ! $adaKiri])>

                    @if ($susulan && ($telat = $r->datangTerlambat()))
                        <div class="mb-4 text-[13px]" data-datang-terlambat><div class="wt-field-label">Peserta menyusul</div>
                            <div class="mt-1"><span class="wt-lencana bg-[rgba(232,172,69,.18)] text-[#7A520C]">{{ ReservasiService::lencanaTerlambat($r) }}</span>
                                <span class="text-ink-500">· kamar yang belum check-in ditahan sampai tanggal check-out{{ $telat['catatan'] ? ' · '.$telat['catatan'] : '' }}</span></div></div>
                    @endif
                    @if ($r->status === 'confirmed' && ($telat = $r->datangTerlambat()))
                        <div class="mb-4 text-[13px]" data-datang-terlambat><div class="wt-field-label">Datang terlambat</div>
                            <div class="mt-1"><span class="wt-lencana bg-[rgba(232,172,69,.18)] text-[#7A520C]">{{ ReservasiService::lencanaTerlambat($r) }}</span>
                                <span class="text-ink-500">· ditunggu sampai {{ ReservasiService::batasTidakDatang($r)?->translatedFormat('j M Y, H.i') }} WITA{{ $telat['catatan'] ? ' · '.$telat['catatan'] : '' }}</span></div></div>
                    @endif

                    @if ($bagiTamu)
                        {{-- Pembagian tamu per kamar; format yang tidak dikenali tampil sebagai teks asli --}}
                        <div data-pembagian-tamu>
                            <div class="wt-field-label mb-1.5">Pembagian tamu</div>
                            @if ($bagiBaris)
                                <ul class="m-0 list-none rounded-xl border border-cream-300 p-0 text-[13px]">
                                    @foreach ($bagiBaris as $bg)
                                        <li class="flex items-center justify-between gap-3 border-t border-cream-200 px-3 py-2 first:border-t-0">
                                            <span class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
                                                <span class="font-bold text-ink-900">Kamar {{ $bg['no'] }}</span>
                                                @if (filled($bg['kode']))<span class="{{ $lencanaKode }}">{{ $bg['kode'] }}</span>@endif
                                                <span class="text-ink-500">{{ $bg['kasur'] }}</span>
                                            </span>
                                            <span class="flex-none text-right tabular-nums text-ink-900">{{ $bg['tamu'] }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @else
                                <p class="m-0 text-[13px]">{{ $bagiTamu }}</p>
                            @endif
                        </div>
                    @endif
                </div>

                <dl class="m-0 grid min-w-0 content-start grid-cols-2 gap-x-6 gap-y-3 text-[13px] lg:grid-cols-1">
                    <div><dt class="wt-field-label">Token tamu</dt><dd class="m-0 mt-1 font-display text-[14px] font-extrabold tabular-nums tracking-[.12em] text-ink-900">{{ $r->token() ?: '—' }}</dd></div>
                    @if ($peserta = $r->pesertaInstansi())
                        <div data-peserta-instansi><dt class="wt-field-label">Peserta</dt><dd class="m-0 mt-1">{{ $peserta }} orang</dd></div>
                    @endif
                    @if ($r->request)
                        <div class="col-span-2 lg:col-span-1"><dt class="wt-field-label">Kegiatan</dt><dd class="m-0 mt-1">{{ $r->request->event_name ?: '—' }} · {{ $r->request->room_count }} kamar diajukan</dd></div>
                    @endif
                    @if ($r->status === 'pending_payment')
                        <div class="col-span-2 lg:col-span-1"><dt class="wt-field-label">Batas bayar uang muka</dt><dd class="m-0 mt-1">{{ $r->dp_due_at?->translatedFormat('j M Y, H.i') }} WITA</dd></div>
                    @endif
                    @if ($r->id_card_held)
                        <div class="col-span-2 lg:col-span-1"><dt class="wt-field-label">KTP ditahan</dt><dd class="m-0 mt-1">{{ $r->id_card_holder_name }}</dd></div>
                    @endif
                    @if (($catatanTamu = $r->catatanTamu(tanpaInstansi: false)) !== '')
                        <div class="col-span-2 lg:col-span-1"><dt class="wt-field-label">Permintaan / catatan</dt><dd class="m-0 mt-1 whitespace-pre-line">{{ $catatanTamu }}</dd></div>
                    @endif
                    @if ($r->status === 'cancelled' && ($alasanBatal = $r->logs->where('event_type', 'status_change')->where('status', 'cancelled')->sortByDesc('id')->first()?->note))
                        <div class="col-span-2 lg:col-span-1" data-alasan-batal><dt class="wt-field-label">Alasan pembatalan</dt><dd class="m-0 mt-1">{{ $alasanBatal }}</dd></div>
                    @endif
                </dl>
            </div>
        </section>

        {{-- Kamar --}}
        <section class="{{ $kartu }} order-4 lg:order-none lg:col-start-1" aria-labelledby="judul-kamar-rsv">
            <div class="flex items-baseline justify-between gap-3 border-b border-cream-300 px-4 py-3 sm:px-5">
                <h3 id="judul-kamar-rsv" class="{{ $judulKartu }}">Kamar</h3>
                @if ($jumlahKamar > 0)<span class="text-[12px] font-semibold tabular-nums text-ink-500">{{ $jumlahKamar }} kamar</span>@endif
            </div>
            @if ($kamar->isEmpty())
                <p class="m-0 px-4 py-4 text-[12px] sm:text-[13px] text-ink-500 sm:px-5">Belum ada kamar. Kamar ditetapkan Manager saat menyetujui pengajuan.</p>
            @else
                @foreach ($kamar as $b)
                    <div wire:key="baris-{{ $b->id }}" @class(['flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-cream-200 px-4 py-3 text-[13px] first-of-type:border-t-0 sm:px-5', 'opacity-60' => in_array($b->status, ['moved', 'cancelled'], true)])>
                        <div class="flex min-w-0 flex-[1_1_220px] items-center gap-3">
                            <span class="flex h-11 w-12 flex-none flex-col sm:h-12 sm:w-[52px] items-center justify-center rounded-xl border border-cream-300 bg-cream-100 leading-none" aria-hidden="true">
                                <span class="font-display text-[16px] font-extrabold tabular-nums text-ink-900">{{ $b->room?->room_number ?? '–' }}</span>
                                @if (filled($kodeTipe[$b->room_type_id] ?? null))<span class="mt-1 text-[9.5px] font-extrabold uppercase tracking-[.06em] text-[#6E4A2E]">{{ $kodeTipe[$b->room_type_id] }}</span>@endif
                            </span>
                            <div class="min-w-0">
                                <div class="text-[13.5px] font-bold text-ink-900">@unless ($b->room)<span class="text-ink-500">Belum ditetapkan · </span>@endunless{{ $b->roomType->name }}{{ $b->room ? ' · '.$b->room->bedTypeLabel() : '' }}<span class="sr-only">{{ $b->room ? ', Kamar '.$b->room->room_number : '' }}</span></div>
                                <div class="text-[12px] text-ink-500">
                                    {{ ReservasiService::rentang($b->check_in_date, $b->check_out_date) }} · {{ $b->malam() }} malam · {{ $rp($b->price_per_night) }}/malam
                                    @if ($b->potongan() > 0) · potongan {{ $rp($b->potongan()) }} @endif
                                </div>
                                @if ($t = TambahanKamar::teks($b))
                                    <div class="mt-0.5 text-[12px] font-medium text-clay-600" data-tambahan-detail>+ {{ $t }}</div>
                                @endif
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-end gap-2 max-sm:w-full max-sm:pl-[64px] max-sm:justify-start">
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
                            <span @class(['inline-flex h-6 items-center gap-1.5 whitespace-nowrap rounded-full px-2.5 text-[12px] font-semibold leading-none',
                                    'bg-[rgba(63,138,76,.12)] text-status-available' => $b->status === 'checked_in',
                                    'bg-cream-200 text-ink-500' => $b->status !== 'checked_in']) data-status-baris="{{ $b->status }}">
                                @if ($b->status === 'checked_in')<span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>@endif
                                {{ $b->dilepas() ? 'Dilepas' : (ReservationRoom::STATUS[$b->status] ?? $b->status) }}
                            </span>
                            @if ($bolehLepas && $b->status === 'booked')
                                <button type="button" wire:click="mulaiLepas({{ $b->id }})" class="wt-btn-sm" data-tombol-lepas-kamar>Lepas kamar</button>
                            @endif
                            @if ($bolehGanti && $b->status === 'booked' && $b->room_id && in_array($r->status, SaranKamar::STATUS_DITETAPKAN, true))
                                <button type="button" wire:click="mulaiGanti({{ $b->id }})" class="wt-btn-sm" data-tombol-ganti-kamar>Ganti kamar</button>
                            @endif
                            @if ($bolehKelola && $b->status === 'checked_in')
                                <button type="button" wire:click="mulai('perpanjang', {{ $b->id }})" class="wt-btn-sm">Perpanjang</button>
                                <button type="button" wire:click="mulai('pindah', {{ $b->id }})" class="wt-btn-sm">Pindah kamar</button>
                            @endif
                        </div>
                    </div>
                @endforeach
            @endif
        </section>

        {{-- Riwayat: garis waktu, titik berwarna status --}}
        <section class="{{ $kartu }} order-5 lg:order-none lg:col-start-1" aria-labelledby="judul-riwayat-rsv">
            <h3 id="judul-riwayat-rsv" class="{{ $judulKartu }} border-b border-cream-300 px-4 py-3 sm:px-5">Riwayat</h3>
            <ol class="m-0 flex list-none flex-col px-4 py-3 sm:px-5">
                @foreach ($r->logs->sortByDesc(fn ($l) => [$l->changed_at, $l->id]) as $log)
                    <li wire:key="log-{{ $log->id }}" class="group relative flex gap-3 pb-4 text-[13px] last:pb-0">
                        {{-- Garis penghubung ke entri berikutnya --}}
                        <span class="absolute bottom-0 left-[5px] top-4 w-px bg-cream-300 group-last:hidden" aria-hidden="true"></span>
                        <span class="relative mt-[5px] h-3 w-3 flex-none rounded-full ring-4 ring-cream-50 {{ $warnaStatus($log->event_type === 'status_change' ? $log->status : null) }}" aria-hidden="true"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                                <span class="font-bold text-ink-900">{{ $log->event_type === 'status_change' ? ($log->status ? (Reservation::STATUS[$log->status] ?? $log->status) : 'Catatan') : ReservationLog::EVENT[$log->event_type] }}</span>
                                <span class="text-[12px] tabular-nums text-ink-500">{{ $log->changed_at->translatedFormat('d M Y, H.i') }}</span>
                            </div>
                            <div class="text-[12px] text-ink-500">oleh {{ $log->changedBy?->name ?? 'Sistem atau tamu' }}</div>
                            @if ($log->note)<div class="mt-0.5 text-[13px] text-ink-900">{{ $log->note }}</div>@endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </section>
    </div>

    {{-- Lembar "Batalkan pesanan laundry?": lembar bawah di HP, dialog tengah di sm+ --}}
    @if ($batalLaundry)
        @php $beratBatal = \App\Services\Layanan\LaundryService::kg((float) $batalLaundry->items->sum('quantity')); @endphp
        <div class="fixed inset-0 z-[340] flex items-end justify-center sm:items-center sm:p-4" wire:key="batal-laundry-{{ $batalLaundry->id }}" data-lembar-batal-laundry
             x-data x-init="requestAnimationFrame(() => $refs.alasan?.focus())" x-on:keydown.escape.window="$wire.tutupBatalLaundry()">
            <div x-on:click="$wire.tutupBatalLaundry()" class="absolute inset-0 bg-[rgba(62,42,28,.44)]" aria-hidden="true"></div>
            <form wire:submit="batalkanLaundry({{ $batalLaundry->id }})" role="dialog" aria-modal="true" aria-labelledby="judul-batal-laundry" novalidate
                  class="relative flex max-h-[92dvh] w-full flex-col overflow-y-auto rounded-t-[20px] border border-cream-300 bg-cream-50 px-5 pb-[max(20px,env(safe-area-inset-bottom))] pt-5 shadow-wt-lg animate-wt-fade sm:w-[480px] sm:rounded-[18px] sm:px-6 sm:pb-6">
                <span class="mx-auto -mt-2 mb-3 block h-1 w-10 rounded-full bg-cream-300 sm:hidden" aria-hidden="true"></span>
                <h2 id="judul-batal-laundry" class="m-0 font-display text-[17px] font-extrabold text-ink-900">Batalkan pesanan laundry?</h2>
                <p class="m-0 mt-1.5 text-[13px] text-ink-500"><span class="font-semibold tabular-nums text-ink-900">{{ $batalLaundry->order_code }}</span> · Laundry {{ $beratBatal }} (perkiraan). Cucian belum ditimbang, jadi pesanan bisa dibatalkan dan tidak masuk tagihan kamar.</p>
                <div class="mt-4" x-data="{ n: {{ mb_strlen($alasanLaundry) }} }">
                    <label for="alasan-batal-laundry" class="wt-field-label mb-1.5 flex items-baseline justify-between gap-3">
                        <span>Alasan pembatalan <x-tanda-wajib /></span>
                        <span class="text-[11px] font-medium normal-case tracking-normal tabular-nums text-ink-500" x-text="n + '/150'">{{ mb_strlen($alasanLaundry) }}/150</span>
                    </label>
                    <input id="alasan-batal-laundry" x-ref="alasan" type="text" wire:model="alasanLaundry" x-on:input="n = $el.value.length" maxlength="150" aria-required="true"
                           placeholder="Contoh: tamu tidak jadi mencuci" @class(['wt-input', 'is-invalid' => $errors->has('alasanLaundry')])>
                    @error('alasanLaundry')<p class="m-0 mt-1 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                </div>
                @error('batalLaundry')<p class="m-0 mt-3 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                <div class="mt-5 grid grid-cols-2 gap-2 sm:flex sm:justify-end">
                    <button type="button" wire:click="tutupBatalLaundry" class="h-11 rounded-xl border border-cream-300 bg-transparent px-5 text-[13px] font-semibold text-brown-800 hover:bg-cream-200">Kembali</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="batalkanLaundry" class="h-11 rounded-xl border-0 bg-status-dirty px-5 text-[13px] font-semibold text-cream-50 hover:opacity-90 disabled:opacity-60" data-konfirmasi-batal-laundry>Batalkan pesanan</button>
                </div>
            </form>
        </div>
    @endif
</div>
