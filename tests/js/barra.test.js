// Quando a barra do celular some e volta com a rolagem.
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { escondida } from '../../resources/js/componentes/barra.js';

const FIM = 2000;

test('some ao descer e volta ao subir', () => {
    assert.equal(escondida(false, 300, 340, FIM), true);
    assert.equal(escondida(true, 340, 300, FIM), false);
});

test('tremida do dedo não muda nada', () => {
    assert.equal(escondida(false, 300, 305, FIM), false);
    assert.equal(escondida(true, 300, 295, FIM), true);
});

test('no começo e no fim da página ela aparece', () => {
    assert.equal(escondida(true, 0, 40, FIM), false);
    assert.equal(escondida(false, 1900, 1998, FIM), false);
    assert.equal(escondida(false, 0, -30, FIM), false);
});

test('página que quase não rola fica com a barra', () => {
    assert.equal(escondida(false, 0, 50, 50), false);
});
