{{-- Potongan untuk semua kamar (panel Setujui / Reservasi instansi langsung), di atas baris "Kamar dipilih";
     potongan per kamar ada di baris tiap kamar --}}
<div class="rounded-xl border border-cream-300 bg-cream-100 p-3.5" data-potongan-bersama>
    <h5 class="m-0 text-[13px] font-bold text-ink-900">Potongan untuk semua kamar</h5>
    <p class="mb-2.5 mt-0.5 text-[12px] text-ink-500">Diterapkan ke tiap kamar di bawah, lalu bisa diubah per kamar.{{ $bersamaAktif && $nSendiri > 0 ? ' '.$nSendiri.' kamar diatur sendiri.' : '' }}</p>
    <div class="flex flex-col gap-2.5 sm:flex-row sm:flex-wrap sm:items-center">
        <div class="inline-flex flex-wrap self-start rounded-md border border-cream-300 bg-cream-50 p-0.5" role="radiogroup" aria-label="Jenis potongan untuk semua kamar">
            @foreach ($labelPotongan as $nilaiJenis => $labelJenis)
                <button type="button" wire:click="jenisBersama('{{ $nilaiJenis }}')" role="radio" aria-checked="{{ $potonganBersama['jenis'] === $nilaiJenis ? 'true' : 'false' }}"
                        @class(['h-8 rounded border-0 px-3 text-xs font-semibold transition',
                            'bg-brown-800 text-cream-50 shadow-wt-xs' => $potonganBersama['jenis'] === $nilaiJenis,
                            'bg-transparent text-ink-500 hover:text-ink-900' => $potonganBersama['jenis'] !== $nilaiJenis])>{{ $labelJenis }}</button>
            @endforeach
        </div>
        @if (in_array($potonganBersama['jenis'], ['percent', 'amount'], true))
            <label class="flex items-center gap-2 text-xs text-ink-500">
                <span class="relative">
                    @if ($potonganBersama['jenis'] === 'amount')<span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[12px] sm:text-[13px] text-ink-500">Rp</span>@endif
                    <input type="number" min="0" @if ($potonganBersama['jenis'] === 'percent') max="100" step="0.5" @else step="1000" @endif wire:model.live.debounce.400ms="potonganBersama.nilai"
                           placeholder="{{ $potonganBersama['jenis'] === 'percent' ? '10' : '50000' }}" aria-label="Besar potongan untuk semua kamar"
                           class="wt-input h-9 w-[140px] tabular-nums {{ $potonganBersama['jenis'] === 'amount' ? 'pl-9' : 'pr-8' }} {{ $errors->has('potonganBersama.nilai') ? 'is-invalid' : '' }}">
                    @if ($potonganBersama['jenis'] === 'percent')<span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[12px] sm:text-[13px] text-ink-500">%</span>@endif
                </span>
                {{ $potonganBersama['jenis'] === 'percent' ? 'dari harga kamar' : 'per kamar per malam' }}
            </label>
        @endif
        <button type="button" wire:click="terapkanBersama" @if ($nSendiri > 0) wire:confirm="Timpa potongan {{ $nSendiri }} kamar yang diatur sendiri?" @endif
                class="h-9 self-start rounded border-0 bg-brown-800 px-4 text-xs font-semibold text-cream-50 hover:bg-brown-900 sm:ml-auto" data-terapkan-semua>Terapkan ke semua kamar</button>
    </div>
    @error('potonganBersama.nilai')<div class="mt-1.5 text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</div>@enderror
</div>
