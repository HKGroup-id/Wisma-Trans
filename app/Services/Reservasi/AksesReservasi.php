<?php

namespace App\Services\Reservasi;

use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\User;
use App\Support\Phone;
use App\Support\TokenAkses;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Satu pintu akses layanan tamu (Resto dan Laundry) lewat TOKEN RESERVASI (reservations.access_token).
 *
 * Tautan /resto?reservasi={kode}&t={token} dan /laundry/pesan?reservasi={kode}&t={token}: token dicocokkan dengan
 * hash_equals, token salah dibatasi 10 kali per menit per IP. Isian "Token reservasi" di tab Tamu menginap memakai
 * cocokkanToken() (hanya reservasi terkonfirmasi atau check-in). Tautan atau token yang cocok menyimpan id reservasi di session,
 * jadi tamu bisa berpindah Resto ↔ Laundry tanpa token ulang. Akun yang masuk dan memiliki reservasi tetap bisa memesan
 * tanpa tautan. Setiap pesanan memeriksa ulang status reservasi dan baris kamarnya di server (lihat tahap()).
 *
 * Verifikasi nomor WhatsApp: setelah token cocok, pengunjung yang bukan akun pemilik reservasi diminta nomor WhatsApp pemesan
 * (customers.phone, dinormalkan seperti Phone::normalize). Sekali cocok, status terverifikasi disimpan di session untuk
 * reservasi itu (Resto dan Laundry tidak meminta ulang). Batas 5 nomor salah per reservasi per 15 menit. Nomor WhatsApp tamu
 * yang dikirimi tautan saat check-in hanya tercatat tersamar, jadi tidak dipakai. baris() menolak pesanan sebelum terverifikasi.
 *
 * | Status reservasi                          | Resto                          | Laundry                         |
 * |-------------------------------------------|--------------------------------|---------------------------------|
 * | pending_payment, waiting_approval, rejected | tidak bisa                   | tidak bisa                      |
 * | confirmed                                 | pra-pesan (terjadwal)          | token diterima, kirim nonaktif  |
 * | checked_in                                | pesan sekarang/nanti, ke kamar | bisa, ke kamar                  |
 * | checked_out, cancelled, no_show           | "Masa menginap sudah selesai"  | tidak bisa                      |
 */
class AksesReservasi
{
    public const SESI = 'akses_reservasi';

    /** Batas token salah per IP per menit. */
    public const BATAS = 10;

    public const TOKEN_SALAH = 'Tautan reservasi tidak valid. Buka ulang tautan dari WhatsApp atau email reservasi Anda.';

    public const BELUM = 'Pesan layanan ke kamar tersedia setelah reservasi terkonfirmasi. Anda tetap bisa memesan sebagai tamu luar.';

    public const SELESAI = 'Masa menginap sudah selesai.';

    public const LAUNDRY_NANTI = 'Laundry bisa dipesan setelah check-in.';

    public const TOKEN_TIDAK_COCOK = 'Token tidak cocok.';

    public const TOKEN_TIDAK_BISA = 'Token ini tidak bisa dipakai untuk memesan saat ini.';

    public const TANPA_AKSES = 'Token ada di email/WhatsApp bukti pemesanan dan halaman reservasi.';

    public const SESI_HP = 'akses_reservasi_hp';

    /** Batas nomor WhatsApp salah per reservasi dalam DETIK_HP detik. */
    public const BATAS_HP = 5;

    public const DETIK_HP = 900;

    public const MINTA_HP = 'Masukkan nomor WhatsApp pemesan';

    /** Batal, ubah tanggal, dan rekening pengembalian lewat token: nomor WhatsApp pemesan harus dikonfirmasi dulu. */
    public const PERLU_HP_KELOLA = 'Konfirmasi nomor WhatsApp pemesan terlebih dahulu.';

    public const HP_SALAH = 'Nomor tidak cocok dengan data reservasi.';

    public const PERLU_HP = 'Konfirmasi nomor WhatsApp pemesan dulu.';

    public const TIDAK_BOLEH = 'Kamar ini tidak bisa dipakai untuk memesan. Buka ulang tautan reservasi Anda.';

    /** Nilai parameter tautan sebagai teks; array atau nilai lain (?reservasi[]=…) dianggap kosong. */
    public static function teks(mixed $nilai): string
    {
        return is_string($nilai) ? $nilai : '';
    }

