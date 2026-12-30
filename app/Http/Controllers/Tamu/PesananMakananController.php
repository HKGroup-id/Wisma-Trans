<?php

namespace App\Http\Controllers\Tamu;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Rules\EmailWajar;
use App\Rules\NomorHp;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Layanan\JadwalResto;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Realtime\StatusTamu;
use App\Services\Reservasi\AksesReservasi;
use App\Support\BatasPublik;
use App\Support\IzinCekPesanan;
use App\Support\Jebakan;
use App\Support\KunciAksi;
use App\Support\Nomor;
use App\Support\Pelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use App\Support\TokenSekali;
use App\Support\WajibMasukBayar;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Pesan makanan online dari halaman Resto: ambil di tempat atau makan di tempat,
 * dibayar lewat Midtrans sebelum diproses dapur. Tidak wajib masuk akun.
 */
class PesananMakananController extends Controller
{
    public function __construct(private PembayaranMidtrans $midtrans) {}

    /**
     * Pesanan dari halaman Resto. Tamu luar: nama dan WhatsApp, selalu bayar di muka lewat Midtrans.
     * Tamu reservasi (AksesReservasi: tautan bertoken di session atau akun pemilik): kamar dipilih dari reservasinya dan
     * diperiksa ulang di server; pra-pesan saat terkonfirmasi (selalu terjadwal), pesanan biasa saat check-in. Masuk
     * tagihan kamar (langsung masuk dapur, tanpa nota) atau bayar sekarang lewat Midtrans.
     */
    public function store(Request $request): JsonResponse
    {
        // Token sekali pakai dari halaman Resto: kiriman kedua (ketuk ganda, koneksi lambat) ke pesanan yang sudah dibuat
        $token = $request->string('_sekali')->toString();
        if ($token === '') {
            return $this->buatPesanan($request);
        }
        if ($ada = TokenSekali::hasil($token)) {
            return response()->json(['status_url' => $ada['url']]);
        }
        try {
            return KunciAksi::jalankan('sekali:'.$token, 60, function () use ($request, $token) {
                if ($ada = TokenSekali::hasil($token)) {
                    return response()->json(['status_url' => $ada['url']]);
                }
                $res = $this->buatPesanan($request);
                if ($url = $res->getData(true)['status_url'] ?? null) {
                    TokenSekali::selesai($token, '', $url);
                }

                return $res;
            });
        } catch (ValidationException $e) {
            // Hanya galat kunci yang dijawab di sini; galat isian tetap dijawab Laravel seperti biasa
            if (array_keys($e->errors()) === ['aksi']) {
                return response()->json(['pesan' => KunciAksi::PESAN], 409);
            }
            throw $e;
        }
    }

