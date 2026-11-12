<?php

namespace App\Services\Notifikasi;

use App\Models\HallBooking;
use App\Models\ServiceOrder;
use App\Notifications\PesanReservasi;
use App\Services\Keuangan\NotaPdf;
use App\Services\Layanan\AulaService;
use App\Services\Layanan\JadwalResto;
use App\Services\Layanan\LaundryService;
use App\Services\Layanan\PesananMakananService;
use App\Support\KirimNanti;
use App\Support\PesanWa;
use App\Support\TeksWa;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pemberitahuan WhatsApp untuk laundry, makanan, dan sewa aula, bergaya seragam (App\Support\PesanWa). Teksnya dipakai
 * juga untuk tombol kirim ulang (wa.me) di panel staf. Kegagalan kirim hanya dicatat di log.
 */
class NotifikasiLayanan
{
    public function __construct(private WhatsAppService $wa, private NotaPdf $notaPdf) {}

    /* ---------------- Laundry ---------------- */

    public function teksLaundry(ServiceOrder $o): string
    {
        $o->loadMissing('items.service', 'invoice', 'customer', 'reservationRoom.room');
        $nama = $o->customer?->full_name;
        $item = $o->items->first();
        $kamar = $o->reservationRoom?->room?->room_number;
        $pesan = PesanWa::judul('Pesanan laundry', $o->order_code);
        $belumBayar = $o->payment_mode === 'pay_now' && ! $o->sudahDibayar();

        match ($o->status) {
            'pending' => $pesan->sapa($nama, 'pesanan laundry Anda sudah kami terima. '
                .($kamar ? "Petugas kami menjemput cucian ke kamar {$kamar}." : 'Silakan antar cucian ke resepsionis '.config('wisma.nama').'.'))
                ->bagian('Rincian', [
                    'Tarif' => PesanWa::rp($item?->unit_price).'/kg, minimal '.LaundryService::kg(LaundryService::MIN_KG),
                    'Tagihan' => 'dihitung setelah cucian ditimbang',
                ]),
            'in_progress' => $pesan->sapa($nama, 'cucian Anda sudah ditimbang.')
                ->bagian('Rincian', [
                    'Berat' => Str::after((string) $item?->note, 'Berat '),
                    'Tagihan' => PesanWa::rp($item?->subtotal).match (true) {
                        $o->payment_mode === 'charge_to_room' => ' (ditagihkan ke kamar'.($kamar ? " {$kamar}" : '').')',
                        $o->sudahDibayar() => ' (sudah dibayar)',
                        default => ' (bayar online lewat tautan di bawah, atau tunai saat mengambil)',
                    },
                    'Perkiraan selesai' => PesanWa::waktu($o->updated_at?->copy()->addDay()),
                ]),
            'ready' => $pesan->sapa($nama, 'cucian Anda sudah selesai. '
                .($o->order_type === 'in_house' ? "Petugas kami mengantarnya ke kamar {$kamar}." : 'Silakan ambil di resepsionis '.config('wisma.nama').'.'))
                ->bagian('Rincian', ['Tagihan' => $belumBayar ? PesanWa::rp($o->invoice?->total_amount).' (dibayar saat mengambil)' : null]),
            default => $pesan->sapa($nama, 'status pesanan laundry Anda: '.Str::lcfirst($o->keadaanTamu()[1] ?? $o->status).'.'),
        };

        return $pesan->tautan($o->status === 'in_progress' && $belumBayar ? 'Pantau dan bayar' : 'Pantau pesanan', $o->urlStatus())
            ->penutupTamu()->teks();
    }

    public function laundry(ServiceOrder $o): void
    {
        $this->kirim($o->customer?->phone, $this->teksLaundry($o), $o->order_code);
    }

    /* ---------------- Makanan dan minuman ---------------- */

    /** "Antar ke kamar 205", "Makan di tempat, meja 5", "Ambil di tempat". */
    public static function penyajian(ServiceOrder $o): ?string
    {
        $kamar = $o->reservationRoom?->room?->room_number;
        $meja = $o->serving_type === 'dine_in' ? $o->nomorMeja() : null;

        return match (true) {
            $o->serving_type === 'room_service' && $kamar => "Antar ke kamar {$kamar}",
            $meja !== null => 'Makan di tempat, meja '.TeksWa::aman($meja),
            default => ServiceOrder::SERVING[$o->serving_type] ?? null,
        };
    }

