@php
    use Illuminate\Support\Str;

    // Nilai awal isian (jam selalu HH:MM seperti yang dikirim pemilih jam)
    $nilai = $settings->map(fn ($s) => $s->type === 'time' ? substr((string) $s->value, 0, 5) : (string) $s->value)->all();

    $bagian = collect($kelompok)->keys()->mapWithKeys(fn ($j) => ['bagian-'.Str::slug($j) => $j]);

    // Teks "Saat ini" pertama (sebelum Alpine jalan), sama dengan saatIni() di pengaturanWisma
    $pukul = ' pukul '.str_replace(':', '.', $nilai['check_in_time'] ?? '14:00');
    $saatIni = fn (string $k) => match (true) {
        ! ctype_digit((string) ($nilai[$k] ?? '')) => '',
        $k === 'reschedule_min_days' => 'Saat ini: paling lambat '.((int) $nilai[$k] === 0 ? 'hari kedatangan' : 'H-'.(int) $nilai[$k]).$pukul,
        $k === 'reschedule_max_days' => 'Saat ini: paling jauh '.(int) $nilai[$k].' hari setelah tanggal masuk awal',
        $k === 'cancellation_min_days' => 'Saat ini: paling lambat H-'.((int) $nilai[$k] + 1).$pukul,
        default => '',
    };

    $isian = 'h-11 rounded-xl border-[#E5DACB] bg-white text-[14px] text-[#2B211A]';
    $tanpaPutar = '[appearance:textfield] [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none';
    $diubah = '!border-clay-500 shadow-[0_0_0_3px_rgba(181,113,74,.14)]';
    $tombolBatal = 'inline-flex h-11 items-center rounded-xl border border-[#E5DACB] bg-white px-4 text-[13.5px] font-medium text-[#2B211A] transition-colors hover:bg-[#F5F0E8] disabled:cursor-not-allowed disabled:opacity-50';
    $tombolSimpan = 'inline-flex h-11 items-center rounded-xl border-0 bg-[#2B211A] px-5 text-[13.5px] font-semibold text-[#FAF7F2] transition-colors hover:bg-[#3D3027] disabled:cursor-not-allowed disabled:opacity-40';
@endphp

