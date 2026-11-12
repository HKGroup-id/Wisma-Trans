// Logika gulir ke galat pertama (resources/js/gulir-ke-error.js).
// Dijalankan oleh tests/Feature/PilihMetodeBayarTest.php lewat node --test.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { perluGulir, sidikGalat, urutkanPosisi } from '../../resources/js/gulir-ke-error.js';

test('sidik galat tidak bergantung urutan kunci', () => {
    assert.equal(sidikGalat({ nama: ['Isi nama'], hp: ['Nomor HP tidak valid'] }), sidikGalat({ hp: ['Nomor HP tidak valid'], nama: ['Isi nama'] }));
    assert.equal(sidikGalat(null), '');
    assert.equal(sidikGalat([]), '');
    assert.notEqual(sidikGalat({ hp: ['A'] }), sidikGalat({ hp: ['B'] }));
});

test('kiriman formulir dengan galat selalu menggulir, walau galatnya sama', () => {
    assert.equal(perluGulir({ sebelum: 'hp:A', sesudah: 'hp:A', adaAksi: true, baruKirim: true }), true);
});

test('tanpa galat tidak menggulir', () => {
    assert.equal(perluGulir({ sebelum: 'hp:A', sesudah: '', adaAksi: true, baruKirim: true }), false);
});

test('aksi lain menggulir hanya bila galatnya berubah', () => {
    assert.equal(perluGulir({ sebelum: '', sesudah: 'kamar:Penuh', adaAksi: true, baruKirim: false }), true);
    assert.equal(perluGulir({ sebelum: 'hp:A', sesudah: 'hp:A', adaAksi: true, baruKirim: false }), false);
});

test('pembaruan isian saja (validasi saat blur) tidak menggulir', () => {
    assert.equal(perluGulir({ sebelum: '', sesudah: 'hp:A', adaAksi: false, baruKirim: false }), false);
});

test('galat diurutkan menurut posisi di halaman, bukan urutan aturan', () => {
    // Elemen tiruan: posisi = angka; compareDocumentPosition mengembalikan 4 (FOLLOWING) bila b sesudah a
    const el = (posisi, nama) => ({ posisi, nama, compareDocumentPosition: (b) => (b.posisi > posisi ? 4 : 2) });
    const metode = el(30, 'metode');
    const hp = el(10, 'hp');
    const kamar = el(50, 'kamar');
    assert.deepEqual(urutkanPosisi([metode, kamar, hp]).map((x) => x.nama), ['hp', 'metode', 'kamar']);
});
