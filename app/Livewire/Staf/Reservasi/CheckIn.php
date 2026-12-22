<?php

namespace App\Livewire\Staf\Reservasi;

use App\Enums\RoomStatus;
use App\Livewire\Staf\Concerns\BayarWalkIn;
use App\Livewire\Staf\Concerns\CatatDatangTerlambat;
use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomType;
use App\Rules\NomorHp;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Kamar\SaranKamar;
use App\Services\Layanan\JadwalResto;
use App\Services\Layanan\PesananMakananService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Pelanggan\ProfilPelanggan;
use App\Services\Reservasi\BuktiInstansi;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Support\IzinCekPesanan;
use App\Support\Phone;
use App\Support\QrReservasi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Check-in: reservasi terkonfirmasi yang tiba hari ini (dan yang terlambat datang tetapi belum lewat tanggal keluar).
 * FO menetapkan nomor kamar yang berstatus Siap dan mencatat KTP yang ditahan. Manager hanya melihat.
 * Sebelum jam check-in (mulai early_check_in_from) tamu yang tiba hari ini bisa early check-in: hanya kamar Siap yang ditawarkan.
 * Reservasi instansi hanya bisa check-in setelah kode bukti (turunan, bukan token akses) yang ditunjukkan tamu diverifikasi.
 * Proses check-in tampil sebagai halaman (bukan modal) di tempat daftar, dengan ?proses={kode} agar bisa dimuat ulang.
 * Setelah check-in, panel sukses menampilkan tautan layanan tamu (kirim ke WhatsApp tamu, salin) dan ringkasan pra-pesan.
 * "Tamu datang terlambat" mencatat perkiraan tiba; batas tahan kamar mengikuti ReservasiService::batasTidakDatang.
 * Datang sebagian: FO memilih kamar yang check-in sekarang ($ikut); sisanya tetap ditahan, tampil di daftar dengan lencana
 * "n kamar belum check-in" (ReservasiService::kamarBelumCheckIn), lalu check-in susulan atau dilepas di Detail reservasi.
 */
class CheckIn extends Component
{
    use BayarWalkIn;
    use CatatDatangTerlambat;
    use DengarDenyut;

    /** Isian "Terima bayar" biaya kamar walk-in perorangan terbuka di panel check-in. */
    public bool $bayarTerbuka = false;

    /** Panel check-in terbuka untuk walk-in perorangan yang belum lunas: tombol Check-in nonaktif (diisi render). */
    public bool $tahanBayar = false;

    #[Url(except: '')]
    public string $cari = '';

    /** Chip ringkasan: semua | hari-ini | terlambat | instansi (perlu verifikasi bukti) */
    #[Url(as: 'tab', except: 'hari-ini')]
    public string $saring = 'hari-ini';

    /** Tab daftar; Semua = Tiba hari ini + Terlambat + Instansi perlu verifikasi (Mendatang tidak ikut). */
    public const SARINGAN = ['hari-ini' => 'Tiba hari ini', 'terlambat' => 'Terlambat', 'instansi' => 'Instansi perlu verifikasi', 'mendatang' => 'Mendatang', 'semua' => 'Semua'];

    /** Tab Mendatang: kartu yang dimuat per langkah ("Muat lebih banyak"). */
    public const MUAT_MENDATANG = 12;

    public int $muat = self::MUAT_MENDATANG;

    /** Kartu yang disorot sebentar (kembali dari Ubah reservasi setelah tanggal masuk diubah ke hari ini). */
    #[Url(except: '')]
    public string $sorot = '';

    /** Reservasi yang dibuka untuk check-in padahal tanggal masuknya belum tiba: tampil pesan dan tombol ubah tanggal. */
    #[Locked]
    public ?int $belumTanggalId = null;

    #[Locked]
    public ?int $selectedId = null;

    /** Kode reservasi yang sedang di-check-in (halaman proses); dimuat ulang dari alamat halaman. */
    #[Url(except: '')]
    public string $proses = '';

    /** id baris reservasi => id kamar */
    public array $penempatan = [];

    /** id baris reservasi => ikut check-in sekarang (datang sebagian: sisanya check-in susulan atau dilepas). */
    public array $ikut = [];

    public bool $ktpDitahan = true;

    public string $namaKtp = '';

    /** Kode reservasi dari Daftar Reservasi (?kode=): isian kode bukti langsung untuk reservasi itu. */
    #[Url(except: '')]
    public string $kode = '';

    /** Isian "Kode bukti" (Reservation::kodeBukti, boleh dengan atau tanpa tanda hubung) */
    public string $kodeBukti = '';

    /** Kartu reservasi instansi yang sedang dalam mode verifikasi (satu kartu); kode yang diketik harus miliknya. */
    #[Locked]
    public ?int $verifikasiUntuk = null;

    /** Kode reservasi yang cocok dengan kode bukti yang diketik di kolom cari. */
    #[Locked]
    public string $cocokBukti = '';

    /** Kode bukti (mentah) reservasi instansi yang sudah diverifikasi, dipakai saat check-in. */
    #[Locked]
    public string $buktiSah = '';

    #[Locked]
    public ?int $buktiUntuk = null;

    /** Reservasi yang sedang dicatat "Tamu datang terlambat" */
    #[Locked]
    public ?int $terlambatId = null;

    /** Panel sukses setelah check-in: tautan layanan tamu, pra-pesan, kirim ke WhatsApp tamu. */
    #[Locked]
    public ?int $suksesId = null;

    /** Nomor WhatsApp tujuan tautan layanan (bawaan nomor pemesan; instansi kosong, diisi nomor staf yang menginap). */
    public string $hpKode = '';

    /** Ganti kamar instansi yang sudah ditetapkan (baris yang panelnya terbuka), kamar pengganti, alasan, catatan. */
    #[Locked]
    public ?int $gantiBaris = null;

    public string $kamarGanti = '';

    public string $alasanGanti = '';

    public string $catatanGanti = '';

