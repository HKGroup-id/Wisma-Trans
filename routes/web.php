<?php

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LupaSandiController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Staf\Admin\AulaController;
use App\Http\Controllers\Staf\Admin\FasilitasController;
use App\Http\Controllers\Staf\Admin\KamarController;
use App\Http\Controllers\Staf\Admin\KriteriaController;
use App\Http\Controllers\Staf\Admin\LayananController;
use App\Http\Controllers\Staf\Admin\PengaturanController;
use App\Http\Controllers\Staf\Admin\PenggunaController;
use App\Http\Controllers\Staf\Admin\PeranController;
use App\Http\Controllers\Staf\Admin\TipeKamarController;
use App\Http\Controllers\Staf\Admin\UnitFasilitasController;
use App\Http\Controllers\Staf\DashboardController;
use App\Http\Controllers\Staf\DenyutController;
use App\Http\Controllers\Staf\Housekeeping\BobotKriteriaController;
use App\Http\Controllers\Staf\Keuangan\DokumenTagihanController;
use App\Http\Controllers\Staf\Keuangan\RekapKasController;
use App\Http\Controllers\Staf\LaporanController;
use App\Http\Controllers\Staf\Layanan\CetakPesananController;
use App\Http\Controllers\Staf\Maintenance\JadwalController;
use App\Http\Controllers\Staf\Maintenance\LaporController;
use App\Http\Controllers\Staf\Maintenance\PenangananController;
use App\Http\Controllers\Staf\Maintenance\RiwayatController;
use App\Http\Controllers\Staf\SegeraController;
use App\Http\Controllers\Staf\SuratInstansiController;
use App\Http\Controllers\Tamu\BuktiInstansiController;
use App\Http\Controllers\Tamu\CekPesananController;
use App\Http\Controllers\Tamu\CekPesananLihatController;
use App\Http\Controllers\Tamu\HomeController;
use App\Http\Controllers\Tamu\InfoLayananController;
use App\Http\Controllers\Tamu\LaundryController;
use App\Http\Controllers\Tamu\NotaController;
use App\Http\Controllers\Tamu\PengajuanInstansiController;
use App\Http\Controllers\Tamu\PesananAulaController;
use App\Http\Controllers\Tamu\PesananMakananController;
use App\Http\Controllers\Tamu\PesananSayaController;
use App\Http\Controllers\Tamu\ReservasiTamuController;
use App\Http\Controllers\Tamu\RestoController;
use App\Livewire\Staf\Aula\KalenderAula;
use App\Livewire\Staf\Aula\PemesananAula;
use App\Livewire\Staf\Aula\PemesananLangsung;
use App\Livewire\Staf\Housekeeping\KetersediaanStaf;
use App\Livewire\Staf\Housekeeping\PembagianTugas;
use App\Livewire\Staf\Housekeeping\PrioritasPembersihan;
use App\Livewire\Staf\Housekeeping\TugasSaya;
use App\Livewire\Staf\Kamar\RiwayatStatus;
use App\Livewire\Staf\Kamar\RoomStatusBoard;
use App\Livewire\Staf\Keuangan\Nota;
use App\Livewire\Staf\Keuangan\Pembayaran;
use App\Livewire\Staf\Keuangan\PengingatPenagihan as PengingatPenagihanPage;
use App\Livewire\Staf\Keuangan\PiutangInstansi;
use App\Livewire\Staf\Keuangan\TagihanBulanan;
use App\Livewire\Staf\Layanan\Kasir;
use App\Livewire\Staf\Layanan\KetersediaanMenu;
use App\Livewire\Staf\Layanan\PapanPesanan;
use App\Livewire\Staf\Layanan\PesananLaundry;
use App\Livewire\Staf\Layanan\RiwayatPesanan;
use App\Livewire\Staf\Pelanggan\DaftarPelanggan;
use App\Livewire\Staf\Pelanggan\Instansi as InstansiPelanggan;
use App\Livewire\Staf\Reservasi\CheckIn;
use App\Livewire\Staf\Reservasi\CheckOut;
use App\Livewire\Staf\Reservasi\DaftarReservasi;
use App\Livewire\Staf\Reservasi\DetailReservasi;
use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Livewire\Staf\Reservasi\ProsesCheckOut;
use App\Livewire\Staf\Reservasi\ReservasiLangsung;
use App\Livewire\Tamu\DaftarKamar;
use App\Livewire\Tamu\DetailKamar;
use App\Livewire\Tamu\PesanKamar;
use App\Livewire\Tamu\PesanLaundry;
use App\Livewire\Tamu\Profil;
use App\Livewire\Tamu\SewaAula;
use App\Mail\RingkasanReservasi;
use App\Models\Reservation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;

