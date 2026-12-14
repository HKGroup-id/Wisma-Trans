{{--
    Ringkasan instansi pengajuan (PengajuanInstansi::infoInstansi): status verifikasi instansi, status konfirmasi PIC sebagai
    pegawai instansi (verifikasi dua tingkat, Institution::hakPenuh), menginap sebelumnya, tagihan yang pernah lewat jatuh
    tempo, surat, dan PIC yang terhubung ke instansi lain. Verifikasi hanya Manager (verify-institution), dengan catatan wajib;
    dari sebuah pengajuan PIC-nya ikut dikonfirmasi bila dicentang. Variabel: $i (info), $bolehVerifikasi, $verifikasiId,
    $verifikasiReservasiId, $ikutKonfirmasiPic, $formDiTempatLain (opsional: tombol dan isian verifikasi tampil di kotak batas malam).
--}}
@php $inst = $i['instansi']; @endphp
<div class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-[12px]" data-info-instansi>
    {{-- $akan (panel Setujui, instansi baru): lencana berubah selama kotak verifikasi/konfirmasi PIC lengkap, belum disimpan --}}
    @php $akan = $akan ?? null; @endphp
    @if ($akan['verifikasi'] ?? false)
        <span class="wt-lencana bg-[rgba(92,158,103,.16)] text-status-available" data-status-instansi="akan">Akan diverifikasi</span>
    @else
        <x-staf.status-instansi :instansi="$inst" />
    @endif
    @if (($akan['pic'] ?? false) && ! $i['picDikonfirmasi'])
        <span class="wt-lencana bg-[rgba(92,158,103,.16)] text-status-available" data-status-pic="akan">PIC akan dikonfirmasi</span>
    @else
        <span @class(['wt-lencana', 'bg-[rgba(92,158,103,.16)] text-status-available' => $i['picDikonfirmasi'], 'bg-[rgba(232,172,69,.2)] text-[#7A520C]' => ! $i['picDikonfirmasi']])
              data-status-pic="{{ $i['picDikonfirmasi'] ? 'dikonfirmasi' : 'belum' }}">{{ $i['picDikonfirmasi'] ? 'PIC dikonfirmasi' : 'PIC belum dikonfirmasi' }}</span>
    @endif
    @if ($inst)
        <span class="text-ink-500">{{ $i['menginap'] }} kali menginap</span>
        <span @class(['text-ink-500' => ! $i['telat'], 'font-semibold text-status-dirty' => $i['telat']])>· {{ $i['telat'] }} tagihan pernah lewat jatuh tempo</span>
    @endif
    @if ($i['surat'])
        <a href="{{ $i['surat'] }}" target="_blank" rel="noopener" class="font-semibold text-clay-600" data-lihat-surat>Lihat surat</a>
    @else
        <span class="text-ink-500" data-tanpa-surat>Tanpa surat</span>
    @endif
    @if ($i['perluVerifikasi'] ?? false)<span @class(['wt-lencana bg-[rgba(232,172,69,.2)] text-[#7A520C]', 'line-through opacity-60' => ($akan['verifikasi'] ?? false) && ($akan['pic'] ?? false)]) data-perlu-verifikasi-malam>Perlu verifikasi (lebih dari {{ \App\Models\Institution::batasMalamBaru() }} malam)</span>@endif
    @if ($i['picLain'])<span class="wt-lencana bg-[rgba(232,172,69,.2)] text-[#7A520C]" data-pic-lain title="PIC juga terhubung ke {{ $i['picLain'] }}; hubungan lama tidak dipindah">PIC terhubung ke {{ $i['picLain'] }}</span>@endif
    @if ($inst && ! $inst->terverifikasi() && $bolehVerifikasi && $verifikasiId !== $inst->id && ! ($formDiTempatLain ?? false))
        <button type="button" wire:click="mulaiVerifikasi({{ $inst->id }}, {{ $i['reservasi'] }})" class="wt-btn-sm h-7" data-tombol-verifikasi-instansi>Verifikasi instansi</button>
    @endif
</div>
@if ($inst && $verifikasiId === $inst->id && ! ($formDiTempatLain ?? false))
    <div class="mt-2 rounded-md border border-cream-300 bg-cream-100 p-3" data-form-verifikasi-instansi>
        <p class="m-0 mb-2 text-[12px] text-ink-500">Telepon nomor kantor yang Anda cari sendiri (situs resmi/Google Maps), bukan nomor PIC.</p>
        <x-staf.isian nama="catatanVerifikasi" label="Catatan verifikasi" wajib>
            <input type="text" wire:model="catatanVerifikasi" maxlength="255" aria-required="true" placeholder="Contoh: Telepon 0474-321xxx (nomor dari situs resmi), dijawab Bu Sari bagian umum"
                   @class(['wt-input', 'is-invalid' => $errors->has('catatanVerifikasi')])>
        </x-staf.isian>
        @include('livewire.staf.partials.centang-ikut-pic', ['nama' => $i['namaPic'], 'untuk' => $i['reservasi']])
        <div class="mt-2 flex gap-2">
            <button type="button" wire:click="simpanVerifikasi" wire:loading.attr="disabled" class="h-9 rounded border-0 bg-brown-800 px-3 text-xs font-bold text-cream-50 hover:bg-brown-900" data-simpan-verifikasi>Simpan verifikasi</button>
            <button type="button" wire:click="batalVerifikasi" class="wt-btn-sm h-9">Batal</button>
        </div>
    </div>
@endif
