<?php

namespace App\Livewire\Staf\Reservasi;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Livewire\Staf\Concerns\IsianBayar;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\Room;
use App\Models\RoomType;
use App\Rules\EmailWajar;
use App\Rules\NomorHp;
use App\Services\Kamar\SaranKamar;
use App\Services\Keuangan\PembayaranService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Pelanggan\ProfilPelanggan;
use App\Services\Pelanggan\VerifikasiInstansi;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
use App\Support\NamaInstansi;
use App\Support\Pelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use App\Support\SuratInstansi;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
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
use Livewire\WithFileUploads;
use Throwable;

/**
 * Pengajuan reservasi instansi. Front Office dan Manager melihat; hanya Manager yang menyetujui
 * (menetapkan instansi, kamar, harga atau potongan, dan skema penagihan) atau menolak dengan alasan.
 * Instansi: pakai yang terdaftar (pencarian dan saran dari NamaInstansi) atau buat baru; tanpa pilihan bawaan bila
 * pengajuan belum tertaut. Narahubung pemohon tidak dipindah dari instansi lain dan tidak dijadikan utama tanpa diminta.
 */
class PengajuanInstansi extends Component
{
    use DengarDenyut, IsianBayar, WithFileUploads;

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

    /** Cari kode, instansi (terdaftar atau tulisan pemohon), nama atau HP pemohon; berlaku di kedua tab */
    #[Url(except: '')]
    public string $cari = '';

    /** Saring status di tab Sudah terkonfirmasi (Reservation::STATUS selain waiting_approval) */
    #[Url(except: '')]
    public string $status = '';

    /** Rentang tanggal menginap (Y-m-d): pengajuan yang menginapnya bersinggungan dengan rentang ini */
    #[Url(except: '')]
    public string $dari = '';

    #[Url(except: '')]
    public string $sampai = '';

    public function resetSaringan(): void
    {
        $this->reset('cari', 'status', 'dari', 'sampai');
    }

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

    /** Bawaan bayar langsung (upfront): skema kredit hanya bila Institution::bolehKredit (terverifikasi dan surat). */
    public string $skema = 'upfront';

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

    /** id kamar => true bila sarapan tambahannya baru dipotong karena extra bed (catatan di baris kamar). */
    public array $sarapanDipotong = [];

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

    /* Reservasi instansi langsung: surat dilihat di tempat, verifikasi di tempat, dan foto surat (opsional) */
    public bool $suratDilihat = false;

    public bool $verifikasiDiTempat = false;

    public string $catatanDiTempat = '';

    public $suratLangsung = null;

    /** Reservasi instansi langsung: uang muka 'sekarang' (dicatat dengan isian bayar) atau 'nanti' (batas seperti online) */
    public string $uangMukaLangsung = 'sekarang';

    /* Verifikasi instansi dari kartu atau panel (Manager): id instansi yang sedang diverifikasi dan catatannya */
    #[Locked]
    public ?int $verifikasiId = null;

    public string $catatanVerifikasi = '';

    /** Verifikasi instansi dari sebuah pengajuan: PIC pengajuan itu ikut dikonfirmasi (bawaan tercentang). */
    #[Locked]
    public ?int $verifikasiReservasiId = null;

    public bool $ikutKonfirmasiPic = true;

    /* Konfirmasi PIC sebagai pegawai instansi (Manager): id reservasi yang PIC-nya dikonfirmasi, cara, dan keterangan */
    #[Locked]
    public ?int $konfirmasiPicId = null;

    public string $caraKonfirmasi = 'telepon';

    public string $catatanKonfirmasi = '';

    /** Reservasi instansi langsung: surat tugas dilihat langsung, PIC dikonfirmasi di tempat (catatan wajib). */
    public bool $picDiTempat = false;

    public string $catatanPicDiTempat = '';

    /*
     * Setujui pengajuan dengan "Buat instansi baru" (Manager, gate verify-institution): instansi baru sekaligus diverifikasi
     * dan PIC pemohon dikonfirmasi sebagai pegawainya, dalam transaksi persetujuan yang sama (simpanPersetujuan).
     */
    public bool $verifikasiBaru = false;

    public string $catatanVerifikasiBaru = '';

    public bool $konfirmasiPicBaru = false;

    public string $caraPicBaru = 'telepon';

