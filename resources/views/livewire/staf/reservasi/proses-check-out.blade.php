@php
    use App\Services\Reservasi\FolioService;

    $rp = fn ($n) => FolioService::rp($n);
    $kartu = 'rounded-xl border border-cream-300 bg-white shadow-wt-xs';
    $judulKartu = 'm-0 font-sans text-[15px] font-semibold normal-case tracking-normal text-ink-900';
    $tombolSekunder = 'inline-flex h-10 items-center gap-2 whitespace-nowrap rounded-lg border border-cream-300 bg-white px-3.5 text-[13px] font-semibold text-brown-800 hover:bg-cream-100 hover:text-brown-800 hover:no-underline';
    $tambahan = $f['layanan']->where('jenis', 'amenity');
    $layanan = $f['layanan']->where('jenis', '!=', 'amenity');
    $kodePesanan = fn (string $t) => preg_match('#ORD/\d{4}/\d{2}/\d{4}#', $t, $m) ? $m[0] : null;
    $jumlahKamar = (float) $f['kamar']->sum('subtotal') + (float) $tambahan->sum('subtotal');
    $jumlahLayanan = (float) $layanan->sum('subtotal');
    $jumlahTambahan = (float) $f['terlambat']->sum('subtotal');
    $potongan = (float) $f['nota']->sum('diskon');
    $halang = collect($f['penghalang'])->reject(fn ($p) => str_starts_with($p, 'Sisa tagihan'))->values();
    $namaNota = ['stay' => 'Nota kamar', 'service' => 'Nota layanan'];
    // Laundry kamar yang keluar dan belum dikembalikan: kotak di atas, dan jendela konfirmasi sebelum check-out
    $laundry = collect($f['laundry']);
    $tanyaLaundry = $laundry->isNotEmpty() && ! $selesai;
@endphp

