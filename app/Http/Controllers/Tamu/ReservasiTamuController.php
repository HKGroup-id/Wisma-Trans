<?php

namespace App\Http\Controllers\Tamu;

use App\Http\Controllers\Controller;
use App\Livewire\Tamu\UbahReservasi;
use App\Mail\RingkasanReservasi;
use App\Models\Reservation;
use App\Rules\EmailWajar;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PengembalianDana;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Realtime\StatusTamu;
use App\Services\Reservasi\BuktiInstansi;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\PesanBagikan;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\RincianPembatalan;
use App\Services\Reservasi\SisaTagihanTamu;
use App\Support\IzinCekPesanan;
use App\Support\Pelanggan;
use App\Support\PencarianInap;
use App\Support\PesananPerangkat;
use App\Support\TokenAkses;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

/**
 * Halaman reservasi untuk tamu (tautan dari WhatsApp/email, halaman Cek pesanan, atau Pesanan saya):
 * status, pembayaran uang muka lewat Midtrans, pembatalan, dan ubah tanggal.
 * Dibuka dengan token akses di tautan, atau oleh akun pemilik reservasi. Dari Cek Pesanan halaman ini tampil
 * LIHAT SAJA (lihat(), izin di session lewat IzinCekPesanan): bayar dan cek status boleh, batal dan ubah tanggal tidak.
 * Tautan bagikan (bagikan(), URL bertanda tangan tanpa token) untuk orang lain: baca saja, tanpa bayar, kode, dan nota.
 */
class ReservasiTamuController extends Controller
{
    public const EMAIL_PER_JAM = 5;

    public const EMAIL_PER_HARI = 20;

    public function __construct(private PembayaranMidtrans $midtrans, private ReservasiService $reservasi, private SisaTagihanTamu $sisaTagihan) {}

    public function show(Request $request, string $kode): View
    {
        return $this->tampilkan($this->segarkan($this->dariTautan($request, $kode)), false);
    }

    /** Halaman hanya-lihat dari Cek Pesanan; pemanggil (CekPesananLihatController) sudah memeriksa izin session. */
    public function lihat(Reservation $r): View
    {
        return $this->tampilkan($this->segarkan($r), true);
    }

    /** Tautan bagikan dari pemesan (middleware signed sudah memeriksa tanda tangan URL). */
    public function bagikan(string $kode): View
    {
        $r = Reservation::where('reservation_code', strtoupper($kode))->firstOrFail();

        return $this->tampilkan($this->segarkan($r), true, dibagikan: true);
    }

