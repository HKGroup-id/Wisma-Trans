<?php

namespace App\Services\Notifikasi;

use App\Models\HallBooking;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\User;
use App\Notifications\PesanReservasi;
use App\Services\Kamar\SaranKamar;
use App\Services\Keuangan\PengembalianDana;
use App\Services\Layanan\AulaService;
use App\Services\Reservasi\ReservasiService;
use App\Support\KirimNanti;
use App\Support\PesanWa;
use App\Support\TeksWa;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pemberitahuan ke semua Manager aktif lewat WhatsApp dan email saat pengajuan baru masuk (BPMN 4.2.1): pengajuan
 * reservasi instansi dan pengajuan sewa aula; juga kamar instansi yang sudah ditetapkan lalu masuk perbaikan. Dipanggil setelah pengajuan tersimpan; gagal kirim hanya dicatat di log.
 */
class NotifikasiManager
{
    public function __construct(private WhatsAppService $wa) {}

    /**
     * @param  list<string>  $peran  kode peran penerima (bawaan Manager)
     * @return Collection<int, User>
     */
    public static function penerima(?User $kecuali = null, array $peran = ['manager']): Collection
    {
        return User::where('is_active', true)->whereHas('roles', fn ($q) => $q->whereIn('code', $peran))
            ->when($kecuali, fn ($q) => $q->whereKeyNot($kecuali->id))->get();
    }

    /** Pengembalian dana siap ditransfer: jumlah dan rekening tersamar (nomor lengkap hanya di Keuangan › Pembayaran). */
    public function teksPengembalianSiap(Reservation $r, Payment $refund): string
    {
        $r->loadMissing('customer');
        $rek = PengembalianDana::rekening($refund);

        return PesanWa::judul('Pengembalian dana', $r->reservation_code)
            ->pembuka('Tamu sudah mengisi rekening tujuan. Pengembalian dana siap ditransfer.')
            ->bagian('Rincian', [
                'Jumlah' => PesanWa::rp($refund->amount),
                'Tujuan' => $rek ? $rek['bank'].' '.$rek['samar'].' a.n. '.TeksWa::aman($rek['nama']) : null,
                'Tamu' => TeksWa::aman($r->customer?->full_name),
            ])
            ->tautan('Proses', route('staf.keuangan.pembayaran', ['tab' => 'refund']))
            ->teks();
    }

    /** Tamu mengisi rekening tujuan pengembalian: Manager diberi tahu agar dana ditransfer. */
    public function pengembalianSiap(Reservation $r, Payment $refund): void
    {
        $this->kirimSemua($this->teksPengembalianSiap($r, $refund), "Pengembalian {$r->reservation_code} siap ditransfer", 'Buka antrean pengembalian',
            // Pengembalian dana diproses Manager saja (gate process-refund)
            route('staf.keuangan.pembayaran', ['tab' => 'refund']), null, ['manager']);
    }

    /** Tautan yang langsung membuka pengajuan itu di panel staf (PengajuanInstansi, ?buka=kode). */
    public static function urlPengajuanInstansi(Reservation $r): string
    {
        return route('staf.pengajuan-instansi', ['buka' => $r->reservation_code]);
    }

