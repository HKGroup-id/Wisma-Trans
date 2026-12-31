<?php

namespace App\Livewire\Staf\Reservasi;

use App\Livewire\Staf\Concerns\CatatDatangTerlambat;
use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\ServiceOrder;
use App\Services\Kamar\KetersediaanKamar;
use App\Services\Kamar\SaranKamar;
use App\Services\Keuangan\NotaPdf;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Services\Keuangan\PengembalianDana;
use App\Services\Layanan\LaundryService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Notifikasi\WhatsAppService;
use App\Services\Pelanggan\ProfilPelanggan;
use App\Services\Reservasi\BuktiInstansi;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use App\Support\KetentuanReservasi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Halaman detail satu reservasi (/staf/reservasi/{kode}), menggantikan jendela detail di Daftar Reservasi.
 * FO dapat mengubah reservasi (tanggal, tipe kamar, jumlah tamu; komponen UbahReservasi), membatalkan, memperpanjang,
 * memindahkan kamar, dan mencatat tamu datang terlambat (Manager hanya melihat).
 */
class DetailReservasi extends Component
{
    use CatatDatangTerlambat;
    use DengarDenyut;

    #[Locked]
    public ?int $selectedId = null;

    /** Formulir aksi: ubah | batal | perpanjang | pindah | terlambat */
    public string $aksi = '';

    #[Locked]
    public ?int $barisId = null;

    public string $masuk = '';

    public string $keluar = '';

    public string $alasan = '';

    public string $kamarBaru = '';

    /** Perpanjang bentrok (kamar sekarang sudah dipesan tamu lain): tawarkan pindah kamar untuk tanggal $keluar. */
    #[Locked]
    public bool $tawarPindah = false;

    /**
     * Dari Check-in (tamu datang lebih awal): ?ubah={hari ini}&kembali=check-in membuka Ubah reservasi dengan tanggal
     * masuk terisi hari ini; setelah disimpan kembali ke Check-in tab Tiba hari ini dengan kartunya disorot.
     */
    #[Url(except: '')]
    public string $ubah = '';

    #[Url(except: '')]
    public string $kembali = '';

    /** Ganti kamar instansi yang perlu pengganti (Manager): ?ganti={id baris} dari kartu Pengajuan Instansi. */
    #[Url(except: '')]
    public string $ganti = '';

    public string $kamarPengganti = '';

    /** Alasan "Lepas kamar" (datang sebagian), wajib. */
    public string $alasanLepas = '';

    /** Lembar "Batalkan pesanan laundry?" dari tagihan sementara: pesanan laundry yang belum ditimbang. */
    #[Locked]
    public ?int $batalLaundryId = null;

    public string $alasanLaundry = '';

    /** Tanggal masuk awal untuk komponen Ubah reservasi (hanya hari ini). */
    #[Locked]
    public string $masukUbah = '';

    public function mount(string $kode): void
    {
        Gate::authorize('view-reservations');
        $r = Reservation::where('reservation_code', strtoupper(trim($kode)))->first();
        abort_if(! $r, 404);
        $this->selectedId = $r->id;
        if ($this->ubah === today()->toDateString() && Gate::allows('manage-reservations') && $r->status === 'confirmed') {
            $this->mulai('ubah');
            $this->masukUbah = $this->ubah;
        }
        if (ctype_digit($this->ganti) && Gate::allows('approve-reservations')) {
            $this->mulaiGanti((int) $this->ganti);
        }
        $this->ganti = '';
        $this->ubah = '';
        $this->kembali = $this->kembali === 'check-in' && $this->masukUbah !== '' ? 'check-in' : '';
    }

    public function tutupAksi(): void
    {
        $this->masukUbah = '';
        $this->reset('aksi', 'barisId', 'masuk', 'keluar', 'alasan', 'kamarBaru', 'kamarPengganti', 'alasanLepas', 'tawarPindah', 'tibaTanggal', 'tibaJam', 'catatanTerlambat');
        $this->resetValidation();
    }

