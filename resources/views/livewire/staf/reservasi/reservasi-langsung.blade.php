@php
    use App\Enums\RoomStatus;
    use App\Models\Room;
    use App\Models\RoomType;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $galat = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
@endphp

{{-- Nama dan nomor HP dicerminkan ke Alpine (isi) supaya tombol simpan langsung aktif saat keduanya terisi, tanpa menunggu server --}}
<form wire:submit="simpan" x-data="{ isi: { nama: @js($nama), hp: @js($hp) } }"
      class="grid items-start gap-5 lg:grid-cols-[minmax(0,1fr)_320px] xl:grid-cols-[minmax(0,1fr)_360px]" novalidate>
    <div class="flex min-w-0 flex-col gap-5">
        {{-- 1. Tanggal menginap --}}
        <section class="wt-card p-5" aria-labelledby="langkah-1" data-langkah="1">
            <h2 id="langkah-1" class="m-0 flex items-center gap-2.5 font-display text-[13px] font-bold uppercase tracking-[.06em]">
                <span class="flex h-6 w-6 flex-none items-center justify-center rounded-full bg-brown-900 text-xs text-cream-50" aria-hidden="true">1</span>Tanggal menginap
            </h2>
            <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-end" data-baris-tanggal>
                <div class="min-w-0 sm:min-w-[170px] sm:flex-1" data-isian>
                    <span id="label-masuk" class="wt-field-label mb-1.5 flex items-baseline justify-between gap-3">Check-in <x-tanda-wajib />
                        @error('masuk')<span class="min-w-0 truncate text-[11px] font-medium normal-case tracking-normal text-status-dirty" data-error>{{ $message }}</span>@enderror</span>
                    <x-staf.tanggal wire:model.live="masuk" :nilai="$masuk" :min="$masukPalingAwal" label="Tanggal check-in" wajib hari class="w-full" />
                </div>
                <div class="min-w-0 sm:min-w-[170px] sm:flex-1" data-isian>
                    <span class="wt-field-label mb-1.5 flex items-baseline justify-between gap-3">Check-out <x-tanda-wajib />
                        @error('keluar')<span class="min-w-0 truncate text-[11px] font-medium normal-case tracking-normal text-status-dirty" data-error>{{ $message }}</span>@enderror</span>
                    <x-staf.tanggal wire:model.live="keluar" :nilai="$keluar" :min="$keluarPalingAwal" label="Tanggal check-out" wajib hari class="w-full" />
                </div>
                <span @class(['inline-flex h-11 flex-none items-center self-start rounded-full px-3.5 text-[13px] font-semibold tabular-nums sm:self-auto',
                              'bg-cream-200 text-brown-800' => $malam, 'bg-cream-100 text-ink-500' => ! $malam]) data-lencana-malam>{{ $malam ? $malam.' malam' : '– malam' }}</span>
            </div>
            @if ($masukKemarin)
                {{-- Walk-in dini hari (sebelum jam early check-in): tanggal masuk boleh kemarin --}}
                <p class="mb-0 mt-2.5 text-xs leading-normal text-ink-500" data-masuk-dini-hari>Kedatangan sebelum pukul {{ $jamEarly }} dihitung menginap mulai malam sebelumnya.</p>
            @endif
        </section>

        {{-- 2. Kamar --}}
        <section class="wt-card p-5" aria-labelledby="langkah-2" data-langkah="2">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="langkah-2" class="m-0 flex items-center gap-2.5 font-display text-[13px] font-bold uppercase tracking-[.06em]">
                    <span class="flex h-6 w-6 flex-none items-center justify-center rounded-full bg-brown-900 text-xs text-cream-50" aria-hidden="true">2</span>Pilih kamar <x-tanda-wajib />
                </h2>
            </div>
            @error('kamar')<p class="m-0 mt-2 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
            @error('tambahan')<p class="m-0 mt-2 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
            @if ($peringatanKamar)
                <p class="m-0 mt-2 rounded bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] text-[#7A520C]" role="status" data-peringatan-kamar>{{ $peringatanKamar }}</p>
            @endif
            @if (! $tanggalValid)
                <p class="m-0 mt-3 text-[12px] sm:text-[13px] text-ink-500">Pilih tanggal check-in dan check-out yang benar untuk melihat kamar kosong.</p>
            @else
                @if ($jenisKasur->count() > 1)
                    <div class="mt-4 flex flex-wrap items-center gap-1.5" role="group" aria-label="Saring jenis kasur" data-saring-kasur>
                        <span class="mr-1 text-[12px] text-ink-500">Jenis kasur:</span>
                        @foreach (['' => 'Semua'] + $jenisKasur->mapWithKeys(fn ($b) => [$b => Room::labelKasur($b)])->all() as $v => $l)
                            <button type="button" wire:click="$set('saringKasur', '{{ $v }}')" aria-pressed="{{ $saringKasur === $v ? 'true' : 'false' }}"
                                    @class(['h-8 rounded-full border px-3 text-[13px] font-semibold transition-colors sm:text-[12px]',
                                        'border-brown-800 bg-brown-800 text-cream-50' => $saringKasur === $v, 'border-cream-300 bg-cream-50 text-ink-500 hover:text-ink-900' => $saringKasur !== $v])>{{ $l }}</button>
                        @endforeach
                    </div>
                @endif
                @if ($tanpaKamar)
                    <p class="m-0 mt-3 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty" role="status" data-tanpa-kamar>Tidak ada kamar tersedia untuk tanggal ini. Ubah tanggal atau pilih tipe lain.</p>
                @elseif ($checkInSekarang)
                    <p class="m-0 mt-3 text-[12px] text-ink-500" data-hanya-siap>Check-in sekarang: hanya kamar yang sudah Siap ditampilkan.</p>
                @endif
                {{-- Kartu kamar dan panel tambahan: komponen bersama dengan formulir instansi --}}
                <x-staf.pilih-kamar class="mt-4" wajib :tipe="$tipe" :per-tipe="$perTipe" :sisa="$sisa" :terpilih="$dipilihUrut" :pilihan="$pilihan"
                                    :layanan="$layananTambahan" :maks-extra="$maksExtra" :maks-sarapan="$maksSarapan" :sarapan-kamar="$sarapanKamar" :sarapan-dipotong="$sarapanDipotong" aksi-batal="hapusKamar" :legenda="false" />
            @endif
        </section>

        {{-- 3. Tamu --}}
        <section class="wt-card p-5" aria-labelledby="langkah-3" data-langkah="3">
            <h2 id="langkah-3" class="m-0 flex items-center gap-2.5 font-display text-[13px] font-bold uppercase tracking-[.06em]">
                <span class="flex h-6 w-6 flex-none items-center justify-center rounded-full bg-brown-900 text-xs text-cream-50" aria-hidden="true">3</span>Data tamu
            </h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div class="min-w-0">
                    <x-staf.isian nama="hp" label="Nomor HP / WhatsApp" wajib><input type="tel" wire:model.live.blur="hp" @input="isi.hp = $event.target.value" autocomplete="off" placeholder="08xxxxxxxxxx" aria-required="true" class="wt-input {{ $galat('hp') }}"></x-staf.isian>
                    @if ($pelanggan)
                        <p class="mb-0 mt-1.5 text-xs font-semibold text-status-available" data-tamu-lama>Tamu lama ditemukan: {{ $pelanggan->full_name }}</p>
                    @endif
                </div>
                <x-staf.isian nama="nama" label="Nama lengkap" wajib><input type="text" wire:model="nama" @input="isi.nama = $event.target.value" maxlength="100" autocomplete="off" aria-required="true" class="wt-input {{ $galat('nama') }}"></x-staf.isian>
                <x-staf.isian nama="email" label="Email (opsional)"><input type="email" wire:model="email" autocomplete="off" class="wt-input {{ $galat('email') }}"></x-staf.isian>
                <x-staf.isian nama="permintaan" label="Permintaan khusus (opsional)"><input type="text" wire:model="permintaan" maxlength="500" class="wt-input {{ $galat('permintaan') }}"></x-staf.isian>
                @if ($profil)
                    <div class="flex flex-col gap-2 sm:col-span-2" data-pelanggan-lama>
                        @include('livewire.staf.partials.kartu-profil-pelanggan', ['profil' => $profil, 'label' => \App\Services\Pelanggan\ProfilPelanggan::labelBerikutnya($profil), 'tautan' => route('staf.pelanggan', ['lihat' => $pelangganLama])])
                    </div>
                @endif
            </div>
            <p class="mb-0 mt-3 text-xs text-ink-500">Tamu yang nomornya sudah terdaftar memakai data pelanggan yang sama, jadi riwayatnya menyatu.</p>
        </section>
    </div>

    {{-- Ringkasan: di layar lebar menempel di kolom kanan; di bawah 1024px turun ke bawah formulir --}}
    <aside class="wt-card overflow-hidden lg:sticky lg:top-20" aria-labelledby="judul-ringkasan" data-ringkasan>
        <div class="bg-brown-900 px-5 py-4 text-cream-50">
            <div id="judul-ringkasan" class="font-display text-[13px] font-bold uppercase tracking-[.12em]">Ringkasan</div>
            <div class="mt-1 text-[13px] text-sand-300" data-rentang>{{ $rentang ? $rentang.' · '.$malam.' malam' : 'Tanggal belum lengkap' }}</div>
        </div>
        <div class="px-5 py-4 text-[13px]">
            @if ($dipilih->isEmpty())
                <p class="m-0 text-ink-500">Belum ada kamar dipilih.</p>
            @else
                <ul class="m-0 flex list-none flex-col gap-3 p-0">
                    @foreach ($dipilihUrut as $k)
                        @php
                            [$d, $a] = $tamuPerKamar[$k->id];
                            // "Twin Single · extra bed 1 · sarapan +1 orang"; bagian yang 0 tidak ditulis
                            $rincianKamar = collect([Room::labelKasur($k->bed_type), $d !== null ? \App\Support\PilihanKamar::teksTamu($d, $a, ', ') : null,
                                $pilihan[$k->id]['extra'] ? 'extra bed '.$pilihan[$k->id]['extra'] : null,
                                $pilihan[$k->id]['sarapan'] ? 'sarapan +'.$pilihan[$k->id]['sarapan'].' orang' : null])->filter()->join(' · ');
                        @endphp
                        <li wire:key="ringkas-{{ $k->id }}" data-ringkasan-kamar>
                            <div class="flex items-start justify-between gap-3">
                                <span class="min-w-0">
                                    <span class="block font-semibold text-ink-900">Kamar {{ $k->room_number }} · {{ $tipe[$k->room_type_id]->name }}</span>
                                    <span class="block text-xs text-ink-500" data-rincian-kamar>{{ $rincianKamar }}</span>
                                </span>
                                <span class="flex flex-none flex-col items-end">
                                    {{-- Subtotal kamar termasuk extra bed dan sarapan tambahan × malam --}}
                                    <span class="font-semibold tabular-nums" data-subtotal-kamar>{{ $rp($subtotalKamar[$k->id]) }}</span>
                                    <button type="button" wire:click="hapusKamar({{ $k->id }})" class="-my-2 border-0 bg-transparent px-0 py-2 text-xs font-semibold text-clay-600 hover:text-clay-500 hover:underline"
                                            aria-label="Hapus Kamar {{ $k->room_number }}" data-hapus-kamar>Hapus</button>
                                </span>
                            </div>
                            @if ($peringatanKapasitas[$k->id])
                                <p class="m-0 mt-1.5 rounded bg-[rgba(212,81,74,.1)] px-2.5 py-1.5 text-xs font-medium text-status-dirty" role="status" data-peringatan-kapasitas>{{ $peringatanKapasitas[$k->id] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="mt-4 flex items-baseline justify-between gap-3 border-t border-cream-300 pt-3">
                    <span class="font-semibold">Total {{ $malam }} malam</span>
                    <span class="font-display text-2xl font-extrabold tabular-nums text-ink-900" data-total>{{ $rp($total) }}</span>
                </div>
                @if ($hariIni && $langsungCheckIn)
                    {{-- Check-in sekarang: biaya kamar (kamar + tambahan) lunas sebelum check-in; layanan selama menginap saat check-out --}}
                    <div class="mt-2 flex items-baseline justify-between gap-3 rounded-lg bg-cream-100 px-3 py-2 text-[13px]" data-total-dibayar>
                        <span class="font-semibold">Total dibayar sekarang</span>
                        <span class="font-display text-base font-extrabold tabular-nums">{{ $rp($total) }}</span>
                    </div>
                @else
                    {{-- Pesanan untuk tanggal lain: uang muka dibayar sekarang di kasir, sisanya saat check-in --}}
                    <div class="mt-2 rounded-lg bg-cream-100 px-3 py-2.5 text-[13px]" data-ringkasan-uang-muka>
                        <div class="wt-micro-label mb-1.5">Uang muka</div>
                        <dl class="m-0 flex flex-col gap-1">
                            <div class="flex justify-between gap-3"><dt class="text-ink-500">Total</dt><dd class="m-0 tabular-nums">{{ $rp($total) }}</dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-ink-500">Uang muka {{ $persenDp }}%</dt><dd class="m-0 tabular-nums" data-uang-muka>{{ $rp($uangMuka) }}</dd></div>
                            <div class="flex items-baseline justify-between gap-3 border-t border-cream-300 pt-1.5">
                                <dt class="font-semibold">Sisa dibayar saat check-in</dt>
                                <dd class="m-0 font-display text-base font-extrabold tabular-nums" data-sisa-check-in>{{ $rp(max(0, $total - $wajibDiMuka)) }}</dd>
                            </div>
                        </dl>
                    </div>
                @endif
                <p class="m-0 mt-1.5 text-[11px] text-ink-500">Pesanan makanan dan laundry selama menginap dibayar saat check-out.</p>
            @endif
        </div>
        <div class="flex flex-col gap-3 border-t border-cream-300 px-5 py-4">
            @if ($hariIni)
                <label class="flex min-h-6 pointer-coarse:min-h-11 items-center gap-2.5 text-[13px]">
                    <input type="checkbox" wire:model.live="langsungCheckIn" class="h-4 w-4 accent-brown-800"> Langsung check-in
                </label>
                @if ($langsungCheckIn)
                    <label class="flex min-h-6 pointer-coarse:min-h-11 items-center gap-2.5 text-[13px]">
                        <input type="checkbox" wire:model.live="ktpDitahan" class="h-4 w-4 accent-brown-800"> KTP ditahan
                    </label>
                    @if ($ktpDitahan)
                        <x-staf.isian nama="nama_ktp" label="Nama sesuai KTP" bantuan="Kosongkan bila sama dengan nama pemesan.">
                            <input type="text" wire:model="namaKtp" maxlength="100" class="wt-input">
                        </x-staf.isian>
                    @endif
                    {{-- Pelunasan biaya kamar sebelum check-in (BayarWalkIn: isian yang sama dengan Proses Check-out, plus QRIS meja) --}}
                    <div class="rounded-lg border border-cream-300 bg-cream-50 p-3" data-bayar-walk-in>
                        <div class="wt-micro-label mb-2">Pembayaran biaya kamar</div>
                        @include('livewire.staf.partials.isian-bayar', ['sisa' => $total, 'metodeBoleh' => $metodeWalkIn, 'ringkasan' => false, 'nominal' => false, 'tanpaForm' => true])
                    </div>
                @endif
            @endif
            @if (! ($hariIni && $langsungCheckIn))
                {{-- Pesanan untuk tanggal lain: uang muka wajib dibayar sekarang di kasir (metode manual, tanpa QRIS meja) --}}
                <p class="m-0 rounded-lg bg-[rgba(232,172,69,.14)] px-3 py-2.5 text-xs leading-relaxed text-[#7A520C]" role="note" data-info-uang-muka>
                    Pesanan untuk tanggal lain wajib membayar uang muka {{ $persenDp }}% sekarang. Sisanya dibayar saat check-in.
                    Bila tamu tidak datang sampai pukul {{ $jamTidakDatang }} sehari setelah tanggal masuk, uang muka tidak dikembalikan.
                </p>
                <div class="rounded-lg border border-cream-300 bg-cream-50 p-3" data-bayar-di-muka>
                    <fieldset class="m-0 mb-3 min-w-0 border-0 p-0">
                        <legend class="wt-field-label mb-1.5 p-0">Yang dibayar sekarang</legend>
                        <div class="grid grid-cols-2 gap-1 rounded-lg border border-cream-300 bg-cream-100 p-1" role="radiogroup" data-pilih-bayar-di-muka>
                            @foreach (['dp' => 'Bayar uang muka '.$persenDp.'%', 'lunas' => 'Bayar lunas'] as $v => $l)
                                <label class="min-w-0 cursor-pointer" wire:key="bayar-di-muka-{{ $v }}">
                                    <input type="radio" wire:model.live="bayarDiMuka" value="{{ $v }}" class="peer sr-only" data-bayar-di-muka-pilihan="{{ $v }}">
                                    <span class="flex h-9 items-center justify-center truncate rounded-md px-2 text-[13px] font-medium text-ink-900 hover:bg-white peer-checked:bg-brown-800 peer-checked:font-semibold peer-checked:text-cream-50 peer-focus-visible:ring-2 peer-focus-visible:ring-clay-500">{{ $l }}</span>
                                </label>
                            @endforeach
                        </div>
                        <p class="m-0 mt-1.5 text-xs text-ink-500">Dibayar sekarang: <span class="font-semibold tabular-nums text-ink-900" data-dibayar-sekarang>{{ $rp($wajibDiMuka) }}</span></p>
                    </fieldset>
                    @include('livewire.staf.partials.isian-bayar', ['sisa' => $wajibDiMuka, 'metodeBoleh' => $metodeDiMuka, 'ringkasan' => false, 'nominal' => false, 'tanpaForm' => true])
                </div>
                @error('bayar')<p class="m-0 rounded bg-[rgba(212,81,74,.1)] px-3 py-2 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
            @endif
            {{-- Kunci berganti bersama alasan dari server, jadi Alpine membaca ulang alasannya; nama dan nomor HP dari isi --}}
            <div wire:key="tombol-simpan-{{ md5($alasanServer) }}" class="flex flex-col gap-1.5"
                 x-data="{ server: @js($alasanServer), get alasan() { return this.server || (!isi.nama.trim() || !isi.hp.trim() ? 'Lengkapi nama dan nomor HP' : ''); } }">
                <button type="submit" wire:loading.attr="disabled" wire:target="simpan" :disabled="alasan !== ''" @disabled($alasanServer || trim($nama) === '' || trim($hp) === '')
                        class="h-11 rounded border-0 bg-clay-500 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-60" data-tombol-simpan>
                    <span wire:loading.remove wire:target="simpan">{{ $hariIni && $langsungCheckIn ? ($metode === 'qris_meja' ? 'Simpan dan tampilkan QRIS' : 'Simpan, bayar, dan check-in') : ($bayarDiMuka === 'lunas' ? 'Terima pembayaran dan simpan' : 'Terima uang muka dan simpan') }}</span><span wire:loading wire:target="simpan">Menyimpan…</span>
                </button>
                <p class="m-0 text-center text-xs text-ink-500" x-show="alasan" x-text="alasan" data-alasan-nonaktif>{{ $alasanServer ?: (trim($nama) === '' || trim($hp) === '' ? 'Lengkapi nama dan nomor HP' : '') }}</p>
            </div>
            <p class="m-0 text-xs text-ink-500">Pembayaran di muka atau saat check-out dicatat di menu Keuangan › Pembayaran.</p>
        </div>
    </aside>
</form>