    /**
     * $hanyaLihat: token tidak dikirim ke tampilan sama sekali dan aksi yang mengubah reservasi disembunyikan.
     * $dibagikan: dibuka orang lain lewat tautan bagikan; pembayaran dan nota juga disembunyikan.
     */
    private function tampilkan(Reservation $r, bool $hanyaLihat, bool $dibagikan = false): View
    {
        // Tamu tanpa akun: masuk ke tab "Pesanan terakhir" di Cek Pesanan (lihat saja tanpa token).
        // Penerima tautan bagikan bukan pemesan, jadi reservasinya tidak dicatat di perangkatnya.
        if (! $dibagikan) {
            PesananPerangkat::reservasi($r, $hanyaLihat);
        }

        return view('tamu.reservasi-status', [
            'r' => $r,
            'title' => 'Reservasi '.$r->reservation_code,
            'hanyaLihat' => $hanyaLihat,
            'dibagikan' => $dibagikan,
            // Tautan bagikan tidak memuat token akses. Hanya ditawarkan ke pemesan (token atau akun) selama reservasi masih
            // berjalan; tidak ke mode lihat dari Cek Pesanan (izin sementara di session) dan tidak ke penerima tautan.
            'urlBagikan' => $urlBagikan = ! $hanyaLihat && in_array($r->status, ['pending_payment', 'waiting_approval', 'confirmed', 'checked_in'], true)
                ? URL::signedRoute('reservasi.lihat', ['kode' => $r->reservation_code]) : null,
            // Isi pesan menu Bagikan: versi WhatsApp dan teks biasa (tanpa token dan tautan layanan)
            'pesanBagikan' => $urlBagikan ? PesanBagikan::susun($r, $urlBagikan) : null,
            'tagihan' => ! $dibagikan && $r->status === 'pending_payment' ? $this->midtrans->tagihanAktif($r) : null,
            // Selama menginap tamu melihat tagihan berjalan, termasuk layanan yang ditagihkan ke kamar
            'folio' => $r->status === 'checked_in' ? app(FolioService::class)->rincian($r) : null,
            // Kartu Sisa tagihan (informasi; dilunasi saat check-out di resepsionis), tidak untuk tautan bagikan
            'sisaTagihan' => ! $dibagikan ? $this->sisaTagihan->kartu($r) : null,
            // Nota periode menginap panjang instansi yang sudah terbit (periode, total, status, jatuh tempo)
            'periode' => ! $dibagikan && $r->institution_id ? app(FolioService::class)->daftarPeriode($r) : collect(),
            'token' => $hanyaLihat ? null : $r->access_token,
            // Kotak Ubah tanggal tampil selama belum check-in; formulirnya hanya bila tamu masih boleh mengubah sendiri
            'bolehUbah' => $bolehUbah = ($ubahDasar = $r->status === 'confirmed' && $r->kamarBerlaku()->every(fn ($k) => $k->status === 'booked')) && ! $hanyaLihat,
            'ubahSendiri' => $bolehUbah && $this->reservasi->tamuBolehUbahTanggal($r),
            'bolehBatal' => ! $hanyaLihat && $this->bolehBatal($r),
            // Lihat saja dari Cek Pesanan: kartu Ubah tanggal dan Batalkan tetap tampil, aksinya diganti petunjuk tautan kelola
            'lihatUbah' => $hanyaLihat && ! $dibagikan && $ubahDasar,
            'lihatBatal' => $hanyaLihat && ! $dibagikan && $this->bolehBatal($r),
            'pengembalian' => $this->reservasi->pengembalian($r),
            // Nota bisa diunduh setelah ada pembayaran yang diterima
            'urlNota' => ! $dibagikan && $r->stayInvoice && $r->stayInvoice->status !== 'cancelled' && (float) $r->stayInvoice->paid_amount > 0
                ? app(NotaPdf::class)->tautan($r->stayInvoice) : null,
            // Dibatalkan, ditolak, atau tamu tidak datang: alasan, pembatal, pengembalian uang muka, dan bukti pembatalan (nota bercap)
            'pembatalan' => $batal = RincianPembatalan::berlaku($r) ? RincianPembatalan::untuk($r, ! $dibagikan) : null,
            'urlBuktiBatal' => $batal && ! $dibagikan && $r->stayInvoice && RincianPembatalan::adaBukti($r->stayInvoice)
                ? app(NotaPdf::class)->tautan($r->stayInvoice) : null,
            'urlPesanLagi' => $batal ? self::urlPesanLagi($r, ! $hanyaLihat && ! $dibagikan) : null,
            // Pengembalian dana (otomatis Midtrans, menunggu rekening, menunggu transfer, atau selesai)
            'kembaliDana' => ! $dibagikan ? PengembalianDana::status($r) : null,
            // Reservasi instansi yang disetujui: kode bukti untuk disebutkan di resepsionis, dan PDF-nya.
            // Kode bukti = token akses, jadi tidak tampil di mode lihat saja.
            'bukti' => ! $hanyaLihat && BuktiInstansi::berlaku($r) ? ['url' => app(BuktiInstansi::class)->tautan($r)] : null,
        ]);
    }

