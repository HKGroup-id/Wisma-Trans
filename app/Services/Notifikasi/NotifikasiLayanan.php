<?php

namespace App\Services\Notifikasi;

use App\Models\HallBooking;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Notifications\PesanReservasi;
use App\Services\Keuangan\NotaPdf;
use App\Services\Layanan\AulaService;
use App\Services\Layanan\JadwalResto;
use App\Services\Layanan\LaundryService;
use App\Services\Layanan\PesananMakananService;
use App\Support\InfoLaundry;
use App\Support\KirimNanti;
use App\Support\PesanWa;
use App\Support\TeksWa;
use Illuminate\Support\Facades\Cache;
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
        $o->loadMissing('items.service', 'invoice.payments', 'customer', 'reservationRoom.room');
        $nama = $o->customer?->full_name;
        $item = $o->items->first();
        $kamar = $o->reservationRoom?->room?->room_number;
        $menginap = $o->order_type === 'in_house';
        $pesan = PesanWa::judul('Pesanan laundry', $o->order_code);
        $belumBayar = $o->payment_mode === 'pay_now' && ! $o->sudahDibayar();
        $berat = Str::after((string) $item?->note, 'Berat ');
        // Dipesan tamu di luar jam penerimaan (InfoLaundry::diLuarJam): kabar jemput/antar mengikuti jam buka
        $luarJam = $o->created_by === null && InfoLaundry::diLuarJam($o->order_date);

        match (true) {
            $o->status === 'pending' => $pesan->sapa($nama, 'pesanan laundry Anda sudah kami terima. '.match (true) {
                $luarJam => InfoLaundry::teksLuarJam($menginap, $kamar),
                (bool) $kamar => "Petugas kami menjemput cucian ke kamar {$kamar}.",
                default => 'Silakan antar cucian ke resepsionis '.config('wisma.nama').'.',
            })
                ->bagian('Rincian', [
                    'Tarif' => PesanWa::rp($item?->unit_price).'/kg, minimal '.LaundryService::kg(LaundryService::MIN_KG),
                    'Tagihan' => 'dihitung setelah cucian ditimbang',
                ]),
            // Bayar sekarang: cucian baru dikerjakan setelah dibayar
            LaundryService::menungguBayar($o) => $pesan->sapa($nama, "cucian Anda {$berat}, tagihan ".PesanWa::rp($o->invoice?->total_amount)
                .'. Mohon dibayar agar cucian segera kami kerjakan. Bayar online lewat tautan di bawah, atau tunai/QRIS di resepsionis.'),
            $o->status === 'in_progress' => $pesan->sapa($nama, 'cucian Anda sudah ditimbang.')
                ->bagian('Rincian', [
                    'Berat' => $berat,
                    'Tagihan' => PesanWa::rp($item?->subtotal).match (true) {
                        $o->payment_mode === 'charge_to_room' => ' (ditagihkan ke kamar'.($kamar ? " {$kamar}" : '').')',
                        default => ' (sudah dibayar)',
                    },
                    'Perkiraan selesai' => PesanWa::waktu(LaundryService::perkiraanSelesai($o)),
                ]),
            $o->status === 'ready' => $pesan->sapa($nama, 'cucian Anda sudah selesai. '
                .($menginap ? "Petugas kami mengantarnya ke kamar {$kamar}." : 'Silakan ambil di resepsionis '.config('wisma.nama').'.'))
                ->bagian('Rincian', ['Tagihan' => $belumBayar ? PesanWa::rp($o->invoice?->total_amount).' (dibayar saat mengambil)' : null])
                ->paragraf($menginap ? null : InfoLaundry::BATAS_SIMPAN),
            default => $pesan->sapa($nama, 'status pesanan laundry Anda: '.Str::lcfirst($o->keadaanTamu()[1] ?? $o->status).'.'),
        };

        return $pesan->tautan($o->status === 'in_progress' && $belumBayar ? 'Pantau dan bayar' : 'Pantau pesanan', $o->urlStatus())
            ->penutupTamu()->teks();
    }

    public function laundry(ServiceOrder $o): void
    {
        $this->kirim($o->customer?->phone, $this->teksLaundry($o), $o->order_code);
    }

    /** Setelah laundry bayar sekarang lunas: "Pembayaran diterima, cucian sedang kami kerjakan. Perkiraan selesai …". */
    public function teksLaundryDibayar(ServiceOrder $o): string
    {
        $o->loadMissing('invoice.payments', 'customer');

        return PesanWa::judul('Pesanan laundry', $o->order_code)
            ->sapa($o->customer?->full_name, 'pembayaran diterima, cucian sedang kami kerjakan. Perkiraan selesai '.PesanWa::waktu(LaundryService::perkiraanSelesai($o)).'.')
            ->tautan('Pantau pesanan', $o->urlStatus())
            ->penutupTamu()->teks();
    }

    /**
     * Nota laundry bayar sekarang baru lunas (tunai di laundry, Nota, atau Midtrans): kabar ke tamu, sekali per pesanan
     * (penanda cache). Hanya cucian yang masih dikerjakan (in_progress).
     */
    public static function laundryDibayar(int $notaId): void
    {
        $o = ServiceOrder::with('items.service', 'invoice.payments', 'customer')->where('invoice_id', $notaId)->first();
        if (! $o || $o->jenisLayanan() !== 'laundry' || $o->payment_mode !== 'pay_now' || $o->status !== 'in_progress' || ! $o->sudahDibayar()) {
            return;
        }
        if (Cache::add('terkirim:laundry-bayar:'.$o->id, true, now()->addDays(30))) {
            $self = app(self::class);
            $self->kirim($o->customer?->phone, $self->teksLaundryDibayar($o), $o->order_code);
        }
    }

    /** Pesanan tamu luar dibatalkan otomatis karena cucian tidak diantar (LaundryService::batalkanTidakDiantar). */
    public function teksLaundryTidakDiantar(ServiceOrder $o): string
    {
        return PesanWa::judul('Pesanan laundry dibatalkan', $o->order_code)
            ->sapa($o->customer?->full_name, "pesanan laundry {$o->order_code} kami batalkan karena cucian belum diantar dalam "
                .LaundryService::JAM_BATAL_TIDAK_DIANTAR.' jam. Silakan pesan lagi bila masih membutuhkan.')
            ->tautan('Pesan laundry', route('laundry.pesan', ['jenis' => 'luar']))
            ->penutupTamu()->teks();
    }

    public function laundryTidakDiantar(ServiceOrder $o): void
    {
        $this->kirim($o->customer?->phone, $this->teksLaundryTidakDiantar($o), $o->order_code);
    }

    /** Pengingat ambil cucian tamu luar (LaundryService::perluDiingatkanAmbil). */
    public function teksIngatkanAmbil(ServiceOrder $o): string
    {
        return PesanWa::judul('Pesanan laundry', $o->order_code)
            ->sapa($o->customer?->full_name, 'cucian Anda sudah selesai sejak '.PesanWa::tanggal($o->updated_at)
                .' dan masih kami simpan di resepsionis. '.InfoLaundry::BATAS_SIMPAN)
            ->tautan('Pantau pesanan', $o->urlStatus())
            ->penutupTamu()->teks();
    }

    public function ingatkanAmbil(ServiceOrder $o): void
    {
        $this->kirim($o->customer?->phone, $this->teksIngatkanAmbil($o), $o->order_code);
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
                        'Halo '.Str::before((string) $o->customer->full_name, ' ').',', PesanWa::barisEmail($teks), 'Pantau pesanan', $o->urlStatus()));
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
                        'Halo '.Str::before((string) $o->customer->full_name, ' ').',', PesanWa::barisEmail($teks), 'Lihat pesanan', $o->urlStatus()));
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
            'Jadwal' => $b->jadwal().' WITA',
            'Peserta' => $b->participant_count ? $b->participant_count.' orang' : null,
            'Keperluan' => TeksWa::aman($b->purpose) ?: null,
        ];
    }

    /**
     * Pesan sewa aula menurut status, atau $peristiwa 'dp' (uang muka diterima) / 'lunas' (pembayaran lunas). Setiap
     * pesan memuat tautan halaman pemesanan (HallBooking::urlPesanan) untuk melihat status dan membayar.
     */
    public function teksAula(HallBooking $b, ?string $peristiwa = null): string
    {
        $b->loadMissing('hall', 'customer', 'invoice', 'reservation');
        $nama = $b->customer?->full_name;
        $aula = $b->hall?->name ?? 'Aula';
        $jadwal = $b->jadwal().' WITA';
        $rp = fn ($n) => PesanWa::rp($n);
        $pesan = PesanWa::judul('Sewa aula', $b->booking_code);
        $j = $b->status === 'confirmed' ? AulaService::jadwalBayar($b) : null;

        match (true) {
            $peristiwa === 'dp' && $j !== null => $pesan->sapa($nama, 'uang muka '.$rp($j['dibayar']).' untuk sewa '.$aula.' pada '.$jadwal.' sudah kami terima.')
                ->paragraf('Sisanya '.$rp($j['sisa']).' paling lambat '.PesanWa::waktu($j['batas_lunas']).'.'),
            $peristiwa === 'lunas' => $pesan->sapa($nama, 'pembayaran sewa '.$aula.' untuk '.$jadwal.' sudah lunas ('.$rp($b->rental_price).'). Sampai jumpa di hari acara.'),
            $b->status === 'pending' => $pesan->sapa($nama, 'pengajuan sewa '.$aula.' untuk '.$jadwal.' sudah kami terima. Manager kami akan menghubungi Anda paling lambat '
                .PesanWa::waktu(AulaService::batasKeputusan($b)).' untuk menyepakati harga.')
                ->bagian('Rincian', self::rincianAula($b)),
            $b->status === 'confirmed' => $pesan->sapa($nama, 'sewa '.$aula.' untuk '.$jadwal.' sudah disetujui dengan harga '.$rp($b->rental_price).'.')
                ->bagian('Rincian', self::rincianAula($b))
                ->paragraf(match ($j['tahap']) {
                    'reservasi' => 'Biaya sewa masuk tagihan reservasi '.$b->reservation?->reservation_code.'.',
                    'lunas' => 'Pembayaran '.$rp($j['dibayar']).' sudah kami terima. Sewa sudah lunas.',
                    'dp' => 'Mohon bayar uang muka '.$rp($j['nominal']).' paling lambat '.PesanWa::waktu($j['batas_uang_muka']).'. Sisanya '
                        .$rp($j['total'] - $j['uang_muka']).' paling lambat '.PesanWa::waktu($j['batas_lunas']).'.',
                    default => ($j['dibayar'] > 0 ? 'Pembayaran '.$rp($j['dibayar']).' sudah kami terima. Mohon lunasi sisanya '.$rp($j['sisa'])
                        : 'Mohon lunasi '.$rp($j['sisa'])).' paling lambat '.PesanWa::waktu($j['batas_lunas']).'.',
                })
                ->paragraf(in_array($j['tahap'], ['dp', 'pelunasan'], true) ? 'Anda bisa membayar online lewat tautan di bawah, atau langsung di resepsionis '.config('wisma.nama').'.' : null),
            $b->status === 'rejected' => $pesan->sapa($nama, 'mohon maaf, pengajuan sewa '.$aula.' untuk '.$jadwal.' belum dapat kami terima.')
                ->bagian('Rincian', self::rincianAula($b))
                ->bagian('Alasan', [preg_match('/Ditolak: (.+)$/m', (string) $b->note, $m) ? TeksWa::aman($m[1]) : null]),
            $b->status === 'cancelled' => $pesan->sapa($nama, 'sewa '.$aula.' untuk '.$jadwal.' dibatalkan.')
                ->bagian('Rincian', self::rincianAula($b))
                ->bagian('Alasan', [TeksWa::aman($b->alasanAkhir()) ?: null])
                ->paragraf(self::teksDanaBatal($b)),
            default => $pesan->sapa($nama, 'terima kasih sudah memakai '.$aula.' '.config('wisma.nama').'.'),
        };
        if (! in_array($b->status, ['rejected', 'completed'], true) || $peristiwa !== null) {
            $pesan->tautan($b->status === 'confirmed' && in_array($j['tahap'] ?? '', ['dp', 'pelunasan'], true) ? 'Bayar online' : 'Lihat pemesanan', $b->id ? $b->urlPesanan() : null);
        }

        return $pesan->penutupTamu()->teks();
    }

    /** Uang yang dikembalikan atau hangus setelah pembatalan (dari nota aula). */
    private static function teksDanaBatal(HallBooking $b): ?string
    {
        $nota = $b->invoice;
        if (! $nota || $b->reservation_id) {
            return null;
        }
        $kembali = (float) Payment::where('invoice_id', $nota->id)->where('transaction_type', 'refund')->whereIn('status', ['pending', 'success'])->sum('amount');
        $hangus = $nota->status !== 'cancelled' ? (float) $nota->total_amount : 0.0;

        return trim(($hangus > 0 ? 'Uang muka '.PesanWa::rp($hangus).' tidak dikembalikan. ' : '')
            .($kembali > 0 ? PesanWa::rp($kembali).' kami kembalikan kepada Anda. Staf kami akan menghubungi Anda bila perlu data rekening.' : '')) ?: null;
    }

    /** WhatsApp (dan email bila ada) sewa aula. */
    public function aula(HallBooking $b, ?string $peristiwa = null): void
    {
        $teks = $this->teksAula($b, $peristiwa);
        $this->kirim($b->customer?->phone, $teks, $b->booking_code);
        if ($email = $b->customer?->email) {
            $url = $b->urlPesanan();
            KirimNanti::jalankan(function () use ($b, $email, $teks, $url) {
                try {
                    Notification::route('mail', $email)->notify(new PesanReservasi('Sewa aula '.$b->booking_code.' · '.$b->label(),
                        'Halo '.Str::before((string) $b->customer->full_name, ' ').',', PesanWa::barisEmail($teks), 'Lihat pemesanan', $url));
                } catch (Throwable $e) {
                    Log::warning('Email aula gagal', ['kode' => $b->booking_code, 'pesan' => $e->getMessage()]);
                }
            });
        }
    }

    /**
     * Setelah nota aula dibayar (manual atau Midtrans): "uang muka diterima" atau "lunas", sekali per tahap
     * (penanda cache, sama dengan pemberitahuan lunas pesanan).
     */
    public static function aulaDibayar(int $notaId): void
    {
        $b = HallBooking::with('invoice', 'hall', 'customer')->where('invoice_id', $notaId)->first();
        if (! $b || $b->status !== 'confirmed' || ! $b->invoice) {
            return;
        }
        $peristiwa = $b->invoice->status === 'paid' ? 'lunas' : 'dp';
        if ($peristiwa === 'dp' && AulaService::jadwalBayar($b)['tahap'] === 'dp') {
            return; // belum mencapai uang muka
        }
        if (Cache::add('terkirim:aula-bayar:'.$b->id.':'.$peristiwa, true, now()->addDays(60))) {
            app(self::class)->aula($b, $peristiwa);
        }
    }

    /** Pemesanan aula dibatalkan otomatis karena uang muka atau pelunasan lewat batas (AulaService::batalkanBelumLunas). */
    public function teksAulaBelumLunas(HallBooking $b): string
    {
        $b->loadMissing('hall', 'customer', 'invoice');

        return PesanWa::judul('Sewa aula dibatalkan', $b->booking_code)
            ->sapa($b->customer?->full_name, 'sewa '.($b->hall?->name ?? 'aula').' untuk '.$b->jadwal().' WITA dibatalkan.')
            ->bagian('Alasan', [TeksWa::aman($b->alasanAkhir()) ?: null])
            ->paragraf($b->id ? self::teksDanaBatal($b) : null)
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
                        'Halo '.Str::before((string) $b->customer->full_name, ' ').',', PesanWa::barisEmail($teks), 'Pesan aula lagi', route('aula')));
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
