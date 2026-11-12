<?php

namespace App\Livewire\Staf\Reservasi;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Rules\EmailWajar;
use App\Rules\NomorHp;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Pelanggan\ProfilPelanggan;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
use App\Support\NamaInstansi;
use App\Support\Pelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Pengajuan reservasi instansi. Front Office dan Manager melihat; hanya Manager yang menyetujui
 * (menetapkan instansi, kamar, harga atau potongan, dan skema penagihan) atau menolak dengan alasan.
 * Instansi: pakai yang terdaftar (pencarian dan saran dari NamaInstansi) atau buat baru; tanpa pilihan bawaan bila
 * pengajuan belum tertaut. Narahubung pemohon tidak dipindah dari instansi lain dan tidak dijadikan utama tanpa diminta.
 */
class PengajuanInstansi extends Component
{
    use DengarDenyut;

    /** Label chip pilihan cepat alasan penolakan; isi yang dimasukkan ke isian ada di TEMPLAT_ALASAN dengan urutan yang sama. */
    public const ALASAN_CEPAT = ['Kamar penuh pada tanggal tersebut', 'Jumlah kamar tidak mencukupi', 'Data pengajuan belum lengkap', 'Tanggal tidak dapat dilayani'];

    /**
     * Teks alasan yang diisikan chip ({tanggal} dan {jumlah} dari pengajuan). Dikirim apa adanya di bagian *ALASAN* pesan
     * penolakan, sesudah pembuka "Mohon maaf, …", jadi tidak diawali permintaan maaf lagi.
     */
    public const TEMPLAT_ALASAN = [
        'Seluruh kamar kami sudah terisi pada {tanggal}, sehingga belum dapat kami sediakan untuk rombongan Bapak/Ibu. Bila jadwal dapat disesuaikan, kami dengan senang hati membantu mencarikan tanggal lain.',
        'Kamar yang tersedia pada {tanggal} belum mencukupi untuk {jumlah} kamar yang diajukan. Bapak/Ibu dapat mengajukan kembali dengan jumlah kamar lebih sedikit atau tanggal lain, dan kami siap membantu.',
        'Data pengajuan yang kami terima belum lengkap sehingga belum dapat kami proses. Mohon Bapak/Ibu mengajukan kembali dengan data lengkap, atau hubungi resepsionis kami agar dapat kami bantu.',
        'Pada {tanggal} kami belum dapat menerima pemesanan karena ada kegiatan atau perawatan fasilitas yang sudah terjadwal. Bila berkenan, Bapak/Ibu dapat mengajukan tanggal lain dan kami siap membantu.',
    ];

    /** Alasan disimpan di reservation_logs.note (varchar 255), jadi batasnya mengikuti kolom itu. */
    public const ALASAN_MIN = 10;

    public const ALASAN_MAKS = 255;

    private const PENANDA_ALASAN = "\u{E000}";

    /** menunggu | diputuskan */
    #[Url(except: 'menunggu')]
    public string $tab = 'menunggu';

    #[Locked]
    public ?int $selectedId = null;

    /** setuju | tolak */
    public string $mode = '';

    /** id instansi, atau 'baru' */
    public string $instansi = '';

    /** '' | terdaftar | baru */
    public string $pilihan = '';

    public string $cariInstansi = '';

    public string $namaBaru = '';

    /** Data instansi baru (institutions.address / phone / email); email kantor kosong = tagihan ke narahubung utama */
    public string $alamatBaru = '';

    public string $teleponBaru = '';

    public string $emailBaru = '';

    /** Pemohon tercatat sebagai narahubung instansi lain: biarkan | pindah */
    public string $pindahNarahubung = 'biarkan';

    /** Jadikan pemohon narahubung utama (tujuan tagihan) instansi terpilih */
    public bool $jadikanUtama = false;

    public string $skema = 'due_after_checkout';

    public string $tanggalTagih = '';

    public string $jatuhTempo = '14';

    public string $skemaLayanan = 'satu_nota';

    /** @var list<string> id kamar terpilih */
    public array $kamar = [];

    /** Saring cepat daftar kamar menurut jenis kasur ('' = semua) */
    public string $saringKasur = '';

    /**
     * id kamar => ['harga' => harga dasar tipe (tidak bisa diubah), 'jenis' => ''|percent|amount|free, 'nilai' => '',
     * 'sendiri' => potongan diubah sendiri, tidak ikut potongan bersama]. Nominal (amount) diisi per kamar per malam.
     */
    public array $harga = [];

    /** Potongan untuk semua kamar: ['jenis' => ''|percent|amount|free, 'nilai' => ''] */
    public array $potonganBersama = ['jenis' => '', 'nilai' => ''];

    /** Potongan bersama sudah diterapkan: kamar yang dipilih sesudahnya dan kamar yang tidak diatur sendiri ikut memakainya */
    public bool $bersamaAktif = false;

    /** Baris kamar yang pengatur potongannya sedang terbuka */
    public string $bukaPotongan = '';

    public string $catatan = '';

    public string $alasan = '';

    /** Extra bed dan Sarapan tambahan per kamar terpilih: id kamar => ['extra' => n, 'sarapan' => n] (aturan TambahanKamar). */
    public array $tambahan = [];

    /*
     * Reservasi instansi langsung (mode 'langsung', hanya Manager): rombongan datang tanpa pengajuan. Data kedatangan dan
     * penanggung jawab diisi di sini; instansi, narahubung, kamar, potongan, dan skema memakai isian Setujui yang sama.
     */
    public string $masukLangsung = '';

    public string $keluarLangsung = '';

    public string $jumlahKamarLangsung = '1';

    public string $kegiatanLangsung = '';

    public string $catatanLangsung = '';

    public string $namaPj = '';

    public string $hpPj = '';

    public string $emailPj = '';

    public function mount(): void
    {
        Gate::authorize('view-reservations');
        $this->bukaDariTautan((string) request()->query('buka', ''));
        // ?langsung=1 membuka formulir Reservasi instansi langsung; selain Manager ditolak (403)
        if (request()->boolean('langsung')) {
            $this->bukaLangsung();
        }
    }

