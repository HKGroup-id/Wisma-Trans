<?php

namespace App\Services\Keuangan;

use App\Contracts\BayarOnline;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ServiceOrder;
use App\Models\Setting;
use App\Models\User;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\ReservasiService;
use App\Support\KirimNanti;
use App\Support\KunciAksi;
use App\Support\Nomor;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Midtrans\Config;
use Midtrans\CoreApi;
use Midtrans\Snap;
use Midtrans\Transaction;
use RuntimeException;
use Throwable;

/**
 * Pembayaran online lewat Midtrans: pesanan makanan dan laundry (lunas) serta uang muka reservasi kamar.
 * Tamu memilih metode di halaman pesanan. Metode Core API (QRIS, GoPay, ShopeePay, virtual account utama, gerai ritel)
 * ditampilkan dengan tampilan Wisma Trans sendiri; metode lain dibayar di jendela Snap Midtrans (tokenSnap).
 *
 * Setiap percobaan bayar memakai order_id Midtrans sendiri, misalnya WT-ORD202609-0132-K3J9 atau
 * WT-RSV0016-DP-K3J9, karena order_id yang sudah dipakai tidak dapat dipakai lagi. Semua percobaan berakhir
 * pada batas bayar yang sama. Status diterapkan dari notifikasi Midtrans maupun dari pengecekan langsung,
 * dan aman diterapkan berulang kali.
 *
 * Sumber kebenaran percobaan bayar adalah tabel payments: setiap tagihan yang berhasil dibuat langsung dicatat sebagai
 * pembayaran online berstatus pending (satu baris per midtrans_order_id, invoice_id = nota yang dibayar). Cache
 * (tagihan aktif, daftar percobaan, jumlah per order_id) hanya percepatan; bila cache terhapus, sinkronkan(), terapkan(),
 * dan perintah midtrans:sinkron tetap menemukan percobaan dari payments. Percobaan yang diakhiri (ganti metode,
 * dibatalkan, kedaluwarsa) ditandai expired.
 */
class PembayaranMidtrans
{
    /** Penanda pada pembayaran asal yang membuat kelebihan bayar (bayar ganda, pesanan batal, QR lama). */
    public const CATATAN_PERLU_REFUND = 'Pembayaran ganda/pesanan batal, perlu pengembalian dana';

    /** Jumlah pengembalian dana yang masih menunggu (refund pending), sebatas nota yang boleh dilihat $user. */
    public static function jumlahPerluRefund(?User $user = null): int
    {
        return Payment::where('transaction_type', 'refund')->where('status', 'pending')
            ->when($user, fn ($q) => $q->whereHas('invoice', fn ($n) => $n->terlihatOleh($user)))->count();
    }

    /**
     * Metode yang ditawarkan: [nama lengkap (label pembayaran), petunjuk satu baris, nama pendek di ubin].
     * Kunci = kode metode di sistem dan di Midtrans (enabled_payments untuk Snap; Kartu kredit dan Kartu debit
     * sama-sama credit_card di Midtrans, lihat SNAP). Urutan mengikuti halaman metode pembayaran Midtrans.
     */
    public const METODE = [
        'qris' => ['QRIS', 'Scan dengan aplikasi e-wallet atau m-banking mana pun.', 'QRIS'],
        'gopay' => ['GoPay', 'Di HP aplikasi GoPay terbuka untuk konfirmasi; di komputer, scan kode QR.', 'GoPay'],
        'shopeepay' => ['ShopeePay', 'Aplikasi ShopeePay terbuka untuk konfirmasi pembayaran.', 'ShopeePay'],
        'dana' => ['DANA', 'Popup Midtrans akan terbuka, lalu aplikasi DANA untuk konfirmasi.', 'DANA'],
        'google_pay' => ['Google Pay', 'Popup Midtrans akan terbuka untuk membayar dengan kartu yang tersimpan di Google Pay.', 'Google Pay'],
        'credit_card' => ['Kartu kredit', 'Popup Midtrans akan terbuka untuk mengisi data kartu dan OTP.', 'Kartu kredit'],
        'debit_card' => ['Kartu debit', 'Popup Midtrans akan terbuka untuk mengisi data kartu debit berlogo Visa/Mastercard dan OTP.', 'Kartu debit'],
        'bca_va' => ['BCA Virtual Account', 'Bayar lewat BCA mobile atau ATM BCA.', 'BCA'],
        'bni_va' => ['BNI Virtual Account', 'Bayar lewat BNI Mobile Banking atau ATM BNI.', 'BNI'],
        'bri_va' => ['BRI Virtual Account', 'Bayar lewat BRImo atau ATM BRI (BRIVA).', 'BRI'],
        'echannel' => ['Mandiri Bill Payment', "Bayar lewat Livin' by Mandiri atau ATM Mandiri.", 'Mandiri'],
        'permata_va' => ['Permata Virtual Account', 'Bayar lewat PermataMobile X atau ATM Permata.', 'Permata'],
        'cimb_va' => ['CIMB Niaga Virtual Account', 'Bayar lewat OCTO Mobile atau ATM CIMB Niaga.', 'CIMB Niaga'],
        'danamon_va' => ['Danamon Virtual Account', 'Bayar lewat D-Bank PRO atau ATM Danamon.', 'Danamon'],
        'bsi_va' => ['BSI Virtual Account', 'Bayar lewat BSI Mobile atau ATM BSI.', 'BSI'],
        'indomaret' => ['Indomaret', 'Bayar tunai di kasir Indomaret, atau lewat aplikasi i.saku.', 'Indomaret'],
        'alfamart' => ['Alfamart', 'Bayar tunai di kasir Alfamart, Alfamidi, atau Dan+Dan.', 'Alfamart'],
        'bca_klikpay' => ['BCA KlikPay', 'Popup Midtrans akan terbuka untuk masuk ke BCA KlikPay.', 'BCA KlikPay'],
        'bri_epay' => ['BRImo', 'Popup Midtrans akan terbuka untuk membayar lewat BRImo.', 'BRImo'],
        'cimb_clicks' => ['CIMB Clicks', 'Popup Midtrans akan terbuka untuk masuk ke CIMB Clicks.', 'CIMB Clicks'],
        'danamon_online' => ['Danamon Online Banking', 'Popup Midtrans akan terbuka untuk masuk ke Danamon Online Banking.', 'Danamon Online'],
        'uob_ezpay' => ['UOB EZPay', 'Popup Midtrans akan terbuka untuk masuk ke UOB EZPay.', 'UOB EZPay'],
        'akulaku' => ['Akulaku', 'Popup Midtrans akan terbuka untuk masuk ke Akulaku dan memilih tenor.', 'Akulaku'],
        'kredivo' => ['Kredivo', 'Popup Midtrans akan terbuka untuk masuk ke Kredivo dan memilih tenor.', 'Kredivo'],
    ];

