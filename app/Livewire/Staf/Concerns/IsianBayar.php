<?php

namespace App\Livewire\Staf\Concerns;

use App\Services\Keuangan\DetailBayar;
use App\Services\Keuangan\PembayaranService;
use App\Services\Reservasi\FolioService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Isian pencatatan pembayaran manual di meja yang dipakai bersama (check-out, Nota, Piutang Instansi, Tagihan Bulanan),
 * tampil lewat partial livewire.staf.partials.isian-bayar. Metode berupa tombol segmen; isian wajib menyesuaikan metode:
 *   Tunai          uang diterima (≥ nominal; kembalian dihitung)
 *   Transfer bank  bank pengirim, nama pengirim (nomor referensi opsional)
 *   QRIS           nomor referensi/RRN dari struk
 *   Kartu debit/kredit  mesin EDC, 4 digit terakhir kartu, nomor approval
 * Nominal kosong berarti sisa tagihan. Hasilnya [nominal, catatan] untuk PembayaranService (DetailBayar::catatan).
 */
trait IsianBayar
{
    public string $jumlah = '';

    public string $metode = 'cash';

    public string $diterima = '';

    public string $bankPengirim = '';

    public string $namaPengirim = '';

    public string $referensi = '';

    public string $mesinEdc = '';

    public string $digitKartu = '';

    public string $approval = '';

    /** Kosongkan isian; $nominal mengisi nominal bawaan (sisa tagihan). */
    protected function kosongkanIsianBayar(?float $nominal = null, string $metode = 'cash'): void
    {
        $this->reset('diterima', 'bankPengirim', 'namaPengirim', 'referensi', 'mesinEdc', 'digitKartu', 'approval');
        $this->metode = $metode;
        $this->jumlah = $nominal !== null && $nominal > 0 ? number_format($nominal, 0, ',', '.') : '';
        $this->resetValidation(['jumlah', 'metode', 'diterima', 'bankPengirim', 'namaPengirim', 'referensi', 'mesinEdc', 'digitKartu', 'approval']);
    }

    /** Ganti metode: isian khusus metode sebelumnya dikosongkan supaya tidak ikut tersimpan. */
    public function updatedMetode(): void
    {
        $this->reset('diterima', 'bankPengirim', 'namaPengirim', 'referensi', 'mesinEdc', 'digitKartu', 'approval');
        $this->resetValidation();
    }

    /**
     * Periksa isian terhadap sisa tagihan.
     *
     * @param  array<string, string>  $metodeBoleh  bawaan PembayaranService::METODE
     * @return array{0: float, 1: string} nominal dan catatan detail metode
     */
    protected function periksaIsianBayar(float $sisa, ?string $konteks = null, ?array $metodeBoleh = null): array
    {
        $metodeBoleh ??= PembayaranService::METODE;
        $kartu = in_array($this->metode, ['debit_card', 'credit_card'], true);
        $aturan = [
            'metode' => ['required', Rule::in(array_keys($metodeBoleh))],
            'jumlah' => ['nullable', 'regex:/^[0-9.\s]+$/'],
        ];
        $aturan += match (true) {
            $this->metode === 'cash' => ['diterima' => ['required', 'regex:/^[0-9.\s]+$/']],
            $this->metode === 'bank_transfer' => [
                'bankPengirim' => ['required', 'string', 'max:40'],
                'namaPengirim' => ['required', 'string', 'max:80'],
                'referensi' => ['nullable', 'string', 'max:40'],
            ],
            $this->metode === 'qris' => ['referensi' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-\/ ]+$/']],
            $kartu => [
                'mesinEdc' => ['required', Rule::in(DetailBayar::mesinEdc())],
                'digitKartu' => ['required', 'digits:4'],
                'approval' => ['required', 'digits_between:4,12'],
            ],
            default => [],
        };
        $this->validate($aturan, [
            'metode.*' => 'Pilih metode pembayaran.',
            'jumlah.regex' => 'Isi angka, misalnya 350000.',
            'diterima.required' => 'Isi uang yang diterima.',
            'diterima.regex' => 'Isi angka, misalnya 500000.',
            'bankPengirim.required' => 'Isi bank pengirim.',
            'namaPengirim.required' => 'Isi nama pengirim.',
            'referensi.required' => 'Isi nomor referensi/RRN dari struk.',
            'referensi.regex' => 'Nomor referensi hanya huruf dan angka.',
            'mesinEdc.*' => 'Pilih mesin EDC.',
            'digitKartu.required' => 'Isi 4 digit terakhir kartu.',
            'digitKartu.digits' => 'Isi tepat 4 angka terakhir kartu.',
            'approval.required' => 'Isi nomor approval dari struk EDC.',
            'approval.digits_between' => 'Nomor approval hanya angka (4–12 digit).',
        ]);

        $angka = fn (string $v) => (float) preg_replace('/\D/', '', $v);
        $nominal = trim($this->jumlah) === '' ? round($sisa) : $angka($this->jumlah);
        if ($nominal <= 0) {
            throw ValidationException::withMessages(['jumlah' => $sisa > 0 ? 'Isi nominal lebih dari nol.' : 'Tagihan ini sudah lunas.']);
        }
        if ($nominal > round($sisa)) {
            throw ValidationException::withMessages(['jumlah' => 'Melebihi sisa tagihan '.FolioService::rp($sisa).'.']);
        }
        $diterima = $this->metode === 'cash' ? $angka($this->diterima) : null;
        if ($diterima !== null && $diterima < $nominal) {
            throw ValidationException::withMessages(['diterima' => 'Uang diterima kurang dari nominal '.FolioService::rp($nominal).'.']);
        }

        return [$nominal, DetailBayar::catatan($this->metode, [
            'diterima' => $diterima, 'bank' => $this->bankPengirim, 'nama' => $this->namaPengirim, 'referensi' => $this->referensi,
            'edc' => $this->mesinEdc, 'digit' => $this->digitKartu, 'approval' => $this->approval,
        ], $nominal, $konteks)];
    }
}