    /** Tombol "Reservasi instansi langsung": formulir kosong dengan tanggal masuk paling awal walk-in. */
    public function bukaLangsung(): void
    {
        Gate::authorize('approve-reservations');
        $this->resetValidation();
        $this->reset('instansi', 'pilihan', 'cariInstansi', 'namaBaru', 'alamatBaru', 'teleponBaru', 'emailBaru', 'pindahNarahubung', 'jadikanUtama', 'kamar', 'saringKasur', 'harga', 'potonganBersama', 'bersamaAktif', 'bukaPotongan', 'catatan', 'alasan', 'tanggalTagih', 'jatuhTempo',
            'jumlahKamarLangsung', 'kegiatanLangsung', 'catatanLangsung', 'namaPj', 'hpPj', 'emailPj', 'skema', 'skemaLayanan', 'tambahan');
        $this->selectedId = null;
        $this->mode = 'langsung';
        $masuk = ReservasiService::masukPalingAwalLangsung();
        $this->masukLangsung = $masuk->toDateString();
        $this->keluarLangsung = $masuk->addDay()->toDateString();
        $this->aturNarahubung();
    }

    /** Tanggal kedatangan langsung yang sah (aturan walk-in, maksimal malam instansi), atau null. */
    private function tanggalLangsung(): ?array
    {
        try {
            $m = CarbonImmutable::createFromFormat('!Y-m-d', $this->masukLangsung);
            $k = CarbonImmutable::createFromFormat('!Y-m-d', $this->keluarLangsung);
        } catch (Throwable) {
            return null;
        }

        return $m && $k && $k->gt($m) && ! $m->lt(ReservasiService::masukPalingAwalLangsung()) && $m->diffInDays($k) <= ReservasiService::MAKS_MALAM_INSTANSI ? [$m, $k] : null;
    }

    /** Penanggung jawab berubah: usulan narahubung utama dihitung ulang. */
    public function updated(string $nama): void
    {
        if (in_array($nama, ['namaPj', 'hpPj'], true)) {
            $this->aturNarahubung();
        }
    }

    /**
     * ?buka=RSV-0277 (tautan di WhatsApp/email Manager) langsung membuka tinjauan pengajuan itu, hanya untuk yang boleh
     * menyetujui. Pengajuan yang sudah diputuskan ditampilkan di tab Diputuskan; kode tidak dikenal diabaikan.
     */
    private function bukaDariTautan(string $kode): void
    {
        if ($kode === '' || Gate::denies('approve-reservations')) {
            return;
        }
        $r = Reservation::where('reservation_code', $kode)->whereHas('request')->first(['id', 'status']);
        if (! $r) {
            return;
        }
        if ($r->status === 'waiting_approval') {
            $this->open($r->id, 'setuju');
        } else {
            $this->tab = 'diputuskan';
        }
    }

    public function open(int $id, string $mode): void
    {
        Gate::authorize('approve-reservations');
        $r = Reservation::with('customer')->where('status', 'waiting_approval')->findOrFail($id);
        $this->resetValidation();
        $this->reset('instansi', 'pilihan', 'cariInstansi', 'namaBaru', 'alamatBaru', 'teleponBaru', 'emailBaru', 'pindahNarahubung', 'jadikanUtama', 'kamar', 'saringKasur', 'harga', 'potonganBersama', 'bersamaAktif', 'bukaPotongan', 'catatan', 'alasan', 'tanggalTagih', 'jatuhTempo', 'tambahan');
        $this->selectedId = $r->id;
        $this->mode = $mode === 'tolak' ? 'tolak' : 'setuju';
        // Hanya instansi yang tertaut ke pengajuan ini yang terpilih; instansi narahubung tidak dipakai sebagai bawaan
        $inst = $r->institution;
        $this->instansi = $inst ? (string) $inst->id : '';
        $this->pilihan = $inst ? 'terdaftar' : '';
        $this->skema = $inst?->default_billing_scheme ?? 'due_after_checkout';
        $this->isiTagihanInstansi($inst);
        $this->skemaLayanan = 'satu_nota';
        // Nama tulisan pemohon menjadi usulan nama bila Manager memilih "Buat instansi baru"
        $this->namaBaru = (string) self::namaTulis($r);
        $this->aturNarahubung();
    }

    /** Tanggal tagih dan jatuh tempo dari instansi terdaftar (billing_day / due_days); kosong bila instansi belum mengisinya. */
    private function isiTagihanInstansi(?Institution $inst): void
    {
        if ($inst) {
            $this->tanggalTagih = $inst->billing_day ? (string) $inst->billing_day : '';
            $this->jatuhTempo = $inst->due_days ? (string) $inst->due_days : '';
        }
    }

    /** Nama instansi yang ditulis pemohon di situs ("Instansi: …" di catatan), bila belum tertaut saat diajukan. */
    public static function namaTulis(Reservation $r): ?string
    {
        return $r->instansiTulis();
    }

    public function close(): void
    {
        $this->selectedId = null;
        $this->mode = '';
        $this->resetValidation();
    }

    public function updatedKamar(): void
    {
        // Harga kamar mengikuti harga dasar tipenya dan tidak diubah; kesepakatan dicatat sebagai potongan
        $harga = Room::with('roomType')->whereIn('id', array_map('intval', $this->kamar))->get()->keyBy('id');
        // Kamar yang baru dipilih memakai potongan bersama yang sedang aktif
        $bersama = $this->bersamaAktif ? $this->potonganBersama : ['jenis' => '', 'nilai' => ''];
        foreach ($this->kamar as $id) {
            $this->harga[$id] ??= ['harga' => (string) (int) $harga->get((int) $id)?->roomType->base_price, 'jenis' => $bersama['jenis'], 'nilai' => $bersama['nilai'], 'sendiri' => false];
        }
        $this->harga = array_intersect_key($this->harga, array_flip($this->kamar));
        $this->tambahan = array_intersect_key($this->tambahan, array_flip($this->kamar));
        if (! isset($this->harga[$this->bukaPotongan])) {
            $this->bukaPotongan = '';
        }
    }