    /** Tahap layanan menurut status reservasi: belum | prapesan | menginap | selesai. */
    public static function tahap(Reservation $r): string
    {
        return match ($r->status) {
            'confirmed' => 'prapesan',
            'checked_in' => 'menginap',
            'checked_out', 'cancelled', 'no_show' => 'selesai',
            default => 'belum',
        };
    }

    /** Keterangan untuk tamu menurut tahap dan layanan; null bila layanan bisa dipesan. */
    public static function keterangan(Reservation $r, string $layanan = 'resto'): ?string
    {
        return match (self::tahap($r)) {
            'belum' => self::BELUM,
            'selesai' => self::SELESAI,
            'prapesan' => $layanan === 'laundry' ? self::LAUNDRY_NANTI : null,
            default => null,
        };
    }

    /**
     * Isian "Token reservasi" di Resto dan Laundry ("h3et-867w", "H3ET867W"): dirapikan, lalu dicocokkan dengan hash_equals
     * hanya pada reservasi terkonfirmasi atau check-in. Batas 10 percobaan per menit per IP (429 dengan sisa detik).
     * Hasil cocok disimpan di session.
     *
     * @throws ValidationException kunci "token"
     */
    public function cocokkanToken(string $isian, string $ip): Reservation
    {
        $kunci = 'akses-reservasi:'.$ip;
        if (RateLimiter::tooManyAttempts($kunci, self::BATAS)) {
            throw ValidationException::withMessages(['token' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($kunci).' detik.'])->status(429);
        }
        RateLimiter::hit($kunci, 60);

        $token = TokenAkses::rapikan($isian);
        $cari = fn (array $status) => strlen($token) === 8
            ? Reservation::whereNotNull('access_token')->whereIn('status', $status)
                ->lazyById(200)->first(fn (Reservation $r) => hash_equals((string) $r->access_token, $token))
            : null;
        $r = $cari(['confirmed', 'checked_in']);
        if (! $r || $this->kamarAktif($r)->isEmpty()) {
            // Token reservasi yang belum terkonfirmasi, selesai, batal, atau tidak datang: pesannya beda dari token salah
            $lain = $r ?? $cari(['pending_payment', 'waiting_approval', 'rejected', 'checked_out', 'cancelled', 'no_show']);
            throw ValidationException::withMessages(['token' => $lain ? self::TOKEN_TIDAK_BISA : self::TOKEN_TIDAK_COCOK]);
        }
        session()->put(self::SESI, $r->id);

        return $r;
    }

    /**
     * Reservasi aktif (terkonfirmasi dengan kamar berlaku, atau check-in) yang boleh dipakai memesan: dari session
     * (tautan atau token), ditambah milik akun yang masuk. Yang dari session di urutan pertama.
     *
     * @return Collection<int, Reservation>
     */
    public function daftarAktif(?User $user): Collection
    {
        $id = $this->reservasiSesi();
        if (! $id && ! $user) {
            return collect();
        }

        return Reservation::with('rooms.room', 'rooms.roomType', 'customer')
            ->whereIn('status', ['confirmed', 'checked_in'])
            ->where(fn ($q) => $q->whereKey($id ?? 0)
                ->when($user, fn ($q) => $q->orWhereHas('customer', fn ($c) => $c->where('user_id', $user->id))))
            ->get()
            ->filter(fn (Reservation $r) => $this->kamarAktif($r)->isNotEmpty())
            ->sortBy(fn (Reservation $r) => [$r->id === $id ? 0 : 1, $r->id])
            ->values();
    }

    /** Baris kamar yang bisa dipesani: check-in (menginap) atau belum batal/pindah (pra-pesan). */
    public function kamarAktif(Reservation $r): Collection
    {
        return $r->rooms->filter(fn (ReservationRoom $b) => self::barisBerlaku($r, $b))->values();
    }

