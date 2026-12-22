{{--
    Surat tagihan resmi setelah tagihan diterbitkan (nota jatuh tempo setelah check-out atau tagihan bulanan), bila total
    di atas institution_letter_threshold. $t = Invoice|BillingStatement, $jenis = nota|bulanan.
--}}
@php
    use App\Models\BillingReminder;
    use App\Services\Keuangan\PengingatPenagihan;
    use App\Services\Reservasi\FolioService;

    $surat = BillingReminder::where($jenis === 'nota' ? 'invoice_id' : 'billing_statement_id', $t->id)
        ->where('channel', 'letter')->where('status', 'sent')->latest('sent_at')->first();
@endphp
<div class="flex flex-wrap items-center gap-2 rounded border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.10)] px-4 py-3 text-[13px] text-[#7A520C]" data-surat>
    <span class="min-w-0 flex-1">
        Total di atas {{ FolioService::rp(PengingatPenagihan::ambangSurat()) }}: kirim juga surat tagihan ke kantor instansi.
        @if ($surat)
            <span class="block text-[12px]" data-surat-terkirim>Surat dicatat terkirim {{ $surat->sent_at?->translatedFormat('j M Y H.i') }}.</span>
        @endif
    </span>
    <a href="{{ route('staf.keuangan.surat-tagihan', ['jenis' => $jenis, 'id' => $t->id]) }}" target="_blank" rel="noopener" class="wt-btn-sm h-9 hover:no-underline">Cetak surat tagihan</a>
    <button type="button" wire:click="suratTerkirim" wire:loading.attr="disabled" wire:target="suratTerkirim" class="h-9 rounded border-0 bg-brown-800 px-3 text-xs font-bold text-cream-50">Tandai surat terkirim</button>
</div>