Route::get('/', HomeController::class)->name('home');

// Masuk dan daftar tampil sebagai modal di atas beranda
Route::middleware('guest')->group(function () {
    Route::get('/login', HomeController::class)->name('login')->defaults('authModal', 'masuk');
    Route::get('/register', HomeController::class)->name('register')->defaults('authModal', 'daftar');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
    Route::post('/register', [RegisterController::class, 'store'])->name('register.store');

    // Masuk dengan Google; akun baru melengkapi nomor telepon sebelum dibuat
    Route::get('/auth/google', [GoogleController::class, 'redirect'])->name('auth.google');
    Route::get('/auth/google/callback', [GoogleController::class, 'callback'])->name('auth.google.callback');
    // Google One Tap (pop-up "Lanjutkan sebagai ..." di pojok halaman tamu)
    Route::post('/auth/google/one-tap', [GoogleController::class, 'oneTap'])->middleware('throttle:10,1')->name('auth.google.one-tap');
    Route::get('/register/google', [GoogleController::class, 'create'])->name('auth.google.lengkapi');
    Route::post('/register/google', [GoogleController::class, 'store'])->name('auth.google.store');
    Route::post('/register/google/batal', [GoogleController::class, 'cancel'])->name('auth.google.batal');

    // Lupa kata sandi: tautan dikirim ke email, halaman atur ulang tampil sebagai modal di atas beranda
    Route::post('/lupa-sandi', [LupaSandiController::class, 'kirim'])->name('password.email');
    Route::get('/atur-ulang-sandi/{token}', [LupaSandiController::class, 'create'])->name('password.reset');
    Route::post('/atur-ulang-sandi', [LupaSandiController::class, 'update'])->name('password.update');
});
// Alamat lama (tautan yang sudah terlanjur dibagikan) diarahkan ke alamat baru
Route::permanentRedirect('/masuk', '/login');
Route::permanentRedirect('/daftar', '/register');

