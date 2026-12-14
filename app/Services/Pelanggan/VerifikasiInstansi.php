<?php

namespace App\Services\Pelanggan;

use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Reservasi\ReservasiService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Verifikasi instansi oleh Manager, sekali per instansi, lewat telepon ke nomor kantor resmi yang dicari sendiri (bukan
 * nomor PIC). Status Terverifikasi (institutions.verified_at) menjadi syarat skema kredit (Institution::bolehKredit).
 *
 * Tidak ada tabel log khusus instansi: verifikasi dan pembatalannya dicatat di reservation_logs reservasi instansi itu
 * (pengajuan yang masih menunggu, atau reservasi terakhirnya) dan di log aplikasi.
 */
class VerifikasiInstansi
{
    public const MIN_CATATAN = 10;

    /** Cara konfirmasi PIC sebagai pegawai instansi (awal catatan pic_confirmation_note). */
    public const CARA_KONFIRMASI = [
        'telepon' => 'Telepon ke kantor resmi',
        'surat' => 'Surat tugas mencantumkan nama',
        'ditempat' => 'Surat tugas dilihat langsung, PIC dikonfirmasi di tempat',
    ];

    public function __construct(private ReservasiService $reservasi) {}

    public function verifikasi(Institution $instansi, string $catatan, User $oleh): Institution
    {
        Gate::forUser($oleh)->authorize('verify-institution');
        $catatan = $this->periksaCatatan($catatan, 'catatanVerifikasi', 'Isi catatan verifikasi minimal '.self::MIN_CATATAN.' karakter, misalnya nomor kantor yang ditelepon dan siapa yang menjawab.');

        return DB::transaction(function () use ($instansi, $catatan, $oleh) {
            $instansi->update(['verified_at' => now(), 'verified_by' => $oleh->id, 'verification_note' => mb_substr($catatan, 0, 255)]);
            $this->catat($instansi, $oleh, 'Instansi '.$instansi->name.' diverifikasi: '.$catatan);

            return $instansi;
        });
    }

    /**
     * Verifikasi dua tingkat, tingkat kedua: Manager mengonfirmasi penanggung jawab $pic sebagai pegawai $instansi, sekali,
     * lewat telepon ke kantor resmi atau surat tugas yang mencantumkan namanya. Konfirmasi hanya berlaku untuk $instansi
     * (pic_confirmed_institution_id). Catatan = cara + keterangan (minimal MIN_CATATAN karakter), dicatat di reservation_logs
     * pengajuan PIC itu untuk instansi ini (atau reservasi terakhirnya).
     */
    public function konfirmasiPic(Customer $pic, Institution $instansi, string $cara, string $keterangan, User $oleh): Customer
    {
        Gate::forUser($oleh)->authorize('verify-institution');
        if (! array_key_exists($cara, self::CARA_KONFIRMASI)) {
            throw ValidationException::withMessages(['caraKonfirmasi' => 'Pilih cara konfirmasi.']);
        }
        $keterangan = $this->periksaCatatan($keterangan, 'catatanKonfirmasi', 'Isi keterangan konfirmasi minimal '.self::MIN_CATATAN.' karakter, misalnya nomor kantor yang ditelepon dan siapa yang membenarkan.');
        $catatan = mb_substr(self::CARA_KONFIRMASI[$cara].': '.$keterangan, 0, 255);

        return DB::transaction(function () use ($pic, $instansi, $catatan, $oleh) {
            $pic->update(['pic_confirmed_at' => now(), 'pic_confirmed_by' => $oleh->id, 'pic_confirmed_institution_id' => $instansi->id, 'pic_confirmation_note' => $catatan]);
            $this->catatPic($pic, $instansi, $oleh, 'PIC '.$pic->full_name.' dikonfirmasi sebagai pegawai '.$instansi->name.'. '.$catatan);

            return $pic;
        });
    }