    /** Label pembayaran lama yang metodenya sudah tidak ditawarkan (OVO, SeaBank, Bank lain). */
    public const LABEL_LAMA = ['ovo' => 'OVO', 'seabank_va' => 'SeaBank Virtual Account', 'other_va' => 'Virtual Account bank lain'];

    /** Gerai ritel (Midtrans cstore): kode bayar ditunjukkan ke kasir. */
    public const GERAI = ['indomaret', 'alfamart'];

    /** Dompet digital lewat Core API: tombol buka aplikasi (deeplink) di HP, kode QR di desktop. */
    public const DOMPET = ['gopay', 'shopeepay'];

    /** Virtual account lewat Core API: nomor tampil di halaman Wisma Trans. Nilai = kode bank di bank_transfer Midtrans. */
    public const VA = ['bca_va' => 'bca', 'bni_va' => 'bni', 'bri_va' => 'bri', 'echannel' => null, 'permata_va' => 'permata'];

    /** Metode yang dibayar di jendela Snap: kode enabled_payments Midtrans. */
    public const SNAP = [
        'dana' => 'dana', 'google_pay' => 'google_pay',
        'credit_card' => 'credit_card', 'debit_card' => 'credit_card',
        'cimb_va' => 'cimb_va', 'danamon_va' => 'danamon_va', 'bsi_va' => 'bsi_va',
        'bca_klikpay' => 'bca_klikpay', 'bri_epay' => 'bri_epay', 'cimb_clicks' => 'cimb_clicks', 'danamon_online' => 'danamon_online', 'uob_ezpay' => 'uob_ezpay',
        'akulaku' => 'akulaku', 'kredivo' => 'kredivo',
    ];

    /** Kelompok accordion pilihan metode: [judul, keterangan, kode metode]. Urutan tampil. */
    public const KELOMPOK = [
        'dompet' => ['E-wallet & QRIS', 'Scan QRIS atau langsung dari aplikasi e-wallet', ['qris', 'gopay', 'shopeepay', 'dana', 'google_pay']],
        'kartu' => ['Kartu kredit / debit', 'Visa, Mastercard, JCB, American Express · OTP dari bank', ['credit_card', 'debit_card']],
        'va' => ['Virtual account', 'Lewat m-banking, internet banking, atau ATM', ['bca_va', 'bni_va', 'bri_va', 'echannel', 'permata_va', 'cimb_va', 'danamon_va', 'bsi_va']],
        'gerai' => ['Bayar di gerai', 'Bayar tunai di kasir gerai terdekat', self::GERAI],
        'debit' => ['Direct debit', 'Bayar langsung dari rekening lewat internet banking', ['bca_klikpay', 'bri_epay', 'cimb_clicks', 'danamon_online', 'uob_ezpay']],
        'cicilan' => ['Cicilan tanpa kartu', 'Bayar nanti atau cicil tanpa kartu kredit', ['akulaku', 'kredivo']],
    ];

    /** Kelompok yang terbuka saat halaman dibuka bila belum ada pilihan. */
    public const KELOMPOK_AWAL = 'dompet';

    /** Metode yang langsung terpilih bila tamu belum punya pilihan (dan metode ini aktif). */
    public const METODE_BAWAAN = 'qris';

    /**
     * Logo di ubin (public/ds/img/bayar/{nama}.svg|png). Bawaan: logo bernama sama dengan kode metode. Direct debit
     * memakai logo banknya (Midtrans tidak menyediakan logo produk). LOGO_KECIL: logo kecil di bawah logo utama.
     */
    public const LOGO = [
        'credit_card' => ['visa', 'mastercard', 'jcb', 'amex'],
        'debit_card' => ['visa', 'mastercard'],
        'bca_klikpay' => ['bca_va'], 'bri_epay' => ['bri_va'], 'cimb_clicks' => ['cimb_va'], 'danamon_online' => ['danamon_va'],
    ];

    public const LOGO_KECIL = ['indomaret' => ['isaku'], 'alfamart' => ['alfamidi', 'dandan']];

    /** Logo di kepala kelompok; kelompok lain memakai logo utama tiap metode aktif. */
    public const LOGO_KELOMPOK = ['kartu' => ['visa', 'mastercard', 'jcb', 'amex']];

    /** Kelompok transfer bank menampilkan sekian ubin pertama; sisanya di balik tombol "Tampilkan bank lain". */
    public const VA_TAMPIL = 6;

    /**
     * payment_type Midtrans yang bisa dikembalikan lewat Transaction::refund (kartu kredit/debit dan Google Pay tercatat
     * credit_card). ShopeePay hanya bisa dikembalikan penuh. Metode lain (virtual account, gerai) lewat transfer manual.
     */
    public const BISA_REFUND = ['credit_card', 'gopay', 'shopeepay', 'qris', 'dana', 'ovo', 'kredivo', 'akulaku'];

    /** Kunci settings: kode metode yang aktif, dipisah koma (Admin › Pengaturan › Pembayaran online). */
    public const KUNCI_AKTIF = 'payment_methods_enabled';

    /** Metode aktif bila baris settings belum ada (database/sql/struktur-dan-data-tetap.sql). */
    public const BAWAAN_AKTIF = [
        'qris', 'gopay', 'shopeepay', 'bca_va', 'bni_va', 'bri_va', 'echannel', 'permata_va', 'indomaret', 'alfamart',
        'credit_card', 'debit_card',
    ];

    /**
     * Kode metode yang aktif, berurutan seperti METODE. Metode nonaktif tidak tampil dan ditolak di server.
     *
     * @return list<string>
     */
    public static function aktif(): array
    {
        $simpan = Setting::get(self::KUNCI_AKTIF);
        $kunci = $simpan === null ? self::BAWAAN_AKTIF : array_map('trim', explode(',', (string) $simpan));

        return array_values(array_intersect(array_keys(self::METODE), $kunci));
    }

    public const PESAN_NONAKTIF = 'Metode pembayaran ini tidak tersedia. Pilih metode lain.';

    /** Aturan validasi pilihan metode: hanya metode yang aktif di Pengaturan, tanpa $kecuali (misalnya GERAI untuk makanan). */
    public static function aturan(bool $wajib = true, array $kecuali = []): array
    {
        return [$wajib ? 'required' : 'nullable', Rule::in(array_values(array_diff(self::aktif(), $kecuali)))];
    }

    /**
     * Metode yang tidak ditawarkan untuk pesanan makanan: gerai ritel (Indomaret/Alfamart) mengharuskan tamu datang ke
     * kasir gerai, tidak sempat dalam batas bayar makanan (15 menit pesan sekarang, paling lama 60 menit pesan nanti).
     *
     * @return list<string>
     */
    public static function kecualiMakanan(): array
    {
        return self::GERAI;
    }

