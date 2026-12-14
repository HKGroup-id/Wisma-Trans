<?php

namespace App\Services\Laporan;

/**
 * Kalimat tujuan halaman Laporan (hanya tampilan web): satu baris di bawah judul grafik dan tabel; pada kartu ringkas lewat ikon (i).
 * Grafik pertumbuhan dicocokkan lewat kunci; grafik batang, tabel, dan kartu lewat awalan judul (judul dinamis,
 * misalnya "Okupansi per hari"). Data dan perhitungan grafik tidak disentuh.
 */
class TujuanGrafik
{
    private const LAKU_HILANG = 'Menunjukkan penjualan yang hilang dan penyebabnya.';

    private const TAMU_KEMBALI = 'Melihat apakah wisma berhasil menarik tamu baru dan membuat tamu kembali.';

    private const B2B = 'Melihat seberapa besar ketergantungan wisma pada instansi.';

    private const B2B_MALAM = 'Melihat seberapa besar ketergantungan wisma pada instansi, diukur dari kamar yang benar-benar terpakai.';

    private const OKUPANSI = 'Melihat seberapa penuh wisma dan hari ramai atau sepi untuk mengatur harga dan jadwal staf.';

    private const MERATA = 'Memeriksa apakah tugas pembersihan terbagi merata (hasil pembagian Greedy).';

    private const TERATAS = 'Pelanggan dengan nilai transaksi terbesar untuk prioritas pelayanan.';

    private const KATEGORI = 'Menunjukkan sumber pendapatan terbesar: kamar, makanan, laundry, atau aula.';

    /** Grafik pertumbuhan (GrafikPertumbuhan), kunci => tujuan. */
    public const PERTUMBUHAN = [
        'keuangan-kategori' => self::KATEGORI,
        'hunian-okupansi' => self::OKUPANSI,
        'pelanggan-kunjungan' => self::TAMU_KEMBALI,
        'pelanggan-segmen' => self::B2B_MALAM,
        'layanan-pesanan' => 'Melihat volume kerja dapur dan laundry untuk mengatur jadwal staf.',
    ];

    /** Grafik batang, tabel, dan kartu ringkas: awalan judul => tujuan (dicocokkan berurutan, yang lebih panjang dulu). */
    public const JUDUL = [
        // Grafik batang (di web hanya yang bertanda 'web') dan tabel
        'Beban housekeeping per staf' => 'Melihat apakah pembagian tugas otomatis (Greedy) membuat beban petugas merata.',
        'Pendapatan diakui per' => self::KATEGORI,
        'Kas masuk per metode' => 'Membandingkan pembayaran tunai dan non-tunai untuk mencocokkan kas harian.',
        'Kas masuk per kanal' => 'Membandingkan uang yang masuk lewat pembayaran online dan yang dicatat manual di wisma.',
        'Okupansi per' => self::OKUPANSI,
        'Rincian per tipe kamar' => 'Menunjukkan tipe kamar yang paling dan paling kurang laku.',
        'Pergerakan tamu dan penjualan hilang' => 'Check-in dan check-out kamar, serta penjualan yang hilang dan penyebabnya.',
        'Malam kamar B2B dan B2C' => self::B2B_MALAM,
        '10 pelanggan teratas' => self::TERATAS,
        '10 instansi teratas' => self::TERATAS,
        'Asal pemesanan' => 'Menunjukkan dari mana reservasi datang: online, instansi, atau datang langsung.',
        'Umur piutang instansi' => 'Tagihan instansi yang belum dibayar, dikelompokkan menurut lamanya.',
        'Kunjungan selesai' => 'Daftar tamu yang sudah check-out dalam periode ini, beserta kamar, lama menginap, nota, dan layanan yang dipakai.',
        'Rekap per' => 'Ringkasan kegiatan harian wisma dalam satu tabel untuk dicocokkan dengan grafik.',
        '5 menu terlaris' => 'Menu yang paling banyak dipesan untuk persiapan bahan.',
        'Pesanan F&B per jenis penyajian' => 'Menunjukkan cara tamu menikmati pesanan: diambil, makan di tempat, atau diantar ke kamar.',
        'Housekeeping per staf' => self::MERATA,
        'Biaya maintenance per fasilitas' => 'Jumlah kerusakan, lama penanganan, dan biayanya.',
        // Kartu ringkas
        'Kas masuk bersih' => 'Membandingkan pendapatan yang dihasilkan dengan uang yang benar-benar sudah diterima; selisihnya masih berupa piutang.',
        'RevPAR' => 'Pendapatan kamar dibagi semua kamar tersedia; menggabungkan tingkat hunian dan harga dalam satu angka.',
        'ADR' => 'Harga rata-rata kamar yang berhasil dijual, termasuk dampak potongan harga instansi.',
        'Pendapatan layanan' => 'Pendapatan dari restoran, laundry, dan aula di luar kamar.',
        'Malam kamar hilang' => self::LAKU_HILANG,
        'Penjualan hilang' => self::LAKU_HILANG,
        'Tamu berulang' => 'Melihat apakah wisma berhasil membuat tamu kembali.',
        'Porsi instansi (B2B)' => 'Seberapa besar pendapatan kamar berasal dari instansi dibanding perorangan.',
        'Piutang instansi' => 'Tagihan instansi yang belum dibayar, dikelompokkan menurut lamanya.',
        'Pesanan layanan' => 'Kesibukan restoran dan laundry dalam periode ini.',
        'Kerusakan selesai' => 'Jumlah kerusakan, lama penanganan, dan biayanya.',
        'Tugas housekeeping selesai' => self::MERATA,
    ];

    public static function pertumbuhan(?string $kunci): ?string
    {
        return self::PERTUMBUHAN[$kunci] ?? null;
    }

    public static function judul(?string $judul): ?string
    {
        $judul = (string) $judul;
        foreach (self::JUDUL as $awalan => $tujuan) {
            if ($judul === $awalan || str_starts_with($judul, $awalan.' ') || str_starts_with($judul, $awalan.'(')) {
                return $tujuan;
            }
        }

        return null;
    }

    /** Tambahkan kunci 'tujuan' ke kartu, grafik, dan tabel dokumen laporan. */
    public static function lengkapi(array $d): array
    {
        foreach (['ringkasan' => 'label', 'grafik' => 'judul', 'tabel' => 'judul'] as $bagian => $kolom) {
            $d[$bagian] = array_map(fn ($x) => [...$x, 'tujuan' => self::judul($x[$kolom] ?? null)], $d[$bagian] ?? []);
        }

        return $d;
    }

    /** @param  list<array>  $grafik */
    public static function lengkapiPertumbuhan(array $grafik): array
    {
        return array_map(fn ($g) => [...$g, 'tujuan' => self::pertumbuhan($g['kunci'] ?? null)], $grafik);
    }
}
