<?php

namespace App\Services\Reservasi;

use App\Enums\RoomStatus;
use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\User;
use App\Services\Dashboard\RingkasanDashboard;
use App\Services\Kamar\RoomStatusService;
use App\Services\Keuangan\NotaService;
use App\Services\Keuangan\PembayaranService;
use App\Services\Keuangan\PiutangService;
use App\Services\Keuangan\TagihanBulananService;
use App\Services\Notifikasi\NotifikasiReservasi;
use App\Services\Pelanggan\ProfilPelanggan;
use App\Services\SmartCleaning\TugasHousekeepingService;
use App\Support\KunciAksi;
use App\Support\Nomor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Check-out: semua biaya (kamar, layanan tagihan kamar, terlambat) digabung ke nota, sisa tagihan dilunasi
 * (instansi kredit boleh piutang), kamar dikosongkan menjadi Kosong-kotor, dan KTP dikembalikan.
 * Boleh sebagian kamar; reservasi selesai saat kamar terakhir keluar, dan layanan digabung hanya pada saat itu.
 */
class CheckOutService
{
    public function __construct(
        private FolioService $folio,
        private NotaService $nota,
        private RoomStatusService $statusKamar,
        private ReservasiService $reservasi,
    ) {}

    /**
     * Opsi: bebas_terlambat = id baris => alasan pembebasan;
     * ktp_kembali = KTP yang ditahan sudah dikembalikan.
     *
     * @param  list<int>  $kamarIds  baris reservasi yang keluar
     *                               Check-out sebelum tanggal keluar selalu menagih penuh sesuai malam yang dipesan; kamarnya tetap dilepas (Kosong-kotor) dan
     *                               bisa dijual lagi untuk malam sisanya (baris yang sudah check-out tidak menahan kamar di KetersediaanKamar).
     * @param  array{bebas_terlambat?: array<int, string>, ktp_kembali?: bool}  $opsi
     * @return array{akhir: bool, lebih: float}
     */
    public function proses(Reservation $r, array $kamarIds, array $opsi, User $oleh): array
    {
        return KunciAksi::jalankan('checkout:reservasi:'.$r->id, 60, fn () => $this->prosesTanpaKunci($r, $kamarIds, $opsi, $oleh));
    }

