@php
    use App\Models\Payment;
    use App\Services\Layanan\LaundryService;
    use App\Support\InfoLaundry;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    // Dari Cek Pesanan: lihat saja, token tidak boleh muncul di halaman ini
    $hanyaLihat ??= false;
    $item = $order->items->first();
    $menginap = $order->order_type === 'in_house';
    $kamar = $order->reservationRoom?->room?->room_number;
    $batal = $order->status === 'cancelled';
    $ditimbang = in_array($order->status, ['in_progress', 'ready', 'delivered'], true);
    [$kunci, $label] = $order->keadaanTamu();
    $urutan = ['pending' => 0, 'in_progress' => 1, 'ready' => 2, 'delivered' => 3];
    $posisi = $urutan[$order->status] ?? -1;
    $langkah = [
        ['Diterima', $menginap ? 'Diambil dari kamar '.$kamar : 'Diantar ke resepsionis'],
        ['Ditimbang', 'Dicuci dan disetrika'],
        [$menginap ? 'Siap diantar' : 'Siap diambil', $menginap ? 'Diantar ke kamar' : 'Ambil di resepsionis'],
        ['Selesai', 'Terima kasih'],
    ];
    $bayarBerhasil = $order->invoice?->payments->firstWhere('status', 'success');
    $pantau = ! $batal && $order->status !== 'delivered' && ! $bayar;
    $menungguBayar = LaundryService::menungguBayar($order);
    $selesaiKira = LaundryService::perkiraanSelesai($order);
    $luarJam = $order->created_by === null && InfoLaundry::diLuarJam($order->order_date);
@endphp

