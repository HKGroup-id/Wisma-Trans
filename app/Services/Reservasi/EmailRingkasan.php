<?php

namespace App\Services\Reservasi;

use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\Service;
use App\Services\Layanan\JadwalResto;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Support\KontakWisma;
use App\Support\QrReservasi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Isi email ringkasan reservasi (App\Mail\RingkasanReservasi) untuk lima keperluan:
 * - menunggu_bayar: reservasi online dibuat, menunggu uang muka (kotak uang muka, kode reservasi tanpa token, catatan batal otomatis);
 * - pengajuan_diterima: pengajuan instansi diterima, menunggu pemeriksaan Manager (tanpa harga dan uang muka);
 * - uang_muka: uang muka diterima (ke pemesan, nota PDF terlampir);
 * - disetujui: pengajuan instansi disetujui (ke narahubung, bukti pemesanan PDF terlampir);
 * - bagikan: menu Bagikan (ke orang lain): tanpa harga, pembayaran, dan batas ubah/batal;
 * - pengajuan_ditolak: pengajuan instansi ditolak (ke narahubung): rincian tanpa harga, kotak alasan, tombol ajukan kembali.
 * Dua jenis pertama belum terkonfirmasi: tanpa tautan Pesan makanan, bagian "Saat check-in", dan batas ubah/batal.
 */
final class EmailRingkasan
{
    public const MENUNGGU_BAYAR = 'menunggu_bayar';

    public const PENGAJUAN_DITERIMA = 'pengajuan_diterima';

    public const UANG_MUKA = 'uang_muka';

    public const DISETUJUI = 'disetujui';

    public const BAGIKAN = 'bagikan';

    public const PENGAJUAN_DITOLAK = 'pengajuan_ditolak';

    /** Tautan kelola dikirim ulang atas permintaan tamu dari halaman lihat saja (CekPesananLihatController::kirimUlang). */
    public const TAUTAN_KELOLA = 'tautan_kelola';

    /** Reservasi langsung (FO) tersimpan dan terkonfirmasi: bukti reservasi ke pemesan. */
    public const LANGSUNG = 'langsung';

    /** Email bukti yang memuat QR reservasi (PNG inline): DP lunas, instansi disetujui, reservasi langsung. */
    public const DENGAN_QR = [self::UANG_MUKA, self::DISETUJUI, self::LANGSUNG];

    public const TEKS_KELOLA_AMAN = 'Abaikan email ini bila Anda tidak memintanya. Jangan bagikan tautan ini kepada orang lain.';

    public const TEKS_AKSES = 'Pakai kode dan token ini di menu Cek pesanan, serta untuk memesan makanan dan laundry. Jangan bagikan token kepada orang lain.';

    /** Email yang belum terkonfirmasi: token belum ditampilkan (Reservation::tokenBolehTampil). */
    public const TEKS_AKSES_NANTI = 'Token untuk cek pesanan dan memesan layanan dikirim setelah reservasi terkonfirmasi.';

    public const TEKS_METODE = 'QRIS, virtual account, kartu kredit/debit, e-wallet, atau gerai ritel';

    public const TEKS_RESTO = 'Pesan sarapan tambahan atau makanan dari Resto Wisma Trans sebelum tiba atau selama menginap. Pesanan dapat dijadwalkan untuk jam kedatangan Anda.';

    public const TEKS_BATAL_OTOMATIS = 'Bila uang muka belum dibayar sampai batas waktu, reservasi dibatalkan otomatis dan kamar dilepas untuk tamu lain.';

    private static function rp(float|int|string|null $n): string
    {
        return 'Rp'.number_format((float) $n, 0, ',', '.');
    }

