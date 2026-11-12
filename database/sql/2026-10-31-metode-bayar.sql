-- Metode pembayaran online yang aktif (Admin > Pengaturan > Pembayaran online): kode metode Midtrans dipisah koma.
-- Bawaan: QRIS, GoPay, ShopeePay, VA BCA/BNI/BRI/Mandiri/Permata, Indomaret, Alfamart, Kartu kredit, Kartu debit.
-- Aktifkan metode lain hanya bila sudah aktif di dashboard Midtrans.
-- Tanpa baris ini sistem memakai bawaan yang sama (PembayaranMidtrans::BAWAAN_AKTIF).
-- Hanya menambah baris data (tanpa mengubah struktur). Aman dijalankan ulang; nilai yang sudah diatur tidak ditimpa.
INSERT IGNORE INTO settings (setting_key, value, type, description) VALUES
    ('payment_methods_enabled', 'qris,gopay,shopeepay,bca_va,bni_va,bri_va,echannel,permata_va,indomaret,alfamart,credit_card,debit_card',
     'string', 'Metode pembayaran online yang aktif (kode Midtrans, dipisah koma)');