    /** Stepper Extra bed / Sarapan tambahan satu kamar terpilih; jumlah dirapikan ke batas TambahanKamar (tanpa jumlah tamu). */
    public function aturTambahan(int $kamarId, string $jenis, int $jumlah, TambahanKamar $layanan): void
    {
        Gate::authorize('approve-reservations');
        $room = in_array((string) $kamarId, $this->kamar, true) ? Room::with('roomType')->find($kamarId) : null;
        if (! $room || ! in_array($jenis, ['extra', 'sarapan'], true)) {
            return;
        }
        $this->tambahan[$kamarId] = $layanan->rapikan([$jenis => $jumlah] + ($this->tambahan[$kamarId] ?? []), $room->roomType, $room->bed_type,
            ...TambahanKamar::tamuPenuh($room->roomType, $room->bed_type));
        $this->resetValidation('tambahan');
    }

    /** Tombol × di panel tambahan: lepas kamar dari pilihan beserta potongan dan tambahannya. */
    public function lepasKamar(int $id): void
    {
        $this->kamar = array_values(array_diff($this->kamar, [(string) $id]));
        $this->updatedKamar();
    }

    /** Ganti jenis potongan satu kamar; nilai lama dikosongkan agar persen tidak terbaca sebagai rupiah. Kamar ini lalu diatur sendiri. */
    public function jenisPotongan(string $id, string $jenis): void
    {
        Gate::authorize('approve-reservations');
        if (isset($this->harga[$id]) && in_array($jenis, ['', 'percent', 'amount', 'free'], true)) {
            $this->harga[$id]['jenis'] = $jenis;
            $this->harga[$id]['nilai'] = '';
            $this->harga[$id]['sendiri'] = true;
            $this->resetValidation("harga.{$id}.nilai");
        }
    }

    /** Besar potongan satu kamar diubah dari isiannya: kamar itu diatur sendiri. */
    public function updatedHarga(mixed $nilai, string $kunci): void
    {
        [$id, $kolom] = array_pad(explode('.', $kunci, 2), 2, null);
        if ($kolom === 'nilai' && isset($this->harga[$id])) {
            $this->harga[$id]['sendiri'] = true;
        }
    }

    /** Buka atau tutup pengatur potongan satu baris kamar. */
    public function ubahPotongan(string $id): void
    {
        $this->bukaPotongan = $this->bukaPotongan === $id || ! isset($this->harga[$id]) ? '' : $id;
    }

    /** Ganti jenis potongan bersama. Bila sudah diterapkan, kamar yang tidak diatur sendiri langsung ikut. */
    public function jenisBersama(string $jenis): void
    {
        Gate::authorize('approve-reservations');
        if (in_array($jenis, ['', 'percent', 'amount', 'free'], true)) {
            $this->potonganBersama = ['jenis' => $jenis, 'nilai' => ''];
            $this->resetValidation('potonganBersama.nilai');
            $this->sinkronBersama();
        }
    }

    public function updatedPotonganBersama(): void
    {
        $this->sinkronBersama();
    }

    /** Potongan bersama yang aktif mengikuti ke kamar yang tidak diatur sendiri; kamar yang diatur sendiri tidak ditimpa. */
    private function sinkronBersama(): void
    {
        if (! $this->bersamaAktif) {
            return;
        }
        foreach ($this->harga as $id => $h) {
            if (! ($h['sendiri'] ?? false)) {
                $this->harga[$id]['jenis'] = $this->potonganBersama['jenis'];
                $this->harga[$id]['nilai'] = $this->potonganBersama['nilai'];
            }
        }
    }

    /** "Terapkan ke semua kamar": semua kamar terpilih, termasuk yang diatur sendiri (dikonfirmasi di tampilan), memakai potongan bersama. */
    public function terapkanBersama(): void
    {
        Gate::authorize('approve-reservations');
        $jenis = $this->potonganBersama['jenis'] ?? '';
        $nilai = (float) ($this->potonganBersama['nilai'] ?? 0);
        $termurah = collect($this->harga)->min(fn ($h) => (float) $h['harga']);
        $pesan = match (true) {
            ! in_array($jenis, ['', 'percent', 'amount', 'free'], true) => 'Pilih jenis potongan.',
            in_array($jenis, ['percent', 'amount'], true) && $nilai <= 0 => 'Isi besar potongan, atau pilih Tanpa.',
            $jenis === 'percent' && $nilai > 100 => 'Potongan maksimal 100%.',
            $jenis === 'amount' && $termurah !== null && $nilai > $termurah => 'Potongan melebihi harga per malam kamar termurah ('.self::rupiah($termurah).').',
            default => null,
        };
        if ($pesan) {
            $this->addError('potonganBersama.nilai', $pesan);

            return;
        }
        $this->resetValidation('potonganBersama.nilai');
        foreach ($this->harga as $id => $h) {
            $this->harga[$id] = ['harga' => $h['harga'], 'jenis' => $jenis, 'nilai' => $this->potonganBersama['nilai'], 'sendiri' => false];
            $this->resetValidation("harga.{$id}.nilai");
        }
        $this->bersamaAktif = true;
        $this->dispatch('toast', teks: count($this->harga) > 0 ? 'Potongan diterapkan ke '.count($this->harga).' kamar.' : 'Potongan dipakai untuk kamar yang dipilih berikutnya.');
    }

    private static function rupiah(float $n): string
    {
        return 'Rp'.number_format($n, 0, ',', '.');
    }

    public function updatedInstansi(string $nilai): void
    {
        if ($nilai === 'baru') {
            $this->pilihan = 'baru';
        } elseif ($inst = Institution::find((int) $nilai)) {
            $this->pilihan = 'terdaftar';
            $this->skema = $inst->default_billing_scheme;
            $this->isiTagihanInstansi($inst);
        }
        $this->resetValidation(['instansi', 'namaBaru', 'alamatBaru', 'teleponBaru', 'emailBaru']);
        $this->aturNarahubung();
    }

    public function updatedPilihan(string $nilai): void
    {
        $this->instansi = match ($nilai) {
            'baru' => 'baru',
            'terdaftar' => ctype_digit($this->instansi) ? $this->instansi : '',
            default => '',
        };
        $this->resetValidation(['instansi', 'namaBaru', 'alamatBaru', 'teleponBaru', 'emailBaru']);
        $this->aturNarahubung();
    }

    public function updatedPindahNarahubung(): void
    {
        $this->resetValidation('pindahNarahubung');
        $this->aturNarahubung(false);
    }

