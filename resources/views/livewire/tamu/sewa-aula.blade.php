@php
    $galat = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    $tanyaWa = 'https://wa.me/'.($wisma['whatsapp'] ?? '').'?text='.rawurlencode('Halo Wisma Trans, saya ingin bertanya tentang sewa aula.');
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
@endphp

{{-- Halaman formulir pengajuan; informasi, foto, dan fasilitas aula ada di halaman /aula (tamu.aula) --}}
<div class="animate-wt-masuk">
    <x-tamu.kepala-halaman judul="Ajukan Sewa Aula" gambar="ds/img/aula.jpg"
                           :teks="$dipilih?->description">
        <a href="{{ route('aula') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-sm border border-[rgba(242,235,220,.38)] px-6 font-display text-xs font-semibold uppercase tracking-[.16em] text-cream-50 hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50 hover:no-underline">
            <x-tamu.ikon nama="kiri" ukuran="16" />Info aula
        </a>
        <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="inline-flex h-11 items-center justify-center gap-2.5 rounded-sm border border-[rgba(242,235,220,.38)] px-6 font-display text-xs font-semibold uppercase tracking-[.16em] text-cream-50 hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50 hover:no-underline">
            <img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="16" height="16" class="brightness-0 invert">Tanya lewat WhatsApp
        </a>
    </x-tamu.kepala-halaman>

    <div class="wt-container max-w-[880px] py-10 sm:py-14">
        {{-- Ringkasan aula yang diajukan --}}
        <div class="mb-6 flex flex-wrap items-center justify-between gap-x-4 gap-y-1.5 rounded-lg border border-cream-300 bg-cream-50 px-5 py-3.5 text-sm" data-ringkasan-aula>
            <span><strong class="font-semibold">{{ $dipilih?->name ?? 'Aula' }}</strong>
                <span class="text-ink-500">· {{ \App\Models\Hall::KAPASITAS_PROMOSI }} orang · mulai {{ $rp($tarif['min']) }} / hari</span></span>
            <a href="{{ route('aula') }}" class="wt-sentuh text-[13px] font-semibold text-olive-600">Lihat foto dan fasilitas</a>
        </div>

        <div>
            {{-- Formulir pengajuan --}}
            <section id="ajukan-aula" class="wt-card scroll-mt-24 overflow-hidden">
                <div class="border-b border-cream-300 bg-cream-100 px-5 py-4 sm:px-6">
                    <h2 class="m-0 font-display text-[15px] font-extrabold uppercase tracking-[.06em]">Ajukan sewa aula</h2>
                    <p class="mb-0 mt-0.5 text-xs text-ink-500">Isi data acara Anda. Tanggal langsung kami tahan setelah pengajuan terkirim.</p>
                </div>

                @if ($terkirim)
                    <div class="flex flex-col items-start gap-3 p-6" role="status">
                        <div class="flex h-11 w-11 items-center justify-center rounded-full bg-[rgba(92,158,103,.16)] text-status-available">
                            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                        </div>
                        <div class="font-display text-lg font-extrabold">Pengajuan {{ $terkirim }} terkirim</div>
                        <p class="m-0 text-sm text-ink-500">Konfirmasi sudah kami kirim ke WhatsApp {{ $hp }}. Manager kami akan menghubungi Anda paling lambat 3×24 jam untuk menyepakati harga.@auth Statusnya juga tampil di <a href="{{ route('pesanan') }}" class="font-semibold">Pesanan saya</a>.@endauth</p>
                        <x-ajakan-akun :hp="$hp" class="w-full" />
                        <button type="button" wire:click="ajukanLagi" class="wt-btn-outline mt-1 h-10 px-5 text-xs !normal-case">Ajukan jadwal lain</button>
                    </div>
                @else
                    {{-- Wajib masuk akun: jendela masuk dibuka sekali saat dimuat; Kirim pengajuan menyimpan draf lalu membukanya lagi --}}
                    @if ($bukaMasuk)
                        <div wire:ignore x-data x-init="setTimeout(() => $dispatch('buka-akun', @js($bukaMasuk)), 0)" data-buka-masuk-otomatis></div>
                    @endif
                    @if ($dipulihkan)
                        <p class="m-0 mx-5 mt-5 rounded-lg border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)] px-4 py-3 text-sm sm:mx-6" role="status" data-draf-dipulihkan>Isian Anda sudah dipulihkan. Periksa lagi, lalu kirim pengajuan.</p>
                    @endif
                    <form wire:submit="kirim" class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6" novalidate>
                        @if ($daftarAula->count() > 1)
                            <label class="block sm:col-span-2"><span class="wt-field-label mb-1.5 block">Aula <x-tanda-wajib /></span>
                                <select wire:model.live="aula" aria-required="true" class="wt-input h-11">
                                    @foreach ($daftarAula as $a)<option value="{{ $a->id }}">{{ $a->name }} · {{ $a->capacity }} orang</option>@endforeach
                                </select></label>
                        @endif
                        @include('partials.aula.isian-jadwal', [
                            'm' => ['tanggal' => 'tanggal', 'akhir' => 'tanggalSelesai', 'mulai' => 'jamMulai', 'selesai' => 'jamSelesai'],
                            'nilai' => ['tanggal' => $tanggal, 'akhir' => $tanggalSelesai, 'mulai' => $jamMulai, 'selesai' => $jamSelesai],
                            'terpakai' => $terpakai, 'bentrok' => $teksBentrok, 'tinggi' => 'h-11', 'galatLain' => ['mulai', 'selesai'], 'tamu' => true,
                        ])
                        <label class="block"><span class="wt-field-label mb-1.5 block">Perkiraan jumlah peserta <x-tanda-wajib /></span>
                            <input type="number" wire:model="peserta" min="1" max="{{ $dipilih?->capacity }}" inputmode="numeric" placeholder="Jumlah orang" aria-required="true" class="wt-input h-11 {{ $galat('peserta') }}">
                            @error('peserta')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror</label>
                        <label class="block"><span class="wt-field-label mb-1.5 block">Nama atau jenis acara <x-tanda-wajib /></span>
                            <input type="text" wire:model="keperluan" maxlength="150" placeholder="Nama kegiatan di aula" aria-required="true" class="wt-input h-11 {{ $galat('keperluan') }}">
                            @error('keperluan')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror</label>
                        <label class="block"><span class="wt-field-label mb-1.5 block">Nama kontak <x-tanda-wajib /></span>
                            <input type="text" wire:model="nama" autocomplete="name" placeholder="Nama yang akan kami hubungi" aria-required="true" class="wt-input h-11 {{ $galat('nama') }}">
                            @error('nama')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror</label>
                        <label class="block"><span class="wt-field-label mb-1.5 block">Nomor WhatsApp <x-tanda-wajib /></span>
                            <input type="tel" wire:model="hp" autocomplete="tel" placeholder="08xxxxxxxxxx" aria-required="true" class="wt-input h-11 {{ $galat('hp') }}">
                            @error('hp')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror</label>
                        <label class="block"><span class="wt-field-label mb-1.5 block">Email <x-tanda-wajib /></span>
                            <input type="email" wire:model="email" autocomplete="email" placeholder="Untuk salinan konfirmasi" aria-required="true" class="wt-input h-11 {{ $galat('email') }}">
                            @error('email')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
                            <span class="mt-1.5 block text-xs leading-snug text-ink-500" data-bantuan-email>Bukti pemesanan dan tagihan kami kirim ke email ini.</span></label>
                        <label class="block"><span class="wt-field-label mb-1.5 block">Instansi/perusahaan (opsional)</span>
                            <input type="text" wire:model="instansi" maxlength="150" placeholder="Isi bila acara atas nama instansi" class="wt-input h-11"></label>
                        <label class="block sm:col-span-2"><span class="wt-field-label mb-1.5 block">Catatan tambahan (opsional)</span>
                            <textarea id="aula-catatan" wire:model="catatan" rows="2" maxlength="200" placeholder="Kebutuhan tambahan untuk acara Anda" class="wt-input {{ $galat('catatan') }}"></textarea>
                            @error('catatan')<span class="mt-1.5 flex text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
                            <x-hitung-karakter untuk="aula-catatan" maks="200" class="mt-1" /></label>
                        <x-jebakan wire />
                        <x-galat-isian nama="aksi" class="!mt-0 sm:col-span-2" />
                        <div class="flex items-start gap-2.5 rounded-lg border border-[rgba(108,149,196,.35)] bg-[rgba(108,149,196,.10)] px-4 py-3 text-sm leading-relaxed text-ink-900 sm:col-span-2" data-info-bayar-aula>
                            <x-tamu.ikon nama="info" ukuran="18" class="mt-0.5 flex-none text-[#3F6D9E]" />
                            <span>Belum ada pembayaran sekarang. Manager kami akan menghubungi Anda lewat WhatsApp paling lambat 3×24 jam untuk menyepakati harga. Setelah disetujui, Anda cukup membayar uang muka {{ \App\Services\Layanan\AulaService::PERSEN_UANG_MUKA }}%.</span>
                        </div>
                        <button type="submit" wire:loading.attr="disabled" class="h-12 rounded border-0 bg-clay-500 font-display text-[13px] font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:opacity-60 sm:col-span-2">
                            <span wire:loading.remove wire:target="kirim">Ajukan sewa aula</span><span wire:loading wire:target="kirim">Mengirim…</span>
                        </button>
                    </form>
                @endif
            </section>
        </div>
    </div>
</div>
