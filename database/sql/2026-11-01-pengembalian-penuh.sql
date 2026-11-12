-- Kebijakan pengembalian uang muka: batal sebelum batas (H-1 pukul jam check-in) = dikembalikan penuh (100%);
-- setelah batas atau tidak datang = tidak dikembalikan. Nilai tetap bisa diubah di Admin > Pengaturan (0-100).
-- Hanya menambah/mengubah baris data (tanpa mengubah struktur). Aman dijalankan ulang.
INSERT IGNORE INTO settings (setting_key, value, type, description) VALUES
    ('cancellation_refund_percent', '100', 'integer', 'Persentase uang muka yang dikembalikan bila batal sebelum batas pembatalan');
UPDATE settings SET value = '100' WHERE setting_key = 'cancellation_refund_percent';
