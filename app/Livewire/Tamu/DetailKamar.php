<?php

namespace App\Livewire\Tamu;

use App\Livewire\Tamu\Concerns\PencarianKamar;
use App\Livewire\Tamu\Concerns\PilihKamarTamu;
use App\Models\Room;
use App\Models\RoomType;
use App\Support\PilihanKamar;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Halaman /kamar/{kode}: detail satu tipe kamar. Kode tidak peka huruf besar.
 * Satu kartu per jenis kasur dengan sisa kamar untuk tanggal yang dipilih; tombol "Pilih" menambah satu kamar ke pilihan
 * yang sama dengan /kamar (?pilih=, trait PilihKamarTamu) tanpa pindah halaman. Bar ringkasan, rincian pembagian tamu, dan
 * tombol LANJUTKAN sama dengan /kamar, jadi hanya ada satu jalur ke halaman pemesan.
 * Daya tampung tiap kartu = RoomType::kapasitasKasur (total orang dan dewasa maks, aturan di RoomType::ATURAN_KAPASITAS).
 */
class DetailKamar extends Component
{
    use PencarianKamar, PilihKamarTamu;

    #[Locked]
    public int $tipeId;

    /** Jenis kasur yang ditandai (dari kartu "Pesan lagi" di /kamar): kartunya diberi label, tanpa menambah pilihan. */
    #[Url(except: '')]
    public string $kasur = '';

    public function mount(string $kode): void
    {
        $this->tipeId = RoomType::whereRaw('UPPER(code) = ?', [Str::upper($kode)])
            ->whereHas('rooms', fn ($q) => $q->where('is_active', true))
            ->firstOrFail()->id;
    }

    /** Panel pencarian halaman ini: ?tamu= dipangkas ke 4 dewasa dan 2 anak per kamar (RoomType::batasPencarian). */
    protected function batasTamuCari(): ?array
    {
        return RoomType::batasPencarian();
    }

    public function render(): View
    {
        $cari = $this->pencarian();
        $semua = $this->tipeKamar();
        $tipe = $semua->firstWhere('id', $this->tipeId);
        abort_if($tipe === null, 404);
        $sisa = $this->sisaKamar($semua, $cari);
        $baris = $this->pilihanBerlaku();
        $sisaTipe = $sisa === null ? null : (int) ($sisa['tipe'][$tipe->id] ?? 0);
        $dipilihTipe = collect($baris)->where('kode', Str::upper($tipe->code))->sum('jumlah');
        $sisaLain = fn (RoomType $t) => $sisa === null ? null : (int) ($sisa['tipe'][$t->id] ?? 0);

        return view('livewire.tamu.detail-kamar', [
            'cari' => $cari,
            'tipe' => $tipe,
            'sisaTipe' => $sisaTipe,
            // Tipe lain: yang masih tersedia di tanggal yang sama didahulukan, lalu termurah
            'lain' => $semua->where('id', '!=', $tipe->id)
                ->sortBy(fn ($t) => [$sisaLain($t) === 0 ? 1 : 0, (float) $t->base_price])->take(3)->values()
                ->map(fn ($t) => $t->setAttribute('sisaTanggal', $sisaLain($t))),
            'ketentuan' => $this->ketentuan(),
            'kartuKasur' => collect($tipe->kodeKasur)->map(function ($kode) use ($tipe, $sisa, $sisaTipe, $baris, $dipilihTipe) {
                $jumlah = PilihanKamar::jumlah($baris, $tipe->code, $kode);
                $sisaKasur = $sisa === null ? null : min((int) ($sisa['kasur'][$tipe->id][$kode] ?? 0), $sisaTipe);

                return [
                    'kode' => $kode,
                    'nama' => Room::labelKasur($kode),
                    'info' => Room::BED_INFO[$kode] ?? '',
                    'foto' => Room::fotoKasur($kode),
                    'kapasitas' => $tipe->kapasitasKasur($kode),
                    'sisa' => $sisaKasur,
                    'jumlah' => $jumlah,
                    'maks' => $sisa === null ? 0 : max(0, min($sisaKasur, $sisaTipe - ($dipilihTipe - $jumlah))),
                    // Kecocokan dengan penghuni kamar di pencarian: keterangan "Cocok untuk …"/"Perlu extra bed"; tidak muat
                    // tetap bisa dipilih (beberapa kamar), kecukupan diperiksa di bar pilihan dan halaman pemesan
                    'cocok' => $this->cocokKasur($tipe, $kode),
                    'ditandai' => $this->kasur === $kode,
                ];
            })->all(),
            'teksTamuTerkecil' => RoomType::teksSusunan(collect($this->susunanTamu())->sortBy(fn ($s) => [$s['dewasa'] + $s['anak'], $s['dewasa']])->first()),
            'ringkasan' => $this->ringkasanPilihan(),
            'urlKamar' => route('kamar', $this->queryCari()),
            'queryCari' => $this->queryCari(),
            'susunanTamu' => $this->susunanTamu(),
            // Batas dewasa dan anak per kamar di panel pencarian (RoomType::batasPencarian: dewasa maks 4, anak maks 2)
            'batasTamu' => RoomType::batasPencarian(),
        ])->layout('components.layouts.guest', ['title' => $tipe->name]);
    }
}
