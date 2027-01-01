@php
    use App\Services\Layanan\JadwalResto;
    use App\Services\Layanan\PesananMakananService as PM;
    use Illuminate\Support\Str;

    $rp = fn ($n) => 'Rp'.number_format((float) $n, 0, ',', '.');
    $galatKeranjang = collect($errors->getMessages())->filter(fn ($p, $k) => str_starts_with($k, 'keranjang'))->flatten()->unique();
    // Bahasa kasir sehari-hari; nilai yang dikirim tetap kunci ServiceOrder::SERVING. Antar ke kamar hanya untuk tamu menginap.
    $pilihanSaji = collect(['dine_in' => 'Makan di sini', 'take_away' => 'Dibungkus', 'room_service' => 'Antar ke kamar'])
        ->only($jenis === 'kamar' ? ['dine_in', 'take_away', 'room_service'] : ['dine_in', 'take_away']);
    $bayarSekarang = $jenis === 'luar' || $tagih === 'sekarang';
    // Latar lembut pengganti foto, menurut kategori menu
    $warnaKategori = fn (?string $g) => match (true) {
        Str::contains(Str::lower((string) $g), ['jus']) => '#F1DDB0',
        Str::contains(Str::lower((string) $g), ['sayur']) => '#DDE3CB',
        Str::contains(Str::lower((string) $g), ['kopi', 'teh', 'minum']) => '#E3D2C0',
        Str::contains(Str::lower((string) $g), ['camilan', 'snack', 'kue']) => '#EADCC9',
        default => '#E9D5BE',
    };
    $kamarDipilih = $jenis === 'kamar' && $kamar !== '' ? $kamarTerisi->get((int) $kamar) : null;
    // Alasan tombol simpan nonaktif yang diketahui server; nama dan nomor HP tamu luar diperiksa di peramban saat diketik
    $alasanServer = match (true) {
        ! $keranjang => 'Keranjang masih kosong',
        $jenis === 'kamar' && ! $kamarDipilih => 'Pilih kamar tamu',
        default => '',
    };
    $pil = 'inline-flex min-h-9 items-center rounded-full border px-3 py-1.5 text-[13px] transition-colors';
    $pilAktif = 'border-[#2B211A] font-semibold text-[#2B211A]';
    $pilPasif = 'border-[#EEE6DA] text-[#8C7764] hover:text-[#2B211A]';
@endphp

{{-- --kepala: tinggi header panel staf (diukur), dipakai bagian atas dan panel Pesanan yang menempel di bawahnya.
     isi: nama dan nomor HP tamu luar dicerminkan ke Alpine supaya tombol simpan langsung aktif saat keduanya terisi. --}}
{{-- Tab kategori di bawah lg (HP/tablet): ketuk tab = gulir ke kelompoknya (kategori tetap 'semua'), tab aktif mengikuti posisi gulir
     (IntersectionObserver pada garis bawah blok cari yang menempel). Rekomendasi tetap menyaring lewat wire:click.
     Di lg ke atas semua ini tidak aktif: tab menyaring lewat wire:click seperti biasa. --}}
