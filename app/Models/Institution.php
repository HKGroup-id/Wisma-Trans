<?php

namespace App\Models;

use App\Services\Pelanggan\HitunganPelanggan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Instansi pelanggan (B2B) beserta skema penagihan bawaannya. */
class Institution extends Model
{
    public const SKEMA = [
        // Nilai internal 'upfront' tetap; artinya sisa tagihan dibayar langsung, paling lambat saat check-out
        'upfront' => 'Bayar langsung (lunas saat check-out)',
        'monthly_fixed_date' => 'Tagihan bulanan',
        'due_after_checkout' => 'Jatuh tempo setelah check-out',
    ];

    /** Keterangan singkat skema penagihan (panel Setujui, Pelanggan > Instansi). */
    public const KETERANGAN_SKEMA = [
        'upfront' => 'Sisa tagihan dibayar langsung oleh penanggung jawab, paling lambat saat check-out.',
        'monthly_fixed_date' => 'Ditagihkan ke instansi melalui tagihan bulanan.',
        'due_after_checkout' => 'Ditagihkan ke instansi, jatuh tempo sekian hari setelah check-out.',
    ];

    protected $fillable = [
        'code', 'name', 'address', 'phone', 'email', 'primary_contact_id',
        'default_billing_scheme', 'billing_day', 'due_days', 'verified_at', 'verified_by', 'verification_note',
    ];

    /** Skema kredit: dibayar setelah check-out atau tagihan bulanan. */
    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    public const SKEMA_KREDIT = ['due_after_checkout', 'monthly_fixed_date'];

    /** Lebih dari sekian malam hanya tagihan bulanan; sampai sekian malam bayar langsung atau jatuh tempo setelah check-out. */
    public const MALAM_TAGIHAN_BULANAN = 30;

    /** Bawaan instansi_baru_max_nights bila baris pengaturan belum ada. */
    public const BATAS_MALAM_BAWAAN = '7';

    public const PESAN_KREDIT = 'Skema kredit hanya untuk instansi terverifikasi dengan surat resmi.';

    /** Sudah diverifikasi Manager lewat telepon ke nomor kantor resmi. */
    public function terverifikasi(): bool
    {
        return $this->verified_at !== null;
    }

    /**
     * Batas malam menginap tanpa hak penuh (instansi_baru_max_nights, bawaan 7 = sama dengan uang muka dp_instansi_nights):
     * instansi yang belum diverifikasi atau PIC yang belum dikonfirmasi selalu lunas di depan, jadi tidak ada piutang.
     */
    public static function batasMalamBaru(): int
    {
        return max(1, (int) Setting::get('instansi_baru_max_nights', self::BATAS_MALAM_BAWAAN));
    }

    /**
     * Verifikasi dua tingkat (satu-satunya aturan hak instansi terverifikasi): instansi terverifikasi DAN penanggung
     * jawabnya sudah dikonfirmasi sebagai pegawai instansi ini (Customer::picDikonfirmasiUntuk). Tanpa hak penuh pesanan
     * tetap bisa disetujui, tetapi hanya bayar langsung dan paling lama instansi_baru_max_nights malam.
     */
    public function hakPenuh(?Customer $pic): bool
    {
        return $this->terverifikasi() && (bool) $pic?->picDikonfirmasiUntuk($this);
    }

    /** Instansi sudah terverifikasi, tetapi penanggung jawab ini belum dikonfirmasi sebagai pegawainya. */
    public function perluKonfirmasiPic(?Customer $pic): bool
    {
        return $this->terverifikasi() && ! $this->hakPenuh($pic);
    }

    /**
     * Satu-satunya aturan batas menginap: tanpa hak penuh (hakPenuh: instansi terverifikasi dan PIC dikonfirmasi) dan $malam
     * (malam menginap terpanjang di antara baris kamar) lebih dari instansi_baru_max_nights. Dipakai ReservasiService::setujui
     * (termasuk Reservasi instansi langsung) dan perubahan tanggal/perpanjangan sebelum check-in.
     */
    public function perluVerifikasiUntuk(int $malam, ?Customer $pic = null): bool
    {
        return ! $this->hakPenuh($pic) && $malam > self::batasMalamBaru();
    }

    /**
     * "Penanggung jawab ini belum dikonfirmasi sebagai pegawai PT X. Tanpa konfirmasi, pesanan hanya bisa bayar langsung dan
     * paling lama 7 malam." (angka dari batasMalamBaru)
     */
    public function pesanPicBelumDikonfirmasi(): string
    {
        return 'Penanggung jawab ini belum dikonfirmasi sebagai pegawai '.$this->name.'. Tanpa konfirmasi, pesanan hanya bisa bayar langsung dan paling lama '
            .self::batasMalamBaru().' malam.';
    }

