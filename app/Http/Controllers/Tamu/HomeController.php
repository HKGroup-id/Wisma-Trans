<?php

namespace App\Http\Controllers\Tamu;

use App\Http\Controllers\Controller;
use App\Models\Hall;
use App\Models\Room;
use App\Models\RoomType;
use App\Models\Service;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $roomTypes = RoomType::with(['facilities' => fn ($q) => $q->orderBy('facilities.id')])
            ->orderBy('base_price')
            ->get();

        // Menu pilihan: rekomendasi chef (diatur Admin) lebih dulu, lalu menu yang ditambahkan dalam 30 hari terakhir
        $rekomendasi = Service::adaPenandaRekomendasi();
        $menus = Service::menuKafe()
            ->where(fn ($q) => $q->where('created_at', '>=', now()->subDays(30))->when($rekomendasi, fn ($q) => $q->orWhere('is_recommended', true)))
            ->when($rekomendasi, fn ($q) => $q->orderByDesc('is_recommended'))
            ->orderBy('id')
            ->limit(5)
            ->get();

        $aula = Hall::where('is_active', true)->orderBy('id')->first();

        return view('tamu.home', [
            'roomTypes' => $roomTypes,
            'menus' => $menus,
            'roomCount' => Room::where('is_active', true)->count(),
            // Beranda menonjolkan "75+ orang"; kapasitas penuh (kolom capacity) tampil di halaman /aula
            'hallCapacity' => Hall::KAPASITAS_PROMOSI,
            'tarifAula' => Hall::tarif(),
            'fotoAula' => $aula?->photoUrls()[0] ?? asset('ds/img/aula.jpg'),
            'laundryPrice' => Service::where('code', 'LDR01')->value('price'),
        ]);
    }
}