    /** "BCA Virtual Account", "Kartu debit", ... */
    public static function nama(string $metode): string
    {
        return self::METODE[$metode][0] ?? self::LABEL_LAMA[$metode] ?? $metode;
    }

    /** Jenis tampilan instruksi: qris, dompet (deeplink/QR), va, gerai, atau snap (tombol buka jendela Midtrans). */
    public static function jenis(string $metode): string
    {
        return match (true) {
            $metode === 'qris' => 'qris',
            in_array($metode, self::DOMPET, true) => 'dompet',
            in_array($metode, self::GERAI, true) => 'gerai',
            array_key_exists($metode, self::VA) => 'va',
            default => 'snap',
        };
    }

    /**
     * Kelompok metode untuk halaman tamu (komponen x-pilih-metode-bayar), hanya metode aktif; kelompok yang semua
     * metodenya nonaktif tidak ikut. $semuaMetode = true untuk halaman Pengaturan (semua metode, aktif atau tidak).
     *
     * @return list<array{kunci: string, judul: string, ket: string, logo: list<string>, metode: list<array{kunci: string,
     *     nama: string, pendek: string, ket: string, jenis: string, lencana: ?string, logo: list<string>, logoKecil: list<string>}>}>
     */
    public static function kelompokTampil(bool $semuaMetode = false, array $kecuali = []): array
    {
        $aktif = array_diff($semuaMetode ? array_keys(self::METODE) : self::aktif(), $kecuali);

        return collect(self::KELOMPOK)->map(function ($g, $kunci) use ($aktif) {
            $metode = collect($g[2])->intersect($aktif)->map(fn ($k) => [
                'kunci' => $k, 'nama' => self::METODE[$k][0], 'ket' => self::METODE[$k][1], 'pendek' => self::METODE[$k][2],
                'jenis' => self::jenis($k), 'lencana' => $k === 'qris' ? 'Paling cepat' : null,
                'logo' => array_map(self::logo(...), self::LOGO[$k] ?? [$k]),
                'logoKecil' => array_map(self::logo(...), self::LOGO_KECIL[$k] ?? []),
            ])->values()->all();

            return [
                'kunci' => $kunci, 'judul' => $g[0], 'ket' => self::keteranganKelompok($kunci, $metode) ?? $g[1], 'metode' => $metode,
                'logo' => isset(self::LOGO_KELOMPOK[$kunci]) ? array_map(self::logo(...), self::LOGO_KELOMPOK[$kunci]) : array_column(array_column($metode, 'logo'), 0),
            ];
        })->filter(fn ($g) => $g['metode'] !== [])->values()->all();
    }

    /**
     * Keterangan satu baris di kepala kelompok, disusun dari metode yang aktif: "QRIS, GoPay, ShopeePay",
     * "Transfer dari BCA, BNI, BRI, Mandiri, dan bank lain", "Tunai di Indomaret atau Alfamart". Null = keterangan bawaan.
     */
    private static function keteranganKelompok(string $kunci, array $metode): ?string
    {
        $nama = array_column($metode, 'pendek');
        $gabung = fn (array $n, string $akhir) => count($n) > 1 ? implode(', ', array_slice($n, 0, -1)).' '.$akhir.' '.end($n) : (string) ($n[0] ?? '');

        return match ($kunci) {
            'dompet' => implode(', ', $nama),
            'kartu' => 'Visa, Mastercard, JCB, Amex',
            'va' => 'Transfer dari '.(count($nama) > 4 ? implode(', ', array_slice($nama, 0, 4)).', dan bank lain' : $gabung($nama, 'atau')),
            'gerai' => 'Tunai di '.$gabung($nama, 'atau'),
            default => null,
        };
    }

    /** Logo metode atau jaringan kartu: public/ds/img/bayar/{nama}.svg, atau .png bila tidak ada SVG. */
    public static function logo(string $nama): string
    {
        static $berkas = [];
        $berkas[$nama] ??= is_file(public_path("ds/img/bayar/{$nama}.svg")) ? "{$nama}.svg" : "{$nama}.png";

        return asset('ds/img/bayar/'.$berkas[$nama]);
    }

    /** snap.js sesuai lingkungan (sandbox/produksi). */
    public static function urlSnapJs(): string
    {
        return config('services.midtrans.is_production') ? 'https://app.midtrans.com/snap/snap.js' : 'https://app.sandbox.midtrans.com/snap/snap.js';
    }

    /**
     * Kode metode (kunci METODE) dari status transaksi Midtrans, untuk label pembayaran lama yang belum menyimpan
     * pilihan tamu atau tercatat dengan "Semua metode Midtrans" (sudah tidak ditawarkan).
     */
    public static function kunciDariStatus(array $st): ?string
    {
        $tipe = (string) ($st['payment_type'] ?? '');
        $kunci = match ($tipe) {
            'qris', 'other_qris' => 'qris',
            'echannel' => 'echannel',
            'permata' => 'permata_va',
            'bank_transfer' => isset($st['permata_va_number']) ? 'permata_va'
                : (($bank = strtolower((string) (((array) ($st['va_numbers'][0] ?? []))['bank'] ?? ''))) !== '' ? $bank.'_va' : null),
            'cstore' => strtolower((string) ($st['store'] ?? '')),
            'credit_card' => ($st['card_type'] ?? '') === 'debit' ? 'debit_card' : 'credit_card',
            default => $tipe,
        };

        return $kunci !== null && (isset(self::METODE[$kunci]) || isset(self::LABEL_LAMA[$kunci])) ? $kunci : null;
    }

    public function __construct()
    {
        Config::$serverKey = (string) config('services.midtrans.server_key');
        Config::$clientKey = (string) config('services.midtrans.client_key');
        Config::$isProduction = (bool) config('services.midtrans.is_production');
        Config::$isSanitized = true;
        Config::$is3ds = true;
        // Batas waktu agar halaman tidak menggantung saat Midtrans lambat menjawab
        Config::$curlOptions = [CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 20, CURLOPT_HTTPHEADER => []];
    }

    public static function siap(): bool
    {
        return filled(config('services.midtrans.server_key')) && filled(config('services.midtrans.client_key'));
    }

    /**
     * Kunci cache per tagihan memakai token akses (acak), bukan id atau kode,
     * agar tidak tertukar dengan data lain yang kebetulan bernomor sama, misalnya di database salinan.
     */
    public static function kunci(BayarOnline $x, string $jenis): string
    {
        return "midtrans.{$jenis}.{$x->kunciBayar()}";
    }

    /** Tagihan yang sedang berjalan (nomor VA atau QR), atau null bila tamu belum memilih metode. */
    public function tagihanAktif(BayarOnline $x): ?array
    {
        return Cache::get(self::kunci($x, 'tagihan'));
    }

