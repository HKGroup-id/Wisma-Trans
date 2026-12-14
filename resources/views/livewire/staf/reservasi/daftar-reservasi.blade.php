@php
    use App\Models\Reservation;
    use App\Services\Reservasi\ReservasiService;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $ringkasKamar = fn (Reservation $x) => $x->rooms->where('status', '!=', 'moved')->isEmpty()
        ? ($x->request ? $x->request->room_count.' kamar diajukan' : '—')
        : $x->rooms->whereNotIn('status', ['moved'])->map(fn ($k) => $k->room?->room_number ?? $k->roomType->code)->join(', ');
@endphp

{{-- Alamat daftar (saringan dan halaman) disimpan agar "Kembali ke daftar reservasi" di halaman detail kembali ke sini --}}
<div x-data="{ simpanDaftar() { try { sessionStorage.setItem('wt.daftarReservasi', location.href); } catch {} } }">
    {{-- Saringan --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <label class="relative block min-w-0 flex-[1_1_240px] sm:max-w-[320px]">
            <span class="sr-only">Cari reservasi</span>
            <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
            <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Kode, nama, HP, atau instansi" class="wt-input pl-9">
        </label>
        <x-staf.pilih model="$wire.status" x-on:change="$wire.$commit()" label="Saring status" class="w-[210px]" :nilai="$status"
                      :pilihan="['aktif' => 'Belum selesai', '' => 'Semua status'] + Reservation::STATUS" />
        <x-staf.pilih model="$wire.jenis" x-on:change="$wire.$commit()" label="Saring jenis" class="w-[190px]" :nilai="$jenis"
                      :pilihan="['' => 'Semua jenis', 'perorangan' => 'Online perorangan', 'langsung' => 'Datang langsung', 'instansi' => 'Instansi']" />
        <span class="whitespace-nowrap text-[13px] text-ink-500">{{ $daftar->total() }} reservasi</span>
        <x-staf.pantau :jalan="$pantauJalan" class="whitespace-nowrap text-[12px] text-ink-500" />
        @if ($bolehKelola)
            <a href="{{ route('staf.reservasi-langsung') }}" class="ml-auto inline-flex h-10 items-center gap-2 whitespace-nowrap rounded bg-clay-500 px-4 font-display text-[13px] font-semibold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline">
                <x-staf.ikon nama="tambah" ukuran="16" />Reservasi langsung
            </a>
        @endif
    </div>

    <div class="wt-card overflow-x-auto">
        <table class="wt-tabel-kartu w-full min-w-[960px] border-collapse">
            <thead>
                <tr>
                    <th class="wt-th">Kode</th>
                    <th class="wt-th">Pemesan</th>
                    <th class="wt-th">Menginap</th>
                    <th class="wt-th">Kamar</th>
                    <th class="wt-th">Status</th>
                    <th class="wt-th text-right">Total kamar</th>
                    <th class="wt-th"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($daftar as $x)
                    @php $m = $x->masuk(); $k = $x->keluar(); @endphp
                    @php $urlDetail = route('staf.reservasi.detail', ['kode' => $x->reservation_code]); @endphp
                    <tr wire:key="rsv-{{ $x->id }}" class="cursor-pointer hover:bg-row-hover" x-data data-baris-reservasi
                        @click="if (!$event.target.closest('a')) { simpanDaftar(); Livewire.navigate(@js($urlDetail)); }">
                        <td class="wt-td wt-kartu-judul">
                            <div class="font-semibold tabular-nums">{{ $x->reservation_code }}</div>
                            <div class="text-[11px] text-ink-500">{{ $x->booking_channel === 'walk_in' ? 'Datang langsung' : ($x->request ? 'Instansi' : 'Online') }}</div>
                        </td>
                        <td class="wt-td" data-label="Pemesan">
                            <div class="font-semibold">{{ $x->customer?->full_name }}</div>
                            <div class="text-[11px] text-ink-500">{{ $x->institution?->name ?? $x->customer?->phone }}</div>
                        </td>
                        <td class="wt-td whitespace-nowrap" data-label="Menginap">
                            <div>{{ ReservasiService::rentang($m, $k) }}</div>
                            <div class="text-[11px] text-ink-500">{{ $m && $k ? $m->diffInDays($k).' malam' : '' }}</div>
                        </td>
                        <td class="wt-td max-w-[200px] truncate tabular-nums" data-label="Kamar" title="{{ $ringkasKamar($x) }}"><span>{{ $ringkasKamar($x) }}</span></td>
                        <td class="wt-td" data-label="Status"><x-staf.status-reservasi :status="$x->status" /></td>
                        <td class="wt-td text-right tabular-nums" data-label="Total kamar"><span>{{ $x->stayInvoice ? $rp($x->stayInvoice->total_amount) : '—' }}</span></td>
                        <td class="wt-td wt-kartu-aksi text-right"><a href="{{ $urlDetail }}" wire:navigate @click="simpanDaftar()" class="wt-btn-sm hover:no-underline">Detail</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="wt-td py-10 text-center text-sm text-ink-500">Tidak ada reservasi yang cocok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $daftar->links('partials.halaman') }}
</div>
