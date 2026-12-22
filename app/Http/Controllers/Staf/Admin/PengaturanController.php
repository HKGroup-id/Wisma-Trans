<?php

namespace App\Http\Controllers\Staf\Admin;

use App\Models\Institution;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Parameter operasional wisma. Perubahan langsung dipakai seluruh halaman. */
class PengaturanController extends MasterController
{
    /**
     * Label, satuan (tampil di dalam isian; Rp sebagai awalan), batas, dan penjelasan singkat tiap kunci, dikelompokkan untuk tampilan.
     * Satuan "teks" berarti isian teks bebas.
     */
    private const KELOMPOK = [
        'Reservasi dan uang muka' => [
            'dp_min_percent' => ['Uang muka minimum', '%', 0, 100, 'Persentase dari total biaya kamar yang wajib dibayar saat memesan.'],
            'dp_due_hours' => ['Batas bayar uang muka', 'jam', 1, 168, 'Dihitung sejak memesan. Bila jam check-in lebih dulu, batasnya jam check-in.'],
            // Aturan instansi sendiri (baris dari database/sql/struktur-dan-data-tetap.sql; bawaan 7 malam, 72 jam, 7 hari)
            'dp_instansi_nights' => ['Uang muka instansi', 'malam', 1, 30, 'Biaya sekian malam pertama dibayar di muka setelah disetujui. Menginap tidak lebih dari itu dibayar lunas di muka.'],
            'dp_instansi_due_hours' => ['Batas bayar uang muka instansi', 'jam', 24, 168, 'Dihitung sejak disetujui. Bila jam check-in lebih dulu, batasnya jam check-in.'],
            'instansi_free_cancel_days' => ['Batal gratis instansi', 'hari', 1, 30, 'Batal paling lambat sekian × 24 jam sebelum jam check-in: uang muka kembali penuh. Sesudahnya atau tidak datang: uang muka hangus.'],
            // database/sql/struktur-dan-data-tetap.sql (Institution::batasMalamBaru)
            'instansi_baru_max_nights' => ['Batas malam instansi Baru', 'malam', 1, 60, 'Tanpa hak penuh (instansi belum diverifikasi atau PIC belum dikonfirmasi) hanya bisa disetujui sampai sekian malam dan lunas di depan. Bawaannya sama dengan malam uang muka, supaya tidak ada piutang. Lebih dari itu, verifikasi instansi dan PIC dulu.'],
            'extra_bed_max_qty' => ['Extra bed per kamar', 'unit', 0, 5, 'Jumlah maksimum extra bed di satu kamar.'],
        ],
        'Check-in dan check-out' => [
            'check_in_time' => ['Jam check-in', 'WITA', null, null, 'Kamar mulai bisa ditempati. Juga acuan batas ubah tanggal dan pembatalan.'],
            'early_check_in_from' => ['Early check-in mulai', 'WITA', null, null, 'Tamu boleh check-in lebih awal bila kamar sudah Siap. Kedatangan sebelum jam ini dihitung menginap malam sebelumnya.'],
            'check_out_time' => ['Jam check-out', 'WITA', null, null, 'Juga menjadi batas tamu dianggap tidak datang, sehari setelah tanggal masuk.'],
            'late_checkout_fee' => ['Biaya terlambat check-out', 'Rp', 0, 10000000, 'Ditambahkan otomatis bila check-out melewati jam check-out. Front office dapat membebaskannya dengan alasan.'],
        ],
        // Batas dihitung sampai jam check-in pada hari batas (ReservasiService::batasUbahDari dan batasBatalDari)
        'Ubah tanggal dan pembatalan' => [
            'reschedule_min_days' => ['Batas ubah tanggal', 'hari', 0, 30, 'Berapa hari sebelum tanggal kedatangan, sampai jam check-in.'],
            'reschedule_max_days' => ['Rentang tanggal baru', 'hari', 1, 365, 'Tanggal baru paling jauh berapa hari setelah tanggal masuk awal.'],
            'cancellation_min_days' => ['Batas batal dengan pengembalian', 'hari', 0, 30, '0 berarti H-1 pukul check-in, 1 berarti H-2, dan seterusnya.'],
            'cancellation_refund_percent' => ['Uang muka dikembalikan', '% uang muka', 0, 100, 'Bila dibatalkan sebelum batas. Setelah batas atau tidak datang, uang muka tidak dikembalikan.'],
        ],
        'Tagihan instansi' => [
            'reminder_days_before' => ['Pengingat tagihan', 'hari', 0, 60, 'Pengingat pertama ke instansi sekian hari sebelum jatuh tempo, lalu tepat hari jatuh tempo dan tiap 7 hari sesudahnya sampai lunas.'],
            'institution_letter_threshold' => ['Batas surat tagihan resmi', 'Rp', 0, 10000000000, 'Tagihan di atas nilai ini juga dibuatkan surat tagihan resmi.'],
            // Rekening tujuan yang tercetak di PDF tagihan bulanan dan surat tagihan (baris dari database/sql/struktur-dan-data-tetap.sql)
            'bank_name' => ['Nama bank', 'teks', 0, 60, 'Bank rekening tujuan yang tercetak di tagihan bulanan dan surat tagihan.'],
            'bank_account_number' => ['Nomor rekening', 'teks', 0, 40, 'Rekening tujuan pembayaran tagihan instansi.'],
            'bank_account_name' => ['Atas nama rekening', 'teks', 0, 100, 'Nama pemilik rekening sesuai buku tabungan.'],
        ],
        // Batas beban otomatis Smart Cleaning (baris dari database/sql/struktur-dan-data-tetap.sql)
        'Housekeeping' => [
            'hk_max_workload' => ['Batas beban staf HK murni', 'poin', 0.5, 20, 'Total poin tugas pembersihan paling banyak untuk staf yang hanya bertugas housekeeping.'],
            'hk_max_workload_multirole' => ['Batas beban staf multi-role', 'poin', 0.5, 20, 'Untuk staf yang juga bertugas di bagian lain. Biasanya lebih kecil dari batas HK murni.'],
        ],
        // Alamat, telepon, dan tautan peta di email ringkasan reservasi (App\Support\KontakWisma)
        'Kontak wisma' => [
            'hotel_address' => ['Alamat lengkap', 'teks', 0, 255, 'Alamat wisma yang tercetak di email dan nota.'],
            'hotel_phone' => ['Telepon/WhatsApp resepsionis', 'teks', 0, 30, 'Nomor yang dihubungi tamu dari email ringkasan reservasi.'],
            'maps_url' => ['Tautan Google Maps', 'teks', 0, 255, 'Dipakai tombol Petunjuk arah. Kosongkan untuk menyembunyikan tombol.'],
        ],
        // Jam operasional dipakai pilihan "Kapan disiapkan?" di halaman Resto (App\Services\Layanan\JadwalResto)
        'Restoran' => [
            'resto_open_time' => ['Jam buka Resto', 'WITA', null, null, 'Pesanan makanan paling awal disiapkan pada jam ini.'],
            'resto_close_time' => ['Jam tutup Resto', 'WITA', null, null, 'Pesanan harus siap sebelum jam ini. Slot terakhir 30 menit sebelumnya.'],
            'fnb_max_wait_minutes' => ['Batas tunggu pesanan makanan', 'menit', 1, 240, 'Pesanan yang menunggu lebih lama sejak masuk dapur ditandai terlambat.'],
            // Batas bayar online pesanan makanan (JadwalResto::batasBayar), juga masa berlaku transaksi di Midtrans.
            // Maksimal 30 menit: pesan nanti paling cepat 60 menit dari sekarang, dan batasnya 30 menit sebelum jam siap.
            'fnb_pay_now_minutes' => ['Batas bayar pesan sekarang', 'menit', 5, 30, 'Pesanan makanan yang dibayar online dibatalkan otomatis bila belum dibayar sekian menit setelah dibuat.'],
            'fnb_pay_later_minutes' => ['Batas bayar pesan nanti', 'menit', 15, 240, 'Untuk pesan nanti dan pra-pesan. Paling lambat 30 menit sebelum jam siap, dan tidak kurang dari batas pesan sekarang.'],
        ],
        // Kisaran harga yang tampil di beranda dan halaman /aula (baris dari database/sql/struktur-dan-data-tetap.sql)
        'Sewa aula' => [
            'hall_price_min' => ['Harga sewa mulai dari', 'Rp', 0, 100000000, 'Harga sewa per hari (full day) paling rendah.'],
            'hall_price_max' => ['Harga sewa paling tinggi', 'Rp', 0, 100000000, 'Harga sewa per hari (full day) paling tinggi.'],
        ],
    ];

