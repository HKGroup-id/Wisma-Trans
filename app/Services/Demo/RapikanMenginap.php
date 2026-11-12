<?php

namespace App\Services\Demo;

use App\Enums\RoomStatus;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Services\Kamar\RoomStatusService;
use App\Services\Keuangan\PembayaranService;
use App\Services\Reservasi\CheckOutService;
use App\Services\Reservasi\FolioService;
use App\Services\SmartCleaning\PembagianTugasService;
use App\Services\SmartCleaning\TugasHousekeepingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Perintah demo:rapikan-menginap. Reservasi yang masih checked_in padahal tanggal keluarnya sudah lewat di-check-out
 * lewat CheckOutService pada tanggal keluarnya pukul jam check-out (waktu dibekukan, jadi tanpa biaya terlambat):
 * pesanan tagihan kamar yang tertinggal ditandai diserahkan, tamu umum melunasi tunai lewat PembayaranService,
 * instansi kredit menjadi piutang seperti check-out biasa, lalu kamar dibersihkan menjadi Siap dua jam kemudian.
 */
class RapikanMenginap
{
    public const CATATAN_PESANAN = 'Dirapikan: data demo';

    public const CATATAN_BAYAR = 'Pelunasan data demo';

    public const CATATAN_BERSIH = 'Dibersihkan (data demo)';

    /** Pesanan tagihan kamar yang belum diserahkan; spesifikasi menyebut pending/ready, in_progress ikut supaya tidak tertinggal. */
    private const PESANAN_TERBUKA = ['pending', 'in_progress', 'ready'];

    public function __construct(
        private CheckOutService $checkOut,
        private PembayaranService $pembayaran,
        private RoomStatusService $statusKamar,
        private FolioService $folio,
        private TugasHousekeepingService $tugas,
    ) {}

    /** @return Collection<int, Reservation> */
    public function sasaran(): Collection
    {
        $hari = today()->toDateString();

        return Reservation::with('rooms.room', 'customer', 'institution')->where('status', 'checked_in')
            ->whereHas('rooms', fn ($q) => $q->where('status', 'checked_in')->whereDate('check_out_date', '<', $hari))
            ->orderBy('id')->get();
    }

    /**
     * Rencana satu reservasi tanpa mengubah data: kamar yang lewat tanggal, total nota, sisa yang dilunasi tunai,
     * dan piutang (instansi kredit), dihitung pada jam check-out tanggal keluar terakhir tanpa biaya terlambat.
     *
     * @return array{kode: string, kamar: list<string>, total: float, sisa: float, piutang: float, pesanan: int, tindakan: string}
     */
    public function rencana(Reservation $r): array
    {
        $lewat = $this->kamarLewat($r);
        $ids = $lewat->pluck('id')->all();
        $saat = FolioService::batasKeluar($lewat->sortBy('check_out_date')->last());
        $f = WaktuDemo::pada($saat, fn () => $this->folio->rincian($r, $saat, ['kamar' => $ids, 'keluar_awal' => 'dipakai', 'bebas_terlambat' => $ids]));
        $pesanan = $this->pesananTerbuka($r)->count();
        $tanggal = $lewat->map(fn ($b) => $b->check_out_date->toDateString())->unique()->count();

        $tindakan = collect([
            $pesanan ? "{$pesanan} pesanan ditandai diserahkan" : null,
            $f['sisa'] > 0 ? 'lunasi tunai '.FolioService::rp($f['sisa']) : null,
            $f['piutang'] > 0 ? 'piutang '.FolioService::rp($f['piutang']) : null,
            'check-out '.$lewat->count().' kamar'.($tanggal > 1 ? " ({$tanggal} tanggal)" : '').' tanpa biaya terlambat',
            'kamar → Siap',
        ])->filter()->join(', ');

        return [
            'kode' => $r->reservation_code,
            'kamar' => $lewat->map(fn ($b) => (string) $b->room?->room_number)->all(),
            'total' => (float) $f['total'],
            'sisa' => (float) $f['sisa'],
            'piutang' => (float) $f['piutang'],
            'pesanan' => $pesanan,
            'tindakan' => ucfirst($tindakan),
        ];
    }

