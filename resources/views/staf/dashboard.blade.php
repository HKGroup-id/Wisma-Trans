@php
    use Illuminate\Support\Str;

    $user = auth()->user();
    // Sapaan menurut jam WITA, sama untuk semua dashboard (tanpa titik)
    $salam = \App\Support\Sapaan::untuk();
    $judul = 'm-0 font-display text-[13px] font-bold uppercase tracking-[.08em]';
    $lalu = fn ($t) => str_replace(' yang lalu', ' lalu', $t->diffForHumans(['parts' => 1]));
    $kesehatan = $admin['kesehatan'] ?? null;
@endphp

<x-layouts.staf title="Dashboard">
@if ($modeAdmin ?? false)
    {{-- Dashboard Admin (tanpa peran Manager): kepala dengan pintasan, empat kartu, Daftar kerja di kiri, satu kartu Operasional di kanan --}}
    @php
        $pintasAdmin = [['+ Tipe kamar', route('staf.tipe-kamar.create')], ['+ Menu', route('staf.layanan.create')], ['+ Pengguna', route('staf.pengguna.create')], ['Pengaturan', route('staf.pengaturan')]];
        $perPeran = $admin['perPeran']->map(fn ($r) => ['kode' => $r->code, 'nama' => $r->name, 'jumlah' => $r->users_count])->values()->all();
    @endphp
    <div class="flex flex-col gap-5" data-dashboard-admin>
        <header class="flex flex-wrap items-start justify-between gap-x-6 gap-y-3" data-kepala-dashboard>
            <div class="min-w-0">
                <h2 class="m-0 font-sans text-[26px] font-semibold normal-case leading-tight tracking-normal text-ink-900">{{ $salam }}, {{ Str::before($user->name, ' ') }}</h2>
                <div class="mt-1.5 flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[13px] text-ink-500">
                    @foreach ($peran as $p)
                        <span class="rounded-full bg-cream-200 px-2.5 py-0.5 text-[12px] font-medium text-ink-900" data-peran>{{ $p }}</span>
                    @endforeach
                    <span x-data="{ jam: @js(now()->format('H.i')) }"
                          x-init="const atur = () => { jam = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Makassar', hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date()).replace(':', '.'); };
                                  setTimeout(() => { atur(); setInterval(atur, 60000); }, (60 - new Date().getSeconds()) * 1000)">
                        {{ now()->translatedFormat('l, j F Y') }} · <span class="tabular-nums" x-text="jam">{{ now()->format('H.i') }}</span> WITA
                    </span>
                </div>
            </div>
            <nav class="flex flex-wrap gap-2" aria-label="Pintasan Admin" data-pintasan-admin>
                @foreach ($pintasAdmin as [$label, $url])
                    <a href="{{ $url }}" class="inline-flex h-9 items-center whitespace-nowrap rounded-lg border border-cream-300 bg-white px-3 text-[13px] font-semibold text-brown-800 hover:border-cream-400 hover:bg-cream-100 hover:text-brown-800 hover:no-underline pointer-coarse:h-11">{{ $label }}</a>
                @endforeach
            </nav>
        </header>

        <livewire:staf.dashboard.kartu-ringkas :ringkas="true" :sistem="$admin['layanan']" :per-peran="$perPeran" />

        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_420px]">
            <div class="min-w-0">
                <livewire:staf.dashboard.kerja-hari-ini :ringkas="true" :peringatan="$admin['peringatan']" />
            </div>
            <aside class="min-w-0" aria-label="Operasional">
                <livewire:staf.dashboard.operasional />
            </aside>
        </div>
    </div>
