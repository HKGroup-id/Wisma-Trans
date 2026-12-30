<?php

namespace App\Livewire\Tamu;

use App\Livewire\Concerns\JebakanBot;
use App\Rules\EmailWajar;
use App\Rules\NomorHp;
use App\Services\Layanan\LaundryService;
use App\Services\Notifikasi\NotifikasiLayanan;
use App\Services\Reservasi\AksesReservasi;
use App\Support\BatasPublik;
use App\Support\InfoLaundry;
use App\Support\Pelanggan;
use App\Support\PersonName;
use App\Support\Phone;
use App\Support\Rapikan;
use App\Support\TokenSekali;
use App\Support\WajibMasukBayar;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Halaman /laundry/pesan: formulir pesan laundry kiloan (harga dan alur di /laundry, InfoLayananController).
 *  - Tamu menginap: token reservasi (isian atau tautan /laundry/pesan?reservasi=&t=, disimpan di session bersama Resto;
 *    AksesReservasi) atau akun pemilik; kamar dipilih dari reservasi yang sedang check-in. Sebelum check-in token diterima
 *    tetapi laundry belum bisa dipesan.
 *  - Tamu luar: nama dan nomor WhatsApp, cucian diantar ke resepsionis.
 */
class PesanLaundry extends Component
{
    use JebakanBot;

    /** Pesan berat di luar batas, sama di browser (perkiraan biaya) dan di server. */
    public const GALAT_BERAT = 'Berat belum benar. Isi angka 0,1 sampai '.LaundryService::MAKS_PERKIRAAN_KG.' kg';

    /** menginap | luar */
    #[Url(except: 'menginap')]
    public string $jenis = 'menginap';

    public string $kamar = '';

    /** Isian "Token reservasi" (tab Tamu menginap), boleh huruf kecil dan dengan/tanpa tanda hubung. */
    public string $token = '';

    /** Isian "Masukkan nomor WhatsApp pemesan" setelah token cocok (AksesReservasi::verifikasiHp). */
    public string $hpPemesan = '';

    /** Kode reservasi terpilih dari daftar reservasi aktif (session atau akun). */
    public string $reservasiKode = '';

    /** kamar | sekarang */
    public string $tagih = 'kamar';

    public string $nama = '';

    public string $hp = '';

    public string $email = '';

    public string $perkiraan = '';

    public string $catatan = '';

    /** Token sekali pakai formulir ini (TokenSekali): kiriman ganda hanya membuat satu pesanan. */
    #[Locked]
    public string $tokenKirim = '';

    public function mount(): void
    {
        $this->tokenKirim = TokenSekali::buat('pesan-laundry');
        if ($user = Auth::user()) {
            $c = $user->customer;
            $this->nama = $c?->full_name ?? $user->name;
            $this->hp = $c?->phone ?? (string) $user->phone;
            $this->email = $c?->email ?? $user->email;
        }
        // Tautan bertoken reservasi: disimpan di session (Resto mengenali reservasi yang sama). Token salah dibatasi
        // 10 kali per menit per IP.
        if (request()->filled('reservasi')) {
            try {
                app(AksesReservasi::class)->buka(AksesReservasi::teks(request('reservasi')), AksesReservasi::teks(request('t')), Auth::user(), (string) request()->ip());
            } catch (ValidationException $e) {
                abort_if($e->status === 429, 429, collect($e->errors())->flatten()->first());
                $this->addError('akses', collect($e->errors())->flatten()->first());
            }
        }
        $daftar = $this->daftar();
        $sesi = app(AksesReservasi::class)->reservasi();
        $this->pilihReservasi($sesi && collect($daftar)->contains('kode', $sesi->reservation_code)
            ? $sesi->reservation_code : (count($daftar) === 1 ? $daftar[0]['kode'] : ''));
    }

    /** Isian token reservasi: dicocokkan di AksesReservasi (rapikan, hash_equals, batas 10 per menit per IP). */
    public function cekToken(AksesReservasi $akses): void
    {
        try {
            $r = $akses->cocokkanToken($this->token, (string) request()->ip());
        } catch (ValidationException $e) {
            $this->addError('token', collect($e->errors())->flatten()->first());

            return;
        }
        $this->resetErrorBag('token');
        $this->token = '';
        $this->pilihReservasi($r->reservation_code);
    }

