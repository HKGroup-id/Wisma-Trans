<?php

namespace App\Http\Controllers\Tamu;

use App\Http\Controllers\Controller;
use App\Rules\EmailWajar;
use App\Rules\NomorHp;
use App\Services\Notifikasi\NotifikasiManager;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\AksesReservasi;
use App\Services\Reservasi\ReservasiService;
use App\Support\BatasPublik;
use App\Support\Jebakan;
use App\Support\MasukInstansi;
use App\Support\NamaInstansi;
use App\Support\Pelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use App\Support\SuratInstansi;
use App\Support\TokenSekali;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Pengajuan reservasi instansi (B2B) oleh narahubung (PIC). Halaman boleh dibuka tanpa akun, tetapi mengirim wajib masuk
 * dengan akun tamu (keputusan bimbingan): PIC = pelanggan milik akun itu. Isian tamu yang belum masuk disimpan sementara
 * di session (draf) dan dipulihkan setelah masuk. Surat permohonan/surat tugas opsional (wajib untuk skema kredit),
 * disimpan di disk privat. Reservasi berstatus menunggu persetujuan tanpa baris kamar; Manager menetapkan kamar dan harga.
 */
class PengajuanInstansiController extends Controller
{
    /** Isian yang disimpan di draf session (tanpa berkas surat). */
    private const ISIAN_DRAF = ['instansi', 'alamat_instansi', 'telepon_instansi', 'email_instansi', 'name', 'phone', 'email', 'masuk', 'keluar', 'jumlah', 'peserta', 'kegiatan', 'catatan'];

    public const SESI_DRAF = 'draf-instansi';

    public function create(Request $request): View
    {
        // Setelah masuk: draf dipulihkan sekali; tamu yang belum masuk tetap melihat drafnya
        $draf = auth()->check() ? session()->pull(self::SESI_DRAF, []) : session(self::SESI_DRAF, []);
        $draf = is_array($draf) ? $draf : [];
        $q = fn (string $k) => is_string($request->query($k)) ? $request->query($k) : null;

        return view('tamu.instansi', [
            'draf' => $draf,
            // Tamu belum masuk (mis. dari tautan langsung): jendela masuk konteks instansi dibuka sekali saat dimuat, kecuali
            // baru kembali dari halaman masuk dengan draf (isiannya sudah tersimpan)
            'bukaMasuk' => auth()->check() || $draf !== [] ? null : MasukInstansi::buka(
                array_filter(['masuk' => $q('masuk'), 'keluar' => $q('keluar'), 'kamar' => $q('kamar'), 'peserta' => $q('peserta')]),
                $request->fullUrl(), $q('instansi')),
            // Sudah masuk dan kembali dengan draf: kotak hijau "Isian Anda sudah dipulihkan"
            'dipulihkan' => auth()->check() && $draf !== [],
        ]);
    }

    /**
     * Tamu belum masuk menekan Kirim pengajuan: isian disimpan di session. Lewat fetch (expectsJson) dijawab JSON berisi
     * ringkasan untuk jendela masuk; tanpa JavaScript ke halaman masuk dengan alamat kembali ke /instansi.
     */
    public function draf(Request $request): RedirectResponse|JsonResponse
    {
        $this->simpanDraf($request);
        if ($request->expectsJson()) {
            return response()->json(['ringkasan' => MasukInstansi::ringkasan($request->input('instansi'), $request->input('masuk'),
                $request->input('keluar'), $request->input('jumlah'), $request->input('peserta'))]);
        }
        $kembali = ['kembali' => route('instansi')];

        return redirect()->to(match ($request->input('lanjut')) {
            'daftar' => route('register', $kembali),
            'google' => route('auth.google', $kembali),
            default => route('login', $kembali),
        });
    }