@elseif (($mode ?? null) === 'fo')
    {{-- Dashboard Front Office: kepala dengan tombol cepat, empat kartu, Daftar kerja di kiri, Tamu hari ini di kanan --}}
    @php
        $tombol = array_values(array_filter([
            $user->can('manage-reservations') ? ['+ Reservasi langsung', route('staf.reservasi-langsung')] : null,
            ['Check-in', route('staf.check-in')],
            ['Check-out', route('staf.check-out')],
            $user->can('take-fnb-order') ? ['Kasir', route('staf.fnb.kasir')] : null,
        ]));
    @endphp
    <div class="flex flex-col gap-5" data-dashboard-peran="fo">
        @include('staf.partials.kepala-dashboard', ['nama' => $user->name, 'peran' => $peran, 'tombol' => $tombol])
        <livewire:staf.dashboard.kartu-ringkas :ringkas="true" mode="fo" />
        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_440px]">
            <div class="min-w-0"><livewire:staf.dashboard.kerja-hari-ini gaya="rapat" /></div>
            <aside class="min-w-0" aria-label="Tamu hari ini"><livewire:staf.dashboard.tamu-hari-ini /></aside>
        </div>
    </div>
@elseif (($mode ?? null) === 'hk')
    {{-- Dashboard Housekeeping: Tugas saya hari ini di kiri; Lainnya hari ini dan Kedatangan hari ini di kanan --}}
    @php
        $tombol = array_values(array_filter([
            $user->can('do-housekeeping-task') ? ['Tugas saya', route('staf.housekeeping.tugas-saya')] : null,
            $user->can('view-cleaning-priority') ? ['Prioritas pembersihan', route('staf.housekeeping.prioritas')] : null,
            $user->can('report-damage') ? ['Lapor kerusakan', route('staf.maintenance.lapor')] : null,
        ]));
    @endphp
    <div class="flex flex-col gap-5" data-dashboard-peran="hk">
        @include('staf.partials.kepala-dashboard', ['nama' => $user->name, 'peran' => $peran, 'tombol' => $tombol])
        <livewire:staf.dashboard.kartu-ringkas :ringkas="true" mode="hk" />
        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_440px]">
            <div class="min-w-0"><livewire:staf.dashboard.tugas-kamar-saya /></div>
            <aside class="flex min-w-0 flex-col gap-5" aria-label="Lainnya dan kedatangan">
                <livewire:staf.dashboard.kerja-hari-ini gaya="lainnya" :kecuali="['tugas-saya']" kosong="Tidak ada pekerjaan lain hari ini." />
                <livewire:staf.dashboard.kedatangan-kamar />
            </aside>
        </div>
    </div>
@elseif (($mode ?? null) === 'fnb')
    {{-- Dashboard F&B: bilah Resto tutup di luar jam buka; Antrean dapur di kiri; Terjadwal, Menu habis, Lainnya di kanan --}}
    @php
        $tombol = array_values(array_filter([
            ['Papan pesanan', route('staf.fnb.papan')],
            $user->can('take-fnb-order') ? ['Kasir', route('staf.fnb.kasir')] : null,
            ['Ketersediaan menu', route('staf.fnb.ketersediaan')],
        ]));
        $buka = \App\Services\Dashboard\DashboardPeran::restoBuka();
        $jamTitik = fn (string $j) => str_replace(':', '.', $j);
    @endphp
    <div class="flex flex-col gap-5" data-dashboard-peran="fnb">
        @include('staf.partials.kepala-dashboard', ['nama' => $user->name, 'peran' => $peran, 'tombol' => $tombol,
            'lencana' => $buka ? ['Buka sampai '.$jamTitik(\App\Services\Layanan\JadwalResto::jamTutup())] : null])
        @unless ($buka)
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded-xl bg-cream-200 px-4 py-3 text-[13px] text-ink-900" role="status" data-resto-tutup>
                <span class="rounded-full bg-[#2B211A] px-2.5 py-0.5 text-[12px] font-semibold text-white">Resto tutup</span>
                <span>Buka lagi {{ $jamTitik(\App\Services\Layanan\JadwalResto::jamBuka()) }} WITA. Pesanan terjadwal untuk pagi ini tetap tampil di bawah.</span>
            </div>
        @endunless
        <livewire:staf.dashboard.kartu-ringkas :ringkas="true" mode="fnb" />
        <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-[minmax(0,1fr)_440px]">
            <div class="min-w-0"><livewire:staf.dashboard.antrean-dapur /></div>
            <aside class="flex min-w-0 flex-col gap-5" aria-label="Terjadwal dan menu">
                <livewire:staf.dashboard.samping-fnb />
                <livewire:staf.dashboard.kerja-hari-ini gaya="lainnya" :kecuali="['antrean', 'terjadwal', 'menu-habis', 'acara-aula']" />
            </aside>
        </div>
    </div>