    /**
     * Buat tagihan untuk metode pilihan: Core API (nomor VA, QR, kode bayar, atau deeplink) atau token Snap.
     * Tagihan dengan metode yang sama dipakai ulang; memilih metode lain mengakhiri tagihan sebelumnya di Midtrans
     * (akhiriDiMidtrans) agar tamu tidak membayar dua kali.
     *
     * @return array{metode: string, order_id: string, jumlah: int, nomor: ?string, kode_perusahaan: ?string, qr: ?string, deeplink: ?string, snap_token: ?string}
     */
    public function buatTagihan(BayarOnline $x, string $metode): array
    {
        // Permintaan kembar untuk tagihan yang sama (klik ganda, dua tab) menunggu yang pertama lalu memakai ulang
        // tagihannya, jadi tidak ada dua order Midtrans pending untuk satu tagihan
        return KunciAksi::tunggu('midtrans-tagihan:'.$x->kunciBayar(), 60, fn () => $this->buatTagihanSekali($x, $metode), 30, 'metode');
    }

    private function buatTagihanSekali(BayarOnline $x, string $metode): array
    {
        $lama = $this->tagihanAktif($x);
        // Dipakai ulang hanya bila jumlahnya masih sama; sisa nota bisa berubah setelah pembayaran lain
        if ($lama && $lama['metode'] === $metode && $lama['jumlah'] === $x->jumlahBayar()) {
            return $lama;
        }

        if (array_key_exists($metode, self::SNAP)) {
            $tagihan = $this->tokenSnap($x, [self::SNAP[$metode]], $metode);
        } else {
            $idMidtrans = $x->awalanMidtrans().'-'.Str::upper(Str::random(4));
            $jumlah = $x->jumlahBayar();
            $kini = now();
            $hasil = $this->chargeDiMidtrans([
                ...$this->parameterMetode($metode, $x),
                'transaction_details' => ['order_id' => $idMidtrans, 'gross_amount' => $jumlah],
                'item_details' => $x->rincianBayar(),
                'customer_details' => $this->pelanggan($x),
                // Kedaluwarsa di Midtrans = batas bayar data ini (termasuk virtual account), jadi pembayaran setelah batas ditolak
                'custom_expiry' => ['order_time' => $kini->format('Y-m-d H:i:s O'), 'expiry_duration' => self::sisaMenit($x, $kini), 'unit' => 'minute'],
            ]);
            $tagihan = ['metode' => $metode, 'order_id' => $idMidtrans, 'jumlah' => $jumlah, ...self::bacaHasil($hasil), 'snap_token' => null];
            $this->catatPercobaan($x, $idMidtrans, $jumlah, $metode);
        }
        $idMidtrans = $tagihan['order_id'];
        Cache::put(self::kunci($x, 'tagihan'), $tagihan, $x->batasBayar());

        // Tagihan lama (dari cache maupun yang masih pending di payments) diakhiri agar tamu tidak membayar dua kali
        foreach ($this->percobaanMenunggu($x, $lama ? [$lama['order_id']] : []) as $idLama) {
            if ($idLama !== $idMidtrans) {
                $this->akhiri($idLama);
            }
        }

        return $tagihan;
    }

    /**
     * Token Snap untuk metode yang dibayar di jendela Midtrans; $enabled = [kode] metode itu (enabled_payments).
     * credit_card.secure selalu true (3DS; syarat Google Pay). Seperti Core API, percobaannya langsung dicatat sebagai pembayaran pending; pilihan tamu ($pilihan, misalnya
     * debit_card) disimpan di gateway_response dan catatan pembayaran.
     *
     * @return array{metode: string, order_id: string, jumlah: int, nomor: null, kode_perusahaan: null, qr: null, deeplink: null, snap_token: string}
     */
    public function tokenSnap(BayarOnline $x, array $enabled, string $pilihan): array
    {
        $idMidtrans = $x->awalanMidtrans().'-'.Str::upper(Str::random(4));
        $jumlah = $x->jumlahBayar();
        $kini = now();
        $token = $this->tokenDiMidtrans([
            'transaction_details' => ['order_id' => $idMidtrans, 'gross_amount' => $jumlah],
            'enabled_payments' => array_values($enabled),
            'credit_card' => ['secure' => true],
            'customer_details' => $this->pelanggan($x),
            'item_details' => $x->rincianBayar(),
            'expiry' => ['start_time' => $kini->format('Y-m-d H:i:s O'), 'unit' => 'minute', 'duration' => self::sisaMenit($x, $kini)],
        ]);
        $this->catatPercobaan($x, $idMidtrans, $jumlah, $pilihan);

        return ['metode' => $pilihan, 'order_id' => $idMidtrans, 'jumlah' => $jumlah, 'nomor' => null, 'kode_perusahaan' => null,
            'qr' => null, 'deeplink' => null, 'snap_token' => $token];
    }

    private function pelanggan(BayarOnline $x): array
    {
        $pembayar = $x->pembayar();

        return array_filter([
            'first_name' => Str::limit((string) $pembayar?->full_name, 50, ''),
            'phone' => $pembayar?->phone,
            'email' => $pembayar?->email,
        ]);
    }

    /**
     * Sisa menit dari $kini (waktu transaksi dibuat) sampai batas bayar, untuk masa berlaku transaksi di Midtrans.
     * Dibulatkan ke bawah (kelonggaran 5 detik untuk jam yang dibaca dua kali), jadi transaksi tidak berlaku melewati
     * batas; semua percobaan, termasuk setelah "Ganti metode", berakhir pada batas yang sama.
     */
    public static function sisaMenit(BayarOnline $x, ?CarbonInterface $kini = null): int
    {
        $detik = (int) ($kini ?? now())->diffInSeconds($x->batasBayar(), false);

        return max(1, intdiv(max(0, $detik) + 5, 60));
    }

    /** Kolom payments.method untuk metode pilihan tamu (nama lengkapnya dari Payment::labelMetode). */
    private static function kolomMetode(string $metode): string
    {
        return match (true) {
            $metode === 'qris', in_array($metode, [...self::DOMPET, 'dana'], true) => 'qris',
            in_array($metode, self::KELOMPOK['va'][2], true) => 'virtual_account',
            in_array($metode, self::GERAI, true) => 'retail_outlet',
            $metode === 'credit_card', $metode === 'google_pay' => 'credit_card',
            $metode === 'debit_card' => 'debit_card',
            default => 'bank_transfer',
        };
    }

