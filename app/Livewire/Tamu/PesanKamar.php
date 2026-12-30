<?php

namespace App\Livewire\Tamu;

use App\Livewire\Concerns\JebakanBot;
use App\Livewire\Tamu\Concerns\PencarianKamar;
use App\Models\Room;
use App\Models\RoomType;
use App\Rules\EmailWajar;
use App\Rules\NomorHp;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\AksesReservasi;
use App\Services\Reservasi\DetailMenginap;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
use App\Support\BatasPublik;
use App\Support\Pelanggan;
use App\Support\PencarianInap;
use App\Support\PersonName;
use App\Support\Phone;
use App\Support\PilihanKamar;
use App\Support\Rapikan;
use App\Support\RingkasanMasukPesan;
use App\Support\TokenSekali;
use App\Support\WajibMasukBayar;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Throwable;

/**
 * Halaman /kamar/{kode}/pesan (langkah 2 dari 3): data pemesan dan metode bayar uang muka.
 * Kamar yang dipesan berasal dari bar pilihan di /kamar atau detail tipe: tipe per kamar (?pilihan=FAM,VIP), jenis kasur
 * per kamar (?kasur=king,king), dan pembagian tamu per kamar (?tamu=2-2_2-0), urut sama. Tanpa ?pilihan= semua kamar
 * memakai tipe {kode}. Pembagian tamu dipakai untuk memeriksa kapasitas dan dicatat sebagai teks di log reservasi.
 * Per kamar bisa ditambah Extra bed dan Sarapan tambahan (TambahanKamar); uang muka dihitung dari total termasuk tambahan.
 * Jenis kasur per kamar dibawa dari halaman detail (?kasur=twin_single,double, urut kamar) dan dijamin dengan nomor kamar
 * saat reservasi dibuat; kamar tanpa pilihan kasur (rekomendasi kombinasi) mendapat kamar bebas mana pun dari tipenya.
 */
class PesanKamar extends Component
{
    use JebakanBot, PencarianKamar;

    #[Locked]
    public string $kode;

    /** Kode tipe per kamar untuk rekomendasi kombinasi, misalnya "STD,FAM". */
    #[Url(except: '')]
    public string $pilihan = '';

    /** Jenis kasur per kamar dari halaman detail, misalnya "twin_single,double" (Room::BED_TYPES). */
    #[Url(except: '')]
    public string $kasur = '';

    public string $nama = '';

    public string $hp = '';

    public string $email = '';

    public string $permintaan = '';

    public string $metode = '';

    /** Extra bed dan Sarapan tambahan per kamar: nomor kamar => ['extra' => n, 'sarapan' => n]. */
    public array $tambahan = [];

    /** Nomor kamar => true bila sarapan tambahannya baru saja dipotong karena extra bed (pemberitahuan di komponen). */
    public array $sarapanDipotong = [];

    /** Token sekali pakai formulir ini (TokenSekali): pesan() yang terkirim dua kali hanya membuat satu reservasi. */
    #[Locked]
    public string $tokenPesan = '';

    /** Reservasi dengan pilihan yang sama yang sudah dibuat dari peramban ini dalam 6 jam terakhir: ['kode', 'url']. */
    #[Locked]
    public ?array $sudahDibuat = null;

    /** Alamat halaman ini (dengan pilihan di query), tujuan kembali setelah tamu masuk atau daftar. */
    #[Locked]
    public string $urlHalaman = '';

    /** Isian sementara tamu yang belum masuk, dipulihkan setelah masuk (session, per pilihan kamar). */
    private const SESI_DRAF = 'pesan-kamar-draf.';

