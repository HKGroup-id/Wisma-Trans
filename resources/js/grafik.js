/*
 * Grafik pertumbuhan bersama (komponen x-grafik-pertumbuhan). chart.js dimuat saat grafik pertama tampil, jadi halaman
 * tanpa grafik tidak ikut mengunduhnya. Satu sumbu y per grafik; legenda HTML di Blade, tooltip HTML mode indeks.
 * Titik yang belum berjalan bernilai null (GrafikPertumbuhan) dan diarsir; total dan perubahan tetap dari server.
 */

const COKELAT = '#3E2A1C'; // brown-900
const KREM = '#FFFDF6'; // cream-50
const GARIS = '#E5DCC6'; // cream-300
const REDUP = '#96826A'; // ink-500
const PASIR = '#E4B98F'; // sand-300
const SEMPIT = 480; // lebar kanvas (px) di bawahnya sumbu dibuat lebih jarang

const bulat = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const satuDesimal = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });
const ringkas = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });

/** Format angka grafik: rp, persen, desimal, angka. singkat = label ringkas (Rp1,2 jt). */
export function formatNilai(v, format, singkat = false) {
    const n = Number(v) || 0;
    switch (format) {
        case 'rp':
            return (n < 0 ? '−' : '') + 'Rp' + (singkat ? ringkas : bulat).format(Math.abs(n));
        case 'persen':
            return satuDesimal.format(n) + '%';
        case 'desimal':
            return satuDesimal.format(n);
        default:
            return (singkat ? ringkas : bulat).format(n);
    }
}

/** Label sumbu y yang pendek: "2 jt", "30%", "1,5 rb" (rupiah tanpa "Rp"). */
export function formatSumbu(v, format) {
    const n = Number(v) || 0;
    if (format === 'persen') return bulat.format(n) + '%';
    if (format === 'rp') return (n < 0 ? '−' : '') + ringkas.format(Math.abs(n));
    return ringkas.format(n);
}

/** #RRGGBB → rgba(r, g, b, a). */
export function rgba(hex, a) {
    const h = String(hex).replace('#', '');
    const [r, g, b] = [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16));
    return `rgba(${r}, ${g}, ${b}, ${a})`;
}

const adaNilai = (v) => v !== null && v !== undefined;

/** Jumlah titik yang sudah berjalan: dari server, atau sampai nilai bukan-null terakhir. */
function jumlahBerjalan(k) {
    if (Number.isInteger(k.berjalan)) return k.berjalan;
    const n = (k.label || []).length;
    for (let i = n - 1; i >= 0; i--) if ((k.seri || []).some((s) => adaNilai(s.nilai?.[i]))) return i + 1;
    return 0;
}

/** Rata-rata nilai yang bukan null (garis rata-rata). */
export function rataRata(nilai) {
    const ada = (nilai || []).filter(adaNilai).map(Number);
    return ada.length ? ada.reduce((a, b) => a + b, 0) / ada.length : null;
}

/** Arsiran garis miring tipis dari tengah sesudah titik berjalan terakhir sampai tepi kanan. */
const arsirBelumBerjalan = {
    id: 'arsirBelumBerjalan',
    beforeDatasetsDraw(chart, _a, o) {
        const n = chart.data.labels?.length || 0;
        if (o?.berjalan === undefined || o.berjalan >= n) return;
        const { ctx, chartArea: area, scales } = chart;
        const x = scales.x;
        const kiri = o.berjalan <= 0 ? area.left : (x.getPixelForValue(o.berjalan - 1) + x.getPixelForValue(o.berjalan)) / 2;
        ctx.save();
        ctx.beginPath();
        ctx.rect(kiri, area.top, area.right - kiri, area.bottom - area.top);
        ctx.clip();
        ctx.strokeStyle = GARIS;
        ctx.lineWidth = 1;
        const tinggi = area.bottom - area.top;
        for (let s = kiri - tinggi; s < area.right; s += 7) {
            ctx.beginPath();
            ctx.moveTo(s, area.bottom);
            ctx.lineTo(s + tinggi, area.top);
            ctx.stroke();
        }
        ctx.restore();
    },
};

