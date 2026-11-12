-- Batas pembatalan dengan pengembalian uang muka menjadi H-1 pukul jam check-in (BAB 3.1.2, BPMN 4.2.2),
-- sama dengan batas ubah tanggal. Batasnya = (tanggal masuk - (cancellation_min_days + 1) hari) pukul jam check-in,
-- jadi nilai 0 berarti H-1. Hanya mengubah/menambah baris data (tanpa mengubah struktur). Aman dijalankan ulang.
INSERT IGNORE INTO settings (setting_key, value, type, description) VALUES
    ('cancellation_min_days', '0', 'integer', 'Batal dengan pengembalian uang muka paling lambat (tanggal masuk - N - 1 hari) pukul jam check-in');
UPDATE settings SET value = '0' WHERE setting_key = 'cancellation_min_days';