    public function mount(string $kode): void
    {
        $this->tokenPesan = TokenSekali::buat('pesan-kamar');
        $this->kode = Str::upper($kode);
        $dibuat = session('pesan-kamar-dibuat.'.$this->tandaPilihan());
        $this->sudahDibuat = is_array($dibuat) && ($dibuat['waktu'] ?? 0) > time() - TokenSekali::DETIK ? ['kode' => $dibuat['kode'], 'url' => $dibuat['url']] : null;
        abort_unless(RoomType::where('code', $this->kode)->exists(), 404);
        $this->urlHalaman = url()->full();

        if ($user = Auth::user()) {
            $c = $user->customer;
            $this->nama = $c?->full_name ?? $user->name;
            $this->hp = $c?->phone ?? (string) $user->phone;
            $this->email = $c?->email ?? $user->email;
            // Isian sebelum masuk (permintaan, tambahan, metode) dipulihkan; data pemesan dari akun
            $draf = session()->pull(self::SESI_DRAF.$this->tandaPilihan());
            if (is_array($draf) && ($draf['waktu'] ?? 0) > time() - TokenSekali::DETIK) {
                $this->permintaan = (string) ($draf['permintaan'] ?? '');
                $this->tambahan = is_array($draf['tambahan'] ?? null) ? $draf['tambahan'] : [];
                $this->metode = (string) ($draf['metode'] ?? '');
            }
        }
    }

    /**
     * Tamu belum masuk menekan "Bayar uang muka": isian disimpan sementara di session (tanggal, kamar, kasur, dan susunan
     * tamu ada di alamat halaman), lalu jendela masuk dibuka (konteks 'pesan', dengan ringkasan pilihan) dengan alamat
     * kembali ke halaman ini. Reservasi belum dibuat, jadi kamar tidak ditahan tamu anonim (WajibMasukBayar).
     */
    public function masukDulu(): void
    {
        if (Auth::check()) {
            return;
        }
        session()->put(self::SESI_DRAF.$this->tandaPilihan(), [
            'permintaan' => Str::limit(Rapikan::teks($this->permintaan), 500, ''),
            'tambahan' => $this->tambahan,
            'metode' => $this->metode,
            'waktu' => time(),
        ]);
        $this->dispatch('buka-akun', ...$this->bukaMasuk());
    }

    /** Isi event buka-akun untuk halaman ini: kembali ke sini, konteks 'pesan', ringkasan pilihan kamar. */
    private function bukaMasuk(): array
    {
        $cari = $this->pencarian();
        $s = $this->susunan();

        return [
            'mode' => 'masuk',
            'kembali' => $this->urlHalaman ?: route('kamar.pesan', $this->kode),
            'konteks' => 'pesan',
            'ringkasan' => RingkasanMasukPesan::susun(
                array_map(fn ($k) => $k['tipe']->name.($k['kasur'] ? ' · '.Room::labelKasur($k['kasur']) : ''), $s['kamar']),
                $cari->rentang(), $cari->malam(),
                PilihanKamar::teksTamu(collect($s['kamar'])->sum('dewasa'), collect($s['kamar'])->sum('anak')),
                $this->totalPesanan($s, $cari->malam()),
            ),
        ];
    }

    /** Total menginap (kamar + extra bed + sarapan tambahan), sama dengan kartu pembayaran. */
    private function totalPesanan(array $s, int $malam): float
    {
        $tambahan = app(TambahanKamar::class);

        return collect($s['kamar'])->sum(fn ($k) => (float) $k['tipe']->base_price * $malam
            + collect($tambahan->rincian($this->pilihanTambahan($k), $malam))->sum('subtotal'));
    }

