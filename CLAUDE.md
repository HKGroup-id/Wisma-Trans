# SIM Wisma Trans

Sistem informasi manajemen penginapan (reservasi, check-in/out, kamar, housekeeping, F&B, aula, keuangan, CRM, laporan).
Laravel 13, Livewire 4 (Alpine bawaan), Tailwind v4, Vite, Pint. Bahasa antarmuka dan laporan ke pengguna: **Indonesia**.

## Aturan tetap

- **JANGAN** membuat migration/seeder dan **jangan** mengubah struktur tabel. Kolom baru lewat file SQL di `database/sql/` (dijalankan manual oleh pemilik), bukan migration.
- **Jangan commit/push.** Hanya bila diminta.
- Jangan membuka, menampilkan, atau mengubah `.env`.
- Tidak ada panggilan Midtrans, WhatsApp (Fonnte), atau email sungguhan dari tes maupun uji coba. Jangan menampilkan token/kunci.
- Setiap selesai mengerjakan sesuatu: jalankan `php artisan test`, lalu `npm run build` bila ada kelas Tailwind baru (situs memakai `public/build`). Laporkan berkas yang diubah, dalam bahasa Indonesia.
- Akhiri laporan dengan pengingat backup folder `C:\xampp\mysql\data`.
- Kegagalan lama yang diketahui: `LaundryAulaTest` a06 (tarif aula). Sebutkan bila masih gagal, jangan disembunyikan.

## Database

- Database utama: **`ta_3`**. Jangan ditulis dari tes atau uji coba tampilan.
- Tes memakai **`wisma_trans_test`** (memuat `database/schema/mysql-schema.sql`).
- Pemeriksa responsif memakai salinan `ta_3` di `wisma_trans_test`. Menjalankan perintah artisan ke database lain: `DB_DATABASE=nama_db php artisan ...` (variabel lingkungan menimpa `.env`).
- Data demo Hari Kamis: `docs/demo/demo-kamis-2026-11-12.sql` (impor ke database khusus demo, **bukan** ke `ta_3`). Dibuat dengan `php artisan demo:kamis --tanggal=...`.

## Pemeriksa tampilan responsif

- `php tools/responsive/siapkan.php` setelah tes, lalu `node tools/responsive/periksa.mjs --rute=...`.
- Server PHP memakai port 8123 ke atas; matikan setelah selesai.
- **Jangan** jalankan bersamaan dengan `php artisan test` (sama-sama memakai `wisma_trans_test`).

## Pola kode yang dipakai

- Halaman aksi **bukan modal**: panel tampil menggantikan daftar (pola Pengajuan Instansi), dengan tautan "← Kembali ke daftar" dan status di URL (`#[Url]`) supaya bisa dimuat ulang. Contoh: detail reservasi, Check-in, Pemesanan Aula, detail Pelanggan.
- Komponen Livewire memakai `DengarDenyut` (`areaDenyut()` dan `sedangSibuk()`) dan harus punya satu elemen akar.
- Alur bisnis lewat service (`app/Services/...`), bukan INSERT langsung. Waktu di tes/demo dibekukan dengan `Carbon::setTestNow` atau `WaktuDemo::pada()`.
- Status kamar tidak fillable: ubah lewat `RoomStatusService`; di tes pakai `DB::table('rooms')->update(...)`.
- WhatsApp/email/PDF setelah respons: selalu lewat `KirimNanti::jalankan()`. Di `php artisan serve`/Apache XAMPP (tanpa `fastcgi_finish_request`) dijalankan di proses latar `kirim:latar` (`KirimLatar`), karena `defer()` biasa tetap ditunggu browser dan server Windows hanya punya satu worker. Closure sebaiknya `static fn` yang hanya membawa id, supaya bisa diserialisasi.
- Pembaruan otomatis: denyut staf (`resources/js/denyut.js`, 5 detik, area di `App\Services\Realtime\Denyut::AREA`) dan pemantau tamu (`resources/js/pantau-status.js`, 5 detik). Halaman bayar (`x-bayar-online`) punya pemeriksaan sendiri (2 detik, lalu 5 detik, lalu 15 detik).
- Pembayaran Midtrans diterapkan lokal lewat `PembayaranMidtrans::terapkan(array $status)`; di tes buat subclass yang menimpa `chargeDiMidtrans`, `akhiriDiMidtrans`, `statusDiMidtrans`.
- Tooltip/elemen tersembunyi pakai `hidden group-hover:block` (elemen tak terlihat tapi absolut tetap melebarkan halaman).
- `x-init` Alpine tidak boleh diawali `try`; bungkus `(() => { try { ... } catch {} })()`.
- Di Livewire 4 proyek ini `:disabled="undefined"` tetap disabled; pakai `!!`.
- Tes memakai `DataContohWisma` (`siapkanDataContoh()`); waktu tes umumnya dibekukan ke 6 Okt 2026.

