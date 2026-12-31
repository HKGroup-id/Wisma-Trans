@php
    use App\Models\Payment;
    use App\Models\ServiceOrder;
    use App\Services\Keuangan\PembayaranMidtrans;
    use App\Services\Layanan\JadwalResto;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    // Dari Cek Pesanan: lihat saja, token tidak boleh muncul di halaman ini
    $hanyaLihat ??= false;
    $dibayar = $order->sudahDibayar();
    $batal = $order->status === 'cancelled';
    $ambil = $order->serving_type === 'take_away';
    $antar = $order->serving_type === 'room_service';
    // Tamu menginap yang menagihkan ke kamar: langsung diproses dapur tanpa menunggu pembayaran
    $tagihKamar = $order->payment_mode === 'charge_to_room';
    $nomorKamar = $order->reservationRoom?->room?->room_number;
    $masukDapur = $dibayar || $tagihKamar;
    $bayarBerhasil = $order->invoice?->payments->firstWhere('status', 'success');
    $batasBayar = $order->batasBayar();
    // Belum dibayar: tamu memilih metode dan melihat nomor VA atau QRIS langsung di halaman ini
    $siapBayar = ! $masukDapur && ! $batal && PembayaranMidtrans::siap();
    $total = (int) ($order->invoice?->total_amount ?? $order->items->sum('subtotal'));
    $hp = $order->customer?->phone;
    $hpSamar = $hp ? substr($hp, 0, 4).str_repeat('•', max(0, strlen($hp) - 7)).substr($hp, -3) : '—';

    // Langkah progres (tiga tahap): Bayar → Disiapkan dapur → tahap akhir sesuai penyajian. $aktif = indeks langkah yang
    // sedang berjalan; 3 = semua selesai. Tagihan kamar mulai dari langkah 2 (langkah 1 selesai: "Ditagihkan ke kamar").
    // Langkah dapur (ServiceOrder::terjadwalBelumMulai, sama dengan Pesanan saya): "Disiapkan dapur" hanya saat dapur
    // memproses; sebelum itu "Terjadwal" (pesan nanti yang waktunya belum tiba) atau "Antre dapur".
    $langkah = [
        $tagihKamar ? ['Ditagihkan ke kamar', 'Kamar'] : ['Bayar', 'Bayar'],
        match (true) {
            $order->status !== 'pending' => ['Disiapkan dapur', 'Dapur'],
            $order->terjadwalBelumMulai() => ['Terjadwal', 'Jadwal'],
            default => ['Antre dapur', 'Antre'],
        },
        match (true) {
            $antar => ['Diantar ke kamar', 'Antar'],
            $ambil => ['Siap diambil', 'Ambil'],
            default => ['Disajikan di meja', 'Sajikan'],
        },
    ];
    $aktif = match (true) {
        ! $masukDapur => 0,
        $order->status === 'delivered' => 3,
        $order->status === 'ready' => 2,
        default => 1,
    };

    // Pesan nanti / pra-pesan: label Terjadwal sampai mulai disiapkan; batal sendiri hanya tagihan kamar, 60 menit sebelumnya
    $terjadwal = $order->terjadwalBelumMulai() && ! $batal;
    $waktuJadwal = JadwalResto::teks($order->order_date);
    $praPesan = $order->reservationRoom?->reservation && $order->reservationRoom->reservation->status === 'confirmed';
    // Dibatalkan tamu sendiri (penanda di catatan); selain itu pembatalan oleh restoran atau sistem
    $batalTamu = JadwalResto::waktuBatalTamu($order);
    // Makan di tempat: nomor meja dari awal catatan; catatan untuk restoran tanpa awalan meja
    $meja = $order->serving_type === 'dine_in' ? $order->nomorMeja() : null;
    $catatanPesanan = $order->catatanTanpaMeja();
    $penyajian = (ServiceOrder::SERVING[$order->serving_type] ?? $order->serving_type).($meja ? ' · Meja '.$meja : '');
    // Lencana kepala: "Antar ke kamar 102", "Ambil di tempat", "Makan di tempat · Meja 5"
    $penyajianLengkap = $antar && $nomorKamar ? 'Antar ke kamar '.$nomorKamar : $penyajian;
    $dijadwalkan = JadwalResto::terjadwal($order);
    // Waktu disiapkan untuk ringkasan pembayaran: jadwal, "Segera setelah dibayar", atau perkiraan siap dari dapur
    $teksDisiapkan = match (true) {
        $dijadwalkan => $order->order_date->translatedFormat('D, j M').' · '.$order->order_date->format('H.i'),
        ! $masukDapur => 'Segera setelah dibayar',
        default => null,
    };
    // Perkiraan siap / disiapkan pukul / sedang disiapkan / diproses setelah pembayaran (PesananMakananService::teksWaktuTamu)
    $waktuTamu = \App\Services\Layanan\PesananMakananService::teksWaktuTamu($order);
    [$judul, $pesan, $warna] = match (true) {
        $terjadwal && $masukDapur && $dibayar => ['Pembayaran diterima', 'Pembayaran diterima. Pesanan akan disiapkan untuk '.$waktuJadwal.'.'
            .($praPesan && $antar ? ' Pesanan diantar ke kamar setelah Anda check-in.' : ''), 'available'],
        $terjadwal && $masukDapur => ['Terjadwal', 'Pesanan '.$order->order_code.' dijadwalkan disiapkan '.$waktuJadwal.'.'
            .($praPesan && $antar ? ' Pesanan diantar ke kamar setelah Anda check-in.' : ''), 'available'],
        $batalTamu !== null => ['Pesanan dibatalkan', 'Anda membatalkan pesanan ini. Biaya tidak ditagihkan ke kamar.', 'dirty'],
        // Dibayar setelah batas waktu (PembayaranMidtrans::bayarSetelahBatas): pesanan tetap batal, dana dikembalikan
        $batal && $order->bayarTerlambat() !== null => ['Pesanan dibatalkan', \App\Services\Notifikasi\NotifikasiLayanan::TEKS_BAYAR_TERLAMBAT, 'dirty'],
        $batal && ($tagihKamar || $dibayar) => ['Pesanan dibatalkan', 'Pesanan ini dibatalkan restoran. Hubungi resepsionis bila ada pertanyaan.', 'dirty'],
        $batal => ['Pesanan dibatalkan', 'Pembayaran tidak diterima sampai batas waktu. Silakan pesan ulang dari halaman Resto.', 'dirty'],
        ! $masukDapur => ['Menunggu pembayaran', 'Selesaikan pembayaran sebelum '.$batasBayar->format('H.i').' WITA.', 'maintenance'],
        $order->status === 'ready' => match (true) {
            $ambil => ['Pesanan Anda siap diambil di restoran', 'Tunjukkan kode pesanan ini kepada staf restoran.', 'available'],
            $antar => ['Pesanan Anda siap diantar', 'Staf kami segera mengantar pesanan ke kamar '.$nomorKamar.'.', 'available'],
            default => ['Pesanan Anda siap disajikan', 'Staf kami segera mengantar pesanan ke meja '.($meja ?? 'Anda').'.', 'available'],
        },
        $order->status === 'in_progress' => ['Pesanan sedang disiapkan', 'Dapur sedang menyiapkan pesanan Anda. Halaman ini diperbarui otomatis.', 'available'],
        $order->status === 'delivered' => ['Pesanan selesai', 'Terima kasih sudah memesan di Wisma Trans.', 'available'],
        $tagihKamar => ['Pesanan diterima', 'Pesanan Anda masuk antrean dapur dan ditagihkan ke kamar '.$nomorKamar.'. Halaman ini diperbarui otomatis.', 'available'],
        $order->status === 'pending' && $dibayar => ['Pembayaran diterima', 'Pembayaran diterima. Pesanan masuk antrean dapur. Halaman ini diperbarui otomatis.', 'available'],
        default => ['Pembayaran berhasil', 'Pesanan Anda masuk antrean dapur. Halaman ini diperbarui otomatis.', 'available'],
    };
    $gaya = [
        'dirty' => 'border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.08)] text-status-dirty',
        'maintenance' => 'border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] text-[#8A5E10]',
        'available' => 'border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)] text-status-available',
    ][$warna];
    // Muat ulang otomatis hanya setelah dibayar, agar formulir bayar yang sedang diisi tidak hilang
    $pantau = $masukDapur && ! $batal && $order->status !== 'delivered';
