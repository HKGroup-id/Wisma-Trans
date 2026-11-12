<?php

namespace App\Services\Reservasi;

use App\Enums\RoomStatus;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationLog;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\ServiceOrder;
use App\Models\Setting;
use App\Models\User;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Kamar\RoomStatusService;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\PengembalianDana;
use App\Services\Layanan\PesananMakananService;
use App\Services\SmartCleaning\TugasHousekeepingService;
use App\Support\KunciAksi;
use App\Support\Nomor;
use App\Support\Pelanggan;
use App\Support\PilihanKamar;
use App\Support\TokenAkses;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Semua perubahan reservasi lewat kelas ini: membuat (online, langsung, instansi), menyetujui, mengubah tanggal,
 * membatalkan, check-in, perpanjangan, dan pindah kamar. Setiap perubahan dibungkus transaksi dan dicatat
 * di reservation_logs. Angka aturan (uang muka, batas bayar, jam check-in, pembatalan) dibaca dari settings.
 */
class ReservasiService
{
    public const MAKS_MALAM = 30;

    /** Batas malam pengajuan instansi (form /instansi, pengajuan oleh staf, ajukanInstansi); satu-satunya tempat angka ini. */
    public const MAKS_MALAM_INSTANSI = 180;

    /** Awalan log perubahan reservasi gabungan (tanggal, tipe kamar, jenis kasur, jumlah tamu). */
    public const AWALAN_UBAH = 'Reservasi diubah: ';

    /** Kamar habis saat disimpan (pemesanan bersamaan): "Maaf, Family Room · King Bed baru saja dipesan tamu lain. ..." */
    public const BARU_SAJA_DIPESAN = 'baru saja dipesan tamu lain. Silakan pilih jenis kasur atau tanggal lain.';

    public function __construct(
        private KetersediaanKamar $ketersediaan,
        private NotaService $nota,
        private RoomStatusService $statusKamar,
        private TambahanKamar $tambahan,
    ) {}

    /* ======================== Pengaturan ======================== */

    public static function persenUangMuka(): int
    {
        return (int) Setting::get('dp_min_percent', 50);
    }

    public static function jamBatasBayar(): int
    {
        return (int) Setting::get('dp_due_hours', 24);
    }

    /**
     * Batas bayar uang muka reservasi online: yang lebih awal antara jamBatasBayar() jam setelah memesan (bawaan 24)
     * dan jam check-in pada hari kedatangan. Memesan untuk hari ini setelah jam check-in: 1 jam setelah memesan.
     */
    public static function batasBayarUangMuka(CarbonInterface $masuk, ?CarbonInterface $dipesan = null): CarbonImmutable
    {
        $dipesan = CarbonImmutable::instance($dipesan ?? now());
        $jamMasuk = self::padaJamCheckIn($masuk, 0);
        if ($jamMasuk->lte($dipesan)) {
            return $dipesan->addHour();
        }

        return $dipesan->addHours(self::jamBatasBayar())->min($jamMasuk);
    }

    /** "Bayar paling lambat Selasa, 6 Okt 2026 pukul 14.00 WITA; lewat dari itu reservasi dibatalkan otomatis." */
    public static function teksBatasBayar(CarbonInterface $batas): string
    {
        return 'Bayar paling lambat '.self::teksWaktu($batas).'; lewat dari itu reservasi dibatalkan otomatis.';
    }

    /** "14.00" */
    public static function jamCheckIn(): string
    {
        return str_replace(':', '.', substr((string) Setting::get('check_in_time', '14:00'), 0, 5));
    }

    /** "12.00" */
    public static function jamCheckOut(): string
    {
        return str_replace(':', '.', substr((string) Setting::get('check_out_time', '12:00'), 0, 5));
    }

    /** "06.00": tamu yang tiba mulai jam ini boleh early check-in bila kamarnya sudah Siap. */
    public static function jamEarlyCheckIn(): string
    {
        return str_replace(':', '.', substr((string) Setting::get('early_check_in_from', '06:00'), 0, 5));
    }

    /**
     * Tanggal masuk paling awal untuk walk-in: kemarin bila sekarang sebelum jam early check-in (tamu yang datang pukul
     * 01.00 dihitung menginap mulai malam sebelumnya, sehingga bisa langsung check-in), selain itu hari ini.
     */
    public static function masukPalingAwalLangsung(): CarbonImmutable
    {
        return now()->format('H:i') < str_replace('.', ':', self::jamEarlyCheckIn()) ? today()->subDay()->toImmutable() : today()->toImmutable();
    }

    /** Kalimat untuk tamu di halaman reservasi dan pesan konfirmasi. */
    public static function teksEarlyCheckIn(): string
    {
        return 'Early check-in mulai pukul '.self::jamEarlyCheckIn().', bila kamar sudah siap.';
    }

    /**
     * Masa check-in pada hari kedatangan menurut jam sekarang: 'normal' mulai check_in_time, 'early' mulai
     * early_check_in_from sampai sebelum check_in_time, dan 'terlalu_pagi' sebelum early_check_in_from.
     *
     * @return 'normal'|'early'|'terlalu_pagi'
     */
    public static function masaCheckIn(): string
    {
        $jam = now()->format('H:i');

        return match (true) {
            $jam >= str_replace('.', ':', self::jamCheckIn()) => 'normal',
            $jam >= str_replace('.', ':', self::jamEarlyCheckIn()) => 'early',
            default => 'terlalu_pagi',
        };
    }

    public static function hariMinimalBatal(): int
    {
        // Bawaan 0: pengembalian uang muka bila batal paling lambat H-1 pukul jam check-in (BAB 3.1.2), sama dengan batas ubah tanggal
        return (int) Setting::get('cancellation_min_days', 0);
    }

    /** Ubah tanggal oleh tamu paling lambat N hari sebelum kedatangan, pukul jam check-in (bawaan 1 = H-1). */
    public static function hariMinimalUbah(): int
    {
        return (int) Setting::get('reschedule_min_days', 1);
    }

    /** Tanggal masuk baru saat ubah tanggal oleh tamu paling lambat N hari setelah tanggal masuk awal. */
    public static function hariMaksUbah(): int
    {
        return (int) Setting::get('reschedule_max_days', 30);
    }

    public static function persenPengembalian(): int
    {
        return (int) Setting::get('cancellation_refund_percent', 100);
    }

    /** "dikembalikan penuh" (100%), atau "dikembalikan 50%" bila cancellation_refund_percent diubah di bawah 100. */
    public static function teksKembali(): string
    {
        $persen = self::persenPengembalian();

        return $persen >= 100 ? 'dikembalikan penuh' : "dikembalikan {$persen}%";
    }

    public function uangMuka(float $total): float
    {
        return round($total * self::persenUangMuka() / 100);
    }

    /* ======================== A. Reservasi online ======================== */

    /**
     * Reservasi online tamu perorangan: berstatus menunggu uang muka sampai pembayaran Midtrans berhasil.
     *
     * Uang muka dihitung dari total kamar ditambah Extra bed dan Sarapan tambahan (TambahanKamar).
     * Setiap kamar langsung mendapat nomor kamar fisik dengan jenis kasur pilihan tamu (nomor terkecil yang bebas), jadi
     * jenis kasurnya terjamin. Jumlah tamu per kamar diperiksa dengan kapasitas jenis kasur kamar itu (RoomType::kapasitasKasur)
     * ditambah extra bed yang dipilih; kamar tanpa pilihan kasur mendapat jenis kasur terkecil yang muat untuk tamunya.
     *
     * @param  array<int, int>  $pesanan  id tipe kamar => jumlah kamar
     * @param  array<int, list<array{extra?: int, sarapan?: int}>>  $tambahan  id tipe kamar => pilihan tambahan per kamar, urut kamar
     * @param  array<int, list<string|null>>  $kasur  id tipe kamar => jenis kasur per kamar (Room::BED_TYPES), urut kamar
     * @param  array<int, list<array{dewasa: int, anak: int}|null>>  $orang  id tipe kamar => tamu per kamar, urut kamar; kosong = tidak diperiksa
     */
    public function buatOnline(Customer $pemesan, CarbonInterface $masuk, CarbonInterface $keluar, array $pesanan, ?string $permintaan = null, array $tambahan = [], array $kasur = [], array $orang = []): Reservation
    {
        $this->periksaTanggal($masuk, $keluar);
        $pesanan = array_filter($pesanan, fn ($n) => $n > 0);
        if ($pesanan === []) {
            throw ValidationException::withMessages(['kamar' => 'Pilih minimal satu kamar.']);
        }

        return $this->transaksiKamar(array_keys($pesanan), function () use ($pemesan, $masuk, $keluar, $pesanan, $permintaan, $tambahan, $kasur, $orang) {
            $tipe = $this->kunciTipe(array_keys($pesanan));
            // Dihitung ulang di dalam transaksi setelah tipe dikunci, bukan memakai hitungan halaman pemesanan
            $this->periksaSisa($tipe, $pesanan, $masuk, $keluar, baruSaja: true);

            // Kamar fisik per kamar yang dipesan, sesuai jenis kasur; tipe sudah dikunci sehingga pemesanan bersamaan antre
            $kamarFisik = [];
            $diambil = [];
            $pilihan = [];
            $pembagian = [];
            $no = 0;
            foreach ($pesanan as $id => $n) {
                for ($i = 0; $i < $n; $i++) {
                    $no++;
                    $jenis = $kasur[$id][$i] ?? null;
                    $tamu = isset($orang[$id][$i]) ? ['dewasa' => (int) $orang[$id][$i]['dewasa'], 'anak' => (int) ($orang[$id][$i]['anak'] ?? 0)] : null;
                    $extra = max(0, (int) ($tambahan[$id][$i]['extra'] ?? 0));
                    $calon = $this->calonKasur($tipe[$id], $jenis, $tamu, $extra);
                    if ($calon === []) {
                        throw ValidationException::withMessages(['kamar' => "{$tipe[$id]->name} tidak punya jenis kasur untuk ".self::teksTamu($tamu).' dalam satu kamar.']);
                    }
                    $room = null;
                    foreach ($calon as $b) {
                        if ($room = $this->ketersediaan->ambilKamar($id, $b, $masuk, $keluar, null, $diambil)) {
                            break;
                        }
                    }
                    if (! $room) {
                        throw ValidationException::withMessages(['kamar' => $jenis
                            ? 'Maaf, '.$tipe[$id]->name.' · '.Room::labelKasur($jenis).' '.self::BARU_SAJA_DIPESAN
                            : "Maaf, {$tipe[$id]->name} ".self::BARU_SAJA_DIPESAN]);
                    }
                    // Tamu melebihi kapasitas kasur: hanya boleh bila extra bed yang dipilih menutup kekurangannya
                    if ($tamu !== null && ! $tipe[$id]->muatKasur($room->bed_type, $tamu['dewasa'], $tamu['anak'], $extra)) {
                        $perlu = $tipe[$id]->extraPerlu($room->bed_type, $tamu['dewasa'], $tamu['anak']);
                        $bisaExtra = $perlu !== null && $perlu <= $this->tambahan->extraTersedia();
                        throw ValidationException::withMessages(['kamar' => Room::labelKasur($room->bed_type).' hanya muat '.$tipe[$id]->teksKapasitas($room->bed_type)
                            .($extra > 0 ? " ditambah {$extra} extra bed" : '').", sedangkan kamar {$no} untuk ".self::teksTamu($tamu).'. '
                            .($bisaExtra ? 'Tambahkan extra bed atau pilih jenis kasur lain.' : 'Silakan pilih jenis kasur lain.')]);
                    }
                    $diambil[] = $room->id;
                    $kamarFisik[$id][$i] = $room;
                    if ($tamu !== null) {
                        $pembagian[] = "Kamar {$no} {$tipe[$id]->name} · ".Room::labelKasur($room->bed_type).": {$tamu['dewasa']} dewasa".($tamu['anak'] > 0 ? " {$tamu['anak']} anak" : '');
                    }
                    $pilihan[$id][$i] = $this->tambahan->periksa($tambahan[$id][$i] ?? [], $tipe[$id], "kamar {$no}", 'tambahan', $room->bed_type, $tamu['dewasa'] ?? null, $tamu['anak'] ?? null);
                }
            }

            $malam = (int) $masuk->diffInDays($keluar);
            $total = collect($pesanan)->sum(fn ($n, $id) => (float) $tipe[$id]->base_price * $malam * $n)
                + collect($pilihan)->flatten(1)->sum(fn ($p) => $this->tambahan->biaya($p, $malam));

            $r = Reservation::create([
                'reservation_code' => Nomor::reservasi(),
                'customer_id' => $pemesan->id,
                'service_billing_scheme' => 'satu_nota',
                'booking_channel' => 'online',
                'status' => 'pending_payment',
                'special_request' => $permintaan,
                'dp_amount_required' => $this->uangMuka($total),
                'dp_due_at' => self::batasBayarUangMuka($masuk),
                'access_token' => $this->tokenUnik(),
            ]);
            foreach ($pesanan as $id => $n) {
                for ($i = 0; $i < $n; $i++) {
                    $this->tambahan->simpan($this->barisKamar($r, $tipe[$id], $kamarFisik[$id][$i], $masuk, $keluar), $r, $pilihan[$id][$i], null);
                }
            }
            $this->notaMenginap($r, null);
            // Pembagian tamu tidak punya kolom sendiri: dicatat sebagai teks di log pembuatan (Reservation::pembagianTamu)
            $this->catat($r, 'pending_payment', null, $pembagian ? Reservation::AWALAN_PEMBAGIAN.implode('; ', $pembagian) : null);
            $this->catatPerubahanPemesan($r);

            return $r;
        });
    }

