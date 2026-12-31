@php
    use App\Models\MaintenanceRequest;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $adaSaringan = collect($saring)->filter(fn ($v) => $v !== '')->isNotEmpty();
    // Alamat halaman ini dengan saringan sekarang, sebagian diganti (halaman kembali ke 1)
    $dengan = fn (array $ganti) => route('staf.maintenance.riwayat', array_filter(array_merge($saring, $ganti), fn ($v) => $v !== '' && $v !== null));
    $tombolJenis = ['' => 'Semua'] + MaintenanceRequest::JENIS;
    $labelKode = fn ($r) => match (true) {
        $r->isJalurCepat() => ['Jalur cepat', 'bg-[rgba(232,172,69,.18)] text-[#7A520C]'],
        $r->maintenance_type === 'preventive' => [MaintenanceRequest::JENIS['preventive'], 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]'],
        default => [MaintenanceRequest::JENIS['corrective'], 'bg-[rgba(181,113,74,.14)] text-clay-600'],
    };
    // Lokasi: [kamar (tebal) atau null, keterangan]. Kamar dari laporan atau dari unitnya; selain kamar: nama area.
    $lokasi = function ($r) {
        $kamar = $r->room ?? $r->unit?->room;
        if ($kamar) {
            return ['Kamar '.$kamar->room_number, $r->unit?->unit_label];
        }
        if ($r->maintenance_type === 'preventive' && $r->schedule) {
            return [null, $r->schedule->area_label];
        }
        if ($r->unit) {
            return [null, $r->unit->area_label];
        }

        return [null, preg_match('/^Area (.+?): /u', (string) $r->damage_description, $m) ? $m[1] : 'Area umum'];
    };
@endphp

