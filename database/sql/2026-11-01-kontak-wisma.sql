-- Kontak wisma untuk email ringkasan reservasi (Admin > Pengaturan > Kontak wisma): alamat lengkap,
-- telepon/WhatsApp resepsionis, dan tautan Google Maps untuk tombol "Petunjuk arah" (kosongkan untuk menyembunyikan tombol).
-- Hanya menambah baris data (tanpa mengubah struktur). Aman dijalankan ulang; nilai yang sudah diatur tidak ditimpa.
INSERT IGNORE INTO settings (setting_key, value, type, description) VALUES
    ('hotel_address', 'Jln. Soekarno Hatta No. 17, Malili, Luwu Timur, Sulawesi Selatan', 'string', 'Alamat lengkap wisma di email dan nota'),
    ('hotel_phone', '0822-9222-4111', 'string', 'Telepon/WhatsApp resepsionis di email'),
    ('maps_url', 'https://maps.app.goo.gl/1zgjjPLge9yRiE4Y6', 'string', 'Tautan Google Maps; kosong = tombol Petunjuk arah disembunyikan');
