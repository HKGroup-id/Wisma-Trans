<?php

namespace App\Http\Controllers\Staf;

use App\Http\Controllers\Controller;
use App\Services\Realtime\Denyut;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /staf/denyut: versi data per area, lencana menu, dan item baru untuk toast (lihat App\Services\Realtime\Denyut). */
class DenyutController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(Denyut::untuk($request->user(), $request->boolean('kerja')))->header('Cache-Control', 'no-store');
    }
}