    public function teksMakanan(ServiceOrder $o): string
    {
        $o->loadMissing('customer', 'reservationRoom.room');
        $kamar = $o->reservationRoom?->room?->room_number;
        $pesan = PesanWa::judul('Pesanan makanan', $o->order_code);

        if ($o->status === 'ready') {
            $pesan->sapa($o->customer?->full_name, 'pesanan Anda sudah siap. '.match ($o->serving_type) {
                'take_away' => 'Silakan ambil di restoran '.config('wisma.nama').'.',
                'room_service' => "Segera kami antar ke kamar {$kamar}.",
                default => ($meja = $o->nomorMeja()) !== null ? 'Segera kami sajikan di meja '.TeksWa::aman($meja).'.' : 'Segera kami sajikan di meja Anda.',
            });
        } else {
            $pesan->sapa($o->customer?->full_name, 'status pesanan Anda: '.Str::lcfirst($o->keadaanTamu()[1] ?? $o->status).'.');
        }
        // Bayar sekarang yang belum lunas: dapur belum memproses
        $pesan->paragraf($o->payment_mode === 'pay_now' && ! $o->sudahDibayar() && $o->status === 'pending' ? 'Pesanan diproses setelah pembayaran berhasil.' : null);

        return $pesan->tautan('Pantau pesanan', $o->urlStatus())->penutupTamu()->teks();
    }

    /** Pesan nanti dan pra-pesan: waktu disiapkan dan cara penyajian. */
    public function teksTerjadwal(ServiceOrder $o): string
    {
        $o->loadMissing('customer', 'reservationRoom.reservation', 'reservationRoom.room');
        $praPesan = $o->reservationRoom?->reservation && $o->reservationRoom->reservation->status !== 'checked_in';

        return PesanWa::judul('Pesanan terjadwal', $o->order_code)
            ->sapa($o->customer?->full_name, 'terima kasih sudah memesan. Pesanan Anda kami siapkan sesuai jadwal.')
            ->bagian('Rincian', [
                'Disiapkan' => PesanWa::waktu($o->order_date),
                'Penyajian' => self::penyajian($o),
            ])
            ->paragraf($praPesan && $o->serving_type === 'room_service' ? 'Pesanan diantar ke kamar setelah Anda check-in.' : null)
            ->paragraf($o->payment_mode === 'pay_now' && ! $o->sudahDibayar() ? 'Pesanan diproses setelah pembayaran berhasil.' : null)
            ->tautan('Pantau pesanan', $o->urlStatus())
            ->penutupTamu()->teks();
    }

    public function terjadwal(ServiceOrder $o): void
    {
        $this->kirim($o->customer?->phone, $this->teksTerjadwal($o), $o->order_code);
    }

    /**
     * Kabar pesanan siap: tamu luar, dan tamu menginap yang mengambil sendiri atau makan di tempat. Antar ke kamar tidak
     * dikirim (staf mengantar). Tamu tanpa nomor HP dilewati.
     */
    public function makanan(ServiceOrder $o): void
    {
        $o->loadMissing('customer');
        $kirim = $o->order_type === 'outside_guest' || in_array($o->serving_type, ['take_away', 'dine_in'], true);
        if ($kirim && $o->serving_type !== 'room_service' && filled($o->customer?->phone)) {
            $this->kirim($o->customer->phone, $this->teksMakanan($o), $o->order_code);
        }
    }

    /** Kalimat utama pesan lunas pesan nanti yang sudah mendapat WhatsApp terjadwal saat dibuat. */
    public static function teksLunasTerjadwal(ServiceOrder $o): string
    {
        return 'Pembayaran diterima, pesanan disiapkan pukul '.$o->order_date->format('H.i');
    }

