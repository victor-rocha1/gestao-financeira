// Movimentar conta (HU-10). Alpine CSP: só nomes registrados, nada de expressão no HTML.
// O quadro "Como fica" mostra antes e depois com os saldos que a página leva em data-contas
// ({id: {nome, saldo, pessoas: {id: guardado}}}) e os nomes das pessoas em data-pessoas.
// Serve também a Aplicar e resgatar (HU-24), com os saldos das aplicações em data-aplicacoes.
// Sem JavaScript, o quadro não aparece e o formulário funciona igual.
import { formatarValor } from './formulario-gasto.js';

const SEU_TOTAL = 'Não conta como gasto nem como receita. Seu total não muda.';

// "1.234,56" vira 123456. Vazio ou fora do formato: null.
export function centavos(texto) {
    const limpo = String(texto ?? '').trim();
    if (!/^(\d{1,3}(\.\d{3})+|\d+)(,\d{1,2})?$/.test(limpo)) {
        return null;
    }
    const [reais, resto = ''] = limpo.replace(/\./g, '').split(',');

    return Number(reais) * 100 + Number(resto.padEnd(2, '0'));
}

// 123456 vira "1.234,56"; negativo com o sinal de menos.
export function moeda(valor) {
    if (valor === 0) {
        return '0,00';
    }

    return (valor < 0 ? '−' : '') + formatarValor(String(Math.abs(valor)));
}