    /** Batalkan konfirmasi PIC (alasan wajib): hak instansi terverifikasi tidak berlaku lagi untuk PIC ini. */
    public function batalkanKonfirmasiPic(Customer $pic, string $alasan, User $oleh): Customer
    {
        Gate::forUser($oleh)->authorize('verify-institution');
        $alasan = $this->periksaCatatan($alasan, 'alasanKonfirmasi', 'Isi alasan pembatalan konfirmasi minimal '.self::MIN_CATATAN.' karakter.');
        $instansi = $pic->pic_confirmed_institution_id ? Institution::find($pic->pic_confirmed_institution_id) : $pic->institution;

        return DB::transaction(function () use ($pic, $instansi, $alasan, $oleh) {
            $pic->update(['pic_confirmed_at' => null, 'pic_confirmed_by' => null, 'pic_confirmed_institution_id' => null,
                'pic_confirmation_note' => mb_substr('Konfirmasi dibatalkan: '.$alasan, 0, 255)]);
            $this->catatPic($pic, $instansi, $oleh, 'Konfirmasi PIC '.$pic->full_name.($instansi ? ' ('.$instansi->name.')' : '').' dibatalkan: '.$alasan);

            return $pic;
        });
    }

    public function batalkanVerifikasi(Institution $instansi, string $alasan, User $oleh): Institution
    {
        Gate::forUser($oleh)->authorize('verify-institution');
        $alasan = $this->periksaCatatan($alasan, 'alasanVerifikasi', 'Isi alasan pembatalan verifikasi minimal '.self::MIN_CATATAN.' karakter.');

        return DB::transaction(function () use ($instansi, $alasan, $oleh) {
            $instansi->update(['verified_at' => null, 'verified_by' => null, 'verification_note' => mb_substr('Verifikasi dibatalkan: '.$alasan, 0, 255)]);
            $this->catat($instansi, $oleh, 'Verifikasi instansi '.$instansi->name.' dibatalkan: '.$alasan);

            return $instansi;
        });
    }

    private function periksaCatatan(string $teks, string $kunci, string $pesan): string
    {
        $teks = trim((string) preg_replace('/\s+/', ' ', $teks));
        if (mb_strlen($teks) < self::MIN_CATATAN) {
            throw ValidationException::withMessages([$kunci => $pesan]);
        }

        return $teks;
    }

    /** Log konfirmasi PIC: pengajuan PIC ini yang masih menunggu, atau reservasi terakhirnya (instansi ini dulu). */
    private function catatPic(Customer $pic, ?Institution $instansi, User $oleh, string $catatan): void
    {
        $dasar = Reservation::where('customer_id', $pic->id);
        $reservasi = (clone $dasar)->where('status', 'waiting_approval')->get();
        if ($reservasi->isEmpty()) {
            $terakhir = ($instansi ? (clone $dasar)->where('institution_id', $instansi->id)->latest('id')->first() : null) ?? (clone $dasar)->latest('id')->first();
            $reservasi = collect(array_filter([$terakhir]));
        }
        if ($reservasi->isEmpty() && $instansi) {
            $this->catat($instansi, $oleh, $catatan);

            return;
        }
        foreach ($reservasi as $r) {
            $this->reservasi->catat($r, null, $oleh, $catatan);
        }
        Log::info('Konfirmasi PIC', ['pelanggan' => $pic->id, 'instansi' => $instansi?->id, 'oleh' => $oleh->id, 'catatan' => $catatan]);
    }

    private function catat(Institution $instansi, User $oleh, string $catatan): void
    {
        $reservasi = Reservation::where('institution_id', $instansi->id)->where('status', 'waiting_approval')->get();
        if ($reservasi->isEmpty() && ($terakhir = Reservation::where('institution_id', $instansi->id)->latest('id')->first())) {
            $reservasi = collect([$terakhir]);
        }
        foreach ($reservasi as $r) {
            $this->reservasi->catat($r, null, $oleh, $catatan);
        }
        Log::info('Verifikasi instansi', ['instansi' => $instansi->id, 'oleh' => $oleh->id, 'catatan' => $catatan]);
    }
}
