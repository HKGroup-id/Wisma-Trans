// Logika pilihan awal accordion metode bayar (resources/js/pilih-metode-bayar.js).
// Dijalankan oleh tests/Feature/PilihMetodeBayarTest.php lewat: node --test tests/js
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { kelompokAwal, metodeAwal, ubinBerikut } from '../../resources/js/pilih-metode-bayar.js';

const kelompok = [
    { kunci: 'dompet', metode: ['qris', 'gopay'] },
    { kunci: 'va', metode: ['bca_va', 'bni_va'] },
];

test('pilihan tersimpan yang masih aktif dipilih dan kelompoknya terbuka', () => {
    const m = metodeAwal(null, 'bni_va', ['qris', 'gopay', 'bca_va', 'bni_va']);
    assert.equal(m, 'bni_va');
    assert.equal(kelompokAwal(m, kelompok, 'dompet'), 'va');
});

test('pilihan tersimpan yang sudah dinonaktifkan tidak dipilih otomatis: kembali ke QRIS', () => {
    const m = metodeAwal('', 'dana', ['qris', 'gopay', 'bca_va'], 'qris');
    assert.equal(m, 'qris');
    assert.equal(kelompokAwal(m, kelompok, 'dompet'), 'dompet');
});

test('tanpa pilihan sebelumnya QRIS terpilih; bila QRIS nonaktif tidak ada yang terpilih', () => {
    assert.equal(metodeAwal(null, '', ['qris', 'bca_va'], 'qris'), 'qris');
    assert.equal(metodeAwal(null, '', ['gopay', 'bca_va'], 'qris'), '');
    assert.equal(kelompokAwal('', kelompok, 'dompet'), 'dompet');
});

test('pilihan tersimpan yang masih aktif tetap didahulukan dari QRIS', () => {
    assert.equal(metodeAwal(null, 'bca_va', ['qris', 'bca_va'], 'qris'), 'bca_va');
});

test('kode lama yang sudah dihapus (semua, ovo, other_va) diabaikan', () => {
    for (const lama of ['semua', 'ovo', 'other_va', 'seabank_va']) {
        assert.equal(metodeAwal(null, lama, ['qris', 'bca_va'], 'qris'), 'qris');
        assert.equal(metodeAwal(null, lama, ['bca_va'], 'qris'), '');
    }
});

test('isian dari server didahulukan, tetapi hanya bila masih aktif', () => {
    assert.equal(metodeAwal('bca_va', 'qris', ['qris', 'bca_va']), 'bca_va');
    assert.equal(metodeAwal('dana', 'qris', ['qris', 'bca_va']), 'qris');
});

test('tanpa kelompok E-wallet, kelompok pertama yang terbuka', () => {
    assert.equal(kelompokAwal('', [{ kunci: 'va', metode: ['bca_va'] }], 'dompet'), 'va');
});

test('tombol panah berpindah ubin dan berputar', () => {
    const ubin = ['a', 'b', 'c'];
    assert.equal(ubinBerikut(ubin, 'a', 'ArrowRight'), 'b');
    assert.equal(ubinBerikut(ubin, 'c', 'ArrowDown'), 'a');
    assert.equal(ubinBerikut(ubin, 'a', 'ArrowLeft'), 'c');
});
