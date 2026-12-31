@php
    use App\Services\Layanan\AulaService;
    use App\Services\Reservasi\ReservasiService;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $batal = in_array($b->status, ['cancelled', 'rejected'], true);
    $hijau = ! $batal && ! $langkah && $b->status !== 'pending';
    $resepsionis = 'Atau bayar langsung di resepsionis Wisma Trans (tunai, QRIS, atau kartu).';
    // Satu kalimat: yang perlu dilakukan, lalu batas waktunya
    $keterangan = match (true) {
        $b->status === 'pending' => 'Manager kami akan menghubungi Anda lewat WhatsApp paling lambat '.ReservasiService::teksWaktu(AulaService::batasKeputusan($b)).' untuk menyepakati harga.',
        $b->status === 'rejected' => 'Mohon maaf, pengajuan ini belum dapat kami terima.'.($b->alasanAkhir() ? ' Alasan: '.$b->alasanAkhir().'.' : ''),
        $b->status === 'cancelled' => 'Sewa aula ini dibatalkan.'.($b->alasanAkhir() ? ' Alasan: '.$b->alasanAkhir().'.' : ''),
        $b->status === 'completed' => 'Terima kasih sudah memakai '.($b->hall?->name ?? 'aula').' kami.',
        $j['tahap'] === 'reservasi' => 'Biaya sewa masuk tagihan reservasi '.($b->reservation?->reservation_code ?? '').'. Tidak perlu membayar uang muka.',
        $langkah !== null => $langkah['teks'],
        default => 'Pembayaran sudah lunas. Sampai jumpa di acara Anda.',
    };
@endphp

