@php
    $peran = $user->roles->where('code', '!=', 'customer')->pluck('name');
    $galat = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
@endphp

{{-- Staf: kolom 1040px di tengah area isi panel, tanpa wt-container (padding tepi sudah dari panel) --}}
<div @class(['animate-wt-masuk', 'wt-container max-w-[1040px] py-10 sm:py-14' => ! $staf, 'mx-auto w-full max-w-[1040px] py-2 sm:py-4' => $staf])>
    @unless ($staf)
        <header>
            <div class="font-display text-[11px] font-semibold uppercase tracking-[.26em] text-clay-500">Akun saya</div>
            <h1 class="mb-0 mt-2 font-display text-[28px] font-extrabold uppercase tracking-[.04em] sm:text-[34px]">Profil</h1>
            <p class="mb-0 mt-1 text-sm text-ink-500">Perbarui data diri dan keamanan akun Anda.</p>
        </header>
    @endunless

    <div @class(['grid items-start gap-6 lg:grid-cols-[300px_minmax(0,1fr)]', 'mt-7' => ! $staf])>
        {{-- Ringkasan akun --}}
        <aside @class(['overflow-hidden rounded-xl border border-cream-300 bg-cream-50 shadow-wt-xs lg:sticky', 'lg:top-24' => ! $staf, 'lg:top-[calc(var(--kepala,80px)+16px)]' => $staf])>
            <div class="relative isolate bg-brown-900 px-6 pb-14 pt-6 text-cream-50">
                <div class="pointer-events-none absolute -right-10 -top-12 -z-10 h-40 w-40 rounded-full bg-[radial-gradient(circle,rgba(228,185,143,.3),transparent_70%)]" aria-hidden="true"></div>
                <div class="font-display text-[10.5px] font-semibold uppercase tracking-[.26em] sm:text-[10px] text-sand-300">{{ $staf ? 'Staf Wisma Trans' : 'Tamu Wisma Trans' }}</div>
            </div>
            <div class="relative -mt-10 px-6 pb-6">
                {{-- Avatar: tombol kamera membuka pemilih berkas; berkas langsung diunggah (Livewire) sambil pratinjau tampil di modal --}}
                <div class="relative inline-block" data-avatar-profil
                     x-data="{
                         pilih() { this.$refs.berkas.value = ''; this.$refs.berkas.click(); },
                         dipilih(e) {
                             const f = e.target.files[0];
                             if (! f) return;
                             $dispatch('foto-dipilih', { url: URL.createObjectURL(f) });
                             $dispatch('buka-modal', { id: 'modal-foto', asal: this.$refs.kamera });
                         },
                     }">
                    <x-avatar :user="$user" :ukuran="80" class="border-4 border-cream-50 shadow-wt-md" />
                    <button type="button" x-ref="kamera" @click="pilih()" aria-label="Ganti foto profil" data-ganti-foto
                            class="absolute -bottom-0.5 -right-0.5 flex h-8 w-8 pointer-coarse:-bottom-2 pointer-coarse:-right-2 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full border-2 border-cream-50 bg-clay-500 text-cream-50 shadow-wt-xs hover:bg-clay-600">
                        <x-tamu.ikon nama="kamera" ukuran="15" />
                    </button>
                    <input type="file" x-ref="berkas" wire:model="foto" accept="image/jpeg,image/png,image/webp" class="sr-only" tabindex="-1" aria-hidden="true" @change="dipilih($event)">
                </div>
                <div class="mt-3 font-display text-lg font-extrabold leading-tight">{{ $user->name }}</div>
                @if ($user->photo)
                    {{-- Hapus foto dengan konfirmasi kecil di tempat --}}
                    <div class="mt-1 text-xs" x-data="{ yakin: false }" data-hapus-foto>
                        <button type="button" x-show="! yakin" @click="yakin = true" class="border-0 bg-transparent p-0 text-ink-500 underline underline-offset-2 hover:text-status-dirty">Hapus foto</button>
                        <span x-show="yakin" x-cloak class="inline-flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="text-ink-900">Hapus foto profil?</span>
                            <button type="button" wire:click="hapusFoto" wire:loading.attr="disabled" wire:target="hapusFoto" class="border-0 bg-transparent p-0 font-semibold text-status-dirty underline underline-offset-2">Ya, hapus</button>
                            <button type="button" @click="yakin = false" class="border-0 bg-transparent p-0 text-ink-500 underline underline-offset-2">Batal</button>
                        </span>
                    </div>
                @endif
                @if ($peran->isNotEmpty())
                    <div class="mt-2 flex flex-wrap gap-1.5">
                        @foreach ($peran as $p)
                            <span class="rounded-full bg-cream-200 px-2.5 py-0.5 text-[11px] font-semibold text-brown-800">{{ $p }}</span>
                        @endforeach
                    </div>
                @endif
                <dl class="m-0 mt-4 flex flex-col gap-2.5 border-t border-cream-300 pt-4 text-[13px]">
                    <div class="flex items-center gap-2.5 text-ink-900"><img src="{{ asset('ds/icons/mail-muted.svg') }}" alt="" width="15" height="15"><dt class="sr-only">Email</dt><dd class="m-0 min-w-0 truncate">{{ $user->email }}</dd></div>
                    @if ($user->phone)
                        <div class="flex items-center gap-2.5 text-ink-900"><img src="{{ asset('ds/icons/phone-muted.svg') }}" alt="" width="15" height="15"><dt class="sr-only">Nomor HP</dt><dd class="m-0 tabular-nums">{{ $user->phone }}</dd></div>
                    @endif
                    @if ($user->created_at)
                        <div class="flex items-center gap-2.5 text-ink-500"><img src="{{ asset('ds/icons/clock.svg') }}" alt="" width="15" height="15" class="opacity-60"><dt class="sr-only">Bergabung</dt><dd class="m-0">Bergabung {{ $user->created_at->translatedFormat('F Y') }}</dd></div>
                    @endif
                </dl>

                @if ($jumlah)
                    <div class="mt-5 grid grid-cols-3 gap-2 text-center">
                        @foreach ([['Kamar', $jumlah['reservasi']], ['Layanan', $jumlah['layanan']], ['Aula', $jumlah['aula']]] as [$l, $n])
                            <div class="rounded-lg bg-cream-150 px-2 py-3">
                                <div class="font-display text-lg font-extrabold tabular-nums">{{ $n }}</div>
                                <div class="text-[11px] uppercase tracking-[.08em] text-ink-500">{{ $l }}</div>
                            </div>
                        @endforeach
                    </div>
                    <a href="{{ route('pesanan') }}" class="wt-btn-outline mt-3 h-10 w-full text-[13px] tracking-[.08em] sm:text-xs">Lihat pesanan saya</a>
                @endif
            </div>
        </aside>

        <div class="flex min-w-0 flex-col gap-6">
            {{-- Data diri --}}
            {{-- Tanpa overflow-hidden supaya panel dropdown tanggal lahir tidak terpotong tepi kartu --}}
            <section class="wt-card" aria-labelledby="judul-data">
                <div class="rounded-t-[5px] border-b border-cream-300 bg-cream-100 px-5 py-4 sm:px-6">
                    <h2 id="judul-data" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em]">Data diri</h2>
                    <p class="mb-0 mt-0.5 text-xs text-ink-500">{{ $staf ? 'Nama dan kontak yang tampil di panel staf.' : 'Dipakai untuk nota dan pesan WhatsApp pesanan Anda.' }}</p>
                </div>
                <form wire:submit="simpanData" class="grid gap-4 p-5 sm:grid-cols-2 sm:p-6" novalidate>
                    <label class="block sm:col-span-2">
                        <span class="wt-field-label">Nama lengkap <x-tanda-wajib /></span>
                        <input type="text" wire:model="name" aria-required="true" class="wt-input {{ $galat('name') }}" autocomplete="name" maxlength="100">
                        @error('name')<span class="mt-1 block text-xs text-status-dirty" data-error>{{ $message }}</span>@enderror
                    </label>
                    <label class="block">
                        <span class="wt-field-label">Nomor WhatsApp @if (! $user->customer)<span class="font-normal normal-case tracking-normal text-ink-500">(opsional)</span>@else<x-tanda-wajib />@endif</span>
                        <input type="tel" wire:model="phone" @if ($user->customer) aria-required="true" @endif class="wt-input {{ $galat('phone') }}" autocomplete="tel" inputmode="tel" placeholder="08xxxxxxxxxx">
                        @error('phone')<span class="mt-1 block text-xs text-status-dirty" data-error>{{ $message }}</span>@enderror
                    </label>
                    <label class="block">
                        <span class="wt-field-label">Email <x-tanda-wajib /></span>
                        <input type="email" wire:model="email" aria-required="true" class="wt-input {{ $galat('email') }}" autocomplete="email">
                        @error('email')<span class="mt-1 block text-xs text-status-dirty" data-error>{{ $message }}</span>@enderror
                    </label>

                    @if ($user->customer)
                        {{-- Baris 3: Jenis kelamin dan Tanggal lahir berdampingan mulai lg, ditumpuk di layar lebih kecil --}}
                        <div class="grid gap-4 sm:col-span-2 lg:grid-cols-2" data-baris-identitas>
                            <div class="min-w-0">
                                <span id="label-gender" class="wt-field-label">Jenis kelamin <span class="font-normal normal-case tracking-normal text-ink-500">(opsional)</span></span>
                                {{-- Kontrol segmen: satu bingkai, pemisah tipis, sudut membulat hanya di ujung --}}
                                <div class="flex overflow-hidden rounded-[4px] border border-cream-300 bg-cream-50" role="radiogroup" aria-labelledby="label-gender" data-segmen-gender>
                                    @foreach (['' => 'Tidak diisi', 'L' => 'Laki-laki', 'P' => 'Perempuan'] as $nilai => $label)
                                        <label class="relative flex h-10 min-w-0 flex-1 cursor-pointer items-center justify-center border-l border-cream-300 px-1.5 text-[13px] font-medium text-ink-500 transition first:border-l-0 hover:bg-cream-100 has-[:checked]:bg-[rgba(181,113,74,.12)] has-[:checked]:font-bold has-[:checked]:text-clay-600 has-[:focus-visible]:z-10 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-inset has-[:focus-visible]:ring-clay-500 pointer-coarse:h-11">
                                            <input type="radio" wire:model="gender" value="{{ $nilai }}" class="sr-only"><span class="truncate">{{ $label }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                            {{-- Tanggal lahir: tiga pilihan (tanggal menyesuaikan bulan dan tahun), bukan kalender peramban --}}
                            <x-tamu.tanggal-lahir :tahun="$pilihanTahun" :galat="$errors->has('lahir')"
                                                  :awal="['tgl' => $lahirTanggal, 'bln' => $lahirBulan, 'thn' => $lahirTahun]" />
                        </div>
                    @endif

                    <div class="flex justify-end sm:col-span-2">
                        <button type="submit" class="wt-btn-primary h-11 px-7 text-[13px] tracking-[.12em] sm:text-xs">Simpan data diri</button>
                    </div>
                </form>
            </section>

            {{-- Keamanan akun: baris Kata sandi (modal) dan Akun terhubung --}}
            @php
                $baris = 'flex flex-col gap-3 py-4 first:pt-0 last:pb-0 sm:flex-row sm:items-center sm:gap-5';
                $lingkaran = 'flex h-9 w-9 flex-none items-center justify-center rounded-full bg-cream-200 text-clay-600';
            @endphp
            <section class="wt-card overflow-hidden" aria-labelledby="judul-keamanan" data-keamanan-akun>
                <div class="border-b border-cream-300 bg-cream-100 px-5 py-4 sm:px-6">
                    <h2 id="judul-keamanan" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.08em]">Keamanan akun</h2>
                    <p class="mb-0 mt-0.5 text-xs text-ink-500">Kata sandi dan akun yang terhubung.</p>
                </div>
                <div class="p-5 sm:p-6">
                    @if ($sandiBerhasil)
                        <p class="mb-4 mt-0 flex items-center gap-2 rounded-lg border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.10)] px-4 py-3 text-sm font-semibold text-status-available" role="status" data-sandi-berhasil>
                            <x-tamu.ikon nama="cek" ukuran="16" />Kata sandi berhasil diubah.
                        </p>
                    @endif
                    <ul class="m-0 list-none divide-y divide-cream-300 p-0">
                        <li class="{{ $baris }}" data-baris-keamanan="sandi">
                            <div class="flex min-w-0 flex-1 items-start gap-3.5">
                                <span class="{{ $lingkaran }}" aria-hidden="true"><x-tamu.ikon nama="gembok" ukuran="18" /></span>
                                <div class="min-w-0 pt-0.5">
                                    <h3 class="m-0 text-[15px] font-bold text-ink-900">Kata sandi</h3>
                                    @if ($adaSandi)
                                        <p class="mb-0 mt-0.5 text-sm tracking-[.12em] text-ink-500">••••••••••</p>
                                    @else
                                        <p class="mb-0 mt-0.5 text-sm text-ink-500" data-sandi-belum>Belum diatur. Anda masuk dengan Google.</p>
                                    @endif
                                    <p class="mb-0 mt-0.5 text-xs text-ink-500">Gunakan kata sandi yang kuat dan tidak dipakai di situs lain.</p>
                                </div>
                            </div>
                            <button type="button" @click="$dispatch('buka-modal', { id: 'modal-sandi', asal: $el })" aria-haspopup="dialog"
                                    class="inline-flex h-10 pointer-coarse:h-11 w-full flex-none items-center justify-center whitespace-nowrap rounded-lg border border-cream-400 bg-cream-50 px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-200 sm:w-auto" data-tombol-sandi>
                                {{ $adaSandi ? 'Ubah kata sandi' : 'Atur kata sandi' }}
                            </button>
                        </li>
                        <li class="{{ $baris }}" data-baris-keamanan="google">
                            <div class="flex min-w-0 flex-1 items-start gap-3.5">
                                <span class="{{ $lingkaran }}" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 48 48"><path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.6-.4-3.9z"/><path fill="#FF3D00" d="m6.3 14.7 6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2c-2 1.5-4.5 2.4-7.2 2.4-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.1H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.6-.4-3.9z"/></svg>
                                </span>
                                <div class="min-w-0 pt-0.5">
                                    <h3 class="m-0 text-[15px] font-bold text-ink-900">Google</h3>
                                    <p class="mb-0 mt-0.5 truncate text-sm text-ink-500">{{ $google ? 'Terhubung · '.($google->provider_email ?? $user->email) : 'Belum terhubung. Masuk dengan Google memakai email ini untuk menghubungkan.' }}</p>
                                </div>
                            </div>
                            @if ($google)
                                <span class="inline-flex flex-none items-center justify-center gap-1.5 self-start rounded-full bg-[rgba(92,158,103,.14)] px-2.5 py-1 text-xs font-semibold text-status-available sm:self-center"><span class="h-1.5 w-1.5 rounded-full bg-status-available"></span>Aktif</span>
                            @endif
                        </li>
                    </ul>
                </div>
            </section>

            {{-- Modal pratinjau foto profil: pratinjau dari peramban, Simpan aktif setelah unggahan sementara selesai dan lolos validasi --}}
            <x-modal-tamu id="modal-foto" judul="Foto profil" lebar="max-w-[400px]" lembar data-modal-foto>
                <div class="flex flex-col items-center gap-4"
                     x-data="{ pratinjau: null, mengunggah: false, gagal: false, menyimpan: false }"
                     @foto-dipilih.window="pratinjau = $event.detail.url; gagal = false; $wire.fotoSiap = false"
                     x-on:livewire-upload-start.window="mengunggah = true; gagal = false"
                     x-on:livewire-upload-finish.window="mengunggah = false"
                     x-on:livewire-upload-cancel.window="mengunggah = false"
                     x-on:livewire-upload-error.window="mengunggah = false; gagal = true">
                    <div class="relative h-44 w-44 overflow-hidden rounded-full border border-cream-300 bg-cream-200">
                        <img x-show="pratinjau" :src="pratinjau" alt="Pratinjau foto profil" class="h-full w-full object-cover" data-pratinjau-foto>
                        <div x-show="mengunggah" x-cloak class="absolute inset-0 flex items-center justify-center bg-[rgba(40,27,18,.45)] text-xs font-semibold text-cream-50">Mengunggah…</div>
                    </div>
                    <p class="m-0 text-center text-xs text-ink-500">Foto dipotong persegi di bagian tengah. JPG, PNG, atau WebP, maksimal 2 MB.</p>
                    <x-galat-isian nama="foto" class="self-stretch" />
                    <span x-show="gagal" x-cloak role="alert" class="mt-0 self-stretch text-xs font-medium text-status-dirty">{{ \App\Support\FotoProfil::PESAN }}</span>
                    <div class="flex w-full gap-2.5 pt-1">
                        <button type="button" @click="tutup(); $wire.batalFoto()" class="h-11 rounded-lg border border-cream-400 bg-transparent px-5 text-[13px] font-semibold text-brown-800 hover:bg-cream-200">Batal</button>
                        {{-- Nonaktif selama mengunggah atau menyimpan, dan sampai unggahan sementara lolos validasi (fotoSiap) --}}
                        <button type="button" @click="menyimpan = true; $wire.simpanFoto().finally(() => menyimpan = false)"
                                :disabled="mengunggah || menyimpan || ! $wire.fotoSiap"
                                class="h-11 flex-1 rounded-lg border-0 bg-clay-500 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-50" data-simpan-foto>
                            <span wire:loading.remove wire:target="simpanFoto">Simpan foto</span>
                            <span wire:loading wire:target="simpanFoto">Menyimpan…</span>
                        </button>
                    </div>
                </div>
            </x-modal-tamu>

            {{-- Modal ubah/atur kata sandi: syarat dihitung di peramban dan diperiksa lagi di server (Profil::simpanSandi) --}}
            <x-modal-tamu id="modal-sandi" :judul="$adaSandi ? 'Ubah kata sandi' : 'Atur kata sandi'" lembar data-modal-sandi>
                <form wire:submit="simpanSandi" novalidate class="flex flex-col gap-4"
                      x-data="{
                          lama: '', baru: '', ulang: '', adaSandi: @js($adaSandi),
                          get syarat() {
                              return { panjang: this.baru.length >= 8, huruf: /\p{L}/u.test(this.baru), angka: /\d/.test(this.baru),
                                  beda: this.baru !== '' && (! this.adaSandi || this.baru !== this.lama) };
                          },
                          get skor() {
                              if (! this.baru) return 0;
                              let s = 0;
                              if (this.baru.length >= 8) s++;
                              if (/\p{L}/u.test(this.baru) && /\d/.test(this.baru)) s++;
                              if (this.baru.length >= 12) s++;
                              if (/[^\p{L}\d]/u.test(this.baru) || (/[a-z]/.test(this.baru) && /[A-Z]/.test(this.baru))) s++;
                              return Math.max(1, s);
                          },
                          get label() { return ['', 'Lemah', 'Cukup', 'Baik', 'Kuat'][this.skor]; },
                          get cocok() { return this.ulang !== '' && this.ulang === this.baru; },
                          get siap() { return Object.values(this.syarat).every(Boolean) && this.cocok && (! this.adaSandi || this.lama !== ''); },
                      }"
                      @sandi-diubah.window="lama = ''; baru = ''; ulang = ''">
                    @php
                        $mata = 'absolute inset-y-0 right-0 flex w-11 items-center justify-center border-0 bg-transparent text-ink-500 hover:text-clay-600';
                    @endphp
                    @if ($adaSandi)
                        <label class="block" x-data="{ lihat: false }">
                            <span class="wt-field-label">Kata sandi saat ini <x-tanda-wajib /></span>
                            <span class="relative block">
                                <input :type="lihat ? 'text' : 'password'" type="password" id="sandi-lama" wire:model="sandiLama" x-model="lama" autocomplete="current-password" aria-required="true"
                                       class="wt-input pr-11 {{ $galat('sandiLama') }}" @error('sandiLama') aria-invalid="true" aria-describedby="galat-sandiLama" @enderror>
                                <button type="button" @click="lihat = ! lihat" :aria-label="lihat ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" aria-label="Tampilkan kata sandi" :aria-pressed="lihat.toString()" class="{{ $mata }}">
                                    <x-tamu.ikon nama="mata" ukuran="18" x-show="! lihat" /><x-tamu.ikon nama="mata-tutup" ukuran="18" x-show="lihat" x-cloak />
                                </button>
                            </span>
                            <x-galat-isian nama="sandiLama" />
                        </label>
                    @endif

                    <label class="block" x-data="{ lihat: false }">
                        <span class="wt-field-label">Kata sandi baru <x-tanda-wajib /></span>
                        <span class="relative block">
                            <input :type="lihat ? 'text' : 'password'" type="password" id="sandi-baru" wire:model="sandiBaru" x-model="baru" autocomplete="new-password" maxlength="72" aria-required="true"
                                   class="wt-input pr-11 {{ $galat('sandiBaru') }}" aria-describedby="syarat-sandi" @error('sandiBaru') aria-invalid="true" @enderror>
                            <button type="button" @click="lihat = ! lihat" :aria-label="lihat ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" aria-label="Tampilkan kata sandi" :aria-pressed="lihat.toString()" class="{{ $mata }}">
                                <x-tamu.ikon nama="mata" ukuran="18" x-show="! lihat" /><x-tamu.ikon nama="mata-tutup" ukuran="18" x-show="lihat" x-cloak />
                            </button>
                        </span>
                        <x-galat-isian nama="sandiBaru" />
                    </label>

                    {{-- Kekuatan: bilah 4 segmen, dan syarat yang berubah centang hijau --}}
                    <div class="-mt-1" data-kekuatan-sandi>
                        <div class="flex items-center gap-3">
                            <div class="grid flex-1 grid-cols-4 gap-1" aria-hidden="true">
                                @foreach ([1, 2, 3, 4] as $i)
                                    <span class="h-1.5 rounded-full transition-colors"
                                          :class="skor >= {{ $i }} ? ['', 'bg-status-dirty', 'bg-[#E8AC45]', 'bg-clay-500', 'bg-status-available'][skor] : 'bg-cream-300'"></span>
                                @endforeach
                            </div>
                            <span class="w-12 text-right text-xs font-semibold" :class="['text-ink-500', 'text-status-dirty', 'text-[#8A5A0B]', 'text-clay-600', 'text-status-available'][skor]"
                                  x-text="label" aria-live="polite"></span>
                        </div>
                        <ul id="syarat-sandi" class="m-0 mt-2.5 grid list-none gap-1 p-0 text-[13px] sm:grid-cols-2" data-syarat-sandi>
                            @foreach (['panjang' => 'Minimal 8 karakter', 'huruf' => 'Ada huruf', 'angka' => 'Ada angka', 'beda' => $adaSandi ? 'Berbeda dengan kata sandi saat ini' : 'Sudah diisi'] as $kunci => $teks)
                                <li class="flex items-center gap-2" :class="syarat.{{ $kunci }} ? 'text-status-available' : 'text-ink-500'">
                                    <x-tamu.ikon nama="cek" ukuran="14" x-show="syarat.{{ $kunci }}" x-cloak />
                                    <span class="h-3.5 w-3.5 flex-none rounded-full border border-cream-400" x-show="! syarat.{{ $kunci }}" aria-hidden="true"></span>
                                    {{ $teks }}
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    <label class="block" x-data="{ lihat: false }">
                        <span class="wt-field-label">Ulangi kata sandi baru <x-tanda-wajib /></span>
                        <span class="relative block">
                            <input :type="lihat ? 'text' : 'password'" type="password" id="sandi-ulang" wire:model="sandiBaru_confirmation" x-model="ulang" autocomplete="new-password" maxlength="72" aria-required="true" class="wt-input pr-11">
                            <button type="button" @click="lihat = ! lihat" :aria-label="lihat ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" aria-label="Tampilkan kata sandi" :aria-pressed="lihat.toString()" class="{{ $mata }}">
                                <x-tamu.ikon nama="mata" ukuran="18" x-show="! lihat" /><x-tamu.ikon nama="mata-tutup" ukuran="18" x-show="lihat" x-cloak />
                            </button>
                        </span>
                        <span x-show="ulang !== ''" x-cloak class="mt-1.5 block text-xs font-medium" :class="cocok ? 'text-status-available' : 'text-status-dirty'"
                              x-text="cocok ? 'Kata sandi cocok' : 'Kata sandi belum sama'" aria-live="polite" data-sandi-cocok></span>
                    </label>

                    <label class="flex cursor-pointer items-start gap-2.5 rounded-lg bg-cream-100 px-3.5 py-3 text-[13px] text-ink-900">
                        <input type="checkbox" wire:model="keluarkanLain" class="mt-0.5 h-4 w-4 flex-none accent-clay-500">
                        <span>Keluarkan akun ini dari perangkat lain</span>
                    </label>

                    <div class="flex gap-2.5 pt-1">
                        <button type="button" @click="tutup()" class="h-11 rounded-lg border border-cream-400 bg-transparent px-5 text-[13px] font-semibold text-brown-800 hover:bg-cream-200">Batal</button>
                        <button type="submit" :disabled="! siap" disabled wire:loading.attr="disabled" wire:target="simpanSandi"
                                class="h-11 flex-1 rounded-lg border-0 bg-clay-500 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-50" data-simpan-sandi>
                            <span wire:loading.remove wire:target="simpanSandi">Simpan kata sandi</span>
                            <span wire:loading wire:target="simpanSandi">Menyimpan…</span>
                        </button>
                    </div>
                </form>
            </x-modal-tamu>
        </div>
    </div>
</div>
