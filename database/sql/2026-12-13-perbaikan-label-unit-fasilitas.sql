-- =====================================================================================================
-- Perbaikan label dan area unit fasilitas kamar (MariaDB 10.4), untuk database yang sudah berisi (ta_3)
-- Dijalankan manual di phpMyAdmin. Tidak mengubah struktur tabel dan tidak membuat jadwal baru.
--
-- Masalah: sebagian facility_units masih memakai nomor kamar lama dari sebelum penomoran ulang,
-- misalnya "AC 116" padahal room_id-nya kamar 302 (Lantai 3), dan area-nya masih Lantai 1/2.
-- Di data tetap: 21 label salah (113→117, 114→301, 116→302, 204→303, 211→304, 212→305, 213→306)
-- dan 18 unit kamar 301–306 yang area-nya bukan "Lantai 3".
--
-- Aturan: hanya unit dengan room_id terisi.
--   unit_label = nama depan label lama (AC / Kloset / Water Heater, dst.) + ' ' + rooms.room_number
--   area_label = 'Lantai ' + rooms.floor
-- Unit tanpa room_id (Aula, toilet umum, router) tidak diubah. Hanya baris yang memang berbeda.
-- Jadwal AC dan Kloset Lantai 3 ditambah Manager lewat halaman Jadwal Rutin.
--
-- Urutan pakai: backup C:\xampp\mysql\data → jalankan SELECT pemeriksa di bawah (hapus tanda komentar)
-- dan cek hasilnya → jalankan UPDATE.
-- =====================================================================================================

-- SELECT pemeriksa: unit yang akan berubah, dengan label/area lama dan baru.
-- SELECT fu.id, r.room_number AS kamar,
--        fu.unit_label AS label_lama,
--        CONCAT(TRIM(REGEXP_REPLACE(fu.unit_label, '[0-9]+$', '')), ' ', r.room_number) AS label_baru,
--        fu.area_label AS area_lama,
--        CONCAT('Lantai ', r.floor) AS area_baru
-- FROM facility_units fu
-- JOIN rooms r ON r.id = fu.room_id
-- WHERE fu.room_id IS NOT NULL
--   AND (fu.unit_label <> CONCAT(TRIM(REGEXP_REPLACE(fu.unit_label, '[0-9]+$', '')), ' ', r.room_number)
--        OR fu.area_label <> CONCAT('Lantai ', r.floor))
-- ORDER BY r.room_number, fu.id;

UPDATE facility_units fu
JOIN rooms r ON r.id = fu.room_id
SET fu.unit_label = CONCAT(TRIM(REGEXP_REPLACE(fu.unit_label, '[0-9]+$', '')), ' ', r.room_number),
    fu.area_label = CONCAT('Lantai ', r.floor)
WHERE fu.room_id IS NOT NULL
  AND (fu.unit_label <> CONCAT(TRIM(REGEXP_REPLACE(fu.unit_label, '[0-9]+$', '')), ' ', r.room_number)
       OR fu.area_label <> CONCAT('Lantai ', r.floor));
