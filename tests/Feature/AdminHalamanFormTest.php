<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Hall;
use App\Models\HallBooking;
use App\Models\Room;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Admin: formulir lebih dari tiga isian pindah ke halaman sendiri (…/tambah dan …/{id}/ubah) dengan izin sama dengan daftarnya;
 * formulir 1–3 isian tetap modal ringkas; sakelar aktif di baris tabel langsung tersimpan (JSON, bisa diurungkan).
 */
class AdminHalamanFormTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
    }

    public function test_AF01_halaman_tambah_dan_ubah_dengan_izin_sama_seperti_daftar(): void
    {
        $aula = Hall::create(['name' => 'Aula Utama', 'capacity' => 100, 'is_active' => true]);
        $layanan = Service::create(['code' => 'FNB99', 'name' => 'Nasi Goreng', 'category' => 'fnb', 'menu_group' => 'Nasi', 'department' => 'fnb', 'unit' => 'porsi', 'price' => 30000, 'is_active' => true]);
        $unitFasilitas = DB::table('facilities')->insertGetId(['name' => 'Pemanas Air Uji', 'category' => 'room', 'is_maintainable' => 1]);
        $unit = DB::table('facility_units')->insertGetId(['facility_id' => $unitFasilitas, 'unit_label' => 'AC-101', 'area_label' => 'Lantai 1', 'room_id' => $this->kamar('101')->id, 'is_active' => 1]);
        $halaman = [
            'tipe-kamar' => ['staf.tipe-kamar', $this->tipe('STD'), 'Ubah Standard Room'],
            'kamar' => ['staf.kamar', $this->kamar('101'), 'Ubah Kamar 101'],
            'aula' => ['staf.aula', $aula, 'Ubah Aula Utama'],
            'layanan' => ['staf.layanan', $layanan, 'Ubah Nasi Goreng'],
            'unit' => ['staf.unit-fasilitas', $unit, 'Ubah unit AC-101'],
            'pengguna' => ['staf.pengguna', $this->akun('fo'), 'Ubah Yusuf Ramadhan'],
        ];
        foreach ($halaman as [$nama, $model, $judul]) {
            $this->actingAs($this->akun('admin'))->get(route("$nama.create"))->assertOk()
                ->assertSee('data-halaman-form', false)->assertSee('Kembali ke daftar')->assertSee('name="_halaman" value="1"', false)
                ->assertSee('data-bilah-aksi', false)->assertSee('Batal');
            $this->get(route("$nama.edit", $model))->assertOk()->assertSee($judul)->assertSee('Simpan perubahan')
                ->assertSee('href="'.route("$nama.index").'"', false);
            // Izin sama dengan halaman daftar
            foreach (['manager', 'fo', 'hk'] as $peran) {
                $daftar = $this->actingAs($this->akun($peran))->get(route("$nama.index"))->status();
                $this->assertSame($daftar, $this->get(route("$nama.create"))->status(), "$nama $peran");
                $this->assertSame($daftar, $this->get(route("$nama.edit", $model))->status(), "$nama $peran");
            }
        }
    }

    public function test_AF02_daftar_tanpa_panel_tombol_ke_halaman_dan_sakelar(): void
    {
        $html = $this->actingAs($this->akun('admin'))->get(route('staf.kamar.index'))->assertOk()
            ->assertSee('href="'.route('staf.kamar.create').'"', false)
            ->assertSee('href="'.route('staf.kamar.edit', $this->kamar('101')).'"', false)
            ->assertSee('data-sakelar-aktif', false)->assertSee('role="switch"', false)
            ->assertDontSee('id="panel-judul"', false)->assertDontSee('>Nonaktifkan</button>', false)->getContent();
        $this->assertStringNotContainsString('<aside x-ref="panel"', $html);

        // Formulir 1–3 isian tetap modal ringkas
        $this->get(route('staf.fasilitas.index'))->assertOk()->assertSee('data-modal-ringkas', false);
        $this->get(route('staf.peran.index'))->assertOk()->assertSee('data-modal-ringkas', false);
        // Nonaktifkan pengguna tetap lewat konfirmasi yang menyebut namanya
        $this->get(route('staf.pengguna.index'))->assertOk()->assertSee('Nonaktifkan akun Yusuf Ramadhan?')->assertSee('>Nonaktifkan</button>', false);
    }

    public function test_AF03_simpan_dari_halaman_kembali_ke_daftar_dan_menyorot_baris(): void
    {
        $this->actingAs($this->akun('admin'));
        $isi = ['room_number' => '217', 'room_type_id' => $this->tipe('VIP')->id, 'floor' => 2, 'bed_type' => 'king', '_halaman' => '1'];
        $this->postJson(route('staf.kamar.store'), $isi)->assertOk()
            ->assertJson(['pesan' => 'Kamar berhasil ditambahkan.', 'redirect' => route('staf.kamar.index')]);
        $baru = Room::where('room_number', '217')->firstOrFail();
        $this->assertSame((string) $baru->id, session('sorot'));
        $this->get(route('staf.kamar.index', ['cari' => '217']))->assertOk()->assertSee('data-disorot', false)->assertSee('wt-baru', false);

        // Ubah: kembali ke daftar juga; tanpa _halaman (panel lama) tetap tanpa pengalihan
        $this->putJson(route('staf.kamar.update', $baru), ['_halaman' => '1'] + $isi + ['bed_type' => 'twin_single'])->assertOk()->assertJsonPath('redirect', route('staf.kamar.index'));
        $this->putJson(route('staf.kamar.update', $baru), ['_halaman' => ''] + $isi)->assertOk()->assertJsonMissingPath('redirect');

        // Galat validasi: 422 dengan pesan per isian (tampil di bawah isian, halaman tidak berpindah)
        $this->postJson(route('staf.kamar.store'), ['_halaman' => '1', 'room_number' => '', 'floor' => '', 'room_type_id' => '', 'bed_type' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['room_number', 'room_type_id', 'bed_type'])->assertJsonMissingPath('redirect');

        // Pengguna baru dari halaman
        $this->postJson(route('staf.pengguna.store'), ['_halaman' => '1', 'name' => 'Rudi Hartono', 'email' => 'rudi@wismatrans.id', 'phone' => '',
            'peran' => [(string) DB::table('roles')->where('code', 'front_office')->value('id')], 'password' => 'rahasia123'])
            ->assertOk()->assertJsonPath('redirect', route('staf.pengguna.index'));
        $this->assertSame((string) User::where('email', 'rudi@wismatrans.id')->value('id'), session('sorot'));
    }

    public function test_AF04_sakelar_aktif_json_dan_konfirmasi_bila_berdampak(): void
    {
        $this->actingAs($this->akun('admin'));
        $kamar = $this->kamar('110');
        $this->patchJson(route('staf.kamar.toggle', $kamar))->assertOk()->assertJson(['aktif' => false, 'pesan' => 'Kamar 110 dinonaktifkan.']);
        // Urungkan = sakelar sekali lagi
        $this->patchJson(route('staf.kamar.toggle', $kamar))->assertOk()->assertJson(['aktif' => true, 'pesan' => 'Kamar 110 diaktifkan.']);
        // Ditolak: pesan galat JSON (toast merah)
        $this->patchJson(route('staf.pengguna.toggle', $this->akun('admin')))->assertUnprocessable()->assertJsonPath('pesan', 'Anda tidak dapat menonaktifkan akun sendiri.');

        // Aula dengan pemesanan mendatang: baris membawa jumlah terdampak untuk konfirmasi singkat
        $aula = Hall::create(['name' => 'Aula Utama', 'capacity' => 100, 'is_active' => true]);
        HallBooking::create(['booking_code' => 'AUL-0001', 'hall_id' => $aula->id, 'customer_id' => Customer::create(['full_name' => 'Panitia Rapat', 'phone' => '081200001111'])->id, 'start_at' => now()->addDays(3), 'end_at' => now()->addDays(3)->addHours(4),
            'rental_price' => 1000000, 'status' => 'confirmed']);
        $html = $this->get(route('staf.aula.index'))->assertOk()->getContent();
        // Data baris di x-data (@js: tanda kutip ditulis ")
        $this->assertStringContainsString('terdampak'.chr(92).'u0022:1', $html);
        $this->assertStringContainsString('1 pemesanan mendatang memakai Aula Utama.', $html);
    }
}
