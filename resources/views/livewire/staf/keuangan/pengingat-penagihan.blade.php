@php
    use App\Models\BillingReminder;
    use App\Services\Reservasi\FolioService;
    use App\Services\Keuangan\PengingatPenagihan;

    $rp = fn ($n) => FolioService::rp($n);
    $warna = [
        'pending' => 'bg-[rgba(232,172,69,.18)] text-[#8A5E10]', 'verified' => 'bg-[rgba(108,149,196,.16)] text-[#3F6D9E]',
        'sent' => 'bg-[rgba(92,158,103,.16)] text-status-available', 'failed' => 'bg-[rgba(212,81,74,.12)] text-status-dirty',
        'cancelled' => 'bg-[rgba(155,139,120,.20)] text-[#6E604F]',
    ];
@endphp

<div>
    @if ($p && $t)
        {{-- Periksa & kirim sebagai halaman (bukan modal): daftar disembunyikan, pengingat yang dibuka tersimpan di alamat (?buka=) --}}
        <div wire:key="pg-panel-{{ $p->id }}" x-init="$el.scrollIntoView({ block: 'start' })" class="scroll-mt-20" data-panel-pengingat>
            <button type="button" wire:click="close" class="mb-3 inline-flex items-center gap-1.5 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline pointer-coarse:min-h-11" data-kembali-daftar>
                <span aria-hidden="true">←</span> Kembali ke daftar pengingat
            </button>
            <section aria-labelledby="pg-judul" class="flex w-full flex-col rounded-md border border-cream-300 bg-cream-50 shadow-wt-xs">
                <div class="border-b border-cream-300 px-4 py-4 sm:px-6">
                    <h2 id="pg-judul" class="m-0 font-display text-[17px] font-extrabold">Pengingat {{ PengingatPenagihan::nomor($t) }}</h2>
                    <div class="mt-0.5 text-[12px] sm:text-[13px] text-ink-500">{{ $t->institution->name }} · sisa {{ $rp(PengingatPenagihan::sisa($t)) }} · jatuh tempo {{ $t->due_date->translatedFormat('j M Y') }}{{ $t->due_date->lt(today()) ? ' (lewat)' : '' }}</div>
                </div>
                <div class="flex flex-col gap-4 px-4 py-5 sm:px-6">
                    <p class="m-0 rounded border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.10)] px-4 py-2.5 text-[13px] text-[#8A5E10]" data-petunjuk-mutasi>Cek mutasi rekening dulu. Bila transfer sudah masuk, catat pembayaran di Piutang Instansi; pengingat ini batal otomatis bila lunas.</p>
                    {{-- Rincian tagihan (hanya baca): isi dokumen yang akan dilampirkan, angka dari data nota/tagihan --}}
                    <div data-rincian-tagihan>
                        <div class="wt-field-label mb-1.5">Rincian tagihan</div>
                        <div class="overflow-x-auto rounded border border-cream-300">
                            @if ($t instanceof \App\Models\Invoice)
                                <div class="border-b border-cream-300 px-4 py-2.5 text-[13px]"><span class="font-semibold tabular-nums">{{ $t->invoice_number }}</span> <span class="text-ink-500">· {{ $t->issue_date?->translatedFormat('j M Y') ?? '—' }} · {{ $t->reservation?->reservation_code ?? 'tanpa reservasi' }}</span></div>
                                <table class="w-full min-w-[640px] border-collapse text-[13px]">
                                    <thead><tr><th class="wt-th">Keterangan</th><th class="wt-th">Jumlah</th><th class="wt-th text-right">Subtotal</th></tr></thead>
                                    <tbody>
                                        @forelse ($rincianNota as $kel)
                                            <tr wire:key="rn-k-{{ $kel['kunci'] }}"><td colspan="3" class="wt-td bg-cream-100 text-[11px] font-semibold text-ink-500">{{ $kel['judul'] }}</td></tr>
                                            @foreach ($kel['baris'] as $b)
                                                <tr wire:key="rn-{{ $b['item']->id }}" data-baris-nota>
                                                    <td class="wt-td">{{ $b['judul'] }}@if ($b['sub'])<div class="text-[11px] text-ink-500">{{ $b['sub'] }}</div>@endif</td>
                                                    <td class="wt-td whitespace-nowrap">{{ $b['jumlah'] }}</td>
                                                    <td class="wt-td text-right tabular-nums">{{ $rp($b['item']->subtotal) }}</td>
                                                </tr>
                                            @endforeach
                                        @empty
                                            <tr><td colspan="3" class="wt-td text-center text-ink-500">Nota ini belum punya baris.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            @else
                                <div class="border-b border-cream-300 px-4 py-2.5 text-[13px]"><span class="font-semibold tabular-nums">{{ $t->statement_number }}</span> <span class="text-ink-500">· periode {{ $t->rentang() }}</span></div>
                                <table class="w-full min-w-[640px] border-collapse text-[13px]">
                                    <thead><tr><th class="wt-th">Nota</th><th class="wt-th">Reservasi</th><th class="wt-th text-right">Total</th></tr></thead>
                                    <tbody>
                                        @forelse ($t->invoices as $n)
                                            <tr wire:key="rb-{{ $n->id }}" data-nota-anggota>
                                                <td class="wt-td whitespace-nowrap font-semibold tabular-nums">{{ $n->invoice_number }}</td>
                                                <td class="wt-td">{{ $n->reservation?->reservation_code ?? $n->hallBooking?->booking_code ?? '—' }}</td>
                                                <td class="wt-td text-right tabular-nums">{{ $rp($n->total_amount) }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="3" class="wt-td text-center text-ink-500">Tagihan ini belum berisi nota.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            @endif
                            <dl class="m-0 grid gap-1.5 border-t border-cream-300 bg-cream-100 px-4 py-3 text-[13px]">
                                @if ($t instanceof \App\Models\Invoice && (float) $t->discount_amount > 0)
                                    <div class="flex justify-between"><dt class="text-ink-500">Subtotal</dt><dd class="m-0 tabular-nums">{{ $rp($t->subtotal) }}</dd></div>
                                    <div class="flex justify-between"><dt class="text-ink-500">Potongan</dt><dd class="m-0 tabular-nums">-{{ $rp($t->discount_amount) }}</dd></div>
                                @endif
                                <div class="flex justify-between font-semibold"><dt>Total</dt><dd class="m-0 tabular-nums" data-total>{{ $rp($t->total_amount) }}</dd></div>
                                <div class="flex justify-between"><dt class="text-ink-500">Sudah dibayar</dt><dd class="m-0 tabular-nums">{{ $rp($t->paid_amount) }}</dd></div>
                                <div class="flex justify-between border-t border-cream-300 pt-1.5"><dt class="font-semibold">Sisa</dt><dd class="m-0 font-display text-[16px] font-extrabold tabular-nums" data-sisa>{{ $rp(PengingatPenagihan::sisa($t)) }}</dd></div>
                            </dl>
                        </div>
                    </div>
                    <div>
                        <div class="wt-field-label mb-1.5">Pratinjau pesan</div>
                        <p class="m-0 whitespace-pre-line rounded border border-cream-300 bg-cream-100 px-4 py-3 text-[13px] [overflow-wrap:anywhere]" data-pratinjau>{{ $pratinjau }}</p>
                    </div>
                    <form wire:submit="kirim" class="flex flex-col gap-3" novalidate>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 flex items-center gap-2 text-[13px] font-semibold"><input type="checkbox" wire:model.live="kirimWa" class="h-4 w-4 accent-brown-800">WhatsApp</label>
                                <input type="tel" wire:model="hp" @disabled(! $kirimWa) placeholder="08xxxxxxxxxx" @class(['wt-input', 'is-invalid' => $errors->has('hp')])>
                                @error('hp')<p class="m-0 mt-1 text-xs text-status-dirty" data-error>{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <div class="mb-1.5 flex flex-wrap items-center justify-between gap-2">
                                    <label class="flex items-center gap-2 text-[13px] font-semibold"><input type="checkbox" wire:model.live="kirimEmail" class="h-4 w-4 accent-brown-800">Email (PDF terlampir)</label>
                                    {{-- PDF yang sama dengan lampiran email, dibuka di tab baru; tidak mengirim apa pun --}}
                                    <a href="{{ $urlPdf }}" target="_blank" rel="noopener" class="text-[12px] font-semibold text-clay-600 hover:underline" data-lihat-pdf>Lihat PDF yang dilampirkan</a>
                                </div>
                                <input type="email" wire:model="email" @disabled(! $kirimEmail) placeholder="Email narahubung atau instansi" @class(['wt-input', 'is-invalid' => $errors->has('email')])>
                                @error('email')<p class="m-0 mt-1 text-xs text-status-dirty" data-error>{{ $message }}</p>@enderror
                            </div>
                        </div>
                        @error('kanal')<p class="m-0 text-[13px] text-status-dirty" data-error>{{ $message }}</p>@enderror
                        <button class="h-10 rounded border-0 bg-clay-500 font-display text-xs font-bold text-cream-50 hover:bg-clay-600">Sudah diperiksa, kirim</button>
                    </form>

                    <form wire:submit="tunda" class="flex flex-wrap items-end gap-3 border-t border-cream-300 pt-4" novalidate>
                        <x-staf.isian nama="tanggal" label="Tunda sampai" class="w-[180px]"><x-input-tanggal wire:model="tanggalTunda" :value="$tanggalTunda" :min="today()->addDay()->toDateString()" :kelas-isian="$errors->has('tanggal') ? 'is-invalid' : ''" label="Tunda sampai" /></x-staf.isian>
                        <button class="wt-btn-sm h-10">Tunda</button>
                    </form>

                    <div class="flex flex-wrap items-center gap-3 border-t border-cream-300 pt-4" data-batalkan-pengingat>
                        <span class="min-w-0 flex-1 text-[12px] sm:text-[13px] text-ink-500">Tidak perlu diingatkan? Batalkan pengingat ini. Tagihannya tetap tercatat di Piutang.</span>
                        <button type="button" wire:click="batalkan" wire:confirm="Batalkan pengingat {{ PengingatPenagihan::nomor($t) }}? Pengingat ini tidak akan dikirim." class="h-10 rounded border-0 bg-status-dirty px-4 font-display text-xs font-bold text-cream-50 hover:opacity-90 pointer-coarse:h-11">Batalkan pengingat</button>
                    </div>
                </div>
            </section>
        </div>
    @else
    <div class="mb-4 wt-geser inline-flex max-w-full rounded-lg border border-cream-300 bg-cream-50 p-0.5" role="tablist" aria-label="Pengingat penagihan">
        @foreach (['periksa' => 'Perlu diperiksa', 'terjadwal' => 'Terjadwal', 'riwayat' => 'Riwayat'] as $v => $l)
            <button type="button" wire:click="$set('tab', '{{ $v }}')" role="tab" aria-selected="{{ $tab === $v ? 'true' : 'false' }}"
                    @class(['inline-flex h-8 items-center gap-2 rounded-md border-0 px-3.5 text-[13px] font-semibold', 'bg-brown-800 text-cream-50' => $tab === $v, 'bg-transparent text-ink-500 hover:text-ink-900' => $tab !== $v])>
                {{ $l }}
                @if ($v === 'periksa' && $periksa->isNotEmpty())<span class="rounded-full bg-status-dirty px-1.5 text-[11px] text-cream-50">{{ $periksa->count() }}</span>@endif
                @if ($v === 'terjadwal' && $terjadwal->isNotEmpty())<span class="rounded-full bg-cream-200 px-1.5 text-[11px] text-ink-500">{{ $terjadwal->count() }}</span>@endif
            </button>
        @endforeach
    </div>

    @if ($tab === 'riwayat')
        <div class="wt-card @container overflow-x-auto shadow-wt-xs">
            <table class="w-full min-w-[900px] border-collapse">
                <thead><tr><th class="wt-th">Tagihan</th><th class="wt-th">Tahap</th><th class="wt-th">Kanal</th><th class="wt-th">Penerima</th><th class="wt-th">Jadwal</th><th class="wt-th">Status</th><th class="wt-th">Petugas</th></tr></thead>
                <tbody>
                    @forelse ($riwayat as $x)
                        @php $tg = $x->tagihan(); @endphp
                        <tr wire:key="rw-{{ $x->id }}">
                            <td class="wt-td"><div class="font-semibold tabular-nums">{{ $tg ? PengingatPenagihan::nomor($tg) : '—' }}</div><div class="text-[11px] text-ink-500">{{ $tg?->institution?->name }}</div></td>
                            <td class="wt-td text-[13px]">{{ $x->reminder_stage === 'internal' ? 'Internal (Manager)' : 'Ke instansi' }}</td>
                            <td class="wt-td text-[13px]">{{ BillingReminder::KANAL[$x->channel] ?? $x->channel }}</td>
                            <td class="wt-td max-w-[220px] truncate text-[13px]">{{ $x->recipient }}</td>
                            <td class="wt-td whitespace-nowrap text-[13px]">{{ $x->scheduled_date->translatedFormat('j M Y') }}{{ $x->sent_at ? ' · terkirim '.$x->sent_at->format('H.i') : '' }}</td>
                            <td class="wt-td"><span class="wt-lencana {{ $warna[$x->status] ?? '' }}">{{ BillingReminder::STATUS[$x->status] ?? $x->status }}</span></td>
                            <td class="wt-td text-[13px]">{{ $x->verifiedBy?->name ?? ($x->reminder_stage === 'internal' ? 'Sistem' : '—') }}</td>
                        </tr>
                    @empty
                        <x-staf.baris-kosong kolom="7">Belum ada pengingat.</x-staf.baris-kosong>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $riwayat->links('partials.halaman') }}
    @else
        @php $isi = $tab === 'terjadwal' ? $terjadwal : $periksa; @endphp
        <div class="wt-card @container overflow-x-auto shadow-wt-xs">
            <table class="w-full min-w-[860px] border-collapse">
                <thead><tr><th class="wt-th">Tagihan</th><th class="wt-th">Instansi</th><th class="wt-th text-right">Sisa</th><th class="wt-th">Jatuh tempo</th><th class="wt-th">Penerima</th><th class="wt-th">Dijadwalkan</th><th class="wt-th"></th></tr></thead>
                <tbody>
                    @forelse ($isi as $x)
                        @php $tg = $x->tagihan(); $lewat = $tg->due_date->lt(today()); @endphp
                        <tr wire:key="pg-{{ $x->id }}">
                            <td class="wt-td font-semibold tabular-nums">{{ PengingatPenagihan::nomor($tg) }}</td>
                            <td class="wt-td">{{ $tg->institution->name }}</td>
                            <td class="wt-td text-right font-semibold tabular-nums">{{ $rp(PengingatPenagihan::sisa($tg)) }}</td>
                            <td @class(['wt-td whitespace-nowrap', 'font-semibold text-status-dirty' => $lewat])>{{ $tg->due_date->translatedFormat('j M Y') }}{{ $lewat ? ' · lewat' : '' }}</td>
                            <td class="wt-td text-[13px]">{{ BillingReminder::KANAL[$x->channel] }} · {{ $x->recipient ?: '—' }}</td>
                            <td class="wt-td whitespace-nowrap text-[13px]">{{ $x->scheduled_date->translatedFormat('j M Y') }}</td>
                            <td class="wt-td whitespace-nowrap text-right">
                                <button type="button" wire:click="open({{ $x->id }})" class="h-8 rounded border-0 bg-brown-800 px-3 text-[13px] font-bold sm:text-xs text-cream-50 hover:bg-brown-900 pointer-coarse:h-11">Periksa &amp; kirim</button>
                            </td>
                        </tr>
                    @empty
                        <x-staf.baris-kosong kolom="7">{{ $tab === 'terjadwal' ? 'Tidak ada pengingat yang terjadwal.' : 'Tidak ada pengingat yang perlu diperiksa.' }}</x-staf.baris-kosong>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
    @endif
</div>
