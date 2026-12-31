@php
    use App\Models\Reservation;
    use App\Services\Reservasi\ReservasiService;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    // Satu sumber teks kamar untuk kartu HP dan tabel: nomor kamar (atau kode tipe bila belum ditetapkan), selain baris yang
    // dipindah; tanpa kamar = "{n} kamar diajukan" (pengajuan) atau "—"
    $kamarDari = function (Reservation $x): array {
        $baris = $x->rooms->where('status', '!=', 'moved');
        if ($baris->isEmpty()) {
            return ['nomor' => [], 'ganti' => $x->request ? $x->request->room_count.' kamar diajukan' : '—'];
        }

        return ['nomor' => $baris->map(fn ($k) => $k->room?->room_number ?? $k->roomType->code)->values()->all(), 'ganti' => null];
    };
    // Rentang tanpa tahun untuk kartu HP: "27–30 Des", "28 Des – 2 Jan"
    $rentangPendek = fn ($m, $k) => $m && $k ? ($m->isSameMonth($k) ? $m->day.'–'.$k->translatedFormat('j M') : $m->translatedFormat('j M').' – '.$k->translatedFormat('j M')) : '';
    $malam = fn ($m, $k) => $m && $k ? (int) $m->diffInDays($k).' malam' : '';
    $aktifPeriode = $periode !== '';
@endphp

