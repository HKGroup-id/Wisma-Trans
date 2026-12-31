@props([
    'urlBayar',            // POST {metode} → {tagihan}
    'urlCek',              // GET → {dibayar, batal}
    'jumlah',              // rupiah yang ditagih
    'batas',               // batas bayar (Carbon)
    'tagihan' => null,     // tagihan aktif dari PembayaranMidtrans::tagihanAktif()
    'judul' => 'Selesaikan pembayaran',
    'keterangan' => '',
    'pemberitahuan' => null,   // [judul tebal, kalimat] kotak kuning di bawah judul, misalnya "Pesanan belum diproses."
    'labelJumlah' => 'Total pembayaran',
    'kecualiMetode' => [],     // metode yang tidak ditawarkan (gerai ritel untuk pesanan makanan)
    'teksLunas' => 'Memuat halaman…',   // kalimat kedua di layar "Pembayaran diterima."
    // Bar batas bayar di atas panel (halaman pesanan makanan): ['keterangan' => kalimat, 'mulai' => Carbon awal hitungan].
    // Bila diisi, menggantikan kotak pemberitahuan, label "Sisa waktu" di kepala, dan "Bayar sebelum" di ringkasan.
    'barBatas' => null,
])
@php
    use App\Services\Keuangan\PembayaranMidtrans;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    // Semua metode, untuk info tagihan yang sudah dibuat (pilihan metode: komponen x-pilih-metode-bayar)
    $metode = collect(PembayaranMidtrans::METODE)->map(fn ($m, $k) => ['kunci' => $k, 'nama' => $m[0], 'ket' => $m[1], 'jenis' => PembayaranMidtrans::jenis($k),
        'logo' => PembayaranMidtrans::logo((PembayaranMidtrans::LOGO[$k] ?? [$k])[0])])->values();
    // Langkah bayar per metode
    $petunjuk = [
        'qris' => ['Buka aplikasi dompet digital atau m-banking yang mendukung QRIS.', 'Pilih menu Scan atau Bayar, lalu pindai kode QR di atas.', 'Pastikan nama penerima dan jumlahnya '.$rp($jumlah).', lalu konfirmasi pembayaran.'],
        'gopay' => ['Di HP, tekan Buka GoPay. Di komputer, buka aplikasi GoPay di HP lalu pindai kode QR di atas.', 'Periksa jumlahnya '.$rp($jumlah).', lalu tekan Bayar.', 'Masukkan PIN GoPay. Halaman ini berganti otomatis setelah pembayaran diterima.'],
        'shopeepay' => ['Tekan Buka ShopeePay; aplikasi Shopee terbuka di halaman pembayaran.', 'Periksa jumlahnya '.$rp($jumlah).', lalu tekan Bayar Sekarang.', 'Masukkan PIN ShopeePay, lalu kembali ke halaman ini.'],
        'bca_va' => ['Buka BCA mobile, pilih m-Transfer lalu BCA Virtual Account.', 'Masukkan nomor virtual account di atas.', 'Periksa nama dan jumlah tagihan, lalu masukkan PIN m-BCA.'],
        'bni_va' => ['Buka BNI Mobile Banking, pilih Transfer lalu Virtual Account Billing.', 'Masukkan nomor virtual account di atas.', 'Periksa rincian tagihan, lalu konfirmasi dengan password transaksi.'],
        'bri_va' => ['Buka BRImo, pilih menu BRIVA.', 'Masukkan nomor virtual account di atas.', 'Periksa rincian tagihan, lalu masukkan PIN.'],
        'echannel' => ["Buka Livin' by Mandiri, pilih Bayar lalu cari penyedia Midtrans.", 'Masukkan kode perusahaan dan nomor tagihan di atas.', 'Periksa rincian tagihan, lalu konfirmasi dengan PIN.'],
        'permata_va' => ['Buka PermataMobile X, pilih Bayar Tagihan lalu Virtual Account.', 'Masukkan nomor virtual account di atas.', 'Periksa rincian, lalu konfirmasi. Dari bank lain, transfer antarbank ke Permata dengan nomor virtual account sebagai rekening tujuan.'],
        // Gerai ritel (Midtrans cstore): Indomaret membayar lewat Plasamall, Alfamart lewat Midtrans
        'indomaret' => ['Datang ke kasir Indomaret terdekat.', 'Sebutkan ingin membayar Plasamall.', 'Tunjukkan kode bayar di atas, lalu bayar sejumlah '.$rp($jumlah).'.', 'Simpan struk sebagai bukti.'],
        'alfamart' => ['Datang ke kasir Alfamart terdekat.', 'Sebutkan ingin membayar Midtrans.', 'Tunjukkan kode bayar di atas, lalu bayar sejumlah '.$rp($jumlah).'.', 'Simpan struk sebagai bukti.'],
    ];
    // Metode Snap: dibayar di jendela Midtrans yang terbuka di halaman ini
    foreach (PembayaranMidtrans::SNAP as $k => $kode) {
        $nama = PembayaranMidtrans::nama($k);
        $petunjuk[$k] = [
            'Tekan tombol Bayar dengan '.$nama.'.',
            match (true) {
                in_array($k, ['credit_card', 'debit_card'], true) => 'Masukkan nomor kartu, masa berlaku, dan CVV, lalu kode OTP yang dikirim bank.',
                $k === 'google_pay' => 'Pilih kartu yang tersimpan di Google Pay, lalu konfirmasi pembayaran.',
                default => 'Ikuti langkah di jendela Midtrans untuk menyelesaikan pembayaran '.$rp($jumlah).'.',
            },
            'Halaman ini berganti otomatis setelah pembayaran diterima.',
        ];
    }
    // snap.js hanya dimuat bila ada metode Snap yang aktif atau tagihan berjalan memakai Snap
    $pakaiSnap = PembayaranMidtrans::siap() && (filled($tagihan['snap_token'] ?? null)
        || array_intersect(PembayaranMidtrans::aktif(), array_keys(PembayaranMidtrans::SNAP)) !== []);
    // Metode yang tidak ditawarkan ikut dibuang dari data JS, kecuali tagihan yang sedang berjalan memakainya (tagihan lama)
    $buang = array_diff($kecualiMetode, [$tagihan['metode'] ?? null]);
    if ($buang) {
        $metode = $metode->reject(fn ($m) => in_array($m['kunci'], $buang, true))->values();
        $petunjuk = array_diff_key($petunjuk, array_flip($buang));
    }
    $batasTeks = $batas->isToday() ? $batas->format('H.i') : $batas->translatedFormat('j M, H.i');
    // Label baris "Cara membayar lewat …" per metode
    $lewat = ['bca_va' => 'BCA mobile / ATM', 'bni_va' => 'BNI Mobile / ATM', 'bri_va' => 'BRImo / ATM', 'echannel' => "Livin' by Mandiri / ATM",
        'permata_va' => 'PermataMobile X / ATM', 'qris' => 'aplikasi pembayaran QRIS', 'gopay' => 'GoPay', 'shopeepay' => 'ShopeePay',
        'indomaret' => 'kasir Indomaret', 'alfamart' => 'kasir Alfamart'];
    if ($buang) {
        $lewat = array_diff_key($lewat, array_flip($buang));
    }