    /**
     * @param  string|null  $url  tautan tombol utama: halaman status (pemesan) atau tautan lihat bertanda tangan (Bagikan)
     * @param  string|null  $alasan  alasan penolakan (pengajuan_ditolak)
     */
    public static function isi(Reservation $r, string $jenis, ?string $url = null, bool $adaLampiran = false, ?string $alasan = null): array
    {
        if ($jenis === self::PENGAJUAN_DITOLAK) {
            return self::isiDitolak($r, (string) $alasan);
        }

        $r->loadMissing('customer', 'rooms.roomType', 'rooms.room', 'rooms.tambahan.items.service', 'institution', 'request', 'stayInvoice');
        $pemesan = $jenis !== self::BAGIKAN;
        $instansi = $r->request !== null;
        $belumTerkonfirmasi = in_array($jenis, [self::MENUNGGU_BAYAR, self::PENGAJUAN_DITERIMA], true);
        $kelola = $jenis === self::TAUTAN_KELOLA;
        $nama = (string) $r->customer?->full_name;
        $depan = Str::before($nama, ' ');
        $masuk = $r->masuk();
        $keluar = $r->keluar();
        $jamKeluar = PesanBagikan::jamKeluar();
        $batasBayar = $r->dp_due_at;

        return [
            'jenis' => $jenis,
            // QR reservasi (PNG, disematkan sebagai lampiran inline/CID di template); hanya setelah terkonfirmasi
            'qr' => in_array($jenis, self::DENGAN_QR, true) && QrReservasi::boleh($r)
                ? ['png' => QrReservasi::png($r), 'url' => QrReservasi::url($r), 'teks' => QrReservasi::KETERANGAN] : null,
            'label' => [
                self::MENUNGGU_BAYAR => 'Menunggu pembayaran', self::PENGAJUAN_DITERIMA => 'Pengajuan diterima',
                self::UANG_MUKA => 'Reservasi terkonfirmasi', self::LANGSUNG => 'Reservasi terkonfirmasi', self::DISETUJUI => 'Pengajuan disetujui', self::TAUTAN_KELOLA => 'Tautan kelola reservasi',
            ][$jenis] ?? 'Ringkasan reservasi',
            'preheader' => match ($jenis) {
                self::MENUNGGU_BAYAR => 'Bayar '.self::rp($r->dp_amount_required).' sebelum '.$batasBayar?->translatedFormat('j M Y, H.i').' WITA',
                self::PENGAJUAN_DITERIMA => "Pengajuan {$r->reservation_code} sedang kami periksa · ".PesanBagikan::tanggalSingkat($r),
                self::TAUTAN_KELOLA => "Tautan untuk mengelola reservasi {$r->reservation_code}",
                default => "Reservasi {$r->reservation_code} terkonfirmasi · ".PesanBagikan::tanggalSingkat($r),
            },
            // Ikon di atas judul: jam (menunggu) atau centang (terkonfirmasi)
            'ikon' => $belumTerkonfirmasi ? 'jam' : 'centang',
            'judul' => match (true) {
                $jenis === self::MENUNGGU_BAYAR => "Satu langkah lagi, {$depan}",
                $jenis === self::PENGAJUAN_DITERIMA => 'Pengajuan Anda sedang kami periksa',
                $kelola => 'Tautan kelola reservasi',
                $pemesan => 'Kamar Anda sudah kami siapkan',
                default => "{$nama} membagikan reservasi ini",
            },
            'pembuka' => match ($jenis) {
                self::MENUNGGU_BAYAR => "Reservasi {$r->reservation_code} sudah kami terima dan kamar kami tahan untuk Anda. Selesaikan pembayaran uang muka agar reservasi terkonfirmasi.",
                self::PENGAJUAN_DITERIMA => "Halo {$depan}, pengajuan reservasi {$r->reservation_code} sudah kami terima. Manager kami memeriksa ketersediaan kamar dan akan menghubungi narahubung lewat WhatsApp atau email. ".ReservasiService::teksBelumMenahanKamar(),
                self::UANG_MUKA => "Halo {$depan}, uang muka ".self::rp($r->dpDibayar()).' sudah kami terima. Simpan email ini sebagai bukti pemesanan.',
                self::TAUTAN_KELOLA => "Halo {$depan}, ini tautan untuk mengelola reservasi {$r->reservation_code} (ubah tanggal atau batalkan).",
                self::LANGSUNG => "Halo {$depan}, reservasi {$r->reservation_code} sudah terkonfirmasi. Simpan email ini sebagai bukti reservasi.",
                self::DISETUJUI => "Halo {$depan}, pengajuan ".($r->institution?->name ?? $r->instansiTulis() ?? 'instansi').' sudah disetujui. Simpan email ini sebagai bukti pemesanan.',
                default => 'Berikut ringkasan reservasi di '.config('wisma.nama').'. Sebutkan kode reservasi di resepsionis saat tiba.',
            },
            'kode' => $r->reservation_code,
            // Kotak kode reservasi di bawah judul; email yang belum terkonfirmasi memakai kotak Akses cek pesanan
            'kodeAtas' => ! $belumTerkonfirmasi,
            'uangMuka' => $jenis === self::MENUNGGU_BAYAR ? [
                'label' => ReservasiService::labelUangMuka($r),
                'nominal' => self::rp($r->dp_amount_required),
                'tanggal' => $batasBayar?->translatedFormat('l, j M Y'),
                'jam' => $batasBayar?->format('H.i').' WITA',
                'tombol' => 'Bayar uang muka',
                'metode' => self::TEKS_METODE,
            ] : null,
            'jadwal' => [
                'masuk' => $masuk?->translatedFormat('l, j M Y'),
                'jamMasuk' => 'mulai '.ReservasiService::jamCheckIn().' WITA',
                'malam' => $masuk && $keluar ? (int) $masuk->diffInDays($keluar).' malam' : '',
                'keluar' => $keluar?->translatedFormat('l, j M Y'),
                'jamKeluar' => "paling lambat {$jamKeluar} WITA",
            ],
            // Batas kedatangan (no-show): hanya selama belum check-in dan bukan email bagikan/kelola
            'batasNoShow' => $pemesan && ! $kelola && $r->menampilkanBatasNoShow()
                ? ['waktu' => $r->teksBatasNoShow(), 'teks' => Reservation::KETERANGAN_NO_SHOW]
                : null,
            // Kartu Pesan makanan: hanya untuk pemegang token (pemesan/PIC) pada email terkonfirmasi, selama belum check-out
            'resto' => in_array($jenis, self::DENGAN_QR, true) && ($urlResto = $r->urlResto()) ? [
                'teks' => self::TEKS_RESTO,
                'tombol' => 'Lihat menu dan pesan',
                'url' => $urlResto,
                'jam' => 'Resto buka '.JadwalResto::rentangJam().' WITA',
                // Sebelum check-in laundry belum bisa dipesan (AksesReservasi)
                'laundry' => $r->status === 'confirmed' ? NotifikasiReservasi::TEKS_LAUNDRY_NANTI : null,
            ] : null,
            'kamar' => match ($jenis) {
                self::MENUNGGU_BAYAR => self::kamarRinci($r, true),
                self::PENGAJUAN_DITERIMA => self::kamarPengajuan($r),
                default => self::kamar($r, $pemesan),
            },
            'pembayaran' => match (true) {
                $jenis === self::MENUNGGU_BAYAR => self::pembayaranMenunggu($r),
                $jenis === self::PENGAJUAN_DITERIMA, $kelola, ! $pemesan => null,
                default => self::pembayaran($r, $instansi, $adaLampiran),
            },
            // Akses cek pesanan: belum terkonfirmasi hanya kode reservasi; setelah terkonfirmasi (bukti ke pemesan/PIC) kode dan token
            'akses' => match (true) {
                $belumTerkonfirmasi => ['kode' => $r->reservation_code, 'token' => null, 'teks' => self::TEKS_AKSES_NANTI],
                in_array($jenis, self::DENGAN_QR, true) && filled($r->access_token) && $r->tokenBolehTampil() => ['kode' => $r->reservation_code, 'token' => $r->token(), 'teks' => self::TEKS_AKSES],
                default => null,
            },
            'peringatan' => match ($jenis) {
                self::MENUNGGU_BAYAR => self::TEKS_BATAL_OTOMATIS,
                self::TAUTAN_KELOLA => self::TEKS_KELOLA_AMAN,
                default => null,
            },
            'checkIn' => $belumTerkonfirmasi || $kelola ? [] : array_values(array_filter([
                "Sebutkan kode reservasi {$r->reservation_code} di resepsionis.",
                $instansi && $jenis === self::DISETUJUI ? "Tunjukkan kode bukti instansi {$r->kodeBukti()} kepada resepsionis." : null,
            ])),
            // Batas ubah/batal hanya untuk pemesan yang sudah terkonfirmasi; pengajuan instansi tanpa uang muka diubah lewat resepsionis
            'ubahBatal' => match (true) {
                ! $pemesan, $belumTerkonfirmasi => null,
                $instansi => 'Perubahan atau pembatalan pengajuan instansi melalui resepsionis di '.KontakWisma::telepon().'.',
                default => ReservasiService::teksUbahBatal($r) ?: null,
            },
            'tombol' => match (true) {
                $jenis === self::PENGAJUAN_DITERIMA => 'Cek pengajuan',
                $pemesan => 'Kelola reservasi',
                default => 'Lihat detail reservasi',
            },
            // Menunggu bayar: tombol ada di kotak uang muka, jadi tidak diulang di bawah
            'tombolBawah' => $jenis !== self::MENUNGGU_BAYAR,
            // Tautan cadangan di kaki email bila tombol tidak bisa diklik
            'cadangan' => $belumTerkonfirmasi || $kelola,
            'url' => $url ?? $r->urlStatus(),
            'peta' => $belumTerkonfirmasi || $kelola ? null : KontakWisma::peta(),
            'alamat' => KontakWisma::alamat(),
            'telepon' => KontakWisma::telepon(),
            'nama' => config('wisma.nama'),
            'alasan' => null,
            'tautanKedua' => null,
        ];
    }