    /**
     * Susunan kamar yang dipesan beserta keadaannya.
     *
     * Per kamar: kapasitas = dewasa maks, anak maks, dan total kasur pilihan, atau yang terbesar dari tipe bila kasur tidak
     * dipilih (RoomType::kapasitasKasur); wajib = extra bed yang harus ditambahkan karena dewasa > dewasa maks atau
     * dewasa + anak > total (RoomType::extraPerlu); muat = tamu tertampung dengan extra bed yang tersedia (minimal 1 dewasa).
     *
     * @return array{kamar: list<array{no: int, dewasa: int, anak: int, tipe: RoomType, kasur: ?string, kapasitas: array{dewasa: int, anak: int, total: int}, wajib: int, muat: bool}>, pesanan: array<int, int>, tipe: Collection, galat: ?string, habis: ?string}
     */
    private function susunan(): array
    {
        $cari = $this->pencarian();
        $semua = RoomType::all()->keyBy(fn ($t) => Str::upper($t->code));
        $kodePerKamar = $this->pilihan !== ''
            ? array_map(fn ($k) => Str::upper(trim($k)), explode(',', $this->pilihan))
            : array_fill(0, $cari->jumlah, $this->kode);

        $kasurPerKamar = $this->kasur !== '' ? array_map('trim', explode(',', $this->kasur)) : [];
        $extraTersedia = app(TambahanKamar::class)->extraTersedia();

        $kamar = [];
        foreach ($cari->kamar as $i => $k) {
            $tipe = $semua->get($kodePerKamar[$i] ?? '');
            $kasur = $kasurPerKamar[$i] ?? null;
            $kasur = isset(Room::BED_TYPES[$kasur]) ? $kasur : null;
            if ($tipe) {
                $kap = $kasur ? $tipe->kapasitasKasur($kasur) : $tipe->kapasitasTerbesar();
                $perlu = $kasur ? $tipe->extraPerlu($kasur, $k['dewasa'], $k['anak']) : 0;
                $kamar[] = ['no' => $i + 1, 'dewasa' => $k['dewasa'], 'anak' => $k['anak'], 'tipe' => $tipe, 'kasur' => $kasur, 'kapasitas' => $kap,
                    'wajib' => $perlu ?? 0,
                    'muat' => $kasur ? $perlu !== null && $perlu <= $extraTersedia : RoomType::muatBatas($kap, $k['dewasa'], $k['anak'])];
            }
        }
        $pesanan = collect($kamar)->countBy(fn ($k) => $k['tipe']->id)->all();
        // id tipe => RoomType, langsung dari kamar yang dipesan
        $tipe = collect($kamar)->mapWithKeys(fn ($k) => [$k['tipe']->id => $k['tipe']]);

        $galat = match (true) {
            ! $cari->masuk => 'Pilih tanggal menginap dulu di halaman kamar.',
            $cari->galat !== null => $cari->galat,
            count($kamar) !== $cari->jumlah || count($kodePerKamar) !== $cari->jumlah => 'Pilihan kamar tidak lengkap. Pilih ulang dari halaman kamar.',
            default => null,
        };
        if (! $galat) {
            // Jenis kasur pilihan boleh kurang sebanyak extra bed yang tersedia; extra bed itu lalu diwajibkan (pilihanTambahan)
            $tidakMuat = collect($kamar)->first(fn ($k) => ! $k['muat']);
            if ($tidakMuat) {
                $galat = $this->galatKamarKurang($kamar) ?? ($tidakMuat['kasur']
                    ? Room::labelKasur($tidakMuat['kasur'])." {$tidakMuat['tipe']->name} hanya muat ".$tidakMuat['tipe']->teksKapasitas($tidakMuat['kasur'])
                        .", kamar {$tidakMuat['no']} berisi {$tidakMuat['dewasa']} dewasa".($tidakMuat['anak'] ? " dan {$tidakMuat['anak']} anak" : '').'. Silakan pilih jenis kasur lain.'
                    : "{$tidakMuat['tipe']->name} hanya muat ".RoomType::teksBatas($tidakMuat['kapasitas']).", kamar {$tidakMuat['no']} berisi ".PilihanKamar::teksTamu($tidakMuat['dewasa'], $tidakMuat['anak']).'.');
            }
        }
        if (! $galat) {
            $sisa = app(KetersediaanKamar::class)->sisa($cari->masuk, $cari->keluar, array_keys($pesanan));
            foreach ($pesanan as $id => $n) {
                if (($sisa[$id] ?? 0) < $n) {
                    $kamarHabis = collect($kamar)->filter(fn ($k) => $k['tipe']->id === $id)->values()[$sisa[$id] ?? 0];
                    $no = $kamarHabis['no'];
                    $habis = $tipe[$id]->name.($kamarHabis['kasur'] ? ' · '.Room::labelKasur($kamarHabis['kasur']) : '');
                    $galat = ($sisa[$id] ?? 0) === 0
                        ? "Maaf, {$tipe[$id]->name} sudah penuh pada tanggal itu. Silakan pilih tipe lain untuk Kamar {$no}."
                        : "Maaf, {$tipe[$id]->name} tinggal {$sisa[$id]} kamar pada tanggal itu. Silakan pilih tipe lain untuk Kamar {$no}.";
                    break;
                }
            }
        }
        // Jenis kasur pilihan masih cukup untuk tanggal itu
        if (! $galat && $kasurPerKamar !== []) {
            $sisaKasur = app(KetersediaanKamar::class)->sisaKasur($cari->masuk, $cari->keluar, array_keys($pesanan));
            foreach (collect($kamar)->whereNotNull('kasur')->groupBy(fn ($k) => $k['tipe']->id.'|'.$k['kasur']) as $g) {
                $k = $g->first();
                $ada = (int) ($sisaKasur[$k['tipe']->id][$k['kasur']] ?? 0);
                if ($ada < $g->count()) {
                    $habis = $k['tipe']->name.' · '.Room::labelKasur($k['kasur']);
                    // Saat halaman dibuka: sudah habis; saat Bayar ditekan pesan() memakai "baru saja dipesan tamu lain"
                    $galat = 'Maaf, '.$habis.' sudah habis untuk tanggal itu. Silakan pilih jenis kasur atau tanggal lain.';
                    break;
                }
            }
        }

        // habis: tipe (dan jenis kasur) yang kurang; saat tombol Bayar ditekan berarti baru saja diambil tamu lain
        return ['kamar' => $kamar, 'pesanan' => $pesanan, 'tipe' => $tipe, 'galat' => $galat, 'habis' => $habis ?? null];
    }

