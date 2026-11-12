@props([
    'name' => null,      // nama isian untuk formulir GET/POST biasa
    'nilai' => null,     // nilai awal Y-m-d
    'min' => null,       // tanggal paling awal yang boleh dipilih (Y-m-d)
    'max' => null,       // tanggal paling akhir yang boleh dipilih (Y-m-d)
    'kosong' => false,   // boleh dikosongkan (penyaring)
    'placeholder' => 'dd/mm/yyyy',
    'label' => null,     // label aksesibilitas
    'kirim' => false,    // kirim formulir induk setiap tanggal berubah (penyaring GET)
    'hari' => false,     // setinggi 44px, tanggal tebal
])
{{--
    Pemilih tanggal panel staf: sekarang memakai input tanggal bersama (x-input-tanggal, flatpickr) yang tampil dd/mm/yyyy
    dengan nama hari di kanan. wire:model / wire:model.live diteruskan apa adanya; nilai yang dikirim tetap Y-m-d.
--}}
<x-input-tanggal :name="$name" :value="$nilai" :min="$min" :max="$max" :kosong="$kosong" :label="$label" :kirim="$kirim"
                 :placeholder="$kosong && $placeholder === 'Pilih tanggal' ? 'Semua tanggal' : $placeholder"
                 :kelas-isian="$hari ? 'min-h-11 font-semibold' : ''" {{ $attributes }} />