    /** Pilih instansi terdaftar dari hasil pencarian atau saran. */
    public function pakaiInstansi(int $id): void
    {
        Gate::authorize('approve-reservations');
        $this->instansi = (string) Institution::findOrFail($id)->id;
        $this->cariInstansi = '';
        $this->updatedInstansi($this->instansi);
    }

    /** Ganti instansi terdaftar yang sudah dipilih (kembali ke pencarian). */
    public function gantiInstansi(): void
    {
        $this->instansi = '';
        $this->aturNarahubung();
    }

    /**
     * Pemohon pengajuan yang terbuka. Reservasi instansi langsung: pelanggan dengan nomor HP penanggung jawab, atau
     * pelanggan baru (belum disimpan) dari nama dan nomor yang diisi.
     */
    private function pemohon(): ?Customer
    {
        if ($this->mode === 'langsung') {
            $hp = Phone::normalizeInput($this->hpPj);
            $ada = Phone::isValidMobile($hp) ? Customer::with('institution')->where('phone', $hp)->first() : null;

            return $ada ?? (trim($this->namaPj) !== '' ? new Customer(['full_name' => PersonName::normalize($this->namaPj), 'phone' => $hp]) : null);
        }

        return $this->selectedId ? Reservation::find($this->selectedId)?->customer : null;
    }

    /**
     * Keadaan narahubung untuk instansi terpilih: instansi lain tempat pemohon tercatat, apakah pemohon akan menjadi
     * narahubung instansi terpilih, dan usulan centang narahubung utama.
     *
     * @return array{pemohon: ?Customer, lain: ?Institution, terkait: bool, utamaLain: bool, usulUtama: bool}
     */
    private function keadaanNarahubung(): array
    {
        $pic = $this->pemohon();
        $baru = $this->instansi === 'baru';
        $inst = ctype_digit($this->instansi) ? Institution::with('primaryContact')->find((int) $this->instansi) : null;
        $lain = $pic?->institution_id && ($baru || ($inst && $pic->institution_id !== $inst->id)) ? $pic->institution : null;
        $terkait = $pic && ($baru || $inst) && (! $lain || $this->pindahNarahubung === 'pindah');

        return [
            'pemohon' => $pic,
            'lain' => $lain,
            'terkait' => (bool) $terkait,
            // Satu orang hanya bisa menjadi narahubung utama satu instansi; yang utama di instansi lain diganti dulu
            'utamaLain' => (bool) ($lain && $lain->primary_contact_id === $pic->id),
            // Dicentang otomatis bila instansi belum punya narahubung utama atau narahubung utamanya nonaktif
            'usulUtama' => (bool) ($terkait && $inst && $inst->primary_contact_id !== $pic->id && (! $inst->primaryContact || ! $inst->primaryContact->is_active)),
        ];
    }

    private function aturNarahubung(bool $ulangPindah = true): void
    {
        if ($ulangPindah) {
            $this->pindahNarahubung = 'biarkan';
        }
        $this->jadikanUtama = $this->keadaanNarahubung()['usulUtama'];
    }

    public function setujui(ReservasiService $layanan, NotifikasiReservasi $notifikasi): void
    {
        Gate::authorize('approve-reservations');
        $r = Reservation::with('request', 'customer')->findOrFail($this->selectedId);
        if (! $siap = $this->periksaPersetujuan()) {
            return;
        }
        DB::transaction(fn () => $this->simpanPersetujuan($r, $layanan, $siap, $r->request->malam(), trim($this->catatan) ?: null));

        $notifikasi->keputusanInstansi($r->fresh(['rooms', 'customer']));
        $this->close();
        $this->dispatch('toast', teks: "Pengajuan {$r->reservation_code} disetujui.");
    }

    /**
     * Reservasi instansi langsung: pengajuan (ajukanInstansi, booking_channel walk_in, oleh Manager) lalu persetujuan
     * (simpanPersetujuan, aturan dan nota sama dengan Setujui) dalam satu transaksi; galat apa pun membatalkan semuanya.
     * Bukti pemesanan dikirim ke penanggung jawab seperti persetujuan biasa, lalu ke halaman Check-in reservasi ini.
     */
    public function simpanLangsung(ReservasiService $layanan, NotifikasiReservasi $notifikasi)
    {
        Gate::authorize('approve-reservations');
        abort_unless($this->mode === 'langsung', 404);
        $this->namaPj = PersonName::normalize($this->namaPj);
        $this->hpPj = Phone::normalizeInput($this->hpPj);
        $this->emailPj = Str::lower(trim($this->emailPj));
        $palingAwal = ReservasiService::masukPalingAwalLangsung();
        $this->validate([
            'masukLangsung' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$palingAwal->toDateString()],
            'keluarLangsung' => ['required', 'date_format:Y-m-d', 'after:masukLangsung', function ($atribut, $nilai, $gagal) {
                if ($this->tanggalLangsung()) {
                    return;
                }
                $m = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', $this->masukLangsung), null, false);
                $k = rescue(fn () => CarbonImmutable::createFromFormat('!Y-m-d', (string) $nilai), null, false);
                if ($m && $k && $m->diffInDays($k) > ReservasiService::MAKS_MALAM_INSTANSI) {
                    $gagal('Maksimal '.ReservasiService::MAKS_MALAM_INSTANSI.' malam per pemesanan.');
                }
            }],
            'jumlahKamarLangsung' => ['required', 'integer', 'min:1', 'max:100'],
            'kegiatanLangsung' => ['nullable', 'string', 'max:150'],
            'catatanLangsung' => ['nullable', 'string', 'max:500'],
            'namaPj' => ['required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'hpPj' => ['required', new NomorHp],
            'emailPj' => ['nullable', 'max:150', new EmailWajar],
        ], [
            'masukLangsung.required' => 'Isi tanggal check-in.',
            'masukLangsung.after_or_equal' => $palingAwal->lt(today()) ? 'Tanggal check-in paling cepat kemarin.' : 'Tanggal check-in tidak boleh sebelum hari ini.',
            'keluarLangsung.required' => 'Isi tanggal check-out.',
            'keluarLangsung.after' => 'Check-out harus setelah check-in.',
            'jumlahKamarLangsung.*' => 'Isi jumlah kamar (1–100).',
            'kegiatanLangsung.max' => 'Maksimal 150 karakter.',
            'catatanLangsung.max' => 'Maksimal 500 karakter.',
            'namaPj.required' => 'Isi nama penanggung jawab.',
            'namaPj.min' => 'Minimal 3 huruf.',
            'namaPj.regex' => PersonName::MESSAGE,
            'hpPj.required' => 'Isi nomor HP penanggung jawab.',
            'emailPj.max' => 'Maksimal 150 karakter.',
        ]);
        if (! $siap = $this->periksaPersetujuan()) {
            return null;
        }
        [$masuk, $keluar] = $this->tanggalLangsung();
        $oleh = Auth::user();

        $r = DB::transaction(function () use ($layanan, $siap, $masuk, $keluar, $oleh) {
            $pic = Pelanggan::dariIsian(['name' => $this->namaPj, 'phone' => $this->hpPj, 'email' => $this->emailPj ?: null], null, 'hpPj');
            $r = $layanan->ajukanInstansi($pic, null, $masuk, $keluar, (int) $this->jumlahKamarLangsung, trim($this->kegiatanLangsung) ?: null,
                trim($this->catatanLangsung) ?: null, $oleh, false, ReservasiService::masukPalingAwalLangsung(), 'walk_in');
            $catatan = 'Reservasi instansi langsung oleh '.$oleh->name.(trim($this->catatan) !== '' ? '. '.trim($this->catatan) : '');
            $this->simpanPersetujuan($r->load('request', 'customer'), $layanan, $siap, (int) $masuk->diffInDays($keluar), $catatan);

            return $r;
        });

        $notifikasi->keputusanInstansi($r->fresh(['rooms', 'customer']));
        session()->flash('status', "Reservasi instansi {$r->reservation_code} dibuat dan terkonfirmasi.");

        return $this->redirect(route('staf.check-in', ['kode' => $r->reservation_code]));
    }

