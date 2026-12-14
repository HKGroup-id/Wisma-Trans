-- =====================================================================================================
-- Hapus kolom harga usulan aula (MariaDB 10.4), untuk database yang sudah berisi (ta_3)
-- Dijalankan manual di phpMyAdmin.
--
-- Latar: keputusan sewa aula sekarang hanya Manager. Langkah "harga usulan FO" dihapus, harga akhir
-- ditetapkan Manager saat menyetujui (hall_bookings.rental_price). Kolom proposed_price tidak dipakai lagi.
--
-- Urutan pakai: backup C:\xampp\mysql\data → jalankan SELECT pemeriksa (hapus tanda komentar) bila ingin
-- melihat pengajuan yang masih punya harga usulan → jalankan ALTER.
-- Pengajuan yang masih menunggu (pending) tetap menunggu; Manager mengisi harga akhir saat menyetujui.
-- =====================================================================================================

-- SELECT `booking_code`, `status`, `proposed_price`, `rental_price` FROM `hall_bookings` WHERE `proposed_price` IS NOT NULL;

ALTER TABLE `hall_bookings` DROP COLUMN `proposed_price`;
