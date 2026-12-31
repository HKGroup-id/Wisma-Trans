@php
    use App\Models\Payment;
    use App\Services\Keuangan\PembayaranMidtrans;
    use App\Services\Reservasi\ReservasiService;
    use Illuminate\Support\Str;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    // Dari Cek Pesanan: lihat saja. Token (dan kode bukti) tidak boleh muncul di mana pun di halaman ini.
    $hanyaLihat ??= false;
    // Dari tautan bagikan (orang lain): juga lihat saja, ditambah tanpa pembayaran
    $dibagikan ??= false;
    // Lihat saja: kartu Ubah tanggal dan Batalkan tampil tanpa aksi (perlu tautan kelola)
    $lihatUbah ??= false;
    $lihatBatal ??= false;
    // Kartu Kelola reservasi: hanya selama masih bisa diubah atau dibatalkan (bukan check-in, selesai, batal, tidak datang)
    $kelolaTampil = ! $dibagikan && (($bolehUbah ?? false) || ($bolehBatal ?? false) || $lihatUbah || $lihatBatal);
    // Lewat token: batal, ubah tanggal, dan rekening menunggu konfirmasi nomor WhatsApp pemesan (formulir di kartu Kelola,
    // atau di kartu pengembalian dana bila kartu Kelola tidak tampil)
    $perluHp ??= false;
    $urlBagikan ??= null;
    $pesanBagikan ??= null;
    // Dibatalkan, ditolak, atau tamu tidak datang (App\Services\Reservasi\RincianPembatalan)
    $pembatalan ??= null;
    $urlBuktiBatal ??= null;
    $urlPesanLagi ??= route('kamar');
    $kembaliDana ??= null;
    // Email Bagikan: hanya pemesan (token) dan hanya selama terkonfirmasi atau sedang menginap
    $urlEmail = ($pesanBagikan['bolehEmail'] ?? false) && ! empty($token) ? route('reservasi.email', ['kode' => $r->reservation_code, 't' => $token]) : null;
    $masuk = $r->masuk();
    $keluar = $r->keluar();
    $malam = $masuk && $keluar ? (int) $masuk->diffInDays($keluar) : 0;
    $nota = $r->stayInvoice;
    $kamar = $r->kamarBerlaku()->isNotEmpty() ? $r->kamarBerlaku() : $r->rooms->where('status', '!=', 'moved');
    // Reservasi yang berakhir: tambahan per kamar seperti saat aktif, dan total semula = biaya kamar + tambahan
    $kamarBatal = $pembatalan ? \App\Services\Reservasi\RincianPembatalan::kamar($r, $kamar->values()) : null;
    $telepon = $wisma['telepon'] ?? config('wisma.telepon');
    $instansi = $r->request !== null;
    $dpDibayar = $r->dpDibayar();
    // Instansi kredit: sisa setelah uang muka ditagihkan ke instansi, bukan dilunasi saat check-out
    $kreditInstansi = $instansi && \App\Services\Reservasi\FolioService::terminMenginap($r) === 'credit';
    // Instansi aturan baru yang pesanannya diubah pengelola: kekurangan uang muka (dibayar sebelum check-in) atau saldo ditahan
    $kurangDp = ReservasiService::kekuranganUangMuka($r);
    $saldoDp = ReservasiService::saldoDitahan($r);
    $siapBayar = ! $dibagikan && ($r->status === 'pending_payment' || $kurangDp > 0) && PembayaranMidtrans::siap();
    $hp = $r->customer?->phone;
    $hpSamar = $hp ? substr($hp, 0, 4).str_repeat('•', max(0, strlen($hp) - 7)).substr($hp, -3) : '—';
    // Catatan tanpa status (misalnya tautan kelola dikirim ulang) bukan alasan perubahan status
    $catatanTerakhir = $r->logs->where('event_type', 'status_change')->whereNotNull('status')->sortByDesc('id')->first()?->note;
    $jamMasuk = ReservasiService::jamCheckIn();
    $jamKeluar = str_replace(':', '.', substr((string) \App\Models\Setting::get('check_out_time', '12:00'), 0, 5));
    // Kartu Layanan tamu (AksesReservasi): pemegang token tautan ini atau akun pemilik; tidak untuk tautan bagikan.
    // Terkonfirmasi: pra-pesan makanan, laundry nonaktif sampai check-in. Check-in: makanan dan laundry ke kamar.
    $pemilik = auth()->check() && $r->customer?->user_id === auth()->id();
    $denganToken = ! $hanyaLihat && ! empty($token);
    $layananTamu = ! $dibagikan && ($denganToken || $pemilik) && in_array($r->status, ['confirmed', 'checked_in'], true) && $r->kamarBerlaku()->isNotEmpty();
    // Token hanya setelah terkonfirmasi (Reservation::tokenBolehTampil); terkonfirmasi dan check-in di kartu Layanan tamu
    $tokenTampil = ! $hanyaLihat && ! $dibagikan && $r->access_token && $r->tokenBolehTampil();
    // Token akses (Cek pesanan) di rincian bila tidak ada kartu kode bukti; tidak tampil lagi setelah reservasi berakhir
    $kodeDiRincian = $tokenTampil && ! $bukti && ! in_array($r->status, ['confirmed', 'checked_in'], true) && ! $pembatalan;
    // Pembagian tamu per kamar dari catatan log pembuatan; dipakai hanya bila jumlahnya cocok dengan kamar yang tampil
    $pembagian = $r->pembagianTamu();
    $pembagian = count($pembagian) === $kamar->count() ? array_values($pembagian) : [];
    // Kartu Detail menginap (x-detail-menginap): bukan pengajuan instansi yang belum ditetapkan kamarnya. Reservasi yang berakhir
    // memakai tambahan saat dibatalkan; baris kebijakan hanya selama belum check-in dan belum berakhir (bukan instansi).
    $detailMenginap = $kamar->isNotEmpty() && ! ($instansi && $r->status === 'waiting_approval')
        ? \App\Services\Reservasi\DetailMenginap::dariReservasi($r, $kamar, $kamarBatal ? array_map(fn ($t) => ['extra' => $t['extra'], 'sarapan' => $t['sarapan']], $kamarBatal['tambahan']) : null)
        : [];
    $kebijakanMenginap = $detailMenginap && $masuk && ! $instansi && in_array($r->status, ['pending_payment', 'confirmed'], true)
        ? \App\Services\Reservasi\DetailMenginap::kebijakan($masuk, $dpDibayar > 0 ? $dpDibayar : (float) $r->dp_amount_required, app(ReservasiService::class)->sudahDiubahTamu($r))
        : null;
    // Langkah 3 dari 3: uang muka reservasi online sudah diterima
    $terkonfirmasi = ! $instansi && in_array($r->status, ['confirmed', 'checked_in'], true) && $dpDibayar > 0;

    [$judul, $pesan, $warna] = match ($r->status) {
        'pending_payment' => ['Menunggu uang muka', ($instansi ? 'Pengajuan disetujui. ' : '').'Bayar uang muka sebelum '.$r->dp_due_at->translatedFormat('j F Y, H.i').' WITA. Lewat dari itu reservasi dibatalkan otomatis'.($instansi ? ' dan kamar dilepas.' : '.'), 'maintenance'],
        'waiting_approval' => ['Pengajuan sedang diperiksa', 'Manager kami memeriksa ketersediaan kamar dan menghubungi narahubung lewat WhatsApp atau email.', 'maintenance'],
        'confirmed' => ['Reservasi terkonfirmasi', match (true) {
            $instansi && $dpDibayar > 0 => 'Uang muka sudah kami terima dan kamar sudah ditetapkan. '.($kreditInstansi ? 'Sisa tagihan dikirim ke instansi sesuai kesepakatan.' : 'Sisa pembayaran dilunasi saat check-out.'),
            $instansi => 'Kamar sudah ditetapkan. Tagihan dikirim ke instansi sesuai kesepakatan.',
            default => 'Uang muka sudah kami terima. Sisa pembayaran dilunasi di resepsionis.',
        }, 'available'],
        'checked_in' => ['Sedang menginap', 'Selamat beristirahat. Check-out paling lambat pukul '.$jamKeluar.' WITA.', 'available'],
        'checked_out' => ['Selesai', 'Terima kasih sudah menginap di Wisma Trans.', 'available'],
        'rejected' => ['Pengajuan belum dapat diterima', $catatanTerakhir ?: 'Hubungi kami untuk mengajukan ulang.', 'dirty'],
        'no_show' => ['Tamu tidak datang', 'Reservasi berakhir karena tamu tidak datang sampai batas kedatangan. Uang muka tidak dikembalikan.', 'dirty'],
        default => ['Reservasi dibatalkan', $catatanTerakhir ?: 'Reservasi ini sudah dibatalkan.', 'dirty'],
    };
    // Token akses untuk Cek pesanan; selama menunggu persetujuan disebut kode akses.
    $labelKode = 'Token';
    $catatan = $r->catatanTerpilah();
    $adaCatatan = $catatan['kebutuhan'] || $catatan['teks'] !== '';
    $gaya = [
        'dirty' => 'border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.08)] text-status-dirty',
        'maintenance' => 'border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] text-[#8A5E10]',
        'available' => 'border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)] text-status-available',
    ][$warna];
@endphp