    /** Pesan pelanggaran hak penuh: instansi terverifikasi tetapi PIC belum dikonfirmasi, atau pesan bawaan (instansi Baru). */
    public function pesanHakPenuh(?Customer $pic, string $bawaan): string
    {
        return $this->perluKonfirmasiPic($pic) ? $this->pesanPicBelumDikonfirmasi() : $bawaan;
    }

    /** "Menginap lebih dari 7 malam hanya untuk instansi terverifikasi. Verifikasi instansi dulu (telepon kantor resmi)." (angka dari batasMalamBaru) */
    public static function pesanPerluVerifikasi(): string
    {
        return 'Menginap lebih dari '.self::batasMalamBaru().' malam hanya untuk instansi terverifikasi. Verifikasi instansi dulu (telepon kantor resmi).';
    }

    /**
     * Status instansi (keputusan pemilik): Terverifikasi bila sudah diverifikasi Manager; selain itu Baru bila belum pernah
     * punya reservasi yang disetujui, dan Belum terverifikasi bila sudah pernah (minimal 1).
     */
    public const STATUS = ['baru' => 'Baru', 'belum' => 'Belum terverifikasi', 'terverifikasi' => 'Terverifikasi'];

    /** Status reservasi yang tidak dihitung: belum diputuskan atau ditolak (belum pernah disetujui). */
    public const STATUS_RESERVASI_TIDAK_DIHITUNG = ['waiting_approval', 'rejected'];

    private ?int $jumlahReservasiMemo = null;

    /** Jumlah reservasi atas nama instansi $i (aturan HitunganPelanggan, semua waktu) yang pernah disetujui. */
    public static function sqlJumlahReservasi(string $i = 'institutions'): string
    {
        return '(SELECT COUNT(*) FROM reservations rsi WHERE '.HitunganPelanggan::sqlMilikInstansi('rsi', $i)
            ." AND rsi.status NOT IN ('".implode("', '", self::STATUS_RESERVASI_TIDAK_DIHITUNG)."'))";
    }

    /** Muat jumlah_reservasi sekaligus untuk daftar (tanpa query per baris). */
    public function scopeDenganJumlahReservasi(Builder $q): Builder
    {
        return $q->select('institutions.*')->selectRaw(self::sqlJumlahReservasi('institutions').' AS jumlah_reservasi');
    }

    /** Saring kode status (baru, belum, terverifikasi). */
    public function scopeBerstatus(Builder $q, string $kode): Builder
    {
        return match ($kode) {
            'terverifikasi' => $q->whereNotNull('institutions.verified_at'),
            'baru' => $q->whereNull('institutions.verified_at')->whereRaw(self::sqlJumlahReservasi('institutions').' = 0'),
            'belum' => $q->whereNull('institutions.verified_at')->whereRaw(self::sqlJumlahReservasi('institutions').' > 0'),
            default => $q,
        };
    }

    public function jumlahReservasi(): int
    {
        if (array_key_exists('jumlah_reservasi', $this->attributes)) {
            return (int) $this->attributes['jumlah_reservasi'];
        }

        return $this->jumlahReservasiMemo ??= $this->exists
            ? (int) DB::table('institutions')->where('id', $this->id)->selectRaw(self::sqlJumlahReservasi('institutions').' AS n')->value('n')
            : 0;
    }

    /** Kode status: terverifikasi, belum (pernah reservasi, belum diverifikasi), atau baru. */
    public function kodeStatus(): string
    {
        return $this->terverifikasi() ? 'terverifikasi' : ($this->jumlahReservasi() > 0 ? 'belum' : 'baru');
    }