@endphp

<x-layouts.guest :title="$title">
<div @class(["wt-teks-ringkas wt-container animate-wt-masuk py-10 sm:py-14", "max-w-[980px]" => $siapBayar, "max-w-[760px]" => ! $siapBayar])
     x-data="statusPesanan">
    {{-- Status dari dapur tampil tanpa muat ulang manual (StatusTamu::pesanan, dicek tiap 10 detik) --}}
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
            <div class="wt-eyebrow">Pesanan makanan</div>
            <h1 class="mb-0 mt-1.5 font-display text-2xl font-extrabold tracking-[.02em] tabular-nums break-all">{{ $order->order_code }}</h1>
            {{-- Lencana: status tamu, waktu, dan penyajian --}}
            <div class="mt-2.5 flex flex-wrap gap-2 text-[12.5px]" data-lencana-pesanan>
                <span class="inline-flex items-center rounded-full border border-cream-400 bg-cream-200 px-3 py-1 font-bold text-brown-800" data-lencana-status>{{ $order->keadaanTamu()[1] }}</span>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-cream-300 bg-cream-50 px-3 py-1 text-ink-500" data-lencana-waktu>
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    @if ($dijadwalkan)
                        <span>Disiapkan <strong class="font-semibold text-ink-900">{{ $order->order_date->translatedFormat('D, j M') }} · {{ $order->order_date->format('H.i') }} WITA</strong></span>
                    @else
                        <span>Dipesan <strong class="font-semibold text-ink-900">{{ $order->created_at->format('H.i') }} WITA</strong></span>
                    @endif
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-cream-300 bg-cream-50 px-3 py-1 text-ink-500" data-lencana-penyajian>
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 3v8a2 2 0 0 0 2 2v8"/><path d="M11 3v8a2 2 0 0 1-2 2"/><path d="M17 21V3c-1.7 1-3 3.2-3 6v4h3"/></svg>
                    <strong class="font-semibold text-ink-900">{{ $penyajianLengkap }}</strong>
                </span>
            </div>
        </div>
        @unless ($hanyaLihat)
        <button type="button" @click="salin()" class="inline-flex h-9 pointer-coarse:h-11 items-center gap-2 rounded-full border border-cream-300 bg-cream-50 px-4 text-[13px] text-brown-800 hover:bg-cream-200">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
            Salin tautan pesanan
        </button>
        @endunless
    </div>

    {{-- Langkah progres: disembunyikan bila dibatalkan --}}
    @unless ($batal)
        <ol class="mb-6 flex items-center gap-2 rounded-lg border border-cream-300 bg-white px-4 py-3.5 sm:gap-3 sm:px-5" aria-label="Tahapan pesanan" data-langkah-pesanan>
            @foreach ($langkah as $i => [$nama, $singkat])
                @php $sudah = $i < $aktif; $kini = $i === $aktif; @endphp
                @if ($i > 0)
                    <li aria-hidden="true" @class(['h-0.5 min-w-3 flex-1 rounded-full', 'bg-clay-500' => $sudah || $kini, 'bg-cream-300' => ! $sudah && ! $kini])></li>
                @endif
                <li class="flex flex-none items-center gap-2" @if ($kini) aria-current="step" @endif data-langkah="{{ $sudah ? 'selesai' : ($kini ? 'aktif' : 'berikutnya') }}">
                    <span @class(['flex h-7 w-7 flex-none items-center justify-center rounded-full border-2 text-xs font-bold',
                        'border-clay-500 bg-clay-500 text-cream-50' => $sudah || $kini,
                        'border-cream-400 bg-white text-ink-500' => ! $sudah && ! $kini])>
                        @if ($sudah)
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                        @else
                            {{ $i + 1 }}
                        @endif
                    </span>
                    <span @class(['text-[13px] font-semibold leading-tight', 'text-ink-900' => $sudah || $kini, 'text-ink-500' => ! $sudah && ! $kini])>
                        <span class="sm:hidden">{{ $singkat }}</span><span class="hidden sm:inline">{{ $nama }}</span>
                    </span>
                </li>
            @endforeach
        </ol>
    @endunless

    @if ($hanyaLihat)
        <x-tamu.mode-lihat jenis="makanan" :kode="$order->kodeUrl()" :hp="$order->customer?->phone" :telepon="$wisma['telepon'] ?? '0822-9222-4111'" />
    @endif

    {{-- Pembayaran: pilih metode, lalu nomor VA atau QRIS tampil di kartu ini --}}
    @if ($siapBayar)
        {{-- Lihat saja: tanpa token, endpoint bayar dan cek memeriksa izin di session --}}
        <x-bayar-online :url-bayar="route('pesanan.bayar', array_filter(['kode' => $order->kodeUrl(), 't' => $hanyaLihat ? null : $order->access_token]))"
                        :url-cek="route('pesanan.cek', array_filter(['kode' => $order->kodeUrl(), 't' => $hanyaLihat ? null : $order->access_token]))"
                        :jumlah="$total" :batas="$batasBayar" :tagihan="$tagihan ?? null" :kecuali-metode="PembayaranMidtrans::kecualiMakanan()"
                        :bar-batas="['mulai' => $order->created_at, 'keterangan' => ($dijadwalkan
                            ? 'Disiapkan '.$order->order_date->translatedFormat('D, j M').' pukul '.$order->order_date->format('H.i').' setelah dibayar.'
                            : 'Pesanan baru disiapkan setelah dibayar.').' Lewat batas, pesanan batal otomatis.']">
            <div class="mt-5 border-t border-cream-300 pt-4 font-display text-[11px] font-bold uppercase tracking-[.12em] text-ink-500">Rincian pesanan</div>
            <ul class="m-0 mt-2 flex list-none flex-col gap-2.5 p-0 text-sm">
                @foreach ($order->items as $item)
                    <li class="flex justify-between gap-3">
                        <span class="min-w-0">
                            <span class="block">{{ $item->service?->name }} <span class="text-ink-500">×{{ (float) $item->quantity }}</span></span>
                            @if ($item->note)<span class="block text-xs italic text-ink-500">Catatan: {{ $item->note }}</span>@endif
                        </span>
                        <span class="flex-none tabular-nums">{{ $rp($item->subtotal) }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($catatanPesanan)
                <p class="mb-0 mt-3 text-xs text-ink-500">Catatan untuk restoran: <span class="text-ink-900">{{ $catatanPesanan }}</span></p>
            @endif

            <dl class="m-0 mt-5 flex flex-col gap-1.5 border-t border-cream-300 pt-4 text-xs">
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Pemesan</dt><dd class="m-0 truncate font-semibold">{{ $order->customer?->full_name }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Penyajian</dt><dd class="m-0 text-right font-semibold">{{ $penyajianLengkap }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Disiapkan</dt><dd class="m-0 text-right font-semibold" data-disiapkan>{{ $teksDisiapkan ?? $waktuTamu }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Nomor nota</dt><dd class="m-0 min-w-0 break-all text-right font-semibold tabular-nums">{{ $order->invoice?->invoice_number }}</dd></div>
            </dl>
            {{-- Hanya bila tamu boleh membatalkan sendiri (JadwalResto::bolehBatalTamu) --}}
            @if (! $hanyaLihat && JadwalResto::bolehBatalTamu($order))
                <p class="mb-0 mt-3 text-[11px] text-ink-500">Pesanan bisa dibatalkan selama belum dibayar.</p>
            @endif
        </x-bayar-online>
    @else
        {{-- Status utama --}}
        <div class="rounded-lg border px-5 py-4 {{ $gaya }}" role="status">
            <div class="font-display text-base font-bold" @if ($judul === 'Terjadwal') data-label-terjadwal @endif>{{ $judul }}</div>
            <p class="mb-0 mt-1 text-sm text-ink-900/80">{{ $pesan }}</p>
            @if ($waktuTamu)
                <p class="mb-0 mt-2 font-display text-[15px] font-bold text-ink-900" data-perkiraan-siap>{{ $waktuTamu }}</p>
            @endif
            @if ($batalTamu)
                <p class="mb-0 mt-1 text-xs text-ink-900/70" data-waktu-batal>Dibatalkan {{ JadwalResto::teks($batalTamu) }}</p>
            @endif
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($batal)
                    <a href="{{ route('menu') }}" class="inline-flex h-10 items-center rounded bg-clay-500 px-5 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline">Pesan lagi</a>
                @endif
                @if ($pantau)
                    <button type="button" @click="location.reload()" class="h-10 rounded border border-cream-400 bg-cream-50 px-5 text-[13px] text-brown-800 hover:bg-cream-200">Muat ulang status</button>
                @endif
            </div>
            @if ($terjadwal && ! $hanyaLihat)
                <div class="mt-3 border-t border-[rgba(92,158,103,.25)] pt-3 text-[13px] text-ink-900" data-batal-terjadwal>
                    @if (JadwalResto::bolehBatalTamu($order))
                        <form method="POST" action="{{ route('pesanan.batal', ['kode' => $order->kodeUrl(), 't' => $order->access_token]) }}"
                              x-data @submit.prevent="$store.konfirmasi ? $store.konfirmasi.tanya({ judul: 'Batalkan pesanan?', pesan: 'Pesanan terjadwal ini dibatalkan dan tidak masuk tagihan kamar.', label: 'Batalkan', aksi: () => $el.submit() }) : $el.submit()">
                            @csrf
                            <button type="submit" class="h-9 rounded border border-[rgba(212,81,74,.4)] bg-cream-50 px-4 text-[13px] font-semibold text-status-dirty hover:bg-[rgba(212,81,74,.06)]">Batalkan pesanan</button>
                            <span class="ml-2 text-xs text-ink-500">Paling lambat {{ $order->order_date->copy()->subMinutes(JadwalResto::MENIT_BATAL)->format('H.i') }} WITA.</span>
                        </form>
                    @else
                        Hubungi resepsionis untuk perubahan.
                    @endif
                </div>
            @endif
        </div>
    @endif

    {{-- Rincian --}}
    @unless ($siapBayar)
    <div class="wt-card mt-8 overflow-hidden">
        <div class="border-b border-cream-300 px-5 py-3.5 font-display text-[13px] font-bold uppercase tracking-[.08em]">Rincian pesanan</div>
        <div class="divide-y divide-cream-300">
            @foreach ($order->items as $item)
                <div class="flex items-center justify-between gap-4 px-5 py-3 text-sm">
                    <div class="min-w-0">
                        <div class="font-semibold">{{ $item->service?->name }}</div>
                        <div class="text-xs tabular-nums text-ink-500">{{ $rp($item->unit_price) }} × {{ (float) $item->quantity }}</div>
                        @if ($item->note)
                            <div class="mt-1 text-xs italic text-ink-900">Catatan: {{ $item->note }}</div>
                        @endif
                    </div>
                    <div class="font-semibold tabular-nums">{{ $rp($item->subtotal) }}</div>
                </div>
            @endforeach
        </div>
        @if ($catatanPesanan)
            <div class="border-t border-cream-300 px-5 py-3 text-sm"><span class="text-ink-500">Catatan untuk restoran:</span> {{ $catatanPesanan }}</div>
        @endif
        <div class="flex items-baseline justify-between border-t border-cream-300 bg-cream-100 px-5 py-4">
            <span class="text-sm text-ink-500">Total</span>
            <span class="font-display text-xl font-extrabold tabular-nums">{{ $rp($total) }}</span>
        </div>
    </div>

    <dl class="mt-6 grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
        <div><dt class="text-xs text-ink-500">Nama pemesan</dt><dd class="m-0 font-semibold">{{ $order->customer?->full_name }}</dd></div>
        @if ($nomorKamar)
            <div><dt class="text-xs text-ink-500">Kamar</dt><dd class="m-0 font-semibold tabular-nums">Kamar {{ $nomorKamar }}</dd></div>
        @else
            <div><dt class="text-xs text-ink-500">Nomor WhatsApp</dt><dd class="m-0 font-semibold tabular-nums">{{ $hpSamar }}</dd></div>
        @endif
        @if ($order->invoice)
            <div><dt class="text-xs text-ink-500">Nomor nota</dt><dd class="m-0 break-all font-semibold tabular-nums">{{ $order->invoice->invoice_number }}</dd></div>
        @endif
        <div>
            <dt class="text-xs text-ink-500">Pembayaran</dt>
            <dd class="m-0 font-semibold">
                @if ($tagihKamar)
                    Masuk tagihan kamar, dibayar saat check-out
                @elseif ($bayarBerhasil)
                    {{ $bayarBerhasil->labelMetode() }} · {{ $bayarBerhasil->paid_at?->format('H.i') }} WITA
                @elseif ($batal)
                    Tidak dibayar
                @else
                    Belum dibayar
                @endif
            </dd>
        </div>
    </dl>
    @endunless

    <x-ajakan-akun :hp="$order->customer?->phone" class="mt-8" />

    <p class="mt-8 text-center text-xs text-ink-500">
        {{ $hanyaLihat ? 'Halaman ini dibuka dari Cek pesanan dan berlaku sementara.' : 'Simpan tautan halaman ini untuk memantau pesanan.' }} Ada kendala? Hubungi {{ $wisma['telepon'] ?? 'resepsionis' }}.
    </p>
</div>

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('statusPesanan', () => ({
            salin() {
                navigator.clipboard?.writeText(location.href)
                    .then(() => Alpine.store('toasts').tampil('Tautan pesanan disalin'))
                    .catch(() => Alpine.store('toasts').tampil('Salin tautan dari bilah alamat browser', '#E8AC45'));
            },
        }));
    });
</script>
@endpush
</x-layouts.guest>
