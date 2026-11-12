<?php

namespace App\Services\Reservasi;

use App\Models\Invoice;
use App\Models\Reservation;
use App\Models\ReservationRoom;
use App\Models\RoomType;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\Setting;
use App\Models\User;
use App\Support\Nomor;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Tambahan pemesanan kamar: Extra bed (EXB01) dan Sarapan tambahan (SRP01), dipilih per kamar saat memesan.
 *
 * Tanpa tabel baru: satu pesanan layanan berdurasi per baris kamar (service_orders dengan service_start_date dan
 * service_end_date, kode TMB/2026/10/0001, ditagihkan ke kamar). Butirnya: jumlah = extra bed atau porsi per malam,
 * harga = harga layanan saat memesan, subtotal = jumlah × harga × malam. Tagihannya masuk nota menginap sebagai baris
 * amenity (Extra bed) dan fnb (Sarapan tambahan) dan disusun ulang setiap nota kamar disusun ulang (ubah tanggal,
 * perpanjang, pindah kamar, keluar lebih awal), jadi ikut uang muka, folio, check-out, nota, dan laporan pendapatan.
 *
 * Aturan: Extra bed maksimal extra_bed_max_qty per kamar (0 = tidak ditawarkan). Extra bed juga menambah daya tampung
 * kamar 1 dewasa per unit (RoomType::muatKasur). Sarapan tambahan mengikuti jumlah orang di kamar (maksSarapan): sebanyak
 * orang yang belum termasuk sarapan kamar (RoomType::sarapan), dengan atau tanpa extra bed.
 * Extra bed TIDAK termasuk sarapan; sarapan tamu extra bed dipesan terpisah sebagai Sarapan tambahan.
 * Judul, keterangan, dan teks harga untuk tamu ditulis di sini (bukan dari keterangan di tabel services) supaya sama
 * di semua halaman, pesan, dan nota.
 */
class TambahanKamar
{
    public const AWALAN_KODE = 'TMB/';

    /** Petunjuk netral saat Extra bed dipilih tanpa Sarapan tambahan. */
    public const PETUNJUK_SARAPAN = 'Tamu extra bed belum mendapat sarapan. Centang sarapan tambahan bila diperlukan.';

    /** Judul pilihan: 'extra' => "Extra bed", 'sarapan' => "Sarapan tambahan". */
    public const NAMA = ['extra' => 'Extra bed', 'sarapan' => 'Sarapan tambahan'];

    /** Keterangan pilihan untuk tamu. */
    public static function keterangan(string $jenis): string
    {
        return $jenis === 'sarapan'
            ? 'Satu kali sarapan untuk 1 orang, disajikan setiap pagi selama menginap.'
            : 'Kasur tambahan, maksimal '.self::maksExtraBed().' per kamar. Belum termasuk sarapan.';
    }

    /** Satu baris rincian: "Extra bed × 1 · 3 malam" atau "Sarapan tambahan · 2 orang × 3 malam". */
    public static function teksRincian(string $jenis, int $jumlah, int $malam): string
    {
        return $jenis === 'sarapan'
            ? self::NAMA['sarapan']." · {$jumlah} orang × {$malam} malam"
            : self::NAMA['extra']." × {$jumlah} · {$malam} malam";
    }

    public static function maksExtraBed(): int
    {
        return max(0, (int) Setting::get('extra_bed_max_qty', 1));
    }