    /**
     * Normalisasi dan validasi isian persetujuan (instansi, skema, kamar, potongan, narahubung), dipakai Setujui dan
     * Reservasi instansi langsung. Null bila ada galat (sudah dicatat di tas galat).
     *
     * @return array{baru: bool, dasar: Collection<int, float>, nh: array}|null
     */
    private function periksaPersetujuan(): ?array
    {
        $baru = $this->instansi === 'baru';
        $this->namaBaru = trim((string) preg_replace('/\s+/', ' ', $this->namaBaru));
        $this->alamatBaru = trim($this->alamatBaru);
        $this->teleponBaru = trim($this->teleponBaru);
        $this->emailBaru = Str::lower(trim($this->emailBaru));
        $this->tanggalTagih = trim($this->tanggalTagih);
        $this->jatuhTempo = trim($this->jatuhTempo);
        $this->validate([
            'instansi' => ['required', $baru ? 'string' : Rule::exists('institutions', 'id')],
            // Instansi baru yang normalisasinya sama dengan instansi terdaftar ditolak ("pt vale indonesia tbk." = "PT Vale Indonesia Tbk")
            'namaBaru' => [$baru ? 'required' : 'nullable', 'string', 'min:3', 'max:150', function ($atribut, $nilai, $gagal) use ($baru) {
                if ($baru && $ada = NamaInstansi::sama((string) $nilai)) {
                    $gagal("Sudah terdaftar sebagai {$ada->name}. Pilih dari daftar.");
                }
            }],
            'alamatBaru' => [$baru ? 'required' : 'nullable', 'string', 'max:500'],
            'teleponBaru' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'emailBaru' => ['nullable', 'max:150', new EmailWajar],
            'skema' => ['required', Rule::in(array_keys(Institution::SKEMA))],
            // Wajib menurut skema, untuk instansi baru maupun terdaftar; rentang sama dengan formulir Pelanggan › Instansi
            'tanggalTagih' => [Rule::requiredIf($this->skema === 'monthly_fixed_date'), 'nullable', 'integer', 'between:1,31'],
            'jatuhTempo' => [Rule::requiredIf($this->skema === 'due_after_checkout'), 'nullable', 'integer', 'between:1,365'],
            'skemaLayanan' => ['required', Rule::in(array_keys(Reservation::SKEMA_LAYANAN))],
            'kamar' => ['required', 'array', 'min:1'],
            'harga.*.jenis' => ['nullable', Rule::in(['', 'percent', 'amount', 'free'])],
            'harga.*.nilai' => ['nullable', 'numeric', 'min:0'],
            'catatan' => ['nullable', 'string', 'max:200'],
        ], [
            'instansi.required' => 'Pilih instansi terdaftar atau buat instansi baru.',
            'instansi.exists' => 'Pilih instansi terdaftar atau buat instansi baru.',
            'namaBaru.required' => 'Isi nama instansi baru.',
            'namaBaru.min' => 'Minimal 3 huruf.',
            'alamatBaru.required' => 'Isi alamat instansi.',
            'alamatBaru.max' => 'Maksimal 500 karakter.',
            'teleponBaru.regex' => 'Isi angka, misalnya 0474 321123.',
            'teleponBaru.max' => 'Maksimal 20 karakter.',
            'emailBaru.max' => 'Maksimal 150 karakter.',
            'tanggalTagih.required' => 'Isi tanggal tagih bulanan.',
            'tanggalTagih.*' => 'Tanggal tagih 1–31.',
            'jatuhTempo.required' => 'Isi jatuh tempo (hari).',
            'jatuhTempo.*' => 'Jatuh tempo 1–365 hari.',
            'kamar.required' => 'Pilih kamar untuk pengajuan ini.',
            'harga.*.nilai.*' => 'Potongan tidak valid.',
        ]);
        // Harga selalu diambil ulang dari harga dasar tipe kamar, bukan dari isian
        $dasar = Room::with('roomType')->whereIn('id', array_map('intval', $this->kamar))->get()->mapWithKeys(fn ($k) => [$k->id => (float) $k->roomType->base_price]);
        foreach ($this->harga as $id => $h) {
            $jenis = $h['jenis'] ?? '';
            $nilai = (float) ($h['nilai'] ?? 0);
            $pesan = match (true) {
                in_array($jenis, ['percent', 'amount'], true) && $nilai <= 0 => 'Isi besar potongan, atau pilih Tanpa.',
                $jenis === 'percent' && $nilai > 100 => 'Potongan maksimal 100%.',
                $jenis === 'amount' && $nilai > (float) ($dasar[(int) $id] ?? 0) => 'Potongan melebihi harga per malam.',
                default => null,
            };
            if ($pesan) {
                $this->addError("harga.{$id}.nilai", $pesan);

                return null;
            }
        }
        $nh = $this->keadaanNarahubung();
        if ($this->pindahNarahubung === 'pindah' && $nh['utamaLain']) {
            $this->addError('pindahNarahubung', "{$nh['pemohon']->full_name} narahubung utama {$nh['lain']->name}. Ganti narahubung utama instansi itu dulu di Pelanggan › Instansi.");

            return null;
        }

        return ['baru' => $baru, 'dasar' => $dasar, 'nh' => $nh];
    }

