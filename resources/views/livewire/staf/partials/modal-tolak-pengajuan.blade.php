@php
    use App\Livewire\Staf\Reservasi\PengajuanInstansi;
    use App\Services\Reservasi\ReservasiService;
    use App\Support\IzinCekPesanan;

    // Dialog "Tolak pengajuan" (PengajuanInstansi::tolak): ringkasan pengajuan, alasan dengan pilihan cepat dan pratinjau
    // WhatsApp, saran menyetujui dengan penyesuaian. Variabel dari komponen: $r, $malam, $namaTulis, $pratinjauTolak, $templatAlasan.
    $q = $r->request;
    $peserta = $r->pesertaInstansi();
    $namaInstansi = $r->institution?->name ?? $namaTulis ?? $r->customer?->institution?->name ?? 'Instansi belum ditetapkan';
    $catatanPemohon = $r->catatanTamu();
    $min = PengajuanInstansi::ALASAN_MIN;
    $maks = PengajuanInstansi::ALASAN_MAKS;
    $ikonWa = '<span class="block h-3.5 w-3.5 flex-none bg-current" style="-webkit-mask: url('.asset('ds/icons/whatsapp.svg').') center/contain no-repeat; mask: url('.asset('ds/icons/whatsapp.svg').') center/contain no-repeat" aria-hidden="true"></span>';