    /**
     * Rincian pengajuan instansi untuk pesan penolakan (WhatsApp dan email): nama depan narahubung, nama instansi
     * (terdaftar atau tulisan pemohon), "Kam, 29 Okt 2026 – Rab, 27 Jan 2027 (90 malam)", jumlah kamar, dan tamu.
     *
     * @return array{depan: string, instansi: ?string, menginap: string, masuk: string, keluar: string, malam: int, kamar: int, tamu: ?int}
     */
    public static function rincianPengajuan(Reservation $r): array
    {
        $r->loadMissing('customer', 'institution', 'request');
        $masuk = CarbonImmutable::parse($r->request->check_in_date);
        $keluar = CarbonImmutable::parse($r->request->check_out_date);
        $tgl = fn (CarbonImmutable $t) => $t->translatedFormat('D, j M Y');
        $malam = (int) $masuk->diffInDays($keluar);

        return [
            'depan' => Str::before((string) $r->customer?->full_name, ' '),
            'instansi' => $r->institution?->name ?? $r->instansiTulis(),
            'menginap' => $tgl($masuk).' – '.$tgl($keluar)." ({$malam} malam)",
            'masuk' => $masuk->translatedFormat('l, j M Y'),
            'keluar' => $keluar->translatedFormat('l, j M Y'),
            'malam' => $malam,
            'kamar' => (int) $r->request->room_count,
            'tamu' => $r->pesertaInstansi(),
        ];
    }

