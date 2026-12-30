// Format angka dan konfigurasi chart.js grafik pertumbuhan (resources/js/grafik.js).
// Dijalankan oleh tests/Feature/PilihMetodeBayarTest.php lewat node --test.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { formatNilai, konfigurasiGrafik } from '../../resources/js/grafik.js';

test('format rupiah, persen, desimal, dan angka berbahasa Indonesia', () => {
    assert.equal(formatNilai(1250000, 'rp'), 'Rp1.250.000');
    assert.equal(formatNilai(-5000, 'rp'), '−Rp5.000');
    assert.equal(formatNilai(62.345, 'persen'), '62,3%');
    assert.equal(formatNilai(12.5, 'desimal'), '12,5');
    assert.equal(formatNilai(1234, 'angka'), '1.234');
});

test('label sumbu rupiah diringkas', () => {
    assert.match(formatNilai(1250000, 'rp', true), /^Rp1,3\s?jt$/);
});

const data = (jenis) => ({
    jenis,
    format: 'rp',
    label: ['1 Okt', '2 Okt'],
    seri: [{ nama: 'Kamar', warna: '#B5714A', nilai: [100, 200] }, { nama: 'F&B', warna: '#2a78d6', nilai: [10, 20] }],
});

test('batang bertumpuk: sumbu x dan y bertumpuk, satu sumbu y, legenda bawaan dimatikan', () => {
    const k = konfigurasiGrafik(data('tumpuk'));
    assert.equal(k.type, 'bar');
    assert.equal(k.options.scales.x.stacked, true);
    assert.equal(k.options.scales.y.stacked, true);
    assert.deepEqual(Object.keys(k.options.scales), ['x', 'y']);
    assert.equal(k.options.plugins.legend.display, false);
    assert.deepEqual(k.data.datasets.map((d) => d.backgroundColor({ dataIndex: 0 })), ['#B5714A', '#2a78d6']);
    assert.equal(k.data.datasets[0].maxBarThickness, 18);
});

test('garis: 2,5px monotone tanpa menyambung null, titik hanya di titik berjalan terakhir, tooltip indeks', () => {
    const k = konfigurasiGrafik({ ...data('garis'), label: ['1 Okt', '2 Okt', '3 Okt'], seri: [{ nama: 'Okupansi', warna: '#B5714A', nilai: [10, 20, null] }], berjalan: 2 });
    assert.equal(k.type, 'line');
    assert.equal(k.data.datasets[0].borderWidth, 2.5);
    assert.equal(k.data.datasets[0].cubicInterpolationMode, 'monotone');
    assert.equal(k.data.datasets[0].spanGaps, false);
    assert.deepEqual(k.data.datasets[0].pointRadius, [0, 3, 0]);
    assert.deepEqual(k.data.datasets[0].data, [10, 20, null]);
    assert.equal(k.options.interaction.mode, 'index');
    assert.equal(k.options.scales.y.stacked, false);
});

test('tooltip memakai format rupiah', () => {
    const k = konfigurasiGrafik(data('batang'));
    assert.equal(k.options.plugins.tooltip.callbacks.label({ dataset: { label: 'Kamar' }, parsed: { y: 150000 } }), ' Kamar: Rp150.000');
});
