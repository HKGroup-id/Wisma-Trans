<?php

namespace App\Livewire\Staf\Concerns;

use Livewire\Attributes\On;

/**
 * Halaman staf yang ikut realtime: resources/js/denyut.js mengirim event Livewire global data-berubah { area } bila versi
 * suatu area di /staf/denyut berubah. Komponen hanya me-render ulang bila area itu termasuk areaDenyut(), dan tidak
 * selama sedangSibuk() (modal atau formulir terbuka): halaman ditandai perluSegar dan data baru ikut tampil pada aksi
 * berikutnya (menutup modal, menyimpan), sehingga ketikan tidak hilang.
 */
trait DengarDenyut
{
    /** Ada data baru yang belum ditampilkan karena modal atau formulir sedang terbuka. */
    public bool $perluSegar = false;

    /** @return list<string> area App\Services\Realtime\Denyut::AREA yang ditampilkan komponen ini */
    abstract protected function areaDenyut(): array;

    /** Modal atau formulir sedang terbuka: jangan render ulang dulu. */
    protected function sedangSibuk(): bool
    {
        return false;
    }

    /**
     * $semua: semua area yang berubah pada denyut yang sama. Event satu denyut terkumpul dalam satu permintaan Livewire,
     * jadi keputusan render memakai seluruh daftar; bila tidak, skipRender() dari area yang tidak cocok ikut
     * membatalkan render area yang cocok.
     */
    #[On('data-berubah')]
    public function dataBerubah(string $area = '', array $semua = []): void
    {
        if (! array_intersect(array_merge([$area], $semua), $this->areaDenyut())) {
            $this->skipRender();

            return;
        }
        if ($this->sedangSibuk()) {
            $this->perluSegar = true;
            $this->skipRender();

            return;
        }
        // Render ulang dengan data terbaru (render() selalu membaca ulang dari basis data)
        $this->perluSegar = false;
    }

    /**
     * $pantauJalan untuk tampilan: wire:poll (x-staf.pantau) hanya dipasang bila tidak ada panel atau formulir terbuka.
     * Hook "rendering" Livewire (tidak bisa dipanggil langsung dari browser); komponen pemakai trait ini tidak boleh
     * mendefinisikan rendering() sendiri.
     */
    public function rendering($view, $data = []): void
    {
        $view->with('pantauJalan', ! $this->sedangSibuk());
    }

    /** Aksi lain (menutup modal, menyimpan) selalu me-render dengan data terbaru; tanda perluSegar ikut dibersihkan. */
    public function dehydrateDengarDenyut(): void
    {
        if (! $this->sedangSibuk()) {
            $this->perluSegar = false;
        }
    }
}
