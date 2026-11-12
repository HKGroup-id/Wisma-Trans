<?php

namespace App\Services\Notifikasi;

use App\Mail\RingkasanReservasi;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Notifications\PesanReservasi;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\PengembalianDana;
use App\Services\Keuangan\TagihanBulananService;
use App\Services\Layanan\JadwalResto;
use App\Services\Reservasi\BuktiInstansi;
use App\Services\Reservasi\DetailMenginap;
use App\Services\Reservasi\EmailRingkasan;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\PesanBagikan;
use App\Services\Reservasi\ReservasiService;
use App\Support\KirimNanti;
use App\Support\KontakWisma;
use App\Support\KunciAksi;
use App\Support\Pelanggan;
use App\Support\PesanWa;
use App\Support\TeksWa;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pemberitahuan reservasi ke tamu lewat WhatsApp dan email.
 * Dipanggil setelah transaksi basis data selesai; kegagalan kirim hanya dicatat di log.
 */
class NotifikasiReservasi
{
    public function __construct(private WhatsAppService $wa, private NotaPdf $notaPdf, private BuktiInstansi $bukti) {}

    private static function rp(float|int|string|null $n): string
    {
        return 'Rp'.number_format((float) $n, 0, ',', '.');
    }

    /** Teks konfirmasi reservasi online; dipakai juga untuk tombol kirim ulang lewat wa.me di panel staf. */
    public function teksDibuat(Reservation $r): string
    {
        $r->loadMissing('rooms.roomType', 'rooms.room', 'stayInvoice', 'customer');
        $nama = TeksWa::aman(Str::before($r->customer->full_name, ' '));

        return match ($r->status) {
            'pending_payment' => $this->teksMenungguBayar($r),
            // Belum disetujui: token belum ditampilkan (Reservation::tokenBolehTampil); tautan bertoken tetap berfungsi
            'waiting_approval' => "Halo {$nama}, pengajuan reservasi instansi {$r->reservation_code} sudah kami terima. "
                ."Manager kami memeriksa ketersediaan dan menghubungi Anda.\n\nCek status: {$r->urlStatus()}\nKode {$r->reservation_code}\n".EmailRingkasan::TEKS_AKSES_NANTI,
            default => "Halo {$nama}, reservasi Wisma Trans {$r->reservation_code}: {$r->label()}.\n"
                .($r->masuk() ? $r->masuk()->translatedFormat('j M Y').' – '.$r->keluar()->translatedFormat('j M Y')."\n" : '')
                ."\nCek pesanan: {$r->urlStatus()}\n"
                .($r->tokenBolehTampil() ? "Kode {$r->reservation_code}, token {$r->token()}\n".EmailRingkasan::TEKS_AKSES : "Kode {$r->reservation_code}\n".EmailRingkasan::TEKS_AKSES_NANTI),
        };
    }

    /**
     * WhatsApp reservasi online yang menunggu uang muka: kotak bayar (persen, nominal, batas, tautan bayar), *MENGINAP*,
     * *KAMAR (n)*, *PEMBAYARAN*, lalu kode reservasi (token baru dikirim setelah terkonfirmasi).
     */
    private function teksMenungguBayar(Reservation $r): string
    {
        $b = fn (string $t) => "*{$t}*";
        $total = (float) $r->stayInvoice?->total_amount;
        $dp = (float) $r->dp_amount_required;

        return implode("\n", [
            'Halo '.Str::before($r->customer->full_name, ' ').', reservasi '.$b($r->reservation_code).' sudah kami terima.',
            '',
            $b('SELESAIKAN PEMBAYARAN UANG MUKA'),
            'Uang muka '.ReservasiService::persenUangMuka().'%: '.$b(self::rp($dp)),
            'Bayar sebelum '.$b(ReservasiService::teksWaktu($r->dp_due_at)),
            'Bila lewat batas, reservasi dibatalkan otomatis.',
            '',
            'Bayar di sini:',
            $r->urlStatus(),
            '',
            ...PesanBagikan::bagianMenginap($r, $b, true),
            '',
            ...PesanBagikan::bagianKamar($r, $b),
            '',
            $b('PEMBAYARAN'),
            'Total menginap: '.self::rp($total),
            'Uang muka: '.self::rp($dp),
            'Sisa di resepsionis: '.self::rp(max(0, $total - $dp)),
            '',
            'Kode '.$b($r->reservation_code),
            EmailRingkasan::TEKS_AKSES_NANTI,
        ]);
    }

    /** "Kamar 111 · Deluxe Room · Twin Double, Kamar 112 · Deluxe Room · King Bed"; kamar tanpa nomor digabung per tipe ("2 Deluxe Room"). */
    public static function daftarKamar(Reservation $r): string
    {
        $r->loadMissing('rooms.roomType', 'rooms.room');
        $berlaku = $r->kamarBerlaku();

        return $berlaku->whereNotNull('room_id')->map->labelLengkap()
            ->concat($berlaku->whereNull('room_id')->countBy(fn ($k) => $k->roomType->name)->map(fn ($n, $t) => "{$n} {$t}")->values())
            ->join(', ');
    }

