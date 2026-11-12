<?php

namespace App\Services\Keuangan;

use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\ReservationRoom;
use App\Models\Room;
use App\Services\Reservasi\ReservasiService;
use App\Services\Reservasi\TambahanKamar;
use Illuminate\Support\Collection;

/**
 * Data tampilan nota PDF (resources/views/pdf/nota.blade.php): baris nota dikelompokkan (Kamar, Tambahan, Makanan &
 * minuman, Laundry, Sewa aula, Lainnya) dengan judul, baris kecil, dan teks jumlah. Hanya membaca; nominal dan isi
 * invoice_items tidak diubah.
 *
 * invoice_items tidak punya relasi ke kamar, jadi baris kamar dicocokkan ke kamar reservasi lewat nomor kamar di
 * deskripsinya ("Kamar 111 · Twin Double, 3 malam"), dan Extra bed / Sarapan tambahan lewat kode TMB di akhir deskripsi.
 * Baris yang tidak cocok (nota lama) ditampilkan dengan deskripsi tersimpan apa adanya.
 */
class RincianNota
{
    public const KELOMPOK = ['kamar' => 'Kamar', 'tambahan' => 'Tambahan', 'fnb' => 'Makanan & minuman', 'laundry' => 'Laundry', 'aula' => 'Sewa aula', 'lainnya' => 'Lainnya'];

    private const SATUAN = ['laundry' => 'kg', 'hall' => 'acara', 'late_checkout' => 'kali'];

    /**
     * @return list<array{kunci: string, judul: string, baris: list<array{no: int, judul: string, sub: ?string, jumlah: string, item: InvoiceItem}>}>
     */
    public static function kelompok(Invoice $nota): array
    {
        $r = $nota->reservation;
        $kamarReservasi = $r ? $r->rooms->filter(fn (ReservationRoom $k) => $k->room) : collect();
        $grup = $nota->items->groupBy(fn (InvoiceItem $i) => self::kunci($i));
        $hasil = [];
        $no = 0;
        foreach (array_keys(self::KELOMPOK) as $kunci) {
            /** @var Collection<int, InvoiceItem> $items */
            $items = $grup->get($kunci);
            if (! $items || $items->isEmpty()) {
                continue;
            }
            // Pesanan dengan tanggal berbeda: tanggal ditulis di baris kecil
            $tanggalBeda = $items->pluck('service_date')->filter()->map(fn ($d) => $d->toDateString())->unique()->count() > 1;
            $baris = $items->map(function (InvoiceItem $i) use (&$no, $kamarReservasi, $tanggalBeda) {
                $no++;

                return ['no' => $no, 'item' => $i] + match (self::kunci($i)) {
                    'kamar' => self::barisKamar($i, $kamarReservasi),
                    'tambahan' => self::barisTambahan($i),
                    default => self::barisLain($i, $tanggalBeda),
                };
            })->values()->all();
            $judul = self::KELOMPOK[$kunci];
            if ($kunci === 'kamar' && $r && ($rentang = ReservasiService::rentang($r->masuk(), $r->keluar()))) {
                $judul .= ' · '.$rentang;
            }
            $hasil[] = ['kunci' => $kunci, 'judul' => $judul, 'baris' => $baris];
        }

        return $hasil;
    }

    /** Kelompok satu baris nota. */
    public static function kunci(InvoiceItem $i): string
    {
        return match (true) {
            $i->item_type === 'room' => 'kamar',
            self::kodeTambahan($i) !== null || $i->item_type === 'amenity' => 'tambahan',
            $i->item_type === 'fnb' => 'fnb',
            $i->item_type === 'laundry' => 'laundry',
            $i->item_type === 'hall' => 'aula',
            default => 'lainnya',
        };
    }

    /** "TMB/2026/10/0001" dari "… (TMB/2026/10/0001)", atau null. */
    private static function kodeTambahan(InvoiceItem $i): ?string
    {
        return preg_match('#\(('.preg_quote(TambahanKamar::AWALAN_KODE, '#').'[^)]+)\)$#u', $i->description, $m) ? $m[1] : null;
    }

    /** Judul "{Tipe} · {Kasur}", baris kecil "Kamar {nomor}" (dan rentang untuk nota periode), jumlah "{n} malam". */
    private static function barisKamar(InvoiceItem $i, Collection $kamarReservasi): array
    {
        $malam = self::angka($i->quantity).' malam';
        if (preg_match('/^Kamar (\S+) · [^,]+, \d+ malam(?: \((.+)\))?$/u', $i->description, $m)) {
            $k = $kamarReservasi
                ->filter(fn (ReservationRoom $k) => $k->room->room_number === $m[1])
                ->sortBy(fn (ReservationRoom $k) => $i->service_date && $k->check_in_date->lte($i->service_date) && $k->check_out_date->gt($i->service_date) ? 0 : 1)
                ->first();
            if ($k) {
                return ['judul' => $k->roomType?->name.' · '.Room::labelKasur($k->room->bed_type),
                    'sub' => 'Kamar '.$m[1].(isset($m[2]) ? ' · '.$m[2] : ''), 'jumlah' => $malam];
            }
        }

        return ['judul' => $i->description, 'sub' => null, 'jumlah' => $malam];
    }

    /** Judul nama layanan, baris kecil "Kamar {nomor} · {kode TMB}", jumlah "{orang} orang × {malam} malam" atau "{n} × {malam} malam". */
    private static function barisTambahan(InvoiceItem $i): array
    {
        $kode = self::kodeTambahan($i);
        $kamar = preg_match('/, Kamar (\S+) \(/u', $i->description, $m) ? 'Kamar '.$m[1] : null;
        $sarapan = $i->item_type === 'fnb';
        // Format sekarang: "Sarapan tambahan · 2 orang × 3 malam", "Extra bed × 1 · 3 malam"; nota lama: "Extra Bed 1 × 3 malam", "… 2 porsi × 3 malam"
        $n = $malam = null;
        if (preg_match('/· (\d+) orang × (\d+) malam/u', $i->description, $x) || preg_match('/× (\d+) · (\d+) malam/u', $i->description, $x)
            || preg_match('/ (\d+)(?: porsi)? × (\d+) malam/u', $i->description, $x)) {
            [, $n, $malam] = $x;
        }
        $jumlah = $n !== null
            ? ($sarapan ? "{$n} orang × {$malam} malam" : "{$n} × {$malam} malam")
            : self::angka($i->quantity);

        return [
            'judul' => $kode ? TambahanKamar::NAMA[$sarapan ? 'sarapan' : 'extra'] : $i->description,
            'sub' => $kode ? implode(' · ', array_filter([$kamar, $kode])) : null,
            'jumlah' => $jumlah,
        ];
    }

    private static function barisLain(InvoiceItem $i, bool $tanggalBeda): array
    {
        $satuan = self::SATUAN[$i->item_type] ?? '';

        return [
            'judul' => $i->description,
            'sub' => $tanggalBeda && $i->service_date ? $i->service_date->translatedFormat('D, j M Y') : null,
            'jumlah' => trim(self::angka($i->quantity).' '.$satuan),
        ];
    }

    /** 3 → "3", 2,5 → "2,5". */
    public static function angka($n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',');
    }
}
