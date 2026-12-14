<?php

namespace Tests\Feature;

use App\Livewire\Staf\Pelanggan\Instansi as InstansiPelanggan;
use App\Models\Customer;
use App\Models\Institution;
use App\Models\Invoice;
use App\Support\Nomor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Modal detail instansi (Pelanggan › Instansi): kepala dengan lencana dan tombol (Verifikasi, Ubah data, menu ⋯),
 * peringatan instansi belum diverifikasi, empat kotak angka (termasuk piutang berjalan), Data kantor, dan narahubung
 * berurutan utama → aktif → nonaktif dengan aksi di menu ⋯.
 */
class DetailInstansiTampilanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    private Institution $ins;

    private Customer $utama;

    private Customer $aktif;

    private Customer $nonaktif;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();

        $this->ins = Institution::create(['name' => 'PT Uji Tampilan', 'code' => 'UJI', 'address' => 'Jl. Uji No. 1', 'phone' => '0474321000',
            'default_billing_scheme' => 'due_after_checkout', 'due_days' => 14]);
        // Nama utama sengaja di akhir abjad: tetap tampil paling atas
        $this->utama = Customer::create(['full_name' => 'Zaki Utama', 'phone' => '081355500901', 'institution_id' => $this->ins->id, 'is_active' => true]);
        $this->aktif = Customer::create(['full_name' => 'Andi Aktif', 'phone' => '081355500902', 'institution_id' => $this->ins->id, 'is_active' => true]);
        $this->nonaktif = Customer::create(['full_name' => 'Ani Nonaktif', 'phone' => '081355500903', 'institution_id' => $this->ins->id, 'is_active' => false]);
        $this->ins->update(['primary_contact_id' => $this->utama->id]);
    }

    private function buka()
    {
        return Livewire::actingAs($this->akun('manager'))->test(InstansiPelanggan::class)->call('open', $this->ins->id);
    }

    public function test_DI01_belum_diverifikasi_kepala_peringatan_dan_tanpa_kartu_profil_lama(): void
    {
        $batas = Institution::batasMalamBaru();
        $this->buka()
            ->assertSeeHtml('data-status-instansi="baru"')->assertSeeHtml('data-segmen>Instansi')->assertSee('Kode')->assertSee('UJI')
            ->assertSeeHtml('data-tombol-verifikasi')->assertDontSeeHtml('data-tombol-batal-verifikasi')->assertSeeHtml('data-mulai-gabung')
            ->assertSeeInOrder(["Belum diverifikasi. Instansi ini hanya boleh menginap paling lama {$batas} malam dan harus lunas di depan.", 'Skema Jatuh tempo setelah check-out baru berlaku setelah diverifikasi.'])
            ->assertDontSeeHtml('data-verifikasi-instansi')->assertDontSee('Kunjungan:')
            ->assertSeeInOrder(['Kunjungan', '0 kali', 'belum pernah menginap', 'Total malam', 'Total belanja', 'Piutang berjalan'])
            ->assertSee('Data kantor')->assertSee('0474321000')
            // Verifikasi dari tombol kepala membuka formulir di badan modal
            ->call('mulaiVerifikasi', 'verifikasi')->assertSeeHtml('data-form-verifikasi')->assertSee('Catatan verifikasi');

        // Skema lunas di depan: tanpa kalimat skema
        $this->ins->update(['default_billing_scheme' => 'upfront', 'due_days' => null]);
        $this->buka()->assertSee('harus lunas di depan.')->assertDontSee('baru berlaku setelah diverifikasi');
    }

    public function test_DI02_terverifikasi_teks_diverifikasi_menu_batal_dan_tanpa_peringatan(): void
    {
        $this->ins->update(['verified_at' => '2026-10-01 10:00:00', 'verified_by' => $this->akun('manager')->id, 'verification_note' => 'Telepon kantor resmi, dijawab bagian umum']);
        $this->buka()
            ->assertSeeHtml('data-status-instansi="terverifikasi"')->assertSee('Diverifikasi '.$this->akun('manager')->name.', 1 Okt 2026')
            ->assertDontSeeHtml('data-tombol-verifikasi>')->assertSeeHtml('data-tombol-batal-verifikasi')
            ->assertDontSeeHtml('data-peringatan-instansi-baru')->assertSee('dijawab bagian umum');
    }

    public function test_DI03_piutang_berjalan_merah_dan_bertaut(): void
    {
        $this->buka()->assertDontSeeHtml('class="text-status-dirty">Rp');
        Invoice::create(['invoice_number' => Nomor::nota(), 'invoice_type' => 'service', 'customer_id' => $this->utama->id, 'institution_id' => $this->ins->id,
            'payment_term' => 'credit', 'issue_date' => '2026-10-01', 'due_date' => '2026-10-20', 'subtotal' => 450000, 'total_amount' => 450000, 'status' => 'issued']);
        $html = $this->buka()->html();
        $this->assertMatchesRegularExpression('/data-piutang-instansi>\s*(<!--\[if BLOCK\]><!\[endif\]-->)?\s*<a href="'.preg_quote(route('staf.keuangan.piutang', ['lihat' => $this->ins->id]), '/').'" class="text-status-dirty">Rp450\.000<\/a>/', $html);
    }

    public function test_DI04_narahubung_utama_aktif_nonaktif_dan_menu_aksi(): void
    {
        $lw = $this->buka()->assertSee('Narahubung (3)')->assertSee('+ Tambah narahubung')
            ->assertSeeInOrder(['Zaki Utama', 'Andi Aktif', 'Ani Nonaktif'])
            ->assertSee('Belum dikonfirmasi')->assertDontSee('PIC belum dikonfirmasi');
        $html = $lw->html();
        // Utama: Konfirmasi + menu (tanpa Jadikan utama); aktif: menu dengan Jadikan utama; nonaktif: Aktifkan lagi
        $baris = fn (Customer $c) => (string) preg_replace('/^.*?data-pic-instansi="'.$c->id.'"(.*?)(data-pic-instansi=|$).*/s', '$1', $html);
        $this->assertStringContainsString('data-tombol-konfirmasi-pic', $baris($this->utama));
        $this->assertStringNotContainsString('Jadikan utama', $baris($this->utama));
        $this->assertStringContainsString('Nonaktifkan', $baris($this->utama));
        $this->assertStringContainsString('Jadikan utama', $baris($this->aktif));
        $this->assertStringContainsString('Aktifkan lagi', $baris($this->nonaktif));

        $lw->call('jadikanUtama', $this->aktif->id)->assertSeeInOrder(['Andi Aktif', 'Zaki Utama', 'Ani Nonaktif']);
    }
}