    /**
     * Ringkasan reservasi untuk Resto dan Laundry: kode, nama pemesan disamarkan ("Rachel A."), tanggal menginap,
     * status, dan kamar ("Kamar 302 · Standard Room", atau nama tipe bila nomor belum ditetapkan).
     *
     * @return array{kode: string, nama: string, tanggal: string, tahap: string, status: string, kamar: list<array{id: int, label: string, nomor: ?string}>}
     */
    public function ringkas(Reservation $r): array
    {
        $tahap = self::tahap($r);

        return [
            'kode' => $r->reservation_code,
            'nama' => self::samarkanNama((string) $r->customer?->full_name),
            'tanggal' => ReservasiService::rentang($r->masuk(), $r->keluar()),
            'tahap' => $tahap,
            'status' => $tahap === 'menginap' ? 'Sedang menginap' : 'Belum check-in · pra-pesan',
            'kamar' => $this->kamarAktif($r)->sortBy(fn (ReservationRoom $b) => [$b->room?->room_number ?? 'zzz', $b->id])
                ->map(fn (ReservationRoom $b) => [
                    'id' => $b->id,
                    'label' => $b->room ? 'Kamar '.$b->room->room_number.' · '.$b->roomType?->name : (string) $b->roomType?->name,
                    'nomor' => $b->room?->room_number,
                ])->values()->all(),
        ];
    }