<x-layouts.guest :title="$title">
<div @class(['wt-teks-ringkas wt-container animate-wt-masuk py-10 sm:py-14', 'max-w-[980px]' => $nota, 'max-w-[760px]' => ! $nota]) x-data>
    @auth
        <a href="{{ route('pesanan') }}" class="mb-4 inline-flex items-center gap-1.5 pointer-coarse:min-h-11 text-[13px] text-ink-500 hover:text-clay-600">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>Pesanan saya
        </a>
    @endauth
    <div class="mb-6">
        <div class="wt-eyebrow">Sewa aula</div>
        <h1 class="mb-0 mt-1.5 font-display text-2xl font-extrabold tracking-[.02em] tabular-nums">{{ $b->booking_code }}</h1>
        <div class="mt-1 text-sm text-ink-500">{{ $b->hall?->name }}{{ $b->purpose ? ' · '.$b->purpose : '' }}</div>
    </div>

    {{-- Status dan langkah berikutnya --}}
    <div @class(['rounded-lg border px-5 py-4',
        'border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.08)]' => $batal,
        'border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)]' => $hijau,
        'border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)]' => ! $batal && ! $hijau]) role="status" data-status-aula="{{ $b->status }}">
        <div class="font-display text-base font-bold" data-label-tamu>{{ $b->labelTamu() }}</div>
        <p class="mb-0 mt-1 text-sm text-ink-900/80" data-langkah-aula>{{ $keterangan }}</p>
        @if ($langkah && $j['tahap'] === 'dp' && $j['batas_lunas'])
            <p class="mb-0 mt-1 text-sm text-ink-900/80">Sisanya {{ $rp($j['total'] - $j['uang_muka']) }} dilunasi paling lambat {{ ReservasiService::teksWaktu($j['batas_lunas']) }}.</p>
        @endif
    </div>

    <dl class="m-0 mt-5 flex flex-col gap-1.5 rounded-lg border border-cream-300 bg-cream-50 px-5 py-4 text-sm">
        <div class="flex justify-between gap-3"><dt class="text-ink-500">Penyewa</dt><dd class="m-0 text-right font-semibold">{{ $b->customer?->full_name }}</dd></div>
        <div class="flex justify-between gap-3"><dt class="text-ink-500">Jadwal</dt><dd class="m-0 text-right font-semibold">{{ $b->jadwal() }} WITA</dd></div>
        @if ($b->participant_count)
            <div class="flex justify-between gap-3"><dt class="text-ink-500">Peserta</dt><dd class="m-0 text-right font-semibold">{{ $b->participant_count }} orang</dd></div>
        @endif
        <div class="flex justify-between gap-3"><dt class="text-ink-500">Harga sewa</dt><dd class="m-0 font-semibold tabular-nums">{{ $b->hargaDisepakati() ? $rp($b->rental_price) : 'Belum ditetapkan' }}</dd></div>
        @if ($b->hargaDisepakati() && ! $b->reservation_id)
            <div class="flex justify-between gap-3"><dt class="text-ink-500">Sudah dibayar</dt><dd class="m-0 font-semibold tabular-nums">{{ $rp($j['dibayar']) }}</dd></div>
            @if ($j['sisa'] > 0 && ! $batal)
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Sisa</dt><dd class="m-0 font-semibold tabular-nums">{{ $rp($j['sisa']) }}</dd></div>
            @endif
        @endif
    </dl>

    {{-- Riwayat pembayaran singkat --}}
    @if ($riwayat->isNotEmpty())
        <section class="mt-5" aria-labelledby="judul-riwayat-bayar" data-riwayat-bayar-aula>
            <h2 id="judul-riwayat-bayar" class="m-0 mb-2 font-display text-sm font-bold">Riwayat pembayaran</h2>
            <ul class="m-0 flex list-none flex-col divide-y divide-cream-300 rounded-lg border border-cream-300 bg-cream-50 p-0 text-sm">
                @foreach ($riwayat as $p)
                    @php $kapan = $p->paid_at ?? $p->created_at; @endphp
                    <li class="flex items-center justify-between gap-3 px-5 py-2.5">
                        <span>
                            <span class="block font-semibold">{{ $p->transaction_type === 'refund' ? 'Dikembalikan' : ($p->payment_purpose === 'down_payment' ? 'Uang muka' : 'Pelunasan') }}</span>
                            <span class="block text-xs text-ink-500">{{ $kapan?->translatedFormat('l, j M Y') }} pukul {{ $kapan?->format('H.i') }} · {{ $p->labelMetode() }}</span>
                        </span>
                        <span class="font-semibold tabular-nums">{{ $p->transaction_type === 'refund' ? '-' : '' }}{{ $rp($p->amount) }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($nota)
        <div class="mt-6">
            @if ($j['tahap'] === 'dp')
                <div class="mb-3 flex flex-wrap gap-2" data-pilih-bayar-aula>
                    <a href="{{ $urlPilih(false) }}" @class(['inline-flex h-9 items-center rounded-full px-4 text-[13px] font-semibold hover:no-underline', 'bg-brown-800 text-cream-50 hover:text-cream-50' => ! $lunas, 'border border-cream-300 bg-cream-50 text-brown-800' => $lunas])>Bayar uang muka {{ $rp($j['nominal']) }}</a>
                    <a href="{{ $urlPilih(true) }}" @class(['inline-flex h-9 items-center rounded-full px-4 text-[13px] font-semibold hover:no-underline', 'bg-brown-800 text-cream-50 hover:text-cream-50' => $lunas, 'border border-cream-300 bg-cream-50 text-brown-800' => ! $lunas])>Bayar lunas {{ $rp($j['sisa']) }}</a>
                </div>
            @endif
            @if ($bolehBayar)
                <x-bayar-online :url-bayar="$urlBayar" :url-cek="$urlCek" :jumlah="$nota->jumlahBayar()" :batas="$j['batas'] ?? now()" :tagihan="$tagihan"
                                :judul="$langkahPilih['tombol'] ?? 'Bayar sewa aula'" :label-jumlah="$langkahPilih['tombol'] ?? 'Sewa aula'"
                                :keterangan="$resepsionis" />
            @elseif (($alasanBayar['kode'] ?? null) === 401)
                <x-masuk-bayar :kembali="url()->full()" :judul="'Masuk untuk '.mb_strtolower($langkahPilih['tombol'] ?? 'membayar').' secara online.'" />
                <p class="mb-0 mt-3 text-sm text-ink-500">{{ $resepsionis }}</p>
            @elseif ($alasanBayar)
                <p class="m-0 text-sm text-ink-500">{{ $alasanBayar['pesan'] }} {{ $resepsionis }}</p>
            @else
                <p class="m-0 text-sm text-ink-500">Pembayaran online belum tersedia. Silakan bayar langsung di resepsionis Wisma Trans (tunai, QRIS, atau kartu).</p>
            @endif
        </div>
    @endif

    <p class="mb-0 mt-6 text-xs text-ink-500">Ketentuan sewa aula: <a href="{{ route('ketentuan') }}#aula" class="font-semibold text-clay-600">lihat di sini</a>.</p>
</div>
</x-layouts.guest>