    /** Buka formulir aksi; $baris untuk aksi per kamar (perpanjang, pindah). */
    public function mulai(string $aksi, ?int $baris = null): void
    {
        Gate::authorize('manage-reservations');
        $r = $this->terpilih();
        $this->tutupAksi();
        $this->aksi = in_array($aksi, ['ubah', 'batal', 'perpanjang', 'pindah', 'terlambat'], true) ? $aksi : '';
        if ($this->aksi === 'terlambat') {
            $this->isiTerlambat($r);
        }
        if ($baris !== null) {
            $this->barisId = $r->rooms->firstWhere('id', $baris)?->id;
        }
        $this->masuk = $r->masuk()?->toDateString() ?? '';
        $this->keluar = $this->barisId ? $r->rooms->firstWhere('id', $this->barisId)->check_out_date->addDay()->toDateString() : ($r->keluar()?->toDateString() ?? '');
    }

    /**
     * "Ubah reservasi" pada reservasi instansi aturan baru: hanya Manager (komponen UbahInstansi); FO mendapat pesan bahwa
     * perubahan hanya bisa dilakukan Manager.
     */
    public function mulaiUbahInstansi(): void
    {
        Gate::authorize('view-reservations');
        $r = $this->terpilih();
        if (! Gate::allows('approve-reservations')) {
            $this->dispatch('toast', teks: KetentuanReservasi::TEKS_HANYA_MANAGER, galat: true);

            return;
        }
        if ($r->status !== 'confirmed' || ! ReservasiService::aturanInstansiBaru($r) || $r->kamarBerlaku()->contains(fn ($k) => $k->status !== 'booked')) {
            return;
        }
        $this->tutupAksi();
        $this->aksi = 'ubah-instansi';
    }

    /**
     * Manager: buka "Ganti kamar" untuk baris instansi yang kamarnya sudah ditetapkan dan belum check-in (misalnya
     * kamarnya masuk perbaikan). Pilihan: kamar setipe yang bebas untuk seluruh rentang (saran menyambung), atau tipe
     * lebih tinggi bila tidak ada (upgrade, harga tetap).
     */
    public function mulaiGanti(int $baris): void
    {
        Gate::authorize('approve-reservations');
        $r = $this->terpilih();
        $b = $r->rooms->firstWhere('id', $baris);
        if (! $b || $b->status !== 'booked' || ! $b->room_id || ! $r->institution_id) {
            return;
        }
        $this->tutupAksi();
        $this->aksi = 'ganti';
        $this->barisId = $b->id;
    }

    /**
     * Lepas kamar (FO dan Manager) yang belum check-in pada rombongan yang sebagian kamarnya sudah check-in: alasan
     * wajib, kamar bebas dijual lagi, tanpa pengembalian dana (ReservasiService::lepasKamar).
     */
    public function mulaiLepas(int $baris): void
    {
        Gate::authorize('release-room');
        $r = $this->terpilih();
        $b = $r->rooms->where('status', 'booked')->firstWhere('id', $baris);
        abort_if(! $b || ! ReservasiService::bolehCheckInSusulan($r), 404);
        $this->tutupAksi();
        $this->aksi = 'lepas';
        $this->barisId = $b->id;
    }

    public function simpanLepas(ReservasiService $layanan): void
    {
        Gate::authorize('release-room');
        $this->validate(['alasanLepas' => 'required|string|max:150'], ['alasanLepas.required' => 'Isi alasan kamar dilepas.', 'alasanLepas.max' => 'Alasan paling banyak 150 karakter.']);
        $b = $layanan->lepasKamar($this->baris(), $this->alasanLepas, Auth::user());
        $this->selesai(ReservasiService::namaBaris($b).' dilepas dan bisa dijual lagi.');
    }

    public function simpanGanti(ReservasiService $layanan): void
    {
        Gate::authorize('approve-reservations');
        $this->validate(['kamarPengganti' => 'required|integer'], ['kamarPengganti.*' => 'Pilih kamar pengganti.']);
        $b = $this->baris();
        $lama = $b->room?->room_number;
        $sebab = SaranKamar::perluPengganti($b) ? 'kamar diperbaiki' : 'diganti Manager';
        $baru = $layanan->gantiKamar($b, Room::findOrFail((int) $this->kamarPengganti), Auth::user(), $sebab);
        $this->selesai("Kamar diganti: {$lama} → {$baru->room->room_number}.");
    }