<x-layouts.guest :title="$title">
<div @class(['wt-teks-ringkas wt-container animate-wt-masuk py-10 sm:py-14', 'max-w-[980px]' => $bayar, 'max-w-[760px]' => ! $bayar])
     x-data>
    {{-- Status dari laundry tampil tanpa muat ulang manual (StatusTamu::pesanan, dicek tiap 10 detik) --}}
    @if ($pantau)
        <x-pantau-status :url="route('pesanan.versi', array_filter(['kode' => $order->kodeUrl(), 't' => $hanyaLihat ? null : $order->access_token]))" :data="\App\Services\Realtime\StatusTamu::pesanan($order)" />
    @endif

    @auth
        <a href="{{ route('pesanan') }}" class="mb-4 inline-flex items-center gap-1.5 pointer-coarse:min-h-11 text-[13px] text-ink-500 hover:text-clay-600">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>Pesanan saya
        </a>
    @endauth
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <div class="wt-eyebrow">Laundry</div>
            <h1 class="mb-0 mt-1.5 font-display text-2xl font-extrabold tracking-[.02em] tabular-nums break-all">{{ $order->order_code }}</h1>
            <div class="mt-1 text-sm text-ink-500">{{ $order->order_date->translatedFormat('l, j F Y · H.i') }} WITA · {{ $menginap ? 'Kamar '.$kamar : 'Tamu dari luar' }}</div>
        </div>
        @if ($urlNota)
            <a href="{{ $urlNota }}" target="_blank" rel="noopener" class="inline-flex h-9 items-center gap-2 rounded-full bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900 hover:text-cream-50 hover:no-underline">Unduh tagihan (PDF)</a>
        @endif
    </div>

    @if ($hanyaLihat)
        <x-tamu.mode-lihat jenis="laundry" :kode="$order->kodeUrl()" :hp="$order->customer?->phone" :telepon="$wisma['telepon'] ?? '0822-9222-4111'" />
    @endif

    @if ($bayar)
        {{-- Lihat saja: tanpa token, endpoint bayar dan cek memeriksa izin di session --}}
        <x-bayar-online :url-bayar="route('pesanan.bayar', array_filter(['kode' => $order->kodeUrl(), 't' => $hanyaLihat ? null : $order->access_token]))"
                        :url-cek="route('pesanan.cek', array_filter(['kode' => $order->kodeUrl(), 't' => $hanyaLihat ? null : $order->access_token]))"
                        :jumlah="(int) $order->invoice->total_amount" :batas="$order->batasBayar()" :tagihan="$tagihan"
                        judul="Bayar laundry" label-jumlah="Tagihan laundry"
                        keterangan="Atau bayar tunai/QRIS di resepsionis. Cucian kami kerjakan setelah tagihan dibayar.">
            <dl class="m-0 mt-5 flex flex-col gap-1.5 border-t border-cream-300 pt-4 text-xs">
                <div class="flex justify-between gap-3"><dt class="text-ink-500">{{ $item?->service?->name }}</dt><dd class="m-0 text-right font-semibold">{{ $item?->note }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Harga</dt><dd class="m-0 font-semibold tabular-nums">{{ $rp($item?->unit_price) }}/kg</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Nomor tagihan</dt><dd class="m-0 min-w-0 break-all text-right font-semibold tabular-nums">{{ $order->invoice->invoice_number }}</dd></div>
            </dl>
        </x-bayar-online>
    @else
        <div @class(['rounded-lg border px-5 py-4',
            'border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.08)]' => $batal,
            'border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)]' => ! $batal && $kunci === 'belum-bayar',
            'border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)]' => ! $batal && $kunci !== 'belum-bayar']) role="status">
            <div class="font-display text-base font-bold">{{ $label }}</div>
            <p class="mb-0 mt-1 text-sm text-ink-900/80">
                @switch($order->status)
                    @case('pending') {{ $luarJam ? InfoLaundry::teksLuarJam($menginap, $kamar) : ($menginap ? 'Petugas kami segera mengambil cucian ke kamar '.$kamar.'.' : 'Antar cucian ke resepsionis Wisma Trans. Kami menimbang cucian Anda, lalu mengirim tagihan ke WhatsApp Anda.') }} @break
                    @case('in_progress') @if ($menungguBayar) Cucian sudah ditimbang. Mohon dibayar agar cucian segera kami kerjakan. @else Cucian sedang dicuci.@if ($selesaiKira) Perkiraan selesai {{ $selesaiKira->translatedFormat('l, j M · H.i') }} WITA.@endif @endif @break
                    @case('ready') {{ $menginap ? 'Petugas kami segera mengantar cucian ke kamar Anda.' : 'Cucian Anda siap diambil di resepsionis Wisma Trans. '.InfoLaundry::BATAS_SIMPAN }} @break
                    @case('delivered') Terima kasih sudah memakai layanan laundry Wisma Trans. @break
                    @default Pesanan laundry ini dibatalkan.
                @endswitch
                @if ($kunci === 'belum-bayar' && ! $bayar) Anda juga bisa membayar tunai/QRIS di resepsionis. @endif
            </p>
        </div>
    @endif

    @unless ($batal)
        <ol class="mt-8 grid grid-cols-4 gap-2 p-0" aria-label="Tahapan laundry">
            @foreach ($langkah as $i => [$nama, $ket])
                @php $kini = $i === $posisi && $order->status !== 'delivered'; @endphp
                <li class="relative flex list-none flex-col items-center text-center">
                    @if ($i > 0)<span @class(['absolute right-1/2 top-[15px] h-0.5 w-full -translate-x-[16px]', 'bg-status-available' => $posisi >= $i, 'bg-cream-300' => $posisi < $i])></span>@endif
                    <span @class(['relative z-[1] flex h-8 w-8 items-center justify-center rounded-full border-2 text-xs font-bold',
                        'border-status-available bg-status-available text-cream-50' => $posisi > $i || $order->status === 'delivered',
                        'border-clay-500 bg-cream-50 text-clay-600 ring-4 ring-[rgba(181,113,74,.15)]' => $kini,
                        'border-cream-300 bg-cream-50 text-ink-500' => $posisi < $i])>
                        @if ($posisi > $i || $order->status === 'delivered')
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                        @else
                            {{ $i + 1 }}
                        @endif
                    </span>
                    <span @class(['mt-2 text-[13px] font-semibold leading-tight', 'text-ink-500' => $posisi < $i])>{{ $nama }}</span>
                    <span class="mt-0.5 hidden text-xs leading-tight text-ink-500 sm:block">{{ $ket }}</span>
                </li>
            @endforeach
        </ol>
    @endunless

    @unless ($bayar)
        <div class="wt-card mt-8 overflow-hidden">
            @php
                // Belum ditimbang: perkiraan berat × harga dengan rumus tagihan yang sama (LaundryService::hitung, minimal 2 kg)
                $perkiraan = ! $ditimbang && ! $batal && $item ? \App\Services\Layanan\LaundryService::hitung((float) $item->quantity, (float) $item->unit_price) : null;
            @endphp
            <div class="flex items-center justify-between gap-4 px-5 py-3.5 text-sm" @if ($perkiraan) data-perkiraan-laundry @endif>
                <div>
                    <div class="font-semibold">{{ $item?->service?->name }}</div>
                    @if ($perkiraan)
                        <div class="text-xs tabular-nums text-ink-500">Perkiraan {{ \App\Services\Layanan\LaundryService::kg($perkiraan['ditagih']) }} × {{ $rp($perkiraan['harga']) }}/kg</div>
                    @else
                        <div class="text-xs text-ink-500">{{ $item?->note }} · {{ $rp($item?->unit_price) }}/kg</div>
                    @endif
                </div>
                <div class="text-right">
                    @if ($perkiraan)
                        <div class="text-[11px] font-semibold uppercase tracking-[.06em] text-ink-500">Perkiraan</div>
                        <div class="font-display text-lg font-extrabold tabular-nums">{{ $rp($perkiraan['subtotal']) }}</div>
                        <div class="text-xs text-ink-500">menunggu ditimbang</div>
                    @else
                        <div class="font-display text-lg font-extrabold tabular-nums">{{ $rp($item?->subtotal) }}</div>
                        <div class="text-xs text-ink-500">{{ $ditimbang ? 'hasil timbang' : '' }}</div>
                    @endif
                </div>
            </div>
            @if ($perkiraan)
                <div class="border-t border-cream-300 px-5 py-2.5 text-xs text-ink-500">Ini hanya perkiraan. Tagihan akhir mengikuti hasil timbang, minimal {{ \App\Services\Layanan\LaundryService::kg(\App\Services\Layanan\LaundryService::MIN_KG) }}.</div>
            @endif
            @if ($order->note)
                <div class="border-t border-cream-300 px-5 py-3 text-sm"><span class="text-ink-500">Catatan:</span> {{ $order->note }}</div>
            @endif
            <div class="flex flex-wrap justify-between gap-3 border-t border-cream-300 bg-cream-100 px-5 py-3.5 text-sm">
                <span class="text-ink-500">Pembayaran</span>
                <span class="font-semibold">
                    @if ($order->payment_mode === 'charge_to_room')
                        Digabung ke tagihan kamar {{ $kamar }}
                    @elseif ($bayarBerhasil)
                        Lunas · {{ $bayarBerhasil->labelMetode() }}
                    @elseif ($order->invoice)
                        Belum dibayar
                    @else
                        Setelah ditimbang
                    @endif
                </span>
            </div>
        </div>
    @endunless

    <x-ajakan-akun :hp="$order->customer?->phone" class="mt-8" />

    <p class="mt-8 text-center text-xs text-ink-500">{{ $hanyaLihat ? 'Halaman ini dibuka dari Cek pesanan dan berlaku sementara.' : 'Simpan tautan halaman ini untuk memantau cucian.' }} Ada kendala? Hubungi {{ $wisma['telepon'] ?? 'resepsionis' }}.</p>
</div>
</x-layouts.guest>
