<?php

use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PengingatPenagihan;
use App\Services\Keuangan\PiutangService;
use App\Services\Layanan\AulaService;
use App\Services\Layanan\PesananMakananService;
use App\Services\Maintenance\PengingatJadwalPerawatan;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\ReservasiService;
use App\Services\SmartCleaning\TugasHousekeepingService;
use App\Support\KesehatanSistem;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Reservasi online yang uang mukanya tidak dibayar sampai batas waktu: dibatalkan, kamar kembali tersedia
Artisan::command('reservasi:batalkan-kedaluwarsa', function (ReservasiService $reservasi, NotifikasiReservasi $notifikasi, PembayaranMidtrans $midtrans) {
    $batal = $reservasi->batalkanKedaluwarsa();
    foreach ($batal as $r) {
        $midtrans->akhiriTagihan($r);
        $notifikasi->dibatalkanOtomatis($r);
    }
    $this->info(count($batal).' reservasi dibatalkan.');
})->purpose('Batalkan reservasi yang lewat batas bayar uang muka');

// Pesanan makanan bayar sekarang yang tidak dibayar sampai batas (15 menit pesan sekarang, paling lama 60 menit pesan nanti): dibatalkan
Artisan::command('pesanan:batalkan-kedaluwarsa', function (PesananMakananService $pesanan) {
    $this->info($pesanan->batalkanKedaluwarsa().' pesanan makanan dibatalkan.');
})->purpose('Batalkan pesanan makanan online yang lewat batas bayar');

// Cadangan notifikasi Midtrans: pembayaran online yang masih pending (< 2 hari) dicek langsung ke Midtrans
Artisan::command('midtrans:sinkron', function (PembayaranMidtrans $midtrans) {
    if (! PembayaranMidtrans::siap()) {
        $this->info('Kunci Midtrans kosong, sinkron dilewati.');

        return;
    }
    $this->info($midtrans->sinkronSemua().' pembayaran online diperbarui dari Midtrans.');
})->purpose('Cek status pembayaran online yang masih menunggu ke Midtrans');

// Tamu yang tidak datang sampai batasnya (jam check-out esok hari setelah tanggal masuk, atau sehari setelah perkiraan tiba bagi tamu datang terlambat): no_show, uang muka hangus
Artisan::command('reservasi:tandai-tidak-datang', function (ReservasiService $reservasi) {
    $this->info($reservasi->tandaiTidakDatang().' reservasi ditandai tidak datang.');
})->purpose('Tandai reservasi yang tamunya tidak datang');

// Perawatan rutin yang terlambat atau harus dilakukan dalam 7 hari: Manager diingatkan lewat WhatsApp dan email, sekali sehari
Artisan::command('maintenance:pengingat-jadwal {--paksa : kirim lagi walau hari ini sudah terkirim}', function (PengingatJadwalPerawatan $pengingat) {
    $jumlah = $pengingat->kirim((bool) $this->option('paksa'));
    $this->info($jumlah ? "Pengingat {$jumlah} jadwal perawatan dikirim ke Manager." : 'Tidak ada pengingat yang dikirim.');
})->purpose('Ingatkan Manager tentang perawatan rutin yang terlambat atau segera dilakukan');

// Tugas Housekeeping hari sebelumnya yang belum dimulai: dibatalkan, kamar yang masih kotor ikut prioritas berikutnya
Artisan::command('housekeeping:batalkan-tugas-lama', function (TugasHousekeepingService $tugas) {
    $this->info($tugas->batalkanTugasLama().' tugas Housekeeping hari sebelumnya dibatalkan.');
})->purpose('Batalkan tugas Housekeeping hari sebelumnya yang belum dimulai');

// Penagihan instansi harian (idempoten, menyusul bila sempat tidak berjalan): nota sewa aula instansi, nota periode
// menginap panjang, draft tagihan bulanan, dan status lewat jatuh tempo
Artisan::command('penagihan:harian', function (PiutangService $piutang) {
    $h = $piutang->harian();
    $this->info("Nota aula {$h['aula']}, nota periode {$h['periode']}, draft tagihan bulanan {$h['bulanan']}, ditandai lewat jatuh tempo {$h['overdue']}.");
})->purpose('Buat nota aula dan periode instansi, draft tagihan bulanan, dan tandai tagihan lewat jatuh tempo');

// Pengingat penagihan: ringkasan ke Manager (H-n), lalu pengingat ke instansi menunggu diperiksa Manager
Artisan::command('penagihan:pengingat', function (PengingatPenagihan $pengingat) {
    $h = $pengingat->jalankan();
    $this->info("Pengingat internal {$h['internal']}, pengingat instansi menunggu diperiksa {$h['instansi']}, dibatalkan {$h['dibatalkan']}.");
})->purpose('Kirim ringkasan tagihan instansi ke Manager dan siapkan pengingat ke instansi');

// Aula perorangan yang belum lunas sampai (tanggal acara - 1 hari) pukul jam check-in: batal otomatis, penyewa diberi tahu (BPMN 4.2.5)
Artisan::command('aula:batalkan-belum-lunas', function (AulaService $aula, NotifikasiLayanan $notifikasi) {
    $batal = $aula->batalkanBelumLunas();
    foreach ($batal as $b) {
        $notifikasi->aulaBelumLunas($b);
    }
    $this->info(count($batal).' pemesanan aula dibatalkan.');
})->purpose('Batalkan pemesanan aula perorangan yang belum lunas sampai batas H-1');

// Denyut penjadwal untuk Kesehatan sistem di Dashboard Admin: tanpa denyut lebih dari 30 menit berarti schedule:work tidak berjalan
Schedule::call(fn () => KesehatanSistem::denyutPenjadwal())->everyMinute()->name('denyut-penjadwal');
Schedule::command('penagihan:harian')->dailyAt('00:10')->withoutOverlapping();
Schedule::command('penagihan:pengingat')->dailyAt('07:30')->withoutOverlapping();
Schedule::command('reservasi:batalkan-kedaluwarsa')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('midtrans:sinkron')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('pesanan:batalkan-kedaluwarsa')->everyMinute()->withoutOverlapping();
// Tiap 15 menit karena batas tamu datang terlambat jatuh pada jam check-out, bukan tengah malam
Schedule::command('aula:batalkan-belum-lunas')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('reservasi:tandai-tidak-datang')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('housekeeping:batalkan-tugas-lama')->dailyAt('00:05')->withoutOverlapping();
Schedule::command('maintenance:pengingat-jadwal')->dailyAt('07:00')->withoutOverlapping();