    /** Konfirmasi nomor WhatsApp pemesan untuk reservasi dari token/tautan; status terverifikasi disimpan di session. */
    public function verifikasiHp(AksesReservasi $akses): void
    {
        $r = $akses->reservasi();
        if (! $r || $r->reservation_code !== $this->reservasiKode) {
            $this->addError('hpPemesan', AksesReservasi::TOKEN_SALAH);

            return;
        }
        try {
            $akses->verifikasiHp($r, $this->hpPemesan, Auth::user());
        } catch (ValidationException $e) {
            $this->addError('hpPemesan', collect($e->errors())->flatten()->first());

            return;
        }
        $this->resetErrorBag('hpPemesan');
        $this->hpPemesan = '';
        $this->pilihReservasi($r->reservation_code);
    }

    /** Ganti token: lupakan reservasi di session; reservasi milik akun yang masuk tetap tersedia. */
    public function gantiToken(AksesReservasi $akses): void
    {
        $akses->lupakan();
        $daftar = $this->daftar();
        $this->pilihReservasi(count($daftar) === 1 ? $daftar[0]['kode'] : '');
    }

    public function pilihReservasi(string $kode): void
    {
        $res = collect($this->daftar())->firstWhere('kode', $kode);
        $this->reservasiKode = $res ? $kode : '';
        $this->kamar = $res && count($res['kamar']) === 1 ? (string) $res['kamar'][0]['id'] : '';
        $this->resetErrorBag('kamar');
    }

    /** Reservasi aktif (session dan akun) dalam bentuk ringkasan AksesReservasi::ringkas. */
    private function daftar(): array
    {
        $akses = app(AksesReservasi::class);

        return $akses->daftarAktif(Auth::user())->map(fn ($r) => $akses->ringkas($r) + [
            'sesi' => $r->id === $akses->reservasiSesi(),
            'perluHp' => $akses->perluVerifikasiHp($r, Auth::user()),
            'petunjukHp' => AksesReservasi::petunjukHp($r),
        ])->values()->all();
    }

    /** Reservasi terpilih, atau null. */
    private function terpilih(): ?array
    {
        return collect($this->daftar())->firstWhere('kode', $this->reservasiKode);
    }