    /**
     * Isi persetujuan di dalam transaksi pemanggil: instansi (baru atau terdaftar), kamar dan potongan lewat
     * ReservasiService::setujui, lalu narahubung. Galat apa pun membatalkan seluruh transaksi.
     *
     * @param  array{baru: bool, dasar: Collection<int, float>, nh: array}  $siap
     */
    private function simpanPersetujuan(Reservation $r, ReservasiService $layanan, array $siap, int $malam, ?string $catatan): void
    {
        ['baru' => $baru, 'dasar' => $dasar, 'nh' => $nh] = $siap;
        $pic = $r->customer;
        $inst = $baru
            ? Institution::create([
                'name' => $this->namaBaru,
                'address' => $this->alamatBaru,
                'phone' => $this->teleponBaru ?: null,
                'email' => $this->emailBaru ?: null,
                // Instansi baru: pemohon menjadi narahubung utama, kecuali ia tetap tercatat di instansi lain
                'primary_contact_id' => $nh['terkait'] ? $r->customer_id : null,
                'default_billing_scheme' => $this->skema,
                'billing_day' => $this->skema === 'monthly_fixed_date' ? (int) $this->tanggalTagih : null,
                'due_days' => $this->skema === 'due_after_checkout' ? (int) $this->jatuhTempo : null,
            ])
            : Institution::findOrFail((int) $this->instansi);
        // Instansi terdaftar: nilai yang diubah Manager berlaku juga untuk tagihan instansi ini berikutnya
        if (! $baru) {
            $ubah = match ($this->skema) {
                'monthly_fixed_date' => ['billing_day' => (int) $this->tanggalTagih],
                'due_after_checkout' => ['due_days' => (int) $this->jatuhTempo],
                default => [],
            };
            $inst->fill($ubah);
            if ($inst->isDirty()) {
                $inst->save();
            }
        }

        $layanan->setujui($r, $inst, collect($this->kamar)->map(function ($id) use ($dasar, $malam) {
            $jenis = $this->harga[$id]['jenis'] ?? '';
            $potong = in_array($jenis, ['percent', 'amount'], true);
            $nilai = (float) ($this->harga[$id]['nilai'] ?? 0);

            // Kamar gratis dicatat dengan harga 0 pada baris itu. Nominal diisi per malam; reservation_rooms menyimpan
            // potongan nominal untuk seluruh malam (ReservationRoom::potongan), jadi dikalikan jumlah malam.
            return [
                'room_id' => (int) $id,
                'price' => $jenis === 'free' ? 0.0 : (float) ($dasar[(int) $id] ?? 0),
                'discount_type' => $potong ? $jenis : null,
                'discount_value' => $potong ? ($jenis === 'amount' ? $nilai * $malam : $nilai) : null,
            ];
        })->all(), $this->skema, $this->skemaLayanan, $catatan, Auth::user());

        // Extra bed dan Sarapan tambahan per kamar: diperiksa ulang lalu dicatat seperti pemesanan online (masuk nota kamar)
        $tambahan = app(TambahanKamar::class);
        foreach ($r->rooms()->with('room', 'roomType')->get() as $baris) {
            $pilih = $this->tambahan[(string) $baris->room_id] ?? $this->tambahan[$baris->room_id] ?? [];
            if ((int) ($pilih['extra'] ?? 0) + (int) ($pilih['sarapan'] ?? 0) === 0) {
                continue;
            }
            $tambahan->simpan($baris, $r, $tambahan->periksa($pilih, $baris->roomType, 'kamar '.$baris->room?->room_number, 'tambahan', $baris->room?->bed_type,
                ...TambahanKamar::tamuPenuh($baris->roomType, $baris->room?->bed_type)), Auth::user());
        }

        // Reservasi tetap atas nama pemohon. Narahubung instansi lain hanya dipindah bila Manager memilih "Pindahkan";
        // narahubung utama hanya diganti bila dicentang.
        if ($pic && $nh['terkait']) {
            $pic->refresh()->update(['institution_id' => $inst->id, 'is_active' => $pic->is_active || $this->jadikanUtama || $this->pindahNarahubung === 'pindah']);
            if (! $baru && $this->jadikanUtama && $inst->primary_contact_id !== $pic->id) {
                $inst->update(['primary_contact_id' => $pic->id]);
            }
        }
        if ($pic) {
            ProfilPelanggan::lupakan($pic->id, $inst->id);
        }
    }

    /** Chip alasan cepat: mengisi isian alasan (Manager masih bisa mengubahnya). */
    public function pakaiAlasan(int $i): void
    {
        $templat = $this->selectedId ? self::templatAlasan(Reservation::with('request')->findOrFail($this->selectedId)) : [];
        if (isset($templat[$i])) {
            $this->alasan = $templat[$i];
            $this->resetValidation('alasan');
        }
    }