    /**
     * Reservasi dibuat: WhatsApp (teksDibuat) dan email ringkasan, yaitu "Selesaikan pembayaran uang muka" untuk reservasi
     * online (pending_payment) atau "Pengajuan … sedang kami periksa" untuk pengajuan instansi (waiting_approval).
     */
    public function dibuat(Reservation $r): void
    {
        $this->kirimWa($r, $this->teksDibuat($r));
        $this->kirimRingkasan($r, null, 'konfirmasi reservasi');
    }

    /** Keterangan tautan layanan tamu (panel sukses Check-in dan pesan WhatsApp selamat datang). */
    public const TEKS_TAUTAN_LAYANAN = 'Pesan makanan dan laundry ke kamar lewat tautan ini selama menginap.';

    public const TEKS_LAUNDRY_NANTI = 'Laundry dapat dipesan setelah check-in.';

    /**
     * Opsi ringkasan (PesanBagikan::teks) untuk pemesan sendiri setelah reservasi terkonfirmasi: tautan Pesan makanan
     * (token reservasi), tautan ke halaman status (akses penuh), baris pembayaran, dan batas ubah/batal. Pengajuan instansi yang disetujui
     * tidak punya uang muka: barisnya diganti skema tagihan instansi.
     */
    private function opsiPemesan(Reservation $r): array
    {
        $r->loadMissing('customer', 'stayInvoice', 'institution', 'request');
        $nama = TeksWa::aman(Str::before((string) $r->customer?->full_name, ' '));
        $opsi = self::opsiResto($r) + ['akses' => self::barisAkses($r)];
        if ($r->request !== null) {
            return $opsi + [
                'pembuka' => "Halo {$nama}, pengajuan reservasi *{$r->reservation_code}* disetujui. Reservasi Anda *terkonfirmasi*.",
                'pembayaran' => ['Tagihan mengikuti skema '.($r->institution?->ringkasSkema() ?? 'instansi')],
                'labelUrl' => 'Kelola reservasi:',
            ];
        }
        $dp = $r->dpDibayar();
        $bayar = Payment::whereIn('invoice_id', $r->invoices()->select('id'))->where('payment_purpose', 'down_payment')
            ->where('transaction_type', 'payment')->where('status', 'success')->orderByDesc('paid_at')->first();
        $keterangan = $bayar ? ' ('.collect([$bayar->labelMetode(), $bayar->paid_at?->translatedFormat('j M H.i').($bayar->paid_at ? ' WITA' : '')])->filter()->join(', ').')' : '';

        return $opsi + [
            'pembuka' => "Halo {$nama}, uang muka *".self::rp($dp)."* sudah kami terima. Reservasi *{$r->reservation_code}* *terkonfirmasi*.",
            'pembayaran' => [
                'Total menginap: '.self::rp($r->stayInvoice?->total_amount),
                "Uang muka{$keterangan}: -".self::rp($dp),
                '*Sisa di resepsionis: '.self::rp($r->stayInvoice?->sisa() ?? 0).'*',
            ],
            'batas' => trim(ReservasiService::teksUbahBatalWa($r).($r->menampilkanBatasNoShow()
                ? '

Batas kedatangan: '.$r->teksBatasNoShow(' pukul ').'. Reservasi otomatis batal bila belum check-in sampai waktu tersebut.'
                : '')),
            'labelUrl' => 'Kelola reservasi dan unduh nota:',
            // Tautan nota PDF (bertanda tangan, panjang) tidak dikirim: nota diunduh dari Kelola reservasi dan terlampir di email
            'setelahUrl' => [$r->customer?->email
                ? 'Nota tersedia di halaman Kelola reservasi dan terlampir di email.'
                : 'Nota tersedia di halaman Kelola reservasi.'],
        ];
    }

    /**
     * Kode reservasi dan token untuk WhatsApp setelah terkonfirmasi (Reservation::tokenBolehTampil); kosong sebelum itu.
     *
     * @return list<string>
     */
    public static function barisAkses(Reservation $r): array
    {
        if (! $r->tokenBolehTampil() || blank($r->access_token)) {
            return [];
        }

        return ['Kode *'.$r->reservation_code.'* · Token *'.$r->token().'*', EmailRingkasan::TEKS_AKSES];
    }