    /**
     * Pesan WhatsApp pengajuan instansi untuk Manager: judul tebal berkode, baris MENDESAK bila check-in hari ini atau
     * besok, rincian menginap, kamar diminta per tipe, skema tagihan instansi, catatan (maks 200 karakter), pemohon,
     * waktu diajukan, dan tautan langsung ke pengajuannya. Teks dari pemohon dibersihkan dari tanda format WhatsApp.
     */
    public function teksPengajuanInstansi(Reservation $r): string
    {
        $r->loadMissing('request', 'customer', 'institution', 'rooms.roomType');
        $masuk = CarbonImmutable::parse($r->request->check_in_date);
        $keluar = CarbonImmutable::parse($r->request->check_out_date);
        $tgl = fn (CarbonImmutable $t) => $t->translatedFormat('D, j M Y');
        $jumlah = (int) $r->request->room_count;
        $hari = (int) today()->diffInDays($masuk->startOfDay(), false);
        $mendesak = match ($hari) {
            0 => 'hari ini',
            1 => 'besok',
            default => null,
        };

        // Rincian per tipe bila kamar sudah tercatat; pemohon di situs belum memilih tipe
        $tipe = $r->rooms->groupBy(fn ($k) => $k->roomType?->name ?? 'Tipe lain')->map->count();
        $kamar = $tipe->isNotEmpty()
            ? $tipe->map(fn ($n, $nama) => "- {$n} {$nama}")->join("\n")
            : "{$jumlah} kamar, tipe belum ditentukan";
        $catatan = Str::limit(TeksWa::aman(Str::squish($r->catatanTamu())), 200);
        $dibuat = CarbonImmutable::parse($r->created_at ?? now())->setTimezone(config('app.timezone'));

        $pesan = PesanWa::judul('Pengajuan instansi baru', $r->reservation_code);
        if ($mendesak) {
            $pesan->pembuka("*MENDESAK: check-in {$mendesak}*");
        }

        return $pesan
            ->bagian(null, [
                'Instansi' => TeksWa::aman($r->institution?->name ?? $r->instansiTulis() ?? '-'),
                'Menginap' => $tgl($masuk).' – '.$tgl($keluar).' ('.(int) $masuk->diffInDays($keluar).' malam)',
                'Tamu' => ($r->pesertaInstansi() ?? '-').' orang',
            ])
            ->bagian("Kamar diminta ({$jumlah})", [$kamar])
            ->bagian(null, [
                'Skema tagihan' => $r->institution ? $r->institution->ringkasSkema() : 'Instansi baru, skema belum ditentukan',
                'Catatan pemohon' => $catatan,
            ])
            ->bagian(null, [
                'Pemohon' => TeksWa::aman($r->customer?->full_name).' · '.$r->customer?->phone,
                'Diajukan' => PesanWa::waktu($dibuat),
            ])
            ->tautan('Tinjau pengajuan', self::urlPengajuanInstansi($r))
            ->teks();
    }

    public function pengajuanInstansi(Reservation $r): void
    {
        $this->kirimSemua($this->teksPengajuanInstansi($r), "Pengajuan instansi baru {$r->reservation_code}", 'Tinjau pengajuan', self::urlPengajuanInstansi($r));
    }

    /** Pengingat sekali: pengajuan instansi belum diproses lewat JAM_PROSES_PENGAJUAN jam (kamar belum ditahan). */
    public function teksPengajuanLewatBatas(Reservation $r): string
    {
        $r->loadMissing('customer', 'institution', 'request');
        $masuk = $r->masuk();

        return PesanWa::judul('Pengajuan instansi lewat '.ReservasiService::JAM_PROSES_PENGAJUAN.' jam', $r->reservation_code)
            ->pembuka('Pengajuan ini belum diputuskan ('.Str::lcfirst(ReservasiService::teksLamaMenunggu($r)).'). Kamar belum ditahan, jadi bisa keburu habis.')
            ->bagian(null, [
                'Instansi' => TeksWa::aman($r->institution?->name ?? $r->instansiTulis() ?? '-'),
                'Menginap' => $masuk ? ReservasiService::rentang($masuk, $r->keluar()) : null,
                'Diajukan' => PesanWa::waktu(CarbonImmutable::parse($r->created_at ?? now())->setTimezone(config('app.timezone'))),
            ])
            ->tautan('Tinjau pengajuan', self::urlPengajuanInstansi($r))
            ->teks();
    }

    public function pengajuanLewatBatas(Reservation $r): void
    {
        $this->kirimSemua($this->teksPengajuanLewatBatas($r), "Pengajuan instansi {$r->reservation_code} belum diproses lewat ".ReservasiService::JAM_PROSES_PENGAJUAN.' jam',
            'Tinjau pengajuan', self::urlPengajuanInstansi($r));
    }

    /** Reservasi instansi batal otomatis karena uang muka tidak dibayar sampai batasnya. */
    public function teksInstansiBatalUangMuka(Reservation $r): string
    {
        $r->loadMissing('customer', 'institution', 'request');

        return PesanWa::judul('Reservasi instansi dibatalkan', $r->reservation_code)
            ->pembuka(Str::ucfirst(NotifikasiReservasi::teksBatalUangMuka($r)))
            ->bagian(null, [
                'Instansi' => TeksWa::aman($r->institution?->name ?? $r->instansiTulis() ?? '-'),
                'Menginap' => $r->masuk() ? ReservasiService::rentang($r->masuk(), $r->keluar()) : null,
                'Uang muka' => PesanWa::rp($r->dp_amount_required),
                'Narahubung' => TeksWa::aman($r->customer?->full_name).' · '.$r->customer?->phone,
            ])
            ->tautan('Lihat reservasi', route('staf.reservasi.detail', ['kode' => $r->reservation_code]))
            ->teks();
    }

