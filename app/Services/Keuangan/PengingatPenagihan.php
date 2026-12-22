<?php

namespace App\Services\Keuangan;

use App\Models\BillingReminder;
use App\Models\BillingStatement;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PesanReservasi;
use App\Services\Maintenance\PengingatJadwalPerawatan;
use App\Services\Notifikasi\WhatsAppService;
use App\Services\Reservasi\FolioService;
use App\Support\PesanWa;
use App\Support\TeksWa;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pengingat penagihan instansi (billing_reminders, satu baris per kanal), dijadwalkan lewat scheduled_date:
 *   1. to_institution: satu pengingat pending per tagihan. Dibuat saat tagihan diterbitkan (jatuh tempo − reminder_days_before,
 *      bawaan 7; sudah lewat = hari ini). Setelah dikirim atau dibatalkan, pengingat berikutnya pada slot sesudah hari ini:
 *      tepat jatuh tempo, lalu setiap HARI_TINDAK_LANJUT hari (selalu dihitung dari jatuh tempo) sampai lunas.
 *      Baru dikirim setelah Manager memeriksa (Periksa & kirim); Tunda hanya mengubah scheduled_date.
 *   2. internal: penagihan:pengingat mengambil pengingat pending yang jadwalnya sudah tiba, lalu ringkasan ke semua Manager
 *      (WhatsApp dan email) hanya berisi pengingat itu, sekali per jadwal.
 * Tagihan bertotal di atas institution_letter_threshold juga dikirimi surat resmi (kanal letter, dicetak manual), dari
 * panel tagihan setelah diterbitkan (halaman Nota dan Tagihan Bulanan), bukan dari Periksa & kirim.
 */
class PengingatPenagihan
{
    public const HARI_TINDAK_LANJUT = 7;

    public function __construct(private WhatsAppService $wa, private NotaPdf $notaPdf, private TagihanBulananService $bulanan) {}

    public static function hariSebelum(): int
    {
        return (int) Setting::get('reminder_days_before', 7);
    }

    public static function ambangSurat(): float
    {
        return (float) Setting::get('institution_letter_threshold', 10000000);
    }

    public static function sisa(Invoice|BillingStatement $t): float
    {
        return max(0, (float) $t->total_amount - (float) $t->paid_amount);
    }

    /** Surat tagihan resmi untuk tagihan yang totalnya di atas ambang. */
    public static function perluSurat(Invoice|BillingStatement $t): bool
    {
        return (float) $t->total_amount > self::ambangSurat();
    }

    /** Tombol surat tampil setelah tagihan diterbitkan dan selama belum lunas. */
    public static function suratBoleh(Invoice|BillingStatement $t): bool
    {
        $terbit = $t instanceof Invoice
            ? $t->payment_term === 'credit' && $t->institution_id !== null && $t->billing_statement_id === null && $t->due_date !== null
            : true;

        return $terbit && in_array($t->status, ['issued', 'partially_paid', 'overdue'], true) && self::perluSurat($t);
    }

    public static function nomor(Invoice|BillingStatement $t): string
    {
        return $t instanceof Invoice ? $t->invoice_number : $t->statement_number;
    }

    /** Kolom sasaran pengingat untuk tagihan ini. */
    private static function sasaran(Invoice|BillingStatement $t): array
    {
        return $t instanceof Invoice ? ['invoice_id' => $t->id] : ['billing_statement_id' => $t->id];
    }

    /** Tagihan instansi yang masih ditunggu pembayarannya dan punya jatuh tempo. */
    public function tagihanDipantau(): Collection
    {
        $nota = Invoice::with('institution.primaryContact')->where('payment_term', 'credit')->whereNotNull('institution_id')
            ->whereNull('billing_statement_id')->whereIn('status', ['issued', 'partially_paid', 'overdue'])
            ->whereNotNull('due_date')->whereColumn('paid_amount', '<', 'total_amount')->get();
        $bulanan = BillingStatement::with('institution.primaryContact')->whereIn('status', ['issued', 'partially_paid', 'overdue'])
            ->whereColumn('paid_amount', '<', 'total_amount')->get();

        return $nota->concat($bulanan)->sortBy('due_date')->values();
    }