## Alur sistem (ringkas)

Peran: `admin`, `manager`, `front_office` (FO), `fnb`, `housekeeping` (HK), dan `customer` (tamu). Satu staf bisa multi-peran.

**Reservasi** (status `reservations.status`)
- Tamu online perorangan: pesan kamar, `pending_payment`, bayar uang muka lewat Midtrans (batas `dp_due_at`), lalu `confirmed`. Uang muka tidak dibayar sampai batas: dibatalkan otomatis. Tanggal bisa diubah tamu selama belum check-in.
- Instansi: ajukan, `waiting_approval`, Manager menyetujui dengan harga dan nomor kamar lalu `confirmed`, dan tamu mendapat kode bukti. Saat check-in FO memverifikasi kode bukti. Penolakan menjadi `rejected`.
- Datang langsung (walk-in): FO membuat reservasi langsung, tanpa pengajuan.
- Check-in (FO, hari H, kamar harus Siap): `checked_in`, kamar menjadi `occupied_clean`, kode kamar dikirim ke tamu. Early check-in hanya untuk kamar Siap. Tamu terlambat dicatat; lewat batas menjadi `no_show`.
- Selama menginap: perpanjang (bentrok menawarkan pindah kamar lalu perpanjang), pindah kamar (kamar lama menjadi kotor dan masuk antrean pembersihan), pesan makanan/laundry yang ditagihkan ke kamar.
- Check-out (FO): folio dihitung (kamar, layanan, biaya terlambat), sisa dilunasi (tunai/QRIS/dll), lalu `checked_out`, kamar `vacant_dirty`, dan ucapan terima kasih beserta nota PDF dikirim. Batal: `cancelled` dengan pengembalian uang muka menurut aturan batas pembatalan.

**Keuangan**
- Nota: `stay` (menginap), `service` (layanan), `hall` (aula). Termin `immediate` atau `credit`. Pembayaran: manual (FO) atau online Midtrans (uang muka, pesanan makanan, QRIS di meja check-out). Tidak ada pelunasan online oleh tamu: sisa nota menginap dibayar saat check-out di resepsionis (QRIS atau tunai).
- Instansi (kredit), tiga skema: `upfront`, `monthly_fixed_date` (tagihan bulanan), `due_after_checkout`. Piutang dan Pengingat Penagihan dikelola Manager.
- Kelebihan bayar atau pembatalan: refund lewat `PengembalianDana` (otomatis Midtrans bila metodenya mendukung, selain itu antrean transfer manual).
- Koreksi nota (diskon, baris, pembatalan) hanya Manager.

**Kamar dan housekeeping**
- Status kamar: `available`, `occupied_clean`, `occupied_dirty`, `vacant_dirty`, `cleaning`, `maintenance`. Hanya berubah lewat `RoomStatusService`.
- Smart Cleaning: Manager menghitung prioritas pembersihan (AHP–SAW), lalu tugas dibagi dengan Workload Balancing (greedy) sesuai staf hadir (Ketersediaan Staf, batas beban otomatis HK murni 4 poin, multi-role 2 poin). HK menjalankan tugas (Mulai/Selesai) yang mengubah status kamar.
- Maintenance: laporan kerusakan menahan kamar (`maintenance`) sampai selesai; ada jadwal perawatan rutin dengan pengingat.