    /**
     * Jenis kasur yang dicoba untuk satu kamar: pilihan tamu; tanpa pilihan dan tanpa jumlah tamu semua jenis (null);
     * tanpa pilihan dengan jumlah tamu: jenis kasur tipe itu yang muat (dengan extra bed yang dipilih), dari yang terkecil.
     *
     * @return list<string|null>
     */
    private function calonKasur(RoomType $tipe, ?string $jenis, ?array $tamu, int $extra): array
    {
        if ($jenis !== null || $tamu === null) {
            return [$jenis];
        }

        return Room::where('room_type_id', $tipe->id)->where('is_active', true)->distinct()->pluck('bed_type')
            ->filter(fn ($b) => $tipe->muatKasur($b, $tamu['dewasa'], $tamu['anak'], $extra))
            ->sortBy(fn ($b) => [$tipe->kapasitasKasur($b)['dewasa'], $tipe->kapasitasKasur($b)['anak'], array_search($b, array_keys(Room::BED_TYPES), true)])
            ->values()->all();
    }

    /** "3 dewasa" atau "2 dewasa dan 2 anak". */
    private static function teksTamu(array $tamu): string
    {
        return $tamu['dewasa'].' dewasa'.($tamu['anak'] > 0 ? " dan {$tamu['anak']} anak" : '');
    }

    /* ======================== B. Reservasi langsung (walk-in) ======================== */

    /**
     * Tamu datang langsung: tamu memilih nomor kamar, reservasi langsung terkonfirmasi.
     *
     * @param  list<int>  $kamar  id kamar
     * @param  array<int, array{extra?: int, sarapan?: int}>  $tambahan  id kamar => Extra bed dan Sarapan tambahan (TambahanKamar)
     * @param  array<int, array{dewasa: int, anak?: int}>  $tamu  id kamar => jumlah tamu yang diisi staf; dipakai batas Sarapan tambahan
     */
    public function buatLangsung(Customer $pemesan, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, User $oleh, ?string $permintaan = null, array $tambahan = [], array $tamu = []): Reservation
    {
        $this->periksaTanggal($masuk, $keluar, palingAwal: self::masukPalingAwalLangsung());
        $kamar = array_values(array_unique(array_map('intval', $kamar)));
        if ($kamar === []) {
            throw ValidationException::withMessages(['kamar' => 'Pilih minimal satu kamar.']);
        }

        return $this->transaksiKamar(Room::whereIn('id', $kamar)->pluck('room_type_id')->all(), function () use ($pemesan, $masuk, $keluar, $kamar, $oleh, $permintaan, $tambahan, $tamu) {
            $rooms = Room::with('roomType')->whereIn('id', $kamar)->lockForUpdate()->get()->keyBy('id');
            $tipe = $this->kunciTipe($rooms->pluck('room_type_id')->unique()->values()->all());
            $pilihan = [];
            foreach ($kamar as $id) {
                $this->periksaKamarBebas($rooms->get($id), $masuk, $keluar, null);
                $pilihan[$id] = $this->tambahan->periksa($tambahan[$id] ?? [], $tipe[$rooms[$id]->room_type_id], 'kamar '.$rooms[$id]->room_number, 'tambahan',
                    $rooms[$id]->bed_type, isset($tamu[$id]) ? (int) $tamu[$id]['dewasa'] : null, isset($tamu[$id]) ? (int) ($tamu[$id]['anak'] ?? 0) : null);
            }
            $this->periksaSisa($tipe, $rooms->countBy('room_type_id')->all(), $masuk, $keluar);

            $r = Reservation::create([
                'reservation_code' => Nomor::reservasi(),
                'customer_id' => $pemesan->id,
                'service_billing_scheme' => 'satu_nota',
                'booking_channel' => 'walk_in',
                'status' => 'confirmed',
                'special_request' => $permintaan,
                'access_token' => $this->tokenUnik(),
                'created_by' => $oleh->id,
            ]);
            foreach ($kamar as $id) {
                $this->tambahan->simpan($this->barisKamar($r, $tipe[$rooms[$id]->room_type_id], $rooms[$id], $masuk, $keluar), $r, $pilihan[$id], $oleh);
            }
            $this->notaMenginap($r, $oleh);
            $this->catat($r, 'confirmed', $oleh, 'Tamu datang langsung');
            $this->catatPerubahanPemesan($r);

            return $r;
        });
    }

    /* ======================== C. Pengajuan instansi ======================== */

    /**
     * @param  ?CarbonInterface  $palingAwal  tanggal masuk paling awal (bawaan hari ini); Reservasi instansi langsung memakai
     *                                        masukPalingAwalLangsung seperti walk-in
     * @param  string  $saluran  booking_channel: online (pengajuan) atau walk_in (Reservasi instansi langsung oleh Manager)
     */
    public function ajukanInstansi(Customer $pic, ?Institution $instansi, CarbonInterface $masuk, CarbonInterface $keluar, int $jumlahKamar, ?string $kegiatan, ?string $catatan, ?User $oleh = null, bool $ikutInstansiNarahubung = true, ?CarbonInterface $palingAwal = null, string $saluran = 'online'): Reservation
    {
        $this->periksaTanggal($masuk, $keluar, maksMalam: self::MAKS_MALAM_INSTANSI, palingAwal: $palingAwal);

        return DB::transaction(function () use ($pic, $instansi, $masuk, $keluar, $jumlahKamar, $kegiatan, $catatan, $oleh, $ikutInstansiNarahubung, $saluran) {
            $r = Reservation::create([
                'reservation_code' => Nomor::reservasi(),
                'customer_id' => $pic->id,
                // Pengajuan dari situs tidak ikut instansi narahubung: narahubung bisa saja mengajukan untuk instansi lain
                'institution_id' => $instansi?->id ?? ($ikutInstansiNarahubung ? $pic->institution_id : null),
                'service_billing_scheme' => 'satu_nota',
                'booking_channel' => $saluran === 'walk_in' ? 'walk_in' : 'online',
                'status' => 'waiting_approval',
                'special_request' => $catatan,
                'access_token' => $this->tokenUnik(),
                'created_by' => $oleh?->id,
            ]);
            $r->request()->create([
                'check_in_date' => $masuk->toDateString(),
                'check_out_date' => $keluar->toDateString(),
                'room_count' => $jumlahKamar,
                'event_name' => $kegiatan,
            ]);
            $this->catat($r, 'waiting_approval', $oleh, "Pengajuan: {$jumlahKamar} kamar, ".self::rentang($masuk, $keluar));
            $this->catatPerubahanPemesan($r);

            return $r;
        });
    }

    /**
     * Manager menyetujui pengajuan instansi: menetapkan kamar, harga atau potongan yang disepakati, dan skema penagihan.
     *
     * @param  list<array{room_id: int, price: float|int|string, discount_type?: ?string, discount_value?: float|int|string|null}>  $kamar
     */
    public function setujui(Reservation $r, Institution $instansi, array $kamar, ?string $skemaTagih, string $skemaLayanan, ?string $catatan, User $oleh): void
    {
        KunciAksi::jalankan('setujui:reservasi:'.$r->id, 60, fn () => $this->setujuiTanpaKunci($r, $instansi, $kamar, $skemaTagih, $skemaLayanan, $catatan, $oleh));
    }

