{{-- Ikon info kecil di judul Rekomendasi: penjelasan "Sering dipakai" dan "Tawaran baru" (tampil saat diarahkan atau difokus; tersembunyi dengan display none agar tidak melebarkan halaman). --}}
<span class="group relative ml-1 inline-flex align-middle normal-case tracking-normal" data-info-rekomendasi>
    <button type="button" class="inline-flex h-4 w-4 items-center justify-center rounded-full border-0 bg-transparent p-0 text-ink-500 hover:text-ink-900 pointer-coarse:h-6 pointer-coarse:w-6"
            aria-label="{{ \App\Services\Pelanggan\ProfilPelanggan::INFO_REKOMENDASI }}">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/></svg>
    </button>
    <span role="tooltip" class="pointer-events-none absolute left-0 top-full z-20 mt-1 hidden w-60 max-w-[70vw] rounded-md bg-ink-900 px-3 py-2 text-[12px] font-normal leading-snug text-cream-50 shadow-wt-md group-focus-within:block group-hover:block">{{ \App\Services\Pelanggan\ProfilPelanggan::INFO_REKOMENDASI }}</span>
</span>
