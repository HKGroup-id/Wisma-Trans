<?php

namespace Tests;

use App\Models\Customer;
use App\Models\Institution;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Keuangan\PembayaranService;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Support\Phone;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * WhatsApp/email dikirim lewat defer (App\Support\KirimNanti). Di tes callback tertunda langsung dijalankan supaya
     * pemanggilan layanan di luar request tetap mengirim; tes yang memeriksa penundaannya memakai withDefer().
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        // Tes mengirim formulir seketika; pemeriksaan waktu isi minimal diuji tersendiri (FormulirPublikTest)
        config(['wisma.isi_minimal_detik' => 0]);
        // Pembagian tugas Housekeeping otomatis saat kamar kotor diuji tersendiri (PembagianOtomatisTest)
        config(['housekeeping.otomatis' => false]);
        // Waktu tes umumnya Okt 2026: aturan instansi (uang muka 7 malam, batal gratis 7 hari) berlaku untuk persetujuan di tes;
        // aturan lama diuji dengan instansi_rule_since sesudah waktu persetujuan (AturanInstansiTest)
        config(['wisma.aturan_instansi_sejak' => '2026-01-01 00:00:00']);
    }

    /**
     * Masuk sebagai akun tamu baru tanpa data pelanggan (WajibMasukBayar: tamu wajib masuk sebelum membayar online).
     * Pelanggan dibuat dari isian pemesan dan dihubungkan ke akun ini, jadi data pemesan di tes tetap dari isian.
     */
    protected function tamuMasuk(?string $email = null): User
    {
        $peran = DB::table('roles')->where('code', 'customer')->value('id')
            ?? DB::table('roles')->insertGetId(['code' => 'customer', 'name' => 'Pelanggan']);
        $id = DB::table('users')->insertGetId([
            'name' => 'Tamu Uji', 'email' => $email ?? 'tamu'.uniqid().'@contoh.id', 'password' => Hash::make('password'),
            'is_active' => 1, 'email_verified_at' => now(),
        ]);
        DB::table('user_roles')->insert(['user_id' => $id, 'role_id' => $peran]);
        $user = User::findOrFail($id);
        $this->actingAs($user);

        return $user;
    }

    private ?User $tamuBayar = null;

    /**
     * Sebelum membuat pesanan yang dibayar online atau membayar sebagai tamu: bila belum masuk atau sedang masuk sebagai
     * staf, masuk sebagai satu akun tamu yang sama selama tes ini (tamuMasuk). Akun tamu yang sedang masuk dipakai apa adanya.
     */
    protected function pastikanTamuMasuk(): void
    {
        $user = auth()->user();
        if ($user && ! $user->loadMissing('roles')->isStaff()) {
            return;
        }
        if ($this->tamuBayar) {
            $this->actingAs($this->tamuBayar);

            return;
        }
        $this->tamuBayar = $this->tamuMasuk();
    }

    /** Diisi masukSebagaiPic: POST pengajuan instansi berikutnya masuk sebagai akun PIC sesuai nomor di isian. */
    private bool $picOtomatis = false;

    /**
     * Pengajuan instansi wajib masuk akun tamu. POST route('instansi.store') berikutnya masuk sebagai akun pemilik nomor
     * WhatsApp di isian (pelanggan yang sudah terhubung ke akun), atau akun tamu baru tanpa data pelanggan sehingga PIC
     * dibuat dari isian formulir seperti sebelumnya.
     */
    protected function masukSebagaiPic(): void
    {
        $this->picOtomatis = true;
    }

    public function post($uri, array $data = [], array $headers = [])
    {
        // Formulir /instansi: centang "Saya sudah membaca ketentuan" wajib; tes yang mengujinya mengirim nilai kosong sendiri
        if ($uri === route('instansi.store') && ! array_key_exists('setuju_ketentuan', $data)) {
            $data['setuju_ketentuan'] = '1';
        }
        // Email kantor wajib (keputusan pemilik); tes yang mengujinya mengirim nilai kosong sendiri
        if ($uri === route('instansi.store') && ! array_key_exists('email_instansi', $data)) {
            $data['email_instansi'] = 'kantor@instansi.contoh.id';
        }
        // Berlaku untuk semua pengajuan berikutnya di tes ini
        if ($this->picOtomatis && $uri === route('instansi.store')) {
            $hp = Phone::normalizeInput((string) ($data['phone'] ?? ''));
            $pemilik = $hp !== '' ? Customer::where('phone', $hp)->whereNotNull('user_id')->value('user_id') : null;
            $pemilik ? $this->actingAs(User::findOrFail($pemilik)) : $this->tamuMasuk();
        }
        // Email penanggung jawab wajib (sama dengan form Daftar); tes yang mengujinya mengirim nilai kosong sendiri
        if ($uri === route('instansi.store') && ! array_key_exists('email', $data)) {
            $data['email'] = $this->emailIsianTes();
        }

        return parent::post($uri, $data, $headers);
    }

    public function postJson($uri, array $data = [], array $headers = [], $options = 0)
    {
        // Pesan makanan tamu luar (bukan tamu menginap): email wajib; tes yang mengujinya mengirim nilai kosong sendiri
        if ($uri === route('resto.pesan') && blank($data['reservation_room_id'] ?? null) && ! array_key_exists('email', $data)) {
            $data['email'] = $this->emailIsianTes();
        }

        return parent::postJson($uri, $data, $headers, $options);
    }

    /** Email isian kontak tamu di tes: email akun yang sedang masuk (seperti isian otomatis), selain itu alamat contoh. */
    protected function emailIsianTes(): string
    {
        return auth()->user()?->email ?: 'pemesan@contoh.id';
    }

    /**
     * Instansi terverifikasi (syarat skema kredit, Institution::bolehKredit) yang sudah terdaftar sebelum pengajuan, jadi
     * pengajuan dengan nama yang sama tertaut otomatis. Dipakai alur tes yang menyetujui dengan skema kredit.
     */
    protected function instansiTerverifikasi(string $nama, array $data = [], bool $picDikonfirmasi = true): Institution
    {
        $i = Institution::firstOrCreate(['name' => $nama], $data + [
            'address' => 'Jl. Andi Djemma No. 1, Palopo', 'phone' => '0474321456', 'default_billing_scheme' => 'due_after_checkout', 'due_days' => 7,
            'verified_at' => now(), 'verification_note' => 'Telepon 0474321456 (nomor dari situs resmi), uji',
        ]);
        if ($picDikonfirmasi) {
            $this->picOtomatisDikonfirmasi($i);
        }

        return $i;
    }

    /** @var list<int> instansi uji yang PIC-nya otomatis dikonfirmasi */
    private array $instansiPicOtomatis = [];

    /**
     * Verifikasi dua tingkat (Institution::hakPenuh) untuk tes lama yang memakai "instansi terverifikasi" sebagai hak penuh:
     * setiap PIC yang mengajukan atau tercatat untuk instansi $i ikut dikonfirmasi sebagai pegawainya (kolom diisi langsung,
     * seperti Konfirmasi PIC oleh Manager). Tes verifikasi dua tingkat memakai instansiTerverifikasi(..., picDikonfirmasi: false).
     */
    protected function picOtomatisDikonfirmasi(Institution $i): void
    {
        if (in_array($i->id, $this->instansiPicOtomatis, true)) {
            return;
        }
        $daftar = &$this->instansiPicOtomatis;
        $pertama = $daftar === [];
        $daftar[] = $i->id;
        $konfirmasi = function (?int $customerId, ?int $instansiId) use (&$daftar) {
            if ($customerId && $instansiId && in_array($instansiId, $daftar, true)) {
                Customer::whereKey($customerId)->whereNull('pic_confirmed_at')
                    ->update(['pic_confirmed_at' => now(), 'pic_confirmed_institution_id' => $instansiId, 'pic_confirmation_note' => 'Telepon ke kantor resmi: uji']);
            }
        };
        Customer::where('institution_id', $i->id)->get()->each(fn ($c) => $konfirmasi($c->id, $i->id));
        Reservation::where('institution_id', $i->id)->get()->each(fn ($r) => $konfirmasi($r->customer_id, $i->id));
        if ($pertama) {
            Customer::saved(fn (Customer $c) => $konfirmasi($c->id, $c->institution_id));
            Reservation::saved(fn (Reservation $r) => $konfirmasi($r->customer_id, $r->institution_id));
        }
    }

    /** Pengajuan melampirkan surat permohonan (syarat skema kredit), tanpa berkas sungguhan. */
    protected function lampirkanSurat(Reservation $r): void
    {
        $r->request()->update(['letter_path' => 'surat-instansi/uji/surat.pdf', 'letter_original_name' => 'surat-tugas.pdf']);
    }

    /**
     * Reservasi instansi yang disetujui menunggu uang muka: uang muka dicatat lewat Catat pembayaran (transfer ke rekening
     * wisma oleh Manager), lalu reservasi terkonfirmasi. Untuk tes yang melanjutkan ke check-in/check-out.
     */
    protected function bayarUangMukaInstansi(Reservation $r): Reservation
    {
        $r = $r->fresh();
        if ($r->status === 'pending_payment') {
            $manager = User::whereHas('roles', fn ($q) => $q->where('code', 'manager'))->firstOrFail();
            // Sisa uang muka (bisa sudah dibayar sebagian)
            app(PembayaranService::class)->catatManual(app(FolioService::class)->notaMenginap($r), (float) $r->dp_amount_required - $r->dpDibayar(), 'bank_transfer', 'settlement', $manager, 'Uang muka instansi (uji)');
        }

        return $r->fresh();
    }

    /**
     * Setujui pengajuan instansi seperti persetujuan sebelum aturan skema menurut lama menginap
     * (Institution::MALAM_TAGIHAN_BULANAN): bila skema bawaan instansi tidak boleh untuk lama menginap itu, disetujui dengan
     * skema yang boleh lalu dikembalikan ke skema bawaan (data lama). Untuk tes alur tagihan dan check-out.
     */
    protected function setujuiInstansi(Reservation $r, Institution $i, array $kamar, string $skemaLayanan = 'satu_nota'): void
    {
        $r->loadMissing('request');
        $malam = $r->request->malam();
        $lama = Institution::pesanSkemaMalam((string) $i->default_billing_scheme, $malam) !== null;
        $manager = User::whereHas('roles', fn ($q) => $q->where('code', 'manager'))->firstOrFail();
        app(ReservasiService::class)->setujui($r, $i, $kamar, $lama ? Institution::skemaUntukMalam($malam)[0] : null, $skemaLayanan, null, $manager);
        if ($lama) {
            $r->update(['billing_scheme' => null]);
        }
    }

    /** Pengaman: RefreshDatabase mengosongkan database, jadi tes hanya boleh jalan di database berakhiran _test. */
    protected function setUpTraits()
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');
        if (! str_ends_with($database, '_test')) {
            throw new RuntimeException("Tes dihentikan: database [{$database}] bukan database tes. Periksa DB_DATABASE di phpunit.xml.");
        }

        return parent::setUpTraits();
    }
}
