<?php

namespace App\Services\Pelanggan;

use App\Models\Customer;
use App\Models\Service;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Rekomendasi untuk Anda" di halaman Resto (sisi tamu), maksimal 5 menu F&B (services.category = 'fnb'), hanya
 * frekuensi dan data terakhir, tanpa skor:
 * 1. maksimal 3 menu dari riwayat tamu itu, urut jumlah PESANAN terbanyak (service_orders berbeda yang memuat menu itu,
 *    bukan porsi); seri: yang terakhir dipesan (order_date terbaru) didahulukan;
 * 2. sisa slot: menu SEJENIS (menu_group sama dengan menu riwayat yang terpilih) yang belum pernah dipesan tamu itu, urut
 *    paling laris (cara hitung Menu Terlaris, Service::terlarisIds);
 * 3. bila masih kurang: menu terlaris umum yang belum tampil di bagian ini.
 * Menu tidak aktif, sedang habis, atau tanpa harga tetap dilewati. Menu boleh sama dengan Menu Terlaris.
 * Pesanan tamu = service_orders milik pelanggan itu (customer_id) atau milik kamar reservasinya, yang tidak dibatalkan;
 * layanan berdurasi dan tambahan kamar (extra bed, sarapan tambahan) tidak dihitung. Tanpa riwayat: daftar kosong.
 */
class RekomendasiMenu
{
    public const JUMLAH = 5;

    public const DARI_RIWAYAT = 3;

    /** @return Collection<int, Service> */
    public function untuk(Customer $c): Collection
    {
        $riwayat = $this->riwayat($c->id);
        if ($riwayat->isEmpty()) {
            return collect();
        }
        $menu = Service::menuKafe()->whereNotNull('price')->where('is_sold_out', false)->get()->keyBy('id');
        $laris = array_flip(Service::terlarisIds(1000));
        // Urut paling laris; menu yang belum pernah terjual menyusul menurut urutan menu
        $urutLaris = fn (Collection $x) => $x->sortBy(fn (Service $s) => [$laris[$s->id] ?? PHP_INT_MAX, $s->id])->values();

        $pilih = $riwayat->filter(fn ($r) => $menu->has($r->id))->take(self::DARI_RIWAYAT)->map(fn ($r) => $menu[$r->id])->values();
        $kelompok = $pilih->pluck('menu_group')->filter()->unique();
        $pernah = $riwayat->pluck('id')->all();
        $sejenis = $urutLaris($menu->filter(fn (Service $s) => $kelompok->contains($s->menu_group) && ! in_array($s->id, $pernah, true)));
        $pilih = $pilih->concat($sejenis)->unique('id')->take(self::JUMLAH);

        if ($pilih->count() < self::JUMLAH) {
            $pilih = $pilih->concat($urutLaris($menu->whereNotIn('id', $pilih->pluck('id'))))->take(self::JUMLAH);
        }

        return $pilih->values();
    }

    /** Menu F&B yang pernah dipesan pelanggan: id, jumlah pesanan berbeda, dan waktu pesanan terakhir; urut pesanan lalu terbaru. */
    public function riwayat(int $customerId): Collection
    {
        $kamar = DB::table('reservation_rooms as rr')->join('reservations as r', 'r.id', '=', 'rr.reservation_id')
            ->where('r.customer_id', $customerId)->select('rr.id');

        return DB::table('service_order_items as soi')->join('service_orders as so', 'so.id', '=', 'soi.service_order_id')
            ->join('services as s', 's.id', '=', 'soi.service_id')
            ->where('s.category', 'fnb')->whereNotIn('s.code', Service::KODE_TAMBAHAN_KAMAR)
            ->whereNull('so.service_start_date')->where('so.status', '!=', 'cancelled')
            ->where(fn ($q) => $q->where('so.customer_id', $customerId)->orWhereIn('so.reservation_room_id', $kamar))
            ->groupBy('soi.service_id')
            ->selectRaw('soi.service_id AS id, COUNT(DISTINCT so.id) AS pesanan, MAX(so.order_date) AS terakhir')
            ->orderByDesc('pesanan')->orderByDesc('terakhir')->orderBy('soi.service_id')
            ->get()->map(function ($r) {
                $r->id = (int) $r->id;
                $r->pesanan = (int) $r->pesanan;

                return $r;
            });
    }
}