    /**
     * Bukti pembayaran online pesanan makanan (PembayaranMidtrans::terapkan, sekali per pesanan): kode, menu, total, metode,
     * penyajian, perkiraan siap atau waktu disiapkan, tautan pantau dan nota PDF. Pesan nanti (sudah mendapat pesan
     * terjadwal saat dibuat) cukup kalimat singkat beserta tautannya.
     */
    public function teksLunas(ServiceOrder $o): string
    {
        $o->loadMissing('items.service', 'customer', 'reservationRoom.room', 'invoice.payments');
        $bayar = $o->invoice?->payments->where('transaction_type', 'payment')->where('status', 'success')->sortByDesc('paid_at')->first();
        $pesan = PesanWa::judul('Pembayaran diterima', $o->order_code);

        if (JadwalResto::terjadwal($o)) {
            $pesan->sapa($o->customer?->full_name, Str::lcfirst(self::teksLunasTerjadwal($o)).'.');
        } else {
            $siap = PesananMakananService::perkiraanSiap($o);
            $pesan->sapa($o->customer?->full_name, 'pembayaran pesanan Anda sudah kami terima. Pesanan langsung kami siapkan.')
                ->bagian('Rincian', [
                    'Menu' => TeksWa::aman(PesananMakananService::ringkasMenu($o)),
                    'Total' => PesanWa::rp(PesananMakananService::total($o)),
                    'Metode' => $bayar?->labelMetode(),
                    'Penyajian' => self::penyajian($o),
                    'Perkiraan siap' => $siap ? 'sekitar '.PesanWa::jam($siap).' WITA' : null,
                ]);
        }

        return $pesan->tautan('Pantau pesanan', $o->urlStatus())
            ->tautan($o->invoice ? "Nota {$o->invoice->invoice_number} (PDF)" : '', $o->invoice ? $this->notaPdf->tautan($o->invoice) : null)
            ->penutupTamu()->teks();
    }

    /** Kirim bukti pembayaran online lewat WhatsApp dan email (bila ada). Pemanggil memastikan hanya sekali per pesanan. */
    public function pesananLunas(ServiceOrder $o): void
    {
        $teks = $this->teksLunas($o);
        $this->kirim($o->customer?->phone, $teks, $o->order_code);
        if ($email = $o->customer?->email) {
            KirimNanti::jalankan(function () use ($o, $email, $teks) {
                try {
                    Notification::route('mail', $email)->notify(new PesanReservasi('Pembayaran pesanan '.$o->order_code.' diterima',
                        'Halo, '.Str::before((string) $o->customer->full_name, ' ').'.', PesanWa::barisEmail($teks), 'Pantau pesanan', $o->urlStatus()));
                } catch (Throwable $e) {
                    Log::warning('Email pembayaran pesanan gagal', ['kode' => $o->order_code, 'pesan' => $e->getMessage()]);
                }
            });
        }
    }

    /** Kalimat utama pemberitahuan pembayaran yang masuk setelah pesanan makanan dibatalkan karena lewat batas bayar. */
    public const TEKS_BAYAR_TERLAMBAT = 'Pembayaran diterima setelah batas waktu, pesanan sudah dibatalkan; dana akan dikembalikan.';

    public function teksBayarTerlambat(ServiceOrder $o, float $jumlah): string
    {
        $o->loadMissing('customer');

        return PesanWa::judul('Pesanan makanan', $o->order_code)
            ->sapa($o->customer?->full_name, Str::lcfirst(self::TEKS_BAYAR_TERLAMBAT))
            ->bagian('Rincian', ['Jumlah' => PesanWa::rp($jumlah)])
            ->tautan('Lihat pesanan', $o->urlStatus())
            ->penutupTamu()->teks();
    }

    /** Pembayaran terlambat (PembayaranMidtrans::terapkanPesanan): tamu diberi tahu lewat WhatsApp dan email. */
    public function bayarTerlambat(ServiceOrder $o, float $jumlah): void
    {
        $teks = $this->teksBayarTerlambat($o, $jumlah);
        $this->kirim($o->customer?->phone, $teks, $o->order_code);
        if ($email = $o->customer?->email) {
            KirimNanti::jalankan(function () use ($o, $email, $teks) {
                try {
                    Notification::route('mail', $email)->notify(new PesanReservasi('Pesanan '.$o->order_code.' dibatalkan, dana dikembalikan',
                        'Halo, '.Str::before((string) $o->customer->full_name, ' ').'.', PesanWa::barisEmail($teks), 'Lihat pesanan', $o->urlStatus()));
                } catch (Throwable $e) {
                    Log::warning('Email pembayaran terlambat gagal', ['kode' => $o->order_code, 'pesan' => $e->getMessage()]);
                }
            });
        }
    }

    /* ---------------- Aula ---------------- */

