@php
    use App\Support\KetentuanReservasi;

    // Teks aturan dari satu sumber (KetentuanReservasi); angka dibaca dari pengaturan, jadi ikut berubah bila pengaturan diubah
    $bagian = [
        ['id' => 'perorangan', 'judul' => KetentuanReservasi::JUDUL_PERORANGAN, 'ikon' => 'kasur', 'poin' => KetentuanReservasi::perorangan()],
        ['id' => 'instansi', 'judul' => KetentuanReservasi::JUDUL_INSTANSI, 'ikon' => 'gedung', 'poin' => KetentuanReservasi::instansi()],
        ['id' => 'aula', 'judul' => KetentuanReservasi::JUDUL_AULA, 'ikon' => 'aula', 'poin' => KetentuanReservasi::aula()],
    ];
@endphp

<x-layouts.guest title="Ketentuan Reservasi">
<div class="animate-wt-masuk">
    <x-tamu.kepala-halaman judul="Ketentuan Reservasi" teks="Aturan pemesanan kamar untuk tamu perorangan dan instansi, serta sewa aula. Ada pertanyaan? Hubungi kami di {{ KetentuanReservasi::kontak() }}." />

    <div class="wt-container max-w-[820px] py-8 sm:py-10">
        {{-- HP: satu baris yang bisa digeser sampai tepi kanan layar (margin/padding kanan = padding wt-container) dengan gradasi
             memudar; sm ke atas tetap flex-wrap tanpa gradasi. Bagian yang sedang dilihat ditandai (data-aktif, aria-current)
             lewat IntersectionObserver; di HP baris digeser mendatar ke tombol aktif tanpa menggulir halaman. --}}
        <div class="relative -mr-4 mb-6 sm:mr-0"
             x-data="{
                 aktif: @js($bagian[0]['id'] ?? null),
                 ids: @js(array_column($bagian, 'id')),
                 hitung() {
                     const bawah = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 2;
                     if (bawah) { this.aktif = this.ids[this.ids.length - 1]; return; }
                     let pilih = this.ids[0];
                     for (const id of this.ids) { const el = document.getElementById(id); if (el && el.getBoundingClientRect().top <= window.innerHeight * 0.4) pilih = id; }
                     this.aktif = pilih;
                 },
                 geser() {
                     const nav = this.$refs.nav, t = nav.querySelector('[data-aktif]');
                     if (! t || nav.scrollWidth <= nav.clientWidth) return;
                     const n = nav.getBoundingClientRect(), b = t.getBoundingClientRect();
                     if (b.left < n.left) nav.scrollBy({ left: b.left - n.left - 16, behavior: 'smooth' });
                     else if (b.right > n.right - 40) nav.scrollBy({ left: b.right - n.right + 56, behavior: 'smooth' });
                 },
                 init() {
                     const amati = new IntersectionObserver(() => this.hitung(), { threshold: [0, 0.25, 0.5, 0.75, 1] });
                     this.ids.forEach((id) => { const el = document.getElementById(id); if (el) amati.observe(el); });
                     this.$watch('aktif', () => this.$nextTick(() => this.geser()));
                 },
             }" @scroll.window.passive.debounce.100ms="hitung()">
            <nav x-ref="nav" class="flex flex-nowrap gap-2 overflow-x-auto py-0.5 pr-4 [scrollbar-width:none] sm:flex-wrap sm:overflow-visible sm:pr-0 [&::-webkit-scrollbar]:hidden" aria-label="Bagian ketentuan">
                @foreach ($bagian as $b)
                    <a href="#{{ $b['id'] }}" @click="aktif = @js($b['id'])" :data-aktif="aktif === @js($b['id']) ? '' : null" :aria-current="aktif === @js($b['id']) ? 'true' : null" @if ($loop->first) data-aktif aria-current="true" @endif
                       class="inline-flex min-h-10 flex-none items-center whitespace-nowrap rounded-full border border-cream-400 bg-cream-50 px-4 text-[13px] font-semibold text-brown-800 pointer-coarse:min-h-11 hover:border-clay-500 hover:text-clay-600 hover:no-underline data-[aktif]:border-clay-500 data-[aktif]:bg-[rgba(181,113,74,.08)] data-[aktif]:text-clay-600">{{ $b['judul'] }}</a>
                @endforeach
            </nav>
            <span class="pointer-events-none absolute inset-y-0 right-0 w-10 bg-linear-to-l from-cream-100 to-transparent sm:hidden" aria-hidden="true"></span>
        </div>

        @foreach ($bagian as $b)
            <section id="{{ $b['id'] }}" class="wt-card mb-6 scroll-mt-24 p-5 sm:p-6" aria-labelledby="judul-{{ $b['id'] }}" data-ketentuan="{{ $b['id'] }}">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-9 w-9 flex-none items-center justify-center rounded-full bg-cream-200 text-clay-600" aria-hidden="true"><x-tamu.ikon :nama="$b['ikon']" ukuran="18" /></span>
                    <h2 id="judul-{{ $b['id'] }}" class="m-0 font-display text-lg font-extrabold text-ink-900">{{ $b['judul'] }}</h2>
                </div>
                <dl class="m-0 mt-4 flex flex-col divide-y divide-cream-300">
                    @foreach ($b['poin'] as $p)
                        <div class="grid gap-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-[170px_1fr] sm:gap-4">
                            <dt class="text-[13px] font-bold text-ink-900">{{ $p['judul'] }}</dt>
                            <dd class="m-0 text-sm leading-relaxed text-ink-900">{{ $p['teks'] }}</dd>
                        </div>
                    @endforeach
                </dl>
                @if ($b['id'] === 'aula')
                    <a href="{{ route('aula.ajukan') }}"{!! \App\Livewire\Tamu\SewaAula::klikMasuk() !!} class="mt-5 inline-flex h-11 items-center rounded-sm bg-clay-500 px-6 font-display text-xs font-semibold uppercase tracking-[.12em] text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline">Ajukan sewa aula</a>
                @elseif ($b['id'] === 'instansi')
                    <a href="{{ route('instansi') }}"{!! \App\Support\MasukInstansi::klik() !!} class="mt-5 inline-flex h-11 items-center rounded-sm bg-clay-500 px-6 font-display text-xs font-semibold uppercase tracking-[.12em] text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline">Ajukan reservasi instansi</a>
                @else
                    <a href="{{ route('kamar') }}" class="mt-5 inline-flex h-11 items-center rounded-sm bg-clay-500 px-6 font-display text-xs font-semibold uppercase tracking-[.12em] text-cream-50 hover:bg-clay-600 hover:text-cream-50 hover:no-underline">Pesan kamar</a>
                @endif
            </section>
        @endforeach
    </div>
</div>
</x-layouts.guest>
