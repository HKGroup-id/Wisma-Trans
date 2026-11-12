// Pencarian dan navigasi pilihan bank (resources/js/pilih-bank.js).
// Dijalankan oleh tests/Feature/PilihMetodeBayarTest.php lewat node --test.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { indeksBerikut, saringBank } from '../../resources/js/pilih-bank.js';

const daftar = [
    { kode: 'BCA', nama: 'Bank Central Asia' },
    { kode: 'BRI', nama: 'Bank Rakyat Indonesia' },
    { kode: 'Bank Jago', nama: 'Bank digital Jago' },
];
const kode = (x) => x.map((b) => b.kode);

test('tanpa kata kunci semua bank tampil', () => {
    assert.deepEqual(kode(saringBank(daftar, '')), ['BCA', 'BRI', 'Bank Jago']);
});

test('mencari lewat kode atau nama lengkap, tanpa membedakan huruf besar', () => {
    assert.deepEqual(kode(saringBank(daftar, 'bri')), ['BRI']);
    assert.deepEqual(kode(saringBank(daftar, 'RAKYAT')), ['BRI']);
    assert.deepEqual(kode(saringBank(daftar, 'bank jago')), ['Bank Jago']);
});

test('tidak ada yang cocok: daftar kosong', () => {
    assert.deepEqual(kode(saringBank(daftar, 'zzz')), []);
});

test('panah berhenti di ujung daftar', () => {
    assert.equal(indeksBerikut(0, 3, 'ArrowUp'), 0);
    assert.equal(indeksBerikut(2, 3, 'ArrowDown'), 2);
    assert.equal(indeksBerikut(1, 3, 'End'), 2);
    assert.equal(indeksBerikut(2, 3, 'Home'), 0);
    assert.equal(indeksBerikut(0, 0, 'ArrowDown'), -1);
});