@endphp
<div class="wt-modal fixed inset-0 z-[340] flex items-center justify-center p-4" data-modal-tolak
     x-data="{
         menolak: false,
         disentuh: false,
         pesan: @js($pratinjauTolak),
         // PengajuanInstansi::templatAlasan (urutan sama dengan chip); gantiKe: chip yang menunggu konfirmasi timpa
         templat: @js($templatAlasan),
         gantiKe: null,
         get panjang() { return (this.$wire.alasan || '').trim().length },
         get valid() { return this.panjang >= {{ $min }} && this.panjang <= {{ $maks }} },
         tutup() {
             if (this.gantiKe !== null) { this.gantiKe = null; return }
             if (! this.menolak) this.$wire.close();
         },
         pilihChip(i) {
             const isi = this.$wire.alasan || '';
             if (isi.trim() !== '' && ! this.templat.includes(isi)) { this.gantiKe = i; return }
             this.terapkan(i);
         },
         // Isian diganti templat (bukan ditambah), lalu fokus dengan kursor di akhir teks
         terapkan(i) {
             this.gantiKe = null;
             this.$wire.pakaiAlasan(i).then(() => {
                 const el = this.$refs.alasan;
                 el.focus();
                 el.setSelectionRange(el.value.length, el.value.length);
                 el.scrollTop = el.scrollHeight;
             });
         },
         kirim() {
             this.disentuh = true;
             if (this.menolak || ! this.valid) return;
             this.menolak = true;
             this.$wire.tolak().finally(() => this.menolak = false);
         },
         // Sama dengan App\Support\TeksWa::aman: tanda format WhatsApp dari alasan diganti karakter serupa
         aman(t) { return t.replace(/[*_~`]/g, (c) => ({ '*': '∗', '_': 'ˍ', '~': '∼', '`': 'ˋ' })[c]) },
         pratinjau() {
             const isi = (this.$wire.alasan || '').trim();
             const teks = this.pesan[0] + (isi ? this.aman(isi) : '(alasan penolakan)') + this.pesan[1];
             const html = teks.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
             return html.replace(/\*([^*\n]+)\*/g, '<strong>$1</strong>');
         },
     }"
     x-init="requestAnimationFrame(() => requestAnimationFrame(() => $refs.alasan?.focus()))"
     x-on:keydown.escape.window="tutup()">
    <div x-on:click="tutup()" class="absolute inset-0 bg-[rgba(62,42,28,.44)]" aria-hidden="true"></div>
    <form x-on:submit.prevent="kirim()" role="dialog" aria-modal="true" aria-labelledby="tolak-judul" novalidate
          class="wt-dialog relative flex max-h-[94dvh] w-[560px] max-w-full animate-wt-fade flex-col overflow-hidden rounded-[14px] border border-cream-300 bg-cream-50 shadow-wt-lg">
        {{-- Kepala: ikon silang, judul berkode, instansi --}}
        <div class="flex flex-none items-start gap-3 px-5 pb-4 pt-5 sm:px-6">
            <span class="flex h-10 w-10 flex-none items-center justify-center rounded-full bg-[rgba(212,81,74,.12)] text-status-dirty" aria-hidden="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </span>
            <div class="min-w-0 flex-1 pt-0.5">
                <h2 id="tolak-judul" class="m-0 font-display text-[17px] font-extrabold leading-snug text-ink-900">Tolak pengajuan {{ $r->reservation_code }}</h2>
                <div class="mt-0.5 flex flex-wrap items-center gap-x-1.5 gap-y-1 text-[13px] text-ink-500" data-tolak-instansi>
                    <span class="font-semibold text-ink-900">{{ $namaInstansi }}</span>
                    @if (! $r->institution && $namaTulis)<span class="wt-lencana wt-lencana-netral">belum tertaut</span>@endif
                </div>
            </div>
            <button type="button" x-on:click="tutup()" :disabled="menolak" aria-label="Tutup"
                    class="-mr-1.5 -mt-1 flex h-9 w-9 flex-none items-center justify-center rounded-full border-0 bg-transparent text-ink-500 hover:bg-cream-200 hover:text-ink-900 disabled:opacity-40">
                <x-staf.ikon nama="tutup" ukuran="18" />
            </button>
        </div>

        <div class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-5 pb-5 sm:px-6">
            {{-- Ringkasan pengajuan --}}
            <div class="rounded-lg border border-cream-300 bg-cream-100 px-4 py-3" data-ringkasan-tolak>
                <dl class="m-0 grid grid-cols-2 gap-x-4 gap-y-3 sm:grid-cols-[auto_repeat(3,minmax(0,1fr))]">
                    @foreach ([
                        ['Tanggal', $q->check_in_date->translatedFormat('j M Y').' – '.$q->check_out_date->translatedFormat('j M Y')],
                        ['Malam', $malam],
                        ['Kamar diajukan', $q->room_count],
                        ['Jumlah tamu', $peserta ? $peserta.' orang' : '—'],
                    ] as [$label, $nilai])
                        <div @class(['min-w-0', 'col-span-2 sm:col-span-1' => $loop->first])>
                            <dt class="text-[10px] font-bold uppercase tracking-[.08em] text-ink-500">{{ $label }}</dt>
                            <dd @class(['m-0 mt-0.5 text-[13px] font-bold tabular-nums text-ink-900', 'sm:whitespace-nowrap' => $loop->first])>{{ $nilai }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($catatanPemohon !== '')
                    <div class="mt-3 border-t border-cream-300 pt-2.5 text-[13px]" x-data="{ semua: false, panjang: false }"
                         x-init="$nextTick(() => panjang = $refs.catatan.scrollHeight > $refs.catatan.clientHeight + 1)" data-catatan-pemohon>
                        <span class="text-ink-500">Catatan pemohon:</span>
                        <p x-ref="catatan" class="m-0 mt-0.5 whitespace-pre-line italic text-ink-900" :class="semua || 'line-clamp-2'">{{ $catatanPemohon }}</p>
                        <button type="button" x-show="panjang" x-cloak x-on:click="semua = ! semua" :aria-expanded="semua"
                                class="mt-0.5 border-0 bg-transparent p-0 text-[12px] font-semibold text-clay-600 hover:underline" x-text="semua ? 'Ringkas' : 'Lihat semua'">Lihat semua</button>
                    </div>
                @endif
            </div>

            {{-- Alasan: pilihan cepat, isian dengan penghitung, bantuan, pratinjau WhatsApp --}}
            <div>
                <label for="alasan-tolak" class="wt-field-label mb-2 block">Alasan penolakan <span class="text-status-dirty" aria-hidden="true">*</span><span class="sr-only">(wajib)</span></label>
                <div class="mb-2.5 flex flex-wrap gap-1.5" role="group" aria-label="Pilihan cepat alasan">
                    {{-- Gaya aktif lewat aria-pressed (bukan :class) agar tetap benar setelah morph Livewire --}}
                    {{-- Aktif hanya selama isian sama persis dengan templat chip itu --}}
                    @foreach (PengajuanInstansi::ALASAN_CEPAT as $i => $teks)
                        <button type="button" x-on:click="pilihChip({{ $i }})" :disabled="menolak"
                                :aria-pressed="($wire.alasan === templat[{{ $i }}]).toString()" aria-pressed="false"
                                class="min-h-8 rounded-full border border-cream-300 bg-cream-50 px-3 py-1 text-left text-[12px] font-semibold leading-snug text-brown-800 transition-colors hover:bg-cream-200 aria-pressed:border-brown-800 aria-pressed:bg-brown-800 aria-pressed:text-cream-50"
                                data-chip-alasan>{{ $teks }}</button>
                    @endforeach
                </div>
                {{-- Isian berisi ketikan sendiri (bukan templat): minta konfirmasi sebelum ditimpa --}}
                <div x-show="gantiKe !== null" x-cloak class="mb-2.5 flex flex-wrap items-center gap-2 rounded-lg border border-sand-300/60 bg-sand-300/15 px-3 py-2" role="alert" data-konfirmasi-ganti>
                    <span class="min-w-0 flex-1 text-[13px] text-ink-900">Ganti alasan yang sudah diketik?</span>
                    <button type="button" x-on:click="terapkan(gantiKe)" class="h-8 rounded border-0 bg-brown-800 px-3.5 text-[12px] font-semibold text-cream-50 hover:bg-brown-900">Ganti</button>
                    <button type="button" x-on:click="gantiKe = null; $refs.alasan.focus()" class="h-8 rounded border border-cream-300 bg-cream-50 px-3.5 text-[12px] font-semibold text-brown-800 hover:bg-cream-200">Batal</button>
                </div>
                <div class="relative">
                    <textarea id="alasan-tolak" x-ref="alasan" wire:model="alasan" x-on:blur="disentuh = true" rows="4" maxlength="{{ $maks }}" :readonly="menolak"
                              placeholder="Tuliskan alasan yang jelas dan sopan untuk narahubung" aria-describedby="alasan-bantuan alasan-galat" required
                              @class(['wt-input min-h-[104px] resize-y pb-6', 'is-invalid' => $errors->has('alasan')])
                              :class="disentuh && panjang < {{ $min }} && 'is-invalid'"></textarea>
                    <span class="pointer-events-none absolute bottom-1.5 right-3 text-[11px] tabular-nums text-ink-500" :class="panjang >= {{ $maks }} && 'text-status-dirty'"
                          x-text="panjang + '/{{ $maks }}'" aria-hidden="true" data-penghitung-alasan>0/{{ $maks }}</span>
                </div>
                <div id="alasan-galat" role="alert">
                    @error('alasan')
                        <p class="m-0 mt-1.5 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>
                    @else
                        <p x-show="disentuh && panjang < {{ $min }}" x-cloak class="m-0 mt-1.5 text-xs font-medium text-status-dirty">Alasan minimal {{ $min }} karakter.</p>
                    @enderror
                    @error('status')<p class="m-0 mt-1.5 text-xs font-medium text-status-dirty" data-error>{{ $message }}</p>@enderror
                </div>
                <p id="alasan-bantuan" class="m-0 mt-2 flex items-start gap-1.5 text-xs leading-snug text-ink-500">
                    <span class="mt-px text-status-available">{!! $ikonWa !!}</span>
                    <span>Alasan dikirim ke narahubung ({{ $r->customer?->full_name }} · {{ IzinCekPesanan::samarkan($r->customer?->phone) }}) lewat WhatsApp dan tampil di halaman cek pesanan.</span>
                </p>

                <div class="mt-2.5" x-data="{ buka: false }">
                    <button type="button" x-on:click="buka = ! buka" :aria-expanded="buka.toString()" aria-controls="pratinjau-tolak"
                            class="inline-flex items-center gap-1 border-0 bg-transparent p-0 text-[13px] font-semibold text-clay-600 hover:underline">
                        Pratinjau pesan
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="transition-transform" :class="buka && 'rotate-180'" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <div id="pratinjau-tolak" x-show="buka" x-cloak class="mt-2 rounded-xl bg-cream-200 p-3" data-pratinjau-tolak>
                        <div class="ml-auto max-w-[94%] whitespace-pre-wrap break-words rounded-xl rounded-tr-sm bg-cream-50 px-3 py-2 text-[12.5px] leading-relaxed text-ink-900 shadow-wt-xs" x-html="pratinjau()"></div>
                    </div>
                </div>
            </div>

            {{-- Saran sebelum menolak: setujui sebagian lewat Tinjau dan setujui --}}
            <p class="m-0 rounded-lg border border-sand-300/60 bg-sand-300/15 px-3.5 py-2.5 text-[13px] leading-snug text-ink-900" data-saran-tolak>
                Bila hanya sebagian kamar atau tanggal yang tersedia, Anda bisa menyetujui dengan penyesuaian melalui
                <button type="button" wire:click="open({{ $r->id }}, 'setuju')" :disabled="menolak" class="border-0 bg-transparent p-0 font-semibold text-clay-600 underline underline-offset-2 hover:text-clay-500">Tinjau dan setujui</button>.
            </p>
        </div>

        {{-- Kaki: Batal lalu Tolak, rata kanan; di HP lebar penuh dan Tolak di atas --}}
        <div class="flex flex-none flex-col-reverse gap-2 border-t border-cream-300 px-5 py-4 sm:flex-row sm:justify-end sm:px-6">
            <button type="button" x-on:click="tutup()" :disabled="menolak"
                    class="h-11 w-full rounded border border-cream-300 bg-transparent px-5 text-[13px] font-semibold text-brown-800 hover:bg-cream-200 disabled:opacity-50 sm:w-auto">Batal</button>
            <button type="submit" :disabled="menolak || ! valid" :aria-busy="menolak.toString()"
                    class="h-11 w-full rounded border-0 bg-status-dirty px-6 font-display text-[13px] font-bold text-cream-50 hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto"
                    data-tombol-tolak><span x-text="menolak ? 'Menolak…' : 'Tolak pengajuan'">Tolak pengajuan</span></button>
        </div>
    </form>
</div>