    public function instansiBatalUangMuka(Reservation $r): void
    {
        $this->kirimSemua($this->teksInstansiBatalUangMuka($r), "Reservasi instansi {$r->reservation_code} batal, uang muka tidak dibayar", 'Lihat reservasi',
            route('staf.reservasi.detail', ['kode' => $r->reservation_code]));
    }

    /**
     * Kamar instansi yang sudah ditetapkan (belum check-in) masuk perbaikan: "Kamar 112 diperbaiki sejak 1 Des.
     * RSV-0272 (2–4 Des) perlu kamar pengganti." Perbaikan tidak punya tanggal selesai, jadi yang disebut tanggal mulainya.
     *
     * @param  Collection<int, ReservationRoom>  $baris
     */
    public function teksKamarInstansiDiperbaiki(Room $kamar, Collection $baris, ?CarbonInterface $sejak = null): string
    {
        $sejak ??= today();
        $daftar = $baris->map(fn (ReservationRoom $b) => $b->reservation->reservation_code.' ('.SaranKamar::rentangPendek($b->check_in_date, $b->check_out_date).')');

        return PesanWa::judul('Perlu kamar pengganti', 'Kamar '.$kamar->room_number)
            ->pembuka("Kamar {$kamar->room_number} diperbaiki sejak ".$sejak->translatedFormat('j M').'. '
                .$daftar->join(', ').' perlu kamar pengganti.')
            ->tautan('Ganti kamar', route('staf.reservasi.detail', ['kode' => $baris->first()->reservation->reservation_code, 'ganti' => $baris->first()->id]))
            ->teks();
    }

    /** @param  Collection<int, ReservationRoom>  $baris */
    public function kamarInstansiDiperbaiki(Room $kamar, Collection $baris, ?CarbonInterface $sejak = null): void
    {
        if ($baris->isEmpty()) {
            return;
        }
        $b = $baris->first();
        $this->kirimSemua($this->teksKamarInstansiDiperbaiki($kamar, $baris, $sejak), "Kamar {$kamar->room_number} diperbaiki, perlu kamar pengganti", 'Ganti kamar',
            route('staf.reservasi.detail', ['kode' => $b->reservation->reservation_code, 'ganti' => $b->id]));
    }

    public function teksPengajuanAula(HallBooking $b): string
    {
        $b->loadMissing('hall', 'customer');
        $dibuat = CarbonImmutable::parse($b->created_at ?? now())->setTimezone(config('app.timezone'));

        return PesanWa::judul('Pengajuan aula baru', $b->booking_code)
            ->bagian(null, [
                'Aula' => $b->hall->name,
                'Jadwal' => $b->jadwal().' WITA',
                'Peserta' => ($b->participant_count ?? '-').' orang',
                'Keperluan' => TeksWa::aman($b->purpose) ?: '-',
            ])
            ->bagian(null, [
                'Penyewa' => TeksWa::aman($b->customer?->full_name).' · '.$b->customer?->phone,
                'Diajukan' => PesanWa::waktu($dibuat),
            ])
            ->tautan('Tinjau', route('staf.aula-pemesanan'))
            ->teks();
    }

    /** Pengingat sekali: pengajuan aula sudah menunggu AulaService::JAM_PENGINGAT jam dan belum diputuskan. */
    public function teksPengingatAula(HallBooking $b): string
    {
        $b->loadMissing('hall', 'customer');

        return PesanWa::judul('Pengajuan aula belum diputuskan', $b->booking_code)
            ->pembuka('Pengajuan aula '.$b->booking_code.' dari '.TeksWa::aman($b->customer?->full_name).' untuk '.$b->jadwal()
                .' WITA belum diputuskan. Batas keputusan '.PesanWa::waktu(AulaService::batasKeputusan($b)).'.')
            ->bagian(null, [
                'Aula' => $b->hall?->name,
                'Penyewa' => TeksWa::aman($b->customer?->full_name).' · '.$b->customer?->phone,
            ])
            ->tautan('Tinjau', route('staf.aula-pemesanan', ['buka' => $b->id]))
            ->teks();
    }