Route::post('/keluar', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

Route::livewire('/kamar', DaftarKamar::class)->name('kamar');
Route::livewire('/kamar/{kode}', DetailKamar::class)->name('kamar.tipe');
// Data pemesan, lalu uang muka dibayar di halaman reservasi (tautan berisi token akses)
Route::livewire('/kamar/{kode}/pesan', PesanKamar::class)->middleware('tanpa-simpan')->name('kamar.pesan');
Route::get('/reservasi/{kode}', [ReservasiTamuController::class, 'show'])->middleware('tanpa-simpan')->name('reservasi.status');
Route::post('/reservasi/{kode}/bayar', [ReservasiTamuController::class, 'bayar'])->middleware('throttle:10,1,bayar-reservasi')->name('reservasi.bayar');
// Tidak ada pelunasan online oleh tamu: sisa nota menginap dibayar saat check-out di resepsionis (ProsesCheckOut)
// Tautan bagikan: URL bertanda tangan tanpa token akses, halaman baca saja
Route::get('/reservasi/{kode}/lihat', [ReservasiTamuController::class, 'bagikan'])->middleware(['signed', 'throttle:30,1,lihat-reservasi', 'tanpa-simpan'])->name('reservasi.lihat');
// Kartu reservasi (PNG berisi QR, kode, token, dan rincian) untuk disimpan tamu di galeri HP; akses sama dengan halaman reservasi
Route::get('/reservasi/{kode}/kartu-qr', [ReservasiTamuController::class, 'kartuQr'])->middleware(['throttle:30,1,kartu-qr', 'tanpa-simpan'])->name('reservasi.kartu-qr');
Route::get('/reservasi/{kode}/cek', [ReservasiTamuController::class, 'cek'])->middleware('throttle:30,1,cek-reservasi')->name('reservasi.cek');
// Versi ringan untuk pemantau status halaman tamu (resources/js/pantau-status.js, tiap 10 detik)
Route::get('/reservasi/{kode}/versi', [ReservasiTamuController::class, 'versi'])->middleware('throttle:30,1,versi-reservasi')->name('reservasi.versi');
Route::post('/reservasi/{kode}/email', [ReservasiTamuController::class, 'kirimEmail'])->middleware('throttle:10,1,email-reservasi')->name('reservasi.email');
Route::post('/reservasi/{kode}/batal', [ReservasiTamuController::class, 'batal'])->middleware('throttle:5,1,batal-reservasi')->name('reservasi.batal');
Route::post('/reservasi/{kode}/konfirmasi-hp', [ReservasiTamuController::class, 'konfirmasiHp'])->middleware('throttle:10,1,konfirmasi-hp-reservasi')->name('reservasi.konfirmasi-hp');
// Pratinjau email ringkasan reservasi di browser (hanya lingkungan local): ?jenis=uang_muka|disetujui|bagikan|pengajuan_ditolak
if (app()->environment('local')) {
    Route::get('/dev/email/ringkasan/{kode}', function (string $kode) {
        $r = Reservation::where('reservation_code', strtoupper($kode))->firstOrFail();
        $jenis = request('jenis', match ($r->status) {
            'pending_payment' => 'menunggu_bayar',
            'waiting_approval' => 'pengajuan_diterima',
            'rejected' => 'pengajuan_ditolak',
            default => $r->request !== null ? 'disetujui' : 'uang_muka',
        });

        $surat = match ($jenis) {
            'bagikan' => RingkasanReservasi::bagikan($r, URL::signedRoute('reservasi.lihat', ['kode' => $r->reservation_code])),
            'menunggu_bayar' => RingkasanReservasi::menungguBayar($r),
            'pengajuan_diterima' => RingkasanReservasi::pengajuanDiterima($r),
            'disetujui' => RingkasanReservasi::disetujui($r),
            'pengajuan_ditolak' => RingkasanReservasi::ditolak($r, (string) ($r->logs()->where('status', 'rejected')->latest('id')->value('note') ?? 'Kamar penuh pada tanggal tersebut')),
            default => RingkasanReservasi::uangMuka($r),
        };

        return $surat->render();
    })->name('dev.email.ringkasan');
}
// Rekening tujuan pengembalian uang muka (metode yang tidak bisa di-refund lewat Midtrans)
Route::post('/reservasi/{kode}/rekening', [ReservasiTamuController::class, 'rekening'])->middleware('throttle:10,1,rekening-reservasi')->name('reservasi.rekening');
Route::post('/reservasi/{kode}/ubah-tanggal', [ReservasiTamuController::class, 'ubahTanggal'])->middleware('throttle:5,1,ubah-reservasi')->name('reservasi.ubah');
Route::get('/resto', RestoController::class)->name('menu');

// Pesan makanan online (ambil / makan di tempat), dibayar lewat Midtrans. Tidak wajib masuk akun.
Route::post('/resto/pesan', [PesananMakananController::class, 'store'])->middleware('throttle:10,1,pesan-makanan')->name('resto.pesan');
// Tamu menginap: isian token reservasi (batas 10 percobaan per menit per IP di AksesReservasi)
Route::post('/resto/token', [RestoController::class, 'cocokkanToken'])->name('resto.token');
// Konfirmasi nomor WhatsApp pemesan setelah token cocok (batas 5 salah per reservasi per 15 menit di AksesReservasi)
Route::post('/resto/verifikasi-hp', [RestoController::class, 'verifikasiHp'])->middleware('throttle:30,1')->name('resto.verifikasi-hp');
Route::post('/resto/token/lupakan', [RestoController::class, 'lupakanToken'])->name('resto.token.lupakan');
Route::get('/pesanan-makanan/{kode}', [PesananMakananController::class, 'show'])->middleware('tanpa-simpan')->name('pesanan.status');
Route::post('/pesanan-makanan/{kode}/bayar', [PesananMakananController::class, 'bayar'])->middleware('throttle:10,1,bayar-makanan')->name('pesanan.bayar');
Route::get('/pesanan-makanan/{kode}/cek', [PesananMakananController::class, 'cek'])->middleware('throttle:30,1,cek-bayar')->name('pesanan.cek');
Route::get('/pesanan-makanan/{kode}/versi', [PesananMakananController::class, 'versi'])->middleware('throttle:30,1,versi-pesanan')->name('pesanan.versi');
Route::post('/pesanan-makanan/{kode}/batal', [PesananMakananController::class, 'batal'])->middleware('throttle:5,1,batal-pesanan')->name('pesanan.batal');
Route::post('/midtrans/notification', [PesananMakananController::class, 'notifikasi'])->name('midtrans.notifikasi');
// Laundry kiloan (tamu menginap dan tamu luar); pembayaran setelah ditimbang memakai route pesanan.bayar/cek.
// Halaman /laundry dan /aula hanya informasi; formulirnya dibuka lewat tombol di halaman sendiri.
Route::get('/laundry', [InfoLayananController::class, 'laundry'])->name('laundry');
Route::livewire('/laundry/pesan', PesanLaundry::class)->name('laundry.pesan');
Route::get('/laundry/{kode}', [LaundryController::class, 'show'])->middleware('tanpa-simpan')->name('laundry.status');
Route::get('/aula', [InfoLayananController::class, 'aula'])->name('aula');
Route::livewire('/aula/ajukan', SewaAula::class)->name('aula.ajukan');
// Pemesanan aula untuk penyewa (tautan bertanda tangan di setiap WA aula): status dan bayar online (wajib masuk akun)
Route::get('/aula/pesanan/{kode}', [PesananAulaController::class, 'show'])->middleware(['signed', 'throttle:30,1,lihat-aula', 'tanpa-simpan'])->name('aula.pesanan');
Route::post('/aula/pesanan/{kode}/bayar', [PesananAulaController::class, 'bayar'])->middleware(['signed', 'throttle:10,1,bayar-aula'])->name('aula.pesanan.bayar');
Route::get('/aula/pesanan/{kode}/cek', [PesananAulaController::class, 'cek'])->middleware(['signed', 'throttle:30,1,cek-bayar'])->name('aula.pesanan.cek');
Route::view('/kontak', 'tamu.kontak')->name('kontak');
// Ketentuan reservasi (perorangan dan instansi), teks dari App\Support\KetentuanReservasi
Route::view('/ketentuan', 'tamu.ketentuan')->name('ketentuan');
// Nota PDF lewat tautan bertanda tangan, dikirim ke WhatsApp setelah pembayaran berhasil
Route::get('/nota/{nota}', [NotaController::class, 'unduh'])->middleware(['signed', 'throttle:30,1,unduh-nota'])->name('nota.unduh');
// Tagihan bulanan untuk narahubung instansi (tanpa akun), tautan bertanda tangan dari WhatsApp
Route::get('/tagihan-bulanan/{tagihan}', [DokumenTagihanController::class, 'unduhPublik'])->middleware(['signed', 'throttle:30,1,unduh-tagihan'])->name('tagihan-bulanan.unduh');
// Bukti pemesanan instansi (QR dan kode bukti) untuk diteruskan PIC kepada staf yang ditugaskan menginap
Route::get('/bukti-instansi/{kode}', [BuktiInstansiController::class, 'unduh'])->middleware(['signed', 'throttle:30,1,unduh-bukti'])->name('bukti-instansi.unduh');
Route::get('/cek-pesanan', [CekPesananController::class, 'index'])->name('cek');
Route::post('/cek-pesanan', [CekPesananController::class, 'cari'])->middleware('throttle:10,1,cek-pesanan')->name('cek.cari');
// Hasil Cek Pesanan: lihat saja dengan izin di session (tanpa token); batal dan ubah tanggal tetap lewat tautan bertoken
Route::get('/cek-pesanan/{jenis}/{kode}', [CekPesananLihatController::class, 'show'])->where('jenis', 'reservasi|makanan|laundry')->middleware('tanpa-simpan')->name('cek.lihat');
Route::post('/cek-pesanan/{jenis}/{kode}/kirim-ulang', [CekPesananLihatController::class, 'kirimUlang'])->where('jenis', 'reservasi|makanan|laundry')
    ->middleware('throttle:5,1,kirim-ulang-tautan')->name('cek.lihat.kirim');
Route::get('/instansi', [PengajuanInstansiController::class, 'create'])->name('instansi');
Route::post('/instansi', [PengajuanInstansiController::class, 'store'])->middleware('throttle:20,1,pengajuan-instansi')->name('instansi.store');
// Tamu belum masuk: isian disimpan di session, lalu ke halaman masuk/daftar/Google dengan alamat kembali ke /instansi
Route::post('/instansi/draf', [PengajuanInstansiController::class, 'draf'])->middleware('throttle:20,1,draf-instansi')->name('instansi.draf');

Route::middleware('auth')->group(function () {
    Route::get('/pesanan-saya', PesananSayaController::class)->name('pesanan');
    Route::get('/pesanan-saya/versi', [PesananSayaController::class, 'versi'])->middleware('throttle:30,1,versi-akun')->name('pesanan.versi-akun');
    Route::livewire('/profil', Profil::class)->name('profil');
});

// Panel staf. Menu yang tampil di sidebar diatur App\Support\MenuStaf
Route::prefix('staf')->name('staf.')->middleware('staf')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    // Denyut realtime ringan (resources/js/denyut.js tiap 8 detik); area dan lencana sesuai peran
    Route::get('denyut', DenyutController::class)->middleware('throttle:60,1,denyut')->name('denyut');

    // Modul Master Kamar; hak akses lewat Gate di AppServiceProvider
    Route::middleware('can:manage-rooms')->group(function () {
        Route::get('tipe-kamar', [TipeKamarController::class, 'index'])->name('tipe-kamar.index');
        // Formulir lebih dari tiga isian memakai halaman sendiri (bukan panel)
        Route::get('tipe-kamar/tambah', [TipeKamarController::class, 'create'])->name('tipe-kamar.create');
        Route::get('tipe-kamar/{tipeKamar}/ubah', [TipeKamarController::class, 'edit'])->name('tipe-kamar.edit');
        Route::post('tipe-kamar', [TipeKamarController::class, 'store'])->name('tipe-kamar.store');
        Route::put('tipe-kamar/{tipeKamar}', [TipeKamarController::class, 'update'])->name('tipe-kamar.update');
        Route::delete('tipe-kamar/{tipeKamar}', [TipeKamarController::class, 'destroy'])->name('tipe-kamar.destroy');

        // Tidak ada route hapus kamar, supaya riwayat reservasi tetap utuh
        Route::get('kamar', [KamarController::class, 'index'])->name('kamar.index');
        Route::get('kamar/tambah', [KamarController::class, 'create'])->name('kamar.create');
        Route::get('kamar/{kamar}/ubah', [KamarController::class, 'edit'])->name('kamar.edit');
        Route::post('kamar', [KamarController::class, 'store'])->name('kamar.store');
        Route::put('kamar/{kamar}', [KamarController::class, 'update'])->name('kamar.update');
        Route::patch('kamar/{kamar}/aktif', [KamarController::class, 'toggle'])->name('kamar.toggle');
    });
    Route::livewire('papan-status-kamar', RoomStatusBoard::class)->middleware('can:view-rooms')->name('papan-status');
    // Riwayat perubahan status kamar dan lini masa per kamar (Manager, FO)
    Route::livewire('riwayat-status-kamar', RiwayatStatus::class)->middleware('can:view-reservations')->name('kamar.riwayat-status');

    // Modul Reservasi; tombol aksi di tiap halaman diperiksa lagi dengan Gate
    Route::middleware('can:view-reservations')->group(function () {
        Route::livewire('reservasi', DaftarReservasi::class)->name('reservasi');
        // Detail satu reservasi di halaman sendiri (menggantikan jendela detail di daftar)
        Route::livewire('reservasi/{kode}', DetailReservasi::class)->name('reservasi.detail');
        Route::livewire('pengajuan-instansi', PengajuanInstansi::class)->name('pengajuan-instansi');
        // Surat permohonan/surat tugas dari disk privat
        Route::get('pengajuan-instansi/{pengajuan}/surat', SuratInstansiController::class)->name('instansi.surat');
        Route::livewire('check-in', CheckIn::class)->name('check-in');
        Route::livewire('check-out', CheckOut::class)->name('check-out');
        // Proses check-out satu reservasi di halaman sendiri (menggantikan modal di daftar)
        Route::livewire('check-out/{kode}', ProsesCheckOut::class)->name('check-out.proses');
    });
    Route::livewire('reservasi-langsung', ReservasiLangsung::class)->middleware('can:manage-reservations')->name('reservasi-langsung');

    // Layanan: laundry (Housekeeping, FO) dan aula (FO, F&B; Manager menyetujui)
    Route::livewire('laundry', PesananLaundry::class)->middleware('can:view-laundry')->name('laundry');
    // Layanan F&B: kasir (F&B, FO), papan pesanan, riwayat, dan ketersediaan menu (F&B; Manager memantau)
    Route::prefix('layanan')->name('fnb.')->group(function () {
        Route::livewire('kasir', Kasir::class)->middleware('can:take-fnb-order')->name('kasir');
        Route::middleware('can:view-fnb')->group(function () {
            Route::livewire('papan-pesanan', PapanPesanan::class)->name('papan');
            Route::livewire('riwayat-pesanan', RiwayatPesanan::class)->name('riwayat');
            Route::livewire('ketersediaan-menu', KetersediaanMenu::class)->name('ketersediaan');
            // Cetak struk 58 mm atau tiket dapur satu pesanan makanan (Kasir, detail pesanan di Papan dan Riwayat)
            Route::get('pesanan/{pesanan}/cetak/{jenis}', CetakPesananController::class)->whereNumber('pesanan')->whereIn('jenis', ['struk', 'dapur'])->name('cetak');
        });
    });
    // Keuangan: nota dan pembayaran (Manager, FO, F&B; F&B sebatas nota makanan)
    Route::prefix('keuangan')->name('keuangan.')->middleware('can:view-finance')->group(function () {
        Route::livewire('nota', Nota::class)->name('nota');
        Route::livewire('pembayaran', Pembayaran::class)->name('pembayaran');
        Route::get('pembayaran/cetak-rekap', RekapKasController::class)->name('pembayaran.cetak');
    });
    // Laporan Manager; ?format=csv atau pdf dengan penyaring yang sama
    Route::prefix('laporan')->name('laporan.')->middleware('can:view-reports')->group(function () {
        foreach (['pendapatan', 'hunian', 'pelanggan', 'operasional'] as $laporan) {
            Route::get($laporan, [LaporanController::class, $laporan])->name($laporan);
        }
    });
    // CRM: Daftar Pelanggan (Manager, FO) dan Instansi (Manager); kunjungan selesai ada di Laporan Pelanggan
    Route::livewire('pelanggan', DaftarPelanggan::class)->middleware('can:view-customers')->name('pelanggan');
    Route::prefix('pelanggan')->name('pelanggan.')->middleware('can:manage-institutions')->group(function () {
        Route::livewire('instansi', InstansiPelanggan::class)->name('instansi');
    });
    // Penagihan instansi (Manager): piutang, tagihan bulanan, pengingat, dan dokumennya
    Route::prefix('keuangan')->name('keuangan.')->middleware('can:manage-receivables')->group(function () {
        Route::livewire('piutang-instansi', PiutangInstansi::class)->name('piutang');
        Route::livewire('tagihan-bulanan', TagihanBulanan::class)->name('tagihan-bulanan');
        Route::livewire('pengingat-penagihan', PengingatPenagihanPage::class)->name('pengingat');
        Route::get('tagihan-bulanan/{tagihan}/pdf', [DokumenTagihanController::class, 'tagihanBulanan'])->name('tagihan-bulanan.pdf');
        // Nota PDF yang sama dengan lampiran email pengingat (pratinjau di Pengingat Penagihan)
        Route::get('nota/{nota}/pdf', [DokumenTagihanController::class, 'nota'])->whereNumber('nota')->name('nota.pdf');
        Route::get('surat-tagihan/{jenis}/{id}', [DokumenTagihanController::class, 'surat'])->whereIn('jenis', ['nota', 'bulanan'])->name('surat-tagihan');
    });
    Route::middleware('can:view-halls')->group(function () {
        Route::livewire('pemesanan-aula', PemesananAula::class)->name('aula-pemesanan');
        Route::livewire('pemesanan-aula/langsung', PemesananLangsung::class)->middleware('can:approve-halls')->name('aula-langsung');
        Route::livewire('kalender-aula', KalenderAula::class)->name('aula-kalender');
    });

    // Smart Cleaning (M6): prioritas AHP-SAW, ketersediaan staf, dan pembagian tugas Greedy oleh Manager; Tugas Saya untuk Housekeeping
    Route::prefix('housekeeping')->name('housekeeping.')->group(function () {
        // Housekeeping ikut melihat prioritas (baca saja); hitung ulang dan bobot kriteria hanya Manager
        Route::livewire('prioritas', PrioritasPembersihan::class)->middleware('can:view-cleaning-priority')->name('prioritas');
        Route::get('bobot-kriteria', BobotKriteriaController::class)->middleware('can:manage-cleaning-priority')->name('bobot');
        Route::middleware('can:manage-housekeeping')->group(function () {
            Route::livewire('ketersediaan', KetersediaanStaf::class)->name('ketersediaan');
            Route::livewire('pembagian', PembagianTugas::class)->name('pembagian');
        });
        Route::livewire('tugas-saya', TugasSaya::class)->middleware('can:do-housekeeping-task')->name('tugas-saya');
    });

    // Maintenance: semua staf operasional melapor; penanganan, jadwal rutin, dan riwayat hanya Manager
    Route::prefix('maintenance')->name('maintenance.')->group(function () {
        Route::middleware('can:report-damage')->group(function () {
            Route::get('lapor', [LaporController::class, 'create'])->name('lapor');
            Route::post('lapor', [LaporController::class, 'store'])->name('lapor.store');
            Route::get('laporan-saya', [LaporController::class, 'saya'])->name('saya');
        });
        Route::middleware('can:manage-maintenance')->group(function () {
            Route::get('/', [PenangananController::class, 'index'])->name('index');
            Route::post('{laporan}/kerjakan', [PenangananController::class, 'kerjakan'])->whereNumber('laporan')->name('kerjakan');
            Route::post('{laporan}/selesai', [PenangananController::class, 'selesaikan'])->whereNumber('laporan')->name('selesaikan');
            Route::post('{laporan}/batal', [PenangananController::class, 'batalkan'])->whereNumber('laporan')->name('batalkan');
            Route::post('{laporan}/jalur-cepat', [PenangananController::class, 'jalurCepat'])->whereNumber('laporan')->name('jalur-cepat');
            Route::post('{laporan}/lengkapi', [PenangananController::class, 'lengkapi'])->whereNumber('laporan')->name('lengkapi');

            Route::get('jadwal', [JadwalController::class, 'index'])->name('jadwal');
            Route::post('jadwal', [JadwalController::class, 'store'])->name('jadwal.store');
            Route::put('jadwal/{jadwal}', [JadwalController::class, 'update'])->name('jadwal.update');
            Route::patch('jadwal/{jadwal}/aktif', [JadwalController::class, 'toggle'])->name('jadwal.toggle');
            Route::post('jadwal/{jadwal}/pelaksanaan', [JadwalController::class, 'laksanakan'])->name('jadwal.laksanakan');

            Route::get('riwayat', [RiwayatController::class, 'index'])->name('riwayat');
        });
    });

    // Admin: data master lain, pengguna dan akses, pengaturan (BAB 3)
    Route::middleware('staf:admin')->group(function () {
        // [controller, parameter, bisa dinonaktifkan, formulir di halaman sendiri (lebih dari tiga isian)]
        $master = [
            'pengguna' => [PenggunaController::class, 'pengguna', true, true],
            'fasilitas' => [FasilitasController::class, 'fasilitas', false, false],
            'unit-fasilitas' => [UnitFasilitasController::class, 'unit', true, true],
            'layanan' => [LayananController::class, 'layanan', true, true],
            'aula' => [AulaController::class, 'aula', true, true],
        ];
        foreach ($master as $uri => [$controller, $param, $bisaNonaktif, $halaman]) {
            Route::get($uri, [$controller, 'index'])->name("$uri.index");
            if ($halaman) {
                Route::get("$uri/tambah", [$controller, 'create'])->name("$uri.create");
                Route::get("$uri/{{$param}}/ubah", [$controller, 'edit'])->name("$uri.edit");
            }
            Route::post($uri, [$controller, 'store'])->name("$uri.store");
            Route::put("$uri/{{$param}}", [$controller, 'update'])->name("$uri.update");
            if ($bisaNonaktif) {
                Route::patch("$uri/{{$param}}/aktif", [$controller, 'toggle'])->name("$uri.toggle");
            }
        }
        // Sakelar tab Menu Rekomendasi (rekomendasi chef di halaman Resto)
        Route::patch('layanan/{layanan}/rekomendasi', [LayananController::class, 'rekomendasi'])->name('layanan.rekomendasi');

        // Kriteria pembersihan dan bobot AHP sudah tetap: hanya dibaca
        Route::get('kriteria', [KriteriaController::class, 'index'])->name('kriteria.index');

        Route::get('peran', [PeranController::class, 'index'])->name('peran.index');
        Route::put('peran/{peran}', [PeranController::class, 'update'])->name('peran.update');

        Route::get('pengaturan', [PengaturanController::class, 'edit'])->name('pengaturan');
        Route::put('pengaturan', [PengaturanController::class, 'update'])->name('pengaturan.update');
    });

    // Menu peran lain yang belum dibangun
    Route::get('{slug}', SegeraController::class)->name('segera');
});

// Alamat yang tidak dikenal tetap melewati middleware web, supaya halaman 404 memakai sesi (navbar tahu siapa yang masuk)
Route::fallback(fn () => abort(404));