    /**
     * "Pesan lagi": halaman kamar dengan tanggal dan susunan tamu yang sama; tanggal tidak ikut bila sudah lewat.
     * Pengajuan instansi kembali ke formulir pengajuan; bila dibuka pemesan sendiri (tautan bertoken), nama instansi dan
     * data narahubung pengajuan sebelumnya ikut sebagai parameter query untuk mengisi formulir (tidak disimpan).
     */
    private static function urlPesanLagi(Reservation $r, bool $pemesan = false): string
    {
        if ($r->request !== null) {
            $r->loadMissing('customer', 'institution');

            return route('instansi', $pemesan ? array_filter([
                'instansi' => $r->institution?->name ?? $r->instansiTulis(),
                'nama' => $r->customer?->full_name,
                'hp' => $r->customer?->phone,
                'email' => $r->customer?->email,
            ]) : []);
        }
        $masuk = $r->masuk();
        $tanggal = $masuk && $masuk->gte(today()) ? ['masuk' => $masuk->toDateString(), 'keluar' => $r->keluar()?->toDateString()] : [];

        return route('kamar', array_filter([...$tanggal, 'tamu' => PencarianInap::teks($r->pembagianTamuAngka() ?: PencarianInap::BAWAAN)]));
    }

    /** Buat tagihan uang muka (nomor virtual account atau QRIS) untuk metode yang dipilih tamu. */
    public function bayar(Request $request, string $kode): JsonResponse
    {
        $r = $this->dariTautan($request, $kode, izinLihat: true);
        $metode = $request->validate(['metode' => PembayaranMidtrans::aturan()], [
            'metode.required' => 'Pilih metode pembayaran.',
            'metode.in' => PembayaranMidtrans::PESAN_NONAKTIF,
        ])['metode'];
        $r = $this->segarkan($r);

        if ($r->status !== 'pending_payment') {
            return response()->json(['pesan' => $r->status === 'cancelled'
                ? 'Batas waktu bayar uang muka sudah lewat dan reservasi dibatalkan.'
                : 'Uang muka reservasi ini sudah dibayar.'], 409);
        }
        if (! PembayaranMidtrans::siap()) {
            return response()->json(['pesan' => 'Pembayaran online belum tersedia. Hubungi resepsionis.'], 503);
        }

        try {
            return response()->json(['tagihan' => $this->midtrans->buatTagihan($r, $metode)]);
        } catch (Throwable $e) {
            Log::error('Tagihan uang muka Midtrans gagal dibuat', ['reservasi' => $r->reservation_code, 'metode' => $metode, 'pesan' => $e->getMessage()]);

            return response()->json(['pesan' => PembayaranMidtrans::nama($metode).' sedang tidak dapat dipakai. Coba lagi atau pilih metode lain.'], 502);
        }
    }

    /** Dipanggil berkala oleh halaman reservasi selama tamu menyelesaikan pembayaran. */
    /** Versi ringan untuk pemantau status (resources/js/pantau-status.js); tanpa Midtrans, tanpa memuat relasi. */
    public function versi(Request $request, string $kode): JsonResponse
    {
        return response()->json(StatusTamu::reservasi($this->dariTautan($request, $kode, izinLihat: true)))->header('Cache-Control', 'no-store');
    }

    public function cek(Request $request, string $kode): JsonResponse
    {
        // Ringan untuk polling: tanpa memuat relasi; Midtrans hanya ditanya selama uang muka belum dibayar
        $r = $this->dariTautan($request, $kode, izinLihat: true);
        if ($r->status === 'pending_payment') {
            $this->midtrans->sinkronkan($r);
            $r->refresh();
            $this->reservasi->batalkanBilaKedaluwarsa($r);
        }

        return response()->json(['dibayar' => $r->status !== 'pending_payment' && $r->status !== 'cancelled', 'batal' => $r->status === 'cancelled']);
    }

