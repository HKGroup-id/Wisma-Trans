@php
    use App\Models\Institution;
    use App\Models\Reservation;
    use App\Models\Room;
    use App\Services\Reservasi\ReservasiService;
    use Illuminate\Support\Arr;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $galat = fn ($f) => $errors->has($f) ? 'is-invalid' : '';
@endphp

<div>
    {{-- Saat meninjau untuk disetujui, daftar disembunyikan dan tinjauan tampil sebagai panel di halaman (bukan modal) --}}
    @unless (($r && $mode === 'setuju') || $langsung)
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="wt-geser inline-flex max-w-full rounded-lg border border-cream-300 bg-cream-50 p-0.5" role="tablist" aria-label="Saring pengajuan">
            @foreach (['menunggu' => 'Menunggu ('.$jumlahMenunggu.')', 'diputuskan' => 'Sudah terkonfirmasi'] as $v => $l)
                <button type="button" wire:click="$set('tab', '{{ $v }}')" role="tab" aria-selected="{{ $tab === $v ? 'true' : 'false' }}"
                        @class(['h-8 rounded-md border-0 px-3.5 text-[13px] font-semibold transition-colors',
                            'bg-brown-800 text-cream-50' => $tab === $v, 'bg-transparent text-ink-500 hover:text-ink-900' => $tab !== $v])>{{ $l }}</button>
            @endforeach
        </div>
        <div class="ml-auto flex flex-wrap items-center gap-2">
            <x-staf.pantau :jalan="$pantauJalan" class="text-[12px] text-ink-500" />
            {{-- Isi pengajuan atas nama instansi: hanya Manager (FO tidak melihat tombol ini) --}}
            @if ($bolehPutuskan)
                <a href="{{ route('instansi') }}" target="_blank" rel="noopener" class="wt-btn-sm hover:no-underline">Isi pengajuan untuk instansi</a>
            @endif
            {{-- Rombongan datang langsung tanpa pengajuan: hanya Manager (pengajuan dan persetujuan sekaligus) --}}
            @if ($bolehPutuskan)
                <button type="button" wire:click="bukaLangsung" class="inline-flex h-9 items-center gap-1.5 rounded border-0 bg-clay-500 px-4 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600" data-tombol-instansi-langsung>
                    <x-staf.ikon nama="tambah" ukuran="15" />Reservasi instansi langsung
                </button>
            @endif
        </div>
    </div>
    {{-- Baris saringan: cari (kedua tab), status (tab Sudah terkonfirmasi), rentang tanggal menginap --}}
    @php $adaSaringan = trim($cari) !== '' || ($tab === 'diputuskan' && $status !== '') || $dari !== '' || $sampai !== ''; @endphp
    <div class="mb-4 flex flex-wrap items-center gap-3" data-saringan-pengajuan>
        <label class="relative block min-w-0 flex-[1_1_240px] sm:max-w-[320px]">
            <span class="sr-only">Cari pengajuan</span>
            <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
            <input type="search" wire:model.live.debounce.400ms="cari" maxlength="100" placeholder="Kode, instansi, nama, atau HP" class="wt-input pl-9" data-cari-pengajuan>
        </label>
        @if ($tab === 'diputuskan')
            <x-staf.pilih model="$wire.status" x-on:change="$wire.$commit()" label="Saring status" class="w-[210px]" :nilai="$status"
                          :pilihan="['' => 'Semua status'] + Arr::except(Reservation::STATUS, ['waiting_approval'])" />
        @endif
        <div wire:ignore x-data="rentangTanggal({ wire: true })" class="relative w-[240px]" data-rentang-tanggal>
            <input type="hidden" x-ref="dari" value="{{ $dari }}">
            <input type="hidden" x-ref="sampai" value="{{ $sampai }}">
            <svg class="pointer-events-none absolute left-3 top-1/2 z-[1] -translate-y-1/2 text-clay-600" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4.5" width="18" height="16.5" rx="2"/><path d="M3 9.5h18M8 2.5v4M16 2.5v4"/></svg>
            <input type="text" x-ref="tampil" placeholder="Semua tanggal menginap" aria-label="Rentang tanggal menginap" autocomplete="off" class="wt-input pl-9 pr-8 tabular-nums">
            <button type="button" x-show="$refs.dari.value || $refs.sampai.value" x-cloak @click="kosongkan()" class="absolute right-2 top-1/2 flex h-6 w-6 -translate-y-1/2 items-center justify-center rounded border-0 bg-transparent text-ink-500 hover:text-ink-900" aria-label="Kosongkan rentang tanggal">
                <x-staf.ikon nama="tutup" ukuran="14" />
            </button>
        </div>
        @if ($adaSaringan)
            <button type="button" wire:click="resetSaringan" x-on:click="$root.querySelector('[data-rentang-tanggal]')?._x_dataStack?.[0]?.fp?.clear()" class="wt-sentuh border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline" data-reset-saringan>Reset</button>
        @endif
    </div>

    @if ($daftar->isEmpty())
        <div class="wt-card px-6 py-12 text-center text-sm text-ink-500">{{ $adaSaringan ? 'Tidak ada pengajuan yang cocok dengan pencarian atau saringan.' : ($tab === 'menunggu' ? 'Tidak ada pengajuan yang menunggu.' : 'Belum ada pengajuan yang terkonfirmasi.') }}</div>
    @else
        <div class="grid gap-3 lg:grid-cols-2">
            @foreach ($daftar as $x)
                @php $q = $x->request; $instansiTulis = preg_match('/^Instansi: (.+)$/m', (string) $x->special_request, $mm) ? trim($mm[1]) : null; @endphp
                <div wire:key="aju-{{ $x->id }}" class="wt-card flex flex-col p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-display text-[15px] font-extrabold tabular-nums">{{ $x->reservation_code }}</span>
                                <x-staf.status-reservasi :status="$x->status" />
                                @if ($x->booking_channel === 'walk_in')<span class="wt-lencana wt-lencana-netral" data-lencana-langsung>Langsung</span>@endif
                            </div>
                            {{-- Belum tertaut: nama tulisan pemohon (Manager mencocokkannya saat menyetujui), bukan instansi narahubungnya --}}
                            <div class="mt-0.5 text-[13px] font-semibold">{{ $x->institution?->name ?? $instansiTulis ?? $x->customer?->institution?->name ?? 'Instansi belum ditetapkan' }}
                                @if (! $x->institution && $instansiTulis)<span class="wt-lencana wt-lencana-netral ml-1">belum tertaut</span>@endif
                            </div>
                            <div class="text-[12px] text-ink-500">{{ $x->customer?->full_name }} · {{ $x->customer?->phone }}</div>
                            @include('livewire.staf.partials.info-instansi', ['i' => $info[$x->id]])
                        </div>
                        <div class="text-right text-[12px] text-ink-500">Diajukan<br>{{ $x->created_at->translatedFormat('j M, H.i') }}
                            {{-- Menunggu persetujuan: lama menunggu; lewat ReservasiService::JAM_PROSES_PENGAJUAN jam lencana merah --}}
                            @if ($x->status === 'waiting_approval')
                                <div class="mt-1 font-semibold text-ink-900" data-lama-menunggu>{{ ReservasiService::teksLamaMenunggu($x) }}</div>
                            @endif
                        </div>
                    </div>
                    @php $peserta = $x->pesertaInstansi(); @endphp
                    <dl @class(['m-0 mt-3 grid gap-3 rounded bg-cream-100 px-3 py-2.5 text-[13px]', 'grid-cols-3' => ! $peserta, 'grid-cols-2 sm:grid-cols-4' => $peserta])>
                        <div><dt class="text-[11px] text-ink-500">Tanggal</dt><dd class="m-0 font-semibold">{{ ReservasiService::rentang($q->check_in_date, $q->check_out_date) }}</dd></div>
                        <div><dt class="text-[11px] text-ink-500">Malam</dt><dd class="m-0 font-semibold">{{ $q->malam() }}</dd></div>
                        <div><dt class="text-[11px] text-ink-500">Kamar diajukan</dt><dd class="m-0 font-semibold">{{ $q->room_count }}</dd></div>
                        @if ($peserta)<div data-peserta-instansi><dt class="text-[11px] text-ink-500">Jumlah tamu</dt><dd class="m-0 font-semibold">{{ $peserta }} orang</dd></div>@endif
                    </dl>
                    {{-- Menunggu persetujuan: tanggal masuk sudah lewat (Setujui ditolak server), atau lewat batas proses 24 jam --}}
                    @if ($x->status === 'waiting_approval' && ReservasiService::pengajuanLewatTanggal($x))
                        <p class="m-0 mt-2 rounded border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-3 py-2 text-[13px] text-status-dirty" role="alert" data-lewat-tanggal>{{ ReservasiService::pesanLewatTanggal($x) }}</p>
                    @elseif ($x->status === 'waiting_approval' && ReservasiService::pengajuanLewatBatasProses($x))
                        <p class="m-0 mt-2 rounded border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-3 py-2 text-[13px] text-status-dirty" data-lewat-batas-proses>{{ \App\Support\KetentuanReservasi::pengajuanLewat() }}</p>
                    @endif
                    {{-- Disetujui, menunggu uang muka: nominal dan sisa waktu bayar (lewat batas dibatalkan otomatis) --}}
                    @if ($x->status === 'pending_payment' && $x->dp_due_at)
                        <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 rounded border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3 py-2 text-[13px] text-[#7A520C]" data-menunggu-uang-muka>
                            <span class="font-semibold">Uang muka {{ $rp($x->dp_amount_required) }}</span>
                            @if ($ketDp = \App\Services\Reservasi\ReservasiService::keteranganUangMukaInstansi($x))
                                <span data-keterangan-uang-muka>· {{ $ketDp }}</span>
                            @endif
                            <span>· bayar sebelum {{ $x->dp_due_at->translatedFormat('j M, H.i') }} WITA</span>
                            <span class="font-semibold" data-sisa-waktu-bayar>· {{ $x->dp_due_at->isPast() ? 'lewat batas, segera dibatalkan' : 'sisa '.now()->diffForHumans($x->dp_due_at, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2]) }}</span>
                        </div>
                    @endif
                    {{-- Kamar yang ditetapkan saat persetujuan lalu masuk perbaikan: Manager menggantinya di Detail reservasi --}}
                    @foreach ($perluPengganti[$x->id] ?? [] as $bp)
                        <div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 rounded border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-3 py-2 text-[13px]" data-perlu-pengganti>
                            <span class="wt-lencana bg-[rgba(212,81,74,.12)] text-status-dirty">Perlu kamar pengganti</span>
                            <span>Kamar {{ $bp['nomor'] }} diperbaiki</span>
                            @if ($bolehPutuskan)
                                <a href="{{ route('staf.reservasi.detail', ['kode' => $x->reservation_code, 'ganti' => $bp['id']]) }}" wire:navigate class="ml-auto font-semibold text-clay-600 hover:underline" data-tautan-ganti-kamar>Ganti kamar</a>
                            @endif
                        </div>
                    @endforeach
                    @if ($q->event_name)<div class="mt-2 text-[13px]"><span class="text-ink-500">Kegiatan:</span> {{ $q->event_name }}</div>@endif
                    @php $cat = $x->catatanTamu(); @endphp
                    @if ($cat !== '')<div class="mt-1 whitespace-pre-line text-[13px] italic">“{{ $cat }}”</div>@endif
                    @if ($x->status !== 'waiting_approval')
                        <div class="mt-2 text-[12px] text-ink-500">
                            {{ $x->status === 'rejected' ? 'Alasan' : 'Catatan' }}: {{ $x->logs->whereNotNull('status')->sortByDesc('id')->firstWhere('event_type', 'status_change')?->note ?? '—' }}
                            @if ($x->rooms->isNotEmpty()) · Kamar {{ $x->rooms->where('status', '!=', 'moved')->map(fn ($b) => $b->room?->room_number)->filter()->join(', ') }} @endif
                        </div>
                    @elseif ($bolehPutuskan)
                        <div class="mt-auto flex gap-2 pt-4">
                            {{-- Tanggal masuk lewat: tidak bisa disetujui lagi, jadi tombol utamanya Tolak --}}
                            @if (ReservasiService::pengajuanLewatTanggal($x))
                                <button type="button" wire:click="open({{ $x->id }}, 'tolak')" class="h-9 flex-1 rounded border-0 bg-status-dirty font-display text-[13px] font-bold sm:text-xs text-cream-50 hover:opacity-90" data-tolak-lewat-tanggal>Tolak pengajuan</button>
                            @else
                                <button type="button" wire:click="open({{ $x->id }}, 'setuju')" class="h-9 flex-1 rounded border-0 bg-clay-500 font-display text-xs font-bold text-cream-50 hover:bg-clay-600">Tinjau dan setujui</button>
                                <button type="button" wire:click="open({{ $x->id }}, 'tolak')" class="wt-btn-sm h-9 !text-status-dirty">Tolak</button>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
    @endunless

    {{-- Keputusan Manager: setujui sebagai panel halaman, tolak sebagai dialog kecil --}}
    @if ($r && $mode === 'tolak')
        @include('livewire.staf.partials.modal-tolak-pengajuan')
    @elseif (($r && $mode === 'setuju') || $langsung)
        @php
            $q = $r?->request;
            // Jumlah kamar pembanding penghitung: diajukan (Setujui) atau dibutuhkan (Reservasi instansi langsung)
            $diminta = $langsung ? max(0, (int) $jumlahKamarLangsung) : $q->room_count;
            $labelPotongan = ['' => 'Tanpa potongan', 'percent' => 'Persen (%)', 'amount' => 'Nominal (Rp)', 'free' => 'Gratis'];
            $selisih = count($kamar) - $diminta;
            // Bagian bernomor: Kedatangan hanya di Reservasi instansi langsung (Setujui memakai tanggal pengajuan di kepala panel)
            $no = $langsung ? ['kedatangan' => 1, 'instansi' => 2, 'tagih' => 3, 'kamar' => 4, 'bayar' => 5] : ['instansi' => 1, 'tagih' => 2, 'kamar' => 3, 'bayar' => 4];
            $subjudul = 'mt-5 border-t border-dashed border-cream-300 pt-4';
        @endphp
        <div wire:key="tinjau-{{ $langsung ? 'langsung' : $r->id }}" x-init="$el.scrollIntoView({ block: 'start' })" class="scroll-mt-20" data-tinjau-pengajuan @if ($langsung) data-instansi-langsung @endif>
            <button type="button" wire:click="close" class="mb-3 inline-flex items-center gap-1.5 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline pointer-coarse:min-h-11" data-kembali-daftar>
                <span aria-hidden="true">←</span> Kembali ke daftar pengajuan
            </button>
            <form wire:submit="{{ $langsung ? 'simpanLangsung' : 'setujui' }}" aria-labelledby="aju-judul" novalidate class="relative flex w-full max-w-full flex-col rounded-md border border-cream-300 bg-cream-50 shadow-wt-xs">
                <div class="flex flex-none items-center gap-3 border-b border-cream-300 px-4 py-4 sm:px-6">
                    <div class="min-w-0 flex-1">
                        @if ($langsung)
                            <div id="aju-judul" class="font-display text-[17px] font-extrabold uppercase tracking-[.04em]">Reservasi instansi langsung</div>
                            <div class="mt-0.5 text-[12px] sm:text-[13px] text-ink-500">{{ $rentangLangsung ? $rentangLangsung.' · '.$malam.' malam' : 'Tanggal belum lengkap' }} · {{ $diminta }} kamar dibutuhkan · langsung terkonfirmasi tanpa pengajuan</div>
                        @else
                            <div id="aju-judul" class="font-display text-[17px] font-extrabold uppercase tracking-[.04em]">Setujui {{ $r->reservation_code }}</div>
                            <div class="mt-0.5 text-[12px] sm:text-[13px] text-ink-500">{{ ReservasiService::rentang($q->check_in_date, $q->check_out_date) }} · {{ $malam }} malam · {{ $q->room_count }} kamar diajukan{{ $r->pesertaInstansi() ? ' · '.$r->pesertaInstansi().' tamu' : '' }}{{ $q->event_name ? ' · '.$q->event_name : '' }}</div>
                            @include('livewire.staf.partials.info-instansi', ['i' => $info[$r->id], 'formDiTempatLain' => (bool) $batasInstansiBaru, 'akan' => $verifikasiBaruPanel])
                        @endif
                    </div>
                </div>

                <div class="flex flex-col gap-4 bg-cream-100 px-4 py-4 sm:px-6 sm:py-5">
                    @if (! $langsung && ReservasiService::pengajuanLewatTanggal($r))
                        {{-- Tanggal masuk lewat: Setujui ditolak di server; tolak manual atau tunggu penolakan otomatis malam ini --}}
                        <p class="m-0 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty" role="alert" data-lewat-tanggal>{{ ReservasiService::pesanLewatTanggal($r) }}</p>
                    @endif

                    {{-- 1. Kedatangan (Reservasi instansi langsung) --}}
                    @if ($langsung)
                        <x-staf.bagian-bernomor :nomor="$no['kedatangan']" judul="Kedatangan">
                            @include('livewire.staf.partials.data-kedatangan-instansi')
                        </x-staf.bagian-bernomor>
                    @endif

                    {{-- 2. Instansi dan penanggung jawab --}}
                    <x-staf.bagian-bernomor :nomor="$no['instansi']" judul="Instansi dan penanggung jawab">
                        @if ($profilInstansi)
                            <div class="mb-4">@include('livewire.staf.partials.kartu-profil-instansi', $profilInstansi)</div>
                        @endif

                        {{-- Instansi: pakai yang terdaftar atau buat baru; tanpa pilihan bawaan bila pengajuan belum tertaut --}}
                        <div data-bagian-instansi>
                            <h4 class="mb-1.5 mt-0 text-[13.5px] font-bold text-ink-900">Instansi <x-tanda-wajib /></h4>
                            @if ($namaTulis)
                                <p class="mb-2 mt-0 text-[12px] sm:text-[13px] text-ink-500">Nama yang ditulis pemohon: <strong class="text-ink-900" data-nama-tulis>“{{ $namaTulis }}”</strong></p>
                            @endif
                            @error('instansi')<p class="mb-2 mt-0 rounded bg-[rgba(212,81,74,.08)] px-3 py-2 text-[13px] text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror

                            {{-- Tanpa overflow-hidden: dropdown instansi tidak boleh terpotong --}}
                            <div class="rounded border border-cream-300">
                                <div class="p-3.5">
                                    <label class="flex cursor-pointer items-center gap-2 text-[13px] font-semibold">
                                        <input type="radio" wire:model.live="pilihan" value="terdaftar" aria-required="true" class="accent-brown-800">Pakai instansi yang sudah terdaftar
                                    </label>
                                    @if ($pilihan === 'terdaftar')
                                        <div class="mt-2.5 pl-6">
                                            @if ($instansiTerpilih)
                                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 rounded bg-cream-100 px-3 py-2 text-[13px]" data-instansi-terpilih>
                                                    <span class="font-semibold">{{ $instansiTerpilih->name }}</span>
                                                    <span class="text-ink-500">{{ $instansiTerpilih->primaryContact ? 'narahubung utama '.$instansiTerpilih->primaryContact->full_name : 'belum ada narahubung utama' }}</span>
                                                    <button type="button" wire:click="gantiInstansi" class="ml-auto border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline">Ganti</button>
                                                </div>
                                            @else
                                                {{-- Dropdown: daftar instansi tampil saat kolom cari diklik atau diketik, tertutup saat memilih, klik di luar, atau Esc --}}
                                                <div class="relative" x-data="{ buka: false }" @click.outside="buka = false" @keydown.escape.stop="buka = false; $refs.cari.blur()" data-pilih-instansi>
                                                    <div class="relative">
                                                        <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-ink-500" />
                                                        <input type="search" x-ref="cari" wire:model.live.debounce.250ms="cariInstansi" placeholder="Pilih atau ketik nama / kode instansi" aria-label="Cari instansi terdaftar"
                                                               role="combobox" aria-autocomplete="list" aria-controls="daftar-instansi" :aria-expanded="buka" autocomplete="off"
                                                               @focus="buka = true" @click="buka = true" @input="buka = true" @keydown.arrow-down.prevent="buka = true; $nextTick(() => $refs.daftar.querySelector('button')?.focus())"
                                                               class="wt-input h-10 pl-9 pr-9">
                                                        <x-staf.ikon nama="panah" ukuran="16" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-ink-500 transition-transform" ::class="buka && 'rotate-180'" />
                                                    </div>
                                                    <div id="daftar-instansi" x-ref="daftar" x-show="buka" x-cloak x-transition.opacity role="listbox" aria-label="Instansi terdaftar"
                                                         class="absolute inset-x-0 top-[calc(100%+4px)] z-30 flex max-h-[240px] flex-col overflow-y-auto rounded-md border border-cream-300 bg-cream-50 shadow-wt-lg" data-hasil-cari-instansi>
                                                        @forelse ($hasilCari as $c)
                                                            <button type="button" role="option" wire:key="ci-{{ $c->id }}" wire:click="pakaiInstansi({{ $c->id }})" @click="buka = false"
                                                                    @keydown.arrow-down.prevent="$el.nextElementSibling?.focus()" @keydown.arrow-up.prevent="($el.previousElementSibling ?? $refs.cari).focus()"
                                                                    class="flex flex-wrap items-baseline gap-x-2 border-0 border-t border-cream-300 bg-cream-50 px-3 py-2.5 text-left text-[13px] first:border-t-0 hover:bg-cream-200 focus:bg-cream-200 focus:outline-none">
                                                                <span class="font-semibold">{{ $c->name }}</span>
                                                                <span class="text-[12px] text-ink-500">{{ $c->code ? $c->code.' · ' : '' }}{{ (int) ($menginap[$c->id] ?? 0) }} kali menginap</span>
                                                            </button>
                                                        @empty
                                                            <p class="m-0 px-3 py-2.5 text-[12px] sm:text-[13px] text-ink-500">Tidak ada instansi yang cocok.</p>
                                                        @endforelse
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                    {{-- Saran hanya petunjuk; tidak dipilih otomatis --}}
                                    @if ($saran->isNotEmpty())
                                        <ul class="m-0 mt-2.5 flex list-none flex-col gap-1.5 p-0 pl-6" data-saran-instansi>
                                            @foreach ($saran as $s)
                                                <li wire:key="sr-{{ $s->id }}" class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px]">
                                                    <span class="text-ink-500">Mungkin:</span>
                                                    <span class="font-semibold">{{ $s->name }}</span>
                                                    <span class="text-ink-500">· {{ (int) ($menginap[$s->id] ?? 0) }} kali menginap{{ $s->primaryContact ? ' · narahubung utama '.$s->primaryContact->full_name : '' }}</span>
                                                    @if ($instansiTerpilih?->id === $s->id)
                                                        <span class="wt-lencana wt-lencana-aktif">Dipilih</span>
                                                    @else
                                                        <button type="button" wire:click="pakaiInstansi({{ $s->id }})" class="wt-btn-sm h-7 px-2.5 text-xs">Pakai</button>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                                <div class="border-t border-cream-300 p-3.5">
                                    <label class="flex cursor-pointer items-center gap-2 text-[13px] font-semibold">
                                        <input type="radio" wire:model.live="pilihan" value="baru" aria-required="true" class="accent-brown-800">Buat instansi baru
                                    </label>
                                    @if ($pilihan === 'baru')
                                        <div class="mt-2.5 grid gap-3 pl-6 sm:grid-cols-2" data-instansi-baru>
                                            <x-staf.isian nama="namaBaru" label="Nama instansi baru" wajib class="sm:col-span-2"><input type="text" wire:model="namaBaru" maxlength="150" aria-required="true" class="wt-input {{ $galat('namaBaru') }}"></x-staf.isian>
                                            <x-staf.isian nama="alamatBaru" label="Alamat instansi" wajib class="sm:col-span-2"><textarea wire:model="alamatBaru" rows="2" maxlength="500" aria-required="true" class="wt-input {{ $galat('alamatBaru') }}"></textarea></x-staf.isian>
                                            <x-staf.isian nama="teleponBaru" :label="$verifikasiBaruPanel && $verifikasiBaru ? 'Telepon kantor (wajib bila diverifikasi)' : 'Telepon kantor (opsional)'" :wajib="$verifikasiBaruPanel && $verifikasiBaru"><input type="tel" wire:model="teleponBaru" maxlength="20" inputmode="tel" placeholder="08xxxxxxxxxx" class="wt-input {{ $galat('teleponBaru') }}"></x-staf.isian>
                                            <x-staf.isian nama="emailBaru" label="Email kantor untuk tagihan (opsional)" bantuan="Kosongkan bila tagihan cukup dikirim ke email penanggung jawab."><input type="email" wire:model="emailBaru" maxlength="150" class="wt-input {{ $galat('emailBaru') }}"></x-staf.isian>
                                            @if ($verifikasiBaruPanel)
                                                @php $vb = $verifikasiBaruPanel; @endphp
                                                {{-- Verifikasi instansi baru dan konfirmasi PIC pemohon sekaligus saat Setujui (Manager); disimpan di transaksi persetujuan --}}
                                                <section class="grid gap-3 rounded-md border border-clay-500/60 bg-[rgba(196,98,45,.05)] p-3.5 text-[13px] sm:col-span-2" data-verifikasi-instansi-baru>
                                                    <label class="flex items-start gap-2">
                                                        <input type="checkbox" wire:model.live="verifikasiBaru" class="mt-0.5 accent-clay-500" data-centang-verifikasi-baru>
                                                        <span><span class="font-semibold">Verifikasi instansi sekarang</span> <span class="text-ink-500">· perlu untuk menginap lebih dari {{ $vb['batas'] }} malam atau bayar belakangan</span></span>
                                                    </label>
                                                    @if ($verifikasiBaru)
                                                        <div class="grid gap-2 pl-6">
                                                            <p class="m-0 text-[12px] text-ink-500">Telepon nomor kantor yang Anda cari sendiri (situs resmi atau Google Maps), bukan nomor PIC.</p>
                                                            <x-staf.isian nama="catatanVerifikasiBaru" label="Catatan verifikasi" wajib>
                                                                <input type="text" wire:model.live.debounce.400ms="catatanVerifikasiBaru" maxlength="255" aria-required="true" placeholder="Contoh: Telepon 0474-321xxx (nomor dari situs resmi), dijawab Bu Sari bagian umum" @class(['wt-input', 'is-invalid' => $errors->has('catatanVerifikasiBaru')])>
                                                            </x-staf.isian>
                                                        </div>
                                                    @endif
                                                    <label @class(['flex items-start gap-2', 'opacity-60' => ! $verifikasiBaru])>
                                                        <input type="checkbox" wire:model.live="konfirmasiPicBaru" @disabled(! $verifikasiBaru) class="mt-0.5 accent-clay-500" data-centang-pic-baru>
                                                        <span><span class="font-semibold">Konfirmasi PIC {{ $vb['pemohon'] }} sebagai pegawai instansi ini</span>
                                                            <span class="text-ink-500">· {{ $vb['lebihBatas'] ? 'wajib untuk menginap lebih dari '.$vb['batas'].' malam' : 'perlu untuk bayar belakangan' }}</span></span>
                                                    </label>
                                                    @if ($verifikasiBaru && $konfirmasiPicBaru)
                                                        <div class="grid gap-2 pl-6">
                                                            <x-staf.isian nama="caraPicBaru" label="Cara konfirmasi" wajib tag="div">
                                                                <div class="flex flex-wrap gap-x-4 gap-y-1">
                                                                    @foreach ($vb['cara'] as $nilai => $label)
                                                                        @php $mati = $nilai === 'surat' && ! $vb['adaSurat']; @endphp
                                                                        <label @class(['flex items-center gap-1.5', 'text-ink-500' => $mati])><input type="radio" wire:model.live="caraPicBaru" value="{{ $nilai }}" @disabled($mati) class="accent-brown-800"> {{ $label }}@if ($mati) <span class="text-[12px]">(tidak ada surat)</span>@endif</label>
                                                                    @endforeach
                                                                </div>
                                                            </x-staf.isian>
                                                            <x-staf.isian nama="catatanPicBaru" label="Keterangan" wajib>
                                                                <input type="text" wire:model.live.debounce.400ms="catatanPicBaru" maxlength="200" aria-required="true" placeholder="Contoh: Telepon 0474-321xxx, Bu Sari bagian umum membenarkan" @class(['wt-input', 'is-invalid' => $errors->has('catatanPicBaru')])>
                                                            </x-staf.isian>
                                                        </div>
                                                    @endif
                                                </section>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>

                        @if ($langsung)
                            {{-- Penanggung jawab rombongan (Reservasi instansi langsung) --}}
                            <div class="{{ $subjudul }}" data-penanggung-jawab>
                                <h4 class="m-0 text-[13.5px] font-bold text-ink-900">Penanggung jawab rombongan</h4>
                                <p class="mb-3 mt-0.5 text-[12px] text-ink-500">Orang yang datang dan dihubungi selama menginap</p>
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <x-staf.isian nama="namaPj" label="Nama" wajib>
                                        <input type="text" wire:model.live.blur="namaPj" maxlength="100" autocomplete="off" aria-required="true" class="wt-input {{ $galat('namaPj') }}">
                                    </x-staf.isian>
                                    <x-staf.isian nama="hpPj" label="Nomor HP / WhatsApp" wajib>
                                        <input type="tel" wire:model.live.blur="hpPj" autocomplete="off" placeholder="08xxxxxxxxxx" aria-required="true" class="wt-input {{ $galat('hpPj') }}">
                                    </x-staf.isian>
                                    <x-staf.isian nama="emailPj" label="Email (opsional)">
                                        <input type="email" wire:model="emailPj" maxlength="150" autocomplete="off" class="wt-input {{ $galat('emailPj') }}">
                                    </x-staf.isian>
                                </div>
                                <p class="mb-0 mt-2 text-xs text-ink-500">Bukti pemesanan dikirim ke penanggung jawab lewat WhatsApp (dan email bila diisi) setelah disimpan.</p>
                            </div>
                        @endif

                        {{-- Narahubung pemohon: tidak dipindah dari instansi lain atau dijadikan utama tanpa pilihan Manager --}}
                        @if ($narahubung['pemohon'] && $instansi !== '')
                            @php
                                $b = $narahubung['pemohon'];
                                $namaTujuan = $instansiTerpilih?->name ?? ($namaBaru ?: 'instansi baru');
                            @endphp
                            <div class="mt-3 flex flex-col gap-2.5 text-[13px]" data-narahubung-pemohon>
                                @if ($narahubung['lain'])
                                    <div class="rounded border border-[rgba(232,172,69,.5)] bg-[rgba(232,172,69,.12)] px-3.5 py-3" role="status" data-peringatan-narahubung>
                                        <div class="font-semibold">Nomor ini tercatat sebagai narahubung {{ $narahubung['lain']->name }}</div>
                                        <div class="mt-0.5 text-[12px] text-ink-500">{{ $b->full_name }} · {{ $b->phone }}. Reservasi tetap atas nama {{ $b->full_name }}.</div>
                                        <div class="mt-2 flex flex-wrap gap-x-5 gap-y-1.5">
                                            <label class="flex items-center gap-2"><input type="radio" wire:model.live="pindahNarahubung" value="pindah" class="accent-brown-800">Pindahkan ke {{ $namaTujuan }}</label>
                                            <label class="flex items-center gap-2"><input type="radio" wire:model.live="pindahNarahubung" value="biarkan" class="accent-brown-800">Biarkan</label>
                                        </div>
                                        @error('pindahNarahubung')<div class="mt-1.5 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</div>@enderror
                                    </div>
                                @endif
                                @if ($narahubung['terkait'] && $instansi === 'baru')
                                    <p class="m-0 text-ink-500">{{ $b->full_name }} menjadi narahubung utama instansi baru (tujuan tagihan).</p>
                                @elseif ($narahubung['terkait'] && $instansiTerpilih?->primary_contact_id === $b->id)
                                    <p class="m-0 text-ink-500">{{ $b->full_name }} sudah narahubung utama {{ $instansiTerpilih->name }}.</p>
                                @elseif ($narahubung['terkait'] && $instansiTerpilih)
                                    <label class="flex items-start gap-2">
                                        <input type="checkbox" wire:model.live="jadikanUtama" class="mt-0.5 h-4 w-4 flex-none accent-brown-800" data-jadikan-utama>
                                        <span>Jadikan {{ $b->full_name }} narahubung utama (tujuan tagihan)
                                            <span class="block text-[12px] text-ink-500">
                                                @if (! $instansiTerpilih->primaryContact)
                                                    {{ $instansiTerpilih->name }} belum punya narahubung utama.
                                                @else
                                                    Narahubung utama sekarang {{ $instansiTerpilih->primaryContact->full_name }}{{ $instansiTerpilih->primaryContact->is_active ? '' : ' (nonaktif)' }}.
                                                @endif
                                            </span>
                                        </span>
                                    </label>
                                @endif
                            </div>
                        @endif

                        @if ($langsung)
                            {{-- Surat dan verifikasi di tempat (PIC datang ke wisma): syarat skema kredit; akun PIC tidak wajib --}}
                            <div class="{{ $subjudul }}">
                                <h4 class="mb-3 mt-0 text-[13.5px] font-bold text-ink-900">Surat dan verifikasi di tempat</h4>
                                <div class="grid gap-3 text-[13px]" data-surat-langsung>
                                    <label class="flex items-start gap-2"><input type="checkbox" wire:model.live="suratDilihat" class="mt-0.5 accent-brown-800" data-surat-dilihat> Surat sudah dilihat di tempat</label>
                                    <x-staf.isian nama="suratLangsung" label="Foto atau berkas surat (opsional)" bantuan="PDF, JPG, atau PNG, maksimal 5 MB.">
                                        <input type="file" wire:model="suratLangsung" accept=".pdf,.jpg,.jpeg,.png" class="wt-input h-auto py-1.5 text-[13px]">
                                    </x-staf.isian>
                                    <label class="flex items-start gap-2"><input type="checkbox" wire:model.live="verifikasiDiTempat" class="mt-0.5 accent-brown-800" data-verifikasi-ditempat> Tandai instansi terverifikasi</label>
                                    @if ($verifikasiDiTempat)
                                        <x-staf.isian nama="catatanDiTempat" label="Catatan verifikasi" wajib>
                                            <input type="text" wire:model="catatanDiTempat" maxlength="255" aria-required="true" placeholder="Contoh: Surat tugas dilihat langsung, PIC datang ke wisma" @class(['wt-input', 'is-invalid' => $errors->has('catatanDiTempat')])>
                                        </x-staf.isian>
                                    @endif
                                    {{-- Verifikasi dua tingkat: PIC dikonfirmasi sebagai pegawai instansi ini (syarat kredit dan menginap panjang) --}}
                                    <label class="flex items-start gap-2"><input type="checkbox" wire:model.live="picDiTempat" class="mt-0.5 accent-brown-800" data-pic-ditempat> Surat tugas dilihat langsung, PIC dikonfirmasi di tempat</label>
                                    @if ($picDiTempat)
                                        <x-staf.isian nama="catatanPicDiTempat" label="Catatan konfirmasi PIC" wajib>
                                            <input type="text" wire:model="catatanPicDiTempat" maxlength="255" aria-required="true" placeholder="Contoh: Surat tugas no. 12/2026 mencantumkan nama penanggung jawab" @class(['wt-input', 'is-invalid' => $errors->has('catatanPicDiTempat')])>
                                        </x-staf.isian>
                                    @endif
                                </div>
                            </div>
                        @endif

                    {{-- Verifikasi dua tingkat: instansi terverifikasi, tetapi PIC belum dipastikan sebagai pegawainya --}}
                    @if ($picBelum)
                        <section class="mt-4 rounded border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3 py-2.5 text-[13px] text-[#7A520C]" role="status" data-pic-belum-dikonfirmasi>
                            <p class="m-0">{{ $picBelum['nama'] }} belum dipastikan sebagai pegawai {{ $picBelum['instansi'] }}. Telepon kantornya atau minta surat tugas yang mencantumkan namanya. Tanpa konfirmasi, pesanan ini hanya bisa bayar langsung dan paling lama {{ $picBelum['batas'] }} malam.</p>
                            @if ($langsung)
                                <p class="mb-0 mt-1">Bila surat tugas dilihat langsung, centang "PIC dikonfirmasi di tempat" di atas.</p>
                            @elseif ($bolehVerifikasi && $picBelum['reservasi'])
                                @if ($konfirmasiPicId === $picBelum['reservasi'])
                                    <div class="mt-2 grid gap-2" data-form-konfirmasi-pic>
                                        <x-staf.isian nama="caraKonfirmasi" label="Cara konfirmasi" wajib tag="div">
                                            <div class="flex flex-wrap gap-x-4 gap-y-1 text-ink-900">
                                                @foreach ($caraKonfirmasiPic as $nilai => $label)
                                                    <label class="flex items-center gap-1.5"><input type="radio" wire:model="caraKonfirmasi" value="{{ $nilai }}" class="accent-brown-800"> {{ $label }}</label>
                                                @endforeach
                                            </div>
                                        </x-staf.isian>
                                        <x-staf.isian nama="catatanKonfirmasi" label="Keterangan" wajib>
                                            <input type="text" wire:model="catatanKonfirmasi" maxlength="200" aria-required="true" placeholder="Contoh: Telepon 0474-321xxx, Bu Sari bagian umum membenarkan" @class(['wt-input', 'is-invalid' => $errors->has('catatanKonfirmasi')])>
                                        </x-staf.isian>
                                        <div class="flex gap-2">
                                            <button type="button" wire:click="simpanKonfirmasiPic" wire:loading.attr="disabled" class="h-9 rounded border-0 bg-brown-800 px-3 text-xs font-bold text-cream-50 hover:bg-brown-900" data-simpan-konfirmasi-pic>Simpan konfirmasi</button>
                                            <button type="button" wire:click="batalKonfirmasiPic" class="wt-btn-sm h-9">Batal</button>
                                        </div>
                                    </div>
                                @else
                                    <button type="button" wire:click="mulaiKonfirmasiPic({{ $picBelum['reservasi'] }})" class="wt-btn-sm mt-2 h-8" data-tombol-konfirmasi-pic>Konfirmasi PIC</button>
                                @endif
                            @elseif (! $bolehVerifikasi)
                                <p class="mb-0 mt-1">Minta Manager mengonfirmasi PIC.</p>
                            @endif
                        </section>
                    @endif
                    </x-staf.bagian-bernomor>

                    {{-- 3. Penagihan --}}
                    <x-staf.bagian-bernomor :nomor="$no['tagih']" judul="Penagihan">
                        <x-staf.isian nama="skema" label="Skema penagihan kamar" wajib tag="div">
                            {{-- Pilihan menurut hak kredit dan lama menginap (Institution::skemaUntukMalam); kosong = lebih dari batas tanpa hak kredit --}}
                            @if ($pilihanSkema !== [])
                                <div role="radiogroup" aria-label="Skema penagihan kamar" aria-required="true"
                                     @class(['grid gap-2', 'sm:grid-cols-2' => count($pilihanSkema) === 2, 'sm:grid-cols-3' => count($pilihanSkema) >= 3]) data-pilih-skema>
                                    @foreach ($pilihanSkema as $nilaiSkema => $labelSkema)
                                        <label wire:key="skema-{{ $nilaiSkema }}" data-kartu-skema="{{ $nilaiSkema }}"
                                               class="group relative flex min-w-0 cursor-pointer items-start gap-2.5 rounded-xl border border-cream-300 bg-white px-3.5 py-3 transition-colors hover:border-clay-400 has-[:checked]:border-brown-800 has-[:checked]:bg-cream-100 has-[:checked]:shadow-[inset_0_0_0_1px_var(--color-brown-800)] has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-clay-500 has-[:focus-visible]:ring-offset-1">
                                            <input type="radio" name="skema" value="{{ $nilaiSkema }}" wire:model.live="skema" class="sr-only">
                                            <span class="mt-px flex h-[18px] w-[18px] flex-none items-center justify-center rounded-full border-2 border-cream-400 bg-white group-has-[:checked]:border-brown-800" aria-hidden="true">
                                                <span class="hidden h-2 w-2 rounded-full bg-brown-800 group-has-[:checked]:block"></span>
                                            </span>
                                            <span class="min-w-0">
                                                <span class="block text-[13.5px] font-semibold leading-snug text-ink-900">{{ $labelSkema }}</span>
                                                @if ($ketSkema = Institution::KETERANGAN_SKEMA[$nilaiSkema] ?? null)
                                                    <span class="mt-0.5 block text-[12px] leading-snug text-ink-500" @if ($nilaiSkema === $skema) data-keterangan-skema @endif>{{ $ketSkema }}</span>
                                                @endif
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @endif
                            @if ($pesanSkemaMalam)
                                <p class="mb-0 mt-1.5 text-[12px] text-ink-500" data-skema-malam>{{ $pesanSkemaMalam }}</p>
                            @endif
                            @unless ($bolehKredit)
                                <p class="mb-0 mt-1.5 text-[12px] text-ink-500" data-kredit-nonaktif>{{ $picBelum ? 'Kredit (setelah check-out atau tagihan bulanan): Perlu konfirmasi PIC.' : 'Kredit (setelah check-out atau tagihan bulanan): perlu instansi terverifikasi, PIC dikonfirmasi, dan surat.' }}</p>
                            @endunless
                        </x-staf.isian>
                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <x-staf.isian nama="skemaLayanan" label="Tagihan layanan (makanan, laundry)" wajib tag="div">
                                <x-staf.pilih model="$wire.skemaLayanan" label="Skema layanan" :nilai="$skemaLayanan" :pilihan="Reservation::SKEMA_LAYANAN" wajib />
                            </x-staf.isian>
                            {{-- Instansi terdaftar: terisi dari data instansi; perubahan ikut disimpan ke instansi itu --}}
                            @php $bantuanTagih = $instansiTerpilih ? 'Berlaku juga untuk tagihan instansi ini berikutnya.' : null; @endphp
                            @if ($instansi !== '' && $skema === 'monthly_fixed_date')
                                <x-staf.isian nama="tanggalTagih" label="Tanggal tagih tiap bulan" wajib :bantuan="$bantuanTagih"><input type="number" min="1" max="31" wire:model="tanggalTagih" aria-required="true" class="wt-input {{ $galat('tanggalTagih') }}"></x-staf.isian>
                            @elseif ($instansi !== '' && $skema === 'due_after_checkout')
                                <x-staf.isian nama="jatuhTempo" label="Jatuh tempo (hari setelah check-out)" wajib :bantuan="$bantuanTagih"><input type="number" min="1" max="365" wire:model="jatuhTempo" aria-required="true" class="wt-input {{ $galat('jatuhTempo') }}"></x-staf.isian>
                            @endif
                        </div>
                    </x-staf.bagian-bernomor>

                    {{-- 4. Tetapkan kamar: semua kamar aktif per tipe; yang tidak bisa dipilih abu-abu dengan alasan, urut saran menyambung --}}
                    <x-staf.bagian-bernomor :nomor="$no['kamar']" judul="Tetapkan kamar" data-tetapkan-kamar>
                        <div @class(['mb-3 flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl border px-3.5 py-2.5 text-[13px] font-semibold tabular-nums',
                                'border-[rgba(92,158,103,.4)] bg-[rgba(92,158,103,.1)] text-status-available' => $selisih === 0,
                                'border-[rgba(232,172,69,.5)] bg-[rgba(232,172,69,.12)] text-[#A87412]' => $selisih < 0,
                                'border-[rgba(194,65,12,.35)] bg-[rgba(194,65,12,.07)] text-[#C2410C]' => $selisih > 0]) role="status" data-penghitung-kamar>
                            @if ($selisih === 0)
                                <x-staf.ikon nama="centang" ukuran="15" />
                            @endif
                            <span>{{ count($kamar) }} dari {{ $diminta }} {{ $langsung ? 'dibutuhkan' : 'diajukan' }}{{ $selisih < 0 ? ' · kurang '.abs($selisih).' kamar' : ($selisih > 0 ? ' · lebih '.$selisih.($langsung ? ' dari kebutuhan' : ' dari pengajuan') : '') }}</span>
                        </div>
                        @error('kamar')<p class="mb-3 mt-0 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror

                        @if ($kasurAda->count() > 1)
                            {{-- HP: satu baris yang bisa digeser; sm+: membungkus --}}
                            <div class="mb-3 flex gap-1.5 max-sm:-mx-4 max-sm:overflow-x-auto max-sm:px-4 max-sm:[scrollbar-width:none] max-sm:[&::-webkit-scrollbar]:hidden sm:flex-wrap" role="group" aria-label="Saring jenis kasur" data-saring-kasur>
                                @foreach (['' => 'Semua'] + $kasurAda->mapWithKeys(fn ($b) => [$b => Room::labelKasur($b)])->all() as $kode => $label)
                                    <button type="button" wire:click="$set('saringKasur', '{{ $kode }}')" aria-pressed="{{ $saringKasur === $kode ? 'true' : 'false' }}"
                                            @class(['h-8 flex-none whitespace-nowrap rounded-full border px-3 text-xs font-semibold transition',
                                                'border-brown-800 bg-brown-800 text-cream-50' => $saringKasur === $kode,
                                                'border-cream-300 bg-cream-50 text-brown-800 hover:bg-cream-200' => $saringKasur !== $kode])>{{ $label }}</button>
                                @endforeach
                            </div>
                        @endif

                        @if ($langsung && ! $tanggalLangsungSah)
                            <p class="m-0 rounded border border-dashed border-cream-400 px-3 py-4 text-center text-[12px] sm:text-[13px] text-ink-500">Isi tanggal check-in dan check-out yang benar untuk melihat kamar kosong.</p>
                            @if ($kamar)
                                <div class="mt-4">@include('livewire.staf.partials.potongan-bersama')</div>
                            @endif
                        @else
                            @php
                                // Saringan jenis kasur; kamar terpilih tetap terlihat. Lencana tersedia = kamar bebas yang masih bisa dijual.
                                $perTipeTampil = $kamarPerTipe->map(fn ($g) => $saringKasur === '' ? $g : $g->filter(fn ($k) => $k->bed_type === $saringKasur || in_array((string) $k->id, $kamar, true))->values());
                                // Sisa dari fungsi yang sama dengan validasi server (KetersediaanKamar::ringkasTipe)
                                $sisaTampil = $tipe->mapWithKeys(fn ($t) => [$t->id => (int) ($pemilih[$t->id]['sisa'] ?? 0)])->all();
                                $ringkasTipe = $tipe->mapWithKeys(fn ($t) => [$t->id => isset($pemilih[$t->id])
                                    ? $t->name.': dipilih '.$pemilih[$t->id]['dipilih'].' dari sisa '.$pemilih[$t->id]['sisa']
                                        .($pemilih[$t->id]['umum'] > 0 ? ' · '.$pemilih[$t->id]['umum'].' dipesan tamu umum' : '')
                                    : null])->all();
                            @endphp
                            {{-- Kartu kamar dan kelompok "Kamar dipilih" (potongan bersama + tambahan dan potongan per kamar): komponen bersama dengan Reservasi Langsung --}}
                            <x-staf.pilih-kamar wajib :tipe="$tipe" :per-tipe="$perTipeTampil" :sisa="$sisaTampil" :ringkas="$ringkasTipe" aksi-otomatis="pilihOtomatis" :terpilih="$kamarTerpilih" :pilihan="$pilihanTambahan"
                                                :layanan="$layananTambahan" :maks-extra="$maksExtra" :maks-sarapan="$maksSarapanTambahan" :sarapan-kamar="$sarapanKamar" :sarapan-dipotong="$sarapanDipotong" :isi-tamu="false" aksi-batal="lepasKamar"
                                                potongan panel-terpisah :harga="$harga" :hitung="$hitung" :malam="$malam" :sembunyikan-kosong="$saringKasur !== ''">
                                <x-slot:sebelum-tambahan>
                                    @include('livewire.staf.partials.potongan-bersama')
                                </x-slot:sebelum-tambahan>
                            </x-staf.pilih-kamar>
                        @endif
                    </x-staf.bagian-bernomor>

                    {{-- 5. Pembayaran dan catatan --}}
                    <x-staf.bagian-bernomor :nomor="$no['bayar']" judul="Pembayaran dan catatan">
                        @if ($kamar)
                        {{-- Uang muka: semua reservasi instansi (termasuk kredit) membayar uang muka setelah disetujui --}}
                        @php $uangMuka = $perkiraanUangMuka; @endphp
                        <section class="rounded-xl border border-cream-300 bg-cream-100 p-3.5" data-uang-muka-instansi>
                            <h4 class="mb-1 mt-0 text-[13.5px] font-bold text-ink-900">Uang muka</h4>
                            @if ($uangMuka <= 0)
                                <p class="m-0 text-[12px] sm:text-[13px] text-ink-500">Total Rp0, tanpa uang muka. Reservasi langsung terkonfirmasi.</p>
                            @else
                                <p class="m-0 text-[13px] text-ink-900">
                                    {{ $lunasDiMuka ? 'Pelunasan di muka' : 'Uang muka '.$malamUangMuka.' malam pertama' }}: <span class="font-semibold tabular-nums" data-nominal-uang-muka>{{ $rp($uangMuka) }}</span>
                                    <span class="text-ink-500" data-keterangan-uang-muka>· {{ $lunasDiMuka ? 'Lunas di muka (menginap paling lama '.$malamUangMuka.' malam)' : 'Uang muka = biaya '.$malamUangMuka.' malam pertama' }}</span>.
                                    @unless ($langsung)
                                        Narahubung membayar lewat halaman reservasinya paling lambat {{ $batasUangMuka }}; lewat dari itu reservasi dibatalkan otomatis dan kamar dilepas. Kode bukti dikirim setelah uang muka diterima.
                                    @endunless
                                </p>
                                @if ($teksBatalGratis)
                                    <p class="mb-0 mt-1.5 text-[13px] text-ink-900" data-batal-gratis>{{ $teksBatalGratis }}</p>
                                @endif
                                @if ($langsung)
                                    <div class="mt-2.5 inline-flex flex-wrap rounded-md border border-cream-300 bg-cream-50 p-0.5" role="radiogroup" aria-label="Pembayaran uang muka">
                                        @foreach (['sekarang' => 'Uang muka dibayar sekarang', 'nanti' => 'Bayar nanti (batas '.$jamBatasBayar.' jam)'] as $nilaiDp => $labelDp)
                                            <button type="button" wire:click="$set('uangMukaLangsung', '{{ $nilaiDp }}')" role="radio" aria-checked="{{ $uangMukaLangsung === $nilaiDp ? 'true' : 'false' }}" data-pilih-uang-muka="{{ $nilaiDp }}"
                                                    @class(['h-8 rounded border-0 px-3 text-xs font-semibold transition',
                                                        'bg-brown-800 text-cream-50 shadow-wt-xs' => $uangMukaLangsung === $nilaiDp,
                                                        'bg-transparent text-ink-500 hover:text-ink-900' => $uangMukaLangsung !== $nilaiDp])>{{ $labelDp }}</button>
                                        @endforeach
                                    </div>
                                    @error('uangMukaLangsung')<div class="mt-1.5 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</div>@enderror
                                    @if ($uangMukaLangsung === 'sekarang')
                                        <div class="mt-3">
                                            @include('livewire.staf.partials.isian-bayar', ['sisa' => $uangMuka, 'metodeBoleh' => $metodeUangMuka, 'ringkasan' => false, 'nominal' => false, 'tanpaForm' => true])
                                        </div>
                                    @else
                                        <p class="mb-0 mt-2 text-[12px] text-ink-500">Status Menunggu uang muka; tautan bayar dikirim ke penanggung jawab. Tidak dibayar sampai batas, reservasi dibatalkan otomatis dan kamar dilepas.</p>
                                    @endif
                                @endif
                            @endif
                        </section>
                        @endif

                        <x-staf.isian nama="catatan" :label="$langsung ? 'Catatan konfirmasi (opsional)' : 'Catatan persetujuan (opsional)'" :class="$kamar ? 'mt-4' : ''">
                            <input type="text" wire:model="catatan" maxlength="200" placeholder="Catatan tambahan untuk pengajuan ini" class="wt-input">
                        </x-staf.isian>
                        @error('status')<p class="mb-0 mt-2 text-[13px] text-status-dirty" data-error>{{ $message }}</p>@enderror
                    </x-staf.bagian-bernomor>
                </div>

                {{-- Panel setujui: ringkasan dan tombol menempel di bawah layar saat halaman digulir --}}
                <div class="sticky bottom-0 z-10 flex-none rounded-b-[inherit] border-t border-cream-300 bg-white px-4 py-3 shadow-[0_-8px_18px_-12px_rgba(62,42,28,.28)] sm:px-6 sm:py-4">
                    {{-- Ringkasan tagihan kamar, ikut berubah langsung --}}
                    @if ($kamar)
                        {{-- HP: total tagihan kamar di baris atas, rincian kecil di bawahnya; sm+: satu baris --}}
                        <dl @class(['m-0 mb-3 grid grid-cols-3 gap-x-3 gap-y-1 text-[13px]', 'sm:grid-cols-4 sm:gap-x-4' => $biayaTambahan <= 0, 'sm:grid-cols-5 sm:gap-x-4' => $biayaTambahan > 0]) data-ringkasan-tagihan>
                            <div><dt class="text-[11px] text-ink-500">Kamar</dt><dd class="m-0 text-[12px] font-semibold sm:text-[13px] tabular-nums">{{ count($kamar) }} kamar · {{ $malam }} malam</dd></div>
                            <div><dt class="text-[11px] text-ink-500">Subtotal</dt><dd class="m-0 text-[12px] font-semibold sm:text-[13px] tabular-nums">{{ $rp($hitung->sum('kotor')) }}</dd></div>
                            <div><dt class="text-[11px] text-ink-500">Total potongan</dt><dd class="m-0 text-[12px] font-semibold sm:text-[13px] tabular-nums text-status-available">{{ $hitung->sum('potong') > 0 ? '−'.$rp($hitung->sum('potong')) : $rp(0) }}</dd></div>
                            {{-- Extra bed dan sarapan tambahan masuk nota kamar, jadi ikut total tagihan kamar --}}
                            @if ($biayaTambahan > 0)
                                <div><dt class="text-[11px] text-ink-500">Extra bed &amp; sarapan</dt><dd class="m-0 text-[12px] font-semibold sm:text-[13px] tabular-nums" data-biaya-tambahan>{{ $rp($biayaTambahan) }}</dd></div>
                            @endif
                            <div class="order-first col-span-3 flex items-baseline justify-between gap-3 max-sm:mb-1 sm:order-none sm:col-span-1 sm:block"><dt class="text-[12px] font-semibold text-ink-900 sm:text-[11px] sm:font-normal sm:text-ink-500">Total tagihan kamar</dt><dd class="m-0 font-display text-[17px] font-extrabold tabular-nums sm:text-base" data-total-tagihan>{{ $rp($total + $biayaTambahan) }}</dd></div>
                        </dl>
                    @endif
                    {{-- Instansi Baru maksimal N malam (Institution::perluVerifikasiUntuk): verifikasi dulu, Setujui nonaktif --}}
                    @if ($batasInstansiBaru)
                        <div class="mb-3 rounded border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-3 py-2 text-[13px] text-[#7A520C]" role="status" data-batas-instansi-baru>
                            @if ($batasInstansiBaru['perluPic'])
                                <p class="m-0 font-semibold">Menginap {{ $batasInstansiBaru['malam'] }} malam. Tanpa konfirmasi PIC maksimal {{ $batasInstansiBaru['batas'] }} malam. Konfirmasi PIC dulu.</p>
                            @else
                                <p class="m-0 font-semibold">Menginap {{ $batasInstansiBaru['malam'] }} malam. Instansi Baru maksimal {{ $batasInstansiBaru['batas'] }} malam. Verifikasi instansi dulu.</p>
                            @endif
                            @if ($langsung)
                                <p class="mb-0 mt-1">Centang "Tandai instansi terverifikasi" dan "PIC dikonfirmasi di tempat", lalu isi catatannya untuk membuka kunci ini.</p>
                            @elseif ($batasInstansiBaru['perluPic'])
                                <p class="mb-0 mt-1">Gunakan tombol Konfirmasi PIC di atas.</p>
                            @elseif (! $batasInstansiBaru['instansi'] && $verifikasiBaruPanel)
                                <p class="mb-0 mt-1" data-arahan-verifikasi-baru>Centang Verifikasi instansi sekarang dan Konfirmasi PIC di atas.</p>
                            @elseif (! $batasInstansiBaru['instansi'])
                                <p class="mb-0 mt-1">Instansi belum terdaftar. Daftarkan dan verifikasi di Pelanggan › Instansi, lalu pilih sebagai instansi terdaftar.</p>
                            @elseif ($bolehVerifikasi)
                                @if ($verifikasiId === $batasInstansiBaru['instansi']->id)
                                    <div class="mt-2 grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end" data-form-verifikasi-batas>
                                        <x-staf.isian nama="catatanVerifikasi" label="Catatan verifikasi (telepon kantor resmi)" wajib>
                                            <input type="text" wire:model="catatanVerifikasi" maxlength="255" aria-required="true" placeholder="Contoh: Telepon 0474-321xxx (nomor dari situs resmi), dijawab Bu Sari bagian umum"
                                                   @class(['wt-input', 'is-invalid' => $errors->has('catatanVerifikasi')])>
                                        </x-staf.isian>
                                        @include('livewire.staf.partials.centang-ikut-pic', ['nama' => $r?->customer?->full_name, 'untuk' => $r?->id])
                                        <div class="flex gap-2">
                                            <button type="button" wire:click="simpanVerifikasi" wire:loading.attr="disabled" class="h-10 rounded border-0 bg-brown-800 px-3 text-xs font-bold text-cream-50 hover:bg-brown-900" data-simpan-verifikasi>Simpan verifikasi</button>
                                            <button type="button" wire:click="batalVerifikasi" class="wt-btn-sm h-10">Batal</button>
                                        </div>
                                    </div>
                                @else
                                    <button type="button" wire:click="mulaiVerifikasi({{ $batasInstansiBaru['instansi']->id }}, {{ $r?->id ?? 'null' }})" class="wt-btn-sm mt-2 h-8" data-tombol-verifikasi-instansi>Verifikasi instansi</button>
                                @endif
                            @else
                                <p class="mb-0 mt-1">Minta Manager memverifikasi instansi.</p>
                            @endif
                        </div>
                    @endif
                    {{-- Instansi baru akan diverifikasi dan PIC dikonfirmasi saat Setujui: ringkasan hasilnya --}}
                    @if ($verifikasiBaruPanel && $verifikasiBaruPanel['verifikasi'] && $verifikasiBaruPanel['pic'])
                        <div class="mb-3 rounded border border-[rgba(92,158,103,.35)] bg-[rgba(92,158,103,.08)] px-3 py-2 text-[13px] text-ink-900" role="status" data-akan-diverifikasi>
                            <p class="m-0 font-semibold">{{ $namaBaru !== '' ? $namaBaru : 'Instansi baru' }} akan didaftarkan dan diverifikasi, dan {{ $verifikasiBaruPanel['pemohon'] }} dikonfirmasi sebagai PIC-nya, atas nama {{ auth()->user()->name }}.</p>
                            <p class="mb-0 mt-1">
                                @if ($verifikasiBaruPanel['lebihBatas'])Batas {{ $verifikasiBaruPanel['batas'] }} malam tidak berlaku untuk pengajuan ini.@endif
                                @unless ($verifikasiBaruPanel['adaSurat']) Bayar belakangan tetap belum bisa karena tidak ada surat.@endunless
                            </p>
                        </div>
                    @endif
                    @error('verifikasi')<p class="m-0 mb-2 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</p>@enderror
                    {{-- HP: [Tolak] [Simpan] (Setujui) atau [Batal] [Simpan] (langsung); sm+: Simpan, Tolak, Batal --}}
                    <div class="flex gap-2">
                        <button type="submit" wire:loading.attr="disabled" @disabled($batasInstansiBaru) class="order-2 h-11 min-w-0 flex-1 rounded border-0 bg-clay-500 px-3 font-display text-[13px] font-bold text-cream-50 hover:bg-clay-600 disabled:opacity-70 sm:order-none" data-tombol-setujui>
                            {{ $langsung ? ($uangMukaLangsung === 'nanti' && $perkiraanUangMuka > 0 ? 'Simpan, menunggu uang muka' : 'Simpan dan konfirmasi') : 'Setujui dan tetapkan kamar' }}
                        </button>
                        @unless ($langsung)
                            {{-- Tolak dari panel tinjau: membuka dialog Tolak pengajuan yang sama dengan tombol Tolak di kartu --}}
                            <button type="button" wire:click="open({{ $r->id }}, 'tolak')" class="order-1 inline-flex h-11 flex-none items-center justify-center gap-1.5 rounded border border-status-dirty bg-transparent px-4 font-display text-[13px] font-bold text-status-dirty hover:bg-[rgba(212,81,74,.08)] sm:order-none sm:px-5" data-tolak-dari-panel>
                                <x-staf.ikon nama="tutup" ukuran="15" />Tolak
                            </button>
                        @endunless
                        <button type="button" wire:click="close" @class(['h-11 flex-none rounded border border-cream-300 bg-transparent px-5 text-[13px] text-brown-800 hover:bg-cream-200', 'max-sm:hidden' => ! $langsung, 'order-1 sm:order-none' => $langsung])>Batal</button>
                    </div>
                </div>
            </form>
        </div>
    @endif
</div>
