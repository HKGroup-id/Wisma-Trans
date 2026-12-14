/*
 * Grafik pertumbuhan bersama (komponen x-grafik-pertumbuhan). chart.js dimuat saat grafik pertama tampil, jadi halaman
 * tanpa grafik tidak ikut mengunduhnya. Satu sumbu y per grafik; legenda HTML di Blade, tooltip mode indeks (garis bidik).
 */

const SURFACE = '#FFFDF6';
const GRID = '#e1e0d9';
const SUMBU = '#c3c2b7';
const MUTED = '#898781';

const bulat = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 });
const satuDesimal = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 1 });
const ringkas = new Intl.NumberFormat('id-ID', { notation: 'compact', maximumFractionDigits: 1 });

/** Format angka grafik: rp, persen, desimal, angka. singkat = label sumbu (1,2 jt). */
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

/** Konfigurasi chart.js dari data grafik (tanpa DOM; diuji di tests/js/grafik.test.mjs). */
export function konfigurasiGrafik(k) {
    const garis = k.jenis === 'garis';
    const tumpuk = k.jenis === 'tumpuk';
    const sedikit = (k.label || []).length <= 1;

    return {
        type: garis ? 'line' : 'bar',
        data: {
            labels: k.label,
            datasets: (k.seri || []).map((s) => ({
                label: s.nama,
                data: s.nilai,
                backgroundColor: s.warna,
                borderColor: garis ? s.warna : SURFACE,
                // Garis 2px; batang dengan celah 2px warna latar antarsegmen, ujung data membulat 4px
                borderWidth: garis ? 2 : tumpuk ? { top: 2 } : 0,
                borderRadius: garis ? 0 : 4,
                borderSkipped: 'start',
                pointRadius: garis && sedikit ? 4 : 0,
                pointHoverRadius: 5,
                pointHitRadius: 12,
                pointBackgroundColor: s.warna,
                pointBorderColor: SURFACE,
                pointBorderWidth: 2,
                tension: 0,
                maxBarThickness: 36,
                stack: tumpuk ? 'tumpuk' : undefined,
            })),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 250 },
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (c) => ` ${c.dataset.label}: ${formatNilai(c.parsed.y, k.format)}`,
                        footer: (item) => (tumpuk && item.length > 1 ? `Total: ${formatNilai(item.reduce((a, c) => a + (Number(c.parsed.y) || 0), 0), k.format)}` : ''),
                    },
                },
            },
            scales: {
                x: {
                    stacked: tumpuk,
                    grid: { display: false },
                    border: { color: SUMBU },
                    ticks: { color: MUTED, maxRotation: 0, autoSkip: true, autoSkipPadding: 8 },
                },
                y: {
                    stacked: tumpuk,
                    beginAtZero: true,
                    grid: { color: GRID },
                    border: { display: false },
                    // Rupiah dan jumlah tanpa pecahan di sumbu (data kosong tidak menampilkan "Rp0,5")
                    ticks: { color: MUTED, maxTicksLimit: 5, precision: ['rp', 'angka'].includes(k.format) ? 0 : undefined, callback: (v) => formatNilai(v, k.format, true) },
                },
            },
        },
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
                this.grafik = new Chart(this.$refs.kanvas, konfigurasiGrafik(k));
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
