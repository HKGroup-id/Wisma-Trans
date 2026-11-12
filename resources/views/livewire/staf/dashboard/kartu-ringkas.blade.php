{{-- Kartu angka kepala Dashboard (DaftarKerja::kartu); kosong untuk peran tanpa kartu --}}
<div>{{-- satu elemen akar untuk Livewire --}}
@if ($ringkas)
    @php
        // Dashboard Admin: empat kartu sama tinggi, label huruf biasa, angka besar; "32 / 32" dengan "/ 32" kecil abu-abu
        $merah = collect($sistem)->where('status', 'merah');
        $warna = ['hijau' => 'bg-[rgba(92,158,103,.14)] text-status-available', 'merah' => 'bg-[rgba(212,81,74,.12)] text-status-dirty', 'abu' => 'bg-cream-200 text-ink-500'];
        $kotak = 'wt-card flex h-full min-w-0 flex-col rounded-xl px-4 py-3.5 text-ink-900';
    @endphp
    <div class="grid grid-cols-2 gap-3 xl:grid-cols-4" data-kartu-ringkas>
        @foreach ($kartu as $k)
            @php [$utama, $per] = array_pad(explode(' / ', $k['nilai'], 2), 2, null); @endphp
            <div wire:key="kr-{{ $k['kunci'] }}" data-kartu-ringkas-butir="{{ $k['kunci'] }}" class="{{ $kotak }}">
                <a href="{{ $k['url'] }}" class="block text-ink-900 hover:text-clay-600 hover:no-underline">
                    <span class="block text-[13px] leading-snug text-ink-500 sm:truncate">{{ $k['label'] }}</span>
                    <span @class(['mt-1 block truncate font-display font-bold leading-tight tabular-nums', 'text-[26px]' => mb_strlen($utama) <= 8, 'text-[20px] sm:text-[24px]' => mb_strlen($utama) > 8])>{{ $utama }}@if ($per !== null)<span class="text-[15px] font-semibold text-ink-500"> / {{ $per }}</span>@endif</span>
                </a>
                @if ($k['kunci'] === 'staf-aktif' && $perPeran)
                    {{-- Staf aktif per peran: tautan ke Pengguna tersaring --}}
                    <span class="mt-1 flex flex-wrap gap-x-2 gap-y-0.5 text-[12px]" data-staf-per-peran>
                        @foreach ($perPeran as $r)
                            <a href="{{ route('staf.pengguna.index', ['peran' => $r['kode']]) }}" class="whitespace-nowrap text-ink-500 hover:text-clay-600" title="{{ $r['nama'] }}: {{ $r['jumlah'] }} orang">{{ $r['nama'] }} <span class="font-semibold tabular-nums text-ink-900">{{ $r['jumlah'] }}</span></a>
                        @endforeach
                    </span>
                @else
                    <span class="mt-1 block text-[12px] leading-snug text-ink-500 sm:truncate" title="{{ $k['ket'] }}">{{ $k['ket'] }}</span>
                    @if (! empty($k['merah']))
                        <span class="mt-0.5 block text-[12px] font-semibold leading-snug text-status-dirty sm:truncate" data-merah>{{ $k['merah'] }}</span>
                    @endif
                @endif
            </div>
        @endforeach
        @if ($sistem)
            <div class="{{ $kotak }}" data-kartu-kesehatan>
                <span class="block truncate text-[13px] text-ink-500">Kesehatan sistem</span>
                <span class="mt-2 flex flex-wrap gap-1.5">
                    @foreach ($sistem as $l)
                        @if ($l['status'] === 'merah')
                            <a href="#peringatan-{{ $l['id'] }}" class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[12px] font-medium hover:no-underline {{ $warna['merah'] }}"
                               title="{{ $l['nama'] }}: {{ $l['ket'] }}" data-lencana-sistem="merah">
                                <span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ $l['nama'] }}
                            </a>
                        @else
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-[12px] font-medium {{ $warna[$l['status']] }}" title="{{ $l['nama'] }}: {{ $l['ket'] }}" data-lencana-sistem="{{ $l['status'] }}">
                                <span class="h-1.5 w-1.5 rounded-full bg-current"></span>{{ $l['nama'] }}<span class="sr-only">: {{ $l['ket'] }}</span>
                            </span>
                        @endif
                    @endforeach
                </span>
                <span @class(['mt-auto block pt-1.5 text-[12px]', 'font-semibold text-status-dirty' => $merah->isNotEmpty(), 'text-ink-500' => $merah->isEmpty()]) data-ringkasan-sistem>
                    {{ $merah->isEmpty() ? 'Semua layanan normal' : $merah->count().' layanan perlu perhatian' }}
                </span>
            </div>
        @endif
    </div>
@else
<div @class(['grid grid-cols-2 gap-3 lg:grid-cols-4', 'hidden' => ! $kartu]) data-kartu-ringkas>
    @foreach ($kartu as $k)
        <a href="{{ $k['url'] }}" wire:key="kr-{{ $k['kunci'] }}" data-kartu-ringkas-butir="{{ $k['kunci'] }}"
           class="wt-card block min-w-0 rounded-xl px-4 py-3.5 text-ink-900 hover:border-cream-400 hover:bg-row-hover hover:text-ink-900 hover:no-underline">
            <div class="truncate text-[11px] font-semibold uppercase tracking-[.08em] text-ink-500">{{ $k['label'] }}</div>
            <div class="mt-1 font-display text-[24px] font-extrabold leading-tight tabular-nums">{{ $k['nilai'] }}</div>
            <div class="mt-0.5 truncate text-[12px] text-ink-500">{{ $k['ket'] }}</div>
        </a>
    @endforeach
</div>
@endif
</div>