    private function buatPesanan(Request $request): JsonResponse
    {
        // Tautan bertoken yang dikirim bersama pesanan (?reservasi=&t=): dicocokkan seperti di halaman Resto
        $akses = app(AksesReservasi::class);
        if ($request->filled('reservasi')) {
            try {
                $akses->buka(AksesReservasi::teks($request->input('reservasi')), AksesReservasi::teks($request->input('t')), $request->user(), (string) $request->ip());
            } catch (ValidationException $e) {
                $pesan = collect($e->errors())->flatten()->first();

                return response()->json(['pesan' => $pesan, 'errors' => ['kamar' => [$pesan]]], $e->status === 429 ? 429 : 422);
            }
        }
        // Jangan percaya peramban: kamar harus milik reservasi di session atau akun ini, dan statusnya masih berhak
        $baris = $request->filled('reservation_room_id') ? $akses->baris($request->user(), (int) $request->input('reservation_room_id')) : null;
        if ($request->filled('reservation_room_id') && ! $baris) {
            // Lewat token tetapi nomor WhatsApp pemesan belum dikonfirmasi
            $sesi = $akses->reservasi();
            $dipilih = $sesi?->rooms->firstWhere('id', (int) $request->input('reservation_room_id'));
            if ($dipilih && AksesReservasi::barisBerlaku($sesi, $dipilih) && $akses->perluVerifikasiHp($sesi, $request->user())) {
                return response()->json(['pesan' => AksesReservasi::PERLU_HP, 'errors' => ['hp' => [AksesReservasi::PERLU_HP]]], 422);
            }

            return response()->json(['pesan' => AksesReservasi::TIDAK_BOLEH, 'errors' => ['kamar' => [AksesReservasi::TIDAK_BOLEH]]], 422);
        }
        // Sebelum check-in hanya pra-pesan (terjadwal)
        $praPesan = $baris && AksesReservasi::tahap($baris->reservation) === 'prapesan';
        $menginap = $request->filled('reservation_room_id');
        $tagihKamar = $menginap && $request->input('tagih', 'kamar') === 'kamar';
        // Bayar sekarang (tamu luar, atau tamu menginap yang tidak menagihkan ke kamar): wajib masuk dengan akun tamu.
        // Tagih ke kamar tetap tanpa akun.
        if (! $tagihKamar && ($tolak = WajibMasukBayar::tolakJson($baris?->reservation->customer, route('menu', ['lanjut' => 1])))) {
            return $tolak;
        }
        if (! $tagihKamar && ! PembayaranMidtrans::siap()) {
            return response()->json(['pesan' => 'Pembayaran online belum tersedia. Silakan pesan langsung di restoran.'], 503);
        }

        if (! $menginap) {
            $request->merge([
                'name' => PersonName::normalize((string) $request->input('name')),
                'phone' => Phone::normalizeInput((string) $request->input('phone')),
                'email' => filled($request->input('email')) ? Str::lower(trim((string) $request->input('email'))) : null,
            ]);
        }
        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:20'],
            'items.*.note' => ['nullable', 'string', 'max:150'],
            'name' => [$menginap ? 'nullable' : 'required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'phone' => [$menginap ? 'nullable' : 'required', $menginap ? 'string' : new NomorHp],
            'email' => [$menginap ? 'nullable' : 'required', 'max:150', new EmailWajar],
            // Antar ke kamar hanya untuk tamu menginap
            'serving_type' => ['required', Rule::in($menginap ? ['room_service', 'dine_in', 'take_away'] : ['take_away', 'dine_in'])],
            'note' => ['nullable', 'string', 'max:255'],
            // Nomor meja (makan di tempat), disimpan di awal catatan pesanan: "Meja 5 · catatan"
            'meja' => ['nullable', 'string', 'max:'.ServiceOrder::MAKS_MEJA],
            // Bayar di gerai tidak ditawarkan untuk makanan (batas bayar 15–60 menit)
            'metode' => PembayaranMidtrans::aturan(! $tagihKamar, PembayaranMidtrans::kecualiMakanan()),
            'reservation_room_id' => ['nullable', 'integer'],
            'tagih' => ['nullable', Rule::in(['kamar', 'sekarang'])],
            // Pesan nanti: waktu disiapkan (slot 30 menit, JadwalResto); pra-pesan selalu terjadwal
            'jadwal' => [$praPesan ? 'required' : 'nullable', 'date_format:Y-m-d H:i'],
        ], [
            'jadwal.required' => 'Pilih waktu pesanan disiapkan.',
            'jadwal.date_format' => 'Pilih tanggal dan jam dari daftar.',
            'items.required' => 'Keranjang masih kosong.',
            'items.min' => 'Keranjang masih kosong.',
            'items.*.qty.max' => 'Maksimal 20 porsi per menu.',
            'items.*.note.max' => 'Catatan per menu maksimal 150 karakter.',
            'name.min' => 'Minimal 3 huruf.',
            'name.regex' => PersonName::MESSAGE,
            'email.required' => 'Wajib diisi.',
            'serving_type.required' => 'Pilih cara menikmati.',
            'serving_type.in' => 'Antar ke kamar hanya untuk tamu yang sedang menginap.',
            'meja.max' => 'Nomor meja maksimal '.ServiceOrder::MAKS_MEJA.' karakter.',
            'metode.required' => 'Pilih metode pembayaran.',
            'metode.in' => PembayaranMidtrans::PESAN_NONAKTIF,
        ]);

        // Tamu luar: penangkal bot (waktu isi minimal dari _mulai) dan batas percobaan per nomor WhatsApp dan per IP
        if (! $menginap) {
            try {
                Jebakan::dariPermintaan($request, 'pesan-makanan');
                BatasPublik::periksa('pesan-makanan', $data['phone']);
            } catch (ValidationException $e) {
                $pesan = collect($e->errors())->flatten()->first();

                return response()->json(['pesan' => $pesan, 'errors' => ['aksi' => [$pesan]]], $pesan === Jebakan::PESAN ? 422 : 429);
            }
        }