/** Garis rata-rata putus-putus dan label titik tertinggi (grafik garis satu seri). */
const sorotGaris = {
    id: 'sorotGaris',
    afterDatasetsDraw(chart, _a, o) {
        if (!o?.aktif) return;
        const { ctx, chartArea: area, scales } = chart;
        const data = chart.data.datasets[0]?.data || [];
        const rata = rataRata(data);
        if (rata === null) return;

        ctx.save();
        const y = scales.y.getPixelForValue(rata);
        ctx.setLineDash([4, 4]);
        ctx.lineWidth = 1;
        ctx.strokeStyle = rgba(REDUP, 0.55);
        ctx.beginPath();
        ctx.moveTo(area.left, y);
        ctx.lineTo(area.right, y);
        ctx.stroke();
        ctx.setLineDash([]);

        // Titik tertinggi (yang pertama bila seri) bila nilainya di atas 0
        let maks = -1;
        data.forEach((v, i) => { if (adaNilai(v) && (maks < 0 || Number(v) > Number(data[maks]))) maks = i; });
        if (maks < 0 || Number(data[maks]) <= 0) return ctx.restore();
        const titik = chart.getDatasetMeta(0).data[maks];
        if (!titik) return ctx.restore();

        const keluarga = getComputedStyle(chart.canvas).fontFamily;
        const baris1 = `Tertinggi · ${chart.data.labels[maks]}`;
        const baris2 = formatNilai(data[maks], o.format);
        ctx.font = `500 10.5px ${keluarga}`;
        const lebar1 = ctx.measureText(baris1).width;
        ctx.font = `700 12px ${keluarga}`;
        const lebar2 = ctx.measureText(baris2).width;
        const [lebar, tinggi, jarak] = [Math.max(lebar1, lebar2) + 16, 36, 10];
        const kiri = Math.min(Math.max(titik.x - lebar / 2, 2), chart.width - lebar - 2);
        // Di atas titik bila muat, selain itu di bawahnya
        const atas = titik.y - jarak - tinggi >= 2 ? titik.y - jarak - tinggi : titik.y + jarak;

        ctx.fillStyle = COKELAT;
        ctx.beginPath();
        ctx.roundRect(kiri, atas, lebar, tinggi, 8);
        ctx.fill();
        ctx.fillStyle = KREM;
        ctx.textAlign = 'left';
        ctx.textBaseline = 'top';
        ctx.font = `500 10.5px ${keluarga}`;
        ctx.fillText(baris1, kiri + 8, atas + 5);
        ctx.font = `700 12px ${keluarga}`;
        ctx.fillText(baris2, kiri + 8, atas + 19);

        ctx.beginPath();
        ctx.arc(titik.x, titik.y, 4, 0, Math.PI * 2);
        ctx.fillStyle = KREM;
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = chart.data.datasets[0].borderColor;
        ctx.stroke();
        ctx.restore();
    },
};

/** Angka kecil di atas batang berdampingan (≤ 8 label). */
const angkaBatang = {
    id: 'angkaBatang',
    afterDatasetsDraw(chart, _a, o) {
        if (!o?.aktif) return;
        const { ctx } = chart;
        ctx.save();
        ctx.font = `500 10.5px ${getComputedStyle(chart.canvas).fontFamily}`;
        ctx.fillStyle = REDUP;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'bottom';
        chart.data.datasets.forEach((d, di) => {
            if (!chart.isDatasetVisible(di)) return;
            chart.getDatasetMeta(di).data.forEach((batang, i) => {
                // Batang kosong (0 atau belum berjalan) tanpa angka
                if (!adaNilai(d.data[i]) || Number(d.data[i]) === 0) return;
                ctx.fillText(formatNilai(d.data[i], o.format, true), batang.x, batang.y - 3);
            });
        });
        ctx.restore();
    },
};

