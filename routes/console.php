<?php

use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PengingatPenagihan;
use App\Services\Keuangan\PiutangService;
use App\Services\Layanan\AulaService;
use App\Services\Layanan\LaundryService;
use App\Services\Layanan\PesananMakananService;
use App\Services\Maintenance\PengingatJadwalPerawatan;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Notifikasi\NotifikasiManager;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\ReservasiService;
use App\Services\SmartCleaning\PembagianOtomatis;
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

// Pengajuan instansi yang belum diputuskan sampai tanggal masuknya lewat: ditolak otomatis, narahubung diberi tahu
// (WhatsApp/email penolakan yang sama dengan penolakan Manager, lewat KirimNanti)
Artisan::command('reservasi:tolak-pengajuan-kedaluwarsa', function (ReservasiService $reservasi, NotifikasiReservasi $notifikasi) {
    $tolak = $reservasi->tolakPengajuanKedaluwarsa();
    foreach ($tolak as $r) {
        $notifikasi->keputusanInstansi($r->loadMissing('customer'), ReservasiService::ALASAN_KEDALUWARSA);
    }
    $this->info(count($tolak).' pengajuan instansi kedaluwarsa ditolak.');
})->purpose('Tolak pengajuan instansi yang belum diputuskan sampai tanggal masuk');

// Pengajuan aula yang tidak diputuskan Manager dalam AulaService::JAM_KEPUTUSAN jam (atau sampai jam mulai acara):
// ditolak otomatis "Belum diproses dalam 3×24 jam", penyewa diberi tahu (pesan penolakan yang sama dengan penolakan Manager)
Artisan::command('aula:tolak-kedaluwarsa', function (AulaService $aula, NotifikasiLayanan $notifikasi) {
    $tolak = $aula->tolakKedaluwarsa();
    foreach ($tolak as $b) {
        $notifikasi->aula($b);
    }
    $this->info(count($tolak).' pengajuan aula kedaluwarsa ditolak.');
})->purpose('Tolak pengajuan aula yang belum diputuskan dalam 3×24 jam');

// Pengajuan aula yang menunggu lebih dari AulaService::JAM_PENGINGAT jam: pengingat ke Manager, sekali per pengajuan
Artisan::command('aula:ingatkan-pengajuan', function (AulaService $aula, NotifikasiManager $manager) {
    $daftar = $aula->perluPengingat();
    foreach ($daftar as $b) {
        $manager->pengingatAula($b);
    }
    $this->info(count($daftar).' pengingat pengajuan aula dikirim.');
})->purpose('Ingatkan Manager tentang pengajuan aula yang belum diputuskan lewat 24 jam');

// Pengajuan instansi yang belum diproses lewat ReservasiService::JAM_PROSES_PENGAJUAN jam: pengingat ke Manager, sekali per
// pengajuan (ditandai di reservation_logs). Pengajuan yang sudah diputuskan tidak diingatkan.
Artisan::command('reservasi:ingatkan-pengajuan', function (ReservasiService $reservasi, NotifikasiManager $manager) {
    $daftar = $reservasi->tandaiPengajuanPerluPengingat();
    foreach ($daftar as $r) {
        $manager->pengajuanLewatBatas($r);
    }
    $this->info(count($daftar).' pengingat pengajuan instansi dikirim ke Manager.');
})->purpose('Ingatkan Manager tentang pengajuan instansi yang belum diproses lewat 24 jam');

// Pesanan makanan bayar sekarang yang tidak dibayar sampai batas (15 menit pesan sekarang, paling lama 60 menit pesan nanti): dibatalkan
Artisan::command('pesanan:batalkan-kedaluwarsa', function (PesananMakananService $pesanan) {
    $this->info($pesanan->batalkanKedaluwarsa().' pesanan makanan dibatalkan.');
})->purpose('Batalkan pesanan makanan online yang lewat batas bayar');

// Laundry tamu luar yang cuciannya tidak diantar dalam 24 jam sejak dipesan: dibatalkan, tamu diberi tahu lewat WhatsApp.
// Tamu menginap tidak ikut (cucian dijemput petugas; check-out menahan laundry yang belum ditimbang).
Artisan::command('laundry:batalkan-kedaluwarsa', function (LaundryService $laundry, NotifikasiLayanan $notifikasi) {
    $batal = $laundry->batalkanTidakDiantar();
    foreach ($batal as $o) {
        $notifikasi->laundryTidakDiantar($o);
    }
    $this->info(count($batal).' pesanan laundry dibatalkan.');
})->purpose('Batalkan pesanan laundry tamu luar yang cuciannya tidak diantar dalam 24 jam');

// Cucian tamu luar yang siap sejak 3 hari lalu dan belum diambil: pengingat ambil lewat WhatsApp, sekali
Artisan::command('laundry:ingatkan-ambil', function (LaundryService $laundry, NotifikasiLayanan $notifikasi) {
    $daftar = $laundry->perluDiingatkanAmbil();
    foreach ($daftar as $o) {
        $notifikasi->ingatkanAmbil($o);
    }
    $this->info(count($daftar).' pengingat ambil laundry dikirim.');
})->purpose('Ingatkan tamu luar untuk mengambil cucian yang sudah siap 3 hari');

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