    /**
     * Kekurangan sarapan satu kamar, dipisah antara tamu di kasur kamar dan orang di extra bed:
     *   diKasur     = min(dewasa, kapasitas dewasa kasur) + anak
     *   kurangKamar = max(0, diKasur − sarapan yang termasuk kamar)   (Standard/Deluxe/VIP 2, Family 4)
     *   maks        = max(0, diKasur + extraBed − sarapan yang termasuk kamar)
     *   kurangExtra = maks − kurangKamar
     * Dewasa di atas kapasitas kasur tidur di extra bed (wajib), jadi terhitung lewat extraBed, bukan dua kali.
     * Tanpa jumlah tamu per kamar (dewasa null, tamu = false): aturan lama, kapasitas dewasa + extra bed dan hanya
     * bersama extra bed. Teks keterangannya ikut disertakan (keteranganSarapan).
     *
     * @return array{tamu: bool, diKasur: int, kurangKamar: int, kurangExtra: int, maks: int, wajib: bool, keterangan: string, catatan: ?string}
     */
    public static function hitungSarapan(RoomType $tipe, ?string $kasur, ?int $dewasa, ?int $anak, int $extraBed): array
    {
        $kap = ($kasur ? $tipe->kapasitasKasur($kasur) : $tipe->kapasitasTerbesar())['dewasa'];
        $extraBed = max(0, $extraBed);
        if ($dewasa === null) {
            $maks = $extraBed > 0 ? $kap + $extraBed : 0;
            $h = ['tamu' => false, 'diKasur' => 0, 'kurangKamar' => 0, 'kurangExtra' => 0, 'maks' => $maks, 'wajib' => false];
        } else {
            $dewasa = max(0, $dewasa);
            $diKasur = min($dewasa, $kap) + max(0, (int) $anak);
            // Tamu di extra bed tidak pernah termasuk sarapan kamar (extra bed belum termasuk sarapan), walau kamarnya
            // belum penuh: begitu extra bed dicentang, Sarapan tambahan selalu bisa dipilih untuk mereka
            $kurangKamar = max(0, $diKasur - $tipe->sarapan());
            $maks = $kurangKamar + $extraBed;
            $h = ['tamu' => true, 'diKasur' => $diKasur, 'kurangKamar' => $kurangKamar, 'kurangExtra' => $maks - $kurangKamar, 'maks' => $maks, 'wajib' => $dewasa > $kap];
        }

        return $h + self::keteranganSarapan($h);
    }

    /**
     * Keterangan di bawah "Sarapan tambahan", misalnya "2 orang di kamar dan 1 orang di extra bed belum termasuk sarapan."
     * dengan catatan "Bila extra bed dipakai salah satu dari 6 tamu tadi, cukup pilih 2." Catatan tidak ditulis bila
     * extra bed wajib, karena tamu di extra bed itu memang di luar kapasitas kasur.
     *
     * @return array{keterangan: string, catatan: ?string}
     */
    public static function keteranganSarapan(array $h): array
    {
        $k = $h['kurangKamar'];
        $e = $h['kurangExtra'];

        return match (true) {
            ! $h['tamu'] => ['keterangan' => "Paling banyak {$h['maks']} orang. Isi jumlah tamu kamar ini untuk hitungan yang tepat.", 'catatan' => null],
            $k > 0 && $e > 0 => ['keterangan' => "{$k} orang di kamar dan {$e} orang di extra bed belum termasuk sarapan.",
                'catatan' => $h['wajib'] ? null : "Bila extra bed dipakai salah satu dari {$h['diKasur']} tamu tadi, cukup pilih {$k}."],
            $k > 0 => ['keterangan' => "{$k} orang di kamar ini belum termasuk sarapan.", 'catatan' => null],
            $e > 0 => ['keterangan' => "{$e} orang di extra bed belum termasuk sarapan.", 'catatan' => null],
            default => ['keterangan' => '', 'catatan' => null],
        };
    }

    /**
     * Jumlah tamu yang dipakai bila staf tidak mengisi jumlah tamu (Reservasi Langsung, formulir instansi): kamar dianggap
     * terisi penuh sesuai kapasitas kasurnya, jadi batas sarapan tambahan sama dengan pemesanan online untuk kamar penuh.
     *
     * @return array{0: int, 1: int} [dewasa, anak]
     */
    public static function tamuPenuh(RoomType $tipe, ?string $kasur): array
    {
        $k = $kasur ? $tipe->kapasitasKasur($kasur) : $tipe->kapasitasTerbesar();

        return [$k['dewasa'], $k['anak']];
    }

    /** Sarapan tambahan paling banyak untuk satu kamar (hitungSarapan). */
    public static function maksSarapan(RoomType $tipe, ?string $kasur, ?int $dewasa, ?int $anak, int $extraBed): int
    {
        return self::hitungSarapan($tipe, $kasur, $dewasa, $anak, $extraBed)['maks'];
    }

