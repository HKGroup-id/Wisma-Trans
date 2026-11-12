<?php

namespace App\Livewire\Concerns;

use App\Support\Jebakan;
use Livewire\Attributes\Locked;

/**
 * Penangkal bot untuk komponen Livewire formulir publik (App\Support\Jebakan): isian jebakan situsWeb
 * (x-jebakan wire) dan waktu komponen dibuka. Panggil periksaJebakan() di aksi kirim sebelum membuat pesanan.
 */
trait JebakanBot
{
    public string $situsWeb = '';

    #[Locked]
    public int $dibukaPada = 0;

    public function mountJebakanBot(): void
    {
        $this->dibukaPada = now()->timestamp;
    }

    protected function periksaJebakan(string $jenis, string $kolom = 'aksi'): void
    {
        Jebakan::periksa($this->situsWeb, $this->dibukaPada ?: null, $jenis, $kolom);
    }
}