    public string $catatanPicBaru = '';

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
            'jumlahKamarLangsung', 'kegiatanLangsung', 'catatanLangsung', 'namaPj', 'hpPj', 'emailPj', 'skema', 'skemaLayanan', 'tambahan',
            'suratDilihat', 'verifikasiDiTempat', 'catatanDiTempat', 'suratLangsung', 'uangMukaLangsung', 'picDiTempat', 'catatanPicDiTempat',
            'verifikasiBaru', 'catatanVerifikasiBaru', 'konfirmasiPicBaru', 'caraPicBaru', 'catatanPicBaru');
        $this->kosongkanIsianBayar();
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
        $r = Reservation::with('customer', 'request')->where('status', 'waiting_approval')->findOrFail($id);
        $this->resetValidation();
        $this->reset('instansi', 'pilihan', 'cariInstansi', 'namaBaru', 'alamatBaru', 'teleponBaru', 'emailBaru', 'pindahNarahubung', 'jadikanUtama', 'kamar', 'saringKasur', 'harga', 'potonganBersama', 'bersamaAktif', 'bukaPotongan', 'catatan', 'alasan', 'tanggalTagih', 'jatuhTempo', 'tambahan', 'sarapanDipotong',
            'verifikasiBaru', 'catatanVerifikasiBaru', 'konfirmasiPicBaru', 'caraPicBaru', 'catatanPicBaru');
        $this->selectedId = $r->id;
        $this->mode = $mode === 'tolak' ? 'tolak' : 'setuju';
        // Hanya instansi yang tertaut ke pengajuan ini yang terpilih; instansi narahubung tidak dipakai sebagai bawaan
        $inst = $r->institution;
        $this->instansi = $inst ? (string) $inst->id : '';
        $this->pilihan = $inst ? 'terdaftar' : '';
        // Kredit hanya bila instansi terverifikasi dan pengajuan melampirkan surat; selain itu bayar langsung (upfront)
        $this->skema = $inst && $inst->bolehKredit($r->request) ? $inst->default_billing_scheme : 'upfront';
        $this->isiTagihanInstansi($inst);
        $this->skemaLayanan = 'satu_nota';
        // Nama tulisan pemohon menjadi usulan nama bila Manager memilih "Buat instansi baru"
        $this->namaBaru = (string) self::namaTulis($r);
        // Data kantor yang diisi pemohon di /instansi menjadi isian awal instansi baru (tetap bisa diubah Manager)
        $this->alamatBaru = (string) $r->dataKantor('alamat');
        $this->teleponBaru = (string) $r->dataKantor('telepon');
        $this->emailBaru = (string) $r->dataKantor('email');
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
        $sebelum = (int) ($this->tambahan[$kamarId]['sarapan'] ?? 0);
        $this->tambahan[$kamarId] = $layanan->rapikan([$jenis => $jumlah] + ($this->tambahan[$kamarId] ?? []), $room->roomType, $room->bed_type,
            null, null);
        // Sama dengan Reservasi Langsung: sarapan yang dipotong karena extra bed diberi catatan di baris kamar itu
        $this->sarapanDipotong[$kamarId] = $jenis === 'extra' && $this->tambahan[$kamarId]['sarapan'] < $sebelum;
        $this->resetValidation('tambahan');
    }

    /** Data pemilih kamar instansi untuk rentang itu (SaranKamar::pemilihInstansi), per id tipe. */
    private function pemilih(CarbonInterface $masuk, CarbonInterface $keluar, ?int $kecuali): array
    {
        return app(SaranKamar::class)->pemilihInstansi($masuk, $keluar, $kecuali, array_map('intval', $this->kamar))['tipe'];
    }

    /** Rentang panel yang sedang terbuka: [masuk, keluar, id reservasi yang dikecualikan], atau null. */
    private function rentangPanel(): ?array
    {
        if ($this->mode === 'langsung') {
            $t = $this->tanggalLangsung();

            return $t ? [$t[0], $t[1], null] : null;
        }
        $r = $this->selectedId && $this->mode === 'setuju' ? Reservation::with('request')->find($this->selectedId) : null;

        return $r?->request ? [CarbonImmutable::parse($r->request->check_in_date), CarbonImmutable::parse($r->request->check_out_date), $r->id] : null;
    }

    /**
     * "Pilih otomatis" per tipe: kamar tipe itu diganti dengan N kamar teratas menurut saran menyambung. N = jumlah yang
     * sudah dipilih untuk tipe itu ditambah kekurangan dari jumlah yang diajukan/dibutuhkan, dibatasi sisa tipe.
     * Manager tetap bisa mengubahnya; validasi server tetap menentukan saat disimpan.
     */
    public function pilihOtomatis(int $tipe): void
    {
        Gate::authorize('approve-reservations');
        if (! $rentang = $this->rentangPanel()) {
            return;
        }
        $data = $this->pemilih(...$rentang)[$tipe] ?? null;
        if (! $data) {
            return;
        }
        $diminta = $this->mode === 'langsung' ? max(1, (int) $this->jumlahKamarLangsung)
            : (int) Reservation::with('request')->find($this->selectedId)?->request?->room_count;
        $kurang = max(0, $diminta - count($this->kamar));
        $n = min($data['sisa'], count($data['saran']), $data['dipilih'] + $kurang);
        if ($n === 0) {
            $this->dispatch('toast', teks: 'Tidak ada kamar tipe ini yang bisa dipilih.', galat: true);

            return;
        }
        $tipeIni = collect($data['kamar'])->pluck('id')->map(fn ($id) => (string) $id)->all();
        $lain = array_values(array_filter($this->kamar, fn ($id) => ! in_array((string) $id, $tipeIni, true)));
        $this->kamar = array_merge($lain, array_map('strval', array_slice($data['saran'], 0, $n)));
        $this->updatedKamar();
        $this->resetValidation('kamar');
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
            $this->skema = $this->bolehKreditPanel($inst) ? $inst->default_billing_scheme : 'upfront';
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

    /**
     * Skema kredit boleh dipilih di panel (Institution::bolehKredit): instansi terverifikasi (atau ditandai terverifikasi di
     * tempat pada reservasi langsung) dan surat (terlampir di pengajuan, diunggah, atau dilihat di tempat).
     */
    /** Lama menginap di panel: pengajuan, atau tanggal Reservasi instansi langsung; null bila tanggal belum lengkap. */
    private function malamPanel(): ?int
    {
        if ($this->mode === 'langsung') {
            $t = $this->tanggalLangsung();

            return $t ? (int) $t[0]->diffInDays($t[1]) : null;
        }
        $pengajuan = $this->selectedId ? Reservation::with('request')->find($this->selectedId)?->request : null;

        return $pengajuan ? $pengajuan->malam() : null;
    }

    /**
     * Pilihan skema di panel: kredit hanya bila boleh (bolehKreditPanel), lalu menurut lama menginap
     * (Institution::skemaUntukMalam). Skema terpilih yang tidak lagi boleh diganti bawaan instansi atau pilihan pertama.
     */
    private function pilihanSkema(bool $bolehKredit): array
    {
        $pilihan = $bolehKredit ? Institution::SKEMA : Arr::except(Institution::SKEMA, Institution::SKEMA_KREDIT);
        $malam = $this->malamPanel();
        if ($malam === null) {
            return $pilihan;
        }
        $pilihan = Arr::only($pilihan, Institution::skemaUntukMalam($malam));
        // Hanya skema yang tidak sesuai lama menginap yang diganti; kredit tanpa hak tetap ditolak saat disimpan (PESAN_KREDIT)
        if ($pilihan !== [] && Institution::pesanSkemaMalam($this->skema, $malam)) {
            $inst = ctype_digit($this->instansi) ? Institution::find((int) $this->instansi) : null;
            $this->skema = isset($pilihan[$inst?->default_billing_scheme]) ? $inst->default_billing_scheme : array_key_first($pilihan);
            $this->isiTagihanInstansi($inst);
        }

        return $pilihan;
    }

    private function bolehKreditPanel(?Institution $inst = null): bool
    {
        $inst ??= ctype_digit($this->instansi) ? Institution::find((int) $this->instansi) : null;
        if ($this->mode === 'langsung') {
            return $this->hakPenuhLangsung($inst) && ($this->suratDilihat || $this->suratLangsung !== null);
        }
        $pengajuan = $this->selectedId ? Reservation::with('request')->find($this->selectedId)?->request : null;
        // Instansi baru: dianggap terverifikasi dan PIC dikonfirmasi bila kedua kotak lengkap (Institution::bolehKredit), surat tetap syarat
        if ($this->instansi === 'baru') {
            return $this->hakPenuhBaru() && filled($pengajuan?->letter_path);
        }

        return (bool) $inst?->bolehKredit($pengajuan);
    }

    /** Kotak verifikasi instansi baru tampil: Setujui pengajuan (bukan langsung), "Buat instansi baru", Manager. */
    private function bolehVerifikasiBaru(): bool
    {
        return $this->mode === 'setuju' && $this->instansi === 'baru' && Gate::allows('verify-institution');
    }

    /** "Verifikasi instansi sekarang" dicentang, catatan cukup panjang, dan telepon kantor terisi. */
    private function verifikasiBaruLengkap(): bool
    {
        return $this->bolehVerifikasiBaru() && $this->verifikasiBaru
            && mb_strlen(trim($this->catatanVerifikasiBaru)) >= VerifikasiInstansi::MIN_CATATAN && trim($this->teleponBaru) !== '';
    }

    /** "Konfirmasi PIC" dicentang (hanya bersama verifikasi), cara sah (surat hanya bila terlampir), keterangan cukup panjang. */
    private function picBaruLengkap(): bool
    {
        return $this->verifikasiBaruLengkap() && $this->konfirmasiPicBaru
            && array_key_exists($this->caraPicBaru, $this->caraPicBaruSah())
            && mb_strlen(trim($this->catatanPicBaru)) >= VerifikasiInstansi::MIN_CATATAN;
    }

    /** Instansi baru akan menjadi hak penuh saat disetujui (seperti hakPenuhLangsung pada mode langsung). */
    private function hakPenuhBaru(): bool
    {
        return $this->verifikasiBaruLengkap() && $this->picBaruLengkap();
    }

    /** Cara konfirmasi PIC untuk instansi baru: tanpa 'ditempat'; "Surat tugas" hanya bila pengajuan melampirkan surat. */
    private function caraPicBaruSah(): array
    {
        $surat = $this->selectedId && filled(Reservation::with('request')->find($this->selectedId)?->request?->letter_path);

        return Arr::except(VerifikasiInstansi::CARA_KONFIRMASI, $surat ? ['ditempat'] : ['ditempat', 'surat']);
    }

    /** Konfirmasi PIC hanya bersama verifikasi instansi: centang verifikasi dilepas, konfirmasi ikut dilepas. */
    public function updatedVerifikasiBaru(bool $nilai): void
    {
        if (! $nilai) {
            $this->konfirmasiPicBaru = false;
            $this->resetValidation(['catatanVerifikasiBaru', 'catatanPicBaru', 'caraPicBaru', 'teleponBaru']);
        }
    }

    public function updatedKonfirmasiPicBaru(bool $nilai): void
    {
        if ($nilai && ! $this->verifikasiBaru) {
            $this->konfirmasiPicBaru = false;
        }
    }

    /**
     * Reservasi instansi langsung: hak penuh (Institution::hakPenuh) atau akan menjadi hak penuh saat disimpan, yaitu instansi
     * terverifikasi (atau "Tandai instansi terverifikasi") DAN PIC dikonfirmasi (atau "PIC dikonfirmasi di tempat").
     */
    private function hakPenuhLangsung(?Institution $inst): bool
    {
        $pic = $this->pemohon();
        $terverifikasi = ($inst?->terverifikasi() ?? false) || $this->verifikasiDiTempat;
        $picOk = ($inst && $pic?->picDikonfirmasiUntuk($inst)) || $this->picDiTempat;

        return $terverifikasi && $picOk;
    }

    /**
     * Tombol "Verifikasi instansi" (Manager) di kartu atau panel: buka isian catatan. $reservasi = pengajuan asal tombol;
     * PIC-nya ikut dikonfirmasi bila centang "Pastikan juga <nama PIC> pegawai instansi ini" (bawaan tercentang).
     */
    public function mulaiVerifikasi(int $id, ?int $reservasi = null): void
    {
        Gate::authorize('verify-institution');
        $this->verifikasiId = Institution::findOrFail($id)->id;
        $this->verifikasiReservasiId = $reservasi ? Reservation::whereKey($reservasi)->value('id') : null;
        $this->ikutKonfirmasiPic = true;
        $this->reset('catatanVerifikasi');
        $this->resetValidation('catatanVerifikasi');
    }

    public function batalVerifikasi(): void
    {
        $this->reset('verifikasiId', 'catatanVerifikasi', 'verifikasiReservasiId');
        $this->ikutKonfirmasiPic = true;
        $this->resetValidation('catatanVerifikasi');
    }

    public function simpanVerifikasi(VerifikasiInstansi $layanan): void
    {
        Gate::authorize('verify-institution');
        $pic = $this->verifikasiReservasiId && $this->ikutKonfirmasiPic ? Reservation::find($this->verifikasiReservasiId)?->customer : null;
        $inst = DB::transaction(function () use ($layanan, $pic) {
            $inst = $layanan->verifikasi(Institution::findOrFail((int) $this->verifikasiId), $this->catatanVerifikasi, Auth::user());
            // PIC pengajuan itu ikut dikonfirmasi dengan catatan yang sama (telepon ke kantor resmi)
            if ($pic && ! $pic->picDikonfirmasiUntuk($inst)) {
                $layanan->konfirmasiPic($pic, $inst, 'telepon', $this->catatanVerifikasi, Auth::user());
            }

            return $inst;
        });
        $this->batalVerifikasi();
        $this->dispatch('toast', teks: "{$inst->name} terverifikasi.".($pic ? " {$pic->full_name} dikonfirmasi sebagai pegawainya." : ''));
    }

    /** Tombol "Konfirmasi PIC" (Manager) untuk PIC pengajuan $reservasi: buka isian cara dan keterangan. */
    public function mulaiKonfirmasiPic(int $reservasi): void
    {
        Gate::authorize('verify-institution');
        $this->konfirmasiPicId = Reservation::whereNotNull('institution_id')->findOrFail($reservasi)->id;
        $this->caraKonfirmasi = 'telepon';
        $this->reset('catatanKonfirmasi');
        $this->resetValidation(['catatanKonfirmasi', 'caraKonfirmasi']);
    }

    public function batalKonfirmasiPic(): void
    {
        $this->reset('konfirmasiPicId', 'catatanKonfirmasi');
        $this->caraKonfirmasi = 'telepon';
        $this->resetValidation(['catatanKonfirmasi', 'caraKonfirmasi']);
    }

    public function simpanKonfirmasiPic(VerifikasiInstansi $layanan): void
    {
        Gate::authorize('verify-institution');
        $r = Reservation::with('customer', 'institution')->findOrFail((int) $this->konfirmasiPicId);
        $pic = $layanan->konfirmasiPic($r->customer, $r->institution, $this->caraKonfirmasi, $this->catatanKonfirmasi, Auth::user());
        $this->batalKonfirmasiPic();
        // Pilihan kredit terbuka lagi bila syarat lain (surat) terpenuhi
        $this->dispatch('toast', teks: "{$pic->full_name} dikonfirmasi sebagai pegawai {$r->institution->name}.");
    }

    public function setujui(ReservasiService $layanan, NotifikasiReservasi $notifikasi): void
    {
        Gate::authorize('approve-reservations');
        $r = Reservation::with('request', 'customer')->findOrFail($this->selectedId);
        // Tanggal masuk sudah lewat: tidak bisa disetujui (ReservasiService::setujui juga menolak); Manager masih bisa menolak
        if (ReservasiService::pengajuanLewatTanggal($r)) {
            $this->addError('status', ReservasiService::pesanLewatTanggal($r));

            return;
        }
        if (! $siap = $this->periksaPersetujuan()) {
            return;
        }
        DB::transaction(fn () => $this->simpanPersetujuan($r, $layanan, $siap, $r->request->malam(), trim($this->catatan) ?: null));

        $r = $r->fresh(['rooms', 'customer']);
        $notifikasi->keputusanInstansi($r);
        $this->close();
        $this->dispatch('toast', teks: "Pengajuan {$r->reservation_code} disetujui.".($r->status === 'pending_payment'
            ? ' Menunggu uang muka '.FolioService::rp($r->dp_amount_required).' sampai '.$r->dp_due_at->translatedFormat('j M H.i').' WITA.' : ''));
    }

    /** Metode uang muka Reservasi instansi langsung yang dicatat di meja (isian bayar yang sama dengan Catat pembayaran). */
    public static function metodeUangMuka(): array
    {
        return array_intersect_key(PembayaranService::METODE, array_flip(['cash', 'bank_transfer', 'qris']));
    }

    /** Uang muka Reservasi instansi langsung: dibayar sekarang (dicatat) atau nanti (batas seperti online, tautan bayar ke PIC). */
    public function updatedUangMukaLangsung(): void
    {
        $this->kosongkanIsianBayar();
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
            'suratLangsung' => SuratInstansi::ATURAN,
            'catatanDiTempat' => [$this->verifikasiDiTempat ? 'required' : 'nullable', 'string', 'min:'.VerifikasiInstansi::MIN_CATATAN, 'max:255'],
            'catatanPicDiTempat' => [$this->picDiTempat ? 'required' : 'nullable', 'string', 'min:'.VerifikasiInstansi::MIN_CATATAN, 'max:255'],
            'uangMukaLangsung' => ['required', Rule::in(['sekarang', 'nanti'])],
        ], [
            'uangMukaLangsung.*' => 'Pilih kapan uang muka dibayar.',
            'suratLangsung.mimes' => 'Surat harus berupa PDF, JPG, atau PNG.',
            'suratLangsung.max' => 'Ukuran surat maksimal 5 MB.',
            'catatanDiTempat.required' => 'Isi catatan verifikasi, misalnya "Surat tugas dilihat langsung, PIC datang ke wisma".',
            'catatanDiTempat.min' => 'Catatan verifikasi minimal '.VerifikasiInstansi::MIN_CATATAN.' karakter.',
            'catatanPicDiTempat.required' => 'Isi catatan konfirmasi PIC, misalnya "Surat tugas no. 12/2026 mencantumkan nama Andi".',
            'catatanPicDiTempat.min' => 'Catatan konfirmasi PIC minimal '.VerifikasiInstansi::MIN_CATATAN.' karakter.',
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
            $r->refresh();
            // "Uang muka dibayar sekarang": dicatat seperti Catat pembayaran (uang muka, lalu terkonfirmasi); galat isian
            // membatalkan seluruh transaksi. "Bayar nanti": tetap menunggu uang muka dengan batas seperti online.
            if ($r->status === 'pending_payment' && $this->uangMukaLangsung === 'sekarang') {
                [$jumlah, $keterangan] = $this->periksaIsianBayar((float) $r->dp_amount_required, 'Uang muka instansi '.$r->reservation_code, self::metodeUangMuka());
                app(PembayaranService::class)->catatManual(app(FolioService::class)->notaMenginap($r), $jumlah, $this->metode, 'settlement', $oleh, $keterangan);
            }

            return $r->fresh(['rooms', 'customer']);
        });

        if ($r->status === 'pending_payment') {
            // Tautan bayar uang muka ke penanggung jawab; kode bukti tidak diperlukan (instansi langsung)
            $notifikasi->keputusanInstansi($r);
            session()->flash('status', "Reservasi instansi {$r->reservation_code} dibuat, menunggu uang muka ".FolioService::rp($r->dp_amount_required)
                .' sampai '.ReservasiService::teksWaktu($r->dp_due_at).'. Tautan bayar dikirim ke penanggung jawab.');

            return $this->redirect(route('staf.reservasi.detail', ['kode' => $r->reservation_code]));
        }
        // Terkonfirmasi (uang muka dicatat, atau total Rp0): pesan konfirmasi tepat sekali
        NotifikasiReservasi::setelahUangMuka($r->id);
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
        // Verifikasi/konfirmasi PIC instansi baru di panel Setujui: hanya Manager (verify-institution)
        $verifBaru = $baru && $this->mode === 'setuju' && $this->verifikasiBaru;
        $picBaru = $verifBaru && $this->konfirmasiPicBaru;
        if ($verifBaru) {
            Gate::authorize('verify-institution');
        }
        $this->catatanVerifikasiBaru = trim($this->catatanVerifikasiBaru);
        $this->catatanPicBaru = trim($this->catatanPicBaru);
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
            'teleponBaru' => [$verifBaru ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            // Verifikasi instansi baru dan konfirmasi PIC di panel Setujui (Manager)
            'catatanVerifikasiBaru' => [$verifBaru ? 'required' : 'nullable', 'string', 'min:'.VerifikasiInstansi::MIN_CATATAN, 'max:255'],
            'caraPicBaru' => [$picBaru ? 'required' : 'nullable', Rule::in(array_keys($this->caraPicBaruSah()))],
            'catatanPicBaru' => [$picBaru ? 'required' : 'nullable', 'string', 'min:'.VerifikasiInstansi::MIN_CATATAN, 'max:200'],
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
            'teleponBaru.required' => 'Isi telepon kantor yang Anda hubungi untuk verifikasi.',
            'emailBaru.max' => 'Maksimal 150 karakter.',
            'catatanVerifikasiBaru.required' => 'Isi catatan verifikasi, misalnya nomor kantor yang ditelepon dan siapa yang menjawab.',
            'catatanVerifikasiBaru.min' => 'Catatan verifikasi minimal '.VerifikasiInstansi::MIN_CATATAN.' karakter.',
            'caraPicBaru.*' => 'Pilih cara konfirmasi PIC.',
            'catatanPicBaru.required' => 'Isi keterangan konfirmasi PIC.',
            'catatanPicBaru.min' => 'Keterangan minimal '.VerifikasiInstansi::MIN_CATATAN.' karakter.',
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
        if (in_array($this->skema, Institution::SKEMA_KREDIT, true) && ! $this->bolehKreditPanel()) {
            $this->addError('skema', Institution::PESAN_KREDIT);

            return null;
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
        // Setujui dengan instansi baru: verifikasi dan konfirmasi PIC sebelum persetujuan (urutan sama dengan mode langsung)
        if ($baru && $this->mode === 'setuju' && $this->verifikasiBaru) {
            app(VerifikasiInstansi::class)->verifikasi($inst, $this->catatanVerifikasiBaru, Auth::user());
            if ($this->konfirmasiPicBaru && $pic) {
                app(VerifikasiInstansi::class)->konfirmasiPic($pic, $inst, $this->caraPicBaru, $this->catatanPicBaru, Auth::user());
            }
        }
        // Reservasi instansi langsung: verifikasi di tempat dan foto surat dicatat sebelum persetujuan (syarat kredit)
        if ($this->mode === 'langsung') {
            if ($this->verifikasiDiTempat && ! $inst->terverifikasi()) {
                app(VerifikasiInstansi::class)->verifikasi($inst, $this->catatanDiTempat, Auth::user());
            }
            // Surat tugas dilihat langsung: PIC dikonfirmasi di tempat sebagai pegawai instansi ini
            if ($this->picDiTempat && $pic && ! $pic->picDikonfirmasiUntuk($inst)) {
                app(VerifikasiInstansi::class)->konfirmasiPic($pic, $inst, 'ditempat', $this->catatanPicDiTempat, Auth::user());
            }
            if ($this->suratLangsung) {
                SuratInstansi::simpan($r->request, $this->suratLangsung);
            }
        }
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
        })->all(), $this->skema, $this->skemaLayanan, $catatan, Auth::user(), $this->mode === 'langsung' && $this->suratDilihat);

        // Extra bed dan Sarapan tambahan per kamar: diperiksa ulang lalu dicatat seperti pemesanan online (masuk nota kamar)
        $tambahan = app(TambahanKamar::class);
        foreach ($r->rooms()->with('room', 'roomType')->get() as $baris) {
            $pilih = $this->tambahan[(string) $baris->room_id] ?? $this->tambahan[$baris->room_id] ?? [];
            if ((int) ($pilih['extra'] ?? 0) + (int) ($pilih['sarapan'] ?? 0) === 0) {
                continue;
            }
            $tambahan->simpan($baris, $r, $tambahan->periksa($pilih, $baris->roomType, 'kamar '.$baris->room?->room_number, 'tambahan', $baris->room?->bed_type,
                null, null), Auth::user());
        }
        // Uang muka dihitung ulang dari nota yang kini memuat Extra bed dan Sarapan tambahan
        $layanan->tetapkanUangMukaInstansi($r->refresh(), Auth::user());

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

    /**
     * Ringkasan instansi untuk kartu dan panel tinjau: status verifikasi, jumlah menginap sebelumnya, tagihan yang pernah
     * lewat jatuh tempo, surat, status konfirmasi PIC sebagai pegawai instansi (verifikasi dua tingkat), dan PIC yang terhubung ke
     * instansi lain. Dihitung sekaligus untuk semua reservasi yang tampil.
     *
     * @return array<int, array{instansi: ?Institution, menginap: int, telat: int, surat: ?string, picDikonfirmasi: bool, namaPic: ?string, picLain: ?string}>
     */
    private function infoInstansi(Collection $reservasi): array
    {
        $ids = $reservasi->pluck('institution_id')->filter()->unique()->values()->all();
        $menginap = Reservation::whereIn('institution_id', $ids)->whereIn('status', ['checked_in', 'checked_out'])
            ->selectRaw('institution_id, COUNT(*) AS n')->groupBy('institution_id')->pluck('n', 'institution_id');
        // Pernah lewat jatuh tempo: berstatus lewat jatuh tempo, atau dilunasi setelah jatuh tempo
        $telat = Invoice::whereIn('institution_id', $ids)->whereNotNull('due_date')
            ->where(fn ($q) => $q->where('status', 'overdue')->orWhereExists(fn ($p) => $p->from('payments')->whereColumn('payments.invoice_id', 'invoices.id')
                ->where('payments.status', 'success')->where('payments.transaction_type', 'payment')->whereRaw('DATE(payments.paid_at) > invoices.due_date')))
            ->selectRaw('institution_id, COUNT(*) AS n')->groupBy('institution_id')->pluck('n', 'institution_id');

        return $reservasi->mapWithKeys(function (Reservation $x) use ($menginap, $telat) {
            $inst = $x->institution;
            $picLain = $x->customer?->institution_id && $inst && (int) $x->customer->institution_id !== (int) $inst->id ? $x->customer->institution?->name : null;

            return [$x->id => [
                'reservasi' => $x->id,
                'instansi' => $inst,
                'menginap' => (int) ($menginap[$inst?->id] ?? 0),
                'telat' => (int) ($telat[$inst?->id] ?? 0),
                'surat' => $x->request?->letter_path ? route('staf.instansi.surat', $x->request->id) : null,
                // Verifikasi dua tingkat: PIC dikonfirmasi sebagai pegawai instansi ini (Customer::picDikonfirmasiUntuk)
                'picDikonfirmasi' => (bool) ($inst && $x->customer?->picDikonfirmasiUntuk($inst)),
                'namaPic' => $x->customer?->full_name,
                'picLain' => $picLain,
                // Pengajuan menunggu, instansi belum terverifikasi (atau belum terdaftar), lebih dari batas malam instansi Baru
                'perluVerifikasi' => $x->status === 'waiting_approval' && $x->request && ! ($inst?->hakPenuh($x->customer) ?? false)
                    && $x->request->malam() > Institution::batasMalamBaru(),
            ]];
        })->all();
    }

    public function render(): View
    {
        $kata = trim($this->cari);
        $angka = preg_replace('/\D/', '', $kata);
        $tanggal = fn ($v) => rescue(fn () => $v !== '' ? CarbonImmutable::createFromFormat('!Y-m-d', $v) : null, null, false);
        $dari = $tanggal($this->dari);
        $sampai = $tanggal($this->sampai);
        $daftar = Reservation::query()
            ->with(['customer.institution', 'institution', 'request', 'rooms.room', 'logs'])
            ->whereHas('request')
            ->when($kata !== '', fn ($q) => $q->where(fn ($q) => $q->where('reservation_code', 'like', "%{$kata}%")
                ->orWhere('special_request', 'like', "%Instansi: %{$kata}%")
                ->orWhereHas('institution', fn ($i) => $i->where('name', 'like', "%{$kata}%"))
                ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', "%{$kata}%")
                    ->when(strlen($angka) >= 4, fn ($c) => $c->orWhere('phone', 'like', "%{$angka}%")))))
            ->when($this->tab !== 'menunggu' && $this->status !== 'waiting_approval' && isset(Reservation::STATUS[$this->status]),
                fn ($q) => $q->where('status', $this->status))
            // Menginap bersinggungan dengan rentang: masuk <= sampai dan keluar > dari (tanggal pengajuan)
            ->when($dari || $sampai, fn ($q) => $q->whereHas('request', fn ($w) => $w
                ->when($sampai, fn ($w) => $w->whereDate('check_in_date', '<=', $sampai->toDateString()))
                ->when($dari, fn ($w) => $w->whereDate('check_out_date', '>', $dari->toDateString()))))
            // Menunggu: yang paling lama menunggu di atas (batas proses ReservasiService::JAM_PROSES_PENGAJUAN)
            ->when($this->tab === 'menunggu', fn ($q) => $q->where('status', 'waiting_approval')->orderBy('created_at')->orderBy('id'),
                fn ($q) => $q->where('status', '!=', 'waiting_approval')->orderByDesc('id')->limit(50))
            ->get();

        $r = $this->selectedId ? Reservation::with('request', 'customer.institution', 'institution')->find($this->selectedId) : null;
        $info = $this->infoInstansi($r ? $daftar->concat([$r])->unique('id') : $daftar);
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
        $pemilih = [];
        if ($setuju && $tglMasuk && $tglKeluar) {
            // Semua kamar aktif per tipe (SaranKamar::pemilihInstansi): yang bisa dipilih urut saran menyambung, yang tidak
            // bisa abu-abu dengan alasan. Penghitung memakai sisa yang sama dengan validasi server (ringkasTipe).
            $pemilih = $this->pemilih($tglMasuk, $tglKeluar, $kecuali);
            $kamarBebas = collect($pemilih)->flatMap(fn ($p) => $p['kamar'])->values();
            $sisa = collect($pemilih)->map(fn ($p) => $p['sisa'])->all();
        }
        if ($langsung && ! $tglLangsung && $this->kamar) {
            // Tanggal kedatangan belum sah: kamar yang sudah dipilih tetap dikenali untuk rincian harga
            $kamarBebas = Room::whereIn('id', array_map('intval', $this->kamar))->get(['id', 'room_number', 'room_type_id', 'status', 'floor', 'bed_type'])
                ->map(fn ($k) => (object) ($k->only('id', 'room_number', 'room_type_id', 'floor', 'bed_type') + ['status' => $k->status->value, 'terpakai' => false]));
        }
        $urutKasur = array_flip(array_keys(Room::BED_TYPES));
        $kasurAda = $kamarBebas->pluck('bed_type')->unique()->sortBy(fn ($b) => $urutKasur[$b] ?? 99)->values();
        // Urutan di dalam tipe mengikuti saran menyambung (pemilihInstansi), bukan nomor kamar
        $kamarPerTipe = $kamarBebas->groupBy('room_type_id');
        $infoKamar = $kamarBebas->keyBy('id');
        $tipe = RoomType::orderBy('base_price')->get()->keyBy('id');
        $malam = $langsung ? ($tglLangsung ? (int) $tglLangsung[0]->diffInDays($tglLangsung[1]) : 0) : ($r ? $r->request->malam() : 0);
        // Rincian tiap kamar: harga normal untuk seluruh malam, potongan, dan biaya akhirnya. Harga dibaca ulang dari
        // harga dasar tipe, jadi isian harga yang diubah dari peramban tidak berpengaruh.
        $dasar = Room::with('roomType')->whereIn('id', array_map('intval', array_keys($this->harga)))->get()->mapWithKeys(fn ($k) => [$k->id => (float) $k->roomType->base_price]);
        foreach ($this->harga as $id => $h) {
            $this->harga[$id]['harga'] = (string) (int) ($dasar[(int) $id] ?? 0);
        }
        $rincianMalam = fn (int $malam) => collect($this->harga)->map(function ($h) use ($malam) {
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
        $hitung = $rincianMalam($malam);
        $total = $hitung->sum('bersih');
        $nSendiri = collect($this->harga)->filter(fn ($h) => $h['sendiri'] ?? false)->count();
        // Extra bed dan Sarapan tambahan per kamar terpilih (aturan TambahanKamar), dengan biayanya × malam
        $layananTambahan = app(TambahanKamar::class);
        $kamarTerpilih = collect($this->kamar)->map(fn ($id) => $infoKamar->get((int) $id))->filter()->values();
        $pilihanTambahan = $kamarTerpilih->mapWithKeys(fn ($k) => [$k->id => $layananTambahan->rapikan($this->tambahan[$k->id] ?? [], $tipe[$k->room_type_id], $k->bed_type, null, null)]);
        $biayaTambahan = $pilihanTambahan->sum(fn ($p) => $layananTambahan->biaya($p, $malam));
        // Instansi Baru (belum diverifikasi) maksimal instansi_baru_max_nights malam (Institution::perluVerifikasiUntuk); Setujui
        // nonaktif sampai instansi diverifikasi (Reservasi instansi langsung: centang "Tandai instansi terverifikasi")
        $batasBaru = null;
        if ($setuju && $malam > Institution::batasMalamBaru()) {
            $instPanel = $this->pilihan === 'terdaftar' && $this->instansi !== '' ? Institution::find((int) $this->instansi) : null;
            $bebas = $langsung ? $this->hakPenuhLangsung($instPanel)
                : ($this->pilihan === 'baru' ? $this->hakPenuhBaru() : ($instPanel?->hakPenuh($r?->customer) ?? false));
            if (! $bebas && ($this->pilihan === 'baru' || $instPanel)) {
                $batasBaru = ['malam' => $malam, 'batas' => Institution::batasMalamBaru(), 'instansi' => $instPanel,
                    // Instansi sudah terverifikasi: yang kurang hanya konfirmasi PIC
                    'perluPic' => (bool) $instPanel?->terverifikasi()];
            }
        }
        // Instansi terverifikasi tetapi PIC pengajuan belum dikonfirmasi sebagai pegawainya: kotak kuning dan Konfirmasi PIC
        $instTerpilih = $setuju && ctype_digit($this->instansi) ? Institution::find((int) $this->instansi) : null;
        $picPanel = $this->pemohon();
        $picBelum = $instTerpilih && $instTerpilih->perluKonfirmasiPic($picPanel) && ! ($langsung && $this->picDiTempat)
            ? ['nama' => $picPanel?->full_name ?? 'Penanggung jawab', 'instansi' => $instTerpilih->name, 'batas' => Institution::batasMalamBaru(),
                'reservasi' => $langsung ? null : $r?->id]
            : null;
        $malamDp = ReservasiService::malamUangMukaInstansi();
        $lunasDiMuka = $malam <= $malamDp;
        // Batal gratis sampai N × 24 jam sebelum jam check-in; disetujui sesudah batas itu = tanpa masa batal gratis
        $teksBatalGratis = '';
        if ($setuju && $tglMasuk) {
            $batasGratis = ReservasiService::jamCheckInPada(CarbonImmutable::parse($tglMasuk))->subHours(24 * ReservasiService::hariBatalGratisInstansi());
            $teksBatalGratis = now()->gte($batasGratis) ? ReservasiService::teksTanpaBatalGratis()
                : 'Batal gratis sampai '.ReservasiService::teksWaktuSingkat($batasGratis).'; sesudahnya uang muka hangus.';
        }

        // Kartu: baris kamar instansi yang ditetapkan lalu diblok perbaikan (lencana "Perlu kamar pengganti")
        $diblok = SaranKamar::kamarDiblok();
        $perluPengganti = $daftar->mapWithKeys(fn (Reservation $x) => [$x->id => $x->rooms
            ->filter(fn ($b) => SaranKamar::perluPengganti($b, $diblok, $x))
            ->map(fn ($b) => ['id' => $b->id, 'nomor' => $b->room?->room_number])->values()->all()])->filter()->all();

        return view('livewire.staf.reservasi.pengajuan-instansi', [
            'perluPengganti' => $perluPengganti,
            // Perkiraan uang muka: biaya N malam pertama (sama dengan ReservasiService::uangMukaInstansi); menginap tidak lebih
            // dari N malam = seluruh tagihan (lunas di muka)
            'perkiraanUangMuka' => $lunasDiMuka ? $total + $biayaTambahan : $rincianMalam($malamDp)->sum('bersih') + $pilihanTambahan->sum(fn ($p) => $layananTambahan->biaya($p, $malamDp)),
            'lunasDiMuka' => $lunasDiMuka,
            'malamUangMuka' => $malamDp,
            'jamBatasBayar' => ReservasiService::jamBatasBayarInstansi(),
            'batasUangMuka' => $setuju && $tglMasuk ? ReservasiService::teksWaktu(ReservasiService::batasBayarUangMukaInstansi(CarbonImmutable::parse($tglMasuk))) : '',
            'teksBatalGratis' => $teksBatalGratis,
            'metodeUangMuka' => self::metodeUangMuka(),
            'daftar' => $daftar,
            'info' => $info,
            'bolehVerifikasi' => Gate::allows('verify-institution'),
            'batasInstansiBaru' => $batasBaru,
            // Kotak verifikasi instansi baru di panel Setujui: tampil, kelengkapan (lencana kepala dan kotak hijau), cara konfirmasi
            'verifikasiBaruPanel' => $setuju && ! $langsung && $this->bolehVerifikasiBaru() ? [
                'verifikasi' => $this->verifikasiBaruLengkap(),
                'pic' => $this->picBaruLengkap(),
                'cara' => Arr::except(VerifikasiInstansi::CARA_KONFIRMASI, ['ditempat']),
                'adaSurat' => filled($r?->request?->letter_path),
                'batas' => Institution::batasMalamBaru(),
                'lebihBatas' => $malam > Institution::batasMalamBaru(),
                'pemohon' => $r?->customer?->full_name ?? 'pemohon',
            ] : null,
            // Skema kredit hanya bila Institution::bolehKredit; selain itu pilihan kredit tidak ditawarkan (alasan di bawahnya)
            'bolehKredit' => $bolehKredit = $setuju && $this->bolehKreditPanel(),
            'pilihanSkema' => $setuju ? $this->pilihanSkema($bolehKredit) : [],
            'pesanSkemaMalam' => $malam > Institution::MALAM_TAGIHAN_BULANAN ? Institution::pesanSkemaMalam('upfront', $malam) : null,
            'picBelum' => $picBelum,
            'caraKonfirmasiPic' => Arr::except(VerifikasiInstansi::CARA_KONFIRMASI, ['ditempat']),
            'jumlahMenunggu' => Reservation::where('status', 'waiting_approval')->whereHas('request')->count(),
            'r' => $r,
            'pratinjauTolak' => $pratinjauTolak,
            'templatAlasan' => $pratinjauTolak ? self::templatAlasan($r) : [],
            'kamarPerTipe' => $kamarPerTipe,
            'kasurAda' => $kasurAda,
            'infoKamar' => $infoKamar,
            'nSendiri' => $nSendiri,
            'sisa' => $sisa,
            'pemilih' => $pemilih,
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
            'maksSarapanTambahan' => $kamarTerpilih->mapWithKeys(fn ($k) => [$k->id => TambahanKamar::maksSarapan($tipe[$k->room_type_id], $k->bed_type, null, null, $pilihanTambahan[$k->id]['extra'])]),
            'sarapanKamar' => $kamarTerpilih->mapWithKeys(fn ($k) => [$k->id => TambahanKamar::hitungSarapan($tipe[$k->room_type_id], $k->bed_type, null, null, $pilihanTambahan[$k->id]['extra'])]),
            'sarapanDipotong' => $this->sarapanDipotong,
            'biayaTambahan' => $biayaTambahan,
            'tanggalLangsungSah' => $tglLangsung !== null,
            'rentangLangsung' => $tglLangsung ? self::tanggalSingkat($tglLangsung[0], $tglLangsung[1]) : null,
            'masukPalingAwal' => ReservasiService::masukPalingAwalLangsung()->toDateString(),
            'masukKemarin' => ReservasiService::masukPalingAwalLangsung()->lt(today()),
            'jamEarly' => ReservasiService::jamEarlyCheckIn(),
            // Kartu profil instansi (status dan kunjungan), untuk bahan keputusan Manager
            'profilInstansi' => $setuju && ctype_digit($this->instansi) && ($inst = Institution::find((int) $this->instansi))
                ? ['instansi' => $inst, 'profil' => app(ProfilPelanggan::class)->untukInstansi($inst),
                    'tautan' => Gate::allows('manage-institutions') ? route('staf.pelanggan.instansi', ['buka' => $inst->id]) : null] : null,
        ])->layout('components.layouts.staf', ['title' => 'Pengajuan Instansi']);
    }
}