/** Tooltip HTML: latar cokelat, judul pasir, angka rata kanan tebal, kaki Total untuk batang bertumpuk. */
function tooltipHtml(k, tumpuk) {
    return (context) => {
        const { chart, tooltip } = context;
        const wadah = chart.canvas.parentNode;
        let el = wadah.querySelector('[data-tooltip-grafik]');
        if (!el) {
            el = document.createElement('div');
            el.setAttribute('data-tooltip-grafik', '');
            el.setAttribute('aria-hidden', 'true');
            Object.assign(el.style, {
                position: 'absolute', pointerEvents: 'none', zIndex: '10', background: COKELAT, color: KREM, borderRadius: '10px',
                padding: '8px 10px', fontSize: '12px', lineHeight: '1.35', whiteSpace: 'nowrap', boxShadow: '0 6px 18px rgba(62,42,28,.18)',
                transition: 'opacity .12s', opacity: '0',
            });
            wadah.appendChild(el);
        }
        const butir = (tooltip.dataPoints || []).filter((p) => adaNilai(p.raw));
        if (tooltip.opacity === 0 || !butir.length) {
            el.style.opacity = '0';
            return;
        }

        const i = butir[0].dataIndex;
        const judul = `${chart.data.labels[i]}${k.sebagian === i ? ' (berjalan)' : ''}`;
        const baris = butir.map((p) => `<span style="width:7px;height:7px;border-radius:2px;background:${p.dataset.warnaSeri}"></span>`
            + `<span>${p.dataset.label}</span><span style="text-align:right;font-weight:700;font-variant-numeric:tabular-nums">${formatNilai(p.raw, k.format)}</span>`);
        let html = `<div style="color:${PASIR};font-weight:700;margin-bottom:4px">${judul}</div>`
            + `<div style="display:grid;grid-template-columns:7px auto auto;align-items:center;column-gap:7px;row-gap:3px">${baris.join('')}`;
        if (tumpuk && butir.length > 1) {
            const total = butir.reduce((a, p) => a + (Number(p.raw) || 0), 0);
            html += `<span style="grid-column:1/-1;border-top:1px solid rgba(255,253,246,.18);margin:3px 0 1px"></span>`
                + `<span></span><span>Total</span><span style="text-align:right;font-weight:700;font-variant-numeric:tabular-nums">${formatNilai(total, k.format)}</span>`;
        }
        el.innerHTML = html + '</div>';

        // Di kanan garis bidik, pindah ke kiri bila tidak muat; tetap di dalam wadah
        const [lebar, tinggi] = [el.offsetWidth, el.offsetHeight];
        let x = tooltip.caretX + 12;
        if (x + lebar > wadah.clientWidth) x = Math.max(tooltip.caretX - lebar - 12, 0);
        const y = Math.min(Math.max(tooltip.caretY - tinggi / 2, 0), Math.max(wadah.clientHeight - tinggi, 0));
        el.style.left = `${x}px`;
        el.style.top = `${y}px`;
        el.style.opacity = '1';
    };
}

/** Batas jumlah label sumbu menurut lebar kanvas. */
export function batasLabel(lebar) {
    const sempit = (lebar || 0) < SEMPIT;
    return { y: sempit ? 4 : 5, x: sempit ? 5 : 8 };
}

const POLA_TANGGAL = /^(\d+) (.+)$/; // "3 Des" → tanggal "3", bulan "Des"

/** Label pendek: lengkap bila pertama/bulan berganti dari label tampil sebelumnya, selain itu angka tanggal saja. */
function labelPendek(label, sebelum) {
    const m = POLA_TANGGAL.exec(String(label ?? ''));
    if (!m) return label ?? '';
    const s = sebelum == null ? null : POLA_TANGGAL.exec(String(sebelum));
    return s && s[2] === m[2] ? m[1] : label;
}

