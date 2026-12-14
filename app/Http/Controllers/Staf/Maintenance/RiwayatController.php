<?php

namespace App\Http\Controllers\Staf\Maintenance;

use App\Models\MaintenanceRequest;
use App\Models\Room;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Riwayat perawatan yang sudah selesai: cari (kode, kamar, unit, area, uraian, hasil, vendor), jenis, kamar, rentang tanggal
 * selesai, dan lengkapi=1 (jalur cepat yang biayanya belum diisi). Kartu ringkasan mengikuti saringan.
 */
class RiwayatController extends MaintenanceController
{
    public function index(Request $request): View
    {
        Gate::authorize('manage-maintenance');
        $tanggal = fn ($v) => rescue(fn () => filled($v) ? Carbon::parse($v)->toDateString() : '', '', false);
        $saring = [
            'cari' => mb_substr(trim((string) $request->query('cari')), 0, 100),
            'jenis' => in_array($request->query('jenis'), array_keys(MaintenanceRequest::JENIS), true) ? $request->query('jenis') : '',
            'kamar' => (string) (int) $request->query('kamar') === '0' ? '' : (string) (int) $request->query('kamar'),
            'dari' => $tanggal($request->query('dari')),
            'sampai' => $tanggal($request->query('sampai')),
            'lengkapi' => $request->query('lengkapi') === '1' ? '1' : '',
        ];
        if ($saring['dari'] !== '' && $saring['sampai'] !== '' && $saring['dari'] > $saring['sampai']) {
            [$saring['dari'], $saring['sampai']] = [$saring['sampai'], $saring['dari']];
        }

        $q = $this->query($saring);
        $kamar = $saring['kamar'] !== '' ? Room::find((int) $saring['kamar']) : null;
        $perJenis = (clone $q)->selectRaw('maintenance_type, COUNT(*) n')->groupBy('maintenance_type')->pluck('n', 'maintenance_type');
        $totalBiaya = (float) (clone $q)->sum('cost');
        $biayaVendor = (float) (clone $q)->whereNotNull('vendor_name')->where('vendor_name', '<>', '')->sum('cost');

        return view('staf.maintenance.riwayat', [
            'saring' => $saring,
            'riwayat' => (clone $q)->with('unit.room', 'unit.facility', 'room', 'schedule.facility', 'handler')
                ->orderByDesc('completed_at')->orderByDesc('id')->paginate(25)->withQueryString(),
            'jumlah' => (int) $perJenis->sum(),
            'jumlahPerbaikan' => (int) ($perJenis['corrective'] ?? 0),
            'jumlahRutin' => (int) ($perJenis['preventive'] ?? 0),
            'totalBiaya' => $totalBiaya,
            'biayaVendor' => $biayaVendor,
            'biayaStaf' => $totalBiaya - $biayaVendor,
            'perluLengkapi' => (clone $q)->jalurCepat()->whereNull('cost')->count(),
            'judul' => $kamar ? 'Riwayat Kamar '.$kamar->room_number : null,
            'daftarKamar' => Room::where('is_active', true)->orderByRaw('CHAR_LENGTH(room_number)')->orderBy('room_number')->pluck('room_number', 'id'),
        ]);
    }

    /** Laporan selesai sesuai saringan. Rentang tanggal berdasarkan tanggal selesai. */
    public static function query(array $saring): Builder
    {
        $cari = $saring['cari'] ?? '';
        $suka = '%'.addcslashes($cari, '%_\\').'%';

        return MaintenanceRequest::query()->where('status', 'completed')
            ->when($saring['jenis'] ?? '', fn ($q, $j) => $q->where('maintenance_type', $j))
            ->when(($saring['kamar'] ?? '') !== '', fn ($q) => $q->where(fn ($q) => $q->where('room_id', (int) $saring['kamar'])
                ->orWhereHas('unit', fn ($u) => $u->where('room_id', (int) $saring['kamar']))))
            ->when($cari !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('request_code', 'like', $suka)
                ->orWhere('damage_description', 'like', $suka)
                ->orWhere('resolution_note', 'like', $suka)
                ->orWhere('vendor_name', 'like', $suka)
                ->orWhereHas('room', fn ($r) => $r->where('room_number', 'like', $suka))
                ->orWhereHas('unit', fn ($u) => $u->where('unit_label', 'like', $suka)->orWhere('area_label', 'like', $suka)
                    ->orWhereHas('room', fn ($r) => $r->where('room_number', 'like', $suka)))
                ->orWhereHas('schedule', fn ($s) => $s->where('area_label', 'like', $suka))))
            ->when(($saring['dari'] ?? '') !== '', fn ($q) => $q->where('completed_at', '>=', $saring['dari'].' 00:00:00'))
            ->when(($saring['sampai'] ?? '') !== '', fn ($q) => $q->where('completed_at', '<=', $saring['sampai'].' 23:59:59'))
            ->when(($saring['lengkapi'] ?? '') === '1', fn ($q) => $q->jalurCepat()->whereNull('cost'));
    }
}
