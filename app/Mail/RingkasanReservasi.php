<?php

namespace App\Mail;

use App\Models\Reservation;
use App\Services\Reservasi\EmailRingkasan;
use App\Services\Reservasi\PesanBagikan;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email ringkasan reservasi (HTML berbasis tabel lebar 600px dengan CSS inline, tanpa emoji, ditambah versi teks biasa):
 * reservasi menunggu uang muka, pengajuan instansi diterima, uang muka diterima, pengajuan instansi disetujui atau ditolak,
 * dan menu Bagikan. Isinya dari EmailRingkasan::isi(); logo dan ikon disematkan ($message->embed) agar tetap tampil walau APP_URL
 * masih localhost.
 */
class RingkasanReservasi extends Mailable
{
    use Queueable, SerializesModels;

    /** Logo krem untuk kepala email berlatar cokelat. */
    public const LOGO = 'ds/logo/wismatrans-landscape-cream-clear.png';

    /** Ikon jam (lingkaran krem-oranye) untuk email yang menunggu pembayaran atau pemeriksaan; PNG karena Gmail tidak menampilkan SVG. */
    public const IKON_JAM = 'ds/img/email/ikon-jam.png';

    /** Reservasi online dibuat, menunggu uang muka: ke pemesan. */
    public static function menungguBayar(Reservation $r): self
    {
        return new self("Selesaikan pembayaran uang muka · {$r->reservation_code}", EmailRingkasan::isi($r, EmailRingkasan::MENUNGGU_BAYAR));
    }

    /** Pengajuan instansi diterima, menunggu pemeriksaan Manager: ke narahubung. */
    public static function pengajuanDiterima(Reservation $r): self
    {
        return new self("Pengajuan reservasi {$r->reservation_code} sedang kami periksa", EmailRingkasan::isi($r, EmailRingkasan::PENGAJUAN_DITERIMA));
    }

    /**
     * @param  array  $isi  EmailRingkasan::isi()
     * @param  array{0: string, 1: string}|null  $lampiran  [isi berkas, nama berkas] PDF
     */
    public function __construct(
        public string $subjek,
        public array $isi,
        public ?array $lampiran = null,
    ) {}

    /** Uang muka diterima: ke pemesan, nota PDF terlampir. */
    public static function uangMuka(Reservation $r, ?array $lampiran = null): self
    {
        return new self("Reservasi {$r->reservation_code} terkonfirmasi · ".PesanBagikan::tanggalSingkat($r),
            EmailRingkasan::isi($r, EmailRingkasan::UANG_MUKA, adaLampiran: $lampiran !== null), $lampiran);
    }

    /** Pengajuan instansi disetujui: ke narahubung, bukti pemesanan PDF terlampir. */
    public static function disetujui(Reservation $r, ?array $lampiran = null): self
    {
        return new self("Reservasi {$r->reservation_code} terkonfirmasi · ".PesanBagikan::tanggalSingkat($r),
            EmailRingkasan::isi($r, EmailRingkasan::DISETUJUI, adaLampiran: $lampiran !== null), $lampiran);
    }

    /** Reservasi langsung (FO) tersimpan dan terkonfirmasi: bukti reservasi dengan QR ke pemesan. */
    public static function langsung(Reservation $r): self
    {
        return new self("Reservasi {$r->reservation_code} terkonfirmasi · ".PesanBagikan::tanggalSingkat($r), EmailRingkasan::isi($r, EmailRingkasan::LANGSUNG));
    }

    /** Pengajuan instansi ditolak: ke narahubung, dengan alasan dan tombol ajukan kembali. */
    public static function ditolak(Reservation $r, string $alasan): self
    {
        return new self("Pengajuan {$r->reservation_code} belum dapat kami terima", EmailRingkasan::isi($r, EmailRingkasan::PENGAJUAN_DITOLAK, alasan: $alasan));
    }

    /** Menu Bagikan: ke alamat yang diisi pemesan, dengan tautan lihat bertanda tangan. */
    /** Tautan kelola (halaman status bertoken) yang diminta tamu dari halaman lihat saja Cek Pesanan. */
    public static function tautanKelola(Reservation $r): self
    {
        return new self("Tautan kelola reservasi {$r->reservation_code}", EmailRingkasan::isi($r, EmailRingkasan::TAUTAN_KELOLA));
    }

    public static function bagikan(Reservation $r, string $urlLihat): self
    {
        return new self(PesanBagikan::subjek($r), EmailRingkasan::isi($r, EmailRingkasan::BAGIKAN, $urlLihat));
    }

    /** Baris pembayaran untuk pemesan (null pada email Bagikan). */
    public function pembayaran(): ?array
    {
        return $this->isi['pembayaran'];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjek);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ringkasan-reservasi', text: 'mail.ringkasan-reservasi-teks', with: [
            ...$this->isi,
            'logo' => public_path(self::LOGO),
            'ikonJam' => public_path(self::IKON_JAM),
        ]);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return $this->lampiran
            ? [Attachment::fromData(fn () => $this->lampiran[0], $this->lampiran[1])->withMime('application/pdf')]
            : [];
    }
}