    /** Pembuka pesan penolakan, sama di WhatsApp dan email (tanpa tanda tebal). */
    public static function pembukaDitolak(Reservation $r): string
    {
        $d = self::rincianPengajuan($r);

        return 'Terima kasih telah mengajukan reservasi di '.config('wisma.nama').". Mohon maaf, pengajuan {$r->reservation_code}"
            .($d['instansi'] ? " untuk {$d['instansi']}" : '').' belum dapat kami terima.';
    }

    /** Email pengajuan instansi ditolak: tanpa harga dan kode akses; tombol ke formulir pengajuan instansi. */
    private static function isiDitolak(Reservation $r, string $alasan): array
    {
        $d = self::rincianPengajuan($r);

        return [
            'jenis' => self::PENGAJUAN_DITOLAK,
            'label' => 'Pengajuan ditolak',
            'preheader' => "Pengajuan {$r->reservation_code} belum dapat kami terima · ".PesanBagikan::tanggalSingkat($r),
            'ikon' => 'silang',
            'judul' => 'Pengajuan belum dapat kami terima',
            'pembuka' => "Halo {$d['depan']}, ".lcfirst(self::pembukaDitolak($r)),
            'kode' => $r->reservation_code,
            'kodeAtas' => false,
            'uangMuka' => null,
            'jadwal' => ['masuk' => $d['masuk'], 'jamMasuk' => '', 'malam' => $d['malam'].' malam', 'keluar' => $d['keluar'], 'jamKeluar' => ''],
            'kamar' => [[
                'judul' => $d['kamar'].' kamar diajukan',
                'keterangan' => $d['tamu'] ? "{$d['tamu']} orang" : '',
                'harga' => null,
                'label' => [],
            ]],
            'pembayaran' => null,
            'akses' => null,
            'peringatan' => null,
            'checkIn' => [],
            'ubahBatal' => null,
            'tombol' => 'Ajukan kembali',
            'tombolBawah' => true,
            'cadangan' => false,
            'url' => route('instansi'),
            'peta' => null,
            'alamat' => KontakWisma::alamat(),
            'telepon' => KontakWisma::telepon(),
            'nama' => config('wisma.nama'),
            'alasan' => trim($alasan) !== '' ? trim($alasan) : null,
            'tautanKedua' => ['label' => 'Lihat rincian pengajuan', 'url' => $r->urlStatus()],
        ];
    }