    /** Bagian "Pesan makanan" sebelum penutup WhatsApp konfirmasi: tautan Resto bertoken (Reservation::urlResto), hanya selama terkonfirmasi atau menginap. */
    private static function opsiResto(Reservation $r): array
    {
        $url = $r->urlResto();

        return $url ? ['sebelumKontak' => [
            'Pesan makanan:',
            'Pesan dari Resto '.config('wisma.nama').' sebelum tiba atau selama menginap (buka '.JadwalResto::rentangJam().' WITA).',
            $url,
            ...($r->status === 'confirmed' ? ['', self::TEKS_LAUNDRY_NANTI] : []),
        ]] : [];
    }

    /** Teks WhatsApp setelah uang muka diterima (susunan sama dengan Bagikan); dipakai juga untuk kirim ulang manual. */
    public function teksUangMukaDiterima(Reservation $r): string
    {
        return PesanBagikan::teks($r, $r->urlStatus(), true, $this->opsiPemesan($r));
    }

    /** Uang muka diterima: WhatsApp dan email ringkasan reservasi (nota PDF terlampir). Gagal kirim hanya dicatat di log. */
    public function uangMukaDiterima(Reservation $r): void
    {
        $this->kirimWa($r, $this->teksUangMukaDiterima($r));
        $nota = $r->stayInvoice;
        $this->kirimRingkasan($r, $nota ? fn () => [$this->notaPdf->isi($nota), $this->notaPdf->namaBerkas($nota)] : null);
    }

    /**
     * Email ringkasan untuk pemesan (RingkasanReservasi) menurut $jenis: 'konfirmasi reservasi' (reservasi dibuat: menunggu
     * uang muka atau pengajuan diterima), 'pengajuan disetujui', atau 'uang muka diterima'.
     */
    private function kirimRingkasan(Reservation $r, ?callable $lampiran, string $jenis = 'uang muka diterima', ?string $alasan = null): void
    {
        // Data pelanggan terbaru: email bisa baru diperbarui dari isian pemesanan (Pelanggan::dariIsian)
        $email = $r->load('customer')->customer?->email;
        if (! $email) {
            return;
        }
        KirimNanti::jalankan(function () use ($r, $email, $lampiran, $jenis, $alasan) {
            try {
                $berkas = $lampiran ? $lampiran() : null;
                Mail::to($email)->send(match (true) {
                    $jenis === 'konfirmasi reservasi' && $r->status === 'waiting_approval' => RingkasanReservasi::pengajuanDiterima($r),
                    $jenis === 'konfirmasi reservasi' => RingkasanReservasi::menungguBayar($r),
                    $jenis === 'pengajuan disetujui' => RingkasanReservasi::disetujui($r, $berkas),
                    $jenis === 'pengajuan ditolak' => RingkasanReservasi::ditolak($r, (string) $alasan),
                    default => RingkasanReservasi::uangMuka($r, $berkas),
                });
                self::catatTerkirim($jenis, $r, $email);
            } catch (Throwable $e) {
                Log::warning('Email ringkasan reservasi gagal dikirim', ['reservasi' => $r->reservation_code, 'pesan' => $e->getMessage()]);
            }
        });
    }

    /**
     * Teks WhatsApp setelah reservasi diubah tamu (tanggal, tipe kamar, jenis kasur, jumlah tamu). $rincian dari
     * ReservasiService::ubahReservasi, misalnya "tanggal 4–6 Nov 2026 → 4–7 Nov 2026".
     */
    public function teksReservasiDiubah(Reservation $r, array $rincian): string
    {
        $r->loadMissing('customer', 'stayInvoice', 'rooms.roomType', 'rooms.room');
        $nama = TeksWa::aman(Str::before($r->customer->full_name, ' '));
        $nota = $r->stayInvoice;

        return "Halo {$nama}, reservasi {$r->reservation_code} sudah diubah.\n\n"
            .collect($rincian)->map(fn ($x) => '• '.Str::ucfirst($x))->join("\n")."\n\n"
            .'Menginap '.ReservasiService::rentang($r->masuk(), $r->keluar()).' · '.(int) $r->masuk()->diffInDays($r->keluar())." malam\n"
            .self::daftarKamar($r)."\n"
            .($nota ? 'Total '.self::rp($nota->total_amount).($nota->paid_amount > 0 ? ' · uang muka dibayar '.self::rp($nota->paid_amount) : '')."\n"
                .'Sisa '.self::rp($nota->sisa())." dilunasi di resepsionis.\n" : '')
            .($r->dpDibayar() > 0 ? 'Uang muka '.ReservasiService::teksKembali().' bila dibatalkan paling lambat '
                .ReservasiService::teksWaktu(ReservasiService::batasPembatalan($r)).".\n" : '')
            ."\nCek pesanan: {$r->urlStatus()}";
    }