    private function prosesTanpaKunci(Reservation $r, array $kamarIds, array $opsi, User $oleh): array
    {
        $kamarIds = array_values(array_unique(array_map('intval', $kamarIds)));
        if ($kamarIds === []) {
            throw ValidationException::withMessages(['kamar' => 'Pilih kamar yang check-out.']);
        }
        $bebas = collect($opsi['bebas_terlambat'] ?? [])->map(fn ($a) => trim((string) $a));

        $hasil = DB::transaction(function () use ($r, $kamarIds, $opsi, $oleh, $bebas) {
            $r = Reservation::whereKey($r->id)->lockForUpdate()->first();
            if ($r?->status !== 'checked_in') {
                throw ValidationException::withMessages(['status' => 'Reservasi ini tidak sedang menginap.']);
            }
            $menginap = ReservationRoom::with('room')->where('reservation_id', $r->id)->where('status', 'checked_in')->lockForUpdate()->get();
            $keluar = $menginap->whereIn('id', $kamarIds);
            if ($keluar->count() !== count($kamarIds)) {
                throw ValidationException::withMessages(['kamar' => 'Ada kamar yang tidak sedang ditempati.']);
            }
            $akhir = $keluar->count() === $menginap->count();
            $saat = now();
            $hari = today();

            if ($akhir && $r->id_card_held && empty($opsi['ktp_kembali'])) {
                throw ValidationException::withMessages(['ktp' => 'Kembalikan KTP tamu, lalu centang "KTP sudah dikembalikan".']);
            }
            $penghalang = collect($this->folio->rincian($r, $saat, ['kamar' => $kamarIds])['penghalang'])
                ->reject(fn ($p) => str_starts_with($p, 'Sisa tagihan'));
            if ($penghalang->isNotEmpty()) {
                throw ValidationException::withMessages(['status' => $penghalang->join('. ').'.']);
            }

            // Biaya terlambat: pembebasan wajib beralasan
            $terlambat = $keluar->filter(fn (ReservationRoom $b) => $saat->gt(FolioService::batasKeluar($b)));
            foreach ($terlambat as $b) {
                if ($bebas->has($b->id) && $bebas[$b->id] === '') {
                    throw ValidationException::withMessages(["alasan.{$b->id}" => "Isi alasan pembebasan biaya terlambat Kamar {$b->room?->room_number}."]);
                }
            }

            $notaKamar = $this->siapkanNota($r, 'stay', $oleh);
            $catatan = [];

            foreach ($keluar as $b) {
                $nomor = $b->room?->room_number;
                // Keluar lebih awal: tetap ditagih penuh sesuai malam yang dipesan (tanggal keluar pesanan tidak diubah)
                if ($hari->lt($b->check_out_date)) {
                    $catatan[] = "Kamar {$nomor} keluar lebih awal (dipesan sampai {$b->check_out_date->translatedFormat('j M')}), ditagih sesuai malam yang dipesan";
                }
                $b->status = 'checked_out';
                $b->actual_check_out_at = $saat;
                $b->save();
            }
            $r->unsetRelation('rooms');
            // Malam yang sudah masuk nota periode menginap panjang tidak ditagih lagi
            $this->nota->susunKamar($notaKamar, $r, $this->folio->awalBelumDitagih($r));

            foreach ($terlambat as $b) {
                $nomor = $b->room?->room_number;
                if ($bebas->has($b->id)) {
                    $this->reservasi->catat($r, $r->status, $oleh, "Biaya terlambat Kamar {$nomor} dibebaskan: {$bebas[$b->id]}");

                    continue;
                }
                $notaKamar->items()->create([
                    'item_type' => 'late_checkout',
                    'description' => "Terlambat check-out Kamar {$nomor}",
                    'service_date' => $hari->toDateString(),
                    'quantity' => 1,
                    'unit_price' => FolioService::biayaTerlambat(),
                    'subtotal' => FolioService::biayaTerlambat(),
                ]);
            }

            $notaSemua = collect([$notaKamar]);
            if ($akhir) {
                // Penggabungan layanan hanya saat kamar terakhir keluar, supaya nota tidak terbelah
                $tujuan = FolioService::skemaLayanan($r) === 'satu_nota' ? $notaKamar : $this->siapkanNota($r, 'service', $oleh);
                $notaSemua->push($tujuan);
                foreach ($this->folio->pesananBelumBernota($r) as $o) {
                    $laundry = $o->jenisLayanan() === 'laundry';
                    $total = (float) $o->items->sum('subtotal');
                    $kg = (float) $o->items->sum('quantity');
                    $tujuan->items()->create([
                        'item_type' => $laundry ? 'laundry' : 'fnb',
                        'description' => FolioService::deskripsiPesanan($o),
                        'service_date' => $o->order_date->toDateString(),
                        'quantity' => $laundry ? $kg : 1,
                        'unit_price' => $laundry && $kg > 0 ? round($total / $kg, 2) : $total,
                        'subtotal' => $total,
                    ]);
                    $o->update(['invoice_id' => $tujuan->id]);
                }
            }
            $notaSemua = $notaSemua->unique('id')->map(fn (Invoice $n) => $this->nota->hitungUlang($n->fresh()));

            // Syarat lunas: nota yang dibayar langsung tidak boleh bersisa saat kamar terakhir keluar
            if ($akhir) {
                $sisa = $notaSemua->where('payment_term', 'immediate')->sum(fn (Invoice $n) => $n->sisa());
                if ($sisa > 0) {
                    throw ValidationException::withMessages(['status' => 'Sisa tagihan '.FolioService::rp($sisa).' belum dibayar.']);
                }
            }

            foreach ($keluar as $b) {
                $room = $b->room;
                if ($room && $room->status->canTransitionTo(RoomStatus::VacantDirty)) {
                    $this->statusKamar->change($room, RoomStatus::VacantDirty, 'Check-out '.$r->reservation_code, $oleh, 'check-out');
                    app(TugasHousekeepingService::class)->sinkron($room, $room->fresh()->status, $oleh);
                }
            }

            if ($akhir) {
                if ($r->id_card_held) {
                    $this->reservasi->catat($r, null, $oleh, 'KTP atas nama '.($r->id_card_holder_name ?: $r->customer?->full_name).' dikembalikan', 'id_card_returned');
                    $r->id_card_held = false;
                }
                $r->status = 'checked_out';
                $r->save();
                $this->reservasi->catat($r, 'checked_out', $oleh, collect(['Check-out', ...$catatan])->join('; '));
            } else {
                $this->reservasi->catat($r, $r->status, $oleh, collect(['Check-out sebagian: Kamar '.$keluar->map(fn ($b) => $b->room?->room_number)->join(', '), ...$catatan])->join('; '));
            }
            $notaSemua->each(fn (Invoice $n) => $this->nota->hitungUlang($n));
            // Lebih bayar (misalnya keluar lebih awal) masuk antrean pengembalian dana; tidak dobel dengan yang sudah ada
            if ($akhir) {
                $notaSemua->each(fn (Invoice $n) => app(PembayaranService::class)->ajukanKelebihan($n, 'Lebih bayar saat check-out '.$r->reservation_code));
            }

            return ['akhir' => $akhir, 'lebih' => (float) $notaSemua->sum(fn (Invoice $n) => max(0, (float) $n->paid_amount - (float) $n->total_amount))];
        });
        // Profil CRM (jumlah kunjungan, kamar favorit) langsung memuat check-out ini
        ProfilPelanggan::lupakan($r->customer_id, $r->institution_id);
        // Nota check-out menambah pendapatan diakui bulan ini di Dashboard
        RingkasanDashboard::lupakanBulan();

        if ($hasil['akhir']) {
            try {
                app(NotifikasiReservasi::class)->terimaKasih($r->fresh());
            } catch (Throwable $e) {
                Log::warning('Pesan terima kasih check-out gagal dikirim', ['reservasi' => $r->reservation_code, 'pesan' => $e->getMessage()]);
            }
            $this->tagihanInstansi($r->fresh('institution'));
        }

        return $hasil;
    }

