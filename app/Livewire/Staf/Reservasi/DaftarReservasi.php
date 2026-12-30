<?php

namespace App\Livewire\Staf\Reservasi;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Daftar Reservasi untuk Manager dan Front Office. Baris dibuka di halaman detail sendiri (DetailReservasi,
 * /staf/reservasi/{kode}); di sana FO mengubah, membatalkan, memperpanjang, memindahkan kamar, dan mencatat datang terlambat.
 */
class DaftarReservasi extends Component
{
    use DengarDenyut, WithPagination;

    #[Url(except: '')]
    public string $cari = '';

    /** aktif = belum selesai (menunggu, terkonfirmasi, menginap); atau satu status tertentu */
    #[Url(except: 'aktif')]
    public string $status = 'aktif';

    /** '' semua, perorangan, instansi, langsung */
    #[Url(except: '')]
    public string $jenis = '';

    /** Periode menginap: '' semua tanggal, atau salah satu kunci PERIODE; rentang memakai $dari/$sampai (Y-m-d). */
    #[Url(except: '')]
    public string $periode = '';

    #[Url(except: '')]
    public string $dari = '';

    #[Url(except: '')]
    public string $sampai = '';

    public const STATUS_AKTIF = ['pending_payment', 'waiting_approval', 'confirmed', 'checked_in'];

    public const PERIODE = ['hari-ini' => 'Hari ini', 'besok' => 'Besok', '7-hari' => '7 hari ke depan', 'bulan-ini' => 'Bulan ini',
        'bulan-lalu' => 'Bulan lalu', 'rentang' => 'Rentang sendiri'];

    /**
     * Tautan lama ?buka={id}[&ubah=…&kembali=check-in] (Kalender, Check-in, Papan Status Kamar) diteruskan ke halaman detail;
     * id yang tidak ada diabaikan.
     */
    #[Url(except: '')]
    public string $buka = '';

    public function mount(): void
    {
        Gate::authorize('view-reservations');
        $kode = ctype_digit($this->buka) ? Reservation::whereKey((int) $this->buka)->value('reservation_code') : null;
        $this->buka = '';
        if ($kode) {
            $this->redirect(self::urlDetail($kode, (string) request()->query('ubah', ''), (string) request()->query('kembali', '')), navigate: true);
        }
    }

    /** Alamat halaman detail; $ubah/$kembali untuk alur tamu datang lebih awal dari Check-in. */
    public static function urlDetail(string $kode, string $ubah = '', string $kembali = ''): string
    {
        return route('staf.reservasi.detail', array_filter(['kode' => $kode, 'ubah' => $ubah, 'kembali' => $kembali]));
    }

    public function updated(string $nama): void
    {
        if (in_array($nama, ['cari', 'status', 'jenis', 'periode', 'dari', 'sampai'], true)) {
            $this->resetPage();
        }
    }

    /** Terapkan pilihan periode dari lembar/panel periode ('' = semua tanggal). */
    public function terapkanPeriode(string $periode, string $dari = '', string $sampai = ''): void
    {
        [$this->periode, $this->dari, $this->sampai] = self::rapikanPeriode($periode, $dari, $sampai);
        $this->resetPage();
    }

    /** Jumlah reservasi bila periode ini diterapkan (saringan lain tetap), untuk tombol "Tampilkan n reservasi". */
    #[Renderless]
    public function hitungPeriode(string $periode, string $dari = '', string $sampai = ''): int
    {
        return $this->query(...self::rapikanPeriode($periode, $dari, $sampai))->count();
    }

    /** @return array{0: string, 1: string, 2: string} periode, dari, sampai yang sah (dari/sampai hanya untuk rentang) */
    public static function rapikanPeriode(string $periode, string $dari, string $sampai): array
    {
        if (! isset(self::PERIODE[$periode])) {
            return ['', '', ''];
        }
        if ($periode !== 'rentang') {
            return [$periode, '', ''];
        }
        $sah = fn (string $t) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $t) && strtotime($t) !== false ? $t : '';
        [$dari, $sampai] = [$sah($dari), $sah($sampai)];
        if ($dari === '' && $sampai === '') {
            return ['', '', ''];
        }
        // Salah satu kosong: pakai yang terisi untuk keduanya; terbalik: ditukar
        $dari = $dari ?: $sampai;
        $sampai = $sampai ?: $dari;

