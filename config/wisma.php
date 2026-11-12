<?php

/*
 * Identitas Wisma Trans yang tampil di halaman tamu, email, nota PDF, dan pesan yang dibagikan.
 */
return [
    'nama' => 'Wisma Trans',
    'telepon' => '0822-9222-4111',
    'whatsapp' => '6282292224111',
    'email' => 'wismatrans@gmail.com',
    'alamat' => ['Jln. Soekarno Hatta No. 17', 'Malili, Luwu Timur', 'Sulawesi Selatan'],
    // Petunjuk arah (Google Maps); bisa diganti di Admin > Pengaturan (maps_url)
    'maps' => 'https://maps.app.goo.gl/1zgjjPLge9yRiE4Y6',
    // Formulir publik yang dikirim lebih cepat dari ini (detik sejak dibuka) dianggap bot (App\Support\Jebakan)
    'isi_minimal_detik' => (int) env('WISMA_ISI_MINIMAL_DETIK', 3),
    // WhatsApp/email/PDF setelah respons dikirim lewat proses PHP terpisah bila server tidak punya fastcgi_finish_request
    // (php artisan serve, Apache XAMPP), supaya halaman tidak menunggu pengiriman (App\Support\KirimLatar)
    'kirim_latar' => (bool) env('WISMA_KIRIM_LATAR', true),
    // Mesin EDC di meja resepsionis: pilihan "Mesin EDC" pada pembayaran kartu debit/kredit (App\Services\Keuangan\DetailBayar)
    'mesin_edc' => ['BCA', 'Mandiri', 'BRI', 'BNI'],
    // Saran isian "Bank pengirim" pada pembayaran transfer (boleh diketik bank lain)
    'bank_pengirim' => ['BCA', 'Mandiri', 'BRI', 'BNI', 'BSI', 'BTN', 'CIMB Niaga', 'Permata', 'Danamon', 'Bank Sulselbar'],
];
