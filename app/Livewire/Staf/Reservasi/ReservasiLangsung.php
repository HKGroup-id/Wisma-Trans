<?php

namespace App\Livewire\Staf\Reservasi;

use App\Enums\RoomStatus;
use App\Livewire\Staf\Concerns\BayarWalkIn;
use App\Models\Customer;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Rules\EmailWajar;
use App\Rules\NomorHp;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Keuangan\PembayaranService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Pelanggan\ProfilPelanggan;
use App\Services\Reservasi\DetailMenginap;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
use App\Support\Pelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use App\Support\TokenSekali;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Throwable;

/**
 * Reservasi langsung (walk-in) oleh Front Office: cek ketersediaan, tamu memilih nomor kamar, data tamu dicatat.
 * Biaya kamar (kamar semua malam, extra bed, sarapan tambahan) wajib lunas sebelum check-in
 * (Reservation::wajibLunasSebelumCheckIn). "Check-in sekarang": simpan, catat pelunasan (tunai/kartu/transfer, BayarWalkIn),
 * lalu check-in; QRIS meja diarahkan ke halaman Check-in dengan panel QRIS terbuka. Tanpa check-in sekarang (pesanan untuk
 * tanggal lain): uang muka persenUangMuka (atau lunas) wajib dibayar di kasir saat itu juga dengan metode manual
 * PembayaranService::METODE; reservasi hanya tersimpan bila pembayarannya tercatat (ReservasiService::buatLangsung dengan
 * bayarDiMuka, satu transaksi). Sisanya dilunasi di halaman Check-in saat tamu datang. Layanan selama menginap tetap
 * ditagihkan ke kamar dan dibayar saat check-out.
 * Per kamar bisa ditambah Extra bed dan Sarapan tambahan dengan aturan yang sama seperti pemesanan online (TambahanKamar).
 */
class ReservasiLangsung extends Component
{
    use BayarWalkIn;

    public string $masuk = '';

    public string $keluar = '';

    /** @var list<string> id kamar terpilih */
    public array $kamar = [];

    /** Saring pilihan kamar per jenis kasur (Room::BED_TYPES); kosong = semua. */
    public string $saringKasur = '';

    /** Extra bed dan Sarapan tambahan per kamar: id kamar => ['extra' => n, 'sarapan' => n]. */
    public array $tambahan = [];

    /** id kamar => true bila sarapan tambahannya baru dipotong karena extra bed (catatan di baris kamar). */
    public array $sarapanDipotong = [];

    /**
     * Dewasa dan anak per kamar terpilih: id kamar => ['dewasa' => n, 'anak' => n]. Untuk peringatan kapasitas dan batas
     * Sarapan tambahan; tidak disimpan. Kamar yang belum diisi memakai batas sarapan cadangan (TambahanKamar::maksSarapan).
     */
    public array $tamuKamar = [];

    public string $nama = '';

    public string $hp = '';

    public string $email = '';

    public string $permintaan = '';

    public bool $langsungCheckIn = true;

    public bool $ktpDitahan = true;

    /** Pesanan untuk tanggal lain: 'dp' = bayar uang muka (bawaan), 'lunas' = bayar lunas sekarang. */
    public string $bayarDiMuka = 'dp';

    public string $namaKtp = '';

    /** Pesan bila kamar dari kalender (?kamar=) tidak tersedia pada tanggal itu. */
    public string $peringatanKamar = '';

    /** Pelanggan lama yang cocok dengan nomor HP (dicari saat isian HP ditinggalkan), untuk kartu rekomendasi CRM. */
    #[Locked]
    public ?int $pelangganLama = null;

    /** Dari klik sel kosong di Kalender Ketersediaan: ?kamar={id}&masuk={Y-m-d} mengisi awal formulir. */
    /** Token sekali pakai formulir ini (TokenSekali): kiriman ganda hanya membuat satu reservasi. */
    #[Locked]
    public string $tokenKirim = '';