    /** Extra bed yang bisa ditambahkan ke satu kamar saat ini (0 bila layanannya tidak ditawarkan). */
    public function extraTersedia(): int
    {
        return $this->layanan()['extra'] ? self::maksExtraBed() : 0;
    }

    /**
     * Layanan yang sedang ditawarkan; harga dan keterangan dibaca dari tabel services.
     *
     * @return array{extra: ?Service, sarapan: ?Service}
     */
    public function layanan(): array
    {
        $s = Service::whereIn('code', [Service::EXTRA_BED, Service::SARAPAN_TAMBAHAN])->where('is_active', true)->whereNotNull('price')->get()->keyBy('code');

        return ['extra' => self::maksExtraBed() > 0 ? $s->get(Service::EXTRA_BED) : null, 'sarapan' => $s->get(Service::SARAPAN_TAMBAHAN)];
    }

    /** "+Rp100.000/malam" (Extra bed) atau "+Rp80.000/orang" (Sarapan tambahan). */
    public static function hargaTeks(Service $s): string
    {
        return '+'.FolioService::rp($s->price).'/'.($s->code === Service::SARAPAN_TAMBAHAN ? 'orang' : $s->unit);
    }

    /**
     * Pilihan satu kamar yang dirapikan untuk formulir: jumlah dibatasi, Sarapan tambahan dipotong ke maksSarapan.
     *
     * @return array{extra: int, sarapan: int}
     */
    public function rapikan(array $pilih, RoomType $tipe, ?string $kasur = null, ?int $dewasa = null, ?int $anak = null): array
    {
        $layanan = $this->layanan();
        $extra = $layanan['extra'] ? min(max(0, (int) ($pilih['extra'] ?? 0)), self::maksExtraBed()) : 0;
        $sarapan = $layanan['sarapan'] ? min(max(0, (int) ($pilih['sarapan'] ?? 0)), self::maksSarapan($tipe, $kasur, $dewasa, $anak, $extra)) : 0;

        return ['extra' => $extra, 'sarapan' => $sarapan];
    }

    /**
     * Pemeriksaan di server sebelum disimpan. Kamar yang semua tamunya sudah termasuk sarapan (maks 0) disimpan tanpa
     * sarapan tambahan dan tanpa galat; selebihnya sarapan di atas maks ditolak.
     *
     * @return array{extra: int, sarapan: int}
     *
     * @throws ValidationException
     */
    public function periksa(array $pilih, RoomType $tipe, string $kamar = 'Kamar ini', string $kunci = 'tambahan', ?string $kasur = null, ?int $dewasa = null, ?int $anak = null): array
    {
        $extra = (int) ($pilih['extra'] ?? 0);
        $sarapan = (int) ($pilih['sarapan'] ?? 0);
        $layanan = $this->layanan();
        $maks = self::maksSarapan($tipe, $kasur, $dewasa, $anak, $extra);
        $galat = match (true) {
            $extra < 0 || $sarapan < 0 => 'Jumlah tambahan tidak valid.',
            $extra > 0 && ! $layanan['extra'] => 'Extra bed sedang tidak tersedia.',
            $extra > self::maksExtraBed() => 'Extra bed maksimal '.self::maksExtraBed().' per kamar.',
            $sarapan > 0 && ! $layanan['sarapan'] => 'Sarapan tambahan sedang tidak tersedia.',
            $maks > 0 && $sarapan > $maks => "Sarapan tambahan {$kamar} maksimal {$maks} orang.",
            default => null,
        };
        if ($galat) {
            throw ValidationException::withMessages([$kunci => $galat]);
        }

        return ['extra' => $extra, 'sarapan' => $maks === 0 ? 0 : $sarapan];
    }

    /**
     * Rincian harga satu kamar untuk ringkasan pemesanan.
     *
     * @return list<array{jenis: string, nama: string, jumlah: int, malam: int, teks: string, subtotal: float}>
     */
    public function rincian(array $pilih, int $malam): array
    {
        $layanan = $this->layanan();
        $baris = [];
        foreach (self::NAMA as $k => $nama) {
            $n = (int) ($pilih[$k] ?? 0);
            if ($n > 0 && $layanan[$k]) {
                $baris[] = ['jenis' => $k, 'nama' => $nama, 'jumlah' => $n, 'malam' => $malam, 'teks' => self::teksRincian($k, $n, $malam),
                    'subtotal' => $n * (float) $layanan[$k]->price * $malam];
            }
        }

        return $baris;
    }

