@php
    use App\Models\Payment;
    use App\Services\Keuangan\PengembalianDana;
    use App\Services\Reservasi\FolioService;

    $rp = fn ($n) => FolioService::rp($n);
    $warnaStatus = [
        'success' => 'bg-[rgba(92,158,103,.16)] text-status-available',
        'pending' => 'bg-[rgba(232,172,69,.18)] text-[#8A5E10]',
        'failed' => 'bg-[rgba(212,81,74,.12)] text-status-dirty',
        'expired' => 'bg-[rgba(155,139,120,.20)] text-[#6E604F]',
    ];
@endphp

<div>
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="wt-geser inline-flex max-w-full rounded-lg border border-cream-300 bg-cream-50 p-0.5" role="tablist" aria-label="Bagian pembayaran">
            {{-- Tab refund: Manager dan FO (FO baca saja); F&B tidak melihatnya --}}
            @foreach (['transaksi' => 'Transaksi & rekap kas'] + ($lihatRefund ? ['refund' => 'Pengembalian dana'] : []) as $v => $l)
                <button type="button" wire:click="$set('tab', '{{ $v }}')" role="tab" aria-selected="{{ $tab === $v ? 'true' : 'false' }}"
                        @class(['inline-flex h-8 items-center gap-2 rounded-md border-0 px-3.5 text-[13px] font-semibold transition-colors',
                            'bg-brown-800 text-cream-50' => $tab === $v, 'bg-transparent text-ink-500 hover:text-ink-900' => $tab !== $v])>
                    {{ $l }}
                    {{-- Jumlah sebagai penanda kerja hanya untuk yang bisa memprosesnya (Manager) --}}
                    @if ($v === 'refund' && $bolehRefund && $antrean->isNotEmpty())
                        <span class="rounded-full bg-status-dirty px-1.5 text-[11px] tabular-nums text-cream-50">{{ $antrean->count() }}</span>
                    @endif
                </button>
            @endforeach
        </div>
    </div>

    @if ($tab === 'refund')
        {{-- Antrean pengembalian dana. Galat "Coba refund lagi" tampil di atas tabel (formulir baris tidak terbuka) --}}
        @if (! $dipilih)
            @error('refund')<div class="mb-3 rounded-md border border-[rgba(212,81,74,.35)] bg-[rgba(212,81,74,.06)] px-4 py-2.5 text-[13px] text-ink-900" role="alert" data-galat-refund data-error>{{ $message }}</div>@enderror
        @endif
        @php
            // Tombol salin kecil: teks disalin apa adanya (nomor rekening, nominal tanpa titik, tautan)
            $salin = fn (string $teks, string $label, string $data) => '<button type="button" x-data @click="navigator.clipboard?.writeText('.e(json_encode($teks, JSON_UNESCAPED_SLASHES)).').then(() => $store.toasts.tampil('.e(json_encode($label.' disalin')).')).catch(() => $store.toasts.tampil('.e(json_encode($label.' tidak dapat disalin')).', \'#E8AC45\'))" class="ml-1 inline-flex h-6 items-center rounded-full border border-cream-300 bg-cream-50 px-2 text-[11px] font-semibold text-brown-800 hover:bg-cream-200" '.$data.'>Salin</button>';
        @endphp
        <div class="wt-card @container overflow-x-auto shadow-wt-xs">
            <table class="w-full min-w-[1100px] border-collapse">
                <thead><tr><th class="wt-th">Nota</th><th class="wt-th">Pelanggan</th><th class="wt-th text-right">Jumlah</th><th class="wt-th">Alasan</th><th class="wt-th">Cara pengembalian</th><th class="wt-th">Tujuan transfer</th><th class="wt-th">Umur</th><th class="wt-th"></th></tr></thead>
                <tbody>
                    @forelse ($antrean as $p)
                        @php
                            $umur = (int) $p->created_at->startOfDay()->diffInDays(today());
                            $c = $cara[$p->id];
                            $rek = PengembalianDana::rekening($p);
                            $nominal = (string) (int) round((float) $p->amount);
                        @endphp
                        <tr wire:key="rf-{{ $p->id }}" @class(['bg-[rgba(232,172,69,.10)]' => $dipilih?->id === $p->id]) data-baris-refund="{{ $c['kode'] }}">
                            <td class="wt-td whitespace-nowrap">
                                <a href="{{ route('staf.keuangan.nota', ['lihat' => $p->invoice_id]) }}" class="font-semibold text-clay-600">{{ $p->invoice?->invoice_number }}</a>
                                <div class="text-[11px] tabular-nums text-ink-500">{{ $p->payment_code }}@if ($p->kodeAsal()) · asal {{ $p->kodeAsal() }}@endif</div>
                            </td>
                            <td class="wt-td"><div class="font-semibold">{{ $p->invoice?->customer?->full_name }}</div><div class="text-[11px] tabular-nums text-ink-500">{{ $p->invoice?->customer?->phone }}</div></td>
                            <td class="wt-td text-right font-semibold tabular-nums">{{ $rp($p->amount) }}</td>
                            <td class="wt-td max-w-[240px] text-[12px]" data-catatan-refund>{{ PengembalianDana::catatanAlasan($p) }}</td>
                            <td class="wt-td whitespace-nowrap" data-cara-pengembalian="{{ $c['kode'] }}">
                                <span class="wt-lencana {{ $c['warna'] }}">{{ $c['label'] }}</span>
                                <div class="mt-1 text-[11px] text-ink-500">{{ $c['keterangan'] }}</div>
                            </td>
                            <td class="wt-td min-w-[220px] text-[12px]" data-tujuan-transfer>
                                @if ($c['kode'] === 'midtrans')
                                    Kembali ke {{ str_replace('Asal: ', '', $c['keterangan']) }} pemesan (Midtrans)
                                @elseif ($rek && $bolehRefund)
                                    {{-- Manager: rekening lengkap untuk ditransfer, dengan tombol salin --}}
                                    <div class="flex items-center gap-1.5 font-semibold text-ink-900">
                                        @if ($logo = PengembalianDana::logoBank($rek['bank']))<img src="{{ $logo }}" alt="" class="h-4 w-auto max-w-[44px] object-contain">@endif
                                        {{ $rek['bank'] }}
                                    </div>
                                    <div class="mt-0.5 tabular-nums" data-rekening-lengkap>{{ $rek['nomor'] }}{!! $salin($rek['nomor'], 'Nomor rekening', 'data-salin-rekening') !!}</div>
                                    <div class="text-ink-500">a.n. {{ $rek['nama'] }}</div>
                                    <div class="mt-0.5 text-ink-500">Nominal <span class="tabular-nums">{{ $nominal }}</span>{!! $salin($nominal, 'Nominal', 'data-salin-nominal') !!}</div>
                                @elseif ($rek)
                                    {{-- Front Office: 4 angka terakhir --}}
                                    <span data-rekening-samar>{{ $rek['bank'] }} {{ $rek['samar'] }} a.n. {{ $rek['nama'] }}</span>
                                @elseif ($c['kode'] === 'rekening')
                                    <div class="font-semibold text-[#8A5E10]">Tamu belum mengisi rekening</div>
                                    @if ($reservasi = $p->invoice?->reservation)
                                        {{-- Tautan halaman reservasi tamu (tautan bertoken yang sama dengan notifikasi), tempat formulir rekening --}}
                                        <div class="mt-1">{!! str_replace('>Salin<', '>Salin tautan isi rekening<', $salin($reservasi->urlStatus(), 'Tautan isi rekening', 'data-salin-tautan-rekening')) !!}</div>
                                    @endif
                                @else
                                    Diambil tunai di resepsionis
                                @endif
                            </td>
                            <td @class(['wt-td whitespace-nowrap text-[12px]', 'font-semibold text-status-dirty' => $umur >= 7])>{{ $umur === 0 ? 'Hari ini' : $umur.' hari' }}</td>
                            <td class="wt-td whitespace-nowrap text-right">
                                @if ($bolehRefund)
                                    @if ($c['kode'] === 'midtrans')
                                        <button type="button" wire:click="cobaLagi({{ $p->id }})" wire:loading.attr="disabled" class="h-8 rounded border border-clay-500 bg-transparent px-3 text-xs font-bold text-clay-600 hover:bg-[rgba(181,113,74,.08)]" data-coba-refund>Coba refund lagi</button>
                                    @endif
                                    <button type="button" wire:click="mulai({{ $p->id }}, 'selesai')" class="ml-1 h-8 rounded border-0 bg-brown-800 px-3 text-[13px] font-bold sm:text-xs text-cream-50 hover:bg-brown-900" data-tandai-ditransfer>Tandai sudah ditransfer</button>
                                    <button type="button" wire:click="mulai({{ $p->id }}, 'hangus')" class="wt-btn-sm ml-1 h-8 !text-status-dirty" data-tandai-tidak-diambil>Dana tidak dikembalikan</button>
                                @else
                                    <span class="text-[12px] text-ink-500" data-diproses-manager>Diproses Manager</span>
                                @endif
                            </td>
                        </tr>
                        @if ($dipilih?->id === $p->id)
                            <tr wire:key="rf-form-{{ $p->id }}">
                                <td colspan="8" class="wt-td bg-cream-100">
                                    @if ($aksi === 'selesai' && $rek)
                                        {{-- Ringkasan transfer dari rekening tamu --}}
                                        <p class="m-0 mb-3 text-[13px]" data-ringkasan-transfer>
                                            Transfer <strong class="tabular-nums">{{ $rp($p->amount) }}</strong> ke <strong>{{ $rek['bank'] }} {{ $rek['nomor'] }}</strong> a.n. <strong>{{ $rek['nama'] }}</strong>
                                            {!! $salin($rek['nomor'], 'Nomor rekening', 'data-salin-rekening-form') !!}{!! str_replace('>Salin<', '>Salin nominal<', $salin($nominal, 'Nominal', 'data-salin-nominal-form')) !!}
                                        </p>
                                    @endif
                                    <form wire:submit="{{ $aksi === 'hangus' ? 'hanguskan' : 'selesaikan' }}" class="flex flex-wrap items-end gap-3" novalidate>
                                        @if ($aksi === 'selesai')
                                            <x-staf.isian nama="metodeRefund" label="Dikembalikan lewat" wajib class="w-[180px]">
                                                <select wire:model.live="metodeRefund" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('metodeRefund')]) data-metode-refund>
                                                    <option value="">Pilih metode</option>
                                                    @foreach ($metodeRefundPilihan as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                                                </select>
                                            </x-staf.isian>
                                            <x-staf.isian nama="tanggalTransfer" label="Tanggal transfer" wajib class="w-[170px]">
                                                <x-input-tanggal wire:model="tanggalTransfer" :value="$tanggalTransfer" :max="today()->toDateString()" :kelas-isian="$errors->has('tanggalTransfer') ? 'is-invalid' : ''" label="Tanggal transfer" wajib />
                                            </x-staf.isian>
                                            @if ($metodeRefund === 'bank_transfer' && \App\Livewire\Staf\Keuangan\Pembayaran::perluIsiRekening($p))
                                                {{-- Tamu belum mengisi rekening (misalnya diberikan lewat telepon): Manager mengisinya di sini --}}
                                                <div class="flex w-full flex-wrap items-end gap-3" data-isian-rekening-manager>
                                                    <x-staf.isian nama="bank" label="Bank tujuan" wajib class="w-[220px]">
                                                        <x-tamu.pilih-bank name="bank_manager" :nilai="$bank" :galat="$errors->has('bank')" id="bank-refund-{{ $p->id }}" wajib @bank-dipilih="$wire.set('bank', $event.detail)" />
                                                    </x-staf.isian>
                                                    <x-staf.isian nama="nomorRekening" label="Nomor rekening" wajib class="w-[200px]">
                                                        <input type="text" wire:model="nomorRekening" inputmode="numeric" maxlength="30" aria-required="true" @class(['wt-input tabular-nums', 'is-invalid' => $errors->has('nomorRekening')])>
                                                    </x-staf.isian>
                                                    <x-staf.isian nama="namaRekening" label="Nama pemilik rekening" wajib class="min-w-[200px] flex-1">
                                                        <input type="text" wire:model="namaRekening" maxlength="60" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('namaRekening')])>
                                                    </x-staf.isian>
                                                </div>
                                            @endif
                                        @endif
                                        <x-staf.isian nama="catatan" :label="$aksi === 'hangus' ? 'Alasan dana tidak dikembalikan' : 'Nomor bukti transfer (opsional)'" :wajib="$aksi === 'hangus'" class="min-w-[240px] flex-1">
                                            <input type="text" wire:model="catatan" maxlength="100" placeholder="{{ $aksi === 'hangus' ? 'Contoh: tamu tidak bisa dihubungi selama 30 hari' : 'Contoh: nomor referensi dari m-banking' }}" @if ($aksi === 'hangus') aria-required="true" @endif @class(['wt-input', 'is-invalid' => $errors->has('catatan')])>
                                        </x-staf.isian>
                                        <button @class(['h-10 rounded border-0 px-4 text-xs font-bold text-cream-50', 'bg-status-dirty' => $aksi === 'hangus', 'bg-brown-800 hover:bg-brown-900' => $aksi !== 'hangus'])>{{ $aksi === 'hangus' ? 'Konfirmasi dana tidak dikembalikan' : 'Tandai sudah ditransfer' }}</button>
                                        <button type="button" wire:click="tutup" class="wt-btn-sm h-10">Batal</button>
                                    </form>
                                    @error('refund')<p class="m-0 mt-2 text-[13px] text-status-dirty" data-error>{{ $message }}</p>@enderror
                                </td>
                            </tr>
                        @endif
                    @empty
                        <x-staf.baris-kosong kolom="8">Tidak ada dana yang perlu dikembalikan.</x-staf.baris-kosong>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        {{-- Penyaring --}}
        <div class="mb-4 flex flex-wrap items-end gap-3">
            <x-input-tanggal wire:model.live="tanggal" :value="$tanggal" kosong label="Tanggal transaksi" class="w-full min-w-0 flex-1 sm:w-[190px] sm:flex-none" />
            <select wire:model.live="metode" class="wt-input w-full sm:w-[170px]" aria-label="Metode" data-saring-metode>
                <option value="">Semua metode</option>
                @foreach ($kelompokMetode as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select>
            <select wire:model.live="kanal" class="wt-input w-full sm:w-[130px]" aria-label="Kanal">
                <option value="">Semua kanal</option><option value="online">Online</option><option value="manual">Manual</option>
            </select>
            <select wire:model.live="status" class="wt-input w-full sm:w-[140px]" aria-label="Status">
                <option value="">Semua status</option>
                @foreach (Payment::STATUS as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select>
            <select wire:model.live="tujuan" class="wt-input w-full sm:w-[150px]" aria-label="Tujuan">
                <option value="">Semua tujuan</option>
                @foreach (Payment::TUJUAN as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                <option value="refund">Pengembalian</option>
            </select>
            <a href="{{ route('staf.keuangan.pembayaran.cetak', ['tanggal' => $tanggal]) }}" target="_blank" rel="noopener" class="wt-btn-sm ml-auto h-10 hover:no-underline">Cetak rekap</a>
        </div>

        {{-- Rekap kas --}}
        <section class="wt-card mb-5 p-5 shadow-wt-xs" aria-labelledby="rekap-judul" data-rekap>
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="rekap-judul" class="m-0 font-display text-[13px] font-bold uppercase tracking-[.06em]">Rekap kas {{ $rekap['tanggal']->translatedFormat('l, j F Y') }}</h2>
                <span class="text-[12px] text-ink-500">{{ $rekap['jumlah'] }} transaksi berhasil</span>
            </div>
            <div class="grid gap-5 lg:grid-cols-[minmax(0,1fr)_280px]">
                <div class="min-w-0 overflow-x-auto">
                <table class="w-full border-collapse text-[13px]">
                    {{-- Total per metode untuk dicocokkan: tunai dengan kas, transfer dengan mutasi rekening, QRIS/kartu dengan settlement EDC --}}
                    <thead><tr><th class="wt-th">Metode</th><th class="wt-th text-right">Transaksi</th><th class="wt-th text-right">Masuk</th><th class="wt-th text-right">Dikembalikan</th><th class="wt-th text-right">Bersih</th></tr></thead>
                    <tbody>
                        @foreach ($rekap['kelompok'] as $m => $x)
                            <tr wire:key="rekap-{{ $m }}" @class(['bg-[rgba(232,172,69,.10)]' => $metode === $m, 'text-ink-500' => $x['jumlah'] === 0])>
                                <td class="wt-td">
                                    <button type="button" wire:click="$set('metode', '{{ $metode === $m ? '' : $m }}')" class="border-0 bg-transparent p-0 pointer-coarse:min-h-11 pointer-coarse:min-w-11 text-left font-medium text-inherit hover:text-clay-600 hover:underline" title="{{ $metode === $m ? 'Tampilkan semua metode' : 'Tampilkan transaksi '.$x['label'] }}">{{ $x['label'] }}</button>
                                </td>
                                <td class="wt-td text-right tabular-nums">{{ $x['jumlah'] }}</td>
                                <td class="wt-td text-right tabular-nums">{{ $rp($x['masuk']) }}</td>
                                <td class="wt-td text-right tabular-nums">{{ $x['keluar'] > 0 ? '−'.$rp($x['keluar']) : '—' }}</td>
                                <td class="wt-td text-right font-semibold tabular-nums" data-rekap-metode="{{ $m }}">{{ $rp($x['bersih']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>
                <dl class="m-0 flex flex-col gap-2 rounded bg-cream-100 px-4 py-3 text-[13px]">
                    <div class="flex justify-between"><dt class="text-ink-500">Online</dt><dd class="m-0 tabular-nums">{{ $rp($rekap['kanal']['online']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">Manual</dt><dd class="m-0 tabular-nums">{{ $rp($rekap['kanal']['manual']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">Total masuk</dt><dd class="m-0 tabular-nums">{{ $rp($rekap['masuk']) }}</dd></div>
                    <div class="flex justify-between"><dt class="text-ink-500">Pengembalian dana</dt><dd class="m-0 tabular-nums">−{{ $rp($rekap['refund']) }}</dd></div>
                    <div class="flex justify-between border-t border-cream-300 pt-2 font-semibold"><dt>Total bersih</dt><dd class="m-0 font-display text-[17px] font-extrabold tabular-nums" data-bersih>{{ $rp($rekap['bersih']) }}</dd></div>
                </dl>
            </div>
        </section>

        <div class="wt-card @container overflow-x-auto shadow-wt-xs">
            <table class="w-full min-w-[1000px] border-collapse">
                <thead><tr><th class="wt-th">Kode</th><th class="wt-th">Waktu</th><th class="wt-th">Nota</th><th class="wt-th">Tujuan</th><th class="wt-th">Metode</th><th class="wt-th">Kanal</th><th class="wt-th">Status</th><th class="wt-th text-right">Jumlah</th><th class="wt-th">Penerima</th></tr></thead>
                <tbody>
                    @forelse ($transaksi as $p)
                        <tr wire:key="pay-{{ $p->id }}">
                            <td class="wt-td whitespace-nowrap font-semibold tabular-nums">{{ $p->payment_code }}</td>
                            <td class="wt-td whitespace-nowrap text-[13px] tabular-nums">{{ ($p->paid_at ?? $p->created_at)?->format('H.i') }}</td>
                            <td class="wt-td whitespace-nowrap">
                                @if ($p->invoice)
                                    <a href="{{ route('staf.keuangan.nota', ['lihat' => $p->invoice_id]) }}" class="font-semibold text-clay-600">{{ $p->invoice->invoice_number }}</a>
                                    <div class="text-[11px] text-ink-500">{{ $p->invoice->customer?->full_name }}</div>
                                @elseif ($p->billingStatement)
                                    Tagihan bulanan {{ $p->billingStatement->statement_number }}
                                @endif
                            </td>
                            <td class="wt-td text-[13px]">{{ $p->transaction_type === 'refund' ? 'Pengembalian' : (Payment::TUJUAN[$p->payment_purpose] ?? $p->payment_purpose) }}</td>
                            <td class="wt-td text-[13px]">
                                {{ $p->labelMetode() }}
                                @if ($p->transaction_type === 'refund' && $p->status === 'success')
                                    <div class="text-[11px] text-ink-500" data-cara-refund>{{ PengembalianDana::otomatis($p) && $p->channel === 'online' ? 'Midtrans otomatis' : 'Manual · '.$p->labelMetode() }}</div>
                                @endif
                                @if ($detail = \App\Services\Keuangan\DetailBayar::ringkas($p))
                                    <div class="text-[11px] text-ink-500" data-detail-bayar>{{ $detail }}</div>
                                @endif
                            </td>
                            <td class="wt-td text-[13px]">{{ $p->channel === 'online' ? 'Online' : 'Manual' }}</td>
                            <td class="wt-td"><span class="wt-lencana {{ $warnaStatus[$p->status] ?? 'wt-lencana-netral' }}">{{ $p->labelStatus() }}</span></td>
                            <td @class(['wt-td text-right font-semibold tabular-nums', 'text-status-dirty' => $p->transaction_type === 'refund'])>{{ $p->transaction_type === 'refund' ? '−' : '' }}{{ $rp($p->amount) }}</td>
                            <td class="wt-td text-[13px]">{{ $p->receivedBy?->name ?? ($p->channel === 'online' ? 'Midtrans' : '—') }}</td>
                        </tr>
                    @empty
                        <x-staf.baris-kosong kolom="9">Tidak ada transaksi pada tanggal ini.</x-staf.baris-kosong>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $transaksi->links('partials.halaman') }}
    @endif
</div>
