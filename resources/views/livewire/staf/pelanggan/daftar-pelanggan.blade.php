@php
    use App\Services\Reservasi\FolioService;

    $rp = fn ($n) => FolioService::rp($n);
    $tgl = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->translatedFormat('j M Y') : '—';
    $lencanaSegmen = fn (bool $b2b) => $b2b ? 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]' : 'bg-[rgba(181,113,74,.14)] text-clay-600';
    $galat = fn (string $k) => $errors->has($k) ? 'is-invalid' : '';
@endphp

<div>
    {{-- Detail pelanggan sebagai halaman (bukan modal): daftar disembunyikan, saringan tetap tersimpan di alamat --}}
    @if ($c)
        <div wire:key="plg-detail-{{ $c->id }}" x-init="$el.scrollIntoView({ block: 'start' })" class="scroll-mt-20" data-halaman-pelanggan>
            <button type="button" wire:click="close" class="mb-3 inline-flex items-center gap-1.5 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline pointer-coarse:min-h-11" data-kembali-daftar>
                <span aria-hidden="true">←</span> Kembali ke daftar pelanggan
            </button>
            <section aria-labelledby="plg-judul" class="flex w-full max-w-[1080px] flex-col rounded-md border border-cream-300 bg-cream-50 shadow-wt-xs">
                <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-4 py-4 sm:px-6">
                    <div class="min-w-0 flex-1">
                        <h2 id="plg-judul" class="m-0 flex flex-wrap items-center gap-2 font-display text-[17px] font-extrabold uppercase tracking-[.04em]">
                            {{ $c->full_name }}
                            <span class="wt-lencana {{ $lencanaSegmen(false) }} font-sans text-[11px] normal-case tracking-normal" data-segmen>Perorangan</span>
                            @unless ($c->is_active)<span class="wt-lencana bg-[rgba(155,139,120,.20)] font-sans text-[11px] normal-case tracking-normal text-[#6E604F]">Nonaktif</span>@endunless
                        </h2>
                    </div>
                </div>

                <div class="flex flex-col gap-5 px-4 py-5 sm:px-6">
                    {{-- Profil --}}
                    <section>
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <div class="wt-field-label">Kontak</div>
                            @unless ($ubah)<button type="button" wire:click="mulaiUbah" class="wt-btn-sm h-8">Ubah kontak</button>@endunless
                        </div>
                        @if ($ubah)
                            <form wire:submit="simpanUbah" class="grid gap-3 rounded border border-cream-300 p-4 sm:grid-cols-2" novalidate>
                                <x-staf.isian nama="nama" label="Nama" wajib><input type="text" wire:model="nama" maxlength="100" aria-required="true" class="wt-input {{ $galat('nama') }}"></x-staf.isian>
                                <x-staf.isian nama="hp" label="Nomor HP / WhatsApp" wajib><input type="tel" wire:model="hp" maxlength="20" placeholder="08xxxxxxxxxx" aria-required="true" class="wt-input {{ $galat('hp') }}"></x-staf.isian>
                                <x-staf.isian nama="email" label="Email"><input type="email" wire:model="email" maxlength="150" class="wt-input {{ $galat('email') }}"></x-staf.isian>
                                <div class="flex flex-wrap items-center gap-2 sm:col-span-2">
                                    <button class="h-10 rounded border-0 bg-clay-500 px-4 font-display text-xs font-bold text-cream-50 hover:bg-clay-600">Simpan</button>
                                    <button type="button" wire:click="tutupUbah" class="wt-btn-sm h-10">Batal</button>
                                    <span class="text-xs text-ink-500">Perubahan hanya untuk data pelanggan; akun login tamu tidak ikut berubah.</span>
                                </div>
                            </form>
                        @else
                            <dl class="m-0 grid grid-cols-2 gap-x-6 gap-y-2 text-[13px] sm:grid-cols-4" data-blok-kontak>
                                <div class="min-w-0"><dt class="text-[11px] text-ink-500">HP</dt><dd class="m-0 tabular-nums">{{ $c->phone }}</dd></div>
                                <div class="min-w-0"><dt class="text-[11px] text-ink-500">Email</dt><dd class="m-0 break-all">{{ $c->email ?: '—' }}</dd></div>
                                <div class="min-w-0"><dt class="text-[11px] text-ink-500">Kamar langganan</dt><dd class="m-0" data-kamar-langganan>{{ ($k = $profil['kamar']) ? $k['nomor'].' · '.trim((\App\Models\RoomType::find($k['tipe_id'])?->name ?? '').', '.\App\Models\Room::labelKasur($k['kasur']), ', ') : '—' }}</dd></div>
                                <div class="min-w-0"><dt class="text-[11px] text-ink-500">Akun tertaut</dt><dd class="m-0">{{ $c->user_id ? 'Ya' : 'Tidak' }}</dd></div>
                            </dl>
                        @endif
                    </section>

                    {{-- Ringkasan kunjungan pribadi (HitunganPelanggan, sama dengan baris daftar); belanja hanya Manager --}}
                    <section @class(['grid grid-cols-2 gap-3', 'sm:grid-cols-4' => $manager, 'sm:grid-cols-3' => ! $manager]) data-ringkasan-profil>
                        @foreach (array_filter([
                            ['Kunjungan', $ringkasan['kunjungan'] ?: '—'],
                            ['Malam', $ringkasan['malam']],
                            ['Terakhir', $tgl($ringkasan['terakhir'])],
                            $manager ? ['Belanja', $rp($ringkasan['belanja'])] : null,
                        ]) as [$l, $v])
                            <div class="rounded border border-cream-300 px-4 py-3"><div class="text-[11px] font-semibold uppercase tracking-widest text-ink-500">{{ $l }}</div><div class="mt-1 text-[15px] font-bold tabular-nums">{{ $v }}</div></div>
                        @endforeach
                    </section>

                    {{-- Riwayat menginap, terbaru di atas --}}
                    <section>
                        <div class="wt-field-label mb-2">Riwayat menginap pribadi</div>
                        <div class="overflow-x-auto rounded border border-cream-300">
                            <table class="w-full min-w-[720px] border-collapse text-[13px]" data-riwayat-menginap>
                                <thead><tr><th class="wt-th">Kode reservasi</th><th class="wt-th">Tanggal</th><th class="wt-th">Kamar / tipe</th><th class="wt-th text-right">Malam</th><th class="wt-th text-right">Total</th><th class="wt-th">Status</th></tr></thead>
                                <tbody>
                                    @forelse ($riwayat as $r)
                                        @php $baris = $r->rooms->where('status', '!=', 'cancelled'); @endphp
                                        <tr wire:key="rw-{{ $r->id }}">
                                            <td class="wt-td whitespace-nowrap">
                                                <a href="{{ route('staf.reservasi', ['cari' => $r->reservation_code, 'status' => '']) }}" class="font-semibold text-clay-600">{{ $r->reservation_code }}</a>
                                            </td>
                                            <td class="wt-td whitespace-nowrap">{{ $r->masuk()?->translatedFormat('j M Y') ?? '—' }} – {{ $r->keluar()?->translatedFormat('j M Y') ?? '—' }}</td>
                                            <td class="wt-td">{{ $baris->where('status', '!=', 'moved')->map(fn ($b) => trim(($b->room?->room_number ?? '').' · '.($b->roomType?->name ?? ''), ' ·'))->filter()->unique()->join(', ') ?: '—' }}</td>
                                            <td class="wt-td text-right tabular-nums">{{ $baris->sum(fn ($b) => $b->malam()) }}</td>
                                            <td class="wt-td text-right tabular-nums">{{ $rp($r->total_nota) }}</td>
                                            <td class="wt-td"><x-staf.status-reservasi :status="$r->status" /></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="wt-td py-6 text-center text-ink-500">Belum ada riwayat menginap pribadi.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <p class="mb-0 mt-2 text-[12px] text-ink-500">Reservasi rombongan yang dipesan untuk instansi tidak tampil di sini; dihitung di instansinya.</p>
                    </section>
                </div>
            </section>
        </div>
    @else
        <div wire:key="plg-daftar">
        {{-- Penyaring: segmen (chip), tamu berulang, status, dan cari nama atau HP (instansi: nama atau telepon kantor) --}}
        {{-- HP: chip satu baris yang bisa digeser (menjorok ke tepi kanan, gradasi), lalu cari + tombol Saring yang membuka
             panel Status / Hapus saringan. sm ke atas: pembungkus display: contents, urutan dan tampilan seperti semula. --}}
        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-2" x-data="{ saringBuka: false }">
            <div class="relative -mr-3.5 sm:contents">
            <div class="flex flex-nowrap gap-2 overflow-x-auto pr-3.5 [scrollbar-width:none] sm:contents [&::-webkit-scrollbar]:hidden">
            @foreach (['' => 'Semua', 'perorangan' => 'Perorangan', 'instansi' => 'Instansi'] as $nilai => $label)
                <button type="button" wire:click="pilihSegmen('{{ $nilai }}')" aria-pressed="{{ $segmen === $nilai ? 'true' : 'false' }}"
                        @class(['wt-btn-sm h-9 flex-none whitespace-nowrap rounded-full px-4', 'border-brown-800 bg-brown-800 text-cream-50 hover:bg-brown-900' => $segmen === $nilai]) data-chip-segmen="{{ $nilai ?: 'semua' }}">{{ $label }}</button>
            @endforeach
            <button type="button" wire:click="$toggle('berulang')" aria-pressed="{{ $berulang ? 'true' : 'false' }}"
                    @class(['wt-btn-sm h-9 flex-none whitespace-nowrap rounded-full px-4', 'border-brown-800 bg-brown-800 text-cream-50 hover:bg-brown-900' => $berulang]) title="Tamu berulang (≥ 2 kunjungan)" data-chip-berulang>Tamu berulang<span class="max-sm:hidden"> (≥ 2 kunjungan)</span></button>
            </div>
            <span class="pointer-events-none absolute inset-y-0 right-0 w-10 bg-linear-to-l from-cream-100 to-transparent sm:hidden" aria-hidden="true"></span>
            </div>
            <div class="flex items-center gap-2 sm:contents">
            <label class="relative block min-w-0 flex-1 sm:order-last sm:ml-auto sm:flex-[1_1_240px] sm:max-w-[300px]">
                <span class="sr-only">Cari pelanggan</span>
                <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
                <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari nama atau HP..." class="wt-input pl-9">
            </label>
            <button type="button" @click="saringBuka = ! saringBuka" :aria-expanded="saringBuka" aria-controls="panel-saring-pelanggan"
                    class="inline-flex h-11 flex-none items-center gap-2 rounded border border-cream-300 bg-white px-3.5 text-[13px] font-semibold text-ink-900 hover:bg-cream-100 sm:hidden" data-tombol-saring>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4"/></svg>
                Saring
                @if ($status !== '')<span class="flex h-5 min-w-5 items-center justify-center rounded-full bg-clay-500 px-1.5 text-[11px] font-bold text-cream-50" data-jumlah-saring>1</span>@endif
            </button>
            </div>
            <div id="panel-saring-pelanggan" wire:ignore.self class="flex-col gap-2.5 max-sm:hidden sm:contents" :class="saringBuka && 'max-sm:flex!'">
            <select wire:model.live="status" class="wt-input h-9 w-full sm:w-[140px]" aria-label="Status">
                <option value="">Semua status</option><option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option>
            </select>
            @if ($cari.$segmen.$status !== '' || $berulang)
                <button type="button" wire:click="resetSaringan" class="wt-btn-sm h-9 max-sm:self-start">Hapus saringan</button>
            @endif
            </div>
        </div>
        @if ($bolehLaporan)
            <div class="mb-3 text-right"><a href="{{ route('staf.laporan.pelanggan') }}" class="wt-sentuh text-[13px] font-semibold" data-tautan-laporan-pelanggan>Laporan pelanggan lengkap</a></div>
        @endif

        <div class="wt-card @container overflow-x-auto shadow-wt-xs max-sm:hidden">
            <table class="w-full min-w-[860px] border-collapse">
                <thead><tr>
                    <th class="wt-th">Nama</th><th class="wt-th">Segmen</th>
                    <th class="wt-th text-right">Kunjungan</th><th class="wt-th text-right">Total malam</th><th class="wt-th">Terakhir menginap</th>
                    @if ($manager)<th class="wt-th text-right">Total belanja</th>@endif
                </tr></thead>
                <tbody>
                    @forelse ($daftar as $x)
                        @php
                            $instansi = $x->jenis === 'instansi';
                            // Baris orang membuka detail pelanggan; baris instansi membuka detail Instansi (hanya Manager)
                            $klik = $instansi ? ($bolehInstansi ? route('staf.pelanggan.instansi', ['buka' => $x->id]) : null) : true;
                        @endphp
                        <tr wire:key="plg-{{ $x->jenis }}-{{ $x->id }}" data-baris-pelanggan="{{ $x->jenis }}-{{ $x->id }}"
                            @if ($klik === true) wire:click="open({{ $x->id }})" @endif
                            @class(['hover:bg-row-hover', 'cursor-pointer' => $klik])>
                            <td class="wt-td">
                                @if ($instansi && $klik)
                                    <a href="{{ $klik }}" class="font-semibold text-clay-600">{{ $x->nama }}</a>
                                @else
                                    <span @class(['font-semibold', 'text-clay-600' => $klik])>{{ $x->nama }}</span>
                                @endif
                                @unless ($x->aktif)<span class="wt-lencana ml-1.5 bg-[rgba(155,139,120,.20)] text-[#6E604F]">Nonaktif</span>@endunless
                            </td>
                            <td class="wt-td"><span class="wt-lencana {{ $lencanaSegmen($instansi) }}" data-segmen>{{ $instansi ? 'Instansi' : 'Perorangan' }}</span></td>
                            <td class="wt-td text-right tabular-nums" data-kunjungan>{{ (int) $x->kunjungan ?: '—' }}</td>
                            <td class="wt-td text-right tabular-nums">{{ (int) $x->kunjungan ? (int) $x->malam : '—' }}</td>
                            <td class="wt-td whitespace-nowrap text-[13px]">{{ $tgl($x->terakhir) }}</td>
                            @if ($manager)<td class="wt-td text-right tabular-nums">{{ $rp($x->belanja) }}</td>@endif
                        </tr>
                    @empty
                        <x-staf.baris-kosong :kolom="$manager ? 6 : 5">Tidak ada pelanggan yang cocok.</x-staf.baris-kosong>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{-- HP: daftar baris; klik sama dengan tabel (orang: open, instansi: tautan Instansi bila boleh) --}}
        <div class="wt-card shadow-wt-xs sm:hidden" data-daftar-pelanggan-hp>
            <ul class="m-0 list-none p-0">
                @forelse ($daftar as $x)
                    @php
                        $instansi = $x->jenis === 'instansi';
                        $klik = $instansi ? ($bolehInstansi ? route('staf.pelanggan.instansi', ['buka' => $x->id]) : null) : true;
                        $isiBaris = 'flex flex-col gap-1 p-3.5 text-left';
                    @endphp
                    <li wire:key="plg-hp-{{ $x->jenis }}-{{ $x->id }}" class="border-t border-cream-200 first:border-t-0">
                        @if ($instansi && $klik)<a href="{{ $klik }}" class="{{ $isiBaris }} text-ink-900 hover:bg-row-hover hover:text-ink-900 hover:no-underline">
                        @elseif ($klik === true)<button type="button" wire:click="open({{ $x->id }})" class="{{ $isiBaris }} w-full border-0 bg-transparent hover:bg-row-hover">
                        @else<div class="{{ $isiBaris }}">
                        @endif
                            <span class="flex items-baseline justify-between gap-3">
                                <span class="min-w-0">
                                    <span @class(['text-[14.5px] font-bold', 'text-clay-600' => $klik, 'text-ink-900' => ! $klik])>{{ $x->nama }}</span>
                                    @unless ($x->aktif)<span class="wt-lencana ml-1.5 bg-[rgba(155,139,120,.20)] text-[#6E604F]">Nonaktif</span>@endunless
                                </span>
                                @if ($manager)<span class="flex-none text-[13.5px] font-bold tabular-nums text-ink-900">{{ $rp($x->belanja) }}</span>@endif
                            </span>
                            <span class="flex items-baseline justify-between gap-3 text-[12.5px] text-ink-500">
                                <span class="min-w-0">{{ $instansi ? 'Instansi' : 'Perorangan' }} · {{ (int) $x->kunjungan ?: '—' }} kunjungan · {{ (int) $x->kunjungan ? (int) $x->malam : '—' }} malam</span>
                                <span class="flex-none whitespace-nowrap">{{ $tgl($x->terakhir) }}</span>
                            </span>
                        @if ($instansi && $klik)</a>@elseif ($klik === true)</button>@else</div>@endif
                    </li>
                @empty
                    <li class="px-4 py-10 text-center text-[13px] text-ink-500">Tidak ada pelanggan yang cocok.</li>
                @endforelse
            </ul>
        </div>
        <p class="mt-2 text-[12px] text-ink-500">Reservasi pribadi dihitung ke orangnya, reservasi atas nama instansi dihitung ke instansinya. Setiap reservasi dihitung satu kali.</p>
        {{ $daftar->links('partials.halaman') }}
        </div>
    @endif
</div>