**F&B, laundry, aula**
- Pesanan makanan (tamu online, kasir, tagihan kamar): dibayar dulu bila pay-now, lalu antrean dapur (Proses, Siap, Diantar); menu habis bisa dimatikan; resto punya jam buka.
- Laundry: ditimbang dulu baru ditagih; belum ditimbang menghalangi check-out.
- Aula: tamu atau FO mengajukan, FO mengisi harga usulan, Manager menyetujui (nota perorangan atau ditagihkan ke instansi), perorangan harus lunas paling lambat H-1 atau dibatalkan otomatis.

**Dashboard dan laporan**
- Dashboard per peran (FO, HK, F&B, Manager, Admin) berisi kartu ringkas dan daftar kerja hari itu, dengan pembaruan berkala (`DengarDenyut`).
- Laporan Manager: pendapatan, hunian, pelanggan, operasional (CSV/PDF). CRM: Daftar Pelanggan, Instansi, Riwayat Tamu, dengan rekomendasi layanan dari riwayat kunjungan.

## Alur lengkap reservasi sampai selesai

Tiga jalur masuk, lalu satu jalur menginap yang sama. Status di `reservations.status`; status per kamar di `reservation_rooms.status` (`booked`, `checked_in`, `checked_out`, `moved`, `cancelled`).

**Jalur A, tamu online perorangan**
1. Tamu mencari kamar (`/kamar`, pilih tanggal dan susunan tamu), memilih tipe dan jenis kasur, mengisi nama, HP, email (`/kamar/{kode}/pesan`).
2. `ReservasiService::buatOnline`: kamar dihitung per tipe (`KetersediaanKamar::sisa`), harga disalin ke baris kamar, nota menginap `stay` dibuat, uang muka dihitung (`dp_min_percent`) dengan batas bayar `dp_due_at` (`dp_due_hours`). Status `pending_payment`. Tamu mendapat tautan bertoken `/reservasi/{kode}?t=...`.
3. Tamu bayar uang muka di halaman reservasi (QRIS, e-wallet, kartu, virtual account, gerai). Midtrans menotifikasi, `PembayaranMidtrans::terapkan` mencatat pembayaran dan memanggil `uangMukaDiterima`: status `confirmed`, WA dan email konfirmasi terkirim.
4. Tidak bayar sampai batas: `reservasi:batalkan-kedaluwarsa` (tiap 5 menit) membatalkan otomatis.

**Jalur B, instansi**
1. Instansi mengajukan lewat `/instansi` (jumlah kamar, tanggal, peserta). Status `waiting_approval`, dan Manager mendapat pemberitahuan.
2. Manager meninjau di Pengajuan Instansi: memilih kamar dan harga (potongan boleh), lalu menyetujui. Status `confirmed`, kode bukti pemesanan (PDF) dikirim ke narahubung. Atau menolak dengan alasan (`rejected`).
3. Skema tagih instansi (`upfront`, `monthly_fixed_date`, `due_after_checkout`) menentukan nota berupa kredit atau bayar di muka.

**Jalur C, datang langsung**: FO membuat reservasi di Reservasi Langsung (perorangan atau instansi); langsung `confirmed` bila tanggalnya hari ini dan kamarnya siap.