    public function labelStatus(): string
    {
        return self::STATUS[$this->kodeStatus()];
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Satu-satunya aturan skema kredit: hak penuh (instansi terverifikasi DAN PIC dikonfirmasi, hakPenuh) DAN pengajuan
     * melampirkan surat (letter_path), atau surat dilihat langsung di wisma (reservasi instansi langsung oleh Manager).
     * $pic bawaan: pemohon pengajuan itu.
     */
    public function bolehKredit(?ReservationRequest $pengajuan, bool $suratDilihat = false, ?Customer $pic = null): bool
    {
        $pic ??= $pengajuan?->reservation?->customer;

        return $this->hakPenuh($pic) && ($suratDilihat || filled($pengajuan?->letter_path));
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function primaryContact(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'primary_contact_id');
    }

    /**
     * Periode tagihan bulanan yang memuat $tanggal: (tanggal potong bulan lalu + 1) sampai tanggal potong bulan ini,
     * inklusif; tagihan diterbitkan pada tanggal potong. Bila billing_day tidak ada di bulan itu (misalnya 31 di Februari),
     * dipakai tanggal terakhir bulan tersebut. Null bila tanggal tagih instansi belum diatur.
     *
     * @return array{mulai: CarbonImmutable, akhir: CarbonImmutable, terbit: CarbonImmutable}|null
     */
    public function periodeTagihan(CarbonInterface $tanggal): ?array
    {
        if (! $this->billing_day) {
            return null;
        }
        $hari = CarbonImmutable::parse($tanggal->toDateString());
        $potong = fn (CarbonImmutable $bulan) => $bulan->startOfMonth()->setDay(min((int) $this->billing_day, $bulan->daysInMonth));
        $akhir = $potong($hari);
        if ($hari->gt($akhir)) {
            $akhir = $potong($hari->startOfMonth()->addMonth());
        }
        $mulai = $potong($akhir->startOfMonth()->subMonth())->addDay();

        return ['mulai' => $mulai, 'akhir' => $akhir, 'terbit' => $akhir];
    }

    /** "periode 26 Sep – 25 Okt 2026, diterbitkan 25 Okt" */
    public static function teksPeriode(array $p): string
    {
        $mulai = $p['mulai']->isSameYear($p['akhir']) ? $p['mulai']->translatedFormat('j M') : $p['mulai']->translatedFormat('j M Y');

        return 'periode '.$mulai.' – '.$p['akhir']->translatedFormat('j M Y').', diterbitkan '.$p['terbit']->translatedFormat('j M');
    }

    /**
     * Keterangan penagihan untuk tamu (kartu Sisa tagihan di halaman reservasi). Bayar langsung (upfront): null (dibayar di resepsionis
     * seperti tamu perorangan). $perPeriode: jatuh tempo setelah check-out yang menginap lebih dari 30 malam.
     */
    /** Skema penagihan yang boleh menurut lama menginap (malam terpanjang), lihat MALAM_TAGIHAN_BULANAN. */
    public static function skemaUntukMalam(int $malam): array
    {
        return $malam > self::MALAM_TAGIHAN_BULANAN ? ['monthly_fixed_date'] : ['upfront', 'due_after_checkout'];
    }

    /** Pesan bila skema tidak sesuai lama menginap; null bila sesuai. */
    public static function pesanSkemaMalam(string $skema, int $malam): ?string
    {
        if (in_array($skema, self::skemaUntukMalam($malam), true)) {
            return null;
        }

        return $malam > self::MALAM_TAGIHAN_BULANAN
            ? 'Menginap lebih dari '.self::MALAM_TAGIHAN_BULANAN.' malam hanya bisa dengan tagihan bulanan.'
            : 'Tagihan bulanan hanya untuk menginap lebih dari '.self::MALAM_TAGIHAN_BULANAN.' malam. Pilih bayar langsung atau jatuh tempo setelah check-out.';
    }

    public function deskripsiSkema(?string $skema = null, bool $perPeriode = false): ?string
    {
        $skema ??= $this->default_billing_scheme;

        return match ($skema) {
            'due_after_checkout' => 'Ditagihkan ke instansi, jatuh tempo '.($this->due_days ? $this->due_days.' hari ' : '').'setelah check-out.'
                .($perPeriode ? ' Ditagih setiap 30 malam selama menginap.' : ''),
            'monthly_fixed_date' => 'Ditagihkan ke instansi melalui tagihan bulanan'.($this->billing_day ? ' setiap tanggal '.$this->billing_day : '').'.',
            default => null,
        };
    }

    /** Misalnya "Tagihan bulanan, tiap tanggal 25" atau "Jatuh tempo 14 hari setelah check-out". */
    public function ringkasSkema(?string $skema = null): string
    {
        $skema ??= $this->default_billing_scheme;

        return match ($skema) {
            'monthly_fixed_date' => 'Tagihan bulanan'.($this->billing_day ? ', tiap tanggal '.$this->billing_day : ''),
            'due_after_checkout' => 'Jatuh tempo '.($this->due_days ?? '?').' hari setelah check-out',
            default => self::SKEMA[$skema] ?? (string) $skema,
        };
    }
}