@endphp

{{-- Pembayaran online: pilih metode, lalu nomor VA atau QRIS tampil di kartu ini. Halaman dimuat ulang setelah dibayar. --}}
<section x-data="bayarOnline(@js([
             'urlBayar' => $urlBayar, 'urlCek' => $urlCek, 'tagihan' => $tagihan,
             'batas' => $batas->getTimestampMs(), 'kini' => now()->getTimestampMs(),
             'metode' => $metode, 'petunjuk' => $petunjuk, 'teksLunas' => $teksLunas, 'lewat' => $lewat,
             'mulai' => $barBatas ? $barBatas['mulai']->getTimestampMs() : null,
             // Wajib masuk sebelum membayar (WajibMasukBayar): tamu belum masuk melihat kotak masuk, bukan tombol Bayar
             'perluMasuk' => ! auth()->check(),
         ]))"
         class="relative overflow-hidden rounded-lg border border-cream-300 bg-cream-50 shadow-wt-md" aria-labelledby="judul-bayar" data-perlu-masuk="{{ auth()->check() ? 0 : 1 }}">
    {{-- Pembayaran diterima: tampil seketika dari jawaban cek, sebelum halaman dimuat ulang --}}
    <div x-show="lunas" x-cloak x-transition.opacity.duration.150ms class="absolute inset-0 z-20 flex flex-col items-center justify-center gap-3 bg-cream-50/95 px-6 text-center" role="status" aria-live="assertive" data-bayar-lunas>
        <span class="flex h-14 w-14 items-center justify-center rounded-full bg-status-available text-cream-50" aria-hidden="true">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
        </span>
        <p class="m-0 font-display text-base font-bold text-ink-900">Pembayaran diterima. {{ $teksLunas }}</p>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-cream-300 bg-cream-100 px-5 py-4 sm:px-6">
        <div>
            <h2 id="judul-bayar" class="m-0 scroll-mt-28 font-display text-[15px] font-extrabold uppercase tracking-[.06em]">{{ $judul }}</h2>
            @if ($pemberitahuan && ! $barBatas)
                <div class="mt-3 flex items-start gap-2.5 rounded-lg border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3.5 py-2.5 text-[13px] leading-snug text-[#7A520C]" role="status" data-pemberitahuan-bayar>
                    <svg class="mt-0.5 flex-none" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    <div class="min-w-0"><strong class="block font-semibold">{{ $pemberitahuan[0] }}</strong>{{ $pemberitahuan[1] }}</div>
                </div>
            @elseif ($keterangan)
                <p class="mb-0 mt-0.5 text-xs text-ink-500">{{ $keterangan }}</p>
            @endif
        </div>
        {{-- Di ponsel ringkasan ada di bawah formulir, jadi jumlahnya ditampilkan juga di sini --}}
        <div class="w-full text-sm lg:hidden">{{ $labelJumlah }} <span class="font-display text-lg font-extrabold tabular-nums">{{ $rp($jumlah) }}</span></div>
        <div @class(['inline-flex items-center gap-2 rounded-full bg-[rgba(232,172,69,.18)] px-3 py-1.5 text-xs font-semibold text-[#8A5A0B]', 'hidden' => $barBatas]) role="timer" aria-live="off">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2M9 2h6"/></svg>
            <span>Sisa waktu <span class="tabular-nums" x-text="sisa"></span></span>
        </div>
    </div>

    <div class="grid lg:grid-cols-[minmax(0,1fr)_320px]">
        <div class="min-w-0 p-5 sm:p-6">
            @if ($barBatas)
                {{-- Bar batas bayar: judul, keterangan, hitung mundur, dan garis yang memendek mengikuti sisa waktu --}}
                <div class="mb-5 overflow-hidden rounded-lg border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.10)]" data-bar-batas>
                    <div class="flex items-center gap-3 px-3.5 py-3 sm:px-4">
                        <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-[rgba(232,172,69,.22)] text-[#8A5A0B]" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="13" r="8"/><path d="M12 9v4l2 2M9 2h6"/></svg>
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-bold leading-snug text-ink-900">Bayar sebelum {{ $batasTeks }} WITA</div>
                            <div class="text-xs leading-snug text-[#7A520C]" data-keterangan-batas>{{ $barBatas['keterangan'] }}</div>
                        </div>
                        <div class="flex-none text-right" role="timer" aria-live="off">
                            <div class="font-display text-[20px] sm:text-[24px] font-extrabold leading-none tabular-nums text-clay-600" x-text="sisa" data-hitung-mundur></div>
                            <div class="mt-1 text-[11px] leading-none text-ink-500">sisa waktu</div>
                        </div>
                    </div>
                    <div class="h-[3px] bg-[rgba(232,172,69,.25)]" aria-hidden="true"><div class="h-full bg-clay-500 transition-[width] duration-1000 ease-linear" :style="{ width: persen + '%' }"></div></div>
                </div>
            @endif
            {{-- Gagal membuat tagihan --}}
            <div x-show="galat" x-cloak class="mb-4 flex items-start gap-2.5 rounded-md border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-3.5 py-3 text-[13px] text-ink-900" role="alert">
                <svg class="mt-px flex-none text-status-dirty" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/></svg>
                <span x-text="galat"></span>
            </div>

            {{-- Langkah 1: pilih metode (accordion bersama), lalu tagihan dibuat lewat tombol bayar --}}
            <div x-show="!tagihan">
                <x-pilih-metode-bayar id="metode-bayar-online" :kecuali="$kecualiMetode" @metode-dipilih="dipilih = $event.detail" />
                <x-masuk-bayar x-show="perluMasuk" x-cloak class="mt-4" />
                <button type="button" x-show="!perluMasuk" @click="pilih(dipilih)" :disabled="!dipilih || !!memuat" :aria-busy="!!memuat" data-lanjut-bayar
                        class="mt-4 min-h-12 w-full rounded border-0 bg-clay-500 px-4 py-2 font-display text-[13px] font-bold uppercase leading-snug tracking-[.1em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-60"
                        x-text="memuat ? 'Membuat tagihan…' : (dipilih ? @js('Bayar '.$rp($jumlah).' · ') + info(dipilih).nama : 'Pilih metode pembayaran')">Pilih metode pembayaran</button>
                <p x-show="!perluMasuk" class="mb-0 mt-3 text-xs text-ink-500">Nomor pembayaran dibuat setelah Anda menekan tombol bayar. Metode bisa diganti sebelum membayar.</p>
            </div>

            {{-- Langkah 2: petunjuk bayar --}}
            <template x-if="tagihan">
                <div>
                    <div class="flex items-center gap-3">
                        <span class="flex h-10 w-[72px] flex-none items-center justify-center rounded-md border border-cream-300 bg-white px-2"><img :src="logo(tagihan.metode)" alt="" class="max-h-6 max-w-full object-contain"></span>
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-semibold leading-snug" x-text="info(tagihan.metode).nama"></div>
                            <div class="text-xs leading-snug text-ink-500" x-text="info(tagihan.metode).ket"></div>
                        </div>
                        <button type="button" @click="gantiMetode()" class="flex-none rounded border-0 bg-transparent px-1 text-[13px] font-semibold text-clay-600 hover:text-clay-500 hover:underline">Ganti metode</button>
                    </div>

                    {{-- QRIS --}}
                    <template x-if="jenis(tagihan.metode) === 'qris'">
                        <div class="mt-5 flex flex-col items-center rounded-lg border border-cream-300 bg-white px-5 py-6 text-center">
                            <img :src="tagihan.qr" alt="Kode QRIS untuk membayar" width="232" height="232" class="h-[232px] w-[232px] max-w-full" x-show="tagihan.qr">
                            <div class="mt-3 text-xs text-ink-500">Jumlah dibayar</div>
                            <div class="font-display text-2xl font-extrabold tabular-nums">{{ $rp($jumlah) }}</div>
                            <a :href="tagihan.qr" target="_blank" rel="noopener" class="mt-3 inline-flex h-9 items-center gap-2 rounded-full border border-cream-300 bg-cream-50 px-4 text-xs font-semibold text-brown-800 hover:bg-cream-200 hover:text-brown-800 hover:no-underline lg:hidden">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14"/></svg>
                                Buka gambar QR untuk disimpan
                            </a>
                        </div>
                    </template>

                    {{-- Dompet digital (GoPay, ShopeePay): di HP tombol buka aplikasi, di desktop kode QR --}}
                    <template x-if="jenis(tagihan.metode) === 'dompet'">
                        <div class="mt-5 flex flex-col items-center rounded-lg border border-cream-300 bg-white px-5 py-6 text-center" data-bayar-dompet>
                            <template x-if="tagihan.qr">
                                <div class="mb-3 hidden flex-col items-center lg:flex">
                                    <img :src="tagihan.qr" :alt="'Kode QR ' + info(tagihan.metode).nama" width="232" height="232" class="h-[232px] w-[232px] max-w-full">
                                    <div class="mt-2 text-sm font-semibold" x-text="'Scan dengan aplikasi ' + info(tagihan.metode).nama"></div>
                                </div>
                            </template>
                            <div class="text-xs text-ink-500">Jumlah dibayar</div>
                            <div class="font-display text-2xl font-extrabold tabular-nums">{{ $rp($jumlah) }}</div>
                            <a x-show="tagihan.deeplink" :href="tagihan.deeplink" :class="tagihan.qr && 'lg:hidden'" data-buka-aplikasi
                               class="mt-4 inline-flex h-11 w-full max-w-[340px] items-center justify-center rounded bg-clay-500 px-5 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline"
                               x-text="'Buka ' + info(tagihan.metode).nama"></a>
                            <p x-show="!tagihan.qr" class="mb-0 mt-2.5 hidden text-xs text-ink-500 lg:block" x-text="'Tombol ini membuka aplikasi ' + info(tagihan.metode).nama + '. Dari komputer, buka halaman ini di HP yang terpasang aplikasinya.'"></p>
                        </div>
                    </template>

                    {{-- Metode Snap: dibayar di jendela Midtrans (snap.pay) --}}
                    <template x-if="jenis(tagihan.metode) === 'snap'">
                        <div class="mt-5 flex flex-col items-center rounded-lg border border-cream-300 bg-white px-5 py-6 text-center" data-bayar-snap>
                            <div class="text-xs text-ink-500">Jumlah dibayar</div>
                            <div class="font-display text-2xl font-extrabold tabular-nums">{{ $rp($jumlah) }}</div>
                            {{-- Terkunci selama jendela Midtrans terbuka (snapBuka), supaya tidak terbuka dua kali --}}
                            <button type="button" @click="bayarSnap()" :disabled="snapBuka" :aria-busy="snapBuka.toString()" data-tombol-snap
                                    class="mt-4 h-11 w-full max-w-[340px] rounded border-0 bg-clay-500 px-5 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-60"
                                    x-text="'Bayar dengan ' + info(tagihan.metode).nama"></button>
                            <p class="mb-0 mt-2.5 text-xs text-ink-500">Jendela pembayaran Midtrans terbuka di halaman ini.</p>
                        </div>
                    </template>

                    {{-- Gerai ritel: kode bayar ditunjukkan ke kasir --}}
                    <template x-if="jenis(tagihan.metode) === 'gerai'">
                        <div class="mt-5 rounded-lg border border-cream-300 bg-white" data-bayar-gerai>
                            <div class="border-b border-cream-300 px-4 py-3 font-display text-sm font-extrabold sm:px-5" x-text="'Bayar di ' + info(tagihan.metode).nama"></div>
                            <div class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center sm:gap-4 sm:px-5">
                                <div class="min-w-0 flex-1">
                                    <div class="text-xs text-ink-500">Kode bayar</div>
                                    <div class="font-display text-[clamp(17px,5vw,22px)] font-extrabold leading-tight tabular-nums tracking-[.04em] [overflow-wrap:anywhere] sm:text-[26px]" data-nomor-bayar x-text="kelompok(tagihan.nomor)"></div>
                                </div>
                                <button type="button" @click="salinTeks(tagihan.nomor, 'Kode bayar', 'bayar')" class="inline-flex h-9 shrink-0 items-center gap-1.5 self-start rounded-full border border-cream-300 bg-cream-50 px-3.5 text-xs font-semibold text-brown-800 hover:bg-cream-200 sm:self-auto" data-tombol-salin><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg><span x-text="tersalin === 'bayar' ? 'Tersalin' : 'Salin'">Salin</span></button>
                            </div>
                            <div class="border-t border-cream-300 px-4 py-3.5 sm:px-5">
                                <div class="text-xs text-ink-500">Jumlah dibayar</div>
                                <div class="font-display text-xl font-extrabold tabular-nums">{{ $rp($jumlah) }}</div>
                            </div>
                        </div>
                    </template>

                    {{-- Virtual account --}}
                    <template x-if="jenis(tagihan.metode) === 'va'">
                        <div class="mt-5 divide-y divide-cream-300 rounded-lg border border-cream-300 bg-white">
                            <template x-if="tagihan.kode_perusahaan">
                                <div class="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:gap-4 sm:px-5">
                                    <div class="min-w-0 flex-1">
                                        <div class="text-xs text-ink-500">Kode perusahaan</div>
                                        <div class="font-display text-xl font-extrabold tabular-nums tracking-[.06em]" x-text="tagihan.kode_perusahaan"></div>
                                    </div>
                                    <button type="button" @click="salinTeks(tagihan.kode_perusahaan, 'Kode perusahaan', 'kode')" class="inline-flex h-9 shrink-0 items-center gap-1.5 self-start rounded-full border border-cream-300 bg-cream-50 px-3.5 text-xs font-semibold text-brown-800 hover:bg-cream-200 sm:self-auto" data-tombol-salin><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg><span x-text="tersalin === 'kode' ? 'Tersalin' : 'Salin'">Salin</span></button>
                                </div>
                            </template>
                            <div class="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:gap-4 sm:px-5">
                                <div class="min-w-0 flex-1">
                                    <div class="text-xs text-ink-500" x-text="tagihan.kode_perusahaan ? 'Nomor tagihan' : 'Nomor virtual account'"></div>
                                    <div class="font-display text-[clamp(17px,5vw,22px)] font-extrabold leading-tight tabular-nums tracking-[.04em] [overflow-wrap:anywhere] sm:text-[26px]" data-nomor-va x-text="kelompok(tagihan.nomor)"></div>
                                </div>
                                <button type="button" @click="salinTeks(tagihan.nomor, tagihan.kode_perusahaan ? 'Nomor tagihan' : 'Nomor virtual account', 'va')" class="inline-flex h-9 shrink-0 items-center gap-1.5 self-start rounded-full border border-cream-300 bg-cream-50 px-3.5 text-xs font-semibold text-brown-800 hover:bg-cream-200 sm:self-auto" data-tombol-salin><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg><span x-text="tersalin === 'va' ? 'Tersalin' : 'Salin'">Salin</span></button>
                            </div>
                            <div class="flex flex-col gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:gap-4 sm:px-5">
                                <div class="min-w-0 flex-1">
                                    <div class="text-xs text-ink-500">Jumlah transfer</div>
                                    <div class="whitespace-nowrap font-display text-[clamp(17px,5vw,22px)] font-extrabold leading-tight tabular-nums sm:text-[27px]">{{ $rp($jumlah) }}</div>
                                </div>
                                <button type="button" @click="salinTeks('{{ (int) $jumlah }}', 'Jumlah transfer', 'jumlah')" class="inline-flex h-9 shrink-0 items-center gap-1.5 self-start rounded-full border border-cream-300 bg-cream-50 px-3.5 text-xs font-semibold text-brown-800 hover:bg-cream-200 sm:self-auto" data-tombol-salin><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg><span x-text="tersalin === 'jumlah' ? 'Tersalin' : 'Salin'">Salin</span></button>
                            </div>
                        </div>
                    </template>

                    {{-- Cara membayar: satu baris yang bisa dibuka-tutup, bawaan tertutup --}}
                    <div class="mt-5 rounded-lg border border-cream-300 bg-white" data-cara-membayar>
                        <button type="button" @click="caraBuka = !caraBuka" :aria-expanded="caraBuka.toString()" aria-controls="langkah-bayar"
                                class="flex w-full items-center justify-between gap-3 rounded-lg border-0 bg-transparent px-4 py-3 text-left text-[13px] sm:px-5">
                            <span class="min-w-0 font-semibold text-ink-900" x-text="'Cara membayar lewat ' + (cfg.lewat[tagihan.metode] || info(tagihan.metode).nama)"></span>
                            <span class="flex-none font-semibold text-clay-600" x-text="caraBuka ? 'Tutup ▴' : 'Lihat ▾'">Lihat ▾</span>
                        </button>
                        <ol id="langkah-bayar" x-show="caraBuka" x-cloak class="m-0 flex list-none flex-col gap-3 border-t border-cream-300 px-4 py-3.5 text-sm sm:px-5">
                            <template x-for="(t, i) in petunjuk[tagihan.metode]" :key="i">
                                <li class="flex gap-3">
                                    <span class="flex h-6 w-6 flex-none items-center justify-center rounded-full bg-cream-200 font-display text-xs font-bold text-brown-800" x-text="i + 1"></span>
                                    <span class="pt-0.5" x-text="t"></span>
                                </li>
                            </template>
                        </ol>
                    </div>

                    {{-- Status: diperiksa otomatis --}}
                    <div class="mt-6 flex flex-wrap items-center gap-3 rounded-lg bg-cream-200 px-4 py-3.5">
                        <span class="relative flex h-2.5 w-2.5 flex-none" aria-hidden="true">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-status-maintenance opacity-60"></span>
                            <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-status-maintenance"></span>
                        </span>
                        <div class="min-w-[200px] flex-1 text-[13px] leading-snug">
                            <div class="font-semibold text-ink-900">Menunggu pembayaran</div>
                            <div class="text-ink-500">Halaman ini berganti otomatis setelah pembayaran diterima.</div>
                        </div>
                        <button type="button" @click="cekStatus(true)" :disabled="mengecek" class="h-9 flex-none rounded border border-cream-400 bg-cream-50 px-4 text-xs font-semibold text-brown-800 hover:bg-cream-100 disabled:cursor-wait disabled:opacity-70 max-sm:w-full"
                                x-text="mengecek ? 'Memeriksa…' : 'Cek status'"></button>
                    </div>
                </div>
            </template>
        </div>

        {{-- Ringkasan yang dibayar --}}
        <aside class="flex flex-col border-t border-cream-300 bg-cream-100 p-5 sm:p-6 lg:border-l lg:border-t-0">
            <div class="text-xs text-ink-500">{{ $labelJumlah }}</div>
            <div class="font-display text-[20px] sm:text-[28px] font-extrabold leading-tight tabular-nums">{{ $rp($jumlah) }}</div>
            @unless ($barBatas)
                <div class="mt-1 text-xs text-ink-500">Bayar sebelum <span class="font-semibold text-ink-900">{{ $batasTeks }} WITA</span></div>
            @endunless
            {{ $slot }}
        </aside>
    </div>
</section>

@if ($pakaiSnap)
    @once
    @push('scripts')
    <script src="{{ PembayaranMidtrans::urlSnapJs() }}" data-client-key="{{ config('services.midtrans.client_key') }}" defer></script>
    @endpush
    @endonce
@endif

@once
@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('bayarOnline', (cfg) => ({
            cfg,
            daftarMetode: cfg.metode,
            petunjuk: cfg.petunjuk,
            tagihan: cfg.tagihan,
            perluMasuk: !!cfg.perluMasuk,
            memuat: '',     // metode yang sedang dibuatkan tagihan
            snapBuka: false,    // jendela Snap sedang terbuka: tombol bayar dikunci
            dipilih: '',    // metode terpilih di accordion, belum dibuatkan tagihan
            mengecek: false,
            sedangCek: false,   // pengecekan otomatis yang sedang berjalan, supaya tidak tumpang tindih
            selesai: false,     // lunas, batal, atau batas bayar lewat: pengecekan berhenti
            lunas: false,
            tampilSejak: cfg.tagihan ? Date.now() : 0,
            pewaktuCek: null,
            galat: '',
            sisa: '',
            persen: 100,
            caraBuka: false,
            init() {
                // Hitung mundur memakai selisih jam server agar tidak terpengaruh jam perangkat
                const selisih = cfg.kini - Date.now();
                const dua = (n) => String(n).padStart(2, '0');
                const tik = () => {
                    const ms = cfg.batas - (Date.now() + selisih);
                    if (ms <= 0) { this.selesai = true; location.reload(); return; }
                    // Garis bar batas: sisa waktu terhadap total batas bayar (sejak pesanan dibuat)
                    if (cfg.mulai) this.persen = Math.max(0, Math.min(100, ms / Math.max(1, cfg.batas - cfg.mulai) * 100));
                    const d = Math.floor(ms / 1000);
                    const jam = Math.floor(d / 3600);
                    this.sisa = (jam ? jam + ':' + dua(Math.floor(d % 3600 / 60)) : Math.floor(d / 60)) + ':' + dua(d % 60);
                };
                tik();
                setInterval(tik, 1000);
                // Selama tagihan tampil, status ditanyakan berkala (jedaCek); berhenti saat lunas, batal, atau batas lewat.
                // Begitu tamu kembali ke halaman ini (setelah membayar di aplikasi bank/e-wallet atau tab lain), langsung dicek.
                this.jadwalkanCek();
                const segera = () => { if (document.visibilityState === 'visible') this.cekOtomatis(); };
                document.addEventListener('visibilitychange', segera);
                window.addEventListener('focus', segera);
                window.addEventListener('online', segera);
                this.$watch('tagihan', (t) => { if (t) { this.tampilSejak = Date.now(); this.jadwalkanCek(); } });
            },
            // 2 detik selama 2 menit pertama sejak nomor bayar tampil, 5 detik sampai menit ke-10, lalu 15 detik
            jedaCek() { const l = Date.now() - this.tampilSejak; return l < 120000 ? 2000 : (l < 600000 ? 5000 : 15000); },
            jadwalkanCek() {
                clearTimeout(this.pewaktuCek);
                if (this.selesai || !this.tagihan) return;
                this.pewaktuCek = setTimeout(async () => { await this.cekOtomatis(); this.jadwalkanCek(); }, this.jedaCek());
            },
            // Berhenti selama offline; begitu online lagi langsung dicek (pendengar online di init)
            async cekOtomatis() {
                if (this.tagihan && !this.selesai && navigator.onLine && document.visibilityState === 'visible') await this.cekStatus(false);
            },
            info(k) { return this.daftarMetode.find(m => m.kunci === k) || { nama: k, ket: '', jenis: 'va' }; },
            jenis(k) { return this.info(k).jenis; },
            // Snap: jendela Midtrans. Selesai atau menunggu: cek status lalu muat ulang.
            bayarSnap() {
                if (!window.snap || !this.tagihan?.snap_token) {
                    this.galat = 'Halaman pembayaran Midtrans belum termuat. Periksa koneksi internet, lalu muat ulang halaman.';
                    return;
                }
                if (this.snapBuka) return;
                this.galat = '';
                this.snapBuka = true;
                const selesai = async () => { this.snapBuka = false; await this.cekStatus(false); if (!this.selesai) location.reload(); };
                window.snap.pay(this.tagihan.snap_token, {
                    onSuccess: selesai,
                    onPending: selesai,
                    onError: () => { this.snapBuka = false; this.galat = 'Pembayaran gagal. Coba lagi atau pilih metode lain.'; },
                    onClose: () => { this.snapBuka = false; Alpine.store('toasts').tampil('Pembayaran belum selesai. Tekan tombol bayar untuk mencoba lagi.', '#E8AC45'); },
                });
            },
            logo(k) { return this.info(k).logo || ''; },
            kelompok(n) { return String(n || '').replace(/(\d{4})(?=\d)/g, '$1 '); },
            kirimJson(url, opsi = {}) {
                return fetch(url, { ...opsi, headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content } })
                    .then(async (res) => ({ res, data: await res.json().catch(() => ({})) }));
            },
            async pilih(kunci) {
                if (this.memuat) return;
                this.memuat = kunci;
                this.galat = '';
                try {
                    const { res, data } = await this.kirimJson(cfg.urlBayar, { method: 'POST', body: JSON.stringify({ metode: kunci }) });
                    if (res.ok && data.tagihan) {
                        this.tagihan = data.tagihan;
                        this.$nextTick(() => this.$root.querySelector('#judul-bayar')?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
                    } else if (res.status === 401) {
                        // Belum masuk atau sesi masuk habis: kotak masuk menggantikan tombol bayar
                        this.perluMasuk = true;
                        this.tagihan = null;
                    } else if (res.status === 429) {
                        this.galat = 'Terlalu sering berganti metode. Tunggu satu menit, lalu coba lagi.';
                    } else if (res.status === 419) {
                        this.galat = 'Sesi Anda sudah berakhir. Muat ulang halaman, lalu coba lagi.';
                    } else if (res.status === 409) {
                        Alpine.store('toasts').tampil(data.pesan, '#E8AC45');
                        setTimeout(() => location.reload(), 1200);
                    } else {
                        this.galat = data.pesan || 'Nomor pembayaran gagal dibuat. Silakan coba lagi.';
                    }
                } catch {
                    this.galat = 'Tidak dapat terhubung ke server. Periksa koneksi internet Anda, lalu coba lagi.';
                }
                this.memuat = '';
            },
            gantiMetode() { this.tagihan = null; this.galat = ''; this.caraBuka = false; },
            // Satu cek dalam satu waktu: cek baru tidak dikirim selama cek sebelumnya belum selesai
            async cekStatus(manual) {
                if (this.mengecek || this.sedangCek || this.selesai) return;
                this.mengecek = manual;
                this.sedangCek = true;
                try {
                    const { res, data } = await this.kirimJson(cfg.urlCek);
                    if (res.ok && (data.dibayar || data.batal)) {
                        this.selesai = true;
                        clearTimeout(this.pewaktuCek);
                        // Lunas: keadaan berhasil langsung tampil di komponen, lalu halaman dimuat ulang
                        this.lunas = !!data.dibayar;
                        if (data.dibayar) Alpine.store('toasts').tampil('Pembayaran diterima. ' + cfg.teksLunas);
                        // Langsung muat ulang: tampilan lunas tetap terlihat sampai halaman baru selesai digambar
                        location.reload();
                        return;
                    }
                    if (manual) Alpine.store('toasts').tampil('Pembayaran belum diterima. Coba lagi beberapa saat setelah membayar.', '#E8AC45');
                } catch {
                    if (manual) Alpine.store('toasts').tampil('Tidak dapat terhubung ke server.', '#E8AC45');
                }
                this.mengecek = false;
                this.sedangCek = false;
            },
            tersalin: '',
            bagi(n) { return String(n || '').match(/.{1,4}/g) || []; },
            salinTeks(teks, nama, kunci = '') {
                navigator.clipboard?.writeText(String(teks).replace(/\s+/g, ''))
                    .then(() => {
                        Alpine.store('toasts').tampil(nama + ' disalin');
                        this.tersalin = kunci;
                        clearTimeout(this.pewaktuSalin);
                        this.pewaktuSalin = setTimeout(() => { this.tersalin = ''; }, 2000);
                    })
                    .catch(() => Alpine.store('toasts').tampil('Tidak dapat menyalin otomatis. Salin secara manual.', '#E8AC45'));
            },
        }));
    });
</script>
@endpush
@endonce
