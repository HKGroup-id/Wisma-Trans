-- Ubah tanggal reservasi oleh tamu, batasnya terpisah dari batas pembatalan.
-- reschedule_min_days: ubah tanggal paling lambat (tanggal masuk - N hari) pukul jam check-in (bawaan 1 = H-1).
-- reschedule_max_days: tanggal masuk baru paling lambat N hari setelah tanggal masuk semula (bawaan 30).
-- Hanya menambah baris data (tanpa mengubah struktur). Aman dijalankan ulang.
-- Nilainya bisa diubah dari halaman Pengaturan (kelompok "Ubah tanggal dan pembatalan"); bila baris ini belum ada,
-- aplikasi memakai nilai bawaan dan halaman Pengaturan membuat barisnya saat pertama disimpan.
INSERT IGNORE INTO settings (setting_key, value, type, description) VALUES
    ('reschedule_min_days', '1', 'integer', 'Ubah tanggal oleh tamu paling lambat N hari sebelum kedatangan, pukul jam check-in'),
    ('reschedule_max_days', '30', 'integer', 'Tanggal masuk baru saat ubah tanggal paling lambat N hari setelah tanggal masuk awal');
