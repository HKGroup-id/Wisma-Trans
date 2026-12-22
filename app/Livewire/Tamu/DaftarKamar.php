<?php

namespace App\Livewire\Tamu;

use App\Livewire\Tamu\Concerns\PencarianKamar;
use App\Livewire\Tamu\Concerns\PilihKamarTamu;
use App\Models\Room;
use App\Models\RoomType;
use App\Services\Pelanggan\ProfilPelanggan;
use App\Services\Reservasi\DetailMenginap;
use App\Support\PencarianInap;
use App\Support\PilihanKamar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Halaman /kamar (langkah 1 dari 3): kartu tipe kamar (penanda "Cocok untuk susunan tamu" setelah pencarian, deskripsi,
 * fasilitas, keunggulan) dengan daftar jenis kasur dan
 * sisanya; jenis kasur dipilih di halaman detail (keranjang ?pilih=, bar ringkasan di bawah). Pencarian beberapa kamar mendapat
 * kartu rekomendasi yang bisa dimasukkan ke keranjang. Keranjang dilanjutkan ke PesanKamar (?tamu=&pilihan=&kasur=).
 * Tamu masuk yang punya kunjungan pribadi selesai mendapat kartu "Pesan lagi" (tipe + kasur tersering, ProfilPelanggan).
 */
class DaftarKamar extends Component
{
    use PencarianKamar, PilihKamarTamu;

    /** Panel pencarian halaman ini: ?tamu= dipangkas ke 4 dewasa dan 2 anak per kamar (RoomType::batasPencarian). */
    protected function batasTamuCari(): ?array
    {
        return RoomType::batasPencarian();
    }

    public function render(): View
    {
        $cari = $this->pencarian();
        $semua = $this->tipeKamar();
        $sisa = $this->sisaKamar($semua, $cari);
        $baris = $this->pilihanBerlaku();
        $tamu = $this->jumlahTamu();

        $tipe = $semua->map(function (RoomType $t) use ($sisa, $baris) {
            $sisaTipe = $sisa === null ? null : (int) ($sisa['tipe'][$t->id] ?? 0);
            $dipilihTipe = collect($baris)->where('kode', Str::upper($t->code))->sum('jumlah');
            $kasur = collect($t->kodeKasur)->map(function ($kode) use ($t, $sisa, $sisaTipe, $baris, $dipilihTipe) {
                $jumlah = PilihanKamar::jumlah($baris, $t->code, $kode);
                $sisaKasur = $sisa === null ? null : min((int) ($sisa['kasur'][$t->id][$kode] ?? 0), $sisaTipe);

                return [
                    'kode' => $kode,
                    'nama' => Room::labelKasur($kode),
                    'kapasitas' => PilihanKamar::teksKapasitas($t, $kode),
                    'sisa' => $sisaKasur,
                    'jumlah' => $jumlah,
                    // Batas stepper: sisa jenis kasur ini, dan sisa tipe yang dibagi bersama dengan jenis kasur lain
                    'maks' => $sisa === null ? 0 : max(0, min($sisaKasur, $sisaTipe - ($dipilihTipe - $jumlah))),
                    // Kecocokan dengan penghuni kamar di pencarian, hanya untuk keterangan "perlu extra bed"; tidak muat
                    // tetap tampil dan bisa dipilih (tamu bisa memesan beberapa kamar, kecukupan diperiksa di bar pilihan
                    // dan halaman pemesan)
                    'cocok' => $this->cocokKasur($t, $kode),
                ];
            })->all();
            $t->setAttribute('barisKasur', $kasur);
            // Kecocokan tipe sebagai data saja (tidak dipakai tampilan maupun urutan)
            $t->setAttribute('cocok', $this->cocokTipe($t));
            $t->setAttribute('sisaTipe', $sisaTipe);
            $t->setAttribute('diKeranjang', $dipilihTipe);
            $t->setAttribute('habis', $sisa !== null && collect($kasur)->every(fn ($k) => $k['sisa'] === 0));

            return $t;
        })
            // Termurah dulu, yang habis di tanggal itu di bawah; muat tidaknya dalam 1 kamar tidak dipakai mengurutkan
            ->sortBy(fn (RoomType $t) => [$t->habis ? 1 : 0, (float) $t->base_price, $t->id])->values();
        // Penanda "Cocok untuk susunan tamu" (setelah pencarian): kartunya naik ke urutan pertama, sisanya tetap
        $penanda = $this->penandaCocok($tipe, $cari);
        if ($penanda) {
            $tipe = $tipe->sortBy(fn (RoomType $t) => $t->id === $penanda['id'] ? 0 : 1)->values();
        }

        return view('livewire.tamu.daftar-kamar', [
            'cari' => $cari,
            'tipe' => $tipe,
            'jumlahTamu' => $tamu,
            'semuaPenuh' => $sisa !== null && $tipe->isNotEmpty() && $tipe->every(fn ($t) => $t->habis),
            'saran' => $this->saranTipe(),
            'penanda' => $penanda,
            'ringkasan' => $this->ringkasanPilihan(),
            'rekomendasi' => $this->rekomendasi(),
            'queryCari' => $this->queryCari(),
            'susunanTamu' => $this->susunanTamu(),
            // Batas dewasa dan anak per kamar di panel pencarian (RoomType::batasPencarian: dewasa maks 4, anak maks 2)
            'batasTamu' => RoomType::batasPencarian(),
            'ketentuan' => $this->ketentuan(),
            // "Lihat ketentuan lengkap": batas bertanggal bila tanggal sudah dipilih, aturan umum bila belum
            'kebijakan' => $cari->masuk ? DetailMenginap::kebijakan($cari->masuk, null) : DetailMenginap::kebijakanUmum(),
            'pesanLagi' => $this->pesanLagi($semua),
        ])->layout('components.layouts.guest', ['title' => 'Kamar']);
    }