    private function setujuiTanpaKunci(Reservation $r, Institution $instansi, array $kamar, ?string $skemaTagih, string $skemaLayanan, ?string $catatan, User $oleh): void
    {
        if ($r->status !== 'waiting_approval' || ! $r->request) {
            throw ValidationException::withMessages(['status' => 'Pengajuan ini sudah diputuskan.']);
        }
        if ($kamar === []) {
            throw ValidationException::withMessages(['kamar' => 'Tetapkan minimal satu kamar.']);
        }
        $masuk = CarbonImmutable::parse($r->request->check_in_date);
        $keluar = CarbonImmutable::parse($r->request->check_out_date);

        $tipeKamar = Room::whereIn('id', array_map(fn ($k) => (int) $k['room_id'], $kamar))->pluck('room_type_id')->all();
        $this->transaksiKamar($tipeKamar, function () use ($r, $instansi, $kamar, $skemaTagih, $skemaLayanan, $catatan, $oleh, $masuk, $keluar) {
            $ids = array_map(fn ($k) => (int) $k['room_id'], $kamar);
            if (count($ids) !== count(array_unique($ids))) {
                throw ValidationException::withMessages(['kamar' => 'Ada kamar yang dipilih dua kali.']);
            }
            $rooms = Room::whereIn('id', $ids)->lockForUpdate()->get()->keyBy('id');
            $tipe = $this->kunciTipe($rooms->pluck('room_type_id')->unique()->values()->all());
            foreach ($ids as $id) {
                // Kamar dikunci (lockForUpdate) lalu diperiksa ulang: bisa saja terpakai reservasi lain sejak dialog dibuka
                $this->periksaKamarBebas($rooms->get($id), $masuk, $keluar, $r->id, pesanBentrok: 'Kamar %s baru saja dipakai reservasi lain. Pilih kamar lain.');
            }
            $this->periksaSisa($tipe, $rooms->countBy('room_type_id')->all(), $masuk, $keluar, $r->id);

            foreach ($kamar as $k) {
                $room = $rooms[(int) $k['room_id']];
                $diskon = in_array($k['discount_type'] ?? null, ['percent', 'amount'], true) && (float) ($k['discount_value'] ?? 0) > 0;
                $this->barisKamar($r, $tipe[$room->room_type_id], $room, $masuk, $keluar, (float) $k['price'],
                    $diskon ? $k['discount_type'] : null, $diskon ? (float) $k['discount_value'] : null);
            }

            $r->update([
                'status' => 'confirmed',
                'institution_id' => $instansi->id,
                // Skema sama dengan bawaan instansi disimpan kosong (ikut bawaan)
                'billing_scheme' => $skemaTagih === $instansi->default_billing_scheme ? null : $skemaTagih,
                'service_billing_scheme' => $skemaLayanan,
            ]);
            $pic = $r->customer;
            if ($pic && $pic->institution_id === null) {
                $pic->update(['institution_id' => $instansi->id]);
            }
            $this->catat($r, 'confirmed', $oleh, $catatan ?: 'Disetujui, '.count($kamar).' kamar');
        });
    }

    public function tolak(Reservation $r, string $alasan, User $oleh): void
    {
        KunciAksi::jalankan('tolak:reservasi:'.$r->id, 60, fn () => $this->tolakTanpaKunci($r, $alasan, $oleh));
    }

    private function tolakTanpaKunci(Reservation $r, string $alasan, User $oleh): void
    {
        if ($r->status !== 'waiting_approval') {
            throw ValidationException::withMessages(['status' => 'Pengajuan ini sudah diputuskan.']);
        }
        DB::transaction(function () use ($r, $alasan, $oleh) {
            $r->update(['status' => 'rejected']);
            $this->catat($r, 'rejected', $oleh, $alasan);
        });
    }

    /* ======================== D. Perubahan dan pembatalan ======================== */

    /** Jumlah hari dari hari ini sampai tanggal kedatangan. */
    public function hariMenujuKedatangan(Reservation $r): int
    {
        $masuk = $r->loadMissing('rooms', 'request')->masuk();

        return $masuk ? (int) today()->diffInDays($masuk, false) : 0;
    }

    /** Hari tanggal masuk dikurangi $hari, pukul jam check-in. */
    private static function padaJamCheckIn(CarbonInterface $masuk, int $hari): CarbonImmutable
    {
        [$jam, $menit] = array_map('intval', explode('.', self::jamCheckIn()));

        return CarbonImmutable::parse($masuk->toDateString())->subDays($hari)->setTime($jam, $menit);
    }

    /** Batas ubah tanggal oleh tamu: (tanggal masuk − reschedule_min_days) pukul jam check-in. */
    public static function batasUbahDari(CarbonInterface $masuk): CarbonImmutable
    {
        return self::padaJamCheckIn($masuk, self::hariMinimalUbah());
    }

    /** Batas batal dengan pengembalian uang muka: (tanggal masuk − (cancellation_min_days + 1)) pukul jam check-in. */
    public static function batasBatalDari(CarbonInterface $masuk): CarbonImmutable
    {
        return self::padaJamCheckIn($masuk, self::hariMinimalBatal() + 1);
    }

    public static function batasUbahTanggal(Reservation $r): ?CarbonImmutable
    {
        $masuk = $r->loadMissing('rooms', 'request')->masuk();

        return $masuk ? self::batasUbahDari($masuk) : null;
    }

    public static function batasPembatalan(Reservation $r): ?CarbonImmutable
    {
        $masuk = $r->loadMissing('rooms', 'request')->masuk();

        return $masuk ? self::batasBatalDari($masuk) : null;
    }

    /**
     * Kalimat ubah tanggal dan pembatalan untuk pemesan (email ringkasan, WA uang muka diterima), sesuai keadaan sekarang:
     * keduanya masih bisa, salah satu sudah lewat, atau keduanya sudah lewat.
     */
    public static function teksUbahBatal(Reservation $r, ?CarbonInterface $kini = null): string
    {
        $ubah = self::batasUbahTanggal($r);
        $batal = self::batasPembatalan($r);
        if (! $ubah || ! $batal) {
            return '';
        }
        $kini ??= now();
        $bisaUbah = $kini->lte($ubah);
        $bisaBatal = $kini->lte($batal);
        $kalimatBatal = 'Batal paling lambat '.self::teksWaktu($batal).': uang muka '.self::teksKembali().'.';

        return match (true) {
            $bisaUbah && $bisaBatal => 'Ubah tanggal paling lambat '.self::teksWaktu($ubah).'. '.$kalimatBatal,
            $bisaBatal => 'Batas ubah tanggal ('.self::teksWaktu($ubah).') sudah lewat; perubahan lewat resepsionis. '.$kalimatBatal,
            $bisaUbah => 'Ubah tanggal paling lambat '.self::teksWaktu($ubah).'. Batas pembatalan dengan pengembalian ('.self::teksWaktu($batal)
                .') sudah lewat; uang muka tidak dikembalikan bila dibatalkan atau tidak datang.',
            default => 'Batas perubahan dan pembatalan dengan pengembalian ('.self::teksWaktu($ubah->max($batal)).') sudah lewat. '
                .'Uang muka tidak dikembalikan bila dibatalkan atau tidak datang.',
        };
    }

    /**
     * Kalimat bagian "UBAH ATAU BATAL" di WhatsApp uang muka diterima. Bila batas ubah dan batas batal sama (bawaan H-1
     * pukul jam check-in): sebelum batas "Ubah tanggal atau batalkan gratis sampai … (uang muka dikembalikan 100%).",
     * sesudah batas "Batas pembatalan gratis (…) sudah lewat. …". Bila batasnya berbeda, kalimat teksUbahBatal.
     */
    public static function teksUbahBatalWa(Reservation $r, ?CarbonInterface $kini = null): string
    {
        $ubah = self::batasUbahTanggal($r);
        $batal = self::batasPembatalan($r);
        if (! $ubah || ! $batal) {
            return '';
        }
        if (! $ubah->equalTo($batal)) {
            return self::teksUbahBatal($r, $kini);
        }
        $persen = self::persenPengembalian();
        $waktu = self::teksWaktu($batal);

        return ($kini ?? now())->lte($batal)
            ? 'Ubah tanggal atau batalkan '.($persen >= 100 ? 'gratis ' : '')."sampai {$waktu} (uang muka dikembalikan {$persen}%)."
            : "Batas pembatalan gratis ({$waktu}) sudah lewat. Bila dibatalkan atau tidak datang, uang muka hangus.";
    }

    /** "Senin, 3 Nov 2026 pukul 14.00 WITA": batas selalu ditulis dengan hari, tanggal, dan jam. */
    public static function teksWaktu(CarbonInterface $t): string
    {
        return $t->translatedFormat('l, j M Y').' pukul '.$t->format('H.i').' WITA';
    }

    /**
     * Kalimat batas ubah tanggal dan pembatalan untuk tanggal masuk tertentu (halaman pesan kamar, pesan konfirmasi,
     * Cek pesanan), selalu dengan hari, tanggal, dan jam.
     */
    public static function teksBatas(CarbonInterface $masuk): string
    {
        if (now()->gt(self::batasBatalDari($masuk))) {
            return self::TEKS_BATAS_LEWAT;
        }

        return 'Batal paling lambat '.self::teksWaktu(self::batasBatalDari($masuk)).': uang muka '.self::teksKembali().'. '
            .'Setelah itu, atau bila tidak datang, uang muka tidak dikembalikan.';
    }

    /** Ringkasan pemesanan yang sudah melewati batas pembatalan saat dipesan (misalnya tiba besok atau hari ini). */
    public const TEKS_BATAS_LEWAT = 'Pemesanan ini sudah melewati batas pembatalan. Uang muka tidak dikembalikan bila dibatalkan atau tidak datang.';

    /** Aturan umum tanpa tanggal tertentu (detail kamar, FAQ): jumlah hari sebelum kedatangan dan jam batasnya. */
    public static function teksAturanUmum(): string
    {
        $jam = self::jamCheckIn();
        $hariUbah = self::hariMinimalUbah();
        $hariBatal = self::hariMinimalBatal() + 1;
        $kembali = self::teksKembali();

        return ($hariUbah === $hariBatal
            ? "Ubah tanggal (sekali) atau batal dengan uang muka {$kembali} paling lambat pukul {$jam} WITA {$hariUbah} hari sebelum tanggal kedatangan; "
            : "Ubah tanggal bisa sekali, paling lambat pukul {$jam} WITA {$hariUbah} hari sebelum tanggal kedatangan. "
                ."Uang muka {$kembali} bila dibatalkan paling lambat pukul {$jam} WITA {$hariBatal} hari sebelum tanggal kedatangan; ")
            .'setelah itu, atau bila tidak datang, uang muka tidak dikembalikan.';
    }

