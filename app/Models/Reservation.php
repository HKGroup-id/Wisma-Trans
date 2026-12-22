<?php

namespace App\Models;

use App\Contracts\BayarOnline;
use App\Services\Reservasi\ReservasiService;
use App\Support\TokenAkses;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reservasi kamar: online (tamu perorangan), langsung di resepsionis (walk-in), atau pengajuan instansi.
 * Perubahan status hanya lewat App\Services\Reservasi\ReservasiService supaya reservation_logs selalu tercatat.
 */
class Reservation extends Model implements BayarOnline
{
    /** Awalan catatan log pembuatan yang berisi pembagian tamu per kamar (reservasi online). */
    public const AWALAN_PEMBAGIAN = 'Pembagian tamu: ';

    /** Awalan catatan log "Tamu datang terlambat": "Datang terlambat: 2026-10-31 20:00 · Pesawat ditunda". */
    public const AWALAN_TERLAMBAT = 'Datang terlambat: ';

    /** Pilihan kebutuhan di formulir pengajuan instansi; masing-masing satu baris di catatan, ditampilkan sebagai lencana. */
    public const KEBUTUHAN_INSTANSI = ['Butuh aula', 'Butuh konsumsi', 'Butuh laundry', 'Kamar berdekatan', 'Pisah kamar laki-laki/perempuan'];

    public const STATUS = [
        'pending_payment' => 'Menunggu uang muka',
        'waiting_approval' => 'Menunggu persetujuan',
        'confirmed' => 'Terkonfirmasi',
        'checked_in' => 'Menginap',
        'checked_out' => 'Selesai',
        'cancelled' => 'Dibatalkan',
        'rejected' => 'Ditolak',
        'no_show' => 'Tidak datang',
    ];

    public const SKEMA_LAYANAN = [
        'satu_nota' => 'Layanan ikut nota kamar',
        'dua_nota' => 'Nota kamar dan layanan terpisah',
        'tamu_bayar' => 'Layanan dibayar tamu',
    ];