    private function simpanDraf(Request $request): void
    {
        session()->put(self::SESI_DRAF, collect($request->only(self::ISIAN_DRAF))
            ->map(fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 500) : null)->filter(fn ($v) => $v !== null && $v !== '')
            // Berkas surat tidak ikut disimpan: penanda supaya tamu diminta memilih ulang setelah masuk
            ->when($request->hasFile('surat'), fn ($d) => $d->put('ada_surat', '1'))->all());
    }

    public function store(Request $request, ReservasiService $reservasi, NotifikasiReservasi $notifikasi): RedirectResponse
    {
        if ($ada = TokenSekali::hasil($request->string('_sekali')->toString())) {
            return redirect($ada['url']);
        }
        // Wajib masuk dengan akun tamu: yang belum masuk diarahkan masuk (isian disimpan), akun staf ditolak
        if (! $request->user()) {
            $this->simpanDraf($request);

            return redirect()->to(route('login', ['kembali' => route('instansi')]))->with('error', 'Masuk atau daftar dulu untuk mengirim pengajuan.');
        }
        if ($request->user()->loadMissing('roles')->isStaff()) {
            return back()->withInput()->withErrors(['aksi' => 'Gunakan akun tamu untuk mengajukan. Staf mencatat lewat Reservasi instansi langsung.']);
        }
        $request->merge([
            'telepon_instansi' => preg_replace('/[^\d+]/', '', (string) $request->input('telepon_instansi')),
            'alamat_instansi' => trim((string) $request->input('alamat_instansi')),
            'email_instansi' => filled($request->input('email_instansi')) ? Str::lower(trim((string) $request->input('email_instansi'))) : null,
        ]);
        $request->merge([
            'name' => PersonName::normalize((string) $request->input('name')),
            'phone' => Phone::normalizeInput((string) $request->input('phone')),
            'email' => filled($request->input('email')) ? Str::lower(trim((string) $request->input('email'))) : null,
            'instansi' => trim((string) $request->input('instansi')),
        ]);
        $data = $request->validate([
            'instansi' => ['required', 'string', 'min:3', 'max:150'],
            'alamat_instansi' => ['required', 'string', 'min:5', 'max:255'],
            'telepon_instansi' => ['required', 'regex:/^\+?\d{6,15}$/'],
            'email_instansi' => ['required', 'max:150', new EmailWajar],
            // Surat permohonan/surat tugas: opsional, wajib untuk skema kredit (Institution::bolehKredit)
            'surat' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
            'name' => ['required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'phone' => ['required', new NomorHp],
            'email' => ['required', 'max:150', new EmailWajar],
            'masuk' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'keluar' => ['required', 'date_format:Y-m-d', 'after:masuk', function (string $atribut, mixed $nilai, \Closure $gagal) use ($request) {
                $masuk = CarbonImmutable::createFromFormat('!Y-m-d', (string) $request->input('masuk'));
                $keluar = CarbonImmutable::createFromFormat('!Y-m-d', (string) $nilai);
                if ($masuk && $keluar && $masuk->diffInDays($keluar) > ReservasiService::MAKS_MALAM_INSTANSI) {
                    $gagal('Maksimal '.ReservasiService::MAKS_MALAM_INSTANSI.' malam per pengajuan. Hubungi kami untuk masa menginap lebih lama.');
                }
            }],
            'jumlah' => ['required', 'integer', 'min:1', 'max:32'],
            'peserta' => ['required', 'integer', 'min:1', 'max:200', 'gte:jumlah'],
            'kegiatan' => ['nullable', 'string', 'max:150'],
            'catatan' => ['nullable', 'string', 'max:500'],
            // Kotak "Sebelum mengirim" (KetentuanReservasi): centang wajib
            'setuju_ketentuan' => ['accepted'],
        ], [
            'setuju_ketentuan.accepted' => 'Centang dulu "Saya sudah membaca ketentuan reservasi instansi".',
            'instansi.required' => 'Isi nama instansi atau perusahaan.',
            'instansi.min' => 'Minimal 3 huruf.',
            'alamat_instansi.required' => 'Isi alamat kantor instansi.',
            'alamat_instansi.min' => 'Alamat terlalu pendek.',
            'telepon_instansi.required' => 'Isi nomor telepon kantor.',
            'email_instansi.required' => 'Isi email kantor instansi.',
            'telepon_instansi.regex' => 'Nomor telepon kantor hanya angka, 6–15 digit.',
            'surat.mimes' => 'Surat harus berupa PDF, JPG, atau PNG.',
            'surat.max' => 'Ukuran surat maksimal 5 MB.',
            'surat.file' => 'Surat gagal diunggah. Coba lagi.',
            'surat.uploaded' => 'Surat gagal diunggah atau lebih dari 5 MB.',
            'name.required' => 'Isi nama penanggung jawab.',
            'name.min' => 'Minimal 3 huruf.',
            'name.regex' => PersonName::MESSAGE,
            'phone.required' => 'Isi nomor WhatsApp penanggung jawab.',
            'email.required' => 'Wajib diisi.',
            'masuk.required' => 'Pilih tanggal check-in.',
            'masuk.after_or_equal' => 'Tanggal check-in tidak boleh sebelum hari ini.',
            'keluar.required' => 'Pilih tanggal check-out.',
            'keluar.after' => 'Tanggal check-out harus setelah check-in.',
            'jumlah.required' => 'Isi jumlah kamar.',
            'jumlah.min' => 'Minimal 1 kamar.',
            'jumlah.max' => 'Wisma Trans memiliki 32 kamar.',
            'peserta.required' => 'Isi jumlah tamu.',
            'peserta.integer' => 'Isi jumlah tamu dengan angka.',
            'peserta.min' => 'Minimal 1 tamu.',
            'peserta.max' => 'Maksimal 200 tamu per pengajuan. Hubungi kami untuk rombongan lebih besar.',
            'peserta.gte' => 'Jumlah tamu tidak boleh lebih sedikit dari jumlah kamar.',
        ], ['catatan' => 'catatan', 'kegiatan' => 'nama kegiatan']);

        // Penangkal bot dan batas percobaan per nomor WhatsApp dan per IP (galat di dekat tombol Kirim)
        Jebakan::dariPermintaan($request, 'pengajuan-instansi');
        BatasPublik::periksa('pengajuan-instansi', $data['phone']);

        // PIC = pelanggan milik akun yang masuk (dibuat dari isian bila akun belum punya data pelanggan)
        $staf = null;
        $pic = Pelanggan::dariIsian($data, $request->user());
        // Hanya nama yang normalisasinya sama persis ("PT. Vale Indonesia" = "PT Vale Indonesia Tbk") yang ditautkan otomatis.
        // Selain itu nama tulisan pemohon dicatat dan Manager yang memutuskan; daftar instansi tidak pernah ditampilkan ke tamu.
        $instansi = NamaInstansi::sama($data['instansi']);
        // Tanpa kolom baru: jumlah peserta disimpan sebagai baris pertama catatan (Reservation::pesertaInstansi)
        // Data kantor untuk verifikasi Manager (telepon ke nomor kantor resmi) dan pembuatan instansi baru
        $lain = $instansi && $pic->institution_id && (int) $pic->institution_id !== (int) $instansi->id ? $pic->institution : null;
        $catatan = collect([
            'Jumlah peserta: '.(int) $data['peserta'].' orang',
            $instansi ? null : 'Instansi: '.$data['instansi'],
            'Alamat instansi: '.$data['alamat_instansi'],
            'Telepon kantor: '.$data['telepon_instansi'],
            filled($data['email_instansi'] ?? null) ? 'Email kantor: '.$data['email_instansi'] : null,
            // PIC terhubung ke instansi lain: hubungan lama tidak dipindah diam-diam, Manager yang mengecek
            $lain ? 'Perlu dicek: PIC terhubung ke instansi lain ('.$lain->name.')' : null,
            $data['catatan'] ?? null,
        ])->filter()->join("\n");
        // PIC belum terhubung ke instansi mana pun: dihubungkan ke instansi pengajuan yang sudah terdaftar
        if ($instansi && $pic->institution_id === null) {
            $pic->update(['institution_id' => $instansi->id]);
        }
        $surat = $request->file('surat');

        $buat = function () use ($reservasi, $notifikasi, $pic, $instansi, $data, $catatan, $staf, $surat) {
            $r = $reservasi->ajukanInstansi($pic, $instansi, CarbonImmutable::parse($data['masuk']), CarbonImmutable::parse($data['keluar']),
                (int) $data['jumlah'], $data['kegiatan'] ?? null, $catatan ?: null, $staf, ikutInstansiNarahubung: false);
            if ($surat) {
                SuratInstansi::simpan($r->request, $surat);
            }
            session()->forget(self::SESI_DRAF);
            $notifikasi->dibuat($r);
            // Perangkat yang mengajukan: nomor narahubung baru diketik, jadi Kelola pengajuan tidak meminta konfirmasi lagi
            AksesReservasi::tandaiHp($r);
            // BPMN 4.2.1: Manager diberi tahu pengajuan baru
            app(NotifikasiManager::class)->pengajuanInstansi($r);
            session()->flash('status', 'Pengajuan terkirim dengan kode '.$r->reservation_code.'. Kode juga dikirim ke WhatsApp penanggung jawab.');

            return ['kode' => $r->reservation_code, 'url' => $r->urlStatus()];
        };
        // Token sekali pakai dari formulir (x-token-sekali): kiriman kedua diarahkan ke pengajuan yang sudah dibuat
        $token = $request->string('_sekali')->toString();
        $hasil = $token !== '' ? TokenSekali::jalankan($token, 60, $buat) : $buat();

        return redirect($hasil['url']);
    }
}