**Menginap (semua jalur)**
1. **Perubahan sebelum check-in:** tamu mengubah tanggal sendiri (selama diizinkan); FO mengubah tanggal, tipe kamar, jumlah tamu. Pembatalan: uang muka kembali penuh atau sebagian menurut batas pembatalan (`pengembalian-penuh`), diproses lewat `PengembalianDana`.
2. **Tamu terlambat:** FO mencatat perkiraan tiba. Lewat batas (`reservasi:tandai-tidak-datang`, tiap 15 menit) menjadi `no_show`, uang muka tidak kembali.
3. **Check-in** (hari H, FO): pilih nomor kamar (kamar harus Siap; early check-in hanya untuk kamar Siap). Reservasi instansi memverifikasi kode bukti. Status `checked_in`, kamar `occupied_clean`, KTP bisa ditahan, kode kamar dikirim ke tamu dan kartunya bisa dicetak.
4. **Selama menginap:** tamu melihat tagihan sementara (kamar, pesanan ke kamar). Pesan makanan dari Resto atau laundry dengan kode kamar, ditagihkan ke kamar. Halaman reservasi menampilkan kartu **Sisa tagihan** sebagai informasi (`SisaTagihanTamu`); pelunasan hanya saat check-out di resepsionis. FO bisa **memperpanjang**; bila kamar bentrok ditawarkan pindah kamar lalu perpanjang dalam satu transaksi. FO bisa **memindahkan kamar** (kamar lama kotor, harga malam berjalan tetap).
5. **Check-out** (FO, `/staf/check-out/{kode}`): folio dihitung (`FolioService::rincian`: kamar, layanan, biaya terlambat `late_checkout`). Penghalang: laundry belum ditimbang, sisa tagihan belum dibayar. Sisa dilunasi (tunai, QRIS, debit, kredit, transfer; QRIS Midtrans di meja), biaya terlambat bisa dibebaskan. Nota layanan dan menginap digabung sesuai skema. Instansi kredit: sisa menjadi piutang.
6. **Selesai:** status `checked_out`, kamar `vacant_dirty` dan muncul tugas pembersihan, WA dan email terima kasih dengan nota PDF, data masuk Riwayat Tamu, CRM, dan laporan.
7. **Setelah selesai:** instansi ditagih lewat Piutang, Tagihan Bulanan (periode, terbit, jatuh tempo, pengingat `penagihan:pengingat`), pelunasan dicatat manual oleh Manager. Kelebihan bayar masuk antrean pengembalian dana.

## Daftar fitur

**Situs tamu (tanpa login atau dengan akun)**
- **Beranda, Kamar, Detail Kamar:** katalog tipe kamar (foto, fasilitas, kapasitas, harga) dengan pencarian ketersediaan menurut tanggal dan susunan tamu.
- **Pesan kamar online:** pemesanan dengan uang muka Midtrans; halaman reservasi bertoken menampilkan status, rincian, nota PDF, kode kamar, bagikan (WA/email/tautan), ubah tanggal, batal, rekening pengembalian, kartu sisa tagihan (informasi; dilunasi saat check-out).
- **Cek Pesanan** dan **Pesanan Saya:** tamu tanpa akun mencari pesanan dengan kode dan HP; tamu berakun melihat semua pesanan di profilnya. Halaman Profil.
- **Resto:** menu makanan, pesan untuk diambil, makan di tempat, atau diantar ke kamar (kode kamar), bayar online; jam buka dan menu habis diatur staf.
- **Laundry kiloan:** pesan, ditimbang di wisma, bayar setelah ditimbang atau ditagihkan ke kamar.
- **Sewa Aula:** informasi tarif dan fasilitas, formulir pengajuan sewa.
- **Pengajuan Instansi:** reservasi rombongan dengan persetujuan Manager dan bukti pemesanan.
- **Masuk/Daftar:** email atau Google (one-tap), lupa sandi.

**Dashboard (per peran)**: kartu ringkas dan daftar kerja hari itu untuk FO (tamu hari ini, kedatangan, check-out terlambat), HK (tugas saya, kedatangan), F&B (antrean dapur, terjadwal, menu habis), Manager (ringkasan operasional dan keuangan), Admin (kesehatan sistem, data master). Salam menurut jam WITA.