    public function pengingatAula(HallBooking $b): void
    {
        $this->kirimSemua($this->teksPengingatAula($b), "Pengajuan aula {$b->booking_code} belum diputuskan", 'Tinjau pengajuan', route('staf.aula-pemesanan', ['buka' => $b->id]));
    }

    /** $oleh: staf yang mencatat pengajuan (tidak dikirimi pemberitahuan atas catatannya sendiri). */
    public function pengajuanAula(HallBooking $b, ?User $oleh = null): void
    {
        $this->kirimSemua($this->teksPengajuanAula($b), "Pengajuan sewa aula baru {$b->booking_code}", 'Tinjau pengajuan', route('staf.aula-pemesanan'), $oleh);
    }

    /**
     * Tagihan instansi menunggu diterbitkan (draft tagihan bulanan baru, atau nota jatuh tempo setelah check-out):
     * nomor, instansi, total, dan tautan halamannya.
     *
     * @param  list<array{nomor: string, instansi: ?string, total: float, url: string}>  $tagihan
     */
    public function teksTagihanMenungguTerbit(array $tagihan): string
    {
        $daftar = collect($tagihan)->map(fn ($t) => $t['nomor'].' · '.TeksWa::aman($t['instansi'] ?? 'Instansi').' · '.PesanWa::rp($t['total']));
        $satu = count($tagihan) === 1;

        return PesanWa::judul('Tagihan instansi menunggu diterbitkan', $satu ? $tagihan[0]['nomor'] : count($tagihan).' tagihan')
            ->pembuka('Periksa isinya, lalu tekan Terbitkan dan kirim. Tagihan belum dikirim ke instansi.')
            ->daftar('Tagihan', $daftar)
            ->tautan('Periksa', $satu ? $tagihan[0]['url'] : route('staf.keuangan.tagihan-bulanan'))
            ->teks();
    }

    /** Satu WhatsApp ringkas ke semua Manager aktif (tanpa email), setelah respons. */
    public function tagihanMenungguTerbit(array $tagihan): void
    {
        if ($tagihan === []) {
            return;
        }
        $teks = $this->teksTagihanMenungguTerbit($tagihan);
        KirimNanti::jalankan(function () use ($teks) {
            foreach (self::penerima() as $m) {
                try {
                    $this->wa->kirim($m->phone, $teks);
                } catch (Throwable $e) {
                    Log::warning('Pemberitahuan tagihan menunggu terbit gagal', ['user' => $m->id, 'pesan' => $e->getMessage()]);
                }
            }
        });
    }

    /**
     * Baris email dari teks WhatsApp yang sama (PesanWa::barisEmail).
     *
     * @return list<string>
     */
    public static function barisEmail(string $teks): array
    {
        return PesanWa::barisEmail($teks);
    }

    /** WhatsApp dan email ke tiap Manager; baris email mengikuti teks WhatsApp (tautan diganti tombol). */
    private function kirimSemua(string $teks, string $subjek, string $tombol, string $url, ?User $kecuali = null, array $peran = ['manager']): void
    {
        // Setelah respons (KirimNanti): tamu atau staf yang mengajukan tidak menunggu pengiriman
        KirimNanti::jalankan(fn () => $this->kirimSemuaSekarang($teks, $subjek, $tombol, $url, $kecuali, $peran));
    }

    private function kirimSemuaSekarang(string $teks, string $subjek, string $tombol, string $url, ?User $kecuali, array $peran): void
    {
        foreach (self::penerima($kecuali, $peran) as $m) {
            try {
                $this->wa->kirim($m->phone, $teks);
            } catch (Throwable $e) {
                Log::warning('Pemberitahuan Manager via WhatsApp gagal', ['user' => $m->id, 'subjek' => $subjek, 'pesan' => $e->getMessage()]);
            }
            try {
                $m->notify(new PesanReservasi($subjek, 'Halo '.Str::before($m->name, ' ').',', self::barisEmail($teks), $tombol, $url));
            } catch (Throwable $e) {
                Log::warning('Pemberitahuan Manager via email gagal', ['user' => $m->id, 'subjek' => $subjek, 'pesan' => $e->getMessage()]);
            }
        }
    }
}