<div data-halaman-check-out x-data="{ tanyaLaundry: false }">
    <a href="{{ route('staf.check-out') }}" wire:navigate class="mb-3 inline-flex items-center gap-1 pointer-coarse:min-h-11 text-[13px] font-semibold text-clay-600 hover:text-clay-500 hover:no-underline" data-kembali-daftar>← Kembali ke daftar check-out</a>

    {{-- Kepala --}}
    <div class="mb-5 flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h2 class="m-0 font-sans text-2xl font-semibold normal-case tracking-normal text-ink-900">{{ $selesai ? 'Check-out selesai' : 'Check-out' }} {{ $r->reservation_code }}</h2>
            <p class="m-0 mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12px] sm:text-[13px] text-ink-500">
                <span class="font-semibold text-ink-900">{{ $r->customer?->full_name }}</span>
                <span aria-hidden="true">·</span><span>{{ $rentang }}</span>
                <span aria-hidden="true">·</span><span>{{ $malam }} malam</span>
                <span aria-hidden="true">·</span><span data-segmen-check-out>{{ $r->institution ? 'Instansi · '.$r->institution->name : 'Perorangan' }}</span>
                @if ($batasTelat && ! $selesai)
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-[rgba(212,81,74,.12)] px-2 py-0.5 text-[12px] font-semibold text-status-dirty" data-lencana-terlambat>
                        <span class="h-1.5 w-1.5 rounded-full bg-current"></span>Terlambat · batas {{ $batasTelat->translatedFormat('j M, H.i') }}
                    </span>
                @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            @if ($urlNota)
                <a href="{{ $urlNota }}" target="_blank" rel="noopener" class="{{ $tombolSekunder }}" data-nota-pdf>Nota PDF</a>
                @if ($bolehKelola)
                    <button type="button" wire:click="kirimNota" wire:loading.attr="disabled" wire:target="kirimNota" class="{{ $tombolSekunder }}" data-kirim-nota>Kirim nota (WhatsApp)</button>
                @endif
            @endif
        </div>
    </div>

    {{-- Laundry yang belum dikembalikan ke tamu (bukan penghalang check-out) --}}
    @if ($tanyaLaundry)
        <section class="mb-5 rounded-xl border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.10)] p-4 text-[#7A520C]" role="status" data-laundry-belum-kembali>
            <h3 class="m-0 mb-2 font-sans text-[14px] font-semibold normal-case tracking-normal">Masih ada laundry yang belum dikembalikan</h3>
            <ul class="m-0 flex list-none flex-col gap-2 p-0 text-[13px]">
                    @foreach ($laundry as $l)
                        <li wire:key="ldr-co-{{ $l['id'] }}" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5">
                            <span class="min-w-0">
                                <span class="font-semibold tabular-nums">{{ $l['kode'] }}</span>
                                @if ($l['kamar'])<span> · Kamar {{ $l['kamar'] }}</span>@endif
                                <span> · {{ $l['status'] }}</span>
                                <span class="tabular-nums"> · {{ $rp($l['tagihan']) }} ({{ $l['bayar'] }})</span>
                            </span>
                            <span class="flex flex-wrap items-center gap-3">
                                @if ($l['serahkan'] && $bolehSerahkan)
                                    <button type="button" wire:click="serahkanLaundry({{ $l['id'] }})" wire:loading.attr="disabled" wire:target="serahkanLaundry({{ $l['id'] }})"
                                            class="h-8 rounded-lg border border-[rgba(122,82,12,.35)] bg-white px-3 text-[12px] font-semibold text-[#7A520C] hover:bg-cream-100" data-serahkan-laundry>Tandai sudah diserahkan</button>
                                @endif
                                <a href="{{ $l['url'] }}" class="font-semibold text-clay-600 hover:underline">Buka laundry →</a>
                            </span>
                        </li>
                    @endforeach
                </ul>
        </section>
    @endif

    <div class="grid min-w-0 gap-6 lg:grid-cols-[minmax(0,1fr)_400px] lg:items-start">
        {{-- Kolom kiri: rincian tagihan --}}
        <div class="flex min-w-0 flex-col gap-4">
            {{-- Hal yang menahan check-out, masing-masing dengan tombol langsung --}}
            @if ($halang->isNotEmpty() && ! $selesai)
                <section class="rounded-xl border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] p-4" role="alert" data-penghalang>
                    <h3 class="m-0 mb-2 font-sans text-[14px] font-semibold normal-case tracking-normal text-status-dirty">Belum bisa check-out</h3>
                    <ul class="m-0 flex list-none flex-col gap-2 p-0 text-[13px]">
                        @foreach ($halang as $p)
                            <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                <span class="min-w-0 font-semibold text-status-dirty">{{ $p }}</span>
                                @if (str_starts_with($p, 'Laundry') && ($kode = $kodePesanan($p)))
                                    <a href="{{ route('staf.laundry', ['cari' => $kode]) }}" class="font-semibold text-clay-600 hover:underline" data-aksi-penghalang>Timbang sekarang →</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if ($f['peringatan'] !== [] && ! $selesai)
                <ul class="m-0 flex list-none flex-col gap-2 rounded-xl border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.10)] p-4 text-[13px] text-[#7A520C]" data-peringatan>
                    @foreach ($f['peringatan'] as $p)
                        @php
                            $kode = $kodePesanan($p['teks']);
                            [$url, $tautan] = $p['url'] ? [$p['url'], $p['tautan']] : match (true) {
                                str_starts_with($p['teks'], 'Makanan') => [route('staf.fnb.papan'), 'Lihat'],
                                str_starts_with($p['teks'], 'Laundry') && $kode !== null => [route('staf.laundry', ['cari' => $kode]), 'Lihat'],
                                default => [null, null],
                            };
                        @endphp
                        <li class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                            <span class="min-w-0">{{ $p['teks'] }}</span>
                            @if ($url)<a href="{{ $url }}" class="font-semibold text-clay-600 hover:underline">{{ $tautan }} →</a>@endif
                        </li>
                    @endforeach
                </ul>
            @endif

            {{-- Kamar --}}
            <section class="{{ $kartu }}" data-kartu-kamar>
                <header class="flex items-center justify-between gap-3 border-b border-cream-200 px-4 py-3 sm:px-5">
                    <h3 class="{{ $judulKartu }}">Kamar</h3>
                    <span class="text-[13px] font-semibold tabular-nums">{{ $rp($jumlahKamar) }}</span>
                </header>
                <ul class="m-0 list-none divide-y divide-cream-200 p-0">
                    @foreach ($f['kamar'] as $k)
                        @php $b = $menginap->firstWhere('id', $k['baris'] ?? null); @endphp
                        <li wire:key="kamar-{{ $k['baris'] ?? $loop->index }}" class="flex flex-wrap items-start gap-x-3 gap-y-2 px-4 py-3 sm:px-5">
                            <div class="min-w-0 flex-1">
                                <div class="text-[14px] font-semibold">{{ $k['deskripsi'] }}</div>
                                <div class="text-[12px] text-ink-500">
                                    {{ $k['tanggal']?->translatedFormat('j M') }} · {{ $rp($k['harga']) }} × {{ $k['jumlah'] }} malam
                                    @if ($k['potongan'] > 0)<span class="text-status-available"> · potongan {{ $rp($k['potongan']) }}</span>@endif
                                </div>
                                @if ($b && $menginap->count() > 1 && ! $selesai && $bolehKelola)
                                    <label class="mt-2 inline-flex cursor-pointer items-center gap-2 text-[13px]" data-pilih-kamar>
                                        <input type="checkbox" wire:model.live="kamar.{{ $b->id }}" class="h-4 w-4 accent-brown-800">
                                        Check-out kamar ini <span class="text-ink-500">(keluar {{ $b->check_out_date->translatedFormat('j M') }})</span>
                                    </label>
                                @endif
                            </div>
                            <span class="flex-none text-[14px] font-semibold tabular-nums">{{ $rp($k['subtotal']) }}</span>
                        </li>
                    @endforeach
                    @foreach ($tambahan as $t)
                        <li class="flex items-start justify-between gap-3 px-4 py-2.5 text-[13px] sm:px-5">
                            <span class="min-w-0">{{ $t['deskripsi'] }}<span class="block text-[12px] text-ink-500">Tambahan kamar{{ $t['tanggal'] ? ' · '.$t['tanggal']->translatedFormat('j M') : '' }}</span></span>
                            <span class="flex-none font-semibold tabular-nums">{{ $rp($t['subtotal']) }}</span>
                        </li>
                    @endforeach
                </ul>
                @if ($menginap->count() > 1 && ! $f['akhir'] && ! $selesai)
                    <p class="m-0 border-t border-cream-200 px-4 py-2.5 text-[12px] text-ink-500 sm:px-5">Check-out sebagian: reservasi tetap menginap, layanan digabung ke nota saat kamar terakhir keluar.</p>
                @endif
                @error('kamar')<p class="m-0 px-4 pb-3 text-xs font-medium text-status-dirty sm:px-5" data-error>{{ $message }}</p>@enderror
            </section>

            {{-- Layanan yang masuk tagihan kamar --}}
            <section class="{{ $kartu }}" data-kartu-layanan>
                <header class="flex items-center justify-between gap-3 border-b border-cream-200 px-4 py-3 sm:px-5">
                    <h3 class="{{ $judulKartu }}">Layanan</h3>
                    <span class="text-[13px] font-semibold tabular-nums">{{ $rp($jumlahLayanan) }}</span>
                </header>
                @if ($layanan->isEmpty())
                    <p class="m-0 px-4 py-3 text-[12px] sm:text-[13px] text-ink-500 sm:px-5">Tidak ada layanan yang ditagihkan ke kamar.</p>
                @else
                    <ul class="m-0 list-none divide-y divide-cream-200 p-0">
                        @foreach ($layanan as $l)
                            <li class="flex items-start justify-between gap-3 px-4 py-2.5 text-[13px] sm:px-5">
                                <span class="min-w-0">
                                    <span class="block">{{ $l['deskripsi'] }}</span>
                                    <span class="block text-[12px] text-ink-500">{{ $l['tanggal']?->translatedFormat('j M') }}{{ $l['perkiraan'] ? ' · perkiraan berat, belum ditimbang' : '' }}{{ $l['nota'] === 'service' ? ' · nota layanan' : '' }}</span>
                                </span>
                                <span class="flex-none font-semibold tabular-nums">{{ $rp($l['subtotal']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            {{-- Biaya tambahan: terlambat check-out (bisa dibebaskan dengan alasan) dan keluar lebih awal --}}
            @if ($f['terlambat']->isNotEmpty() || ($awal->isNotEmpty() && ! $selesai))
                <section class="{{ $kartu }}" data-kartu-biaya>
                    <header class="flex items-center justify-between gap-3 border-b border-cream-200 px-4 py-3 sm:px-5">
                        <h3 class="{{ $judulKartu }}">Biaya tambahan</h3>
                        <span class="text-[13px] font-semibold tabular-nums">{{ $rp($jumlahTambahan) }}</span>
                    </header>
                    <div class="flex flex-col divide-y divide-cream-200">
                        @foreach ($f['terlambat'] as $t)
                            @php $b = $t['baris'] ? $menginap->firstWhere('id', $t['baris']) : null; @endphp
                            <div wire:key="telat-{{ $t['baris'] ?? 'lama-'.$loop->index }}" class="px-4 py-3 text-[13px] sm:px-5">
                                <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                                    <div class="min-w-0 flex-1">
                                        <div class="font-semibold">{{ $t['deskripsi'] }}</div>
                                        @if ($b)<div class="text-[12px] text-ink-500">Batas {{ FolioService::batasKeluar($b)->translatedFormat('j M, H.i') }}</div>@endif
                                    </div>
                                    <span @class(['flex-none font-semibold tabular-nums', 'text-ink-500 line-through' => $t['bebas']])>{{ $rp($t['bebas'] ? FolioService::biayaTerlambat() : $t['subtotal']) }}</span>
                                </div>
                                @if ($b && $t['baru'] && ! $selesai && $bolehKelola)
                                    <label class="mt-2 inline-flex cursor-pointer items-center gap-2.5" data-bebaskan>
                                        <input type="checkbox" role="switch" wire:model.live="bebas.{{ $b->id }}" class="peer sr-only">
                                        <span class="relative h-5 w-9 flex-none rounded-full bg-cream-300 transition-colors peer-checked:bg-brown-800 peer-focus-visible:ring-2 peer-focus-visible:ring-clay-500 after:absolute after:left-0.5 after:top-0.5 after:h-4 after:w-4 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-4"></span>
                                        Bebaskan
                                    </label>
                                    @if ($bebas[$b->id] ?? false)
                                        <div class="mt-2">
                                            <x-staf.isian :nama="'alasan.'.$b->id" label="Alasan pembebasan" wajib>
                                                <input type="text" wire:model.blur="alasan.{{ $b->id }}" maxlength="150" placeholder="Contoh: menunggu jemputan, disetujui Manager" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('alasan.'.$b->id)])>
                                            </x-staf.isian>
                                        </div>
                                    @endif
                                @endif
                            </div>
                        @endforeach
                        @if ($awal->isNotEmpty() && ! $selesai)
                            <fieldset class="m-0 border-0 px-4 py-3 text-[13px] sm:px-5" data-keluar-awal>
                                <legend class="float-left mb-1 w-full p-0 font-semibold">Check-out lebih awal</legend>
                                <p class="m-0 mb-2 text-[12px] text-ink-500">{{ $awal->map(fn ($b) => 'Kamar '.$b->room?->room_number.' dipesan sampai '.$b->check_out_date->translatedFormat('j M'))->join(', ') }}.</p>
                                <p class="m-0 rounded bg-[rgba(232,172,69,.14)] px-3 py-2 text-[12px] text-[#7A520C]" data-keterangan-keluar-awal>Check-out lebih awal tetap dikenai tarif sesuai malam yang dipesan. Kamar dilepas dan bisa dijual lagi untuk malam sisanya.</p>
                            </fieldset>
                        @endif
                    </div>
                </section>
            @endif

            @if ($f['periode']->isNotEmpty())
                <p class="m-0 text-[12px] text-ink-500">Malam yang sudah ditagih lewat nota periode ({{ $f['periode']->pluck('nomor')->join(', ') }}) tidak ditagih lagi.</p>
            @endif
        </div>

        {{-- Kolom kanan: ringkasan, pembayaran, daftar periksa --}}
        <aside class="flex min-w-0 flex-col gap-4 lg:sticky lg:top-24">
            <section class="{{ $kartu }} p-4 sm:p-5" data-ringkasan-check-out>
                <h3 class="{{ $judulKartu }} mb-3">Ringkasan</h3>
                <dl class="m-0 flex flex-col gap-1.5 text-[13px]">
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">Kamar</dt><dd class="m-0 tabular-nums">{{ $rp($jumlahKamar) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">Layanan</dt><dd class="m-0 tabular-nums">{{ $rp($jumlahLayanan) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">Biaya tambahan</dt><dd class="m-0 tabular-nums" data-biaya-tambahan>{{ $rp($jumlahTambahan) }}</dd></div>
                    @if ($potongan > 0)
                        <div class="flex justify-between gap-3"><dt class="text-ink-500">Potongan</dt><dd class="m-0 tabular-nums text-status-available">−{{ $rp($potongan) }}</dd></div>
                    @endif
                    <div class="flex justify-between gap-3 border-t border-cream-200 pt-1.5 font-semibold"><dt>Total</dt><dd class="m-0 tabular-nums" data-total-check-out>{{ $rp($f['total']) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-ink-500">Sudah dibayar</dt><dd class="m-0 tabular-nums">{{ $rp($f['sudah_dibayar']) }}</dd></div>
                </dl>
                {{-- Nota kredit instansi: tidak dibayar di meja, ditagihkan ke instansi --}}
                @foreach ($kredit as $kunci => $n)
                    <div wire:key="kredit-{{ $kunci }}" class="mt-3 rounded-lg bg-[rgba(108,149,196,.12)] px-3.5 py-3 text-[13px] text-[#3F6D9E]" data-kartu-kredit data-piutang>
                        <div class="text-[11px] font-semibold uppercase tracking-[.06em]">Ditagihkan ke instansi</div>
                        <div class="mt-0.5 font-semibold text-ink-900">{{ $r->institution?->name }}</div>
                        <div class="mt-1.5 flex justify-between gap-3"><span>{{ $namaNota[$kunci] }} (kredit)</span><span class="font-semibold tabular-nums">{{ $rp($n['total']) }}</span></div>
                        @if ($n['dibayar'] > 0)<div class="flex justify-between gap-3"><span>Sudah dibayar</span><span class="tabular-nums">{{ $rp($n['dibayar']) }}</span></div>@endif
                        @if ($f['kredit'])<p class="m-0 mt-1.5 text-[12px]" data-kredit>{{ $f['kredit'] }}</p>@endif
                        <p class="m-0 mt-1 text-[12px]">Tidak dibayar di meja; tidak menjadi syarat check-out.</p>
                    </div>
                @endforeach
                @if ($f['sisa'] > 0 || $f['piutang'] <= 0)
                    <div class="mt-3 flex items-baseline justify-between gap-3 border-t border-cream-200 pt-3">
                        <span class="text-[14px] font-semibold">Sisa tagihan</span>
                        <span @class(['font-display text-[20px] sm:text-[24px] font-extrabold tabular-nums', 'text-status-available' => $f['sisa'] <= 0]) data-sisa-check-out>{{ $rp($f['sisa']) }}</span>
                    </div>
                @endif

                {{-- Kelebihan bayar --}}
                @foreach ($f['nota']->filter(fn ($n) => $n['lebih'] > 0 && $n['model']) as $kunci => $n)
                    <div wire:key="lebih-{{ $kunci }}" class="mt-3 flex flex-col gap-2 rounded-lg border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3.5 py-3 text-[13px] text-[#7A520C]" role="status">
                        <span class="font-semibold">{{ $bolehRefund ? 'Kembalikan '.$rp($n['lebih']).' ke tamu' : 'Kelebihan bayar '.$rp($n['lebih']) }}</span>
                        {{-- Pengembalian dana hanya Manager (process-refund); FO cukup tahu, dana masuk antrean saat check-out --}}
                        @if ($bolehRefund)
                            <div class="flex flex-wrap gap-2">
                                <label class="min-w-0 flex-1">
                                    <span class="wt-field-label mb-1 block">Metode pengembalian <x-tanda-wajib /></span>
                                    <select wire:model="metode" class="wt-input h-9 w-full" aria-label="Metode pengembalian" aria-required="true">
                                        @foreach ($metodeBayar as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                    </select>
                                </label>
                                <button type="button" wire:click="kembalikan('{{ $kunci }}')" wire:loading.attr="disabled" class="h-9 rounded-lg border-0 bg-brown-800 px-4 text-xs font-bold text-cream-50 hover:bg-brown-900">Catat pengembalian</button>
                            </div>
                        @else
                            <span data-lebih-diproses-manager>Diproses Manager lewat antrean pengembalian dana (Keuangan › Pembayaran).</span>
                        @endif
                    </div>
                @endforeach

                {{-- Pembayaran di meja (nota ber-termin immediate yang masih bersisa), tampil langsung tanpa modal --}}
                @if (! $selesai && $bolehKelola && $segera->isNotEmpty())
                    @php
                        $notaDipilih = $segera[$notaBayar] ?? $segera->first();
                        $pilihNota = $segera->count() > 1 ? $segera->map(fn ($n, $k) => $namaNota[$k].' · sisa '.$rp($n['sisa']))->all() : null;
                    @endphp
                    <div class="mt-4 border-t border-cream-200 pt-4" data-pembayaran-check-out>
                        <h4 class="m-0 mb-3 font-sans text-[14px] font-semibold normal-case tracking-normal">Pembayaran di meja</h4>
                        @include('livewire.staf.partials.isian-bayar', [
                            'sisa' => $notaDipilih['sisa'], 'total' => $notaDipilih['total'], 'dibayar' => $notaDipilih['dibayar'],
                            'pilihNota' => $pilihNota, 'riwayat' => $riwayatBayar, 'tombol' => 'Catat pembayaran',
                        ])
                    </div>
                @elseif ($riwayatBayar->isNotEmpty())
                    <ul class="m-0 mt-4 flex list-none flex-col gap-1.5 border-t border-cream-200 p-0 pt-3 text-[12px]" data-riwayat-bayar>
                        @foreach ($riwayatBayar as $p)
                            <li class="flex justify-between gap-3">
                                <span class="min-w-0 text-ink-500">{{ ($p->paid_at ?? $p->created_at)?->translatedFormat('j M, H.i') }} · {{ $p->transaction_type === 'refund' ? 'Pengembalian' : $p->labelMetode() }}{{ $p->status === 'pending' ? ' · menunggu' : '' }}{{ $p->receivedBy ? ' · '.$p->receivedBy->name : '' }}@if ($p->note)<span class="block wrap-break-word" data-detail-bayar>{{ $p->note }}</span>@endif</span>
                                <span class="flex-none tabular-nums">{{ $p->transaction_type === 'refund' ? '−' : '' }}{{ $rp($p->amount) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                @error('jumlah')<p class="m-0 mt-2 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
            </section>

            {{-- Daftar periksa dan tombol Check-out --}}
            @unless ($selesai)
                <section class="{{ $kartu }} p-4 sm:p-5" data-daftar-periksa>
                    <h3 class="{{ $judulKartu }} mb-3">Sebelum check-out</h3>
                    <ul class="m-0 flex list-none flex-col gap-2.5 p-0 text-[13px]">
                        @foreach ($daftarPeriksa as $c)
                            <li class="flex items-start gap-2.5" data-periksa="{{ $c['ok'] ? 'ok' : 'belum' }}">
                                @if (! empty($c['ktp']) && $bolehKelola)
                                    <input type="checkbox" wire:model.live="ktpKembali" id="ktp-kembali" class="mt-0.5 h-4 w-4 flex-none accent-brown-800">
                                @else
                                    <span @class(['mt-0.5 flex h-4 w-4 flex-none items-center justify-center rounded-full', 'bg-status-available text-white' => $c['ok'], 'bg-cream-300 text-ink-500' => ! $c['ok']])>
                                        @if ($c['ok'])<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>@endif
                                    </span>
                                @endif
                                <label @if (! empty($c['ktp'])) for="ktp-kembali" @endif @class(['min-w-0', 'text-ink-900' => $c['ok'], 'text-ink-500' => ! $c['ok']])>
                                    <span class="block font-medium">{{ $c['label'] }}{{ ! empty($c['ktp']) && $r->id_card_holder_name ? ' (atas nama '.$r->id_card_holder_name.')' : '' }}</span>
                                    @if (! $c['ok'] && $c['alasan'])<span class="block text-[12px]">{{ $c['alasan'] }}</span>@endif
                                </label>
                            </li>
                        @endforeach
                    </ul>
                    @error('ktp')<p class="m-0 mt-2 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
                    @error('laundry')<p class="m-0 mt-2 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
                    @error('status')<p class="m-0 mt-2 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                    @foreach ($errors->getMessages() as $kunci => $pesan)
                        @if (str_starts_with($kunci, 'alasan.'))<p class="m-0 mt-2 text-xs font-medium text-status-dirty">{{ $pesan[0] }}</p>@endif
                    @endforeach

                    @if ($bolehKelola)
                        <div class="mt-4 max-lg:hidden">
                            <button type="button" @if ($tanyaLaundry) x-on:click="tanyaLaundry = true" @else wire:click="checkOut" @endif wire:loading.attr="disabled" wire:target="checkOut" @disabled(! $bolehCheckOut)
                                    class="h-12 w-full rounded-lg border-0 bg-clay-500 font-display text-[14px] font-bold text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-50" data-tombol-check-out>
                                <span wire:loading.remove wire:target="checkOut">{{ $f['akhir'] ? 'Selesaikan check-out' : 'Check-out '.$dipilih->count().' kamar' }}</span><span wire:loading wire:target="checkOut">Memproses…</span>
                            </button>
                            @if ($syarat)<p class="m-0 mt-2 text-[12px] text-ink-500" data-syarat-check-out>{{ $syarat }}</p>@endif
                        </div>
                    @else
                        <p class="m-0 mt-4 text-[12px] text-ink-500">Check-out diproses Front Office.</p>
                    @endif
                </section>
            @else
                <a href="{{ route('staf.check-out') }}" wire:navigate class="inline-flex h-11 items-center justify-center rounded-lg bg-brown-800 text-[13px] font-semibold text-cream-50 hover:bg-brown-900 hover:text-cream-50 hover:no-underline">Kembali ke daftar check-out</a>
            @endunless
        </aside>
    </div>

    {{-- Layar sempit: bilah Check-out menempel di bawah beserta sisa tagihan --}}
    @if ($bolehKelola && ! $selesai)
        <div class="sticky bottom-0 z-30 -mx-4 mt-6 border-t border-cream-300 bg-white/95 px-4 pb-[max(12px,env(safe-area-inset-bottom))] pt-3 backdrop-blur sm:-mx-6 sm:px-6 lg:hidden" data-bilah-check-out>
            <div class="flex items-center gap-3">
                <div class="min-w-0 flex-1">
                    <div class="text-[11px] text-ink-500">{{ $f['sisa'] > 0 ? 'Sisa tagihan' : ($f['piutang'] > 0 ? 'Masuk piutang' : 'Sisa tagihan') }}</div>
                    <div class="truncate font-display text-[17px] font-extrabold tabular-nums">{{ $rp($f['sisa'] > 0 ? $f['sisa'] : ($f['piutang'] > 0 ? $f['piutang'] : 0)) }}</div>
                </div>
                <button type="button" @if ($tanyaLaundry) x-on:click="tanyaLaundry = true" @else wire:click="checkOut" @endif wire:loading.attr="disabled" wire:target="checkOut" @disabled(! $bolehCheckOut)
                        class="h-11 flex-none rounded-lg border-0 bg-clay-500 px-6 font-display text-[14px] font-bold text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-50">
                    {{ $f['akhir'] ? 'Selesaikan check-out' : 'Check-out '.$dipilih->count().' kamar' }}
                </button>
            </div>
            @if ($syarat)<p class="m-0 mt-1.5 truncate text-[11px] text-ink-500">{{ $syarat }}</p>@endif
        </div>
    @endif

    {{-- Konfirmasi check-out bila masih ada laundry yang belum dikembalikan: wajib centang, check-out tetap boleh --}}
    @if ($tanyaLaundry && $bolehKelola)
        <div x-show="tanyaLaundry" x-cloak class="wt-modal fixed inset-0 z-[340] flex items-center justify-center p-4" x-on:keydown.escape.window="tanyaLaundry = false" data-konfirmasi-laundry>
            <div x-on:click="tanyaLaundry = false" class="absolute inset-0 bg-[rgba(62,42,28,.44)]"></div>
            <div role="dialog" aria-modal="true" aria-labelledby="konfirmasi-laundry-judul" class="wt-dialog relative w-[520px] max-w-full rounded-xl border border-cream-300 bg-white p-5 shadow-wt-lg sm:p-6">
                <h3 id="konfirmasi-laundry-judul" class="m-0 font-sans text-[16px] font-semibold normal-case tracking-normal text-ink-900">Masih ada laundry yang belum dikembalikan</h3>
                <div class="mt-3 rounded-lg bg-[rgba(232,172,69,.10)] p-3 text-[#7A520C]">
                    <ul class="m-0 flex list-none flex-col gap-2 p-0 text-[13px]">
                    @foreach ($laundry as $l)
                        <li wire:key="ldr-konf-{{ $l['id'] }}" class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5">
                            <span class="min-w-0">
                                <span class="font-semibold tabular-nums">{{ $l['kode'] }}</span>
                                @if ($l['kamar'])<span> · Kamar {{ $l['kamar'] }}</span>@endif
                                <span> · {{ $l['status'] }}</span>
                                <span class="tabular-nums"> · {{ $rp($l['tagihan']) }} ({{ $l['bayar'] }})</span>
                            </span>
                        </li>
                    @endforeach
                </ul>
                </div>
                <label class="mt-4 flex cursor-pointer items-start gap-2.5 text-[13px]">
                    <input type="checkbox" wire:model="laundryDiberitahu" class="mt-0.5 h-4 w-4 flex-none accent-brown-800" data-centang-laundry>
                    <span>{{ \App\Livewire\Staf\Reservasi\ProsesCheckOut::TEKS_LAUNDRY_DIBERITAHU }}</span>
                </label>
                <div class="mt-5 flex flex-wrap justify-end gap-2">
                    <button type="button" x-on:click="tanyaLaundry = false" class="h-10 rounded-lg border border-cream-300 bg-white px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-100">Kembali</button>
                    <button type="button" wire:click="checkOut" x-on:click="tanyaLaundry = false" :disabled="!$wire.laundryDiberitahu" wire:loading.attr="disabled" wire:target="checkOut"
                            class="h-10 rounded-lg border-0 bg-clay-500 px-5 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-50" data-konfirmasi-check-out>
                        {{ $f['akhir'] ? 'Selesaikan check-out' : 'Check-out '.$dipilih->count().' kamar' }}
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