    /** Buka lembar konfirmasi batal untuk pesanan laundry milik reservasi ini (Layanan › Pesanan Laundry: gate view-laundry). */
    public function mulaiBatalLaundry(int $orderId): void
    {
        Gate::authorize('view-laundry');
        $this->batalLaundryId = $this->laundryReservasi($orderId)->id;
        $this->alasanLaundry = '';
        $this->resetValidation();
    }

    public function tutupBatalLaundry(): void
    {
        $this->reset('batalLaundryId', 'alasanLaundry');
        $this->resetValidation();
    }

    /** Batalkan laundry yang belum ditimbang lewat LaundryService::batalkan; galatnya (misalnya sudah ditimbang) tampil di lembar. */
    public function batalkanLaundry(int $orderId, LaundryService $laundry): void
    {
        Gate::authorize('view-laundry');
        $this->validate(['alasanLaundry' => 'required|string|max:150'], ['alasanLaundry.required' => 'Isi alasan pembatalan.', 'alasanLaundry.max' => 'Alasan paling banyak 150 karakter.']);
        $o = $this->laundryReservasi($orderId);
        try {
            $laundry->batalkan($o, trim($this->alasanLaundry));
        } catch (ValidationException $e) {
            $this->addError('batalLaundry', collect($e->errors())->flatten()->first() ?? 'Pesanan ini tidak bisa dibatalkan.');

            return;
        }
        $this->tutupBatalLaundry();
        $this->dispatch('toast', teks: "Pesanan {$o->order_code} dibatalkan.");
    }

    /** Pesanan laundry pada baris kamar reservasi ini (pesanan lain atau makanan: 404). */
    private function laundryReservasi(int $orderId): ServiceOrder
    {
        $o = ServiceOrder::with('items.service', 'invoice')
            ->whereIn('reservation_room_id', ReservationRoom::where('reservation_id', $this->selectedId)->pluck('id'))
            ->find($orderId);
        abort_if(! $o || $o->jenisLayanan() !== 'laundry', 404);

        return $o;
    }

    /** Bukti pemesanan instansi dikirim ulang ke PIC (bukti hilang atau data diubah); PDF dibuat dari data terbaru. */
    public function kirimUlangBukti(NotifikasiReservasi $notifikasi): void
    {
        Gate::authorize('manage-reservations');
        $r = $this->terpilih();
        if (! BuktiInstansi::berlaku($r)) {
            $this->dispatch('toast', teks: 'Bukti hanya untuk reservasi instansi yang sudah disetujui.', galat: true);

            return;
        }
        // Klik ganda: bukti yang sama tidak dikirim dua kali dalam 10 detik
        if (! Cache::add('kirim-ulang-bukti:'.$r->id, true, 10)) {
            $this->dispatch('toast', teks: 'Bukti ini baru saja dikirim.', galat: true);

            return;
        }
        $notifikasi->kirimBukti($r);
        $this->dispatch('toast', teks: "Bukti {$r->reservation_code} dikirim ulang ke {$r->customer?->full_name}.");
    }

    /** Disimpan oleh komponen Ubah reservasi (UbahReservasi) di halaman ini. */
    #[On('reservasi-diubah')]
    public function reservasiDiubah(string $pesan, string $kode = '')
    {
        if ($this->kembali === 'check-in' && $kode !== '') {
            session()->flash('status', $pesan);

            return $this->redirectRoute('staf.check-in', ['sorot' => $kode]);
        }
        $this->selesai($pesan);
    }