    /** Masih sebelum (atau tepat pada) batas ubah tanggal oleh tamu. */
    public function bolehUbahTanggal(Reservation $r): bool
    {
        $batas = self::batasUbahTanggal($r);

        return $batas !== null && now()->lte($batas);
    }

    /** Masih sebelum (atau tepat pada) batas pembatalan dengan pengembalian uang muka. */
    public function bolehBatalDenganPengembalian(Reservation $r): bool
    {
        $batas = self::batasPembatalan($r);

        return $batas !== null && now()->lte($batas);
    }

    /** Tamu (bukan staf) sudah pernah mengubah reservasinya: log "Tanggal diubah" atau "Reservasi diubah" tanpa changed_by. */
    public function sudahDiubahTamu(Reservation $r): bool
    {
        return $r->logs()->where('event_type', 'status_change')->whereNull('changed_by')
            ->where(fn ($q) => $q->where('note', 'like', 'Tanggal diubah%')->orWhere('note', 'like', self::AWALAN_UBAH.'%'))->exists();
    }

    /** Tamu masih bisa mengubah tanggal sendiri: terkonfirmasi, belum check-in, belum pernah mengubah, dan sebelum batas. */
    public function tamuBolehUbahTanggal(Reservation $r): bool
    {
        return $r->status === 'confirmed' && $r->kamarBerlaku()->every(fn ($k) => $k->status === 'booked')
            && $this->bolehUbahTanggal($r) && ! $this->sudahDiubahTamu($r);
    }

    /**
     * Kalimat untuk tamu bila tanggal tidak bisa diubah sendiri lagi (baris Ubah tanggal di kartu Kelola reservasi), null
     * bila masih bisa. Hanya membaca keadaan yang sama dengan tamuBolehUbahTanggal; perubahan berikutnya lewat resepsionis.
     */
    public function alasanTidakBisaUbah(Reservation $r): ?string
    {
        if ($this->tamuBolehUbahTanggal($r)) {
            return null;
        }
        $batas = self::batasUbahTanggal($r);

        return match (true) {
            $this->sudahDiubahTamu($r) => 'Tanggal sudah diubah satu kali.',
            $batas !== null && now()->gt($batas) => 'Batas ubah tanggal ('.self::teksWaktu($batas).') sudah lewat.',
            default => 'Tanggal tidak dapat diubah lagi.',
        };
    }

    /** Tanggal masuk baru paling lambat saat ubah tanggal oleh tamu: tanggal masuk awal + reschedule_max_days. */
    public static function batasTanggalBaru(Reservation $r): ?CarbonImmutable
    {
        $masuk = $r->masuk();

        return $masuk ? CarbonImmutable::parse($masuk->toDateString())->addDays(self::hariMaksUbah()) : null;
    }

    /** Uang muka yang dikembalikan bila reservasi dibatalkan sekarang. */
    public function pengembalian(Reservation $r): float
    {
        if ($r->status !== 'confirmed' || ! $this->bolehBatalDenganPengembalian($r)) {
            return 0.0;
        }

        return round($r->dpDibayar() * self::persenPengembalian() / 100);
    }

    /** Aturan perubahan oleh tamu: sebelum batas, hanya sekali, jumlah malam tidak berkurang, tanggal masuk baru paling lambat batasTanggalBaru. */
    private function periksaAturanTamu(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar): void
    {
        $galat = match (true) {
            ! $this->bolehUbahTanggal($r) => 'Batas ubah tanggal sudah lewat ('.self::teksWaktu(self::batasUbahTanggal($r)).'). Hubungi resepsionis.',
            $this->sudahDiubahTamu($r) => 'Tanggal sudah pernah diubah. Untuk perubahan berikutnya, hubungi resepsionis.',
            (int) $masuk->diffInDays($keluar) < (int) $r->masuk()->diffInDays($r->keluar()) => 'Jumlah malam tidak bisa dikurangi. Hubungi resepsionis bila ingin mempersingkat menginap.',
            $masuk->toDateString() > self::batasTanggalBaru($r)->toDateString() => 'Tanggal masuk baru paling lambat '.self::batasTanggalBaru($r)->translatedFormat('j M Y').'.',
            default => null,
        };
        if ($galat) {
            throw ValidationException::withMessages(['tanggal' => $galat]);
        }
    }

    /**
     * Pilihan awal formulir Ubah reservasi per baris kamar: tipe, jenis kasur, tamu (dari catatan pembagian tamu; bila tidak
     * tercatat, kapasitas jenis kasurnya), dan tambahan.
     *
     * @return array<int, array{tipe: int, kasur: ?string, dewasa: int, anak: int, extra: int, sarapan: int}>
     */
    public function pilihanUbah(Reservation $r): array
    {
        $r->loadMissing('rooms.room', 'rooms.roomType', 'logs');
        $baris = $r->kamarBerlaku();
        $tamu = $r->pembagianTamuAngka();
        $tamu = count($tamu) === $baris->count() ? array_values($tamu) : [];

        return $baris->values()->mapWithKeys(function (ReservationRoom $k, $i) use ($tamu) {
            $kasur = $k->room?->bed_type;
            $t = $tamu[$i] ?? ($kasur ? ['dewasa' => $k->roomType->kapasitasKasur($kasur)['dewasa'], 'anak' => 0] : ['dewasa' => 1, 'anak' => 0]);

            return [$k->id => ['tipe' => (int) $k->room_type_id, 'kasur' => $kasur, 'dewasa' => $t['dewasa'], 'anak' => $t['anak']] + $this->tambahan->pilihan($k)];
        })->all();
    }

    /**
     * Ubah reservasi sekaligus: tanggal, tipe kamar, jenis kasur, dan jumlah tamu per kamar (jumlah kamar tetap). Satu kali
     * simpan = satu perubahan. Kapasitas diperiksa seperti saat memesan (RoomType::muatKasur dengan extra bed), tambahan
     * kamar diperiksa dan dihitung ulang, ketersediaan dicek untuk tanggal baru tanpa menghitung reservasi ini, nomor kamar
     * dicari ulang dengan jenis kasur pilihan, lalu nota disusun ulang. Tipe yang diganti memakai harga tipe baru; tipe yang
     * sama tetap memakai harga saat memesan.
     *
     * Oleh tamu ($olehStaf = false) hanya tanggal yang dikirim halaman status; berlaku aturan ubah tanggal (periksaAturanTamu) dan
     * total baru tidak boleh lebih kecil dari uang muka yang sudah dibayar. Oleh Front Office ($olehStaf = true) tanpa batas
     * sekali dan H-1; total yang turun di bawah yang sudah dibayar membuat selisihnya masuk antrean pengembalian dana.
     * Log: "Reservasi diubah: …" (tamu) atau "Reservasi diubah oleh {staf}: …".
     *
     * @param  array<int, array{tipe?: int, kasur?: ?string, dewasa?: int, anak?: int, extra?: int, sarapan?: int}>  $kamar  id baris => pilihan; yang tidak disebut tetap
     * @return list<string> rincian perubahan "sebelum → sesudah", juga dicatat di log
     */
    public function ubahReservasi(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, ?User $oleh, bool $olehStaf = false): array
    {
        return KunciAksi::jalankan('ubah:reservasi:'.$r->id, 60, fn () => $this->ubahReservasiTanpaKunci($r, $masuk, $keluar, $kamar, $oleh, $olehStaf));
    }

