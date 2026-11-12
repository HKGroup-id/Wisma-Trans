<?php

namespace App\Livewire\Staf\Dashboard;

use App\Livewire\Staf\Concerns\DengarDenyut;
use App\Models\Role;
use App\Services\Dashboard\RingkasanDashboard;
use App\Services\Keuangan\PiutangService;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Ringkasan operasional di kolom samping Dashboard: Manager (Hari ini, Bulan ini, Piutang instansi). Pekerjaan Front
 * Office ada di daftar kerja (KerjaHariIni). Dimuat ulang tiap 60 detik selama tab terlihat.
 * Angka diambil dari RingkasanDashboard (Laporan dan PiutangService), bukan dihitung di sini.
 * Admin tanpa peran Manager melihat kartu Manager sebagai tampilan baca saja (tanpa tautan); akun Admin sekaligus
 * Manager melihatnya sekali seperti Manager.
 */
class Operasional extends Component
{
    use DengarDenyut;

    protected function areaDenyut(): array
    {
        return ['reservasi', 'pembayaran', 'kamar', 'tagihan'];
    }

    public function render(RingkasanDashboard $ringkasan, PiutangService $piutang): View
    {
        $user = Auth::user();
        $bacaSaja = ! $user?->can('view-reports') && (bool) $user?->hasRole(Role::ADMIN);

        return view('livewire.staf.dashboard.operasional', [
            'manager' => $user?->can('view-reports') || $bacaSaja ? $ringkasan->manager($bacaSaja ? null : $user) : null,
            'piutang' => $user?->can('manage-receivables') || $bacaSaja ? $piutang->ringkasan() : null,
            'bacaSaja' => $bacaSaja,
        ]);
    }
}