    /**
     * TEMPLAT_ALASAN yang sudah diisi tanggal dan jumlah kamar pengajuan. Tanggal "20–23 Okt 2026", "29 Okt – 3 Nov 2026",
     * atau "29 Des 2026 – 27 Jan 2027"; bila hasilnya melebihi ALASAN_MAKS, tanggal ditulis angka ("29/12/26–27/1/27").
     *
     * @return list<string>
     */
    public static function templatAlasan(Reservation $r): array
    {
        $masuk = $r->request->check_in_date;
        $keluar = $r->request->check_out_date;
        $isi = fn (string $tanggal) => array_map(fn ($t) => strtr($t, ['{tanggal}' => $tanggal, '{jumlah}' => (string) (int) $r->request->room_count]), self::TEMPLAT_ALASAN);

        $hasil = $isi(self::tanggalSingkat($masuk, $keluar));
        if (max(array_map('mb_strlen', $hasil)) > self::ALASAN_MAKS) {
            $hasil = $isi($masuk->format('j/n/y').'–'.$keluar->format('j/n/y'));
        }

        return $hasil;
    }

    /** "20–23 Okt 2026", "29 Okt – 3 Nov 2026", atau "29 Des 2026 – 27 Jan 2027". */
    public static function tanggalSingkat(CarbonInterface $masuk, CarbonInterface $keluar): string
    {
        return match (true) {
            $masuk->isSameMonth($keluar) => $masuk->day.'–'.$keluar->translatedFormat('j M Y'),
            $masuk->isSameYear($keluar) => $masuk->translatedFormat('j M').' – '.$keluar->translatedFormat('j M Y'),
            default => $masuk->translatedFormat('j M Y').' – '.$keluar->translatedFormat('j M Y'),
        };
    }

    public function tolak(ReservasiService $layanan, NotifikasiReservasi $notifikasi): void
    {
        Gate::authorize('approve-reservations');
        $this->alasan = trim($this->alasan);
        $this->validate(['alasan' => ['required', 'string', 'min:'.self::ALASAN_MIN, 'max:'.self::ALASAN_MAKS]], [
            'alasan.required' => 'Isi alasan penolakan; alasan ini dikirim ke narahubung.',
            'alasan.min' => 'Alasan minimal '.self::ALASAN_MIN.' karakter.',
            'alasan.max' => 'Alasan maksimal '.self::ALASAN_MAKS.' karakter.',
        ]);
        $r = Reservation::findOrFail($this->selectedId);
        $layanan->tolak($r, $this->alasan, Auth::user());
        $notifikasi->keputusanInstansi($r->fresh(['customer']), $this->alasan);
        $this->close();
        $this->dispatch('toast', teks: "Pengajuan {$r->reservation_code} ditolak. Alasan sudah dikirim ke narahubung.");
    }