    /**
     * Ingat setiap percobaan bayar beserta jumlahnya. Status dari Midtrans dicocokkan dengan jumlah percobaan itu,
     * bukan dengan sisa saat ini, karena sisa nota bisa berubah setelah tamu terlanjur membayar QR lama.
     */
    public function catatPercobaan(BayarOnline $x, string $idMidtrans, int $jumlah, ?string $metode = null): void
    {
        $sampai = $x->batasBayar()->copy()->addDays(2);
        Cache::put(self::kunci($x, 'percobaan'), array_values(array_unique([
            ...Cache::get(self::kunci($x, 'percobaan'), []), $idMidtrans,
        ])), $sampai);
        Cache::put(self::kunci($x, 'jumlah'), [...Cache::get(self::kunci($x, 'jumlah'), []), $idMidtrans => $jumlah], $sampai);

        // Catatan permanen: satu baris pending per order_id (dicari dulu, tidak dobel); yang sudah diproses tidak diubah
        DB::transaction(function () use ($x, $idMidtrans, $jumlah, $metode) {
            $bayar = Payment::where('midtrans_order_id', $idMidtrans)->lockForUpdate()->first();
            if ($bayar && $bayar->status !== 'pending') {
                return;
            }
            $nota = $x->notaBayar();
            $bayar ??= new Payment([
                'payment_code' => Nomor::pembayaran(),
                'transaction_type' => 'payment',
                'channel' => 'online',
                'midtrans_order_id' => $idMidtrans,
                // Tanpa nota untuk ditautkan: penanda pemiliknya disimpan di gateway_response sampai status Midtrans datang.
                // Pilihan tamu (kode METODE) ikut disimpan untuk label metode (Payment::labelMetode).
                'gateway_response' => json_encode(array_filter([
                    'untuk' => $nota ? null : $x->keteranganBayar(),
                    'pilihan' => $metode,
                    'store' => in_array($metode, self::GERAI, true) ? $metode : null,
                ])) ?: null,
                // Metode Snap: pilihan tamu juga tercatat di catatan pembayaran
                'note' => $metode !== null && array_key_exists($metode, self::SNAP) ? 'Dipilih tamu: '.self::nama($metode) : null,
            ]);
            $bayar->fill([
                'invoice_id' => $nota?->id,
                'payment_purpose' => self::tujuan($x, (float) $jumlah),
                'amount' => $jumlah,
                'method' => $metode === null ? ($bayar->method ?? 'bank_transfer') : self::kolomMetode($metode),
                'status' => 'pending',
            ]);
            $bayar->save();
        });
    }

    /**
     * order_id percobaan yang masih pending untuk tagihan ini: gabungan $tambahan (misalnya dari cache) dan payments online
     * berawalan order_id milik tagihan ini (WT-ORD202609-0132-…, WT-RSV0016-DP-…, WT-INV2026100012-…).
     *
     * @param  list<string>  $tambahan
     * @return list<string>
     */
    private function percobaanMenunggu(BayarOnline $x, array $tambahan = []): array
    {
        $tercatat = Payment::where('channel', 'online')->where('transaction_type', 'payment')->where('status', 'pending')
            ->where('midtrans_order_id', 'like', $x->awalanMidtrans().'-%')->orderBy('id')->pluck('midtrans_order_id')->all();

        return array_values(array_unique([...$tambahan, ...$tercatat]));
    }

    /** Akhiri tagihan yang sedang berjalan, misalnya saat reservasi dibatalkan sebelum dibayar. */
    public function akhiriTagihan(BayarOnline $x): void
    {
        $lama = $this->tagihanAktif($x);
        Cache::forget(self::kunci($x, 'tagihan'));
        foreach ($this->percobaanMenunggu($x, $lama ? [$lama['order_id']] : []) as $idMidtrans) {
            $this->akhiri($idMidtrans);
        }
    }

    /** Akhiri satu percobaan di Midtrans dan tandai expired di payments (pembayaran yang sudah berhasil tidak diubah). */
    private function akhiri(string $idMidtrans): void
    {
        try {
            $this->akhiriDiMidtrans($idMidtrans);
        } catch (Throwable $e) {
            Log::warning('Tagihan Midtrans lama gagal diakhiri', ['order_id' => $idMidtrans, 'pesan' => $e->getMessage()]);
        }
        Payment::where('midtrans_order_id', $idMidtrans)->where('status', 'pending')->update(['status' => 'expired']);
    }

    /** Panggilan Midtrans dipisah agar bisa diganti di tes (tes tidak pernah memanggil Midtrans sungguhan). */
    protected function akhiriDiMidtrans(string $idMidtrans): void
    {
        Transaction::expire($idMidtrans);
    }

    protected function chargeDiMidtrans(array $parameter): array
    {
        return (array) CoreApi::charge($parameter);
    }

    protected function statusDiMidtrans(string $idMidtrans): array
    {
        return (array) Transaction::status($idMidtrans);
    }

    protected function tokenDiMidtrans(array $parameter): string
    {
        return Snap::getSnapToken($parameter);
    }

    protected function refundDiMidtrans(string $idMidtrans, array $parameter): array
    {
        return (array) Transaction::refund($idMidtrans, $parameter);
    }

    /**
     * payment_type Midtrans sebuah pembayaran online: dari status Midtrans yang tersimpan, atau dari pilihan tamu
     * (Kartu kredit/debit dan Google Pay = credit_card).
     */
    public static function jenisBayar(Payment $bayar): ?string
    {
        $g = json_decode((string) $bayar->gateway_response, true) ?: [];
        if (! empty($g['payment_type'])) {
            return (string) $g['payment_type'];
        }

        return match ($pilihan = $g['pilihan'] ?? null) {
            null => null,
            'debit_card', 'google_pay' => 'credit_card',
            default => array_key_exists($pilihan, self::VA) ? 'bank_transfer' : (in_array($pilihan, self::GERAI, true) ? 'cstore' : $pilihan),
        };
    }

    /** Bisa dikembalikan otomatis: pembayaran online Midtrans yang berhasil, metodenya di BISA_REFUND; ShopeePay hanya penuh. */
    public function bisaRefundOtomatis(Payment $asal, float $jumlah): bool
    {
        $jenis = self::jenisBayar($asal);

        return self::siap() && $asal->channel === 'online' && $asal->status === 'success' && filled($asal->midtrans_order_id)
            && $jumlah > 0 && in_array($jenis, self::BISA_REFUND, true)
            && ($jenis !== 'shopeepay' || (int) round($jumlah) === (int) round((float) $asal->amount));
    }

    /**
     * Kembalikan dana lewat Midtrans (Transaction::refund). refund_key unik per percobaan. Melempar exception bila Midtrans
     * menolak; jawaban Midtrans dikembalikan bersama refund_key untuk dicatat.
     */
    public function refund(Payment $asal, float $jumlah, string $alasan): array
    {
        $parameter = [
            'refund_key' => 'RF-'.$asal->payment_code.'-'.Str::upper(Str::random(6)),
            'amount' => (int) round($jumlah),
            'reason' => Str::limit($alasan, 100, ''),
        ];
        $hasil = $this->refundDiMidtrans($asal->midtrans_order_id, $parameter);
        if (! in_array((string) ($hasil['status_code'] ?? ''), ['200', '201'], true)) {
            throw new RuntimeException('Refund Midtrans ditolak: '.($hasil['status_message'] ?? json_encode($hasil)));
        }

        return $hasil + ['refund_key' => $parameter['refund_key']];
    }