    public function biaya(array $pilih, int $malam): float
    {
        return (float) collect($this->rincian($pilih, $malam))->sum('subtotal');
    }

    /** Simpan tambahan satu baris kamar (panggil di dalam transaksi, setelah periksa). Harga dibaca dari services saat ini. */
    public function simpan(ReservationRoom $baris, Reservation $r, array $pilih, ?User $oleh): ?ServiceOrder
    {
        $layanan = $this->layanan();
        $butir = collect(['extra', 'sarapan'])->filter(fn ($k) => (int) ($pilih[$k] ?? 0) > 0 && $layanan[$k]);
        if ($butir->isEmpty()) {
            return null;
        }
        $o = ServiceOrder::create([
            'order_code' => Nomor::berikut('service_orders', 'order_code', self::AWALAN_KODE.now()->format('Y/m').'/'),
            'order_type' => 'in_house',
            'customer_id' => $r->customer_id,
            'reservation_room_id' => $baris->id,
            'service_start_date' => $baris->check_in_date->toDateString(),
            'service_end_date' => $baris->check_out_date->toDateString(),
            'serving_type' => 'room_service',
            'payment_mode' => 'charge_to_room',
            'order_date' => now(),
            'status' => 'pending',
            'created_by' => $oleh?->id,
        ]);
        foreach ($butir as $k) {
            $n = (int) $pilih[$k];
            $o->items()->create([
                'service_id' => $layanan[$k]->id,
                'quantity' => $n,
                'unit_price' => $layanan[$k]->price,
                'subtotal' => $n * (float) $layanan[$k]->price * $baris->malam(),
            ]);
        }

        return $o;
    }

    /** Pilihan tambahan satu baris kamar yang tersimpan sekarang. @return array{extra: int, sarapan: int} */
    public function pilihan(ReservationRoom $b): array
    {
        $o = ServiceOrder::tambahanKamar()->with('items.service')->where('reservation_room_id', $b->id)->where('status', '!=', 'cancelled')->first();
        $sarapan = (int) ($o?->items->filter(fn ($i) => $i->service?->code === Service::SARAPAN_TAMBAHAN)->sum('quantity') ?? 0);

        return ['extra' => (int) ($o?->items->sum('quantity') ?? 0) - $sarapan, 'sarapan' => $sarapan];
    }

    /**
     * Ganti tambahan satu baris kamar (Ubah reservasi). Bila pilihannya tidak berubah, pesanan lama tetap (harga lama);
     * bila berubah, pesanan lama dibatalkan beserta barisnya di nota, lalu dibuat baru dengan harga saat ini.
     */
    public function ganti(ReservationRoom $baris, Reservation $r, array $pilih, ?User $oleh): void
    {
        $baru = ['extra' => (int) ($pilih['extra'] ?? 0), 'sarapan' => (int) ($pilih['sarapan'] ?? 0)];
        if ($this->pilihan($baris) === $baru) {
            return;
        }
        $nota = $r->stayInvoice()->where('status', '!=', 'cancelled')->first();
        ServiceOrder::tambahanKamar()->where('reservation_room_id', $baris->id)->where('status', '!=', 'cancelled')->get()
            ->each(function (ServiceOrder $o) use ($nota) {
                $nota?->items()->where('description', 'like', '%('.$o->order_code.')')->delete();
                $o->update(['status' => 'cancelled']);
            });
        $this->simpan($baris, $r, $baru, $oleh);
    }

