@php
    use App\Livewire\Staf\Reservasi\CheckIn;
    use App\Models\Room;
    use App\Services\Reservasi\DetailMenginap;
    use App\Services\Reservasi\ReservasiService;
    use App\Services\Reservasi\TambahanKamar;
    use App\Support\IzinCekPesanan;
    use App\Support\PilihanKamar;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $sisaNota = fn ($nota) => $nota ? max(0, (float) $nota->total_amount - (float) $nota->paid_amount) : null;
    // "Jum 6 – Min 8 Nov · 2 malam"; beda bulan: "Sab 31 Okt – Sen 2 Nov · 2 malam"
    $menginap = function ($x) {
        [$m, $k] = [$x->masuk(), $x->keluar()];
        if (! $m || ! $k) {
            return '—';
        }

        return $m->translatedFormat($m->isSameMonth($k) ? 'D j' : 'D j M').' – '.$k->translatedFormat('D j M').' · '.(int) $m->diffInDays($k).' malam';
    };
    // "4 dewasa, 1 anak" dari catatan pembagian tamu; instansi: jumlah peserta
    $tamuDipesan = function ($x) {
        $tamu = $x->pembagianTamuAngka();
        if ($tamu) {
            return PilihanKamar::teksTamu(array_sum(array_column($tamu, 'dewasa')), array_sum(array_column($tamu, 'anak')), ', ');
        }

        return preg_match('/^Jumlah peserta: (\d+) orang/m', (string) $x->special_request, $m) ? $m[1].' peserta' : 'Tidak tercatat';
    };
    $langkah = fn (int $n, string $judul, string $id) => '<h3 id="'.$id.'" class="m-0 flex items-center gap-2.5 text-[14px] font-bold text-ink-900"><span class="flex h-6 w-6 flex-none items-center justify-center rounded-full bg-brown-800 text-[12px] font-bold text-cream-50" aria-hidden="true">'.$n.'</span>'.e($judul).'</h3>';
@endphp