    /**
     * Menu Bagikan › Email: ringkasan reservasi (dengan tautan lihat) dikirim ke email penerima. Hanya pemesan
     * (token atau akun), hanya bila terkonfirmasi atau sedang menginap (PesanBagikan::bolehEmail),
     * paling banyak EMAIL_PER_JAM per jam dan EMAIL_PER_HARI per hari per reservasi.
     */
    public function kirimEmail(Request $request, string $kode): JsonResponse
    {
        $r = $this->dariTautan($request, $kode);
        $email = Str::lower(trim((string) $request->validate(['email' => ['required', 'string', 'max:150', new EmailWajar]],
            ['email.required' => 'Isi email penerima.'])['email']));
        if (! PesanBagikan::bolehEmail($r)) {
            return response()->json(['pesan' => 'Ringkasan hanya bisa dikirim selama reservasi terkonfirmasi atau sedang menginap.'], 422);
        }
        $jam = 'email-reservasi-jam:'.$r->id;
        $hari = 'email-reservasi-hari:'.$r->id;
        if (RateLimiter::tooManyAttempts($jam, self::EMAIL_PER_JAM) || RateLimiter::tooManyAttempts($hari, self::EMAIL_PER_HARI)) {
            return response()->json(['pesan' => 'Terlalu banyak email dikirim. Coba lagi nanti.'], 429);
        }
        $url = URL::signedRoute('reservasi.lihat', ['kode' => $r->reservation_code]);
        // Dikirim langsung (tidak lewat defer): tamu perlu tahu berhasil atau tidaknya
        try {
            Mail::to($email)->send(RingkasanReservasi::bagikan($r, $url));
        } catch (Throwable $e) {
            // Gagal kirim tidak dihitung ke batas per jam/per hari
            Log::warning('Email Bagikan reservasi gagal dikirim', ['reservasi' => $r->reservation_code, 'email' => self::samarkan($email), 'pesan' => $e->getMessage()]);

            return response()->json(['pesan' => 'Email gagal dikirim. Coba lagi beberapa saat lagi.'], 502);
        }
        RateLimiter::hit($jam, 3600);
        RateLimiter::hit($hari, 86400);
        NotifikasiReservasi::catatTerkirim('Bagikan', $r, $email);
        $this->reservasi->catat($r, $r->status, null, 'Ringkasan reservasi dibagikan ke '.self::samarkan($email));

        return response()->json(['pesan' => "Email terkirim ke {$email}"]);
    }

    /** "rahmat@gmail.com" menjadi "ra***@gmail.com" untuk riwayat. */
    public static function samarkan(string $email): string
    {
        return Pelanggan::samarkanEmail($email);
    }

    public function batal(Request $request, string $kode): RedirectResponse
    {
        $r = $this->segarkan($this->dariTautan($request, $kode));
        $alasan = trim($request->validate(['alasan' => ['required', 'string', 'max:200']],
            ['alasan.required' => 'Isi alasan pembatalan.', 'alasan.max' => 'Alasan pembatalan maksimal 200 karakter.'])['alasan']);

        if (! $this->bolehBatal($r)) {
            return back()->with('error', 'Reservasi ini tidak bisa dibatalkan online. Hubungi resepsionis.');
        }

        $this->reservasi->batalkan($r, "Dibatalkan tamu: {$alasan}", null);
        $this->midtrans->akhiriTagihan($r);

        // Rincian pengembalian tampil di kotak status dan kartu Pengembalian uang muka (RincianPembatalan)
        return redirect($r->urlStatus())->with('status', 'Reservasi dibatalkan.');
    }