    public function mount(): void
    {
        Gate::authorize('view-reservations');
        if (! isset(self::SARINGAN[$this->saring])) {
            $this->saring = 'hari-ini';
        }
        $sah = session('checkin.bukti');
        if ($sah && $r = Reservation::where('status', 'confirmed')->find($sah)) {
            $this->terapkan($r);
        }

        // Dari Daftar Reservasi: ?kode=RSV-0012, tinggal mengetik kode bukti. Reservasi instansi langsung (tanpa kode bukti)
        // dari halaman Pengajuan Instansi: kartunya disaring, dan panel check-in langsung terbuka bagi yang boleh check-in.
        if ($this->kode !== '' && $r = Reservation::where('reservation_code', mb_substr($this->kode, 0, 20))->first()) {
            if ($r->instansiLangsung()) {
                $this->cari = $r->reservation_code;
                if ($r->status === 'confirmed' && Gate::allows('manage-reservations')) {
                    $this->open($r->id);
                }
            } elseif ($r->status === 'confirmed' && self::mendatang($r) && ! $r->perluBukti()) {
                // Belum tanggalnya: kartu disaring dan pesan ubah tanggal tampil
                $this->cari = $r->reservation_code;
                $this->belumTanggalId = $r->id;
            } else {
                $this->tujuVerifikasi($r);
            }
        }
        $this->kode = '';

        // Muat ulang halaman proses check-in: ?proses=RSV-0281 membuka lagi halaman check-in reservasi itu
        $proses = mb_substr($this->proses, 0, 20);
        $this->proses = '';
        if ($proses !== '' && Gate::allows('manage-reservations') && ($r = Reservation::where('reservation_code', $proses)->whereIn('status', ['confirmed', 'checked_in'])->first())
            && ($r->status === 'confirmed' || ReservasiService::bolehCheckInSusulan($r))) {
            $this->open($r->id);
            // Dari Reservasi Langsung dengan QRIS meja (?bayar=qris): panel bayar langsung menampilkan QRIS biaya kamar
            if (request()->query('bayar') === 'qris' && $this->selectedId === $r->id && app(FolioService::class)->belumLunasCheckIn($r) > 0) {
                $this->bayarTerbuka = true;
                $this->metode = 'qris_meja';
                $this->mulaiQrisWalkIn($r);
            }
        }

        // Dari Reservasi Langsung yang langsung check-in: ?sukses=RSV-0280 membuka panel sukses reservasi itu
        $sukses = mb_substr((string) request()->query('sukses', ''), 0, 20);
        if ($sukses !== '' && $r = Reservation::where('reservation_code', $sukses)->where('status', 'checked_in')->first()) {
            $this->bukaSukses($r);
        }
    }

    /** Panel sukses: tautan layanan tamu untuk dikirim FO; nomor bawaan pemesan (instansi: diisi nomor staf yang menginap). */
    private function bukaSukses(Reservation $r): void
    {
        $this->suksesId = $r->id;
        $this->hpKode = $r->instansi() ? '' : (string) $r->customer?->phone;
        $this->resetValidation('hpKode');
    }

    /** Batas percobaan kode bukti per staf (isian di kartu dan kolom cari) supaya kode tidak bisa ditebak. */
    private const BATAS_PERCOBAAN = 10;

    private function kunciPercobaan(): string
    {
        return 'verifikasi-bukti:'.Auth::id();
    }

    /** Pesan bila batas percobaan sudah tercapai, atau null bila masih boleh (percobaan ini ikut dihitung). */
    private function cobaBukti(): ?string
    {
        $kunci = $this->kunciPercobaan();
        if (RateLimiter::tooManyAttempts($kunci, self::BATAS_PERCOBAAN)) {
            return 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($kunci).' detik.';
        }
        RateLimiter::hit($kunci, 60);

        return null;
    }

    /** Isian kode bukti di kartu: kode harus milik reservasi kartu itu. */
    public function verifikasi(BuktiInstansi $bukti): void
    {
        Gate::authorize('view-reservations');
        $untuk = $this->verifikasiUntuk ? Reservation::find($this->verifikasiUntuk) : null;
        if (! $untuk) {
            return;
        }
        $this->resetValidation('kodeBukti');
        if (trim($this->kodeBukti) === '') {
            $this->addError('kodeBukti', 'Wajib diisi.');

            return;
        }
        if ($batas = $this->cobaBukti()) {
            $this->addError('kodeBukti', $batas);

            return;
        }

        $h = $bukti->verifikasi($this->kodeBukti, $untuk);
        if ($h['bisaCheckIn'] || ($h['sah'] && $h['reservasi'] && self::mendatang($h['reservasi']))) {
            $this->terapkan($h['reservasi']);
            $this->batalVerifikasi();

            return;
        }
        // Kode dikenal tetapi belum bisa dipakai (status, jadwal): pesan dari layanan; selain itu tidak cocok
        $this->addError('kodeBukti', $h['reservasi'] ? $h['pesan']
            : "Kode bukti tidak cocok untuk {$untuk->reservation_code}. Sisa percobaan: ".RateLimiter::remaining($this->kunciPercobaan(), self::BATAS_PERCOBAAN).'.');
    }

    /** Tombol "Verifikasi bukti" pada kartu: bagian bawah kartu itu menjadi isian kode bukti; kartu lain kembali seperti semula. */
    public function mulaiVerifikasi(int $id): void
    {
        $this->tujuVerifikasi(Reservation::findOrFail($id));
    }

    public function batalVerifikasi(): void
    {
        $this->verifikasiUntuk = null;
        $this->kodeBukti = '';
        $this->resetValidation('kodeBukti');
    }

    private function tujuVerifikasi(Reservation $r): void
    {
        $this->verifikasiUntuk = $r->id;
        $this->kodeBukti = '';
        $this->resetValidation('kodeBukti');
    }

    private function terapkan(Reservation $r): void
    {
        // Kode bukti (bukan token akses) yang sudah diverifikasi; token tidak pernah masuk keadaan komponen
        $this->buktiSah = (string) $r->kodeBuktiMentah();
        $this->buktiUntuk = $r->id;
        // Kedatangan mendatang: bukti tetap berlaku setelah tanggal masuk diubah lewat Ubah reservasi lalu kembali ke sini
        if (self::mendatang($r)) {
            session(['checkin.bukti' => $r->id]);
        }
    }

