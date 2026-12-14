-- =====================================================================================================
-- SIM Wisma Trans: perbaikan λ maks AHP dan batas beban staf housekeeping (7 Des 2026)
-- =====================================================================================================
-- Untuk database yang SUDAH BERISI (misalnya ta_3). Dijalankan manual, satu kali (phpMyAdmin atau
-- mysql -u root ta_3 < database/sql/2026-12-07-perbaikan-lambda-dan-batas-beban.sql).
-- Database baru dari struktur-dan-data-tetap.sql sudah memakai nilai ini, jadi file ini tidak perlu.
--
-- 1. λ maks = Σ (jumlah kolom × bobot) untuk matriks [[1, 3, 5], [1/3, 1, 2], [1/5, 1/2, 1]]:
--    λ maks 3,005395, CI 0,002697, CR 0,004650. Bobot di ahp_criteria_weights tidak berubah
--    (0,647947 / 0,229871 / 0,122182).
-- 2. Batas beban yang disepakati: HK murni 10 poin, multi-role 5 poin (sebelumnya 4 dan 2).
-- =====================================================================================================

UPDATE ahp_sessions SET lambda_max = 3.005395, consistency_index = 0.002697, consistency_ratio = 0.004650 WHERE id = 1;
UPDATE settings SET value = '10' WHERE setting_key = 'hk_max_workload';
UPDATE settings SET value = '5' WHERE setting_key = 'hk_max_workload_multirole';