    /**
     * Perintah harian penagihan:pengingat (00.10): pengingat pending dengan scheduled_date <= hari ini.
     *
     * @return array{internal: int, instansi: int, dibatalkan: int}
     */
    public function jalankan(): array
    {
        $dibatalkan = $this->batalkanYangSelesai();
        // Pengaman: tagihan yang dipantau tanpa pengingat pending (misalnya terbit sebelum aturan ini) dijadwalkan
        $this->tagihanDipantau()->each(fn ($t) => self::jadwalkan($t));

        $jatuh = BillingReminder::with(['invoice.institution', 'billingStatement.institution'])->where('reminder_stage', 'to_institution')
            ->where('status', 'pending')->whereDate('scheduled_date', '<=', today())->orderBy('scheduled_date')->orderBy('id')->get();

        // Ringkasan ke Manager: pengingat yang jadwalnya tiba dan belum diringkas sejak jadwal itu, satu baris per kanal
        $diringkas = $jatuh->filter(fn (BillingReminder $p) => BillingReminder::where($p->only(['invoice_id', 'billing_statement_id']))
            ->where('reminder_stage', 'internal')->whereDate('scheduled_date', '>=', $p->scheduled_date)->doesntExist())->values();
        $baru = $diringkas->flatMap(fn (BillingReminder $p) => collect(['email', 'whatsapp'])->map(fn ($kanal) => BillingReminder::create([
            ...$p->only(['invoice_id', 'billing_statement_id']), 'reminder_stage' => 'internal', 'scheduled_date' => today()->toDateString(),
            'channel' => $kanal, 'recipient' => 'Manager', 'status' => 'pending',
        ])));
        if ($baru->isNotEmpty()) {
            $hasil = $this->kirimRingkasan($diringkas->map(fn (BillingReminder $p) => $p->tagihan()));
            foreach ($baru as $b) {
                $b->update(['status' => $hasil[$b->channel] ? 'sent' : 'failed', 'sent_at' => $hasil[$b->channel] ? now() : null]);
            }
        }

        return ['internal' => $baru->count(), 'instansi' => $jatuh->count(), 'dibatalkan' => $dibatalkan];
    }

    /** Pengingat pending untuk tagihan yang sudah lunas atau dibatalkan otomatis batal. */
    public function batalkanYangSelesai(): int
    {
        return BillingReminder::where('status', 'pending')
            ->where(fn ($q) => $q->whereHas('invoice', fn ($n) => $n->whereIn('status', ['paid', 'cancelled']))
                ->orWhereHas('billingStatement', fn ($s) => $s->whereIn('status', ['paid', 'cancelled'])))
            ->update(['status' => 'cancelled']);
    }

    /** Slot pengingat sesudah $hari: tepat jatuh tempo, lalu setiap HARI_TINDAK_LANJUT hari, selalu dihitung dari jatuh tempo. */
    public static function slotBerikutnya(Invoice|BillingStatement $t, ?CarbonInterface $hari = null): CarbonInterface
    {
        $hari = ($hari ?? today())->copy()->startOfDay();
        $jatuhTempo = $t->due_date->copy()->startOfDay();
        if ($hari->lt($jatuhTempo)) {
            return $jatuhTempo;
        }

        return $jatuhTempo->addDays((intdiv((int) $jatuhTempo->diffInDays($hari), self::HARI_TINDAK_LANJUT) + 1) * self::HARI_TINDAK_LANJUT);
    }

    /**
     * Pengingat berikutnya untuk tagihan yang masih ditunggu pembayarannya, bila belum ada yang pending.
     * Pertama (belum pernah ada pengingat): jatuh tempo − hariSebelum, sudah lewat = hari ini; sesudahnya slotBerikutnya.
     */
    public static function jadwalkan(Invoice|BillingStatement $t): ?BillingReminder
    {
        $t = $t->fresh();
        $dipantau = $t && $t->due_date && in_array($t->status, ['issued', 'partially_paid', 'overdue'], true) && self::sisa($t) > 0
            && ($t instanceof BillingStatement || ($t->payment_term === 'credit' && $t->institution_id && ! $t->billing_statement_id));
        if (! $dipantau) {
            return null;
        }
        $q = BillingReminder::where(self::sasaran($t))->where('reminder_stage', 'to_institution')->where('channel', '!=', 'letter');
        if ((clone $q)->where('status', 'pending')->exists()) {
            return null;
        }
        $tanggal = $q->exists() ? self::slotBerikutnya($t) : $t->due_date->copy()->subDays(self::hariSebelum())->max(today());

        return self::buatPengingatInstansi($t, $tanggal);
    }

    public static function buatPengingatInstansi(Invoice|BillingStatement $t, ?CarbonInterface $tanggal = null): BillingReminder
    {
        $t->loadMissing('institution.primaryContact');
        $tujuan = TagihanBulananService::penerima($t->institution);

        return BillingReminder::create([
            ...self::sasaran($t),
            'reminder_stage' => 'to_institution',
            'scheduled_date' => ($tanggal ?? today())->toDateString(),
            'channel' => $tujuan['hp'] ? 'whatsapp' : 'email',
            'recipient' => $tujuan['hp'] ?: $tujuan['email'],
            'status' => 'pending',
        ]);
    }