    /**
     * Satu baris per kamar: "Standard Room · Twin Single", "2 dewasa · extra bed" atau "tanpa tambahan", dan harga
     * (biaya kamar + tambahan; tidak untuk Bagikan).
     *
     * @return list<array{judul: string, keterangan: string, harga: ?string, label: list<string>}>
     */
    private static function kamar(Reservation $r, bool $denganHarga): array
    {
        $kamar = PesanBagikan::daftarKamar($r)->values();
        $tamu = $r->pembagianTamuAngka();
        $tamu = count($tamu) === $kamar->count() ? $tamu : [];

        return $kamar->map(function (ReservationRoom $k, int $n) use ($tamu, $denganHarga) {
            $tambahan = PesanBagikan::tambahan($k);
            $biayaTambahan = (float) ($k->tambahan?->items->sum('subtotal') ?? 0);

            return [
                'judul' => $k->roomType->name.($k->room ? ' · '.Room::labelKasur($k->room->bed_type) : ''),
                'keterangan' => collect([
                    isset($tamu[$n]) ? PesanBagikan::teksTamu($tamu[$n]['dewasa'], $tamu[$n]['anak']) : null,
                    $tambahan ?: 'tanpa tambahan',
                ])->filter()->join(' · '),
                'harga' => $denganHarga ? self::rp($k->biaya() + $biayaTambahan) : null,
                'label' => [],
            ];
        })->all();
    }

    /**
     * Baris kamar email menunggu bayar: "Kamar 101 · Standard Room · Twin Single", "2 dewasa · sarapan untuk 3 orang"
     * (sarapan termasuk kasur kamar + 1 per extra bed + sarapan tambahan), dan label per tambahan ("Extra bed × 1", "Sarapan tambahan 1 orang").
     *
     * @return list<array{judul: string, keterangan: string, harga: ?string, label: list<string>}>
     */
    private static function kamarRinci(Reservation $r, bool $denganHarga): array
    {
        $kamar = PesanBagikan::daftarKamar($r)->values();
        $tamu = $r->pembagianTamuAngka();
        $tamu = count($tamu) === $kamar->count() ? $tamu : [];

        return $kamar->map(function (ReservationRoom $k, int $n) use ($tamu, $denganHarga) {
            $items = $k->tambahan?->items ?? collect();
            $sarapanTambahan = (int) $items->filter(fn ($i) => $i->service?->code === Service::SARAPAN_TAMBAHAN)->sum('quantity');

            return [
                'judul' => collect([$k->room ? 'Kamar '.$k->room->room_number : null, $k->roomType->name, $k->room ? Room::labelKasur($k->room->bed_type) : null])
                    ->filter()->join(' · '),
                'keterangan' => collect([
                    isset($tamu[$n]) ? PesanBagikan::teksTamu($tamu[$n]['dewasa'], $tamu[$n]['anak']) : null,
                    'sarapan untuk '.TambahanKamar::jumlahSarapan($k->roomType, (int) $items->sum('quantity') - $sarapanTambahan, $sarapanTambahan, $k->room?->bed_type).' orang',
                ])->filter()->join(' · '),
                'harga' => $denganHarga ? self::rp($k->biaya() + (float) $items->sum('subtotal')) : null,
                'label' => $items->map(fn ($i) => $i->service?->code === Service::SARAPAN_TAMBAHAN
                    ? TambahanKamar::NAMA['sarapan'].' '.(int) $i->quantity.' orang'
                    : TambahanKamar::NAMA['extra'].' × '.(int) $i->quantity)->values()->all(),
            ];
        })->all();
    }