    public function reservasiDiubah(Reservation $r, array $rincian): void
    {
        $this->kirimWa($r, $this->teksReservasiDiubah($r, $rincian));

        $nota = $r->stayInvoice;
        $this->kirimEmail($r, 'Reservasi '.$r->reservation_code.' diubah', [
            'Reservasi '.$r->reservation_code.' sudah diubah: '.collect($rincian)->join('; ').'.',
            'Menginap '.ReservasiService::rentang($r->masuk(), $r->keluar()).': '.self::daftarKamar($r).'.',
            $nota ? 'Total '.self::rp($nota->total_amount).($nota->paid_amount > 0 ? ', uang muka dibayar '.self::rp($nota->paid_amount) : '')
                .'. Sisa '.self::rp($nota->sisa()).' dilunasi di resepsionis.' : '',
            $r->dpDibayar() > 0 ? 'Uang muka '.ReservasiService::teksKembali().' bila dibatalkan paling lambat '
                .ReservasiService::teksWaktu(ReservasiService::batasPembatalan($r)).'.' : '',
        ], 'Lihat reservasi');
    }

    /** Tanggal menginap diubah: tanggal lama dan baru, total baru, sisa pembayaran, dan batas pembatalan yang baru. */
    public function tanggalDiubah(Reservation $r, string $lama): void
    {
        $this->kirimWa($r, $this->teksTanggalDiubah($r, $lama));

        $nota = $r->stayInvoice;
        $this->kirimEmail($r, 'Tanggal reservasi '.$r->reservation_code.' diubah', [
            'Tanggal menginap reservasi '.$r->reservation_code.' diubah dari '.$lama.' menjadi '.ReservasiService::rentang($r->masuk(), $r->keluar())
                .' ('.(int) $r->masuk()->diffInDays($r->keluar()).' malam). Harga per malam tetap sama.',
            $nota ? 'Total '.self::rp($nota->total_amount).($nota->paid_amount > 0 ? ', sudah dibayar '.self::rp($nota->paid_amount) : '')
                .'. Sisa '.self::rp($nota->sisa()).' dilunasi di resepsionis.' : '',
            $r->dpDibayar() > 0 ? 'Uang muka '.ReservasiService::teksKembali().' bila dibatalkan paling lambat '
                .ReservasiService::teksWaktu(ReservasiService::batasPembatalan($r)).'.' : '',
        ], 'Lihat reservasi');
    }

    public function dibatalkanOtomatis(Reservation $r): void
    {
        $nama = TeksWa::aman(Str::before($r->customer->full_name, ' '));
        $this->kirimWa($r, "Halo {$nama}, reservasi {$r->reservation_code} dibatalkan otomatis karena uang muka tidak dibayar sampai batas waktu. "
            .'Silakan pesan ulang bila masih ingin menginap: '.route('kamar'));
    }

    /** Disetujui: bukti pemesanan (kode bukti) dikirim ke PIC. Ditolak: alasan dikirim lewat WhatsApp dan email. */
    public function keputusanInstansi(Reservation $r, ?string $alasan = null): void
    {
        if ($r->status === 'confirmed') {
            $this->disetujui($r);

            return;
        }
        $this->kirimWa($r, $this->teksDitolak($r, $alasan));
        $this->kirimRingkasan($r, null, 'pengajuan ditolak', $alasan);
    }

    /**
     * Teks WhatsApp pengajuan instansi ditolak: sapaan nama depan, pembuka berkode dan berinstansi, rincian pengajuan,
     * alasan di bagian sendiri (dibersihkan dari tanda format WhatsApp), tautan ajukan kembali dan rincian, kontak
     * resepsionis. $urlRincian: pengganti tautan halaman status (pratinjau di panel staf tanpa token).
     */
    public function teksDitolak(Reservation $r, ?string $alasan, ?string $urlRincian = null): string
    {
        $r->loadMissing('customer', 'institution', 'request');
        $d = EmailRingkasan::rincianPengajuan($r);
        $alasan = trim((string) $alasan);

        return implode("\n\n", array_filter([
            'Halo '.TeksWa::aman($d['depan']).',',
            'Terima kasih telah mengajukan reservasi di '.config('wisma.nama').". Mohon maaf, pengajuan *{$r->reservation_code}*"
                .($d['instansi'] ? ' untuk *'.TeksWa::aman($d['instansi']).'*' : '').' belum dapat kami terima.',
            "*RINCIAN PENGAJUAN*\nMenginap: {$d['menginap']}\nKamar: {$d['kamar']}".($d['tamu'] ? " · Tamu: {$d['tamu']} orang" : ''),
            $alasan !== '' ? "*ALASAN*\n".TeksWa::aman($alasan) : null,
            "Anda dapat mengajukan kembali dengan tanggal atau jumlah kamar lain:\n".route('instansi'),
            "Rincian pengajuan:\n".($urlRincian ?? $r->urlStatus()),
            'Ada pertanyaan? Hubungi resepsionis '.KontakWisma::telepon().'.',
            "Salam,\n".config('wisma.nama'),
        ]));
    }

