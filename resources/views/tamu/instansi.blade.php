@php
    $isian = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    // Draf isian tamu yang belum masuk (PengajuanInstansiController::draf), dipulihkan setelah masuk
    $draf = $draf ?? [];
    $lama = fn (string $k, $bawaan = null) => old($k, $draf[$k] ?? $bawaan);
    $staf = $pengguna = auth()->user();
    $staf = $staf?->loadMissing('roles')->isStaff() ?? false;
    $pengguna = auth()->user();
    $pelanggan = $pengguna?->customer;
    $wa = 'https://wa.me/'.($wisma['whatsapp'] ?? '');
    $tanyaWa = $wa.'?text='.rawurlencode('Halo Wisma Trans, saya ingin bertanya tentang reservasi instansi.');
    $galat = fn ($f) => $errors->has($f) ? '<span class="mt-1.5 flex text-xs font-medium leading-snug text-status-dirty" role="alert" data-error>'.e($errors->first($f)).'</span>' : '';
    $jumlahAwal = max(1, min(32, (int) $lama('jumlah', request('kamar')) ?: 1));
    $maksMalam = \App\Services\Reservasi\ReservasiService::MAKS_MALAM_INSTANSI;
    // "Ajukan kembali" dari pengajuan yang ditolak: instansi dan narahubung sebelumnya lewat query (hanya mengisi formulir)
    $ulang = fn (string $k, int $maks) => mb_substr(trim((string) (is_string(request($k)) ? request($k) : '')), 0, $maks) ?: null;
    $instansiAwal = $lama('instansi', $ulang('instansi', 150) ?? '');
    $ikonWa = fn (int $u) => '<span class="block flex-none bg-current" style="width:'.$u.'px; height:'.$u.'px; -webkit-mask: url('.asset('ds/icons/whatsapp.svg').') center/contain no-repeat; mask: url('.asset('ds/icons/whatsapp.svg').') center/contain no-repeat" aria-hidden="true"></span>';