    /**
     * Kamar yang dipesan memang kurang untuk semua tamu (bukan sekadar pembagian per kamar yang salah): "Kamar yang dipilih
     * belum cukup untuk 4 dewasa + 2 anak. Tambah 1 kamar lagi." Diperiksa dengan pembagian otomatis bar pilihan
     * (PilihanKamar::kamarKurang); kamar tanpa pilihan kasur memakai kasur terbesar tipenya. Null bila semua tamu bisa
     * tertampung (pesan per kamar yang dipakai).
     *
     * @param  list<array{tipe: RoomType, kasur: ?string, dewasa: int, anak: int}>  $kamar
     */
    private function galatKamarKurang(array $kamar): ?string
    {
        $daftar = array_map(function ($k) {
            $kasur = $k['kasur'] ?? collect($k['tipe']->rooms()->where('is_active', true)->distinct()->pluck('bed_type'))
                ->sortByDesc(fn ($b) => $k['tipe']->kapasitasKasur($b)['total'])->first();

            return ['tipe' => $k['tipe'], 'kasur' => $kasur];
        }, $kamar);
        if (in_array(null, array_column($daftar, 'kasur'), true)) {
            return null;
        }
        $dewasa = array_sum(array_column($kamar, 'dewasa'));
        $anak = array_sum(array_column($kamar, 'anak'));
        $kurang = PilihanKamar::kamarKurang($daftar, end($daftar), $dewasa, $anak);

        return $kurang === 0 ? null : PilihanKamar::teksKamarKurang($dewasa, $anak, $kurang).' Pilih ulang dari halaman kamar.';
    }

    /** Tanda pilihan pemesanan (tipe, kasur, tamu, tanggal) untuk mengenali halaman pemesanan yang sama. */
    private function tandaPilihan(): string
    {
        return md5(implode('|', [$this->kode, $this->pilihan, $this->kasur, $this->tamu, $this->masuk, $this->keluar]));
    }

    /** Dari banner "sudah dibuat": memesan lagi dengan pilihan yang sama (token baru, formulir tampil lagi). */
    public function pesanLagi(): void
    {
        session()->forget('pesan-kamar-dibuat.'.$this->tandaPilihan());
        $this->sudahDibuat = null;
        $this->tokenPesan = TokenSekali::buat('pesan-kamar');
    }