    /**
     * Kolom cari juga menerima kode bukti (XXXX-XXXX, boleh tanpa tanda hubung) bila tidak cocok dengan pencarian biasa:
     * dicocokkan seperti verifikasi di kartu dan ikut batas percobaan. Bila cocok, kolom cari berisi kode reservasinya
     * (kode bukti tidak tersimpan di alamat halaman) dan reservasi itu langsung terverifikasi.
     */
    public function updatedCari(): void
    {
        $this->resetValidation('cari');
        $this->cocokBukti = '';
        $kata = trim($this->cari);
        if (QrReservasi::dariUrl($kata)) {
            $this->dariQr($kata);

            return;
        }
        if (! preg_match('/^[A-Za-z0-9]{4}-?[A-Za-z0-9]{4}$/', $kata) || $this->pencarian($kata)->exists()) {
            return;
        }
        Gate::authorize('view-reservations');
        if ($batas = $this->cobaBukti()) {
            $this->addError('cari', $batas);

            return;
        }
        $h = app(BuktiInstansi::class)->verifikasi($kata);
        if (! $h['reservasi']) {
            return;
        }
        if (! $h['bisaCheckIn'] && ! ($h['sah'] && self::mendatang($h['reservasi']))) {
            $this->addError('cari', $h['pesan']);

            return;
        }
        $this->terapkan($h['reservasi']);
        $this->batalVerifikasi();
        $this->cari = $this->cocokBukti = $h['reservasi']->reservation_code;
        $this->saring = 'semua';
    }

    /**
     * URL QR reservasi (dari tombol Pindai QR, pemindai barcode USB yang mengetik URL, atau tempelan): kode dan token diambil
     * dari URL dan dicocokkan dengan hash_equals. Token yang cocok berlaku sebagai kode bukti instansi. Kolom cari langsung
     * diganti kode reservasinya (token tidak tertinggal di alamat halaman), lalu reservasi dibuka bagi yang boleh check-in.
     * Percobaan yang tidak cocok ikut batas percobaan kode bukti.
     */
    private function dariQr(string $teks): void
    {
        Gate::authorize('view-reservations');
        $this->cari = '';
        $kunci = $this->kunciPercobaan();
        if (RateLimiter::tooManyAttempts($kunci, self::BATAS_PERCOBAAN)) {
            $this->addError('cari', 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($kunci).' detik.');

            return;
        }
        $r = QrReservasi::cocokkan($teks);
        if (! $r) {
            RateLimiter::hit($kunci, 60);
            $this->addError('cari', 'QR tidak dikenali atau tokennya tidak cocok. Ketik kode reservasi.');

            return;
        }
        $this->cari = $r->reservation_code;
        if ($r->status !== 'confirmed') {
            $this->addError('cari', $r->status === 'checked_in'
                ? "{$r->reservation_code} sudah check-in."
                : "{$r->reservation_code} tidak menunggu check-in (".(Reservation::STATUS[$r->status] ?? $r->status).').');

            return;
        }
        $this->terapkan($r);
        $this->batalVerifikasi();
        $this->saring = 'semua';
        if (Gate::allows('manage-reservations')) {
            $this->open($r->id);
        }
    }

