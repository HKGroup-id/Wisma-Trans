// Penguncian kiriman formulir biasa (resources/js/kunci-kirim.js), tanpa browser.
import test from 'node:test';
import assert from 'node:assert/strict';
import { perluDikunci } from '../../resources/js/kunci-kirim.js';

const form = (method, atribut = {}) => ({
    tagName: 'FORM',
    target: atribut.target ?? '',
    getAttribute: (n) => (n === 'method' ? method : null),
    hasAttribute: (n) => n in atribut,
});

test('POST biasa dikunci, GET dan yang sudah dicegah penangan lain tidak', () => {
    assert.equal(perluDikunci(form('post'), false), true);
    assert.equal(perluDikunci(form('POST'), false), true);
    assert.equal(perluDikunci(form('get'), false), false);
    assert.equal(perluDikunci(form(null), false), false);
    // wire:submit (Livewire) dan @submit.prevent (Alpine) sudah memanggil preventDefault
    assert.equal(perluDikunci(form('post'), true), false);
});

test('formulir ke tab baru dan bertanda data-tanpa-kunci dilewati', () => {
    assert.equal(perluDikunci(form('post', { target: '_blank' }), false), false);
    assert.equal(perluDikunci(form('post', { 'data-tanpa-kunci': '' }), false), false);
    assert.equal(perluDikunci({ tagName: 'DIV' }, false), false);
});
