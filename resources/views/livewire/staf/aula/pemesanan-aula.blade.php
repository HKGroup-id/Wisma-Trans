@php
    use App\Models\HallBooking;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $galat = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    $warna = [
        'pending' => 'bg-[rgba(232,172,69,.18)] text-[#8A5E10]',
        'confirmed' => 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]',
        'completed' => 'bg-[rgba(155,139,120,.20)] text-[#6E604F]',
    ];
    $instansiTulis = fn ($x) => preg_match('/^Instansi: (.+)$/m', (string) $x->note, $m) ? trim($m[1]) : null;
    // Harga akhir Manager (0 selama menunggu)
    $harga = fn ($x) => $x->hargaDisepakati() ? $rp($x->rental_price) : 'belum ditetapkan';
    // Kisaran tarif per hari dari Pengaturan, sebagai patokan saat merundingkan harga
    $tarif = App\Models\Hall::tarif();
    $patokan = fn ($x) => 'Kisaran '.$rp($tarif['min']).($tarif['maks'] > $tarif['min'] ? '–'.$rp($tarif['maks']) : '').' per hari × '.$x->jumlahHari().' hari';
    $kembali = 'mb-3 inline-flex items-center gap-1.5 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline pointer-coarse:min-h-11';
@endphp

<div>
    {{-- Catat pemesanan baru sebagai halaman (bukan modal): daftar disembunyikan selama formulir terbuka --}}
    @if ($formBaru && $bolehKelola)
        <div wire:key="hb-baru" x-init="$el.scrollIntoView({ block: 'start' })" class="scroll-mt-20" data-halaman-catat-aula>
            <button type="button" wire:click="tutupBaru" class="{{ $kembali }}" data-kembali-daftar>
                <span aria-hidden="true">←</span> Kembali ke daftar pemesanan
            </button>
            <form wire:submit="simpanBaru" aria-labelledby="baru-judul" novalidate class="flex w-full max-w-[880px] flex-col rounded-md border border-cream-300 bg-cream-50 shadow-wt-xs">
                <div class="border-b border-cream-300 px-4 py-4 sm:px-6">
                    <h2 id="baru-judul" class="m-0 font-display text-[17px] font-extrabold uppercase tracking-[.04em]">Catat pemesanan aula</h2>
                    <p class="m-0 mt-0.5 text-[12px] sm:text-[13px] text-ink-500">Pengajuan langsung menahan tanggal dan masuk ke tab Menunggu. Putuskan paling lambat 3×24 jam.</p>
                </div>
                <div class="grid gap-4 px-4 py-5 sm:grid-cols-2 sm:px-6">
                    @if ($daftarAula->count() > 1)
                        <x-staf.isian nama="baru.aula" label="Aula" wajib tag="div" class="sm:col-span-2"><x-staf.pilih model="$wire.baru.aula" label="Aula" :nilai="$baru['aula'] ?? ''" :pilihan="$daftarAula->all()" wajib /></x-staf.isian>
                    @endif
                    <x-staf.isian nama="baru.nama" label="Nama penyewa" wajib><input type="text" wire:model="baru.nama" aria-required="true" class="wt-input {{ $galat('baru.nama') }}"></x-staf.isian>
                    <x-staf.isian nama="baru.hp" label="Nomor WhatsApp" wajib><input type="tel" wire:model="baru.hp" placeholder="08xxxxxxxxxx" aria-required="true" class="wt-input {{ $galat('baru.hp') }}"></x-staf.isian>
                    <x-staf.isian nama="baru.instansi" label="Instansi (opsional)" class="sm:col-span-2"><input type="text" wire:model="baru.instansi" class="wt-input"></x-staf.isian>
                    @include('partials.aula.isian-jadwal', [
                        'm' => ['tanggal' => 'baru.tanggal', 'akhir' => 'baru.tanggal_selesai', 'mulai' => 'baru.mulai', 'selesai' => 'baru.selesai'],
                        'nilai' => ['tanggal' => $baru['tanggal'] ?? '', 'akhir' => $baru['tanggal_selesai'] ?? '', 'mulai' => $baru['mulai'] ?? '', 'selesai' => $baru['selesai'] ?? ''],
                        'terpakai' => $terpakaiBaru, 'bentrok' => $bentrokBaru,
                    ])
                    <x-staf.isian nama="baru.peserta" label="Peserta" wajib><input type="number" min="1" wire:model="baru.peserta" aria-required="true" class="wt-input {{ $galat('baru.peserta') }}"></x-staf.isian>
                    <x-staf.isian nama="baru.keperluan" label="Jenis acara" wajib><input type="text" wire:model="baru.keperluan" maxlength="150" aria-required="true" class="wt-input {{ $galat('baru.keperluan') }}"></x-staf.isian>
                    <x-staf.isian nama="baru.catatan" label="Catatan (opsional)" class="sm:col-span-2"><input type="text" wire:model="baru.catatan" maxlength="200" class="wt-input"></x-staf.isian>
                    @error('baru.aula')<p class="m-0 text-[13px] text-status-dirty sm:col-span-2" data-error>{{ $message }}</p>@enderror
                </div>
                <div class="sticky bottom-0 z-10 flex gap-2 rounded-b-md border-t border-cream-300 bg-cream-50 px-4 pb-[max(16px,env(safe-area-inset-bottom))] pt-4 sm:px-6">
                    <button type="submit" wire:loading.attr="disabled" wire:target="simpanBaru" class="h-11 flex-1 rounded border-0 bg-clay-500 px-6 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-60 sm:flex-none">Simpan pemesanan</button>
                    <button type="button" wire:click="tutupBaru" class="h-11 rounded border border-cream-300 bg-transparent px-5 text-[13px] text-brown-800 hover:bg-cream-200">Batal</button>
                </div>
            </form>
        </div>

    {{-- Detail pemesanan sebagai halaman (bukan modal) --}}
    @elseif ($b)
        @php $tertulis = $instansiTulis($b); @endphp
        <div wire:key="hb-detail-{{ $b->id }}" x-init="$el.scrollIntoView({ block: 'start' })" class="scroll-mt-20" data-halaman-detail-aula>
            <button type="button" wire:click="close" class="{{ $kembali }}" data-kembali-daftar>
                <span aria-hidden="true">←</span> Kembali ke daftar pemesanan
            </button>
            <section aria-labelledby="hb-judul" class="flex w-full max-w-[880px] flex-col rounded-md border border-cream-300 bg-cream-50 shadow-wt-xs">
                <div class="border-b border-cream-300 px-4 py-4 sm:px-6">
                    <h2 id="hb-judul" class="m-0 flex flex-wrap items-center gap-2.5"><span class="font-display text-[17px] font-extrabold uppercase tracking-[.04em]">{{ $b->booking_code }}</span><span class="wt-lencana {{ $warna[$b->status] ?? 'bg-[rgba(212,81,74,.12)] text-status-dirty' }}" data-label-staf>{{ $lihatSaja ? $b->label() : $b->labelStaf() }}</span></h2>
                    <div class="mt-1 text-[12px] sm:text-[13px] text-ink-500">{{ $b->hall->name }} · {{ $b->jadwal() }} WITA</div>
                </div>
                <div class="px-4 py-5 sm:px-6">
                    <dl class="m-0 grid grid-cols-1 gap-x-6 gap-y-3 text-[13px] min-[420px]:grid-cols-2">
                        <div><dt class="wt-field-label">Penyewa</dt><dd class="m-0 mt-1">{{ $b->customer?->full_name }}@unless ($lihatSaja)<br><span class="text-ink-500">{{ $b->customer?->phone }}</span>@endunless</dd></div>
                        <div><dt class="wt-field-label">Instansi</dt><dd class="m-0 mt-1">{{ $b->namaInstansi() ?? $tertulis ?? 'Perorangan' }}</dd></div>
                        <div><dt class="wt-field-label">Acara</dt><dd class="m-0 mt-1">{{ $b->purpose ?: '—' }}</dd></div>
                        <div><dt class="wt-field-label">Peserta</dt><dd class="m-0 mt-1">{{ $b->participant_count }} orang (kapasitas {{ $b->hall->capacity }})</dd></div>
                        @if ($b->participant_count > $b->hall->capacity && $b->status === 'pending')
                            <div class="rounded bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] text-[#7A520C] min-[420px]:col-span-2" data-melebihi-kapasitas>{{ $b->participant_count }} peserta melebihi kapasitas {{ $b->hall->capacity }} orang. Bicarakan dengan penyewa sebelum menyetujui.</div>
                        @endif
                        @unless ($lihatSaja)
                            <div data-harga-aula="akhir">
                                <dt class="wt-field-label">Harga</dt>
                                <dd class="m-0 mt-1 font-semibold">{{ $harga($b) }}</dd>
                            </div>
                            <div><dt class="wt-field-label">Tagihan</dt><dd class="m-0 mt-1">{{ $b->reservation ? 'Ikut tagihan reservasi '.$b->reservation->reservation_code : ($b->invoice ? $b->invoice->invoice_number.' · '.($b->invoice->status === 'paid' ? 'lunas' : 'dibayar '.$rp($b->invoice->paid_amount)) : '—') }}</dd></div>
                            @if ($b->status === 'pending')
                                <div class="rounded bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] text-[#7A520C] min-[420px]:col-span-2" data-batas-keputusan-aula>{{ \App\Services\Layanan\AulaService::teksSisaKeputusan($b) }}. Lewat batas ini pengajuan ditolak otomatis.</div>
                            @elseif (\App\Services\Layanan\AulaService::perluDibayar($b))
                                <div class="rounded bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] text-[#7A520C] min-[420px]:col-span-2" data-batas-lunas-aula>{{ $b->teksBayarStaf()[0] }}. {{ \App\Services\Layanan\AulaService::teksJadwalBayar($b) }}</div>
                            @endif
                        @endunless
                        @if ($b->note)<div class="min-[420px]:col-span-2"><dt class="wt-field-label">Catatan</dt><dd class="m-0 mt-1 whitespace-pre-line">{{ $b->note }}</dd></div>@endif
                        <div class="text-[12px] text-ink-500 min-[420px]:col-span-2">Dicatat {{ $b->created_at?->translatedFormat('j M Y, H.i') }} oleh {{ $b->createdBy?->name ?? 'penyewa lewat situs' }}</div>
                    </dl>
                    @if ($bentrok)
                        <p class="m-0 mt-4 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty">Bentrok dengan {{ $bentrok->booking_code }} ({{ $bentrok->jadwal() }}). Aula disewa per hari penuh, jadi salah satunya perlu ditolak atau diubah.</p>
                    @endif

                    @unless ($lihatSaja)
                    <div class="mt-5 flex flex-wrap gap-2 border-t border-cream-300 pt-5">
                        @if ($b->status === 'pending' && $bolehPutuskan)
                            <button type="button" wire:click="mulai('setuju')" class="h-9 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600 pointer-coarse:h-11">Setujui</button>
                            <button type="button" wire:click="mulai('tolak')" class="wt-btn-sm !text-status-dirty">Tolak</button>
                        @endif
                        @if (in_array($b->status, ['pending', 'confirmed'], true) && $bolehPutuskan)
                            <button type="button" wire:click="mulai('batal')" class="wt-btn-sm !text-status-dirty">Batalkan</button>
                        @endif
                        @if ($bolehCatatBayar && \App\Services\Layanan\AulaService::perluDibayar($b))
                            <a href="{{ route('staf.keuangan.nota', ['bayar' => $b->invoice_id]) }}" class="inline-flex h-9 items-center rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline pointer-coarse:h-11" data-catat-bayar-aula>Catat pembayaran</a>
                        @endif
                        @if ($urlNota)<a href="{{ $urlNota }}" target="_blank" rel="noopener" class="wt-btn-sm hover:no-underline">Nota PDF</a>@endif
                        @if ($waUlang && $b->customer?->phone)<a href="{{ $waUlang }}" target="_blank" rel="noopener" class="wt-btn-sm hover:no-underline">Kabari penyewa (WhatsApp)</a>@endif
                    </div>
                    @endunless
                    @error('status')<p class="m-0 mt-3 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                    @error('mulai')<p class="m-0 mt-3 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror

                    @if ($aksi !== '')
                        <div class="mt-4 rounded border border-cream-300 bg-cream-100 p-4">
                            @if ($aksi === 'setuju')
                                <form wire:submit="setujui" class="flex flex-col gap-3" novalidate>
                                    <x-staf.isian nama="harga" label="Harga akhir (Rp)" wajib :bantuan="$patokan($b)"><input type="number" min="0" step="50000" wire:model.live.debounce.500ms="harga" aria-required="true" class="wt-input {{ $galat('harga') }}" data-harga-setujui></x-staf.isian>
                                    @if ($calonReservasi->isNotEmpty())
                                        <x-staf.isian nama="tagih" label="Pembayaran" wajib tag="div">
                                            <div class="flex flex-col gap-2 text-[13px]" role="radiogroup" aria-label="Pembayaran" aria-required="true" data-pilih-tagih-aula>
                                                @foreach ($calonReservasi as $r)
                                                    <label class="flex items-center gap-2"><input type="radio" name="tagih-aula" wire:click="pilihTagih('reservasi', '{{ $r->id }}')" @checked($tagih === 'reservasi' && $ikut === (string) $r->id) class="accent-brown-800"> Ikut tagihan reservasi {{ $r->reservation_code }} (tanpa uang muka)</label>
                                                @endforeach
                                                <label class="flex items-center gap-2"><input type="radio" name="tagih-aula" wire:click="pilihTagih('langsung')" @checked($tagih === 'langsung') class="accent-brown-800"> Bayar langsung (uang muka dan pelunasan)</label>
                                            </div>
                                        </x-staf.isian>
                                        @error('ikut')<p class="m-0 text-[13px] text-status-dirty" data-error>{{ $message }}</p>@enderror
                                    @endif
                                    @if ($pratinjauBayar)
                                        <p class="m-0 rounded bg-[rgba(108,149,196,.12)] px-3 py-2 text-[13px] text-[#2F5680]" aria-live="polite" data-pratinjau-bayar-aula>{{ $pratinjauBayar }}</p>
                                    @endif
                                    <div class="flex gap-2"><button class="h-10 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600">Setujui</button><button type="button" wire:click="tutupAksi" class="wt-btn-sm h-10">Batal</button></div>
                                    <p class="m-0 text-xs text-ink-500">Lewat batas bayar, pemesanan dibatalkan otomatis. Tautan bayar dikirim ke WhatsApp penyewa.</p>
                                </form>
                            @else
                                <form wire:submit="{{ $aksi === 'tolak' ? 'tolak' : 'batalkan' }}" class="flex flex-col gap-3" novalidate>
                                    @if ($rincianBatal)
                                        <p class="m-0 rounded bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] text-[#7A520C]" data-rincian-batal-aula>{{ $rincianBatal['teks'] }}</p>
                                    @endif
                                    <x-staf.isian nama="alasan" :label="$aksi === 'tolak' ? 'Alasan penolakan' : 'Alasan pembatalan'" wajib><input type="text" wire:model="alasan" maxlength="150" aria-required="true" class="wt-input {{ $galat('alasan') }}"></x-staf.isian>
                                    <div class="flex gap-2"><button class="h-10 rounded border-0 bg-status-dirty px-4 font-display text-xs font-bold text-cream-50">{{ $aksi === 'tolak' ? 'Tolak' : 'Batalkan' }}</button><button type="button" wire:click="tutupAksi" class="wt-btn-sm h-10">Tidak</button></div>
                                </form>
                            @endif
                        </div>
                    @endif
                </div>
            </section>
        </div>

    {{-- Daftar pemesanan --}}
    @else
        @php
            $judulKelompok = 'flex items-center gap-3 font-display text-[10.5px] font-extrabold uppercase tracking-[.12em] text-ink-500 max-sm:text-[10.5px] after:h-px after:flex-1 after:bg-cream-300';
            $tabTampil = array_filter([
                'menunggu' => $lihatSaja ? null : ['Menunggu', $jumlah['pending'] ?? 0],
                'terkonfirmasi' => ['Terkonfirmasi', $jumlah['confirmed'] ?? 0],
                'riwayat' => ['Riwayat', null],
            ]);
            $tombolKepala = 'inline-flex h-10 items-center justify-center gap-2 whitespace-nowrap rounded-[11px] px-4 text-[13px] font-semibold hover:no-underline';
            // Lencana status Riwayat: Selesai hijau, Ditolak/Dibatalkan merah, Kedaluwarsa abu
            $lencanaRiwayat = function ($x) use ($lihatSaja) {
                $label = $lihatSaja ? $x->label() : $x->labelStaf();
                $warna = $label === 'Kedaluwarsa' ? 'bg-cream-200 text-ink-500' : ([
                    'completed' => 'bg-[rgba(92,158,103,.14)] text-status-available',
                    'rejected' => 'bg-[rgba(212,81,74,.10)] text-status-dirty',
                    'cancelled' => 'bg-[rgba(212,81,74,.10)] text-status-dirty',
                ][$x->status] ?? 'bg-cream-200 text-ink-500');

                return '<span class="inline-flex whitespace-nowrap rounded-full px-2 py-0.5 text-[11px] font-semibold '.$warna.'">'.e($label).'</span>';
            };
        @endphp
        <div wire:key="hb-daftar">
            {{-- Kepala halaman: HP menumpuk (Pemesanan langsung selebar penuh, lalu Kalender + Catat pengajuan) --}}
            <div class="mb-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end sm:justify-between sm:gap-4">
                <div class="min-w-0">
                    <h1 class="m-0 font-display text-[18px] font-extrabold leading-tight text-ink-900 max-sm:text-[18px] sm:text-[24px]">Pemesanan Aula</h1>
                    @if ($aulaUtama)<p class="m-0 mt-1 text-[12px] sm:text-[13px] text-ink-500" data-subjudul-aula>{{ $aulaUtama->name }} · kapasitas {{ $aulaUtama->capacity }} orang</p>@endif
                </div>
                <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center">
                    <a href="{{ route('staf.aula-kalender') }}" @class([$tombolKepala, 'order-2 border border-cream-300 bg-cream-50 text-brown-800 hover:bg-cream-200 sm:order-none', 'col-span-2' => ! $bolehKelola])>
                        <x-staf.ikon nama="kalender" ukuran="16" />Kalender
                    </a>
                    @if ($bolehKelola)
                        <button type="button" wire:click="bukaBaru" class="{{ $tombolKepala }} order-3 border border-cream-300 bg-cream-50 text-brown-800 hover:bg-cream-200 sm:order-none">
                            <x-staf.ikon nama="tambah" ukuran="16" />Catat pengajuan
                        </button>
                    @endif
                    @if ($bolehPutuskan)
                        <a href="{{ route('staf.aula-langsung') }}" class="{{ $tombolKepala }} order-1 col-span-2 h-[44px] border-0 bg-clay-500 font-display font-bold text-cream-50 hover:bg-clay-600 hover:text-cream-50 sm:order-none sm:h-10" data-pemesanan-langsung>
                            <x-staf.ikon nama="aula" ukuran="16" />Pemesanan langsung
                        </a>
                    @endif
                </div>
            </div>

            {{-- Segmen Menunggu / Terkonfirmasi / Riwayat: HP sama lebar, sm ke atas mengikuti isi --}}
            <div @class(['mb-5 grid rounded-xl border border-cream-300 bg-cream-50 p-[3px] sm:inline-flex', 'grid-cols-3' => count($tabTampil) === 3, 'grid-cols-2' => count($tabTampil) === 2]) role="tablist" aria-label="Saring pemesanan">
                @foreach ($tabTampil as $v => [$l, $n])
                    <button type="button" wire:click="$set('tab', '{{ $v }}')" role="tab" aria-selected="{{ $tab === $v ? 'true' : 'false' }}" data-tab-aula="{{ $v }}"
                            @class(['inline-flex h-9 min-w-0 items-center justify-center gap-1.5 whitespace-nowrap rounded-[9px] border-0 px-1.5 text-[12.5px] font-semibold max-sm:text-[12.5px] sm:px-4 sm:text-[13px]',
                                'bg-brown-800 text-cream-50' => $tab === $v, 'bg-transparent text-ink-500 hover:text-ink-900' => $tab !== $v])>
                        {{ $l }}
                        @if ($n !== null)
                            <span class="text-[12px] font-bold tabular-nums opacity-60 max-sm:text-[12px]">{{ $n }}</span>
                        @endif
                    </button>
                @endforeach
            </div>

            @if ($lihatSaja)
                <p class="mb-4 rounded-lg bg-cream-200 px-4 py-3 text-[13px]" data-lihat-saja>Jadwal acara yang sudah terkonfirmasi, untuk persiapan konsumsi.</p>
            @elseif (! $bolehPutuskan && $tab === 'menunggu')
                <p class="mb-4 rounded-lg bg-cream-200 px-4 py-3 text-[13px]">Harga dan persetujuan diputuskan Manager. Pembayaran di resepsionis dicatat lewat Nota.</p>
            @endif

            @if ($tab !== 'riwayat')
                @if ($daftar->isEmpty())
                    <div class="rounded-2xl border border-cream-300 bg-cream-50 px-6 py-12 text-center text-sm text-ink-500">Tidak ada pemesanan di sini.</div>
                @else
                    <div class="flex flex-col gap-6">
                        @foreach ([['lewat', $kelompokLewat, $tab === 'menunggu' ? 'Perlu keputusan · lewat batas 3×24 jam' : 'Sudah berakhir · menunggu pelunasan'], ['datang', $kelompokDatang, 'Akan datang']] as [$kelompok, $isi, $judul])
                            @if ($isi->isNotEmpty())
                                <section class="flex flex-col gap-3" data-kelompok-aula="{{ $kelompok }}">
                                    <h2 class="{{ $judulKelompok }} m-0">{{ $judul }}</h2>
                                    @foreach ($isi as $x)
                                        @include('livewire.staf.aula.partials.kartu-aula')
                                    @endforeach
                                </section>
                            @endif
                        @endforeach
                    </div>
                @endif
            @else
                {{-- Riwayat: saringan + daftar (HP) / tabel (md ke atas) --}}
                <div class="mb-3 flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center sm:gap-3">
                    <label class="relative block w-full min-w-0 sm:w-[320px]">
                        <span class="sr-only">Cari kode, nama acara, atau penyewa</span>
                        <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
                        <input type="search" wire:model.live.debounce.400ms="cari" maxlength="100" placeholder="Cari kode, acara, atau penyewa" class="wt-input pl-9">
                    </label>
                    <div class="wt-geser -mx-4 flex gap-1.5 px-4 sm:mx-0 sm:px-0" role="group" aria-label="Status riwayat">
                        @foreach (['' => 'Semua'] + ($lihatSaja ? ['completed' => 'Selesai'] : \App\Livewire\Staf\Aula\PemesananAula::STATUS_RIWAYAT) as $v => $l)
                            <button type="button" wire:click="$set('status', '{{ $v }}')" aria-pressed="{{ $status === $v ? 'true' : 'false' }}"
                                    @class(['h-9 flex-none whitespace-nowrap rounded-full border px-3.5 text-[13px] font-semibold', 'border-brown-800 bg-brown-800 text-cream-50' => $status === $v, 'border-cream-300 bg-cream-50 text-ink-500 hover:text-ink-900' => $status !== $v])>{{ $l }}</button>
                        @endforeach
                    </div>
                    <div wire:ignore x-data="rentangTanggal({ wire: true })" class="relative w-full sm:w-[240px]" data-rentang-tanggal>
                        <input type="hidden" x-ref="dari" value="{{ $dari }}">
                        <input type="hidden" x-ref="sampai" value="{{ $sampai }}">
                        <svg class="pointer-events-none absolute left-3 top-1/2 z-[1] -translate-y-1/2 text-clay-600" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4.5" width="18" height="16.5" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/></svg>
                        <input type="text" x-ref="tampil" placeholder="Semua tanggal acara" aria-label="Rentang tanggal acara" autocomplete="off" class="wt-input pl-9 pr-8 tabular-nums">
                        <button type="button" x-show="$refs.dari.value || $refs.sampai.value" x-cloak @click="kosongkan()" class="absolute right-2 top-1/2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded border-0 bg-transparent text-ink-500 hover:text-ink-900" aria-label="Kosongkan rentang tanggal">
                            <x-staf.ikon nama="tutup" ukuran="14" />
                        </button>
                    </div>
                    @if ($adaSaringan)
                        <button type="button" wire:click="resetSaringan" x-on:click="$root.querySelector('[data-rentang-tanggal]')?._x_dataStack?.[0]?.fp?.clear()" class="self-start border-0 bg-transparent p-0 pointer-coarse:py-3 text-[13px] font-semibold text-clay-600 hover:underline sm:self-auto" data-reset-saringan>Atur ulang</button>
                    @endif
                </div>

                {{-- HP: satu kartu berisi baris; seluruh baris membuka detail --}}
                <div class="overflow-hidden rounded-2xl border border-cream-300 bg-cream-50 shadow-[0_1px_3px_rgba(62,42,28,.07)] md:hidden" data-daftar-riwayat-aula-hp>
                    @forelse ($riwayat as $x)
                        @php $instansi = $x->namaInstansi(); @endphp
                        <button type="button" wire:key="riwayat-aula-hp-{{ $x->id }}" wire:click="open({{ $x->id }})"
                                class="block w-full border-0 border-b border-cream-200 bg-transparent px-3.5 py-3 text-left last:border-b-0 hover:bg-row-hover">
                            <span class="flex items-center justify-between gap-2">
                                <span class="text-[12px] font-semibold tabular-nums text-ink-500">{{ $x->booking_code }}</span>
                                {!! $lencanaRiwayat($x) !!}
                            </span>
                            <span class="mt-1 flex items-start justify-between gap-3">
                                <span class="min-w-0 text-[14px] font-bold leading-snug text-ink-900 max-sm:text-[14px]">{{ \Illuminate\Support\Str::ucfirst($x->purpose ?: 'Acara') }}</span>
                                @unless ($lihatSaja)
                                    <span class="flex-none text-[13px] font-semibold tabular-nums text-ink-900">{{ (float) $x->rental_price > 0 ? $rp($x->rental_price) : '—' }}</span>
                                @endunless
                            </span>
                            <span class="mt-0.5 block truncate text-[12px] text-ink-500">{{ $instansi ? $instansi.' · '.$x->customer?->full_name : $x->customer?->full_name }} · {{ $instansi ? 'Instansi' : 'Perorangan' }}</span>
                            <span class="mt-0.5 block text-[12px] tabular-nums text-ink-900">{{ $x->jadwal() }}</span>
                            @if ($x->alasanAkhir())
                                <span class="mt-1 block text-[11.5px] italic leading-snug text-ink-500 max-sm:text-[11.5px]">{{ $x->alasanAkhir() }}</span>
                            @endif
                        </button>
                    @empty
                        <p class="m-0 px-4 py-10 text-center text-sm text-ink-500">Tidak ada pemesanan{{ $adaSaringan ? ' yang cocok dengan saringan' : ' di riwayat' }}.</p>
                    @endforelse
                </div>

                <div class="@container overflow-x-auto rounded-2xl border border-cream-300 bg-cream-50 shadow-[0_1px_3px_rgba(62,42,28,.07)] max-md:hidden">
                    <table class="w-full min-w-[720px] border-collapse">
                        <thead>
                            <tr>
                                <th class="wt-th">Kode</th>
                                <th class="wt-th">Tanggal acara</th>
                                <th class="wt-th">Acara dan penyewa</th>
                                @unless ($lihatSaja)<th class="wt-th text-right">Harga</th>@endunless
                                <th class="wt-th">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($riwayat as $x)
                                @php $instansi = $x->namaInstansi(); @endphp
                                <tr wire:key="riwayat-aula-{{ $x->id }}" wire:click="open({{ $x->id }})" class="cursor-pointer align-top hover:bg-row-hover">
                                    <td class="wt-td whitespace-nowrap font-semibold tabular-nums">{{ $x->booking_code }}</td>
                                    <td class="wt-td whitespace-nowrap">
                                        <div class="tabular-nums">{{ $x->jadwal() }}</div>
                                    </td>
                                    <td class="wt-td max-w-[360px]">
                                        <div class="font-semibold">{{ \Illuminate\Support\Str::ucfirst($x->purpose ?: 'Acara') }}</div>
                                        <div class="text-[12px] text-ink-500">{{ $instansi ? $instansi.' · '.$x->customer?->full_name : $x->customer?->full_name }} · {{ $instansi ? 'Instansi' : 'Perorangan' }}</div>
                                    </td>
                                    @unless ($lihatSaja)
                                        <td class="wt-td whitespace-nowrap text-right tabular-nums">{{ (float) $x->rental_price > 0 ? $rp($x->rental_price) : '—' }}</td>
                                    @endunless
                                    <td class="wt-td">
                                        {!! $lencanaRiwayat($x) !!}
                                        @if ($x->alasanAkhir())<div class="mt-1 max-w-[240px] text-[12px] text-ink-500">{{ $x->alasanAkhir() }}</div>@endif
                                    </td>
                                </tr>
                            @empty
                                <x-staf.baris-kosong kolom="5" jarak="py-10">Tidak ada pemesanan{{ $adaSaringan ? ' yang cocok dengan saringan' : ' di riwayat' }}.</x-staf.baris-kosong>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <span class="text-[12px] sm:text-[13px] text-ink-500" data-kaki-riwayat>{{ $riwayat->total() }} pemesanan{{ $lihatSaja ? '' : ' · pendapatan acara selesai '.$rp($pendapatanSelesai) }}</span>
                    {{ $riwayat->links('partials.halaman', ['tanpaRingkas' => true]) }}
                </div>
            @endif
        </div>
    @endif
</div>