{{-- Alamat daftar (saringan dan halaman) disimpan agar "Kembali ke daftar reservasi" di halaman detail kembali ke sini --}}
<div x-data="{ simpanDaftar() { try { sessionStorage.setItem('wt.daftarReservasi', location.href); } catch {} } }">
    {{-- Saringan: HP bertumpuk (cari; status + jenis; periode), sm ke atas satu baris --}}
    <div class="mb-3 grid grid-cols-2 gap-2.5 sm:flex sm:flex-wrap sm:items-center sm:gap-3">
        <label class="relative col-span-2 block min-w-0 sm:w-[300px] sm:flex-none">
            <span class="sr-only">Cari reservasi</span>
            <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
            <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Kode, nama, HP, atau instansi" class="wt-input h-11 rounded-xl pl-9 sm:h-10">
        </label>
        <x-staf.pilih model="$wire.status" x-on:change="$wire.$commit()" label="Saring status" class="min-w-0 sm:w-[190px] [&>button]:h-[42px] [&>button]:rounded-xl sm:[&>button]:h-10" :nilai="$status"
                      :pilihan="['aktif' => 'Belum selesai', '' => 'Semua status'] + Reservation::STATUS" />
        <x-staf.pilih model="$wire.jenis" x-on:change="$wire.$commit()" label="Saring jenis" class="min-w-0 sm:w-[170px] [&>button]:h-[42px] [&>button]:rounded-xl sm:[&>button]:h-10" :nilai="$jenis"
                      :pilihan="['' => 'Semua jenis', 'perorangan' => 'Online perorangan', 'langsung' => 'Datang langsung', 'instansi' => 'Instansi']" />

        {{-- Periode menginap: HP lembar dari bawah, sm ke atas panel di bawah tombol. Jumlah pratinjau lewat hitungPeriode() (tanpa render ulang) --}}
        <div class="relative col-span-2 min-w-0 sm:w-[200px] sm:flex-none" data-saring-periode
             x-data="{
                 buka: false, p: '', d: '', s: '', jumlah: null, jeda: null,
                 bukaPanel() { this.p = $wire.periode; this.d = $wire.dari; this.s = $wire.sampai; this.jumlah = {{ $daftar->total() }}; this.buka = true; },
                 hitung() { clearTimeout(this.jeda); this.jeda = setTimeout(async () => { this.jumlah = await $wire.hitungPeriode(this.p, this.d, this.s); }, 250); },
                 pilih(k) { this.p = k; this.hitung(); },
                 tanggal() { this.p = 'rentang'; if (this.d && this.s && this.s < this.d) this.s = ''; this.hitung(); },
                 terapkan() { this.buka = false; $wire.terapkanPeriode(this.p, this.d, this.s); },
                 hapus() { this.buka = false; $wire.terapkanPeriode('', '', ''); },
             }"
             @keydown.escape.window="buka = false" @click.outside="if (!$event.target.closest('.flatpickr-calendar') && window.matchMedia('(min-width: 640px)').matches) buka = false">
            <div @class(['flex h-[42px] w-full items-center rounded-xl border text-[14px] sm:h-10',
                'border-clay-500 bg-[rgba(181,113,74,.08)] font-semibold text-clay-600' => $aktifPeriode,
                'border-cream-300 bg-cream-50 text-ink-900' => ! $aktifPeriode])>
                <button type="button" @click="buka ? (buka = false) : bukaPanel()" :aria-expanded="buka.toString()" aria-haspopup="dialog"
                        class="flex h-full min-w-0 flex-1 items-center gap-2 border-0 bg-transparent pl-3 pr-2 text-left text-inherit" data-tombol-periode>
                    <x-staf.ikon nama="kalender" ukuran="16" @class(['flex-none', 'text-ink-500' => ! $aktifPeriode]) />
                    <span class="min-w-0 flex-1 truncate">{{ $labelPeriode }}</span>
                    @unless ($aktifPeriode)
                        <svg class="flex-none text-ink-500" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    @endunless
                </button>
                @if ($aktifPeriode)
                    <button type="button" wire:click="terapkanPeriode('')" class="flex h-full w-10 flex-none items-center justify-center rounded-r-xl border-0 bg-transparent text-clay-600 hover:text-brown-800" aria-label="Hapus saringan periode" data-hapus-periode>
                        <x-staf.ikon nama="tutup" ukuran="16" />
                    </button>
                @endif
            </div>

            {{-- Latar redup (HP saja); ketuk menutup lembar --}}
            <div x-show="buka" x-cloak x-transition.opacity class="fixed inset-0 z-40 bg-[rgba(30,22,17,.4)] sm:hidden" @click="buka = false" aria-hidden="true"></div>
            <div x-show="buka" x-cloak role="dialog" aria-modal="true" aria-labelledby="judul-periode" data-panel-periode
                 x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-full sm:translate-y-0 sm:opacity-0" x-transition:enter-end="translate-y-0 sm:opacity-100"
                 x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="translate-y-0 sm:opacity-100" x-transition:leave-end="translate-y-full sm:translate-y-0 sm:opacity-0"
                 class="fixed inset-x-0 bottom-0 z-50 max-h-[88vh] overflow-y-auto rounded-t-[22px] bg-cream-50 px-5 pb-[max(20px,env(safe-area-inset-bottom))] pt-2.5 shadow-[0_-12px_32px_rgba(62,42,28,.18)]
                        sm:absolute sm:inset-x-auto sm:bottom-auto sm:left-0 sm:top-full sm:mt-2 sm:w-[340px] sm:rounded-2xl sm:border sm:border-cream-300 sm:px-4 sm:pb-4 sm:pt-4 sm:shadow-[0_12px_32px_rgba(62,42,28,.16)]">
                <span class="mx-auto mb-3 block h-1 w-10 rounded-full bg-cream-400 sm:hidden" aria-hidden="true"></span>
                <div class="flex items-baseline justify-between gap-3">
                    <h2 id="judul-periode" class="m-0 font-display text-[16px] font-bold normal-case tracking-normal text-ink-900 sm:text-[14px]">Periode menginap</h2>
                    <button type="button" @click="hapus()" class="border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:text-brown-800 pointer-coarse:min-h-11">Hapus</button>
                </div>
                <p class="m-0 mt-1 text-[12.5px] text-ink-500">Reservasi yang malam menginapnya jatuh di periode ini.</p>
                <div class="mt-3 flex flex-col" role="radiogroup" aria-label="Periode menginap">
                    @foreach ($pilihanPeriode as $kode => $x)
                        <label class="flex min-h-11 cursor-pointer items-center gap-3 border-t border-cream-200 py-2 text-[14px] text-ink-900 first:border-t-0">
                            <input type="radio" name="periode-menginap" value="{{ $kode }}" :checked="p === '{{ $kode }}'" @change="pilih('{{ $kode }}')" class="h-[18px] w-[18px] flex-none accent-clay-500">
                            <span class="min-w-0 flex-1">{{ $x['label'] }}</span>
                            @if ($x['rentang'] !== '')
                                <span class="flex-none whitespace-nowrap text-[12.5px] tabular-nums text-ink-500">{{ $x['rentang'] }}</span>
                            @endif
                        </label>
                    @endforeach
                </div>
                <div class="mt-1 grid grid-cols-2 gap-2.5">
                    <label class="block min-w-0 text-[12px] text-ink-500">Dari
                        <x-input-tanggal x-model="d" @change="tanggal()" kosong label="Dari tanggal" class="mt-1 [&_[data-hari-tampil]]:hidden" kelas-isian="h-11 rounded-xl !pr-3 text-[16px] sm:h-10 sm:text-[14px]" />
                    </label>
                    <label class="block min-w-0 text-[12px] text-ink-500">Sampai
                        <x-input-tanggal x-model="s" @change="tanggal()" :min="$periode === 'rentang' ? $dari : null" ::data-min="d || false" kosong label="Sampai tanggal" class="mt-1 [&_[data-hari-tampil]]:hidden" kelas-isian="h-11 rounded-xl !pr-3 text-[16px] sm:h-10 sm:text-[14px]" />
                    </label>
                </div>
                <button type="button" @click="terapkan()" class="mt-4 flex h-12 w-full items-center justify-center rounded-xl border-0 bg-brown-800 font-display text-[14px] font-bold text-cream-50 hover:bg-brown-900 sm:h-10" data-terapkan-periode>
                    <span class="sm:hidden" x-text="jumlah === null ? 'Tampilkan reservasi' : 'Tampilkan ' + jumlah + ' reservasi'">Tampilkan reservasi</span>
                    <span class="max-sm:hidden">Terapkan</span>
                </button>
            </div>
        </div>

        @if ($bolehKelola)
            <a href="{{ route('staf.reservasi-langsung') }}" class="ml-auto inline-flex h-10 items-center gap-2 whitespace-nowrap rounded-xl bg-clay-500 px-4 font-display text-[13px] font-semibold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline max-sm:hidden">
                <x-staf.ikon nama="tambah" ukuran="16" />Reservasi langsung
            </a>
        @endif
    </div>

    {{-- Jumlah dan waktu diperbarui; HP: tombol Reservasi langsung kecil di kanan --}}
    <div class="mb-3 flex items-center justify-between gap-3">
        <p class="m-0 min-w-0 truncate whitespace-nowrap text-[12px] text-ink-500 sm:text-[13px]" data-jumlah-reservasi>
            <strong class="font-semibold text-ink-900">{{ $daftar->total() }} reservasi</strong>@if ($teksPeriode)<span class="max-sm:hidden"> menginap pada {{ $teksPeriode }}</span>@endif
            · Diperbarui {{ now()->format('H.i') }}<span class="max-sm:hidden"> WITA</span>{{ $pantauJalan ? '' : ' · jeda' }}
        </p>
        <x-staf.pantau :jalan="$pantauJalan" :teks="false" class="hidden" />
        @if ($bolehKelola)
            <a href="{{ route('staf.reservasi-langsung') }}" class="inline-flex h-8 flex-none items-center gap-1 whitespace-nowrap rounded-lg bg-clay-500 px-2.5 text-[12px] font-semibold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline sm:hidden pointer-coarse:h-11">
                <x-staf.ikon nama="tambah" ukuran="14" />Reservasi langsung
            </a>
        @endif
    </div>

    {{-- HP: kartu per reservasi --}}
    <div class="flex flex-col gap-2.5 sm:hidden" data-kartu-reservasi>
        @forelse ($daftar as $x)
            @php
                $m = $x->masuk(); $k = $x->keluar();
                $urlDetail = route('staf.reservasi.detail', ['kode' => $x->reservation_code]);
                $km = $kamarDari($x); $n = count($km['nomor']);
            @endphp
            <a href="{{ $urlDetail }}" wire:navigate @click="simpanDaftar()" wire:key="rsv-hp-{{ $x->id }}"
               class="relative block overflow-hidden rounded-2xl border border-cream-300 bg-cream-50 py-3.5 pl-[18px] pr-4 text-ink-900 hover:bg-[#FBF7EE] hover:text-ink-900 hover:no-underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-clay-500">
                <x-staf.status-reservasi :status="$x->status" garis class="absolute inset-y-0 left-0 w-1" />
                <span class="flex items-center justify-between gap-2.5">
                    <span class="min-w-0 truncate text-[15px] font-bold">{{ $x->customer?->full_name }}</span>
                    <x-staf.status-reservasi :status="$x->status" class="flex-none" />
                </span>
                <span class="mt-1 flex min-w-0 items-center gap-1.5 text-[12px] text-ink-500">
                    <span class="whitespace-nowrap font-semibold tabular-nums">{{ $x->reservation_code }}</span>
                    <span aria-hidden="true">·</span>
                    <x-staf.jenis-reservasi :reservasi="$x" class="flex-none" />
                    @if ($x->institution?->name ?? $x->customer?->phone)
                        <span aria-hidden="true">·</span>
                        <span class="min-w-0 truncate">{{ $x->institution?->name ?? $x->customer?->phone }}</span>
                    @endif
                </span>
                <span class="my-2.5 block border-t border-dashed border-cream-200" aria-hidden="true"></span>
                <span class="flex items-end justify-between gap-3">
                    <span class="flex min-w-0 flex-col gap-1 text-[12.5px]">
                        <span class="flex items-center gap-1.5 whitespace-nowrap"><x-staf.ikon nama="kalender" ukuran="14" class="text-ink-500" />{{ $rentangPendek($m, $k) }}@if ($m && $k) · {{ $malam($m, $k) }}@endif</span>
                        <span class="flex min-w-0 items-start gap-1.5">
                            <x-tamu.ikon nama="kasur" ukuran="14" class="mt-0.5 flex-none text-ink-500" />
                            <span class="min-w-0 tabular-nums" data-kamar>
                                @if ($n === 0)
                                    {{ $km['ganti'] }}
                                @elseif ($n <= 4)
                                    {{ implode(', ', $km['nomor']) }}
                                @elseif ($n <= 7)
                                    <strong class="font-semibold">{{ $n }} kamar</strong> · {{ implode(', ', $km['nomor']) }}
                                @else
                                    <strong class="font-semibold">{{ $n }} kamar</strong> · {{ implode(', ', array_slice($km['nomor'], 0, 6)) }}
                                    <span class="whitespace-nowrap font-semibold text-clay-600">+{{ $n - 6 }} lainnya</span>
                                @endif
                            </span>
                        </span>
                    </span>
                    @if ($x->stayInvoice)
                        <span class="flex-none whitespace-nowrap font-display text-[15px] font-extrabold tabular-nums">{{ $rp($x->stayInvoice->total_amount) }}</span>
                    @endif
                </span>
            </a>
        @empty
            <div class="rounded-2xl border border-cream-300 bg-cream-50 px-4 py-10 text-center text-[12px] sm:text-[13px] text-ink-500">Tidak ada reservasi yang cocok.</div>
        @endforelse
    </div>

    {{-- sm ke atas: tabel --}}
    <div class="overflow-hidden rounded-[20px] border border-cream-300 bg-cream-50 max-sm:hidden">
        <div class="@container overflow-x-auto">
            <table class="w-full border-collapse text-[13px] [&_td:not([colspan])]:px-2.5 [&_td:not([colspan])]:py-3.5 [&_th]:px-2.5 [&_td:not([colspan]):first-child]:pl-4 [&_th:first-child]:pl-4 xl:[&_td:not([colspan])]:px-4 xl:[&_th]:px-4">
                <thead>
                    <tr class="h-11 border-b border-cream-300 bg-cream-200 text-left font-display text-[10.5px] font-bold uppercase tracking-[.12em] text-[#7A5A40]">
                        <th class="font-bold">Kode</th>
                        <th class="font-bold">Pemesan</th>
                        <th class="font-bold">Menginap</th>
                        <th class="font-bold">Kamar</th>
                        <th class="font-bold">Status</th>
                        <th class="text-right font-bold">Total</th>
                        <th class="w-10"><span class="sr-only">Detail</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($daftar as $x)
                        @php
                            $m = $x->masuk(); $k = $x->keluar();
                            $urlDetail = route('staf.reservasi.detail', ['kode' => $x->reservation_code]);
                            $km = $kamarDari($x); $n = count($km['nomor']);
                        @endphp
                        <tr wire:key="rsv-{{ $x->id }}" class="cursor-pointer border-t border-cream-200 align-middle first:border-t-0 hover:bg-[#FBF7EE]" x-data data-baris-reservasi
                            @click="if (!$event.target.closest('a')) { simpanDaftar(); Livewire.navigate(@js($urlDetail)); }">
                            <td>
                                <div class="whitespace-nowrap font-bold tabular-nums">{{ $x->reservation_code }}</div>
                                <x-staf.jenis-reservasi :reservasi="$x" class="mt-1" />
                            </td>
                            <td class="max-w-[150px] xl:max-w-[240px]">
                                <div class="truncate font-semibold">{{ $x->customer?->full_name }}</div>
                                <div class="truncate text-[12px] text-ink-500">{{ $x->institution?->name ?? $x->customer?->phone }}</div>
                            </td>
                            <td class="whitespace-nowrap">
                                <div>{{ ReservasiService::rentang($m, $k) }}</div>
                                <div class="text-[12px] text-ink-500">{{ $malam($m, $k) }}</div>
                            </td>
                            <td class="tabular-nums" data-kamar>
                                @if ($n === 0)
                                    {{ $km['ganti'] }}
                                @elseif ($n <= 4)
                                    <span class="whitespace-nowrap">{{ implode(', ', $km['nomor']) }}</span>
                                @elseif ($n <= 12)
                                    <div class="font-bold">{{ $n }} kamar</div>
                                    <div class="line-clamp-2 max-w-[230px] text-[12px] text-ink-500" title="{{ implode(', ', $km['nomor']) }}">{{ implode(', ', $km['nomor']) }}</div>
                                @else
                                    {{-- Daftar lengkap: tooltip posisi tetap (tidak terpotong kartu tabel) dan atribut title --}}
                                    <div x-data="{ tip: false, x: 0, y: 0 }" title="{{ implode(', ', $km['nomor']) }}"
                                         @mouseenter="const r = $el.getBoundingClientRect(); x = Math.min(r.left, window.innerWidth - 276); y = r.bottom + 6; tip = true" @mouseleave="tip = false">
                                        <div class="font-bold">{{ $n }} kamar</div>
                                        <div class="line-clamp-2 max-w-[230px] text-[12px] text-ink-500">{{ implode(', ', array_slice($km['nomor'], 0, 10)) }} <span class="whitespace-nowrap font-semibold text-clay-600">+{{ $n - 10 }} lainnya</span></div>
                                        <div x-show="tip" x-cloak class="pointer-events-none fixed z-50 w-[260px] rounded-xl bg-brown-900 px-3 py-2.5 shadow-[0_12px_32px_rgba(62,42,28,.28)]" :style="`left: ${x}px; top: ${y}px`" role="tooltip">
                                            <span class="block text-[11px] font-bold uppercase tracking-[.08em] text-sand-300">{{ $n }} kamar</span>
                                            <span class="mt-1 block text-[12px] leading-relaxed text-cream-50">{{ implode(', ', $km['nomor']) }}</span>
                                        </div>
                                    </div>
                                @endif
                            </td>
                            <td><x-staf.status-reservasi :status="$x->status" /></td>
                            <td class="whitespace-nowrap text-right font-bold tabular-nums">{{ $x->stayInvoice ? $rp($x->stayInvoice->total_amount) : '—' }}</td>
                            <td class="text-right">
                                <a href="{{ $urlDetail }}" wire:navigate @click="simpanDaftar()" aria-label="Detail {{ $x->reservation_code }}"
                                   class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-cream-400 hover:bg-cream-200 hover:text-clay-600 focus-visible:outline-2 focus-visible:outline-clay-500">
                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <x-staf.baris-kosong kolom="7" jarak="py-10">Tidak ada reservasi yang cocok.</x-staf.baris-kosong>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    {{ $daftar->links('partials.halaman', ['label' => 'reservasi']) }}
</div>