    /** Satu kalimat penjelasan di kepala kartu tiap kelompok. */
    private const KETERANGAN_KELOMPOK = [
        'Reservasi dan uang muka' => 'Aturan pembayaran saat tamu memesan kamar.', // Termasuk uang muka dan batal gratis instansi
        'Check-in dan check-out' => 'Jam kedatangan, kepulangan, dan biaya keterlambatan. Semua jam memakai WITA.',
        'Ubah tanggal dan pembatalan' => 'Batas yang berlaku saat tamu mengubah tanggal atau membatalkan reservasi.',
        'Tagihan instansi' => 'Pengingat, surat tagihan, dan rekening yang tercetak di tagihan instansi.',
        'Housekeeping' => 'Batas beban kerja saat tugas pembersihan dibagi otomatis.',
        'Kontak wisma' => 'Tampil di email ringkasan reservasi dan nota tamu.',
        'Restoran' => 'Jam layanan Resto dan batas waktu pesanan makanan.',
        'Sewa aula' => 'Kisaran harga sewa yang tampil di beranda dan halaman Aula.',
    ];

    /**
     * Pengaturan yang tetap tampil walau barisnya belum ada di tabel settings: nilai bawaan, tipe, dan keterangan.
     * Barisnya dibuat lewat Setting::set saat pertama disimpan (atau dari file di database/sql).
     */
    private const BARIS_BAWAAN = [
        'early_check_in_from' => ['06:00', 'time', 'Jam mulai early check-in, hanya untuk kamar berstatus Siap'],
        // database/sql/struktur-dan-data-tetap.sql (bawaan sama dengan ReservasiService::malamUangMukaInstansi,
        // jamBatasBayarInstansi, dan hariBatalGratisInstansi)
        'dp_instansi_nights' => ['7', 'integer', 'jumlah malam pertama yang dibayar di muka oleh instansi'],
        'dp_instansi_due_hours' => ['72', 'integer', 'batas bayar uang muka instansi sejak disetujui (jam)'],
        'instansi_free_cancel_days' => ['7', 'integer', 'batas batal gratis instansi, hari sebelum check-in'],
        'instansi_baru_max_nights' => [Institution::BATAS_MALAM_BAWAAN, 'integer', 'batas malam menginap instansi yang belum diverifikasi'],
        // database/sql/struktur-dan-data-tetap.sql
        'reschedule_min_days' => ['1', 'integer', 'Ubah tanggal oleh tamu paling lambat N hari sebelum kedatangan, pukul jam check-in'],
        'reschedule_max_days' => ['30', 'integer', 'Tanggal masuk baru saat ubah tanggal paling lambat N hari setelah tanggal masuk awal'],
        // database/sql/struktur-dan-data-tetap.sql
        'hotel_address' => ['Jln. Soekarno Hatta No. 17, Malili, Luwu Timur, Sulawesi Selatan', 'string', 'Alamat lengkap wisma di email dan nota'],
        'hotel_phone' => ['0822-9222-4111', 'string', 'Telepon/WhatsApp resepsionis di email'],
        'maps_url' => ['https://maps.app.goo.gl/1zgjjPLge9yRiE4Y6', 'string', 'Tautan Google Maps; kosong = tombol Petunjuk arah disembunyikan'],
        // database/sql/struktur-dan-data-tetap.sql
        'cancellation_refund_percent' => ['100', 'integer', 'Persentase uang muka yang dikembalikan bila batal sebelum batas pembatalan'],
        'cancellation_min_days' => ['0', 'integer', 'Batal dengan pengembalian uang muka paling lambat (tanggal masuk - N - 1 hari) pukul jam check-in'],
        // Bawaan sama dengan JadwalResto::JAM_BUKA dan JAM_TUTUP
        'resto_open_time' => ['07:00', 'time', 'Jam buka Resto untuk pesanan makanan'],
        'resto_close_time' => ['22:00', 'time', 'Jam tutup Resto; pesanan harus siap sebelum jam ini'],
        // Bawaan sama dengan JadwalResto::MENIT_BAYAR_SEKARANG dan MENIT_BAYAR_NANTI
        'fnb_pay_now_minutes' => ['15', 'integer', 'Batas bayar online pesanan makanan pesan sekarang (menit sejak dibuat)'],
        'fnb_pay_later_minutes' => ['60', 'integer', 'Batas bayar online pesan nanti/pra-pesan (menit sejak dibuat, paling lambat 30 menit sebelum jam siap)'],
    ];