<x-layouts.staf title="Pengaturan">
<div x-data="pengaturanWisma(@js(['nilai' => $nilai, 'bagian' => $bagian->keys()->all()]))"
     class="-m-4 min-h-[calc(100dvh-64px)] bg-[#FAF7F2] p-4 text-[#2B211A] sm:-m-6 sm:p-6" data-pengaturan>
    <form action="{{ route('staf.pengaturan.update') }}" method="POST" @submit.prevent="kirim($el)" novalidate>
        @csrf
        @method('PUT')

        {{-- Kepala: judul dan riwayat ubah; bilah simpan menempel di atas saat digulir (layar lebar) --}}
        <div class="-mx-4 -mt-4 mb-4 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 bg-[#FAF7F2] px-4 pb-4 pt-4 sm:-mx-6 sm:-mt-6 sm:px-6 sm:pt-6 lg:sticky lg:top-16 lg:z-30 lg:mb-6 lg:pb-4"
             data-kepala-pengaturan>
            <div class="min-w-0">
                <h2 class="m-0 font-sans text-2xl font-semibold normal-case tracking-normal text-[#2B211A]">Pengaturan</h2>
                <p class="m-0 mt-1 text-[13px] text-[#8C7764]" data-terakhir-diubah>
                    {{ 'Aturan yang dipakai seluruh sistem'.($terakhir?->updated_at ? ' · terakhir diubah '.$terakhir->updated_at->translatedFormat('j F Y, H.i').($pengubah ? ' oleh '.$pengubah : '') : '') }}
                </p>
            </div>
            <div class="hidden items-center gap-3 lg:flex" data-bilah-simpan>
                <span x-show="jumlahUbah" x-cloak class="text-[13px] font-medium text-clay-600" data-jumlah-ubah><span x-text="jumlahUbah"></span> perubahan belum disimpan</span>
                <button type="button" @click="batalkan()" :disabled="!jumlahUbah || proses" class="{{ $tombolBatal }}" disabled>Batalkan</button>
                <button type="submit" :disabled="!jumlahUbah || proses" class="{{ $tombolSimpan }}" disabled data-tombol-simpan>
                    <span x-text="proses ? 'Menyimpan…' : 'Simpan perubahan'">Simpan perubahan</span>
                </button>
            </div>
        </div>

        {{-- Di bawah 1024px: daftar bagian menjadi tab mendatar yang bisa digeser --}}
        <nav class="wt-geser -mx-4 mb-4 flex scroll-px-4 gap-2 overflow-x-auto px-4 pb-1 sm:-mx-6 sm:scroll-px-6 sm:px-6 lg:hidden" aria-label="Bagian pengaturan" data-tab-bagian>
            @foreach ($bagian as $id => $judul)
                <a href="#{{ $id }}" @click.prevent="gulir('{{ $id }}')"
                   class="inline-flex min-h-9 flex-none items-center whitespace-nowrap rounded-full border px-3.5 text-[13px] hover:no-underline"
                   :class="aktif === '{{ $id }}' ? 'border-[#2B211A] bg-white font-semibold text-[#2B211A]' : 'border-[#EEE6DA] text-[#8C7764] hover:text-[#2B211A]'">{{ $judul }}</a>
            @endforeach
        </nav>

        <div class="grid grid-cols-1 gap-8 lg:grid-cols-[220px_1fr]">
            {{-- Daftar bagian (layar lebar), menandai bagian yang sedang terlihat --}}
            <nav class="hidden lg:block" aria-label="Bagian pengaturan">
                <ul class="sticky top-[calc(64px+104px)] m-0 flex list-none flex-col gap-1 p-0" data-daftar-bagian>
                    @foreach ($bagian as $id => $judul)
                        <li>
                            <a href="#{{ $id }}" @click.prevent="gulir('{{ $id }}')"
                               class="flex min-h-10 pointer-coarse:min-h-11 items-center gap-2.5 rounded-xl border px-3 text-[13.5px] hover:no-underline"
                               :class="aktif === '{{ $id }}' ? 'border-[#EEE6DA] bg-white font-medium text-[#2B211A]' : 'border-transparent text-[#8C7764] hover:text-[#2B211A]'"
                               :aria-current="aktif === '{{ $id }}' && 'true'">
                                <span class="h-1.5 w-1.5 flex-none rounded-full" :class="aktif === '{{ $id }}' ? 'bg-clay-500' : 'bg-transparent'" aria-hidden="true"></span>
                                {{ $judul }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <div class="flex min-w-0 flex-col gap-6">
                @foreach ($kelompok as $judul => $isi)
                    @php $id = 'bagian-'.Str::slug($judul); @endphp
                    <section id="{{ $id }}" data-bagian class="scroll-mt-[calc(64px+120px)] rounded-2xl border border-[#EEE6DA] bg-white max-lg:scroll-mt-4">
                        <header class="border-b border-[#EEE6DA] px-5 py-4 sm:px-6">
                            <h3 class="m-0 font-sans text-base font-semibold normal-case tracking-normal text-[#2B211A]">{{ $judul }}</h3>
                            @if (isset($keteranganKelompok[$judul]))
                                <p class="m-0 mt-0.5 text-[13px] text-[#8C7764]">{{ $keteranganKelompok[$judul] }}</p>
                            @endif
                        </header>
                        <div class="divide-y divide-[#F1EBE1]">
                            @foreach ($isi as $kunci => [$label, $satuan, $min, $maks, $penjelasan])
                                @php
                                    $s = $settings[$kunci] ?? null;
                                    $padKanan = match (true) { mb_strlen($satuan) <= 1 => 'pr-9', mb_strlen($satuan) <= 5 => 'pr-16', default => 'pr-28' };
                                    $teksSaatIni = $saatIni($kunci);
                                @endphp
                                @continue(! $s)
                                <div class="grid grid-cols-1 gap-3 px-5 py-4 sm:px-6 lg:grid-cols-[1fr_260px] lg:items-center lg:gap-6" data-baris="{{ $kunci }}">
                                    <div class="min-w-0">
                                        <label @if ($s->type !== 'time') for="atur-{{ $kunci }}" @endif class="block text-[14.5px] font-medium text-[#2B211A]">{{ $label }} <x-tanda-wajib /></label>
                                        <p class="m-0 mt-0.5 line-clamp-2 text-[12.5px] leading-snug text-[#8C7764]" title="{{ $penjelasan }}">{{ $penjelasan }}</p>
                                        @if (in_array($kunci, ['reschedule_min_days', 'reschedule_max_days', 'cancellation_min_days'], true))
                                            <p class="m-0 mt-1 text-[12.5px] font-medium text-clay-600" x-text="saatIni('{{ $kunci }}')" data-saat-ini>{{ $teksSaatIni }}</p>
                                        @endif
                                    </div>

                                    <div class="min-w-0">
                                        @if ($s->type === 'time')
                                            {{-- Pemilih jam 24 jam (ikon jam di kiri), ditulis 14.00 seperti di seluruh panel --}}
                                            <div class="relative [&_button.wt-input]:h-11 [&_button.wt-input]:rounded-xl [&_button.wt-input]:border-[#E5DACB] [&_button.wt-input]:bg-white [&_button.wt-input]:pr-16"
                                                 :class="beda('{{ $kunci }}') && '[&_button.wt-input]:!border-clay-500 [&_button.wt-input]:shadow-[0_0_0_3px_rgba(181,113,74,.14)]'">
                                                <x-staf.jam :name="$kunci" :nilai="$s->value" :model="'isi.'.$kunci" :label="$label" :langkah="15"
                                                            :galat="'pesan(\''.$kunci.'\')'" @change="hapus('{{ $kunci }}')" wajib />
                                                <span class="pointer-events-none absolute right-3.5 top-[22px] -translate-y-1/2 text-[13px] text-[#8C7764]">{{ $satuan }}</span>
                                            </div>
                                        @elseif ($s->type === 'string')
                                            <input type="text" id="atur-{{ $kunci }}" name="{{ $kunci }}" value="{{ $s->value }}" x-model="isi.{{ $kunci }}" @input="hapus('{{ $kunci }}')" maxlength="{{ $maks }}" aria-required="true"
                                                   class="wt-input {{ $isian }}" :class="[pesan('{{ $kunci }}') && 'is-invalid', beda('{{ $kunci }}') && '{{ $diubah }}']">
                                        @elseif ($satuan === 'Rp')
                                            {{-- Tampil 250.000; nilai yang dikirim tetap angka --}}
                                            <div class="relative">
                                                <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-[13px] text-[#8C7764]">Rp</span>
                                                <input type="text" inputmode="numeric" id="atur-{{ $kunci }}" autocomplete="off" value="{{ number_format((float) $s->value, 0, ',', '.') }}" aria-required="true"
                                                       :value="rupiah(isi.{{ $kunci }})" @input="ketikRupiah('{{ $kunci }}', $event)"
                                                       class="wt-input {{ $isian }} pl-10 tabular-nums" :class="[pesan('{{ $kunci }}') && 'is-invalid', beda('{{ $kunci }}') && '{{ $diubah }}']">
                                                <input type="hidden" name="{{ $kunci }}" value="{{ $s->value }}" :value="isi.{{ $kunci }}">
                                            </div>
                                        @else
                                            <div class="relative">
                                                <input type="number" id="atur-{{ $kunci }}" name="{{ $kunci }}" value="{{ $s->value }}" x-model="isi.{{ $kunci }}" @input="hapus('{{ $kunci }}')"
                                                       step="{{ $s->type === 'integer' ? 1 : 'any' }}" min="{{ $min ?? 0 }}" @if ($maks !== null) max="{{ $maks }}" @endif aria-required="true"
                                                       inputmode="{{ $s->type === 'integer' ? 'numeric' : 'decimal' }}"
                                                       class="wt-input {{ $isian }} {{ $padKanan }} {{ $tanpaPutar }} tabular-nums" :class="[pesan('{{ $kunci }}') && 'is-invalid', beda('{{ $kunci }}') && '{{ $diubah }}']">
                                                <span class="pointer-events-none absolute right-3.5 top-1/2 -translate-y-1/2 text-[13px] text-[#8C7764]">{{ $satuan }}</span>
                                            </div>
                                        @endif
                                        <p x-show="pesan('{{ $kunci }}')" x-text="pesan('{{ $kunci }}')" x-cloak data-galat class="m-0 mt-1.5 text-xs font-medium text-status-dirty"></p>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        @if ($judul === 'Housekeeping')
                            {{-- Hanya peringatan, tidak memblokir penyimpanan --}}
                            <div class="px-5 pb-4 sm:px-6">
                                <p class="m-0 rounded-xl border border-[rgba(232,172,69,.45)] bg-[rgba(232,172,69,.12)] px-4 py-2.5 text-[13px] text-[#7A520C]" role="status" data-peringatan-multirole
                                   x-show="Number(String(isi.hk_max_workload_multirole ?? '').replace(',', '.')) > Number(String(isi.hk_max_workload ?? '').replace(',', '.'))"
                                   @style(['display: none' => ! $peringatanMultirole])>{{ \App\Http\Controllers\Staf\Admin\PengaturanController::PERINGATAN_MULTIROLE }}</p>
                            </div>
                        @endif
                    </section>
                @endforeach

            </div>
        </div>

        {{-- Ponsel dan tablet: bilah simpan menempel di bawah --}}
        <div class="sticky bottom-0 z-30 -mx-4 mt-6 flex items-center gap-3 border-t border-[#EEE6DA] bg-white/95 px-4 pt-3 pb-[max(12px,env(safe-area-inset-bottom))] backdrop-blur sm:-mx-6 sm:px-6 lg:hidden"
             data-bilah-simpan-bawah>
            <span class="min-w-0 flex-1 text-[12.5px] font-medium" :class="jumlahUbah ? 'text-clay-600' : 'text-[#8C7764]'"
                  x-text="jumlahUbah ? jumlahUbah + ' perubahan belum disimpan' : 'Belum ada perubahan'">Belum ada perubahan</span>
            <button type="button" @click="batalkan()" :disabled="!jumlahUbah || proses" class="{{ $tombolBatal }} flex-none" disabled>Batalkan</button>
            <button type="submit" :disabled="!jumlahUbah || proses" class="{{ $tombolSimpan }} flex-none px-4" disabled>
                <span x-text="proses ? 'Menyimpan…' : 'Simpan'">Simpan</span>
            </button>
        </div>
    </form>
</div>
</x-layouts.staf>
