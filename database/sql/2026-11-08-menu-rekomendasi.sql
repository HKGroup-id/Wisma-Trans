-- Menu rekomendasi chef (2026-11-08): "Rekomendasi" bukan lagi kelompok menu, melainkan penanda services.is_recommended
-- yang diatur Admin (Data Master > Layanan > Menu Rekomendasi). Kelompok "Non Kafein" diganti "Non Kopi".
-- Aman dijalankan ulang: kolom hanya ditambahkan bila belum ada, UPDATE hanya mengenai baris yang belum diubah.
-- Sudah dijalankan di ta_3 pada 2026-11-08 (cadangan tabel: storage/app/cadangan/ta_3-services-sebelum-rekomendasi-*.sql).

ALTER TABLE services ADD COLUMN IF NOT EXISTS is_recommended TINYINT(1) NOT NULL DEFAULT 0
    COMMENT '1 = rekomendasi chef (diatur Admin), tampil di bagian Rekomendasi Chef halaman Resto' AFTER is_sold_out;

UPDATE services SET menu_group = 'Non Kopi' WHERE menu_group = 'Non Kafein';

-- Menu kelompok Rekomendasi menjadi menu bertanda rekomendasi, lalu kembali ke kelompok aslinya
UPDATE services SET is_recommended = 1 WHERE menu_group = 'Rekomendasi';
UPDATE services SET menu_group = 'Kopi' WHERE menu_group = 'Rekomendasi' AND name IN ('Es Kopi Regal', 'Kopi Susu Gula Aren');
UPDATE services SET menu_group = 'Non Kopi' WHERE menu_group = 'Rekomendasi' AND name = 'Matcha Ice';