        // Pesan nanti: slot jam operasional, paling cepat 60 menit, paling lama 7 hari; tamu menginap tidak melewati
        // jam check-out, pra-pesan antara jam check-in hari kedatangan dan jam check-out
        $jadwal = filled($data['jadwal'] ?? null) ? CarbonImmutable::createFromFormat('Y-m-d H:i', $data['jadwal']) : null;
        if ($jadwal && ($galat = JadwalResto::galat($jadwal, $baris?->reservation))) {
            return response()->json(['pesan' => $galat, 'errors' => ['jadwal' => [$galat]]], 422);
        }

        // Harga selalu diambil dari basis data, bukan dari peramban
        $menu = Service::whereIn('id', collect($data['items'])->pluck('id'))
            ->menuKafe()->whereNotNull('price')->get()
            ->reject(fn (Service $s) => $s->habis())->keyBy('id');
        $hilang = collect($data['items'])->reject(fn ($i) => $menu->has($i['id']));
        if ($hilang->isNotEmpty()) {
            $nama = Service::whereIn('id', $hilang->pluck('id'))->pluck('name')->join(', ');

            return response()->json([
                'pesan' => ($nama !== '' ? $nama.' sudah tidak tersedia.' : 'Sebagian menu di keranjang sudah tidak tersedia.').' Muat ulang halaman lalu periksa keranjang Anda.',
                'hapus' => $hilang->pluck('id')->values(),
            ], 422);
        }

        try {
            $order = DB::transaction(function () use ($data, $menu, $request, $baris, $tagihKamar, $praPesan, $jadwal) {
                // Periksa ulang dengan kunci: check-out (atau pembatalan reservasi untuk pra-pesan) yang berjalan bersamaan
                // tidak boleh melewatkan pesanan ini
                $baris = $baris ? AksesReservasi::kunci($baris->id, $praPesan ? 'prapesan' : 'menginap') : null;
                $waktu = $jadwal ?? now();
                $customer = $baris ? $baris->reservation->customer : Pelanggan::dariIsian($data, $request->user());
                $total = collect($data['items'])->sum(fn ($i) => $menu[$i['id']]->price * $i['qty']);

                // Masuk tagihan kamar: tanpa nota sendiri, ditagih bersama nota kamar saat check-out
                $invoice = $tagihKamar ? null : Invoice::create([
                    'invoice_number' => Nomor::nota(),
                    'invoice_type' => 'service',
                    'customer_id' => $customer->id,
                    'payment_term' => 'immediate',
                    'issue_date' => now()->toDateString(),
                    'subtotal' => $total,
                    'total_amount' => $total,
                    'paid_amount' => 0,
                    'status' => 'issued',
                    'note' => 'Pesanan makanan online',
                ]);

                $order = ServiceOrder::create([
                    'order_code' => Nomor::pesanan(),
                    'access_token' => ServiceOrder::tokenBaru(),
                    'order_type' => $baris ? 'in_house' : 'outside_guest',
                    'customer_id' => $customer->id,
                    'reservation_room_id' => $baris?->id,
                    'serving_type' => $data['serving_type'],
                    'invoice_id' => $invoice?->id,
                    'payment_mode' => $tagihKamar ? 'charge_to_room' : 'pay_now',
                    'order_date' => $waktu,
                    'status' => 'pending',
                    'note' => ServiceOrder::catatanDenganMeja($data['meja'] ?? null, $data['note'] ?? null, $data['serving_type']),
                ]);

                foreach ($data['items'] as $i) {
                    $m = $menu[$i['id']];
                    // Catatan per menu untuk dapur, misalnya "tidak pedas"
                    $catatan = trim((string) ($i['note'] ?? ''));
                    $order->items()->create([
                        'service_id' => $m->id, 'quantity' => $i['qty'], 'unit_price' => $m->price, 'subtotal' => $m->price * $i['qty'],
                        'note' => $catatan === '' ? null : $catatan,
                    ]);
                    $invoice?->items()->create([
                        'item_type' => 'fnb', 'description' => Str::limit($m->name, 150, ''), 'service_date' => $waktu->toDateString(),
                        'quantity' => $i['qty'], 'unit_price' => $m->price, 'subtotal' => $m->price * $i['qty'],
                    ]);
                }

                return $order;
            });
        } catch (ValidationException $e) {
            if (! $baris || ! isset($e->errors()['kamar'])) {
                throw $e;
            }

            // Status reservasi berubah sejak halaman dibuka (check-out, check-in, atau batal)
            $pesan = AksesReservasi::TIDAK_BOLEH;

            return response()->json(['pesan' => $pesan, 'errors' => ['kamar' => [$pesan]]], 422);
        }