    /** Centang atau ubah jumlah tambahan satu kamar. Sarapan tambahan dipotong ke batas kamar (jumlah orang yang belum termasuk sarapan). */
    public function aturTambahan(int $no, string $jenis, int $jumlah): void
    {
        $kamar = collect($this->susunan()['kamar'])->firstWhere('no', $no);
        if (! $kamar || ! in_array($jenis, ['extra', 'sarapan'], true)) {
            return;
        }
        $sebelum = (int) ($this->pilihanTambahan($kamar)['sarapan'] ?? 0);
        $this->tambahan[$no] = [$jenis => $jumlah] + ($this->tambahan[$no] ?? []);
        $this->tambahan[$no] = $this->pilihanTambahan($kamar);
        // Extra bed membuat sarapan tambahan yang sudah dipilih dipotong: pemberitahuan di komponen kamar itu sampai pilihan berubah lagi
        $this->sarapanDipotong[$no] = $jenis === 'extra' && $this->tambahan[$no]['sarapan'] < $sebelum;
        $this->resetErrorBag('tambahan');
    }

    /**
     * Pilihan tambahan yang berlaku untuk satu kamar; extra bed yang wajib (tamu melebihi kapasitas kasur) selalu ikut.
     * Batas sarapan tambahan mengikuti pembagian tamu kamar ini (?tamu=).
     */
    private function pilihanTambahan(array $k): array
    {
        // Extra bed wajib dipasang dulu, supaya batas sarapan langsung dihitung dengan extra bed itu
        $pilih = $this->tambahan[$k['no']] ?? [];
        $pilih['extra'] = max((int) ($pilih['extra'] ?? 0), $k['wajib']);

        return app(TambahanKamar::class)->rapikan($pilih, $k['tipe'], $k['kasur'], $k['dewasa'], $k['anak']);
    }

    private function aturanIsian(): array
    {
        return [
            'nama' => ['required', 'string', 'min:3', 'max:100', PersonName::rule()],
            'hp' => ['required', new NomorHp('Nomor HP tidak valid. Gunakan format 08xxxxxxxxxx.')],
            'email' => ['required', 'max:150', new EmailWajar],
            'permintaan' => ['nullable', 'string', 'max:500'],
            'metode' => PembayaranMidtrans::aturan(),
        ];
    }

    private function pesanIsian(): array
    {
        return [
            'nama.required' => 'Isi nama pemesan.',
            'nama.min' => 'Minimal 3 huruf.',
            'nama.regex' => PersonName::MESSAGE,
            'hp.required' => 'Isi nomor WhatsApp untuk konfirmasi.',
            'email.required' => 'Wajib diisi.',
            'permintaan.max' => 'Maksimal 500 karakter.',
            'metode.required' => 'Pilih metode pembayaran uang muka.',
            'metode.in' => PembayaranMidtrans::PESAN_NONAKTIF,
        ];
    }

    /** Isian data pemesan dirapikan seperti saat memesan (nama, nomor HP, email huruf kecil). */
    private function rapikanIsian(): void
    {
        $this->nama = PersonName::normalize($this->nama);
        $this->hp = Phone::normalizeInput($this->hp);
        $this->email = Str::lower(trim($this->email));
        $this->permintaan = Rapikan::teks($this->permintaan);
    }

    /**
     * Validasi satu isian saat blur (wire:model.blur): galatnya hilang begitu isian diperbaiki. Isian kosong yang belum
     * pernah galat tidak divalidasi, supaya tamu yang baru berpindah isian tidak langsung disambut pesan galat.
     */
    public function updated(string $isian): void
    {
        if (! in_array($isian, ['nama', 'hp', 'email', 'permintaan'], true) || ($this->{$isian} === '' && ! $this->getErrorBag()->has($isian))) {
            return;
        }
        $this->rapikanIsian();
        $this->validateOnly($isian, $this->aturanIsian(), $this->pesanIsian());
    }