@else
<div class="flex flex-col gap-5">
    {{-- Kepala: salam, peran, tanggal dan jam WITA (jam diperbarui tiap menit di peramban) --}}
    <header class="flex flex-wrap items-end justify-between gap-x-6 gap-y-2" data-kepala-dashboard>
        <div class="min-w-0">
            <div class="font-display text-xl font-bold tracking-[.02em]">{{ $salam }}, {{ Str::before($user->name, ' ') }}</div>
            @if ($peran->isNotEmpty())
                <div class="mt-1.5 flex flex-wrap gap-1.5" data-peran>
                    @foreach ($peran as $p)
                        <span class="rounded-full bg-cream-200 px-2.5 py-0.5 text-[11px] font-semibold uppercase tracking-[.08em] text-ink-500">{{ $p }}</span>
                    @endforeach
                </div>
            @endif
        </div>
        <div class="text-sm text-ink-500" x-data="{ jam: @js(now()->format('H.i')) }"
             x-init="const atur = () => { jam = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Makassar', hour: '2-digit', minute: '2-digit', hour12: false }).format(new Date()).replace(':', '.'); };
                     setTimeout(() => { atur(); setInterval(atur, 60000); }, (60 - new Date().getSeconds()) * 1000)">
            {{ now()->translatedFormat('l, j F Y') }} · <span class="tabular-nums" x-text="jam">{{ now()->format('H.i') }}</span> WITA
        </div>
    </header>

    <livewire:staf.dashboard.kartu-ringkas />

    <div class="grid grid-cols-1 items-start gap-5 lg:grid-cols-3">
        {{-- Kolom utama: daftar kerja (dan kesehatan sistem untuk Admin) --}}
        <div class="flex min-w-0 flex-col gap-5 lg:col-span-2">
            @if ($kesehatan && $kesehatan['penjadwal']['mati'])
                <div class="flex items-start gap-3 rounded-xl border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.08)] px-4 py-3 text-sm text-status-dirty" role="alert" data-penjadwal-mati>
                    <x-tamu.ikon nama="info" ukuran="18" class="mt-0.5" />
                    <span><strong>{{ \App\Support\KesehatanSistem::PERINGATAN_PENJADWAL }}</strong>
                        <span class="block text-[12px] text-ink-500">{{ $kesehatan['penjadwal']['waktu'] ? 'Denyut terakhir '.$lalu($kesehatan['penjadwal']['waktu']).'.' : 'Belum pernah tercatat berjalan.' }}</span></span>
                </div>
            @endif

            <livewire:staf.dashboard.kerja-hari-ini />

            @if ($kesehatan)
                @php
                    $wa = $kesehatan['whatsapp'];
                    $baris = [
                        ['Penjadwal', $kesehatan['penjadwal']['mati'] ? 'Tidak berjalan' : 'Berjalan',
                            $kesehatan['penjadwal']['waktu'] ? 'Denyut terakhir '.$kesehatan['penjadwal']['waktu']->format('H.i') : 'Belum pernah tercatat', $kesehatan['penjadwal']['mati'] ? 'merah' : 'hijau'],
                        ['Perintah terjadwal terakhir', $kesehatan['perintah'] ? $kesehatan['perintah']['nama'] : 'Belum ada',
                            $kesehatan['perintah'] ? ($kesehatan['perintah']['berhasil'] ? 'Berhasil' : 'Gagal').' · '.$kesehatan['perintah']['waktu']->translatedFormat('j M H.i') : 'Menunggu penjadwal',
                            ! $kesehatan['perintah'] ? 'abu' : ($kesehatan['perintah']['berhasil'] ? 'hijau' : 'merah')],
                        ['WhatsApp (Fonnte)', ! $wa['siap'] ? 'Token belum diisi' : ($wa['terakhir'] ? ($wa['terakhir']['berhasil'] ? 'Terhubung' : 'Gagal') : 'Belum ada kiriman'),
                            $wa['terakhir'] ? $wa['terakhir']['keterangan'].' · '.$wa['terakhir']['waktu']->translatedFormat('j M H.i') : 'Status dicatat saat pesan pertama dikirim',
                            ! $wa['siap'] ? 'abu' : (! $wa['terakhir'] ? 'abu' : ($wa['terakhir']['berhasil'] ? 'hijau' : 'merah'))],
                        ['Email terakhir terkirim', $kesehatan['email'] ? $lalu($kesehatan['email']) : 'Belum tercatat',
                            $kesehatan['email'] ? $kesehatan['email']->translatedFormat('j M Y H.i') : 'Dicatat saat email berikutnya terkirim', $kesehatan['email'] ? 'hijau' : 'abu'],
                        ['ERROR di log hari ini', $kesehatan['error'] === null ? 'Tidak terbaca' : (string) $kesehatan['error'],
                            'storage/logs', $kesehatan['error'] ? 'merah' : 'hijau'],
                    ];
                    $titik = ['hijau' => 'bg-status-available', 'merah' => 'bg-status-dirty', 'abu' => 'bg-cream-400'];
                @endphp
                <section class="wt-card rounded-xl p-5" aria-labelledby="judul-kesehatan" data-kesehatan-sistem>
                    <h2 id="judul-kesehatan" class="{{ $judul }}">Kesehatan sistem</h2>
                    <dl class="m-0 mt-2 divide-y divide-cream-300">
                        @foreach ($baris as [$label, $nilai, $ket, $status])
                            <div class="flex items-start justify-between gap-3 py-2.5" data-status="{{ $status }}">
                                <dt class="flex min-w-0 items-center gap-2 text-[13px]"><span class="h-2 w-2 flex-none rounded-full {{ $titik[$status] }}" aria-hidden="true"></span>{{ $label }}</dt>
                                <dd class="m-0 text-right">
                                    <span @class(['block text-[13px] font-semibold tabular-nums', 'text-status-dirty' => $status === 'merah'])>{{ $nilai }}</span>
                                    <span class="block text-[11px] text-ink-500">{{ $ket }}</span>
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </section>
            @endif
        </div>

        {{-- Kolom samping (di bawah pada layar kecil) --}}
        <aside class="flex min-w-0 flex-col gap-4" aria-label="Ringkasan dan jadwal">
            @if ($operasional)
                <livewire:staf.dashboard.operasional />
            @endif

            <section class="wt-card rounded-xl px-5 py-4" aria-labelledby="judul-jadwal" x-data="{ semua: false }" data-jadwal-hari-ini>
                <h2 id="judul-jadwal" class="{{ $judul }} mb-1">Jadwal hari ini</h2>
                @forelse ($jadwal as $i => $j)
                    <a href="{{ $j['url'] }}" @if ($i >= \App\Services\Dashboard\SampingDashboard::JADWAL_TAMPIL) x-show="semua" x-cloak @endif data-jadwal="{{ $j['jenis'] }}"
                       class="flex items-start gap-3 border-t border-cream-300 py-2.5 text-ink-900 first-of-type:border-t-0 hover:text-clay-600 hover:no-underline">
                        <span class="w-12 flex-none pt-px text-[12px] font-semibold tabular-nums text-ink-500">{{ $j['jam'] ?? 'Hari ini' }}</span>
                        <span class="min-w-0">
                            <span class="block text-[13px] font-semibold">{{ $j['judul'] }}</span>
                            <span class="block truncate text-[12px] text-ink-500">{{ $j['ket'] }}</span>
                        </span>
                    </a>
                @empty
                    <p class="m-0 py-2 text-[13px] text-ink-500">Tidak ada jadwal hari ini.</p>
                @endforelse
                @if (count($jadwal) > \App\Services\Dashboard\SampingDashboard::JADWAL_TAMPIL)
                    <button type="button" @click="semua = ! semua" class="mt-1 border-0 bg-transparent p-0 text-[13px] font-semibold text-olive-600 hover:text-brown-800"
                            x-text="semua ? 'Ringkas' : 'Lihat semua ({{ count($jadwal) }})'">Lihat semua ({{ count($jadwal) }})</button>
                @endif
            </section>

            @if ($aktivitas !== null)
                <section class="wt-card rounded-xl px-5 py-4" aria-labelledby="judul-aktivitas" data-aktivitas>
                    <h2 id="judul-aktivitas" class="{{ $judul }} mb-1">Aktivitas terakhir</h2>
                    @forelse ($aktivitas as $a)
                        <div class="border-t border-cream-300 py-2 text-[13px] first-of-type:border-t-0">
                            <span class="font-semibold">{{ $a['siapa'] }}</span> · {{ $a['apa'] }}
                            <span class="block text-[11px] text-ink-500" title="{{ $a['waktu']->translatedFormat('j M Y H.i') }}">{{ $lalu($a['waktu']) }}</span>
                        </div>
                    @empty
                        <p class="m-0 py-2 text-[13px] text-ink-500">Belum ada aktivitas.</p>
                    @endforelse
                </section>
            @endif

            @if ($admin)
                <section class="wt-card rounded-xl px-5 py-4" aria-labelledby="judul-per-peran" data-staf-per-peran>
                    <div class="mb-1 flex items-baseline justify-between gap-3">
                        <h2 id="judul-per-peran" class="{{ $judul }}">Staf aktif per peran</h2>
                        <a href="{{ route('staf.pengguna.index') }}" class="text-[12px] text-olive-600">Kelola</a>
                    </div>
                    @foreach ($admin['perPeran'] as $r)
                        <a href="{{ route('staf.pengguna.index', ['peran' => $r->code]) }}"
                           class="flex items-center justify-between border-t border-cream-300 py-2 text-[13px] text-ink-900 first-of-type:border-t-0 hover:text-clay-600 hover:no-underline">
                            <span>{{ $r->name }}</span>
                            <span class="font-semibold tabular-nums">{{ $r->users_count }} orang</span>
                        </a>
                    @endforeach
                    @if ($admin['pengaturan'])
                        <p class="mb-0 mt-2 text-[11px] text-ink-500">
                            Pengaturan terakhir diubah {{ $admin['pengaturan']['waktu']->translatedFormat('j M Y, H.i') }}{{ $admin['pengaturan']['oleh'] ? ' oleh '.$admin['pengaturan']['oleh'] : '' }}.
                            <a href="{{ route('staf.pengaturan') }}" class="text-olive-600">Lihat</a>
                        </p>
                    @endif
                </section>
            @endif

            @if ($pintasan->isNotEmpty())
                <section class="wt-card rounded-xl px-5 py-4" aria-labelledby="judul-menu-anda">
                    <h2 id="judul-menu-anda" class="{{ $judul }} mb-2">Menu Anda</h2>
                    @foreach ($pintasan as $g)
                        <div class="border-t border-cream-300 py-2 first-of-type:border-t-0">
                            <div class="mb-1 flex items-center gap-2 text-clay-500">
                                <x-staf.ikon :nama="$g['ikon']" ukuran="15" />
                                <span class="text-[11px] font-semibold uppercase tracking-[.08em] text-ink-500">{{ $g['label'] }}</span>
                            </div>
                            <div class="flex flex-wrap gap-x-3 gap-y-1">
                                @foreach ($g['anak'] as $item)
                                    <a href="{{ $item['url'] }}" class="text-[13px] text-olive-600 hover:text-brown-800 pointer-coarse:py-1.5">{{ $item['label'] }}</a>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </section>
            @endif
        </aside>
    </div>
</div>
@endif
</x-layouts.staf>
