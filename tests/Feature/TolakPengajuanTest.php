<?php

namespace Tests\Feature;

use App\Livewire\Staf\Reservasi\PengajuanInstansi;
use App\Mail\RingkasanReservasi;
use App\Models\Reservation;
use App\Services\Notifikasi\NotifikasiReservasi;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Concerns\DataContohWisma;
use Tests\TestCase;

/**
 * Penolakan pengajuan instansi: dialog Tolak di panel staf (alasan wajib minimal 10 karakter, pilihan cepat, pratinjau),
 * pesan WhatsApp dan email ke narahubung, serta halaman status pengajuan yang ditolak dengan tombol Ajukan kembali.
 */
class TolakPengajuanTest extends TestCase
{
    use DataContohWisma, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataContoh();
        $this->withoutVite();
        Mail::fake();
        config(['services.fonnte.token' => 'uji-fonnte']);
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
    }

    private function ajukan(): Reservation
    {
        $this->masukSebagaiPic();
        $this->post(route('instansi.store'), [
            'instansi' => 'PT Sinar Palopo', 'alamat_instansi' => 'Jl. Andi Djemma No. 1, Palopo', 'telepon_instansi' => '0474321456', 'name' => 'Rachel Simanjuntak', 'phone' => '081455500006', 'email' => 'rachel@contoh.id',
            'masuk' => '2026-10-29', 'keluar' => '2027-01-27', 'jumlah' => 10, 'peserta' => 20, 'catatan' => 'tes input',
        ])->assertRedirect();

        return Reservation::sole();
    }

    private function pesanKe(string $hp): ?string
    {
        return collect(Http::recorded())->map(fn ($x) => $x[0])->filter(fn (Request $q) => $q['target'] === $hp)
            ->map(fn (Request $q) => $q['message'])->first(fn ($m) => str_contains($m, 'belum dapat kami terima'));
    }

    public function test_T01_dialog_tolak_alasan_wajib_minimal_10_karakter_dan_chip_mengisi_isian(): void
    {
        $r = $this->ajukan();

        $dialog = Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('open', $r->id, 'tolak')
            ->assertSee('role="dialog"', false)->assertSee('aria-modal="true"', false)->assertSee('aria-labelledby="tolak-judul"', false)
            ->assertSee('Tolak pengajuan RSV-0001')->assertSee('PT Sinar Palopo')->assertSee('belum tertaut')
            ->assertSee('placeholder="Tuliskan alasan yang jelas dan sopan untuk narahubung"', false)->assertSee('maxlength="255"', false)
            // Nomor narahubung disamarkan
            ->assertSee('Rachel Simanjuntak · 0814****0006')
            ->assertSee('Pratinjau pesan')->assertSee('menyetujui dengan penyesuaian');

        // Ringkasan dalam grid berlabel; catatan pemohon di bawah grid, tidak digabung ke subjudul
        $modal = Str::after($dialog->html(), 'data-ringkasan-tolak');
        $this->assertMatchesRegularExpression('/Tanggal<\/dt>\s*<dd[^>]*>29 Okt 2026 – 27 Jan 2027<\/dd>/u', $modal);
        foreach ([['Malam', '90'], ['Kamar diajukan', '10'], ['Jumlah tamu', '20 orang']] as [$label, $nilai]) {
            $this->assertMatchesRegularExpression('/'.$label.'<\/dt>\s*<dd[^>]*>'.$nilai.'<\/dd>/u', $modal);
        }
        $this->assertMatchesRegularExpression('/Catatan pemohon:<\/span>\s*<p[^>]*line-clamp-2[^>]*>tes input<\/p>/u', $modal);
        $this->assertStringNotContainsString('081455500006', $modal);
        $this->assertStringNotContainsString('tes input', Str::before(Str::after($dialog->html(), 'id="tolak-judul"'), 'data-ringkasan-tolak'));
        foreach (PengajuanInstansi::ALASAN_CEPAT as $chip) {
            $dialog->assertSee($chip);
        }

        // Tanpa alasan atau kurang dari 10 karakter ditolak; status tidak berubah
        $dialog->call('tolak')->assertHasErrors(['alasan' => 'required']);
        $dialog->set('alasan', '  pendek  ')->call('tolak')->assertHasErrors(['alasan' => 'min'])->assertSee('Alasan minimal 10 karakter.');
        $this->assertSame('waiting_approval', $r->fresh()->status);

        // Tiap chip mengganti isian dengan templatnya, berisi tanggal dan jumlah kamar pengajuan
        $templat = [
            'Seluruh kamar kami sudah terisi pada 29 Okt 2026 – 27 Jan 2027, sehingga belum dapat kami sediakan untuk rombongan Bapak/Ibu. Bila jadwal dapat disesuaikan, kami dengan senang hati membantu mencarikan tanggal lain.',
            'Kamar yang tersedia pada 29 Okt 2026 – 27 Jan 2027 belum mencukupi untuk 10 kamar yang diajukan. Bapak/Ibu dapat mengajukan kembali dengan jumlah kamar lebih sedikit atau tanggal lain, dan kami siap membantu.',
            'Data pengajuan yang kami terima belum lengkap sehingga belum dapat kami proses. Mohon Bapak/Ibu mengajukan kembali dengan data lengkap, atau hubungi resepsionis kami agar dapat kami bantu.',
            'Pada 29 Okt 2026 – 27 Jan 2027 kami belum dapat menerima pemesanan karena ada kegiatan atau perawatan fasilitas yang sudah terjadwal. Bila berkenan, Bapak/Ibu dapat mengajukan tanggal lain dan kami siap membantu.',
        ];
        $this->assertSame($templat, PengajuanInstansi::templatAlasan($r->fresh('request')));
        $dialog->set('alasan', 'Teks lama yang diketik sendiri');
        foreach ($templat as $i => $isi) {
            $dialog->call('pakaiAlasan', $i)->assertSet('alasan', $isi)->assertHasNoErrors();
        }
        // Templat dikirim ke peramban untuk chip aktif dan konfirmasi timpa; label chip tetap pendek
        $dialog->assertSee('data-konfirmasi-ganti', false)->assertSee('Ganti alasan yang sudah diketik?')
            ->assertSeeHtml('Jumlah kamar tidak mencukupi</button>');

        // Saran: buka Tinjau dan setujui untuk pengajuan yang sama
        $dialog->call('open', $r->id, 'setuju')->assertSet('mode', 'setuju')->assertSet('selectedId', $r->id)->assertSee('data-tinjau-pengajuan', false);
    }

    public function test_T02_penolakan_berhasil_menyimpan_alasan_dan_mengirim_whatsapp_serta_email(): void
    {
        $r = $this->ajukan();

        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('open', $r->id, 'tolak')
            ->call('pakaiAlasan', 0)
            ->call('tolak')->assertHasNoErrors()
            ->assertSet('selectedId', null)->assertSet('mode', '')
            ->assertDispatched('toast', teks: 'Pengajuan RSV-0001 ditolak. Alasan sudah dikirim ke narahubung.')
            ->assertDontSee('data-modal-tolak', false)
            ->set('tab', 'diputuskan')->assertSee('RSV-0001')->assertSee('Seluruh kamar kami sudah terisi pada 29 Okt 2026 – 27 Jan 2027');

        $r->refresh();
        $this->assertSame('rejected', $r->status);
        $alasan = PengajuanInstansi::templatAlasan($r)[0];
        $this->assertSame($alasan, $r->logs()->where('status', 'rejected')->value('note'));

        $this->assertSame("Halo Rachel,\n\n"
            ."Terima kasih telah mengajukan reservasi di Wisma Trans. Mohon maaf, pengajuan *RSV-0001* untuk *PT Sinar Palopo* belum dapat kami terima.\n\n"
            ."*RINCIAN PENGAJUAN*\nMenginap: Kam, 29 Okt 2026 – Rab, 27 Jan 2027 (90 malam)\nKamar: 10 · Tamu: 20 orang\n\n"
            ."*ALASAN*\n{$alasan}\n\n"
            ."Anda dapat mengajukan kembali dengan tanggal atau jumlah kamar lain:\n".route('instansi')."\n\n"
            ."Rincian pengajuan:\n".$r->urlStatus()."\n\n"
            ."Ada pertanyaan? Hubungi resepsionis 0822-9222-4111.\n\n"
            ."Salam,\nWisma Trans", $this->pesanKe('081455500006'));

        $m = Mail::sent(RingkasanReservasi::class, fn (RingkasanReservasi $m) => $m->subjek === 'Pengajuan RSV-0001 belum dapat kami terima')->sole();
        $this->assertTrue($m->hasTo('rachel@contoh.id'));
        $html = $m->render();
        foreach (['Pengajuan ditolak', 'data-ikon-silang', 'Pengajuan belum dapat kami terima',
            'Halo Rachel, terima kasih telah mengajukan reservasi di Wisma Trans. Mohon maaf, pengajuan RSV-0001 untuk PT Sinar Palopo belum dapat kami terima.',
            'Kamis, 29 Okt 2026', 'Rabu, 27 Jan 2027', '90 malam', '10 kamar diajukan', '20 orang',
            'data-alasan-tolak', e($alasan),
            'href="'.route('instansi').'"', 'Ajukan kembali', 'href="'.e($r->urlStatus()).'"', 'Lihat rincian pengajuan'] as $isi) {
            $this->assertStringContainsString($isi, $html);
        }
        $this->assertDoesNotMatchRegularExpression('/Rp\s?\d/', $html);
        $this->assertStringNotContainsString('Akses cek pesanan', $html);
        // Versi teks biasa
        $teks = str_replace("\r\n", "\n", view('mail.ringkasan-reservasi-teks', $m->isi)->render());
        $this->assertStringContainsString("ALASAN\n{$alasan}", $teks);
        $this->assertStringContainsString('Ajukan kembali: '.route('instansi'), $teks);
        $this->assertStringContainsString('Lihat rincian pengajuan: '.$r->urlStatus(), $teks);
    }

    public function test_T03_tanda_format_whatsapp_di_alasan_tidak_merusak_pesan(): void
    {
        $r = $this->ajukan();
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('open', $r->id, 'tolak')
            ->set('alasan', '*Semua* kamar_penuh ~sampai~ Januari')
            ->call('tolak')->assertHasNoErrors();

        $pesan = $this->pesanKe('081455500006');
        preg_match('/\*ALASAN\*\n(.+)\n/', $pesan, $m);
        $this->assertSame("\u{2217}Semua\u{2217} kamar\u{02CD}penuh \u{223C}sampai\u{223C} Januari", $m[1]);
        // Hanya tanda tebal milik pesan sendiri
        $this->assertSame(8, substr_count($pesan, '*'));

        // Pratinjau di dialog memakai teks yang sama, tanpa tautan bertoken
        $teks = app(NotifikasiReservasi::class)->teksDitolak($r->fresh(), 'Kamar penuh', '(tautan rincian pengajuan)');
        $this->assertStringContainsString("Rincian pengajuan:\n(tautan rincian pengajuan)", $teks);
        $this->assertStringNotContainsString((string) $r->access_token, $teks);
    }

    public function test_T04_halaman_status_ditolak_dan_ajukan_kembali_terisi(): void
    {
        $r = $this->ajukan();
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('open', $r->id, 'tolak')->set('alasan', 'Kamar penuh pada tanggal tersebut')->call('tolak')->assertHasNoErrors();
        auth()->logout();

        $ulang = route('instansi', ['instansi' => 'PT Sinar Palopo', 'nama' => 'Rachel Simanjuntak', 'hp' => '081455500006', 'email' => 'rachel@contoh.id']);
        $this->get($r->fresh()->urlStatus())->assertOk()
            ->assertSee('data-kotak-ditolak', false)->assertSee('Pengajuan belum dapat kami terima')
            ->assertSeeInOrder(['Alasan', 'Kamar penuh pada tanggal tersebut', 'Ajukan kembali'])
            ->assertDontSee('Ditolak: Kamar penuh')
            ->assertSee('href="'.e($ulang).'"', false);

        // Formulir pengajuan terisi dari parameter query, tanpa menyimpan apa pun
        $this->get($ulang)->assertOk()
            ->assertSee('value="PT Sinar Palopo"', false)->assertSee('value="Rachel Simanjuntak"', false)
            ->assertSee('value="081455500006"', false)->assertSee('value="rachel@contoh.id"', false);
        $this->assertSame(1, Reservation::count());
    }

    public function test_T05_templat_alasan_tanggal_singkat_maksimal_255_dan_suntingan_terkirim_apa_adanya(): void
    {
        $r = $this->ajukan();
        $q = $r->request;

        // Format tanggal singkat: satu bulan, beda bulan, beda tahun
        $tgl = fn (string $a, string $b) => PengajuanInstansi::tanggalSingkat(CarbonImmutable::parse($a), CarbonImmutable::parse($b));
        $this->assertSame('20–23 Okt 2026', $tgl('2026-10-20', '2026-10-23'));
        $this->assertSame('29 Okt – 3 Nov 2026', $tgl('2026-10-29', '2026-11-03'));
        $this->assertSame('29 Des 2026 – 27 Jan 2027', $tgl('2026-12-29', '2027-01-27'));

        // Tanggal terpanjang (dua digit, beda tahun) dan jumlah kamar terbanyak: semua templat tetap paling banyak 255 karakter
        $q->update(['check_in_date' => '2026-12-29', 'check_out_date' => '2027-01-27', 'room_count' => 32]);
        $templat = PengajuanInstansi::templatAlasan($r->fresh('request'));
        $this->assertStringContainsString('29 Des 2026 – 27 Jan 2027', $templat[0]);
        $this->assertStringContainsString('untuk 32 kamar yang diajukan', $templat[1]);
        $this->assertLessThanOrEqual(PengajuanInstansi::ALASAN_MAKS, max(array_map('mb_strlen', $templat)));
        $this->assertSame(PengajuanInstansi::ALASAN_MAKS, 255);

        // Templat yang disunting dikirim dan disimpan apa adanya
        $sunting = str_replace('Bila jadwal dapat disesuaikan', 'Bila jadwal dapat dimajukan sepekan', $templat[0]);
        Livewire::actingAs($this->akun('manager'))->test(PengajuanInstansi::class)
            ->call('open', $r->id, 'tolak')->call('pakaiAlasan', 0)->assertSet('alasan', $templat[0])
            ->set('alasan', $sunting)->call('tolak')->assertHasNoErrors();
        $this->assertSame($sunting, $r->logs()->where('status', 'rejected')->value('note'));
        $this->assertStringContainsString("*ALASAN*\n{$sunting}\n\n", $this->pesanKe('081455500006'));
    }
}