    /**
     * Susun ulang baris tambahan di nota menginap mengikuti tanggal kamar sekarang. Dipanggil NotaService::susunKamar,
     * jadi ubah tanggal, perpanjang, pindah kamar, dan keluar lebih awal ikut terhitung. Baris nota dikenali dari kode pesanan.
     */
    public function susunNota(Invoice $nota, Reservation $r): void
    {
        $pesanan = ServiceOrder::tambahanKamar()->with('items.service', 'reservationRoom.room')
            ->whereIn('reservation_room_id', $r->rooms()->select('id'))->where('status', '!=', 'cancelled')->orderBy('id')->get();

        foreach ($pesanan as $o) {
            $nota->items()->where('description', 'like', '%('.$o->order_code.')')->delete();
            $b = $o->reservationRoom;
            if (! $b || $b->status === 'cancelled') {
                $o->update(['status' => 'cancelled']);

                continue;
            }
            // Pindah kamar: tambahan dipindah ke baris baru tetapi tetap dihitung sejak tanggal mulai semula
            $mulai = $b->moved_from_id ? $o->service_start_date : $b->check_in_date;
            $malam = max(0, (int) $mulai->diffInDays($b->check_out_date));
            $o->update(['service_start_date' => $mulai->toDateString(), 'service_end_date' => $b->check_out_date->toDateString(), 'invoice_id' => $nota->id]);

            foreach ($o->items as $i) {
                $subtotal = (float) $i->quantity * (float) $i->unit_price * $malam;
                $i->update(['subtotal' => $subtotal]);
                if ($malam === 0) {
                    continue;
                }
                // Extra bed dan Sarapan tambahan selalu dua baris nota terpisah
                $jenis = $i->service?->code === Service::SARAPAN_TAMBAHAN ? 'sarapan' : 'extra';
                $nota->items()->create([
                    'item_type' => $i->service?->category === 'fnb' ? 'fnb' : 'amenity',
                    'description' => mb_substr(self::teksRincian($jenis, (int) $i->quantity, $malam)
                        .($b->room ? ', Kamar '.$b->room->room_number : '').' ('.$o->order_code.')', 0, 150),
                    'service_date' => $mulai->toDateString(),
                    'quantity' => (int) $i->quantity * $malam,
                    'unit_price' => $i->unit_price,
                    'subtotal' => $subtotal,
                ]);
            }
        }
    }

    /** Pindah kamar: tambahan ikut ke baris kamar yang baru. */
    public function pindahkan(ReservationRoom $lama, ReservationRoom $baru): void
    {
        ServiceOrder::tambahanKamar()->where('reservation_room_id', $lama->id)->where('status', '!=', 'cancelled')
            ->update(['reservation_room_id' => $baru->id]);
    }

    /** Reservasi batal, ditolak, atau tidak datang: tambahan ikut batal. */
    public function batalkan(Reservation $r): void
    {
        ServiceOrder::tambahanKamar()->whereIn('reservation_room_id', $r->rooms()->select('id'))->update(['status' => 'cancelled']);
    }

    /**
     * Tambahan satu baris kamar untuk tampilan staf, tamu, dan notifikasi.
     *
     * @return list<string> misalnya ["Extra bed × 1", "Sarapan tambahan 2 orang"]
     */
    public static function daftar(ReservationRoom $b): array
    {
        $o = $b->relationLoaded('tambahan') ? $b->tambahan : $b->tambahan()->with('items.service')->first();

        return $o ? $o->items->map(fn ($i) => $i->service?->code === Service::SARAPAN_TAMBAHAN
            ? self::NAMA['sarapan'].' '.(int) $i->quantity.' orang'
            : self::NAMA['extra'].' × '.(int) $i->quantity)->values()->all() : [];
    }

    /** "Extra bed × 1 · Sarapan tambahan 2 orang", atau null bila tidak ada. */
    public static function teks(ReservationRoom $b): ?string
    {
        return implode(' · ', self::daftar($b)) ?: null;
    }

    /**
     * Tambahan semua kamar sebuah reservasi, untuk pesan WhatsApp dan email.
     *
     * @return Collection<int, string> misalnya ["Kamar 111: Extra bed × 1 · Sarapan tambahan 2 orang"]
     */
    public static function ringkasan(Reservation $r): Collection
    {
        $r->loadMissing('rooms.roomType', 'rooms.room', 'rooms.tambahan.items.service');

        return $r->rooms->where('status', '!=', 'cancelled')
            ->map(fn (ReservationRoom $b) => ($t = self::teks($b)) ? ($b->room ? 'Kamar '.$b->room->room_number : $b->roomType->name).': '.$t : null)
            ->filter()->values();
    }
}