/**
 * Pengaturan label sumbu x menurut jumlah label dan lebar kanvas (fungsi murni, tanpa DOM). Hanya teks label sumbu;
 * chart.data.labels (tooltip, "Tertinggi · …") tetap lengkap.
 * - lebih dari 31 label: autoSkip seperti biasa (batasLabel);
 * - ≤ 31 label, lebar ≥ SEMPIT: semua tampil; lebih dari 12 dipendekkan ("3 Des", "4", "5", …, "1 Jan");
 * - ≤ 31 label, lebar < SEMPIT: setiap 5 titik (0, 5, 10, …) dengan aturan pendek yang sama; ≤ 7 label semua lengkap.
 * @returns {{ autoSkip: boolean, maxTicksLimit: number, tampil: (i: number) => string }}
 */
export function aturSumbuX(label, lebar) {
    const daftar = label || [];
    const n = daftar.length;
    const sempit = (lebar || 0) < SEMPIT;
    if (n > 31) return { autoSkip: true, maxTicksLimit: batasLabel(lebar).x, tampil: (i) => daftar[i] ?? '' };

    let teks;
    if (!sempit) {
        teks = n > 12 ? daftar.map((l, i) => labelPendek(l, i > 0 ? daftar[i - 1] : null)) : [...daftar];
    } else if (n <= 7) {
        teks = [...daftar];
    } else {
        let sebelum = null;
        teks = daftar.map((l, i) => {
            if (i % 5 !== 0) return '';
            const t = labelPendek(l, sebelum);
            sebelum = l;
            return t;
        });
    }
    return { autoSkip: false, maxTicksLimit: Math.max(n, 1), tampil: (i) => teks[i] ?? '' };
}

/** Terapkan aturSumbuX ke opsi ticks sumbu x (awal dan saat ukuran kanvas berubah). */
function terapkanSumbuX(ticks, label, lebar) {
    const s = aturSumbuX(label, lebar);
    ticks.autoSkip = s.autoSkip;
    ticks.maxTicksLimit = s.maxTicksLimit;
    ticks.callback = (nilai, i) => s.tampil(i);
    ticks.font = { ...(ticks.font || {}), size: (lebar || 0) < SEMPIT ? 10 : 10.5 };
    return ticks;
}