    public function pesan(ReservasiService $reservasi, NotifikasiReservasi $notifikasi, PembayaranMidtrans $midtrans)
    {
        // Wajib masuk dengan akun tamu sebelum reservasi dan tagihan uang muka dibuat
        if ($alasan = WajibMasukBayar::alasan()) {
            if ($alasan['kode'] === 401) {
                $this->masukDulu();
            } else {
                $this->addError('aksi', $alasan['pesan']);
            }

            return null;
        }
        $this->rapikanIsian();
        $this->validate($this->aturanIsian(), $this->pesanIsian());

        // Permintaan ulang dengan token yang sama (klik ganda, Enter berulang, kirim ulang): langsung ke reservasi yang sudah dibuat
        if ($ada = TokenSekali::hasil($this->tokenPesan)) {
            return $this->redirect($ada['url']);
        }
        $s = $this->susunan();
        if ($s['galat']) {
            // Kamar habis sejak halaman dibuka: dipesan tamu lain di sela pengisian formulir
            $this->addError('kamar', $s['habis'] ? 'Maaf, '.$s['habis'].' '.ReservasiService::BARU_SAJA_DIPESAN : $s['galat']);

            return null;
        }
        // Penangkal bot dan batas percobaan per nomor WhatsApp dan per IP (galat di dekat tombol Bayar)
        $this->periksaJebakan('pesan-kamar');
        BatasPublik::periksa('pesan-kamar', $this->hp);

        $hasil = TokenSekali::jalankan($this->tokenPesan, 60, function () use ($s, $reservasi, $notifikasi, $midtrans) {
            $cari = $this->pencarian();
            $pemesan = Pelanggan::dariIsian(['name' => $this->nama, 'phone' => $this->hp, 'email' => $this->email ?: null], Auth::user(), 'hp');
            // Urut kamar per tipe, sama dengan urutan baris kamar yang dibuat ReservasiService::buatOnline
            $perTipe = collect($s['kamar'])->groupBy(fn ($k) => $k['tipe']->id);
            // Isian dikirim apa adanya supaya tetap diperiksa server; extra bed yang wajib selalu ikut
            $tambahan = $perTipe->map(fn ($g) => $g->map(fn ($k) => ['extra' => max((int) ($this->tambahan[$k['no']]['extra'] ?? 0), $k['wajib'])] + ($this->tambahan[$k['no']] ?? []))
                ->values()->all())->all();
            $kasur = $perTipe->map(fn ($g) => $g->pluck('kasur')->values()->all())->all();
            $orang = $perTipe->map(fn ($g) => $g->map(fn ($k) => ['dewasa' => $k['dewasa'], 'anak' => $k['anak']])->values()->all())->all();
            $r = $reservasi->buatOnline($pemesan, $cari->masuk, $cari->keluar, $s['pesanan'], trim($this->permintaan) ?: null, $tambahan, $kasur, $orang);
            $notifikasi->dibuat($r);
            // Perangkat pemesan: nomor WhatsApp baru diketik, jadi Kelola reservasi tidak meminta konfirmasi lagi
            AksesReservasi::tandaiHp($r);

            // Nomor VA atau QRIS dibuat sekarang, jadi halaman reservasi langsung menampilkannya
            try {
                if (PembayaranMidtrans::siap()) {
                    $midtrans->buatTagihan($r, $this->metode);
                }
            } catch (Throwable $e) {
                Log::error('Tagihan uang muka Midtrans gagal dibuat', ['reservasi' => $r->reservation_code, 'metode' => $this->metode, 'pesan' => $e->getMessage()]);
                session()->flash('error', PembayaranMidtrans::nama($this->metode).' sedang tidak dapat dipakai. Pilih metode lain di bawah.');
            }

            return ['kode' => $r->reservation_code, 'url' => $r->urlStatus()];
        });

        // Dibuka lagi lewat tombol kembali: halaman ini menampilkan banner "sudah dibuat", bukan formulir siap kirim
        session()->put('pesan-kamar-dibuat.'.$this->tandaPilihan(), ['kode' => $hasil['kode'], 'url' => $hasil['url'], 'waktu' => time()]);
        // Keranjang sudah menjadi reservasi: /kamar berikutnya tidak memulihkannya lagi
        session()->forget(DaftarKamar::SESI_TERAKHIR);

        return $this->redirect($hasil['url']);
    }