    private static function tujuan(BayarOnline $x, ?float $jumlah = null): string
    {
        return match (true) {
            $x instanceof Reservation => 'down_payment',
            // Nota aula: uang muka atau pelunasan menurut jadwal bayar (AulaService::tujuanBayar)
            $x instanceof Invoice && $x->invoice_type === 'hall' => PembayaranService::tujuan($x, $jumlah),
            $x instanceof Invoice => 'settlement',
            default => 'service',
        };
    }

    private function parameterMetode(string $metode, BayarOnline $x): array
    {
        // Setelah membayar di aplikasi GoPay/ShopeePay, tamu dikembalikan ke halaman pesanan atau reservasinya
        $kembali = method_exists($x, 'urlStatus') ? $x->urlStatus() : null;

        return match ($metode) {
            'qris' => ['payment_type' => 'qris', 'qris' => ['acquirer' => 'gopay']],
            'gopay' => ['payment_type' => 'gopay', ...($kembali ? ['gopay' => ['enable_callback' => true, 'callback_url' => $kembali]] : [])],
            'shopeepay' => ['payment_type' => 'shopeepay', ...($kembali ? ['shopeepay' => ['callback_url' => $kembali]] : [])],
            'echannel' => ['payment_type' => 'echannel', 'echannel' => ['bill_info1' => 'Pembayaran', 'bill_info2' => Str::limit($x->keteranganBayar(), 30, '')]],
            'indomaret' => ['payment_type' => 'cstore', 'cstore' => ['store' => 'indomaret', 'message' => Str::limit(config('wisma.nama'), 20, '')]],
            'alfamart' => ['payment_type' => 'cstore', 'cstore' => ['store' => 'alfamart',
                'alfamart_free_text_1' => Str::limit(config('wisma.nama').' '.Str::afterLast($x->keteranganBayar(), ' '), 40, '')]],
            default => ['payment_type' => 'bank_transfer', 'bank_transfer' => ['bank' => self::VA[$metode] ?? $metode]],
        };
    }

    /**
     * Ambil data bayar dari jawaban charge Midtrans: nomor VA, kode tagihan Mandiri, kode bayar gerai ritel,
     * gambar QR (QRIS, GoPay), dan tautan buka aplikasi (GoPay, ShopeePay).
     */
    private static function bacaHasil(array $h): array
    {
        $aksi = collect($h['actions'] ?? [])->map(fn ($a) => (array) $a);

        return [
            'nomor' => $h['bill_key'] ?? $h['permata_va_number'] ?? ((array) ($h['va_numbers'][0] ?? []))['va_number'] ?? $h['payment_code'] ?? null,
            'kode_perusahaan' => $h['biller_code'] ?? null,
            'qr' => $aksi->firstWhere('name', 'generate-qr-code')['url'] ?? null,
            'deeplink' => $aksi->firstWhere('name', 'deeplink-redirect')['url'] ?? null,
        ];
    }

    /**
     * Tanyakan status ke Midtrans untuk semua percobaan bayar (cadangan bila notifikasi tidak sampai).
     * order_id diambil dari cache (percepatan) digabung dengan payments online yang masih pending (sumber kebenaran).
     */
    public function sinkronkan(BayarOnline $x): void
    {
        if ($x->sudahDibayar() || ! self::siap()) {
            return;
        }

        foreach ($this->percobaanMenunggu($x, Cache::get(self::kunci($x, 'percobaan'), [])) as $idMidtrans) {
            $this->cekStatus($idMidtrans);
        }
    }

    /**
     * Perintah midtrans:sinkron: cek semua pembayaran online pending berumur kurang dari 2 hari ke Midtrans.
     * Hasilnya jumlah pembayaran yang statusnya berubah; 0 tanpa memanggil Midtrans bila kuncinya kosong.
     */
    public function sinkronSemua(): int
    {
        if (! self::siap()) {
            return 0;
        }
        $berubah = 0;
        $menunggu = Payment::where('channel', 'online')->where('transaction_type', 'payment')->where('status', 'pending')
            ->whereNotNull('midtrans_order_id')->where('created_at', '>=', now()->subDays(2))->orderBy('id')->pluck('midtrans_order_id');
        foreach ($menunggu as $idMidtrans) {
            $this->cekStatus($idMidtrans);
            if (Payment::where('midtrans_order_id', $idMidtrans)->value('status') !== 'pending') {
                $berubah++;
            }
        }

        return $berubah;
    }

    /** Jeda minimal antar-pengecekan status satu order_id ke Midtrans (polling cepat halaman bayar). */
    public const JEDA_CEK_DETIK = 2;

    private function cekStatus(string $idMidtrans): void
    {
        if (! Cache::add('midtrans.cek.'.$idMidtrans, true, self::JEDA_CEK_DETIK)) {
            return;
        }
        try {
            $this->terapkan($this->statusDiMidtrans($idMidtrans));
        } catch (Throwable $e) {
            // 404 = tamu belum memilih metode bayar; transaksinya belum ada di Midtrans
            if (! str_contains($e->getMessage(), '404')) {
                Log::warning('Cek status Midtrans gagal', ['order_id' => $idMidtrans, 'pesan' => $e->getMessage()]);
            }
        }
    }