/** Konfigurasi chart.js dari data grafik (tanpa DOM; diuji di tests/js/grafik.test.mjs). lebar = lebar kanvas awal. */
export function konfigurasiGrafik(k, lebar = 640) {
    const garis = k.jenis === 'garis';
    const tumpuk = k.jenis === 'tumpuk';
    const seri = k.seri || [];
    const jumlahLabel = (k.label || []).length;
    const sedikit = jumlahLabel <= 1;
    const berjalan = jumlahBerjalan(k);
    const batas = batasLabel(lebar);
    const garisTunggal = garis && seri.length === 1;
    const berdampingan = !garis && !tumpuk && seri.length >= 2;
    const pudar = (warna) => (c) => (c.dataIndex === k.sebagian ? rgba(warna, 0.45) : warna);

    return {
        type: garis ? 'line' : 'bar',
        data: {
            labels: k.label,
            datasets: seri.map((s, si) => {
                const umum = { label: s.nama, data: s.nilai, warnaSeri: s.warna };
                if (garis) {
                    return {
                        ...umum,
                        borderColor: s.warna,
                        borderWidth: 2.5,
                        // Isian gradasi vertikal warna seri 18% → 0%
                        backgroundColor: (c) => {
                            const area = c.chart.chartArea;
                            if (!area) return rgba(s.warna, 0.18);
                            const g = c.chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
                            g.addColorStop(0, rgba(s.warna, 0.18));
                            g.addColorStop(1, rgba(s.warna, 0));
                            return g;
                        },
                        fill: garisTunggal ? 'origin' : false,
                        cubicInterpolationMode: 'monotone',
                        spanGaps: false,
                        // Titik hanya di titik berjalan terakhir (3px); titik tertinggi digambar sorotGaris
                        pointRadius: (k.label || []).map((_, i) => (sedikit ? 4 : i === berjalan - 1 ? 3 : 0)),
                        pointHoverRadius: 5,
                        pointHitRadius: 12,
                        pointBackgroundColor: s.warna,
                        pointBorderColor: KREM,
                        pointBorderWidth: 1.5,
                    };
                }
                return {
                    ...umum,
                    backgroundColor: pudar(s.warna),
                    borderColor: KREM,
                    // Bertumpuk: celah 1,5px warna latar antarsegmen, hanya segmen teratas yang membulat
                    borderWidth: tumpuk ? { top: 1.5 } : 0,
                    borderRadius: tumpuk
                        ? (c) => {
                            const i = c.dataIndex;
                            const atas = seri.findLastIndex((x) => (Number(x.nilai?.[i]) || 0) > 0);
                            return si === atas ? { topLeft: 4, topRight: 4 } : 0;
                        }
                        : { topLeft: 4, topRight: 4 },
                    borderSkipped: false,
                    maxBarThickness: 18,
                    stack: tumpuk ? 'tumpuk' : undefined,
                };
            }),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 250 },
            interaction: { mode: 'index', intersect: false },
            layout: { padding: { top: berdampingan && jumlahLabel <= 8 ? 16 : 4 } },
            onResize: (chart, ukuran) => {
                const b = batasLabel(ukuran.width);
                chart.options.scales.y.ticks.maxTicksLimit = b.y;
                // Label sumbu x dihitung ulang untuk lebar baru; chart.data.labels tidak diubah
                terapkanSumbuX(chart.options.scales.x.ticks, chart.data.labels, ukuran.width);
            },
            plugins: {
                legend: { display: false },
                arsirBelumBerjalan: { berjalan },
                sorotGaris: { aktif: garisTunggal && !sedikit, format: k.format },
                angkaBatang: { aktif: berdampingan && jumlahLabel <= 8, format: k.format },
                tooltip: {
                    enabled: false,
                    external: tooltipHtml(k, tumpuk),
                    callbacks: {
                        label: (c) => ` ${c.dataset.label}: ${formatNilai(c.parsed.y, k.format)}`,
                    },
                },
            },
            scales: {
                x: {
                    stacked: tumpuk,
                    grid: { display: false },
                    border: { color: GARIS },
                    ticks: terapkanSumbuX({ color: REDUP, font: { size: 10.5 }, maxRotation: 0, autoSkipPadding: 8 }, k.label, lebar),
                },
                y: {
                    stacked: tumpuk,
                    beginAtZero: true,
                    grid: { color: GARIS, lineWidth: 1, drawTicks: false },
                    border: { display: false, dash: [3, 3] },
                    // Rupiah dan jumlah tanpa pecahan di sumbu (data kosong tidak menampilkan "0,5")
                    ticks: {
                        color: REDUP, font: { size: 10.5 }, padding: 6, maxTicksLimit: batas.y,
                        precision: ['rp', 'angka'].includes(k.format) ? 0 : undefined, callback: (v) => formatSumbu(v, k.format),
                    },
                },
            },
        },
        plugins: [arsirBelumBerjalan, sorotGaris, angkaBatang],
    };
}

export function grafikPertumbuhan(k) {
    return {
        grafik: null,
        gagal: false,
        async init() {
            try {
                const { default: Chart } = await import('chart.js/auto');
                if (!this.$refs.kanvas) return;
                Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
                this.grafik = new Chart(this.$refs.kanvas, konfigurasiGrafik(k, this.$refs.kanvas.parentNode?.clientWidth));
            } catch {
                // Tabel data tetap tersedia di bawah grafik
                this.gagal = true;
            }
        },
        destroy() {
            this.grafik?.destroy();
            this.grafik = null;
        },
    };
}