        return $dari > $sampai ? ['rentang', $sampai, $dari] : ['rentang', $dari, $sampai];
    }

    /**
     * Tanggal awal dan akhir (inklusif) satu periode, zona Asia/Makassar; null untuk semua tanggal.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    public static function rentangPeriode(string $periode, string $dari = '', string $sampai = ''): ?array
    {
        $hari = CarbonImmutable::now('Asia/Makassar')->startOfDay();

        return match ($periode) {
            'hari-ini' => [$hari, $hari],
            'besok' => [$hari->addDay(), $hari->addDay()],
            '7-hari' => [$hari, $hari->addDays(6)],
            'bulan-ini' => [$hari->startOfMonth(), $hari->endOfMonth()->startOfDay()],
            'bulan-lalu' => [$hari->subMonthNoOverflow()->startOfMonth(), $hari->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'rentang' => $dari !== '' && $sampai !== ''
                ? [CarbonImmutable::parse($dari, 'Asia/Makassar'), CarbonImmutable::parse($sampai, 'Asia/Makassar')] : null,
            default => null,
        };
    }

    /** "1–31 Des 2026", "30 Des 2026", "28 Des 2026 – 3 Jan 2027" (rentang inklusif). */
    public static function teksRentang(CarbonImmutable $awal, CarbonImmutable $akhir, bool $tahun = true): string
    {
        $f = $tahun ? 'j M Y' : 'j M';
        if ($awal->isSameDay($akhir)) {
            return $awal->translatedFormat($f);
        }
        if ($awal->isSameMonth($akhir)) {
            return $awal->day.'–'.$akhir->translatedFormat($f);
        }

        return $awal->translatedFormat($awal->isSameYear($akhir) ? 'j M' : $f).' – '.$akhir->translatedFormat($f);
    }

    /** Label tombol periode: "Semua tanggal", "Hari ini", "Desember 2026", "1–15 Des 2026". */
    public static function labelPeriode(string $periode, string $dari = '', string $sampai = ''): string
    {
        $r = self::rentangPeriode($periode, $dari, $sampai);

        return match (true) {
            $r === null => 'Semua tanggal',
            in_array($periode, ['bulan-ini', 'bulan-lalu'], true) => $r[0]->translatedFormat('F Y'),
            $periode === 'rentang' => self::teksRentang($r[0], $r[1]),
            default => self::PERIODE[$periode],
        };
    }

    /**
     * Pilihan lembar/panel periode dengan rentangnya di kanan ("Rab, 30 Des", "30 Des – 5 Jan").
     *
     * @return array<string, array{label: string, rentang: string}>
     */
    public static function pilihanPeriode(): array
    {
        $pilihan = ['' => ['label' => 'Semua tanggal', 'rentang' => '']];
        foreach (self::PERIODE as $kode => $label) {
            $r = $kode === 'rentang' ? null : self::rentangPeriode($kode);
            $pilihan[$kode] = ['label' => $label, 'rentang' => match (true) {
                $r === null => '',
                $r[0]->isSameDay($r[1]) => $r[0]->translatedFormat('D, j M'),
                default => self::teksRentang($r[0], $r[1], false),
            }];
        }

        return $pilihan;
    }

    protected function areaDenyut(): array
    {
        return ['reservasi', 'pembayaran'];
    }

    /** Query daftar dengan semua saringan; periode bisa diganti (pratinjau jumlah di lembar periode). */
    private function query(?string $periode = null, ?string $dari = null, ?string $sampai = null): Builder
    {
        $kata = trim($this->cari);
        $angka = preg_replace('/\D/', '', $kata);
        $rentang = self::rentangPeriode($periode ?? $this->periode, $dari ?? $this->dari, $sampai ?? $this->sampai);
        // Tanggal menginap sama dengan Reservation::masuk()/keluar(): baris kamar selain yang dibatalkan, semua baris bila
        // semuanya batal, atau tanggal pengajuan bila belum ada kamar. Ada malam di periode: masuk < akhir + 1 dan keluar > awal.
        $tanggal = fn (string $kolom, string $agg) => "COALESCE(
            (SELECT {$agg}(rr.{$kolom}) FROM reservation_rooms rr WHERE rr.reservation_id = reservations.id AND rr.status <> 'cancelled'),
            (SELECT {$agg}(rr.{$kolom}) FROM reservation_rooms rr WHERE rr.reservation_id = reservations.id),
            (SELECT rq.{$kolom} FROM reservation_requests rq WHERE rq.reservation_id = reservations.id LIMIT 1))";

        return Reservation::query()
            ->when($this->status === 'aktif', fn ($q) => $q->whereIn('status', self::STATUS_AKTIF))
            ->when(isset(Reservation::STATUS[$this->status]), fn ($q) => $q->where('status', $this->status))
            ->when($this->jenis === 'instansi', fn ($q) => $q->where(fn ($q) => $q->whereNotNull('institution_id')->orWhereHas('request')))
            ->when($this->jenis === 'perorangan', fn ($q) => $q->whereNull('institution_id')->whereDoesntHave('request')->where('booking_channel', 'online'))
            ->when($this->jenis === 'langsung', fn ($q) => $q->where('booking_channel', 'walk_in'))
            ->when($rentang, fn ($q) => $q->whereRaw($tanggal('check_in_date', 'MIN').' < ?', [$rentang[1]->addDay()->toDateString()])
                ->whereRaw($tanggal('check_out_date', 'MAX').' > ?', [$rentang[0]->toDateString()]))
            ->when($kata !== '', fn ($q) => $q->where(fn ($q) => $q->where('reservation_code', 'like', "%{$kata}%")
                ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', "%{$kata}%")
                    ->when(strlen($angka) >= 4, fn ($c) => $c->orWhere('phone', 'like', "%{$angka}%")))
                ->orWhereHas('institution', fn ($i) => $i->where('name', 'like', "%{$kata}%"))));
    }

    public function render(): View
    {
        [$this->periode, $this->dari, $this->sampai] = self::rapikanPeriode($this->periode, $this->dari, $this->sampai);
        $daftar = $this->query()
            ->with(['customer', 'institution', 'request', 'rooms.roomType', 'rooms.room', 'stayInvoice'])
            ->orderByDesc('id')
            ->paginate(15);
        $rentang = self::rentangPeriode($this->periode, $this->dari, $this->sampai);

        return view('livewire.staf.reservasi.daftar-reservasi', [
            'daftar' => $daftar,
            'bolehKelola' => Gate::allows('manage-reservations'),
            'labelPeriode' => self::labelPeriode($this->periode, $this->dari, $this->sampai),
            'teksPeriode' => $rentang ? self::teksRentang($rentang[0], $rentang[1]) : null,
            'pilihanPeriode' => self::pilihanPeriode(),
        ])->layout('components.layouts.staf', ['title' => 'Daftar Reservasi']);
    }
}
