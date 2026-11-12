<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Penyusun pesan WhatsApp bergaya seragam (acuan: pesan reservasi dan pengajuan instansi):
 *
 *   *PESANAN LAUNDRY · LDR/2026/11/0003*
 *   Halo Rachel, cucian Anda sudah ditimbang.
 *
 *   *RINCIAN*
 *   Berat: 3,2 kg
 *
 *   Pantau pesanan:
 *   https://…
 *
 *   Ada pertanyaan? Hubungi resepsionis 0822-9222-4111.
 *
 * Baris pertama judul tebal huruf besar (jenis dan kode), lalu sapaan "Halo [nama depan]," untuk tamu atau kalimat
 * pembuka tanpa sapaan untuk staf. Bagian dipisah satu baris kosong; judul bagian tebal huruf besar; rincian berupa
 * "Label: nilai" atau daftar "- ". Tautan selalu di baris sendiri dengan label di atasnya. Teks dari pengguna
 * dibersihkan lewat TeksWa::aman.
 */
final class PesanWa
{
    /** @var list<string> */
    private array $bagian = [];

    private function __construct(string $judul)
    {
        $this->bagian[] = '*'.$judul.'*';
    }

    /** Judul tebal: jenis huruf besar dan kode apa adanya, "*PESANAN LAUNDRY · LDR/2026/11/0003*". */
    public static function judul(string $jenis, ?string $kode = null): self
    {
        return new self(Str::upper($jenis).($kode !== null && $kode !== '' ? ' · '.$kode : ''));
    }

    /** Sapaan tamu tepat di bawah judul: "Halo Rachel, cucian Anda sudah ditimbang." */
    public function sapa(?string $nama, string $kalimat): self
    {
        $depan = self::depan($nama);

        return $this->pembuka(($depan !== '' ? "Halo {$depan}, " : 'Halo, ').$kalimat);
    }

    /** Sapaan untuk instansi: narahubung ("Halo Andi, …"), atau "Yth. [instansi], …" bila belum ada narahubung. */
    public function sapaInstansi(?string $narahubung, string $instansi, string $kalimat): self
    {
        return $narahubung ? $this->sapa($narahubung, $kalimat) : $this->pembuka('Yth. '.TeksWa::aman($instansi).', '.$kalimat);
    }

    /** Kalimat pembuka tanpa sapaan (pesan internal staf), tepat di bawah judul. */
    public function pembuka(string $kalimat): self
    {
        $this->bagian[0] .= "\n".$kalimat;

        return $this;
    }

    /**
     * Bagian berjudul tebal huruf besar. $baris: [label => nilai] menjadi "Label: nilai", teks bebas apa adanya;
     * nilai null atau '' dilewati. $judul null: bagian tanpa judul.
     *
     * @param  array<int|string, string|int|float|null>  $baris
     */
    public function bagian(?string $judul, array $baris): self
    {
        $isi = [];
        foreach ($baris as $label => $nilai) {
            if ($nilai === null || $nilai === '') {
                continue;
            }
            $isi[] = is_string($label) ? "{$label}: {$nilai}" : (string) $nilai;
        }
        if ($isi) {
            $this->bagian[] = ($judul !== null ? '*'.Str::upper($judul)."*\n" : '').implode("\n", $isi);
        }

        return $this;
    }

    /**
     * Daftar "- " di bawah judul bagian.
     *
     * @param  iterable<string>  $butir
     */
    public function daftar(string $judul, iterable $butir): self
    {
        return $this->bagian($judul, collect($butir)->map(fn ($b) => '- '.$b)->all());
    }

    /** Paragraf bebas. */
    public function paragraf(?string $teks): self
    {
        if ($teks !== null && trim($teks) !== '') {
            $this->bagian[] = $teks;
        }

        return $this;
    }

    /** Tautan di baris sendiri dengan label di atasnya: "Pantau pesanan:\nhttps://…". */
    public function tautan(string $label, ?string $url): self
    {
        if ($url) {
            $this->bagian[] = rtrim($label, ':').":\n".$url;
        }

        return $this;
    }

    /** Penutup pesan tamu: "Ada pertanyaan? Hubungi resepsionis 0822-9222-4111." */
    public function penutupTamu(): self
    {
        $this->bagian[] = self::kontak();

        return $this;
    }

    public function teks(): string
    {
        return implode("\n\n", $this->bagian);
    }

    public function __toString(): string
    {
        return $this->teks();
    }

    /* ---------------- Format ---------------- */

    public static function kontak(): string
    {
        return 'Ada pertanyaan? Hubungi resepsionis '.KontakWisma::telepon().'.';
    }

    /** Nama depan aman untuk WhatsApp. */
    public static function depan(?string $nama): string
    {
        return TeksWa::aman(Str::before(trim((string) $nama), ' '));
    }

    /** "Rp1.234.000" */
    public static function rp(float|int|string|null $n): string
    {
        return 'Rp'.number_format((float) $n, 0, ',', '.');
    }

    /** "Jum, 6 Nov 2026" */
    public static function tanggal(?CarbonInterface $t): string
    {
        return (string) $t?->translatedFormat('D, j M Y');
    }

    /** "14.00 WITA" */
    public static function jam(?CarbonInterface $t): string
    {
        return $t ? $t->format('H.i').' WITA' : '';
    }

    /** "Jum, 6 Nov 2026 pukul 14.00 WITA" */
    public static function waktu(?CarbonInterface $t): string
    {
        return $t ? self::tanggal($t).' pukul '.self::jam($t) : '';
    }

    /** "Sab, 17 Okt 2026 pukul 18.00–22.00 WITA" atau "Sab, 17 Okt 2026 pukul 18.00 – Min, 18 Okt 2026 pukul 12.00 WITA" */
    public static function rentangWaktu(CarbonInterface $mulai, CarbonInterface $selesai): string
    {
        return $mulai->isSameDay($selesai)
            ? self::tanggal($mulai).' pukul '.$mulai->format('H.i').'–'.self::jam($selesai)
            : self::tanggal($mulai).' pukul '.$mulai->format('H.i').' – '.self::waktu($selesai);
    }

    /**
     * Baris email dari teks WhatsApp yang sama: tebal *…* menjadi **…** (Markdown email), sapaan "Halo …," atau
     * "Yth. …," dibuang (email punya sapaan sendiri), tautan dan label di atasnya dibuang karena diganti tombol.
     *
     * @return list<string>
     */
    public static function barisEmail(string $teks): array
    {
        $baris = array_values(array_filter(explode("\n", $teks), fn ($x) => trim($x) !== ''));

        return collect($baris)
            ->reject(fn ($x, $i) => str_contains($x, 'http') || (str_ends_with($x, ':') && str_contains($baris[$i + 1] ?? '', 'http')))
            ->map(fn ($x) => preg_replace('/^(?:Halo|Yth\.)(?: [^,]+)?, (.)/u', '$1', $x))
            ->filter()
            ->map(fn ($x) => Str::ucfirst(preg_replace('/^\*(.+)\*$/u', '**$1**', $x)))
            ->values()->all();
    }
}