<x-layouts.guest :title="$title">
<div @class(['wt-teks-ringkas wt-container animate-wt-masuk py-10 sm:py-14', 'max-w-[980px]' => $siapBayar, 'max-w-[820px]' => ! $siapBayar])
     x-data>
    {{-- Perubahan oleh staf (disetujui, check-in, refund) tampil tanpa muat ulang manual; pembayaran memakai x-bayar-online --}}
    @if (! $dibagikan && $r->status !== 'pending_payment' && ! $siapBayar)
        <x-pantau-status :url="route('reservasi.versi', array_filter(['kode' => $r->reservation_code, 't' => $token ?? null]))" :data="\App\Services\Realtime\StatusTamu::reservasi($r)" />
    @endif

    @if (auth()->check() && ! $dibagikan)
        <a href="{{ route('pesanan') }}" class="mb-4 inline-flex items-center gap-1.5 pointer-coarse:min-h-11 text-[13px] text-ink-500 hover:text-clay-600">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>Pesanan saya
        </a>
    @endif
    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <div class="font-display text-[11px] font-semibold uppercase tracking-[.22em] text-clay-600" data-langkah>{{ $terkonfirmasi ? 'Langkah 3 dari 3 · Pesanan terkonfirmasi' : ($instansi ? 'Pengajuan reservasi instansi' : 'Reservasi kamar') }}</div>
            <div class="mt-1.5 flex flex-wrap items-center gap-3">
                <h1 class="m-0 font-display text-[20px] sm:text-[26px] font-extrabold uppercase tracking-[.03em] tabular-nums">{{ $r->reservation_code }}</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold {{ $gaya }}" data-lencana-status>
                    <span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ $judul }}
                </span>
            </div>
            <div class="mt-1 text-sm text-ink-500">Dipesan {{ $r->created_at->translatedFormat('l, j F Y · H.i') }} WITA</div>
        </div>
        {{-- Bagikan: tautan lihat bertanda tangan (tanpa token akses), bukan alamat halaman ini. Isi pesan dari
             App\Services\Reservasi\PesanBagikan (tanpa token dan tautan layanan). --}}
        @if ($urlBagikan && $pesanBagikan)
            <div class="relative" data-bagikan
                 x-data="{
                     menu: false, disalin: '', gagal: false, bisaShare: typeof navigator.share === 'function',
                     url: @js($urlBagikan), pesan: @js($pesanBagikan),
                     get wa() { return this.pesan.wa; },
                     get biasa() { return this.pesan.biasa; },
                     {{-- Email: dikirim server (ReservasiTamuController::kirimEmail) ke alamat yang diisi di dialog --}}
                     surel: { buka: false, alamat: '', galat: '', mengirim: false },
                     bukaEmail() { this.tutup(false); this.surel.galat = ''; this.surel.buka = true; this.$nextTick(() => this.$refs.emailPenerima?.focus()); },
                     async kirimEmail() {
                         if (this.surel.mengirim) return;
                         this.surel.mengirim = true; this.surel.galat = '';
                         try {
                             const res = await fetch(@js($urlEmail), { method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content }, body: JSON.stringify({ email: this.surel.alamat }) });
                             const data = await res.json().catch(() => ({}));
                             if (res.ok) { this.surel.buka = false; this.surel.alamat = ''; this.$store.toasts.tampil(data.pesan); }
                             else { this.surel.galat = data.errors?.email?.[0] || data.pesan || 'Email gagal dikirim. Coba lagi.'; }
                         } catch (e) { this.surel.galat = 'Tidak dapat terhubung ke server. Coba lagi.'; }
                         this.surel.mengirim = false;
                     },
                     tutup(fokus = true) { if (! this.menu) return; this.menu = false; if (fokus) this.$refs.tombol.focus(); },
                     async bagikan() { try { await navigator.share({ title: this.pesan.subjek, text: this.wa }); this.tutup(); } catch (e) {} },
                     salinCadangan(isi) {
                         const t = document.createElement('textarea');
                         t.value = isi; t.setAttribute('readonly', ''); t.style.position = 'fixed'; t.style.opacity = '0';
                         document.body.appendChild(t); t.select();
                         let ok = false;
                         try { ok = document.execCommand('copy'); } catch (e) {}
                         t.remove();
                         return ok;
                     },
                     {{-- jenis: 'tautan' (hanya tautan lihat) atau 'pesan' (seluruh teks versi WhatsApp) --}}
                     async salin(jenis) {
                         const isi = jenis === 'pesan' ? this.wa : this.url;
                         let ok = false;
                         try { await navigator.clipboard.writeText(isi); ok = true; } catch (e) { ok = this.salinCadangan(isi); }
                         this.gagal = ! ok && jenis === 'tautan';
                         if (! ok) { if (jenis === 'pesan') this.$store.toasts.tampil('Pesan tidak dapat disalin', '#E8AC45'); return; }
                         this.disalin = jenis;
                         this.$store.toasts.tampil(jenis === 'pesan' ? 'Pesan disalin' : 'Tautan disalin');
                         setTimeout(() => this.disalin = '', 2500);
                     },
                 }"
                 @keydown.escape.window="tutup()" @click.outside="tutup(false)">
                <button type="button" x-ref="tombol" @click="menu = ! menu" :aria-expanded="menu" aria-haspopup="menu" aria-controls="menu-bagikan"
                        class="inline-flex h-9 pointer-coarse:h-11 items-center gap-2 rounded-full border border-cream-300 bg-cream-50 px-4 text-[13px] text-brown-800 hover:bg-cream-200">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="m8.6 13.5 6.8 4M15.4 6.5l-6.8 4"/></svg>
                    Bagikan
                </button>
                <div id="menu-bagikan" x-show="menu" x-cloak x-transition.opacity.duration.150ms role="menu" aria-label="Bagikan reservasi"
                     class="absolute left-0 top-full z-30 mt-2 w-[min(300px,calc(100vw-32px))] rounded-lg border border-cream-300 bg-cream-50 p-1.5 shadow-wt-lg sm:left-auto sm:right-0" data-menu-bagikan>
                    @php $item = 'flex w-full items-center gap-3 rounded-md border-0 bg-transparent px-2.5 py-2.5 text-left text-sm text-ink-900 hover:bg-cream-200 hover:text-ink-900 hover:no-underline'; @endphp
                    <button type="button" x-show="bisaShare" @click="bagikan()" role="menuitem" class="{{ $item }}">
                        <svg class="flex-none text-clay-600" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 12v7a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-7M16 6l-4-4-4 4M12 2v13"/></svg>
                        Bagikan…
                    </button>
                    <a :href="'https://wa.me/?text=' + encodeURIComponent(wa)" target="_blank" rel="noopener" @click="tutup(false)" role="menuitem" class="{{ $item }}" data-bagikan-wa>
                        <span class="block h-4 w-4 flex-none bg-[#25A244]" style="-webkit-mask: url('{{ asset('ds/icons/whatsapp.svg') }}') center/contain no-repeat; mask: url('{{ asset('ds/icons/whatsapp.svg') }}') center/contain no-repeat" aria-hidden="true"></span>
                        WhatsApp
                    </a>
                    @if ($urlEmail)
                        <button type="button" @click="bukaEmail()" role="menuitem" class="{{ $item }}" data-bagikan-email>
                            <svg class="flex-none text-clay-600" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>
                            Email
                        </button>
                    @endif
                    <button type="button" @click="salin('tautan')" role="menuitem" class="{{ $item }}" data-bagikan-salin>
                        <svg class="flex-none text-clay-600" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>
                        <span x-text="disalin === 'tautan' ? 'Tautan disalin' : 'Salin tautan'" :class="disalin === 'tautan' && 'font-semibold text-status-available'">Salin tautan</span>
                    </button>
                    <button type="button" @click="salin('pesan')" role="menuitem" class="{{ $item }}" data-bagikan-salin-pesan>
                        <svg class="flex-none text-clay-600" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                        <span x-text="disalin === 'pesan' ? 'Pesan disalin' : 'Salin pesan'" :class="disalin === 'pesan' && 'font-semibold text-status-available'">Salin pesan</span>
                    </button>
                    {{-- Bila browser menolak menyalin: tautan ditampilkan untuk disalin manual --}}
                    <input x-show="gagal" x-cloak type="text" readonly :value="url" @focus="$event.target.select()" aria-label="Tautan lihat reservasi" class="wt-input mx-1 mb-1 mt-0.5 h-9 w-[calc(100%-8px)] text-xs">
                    <p class="m-0 mt-1 border-t border-cream-300 px-2.5 pb-1 pt-2 text-[11px] leading-relaxed text-ink-500" data-catatan-bagikan>
                        Tautan ini hanya untuk melihat. Pembatalan dan perubahan hanya bisa dilakukan oleh pemesan.
                    </p>
                </div>
                @if ($urlEmail)
                    <div x-show="surel.buka" x-cloak class="fixed inset-0 z-[60] flex items-center justify-center p-4" @keydown.escape.window="surel.buka = false" data-dialog-email>
                        <div class="absolute inset-0 bg-[rgba(62,42,28,.44)]" @click="surel.buka = false"></div>
                        <form @submit.prevent="kirimEmail()" novalidate role="dialog" aria-modal="true" aria-labelledby="judul-email"
                              class="relative w-[400px] max-w-full rounded-lg border border-cream-300 bg-cream-50 p-5 shadow-wt-lg">
                            <h2 id="judul-email" class="m-0 font-display text-[15px] font-extrabold uppercase tracking-[.06em]">Kirim lewat email</h2>
                            <label class="mt-4 block"><span class="wt-field-label mb-1.5 block">Email penerima <x-tanda-wajib /></span>
                                <input type="email" x-ref="emailPenerima" x-model="surel.alamat" maxlength="150" autocomplete="email" placeholder="nama@contoh.com"
                                       aria-required="true" class="wt-input h-11" :class="surel.galat && 'is-invalid'"></label>
                            <p x-show="surel.galat" x-cloak x-text="surel.galat" class="m-0 mt-1.5 text-xs font-medium text-status-dirty" role="alert"></p>
                            <p class="m-0 mt-2 text-xs leading-relaxed text-ink-500">Email berisi ringkasan reservasi dan tautan detail.</p>
                            <div class="mt-4 flex gap-2">
                                <button type="submit" :disabled="surel.mengirim" :aria-busy="surel.mengirim" x-text="surel.mengirim ? 'Mengirim…' : 'Kirim'" class="h-11 flex-1 rounded border-0 bg-clay-500 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:cursor-wait disabled:opacity-70" data-kirim-email>Kirim</button>
                                <button type="button" @click="surel.buka = false" class="h-11 rounded border border-cream-300 bg-transparent px-5 text-[13px] text-brown-800 hover:bg-cream-200">Batal</button>
                            </div>
                        </form>
                    </div>
                @endif
            </div>
        @endif
    </div>
    {{-- Pengajuan instansi: kode untuk memantau (kode reservasi, dipakai di Cek Pesanan bersama nomor WhatsApp penanggung jawab) --}}
    @if ($instansi && $r->status === 'waiting_approval')
        <div class="wt-card mb-5 p-5" data-kode-pengajuan>
            <x-kode-salin :kode="$r->reservation_code" label="Kode pengajuan" besar
                          catatan="Simpan kode ini. Cek status kapan saja di menu Cek Pesanan dengan kode ini dan nomor WhatsApp penanggung jawab." />
        </div>
    @endif

    {{-- Tahapan reservasi instansi. Data array: tahap baru cukup ditambah satu baris. Setelah disetujui, PIC membayar uang muka;
         terkonfirmasi (uang muka diterima) berarti tinggal check-in. --}}
    @if ($instansi && $r->status !== 'cancelled')
        @php
            $tahapan = [
                'diajukan' => 'Diajukan',
                'diperiksa' => 'Diperiksa Manager',
                'disetujui' => 'Disetujui',
                'uang_muka' => 'Uang muka',
                'checkin' => 'Check-in',
            ];
            $tahapAktif = match ($r->status) {
                'waiting_approval', 'rejected' => 'diperiksa',
                'pending_payment' => 'uang_muka',
                'confirmed', 'no_show', 'checked_in', 'checked_out' => 'checkin',
                default => 'diajukan',
            };
            $urutAktif = array_search($tahapAktif, array_keys($tahapan), true);
            $ditolak = $r->status === 'rejected';
            // Keterangan kecil di garis waktu HP, dari data yang sudah tampil di halaman ini (waktu kirim di kepala halaman,
            // batas proses ReservasiService::teksJamProses, waktu tolak dari log yang sama dengan kotak penolakan)
            $waktuTahap = fn ($t) => $t->translatedFormat('D, j M').' · '.$t->format('H.i').' WITA';
            $waktuTolak = $ditolak ? \App\Services\Reservasi\RincianPembatalan::logAkhir($r)?->changed_at : null;
            $ketTahap = [
                'diajukan' => $r->created_at ? $waktuTahap($r->created_at) : null,
                'diperiksa' => $ditolak ? ($waktuTolak ? $waktuTahap($waktuTolak) : null)
                    : ($r->status === 'waiting_approval' ? 'Paling lambat '.ReservasiService::teksJamProses() : null),
            ];
        @endphp
        {{-- HP (< sm): kartu dengan kepala "Tahap pengajuan · N dari M" dan garis waktu tegak; sm ke atas tetap mendatar seperti semula --}}
        <div class="mb-6 max-sm:rounded-[6px] max-sm:border max-sm:border-cream-300 max-sm:bg-cream-50 max-sm:p-4" data-kartu-tahap>
        <div class="mb-3.5 flex items-center justify-between gap-3 sm:hidden" aria-hidden="true">
            <span class="wt-eyebrow text-ink-500">Tahap pengajuan</span>
            <span class="text-[12px] font-bold tabular-nums text-ink-500 max-sm:text-[12px]">{{ $urutAktif + 1 }} dari {{ count($tahapan) }}</span>
        </div>
        <ol class="m-0 flex list-none flex-col gap-2.5 p-0 max-sm:gap-0 sm:flex-row sm:items-center sm:gap-0" aria-label="Tahapan pengajuan" data-tahap-pengajuan>
            @foreach (array_keys($tahapan) as $i => $kunci)
                @php
                    $ini = $i === $urutAktif;
                    $lewat = $i < $urutAktif || ($ini && in_array($r->status, ['checked_in', 'checked_out'], true));
                    $merah = $ini && $ditolak;
                    $label = $merah ? 'Ditolak' : $tahapan[$kunci];
                @endphp
                <li class="relative flex min-w-0 items-center gap-2 max-sm:items-start max-sm:gap-3 max-sm:pb-3.5 max-sm:last:pb-0 sm:flex-1" data-tahap="{{ $kunci }}" @if ($ini) aria-current="step" data-tahap-aktif="{{ $label }}" @endif>
                    @unless ($loop->last)
                        {{-- HP: garis tegak 2px ke lingkaran berikutnya; hijau setelah tahap yang sudah lewat --}}
                        <span @class(['absolute bottom-0 left-[10px] top-[22px] w-0.5 sm:hidden', 'bg-status-available' => $lewat && ! $merah, 'bg-cream-300' => ! $lewat || $merah]) aria-hidden="true"></span>
                    @endunless
                    <span @class([
                        'flex h-7 w-7 flex-none items-center justify-center rounded-full text-[12px] font-bold max-sm:h-[22px] max-sm:w-[22px] max-sm:text-[11px]',
                        'bg-status-dirty text-cream-50 max-sm:shadow-[0_0_0_4px_rgba(212,81,74,.15)]' => $merah,
                        'bg-status-available text-cream-50' => $lewat && ! $merah,
                        'bg-brown-800 text-cream-50 max-sm:bg-clay-500 max-sm:shadow-[0_0_0_4px_rgba(181,113,74,.18)]' => $ini && ! $lewat && ! $merah,
                        'border border-cream-300 bg-cream-50 text-ink-500 max-sm:border-[1.5px] max-sm:border-dashed max-sm:border-cream-400 max-sm:bg-cream-100' => ! $ini && ! $lewat,
                    ]) aria-hidden="true">@if (! $ini && ! $lewat)<span class="max-sm:hidden">{{ $i + 1 }}</span>@else{{ $merah ? '×' : ($lewat ? '✓' : $i + 1) }}@endif</span>
                    <span class="flex min-w-0 flex-col max-sm:pt-px">
                        <span @class(['text-[13px]', 'font-semibold text-status-dirty max-sm:font-bold' => $merah, 'font-semibold text-ink-900' => $lewat && ! $merah, 'font-semibold text-ink-900 max-sm:font-bold max-sm:text-clay-600' => $ini && ! $lewat && ! $merah, 'text-ink-500' => ! $ini && ! $lewat])>{{ $label }}</span>
                        @if (! empty($ketTahap[$kunci]))
                            <span class="mt-0.5 text-[12px] text-ink-500 max-sm:text-[12px] sm:hidden" data-ket-tahap>{{ $ketTahap[$kunci] }}</span>
                        @endif
                    </span>
                    @unless ($loop->last)
                        <span class="mx-3 hidden h-px min-w-4 flex-1 bg-cream-300 sm:block" aria-hidden="true"></span>
                    @endunless
                </li>
            @endforeach
        </ol>
        </div>
        {{-- Menunggu persetujuan: kamar belum ditahan, batas proses ReservasiService::JAM_PROSES_PENGAJUAN sejak dikirim --}}
        @if ($r->status === 'waiting_approval')
            <p class="-mt-3 max-sm:mt-3 mb-6 rounded-md border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3 py-2 text-[13px] leading-snug text-[#7A520C]" role="note" data-kamar-belum-ditahan>{{ ReservasiService::teksKamarBelumDitahan($r) }}</p>
        @endif
    @endif

    @if ($dibagikan)
        <div class="mb-6 flex items-start gap-3 rounded-lg border border-[rgba(108,149,196,.35)] bg-[rgba(108,149,196,.08)] px-5 py-4" role="note" data-mode-bagikan>
            <svg class="mt-0.5 flex-none text-[#3F6B9C]" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/></svg>
            <p class="m-0 text-[13px] leading-relaxed text-ink-900"><span class="font-semibold">Dibagikan oleh pemesan, hanya untuk melihat.</span> Pembatalan dan perubahan hanya bisa dilakukan oleh pemesan.</p>
        </div>
    @elseif ($hanyaLihat)
        <x-tamu.mode-lihat jenis="reservasi" :kode="$r->reservation_code" :hp="$r->customer?->phone" :email="$r->customer?->email" :telepon="$wisma['telepon'] ?? '0822-9222-4111'" />
    @endif
    @if (session('status') && ! $pembatalan)
        <div class="mb-5 rounded-lg border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)] px-5 py-3.5 text-sm text-ink-900" role="status">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="mb-5 rounded-lg border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-5 py-3.5 text-sm text-ink-900" role="alert">{{ $errors->first() }}</div>
    @endif

    @if ($siapBayar)
        {{-- Lihat saja: tanpa token, endpoint bayar dan cek memeriksa izin di session --}}
        <x-bayar-online :url-bayar="route('reservasi.bayar', array_filter(['kode' => $r->reservation_code, 't' => $token]))"
                        :url-cek="route('reservasi.cek', array_filter(['kode' => $r->reservation_code, 't' => $token]))"
                        :jumlah="$r->jumlahBayar()" :batas="$r->batasBayar()" :tagihan="$tagihan"
                        :judul="$kurangDp > 0 ? 'Bayar tambahan uang muka' : 'Bayar uang muka'" :teks-lunas="$kurangDp > 0 ? 'Tambahan uang muka lunas.' : 'Reservasi terkonfirmasi.'"
                        :label-jumlah="$kurangDp > 0 ? 'Tambahan uang muka' : ReservasiService::labelUangMuka($r)"
                        :keterangan="match (true) {
                            $kurangDp > 0 => \App\Support\KetentuanReservasi::kekuranganPic($kurangDp),
                            $instansi => (($ketDp = ReservasiService::keteranganUangMukaInstansi($r)) ? $ketDp.'. ' : '').'Kode bukti check-in dikirim setelah uang muka diterima.'
                                .(ReservasiService::lunasDiMukaInstansi($r) ? '' : ' '.($kreditInstansi ? 'Sisanya ditagihkan ke instansi sesuai kesepakatan.' : 'Sisanya dibayar saat check-out.')),
                            default => 'Kamar terkonfirmasi setelah uang muka diterima. Sisanya dibayar saat check-out.',
                        }">
            <dl class="m-0 mt-5 flex flex-col gap-1.5 border-t border-cream-300 pt-4 text-xs">
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Menginap</dt><dd class="m-0 text-right font-semibold">{{ ReservasiService::rentang($masuk, $keluar) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Kamar</dt><dd class="m-0 text-right font-semibold">{{ $kamar->countBy(fn ($k) => $k->roomType->name)->map(fn ($n, $t) => "{$n} {$t}")->join(', ') }}</dd></div>
                @if (($tambahanKamar = \App\Services\Reservasi\TambahanKamar::ringkasan($r))->isNotEmpty())
                    <div class="flex justify-between gap-3" data-tambahan-reservasi><dt class="text-ink-500">Tambahan</dt><dd class="m-0 text-right font-semibold">{{ $tambahanKamar->join('; ') }}</dd></div>
                @endif
                <div class="flex justify-between gap-3"><dt class="text-ink-500">{{ $tambahanKamar->isNotEmpty() ? 'Total' : 'Total kamar' }}</dt><dd class="m-0 font-semibold tabular-nums">{{ $rp($nota?->total_amount) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-ink-500">{{ $kreditInstansi ? 'Sisa ditagihkan ke instansi' : 'Sisa saat check-out' }}</dt><dd class="m-0 font-semibold tabular-nums">{{ $rp((float) $nota?->total_amount - (float) $r->dp_amount_required) }}</dd></div>
            </dl>
            {{-- Instansi aturan baru: batal gratis sampai N × 24 jam sebelum jam check-in, atau tidak ada masa batal gratis --}}
            @if ($instansi && ReservasiService::aturanInstansiBaru($r))
                <div class="mt-4 border-t border-cream-300 pt-4 text-xs" data-batal-instansi>
                    <div class="text-ink-500">Pembatalan</div>
                    <p class="mb-0 mt-0.5 font-semibold leading-relaxed">{{ ReservasiService::teksBatalInstansi($r) }}</p>
                </div>
            @endif
            @if ($r->menampilkanBatasNoShow())
                <div class="mt-4 border-t border-cream-300 pt-4 text-xs" data-batas-noshow>
                    <div class="text-ink-500">Batas kedatangan</div>
                    <div class="mt-0.5 font-semibold">{{ $r->teksBatasNoShow() }}</div>
                    <p class="mb-0 mt-1.5 leading-relaxed text-ink-500">{{ \App\Models\Reservation::KETERANGAN_NO_SHOW }}</p>
                </div>
            @endif
        </x-bayar-online>
    @elseif ($pembatalan && $r->status === 'rejected')
        {{-- Pengajuan instansi ditolak: alasan dari Manager dan Ajukan kembali (formulir terisi data pengajuan ini) --}}
        <div class="rounded-lg border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.08)] px-5 py-4" role="status" data-kotak-ditolak>
            <div class="flex items-start gap-3">
                <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-[rgba(212,81,74,.14)] text-status-dirty" aria-hidden="true">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </span>
                <div class="min-w-0">
                    <div class="font-display text-base font-bold text-status-dirty">{{ $pembatalan['judul'] }}</div>
                    @if ($pembatalan['waktu'])
                        <p class="mb-0 mt-0.5 text-sm text-ink-900/80" data-waktu-batal>{{ $pembatalan['waktu'] }}</p>
                    @endif
                </div>
            </div>
            <div class="mt-3 border-t border-[rgba(212,81,74,.2)] pt-3">
                <div class="text-[11px] font-bold uppercase tracking-[.08em] text-ink-500">Alasan</div>
                <p class="mb-0 mt-1 whitespace-pre-line text-sm font-semibold text-ink-900" data-alasan-batal>{{ $pembatalan['alasan'] }}</p>
            </div>
            <p class="mb-0 mt-3 text-[13px] text-ink-900/80">Anda dapat mengajukan kembali dengan tanggal atau jumlah kamar lain.</p>
            <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
                <a href="{{ $urlPesanLagi }}" class="inline-flex h-10 items-center rounded bg-clay-500 px-5 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline" data-pesan-lagi data-ajukan-kembali>Ajukan kembali</a>
                <a href="tel:{{ preg_replace('/\D/', '', $telepon) }}" class="text-[13px] text-ink-900 underline underline-offset-2 hover:text-clay-600">Hubungi resepsionis: {{ $telepon }}</a>
            </div>
        </div>
    @elseif ($pembatalan)
        {{-- Satu kotak status: judul, waktu, rincian pembatalan (label–nilai), Pesan lagi, dan kontak resepsionis --}}
        <div class="rounded-lg border px-5 py-4 {{ $gaya }}" role="status" data-kotak-batal>
            <div class="font-display text-base font-bold">{{ $pembatalan['judul'] }}</div>
            @if ($pembatalan['waktu'])
                <p class="mb-0 mt-0.5 text-sm text-ink-900/80" data-waktu-batal>{{ $pembatalan['waktu'] }}</p>
            @endif
            <dl class="m-0 mt-3 grid gap-x-6 gap-y-2 border-t border-[rgba(212,81,74,.2)] pt-3 text-sm sm:grid-cols-[auto_minmax(0,1fr)]">
                <dt class="text-ink-500">Alasan</dt>
                <dd class="m-0 font-semibold text-ink-900" data-alasan-batal>{{ $pembatalan['alasan'] }}</dd>
                <dt class="text-ink-500">{{ $pembatalan['labelOleh'] }}</dt>
                <dd class="m-0 font-semibold text-ink-900" data-pembatal>{{ $pembatalan['oleh'] }}</dd>
            </dl>
            <div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2">
                <a href="{{ $urlPesanLagi }}" class="inline-flex h-10 items-center rounded bg-clay-500 px-5 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline" data-pesan-lagi>{{ $instansi ? 'Ajukan ulang' : 'Pesan lagi' }}</a>
                <a href="tel:{{ preg_replace('/\D/', '', $telepon) }}" class="text-[13px] text-ink-900 underline underline-offset-2 hover:text-clay-600">Hubungi resepsionis: {{ $telepon }}</a>
            </div>
        </div>

        {{-- Pengembalian uang muka: hanya bila ada uang muka yang dibayar --}}
        @if ($dp = $pembatalan['uangMuka'])
            <section class="wt-card mt-6 p-5 sm:p-6" aria-labelledby="judul-pengembalian" data-kartu-pengembalian>
                <h2 id="judul-pengembalian" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em]">Pengembalian uang muka</h2>
                <dl class="m-0 mt-3 flex flex-col gap-2 text-sm">
                    <div class="flex flex-wrap justify-between gap-x-3 gap-y-0.5">
                        <dt class="text-ink-500">Uang muka dibayar</dt>
                        <dd class="m-0 text-right tabular-nums" data-dp-dibayar>{{ collect([$rp($dp['dibayar']), $dp['metode'], $dp['tanggal']])->filter()->join(' · ') }}</dd>
                    </div>
                    @if ($dp['penuh'])
                        <div class="flex justify-between gap-3">
                            <dt class="text-ink-500">Dikembalikan</dt>
                            <dd class="m-0 font-semibold tabular-nums text-status-available" data-dp-kembali>{{ $rp($dp['kembali']) }} (penuh)</dd>
                        </div>
                    @else
                        <div class="flex justify-between gap-3">
                            <dt class="text-ink-500">Dikembalikan ({{ $dp['persen'] }}%)</dt>
                            <dd class="m-0 font-semibold tabular-nums text-status-available" data-dp-kembali>{{ $rp($dp['kembali']) }}</dd>
                        </div>
                        <div class="flex justify-between gap-3">
                            <dt class="text-ink-500">Tidak dikembalikan</dt>
                            <dd class="m-0 tabular-nums text-ink-500" data-dp-tidak>{{ $rp($dp['tidak']) }}</dd>
                        </div>
                    @endif
                </dl>
                <div class="mt-4 border-t border-cream-300 pt-3.5 text-[13px] leading-relaxed" data-status-pengembalian>
                    @if ($dp['kembali'] > 0 && $kembaliDana)
                        @include('tamu.partials.status-pengembalian', ['kembali' => $kembaliDana, 'bolehIsi' => ! $hanyaLihat && ! $dibagikan && $token, 'formHp' => ! $kelolaTampil])
                    @else
                        <p class="m-0 text-ink-900">{{ $dp['batas'] }}</p>
                    @endif
                </div>
                @if ($urlBuktiBatal)
                    <a href="{{ $urlBuktiBatal }}" target="_blank" rel="noopener" data-bukti-batal
                       class="mt-4 inline-flex h-10 items-center gap-2 rounded bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900 hover:text-cream-50 hover:no-underline">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14"/></svg>
                        Unduh bukti pembatalan (PDF)
                    </a>
                @endif
            </section>
        @endif
    @else
        <div class="rounded-lg border px-5 py-4 {{ $gaya }}" role="status">
            <div class="font-display text-base font-bold">{{ $judul }}</div>
            <p class="mb-0 mt-1 text-sm text-ink-900/80">{{ $pesan }}</p>
            @if ($r->status === 'pending_payment' && ! $dibagikan)
                <p class="mb-0 mt-2 text-sm text-ink-900/80">Pembayaran online sedang tidak tersedia. Hubungi resepsionis {{ $wisma['telepon'] ?? '' }} untuk membayar uang muka.</p>
            @endif
            @if (in_array($r->status, ['cancelled', 'no_show', 'rejected'], true))
                <div class="mt-4">
                    <a href="{{ $instansi ? route('instansi') : route('kamar') }}"{!! $instansi ? \App\Support\MasukInstansi::klik() : '' !!} class="inline-flex h-10 items-center rounded bg-clay-500 px-5 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline">{{ $instansi ? 'Ajukan ulang' : 'Pesan lagi' }}</a>
                </div>
            @endif
        </div>
    @endif

    @if (! $pembatalan && $kembaliDana)
        <section class="wt-card mt-6 p-5 sm:p-6" aria-labelledby="judul-pengembalian-selisih" data-kartu-pengembalian>
            <h2 id="judul-pengembalian-selisih" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em]">Pengembalian dana</h2>
            <p class="mb-0 mt-1.5 text-sm text-ink-900">Kelebihan pembayaran {{ $rp($kembaliDana['jumlah']) }} dikembalikan kepada Anda.</p>
            <div class="mt-3 text-[13px] leading-relaxed">
                @include('tamu.partials.status-pengembalian', ['kembali' => $kembaliDana, 'bolehIsi' => ! $hanyaLihat && ! $dibagikan && $token, 'formHp' => ! $kelolaTampil])
            </div>
        </section>
    @endif

    {{-- Bukti pemesanan instansi: kode bukti untuk staf yang ditugaskan menginap --}}
    @if ($bukti)
        <div class="wt-card mt-6 flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
            {{-- Kode bukti: turunan (bukan token), hanya dipakai di resepsionis saat check-in --}}
            <x-kode-salin :kode="$r->kodeBukti()" label="Kode bukti" besar class="flex-1"
                          catatan="Bagikan hanya kepada staf yang ditugaskan menginap.">
                <p class="mb-0 mt-2 text-sm leading-relaxed text-ink-900">{{ \App\Services\Reservasi\BuktiInstansi::TEKS_TERUSKAN }}</p>
            </x-kode-salin>
            <div class="flex flex-none flex-col gap-2">
                <a href="{{ $bukti['url'] }}" target="_blank" rel="noopener" class="inline-flex h-9 items-center gap-2 rounded-full bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900 hover:text-cream-50 hover:no-underline">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14"/></svg>
                    Unduh bukti (PDF)
                </a>
            </div>
        </div>
    @endif

    {{-- Layanan tamu lewat token reservasi: pra-pesan makanan sebelum check-in, makanan dan laundry ke kamar setelah check-in --}}
    @if ($layananTamu)
        @php $menginapSekarang = $r->status === 'checked_in'; @endphp
        <section class="wt-card mt-6 p-5 sm:p-6" aria-labelledby="judul-layanan-tamu" data-layanan-tamu>
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center">
                <div class="min-w-0 flex-1">
                    <h2 id="judul-layanan-tamu" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em]">Layanan tamu</h2>
                    <p class="mb-0 mt-1.5 text-sm leading-relaxed text-ink-900">
                        {{ $menginapSekarang ? 'Pesan makanan dan laundry ke kamar selama menginap.' : 'Pesan makanan untuk disiapkan saat Anda tiba.' }}
                    </p>
                </div>
                <div class="flex flex-none flex-wrap items-center gap-2">
                    <a href="{{ $r->urlPesanMakanan($denganToken) }}" data-pesan-makanan class="inline-flex h-10 pointer-coarse:h-11 items-center justify-center rounded-full bg-clay-500 px-5 text-[13px] font-semibold text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline">Pesan makanan</a>
                    @if ($menginapSekarang)
                        <a href="{{ $r->urlPesanLaundry($denganToken) }}" data-pesan-laundry class="inline-flex h-10 items-center justify-center rounded-full border border-clay-500 px-5 text-[13px] font-semibold text-clay-600 hover:bg-[rgba(181,113,74,.08)] hover:no-underline">Pesan laundry</a>
                    @endif
                </div>
            </div>
            @if ($tokenTampil)
                {{-- Token dan QR reservasi berdampingan (QR hanya setelah terkonfirmasi, Reservation::tokenBolehTampil) --}}
                <div class="mt-4 grid gap-4 border-t border-cream-300 pt-4 md:grid-cols-2 md:items-center">
                    <x-kode-salin :kode="$r->token()" label="Token" data-token-layanan
                                  catatan="Gunakan token ini untuk memesan di halaman Resto atau Laundry. Bisa juga menggunakan QR untuk memesan Resto dan Laundry." />
                    <x-qr-reservasi :r="$r" :unduh="route('reservasi.kartu-qr', ['kode' => $r->reservation_code, 't' => $r->access_token])" />
                </div>
            @endif
        </section>
    @endif

    {{-- Rincian menginap: tanggal dan jam, token, kamar per baris, ringkasan pembayaran, dan tindakan --}}
    @if ($pembatalan)
        <h2 class="mb-0 mt-8 font-display text-[11px] font-bold uppercase tracking-[.12em] text-ink-500" data-judul-rincian-batal>
            {{ ['rejected' => 'Rincian pengajuan yang ditolak', 'no_show' => 'Rincian reservasi (tamu tidak datang)'][$r->status] ?? 'Rincian reservasi yang dibatalkan' }}
        </h2>
    @endif
    @if ($detailMenginap)
        <section @class(['wt-card p-5 sm:p-6', 'mt-8' => ! $pembatalan, 'mt-2.5 opacity-70' => $pembatalan]) aria-labelledby="judul-detail-menginap" data-kartu-detail-menginap>
            <h2 id="judul-detail-menginap" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em]">Detail menginap</h2>
            <x-detail-menginap class="mt-3" :kelompok="$detailMenginap" :masuk="$masuk" :keluar="$keluar" :kebijakan="$kebijakanMenginap" id="status-menginap" />
        </section>
    @endif
    <div @class(['wt-card overflow-hidden p-0', 'mt-8' => ! $pembatalan && ! $detailMenginap, 'mt-4' => ! $pembatalan && $detailMenginap, 'mt-2.5 opacity-70' => $pembatalan]) data-rincian-menginap>
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-cream-300 px-5 py-4 sm:px-6">
            <div class="min-w-0">
                <div class="wt-micro-label">Menginap</div>
                <div class="mt-1 font-display text-[17px] font-bold">{{ $masuk?->translatedFormat('j M') }} – {{ $keluar?->translatedFormat('j M Y') }} · {{ $malam }} malam</div>
                {{-- Jam check-in dan check-out sudah ada di kartu Detail menginap --}}
                @unless ($detailMenginap)
                    <div class="mt-0.5 text-[13px] text-ink-500">Check-in mulai {{ $jamMasuk }} · Check-out paling lambat {{ $jamKeluar }} WITA</div>
                @endunless
                @if ($teksTerlambat = ReservasiService::teksDatangTerlambat($r))
                    <div class="mt-0.5 text-[13px] font-medium text-ink-900" data-datang-terlambat>{{ $teksTerlambat }}</div>
                @elseif (in_array($r->status, ['pending_payment', 'waiting_approval', 'confirmed'], true))
                    <div class="mt-0.5 text-[13px] text-ink-500" data-early-check-in>{{ ReservasiService::teksEarlyCheckIn() }}</div>
                @endif
            </div>
            {{-- Token tampil sekali saja: di sini, atau kode bukti instansi di kartu atas --}}
            @if ($kodeDiRincian)
                <div class="text-right" data-kode-akses>
                    <div class="wt-micro-label">{{ $labelKode }}</div>
                    <div class="mt-1 font-display text-[17px] font-bold tabular-nums tracking-[.06em]">{{ $r->token() }}</div>
                </div>
            @endif
        </div>

        @if ($instansi && $r->status === 'waiting_approval')
            <dl class="m-0 grid gap-x-6 gap-y-3 px-5 py-4 text-sm sm:grid-cols-2 sm:px-6">
                <div><dt class="text-xs text-ink-500">Instansi</dt><dd class="m-0 font-semibold" data-instansi-pengajuan>
                    @if ($r->institution)
                        {{ $r->institution->name }}
                    @elseif ($namaTulis = $r->instansiTulis())
                        {{ $namaTulis }} <span class="ml-1 whitespace-nowrap rounded-full bg-[rgba(232,172,69,.16)] px-2 py-0.5 align-middle text-[11px] font-semibold text-[#8A5E10]">menunggu konfirmasi</span>
                    @else
                        Diisi saat persetujuan
                    @endif
                </dd></div>
                <div><dt class="text-xs text-ink-500">Nama kegiatan</dt><dd class="m-0 font-semibold">{{ $r->request->event_name ?: '—' }}</dd></div>
                <div><dt class="text-xs text-ink-500">Kamar diajukan</dt><dd class="m-0 font-semibold">{{ $r->request->room_count }} kamar</dd></div>
                @if ($tamu = $r->pesertaInstansi())
                    <div><dt class="text-xs text-ink-500">Jumlah tamu</dt><dd class="m-0 font-semibold" data-jumlah-tamu>{{ $tamu }} orang</dd></div>
                @endif
                @if ($adaCatatan)
                    <div class="sm:col-span-2"><dt class="text-xs text-ink-500">Catatan</dt><dd class="m-0">@include('tamu.partials.catatan-tamu', ['catatan' => $catatan])</dd></div>
                @endif
            </dl>
        @else
            <ul class="m-0 list-none divide-y divide-cream-300 p-0">
                @foreach ($kamar->values() as $i => $k)
                    @php
                        $kasur = $k->room?->bed_type;
                        $foto = $k->roomType->photoUrls()[0] ?? null;
                        $sudahMasuk = $k->room && in_array($k->status, ['checked_in', 'checked_out'], true);
                    @endphp
                    <li class="grid grid-cols-[56px_minmax(0,1fr)_auto] items-center gap-x-4 gap-y-1 px-5 py-3.5 sm:px-6" data-kamar-reservasi>
                        @if ($foto)
                            <img src="{{ $foto }}" alt="" loading="lazy" class="h-[44px] w-[56px] rounded object-cover">
                        @else
                            <span class="flex h-[44px] w-[56px] items-center justify-center rounded bg-cream-200 text-clay-600" aria-hidden="true"><x-tamu.ikon nama="kasur" ukuran="20" /></span>
                        @endif
                        <div class="min-w-0">
                            <div class="font-semibold text-ink-900">{{ $k->roomType->name }}{{ $kasur ? ' · '.\App\Models\Room::labelKasur($kasur) : '' }}</div>
                            <div class="text-[13px] text-ink-500">
                                {{ collect([$pembagian[$i] ?? null, $sudahMasuk ? 'Kamar '.$k->room->room_number : ($pembatalan ? null : 'Nomor kamar diberikan saat check-in')])->filter()->join(' · ') }}
                            </div>
                            <div class="text-xs tabular-nums text-ink-500">
                                {{ $rp($k->price_per_night) }} × {{ $k->malam() }} malam
                                @if ($k->potongan() > 0) · potongan {{ $rp($k->potongan()) }} @endif
                            </div>
                            @if ($t = $kamarBatal ? $kamarBatal['tambahan'][$k->id]['teks'] : \App\Services\Reservasi\TambahanKamar::teks($k))
                                <div class="mt-0.5 text-xs font-medium text-clay-600" data-tambahan-kamar-tamu>+ {{ $t }}</div>
                            @endif
                        </div>
                        <div class="flex flex-col items-end gap-1.5">
                            <span @class(['rounded-full px-2.5 py-0.5 text-[11px] font-semibold',
                                'bg-[rgba(92,158,103,.14)] text-status-available' => in_array($k->status, ['booked', 'checked_in'], true) && in_array($r->status, ['confirmed', 'checked_in'], true),
                                'bg-cream-200 text-ink-500' => ! (in_array($k->status, ['booked', 'checked_in'], true) && in_array($r->status, ['confirmed', 'checked_in'], true))])>
                                {{ match (true) { (bool) $pembatalan => 'Dibatalkan', $r->status === 'pending_payment' => 'Menunggu uang muka', default => \App\Models\ReservationRoom::STATUS[$k->status] ?? $k->status } }}
                            </span>
                            <span class="font-semibold tabular-nums">{{ $rp($k->biaya()) }}</span>
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($kamarBatal && ! $instansi)
                {{-- Rincian uang sudah di kartu Pengembalian; di sini hanya total semula (biaya kamar + tambahan) --}}
                <div class="flex items-baseline justify-between border-t border-cream-300 bg-cream-100 px-5 py-3.5 text-sm sm:px-6" data-total-semula>
                    <span class="text-ink-500">Total semula</span>
                    <span class="font-semibold tabular-nums text-ink-500 line-through decoration-1">{{ $rp($kamarBatal['total']) }}</span>
                </div>
            @elseif ($nota && ! $instansi)
                <dl class="m-0 flex flex-col gap-2 border-t border-cream-300 bg-cream-100 px-5 py-4 text-sm sm:px-6">
                    <div class="flex items-baseline justify-between"><dt class="font-semibold">Total</dt><dd class="m-0 font-display text-lg font-extrabold tabular-nums">{{ $rp($nota->total_amount) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">Sudah dibayar</dt>
                        <dd class="m-0 tabular-nums">{{ $rp($nota->paid_amount) }}@if ($r->dp_amount_required && $dpDibayar <= 0) · <span class="font-semibold text-[#8A5E10]">uang muka {{ $rp($r->dp_amount_required) }} belum dibayar</span>@endif</dd></div>
                    @if (in_array($r->status, ['pending_payment', 'confirmed', 'checked_in'], true))
                        {{-- Reservasi Langsung (walk-in perorangan): biaya kamar dilunasi saat check-in --}}
                        <div class="flex justify-between"><dt class="text-ink-500">{{ $r->wajibLunasSebelumCheckIn() && $r->status === 'confirmed' ? 'Sisa saat check-in' : 'Sisa saat check-out' }}</dt><dd class="m-0 font-semibold tabular-nums">{{ $rp(max(0, (float) $nota->total_amount - (float) $nota->paid_amount)) }}</dd></div>
                    @endif
                </dl>
            @endif
        @endif

        @if ($r->status === 'confirmed' && $r->menampilkanBatasNoShow())
            <div class="border-t border-cream-300 px-5 py-4 text-sm sm:px-6" data-batas-noshow>
                <div class="text-xs text-ink-500">Batas kedatangan</div>
                <div class="mt-0.5 font-semibold">{{ $r->teksBatasNoShow() }}</div>
                <p class="mb-0 mt-1.5 text-xs leading-relaxed text-ink-500">{{ \App\Models\Reservation::KETERANGAN_NO_SHOW }}</p>
            </div>
        @endif

        @if ($urlNota || $kelolaTampil)
            <div class="flex flex-wrap items-center gap-2.5 border-t border-cream-300 px-5 py-4 sm:px-6">
                @if ($urlNota)
                    <a href="{{ $urlNota }}" target="_blank" rel="noopener" class="inline-flex h-10 pointer-coarse:h-11 items-center gap-2 rounded bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900 hover:text-cream-50 hover:no-underline">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v12m0 0-4-4m4 4 4-4M5 21h14"/></svg>
                        Unduh nota (PDF)
                    </a>
                @endif
                @if ($kelolaTampil)
                    {{-- Ubah tanggal dan pembatalan ada di kartu Kelola reservasi di bawah --}}
                    {{-- Gulir halus ke kartu Kelola (langsung lompat bila pengguna memilih kurangi gerakan) --}}
                    <a href="#kelola-reservasi" class="wt-sentuh text-[13px] font-semibold text-clay-600 underline underline-offset-2 hover:text-clay-500" data-tautan-kelola
                       @click.prevent="document.getElementById('kelola-reservasi')?.scrollIntoView({ behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' })">Kelola reservasi</a>
                @endif
            </div>
        @endif
    </div>

    {{-- Sisa tagihan (informasi saja): dilunasi saat check-out di resepsionis (App\Services\Reservasi\SisaTagihanTamu) --}}
    @if ($pl = $sisaTagihan ?? null)
        @php
            $rincianLunas = array_filter([
                ['Kamar', $pl['kamar']],
                $pl['layanan'] > 0 ? ['Layanan ditagihkan ke kamar', $pl['layanan']] : null,
                $pl['lain'] > 0 ? ['Biaya lain', $pl['lain']] : null,
                ['Sudah dibayar', -$pl['dibayar']],
            ]);
        @endphp
        <section class="mt-8" aria-labelledby="judul-sisa-tagihan" data-sisa-tagihan>
            @if ($pl['lunas'])
                <div class="flex items-start gap-3 rounded-lg border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)] px-5 py-4" role="status" data-tagihan-lunas>
                    <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-status-available text-cream-50" aria-hidden="true">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h2 id="judul-sisa-tagihan" class="m-0 font-display text-base font-bold text-status-available">Tagihan lunas</h2>
                        <p class="mb-0 mt-0.5 text-sm text-ink-900">Total {{ $rp($pl['dibayar']) }} sudah kami terima. Pesanan atau biaya baru setelah ini ditagihkan terpisah.</p>
                    </div>
                </div>
            @else
                <div class="rounded-lg border border-cream-300 bg-cream-50 p-5 shadow-wt-xs sm:p-6">
                    <h2 id="judul-sisa-tagihan" class="m-0 font-display text-[15px] font-extrabold uppercase tracking-[.06em]">Sisa tagihan</h2>
                    <dl class="m-0 mt-3 flex flex-col gap-1.5 text-sm">
                        @foreach ($rincianLunas as [$label, $nilai])
                            <div class="flex justify-between gap-3"><dt class="text-ink-500">{{ $label }}</dt><dd class="m-0 tabular-nums">{{ $nilai < 0 ? '−'.$rp(abs($nilai)) : $rp($nilai) }}</dd></div>
                        @endforeach
                    </dl>
                    <div class="mt-3 border-t border-cream-300 pt-3">
                        <div class="text-xs text-ink-500">Sisa</div>
                        <div class="font-display text-[20px] sm:text-[28px] font-extrabold leading-tight tabular-nums" data-jumlah-sisa>{{ $rp($pl['sisa']) }}</div>
                    </div>
                    <p class="mb-0 mt-3 text-xs text-ink-500" data-keterangan-sisa>{{ $pl['keterangan'] }}</p>
                </div>
            @endif
        </section>
    @endif

    @if ($folio)
        {{-- Tagihan berjalan selama menginap, supaya biaya tambahan tidak baru diketahui saat check-out --}}
        <section class="mt-8" aria-labelledby="judul-tagihan">
            <h2 id="judul-tagihan" class="m-0 font-display text-[15px] font-extrabold uppercase tracking-[.06em]">Tagihan sementara</h2>
            <p class="mb-3 mt-1 text-xs text-ink-500">Kamar, pesanan yang ditagihkan ke kamar, dan pembayaran yang sudah kami terima.{{ $folio['nota']->contains(fn ($n) => $n['termin'] === 'immediate') ? ' Dibayar di resepsionis saat check-out.' : '' }}</p>
            <x-tagihan-sementara :folio="$folio" class="bg-cream-50" />
            @if ($folio['kredit'])
                <p class="mb-0 mt-2 text-xs text-ink-500">{{ $folio['kredit'] }}</p>
            @endif
        </section>
    @endif

    @if (($periode ?? collect())->isNotEmpty())
        {{-- Menginap panjang instansi: nota periode yang sudah terbit dan ditagihkan ke instansi --}}
        <section class="mt-8" aria-labelledby="judul-nota-periode">
            <h2 id="judul-nota-periode" class="m-0 font-display text-[15px] font-extrabold uppercase tracking-[.06em]">Nota periode</h2>
            <p class="mb-3 mt-1 text-xs text-ink-500">Malam menginap yang sudah ditagihkan ke instansi selama menginap.</p>
            <x-daftar-nota-periode :periode="$periode" judul="Sudah ditagihkan" class="bg-cream-50" />
        </section>
    @endif

    <dl class="mt-6 grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
        <div><dt class="text-xs text-ink-500">{{ $instansi ? 'Narahubung' : 'Nama pemesan' }}</dt><dd class="m-0 font-semibold">{{ $r->customer?->full_name }}</dd></div>
        <div><dt class="text-xs text-ink-500">Nomor WhatsApp</dt><dd class="m-0 font-semibold tabular-nums">{{ $hpSamar }}</dd></div>
        @if ($adaCatatan && ! ($instansi && $r->status === 'waiting_approval'))
            <div class="sm:col-span-2"><dt class="text-xs text-ink-500">Permintaan khusus</dt><dd class="m-0" data-permintaan-khusus>@include('tamu.partials.catatan-tamu', ['catatan' => $catatan])</dd></div>
        @endif
        @php $bayarDp = $nota?->payments->where('status', 'success')->where('payment_purpose', 'down_payment')->sortBy('paid_at')->first(); @endphp
        @if ($bayarDp && ! $pembatalan)
            <div><dt class="text-xs text-ink-500">Uang muka dibayar</dt><dd class="m-0 font-semibold">{{ $bayarDp->labelMetode() }} · {{ $bayarDp->paid_at?->translatedFormat('j M, H.i') }} WITA</dd></div>
        @endif
    </dl>

    {{-- Reservasi instansi terkonfirmasi (belum check-in): ringkasan aturan dari KetentuanReservasi, kekurangan atau saldo
         ditahan setelah perubahan oleh pengelola, dan tautan ketentuan lengkap --}}
    @if ($instansi && ! $dibagikan && $r->status === 'confirmed' && ReservasiService::aturanInstansiBaru($r))
        @php $batalGratisPic = \App\Support\KetentuanReservasi::batalGratisPic($r); @endphp
        <section class="mt-8 rounded-xl border border-cream-300 bg-cream-50 p-6 text-sm leading-relaxed" aria-labelledby="judul-aturan-instansi" data-aturan-instansi>
            <h2 id="judul-aturan-instansi" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em]">Aturan reservasi instansi</h2>
            <ul class="m-0 mt-3 flex list-disc flex-col gap-1.5 pl-5 marker:text-cream-500">
                @if ($kurangDp > 0)
                    <li class="font-semibold text-status-dirty" data-kekurangan-pic>{{ \App\Support\KetentuanReservasi::kekuranganPic($kurangDp) }}</li>
                @endif
                @if ($saldoDp > 0)
                    <li class="font-semibold text-status-available" data-saldo-pic>{{ \App\Support\KetentuanReservasi::saldoPic($saldoDp) }}</li>
                @endif
                @if ($batalGratisPic)
                    <li data-batal-gratis-pic>{{ $batalGratisPic }}</li>
                @endif
                <li data-perubahan-pengelola>{{ \App\Support\KetentuanReservasi::perubahanOlehPengelola() }}</li>
            </ul>
            <a href="{{ route('ketentuan') }}#instansi" class="wt-sentuh mt-3 inline-block text-[13px] font-semibold text-clay-600 hover:text-clay-500" data-tautan-ketentuan>Baca ketentuan lengkap</a>
        </section>
    @endif

    {{-- Kelola reservasi: satu kartu, baris ditumpuk (Ubah tanggal, Batalkan). Hanya selama
         reservasi masih bisa dikelola (menunggu pembayaran/persetujuan atau terkonfirmasi, belum check-in). Mode lihat saja:
         aksi diganti petunjuk tautan kelola. --}}
    @if ($kelolaTampil)
        @php
            $layanan = app(ReservasiService::class);
            $alasanUbah = $bolehUbah || $lihatUbah ? $layanan->alasanTidakBisaUbah($r) : null;
            $jenisPesanan = $instansi ? 'pengajuan' : 'reservasi';
            $batasBatal = ReservasiService::batasPembatalan($r);
            $persenKembali = ReservasiService::persenPengembalianUntuk($r);
            // Teks pengembalian uang muka bila dibatalkan sekarang (sama di baris dan di modal pembatalan)
            [$teksBatal, $warnaBatal] = match (true) {
                // Instansi aturan baru: "Batal gratis sampai Sel, 13 Des 2026 14.00 WITA. ..." atau uang muka hangus
                $dpDibayar > 0 && ReservasiService::aturanInstansiBaru($r) => [ReservasiService::teksBatalInstansi($r), $pengembalian > 0 ? 'text-status-available' : 'text-status-dirty'],
                $r->status === 'confirmed' && $dpDibayar > 0 && $pengembalian > 0 => [
                    ($persenKembali >= 100 ? 'Gratis sampai ' : 'Batal sampai ').ReservasiService::teksWaktu($batasBatal).'. Uang muka '.$rp($dpDibayar).' dikembalikan '.$persenKembali.'%.',
                    'text-status-available'],
                $r->status === 'confirmed' && $dpDibayar > 0 => ['Batas pengembalian sudah lewat. Uang muka '.$rp($dpDibayar).' tidak dikembalikan bila dibatalkan.', 'text-status-dirty'],
                $r->status === 'confirmed' => ['Belum ada uang muka yang dibayar, jadi tidak ada biaya pembatalan.', 'text-ink-500'],
                default => ['Belum ada pembayaran, jadi tidak ada biaya pembatalan.', 'text-ink-500'],
            };
            $baris = 'flex flex-col gap-3 border-t border-cream-300 py-4 first:border-t-0 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:gap-5';
            $lingkaran = 'flex h-9 w-9 flex-none items-center justify-center rounded-full';
            $tombol = 'inline-flex h-10 pointer-coarse:h-11 w-full items-center justify-center whitespace-nowrap rounded-lg border bg-cream-50 px-4 text-[13px] font-semibold hover:no-underline sm:w-auto';
            $tombolBiasa = $tombol.' border-cream-400 text-brown-800 hover:bg-cream-200 hover:text-brown-800';
            $perluTautan = '<a href="#mode-lihat" class="text-[13px] text-ink-500 pointer-coarse:py-3.5 underline decoration-cream-400 underline-offset-2 hover:text-clay-600" data-perlu-tautan>Perlu tautan kelola</a>';
        @endphp
        @if ($ubahSendiri)
            @once
                @push('scripts')
                    @include('partials.tamu-rentang-skrip')
                @endpush
            @endonce
        @endif
        <section id="kelola-reservasi" class="mt-8 scroll-mt-24 rounded-xl border border-cream-300 bg-cream-50 p-6" aria-labelledby="judul-kelola" data-kelola-reservasi>
            <h2 id="judul-kelola" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em]">Kelola {{ $jenisPesanan }}</h2>
            @if ($perluHp && ! $lihatUbah && ! $lihatBatal)
                <div class="mt-4">
                    @include('tamu.partials.konfirmasi-hp', ['untuk' => 'mengubah atau membatalkan '.$jenisPesanan])
                </div>
            @endif
            <ul class="m-0 mt-4 list-none p-0">
                @if ($bolehUbah || $lihatUbah)
                    <li id="ubah-tanggal" class="{{ $baris }}" data-baris-kelola="ubah">
                        <div class="flex min-w-0 flex-1 items-start gap-3.5">
                            <span class="{{ $lingkaran }} bg-cream-200 text-clay-600" aria-hidden="true"><x-tamu.ikon nama="kalender" ukuran="18" /></span>
                            <div class="min-w-0 pt-0.5">
                                <h3 class="m-0 flex flex-wrap items-center gap-2 text-[15px] font-bold text-ink-900">
                                    Ubah tanggal
                                    @if ($alasanUbah)
                                        <span class="rounded bg-cream-200 px-1.5 py-0.5 text-[11px] font-semibold text-ink-500" data-tidak-tersedia>Tidak tersedia</span>
                                    @endif
                                </h3>
                                @if ($alasanUbah)
                                    <p class="mb-0 mt-0.5 text-sm leading-relaxed text-ink-500" data-ubah-resepsionis>{{ $alasanUbah }}</p>
                                @else
                                    <p class="mb-0 mt-0.5 text-sm leading-relaxed text-ink-900">Bisa diubah satu kali, paling lambat {{ ReservasiService::teksWaktu(ReservasiService::batasUbahTanggal($r)) }}.</p>
                                    <div x-data="{ aturan: false }" class="mt-1">
                                        <button type="button" @click="aturan = ! aturan" :aria-expanded="aturan.toString()" aria-expanded="false" aria-controls="aturan-ubah"
                                                class="inline-flex items-center gap-1 border-0 bg-transparent p-0 text-[13px] font-medium text-clay-600 hover:text-clay-500">
                                            Lihat aturan
                                            <svg class="transition-transform duration-150" :class="aturan && 'rotate-180'" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                                        </button>
                                        <ul id="aturan-ubah" x-show="aturan" x-cloak class="m-0 mt-1.5 list-disc pl-5 text-[13px] leading-relaxed text-ink-500 marker:text-cream-500" data-aturan-ubah>
                                            <li>Bisa diubah satu kali</li>
                                            <li>Paling lambat {{ ReservasiService::teksWaktu(ReservasiService::batasUbahTanggal($r)) }}</li>
                                            <li>Tanggal masuk baru paling lambat {{ ReservasiService::batasTanggalBaru($r)->translatedFormat('j M Y') }}</li>
                                            <li>Jumlah malam boleh ditambah, tidak bisa dikurangi</li>
                                        </ul>
                                    </div>
                                @endif
                            </div>
                        </div>
                        @unless ($alasanUbah)
                            <div class="flex-none">
                                @if ($lihatUbah)
                                    {!! $perluTautan !!}
                                @elseif ($perluHp)
                                    <a href="#konfirmasi-hp" class="{{ $tombolBiasa }}" data-perlu-hp="ubah">Ubah tanggal</a>
                                @else
                                    <livewire:tamu.ubah-reservasi :reservasi="$r" />
                                @endif
                            </div>
                        @endunless
                    </li>
                @endif
                @if ($bolehBatal || $lihatBatal)
                    <li id="batal-reservasi" class="{{ $baris }}" data-baris-kelola="batal">
                        <div class="flex min-w-0 flex-1 items-start gap-3.5">
                            <span class="{{ $lingkaran }} bg-[rgba(212,81,74,.1)] text-status-dirty" aria-hidden="true"><x-tamu.ikon nama="batal" ukuran="18" /></span>
                            <div class="min-w-0 pt-0.5">
                                <h3 class="m-0 text-[15px] font-bold text-ink-900">Batalkan {{ $jenisPesanan }}</h3>
                                <p class="mb-0 mt-0.5 text-sm leading-relaxed {{ $warnaBatal }}" data-batas-batal>{{ $teksBatal }}</p>
                            </div>
                        </div>
                        <div class="flex-none">
                            @if ($lihatBatal)
                                {!! $perluTautan !!}
                            @elseif ($perluHp)
                                <a href="#konfirmasi-hp" class="{{ $tombol }} border-[rgba(212,81,74,.55)] text-status-dirty hover:bg-[rgba(212,81,74,.06)] hover:text-status-dirty" data-perlu-hp="batal">Batalkan</a>
                            @else
                                <button type="button" @click="$dispatch('buka-modal', { id: 'batal-modal', asal: $el })" aria-haspopup="dialog"
                                        class="{{ $tombol }} border-[rgba(212,81,74,.55)] text-status-dirty hover:bg-[rgba(212,81,74,.06)]" data-tombol-batal>Batalkan</button>
                            @endif
                        </div>
                    </li>
                @endif
            </ul>
        </section>

        {{-- Modal pembatalan: ringkasan pengembalian uang muka dan alasan (wajib). Terbuka lagi bila alasan ditolak server. --}}
        @if ($bolehBatal && ! $perluHp)
            <x-modal-tamu id="batal-modal" class="wt-teks-ringkas" :judul="'Batalkan '.$jenisPesanan" :terbuka="$errors->has('alasan')" data-modal-batal>
                <p class="m-0 rounded-lg bg-cream-100 px-4 py-3 text-sm leading-relaxed {{ $warnaBatal }}" data-ringkasan-batal>
                    {{ $teksBatal }}
                    @if ($pengembalian > 0 && $pengembalian < $dpDibayar)
                        Dana yang dikembalikan {{ $rp($pengembalian) }}.
                    @endif
                </p>
                <form id="form-batal" method="POST" action="{{ route('reservasi.batal', ['kode' => $r->reservation_code]) }}" class="mt-4">
                    @csrf
                    <input type="hidden" name="t" value="{{ $token }}">
                    <label class="block"><span class="wt-field-label mb-1.5 block">Alasan pembatalan <x-tanda-wajib /></span>
                        <input type="text" name="alasan" aria-required="true" maxlength="200" value="{{ old('alasan') }}" class="wt-input h-11" placeholder="Tuliskan alasan pembatalan secara singkat"
                               @error('alasan') aria-invalid="true" aria-describedby="galat-alasan" @enderror></label>
                    @error('alasan')<p id="galat-alasan" class="mb-0 mt-1.5 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                    <p class="mb-0 mt-1.5 text-xs text-ink-500">Alasan pembatalan wajib diisi.</p>
                </form>
                <x-slot:kaki>
                    <div class="flex gap-2.5">
                        <button type="button" @click="tutup()" class="h-11 rounded-lg border border-cream-400 bg-transparent px-5 text-[13px] font-semibold text-brown-800 hover:bg-cream-200">Tidak</button>
                        <button type="submit" form="form-batal" class="h-11 flex-1 rounded-lg border-0 bg-status-dirty font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:opacity-90">Ya, batalkan</button>
                    </div>
                </x-slot:kaki>
            </x-modal-tamu>
        @endif
    @elseif ($r->status === 'confirmed' && $masuk)
        {{-- Cek pesanan (lihat saja): batasnya tetap ditulis lengkap; mengubah atau membatalkan lewat tautan dari WhatsApp/email --}}
        <p class="mt-8 text-sm text-ink-500" data-teks-batas>
            {{ $instansi ? (ReservasiService::aturanInstansiBaru($r) ? ReservasiService::teksBatalInstansi($r) : '') : ReservasiService::teksBatas($masuk) }}
            Untuk mengubah atau membatalkan, buka tautan dari WhatsApp/email atau hubungi resepsionis {{ $wisma['telepon'] ?? config('wisma.telepon') }}.
        </p>
    @endif

    @unless ($dibagikan)
        <x-ajakan-akun :hp="$r->customer?->phone" class="mt-8" />
    @endunless

    <p class="mt-8 text-center text-xs text-ink-500">
        @if ($dibagikan)
            Halaman ini dibagikan oleh pemesan dan hanya untuk melihat. Ada kendala? Hubungi {{ $wisma['telepon'] ?? 'resepsionis' }}.
        @elseif ($hanyaLihat)
            Halaman ini dibuka dari Cek pesanan dan berlaku sementara. Ada kendala? Hubungi {{ $wisma['telepon'] ?? 'resepsionis' }}.
        @elseif ($pembatalan)
            {{-- Reservasi sudah berakhir: token tidak disebut lagi --}}
            Simpan tautan halaman ini sebagai catatan {{ $r->status === 'rejected' ? 'pengajuan' : 'pembatalan' }} {{ $r->reservation_code }}.
        @else
            <a href="{{ route('ketentuan') }}" class="font-semibold text-clay-600 hover:text-clay-500" data-tautan-ketentuan-kaki>Ketentuan reservasi</a> ·
            Simpan tautan halaman ini{{ $bukti ? '. Kode bukti hanya dipakai di resepsionis saat check-in' : ($tokenTampil ? ', atau buka Cek pesanan dengan kode '.$r->reservation_code.' dan token '.$r->token() : '') }}. Ada kendala? Hubungi {{ $wisma['telepon'] ?? 'resepsionis' }}.
        @endif
    </p>
</div>
</x-layouts.guest>
