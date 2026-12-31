@php
    $galat = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
    $tanyaWa = 'https://wa.me/'.($wisma['whatsapp'] ?? '').'?text='.rawurlencode('Halo Wisma Trans, saya ingin bertanya tentang sewa aula.');
    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $namaAula = $dipilih?->name ?? 'Aula';
    $kapasitas = \App\Models\Hall::KAPASITAS_PROMOSI.' orang';
    $hargaMulai = 'mulai '.$rp($tarif['min']).'/hari';
    $tombolKepala = 'inline-flex h-11 min-w-0 items-center justify-center gap-1.5 rounded-sm border border-[rgba(242,235,220,.38)] px-2 font-display text-[11.5px] font-semibold uppercase tracking-[.05em] text-cream-50 sm:gap-2 sm:text-xs hover:bg-[rgba(242,235,220,.10)] hover:text-cream-50 hover:no-underline sm:px-6 sm:tracking-[.16em]';
    $nomorBagian = 'flex h-6 w-6 flex-none items-center justify-center rounded-full bg-cream-200 font-display text-[12px] font-extrabold tabular-nums text-clay-600';
    $judulBagian = 'm-0 flex items-center gap-2.5 font-display text-[14.5px] font-extrabold text-ink-900';
    $label = 'wt-field-label mb-1.5 flex items-baseline justify-between gap-2';
    $opsional = 'text-[11px] font-normal normal-case tracking-normal text-ink-500';
    $pesanGalat = 'mt-1.5 flex text-xs font-medium text-status-dirty';
    $ikonOrang = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.6-3.6 3.2-5.5 6.5-5.5s5.9 1.9 6.5 5.5M16 4.8a3.5 3.5 0 0 1 0 6.4M18.5 14.8c1.7.8 2.7 2.5 3 5.2"/></svg>';
    $ikonLabel = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.6 13.4 13.4 20.6a2 2 0 0 1-2.8 0L3 13V3h10l7.6 7.6a2 2 0 0 1 0 2.8Z"/><circle cx="7.5" cy="7.5" r="1.3" fill="currentColor"/></svg>';
    $chip = 'inline-flex h-6 items-center gap-1 whitespace-nowrap rounded-full bg-cream-200 px-2 text-[11.5px] font-semibold text-ink-900';
@endphp