export default () => ({
    init() {
        const { aba, contas, pessoas, aplicacoes } = this.$root.dataset;
        this.aba = aba;
        this.contas = JSON.parse(contas || '{}');
        this.pessoas = JSON.parse(pessoas || '{}');
        this.aplicacoes = JSON.parse(aplicacoes || '{}');
        this.atualizar();
    },

    mascararValor(evento) {
        evento.target.value = formatarValor(evento.target.value);
    },

    valor(nome) {
        const campo = this.$root.elements.namedItem(nome);

        return campo ? campo.value : '';
    },

    // Seu e de cada pessoa numa conta, antes e depois.
    partes(conta, seu, daPessoa) {
        const guardado = Object.values(conta.pessoas).reduce((soma, valor) => soma + valor, 0);
        const linhas = [{ nome: 'Seu', antes: conta.saldo - guardado, depois: conta.saldo - guardado + seu }];
        const ids = new Set(Object.keys(conta.pessoas));
        Object.keys(daPessoa).forEach((id) => ids.add(id));
        ids.forEach((id) => {
            const antes = conta.pessoas[id] || 0;
            linhas.push({ nome: `Da ${this.pessoas[id] || 'pessoa'}`, antes, depois: antes + (daPessoa[id] || 0) });
        });

        return linhas;
    },

    // Aplicar e resgatar (HU-24): a conta e a aplicação, antes e depois, e o imposto retido.
    comAplicacao(valor, conta) {
        const aplicacao = this.aplicacoes[this.valor('investimento_id')];
        if (!valor || !conta || !aplicacao) {
            return null;
        }
        const resgatar = this.aba === 'resgatar';
        const imposto = resgatar ? centavos(this.valor('imposto')) || 0 : 0;
        const daConta = resgatar ? valor - imposto : -valor;
        const daAplicacao = resgatar ? -valor : valor;
        const linhas = [
            { nome: conta.nome, antes: conta.saldo, depois: conta.saldo + daConta },
            { nome: aplicacao.nome, antes: aplicacao.saldo, depois: aplicacao.saldo + daAplicacao },
        ];
        if (resgatar && valor > aplicacao.saldo) {
            return { titulo: 'Como fica', linhas, nota: 'Maior que o saldo da aplicação. Se o banco mostra mais, atualize o saldo antes.' };
        }

        return {
            titulo: 'Como fica',
            linhas: resgatar ? linhas.reverse() : linhas,
            nota: imposto > 0
                ? `O imposto de R$ ${moeda(imposto)} entra como gasto em Financeiro. O resto não é receita.`
                : SEU_TOTAL,
        };
    },

    calcular() {
        const valor = centavos(this.valor('valor'));
        const conta = this.contas[this.valor('conta_id')];
        const deQuem = this.valor('de_quem');
        const meu = deQuem === 'meu';

        if (this.aba === 'transferir') {
            const origem = this.contas[this.valor('origem_id')];
            const destino = this.contas[this.valor('destino_id')];
            if (!valor || !origem || !destino || origem === destino) {
                return null;
            }

            return {
                titulo: 'Como ficam as contas',
                linhas: [
                    { nome: origem.nome, antes: origem.saldo, depois: origem.saldo - valor },
                    { nome: destino.nome, antes: destino.saldo, depois: destino.saldo + valor },
                ],
                nota: SEU_TOTAL,
            };
        }

        if (this.aba === 'aplicar' || this.aba === 'resgatar') {
            return this.comAplicacao(valor, conta);
        }

        if (this.aba === 'ajustar') {
            const novo = centavos(this.valor('saldo'));
            if (!conta || novo === null) {
                return null;
            }
            const diferenca = novo - conta.saldo;

            return {
                titulo: `Como fica: ${conta.nome}`,
                linhas: [
                    { nome: 'Saldo no sistema', antes: conta.saldo, depois: novo },
                    { nome: 'Diferença', depois: diferenca, sinal: true },
                ],
                nota: diferenca === 0
                    ? 'O saldo já está igual ao do banco.'
                    : 'O ajuste fica registrado: aparece em Movimentações com o motivo.',
            };
        }

        if (!valor || !conta || deQuem === '') {
            return null;
        }
        const sinal = this.aba === 'entrada' ? 1 : -1;
        const daPessoa = meu ? {} : { [deQuem]: sinal * valor };
        let nota = meu ? 'Entra como receita sua.' : 'Dinheiro dela não conta como receita sua.';
        if (this.aba === 'retirada') {
            const paraPessoa = this.valor('destino_id') in this.pessoas;
            nota = meu ? 'Vai para a carteira. Seu total não muda.' : 'O que ela retira não conta como gasto seu.';
            if (!meu && !paraPessoa) {
                nota = 'Continua dela, agora na carteira.';
            }
        }

        return {
            titulo: `Como fica: ${conta.nome}`,
            linhas: this.partes(conta, meu ? sinal * valor : 0, daPessoa),
            nota,
        };
    },

    atualizar() {
        // "O que entrou?" só vale para dinheiro seu.
        this.$root.querySelectorAll('[data-so-meu]').forEach((bloco) => {
            bloco.hidden = this.valor('de_quem') !== 'meu';
        });

        const quadro = this.$root.querySelector('[data-como-fica]');
        const resultado = this.calcular();
        quadro.hidden = resultado === null;
        if (resultado === null) {
            return;
        }
        quadro.querySelector('[data-titulo]').textContent = resultado.titulo;
        quadro.querySelector('[data-nota]').textContent = resultado.nota;
        const lista = quadro.querySelector('[data-linhas]');
        lista.replaceChildren(...resultado.linhas.map((linha) => {
            const item = document.createElement('li');
            item.className = 'como-fica__linha';
            const nome = document.createElement('span');
            nome.className = 'como-fica__nome';
            nome.textContent = linha.nome;
            item.append(nome);
            if (linha.antes !== undefined) {
                const antes = document.createElement('span');
                antes.className = 'como-fica__antes';
                antes.textContent = `${moeda(linha.antes)} para`;
                item.append(antes);
            }
            const depois = document.createElement('strong');
            depois.className = 'como-fica__depois';
            depois.textContent = (linha.sinal && linha.depois > 0 ? '+ ' : '') + moeda(linha.depois);
            item.append(depois);

            return item;
        }));
    },
});