    /**
     * Kartu "Pesan lagi": tipe + jenis kasur kamar yang paling sering ditempati pada kunjungan pribadi tamu yang masuk
     * (kamar langganan, ProfilPelanggan). Tidak tampil untuk tamu belum masuk, akun tanpa data pelanggan atau tanpa kunjungan
     * pribadi, dan bila tipe atau kasurnya sudah tidak aktif.
     *
     * @return array{tipe: RoomType, kasur: string, terakhir: string, url: string, foto: ?string}|null
     */
    private function pesanLagi(Collection $semua): ?array
    {
        $pelanggan = Auth::user()?->customer;
        $p = $pelanggan ? app(ProfilPelanggan::class)->untuk($pelanggan) : null;
        $k = $p['kamar'] ?? null;
        $t = $k ? $semua->firstWhere('id', $k['tipe_id']) : null;
        if (! $t || ! in_array($k['kasur'], $t->kodeKasur, true)) {
            return null;
        }

        return [
            'tipe' => $t,
            'kasur' => Room::labelKasur($k['kasur']),
            'terakhir' => Carbon::parse($p['kunjungan']['terakhir_pribadi'])->translatedFormat('F Y'),
            // Tanggal tidak diisi otomatis; jenis kasur ditandai di halaman detail
            'url' => route('kamar.tipe', ['kode' => Str::lower($t->code), 'kasur' => $k['kasur']]).'#pilih-kasur',
            'foto' => $t->photoUrls()[0] ?? null,
        ];
    }

    /**
     * Penanda "Cocok untuk susunan tamu", pengganti badge tipe lama: hanya setelah tamu mencari (tanggal dan jumlah tamu).
     * Diberikan ke tipe yang bisa memuat SEMUA tamu pencarian (total dewasa dan anak) dalam 1 kamar, dengan atau tanpa extra
     * bed (RoomType::kecocokan: MUAT / MUAT_EXTRA), pada jenis kasur yang masih tersedia di tanggal itu. Beberapa tipe cocok:
     * hanya yang termurah. Tidak ada yang muat dalam 1 kamar (rombongan besar): null.
     * Teks: "✓ Cocok untuk 4 dewasa, 2 anak dalam 1 kamar", ditambah " (dengan extra bed)" bila jenis kasur yang tersedia
     * hanya muat dengan extra bed.
     *
     * @param  Collection<int, RoomType>  $tipe  sudah berisi barisKasur (sisa per jenis kasur)
     * @return array{id: int, teks: string, extra: bool}|null
     */
    private function penandaCocok(Collection $tipe, PencarianInap $cari): ?array
    {
        if (! $cari->aktif()) {
            return null;
        }
        $total = $this->jumlahTamu();
        $dewasa = (int) $total['dewasa'];
        $anak = (int) $total['anak'];
        $calon = $tipe->map(function (RoomType $t) use ($dewasa, $anak) {
            // Jenis kasur yang masih tersedia dan muat; tanpa extra bed didahulukan
            $cocok = collect($t->barisKasur)->filter(fn ($k) => (int) $k['sisa'] > 0)
                ->map(fn ($k) => $t->kecocokan($k['kode'], $dewasa, $anak, $this->extraTersedia()))
                ->reject(fn ($c) => $c === RoomType::TIDAK_MUAT)
                ->sortBy(fn ($c) => RoomType::URUT_KECOCOKAN[$c])->first();

            return $cocok ? ['tipe' => $t, 'extra' => $cocok === RoomType::MUAT_EXTRA] : null;
        })->filter()->sortBy(fn ($c) => [(float) $c['tipe']->base_price, $c['tipe']->id])->first();
        if (! $calon) {
            return null;
        }
        $orang = $dewasa.' dewasa'.($anak > 0 ? ", {$anak} anak" : '');

        return [
            'id' => $calon['tipe']->id,
            'teks' => "✓ Cocok untuk {$orang} dalam 1 kamar".($calon['extra'] ? ' (dengan extra bed)' : ''),
            'extra' => $calon['extra'],
        ];
    }
}