@endphp
<x-layouts.guest title="Pengajuan reservasi instansi">
<div class="animate-wt-masuk">
    <div class="wt-container max-w-[1120px] pb-14 pt-8 sm:pb-20 sm:pt-10">
        <form method="POST" action="{{ route('instansi.store') }}" id="form-instansi" enctype="multipart/form-data" novalidate
              x-data="pengajuanInstansi(@js([
                  'hariIni' => today()->toDateString(),
                  'masuk' => $lama('masuk', request('masuk')),
                  'keluar' => $lama('keluar', request('keluar')),
                  'jumlah' => $jumlahAwal,
                  // Peserta bawaan = kamar × 2 dan ikut jumlah kamar selama belum diubah tamu
                  'peserta' => (int) $lama('peserta', is_numeric(request('peserta')) ? max(1, min(200, (int) request('peserta'))) : min(200, $jumlahAwal * 2)),
                  'pesertaDiubah' => $lama('peserta') !== null || is_numeric(request('peserta')),
                  // Tamu belum masuk menekan Kirim pengajuan: isian ke draf (fetch), lalu jendela masuk konteks instansi-kirim
                  'urlDraf' => route('instansi.draf'),
                  'kembali' => route('instansi'),
                  'maksMalam' => $maksMalam,
                  'instansi' => $instansiAwal,
                  'catatan' => $lama('catatan', ''),
              ]))" @resize.window.debounce.150ms="lebar = window.innerWidth"
              class="grid scroll-mt-24 items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]">
            @csrf
            <x-token-sekali jenis="pengajuan-instansi" />
            <x-jebakan />
            @if ($bukaMasuk ?? null)
                {{-- Tamu belum masuk: jendela masuk konteks instansi dibuka sekali saat halaman dimuat (sama dengan halaman pesan kamar).
                     Bila ditutup, formulir tetap bisa dilihat dan diisi; Kirim pengajuan membukanya lagi. --}}
                <div x-data x-init="setTimeout(() => $dispatch('buka-akun', @js($bukaMasuk)), 0)" data-buka-masuk-otomatis></div>
            @endif
            <div class="wt-card min-w-0">
                {{-- ① Data instansi dan penanggung jawab --}}
                <fieldset class="m-0 min-w-0 border-0 p-5 sm:p-6">
                    <legend class="float-left mb-4 w-full p-0">
                        <span class="flex items-center gap-3">
                            <span class="flex h-8 w-8 flex-none items-center justify-center rounded-full bg-brown-800 font-display text-sm font-bold text-cream-50" aria-hidden="true">1</span>
                            <span class="font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900">Data instansi dan penanggung jawab</span>
                        </span>
                    </legend>
                    <div class="clear-left grid gap-4 sm:grid-cols-2">
                        <label class="block sm:col-span-2">
                            <span class="wt-field-label mb-1.5 block">Nama instansi atau perusahaan <x-tanda-wajib /></span>
                            <input type="text" name="instansi" x-model="instansi" value="{{ $instansiAwal }}" autocomplete="organization" placeholder="Nama resmi instansi atau perusahaan" aria-required="true" class="wt-input h-11 {{ $isian('instansi') }}">
                            {!! $galat('instansi') !!}
                        </label>
                        {{-- Data kantor untuk verifikasi: Manager menelepon nomor kantor resmi (daftar instansi tidak ditampilkan ke publik) --}}
                        <label class="block sm:col-span-2">
                            <span class="wt-field-label mb-1.5 block">Alamat kantor <x-tanda-wajib /></span>
                            <input type="text" name="alamat_instansi" value="{{ $lama('alamat_instansi') }}" maxlength="255" autocomplete="street-address" placeholder="Jalan, nomor, kota" aria-required="true" class="wt-input h-11 {{ $isian('alamat_instansi') }}">
                            {!! $galat('alamat_instansi') !!}
                        </label>
                        <label class="block">
                            <span class="wt-field-label mb-1.5 block">Telepon kantor <x-tanda-wajib /></span>
                            <input type="tel" name="telepon_instansi" value="{{ $lama('telepon_instansi') }}" maxlength="20" inputmode="tel" placeholder="Nomor telepon kantor" aria-required="true" class="wt-input h-11 {{ $isian('telepon_instansi') }}">
                            {!! $galat('telepon_instansi') !!}
                        </label>
                        <label class="block">
                            <span class="wt-field-label mb-1.5 block">Email kantor <x-tanda-wajib /></span>
                            <input type="email" name="email_instansi" value="{{ $lama('email_instansi') }}" maxlength="150" autocomplete="off" placeholder="nama@instansi.go.id" aria-required="true" class="wt-input h-11 {{ $isian('email_instansi') }}">
                            {!! $galat('email_instansi') !!}
                        </label>
                        {{-- Pilih berkas bergaya situs: input asli disembunyikan (sr-only, tetap terkirim bersama formulir), nama berkas lewat Alpine --}}
                        <div class="sm:col-span-2" x-data="{ nama: '' }">
                            <span class="wt-field-label mb-1.5 block" id="label-surat">Surat permohonan atau surat tugas (opsional)</span>
                            <label @class(['flex min-h-[60px] cursor-pointer items-center gap-3 rounded-[10px] border border-dashed bg-cream-100 px-4 py-3 transition-colors hover:border-clay-500 hover:bg-cream-200 focus-within:border-clay-500 focus-within:ring-2 focus-within:ring-clay-500/25', 'border-status-dirty' => $errors->has('surat'), 'border-cream-400' => ! $errors->has('surat')])
                                   :class="nama && '!border-solid !border-clay-500 !bg-cream-50'" data-pilih-surat>
                                <input type="file" name="surat" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="sr-only" aria-labelledby="label-surat"
                                       x-ref="surat" @change="nama = $event.target.files[0]?.name || ''" data-isian-surat>
                                <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-cream-50 text-clay-600" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M12 17v-6"/><path d="m9.5 13.5 2.5-2.5 2.5 2.5"/></svg>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-[13px] font-semibold text-ink-900" x-text="nama || 'Pilih berkas surat'">Pilih berkas surat</span>
                                    <span class="block text-xs text-ink-500" x-text="nama ? 'Ketuk untuk mengganti berkas' : 'PDF, JPG, atau PNG, maksimal 5 MB'">PDF, JPG, atau PNG, maksimal 5 MB</span>
                                </span>
                                <span x-show="!nama" class="flex-none rounded-md border border-cream-300 bg-cream-50 px-3 py-1.5 text-xs font-semibold text-brown-800">Pilih berkas</span>
                                <button type="button" x-show="nama" x-cloak @click.prevent="$refs.surat.value = ''; nama = ''" class="flex-none border-0 bg-transparent p-1 text-xs font-semibold text-clay-600 hover:text-clay-500" data-hapus-surat>Hapus</button>
                            </label>
                            {!! $galat('surat') !!}
                            <span class="mt-1.5 block text-xs leading-snug text-ink-500">Opsional. Wajib bila instansi ingin membayar setelah check-out (kredit). PDF, JPG, atau PNG, maksimal 5 MB.</span>
                        </div>
                        @foreach ([
                            ['name', 'Nama penanggung jawab', 'text', 'name', 'Nama lengkap', '', $ulang('nama', 100) ?? $pelanggan?->full_name ?? $pengguna?->name],
                            ['phone', 'Nomor WhatsApp', 'tel', 'tel', '08xxxxxxxxxx', '', $ulang('hp', 20) ?? $pelanggan?->phone ?? $pengguna?->phone],
                            ['email', 'Email (opsional)', 'email', 'email', 'Untuk konfirmasi dan tagihan', 'sm:col-span-2', $ulang('email', 150) ?? $pelanggan?->email ?? $pengguna?->email],
                        ] as [$f, $label, $type, $auto, $ph, $kolom, $bawaan])
                            <label class="block {{ $kolom }}">
                                <span class="wt-field-label mb-1.5 block">{{ $label }}@if ($f !== 'email') <x-tanda-wajib />@endif</span>
                                <input type="{{ $type }}" name="{{ $f }}" value="{{ $lama($f, $bawaan) }}" autocomplete="{{ $auto }}" placeholder="{{ $ph }}" @if ($f !== 'email') aria-required="true" @endif class="wt-input h-11 {{ $isian($f) }}">
                                {!! $galat($f) !!}
                                @if ($f === 'email')<span class="mt-1.5 block text-xs leading-snug text-ink-500" data-bantuan-email>Bukti pemesanan dan nota dikirim ke email ini.</span>@endif
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                {{-- ② Rencana menginap: kalender rentang yang sama dengan beranda (batas malam instansi), tetap mengirim masuk dan keluar --}}
                <fieldset class="m-0 min-w-0 border-0 border-t border-cream-300 p-5 sm:p-6">
                    <legend class="float-left mb-4 w-full p-0">
                        <span class="flex items-center gap-3">
                            <span class="flex h-8 w-8 flex-none items-center justify-center rounded-full bg-brown-800 font-display text-sm font-bold text-cream-50" aria-hidden="true">2</span>
                            <span class="font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900">Rencana menginap</span>
                        </span>
                    </legend>
                    <div class="clear-left grid gap-4">
                        <div>
                            <span class="wt-field-label mb-1.5 block">Tanggal menginap</span>
                            <x-tamu.rentang-tanggal wajib :pilihan-cepat="[[1, '1 malam'], [2, '2 malam'], [3, '3 malam'], [7, '1 minggu'], [30, '1 bulan'], [90, '3 bulan']]" :class="Arr::toCssClasses(['rounded-md border bg-cream-50', 'border-cream-300' => ! $errors->hasAny(['masuk', 'keluar']), 'border-status-dirty' => $errors->hasAny(['masuk', 'keluar'])])" />
                            {!! $galat('masuk') ?: $galat('keluar') !!}
                            {{-- Keterangan saja (bukan penolakan): instansi Baru lebih dari batas malam perlu diverifikasi pengelola (Institution::perluVerifikasiUntuk) --}}
                            <p x-cloak x-show="malam > {{ \App\Models\Institution::batasMalamBaru() }}" class="mb-0 mt-1.5 text-xs text-ink-500" data-keterangan-verifikasi-malam>Menginap lebih dari {{ \App\Models\Institution::batasMalamBaru() }} malam memerlukan verifikasi instansi oleh pengelola sebelum disetujui.</p>
                        </div>
                        {{-- Jumlah kamar dan tamu bersampingan (juga di ponsel; tombol stepper sedikit lebih ramping) --}}
                        <div class="grid grid-cols-2 gap-3 sm:gap-6">
                        <div class="min-w-0">
                            <span class="wt-field-label mb-1.5 block" id="label-jumlah">Jumlah kamar <x-tanda-wajib /></span>
                            <div>
                                <div class="inline-flex overflow-hidden rounded-md border border-cream-400" role="group" aria-labelledby="label-jumlah" data-stepper-jumlah>
                                    <button type="button" @click="ubahJumlah(-1)" :disabled="jumlah <= 1" aria-label="Kurangi kamar"
                                            class="flex h-11 w-10 items-center justify-center border-0 bg-cream-50 text-lg sm:w-11 text-brown-800 hover:bg-cream-200 disabled:cursor-not-allowed disabled:opacity-35">−</button>
                                    <input type="number" name="jumlah" x-model.number="jumlah" @blur="ubahJumlah(0)" value="{{ $jumlahAwal }}" min="1" max="32" inputmode="numeric" aria-labelledby="label-jumlah" aria-required="true"
                                           class="h-11 w-12 border-0 border-x sm:w-14 border-cream-400 bg-brown-800 text-center font-display text-sm font-bold tabular-nums text-cream-50 [appearance:textfield] focus:outline-none [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                    <button type="button" @click="ubahJumlah(1)" :disabled="jumlah >= 32" aria-label="Tambah kamar"
                                            class="flex h-11 w-10 items-center justify-center border-0 bg-clay-500 text-lg sm:w-11 text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-35 disabled:hover:bg-clay-500">+</button>
                                </div>
                                <span class="mt-1.5 block text-xs text-ink-500">Perkiraan, bisa berubah</span>
                            </div>
                            {!! $galat('jumlah') !!}
                        </div>
                        <div class="min-w-0">
                            <span class="wt-field-label mb-1.5 block" id="label-peserta">Jumlah tamu <x-tanda-wajib /></span>
                            <div>
                                <div @class(['inline-flex overflow-hidden rounded-md border', 'border-cream-400' => ! $errors->has('peserta'), 'border-status-dirty' => $errors->has('peserta')]) role="group" aria-labelledby="label-peserta" data-stepper-peserta>
                                    <button type="button" @click="ubahPeserta(-1)" :disabled="peserta <= 1" aria-label="Kurangi tamu"
                                            class="flex h-11 w-10 items-center justify-center border-0 bg-cream-50 text-lg sm:w-11 text-brown-800 hover:bg-cream-200 disabled:cursor-not-allowed disabled:opacity-35">−</button>
                                    <input type="number" name="peserta" x-model.number="peserta" @input="pesertaDiubah = true" @blur="ubahPeserta(0)" value="{{ (int) old('peserta', min(200, $jumlahAwal * 2)) }}" min="1" max="200" inputmode="numeric" aria-labelledby="label-peserta" aria-required="true"
                                           class="h-11 w-12 border-0 border-x sm:w-14 border-cream-400 bg-brown-800 text-center font-display text-sm font-bold tabular-nums text-cream-50 [appearance:textfield] focus:outline-none [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none">
                                    <button type="button" @click="ubahPeserta(1)" :disabled="peserta >= 200" aria-label="Tambah tamu"
                                            class="flex h-11 w-10 items-center justify-center border-0 bg-clay-500 text-lg sm:w-11 text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-35 disabled:hover:bg-clay-500">+</button>
                                </div>
                                <span class="mt-1.5 block text-xs text-ink-500">Perkiraan, bisa berubah</span>
                            </div>
                            {!! $galat('peserta') !!}
                        </div>
                        </div>
                        <label class="block">
                            <span class="wt-field-label mb-1.5 block">Nama kegiatan (opsional)</span>
                            <input type="text" name="kegiatan" value="{{ $lama('kegiatan') }}" maxlength="150" class="wt-input h-11 {{ $isian('kegiatan') }}">
                            {!! $galat('kegiatan') !!}
                        </label>
                    </div>
                </fieldset>

                {{-- ③ Catatan tambahan: chip menambah atau menghapus satu baris di catatan yang sama --}}
                <fieldset class="m-0 min-w-0 border-0 border-t border-cream-300 p-5 sm:p-6">
                    <legend class="float-left mb-4 w-full p-0">
                        <span class="flex items-center gap-3">
                            <span class="flex h-8 w-8 flex-none items-center justify-center rounded-full bg-brown-800 font-display text-sm font-bold text-cream-50" aria-hidden="true">3</span>
                            <span class="font-display text-[13px] font-bold uppercase tracking-[.08em] text-ink-900">Catatan tambahan</span>
                        </span>
                    </legend>
                    <div class="clear-left mb-3 flex flex-wrap gap-2" data-chip-catatan>
                        @foreach (\App\Models\Reservation::KEBUTUHAN_INSTANSI as $chip)
                            <button type="button" @click="chip(@js($chip))" :aria-pressed="adaChip(@js($chip))"
                                    class="inline-flex h-9 items-center gap-1.5 rounded-full border px-3.5 text-[13px] transition"
                                    :class="adaChip(@js($chip)) ? 'border-brown-800 bg-brown-800 text-cream-50' : 'border-cream-300 bg-cream-50 text-brown-800 hover:bg-cream-200'">
                                <span aria-hidden="true" x-text="adaChip(@js($chip)) ? '✓' : '+'">+</span>{{ $chip }}
                            </button>
                        @endforeach
                    </div>
                    <label class="block">
                        <span class="wt-field-label mb-1.5 block">Catatan (opsional)</span>
                        <textarea name="catatan" x-model="catatan" rows="3" maxlength="500" placeholder="Tuliskan kebutuhan lain bila ada" class="wt-input {{ $isian('catatan') }}">{{ $lama('catatan') }}</textarea>
                        {!! $galat('catatan') !!}
                        <span class="mt-1 block text-right text-xs tabular-nums" :class="catatan.length > 450 ? 'text-status-dirty' : 'text-ink-500'" aria-live="polite" data-hitung-karakter="catatan"><span x-text="catatan.length">0</span>/500</span>
                    </label>
                </fieldset>

                {{-- Ponsel: ringkasan di atas tombol kirim; tombol menempel di bawah layar selama kartu formulir terlihat --}}
                <div class="px-5 sm:px-6 lg:hidden">@include('tamu.partials.ringkasan-instansi')</div>
                {{-- Pengajuan belum menahan kamar (ReservasiService::teksBelumMenahanKamar, batas proses JAM_PROSES_PENGAJUAN) --}}
                <div class="px-5 pt-3 sm:px-6 lg:pt-0">
                    <p class="m-0 mb-3 rounded-md border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3 py-2 text-[12px] leading-snug text-[#7A520C]" role="note" data-info-belum-ditahan>{{ \App\Services\Reservasi\ReservasiService::teksBelumMenahanKamar() }}</p>
                    {{-- Sebelum mengirim: poin Pengajuan, Uang muka, Batal dari App\Support\KetentuanReservasi, dan centang wajib --}}
                    <section class="mb-3 rounded-md border border-cream-300 bg-cream-100 px-3.5 py-3" aria-labelledby="judul-sebelum-kirim" data-sebelum-kirim>
                        <h3 id="judul-sebelum-kirim" class="m-0 text-[13px] font-bold text-ink-900">Sebelum mengirim</h3>
                        <dl class="m-0 mt-2 flex flex-col gap-1.5 text-[12px] leading-snug">
                            @foreach (\App\Support\KetentuanReservasi::poinInstansi(['pengajuan', 'uang-muka', 'batal']) as $p)
                                <div><dt class="inline font-semibold text-ink-900">{{ $p['judul'] }}:</dt> <dd class="m-0 inline text-ink-900">{{ $p['teks'] }}</dd></div>
                            @endforeach
                        </dl>
                        <a href="{{ route('ketentuan') }}#instansi" target="_blank" rel="noopener" class="mt-2 inline-block text-[12px] font-semibold text-clay-600 hover:text-clay-500" data-tautan-ketentuan>Baca ketentuan lengkap</a>
                        <label class="mt-2.5 flex items-start gap-2 text-[13px] font-semibold text-ink-900">
                            <input type="checkbox" name="setuju_ketentuan" value="1" @checked(old('setuju_ketentuan')) aria-required="true" class="mt-0.5 h-4 w-4 flex-none accent-clay-500" data-setuju-ketentuan>
                            <span>Saya sudah membaca ketentuan reservasi instansi <x-tanda-wajib /></span>
                        </label>
                        {!! $galat('setuju_ketentuan') !!}
                    </section>
                </div>
                <div class="sticky bottom-0 z-10 rounded-b-[6px] border-t border-cream-300 bg-cream-50/95 px-5 pb-4 pt-3 backdrop-blur-sm max-lg:mt-5 sm:px-6 lg:static lg:border-0 lg:bg-transparent lg:pb-6 lg:pt-0 lg:backdrop-blur-none">
                    {!! $galat('aksi') !!}
                    @if ($dipulihkan ?? false)
                        {{-- Kembali dari masuk dengan draf: isian sudah terisi lagi, berkas surat tidak ikut tersimpan --}}
                        <div class="mb-3 flex items-start gap-2.5 rounded-[10px] border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.08)] px-4 py-3 text-[13px] leading-snug text-ink-900" role="status" data-isian-dipulihkan>
                            <x-tamu.ikon nama="centang" ukuran="18" class="mt-px flex-none text-status-available" />
                            <span>Isian Anda sudah dipulihkan. Periksa lagi, lalu tekan Kirim pengajuan.@if (! empty($draf['ada_surat'])) Pilih ulang surat bila ada.@endif</span>
                        </div>
                    @endif
                    @if ($staf)
                        <p class="mb-2 mt-0 text-[13px] text-[#7A520C]" data-staf-instansi>Gunakan akun tamu untuk mengajukan. Staf mencatat lewat Reservasi instansi langsung.</p>
                    @endif
                    {{-- Satu tombol untuk semua. Belum masuk: isian disimpan ke draf lewat fetch lalu jendela masuk dibuka (kirimTamu);
                         tanpa JavaScript formulir terkirim ke instansi.store yang menyimpan draf dan mengarahkan ke halaman masuk --}}
                    <button class="wt-btn-primary h-12 w-full text-[13px] tracking-[.08em]" data-kirim-instansi data-proses="Mengirim…"
                            @guest @click.prevent="kirimTamu($el.form)" :disabled="!!menyimpan" :aria-busy="!!menyimpan" @endguest>Kirim pengajuan</button>
                    @guest
                        <p class="mb-0 mt-2 text-center text-xs text-ink-500" data-akan-diminta-masuk>Anda akan diminta masuk. Isian Anda tetap tersimpan.</p>
                    @endguest
                    <p class="mb-0 mt-2 text-center text-xs text-ink-500">Tidak ada pembayaran sekarang. Kami menghubungi Anda lewat WhatsApp dalam {{ \App\Services\Reservasi\ReservasiService::teksJamProses() }}.</p>
                </div>
            </div>

            <aside class="flex min-w-0 flex-col gap-4 lg:sticky lg:top-24">
                <div class="hidden lg:block">@include('tamu.partials.ringkasan-instansi')</div>

                <div class="rounded-lg bg-cream-200 p-5 text-sm leading-relaxed" data-alur-instansi>
                    <div class="font-display text-[13px] font-bold uppercase tracking-[.08em]">Alurnya</div>
                    <ol class="m-0 mt-4 flex list-none flex-col p-0">
                        @foreach ([
                            ['formulir', 'Kirim pengajuan ini.'],
                            ['orang', 'Manager memeriksa ketersediaan, lalu menetapkan kamar dan harga.'],
                            ['wa', 'Anda menerima kabar lewat WhatsApp; statusnya bisa dicek kapan saja.'],
                        ] as [$ikon, $t])
                            <li class="relative flex gap-3 pb-5 last:pb-0">
                                @unless ($loop->last)
                                    <span class="absolute bottom-0 left-[17px] top-9 border-l-2 border-dashed border-cream-400" aria-hidden="true"></span>
                                @endunless
                                <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-cream-50 text-clay-600">
                                    @if ($ikon === 'wa')
                                        {!! $ikonWa(17) !!}
                                    @else
                                        <x-tamu.ikon :nama="$ikon" ukuran="17" />
                                    @endif
                                </span>
                                <span class="pt-1.5">{{ $t }}</span>
                            </li>
                        @endforeach
                    </ol>
                </div>
                <p class="m-0 flex items-center gap-2 text-[13px] text-ink-500">
                    <span class="text-clay-600">{!! $ikonWa(16) !!}</span>
                    <span>Butuh cepat? Hubungi kami di <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="font-semibold">WhatsApp</a>.</span>
                </p>
            </aside>
        </form>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('alpine:init', () => {
        // Kalender dari partials/tamu-rentang-skrip; di sini jumlah kamar, ringkasan, dan chip catatan
        Alpine.data('pengajuanInstansi', (cfg) => wtGabung(wtRentangInap({
            hariIni: cfg.hariIni, masuk: cfg.masuk, keluar: cfg.keluar, maksMalam: cfg.maksMalam,
            pesanMaks: 'Maksimal ' + cfg.maksMalam + ' malam per pengajuan. Hubungi kami untuk masa menginap lebih lama.',
        }), {
            jumlah: cfg.jumlah,
            peserta: cfg.peserta,
            pesertaDiubah: cfg.pesertaDiubah,
            instansi: cfg.instansi,
            catatan: cfg.catatan,
            menyimpan: false,
            // Tamu belum masuk: simpan isian ke draf (tanpa pindah halaman), lalu buka jendela masuk konteks instansi-kirim
            async kirimTamu(form) {
                if (this.menyimpan) return;
                this.menyimpan = true;
                try {
                    const r = await fetch(cfg.urlDraf, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
                    if (!r.ok) throw new Error(r.status);
                    const data = await r.json();
                    this.$dispatch('buka-akun', { mode: 'masuk', kembali: cfg.kembali, konteks: 'instansi-kirim', ringkasan: data.ringkasan || null });
                } catch (e) {
                    // Gagal menyimpan (mis. sesi habis): kirim biasa, server menyimpan draf dan mengarahkan ke halaman masuk
                    form.submit();
                } finally {
                    this.menyimpan = false;
                }
            },
            init() {
                // Peserta bawaan = kamar × 2, ikut berubah selama tamu belum mengubahnya sendiri
                this.$watch('jumlah', (j) => {
                    if (!this.pesertaDiubah) this.peserta = Math.min(200, Math.max(1, (parseInt(j, 10) || 1) * 2));
                });
            },
            ubahJumlah(n) {
                const j = parseInt(this.jumlah, 10);
                this.jumlah = Math.min(32, Math.max(1, (Number.isNaN(j) ? 1 : j) + n));
            },
            ubahPeserta(n) {
                const p = parseInt(this.peserta, 10);
                if (n !== 0) this.pesertaDiubah = true;
                this.peserta = Math.min(200, Math.max(1, (Number.isNaN(p) ? 1 : p) + n));
            },
            baris() { return this.catatan.split('\n').map((b) => b.trim()).filter(Boolean); },
            adaChip(teks) { return this.baris().includes(teks); },
            chip(teks) {
                const baris = this.baris();
                const baru = baris.includes(teks) ? baris.filter((b) => b !== teks) : [...baris, teks];
                if (baru.join('\n').length <= 500) this.catatan = baru.join('\n');
            },
        }));
    });
</script>
@endpush
</x-layouts.guest>