    private function ubahReservasiTanpaKunci(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, ?User $oleh, bool $olehStaf = false): array
    {
        $r->load('rooms.room', 'rooms.roomType', 'logs', 'stayInvoice');
        if ($r->status !== 'confirmed' || $r->kamarBerlaku()->contains(fn ($k) => $k->status !== 'booked')) {
            throw ValidationException::withMessages(['tanggal' => 'Reservasi hanya bisa diubah bila terkonfirmasi dan belum check-in.']);
        }
        $this->periksaTanggal($masuk, $keluar, $r->instansi() ? self::MAKS_MALAM_INSTANSI : self::MAKS_MALAM);
        if (! $olehStaf) {
            $this->periksaAturanTamu($r, $masuk, $keluar);
        }

        $baris = $r->kamarBerlaku()->values();
        $awal = $this->pilihanUbah($r);
        $rencana = [];
        foreach ($baris as $k) {
            $p = ($kamar[$k->id] ?? []) + $awal[$k->id];
            $rencana[$k->id] = ['tipe' => (int) $p['tipe'], 'kasur' => $p['kasur'] ?: null, 'dewasa' => max(1, (int) $p['dewasa']), 'anak' => max(0, (int) $p['anak']),
                'extra' => max(0, (int) $p['extra']), 'sarapan' => max(0, (int) $p['sarapan'])];
        }
        $tanggalBerubah = $masuk->toDateString() !== $r->masuk()->toDateString() || $keluar->toDateString() !== $r->keluar()->toDateString();
        if (! $tanggalBerubah && $rencana === array_map(fn ($a) => array_merge($a, ['kasur' => $a['kasur'] ?: null]), $awal)) {
            throw ValidationException::withMessages(['tanggal' => 'Belum ada yang diubah.']);
        }
        $lama = self::rentang($r->masuk(), $r->keluar());
        $totalLama = (float) $r->stayInvoice?->total_amount;
        $teks = fn (RoomType $t, ?string $kasur, array $p) => $t->name.($kasur ? ' · '.Room::labelKasur($kasur) : '').', '.self::teksTamu($p)
            .($p['extra'] > 0 ? ', extra bed '.$p['extra'] : '').($p['sarapan'] > 0 ? ', sarapan tambahan '.$p['sarapan'].' orang' : '');

        return $this->transaksiKamar(collect($rencana)->pluck('tipe')->all(), function () use ($r, $masuk, $keluar, $oleh, $olehStaf, $baris, $awal, $rencana, $tanggalBerubah, $lama, $totalLama, $teks) {
            $tipe = $this->kunciTipe(collect($rencana)->pluck('tipe')->unique()->values()->all());
            $tidakTersedia = fn (RoomType $t, ?string $kasur) => ValidationException::withMessages(['tanggal' => 'Kamar '.$t->name.($kasur ? ' '.Room::labelKasur($kasur) : '')
                .' tidak tersedia pada tanggal itu. Pilih tanggal lain atau hubungi resepsionis.']);
            if ($olehStaf) {
                $this->periksaSisa($tipe, collect($rencana)->countBy('tipe')->all(), $masuk, $keluar, $r->id);
            } else {
                $sisa = $this->ketersediaan->sisa($masuk, $keluar, array_keys($tipe->all()), $r->id);
                foreach (collect($rencana)->groupBy('tipe') as $id => $g) {
                    if (($sisa[$id] ?? 0) < $g->count()) {
                        throw $tidakTersedia($tipe[$id], $g->first()['kasur']);
                    }
                }
            }

            // Kamar yang dipertahankan: tipe dan jenis kasur sama, dan masih bebas pada tanggal baru
            $tetap = [];
            foreach ($baris as $k) {
                $p = $rencana[$k->id];
                if ($k->room_id && $p['tipe'] === (int) $k->room_type_id && $p['kasur'] === $k->room?->bed_type
                    && $this->ketersediaan->bebas($k->room_id, $masuk, $keluar, $r->id)) {
                    $tetap[$k->id] = Room::with('roomType')->lockForUpdate()->find($k->room_id);
                }
            }
            $dipakai = collect($tetap)->map(fn (Room $x) => $x->id)->values()->all();

            $rincian = $tanggalBerubah ? ['tanggal '.$lama.' → '.self::rentang($masuk, $keluar)] : [];
            $pembagian = [];
            foreach ($baris as $i => $k) {
                $no = $i + 1;
                $p = $rencana[$k->id];
                $t = $tipe[$p['tipe']];
                $tamu = ['dewasa' => $p['dewasa'], 'anak' => $p['anak']];
                $room = $tetap[$k->id] ?? null;
                if (! $room) {
                    $calon = $this->calonKasur($t, $p['kasur'], $tamu, $p['extra']);
                    if ($calon === []) {
                        throw ValidationException::withMessages(['kamar' => "{$t->name} tidak punya jenis kasur untuk ".self::teksTamu($tamu).' dalam satu kamar.']);
                    }
                    foreach ($calon as $b) {
                        if ($room = $this->ketersediaan->ambilKamar($t->id, $b, $masuk, $keluar, $r->id, $dipakai)) {
                            break;
                        }
                    }
                    if (! $room) {
                        throw $olehStaf
                            ? ValidationException::withMessages(['kamar' => "Kamar {$no}: ".PilihanKamar::namaPendek($t).($p['kasur'] ? ' · '.Room::labelKasur($p['kasur']) : '')
                                .' tidak tersedia pada tanggal itu. Pilih tipe atau jenis kasur lain.'])
                            : $tidakTersedia($t, $p['kasur']);
                    }
                    $dipakai[] = $room->id;
                }
                if (! $t->muatKasur($room->bed_type, $tamu['dewasa'], $tamu['anak'], $p['extra'])) {
                    $perlu = $t->extraPerlu($room->bed_type, $tamu['dewasa'], $tamu['anak']);
                    $bisaExtra = $perlu !== null && $perlu <= $this->tambahan->extraTersedia();
                    throw ValidationException::withMessages(['kamar' => Room::labelKasur($room->bed_type).' hanya muat '.$t->teksKapasitas($room->bed_type)
                        .($p['extra'] > 0 ? " ditambah {$p['extra']} extra bed" : '').", sedangkan kamar {$no} untuk ".self::teksTamu($tamu).'. '
                        .($bisaExtra ? 'Tambahkan extra bed atau pilih jenis kasur lain.' : 'Silakan pilih jenis kasur atau tipe kamar lain.')]);
                }
                $pilih = $this->tambahan->periksa(['extra' => $p['extra'], 'sarapan' => $p['sarapan']], $t, "kamar {$no}", 'tambahan', $room->bed_type, $tamu['dewasa'], $tamu['anak']);

                $sebelum = $teks($k->roomType, $k->room?->bed_type, $awal[$k->id]);
                $nomorLama = $k->room?->room_number;
                $gantiTipe = $t->id !== (int) $k->room_type_id;
                $k->update(['room_type_id' => $t->id, 'room_id' => $room->id, 'check_in_date' => $masuk->toDateString(), 'check_out_date' => $keluar->toDateString()]
                    + ($gantiTipe ? ['price_per_night' => $t->base_price, 'discount_type' => null, 'discount_value' => null] : []));
                $this->tambahan->ganti($k->fresh(), $r, $pilih, $oleh);
                $sesudah = $teks($t, $room->bed_type, array_merge($p, $pilih));
                if ($sebelum !== $sesudah) {
                    $rincian[] = "kamar {$no} {$sebelum} → {$sesudah}";
                } elseif ($nomorLama && $nomorLama !== $room->room_number) {
                    // Jenis kasur dipertahankan: kamar lama sudah dipesan tamu lain pada tanggal baru
                    $rincian[] = "kamar {$no} nomor {$nomorLama} → {$room->room_number} (jenis kasur sama)";
                }
                $pembagian[] = "Kamar {$no} {$t->name} · ".Room::labelKasur($room->bed_type).": {$tamu['dewasa']} dewasa".($tamu['anak'] > 0 ? " {$tamu['anak']} anak" : '');
            }

            $this->susunUlangNota($r);
            $nota = $r->stayInvoice()->where('status', '!=', 'cancelled')->first();
            $totalBaru = (float) $nota?->total_amount;
            if (! $olehStaf && $totalBaru < $r->dpDibayar()) {
                throw ValidationException::withMessages(['kamar' => 'Perubahan ini membuat total lebih kecil dari uang muka. Hubungi resepsionis.']);
            }
            $rincian[] = 'total '.self::rp($totalLama).' → '.self::rp($totalBaru);
            // Oleh Front Office total boleh turun di bawah yang sudah dibayar: selisihnya masuk antrean pengembalian dana
            if ($nota && ($lebih = self::kelebihanBayar($nota)) > 0) {
                $asal = Payment::where('invoice_id', $nota->id)->where('transaction_type', 'payment')->where('status', 'success')->orderBy('id')->first();
                // Setelah commit (pratinjau yang di-rollback tidak mengembalikan dana): otomatis lewat Midtrans atau antrean
                DB::afterCommit(fn () => app(PengembalianDana::class)->kembalikan($nota, $lebih,
                    "Reservasi {$r->reservation_code} diubah, total lebih kecil dari yang sudah dibayar", $asal, "Perubahan reservasi {$r->reservation_code}"));
                $rincian[] = 'selisih '.self::rp($lebih).' masuk antrean pengembalian dana';
            }
            $this->catat($r, 'confirmed', $oleh, Reservation::AWALAN_PEMBAGIAN.implode('; ', $pembagian));
            $this->catat($r, 'confirmed', $oleh, ($oleh && $olehStaf ? "Reservasi diubah oleh {$oleh->name}: " : self::AWALAN_UBAH).implode('; ', $rincian));

            return $rincian;
        });
    }

    /** Yang sudah dibayar melebihi total nota, dikurangi pengembalian yang sudah diajukan dan belum selesai. */
    public static function kelebihanBayar(Invoice $nota): float
    {
        $menunggu = (float) Payment::where('invoice_id', $nota->id)->where('transaction_type', 'refund')->where('status', 'pending')->sum('amount');

        return max(0.0, round((float) $nota->paid_amount - $menunggu - (float) $nota->total_amount));
    }

    /**
     * Pratinjau ubahReservasi tanpa menyimpan: perubahan dijalankan lalu dibatalkan (rollback), jadi total dan galatnya sama
     * persis dengan saat disimpan.
     *
     * @return array{total: float, rincian: list<string>}
     *
     * @throws ValidationException
     */
    public function pratinjauUbah(Reservation $r, CarbonInterface $masuk, CarbonInterface $keluar, array $kamar, ?User $oleh = null, bool $olehStaf = false): array
    {
        DB::beginTransaction();
        try {
            $rincian = $this->ubahReservasi(Reservation::findOrFail($r->id), $masuk, $keluar, $kamar, $oleh, $olehStaf);

            return ['total' => (float) Invoice::where('reservation_id', $r->id)->where('invoice_type', 'stay')->where('status', '!=', 'cancelled')->value('total_amount'), 'rincian' => $rincian];
        } finally {
            DB::rollBack();
        }
    }

    /**
     * Batalkan reservasi. Uang muka dikembalikan sesuai cancellation_refund_percent bila dibatalkan paling lambat
     * batasPembatalan; selain itu uang muka tidak dikembalikan. Pengembalian dananya dicatat di menu Pembayaran.
     *
     * @return float jumlah uang muka yang dikembalikan
     */
    public function batalkan(Reservation $r, ?string $alasan, ?User $oleh): float
    {
        return KunciAksi::jalankan('batal:reservasi:'.$r->id, 60, fn () => $this->batalkanTanpaKunci($r, $alasan, $oleh));
    }

    private function batalkanTanpaKunci(Reservation $r, ?string $alasan, ?User $oleh): float
    {
        if (! in_array($r->status, ['pending_payment', 'waiting_approval', 'confirmed'], true)) {
            throw ValidationException::withMessages(['status' => 'Reservasi ini tidak bisa dibatalkan lagi.']);
        }
        if ($r->loadMissing('rooms')->rooms->contains('status', 'checked_in')) {
            throw ValidationException::withMessages(['status' => 'Tamu sudah check-in; gunakan check-out.']);
        }
        $kembali = $this->pengembalian($r);
        $dp = $r->dpDibayar();

        DB::transaction(function () use ($r, $alasan, $oleh, $kembali, $dp) {
            $keterangan = match (true) {
                $dp <= 0 => null,
                $kembali > 0 => 'uang muka '.self::teksKembali().' ('.self::rp($kembali).')',
                default => 'uang muka tidak dikembalikan karena lewat batas pengembalian ('.self::teksWaktu(self::batasPembatalan($r)).')',
            };
            $this->akhiri($r, 'cancelled', $alasan.($keterangan ? '; '.$keterangan : ''), $oleh,
                'Dibatalkan'.($keterangan ? '; '.$keterangan : ''));
            // Uang muka yang kembali: otomatis lewat Midtrans bila metodenya mendukung, selain itu antrean Keuangan > Pembayaran
            // (tamu mengisi rekening tujuan). Dijalankan setelah commit agar pembatalan yang gagal tidak mengembalikan dana.
            if ($kembali > 0 && $nota = $r->invoices()->where('invoice_type', 'stay')->orderByDesc('id')->first()) {
                $asal = Payment::where('invoice_id', $nota->id)->where('payment_purpose', 'down_payment')
                    ->where('transaction_type', 'payment')->where('status', 'success')->orderBy('id')->first();
                DB::afterCommit(fn () => app(PengembalianDana::class)->kembalikan($nota, $kembali,
                    "Reservasi {$r->reservation_code} dibatalkan, uang muka ".self::teksKembali(), $asal, "Pembatalan reservasi {$r->reservation_code}"));
            }
        });

        return $kembali;
    }

