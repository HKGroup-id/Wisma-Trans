<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Footer halaman tamu: Merek, Jelajahi, Jam layanan, Hubungi kami, lalu baris hak cipta. Jam dan kontak dari pengaturan,
 * config/wisma.php, dan JadwalResto (tidak ditulis manual di Blade).
 */
class FooterTamuTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
    }

    private function footer(string $url): string
    {
        return Str::after($this->get($url)->assertOk()->getContent(), '<footer');
    }

    public function test_F01_empat_kolom_dan_baris_hak_cipta(): void
    {
        $f = $this->footer(route('home'));
        foreach ([
            'Simple · Clean · Favour', 'Jelajahi', 'Jam layanan', 'Check-in', '14:00 WITA', 'Check-out', '12:00 WITA', 'Resto', '07:00–22:00 WITA',
            'Resepsionis', '24 jam', 'Hubungi kami', 'Jln. Soekarno Hatta No. 17', 'Lihat di Google Maps', '0822-9222-4111', 'Telepon atau WhatsApp',
            'wismatrans@gmail.com', 'Pengajuan untuk instansi', '© '.now()->year.' Wisma Trans. Hak cipta dilindungi.',
        ] as $teks) {
            $this->assertStringContainsString($teks, $f, $teks);
        }
        $this->assertStringContainsString('href="mailto:wismatrans@gmail.com"', $f);
        $this->assertStringContainsString('href="'.route('instansi').'"', $f);
        $this->assertStringNotContainsString('Semua hak dilindungi', $f);

        // Tautan cepat memakai route yang ada, berurutan
        $jelajahi = Str::before(Str::after($f, 'data-footer-jelajahi'), '</nav>');
        preg_match_all('/<a href="([^"]+)"[^>]*>([^<]+)<\/a>/', $jelajahi, $m);
        $this->assertSame(['Kamar', 'Resto', 'Laundry', 'Aula', 'Cek Pesanan', 'Ketentuan', 'Kontak'], array_map('trim', $m[2]));
        $this->assertSame([route('kamar'), route('menu'), route('laundry'), route('aula'), route('cek'), route('ketentuan'), route('kontak')], $m[1]);
    }

    public function test_F03_tamu_yang_sudah_masuk_mendapat_pesanan_saya_bukan_cek_pesanan(): void
    {
        $this->actingAs($this->akun('customer'));
        $jelajahi = Str::before(Str::after($this->footer(route('kontak')), 'data-footer-jelajahi'), '</nav>');
        $this->assertStringContainsString('href="'.route('pesanan').'"', $jelajahi);
        $this->assertStringContainsString('Pesanan saya', $jelajahi);
        $this->assertStringNotContainsString(route('cek'), $jelajahi);
    }

    public function test_F02_jam_dan_email_mengikuti_pengaturan_dan_config(): void
    {
        DB::table('settings')->insert([
            ['setting_key' => 'check_in_time', 'value' => '13:00', 'type' => 'time', 'description' => 'Jam check-in'],
            ['setting_key' => 'resto_open_time', 'value' => '08:00', 'type' => 'time', 'description' => 'Jam buka Resto'],
        ]);
        Cache::forget('settings.all');
        config(['wisma.email' => 'reservasi.wismatrans.malili.lutim@contoh.id']);
        $this->assertSame('08:00', Setting::get('resto_open_time'));

        $f = $this->footer(route('kontak'));
        $this->assertStringContainsString('13:00 WITA', $f);
        $this->assertStringContainsString('08:00–22:00 WITA', $f);
        // Email panjang tetap di dalam kolom (dipatahkan)
        $this->assertMatchesRegularExpression('/<span class="[^"]*break-words[^"]*">reservasi\.wismatrans\.malili\.lutim@contoh\.id<\/span>/', $f);
    }
}