    /** Teks WhatsApp pengajuan instansi disetujui: ringkasan seperti uang muka diterima, ditambah tautan bukti pemesanan PDF. */
    public function teksDisetujui(Reservation $r): string
    {
        // Kode bukti (turunan, bukan token): kode bukti ditunjukkan di resepsionis saat kedatangan
        return PesanBagikan::teks($r, $r->urlStatus(), true, $this->opsiPemesan($r) + ['akhir' => [
            "*KODE BUKTI: {$r->kodeBukti()}*",
            BuktiInstansi::TEKS_TERUSKAN,
            "Bukti pemesanan (PDF): {$this->bukti->tautan($r)}",
        ]]);
    }

    /** Pengajuan instansi disetujui: WhatsApp dan email ringkasan (bukti pemesanan PDF terlampir). */
    public function disetujui(Reservation $r): void
    {
        if (! BuktiInstansi::berlaku($r)) {
            return;
        }
        $this->kirimWa($r, $this->teksDisetujui($r));
        $this->kirimRingkasan($r, fn () => [$this->bukti->isi($r), $this->bukti->namaBerkas($r)], 'pengajuan disetujui');
    }

    /** Teks WhatsApp bukti pemesanan instansi, berisi tautan PDF bertanda tangan. */
    public function teksBukti(Reservation $r, bool $disetujui = false): string
    {
        $r->loadMissing('rooms.roomType', 'customer', 'institution', 'request');
        $nama = TeksWa::aman(Str::before($r->customer->full_name, ' '));

        return "Halo {$nama}, ".($disetujui ? "pengajuan reservasi {$r->reservation_code} disetujui." : "berikut bukti pemesanan {$r->reservation_code} dengan data terbaru.")."\n\n"
            .($r->institution ? "{$r->institution->name}\n" : '')
            .BuktiInstansi::ringkasKamar($r).', '.ReservasiService::rentang($r->masuk(), $r->keluar())."\n"
            .'Check-in mulai pukul '.ReservasiService::jamCheckIn().' WITA. '.ReservasiService::teksEarlyCheckIn()."\n\n"
            ."Kode bukti: {$r->kodeBukti()}\n"
            ."Bukti pemesanan (PDF): {$this->bukti->tautan($r)}\n"
            ."Lihat reservasi: {$r->urlStatus()}\n"
            .(($akses = self::barisAkses($r)) ? str_replace('*', '', implode("\n", $akses))."\n" : '')
            .(($url = $r->urlResto()) ? "Pesan makanan: {$url}\n".($r->status === 'confirmed' ? self::TEKS_LAUNDRY_NANTI."\n" : '') : '')
            ."\n".BuktiInstansi::TEKS_TERUSKAN;
    }

    /** Kirim bukti ke PIC: WhatsApp berisi tautan PDF, email dengan PDF terlampir. PDF selalu dibuat dari data terbaru. */
    public function kirimBukti(Reservation $r, bool $disetujui = false): void
    {
        if (! BuktiInstansi::berlaku($r)) {
            return;
        }
        $r->loadMissing('rooms.roomType', 'customer', 'institution', 'request');
        $this->kirimWa($r, $this->teksBukti($r, $disetujui));
        $this->kirimEmail($r, ($disetujui ? 'Pengajuan disetujui, bukti pemesanan ' : 'Bukti pemesanan ').$r->reservation_code.' Wisma Trans', [
            $disetujui ? 'Pengajuan reservasi instansi '.$r->reservation_code.' disetujui.' : 'Berikut bukti pemesanan '.$r->reservation_code.' dengan data terbaru.',
            BuktiInstansi::ringkasKamar($r).', '.$r->masuk()?->translatedFormat('j F Y').' sampai '.$r->keluar()?->translatedFormat('j F Y')
                .'. Check-in mulai pukul '.ReservasiService::jamCheckIn().' WITA. '.ReservasiService::teksEarlyCheckIn(),
            'Kode bukti: '.$r->kodeBukti().'. Bukti pemesanan kami lampirkan dalam bentuk PDF.',
            BuktiInstansi::TEKS_TERUSKAN,
        ], 'Lihat reservasi', fn () => [$this->bukti->isi($r), $this->bukti->namaBerkas($r)]);
    }

    /**
     * Reservasi langsung (FO) tersimpan dan terkonfirmasi, belum check-in: tautan halaman reservasi dan Pesan makanan
     * (pra-pesan) ke WhatsApp tamu. Gagal kirim tidak membatalkan reservasi.
     */
    public function reservasiLangsung(Reservation $r): void
    {
        if ($r->status !== 'confirmed' || blank($r->access_token)) {
            return;
        }
        $this->kirimWa($r, $this->teksReservasiLangsung($r));
    }

