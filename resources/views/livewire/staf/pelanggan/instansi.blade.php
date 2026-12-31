@php
    use App\Livewire\Staf\Pelanggan\Instansi;
    use App\Models\Institution;
    use App\Services\Reservasi\FolioService;

    $rp = fn ($n) => FolioService::rp($n);
    $galat = fn (string $k) => $errors->has($k) ? 'is-invalid' : '';
@endphp

<div>
    {{-- Baris kepala (Model A): judul, jumlah instansi dari daftar yang sudah dimuat, tombol tambah --}}
    <div class="mb-3 flex items-center justify-between gap-3" data-kepala-daftar>
        <div class="min-w-0">
            <h2 class="m-0 font-display text-[17px] font-bold leading-tight text-ink-900">Semua instansi</h2>
            <div class="mt-0.5 text-[12.5px] text-ink-500" data-jumlah-daftar>{{ $daftar->count() }} instansi</div>
        </div>
        <x-staf.tombol-tambah label="Tambah instansi" wire:click="mulaiTambah" />
    </div>
    {{-- Penyaring. HP: cari + tombol Saring (lencana = status terisi + periode bukan bawaan) yang membuka panel
         Status / Periode / rentang tanggal bertumpuk; sm ke atas: pembungkus display: contents, sebaris seperti semula. --}}
    @php $jumlahSaring = ($status !== '' ? 1 : 0) + ($periode !== '12-bulan' ? 1 : 0); @endphp
    <div class="mb-4 flex flex-wrap items-end gap-3" x-data="{ saringBuka: false }">
        <div class="flex w-full items-center gap-2 sm:contents">
        <label class="relative block min-w-0 flex-1 sm:flex-[1_1_240px] sm:max-w-[300px]">
            <span class="sr-only">Cari instansi</span>
            <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
            <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Nama atau kode instansi" class="wt-input pl-9">
        </label>
        <button type="button" @click="saringBuka = ! saringBuka" :aria-expanded="saringBuka" aria-controls="panel-saring-instansi"
                class="inline-flex h-11 flex-none items-center gap-2 rounded border border-cream-300 bg-white px-3.5 text-[13px] font-semibold text-ink-900 hover:bg-cream-100 sm:hidden" data-tombol-saring>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
            Saring
            @if ($jumlahSaring > 0)<span class="flex h-5 min-w-5 items-center justify-center rounded-full bg-clay-500 px-1.5 text-[11px] font-bold text-cream-50" data-jumlah-saring>{{ $jumlahSaring }}</span>@endif
        </button>
        </div>
        <div id="panel-saring-instansi" wire:ignore.self class="w-full flex-col gap-3 max-sm:hidden sm:contents" :class="saringBuka && 'max-sm:flex!'">
        <label class="block">
            <span class="wt-field-label mb-1.5 block">Status</span>
            <select wire:model.live="status" class="wt-input w-full sm:w-[200px]" data-saring-status>
                <option value="">Semua status</option>@foreach (Institution::STATUS as $kode => $label)<option value="{{ $kode }}">{{ $label }}</option>@endforeach
            </select>
        </label>
        <label class="block">
            <span class="wt-field-label mb-1.5 block">Periode pendapatan</span>
            <select wire:model.live="periode" class="wt-input w-full sm:w-[180px]">
                @foreach (Instansi::PERIODE as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select>
        </label>
        @if ($periode === 'rentang')
            <div class="flex items-center gap-1.5 max-sm:w-full">
                <x-input-tanggal wire:model.live="dari" :value="$dari" kosong label="Dari" class="w-full min-w-0 flex-1 sm:w-[170px] sm:flex-none" />
                <span class="text-ink-500">–</span>
                <x-input-tanggal wire:model.live="sampai" :value="$sampai" kosong label="Sampai" class="w-full min-w-0 flex-1 sm:w-[170px] sm:flex-none" />
            </div>
        @endif
        </div>
    </div>

    <div class="wt-card @container overflow-x-auto shadow-wt-xs max-sm:hidden">
        <table class="w-full min-w-[1040px] border-collapse">
            <thead><tr>
                <th class="wt-th">Instansi</th><th class="wt-th">Status</th><th class="wt-th">Skema</th><th class="wt-th">Narahubung utama</th>
                <th class="wt-th text-right">Reservasi</th><th class="wt-th text-right">Malam kamar</th>
                <th class="wt-th text-right" data-kolom-pendapatan>Pendapatan, {{ $labelPeriode }}</th>
                <th class="wt-th text-right">Piutang berjalan</th>
            </tr></thead>
            <tbody>
                @forelse ($daftar as $x)
                    @php $ins = $x['instansi']; @endphp
                    <tr wire:key="ins-{{ $ins->id }}" class="hover:bg-row-hover">
                        <td class="wt-td"><button type="button" wire:click="open({{ $ins->id }})" class="border-0 bg-transparent p-0 pointer-coarse:min-h-11 text-left font-semibold text-ink-900 hover:text-clay-600">{{ $ins->name }}</button>
                            @if ($ins->code)<div class="text-[11px] text-ink-500">{{ $ins->code }}</div>@endif</td>
                        <td class="wt-td"><x-staf.status-instansi :instansi="$ins" /></td>
                        <td class="wt-td text-[13px]">{{ $ins->ringkasSkema() }}</td>
                        <td class="wt-td text-[13px]">{{ $ins->primaryContact?->full_name ?? '—' }}@if ($ins->primaryContact)<div class="text-[11px] text-ink-500">{{ $ins->primaryContact->phone }}</div>@endif</td>
                        <td class="wt-td text-right tabular-nums">{{ $x['reservasi'] }}</td>
                        <td class="wt-td text-right tabular-nums">{{ $x['malam'] }}</td>
                        <td class="wt-td text-right tabular-nums">{{ $rp($x['pendapatan']) }}</td>
                        <td class="wt-td text-right tabular-nums">
                            @if ($x['piutang'] > 0)
                                <a href="{{ route('staf.keuangan.piutang', ['lihat' => $ins->id]) }}" class="font-semibold text-clay-600">{{ $rp($x['piutang']) }}</a>
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-staf.baris-kosong kolom="8">Belum ada instansi.</x-staf.baris-kosong>
                @endforelse
            </tbody>
        </table>
    </div>
    {{-- HP: daftar baris; seluruh baris membuka detail (open), tautan piutang tetap ke Piutang.
         Kode, skema, narahubung, dan jumlah reservasi ada di detail instansi. --}}
    <div class="wt-card shadow-wt-xs sm:hidden" data-daftar-instansi-hp>
        <ul class="m-0 list-none p-0">
            @forelse ($daftar as $x)
                @php $ins = $x['instansi']; @endphp
                <li wire:key="ins-hp-{{ $ins->id }}" wire:click="open({{ $ins->id }})" class="flex min-h-11 cursor-pointer flex-col gap-1 border-t border-cream-200 p-3.5 first:border-t-0 hover:bg-row-hover">
                    <span class="flex items-baseline justify-between gap-3">
                        <button type="button" class="min-w-0 border-0 bg-transparent p-0 text-left text-[14.5px] font-bold text-ink-900">{{ $ins->name }}</button>
                        <span class="flex-none text-[13.5px] font-bold tabular-nums text-ink-900">{{ $rp($x['pendapatan']) }}</span>
                    </span>
                    <span class="flex flex-wrap items-center gap-x-1 gap-y-1 text-[12.5px] text-ink-500">
                        <span class="tabular-nums">{{ $x['malam'] }} malam kamar</span>
                        @if ($x['piutang'] > 0)
                            <span>· piutang <a href="{{ route('staf.keuangan.piutang', ['lihat' => $ins->id]) }}" @click.stop class="font-semibold tabular-nums text-clay-600">{{ $rp($x['piutang']) }}</a></span>
                        @endif
                        @unless ($ins->terverifikasi())<span class="ml-1"><x-staf.status-instansi :instansi="$ins" /></span>@endunless
                    </span>
                </li>
            @empty
                <li class="px-4 py-10 text-center text-[13px] text-ink-500">Belum ada instansi.</li>
            @endforelse
        </ul>
    </div>
    <p class="mt-2 text-[12px] text-ink-500">Reservasi, malam kamar, dan pendapatan (pendapatan diakui, sama dengan Laporan) dihitung untuk {{ $labelPeriode }}. Piutang menunjukkan keadaan saat ini.</p>

    {{-- Formulir tambah / ubah --}}
    @if ($formulir)
        <div class="wt-modal fixed inset-0 z-[350] flex items-center justify-center p-4" x-on:keydown.escape.window="$wire.tutupFormulir()">
            <div wire:click="tutupFormulir" class="absolute inset-0 bg-[rgba(62,42,28,.44)]"></div>
            <form wire:submit="simpan" role="dialog" aria-modal="true" aria-labelledby="ins-form-judul" novalidate
                  class="wt-dialog relative flex max-h-[94dvh] w-[620px] max-w-full animate-wt-fade flex-col overflow-hidden rounded-md border border-cream-300 bg-cream-50 shadow-wt-lg">
                <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-6 py-4">
                    <div id="ins-form-judul" class="min-w-0 flex-1 font-display text-[17px] font-extrabold uppercase tracking-[.04em]">{{ $formulir === 'ubah' ? 'Ubah instansi' : 'Tambah instansi' }}</div>
                    <button type="button" wire:click="tutupFormulir" class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 flex-none items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200" aria-label="Tutup"><x-staf.ikon nama="tutup" ukuran="16" /></button>
                </div>
                <div class="grid min-h-0 flex-1 gap-4 overflow-y-auto px-6 py-5 sm:grid-cols-[140px_1fr]">
                    <x-staf.isian nama="kode" label="Kode (opsional)"><input type="text" wire:model="kode" maxlength="20" placeholder="PTVALE" class="wt-input uppercase {{ $galat('kode') }}"></x-staf.isian>
                    <x-staf.isian nama="nama" label="Nama instansi" wajib><input type="text" wire:model="nama" maxlength="150" aria-required="true" class="wt-input {{ $galat('nama') }}"></x-staf.isian>
                    <x-staf.isian nama="alamat" label="Alamat" class="sm:col-span-2"><input type="text" wire:model="alamat" maxlength="500" class="wt-input {{ $galat('alamat') }}"></x-staf.isian>
                    <x-staf.isian nama="telepon" label="Telepon"><input type="tel" wire:model="telepon" maxlength="20" class="wt-input {{ $galat('telepon') }}"></x-staf.isian>
                    <x-staf.isian nama="email" label="Email"><input type="email" wire:model="email" maxlength="150" class="wt-input {{ $galat('email') }}"></x-staf.isian>
                    <x-staf.isian nama="skema" label="Skema penagihan bawaan" class="sm:col-span-2" wajib>
                        <select wire:model.live="skema" aria-required="true" class="wt-input {{ $galat('skema') }}">
                            @foreach (Institution::SKEMA as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                        </select>
                        @if ($ketSkema = Institution::KETERANGAN_SKEMA[$skema] ?? null)
                            <p class="mb-0 mt-1 text-[12px] text-ink-500" data-keterangan-skema>{{ $ketSkema }}</p>
                        @endif
                    </x-staf.isian>
                    @if ($skema === 'monthly_fixed_date')
                        <x-staf.isian nama="tanggalTagih" label="Tanggal tagih" wajib><input type="number" wire:model="tanggalTagih" min="1" max="31" placeholder="25" aria-required="true" class="wt-input {{ $galat('tanggalTagih') }}"></x-staf.isian>
                        <x-staf.isian nama="jatuhTempo" label="Jatuh tempo (hari, opsional)" bantuan="Dipakai untuk jatuh tempo tagihan bulanan."><input type="number" wire:model="jatuhTempo" min="1" max="365" placeholder="14" class="wt-input {{ $galat('jatuhTempo') }}"></x-staf.isian>
                    @elseif ($skema === 'due_after_checkout')
                        <x-staf.isian nama="jatuhTempo" label="Jatuh tempo (hari setelah check-out)" class="sm:col-span-2" wajib><input type="number" wire:model="jatuhTempo" min="1" max="365" placeholder="14" aria-required="true" class="wt-input w-[160px] {{ $galat('jatuhTempo') }}"></x-staf.isian>
                    @endif
                    @if ($formulir === 'ubah')
                        <p class="m-0 rounded bg-cream-200 px-3 py-2 text-[12px] text-ink-500 sm:col-span-2" data-keterangan-skema>Berlaku untuk reservasi dan tagihan berikutnya. Reservasi, nota, dan tagihan bulanan yang sudah ada tidak berubah.</p>
                    @endif
                </div>
                <div class="flex flex-none gap-2 border-t border-cream-300 px-6 py-4">
                    <button type="submit" class="h-11 flex-1 rounded border-0 bg-clay-500 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600">Simpan</button>
                    <button type="button" wire:click="tutupFormulir" class="h-11 rounded border border-cream-300 bg-transparent px-5 text-[13px] text-brown-800 hover:bg-cream-200">Batal</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Detail dan narahubung --}}
    @if ($i)
        <div class="wt-modal fixed inset-0 z-[340] flex items-center justify-center p-4" x-on:keydown.escape.window="$wire.close()">
            <div wire:click="close" class="absolute inset-0 bg-[rgba(62,42,28,.44)]"></div>
            <div role="dialog" aria-modal="true" aria-labelledby="ins-judul" class="wt-dialog relative flex max-h-[94dvh] w-[780px] max-w-full animate-wt-fade flex-col overflow-hidden rounded-md border border-cream-300 bg-cream-50 shadow-wt-lg">
                @php
                    $terverifikasi = $i->terverifikasi();
                    $tampilVerifikasi = ! $terverifikasi && $bolehVerifikasi && $formVerifikasi === '';
                    $tampilBatalVerifikasi = $terverifikasi && $bolehVerifikasi && $formVerifikasi === '';
                    $menuItem = 'flex min-h-10 w-full items-center rounded-md border-0 bg-transparent px-3 text-left text-[13px] text-ink-900 hover:bg-cream-200';
                @endphp
                <div class="relative z-10 flex flex-none items-start gap-2 border-b border-cream-300 px-4 py-4 sm:gap-3 sm:px-6" data-profil-instansi>
                    <div class="min-w-0 flex-1">
                        <div id="ins-judul" class="font-display text-[17px] font-extrabold uppercase tracking-[.04em]">{{ $i->name }}</div>
                        <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12px] text-ink-500">
                            <span class="wt-lencana bg-[rgba(108,149,196,.16)] text-[#3F6D9E]" data-segmen>Instansi</span>
                            <x-staf.status-instansi :instansi="$i" />
                            @if ($i->code)<span>Kode <span class="font-semibold text-ink-900">{{ $i->code }}</span></span>@endif
                            @if ($terverifikasi)
                                <span data-diverifikasi-oleh>Diverifikasi {{ $i->verifiedBy?->name ?? 'staf' }}, {{ $i->verified_at->translatedFormat('j M Y') }}</span>
                            @endif
                        </div>
                    </div>
                    @if ($tampilVerifikasi)
                        <button type="button" wire:click="mulaiVerifikasi('verifikasi')" class="h-8 flex-none rounded border-0 bg-clay-500 px-3 font-display text-xs font-bold text-cream-50 hover:bg-clay-600 pointer-coarse:h-11" data-tombol-verifikasi>Verifikasi</button>
                    @endif
                    <button type="button" wire:click="mulaiUbah" class="wt-btn-sm hidden h-8 flex-none sm:inline-flex">Ubah data</button>
                    <div x-data="{ buka: false }" class="relative flex-none" @click.outside="buka = false" @keydown.escape.stop="buka = false">
                        <button type="button" @click="buka = !buka" :aria-expanded="buka" aria-haspopup="menu" aria-label="Aksi lain {{ $i->name }}" data-menu-instansi
                                class="flex h-8 w-8 items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200 pointer-coarse:h-11 pointer-coarse:w-11">
                            <x-staf.ikon nama="lainnya" ukuran="16" />
                        </button>
                        <div x-show="buka" x-cloak role="menu" class="absolute right-0 top-[calc(100%+4px)] z-30 w-56 rounded-lg border border-cream-300 bg-cream-50 p-1 shadow-wt-lg">
                            <button type="button" role="menuitem" wire:click="mulaiUbah" @click="buka = false" class="{{ $menuItem }} sm:hidden">Ubah data</button>
                            <button type="button" role="menuitem" wire:click="mulaiGabung" @click="buka = false" class="{{ $menuItem }}" data-mulai-gabung>Gabungkan ke…</button>
                            @if ($tampilBatalVerifikasi)
                                <button type="button" role="menuitem" wire:click="mulaiVerifikasi('batal')" @click="buka = false" class="{{ $menuItem }} !text-status-dirty" data-tombol-batal-verifikasi>Batalkan verifikasi</button>
                            @endif
                        </div>
                    </div>
                    <button type="button" wire:click="close" class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 flex-none items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200" aria-label="Tutup"><x-staf.ikon nama="tutup" ukuran="16" /></button>
                </div>
                <div class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-4 py-5 sm:px-6">
                    {{-- Verifikasi instansi (sekali, lewat telepon ke nomor kantor resmi) atau pembatalannya: tampil saat aksinya dipilih --}}
                    @if ($formVerifikasi !== '')
                        <section class="rounded border border-cream-300 bg-cream-100 p-4 text-[13px]" data-form-verifikasi>
                            @if ($formVerifikasi === 'verifikasi')<p class="m-0 mb-2 text-[12px] text-ink-500">Telepon nomor kantor yang Anda cari sendiri (situs resmi/Google Maps), bukan nomor PIC.</p>@endif
                            <x-staf.isian :nama="$formVerifikasi === 'batal' ? 'alasanVerifikasi' : 'catatanVerifikasi'" :label="$formVerifikasi === 'batal' ? 'Alasan pembatalan' : 'Catatan verifikasi'" wajib>
                                <input type="text" wire:model="catatanVerifikasi" maxlength="255" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->hasAny(['catatanVerifikasi', 'alasanVerifikasi'])])
                                       placeholder="{{ $formVerifikasi === 'batal' ? 'Contoh: nomor kantor ternyata milik instansi lain' : 'Contoh: Telepon 0474-321xxx (nomor dari situs resmi), dijawab Bu Sari bagian umum' }}">
                            </x-staf.isian>
                            <div class="mt-2 flex gap-2">
                                <button type="button" wire:click="simpanVerifikasi" @class(['h-9 rounded border-0 px-3 text-xs font-bold text-cream-50', 'bg-status-dirty' => $formVerifikasi === 'batal', 'bg-brown-800 hover:bg-brown-900' => $formVerifikasi !== 'batal']) data-simpan-verifikasi>
                                    {{ $formVerifikasi === 'batal' ? 'Batalkan verifikasi' : 'Simpan verifikasi' }}
                                </button>
                                <button type="button" wire:click="tutupVerifikasi" class="wt-btn-sm h-9">Batal</button>
                            </div>
                        </section>
                    @endif
                    {{-- Gabungkan instansi duplikat: pilih tujuan (pencarian + saran), lihat yang ikut pindah, lalu konfirmasi --}}
                    @if ($gabung)
                        <section class="rounded border border-cream-300 bg-cream-100 p-4" data-panel-gabung>
                            <div class="mb-2 flex items-center justify-between gap-3">
                                <div class="wt-field-label">Gabungkan {{ $i->name }} ke…</div>
                                <button type="button" wire:click="tutupGabung" class="wt-btn-sm h-8">Batal</button>
                            </div>
                            @error('tujuan')<p class="mb-2 mt-0 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                            @if ($tujuan)
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded bg-cream-50 px-3 py-2 text-[13px]">
                                    <span>Tujuan: <strong>{{ $tujuan->name }}</strong></span>
                                    <button type="button" wire:click="pilihTujuan(null)" class="ml-auto border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline">Ganti</button>
                                </div>
                                <p class="mb-1.5 mt-3 text-[13px]">Yang dipindah ke {{ $tujuan->name }}:</p>
                                <ul class="m-0 grid list-none grid-cols-2 gap-x-4 gap-y-1 p-0 text-[13px] sm:grid-cols-3" data-ringkasan-gabung>
                                    @foreach (['reservasi' => 'reservasi', 'narahubung' => 'narahubung', 'nota' => 'nota', 'tagihan' => 'tagihan bulanan', 'pengingat' => 'pengingat', 'aula' => 'pemesanan aula'] as $kunci => $label)
                                        <li><strong class="tabular-nums">{{ $ringkasanGabung[$kunci] }}</strong> {{ $label }}</li>
                                    @endforeach
                                </ul>
                                <p class="mb-0 mt-2 text-[12px] text-ink-500">
                                    {{ $tujuan->primary_contact_id ? 'Narahubung utama '.$tujuan->name.' tetap.' : ($i->primaryContact ? $i->primaryContact->full_name.' menjadi narahubung utama '.$tujuan->name.'.' : '') }}
                                    {{ $i->name }} lalu dihapus. Tindakan ini tidak bisa dibatalkan.
                                </p>
                                <button type="button" wire:click="gabungkan" wire:confirm="Gabungkan {{ $i->name }} ke {{ $tujuan->name }}? {{ $i->name }} akan dihapus."
                                        class="mt-3 h-10 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600" data-gabungkan>Gabungkan sekarang</button>
                            @else
                                @if ($saranGabung->isNotEmpty())
                                    <ul class="m-0 mb-2.5 flex list-none flex-col gap-1.5 p-0" data-saran-gabung>
                                        @foreach ($saranGabung as $s)
                                            <li class="flex flex-wrap items-center gap-2 text-[13px]"><span class="text-ink-500">Mungkin:</span> <span class="font-semibold">{{ $s->name }}</span>
                                                <button type="button" wire:click="pilihTujuan({{ $s->id }})" class="wt-btn-sm h-7 px-2.5 text-xs">Pilih</button></li>
                                        @endforeach
                                    </ul>
                                @endif
                                <input type="search" wire:model.live.debounce.250ms="cariGabung" placeholder="Ketik nama atau kode instansi tujuan" aria-label="Cari instansi tujuan" class="wt-input h-10">
                                <div class="mt-1.5 flex max-h-[200px] flex-col overflow-y-auto rounded border border-cream-300 bg-cream-50">
                                    @forelse ($hasilGabung as $c)
                                        <button type="button" wire:key="gb-{{ $c->id }}" wire:click="pilihTujuan({{ $c->id }})" class="border-0 border-t border-cream-300 bg-transparent px-3 py-2 text-left text-[13px] first:border-t-0 hover:bg-cream-200">{{ $c->name }}{{ $c->code ? ' · '.$c->code : '' }}</button>
                                    @empty
                                        <p class="m-0 px-3 py-2 text-[12px] sm:text-[13px] text-ink-500">Tidak ada instansi yang cocok.</p>
                                    @endforelse
                                </div>
                            @endif
                        </section>
                    @endif

                    {{-- Belum diverifikasi: batas menginap dan lunas di depan (Institution::batasMalamBaru), skema kredit menunggu verifikasi --}}
                    @unless ($terverifikasi)
                        <section class="rounded border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-4 py-3 text-[13px] text-[#7A520C]" data-peringatan-instansi-baru>
                            <p class="m-0">Belum diverifikasi. Instansi ini hanya boleh menginap paling lama {{ Institution::batasMalamBaru() }} malam dan harus lunas di depan.@if ($i->default_billing_scheme !== 'upfront') Skema {{ Institution::SKEMA[$i->default_billing_scheme] ?? $i->default_billing_scheme }} baru berlaku setelah diverifikasi.@endif</p>
                            @if ($i->verification_note)<p class="mb-0 mt-1.5 text-ink-900" data-catatan-verifikasi>{{ $i->verification_note }}</p>@endif
                        </section>
                    @endunless

                    {{-- Ringkasan semua waktu, aturan hitung sama dengan Daftar Pelanggan (HitunganPelanggan); piutang sama dengan kolom daftar (PiutangService) --}}
                    <section class="grid grid-cols-2 gap-3 sm:grid-cols-4" data-ringkasan-instansi>
                        <div class="rounded border border-cream-300 px-4 py-3" data-kunjungan-instansi>
                            <div class="text-[11px] font-semibold uppercase tracking-widest text-ink-500">Kunjungan</div>
                            <div class="mt-1 text-[15px] font-bold tabular-nums">{{ $profil['kunjungan'] }} kali</div>
                            <div class="text-[11px] text-ink-500">{{ $profil['terakhir'] ? 'terakhir '.\Illuminate\Support\Carbon::parse($profil['terakhir'])->translatedFormat('j M Y') : 'belum pernah menginap' }}</div>
                        </div>
                        <div class="rounded border border-cream-300 px-4 py-3">
                            <div class="text-[11px] font-semibold uppercase tracking-widest text-ink-500">Total malam</div>
                            <div class="mt-1 text-[15px] font-bold tabular-nums">{{ $profil['malam'] }}</div>
                        </div>
                        <div class="rounded border border-cream-300 px-4 py-3">
                            <div class="text-[11px] font-semibold uppercase tracking-widest text-ink-500">Total belanja</div>
                            <div class="mt-1 text-[15px] font-bold tabular-nums" data-total-belanja>{{ $rp($profil['belanja']) }}</div>
                        </div>
                        <div class="rounded border border-cream-300 px-4 py-3">
                            <div class="text-[11px] font-semibold uppercase tracking-widest text-ink-500">Piutang berjalan</div>
                            <div class="mt-1 text-[15px] font-bold tabular-nums" data-piutang-instansi>
                                @if ($piutangIni > 0)
                                    <a href="{{ route('staf.keuangan.piutang', ['lihat' => $i->id]) }}" class="text-status-dirty">{{ $rp($piutangIni) }}</a>
                                @else
                                    {{ $rp(0) }}
                                @endif
                            </div>
                        </div>
                    </section>

                    <section>
                        <div class="wt-field-label mb-2">Data kantor</div>
                        <dl class="m-0 grid gap-x-6 gap-y-2.5 rounded bg-cream-100 px-4 py-3 text-[13px] sm:grid-cols-2" data-data-kantor>
                            <div><dt class="text-[11px] text-ink-500">Skema tagih</dt><dd class="m-0" data-skema-tagih>{{ $i->ringkasSkema() }}</dd></div>
                            <div><dt class="text-[11px] text-ink-500">Telepon kantor</dt><dd class="m-0">{{ $i->phone ?: '—' }}</dd></div>
                            <div><dt class="text-[11px] text-ink-500">Email</dt><dd class="m-0 break-all">{{ $i->email ?: '—' }}</dd></div>
                            <div><dt class="text-[11px] text-ink-500">Alamat</dt><dd class="m-0">{{ $i->address ?: '—' }}</dd></div>
                            @if ($terverifikasi && $i->verification_note)
                                <div class="sm:col-span-2"><dt class="text-[11px] text-ink-500">Catatan verifikasi</dt><dd class="m-0" data-catatan-verifikasi>{{ $i->verification_note }}</dd></div>
                            @endif
                        </dl>
                    </section>

                    <section>
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <div class="wt-field-label">Narahubung ({{ $narahubung->count() }})</div>
                            @unless ($tambahNarahubung)<button type="button" wire:click="mulaiNarahubung" class="border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline" data-tambah-narahubung>+ Tambah narahubung</button>@endunless
                        </div>
                        @error('narahubung')<p class="mb-2 mt-0 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror

                        @if ($tambahNarahubung)
                            <form wire:submit="simpanNarahubung" class="mb-3 grid gap-3 rounded border border-cream-300 p-4 sm:grid-cols-3" novalidate>
                                <x-staf.isian nama="hpNarahubung" label="Nomor HP" wajib><input type="tel" wire:model.blur="hpNarahubung" maxlength="20" placeholder="08xxxxxxxxxx" aria-required="true" class="wt-input {{ $galat('hpNarahubung') }}"></x-staf.isian>
                                @if ($calon && ! $calon->trashed())
                                    <div class="text-[13px] sm:col-span-2 sm:self-end" data-calon>
                                        Pelanggan terdaftar: <strong>{{ $calon->full_name }}</strong>{{ $calon->institution ? ' · narahubung '.$calon->institution->name : '' }}
                                    </div>
                                @else
                                    <x-staf.isian nama="namaNarahubung" label="Nama" wajib><input type="text" wire:model="namaNarahubung" maxlength="100" aria-required="true" class="wt-input {{ $galat('namaNarahubung') }}"></x-staf.isian>
                                    <x-staf.isian nama="emailNarahubung" label="Email (opsional)"><input type="email" wire:model="emailNarahubung" maxlength="150" class="wt-input {{ $galat('emailNarahubung') }}"></x-staf.isian>
                                @endif
                                <div class="flex gap-2 sm:col-span-3">
                                    <button class="h-10 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600">{{ $calon && ! $calon->trashed() ? 'Tautkan '.$calon->full_name : 'Tambah' }}</button>
                                    <button type="button" wire:click="tutupNarahubung" class="wt-btn-sm h-10">Batal</button>
                                </div>
                            </form>
                        @endif

                        <div class="rounded border border-cream-300">
                            @forelse ($narahubung as $n)
                                @php
                                    $utama = $i->primary_contact_id === $n->id;
                                    $narahubungIni = (int) $n->institution_id === (int) $i->id;
                                    // Verifikasi dua tingkat: dikonfirmasi sebagai pegawai instansi INI (Customer::picDikonfirmasiUntuk)
                                    $dikonfirmasi = $n->picDikonfirmasiUntuk($i);
                                    $bolehUtama = $narahubungIni && $n->is_active && ! $utama;
                                    $bolehNonaktif = $narahubungIni && $n->is_active;
                                    $bolehAktif = $narahubungIni && ! $n->is_active;
                                    $bolehBatalPic = $dikonfirmasi && $bolehVerifikasi && $formPic === '';
                                    $inisial = collect(preg_split('/\s+/', trim($n->full_name)))->filter()->take(2)->map(fn ($k) => mb_strtoupper(mb_substr($k, 0, 1)))->join('');
                                @endphp
                                <div wire:key="nh-{{ $n->id }}" class="flex flex-wrap items-start gap-x-3 gap-y-2 border-t border-cream-300 px-4 py-3 text-[13px] first:border-t-0" data-pic-instansi="{{ $n->id }}">
                                    <span @class(['flex h-9 w-9 flex-none items-center justify-center rounded-full font-display text-[12px] font-bold', 'bg-brown-800 text-cream-50' => $n->is_active, 'bg-cream-200 text-ink-500' => ! $n->is_active]) aria-hidden="true">{{ $inisial }}</span>
                                    <div @class(['min-w-0 flex-1 basis-[180px]', 'opacity-60' => ! $n->is_active])>
                                        <div class="flex flex-wrap items-center gap-1.5 font-semibold">{{ $n->full_name }}
                                            @if ($utama)<span class="wt-lencana bg-[rgba(92,158,103,.16)] text-status-available">Utama</span>@endif
                                            @unless ($n->is_active)<span class="wt-lencana bg-[rgba(155,139,120,.20)] text-[#6E604F]">Nonaktif</span>@endunless
                                            <span @class(['wt-lencana', 'bg-[rgba(92,158,103,.16)] text-status-available' => $dikonfirmasi, 'bg-[rgba(232,172,69,.2)] text-[#7A520C]' => ! $dikonfirmasi])
                                                  data-status-pic="{{ $dikonfirmasi ? 'dikonfirmasi' : 'belum' }}">{{ $dikonfirmasi ? 'Dikonfirmasi' : 'Belum dikonfirmasi' }}</span>
                                        </div>
                                        <div class="text-[12px] text-ink-500">{{ $n->phone }}{{ $n->email ? ' · '.$n->email : '' }} · {{ $n->pengajuan }} pengajuan{{ $narahubungIni ? '' : ' · bukan narahubung instansi ini' }}</div>
                                        @if ($dikonfirmasi)
                                            <div class="text-[12px] text-ink-900" data-catatan-konfirmasi-pic>Dikonfirmasi {{ $n->picConfirmedBy?->name ?? 'staf' }}, {{ $n->pic_confirmed_at->translatedFormat('j M Y, H.i') }} · {{ $n->pic_confirmation_note }}</div>
                                        @elseif ($n->pic_confirmation_note && ! $n->pic_confirmed_at)
                                            <div class="text-[12px] text-ink-500">{{ $n->pic_confirmation_note }}</div>
                                        @endif
                                    </div>
                                    <div class="flex flex-none items-center gap-1.5">
                                        @if (! $dikonfirmasi && $bolehVerifikasi && $formPic === '')
                                            <button type="button" wire:click="mulaiKonfirmasiPic({{ $n->id }}, 'konfirmasi')" class="wt-btn-sm h-8 pointer-coarse:h-11" data-tombol-konfirmasi-pic>Konfirmasi</button>
                                        @endif
                                        @if ($bolehUtama || $bolehNonaktif || $bolehAktif || $bolehBatalPic)
                                            <div x-data="{ buka: false }" class="relative" @click.outside="buka = false" @keydown.escape.stop="buka = false">
                                                <button type="button" @click="buka = !buka" :aria-expanded="buka" aria-haspopup="menu" aria-label="Aksi lain {{ $n->full_name }}" data-menu-pic
                                                        class="flex h-8 w-8 items-center justify-center rounded border-0 bg-transparent text-ink-500 hover:bg-cream-200 hover:text-ink-900 pointer-coarse:h-11 pointer-coarse:w-11">
                                                    <x-staf.ikon nama="lainnya" ukuran="16" />
                                                </button>
                                                <div x-show="buka" x-cloak role="menu" class="absolute right-0 top-[calc(100%+4px)] z-20 w-52 rounded-lg border border-cream-300 bg-cream-50 p-1 shadow-wt-lg">
                                                    @if ($bolehUtama)
                                                        <button type="button" role="menuitem" wire:click="jadikanUtama({{ $n->id }})" @click="buka = false" class="{{ $menuItem }}">Jadikan utama</button>
                                                    @endif
                                                    @if ($bolehNonaktif)
                                                        <button type="button" role="menuitem" wire:click="nonaktifkan({{ $n->id }})" @click="buka = false" class="{{ $menuItem }} !text-status-dirty">Nonaktifkan</button>
                                                    @elseif ($bolehAktif)
                                                        <button type="button" role="menuitem" wire:click="aktifkan({{ $n->id }})" @click="buka = false" class="{{ $menuItem }}">Aktifkan lagi</button>
                                                    @endif
                                                    @if ($bolehBatalPic)
                                                        <button type="button" role="menuitem" wire:click="mulaiKonfirmasiPic({{ $n->id }}, 'batal')" @click="buka = false" class="{{ $menuItem }}" data-tombol-batal-konfirmasi-pic>Batalkan konfirmasi</button>
                                                    @endif
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                    @if ($picId === $n->id && $formPic !== '')
                                        <div class="basis-full rounded border border-cream-300 bg-cream-100 p-3" data-form-konfirmasi-pic>
                                            @if ($formPic === 'konfirmasi')
                                                <x-staf.isian nama="caraKonfirmasi" label="Cara konfirmasi" wajib tag="div">
                                                    <div class="flex flex-wrap gap-x-4 gap-y-1">
                                                        @foreach ($caraKonfirmasiPic as $nilai => $label)
                                                            <label class="flex items-center gap-1.5"><input type="radio" wire:model="caraKonfirmasi" value="{{ $nilai }}" class="accent-brown-800"> {{ $label }}</label>
                                                        @endforeach
                                                    </div>
                                                </x-staf.isian>
                                            @endif
                                            <x-staf.isian :nama="$formPic === 'batal' ? 'alasanKonfirmasi' : 'catatanKonfirmasi'" :label="$formPic === 'batal' ? 'Alasan pembatalan' : 'Keterangan'" wajib>
                                                <input type="text" wire:model="catatanPic" maxlength="200" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->hasAny(['catatanKonfirmasi', 'alasanKonfirmasi'])])
                                                       placeholder="{{ $formPic === 'batal' ? 'Contoh: sudah tidak bekerja di instansi ini' : 'Contoh: Telepon 0474-321xxx, Bu Sari bagian umum membenarkan' }}">
                                            </x-staf.isian>
                                            <div class="mt-2 flex gap-2">
                                                <button type="button" wire:click="simpanKonfirmasiPic" @class(['h-9 rounded border-0 px-3 text-xs font-bold text-cream-50', 'bg-status-dirty' => $formPic === 'batal', 'bg-brown-800 hover:bg-brown-900' => $formPic !== 'batal']) data-simpan-konfirmasi-pic>
                                                    {{ $formPic === 'batal' ? 'Batalkan konfirmasi' : 'Simpan konfirmasi' }}
                                                </button>
                                                <button type="button" wire:click="tutupKonfirmasiPic" class="wt-btn-sm h-9">Batal</button>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @empty
                                <p class="m-0 px-4 py-4 text-[12px] sm:text-[13px] text-ink-500">Belum ada narahubung. Tagihan dikirim ke narahubung utama.</p>
                            @endforelse
                        </div>
                        <p class="mb-0 mt-2 text-[12px] text-ink-500">Narahubung yang sudah tidak menjabat dinonaktifkan, bukan dihapus; riwayat reservasi dan notanya tetap utuh.</p>
                    </section>
                    {{-- Riwayat reservasi atas nama instansi ini, dari PIC mana pun; menginap pribadi PIC tidak masuk --}}
                    <section>
                        <div class="wt-field-label mb-2">Riwayat reservasi instansi</div>
                        <div class="overflow-x-auto rounded border border-cream-300">
                            <table class="w-full min-w-[680px] border-collapse text-[13px]" data-riwayat-instansi>
                                <thead><tr><th class="wt-th">Kode</th><th class="wt-th">Dipesan oleh</th><th class="wt-th">Tanggal</th><th class="wt-th">Kamar</th><th class="wt-th text-right">Malam</th><th class="wt-th text-right">Total</th><th class="wt-th">Status</th></tr></thead>
                                <tbody>
                                    @forelse ($riwayat as $r)
                                        @php $baris = $r->rooms->whereNotIn('status', ['cancelled', 'moved']); @endphp
                                        <tr wire:key="ri-{{ $r->id }}">
                                            <td class="wt-td whitespace-nowrap"><a href="{{ route('staf.reservasi', ['cari' => $r->reservation_code, 'status' => '']) }}" class="font-semibold text-clay-600">{{ $r->reservation_code }}</a></td>
                                            <td class="wt-td" data-dipesan-oleh>{{ $r->customer?->full_name ?? '—' }}</td>
                                            <td class="wt-td whitespace-nowrap">{{ $r->masuk()?->translatedFormat('j M Y') ?? '—' }} – {{ $r->keluar()?->translatedFormat('j M Y') ?? '—' }}</td>
                                            <td class="wt-td">{{ $baris->groupBy(fn ($b) => $b->roomType?->name ?? '—')->map(fn ($g, $tipe) => $g->count().' · '.$tipe)->join(', ') ?: '—' }}</td>
                                            <td class="wt-td text-right tabular-nums">{{ $r->rooms->where('status', '!=', 'cancelled')->sum(fn ($b) => $b->malam()) }}</td>
                                            <td class="wt-td text-right tabular-nums">{{ $rp($r->total_nota) }}</td>
                                            <td class="wt-td"><x-staf.status-reservasi :status="$r->status" /></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="wt-td py-6 text-center text-ink-500">Belum ada reservasi atas nama instansi ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>
            </div>
        </div>
    @endif
</div>