    /**
     * Rekening tujuan pengembalian uang muka dari tamu (pemesan dengan token). Bisa diubah selama belum dikembalikan;
     * Manager dan Front Office diberi tahu agar dana ditransfer.
     */
    public function rekening(Request $request, string $kode): RedirectResponse
    {
        $r = $this->dariTautan($request, $kode);
        // Spasi, titik, dan tanda hubung dari nomor yang disalin dari m-banking diabaikan
        $request->merge(['nomor_rekening' => preg_replace('/[\s.\-]/', '', (string) $request->input('nomor_rekening'))]);
        $data = $request->validate([
            'bank' => ['required', Rule::in(PengembalianDana::BANK)],
            'nomor_rekening' => ['required', 'regex:/^\d{6,20}$/'],
            'nama_rekening' => ['required', 'string', 'min:3', 'max:60', "regex:/^[\pL\s.,'-]+$/u"],
        ], [
            'bank.*' => 'Pilih bank tujuan.',
            'nomor_rekening.required' => 'Isi nomor rekening.',
            'nomor_rekening.regex' => 'Nomor rekening hanya angka, 6–20 digit.',
            'nama_rekening.required' => 'Isi nama pemilik rekening.',
            'nama_rekening.min' => 'Minimal 3 huruf.',
            'nama_rekening.max' => 'Maksimal 60 karakter.',
            'nama_rekening.regex' => 'Nama hanya boleh berisi huruf.',
        ]);
        if (! PengembalianDana::menungguRekening($r)) {
            return redirect($r->urlStatus())->with('error', 'Pengembalian dana ini sudah diproses.');
        }
        app(PengembalianDana::class)->simpanRekening($r, $data['bank'],
            $data['nomor_rekening'], preg_replace('/\s+/', ' ', trim($data['nama_rekening'])));

        return redirect($r->urlStatus())->with('status', 'Data rekening diterima.');
    }

    public function ubahTanggal(Request $request, string $kode): RedirectResponse
    {
        $r = $this->dariTautan($request, $kode);
        $data = $request->validate([
            'masuk' => ['required', 'date_format:Y-m-d'],
            'keluar' => ['required', 'date_format:Y-m-d'],
        ], ['*.required' => 'Pilih tanggal check-in dan check-out.', '*.date_format' => 'Tanggal tidak valid.']);

        // Tamu hanya mengubah tanggal (BPMN 4.2.2); tipe kamar dan jumlah tamu lewat Front Office
        $rincian = $this->reservasi->ubahReservasi($r, CarbonImmutable::parse($data['masuk']), CarbonImmutable::parse($data['keluar']), [], null);
        $r = $r->fresh();
        app(NotifikasiReservasi::class)->reservasiDiubah($r, $rincian);

        return redirect($r->urlStatus())->with('status', UbahReservasi::pesanBerhasil($r));
    }

    /**
     * Tamu boleh membatalkan sendiri: sebelum uang muka dibayar, saat pengajuan instansi menunggu, atau selama belum check-in.
     * Lewat batas pembatalan (ReservasiService::batasPembatalan) uang mukanya tidak dikembalikan.
     */
    private function bolehBatal(Reservation $r): bool
    {
        return match ($r->status) {
            'pending_payment', 'waiting_approval' => true,
            'confirmed' => $r->kamarBerlaku()->every(fn ($k) => $k->status === 'booked'),
            default => false,
        };
    }

    /** Status pembayaran terbaru dari Midtrans, lalu batalkan bila batas bayar sudah lewat. */
    private function segarkan(Reservation $r): Reservation
    {
        if ($r->status === 'pending_payment') {
            $this->midtrans->sinkronkan($r);
            $r->refresh();
            $this->reservasi->batalkanBilaKedaluwarsa($r);
        }

        return $r->fresh(['rooms.roomType', 'rooms.room', 'stayInvoice.items', 'stayInvoice.payments', 'customer', 'institution', 'request', 'logs']);
    }

    /**
     * Token di tautan atau akun pemilik. $izinLihat: izin lihat saja dari Cek Pesanan juga diterima; hanya untuk bayar
     * dan cek status, TIDAK untuk batal dan ubah tanggal.
     */
    private function dariTautan(Request $request, string $kode, bool $izinLihat = false): Reservation
    {
        $r = Reservation::where('reservation_code', strtoupper($kode))->first();
        $token = TokenAkses::rapikan((string) $request->input('t'));
        $pemilik = $r && $request->user() && $r->customer?->user_id === $request->user()->id;
        $lihat = $izinLihat && $r && IzinCekPesanan::berlaku('reservasi', $r->reservation_code);
        abort_unless($r && $r->access_token && ($pemilik || $lihat || ($token !== '' && hash_equals($r->access_token, $token))), 404);

        return $r;
    }
}