    public function render(): View
    {
        $cari = $this->pencarian();
        $s = $this->susunan();
        $malam = $cari->malam();
        $totalKamar = collect($s['kamar'])->sum(fn ($k) => (float) $k['tipe']->base_price * $malam);
        $tambahan = app(TambahanKamar::class);
        $pilihan = collect($s['kamar'])->mapWithKeys(fn ($k) => [$k['no'] => $this->pilihanTambahan($k)]);
        // Ringkasan tambahan digabung per jenis: "Extra bed × 2 · 2 malam", "Sarapan tambahan · 3 orang × 2 malam"
        $rincianTambahan = $pilihan->flatMap(fn ($p) => $tambahan->rincian($p, $malam))->groupBy('jenis')
            ->map(fn ($g, $jenis) => ['teks' => TambahanKamar::teksRincian($jenis, $g->sum('jumlah'), $malam), 'subtotal' => $g->sum('subtotal')])->values();
        $total = $totalKamar + $rincianTambahan->sum('subtotal');
        $uangMuka = app(ReservasiService::class)->uangMuka($total);
        // Kartu Detail menginap: pembagian tamu dari ?tamu=, kasur, dan tambahan yang dipilih per kamar
        $detail = DetailMenginap::kelompok(collect($s['kamar'])->map(fn ($k) => ['no' => $k['no'], 'tipe' => $k['tipe'], 'kasur' => $k['kasur'],
            'tamu' => ['dewasa' => $k['dewasa'], 'anak' => $k['anak']]] + $pilihan[$k['no']]));

        return view('livewire.tamu.pesan-kamar', [
            // Tamu belum masuk: jendela masuk dibuka sekali saat halaman dimuat (konteks 'pesan')
            'bukaMasuk' => Auth::check() ? null : $this->bukaMasuk(),
            'cari' => $cari,
            'kamar' => $s['kamar'],
            'layananTambahan' => $tambahan->layanan(),
            'pilihanTambahan' => $pilihan,
            'rincianTambahan' => $rincianTambahan,
            'totalKamar' => $totalKamar,
            // Per tipe kamar (urutan sama dengan $detail): rincian harga "Standard Room × 5 · 1 malam" dan baris kartu Pesanan Anda,
            // yang subtotalnya sudah termasuk extra bed dan sarapan tambahan kamar tipe itu
            'kelompok' => collect($s['kamar'])->groupBy(fn ($k) => $k['tipe']->id)->values()->map(fn ($g, $i) => [
                'tipe' => $g->first()['tipe'],
                'jumlah' => $g->count(),
                'subtotal' => (float) $g->first()['tipe']->base_price * $g->count() * $malam
                    + $g->sum(fn ($k) => collect($tambahan->rincian($pilihan[$k['no']], $malam))->sum('subtotal')),
                'kasur' => $detail[$i]['kasur'],
                'sarapan' => $detail[$i]['jumlahSarapan'],
            ]),
            'detail' => $detail,
            'jumlahTamu' => ['dewasa' => collect($s['kamar'])->sum('dewasa'), 'anak' => collect($s['kamar'])->sum('anak')],
            'kebijakan' => $cari->masuk ? DetailMenginap::kebijakan($cari->masuk, $uangMuka) : null,
            'galat' => $s['galat'],
            'malam' => $malam,
            'total' => $total,
            'uangMuka' => $uangMuka,
            'persen' => ReservasiService::persenUangMuka(),
            'batasBayar' => $cari->masuk ? ReservasiService::batasBayarUangMuka($cari->masuk) : null,
            'urlKembali' => route('kamar', array_filter([
                'masuk' => $cari->masuk?->toDateString(),
                'keluar' => $cari->keluar?->toDateString(),
                'tamu' => PencarianInap::teksTotal(['dewasa' => collect($cari->kamar)->sum('dewasa'), 'anak' => collect($cari->kamar)->sum('anak')]),
                'pilih' => PilihanKamar::tulis(collect($s['kamar'])->whereNotNull('kasur')->groupBy(fn ($k) => Str::upper($k['tipe']->code).'.'.$k['kasur'])
                    ->map(fn ($g) => ['kode' => Str::upper($g->first()['tipe']->code), 'kasur' => $g->first()['kasur'], 'jumlah' => $g->count()])->values()->all()),
            ])),
        ])->layout('components.layouts.guest', ['title' => 'Selesaikan pemesanan']);
    }
}
