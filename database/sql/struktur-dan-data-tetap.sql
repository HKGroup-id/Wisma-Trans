-- =====================================================================================================
-- SIM Wisma Trans: STRUKTUR + DATA TETAP
-- =====================================================================================================
-- Kegunaan : membuat seluruh tabel di database KOSONG lalu mengisi data tetap yang dibutuhkan sistem
--            supaya langsung bisa dipakai:
--              roles                      peran (admin, manager, front_office, fnb, housekeeping, customer)
--              settings                   aturan (uang muka, jam check-in/out, batal, instansi, beban HK, kontak,
--                                         rekening, tarif aula, metode bayar)
--              room_types, rooms          tipe kamar (harga, foto, kapasitas) dan 32 kamar (jenis kasur, luas)
--              facilities,                fasilitas, fasilitas per tipe kamar, dan unit fasilitas per kamar
--              room_type_facilities,
--              facility_units
--              halls                      aula (tarif, foto)
--              services                   menu F&B, laundry, dan layanan lain
--              cleaning_criteria,         kriteria Smart Cleaning dan bobot AHP (tetap, hanya dibaca)
--              ahp_sessions, ahp_*
--              maintenance_schedules      jadwal perawatan rutin
--            Disalin dari ta_3 pada 7 Des 2026. Tidak termasuk data transaksi (reservasi, nota, pembayaran,
--            pesanan, pelanggan) dan akun pengguna (users): buat akun Admin sendiri setelah impor.
-- Cara pakai: buat database kosong, lalu jalankan dari folder proyek:
--              C:\xampp\mysql\bin\mysql.exe -u root -p nama_db < database\sql\struktur-dan-data-tetap.sql
--            (tanpa sandi root: hapus -p). Lalu php artisan cache:clear.
-- Catatan  : JANGAN dijalankan ke database yang sudah berisi (ta_3).
-- =====================================================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- -----------------------------------------------------------------------------------------------------
-- 1. Struktur
-- -----------------------------------------------------------------------------------------------------