    /**
     * Reservasi terkonfirmasi yang belum check-in, semua tanggal (kata kunci: kode reservasi, nama, atau nomor HP minimal 4 angka).
     * $hanyaMenunggu: hanya yang tanggal masuknya sudah tiba (hari ini dan terlambat); yang mendatang dimuat terpisah (mendatang()).
     */
    private function pencarian(string $kata, bool $hanyaMenunggu = false): Builder
    {
        $angka = preg_replace('/\D/', '', $kata);

        return Reservation::query()
            ->where(fn ($q) => $q->where('status', 'confirmed')
                // Datang sebagian: rombongan menginap yang masih punya kamar belum check-in (check-in susulan)
                ->orWhere(fn ($q) => $q->where('status', 'checked_in')->whereHas('rooms', fn ($b) => $b->whereIn('status', ['checked_in', 'checked_out']))))
            ->whereHas('rooms', fn ($b) => $b->where('status', 'booked')->where('check_out_date', '>', today()->toDateString())
                ->when($hanyaMenunggu, fn ($b) => $b->where('check_in_date', '<=', today()->toDateString())))
            ->when($kata !== '', fn ($q) => $q->where(fn ($q) => $q->where('reservation_code', 'like', "%{$kata}%")
                // Nama tamu sesuai KTP (bila sudah dicatat) boleh berbeda dari nama pemesan
                ->orWhere('id_card_holder_name', 'like', "%{$kata}%")
                ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', "%{$kata}%")
                    ->when(strlen($angka) >= 4, fn ($c) => $c->orWhere('phone', 'like', "%{$angka}%")))));
    }

    public function open(int $id): void
    {
        Gate::authorize('manage-reservations');
        $r = Reservation::with('rooms.room', 'customer')->whereIn('status', ['confirmed', 'checked_in'])->findOrFail($id);
        $susulan = ReservasiService::bolehCheckInSusulan($r);
        abort_if($r->status === 'checked_in' && ! $susulan, 404);
        if (! $susulan && $r->perluBukti() && $this->buktiUntuk !== $r->id) {
            $this->tujuVerifikasi($r);

            return;
        }
        // Belum tanggal kedatangan: check-in ditolak dengan petunjuk ubah tanggal masuk ke hari ini
        if (! $susulan && self::mendatang($r)) {
            $this->belumTanggalId = $r->id;
            $this->selectedId = null;

            return;
        }
        $this->belumTanggalId = null;
        $this->resetValidation();
        $this->selectedId = $r->id;
        // Kamar yang disisihkan tetapi belum Siap dikosongkan supaya FO memilih kamar yang Siap (diisi usulan di bawah).
        // Kamar instansi yang sudah ditetapkan tetap terisi; menggantinya lewat Ganti kamar (alasan wajib)
        $instansi = $r->instansi();
        $this->penempatan = $r->rooms->where('status', 'booked')
            ->mapWithKeys(fn ($b) => [$b->id => ! $instansi && $b->room_id && $b->room?->status !== RoomStatus::Available ? '' : (string) ($b->room_id ?? '')])->all();
        // Semua kamar yang tanggal masuknya sudah tiba ikut check-in; FO bisa melepas centang kamar yang tamunya belum tiba
        $this->ikut = $r->rooms->where('status', 'booked')->mapWithKeys(fn ($b) => [$b->id => ! $b->check_in_date->gt(today())])->all();
        $this->batalGanti();
        // Baris tanpa kamar langsung terisi usulan (kamar Siap); FO tetap bisa menggantinya. Kamar langganan yang Siap dan
        // bebas menjadi pilihan awal barisnya.
        $opsi = $this->opsiKamar($r);
        foreach ($opsi['usulan'] as $baris => $u) {
            if (($this->penempatan[$baris] ?? '') === '') {
                $this->penempatan[$baris] = (string) $u['id'];
            }
        }
        foreach ($opsi['langganan'] as $baris => $l) {
            if ($l['tersedia']) {
                $this->penempatan[$baris] = (string) $l['id'];
            }
        }
        $this->ktpDitahan = true;
        $this->namaKtp = (string) $r->customer?->full_name;
        $this->proses = $r->reservation_code;
    }

    /** Tambahan label pilihan kamar langganan pelanggan. */
    public const LABEL_LANGGANAN = 'Kamar langganan · paling sering ditempati';

    /** Tamu tiba hari ini sebelum jam check-in normal, dalam masa early check-in. */
    private static function early(Reservation $r): bool
    {
        return ReservasiService::masaCheckIn() === 'early' && (bool) $r->masuk()?->isSameDay(today());
    }

    /** Buka panel "Ganti kamar" untuk satu baris instansi yang kamarnya sudah ditetapkan. */
    public function mulaiGanti(int $baris): void
    {
        Gate::authorize('manage-reservations');
        $b = ReservationRoom::where('reservation_id', $this->selectedId)->where('status', 'booked')->whereNotNull('room_id')->findOrFail($baris);
        $this->batalGanti();
        $this->gantiBaris = $b->id;
    }

    public function batalGanti(): void
    {
        $this->gantiBaris = null;
        $this->reset('kamarGanti', 'alasanGanti', 'catatanGanti');
        $this->resetValidation(['kamarGanti', 'alasanGanti', 'catatanGanti']);
    }

    public function simpanGanti(ReservasiService $layanan): void
    {
        Gate::authorize('manage-reservations');
        $b = ReservationRoom::where('reservation_id', $this->selectedId)->findOrFail($this->gantiBaris);
        $this->validate(['kamarGanti' => 'required|integer', 'alasanGanti' => 'required|in:'.implode(',', array_keys(ReservasiService::ALASAN_GANTI_CHECKIN))],
            ['kamarGanti.*' => 'Pilih kamar pengganti.', 'alasanGanti.*' => 'Pilih alasan penggantian kamar.']);
        $lama = $b->room?->room_number;
        $baru = $layanan->gantiKamarCheckIn($b, Room::findOrFail((int) $this->kamarGanti), $this->alasanGanti, $this->catatanGanti, Auth::user());
        $this->penempatan[$b->id] = (string) $baru->room_id;
        $this->batalGanti();
        $this->dispatch('toast', teks: "Kamar diganti: {$lama} → {$baru->room->room_number}.");
    }

    /**
     * Tukar penempatan: tamu umum tanpa kamar setipe yang Siap dan bebas mendapat kamar baris instansi yang belum
     * check-in; baris instansi dipindah ke kamar pengganti yang ditampilkan sebelum dikonfirmasi (ReservasiService).
     */
    public function tukar(int $barisUmum, int $barisInstansi, ReservasiService $layanan): void
    {
        Gate::authorize('manage-reservations');
        $umum = ReservationRoom::where('reservation_id', $this->selectedId)->findOrFail($barisUmum);
        $calon = app(SaranKamar::class)->calonTukar($umum)->first(fn ($c) => $c['baris']->id === $barisInstansi);
        if (! $calon) {
            $this->addError('tukar', 'Kamar instansi itu sudah tidak bisa ditukar. Muat ulang daftar.');

            return;
        }
        $hasil = $layanan->tukarPenempatan($umum, $calon['baris'], Auth::user(), $calon['pengganti']?->id);
        $this->penempatan[$umum->id] = (string) $hasil['kamar']->id;
        $this->dispatch('toast', teks: "Tamu ditempatkan di Kamar {$hasil['kamar']->room_number}; {$calon['baris']->reservation->reservation_code} dipindah ke Kamar {$hasil['pengganti']->room_number}.");
    }

    public function close(): void
    {
        $this->batalGanti();
        $this->selectedId = null;
        $this->proses = '';
        $this->bayarTerbuka = false;
        $this->qris = null;
        $this->resetValidation();
    }

    /** Tombol "Terima bayar": isian pelunasan biaya kamar walk-in (tunai, kartu, transfer, atau QRIS meja). */
    public function bukaBayar(): void
    {
        Gate::authorize('manage-reservations');
        $this->bayarTerbuka = true;
        $this->kosongkanIsianBayar(null, 'cash');
    }

    public function tutupBayar(): void
    {
        $this->bayarTerbuka = false;
        $this->qris = null;
        $this->kosongkanIsianBayar();
    }

    /** Catat pelunasan biaya kamar (metode manual) atau tampilkan QRIS meja; tombol Check-in aktif setelah lunas. */
    public function terimaBayar(): void
    {
        Gate::authorize('manage-reservations');
        $r = Reservation::where('status', 'confirmed')->findOrFail($this->selectedId);
        if ($this->metode === 'qris_meja') {
            $this->mulaiQrisWalkIn($r);

            return;
        }
        if ($bayar = $this->catatBayarWalkIn($r)) {
            $this->dispatch('toast', teks: 'Pembayaran '.FolioService::rp($bayar->amount).' ('.(self::metodeWalkIn()[$bayar->method] ?? $bayar->method).') dicatat. Tamu bisa check-in.');
        }
        $this->tutupBayar();
    }

    public function mulaiTerlambat(int $id): void
    {
        Gate::authorize('manage-reservations');
        $r = Reservation::with('rooms')->whereIn('status', ['confirmed', 'checked_in'])->findOrFail($id);
        abort_if($r->status === 'checked_in' && ! ReservasiService::bolehCheckInSusulan($r), 404);
        $this->selectedId = null;
        $this->terlambatId = $r->id;
        $this->isiTerlambat($r);
    }

    public function tutupTerlambat(): void
    {
        $this->terlambatId = null;
        $this->resetValidation();
    }

    public function simpanTerlambat(ReservasiService $layanan): void
    {
        Gate::authorize('manage-reservations');
        $r = Reservation::findOrFail($this->terlambatId);
        $this->simpanTerlambatUntuk($r, $layanan);
        $this->terlambatId = null;
        $this->dispatch('toast', teks: "Perkiraan tiba {$r->reservation_code} dicatat.");
    }

    public function simpan(ReservasiService $layanan): void
    {
        Gate::authorize('manage-reservations');
        $r = Reservation::with('rooms')->findOrFail($this->selectedId);
        // Datang sebagian: hanya kamar yang dicentang; semua dicentang = semua kamar (perilaku biasa)
        $menunggu = $r->rooms->where('status', 'booked')->pluck('id')->all();
        $pilih = array_values(array_filter($menunggu, fn ($id) => (bool) ($this->ikut[$id] ?? true)));
        $layanan->checkIn($r, array_map('intval', array_filter($this->penempatan)), $this->ktpDitahan, $this->namaKtp, Auth::user(),
            $this->buktiUntuk === $r->id ? $this->buktiSah : null, count($pilih) === count($menunggu) ? null : $pilih);
        $this->close();
        if ($this->buktiUntuk === $r->id) {
            $this->buktiSah = '';
            $this->buktiUntuk = null;
            $this->batalVerifikasi();
        }
        // Tautan layanan tamu (reservasi, Resto, Laundry); gagal kirim tidak membatalkan check-in
        try {
            app(NotifikasiReservasi::class)->selamatDatang($r->fresh());
        } catch (Throwable $e) {
            Log::warning('Pesan selamat datang gagal dikirim', ['reservasi' => $r->reservation_code, 'pesan' => $e->getMessage()]);
        }
        $this->bukaSukses($r);
        $this->dispatch('toast', teks: "Check-in {$r->reservation_code} berhasil.");
    }

    public function tutupSukses(): void
    {
        $this->suksesId = null;
        $this->hpKode = '';
        $this->resetValidation('hpKode');
    }

    /** Kirim tautan layanan tamu ke nomor WhatsApp yang diisi FO; dicatat di log reservasi dengan nomor tersamar. Data pelanggan tidak diubah. */
    public function kirimTautanLayanan(NotifikasiReservasi $notifikasi, ReservasiService $layanan): void
    {
        Gate::authorize('manage-reservations');
        $r = Reservation::where('status', 'checked_in')->findOrFail($this->suksesId);
        $this->hpKode = Phone::normalizeInput($this->hpKode);
        $this->validate(['hpKode' => ['required', new NomorHp]], ['hpKode.required' => 'Isi nomor WhatsApp tamu yang menginap.']);
        $notifikasi->kirimTautanLayanan($r, $this->hpKode);
        $layanan->catat($r, null, Auth::user(), 'Tautan layanan tamu dikirim ke WhatsApp '.IzinCekPesanan::samarkan($this->hpKode));
        $this->dispatch('toast', teks: 'Tautan layanan dikirim ke '.IzinCekPesanan::samarkan($this->hpKode).'.');
    }

    /** Ringkasan panel sukses: kamar, tautan layanan tamu, dan pra-pesan makanan terjadwal yang belum disiapkan. */
    private function sukses(): ?array
    {
        $r = $this->suksesId ? Reservation::with(['rooms' => fn ($q) => $q->where('status', 'checked_in')->with('room')])->find($this->suksesId) : null;
        if (! $r || $r->status !== 'checked_in') {
            return null;
        }
        $praPesan = PesananMakananService::query()->whereIn('reservation_room_id', $r->rooms->pluck('id'))
            ->where('status', 'pending')->where('order_date', '>=', now())->orderBy('order_date')->get()
            ->filter(fn ($o) => JadwalResto::terjadwal($o));

        return [
            'kode' => $r->reservation_code,
            'kamar' => $r->rooms->map(fn ($b) => $b->room?->room_number)->filter()->sort()->values()->all(),
            // Tautan Resto bertoken reservasi; pesan WhatsApp juga memuat halaman reservasi dan Laundry
            'tautan' => $r->access_token ? $r->urlPesanMakanan() : null,
            'instansi' => $r->instansi(),
            'praPesan' => $praPesan->isEmpty() ? null
                : $praPesan->count().' pra-pesan makanan: '.$praPesan->map(fn ($o) => Str::lcfirst(JadwalResto::label($o->order_date)))->join(', '),
        ];
    }

    protected function areaDenyut(): array
    {
        return ['reservasi', 'pembayaran'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->selectedId !== null;
    }

    /**
     * Pilihan kamar per baris yang belum check-in: kamar Siap yang tidak dipakai reservasi lain, per tipe (kamar yang
     * sudah ditetapkan tetap ditawarkan; early check-in hanya kamar Siap), jenis kasur, status, kapasitas, dan usulan.
     * Usulan per baris: kamar Siap berjenis kasur sama bila kamar yang ditetapkan belum Siap, atau kamar Siap pertama
     * untuk baris yang belum punya kamar.
     * Satu kamar tidak diusulkan untuk dua baris. Kamar langganan (kamar yang paling sering ditempati pelanggan, tipe dan kasur sama, Siap, bebas)
     * menggantikan usulan dengan label LABEL_LANGGANAN; bila tidak tersedia hanya dicatat untuk keterangan.
     */
    private function opsiKamar(Reservation $r): array
    {
        $o = ['pilihan' => [], 'usulan' => [], 'kasur' => [], 'labelKasur' => [], 'mau' => [], 'kurang' => [], 'status' => [], 'nomor' => [], 'tetap' => [], 'ganti' => [], 'tukar' => [], 'langganan' => []];
        $early = self::early($r);
        // Kamar langganan: kamar yang paling sering ditempati pelanggan pada kunjungan pribadi (ProfilPelanggan::untuk, kamar)
        $langganan = $r->customer && ProfilPelanggan::pribadi($r) ? (app(ProfilPelanggan::class)->untuk($r->customer)['kamar'] ?? null) : null;
        $barisan = $r->rooms->where('status', 'booked');
        $instansi = $r->instansi();
        $saran = app(SaranKamar::class);
        foreach ($barisan as $b) {
            // Model campuran: kamar instansi sudah ditetapkan saat persetujuan, diganti hanya lewat Ganti kamar
            if ($instansi && $b->room_id) {
                $o['tetap'][$b->id] = true;
                if ($this->gantiBaris === $b->id) {
                    $o['ganti'][$b->id] = $saran->calonPengganti($b, today(), hanyaSiap: true)['setipe'];
                }
            } elseif (! $b->room_id) {
                // Tamu umum (per tipe) tanpa kamar setipe Siap yang bebas untuk seluruh malam: tawarkan tukar dengan instansi
                $o['tukar'][$b->id] = $saran->calonTukar($b);
            }
        }
        // Kamar Siap yang sudah ditetapkan ke salah satu baris tidak diusulkan untuk baris lain
        $dipakai = $barisan->filter(fn ($b) => $b->room?->status === RoomStatus::Available)->pluck('room_id')->all();
        foreach ($barisan as $b) {
            // Jenis kasur pilihan tamu = jenis kasur kamar yang ditetapkan saat memesan; kamar berjenis sama didahulukan
            $mau = $b->room?->bed_type;
            $o['mau'][$b->id] = $mau;
            // Perorangan (online dan walk-in) dengan acuan jenis kasur: hanya kamar Siap, dikelompokkan "Sesuai pesanan" dan
            // "Jenis kasur berbeda" (boleh dipilih tanpa alasan, dicatat otomatis saat check-in)
            $berkelompok = $mau && ! $instansi;
            $bebas = app(KetersediaanKamar::class)->kamarBebas($b->check_in_date, $b->check_out_date, [$b->room_type_id], $r->id)
                // Early check-in hanya untuk kamar berstatus Siap; yang belum siap tidak ditawarkan
                ->when($early || $berkelompok, fn ($k) => $k->where('status', 'available'))
                ->sortBy(fn ($k) => [$mau && $k->bed_type !== $mau ? 1 : 0, $k->status === 'available' ? 0 : 1, strlen($k->room_number), $k->room_number]);
            $o['pilihan'][$b->id] = $bebas
                ->mapWithKeys(fn ($k) => [$k->id => ['label' => 'Kamar '.$k->room_number.' · '.Room::labelKasur($k->bed_type).($k->status === 'available' ? '' : ' (belum siap)'),
                    'warna' => $k->status === 'available' ? '#5C9E67' : '#D4514A']
                    + ($berkelompok ? ($k->bed_type === $mau
                        ? ['grup' => 'Sesuai pesanan ('.Room::labelKasur($mau).')']
                        : ['grup' => 'Jenis kasur berbeda', 'nada' => 'peringatan', 'warna' => '#E8AC45']) : [])])
                ->all();
            $o['kasur'][$b->id] = $bebas->mapWithKeys(fn ($k) => [$k->id => $k->bed_type])->all();
            $o['nomor'][$b->id] = $bebas->mapWithKeys(fn ($k) => [$k->id => $k->room_number])->all();
            // Lencana status di samping pilihan: Siap, Kotor, atau status lain
            $o['status'][$b->id] = $bebas->mapWithKeys(function ($k) {
                $s = RoomStatus::from($k->status);

                return [$k->id => ['l' => match ($s) {
                    RoomStatus::Available => 'Siap', RoomStatus::VacantDirty => 'Kotor', default => $s->label()
                }, 'gaya' => $s->gaya()]];
            })->all();
            // Kamar yang menampung lebih sedikit tamu daripada kasur pesanan (RoomType::kapasitasKasur)
            $o['kurang'][$b->id] = $mau ? $bebas->mapWithKeys(fn ($k) => [$k->id => $b->roomType->kurangDari($k->bed_type, $b->roomType->kapasitasKasur($mau))])->all() : [];
            $o['labelKasur'][$b->id] = $bebas->mapWithKeys(fn ($k) => [$k->id => Room::labelKasur($k->bed_type)])->all();

            $siap = $bebas->where('status', 'available')->reject(fn ($k) => in_array((int) $k->id, $dipakai) && (int) $k->id !== (int) $b->room_id);
            // Kamar langganan bertipe dan berkasur sama (satu baris saja): Siap dan bebas = pilihan awal berlencana; selain itu
            // hanya keterangan "sedang dipakai", tanpa memaksa
            if ($langganan && ! isset($o['tetap'][$b->id]) && (int) $langganan['tipe_id'] === (int) $b->room_type_id
                && (! $mau || $langganan['kasur'] === $mau)) {
                $ada = $siap->firstWhere('id', $langganan['id']);
                $o['langganan'][$b->id] = ['id' => (int) $langganan['id'], 'nomor' => $langganan['nomor'], 'tersedia' => $ada !== null];
                if ($ada) {
                    $o['pilihan'][$b->id][$ada->id]['label'] .= ' · '.self::LABEL_LANGGANAN;
                    $dipakai[] = (int) $ada->id;
                    $langganan = null;

                    continue;
                }
                $langganan = null;
            }
            $belumSiap = ! $b->room || $b->room->status !== RoomStatus::Available;
            $sama = $mau && $b->room && $belumSiap ? $siap->first(fn ($k) => $k->bed_type === $mau) : null;
            $usul = match (true) {
                $sama !== null => ['id' => $sama->id, 'nomor' => $sama->room_number, 'alasan' => 'siap, jenis kasur sama dengan pesanan'],
                $belumSiap && ($k = $siap->first()) !== null => ['id' => $k->id, 'nomor' => $k->room_number,
                    'alasan' => $mau && $k->bed_type !== $mau ? 'siap, jenis kasur berbeda dari pesanan' : 'siap, tipe sesuai pesanan'],
                default => null,
            };
            // Kamar yang sudah ditetapkan dan Siap tidak perlu usulan; kamar instansi yang ditetapkan memakai Ganti kamar
            if ($usul && (int) $usul['id'] !== (int) $b->room_id && ! isset($o['tetap'][$b->id])) {
                $o['usulan'][$b->id] = $usul;
                $dipakai[] = (int) $usul['id'];
            }
        }

        return $o;
    }

    /** Kelompok urutan kartu: 0 terlambat, 1 instansi yang menunggu verifikasi bukti, 2 tiba hari ini, 3 mendatang. */
    private function kelompok(Reservation $x): int
    {
        return match (true) {
            self::mendatang($x) => 3,
            self::terlambat($x) => 0,
            ! ReservasiService::bolehCheckInSusulan($x) && $x->perluBukti() && $this->buktiUntuk !== $x->id => 1,
            default => 2,
        };
    }

    /** Tanggal masuk setelah hari ini. */
    public static function mendatang(Reservation $x): bool
    {
        return (bool) $x->masuk()?->gt(today());
    }

    /** Reservasi mendatang (semua kamar yang menunggu masuk setelah hari ini), urut tanggal masuk terdekat lalu kode reservasi. */
    private function kueriMendatang(): Builder
    {
        return Reservation::query()->where('status', 'confirmed')
            ->whereHas('rooms', fn ($b) => $b->where('status', 'booked')->where('check_in_date', '>', today()->toDateString()))
            ->whereDoesntHave('rooms', fn ($b) => $b->where('status', 'booked')->where('check_in_date', '<=', today()->toDateString()))
            ->addSelect(['masuk_awal' => ReservationRoom::query()->selectRaw('MIN(check_in_date)')
                ->whereColumn('reservation_id', 'reservations.id')->where('status', 'booked')])
            ->orderBy('masuk_awal')->orderBy('reservation_code');
    }

    public function muatLagi(): void
    {
        $this->muat += self::MUAT_MENDATANG;
    }

    public function updatedSaring(): void
    {
        $this->muat = self::MUAT_MENDATANG;
    }

    /** Tanggal masuk sudah lewat. Sebelum jam early check-in, tamu kemarin masih dihitung tiba hari ini (dini hari, malam sebelumnya). */
    public static function terlambat(Reservation $x): bool
    {
        return (bool) $x->masuk()?->lt(ReservasiService::masukPalingAwalLangsung());
    }

    /** Ubah reservasi (halaman detail reservasi) dengan tanggal masuk terisi hari ini; setelah disimpan kembali ke Check-in. */
    public static function urlUbahKeHariIni(Reservation $x): string
    {
        return route('staf.reservasi.detail', ['kode' => $x->reservation_code, 'ubah' => today()->toDateString(), 'kembali' => 'check-in']);
    }

    /**
     * Kolom "Kamar malam ini" kartu Mendatang, per kamar: kamar yang ditetapkan bebas malam ini ('kosong'), terpakai tetapi
     * tipe yang sama masih ada ('terisi'), atau tidak ada kamar setipe yang bebas ('penuh'). Lalu pratinjau hasil ubah tanggal.
     *
     * @return array{kamar: list<array{keadaan: string, teks: string, ket: ?string}>, pratinjau: string, keadaan: string}
     */
    private function kamarMalamIni(Reservation $x, KetersediaanKamar $ketersediaan): array
    {
        [$hariIni, $besok] = [today()->toImmutable(), today()->addDay()->toImmutable()];
        $sisa = $ketersediaan->sisa($hariIni, $besok, null, $x->id);
        $baris = $x->rooms->where('status', 'booked')->values();
        $pakaiTipe = [];
        $kamar = $baris->map(function ($b) use ($ketersediaan, $hariIni, $besok, $sisa, $x, &$pakaiTipe) {
            $tipe = $b->roomType?->name ?? 'kamar';
            $pakaiTipe[$b->room_type_id] = ($pakaiTipe[$b->room_type_id] ?? 0) + 1;
            $adaSetipe = ($sisa[$b->room_type_id] ?? 0) >= $pakaiTipe[$b->room_type_id];
            if ($b->room_id && $ketersediaan->bebas($b->room_id, $hariIni, $besok, $x->id) && $b->room?->status !== RoomStatus::Maintenance) {
                return ['keadaan' => 'kosong', 'teks' => $b->room->room_number.' kosong', 'ket' => null];
            }
            if (! $adaSetipe) {
                return ['keadaan' => 'penuh', 'teks' => 'Tipe penuh malam ini', 'ket' => $tipe];
            }

            return $b->room_id
                ? ['keadaan' => 'terisi', 'teks' => $b->room->room_number.' terisi', 'ket' => "Tipe {$tipe} lain masih ada"]
                : ['keadaan' => 'kosong', 'teks' => "{$tipe} tersedia", 'ket' => null];
        })->all();
        $keadaan = collect($kamar)->contains('keadaan', 'penuh') ? 'penuh' : (collect($kamar)->contains('keadaan', 'terisi') ? 'terisi' : 'kosong');

        $masuk = $x->masuk();
        $keluar = $x->keluar();
        $tambahMalam = $masuk ? (int) $hariIni->diffInDays($masuk) : 0;
        $biaya = $baris->sum(fn ($b) => (float) $b->price_per_night) * $tambahMalam;
        $tipeTerisi = collect($kamar)->firstWhere('keadaan', 'terisi');
        $pratinjau = match ($keadaan) {
            'penuh' => 'Tipe penuh malam ini, pilih tipe lain di Ubah Reservasi',
            'terisi' => 'Kamar akan dipindah ke '.Str::after((string) $tipeTerisi['ket'], 'Tipe ').' yang kosong',
            default => 'Menjadi '.$hariIni->translatedFormat($keluar && $hariIni->isSameMonth($keluar) ? 'D j' : 'D j M').' – '.$keluar?->translatedFormat('D j M')
                .' · '.($keluar ? (int) $hariIni->diffInDays($keluar) : 0).' malam · +Rp'.number_format($biaya, 0, ',', '.'),
        };
        $pratinjau = str_replace(' lain masih ada yang kosong', ' lain yang kosong', $pratinjau);

        return ['kamar' => $kamar, 'pratinjau' => $pratinjau, 'keadaan' => $keadaan];
    }

    public function render(KetersediaanKamar $ketersediaan): View
    {
        $kata = trim($this->cari);
        // stayInvoice.payments untuk ringkasan pembayaran (RingkasanPembayaran) tanpa query per kartu
        $muatRelasi = ['customer', 'institution', 'request', 'rooms.roomType', 'rooms.room', 'rooms.tambahan', 'stayInvoice.payments', 'logs'];
        $saring = isset(self::SARINGAN[$this->saring]) ? $this->saring : 'hari-ini';
        $jumlahMendatang = $kata !== '' ? 0 : (clone $this->kueriMendatang())->count();
        $adaLagi = false;
        if ($kata !== '') {
            // Hasil pencarian dari semua tanggal, urut tanggal masuk terdekat; tab disembunyikan sementara
            $daftar = $this->pencarian($kata)->with($muatRelasi)->orderBy('id')->get()
                ->sortBy(fn ($x) => [$x->masuk()?->toDateString(), $x->reservation_code])->values();
            $menunggu = collect();
        } else {
            $menunggu = $this->pencarian('', true)->with($muatRelasi)->orderBy('id')->get()
                // Terlambat dulu, lalu instansi yang menunggu verifikasi, lalu tiba hari ini; masing-masing urut nama
                ->sortBy(fn ($x) => [$this->kelompok($x), mb_strtolower((string) $x->customer?->full_name), $x->id])->values();
            if ($saring === 'mendatang') {
                // Hanya kartu yang dimuat (bertahap) yang dihitung ketersediaan kamarnya
                $daftar = $this->kueriMendatang()->with($muatRelasi)->limit($this->muat)->get();
                $adaLagi = $jumlahMendatang > $daftar->count();
            }
        }
        $cocok = [
            'hari-ini' => fn ($x) => ! self::terlambat($x),
            'terlambat' => fn ($x) => self::terlambat($x),
            'instansi' => fn ($x) => ! ReservasiService::bolehCheckInSusulan($x) && $x->perluBukti() && $this->buktiUntuk !== $x->id,
            'semua' => fn ($x) => true,
        ];
        if ($kata === '' && $saring !== 'mendatang') {
            $daftar = $menunggu->filter($cocok[$saring])->values();
        }
        $malamIni = $daftar->filter(fn ($x) => self::mendatang($x))->mapWithKeys(fn ($x) => [$x->id => $this->kamarMalamIni($x, $ketersediaan)]);
        $belum = $this->belumTanggalId ? Reservation::where('status', 'confirmed')->find($this->belumTanggalId) : null;

        $r = $this->selectedId ? Reservation::with('rooms.roomType', 'rooms.room', 'customer', 'institution', 'request', 'logs', 'stayInvoice.payments')->find($this->selectedId) : null;
        $opsi = $r ? $this->opsiKamar($r) : ['pilihan' => [], 'usulan' => [], 'kasur' => [], 'labelKasur' => [], 'mau' => [], 'kurang' => [], 'status' => [], 'nomor' => [], 'tetap' => [], 'ganti' => [], 'tukar' => [], 'langganan' => []];
        $early = $r && self::early($r);
        // Walk-in perorangan: biaya kamar wajib lunas sebelum check-in (Reservation::wajibLunasSebelumCheckIn)
        $belumLunas = $r ? app(FolioService::class)->belumLunasCheckIn($r) : 0.0;
        $this->tahanBayar = $belumLunas > 0;

        return view('livewire.staf.reservasi.check-in', [
            'daftar' => $daftar,
            'jumlahTab' => $kata !== '' ? [] : collect($cocok)->map(fn ($f) => $menunggu->filter($f)->count())->all() + ['mendatang' => $jumlahMendatang],
            'adaLagi' => $adaLagi,
            'saringAktif' => $saring,
            'sedangCari' => $kata !== '',
            'malamIni' => $malamIni,
            'belum' => $belum && self::mendatang($belum) ? $belum : null,
            // Tautan ke Daftar Reservasi berstatus menginap
            'sudahMasuk' => ReservationRoom::whereNull('moved_from_id')->whereDate('actual_check_in_at', today())->distinct()->count('reservation_id'),
            'sukses' => $this->sukses(),
            'r' => $r,
            'pilihanKamar' => $opsi['pilihan'],
            'usulan' => $opsi['usulan'],
            'langganan' => $opsi['langganan'],
            // Kartu profil CRM pemesan (kunjungan pribadi): segmen, label kunjungan, terakhir menginap
            'profilPemesan' => $r && $r->customer && ProfilPelanggan::pribadi($r) ? [
                'profil' => $p = app(ProfilPelanggan::class)->untuk($r->customer),
                'label' => ProfilPelanggan::labelKunjungan(app(ProfilPelanggan::class)->kunjunganKe($r), $p['kunjungan']['rombongan'] > 0),
                'tautan' => Gate::allows('view-customers') ? route('staf.pelanggan', ['lihat' => $r->customer_id]) : null,
            ] : null,
            'kasurKamar' => $opsi['kasur'],
            'labelKasurKamar' => $opsi['labelKasur'],
            'mauKasur' => $opsi['mau'],
            'kurangMuat' => $opsi['kurang'],
            'statusKamar' => $opsi['status'],
            'nomorKamar' => $opsi['nomor'],
            // Kamar instansi yang ditetapkan (Ganti kamar), calon penggantinya, dan tawaran tukar penempatan tamu umum
            'kamarTetap' => $opsi['tetap'],
            'calonGanti' => $opsi['ganti'],
            'calonTukar' => $opsi['tukar'],
            'alasanGantiPilihan' => ReservasiService::ALASAN_GANTI_CHECKIN,
            'bolehKelola' => Gate::allows('manage-reservations'),
            // Banner hanya antara early_check_in_from dan check_in_time
            'masaEarly' => ReservasiService::masaCheckIn() === 'early',
            'early' => $early,
            'belumLunas' => $belumLunas,
            'metodeWalkIn' => self::metodeWalkIn(),
            'malamDitahan' => $r ? ReservasiService::teksMalamDitahan($r) : null,
            // Check-in susulan (datang sebagian): KTP sudah dicatat saat kamar pertama check-in
            'susulan' => $r && ReservasiService::bolehCheckInSusulan($r),
            'rt' => $this->terlambatId ? Reservation::with('rooms', 'customer', 'logs')->find($this->terlambatId) : null,
            'jamCheckIn' => ReservasiService::jamCheckIn(),
            'namaTipe' => RoomType::pluck('name', 'id'),
        ])->layout('components.layouts.staf', ['title' => 'Check-in']);
    }
}