    public function mount(): void
    {
        Gate::authorize('manage-reservations');
        $this->tokenKirim = TokenSekali::buat('reservasi-langsung');
        // Dini hari (sebelum jam early check-in) tamu walk-in dihitung menginap mulai malam sebelumnya
        $this->masuk = ReservasiService::masukPalingAwalLangsung()->toDateString();
        $masuk = (string) request()->query('masuk', '');
        // Tanggal yang tidak valid atau sudah lewat diabaikan
        $m = $masuk !== '' ? rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $masuk), null, false) : null;
        if ($m && $m->format('Y-m-d') === $masuk && ! $m->lt(ReservasiService::masukPalingAwalLangsung())) {
            $this->masuk = $masuk;
        }
        $this->keluar = CarbonImmutable::parse($this->masuk)->addDay()->toDateString();

        if ($id = request()->integer('kamar')) {
            $room = Room::find($id);
            [$m, $k] = $this->tanggal();
            $bebas = $room && $this->kamarIzin($m, $k)->contains('id', $room->id);
            if ($bebas) {
                $this->kamar = [(string) $room->id];
            } elseif ($room) {
                $this->peringatanKamar = "Kamar {$room->room_number} tidak tersedia pada ".$m->translatedFormat('j M').', pilih kamar lain.';
            }
        }
    }

    public function updated(string $nama): void
    {
        if ($nama === 'hp') {
            $hp = Phone::normalizeInput($this->hp);
            $this->pelangganLama = Phone::isValidMobile($hp) ? Customer::where('phone', $hp)->value('id') : null;

            return;
        }
        // Jumlah tamu berubah: sarapan tambahan kamar itu dipotong ke batas yang baru
        if (preg_match('/^tamuKamar\.(\d+)\./', $nama, $m) && isset($this->tambahan[$m[1]]) && $room = Room::with('roomType')->find((int) $m[1])) {
            $this->tambahan[$m[1]] = app(TambahanKamar::class)->rapikan($this->tambahan[$m[1]], $room->roomType, $room->bed_type, ...$this->tamu((int) $m[1]));
            unset($this->sarapanDipotong[$m[1]]);
        }
        // Ganti tanggal atau pilihan check-in sekarang: kamar yang sudah tidak diizinkan dilepas dari pilihan
        if (in_array($nama, ['masuk', 'keluar', 'langsungCheckIn'], true) && $this->tanggal()) {
            [$m, $k] = $this->tanggal();
            $bebas = $this->kamarIzin($m, $k)->pluck('id')->map(fn ($id) => (string) $id)->all();
            $this->kamar = array_values(array_intersect($this->kamar, $bebas));
        }
        // Pesanan untuk tanggal lain tidak memakai QRIS meja: metode dipilih ulang
        if (in_array($nama, ['masuk', 'keluar', 'langsungCheckIn'], true) && ! $this->checkInSekarang() && ! array_key_exists($this->metode, PembayaranService::METODE)) {
            $this->metode = '';
            $this->resetValidation('metode');
        }
        if ($nama === 'bayarDiMuka' && ! in_array($this->bayarDiMuka, ['dp', 'lunas'], true)) {
            $this->bayarDiMuka = 'dp';
        }
    }

    /** Tautan "Hapus" di ringkasan: lepas satu kamar dari pilihan beserta tambahannya. */
    public function hapusKamar(int $id): void
    {
        $this->kamar = array_values(array_diff($this->kamar, [(string) $id]));
        unset($this->tambahan[$id], $this->tamuKamar[$id], $this->sarapanDipotong[$id]);
    }

    /** Dewasa dan anak yang diisi untuk satu kamar, atau [null, null] bila belum diisi. */
    private function tamu(int $kamarId): array
    {
        $dewasa = max(0, (int) ($this->tamuKamar[$kamarId]['dewasa'] ?? 0));
        $anak = max(0, (int) ($this->tamuKamar[$kamarId]['anak'] ?? 0));

        return $dewasa + $anak > 0 ? [$dewasa, $anak] : [null, null];
    }

    /** Centang atau ubah jumlah tambahan satu kamar terpilih. Sarapan tambahan dipotong ke batas kamar itu. */
    public function aturTambahan(int $kamarId, string $jenis, int $jumlah, TambahanKamar $tambahan): void
    {
        $room = in_array((string) $kamarId, $this->kamar, true) ? Room::with('roomType')->find($kamarId) : null;
        if (! $room || ! in_array($jenis, ['extra', 'sarapan'], true)) {
            return;
        }
        $sebelum = (int) ($this->tambahan[$kamarId]['sarapan'] ?? 0);
        $this->tambahan[$kamarId] = $tambahan->rapikan([$jenis => $jumlah] + ($this->tambahan[$kamarId] ?? []), $room->roomType, $room->bed_type, ...$this->tamu($kamarId));
        // Extra bed membuat sarapan tambahan melebihi batas: dipotong, dengan catatan di baris kamar itu sampai pilihan berubah
        $this->sarapanDipotong[$kamarId] = $jenis === 'extra' && $this->tambahan[$kamarId]['sarapan'] < $sebelum;
        $this->resetErrorBag('tambahan');
    }

    /** Check-in sekarang: dicentang dan tanggal masuk hari ini (atau kemarin bagi walk-in dini hari). */
    private function checkInSekarang(): bool
    {
        return $this->langsungCheckIn && $this->masuk !== '' && $this->masuk <= today()->toDateString();
    }

    /**
     * Kamar yang boleh dipilih: tersedia untuk rentang tanggal itu (KetersediaanKamar::kamarBebas); untuk check-in sekarang
     * hanya kamar berstatus Siap. Dipakai tampilan, pemilihan, dan pemeriksaan ulang saat simpan.
     */
    private function kamarIzin(CarbonImmutable $masuk, CarbonImmutable $keluar): Collection
    {
        $bebas = app(KetersediaanKamar::class)->kamarBebas($masuk, $keluar);

        return $this->checkInSekarang() ? $bebas->where('status', RoomStatus::Available->value)->values() : $bebas;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    private function tanggal(): ?array
    {
        try {
            $m = CarbonImmutable::createFromFormat('!Y-m-d', $this->masuk);
            $k = CarbonImmutable::createFromFormat('!Y-m-d', $this->keluar);
        } catch (Throwable) {
            return null;
        }

        return $m && $k && $k->gt($m) && ! $m->lt(ReservasiService::masukPalingAwalLangsung()) ? [$m, $k] : null;
    }

    public function simpan(ReservasiService $layanan)
    {
        Gate::authorize('manage-reservations');
        if ($ada = TokenSekali::hasil($this->tokenKirim)) {
            return $this->redirect($ada['url']);
        }
        $this->nama = PersonName::normalize($this->nama);
        $this->hp = Phone::normalizeInput($this->hp);
        $this->email = Str::lower(trim($this->email));
        $palingAwal = ReservasiService::masukPalingAwalLangsung();
        $this->validate([
            'masuk' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$palingAwal->toDateString()],
            'keluar' => ['required', 'date_format:Y-m-d', 'after:masuk'],
            'kamar' => ['required', 'array', 'min:1'],
            'nama' => ['required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'hp' => ['required', new NomorHp],
            'email' => ['nullable', 'max:150', new EmailWajar],
            'permintaan' => ['nullable', 'string', 'max:500'],
        ], [
            'masuk.after_or_equal' => $palingAwal->lt(today()) ? 'Tanggal check-in paling cepat kemarin.' : 'Tanggal check-in tidak boleh sebelum hari ini.',
            'keluar.after' => 'Check-out harus setelah check-in.',
            'kamar.required' => 'Pilih minimal satu kamar.',
            'nama.required' => 'Isi nama tamu.',
            'nama.min' => 'Minimal 3 huruf.',
            'nama.regex' => PersonName::MESSAGE,
            'hp.required' => 'Isi nomor HP tamu.',
        ]);

        // Server memeriksa ulang: kamar yang dikirim harus termasuk daftar yang diizinkan (tersedia; Siap bila check-in sekarang)
        [$m, $k] = $this->tanggal() ?? [CarbonImmutable::parse($this->masuk), CarbonImmutable::parse($this->keluar)];
        $izin = $this->kamarIzin($m, $k)->pluck('id')->all();
        $ditolak = Room::whereIn('id', array_diff(array_map('intval', $this->kamar), $izin))->orderBy('room_number')->pluck('room_number');
        if ($ditolak->isNotEmpty()) {
            throw ValidationException::withMessages(['kamar' => 'Kamar '.$ditolak->join(', ').($this->checkInSekarang()
                ? ' belum Siap atau tidak tersedia untuk check-in sekarang. Pilih kamar lain.' : ' tidak tersedia untuk tanggal ini. Pilih kamar lain.')]);
        }

        // Isian pembayaran diperiksa dulu supaya galatnya tampil sebelum menyimpan: pelunasan check-in sekarang (metode manual),
        // atau uang muka/pelunasan pesanan untuk tanggal lain (nominal tetap, tanpa QRIS meja)
        if ($this->checkInSekarang() && $this->metode !== 'qris_meja') {
            $this->periksaBayarWalkIn($this->perkiraanTotal(), 'Biaya kamar walk-in');
        } elseif (! $this->checkInSekarang()) {
            $this->jumlah = '';
            $this->periksaIsianBayar($this->wajibDiMuka($this->perkiraanTotal()), 'Uang muka walk-in', PembayaranService::METODE);
        }

        $hasil = TokenSekali::jalankan($this->tokenKirim, 60, fn () => $this->buatReservasi($layanan));

        return $this->redirect($hasil['url']);
    }

    /** @return array{kode: string, url: string} */
    private function buatReservasi(ReservasiService $layanan): array
    {
        $tamu = Pelanggan::dariIsian(['name' => $this->nama, 'phone' => $this->hp, 'email' => $this->email ?: null], null, 'hp');
        $fo = Auth::user();
        $tambahan = collect($this->kamar)->mapWithKeys(fn ($id) => [(int) $id => $this->tambahan[$id] ?? []])->all();
        // Jumlah tamu per kamar untuk batas sarapan tambahan (yang diisi, atau null = batas atas kamar penuh): diperiksa lagi di server
        $kamarDb = Room::with('roomType')->whereIn('id', array_map('intval', $this->kamar))->get()->keyBy('id');
        $orang = collect($this->kamar)->filter(fn ($id) => $kamarDb->has((int) $id))
            ->mapWithKeys(fn ($id) => [(int) $id => $this->tamu((int) $id)])
            ->filter(fn ($t) => $t[0] !== null)
            ->map(fn ($t) => ['dewasa' => $t[0], 'anak' => $t[1]])->all();
        // Pesanan untuk tanggal lain: uang muka (atau lunas) dicatat di transaksi yang sama; gagal = reservasi tidak tersimpan
        $diMuka = $this->checkInSekarang() ? null : [
            'lunas' => $this->bayarDiMuka === 'lunas',
            'metode' => $this->metode,
            'isian' => fn (float $wajib, Reservation $r) => $this->periksaIsianBayar($wajib,
                ($this->bayarDiMuka === 'lunas' ? 'Biaya kamar ' : 'Uang muka ').$r->reservation_code, PembayaranService::METODE),
        ];
        try {
            $r = $layanan->buatLangsung($tamu, CarbonImmutable::parse($this->masuk), CarbonImmutable::parse($this->keluar), array_map('intval', $this->kamar), $fo,
                trim($this->permintaan) ?: null, $tambahan, $orang, $diMuka);
        } catch (ValidationException $e) {
            if ($diMuka !== null && array_intersect(array_keys($e->errors()), ['metode', 'jumlah', 'diterima', 'bankPengirim', 'namaPengirim', 'referensi', 'mesinEdc', 'digitKartu', 'approval'])) {
                throw ValidationException::withMessages($e->errors() + ['bayar' => 'Pembayaran belum tercatat, jadi reservasi belum disimpan. '.collect($e->errors())->flatten()->first()]);
            }
            throw $e;
        } catch (Throwable $e) {
            if ($diMuka === null) {
                throw $e;
            }
            Log::warning('Uang muka reservasi langsung gagal dicatat', ['pesan' => $e->getMessage()]);
            throw ValidationException::withMessages(['bayar' => 'Pembayaran belum tercatat, jadi reservasi belum disimpan. Coba lagi.']);
        }

        if ($diMuka !== null) {
            $r = $r->fresh('stayInvoice');
            $dibayar = (float) $r->stayInvoice?->paid_amount;
            $sisa = max(0.0, (float) $r->stayInvoice?->total_amount - $dibayar);
            // WA ke tamu sekali (penanda yang sama dengan uang muka online): kode, tanggal, uang muka, sisa, dan tautan QR
            NotifikasiReservasi::setelahUangMuka($r->id);
            session()->flash('status', "Reservasi {$r->reservation_code} dibuat. ".($sisa > 0
                ? 'Uang muka '.FolioService::rp($dibayar).' diterima; sisa '.FolioService::rp($sisa).' dibayar saat check-in.'
                : 'Pembayaran '.FolioService::rp($dibayar).' diterima; biaya kamar sudah lunas.'));

            // Detail reservasi: rincian pembayaran dan tombol Nota PDF sebagai bukti pembayaran
            return ['kode' => $r->reservation_code, 'url' => route('staf.reservasi.detail', ['kode' => $r->reservation_code])];
        }

        $pesan = "Reservasi {$r->reservation_code} dibuat.";
        $keCheckIn = false;
        if ($this->langsungCheckIn && $this->masuk <= today()->toDateString()) {
            // QRIS meja: halaman Check-in reservasi ini dengan panel QRIS terbuka; check-in setelah pembayaran terkonfirmasi
            if ($this->metode === 'qris_meja') {
                session()->flash('status', "Reservasi {$r->reservation_code} dibuat. Minta tamu memindai QRIS biaya kamar, lalu check-in.");

                return ['kode' => $r->reservation_code, 'url' => route('staf.check-in', ['proses' => $r->reservation_code, 'bayar' => 'qris'])];
            }
            // Simpan, catat pelunasan biaya kamar, lalu check-in. Pembayaran gagal: reservasi tetap tersimpan, belum check-in.
            try {
                $this->catatBayarWalkIn($r->fresh());
                try {
                    $layanan->checkIn($r->fresh(), [], $this->ktpDitahan, $this->namaKtp ?: $this->nama, $fo);
                } catch (ValidationException $e) {
                    $pesan .= ' Biaya kamar sudah dibayar, tetapi check-in belum bisa: '.collect($e->errors())->flatten()->first();
                    $keCheckIn = true;
                }
            } catch (ValidationException $e) {
                $pesan .= ' Pembayaran belum tercatat: '.collect($e->errors())->flatten()->first().' Tamu belum check-in; lunasi biaya kamar di halaman Check-in.';
                $keCheckIn = true;
            }
        }
        if ($r->fresh()->status === 'checked_in') {
            // Tautan layanan tamu (reservasi, Resto, Laundry); gagal kirim tidak membatalkan check-in
            try {
                app(NotifikasiReservasi::class)->selamatDatang($r->fresh());
            } catch (Throwable $e) {
                Log::warning('Pesan selamat datang gagal dikirim', ['reservasi' => $r->reservation_code, 'pesan' => $e->getMessage()]);
            }
            session()->flash('status', "Reservasi {$r->reservation_code} dibuat dan tamu sudah check-in.");

            // Panel sukses Check-in: tautan layanan tamu, kirim ke WhatsApp tamu, salin tautan
            return ['kode' => $r->reservation_code, 'url' => route('staf.check-in', ['sukses' => $r->reservation_code])];
        }
        // Belum check-in: tautan halaman reservasi dan Pesan makanan ke WhatsApp tamu
        try {
            app(NotifikasiReservasi::class)->reservasiLangsung($r->fresh());
        } catch (Throwable $e) {
            Log::warning('Tautan reservasi langsung gagal dikirim', ['reservasi' => $r->reservation_code, 'pesan' => $e->getMessage()]);
        }
        session()->flash('status', $pesan);
        if ($keCheckIn) {
            // Pembayaran atau check-in tertunda: langsung ke halaman Check-in reservasi ini untuk melanjutkan
            return ['kode' => $r->reservation_code, 'url' => route('staf.check-in', ['proses' => $r->reservation_code])];
        }

        return ['kode' => $r->reservation_code, 'url' => route('staf.reservasi', ['cari' => $r->reservation_code, 'status' => ''])];
    }

    /** Yang dibayar di kasir untuk pesanan tanggal lain: uang muka (ReservasiService::uangMuka) atau seluruh biaya kamar bila lunas. */
    private function wajibDiMuka(float $total): float
    {
        return $this->bayarDiMuka === 'lunas' ? round($total) : min(round($total), app(ReservasiService::class)->uangMuka($total));
    }

    /** Perkiraan biaya kamar (kamar × malam + tambahan) untuk memeriksa isian pembayaran sebelum reservasi disimpan. */
    private function perkiraanTotal(): float
    {
        $tgl = $this->tanggal();
        if (! $tgl) {
            return 0.0;
        }
        $malam = (int) $tgl[0]->diffInDays($tgl[1]);
        $tambahan = app(TambahanKamar::class);

        return (float) Room::with('roomType')->whereIn('id', array_map('intval', $this->kamar))->get()
            ->sum(fn ($k) => (float) $k->roomType->base_price * $malam
                + $tambahan->biaya($tambahan->rapikan($this->tambahan[$k->id] ?? [], $k->roomType, $k->bed_type, ...$this->tamu($k->id)), $malam));
    }

    public function render(KetersediaanKamar $ketersediaan): View
    {
        $tgl = $this->tanggal();
        $palingAwal = ReservasiService::masukPalingAwalLangsung();
        $tipe = RoomType::orderBy('base_price')->get()->keyBy('id');
        $bebas = $tgl ? $this->kamarIzin($tgl[0], $tgl[1]) : collect();
        $sisa = $tgl ? $ketersediaan->sisa($tgl[0], $tgl[1]) : [];
        // Check-in sekarang: "n tersedia" hanya menghitung kamar Siap
        if ($this->checkInSekarang()) {
            $sisa = collect($sisa)->map(fn ($n, $id) => min($n, $bebas->where('room_type_id', $id)->count()))->all();
        }
        $malam = $tgl ? (int) $tgl[0]->diffInDays($tgl[1]) : 0;
        $dipilih = $bebas->whereIn('id', array_map('intval', $this->kamar));
        $lama = $this->pelangganLama ? Customer::find($this->pelangganLama) : null;
        $profil = $lama ? app(ProfilPelanggan::class)->untuk($lama) : null;
        $tambahan = app(TambahanKamar::class);
        $pilihan = $dipilih->mapWithKeys(fn ($k) => [$k->id => $tambahan->rapikan($this->tambahan[$k->id] ?? [], $tipe[$k->room_type_id], $k->bed_type, ...$this->tamu($k->id))]);
        $rincianTambahan = $pilihan->map(fn ($p) => $tambahan->rincian($p, $malam));
        $total = $dipilih->sum(fn ($k) => (float) $tipe[$k->room_type_id]->base_price * $malam) + $rincianTambahan->flatten(1)->sum('subtotal');
        // Peringatan bila dewasa/anak yang diisi FO melebihi kapasitas kasur kamar itu (extra bed yang dipilih ikut dihitung)
        $peringatanKapasitas = $dipilih->mapWithKeys(function ($k) use ($tipe, $pilihan, $tambahan) {
            $t = $tipe[$k->room_type_id];
            $dewasa = max(0, (int) ($this->tamuKamar[$k->id]['dewasa'] ?? 0));
            $anak = max(0, (int) ($this->tamuKamar[$k->id]['anak'] ?? 0));
            if ($dewasa + $anak === 0 || $t->muatKasur($k->bed_type, $dewasa, $anak, $pilihan[$k->id]['extra'])) {
                return [$k->id => null];
            }
            // Tiap extra bed menambah 1 slot dewasa dan 1 total; tanpa dewasa tidak bisa ditutup extra bed
            $perlu = $t->extraPerlu($k->bed_type, $dewasa, $anak);

            return [$k->id => 'Melebihi kapasitas kamar ini. Maks. '.$t->teksKapasitas($k->bed_type).'. '
                .($perlu !== null && $perlu <= $tambahan->extraTersedia() ? "Tambahkan {$perlu} extra bed atau pilih kamar lain." : 'Pilih kamar lain.')];
        });

        return view('livewire.staf.reservasi.reservasi-langsung', [
            // Kepala ringkasan: "8–9 Nov 2026", "30 Okt – 2 Nov 2026", atau "31 Des 2026 – 2 Jan 2027"
            'rentang' => $tgl ? match (true) {
                $tgl[0]->isSameMonth($tgl[1]) => $tgl[0]->format('j').'–'.$tgl[1]->translatedFormat('j M Y'),
                $tgl[0]->isSameYear($tgl[1]) => $tgl[0]->translatedFormat('j M').' – '.$tgl[1]->translatedFormat('j M Y'),
                default => $tgl[0]->translatedFormat('j M Y').' – '.$tgl[1]->translatedFormat('j M Y'),
            } : null,
            // Alasan tombol simpan nonaktif yang diketahui server; nama dan nomor HP diperiksa di peramban saat diketik
            'alasanServer' => match (true) {
                $tgl === null => 'Pilih tanggal check-in dan check-out yang benar',
                $dipilih->isEmpty() => 'Pilih minimal satu kamar',
                ! $this->checkInSekarang() && ! array_key_exists($this->metode, PembayaranService::METODE) => 'Pilih metode pembayaran',
                default => '',
            },
            'tipe' => $tipe,
            // Saringan jenis kasur; kamar yang sudah dipilih tetap tampil
            'perTipe' => $bebas->filter(fn ($k) => $this->saringKasur === '' || $k->bed_type === $this->saringKasur || in_array((string) $k->id, $this->kamar, true))->groupBy('room_type_id'),
            'jenisKasur' => collect(array_keys(Room::BED_TYPES))->filter(fn ($b) => $bebas->contains('bed_type', $b))->values(),
            'sisa' => $sisa,
            'malam' => $malam,
            'dipilih' => $dipilih,
            // Urutan kamar sesuai urutan dipilih: panel tambahan per tipe dan ringkasan
            'dipilihUrut' => collect($this->kamar)->map(fn ($id) => $dipilih->firstWhere('id', (int) $id))->filter()->values(),
            // Panel tambahan per kamar (aturan TambahanKamar): batas extra bed per kamar (0 bila layanannya tidak ditawarkan),
            // batas sarapan tambahan tiap kamar, dan subtotal kamar termasuk tambahan × malam
            'maksExtra' => $tambahan->extraTersedia(),
            'maksSarapan' => $dipilih->mapWithKeys(fn ($k) => [$k->id => TambahanKamar::maksSarapan($tipe[$k->room_type_id], $k->bed_type, ...[...$this->tamu($k->id), $pilihan[$k->id]['extra']])]),
            // Rincian sarapan per kamar untuk keterangan di bawah stepper (kurang berapa / sudah termasuk semua)
            'sarapanKamar' => $dipilih->mapWithKeys(fn ($k) => [$k->id => TambahanKamar::hitungSarapan($tipe[$k->room_type_id], $k->bed_type, ...[...$this->tamu($k->id), $pilihan[$k->id]['extra']])]),
            'sarapanDipotong' => $this->sarapanDipotong,
            'subtotalKamar' => $dipilih->mapWithKeys(fn ($k) => [$k->id => (float) $tipe[$k->room_type_id]->base_price * $malam + collect($rincianTambahan[$k->id] ?? [])->sum('subtotal')]),
            'total' => $total,
            'layananTambahan' => $tambahan->layanan(),
            'pilihan' => $pilihan,
            'tamuPerKamar' => $dipilih->mapWithKeys(fn ($k) => [$k->id => $this->tamu($k->id)]),
            'rincianTambahan' => $rincianTambahan,
            'peringatanKapasitas' => $peringatanKapasitas,
            // Hari ini, atau kemarin bagi walk-in dini hari: bisa langsung check-in
            'hariIni' => $tgl !== null && $this->masuk <= today()->toDateString(),
            'metodeWalkIn' => self::metodeWalkIn(),
            // Walk-in dini hari: tanggal masuk boleh kemarin (keterangan di bawah isian tanggal)
            'masukKemarin' => $palingAwal->lt(today()),
            'masukPalingAwal' => $palingAwal->toDateString(),
            'keluarPalingAwal' => $palingAwal->addDay()->toDateString(),
            'jamEarly' => ReservasiService::jamEarlyCheckIn(),
            'tanggalValid' => $tgl !== null,
            'tanpaKamar' => $tgl !== null && $bebas->isEmpty(),
            'checkInSekarang' => $this->checkInSekarang(),
            // Pesanan untuk tanggal lain: uang muka di kasir (persen dari pengaturan), sisa dibayar saat check-in
            'persenDp' => ReservasiService::persenUangMuka(),
            'uangMuka' => min(round($total), app(ReservasiService::class)->uangMuka($total)),
            'wajibDiMuka' => $this->wajibDiMuka($total),
            'metodeDiMuka' => PembayaranService::METODE,
            'jamTidakDatang' => DetailMenginap::jamKeluar(),
            'pelanggan' => $lama,
            'profil' => $profil,
            // Diusulkan saja (tidak dicentang otomatis), dan hanya bila bebas pada tanggal yang diisi
        ])->layout('components.layouts.staf', ['title' => 'Reservasi Langsung']);
    }
}