CREATE TABLE `ahp_comparisons` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ahp_session_id` bigint(20) unsigned NOT NULL,
  `criteria_row_id` bigint(20) unsigned NOT NULL,
  `criteria_column_id` bigint(20) unsigned NOT NULL,
  `comparison_value` decimal(9,6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ahp_comparisons` (`ahp_session_id`,`criteria_row_id`,`criteria_column_id`),
  KEY `idx_ahp_comparisons_criteria_row_id` (`criteria_row_id`),
  KEY `idx_ahp_comparisons_criteria_column_id` (`criteria_column_id`),
  CONSTRAINT `fk_ahpc_col` FOREIGN KEY (`criteria_column_id`) REFERENCES `cleaning_criteria` (`id`),
  CONSTRAINT `fk_ahpc_row` FOREIGN KEY (`criteria_row_id`) REFERENCES `cleaning_criteria` (`id`),
  CONSTRAINT `fk_ahpc_session` FOREIGN KEY (`ahp_session_id`) REFERENCES `ahp_sessions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ahp_criteria_weights` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ahp_session_id` bigint(20) unsigned NOT NULL,
  `criteria_id` bigint(20) unsigned NOT NULL,
  `weight` decimal(10,6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ahp_weights` (`ahp_session_id`,`criteria_id`),
  KEY `idx_ahp_criteria_weights_criteria_id` (`criteria_id`),
  CONSTRAINT `fk_ahpw_criteria` FOREIGN KEY (`criteria_id`) REFERENCES `cleaning_criteria` (`id`),
  CONSTRAINT `fk_ahpw_session` FOREIGN KEY (`ahp_session_id`) REFERENCES `ahp_sessions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ahp_sessions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `session_name` varchar(80) DEFAULT NULL,
  `calculated_by` bigint(20) unsigned DEFAULT NULL,
  `calculated_at` datetime NOT NULL,
  `lambda_max` decimal(10,6) DEFAULT NULL,
  `consistency_index` decimal(10,6) DEFAULT NULL,
  `random_index` decimal(6,4) DEFAULT NULL,
  `consistency_ratio` decimal(10,6) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 0,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_ahp_sessions_calculated_by` (`calculated_by`),
  CONSTRAINT `fk_ahp_sessions_calculated_by` FOREIGN KEY (`calculated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `billing_reminders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` bigint(20) unsigned DEFAULT NULL COMMENT 'sasaran pengingat bila tagihan per reservasi',
  `billing_statement_id` bigint(20) unsigned DEFAULT NULL COMMENT 'sasaran pengingat bila tagihan bulanan; tepat satu dari keduanya wajib terisi',
  `reminder_stage` enum('internal','to_institution') NOT NULL,
  `scheduled_date` date NOT NULL,
  `channel` enum('email','whatsapp','letter') NOT NULL,
  `recipient` varchar(150) DEFAULT NULL,
  `status` enum('pending','verified','sent','failed','cancelled') NOT NULL,
  `verified_by` bigint(20) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `sent_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_billing_reminders_invoice_id` (`invoice_id`),
  KEY `idx_billing_reminders_billing_statement_id` (`billing_statement_id`),
  KEY `idx_billing_reminders_verified_by` (`verified_by`),
  CONSTRAINT `fk_billing_reminders_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_billing_reminders_statement` FOREIGN KEY (`billing_statement_id`) REFERENCES `billing_statements` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_billing_reminders_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `billing_statements` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `statement_number` varchar(25) NOT NULL,
  `institution_id` bigint(20) unsigned NOT NULL,
  `period_start` date NOT NULL,
  `period_end` date NOT NULL,
  `issue_date` date DEFAULT NULL,
  `due_date` date NOT NULL,
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('draft','issued','partially_paid','paid','overdue','cancelled') NOT NULL,
  `issued_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_billing_statements_number` (`statement_number`),
  UNIQUE KEY `uq_billing_statements_period` (`institution_id`,`period_start`,`period_end`),
  KEY `idx_billing_statements_due` (`status`,`due_date`),
  KEY `idx_billing_statements_issued_by` (`issued_by`),
  CONSTRAINT `fk_bs_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`),
  CONSTRAINT `fk_bs_issued_by` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cleaning_criteria` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(10) NOT NULL,
  `name` varchar(80) NOT NULL,
  `attribute_type` enum('benefit','cost') NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cleaning_criteria_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cleaning_priority_batches` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `batch_date` date NOT NULL,
  `generated_at` datetime NOT NULL,
  `generated_by` bigint(20) unsigned DEFAULT NULL,
  `ahp_session_id` bigint(20) unsigned NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_cleaning_priority_batches_ahp_session_id` (`ahp_session_id`),
  KEY `idx_cleaning_priority_batches_generated_by` (`generated_by`),
  CONSTRAINT `fk_cpb_generated_by` FOREIGN KEY (`generated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cpb_session` FOREIGN KEY (`ahp_session_id`) REFERENCES `ahp_sessions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cleaning_priority_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cleaning_priority_batch_id` bigint(20) unsigned NOT NULL,
  `room_id` bigint(20) unsigned NOT NULL,
  `preference_score` decimal(12,8) NOT NULL,
  `priority_rank` smallint(5) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cpi_batch_room` (`cleaning_priority_batch_id`,`room_id`),
  KEY `idx_cleaning_priority_items_room_id` (`room_id`),
  CONSTRAINT `fk_cpi_batch` FOREIGN KEY (`cleaning_priority_batch_id`) REFERENCES `cleaning_priority_batches` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cpi_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `cleaning_priority_scores` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `cleaning_priority_item_id` bigint(20) unsigned NOT NULL,
  `criteria_id` bigint(20) unsigned NOT NULL,
  `raw_value` decimal(14,4) NOT NULL,
  `normalized_value` decimal(12,8) NOT NULL,
  `weighted_value` decimal(12,8) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cps_item_criteria` (`cleaning_priority_item_id`,`criteria_id`),
  KEY `idx_cleaning_priority_scores_criteria_id` (`criteria_id`),
  CONSTRAINT `fk_cps_criteria` FOREIGN KEY (`criteria_id`) REFERENCES `cleaning_criteria` (`id`),
  CONSTRAINT `fk_cps_item` FOREIGN KEY (`cleaning_priority_item_id`) REFERENCES `cleaning_priority_items` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `customers` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `institution_id` bigint(20) unsigned DEFAULT NULL,
  `full_name` varchar(100) NOT NULL,
  `phone` varchar(20) NOT NULL,
  `email` varchar(150) DEFAULT NULL,
  `gender` enum('L','P') DEFAULT NULL COMMENT 'opsional, tidak wajib diisi tamu',
  `date_of_birth` date DEFAULT NULL COMMENT 'opsional, tidak wajib diisi tamu',
  `is_active` tinyint(1) NOT NULL DEFAULT 1 COMMENT 'narahubung yang sudah tidak menjabat dinonaktifkan, riwayatnya tetap utuh',
  `pic_confirmed_at` datetime DEFAULT NULL,
  `pic_confirmed_by` bigint(20) unsigned DEFAULT NULL,
  `pic_confirmed_institution_id` bigint(20) unsigned DEFAULT NULL COMMENT 'konfirmasi hanya berlaku untuk instansi ini',
  `pic_confirmation_note` varchar(255) DEFAULT NULL COMMENT 'cara konfirmasi: telepon kantor resmi atau surat tugas, dan keterangannya',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_customers_phone` (`phone`),
  UNIQUE KEY `uq_customers_user` (`user_id`),
  KEY `idx_customers_institution_id` (`institution_id`),
  KEY `fk_customers_pic_confirmed_by` (`pic_confirmed_by`),
  KEY `fk_customers_pic_confirmed_institution` (`pic_confirmed_institution_id`),
  CONSTRAINT `fk_customers_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`),
  CONSTRAINT `fk_customers_pic_confirmed_by` FOREIGN KEY (`pic_confirmed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_customers_pic_confirmed_institution` FOREIGN KEY (`pic_confirmed_institution_id`) REFERENCES `institutions` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_customers_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `facilities` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `category` enum('room','public') NOT NULL,
  `is_maintainable` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_facilities_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `facility_units` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `facility_id` bigint(20) unsigned NOT NULL COMMENT 'jenis fasilitas: AC, WiFi, kloset',
  `room_id` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL = unit berada di area umum',
  `area_label` varchar(50) NOT NULL COMMENT 'kelompok lokasi untuk perawatan massal: Aula, Lantai 1, Lantai 2, Toilet Umum, Lobby',
  `unit_label` varchar(50) NOT NULL COMMENT 'penanda unik unit: AC Aula 1, Router Lt.2',
  `installed_at` date DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_facility_units_label` (`unit_label`),
  KEY `idx_facility_units_room` (`room_id`,`facility_id`),
  KEY `idx_facility_units_facility_id` (`facility_id`),
  CONSTRAINT `fk_fu_facility` FOREIGN KEY (`facility_id`) REFERENCES `facilities` (`id`),
  CONSTRAINT `fk_fu_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `hall_bookings` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `booking_code` varchar(20) NOT NULL,
  `hall_id` bigint(20) unsigned NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `reservation_id` bigint(20) unsigned DEFAULT NULL,
  `invoice_id` bigint(20) unsigned DEFAULT NULL,
  `start_at` datetime NOT NULL COMMENT 'tanggal dan jam mulai acara',
  `end_at` datetime NOT NULL COMMENT 'tanggal dan jam selesai; mendukung acara lintas hari',
  `participant_count` smallint(5) unsigned DEFAULT NULL,
  `rental_price` decimal(12,2) NOT NULL COMMENT 'harga akhir dari Manager saat disetujui (0 selama menunggu); tidak ada tarif master',
  `purpose` varchar(150) DEFAULT NULL,
  `status` enum('pending','confirmed','rejected','cancelled','completed') NOT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_hall_bookings_code` (`booking_code`),
  KEY `idx_hall_bookings_hall_time` (`hall_id`,`start_at`,`end_at`),
  KEY `idx_hall_bookings_customer_id` (`customer_id`),
  KEY `idx_hall_bookings_reservation_id` (`reservation_id`),
  KEY `idx_hall_bookings_invoice_id` (`invoice_id`),
  KEY `idx_hall_bookings_created_by` (`created_by`),
  CONSTRAINT `fk_hb_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_hb_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `fk_hb_hall` FOREIGN KEY (`hall_id`) REFERENCES `halls` (`id`),
  CONSTRAINT `fk_hb_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  CONSTRAINT `fk_hb_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `halls` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(80) NOT NULL,
  `capacity` smallint(5) unsigned NOT NULL,
  `description` text DEFAULT NULL,
  `photos` text DEFAULT NULL COMMENT 'daftar nama berkas foto dalam bentuk JSON',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_halls_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `housekeeping_task_assignees` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `housekeeping_task_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `workload_share` decimal(6,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_hta_task_user` (`housekeeping_task_id`,`user_id`),
  KEY `idx_housekeeping_task_assignees_user_id` (`user_id`),
  CONSTRAINT `fk_hta_task` FOREIGN KEY (`housekeeping_task_id`) REFERENCES `housekeeping_tasks` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_hta_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `housekeeping_tasks` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `room_id` bigint(20) unsigned NOT NULL,
  `task_date` date NOT NULL,
  `cleaning_priority_item_id` bigint(20) unsigned DEFAULT NULL,
  `workload_point` decimal(6,2) NOT NULL,
  `assignment_method` enum('greedy','manual') NOT NULL DEFAULT 'greedy',
  `status` enum('assigned','in_progress','completed','verified','cancelled') NOT NULL,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `assigned_by` bigint(20) unsigned DEFAULT NULL,
  `verified_by` bigint(20) unsigned DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_housekeeping_tasks_date_status` (`task_date`,`status`),
  KEY `idx_housekeeping_tasks_room_id` (`room_id`),
  KEY `idx_housekeeping_tasks_cleaning_priority_item_id` (`cleaning_priority_item_id`),
  KEY `idx_housekeeping_tasks_assigned_by` (`assigned_by`),
  KEY `idx_housekeeping_tasks_verified_by` (`verified_by`),
  KEY `idx_hktasks_date_room` (`task_date`,`room_id`),
  CONSTRAINT `fk_ht_assigned_by` FOREIGN KEY (`assigned_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ht_cpi` FOREIGN KEY (`cleaning_priority_item_id`) REFERENCES `cleaning_priority_items` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_ht_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `fk_ht_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `institutions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) DEFAULT NULL,
  `name` varchar(150) NOT NULL,
  `address` text DEFAULT NULL,
  `phone` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `primary_contact_id` bigint(20) unsigned DEFAULT NULL COMMENT 'narahubung utama, tujuan pengiriman tagihan',
  `default_billing_scheme` enum('upfront','monthly_fixed_date','due_after_checkout') NOT NULL,
  `billing_day` tinyint(3) unsigned DEFAULT NULL,
  `due_days` smallint(5) unsigned DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `verified_by` bigint(20) unsigned DEFAULT NULL,
  `verification_note` varchar(255) DEFAULT NULL COMMENT 'nomor kantor yang ditelepon, siapa yang mengangkat, atau alasan lain',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_institutions_code` (`code`),
  UNIQUE KEY `uq_institutions_contact` (`primary_contact_id`),
  KEY `fk_institutions_verified_by` (`verified_by`),
  CONSTRAINT `fk_institutions_contact` FOREIGN KEY (`primary_contact_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL ON UPDATE NO ACTION,
  CONSTRAINT `fk_institutions_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoice_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` bigint(20) unsigned NOT NULL,
  `item_type` enum('room','fnb','laundry','amenity','hall','late_checkout','other') NOT NULL,
  `description` varchar(150) NOT NULL,
  `service_date` date DEFAULT NULL,
  `quantity` decimal(8,2) NOT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `discount_type` enum('percent','amount') DEFAULT NULL COMMENT 'diskon khusus baris ini',
  `discount_value` decimal(12,2) DEFAULT NULL,
  `discount_amount` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT 'potongan rupiah baris ini',
  `subtotal` decimal(12,2) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_invoice_items_invoice_id` (`invoice_id`),
  CONSTRAINT `fk_invoice_items_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoices` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_number` varchar(25) NOT NULL,
  `invoice_type` enum('stay','service','hall') NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `reservation_id` bigint(20) unsigned DEFAULT NULL,
  `institution_id` bigint(20) unsigned DEFAULT NULL,
  `billing_statement_id` bigint(20) unsigned DEFAULT NULL COMMENT 'terisi bila folio ini digabung ke tagihan bulanan instansi',
  `payment_term` enum('immediate','credit') NOT NULL,
  `issue_date` date DEFAULT NULL,
  `period_start` date DEFAULT NULL COMMENT 'awal periode yang ditagih; NULL untuk menginap biasa',
  `period_end` date DEFAULT NULL COMMENT 'akhir periode yang ditagih; NULL untuk menginap biasa',
  `due_date` date DEFAULT NULL,
  `subtotal` decimal(12,2) NOT NULL DEFAULT 0.00,
  `discount_type` enum('percent','amount') DEFAULT NULL COMMENT 'bentuk diskon yang disepakati',
  `discount_value` decimal(12,2) DEFAULT NULL COMMENT 'nilai masukan: 10 berarti 10% bila percent, atau nominal rupiah bila amount',
  `discount_amount` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT 'potongan dalam rupiah hasil perhitungan; nilai inilah yang tercetak di nota',
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `paid_amount` decimal(12,2) NOT NULL DEFAULT 0.00,
  `status` enum('open','issued','partially_paid','paid','overdue','cancelled') NOT NULL,
  `issued_by` bigint(20) unsigned DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_invoices_number` (`invoice_number`),
  KEY `idx_invoices_reservation` (`reservation_id`),
  KEY `idx_invoices_status_due` (`status`,`due_date`),
  KEY `idx_invoices_institution_status` (`institution_id`,`status`),
  KEY `idx_invoices_customer_id` (`customer_id`),
  KEY `idx_invoices_billing_statement_id` (`billing_statement_id`),
  KEY `idx_invoices_issued_by` (`issued_by`),
  CONSTRAINT `fk_invoices_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `fk_invoices_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`),
  CONSTRAINT `fk_invoices_issued_by` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_invoices_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`),
  CONSTRAINT `fk_invoices_statement` FOREIGN KEY (`billing_statement_id`) REFERENCES `billing_statements` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `jobs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `queue` varchar(255) NOT NULL,
  `payload` longtext NOT NULL,
  `attempts` tinyint(3) unsigned NOT NULL,
  `reserved_at` int(10) unsigned DEFAULT NULL,
  `available_at` int(10) unsigned NOT NULL,
  `created_at` int(10) unsigned NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maintenance_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `request_code` varchar(20) NOT NULL,
  `maintenance_type` enum('corrective','preventive') NOT NULL,
  `maintenance_schedule_id` bigint(20) unsigned DEFAULT NULL,
  `facility_unit_id` bigint(20) unsigned DEFAULT NULL COMMENT 'corrective: unit fisik yang rusak. preventive: NULL, cakupan diambil dari jadwal',
  `room_id` bigint(20) unsigned DEFAULT NULL COMMENT 'diisi hanya bila facility_unit_id NULL (kerusakan umum pada kamar)',
  `damage_description` text NOT NULL,
  `photos` text DEFAULT NULL COMMENT 'daftar nama berkas foto kerusakan dalam bentuk JSON',
  `priority` enum('low','medium','high') NOT NULL DEFAULT 'medium',
  `blocks_room` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = kerusakan membuat kamar tidak bisa dipakai; hanya laporan ini yang menahan kamar tetap Perbaikan',
  `reported_by` bigint(20) unsigned DEFAULT NULL,
  `reported_at` datetime NOT NULL,
  `status` enum('reported','in_progress','completed','cancelled') NOT NULL,
  `handled_by` bigint(20) unsigned DEFAULT NULL,
  `vendor_name` varchar(100) DEFAULT NULL,
  `started_at` datetime DEFAULT NULL,
  `completed_at` datetime DEFAULT NULL,
  `cost` decimal(12,2) DEFAULT NULL,
  `resolution_note` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_maintenance_requests_code` (`request_code`),
  KEY `idx_maintenance_requests_maintenance_schedule_id` (`maintenance_schedule_id`),
  KEY `idx_maintenance_requests_facility_unit_id` (`facility_unit_id`),
  KEY `idx_maintenance_requests_room_id` (`room_id`),
  KEY `idx_maintenance_requests_reported_by` (`reported_by`),
  KEY `idx_maintenance_requests_handled_by` (`handled_by`),
  CONSTRAINT `fk_mr_handled_by` FOREIGN KEY (`handled_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mr_reported_by` FOREIGN KEY (`reported_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mr_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `fk_mr_schedule` FOREIGN KEY (`maintenance_schedule_id`) REFERENCES `maintenance_schedules` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_mr_unit` FOREIGN KEY (`facility_unit_id`) REFERENCES `facility_units` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `maintenance_schedules` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `facility_id` bigint(20) unsigned NOT NULL COMMENT 'jenis fasilitas yang dirawat',
  `area_label` varchar(50) NOT NULL COMMENT 'area cakupan; cocok dengan facility_units.area_label',
  `interval_months` tinyint(3) unsigned NOT NULL DEFAULT 6,
  `last_maintenance_date` date DEFAULT NULL,
  `next_due_date` date NOT NULL,
  `vendor_name` varchar(100) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_maintenance_schedules_scope` (`facility_id`,`area_label`),
  KEY `idx_maintenance_schedules_due` (`next_due_date`,`is_active`),
  CONSTRAINT `fk_ms_facility` FOREIGN KEY (`facility_id`) REFERENCES `facilities` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `payment_code` varchar(25) NOT NULL,
  `invoice_id` bigint(20) unsigned DEFAULT NULL COMMENT 'diisi bila pembayaran atas satu folio',
  `billing_statement_id` bigint(20) unsigned DEFAULT NULL COMMENT 'diisi bila pembayaran atas tagihan bulanan; tepat satu dari keduanya wajib terisi',
  `transaction_type` enum('payment','refund') NOT NULL,
  `payment_purpose` enum('down_payment','settlement','service','hall','other') NOT NULL,
  `amount` decimal(12,2) NOT NULL,
  `method` enum('cash','bank_transfer','qris','debit_card','credit_card','virtual_account','retail_outlet') NOT NULL,
  `channel` enum('online','manual') NOT NULL,
  `status` enum('pending','success','failed','expired') NOT NULL,
  `paid_at` datetime DEFAULT NULL,
  `midtrans_order_id` varchar(60) DEFAULT NULL,
  `midtrans_transaction_id` varchar(60) DEFAULT NULL,
  `gateway_response` text DEFAULT NULL,
  `received_by` bigint(20) unsigned DEFAULT NULL,
  `refund_bank_name` varchar(50) DEFAULT NULL COMMENT 'bank tujuan pengembalian dana (refund)',
  `refund_account_number` varchar(20) DEFAULT NULL COMMENT 'nomor rekening tujuan pengembalian dana',
  `refund_account_name` varchar(100) DEFAULT NULL COMMENT 'nama pemilik rekening tujuan pengembalian dana',
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payments_code` (`payment_code`),
  UNIQUE KEY `uq_payments_midtrans_order` (`midtrans_order_id`),
  KEY `idx_payments_invoice_id` (`invoice_id`),
  KEY `idx_payments_billing_statement_id` (`billing_statement_id`),
  KEY `idx_payments_received_by` (`received_by`),
  CONSTRAINT `fk_payments_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  CONSTRAINT `fk_payments_received_by` FOREIGN KEY (`received_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_payments_statement` FOREIGN KEY (`billing_statement_id`) REFERENCES `billing_statements` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reservation_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` bigint(20) unsigned NOT NULL,
  `event_type` enum('status_change','id_card_received','id_card_returned') NOT NULL,
  `status` enum('pending_payment','waiting_approval','confirmed','checked_in','checked_out','cancelled','rejected','no_show') DEFAULT NULL COMMENT 'diisi bila event_type = status_change',
  `changed_by` bigint(20) unsigned DEFAULT NULL COMMENT 'NULL berarti dilakukan sistem',
  `changed_at` datetime NOT NULL,
  `note` varchar(255) DEFAULT NULL COMMENT 'alasan penolakan, pembatalan, atau keterangan lain',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reservation_logs_reservation_id` (`reservation_id`),
  KEY `idx_reservation_logs_changed_by` (`changed_by`),
  KEY `idx_reservation_logs_event` (`reservation_id`,`event_type`,`changed_at`),
  CONSTRAINT `fk_reslog_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_reslog_user` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reservation_requests` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` bigint(20) unsigned NOT NULL,
  `check_in_date` date NOT NULL,
  `check_out_date` date NOT NULL,
  `room_count` tinyint(3) unsigned NOT NULL COMMENT 'perkiraan jumlah kamar yang diminta',
  `event_name` varchar(150) DEFAULT NULL COMMENT 'nama kegiatan instansi',
  `letter_path` varchar(255) DEFAULT NULL COMMENT 'surat permohonan/surat tugas, disk privat',
  `letter_original_name` varchar(150) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_resreq_reservation` (`reservation_id`),
  CONSTRAINT `fk_resreq_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reservation_rooms` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_id` bigint(20) unsigned NOT NULL,
  `room_type_id` bigint(20) unsigned NOT NULL,
  `room_id` bigint(20) unsigned DEFAULT NULL,
  `check_in_date` date NOT NULL,
  `check_out_date` date NOT NULL,
  `price_per_night` decimal(12,2) NOT NULL,
  `discount_type` enum('percent','amount') DEFAULT NULL COMMENT 'potongan kesepakatan khusus kamar ini',
  `discount_value` decimal(12,2) DEFAULT NULL,
  `actual_check_in_at` datetime DEFAULT NULL,
  `actual_check_out_at` datetime DEFAULT NULL,
  `status` enum('booked','checked_in','moved','checked_out','cancelled') NOT NULL,
  `moved_from_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_reservation_rooms_room_dates` (`room_id`,`check_in_date`,`check_out_date`),
  KEY `idx_reservation_rooms_status_out` (`status`,`check_out_date`),
  KEY `idx_reservation_rooms_reservation_id` (`reservation_id`),
  KEY `idx_reservation_rooms_room_type_id` (`room_type_id`),
  KEY `idx_reservation_rooms_moved_from_id` (`moved_from_id`),
  CONSTRAINT `fk_resroom_moved_from` FOREIGN KEY (`moved_from_id`) REFERENCES `reservation_rooms` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_resroom_reservation` FOREIGN KEY (`reservation_id`) REFERENCES `reservations` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_resroom_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`),
  CONSTRAINT `fk_resroom_room_type` FOREIGN KEY (`room_type_id`) REFERENCES `room_types` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reservations` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `reservation_code` varchar(20) NOT NULL,
  `customer_id` bigint(20) unsigned NOT NULL,
  `institution_id` bigint(20) unsigned DEFAULT NULL,
  `billing_scheme` enum('upfront','monthly_fixed_date','due_after_checkout') DEFAULT NULL COMMENT 'override per reservasi; NULL = ikut default instansi',
  `service_billing_scheme` enum('satu_nota','dua_nota','tamu_bayar') NOT NULL DEFAULT 'satu_nota' COMMENT 'satu_nota = layanan ikut nota kamar; dua_nota = nota terpisah, keduanya ke instansi; tamu_bayar = layanan dibayar tamu sendiri',
  `booking_channel` enum('online','walk_in') NOT NULL,
  `status` enum('pending_payment','waiting_approval','confirmed','checked_in','checked_out','cancelled','rejected','no_show') NOT NULL,
  `special_request` text DEFAULT NULL,
  `dp_amount_required` decimal(12,2) DEFAULT NULL,
  `dp_due_at` datetime DEFAULT NULL,
  `id_card_held` tinyint(1) NOT NULL DEFAULT 0,
  `id_card_holder_name` varchar(100) DEFAULT NULL COMMENT 'nama pada KTP yang ditahan; bisa berbeda dari pemesan',
  `access_token` varchar(64) DEFAULT NULL COMMENT 'token tautan cek pesanan pada email dan WhatsApp konfirmasi',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reservations_code` (`reservation_code`),
  UNIQUE KEY `uq_reservations_access_token` (`access_token`),
  KEY `idx_reservations_customer_id` (`customer_id`),
  KEY `idx_reservations_institution_id` (`institution_id`),
  KEY `idx_reservations_created_by` (`created_by`),
  CONSTRAINT `fk_reservations_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_reservations_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `fk_reservations_institution` FOREIGN KEY (`institution_id`) REFERENCES `institutions` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `roles` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `name` varchar(50) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roles_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `room_status_logs` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `room_id` bigint(20) unsigned NOT NULL,
  `status` enum('available','occupied_clean','occupied_dirty','vacant_dirty','cleaning','maintenance') NOT NULL COMMENT 'status kamar setelah perubahan',
  `changed_by` bigint(20) unsigned DEFAULT NULL,
  `changed_at` datetime NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_room_status_logs_room_time` (`room_id`,`changed_at`),
  KEY `idx_room_status_logs_changed_by` (`changed_by`),
  CONSTRAINT `fk_rsl_changed_by` FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rsl_room` FOREIGN KEY (`room_id`) REFERENCES `rooms` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `room_type_facilities` (
  `room_type_id` bigint(20) unsigned NOT NULL,
  `facility_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`room_type_id`,`facility_id`),
  KEY `idx_room_type_facilities_facility_id` (`facility_id`),
  CONSTRAINT `fk_rtf_facility` FOREIGN KEY (`facility_id`) REFERENCES `facilities` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rtf_room_type` FOREIGN KEY (`room_type_id`) REFERENCES `room_types` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `room_types` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` text DEFAULT NULL,
  `base_price` decimal(12,2) NOT NULL,
  `max_capacity` tinyint(3) unsigned NOT NULL,
  `photos` text DEFAULT NULL COMMENT 'daftar nama berkas foto dalam bentuk JSON, mis. ["1.jpg","2.jpg"]; berkas pertama menjadi foto utama',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_room_types_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rooms` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `room_number` varchar(10) NOT NULL,
  `room_type_id` bigint(20) unsigned NOT NULL,
  `floor` tinyint(3) unsigned NOT NULL,
  `bed_type` enum('twin_single','double','queen','twin_double','king','twin_queen','triple_single') NOT NULL DEFAULT 'double',
  `area_m2` decimal(5,1) DEFAULT NULL COMMENT 'luas kamar dalam m2 termasuk kamar mandi; data pemilik',
  `status` enum('available','occupied_clean','occupied_dirty','vacant_dirty','cleaning','maintenance') NOT NULL DEFAULT 'available',
  `dirty_since` datetime DEFAULT NULL COMMENT 'kapan kamar terakhir masuk antrean bersih (vacant_dirty / occupied_dirty); sumber kriteria C3',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_rooms_number` (`room_number`),
  KEY `idx_rooms_status` (`status`),
  KEY `idx_rooms_room_type_id` (`room_type_id`),
  CONSTRAINT `fk_rooms_room_type` FOREIGN KEY (`room_type_id`) REFERENCES `room_types` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `service_order_items` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `service_order_id` bigint(20) unsigned NOT NULL,
  `service_id` bigint(20) unsigned NOT NULL,
  `quantity` decimal(8,2) NOT NULL,
  `unit_price` decimal(12,2) NOT NULL,
  `subtotal` decimal(12,2) NOT NULL,
  `note` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_service_order_items_service_order_id` (`service_order_id`),
  KEY `idx_service_order_items_service_id` (`service_id`),
  CONSTRAINT `fk_soi_service` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`),
  CONSTRAINT `fk_soi_service_order` FOREIGN KEY (`service_order_id`) REFERENCES `service_orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `service_orders` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `order_code` varchar(20) NOT NULL,
  `access_token` varchar(64) DEFAULT NULL COMMENT 'token tautan pantau status pesanan, dikirim lewat WhatsApp',
  `order_type` enum('in_house','outside_guest') NOT NULL,
  `customer_id` bigint(20) unsigned DEFAULT NULL,
  `reservation_room_id` bigint(20) unsigned DEFAULT NULL COMMENT 'kamar dan periode yang dipesankan; NULL untuk tamu luar',
  `service_start_date` date DEFAULT NULL COMMENT 'diisi untuk layanan berdurasi seperti extra bed',
  `service_end_date` date DEFAULT NULL,
  `serving_type` enum('dine_in','room_service','take_away') NOT NULL COMMENT 'acuan penyajian, terpisah dari penagihan',
  `invoice_id` bigint(20) unsigned DEFAULT NULL,
  `payment_mode` enum('pay_now','charge_to_room') NOT NULL,
  `order_date` datetime NOT NULL,
  `status` enum('pending','in_progress','ready','delivered','cancelled') NOT NULL COMMENT 'ready = selesai dikerjakan, menunggu diambil tamu',
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_service_orders_code` (`order_code`),
  UNIQUE KEY `uq_service_orders_token` (`access_token`),
  KEY `idx_service_orders_date_status` (`order_date`,`status`),
  KEY `idx_service_orders_customer_id` (`customer_id`),
  KEY `idx_service_orders_reservation_room_id` (`reservation_room_id`),
  KEY `idx_service_orders_invoice_id` (`invoice_id`),
  KEY `idx_service_orders_created_by` (`created_by`),
  CONSTRAINT `fk_so_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_so_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
  CONSTRAINT `fk_so_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`),
  CONSTRAINT `fk_so_resroom` FOREIGN KEY (`reservation_room_id`) REFERENCES `reservation_rooms` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `services` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `code` varchar(20) NOT NULL,
  `name` varchar(100) NOT NULL,
  `description` varchar(255) DEFAULT NULL COMMENT 'keterangan isi/porsi untuk tamu',
  `category` enum('fnb','laundry','amenity') NOT NULL COMMENT 'pos pendapatan pada laporan; amenity = perlengkapan kamar seperti extra bed',
  `menu_group` varchar(50) DEFAULT NULL COMMENT 'pengelompokan tampilan menu: Fruit Juice, Tea, Coffee, dst.',
  `department` enum('fnb','housekeeping','front_office') NOT NULL,
  `unit` varchar(20) NOT NULL,
  `price` decimal(12,2) DEFAULT NULL COMMENT 'NULL = harga sesuai ukuran, diisi staf saat memesan',
  `photo` varchar(255) DEFAULT NULL COMMENT 'satu foto menu, opsional',
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `is_sold_out` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = sedang habis (ditandai F&B); kembali 0 saat ditandai tersedia lagi',
  `is_recommended` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = rekomendasi chef (diatur Admin), tampil di bagian Rekomendasi Chef halaman Resto',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_services_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `settings` (
  `setting_key` varchar(60) NOT NULL,
  `value` varchar(255) NOT NULL,
  `type` enum('string','integer','decimal','boolean','time') NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `updated_by` bigint(20) unsigned DEFAULT NULL COMMENT 'pengguna yang terakhir mengubah nilai; NULL bila diisi sistem saat pemasangan',
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`),
  KEY `idx_settings_updated_by` (`updated_by`),
  CONSTRAINT `fk_settings_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `social_accounts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `provider` enum('google','facebook','apple') NOT NULL,
  `provider_user_id` varchar(191) NOT NULL COMMENT 'ID pengguna dari penyedia, bukan email',
  `provider_email` varchar(150) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_social_provider` (`provider`,`provider_user_id`),
  UNIQUE KEY `uq_social_user_provider` (`user_id`,`provider`),
  CONSTRAINT `fk_social_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `staff_availabilities` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` bigint(20) unsigned NOT NULL,
  `work_date` date NOT NULL,
  `is_available` tinyint(1) NOT NULL DEFAULT 1 COMMENT '0 bila berhalangan: sakit, izin, atau cuti',
  `note` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_staff_availabilities` (`user_id`,`work_date`),
  CONSTRAINT `fk_staff_availabilities_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `user_roles` (
  `user_id` bigint(20) unsigned NOT NULL,
  `role_id` bigint(20) unsigned NOT NULL,
  `assigned_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`role_id`),
  KEY `idx_user_roles_role_id` (`role_id`),
  CONSTRAINT `fk_user_roles_role` FOREIGN KEY (`role_id`) REFERENCES `roles` (`id`),
  CONSTRAINT `fk_user_roles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `email` varchar(150) NOT NULL,
  `photo` varchar(255) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL COMMENT 'NULL bila akun dibuat lewat login Google',
  `phone` varchar(20) DEFAULT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT 1,
  `email_verified_at` timestamp NULL DEFAULT NULL,
  `remember_token` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- -----------------------------------------------------------------------------------------------------
-- 2. Data tetap
-- -----------------------------------------------------------------------------------------------------

INSERT INTO `roles` (`id`, `code`, `name`, `created_at`, `updated_at`) VALUES (1,'admin','Administrator','2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `roles` (`id`, `code`, `name`, `created_at`, `updated_at`) VALUES (2,'manager','Manager','2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `roles` (`id`, `code`, `name`, `created_at`, `updated_at`) VALUES (3,'front_office','Front Office','2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `roles` (`id`, `code`, `name`, `created_at`, `updated_at`) VALUES (4,'housekeeping','Housekeeping','2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `roles` (`id`, `code`, `name`, `created_at`, `updated_at`) VALUES (5,'fnb','Food & Beverage','2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `roles` (`id`, `code`, `name`, `created_at`, `updated_at`) VALUES (6,'customer','Customer','2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('bank_account_name','','string','Nama pemilik rekening tujuan pembayaran tagihan instansi',NULL,'2026-10-11 15:03:36');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('bank_account_number','','string','Nomor rekening tujuan pembayaran tagihan instansi',NULL,'2026-10-11 15:03:36');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('bank_name','','string','Nama bank rekening tujuan pembayaran tagihan instansi',NULL,'2026-10-11 15:03:36');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('cancellation_min_days','0','integer','pembatalan hanya boleh lebih dari N hari sebelum kedatangan',NULL,'2026-10-31 17:16:00');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('cancellation_refund_percent','100','integer','persentase uang muka yang dikembalikan saat pembatalan',NULL,'2026-10-31 19:00:53');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('check_in_time','14:00','time','jam mulai check-in',NULL,'2026-08-01 01:00:00');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('check_out_time','12:00','time','jam batas check-out',NULL,'2026-08-01 01:00:00');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('dp_due_hours','24','integer','batas bayar uang muka sejak memesan (jam)',NULL,'2026-08-01 01:00:00');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('dp_instansi_due_hours','72','integer','batas bayar uang muka instansi sejak disetujui (jam)',NULL,'2026-12-05 17:27:23');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('dp_instansi_nights','7','integer','jumlah malam pertama yang dibayar di muka oleh instansi',NULL,'2026-12-05 17:27:23');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('dp_min_percent','50','integer','persentase uang muka minimum tamu perorangan',NULL,'2026-12-07 09:45:18');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('extra_bed_max_qty','1','integer','maksimal extra bed per kamar pada rentang tanggal yang sama',NULL,'2026-08-01 01:00:00');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('fnb_max_wait_minutes','20','integer','batas tunggu pesanan sebelum ditandai terlambat',NULL,'2026-08-01 01:00:00');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('hall_price_max','2500000','decimal','Harga sewa aula tertinggi per hari (full day)',NULL,'2026-10-24 05:41:41');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('hall_price_min','1000000','decimal','Harga sewa aula terendah per hari (full day)',NULL,'2026-10-24 05:41:41');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('hk_max_workload','10','decimal','batas beban harian staf housekeeping murni (poin)',NULL,'2026-10-12 18:00:00');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('hk_max_workload_multirole','5','decimal','batas beban harian staf housekeeping yang juga punya peran F&B/Front Office (poin)',NULL,'2026-10-12 18:00:00');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('instansi_baru_max_nights','7','integer','batas malam menginap instansi yang belum diverifikasi',NULL,'2026-12-05 17:27:47');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('instansi_free_cancel_days','7','integer','batas batal gratis instansi, hari sebelum check-in',NULL,'2026-12-05 17:27:23');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('instansi_rule_since','2026-12-06 00:27:23','string','aturan uang muka dan batal instansi berlaku untuk persetujuan sejak waktu ini',NULL,'2026-12-05 17:27:23');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('institution_letter_threshold','10000000','decimal','tagihan di atas nilai ini disertai surat tagihan resmi',NULL,'2026-08-01 01:00:00');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('late_checkout_fee','250000','decimal','biaya terlambat keluar',NULL,'2026-08-01 01:00:00');
INSERT INTO `settings` (`setting_key`, `value`, `type`, `description`, `updated_by`, `updated_at`) VALUES ('reminder_days_before','7','integer','pengingat tagihan instansi mulai N hari sebelum jatuh tempo',NULL,'2026-08-01 01:00:00');
INSERT INTO `room_types` (`id`, `code`, `name`, `description`, `base_price`, `max_capacity`, `photos`, `created_at`, `updated_at`) VALUES (1,'STD','Standard Room','Kamar nyaman dan bersih untuk istirahat setelah perjalanan dinas atau liburan singkat. Dilengkapi AC, TV, air panas, dan kulkas mini, dengan sarapan untuk dua orang setiap pagi. Pilihan tepat dengan harga terbaik.\n\nAnda dapat memilih jenis kasur saat memesan, dan kasur yang dipilih dijamin sesuai saat check-in. Kamar menampung hingga dua dewasa dan satu anak, dilengkapi meja kerja dan WiFi sehingga tetap nyaman untuk menyelesaikan pekerjaan selama perjalanan dinas.\n\nSarapan disajikan setiap pagi di restoran Wisma Trans. Selama menginap, Anda juga dapat memesan makanan dari restoran dan memasukkannya ke tagihan kamar, menggunakan layanan laundry, atau menyewa aula untuk rapat dan acara.\n\nWisma Trans terletak di Jln. Soekarno Hatta, pusat kota Malili, dekat dengan perkantoran dan fasilitas umum. Resepsionis siap membantu 24 jam.',360000.00,2,'[\"kamar/ruangan/twin_single.png\",\"kamar/ruangan/double.png\",\"kamar/ruangan/queen.png\",\"kamar/fasilitas/kamar_mandi.png\",\"kamar/fasilitas/shower.png\",\"kamar/fasilitas/perlengkapan_mandi.png\",\"kamar/fasilitas/tv_meja_lemari.png\",\"kamar/fasilitas/kulkas.png\",\"kamar/condiment/condiment_2.png\",\"kamar/kasur/twin_single.png\",\"kamar/kasur/double.png\",\"kamar/kasur/queen.png\"]','2026-10-11 15:03:36','2026-11-08 08:17:13');
INSERT INTO `room_types` (`id`, `code`, `name`, `description`, `base_price`, `max_capacity`, `photos`, `created_at`, `updated_at`) VALUES (2,'DLX','Deluxe Room','Kamar lebih lapang dengan sentuhan kayu hangat dan pencahayaan lembut. Ruang ekstra membuat Anda leluasa bekerja maupun bersantai. Cocok untuk menginap lebih lama dengan lebih nyaman.\n\nTersedia pilihan kasur Twin Single, Queen Bed, Twin Double, dan King Bed yang dapat Anda pilih saat memesan, dan kasur yang dipilih dijamin sesuai saat check-in. Kamar menampung hingga dua dewasa dan satu anak, dilengkapi AC, TV, WiFi, serta kamar mandi dengan kloset dan air panas.\n\nSarapan untuk dua orang disajikan setiap pagi di restoran Wisma Trans. Selama menginap, Anda juga dapat memesan makanan dari restoran dan memasukkannya ke tagihan kamar, menggunakan layanan laundry, atau menyewa aula untuk rapat dan acara.\n\nWisma Trans terletak di Jln. Soekarno Hatta, pusat kota Malili, dekat dengan perkantoran dan fasilitas umum. Resepsionis siap membantu 24 jam.',460000.00,2,'[\"kamar/ruangan/twin_double.png\",\"kamar/ruangan/king.png\",\"kamar/fasilitas/kamar_mandi.png\",\"kamar/fasilitas/shower.png\",\"kamar/fasilitas/perlengkapan_mandi.png\",\"kamar/fasilitas/tv_meja_lemari.png\",\"kamar/fasilitas/kulkas.png\",\"kamar/condiment/condiment_2.png\",\"kamar/kasur/twin_double.png\",\"kamar/kasur/king.png\"]','2026-10-11 15:03:36','2026-11-08 08:17:13');
INSERT INTO `room_types` (`id`, `code`, `name`, `description`, `base_price`, `max_capacity`, `photos`, `created_at`, `updated_at`) VALUES (3,'FAM','Family Room','Kamar luas untuk keluarga atau rombongan kecil, dengan pilihan kasur yang fleksibel. Sarapan disediakan untuk hingga empat orang setiap pagi. Semua bisa beristirahat dengan nyaman di satu kamar.\n\nPilih susunan kasur yang paling sesuai saat memesan: King Bed untuk dua dewasa, Triple Single untuk tiga dewasa, atau Twin Queen untuk empat dewasa, masing-masing dengan tempat untuk dua anak. Kasur yang dipilih dijamin sesuai saat check-in. Kamar dilengkapi AC, TV, WiFi, serta kamar mandi dengan kloset dan air panas.\n\nSarapan untuk hingga empat orang disajikan setiap pagi di restoran Wisma Trans. Selama menginap, Anda juga dapat memesan makanan dari restoran dan memasukkannya ke tagihan kamar, menggunakan layanan laundry, atau menyewa aula untuk rapat dan acara.\n\nWisma Trans terletak di Jln. Soekarno Hatta, pusat kota Malili, dekat dengan perkantoran dan fasilitas umum. Resepsionis siap membantu 24 jam.',550000.00,4,'[\"kamar/ruangan/twin_queen.png\",\"kamar/ruangan/triple_single.png\",\"kamar/ruangan/king.png\",\"kamar/fasilitas/kamar_mandi.png\",\"kamar/fasilitas/shower.png\",\"kamar/fasilitas/perlengkapan_mandi.png\",\"kamar/fasilitas/tv_meja_lemari.png\",\"kamar/fasilitas/kulkas.png\",\"kamar/condiment/condiment_4.png\",\"kamar/condiment/condiment_3.png\",\"kamar/kasur/twin_queen.png\",\"kamar/kasur/triple_single.png\",\"kamar/kasur/king.png\"]','2026-10-11 15:03:36','2026-11-08 08:17:13');
INSERT INTO `room_types` (`id`, `code`, `name`, `description`, `base_price`, `max_capacity`, `photos`, `created_at`, `updated_at`) VALUES (4,'VIP','VIP Room / Suite','Suite paling lapang dengan King Bed dan ruang duduk terpisah. Suasana tenang dan hangat untuk tamu yang menginginkan kenyamanan lebih. Pengalaman menginap terbaik di Wisma Trans.\n\nSuite ini menggunakan King Bed yang dijamin sesuai saat check-in. Kamar menampung hingga dua dewasa dan satu anak, dilengkapi AC, TV, WiFi, serta kamar mandi dengan kloset dan air panas untuk istirahat yang lebih tenang.\n\nSarapan untuk dua orang disajikan setiap pagi di restoran Wisma Trans. Selama menginap, Anda juga dapat memesan makanan dari restoran dan memasukkannya ke tagihan kamar, menggunakan layanan laundry, atau menyewa aula untuk rapat dan acara.\n\nWisma Trans terletak di Jln. Soekarno Hatta, pusat kota Malili, dekat dengan perkantoran dan fasilitas umum. Resepsionis siap membantu 24 jam.',650000.00,2,'[\"kamar/ruangan/king.png\",\"kamar/fasilitas/kamar_mandi.png\",\"kamar/fasilitas/shower.png\",\"kamar/fasilitas/perlengkapan_mandi.png\",\"kamar/fasilitas/tv_meja_lemari.png\",\"kamar/fasilitas/kulkas.png\",\"kamar/condiment/condiment_2.png\",\"kamar/kasur/king.png\"]','2026-10-11 15:03:36','2026-11-08 08:17:13');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (1,'101',1,1,'twin_single',18.0,'occupied_dirty','2026-10-13 07:30:00',1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (2,'102',1,1,'twin_single',18.0,'occupied_dirty','2026-10-13 07:30:00',1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (3,'103',1,1,'twin_single',18.0,'vacant_dirty','2026-11-08 21:15:29',1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (4,'104',1,1,'twin_single',18.0,'vacant_dirty','2026-11-08 21:15:46',1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (5,'105',4,1,'king',36.0,'occupied_dirty','2026-11-08 22:21:29',1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (6,'106',3,1,'king',28.0,'occupied_clean',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (7,'107',2,1,'twin_double',26.0,'occupied_clean',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (8,'108',2,1,'twin_double',26.0,'occupied_clean',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (9,'109',3,1,'triple_single',32.0,'vacant_dirty','2026-10-12 13:15:00',1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (10,'110',1,1,'double',18.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (11,'111',1,1,'queen',20.0,'occupied_clean',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (12,'112',3,1,'twin_queen',34.0,'occupied_clean',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (13,'117',2,1,'king',24.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (14,'301',2,3,'twin_single',22.0,'vacant_dirty','2026-10-12 13:40:00',1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (15,'115',1,1,'double',18.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (16,'302',2,3,'twin_single',22.0,'occupied_clean',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (17,'201',3,2,'king',28.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (18,'202',3,2,'triple_single',32.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (19,'203',4,2,'king',36.0,'occupied_clean',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (20,'303',2,3,'twin_single',22.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (21,'205',1,2,'queen',20.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (22,'206',1,2,'queen',20.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (23,'207',1,2,'queen',20.0,'vacant_dirty','2026-10-12 13:20:00',1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (24,'208',2,2,'queen',22.0,'maintenance',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (25,'209',2,2,'king',24.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (26,'210',3,2,'twin_queen',34.0,'occupied_clean',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (27,'304',2,3,'twin_single',22.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (28,'305',2,3,'twin_single',22.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (29,'306',2,3,'king',24.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (30,'214',1,2,'queen',20.0,'cleaning',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (31,'215',3,2,'twin_queen',34.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `rooms` (`id`, `room_number`, `room_type_id`, `floor`, `bed_type`, `area_m2`, `status`, `dirty_since`, `is_active`, `created_at`, `updated_at`) VALUES (32,'216',2,2,'king',24.0,'available',NULL,1,'2026-10-11 15:03:36','2026-11-30 18:03:37');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (1,'AC','room',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (2,'Kloset','room',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (3,'TV','room',0,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (4,'WiFi','public',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (5,'Water Heater','room',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (6,'Shower','room',1,'2026-12-07 06:39:58','2026-12-07 06:39:58');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (7,'Perlengkapan mandi','room',0,'2026-12-07 06:39:58','2026-12-07 06:39:58');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (8,'Handuk','room',0,'2026-12-07 06:39:58','2026-12-07 06:39:58');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (9,'Ketel, kopi dan teh','room',1,'2026-12-07 06:39:58','2026-12-07 06:39:58');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (10,'Kulkas mini','room',1,'2026-12-07 06:39:58','2026-12-07 06:39:58');
INSERT INTO `facilities` (`id`, `name`, `category`, `is_maintainable`, `created_at`, `updated_at`) VALUES (11,'Meja kerja','room',0,'2026-12-07 06:39:58','2026-12-07 06:39:58');
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,1);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,2);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,3);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,4);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,5);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,6);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,7);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,8);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,9);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,10);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (1,11);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,1);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,2);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,3);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,4);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,5);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,6);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,7);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,8);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,9);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,10);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (2,11);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,1);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,2);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,3);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,4);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,5);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,6);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,7);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,8);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,9);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,10);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (3,11);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,1);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,2);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,3);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,4);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,5);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,6);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,7);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,8);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,9);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,10);
INSERT INTO `room_type_facilities` (`room_type_id`, `facility_id`) VALUES (4,11);
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (1,1,1,'Lantai 1','AC 101','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (2,2,1,'Lantai 1','Kloset 101','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (3,1,2,'Lantai 1','AC 102','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (4,2,2,'Lantai 1','Kloset 102','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (5,1,3,'Lantai 1','AC 103','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (6,2,3,'Lantai 1','Kloset 103','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (7,1,4,'Lantai 1','AC 104','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (8,2,4,'Lantai 1','Kloset 104','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (9,1,5,'Lantai 1','AC 105','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (10,2,5,'Lantai 1','Kloset 105','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (11,1,6,'Lantai 1','AC 106','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (12,2,6,'Lantai 1','Kloset 106','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (13,1,7,'Lantai 1','AC 107','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (14,2,7,'Lantai 1','Kloset 107','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (15,1,8,'Lantai 1','AC 108','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (16,2,8,'Lantai 1','Kloset 108','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (17,1,9,'Lantai 1','AC 109','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (18,2,9,'Lantai 1','Kloset 109','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (19,1,10,'Lantai 1','AC 110','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (20,2,10,'Lantai 1','Kloset 110','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (21,1,11,'Lantai 1','AC 111','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (22,2,11,'Lantai 1','Kloset 111','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (23,5,11,'Lantai 1','Water Heater 111','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (24,1,12,'Lantai 1','AC 112','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (25,2,12,'Lantai 1','Kloset 112','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (26,5,12,'Lantai 1','Water Heater 112','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (27,1,13,'Lantai 1','AC 117','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (28,2,13,'Lantai 1','Kloset 117','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (29,5,13,'Lantai 1','Water Heater 117','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (30,1,14,'Lantai 3','AC 301','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (31,2,14,'Lantai 3','Kloset 301','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (32,5,14,'Lantai 3','Water Heater 301','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (33,1,15,'Lantai 1','AC 115','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (34,2,15,'Lantai 1','Kloset 115','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (35,5,15,'Lantai 1','Water Heater 115','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (36,1,16,'Lantai 3','AC 302','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (37,2,16,'Lantai 3','Kloset 302','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (38,5,16,'Lantai 3','Water Heater 302','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (39,1,17,'Lantai 2','AC 201','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (40,2,17,'Lantai 2','Kloset 201','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (41,5,17,'Lantai 2','Water Heater 201','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (42,1,18,'Lantai 2','AC 202','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (43,2,18,'Lantai 2','Kloset 202','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (44,5,18,'Lantai 2','Water Heater 202','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (45,1,19,'Lantai 2','AC 203','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (46,2,19,'Lantai 2','Kloset 203','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (47,5,19,'Lantai 2','Water Heater 203','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (48,1,20,'Lantai 3','AC 303','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (49,2,20,'Lantai 3','Kloset 303','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (50,5,20,'Lantai 3','Water Heater 303','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (51,1,21,'Lantai 2','AC 205','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (52,2,21,'Lantai 2','Kloset 205','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (53,5,21,'Lantai 2','Water Heater 205','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (54,1,22,'Lantai 2','AC 206','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (55,2,22,'Lantai 2','Kloset 206','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (56,5,22,'Lantai 2','Water Heater 206','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (57,1,23,'Lantai 2','AC 207','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (58,2,23,'Lantai 2','Kloset 207','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (59,5,23,'Lantai 2','Water Heater 207','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (60,1,24,'Lantai 2','AC 208','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (61,2,24,'Lantai 2','Kloset 208','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (62,5,24,'Lantai 2','Water Heater 208','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (63,1,25,'Lantai 2','AC 209','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (64,2,25,'Lantai 2','Kloset 209','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (65,5,25,'Lantai 2','Water Heater 209','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (66,1,26,'Lantai 2','AC 210','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (67,2,26,'Lantai 2','Kloset 210','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (68,5,26,'Lantai 2','Water Heater 210','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (69,1,27,'Lantai 3','AC 304','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (70,2,27,'Lantai 3','Kloset 304','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (71,5,27,'Lantai 3','Water Heater 304','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (72,1,28,'Lantai 3','AC 305','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (73,2,28,'Lantai 3','Kloset 305','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (74,5,28,'Lantai 3','Water Heater 305','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (75,1,29,'Lantai 3','AC 306','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (76,2,29,'Lantai 3','Kloset 306','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (77,5,29,'Lantai 3','Water Heater 306','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (78,1,30,'Lantai 2','AC 214','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (79,2,30,'Lantai 2','Kloset 214','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (80,5,30,'Lantai 2','Water Heater 214','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (81,1,31,'Lantai 2','AC 215','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (82,2,31,'Lantai 2','Kloset 215','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (83,5,31,'Lantai 2','Water Heater 215','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (84,1,32,'Lantai 2','AC 216','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (85,2,32,'Lantai 2','Kloset 216','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (86,5,32,'Lantai 2','Water Heater 216','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (87,1,NULL,'Aula','AC Aula 1','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (88,1,NULL,'Aula','AC Aula 2','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (89,1,NULL,'Aula','AC Aula 3','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (90,4,NULL,'Lantai 1','Router Lt.1','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (91,4,NULL,'Lantai 2','Router Lt.2','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (92,4,NULL,'Aula','Router Aula','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (93,2,NULL,'Toilet Umum Lt.1','Kloset TU-1','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `facility_units` (`id`, `facility_id`, `room_id`, `area_label`, `unit_label`, `installed_at`, `is_active`, `created_at`, `updated_at`) VALUES (94,2,NULL,'Toilet Umum Lt.2','Kloset TU-2','2020-01-15',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `halls` (`id`, `name`, `capacity`, `description`, `photos`, `is_active`, `created_at`, `updated_at`) VALUES (1,'Aula Utama',100,'Ruang serbaguna untuk rapat, seminar, dan acara keluarga di jantung Malili.','[\"aula/kelas.png\",\"aula/teater.png\",\"aula/meja_bundar.png\",\"aula/panggung.png\",\"aula/detail_meja_bundar.png\"]',1,'2026-10-11 15:03:36','2026-10-24 09:05:54');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (1,'REK01','Es Kopi Regal','Racikan espresso, susu segar, dan krim lembut berpadu dengan remah biskuit Regal yang manis-gurih, disajikan dingin.','fnb','Kopi','fnb','gelas',25000.00,'layanan/REK01.png',1,0,1,'2026-08-01 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (2,'REK02','Kopi Susu Gula Aren','Espresso pilihan dengan susu segar dan gula aren asli yang legit, menghadirkan manis karamel khas Nusantara. Disajikan dingin.','fnb','Kopi','fnb','gelas',25000.00,'layanan/REK02.png',1,0,1,'2026-08-01 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (3,'REK03','Matcha Ice','Matcha Jepang yang lembut berlapis susu segar di atas es, segar dengan sentuhan pahit-manis yang menenangkan.','fnb','Non Kopi','fnb','gelas',25000.00,'layanan/REK03.png',1,0,1,'2026-08-01 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (4,'JUS01','Jus Mangga','Mangga harum matang pohon diblender kental bersama es, manis alami dan menyegarkan.','fnb','Jus Buah','fnb','gelas',20000.00,'layanan/JUS01.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (5,'JUS02','Jus Alpukat','Alpukat mentega yang creamy diblender bersama susu kental manis dan siraman cokelat.','fnb','Jus Buah','fnb','gelas',20000.00,'layanan/JUS02.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (6,'JUS03','Jus Jeruk','Perasan jeruk segar yang manis-asam, kaya vitamin C, disajikan dingin dengan es.','fnb','Jus Buah','fnb','gelas',20000.00,'layanan/JUS03.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (7,'JUS04','Jus Naga','Buah naga merah yang ranum, berwarna memikat dengan rasa manis lembut yang menyegarkan.','fnb','Jus Buah','fnb','gelas',20000.00,'layanan/JUS04.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (8,'JUS05','Jus Leci','Buah leci pilihan yang wangi dan manis, diblender halus bersama es.','fnb','Jus Buah','fnb','gelas',20000.00,'layanan/JUS05.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (9,'JUS06','Jus Nanas','Nanas madu yang segar dengan perpaduan manis dan asam yang cerah.','fnb','Jus Buah','fnb','gelas',20000.00,'layanan/JUS06.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (10,'JUS07','Jus Apel','Apel segar yang renyah diolah menjadi jus manis lembut dengan aroma buah yang bersih.','fnb','Jus Buah','fnb','gelas',20000.00,'layanan/JUS07.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (11,'JUS08','Jus Melon','Melon matang yang wangi, manis ringan dan sangat menyegarkan di siang hari.','fnb','Jus Buah','fnb','gelas',20000.00,'layanan/JUS08.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (12,'JUS09','Jus Sirsak','Sirsak berdaging lembut dengan rasa manis-asam yang khas, diblender kental bersama es.','fnb','Jus Buah','fnb','gelas',20000.00,'layanan/JUS09.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (13,'JUS10','Jus Markisa','Markisa harum dengan rasa asam-manis yang tropis dan berbiji renyah, disajikan dingin.','fnb','Jus Buah','fnb','gelas',20000.00,'layanan/JUS10.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (14,'TEH01','Teh Tawar','Seduhan teh melati tanpa gula, ringan dan menenangkan. Tersedia panas atau dingin.','fnb','Teh','fnb','gelas',8000.00,'layanan/TEH01.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (15,'TEH02','Teh Manis','Teh melati klasik dengan manis yang pas. Tersedia panas atau dingin.','fnb','Teh','fnb','gelas',10000.00,'layanan/TEH02.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (16,'TEH03','Teh Rimpang','Teh berempah dengan jahe, serai, dan rempah rimpang pilihan yang menghangatkan. Tersedia panas atau dingin.','fnb','Teh','fnb','gelas',15000.00,'layanan/TEH03.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (17,'TEH04','Teh Tarik','Teh hitam pekat dan susu kental manis yang ditarik hingga berbuih lembut. Tersedia panas atau dingin.','fnb','Teh','fnb','gelas',18000.00,'layanan/TEH04.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (18,'TEH05','Lemon Tea','Teh segar dengan perasan lemon yang cerah dan sedikit manis. Tersedia panas atau dingin.','fnb','Teh','fnb','gelas',18000.00,'layanan/TEH05.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (19,'TEH06','Lychee Tea','Teh harum berpadu sirup dan buah leci yang manis wangi. Tersedia panas atau dingin.','fnb','Teh','fnb','gelas',18000.00,'layanan/TEH06.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (20,'TEH07','Thai Tea','Teh Thailand beraroma khas dengan susu yang creamy dan manis legit. Tersedia panas atau dingin.','fnb','Teh','fnb','gelas',18000.00,'layanan/TEH07.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (21,'TEH08','Green Tea','Teh hijau dengan susu yang lembut, sedikit pahit dan menyegarkan. Tersedia panas atau dingin.','fnb','Teh','fnb','gelas',18000.00,'layanan/TEH08.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (22,'TEH09','Yuzu Tea','Teh berpadu sirup yuzu, jeruk Jepang beraroma wangi dengan rasa asam-manis yang elegan. Tersedia panas atau dingin.','fnb','Teh','fnb','gelas',20000.00,'layanan/TEH09.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (23,'KOP01','Kopi Tubruk / Hitam','Kopi bubuk pilihan diseduh tubruk ala tradisi, pekat dan beraroma kuat. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',15000.00,'layanan/KOP01.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (24,'KOP02','Kopi Susu','Kopi pekat berpadu susu segar yang lembut, seimbang dan nyaman dinikmati kapan saja. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',25000.00,'layanan/KOP02.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (25,'KOP03','Americano','Espresso yang dipadukan air, bersih dan tegas dengan aroma kopi yang utuh. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',20000.00,'layanan/KOP03.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (26,'KOP04','Cappuccino','Espresso dengan susu dan busa susu yang tebal, ditaburi bubuk cokelat. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',25000.00,'layanan/KOP04.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (27,'KOP05','Mochaccino','Perpaduan espresso, cokelat, dan susu yang lembut untuk pencinta kopi bernuansa manis. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',25000.00,'layanan/KOP05.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (28,'KOP06','Caramel Macchiato','Susu lembut berlapis espresso dan saus karamel yang manis. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',25000.00,'layanan/KOP06.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (29,'KOP07','Salted Caramel','Kopi susu dengan karamel bersentuhan garam laut, manis dan gurih yang seimbang. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',25000.00,'layanan/KOP07.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (30,'KOP08','Kopi Gula Aren','Kopi hitam dengan gula aren asli yang legit dan beraroma karamel. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',20000.00,'layanan/KOP08.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (31,'KOP09','Kopi Vanila','Kopi susu dengan sirup vanila yang harum dan manis lembut. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',25000.00,'layanan/KOP09.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (32,'KOP10','Kopi Ginseng','Kopi berpadu ekstrak ginseng yang menghangatkan dan memberi semangat. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',15000.00,'layanan/KOP10.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (33,'KOP11','Vietnam Drip','Kopi robusta diseduh perlahan dengan saringan phin di atas susu kental manis, khas Vietnam. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',28000.00,'layanan/KOP11.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (34,'KOP12','Kopi Milo','Kopi susu berpadu Milo cokelat malt yang manis dan creamy. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',25000.00,'layanan/KOP12.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (35,'KOP13','Black Bee Coffee','Kopi hitam berpadu madu murni, manis alami dengan aroma bunga yang lembut. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',23000.00,'layanan/KOP13.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (36,'KOP14','Coconut Coffee','Kopi dengan susu kelapa yang gurih dan creamy, nuansa tropis yang menyegarkan. Tersedia panas atau dingin.','fnb','Kopi','fnb','gelas',25000.00,'layanan/KOP14.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (37,'NCF01','Lemonade Ice','Perasan lemon segar dengan soda dan es, asam-manis yang cerah dan menyegarkan.','fnb','Non Kopi','fnb','gelas',25000.00,'layanan/NCF01.png',1,0,0,'2026-08-01 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (38,'NCF02','Ice Blue Mix Berry','Minuman biru memikat dengan campuran buah beri dan soda yang segar di atas es.','fnb','Non Kopi','fnb','gelas',25000.00,'layanan/NCF02.png',1,0,0,'2026-09-20 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (39,'NCF03','Mix Berry Milk Ice','Susu segar dingin berpadu saus campuran buah beri yang manis dan sedikit asam.','fnb','Non Kopi','fnb','gelas',25000.00,'layanan/NCF03.png',1,0,0,'2026-09-20 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (40,'NCF04','Korean Strawberry','Susu lembut di atas selai stroberi bertekstur ala Korea, manis segar dan cantik dipandang.','fnb','Non Kopi','fnb','gelas',25000.00,'layanan/NCF04.png',1,0,0,'2026-08-01 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (41,'NCF05','Milo Dino','Milo dingin dengan taburan bubuk Milo yang melimpah di atasnya, cokelat malt yang kaya.','fnb','Non Kopi','fnb','gelas',20000.00,'layanan/NCF05.png',1,0,0,'2026-08-01 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (42,'NCF06','Chocolate','Cokelat pekat dan susu yang lembut, manis dan menenangkan. Tersedia panas atau dingin.','fnb','Non Kopi','fnb','gelas',20000.00,'layanan/NCF06.png',1,0,0,'2026-08-01 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (43,'NCF07','Ovaltine','Ovaltine malt cokelat dengan susu yang creamy dan bergizi. Tersedia panas atau dingin.','fnb','Non Kopi','fnb','gelas',20000.00,'layanan/NCF07.png',1,0,0,'2026-08-01 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (44,'NCF08','Wedang Jahe','Jahe merah segar direbus bersama gula aren dan rempah, hangat dan menenangkan tubuh.','fnb','Non Kopi','fnb','gelas',20000.00,'layanan/NCF08.png',1,0,0,'2026-08-01 01:00:00','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (45,'IDM01','Indomie Kuah Kari Ayam','Indomie Kari Ayam berkuah kental beraroma kari yang hangat, disajikan dalam mangkuk.','fnb','Indomie','fnb','porsi',10000.00,'layanan/IDM01.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (46,'IDM02','Indomie Kuah Kaldu Ayam','Indomie Kaldu Ayam dengan kuah bening gurih yang ringan dan menghangatkan.','fnb','Indomie','fnb','porsi',10000.00,'layanan/IDM02.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (47,'IDM03','Indomie Kuah Soto','Indomie Soto dengan kuah kuning berempah dan aroma jeruk nipis yang segar.','fnb','Indomie','fnb','porsi',10000.00,'layanan/IDM03.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (48,'IDM04','Indomie Komplit Kuah','Indomie kuah disajikan lengkap (Mie + Telur + Sayur Sawi + Bakso), hangat dan mengenyangkan.','fnb','Indomie','fnb','porsi',25000.00,'layanan/IDM04.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (49,'IDM05','Indomie Goreng Biasa','Indomie Goreng original yang gurih dengan bawang goreng renyah, sederhana dan selalu dirindukan.','fnb','Indomie','fnb','porsi',10000.00,'layanan/IDM05.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (50,'IDM06','Indomie Goreng Jumbo','Indomie Goreng Jumbo dengan porsi mie lebih banyak untuk rasa lapar yang lebih besar.','fnb','Indomie','fnb','porsi',18000.00,'layanan/IDM06.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (51,'IDM07','Indomie Goreng Bangladesh','Indomie goreng dimasak ala Bangladesh bersama telur orak-arik, bawang, dan cabai, gurih pedas menggoda.','fnb','Indomie','fnb','porsi',15000.00,'layanan/IDM07.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (52,'IDM08','Indomie Goreng Komplit','Indomie goreng disajikan lengkap (Mie + Telur Ceplok + Sayur + Bakso + Timun & Tomat), puas dalam satu piring.','fnb','Indomie','fnb','porsi',25000.00,'layanan/IDM08.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (53,'IDM09','Mie Cup','Mie instan dalam cup yang praktis, tersedia varian kuah atau goreng.','fnb','Indomie','fnb','porsi',15000.00,'layanan/IDM09.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (54,'MKN01','Mie Kuah / Goreng','Mie telur dimasak dengan sayuran segar dan bumbu racikan dapur kami. Pilihan kuah hangat atau goreng.','fnb','Makanan Utama','fnb','porsi',40000.00,'layanan/MKN01.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (55,'MKN02','Bihun Kuah / Goreng','Bihun halus dimasak dengan sayuran segar dan bumbu racikan dapur kami. Pilihan kuah hangat atau goreng.','fnb','Makanan Utama','fnb','porsi',40000.00,'layanan/MKN02.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (56,'MKN03','Nasi Goreng Kampung','Nasi goreng bercita rasa rumahan dengan bumbu bawang dan cabai, telur, dan kerupuk.','fnb','Makanan Utama','fnb','porsi',35000.00,'layanan/MKN03.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (57,'MKN04','Nasi Goreng Spesial','Nasi goreng istimewa dengan telur, potongan ayam, dan pelengkap yang lebih lengkap.','fnb','Makanan Utama','fnb','porsi',40000.00,'layanan/MKN04.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (58,'MKN05','Nasi Goreng Sambal Roa','Nasi goreng dengan sambal roa khas Manado yang smoky dan pedas, berpadu telur dan kerupuk.','fnb','Makanan Utama','fnb','porsi',40000.00,'layanan/MKN05.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (59,'MKN06','Spaghetti Carbonara','Spaghetti berbalut saus krim keju yang lembut dengan potongan daging asap dan taburan keju.','fnb','Makanan Utama','fnb','porsi',40000.00,'layanan/MKN06.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (60,'MKN07','Spaghetti Bolognese','Spaghetti dengan saus tomat dan daging cincang yang kaya rasa, ditaburi keju.','fnb','Makanan Utama','fnb','porsi',40000.00,'layanan/MKN07.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (61,'MKN08','Udang Saos Goreng','Udang goreng berbalut saus pedas manis yang mengilap, disajikan dengan irisan jeruk nipis.','fnb','Makanan Utama','fnb','porsi',45000.00,'layanan/MKN08.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (62,'MKN09','Bakso Daging Kuah','Bakso daging sapi dalam kuah kaldu gurih, disajikan bersama mie, tahu, dan taburan bawang goreng.','fnb','Makanan Utama','fnb','porsi',25000.00,'layanan/MKN09.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (63,'MKN10','Chicken Kits Rice Bowl','Nasi hangat bertabur ayam crispy, saus mayones, jagung, dan telur orak-arik dalam satu mangkuk.','fnb','Makanan Utama','fnb','porsi',40000.00,'layanan/MKN10.png',1,0,0,'2026-09-20 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (64,'MKN11','Ikan Masak Palumara','Ikan segar dimasak kuah palumara khas Bugis-Makassar yang kuning, asam, dan segar. Harga menyesuaikan ukuran ikan, diisi staf saat memesan.','fnb','Makanan Utama','fnb','porsi',NULL,'layanan/MKN11.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (65,'MKN12','Ikan Goreng','Ikan segar goreng pilihan: Nila, Bandeng, Ekor Kuning, Baronang, atau Kakap Merah. Harga menyesuaikan ukuran ikan, diisi staf saat memesan.','fnb','Makanan Utama','fnb','porsi',NULL,'layanan/MKN12.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (66,'PKT01','Bandeng Goreng Paket Lengkap','Paket bandeng goreng yang lengkap dan mengenyangkan (Nasi + Ikan Bandeng + Sup + Lalapan + Sambal).','fnb','Paket','fnb','porsi',50000.00,'layanan/PKT01.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (67,'PKT02','Ayam Goreng Lalapan','Paket ayam goreng yang lengkap dan mengenyangkan (Nasi + Ayam Goreng + Lalapan + Sup + Sambal).','fnb','Paket','fnb','porsi',40000.00,'layanan/PKT02.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (68,'SYR01','Cah Kangkung','Kangkung segar ditumis cepat dengan bawang putih dan cabai, renyah dan harum.','fnb','Sayuran','fnb','porsi',25000.00,'layanan/SYR01.png',1,0,0,'2026-08-01 01:00:00','2026-10-26 12:23:42');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (69,'SYR02','Terong Goreng','Terong goreng yang lembut di dalam, disajikan bersama sambal.','fnb','Sayuran','fnb','porsi',25000.00,'layanan/SYR02.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (70,'SYR03','Tempe / Tahu','Tempe atau tahu goreng yang renyah di luar dan lembut di dalam, disajikan bersama sambal.','fnb','Sayuran','fnb','porsi',25000.00,'layanan/SYR03.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (71,'CML01','Kentang Goreng','Kentang goreng renyah keemasan, disajikan dengan saus tomat.','fnb','Camilan','fnb','porsi',25000.00,'layanan/CML01.png',1,0,1,'2026-08-01 01:00:00','2026-11-08 16:02:02');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (72,'CML02','Pisang Peppe','Pisang kepok goreng yang dipipihkan ala Makassar, disajikan dengan sambal khas.','fnb','Camilan','fnb','porsi',25000.00,'layanan/CML02.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (73,'CML03','Ubi Goreng','Ubi goreng tepung yang renyah dan manis alami, disajikan dengan sambal.','fnb','Camilan','fnb','porsi',25000.00,'layanan/CML03.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (74,'CML04','Pisang Goreng Palm Suiker','Pisang goreng hangat bertabur gula palem yang legit dan renyah.','fnb','Camilan','fnb','porsi',25000.00,'layanan/CML04.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (75,'CML05','Pisang Goreng Sambal','Pisang goreng hangat berpasangan sambal pedas khas Makassar, perpaduan manis dan pedas.','fnb','Camilan','fnb','porsi',25000.00,'layanan/CML05.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (76,'CML06','Sukun Goreng','Sukun goreng yang gurih dan renyah, disajikan dengan sambal.','fnb','Camilan','fnb','porsi',25000.00,'layanan/CML06.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (77,'CML07','Pisang Goreng Keju','Pisang goreng hangat bertabur keju parut yang melimpah dan susu kental manis.','fnb','Camilan','fnb','porsi',25000.00,'layanan/CML07.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (78,'CML08','Singkong Goreng','Singkong goreng merekah yang renyah di luar dan lembut di dalam, disajikan dengan sambal.','fnb','Camilan','fnb','porsi',25000.00,'layanan/CML08.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (79,'CML09','Pisang Goreng Original','Pisang goreng tepung renyah keemasan, sederhana dan selalu nikmat.','fnb','Camilan','fnb','porsi',20000.00,'layanan/CML09.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (80,'CML10','Roti Bakar','Roti bakar hangat dengan pilihan isian Cokelat, Stroberi, atau Keju.','fnb','Camilan','fnb','porsi',15000.00,'layanan/CML10.png',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (81,'TMB01','Nasi Putih','Satu porsi nasi putih pulen yang hangat.','fnb','Tambahan','fnb','porsi',7000.00,'layanan/TMB01.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (82,'TMB02','Telur Goreng','Telur ceplok dengan kuning telur yang lembut.','fnb','Tambahan','fnb','porsi',7000.00,'layanan/TMB02.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (83,'TMB03','Bakso (3 biji)','Tiga butir bakso daging sapi yang kenyal dan gurih.','fnb','Tambahan','fnb','porsi',7000.00,'layanan/TMB03.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (84,'TMB04','Sayuran','Satu porsi sayuran hijau segar rebus.','fnb','Tambahan','fnb','porsi',7000.00,'layanan/TMB04.jpg',1,0,0,'2026-08-01 01:00:00','2026-10-19 13:51:14');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (85,'SRP01','Sarapan Tambahan','Sarapan untuk satu orang tambahan, disajikan setiap pagi selama menginap.','fnb','Tambahan','fnb','porsi',80000.00,NULL,1,0,0,'2026-08-01 01:00:00','2026-10-20 01:41:00');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (86,'LDR01','Laundry Kiloan','Cuci dan setrika, minimal 2 kg, selesai 1x24 jam','laundry','Laundry','housekeeping','kg',15000.00,NULL,1,0,0,'2026-08-01 01:00:00','2026-10-11 15:03:36');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (87,'EXB01','Extra Bed','Kasur tambahan, maksimal 1 per kamar, sudah termasuk sarapan','amenity','Perlengkapan Kamar','housekeeping','malam',100000.00,NULL,1,0,0,'2026-08-01 01:00:00','2026-10-11 15:03:36');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (88,'NCF09','Sarabba','Minuman hangat khas Bugis-Makassar dari jahe, gula aren, santan, dan rempah, kental dan menghangatkan.','fnb','Non Kopi','fnb','gelas',20000.00,'layanan/NCF09.png',1,0,0,'2026-10-18 14:48:17','2026-11-08 04:27:49');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (89,'SYR04','Cah Sawi','Sawi hijau segar ditumis dengan bawang putih, ringan dan menyegarkan.','fnb','Sayuran','fnb','porsi',25000.00,'layanan/SYR04.jpg',1,0,0,'2026-10-26 12:23:42','2026-10-26 12:32:34');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (90,'SYR05','Cah Toge','Toge renyah ditumis cepat dengan bawang dan daun bawang, gurih dan segar.','fnb','Sayuran','fnb','porsi',25000.00,'layanan/SYR05.jpg',1,0,0,'2026-10-26 12:23:42','2026-10-26 12:32:34');
INSERT INTO `services` (`id`, `code`, `name`, `description`, `category`, `menu_group`, `department`, `unit`, `price`, `photo`, `is_active`, `is_sold_out`, `is_recommended`, `created_at`, `updated_at`) VALUES (91,'SYR06','Cah Buncis','Buncis muda ditumis dengan bawang putih, renyah dengan rasa gurih yang pas.','fnb','Sayuran','fnb','porsi',25000.00,'layanan/SYR06.jpg',1,0,0,'2026-10-26 12:23:42','2026-10-26 12:32:34');
INSERT INTO `cleaning_criteria` (`id`, `code`, `name`, `attribute_type`, `description`, `is_active`, `created_at`, `updated_at`) VALUES (1,'C1','Waktu menuju check-in tamu berikutnya','cost','Menit sampai jam check-in tamu berikutnya; tanpa kedatangan hari ini = 1440',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `cleaning_criteria` (`id`, `code`, `name`, `attribute_type`, `description`, `is_active`, `created_at`, `updated_at`) VALUES (2,'C2','Status kamar','benefit','Kosong kotor = 3, terisi kotor = 2',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `cleaning_criteria` (`id`, `code`, `name`, `attribute_type`, `description`, `is_active`, `created_at`, `updated_at`) VALUES (3,'C3','Durasi kamar sudah kotor','benefit','Menit sejak kamar menjadi kotor (rooms.dirty_since)',1,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `ahp_sessions` (`id`, `session_name`, `calculated_by`, `calculated_at`, `lambda_max`, `consistency_index`, `random_index`, `consistency_ratio`, `is_active`, `note`, `created_at`, `updated_at`) VALUES (1,'Bobot dari penelitian terdahulu',NULL,'2026-09-01 08:00:00',3.005395,0.002697,0.5800,0.004650,1,'Nilai perbandingan mengikuti jurnal acuan, diisi lewat seeder','2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `ahp_criteria_weights` (`id`, `ahp_session_id`, `criteria_id`, `weight`) VALUES (1,1,1,0.647947);
INSERT INTO `ahp_criteria_weights` (`id`, `ahp_session_id`, `criteria_id`, `weight`) VALUES (2,1,2,0.229871);
INSERT INTO `ahp_criteria_weights` (`id`, `ahp_session_id`, `criteria_id`, `weight`) VALUES (3,1,3,0.122182);
INSERT INTO `ahp_comparisons` (`id`, `ahp_session_id`, `criteria_row_id`, `criteria_column_id`, `comparison_value`) VALUES (1,1,1,2,3.000000);
INSERT INTO `ahp_comparisons` (`id`, `ahp_session_id`, `criteria_row_id`, `criteria_column_id`, `comparison_value`) VALUES (2,1,1,3,5.000000);
INSERT INTO `ahp_comparisons` (`id`, `ahp_session_id`, `criteria_row_id`, `criteria_column_id`, `comparison_value`) VALUES (3,1,2,3,2.000000);
INSERT INTO `maintenance_schedules` (`id`, `facility_id`, `area_label`, `interval_months`, `last_maintenance_date`, `next_due_date`, `vendor_name`, `is_active`, `note`, `created_at`, `updated_at`) VALUES (1,1,'Lantai 1',6,'2026-04-18','2026-10-18','CV Sejuk Abadi',1,'Cuci AC 16 kamar lantai 1','2026-10-11 15:03:36','2026-10-13 03:00:00');
INSERT INTO `maintenance_schedules` (`id`, `facility_id`, `area_label`, `interval_months`, `last_maintenance_date`, `next_due_date`, `vendor_name`, `is_active`, `note`, `created_at`, `updated_at`) VALUES (2,1,'Lantai 2',6,'2026-04-03','2026-10-03','CV Sejuk Abadi',1,'Lewat jatuh tempo','2026-10-11 15:03:36','2026-10-13 03:00:00');
INSERT INTO `maintenance_schedules` (`id`, `facility_id`, `area_label`, `interval_months`, `last_maintenance_date`, `next_due_date`, `vendor_name`, `is_active`, `note`, `created_at`, `updated_at`) VALUES (3,1,'Aula',3,'2026-09-23','2026-12-23','CV Sejuk Abadi',1,'Lewat jatuh tempo','2026-10-11 15:03:36','2026-09-23 08:00:00');
INSERT INTO `maintenance_schedules` (`id`, `facility_id`, `area_label`, `interval_months`, `last_maintenance_date`, `next_due_date`, `vendor_name`, `is_active`, `note`, `created_at`, `updated_at`) VALUES (4,2,'Lantai 1',12,'2026-01-10','2027-01-10',NULL,1,NULL,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `maintenance_schedules` (`id`, `facility_id`, `area_label`, `interval_months`, `last_maintenance_date`, `next_due_date`, `vendor_name`, `is_active`, `note`, `created_at`, `updated_at`) VALUES (5,2,'Lantai 2',12,'2026-01-12','2027-01-12',NULL,1,NULL,'2026-10-11 15:03:36','2026-10-11 15:03:36');
INSERT INTO `maintenance_schedules` (`id`, `facility_id`, `area_label`, `interval_months`, `last_maintenance_date`, `next_due_date`, `vendor_name`, `is_active`, `note`, `created_at`, `updated_at`) VALUES (6,4,'Lantai 1',12,'2026-02-01','2027-02-01',NULL,1,'Pemeriksaan router','2026-10-11 15:03:36','2026-10-11 15:03:36');

-- Pengaturan yang belum ada di ta_3 (kode memakai nilai bawaan yang sama bila barisnya belum ada)
INSERT IGNORE INTO `settings` (`setting_key`, `value`, `type`, `description`) VALUES
    ('early_check_in_from', '06:00', 'time', 'Jam mulai early check-in, hanya untuk kamar berstatus Siap'),
    ('payment_methods_enabled', 'qris,gopay,shopeepay,bca_va,bni_va,bri_va,echannel,permata_va,indomaret,alfamart,credit_card,debit_card', 'string', 'Metode pembayaran online yang aktif (kode Midtrans, dipisah koma)'),
    ('reschedule_min_days', '1', 'integer', 'Ubah tanggal oleh tamu paling lambat N hari sebelum kedatangan, pukul jam check-in'),
    ('reschedule_max_days', '30', 'integer', 'Tanggal masuk baru saat ubah tanggal paling lambat N hari setelah tanggal masuk awal'),
    ('hotel_address', 'Jln. Soekarno Hatta No. 17, Malili, Luwu Timur, Sulawesi Selatan', 'string', 'Alamat lengkap wisma di email dan nota'),
    ('hotel_phone', '0822-9222-4111', 'string', 'Telepon/WhatsApp resepsionis di email'),
    ('maps_url', 'https://maps.app.goo.gl/1zgjjPLge9yRiE4Y6', 'string', 'Tautan Google Maps; kosong = tombol Petunjuk arah disembunyikan');

SET FOREIGN_KEY_CHECKS = 1;