<x-layouts.staf title="Riwayat Perawatan">
<div>
    @if ($judul)
        <h2 class="mb-3 mt-0 font-display text-[15px] font-extrabold uppercase tracking-[.06em]">{{ $judul }}</h2>
    @endif

    {{-- Saringan lewat query string; kartu ringkasan mengikuti saringan --}}
    <form method="GET" class="mb-2 flex flex-wrap items-center gap-3 lg:flex-nowrap" data-saringan-riwayat>
        <input type="hidden" name="jenis" value="{{ $saring['jenis'] }}">
        @if ($saring['lengkapi'])<input type="hidden" name="lengkapi" value="1">@endif
        <label class="relative block min-w-0 max-sm:basis-full sm:flex-[1_1_240px] sm:max-w-[300px] lg:min-w-[200px] lg:flex-1">
            <span class="sr-only">Cari kode, kamar, atau pekerjaan</span>
            <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
            <input type="search" name="cari" value="{{ $saring['cari'] }}" maxlength="100" placeholder="Cari kode, kamar, atau pekerjaan" class="wt-input pl-9">
        </label>
        <nav class="flex w-full rounded-lg border border-cream-300 bg-cream-50 p-0.5 sm:inline-flex sm:w-auto lg:flex-none" aria-label="Jenis perawatan" data-saring-jenis>
            @foreach ($tombolJenis as $v => $l)
                <a href="{{ $dengan(['jenis' => $v]) }}" @if ($saring['jenis'] === $v) aria-current="page" @endif
                   @class(['inline-flex h-8 flex-1 items-center justify-center whitespace-nowrap rounded-md px-3.5 text-[13px] font-semibold hover:no-underline max-sm:px-2 sm:flex-none',
                       'bg-brown-800 text-cream-50 hover:text-cream-50' => $saring['jenis'] === $v, 'text-ink-500 hover:text-ink-900' => $saring['jenis'] !== $v])>{{ $l }}</a>
            @endforeach
        </nav>
        <x-staf.pilih name="kamar" kirim label="Saring kamar" class="wt-isian-bebas w-[calc(50%-6px)] sm:w-[160px] lg:flex-none" :nilai="$saring['kamar']"
                      :pilihan="['' => 'Semua kamar'] + $daftarKamar->mapWithKeys(fn ($n, $id) => [$id => 'Kamar '.$n])->all()" />
        <div x-data="rentangTanggal({ kirim: true })" class="wt-isian-kecil relative w-[calc(50%-6px)] sm:w-[220px] lg:flex-none" data-rentang-tanggal>
            <input type="hidden" name="dari" x-ref="dari" value="{{ $saring['dari'] }}">
            <input type="hidden" name="sampai" x-ref="sampai" value="{{ $saring['sampai'] }}">
            <svg class="pointer-events-none absolute left-3 top-1/2 z-[1] -translate-y-1/2 text-clay-600" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4.5" width="18" height="16.5" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/></svg>
            <input type="text" x-ref="tampil" placeholder="Tanggal selesai" aria-label="Rentang tanggal selesai" autocomplete="off" class="wt-input pl-9 pr-8 tabular-nums max-sm:pl-8 max-sm:pr-6">
            @if ($saring['dari'] !== '' || $saring['sampai'] !== '')
                <button type="button" @click="kosongkan()" class="absolute right-2 top-1/2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded border-0 bg-transparent text-ink-500 hover:text-ink-900" aria-label="Kosongkan rentang tanggal">
                    <x-staf.ikon nama="tutup" ukuran="14" />
                </button>
            @endif
        </div>
        @if ($adaSaringan)
            <a href="{{ route('staf.maintenance.riwayat') }}" class="wt-sentuh whitespace-nowrap text-[13px] font-semibold" data-reset-saringan>Reset</a>
        @endif
    </form>
    @if ($saring['lengkapi'])
        <div class="mb-2">
            <a href="{{ $dengan(['lengkapi' => '']) }}" class="wt-lencana bg-[rgba(232,172,69,.18)] text-[#7A520C] hover:no-underline" data-chip-lengkapi aria-label="Hapus saringan perlu dilengkapi">Perlu dilengkapi ✕</a>
        </div>
    @endif

    {{-- Kartu ringkasan: label kecil kapital → angka → keterangan --}}
    {{-- HP (< 640px): satu kartu total biaya + pita perlu dilengkapi, data sama dengan kartu di bawah --}}
    <div class="mb-4 mt-3 flex flex-col gap-2.5 sm:hidden" data-ringkasan-riwayat-hp>
        <div class="wt-card px-4 py-3.5">
            <div class="text-[11px] font-semibold uppercase tracking-[.06em] text-ink-500 max-sm:text-[11px]">Total biaya</div>
            <div class="mt-1 break-words font-display text-2xl font-extrabold tabular-nums max-sm:text-2xl">{{ $rp($totalBiaya) }}</div>
            <div class="mt-0.5 text-[12px] text-ink-500 max-sm:text-[12px]">dari <b class="font-semibold text-ink-900">{{ $jumlah }} perawatan selesai</b> · {{ $jumlahPerbaikan }} perbaikan, {{ $jumlahRutin }} rutin</div>
            <div class="mt-3 grid grid-cols-2 divide-x divide-cream-200 border-t border-cream-200 pt-2.5">
                <div class="min-w-0 pr-3"><div class="text-[11.5px] text-ink-500 max-sm:text-[11.5px]">Vendor</div><div class="text-[14px] font-bold tabular-nums max-sm:text-[14px]">{{ $rp($biayaVendor) }}</div></div>
                <div class="min-w-0 pl-3"><div class="text-[11.5px] text-ink-500 max-sm:text-[11.5px]">Staf</div><div class="text-[14px] font-bold tabular-nums max-sm:text-[14px]">{{ $rp($biayaStaf) }}</div></div>
            </div>
        </div>
        @if ($perluLengkapi > 0)
            <div class="flex items-center gap-3 rounded-lg border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.14)] px-3 py-2.5 text-[#7A520C]">
                <span class="flex h-[26px] w-[26px] flex-none items-center justify-center rounded-full bg-[#E8AC45] text-[12px] font-bold tabular-nums text-cream-50">{{ $perluLengkapi }}</span>
                <span class="min-w-0 flex-1 leading-tight">
                    <span class="block text-[13px] font-bold max-sm:text-[13px]">Perlu dilengkapi</span>
                    <span class="block text-[11.5px] max-sm:text-[11.5px]">Jalur cepat, biaya belum diisi</span>
                </span>
                <a href="{{ $dengan(['lengkapi' => '1']) }}" class="wt-sentuh flex-none text-[13px] font-semibold text-[#7A520C] hover:text-[#7A520C]">Lihat ›</a>
            </div>
        @endif
    </div>

    <div class="mb-4 mt-3 grid grid-cols-1 gap-3 max-sm:hidden sm:grid-cols-3 lg:max-w-[900px]">
        <div class="wt-card min-w-0 px-4 py-3" data-kartu="selesai">
            <div class="text-[11px] font-semibold uppercase tracking-[.06em] text-ink-500">Perawatan selesai</div>
            <div class="mt-1 break-words font-display text-2xl font-extrabold tabular-nums">{{ $jumlah }}</div>
            <div class="text-[12px] text-ink-500">{{ $jumlahPerbaikan }} perbaikan · {{ $jumlahRutin }} perawatan rutin</div>
        </div>
        <div class="wt-card min-w-0 px-4 py-3" data-kartu="biaya">
            <div class="text-[11px] font-semibold uppercase tracking-[.06em] text-ink-500">Total biaya</div>
            <div class="mt-1 break-words font-display text-2xl font-extrabold tabular-nums">{{ $rp($totalBiaya) }}</div>
            <div class="text-[12px] text-ink-500">Vendor {{ $rp($biayaVendor) }} · Staf {{ $rp($biayaStaf) }}</div>
        </div>
        <div @class(['wt-card min-w-0 px-4 py-3', '!border-[rgba(232,172,69,.55)] !bg-[rgba(232,172,69,.12)]' => $perluLengkapi > 0]) data-kartu="lengkapi">
            <div @class(['text-[11px] font-semibold uppercase tracking-[.06em]', 'text-[#7A520C]' => $perluLengkapi > 0, 'text-ink-500' => $perluLengkapi === 0])>Perlu dilengkapi</div>
            <div @class(['mt-1 break-words font-display text-2xl font-extrabold tabular-nums', 'text-[#7A520C]' => $perluLengkapi > 0])>{{ $perluLengkapi }}</div>
            <div class="text-[12px] text-ink-500">Jalur cepat, biaya belum diisi · <a href="{{ $dengan(['lengkapi' => '1']) }}" class="font-semibold pointer-coarse:-mx-2 pointer-coarse:px-2 pointer-coarse:py-4">Lihat</a></div>
        </div>
    </div>

    {{-- HP (< 768px): daftar baris dari $riwayat yang sama --}}
    <div class="wt-card divide-y divide-cream-300 overflow-hidden md:hidden" data-daftar-riwayat-hp>
        @forelse ($riwayat as $r)
            @php
                [$label, $gaya] = $labelKode($r);
                [$kamarTeks, $lokasiTeks] = $lokasi($r);
                $belumLengkap = $r->isJalurCepat() && $r->cost === null;
                $hasil = $r->isJalurCepat() ? $r->catatanTambahan() : $r->resolution_note;
            @endphp
            <div @class(['px-3.5 py-3', 'bg-[rgba(232,172,69,.08)]' => $belumLengkap])>
                <div class="flex items-center gap-2">
                    <span class="text-[12px] font-semibold tabular-nums text-ink-500">{{ $r->request_code }}</span>
                    <span class="wt-lencana whitespace-nowrap {{ $gaya }}">{{ $label }}</span>
                    <span class="ml-auto whitespace-nowrap text-[12px] tabular-nums text-ink-500">{{ $r->completed_at?->translatedFormat('j M Y') }}</span>
                </div>
                <div class="mt-1 line-clamp-2 text-[14px] font-semibold leading-snug max-sm:text-[14px]">{{ $r->deskripsiTanpaArea() }}</div>
                <div class="mt-0.5 text-[13px] text-ink-900">
                    @if ($kamarTeks)<span class="font-semibold">{{ $kamarTeks }}</span>@if ($lokasiTeks) · @endif @endif{{ $lokasiTeks }}
                </div>
                @if (filled($hasil))
                    <div class="mt-0.5 line-clamp-2 text-[12px] text-ink-500">Hasil: {{ $hasil }}</div>
                @endif
                <div class="mt-2 flex items-center justify-between gap-3">
                    <span class="min-w-0 text-[12px] text-ink-500">
                        @if ($r->vendor_name)
                            <span class="text-ink-900">{{ $r->vendor_name }}</span> · Vendor
                        @elseif ($belumLengkap && $r->handler)
                            <span class="text-ink-900">{{ $r->handler->name }}</span> (menyetujui)
                        @elseif ($r->handler)
                            <span class="text-ink-900">{{ $r->handler->name }}</span> · Staf
                        @else
                            —
                        @endif
                    </span>
                    <span class="flex-none text-right tabular-nums">
                        @if ($belumLengkap)
                            <a href="{{ route('staf.maintenance.index', ['tab' => 'completed', 'jalur' => 'belum', 'cari' => $r->request_code, 'lengkapi' => 1]) }}"
                               class="wt-btn-sm inline-flex !border-clay-500 !text-clay-600 hover:no-underline">Lengkapi biaya</a>
                        @elseif ((float) $r->cost > 0)
                            <span class="text-[14px] font-bold max-sm:text-[14px]">{{ $rp($r->cost) }}</span>
                        @else
                            <span class="text-[12px] text-ink-500">Tanpa biaya</span>
                        @endif
                    </span>
                </div>
            </div>
        @empty
            <p class="m-0 px-4 py-10 text-center text-sm text-ink-500">Belum ada perawatan selesai{{ $adaSaringan ? ' yang cocok dengan saringan' : '' }}.</p>
        @endforelse
    </div>

    <div class="wt-card @container overflow-x-auto max-md:hidden">
        <table class="w-full min-w-[860px] border-collapse">
            <thead>
                <tr>
                    <th class="wt-th">Kode</th>
                    <th class="wt-th">Selesai</th>
                    <th class="wt-th">Pekerjaan &amp; lokasi</th>
                    <th class="wt-th">Dikerjakan oleh</th>
                    <th class="wt-th text-right">Biaya</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($riwayat as $r)
                    @php
                        [$label, $gaya] = $labelKode($r);
                        [$kamarTeks, $lokasiTeks] = $lokasi($r);
                        $belumLengkap = $r->isJalurCepat() && $r->cost === null;
                    @endphp
                    <tr @class(['align-top', 'bg-[rgba(232,172,69,.08)]' => $belumLengkap, 'hover:bg-row-hover' => ! $belumLengkap]) @if ($belumLengkap) data-perlu-lengkapi @endif>
                        <td class="wt-td whitespace-nowrap">
                            <div class="font-semibold tabular-nums">{{ $r->request_code }}</div>
                            <span class="wt-lencana mt-1 whitespace-nowrap {{ $gaya }}">{{ $label }}</span>
                        </td>
                        <td class="wt-td whitespace-nowrap tabular-nums">{{ $r->completed_at?->translatedFormat('j M Y') }}</td>
                        <td class="wt-td max-w-[380px]">
                            <div class="line-clamp-2 font-semibold">{{ $r->deskripsiTanpaArea() }}</div>
                            <div class="mt-0.5 text-[13px] text-ink-900">
                                @if ($kamarTeks)<span class="font-semibold">{{ $kamarTeks }}</span>@if ($lokasiTeks) · @endif @endif{{ $lokasiTeks }}
                            </div>
                            {{-- Jalur cepat: hanya catatan tambahan, tanpa penanda "Jalur cepat" --}}
                            @if (filled($hasil = $r->isJalurCepat() ? $r->catatanTambahan() : $r->resolution_note))
                                <div class="mt-0.5 line-clamp-2 text-[12px] text-ink-500">Hasil: {{ $hasil }}</div>
                            @endif
                        </td>
                        <td class="wt-td">
                            @if ($r->vendor_name)
                                <div>{{ $r->vendor_name }}</div><div class="text-[11px] text-ink-500">Vendor</div>
                            @elseif ($belumLengkap && $r->handler)
                                <div>{{ $r->handler->name }} <span class="text-ink-500">(menyetujui)</span></div>
                            @elseif ($r->handler)
                                <div>{{ $r->handler->name }}</div><div class="text-[11px] text-ink-500">Staf</div>
                            @else
                                <span class="text-ink-500">—</span>
                            @endif
                        </td>
                        <td class="wt-td whitespace-nowrap text-right tabular-nums">
                            @if ($belumLengkap)
                                <a href="{{ route('staf.maintenance.index', ['tab' => 'completed', 'jalur' => 'belum', 'cari' => $r->request_code, 'lengkapi' => 1]) }}"
                                   class="wt-btn-sm inline-flex !border-clay-500 !text-clay-600 hover:no-underline" data-lengkapi-biaya>Lengkapi biaya</a>
                            @elseif ((float) $r->cost > 0)
                                {{ $rp($r->cost) }}
                            @else
                                <span class="text-ink-500">Tanpa biaya</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <x-staf.baris-kosong kolom="5" jarak="py-10">Belum ada perawatan selesai{{ $adaSaringan ? ' yang cocok dengan saringan' : '' }}.</x-staf.baris-kosong>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <span class="text-[12px] sm:text-[13px] text-ink-500" data-jumlah-tampil>Menampilkan {{ $riwayat->count() }} dari {{ $riwayat->total() }} perawatan</span>
        {{ $riwayat->links('partials.halaman', ['tanpaRingkas' => true]) }}
    </div>
</div>
</x-layouts.staf>