{{-- Halaman formulir pengajuan; informasi, foto, dan fasilitas aula ada di halaman /aula (tamu.aula) --}}
<div class="wt-isian-kecil animate-wt-masuk">
    <x-tamu.kepala-halaman judul="Ajukan Sewa Aula" gambar="ds/img/aula.jpg" :teks="$dipilih?->description" kelas-isi="pb-[92px] sm:pb-[100px] lg:pb-[116px]">
        <div class="grid w-full grid-cols-2 gap-2 sm:flex sm:w-auto sm:gap-3">
            <a href="{{ route('aula') }}" class="{{ $tombolKepala }}">
                <x-tamu.ikon nama="info" ukuran="16" />Info aula
            </a>
            <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="{{ $tombolKepala }}">
                <img src="{{ asset('ds/icons/whatsapp.svg') }}" alt="" width="16" height="16" class="flex-none brightness-0 invert">
                <span class="truncate sm:hidden">Tanya lewat WA</span><span class="max-sm:hidden">Tanya lewat WhatsApp</span>
            </a>
        </div>
    </x-tamu.kepala-halaman>

    <div class="wt-container max-w-[1180px] pb-12 sm:pb-16">
        {{-- Ringkasan aula (HP dan tablet; di laptop ada kartu aula besar di kolom kanan) --}}
        <div class="relative z-10 -mt-11 mb-5 flex items-center gap-3.5 rounded-[18px] border border-cream-300 bg-cream-50 p-3 shadow-[0_10px_28px_rgba(62,42,28,.10)] lg:hidden" data-ringkasan-aula>
            <img src="{{ asset('ds/img/aula.jpg') }}" alt="" width="76" height="76" class="h-[76px] w-[76px] flex-none rounded-xl object-cover">
            <div class="min-w-0">
                <div class="truncate font-display text-[15px] font-extrabold text-ink-900">{{ $namaAula }}</div>
                <div class="mt-1.5 flex flex-wrap gap-1.5">
                    <span class="{{ $chip }}">{!! $ikonOrang !!}{{ $kapasitas }}</span>
                    <span class="{{ $chip }}">{!! $ikonLabel !!}{{ $hargaMulai }}</span>
                </div>
                <a href="{{ route('aula') }}" class="wt-sentuh mt-1.5 inline-block text-[12.5px] font-bold text-clay-600 hover:text-clay-500">Lihat foto dan fasilitas ›</a>
            </div>
        </div>

        <div class="relative z-10 grid gap-6 lg:-mt-16 lg:grid-cols-[minmax(0,1fr)_380px] lg:items-start">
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
                    <form wire:submit="kirim" class="p-5 sm:p-6" novalidate>
                        {{-- 1. Jadwal acara --}}
                        <section class="pb-6" aria-labelledby="bagian-jadwal-aula" data-bagian-aula="jadwal">
                            <h3 id="bagian-jadwal-aula" class="{{ $judulBagian }}"><span class="{{ $nomorBagian }}" aria-hidden="true">1</span>Jadwal acara</h3>
                            <div class="mt-4 grid gap-4">
                                @if ($daftarAula->count() > 1)
                                    <label class="block"><span class="{{ $label }}"><span>Aula <x-tanda-wajib /></span></span>
                                        <select wire:model.live="aula" aria-required="true" class="wt-input h-11">
                                            @foreach ($daftarAula as $a)<option value="{{ $a->id }}">{{ $a->name }} · {{ $a->capacity }} orang</option>@endforeach
                                        </select></label>
                                @endif
                                @include('partials.aula.isian-jadwal', [
                                    'm' => ['tanggal' => 'tanggal', 'akhir' => 'tanggalSelesai', 'mulai' => 'jamMulai', 'selesai' => 'jamSelesai'],
                                    'nilai' => ['tanggal' => $tanggal, 'akhir' => $tanggalSelesai, 'mulai' => $jamMulai, 'selesai' => $jamSelesai],
                                    'terpakai' => $terpakai, 'bentrok' => $teksBentrok, 'tinggi' => 'h-11', 'galatLain' => ['mulai', 'selesai'], 'tamu' => true,
                                ])
                            </div>
                        </section>

                        {{-- 2. Tentang acara --}}
                        <section class="border-t border-cream-200 py-6" aria-labelledby="bagian-acara-aula" data-bagian-aula="acara">
                            <h3 id="bagian-acara-aula" class="{{ $judulBagian }}"><span class="{{ $nomorBagian }}" aria-hidden="true">2</span>Tentang acara</h3>
                            <div class="mt-4 grid gap-4 sm:grid-cols-[200px_minmax(0,1fr)]">
                                <label class="block min-w-0"><span class="{{ $label }}"><span>Perkiraan peserta <x-tanda-wajib /></span></span>
                                    <span class="relative block">
                                        <input type="number" wire:model="peserta" min="1" max="{{ $dipilih?->capacity }}" inputmode="numeric" placeholder="Contoh 50" aria-required="true" class="wt-input h-11 pr-16 tabular-nums {{ $galat('peserta') }}">
                                        <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-[13px] text-ink-500" aria-hidden="true">orang</span>
                                    </span>
                                    @error('peserta')<span class="{{ $pesanGalat }}" role="alert" data-error>{{ $message }}</span>@enderror</label>
                                <label class="block min-w-0"><span class="{{ $label }}"><span>Nama atau jenis acara <x-tanda-wajib /></span></span>
                                    <input type="text" wire:model="keperluan" maxlength="150" placeholder="Nama kegiatan di aula" aria-required="true" class="wt-input h-11 {{ $galat('keperluan') }}">
                                    @error('keperluan')<span class="{{ $pesanGalat }}" role="alert" data-error>{{ $message }}</span>@enderror</label>
                            </div>
                        </section>

                        {{-- 3. Kontak (penanggung jawab acara belum tentu pemilik akun: diisi sendiri, tidak diambil dari akun) --}}
                        <section class="border-t border-cream-200 py-6" aria-labelledby="bagian-kontak-aula" data-bagian-aula="kontak">
                            <h3 id="bagian-kontak-aula" class="{{ $judulBagian }}"><span class="{{ $nomorBagian }}" aria-hidden="true">3</span>Kontak</h3>
                            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                <label class="block min-w-0"><span class="{{ $label }}"><span>Nama kontak <x-tanda-wajib /></span></span>
                                    <input type="text" wire:model="nama" autocomplete="name" placeholder="Nama yang akan kami hubungi" aria-required="true" class="wt-input h-11 {{ $galat('nama') }}">
                                    @error('nama')<span class="{{ $pesanGalat }}" role="alert" data-error>{{ $message }}</span>@enderror</label>
                                <label class="block min-w-0"><span class="{{ $label }}"><span>Nomor WhatsApp <x-tanda-wajib /></span></span>
                                    <input type="tel" wire:model="hp" autocomplete="tel" placeholder="08xxxxxxxxxx" aria-required="true" class="wt-input h-11 {{ $galat('hp') }}">
                                    @error('hp')<span class="{{ $pesanGalat }}" role="alert" data-error>{{ $message }}</span>@enderror</label>
                                <label class="block min-w-0"><span class="{{ $label }}"><span>Email <x-tanda-wajib /></span></span>
                                    <input type="email" wire:model="email" autocomplete="email" placeholder="Untuk salinan konfirmasi" aria-required="true" class="wt-input h-11 {{ $galat('email') }}">
                                    @error('email')<span class="{{ $pesanGalat }}" role="alert" data-error>{{ $message }}</span>@enderror
                                    <span class="mt-1.5 block text-xs leading-snug text-ink-500" data-bantuan-email>Bukti pemesanan dan tagihan kami kirim ke email ini.</span></label>
                                <label class="block min-w-0"><span class="{{ $label }}"><span>Instansi atau perusahaan</span><span class="{{ $opsional }}">opsional</span></span>
                                    <input type="text" wire:model="instansi" maxlength="150" placeholder="Isi bila acara atas nama instansi" class="wt-input h-11"></label>
                            </div>
                        </section>

                        {{-- 4. Catatan --}}
                        <section class="border-t border-cream-200 pt-6" aria-labelledby="bagian-catatan-aula" data-bagian-aula="catatan">
                            <h3 id="bagian-catatan-aula" class="{{ $judulBagian }}"><span class="{{ $nomorBagian }}" aria-hidden="true">4</span>Catatan</h3>
                            <label class="mt-4 block"><span class="{{ $label }}"><span>Catatan tambahan</span><span class="{{ $opsional }}">opsional</span></span>
                                <textarea id="aula-catatan" wire:model="catatan" rows="2" maxlength="200" placeholder="Kebutuhan tambahan untuk acara Anda" class="wt-input {{ $galat('catatan') }}"></textarea>
                                @error('catatan')<span class="{{ $pesanGalat }}" role="alert" data-error>{{ $message }}</span>@enderror
                                <x-hitung-karakter untuk="aula-catatan" maks="200" class="mt-1" /></label>
                        </section>

                        <x-jebakan wire />
                        <x-galat-isian nama="aksi" class="mt-4" />
                        @include('partials.aula.alur-pengajuan', ['kelas' => 'mt-6 lg:hidden'])
                        <button type="submit" wire:loading.attr="disabled" class="mt-5 h-12 w-full rounded border-0 bg-clay-500 font-display text-[11.5px] font-bold uppercase tracking-[.08em] max-sm:text-[11.5px] sm:text-[13px] text-cream-50 hover:bg-clay-600 disabled:opacity-60">
                            <span wire:loading.remove wire:target="kirim">Ajukan sewa aula</span><span wire:loading wire:target="kirim">Mengirim…</span>
                        </button>
                        <p class="mb-0 mt-3 text-center text-[12px] text-ink-500">Ada pertanyaan? <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="wt-sentuh font-semibold text-clay-600 hover:text-clay-500">Tanya lewat WhatsApp</a></p>
                    </form>
                @endif
            </section>

            {{-- Laptop: kartu aula, alur setelah dikirim, dan tombol WhatsApp di kolom kanan --}}
            <aside class="hidden lg:sticky lg:top-24 lg:grid lg:gap-4" aria-label="Tentang aula" data-samping-aula>
                <div class="overflow-hidden rounded-[18px] border border-cream-300 bg-cream-50 shadow-[0_10px_28px_rgba(62,42,28,.08)]">
                    <img src="{{ asset('ds/img/aula.jpg') }}" alt="{{ $namaAula }}" class="h-[190px] w-full object-cover">
                    <div class="p-5">
                        <div class="font-display text-[17px] font-extrabold text-ink-900">{{ $namaAula }}</div>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <span class="{{ $chip }}">{!! $ikonOrang !!}{{ $kapasitas }}</span>
                            <span class="{{ $chip }}">{!! $ikonLabel !!}{{ $hargaMulai }}</span>
                        </div>
                        <ul class="m-0 mt-4 grid list-none grid-cols-2 gap-x-3 gap-y-2 p-0 text-[13px] text-ink-900">
                            @foreach (\App\Models\Hall::TERMASUK as $f)
                                <li class="flex min-w-0 items-center gap-1.5">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" class="flex-none text-status-available" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                                    <span class="min-w-0">{{ $f }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <a href="{{ route('aula') }}" class="mt-4 inline-block text-[13px] font-bold text-clay-600 hover:text-clay-500">Lihat semua foto ›</a>
                    </div>
                </div>
                @include('partials.aula.alur-pengajuan', ['kelas' => ''])
                <a href="{{ $tanyaWa }}" target="_blank" rel="noopener" class="wt-btn-outline inline-flex h-11 w-full items-center justify-center gap-2 !normal-case">
                    <x-tamu.ikon nama="whatsapp" ukuran="16" />Tanya lewat WhatsApp
                </a>
            </aside>
        </div>
    </div>
</div>
