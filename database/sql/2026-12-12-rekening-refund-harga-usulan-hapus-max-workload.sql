-- =====================================================================================================
-- SIM Wisma Trans: rekening refund, harga usulan aula, hapus max_workload (12 Des 2026)
-- =====================================================================================================
-- Untuk database yang SUDAH BERISI (misalnya ta_3). MariaDB 10.4. Dijalankan manual, satu kali, di
-- phpMyAdmin (pilih database dulu, lalu tab SQL atau Import).
-- Urutan: backup folder C:\xampp\mysql\data -> jalankan file ini -> baru jalankan kode aplikasi yang baru.
-- Database baru dari struktur.sql / struktur-dan-data-tetap.sql sudah memakai struktur ini.
-- =====================================================================================================

SET NAMES utf8mb4;

-- -----------------------------------------------------------------------------------------------------
-- 1. payments: rekening tujuan pengembalian dana pindah dari kolom note ke 3 kolom sendiri
-- -----------------------------------------------------------------------------------------------------
ALTER TABLE `payments`
  ADD COLUMN `refund_bank_name` VARCHAR(50) NULL DEFAULT NULL COMMENT 'bank tujuan pengembalian dana (refund)' AFTER `received_by`,
  ADD COLUMN `refund_account_number` VARCHAR(20) NULL DEFAULT NULL COMMENT 'nomor rekening tujuan pengembalian dana' AFTER `refund_bank_name`,
  ADD COLUMN `refund_account_name` VARCHAR(100) NULL DEFAULT NULL COMMENT 'nama pemilik rekening tujuan pengembalian dana' AFTER `refund_account_number`;

-- Pemeriksa (opsional, jalankan dulu tanpa tanda komentar untuk melihat hasil pemindahan sebelum UPDATE):
-- SELECT id, payment_code, note,
--   REGEXP_REPLACE(note, '^Rekening tujuan: (.+?) ([0-9]{6,20}) a\\.n\\. (.+?)( · .*)?$', '\\1') AS bank,
--   REGEXP_REPLACE(note, '^Rekening tujuan: (.+?) ([0-9]{6,20}) a\\.n\\. (.+?)( · .*)?$', '\\2') AS nomor,
--   REGEXP_REPLACE(note, '^Rekening tujuan: (.+?) ([0-9]{6,20}) a\\.n\\. (.+?)( · .*)?$', '\\3') AS nama,
--   NULLIF(TRIM(REGEXP_REPLACE(note, '^Rekening tujuan: .+? [0-9]{6,20} a\\.n\\. .+?( · |$)', '')), '') AS note_baru
-- FROM payments
-- WHERE transaction_type = 'refund' AND note REGEXP '^Rekening tujuan: .+? [0-9]{6,20} a\\.n\\. ';

-- Pindahkan data lama. Kolom note diubah PALING AKHIR (MariaDB memakai nilai baru untuk kolom sesudahnya).
UPDATE `payments`
SET
  `refund_bank_name`      = REGEXP_REPLACE(`note`, '^Rekening tujuan: (.+?) ([0-9]{6,20}) a\\.n\\. (.+?)( · .*)?$', '\\1'),
  `refund_account_number` = REGEXP_REPLACE(`note`, '^Rekening tujuan: (.+?) ([0-9]{6,20}) a\\.n\\. (.+?)( · .*)?$', '\\2'),
  `refund_account_name`   = REGEXP_REPLACE(`note`, '^Rekening tujuan: (.+?) ([0-9]{6,20}) a\\.n\\. (.+?)( · .*)?$', '\\3'),
  `note`                  = NULLIF(TRIM(REGEXP_REPLACE(`note`, '^Rekening tujuan: .+? [0-9]{6,20} a\\.n\\. .+?( · |$)', '')), '')
WHERE `transaction_type` = 'refund'
  AND `note` REGEXP '^Rekening tujuan: .+? [0-9]{6,20} a\\.n\\. ';

-- -----------------------------------------------------------------------------------------------------
-- 2. hall_bookings: harga usulan FO terpisah dari harga akhir Manager
-- -----------------------------------------------------------------------------------------------------
ALTER TABLE `hall_bookings`
  ADD COLUMN `proposed_price` DECIMAL(12,2) NULL DEFAULT NULL COMMENT 'harga usulan FO hasil perundingan; rental_price = harga akhir dari Manager' AFTER `participant_count`;

-- Pengajuan yang masih menunggu dengan harga terisi: harga itu adalah harga usulan
UPDATE `hall_bookings` SET `proposed_price` = `rental_price` WHERE `status` = 'pending' AND `rental_price` > 0;

-- -----------------------------------------------------------------------------------------------------
-- 3. staff_availabilities: batas beban per hari tidak dipakai (batas otomatis dari settings
--    hk_max_workload dan hk_max_workload_multirole)
-- -----------------------------------------------------------------------------------------------------
ALTER TABLE `staff_availabilities` DROP COLUMN `max_workload`;
