{{--
    Status pengembalian dana untuk tamu (App\Services\Keuangan\PengembalianDana::status):
    selesai (otomatis lewat Midtrans atau transfer manual), proses (menunggu transfer / refund otomatis dicoba ulang),
    rekening (menunggu rekening tujuan: formulir). $bolehIsi: pemesan dengan token (bukan mode lihat atau tautan bagikan).
--}}
@php
    $kuning = 'inline-flex rounded-full bg-[rgba(232,172,69,.18)] px-2.5 py-0.5 text-xs font-semibold text-[#8A5E10]';
    $rek = $kembali['rekening'];
    $bukaForm = $errors->hasAny(['bank', 'nomor_rekening', 'nama_rekening']);
    // Rekening tersimpan dengan bank di luar daftar (data lama): tamu memilih ulang dari daftar
    $bankAwal = old('bank', $rek && in_array($rek['bank'], \App\Services\Keuangan\PengembalianDana::BANK, true) ? $rek['bank'] : '');
@endphp
<div data-status-dana="{{ $kembali['status'] }}" x-data="{ ubahRekening: @js($bukaForm) }">
    @if ($kembali['status'] === 'selesai')
        <span class="inline-flex rounded-full bg-[rgba(92,158,103,.16)] px-2.5 py-0.5 text-xs font-semibold text-status-available">Sudah dikembalikan {{ $kembali['tanggal'] }}</span>
        @if ($kembali['otomatis'])
            <p class="mb-0 mt-1.5 text-ink-900">Dikembalikan ke {{ $kembali['metode'] }} pada {{ $kembali['tanggal'] }}. Dana masuk sesuai waktu proses bank atau penyedia {{ $kembali['metode'] }}.</p>
        @elseif ($kembali['tujuan'])
            <p class="mb-0 mt-1.5 text-ink-900">ke {{ $kembali['tujuan'] }}</p>
        @endif
    @elseif ($kembali['status'] === 'proses')
        <span class="{{ $kuning }}">Sedang diproses</span>
        @if ($rek)
            <p class="mb-0 mt-1.5 text-ink-900" data-rekening-diterima>Data rekening diterima. Dana dikirim ke {{ $rek['bank'] }} {{ $rek['samar'] }} a.n. {{ $rek['nama'] }}.</p>
            @if ($bolehIsi)
                <button type="button" x-show="! ubahRekening" @click="ubahRekening = true" class="mt-1.5 rounded border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:text-clay-500 hover:underline">Ubah rekening</button>
            @endif
        @else
            <p class="mb-0 mt-1.5 text-ink-900">Pengembalian lewat {{ $kembali['metode'] }} sedang kami proses ulang. Kami kabari lewat WhatsApp setelah selesai.</p>
        @endif
    @else
        <span class="{{ $kuning }}" data-perlu-rekening>Isi rekening tujuan agar kami bisa mengembalikan dana</span>
        @unless ($bolehIsi)
            <p class="mb-0 mt-1.5 text-ink-900">Rekening tujuan diisi pemesan lewat tautan reservasi dari WhatsApp atau email.</p>
        @endunless
    @endif

    {{-- Lewat token: rekening tujuan menunggu konfirmasi nomor WhatsApp pemesan (formulirnya di sini, atau di kartu Kelola
         reservasi bila kartu itu tampil: $formHp false) --}}
    @if ($bolehIsi && ($perluHp ?? false) && ($kembali['status'] === 'rekening' || ($kembali['status'] === 'proses' && $rek)))
        <div class="mt-3" data-rekening-perlu-hp>
            @if ($formHp ?? true)
                @include('tamu.partials.konfirmasi-hp', ['untuk' => 'mengisi atau mengubah rekening pengembalian'])
            @else
                <p class="m-0 text-ink-500">Konfirmasi nomor WhatsApp pemesan di kartu <a href="#konfirmasi-hp" class="font-semibold text-clay-600 underline underline-offset-2">Kelola reservasi</a> untuk mengisi rekening.</p>
            @endif
        </div>
    {{-- Formulir rekening tujuan: wajib saat menunggu rekening, bisa diubah selama belum dikembalikan --}}
    @elseif ($bolehIsi && ($kembali['status'] === 'rekening' || ($kembali['status'] === 'proses' && $rek)))
        <form method="POST" action="{{ route('reservasi.rekening', ['kode' => $r->reservation_code]) }}" novalidate data-form-rekening
              @if ($kembali['status'] === 'proses') x-show="ubahRekening" x-cloak @endif
              class="mt-3 grid gap-3 rounded-lg border border-cream-300 bg-cream-100 p-4 sm:grid-cols-2">
            @csrf
            <input type="hidden" name="t" value="{{ $token }}">
            <div class="font-display text-[12px] font-bold uppercase tracking-[.08em] sm:col-span-2">Rekening tujuan pengembalian</div>
            <div class="block">
                <span class="wt-field-label mb-1.5 block" id="bank-tujuan-label">Bank <x-tanda-wajib /></span>
                <x-tamu.pilih-bank id="bank-tujuan" :nilai="$bankAwal" :galat="$errors->has('bank')" wajib />
                @error('bank')<span class="mt-1 block text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
            </div>
            <label class="block">
                <span class="wt-field-label mb-1.5 block">Nomor rekening <x-tanda-wajib /></span>
                <input type="text" name="nomor_rekening" inputmode="numeric" autocomplete="off" maxlength="24" value="{{ old('nomor_rekening') }}"
                       placeholder="Hanya angka" aria-required="true" @class(['wt-input h-11 tabular-nums', 'is-invalid' => $errors->has('nomor_rekening')])>
                @error('nomor_rekening')<span class="mt-1 block text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
            </label>
            <label class="block">
                <span class="wt-field-label mb-1.5 block">Nama pemilik rekening <x-tanda-wajib /></span>
                <input type="text" name="nama_rekening" maxlength="60" autocomplete="name" value="{{ old('nama_rekening', $rek['nama'] ?? '') }}"
                       aria-required="true" @class(['wt-input h-11', 'is-invalid' => $errors->has('nama_rekening')])>
                @error('nama_rekening')<span class="mt-1 block text-xs font-medium text-status-dirty" role="alert" data-error>{{ $message }}</span>@enderror
            </label>
            <div class="flex flex-wrap items-center gap-2 sm:col-span-2">
                <button class="h-10 rounded border-0 bg-clay-500 px-5 font-display text-xs font-bold uppercase tracking-[.08em] text-cream-50 hover:bg-clay-600">Kirim data rekening</button>
                @if ($kembali['status'] === 'proses')
                    <button type="button" @click="ubahRekening = false" class="h-10 rounded border border-cream-300 bg-transparent px-4 text-[13px] text-brown-800 hover:bg-cream-200">Batal</button>
                @endif
            </div>
        </form>
    @endif
</div>