    public function simpanBatal(ReservasiService $layanan, PembayaranMidtrans $midtrans): void
    {
        Gate::authorize('manage-reservations');
        $this->validate(['alasan' => 'required|string|max:200'], ['alasan.required' => 'Isi alasan pembatalan.', 'alasan.max' => 'Maksimal 200 karakter.']);
        $r = $this->terpilih();
        $kembali = $layanan->batalkan($r, $this->alasan, Auth::user());
        $midtrans->akhiriTagihan($r);
        // Metode yang didukung Midtrans sudah dikembalikan otomatis (PengembalianDana); selain itu staf yang mengembalikan
        $otomatis = $kembali > 0 && ($status = PengembalianDana::status($r)) && $status['status'] === 'selesai' && $status['otomatis'];
        $this->selesai(match (true) {
            $otomatis => 'Reservasi dibatalkan. Uang muka Rp'.number_format($kembali, 0, ',', '.').' dikembalikan otomatis lewat Midtrans.',
            $kembali > 0 => 'Reservasi dibatalkan. Kembalikan uang muka Rp'.number_format($kembali, 0, ',', '.').' kepada tamu.',
            default => 'Reservasi dibatalkan.',
        });
    }

    /** Tanggal check-out baru diganti: tawaran pindah kamar untuk tanggal lama ditutup. */
    public function updatedKeluar(): void
    {
        $this->tawarPindah = false;
        $this->kamarBaru = '';
        $this->resetValidation();
    }

    public function simpanPerpanjang(ReservasiService $layanan, KetersediaanKamar $ketersediaan): void
    {
        Gate::authorize('manage-reservations');
        $this->validate(['keluar' => 'required|date_format:Y-m-d'], ['keluar.*' => 'Pilih tanggal check-out baru.']);
        $b = $this->baris();
        $keluarBaru = CarbonImmutable::parse($this->keluar);
        // Tamu sedang menginap dan kamarnya sudah dipesan tamu lain pada tanggal tambahan: tawarkan pindah kamar
        if ($b->status === 'checked_in' && $b->room_id && $keluarBaru->gt($b->check_out_date)
            && $ketersediaan->dipesanMulai($b->room_id, CarbonImmutable::parse($b->check_out_date), $keluarBaru, $b->reservation_id)) {
            $this->tawarPindah = true;
            $this->kamarBaru = '';
            $this->resetValidation();

            return;
        }
        $layanan->perpanjang($b, $keluarBaru, Auth::user());
        $this->selesai('Masa menginap diperpanjang.');
    }

