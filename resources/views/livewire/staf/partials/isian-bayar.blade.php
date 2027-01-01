{{--
    Pencatatan pembayaran manual di meja (trait App\Livewire\Staf\Concerns\IsianBayar). Tampil langsung di halaman, bukan modal.
    Variabel: $sisa (float), $total (?float), $dibayar (?float), $aksi (method Livewire, bawaan "bayar"), $tombol (label),
    $metodeBoleh (bawaan PembayaranService::METODE), $riwayat (?Collection<Payment>), $batal (?string method batal),
    $pilihNota (?array nilai => label untuk properti notaBayar), $ringkasan (bawaan true),
    $nominal (bawaan true; false = selalu melunasi $sisa, tanpa isian nominal, misalnya pesanan makanan),
    $tanpaForm (bawaan false; true = isian saja tanpa <form> dan tombol, untuk disisipkan di form lain seperti Kasir F&B),
    $idForm (?string id <form>, supaya tombol di luar form bisa mengirimnya lewat atribut form=), $kelasTombol (kelas tambahan
    baris tombol, misalnya max-lg:hidden bila tombolnya pindah ke bilah bawah), $tataHp (bawaan false; true = metode 2 kolom
    dan isian selebar penuh sampai sm, bukan sampai 420px).
--}}
@php
    use App\Services\Keuangan\DetailBayar;
    use App\Services\Keuangan\PembayaranService;
    use App\Services\Reservasi\FolioService;

    $rp = fn ($n) => FolioService::rp($n);
    $aksi ??= 'bayar';
    $tombol ??= 'Catat pembayaran';
    $metodeBoleh ??= PembayaranService::METODE;
    $riwayat ??= null;
    $batal ??= null;
    $ringkasan ??= true;
    $total ??= null;
    $dibayar ??= null;
    $nominal ??= true;
    $tanpaForm ??= false;
    $idForm ??= null;
    $kelasTombol ??= '';
    $tataHp ??= false;
    // Titik pecah kolom: bawaan 420px; $tataHp memakai sm (640px). Kelas ditulis utuh supaya terbaca Tailwind.
    $kolom = $tataHp
        ? ['metode' => 'sm:grid-cols-3', 'dua' => 'sm:grid-cols-2', 'rentang' => 'sm:col-span-2', 'tiga' => 'sm:grid-cols-3']
        : ['metode' => 'min-[420px]:grid-cols-3', 'dua' => 'min-[420px]:grid-cols-2', 'rentang' => 'min-[420px]:col-span-2', 'tiga' => 'min-[420px]:grid-cols-3'];
    // 'qris_meja' (BayarWalkIn): QRIS Midtrans di meja, tanpa isian; QR tampil setelah tombol ditekan
    $urutan = array_values(array_intersect(['cash', 'bank_transfer', 'qris', 'qris_meja', 'debit_card', 'credit_card'], array_keys($metodeBoleh)));
    $kartu = in_array($metode, ['debit_card', 'credit_card'], true);