    public function teksReservasiLangsung(Reservation $r): string
    {
        $r->loadMissing('rooms.roomType', 'rooms.room', 'customer');
        $keluar = $r->keluar();
        $pesan = PesanWa::judul('Reservasi terkonfirmasi', $r->reservation_code)
            ->sapa((string) $r->customer?->full_name, 'reservasi Anda di '.config('wisma.nama').' sudah terkonfirmasi.')
            ->bagian('Menginap', [
                'Check-in' => $r->masuk() ? PesanWa::tanggal($r->masuk()).', mulai pukul '.ReservasiService::jamCheckIn().' WITA' : null,
                'Check-out' => $keluar ? PesanWa::tanggal($keluar).', paling lambat pukul '.DetailMenginap::jamKeluar().' WITA' : null,
            ])
            ->tautan('Halaman reservasi', $r->urlStatus());
        self::tambahAkses($pesan, $r);
        if ($url = $r->urlResto()) {
            $pesan->tautan('Pesan makanan', $url)->paragraf(self::TEKS_LAUNDRY_NANTI);
        }

        return $pesan->penutupTamu()->teks();
    }

    /** Check-in berhasil: tautan layanan tamu (halaman reservasi, Resto, Laundry). Gagal kirim tidak membatalkan check-in. */
    public function selamatDatang(Reservation $r): void
    {
        $this->kirimWa($r, $this->teksSelamatDatang($r));
    }

    /** Check-in berhasil, ke pemesan: kamar, jam check-out, dan tautan halaman reservasi, pesan makanan, serta laundry. */
    public function teksSelamatDatang(Reservation $r): string
    {
        return $this->pesanLayanan($r, $r->loadMissing('customer')->customer?->full_name)->penutupTamu()->teks();
    }

    /**
     * Tautan layanan tamu dari panel sukses Check-in ke nomor yang diisi FO (bisa nomor staf instansi yang menginap, jadi
     * tanpa nama pemesan).
     */
    public function teksTautanLayanan(Reservation $r): string
    {
        return $this->pesanLayanan($r, null)->penutupTamu()->teks();
    }

    /** Bagian bersama pesan selamat datang dan tautan layanan: kamar, check-out, dan tautan bertoken reservasi. */
    private function pesanLayanan(Reservation $r, ?string $nama): PesanWa
    {
        $r->loadMissing(['rooms' => fn ($q) => $q->where('status', 'checked_in')->with('room')]);
        $kamar = $r->rooms->map(fn ($b) => $b->room?->room_number)->filter()->sort()->join(', ');
        $keluar = $r->keluar();
        $pesan = PesanWa::judul('Selamat datang', $r->reservation_code);
        $nama !== null
            ? $pesan->sapa($nama, 'selamat datang di '.config('wisma.nama').'. Selamat beristirahat.')
            : $pesan->pembuka('Selamat datang di '.config('wisma.nama').'. Selamat beristirahat.');

        $pesan
            ->bagian('Menginap', [
                'Kamar' => $kamar,
                'Check-out' => $keluar ? PesanWa::tanggal($keluar).', paling lambat pukul '.DetailMenginap::jamKeluar().' WITA' : null,
            ])
            ->paragraf(self::TEKS_TAUTAN_LAYANAN.' Bagikan hanya kepada tamu yang menginap bersama Anda.')
            ->tautan('Halaman reservasi', $r->urlStatus())
            ->tautan('Pesan makanan', $r->urlPesanMakanan())
            ->tautan('Pesan laundry', $r->urlPesanLaundry());
        self::tambahAkses($pesan, $r);

        return $pesan;
    }

    /** Bagian *AKSES CEK PESANAN* (kode dan token) untuk pesan WhatsApp bergaya PesanWa, hanya setelah terkonfirmasi. */
    private static function tambahAkses(PesanWa $pesan, Reservation $r): void
    {
        if ($baris = self::barisAkses($r)) {
            $pesan->bagian('Akses cek pesanan', ['Kode' => $r->reservation_code, 'Token' => '*'.$r->token().'*'])->paragraf($baris[1]);
        }
    }

    public function kirimTautanLayanan(Reservation $r, string $hp): void
    {
        KirimNanti::jalankan(function () use ($r, $hp) {
            try {
                $this->wa->kirim($hp, $this->teksTautanLayanan($r));
            } catch (Throwable $e) {
                Log::warning('Tautan layanan tamu gagal dikirim lewat WhatsApp', ['reservasi' => $r->reservation_code, 'pesan' => $e->getMessage()]);
            }
        });
    }

