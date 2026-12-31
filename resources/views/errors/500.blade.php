{{--
    Halaman 500 mandiri: tanpa layout, tanpa basis data (view composer), tanpa Vite. Kalau penyebab errornya
    justru basis data atau aset, halaman ini tetap tampil. Warna mengikuti token desain (cream, brown, clay).
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Terjadi kesalahan · Wisma Trans</title>
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; min-height: 100dvh; background: #F6F0E6; color: #2E2218; font-family: Inter, "Segoe UI", Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased; }
        header { background: #4E3423; min-height: 64px; display: flex; align-items: center; padding: 8px 24px; }
        header a { display: inline-flex; align-items: center; min-height: 44px; color: #F6F0E6; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; text-decoration: none; font-size: 15px; }
        main { position: relative; overflow: hidden; isolation: isolate; min-height: calc(100dvh - 64px); display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 80px 16px; text-align: center; }
        .latar { position: absolute; inset: 50% 0 auto; transform: translateY(-50%); z-index: -1; font-size: min(42vw, 380px); font-weight: 800; line-height: 1; letter-spacing: -.04em; color: rgba(181, 113, 74, .06); user-select: none; pointer-events: none; }
        .alis { display: flex; align-items: center; gap: 12px; font-size: 11px; font-weight: 600; letter-spacing: .32em; text-transform: uppercase; color: #B5714A; }
        .alis span { display: block; width: 32px; height: 1px; background: rgba(181, 113, 74, .5); }
        h1 { margin: 20px 0 0; max-width: 640px; font-size: clamp(32px, 6vw, 44px); font-weight: 800; line-height: 1.1; letter-spacing: .03em; text-transform: uppercase; }
        p { margin: 16px 0 0; max-width: 480px; font-size: 15px; line-height: 1.65; color: #7A6A58; }
        .tombol { margin-top: 32px; display: flex; flex-wrap: wrap; justify-content: center; gap: 12px; width: 100%; }
        .tombol a { display: inline-flex; align-items: center; justify-content: center; gap: 10px; height: 48px; padding: 0 28px; border-radius: 2px; font-size: 12px; font-weight: 600; letter-spacing: .16em; text-transform: uppercase; text-decoration: none; min-width: 220px; }
        .utama { background: #B5714A; color: #F6F0E6; }
        .utama:hover { background: #9C5F3C; }
        .garis { border: 1px solid #D9CBAE; color: #4E3423; }
        .garis:hover { background: #EFE6D3; }
    </style>
</head>
<body>
    <header><a href="{{ url('/') }}">Wisma Trans</a></header>
    <main data-halaman-error="500">
        <div class="latar" aria-hidden="true">500</div>
        <div class="alis"><span></span>Error 500<span></span></div>
        <h1>Terjadi kesalahan</h1>
        <p>Maaf, ada masalah di server kami. Tim kami sudah mencatatnya. Silakan coba lagi beberapa saat lagi.</p>
        <div class="tombol">
            <a href="javascript:location.reload()" class="utama">Coba lagi</a>
            <a href="{{ url('/') }}" class="garis">Kembali ke beranda</a>
            {{-- Nomor dari config/wisma.php (tanpa basis data) --}}
            <a href="https://wa.me/{{ config('wisma.whatsapp') ?: '6282292224111' }}?text=Halo%20Wisma%20Trans%2C%20saya%20butuh%20bantuan." target="_blank" rel="noopener" class="garis">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.79-1.47-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.6-.92-2.2-.24-.58-.49-.5-.67-.5h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.06 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.48.71.31 1.26.49 1.69.63.71.22 1.36.19 1.87.12.57-.09 1.75-.72 2-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35M12.04 21.5h-.01a9.43 9.43 0 0 1-4.8-1.32l-.35-.2-3.57.93.95-3.48-.23-.36a9.4 9.4 0 0 1-1.45-5.03c0-5.2 4.24-9.44 9.46-9.44 2.53 0 4.9.99 6.69 2.78a9.38 9.38 0 0 1 2.77 6.68c0 5.21-4.24 9.44-9.46 9.44m8.05-17.5A11.32 11.32 0 0 0 12.04.67C5.77.67.67 5.77.67 12.03c0 2 .52 3.96 1.52 5.68L.57 23.33l5.75-1.5a11.33 11.33 0 0 0 5.42 1.38h.01c6.27 0 11.37-5.1 11.37-11.37 0-3.04-1.18-5.89-3.33-8.04"/></svg>
                Hubungi kami
            </a>
        </div>
    </main>
</body>
</html>
