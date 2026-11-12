// Simpan dan pulihkan isian saat sesi kedaluwarsa (resources/js/koneksi.js), tanpa browser.
import test from 'node:test';
import assert from 'node:assert/strict';
import { kumpulkanIsian, pulihkanIsian, PESAN_PUTUS, PESAN_SESI } from '../../resources/js/koneksi.js';

const el = (atr) => ({ id: '', name: '', type: 'text', value: '', checked: false, ...atr });

test('isian dikumpulkan tanpa sandi, token, dan isian kosong', () => {
    const isi = kumpulkanIsian([
        el({ id: 'isian-nama', value: 'Rizky Pratama' }),
        el({ id: 'isian-hp', value: '' }),
        el({ name: 'password', type: 'password', value: 'rahasia' }),
        el({ name: '_token', type: 'hidden', value: 'csrf' }),
        el({ name: '_sekali', type: 'text', value: 'tok' }),
        el({ id: 'setuju', type: 'checkbox', checked: true }),
        el({ name: 'metode', type: 'radio', value: 'qris', checked: false }),
        el({ name: 'metode', type: 'radio', value: 'bca_va', checked: true }),
    ]);
    assert.deepEqual(isi, { 'isian-nama': 'Rizky Pratama', setuju: true, 'radio:metode': 'bca_va' });
});

test('dipulihkan hanya ke isian yang masih kosong', () => {
    const nama = el({ id: 'isian-nama' });
    const hp = el({ id: 'isian-hp', value: '0812' });
    const radio = el({ name: 'metode', type: 'radio', value: 'bca_va' });
    const peta = { 'isian-nama': nama, 'isian-hp': hp };
    const diubah = pulihkanIsian({ 'isian-nama': 'Rizky', 'isian-hp': '0899', 'radio:metode': 'bca_va', hilang: 'x' },
        (k) => peta[k] ?? null, (n, v) => (n === 'metode' && v === 'bca_va' ? radio : null));
    assert.equal(nama.value, 'Rizky');
    assert.equal(hp.value, '0812');
    assert.equal(radio.checked, true);
    assert.deepEqual(diubah, [nama, radio]);
});

test('pesan berbahasa Indonesia', () => {
    assert.equal(PESAN_PUTUS, 'Koneksi terputus. Periksa internet lalu coba lagi.');
    assert.equal(PESAN_SESI, 'Halaman sudah terlalu lama dibuka. Muat ulang halaman lalu coba lagi.');
});