        // Pesan nanti: kabar waktu disiapkan lewat WhatsApp
        if ($jadwal) {
            app(NotifikasiLayanan::class)->terjadwal($order);
        }

        if ($tagihKamar) {
            return response()->json(['status_url' => $order->urlStatus()]);
        }

        // Nomor VA atau QRIS dibuat sekarang, jadi halaman pesanan langsung menampilkannya
        try {
            $this->midtrans->buatTagihan($order, $data['metode']);
        } catch (Throwable $e) {
            Log::error('Tagihan Midtrans gagal dibuat', ['pesanan' => $order->order_code, 'metode' => $data['metode'], 'pesan' => $e->getMessage()]);

            // Pesanan tetap tersimpan; tamu memilih metode lagi di halaman pesanan
            return response()->json([
                'pesan' => 'Pesanan tersimpan, tetapi '.PembayaranMidtrans::nama($data['metode']).' sedang tidak dapat dipakai. Pilih metode lain di halaman pesanan.',
                'status_url' => $order->urlStatus(),
            ], 502);
        }

        return response()->json(['status_url' => $order->urlStatus()]);
    }

    public function show(Request $request, string $kode): View|RedirectResponse
    {
        $order = $this->pesananDariTautan($request, $kode);
        // Laundry punya halaman status sendiri
        if ($order->jenisLayanan() === 'laundry') {
            return redirect($order->urlStatus());
        }

        return $this->tampilkan($order, false);
    }

    /** Halaman hanya-lihat dari Cek Pesanan; pemanggil (CekPesananLihatController) sudah memeriksa izin session. */
    public function lihat(ServiceOrder $order): View
    {
        return $this->tampilkan($order, true);
    }

    private function tampilkan(ServiceOrder $order, bool $hanyaLihat): View
    {
        $this->midtrans->sinkronkan($order);
        $order = $order->fresh(['items.service', 'invoice.payments', 'customer', 'reservationRoom.room'])->batalkanBilaKedaluwarsa();

        return view('tamu.pesanan-status', [
            'order' => $order,
            'title' => 'Pesanan '.$order->order_code,
            'hanyaLihat' => $hanyaLihat,
            'tagihan' => $order->sudahDibayar() || $order->status === 'cancelled' ? null : $this->midtrans->tagihanAktif($order),
        ]);
    }

    /** Buat tagihan (nomor virtual account atau QRIS) untuk metode yang dipilih tamu. */
    public function bayar(Request $request, string $kode): JsonResponse
    {
        $order = $this->pesananDariTautan($request, $kode, izinLihat: true);
        if ($tolak = WajibMasukBayar::tolakJson($order->customer, $order->urlStatus())) {
            return $tolak;
        }
        $makanan = $order->jenisLayanan() !== 'laundry';
        $metode = $request->validate(['metode' => PembayaranMidtrans::aturan(true, $makanan ? PembayaranMidtrans::kecualiMakanan() : [])], [
            'metode.required' => 'Pilih metode pembayaran.',
            'metode.in' => PembayaranMidtrans::PESAN_NONAKTIF,
        ])['metode'];
        $this->midtrans->sinkronkan($order);
        $order = $order->fresh('invoice')->batalkanBilaKedaluwarsa();

        if ($order->sudahDibayar()) {
            return response()->json(['pesan' => 'Pesanan ini sudah dibayar.'], 409);
        }
        if (! $order->invoice) {
            return response()->json(['pesan' => 'Tagihan belum ada. Tunggu cucian ditimbang.'], 409);
        }
        // Lewat batas bayar (masih dalam tenggang sebelum dibatalkan): tidak membuat transaksi baru
        if ($order->status === 'cancelled' || ($makanan && $order->batasBayar()->isPast())) {
            return response()->json(['pesan' => 'Waktu pembayaran sudah habis. Silakan pesan ulang dari halaman Resto.'], 409);
        }

        WajibMasukBayar::catatPembayarTanpaAkun($order, $metode);
        try {
            return response()->json(['tagihan' => $this->midtrans->buatTagihan($order, $metode)]);
        } catch (Throwable $e) {
            Log::error('Tagihan Midtrans gagal dibuat', ['pesanan' => $order->order_code, 'metode' => $metode, 'pesan' => $e->getMessage()]);

            return response()->json(['pesan' => PembayaranMidtrans::nama($metode).' sedang tidak dapat dipakai. Coba lagi atau pilih metode lain.'], 502);
        }
    }

    /** Dipanggil berkala oleh halaman pesanan selama tamu menyelesaikan pembayaran. */
    /** Versi ringan pesanan makanan dan laundry untuk pemantau status; tanpa Midtrans. */
    public function versi(Request $request, string $kode): JsonResponse
    {
        return response()->json(StatusTamu::pesanan($this->pesananDariTautan($request, $kode, izinLihat: true)))->header('Cache-Control', 'no-store');
    }

    public function cek(Request $request, string $kode): JsonResponse
    {
        $order = $this->pesananDariTautan($request, $kode, izinLihat: true);
        // Sudah lunas atau batal: dijawab tanpa menanyakan Midtrans
        if (! $order->sudahDibayar() && $order->status !== 'cancelled') {
            $this->midtrans->sinkronkan($order);
            $order = $order->fresh('invoice')->batalkanBilaKedaluwarsa();
        }

        return response()->json(['dibayar' => $order->sudahDibayar(), 'batal' => $order->status === 'cancelled']);
    }

    /** Notifikasi dari server Midtrans. Keaslian diperiksa lewat signature_key. */
    public function notifikasi(Request $request): JsonResponse
    {
        $st = $request->json()->all();
        $tanda = hash('sha512', ($st['order_id'] ?? '').($st['status_code'] ?? '').($st['gross_amount'] ?? '').config('services.midtrans.server_key'));
        if (! hash_equals($tanda, (string) ($st['signature_key'] ?? ''))) {
            return response()->json(['pesan' => 'Tanda tangan tidak valid.'], 403);
        }

        $this->midtrans->terapkan($st);

        return response()->json(['pesan' => 'ok']);
    }

    /** Token di tautan. $izinLihat: izin lihat saja dari Cek Pesanan juga diterima (hanya bayar dan cek status). */
    /** Tamu membatalkan pesanan terjadwal yang ditagihkan ke kamar, paling lambat 60 menit sebelum waktunya (token saja). */
    public function batal(Request $request, string $kode): RedirectResponse
    {
        $order = $this->pesananDariTautan($request, $kode);
        $hasil = KunciAksi::jalankan('batal-pesanan:'.$order->id, 30, function () use ($order) {
            $order = ServiceOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($order->jenisLayanan() !== 'makanan' || ! JadwalResto::bolehBatalTamu($order)) {
                return false;
            }
            // Penanda dan waktunya dibaca halaman status (JadwalResto::waktuBatalTamu)
            $order->update(['status' => 'cancelled', 'note' => JadwalResto::catatanBatalTamu($order->note)]);

            return true;
        });

        return redirect($order->urlStatus())->with($hasil ? 'status' : 'error',
            $hasil ? "Pesanan {$order->order_code} dibatalkan." : 'Pesanan tidak bisa dibatalkan lagi. Hubungi resepsionis untuk perubahan.');
    }

    /** Kunci reservasi pra-pesan: masih terkonfirmasi dan barisnya belum dibatalkan saat pesanan dibuat. */
    private function pesananDariTautan(Request $request, string $kode, bool $izinLihat = false): ServiceOrder
    {
        $order = ServiceOrder::dariKodeUrl($kode);
        $lihat = $izinLihat && $order && IzinCekPesanan::berlaku($order->jenisLayanan(), $order->order_code);
        abort_unless($order && $order->access_token && ($lihat || hash_equals($order->access_token, (string) $request->query('t'))), 404);

        return $order;
    }
}