    /** Tombol "Kirim pengingat sekarang" di Piutang: pengingat pending hari ini (yang sudah ada dimajukan). */
    public function kirimSekarang(Invoice|BillingStatement $t): BillingReminder
    {
        $ada = BillingReminder::where(self::sasaran($t))->where('reminder_stage', 'to_institution')->where('status', 'pending')->first();
        if ($ada) {
            $ada->update(['scheduled_date' => today()->toDateString()]);

            return $ada;
        }

        return self::buatPengingatInstansi($t);
    }

    /** Pesan pengingat untuk instansi (dipakai juga untuk pratinjau). */
    public function teks(Invoice|BillingStatement $t): string
    {
        $t->loadMissing('institution.primaryContact');
        $jatuhTempo = $t->due_date->copy()->startOfDay();
        $keadaan = match (true) {
            $jatuhTempo->isSameDay(today()) => ' yang jatuh tempo hari ini.',
            $jatuhTempo->lt(today()) => ' yang telah lewat jatuh tempo.',
            default => ' yang akan jatuh tempo.',
        };
        $instansi = $t->institution->name;

        return PesanWa::judul('Pengingat tagihan', self::nomor($t))
            ->sapaInstansi($t->institution->primaryContact?->full_name, $instansi, 'kami mengingatkan tagihan '.config('wisma.nama').' atas nama '
                .TeksWa::aman($instansi).$keadaan)
            ->bagian('Rincian', [
                'Nomor tagihan' => self::nomor($t),
                'Sisa tagihan' => PesanWa::rp(self::sisa($t)),
                'Jatuh tempo' => PesanWa::tanggal($t->due_date),
            ])
            ->bagian('Pembayaran', self::barisRekening(self::nomor($t)))
            ->tautan('Rincian tagihan', $this->tautan($t))
            ->paragraf('Abaikan pesan ini bila sudah membayar. Terima kasih.')
            ->penutupTamu()
            ->teks();
    }

    /** Baris *PEMBAYARAN*: rekening tujuan dan berita transfer. */
    public static function barisRekening(string $nomor): array
    {
        $rekening = TagihanBulananService::rekening();

        return [
            'Transfer ke' => $rekening ? "{$rekening['bank']} {$rekening['nomor']} a.n. {$rekening['nama']}" : 'hubungi resepsionis untuk rekening tujuan',
            'Berita transfer' => $nomor,
        ];
    }

    public function tautan(Invoice|BillingStatement $t): string
    {
        return $t instanceof Invoice ? $this->notaPdf->tautan($t) : $this->bulanan->tautan($t);
    }

    /**
     * Periksa & kirim: Manager memilih kanal dan penerima. Pengingat menjadi verified lalu sent atau failed.
     * Kanal tambahan dicatat sebagai baris baru (satu baris per kanal).
     *
     * @param  list<string>  $kanal  email dan/atau whatsapp
     * @return array<string, bool> kanal => terkirim
     */
    public function periksaDanKirim(BillingReminder $p, array $kanal, ?string $email, ?string $hp, User $oleh): array
    {
        $kanal = array_values(array_intersect(['whatsapp', 'email'], $kanal));
        if ($p->status !== 'pending' || $p->reminder_stage !== 'to_institution') {
            throw ValidationException::withMessages(['kanal' => 'Pengingat ini sudah diproses.']);
        }
        if ($kanal === []) {
            throw ValidationException::withMessages(['kanal' => 'Pilih email dan/atau WhatsApp.']);
        }
        if (in_array('email', $kanal, true) && ! filter_var((string) $email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['email' => 'Isi email penerima yang valid.']);
        }
        if (in_array('whatsapp', $kanal, true) && blank($hp)) {
            throw ValidationException::withMessages(['hp' => 'Isi nomor WhatsApp penerima.']);
        }
        $t = $p->tagihan();
        $baris = DB::transaction(function () use ($p, $kanal, $email, $hp, $oleh) {
            return collect($kanal)->map(function ($k, $i) use ($p, $email, $hp, $oleh) {
                $data = ['channel' => $k, 'recipient' => $k === 'email' ? $email : $hp, 'status' => 'verified', 'verified_by' => $oleh->id, 'verified_at' => now()];
                if ($i === 0) {
                    $p->update($data);

                    return $p;
                }

                return BillingReminder::create([...$p->only(['invoice_id', 'billing_statement_id', 'reminder_stage', 'scheduled_date']), ...$data]);
            });
        });

        $hasil = [];
        foreach ($baris as $b) {
            $ok = $b->channel === 'email' ? $this->kirimEmail($t, $b->recipient) : $this->kirimWa($b->recipient, $this->teks($t));
            $b->update(['status' => $ok ? 'sent' : 'failed', 'sent_at' => $ok ? now() : null]);
            $hasil[$b->channel] = $ok;
        }
        self::jadwalkan($t);

        return $hasil;
    }

