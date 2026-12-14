<?php

namespace App\Livewire\Tamu;

use App\Models\Reservation;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Reservasi\AksesReservasi;
use App\Services\Reservasi\FolioService;
use App\Services\Reservasi\ReservasiService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Tombol dan modal "Pilih tanggal baru" di kartu Ubah tanggal halaman status reservasi tamu (BPMN 4.2.2): tamu hanya mengubah
 * tanggal, paling lambat H-1 pukul jam check-in, sekali, jumlah malam tidak berkurang, tanggal baru paling lambat
 * reschedule_max_days. Tipe kamar dan jumlah tamu diubah Front Office (App\Livewire\Staf\Reservasi\UbahReservasi). Hanya
 * dipasang halaman status untuk pemesan yang membuka lewat token atau akunnya, selama ReservasiService::tamuBolehUbahTanggal.
 * Kalender (Alpine, x-tamu.rentang-tanggal sebaris) mengirim tanggal lewat pilihTanggal; ketersediaan dan total baru dihitung
 * dengan pratinjauUbah (dijalankan lalu dibatalkan, tidak menyimpan apa pun), jadi galat dan totalnya sama dengan saat disimpan.
 */
class UbahReservasi extends Component
{
    #[Locked]
    public int $reservasiId;

    public string $masuk = '';

    public string $keluar = '';

    /** Tombol simpan sudah ditekan sekali: tampilkan konfirmasi "Hanya bisa sekali." */
    public bool $yakin = false;

    public function mount(Reservation $reservasi): void
    {
        $this->reservasiId = $reservasi->id;
        $this->masuk = $reservasi->masuk()->toDateString();
        $this->keluar = $reservasi->keluar()->toDateString();
    }

    /** Tanggal dari kalender modal; keluar kosong = tamu baru memilih check-in. */
    public function pilihTanggal(string $masuk, string $keluar): void
    {
        $this->masuk = $masuk;
        $this->keluar = $keluar;
        $this->updated();
    }

    /** Check-in digeser: jumlah malam yang sedang dipilih dipertahankan. */
    public function updatingMasuk(string $baru): void
    {
        if (self::tanggalSah($baru) && self::tanggalSah($this->masuk) && self::tanggalSah($this->keluar)) {
            $malam = max(1, (int) CarbonImmutable::parse($this->masuk)->diffInDays(CarbonImmutable::parse($this->keluar), false));
            $this->keluar = CarbonImmutable::parse($baru)->addDays($malam)->toDateString();
        }
    }

    public function updated(): void
    {
        $this->yakin = false;
        $this->resetErrorBag();
    }

    public function simpan(ReservasiService $layanan, NotifikasiReservasi $notifikasi): void
    {
        if (! $this->yakin) {
            $this->yakin = true;

            return;
        }
        $r = $this->reservasi();
        // Lewat token: nomor WhatsApp pemesan harus sudah dikonfirmasi (halaman tidak memasang komponen ini sebelumnya)
        if (app(AksesReservasi::class)->perluVerifikasiHp($r, Auth::user())) {
            $this->yakin = false;
            $this->addError('masuk', AksesReservasi::PERLU_HP_KELOLA);

            return;
        }
        [$masuk, $keluar] = $this->tanggal();
        $rincian = $layanan->ubahReservasi($r, $masuk, $keluar, [], null);
        $r = $r->fresh();
        $notifikasi->reservasiDiubah($r, $rincian);
        session()->flash('status', self::pesanBerhasil($r));
        $this->redirect($r->urlStatus());
    }

    /** "Sab, 7 Nov – Min, 8 Nov 2026" (tahun sekali bila sama). */
    public static function rentangHari(CarbonInterface $masuk, CarbonInterface $keluar): string
    {
        return $masuk->translatedFormat($masuk->isSameYear($keluar) ? 'D, j M' : 'D, j M Y').' – '.$keluar->translatedFormat('D, j M Y');
    }

    /** "Tanggal reservasi berhasil diubah menjadi 5–7 Nov 2026. Sisa pembayaran Rp690.000 dilunasi di resepsionis." */
    public static function pesanBerhasil(Reservation $r): string
    {
        return 'Tanggal reservasi berhasil diubah menjadi '.ReservasiService::rentang($r->masuk(), $r->keluar()).'. '
            .'Sisa pembayaran '.FolioService::rp($r->stayInvoice?->sisa() ?? 0).' dilunasi di resepsionis.';
    }

    private function reservasi(): Reservation
    {
        return Reservation::with('rooms.room', 'rooms.roomType', 'logs', 'stayInvoice')->findOrFail($this->reservasiId);
    }

    public static function tanggalSah(string $t): bool
    {
        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) && CarbonImmutable::createFromFormat('!Y-m-d', $t)?->format('Y-m-d') === $t;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function tanggal(): array
    {
        if (! self::tanggalSah($this->masuk) || ! self::tanggalSah($this->keluar)) {
            throw ValidationException::withMessages(['tanggal' => 'Pilih tanggal check-in dan check-out.']);
        }

        return [CarbonImmutable::parse($this->masuk), CarbonImmutable::parse($this->keluar)];
    }

    public function render(ReservasiService $layanan): View
    {
        $r = $this->reservasi();

        // Ringkasan sebelum simpan: jumlah malam, total lama → baru, uang muka yang sudah dibayar, sisa
        $ringkasan = null;
        $galat = null;
        if (self::tanggalSah($this->masuk) && self::tanggalSah($this->keluar)) {
            try {
                [$masuk, $keluar] = $this->tanggal();
                $hasil = $layanan->pratinjauUbah($r, $masuk, $keluar, []);
                $ringkasan = ['total' => $hasil['total'], 'malam' => (int) $masuk->diffInDays($keluar), 'rentang' => ReservasiService::rentang($masuk, $keluar),
                    'rentangHari' => self::rentangHari($masuk, $keluar)];
            } catch (ValidationException $e) {
                $pesan = collect($e->errors())->flatten()->first();
                $galat = $pesan === 'Belum ada yang diubah.' ? null : $pesan;
            }
        }

        return view('livewire.tamu.ubah-reservasi', [
            'r' => $r,
            'ringkasan' => $ringkasan,
            'galat' => $galat,
            'totalLama' => (float) $r->stayInvoice?->total_amount,
            'dibayar' => (float) $r->stayInvoice?->paid_amount,
            'malamLama' => (int) $r->masuk()->diffInDays($r->keluar()),
            'maksMalam' => $r->instansi() ? ReservasiService::MAKS_MALAM_INSTANSI : ReservasiService::MAKS_MALAM,
            'batasUbah' => ReservasiService::batasUbahTanggal($r),
            'batasBaru' => ReservasiService::batasTanggalBaru($r),
        ]);
    }
}