**Reservasi (FO, Manager)**
- **Daftar Reservasi dan Detail Reservasi:** semua reservasi dengan saring dan cari; detail memuat data, kamar, tagihan, riwayat, dan aksi (ubah, batal, perpanjang, pindah kamar, tamu terlambat, kirim ulang bukti/nota).
- **Check-in:** kartu tiba hari ini, mendatang, terlambat; penempatan kamar, verifikasi bukti instansi, early check-in, kartu kode kamar.
- **Check-out:** daftar menginap dan proses check-out dengan folio.
- **Reservasi Langsung:** reservasi walk-in perorangan atau instansi.
- **Pengajuan Instansi:** Manager meninjau, mengatur kamar dan harga, menyetujui atau menolak.

**Kamar**
- **Papan Status Kamar:** status semua kamar dan ubah status; **Riwayat Status Kamar:** jejak perubahan.
- **Tipe Kamar, Kamar, Fasilitas, Unit Fasilitas (Admin):** data master kamar dan perlengkapannya.

**Housekeeping (Smart Cleaning)**
- **Prioritas Pembersihan:** Manager menghitung urutan kamar yang dibersihkan (AHP–SAW) dari kriteria seperti lama kotor dan jadwal kedatangan; bobot kriteria tetap dan hanya dibaca.
- **Ketersediaan Staf, Pembagian Tugas:** menandai staf hadir, lalu tugas dibagi seimbang (greedy, dengan batas beban otomatis).
- **Tugas Saya:** HK memulai dan menyelesaikan tugas; status kamar ikut berubah.

**Layanan**
- **Kasir F&B, Papan Pesanan, Riwayat Pesanan, Ketersediaan Menu:** pesanan kasir dan online, antrean dapur, menu habis; pembayaran tunai/QRIS/debit/transfer.
- **Laundry:** terima cucian, timbang, proses, serahkan, bayar.
- **Pemesanan Aula dan Kalender Aula:** catat, harga usulan, setujui atau tolak, kalender acara; F&B melihat jadwal terkonfirmasi untuk konsumsi.

**Keuangan**
- **Nota:** semua nota dengan tab status, urutan jatuh tempo, aksi Terima bayar, detail, koreksi (diskon, ubah atau hapus baris, batalkan nota, Manager).
- **Pembayaran:** daftar pembayaran, rekap kas harian, antrean pengembalian dana.
- **Piutang Instansi, Tagihan Bulanan, Pengingat Penagihan (Manager):** umur piutang, penyusunan dan penerbitan tagihan bulanan (PDF), pengingat otomatis ke instansi.

**Maintenance**
- **Lapor kerusakan, Penanganan:** laporan menahan kamar, dikerjakan, selesai, batal, jalur cepat.
- **Jadwal Rutin:** perawatan berkala fasilitas dengan pengingat harian; **Riwayat** perawatan.

**CRM dan laporan**
- **Daftar Pelanggan, Instansi, Riwayat Tamu:** profil, kunjungan, segmen B2B/B2C, rekomendasi layanan dari kebiasaan.
- **Laporan (Manager):** pendapatan, hunian, pelanggan, operasional, unduh CSV atau PDF.

**Admin:** pengguna dan peran, pengaturan sistem (uang muka, jam check-in/out, tarif aula, metode bayar, dll), layanan, aula.

**Otomatis (penjadwal, jalankan `php artisan schedule:work`)**: batalkan reservasi kedaluwarsa, tandai tamu tidak datang, sinkron status Midtrans, batalkan pesanan dan aula belum lunas, nota periode menginap panjang dan tagihan bulanan, pengingat penagihan, tugas housekeeping lama, pengingat perawatan.

## Tips lingkungan (Windows)

- Shell Bash: heredoc Python sering merusak backslash dan tanda kutip. Untuk perubahan multi-baris gunakan alat Edit/Write atau tulis skrip ke berkas.
- `php artisan test` yang gagal mencetak seluruh HTML halaman; untuk pesan ringkas jalankan `vendor/bin/phpunit --filter NamaTes`.