    /** *RINCIAN* sewa aula: aula, jadwal, peserta, keperluan. */
    private static function rincianAula(HallBooking $b): array
    {
        return [
            'Aula' => $b->hall?->name,
            'Jadwal' => PesanWa::rentangWaktu($b->start_at, $b->end_at),
            'Peserta' => $b->participant_count ? $b->participant_count.' orang' : null,
            'Keperluan' => TeksWa::aman($b->purpose) ?: null,
        ];
    }

    public function teksAula(HallBooking $b): string
    {
        $b->loadMissing('hall', 'customer', 'invoice');
        $nama = $b->customer?->full_name;
        $pesan = PesanWa::judul('Sewa aula', $b->booking_code);

        match ($b->status) {
            'pending' => $pesan->sapa($nama, 'pengajuan sewa aula Anda sudah kami terima.')
                ->bagian('Rincian', self::rincianAula($b))
                ->paragraf('Staf kami menghubungi Anda untuk membicarakan kebutuhan acara dan harga sewa.'),
            'confirmed' => $pesan->sapa($nama, 'sewa aula Anda terkonfirmasi.')
                ->bagian('Rincian', [...self::rincianAula($b), 'Harga sewa' => PesanWa::rp($b->rental_price)])
                ->paragraf($b->invoice ? AulaService::teksLunas($b) : 'Tagihan dikirim ke instansi bersama tagihan bulanannya.')
                ->tautan($b->invoice ? "Nota {$b->invoice->invoice_number} (PDF)" : '', $b->invoice ? $this->notaPdf->tautan($b->invoice) : null),
            'rejected' => $pesan->sapa($nama, 'mohon maaf, pengajuan sewa aula Anda belum dapat kami terima.')
                ->bagian('Rincian', self::rincianAula($b))
                ->bagian('Alasan', [preg_match('/Ditolak: (.+)$/m', (string) $b->note, $m) ? TeksWa::aman($m[1]) : null]),
            'cancelled' => $pesan->sapa($nama, 'sewa aula Anda dibatalkan.')
                ->bagian('Rincian', self::rincianAula($b)),
            default => $pesan->sapa($nama, 'terima kasih sudah memakai '.$b->hall->name.' '.config('wisma.nama').'.'),
        };

        return $pesan->penutupTamu()->teks();
    }

    public function aula(HallBooking $b): void
    {
        $this->kirim($b->customer?->phone, $this->teksAula($b), $b->booking_code);
    }

    /** Pemesanan aula perorangan dibatalkan otomatis karena belum lunas sampai batas H-1 (AulaService::batalkanBelumLunas). */
    public function teksAulaBelumLunas(HallBooking $b): string
    {
        $b->loadMissing('hall', 'customer');

        return PesanWa::judul('Sewa aula dibatalkan', $b->booking_code)
            ->sapa($b->customer?->full_name, 'pemesanan aula Anda dibatalkan karena belum dilunasi sampai '.PesanWa::waktu(AulaService::batasLunas($b)).'.')
            ->bagian('Rincian', self::rincianAula($b))
            ->tautan('Pesan aula lagi', route('aula'))
            ->penutupTamu()->teks();
    }

    public function aulaBelumLunas(HallBooking $b): void
    {
        $teks = $this->teksAulaBelumLunas($b);
        $this->kirim($b->customer?->phone, $teks, $b->booking_code);
        if ($email = $b->customer?->email) {
            KirimNanti::jalankan(function () use ($b, $email, $teks) {
                try {
                    Notification::route('mail', $email)->notify(new PesanReservasi('Pemesanan aula '.$b->booking_code.' dibatalkan',
                        'Halo, '.Str::before((string) $b->customer->full_name, ' ').'.', PesanWa::barisEmail($teks), 'Pesan aula lagi', route('aula')));
                } catch (Throwable $e) {
                    Log::warning('Email pembatalan aula gagal', ['kode' => $b->booking_code, 'pesan' => $e->getMessage()]);
                }
            });
        }
    }

    /** WhatsApp layanan, dikirim setelah respons (KirimNanti). */
    private function kirim(?string $hp, string $teks, string $kode): void
    {
        KirimNanti::jalankan(function () use ($hp, $teks, $kode) {
            try {
                $this->wa->kirim($hp, $teks);
            } catch (Throwable $e) {
                Log::warning('Notifikasi WhatsApp layanan gagal', ['kode' => $kode, 'pesan' => $e->getMessage()]);
            }
        });
    }
}
