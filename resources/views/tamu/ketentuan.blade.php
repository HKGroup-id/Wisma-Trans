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
        <nav class="mb-6 flex flex-wrap gap-2" aria-label="Bagian ketentuan">
            @foreach ($bagian as $b)
                <a href="#{{ $b['id'] }}" class="inline-flex min-h-10 pointer-coarse:min-h-11 items-center rounded-full border border-cream-400 bg-cream-50 px-4 text-[13px] font-semibold text-brown-800 hover:border-clay-500 hover:text-clay-600 hover:no-underline">{{ $b['judul'] }}</a>
            @endforeach
        </nav>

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