    public function tunda(BillingReminder $p, string $tanggal): void
    {
        if ($p->status !== 'pending') {
            throw ValidationException::withMessages(['tanggal' => 'Pengingat ini sudah diproses.']);
        }
        if (! strtotime($tanggal) || ! today()->lt($tanggal)) {
            throw ValidationException::withMessages(['tanggal' => 'Pilih tanggal setelah hari ini.']);
        }
        $p->update(['scheduled_date' => $tanggal]);
    }

    public function batalkan(BillingReminder $p): void
    {
        if ($p->status !== 'pending') {
            throw ValidationException::withMessages(['kanal' => 'Pengingat ini sudah diproses.']);
        }
        $p->update(['status' => 'cancelled']);
        self::jadwalkan($p->tagihan());
    }

    /** Surat tagihan resmi (dicetak dan dikirim manual) untuk tagihan di atas ambang. */
    public function suratTerkirim(Invoice|BillingStatement $t, User $oleh): BillingReminder
    {
        if (! self::perluSurat($t)) {
            throw ValidationException::withMessages(['surat' => 'Surat tagihan hanya untuk tagihan di atas '.FolioService::rp(self::ambangSurat()).'.']);
        }
        $t->loadMissing('institution');

        return BillingReminder::create([
            ...self::sasaran($t), 'reminder_stage' => 'to_institution', 'scheduled_date' => today()->toDateString(), 'channel' => 'letter',
            'recipient' => Str::limit($t->institution->name.($t->institution->address ? ', '.$t->institution->address : ''), 150, ''),
            'status' => 'sent', 'verified_by' => $oleh->id, 'verified_at' => now(), 'sent_at' => now(),
        ]);
    }

    /** Ringkasan ke semua Manager: tagihan yang hari ini mendapat pengingat baru. @return array{email: bool, whatsapp: bool} */
    public function kirimRingkasan(Collection $tagihan): array
    {
        $daftar = $tagihan->map(fn ($t) => self::nomor($t).' '.TeksWa::aman($t->institution->name).': '.PesanWa::rp(self::sisa($t))
            .', jatuh tempo '.PesanWa::tanggal($t->due_date))->values();
        $judul = $daftar->count().' pengingat tagihan instansi menunggu diperiksa';
        $url = route('staf.keuangan.pengingat');
        $teks = PesanWa::judul('Pengingat penagihan', PesanWa::tanggal(today()))
            ->pembuka($daftar->count().' pengingat tagihan instansi menunggu diperiksa sebelum dikirim.')
            ->daftar('Daftar tagihan', $daftar)
            ->paragraf('Periksa lalu kirim pengingat ke instansi dari menu Pengingat Penagihan.')
            ->tautan('Periksa', $url)
            ->teks();
        $hasil = ['email' => false, 'whatsapp' => false];
        foreach (PengingatJadwalPerawatan::penerima() as $m) {
            $hasil['whatsapp'] = $this->kirimWa($m->phone, $teks) || $hasil['whatsapp'];
            if ($m->email) {
                try {
                    $m->notify(new PesanReservasi($judul, 'Halo '.Str::before($m->name, ' ').',', PesanWa::barisEmail($teks), 'Periksa pengingat', $url));
                    $hasil['email'] = true;
                } catch (Throwable $e) {
                    Log::warning('Ringkasan penagihan via email gagal', ['user' => $m->id, 'pesan' => $e->getMessage()]);
                }
            }
        }

        return $hasil;
    }

    private function kirimWa(?string $hp, string $teks): bool
    {
        try {
            return $this->wa->kirim($hp, $teks);
        } catch (Throwable $e) {
            Log::warning('Pengingat penagihan via WhatsApp gagal', ['tujuan' => $hp, 'pesan' => $e->getMessage()]);

            return false;
        }
    }

    private function kirimEmail(Invoice|BillingStatement $t, string $email): bool
    {
        try {
            $nota = $t instanceof Invoice;
            // Tembusan ke narahubung utama bila pengingat dikirim ke alamat lain (misalnya email kantor instansi)
            $narahubung = $t->institution->primaryContact?->email;
            $cc = $narahubung && Str::lower($narahubung) !== Str::lower($email) ? [$narahubung] : [];
            Notification::route('mail', $email)->notify(new PesanReservasi(
                'Pengingat tagihan '.self::nomor($t).' Wisma Trans', 'Yth. '.$t->institution->name.',',
                PesanWa::barisEmail($this->teks($t)), 'Lihat tagihan', $this->tautan($t),
                $nota ? [$this->notaPdf->isi($t), $this->notaPdf->namaBerkas($t)] : [$this->bulanan->pdf($t), $this->bulanan->namaBerkas($t)], $cc,
            ));

            return true;
        } catch (Throwable $e) {
            Log::warning('Pengingat penagihan via email gagal', ['tagihan' => self::nomor($t), 'pesan' => $e->getMessage()]);

            return false;
        }
    }
}