    public const PERINGATAN_MULTIROLE = 'Perhatian: batas multi-role lebih besar dari batas HK murni, padahal staf multi-role juga bertugas di bagian lain.';

    private static function multiRoleMelebihiMurni(mixed $multirole, mixed $murni): bool
    {
        return is_numeric($multirole) && is_numeric($murni) && (float) $multirole > (float) $murni;
    }

    public function edit(): View
    {
        $settings = self::denganBawaan(Setting::all()->keyBy('setting_key'));
        $terakhir = $settings->filter->exists->sortByDesc('updated_at')->first();

        return view('staf.admin.pengaturan', [
            'kelompok' => self::KELOMPOK,
            'keteranganKelompok' => self::KETERANGAN_KELOMPOK,
            'settings' => $settings,
            'terakhir' => $terakhir,
            'pengubah' => $terakhir?->updated_by ? User::find($terakhir->updated_by)?->name : null,
            'peringatanMultirole' => self::multiRoleMelebihiMurni($settings['hk_max_workload_multirole']->value ?? null, $settings['hk_max_workload']->value ?? null),
        ]);
    }

    /** Tambahkan baris bawaan yang belum ada di basis data (belum disimpan) supaya isiannya tetap tampil. */
    private static function denganBawaan($settings)
    {
        foreach (self::BARIS_BAWAAN as $kunci => [$nilai, $tipe, $ket]) {
            if (! isset($settings[$kunci])) {
                $settings[$kunci] = new Setting(['setting_key' => $kunci, 'value' => $nilai, 'type' => $tipe, 'description' => $ket]);
            }
        }

        return $settings;
    }

