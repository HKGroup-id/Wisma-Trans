-- Foto profil akun (tamu dan staf): nama berkas saja, berkasnya di storage/app/public/avatars (disk public).
-- Sudah dijalankan di ta_3. Aman dijalankan ulang (MariaDB: IF NOT EXISTS).
ALTER TABLE users ADD COLUMN IF NOT EXISTS photo VARCHAR(255) NULL AFTER email;