    public function kirim(LaundryService $laundry, NotifikasiLayanan $notifikasi)
    {
        if ($ada = TokenSekali::hasil($this->tokenKirim)) {
            return $this->redirect($ada['url']);
        }
        $menginap = $this->jenis === 'menginap';
        $this->perkiraan = str_replace(',', '.', trim($this->perkiraan));
        // Berat 0 sama dengan tidak diisi (perkiraan opsional; kotak perkiraan hanya menampilkan harga per kg)
        if (self::bacaBerat($this->perkiraan) === 0.0) {
            $this->perkiraan = '';
        }
        $this->catatan = Rapikan::teks($this->catatan);
        if (! $menginap) {
            $this->nama = PersonName::normalize($this->nama);
            $this->hp = Phone::normalizeInput($this->hp);
            $this->email = Str::lower(trim($this->email));
        }
        // Kamar hanya dari reservasi terpilih yang sedang menginap; sebelum check-in laundry belum bisa dipesan
        $res = $this->terpilih();
        $kamar = $res && $res['tahap'] === 'menginap' ? collect($res['kamar'])->pluck('id') : collect();
        if ($menginap && $res && $res['perluHp'] && $res['tahap'] === 'menginap') {
            $this->addError('hpPemesan', AksesReservasi::PERLU_HP);

            return null;
        }
        if ($menginap && $res && $res['tahap'] !== 'menginap') {
            $this->addError('kamar', AksesReservasi::LAUNDRY_NANTI);

            return null;
        }
        $this->validate([
            'kamar' => [$menginap ? 'required' : 'nullable', Rule::in($kamar->map(fn ($id) => (string) $id)->all())],
            'tagih' => [$menginap ? 'required' : 'nullable', Rule::in(['kamar', 'sekarang'])],
            'nama' => [$menginap ? 'nullable' : 'required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'hp' => [$menginap ? 'nullable' : 'required', $menginap ? 'string' : new NomorHp('Nomor WhatsApp belum benar. Gunakan format 08xxxxxxxxxx.')],
            'email' => [$menginap ? 'nullable' : 'required', 'max:150', new EmailWajar],
            'perkiraan' => ['nullable', 'numeric', 'min:0.1', 'max:'.LaundryService::MAKS_PERKIRAAN_KG],
            'catatan' => ['nullable', 'string', 'max:200'],
        ], [
            'kamar.required' => $res ? 'Pilih kamar Anda.' : 'Isi token reservasi Anda terlebih dahulu.',
            'kamar.in' => AksesReservasi::TIDAK_BOLEH,
            'nama.required' => 'Isi nama Anda.',
            'nama.min' => 'Nama terlalu pendek. Isi minimal 3 huruf.',
            'nama.regex' => PersonName::MESSAGE,
            'hp.required' => 'Isi nomor WhatsApp Anda. Kabar cucian kami kirim ke nomor ini.',
            'email.required' => 'Wajib diisi.',
            'perkiraan.numeric' => self::GALAT_BERAT,
            'perkiraan.min' => self::GALAT_BERAT,
            'perkiraan.max' => self::GALAT_BERAT,
            'catatan.max' => 'Catatan terlalu panjang. Isi paling banyak 200 karakter.',
        ]);

        // Dibayar online setelah ditimbang (tamu luar, atau tamu menginap yang tidak menagihkan ke kamar): wajib masuk
        // dengan akun tamu supaya pesanan terhubung ke akun. Tagihkan ke kamar tetap tanpa akun.
        if ((! $menginap || $this->tagih === 'sekarang') && ($alasan = WajibMasukBayar::alasan())) {
            $this->addError('aksi', $alasan['pesan']);
            if ($alasan['kode'] === 401) {
                $this->dispatch('buka-akun', mode: 'masuk', kembali: route('laundry.pesan', ['jenis' => $this->jenis]));
            }

            return null;
        }

        // Penangkal bot sebelum data pelanggan dibuat
        $this->periksaJebakan('pesan-laundry');

        if ($menginap) {
            // Periksa ulang: reservasi dan kamar masih check-in, dan memang dari tautan di session ini atau milik akun ini
            $baris = app(AksesReservasi::class)->baris(Auth::user(), (int) $this->kamar);
            if (! $baris || AksesReservasi::tahap($baris->reservation) !== 'menginap') {
                $this->addError('kamar', AksesReservasi::TIDAK_BOLEH);

                return null;
            }
            $pemesan = $baris->reservation->customer;
        } else {
            $baris = null;
            $pemesan = Pelanggan::dariIsian(['name' => $this->nama, 'phone' => $this->hp, 'email' => $this->email ?: null], Auth::user(), 'hp');
        }

        // Batas percobaan per nomor WhatsApp pemesan dan per IP
        BatasPublik::periksa('pesan-laundry', $pemesan?->phone);

        $hasil = TokenSekali::jalankan($this->tokenKirim, 60, function () use ($laundry, $notifikasi, $pemesan, $baris, $menginap) {
            $order = $laundry->terima($pemesan, $baris, $menginap && $this->tagih === 'kamar',
                $this->perkiraan !== '' ? (float) $this->perkiraan : null, trim($this->catatan) ?: null);
            $notifikasi->laundry($order);

            return ['kode' => $order->order_code, 'url' => $order->urlStatus()];
        });

        return $this->redirect($hasil['url']);
    }

    /** "2,5" atau "2.5" menjadi 2.5; null bila kosong atau bukan angka. */
    public static function bacaBerat(string $isian): ?float
    {
        $isian = str_replace(',', '.', trim($isian));

        return preg_match('/^\d+(\.\d+)?$/', $isian) ? (float) $isian : null;
    }

    public function render(): View
    {
        $layanan = LaundryService::layanan();

        return view('livewire.tamu.pesan-laundry', [
            'layanan' => $layanan,
            'daftar' => $daftar = $this->daftar(),
            'res' => collect($daftar)->firstWhere('kode', $this->reservasiKode),
            // Reservasi dari tautan yang belum terkonfirmasi atau sudah selesai: keterangan, tetap bisa pesan sebagai tamu luar
            'aksesInfo' => ($r = app(AksesReservasi::class)->reservasi()) && ! in_array(AksesReservasi::tahap($r), ['prapesan', 'menginap'], true)
                ? AksesReservasi::keterangan($r, 'laundry') : null,
            'urlCekPesanan' => route('cek'),
            'minKg' => LaundryService::MIN_KG,
            // Di luar jam penerimaan cucian: kotak info kecil (teks sama dengan WhatsApp, InfoLaundry::teksLuarJam)
            'luarJam' => InfoLaundry::diLuarJam(),
            // Harga per kg dan minimum untuk perkiraan biaya yang dihitung Alpine di browser (tanpa request setiap ketik)
            'ketentuan' => LaundryService::ketentuan($layanan),
            // Isian saat ini untuk tampilan awal kotak perkiraan (sebelum Alpine berjalan)
            'perkiraanAwal' => ($berat = self::bacaBerat($this->perkiraan)) !== null && $berat > 0 && $berat <= LaundryService::MAKS_PERKIRAAN_KG
                ? LaundryService::perkiraan($berat, $layanan) : null,
        ])->layout('components.layouts.guest', ['title' => 'Pesan laundry']);
    }
}