    protected function areaDenyut(): array
    {
        return ['pengajuan'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->selectedId !== null || $this->mode === 'langsung';
    }

    public function render(KetersediaanKamar $ketersediaan): View
    {
        $daftar = Reservation::query()
            ->with(['customer.institution', 'institution', 'request', 'rooms.room', 'logs'])
            ->whereHas('request')
            ->when($this->tab === 'menunggu', fn ($q) => $q->where('status', 'waiting_approval')->orderBy('id'),
                fn ($q) => $q->where('status', '!=', 'waiting_approval')->orderByDesc('id')->limit(50))
            ->get();

        $r = $this->selectedId ? Reservation::with('request', 'customer.institution', 'institution')->find($this->selectedId) : null;
        $langsung = $this->mode === 'langsung';
        // Panel Setujui dipakai juga oleh Reservasi instansi langsung (tanpa pengajuan; tanggal dari isian kedatangan)
        $setuju = ($r && $this->mode === 'setuju') || $langsung;
        $tglLangsung = $langsung ? $this->tanggalLangsung() : null;
        [$tglMasuk, $tglKeluar, $kecuali] = $langsung
            ? [$tglLangsung[0] ?? null, $tglLangsung[1] ?? null, null]
            : [$r?->request?->check_in_date, $r?->request?->check_out_date, $r?->id];
        // Pratinjau WhatsApp penolakan: teks yang sama dengan yang dikirim; alasan diganti penanda (diisi di peramban saat
        // diketik) dan tautan rincian bertoken tidak ditampilkan
        $pratinjauTolak = $r && $this->mode === 'tolak'
            ? explode(self::PENANDA_ALASAN, app(NotifikasiReservasi::class)->teksDitolak($r, self::PENANDA_ALASAN, '(tautan rincian pengajuan)'), 2)
            : null;
        $namaTulis = $r ? self::namaTulis($r) : null;
        // Saran hanya petunjuk untuk Manager (tidak dipilih otomatis), lengkap dengan riwayat menginap dan narahubung utamanya
        $saran = $setuju && $namaTulis ? NamaInstansi::saran($namaTulis)->load('primaryContact:id,full_name') : collect();
        $hasilCari = $setuju && $this->pilihan === 'terdaftar' && ! ctype_digit($this->instansi)
            ? NamaInstansi::cari($this->cariInstansi)->load('primaryContact:id,full_name') : collect();
        $menginap = Reservation::whereIn('institution_id', $saran->pluck('id')->merge($hasilCari->pluck('id'))->unique()->all())
            ->whereIn('status', ['checked_in', 'checked_out'])->selectRaw('institution_id, COUNT(*) AS n')->groupBy('institution_id')->pluck('n', 'institution_id');
        $kamarBebas = collect();
        $sisa = [];
        if ($setuju && $tglMasuk && $tglKeluar) {
            // Hanya kamar aktif yang bebas di rentang pengajuan (tanpa reservasi beririsan, bukan Perbaikan). Kamar yang sudah
            // dipilih tetap tampil walau sejak itu terpakai, ditandai, agar Manager bisa melepasnya; simpan akan menolaknya.
            $kamarBebas = $ketersediaan->kamarBebas($tglMasuk, $tglKeluar, null, $kecuali)->map(function ($k) {
                $k->terpakai = false;

                return $k;
            });
            $hilang = array_diff(array_map('intval', $this->kamar), $kamarBebas->pluck('id')->all());
            $kamarBebas = $kamarBebas->concat(Room::whereIn('id', $hilang)->get(['id', 'room_number', 'room_type_id', 'status', 'floor', 'bed_type'])
                ->map(fn ($k) => (object) ($k->only('id', 'room_number', 'room_type_id', 'floor', 'bed_type') + ['status' => $k->status->value, 'terpakai' => true])));
            $sisa = $ketersediaan->sisa($tglMasuk, $tglKeluar, null, $kecuali);
        }
        if ($langsung && ! $tglLangsung && $this->kamar) {
            // Tanggal kedatangan belum sah: kamar yang sudah dipilih tetap dikenali untuk rincian harga
            $kamarBebas = Room::whereIn('id', array_map('intval', $this->kamar))->get(['id', 'room_number', 'room_type_id', 'status', 'floor', 'bed_type'])
                ->map(fn ($k) => (object) ($k->only('id', 'room_number', 'room_type_id', 'floor', 'bed_type') + ['status' => $k->status->value, 'terpakai' => false]));
        }
        $urutKasur = array_flip(array_keys(Room::BED_TYPES));
        $kasurAda = $kamarBebas->pluck('bed_type')->unique()->sortBy(fn ($b) => $urutKasur[$b] ?? 99)->values();
        $kamarPerTipe = $kamarBebas->sortBy(fn ($k) => [$urutKasur[$k->bed_type] ?? 99, strlen($k->room_number), $k->room_number])->groupBy('room_type_id');
        $infoKamar = $kamarBebas->keyBy('id');
        $tipe = RoomType::orderBy('base_price')->get()->keyBy('id');
        $malam = $langsung ? ($tglLangsung ? (int) $tglLangsung[0]->diffInDays($tglLangsung[1]) : 0) : ($r ? $r->request->malam() : 0);
        // Rincian tiap kamar: harga normal untuk seluruh malam, potongan, dan biaya akhirnya. Harga dibaca ulang dari
        // harga dasar tipe, jadi isian harga yang diubah dari peramban tidak berpengaruh.
        $dasar = Room::with('roomType')->whereIn('id', array_map('intval', array_keys($this->harga)))->get()->mapWithKeys(fn ($k) => [$k->id => (float) $k->roomType->base_price]);
        foreach ($this->harga as $id => $h) {
            $this->harga[$id]['harga'] = (string) (int) ($dasar[(int) $id] ?? 0);
        }
        $hitung = collect($this->harga)->map(function ($h) use ($malam) {
            $kotor = (float) ($h['harga'] ?? 0) * $malam;
            $nilai = (float) ($h['nilai'] ?? 0);
            $potong = match ($h['jenis'] ?? '') {
                'percent' => round($kotor * min(100, $nilai) / 100),
                'amount' => min($kotor, $nilai * $malam), // nominal per kamar per malam
                'free' => $kotor,
                default => 0,
            };

            return ['kotor' => $kotor, 'potong' => $potong, 'bersih' => $kotor - $potong];
        });
        $total = $hitung->sum('bersih');
        $nSendiri = collect($this->harga)->filter(fn ($h) => $h['sendiri'] ?? false)->count();
        // Extra bed dan Sarapan tambahan per kamar terpilih (aturan TambahanKamar), dengan biayanya × malam
        $layananTambahan = app(TambahanKamar::class);
        $kamarTerpilih = collect($this->kamar)->map(fn ($id) => $infoKamar->get((int) $id))->filter()->values();
        $pilihanTambahan = $kamarTerpilih->mapWithKeys(fn ($k) => [$k->id => $layananTambahan->rapikan($this->tambahan[$k->id] ?? [], $tipe[$k->room_type_id], $k->bed_type, ...TambahanKamar::tamuPenuh($tipe[$k->room_type_id], $k->bed_type))]);
        $biayaTambahan = $pilihanTambahan->sum(fn ($p) => $layananTambahan->biaya($p, $malam));

        return view('livewire.staf.reservasi.pengajuan-instansi', [
            'daftar' => $daftar,
            'jumlahMenunggu' => Reservation::where('status', 'waiting_approval')->whereHas('request')->count(),
            'r' => $r,
            'pratinjauTolak' => $pratinjauTolak,
            'templatAlasan' => $pratinjauTolak ? self::templatAlasan($r) : [],
            'kamarPerTipe' => $kamarPerTipe,
            'kasurAda' => $kasurAda,
            'infoKamar' => $infoKamar,
            'nSendiri' => $nSendiri,
            'sisa' => $sisa,
            'tipe' => $tipe,
            'malam' => $malam,
            'total' => $total,
            'hitung' => $hitung,
            'namaTulis' => $namaTulis,
            'saran' => $saran,
            'hasilCari' => $hasilCari,
            'menginap' => $menginap,
            'instansiTerpilih' => $setuju && ctype_digit($this->instansi) ? Institution::with('primaryContact:id,full_name,is_active')->find((int) $this->instansi) : null,
            'narahubung' => $setuju ? $this->keadaanNarahubung() : null,
            'bolehPutuskan' => Gate::allows('approve-reservations'),
            'langsung' => $langsung,
            'layananTambahan' => $layananTambahan->layanan(),
            'kamarTerpilih' => $kamarTerpilih,
            'pilihanTambahan' => $pilihanTambahan,
            'maksExtra' => $layananTambahan->extraTersedia(),
            'maksSarapanTambahan' => $kamarTerpilih->mapWithKeys(fn ($k) => [$k->id => TambahanKamar::maksSarapan($tipe[$k->room_type_id], $k->bed_type, ...[...TambahanKamar::tamuPenuh($tipe[$k->room_type_id], $k->bed_type), $pilihanTambahan[$k->id]['extra']])]),
            'biayaTambahan' => $biayaTambahan,
            'tanggalLangsungSah' => $tglLangsung !== null,
            'rentangLangsung' => $tglLangsung ? self::tanggalSingkat($tglLangsung[0], $tglLangsung[1]) : null,
            'masukPalingAwal' => ReservasiService::masukPalingAwalLangsung()->toDateString(),
            'masukKemarin' => ReservasiService::masukPalingAwalLangsung()->lt(today()),
            'jamEarly' => ReservasiService::jamEarlyCheckIn(),
            // Pola rombongan instansi yang sudah pernah datang, untuk bahan keputusan Manager
            'pola' => $setuju && ctype_digit($this->instansi) && ($inst = Institution::find((int) $this->instansi))
                ? ['pola' => app(ProfilPelanggan::class)->untukInstansi($inst), 'nama' => $inst->name] : null,
        ])->layout('components.layouts.staf', ['title' => 'Pengajuan Instansi']);
    }
}