    /** Check-out selesai: ucapan terima kasih dengan tautan nota PDF. Gagal kirim tidak membatalkan check-out. */
    public function terimaKasih(Reservation $r): void
    {
        $r->loadMissing('customer', 'institution');
        $folio = app(FolioService::class);
        $nota = collect([$folio->notaMenginap($r), $folio->notaLayanan($r)])->filter()->values();
        $nama = TeksWa::aman(Str::before((string) $r->customer?->full_name, ' '));
        $tautan = $nota->map(fn ($n) => 'Nota '.$n->invoice_number.': '.$this->notaPdf->tautan($n))->join("\n");
        $kredit = $nota->contains('payment_term', 'credit') && $r->institution ? "\nTagihan dikirim ke {$r->institution->name}." : '';

        $this->kirimWa($r, "Terima kasih telah menginap di Wisma Trans, {$nama}. Check-out {$r->reservation_code} sudah selesai.{$kredit}\n\n{$tautan}\n\nSampai jumpa kembali.");
        $utama = $nota->first();
        $this->kirimEmail($r, 'Terima kasih telah menginap, '.$r->reservation_code.' Wisma Trans', [
            'Check-out '.$r->reservation_code.' sudah selesai. Terima kasih telah menginap di Wisma Trans.',
            $utama ? 'Nota '.$utama->invoice_number.' kami lampirkan dalam bentuk PDF.' : null,
            $kredit !== '' ? trim($kredit) : null,
        ], 'Lihat reservasi', $utama ? fn () => [$this->notaPdf->isi($utama), $this->notaPdf->namaBerkas($utama)] : null);
    }

    /**
     * Kirim ulang nota apa pun (menginap, layanan, aula): WhatsApp berisi tautan PDF, email dengan PDF terlampir.
     * Nota pribadi ke pelanggannya. Nota instansi lewat TagihanBulananService::penerima: email ke email kantor dengan
     * tembusan ke narahubung utama (atau langsung ke narahubung bila email kantor kosong), WhatsApp ke narahubung utama,
     * dan pemohon reservasi (pelanggan nota) ikut ditembuskan bila emailnya belum termasuk.
     * Mengembalikan kanal yang berhasil dan keterangan tujuan untuk staf, misalnya
     * "PT Vale Indonesia Tbk (email kantor, tembusan Siti Rahma; WhatsApp Siti Rahma)".
     *
     * @return array{kanal: list<string>, tujuan: string}
     */
    public function kirimNota(Invoice $nota): array
    {
        return KunciAksi::jalankan('kirim-nota:'.$nota->id, 60, fn () => $this->kirimNotaTanpaKunci($nota));
    }

    private function kirimNotaTanpaKunci(Invoice $nota): array
    {
        $nota->loadMissing('customer', 'institution.primaryContact');
        $c = $nota->customer;
        $inst = $nota->institution_id ? $nota->institution : null;

        if ($inst) {
            $p = TagihanBulananService::penerima($inst);
            $kontak = $inst->primaryContact;
            $hp = $p['hp'];
            $email = $p['email'];
            // email => nama, untuk tembusan dan keterangan ke staf
            $tembusan = $p['cc'] ? [$p['cc'] => $kontak?->full_name ?? $p['cc']] : [];
            $sudah = array_map(Str::lower(...), array_filter([$email, $p['cc']]));
            if ($c?->email && ! in_array(Str::lower($c->email), $sudah, true)) {
                $tembusan[$c->email] = $c->full_name;
            }
            $sapaWa = $kontak ? 'Halo '.Str::before($kontak->full_name, ' ') : 'Yth. '.$inst->name;
            $sapaEmail = 'Yth. '.$inst->name.',';
            $atasNama = ' atas nama '.$inst->name;
            $labelEmail = $inst->email ? 'email kantor' : 'email '.($kontak?->full_name ?? 'narahubung');
            $labelWa = 'WhatsApp '.($kontak?->phone ? $kontak->full_name : 'kantor');
            $nama = TeksWa::aman($inst->name);
        } else {
            $hp = $c?->phone;
            $email = $c?->email;
            $tembusan = [];
            $sapaWa = 'Halo '.Str::before((string) $c?->full_name, ' ');
            $sapaEmail = 'Halo, '.Str::before((string) $c?->full_name, ' ').'.';
            $atasNama = '';
            $labelEmail = 'email';
            $labelWa = 'WhatsApp';
            $nama = TeksWa::aman($c?->full_name);
        }

        $kanal = [];
        $teks = $sapaWa.', berikut nota '.$nota->invoice_number.' Wisma Trans'.$atasNama.' senilai '
            .self::rp($nota->total_amount).".\n\nUnduh nota: ".$this->notaPdf->tautan($nota);
        if ($hp) {
            try {
                if ($this->wa->kirim($hp, $teks)) {
                    $kanal[] = 'whatsapp';
                }
            } catch (Throwable $e) {
                Log::warning('Kirim ulang nota lewat WhatsApp gagal', ['nota' => $nota->invoice_number, 'pesan' => $e->getMessage()]);
            }
        }
        if ($email) {
            try {
                Notification::route('mail', $email)->notify(new PesanReservasi(
                    'Nota '.$nota->invoice_number.' Wisma Trans', $sapaEmail,
                    ['Berikut nota '.$nota->invoice_number.$atasNama.' senilai '.self::rp($nota->total_amount).'. Nota kami lampirkan dalam bentuk PDF.'],
                    'Unduh nota', $this->notaPdf->tautan($nota), [$this->notaPdf->isi($nota), $this->notaPdf->namaBerkas($nota)],
                    array_keys($tembusan),
                ));
                $kanal[] = 'email';
            } catch (Throwable $e) {
                Log::warning('Kirim ulang nota lewat email gagal', ['nota' => $nota->invoice_number, 'pesan' => $e->getMessage()]);
            }
        }

        // Keterangan untuk staf: ke siapa dan lewat apa nota terkirim
        $rincian = $inst
            ? array_filter([
                in_array('email', $kanal, true) ? $labelEmail.($tembusan ? ', tembusan '.implode(' dan ', array_unique($tembusan)) : '') : null,
                in_array('whatsapp', $kanal, true) ? $labelWa : null,
            ])
            : array_filter([in_array('whatsapp', $kanal, true) ? $labelWa : null, in_array('email', $kanal, true) ? $labelEmail : null]);

        return ['kanal' => $kanal, 'tujuan' => $rincian ? $nama.' ('.implode($inst ? '; ' : ' dan ', $rincian).')' : $nama];
    }

