// A parte da navegação suave que não depende do navegador: o que ela pega e a rolagem.
// Uso: npm test (o node --test já vem com o Node).
import assert from 'node:assert/strict';
import { test } from 'node:test';
import { daquiMesmo, envioFalhou, focarNoCampo, mesmaTela, pedidoDoFormulario } from '../../resources/js/navegacao.js';

const ATUAL = 'http://localhost:8000/pessoal?mes=2027-01';

test('pega os endereços do sistema', () => {
    assert.equal(daquiMesmo('http://localhost:8000/pessoal/cartoes', ATUAL), true);
    assert.equal(daquiMesmo('/pessoal/movimentacoes?periodo=2027-01', ATUAL), true);
});

test('login, sair e outros sites continuam no navegador', () => {
    for (const endereco of ['/entrar', '/entrar/google', '/sair', '/sair-de-todos', 'https://exemplo.com/pessoal', 'mailto:a@exemplo.com', 'http://[']) {
        assert.equal(daquiMesmo(endereco, ATUAL), false, endereco);
    }
});

test('a âncora da mesma página é do navegador', () => {
    assert.equal(daquiMesmo('/pessoal?mes=2027-01#contas', ATUAL), false);
    assert.equal(daquiMesmo('/pessoal/cartoes#contas', ATUAL), true);
});

test('a rolagem fica quando é a mesma tela', () => {
    assert.equal(mesmaTela('/pessoal', '/pessoal', false), true);
    assert.equal(mesmaTela('/pessoal', '/pessoal/cartoes', false), false);
});

test('a gaveta abre e fecha por cima da mesma tela', () => {
    assert.equal(mesmaTela('/pessoal/movimentacoes', '/pessoal/movimentacoes/12', true), true);
    assert.equal(mesmaTela('/pessoal/movimentacoes/12/editar', '/pessoal/movimentacoes/12', true), true);
    assert.equal(mesmaTela('/pessoal/movimentacoes/12', '/pessoal/movimentacoes', true), true);
    assert.equal(mesmaTela('/pessoal/movimentacoes', '/pessoal/movimentacoes-antigas', true), false);
    // Sem gaveta, a de dentro é outra tela.
    assert.equal(mesmaTela('/pessoal/cartoes', '/pessoal/cartoes/1', false), false);
});

test('o filtro vira a consulta do endereço', () => {
    const pedido = pedidoDoFormulario('get', 'http://localhost:8000/pessoal/orcamento?mes=2027-01', new URLSearchParams({ mes: '2027-02' }));

    assert.deepEqual(pedido, { endereco: 'http://localhost:8000/pessoal/orcamento?mes=2027-02', metodo: 'GET', corpo: null });
});

test('o envio vai no corpo', () => {
    const dados = new URLSearchParams({ ocultos: '1' });

    assert.deepEqual(
        pedidoDoFormulario('POST', 'http://localhost:8000/pessoal/configuracoes/valores', dados),
        { endereco: 'http://localhost:8000/pessoal/configuracoes/valores', metodo: 'POST', corpo: dados },
    );
});

test('o envio que deu erro no servidor deixa a tela como está', () => {
    assert.equal(envioFalhou('POST', { ok: false, redirected: false }), true);
    assert.equal(envioFalhou('POST', { ok: true, redirected: false }), false);
    // Salvou, e a tela seguinte é que falhou.
    assert.equal(envioFalhou('POST', { ok: false, redirected: true }), false);
    assert.equal(envioFalhou('GET', { ok: false, redirected: false }), false);
});

test('o que for digitado depois da troca substitui a busca anterior', () => {
    // Como o navegador faz: o campo novo ganha o foco com o cursor no começo.
    const campo = {
        value: 'mercado',
        selecao: [0, 0],
        focus() {},
        select() { this.selecao = [0, this.value.length]; },
        digitar(texto) { this.value = this.value.slice(0, this.selecao[0]) + texto + this.value.slice(this.selecao[1]); },
    };
    focarNoCampo(campo);
    campo.digitar('gasolina');
    assert.equal(campo.value, 'gasolina');
});

test('botão e link recebem só o foco', () => {
    let focado = false;
    focarNoCampo({ focus() { focado = true; } });
    assert.equal(focado, true);
});