    public function update(Request $request): JsonResponse|RedirectResponse
    {
        $settings = self::denganBawaan(Setting::all()->keyBy('setting_key'));

        $aturan = [];
        foreach (self::KELOMPOK as $isi) {
            foreach ($isi as $kunci => [, , $min, $max]) {
                // Baris yang belum ada di basis data (file SQL belum dijalankan) dilewati
                if (! isset($settings[$kunci])) {
                    continue;
                }
                $aturan[$kunci] = match ($settings[$kunci]->type) {
                    'time' => ['required', 'date_format:H:i'],
                    'string' => ['nullable', 'string', "max:$max"],
                    'integer' => ['required', 'integer', "min:$min", "max:$max"],
                    default => ['required', 'numeric', "min:$min", "max:$max"],
                };
                // Baris bawaan yang belum tersimpan hanya diperiksa (dan dibuat) bila isiannya dikirim
                if (! $settings[$kunci]->exists) {
                    array_unshift($aturan[$kunci], 'sometimes');
                }
            }
        }
        $data = $request->validate($aturan, ['date_format' => 'Format jam tidak valid.']);
        // Early check-in harus dimulai sebelum jam check-in normal
        if (isset($data['early_check_in_from'], $data['check_in_time']) && $data['early_check_in_from'] >= $data['check_in_time']) {
            throw ValidationException::withMessages(['early_check_in_from' => 'Harus lebih awal dari jam check-in.']);
        }
        $bayarSekarang = (int) ($data['fnb_pay_now_minutes'] ?? $settings['fnb_pay_now_minutes']->value);
        $bayarNanti = (int) ($data['fnb_pay_later_minutes'] ?? $settings['fnb_pay_later_minutes']->value);
        if ((isset($data['fnb_pay_now_minutes']) || isset($data['fnb_pay_later_minutes'])) && $bayarNanti < $bayarSekarang) {
            throw ValidationException::withMessages(['fnb_pay_later_minutes' => 'Tidak boleh lebih singkat dari batas bayar pesan sekarang.']);
        }
        $buka = $data['resto_open_time'] ?? $settings['resto_open_time']->value;
        $tutup = $data['resto_close_time'] ?? $settings['resto_close_time']->value;
        if ((isset($data['resto_open_time']) || isset($data['resto_close_time'])) && substr($buka, 0, 5) >= substr($tutup, 0, 5)) {
            throw ValidationException::withMessages(['resto_close_time' => 'Harus lebih akhir dari jam buka Resto.']);
        }

        $diubah = 0;
        DB::transaction(function () use ($data, $settings, $request, &$diubah) {
            foreach ($data as $kunci => $nilai) {
                $nilai = trim((string) $nilai);
                if (! $settings[$kunci]->exists || $settings[$kunci]->value !== $nilai) {
                    Setting::set($kunci, $nilai, $request->user()->id, $settings[$kunci]->type, $settings[$kunci]->description);
                    $diubah++;
                }
            }
        });
        Cache::forget('settings.all');

        $pesan = $diubah ? 'Pengaturan disimpan dan langsung berlaku.' : 'Tidak ada pengaturan yang berubah.';
        // Hanya peringatan, tidak memblokir: owner boleh sengaja memberi staf multi-role batas lebih besar
        if (self::multiRoleMelebihiMurni(Setting::get('hk_max_workload_multirole'), Setting::get('hk_max_workload'))) {
            $pesan .= ' '.self::PERINGATAN_MULTIROLE;
        }

        return $this->selesai($request, $pesan);
    }
}