    /** Perpanjang bentrok: ubah tanggal ke malam terakhir yang masih bisa di kamar sekarang (lalu FO menekan Perpanjang). */
    public function pakaiBatasKamar(KetersediaanKamar $ketersediaan): void
    {
        Gate::authorize('manage-reservations');
        $b = $this->baris();
        if (! $b->room_id || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->keluar)) {
            return;
        }
        $batas = $ketersediaan->dipesanMulai($b->room_id, CarbonImmutable::parse($b->check_out_date), CarbonImmutable::parse($this->keluar), $b->reservation_id);
        if ($batas && $batas->gt($b->check_out_date)) {
            $this->keluar = $batas->toDateString();
            $this->updatedKeluar();
        }
    }

    public function simpanPindahPerpanjang(ReservasiService $layanan, NotifikasiReservasi $notifikasi): void
    {
        Gate::authorize('manage-reservations');
        $this->validate(['keluar' => 'required|date_format:Y-m-d', 'kamarBaru' => 'required|integer'],
            ['keluar.*' => 'Pilih tanggal check-out baru.', 'kamarBaru.*' => 'Pilih kamar tujuan.']);
        $b = $this->baris();
        $lama = $b->room?->room_number;
        $keluarBaru = CarbonImmutable::parse($this->keluar);
        $baru = $layanan->pindahDanPerpanjang($b, Room::findOrFail((int) $this->kamarBaru), $keluarBaru, Auth::user());
        $nomor = $baru->room->room_number;
        $notifikasi->reservasiDiubah($this->terpilih(), ['menginap diperpanjang sampai '.$keluarBaru->translatedFormat('j M Y')." dan pindah dari Kamar {$lama} ke Kamar {$nomor}"]);
        $this->selesai("Tamu pindah ke Kamar {$nomor} dan menginap sampai ".$keluarBaru->translatedFormat('j M Y').'.');
    }

    public function simpanPindah(ReservasiService $layanan): void
    {
        Gate::authorize('manage-reservations');
        $this->validate(['kamarBaru' => 'required|integer', 'alasan' => 'nullable|string|max:150'], ['kamarBaru.*' => 'Pilih kamar tujuan.']);
        $baru = $layanan->pindahKamar($this->baris(), Room::findOrFail((int) $this->kamarBaru), $this->alasan ?: null, Auth::user());
        $this->selesai('Tamu dipindah ke kamar '.$baru->room->room_number.'.');
    }

    public function simpanTerlambat(ReservasiService $layanan): void
    {
        Gate::authorize('manage-reservations');
        $this->simpanTerlambatUntuk($this->terpilih(), $layanan);
        $this->selesai('Perkiraan tiba dicatat.');
    }

    private function selesai(string $pesan): void
    {
        $this->tutupAksi();
        $this->dispatch('toast', teks: $pesan);
    }

    private function terpilih(): Reservation
    {
        return Reservation::with(['rooms.room', 'rooms.roomType', 'customer', 'institution', 'request', 'stayInvoice.payments', 'logs.changedBy'])
            ->findOrFail($this->selectedId);
    }

    private function baris(): ReservationRoom
    {
        return ReservationRoom::where('reservation_id', $this->selectedId)->findOrFail($this->barisId);
    }

    protected function areaDenyut(): array
    {
        return ['reservasi', 'pembayaran'];
    }

    protected function sedangSibuk(): bool
    {
        return $this->aksi !== '' || $this->batalLaundryId !== null;
    }

    /**
     * Pilihan pindah kamar untuk perpanjangan yang bentrok: kamar kosong dari hari ini sampai tanggal keluar baru
     * (tipe dan jenis kasur yang sama dulu), hanya kamar Siap yang bisa dipilih, beserta pratinjau biaya kamar yang dipilih.
     */
    private function tawaranPindah(Reservation $r): ?array
    {
        $b = $r->rooms->firstWhere('id', $this->barisId);
        if (! $b || ! $b->room_id || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->keluar)) {
            return null;
        }
        $ketersediaan = app(KetersediaanKamar::class);
        $keluarLama = CarbonImmutable::parse($b->check_out_date);
        $keluarBaru = CarbonImmutable::parse($this->keluar);
        $kasur = $b->room?->bed_type;
        // Tamu pindah sekarang: hanya kamar yang kosong sampai tanggal keluar baru dan sudah Siap (tanpa label status kamar)
        $kandidat = $ketersediaan->kamarBebas(today(), $keluarBaru, null, $r->id)->reject(fn ($x) => $x->id === $b->room_id)
            ->where('status', 'available')
            ->sortBy(fn ($x) => [$x->room_type_id === $b->room_type_id ? 0 : 1, $x->bed_type === $kasur ? 0 : 1, strlen($x->room_number), $x->room_number])
            ->values();
        $harga = $kandidat->pluck('room_type_id')->unique()->mapWithKeys(fn ($t) => [$t => ReservasiService::hargaPindahPerpanjang($b, $t)]);
        $pilih = $kandidat->firstWhere('id', (int) $this->kamarBaru);
        $pratinjau = null;
        if ($pilih && $pilih->status === 'available') {
            // Perubahan total kamar: baris lama berhenti hari ini, baris baru dari hari ini sampai tanggal keluar baru
            $berhenti = $b->replicate()->fill(['check_out_date' => today()->toDateString()]);
            $lanjut = new ReservationRoom(['check_in_date' => today()->toDateString(), 'check_out_date' => $keluarBaru->toDateString(),
                'price_per_night' => $harga[$pilih->room_type_id], 'discount_type' => $b->discount_type, 'discount_value' => $b->discount_value]);
            $pratinjau = ['nomor' => $pilih->room_number, 'harga' => $harga[$pilih->room_type_id], 'tipeSama' => $pilih->room_type_id === $b->room_type_id,
                'selisih' => $berhenti->biaya() + $lanjut->biaya() - $b->biaya()];
        }

        return [
            'nomor' => $b->room->room_number,
            'dipesanMulai' => $ketersediaan->dipesanMulai($b->room_id, $keluarLama, $keluarBaru, $r->id),
            'keluarLama' => $keluarLama,
            'keluarBaru' => $keluarBaru,
            'malamTambahan' => (int) $keluarLama->diffInDays($keluarBaru),
            'kandidat' => $kandidat,
            'harga' => $harga,
            'tipeBaris' => $b->room_type_id,
            'kasur' => $kasur,
            'pratinjau' => $pratinjau,
        ];
    }

    public function render(ReservasiService $layanan): View
    {
        $r = $this->terpilih();
        $kamarPindah = collect();
        $kasurPindah = null;
        $kurangPindah = [];
        if ($this->aksi === 'pindah' && $this->barisId) {
            $b = $r->rooms->firstWhere('id', $this->barisId);
            // Kamar dengan tipe dan jenis kasur yang sama didahulukan
            $kasurPindah = $b->room?->bed_type;
            $kamarPindah = app(KetersediaanKamar::class)->kamarBebas(today(), CarbonImmutable::parse($b->check_out_date), null, $r->id)
                ->where('status', 'available')
                ->sortBy(fn ($k) => [$k->room_type_id === $b->room_type_id ? 0 : 1, $k->bed_type === $kasurPindah ? 0 : 1, strlen($k->room_number), $k->room_number])->values();
            // Kamar tujuan yang menampung lebih sedikit tamu daripada kasur pesanan (tipe bisa berbeda)
            if ($kasurPindah) {
                $tipePindah = RoomType::whereIn('id', $kamarPindah->pluck('room_type_id')->unique())->get()->keyBy('id');
                $pesanan = $b->roomType->kapasitasKasur($kasurPindah);
                $kurangPindah = $kamarPindah->mapWithKeys(fn ($k) => [$k->id => $tipePindah[$k->room_type_id]->kurangDari($k->bed_type, $pesanan)])->all();
            }
        }

        // Kamar instansi yang sudah ditetapkan lalu diblok perbaikan: lencana "Perlu kamar pengganti"
        $diblok = SaranKamar::kamarDiblok();
        $perluPengganti = $r->rooms->filter(fn ($b) => SaranKamar::perluPengganti($b, $diblok, $r))->pluck('id')->all();
        $calonGanti = $this->aksi === 'ganti' && ($b = $r->rooms->firstWhere('id', $this->barisId))
            ? app(SaranKamar::class)->calonPengganti($b) : null;

        $folio = $r->status === 'checked_in' ? app(FolioService::class)->rincian($r) : null;
        // Laundry tagihan kamar yang belum ditimbang (baris folio "perkiraan"), dikunci deskripsi folio: tombol Batalkan
        // hanya untuk gate view-laundry dan pesanan yang boleh dibatalkan LaundryService::batalkan
        $laundryBatal = $folio && Gate::allows('view-laundry')
            ? ServiceOrder::with('items.service', 'invoice')->whereIn('reservation_room_id', $r->rooms->pluck('id'))->where('status', 'pending')->get()
                ->filter(fn (ServiceOrder $o) => $o->jenisLayanan() === 'laundry')
                ->mapWithKeys(fn (ServiceOrder $o) => [FolioService::deskripsiPesanan($o) => $o])
            : collect();
        $batalLaundry = $this->batalLaundryId ? ServiceOrder::with('items.service')->find($this->batalLaundryId) : null;

        return view('livewire.staf.reservasi.detail-reservasi', [
            'laundryBatal' => $laundryBatal,
            'batalLaundry' => $batalLaundry,
            'perluPengganti' => $perluPengganti,
            'calonGanti' => $calonGanti,
            'bolehGanti' => Gate::allows('approve-reservations') && $r->institution_id !== null,
            'tawaran' => $this->aksi === 'perpanjang' && $this->tawarPindah && $this->barisId ? $this->tawaranPindah($r) : null,
            'r' => $r,
            'bolehKelola' => Gate::allows('manage-reservations'),
            'bolehUbah' => $r->status === 'confirmed' && $r->kamarBerlaku()->every(fn ($k) => $k->status === 'booked'),
            // Instansi aturan baru: Ubah reservasi lewat Manager (UbahInstansi); FO melihat tombolnya dan mendapat pesan
            'ubahInstansi' => ReservasiService::aturanInstansiBaru($r),
            'bolehUbahInstansi' => Gate::allows('approve-reservations'),
            'bolehBatal' => in_array($r->status, ['pending_payment', 'waiting_approval', 'confirmed'], true) && ! $r->rooms->contains('status', 'checked_in'),
            'pengembalian' => $layanan->pengembalian($r),
            // Tamu datang terlambat: reservasi terkonfirmasi yang belum check-in, atau rombongan yang sebagian kamarnya belum check-in
            'bolehTerlambat' => ($r->status === 'confirmed' && $r->rooms->contains('status', 'booked')
                && ! $r->rooms->contains(fn ($b) => in_array($b->status, ['checked_in', 'checked_out'], true))) || ReservasiService::bolehCheckInSusulan($r),
            // Datang sebagian: lencana "n kamar belum check-in" (mulai jam check-out H+1), check-in susulan, dan Lepas kamar
            'belumCheckIn' => ReservasiService::kamarBelumCheckIn($r)->pluck('id')->all(),
            'susulan' => ReservasiService::bolehCheckInSusulan($r),
            'bolehLepas' => Gate::allows('release-room') && ReservasiService::bolehCheckInSusulan($r),
            'kamarPindah' => $kamarPindah,
            'kasurPindah' => $kasurPindah,
            'kurangPindah' => $kurangPindah,
            // Kartu profil CRM: segmen, kunjungan ke-berapa, dan rekomendasi (bila minimal 2 kunjungan)
            'profilPemesan' => $r->customer && ProfilPelanggan::pribadi($r) ? [
                'profil' => $p = app(ProfilPelanggan::class)->untuk($r->customer),
                'label' => ProfilPelanggan::labelKunjungan(app(ProfilPelanggan::class)->kunjunganKe($r), $p['kunjungan']['rombongan'] > 0),
                'tautan' => Gate::allows('view-customers') ? route('staf.pelanggan', ['lihat' => $r->customer_id]) : null,
            ] : null,
            'profilInstansi' => $r->institution && ! ProfilPelanggan::pribadi($r)
                ? ['instansi' => $r->institution, 'profil' => app(ProfilPelanggan::class)->untukInstansi($r->institution),
                    'tautan' => Gate::allows('manage-institutions') ? route('staf.pelanggan.instansi', ['buka' => $r->institution_id]) : null] : null,
            'namaTipe' => RoomType::pluck('name', 'id'),
            // Kirim ulang manual: setelah uang muka diterima, pesannya berisi tautan nota
            'waUlang' => WhatsAppService::tautan($r->customer?->phone, $r->dpDibayar() > 0
                ? app(NotifikasiReservasi::class)->teksUangMukaDiterima($r)
                : app(NotifikasiReservasi::class)->teksDibuat($r)),
            'buktiBerlaku' => BuktiInstansi::berlaku($r),
            // Biaya tambahan sudah terlihat selama menginap, tidak baru diketahui saat check-out
            'folio' => $folio,
            // Nota periode menginap panjang instansi yang sudah terbit (tetap tampil setelah check-out)
            'periode' => $r->institution_id ? app(FolioService::class)->daftarPeriode($r) : collect(),
            'urlNota' => $r->stayInvoice && $r->stayInvoice->status !== 'cancelled' ? app(NotaPdf::class)->tautan($r->stayInvoice) : null,
            'urlDaftar' => route('staf.reservasi'),
        ])->layout('components.layouts.staf', ['title' => $r->reservation_code, 'grup' => 'Reservasi', 'induk' => ['Daftar Reservasi', route('staf.reservasi')]]);
    }
}
