<?php

namespace App\Http\Controllers\Staf;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Dashboard\SampingDashboard;
use App\Services\Keuangan\PembayaranMidtrans;
use App\Support\KesehatanSistem;
use App\Support\MenuStaf;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dashboard panel staf: kepala (salam, peran, jam), kartu angka dan daftar kerja hari ini per peran (komponen Livewire
 * KartuRingkas dan KerjaHariIni, isi dari App\Services\Dashboard\DaftarKerja), dan kolom samping: ringkasan
 * operasional (Operasional), jadwal hari ini, aktivitas terakhir (Manager dan Admin), dan untuk Admin staf per peran
 * serta kesehatan sistem.
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, SampingDashboard $samping): View
    {
        $user = $request->user();
        $admin = $user->hasRole(Role::ADMIN);

        return view('staf.dashboard', [
            'peran' => $user->loadMissing('roles')->roles->whereIn('code', Role::STAFF)
                ->sortBy(fn ($r) => array_search($r->code, Role::STAFF))->pluck('name')->values(),
            // Manager (Hari ini, Bulan ini, Piutang); Admin melihatnya baca saja
            'operasional' => $user->can('view-reports') || $user->can('manage-receivables') || $admin,
            'jadwal' => $samping->jadwal($user),
            'aktivitas' => $user->can('view-reports') || $admin ? $samping->aktivitas() : null,
            'admin' => $admin ? $this->ringkasanAdmin() : null,
            // Dashboard Admin ringkas (Admin tanpa peran Manager): kartu Kesehatan sistem, peringatan di Daftar kerja, satu kartu Operasional
            'modeAdmin' => $admin && ! $user->can('view-reports'),
            // Dashboard per peran operasional (tanpa Manager/Admin): Front Office, lalu Housekeeping, lalu F&B
            'mode' => match (true) {
                $admin || $user->can('view-reports') => null,
                $user->hasRole('front_office') => 'fo',
                $user->hasRole('housekeeping') => 'hk',
                $user->hasRole('fnb') => 'fnb',
                default => null,
            },
            // Pintasan ke menu peran lain (selain Dashboard dan menu Admin sendiri)
            'pintasan' => collect(MenuStaf::untuk($user))->filter(fn ($g) => $g['anak'] && ! in_array($g['label'], ['Data Master', 'Pengguna dan Akses']))->values(),
        ]);
    }

    /** Staf aktif per peran (tautan ke Pengguna tersaring), pengaturan terakhir, dan kesehatan sistem. */
    private function ringkasanAdmin(): array
    {
        $terakhir = Setting::orderByDesc('updated_at')->first();

        return [
            'perPeran' => Role::whereIn('code', Role::STAFF)
                ->withCount(['users' => fn ($q) => $q->where('is_active', true)])->get()
                ->sortBy(fn ($r) => array_search($r->code, Role::STAFF))->values(),
            'pengaturan' => $terakhir ? [
                'waktu' => $terakhir->updated_at,
                'oleh' => $terakhir->updated_by ? User::find($terakhir->updated_by)?->name : null,
            ] : null,
            'kesehatan' => $k = KesehatanSistem::ringkasan(),
            ...self::sistem($k),
        ];
    }

    /**
     * Lencana per layanan (Penjadwal, WhatsApp, Email, Midtrans: hijau normal, merah bermasalah, abu belum tercatat) dan
     * peringatan untuk Daftar kerja (judul, keterangan, perintah atau nama kunci). Diturunkan dari KesehatanSistem::ringkasan().
     *
     * @return array{layanan: list<array{nama: string, status: string, ket: string}>, peringatan: list<array{id: string, judul: string, ket: ?string, kode: ?string}>}
     */
    public static function sistem(array $k): array
    {
        $wa = $k['whatsapp'];
        $waGagal = $wa['siap'] && $wa['terakhir'] && ! $wa['terakhir']['berhasil'];
        $midtrans = PembayaranMidtrans::siap();
        $layanan = [
            ['nama' => 'Penjadwal', 'status' => $k['penjadwal']['mati'] ? 'merah' : 'hijau', 'ket' => $k['penjadwal']['mati'] ? 'Tidak berjalan' : 'Berjalan', 'id' => 'penjadwal'],
            ['nama' => 'WhatsApp', 'status' => ! $wa['siap'] || $waGagal ? 'merah' : 'hijau', 'id' => 'whatsapp',
                'ket' => ! $wa['siap'] ? 'Token belum diisi' : ($waGagal ? 'Kiriman terakhir gagal' : ($wa['terakhir'] ? 'Terhubung' : 'Belum ada kiriman'))],
            ['nama' => 'Email', 'status' => $k['email'] ? 'hijau' : 'abu', 'id' => 'email',
                'ket' => $k['email'] ? 'Terakhir terkirim '.$k['email']->translatedFormat('j M H.i') : 'Belum tercatat'],
            ['nama' => 'Midtrans', 'status' => $midtrans ? 'hijau' : 'merah', 'ket' => $midtrans ? 'Kunci terpasang' : 'Kunci belum diisi', 'id' => 'midtrans'],
        ];
        $peringatan = array_values(array_filter([
            $k['penjadwal']['mati'] ? ['id' => 'penjadwal', 'judul' => 'Penjadwal tidak berjalan.', 'kode' => 'php artisan schedule:work',
                'ket' => $k['penjadwal']['waktu'] ? 'Denyut terakhir '.$k['penjadwal']['waktu']->diffForHumans(['parts' => 1]).'.' : 'Belum pernah tercatat berjalan.'] : null,
            ! $wa['siap'] ? ['id' => 'whatsapp', 'judul' => 'WhatsApp belum terhubung.', 'kode' => 'FONNTE_TOKEN', 'ket' => 'Pesan ke tamu dan staf tidak terkirim sampai token Fonnte diisi.'] : null,
            $waGagal ? ['id' => 'whatsapp', 'judul' => 'Kiriman WhatsApp terakhir gagal.', 'kode' => null,
                'ket' => $wa['terakhir']['keterangan'].' · '.$wa['terakhir']['waktu']->translatedFormat('j M H.i')] : null,
            ! $midtrans ? ['id' => 'midtrans', 'judul' => 'Pembayaran online belum aktif.', 'kode' => 'MIDTRANS_SERVER_KEY', 'ket' => 'Kunci Midtrans belum diisi; tamu tidak bisa membayar online.'] : null,
            $k['error'] ? ['id' => 'log', 'judul' => $k['error'].' ERROR di log hari ini.', 'kode' => 'storage/logs', 'ket' => null] : null,
        ]));

        return ['layanan' => $layanan, 'peringatan' => $peringatan];
    }
}