<div x-data="{ kepala: 80, lembar: false, isi: { nama: @js($nama), hp: @js($hp) },
              layarHp: false, tabAktif: 'semua', gulir: scrollY > 0, tinggiCari: 0, io: null, kunciGulir: false, tGulir: null,
              init() {
                  const blok = this.$refs.blokCari, lebar = matchMedia('(min-width: 64rem)');
                  new ResizeObserver(() => { this.tinggiCari = blok.offsetHeight; this.layarHp && this.pasangTab(); }).observe(blok);
                  const atur = () => { const hp = ! lebar.matches; if (hp === this.layarHp) return; this.layarHp = hp; hp ? this.mulaiTab() : this.hentiTab(); };
                  lebar.addEventListener('change', atur); atur();
                  Livewire.hook('morphed', ({ component }) => { if (this.layarHp && component.id === this.$wire.$id) this.$nextTick(() => { this.tandaiTab(false); this.pasangTab(); }); });
              },
              mulaiTab() {
                  const awal = this.$refs.tab.querySelector('[aria-pressed=true]')?.dataset.tab || 'semua';
                  this.tabAktif = awal;
                  if (awal !== 'semua' && awal !== 'rekomendasi') this.ketukTab(awal); else { this.pasangTab(); this.hitungTab(); }
              },
              hentiTab() {
                  this.io?.disconnect(); this.io = null;
                  this.tandaiTab(false, this.$wire.kategori === 'rekomendasi' ? 'rekomendasi' : 'semua');
              },
              bagianTab(s) { return this.$root.querySelector(`[data-grup-menu][data-grup='${s}']`); },
              async ketukTab(s) {
                  this.tabAktif = s; this.kunciGulir = true; this.tandaiTab(true);
                  if (this.$wire.kategori !== 'semua') await this.$wire.$set('kategori', 'semua');
                  if (s !== 'semua' && ! this.bagianTab(s) && this.$wire.cari !== '') await this.$wire.$set('cari', '');
                  await this.$nextTick();
                  this.tabAktif = s; this.tandaiTab(true);
                  const el = s === 'semua' ? null : this.bagianTab(s);
                  el ? el.scrollIntoView({ behavior: 'smooth', block: 'start' }) : scrollTo({ top: 0, behavior: 'smooth' });
                  clearTimeout(this.tGulir);
                  const lepas = () => { clearTimeout(this.tGulir); removeEventListener('scrollend', lepas); this.kunciGulir = false; };
                  addEventListener('scrollend', lepas); this.tGulir = setTimeout(lepas, 1500);
              },
              pasangTab() {
                  this.io?.disconnect();
                  const garis = Math.round(this.kepala + this.tinggiCari);
                  this.io = new IntersectionObserver(() => this.hitungTab(), { rootMargin: `-${garis}px 0px -${Math.max(0, innerHeight - garis - 2)}px 0px` });
                  this.$root.querySelectorAll('[data-grup-menu]').forEach((el) => this.io.observe(el));
              },
              hitungTab() {
                  if (! this.layarHp || this.kunciGulir) return;
                  let a = 'semua';
                  if (this.$wire.kategori === 'rekomendasi') a = 'rekomendasi';
                  else if (scrollY > 4) {
                      const garis = this.kepala + this.tinggiCari + 2;
                      for (const el of this.$root.querySelectorAll('[data-grup-menu]')) { if (el.getBoundingClientRect().top <= garis) a = el.dataset.grup; else break; }
                  }
                  if (a !== this.tabAktif) { this.tabAktif = a; this.tandaiTab(true); }
              },
              tandaiTab(geser, k = this.tabAktif) {
                  const nav = this.$refs.tab;
                  nav.querySelectorAll('[data-tab]').forEach((b) => {
                      const on = b.dataset.tab === k;
                      b.setAttribute('aria-pressed', on ? 'true' : 'false');
                      ['border-[#2B211A]', 'font-semibold', 'text-[#2B211A]'].forEach((c) => b.classList.toggle(c, on));
                      ['border-transparent', 'text-[#A08C7A]', 'hover:text-[#2B211A]'].forEach((c) => b.classList.toggle(c, ! on));
                  });
                  const b = nav.querySelector(`[data-tab='${k}']`);
                  if (geser && b) nav.scrollTo({ left: Math.max(0, nav.scrollLeft + b.getBoundingClientRect().left - nav.getBoundingClientRect().left - (nav.clientWidth - b.offsetWidth) / 2), behavior: 'smooth' });
              } }"
     :style="{ '--kepala': kepala + 'px', '--cari-kasir': tinggiCari + 'px' }"
     x-init="const h = document.querySelector('.wt-konten > header'); const ukur = () => kepala = h?.offsetHeight || 80; ukur(); h && new ResizeObserver(ukur).observe(h)"
     x-on:scroll.window="gulir = scrollY > 0; scrollY <= 4 && hitungTab()"
     x-on:resize.window.debounce.200ms="layarHp && pasangTab()"
     x-on:keydown.slash.window="if (! $event.target.closest('input, textarea, select, [contenteditable]')) { $event.preventDefault(); $refs.cari.focus() }"
     class="-m-4 min-h-[calc(100dvh-var(--kepala,80px))] bg-[#FAF7F2] p-4 text-[#2B211A] max-lg:pb-44 sm:-m-6 sm:p-6 sm:max-lg:pb-44" data-kasir>
    <div class="grid items-start gap-8 lg:grid-cols-[minmax(0,1fr)_360px]">
        {{-- Kolom menu --}}
        <div class="min-w-0">
            {{-- Bagian atas menempel di bawah header saat menu digulir --}}
            <div class="sticky top-[var(--kepala,80px)] z-20 -mx-4 bg-[#FAF7F2] px-4 pt-1 sm:-mx-6 sm:px-6 lg:mx-0 lg:px-0" data-cari-kasir
                 x-ref="blokCari" :class="gulir && 'max-lg:shadow-[0_6px_14px_rgba(30,22,17,.08)]'">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <h1 class="m-0 text-[22px] font-semibold text-[#2B211A]">Kasir</h1>
                        {{-- Jam berjalan (WITA); teks awal dari server --}}
                        <p class="m-0 text-[13px] text-[#A08C7A]" data-waktu-kasir
                           x-data="{ t: '', ubah() { const d = new Date(); const o = { timeZone: 'Asia/Makassar' }; t = new Intl.DateTimeFormat('id-ID', { ...o, weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }).format(d) + ' · ' + new Intl.DateTimeFormat('id-ID', { ...o, hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(d).replace(':', '.') + ' WITA'; } }"
                           x-init="ubah(); setInterval(() => ubah(), 30000)" x-text="t">{{ now()->translatedFormat('l, j M Y') }} · {{ now()->format('H.i') }} WITA</p>
                    </div>
                    <label class="relative block w-full sm:w-80">
                        <span class="sr-only">Cari menu</span>
                        <x-staf.ikon nama="cari" ukuran="16" class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-[#A08C7A]" />
                        <input type="search" x-ref="cari" wire:model.live.debounce.300ms="cari" placeholder="Cari menu  ( / )"
                               class="w-full rounded-full border border-[#EEE6DA] bg-white py-2.5 pl-10 pr-4 text-sm text-[#2B211A] placeholder-[#A08C7A] outline-none focus:border-[#2B211A]">
                    </label>
                </div>
                {{-- Tab kategori berupa teks; garis bawah tipis selebar area, tab aktif bergaris gelap 2px --}}
                {{-- Di bawah lg baris tab menjorok sampai tepi kanan layar dengan gradasi memudar; ketukan tab kelompok ditangkap
                     lebih dulu (capture) supaya wire:click tidak menyaring, lalu digulir ke kelompoknya --}}
                <div class="relative mt-5 max-lg:-mr-4 sm:max-lg:-mr-6">
                <nav class="flex gap-6 overflow-x-auto text-sm shadow-[inset_0_-1px_0_#EEE6DA] [scrollbar-width:none] max-lg:pr-9 [&::-webkit-scrollbar]:hidden" aria-label="Kategori menu" data-tab-kategori
                     x-ref="tab" x-on:click.capture="if (layarHp) { const b = $event.target.closest('[data-tab]'); if (b && b.dataset.tab === 'rekomendasi') { tabAktif = 'rekomendasi' } else if (b) { $event.stopPropagation(); ketukTab(b.dataset.tab) } }">
                    @foreach ($tab as $kunci => [$label, $n])
                        <button type="button" wire:click="$set('kategori', @js((string) $kunci))" aria-pressed="{{ $tabAktif === (string) $kunci ? 'true' : 'false' }}" wire:key="tab-{{ Str::slug($kunci) }}" data-tab="{{ Str::slug($kunci) }}"
                                @class(['flex-none whitespace-nowrap border-0 border-b-2 bg-transparent px-0 pb-3 pt-1 pointer-coarse:min-h-11 pointer-coarse:min-w-11',
                                    'border-[#2B211A] font-semibold text-[#2B211A]' => $tabAktif === (string) $kunci,
                                    'border-transparent text-[#A08C7A] hover:text-[#2B211A]' => $tabAktif !== (string) $kunci])>{{ $label }}</button>
                    @endforeach
                </nav>
                <span class="pointer-events-none absolute bottom-px right-0 top-0 w-9 bg-linear-to-l from-[#FAF7F2] to-transparent lg:hidden" aria-hidden="true"></span>
                </div>
                <div class="h-6"></div>
            </div>

            @forelse ($grup as $nama => $isi)
                <section wire:key="grup-{{ Str::slug($nama) }}" class="mb-6 max-lg:scroll-mt-[calc(var(--kepala,80px)+var(--cari-kasir,0px))]" data-grup-menu data-grup="{{ Str::slug($nama) }}">
                    <h2 class="mb-3 mt-0 text-[13px] font-semibold text-[#2B211A]">{{ $nama }} <span class="ml-1.5 font-normal text-[#B9A897]">{{ $isi->count() }}</span></h2>
                    <div class="grid grid-cols-2 gap-x-4 gap-y-5 sm:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6">
                        @foreach ($isi as $m)
                            @php
                                $jumlah = (int) ($keranjang[$m->id]['qty'] ?? 0);
                                $habis = $m->habis();
                                $foto = $m->fotoUrl();
                            @endphp
                            {{-- Kartu tanpa bingkai: foto persegi, nama, harga --}}
                            <div wire:key="menu-{{ $m->id }}" class="min-w-0" data-menu-kasir @if ($habis) data-habis @endif>
                                <div class="relative">
                                <button type="button" @if (! $habis) wire:click="tambah({{ $m->id }})" @click="$dispatch('kasir-tambah', { id: {{ $m->id }}, ukuran: {{ $m->price === null ? 'true' : 'false' }} })" @endif
                                        @disabled($habis) aria-label="{{ $habis ? $m->name.', habis' : 'Tambah '.$m->name }}"
                                        @class(['relative block aspect-square w-full overflow-hidden rounded-2xl border-0 p-0', 'cursor-not-allowed' => $habis])
                                        @if (! $foto) style="background: {{ $warnaKategori($m->menu_group) }}" @endif>
                                    @if ($foto)
                                        <img src="{{ $foto }}" alt="" loading="lazy" @class(['h-full w-full object-cover', 'opacity-50 grayscale' => $habis])>
                                    @else
                                        <span @class(['flex h-full w-full items-center justify-center text-2xl font-semibold text-[rgba(43,33,26,.35)]', 'opacity-50' => $habis]) aria-hidden="true">{{ Str::upper(Str::substr($m->name, 0, 1)) }}</span>
                                    @endif
                                </button>
                                @if ($habis)
                                    <span class="pointer-events-none absolute left-2 top-2 rounded-full bg-[#2B211A] px-2 py-0.5 text-[11px] font-semibold uppercase text-white sm:text-[10px]">Habis</span>
                                @elseif ($m->direkomendasikan())
                                    <span class="pointer-events-none absolute left-2 top-2 flex items-center gap-1 rounded-full bg-white/90 px-2 py-0.5 text-[11px] font-semibold text-[#9C5D3B] sm:text-[10px]" data-lencana-chef>
                                        <x-tamu.ikon nama="topi-chef-isi" ukuran="11" />CHEF
                                    </span>
                                @endif
                                @if (! $habis)
                                    {{-- Area sentuh 44px lewat ::before tak terlihat; tombol tampil 28px --}}
                                    @if ($jumlah)
                                        <div class="absolute bottom-2 right-2 flex h-7 items-center gap-1.5 rounded-full bg-[#2B211A] px-1.5 text-[13px] font-semibold text-white" data-pil-jumlah>
                                            <button type="button" wire:click.stop="kurang({{ $m->id }})" class="relative flex h-7 w-5 items-center justify-center border-0 bg-transparent p-0 leading-none text-white before:absolute before:-inset-x-3 before:-inset-y-2 before:content-['']" aria-label="Kurangi {{ $m->name }}">−</button>
                                            <span class="tabular-nums" aria-live="polite">{{ $jumlah }}</span>
                                            <button type="button" wire:click.stop="tambah({{ $m->id }})" @click="$dispatch('kasir-tambah', { id: {{ $m->id }} })" class="relative flex h-7 w-5 items-center justify-center border-0 bg-transparent p-0 leading-none text-white before:absolute before:-inset-x-3 before:-inset-y-2 before:content-['']" aria-label="Tambah {{ $m->name }}">+</button>
                                        </div>
                                    @else
                                        <button type="button" wire:click.stop="tambah({{ $m->id }})" @click="$dispatch('kasir-tambah', { id: {{ $m->id }}, ukuran: {{ $m->price === null ? 'true' : 'false' }} })"
                                                class="absolute bottom-2 right-2 flex h-7 w-7 pointer-coarse:h-11 pointer-coarse:w-11 items-center justify-center rounded-full border-0 bg-white p-0 text-base leading-none text-[#2B211A] shadow-[0_2px_8px_rgba(0,0,0,.1)] before:absolute before:-inset-2 before:content-['']" aria-label="Tambah {{ $m->name }}">+</button>
                                    @endif
                                @endif
                                </div>
                                <p @class(['mb-0 mt-2.5 text-[13.5px] font-medium leading-snug', 'text-[#C2B4A6]' => $habis, 'text-[#2B211A]' => ! $habis])>{{ $m->name }}</p>
                                <p @class(['m-0 text-[13px] tabular-nums', 'text-[#C2B4A6]' => $habis, 'text-[#9C7A5E]' => ! $habis])>{{ $m->price === null ? 'Pilih ukuran' : $rp($m->price) }}</p>
                            </div>
                        @endforeach
                    </div>
                </section>
            @empty
                <p class="py-12 text-center text-sm text-[#A08C7A]">Menu tidak ditemukan.</p>
            @endforelse
        </div>

        {{-- Panel Pesanan. Layar lebar: menempel di bawah header, isi bergulir sendiri, Total dan tombol selalu terlihat.
             Di bawah lg: panel bawah tetap; tertutup hanya jumlah porsi, Total, dan tombol Simpan; ketuk untuk membuka daftar lengkap. --}}
        <div x-show="lembar" x-cloak @click="lembar = false" x-transition.opacity class="fixed inset-0 z-[45] bg-[rgba(43,33,26,.35)] lg:hidden"></div>
        <form wire:submit="simpan" novalidate data-panel-kasir x-data="{ incar: null }"
              @kasir-tambah.window="incar = $event.detail.id; if ($event.detail.ukuran) lembar = true" @keydown.escape.window="lembar = false"
              :class="lembar && 'max-lg:max-h-[88dvh]'"
              class="flex min-w-0 flex-col overflow-x-hidden border border-[#EEE6DA] bg-white max-lg:fixed max-lg:inset-x-0 max-lg:bottom-0 max-lg:z-50 max-lg:rounded-t-3xl max-lg:border-x-0 max-lg:border-b-0 max-lg:pb-[env(safe-area-inset-bottom)] max-lg:shadow-[0_-10px_30px_-12px_rgba(43,33,26,.25)] lg:sticky lg:top-[calc(var(--kepala,80px)+1rem)] lg:max-h-[calc(100dvh-var(--kepala,80px)-2rem)] lg:self-start lg:rounded-3xl">
            <div class="flex flex-none items-center justify-between gap-3 px-6 pt-6 max-lg:px-5 max-lg:pt-5" :class="!lembar && 'max-lg:hidden'">
                <h2 class="m-0 text-lg font-semibold text-[#2B211A]">Pesanan <x-tanda-wajib /></h2>
                <span class="flex items-center gap-1">
                    <span class="text-[13px] text-[#A08C7A]" data-jumlah-porsi>{{ $porsi }} porsi</span>
                    <button type="button" @click="lembar = false" class="-mr-2 flex h-11 w-11 flex-none items-center justify-center rounded-full border-0 bg-transparent text-[#2B211A] lg:hidden" aria-label="Tutup pesanan"><x-staf.ikon nama="tutup" ukuran="18" /></button>
                </span>
            </div>

            <div class="flex min-h-0 min-w-0 flex-1 flex-col overflow-y-auto overflow-x-hidden overscroll-contain px-6 pb-2 max-lg:px-5 lg:overflow-y-auto" :class="!lembar && 'max-lg:hidden'" data-isi-panel>
                {{-- Galat validasi baru: buka panel dan gulir ke isian pertama yang bermasalah --}}
                @if ($errors->hasAny(['kamar', 'nama', 'hp', 'penyajian', 'tagih', 'metode', 'catatan', 'meja', 'jumlah', 'diterima', 'bankPengirim', 'namaPengirim', 'referensi', 'mesinEdc', 'digitKartu', 'approval']) || $galatKeranjang->isNotEmpty())
                    <span hidden wire:key="galat-{{ md5(json_encode($errors->getMessages())) }}"
                          x-init="lembar = true; $nextTick(() => $el.parentElement.querySelector('[aria-invalid=true], [data-galat], [role=alert]')?.scrollIntoView({ block: 'center', behavior: 'smooth' }))"></span>
                @endif

                {{-- Pemesan: segmented control --}}
                <div class="mt-4 grid grid-cols-2 rounded-full bg-[#F5F0E8] p-1 text-[13px]" role="tablist" aria-label="Pemesan">
                    @foreach (['kamar' => 'Tamu menginap', 'luar' => 'Tamu luar'] as $v => $l)
                        <button type="button" wire:click="$set('jenis', '{{ $v }}')" role="tab" aria-selected="{{ $jenis === $v ? 'true' : 'false' }}"
                                @class(['min-h-9 rounded-full border-0 py-1.5', 'bg-white font-semibold text-[#2B211A] shadow-sm' => $jenis === $v, 'bg-transparent text-[#8C7764] hover:text-[#2B211A]' => $jenis !== $v])>{{ $l }}</button>
                    @endforeach
                </div>

                @if ($jenis === 'kamar')
                    {{-- Kamar: kartu kamar terpilih; klik membuka daftar kamar terisi --}}
                    <div class="relative mt-2.5" x-data="{ daftar: false }" @click.outside="daftar = false" @keydown.escape.stop="daftar = false" data-pilih-kamar>
                        <span class="mb-1.5 block text-[12px] font-medium text-[#2B211A]">Kamar <x-tanda-wajib /></span>
                        <button type="button" @click="daftar = !daftar" :aria-expanded="daftar" aria-haspopup="listbox" aria-required="true"
                                @class(['flex w-full items-center gap-3 rounded-2xl border bg-white px-3 py-2.5 text-left',
                                    'border-[#EEE6DA]' => $kamarDipilih, 'border-dashed border-[#D9CCBB]' => ! $kamarDipilih, '!border-status-dirty' => $errors->has('kamar')])
                                @if ($errors->has('kamar')) aria-invalid="true" @endif>
                            @if ($kamarDipilih)
                                <span class="flex h-[34px] w-[34px] flex-none items-center justify-center rounded-lg bg-[#F5F0E8] text-xs font-semibold tabular-nums">{{ $kamarDipilih['nomor'] }}</span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-[13.5px] text-[#2B211A]">{{ $kamarDipilih['nama'] }}</span>
                                    <span class="block truncate text-xs text-[#A08C7A]">{{ $kamarDipilih['tipe'] }} · s.d. {{ $kamarDipilih['keluar'] }}</span>
                                </span>
                            @else
                                <span class="flex h-[34px] w-[34px] flex-none items-center justify-center rounded-lg bg-[#F5F0E8] text-[#A08C7A]"><x-staf.ikon nama="kamar" ukuran="16" /></span>
                                <span class="min-w-0 flex-1 text-[13.5px] text-[#8C7764]">{{ $kamarTerisi->isEmpty() ? 'Tidak ada kamar terisi' : 'Pilih kamar tamu' }}</span>
                            @endif
                            <x-staf.ikon nama="panah" ukuran="16" class="flex-none text-[#A08C7A] transition-transform" ::class="daftar && 'rotate-180'" />
                        </button>
                        <ul x-show="daftar" x-cloak x-transition.opacity role="listbox" aria-label="Kamar terisi"
                            class="absolute inset-x-0 top-[calc(100%+6px)] z-30 m-0 max-h-72 list-none overflow-y-auto rounded-2xl border border-[#EEE6DA] bg-white p-1.5 shadow-[0_12px_32px_rgba(43,33,26,.12)]">
                            @forelse ($kamarTerisi as $id => $k)
                                <li wire:key="opsi-kamar-{{ $id }}">
                                    <button type="button" role="option" aria-selected="{{ (string) $id === $kamar ? 'true' : 'false' }}" wire:click="$set('kamar', '{{ $id }}')" @click="daftar = false"
                                            @class(['flex w-full items-center gap-3 rounded-xl border-0 px-2.5 py-2 text-left', 'bg-[#F5F0E8]' => (string) $id === $kamar, 'bg-transparent hover:bg-[#FAF7F2]' => (string) $id !== $kamar])>
                                        <span class="flex h-[34px] w-[34px] flex-none items-center justify-center rounded-lg bg-[#F5F0E8] text-xs font-semibold tabular-nums">{{ $k['nomor'] }}</span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-[13.5px] text-[#2B211A]">{{ $k['nama'] }}</span>
                                            <span class="block truncate text-xs text-[#A08C7A]">{{ $k['tipe'] }} · s.d. {{ $k['keluar'] }} · {{ $k['kode'] }}</span>
                                        </span>
                                    </button>
                                </li>
                            @empty
                                <li class="px-3 py-4 text-center text-[13px] text-[#A08C7A]">Tidak ada kamar yang sedang ditempati.</li>
                            @endforelse
                        </ul>
                        @error('kamar')<p class="m-0 mt-1.5 text-xs font-medium text-status-dirty" data-galat data-error>{{ $message }}</p>@enderror
                    </div>
                @else
                    <div class="mt-2.5 grid gap-2">
                        <label class="block">
                            <span class="mb-1.5 block text-[12px] font-medium text-[#2B211A]">Nama tamu <x-tanda-wajib /></span>
                            <input type="text" wire:model="nama" @input="isi.nama = $event.target.value" placeholder="Nama tamu" aria-required="true" @if ($errors->has('nama')) aria-invalid="true" @endif
                                   @class(['w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-[#2B211A] placeholder-[#A08C7A] outline-none focus:border-[#2B211A]', 'border-status-dirty' => $errors->has('nama'), 'border-[#EEE6DA]' => ! $errors->has('nama')])>
                            @error('nama')<span class="mt-1 block text-xs font-medium text-status-dirty" data-galat data-error>{{ $message }}</span>@enderror
                        </label>
                        <label class="block">
                            <span class="mb-1.5 block text-[12px] font-medium text-[#2B211A]">Nomor WhatsApp <x-tanda-wajib /></span>
                            <input type="tel" wire:model="hp" @input="isi.hp = $event.target.value" placeholder="Nomor WhatsApp (08xxxxxxxxxx)" aria-required="true" @if ($errors->has('hp')) aria-invalid="true" @endif
                                   @class(['w-full rounded-xl border bg-white px-3.5 py-2.5 text-sm text-[#2B211A] placeholder-[#A08C7A] outline-none focus:border-[#2B211A]', 'border-status-dirty' => $errors->has('hp'), 'border-[#EEE6DA]' => ! $errors->has('hp')])>
                            @error('hp')<span class="mt-1 block text-xs font-medium text-status-dirty" data-galat data-error>{{ $message }}</span>@enderror
                        </label>
                    </div>
                @endif

                {{-- Daftar item --}}
                @if (! $keranjang)
                    <p class="m-0 mt-3 py-8 text-center text-[13px] text-[#A08C7A]">Klik menu untuk menambahkan</p>
                @else
                    {{-- overflow-x-hidden: area sentuh tak terlihat tombol − / + tidak membuat daftar bisa digeser ke samping;
                         -mx/px-2.5 memberi ruang agar area sentuh 44px di tepi tidak terpotong --}}
                    <ul class="-mx-2.5 m-0 mt-3 max-h-[40vh] list-none overflow-y-auto overflow-x-hidden overscroll-contain px-2.5 py-0 max-lg:max-h-none" data-daftar-item>
                        @foreach ($keranjang as $id => $b)
                            @php
                                $m = $dipilih[$id] ?? null;
                                $hargaSatuan = $m?->price !== null ? (float) $m?->price : (float) str_replace(['.', ' '], '', (string) ($b['harga'] ?? ''));
                                $catatanItem = trim((string) ($b['catatan'] ?? ''));
                            @endphp
                            @continue(! $m)
                            <li wire:key="krj-{{ $id }}" x-data="{ catatan: false }" class="border-t border-[#F3EDE4] py-3 first:border-t-0" data-item-keranjang>
                                {{-- Menu yang baru ditambah digulir ke dalam pandangan; menu sesuai ukuran langsung ke isian harganya --}}
                                <span hidden wire:key="krj-{{ $id }}-{{ (int) $b['qty'] }}"
                                      x-init="if (incar === {{ $id }}) { incar = null; $el.parentElement.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); $el.parentElement.querySelector('[data-isi-harga]:placeholder-shown')?.focus({ preventScroll: true }) }"></span>
                                <div class="flex min-w-0 items-center gap-2.5">
                                    @if ($m->fotoUrl())
                                        <img src="{{ $m->fotoUrl() }}" alt="" class="h-10 w-10 flex-none shrink-0 rounded-lg object-cover">
                                    @else
                                        <span class="h-10 w-10 flex-none shrink-0 rounded-lg" style="background: {{ $warnaKategori($m->menu_group) }}" aria-hidden="true"></span>
                                    @endif
                                    <div class="min-w-0 flex-1">
                                        <div class="truncate text-[13.5px] text-[#2B211A]" title="{{ $m->name }}">{{ $m->name }}</div>
                                        {{-- Satu baris: subtotal · catatan (atau "+ Catatan"), dipotong titik-titik bila panjang --}}
                                        <div class="truncate text-xs text-[#A08C7A]">
                                            <span class="tabular-nums">{{ $hargaSatuan > 0 ? $rp($hargaSatuan * (int) $b['qty']) : 'Harga belum diisi' }}</span>
                                            ·
                                            @if ($catatanItem !== '')
                                                <button type="button" @click="catatan = !catatan" class="inline border-0 bg-transparent p-0 text-left text-xs text-[#A08C7A] hover:text-[#2B211A]" title="Ubah catatan: {{ $catatanItem }}">{{ $catatanItem }}</button>
                                            @else
                                                <button type="button" @click="catatan = !catatan" class="inline border-0 bg-transparent p-0 text-xs text-[#9C5D3B] hover:underline">+ Catatan</button>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="flex flex-none items-center gap-2">
                                        <button type="button" wire:click="kurang({{ $id }})" class="relative flex h-6 w-6 items-center justify-center rounded-full border border-[#E6DCCD] bg-white p-0 text-sm leading-none text-[#2B211A] before:absolute before:-inset-2.5 before:content-[''] hover:border-[#2B211A]" aria-label="{{ (int) $b['qty'] === 1 ? 'Hapus' : 'Kurangi' }} {{ $m->name }}">−</button>
                                        <span class="w-5 text-center text-[13px] font-semibold tabular-nums" data-qty>{{ (int) $b['qty'] }}</span>
                                        <button type="button" wire:click="tambah({{ $id }})" @disabled((int) $b['qty'] >= 20) class="relative flex h-6 w-6 items-center justify-center rounded-full border border-[#E6DCCD] bg-white p-0 text-sm leading-none text-[#2B211A] before:absolute before:-inset-2.5 before:content-[''] hover:border-[#2B211A] disabled:opacity-40" aria-label="Tambah {{ $m->name }}">+</button>
                                    </div>
                                </div>
                                @if ($m->price === null)
                                    <input type="text" inputmode="numeric" wire:model.live.debounce.400ms="keranjang.{{ $id }}.harga" placeholder="Harga per porsi sesuai ukuran, misalnya 85000" aria-label="Harga {{ $m->name }}" data-isi-harga
                                           @if ($errors->has("keranjang.$id.harga")) aria-invalid="true" @endif
                                           @class(['mt-2 block w-full min-w-0 rounded-xl border bg-white px-3 py-2 text-[13px] tabular-nums outline-none placeholder-[#A08C7A] focus:border-[#2B211A]', 'border-status-dirty' => $errors->has("keranjang.$id.harga"), 'border-[#EEE6DA]' => ! $errors->has("keranjang.$id.harga")])>
                                @endif
                                <input type="text" x-show="catatan" x-cloak x-effect="catatan && $nextTick(() => $el.focus())" @keydown.enter.prevent="catatan = false; $el.blur()"
                                       wire:model.live.blur="keranjang.{{ $id }}.catatan" maxlength="150" placeholder="Catatan, misalnya tidak pedas" aria-label="Catatan {{ $m->name }}"
                                       class="mt-2 block w-full min-w-0 rounded-xl border border-[#EEE6DA] bg-white px-3 py-2 text-[13px] outline-none placeholder-[#A08C7A] focus:border-[#2B211A]">
                            </li>
                        @endforeach
                    </ul>
                @endif
                @foreach ($galatKeranjang as $pesan)
                    <p class="m-0 mt-2 text-[13px] font-medium text-status-dirty" role="alert">{{ $pesan }}</p>
                @endforeach

                {{-- Opsi pesanan: tombol pil kecil --}}
                <div class="mt-4 flex flex-col gap-3 border-t border-[#F3EDE4] pt-4" data-opsi-pesanan>
                    {{-- Satu baris: 3 kolom untuk tamu menginap, 2 kolom untuk tamu luar (tanpa Antar ke kamar) --}}
                    <div role="radiogroup" aria-label="Penyajian" aria-required="true" @class(['grid gap-2', 'grid-cols-3' => count($pilihanSaji) === 3, 'grid-cols-2' => count($pilihanSaji) === 2]) data-pilih-penyajian>
                        <span class="sr-only">Penyajian <x-tanda-wajib /></span>
                        @foreach ($pilihanSaji as $v => $l)
                            <label @class(['flex min-h-9 min-w-0 cursor-pointer items-center justify-center whitespace-nowrap rounded-full border px-0.5 py-1.5 text-center text-[13px] transition-colors', $pilAktif => $penyajian === $v, $pilPasif => $penyajian !== $v])>
                                <input type="radio" wire:model.live="penyajian" value="{{ $v }}" class="sr-only">{{ $l }}
                            </label>
                        @endforeach
                    </div>
                    @error('penyajian')<p class="m-0 text-xs font-medium text-status-dirty" data-galat data-error>{{ $message }}</p>@enderror
                    @if ($penyajian === 'dine_in')
                        {{-- Nomor meja (opsional), disimpan di awal catatan pesanan: "Meja 5 · ..." --}}
                        <input type="text" wire:model="meja" maxlength="{{ \App\Models\ServiceOrder::MAKS_MEJA }}" placeholder="Nomor meja" aria-label="Nomor meja (opsional)" autocomplete="off"
                               class="w-full rounded-xl border border-[#EEE6DA] bg-white px-3 py-2 text-[13px] outline-none placeholder-[#A08C7A] focus:border-[#2B211A]" data-isian-meja>
                        @error('meja')<p class="m-0 text-xs font-medium text-status-dirty" data-galat data-error>{{ $message }}</p>@enderror
                    @endif
                    <div x-data="{ buka: @js($catatan !== '') }">
                        <button type="button" x-show="!buka" @click="buka = true; $nextTick(() => $refs.catatanPesanan.focus())" class="wt-sentuh border-0 bg-transparent p-0 text-xs text-[#9C5D3B] hover:underline">+ Catatan pesanan</button>
                        <input type="text" x-ref="catatanPesanan" x-show="buka" x-cloak wire:model="catatan" maxlength="255" placeholder="Catatan pesanan, misalnya tanpa sambal" aria-label="Catatan pesanan"
                               class="w-full rounded-xl border border-[#EEE6DA] bg-white px-3 py-2 text-[13px] outline-none placeholder-[#A08C7A] focus:border-[#2B211A]">
                    </div>
                </div>
            </div>

            {{-- Kaki: pembayaran, Total, tombol simpan; selalu terlihat (juga saat panel bawah tertutup) --}}
            <div class="flex-none border-t border-[#F3EDE4] px-6 pb-6 pt-4 max-lg:px-5 max-lg:pb-4 max-lg:pt-3" :class="!lembar && 'max-lg:border-t-0'">
                <div class="flex flex-col gap-2" :class="!lembar && 'max-lg:hidden'">
                    @if ($jenis === 'kamar')
                        <div role="radiogroup" aria-label="Pembayaran" aria-required="true" class="grid grid-cols-2 gap-1.5" data-pilih-tagih>
                            @foreach (['kamar' => 'Tagihan kamar', 'sekarang' => 'Bayar sekarang'] as $v => $l)
                                <label @class([$pil, 'cursor-pointer justify-center', $pilAktif => $tagih === $v, $pilPasif => $tagih !== $v])>
                                    <input type="radio" wire:model.live="tagih" value="{{ $v }}" class="sr-only">{{ $l }}
                                </label>
                            @endforeach
                        </div>
                    @endif
                    @if ($bayarSekarang && $bayarId === null)
                        {{-- Isian bersama meja check-out (IsianBayar), selalu sebesar total; tanpa form karena sudah di dalam form simpan --}}
                        <div data-pilih-metode>
                            @include('livewire.staf.partials.isian-bayar', ['sisa' => $subtotal, 'metodeBoleh' => $metodeKasir, 'ringkasan' => false, 'nominal' => false, 'tanpaForm' => true])
                        </div>
                    @elseif ($bayarSekarang)
                        <p class="m-0 text-xs text-[#A08C7A]">Selesaikan penerimaan pembayaran di bawah dulu.</p>
                    @endif
                    @error('tagih')<p class="m-0 text-xs font-medium text-status-dirty" data-galat data-error>{{ $message }}</p>@enderror
                </div>
                <div class="mt-4 flex items-baseline justify-between gap-3 max-lg:mt-0" :class="lembar && 'max-lg:mt-4'">
                    {{-- Di bawah lg: ketuk untuk membuka atau menutup daftar lengkap --}}
                    <button type="button" @click="lembar = !lembar" :aria-expanded="lembar" class="-ml-1 flex min-h-11 items-center gap-1.5 rounded-full border-0 bg-transparent px-1 text-left text-sm text-[#2B211A] lg:hidden" data-buka-pesanan>
                        <span x-text="lembar ? 'Sembunyikan' : 'Lihat pesanan'">Lihat pesanan</span><span class="text-[#A08C7A]">· {{ $porsi }} porsi</span>
                        <x-staf.ikon nama="panah" ukuran="14" class="transition-transform" ::class="!lembar && 'rotate-180'" />
                    </button>
                    <span class="text-sm text-[#2B211A] max-lg:hidden">Total</span>
                    <span class="text-2xl font-semibold tabular-nums text-[#2B211A]" data-total-kasir>{{ $rp($subtotal) }}</span>
                </div>
                {{-- Kunci berganti bersama alasan dari server, jadi Alpine membaca ulang alasannya --}}
                <div wire:key="tombol-simpan-{{ md5($alasanServer.$jenis) }}" class="mt-3"
                     x-data="{ server: @js($alasanServer), luar: @js($jenis === 'luar'), get alasan() { return this.server || (this.luar && (!isi.nama.trim() || !isi.hp.trim()) ? 'Isi nama dan nomor WhatsApp tamu' : ''); } }">
                    <button type="submit" wire:loading.attr="disabled" wire:target="simpan" :disabled="alasan !== ''"
                            @disabled($alasanServer !== '' || ($jenis === 'luar' && (trim($nama) === '' || trim($hp) === '')))
                            class="w-full rounded-2xl border-0 bg-[#2B211A] py-3.5 text-sm font-semibold normal-case text-white hover:bg-[#3D3026] disabled:cursor-not-allowed disabled:opacity-40" data-tombol-simpan-kasir>
                        <span wire:loading.remove wire:target="simpan">Simpan pesanan{{ $bayarSekarang ? ' · '.$metodeKasir[$metode] : '' }}</span><span wire:loading wire:target="simpan">Menyimpan…</span>
                    </button>
                    <p class="m-0 mt-1.5 text-center text-xs text-[#A08C7A]" x-show="alasan" x-text="alasan" data-alasan-kasir>{{ $alasanServer ?: ($jenis === 'luar' && (trim($nama) === '' || trim($hp) === '') ? 'Isi nama dan nomor WhatsApp tamu' : '') }}</p>
                </div>
            </div>
        </form>
    </div>

    {{-- Bagian lain di bawah grid menu --}}
    <div class="mt-8 flex flex-col gap-4 lg:mr-[392px]">
        @if ($terakhir)
            <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-[#EEE6DA] bg-white px-5 py-4 text-[13px]" role="status" data-pesanan-terakhir>
                <span class="font-semibold">{{ $terakhir['kode'] }} {{ ($terakhir['dibayar'] ?? false) ? 'dibayar, masuk dapur.' : 'masuk dapur.' }}</span>
                @can('view-fnb')<a href="{{ $terakhir['struk'] }}" target="_blank" rel="noopener" class="{{ $pil }} {{ $pilPasif }} bg-transparent hover:no-underline" data-cetak-struk>Cetak struk</a>@endcan
                @if ($terakhir['url'])
                    <span class="text-[#A08C7A]">Kirim status pesanan ke tamu:</span>
                    <a href="{{ $terakhir['url'] }}" target="_blank" rel="noopener" class="text-[#9C5D3B]">Halaman status</a>
                @endif
                @if ($terakhir['wa'])<a href="{{ $terakhir['wa'] }}" target="_blank" rel="noopener" class="{{ $pil }} {{ $pilAktif }} hover:no-underline">Kirim lewat WhatsApp</a>@endif
                <button type="button" wire:click="tutupTerakhir" class="ml-auto flex h-9 w-9 items-center justify-center rounded-full border-0 bg-transparent p-0 text-[#A08C7A] hover:text-[#2B211A]" aria-label="Tutup"><x-staf.ikon nama="tutup" ukuran="16" /></button>
            </div>
        @endif

        {{-- Menunggu pembayaran: pesanan bayar sekarang yang belum lunas (24 jam terakhir); setelah dibayar masuk dapur.
             Tidak ditampilkan bila kosong. --}}
        @if ($belumDibayar->isNotEmpty())
            <section class="rounded-2xl border border-[#EEE6DA] bg-white p-5" aria-labelledby="judul-belum-bayar" data-menunggu-bayar>
                <h2 id="judul-belum-bayar" class="m-0 text-[15px] font-semibold">Menunggu pembayaran <span class="ml-1 font-normal text-[#B9A897]">{{ $belumDibayar->count() }}</span></h2>
                <p class="m-0 mt-0.5 text-[12px] text-[#A08C7A]" data-catatan-masuk-dapur>Pesanan masuk dapur setelah pembayaran diterima.</p>
                <ul class="m-0 mt-3 flex list-none flex-col p-0 text-[13px]">
                    @foreach ($belumDibayar as $x)
                        <li wire:key="belum-{{ $x->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-[#F3EDE4] py-3 first:border-t-0">
                            <span class="font-semibold tabular-nums">{{ $x->order_code }}</span>
                            <span class="text-[#A08C7A]">{{ $x->customer?->full_name }} · {{ PM::ringkasMenu($x) }} · {{ JadwalResto::terjadwal($x) ? 'Terjadwal '.JadwalResto::label($x->order_date) : $x->order_date->format('H.i') }}</span>
                            <span class="ml-auto font-semibold tabular-nums">{{ $rp($x->invoice?->total_amount) }}</span>
                            @if ($bayarId === $x->id)
                                {{-- Isian bersama meja check-out (IsianBayar), selalu sebesar tagihan pesanan --}}
                                <div class="w-full max-w-[520px]" data-terima-bayar>
                                    @include('livewire.staf.partials.isian-bayar', ['sisa' => (float) $x->invoice?->sisa(), 'aksi' => 'terimaBayar', 'tombol' => 'Terima '.$rp($x->invoice?->total_amount),
                                        'metodeBoleh' => $metodeKasir, 'ringkasan' => false, 'nominal' => false, 'batal' => 'batalBayar'])
                                    @error('status')<span class="text-[12px] text-status-dirty" data-error>{{ $message }}</span>@enderror
                                </div>
                            @else
                                <button type="button" wire:click="mulaiBayar({{ $x->id }})" class="{{ $pil }} {{ $pilPasif }} bg-transparent">Terima pembayaran</button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        {{-- Terjadwal: pesan nanti dan pra-pesan yang belum waktunya; masuk papan pesanan 30 menit sebelumnya --}}
        @if ($terjadwal->isNotEmpty())
            <section class="rounded-2xl border border-[#EEE6DA] bg-white p-5" aria-labelledby="judul-terjadwal-kasir" data-kolom-terjadwal>
                <h2 id="judul-terjadwal-kasir" class="m-0 text-[15px] font-semibold">Terjadwal <span class="ml-1 font-normal text-[#B9A897]">({{ $terjadwal->count() }})</span></h2>
                <ul class="m-0 mt-2 flex list-none flex-col p-0 text-[13px]">
                    @foreach ($terjadwal as $x)
                        <li wire:key="jadwal-{{ $x->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t border-[#F3EDE4] py-2.5 first:border-t-0">
                            <span class="font-semibold tabular-nums">{{ JadwalResto::label($x->order_date) }}</span>
                            <span class="font-semibold tabular-nums">{{ $x->order_code }}</span>
                            <span class="text-[#A08C7A]">{{ PM::jenis($x) }} · {{ PM::ringkasMenu($x) }}</span>
                            @if ($x->reservationRoom?->reservation && $x->reservationRoom->reservation->status !== 'checked_in')
                                <span class="rounded-full bg-[rgba(232,172,69,.2)] px-2 py-0.5 text-[11px] font-semibold text-[#8A5E10]">Pra-pesan · belum check-in</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</div>