<div>
    {{-- Check-in sebagai halaman (bukan modal): daftar disembunyikan, ringkasan di kiri, tiga langkah di kanan; panel sukses di tempat yang sama --}}
    @if ($r || $sukses)
        <div data-panel-checkin data-halaman-checkin>
            <button type="button" wire:click="{{ $r ? 'close' : 'tutupSukses' }}" data-kembali-daftar
                    class="mb-3 inline-flex items-center gap-1 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:text-clay-500 pointer-coarse:min-h-11">← Kembali ke daftar check-in</button>

            @if ($r)
                @php
                    $barisR = $r->rooms->where('status', 'booked');
                    $sisaR = $sisaNota($r->stayInvoice);
                    $catatanR = $r->catatanTamu(tanpaInstansi: false);
                    $bagiR = $r->catatanPembagian();
                    $dipilih = $barisR->map(fn ($b) => $nomorKamar[$b->id][(int) ($penempatan[$b->id] ?? 0)] ?? null)->filter();
                    $lengkap = $barisR->every(fn ($b) => ($penempatan[$b->id] ?? '') !== '');
                @endphp
                <form wire:submit="simpan" wire:loading.attr="data-memproses" wire:target="simpan" aria-labelledby="ci-judul" novalidate
                      x-data="{
                          nomor: @js((object) collect($nomorKamar)->map(fn ($n) => (object) $n)->all()),
                          get lengkap() { return Object.keys(this.nomor).every((id) => this.$wire.penempatan[id]); },
                          get ringkas() {
                              const ids = Object.keys(this.nomor);
                              const n = ids.map((id) => this.nomor[id][this.$wire.penempatan[id]]).filter(Boolean);
                              return ids.length + ' kamar · ' + (n.length ? n.join(', ') : 'belum dipilih');
                          },
                      }"
                      x-init="$nextTick(() => $refs.langkah2?.querySelector('button')?.focus())"
                      class="wt-card flex w-full min-w-0 flex-col rounded-xl">
                    <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-5 py-3.5 sm:px-6">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 id="ci-judul" class="m-0 font-sans text-[22px] font-semibold normal-case tracking-normal text-ink-900">Check-in {{ $r->reservation_code }}</h2>
                                @if ($early)
                                    <span class="wt-lencana bg-[rgba(232,172,69,.18)] text-[#7A520C]" data-lencana-early>Early check-in</span>
                                @endif
                                @if ($lencanaTerlambat = ReservasiService::lencanaTerlambat($r))
                                    <span class="wt-lencana bg-[rgba(232,172,69,.18)] text-[#7A520C]" data-lencana-terlambat>{{ $lencanaTerlambat }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="min-w-0">
                        <div class="grid md:grid-cols-[300px_minmax(0,1fr)]">
                            {{-- Ringkasan reservasi: menempel saat langkah di kanan digulir --}}
                            <aside class="flex flex-col gap-3.5 border-b border-cream-300 bg-cream-100 px-5 py-4 md:sticky md:top-4 md:self-start md:border-b-0 md:border-r sm:px-6" data-ringkasan-checkin>
                                <div>
                                    <div class="font-display text-[13px] font-extrabold tabular-nums text-ink-500">{{ $r->reservation_code }}</div>
                                    <div class="text-[17px] font-bold leading-snug text-ink-900">{{ $r->customer?->full_name }}</div>
                                    @if ($r->institution)<div class="text-[12px] text-ink-500">{{ $r->institution->name }}</div>@endif
                                    <div class="mt-1 text-[13px] font-semibold text-ink-900">{{ $menginap($r) }}</div>
                                </div>
                                {{-- Pesanan tamu (tipe, jumlah tamu, kasur, extra bed, sarapan) untuk dibandingkan dengan tamu yang datang --}}
                                <div class="rounded-lg border border-cream-300 bg-cream-50 px-3.5 py-3" data-dipesan-untuk>
                                    <div class="wt-field-label mb-2">Dipesan untuk</div>
                                    <x-detail-menginap :kelompok="DetailMenginap::dariReservasi($r)" tamu-kosong="Jumlah tamu tidak tercatat" rinci-terbuka id="ci-menginap" />
                                </div>
                                <div class="flex items-baseline justify-between gap-3 text-[13px]">
                                    <span class="text-ink-500">Sisa bayar</span>
                                    <span class="font-semibold tabular-nums text-ink-900">{{ $r->instansi() ? 'Tagihan instansi' : ($sisaR === null ? '—' : ($sisaR > 0 ? $rp($sisaR) : 'Lunas')) }}</span>
                                </div>
                                @if ($bagiR || $catatanR !== '')
                                    <div class="text-[13px]">
                                        <div class="wt-field-label mb-1">Catatan tamu</div>
                                        @if ($bagiR)<div class="text-ink-900">Pembagian tamu: {{ $bagiR }}</div>@endif
                                        @if ($catatanR !== '')<div class="italic text-ink-900">“{{ $catatanR }}”</div>@endif
                                    </div>
                                @endif
                            </aside>

                            <div class="flex min-w-0 flex-col gap-6 px-5 py-5 sm:px-6">
                                <section aria-labelledby="ci-l1">
                                    {!! $langkah(1, 'Cocokkan identitas', 'ci-l1') !!}
                                    <div class="mt-1.5 flex flex-wrap items-center gap-2 pl-[34px] text-[13px] text-ink-500">
                                        <span>Cocokkan nama di KTP dengan pemesan: <span class="font-semibold text-ink-900">{{ $r->customer?->full_name }}</span></span>
                                        @if ($r->instansi())
                                            <span class="wt-lencana inline-flex items-center gap-1 bg-[rgba(92,158,103,.16)] text-status-available"><x-staf.ikon nama="centang" ukuran="11" /> Bukti terverifikasi</span>
                                        @endif
                                    </div>
                                </section>

                                @if ($malamDitahan || $early)
                                    <div class="flex flex-col gap-2">
                                        @if ($malamDitahan)
                                            <p class="m-0 rounded-lg bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] text-[#7A520C]" role="status" data-malam-ditahan>{{ $malamDitahan }}</p>
                                        @endif
                                        @if ($early)
                                            <p class="m-0 flex items-start gap-2 rounded-lg bg-[rgba(232,172,69,.14)] px-3 py-2 text-[13px] text-[#7A520C]" role="status">
                                                <x-staf.ikon nama="jam" ukuran="16" class="mt-px" /> Early check-in sebelum pukul {{ $jamCheckIn }} WITA tanpa biaya tambahan. Hanya kamar berstatus Siap yang ditampilkan.
                                            </p>
                                        @endif
                                    </div>
                                @endif

                                <section aria-labelledby="ci-l2" x-ref="langkah2">
                                    {!! $langkah(2, 'Tetapkan kamar', 'ci-l2') !!}
                                    <div class="mt-2.5 flex flex-col gap-2.5">
                                        @foreach ($barisR as $b)
                                            @php
                                                $mau = $mauKasur[$b->id] ?? null;
                                                $kasurPilih = $kasurKamar[$b->id][(int) ($penempatan[$b->id] ?? 0)] ?? null;
                                                $beda = $mau && $kasurPilih && $kasurPilih !== $mau;
                                                $stAwal = $statusKamar[$b->id][(int) ($penempatan[$b->id] ?? 0)] ?? null;
                                            @endphp
                                            <div class="rounded-lg border border-cream-300 p-3" wire:key="tempat-{{ $b->id }}">
                                                <x-staf.isian :nama="'kamar.'.$b->id" :label="'Kamar untuk '.$b->roomType->name.($mau ? ' · '.Room::labelKasur($mau) : '')" tag="div">
                                                    <div class="flex items-center gap-2">
                                                        <x-staf.pilih class="min-w-0 flex-1" model="$wire.penempatan[{{ $b->id }}]" :nilai="$penempatan[$b->id] ?? ''" :label="'Nomor kamar untuk '.$b->roomType->name"
                                                                      :galat="$errors->has('kamar.'.$b->id) ? 'true' : null"
                                                                      :pilihan="['' => 'Pilih nomor kamar'] + ($pilihanKamar[$b->id] ?? [])" />
                                                        {{-- Status kamar terpilih, ikut berubah saat FO mengganti pilihan --}}
                                                        <span x-data="{ st: @js((object) ($statusKamar[$b->id] ?? [])), get s() { return this.st[this.$wire.penempatan[{{ $b->id }}]] ?? null; } }"
                                                              x-show="s" @style(['display: none' => ! $stAwal]) class="flex-none">
                                                            <span class="wt-lencana wt-st-lencana" :style="s?.gaya" style="{{ $stAwal['gaya'] ?? '' }}" x-text="s?.l" data-status-kamar>{{ $stAwal['l'] ?? '' }}</span>
                                                        </span>
                                                    </div>
                                                    @isset($usulan[$b->id])
                                                        <span class="mt-1.5 flex flex-wrap items-center gap-x-2 text-xs text-ink-500" data-usulan>
                                                            <x-staf.ikon nama="bintang" ukuran="14" class="text-clay-500" /> Usulan: Kamar {{ $usulan[$b->id]['nomor'] }} ({{ $usulan[$b->id]['alasan'] }})
                                                            @if (($penempatan[$b->id] ?? '') !== (string) $usulan[$b->id]['id'])
                                                                <button type="button" wire:click="$set('penempatan.{{ $b->id }}', '{{ $usulan[$b->id]['id'] }}')" class="min-h-8 border-0 bg-transparent p-0 text-xs font-semibold text-clay-600 hover:underline">Pakai</button>
                                                            @endif
                                                        </span>
                                                    @endisset
                                                    @if ($mau)
                                                        {{-- Diperbarui langsung di peramban saat FO memilih nomor kamar lain --}}
                                                        <span x-data="{ kasur: @js($kasurKamar[$b->id] ?? []) }" data-peringatan-kasur="{{ $beda ? 'beda' : 'sama' }}"
                                                              x-show="kasur[$wire.penempatan[{{ $b->id }}]] && kasur[$wire.penempatan[{{ $b->id }}]] !== @js($mau)" @style(['display: none' => ! $beda])
                                                              class="mt-1.5 flex items-center gap-1.5 rounded bg-[rgba(232,172,69,.14)] px-2.5 py-1.5 text-xs font-medium text-[#7A520C]" role="status">
                                                            Jenis kasur berbeda dari pesanan tamu ({{ Room::labelKasur($mau) }})
                                                        </span>
                                                        <span x-data="{ kurang: @js($kurangMuat[$b->id] ?? []) }" data-peringatan-kapasitas
                                                              x-show="kurang[$wire.penempatan[{{ $b->id }}]]" @style(['display: none' => ! ($kurangMuat[$b->id][(int) ($penempatan[$b->id] ?? 0)] ?? false)])
                                                              class="mt-1.5 flex items-center gap-1.5 rounded bg-[rgba(212,81,74,.1)] px-2.5 py-1.5 text-xs font-medium text-status-dirty" role="status">
                                                            Kamar ini menampung lebih sedikit tamu dari pesanan (maks {{ $b->roomType->teksKapasitas($mau) }})
                                                        </span>
                                                    @endif
                                                </x-staf.isian>
                                            </div>
                                        @endforeach
                                    </div>
                                    @unless ($early)
                                        <p class="m-0 mt-2 text-xs text-ink-500">Hanya kamar berstatus Siap yang bisa dipakai. Kamar yang belum siap perlu dibersihkan dulu oleh Housekeeping.</p>
                                    @endunless
                                </section>

                                <section aria-labelledby="ci-l3">
                                    {!! $langkah(3, 'KTP dan pembayaran', 'ci-l3') !!}
                                    <div class="mt-2.5 flex flex-col gap-3 pl-[34px]">
                                        <label class="flex min-h-10 items-center gap-2.5 text-[13px]">
                                            <input type="checkbox" wire:model.live="ktpDitahan" class="h-4 w-4 accent-brown-800">
                                            KTP tamu ditahan selama menginap
                                        </label>
                                        @if ($ktpDitahan)
                                            <x-staf.isian nama="nama_ktp" label="Nama sesuai KTP" bantuan="Boleh berbeda dari nama pemesan.">
                                                <input type="text" wire:model="namaKtp" maxlength="100" @class(['wt-input', 'is-invalid' => $errors->has('nama_ktp')])>
                                            </x-staf.isian>
                                        @endif
                                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-cream-100 px-3.5 py-2.5 text-[13px]" data-sisa-bayar>
                                            @if ($r->instansi())
                                                <span class="text-ink-500">Biaya menginap masuk tagihan instansi.</span>
                                            @elseif ($sisaR > 0)
                                                <span>Sisa bayar <span class="font-semibold tabular-nums text-ink-900">{{ $rp($sisaR) }}</span></span>
                                                @can('record-payment')
                                                    <a href="{{ route('staf.keuangan.nota', ['lihat' => $r->stayInvoice->id]) }}" class="text-[13px] font-semibold text-clay-600 hover:underline" data-catat-pembayaran>Catat pembayaran</a>
                                                @endcan
                                            @else
                                                <span class="text-ink-500">{{ $sisaR === null ? 'Nota belum dibuat.' : 'Pembayaran lunas.' }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </section>
                                @error('status')<p class="m-0 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </div>

                    <div class="sticky bottom-0 z-10 flex flex-none flex-wrap items-center gap-x-3 gap-y-2 rounded-b-xl border-t border-cream-300 bg-cream-50 px-5 pb-[max(12px,env(safe-area-inset-bottom))] pt-3 sm:px-6">
                        <span class="min-w-0 flex-[1_1_160px] text-[13px] font-semibold tabular-nums text-ink-900" x-text="ringkas" data-ringkas-kamar>{{ $barisR->count() }} kamar · {{ $dipilih->isNotEmpty() ? $dipilih->join(', ') : 'belum dipilih' }}</span>
                        <div class="flex flex-[1_1_auto] gap-2 sm:flex-none">
                            <button type="button" wire:click="close" class="h-11 flex-none rounded-lg border border-cream-300 bg-transparent px-5 text-[13px] text-brown-800 hover:bg-cream-200">Batal</button>
                            <button type="submit" @disabled(! $lengkap) :disabled="!lengkap" wire:loading.attr="disabled" wire:target="simpan" data-tombol-simpan
                                    class="h-11 flex-1 rounded-lg border-0 bg-clay-500 px-6 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:cursor-not-allowed disabled:opacity-60 sm:flex-none">
                                <span wire:loading.remove wire:target="simpan">Check-in sekarang</span><span wire:loading wire:target="simpan">Memproses…</span>
                            </button>
                        </div>
                    </div>
                </form>
            @else
                {{-- Panel sukses check-in: tautan layanan tamu (token reservasi) dikirim ke WhatsApp tamu atau disalin --}}
                <section aria-labelledby="judul-sukses-checkin" data-sukses-checkin x-init="$nextTick(() => $el.querySelector('[data-selesai]')?.focus())"
                         class="wt-card mx-auto flex w-full max-w-[560px] flex-col overflow-hidden rounded-xl">
                    <div class="px-5 py-6 sm:px-8">
                        <div class="flex flex-col items-center text-center">
                            <span class="flex h-14 w-14 items-center justify-center rounded-full bg-[rgba(92,158,103,.16)] text-status-available" aria-hidden="true"><x-staf.ikon nama="centang" ukuran="28" /></span>
                            <h2 id="judul-sukses-checkin" class="mb-0 mt-3 font-display text-[18px] font-extrabold text-ink-900">Check-in berhasil · {{ $sukses['kode'] }}</h2>
                            <div class="mt-0.5 text-[13px] text-ink-500">Kamar {{ implode(', ', $sukses['kamar']) }}</div>
                        </div>
                        <div class="mt-5 rounded-xl border border-cream-300 bg-cream-100 px-5 py-4" data-tautan-layanan>
                            <div class="text-[11px] font-bold uppercase tracking-[.12em] text-ink-500">Tautan layanan tamu</div>
                            <p class="m-0 mt-1 text-[13px] text-ink-900">{{ \App\Services\Notifikasi\NotifikasiReservasi::TEKS_TAUTAN_LAYANAN }}</p>
                            @if ($sukses['tautan'])
                                <div class="mt-2.5 flex items-center gap-2" x-data="{ disalin: false }">
                                    <input type="text" readonly value="{{ $sukses['tautan'] }}" aria-label="Tautan layanan tamu" class="wt-input h-10 min-w-0 flex-1 text-xs" @focus="$el.select()">
                                    <button type="button" class="wt-btn-sm h-10 flex-none" data-salin-tautan
                                            @click="navigator.clipboard?.writeText(@js($sukses['tautan'])).then(() => { disalin = true; setTimeout(() => disalin = false, 1800) })"
                                            x-text="disalin ? 'Tersalin' : 'Salin tautan'">Salin tautan</button>
                                </div>
                            @endif
                        </div>
                        @if ($sukses['praPesan'])
                            <p class="m-0 mt-3 rounded-lg bg-[rgba(232,172,69,.18)] px-3 py-2 text-[13px] font-semibold text-[#7A520C]" data-ringkas-prapesan>{{ $sukses['praPesan'] }}</p>
                        @endif
                        <div class="mt-5 flex flex-col gap-3">
                            @can('manage-reservations')
                                <form wire:submit="kirimTautanLayanan" novalidate class="flex flex-wrap items-end gap-2">
                                    <x-staf.isian nama="hpKode" label="WhatsApp tamu" class="min-w-0 flex-[1_1_200px]">
                                        <input type="tel" wire:model="hpKode" placeholder="{{ $sukses['instansi'] ? 'Nomor staf yang menginap' : '08xxxxxxxxxx' }}" autocomplete="off"
                                               @class(['wt-input', 'is-invalid' => $errors->has('hpKode')])>
                                    </x-staf.isian>
                                    <button type="submit" wire:loading.attr="disabled" wire:target="kirimTautanLayanan" class="h-10 rounded-lg border-0 bg-clay-500 px-4 text-[13px] font-semibold text-cream-50 hover:bg-clay-600 disabled:opacity-70">Kirim ke WhatsApp tamu</button>
                                </form>
                                @if ($sukses['instansi'])
                                    <p class="m-0 text-xs text-ink-500">Reservasi instansi: isi nomor staf yang menginap. Data narahubung tidak berubah.</p>
                                @endif
                            @endcan
                        </div>
                    </div>
                    <div class="flex flex-none justify-end border-t border-cream-300 px-5 pb-[max(12px,env(safe-area-inset-bottom))] pt-3 sm:px-8">
                        <button type="button" wire:click="tutupSukses" data-selesai class="h-11 w-full rounded-lg border-0 bg-brown-800 px-6 font-display text-[13px] font-bold text-cream-50 hover:bg-brown-900 sm:w-auto">Selesai</button>
                    </div>
                </section>
            @endif
        </div>
    @else
    {{-- Ringkasan sekaligus saringan; di kanan jumlah tamu yang sudah check-in hari ini --}}
    <div class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-2.5">
        @if ($sedangCari)
            <h2 class="m-0 text-[13px] font-semibold uppercase tracking-[.08em] text-ink-500" data-hasil-pencarian>Hasil pencarian</h2>
        @else
            {{-- Tab (tersimpan di ?tab=); di layar kecil bisa digeser mendatar --}}
            <div class="wt-geser -mx-4 flex min-w-0 max-w-[calc(100%+2rem)] flex-nowrap gap-1.5 overflow-x-auto scroll-px-4 px-4 sm:mx-0 sm:max-w-full sm:flex-wrap sm:px-0" role="group" aria-label="Saring reservasi">
                @foreach (CheckIn::SARINGAN as $kunci => $label)
                    <button type="button" wire:click="$set('saring', '{{ $kunci }}')" aria-pressed="{{ $saringAktif === $kunci ? 'true' : 'false' }}" data-chip-saring="{{ $kunci }}"
                            @class(['inline-flex h-9 flex-none items-center whitespace-nowrap rounded-full border px-3.5 text-[13px] font-semibold tabular-nums transition pointer-coarse:h-10',
                                'border-brown-800 bg-brown-800 text-cream-50' => $saringAktif === $kunci,
                                'border-cream-300 bg-cream-50 text-brown-800 hover:bg-cream-200' => $saringAktif !== $kunci])>
                        {{ $label }} ({{ $jumlah[$kunci] }})
                    </button>
                @endforeach
            </div>
        @endif
        <a href="{{ route('staf.reservasi', ['status' => 'checked_in']) }}" class="ml-auto whitespace-nowrap text-[13px] text-ink-500 hover:text-ink-900" data-sudah-checkin>
            Sudah check-in hari ini: <span class="font-bold tabular-nums text-ink-900">{{ $sudahMasuk }}</span>
        </a>
    </div>
    <div class="mb-4 flex flex-wrap items-start gap-3">
        {{-- Kolom cari juga menerima kode bukti instansi (CheckIn::updatedCari) --}}
        <div class="min-w-0 flex-[1_1_260px] sm:max-w-[400px]">
            <label class="relative block">
                <span class="sr-only">Cari reservasi</span>
                <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
                <input type="search" wire:model.live.debounce.400ms="cari" placeholder="Cari kode reservasi, nama, nomor HP, atau kode bukti" autocomplete="off" spellcheck="false"
                       aria-describedby="keterangan-cari" @class(['wt-input pl-9', 'is-invalid' => $errors->has('cari')])>
            </label>
            <p class="m-0 mt-1 text-[11px] text-ink-500" data-cakupan-cari>Pencarian mencakup semua tanggal</p>
            <div id="keterangan-cari" aria-live="polite">
                @error('cari')
                    <p class="m-0 mt-1.5 text-xs font-medium text-status-dirty" data-galat-cari>{{ $message }}</p>
                @enderror
                @if ($cocokBukti)
                    <p class="m-0 mt-1.5 flex items-center gap-1 text-xs font-medium text-status-available" data-cocok-bukti>
                        <x-staf.ikon nama="centang" ukuran="12" /> Kode bukti cocok dengan {{ $cocokBukti }}
                    </p>
                @endif
            </div>
        </div>
        <span class="flex min-h-10 items-center text-[13px] text-ink-500">{{ today()->translatedFormat('l, j F Y') }}</span>
        <span wire:poll.60s class="ml-auto flex min-h-10 items-center text-[12px] text-ink-500">Diperbarui {{ now()->format('H.i') }} WITA</span>
    </div>

    @if ($masaEarly)
        <p class="mb-4 flex items-center gap-2 rounded-lg bg-[rgba(232,172,69,.14)] px-3.5 py-2 text-[13px] text-[#7A520C]" data-banner-early>
            <x-staf.ikon nama="jam" ukuran="16" /> Sebelum {{ $jamCheckIn }}: early check-in hanya untuk kamar Siap.
        </p>
    @endif

    @if ($belum)
        <div class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-3 rounded-xl border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-4 py-3" role="alert" data-belum-tanggal>
            <p class="m-0 min-w-0 flex-[1_1_320px] text-[13px] leading-snug text-[#7A520C]">
                Reservasi ini untuk tanggal {{ $belum->masuk()->translatedFormat('l, j F Y') }}. Bila tamu ingin masuk hari ini, ubah tanggal masuk terlebih dahulu; malam tambahan akan masuk tagihan.
            </p>
            @if ($bolehKelola)
                <a href="{{ CheckIn::urlUbahKeHariIni($belum) }}" class="inline-flex h-10 flex-none items-center rounded-lg border border-brown-800 bg-white px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-100 hover:no-underline" data-tombol-ubah-hari-ini>Ubah tanggal masuk ke hari ini</a>
            @endif
        </div>
    @endif


    @if ($daftar->isEmpty())
        <div class="wt-card rounded-xl px-6 py-12 text-center text-sm text-ink-500" data-daftar-kosong>
            @if ($sedangCari)
                Tidak ada reservasi yang menunggu check-in dengan kata kunci itu.
            @elseif ($saringAktif === 'hari-ini')
                <p class="m-0">Belum ada tamu yang dijadwalkan tiba hari ini.</p>
                @if ($jumlah['terlambat'] || $jumlah['mendatang'])
                    <p class="m-0 mt-2 flex flex-wrap justify-center gap-x-4 gap-y-1 text-[13px]">
                        @if ($jumlah['terlambat'])
                            <button type="button" wire:click="$set('saring', 'terlambat')" class="border-0 bg-transparent p-0 font-semibold text-clay-600 hover:underline" data-tautan-tab="terlambat">Terlambat ({{ $jumlah['terlambat'] }})</button>
                        @endif
                        @if ($jumlah['mendatang'])
                            <button type="button" wire:click="$set('saring', 'mendatang')" class="border-0 bg-transparent p-0 font-semibold text-clay-600 hover:underline" data-tautan-tab="mendatang">Mendatang ({{ $jumlah['mendatang'] }})</button>
                        @endif
                    </p>
                @endif
            @elseif ($saringAktif === 'mendatang')
                Belum ada reservasi yang akan datang.
            @elseif ($saringAktif !== 'semua')
                Tidak ada reservasi di saringan {{ CheckIn::SARINGAN[$saringAktif] }}.
                <button type="button" wire:click="$set('saring', 'semua')" class="border-0 bg-transparent p-0 text-sm font-semibold text-clay-600 hover:underline">Tampilkan semua</button>
            @else
                Tidak ada reservasi yang menunggu check-in hari ini.
            @endif
        </div>
    @else
        @php
            // Tab Mendatang: dikelompokkan per tanggal kedatangan ("BESOK · SENIN, 9 NOVEMBER")
            $perTanggal = ! $sedangCari && $saringAktif === 'mendatang'
                ? $daftar->groupBy(fn ($x) => $x->masuk()->toDateString())
                : collect(['' => $daftar]);
        @endphp
        @foreach ($perTanggal as $tgl => $isiTanggal)
        @if ($tgl !== '')
            @php $t = \Illuminate\Support\Carbon::parse($tgl); @endphp
            <h3 class="mb-2 mt-5 text-[12px] font-bold uppercase tracking-[.08em] text-ink-500 first:mt-0" data-judul-tanggal>
                {{ mb_strtoupper(($t->isTomorrow() ? 'Besok · ' : '').$t->translatedFormat($t->year === today()->year ? 'l, j F' : 'l, j F Y')) }}
            </h3>
        @endif
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3" data-daftar-checkin>
            @foreach ($isiTanggal as $x)
                @php
                    $baris = $x->rooms->where('status', 'booked');
                    $mendatang = CheckIn::mendatang($x);
                    $terlambat = CheckIn::terlambat($x);
                    $mi = $malamIni[$x->id] ?? null;
                    $instansi = $x->instansi();
                    $terverifikasi = $instansi && $buktiUntuk === $x->id;
                    // Reservasi instansi langsung (dibuat Manager): check-in tanpa kode bukti
                    $langsung = $instansi && $x->instansiLangsung();
                    $nomor = $baris->map(fn ($b) => $b->room?->room_number)->filter()->values();
                    $tipeKamar = $baris->map(fn ($b) => $b->roomType->name.($b->room ? ' · '.$b->room->bedTypeLabel() : ''))->unique()->join(', ');
                    $sisa = $sisaNota($x->stayInvoice);
                    $catatanTamu = $x->catatanTamu(tanpaInstansi: false);
                    $bagiTamu = $x->catatanPembagian();
                    $jumlahCatatan = ($catatanTamu !== '' ? 1 : 0) + ($bagiTamu ? 1 : 0);
                @endphp
                <article wire:key="ci-{{ $x->id }}" data-kartu-checkin="{{ $x->reservation_code }}"
                         @if ($sorot !== '' && $sorot === $x->reservation_code)
                             data-disorot x-data="{ sorot: true }" x-init="$el.scrollIntoView({ block: 'center', behavior: 'smooth' }); setTimeout(() => sorot = false, 4000)"
                             :class="sorot && 'ring-2 ring-clay-500 ring-offset-2 ring-offset-cream-100'"
                         @endif
                         @class(['flex min-w-0 flex-col rounded-xl border border-cream-300 bg-cream-50 p-4 transition-shadow',
                             'border-l-4 border-l-[rgba(212,81,74,.55)]' => $terlambat,
                             'border-l-4 border-l-[rgba(108,149,196,.65)]' => ! $terlambat && $instansi])>
                    <div class="flex items-start gap-2">
                        <div class="flex min-w-0 flex-1 flex-wrap items-center gap-1.5">
                            <span class="mr-0.5 font-display text-[15px] font-extrabold tabular-nums">{{ $x->reservation_code }}</span>
                            @if ($mendatang)
                                <span class="wt-lencana bg-cream-200 text-ink-900" data-lencana-mendatang>Datang {{ $x->masuk()->isTomorrow() ? 'besok' : $x->masuk()->translatedFormat('j M') }}</span>
                            @elseif ($terlambat)
                                <span class="wt-lencana bg-[rgba(212,81,74,.12)] text-status-dirty">Datang {{ $x->masuk()->translatedFormat('j M') }}</span>
                            @else
                                <span class="wt-lencana bg-[rgba(108,149,196,.16)] text-[#3F6D9E]">Hari ini</span>
                            @endif
                            @if ($instansi)
                                <span class="wt-lencana bg-[rgba(108,149,196,.16)] text-[#3F6D9E]">Instansi</span>
                            @endif
                            @if ($masaEarly && ! $terlambat && ! $mendatang)
                                <span class="wt-lencana bg-[rgba(232,172,69,.18)] text-[#7A520C]" data-kartu-early>Early</span>
                            @endif
                            @if ($terverifikasi)
                                <span class="wt-lencana inline-flex items-center gap-1 bg-[rgba(92,158,103,.16)] text-status-available" data-bukti-terverifikasi>
                                    <x-staf.ikon nama="centang" ukuran="11" /> Bukti terverifikasi
                                </span>
                            @endif
                        </div>
                        {{-- Aksi lain: tamu datang terlambat dan detail reservasi --}}
                        <div x-data="{ buka: false }" class="relative flex-none" @click.outside="buka = false" @keydown.escape.stop="buka = false">
                            <button type="button" @click="buka = !buka" :aria-expanded="buka" aria-haspopup="menu" aria-label="Aksi lain {{ $x->reservation_code }}"
                                    class="-mr-1.5 -mt-1 flex h-9 w-9 items-center justify-center rounded-md border-0 bg-transparent text-ink-500 hover:bg-cream-200 hover:text-ink-900 pointer-coarse:h-10 pointer-coarse:w-10">
                                <x-staf.ikon nama="lainnya" ukuran="18" />
                            </button>
                            <div x-show="buka" x-cloak role="menu" class="absolute right-0 top-[calc(100%+4px)] z-20 w-52 rounded-lg border border-cream-300 bg-cream-50 p-1 shadow-wt-lg">
                                @if ($bolehKelola)
                                    <button type="button" role="menuitem" wire:click="mulaiTerlambat({{ $x->id }})" @click="buka = false" data-tombol-terlambat
                                            class="flex min-h-10 w-full items-center rounded-md border-0 bg-transparent px-3 text-left text-[13px] text-ink-900 hover:bg-cream-200">Tamu datang terlambat</button>
                                @endif
                                <a role="menuitem" href="{{ route('staf.reservasi.detail', ['kode' => $x->reservation_code]) }}"
                                   class="flex min-h-10 items-center rounded-md px-3 text-[13px] text-ink-900 hover:bg-cream-200 hover:no-underline">Lihat reservasi</a>
                            </div>
                        </div>
                    </div>

                    <div class="mt-2 truncate text-[17px] font-bold leading-snug text-ink-900">{{ $x->customer?->full_name }}</div>
                    <div class="truncate text-[12px] text-ink-500">{{ $x->institution?->name ?? IzinCekPesanan::samarkan($x->customer?->phone) }}</div>
                    @if ($batasNs = $x->batasNoShow())
                        <div class="mt-0.5 text-[11px] text-ink-500" data-batas-noshow>Batas no-show {{ $batasNs->format('H.i') }} {{ $batasNs->isToday() ? 'hari ini' : ($batasNs->isTomorrow() ? 'besok' : $batasNs->locale('id')->translatedFormat('j M')) }}</div>
                    @endif
                    @if ($lencanaTerlambat = ReservasiService::lencanaTerlambat($x))
                        <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12px]">
                            <span class="wt-lencana bg-[rgba(232,172,69,.18)] text-[#7A520C]" data-lencana-terlambat>{{ $lencanaTerlambat }}</span>
                            @if ($catatanTelat = $x->datangTerlambat()['catatan'])<span class="min-w-0 italic text-ink-500">{{ $catatanTelat }}</span>@endif
                        </div>
                    @endif

                    <dl class="m-0 mt-3 grid grid-cols-2 gap-x-3 gap-y-2.5 rounded-lg bg-cream-100 p-3 text-[13px]">
                        <div class="min-w-0">
                            <dt class="text-[11px] font-semibold uppercase tracking-[.08em] text-ink-500">Menginap</dt>
                            <dd class="m-0 mt-0.5 font-semibold text-ink-900">{{ $menginap($x) }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[11px] font-semibold uppercase tracking-[.08em] text-ink-500">Kamar</dt>
                            <dd class="m-0 mt-0.5 font-semibold tabular-nums text-ink-900">
                                @if ($nomor->isEmpty())
                                    Belum ditetapkan
                                @else
                                    {{-- Paling banyak 4 nomor; sisanya diringkas supaya kartu rombongan tidak memanjang --}}
                                    {{ $baris->count() }} kamar · {{ $nomor->take(4)->join(', ') }}{{ $nomor->count() > 4 ? ' +'.($nomor->count() - 4) : '' }}{{ $nomor->count() < $baris->count() ? ' · '.($baris->count() - $nomor->count()).' belum' : '' }}
                                @endif
                            </dd>
                            <dd class="m-0 line-clamp-2 text-[11px] leading-snug text-ink-500" title="{{ $tipeKamar }}">{{ $tipeKamar }}</dd>
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[11px] font-semibold uppercase tracking-[.08em] text-ink-500">Tamu dipesan</dt>
                            <dd class="m-0 mt-0.5 font-semibold text-ink-900">{{ $tamuDipesan($x) }}</dd>
                            @foreach ($baris as $b)
                                @if ($t = TambahanKamar::teks($b))<dd class="m-0 text-[11px] font-medium leading-snug text-clay-600" data-tambahan-checkin>+ {{ $t }}</dd>@endif
                            @endforeach
                        </div>
                        <div class="min-w-0">
                            <dt class="text-[11px] font-semibold uppercase tracking-[.08em] text-ink-500">Pembayaran</dt>
                            <dd class="m-0 mt-1" data-bayar-kartu>
                                @if ($instansi)
                                    <span class="wt-lencana bg-[rgba(108,149,196,.16)] text-[#3F6D9E]">Tagihan instansi</span>
                                @elseif ($sisa === null)
                                    <span class="text-ink-500">Belum ada nota</span>
                                @elseif ($sisa <= 0)
                                    <span class="wt-lencana bg-[rgba(92,158,103,.16)] text-status-available">Lunas</span>
                                @else
                                    <span class="wt-lencana bg-[rgba(232,172,69,.2)] tabular-nums text-[#7A520C]">Sisa {{ $rp($sisa) }}</span>
                                @endif
                            </dd>
                        </div>
                        @if ($mi)
                            <div class="col-span-2 min-w-0 border-t border-cream-300 pt-2.5" data-kamar-malam-ini="{{ $mi['keadaan'] }}">
                                <dt class="text-[11px] font-semibold uppercase tracking-[.08em] text-ink-500">Kamar malam ini</dt>
                                @foreach ($mi['kamar'] as $km)
                                    <dd @class(['m-0 mt-0.5 font-semibold tabular-nums',
                                            'text-status-available' => $km['keadaan'] === 'kosong',
                                            'text-clay-600' => $km['keadaan'] === 'terisi',
                                            'text-status-dirty' => $km['keadaan'] === 'penuh'])>
                                        {{ $km['teks'] }}@if ($km['ket'])<span class="ml-1 text-[11px] font-normal text-ink-500">· {{ $km['ket'] }}</span>@endif
                                    </dd>
                                @endforeach
                            </div>
                        @endif
                    </dl>

                    @if ($jumlahCatatan)
                        <div x-data="{ buka: false }" class="mt-2">
                            <button type="button" @click="buka = !buka" :aria-expanded="buka" class="inline-flex min-h-8 items-center gap-1 border-0 bg-transparent p-0 text-xs font-semibold text-clay-600 hover:underline">
                                Catatan ({{ $jumlahCatatan }})
                                <svg class="transition-transform" :class="buka && 'rotate-180'" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                            </button>
                            <div x-show="buka" x-cloak class="mt-1 flex flex-col gap-1 rounded-lg border border-cream-300 px-3 py-2 text-[12px] text-ink-900">
                                @if ($bagiTamu)<div data-pembagian-tamu>Pembagian tamu: {{ $bagiTamu }}</div>@endif
                                @if ($catatanTamu !== '')<div class="italic">“{{ $catatanTamu }}”</div>@endif
                            </div>
                        </div>
                    @endif

                    @if ($bolehKelola)
                        <div class="mt-auto pt-3">
                            @php $bisaUbah = $mendatang && (! $instansi || $langsung || $terverifikasi); @endphp
                            @if ($bisaUbah)
                                {{-- Belum tanggalnya: ubah tanggal masuk ke hari ini lewat Ubah reservasi, lalu check-in --}}
                                <a href="{{ CheckIn::urlUbahKeHariIni($x) }}" data-tombol-ubah-hari-ini
                                   class="flex h-11 w-full items-center justify-center rounded-lg border border-brown-800 bg-white text-[13px] font-semibold text-brown-800 hover:bg-cream-100 hover:no-underline">Ubah tanggal masuk ke hari ini</a>
                                @if ($mi)
                                    <p @class(['m-0 mt-1.5 text-center text-[11.5px] leading-snug', 'text-ink-500' => $mi['keadaan'] === 'kosong', 'text-clay-600' => $mi['keadaan'] === 'terisi', 'text-status-dirty' => $mi['keadaan'] === 'penuh']) data-pratinjau-ubah>{{ $mi['pratinjau'] }}</p>
                                @endif
                            @elseif ($instansi && ! $langsung && ! $terverifikasi && $verifikasiUntuk === $x->id)
                                {{-- Mode verifikasi (satu kartu): kode bukti yang ditunjukkan tamu; Enter = Verifikasi, Esc = Batal --}}
                                <form wire:submit="verifikasi" novalidate data-isian-bukti
                                      x-data="{ rapikan(v) { v = v.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 8); return v.length > 4 ? v.slice(0, 4) + '-' + v.slice(4) : v; } }"
                                      x-init="$el.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); $nextTick(() => $refs.kode.focus())">
                                    <label for="kode-bukti-{{ $x->id }}" class="wt-field-label mb-1.5 block">Kode bukti</label>
                                    <input id="kode-bukti-{{ $x->id }}" type="text" wire:model="kodeBukti" x-ref="kode" maxlength="9" placeholder="XXXX-XXXX"
                                           inputmode="text" autocomplete="off" autocapitalize="characters" spellcheck="false"
                                           x-on:input="$el.value = rapikan($el.value); $wire.kodeBukti = $el.value" x-on:keydown.escape.prevent.stop="$wire.batalVerifikasi()"
                                           aria-describedby="galat-bukti-{{ $x->id }}" @error('kodeBukti') aria-invalid="true" @enderror
                                           @class(['wt-input h-11 font-semibold uppercase tabular-nums tracking-[.12em] placeholder:font-normal placeholder:tracking-[.12em]', 'is-invalid' => $errors->has('kodeBukti')])>
                                    @error('kodeBukti')
                                        <p id="galat-bukti-{{ $x->id }}" class="m-0 mt-1.5 text-xs font-medium text-status-dirty" role="alert" data-galat-bukti>{{ $message }}</p>
                                    @enderror
                                    <div class="mt-2.5 grid grid-cols-2 gap-2">
                                        <button type="button" wire:click="batalVerifikasi"
                                                class="h-11 rounded-lg border border-cream-300 bg-transparent text-[13px] font-semibold text-brown-800 hover:bg-cream-200">Batal</button>
                                        <button type="submit" wire:loading.attr="disabled" wire:target="verifikasi" data-kirim-bukti
                                                class="h-11 rounded-lg border-0 bg-brown-800 font-display text-[13px] font-bold text-cream-50 hover:bg-brown-900 disabled:opacity-70">Verifikasi</button>
                                    </div>
                                </form>
                            @elseif ($instansi && ! $langsung && ! $terverifikasi)
                                {{-- Reservasi instansi: check-in hanya setelah bukti pemesanan dari PIC diverifikasi --}}
                                <button type="button" wire:click="mulaiVerifikasi({{ $x->id }})" data-tombol-verifikasi
                                        class="h-11 w-full rounded-lg border-0 bg-brown-800 font-display text-[13px] font-bold text-cream-50 hover:bg-brown-900">Verifikasi bukti</button>
                                @if ($mendatang)
                                    <p class="m-0 mt-1.5 text-center text-[11.5px] leading-snug text-ink-500">Setelah kode bukti benar, tanggal masuk bisa diubah ke hari ini</p>
                                @endif
                            @else
                                @if ($langsung)
                                    {{-- Pengganti tombol Verifikasi bukti: penanggung jawab hadir, reservasi dibuat Manager --}}
                                    <div class="mb-2 flex items-center justify-center gap-1.5 text-[12px] font-semibold text-[#3F6D9E]" data-instansi-langsung>
                                        <x-staf.ikon nama="centang" ukuran="12" />Instansi · langsung
                                    </div>
                                @endif
                                <button type="button" wire:click="open({{ $x->id }})" data-tombol-checkin
                                        class="h-11 w-full rounded-lg border-0 bg-clay-500 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600">Check-in</button>
                            @endif
                        </div>
                    @endif
                </article>
            @endforeach
        </div>
        @endforeach
        @if ($adaLagi)
            <div class="mt-4 flex justify-center">
                <button type="button" wire:click="muatLagi" wire:loading.attr="disabled" wire:target="muatLagi" data-muat-lagi
                        class="inline-flex h-11 items-center rounded-lg border border-cream-300 bg-cream-50 px-5 text-[13px] font-semibold text-brown-800 hover:bg-cream-200 disabled:opacity-60">
                    <span wire:loading.remove wire:target="muatLagi">Muat lebih banyak ({{ $jumlah['mendatang'] - $daftar->count() }} lagi)</span>
                    <span wire:loading wire:target="muatLagi">Memuat…</span>
                </button>
            </div>
        @endif
    @endif

    {{-- Tamu datang terlambat: perkiraan tiba, tanggal menginap tetap --}}
    @if ($rt)
        <div class="wt-modal fixed inset-0 z-[340] flex items-center justify-center p-4" x-on:keydown.escape.window="$wire.tutupTerlambat()">
            <div wire:click="tutupTerlambat" class="absolute inset-0 bg-[rgba(62,42,28,.44)]"></div>
            <form wire:submit="simpanTerlambat" role="dialog" aria-modal="true" aria-labelledby="telat-judul" novalidate
                  class="wt-dialog relative flex max-h-[92dvh] w-[480px] max-w-full animate-wt-fade flex-col overflow-hidden rounded-md border border-cream-300 bg-cream-50 shadow-wt-lg">
                <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-6 py-4">
                    <div class="min-w-0 flex-1">
                        <div id="telat-judul" class="font-display text-[17px] font-extrabold uppercase tracking-[.04em]">Tamu datang terlambat</div>
                        <div class="mt-0.5 text-[13px] text-ink-500">{{ $rt->reservation_code }} · {{ $rt->customer?->full_name }} · {{ ReservasiService::rentang($rt->masuk(), $rt->keluar()) }}</div>
                    </div>
                    <button type="button" wire:click="tutupTerlambat" class="flex h-8 w-8 pointer-coarse:h-11 pointer-coarse:w-11 flex-none items-center justify-center rounded border border-cream-300 bg-transparent text-brown-800 hover:bg-cream-200" aria-label="Tutup">
                        <x-staf.ikon nama="tutup" ukuran="16" />
                    </button>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto px-6 py-5">
                    @include('livewire.staf.partials.form-datang-terlambat', ['r' => $rt])
                </div>
                <div class="flex flex-none gap-2 border-t border-cream-300 px-6 py-4">
                    <button type="submit" wire:loading.attr="disabled" wire:target="simpanTerlambat" class="h-11 flex-1 rounded border-0 bg-clay-500 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-70">Simpan perkiraan tiba</button>
                    <button type="button" wire:click="tutupTerlambat" class="h-11 rounded border border-cream-300 bg-transparent px-5 text-[13px] text-brown-800 hover:bg-cream-200">Batal</button>
                </div>
            </form>
        </div>
    @endif
    @endif
</div>