// Prioritas pembersihan (AHP–SAW) dan pembagian tugas Housekeeping otomatis. Tanpa opsi: jadwal harian (semua kamar kotor,
// tidak menimpa pembagian yang sudah disimpan manual hari itu). --antrean: kamar baru kotor yang menunggu jeda 5 menit
Artisan::command('housekeeping:pembagian-otomatis {--antrean : proses kamar kotor yang menunggu jeda 5 menit}', function (PembagianOtomatis $otomatis) {
    if ($this->option('antrean')) {
        // Jadwal 06.00 yang terlewat (schedule:work belum berjalan pada jamnya) disusulkan sekali, sebelum antrean
        $susulan = $otomatis->susulkanHarian();
        if ($susulan['dijalankan']) {
            $this->info("Jadwal 06.00 disusulkan: {$susulan['dibuat']} tugas dibagikan, {$susulan['belum']} kamar belum terbagi.");
        }
        $this->info($otomatis->prosesAntrean() ? 'Kamar kotor baru dihitung dan dibagikan.' : 'Tidak ada antrean yang diproses.');

        return;
    }
    $h = $otomatis->harian();
    $this->info($h['dijalankan'] ? "{$h['dibuat']} tugas dibagikan, {$h['belum']} kamar belum terbagi." : $h['alasan']);
})->purpose('Hitung prioritas pembersihan dan bagi tugas Housekeeping otomatis');

// Penagihan instansi harian (idempoten, menyusul bila sempat tidak berjalan): nota periode menginap panjang, draft tagihan
// bulanan, dan status lewat jatuh tempo
Artisan::command('penagihan:harian', function (PiutangService $piutang) {
    $h = $piutang->harian();
    $this->info("Nota periode {$h['periode']}, draft tagihan bulanan {$h['bulanan']}, ditandai lewat jatuh tempo {$h['overdue']}.");
})->purpose('Buat nota periode instansi, draft tagihan bulanan, dan tandai tagihan lewat jatuh tempo');

// Pengingat penagihan: pengingat ke instansi yang jadwalnya (scheduled_date) tiba menunggu diperiksa Manager, ringkasan ke Manager
Artisan::command('penagihan:pengingat', function (PengingatPenagihan $pengingat) {
    $h = $pengingat->jalankan();
    $this->info("Pengingat internal {$h['internal']}, pengingat instansi menunggu diperiksa {$h['instansi']}, dibatalkan {$h['dibatalkan']}.");
})->purpose('Kirim ringkasan tagihan instansi ke Manager dan siapkan pengingat ke instansi');

// Aula yang lewat batas bayar (AulaService::jadwalBayar): uang muka tidak dibayar, atau belum lunas (uang muka hangus);
// batal otomatis dan penyewa diberi tahu. Sekaligus acara yang sudah berakhir dan lunas/ikut reservasi menjadi Selesai.
Artisan::command('aula:batalkan-belum-lunas', function (AulaService $aula, NotifikasiLayanan $notifikasi) {
    $batal = $aula->batalkanBelumLunas();
    foreach ($batal as $b) {
        $notifikasi->aulaBelumLunas($b);
    }
    $selesai = $aula->selesaikanOtomatis();
    $this->info(count($batal).' pemesanan aula dibatalkan, '.$selesai.' acara ditandai selesai.');
})->purpose('Batalkan aula yang lewat batas bayar dan tandai selesai acara yang sudah berakhir');

// Denyut penjadwal untuk Kesehatan sistem di Dashboard Admin: tanpa denyut lebih dari 30 menit berarti schedule:work tidak berjalan
Schedule::call(fn () => KesehatanSistem::denyutPenjadwal())->everyMinute()->name('denyut-penjadwal');
Schedule::command('penagihan:harian')->dailyAt('00:00')->withoutOverlapping();
Schedule::command('reservasi:tolak-pengajuan-kedaluwarsa')->dailyAt('00:15')->withoutOverlapping();
Schedule::command('aula:tolak-kedaluwarsa')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('aula:ingatkan-pengajuan')->hourly()->withoutOverlapping();
Schedule::command('reservasi:ingatkan-pengajuan')->hourly()->withoutOverlapping();
// 00.10: setelah penagihan:harian (00.00) menandai tagihan yang lewat jatuh tempo
Schedule::command('penagihan:pengingat')->dailyAt('00:10')->withoutOverlapping();
Schedule::command('reservasi:batalkan-kedaluwarsa')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('midtrans:sinkron')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('pesanan:batalkan-kedaluwarsa')->everyMinute()->withoutOverlapping();
Schedule::command('laundry:batalkan-kedaluwarsa')->hourly()->withoutOverlapping();
Schedule::command('laundry:ingatkan-ambil')->dailyAt('09:00')->withoutOverlapping();
// Tiap 15 menit karena batas tamu datang terlambat jatuh pada jam check-out, bukan tengah malam
Schedule::command('aula:batalkan-belum-lunas')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('reservasi:tandai-tidak-datang')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('housekeeping:batalkan-tugas-lama')->dailyAt('00:05')->withoutOverlapping();
Schedule::command('maintenance:pengingat-jadwal')->dailyAt('07:00')->withoutOverlapping();
// Zona waktu WITA (Asia/Makassar); jalan setelah housekeeping:batalkan-tugas-lama 00.05
Schedule::command('housekeeping:pembagian-otomatis')->dailyAt('06:00')->timezone('Asia/Makassar')->withoutOverlapping();
// Kamar kotor yang datang saat jeda 5 menit masih berjalan diproses begitu jedanya lewat
Schedule::command('housekeeping:pembagian-otomatis --antrean')->everyMinute()->withoutOverlapping();
