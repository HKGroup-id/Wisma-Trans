<?php

namespace App\Services\Notifikasi;

use App\Models\HallBooking;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Notifications\PesanReservasi;
use App\Services\Keuangan\PengembalianDana;
use App\Support\KirimNanti;
use App\Support\PesanWa;
use App\Support\TeksWa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pemberitahuan ke semua Manager aktif lewat WhatsApp dan email saat pengajuan baru masuk (BPMN 4.2.1): pengajuan
 * reservasi instansi dan pengajuan sewa aula. Dipanggil setelah pengajuan tersimpan; gagal kirim hanya dicatat di log.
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

    /** Tamu mengisi rekening tujuan pengembalian: Manager dan Front Office diberi tahu agar dana ditransfer. */
    public function pengembalianSiap(Reservation $r, Payment $refund): void
    {
        $this->kirimSemua($this->teksPengembalianSiap($r, $refund), "Pengembalian {$r->reservation_code} siap ditransfer", 'Buka antrean pengembalian',
            route('staf.keuangan.pembayaran', ['tab' => 'refund']), null, ['manager', 'front_office']);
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

    public function teksPengajuanAula(HallBooking $b): string
    {
        $b->loadMissing('hall', 'customer');
        $dibuat = CarbonImmutable::parse($b->created_at ?? now())->setTimezone(config('app.timezone'));

        return PesanWa::judul('Pengajuan aula baru', $b->booking_code)
            ->bagian(null, [
                'Aula' => $b->hall->name,
                'Jadwal' => PesanWa::rentangWaktu($b->start_at, $b->end_at),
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

    /** $oleh: staf yang mencatat pengajuan (tidak dikirimi pemberitahuan atas catatannya sendiri). */
    public function pengajuanAula(HallBooking $b, ?User $oleh = null): void
    {
        $this->kirimSemua($this->teksPengajuanAula($b), "Pengajuan sewa aula baru {$b->booking_code}", 'Tinjau pengajuan', route('staf.aula-pemesanan'), $oleh);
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