    /**
     * Pengajuan instansi belum punya baris kamar (ditetapkan Manager saat persetujuan): satu baris jumlah kamar yang
     * diajukan, tanpa harga. Bila baris kamar sudah ada, daftarnya tanpa harga.
     *
     * @return list<array{judul: string, keterangan: string, harga: ?string, label: list<string>}>
     */
    private static function kamarPengajuan(Reservation $r): array
    {
        if (PesanBagikan::daftarKamar($r)->isNotEmpty()) {
            return self::kamarRinci($r, false);
        }
        $peserta = $r->pesertaInstansi();

        return [[
            'judul' => ($r->request?->room_count ?? 0).' kamar diajukan',
            'keterangan' => collect([$peserta ? "{$peserta} orang" : null, 'tipe dan nomor kamar ditetapkan saat persetujuan'])->filter()->join(' · '),
            'harga' => null,
            'label' => [],
        ]];
    }

    /**
     * Pembayaran email menunggu bayar: total, uang muka yang dibayar sekarang (tembaga, tebal), dan sisa di resepsionis.
     *
     * @return array{baris: list<array{label: string, nilai: string, gaya: string}>, catatan: ?string}
     */
    private static function pembayaranMenunggu(Reservation $r): array
    {
        $total = (float) $r->stayInvoice?->total_amount;
        $dp = (float) $r->dp_amount_required;

        return [
            'baris' => [
                ['label' => 'Total menginap', 'nilai' => self::rp($total), 'gaya' => 'biasa'],
                ['label' => 'Uang muka (bayar sekarang)', 'nilai' => self::rp($dp), 'gaya' => 'tembaga'],
                ['label' => 'Sisa dibayar di resepsionis', 'nilai' => self::rp(max(0, $total - $dp)), 'gaya' => 'tebal'],
            ],
            'catatan' => null,
        ];
    }

    /**
     * Rincian pembayaran untuk pemesan: total, uang muka (metode dan waktu), sisa di resepsionis, dan catatan lampiran.
     * Instansi: skema tagihan.
     *
     * @return array{baris: list<array{label: string, nilai: string, gaya: string}>, catatan: ?string}
     */
    private static function pembayaran(Reservation $r, bool $instansi, bool $adaLampiran): array
    {
        if ($instansi) {
            return [
                'baris' => [['label' => 'Tagihan mengikuti skema '.($r->institution?->ringkasSkema() ?? 'instansi'), 'nilai' => '', 'gaya' => 'biasa']],
                'catatan' => $adaLampiran ? 'Bukti pemesanan terlampir dalam bentuk PDF.' : null,
            ];
        }
        $nota = $r->stayInvoice;
        $dp = $r->dpDibayar();
        $bayar = Payment::whereIn('invoice_id', $r->invoices()->select('id'))->where('payment_purpose', 'down_payment')
            ->where('transaction_type', 'payment')->where('status', 'success')->orderByDesc('paid_at')->first();

        return [
            'baris' => array_values(array_filter([
                ['label' => 'Total menginap', 'nilai' => self::rp($nota?->total_amount), 'gaya' => 'biasa'],
                $dp > 0 ? ['label' => collect(['Uang muka', $bayar?->labelMetode(), $bayar?->paid_at ? $bayar->paid_at->translatedFormat('j M, H.i').' WITA' : null])->filter()->join(' · '),
                    'nilai' => '−'.self::rp($dp), 'gaya' => 'hijau'] : null,
                ['label' => 'Sisa dibayar di resepsionis', 'nilai' => self::rp($nota?->sisa() ?? 0), 'gaya' => 'tebal'],
            ])),
            'catatan' => $adaLampiran && $nota ? "Nota {$nota->invoice_number} terlampir dalam bentuk PDF." : null,
        ];
    }
}
