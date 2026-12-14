{{-- Versi teks biasa App\Mail\RingkasanReservasi (data dan urutan sama dengan versi HTML) --}}
{!! mb_strtoupper($label) !!} · {!! $nama !!}

{!! $judul !!}
{!! $pembuka !!}
@if ($kodeAtas)

Kode reservasi: {!! $kode !!}
@if ($qr ?? null)
{!! \App\Support\QrReservasi::TEKS_WA !!}
{!! $qr['url'] !!}
@endif
@endif
@if ($uangMuka)

{!! mb_strtoupper($uangMuka['label']) !!}: {!! $uangMuka['nominal'] !!}
Bayar sebelum {!! $uangMuka['tanggal'] !!} pukul {!! $uangMuka['jam'] !!}
{!! $uangMuka['tombol'] !!}: {!! $url !!}
{!! $uangMuka['metode'] !!}
@endif

JADWAL MENGINAP
Check-in: {!! $jadwal['masuk'] !!}{!! $jadwal['jamMasuk'] ? ', '.$jadwal['jamMasuk'] : '' !!}
Durasi: {!! $jadwal['malam'] !!}
Check-out: {!! $jadwal['keluar'] !!}{!! $jadwal['jamKeluar'] ? ', '.$jadwal['jamKeluar'] : '' !!}
@if ($batasNoShow ?? null)
Batas kedatangan: {!! $batasNoShow['waktu'] !!}
{!! $batasNoShow['teks'] !!}
@endif
@if ($resto ?? null)

PESAN MAKANAN
{!! $resto['teks'] !!}
{!! $resto['tombol'] !!}: {!! $resto['url'] !!}
{!! $resto['jam'] !!}
@if ($resto['laundry'] ?? null)
{!! $resto['laundry'] !!}
@endif
@endif
@if ($kamar)

KAMAR
@foreach ($kamar as $k)
- {!! $k['judul'] !!}{!! $k['keterangan'] ? ': '.$k['keterangan'] : '' !!}{!! $k['harga'] ? ' — '.$k['harga'] : '' !!}
@if ($k['label'])
  Tambahan: {!! implode(', ', $k['label']) !!}
@endif
@endforeach
@endif
@if ($pembayaran)

PEMBAYARAN
@foreach ($pembayaran['baris'] as $b)
{!! $b['label'] !!}{!! $b['nilai'] !== '' ? ': '.$b['nilai'] : '' !!}
@endforeach
@if ($pembayaran['catatan'])
{!! $pembayaran['catatan'] !!}
@endif
@endif
@if ($akses)

AKSES CEK PESANAN
Kode reservasi: {!! $akses['kode'] !!}
@if ($akses['token'])
Token: {!! mb_strtoupper($akses['token']) !!}
@endif
{!! $akses['teks'] !!}
@endif
@if ($alasan)

ALASAN
{!! $alasan !!}
@endif
@if ($peringatan)

{!! $peringatan !!}
@endif
@if ($checkIn)

SAAT CHECK-IN
@foreach ($checkIn as $poin)
- {!! $poin !!}
@endforeach
@endif
@if ($ubahBatal)

Ubah atau batal: {!! $ubahBatal !!}
@endif
@if ($tombolBawah)

{!! $tombol !!}: {!! $url !!}
@if ($tautanKedua)
{!! $tautanKedua['label'] !!}: {!! $tautanKedua['url'] !!}
@endif
@if ($peta)
Petunjuk arah: {!! $peta !!}
@endif
@endif

{!! $nama !!} · {!! $alamat !!}
Resepsionis 24 jam · Telepon/WhatsApp {!! $telepon !!}
Email ini dikirim otomatis. Balas email ini atau hubungi WhatsApp bila ada pertanyaan.
@if ($cadangan)
Tombol tidak bisa diklik? Buka tautan ini: {!! $url !!}
@endif