@endphp
<div class="flex flex-col gap-3" data-isian-bayar>
    @if ($ringkasan)
        <dl class="m-0 flex flex-col gap-1 rounded-lg bg-cream-100 px-3.5 py-3 text-[13px]" data-ringkasan-bayar>
            @if ($total !== null)
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Total tagihan</dt><dd class="m-0 tabular-nums">{{ $rp($total) }}</dd></div>
            @endif
            @if ($dibayar !== null)
                <div class="flex justify-between gap-3"><dt class="text-ink-500">Sudah dibayar</dt><dd class="m-0 tabular-nums">{{ $rp($dibayar) }}</dd></div>
            @endif
            <div class="mt-1 flex items-baseline justify-between gap-3 border-t border-cream-300 pt-2">
                <dt class="font-semibold">Sisa yang harus dibayar</dt>
                <dd class="m-0 font-display text-[20px] sm:text-[22px] font-extrabold tabular-nums" data-sisa-bayar>{{ $rp($sisa) }}</dd>
            </div>
        </dl>
    @endif

    @if ($tanpaForm)
    <div class="flex flex-col gap-3">
    @else
    <form wire:submit="{{ $aksi }}"{!! $idForm ? ' id="'.e($idForm).'"' : '' !!} class="flex flex-col gap-3" novalidate>
    @endif
        @if (! empty($pilihNota))
            {{-- Beberapa nota dibayar di meja (misalnya nota kamar dan nota layanan tamu_bayar) --}}
            <x-staf.isian nama="notaBayar" label="Nota yang dibayar" wajib>
                <select wire:model.live="notaBayar" aria-required="true" class="wt-input" data-pilih-nota>
                    @foreach ($pilihNota as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
                </select>
            </x-staf.isian>
        @endif

        <fieldset class="m-0 min-w-0 border-0 p-0">
            <legend class="wt-field-label mb-1.5 p-0">Metode <x-tanda-wajib /></legend>
            <div class="grid grid-cols-2 gap-1 rounded-lg border border-cream-300 bg-cream-100 p-1 {{ $kolom['metode'] }}" role="radiogroup" data-pil-metode>
                @foreach ($urutan as $v)
                    <label class="min-w-0 cursor-pointer" wire:key="metode-{{ $v }}">
                        <input type="radio" wire:model.live="metode" value="{{ $v }}" aria-required="true" class="peer sr-only" data-metode="{{ $v }}">
                        <span class="flex h-9 items-center justify-center truncate rounded-md px-2 text-[13px] font-medium text-ink-900 hover:bg-white peer-checked:bg-brown-800 peer-checked:font-semibold peer-checked:text-cream-50 peer-focus-visible:ring-2 peer-focus-visible:ring-clay-500">{{ $metodeBoleh[$v] }}</span>
                    </label>
                @endforeach
            </div>
            @error('metode')<p class="m-0 mt-1 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
        </fieldset>

        @if ($nominal)
        <x-staf.isian nama="jumlah" label="Nominal dicatat" :bantuan="'Kosongkan untuk melunasi '.$rp($sisa).'. Boleh lebih kecil untuk pembayaran sebagian.'">
            {{-- Pemisah ribuan saat diketik; server membuang selain angka --}}
            <input type="text" wire:model="jumlah" inputmode="numeric" placeholder="{{ number_format($sisa, 0, ',', '.') }}"
                   x-on:input="const a = $el.value.replace(/\D/g, ''); $el.value = a ? Number(a).toLocaleString('id-ID') : ''"
                   @class(['wt-input tabular-nums', 'is-invalid' => $errors->has('jumlah')]) data-isian-jumlah>
        </x-staf.isian>
        @else
            @error('jumlah')<p class="m-0 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
        @endif

        @if ($metode === 'cash')
            <div class="grid gap-3 {{ $kolom['dua'] }}" data-isian-tunai>
                <x-staf.isian nama="diterima" label="Uang diterima" wajib>
                    <input type="text" wire:model="diterima" inputmode="numeric"
                           x-on:input="const a = $el.value.replace(/\D/g, ''); $el.value = a ? Number(a).toLocaleString('id-ID') : ''"
                           aria-required="true" @class(['wt-input tabular-nums', 'is-invalid' => $errors->has('diterima')]) data-isian-diterima>
                </x-staf.isian>
                <div class="min-w-0">
                    <span class="wt-field-label mb-1.5 block">Kembalian</span>
                    {{-- Dihitung di peramban dari isian; server menghitung ulang saat disimpan --}}
                    <div class="flex h-10 items-center rounded-lg bg-cream-100 px-3 font-display text-[15px] font-extrabold tabular-nums" data-kembalian
                         x-text="(() => { const n = (s) => Number(String(s || '').replace(/\D/g, '')); const j = n($wire.jumlah) || {{ (int) round($sisa) }}; const d = n($wire.diterima); if (! d) return '—'; const k = d - j; return k >= 0 ? 'Rp' + k.toLocaleString('id-ID') : 'Kurang Rp' + (-k).toLocaleString('id-ID'); })()">—</div>
                </div>
            </div>
        @elseif ($metode === 'bank_transfer')
            <div class="grid gap-3 {{ $kolom['dua'] }}" data-isian-transfer>
                <x-staf.isian nama="bankPengirim" label="Bank pengirim" wajib>
                    <input type="text" wire:model="bankPengirim" list="daftar-bank-pengirim" maxlength="40" autocomplete="off" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('bankPengirim')])>
                    <datalist id="daftar-bank-pengirim">@foreach (DetailBayar::bankPengirim() as $b)<option value="{{ $b }}"></option>@endforeach</datalist>
                </x-staf.isian>
                <x-staf.isian nama="namaPengirim" label="Nama pengirim" wajib>
                    <input type="text" wire:model="namaPengirim" maxlength="80" autocomplete="off" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('namaPengirim')])>
                </x-staf.isian>
                <x-staf.isian nama="referensi" label="Nomor referensi (opsional)" :class="$kolom['rentang']">
                    <input type="text" wire:model="referensi" maxlength="40" autocomplete="off" @class(['wt-input', 'is-invalid' => $errors->has('referensi')])>
                </x-staf.isian>
            </div>
            @if ($rek = DetailBayar::rekeningTujuan())
                <p class="m-0 text-[12px] text-ink-500">Rekening tujuan: <span class="font-semibold text-ink-900">{{ $rek }}</span></p>
            @endif
        @elseif ($metode === 'qris_meja')
            <p class="m-0 rounded-lg bg-cream-100 px-3 py-2 text-[12px] leading-relaxed text-ink-500" data-isian-qris-meja>QRIS Midtrans senilai {{ $rp($sisa) }} ditampilkan untuk dipindai tamu; status diperiksa otomatis.</p>
        @elseif ($metode === 'qris')
            <x-staf.isian nama="referensi" label="Nomor referensi/RRN dari struk" wajib data-isian-qris>
                <input type="text" wire:model="referensi" maxlength="40" autocomplete="off" aria-required="true" @class(['wt-input tabular-nums', 'is-invalid' => $errors->has('referensi')])>
            </x-staf.isian>
        @elseif ($kartu)
            <div class="grid gap-3 {{ $kolom['tiga'] }}" data-isian-kartu>
                <x-staf.isian nama="mesinEdc" label="Mesin EDC" wajib>
                    <select wire:model="mesinEdc" aria-required="true" @class(['wt-input', 'is-invalid' => $errors->has('mesinEdc')])>
                        <option value="">Pilih</option>
                        @foreach (DetailBayar::mesinEdc() as $b)<option value="{{ $b }}">{{ $b }}</option>@endforeach
                    </select>
                </x-staf.isian>
                <x-staf.isian nama="digitKartu" label="4 digit terakhir" wajib>
                    {{-- Hanya 4 digit terakhir; nomor kartu lengkap, CVV, dan masa berlaku tidak diminta --}}
                    <input type="text" wire:model="digitKartu" inputmode="numeric" maxlength="4" autocomplete="off" placeholder="1234"
                           aria-required="true" @class(['wt-input tabular-nums', 'is-invalid' => $errors->has('digitKartu')]) data-isian-digit>
                </x-staf.isian>
                <x-staf.isian nama="approval" label="Nomor approval" wajib>
                    <input type="text" wire:model="approval" inputmode="numeric" maxlength="12" autocomplete="off"
                           aria-required="true" @class(['wt-input tabular-nums', 'is-invalid' => $errors->has('approval')])>
                </x-staf.isian>
            </div>
        @endif

        @unless ($tanpaForm)
        <div class="flex flex-wrap gap-2{{ $kelasTombol !== '' ? ' '.$kelasTombol : '' }}">
            <button type="submit" wire:loading.attr="disabled" wire:target="{{ $aksi }}" class="h-10 flex-1 rounded-lg border-0 bg-brown-800 px-4 text-[13px] font-semibold text-cream-50 hover:bg-brown-900 disabled:opacity-70" data-tombol-catat-bayar>
                <span wire:loading.remove wire:target="{{ $aksi }}">{{ $tombol }}</span><span wire:loading wire:target="{{ $aksi }}">Menyimpan…</span>
            </button>
            @if ($batal)
                <button type="button" wire:click="{{ $batal }}" class="h-10 rounded-lg border border-cream-300 bg-white px-4 text-[13px] font-semibold text-brown-800 hover:bg-cream-100">Batal</button>
            @endif
        </div>
        @endunless
    @if ($tanpaForm)
    </div>
    @else
    </form>
    @endif

    @if ($riwayat && $riwayat->isNotEmpty())
        <div class="border-t border-cream-200 pt-3" data-riwayat-bayar>
            <div class="wt-field-label mb-1.5">Pembayaran tercatat</div>
            <ul class="m-0 flex list-none flex-col gap-2 p-0 text-[12px]">
                @foreach ($riwayat as $p)
                    <li class="flex items-start justify-between gap-3" wire:key="riwayat-bayar-{{ $p->id }}">
                        <span class="min-w-0">
                            <span class="block font-medium text-ink-900">{{ $p->transaction_type === 'refund' ? 'Pengembalian' : $p->labelMetode() }}{{ $p->status === 'pending' ? ' · menunggu' : '' }}</span>
                            <span class="block text-ink-500">{{ ($p->paid_at ?? $p->created_at)?->translatedFormat('j M, H.i') }}{{ $p->receivedBy ? ' · '.$p->receivedBy->name : ($p->channel === 'online' ? ' · Midtrans' : '') }}</span>
                            @if ($p->note)<span class="block wrap-break-word text-ink-500" data-detail-bayar>{{ $p->note }}</span>@endif
                        </span>
                        <span class="flex-none font-semibold tabular-nums">{{ $p->transaction_type === 'refund' ? '−' : '' }}{{ $rp($p->amount) }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