    protected $fillable = [
        'reservation_code', 'customer_id', 'institution_id', 'billing_scheme', 'service_billing_scheme',
        'booking_channel', 'status', 'special_request', 'dp_amount_required', 'dp_due_at', 'id_card_held',
        'id_card_holder_name', 'access_token', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'dp_amount_required' => 'decimal:2',
            'dp_due_at' => 'datetime',
            'id_card_held' => 'boolean',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(ReservationRoom::class);
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ReservationLog::class);
    }

    public function request(): HasOne
    {
        return $this->hasOne(ReservationRequest::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * Nota menginap utama (dibayar saat check-out). Nota periode menginap panjang instansi (period_start terisi)
     * adalah nota terpisah dan tidak termasuk di sini.
     */
    public function stayInvoice(): HasOne
    {
        // Syarat jenis harus di dalam ofMany: bila di luar, nota layanan yang lebih baru membuat hasilnya kosong
        return $this->hasOne(Invoice::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('invoice_type', 'stay')->whereNull('period_start'));
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function label(): string
    {
        return self::STATUS[$this->status] ?? $this->status;
    }

    /** Baris kamar yang masih berlaku (bukan yang sudah dipindah atau dibatalkan). */
    public function kamarBerlaku(): Collection
    {
        return $this->rooms->whereNotIn('status', ['moved', 'cancelled'])->values();
    }

    /** Malam menginap terpanjang di antara baris kamar yang berlaku (batas instansi Baru, Institution::perluVerifikasiUntuk). */
    public function malamTerpanjang(): int
    {
        return (int) ($this->kamarBerlaku()->map(fn (ReservationRoom $k) => $k->malam())->max() ?? 0);
    }

    /** Baris yang menentukan tanggal menginap: semua kecuali yang dibatalkan, atau semua baris bila reservasi sudah batal. */
    private function barisTanggal(): Collection
    {
        $aktif = $this->rooms->where('status', '!=', 'cancelled');

        return $aktif->isNotEmpty() ? $aktif : $this->rooms;
    }

    public function masuk(): ?Carbon
    {
        $awal = $this->barisTanggal()->min(fn ($r) => $r->check_in_date->toDateString());

        return $awal ? Carbon::parse($awal) : ($this->request ? Carbon::parse($this->request->check_in_date) : null);
    }

    public function keluar(): ?Carbon
    {
        $akhir = $this->barisTanggal()->max(fn ($r) => $r->check_out_date->toDateString());

        return $akhir ? Carbon::parse($akhir) : ($this->request ? Carbon::parse($this->request->check_out_date) : null);
    }

    /** Waktu check-in aktual paling awal (baris selain cancelled); null bila belum ada kamar yang check-in. */
    public function checkInAktual(): ?Carbon
    {
        $awal = $this->rooms->where('status', '!=', 'cancelled')->pluck('actual_check_in_at')->filter()->min();

        return $awal ? Carbon::parse($awal) : null;
    }

    /**
     * Waktu check-out aktual paling akhir dari baris checked_out, hanya bila semua kamar sudah keluar (tidak ada lagi baris
     * booked atau checked_in); null selama tamu masih menginap atau belum datang.
     */
    public function checkOutAktual(): ?Carbon
    {
        $aktif = $this->rooms->where('status', '!=', 'cancelled');
        if ($aktif->whereIn('status', ['booked', 'checked_in'])->isNotEmpty()) {
            return null;
        }
        $akhir = $aktif->where('status', 'checked_out')->pluck('actual_check_out_at')->filter()->max();

        return $akhir ? Carbon::parse($akhir) : null;
    }

    /** Tamu sudah keluar sebelum tanggal check-out rencana (malam yang dipesan tetap ditagih). */
    public function keluarLebihAwal(): bool
    {
        $aktual = $this->checkOutAktual();
        $rencana = $this->keluar();

        return $aktual && $rencana && $aktual->toDateString() < $rencana->toDateString();
    }

    /**
     * Teks token (XXXX-XXXX) boleh ditampilkan di email, WhatsApp, dan halaman reservasi: hanya setelah terkonfirmasi
     * (online: uang muka lunas; instansi: disetujui; langsung: tersimpan), selama menginap, dan setelah selesai. Tautan
     * bertoken (?t=) tetap berfungsi sebelum itu, hanya teksnya yang tidak ditampilkan.
     */
    public function tokenBolehTampil(): bool
    {
        return in_array($this->status, ['confirmed', 'checked_in', 'checked_out'], true);
    }

    public function token(): string
    {
        return TokenAkses::tampil($this->access_token);
    }

    /**
     * Kode bukti pemesanan instansi (XXXX-XXXX) untuk ditunjukkan di resepsionis: diturunkan dari id dan token akses
     * dengan HMAC kunci aplikasi, jadi tanpa kolom baru dan berbeda dari token. Hanya dipakai di layar
     * Check-in (BuktiInstansi::verifikasi); tidak membuka Cek pesanan, halaman status, Resto, Laundry, atau pra-pesan.
     */
    public function kodeBukti(): string
    {
        return TokenAkses::tampil($this->kodeBuktiMentah());
    }

    /** Kode bukti tanpa tanda pisah (8 karakter alfabet TokenAkses), untuk dicocokkan. */
    public function kodeBuktiMentah(): ?string
    {
        return $this->access_token ? TokenAkses::turunan('kode-bukti|'.$this->id.'|'.$this->access_token) : null;
    }

    /**
     * Tautan Resto bertoken reservasi (/resto?reservasi=RSV-…&t=token). Tanpa token: dicocokkan lewat akun pemilik.
     * Yang bisa dipesan ditentukan status reservasi (AksesReservasi): pra-pesan saat terkonfirmasi, ke kamar saat check-in.
     */
    public function urlPesanMakanan(bool $denganToken = true): string
    {
        return route('menu', array_filter(['reservasi' => $this->reservation_code, 't' => $denganToken ? $this->access_token : null]));
    }

    /** Tautan Laundry bertoken reservasi (/laundry/pesan?reservasi=RSV-…&t=token); laundry baru bisa dipesan setelah check-in. */
    public function urlPesanLaundry(bool $denganToken = true): string
    {
        return route('laundry.pesan', array_filter(['reservasi' => $this->reservation_code, 't' => $denganToken ? $this->access_token : null]));
    }

    /**
     * Tautan Resto untuk email dan WhatsApp: hanya selama terkonfirmasi (pra-pesan, ada kamar berlaku) atau check-in.
     * Null bila tanpa token, belum terkonfirmasi, sudah selesai, batal, ditolak, atau tidak datang.
     */
    public function urlResto(): ?string
    {
        if (blank($this->access_token)) {
            return null;
        }

        return match ($this->status) {
            'confirmed' => $this->kamarBerlaku()->isNotEmpty() ? $this->urlPesanMakanan() : null,
            'checked_in' => $this->urlPesanMakanan(),
            default => null,
        };
    }

    /** Alamat cek pesanan yang dikirim lewat WhatsApp dan email (berisi token akses). */
    public function urlStatus(): string
    {
        return route('reservasi.status', ['kode' => $this->reservation_code, 't' => $this->access_token]);
    }

    /**
     * Jumlah peserta pengajuan instansi. Tanpa kolom baru: disimpan sebagai baris pertama special_request
     * ("Jumlah peserta: 10 orang"), sebelum "Instansi: …" dan catatan tamu.
     */
    public function pesertaInstansi(): ?int
    {
        return preg_match('/^Jumlah peserta: (\d+) orang$/m', (string) $this->special_request, $m) ? (int) $m[1] : null;
    }

    /**
     * Catatan tamu tanpa baris jumlah peserta (ditampilkan terpisah). $tanpaInstansi: buang juga "Instansi: …" (nama tulisan
     * pemohon) bila tampilan sudah menyebut instansinya sendiri.
     */
    public function catatanTamu(bool $tanpaInstansi = true): string
    {
        // Data kantor pengajuan (Alamat instansi, Telepon kantor, Email kantor; data lama Surel kantor) dan penanda untuk Manager bukan catatan tamu
        $kantor = 'Alamat instansi: .+|Telepon kantor: .+|Email kantor: .+|Surel kantor: .+|Perlu dicek: .+';
        $pola = $tanpaInstansi ? '/^(Jumlah peserta: \d+ orang|Instansi: .+|'.$kantor.')\R?/m' : '/^(Jumlah peserta: \d+ orang|'.$kantor.')\R?/m';

        return trim((string) preg_replace($pola, '', (string) $this->special_request));
    }

    /**
     * Data kantor dari pengajuan situs (verifikasi Manager, isian awal "Buat instansi baru"): alamat, telepon, email
     * ("Email kantor", pengajuan lama "Surel kantor"); null bila tidak ada.
     */
    public function dataKantor(string $jenis): ?string
    {
        $label = ['alamat' => 'Alamat instansi', 'telepon' => 'Telepon kantor', 'email' => 'Email kantor|Surel kantor', 'surel' => 'Email kantor|Surel kantor'][$jenis] ?? preg_quote($jenis, '/');

        return preg_match('/^(?:'.$label.'): (.+)$/m', (string) $this->special_request, $m) ? trim($m[1]) : null;
    }

    /** Nama instansi yang ditulis pemohon di situs ("Instansi: …" di catatan), bila belum tertaut saat diajukan. */
    public function instansiTulis(): ?string
    {
        return preg_match('/^Instansi: (.+)$/m', (string) $this->special_request, $m) ? trim($m[1]) : null;
    }

    /**
     * Catatan tamu dipilah: baris pilihan kebutuhan (KEBUTUHAN_INSTANSI) menjadi lencana, sisanya teks bebas.
     *
     * @return array{kebutuhan: list<string>, teks: string}
     */
    public function catatanTerpilah(): array
    {
        $baris = collect(preg_split('/\R/', $this->catatanTamu()))->map(fn ($b) => trim($b))->filter();
        [$kebutuhan, $teks] = $baris->partition(fn ($b) => in_array($b, self::KEBUTUHAN_INSTANSI, true));

        return ['kebutuhan' => $kebutuhan->unique()->values()->all(), 'teks' => $teks->join("\n")];
    }

    /**
     * Daftar Check-in: reservasi confirmed yang punya kamar booked dengan masa menginap mencakup hari ini
     * (termasuk tamu yang dijadwalkan masuk hari sebelumnya dan belum datang). Dipakai juga kartu Dashboard.
     */
    public function scopeMenungguCheckIn(Builder $q): Builder
    {
        return $q->where('status', 'confirmed')->whereHas('rooms', fn ($b) => $b->where('status', 'booked')
            ->where('check_in_date', '<=', today()->toDateString())->where('check_out_date', '>', today()->toDateString()));
    }

    public function instansi(): bool
    {
        return $this->institution_id !== null || $this->request()->exists();
    }

    /**
     * Walk-in perorangan (Reservasi Langsung FO, tanpa instansi): biaya kamar di nota menginap utama (kamar semua malam,
     * extra bed, sarapan tambahan) wajib lunas sebelum check-in. Layanan selama menginap tetap dibayar saat check-out.
     * Satu-satunya penentu aturan ini: dipakai ReservasiService::checkIn, halaman Check-in, Reservasi Langsung, dan Detail Reservasi.
     */
    public function wajibLunasSebelumCheckIn(): bool
    {
        return $this->booking_channel === 'walk_in' && $this->institution_id === null;
    }

    /**
     * Reservasi instansi langsung: dibuat Manager saat rombongan datang tanpa pengajuan (pengajuan dan persetujuan sekaligus).
     * Dikenali dari booking_channel walk_in bersama data pengajuan; pengajuan biasa selalu online, walk-in biasa tanpa pengajuan.
     */
    public function instansiLangsung(): bool
    {
        return $this->booking_channel === 'walk_in' && $this->request()->exists();
    }

    /**
     * Check-in perlu kode bukti: reservasi instansi, kecuali Reservasi instansi langsung (penanggung jawab hadir dan
     * reservasinya dibuat Manager).
     */
    public function perluBukti(): bool
    {
        return $this->instansi() && ! $this->instansiLangsung();
    }

    /* ---------------- Pembayaran uang muka lewat Midtrans ---------------- */

    public function kunciBayar(): string
    {
        return (string) $this->access_token;
    }

    public function awalanMidtrans(): string
    {
        return 'WT-'.str_replace('-', '', $this->reservation_code).'-DP';
    }

    /** Uang muka yang ditagih online; reservasi instansi yang sudah terkonfirmasi lalu bertambah: kekurangannya saja. */
    public function jumlahBayar(): int
    {
        if ($this->status === 'confirmed' && ($kurang = ReservasiService::kekuranganUangMuka($this)) > 0) {
            return (int) round($kurang);
        }

        return (int) round((float) $this->dp_amount_required);
    }

    /** Kekurangan uang muka tanpa batas jam: tagihan online berlaku sampai jam check-in tanggal masuk. */
    public function batasBayar(): CarbonInterface
    {
        if ($this->status === 'confirmed' && ReservasiService::kekuranganUangMuka($this) > 0 && ($masuk = $this->masuk())) {
            return ReservasiService::jamCheckInPada($masuk)->max(now()->addHour());
        }

        return $this->dp_due_at ?? now();
    }

    public function rincianBayar(): array
    {
        return [[
            'id' => 'DP-'.$this->reservation_code,
            'price' => $this->jumlahBayar(),
            'quantity' => 1,
            'name' => 'Uang muka reservasi '.$this->reservation_code,
        ]];
    }

    public function keteranganBayar(): string
    {
        return 'Uang muka '.$this->reservation_code;
    }

    public function pembayar(): ?Customer
    {
        return $this->customer;
    }

    public function notaBayar(): ?Invoice
    {
        return $this->stayInvoice;
    }

    /** Uang muka dianggap dibayar bila sudah ada pembayaran uang muka yang berhasil. */
    public function sudahDibayar(): bool
    {
        $wajib = round((float) $this->dp_amount_required);

        return $wajib > 0 && $this->dpDibayar() >= $wajib;
    }

    /** Jumlah uang muka yang sudah diterima (pembayaran berhasil). */
    public function dpDibayar(): float
    {
        return (float) Payment::whereIn('invoice_id', $this->invoices()->select('id'))
            ->where('payment_purpose', 'down_payment')->where('transaction_type', 'payment')->where('status', 'success')
            ->sum('amount');
    }

    /** Teks pembagian tamu tanpa awalan ("Kamar 1 Family Room · King Bed: 2 dewasa 2 anak; ..."), untuk staf. */
    public function catatanPembagian(): ?string
    {
        // Catatan terbaru: reservasi yang diubah tamu (ReservasiService::ubahReservasi) mencatat pembagian baru
        $catatan = $this->relationLoaded('logs')
            ? $this->logs->filter(fn ($l) => str_starts_with((string) $l->note, self::AWALAN_PEMBAGIAN))->sortByDesc('id')->first()?->note
            : $this->logs()->where('note', 'like', self::AWALAN_PEMBAGIAN.'%')->orderByDesc('id')->value('note');

        return $catatan ? substr($catatan, strlen(self::AWALAN_PEMBAGIAN)) : null;
    }

    /**
     * Perkiraan tiba dari log "Datang terlambat" terbaru (dicatat FO), atau null bila tidak ada.
     *
     * @return array{tiba: Carbon, catatan: ?string}|null
     */
    /** Satu-satunya sumber batas no-show (jam dari pengaturan check-out, mundur bila tamu mencatat terlambat); dipakai penjadwal dan semua tampilan. */
    public function batasNoShow(): ?CarbonImmutable
    {
        return ReservasiService::batasTidakDatang($this);
    }

    /** Tamu masih bisa terkena no-show (belum check-in). */
    public function menampilkanBatasNoShow(): bool
    {
        return in_array($this->status, ['pending_payment', 'confirmed'], true) && $this->batasNoShow() !== null;
    }

    /** "Kamis, 12 November 2026 · 12.00 WITA" (pemisah bisa diganti, mis. ' pukul '). */
    public function teksBatasNoShow(string $pemisah = ' · '): ?string
    {
        $b = $this->batasNoShow();

        return $b ? $b->locale('id')->translatedFormat('l, j F Y').$pemisah.$b->format('H.i').' WITA' : null;
    }

    public const KETERANGAN_NO_SHOW = 'Reservasi otomatis batal bila belum check-in sampai waktu ini. Uang muka tidak dikembalikan. Hubungi resepsionis bila akan datang terlambat.';

    public function datangTerlambat(): ?array
    {
        $catatan = $this->relationLoaded('logs')
            ? $this->logs->filter(fn ($l) => str_starts_with((string) $l->note, self::AWALAN_TERLAMBAT))
                ->sortByDesc(fn ($l) => [$l->changed_at, $l->id])->first()?->note
            : $this->logs()->where('note', 'like', self::AWALAN_TERLAMBAT.'%')->orderByDesc('changed_at')->orderByDesc('id')->value('note');
        if (! $catatan || ! preg_match('/^'.preg_quote(self::AWALAN_TERLAMBAT, '/').'(\d{4}-\d{2}-\d{2} \d{2}:\d{2})(?: · (.+))?$/su', $catatan, $m)) {
            return null;
        }

        return ['tiba' => Carbon::createFromFormat('Y-m-d H:i', $m[1])->startOfMinute(), 'catatan' => isset($m[2]) ? trim($m[2]) : null];
    }

    /**
     * Pembagian tamu per kamar, urut baris kamar ("2 dewasa · 2 anak"), dari catatan log pembuatan reservasi online
     * ("Pembagian tamu: Kamar 1 Family Room · King Bed: 2 dewasa 2 anak; ..."). Kosong bila tidak tercatat.
     *
     * @return list<string>
     */
    public function pembagianTamu(): array
    {
        return array_map(fn ($t) => $t['dewasa'].' dewasa'.($t['anak'] > 0 ? ' · '.$t['anak'].' anak' : ''), $this->pembagianTamuAngka());
    }

    /**
     * Pembagian tamu per kamar sebagai angka, urut baris kamar. Kosong bila tidak tercatat.
     *
     * @return list<array{dewasa: int, anak: int}>
     */
    public function pembagianTamuAngka(): array
    {
        $catatan = $this->catatanPembagian();
        if (! $catatan) {
            return [];
        }
        preg_match_all('/Kamar \d+ [^:;]+: (\d+) dewasa(?: (\d+) anak)?/u', $catatan, $m, PREG_SET_ORDER);

        return array_map(fn ($x) => ['dewasa' => (int) $x[1], 'anak' => (int) ($x[2] ?? 0)], $m);
    }
}