    /**
     * Rapikan satu reservasi dalam satu transaksi. Kamar dengan tanggal keluar berbeda di-check-out berurutan, masing-masing
     * pada tanggal keluarnya.
     *
     * @return array{kamarSiap: list<string>, piutang: float, catatan: list<string>}
     */
    public function jalankan(Reservation $r): array
    {
        $fo = self::stafFrontOffice();
        $hk = PembagianTugasService::stafHousekeeping()->first();
        $kamarSiap = [];
        $catatan = [];

        DB::transaction(function () use ($r, $fo, $hk, &$kamarSiap, &$catatan) {
            foreach ($this->pesananTerbuka($r) as $o) {
                $o->update(['status' => 'delivered', 'note' => mb_substr(collect([$o->note, self::CATATAN_PESANAN])->filter()->join(' · '), 0, 255)]);
            }

            foreach ($this->kamarLewat($r)->groupBy(fn ($b) => $b->check_out_date->toDateString())->sortKeys() as $baris) {
                $saat = FolioService::batasKeluar($baris->first());
                $ids = $baris->pluck('id')->all();
                WaktuDemo::pada($saat, function () use ($r, $ids, $saat, $fo) {
                    $r = $r->fresh();
                    $akhir = $r->rooms()->where('status', 'checked_in')->count() === count($ids);
                    if ($akhir) {
                        $this->lunasi($r, $ids, $saat, $fo);
                    }
                    $this->checkOut->proses($r, $ids, ['keluar_awal' => 'dipakai', 'ktp_kembali' => true], $fo);
                });

                // Dibersihkan dua jam setelah check-out: Kosong-kotor → Sedang dibersihkan → Siap
                foreach ($baris as $b) {
                    $room = Room::find($b->room_id);
                    if ($room?->status !== RoomStatus::VacantDirty) {
                        $catatan[] = "Kamar {$room?->room_number} tidak Kosong-kotor setelah check-out ({$room?->status->label()}), dibiarkan";

                        continue;
                    }
                    $pesan = null;
                    foreach ([[RoomStatus::Cleaning, 90], [RoomStatus::Available, 120]] as [$status, $menit]) {
                        WaktuDemo::pada($saat->copy()->addMinutes($menit), function () use ($room, $status, $hk, &$pesan) {
                            $pesan = $this->statusKamar->change($room, $status, self::CATATAN_BERSIH, $hk);
                            if ($hk) {
                                $this->tugas->sinkron($room, $room->fresh()->status, $hk);
                            }
                        });
                    }
                    // Laporan kerusakan penahan: RoomStatusService menahan kamar di Perbaikan
                    if ($pesan) {
                        $catatan[] = $pesan;
                    } else {
                        $kamarSiap[] = $room->room_number;
                    }
                }
            }
        });

        $piutang = (float) Invoice::where('reservation_id', $r->id)->where('payment_term', 'credit')->where('status', '!=', 'cancelled')->get()
            ->sum(fn (Invoice $n) => $n->sisa());

        return ['kamarSiap' => $kamarSiap, 'piutang' => $piutang, 'catatan' => $catatan];
    }

    /** User Front Office aktif pertama: penerima pelunasan dan pelaksana check-out. */
    public static function stafFrontOffice(): User
    {
        return User::where('is_active', true)->whereHas('roles', fn ($q) => $q->where('code', 'front_office'))->orderBy('id')->first()
            ?? throw new RuntimeException('Tidak ada user Front Office aktif.');
    }

    /** Tamu umum: sisa nota yang dibayar di meja dilunasi tunai sebelum check-out; nota kredit instansi dibiarkan. */
    private function lunasi(Reservation $r, array $ids, Carbon $saat, User $fo): void
    {
        $f = $this->folio->rincian($r, $saat, ['kamar' => $ids, 'keluar_awal' => 'dipakai', 'bebas_terlambat' => $ids]);
        foreach ($f['nota'] as $jenis => $ringkas) {
            if ($ringkas['termin'] !== 'immediate' || $ringkas['sisa'] <= 0) {
                continue;
            }
            $nota = $this->checkOut->siapkanNota($r, $jenis, $fo);
            $this->pembayaran->catatManual($nota, (float) $ringkas['sisa'], 'cash', 'settlement', $fo, self::CATATAN_BAYAR);
        }
    }

    /** @return Collection<int, ReservationRoom> */
    private function kamarLewat(Reservation $r): Collection
    {
        return $r->rooms()->with('room')->where('status', 'checked_in')->whereDate('check_out_date', '<', today()->toDateString())->orderBy('id')->get();
    }

    /** @return Collection<int, ServiceOrder> */
    private function pesananTerbuka(Reservation $r): Collection
    {
        return ServiceOrder::whereIn('reservation_room_id', $r->rooms()->select('id'))->where('payment_mode', 'charge_to_room')
            ->whereIn('status', self::PESANAN_TERBUKA)->orderBy('id')->get();
    }
}