    /** Terapkan status transaksi Midtrans ke pembayaran, nota, dan pesanan atau reservasinya. */
    public function terapkan(array $st): ?Model
    {
        $id = $st['order_id'] ?? '';
        $x = match (true) {
            (bool) preg_match('/^WT-ORD(\d{4})(\d{2})-(\d{4})-/', $id, $m) => ServiceOrder::with('invoice')->where('order_code', "ORD/{$m[1]}/{$m[2]}/{$m[3]}")->first(),
            (bool) preg_match('/^WT-RSV(\d{4,})-DP-/', $id, $m) => Reservation::with('stayInvoice')->where('reservation_code', 'RSV-'.$m[1])->first(),
            (bool) preg_match('/^WT-INV(\d{4})(\d{2})(\d{4})-/', $id, $m) => Invoice::where('invoice_number', "INV/{$m[1]}/{$m[2]}/{$m[3]}")->first(),
            default => null,
        };
        if (! $x || ! $x->notaBayar()) {
            return null;
        }
        // Jumlah harus sama dengan tagihan; transaksi yang jumlahnya lain bukan milik data ini. Dicocokkan dengan jumlah
        // percobaan yang tercatat untuk order_id itu (cache, lalu payments), karena sisa nota bisa sudah berubah.
        // Pesanan dan reservasi tanpa catatan memakai jumlah tagihannya sekarang.
        $tercatat = Cache::get(self::kunci($x, 'jumlah'), [])[$id] ?? Payment::where('midtrans_order_id', $id)->value('amount');
        $diharapkan = $tercatat !== null ? (int) round((float) $tercatat) : ($x instanceof Invoice ? null : $x->jumlahBayar());
        if ($diharapkan === null || (isset($st['gross_amount']) && (int) round((float) $st['gross_amount']) !== $diharapkan)) {
            Log::warning('Status Midtrans diabaikan: jumlah tidak sesuai tagihan', ['order_id' => $id, 'jumlah' => $st['gross_amount'], 'tagihan' => $x->jumlahBayar()]);

            return null;
        }

        // Berhasil: settlement, atau capture kartu yang lolos pemeriksaan fraud. Capture berstatus challenge tetap menunggu.
        $status = $st['transaction_status'] ?? '';
        $fraud = $st['fraud_status'] ?? 'accept';
        $hasil = match (true) {
            $status === 'settlement' || ($status === 'capture' && $fraud === 'accept') => 'success',
            in_array($status, ['pending', 'authorize'], true) || ($status === 'capture' && $fraud === 'challenge') => 'pending',
            $status === 'expire' => 'expired',
            default => 'failed',
        };

        $baruBerhasil = DB::transaction(function () use ($x, $st, $hasil, $status, $diharapkan) {
            $nota = $x->notaBayar();
            $bayar = Payment::where('midtrans_order_id', $st['order_id'])->lockForUpdate()->first();
            // Pembayaran yang sudah berhasil tidak diubah lagi oleh notifikasi yang datang terlambat
            if ($bayar?->status === 'success') {
                return false;
            }

            $bayar ??= new Payment([
                'payment_code' => Nomor::pembayaran(),
                'invoice_id' => $nota->id,
                'transaction_type' => 'payment',
                'payment_purpose' => self::tujuan($x, (float) ($st['gross_amount'] ?? $diharapkan)),
                'channel' => 'online',
                'midtrans_order_id' => $st['order_id'],
            ]);
            // Pilihan tamu saat membuat tagihan tetap disimpan untuk label metode
            $pilihan = (json_decode((string) $bayar->gateway_response, true) ?: [])['pilihan'] ?? null;
            $bayar->fill([
                'amount' => (float) ($st['gross_amount'] ?? $diharapkan),
                'method' => self::metode($st),
                'status' => $hasil,
                'midtrans_transaction_id' => $st['transaction_id'] ?? null,
                'gateway_response' => json_encode($pilihan ? $st + ['pilihan' => $pilihan] : $st),
                'paid_at' => $hasil === 'success' ? ($st['settlement_time'] ?? $st['transaction_time'] ?? now()) : null,
            ])->save();

            return match (true) {
                $x instanceof Reservation => $this->terapkanReservasi($x, $bayar, $hasil),
                $x instanceof Invoice => $this->terapkanNota($x, $bayar, $hasil),
                default => $this->terapkanPesanan($x, $bayar, $hasil, $status),
            };
        });

        // Dikirim setelah respons (halaman tamu langsung berganti); memuat ulang reservasi dari id saat dikirim
        // Penanda terkirim (cache 30 hari): notifikasi yang sama tidak dikirim dua kali walau statusnya diterapkan ulang
        if ($baruBerhasil && $x instanceof Reservation) {
            NotifikasiReservasi::setelahUangMuka($x->id);
        }
        // Pesanan makanan bayar sekarang yang baru lunas: bukti pembayaran ke pemesan (WhatsApp dan email), tepat sekali per
        // pesanan walau notifikasi webhook dan pemeriksaan status sama-sama memprosesnya. Lunas terlambat (pesanan sudah
        // batal) memakai alur bayarSetelahBatas dan tidak sampai di sini ($baruBerhasil false).
        if ($baruBerhasil && $x instanceof ServiceOrder && $x->jenisLayanan() === 'makanan'
            && Cache::add('terkirim:lunas-pesanan:'.$x->id, true, now()->addDays(30))) {
            $id = $x->id;
            KirimNanti::jalankan(static fn () => app(NotifikasiLayanan::class)->pesananLunas(ServiceOrder::findOrFail($id)), 'lunas-pesanan-'.$id);
        }
        // Laundry bayar sekarang yang baru lunas: "Pembayaran diterima, cucian sedang kami kerjakan" (sekali per pesanan)
        if ($baruBerhasil && $x instanceof ServiceOrder && $x->jenisLayanan() === 'laundry' && $x->invoice_id) {
            NotifikasiLayanan::laundryDibayar((int) $x->invoice_id);
        }
        // Pelunasan nota menginap lewat QRIS di meja check-out: dicatat di riwayat reservasi
        // QRIS meja untuk uang muka reservasi instansi yang menunggu uang muka (ReservasiService::uangMukaDiNota): konfirmasi
        if ($baruBerhasil && $x instanceof Invoice && $x->invoice_type === 'stay' && $x->reservation_id) {
            $bayar = Payment::where('midtrans_order_id', $st['order_id'])->first();
            $bayar?->payment_purpose === 'down_payment'
                ? NotifikasiReservasi::setelahUangMuka((int) $x->reservation_id)
                : $this->pelunasanDiterima($x, $bayar);
        }

        // Sewa aula dibayar online: uang muka diterima atau lunas ke penyewa
        if ($baruBerhasil && $x instanceof Invoice && $x->invoice_type === 'hall') {
            NotifikasiLayanan::aulaDibayar((int) $x->id);
        }

        return $x->fresh();
    }

    private function terapkanPesanan(ServiceOrder $order, Payment $bayar, string $hasil, string $status): bool
    {
        if ($hasil === 'success' && $order->batalKedaluwarsa()) {
            $this->bayarSetelahBatas($order, $bayar);

            return false;
        }
        if ($hasil === 'success') {
            // Sudah lunas lewat jalur lain (misalnya tunai di kasir) atau pesanan sudah batal: uang tetap tercatat masuk
            // (paid_amount bertambah, status nota batal tetap batal) dan kelebihannya masuk antrean pengembalian dana
            if ($order->invoice->status === 'paid' || $order->status === 'cancelled' || $order->invoice->status === 'cancelled') {
                $bayar->update(['note' => self::CATATAN_PERLU_REFUND]);
                $nota = $order->invoice;
                $nota->paid_amount = (float) $nota->paid_amount + (float) $bayar->amount;
                app(NotaService::class)->hitungUlang($nota);
                app(PembayaranService::class)->ajukanKelebihan($nota, ($order->status === 'cancelled' ? 'Pesanan batal ' : 'Pembayaran ganda ').$order->order_code.' lewat Midtrans', $bayar);
                Log::warning('Pembayaran Midtrans untuk pesanan yang sudah lunas atau batal', ['pesanan' => $order->order_code, 'order_id' => $bayar->midtrans_order_id]);

                return false;
            }
            $order->invoice->update(['paid_amount' => $order->invoice->total_amount, 'status' => 'paid']);

            return true;
        }
        if ($status === 'expire' && $order->status === 'pending' && ! $order->sudahDibayar() && $order->batasBayar()->subMinute()->isPast()) {
            // Waktu bayar habis: pesanan dibatalkan agar tidak masuk antrean dapur.
            // Tagihan yang diakhiri karena tamu ganti metode sebelum batas waktu tidak membatalkan pesanan.
            $order->update(['status' => 'cancelled']);
            $order->invoice->update(['status' => 'cancelled']);
            Cache::forget(self::kunci($order, 'tagihan'));
        }

        return false;
    }