    /**
     * Penjadwal: reservasi yang uang mukanya tidak dibayar sampai batas waktu dibatalkan otomatis.
     *
     * @return list<Reservation> reservasi yang dibatalkan
     */
    public function batalkanKedaluwarsa(): array
    {
        return Reservation::where('status', 'pending_payment')->where('dp_due_at', '<=', now())->get()
            ->filter(fn (Reservation $r) => $this->batalkanBilaKedaluwarsa($r))
            ->map->fresh()->values()->all();
    }

    /** Batalkan satu reservasi bila batas bayar uang mukanya sudah lewat. Benar bila dibatalkan sekarang. */
    public function batalkanBilaKedaluwarsa(Reservation $r): bool
    {
        if ($r->status !== 'pending_payment' || ! $r->dp_due_at?->lte(now())) {
            return false;
        }

        return DB::transaction(function () use ($r) {
            $kini = Reservation::whereKey($r->id)->lockForUpdate()->first();
            if ($kini->status !== 'pending_payment') {
                return false;
            }
            $this->akhiri($kini, 'cancelled', 'Batal otomatis: uang muka tidak dibayar sampai '.self::teksWaktu($kini->dp_due_at), null,
                'Batal otomatis, uang muka tidak dibayar');
            $r->refresh();

            return true;
        });
    }

    /** Penjadwal: tamu yang tidak datang sampai batasnya (batasTidakDatang) ditandai no_show, uang muka hangus. */
    public function tandaiTidakDatang(): int
    {
        $n = 0;
        Reservation::where('status', 'confirmed')
            ->whereHas('rooms', fn ($q) => $q->where('status', 'booked')->where('check_in_date', '<=', today()->toDateString()))
            ->whereDoesntHave('rooms', fn ($q) => $q->whereIn('status', ['checked_in', 'checked_out']))
            ->with('rooms', 'logs')
            ->get()
            ->each(function (Reservation $r) use (&$n) {
                $batas = self::batasTidakDatang($r);
                if (! $batas || now()->lt($batas)) {
                    return;
                }
                $terlambat = $r->datangTerlambat() !== null;
                $ditandai = DB::transaction(function () use ($r, $batas, $terlambat) {
                    // Tamu bisa saja baru check-in saat penjadwal berjalan
                    if (Reservation::whereKey($r->id)->lockForUpdate()->value('status') !== 'confirmed') {
                        return false;
                    }
                    // "Tamu tidak datang sampai 3 Nov 2026 pukul 12.00 WITA, uang muka hangus"
                    $sampai = 'tidak datang sampai '.$batas->translatedFormat('j M Y').' pukul '.$batas->format('H.i').' WITA, uang muka hangus';
                    $this->akhiri($r, 'no_show', ($terlambat ? 'Tamu datang terlambat ' : 'Tamu ').$sampai, null, 'Tamu tidak datang, uang muka hangus');

                    return true;
                });
                $n += $ditandai ? 1 : 0;
            });

        return $n;
    }

    /**
     * Batas tamu dianggap tidak datang: jam check-out (check_out_time) keesokan hari setelah tanggal masuk, misalnya masuk
     * 2 Nov dan belum check-in sampai 3 Nov pukul 12.00. Sebelum batas, reservasi tetap bisa check-in (malam yang
     * terlewat tetap ditagihkan). Bila FO mencatat "Tamu datang terlambat", batasnya sehari setelah perkiraan tiba pukul
     * jam check-out, paling lambat jam check-out tanggal keluar.
     */
    public static function batasTidakDatang(Reservation $r): ?CarbonImmutable
    {
        $masuk = $r->masuk();
        if (! $masuk) {
            return null;
        }
        [$jam, $menit] = array_map('intval', explode('.', self::jamCheckOut()));
        $terlambat = $r->datangTerlambat();
        if (! $terlambat) {
            return $masuk->toImmutable()->addDay()->setTime($jam, $menit);
        }
        $batas = $terlambat['tiba']->toImmutable()->addDay()->setTime($jam, $menit);
        $akhir = $r->keluar()->toImmutable()->setTime($jam, $menit);

        return $batas->min($akhir);
    }