    /**
     * Setelah check-out terakhir instansi kredit: tagihan bulanan langsung disusun ke draft periode berjalan; jatuh tempo
     * setelah check-out menunggu diterbitkan. Keduanya baru dikirim ke instansi setelah Manager menekan Terbitkan, dan
     * Manager diberi tahu. Gagal di sini tidak membatalkan check-out: nota tetap ikut draft tanggal tagih berikutnya.
     */
    private function tagihanInstansi(Reservation $r): void
    {
        try {
            match (FolioService::terminMenginap($r) === 'credit' || FolioService::terminLayanan($r) === 'credit' ? FolioService::skemaTagih($r) : null) {
                'monthly_fixed_date' => $r->institution ? app(TagihanBulananService::class)->susunSaatCheckOut($r->institution) : null,
                'due_after_checkout' => app(PiutangService::class)->kabariMenungguTerbit($r),
                default => null,
            };
        } catch (Throwable $e) {
            Log::warning('Tagihan instansi setelah check-out gagal disiapkan', ['reservasi' => $r->reservation_code, 'pesan' => $e->getMessage()]);
        }
    }

    /**
     * Nota folio yang dipakai check-out, dibuat bila belum ada. Nota menginap instansi mengikuti skema penagihan:
     * jatuh tempo setelah check-out (kredit, status open dan due_date kosong = menunggu diterbitkan Manager; jatuh tempo
     * = tanggal terbit + TagihanBulananService::hariJatuhTempo, lihat PiutangService::terbitkanNota), tagihan bulanan
     * (kredit, due_date kosong, masuk draft), atau bayar langsung/upfront (seperti tamu umum, harus lunas).
     * Nota yang sudah diterbitkan atau sudah masuk tagihan bulanan tidak diubah lagi. Panggil di dalam transaksi.
     *
     * @param  string  $jenis  stay | service
     */
    public function siapkanNota(Reservation $r, string $jenis, ?User $oleh): Invoice
    {
        $r->loadMissing('institution');
        $nota = $jenis === 'stay' ? $this->folio->notaMenginap($r) : $this->folio->notaLayanan($r);
        $termin = $jenis === 'stay' ? FolioService::terminMenginap($r) : FolioService::terminLayanan($r);
        $instansi = $r->institution_id && ($jenis === 'stay' || FolioService::skemaLayanan($r) === 'dua_nota') ? $r->institution_id : null;
        $data = [
            'institution_id' => $instansi,
            'payment_term' => $termin,
            'due_date' => null,
        ];
        if ($termin === 'credit' && FolioService::skemaTagih($r) === 'due_after_checkout') {
            $data['status'] = 'open';
        }

        if ($nota && $nota->payment_term === 'credit' && ($nota->due_date !== null || $nota->billing_statement_id !== null)) {
            return $nota;
        }
        if ($nota) {
            if ($r->institution_id) {
                $nota->update($data);
            }

            return $nota;
        }

        $nota = Invoice::create([
            'invoice_number' => Nomor::nota(),
            'invoice_type' => $jenis,
            'customer_id' => $r->customer_id,
            'reservation_id' => $r->id,
            'issue_date' => today()->toDateString(),
            'status' => 'issued',
            'issued_by' => $oleh?->id,
            'note' => $jenis === 'service' ? FolioService::NOTA_LAYANAN.' '.$r->reservation_code : null,
            ...$data,
        ]);

        return $jenis === 'stay' ? $this->nota->susunKamar($nota, $r, $this->folio->awalBelumDitagih($r)) : $nota;
    }
}