    /**
     * Pembayaran berhasil untuk pesanan yang sudah dibatalkan karena lewat batas bayar: pesanan tidak diaktifkan lagi.
     * Uang dicatat masuk (paid_amount nota batal bertambah), lalu setelah transaksi basis data selesai dikembalikan lewat
     * PengembalianDana (otomatis lewat Midtrans bila metodenya mendukung, selain itu masuk antrean pengembalian), dan tamu
     * diberi tahu lewat WhatsApp/email. Kasir/F&B melihatnya sebagai toast denyut (Denyut::baru 'bayar-terlambat').
     */
    private function bayarSetelahBatas(ServiceOrder $order, Payment $bayar): void
    {
        $bayar->update(['note' => Payment::CATATAN_BAYAR_TERLAMBAT]);
        $nota = Invoice::whereKey($order->invoice_id)->lockForUpdate()->first();
        $nota->paid_amount = (float) $nota->paid_amount + (float) $bayar->amount;
        app(NotaService::class)->hitungUlang($nota);
        Cache::forget(self::kunci($order, 'tagihan'));
        Log::warning('Pembayaran Midtrans masuk setelah pesanan dibatalkan karena lewat batas bayar', [
            'pesanan' => $order->order_code, 'order_id' => $bayar->midtrans_order_id, 'batas' => $order->batasBayar()->toDateTimeString(),
        ]);

        $jumlah = (float) $bayar->amount;
        DB::afterCommit(function () use ($order, $nota, $bayar, $jumlah) {
            try {
                app(PengembalianDana::class)->kembalikan($nota->fresh(), $jumlah, 'Dibayar setelah batas waktu, pesanan '.$order->order_code.' dibatalkan',
                    $bayar->fresh(), 'Pesanan dibatalkan karena lewat batas bayar');
            } catch (Throwable $e) {
                Log::error('Pengembalian dana pembayaran terlambat gagal diajukan', ['pesanan' => $order->order_code, 'pesan' => $e->getMessage()]);
            }
            app(NotifikasiLayanan::class)->bayarTerlambat($order, $jumlah);
        });
    }

    /**
     * Pelunasan nota lewat QRIS di meja check-out. Uang yang benar-benar masuk selalu dicatat sebesar gross_amount;
     * bila membuat nota lebih bayar (misalnya QR lama dibayar setelah FO mencatat tunai), pembayaran ditandai
     * perlu pengembalian dana dan selisihnya tampil sebagai kelebihan bayar.
     */
    private function terapkanNota(Invoice $nota, Payment $bayar, string $hasil): bool
    {
        if ($hasil !== 'success') {
            return false;
        }
        $nota = Invoice::whereKey($nota->id)->lockForUpdate()->first();
        $sisa = app(PembayaranService::class)->sisaTagihan($nota);
        $nota->paid_amount = (float) $nota->paid_amount + (float) $bayar->amount;
        app(NotaService::class)->hitungUlang($nota);
        if ((float) $bayar->amount > $sisa || $nota->status === 'cancelled') {
            Log::warning('Pembayaran Midtrans membuat nota lebih bayar', ['nota' => $nota->invoice_number, 'order_id' => $bayar->midtrans_order_id]);
            $bayar->update(['note' => self::CATATAN_PERLU_REFUND]);
            app(PembayaranService::class)->ajukanKelebihan($nota, 'QRIS terbayar melebihi sisa nota '.$nota->invoice_number, $bayar);
        }
        app(ReservasiService::class)->uangMukaDiNota($nota, $bayar);
        Cache::forget(self::kunci($nota, 'tagihan'));

        return true;
    }

    /** Riwayat reservasi untuk pelunasan nota menginap lewat QRIS di meja check-out. */
    private function pelunasanDiterima(Invoice $nota, ?Payment $bayar): void
    {
        $r = Reservation::find($nota->reservation_id);
        if (! $r || ! $bayar) {
            return;
        }
        app(ReservasiService::class)->catat($r, $r->status, null,
            'Pelunasan Rp'.number_format((float) $bayar->amount, 0, ',', '.').' diterima lewat Midtrans ('.$bayar->labelMetode().')');
    }

    private function terapkanReservasi(Reservation $r, Payment $bayar, string $hasil): bool
    {
        if ($hasil !== 'success') {
            return false;
        }
        $nota = $r->notaBayar();
        $nota->paid_amount = (float) $nota->paid_amount + (float) $bayar->amount;
        app(NotaService::class)->hitungUlang($nota);
        Cache::forget(self::kunci($r, 'tagihan'));

        if ($r->status === 'pending_payment') {
            app(ReservasiService::class)->uangMukaDiterima($r, 'Uang muka diterima lewat Midtrans ('.$bayar->labelMetode().')');

            return true;
        }
        // Kekurangan uang muka setelah perubahan reservasi instansi (sudah terkonfirmasi, belum check-in)
        if ($r->status === 'confirmed' && ReservasiService::aturanInstansiBaru($r)) {
            $kurang = ReservasiService::kekuranganUangMuka($r);
            app(ReservasiService::class)->catat($r, $r->status, null, 'Kekurangan uang muka Rp'.number_format((float) $bayar->amount, 0, ',', '.')
                .' diterima lewat Midtrans ('.$bayar->labelMetode().')'.($kurang > 0 ? '; masih kurang Rp'.number_format($kurang, 0, ',', '.') : '; lunas'));

            return false;
        }
        // Dibayar setelah reservasi dibatalkan: uang tetap tercatat, resepsionis menindaklanjuti pengembaliannya
        app(ReservasiService::class)->catat($r, $r->status, null, 'Uang muka '.number_format((float) $bayar->amount, 0, ',', '.').' diterima setelah reservasi '.$r->label().'; perlu ditindaklanjuti');

        return false;
    }

    /** Kolom payments.method dari status Midtrans; internet banking dan paylater tercatat sebagai transfer bank. */
    private static function metode(array $st): string
    {
        return match ($st['payment_type'] ?? '') {
            'qris', 'gopay', 'shopeepay', 'other_qris', 'dana', 'ovo' => 'qris',
            'bank_transfer', 'echannel', 'permata', 'bca_va', 'bni_va', 'bri_va' => 'virtual_account',
            'credit_card' => ($st['card_type'] ?? '') === 'debit' ? 'debit_card' : 'credit_card',
            'cstore' => 'retail_outlet',
            default => 'bank_transfer',
        };
    }
}