    /**
     * "Tamu datang terlambat" pada reservasi terkonfirmasi yang belum check-in. Tanggal menginap tidak berubah: kamar tetap
     * ditahan (dan ditagihkan) sejak tanggal masuk. Perkiraan tiba paling lambat sehari sebelum tanggal keluar, supaya
     * tersisa minimal 1 malam. Dicatat di reservation_logs; bila diubah lagi, log terbaru yang berlaku.
     */
    public function catatTerlambat(Reservation $r, CarbonInterface $tiba, ?string $catatan, User $oleh): void
    {
        $r->loadMissing('rooms');
        if ($r->status !== 'confirmed' || ! $r->rooms->contains('status', 'booked')
            || $r->rooms->contains(fn ($k) => in_array($k->status, ['checked_in', 'checked_out'], true))) {
            throw ValidationException::withMessages(['tiba' => 'Hanya untuk reservasi terkonfirmasi yang belum check-in.']);
        }
        $masuk = $r->masuk()->toImmutable();
        $keluar = $r->keluar()->toImmutable();
        $tiba = CarbonImmutable::parse($tiba)->startOfMinute();
        if ($tiba->lt($masuk->startOfDay())) {
            throw ValidationException::withMessages(['tiba' => 'Perkiraan tiba tidak boleh sebelum tanggal masuk, '.$masuk->translatedFormat('j F Y').'.']);
        }
        if ($tiba->toDateString() >= $keluar->toDateString()) {
            throw ValidationException::withMessages(['tiba' => 'Perkiraan tiba harus sebelum tanggal keluar ('.$keluar->translatedFormat('j F Y').'), minimal 1 malam tersisa.']);
        }
        if ($tiba->lt(now()->startOfMinute())) {
            throw ValidationException::withMessages(['tiba' => 'Perkiraan tiba sudah lewat.']);
        }
        $catatan = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $catatan)), 0, 150);

        $this->catat($r, 'confirmed', $oleh, Reservation::AWALAN_TERLAMBAT.$tiba->format('Y-m-d H:i').($catatan !== '' ? ' · '.$catatan : ''));
    }

    /** "Datang terlambat · perkiraan Sabtu 20.00" untuk lencana staf, atau null. */
    public static function lencanaTerlambat(Reservation $r): ?string
    {
        $t = $r->datangTerlambat();

        return $t ? 'Datang terlambat · perkiraan '.$t['tiba']->translatedFormat('l H.i') : null;
    }

    /** Kalimat di halaman reservasi tamu yang dicatat datang terlambat, atau null. */
    public static function teksDatangTerlambat(Reservation $r): ?string
    {
        $t = $r->status === 'confirmed' ? $r->datangTerlambat() : null;

        return $t ? 'Kami mencatat Anda akan tiba '.$t['tiba']->translatedFormat('l, j M').' sekitar pukul '.$t['tiba']->format('H.i').'. Kamar tetap kami siapkan.' : null;
    }

    /** Info di dialog check-in bagi tamu yang tiba setelah tanggal masuk: malam yang terlewat tetap ditagihkan. */
    public static function teksMalamDitahan(Reservation $r): ?string
    {
        $masuk = $r->masuk();
        if (! $masuk || ! $masuk->lt(today())) {
            return null;
        }
        $akhir = today()->subDay();
        $malam = $masuk->isSameDay($akhir) ? $masuk->translatedFormat('j M') : $masuk->translatedFormat('j M').'–'.$akhir->translatedFormat('j M');

        return "Malam {$malam} tetap ditagihkan karena kamar ditahan untuk tamu.";
    }

    /* ======================== E. Check-in ======================== */

    /**
     * Check-in pada hari kedatangan mulai check_in_time. Mulai early_check_in_from tamu boleh early check-in tanpa biaya
     * tambahan, asalkan semua kamarnya sudah Siap; kedatangan sebelum itu dihitung menginap malam sebelumnya.
     * Tamu yang terlambat (tanggal kedatangan sudah lewat) bisa check-in kapan saja.
     * Nomor kamar ditetapkan untuk baris yang belum punya, kamar harus berstatus Siap; status kamar menjadi Terisi lewat RoomStatusService.
     *
     * Reservasi instansi hanya bisa check-in dengan bukti pemesanan yang cocok ($bukti = access_token hasil verifikasi
     * kode bukti), supaya jatah instansi tidak dipakai orang yang tidak ditugaskan.
     *
     * @param  array<int, int>  $penempatan  id baris reservasi => id kamar
     */
    public function checkIn(Reservation $r, array $penempatan, bool $ktpDitahan, ?string $namaKtp, User $oleh, ?string $bukti = null): void
    {
        KunciAksi::jalankan('checkin:reservasi:'.$r->id, 60, fn () => $this->checkInTanpaKunci($r, $penempatan, $ktpDitahan, $namaKtp, $oleh, $bukti));
    }

    private function checkInTanpaKunci(Reservation $r, array $penempatan, bool $ktpDitahan, ?string $namaKtp, User $oleh, ?string $bukti = null): void
    {
        $r->loadMissing('rooms');
        if ($r->status !== 'confirmed') {
            throw ValidationException::withMessages(['status' => 'Hanya reservasi terkonfirmasi yang bisa check-in.']);
        }
        $instansi = $r->instansi();
        // Reservasi instansi langsung (dibuat Manager, penanggung jawab hadir) tidak perlu kode bukti
        if ($r->perluBukti() && ! ($bukti && $r->access_token && hash_equals((string) $r->kodeBuktiMentah(), $bukti))) {
            throw ValidationException::withMessages(['status' => 'Reservasi instansi hanya bisa check-in setelah bukti pemesanan diverifikasi.']);
        }
        $masuk = $r->masuk();
        $sekarang = now();
        if ($masuk === null || $masuk->isAfter(today())) {
            throw ValidationException::withMessages(['status' => 'Check-in baru bisa pada tanggal kedatangan, '.$masuk?->translatedFormat('j F Y').'.']);
        }
        $masa = $masuk->isSameDay(today()) ? self::masaCheckIn() : 'normal';
        if ($masa === 'terlalu_pagi') {
            throw ValidationException::withMessages(['status' => 'Kedatangan sebelum pukul '.self::jamEarlyCheckIn()
                .' dihitung menginap malam sebelumnya. Ubah tanggal masuk reservasi terlebih dahulu.']);
        }
        $early = $masa === 'early';
        if ($ktpDitahan && blank($namaKtp)) {
            throw ValidationException::withMessages(['nama_ktp' => 'Isi nama sesuai KTP yang ditahan.']);
        }

        DB::transaction(function () use ($r, $penempatan, $ktpDitahan, $namaKtp, $oleh, $instansi, $early, $sekarang) {
            $baris = ReservationRoom::where('reservation_id', $r->id)->where('status', 'booked')->lockForUpdate()->get();
            if ($baris->isEmpty()) {
                throw ValidationException::withMessages(['status' => 'Tidak ada kamar yang menunggu check-in.']);
            }
            $dipakai = [];
            foreach ($baris as $k) {
                $roomId = (int) ($penempatan[$k->id] ?? $k->room_id);
                $room = $roomId ? Room::with('roomType')->lockForUpdate()->find($roomId) : null;
                $galat = "kamar.{$k->id}";
                if (! $room) {
                    throw ValidationException::withMessages([$galat => 'Pilih nomor kamar.']);
                }
                if (in_array($room->id, $dipakai, true)) {
                    throw ValidationException::withMessages([$galat => "Kamar {$room->room_number} dipilih dua kali."]);
                }
                if ($room->room_type_id !== $k->room_type_id) {
                    throw ValidationException::withMessages([$galat => "Kamar {$room->room_number} bukan tipe yang dipesan."]);
                }
                if ($room->status !== RoomStatus::Available) {
                    throw ValidationException::withMessages([$galat => $early
                        ? "Kamar {$room->room_number} belum siap. Early check-in hanya untuk kamar berstatus Siap."
                        : "Kamar {$room->room_number} belum siap ({$room->status->label()})."]);
                }
                if (! $this->ketersediaan->bebas($room->id, $k->check_in_date, $k->check_out_date, $r->id)) {
                    throw ValidationException::withMessages([$galat => "Kamar {$room->room_number} sudah dipesan tamu lain."]);
                }
                $dipakai[] = $room->id;

                $k->update(['room_id' => $room->id, 'status' => 'checked_in', 'actual_check_in_at' => now()]);
                $this->statusKamar->change($room, RoomStatus::OccupiedClean, $instansi
                    ? "Check-in instansi, bukti diverifikasi oleh {$oleh->name}" : 'Check-in '.$r->reservation_code, $oleh, 'check-in');
            }

            $r->update(['status' => 'checked_in', 'id_card_held' => $ktpDitahan, 'id_card_holder_name' => $ktpDitahan ? trim((string) $namaKtp) : null]);
            if ($ktpDitahan) {
                $this->catat($r, null, $oleh, 'KTP atas nama '.trim((string) $namaKtp), 'id_card_received');
            }
            $this->catat($r, 'checked_in', $oleh, $early ? 'Early check-in pukul '.$sekarang->format('H.i').' WITA' : null);
            $this->susunUlangNota($r);
        });
    }

    /* ======================== F. Perpanjangan dan pindah kamar ======================== */

    /** Perpanjang menginap di kamar yang sama; harga per malam yang sama berlaku untuk malam tambahan. */
    public function perpanjang(ReservationRoom $k, CarbonInterface $keluarBaru, User $oleh): void
    {
        KunciAksi::jalankan('perpanjang:kamar:'.$k->id, 60, fn () => $this->perpanjangTanpaKunci($k, $keluarBaru, $oleh));
    }

    private function perpanjangTanpaKunci(ReservationRoom $k, CarbonInterface $keluarBaru, User $oleh): void
    {
        $k->loadMissing('reservation', 'room');
        $r = $k->reservation;
        if (! in_array($k->status, ['booked', 'checked_in'], true)) {
            throw ValidationException::withMessages(['keluar' => 'Kamar ini tidak bisa diperpanjang.']);
        }
        $keluarLama = CarbonImmutable::parse($k->check_out_date);
        if (! $keluarBaru->gt($keluarLama)) {
            throw ValidationException::withMessages(['keluar' => 'Tanggal check-out baru harus setelah '.$keluarLama->translatedFormat('j F Y').'.']);
        }
        if ($k->check_in_date->diffInDays($keluarBaru) > 366) {
            throw ValidationException::withMessages(['keluar' => 'Perpanjangan terlalu panjang.']);
        }

        $this->transaksiKamar([$k->room_type_id], function () use ($k, $r, $keluarLama, $keluarBaru, $oleh) {
            $tipe = $this->kunciTipe([$k->room_type_id]);
            $this->periksaSisa($tipe, [$k->room_type_id => 1], $keluarLama, $keluarBaru, $r->id);
            if ($k->room_id && ! $this->ketersediaan->bebas($k->room_id, $keluarLama, $keluarBaru, $r->id)) {
                throw ValidationException::withMessages(['keluar' => "Kamar {$k->room->room_number} sudah dipesan tamu lain pada tanggal tambahan. Pindahkan tamu ke kamar lain bila perlu."]);
            }
            $k->update(['check_out_date' => $keluarBaru->toDateString()]);
            $this->susunUlangNota($r);
            $this->catat($r, $r->status, $oleh, ($k->room ? 'Kamar '.$k->room->room_number : 'Kamar').' diperpanjang sampai '.$keluarBaru->translatedFormat('j M Y'));
        });
    }

    /**
     * Pindah kamar mulai hari ini: baris lama berstatus moved, baris baru dibuat dengan harga dan potongan yang sama
     * (tamu tidak dirugikan, jumlah malam bersambung). Kamar lama menjadi kotor, kamar baru menjadi terisi.
     */
    public function pindahKamar(ReservationRoom $k, Room $baru, ?string $alasan, User $oleh): ReservationRoom
    {
        return KunciAksi::jalankan('pindah:kamar:'.$k->id, 60, fn () => $this->pindahKamarTanpaKunci($k, $baru, $alasan, $oleh));
    }

    /**
     * Perpanjang dengan pindah kamar (kamar sekarang sudah dipesan tamu lain pada tanggal tambahan): alur pindah kamar
     * mulai hari ini, lalu baris di kamar baru langsung sampai tanggal keluar baru, dalam satu transaksi. Tipe sama: harga
     * per malam tetap; tipe lain: harga tipe kamar baru untuk malam di kamar baru. Malam yang sudah berjalan tetap harga lama.
     */
    public function pindahDanPerpanjang(ReservationRoom $k, Room $baru, CarbonInterface $keluarBaru, User $oleh): ReservationRoom
    {
        return KunciAksi::jalankan('perpanjang:kamar:'.$k->id, 60, function () use ($k, $baru, $keluarBaru, $oleh) {
            $keluarLama = CarbonImmutable::parse($k->check_out_date);
            $keluarBaru = CarbonImmutable::parse($keluarBaru->toDateString());
            if (! $keluarBaru->gt($keluarLama)) {
                throw ValidationException::withMessages(['kamar_baru' => 'Tanggal check-out baru harus setelah '.$keluarLama->translatedFormat('j F Y').'.']);
            }
            if ($k->check_in_date->diffInDays($keluarBaru) > 366) {
                throw ValidationException::withMessages(['kamar_baru' => 'Perpanjangan terlalu panjang.']);
            }

            return $this->pindahKamarTanpaKunci($k, $baru, null, $oleh, $keluarBaru);
        });
    }

    /** Harga per malam di kamar baru saat pindah dan perpanjang: tipe sama tetap harga baris lama, tipe lain harga tipe kamar baru. */
    public static function hargaPindahPerpanjang(ReservationRoom $k, int $tipeBaru): float
    {
        return $tipeBaru === $k->room_type_id ? (float) $k->price_per_night : (float) RoomType::whereKey($tipeBaru)->value('base_price');
    }

    /** $keluarBaru diisi oleh pindahDanPerpanjang: baris baru langsung sampai tanggal itu. */
    private function pindahKamarTanpaKunci(ReservationRoom $k, Room $baru, ?string $alasan, User $oleh, ?CarbonImmutable $keluarBaru = null): ReservationRoom
    {
        $k->loadMissing('reservation', 'room');
        $r = $k->reservation;
        if ($k->status !== 'checked_in') {
            throw ValidationException::withMessages(['kamar_baru' => 'Hanya kamar yang sedang ditempati yang bisa dipindah.']);
        }
        if ($baru->id === $k->room_id) {
            throw ValidationException::withMessages(['kamar_baru' => 'Pilih kamar yang berbeda.']);
        }
        $hariIni = today()->toImmutable();
        $keluar = $keluarBaru ?? CarbonImmutable::parse($k->check_out_date);
        if (! $keluar->gt($hariIni)) {
            throw ValidationException::withMessages(['kamar_baru' => 'Tamu dijadwalkan check-out hari ini.']);
        }

        return $this->transaksiKamar([$k->room_type_id, $baru->room_type_id], function () use ($k, $r, $baru, $alasan, $oleh, $hariIni, $keluar, $keluarBaru) {
            $baru = Room::whereKey($baru->id)->lockForUpdate()->first();
            $this->periksaKamarBebas($baru, $hariIni, $keluar, $r->id, 'kamar_baru',
                $keluarBaru ? 'Kamar %s sudah dipesan sebelum '.$keluarBaru->translatedFormat('j M Y').'. Pilih kamar lain.' : 'Kamar %s sudah dipesan pada tanggal itu.');
            if ($baru->status !== RoomStatus::Available) {
                throw ValidationException::withMessages(['kamar_baru' => "Kamar {$baru->room_number} belum siap ({$baru->status->label()})."]);
            }
            // Pindah biasa: tipe yang sama sudah dihitung baris lama. Perpanjang: malam tambahan juga harus muat di tipe kamar baru.
            if ($baru->room_type_id !== $k->room_type_id || $keluarBaru) {
                $this->periksaSisa($this->kunciTipe([$baru->room_type_id]), [$baru->room_type_id => 1], $hariIni, $keluar, $r->id);
            }

            $k->update(['check_out_date' => $hariIni->toDateString(), 'status' => 'moved', 'actual_check_out_at' => now()]);
            $barisBaru = $r->rooms()->create([
                'room_type_id' => $baru->room_type_id,
                'room_id' => $baru->id,
                'check_in_date' => $hariIni->toDateString(),
                'check_out_date' => $keluar->toDateString(),
                'price_per_night' => $keluarBaru ? self::hargaPindahPerpanjang($k, $baru->room_type_id) : $k->price_per_night,
                'discount_type' => $k->discount_type,
                'discount_value' => $k->discount_value,
                'actual_check_in_at' => now(),
                'status' => 'checked_in',
                'moved_from_id' => $k->id,
            ]);
            $this->tambahan->pindahkan($k, $barisBaru);

            $lama = $k->room;
            if ($lama && $lama->status->canTransitionTo(RoomStatus::VacantDirty)) {
                $this->statusKamar->change($lama, RoomStatus::VacantDirty, "Tamu {$r->reservation_code} pindah ke kamar {$baru->room_number}", $oleh, 'pindah-kamar');
                app(TugasHousekeepingService::class)->sinkron($lama, $lama->fresh()->status, $oleh);
            }
            $this->statusKamar->change($baru, RoomStatus::OccupiedClean, "Pindahan dari kamar {$lama?->room_number}, {$r->reservation_code}", $oleh, 'pindah-kamar');

            $this->susunUlangNota($r);
            $this->catat($r, $r->status, $oleh, $keluarBaru
                ? 'Perpanjang sampai '.$keluarBaru->translatedFormat('j M Y')." dengan pindah dari Kamar {$lama?->room_number} ke Kamar {$baru->room_number} (kamar lama sudah dipesan)"
                : "Pindah dari kamar {$lama?->room_number} ke {$baru->room_number}".($alasan ? ": {$alasan}" : ''));

            return $barisBaru;
        });
    }

    /* ======================== Bantuan ======================== */

    /** Uang muka berhasil dibayar (dipanggil dari notifikasi Midtrans, di dalam transaksi). */
    public function uangMukaDiterima(Reservation $r, string $keterangan): void
    {
        if ($r->status === 'pending_payment') {
            $r->update(['status' => 'confirmed']);
            $this->catat($r, 'confirmed', null, $keterangan);
        }
    }

    public static function rentang(?CarbonInterface $masuk, ?CarbonInterface $keluar): string
    {
        if (! $masuk || ! $keluar) {
            return '';
        }

        return $masuk->isSameMonth($keluar)
            ? $masuk->day.'–'.$keluar->translatedFormat('j M Y')
            : $masuk->translatedFormat('j M').' – '.$keluar->translatedFormat('j M Y');
    }

    private static function rp(float $n): string
    {
        return 'Rp'.number_format($n, 0, ',', '.');
    }

    /** Email pemesan diperbarui atau nama yang diisi berbeda dari data pelanggan (Pelanggan::dariIsian): dicatat di reservasi baru. */
    private function catatPerubahanPemesan(Reservation $r): void
    {
        foreach (Pelanggan::perubahanUntuk($r->customer_id) as $catatan) {
            $this->catat($r, $r->status, null, $catatan);
        }
    }

    public function catat(Reservation $r, ?string $status, ?User $oleh, ?string $catatan, string $jenis = 'status_change'): void
    {
        ReservationLog::create([
            'reservation_id' => $r->id,
            'event_type' => $jenis,
            'status' => $jenis === 'status_change' ? $status : null,
            'changed_by' => $oleh?->id,
            'changed_at' => now(),
            'note' => $catatan !== null ? mb_substr($catatan, 0, 255) : null,
        ]);
    }

    /** Akhiri reservasi (batal / tidak datang): baris kamar dibatalkan, nota ditutup, tagihan online yang belum dibayar kedaluwarsa. */
    private function akhiri(Reservation $r, string $status, ?string $catatanLog, ?User $oleh, string $catatanNota): void
    {
        $r->update(['status' => $status]);
        $r->rooms()->whereIn('status', ['booked'])->update(['status' => 'cancelled']);
        $this->tambahan->batalkan($r);
        $this->batalkanPraPesan($r);
        foreach ($r->invoices()->where('status', '!=', 'cancelled')->get() as $nota) {
            $nota->update(['status' => 'cancelled', 'note' => mb_substr($catatanNota, 0, 255)]);
            Payment::where('invoice_id', $nota->id)->where('status', 'pending')->update(['status' => 'expired']);
        }
        $this->catat($r, $status, $oleh, $catatanLog);
    }

    /**
     * Pra-pesan makanan yang belum disiapkan ikut batal bersama reservasinya (batal atau tidak datang) dan tidak masuk
     * tagihan: tagihan kamar dibatalkan, bayar sekarang yang belum lunas notanya ikut dibatalkan. Yang sudah lunas
     * dibiarkan untuk ditangani staf (pengembalian dana lewat Keuangan).
     */
    private function batalkanPraPesan(Reservation $r): void
    {
        PesananMakananService::query()->whereIn('reservation_room_id', $r->rooms()->pluck('id'))->where('status', 'pending')
            ->where(fn ($q) => $q->where('payment_mode', 'charge_to_room')->orWhereHas('invoice', fn ($i) => $i->where('status', '!=', 'paid')))
            ->with('invoice')->get()
            ->each(function (ServiceOrder $o) {
                $o->update(['status' => 'cancelled', 'note' => mb_substr(trim(($o->note ? $o->note.' · ' : '').'Dibatalkan otomatis: reservasi berakhir'), 0, 255)]);
                $o->invoice?->update(['status' => 'cancelled']);
            });
    }

    private function susunUlangNota(Reservation $r): void
    {
        $r->unsetRelation('rooms');
        $nota = $r->stayInvoice()->where('status', '!=', 'cancelled')->first();
        if ($nota) {
            $this->nota->susunKamar($nota, $r, app(FolioService::class)->awalBelumDitagih($r));
        }
    }

    private function notaMenginap(Reservation $r, ?User $oleh): Invoice
    {
        $nota = Invoice::create([
            'invoice_number' => Nomor::nota(),
            'invoice_type' => 'stay',
            'customer_id' => $r->customer_id,
            'reservation_id' => $r->id,
            'payment_term' => 'immediate',
            'issue_date' => today()->toDateString(),
            'status' => 'issued',
            'issued_by' => $oleh?->id,
        ]);

        return $this->nota->susunKamar($nota, $r);
    }

    private function barisKamar(Reservation $r, RoomType $tipe, ?Room $room, CarbonInterface $masuk, CarbonInterface $keluar, ?float $harga = null, ?string $jenisDiskon = null, ?float $nilaiDiskon = null): ReservationRoom
    {
        return $r->rooms()->create([
            'room_type_id' => $tipe->id,
            'room_id' => $room?->id,
            'check_in_date' => $masuk->toDateString(),
            'check_out_date' => $keluar->toDateString(),
            'price_per_night' => $harga ?? $tipe->base_price,
            'discount_type' => $jenisDiskon,
            'discount_value' => $nilaiDiskon,
            'status' => 'booked',
        ]);
    }

    /** Kunci baris tipe kamar agar dua pemesanan bersamaan tidak sama-sama mengambil kamar terakhir. */
    private function kunciTipe(array $ids)
    {
        $tipe = RoomType::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($tipe->count() !== count(array_unique($ids))) {
            throw ValidationException::withMessages(['kamar' => 'Tipe kamar tidak ditemukan.']);
        }

        return $tipe;
    }

    /**
     * @param  array<int, int>  $pesanan  id tipe => jumlah
     * @param  bool  $baruSaja  pemesanan tamu yang halamannya masih menunjukkan kamar tersedia: kamar baru saja diambil tamu lain
     */
    private function periksaSisa($tipe, array $pesanan, CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali = null, bool $baruSaja = false): void
    {
        $sisa = $this->ketersediaan->sisa($masuk, $keluar, array_keys($pesanan), $kecuali);
        foreach ($pesanan as $id => $n) {
            $ada = $sisa[$id] ?? 0;
            if ($ada < $n) {
                throw ValidationException::withMessages(['kamar' => match (true) {
                    // Habis sama sekali: baru saja diambil tamu lain; masih ada sisa: jumlahnya disebut
                    $baruSaja && $ada === 0 => "Maaf, {$tipe[$id]->name} ".self::BARU_SAJA_DIPESAN,
                    $ada === 0 => "{$tipe[$id]->name} sudah penuh pada tanggal itu.",
                    default => "{$tipe[$id]->name} tinggal {$ada} kamar pada tanggal itu.",
                }]);
            }
        }
    }

    /**
     * Pemesanan kamar dalam satu transaksi dengan dua lapis kunci: Cache::lock per tipe kamar (lapisan kedua, urut id
     * supaya dua pemesanan tidak saling menunggu) lalu DB::transaction, yang di dalamnya mengunci baris room_types/rooms
     * (lockForUpdate) dan menghitung ulang ketersediaan. Kunci per tipe, bukan per rentang tanggal: rentang yang
     * tumpang tindih (10-12 dan 11-13) harus tetap antre.
     *
     * @template T
     *
     * @param  list<int>  $tipe
     * @param  callable(): T  $aksi
     * @return T
     */
    private function transaksiKamar(array $tipe, callable $aksi): mixed
    {
        $tipe = array_values(array_unique(array_map('intval', $tipe)));
        sort($tipe);
        $jalan = fn () => DB::transaction($aksi);
        foreach (array_reverse($tipe) as $id) {
            $dalam = $jalan;
            $jalan = fn () => KunciAksi::tunggu('kamar:tipe:'.$id, 30, $dalam, 15, 'kamar');
        }

        return $jalan();
    }

    /** $pesanBentrok: pesan bila kamar sudah terpakai, dengan %s untuk nomor kamar. */
    private function periksaKamarBebas(?Room $room, CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali, string $kunci = 'kamar', string $pesanBentrok = 'Kamar %s sudah dipesan pada tanggal itu.'): void
    {
        if (! $room || ! $room->is_active) {
            throw ValidationException::withMessages([$kunci => 'Kamar tidak ditemukan atau nonaktif.']);
        }
        if ($room->status === RoomStatus::Maintenance) {
            throw ValidationException::withMessages([$kunci => "Kamar {$room->room_number} sedang diperbaiki."]);
        }
        if (! $this->ketersediaan->bebas($room->id, $masuk, $keluar, $kecuali)) {
            throw ValidationException::withMessages([$kunci => sprintf($pesanBentrok, $room->room_number)]);
        }
    }

    /** $palingAwal: tanggal masuk paling awal (bawaan hari ini; walk-in dini hari boleh kemarin, lihat masukPalingAwalLangsung). */
    private function periksaTanggal(CarbonInterface $masuk, CarbonInterface $keluar, int $maksMalam = self::MAKS_MALAM, ?CarbonInterface $palingAwal = null): void
    {
        $palingAwal ??= today();
        $galat = match (true) {
            $masuk->lt($palingAwal) => $palingAwal->lt(today()) ? 'Tanggal check-in paling cepat kemarin.' : 'Tanggal check-in tidak boleh sebelum hari ini.',
            $keluar->lte($masuk) => 'Tanggal check-out harus setelah check-in.',
            $masuk->diffInDays($keluar) > $maksMalam => "Maksimal {$maksMalam} malam per pemesanan.",
            default => null,
        };
        if ($galat) {
            throw ValidationException::withMessages(['tanggal' => $galat]);
        }
    }

    private function tokenUnik(): string
    {
        do {
            $token = TokenAkses::baru();
        } while (Reservation::where('access_token', $token)->exists());

        return $token;
    }
}