    /** "Rachel Amanda Putri" menjadi "Rachel A."; satu kata tetap. */
    public static function samarkanNama(string $nama): string
    {
        $kata = preg_split('/\s+/', trim($nama), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return match (count($kata)) {
            0 => 'Tamu',
            1 => $kata[0],
            default => $kata[0].' '.mb_strtoupper(mb_substr($kata[1], 0, 1)).'.',
        };
    }

    /**
     * Buka tautan reservasi. Dengan token: dicocokkan hash_equals (token salah dihitung ke batas per IP). Tanpa token:
     * hanya akun pemilik. Hasilnya disimpan di session, apa pun statusnya (status diperiksa saat dipakai).
     *
     * @throws ValidationException kunci "akses"; status 429 bila terlalu banyak token salah
     */
    public function buka(string $kode, ?string $token, ?User $user, string $ip): Reservation
    {
        $kunci = 'akses-reservasi:'.$ip;
        if (RateLimiter::tooManyAttempts($kunci, self::BATAS)) {
            throw ValidationException::withMessages(['akses' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($kunci).' detik.'])->status(429);
        }

        $r = Reservation::with('customer')->where('reservation_code', strtoupper(trim($kode)))->first();
        $token = TokenAkses::rapikan((string) $token);
        $cocok = $r && ($token !== ''
            ? filled($r->access_token) && hash_equals((string) $r->access_token, $token)
            : $user !== null && $r->customer?->user_id === $user->id);
        if (! $cocok) {
            if ($token !== '') {
                RateLimiter::hit($kunci, 60);
            }
            throw ValidationException::withMessages(['akses' => self::TOKEN_SALAH]);
        }
        session()->put(self::SESI, $r->id);

        return $r;
    }

    public function lupakan(): void
    {
        session()->forget(self::SESI);
    }

    public static function pemilik(Reservation $r, ?User $user): bool
    {
        return $user !== null && $r->customer?->user_id === $user->id;
    }

    /** Nomor WhatsApp pemesan sudah dikonfirmasi di session ini untuk reservasi $r. */
    public function hpTerverifikasi(Reservation $r): bool
    {
        return in_array($r->id, array_map('intval', (array) session(self::SESI_HP, [])), true);
    }

    /** Akses lewat token (bukan akun pemilik) yang belum mengonfirmasi nomor WhatsApp pemesan. */
    public function perluVerifikasiHp(Reservation $r, ?User $user): bool
    {
        return ! self::pemilik($r, $user) && ! $this->hpTerverifikasi($r);
    }

    /** Petunjuk tersamar nomor pemesan, misalnya "0852•••••090"; null bila nomor tidak ada. */
    public static function petunjukHp(Reservation $r): ?string
    {
        $hp = Phone::normalize((string) $r->customer?->phone);

        return strlen($hp) >= 8 ? substr($hp, 0, 4).str_repeat('•', strlen($hp) - 7).substr($hp, -3) : null;
    }

    /**
     * Cocokkan nomor WhatsApp yang diketik dengan nomor pemesan (hash_equals setelah dinormalkan). Cocok: disimpan di session.
     *
     * @throws ValidationException kunci "hp"; status 429 bila sudah 5 kali salah dalam 15 menit
     */
    public function verifikasiHp(Reservation $r, string $isian, ?User $user): void
    {
        if (! $this->perluVerifikasiHp($r, $user)) {
            return;
        }
        $kunci = 'verifikasi-hp:'.$r->id;
        if (RateLimiter::tooManyAttempts($kunci, self::BATAS_HP)) {
            throw ValidationException::withMessages(['hp' => 'Terlalu banyak percobaan. Coba lagi dalam '.max(1, (int) ceil(RateLimiter::availableIn($kunci) / 60)).' menit.'])->status(429);
        }
        $hp = Phone::normalize($isian);
        $sah = array_filter([Phone::normalize((string) $r->customer?->phone)], fn ($n) => strlen($n) >= 8);
        if (strlen($hp) < 8 || ! collect($sah)->contains(fn (string $n) => hash_equals($n, $hp))) {
            RateLimiter::hit($kunci, self::DETIK_HP);
            throw ValidationException::withMessages(['hp' => self::HP_SALAH]);
        }
        self::tandaiHp($r);
    }

    /**
     * Tandai nomor WhatsApp pemesan sudah dikonfirmasi di session ini: setelah verifikasiHp cocok, atau di perangkat yang
     * baru saja membuat reservasi/pengajuan (pemesan baru mengetik nomornya sendiri, jadi tidak ditanya lagi).
     */
    public static function tandaiHp(Reservation $r): void
    {
        session()->put(self::SESI_HP, array_values(array_unique([...array_map('intval', (array) session(self::SESI_HP, [])), $r->id])));
    }

    /** Id reservasi dari tautan yang tersimpan di session (statusnya belum tentu masih berhak). */
    public function reservasiSesi(): ?int
    {
        $id = session(self::SESI);

        return is_numeric($id) ? (int) $id : null;
    }

    /** Reservasi dari session, dengan kamar dan pelanggan. */
    public function reservasi(): ?Reservation
    {
        $id = $this->reservasiSesi();

        return $id ? Reservation::with('rooms.room', 'rooms.roomType', 'customer')->find($id) : null;
    }

    /**
     * Pemeriksaan ulang di server sebelum pesanan disimpan: baris kamar milik reservasi di session ini atau akun yang
     * masuk, dan statusnya sesuai tabel (pra-pesan: reservasi terkonfirmasi, baris belum batal/pindah; menginap:
     * reservasi dan baris check-in). Null bila tidak boleh.
     */
    public function baris(?User $user, int $barisId): ?ReservationRoom
    {
        $baris = ReservationRoom::with('reservation.customer', 'room')->find($barisId);
        $r = $baris?->reservation;
        if (! $baris || ! $r || ! self::barisBerlaku($r, $baris)) {
            return null;
        }

        // Lewat token: nomor WhatsApp pemesan harus sudah dikonfirmasi; akun pemilik tidak perlu
        return ($this->reservasiSesi() === $r->id && $this->hpTerverifikasi($r)) || self::pemilik($r, $user) ? $baris : null;
    }

    public static function barisBerlaku(Reservation $r, ReservationRoom $baris): bool
    {
        return match (self::tahap($r)) {
            'prapesan' => ! in_array($baris->status, ['cancelled', 'moved'], true),
            'menginap' => $baris->status === 'checked_in',
            default => false,
        };
    }

    /**
     * Kunci reservasi dan baris kamar di dalam transaksi pesanan, lalu periksa ulang statusnya: check-in, check-out,
     * atau pembatalan yang berjalan bersamaan tidak boleh melewatkan pesanan ini. $tahap: tahap saat pesanan diperiksa
     * (prapesan | menginap); harus tetap sama.
     *
     * @throws ValidationException kunci "kamar"
     */
    public static function kunci(int $barisId, string $tahap): ReservationRoom
    {
        $baris = ReservationRoom::find($barisId);
        $r = $baris ? Reservation::whereKey($baris->reservation_id)->lockForUpdate()->first() : null;
        $baris = $baris ? ReservationRoom::whereKey($barisId)->lockForUpdate()->first() : null;
        if (! $baris || ! $r || self::tahap($r) !== $tahap || ! self::barisBerlaku($r, $baris)) {
            throw ValidationException::withMessages(['kamar' => self::TIDAK_BOLEH]);
        }

        return $baris->setRelation('reservation', $r->load('customer'));
    }
}