    /** "Halo Rizky, pengembalian dana reservasi RSV-0012 sebesar Rp180.000 sudah kami transfer ke BCA ****4321 pada 8 Nov 2026." */
    public function teksDanaDikembalikan(Reservation $r, Payment $refund): string
    {
        $r->loadMissing('customer');
        $rek = PengembalianDana::rekening($refund);
        $bukti = preg_match('/Bukti transfer: ([^·|]+)/u', (string) $refund->note, $m) ? trim($m[1]) : null;

        return 'Halo '.Str::before((string) $r->customer?->full_name, ' ').", pengembalian dana reservasi {$r->reservation_code} sebesar "
            .self::rp($refund->amount).' sudah kami transfer'.($rek ? " ke {$rek['bank']} {$rek['samar']} a.n. {$rek['nama']}" : ' lewat '.$refund->labelMetode())
            .' pada '.$refund->paid_at?->translatedFormat('j M Y').'.'.($bukti ? " Nomor bukti transfer: {$bukti}." : '')
            ."\n\nRincian: {$r->urlStatus()}";
    }

    /** Staf menandai pengembalian sudah ditransfer: WhatsApp dan email ke pemesan. Gagal kirim hanya dicatat di log. */
    public function danaDikembalikan(Reservation $r, Payment $refund): void
    {
        $teks = $this->teksDanaDikembalikan($r, $refund);
        $this->kirimWa($r, $teks);
        $this->kirimEmail($r, "Pengembalian dana {$r->reservation_code}", [Str::before($teks, "\n\n")], 'Lihat reservasi', jenis: 'pengembalian dana');
    }

    /** WhatsApp ke pemesan, dikirim setelah respons (KirimNanti). */
    private function kirimWa(Reservation $r, string $teks): void
    {
        $hp = $r->customer?->phone;
        KirimNanti::jalankan(function () use ($r, $hp, $teks) {
            try {
                $this->wa->kirim($hp, $teks);
            } catch (Throwable $e) {
                Log::warning('Notifikasi WhatsApp reservasi gagal', ['reservasi' => $r->reservation_code, 'pesan' => $e->getMessage()]);
            }
        });
    }

    /**
     * @param  (callable(): array{0: string, 1: string})|null  $lampiran  dibuat hanya bila email benar-benar dikirim
     */
    /** Log INFO di laravel.log: "Email konfirmasi reservasi terkirim" dengan kode reservasi dan email tersamar. */
    public static function catatTerkirim(string $jenis, Reservation $r, string $email): void
    {
        Log::info("Email {$jenis} terkirim", ['reservasi' => $r->reservation_code, 'email' => Pelanggan::samarkanEmail($email)]);
    }

    private function kirimEmail(Reservation $r, string $subjek, array $baris, string $tombol, ?callable $lampiran = null, ?string $jenis = null): void
    {
        $email = $r->load('customer')->customer?->email;
        if (! $email) {
            return;
        }
        // Setelah respons; lampiran PDF juga baru dibuat saat itu
        KirimNanti::jalankan(function () use ($r, $email, $subjek, $baris, $tombol, $lampiran, $jenis) {
            try {
                Notification::route('mail', $email)->notify(new PesanReservasi(
                    $subjek, 'Halo, '.Str::before($r->customer->full_name, ' ').'.', array_values(array_filter($baris)), $tombol, $r->urlStatus(),
                    $lampiran ? $lampiran() : null,
                ));
                self::catatTerkirim($jenis ?? $subjek, $r, $email);
            } catch (Throwable $e) {
                Log::warning('Email reservasi gagal dikirim', ['reservasi' => $r->reservation_code, 'pesan' => $e->getMessage()]);
            }
        });
    }
}
