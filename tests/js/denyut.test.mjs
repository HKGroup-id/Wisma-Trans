// Logika murni denyut panel staf (resources/js/denyut.js) dan pemantau status tamu (resources/js/pantau-status.js), tanpa browser.
import test from 'node:test';
import assert from 'node:assert/strict';
import { areaBerubah, itemBaru } from '../../resources/js/denyut.js';
import { pesanBerubah } from '../../resources/js/pantau-status.js';

test('area berubah hanya yang versinya beda dari sebelumnya', () => {
    assert.deepEqual(areaBerubah({ pengajuan: 'a', aula: 'b' }, { pengajuan: 'c', aula: 'b' }), ['pengajuan']);
    // Tanpa pembanding (awal) atau area baru: tidak dianggap berubah
    assert.deepEqual(areaBerubah(null, { pengajuan: 'c' }), []);
    assert.deepEqual(areaBerubah({ aula: 'b' }, { aula: 'b', kamar: 'x' }), []);
});

test('item baru hanya yang belum pernah dilihat, catatan dilihat ikut diperbarui', () => {
    const baru = { pengajuan: [{ id: 9, teks: 'RSV-0009' }, { id: 7, teks: 'RSV-0007' }], fnb: [{ id: 3, teks: 'SO-3' }] };
    const { tampil, catatan } = itemBaru(baru, { pengajuan: [7], fnb: [3] });
    assert.deepEqual(tampil.map((t) => t.id), [9]);
    assert.deepEqual(catatan.pengajuan, [9, 7]);
    // Diulang dengan catatan baru: tidak ada toast lagi
    assert.deepEqual(itemBaru(baru, catatan).tampil, []);
});

test('pesan status tamu hanya kalimat yang berubah', () => {
    assert.deepEqual(pesanBerubah({ status: 'Pesanan Anda masuk antrean dapur.' }, { status: 'Pesanan Anda sedang dimasak.', bayar: 'Pembayaran sudah kami terima.' }),
        ['Pesanan Anda sedang dimasak.', 'Pembayaran sudah kami terima.']);
    assert.deepEqual(pesanBerubah({ status: 'Sama' }, { status: 'Sama' }), []);
});

test('jeda denyut staf mengikuti data-denyut-jeda, bawaan 10 detik', async () => {
    const { jedaDenyut } = await import('../../resources/js/denyut.js');
    assert.equal(jedaDenyut('10000'), 10000);
    assert.equal(jedaDenyut('15000'), 15000);
    assert.equal(jedaDenyut(undefined), 10000);
    assert.equal(jedaDenyut('500'), 10000);
    assert.equal(jedaDenyut('abc'), 10000);
});

test('jeda pemantau tamu: data-jeda (Pesanan saya 10 detik), bawaan 5 detik', async () => {
    const { jedaPantau } = await import('../../resources/js/pantau-status.js');
    assert.equal(jedaPantau('10000'), 10000);
    assert.equal(jedaPantau(undefined), 5000);
    assert.equal(jedaPantau('0'), 5000);
});
